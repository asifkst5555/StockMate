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

    private function assertHasAnyImportPermission(?\App\Models\User $user): ?JsonResponse
    {
        if (! $user) {
            return $this->sendError('Unauthorized.', 401);
        }

        if (empty(ImportModuleRegistry::getModulesForUser($user))) {
            return $this->sendError('You do not have permission to access import jobs.', 403);
        }

        return null;
    }

    private function assertCanAccessModule(?\App\Models\User $user, string $module): ?JsonResponse
    {
        if (! $user) {
            return $this->sendError('Unauthorized.', 401);
        }

        $allowed = ImportModuleRegistry::getModulesForUser($user);
        if (! array_key_exists($module, $allowed)) {
            return $this->sendError('You are not authorized to access imports for this module.', 403);
        }

        return null;
    }

    public function modules(): JsonResponse
    {
        if ($denied = $this->assertHasAnyImportPermission(Auth::user())) {
            return $denied;
        }

        return $this->sendResponse(
            ImportModuleRegistry::getModulesForUser(Auth::user()),
            'Import modules retrieved successfully.'
        );
    }

    public function index(Request $request): JsonResponse
    {
        if ($denied = $this->assertHasAnyImportPermission(Auth::user())) {
            return $denied;
        }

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

        if ($denied = $this->assertCanAccessModule(Auth::user(), $validated['module'])) {
            return $denied;
        }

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
        if ($denied = $this->assertCanAccessModule(Auth::user(), (string) $job->module)) {
            return $denied;
        }
        $this->authService->assertUserBelongsToStore(Auth::user(), (int) $job->store_id);

        if ($request->has('mapping')) {
            $validated = $request->validate([
                'mapping' => ['nullable', 'array', 'max:100'],
                'mapping.*' => ['required', 'string', 'max:100', 'regex:/^[a-zA-Z0-9_]+$/'],
            ]);

            if (is_array($validated['mapping'] ?? null)) {
                $forbiddenTargets = [
                    'id',
                    'tenant_id',
                    'store_id',
                    'is_active',
                    'archived_at',
                    'archived_by',
                    'archive_reason',
                    'lifecycle_state',
                    '__row_number',
                ];

                $sanitizedMapping = [];
                foreach ($validated['mapping'] as $sourceHeader => $targetField) {
                    $cleanSource = trim((string) $sourceHeader);
                    $cleanTarget = strtolower(trim((string) $targetField));
                    if ($cleanSource === '' || strlen($cleanSource) > 150) {
                        return $this->sendError('Invalid mapping source column name.', 422);
                    }
                    if (in_array($cleanTarget, $forbiddenTargets, true)) {
                        return $this->sendError("Mapping to protected field '{$cleanTarget}' is not allowed.", 422);
                    }
                    $sanitizedMapping[$cleanSource] = trim((string) $targetField);
                }

                $job->update(['mapping_json' => $sanitizedMapping]);
            }
        }

        $preview = $this->orchestrator->previewImportJob($job, Auth::user());

        return $this->sendResponse($preview, 'Import preview generated successfully.');
    }

    public function process(Request $request, int $id): JsonResponse
    {
        $job = ImportJob::withoutGlobalScope('tenant')->findOrFail($id);
        if ($denied = $this->assertCanAccessModule(Auth::user(), (string) $job->module)) {
            return $denied;
        }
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
        if ($denied = $this->assertCanAccessModule(Auth::user(), (string) $job->module)) {
            return $denied;
        }
        $this->authService->assertUserBelongsToStore(Auth::user(), (int) $job->store_id);

        return $this->sendResponse($job, 'Import status retrieved successfully.');
    }

    public function errors(int $id): JsonResponse
    {
        $job = ImportJob::withoutGlobalScope('tenant')->findOrFail($id);
        if ($denied = $this->assertCanAccessModule(Auth::user(), (string) $job->module)) {
            return $denied;
        }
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
        if ($denied = $this->assertCanAccessModule(Auth::user(), (string) $job->module)) {
            return $denied;
        }

        return $this->orchestrator->exportFailedRowsCsv($job, Auth::user());
    }

    public function reconcile(int $id): JsonResponse
    {
        $job = ImportJob::withoutGlobalScope('tenant')->findOrFail($id);
        if ($denied = $this->assertCanAccessModule(Auth::user(), (string) $job->module)) {
            return $denied;
        }

        return $this->sendResponse(
            $this->reconciler->reconcileImportJob($job, Auth::user()),
            'Import reconciliation computed successfully.'
        );
    }

    public function rollback(int $id): JsonResponse
    {
        $job = ImportJob::withoutGlobalScope('tenant')->findOrFail($id);
        if ($denied = $this->assertCanAccessModule(Auth::user(), (string) $job->module)) {
            return $denied;
        }

        $result = $this->lineageService->rollbackImportJob(
            $job,
            Auth::user(),
            null,
            $this->reconciler->createCompensatingReversalHandler()
        );

        return $this->sendResponse($result, 'Import job rolled back safely.');
    }
}
