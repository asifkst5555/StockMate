<?php

namespace App\Services;

use App\Models\StoreBackup;
use App\Models\SystemBackup;
use App\Models\SystemRestoreAudit;
use Carbon\Carbon;
use Illuminate\Support\Facades\File;
use RuntimeException;

class BackupRetentionService
{
    public const SYSTEM_MINIMUM_VERIFIED_COUNT = 5;
    public const SYSTEM_AGE_WINDOW_DAYS = 30;
    public const STORE_MINIMUM_VERIFIED_COUNT = 5;
    public const PRE_RESTORE_SNAPSHOT_RETENTION_DAYS = 14;
    public const RESOLVED_JOURNAL_RETENTION_DAYS = 14;

    protected RestoreWriterLock $lock;
    protected RestoreOperationalGuard $guard;
    protected SystemRestoreCrashRecoveryService $recoveryService;
    protected string $journalsDir;
    protected string $systemBackupDir;

    public function __construct(
        ?RestoreWriterLock $lock = null,
        ?RestoreOperationalGuard $guard = null,
        ?SystemRestoreCrashRecoveryService $recoveryService = null,
        ?string $journalsDir = null,
        ?string $systemBackupDir = null
    ) {
        $this->lock = $lock ?? new RestoreWriterLock();
        $this->guard = $guard ?? new RestoreOperationalGuard();
        $this->recoveryService = $recoveryService ?? new SystemRestoreCrashRecoveryService();
        $this->journalsDir = $journalsDir ? rtrim($journalsDir, '/') : storage_path('app/private/journals');
        $this->systemBackupDir = $systemBackupDir ? rtrim($systemBackupDir, '/') : storage_path('app/backups/system');
    }

    /**
     * Evaluate retention rules across system backups, store backups, pre-restore snapshots, and journals.
     * This evaluation is strictly non-destructive (dry-run only).
     *
     * @param string|null $scope 'system', 'store', 'snapshots', 'journals', or null for all
     * @return array
     */
    public function evaluateRetention(?string $scope = null): array
    {
        // 1. Refuse evaluation if lock is held or quiescence is active
        if ($this->lock->isAcquired()) {
            $owner = $this->lock->getActiveLockMetadata()['pid'] ?? ($this->lock->getOwnerUid() ?? 'active_process');
            throw new RuntimeException("Retention evaluation refused: Active backup or restore lock is held by PID/Owner {$owner}");
        }

        if ($this->guard->isQuiescingOrQuiesced()) {
            throw new RuntimeException("Retention evaluation refused: System is currently in operational quiescence.");
        }

        // 2. Refuse evaluation if unresolved recovery exists
        if ($this->hasUnresolvedRestoreOrRecovery()) {
            throw new RuntimeException("Retention evaluation refused: Unresolved restore or crash recovery operations detected.");
        }

        $results = [
            'mode' => 'dry_run_only',
            'execution_authorized' => false,
            'timestamp' => Carbon::now()->toIso8601String(),
            'scope' => $scope ?? 'all',
            'system_backups' => [],
            'store_backups' => [],
            'pre_restore_snapshots' => [],
            'resolved_journals' => [],
            'unreferenced_system_archives' => [],
            'summary' => [
                'total_evaluated' => 0,
                'total_retained' => 0,
                'total_prune_candidates' => 0,
                'total_protected_starvation' => 0,
                'total_unreferenced_untouched' => 0,
            ],
        ];

        if ($scope === null || $scope === 'system') {
            $results['system_backups'] = $this->evaluateSystemBackups();
            $results['unreferenced_system_archives'] = $this->inventoryUnreferencedSystemArchives();
        }

        if ($scope === null || $scope === 'store') {
            $results['store_backups'] = $this->evaluateStoreBackups();
        }

        if ($scope === null || $scope === 'snapshots') {
            $results['pre_restore_snapshots'] = $this->evaluatePreRestoreSnapshots();
        }

        if ($scope === null || $scope === 'journals') {
            $results['resolved_journals'] = $this->evaluateResolvedJournals();
        }

        // Compute summary counts
        $this->compileSummary($results);

        return $results;
    }

