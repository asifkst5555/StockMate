<?php

namespace App\Services;

use App\Models\StoreBackup;
use App\Models\SystemBackup;
use App\Models\SystemRestoreAudit;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

class StorageReconciliationService
{
    public const CLASSIFICATION_REFERENCED_VALID = 'REFERENCED_VALID';
    public const CLASSIFICATION_UNREFERENCED_POTENTIALLY_VALUABLE = 'UNREFERENCED_POTENTIALLY_VALUABLE';
    public const CLASSIFICATION_MISSING_PHYSICAL_ARTIFACT = 'MISSING_PHYSICAL_ARTIFACT';
    public const CLASSIFICATION_INVALID_OR_UNVERIFIABLE = 'INVALID_OR_UNVERIFIABLE';
    public const CLASSIFICATION_ACTIVE_IN_PROGRESS = 'ACTIVE_IN_PROGRESS';
    public const CLASSIFICATION_UNRESOLVED_RECOVERY = 'UNRESOLVED_RECOVERY';
    public const CLASSIFICATION_STALE_CANDIDATE = 'STALE_CANDIDATE_REQUIRING_FUTURE_AUTHORIZATION';
    public const CLASSIFICATION_UNKNOWN_RETAIN = 'UNKNOWN_RETAIN';

    protected string $systemBackupDir;
    protected string $privateDir;
    protected string $uploadsDir;

    public function __construct(
        ?string $systemBackupDir = null,
        ?string $privateDir = null,
        ?string $uploadsDir = null
    ) {
        $this->systemBackupDir = $systemBackupDir ? rtrim($systemBackupDir, '/') : storage_path('app/backups/system');
        $this->privateDir = $privateDir ? rtrim($privateDir, '/') : storage_path('app/private');
        $this->uploadsDir = $uploadsDir ? rtrim($uploadsDir, '/') : public_path('uploads');
    }

    /**
     * Perform comprehensive, strictly read-only storage reconciliation across
     * databases, archives, journals, staging directories, snapshots, and tenants.
     *
     * @return array
     */
    public function reconcile(): array
    {
        $report = [
            'timestamp' => Carbon::now()->toIso8601String(),
            'mode' => 'read_only_reconciliation',
            'system_backups' => $this->reconcileSystemBackups(),
            'store_backups' => $this->reconcileStoreBackups(),
            'journals' => $this->reconcileJournals(),
            'staging_and_temp' => $this->reconcileStagingAndTemp(),
            'quarantine_directories' => $this->reconcileQuarantine(),
            'pre_restore_snapshots' => $this->reconcilePreRestoreSnapshots(),
            'tenant_storage_directories' => $this->reconcileTenantStorage(),
            'summary' => [],
        ];

        $report['summary'] = $this->compileSummary($report);

        return $report;
    }

