<?php

namespace App\Services;

use App\Models\StockMovement;
use App\Models\SystemBackup;
use App\Models\SystemRestoreAudit;
use App\Models\User;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use InvalidArgumentException;
use PDO;
use RuntimeException;
use ZipArchive;

class SystemRestorePreflightService
{
    /**
     * Authoritative hard limits.
     */
    public const MAX_UNCOMPRESSED_SIZE = 524288000; // 500 MB
    public const MAX_TOTAL_RECORDS = 100000;
    public const MAX_FILE_COUNT = 100000;
    public const MAX_SINGLE_FILE_SIZE = 52428800; // 50 MB
    public const MAX_COMPRESSION_RATIO = 50.0;

    /**
     * Protected invariant canonical SHA-256 fingerprint.
     */
    public const INVARIANT_3234_SHA256 = '3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58';

    protected SystemBackupService $backupService;
    protected SystemRestoreCrashRecoveryService $crashRecoveryService;
    protected FilesystemCapacityService $capacityService;

    public function __construct(
        ?SystemBackupService $backupService = null,
        ?SystemRestoreCrashRecoveryService $crashRecoveryService = null,
        ?FilesystemCapacityService $capacityService = null
    ) {
        $this->backupService = $backupService ?? new SystemBackupService();
        $this->crashRecoveryService = $crashRecoveryService ?? new SystemRestoreCrashRecoveryService();
        $this->capacityService = $capacityService ?? new FilesystemCapacityService();
    }

    public function getCapacityService(): FilesystemCapacityService
    {
        return $this->capacityService;
    }

    public function setCapacityService(FilesystemCapacityService $service): self
    {
        $this->capacityService = $service;
        return $this;
    }

    public function getCrashRecoveryService(): SystemRestoreCrashRecoveryService
    {
        return $this->crashRecoveryService;
    }

    public function setCrashRecoveryService(SystemRestoreCrashRecoveryService $service): self
    {
        $this->crashRecoveryService = $service;
        return $this;
    }