    /**
     * Evaluate system backup retention.
     * Rules:
     * - Retain newest 5 verified backups.
     * - Retain all verified backups created within last 30 days.
     * - Newest 5 is a minimum retention requirement, not a maximum count.
     * - Anti-starvation: Never prune sole surviving verified backup.
     * - Unverified/failed backups are never marked safe to remove.
     */
    public function evaluateSystemBackups(): array
    {
        $allBackups = SystemBackup::query()->orderBy('id', 'desc')->get();
        $evaluated = [];

        $verifiedBackups = $allBackups->filter(function ($b) {
            return in_array($b->status, [SystemBackup::STATUS_COMPLETED, SystemBackup::STATUS_VERIFIED], true);
        })->values();

        $totalVerified = $verifiedBackups->count();
        $cutoff30Days = Carbon::now()->subDays(self::SYSTEM_AGE_WINDOW_DAYS);

        // Track index of verified backups (newest first)
        $verifiedRank = 0;

        foreach ($allBackups as $backup) {
            $isVerified = in_array($backup->status, [SystemBackup::STATUS_COMPLETED, SystemBackup::STATUS_VERIFIED], true);
            $createdAt = $backup->created_at ? Carbon::parse($backup->created_at) : null;
            $isWithin30Days = $createdAt && $createdAt->greaterThanOrEqualTo($cutoff30Days);

            $classification = 'UNKNOWN_RETAIN';
            $reason = 'Default safety retention';

            if (!$isVerified) {
                $classification = 'RETAIN_UNVERIFIED';
                $reason = "Status '{$backup->status}' is unverified; unverified backups are never classified as safe to remove.";
            } else {
                $verifiedRank++;

                // Anti-starvation check
                if ($totalVerified <= 1) {
                    $classification = 'RETAIN_SOLE_SURVIVING';
                    $reason = 'Anti-starvation protection: This is the sole surviving verified system backup.';
                } elseif ($verifiedRank <= self::SYSTEM_MINIMUM_VERIFIED_COUNT) {
                    $classification = 'RETAIN_MINIMUM_COUNT';
                    $reason = "Newest 5 minimum retention rule (Rank #{$verifiedRank} of {$totalVerified} verified).";
                } elseif ($isWithin30Days) {
                    $classification = 'RETAIN_AGE_WINDOW';
                    $reason = "Created within 30-day window (" . ($createdAt ? $createdAt->toIso8601String() : 'N/A') . ").";
                } else {
                    $classification = 'PRUNE_CANDIDATE';
                    $reason = "Exceeds newest 5 verified minimum and older than 30 days. Proposed prune candidate (dry-run only).";
                }
            }

            $evaluated[] = [
                'id' => $backup->id,
                'backup_uid' => $backup->backup_uid,
                'filename' => $backup->filename,
                'file_path' => $backup->file_path,
                'file_size' => $backup->file_size,
                'status' => $backup->status,
                'created_at' => $backup->created_at ? $backup->created_at->toIso8601String() : null,
                'classification' => $classification,
                'eligible_for_prune' => ($classification === 'PRUNE_CANDIDATE'),
                'reason' => $reason,
            ];
        }

        return $evaluated;
    }

    /**
     * Evaluate store backup retention.
     * Rules:
     * - Retain newest 5 verified backups per store.
     * - Anti-starvation: Never prune sole surviving verified backup for a store.
     * - Do not mix backups across stores.
     */
    public function evaluateStoreBackups(): array
    {
        $allBackups = StoreBackup::query()->orderBy('id', 'desc')->get();
        $evaluated = [];

        // Group by store_id
        $byStore = $allBackups->groupBy('store_id');

        foreach ($byStore as $storeId => $storeBackups) {
            $verified = $storeBackups->filter(function ($b) {
                return in_array($b->status, ['completed', 'verified'], true);
            })->values();

            $totalVerifiedStore = $verified->count();
            $storeVerifiedRank = 0;

            foreach ($storeBackups as $backup) {
                $isVerified = in_array($backup->status, ['completed', 'verified'], true);
                $classification = 'UNKNOWN_RETAIN';
                $reason = 'Default store safety retention';

                if (!$isVerified) {
                    $classification = 'RETAIN_UNVERIFIED';
                    $reason = "Store backup status '{$backup->status}' is unverified; unverified backups are never removed.";
                } else {
                    $storeVerifiedRank++;
                    if ($totalVerifiedStore <= 1) {
                        $classification = 'RETAIN_SOLE_SURVIVING';
                        $reason = "Anti-starvation protection: Sole surviving verified backup for store #{$storeId}.";
                    } elseif ($storeVerifiedRank <= self::STORE_MINIMUM_VERIFIED_COUNT) {
                        $classification = 'RETAIN_MINIMUM_COUNT';
                        $reason = "Newest 5 per-store retention rule (Rank #{$storeVerifiedRank} for store #{$storeId}).";
                    } else {
                        $classification = 'PRUNE_CANDIDATE';
                        $reason = "Exceeds newest 5 verified backups for store #{$storeId}. Proposed candidate (dry-run only).";
                    }
                }

                $evaluated[] = [
                    'id' => $backup->id,
                    'store_id' => $backup->store_id,
                    'backup_uid' => $backup->backup_uid,
                    'filename' => $backup->filename,
                    'file_path' => $backup->file_path,
                    'file_size' => $backup->file_size ?? 0,
                    'status' => $backup->status,
                    'created_at' => $backup->created_at ? $backup->created_at->toIso8601String() : null,
                    'classification' => $classification,
                    'eligible_for_prune' => ($classification === 'PRUNE_CANDIDATE'),
                    'reason' => $reason,
                ];
            }
        }

        return $evaluated;
    }

