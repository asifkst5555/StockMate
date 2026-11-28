<?php

namespace App\Services;

use App\Enums\DurabilityState;
use App\Exceptions\FilesystemDurabilityException;
use Illuminate\Support\Facades\Log;

class DirectoryDurabilityHandler
{
    /**
     * Executes atomic directory synchronization with strict POSIX error classification.
     *
     * In Linux filesystems (ext4, XFS, Btrfs, virtiofs), fsync on a directory file descriptor
     * forces dirty dentry and inode metadata to persistent storage.
     * On macOS (Darwin APFS), fsync on a directory handle returns EINVAL (Invalid argument)
     * by VFS design because APFS journals metadata transactions automatically.
     *
     * CRITICAL SAFETY RULE:
     * Never classify every Darwin failure as unsupported.
     * EIO (Input/output error), ENOSPC (No space left), EROFS (Read-only filesystem)
     * represent genuine hardware or storage controller failures and must FAIL CLOSED!
     *
     * @param string $dirPath
     * @return DurabilityState
     * @throws FilesystemDurabilityException
     */
    public function syncDirectory(string $dirPath): DurabilityState
    {
        if (!is_dir($dirPath)) {
            throw new FilesystemDurabilityException("Target is not a valid directory for sync: {$dirPath}");
        }

        $handle = @fopen($dirPath, 'r');
        if ($handle === false) {
            $err = error_get_last()['message'] ?? 'Unknown error';
            throw new FilesystemDurabilityException("Cannot open directory for synchronization: {$dirPath} ({$err})");
        }

        try {
            $success = @fsync($handle);
            fclose($handle);

            if ($success) {
                return DurabilityState::VERIFIED_HARDWARE_DURABLE;
            }

            $lastErr = error_get_last()['message'] ?? '';

            // Check for genuine I/O, device space, or read-only filesystem errors FIRST
            if ($this->isFatalIoError($lastErr)) {
                throw new FilesystemDurabilityException("Directory fsync failed with fatal I/O error: {$dirPath} ({$lastErr})");
            }

            // Check if platform/VFS explicitly rejects directory fsync by design
            if ($this->isUnsupportedPlatformVfs($lastErr)) {
                Log::notice("Directory fsync unsupported on platform/VFS. Relying on filesystem journal: {$dirPath}");
                return DurabilityState::BEST_EFFORT_JOURNALING_DEPENDENT;
            }

            // Any unclassified error fails closed
            throw new FilesystemDurabilityException("Directory fsync failed with unclassified error: {$dirPath} ({$lastErr})");
        } catch (\Throwable $e) {
            if (is_resource($handle)) {
                @fclose($handle);
            }
            throw $e;
        }
    }

    /**
     * Executes atomic file flush and synchronization with explicit error detection.
     *
     * @param resource $fileHandle
     * @param string $filePath
     * @throws FilesystemDurabilityException
     */
    public function syncFile($fileHandle, string $filePath): void
    {
        if (!is_resource($fileHandle)) {
            throw new FilesystemDurabilityException("Invalid resource provided for file synchronization: {$filePath}");
        }

        $flushSuccess = fflush($fileHandle);
        if (!$flushSuccess) {
            $err = error_get_last()['message'] ?? 'Unknown error';
            throw new FilesystemDurabilityException("File fflush failed for '{$filePath}': {$err}");
        }

        $success = @fsync($fileHandle);

        if (!$success) {
            $err = error_get_last()['message'] ?? 'Unknown error';
            throw new FilesystemDurabilityException("File fsync failed for '{$filePath}': {$err}");
        }
    }

    /**
     * Identifies genuine storage controller, hardware, or capacity errors.
     */
    public function isFatalIoError(string $errorMessage): bool
    {
        $fatalPatterns = [
            'Input/output error',
            'No space left on device',
            'Read-only file system',
            'Permission denied',
            'Device or resource busy',
            'Stale file handle',
        ];

        foreach ($fatalPatterns as $pattern) {
            if (stripos($errorMessage, $pattern) !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * Identifies known VFS design exceptions where directory fsync is not supported by libc/kernel.
     */
    public function isUnsupportedPlatformVfs(string $errorMessage): bool
    {
        if (PHP_OS_FAMILY === 'Darwin') {
            if (stripos($errorMessage, 'Invalid argument') !== false || stripos($errorMessage, 'Operation not supported') !== false) {
                return true;
            }
        }

        if (PHP_OS_FAMILY === 'Windows') {
            if (stripos($errorMessage, 'Inappropriate ioctl') !== false || stripos($errorMessage, 'Bad file descriptor') !== false) {
                return true;
            }
        }

        return false;
    }
}