    /**
     * Validate the physical archive, cryptographic authentication, manifest, and data integrity.
     */
    public function validateArchive(SystemBackup $backup, ?string $encryptionKey = null): array
    {
        $encryptedPath = storage_path('app/' . $backup->file_path);

        if (!File::exists($encryptedPath) || !is_readable($encryptedPath)) {
            throw new InvalidArgumentException("Backup archive file not found or unreadable at: {$encryptedPath}");
        }

        // 1. Verify archive-level SHA-256 against database record
        $computedArchiveHash = hash_file('sha256', $encryptedPath);
        if ($computedArchiveHash !== $backup->checksum) {
            throw new RuntimeException("Archive checksum verification failed. Recorded: {$backup->checksum}, Computed: {$computedArchiveHash}");
        }

        // 2. Resolve encryption key (fails closed)
        $resolvedKey = $this->backupService->resolveEncryptionKey($encryptionKey);

        // 3. Decrypt archive into temporary staging file to inspect contents
        $tempDecryptedZip = storage_path("app/private/temp_preflight_{$backup->backup_uid}.zip");
        File::ensureDirectoryExists(dirname($tempDecryptedZip));

        try {
            $this->backupService->decryptArchiveStream($encryptedPath, $tempDecryptedZip, $resolvedKey);

            $zip = new ZipArchive();
            if ($zip->open($tempDecryptedZip) !== true) {
                throw new RuntimeException("Decrypted archive is not a valid ZIP file.");
            }

            // 4. Zip-bomb and entry validation
            $numFiles = $zip->numFiles;
            if ($numFiles > self::MAX_FILE_COUNT) {
                throw new RuntimeException("Archive entry count ({$numFiles}) exceeds maximum allowed limit of " . self::MAX_FILE_COUNT);
            }

            $totalUncompressedBytes = 0;
            $tableFiles = [];

            for ($i = 0; $i < $numFiles; $i++) {
                $stat = $zip->statIndex($i);
                $name = $stat['name'];
                $size = $stat['size'];
                $compSize = $stat['comp_size'];

                // Path traversal protection
                if (str_contains($name, '..') || str_starts_with($name, '/') || str_starts_with($name, '\\')) {
                    throw new RuntimeException("Insecure archive entry path detected: {$name}");
                }

                if ($size > self::MAX_SINGLE_FILE_SIZE) {
                    throw new RuntimeException("Archive entry {$name} exceeds single file size limit of " . self::MAX_SINGLE_FILE_SIZE . " bytes.");
                }

                $totalUncompressedBytes += $size;
                if ($totalUncompressedBytes > self::MAX_UNCOMPRESSED_SIZE) {
                    throw new RuntimeException("Total uncompressed archive size exceeds maximum ceiling of " . self::MAX_UNCOMPRESSED_SIZE . " bytes.");
                }

                if ($size > 1048576 && $compSize > 0) {
                    $ratio = $size / $compSize;
                    if ($ratio > self::MAX_COMPRESSION_RATIO) {
                        throw new RuntimeException("Suspicious compression ratio ({$ratio}:1) for entry: {$name}");
                    }
                }

                if (str_starts_with($name, 'data/') && str_ends_with($name, '.jsonl')) {
                    $tableName = substr($name, 5, -6);
                    $tableFiles[$tableName] = $stat;
                }
            }

            // 5. Read and validate manifest.json
            $manifestJson = $zip->getFromName('manifest.json');
            if ($manifestJson === false) {
                throw new RuntimeException("Missing required manifest.json in backup archive.");
            }

            $manifest = json_decode($manifestJson, true);
            if (!is_array($manifest)) {
                throw new RuntimeException("Invalid or corrupted manifest.json structure.");
            }

            // Validate required manifest keys
            $requiredKeys = ['backup_uid', 'version', 'included_tables', 'table_counts', 'table_checksums', 'total_database_records'];
            foreach ($requiredKeys as $req) {
                if (!array_key_exists($req, $manifest)) {
                    throw new RuntimeException("Manifest missing required key: {$req}");
                }
            }

            if ($manifest['version'] !== '2.0.0-full-system') {
                throw new RuntimeException("Unsupported backup version: {$manifest['version']}. Expected 2.0.0-full-system.");
            }

            if ((int) $manifest['total_database_records'] > self::MAX_TOTAL_RECORDS) {
                throw new RuntimeException("Archive record count ({$manifest['total_database_records']}) exceeds capacity limit of " . self::MAX_TOTAL_RECORDS);
            }

            // 6. Validate table inventory and per-table SHA-256 checksums
            $includedTables = $manifest['included_tables'];
            $tableChecksums = $manifest['table_checksums'];
            $tablesVerified = 0;

            foreach ($includedTables as $table) {
                if (!isset($tableFiles[$table])) {
                    throw new RuntimeException("Table '{$table}' specified in manifest is missing from archive data/ directory.");
                }

                $jsonlContent = $zip->getFromName("data/{$table}.jsonl");
                if ($jsonlContent === false) {
                    throw new RuntimeException("Unable to read data/{$table}.jsonl from archive.");
                }

                $computedTableHash = hash('sha256', $jsonlContent);
                $expectedTableHash = $tableChecksums[$table] ?? null;

                if ($computedTableHash !== $expectedTableHash) {
                    throw new RuntimeException("Per-table SHA-256 checksum mismatch for '{$table}'. Expected: {$expectedTableHash}, Computed: {$computedTableHash}");
                }

                $tablesVerified++;
            }

            // 7. Extract migrations from data/migrations.jsonl if not directly in manifest
            if (!isset($manifest['migrations']) && isset($tableFiles['migrations'])) {
                $migrationsJsonl = $zip->getFromName('data/migrations.jsonl');
                if ($migrationsJsonl !== false) {
                    $migList = [];
                    $lines = explode("\n", trim($migrationsJsonl));
                    foreach ($lines as $line) {
                        if ($line === '') continue;
                        $row = json_decode($line, true);
                        if (isset($row['migration'])) {
                            $migList[] = (string) $row['migration'];
                        }
                    }
                    $manifest['migrations'] = $migList;
                }
            }

            $zip->close();

            return [
                'valid' => true,
                'backup_uid' => $manifest['backup_uid'],
                'version' => $manifest['version'],
                'total_records' => (int) $manifest['total_database_records'],
                'uncompressed_size' => $totalUncompressedBytes,
                'tables_verified' => $tablesVerified,
                'media_counts' => $manifest['media_counts'] ?? [],
                'manifest' => $manifest,
            ];
        } finally {
            if (File::exists($tempDecryptedZip)) {
                File::delete($tempDecryptedZip);
            }
        }
    }