    /**
     * Evaluate pre-restore recovery snapshots.
     * Rules:
     * - Retain for at least 14 days after a successfully completed restore.
     * - Failed, rolled-back, incomplete, or unresolved restores -> retain indefinitely.
     * - Unknown restore status -> retain indefinitely.
     */
    public function evaluatePreRestoreSnapshots(): array
    {
        $audits = SystemRestoreAudit::query()
            ->whereNotNull('pre_restore_snapshot_path')
            ->orderBy('id', 'desc')
            ->get();

        $evaluated = [];
        $cutoff14Days = Carbon::now()->subDays(self::PRE_RESTORE_SNAPSHOT_RETENTION_DAYS);

        foreach ($audits as $audit) {
            $snapshotPath = $audit->pre_restore_snapshot_path;
            $restoreStatus = $audit->status;
            $restoreCreatedAt = $audit->created_at ? Carbon::parse($audit->created_at) : null;

            $classification = 'UNKNOWN_RETAIN';
            $reason = 'Default snapshot safety retention';

            if ($restoreStatus !== 'completed') {
                $classification = 'RETAIN_INDEFINITE_FAILED_OR_UNRESOLVED';
                $reason = "Restore #{$audit->restore_uid} status is '{$restoreStatus}'. Snapshots for non-completed restores are retained indefinitely.";
            } elseif (!$restoreCreatedAt || $restoreCreatedAt->greaterThanOrEqualTo($cutoff14Days)) {
                $classification = 'RETAIN_SNAPSHOT_GRACE_PERIOD';
                $reason = "Completed restore is within 14-day disaster recovery verification grace period.";
            } else {
                $classification = 'PRUNE_CANDIDATE_SNAPSHOT';
                $reason = "Associated completed restore is older than 14 days. Proposed candidate (dry-run only).";
            }

            $evaluated[] = [
                'audit_id' => $audit->id,
                'restore_uid' => $audit->restore_uid,
                'restore_status' => $restoreStatus,
                'pre_restore_snapshot_path' => $snapshotPath,
                'restore_created_at' => $restoreCreatedAt ? $restoreCreatedAt->toIso8601String() : null,
                'classification' => $classification,
                'eligible_for_prune' => ($classification === 'PRUNE_CANDIDATE_SNAPSHOT'),
                'reason' => $reason,
            ];
        }

        return $evaluated;
    }

