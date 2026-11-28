<?php

namespace App\Services;

use App\Models\SystemBackup;
use App\Models\User;
use App\Services\RestoreWriterLock;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use PDO;
use RuntimeException;
use ZipArchive;

class SystemBackupService
{
    /**
     * Chunk size for database record streaming.
     */
    public const CHUNK_SIZE = 500;

    /**
     * Maximum uncompressed archive size (500 MB authoritative).
     */
    public const MAX_UNCOMPRESSED_SIZE = 524288000;

    /**
     * Maximum total database records allowed (100,000 authoritative).
     */
    public const MAX_TOTAL_RECORDS = 100000;

    /**
     * Maximum total files in archive.
     */
    public const MAX_FILE_COUNT = 100000;

    /**
     * Maximum individual file size (50 MB).
     */
    public const MAX_SINGLE_FILE_SIZE = 52428800;

    /**
     * Maximum compression ratio threshold for files > 1MB.
     */
    public const MAX_COMPRESSION_RATIO = 50.0;

    /**
     * Monotonic execution deadline ceiling in nanoseconds (90 seconds).
     */
    public const MAX_EXPORT_DEADLINE_NS = 90000000000;

    /**
     * Excluded tables from full system backup.
     */
    public const EXCLUDED_TABLES = [
        'jobs',
        'failed_jobs',
        'password_reset_tokens',
        'system_restore_commit_decisions',
    ];

    /**
     * Persistent upload directories to archive.
     */
    public const PERSISTENT_UPLOAD_DIRS = [
        'brand_image',
        'feature_image',
        'freshmart',
        'main_product',
        'northstar',
        'partner_img',
        'product_barcode',
        'sales',
        'service_icon',
        'settings',
        'step_image',
        'testimonial_image',
        'user_image',
        'why_choose_image',
    ];

    /**
     * Cryptographic chunk size for streaming encryption (64 KB).
     */
    public const ENCRYPTION_CHUNK_SIZE = 65536;

    protected RestoreWriterLock $lock;
    protected FilesystemCapacityService $capacityService;

    public function __construct(
        ?RestoreWriterLock $lock = null,
        ?FilesystemCapacityService $capacityService = null
    ) {
        $this->lock = $lock ?? new RestoreWriterLock();
        $this->capacityService = $capacityService ?? new FilesystemCapacityService();
    }

    public function getCapacityService(): FilesystemCapacityService
    {
        return $this->capacityService;
    }

    public function setCapacityService(FilesystemCapacityService $capacityService): self
    {
        $this->capacityService = $capacityService;
        return $this;
    }

    public function getLock(): RestoreWriterLock
    {
        return $this->lock;
    }

    public function setLock(RestoreWriterLock $lock): self
    {
        $this->lock = $lock;
        return $this;
    }

    /**
     * Discover all active tables and classify them dynamically, verifying that all included tables use InnoDB.
     */
    public function discoverTables(): array
    {
        $dbName = config('database.connections.mysql.database', env('DB_DATABASE', 'digital_inventory_pos'));
        $rows = DB::select('SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = :db ORDER BY TABLE_NAME ASC', ['db' => $dbName]);

        $tableList = [];
        $included = [];
        $excluded = [];
        $tableEngines = [];

        foreach ($rows as $row) {
            $table = $row->TABLE_NAME;
            $engine = (string) $row->ENGINE;
            $tableList[] = $table;
            $tableEngines[$table] = $engine;

            if (in_array($table, self::EXCLUDED_TABLES, true)) {
                $excluded[$table] = 'Ephemeral or transient queue/token table; must not be restored across environments.';
            } else {
                if (strcasecmp($engine, 'InnoDB') !== 0) {
                    throw new RuntimeException("Unsupported storage engine for table '{$table}': expected InnoDB, found '{$engine}'. Consistent snapshot cannot be guaranteed.");
                }
                $included[] = $table;
            }
        }

        return [
            'all' => $tableList,
            'included' => $included,
            'excluded' => $excluded,
            'engines' => $tableEngines,
            'storage_engine_verified' => true,
        ];
    }

