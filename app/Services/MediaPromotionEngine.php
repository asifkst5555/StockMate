<?php

namespace App\Services;

use App\Exceptions\FilesystemDurabilityException;
use App\Exceptions\PathSecurityException;
use App\Exceptions\MediaStagingException;
use RuntimeException;

class MediaPromotionEngine
{
    public const QUARANTINE_DIR_PUBLIC = 'uploads/.quarantine_';
    public const QUARANTINE_DIR_PRIVATE = 'private/.quarantine_';

    protected DirectoryDurabilityHandler $durabilityHandler;
    protected ?MediaPromotionJournal $journal;
    protected string $publicRoot;
    protected string $privateRoot;

    public function __construct(
        ?DirectoryDurabilityHandler $durabilityHandler = null,
        ?MediaPromotionJournal $journal = null,
        ?string $publicRoot = null,
        ?string $privateRoot = null
    ) {
        $this->durabilityHandler = $durabilityHandler ?? new DirectoryDurabilityHandler();
        $this->journal = $journal;
        $this->publicRoot = $publicRoot ? rtrim($publicRoot, '/') : public_path('uploads');
        $this->privateRoot = $privateRoot ? rtrim($privateRoot, '/') : storage_path('app/private');
    }

    /**
     * Set active journal.
     */
    public function setJournal(MediaPromotionJournal $journal): void
    {
        $this->journal = $journal;
    }

    /**
     * Check whether two paths reside on the same filesystem device.
     */
    public function isSameDevice(string $pathA, string $pathB): bool
    {
        $checkA = file_exists($pathA) ? $pathA : dirname($pathA);
        $checkB = file_exists($pathB) ? $pathB : dirname($pathB);

        $statA = @stat($checkA);
        $statB = @stat($checkB);

        if ($statA === false || $statB === false) {
            // Cannot reliably determine; fail-safe to cross-device copying
            return false;
        }

        return $statA['dev'] === $statB['dev'];
    }

    /**
     * Quarantine an existing destination file prior to overwriting or promoting new media.
     * Writes INTENT_QUARANTINE, executes movement to isolation directory, writes QUARANTINED.
     *
     * @param string $destPath Absolute path to existing destination file
     * @param string $quarantineRoot Absolute root path for quarantine
     * @param string $relativePath Normalized relative path
     * @return string Quarantine path
     */
    public function quarantineFile(string $destPath, string $quarantineRoot, string $relativePath): string
    {
        if (!file_exists($destPath)) {
            return '';
        }

        $quarantineTarget = $quarantineRoot . '/' . ltrim($relativePath, '/');
        $quarantineDir = dirname($quarantineTarget);

        if (!is_dir($quarantineDir)) {
            if (!mkdir($quarantineDir, 0750, true) && !is_dir($quarantineDir)) {
                throw new RuntimeException("Failed to create quarantine directory: {$quarantineDir}");
            }
        }

        $hashBefore = hash_file('sha256', $destPath);

        if ($this->journal) {
            $this->journal->append(MediaPromotionJournal::EVENT_QUARANTINE_INTENT, [
                'source' => $destPath,
                'target' => $quarantineTarget,
                'sha256' => $hashBefore,
                'relative_path' => $relativePath,
            ]);
        }

        // Execute atomic move or copy+unlink
        $this->moveFileDurably($destPath, $quarantineTarget);

        if ($this->journal) {
            $this->journal->append(MediaPromotionJournal::EVENT_QUARANTINE_COMMITTED, [
                'source' => $destPath,
                'target' => $quarantineTarget,
                'sha256' => $hashBefore,
                'relative_path' => $relativePath,
            ]);
        }

        return $quarantineTarget;
    }