    /**
     * Reconcile system backup database records against physical files on disk.
     */
    public function reconcileSystemBackups(): array
    {
        $dbRecords = SystemBackup::query()->get();
        $dbMap = [];
        $items = [];

        foreach ($dbRecords as $rec) {
            $filename = basename($rec->file_path);
            $dbMap[$filename] = $rec;
            $fullPath = storage_path('app/' . $rec->file_path);

            if (!file_exists($fullPath)) {
                $items[] = [
                    'source' => 'database',
                    'id' => $rec->id,
                    'backup_uid' => $rec->backup_uid,
                    'filename' => $filename,
                    'file_path' => $rec->file_path,
                    'db_status' => $rec->status,
                    'classification' => self::CLASSIFICATION_MISSING_PHYSICAL_ARTIFACT,
                    'reason' => "Database record #{$rec->id} exists with status '{$rec->status}', but physical archive file is missing on disk.",
                ];
            } else {
                $fileSize = @filesize($fullPath) ?: 0;
                $isChecksumValid = true;
                if (!empty($rec->checksum)) {
                    $actualHash = @hash_file('sha256', $fullPath);
                    $isChecksumValid = hash_equals($rec->checksum, (string) $actualHash);
                }

                if (!$isChecksumValid) {
                    $items[] = [
                        'source' => 'both',
                        'id' => $rec->id,
                        'backup_uid' => $rec->backup_uid,
                        'filename' => $filename,
                        'file_path' => $rec->file_path,
                        'db_status' => $rec->status,
                        'classification' => self::CLASSIFICATION_INVALID_OR_UNVERIFIABLE,
                        'reason' => 'Physical file checksum mismatch against recorded database hash.',
                    ];
                } elseif (in_array($rec->status, [SystemBackup::STATUS_IN_PROGRESS, 'started'], true)) {
                    $items[] = [
                        'source' => 'both',
                        'id' => $rec->id,
                        'backup_uid' => $rec->backup_uid,
                        'filename' => $filename,
                        'file_path' => $rec->file_path,
                        'db_status' => $rec->status,
                        'classification' => self::CLASSIFICATION_ACTIVE_IN_PROGRESS,
                        'reason' => 'Backup record is currently in-progress.',
                    ];
                } else {
                    $items[] = [
                        'source' => 'both',
                        'id' => $rec->id,
                        'backup_uid' => $rec->backup_uid,
                        'filename' => $filename,
                        'file_path' => $rec->file_path,
                        'db_status' => $rec->status,
                        'file_size' => $fileSize,
                        'classification' => self::CLASSIFICATION_REFERENCED_VALID,
                        'reason' => 'Database record and physical archive match and are valid.',
                    ];
                }
            }
        }

        // Scan disk for unreferenced physical files
        if (is_dir($this->systemBackupDir)) {
            $files = @scandir($this->systemBackupDir) ?: [];
            foreach ($files as $file) {
                if ($file === '.' || $file === '..' || !str_ends_with($file, '.smb')) {
                    continue;
                }

                if (!isset($dbMap[$file])) {
                    $fullPath = $this->systemBackupDir . '/' . $file;
                    $items[] = [
                        'source' => 'disk',
                        'filename' => $file,
                        'file_path' => 'backups/system/' . $file,
                        'file_size' => @filesize($fullPath) ?: 0,
                        'mtime' => @filemtime($fullPath) ? date('c', filemtime($fullPath)) : null,
                        'classification' => self::CLASSIFICATION_UNREFERENCED_POTENTIALLY_VALUABLE,
                        'reason' => 'Physical backup archive exists on disk with no database record. Retained untouched for triage.',
                    ];
                }
            }
        }

        return $items;
    }

    /**
     * Reconcile store backup database records against physical files on disk.
     */
    public function reconcileStoreBackups(): array
    {
        $dbRecords = StoreBackup::query()->get();
        $items = [];

        foreach ($dbRecords as $rec) {
            $fullPath = storage_path('app/private/' . $rec->file_path);
            if (!file_exists($fullPath)) {
                $items[] = [
                    'source' => 'database',
                    'id' => $rec->id,
                    'store_id' => $rec->store_id,
                    'backup_uid' => $rec->backup_uid,
                    'filename' => $rec->filename,
                    'file_path' => $rec->file_path,
                    'db_status' => $rec->status,
                    'classification' => self::CLASSIFICATION_MISSING_PHYSICAL_ARTIFACT,
                    'reason' => "Store backup record #{$rec->id} exists, but physical file is missing from private storage.",
                ];
            } else {
                $items[] = [
                    'source' => 'both',
                    'id' => $rec->id,
                    'store_id' => $rec->store_id,
                    'backup_uid' => $rec->backup_uid,
                    'filename' => $rec->filename,
                    'file_path' => $rec->file_path,
                    'db_status' => $rec->status,
                    'file_size' => @filesize($fullPath) ?: 0,
                    'classification' => self::CLASSIFICATION_REFERENCED_VALID,
                    'reason' => 'Store backup record and physical archive match.',
                ];
            }
        }

        return $items;
    }

