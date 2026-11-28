<?php

namespace App\Http\Controllers\Sadmin;

use App\Http\Controllers\AppBaseController;
use App\Http\Resources\SystemBackupCollection;
use App\Http\Resources\SystemBackupResource;
use App\Models\Role;
use App\Models\SystemBackup;
use App\Services\SystemBackupService;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class SystemBackupController extends AppBaseController
{
    private SystemBackupService $backupService;

    public function __construct(SystemBackupService $backupService)
    {
        $this->backupService = $backupService;
    }

    /**
     * List paginated system backups.
     */
    public function index(Request $request): JsonResponse
    {
        $this->authorizeSuperAdmin();

        $perPage = getPageSize($request);
        $backups = SystemBackup::with('user')
            ->select(['id', 'backup_uid', 'user_id', 'filename', 'disk', 'file_path', 'file_size', 'table_counts', 'media_counts', 'checksum', 'is_encrypted', 'status', 'error_message', 'created_at', 'updated_at'])
            ->orderBy('id', 'desc')
            ->paginate($perPage);

        return $this->sendResponse(new SystemBackupCollection($backups), 'System backups retrieved successfully.');
    }

    /**
     * Trigger creation of a new full system backup.
     */
    public function store(Request $request): JsonResponse
    {
        $this->authorizeSuperAdmin();

        $user = Auth::user();

        try {
            $encryptionKey = $request->input('encryption_key'); // Optional request-supplied key override
            $backup = $this->backupService->createBackup($user, $encryptionKey);

            return $this->sendResponse(new SystemBackupResource($backup), 'Full system backup generated successfully.');
        } catch (\Throwable $e) {
            return $this->sendError('Failed to generate full system backup: ' . $e->getMessage(), 500);
        }
    }

    /**
     * View system backup details.
     */
    public function show(int $id): JsonResponse
    {
        $this->authorizeSuperAdmin();

        $backup = SystemBackup::with('user')->findOrFail($id);

        return $this->sendResponse(new SystemBackupResource($backup), 'System backup retrieved successfully.');
    }

    /**
     * Download completed and encrypted system backup.
     */
    public function download(int $id): BinaryFileResponse|JsonResponse
    {
        $this->authorizeSuperAdmin();

        $backup = SystemBackup::findOrFail($id);

        if ($backup->status === SystemBackup::STATUS_FAILED) {
            return $this->sendError('Failed backups cannot be downloaded.', 400);
        }

        $fullPath = storage_path('app/' . $backup->file_path);
        if (!File::exists($fullPath)) {
            return $this->sendError('Backup archive not found on disk.', 404);
        }

        return response()->download($fullPath, $backup->filename, [
            'Content-Type' => 'application/octet-stream',
        ]);
    }

    /**
     * Verify backup integrity and decryptability.
     */
    public function verify(Request $request, int $id): JsonResponse
    {
        $this->authorizeSuperAdmin();

        $backup = SystemBackup::findOrFail($id);
        $encryptionKey = $request->input('encryption_key');

        try {
            $result = $this->backupService->verifyBackup($backup, $encryptionKey);

            return $this->sendResponse($result, 'System backup integrity verified successfully.');
        } catch (\Throwable $e) {
            return $this->sendError('Backup verification failed: ' . $e->getMessage(), 422);
        }
    }

    /**
     * Delete system backup and its archive file.
     */
    public function destroy(int $id): JsonResponse
    {
        $this->authorizeSuperAdmin();

        $backup = SystemBackup::findOrFail($id);
        $fullPath = storage_path('app/' . $backup->file_path);

        // Canonical path validation preventing traversal
        $baseDir = realpath(storage_path('app/backups/system'));
        $realFile = realpath($fullPath);

        if ($realFile && $baseDir && str_starts_with($realFile, $baseDir)) {
            File::delete($realFile);
        }

        $backup->delete();

        return $this->sendSuccess('System backup deleted successfully.');
    }

    /**
     * Ensure the authenticated user is an active Super Admin.
     */
    private function authorizeSuperAdmin(): void
    {
        $user = Auth::user();
        if (!$user || !$user->hasRole(Role::SUPER_ADMIN) || (int) $user->status !== 1) {
            abort(403, 'Unauthorized. Super Admin privileges required.');
        }
    }
}
