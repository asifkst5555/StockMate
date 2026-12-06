<?php

namespace App\Console\Commands;

use App\Services\SystemRestoreCrashRecoveryService;
use Illuminate\Console\Command;

class SystemRestoreStatusCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'stockmate:restore-status
                            {--json : Output report in structured JSON format}
                            {--key-file= : Path to secure encryption key file (permissions 0400/0600)}
                            {--restore-uid= : Specific restore UID to inspect}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Read-only inspection of system restore state, active locks, WAL journals, and quarantine directories.';

    protected SystemRestoreCrashRecoveryService $recoveryService;

    public function __construct(?SystemRestoreCrashRecoveryService $recoveryService = null)
    {
        parent::__construct();
        $this->recoveryService = $recoveryService ?? new SystemRestoreCrashRecoveryService();
    }

    /**
     * Execute the console command.
     * Strictly read-only; performs zero mutations.
     */
    public function handle(): int
    {
        // Enforce CLI execution
        if (php_sapi_name() !== 'cli' && !app()->runningInConsole()) {
            $this->error("Restore status inspection can only be executed via the Artisan command-line interface.");
            return Command::FAILURE;
        }

        $targetUid = $this->option('restore-uid');
        $asJson = (bool) $this->option('json');

        // Resolve optional encryption key safely to verify HMAC signatures
        $key = $this->resolveEncryptionKeySafely();

        $status = $this->recoveryService->getRecoveryStatus($targetUid, $key);

        if ($asJson) {
            $this->line(json_encode($status, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            return $status['restore_blocked'] ? Command::FAILURE : Command::SUCCESS;
        }

        $this->info("================================================================================");
        $this->info(" STOCKMATE — SYSTEM RESTORE RECOVERY STATUS & CRASH DIAGNOSTIC (READ-ONLY)");
        $this->info("================================================================================");

        // 1. Lock Information
        $lock = $status['lock'];
        $this->line("Lock Status:");
        $this->line("  - File: " . $lock['lock_file']);
        $this->line("  - Active Lock Held on Disk: " . ($lock['is_held_on_disk'] ? "YES (LOCKED)" : "NO (FREE)"));
        if (!empty($lock['metadata'])) {
            $this->line("  - Lock Owner UID: " . ($lock['metadata']['owner_uid'] ?? 'N/A'));
            $this->line("  - Lock Type: " . ($lock['metadata']['type'] ?? 'N/A'));
            $this->line("  - Lock Process PID: " . ($lock['metadata']['pid'] ?? 'N/A'));
        }

        $this->newLine();

        // 2. Overall Assessment
        $overall = $status['overall_classification'];
        $this->line("Overall System Classification: " . $this->formatClassification($overall));
        $this->line("New Restore Blocked: " . ($status['restore_blocked'] ? "<fg=red>YES</>" : "<fg=green>NO</>"));
        $this->line("Operator Intervention Required: " . ($status['operator_intervention_required'] ? "<fg=yellow>YES</>" : "<fg=green>NO</>"));
        $this->line("Unresolved Operations Count: " . $status['operations_count']);
        $this->newLine();

        // 3. Operations Breakdown
        if (empty($status['operations'])) {
            $this->info("  [✓] System is CLEAN. Zero unresolved restore operations detected.");
        } else {
            $this->info("--- RESTORE OPERATIONS DETAIL ---");
            foreach ($status['operations'] as $uid => $op) {
                $this->line("Operation UID: <fg=cyan>{$uid}</>");
                $this->line("  - Classification: " . $this->formatClassification($op['classification']));
                $this->line("  - Reason: " . $op['reason']);

                $dbStatus = $op['db_committed'] === true ? "COMMITTED" : ($op['db_committed'] === false ? "NOT_COMMITTED" : "UNCERTAIN / UNREACHABLE");
                $this->line("  - Database Decision: " . $dbStatus);

                $this->line("  - WAL Journal: " . ($op['has_journal'] ? "Present ({$op['journal_path']})" : "MISSING"));
                if (!empty($op['journal_inspection'])) {
                    $ji = $op['journal_inspection'];
                    $this->line("    * Integrity: " . ($ji['valid'] ? "<fg=green>VALID</>" : "<fg=red>INVALID</>"));
                    if (!$ji['valid']) {
                        $this->line("    * Error: <fg=red>" . $ji['error'] . "</>");
                    }
                    $this->line("    * Events Count: " . $ji['events_count']);
                    $this->line("    * Last Sequence: " . $ji['last_seq']);
                }

                if (!empty($op['public_quarantine'])) {
                    $this->line("  - Public Quarantine: {$op['public_quarantine']} (" . (is_dir($op['public_quarantine']) ? "EXISTS" : "ABSENT") . ")");
                }
                if (!empty($op['private_quarantine'])) {
                    $this->line("  - Private Quarantine: {$op['private_quarantine']} (" . (is_dir($op['private_quarantine']) ? "EXISTS" : "ABSENT") . ")");
                }
                if (!empty($op['staging_dir'])) {
                    $this->line("  - Staging Directory: {$op['staging_dir']} (" . (is_dir($op['staging_dir']) ? "EXISTS" : "ABSENT") . ")");
                }
                if (!empty($op['temp_dir'])) {
                    $this->line("  - Temp Directory: {$op['temp_dir']} (" . (is_dir($op['temp_dir']) ? "EXISTS" : "ABSENT") . ")");
                }
                $this->newLine();
            }
        }

        $this->info("================================================================================");
        $this->info(" Zero modifications performed. Diagnostic is strictly read-only.");
        $this->info("================================================================================");

        return $status['restore_blocked'] ? Command::FAILURE : Command::SUCCESS;
    }

    protected function formatClassification(string $classification): string
    {
        return match ($classification) {
            SystemRestoreCrashRecoveryService::CLASSIFICATION_CLEAN => "<fg=green>CLEAN</>",
            SystemRestoreCrashRecoveryService::CLASSIFICATION_COMMITTED => "<fg=blue>COMMITTED (Awaiting Roll-Forward / Purge)</>",
            SystemRestoreCrashRecoveryService::CLASSIFICATION_NOT_COMMITTED => "<fg=yellow>NOT_COMMITTED (Awaiting Rollback)</>",
            SystemRestoreCrashRecoveryService::CLASSIFICATION_UNCERTAIN_COMMIT => "<fg=red;options=bold>UNCERTAIN_COMMIT (Database Unreachable / Ambiguous)</>",
            SystemRestoreCrashRecoveryService::CLASSIFICATION_JOURNAL_INVALID => "<fg=red;options=bold>JOURNAL_INVALID (Corrupted or Invalid HMAC)</>",
            SystemRestoreCrashRecoveryService::CLASSIFICATION_INCOMPLETE => "<fg=magenta;options=bold>INCOMPLETE (Orphaned Artifacts Missing Journal)</>",
            default => "<fg=white>{$classification}</>",
        };
    }

    /**
     * Resolve encryption key safely from key-file or environment.
     */
    protected function resolveEncryptionKeySafely(): ?string
    {
        $keyFile = $this->option('key-file');

        if ($keyFile !== null && $keyFile !== '') {
            if (!file_exists($keyFile) || is_link($keyFile) || !is_file($keyFile)) {
                $this->warn("Key file not found, is a symlink, or unreadable: {$keyFile}");
                return null;
            }

            // Verify restrictive file permissions on POSIX systems
            if (DIRECTORY_SEPARATOR === '/' && function_exists('posix_getpwuid')) {
                $perms = fileperms($keyFile) & 0777;
                if ($perms !== 0400 && $perms !== 0600) {
                    $this->warn(sprintf(
                        "Insecure permissions on key file (%s). File permissions must be 0400 or 0600 (current: 0%o).",
                        $keyFile,
                        $perms
                    ));
                    return null;
                }
            }

            $rawKey = file_get_contents($keyFile);
            if ($rawKey === false || strlen(trim($rawKey)) === 0) {
                return null;
            }

            $trimmed = trim($rawKey);
            if (strlen($trimmed) === 64 && ctype_xdigit($trimmed)) {
                return hex2bin($trimmed);
            }
            return $trimmed;
        }

        // Check environment / config
        $envKey = config('backup.system_encryption_key', env('SYSTEM_BACKUP_ENCRYPTION_KEY'));
        if (!empty($envKey)) {
            if (strlen($envKey) === 64 && ctype_xdigit($envKey)) {
                return hex2bin($envKey);
            }
            return $envKey;
        }

        return null;
    }
}