    /**
     * Reconcile WAL journals in storage/app/private/journals/ and resolved/.
     */
    public function reconcileJournals(): array
    {
        $journalsDir = $this->privateDir . '/journals';
        $items = [];

        if (!is_dir($journalsDir)) {
            return $items;
        }

        $files = @scandir($journalsDir) ?: [];
        foreach ($files as $file) {
            if ($file === '.' || $file === '..' || $file === 'resolved') {
                continue;
            }

            if (preg_match('/^restore_(.+)\.wal$/', $file, $m)) {
                $uid = $m[1];
                $fullPath = $journalsDir . '/' . $file;
                $items[] = [
                    'filename' => $file,
                    'restore_uid' => $uid,
                    'path' => $fullPath,
                    'size_bytes' => @filesize($fullPath) ?: 0,
                    'location' => 'active_journals',
                    'classification' => self::CLASSIFICATION_UNRESOLVED_RECOVERY,
                    'reason' => 'Active WAL journal present in unresolved journals directory. Requires crash recovery or completion.',
                ];
            }
        }

        $resolvedDir = $journalsDir . '/resolved';
        if (is_dir($resolvedDir)) {
            $resFiles = @scandir($resolvedDir) ?: [];
            foreach ($resFiles as $file) {
                if ($file === '.' || $file === '..') {
                    continue;
                }
                $fullPath = $resolvedDir . '/' . $file;
                $mtime = @filemtime($fullPath) ?: time();
                $ageDays = round((time() - $mtime) / 86400, 2);

                $classification = $ageDays >= 14 ? self::CLASSIFICATION_STALE_CANDIDATE : self::CLASSIFICATION_REFERENCED_VALID;
                $items[] = [
                    'filename' => $file,
                    'path' => $fullPath,
                    'size_bytes' => @filesize($fullPath) ?: 0,
                    'age_days' => $ageDays,
                    'location' => 'resolved_journals',
                    'classification' => $classification,
                    'reason' => $ageDays >= 14
                        ? "Resolved journal older than 14 days (Age: {$ageDays} days). Stale candidate."
                        : "Resolved journal within 14-day retention window (Age: {$ageDays} days).",
                ];
            }
        }

        return $items;
    }

    /**
     * Reconcile temporary staging directories and zip files in private storage.
     */
    public function reconcileStagingAndTemp(): array
    {
        $items = [];
        if (!is_dir($this->privateDir)) {
            return $items;
        }

        $entries = @scandir($this->privateDir) ?: [];
        $now = time();

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..' || $entry === 'journals' || $entry === 'locks') {
                continue;
            }

