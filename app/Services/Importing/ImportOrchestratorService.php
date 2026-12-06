<?php

namespace App\Services\Importing;

use App\Models\ImportJob;
use App\Models\ImportJobError;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use App\Services\Importing\Handlers\HistoricalFinanceImportHandler;
use App\Services\Importing\Handlers\HistoricalPurchasesAndReturnsImportHandler;
use App\Services\Importing\Handlers\HistoricalSalesImportHandler;
use App\Services\Importing\Handlers\MasterDataImportHandler;
use App\Services\Importing\Handlers\OpeningBalanceImportHandler;
use App\Services\Importing\Handlers\ProductAndVariationImportHandler;
use App\Services\Reporting\ReportAuthorizationService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

class ImportOrchestratorService
{
    public const DISK = 'local_protected';

    public function __construct(
        private ReportAuthorizationService $authService,
        private SpreadsheetImportParser $parser,
        private ProductAndVariationImportHandler $productHandler,
        private MasterDataImportHandler $masterDataHandler,
        private OpeningBalanceImportHandler $openingBalanceHandler,
        private HistoricalSalesImportHandler $historicalSalesHandler,
        private HistoricalPurchasesAndReturnsImportHandler $historicalPurchasesHandler,
        private HistoricalFinanceImportHandler $historicalFinanceHandler
    ) {
    }

    public function createImportJob(
        User $actor,
        int $storeId,
        string $module,
        string $mode,
        string $duplicateStrategy,
        UploadedFile $file,
        array $mapping = [],
        array $options = [],
        ?string $idempotencyKey = null
    ): ImportJob {
        $store = $this->authService->assertUserBelongsToStore($actor, $storeId);
        $this->assertUserCanImportModule($actor, $module);

        if (! ImportModuleRegistry::supportsMode($module, $mode)) {
            throw new UnprocessableEntityHttpException("Module {$module} does not support mode {$mode}.");
        }
        if (! ImportModuleRegistry::supportsDuplicateStrategy($module, $duplicateStrategy)) {
            throw new UnprocessableEntityHttpException("Module {$module} does not support duplicate strategy {$duplicateStrategy}.");
        }

        $fileHash = hash_file('sha256', $file->getRealPath());

        if ($idempotencyKey) {
            $existing = ImportJob::withoutGlobalScope('tenant')
                ->where('tenant_id', $store->tenant_id)
                ->where('store_id', $store->id)
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing) {
                if ((string) $existing->file_hash !== (string) $fileHash || $existing->module !== $module) {
                    throw new ConflictHttpException('Idempotency key already used for a different import payload.');
                }

                return $existing;
            }
        }

        $ext = strtolower($file->getClientOriginalExtension() ?: 'csv');
        $relPath = 'imports/' . ($store->tenant_id ?: 'default') . '/' . Str::uuid() . '.' . $ext;
        Storage::disk(self::DISK)->put($relPath, file_get_contents($file->getRealPath()));

