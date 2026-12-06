<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\RestoreOperationalGuard;
use Illuminate\Console\Command;
use Throwable;

class SystemRestoreQuiesceCommand extends Command
{
    protected $signature = 'stockmate:restore-quiesce
                            {restore_uid : Unique identifier for the restore operation}
                            {--timeout=15 : Maximum seconds to drain in-flight writers and queue jobs}
                            {--operator-id= : ID of the operator performing quiescence}
                            {--force : Force quiescence bypassing interactive prompt}';

    protected $description = 'Transition application to quiesced state for system restore';

    protected RestoreOperationalGuard $guard;

    public function __construct(RestoreOperationalGuard $guard)
    {
        parent::__construct();
        $this->guard = $guard;
    }

    public function handle(): int
    {
        $restoreUid = (string) $this->argument('restore_uid');
        $timeout = (int) $this->option('timeout');
        $operatorId = $this->option('operator-id');

        if (empty($restoreUid)) {
            $this->error('Error: restore_uid argument cannot be empty.');
            return self::FAILURE;
        }

        $operator = null;
        $operatorName = null;
        if ($operatorId) {
            $operator = User::find($operatorId);
            $operatorName = $operator ? $operator->name : null;
        }

        if (!$this->option('force')) {
            $confirmed = $this->confirm(
                "Are you sure you want to QUIESCE the system for restore UID [{$restoreUid}]? This will reject HTTP writes and pause queue workers.",
                false
            );

            if (!$confirmed) {
                $this->warn('Quiescence aborted by operator.');
                return self::FAILURE;
            }
        }

        $this->info("Initiating quiescence for restore UID [{$restoreUid}] (timeout: {$timeout}s)...");

        try {
            $result = $this->guard->quiesce($restoreUid, $timeout, $operator ? $operator->id : ($operatorId ? (int) $operatorId : null), $operatorName);

            $this->info("Successfully QUIESCED the system for restore UID [{$restoreUid}].");
            $this->line('Transitioned At: ' . ($result['transitioned_at_iso'] ?? 'N/A'));
            $this->line('Pre-existing Maintenance Mode: ' . ($result['pre_existing_maintenance_mode'] ? 'Preserved' : 'None'));
            $this->line('Queue Workers: Quiesced and reserved jobs drained.');

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error('Failed to quiesce system: ' . $e->getMessage());
            return self::FAILURE;
        }
    }
}