    /**
     * Promote a staged file into target destination.
     * Performs pre-promotion SHA-256 validation against expected hash,
     * writes INTENT_PROMOTE, executes atomic placement with directory sync,
     * writes PROMOTED.
     *
     * @param string $stagedPath Absolute path to verified staged file
     * @param string $destPath Absolute destination path
     * @param string $expectedHash Expected SHA-256 hash from manifest
     * @param int $fileMode Desired permissions (e.g. 0644 public, 0600 private)
     * @param int $dirMode Desired dir permissions (e.g. 0755 public, 0700 private)
     * @param string $relativePath Relative path for tracking
     */
    public function promoteFile(
        string $stagedPath,
        string $destPath,
        string $expectedHash,
        int $fileMode,
        int $dirMode,
        string $relativePath
    ): void {
        if (!file_exists($stagedPath)) {
            throw new RuntimeException("Staged source file does not exist: {$stagedPath}");
        }

        // Verify SHA-256 immediately before promotion
        $actualHash = hash_file('sha256', $stagedPath);
        if (!hash_equals($expectedHash, $actualHash)) {
            throw new RuntimeException("Pre-promotion checksum mismatch for {$relativePath}. Expected {$expectedHash}, found {$actualHash}");
        }

        $destDir = dirname($destPath);
        if (!is_dir($destDir)) {
            if (!mkdir($destDir, $dirMode, true) && !is_dir($destDir)) {
                throw new RuntimeException("Failed to create destination directory: {$destDir}");
            }
            $this->durabilityHandler->syncDirectory($destDir);
        }

        $sameDevice = $this->isSameDevice($stagedPath, $destPath);

        if ($this->journal) {
            $this->journal->append(MediaPromotionJournal::EVENT_PROMOTION_INTENT, [
                'source' => $stagedPath,
                'destination' => $destPath,
                'sha256' => $expectedHash,
                'relative_path' => $relativePath,
                'same_device' => $sameDevice,
                'file_mode' => sprintf('%04o', $fileMode),
            ]);
        }

        // Promote file
        if ($sameDevice) {
            // Atomic POSIX rename on same device
            if (!@rename($stagedPath, $destPath)) {
                throw new RuntimeException("Atomic rename failed from {$stagedPath} to {$destPath}");
            }
            @chmod($destPath, $fileMode);
            $this->durabilityHandler->syncDirectory($destDir);
        } else {
            // Cross-device: stream copy to temporary .part file in destDir, fsync, rename to destPath, sync directory
            $tempPart = $destPath . '.part.' . bin2hex(random_bytes(6));
            $this->copyStreamDurable($stagedPath, $tempPart, $fileMode);
            if (!@rename($tempPart, $destPath)) {
                @unlink($tempPart);
                throw new RuntimeException("Cross-device promotion rename failed from {$tempPart} to {$destPath}");
            }
            $this->durabilityHandler->syncDirectory($destDir);
            @unlink($stagedPath);
        }

        if ($this->journal) {
            $this->journal->append(MediaPromotionJournal::EVENT_PROMOTION_COMMITTED, [
                'destination' => $destPath,
                'sha256' => $expectedHash,
                'relative_path' => $relativePath,
            ]);
        }
    }

    /**
     * Move a file durably between paths (handles same-device rename or cross-device copy+unlink).
     */
    protected function moveFileDurably(string $source, string $target): void
    {
        $targetDir = dirname($target);
        if (!is_dir($targetDir)) {
            if (!mkdir($targetDir, 0750, true) && !is_dir($targetDir)) {
                throw new RuntimeException("Failed to create directory: {$targetDir}");
            }
        }

        if ($this->isSameDevice($source, $target)) {
            if (!@rename($source, $target)) {
                throw new RuntimeException("Failed to rename file from {$source} to {$target}");
            }
            $this->durabilityHandler->syncDirectory($targetDir);
            $this->durabilityHandler->syncDirectory(dirname($source));
        } else {
            $tempPart = $target . '.part.' . bin2hex(random_bytes(6));
            $this->copyStreamDurable($source, $tempPart, 0600);
            if (!@rename($tempPart, $target)) {
                @unlink($tempPart);
                throw new RuntimeException("Failed to rename part to {$target}");
            }
            $this->durabilityHandler->syncDirectory($targetDir);
            @unlink($source);
            $this->durabilityHandler->syncDirectory(dirname($source));
        }
    }