    /**
     * Inspect live database schema compatibility against the backup manifest.
     */
    public function validateSchemaCompatibility(array $manifest): array
    {
        $dbName = config('database.connections.mysql.database', env('DB_DATABASE', 'digital_inventory_pos'));

        // 1. Query live tables and storage engines
        $rows = DB::select('SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = :db ORDER BY TABLE_NAME ASC', ['db' => $dbName]);
        $liveTables = [];
        $liveEngines = [];
        foreach ($rows as $r) {
            $liveTables[] = $r->TABLE_NAME;
            $liveEngines[$r->TABLE_NAME] = (string) $r->ENGINE;
        }

        $includedTables = $manifest['included_tables'] ?? [];
        $missingTables = [];
        $incompatibleEngines = [];

        foreach ($includedTables as $table) {
            if (!in_array($table, $liveTables, true)) {
                $missingTables[] = $table;
                continue;
            }

            $engine = $liveEngines[$table] ?? '';
            if (strcasecmp($engine, 'InnoDB') !== 0) {
                $incompatibleEngines[$table] = $engine;
            }
        }

        if (!empty($missingTables)) {
            throw new RuntimeException("Live schema is missing tables required by backup archive: " . implode(', ', $missingTables));
        }

        if (!empty($incompatibleEngines)) {
            throw new RuntimeException("Live tables use non-InnoDB storage engines incompatible with consistent transactions: " . json_encode($incompatibleEngines));
        }

        // 2. Migration compatibility validation
        $codebaseFiles = array_map(function ($f) {
            return basename($f, '.php');
        }, glob(database_path('migrations/*.php')));

        $liveMigrations = DB::table('migrations')->pluck('migration')->toArray();
        $archiveMigrations = $manifest['migrations'] ?? [];
        $missingFromCodebase = [];
        $pendingInLiveDb = [];

        if (!empty($archiveMigrations)) {
            $missingFromCodebase = array_values(array_diff($archiveMigrations, $codebaseFiles));
            if (!empty($missingFromCodebase)) {
                throw new RuntimeException("Migration compatibility failure: Backup archive requires migrations not available in current application code: " . implode(', ', $missingFromCodebase));
            }

            $pendingInLiveDb = array_values(array_diff($archiveMigrations, $liveMigrations));
        }

        // 3. Column-level schema compatibility (if table_schemas is present in manifest)
        $schemaCompatibilityLevel = 'table_level_only';
        $schemaWarning = null;
        $columnsChecked = 0;

        if (isset($manifest['table_schemas']) && is_array($manifest['table_schemas'])) {
            $schemaCompatibilityLevel = 'column_level_full';
            $archiveSchemas = $manifest['table_schemas'];

            $liveColsRows = DB::select('SELECT TABLE_NAME, COLUMN_NAME, DATA_TYPE, COLUMN_TYPE, COLUMN_KEY 
                FROM information_schema.COLUMNS 
                WHERE TABLE_SCHEMA = :db 
                ORDER BY TABLE_NAME ASC, ORDINAL_POSITION ASC', ['db' => $dbName]);

            $liveCols = [];
            $livePks = [];
            foreach ($liveColsRows as $cr) {
                $t = $cr->TABLE_NAME;
                $c = $cr->COLUMN_NAME;
                $liveCols[$t][$c] = [
                    'data_type' => strtolower((string) $cr->DATA_TYPE),
                    'column_type' => strtolower((string) $cr->COLUMN_TYPE),
                ];
                if (strtoupper((string) $cr->COLUMN_KEY) === 'PRI') {
                    $livePks[$t][] = $c;
                }
            }

            foreach ($archiveSchemas as $table => $tMeta) {
                if (!isset($liveCols[$table])) {
                    continue; // Already handled by missingTables check
                }

                $archiveCols = $tMeta['columns'] ?? [];
                foreach ($archiveCols as $colName => $cMeta) {
                    $columnsChecked++;
                    if (!isset($liveCols[$table][$colName])) {
                        throw new RuntimeException("Schema compatibility failure: Live table '{$table}' is missing required column '{$colName}' from backup archive.");
                    }

                    $expectedType = $cMeta['data_type'] ?? '';
                    $liveType = $liveCols[$table][$colName]['data_type'] ?? '';

                    if ($expectedType !== '' && $liveType !== '' && $expectedType !== $liveType) {
                        throw new RuntimeException("Schema compatibility failure: Incompatible column type for '{$table}.{$colName}'. Archive expects '{$expectedType}', live database has '{$liveType}'.");
                    }
                }

                if (isset($tMeta['primary_key']) && is_array($tMeta['primary_key'])) {
                    $expectedPk = $tMeta['primary_key'];
                    $actualPk = $livePks[$table] ?? [];
                    sort($expectedPk);
                    sort($actualPk);
                    if ($expectedPk !== $actualPk) {
                        throw new RuntimeException("Schema compatibility failure: Primary key mismatch on table '{$table}'. Archive: [" . implode(',', $expectedPk) . "], Live: [" . implode(',', $actualPk) . "]");
                    }
                }
            }
        } else {
            $schemaWarning = 'Archive manifest does not contain column-level schema metadata (Version 2.0.0-full-system); column definitions and data types cannot be preflight-validated and will be validated during ingestion.';
        }

        return [
            'compatible' => true,
            'schema_compatibility_level' => $schemaCompatibilityLevel,
            'schema_warning' => $schemaWarning,
            'tables_checked' => count($includedTables),
            'columns_checked' => $columnsChecked,
            'live_tables_count' => count($liveTables),
            'live_migrations_count' => count($liveMigrations),
            'codebase_migrations_count' => count($codebaseFiles),
            'archive_migrations_count' => count($archiveMigrations),
            'missing_from_codebase' => $missingFromCodebase,
            'pending_in_live_db' => $pendingInLiveDb,
            'missing_tables' => $missingTables,
            'incompatible_engines' => $incompatibleEngines,
        ];
    }

    /**
     * Validate foreign key constraints and execute explicit orphan queries across all formal constraints.
     */
    public function validateForeignKeysAndOrphans(): array
    {
        $fks = DB::select('SELECT CONSTRAINT_NAME, TABLE_NAME, COLUMN_NAME, REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL');

        $checked = 0;
        $orphanErrors = [];

        foreach ($fks as $fk) {
            $cTable = $fk->TABLE_NAME;
            $cCol = $fk->COLUMN_NAME;
            $pTable = $fk->REFERENCED_TABLE_NAME;
            $pCol = $fk->REFERENCED_COLUMN_NAME;

            // Explicit LEFT JOIN query to detect orphan child records
            $sql = "SELECT COUNT(*) as orphans FROM `{$cTable}` c LEFT JOIN `{$pTable}` p ON c.`{$cCol}` = p.`{$pCol}` WHERE c.`{$cCol}` IS NOT NULL AND p.`{$pCol}` IS NULL";
            $res = DB::selectOne($sql);
            $orphanCount = (int) ($res->orphans ?? 0);

            if ($orphanCount > 0) {
                $orphanErrors[] = [
                    'constraint' => $fk->CONSTRAINT_NAME,
                    'child_table' => $cTable,
                    'child_col' => $cCol,
                    'parent_table' => $pTable,
                    'parent_col' => $pCol,
                    'orphan_count' => $orphanCount,
                ];
            }
            $checked++;
        }

        if (!empty($orphanErrors)) {
            throw new RuntimeException("Preflight foreign-key integrity validation failed: Orphan records detected in database: " . json_encode($orphanErrors));
        }

        return [
            'valid' => true,
            'constraints_checked' => $checked,
            'orphans_found' => 0,
        ];
    }

    /**
     * Dedicated validator for protected invariant stock_movements.id = 3234.
     */
    public function validateProtectedInvariant(): array
    {
        $pdo = DB::connection()->getPdo();
        $stmt = $pdo->prepare('SELECT `id`, `tenant_id`, `warehouse_id`, `product_id`, `type`, `quantity_change`, `quantity_before`, `quantity_after`, `unit_cost`, `reference_type`, `reference_id`, `note`, `user_id`, `created_at`, `updated_at` FROM `stock_movements` WHERE `id` = 3234');
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            throw new RuntimeException("Critical invariant failure: stock_movements.id = 3234 does not exist in the database.");
        }

        // Construct canonical 15-column serialized string
        $canonicalString = sprintf(
            'id=%d|tenant_id=%s|warehouse_id=%d|product_id=%d|type=%s|quantity_change=%.4f|quantity_before=%.4f|quantity_after=%.4f|unit_cost=%.4f|reference_type=%s|reference_id=%d|note=%s|user_id=%d|created_at=%s|updated_at=%s',
            $row['id'],
            $row['tenant_id'],
            $row['warehouse_id'],
            $row['product_id'],
            $row['type'],
            (float) $row['quantity_change'],
            (float) $row['quantity_before'],
            (float) $row['quantity_after'],
            (float) $row['unit_cost'],
            $row['reference_type'],
            $row['reference_id'],
            $row['note'] === null ? 'NULL' : $row['note'],
            $row['user_id'],
            $row['created_at'],
            $row['updated_at']
        );

        $computedHash = hash('sha256', $canonicalString);

        if ($computedHash !== self::INVARIANT_3234_SHA256) {
            throw new RuntimeException("Critical invariant fingerprint mismatch for stock_movements.id = 3234. Expected: " . self::INVARIANT_3234_SHA256 . ", Computed: {$computedHash}");
        }

        // Verify formal parent relationships exist
        $productExists = DB::table('products')->where('id', (int) $row['product_id'])->exists();
        if (!$productExists) {
            throw new RuntimeException("Invariant relational failure: Referenced product #{$row['product_id']} does not exist.");
        }

        $warehouseExists = DB::table('warehouses')->where('id', (int) $row['warehouse_id'])->exists();
        if (!$warehouseExists) {
            throw new RuntimeException("Invariant relational failure: Referenced warehouse #{$row['warehouse_id']} does not exist.");
        }

        // Note: sales.id = 546 is explicitly NOT required (verified purged historically).

        return [
            'valid' => true,
            'id' => 3234,
            'canonical_hash' => $computedHash,
            'product_verified' => true,
            'warehouse_verified' => true,
        ];
    }