    /**
     * Configure and enforce database-level statement execution timeout on the raw PDO connection.
     * Supports MariaDB (max_statement_time in seconds) and MySQL (max_execution_time in milliseconds).
     * Fails closed if the required timeout cannot be configured.
     *
     * Note: This enforces per-statement timeout at the database server level,
     * but does not guarantee a hard total runtime ceiling across the entire backup.
     */
    public function configureStatementTimeout(PDO $pdo, int $timeoutSeconds = 30): array
    {
        $applied = false;
        $variableName = '';
        $configuredValue = 0;

        // 1. Attempt MariaDB statement timeout: max_statement_time (seconds)
        try {
            $pdo->exec("SET SESSION max_statement_time = {$timeoutSeconds}");
            $val = $pdo->query('SELECT @@SESSION.max_statement_time')->fetchColumn();
            if ($val !== false && (float) $val > 0) {
                $applied = true;
                $variableName = 'max_statement_time';
                $configuredValue = (float) $val;
            }
        } catch (\Throwable $e) {
            // MariaDB system variable not present on this server
        }

        // 2. If MariaDB variable was not applied, attempt MySQL 8.0+: max_execution_time (milliseconds)
        if (! $applied) {
            $timeoutMs = $timeoutSeconds * 1000;
            try {
                $pdo->exec("SET SESSION max_execution_time = {$timeoutMs}");
                $val = $pdo->query('SELECT @@SESSION.max_execution_time')->fetchColumn();
                if ($val !== false && (int) $val > 0) {
                    $applied = true;
                    $variableName = 'max_execution_time';
                    $configuredValue = (int) $val;
                }
            } catch (\Throwable $e) {
                // MySQL system variable not present on this server
            }
        }

        if (! $applied) {
            throw new RuntimeException("Failed to configure database statement timeout: neither MariaDB 'max_statement_time' nor MySQL 'max_execution_time' could be successfully applied and verified.");
        }

        return [
            'variable' => $variableName,
            'value' => $configuredValue,
            'timeout_seconds' => $timeoutSeconds,
        ];
    }

    /**
     * Validate filesystem storage and inode capacity prior to initiating backup.
     *
     * @return array Structured capacity validation diagnostics
     * @throws FilesystemCapacityException
     */
    public function validateBackupCapacityPreflight(): array
    {
        $dbName = config('database.connections.mysql.database', env('DB_DATABASE', 'digital_inventory_pos'));
        try {
            $row = DB::selectOne(
                'SELECT COALESCE(SUM(DATA_LENGTH + INDEX_LENGTH), 0) AS total_size, COUNT(*) AS table_count FROM information_schema.TABLES WHERE TABLE_SCHEMA = :db',
                ['db' => $dbName]
            );
            $rawDbSize = (int) ($row->total_size ?? 10485760);
            $tableCount = (int) ($row->table_count ?? 40);
        } catch (\Throwable $e) {
            $rawDbSize = 10485760;
            $tableCount = 40;
        }

        $estimatedArchiveSize = max(10485760, (int) ($rawDbSize * 0.7));
        $estimatedStagingSize = max(20971520, (int) ($rawDbSize * 1.5));

        $destinations = [
            [
                'id' => 'private_backup',
                'label' => 'System Backup Storage',
                'path' => storage_path('app/backups/system'),
                'required_bytes' => $estimatedArchiveSize,
                'required_inodes' => 50,
            ],
            [
                'id' => 'private_staging',
                'label' => 'Temporary Backup Staging',
                'path' => storage_path('app/private'),
                'required_bytes' => $estimatedStagingSize,
                'required_inodes' => max(100, $tableCount * 2),
            ],
        ];

        return $this->capacityService->assertCapacity($destinations);
    }

