<?php

namespace App\Console\Commands;

use App\Services\StorageReconciliationService;
use Illuminate\Console\Command;

class SystemAuditStorageCommand extends Command
{
    protected $signature = 'stockmate:audit-storage
                            {--detailed : Output detailed itemized reconciliation records}';

    protected $description = 'Perform read-only storage reconciliation across databases, archives, journals, and staging directories';

    protected StorageReconciliationService $reconciler;

    public function __construct(StorageReconciliationService $reconciler)
    {
        parent::__construct();
        $this->reconciler = $reconciler;
    }

    public function handle(): int
    {
        $this->line("");
        $this->info("===============================================================================");
        $this->info("STOCKMATE STORAGE RECONCILIATION & AUDIT REPORT (READ-ONLY)");
        $this->info("===============================================================================");
        $this->line("Mode: <info>READ-ONLY</info> (No repairs, modifications, or deletions)");
        $this->line("");

        try {
            $report = $this->reconciler->reconcile();
        } catch (\Throwable $e) {
            $this->error("Reconciliation failed: " . $e->getMessage());
            return 1;
        }

        $summary = $report['summary'] ?? [];

        $this->info("Classification Summary:");
        $this->table(
            ['Classification', 'Count', 'Status'],
            [
                ['REFERENCED_VALID', $summary[StorageReconciliationService::CLASSIFICATION_REFERENCED_VALID] ?? 0, 'HEALTHY'],
                ['UNREFERENCED_POTENTIALLY_VALUABLE', $summary[StorageReconciliationService::CLASSIFICATION_UNREFERENCED_POTENTIALLY_VALUABLE] ?? 0, 'NEEDS_TRIAGE (Untouched)'],
                ['MISSING_PHYSICAL_ARTIFACT', $summary[StorageReconciliationService::CLASSIFICATION_MISSING_PHYSICAL_ARTIFACT] ?? 0, 'WARNING'],
                ['INVALID_OR_UNVERIFIABLE', $summary[StorageReconciliationService::CLASSIFICATION_INVALID_OR_UNVERIFIABLE] ?? 0, 'WARNING'],
                ['ACTIVE_IN_PROGRESS', $summary[StorageReconciliationService::CLASSIFICATION_ACTIVE_IN_PROGRESS] ?? 0, 'PROTECTED'],
                ['UNRESOLVED_RECOVERY', $summary[StorageReconciliationService::CLASSIFICATION_UNRESOLVED_RECOVERY] ?? 0, 'RECOVERY_REQUIRED'],
                ['STALE_CANDIDATE', $summary[StorageReconciliationService::CLASSIFICATION_STALE_CANDIDATE] ?? 0, 'DRY_RUN_PROPOSED'],
                ['UNKNOWN_RETAIN', $summary[StorageReconciliationService::CLASSIFICATION_UNKNOWN_RETAIN] ?? 0, 'RETAINED'],
            ]
        );

        $this->line("");
        $this->info("Storage Areas Inventory:");
        $this->table(
            ['Area', 'Count'],
            [
                ['System Backups (DB + Disk)', count($report['system_backups'] ?? [])],
                ['Store Backups (DB + Disk)', count($report['store_backups'] ?? [])],
                ['WAL Journals (Active + Resolved)', count($report['journals'] ?? [])],
                ['Staging & Temporary Artifacts', count($report['staging_and_temp'] ?? [])],
                ['Quarantine Folders', count($report['quarantine_directories'] ?? [])],
                ['Pre-Restore Snapshots', count($report['pre_restore_snapshots'] ?? [])],
                ['Tenant Storage Directories', count($report['tenant_storage_directories'] ?? [])],
            ]
        );

        if ($this->option('detailed')) {
            $this->line("");
            $this->info("Detailed System Backups Reconciliation:");
            $sysRows = array_map(function ($s) {
                return [
                    $s['filename'] ?? ($s['file_path'] ?? 'N/A'),
                    $s['source'] ?? 'N/A',
                    $s['classification'] ?? 'N/A',
                    substr($s['reason'] ?? '', 0, 45) . '...',
                ];
            }, array_slice($report['system_backups'] ?? [], 0, 15));

            $this->table(['File / Path', 'Source', 'Classification', 'Reason'], $sysRows);
        }

        $this->line("");
        $this->info("Status: Read-only reconciliation complete. Zero modifications executed.");
        return 0;
    }
}
