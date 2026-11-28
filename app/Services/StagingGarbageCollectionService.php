<?php

namespace App\Services;

use App\Exceptions\PathSecurityException;
use App\Models\SystemRestoreAudit;
use Carbon\Carbon;
use Illuminate\Support\Facades\File;
use RuntimeException;

class StagingGarbageCollectionService
{
    public const MINIMUM_STALE_GRACE_PERIOD_SECONDS = 7200; // 2 hours

    protected RestoreWriterLock $lock;
    protected RestoreOperationalGuard $guard;
    protected string $privateDir;
    protected string $uploadsDir;

    public function __construct(
        ?RestoreWriterLock $lock = null,
        ?RestoreOperationalGuard $guard = null,
        ?string $privateDir = null,
        ?string $uploadsDir = null
    ) {
        $this->lock = $lock ?? new RestoreWriterLock();
        $this->guard = $guard ?? new RestoreOperationalGuard();
        $this->privateDir = $privateDir ? rtrim($privateDir, '/') : storage_path('app/private');
        $this->uploadsDir = $uploadsDir ? rtrim($uploadsDir, '/') : public_path('uploads');
    }

    /**
     * Evaluate temporary, staging, and quarantine artifacts for stale status.
     * This evaluation is strictly non-destructive (dry-run only).
     *
     * @return array
     */
    public function evaluateStaleArtifacts(): array
    {
        // 1. Refuse evaluation if lock is held or quiescence is active
        if ($this->lock->isAcquired()) {
            $owner = $this->lock->getActiveLockMetadata()['pid'] ?? ($this->lock->getOwnerUid() ?? 'active_process');
            throw new RuntimeException("Garbage collection evaluation refused: Active writer lock is held by PID/Owner {$owner}");
        }

        if ($this->guard->isQuiescingOrQuiesced()) {
            throw new RuntimeException("Garbage collection evaluation refused: System is currently in operational quiescence.");
        }

        // 2. Refuse evaluation if unresolved recovery exists
        $unresolvedUids = $this->discoverUnresolvedRecoveryUids();
        if (!empty($unresolvedUids)) {
            throw new RuntimeException("Garbage collection evaluation refused: Unresolved restore or crash recovery operations detected (UIDs: " . implode(', ', array_slice($unresolvedUids, 0, 5)) . ").");
        }

        $results = [
            'mode' => 'dry_run_only',
            'execution_authorized' => false,
            'timestamp' => Carbon::now()->toIso8601String(),
            'grace_period_seconds' => self::MINIMUM_STALE_GRACE_PERIOD_SECONDS,
            'artifacts' => [],
            'summary' => [
                'total_scanned' => 0,
                'total_protected_grace_period' => 0,
                'total_protected_active_operation' => 0,
                'total_protected_unresolved_wal' => 0,
                'total_stale_candidates' => 0,
                'reclaimable_bytes' => 0,
            ],
        ];

        // 1. Scan storage/app/private/
        $this->scanPrivateStagingAndTemp($results);

        // 2. Scan public/uploads/ quarantine directories
        $this->scanPublicQuarantine($results);

        return $results;
    }

    /**
     * Scan storage/app/private/ for staging dirs, temp extraction dirs, and temp zips.
     */
    protected function scanPrivateStagingAndTemp(array &$results): void
    {
        if (!is_dir($this->privateDir)) {
            return;
        }

        $entries = @scandir($this->privateDir) ?: [];
        $now = time();

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..' || $entry === 'journals' || $entry === 'locks') {
                continue;
            }

            $isCandidate = false;
            $type = 'unknown';

