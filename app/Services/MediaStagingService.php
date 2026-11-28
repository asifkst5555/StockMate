<?php

namespace App\Services;

use App\Exceptions\FilesystemDurabilityException;
use App\Exceptions\MediaStagingException;
use App\Exceptions\PathSecurityException;
use ZipArchive;
use Illuminate\Support\Facades\File;

class MediaStagingService
{
    public const MAX_FILE_COUNT = 100000;
    public const MAX_SINGLE_FILE_SIZE = 104857600; // 100 MB
    public const MAX_UNCOMPRESSED_SIZE = 1073741824; // 1 GB
    public const MAX_COMPRESSION_RATIO = 50.0;

    protected int $maxFileCount = self::MAX_FILE_COUNT;
    protected int $maxSingleFileSize = self::MAX_SINGLE_FILE_SIZE;
    protected int $maxUncompressedSize = self::MAX_UNCOMPRESSED_SIZE;
    protected float $maxCompressionRatio = self::MAX_COMPRESSION_RATIO;
    protected DirectoryDurabilityHandler $durabilityHandler;

    public function __construct(
        ?DirectoryDurabilityHandler $durabilityHandler = null,
        int $maxFileCount = self::MAX_FILE_COUNT,
        int $maxSingleFileSize = self::MAX_SINGLE_FILE_SIZE,
        int $maxUncompressedSize = self::MAX_UNCOMPRESSED_SIZE,
        float $maxCompressionRatio = self::MAX_COMPRESSION_RATIO
    ) {
        $this->durabilityHandler = $durabilityHandler ?? new DirectoryDurabilityHandler();
        $this->maxFileCount = $maxFileCount;
        $this->maxSingleFileSize = $maxSingleFileSize;
        $this->maxUncompressedSize = $maxUncompressedSize;
        $this->maxCompressionRatio = $maxCompressionRatio;
    }

    /**
     * Validates that a relative path conforms strictly to canonical media paths without traversals or symlinks.
     *
     * Format rules:
     * - Must start with 'media/'
     * - Relative path must match ^[a-zA-Z0-9_\-\.\/]+$
     * - Must not contain null bytes (\0)
     * - Must not contain empty segments (//)
     * - Must not contain whitespace segments (/ /)
     * - Must not contain traversal tokens (..)
     * - Must not contain Windows drive letters (C:) or UNC prefixes (\\)
     *
     * @param string $relativePath
     * @param string $baseDir
     * @return string Normalized target absolute path
     * @throws PathSecurityException
     */
    public function assertStrictCanonicalPath(string $relativePath, string $baseDir): string
    {
        // 1. Reject null bytes
        if (str_contains($relativePath, "\0")) {
            throw new PathSecurityException("Null byte detected in path: '{$relativePath}'");
        }

        // 2. Reject Windows drive letters and UNC paths
        if (preg_match('/^[a-zA-Z]:/', $relativePath) || str_starts_with($relativePath, '\\\\')) {
            throw new PathSecurityException("Windows drive letters or UNC paths are strictly forbidden: '{$relativePath}'");
        }

        // 3. Must begin with 'media/' prefix
        if (!str_starts_with($relativePath, 'media/')) {
            throw new PathSecurityException("Path must begin with 'media/' prefix: '{$relativePath}'");
        }

        // 4. Segment-level inspection
        $segments = explode('/', $relativePath);
        foreach ($segments as $seg) {
            if ($seg === '') {
                throw new PathSecurityException("Empty path segment (consecutive slashes) detected: '{$relativePath}'");
            }
            if (trim($seg) === '') {
                throw new PathSecurityException("Whitespace-only path segment detected: '{$relativePath}'");
            }
            if ($seg === '..') {
                throw new PathSecurityException("Directory traversal token '..' detected: '{$relativePath}'");
            }
            if ($seg === '.') {
                throw new PathSecurityException("Current directory token '.' detected: '{$relativePath}'");
            }
        }

        // 5. Character set enforcement
        if (!preg_match('/^[a-zA-Z0-9_\-\.\/]+$/', $relativePath)) {
            throw new PathSecurityException("Disallowed characters detected in path: '{$relativePath}'");
        }

        $realBase = realpath($baseDir);
        if ($realBase === false) {
            throw new PathSecurityException("Base directory does not exist or cannot be resolved: '{$baseDir}'");
        }

        // 6. Symlink inspection along existing path components
        $currentPath = $realBase;
        foreach ($segments as $seg) {
            $nextPath = $currentPath . '/' . $seg;
            if (file_exists($nextPath) || is_link($nextPath)) {
                if (is_link($nextPath)) {
                    throw new PathSecurityException("Symlink detected in path component: '{$nextPath}'");
                }
                $stat = @lstat($nextPath);
                if ($stat && (($stat['mode'] & 0120000) === 0120000)) {
                    throw new PathSecurityException("Symlink detected via lstat in path component: '{$nextPath}'");
                }
            }
            $currentPath = $nextPath;
        }

        // 7. Strict boundary containment check
        if (!str_starts_with($currentPath, $realBase . '/')) {
            throw new PathSecurityException("Path escape boundary violation: '{$currentPath}' outside '{$realBase}'");
        }

        return $currentPath;
    }

