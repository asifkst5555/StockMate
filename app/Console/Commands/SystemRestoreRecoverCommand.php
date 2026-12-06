<?php

namespace App\Console\Commands;

use App\Services\SystemRestoreCrashRecoveryService;
use Illuminate\Console\Command;
use RuntimeException;

class SystemRestoreRecoverCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'stockmate:restore-recover
                            {restore_uid? : The UUID/UID of the unresolved restore operation to recover}
                            {--key-file= : Path to secure encryption key file (permissions 0400/0600)}
                            {--force : Force execution without interactive confirmation}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Super Admin Manual Crash Recovery Engine (Reconciles crashed or unresolved restores)';

    protected SystemRestoreCrashRecoveryService $recoveryService;

    public function __construct(?SystemRestoreCrashRecoveryService $recoveryService = null)
    {
        parent::__construct();
        $this->recoveryService = $recoveryService ?? new SystemRestoreCrashRecoveryService();
    }

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        // Enforce CLI execution
        if (php_sapi_name() !== 'cli' && !app()->runningInConsole()) {
            $this->error("Restore recovery can only be executed via the Artisan command-line interface.");
            return Command::FAILURE;
        }

        $this->info("================================================================================");
        $this->info(" STOCKMATE — SUPER ADMIN RESTORE CRASH RECOVERY ENGINE (GATE 3.3.1)");
        $this->info("================================================================================");

        $restoreUid = $this->argument('restore_uid');
        $isForce = (bool) $this->option('force');

        // Resolve encryption key safely (fails closed if journal verification is needed)
        $key = $this->resolveEncryptionKeySafely();

        // If restore_uid is omitted, scan for unresolved operations
        if (empty($restoreUid)) {
            $unresolved = $this->recoveryService->detectUnresolvedRestores($key);

            if (empty($unresolved)) {
                $this->info("  [✓] System is CLEAN. Zero unresolved restore operations detected.");
                return Command::SUCCESS;
            }

            if (count($unresolved) > 1) {
                $this->warn("Multiple unresolved restore operations detected in system:");
                foreach ($unresolved as $uid => $op) {
                    $this->line("  - UID: {$uid} [{$op['classification']}] - {$op['reason']}");
                }
                $this->error("Please specify a specific restore UID to recover: 'php artisan stockmate:restore-recover {restore_uid}'");
                return Command::FAILURE;
            }

            $restoreUid = array_key_first($unresolved);
            $this->line("Auto-detected single unresolved restore operation: <fg=cyan>{$restoreUid}</>");
        }

        // Get inspection before confirmation
        $status = $this->recoveryService->getRecoveryStatus($restoreUid, $key);
        $op = $status['operations'][$restoreUid] ?? null;

        if (!$op) {
            $this->warn("No active or unresolved restore artifacts found for UID '{$restoreUid}'.");
            if (!$isForce && !$this->confirm("Operation '{$restoreUid}' appears clean. Check for idempotency resolution?", true)) {
                return Command::INVALID;
            }
        } else {
            $this->line("Operation Classification: " . $op['classification']);
            $this->line("Diagnosis: " . $op['reason']);
            $this->newLine();

            // Fail fast without confirmation on hard invariant failures
            if ($op['classification'] === SystemRestoreCrashRecoveryService::CLASSIFICATION_JOURNAL_INVALID) {
                $this->error("CANNOT RECOVER: Journal integrity failure ({$op['reason']}).");
                $this->error("All artifacts are preserved for manual investigation. Halting safely.");
                return Command::FAILURE;
            }

            if ($op['classification'] === SystemRestoreCrashRecoveryService::CLASSIFICATION_UNCERTAIN_COMMIT) {
                $this->error("CANNOT RECOVER: Authoritative database commit outcome could not be established.");
                $this->error("MariaDB may be offline, timed out, or unverified. All artifacts preserved. Halting safely.");
                return Command::FAILURE;
            }

            if ($op['classification'] === SystemRestoreCrashRecoveryService::CLASSIFICATION_INCOMPLETE) {
                $this->error("CANNOT RECOVER: Incomplete artifacts without valid journal ({$op['reason']}).");
                $this->error("All artifacts preserved. Halting safely.");
                return Command::FAILURE;
            }
        }

        if (!$isForce) {
            if (!$this->confirm("Proceed with crash recovery reconciliation for restore '{$restoreUid}'?", true)) {
                $this->warn("Operation cancelled by user.");
                return Command::INVALID;
            }
        }

        $this->info("Executing crash recovery protocol for '{$restoreUid}'...");

        try {
            $result = $this->recoveryService->recoverOperation($restoreUid, $key);

            $this->newLine();
            $this->info("--- RECOVERY EXECUTION REPORT ---");
            $this->line("  [✓] Restore UID: " . $result['restore_uid']);
            $this->line("  [✓] Classification: " . $result['classification']);
            $this->line("  [✓] Action Executed: " . $result['action_taken']);
            $this->line("  [✓] Details: " . $result['details']);
            $this->newLine();

            $this->info("================================================================================");
            $this->info(" CRASH RECOVERY COMPLETED SAFELY");
            $this->info(" System state is now consistent and safe for subsequent operations.");
            $this->info("================================================================================");

            return Command::SUCCESS;
        } catch (\Throwable $e) {
            $this->newLine();
            $this->error("Crash recovery failed: " . $e->getMessage());
            return Command::FAILURE;
        }
    }

    /**
     * Resolve encryption key safely from key-file, environment, or hidden interactive prompt.
     */
    protected function resolveEncryptionKeySafely(): ?string
    {
        $keyFile = $this->option('key-file');

        if ($keyFile !== null && $keyFile !== '') {
            if (!file_exists($keyFile)) {
                $this->error("Key file not found: {$keyFile}");
                return null;
            }

            if (is_link($keyFile)) {
                $this->error("Insecure key file: Symbolic links are not permitted for key files ({$keyFile}).");
                return null;
            }

            if (!is_file($keyFile)) {
                $this->error("Invalid key file: Path is not a regular file ({$keyFile}).");
                return null;
            }

            // Verify restrictive file permissions on POSIX systems
            if (DIRECTORY_SEPARATOR === '/' && function_exists('posix_getpwuid')) {
                $perms = fileperms($keyFile) & 0777;
                if ($perms !== 0400 && $perms !== 0600) {
                    $this->error(sprintf(
                        "Insecure permissions on key file (%s). File permissions must be 0400 or 0600 (current: 0%o).",
                        $keyFile,
                        $perms
                    ));
                    return null;
                }
            }

            $rawKey = file_get_contents($keyFile);
            if ($rawKey === false || strlen(trim($rawKey)) === 0) {
                $this->error("Key file is empty or unreadable: {$keyFile}");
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

        // If real interactive TTY terminal, prompt with $this->secret()
        $isTty = function_exists('posix_isatty') ? @posix_isatty(STDIN) : false;
        if ($this->input->isInteractive() && $isTty) {
            $secretKey = $this->secret('Enter 32-byte encryption key (optional, press Enter if none):');
            if (!empty($secretKey)) {
                $trimmed = trim($secretKey);
                if (strlen($trimmed) === 64 && ctype_xdigit($trimmed)) {
                    return hex2bin($trimmed);
                }
                return $trimmed;
            }
        }

        return null;
    }
}
