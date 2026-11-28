<?php

namespace App\Console\Commands;

use App\Services\BackupRetentionService;
use Illuminate\Console\Command;

class SystemBackupPruneCommand extends Command
{
    protected $signature = 'stockmate:prune-backups
                            {--scope= : Evaluation scope: system, store, snapshots, journals, or all}
                            {--dry-run : Run in simulation mode (default)}
                            {--force : Non-executing safety flag}';

    protected $description = 'Evaluate system, store, and snapshot retention policies (Dry-run diagnostic only)';

    protected BackupRetentionService $retentionService;

    public function __construct(BackupRetentionService $retentionService)
    {
        parent::__construct();
        $this->retentionService = $retentionService;
    }

    public function handle(): int
    {
        $this->line("");
        $this->info("===============================================================================");
        $this->info("STOCKMATE BACKUP RETENTION & PRUNE EVALUATION (DRY-RUN DIAGNOSTIC)");
        $this->info("===============================================================================");

        if ($this->option('force')) {
            $this->warn("[NOTICE] The --force flag is strictly non-executing in Gate 3.3.5.");
            $this->warn("[NOTICE] Destructive execution is NOT authorized. Running in dry-run mode.");
        }

        $scope = $this->option('scope') ?: 'all';
        $this->line("Scope: <comment>{$scope}</comment> | Mode: <info>DRY-RUN ONLY</info> (No files will be modified or deleted)");
        $this->line("");

        try {
            $evaluation = $this->retentionService->evaluateRetention($scope === 'all' ? null : $scope);
        } catch (\Throwable $e) {
            $this->error("Evaluation aborted: " . $e->getMessage());
            return 1;
        }

        // Summary table
        $summary = $evaluation['summary'] ?? [];
        $this->info("Evaluation Summary:");
        $this->table(
            ['Metric', 'Count'],
            [
                ['Total Items Evaluated', $summary['total_evaluated'] ?? 0],
                ['Retained (Protected by Policy)', $summary['total_retained'] ?? 0],
                ['Proposed Prune Candidates (Dry-Run)', $summary['total_prune_candidates'] ?? 0],
                ['Protected Sole Surviving (Anti-Starvation)', $summary['total_protected_starvation'] ?? 0],
                ['Unreferenced Archives (Untouched)', $summary['total_unreferenced_untouched'] ?? 0],
            ]
        );

        // System backups table if present
        if (!empty($evaluation['system_backups'])) {
            $this->line("");
            $this->info("System Backups:");
            $rows = array_map(function ($b) {
                return [
                    $b['id'],
                    substr($b['backup_uid'], 0, 16) . '...',
                    $b['filename'],
                    $b['status'],
                    $b['classification'],
                    $b['eligible_for_prune'] ? 'YES (Candidate)' : 'NO (Retain)',
                ];
            }, array_slice($evaluation['system_backups'], 0, 15));

            $this->table(['ID', 'UID', 'Filename', 'Status', 'Classification', 'Prune Eligible'], $rows);
            if (count($evaluation['system_backups']) > 15) {
                $this->comment("... and " . (count($evaluation['system_backups']) - 15) . " more system backups.");
            }
        }

        // Store backups table if present
        if (!empty($evaluation['store_backups'])) {
            $this->line("");
            $this->info("Store Backups:");
            $rows = array_map(function ($b) {
                return [
                    $b['id'],
                    $b['store_id'],
                    substr($b['backup_uid'], 0, 16) . '...',
                    $b['filename'],
                    $b['classification'],
                    $b['eligible_for_prune'] ? 'YES (Candidate)' : 'NO (Retain)',
                ];
            }, array_slice($evaluation['store_backups'], 0, 15));

            $this->table(['ID', 'Store', 'UID', 'Filename', 'Classification', 'Prune Eligible'], $rows);
        }

        $this->line("");
        $this->info("Status: Dry-run evaluation complete. Zero destructive operations executed.");
        return 0;
    }
}
