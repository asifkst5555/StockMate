<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\AppBaseController;
use App\Models\Role;
use App\Models\Store;
use App\Models\StoreBackup;
use App\Models\StoreRestoreAudit;
use App\Models\User;
use App\Models\UserStore;
use App\Services\StoreBackupService;
use App\Services\StoreRestoreService;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class StoreBackupController extends AppBaseController
{
    protected StoreBackupService $backupService;
    protected StoreRestoreService $restoreService;

    public function __construct(StoreBackupService $backupService, StoreRestoreService $restoreService)
    {
        $this->backupService = $backupService;
        $this->restoreService = $restoreService;
    }

    /**
     * Resolve the authorized active store for the authenticated user.
     */
    protected function getAuthorizedActiveStore(): Store
    {
        /** @var User $user */
        $user = Auth::user();
        if (! $user) {
            throw new AccessDeniedHttpException('Unauthenticated.');
        }

        // Must be at least Store Admin or Super Admin
        if (! $user->hasRole(Role::ADMIN) && ! $user->hasRole(Role::SUPER_ADMIN)) {
            throw new AccessDeniedHttpException('Unauthorized. Only Store Admins can access store backups.');
        }

        // Try session active store
        $activeStoreId = Session::get('active_store');
        if ($activeStoreId) {
            $store = Store::find($activeStoreId);
            if ($store && $this->userCanAccessStore($user, $store)) {
                return $store;
            }
        }

        // Try user tenant_id
        if ($user->tenant_id) {
            $store = Store::where('tenant_id', $user->tenant_id)->first();
            if ($store && $this->userCanAccessStore($user, $store)) {
                return $store;
            }
        }

        // Try user owned store
        $store = Store::where('user_id', $user->id)->first();
        if ($store) {
            return $store;
        }

        throw new AccessDeniedHttpException('No authorized store found for your account.');
    }

    protected function userCanAccessStore(User $user, Store $store): bool
    {
        if ($user->hasRole(Role::SUPER_ADMIN)) {
            return true;
        }

        if ((int) $store->user_id === (int) $user->id) {
            return true;
        }

        if ($store->tenant_id === $user->tenant_id) {
            return true;
        }

        return UserStore::where('user_id', $user->id)
            ->where('store_id', $store->id)
            ->exists();
    }

    /**
     * List backups for the active store.
     */
    public function index(Request $request): JsonResponse
    {
        $store = $this->getAuthorizedActiveStore();

        $query = StoreBackup::withoutGlobalScopes()
            ->where('store_id', $store->id)
            ->where('tenant_id', $store->tenant_id)
            ->orderBy('created_at', 'desc');

        $totalCount = $query->count();
        $totalBytes = (int) $query->sum('file_size');
        $lastBackup = $query->first();

        $perPage = (int) $request->get('per_page', 15);
        $backups = $query->paginate($perPage);

        $items = collect($backups->items())->map(function (StoreBackup $backup) {
            return array_merge($backup->prepareAttributes(), [
                'download_url' => route('store-backups.download', ['backup' => $backup->id]),
            ]);
        });

        return $this->sendResponse([
            'store' => [
                'id' => $store->id,
                'name' => $store->name,
                'tenant_id' => $store->tenant_id,
            ],
            'stats' => [
                'total_backups' => $totalCount,
                'total_storage_bytes' => $totalBytes,
                'total_storage_formatted' => $this->formatBytes($totalBytes),
                'last_backup_at' => $lastBackup?->created_at?->toIso8601String(),
            ],
            'backups' => $items,
            'pagination' => [
                'current_page' => $backups->currentPage(),
                'last_page' => $backups->lastPage(),
                'per_page' => $backups->perPage(),
                'total' => $backups->total(),
            ],
        ], 'Store backups retrieved successfully.');
    }

    /**
     * Create a new backup for the active store.
     */
    public function store(Request $request): JsonResponse
    {
        $store = $this->getAuthorizedActiveStore();
        /** @var User $user */
        $user = Auth::user();

        $request->validate([
            'note' => 'nullable|string|max:255',
        ]);

        try {
            $backup = $this->backupService->createBackup($store, $user, $request->input('note'));

            return $this->sendResponse(
                $backup->prepareAttributes(),
                'Store backup created and verified successfully.'
            );
        } catch (\RuntimeException $e) {
            if (str_contains($e->getMessage(), 'conflict') || str_contains($e->getMessage(), 'quiescence')) {
                return $this->sendError('System backup or restore is currently in progress. Please retry shortly.', 423);
            }
            return $this->sendError('Failed to create store backup: ' . $e->getMessage(), 500);
        } catch (Exception $e) {
            return $this->sendError('Failed to create store backup: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Download a store backup archive.
     */
    public function download($backupId): StreamedResponse|JsonResponse
    {
        /** @var User $user */
        $user = Auth::user();
        if (! $user) {
            return $this->sendError('Unauthenticated.', 401);
        }

        $backup = StoreBackup::withoutGlobalScopes()->find($backupId);
        if (! $backup) {
            return $this->sendError('Backup archive file not found.', 404);
        }

        // Cross-tenant download protection
        if (! $user->hasRole(Role::SUPER_ADMIN) && $backup->tenant_id !== $user->tenant_id) {
            return $this->sendError('Unauthorized access to backup.', 403);
        }

        $disk = Storage::disk($backup->disk ?: config('filesystems.protected', 'local_protected'));
        if (! $disk->exists($backup->file_path)) {
            return $this->sendError('Backup archive file not found on disk.', 404);
        }

        return $disk->download($backup->file_path, $backup->filename, [
            'Content-Type' => 'application/zip',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }

    /**
     * Perform a Dry-Run preview of a backup file without modifying the database.
     */
    public function dryRun(Request $request): JsonResponse
    {
        $store = $this->getAuthorizedActiveStore();
        /** @var User $user */
        $user = Auth::user();

        $request->validate([
            'file' => 'required|file|max:102400', // max 100MB
        ]);

        $uploadedFile = $request->file('file');
        $tempPath = $uploadedFile->getRealPath();

        try {
            $results = $this->restoreService->dryRun($tempPath, $store, $user, $request->ip());

            return $this->sendResponse($results, 'Dry-run preview completed successfully. Zero database writes performed.');
        } catch (AccessDeniedHttpException $e) {
            return $this->sendError($e->getMessage(), 403);
        } catch (Exception $e) {
            return $this->sendError('Dry run failed: ' . $e->getMessage(), 422);
        }
    }

    /**
     * Execute actual restore in Safe Merge mode.
     */
    public function restore(Request $request): JsonResponse
    {
        $store = $this->getAuthorizedActiveStore();
        /** @var User $user */
        $user = Auth::user();

        $request->validate([
            'file' => 'required|file|max:102400',
            'confirmed' => 'required|boolean|accepted',
            'mode' => 'nullable|string|in:safe_merge',
        ]);

        $uploadedFile = $request->file('file');
        $tempPath = $uploadedFile->getRealPath();
        $mode = $request->input('mode', 'safe_merge');

        try {
            $results = $this->restoreService->executeRestore(
                $tempPath,
                $store,
                $user,
                $mode,
                $request->ip()
            );

            return $this->sendResponse($results, 'Store restored successfully in Safe Merge mode with automatic recovery snapshot.');
        } catch (AccessDeniedHttpException $e) {
            return $this->sendError($e->getMessage(), 403);
        } catch (\RuntimeException $e) {
            if (str_contains($e->getMessage(), 'conflict') || str_contains($e->getMessage(), 'quiescence')) {
                return $this->sendError('System backup or restore is currently in progress. Please retry shortly.', 423);
            }
            return $this->sendError('Restore execution failed: ' . $e->getMessage(), 500);
        } catch (Exception $e) {
            return $this->sendError('Restore execution failed: ' . $e->getMessage(), 500);
        }
    }

    /**
     * List restore audit logs for the active store.
     */
    public function audits(Request $request): JsonResponse
    {
        $store = $this->getAuthorizedActiveStore();

        $audits = StoreRestoreAudit::withoutGlobalScopes()
            ->where('store_id', $store->id)
            ->where('tenant_id', $store->tenant_id)
            ->orderBy('created_at', 'desc')
            ->paginate((int) $request->get('per_page', 10));

        $items = collect($audits->items())->map(fn(StoreRestoreAudit $a) => $a->prepareAttributes());

        return $this->sendResponse([
            'audits' => $items,
            'pagination' => [
                'current_page' => $audits->currentPage(),
                'last_page' => $audits->lastPage(),
                'total' => $audits->total(),
            ],
        ], 'Restore audits retrieved successfully.');
    }

    /**
     * Delete an existing backup file and record.
     */
    public function destroy(StoreBackup $backup): JsonResponse
    {
        $store = $this->getAuthorizedActiveStore();
        /** @var User $user */
        $user = Auth::user();

        if (! $user->hasRole(Role::SUPER_ADMIN) && $backup->tenant_id !== $store->tenant_id) {
            return $this->sendError('Unauthorized to delete this backup.', 403);
        }

        try {
            $disk = Storage::disk($backup->disk ?: config('filesystems.protected', 'local_protected'));
            if ($disk->exists($backup->file_path)) {
                $disk->delete($backup->file_path);
            }

            $backup->delete();

            return $this->sendSuccess('Backup deleted successfully.');
        } catch (Exception $e) {
            return $this->sendError('Failed to delete backup: ' . $e->getMessage(), 500);
        }
    }

    private function formatBytes(int $bytes, int $precision = 2): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $bytes = max($bytes, 0);
        $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = min($pow, count($units) - 1);
        $bytes /= (1 << (10 * $pow));

        return round($bytes, $precision) . ' ' . $units[$pow];
    }
}