            if (preg_match('/^staging_media_(.+)$/', $entry, $m)) {
                $isCandidate = true;
                $type = 'staging_media_dir';
            } elseif (preg_match('/^temp_restore_(.+)$/', $entry, $m)) {
                $isCandidate = true;
                $type = 'temp_restore_dir';
            } elseif (preg_match('/^temp_backup_(.+)\.zip$/', $entry, $m)) {
                $isCandidate = true;
                $type = 'temp_backup_zip';
            } elseif (preg_match('/^temp_decrypted_(.+)\.zip$/', $entry, $m)) {
                $isCandidate = true;
                $type = 'temp_decrypted_zip';
            } elseif (preg_match('/^\.quarantine_(.+)$/', $entry, $m)) {
                $isCandidate = true;
                $type = 'private_quarantine_dir';
            }

            if (!$isCandidate) {
                continue;
            }

            $fullPath = $this->privateDir . '/' . $entry;
            $this->evaluateArtifactPath($fullPath, $type, $entry, $now, $results);
        }
    }

    /**
     * Scan public/uploads/ for .quarantine_* directories.
     */
    protected function scanPublicQuarantine(array &$results): void
    {
        if (!is_dir($this->uploadsDir)) {
            return;
        }

        $entries = @scandir($this->uploadsDir) ?: [];
        $now = time();

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            if (preg_match('/^\.quarantine_(.+)$/', $entry)) {
                $fullPath = $this->uploadsDir . '/' . $entry;
                $this->evaluateArtifactPath($fullPath, 'public_quarantine_dir', $entry, $now, $results);
            }
        }
    }

    /**
     * Evaluate a single artifact path against grace period, active operation, and containment.
     */
    protected function evaluateArtifactPath(
        string $fullPath,
        string $type,
        string $entryName,
        int $now,
        array &$results
    ): void {
        // Enforce strict path containment
        try {
            $this->assertStrictContainment($fullPath);
        } catch (PathSecurityException $e) {
            $results['artifacts'][] = [
                'path' => $fullPath,
                'entry' => $entryName,
                'type' => $type,
                'classification' => 'RETAIN_SECURITY_VIOLATION',
                'eligible_for_prune' => false,
                'reason' => 'Path security violation: ' . $e->getMessage(),
            ];
            return;
        }

        $mtime = @filemtime($fullPath) ?: $now;
        $ageSeconds = max(0, $now - $mtime);
        $size = $this->calculateArtifactSize($fullPath);
        $sha256 = is_file($fullPath) ? @hash_file('sha256', $fullPath) : null;

        $results['summary']['total_scanned']++;

        // 1. Grace period check (strict 2-hour minimum)
        if ($ageSeconds < self::MINIMUM_STALE_GRACE_PERIOD_SECONDS) {
            $results['summary']['total_protected_grace_period']++;
            $results['artifacts'][] = [
                'path' => $fullPath,
                'entry' => $entryName,
                'type' => $type,
                'size_bytes' => $size,
                'sha256' => $sha256,
                'mtime' => date('c', $mtime),
                'age_seconds' => $ageSeconds,
                'classification' => 'PROTECTED_WITHIN_GRACE_PERIOD',
                'eligible_for_prune' => false,
                'reason' => "Modified within 2-hour grace period (Age: " . round($ageSeconds / 60, 1) . " mins). Protected against racing.",
            ];
            return;
        }

        // 2. Active WAL check
        if ($this->hasAssociatedActiveWal($entryName)) {
            $results['summary']['total_protected_unresolved_wal']++;
            $results['artifacts'][] = [
                'path' => $fullPath,
                'entry' => $entryName,
                'type' => $type,
                'size_bytes' => $size,
                'sha256' => $sha256,
                'mtime' => date('c', $mtime),
                'age_seconds' => $ageSeconds,
                'classification' => 'PROTECTED_UNRESOLVED_WAL',
                'eligible_for_prune' => false,
                'reason' => "Associated with an unresolved WAL journal. Protected until recovery resolves.",
            ];
            return;
        }

        // 3. Active audit check
        if ($this->hasAssociatedActiveAudit($entryName)) {
            $results['summary']['total_protected_active_operation']++;
            $results['artifacts'][] = [
                'path' => $fullPath,
                'entry' => $entryName,
                'type' => $type,
                'size_bytes' => $size,
                'sha256' => $sha256,
                'mtime' => date('c', $mtime),
                'age_seconds' => $ageSeconds,
                'classification' => 'PROTECTED_ACTIVE_OPERATION',
                'eligible_for_prune' => false,
                'reason' => "Associated with an active or pending restore audit.",
            ];
            return;
        }

        // Artifact is older than 2 hours and has no active locks, audits, or journals
        $results['summary']['total_stale_candidates']++;
        $results['summary']['reclaimable_bytes'] += $size;

        $results['artifacts'][] = [
            'path' => $fullPath,
            'entry' => $entryName,
            'type' => $type,
            'size_bytes' => $size,
            'sha256' => $sha256,
            'mtime' => date('c', $mtime),
            'age_seconds' => $ageSeconds,
            'classification' => 'STALE_CANDIDATE_REQUIRING_FUTURE_AUTHORIZATION',
            'eligible_for_prune' => true,
            'reason' => "Age exceeds 2 hours (" . round($ageSeconds / 3600, 1) . " hrs) with no active lock, audit, or journal. Proposed candidate (dry-run only).",
        ];
    }

    /**
     * Strict boundary containment check.
     */
    protected function assertStrictContainment(string $path): void
    {
        $realPath = realpath($path);
        if ($realPath === false) {
            // Path must exist to be evaluated
            throw new PathSecurityException("Path cannot be resolved: {$path}");
        }

        $realPrivate = realpath($this->privateDir);
        $realUploads = realpath($this->uploadsDir);

        $isInsidePrivate = $realPrivate && str_starts_with($realPath, $realPrivate . '/');
        $isInsideUploads = $realUploads && str_starts_with($realPath, $realUploads . '/');

        if (!$isInsidePrivate && !$isInsideUploads) {
            throw new PathSecurityException("Path escape violation: '{$realPath}' outside approved private and uploads boundaries.");
        }

        // Never allow the root directories themselves
        if ($realPath === $realPrivate || $realPath === $realUploads) {
            throw new PathSecurityException("Refusing operation on base root directory: {$realPath}");
        }
    }

    protected function calculateArtifactSize(string $path): int
    {
        if (is_file($path)) {
            return @filesize($path) ?: 0;
        }

        if (!is_dir($path)) {
            return 0;
        }

        $size = 0;
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $size += $file->getSize();
            }
        }

        return $size;
    }

    protected function hasAssociatedActiveWal(string $entryName): bool
    {
        $uid = $this->extractUidFromEntry($entryName);
        if (!$uid) {
            return false;
        }

        $walPath = $this->privateDir . "/journals/restore_{$uid}.wal";
        return file_exists($walPath);
    }

    protected function hasAssociatedActiveAudit(string $entryName): bool
    {
        $uid = $this->extractUidFromEntry($entryName);
        if (!$uid) {
            return false;
        }

        return SystemRestoreAudit::query()
            ->where('restore_uid', $uid)
            ->whereIn('status', ['started', 'in_progress', 'quiescing'])
            ->exists();
    }

    protected function extractUidFromEntry(string $entryName): ?string
    {
        if (preg_match('/(?:staging_media_|temp_restore_|temp_backup_|temp_decrypted_|\.quarantine_)(.+?)(?:\.zip)?$/', $entryName, $m)) {
            return $m[1];
        }

        return null;
    }

    protected function discoverUnresolvedRecoveryUids(): array
    {
        $uids = [];
        $journalsDir = $this->privateDir . '/journals';
        if (is_dir($journalsDir)) {
            $files = @scandir($journalsDir) ?: [];
            foreach ($files as $file) {
                if ($file === '.' || $file === '..' || $file === 'resolved') {
                    continue;
                }
                if (preg_match('/^restore_(.+)\.wal$/', $file, $m)) {
                    $uids[] = $m[1];
                }
            }
        }

        return array_unique($uids);
    }
}