    /**
     * Evaluate resolved WAL journals in storage/app/private/journals/resolved/.
     * Rules:
     * - Retain resolved journals for at least 14 days.
     * - Unresolved journals must never be cleaned or relocated.
     */
    public function evaluateResolvedJournals(): array
    {
        $resolvedDir = $this->journalsDir . '/resolved';
        $evaluated = [];

        if (!is_dir($resolvedDir)) {
            return $evaluated;
        }

        $files = @scandir($resolvedDir) ?: [];
        $cutoff14DaysSec = 14 * 86400;

        foreach ($files as $file) {
            if ($file === '.' || $file === '..') {
                continue;
            }

            $path = $resolvedDir . '/' . $file;
            if (!is_file($path)) {
                continue;
            }

            $mtime = @filemtime($path);
            $ageSec = time() - ($mtime ?: time());
            $size = @filesize($path) ?: 0;

            if ($ageSec < $cutoff14DaysSec) {
                $classification = 'RETAIN_JOURNAL_GRACE_PERIOD';
                $reason = "Resolved journal is within 14-day retention window (Age: " . round($ageSec / 86400, 1) . " days).";
            } else {
                $classification = 'PRUNE_CANDIDATE_RESOLVED_JOURNAL';
                $reason = "Resolved journal is older than 14 days (Age: " . round($ageSec / 86400, 1) . " days). Proposed candidate (dry-run only).";
            }

            $evaluated[] = [
                'filename' => $file,
                'path' => $path,
                'size_bytes' => $size,
                'mtime' => $mtime ? date('c', $mtime) : null,
                'age_days' => round($ageSec / 86400, 2),
                'classification' => $classification,
                'eligible_for_prune' => ($classification === 'PRUNE_CANDIDATE_RESOLVED_JOURNAL'),
                'reason' => $reason,
            ];
        }

        return $evaluated;
    }

    /**
     * Forensic inventory of unreferenced system archives on disk.
     * Strict rule: Existing unreferenced archives must remain untouched.
     * Reports inventory only; does not delete, move, rename, or quarantine.
     */
    public function inventoryUnreferencedSystemArchives(): array
    {
        $backupDir = $this->systemBackupDir;
        $inventory = [];

        if (!is_dir($backupDir)) {
            return $inventory;
        }

        $knownPaths = SystemBackup::query()->pluck('file_path')->toArray();
        $knownFileMap = [];
        foreach ($knownPaths as $p) {
            $knownFileMap[basename($p)] = true;
        }

        $files = @scandir($backupDir) ?: [];
        foreach ($files as $file) {
            if ($file === '.' || $file === '..' || !str_ends_with($file, '.smb')) {
                continue;
            }

            if (!isset($knownFileMap[$file])) {
                $fullPath = $backupDir . '/' . $file;
                $inventory[] = [
                    'filename' => $file,
                    'file_path' => 'backups/system/' . $file,
                    'file_size' => @filesize($fullPath) ?: 0,
                    'mtime' => @filemtime($fullPath) ? date('c', filemtime($fullPath)) : null,
                    'classification' => 'UNREFERENCED_FORENSIC_INVENTORY_ONLY',
                    'eligible_for_prune' => false,
                    'reason' => 'Untouched per Gate 3.3.5 directive; dry-run inventory only.',
                ];
            }
        }

        return $inventory;
    }

    /**
     * Check if any unresolved restore or active crash recovery operation is present.
     */
    public function hasUnresolvedRestoreOrRecovery(): bool
    {
        // 1. Check for active (unresolved) WAL journals in journals directory
        $journalsDir = $this->journalsDir;
        if (is_dir($journalsDir)) {
            $files = @scandir($journalsDir) ?: [];
            foreach ($files as $file) {
                if ($file === '.' || $file === '..' || $file === 'resolved') {
                    continue;
                }
                if (str_ends_with($file, '.wal')) {
                    return true;
                }
            }
        }

        // 2. Check for active/unresolved audits
        $activeAudits = SystemRestoreAudit::query()
            ->whereIn('status', ['started', 'in_progress', 'quarantine_active', 'quiescing'])
            ->exists();

        if ($activeAudits) {
            return true;
        }

        return false;
    }

    protected function compileSummary(array &$results): void
    {
        $totalEvaluated = 0;
        $totalRetained = 0;
        $totalPruneCandidates = 0;
        $totalProtectedStarvation = 0;
        $totalUnreferenced = count($results['unreferenced_system_archives'] ?? []);

        foreach (['system_backups', 'store_backups', 'pre_restore_snapshots', 'resolved_journals'] as $key) {
            foreach ($results[$key] ?? [] as $item) {
                $totalEvaluated++;
                if (!empty($item['eligible_for_prune'])) {
                    $totalPruneCandidates++;
                } else {
                    $totalRetained++;
                }
                if (($item['classification'] ?? '') === 'RETAIN_SOLE_SURVIVING') {
                    $totalProtectedStarvation++;
                }
            }
        }

        $results['summary'] = [
            'total_evaluated' => $totalEvaluated,
            'total_retained' => $totalRetained,
            'total_prune_candidates' => $totalPruneCandidates,
            'total_protected_starvation' => $totalProtectedStarvation,
            'total_unreferenced_untouched' => $totalUnreferenced,
        ];
    }
}