        return ImportJob::create([
            'tenant_id' => $store->tenant_id,
            'store_id' => $store->id,
            'user_id' => $actor->id,
            'module' => $module,
            'mode' => $mode,
            'duplicate_strategy' => $duplicateStrategy,
            'file_path' => $relPath,
            'file_name' => $file->getClientOriginalName(),
            'file_hash' => $fileHash,
            'idempotency_key' => $idempotencyKey,
            'disk' => self::DISK,
            'status' => ImportJob::STATUS_PENDING,
            'mapping_json' => $mapping,
            'options_json' => $options,
        ]);
    }

    public function previewImportJob(ImportJob $job, User $actor, int $limit = 25): array
    {
        $this->authService->assertUserBelongsToStore($actor, (int) $job->store_id);
        $this->assertUserCanImportModule($actor, $job->module);

        $fullPath = Storage::disk($job->disk ?: self::DISK)->path($job->file_path);
        $def = ImportModuleRegistry::getModuleDefinition($job->module);
        $aliases = $def['aliases'] ?? [];

        $parsed = $this->parser->parseFile($fullPath, $aliases, $job->mapping_json ?? [], $limit);
        $previewRows = [];

        foreach ($parsed['rows'] as $row) {
            $rowError = null;
            try {
                $this->validateRowForJob($row, $job);
            } catch (\Throwable $e) {
                $rowError = $e->getMessage();
            }

            $previewRows[] = [
                'row_number' => $row['__row_number'] ?? null,
                'data' => $row,
                'valid' => $rowError === null,
                'error' => $rowError,
            ];
        }

        if ($job->status === ImportJob::STATUS_PENDING) {
            $job->update(['status' => ImportJob::STATUS_PREVIEWED]);
        }

        return [
            'headers' => $parsed['headers'],
            'skipped_blank_rows' => $parsed['skipped_blank_rows'],
            'preview_rows' => $previewRows,
        ];
    }

    public function processImportJob(ImportJob $job, User $actor, int $chunkSize = 100): ImportJob
    {
        $store = $this->authService->assertUserBelongsToStore($actor, (int) $job->store_id);
        $this->assertUserCanImportModule($actor, $job->module);

        $fullPath = Storage::disk($job->disk ?: self::DISK)->path($job->file_path);
        $def = ImportModuleRegistry::getModuleDefinition($job->module);
        $parsed = $this->parser->parseFile($fullPath, $def['aliases'] ?? [], $job->mapping_json ?? []);
        $rows = $parsed['rows'];
        $totalRows = count($rows);
        $chunks = array_chunk($rows, max(1, $chunkSize));
        $totalChunks = count($chunks);

        $job->update([
            'status' => ImportJob::STATUS_PROCESSING,
            'total_rows' => $totalRows,
            'total_chunks' => $totalChunks,
            'started_at' => $job->started_at ?? now(),
        ]);

        $startChunk = (int) $job->current_chunk;

        for ($chunkIdx = $startChunk; $chunkIdx < $totalChunks; $chunkIdx++) {
            $job->refresh();
            if ($job->status === ImportJob::STATUS_CANCELLED) {
                return $job;
            }

            $chunk = $chunks[$chunkIdx];
            $processed = 0;
            $succeeded = 0;
            $failed = 0;

            DB::transaction(function () use ($chunk, $job, $store, &$processed, &$succeeded, &$failed) {
                foreach ($chunk as $row) {
                    $processed++;
                    try {
                        $this->processRowForJob($row, $job, $store);
                        $succeeded++;
                    } catch (\Throwable $e) {
                        $failed++;
                        ImportJobError::create([
                            'import_job_id' => $job->id,
                            'tenant_id' => $job->tenant_id,
                            'row_number' => (int) ($row['__row_number'] ?? 0),
                            'error_message' => $e->getMessage(),
                            'raw_data_json' => $row,
                        ]);
                    }
                }
            });

            $job->increment('processed_rows', $processed);
            $job->increment('successful_rows', $succeeded);
            $job->increment('failed_rows', $failed);
            $job->update(['current_chunk' => $chunkIdx + 1]);
        }

        $job->refresh();
        if ($job->status !== ImportJob::STATUS_CANCELLED) {
            $finalStatus = ImportJob::STATUS_COMPLETED;
            if ($job->failed_rows > 0 && $job->successful_rows === 0) {
                $finalStatus = ImportJob::STATUS_FAILED;
            } elseif ($job->failed_rows > 0) {
                $finalStatus = ImportJob::STATUS_COMPLETED_WITH_ERRORS;
            }

            $job->update([
                'status' => $finalStatus,
                'completed_at' => now(),
            ]);
        }

        return $job->fresh();
    }

    public function exportFailedRowsCsv(ImportJob $job, User $actor): StreamedResponse
    {
        $this->authService->assertUserBelongsToStore($actor, (int) $job->store_id);
        $this->assertUserCanImportModule($actor, $job->module);

        $errors = ImportJobError::withoutGlobalScope('tenant')
            ->where('import_job_id', $job->id)
            ->where('tenant_id', $job->tenant_id)
            ->orderBy('row_number')
            ->get();

        return response()->streamDownload(function () use ($errors) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['Row Number', 'Error Message', 'Raw Data']);
            foreach ($errors as $error) {
                fputcsv($handle, [
                    $error->row_number,
                    $error->error_message,
                    json_encode($error->raw_data_json),
                ]);
            }
            fclose($handle);
        }, "import_job_{$job->id}_failed_rows.csv", ['Content-Type' => 'text/csv']);
    }

    private function validateRowForJob(array $row, ImportJob $job): void
    {
        if ($job->mode === ImportModuleRegistry::MODE_HISTORICAL_MIGRATION) {
            if ($job->module === 'sales' || ($job->module === 'payments' && ! empty($row['sale_reference']))) {
                $this->historicalSalesHandler->validateRow($row, $job->module);
                return;
            }
            if (in_array($job->module, ['purchases', 'purchase_returns', 'sales_returns'], true) || ($job->module === 'payments' && ! empty($row['purchase_reference']))) {
                $this->historicalPurchasesHandler->validateRow($row, $job->module);
                return;
            }
            if (in_array($job->module, ['expenses', 'income', 'cash_registers'], true)) {
                $this->historicalFinanceHandler->validateRow($row, $job->module);
                return;
            }
        }
        if ($job->mode === ImportModuleRegistry::MODE_OPENING_BALANCE) {
            $this->openingBalanceHandler->validateRow($row, $job->module);
            return;
        }
        if (in_array($job->module, ['products', 'variations'], true)) {
            $this->productHandler->validateRow($row, $job->module);
            return;
        }
        $this->masterDataHandler->validateRow($row, $job->module);
    }

    private function processRowForJob(array $row, ImportJob $job, Store $store): string
    {
        if ($job->mode === ImportModuleRegistry::MODE_HISTORICAL_MIGRATION) {
            if ($job->module === 'sales' || ($job->module === 'payments' && ! empty($row['sale_reference']))) {
                return $this->historicalSalesHandler->processRow($row, $job, $store, $job->duplicate_strategy);
            }
            if (in_array($job->module, ['purchases', 'purchase_returns', 'sales_returns'], true) || ($job->module === 'payments' && ! empty($row['purchase_reference']))) {
                return $this->historicalPurchasesHandler->processRow($row, $job, $store, $job->duplicate_strategy);
            }
            if (in_array($job->module, ['expenses', 'income', 'cash_registers'], true)) {
                return $this->historicalFinanceHandler->processRow($row, $job, $store, $job->duplicate_strategy);
            }
        }
        if ($job->mode === ImportModuleRegistry::MODE_OPENING_BALANCE) {
            return $this->openingBalanceHandler->processRow($row, $job, $store, $job->duplicate_strategy);
        }
        if (in_array($job->module, ['products', 'variations'], true)) {
            return $this->productHandler->processRow($row, $job, $store, $job->duplicate_strategy);
        }

        return $this->masterDataHandler->processRow($row, $job, $store, $job->duplicate_strategy);
    }

    private function assertUserCanImportModule(User $actor, string $module): void
    {
        $def = ImportModuleRegistry::getModuleDefinition($module);
        if (! $def) {
            throw new UnprocessableEntityHttpException("Invalid import module: {$module}");
        }

        if ($actor->hasRole([Role::SUPER_ADMIN, Role::ADMIN])) {
            return;
        }

        foreach ($def['required_permissions'] as $perm) {
            if ($actor->can($perm)) {
                return;
            }
        }

        throw new \Illuminate\Auth\Access\AuthorizationException("User lacks permission to import {$module}.");
    }
}