    /**
     * Stream copy file chunk-by-chunk with fsync and permission setting.
     */
    protected function copyStreamDurable(string $source, string $target, int $mode): void
    {
        $srcHandle = @fopen($source, 'rb');
        if ($srcHandle === false) {
            throw new RuntimeException("Failed to open source for streaming: {$source}");
        }

        $dstHandle = @fopen($target, 'wb');
        if ($dstHandle === false) {
            fclose($srcHandle);
            throw new RuntimeException("Failed to open target for writing: {$target}");
        }

        try {
            while (!feof($srcHandle)) {
                $buf = fread($srcHandle, 65536);
                if ($buf === false) {
                    throw new RuntimeException("Read error on source: {$source}");
                }
                if ($buf !== '') {
                    $written = fwrite($dstHandle, $buf);
                    if ($written !== strlen($buf)) {
                        throw new RuntimeException("Write error on target: {$target}");
                    }
                }
            }

            // Flush & Fsync destination
            $this->durabilityHandler->syncFile($dstHandle, $target);
        } finally {
            fclose($srcHandle);
            fclose($dstHandle);
        }

        @chmod($target, $mode);
    }

    /**
     * Roll back promoted files by:
     * 1. Identifying newly introduced media files from WAL journal or manifest.
     * 2. Safely removing only files conclusively proven to have been promoted by this restore and unmodified.
     * 3. Durably restoring pre-existing quarantined files back to their original destinations.
     * 4. Safely pruning only empty directories created by the restore within strict path boundaries.
     *
     * @param string $quarantineRoot Root quarantine directory
     * @param string $destRoot Destination root directory (e.g. publicRoot or privateRoot)
     * @param MediaPromotionJournal|null $journal Active WAL journal for ownership/hash evidence
     * @param array|null $manifest Backup manifest fallback if journal is missing or empty
     * @return array Detailed rollback report
     */
    public function rollbackQuarantine(
        string $quarantineRoot,
        string $destRoot,
        ?MediaPromotionJournal $journal = null,
        ?array $manifest = null
    ): array {
        $journal = $journal ?? $this->journal;
        $promotedCandidates = [];

        // 1. Gather promoted file evidence
        if ($journal !== null) {
            try {
                $events = $journal->readAll();
                foreach ($events as $entry) {
                    // Only consider actual committed promotions!
                    // Intent alone is NOT proof of promotion!
                    if (($entry['action'] ?? '') === MediaPromotionJournal::EVENT_PROMOTION_COMMITTED) {
                        $payload = $entry['payload'] ?? [];
                        $rel = $payload['relative_path'] ?? null;
                        $sha256 = $payload['sha256'] ?? null;
                        if ($rel && $sha256) {
                            $promotedCandidates[ltrim($rel, '/')] = [
                                'sha256' => (string) $sha256,
                                'source' => 'journal',
                            ];
                        }
                    }
                }
            } catch (\Throwable $jEx) {
                // If journal read throws (corrupted or unreadable), fall back to manifest
            }
        }

        // Fallback to manifest if journal evidence is empty or missing
        if (empty($promotedCandidates) && !empty($manifest)) {
            $mediaList = $manifest['media_checksums'] ?? $manifest['checksums']['media'] ?? [];
            foreach ($mediaList as $rel => $sha256) {
                if (is_string($rel) && is_string($sha256)) {
                    $promotedCandidates[ltrim($rel, '/')] = [
                        'sha256' => (string) $sha256,
                        'source' => 'manifest_fallback',
                    ];
                }
            }
        }

        $realDestRoot = realpath($destRoot);
        if ($realDestRoot === false && is_dir($destRoot)) {
            $realDestRoot = rtrim($destRoot, '/');
        }

        $newlyPromotedRemoved = [];
        $retainedAmbiguous = [];
        $quarantineRestored = [];
        $emptyDirsPruned = [];
        $errors = [];
        $allSuccess = true;

        // Phase 1: Conclusively proven new media removal
        if ($realDestRoot && is_dir($realDestRoot)) {
            foreach ($promotedCandidates as $rel => $meta) {
                $expectedHash = $meta['sha256'];

                // If file exists in quarantine, it was an overwritten pre-existing file!
                // It will be restored in Phase 2 from quarantine. Do NOT unlink it here!
                $qPath = $quarantineRoot . '/' . $rel;
                if (file_exists($qPath)) {
                    continue;
                }

                // Path security check
                try {
                    $targetPath = $this->assertSafeDestinationPath($rel, $realDestRoot);
                } catch (\Throwable $pathEx) {
                    $retainedAmbiguous[] = [
                        'file' => $rel,
                        'reason' => 'path_security_violation: ' . $pathEx->getMessage(),
                    ];
                    $allSuccess = false;
                    continue;
                }

                // If target file doesn't exist, it was never placed or already cleaned
                if (!file_exists($targetPath) && !is_link($targetPath)) {
                    continue;
                }

                // Check for symlinks - never follow or delete symlink targets
                if (is_link($targetPath)) {
                    $retainedAmbiguous[] = [
                        'file' => $rel,
                        'reason' => 'symlink_detected',
                    ];
                    $allSuccess = false;
                    continue;
                }

                // Verify hash against current contents
                $actualHash = @hash_file('sha256', $targetPath);
                if ($actualHash === false || !hash_equals($expectedHash, $actualHash)) {
                    $retainedAmbiguous[] = [
                        'file' => $rel,
                        'reason' => 'hash_mismatch_or_modified',
                        'expected_hash' => $expectedHash,
                        'actual_hash' => $actualHash ?: 'unreadable',
                    ];
                    $allSuccess = false;
                    continue;
                }

                // Conclusively proven new file matching exact restore hash
                if (@unlink($targetPath)) {
                    $newlyPromotedRemoved[] = $rel;
                    // Prune only empty directories created by failed restore up to destRoot
                    $this->pruneEmptyParentDirectories(dirname($targetPath), $realDestRoot, $emptyDirsPruned);
                } else {
                    $errors[] = "Failed to unlink newly promoted file: {$targetPath}";
                    $allSuccess = false;
                }
            }
        }

        // Phase 2: Restore pre-existing files from quarantine
        if (is_dir($quarantineRoot)) {
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($quarantineRoot, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST
            );

            foreach ($iterator as $item) {
                if ($item->isFile()) {
                    $qPath = $item->getPathname();
                    $rel = ltrim(substr($qPath, strlen($quarantineRoot)), '/');

                    try {
                        $destPath = $this->assertSafeDestinationPath($rel, $realDestRoot ?: $destRoot);
                    } catch (\Throwable $pathEx) {
                        $errors[] = "Quarantine restore security violation for {$rel}: " . $pathEx->getMessage();
                        $allSuccess = false;
                        continue;
                    }

                    if ($this->journal) {
                        try {
                            $this->journal->append(MediaPromotionJournal::EVENT_ROLLBACK_INTENT, [
                                'quarantine_source' => $qPath,
                                'restore_dest' => $destPath,
                                'relative_path' => $rel,
                            ]);
                        } catch (\Throwable $e) {}
                    }

                    $destDir = dirname($destPath);
                    if (!is_dir($destDir)) {
                        @mkdir($destDir, 0755, true);
                    }

                    try {
                        $this->moveFileDurably($qPath, $destPath);
                        $quarantineRestored[] = $rel;

                        if ($this->journal) {
                            try {
                                $this->journal->append(MediaPromotionJournal::EVENT_ROLLBACK_COMMITTED, [
                                    'quarantine_source' => $qPath,
                                    'restore_dest' => $destPath,
                                    'relative_path' => $rel,
                                ]);
                            } catch (\Throwable $e) {}
                        }
                    } catch (\Throwable $mEx) {
                        $errors[] = "Failed to move quarantined file {$qPath} to {$destPath}: " . $mEx->getMessage();
                        $allSuccess = false;
                    }
                }
            }
        }

        return [
            'success' => $allSuccess && empty($errors),
            'quarantine_restored' => $quarantineRestored,
            'newly_promoted_removed' => $newlyPromotedRemoved,
            'retained_ambiguous' => $retainedAmbiguous,
            'empty_directories_pruned' => $emptyDirsPruned,
            'errors' => $errors,
        ];
    }

