<?php

namespace App\Console\Commands;

use App\Services\RestoreOperationalGuard;
use Illuminate\Console\Command;

class SystemRestoreQuiescenceStatusCommand extends Command
{
    protected $signature = 'stockmate:restore-quiescence-status
                            {--json : Output report strictly as JSON}
                            {--restore-uid= : Optional Restore UID filter}';

    protected $description = 'Display operational quiescence status, writer activity, and queue health (Strictly read-only)';

    protected RestoreOperationalGuard $guard;

    public function __construct(RestoreOperationalGuard $guard)
    {
        parent::__construct();
        $this->guard = $guard;
    }

    public function handle(): int
    {
        $restoreUid = $this->option('restore-uid');
        $status = $this->guard->getQuiescenceStatus($restoreUid);

        if ($this->option('json')) {
            $this->line(json_encode($status, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            return self::SUCCESS;
        }

        $this->info('=== StockMate Operational Quiescence Status ===');
        $this->line('State:                 ' . $status['state']);
        $this->line('Restore UID:           ' . ($status['restore_uid'] ?? 'None'));
        $this->line('Transitioned At:       ' . ($status['transitioned_at_iso'] ?? 'None'));
        $this->line('Is Quiesced:           ' . ($status['is_quiesced'] ? 'YES' : 'NO'));
        $this->line('Pre-existing Maint.:   ' . ($status['pre_existing_maintenance_mode'] ? 'YES' : 'NO'));
        $this->line('Active Writers Count:  ' . $status['active_writers_count']);
        $this->line('Open InnoDB Trx:       ' . $status['open_innodb_transactions']);
        $this->line('Queue Worker Quiesced: ' . ($status['queue_quiesced_flag'] ? 'YES' : 'NO'));
        $this->line('Reserved Queue Jobs:   ' . $status['queue_jobs_reserved']);
        $this->line('Pending Queue Jobs:    ' . $status['queue_jobs_pending']);
        $this->line('Lock Status:           ' . ($status['writer_lock_status']['is_locked'] ? 'LOCKED (' . $status['writer_lock_status']['lock_type'] . ')' : 'UNLOCKED'));

        if (!empty($status['active_writers'])) {
            $this->newLine();
            $this->warn('--- Active In-Flight Writers ---');
            $rows = [];
            foreach ($status['active_writers'] as $w) {
                $rows[] = [
                    $w['writer_id'],
                    $w['type'],
                    $w['pid'] ?? 'N/A',
                    $w['registered_at'] ?? 'N/A',
                    $w['age_seconds'] . 's',
                ];
            }
            $this->table(['Writer ID', 'Type', 'PID', 'Registered At', 'Age'], $rows);
        }

        return self::SUCCESS;
    }
}
