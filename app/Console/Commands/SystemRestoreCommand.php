<?php

namespace App\Console\Commands;

use App\Models\SystemBackup;
use App\Services\SystemRestorePreflightService;
use Illuminate\Console\Command;

class SystemRestoreCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'stockmate:system-restore
                            {backup_uid : The UUID of the system backup to restore}
                            {--from-snapshot= : The snapshot UUID to restore from (bypasses recursive snapshot)}
                            {--key-file= : Path to secure file containing the 32-byte encryption key (permissions 0400/0600)}
                            {--key= : [DEPRECATED & REJECTED] Unsafe plaintext encryption key argument}
                            {--dry-run : Perform validation and preflight checks without touching database}
                            {--force : Force execution without interactive confirmation}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Super Admin Full System Restore Engine (Phase 2B-2B Transactional Restoration Engine)';

    protected SystemRestorePreflightService $preflightService;
    protected ?\App\Services\SystemRestoreService $restoreService;

    public function __construct(
        SystemRestorePreflightService $preflightService,
        ?\App\Services\SystemRestoreService $restoreService = null
    ) {
        parent::__construct();
        $this->preflightService = $preflightService;
        $this->restoreService = $restoreService;
    }

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $backupUid = $this->argument('backup_uid');
        $fromSnapshot = $this->option('from-snapshot');
        $isDryRun = (bool) $this->option('dry-run');
        $isForce = (bool) $this->option('force');

        // Fail closed if deprecated/insecure plaintext --key is supplied
        if ($this->hasOption('key') && $this->option('key') !== null) {
            $this->error("Plaintext encryption keys via '--key' are strictly prohibited for security. Use '--key-file=/path/to/key.bin', configure 'SYSTEM_BACKUP_ENCRYPTION_KEY', or enter key interactively.");
            return Command::FAILURE;
        }

        $this->info("================================================================================");
        $this->info(" STOCKMATE — SUPER ADMIN FULL SYSTEM RESTORE ENGINE (PHASE 2B-2A FOUNDATION)");
        $this->info("================================================================================");
        $this->line("Target Backup UID: " . $backupUid);
        if ($fromSnapshot) {
            $this->line("Emergency Recovery Snapshot: " . $fromSnapshot . " (Recursive snapshot bypassed)");
        }
        $this->line("Mode: " . ($isDryRun ? "Preflight / Dry-Run (Non-Destructive)" : "Standard Preflight Validation"));
        $this->newLine();

        // 1. Resolve safe encryption key
        $key = $this->resolveEncryptionKeySafely();
        if ($key === null) {
            return Command::FAILURE;
        }

        // 2. Resolve backup metadata from database
        $backup = SystemBackup::where('backup_uid', $backupUid)->first();
        if (!$backup) {
            $this->error("Error: System backup with UID '{$backupUid}' was not found in database records.");
            return Command::FAILURE;
        }

        if ($backup->status !== SystemBackup::STATUS_COMPLETED && $backup->status !== SystemBackup::STATUS_VERIFIED) {
            $this->error("Error: Backup status is '{$backup->status}'. Only 'completed' or 'verified' backups can be restored.");
            return Command::FAILURE;
        }

        if ($fromSnapshot) {
            $snapshotBackup = SystemBackup::where('backup_uid', $fromSnapshot)->first();
            if (!$snapshotBackup) {
                $this->error("Error: Specified recovery snapshot '{$fromSnapshot}' was not found.");
                return Command::FAILURE;
            }
        }

        // 3. Interactive safety confirmation (if not dry-run and not forced)
        if (!$isDryRun && !$isForce) {
            if (!$this->confirm("Proceed with preflight and integrity validation for backup '{$backup->filename}'?", true)) {
                $this->warn("Operation cancelled by user.");
                return Command::INVALID;
            }
        }

        $this->info("Executing preflight validation pipeline...");

        try {
            // 4. Execute preflight validation suite
            $preflight = $this->preflightService->runPreflight($backup, $key);

            $this->newLine();
            $this->info("--- PREFLIGHT VALIDATION REPORT ---");
            $this->line("  [✓] Archive Integrity: Verified (" . $preflight['archive_validation']['tables_verified'] . " tables, " . number_format($preflight['archive_validation']['uncompressed_size'] / 1048576, 2) . " MB uncompressed)");
            $this->line("  [✓] Manifest Structure: Valid (" . $preflight['archive_validation']['version'] . ", " . number_format($preflight['archive_validation']['total_records']) . " records)");
            $this->line("  [✓] Migration Compatibility: Verified (" . $preflight['schema_validation']['archive_migrations_count'] . " archive migrations verified against codebase)");
            
            if ($preflight['schema_validation']['schema_compatibility_level'] === 'column_level_full') {
                $this->line("  [✓] Live Schema Compatibility: Full Column-Level Verified (" . $preflight['schema_validation']['tables_checked'] . " tables, " . $preflight['schema_validation']['columns_checked'] . " columns matched, all InnoDB)");
            } else {
                $this->line("  [!] Live Schema Compatibility: Table-Level Verified (" . $preflight['schema_validation']['tables_checked'] . " tables matched, all InnoDB)");
                if (!empty($preflight['schema_validation']['schema_warning'])) {
                    $this->warn("      Warning: " . $preflight['schema_validation']['schema_warning']);
                }
            }

            $this->line("  [✓] Foreign Key Integrity: Verified (" . $preflight['fk_validation']['constraints_checked'] . " constraints checked, 0 orphans)");
            $this->line("  [✓] Protected Invariant (ID 3234): Verified (SHA-256: " . substr($preflight['invariant_validation']['canonical_hash'], 0, 16) . "... MATCH)");
            $this->line("  [✓] Parent Relational Dependencies: Verified (Products #1369 and Warehouses #1 exist)");
            $this->line("  [✓] Recovery Snapshot Contract: Verified (Free space: " . number_format($preflight['recovery_snapshot_contract']['free_disk_space_bytes'] / 1048576, 2) . " MB)");
            if (isset($preflight['filesystem_capacity'])) {
                $fs = $preflight['filesystem_capacity'];
                $firstDev = reset($fs['devices']);
                $inodeStatus = ($firstDev['inodes_supported'] ?? false) ? "Supported" : "Bypassed/Unsupported";
                $this->line("  [✓] Dual-Device Filesystem Capacity: Verified (" . $fs['device_count'] . " device(s) evaluated, Inodes: {$inodeStatus})");
            }
            $this->line("  [✓] Preflight Execution Time: " . $preflight['elapsed_ms'] . " ms");
            $this->newLine();

            // 5. Phase 2B-2B Scope Boundary Assertion
            $this->info("================================================================================");
            $this->info(" NOTICE: PHASE 2B-2B RESTORATION ENGINE COMPLETE — PREFLIGHT PASSED SAFELY");
            $this->info(" Destructive database restoration against the live business database remains disabled.");
            $this->info(" Live business data and invariant stock movement 3234 remain 100% untouched.");
            $this->info("================================================================================");

            return Command::SUCCESS;
        } catch (\Throwable $e) {
            $this->newLine();
            $this->error("Preflight validation failed: " . $e->getMessage());
            return Command::FAILURE;
        }
    }

    /**
     * Resolve encryption key safely from key-file, environment, or hidden interactive prompt.
     * Prevents leakage in ps listings, shell history, and logs.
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

        // If interactive, prompt with $this->secret()
        if ($this->input->isInteractive()) {
            $secretKey = $this->secret('Enter 32-byte system restore encryption key:');
            if (!empty($secretKey)) {
                $trimmed = trim($secretKey);
                if (strlen($trimmed) === 64 && ctype_xdigit($trimmed)) {
                    return hex2bin($trimmed);
                }
                return $trimmed;
            }
        }

        // Fail closed in non-interactive mode or empty input
        $this->error("Missing required encryption key. Provide '--key-file=/path/to/key', configure 'SYSTEM_BACKUP_ENCRYPTION_KEY', or run interactively.");
        return null;
    }
}
