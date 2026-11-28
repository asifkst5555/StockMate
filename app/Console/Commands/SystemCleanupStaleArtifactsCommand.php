<?php

namespace App\Console\Commands;

use App\Services\StagingGarbageCollectionService;
use Illuminate\Console\Command;

class SystemCleanupStaleArtifactsCommand extends Command
{
    protected $signature = 'stockmate:cleanup-stale-artifacts
                            {--dry-run : Run in simulation mode (default)}
                            {--force : Non-executing safety flag}';

    protected $description = 'Scan and identify stale staging and temporary artifacts (Dry-run diagnostic only)';

    protected StagingGarbageCollectionService $gcService;

    public function __construct(StagingGarbageCollectionService $gcService)
    {
        parent::__construct();
        $this->gcService = $gcService;
    }

    public function handle(): int
    {
        $this->line("");
        $this->info("===============================================================================");
        $this->info("STOCKMATE STALE ARTIFACT GARBAGE COLLECTION (DRY-RUN DIAGNOSTIC)");
        $this->info("===============================================================================");

        if ($this->option('force')) {
            $this->warn("[NOTICE] The --force flag is strictly non-executing in Gate 3.3.5.");
            $this->warn("[NOTICE] Destructive execution is NOT authorized. Running in dry-run mode.");
        }

        $this->line("Mode: <info>DRY-RUN ONLY</info> (No files will be modified or deleted)");
        $this->line("");

        try {
            $evaluation = $this->gcService->evaluateStaleArtifacts();
        } catch (\Throwable $e) {
            $this->error("Evaluation aborted: " . $e->getMessage());
            return 1;
        }

        $summary = $evaluation['summary'] ?? [];
        $reclaimableMb = round(($summary['reclaimable_bytes'] ?? 0) / (1024 * 1024), 2);

        $this->info("Stale Artifacts Summary:");
        $this->table(
            ['Metric', 'Value'],
            [
                ['Total Artifacts Scanned', $summary['total_scanned'] ?? 0],
                ['Protected by Grace Period (< 2 hrs)', $summary['total_protected_grace_period'] ?? 0],
                ['Protected by Active Operation / Audit', $summary['total_protected_active_operation'] ?? 0],
                ['Protected by Unresolved WAL', $summary['total_protected_unresolved_wal'] ?? 0],
                ['Stale Candidates (Dry-Run Proposed)', $summary['total_stale_candidates'] ?? 0],
                ['Potential Reclaimable Storage', "{$reclaimableMb} MB"],
            ]
        );

        if (!empty($evaluation['artifacts'])) {
            $this->line("");
            $this->info("Candidate Artifacts:");
            $rows = array_map(function ($a) {
                return [
                    $a['entry'],
                    $a['type'],
                    round(($a['size_bytes'] ?? 0) / 1024, 1) . ' KB',
                    $a['classification'],
                    $a['eligible_for_prune'] ? 'YES (Candidate)' : 'NO (Protected)',
                ];
            }, array_slice($evaluation['artifacts'], 0, 15));

            $this->table(['Entry', 'Type', 'Size', 'Classification', 'Eligible'], $rows);
            if (count($evaluation['artifacts']) > 15) {
                $this->comment("... and " . (count($evaluation['artifacts']) - 15) . " more artifacts.");
            }
        }

        $this->line("");
        $this->info("Status: Dry-run scan complete. Zero destructive operations executed.");
        return 0;
    }
}
