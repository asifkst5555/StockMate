<?php

namespace App\Services\Reporting;

use App\Exports\DynamicReportExport;
use App\Jobs\GenerateCustomExportJob;
use App\Models\ExportJob;
use App\Models\Product;
use App\Models\ReportTemplate;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Excel as ExcelWriter;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

class CustomExportService
{
    public const DISK = 'local_protected';
    public const SYNC_ROW_THRESHOLD = 2000;
    public const DEFAULT_EXPIRY_HOURS = 24;

    public function __construct(
        private ReportAuthorizationService $authService,
        private CustomReportQueryService $queryService
    ) {
    }

    public function requestExport(
        User $actor,
        int $storeId,
        string $module,
        string $format,
        array $config,
        ?int $templateId = null,
        bool $forceQueue = false,
        ?string $idempotencyKey = null
    ): ExportJob {
        $store = $this->authService->assertUserBelongsToStore($actor, $storeId);
        $def = ReportModuleRegistry::getModuleDefinition($module);
        if (! $def) {
            throw new UnprocessableEntityHttpException("Invalid export module: {$module}");
        }

        $format = strtolower(trim($format));
        if (! in_array($format, $def['formats'], true)) {
            throw new UnprocessableEntityHttpException("Format '{$format}' is not supported for module '{$module}'.");
        }

        if ($templateId !== null) {
            $template = ReportTemplate::withoutGlobalScope('tenant')->findOrFail($templateId);
            if (! $this->authService->canViewTemplate($template, $actor)) {
                throw new AuthorizationException('You are not authorized to run this report template.');
            }
        }

        if ($idempotencyKey) {
            $existing = ExportJob::withoutGlobalScope('tenant')
                ->where('tenant_id', $store->tenant_id)
                ->where('store_id', $store->id)
                ->where('idempotency_key', $idempotencyKey)
                ->first();
            if ($existing) {
                return $existing;
            }
        }

        $requestedFields = array_merge((array) ($config['columns'] ?? []), (array) ($config['metrics'] ?? []));
        $includesCost = false;
        foreach ($requestedFields as $f) {
            if (! empty($def['fields'][$f]['sensitive_cost']) || ! empty($def['calculated_metrics'][$f]['sensitive_cost'])) {
                $includesCost = true;
            }
        }
        $config['includes_cost'] = $includesCost;

        if ($includesCost && ! Product::canViewProductCost($actor)) {
            throw new AuthorizationException('You are not authorized to export product cost or profit fields.');
        }

        $exportJob = ExportJob::create([
            'tenant_id' => $store->tenant_id,
            'store_id' => $store->id,
            'user_id' => $actor->id,
            'report_template_id' => $templateId,
            'module' => $module,
            'format' => $format,
            'status' => ExportJob::STATUS_PENDING,
            'config_json' => $config,
            'idempotency_key' => $idempotencyKey,
            'disk' => self::DISK,
        ]);

        if ($forceQueue) {
            GenerateCustomExportJob::dispatch($exportJob->id, $actor->id);
            return $exportJob;
        }

        return $this->processExportJob($exportJob, $actor);
    }

    public function processExportJob(ExportJob $exportJob, User $actor): ExportJob
    {
        $exportJob->update([
            'status' => ExportJob::STATUS_PROCESSING,
            'started_at' => now(),
        ]);

        try {
            $result = $this->queryService->fetchForExport(
                $exportJob->module,
                $exportJob->config_json ?? [],
                $actor,
                (int) $exportJob->store_id
            );

            $relPath = 'exports/' . ($exportJob->tenant_id ?: 'default') . '/' . Str::uuid() . '.' . $exportJob->format;
            $columns = $result['columns'];
            $rows = $result['rows'];

            if ($exportJob->format === 'pdf') {
                $pdf = Pdf::loadView('pdf.custom-report-pdf', [
                    'title' => ucfirst(str_replace('_', ' ', $exportJob->module)) . ' Report',
                    'module' => $exportJob->module,
                    'columns' => $columns,
                    'rows' => $rows,
                    'generatedAt' => now()->toDateTimeString(),
                ]);
                Storage::disk(self::DISK)->put($relPath, $pdf->output());
            } else {
                $writerType = $exportJob->format === 'csv' ? ExcelWriter::CSV : ExcelWriter::XLSX;
                Excel::store(new DynamicReportExport($columns, $rows), $relPath, self::DISK, $writerType);
            }

            $exportJob->update([
                'status' => ExportJob::STATUS_COMPLETED,
                'file_path' => $relPath,
                'row_count' => count($rows),
                'expires_at' => now()->addHours(self::DEFAULT_EXPIRY_HOURS),
                'completed_at' => now(),
            ]);
        } catch (\Throwable $e) {
            $exportJob->update([
                'status' => ExportJob::STATUS_FAILED,
                'error_message' => $e->getMessage(),
                'completed_at' => now(),
            ]);
            throw $e;
        }

        return $exportJob->fresh();
    }

    public function downloadExport(ExportJob $exportJob, User $actor): BinaryFileResponse
    {
        if ($exportJob->expires_at && $exportJob->expires_at->isPast()) {
            throw new HttpException(410, 'Export file has expired.');
        }

        if (! $this->authService->canDownloadExport($exportJob, $actor)) {
            throw new AuthorizationException('You are not authorized to download this export.');
        }

        $disk = $exportJob->disk ?: self::DISK;
        if (! $exportJob->file_path || ! Storage::disk($disk)->exists($exportJob->file_path)) {
            throw new HttpException(404, 'Export file not found.');
        }

        return response()->download(
            Storage::disk($disk)->path($exportJob->file_path),
            "{$exportJob->module}_report_{$exportJob->id}.{$exportJob->format}"
        );
    }
}