    /**
     * Extracts media files from a decrypted backup ZIP into a private staging directory
     * and performs strict per-file size and SHA-256 verification against the backup manifest.
     *
     * @param string $decryptedZipPath Path to raw decrypted backup archive.
     * @param string $stagingDir Dedicated staging directory (e.g. storage/app/private/temp_restore_{uid}/staged)
     * @param array $manifest Parsed manifest.json array
     * @return array Summary of staged files [staged_count, total_bytes, verified_files]
     * @throws MediaStagingException
     * @throws PathSecurityException
     * @throws FilesystemDurabilityException
     */
    public function stageAndVerifyMedia(string $decryptedZipPath, string $stagingDir, array $manifest): array
    {
        if (!file_exists($decryptedZipPath)) {
            throw new MediaStagingException("Decrypted backup archive not found: {$decryptedZipPath}");
        }

        // 1. Resolve Expected Checksums from Manifest (Source of truth: SystemBackupService::createBackup)
        $expectedMediaChecksums = $manifest['media_checksums'] ?? ($manifest['checksums']['media'] ?? null);

        if (!is_array($expectedMediaChecksums)) {
            throw new MediaStagingException("Manifest is missing required media checksum metadata (media_checksums).");
        }

        $expectedMediaSizes = $manifest['media_sizes'] ?? [];

        // 2. Prepare and Isolate Staging Directory
        if (!File::isDirectory($stagingDir)) {
            File::makeDirectory($stagingDir, 0700, true); // Private base permissions
        }

        $realStagingDir = realpath($stagingDir);
        if ($realStagingDir === false) {
            throw new MediaStagingException("Failed to resolve realpath for staging directory: {$stagingDir}");
        }

        $zip = new ZipArchive();
        $status = $zip->open($decryptedZipPath);
        if ($status !== true) {
            throw new MediaStagingException("Failed to open backup ZIP archive (code {$status}): {$decryptedZipPath}");
        }

        $numFiles = $zip->numFiles;
        if ($numFiles > $this->maxFileCount) {
            $zip->close();
            throw new MediaStagingException("Archive entry count ({$numFiles}) exceeds maximum allowed limit of {$this->maxFileCount}");
        }

        $stagedCount = 0;
        $totalBytes = 0;
        $verifiedFiles = [];
        $stagedEntries = [];
        $stagedDirectories = [];

        try {
            for ($i = 0; $i < $numFiles; $i++) {
                $stat = $zip->statIndex($i);
                if ($stat === false) {
                    continue;
                }

                $entryName = $stat['name'];

                // Only stage files located under media/
                if (!str_starts_with($entryName, 'media/')) {
                    continue;
                }

                // Check 1: Archive-level Symlink Entry Rejection
                // Using getExternalAttributesIndex to inspect Unix mode
                $opsys = null;
                $attr = null;
                if ($zip->getExternalAttributesIndex($i, $opsys, $attr)) {
                    $unixMode = ($attr >> 16) & 0170000;
                    if ($unixMode === 0120000) {
                        throw new PathSecurityException("Archive-level symlink entry rejected: '{$entryName}'");
                    }
                }

                // Check 2: Skip Pure Directory Entries (record directory to prevent collision)
                if (str_ends_with($entryName, '/')) {
                    $cleanDirEntry = rtrim($entryName, '/');
                    if (isset($stagedEntries[$cleanDirEntry])) {
                        throw new PathSecurityException("Path collision: Directory entry '{$entryName}' collides with existing file entry.");
                    }
                    $stagedDirectories[$cleanDirEntry] = true;
                    continue;
                }

                // Check 3: Duplicate Normalized Archive Entry Rejection
                if (isset($stagedEntries[$entryName])) {
                    throw new MediaStagingException("Duplicate archive entry rejected: '{$entryName}'");
                }

                // Check 4: File/Directory Path Collision Rejection
                if (isset($stagedDirectories[$entryName])) {
                    throw new PathSecurityException("Path collision: File entry '{$entryName}' collides with previously defined directory entry.");
                }

                // Check 5: Declared Single File Size Limit
                $declaredSize = $stat['size'] ?? 0;
                $compSize = $stat['comp_size'] ?? 0;
                if ($declaredSize > $this->maxSingleFileSize) {
                    throw new MediaStagingException("Media entry '{$entryName}' exceeds single file size limit ({$this->maxSingleFileSize} bytes).");
                }

                // Check 6: Suspicious Compression Ratio (Zip Bomb Protection)
                if ($declaredSize > 1048576 && $compSize > 0) {
                    $ratio = $declaredSize / $compSize;
                    if ($ratio > $this->maxCompressionRatio) {
                        throw new MediaStagingException("Suspicious compression ratio ({$ratio}:1) for media entry: {$entryName}");
                    }
                }

                // Check 7: Strict Path Canonicalization
                $targetPath = $this->assertStrictCanonicalPath($entryName, $realStagingDir);

                // Prevent overwriting any pre-existing file in the staging directory
                if (file_exists($targetPath)) {
                    throw new MediaStagingException("Staging target file already exists on disk: {$targetPath}");
                }

                // Ensure Parent Directory with Proper Private/Public Permissions
                $isPrivateTenantDoc = str_starts_with($entryName, 'media/storage/app/private/');
                $parentDirMode = $isPrivateTenantDoc ? 0700 : 0755;
                $fileMode = $isPrivateTenantDoc ? 0600 : 0644;

                $targetParent = dirname($targetPath);
                if (!is_dir($targetParent)) {
                    if (!mkdir($targetParent, $parentDirMode, true) && !is_dir($targetParent)) {
                        throw new MediaStagingException("Failed to create parent directory: {$targetParent}");
                    }
                    $this->durabilityHandler->syncDirectory($targetParent);
                }

                // Open Stream from ZIP
                $fpIn = $zip->getStream($entryName);
                if (!$fpIn) {
                    throw new MediaStagingException("Failed to read stream for zip entry: {$entryName}");
                }

                // Open Target File in Atomic Exclusive Create Mode ('xb')
                $fpOut = @fopen($targetPath, 'xb');
                if (!$fpOut) {
                    fclose($fpIn);
                    $err = error_get_last()['message'] ?? 'Unable to create file';
                    throw new MediaStagingException("Failed to open staging target for writing (exclusive create failed): {$targetPath} ({$err})");
                }

                // Stream Copy with In-Flight Byte Counting
                $streamedBytes = 0;
                $chunkSize = 65536; // 64 KB
                $writeFailed = false;
                $writeError = null;

                try {
                    while (!feof($fpIn)) {
                        $buffer = fread($fpIn, $chunkSize);
                        if ($buffer === false) {
                            throw new MediaStagingException("Error reading stream chunk from zip entry: {$entryName}");
                        }
                        if ($buffer === '') {
                            continue;
                        }

                        $bytesWritten = fwrite($fpOut, $buffer);
                        if ($bytesWritten === false || $bytesWritten !== strlen($buffer)) {
                            $err = error_get_last()['message'] ?? 'Write failed';
                            throw new FilesystemDurabilityException("Failed to write buffer to staging file '{$targetPath}': {$err}");
                        }

                        $streamedBytes += $bytesWritten;

                        // Check 8: Enforce Single File Stream Limit
                        if ($streamedBytes > $this->maxSingleFileSize) {
                            throw new MediaStagingException("Streamed bytes ({$streamedBytes}) exceeded maximum single file size limit for entry: {$entryName}");
                        }

                        // Check 9: Enforce Cumulative Total Uncompressed Size Limit
                        if (($totalBytes + $streamedBytes) > $this->maxUncompressedSize) {
                            throw new MediaStagingException("Cumulative staged bytes exceeded maximum total uncompressed size limit ({$this->maxUncompressedSize} bytes).");
                        }
                    }

                    // Check 10: Explicit File Flush & Fsync Durability
                    $this->durabilityHandler->syncFile($fpOut, $targetPath);
                } catch (\Throwable $streamEx) {
                    $writeFailed = true;
                    $writeError = $streamEx;
                } finally {
                    fclose($fpOut);
                    fclose($fpIn);

                    // Failure Cleanup: If stream or fsync failed, immediately unlink incomplete file
                    if ($writeFailed) {
                        if (file_exists($targetPath)) {
                            @unlink($targetPath);
                        }
                        throw $writeError;
                    }
                }

                // Check 11: Set Differentiated POSIX Permissions
                chmod($targetPath, $fileMode);

                // Sync Parent Directory to Persist Dentry
                $this->durabilityHandler->syncDirectory($targetParent);

                // Check 12: Verify File Size Against Manifest (if provided) or Archive Header
                $actualSize = filesize($targetPath);
                if (isset($expectedMediaSizes[$entryName]) && $actualSize !== $expectedMediaSizes[$entryName]) {
                    @unlink($targetPath);
                    throw new MediaStagingException("Media file size mismatch for '{$entryName}'. Expected: {$expectedMediaSizes[$entryName]}, Actual: {$actualSize}");
                }
                if ($actualSize !== $declaredSize) {
                    @unlink($targetPath);
                    throw new MediaStagingException("Media file size mismatch against zip header for '{$entryName}'. Declared: {$declaredSize}, Actual: {$actualSize}");
                }

                // Check 13: Mandatory SHA-256 Checksum Verification
                $actualHash = hash_file('sha256', $targetPath);
                $expectedHash = $expectedMediaChecksums[$entryName] ?? null;

                if ($expectedHash === null) {
                    @unlink($targetPath);
                    throw new MediaStagingException("Missing expected SHA-256 checksum in manifest for extracted file: '{$entryName}'");
                }

                if ($actualHash !== $expectedHash) {
                    @unlink($targetPath);
                    throw new MediaStagingException("Media checksum mismatch for '{$entryName}'. Expected: {$expectedHash}, Actual: {$actualHash}");
                }

                $stagedCount++;
                $totalBytes += $actualSize;
                $stagedEntries[$entryName] = true;
                $verifiedFiles[$entryName] = [
                    'path' => $targetPath,
                    'size' => $actualSize,
                    'sha256' => $actualHash,
                    'is_private' => $isPrivateTenantDoc,
                    'permissions' => substr(sprintf('%o', fileperms($targetPath)), -4),
                ];
            }

            // Sync the root staging directory
            $this->durabilityHandler->syncDirectory($realStagingDir);

            // Check 14: Verify that all expected media in manifest was actually staged
            foreach ($expectedMediaChecksums as $expectedRelPath => $expHash) {
                if (!isset($verifiedFiles[$expectedRelPath])) {
                    throw new MediaStagingException("Missing required media file from archive manifest: '{$expectedRelPath}'");
                }
            }

            return [
                'staged_count' => $stagedCount,
                'total_bytes' => $totalBytes,
                'verified_files' => $verifiedFiles,
            ];
        } finally {
            $zip->close();
        }
    }
}