            if (preg_match('/^(?:staging_media_|temp_restore_|temp_backup_|temp_decrypted_)/', $entry)) {
                $fullPath = $this->privateDir . '/' . $entry;
                $mtime = @filemtime($fullPath) ?: $now;
                $ageSec = max(0, $now - $mtime);

                $classification = $ageSec < 7200
                    ? self::CLASSIFICATION_ACTIVE_IN_PROGRESS
                    : self::CLASSIFICATION_STALE_CANDIDATE;

                $items[] = [
                    'entry' => $entry,
                    'path' => $fullPath,
                    'age_seconds' => $ageSec,
                    'classification' => $classification,
                    'reason' => $ageSec < 7200
                        ? "Modified within 2-hour grace period (Age: " . round($ageSec / 60, 1) . " mins). Protected."
                        : "Abandoned temporary artifact older than 2 hours (" . round($ageSec / 3600, 1) . " hrs). Stale candidate.",
                ];
            }
        }

        return $items;
    }

    /**
     * Reconcile public and private quarantine directories.
     */
    public function reconcileQuarantine(): array
    {
        $items = [];

        // Public quarantine
        if (is_dir($this->uploadsDir)) {
            $files = @scandir($this->uploadsDir) ?: [];
            foreach ($files as $file) {
                if (preg_match('/^\.quarantine_(.+)$/', $file, $m)) {
                    $items[] = [
                        'location' => 'public/uploads',
                        'entry' => $file,
                        'restore_uid' => $m[1],
                        'path' => $this->uploadsDir . '/' . $file,
                        'classification' => self::CLASSIFICATION_UNRESOLVED_RECOVERY,
                        'reason' => 'Public quarantine directory present. Indicates active or interrupted restore.',
                    ];
                }
            }
        }

        // Private quarantine
        if (is_dir($this->privateDir)) {
            $files = @scandir($this->privateDir) ?: [];
            foreach ($files as $file) {
                if (preg_match('/^\.quarantine_(.+)$/', $file, $m)) {
                    $items[] = [
                        'location' => 'storage/app/private',
                        'entry' => $file,
                        'restore_uid' => $m[1],
                        'path' => $this->privateDir . '/' . $file,
                        'classification' => self::CLASSIFICATION_UNRESOLVED_RECOVERY,
                        'reason' => 'Private quarantine directory present. Indicates active or interrupted restore.',
                    ];
                }
            }
        }

        return $items;
    }

    /**
     * Reconcile pre-restore snapshots referenced in audit table against disk.
     */
    public function reconcilePreRestoreSnapshots(): array
    {
        $audits = SystemRestoreAudit::query()
            ->whereNotNull('pre_restore_snapshot_path')
            ->get();

        $items = [];
        foreach ($audits as $audit) {
            $fullPath = storage_path('app/' . $audit->pre_restore_snapshot_path);
            $exists = file_exists($fullPath);

            $classification = $exists ? self::CLASSIFICATION_REFERENCED_VALID : self::CLASSIFICATION_MISSING_PHYSICAL_ARTIFACT;

            $items[] = [
                'audit_id' => $audit->id,
                'restore_uid' => $audit->restore_uid,
                'restore_status' => $audit->status,
                'snapshot_path' => $audit->pre_restore_snapshot_path,
                'exists_on_disk' => $exists,
                'classification' => $classification,
                'reason' => $exists
                    ? "Snapshot physically present and referenced by restore #{$audit->restore_uid} ({$audit->status})."
                    : "Snapshot referenced by restore #{$audit->restore_uid} is missing from disk.",
            ];
        }

        return $items;
    }

    /**
     * Reconcile tenant private directories against DB tenants table.
     */
    public function reconcileTenantStorage(): array
    {
        $items = [];
        if (!is_dir($this->privateDir)) {
            return $items;
        }

        $knownTenantIds = [];
        try {
            $knownTenantIds = DB::table('tenants')->pluck('id')->toArray();
        } catch (\Throwable $e) {
            // Non-critical if tenants table unmigrated in isolated tests
        }
        $tenantMap = array_flip($knownTenantIds);

        $entries = @scandir($this->privateDir) ?: [];
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..' || $entry === 'journals' || $entry === 'locks') {
                continue;
            }

            // Check if it looks like a tenant UUID
            if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $entry)) {
                $fullPath = $this->privateDir . '/' . $entry;
                $isReferenced = isset($tenantMap[$entry]);

                $items[] = [
                    'tenant_id' => $entry,
                    'path' => $fullPath,
                    'is_referenced_in_db' => $isReferenced,
                    'classification' => $isReferenced ? self::CLASSIFICATION_REFERENCED_VALID : self::CLASSIFICATION_UNKNOWN_RETAIN,
                    'reason' => $isReferenced
                        ? "Tenant directory maps to active database tenant #{$entry}."
                        : "Tenant directory is not in database tenants table. Retained untouched for triage.",
                ];
            }
        }

        return $items;
    }

    protected function compileSummary(array $report): array
    {
        $counts = [
            self::CLASSIFICATION_REFERENCED_VALID => 0,
            self::CLASSIFICATION_UNREFERENCED_POTENTIALLY_VALUABLE => 0,
            self::CLASSIFICATION_MISSING_PHYSICAL_ARTIFACT => 0,
            self::CLASSIFICATION_INVALID_OR_UNVERIFIABLE => 0,
            self::CLASSIFICATION_ACTIVE_IN_PROGRESS => 0,
            self::CLASSIFICATION_UNRESOLVED_RECOVERY => 0,
            self::CLASSIFICATION_STALE_CANDIDATE => 0,
            self::CLASSIFICATION_UNKNOWN_RETAIN => 0,
        ];

        foreach (['system_backups', 'store_backups', 'journals', 'staging_and_temp', 'quarantine_directories', 'pre_restore_snapshots', 'tenant_storage_directories'] as $sec) {
            foreach ($report[$sec] ?? [] as $item) {
                $c = $item['classification'] ?? self::CLASSIFICATION_UNKNOWN_RETAIN;
                if (isset($counts[$c])) {
                    $counts[$c]++;
                } else {
                    $counts[self::CLASSIFICATION_UNKNOWN_RETAIN]++;
                }
            }
        }

        return $counts;
    }
}