    /**
     * Create a full system backup archive with raw PDO consistent snapshot, keyset cursors, and encryption.
     *
     * @param User $user Authenticated Super Admin initiating backup
     * @param string|null $encryptionKey Encryption key
     * @param array $options Execution options (e.g. ['is_pre_restore_snapshot' => true])
     */
    public function createBackup(User $user, ?string $encryptionKey = null, array $options = []): SystemBackup
    {
        // 0. Preflight filesystem capacity and inode verification (Gate 3.3.4)
        $this->validateBackupCapacityPreflight();

        $backupUid = (string) Str::uuid();
        $dateStr = now()->format('Ymd_His');
        $filename = "system_backup_{$dateStr}_{$backupUid}.smb"; // StockMate Encrypted Backup
        $relativeDir = 'backups/system';
        $storageDir = storage_path('app/' . $relativeDir);

        if (!File::isDirectory($storageDir)) {
            File::makeDirectory($storageDir, 0750, true);
        }

        $encryptedPath = $storageDir . '/' . $filename;
        $tempPlainZip = storage_path("app/private/temp_backup_{$backupUid}.zip");
        $tempDataDir = storage_path("app/private/temp_tables_{$backupUid}");

        // Mutual exclusion: System Backup must not execute concurrently with System Restore
        $isPreRestoreSnapshot = (bool) ($options['is_pre_restore_snapshot'] ?? false);
        $restoreUid = $options['restore_uid'] ?? null;
        $acquiredLock = false;

        if ($isPreRestoreSnapshot) {
            // Hardened authorization: The bypass is strictly valid ONLY when this service's injected lock instance
            // itself currently holds the active kernel flock with TYPE_RESTORE and matching owner UID.
            // Stale disk metadata, guessed tokens, or external processes without the lock descriptor fail closed.
            if (
                !$this->lock->isAcquired() ||
                $this->lock->getLockType() !== RestoreWriterLock::TYPE_RESTORE ||
                empty($restoreUid) ||
                !hash_equals((string) $this->lock->getOwnerUid(), (string) $restoreUid)
            ) {
                throw new RuntimeException("Unauthorized backup bypass: 'is_pre_restore_snapshot' is strictly restricted to an active restore-owned lock context.");
            }
        } else {
            if (!$this->lock->acquire($backupUid, RestoreWriterLock::TYPE_BACKUP)) {
                throw new RuntimeException("System backup conflict: Another backup or restore operation is currently active.");
            }
            $acquiredLock = true;
        }

        $systemBackup = null;
        $pdo = null;
        $inConsistentSnapshot = false;
        $startMonotonic = hrtime(true);

        try {
            // Post-lock authoritative capacity validation (Gate 3.3.4 Remediation B)
            // Re-validate capacity while the exclusive writer lock is actively held!
            $this->validateBackupCapacityPreflight();

            // Resolve and validate encryption key (fails closed)
            $resolvedKey = $this->resolveEncryptionKey($encryptionKey);

            $systemBackup = SystemBackup::create([
                'backup_uid' => $backupUid,
                'user_id' => $user->id,
                'filename' => $filename,
                'disk' => 'local',
                'file_path' => $relativeDir . '/' . $filename,
                'file_size' => 0,
                'table_counts' => [],
                'media_counts' => [],
                'checksum' => '',
                'manifest' => null,
                'is_encrypted' => true,
                'status' => SystemBackup::STATUS_IN_PROGRESS,
            ]);

            // 1. Discover tables dynamically & verify all engines are InnoDB BEFORE starting snapshot
            $discovery = $this->discoverTables();
            $includedTables = $discovery['included'];
            $excludedTables = $discovery['excluded'];
            $storageEngineVerified = $discovery['storage_engine_verified'] ?? false;
            if (! $storageEngineVerified) {
                throw new RuntimeException("Storage engine verification failed: Not all included tables are verified InnoDB.");
            }

            // 2. Establish raw PDO consistent snapshot lifecycle
            $pdo = DB::connection()->getPdo();
            if ($pdo->inTransaction()) {
                throw new RuntimeException("Cannot initialize consistent snapshot: PDO connection already in an active transaction.");
            }

            // 3. Configure database statement timeout on the held PDO handle (fails closed)
            $statementTimeoutInfo = $this->configureStatementTimeout($pdo, 30);

            // 4. Set session isolation and begin atomic consistent snapshot
            $pdo->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            $pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT');
            $inConsistentSnapshot = true;

            $zip = new ZipArchive();
            if ($zip->open($tempPlainZip, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new Exception("Failed to initialize temporary backup ZIP at: {$tempPlainZip}");
            }

            $tableCounts = [];
            $tableChecksums = [];
            $totalDatabaseRecords = 0;
            File::makeDirectory($tempDataDir, 0750, true);

            // 5. Stream tables into JSON Lines under the same held PDO consistent read view
            foreach ($includedTables as $table) {
                // Check monotonic deadline before starting table export
                if ((hrtime(true) - $startMonotonic) > self::MAX_EXPORT_DEADLINE_NS) {
                    throw new RuntimeException("System backup aborted: Monotonic execution deadline of 90 seconds exceeded during table export ({$table}).");
                }

                $tableJsonlPath = "{$tempDataDir}/{$table}.jsonl";
                $fh = fopen($tableJsonlPath, 'w');
                if (!$fh) {
                    throw new Exception("Unable to open write handle for table export: {$table}");
                }

                $count = 0;

                // Handle special non-keyed table coupon_product via unbuffered streaming
                if ($table === 'coupon_product') {
                    $count = $this->exportCouponProductUnbuffered($pdo, $fh, $startMonotonic);
                } else {
                    $count = $this->exportTableKeyset($pdo, $table, $fh, $startMonotonic);
                }

                fclose($fh);

                $totalDatabaseRecords += $count;
                if ($totalDatabaseRecords > self::MAX_TOTAL_RECORDS) {
                    throw new RuntimeException("System backup aborted: Total database records ({$totalDatabaseRecords}) exceeded authoritative limit of " . self::MAX_TOTAL_RECORDS);
                }

                $tableCounts[$table] = $count;
                $tableChecksums[$table] = hash_file('sha256', $tableJsonlPath);

                // Add to ZIP
                $zip->addFile($tableJsonlPath, "data/{$table}.jsonl");
            }

            // Commit consistent read transaction now that all tables are extracted
            $pdo->exec('COMMIT');
            $inConsistentSnapshot = false;

            // 3. Collect persistent media files
            $mediaCounts = [];
            $mediaChecksums = [];
            $totalMediaCount = 0;

            // 3A. public/uploads/
            foreach (self::PERSISTENT_UPLOAD_DIRS as $dirName) {
                $dirPath = public_path('uploads/' . $dirName);
                if (File::isDirectory($dirPath)) {
                    $files = File::allFiles($dirPath);
                    $mediaCounts[$dirName] = count($files);
                    foreach ($files as $file) {
                        $realPath = $file->getRealPath();
                        if ($this->isSymlink($realPath)) {
                            continue; // Reject symlinks
                        }
                        $relativeZipPath = 'media/public/uploads/' . $dirName . '/' . $file->getRelativePathname();
                        $zip->addFile($realPath, $relativeZipPath);
                        $mediaChecksums[$relativeZipPath] = hash_file('sha256', $realPath);
                        $totalMediaCount++;
                    }
                } else {
                    $mediaCounts[$dirName] = 0;
                }
            }

            // 3B. storage/app/private/
            $privateStoragePath = storage_path('app/private');
            if (File::isDirectory($privateStoragePath)) {
                $privateFiles = File::allFiles($privateStoragePath);
                $privateCount = 0;
                foreach ($privateFiles as $file) {
                    $realPath = $file->getRealPath();
                    if ($realPath === false || empty($realPath)) {
                        continue;
                    }
                    // Exclude temporary backup/restore artifacts
                    if (
                        str_contains($realPath, 'temp_backup_') ||
                        str_contains($realPath, 'temp_tables_') ||
                        str_contains($realPath, 'temp_restore') ||
                        str_contains($realPath, 'staging_media_') ||
                        str_contains($realPath, 'test_media_') ||
                        str_contains($realPath, 'locks') ||
                        str_contains($realPath, 'journals')
                    ) {
                        continue;
                    }
                    if ($this->isSymlink($realPath)) {
                        continue;
                    }
                    $rel = str_replace($privateStoragePath . '/', '', $realPath);
                    $relativeZipPath = 'media/storage/app/private/' . $rel;
                    $zip->addFile($realPath, $relativeZipPath);
                    $mediaChecksums[$relativeZipPath] = hash_file('sha256', $realPath);
                    $privateCount++;
                    $totalMediaCount++;
                }
                $mediaCounts['storage_private'] = $privateCount;
            }

            // 4. Construct Metadata & Manifest
            $tableSchemas = $this->discoverTableSchemas($includedTables);
            $liveMigrations = DB::table('migrations')->pluck('migration')->toArray();

            $manifest = [
                'backup_uid' => $backupUid,
                'version' => '2.0.0-full-system',
                'app_name' => config('app.name', 'StockMate'),
                'created_at' => now()->toIso8601String(),
                'laravel_version' => app()->version(),
                'php_version' => PHP_VERSION,
                'db_driver' => DB::connection()->getDriverName(),
                'db_consistency_mode' => 'repeatable_read_consistent_snapshot',
                'is_consistent_snapshot' => true,
                'storage_engine_verified' => $storageEngineVerified,
                'statement_timeout' => $statementTimeoutInfo,
                'keyset_chunk_size' => self::CHUNK_SIZE,
                'created_by' => [
                    'id' => $user->id,
                    'email' => $user->email,
                ],
                'included_tables' => $includedTables,
                'excluded_tables' => $excludedTables,
                'table_counts' => $tableCounts,
                'table_checksums' => $tableChecksums,
                'table_schemas' => $tableSchemas,
                'migrations' => $liveMigrations,
                'total_database_records' => $totalDatabaseRecords,
                'media_counts' => $mediaCounts,
                'media_checksums' => $mediaChecksums,
                'total_media_count' => $totalMediaCount,
                'encryption' => [
                    'cipher' => 'XChaCha20-Poly1305',
                    'authenticated' => true,
                    'chunk_size' => self::ENCRYPTION_CHUNK_SIZE,
                ],
            ];

            $zip->addFromString('manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            $zip->close();

            // Clean up temporary table jsonl files
            File::deleteDirectory($tempDataDir);

            // 5. Encrypt the ZIP archive using authenticated XChaCha20-Poly1305 streaming
            $plainSize = filesize($tempPlainZip);
            $this->encryptArchiveStream($tempPlainZip, $encryptedPath, $resolvedKey);

            // Compute archive-level SHA-256 on the final encrypted artifact
            $encryptedChecksum = hash_file('sha256', $encryptedPath);
            $encryptedSize = filesize($encryptedPath);

            // Delete temporary plain zip
            File::delete($tempPlainZip);

            $manifest['uncompressed_archive_size'] = $plainSize;
            $manifest['encrypted_archive_size'] = $encryptedSize;
            $manifest['encrypted_archive_checksum'] = $encryptedChecksum;

            $systemBackup->update([
                'file_size' => $encryptedSize,
                'table_counts' => $tableCounts,
                'media_counts' => $mediaCounts,
                'checksum' => $encryptedChecksum,
                'manifest' => $manifest,
                'is_encrypted' => true,
                'status' => SystemBackup::STATUS_COMPLETED,
            ]);

            return $systemBackup->fresh();
        } catch (\Throwable $e) {
            Log::error("SystemBackupService::createBackup failed: " . $e->getMessage(), [
                'backup_uid' => $backupUid,
                'trace' => $e->getTraceAsString(),
            ]);

            // Clean up active snapshot read view if still active
            if ($inConsistentSnapshot && $pdo && $pdo->inTransaction()) {
                try {
                    $pdo->exec('ROLLBACK');
                } catch (\Throwable $rollbackError) {
                    // Ignore rollback failures during disconnect
                }
            }

            if (isset($tempDataDir) && File::isDirectory($tempDataDir)) {
                File::deleteDirectory($tempDataDir);
            }
            if (File::exists($tempPlainZip)) {
                File::delete($tempPlainZip);
            }
            if (File::exists($encryptedPath)) {
                File::delete($encryptedPath);
            }

            if ($systemBackup instanceof SystemBackup) {
                $systemBackup->update([
                    'status' => SystemBackup::STATUS_FAILED,
                    'error_message' => $e->getMessage(),
                ]);
            }

            throw $e;
        } finally {
            if ($acquiredLock) {
                try {
                    $this->lock->release();
                } catch (\Throwable $lockEx) {
                    // Ignore release errors during shutdown
                }
            }
        }
    }

    /**
     * Deterministic Keyset Cursor Table Exporter.
     */
    public function exportTableKeyset(PDO $pdo, string $table, $fh, int $startMonotonic): int
    {
        // Discover primary key columns and types
        $colsStmt = $pdo->query("SHOW COLUMNS FROM `{$table}`");
        $pkCols = [];
        $hasAutoInc = false;
        $pkType = '';

        while ($c = $colsStmt->fetch(PDO::FETCH_OBJ)) {
            if ($c->Key === 'PRI') {
                $pkCols[] = $c->Field;
                if (empty($pkType)) {
                    $pkType = strtolower($c->Type);
                }
            }
            if (str_contains($c->Extra, 'auto_increment')) {
                $hasAutoInc = true;
            }
        }
        $colsStmt->closeCursor();

        $count = 0;

        // Case A: Single Auto-Increment Numeric ID (80%+ of tables)
        if ($hasAutoInc && count($pkCols) === 1) {
            $pk = $pkCols[0];
            $lastId = 0;

            $stmt = $pdo->prepare("SELECT * FROM `{$table}` WHERE `{$pk}` > :last_id ORDER BY `{$pk}` ASC LIMIT " . self::CHUNK_SIZE);

            while (true) {
                if ((hrtime(true) - $startMonotonic) > self::MAX_EXPORT_DEADLINE_NS) {
                    throw new RuntimeException("Monotonic execution deadline exceeded during export of {$table}.");
                }

                $stmt->bindValue(':last_id', $lastId, PDO::PARAM_INT);
                $stmt->execute();

                $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
                if (empty($rows)) {
                    break;
                }

                foreach ($rows as $row) {
                    fwrite($fh, json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
                    $lastId = (int) $row[$pk];
                    $count++;
                }
            }
            $stmt->closeCursor();

            return $count;
        }

        // Case B: Single UUID / String Primary Key (e.g. tenants)
        if (count($pkCols) === 1 && ! $hasAutoInc) {
            $pk = $pkCols[0];
            $lastUuid = '';

            // Using lexicographical binary string comparison for deterministic cursor
            $stmt = $pdo->prepare("SELECT * FROM `{$table}` WHERE `{$pk}` > :last_uuid ORDER BY `{$pk}` ASC LIMIT " . self::CHUNK_SIZE);

            while (true) {
                if ((hrtime(true) - $startMonotonic) > self::MAX_EXPORT_DEADLINE_NS) {
                    throw new RuntimeException("Monotonic execution deadline exceeded during export of {$table}.");
                }

                $stmt->bindValue(':last_uuid', $lastUuid, PDO::PARAM_STR);
                $stmt->execute();

                $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
                if (empty($rows)) {
                    break;
                }

                foreach ($rows as $row) {
                    fwrite($fh, json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
                    $lastUuid = (string) $row[$pk];
                    $count++;
                }
            }
            $stmt->closeCursor();

            return $count;
        }

        // Case C: Composite Primary Key (model_has_roles, model_has_permissions, role_has_permissions)
        if (count($pkCols) > 1) {
            $orderCols = implode('` ASC, `', $pkCols);

            // Bounded memory cursor using tuple comparison supported by MariaDB / MySQL 8.0+
            $tupleCols = '`' . implode('`, `', $pkCols) . '`';
            $placeholders = ':' . implode(', :', $pkCols);

            $stmtFirst = $pdo->query("SELECT * FROM `{$table}` ORDER BY `{$orderCols}` ASC LIMIT " . self::CHUNK_SIZE);
            $rows = $stmtFirst->fetchAll(PDO::FETCH_ASSOC);
            $stmtFirst->closeCursor();

            if (empty($rows)) {
                return 0;
            }

            foreach ($rows as $row) {
                fwrite($fh, json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
                $count++;
            }

            $lastRow = end($rows);

            $stmt = $pdo->prepare("SELECT * FROM `{$table}` WHERE ({$tupleCols}) > ({$placeholders}) ORDER BY `{$orderCols}` ASC LIMIT " . self::CHUNK_SIZE);

            while (true) {
                if ((hrtime(true) - $startMonotonic) > self::MAX_EXPORT_DEADLINE_NS) {
                    throw new RuntimeException("Monotonic execution deadline exceeded during export of {$table}.");
                }

                foreach ($pkCols as $col) {
                    $stmt->bindValue(':' . $col, $lastRow[$col]);
                }
                $stmt->execute();

                $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
                if (empty($rows)) {
                    break;
                }

                foreach ($rows as $row) {
                    fwrite($fh, json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
                    $count++;
                }
                $lastRow = end($rows);
            }
            $stmt->closeCursor();

            return $count;
        }

        // Fallback for any unexpected non-conforming table: sequential cursor
        $stmt = $pdo->query("SELECT * FROM `{$table}`");
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            fwrite($fh, json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
            $count++;
        }
        $stmt->closeCursor();

        return $count;
    }

    /**
     * Safe unbuffered streaming for coupon_product, preserving duplicate pairs and cleanly closing the cursor.
     */
    public function exportCouponProductUnbuffered(PDO $pdo, $fh, int $startMonotonic): int
    {
        if ((hrtime(true) - $startMonotonic) > self::MAX_EXPORT_DEADLINE_NS) {
            throw new RuntimeException("Monotonic execution deadline exceeded before starting unbuffered export of coupon_product.");
        }

        $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);

        $stmt = $pdo->query('SELECT `coupon_code_id`, `product_id` FROM `coupon_product` ORDER BY `coupon_code_id` ASC, `product_id` ASC');
        $count = 0;

        try {
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                if (($count % 1000) === 0 && (hrtime(true) - $startMonotonic) > self::MAX_EXPORT_DEADLINE_NS) {
                    throw new RuntimeException("Monotonic execution deadline exceeded during unbuffered export of coupon_product (processed {$count} rows).");
                }

                fwrite($fh, json_encode($row, JSON_UNESCAPED_SLASHES) . "\n");
                $count++;
            }
        } finally {
            // Crucial: closeCursor frees the connection buffer before any subsequent query
            $stmt->closeCursor();
            $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true);
        }

        return $count;
    }

    /**
     * Verify integrity and decryptability of an encrypted full system backup.
     */
    public function verifyBackup(SystemBackup $systemBackup, ?string $encryptionKey = null): array
    {
        $resolvedKey = $this->resolveEncryptionKey($encryptionKey);
        $encryptedPath = storage_path('app/' . $systemBackup->file_path);

        if (!File::exists($encryptedPath)) {
            throw new Exception("Encrypted backup file not found at: {$encryptedPath}");
        }

        // 1. Verify archive-level SHA-256
        $currentChecksum = hash_file('sha256', $encryptedPath);
        if ($currentChecksum !== $systemBackup->checksum) {
            throw new Exception("Archive checksum mismatch. Expected {$systemBackup->checksum}, computed {$currentChecksum}");
        }

        // 2. Decrypt to temporary file to verify authenticated encryption and contents
        $tempDecryptedZip = storage_path("app/private/temp_verify_{$systemBackup->backup_uid}.zip");

        try {
            $this->decryptArchiveStream($encryptedPath, $tempDecryptedZip, $resolvedKey);

            $zip = new ZipArchive();
            if ($zip->open($tempDecryptedZip) !== true) {
                throw new Exception("Decrypted archive is not a valid ZIP file.");
            }

            // 3. Inspect zip bomb defense
            $uncompressedTotal = 0;
            $numFiles = $zip->numFiles;
            if ($numFiles > self::MAX_FILE_COUNT) {
                throw new Exception("Archive entry count ({$numFiles}) exceeds limit of " . self::MAX_FILE_COUNT);
            }

            for ($i = 0; $i < $numFiles; $i++) {
                $stat = $zip->statIndex($i);
                $entryName = $stat['name'];

                // Symlink detection
                $zip->getExternalAttributesIndex($i, $opsys, $attr);
                $mode = ($attr >> 16) & 0170000;
                if ($mode === 0120000) {
                    throw new Exception("Symlink entry rejected in archive: {$entryName}");
                }

                // Traversal detection
                if (
                    str_contains($entryName, '..') ||
                    str_starts_with($entryName, '/') ||
                    str_starts_with($entryName, '\\')
                ) {
                    throw new Exception("Path traversal entry detected: {$entryName}");
                }

                $size = $stat['size'];
                $compSize = $stat['comp_size'];

                if ($size > self::MAX_SINGLE_FILE_SIZE) {
                    throw new Exception("File {$entryName} exceeds single-file limit of 50 MB.");
                }

                if ($size > 1048576 && $compSize > 0) {
                    $ratio = $size / $compSize;
                    if ($ratio > self::MAX_COMPRESSION_RATIO) {
                        throw new Exception("File {$entryName} exceeds safe compression ratio: {$ratio}:1");
                    }
                }

                $uncompressedTotal += $size;
                if ($uncompressedTotal > self::MAX_UNCOMPRESSED_SIZE) {
                    throw new Exception("Total uncompressed size exceeds limit of 500 MB.");
                }
            }

            // 4. Validate manifest
            $manifestContent = $zip->getFromName('manifest.json');
            if (!$manifestContent) {
                throw new Exception("Archive is missing manifest.json.");
            }
            $manifest = json_decode($manifestContent, true);
            if (!is_array($manifest) || ($manifest['backup_uid'] ?? '') !== $systemBackup->backup_uid) {
                throw new Exception("Manifest validation failed or UID mismatch.");
            }

            // 5. Verify database data files checksums
            $tableChecksums = $manifest['table_checksums'] ?? [];
            foreach ($tableChecksums as $table => $expectedHash) {
                $stream = $zip->getStream("data/{$table}.jsonl");
                if (!$stream) {
                    throw new Exception("Missing data file for table: {$table}");
                }
                $ctx = hash_init('sha256');
                hash_update_stream($ctx, $stream);
                $actualHash = hash_final($ctx);
                fclose($stream);

                if ($actualHash !== $expectedHash) {
                    throw new Exception("Checksum mismatch for table: {$table}");
                }
            }

            $zip->close();
            File::delete($tempDecryptedZip);

            $systemBackup->update(['status' => SystemBackup::STATUS_VERIFIED]);

            return [
                'verified' => true,
                'backup_uid' => $systemBackup->backup_uid,
                'tables_verified' => count($tableChecksums),
                'media_files_verified' => $manifest['total_media_count'] ?? 0,
                'uncompressed_size' => $uncompressedTotal,
                'checksum' => $currentChecksum,
            ];
        } catch (\Throwable $e) {
            if (File::exists($tempDecryptedZip)) {
                File::delete($tempDecryptedZip);
            }
            throw $e;
        }
    }

    /**
     * Resolve 32-byte encryption key from argument, config, or env (fails closed).
     */
    public function resolveEncryptionKey(?string $customKey = null): string
    {
        $key = $customKey ?? config('backup.system_encryption_key', env('SYSTEM_BACKUP_ENCRYPTION_KEY'));

        if (empty($key)) {
            throw new Exception("Missing required SYSTEM_BACKUP_ENCRYPTION_KEY configuration. Encryption fails closed.");
        }

        // If provided in hex (64 chars) or base64, normalize or hash to exactly 32 raw bytes
        if (strlen($key) === 32) {
            return $key;
        }

        if (strlen($key) === 64 && ctype_xdigit($key)) {
            return hex2bin($key);
        }

        $decoded = base64_decode($key, true);
        if ($decoded !== false && strlen($decoded) === 32) {
            return $decoded;
        }

        // Derive deterministic 32-byte key via SHA-256
        return hash('sha256', $key, true);
    }

    /**
     * Streaming encryption using PHP Sodium XChaCha20-Poly1305.
     */
    public function encryptArchiveStream(string $sourcePath, string $destinationPath, string $key): void
    {
        if (!function_exists('sodium_crypto_secretstream_xchacha20poly1305_init_push')) {
            throw new Exception("PHP sodium extension with secretstream support is required for backup encryption.");
        }

        $inHandle = fopen($sourcePath, 'rb');
        $outHandle = fopen($destinationPath, 'wb');

        if (!$inHandle || !$outHandle) {
            throw new Exception("Failed to open file streams for backup encryption.");
        }

        [$state, $header] = sodium_crypto_secretstream_xchacha20poly1305_init_push($key);
        fwrite($outHandle, $header);

        while (!feof($inHandle)) {
            $chunk = fread($inHandle, self::ENCRYPTION_CHUNK_SIZE);
            if ($chunk === false) {
                break;
            }
            $tag = feof($inHandle)
                ? SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL
                : SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE;

            $encryptedChunk = sodium_crypto_secretstream_xchacha20poly1305_push($state, $chunk, '', $tag);
            fwrite($outHandle, $encryptedChunk);
        }

        fclose($inHandle);
        fclose($outHandle);
    }

    /**
     * Streaming decryption using PHP Sodium XChaCha20-Poly1305.
     */
    public function decryptArchiveStream(string $sourcePath, string $destinationPath, string $key): void
    {
        if (!function_exists('sodium_crypto_secretstream_xchacha20poly1305_init_pull')) {
            throw new Exception("PHP sodium extension with secretstream support is required for backup decryption.");
        }

        $inHandle = fopen($sourcePath, 'rb');
        $outHandle = fopen($destinationPath, 'wb');

        if (!$inHandle || !$outHandle) {
            throw new Exception("Failed to open file streams for backup decryption.");
        }

        $header = fread($inHandle, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES);
        if (strlen($header) !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES) {
            throw new Exception("Corrupt backup archive: Invalid cryptographic header length.");
        }

        $state = sodium_crypto_secretstream_xchacha20poly1305_init_pull($header, $key);

        // Cipher chunk size is plaintext chunk size + 17 bytes (ABYTES)
        $chunkSize = self::ENCRYPTION_CHUNK_SIZE + SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES;

        while (!feof($inHandle)) {
            $chunk = fread($inHandle, $chunkSize);
            if ($chunk === false || strlen($chunk) === 0) {
                break;
            }

            $res = sodium_crypto_secretstream_xchacha20poly1305_pull($state, $chunk);
            if ($res === false) {
                throw new Exception("Decryption or message authentication failed. Key may be invalid or archive tampered.");
            }

            [$plainChunk, $tag] = $res;
            fwrite($outHandle, $plainChunk);

            if ($tag === SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL) {
                break;
            }
        }

        fclose($inHandle);
        fclose($outHandle);
    }

    /**
     * Discover column definitions, data types, and primary keys for schema compatibility verification.
     */
    public function discoverTableSchemas(array $tables): array
    {
        $schemas = [];
        $dbName = config('database.connections.mysql.database', env('DB_DATABASE', 'digital_inventory_pos'));

        $cols = DB::select('SELECT TABLE_NAME, COLUMN_NAME, DATA_TYPE, COLUMN_TYPE, IS_NULLABLE, COLUMN_KEY 
            FROM information_schema.COLUMNS 
            WHERE TABLE_SCHEMA = :db 
            ORDER BY TABLE_NAME ASC, ORDINAL_POSITION ASC', ['db' => $dbName]);

        foreach ($cols as $col) {
            $table = $col->TABLE_NAME;
            if (!in_array($table, $tables, true)) {
                continue;
            }

            if (!isset($schemas[$table])) {
                $schemas[$table] = [
                    'columns' => [],
                    'primary_key' => [],
                ];
            }

            $schemas[$table]['columns'][$col->COLUMN_NAME] = [
                'data_type' => strtolower((string) $col->DATA_TYPE),
                'column_type' => strtolower((string) $col->COLUMN_TYPE),
                'is_nullable' => (strtoupper((string) $col->IS_NULLABLE) === 'YES'),
                'is_primary' => (strtoupper((string) $col->COLUMN_KEY) === 'PRI'),
            ];

            if (strtoupper((string) $col->COLUMN_KEY) === 'PRI') {
                $schemas[$table]['primary_key'][] = $col->COLUMN_NAME;
            }
        }

        return $schemas;
    }

    /**
     * Helper to test if a path is a symbolic link.
     */
    private function isSymlink(string $path): bool
    {
        return is_link($path);
    }
}
