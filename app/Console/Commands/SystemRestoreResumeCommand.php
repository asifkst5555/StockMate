<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\RestoreOperationalGuard;
use Illuminate\Console\Command;
use Throwable;

class SystemRestoreResumeCommand extends Command
{
    protected $signature = 'stockmate:restore-resume
                            {restore_uid : Unique identifier for the restore operation}
                            {--operator-id= : ID of the operator performing resume}
                            {--force : Force resume bypassing interactive prompt}';

    protected $description = 'Resume application traffic and queue workers after system restore';

    protected RestoreOperationalGuard $guard;

    public function __construct(RestoreOperationalGuard $guard)
    {
        parent::__construct();
        $this->guard = $guard;
    }

    public function handle(): int
    {
        $restoreUid = (string) $this->argument('restore_uid');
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
                "Are you sure you want to RESUME the system for restore UID [{$restoreUid}]? This will restore traffic and queue workers.",
                false
            );

            if (!$confirmed) {
                $this->warn('Resume aborted by operator.');
                return self::FAILURE;
            }
        }

        $this->info("Initiating resume for restore UID [{$restoreUid}]...");

        try {
            $result = $this->guard->resume($restoreUid, $operator ? $operator->id : ($operatorId ? (int) $operatorId : null), $operatorName);

            $this->info("Successfully RESUMED the system for restore UID [{$restoreUid}]. Current state: {$result['state']}.");
            $this->line('Transitioned At: ' . ($result['transitioned_at_iso'] ?? 'N/A'));
            $this->line('Pre-existing Maintenance Mode: ' . (!empty($result['pre_existing_maintenance_mode']) || !empty($result['pre_existing_maintenance_preserved']) ? 'Maintained (not disabled)' : 'None'));

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error('Failed to resume system: ' . $e->getMessage());
            return self::FAILURE;
        }
    }
}
