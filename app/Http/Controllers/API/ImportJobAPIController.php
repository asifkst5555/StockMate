<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\AppBaseController;
use App\Jobs\ProcessImportJob;
use App\Models\ImportJob;
use App\Models\ImportJobError;
use App\Services\Importing\ImportLineageService;
use App\Services\Importing\ImportModuleRegistry;
use App\Services\Importing\ImportOrchestratorService;
use App\Services\Importing\ImportReconciliationService;
use App\Services\Reporting\ReportAuthorizationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ImportJobAPIController extends AppBaseController
{
    public function __construct(
        private ImportOrchestratorService $orchestrator,
        private ImportReconciliationService $reconciler,
        private ImportLineageService $lineageService,
        private ReportAuthorizationService $authService
    ) {
    }

    public function modules(): JsonResponse
    {
        return $this->sendResponse(
            ImportModuleRegistry::getModulesForUser(Auth::user()),
            'Import modules retrieved successfully.'
        );
    }

    public function index(Request $request): JsonResponse
    {
        $storeId = (int) $request->validate(['store_id' => 'required|integer'])['store_id'];
        $store = $this->authService->assertUserBelongsToStore(Auth::user(), $storeId);

        $jobs = ImportJob::withoutGlobalScope('tenant')
            ->where('tenant_id', $store->tenant_id)
            ->where('store_id', $store->id)
            ->orderByDesc('id')
            ->limit(25)
            ->get();

        return $this->sendResponse($jobs, 'Import history retrieved successfully.');
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'store_id' => 'required|integer',
            'module' => 'required|string',
            'mode' => 'required|string|in:operational,opening_balance,historical_migration',
            'duplicate_strategy' => 'required|string|in:skip,update_existing,upsert,reject',
            'file' => 'required|file|mimes:csv,txt,xlsx,xls|max:10240',
            'mapping' => 'nullable|array',
            'options' => 'nullable|array',
        ]);

        $job = $this->orchestrator->createImportJob(
            Auth::user(),
            (int) $validated['store_id'],
            $validated['module'],
            $validated['mode'],
            $validated['duplicate_strategy'],
            $request->file('file'),
            $validated['mapping'] ?? [],
            $validated['options'] ?? [],
            $request->header('Idempotency-Key')
        );

        return $this->sendResponse($job, 'Import job created successfully.');
    }

    public function preview(Request $request, int $id): JsonResponse
    {
        $job = ImportJob::withoutGlobalScope('tenant')->findOrFail($id);
        if ($request->has('mapping') && is_array($request->input('mapping'))) {
            $this->authService->assertUserBelongsToStore(Auth::user(), (int) $job->store_id);
            $job->update(['mapping_json' => $request->input('mapping')]);
        }

        $preview = $this->orchestrator->previewImportJob($job, Auth::user());

        return $this->sendResponse($preview, 'Import preview generated successfully.');
    }

    public function process(Request $request, int $id): JsonResponse
    {
        $job = ImportJob::withoutGlobalScope('tenant')->findOrFail($id);
        $this->authService->assertUserBelongsToStore(Auth::user(), (int) $job->store_id);

        if ((bool) $request->input('queue', false)) {
            ProcessImportJob::dispatch($job->id, Auth::id());
            return $this->sendResponse($job->fresh(), 'Import job queued for processing.');
        }

        $processed = $this->orchestrator->processImportJob($job, Auth::user());

        return $this->sendResponse($processed, 'Import job processed.');
    }

    public function show(int $id): JsonResponse
    {
        $job = ImportJob::withoutGlobalScope('tenant')->findOrFail($id);
        $this->authService->assertUserBelongsToStore(Auth::user(), (int) $job->store_id);

        return $this->sendResponse($job, 'Import status retrieved successfully.');
    }

    public function errors(int $id): JsonResponse
    {
        $job = ImportJob::withoutGlobalScope('tenant')->findOrFail($id);
        $this->authService->assertUserBelongsToStore(Auth::user(), (int) $job->store_id);

        $errors = ImportJobError::withoutGlobalScope('tenant')
            ->where('import_job_id', $job->id)
            ->where('tenant_id', $job->tenant_id)
            ->orderBy('row_number')
            ->paginate(25);

        return $this->sendResponse($errors, 'Import errors retrieved successfully.');
    }

    public function failedCsv(int $id)
    {
        $job = ImportJob::withoutGlobalScope('tenant')->findOrFail($id);

        return $this->orchestrator->exportFailedRowsCsv($job, Auth::user());
    }

    public function reconcile(int $id): JsonResponse
    {
        $job = ImportJob::withoutGlobalScope('tenant')->findOrFail($id);

        return $this->sendResponse(
            $this->reconciler->reconcileImportJob($job, Auth::user()),
            'Import reconciliation computed successfully.'
        );
    }

    public function rollback(int $id): JsonResponse
    {
        $job = ImportJob::withoutGlobalScope('tenant')->findOrFail($id);
        $result = $this->lineageService->rollbackImportJob(
            $job,
            Auth::user(),
            null,
            $this->reconciler->createCompensatingReversalHandler()
        );

        return $this->sendResponse($result, 'Import job rolled back safely.');
    }
}