    /**
     * Assert that a relative path stays strictly contained within the real destination root.
     * Rejects null bytes, Windows paths, directory traversal, and symlink escapes.
     *
     * @param string $relativePath
     * @param string $realDestRoot
     * @return string
     * @throws PathSecurityException
     */
    public function assertSafeDestinationPath(string $relativePath, string $realDestRoot): string
    {
        if (str_contains($relativePath, "\0")) {
            throw new PathSecurityException("Null byte detected in path: '{$relativePath}'");
        }

        if (preg_match('/^[a-zA-Z]:/', $relativePath) || str_starts_with($relativePath, '\\\\')) {
            throw new PathSecurityException("Windows drive letters or UNC paths are strictly forbidden: '{$relativePath}'");
        }

        $segments = explode('/', str_replace('\\', '/', $relativePath));
        foreach ($segments as $seg) {
            if ($seg === '..') {
                throw new PathSecurityException("Directory traversal '..' detected in path: '{$relativePath}'");
            }
            if ($seg === '.') {
                throw new PathSecurityException("Relative segment '.' detected in path: '{$relativePath}'");
            }
        }

        $normalizedRel = implode('/', array_filter($segments, fn($s) => $s !== ''));
        if ($normalizedRel === '') {
            throw new PathSecurityException("Empty path resolved for destination: '{$relativePath}'");
        }

        $target = rtrim($realDestRoot, '/') . '/' . $normalizedRel;

        // Verify boundary containment
        $expectedPrefix = rtrim($realDestRoot, '/') . '/';
        if (!str_starts_with($target, $expectedPrefix)) {
            throw new PathSecurityException("Path escape boundary violation: '{$target}' outside '{$realDestRoot}'");
        }

        // Symlink inspection along existing path components
        $current = rtrim($realDestRoot, '/');
        foreach ($segments as $seg) {
            if ($seg === '') {
                continue;
            }
            $current .= '/' . $seg;
            if (is_link($current)) {
                throw new PathSecurityException("Symlink detected in path component: '{$current}'");
            }
            if (file_exists($current)) {
                $stat = @lstat($current);
                if ($stat && (($stat['mode'] & 0120000) === 0120000)) {
                    throw new PathSecurityException("Symlink detected via lstat in path component: '{$current}'");
                }
            }
        }

        return $target;
    }