    /**
     * Run complete non-destructive preflight validation suite and record audit log.
     */
    public function runPreflight(SystemBackup $backup, ?string $encryptionKey = null, ?User $user = null): array
    {
        $restoreUid = 'rest_' . (string) Str::uuid();
        $startTime = hrtime(true);

        $audit = SystemRestoreAudit::create([
            'restore_uid' => $restoreUid,
            'backup_uid' => $backup->backup_uid,
            'user_id' => $user->id ?? $backup->user_id,
            'source_filename' => $backup->filename,
            'tables_restored' => [],
            'media_files_restored' => 0,
            'pre_restore_snapshot_path' => null,
            'status' => 'started',
            'failure_reason' => null,
            'ip_address' => request()->ip() ?? '127.0.0.1',
            'user_agent' => request()->userAgent() ?? 'Artisan CLI / Preflight',
        ]);

        try {
            // 0. Unresolved restore detection & fail-closed check
            $unresolved = $this->crashRecoveryService->detectUnresolvedRestores($encryptionKey);
            if (!empty($unresolved)) {
                $uids = array_keys($unresolved);
                $firstUid = reset($uids);
                $info = $unresolved[$firstUid];
                $classification = $info['classification'] ?? 'UNRESOLVED';
                $reason = $info['reason'] ?? 'Unresolved restore artifacts exist on disk.';
                throw new RuntimeException(
                    "System restore preflight blocked: Unresolved restore operations detected in system " .
                    "(UID: '{$firstUid}', Classification: {$classification}). {$reason} " .
                    "Run 'php artisan stockmate:restore-status' and 'php artisan stockmate:restore-recover' before attempting a new restore."
                );
            }

            // 1. Archive validation
            $archiveValidation = $this->validateArchive($backup, $encryptionKey);

            // 2. Schema compatibility
            $schemaValidation = $this->validateSchemaCompatibility($archiveValidation['manifest']);

            // 3. Foreign-key & orphan checks
            $fkValidation = $this->validateForeignKeysAndOrphans();

            // 4. Invariant 3234 validation
            $invariantValidation = $this->validateProtectedInvariant();

            // 5. Recovery snapshot & Dual-Device filesystem capacity verification (Gate 3.3.4)
            $uncompressedSize = (int) ($archiveValidation['uncompressed_size'] ?? 0);
            $mediaCount = is_array($archiveValidation['manifest']['media_counts'] ?? null)
                ? (int) array_sum($archiveValidation['manifest']['media_counts'])
                : 50;

            // Requirements for pre-restore snapshot and private extraction
            $snapshotRequiredBytes = (int) ($uncompressedSize * 1.5);
            $stagingRequiredBytes = (int) ($uncompressedSize * 1.5);
            // Requirements for public uploads media promotion
            $mediaEstimatedBytes = max(1048576, (int) ($uncompressedSize * 0.3));

            $destinationsRequirements = [
                [
                    'id' => 'private_snapshot',
                    'label' => 'Recovery Snapshot Storage',
                    'path' => storage_path('app/backups/system'),
                    'required_bytes' => $snapshotRequiredBytes,
                    'required_inodes' => 100,
                ],
                [
                    'id' => 'private_staging',
                    'label' => 'Private Archive Extraction Staging',
                    'path' => storage_path('app/private'),
                    'required_bytes' => $stagingRequiredBytes,
                    'required_inodes' => 100,
                ],
                [
                    'id' => 'public_uploads',
                    'label' => 'Public Uploads Media Promotion',
                    'path' => public_path('uploads'),
                    'required_bytes' => $mediaEstimatedBytes,
                    'required_inodes' => max(50, $mediaCount),
                ],
            ];

            $capacityValidation = $this->capacityService->validateDestinations($destinationsRequirements);

            $recoverySnapshotContract = [
                'capability_verified' => method_exists($this->backupService, 'createBackup'),
                'snapshot_storage_dir' => storage_path('app/backups/system'),
                'free_disk_space_bytes' => $capacityValidation['destinations']['private_snapshot']['available_bytes'] ?? (int) disk_free_space(storage_path('app')),
                'required_disk_space_bytes' => $uncompressedSize * 3,
                'filesystem_capacity' => $capacityValidation,
            ];

            if (!$capacityValidation['valid']) {
                $errorMsg = implode(' | ', $capacityValidation['failures']);
                throw new RuntimeException("Insufficient free disk space for recovery snapshot. Required: {$recoverySnapshotContract['required_disk_space_bytes']} bytes, Available: {$recoverySnapshotContract['free_disk_space_bytes']} bytes. Details: {$errorMsg}");
            }

            $elapsedMs = round((hrtime(true) - $startTime) / 1000000, 2);

            $result = [
                'preflight_status' => 'passed',
                'restore_uid' => $restoreUid,
                'backup_uid' => $backup->backup_uid,
                'unresolved_recovery_check' => [
                    'status' => 'clean',
                    'unresolved_count' => 0,
                ],
                'archive_validation' => $archiveValidation,
                'schema_validation' => $schemaValidation,
                'fk_validation' => $fkValidation,
                'invariant_validation' => $invariantValidation,
                'recovery_snapshot_contract' => $recoverySnapshotContract,
                'filesystem_capacity' => $capacityValidation,
                'elapsed_ms' => $elapsedMs,
            ];

            // Mark audit completed as preflight
            $audit->update([
                'status' => 'completed',
                'tables_restored' => $archiveValidation['manifest']['included_tables'] ?? [],
            ]);

            return $result;
        } catch (\Throwable $e) {
            Log::error("SystemRestorePreflightService::runPreflight failed: " . $e->getMessage(), [
                'restore_uid' => $restoreUid,
                'backup_uid' => $backup->backup_uid,
            ]);

            $audit->update([
                'status' => 'failed',
                'failure_reason' => $e->getMessage(),
            ]);

            throw $e;
        }
    }
}
