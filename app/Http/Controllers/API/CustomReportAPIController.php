<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\AppBaseController;
use App\Models\ExportJob;
use App\Models\ReportSchedule;
use App\Models\ReportTemplate;
use App\Services\Reporting\CustomExportService;
use App\Services\Reporting\CustomReportQueryService;
use App\Services\Reporting\ReportAuthorizationService;
use App\Services\Reporting\ReportModuleRegistry;
use App\Services\Reporting\ReportScheduleService;
use App\Services\Reporting\ReportTemplateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CustomReportAPIController extends AppBaseController
{
    public function __construct(
        private CustomReportQueryService $queryService,
        private CustomExportService $exportService,
        private ReportTemplateService $templateService,
        private ReportScheduleService $scheduleService,
        private ReportAuthorizationService $authService
    ) {
    }

    public function modules(): JsonResponse
    {
        return $this->sendResponse(
            ReportModuleRegistry::getModulesForUser(Auth::user()),
            'Report modules retrieved successfully.'
        );
    }

    public function preview(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'store_id' => 'required|integer',
            'module' => 'required|string',
            'config' => 'nullable|array',
        ]);

        $result = $this->queryService->preview(
            $validated['module'],
            $validated['config'] ?? [],
            Auth::user(),
            (int) $validated['store_id']
        );

        return $this->sendResponse($result, 'Custom report preview generated successfully.');
    }

    public function export(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'store_id' => 'required|integer',
            'module' => 'required|string',
            'format' => 'required|string|in:xlsx,csv,pdf',
            'config' => 'nullable|array',
            'report_template_id' => 'nullable|integer',
            'queue' => 'nullable|boolean',
        ]);

        $exportJob = $this->exportService->requestExport(
            Auth::user(),
            (int) $validated['store_id'],
            $validated['module'],
            $validated['format'],
            $validated['config'] ?? [],
            $validated['report_template_id'] ?? null,
            (bool) ($validated['queue'] ?? false),
            $request->header('Idempotency-Key')
        );

        return $this->sendResponse($exportJob, 'Export request processed successfully.');
    }

    public function exportStatus(int $id): JsonResponse
    {
        $job = ExportJob::withoutGlobalScope('tenant')->findOrFail($id);
        $this->authService->assertUserBelongsToStore(Auth::user(), (int) $job->store_id);

        return $this->sendResponse($job, 'Export status retrieved successfully.');
    }

    public function listExports(Request $request): JsonResponse
    {
        $storeId = (int) $request->validate(['store_id' => 'required|integer'])['store_id'];
        $store = $this->authService->assertUserBelongsToStore(Auth::user(), $storeId);
        $user = Auth::user();

        $query = ExportJob::withoutGlobalScope('tenant')
            ->where('tenant_id', $store->tenant_id)
            ->where('store_id', $store->id)
            ->orderByDesc('id');

        if (! $user->hasRole([\App\Models\Role::SUPER_ADMIN, \App\Models\Role::ADMIN]) && ! $user->can('manage_reports')) {
            $query->where('user_id', $user->id);
        }

        return $this->sendResponse($query->limit(25)->get(), 'Export history retrieved successfully.');
    }

    public function downloadExport(int $id)
    {
        $job = ExportJob::withoutGlobalScope('tenant')->findOrFail($id);

        return $this->exportService->downloadExport($job, Auth::user());
    }

    public function listTemplates(Request $request): JsonResponse
    {
        $storeId = (int) $request->validate(['store_id' => 'required|integer'])['store_id'];
        $templates = $this->templateService->listForUser(Auth::user(), $storeId);

        return $this->sendResponse($templates, 'Report templates retrieved successfully.');
    }

    public function createTemplate(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'store_id' => 'required|integer',
            'name' => 'required|string|max:191',
            'module' => 'required|string',
            'config_json' => 'required|array',
            'visibility' => 'nullable|string|in:private,store_shared',
        ]);

        $template = $this->templateService->create(
            Auth::user(),
            (int) $validated['store_id'],
            $validated['name'],
            $validated['module'],
            $validated['config_json'],
            $validated['visibility'] ?? ReportTemplate::VISIBILITY_PRIVATE
        );

        return $this->sendResponse($template, 'Report template created successfully.');
    }

    public function updateTemplate(Request $request, int $id): JsonResponse
    {
        $template = ReportTemplate::withoutGlobalScope('tenant')->findOrFail($id);
        $validated = $request->validate([
            'name' => 'sometimes|string|max:191',
            'config_json' => 'sometimes|array',
            'visibility' => 'sometimes|string|in:private,store_shared',
        ]);

        $updated = $this->templateService->update($template, Auth::user(), $validated);

        return $this->sendResponse($updated, 'Report template updated successfully.');
    }

    public function duplicateTemplate(Request $request, int $id): JsonResponse
    {
        $template = ReportTemplate::withoutGlobalScope('tenant')->findOrFail($id);
        $copy = $this->templateService->duplicate($template, Auth::user(), $request->input('name'));

        return $this->sendResponse($copy, 'Report template duplicated successfully.');
    }

    public function deleteTemplate(int $id): JsonResponse
    {
        $template = ReportTemplate::withoutGlobalScope('tenant')->findOrFail($id);
        $this->templateService->delete($template, Auth::user());

        return $this->sendSuccess('Report template deleted successfully.');
    }

    public function listSchedules(Request $request): JsonResponse
    {
        $storeId = (int) $request->validate(['store_id' => 'required|integer'])['store_id'];
        $store = $this->authService->assertUserBelongsToStore(Auth::user(), $storeId);

        $schedules = ReportSchedule::withoutGlobalScope('tenant')
            ->where('tenant_id', $store->tenant_id)
            ->where('store_id', $store->id)
            ->orderByDesc('id')
            ->get();

        return $this->sendResponse($schedules, 'Report schedules retrieved successfully.');
    }

    public function createSchedule(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'store_id' => 'required|integer',
            'report_template_id' => 'required|integer',
            'frequency' => 'required|string|in:daily,weekly,monthly',
            'run_at' => 'nullable|string|max:8',
            'day_of_week' => 'nullable|integer|min:0|max:6',
            'day_of_month' => 'nullable|integer|min:1|max:31',
            'format' => 'nullable|string|in:xlsx,csv,pdf',
            'recipients_json' => 'nullable|array',
        ]);

        $schedule = $this->scheduleService->create(
            Auth::user(),
            (int) $validated['store_id'],
            (int) $validated['report_template_id'],
            $validated
        );

        return $this->sendResponse($schedule, 'Report schedule created successfully.');
    }

    public function deleteSchedule(int $id): JsonResponse
    {
        $schedule = ReportSchedule::withoutGlobalScope('tenant')->findOrFail($id);
        $this->authService->assertUserBelongsToStore(Auth::user(), (int) $schedule->store_id);
        $schedule->delete();

        return $this->sendSuccess('Report schedule deleted successfully.');
    }
}