    /**
     * Prune empty directories up to the destination root.
     * Never deletes the destination root itself.
     *
     * @param string $dir
     * @param string $realDestRoot
     * @param array $emptyDirsPruned
     */
    protected function pruneEmptyParentDirectories(string $dir, string $realDestRoot, array &$emptyDirsPruned): void
    {
        $normalizedRoot = rtrim($realDestRoot, '/');
        $current = rtrim($dir, '/');

        while ($current !== $normalizedRoot && str_starts_with($current, $normalizedRoot . '/')) {
            if (!is_dir($current)) {
                break;
            }

            $entries = @scandir($current);
            if ($entries === false) {
                break;
            }

            // Only . and ..
            $nonDots = array_filter($entries, fn($e) => $e !== '.' && $e !== '..');
            if (count($nonDots) === 0) {
                if (@rmdir($current)) {
                    $emptyDirsPruned[] = $current;
                    $current = dirname($current);
                } else {
                    break;
                }
            } else {
                break;
            }
        }
    }

    /**
     * Purge quarantine directory permanently after successful database commit.
     */
    public function purgeQuarantine(string $quarantineRoot): void
    {
        if (!is_dir($quarantineRoot)) {
            return;
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($quarantineRoot, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($iterator as $item) {
            if ($item->isDir()) {
                @rmdir($item->getPathname());
            } else {
                @unlink($item->getPathname());
            }
        }
        @rmdir($quarantineRoot);
    }
}
