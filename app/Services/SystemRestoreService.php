<?php

namespace App\Services;

use App\Models\SystemBackup;
use App\Models\SystemRestoreAudit;
use App\Models\SystemRestoreCommitDecision;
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

class SystemRestoreService
{
    public const MAX_RESTORE_DEADLINE_SECONDS = 90;
    public const BATCH_SIZE = 250;
    public const STATEMENT_TIMEOUT_SECONDS = 30;

    public const PROTECTED_INVARIANT_ID = 3234;
    public const PROTECTED_INVARIANT_SHA256 = '3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58';

    /**
     * Operational tables excluded from purge during restore.
     */
    public const EXCLUDED_PURGE_TABLES = [
        'system_backups',
        'system_restore_audits',
        'system_restore_commit_decisions',
        'store_backups',
        'store_restore_audits',
        'jobs',
        'failed_jobs',
        'password_reset_tokens',
        'sessions',
        'telescope_entries',
        'telescope_entries_tags',
        'telescope_monitoring',
    ];

    protected SystemBackupService $backupService;
    protected SystemRestorePreflightService $preflightService;
    protected MediaStagingService $stagingService;
    protected MediaPromotionEngine $promotionEngine;
    protected RestoreWriterLock $writerLock;
    protected ?string $connectionName;

    public function __construct(
        ?SystemBackupService $backupService = null,
        ?SystemRestorePreflightService $preflightService = null,
        $stagingServiceOrConnection = null,
        ?MediaPromotionEngine $promotionEngine = null,
        ?RestoreWriterLock $writerLock = null,
        ?string $connectionName = null
    ) {
        $this->writerLock = $writerLock ?? new RestoreWriterLock();
        $this->backupService = $backupService ?? new SystemBackupService($this->writerLock);
        // Guarantee that the backup service uses the exact same RestoreWriterLock instance
        $this->backupService->setLock($this->writerLock);
        $this->preflightService = $preflightService ?? new SystemRestorePreflightService($this->backupService);

        if (is_string($stagingServiceOrConnection)) {
            $this->connectionName = $stagingServiceOrConnection;
            $this->stagingService = new MediaStagingService();
        } else {
            $this->stagingService = $stagingServiceOrConnection ?? new MediaStagingService();
            $this->connectionName = $connectionName;
        }

        $this->promotionEngine = $promotionEngine ?? new MediaPromotionEngine();
    }

    /**
     * Execute full transactional restore of a verified system backup archive.
     *
     * @param SystemBackup $backup Target backup to restore
     * @param string|null $encryptionKey Encryption key (or resolved from key-file/env)
     * @param User|null $operator Authenticated Super Admin executing restore
     * @param array $options Execution options (e.g. skip_snapshot for isolated test fixtures)
     * @return array Execution report
     * @throws \Throwable
     */
    public function restore(
        SystemBackup $backup,
        ?string $encryptionKey = null,
        ?User $operator = null,
        array $options = []
    ): array {
        $restoreUid = 'rest_' . (string) Str::uuid();
        $startTime = hrtime(true);
        $tempExtractDir = storage_path("app/private/temp_restore_{$restoreUid}");
        $recoverySnapshot = null;
        $inTransaction = false;
        $rollbackSuccess = true;
        $restoredTableCounts = [];
        $totalRecordsRestored = 0;

        // 1. Resolve PDO Connection and Database Name
        $connection = DB::connection($this->connectionName);
        $pdo = $connection->getPdo();
        $dbName = $connection->getDatabaseName();

        // 2a. Acquire exclusive restore lock (fails fast if another backup or restore operation is in progress)
        if (!$this->writerLock->acquire($restoreUid, RestoreWriterLock::TYPE_RESTORE)) {
            throw new RuntimeException("Restore conflict: Another restore operation is currently holding the system restore lock.");
        }

        $audit = null;

        try {
            // 2b. Reject ambient transactions (Must start with clean unattached connection)
            if ($pdo->inTransaction()) {
                throw new RuntimeException("Cannot begin system restore: PDO connection is already in an active transaction.");
            }

            // 3. Resolve Encryption Key (fails closed)
            $resolvedKey = $this->backupService->resolveEncryptionKey($encryptionKey);

            // 4. Initialize Restore Audit Record (Status: 'started', Stage: 'pending')
            $audit = SystemRestoreAudit::create([
                'restore_uid' => $restoreUid,
                'backup_uid' => $backup->backup_uid,
                'user_id' => $operator->id ?? $backup->user_id ?? 1,
                'source_filename' => $backup->filename,
                'tables_restored' => [
                    'stage' => 'pending',
                    'database' => $dbName,
                ],
                'media_files_restored' => 0,
                'pre_restore_snapshot_path' => null,
                'status' => 'started',
                'failure_reason' => null,
                'ip_address' => request()->ip() ?? '127.0.0.1',
                'user_agent' => request()->userAgent() ?? 'Artisan CLI / SystemRestoreService',
            ]);

            // 5. Stage: Preflight Validation (Non-destructive)
            $this->updateAuditStage($audit, 'preflight');
            $preflight = $this->preflightService->runPreflight($backup, $resolvedKey, $operator);

            // 6. Stage: Pre-Restore Recovery Snapshot Creation
            $skipSnapshot = (bool) ($options['skip_snapshot'] ?? false);
            if (!$skipSnapshot) {
                $this->updateAuditStage($audit, 'snapshot_created');
                $recoverySnapshot = $this->createRecoverySnapshot($operator ?? User::first(), $resolvedKey, $restoreUid);
                $audit->update([
                    'pre_restore_snapshot_path' => $recoverySnapshot->file_path,
                ]);
            }

            // 7. Decrypt and Extract Backup Archive to Isolated Temporary Directory
            File::ensureDirectoryExists($tempExtractDir);
            $tempZipPath = storage_path("app/private/temp_decrypted_{$restoreUid}.zip");

            try {
                $encryptedPath = storage_path('app/' . $backup->file_path);
                $this->backupService->decryptArchiveStream($encryptedPath, $tempZipPath, $resolvedKey);

                $zip = new ZipArchive();
                if ($zip->open($tempZipPath) !== true) {
                    throw new RuntimeException("Decrypted backup archive is not a valid ZIP file.");
                }
                $zip->extractTo($tempExtractDir);
                $zip->close();
            } catch (\Throwable $extractEx) {
                if (File::exists($tempZipPath)) {
                    File::delete($tempZipPath);
                }
                throw $extractEx;
            }

            $manifestPath = $tempExtractDir . '/manifest.json';
            if (!File::exists($manifestPath)) {
                throw new RuntimeException("Manifest missing from extracted backup archive.");
            }
            $manifest = json_decode(File::get($manifestPath), true);
            if (!is_array($manifest)) {
                throw new RuntimeException("Corrupted or unreadable manifest.json in backup archive.");
            }

            // 8. Topological Dependency Ordering & Cycle Detection via Kahn's Algorithm
            $dependencyOrder = $this->computeTableDependencyOrder($pdo, $dbName);
            if ($dependencyOrder['has_cycle']) {
                throw new RuntimeException("Topological sort detected a cycle in foreign key relationships. Safe restore order cannot be established: " . implode(', ', $dependencyOrder['unresolved_tables']));
            }

            $ingestionOrder = $dependencyOrder['ingestion_order']; // Parents first, leaves last
            $purgeOrder = $dependencyOrder['purge_order'];         // Leaves first, parents last

            // 9. Pre-Purge Protected Invariant 3234 Verification
            $this->assertProtectedInvariant($pdo, $dbName);

            // 10. Configure Statement Timeout on the held PDO handle (30 seconds)
            $this->backupService->configureStatementTimeout($pdo, self::STATEMENT_TIMEOUT_SECONDS);

            // 11. Monotonic Deadline Initialization (at most 90 seconds total)
            $monotonicDeadline = hrtime(true) + (self::MAX_RESTORE_DEADLINE_SECONDS * 1000000000);

            // 12. Stage: Restoring (Begin Database Transaction)
            $this->updateAuditStage($audit, 'restoring');
            $pdo->beginTransaction();
            $inTransaction = true;

            // 13. Disable Foreign Key Checks on Dedicated Session for Safe Deterministic Purge & Ingestion
            // (Prevents ON DELETE CASCADE from deleting invariant row 3234 when parents are purged)
            $pdo->exec("SET FOREIGN_KEY_CHECKS = 0");

            // 14. Deterministic Table Purge (Reverse FK Dependency Order)
            foreach ($purgeOrder as $table) {
                if (hrtime(true) > $monotonicDeadline) {
                    throw new RuntimeException("Restore transaction deadline exceeded during table purge (90s limit).");
                }

                if (in_array($table, self::EXCLUDED_PURGE_TABLES, true)) {
                    continue; // Preserve operational/audit tables
                }

                if ($table === 'stock_movements') {
                    // Absolute Invariant Protection: Hardcoded SQL exclusion of ID 3234
                    $stmt = $pdo->prepare("DELETE FROM `{$table}` WHERE `id` != " . self::PROTECTED_INVARIANT_ID);
                    $stmt->execute();
                } else {
                    $stmt = $pdo->prepare("DELETE FROM `{$table}`");
                    $stmt->execute();
                }
            }

            // 15. Streaming JSONL Batch Ingestion (Dependency Ingestion Order: Parents first)
            $includedTables = $manifest['included_tables'] ?? [];
            foreach ($ingestionOrder as $table) {
                if (hrtime(true) > $monotonicDeadline) {
                    throw new RuntimeException("Restore transaction deadline exceeded during table ingestion (90s limit).");
                }

                if (in_array($table, self::EXCLUDED_PURGE_TABLES, true)) {
                    continue; // Do not ingest/overwrite excluded operational/audit tables
                }

                if (!in_array($table, $includedTables, true)) {
                    continue;
                }

                $jsonlPath = $tempExtractDir . "/data/{$table}.jsonl";
                if (!File::exists($jsonlPath)) {
                    $expectedCount = $manifest['table_counts'][$table] ?? 0;
                    if ($expectedCount === 0) {
                        continue;
                    }
                    throw new RuntimeException("Missing required data file for table '{$table}' in backup archive.");
                }

                $count = $this->ingestTableJsonl($pdo, $table, $jsonlPath, $monotonicDeadline);
                $restoredTableCounts[$table] = $count;
                $totalRecordsRestored += $count;
            }

            // 16. Re-enable Foreign Key Checks on Dedicated Session Prior to Validation
            $pdo->exec("SET FOREIGN_KEY_CHECKS = 1");

            // 17. Stage: Validating (Post-Ingestion Referential & Invariant Integrity Assertions)
            $this->updateAuditStage($audit, 'validating');
            if (hrtime(true) > $monotonicDeadline) {
                throw new RuntimeException("Restore transaction deadline exceeded before post-ingestion validation.");
            }

            $this->validatePostIngestionIntegrity($pdo, $dbName, $manifest);

            // 17b. Phase 2B-2C-2: Media Staging, Quarantine & Promotion
            $journalPath = storage_path("app/private/journals/restore_{$restoreUid}.wal");
            $journalDir = dirname($journalPath);
            if (!is_dir($journalDir)) {
                @mkdir($journalDir, 0750, true);
            }
            $journal = new MediaPromotionJournal($journalPath, $resolvedKey);
            $journal->open();
            $this->promotionEngine->setJournal($journal);

            $publicQuarantine = public_path(MediaPromotionEngine::QUARANTINE_DIR_PUBLIC . $restoreUid);
            $privateQuarantine = storage_path('app/' . MediaPromotionEngine::QUARANTINE_DIR_PRIVATE . $restoreUid);
            $publicRoot = public_path('uploads');
            $privateRoot = storage_path('app/private');

            $mediaRestoredCount = 0;
            $mediaExtractDir = $tempExtractDir . '/media';

            // Check if backup contains media files and manifest has media_checksums
            $hasMediaChecksums = !empty($manifest['media_checksums']) || !empty($manifest['checksums']['media']);
            if (File::isDirectory($mediaExtractDir) && $hasMediaChecksums) {
                // Discover staging directory
                $stagingDir = storage_path("app/private/staging_media_{$restoreUid}");
                $stagedResult = $this->stagingService->stageAndVerifyMedia($tempZipPath, $stagingDir, $manifest);
                $stagedMedia = $stagedResult['verified_files'] ?? [];

                // For each staged file, quarantine existing destination if present, then promote
                foreach ($stagedMedia as $entryName => $item) {
                    $rel = ltrim($entryName, '/');
                    $stagedPath = $item['path'];
                    $sha256 = $item['sha256'];
                    $isPrivate = (bool) ($item['is_private'] ?? false);

                    $destRoot = $isPrivate ? $privateRoot : $publicRoot;
                    $destPath = $destRoot . '/' . $rel;
                    $quarantineRoot = $isPrivate ? $privateQuarantine : $publicQuarantine;
                    $fileMode = $isPrivate ? 0600 : 0644;
                    $dirMode = $isPrivate ? 0700 : 0755;

                    // Quarantine existing target if it exists
                    if (file_exists($destPath)) {
                        $this->promotionEngine->quarantineFile($destPath, $quarantineRoot, $rel);
                    }

                    // Promote staged file
                    $this->promotionEngine->promoteFile($stagedPath, $destPath, $sha256, $fileMode, $dirMode, $rel);
                    $mediaRestoredCount++;
                }

                // Clean staging directory
                if (File::isDirectory($stagingDir)) {
                    File::deleteDirectory($stagingDir);
                }
            }

            // 17c. Record Authoritative Commit Decision inside database transaction prior to $pdo->commit()
            $stmt = $pdo->prepare("INSERT INTO system_restore_commit_decisions (restore_uid, status, decided_at, metadata, created_at, updated_at) VALUES (:uid, 'COMMITTED', NOW(6), :meta, NOW(), NOW())");
            $stmt->execute([
                'uid' => $restoreUid,
                'meta' => json_encode([
                    'backup_uid' => $backup->backup_uid,
                    'media_files' => $mediaRestoredCount,
                    'records' => $totalRecordsRestored,
                ]),
            ]);

            // 18. Transaction Commit
            $pdo->commit();
            $inTransaction = false;

            // 18b. Purge Quarantine on Successful Commit
            $this->promotionEngine->purgeQuarantine($publicQuarantine);
            $this->promotionEngine->purgeQuarantine($privateQuarantine);
            $journal->close();
            $this->relocateJournalToResolved($journalPath, $restoreUid);

            $elapsedMs = round((hrtime(true) - $startTime) / 1000000, 2);

            // 17. Stage: Completed
            $audit->update([
                'status' => 'completed',
                'media_files_restored' => $mediaRestoredCount,
                'tables_restored' => [
                    'stage' => 'completed',
                    'database' => $dbName,
                    'table_counts' => $restoredTableCounts,
                    'total_records' => $totalRecordsRestored,
                    'elapsed_ms' => $elapsedMs,
                    'recovery_snapshot_uid' => $recoverySnapshot->backup_uid ?? null,
                ],
                'failure_reason' => null,
            ]);

            return [
                'restore_status' => 'completed',
                'restore_uid' => $restoreUid,
                'backup_uid' => $backup->backup_uid,
                'database' => $dbName,
                'tables_restored' => count($restoredTableCounts),
                'total_records_restored' => $totalRecordsRestored,
                'recovery_snapshot_uid' => $recoverySnapshot->backup_uid ?? null,
                'elapsed_ms' => $elapsedMs,
            ];
        } catch (\Throwable $e) {
            // Restore FK checks on the connection in case failure occurred while disabled
            try {
                $pdo->exec("SET FOREIGN_KEY_CHECKS = 1");
            } catch (\Throwable $fkEx) {
                // Ignore secondary failure during error unwinding
            }

            // 19. Critical Rollback & Failure Handling
            if ($inTransaction && $pdo->inTransaction()) {
                try {
                    $pdo->rollBack();
                    $rollbackSuccess = true;
                } catch (\Throwable $rbEx) {
                    $rollbackSuccess = false;
                    Log::critical("CRITICAL: Failed to rollback system restore transaction: " . $rbEx->getMessage(), [
                        'restore_uid' => $restoreUid,
                        'db' => $dbName,
                    ]);
                }
            }

            // 19b. Reversible Media Quarantine Rollback
            $publicRollbackSuccess = true;
            $privateRollbackSuccess = true;
            $retainedAmbiguousFiles = [];

            try {
                if (isset($publicQuarantine)) {
                    $pubRes = $this->promotionEngine->rollbackQuarantine($publicQuarantine, $publicRoot, $journal ?? null, $manifest ?? null);
                    if (is_dir($publicQuarantine)) {
                        $this->promotionEngine->purgeQuarantine($publicQuarantine);
                    }
                    if (!($pubRes['success'] ?? false) || !empty($pubRes['retained_ambiguous'])) {
                        $publicRollbackSuccess = false;
                        $retainedAmbiguousFiles = array_merge($retainedAmbiguousFiles, $pubRes['retained_ambiguous'] ?? []);
                    }
                }
                if (isset($privateQuarantine)) {
                    $privRes = $this->promotionEngine->rollbackQuarantine($privateQuarantine, $privateRoot, $journal ?? null, $manifest ?? null);
                    if (is_dir($privateQuarantine)) {
                        $this->promotionEngine->purgeQuarantine($privateQuarantine);
                    }
                    if (!($privRes['success'] ?? false) || !empty($privRes['retained_ambiguous'])) {
                        $privateRollbackSuccess = false;
                        $retainedAmbiguousFiles = array_merge($retainedAmbiguousFiles, $privRes['retained_ambiguous'] ?? []);
                    }
                }
                if (isset($journal)) {
                    $journal->close();
                }

                $isFullyRolledBack = $rollbackSuccess && $publicRollbackSuccess && $privateRollbackSuccess && empty($retainedAmbiguousFiles);
                if ($isFullyRolledBack && isset($journalPath) && file_exists($journalPath)) {
                    $this->relocateJournalToResolved($journalPath, $restoreUid);
                } else {
                    Log::warning("Restore {$restoreUid} rollback was incomplete or retained ambiguous files. WAL journal preserved in active journals directory for crash recovery triage.", [
                        'restore_uid' => $restoreUid,
                        'retained_ambiguous' => $retainedAmbiguousFiles,
                        'rollback_success' => $rollbackSuccess,
                    ]);
                }
            } catch (\Throwable $mediaRbEx) {
                Log::critical("CRITICAL: Failed to rollback quarantined media: " . $mediaRbEx->getMessage(), [
                    'restore_uid' => $restoreUid,
                ]);
            }

            $sanitizedError = $this->sanitizeErrorMessage($e->getMessage());
            $finalStatus = $rollbackSuccess ? 'rolled_back' : 'failed';
            if (!$rollbackSuccess) {
                $sanitizedError .= " | CRITICAL: Transaction rollback failed. Manual recovery required.";
            }

            if ($audit instanceof SystemRestoreAudit) {
                $audit->update([
                    'status' => $finalStatus,
                    'tables_restored' => [
                        'stage' => $finalStatus,
                        'database' => $dbName,
                        'recovery_snapshot_uid' => $recoverySnapshot->backup_uid ?? null,
                        'rollback_success' => $rollbackSuccess,
                    ],
                    'failure_reason' => $sanitizedError,
                ]);
            }

            Log::error("SystemRestoreService::restore failed [{$finalStatus}]: {$sanitizedError}", [
                'restore_uid' => $restoreUid,
                'backup_uid' => $backup->backup_uid,
                'recovery_snapshot' => $recoverySnapshot->file_path ?? null,
            ]);

            throw $e;
        } finally {
            // Guaranteed restoration of FOREIGN_KEY_CHECKS on held PDO handle
            try {
                $pdo->exec("SET FOREIGN_KEY_CHECKS = 1");
            } catch (\Throwable $fkEx) {
                // Ignore in finally
            }

            // 20. Clean up temporary extracted files (Recovery snapshot is NEVER deleted)
            if (isset($tempZipPath) && File::exists($tempZipPath)) {
                File::delete($tempZipPath);
            }
            if (File::isDirectory($tempExtractDir)) {
                File::deleteDirectory($tempExtractDir);
            }

            // 21. Release exclusive restore writer lock
            try {
                $this->writerLock->release();
            } catch (\Throwable $lockEx) {
                // Ignore lock release failures in finally
            }
        }
    }

    /**
     * Compute topological dependency graph and Kahn sorting order across all tables.
     * Detects cycles and produces ingestion order (parents first) and purge order (leaves first).
     */
    public function computeTableDependencyOrder(PDO $pdo, string $dbName): array
    {
        $stmt = $pdo->prepare("SELECT TABLE_NAME as child_table, REFERENCED_TABLE_NAME as parent_table 
            FROM information_schema.KEY_COLUMN_USAGE 
            WHERE TABLE_SCHEMA = :db AND REFERENCED_TABLE_NAME IS NOT NULL");
        $stmt->execute(['db' => $dbName]);
        $fks = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $tablesStmt = $pdo->prepare("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = :db AND TABLE_TYPE = 'BASE TABLE'");
        $tablesStmt->execute(['db' => $dbName]);
        $allTables = $tablesStmt->fetchAll(PDO::FETCH_COLUMN);

        $nodes = [];
        $adj = [];
        $inDegree = [];

        foreach ($allTables as $t) {
            $nodes[$t] = true;
            $adj[$t] = [];
            $inDegree[$t] = 0;
        }

        foreach ($fks as $fk) {
            $parent = $fk['parent_table'];
            $child = $fk['child_table'];

            if ($parent === $child) {
                continue; // Self-referencing FK
            }

            if (isset($nodes[$parent]) && isset($nodes[$child])) {
                if (!in_array($child, $adj[$parent], true)) {
                    $adj[$parent][] = $child;
                    $inDegree[$child]++;
                }
            }
        }

        // Kahn's algorithm for ingestion order (roots/parents first)
        $queue = [];
        foreach ($nodes as $t => $val) {
            if ($inDegree[$t] === 0) {
                $queue[] = $t;
            }
        }

        $ingestionOrder = [];
        while (!empty($queue)) {
            $u = array_shift($queue);
            $ingestionOrder[] = $u;

            foreach ($adj[$u] as $v) {
                $inDegree[$v]--;
                if ($inDegree[$v] === 0) {
                    $queue[] = $v;
                }
            }
        }

        $hasCycle = count($ingestionOrder) < count($nodes);
        $unresolved = [];
        if ($hasCycle) {
            $unresolved = array_values(array_diff(array_keys($nodes), $ingestionOrder));
        }

        return [
            'has_cycle' => $hasCycle,
            'unresolved_tables' => $unresolved,
            'ingestion_order' => $ingestionOrder,
            'purge_order' => array_reverse($ingestionOrder),
        ];
    }

    /**
     * Stream JSONL table data and insert in bounded multi-row prepared batches.
     */
    public function ingestTableJsonl(PDO $pdo, string $table, string $filePath, int $monotonicDeadline): int
    {
        $handle = fopen($filePath, 'r');
        if ($handle === false) {
            throw new RuntimeException("Failed to open data file for reading: {$filePath}");
        }

        $insertedCount = 0;
        $batch = [];
        $lineNum = 0;

        try {
            while (($line = fgets($handle)) !== false) {
                $lineNum++;
                $trimmed = trim($line);
                if ($trimmed === '') {
                    continue;
                }

                $record = json_decode($trimmed, true);
                if ($record === null && json_last_error() !== JSON_ERROR_NONE) {
                    throw new RuntimeException("Malformed JSON record on line {$lineNum} of {$table}.jsonl: " . json_last_error_msg());
                }

                // Invariant Protection: Skip row 3234 from stock_movements (already preserved)
                if ($table === 'stock_movements' && isset($record['id']) && (int) $record['id'] === self::PROTECTED_INVARIANT_ID) {
                    continue;
                }

                $batch[] = $record;

                if (count($batch) >= self::BATCH_SIZE) {
                    if (hrtime(true) > $monotonicDeadline) {
                        throw new RuntimeException("Monotonic deadline exceeded during batch ingestion of table '{$table}'.");
                    }
                    $this->executeBatchInsert($pdo, $table, $batch);
                    $insertedCount += count($batch);
                    $batch = [];
                }
            }

            // Flush remaining records
            if (!empty($batch)) {
                if (hrtime(true) > $monotonicDeadline) {
                    throw new RuntimeException("Monotonic deadline exceeded during final batch ingestion of table '{$table}'.");
                }
                $this->executeBatchInsert($pdo, $table, $batch);
                $insertedCount += count($batch);
                $batch = [];
            }
        } finally {
            fclose($handle);
        }

        return $insertedCount;
    }

    /**
     * Execute parameterized multi-row prepared batch INSERT.
     */
    protected function executeBatchInsert(PDO $pdo, string $table, array $rows): void
    {
        if (empty($rows)) {
            return;
        }

        $firstRow = $rows[0];
        $columns = array_keys($firstRow);
        $escapedColumns = array_map(fn($c) => "`{$c}`", $columns);
        $colList = implode(', ', $escapedColumns);

        $rowPlaceholder = '(' . implode(', ', array_fill(0, count($columns), '?')) . ')';
        $allPlaceholders = implode(', ', array_fill(0, count($rows), $rowPlaceholder));

        $sql = "INSERT INTO `{$table}` ({$colList}) VALUES {$allPlaceholders}";
        $stmt = $pdo->prepare($sql);

        $values = [];
        foreach ($rows as $row) {
            foreach ($columns as $col) {
                $val = $row[$col] ?? null;
                // Encode arrays/objects into JSON strings for JSON columns
                if (is_array($val)) {
                    $val = json_encode($val);
                }
                $values[] = $val;
            }
        }

        $stmt->execute($values);
    }

    /**
     * Post-ingestion referential integrity and invariant validation before commit.
     */
    public function validatePostIngestionIntegrity(PDO $pdo, string $dbName, array $manifest): void
    {
        // 1. Dynamic Foreign-Key Orphan Checks across all formal constraints (single & composite)
        $stmt = $pdo->prepare("SELECT CONSTRAINT_NAME, TABLE_NAME, COLUMN_NAME, REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME 
            FROM information_schema.KEY_COLUMN_USAGE 
            WHERE TABLE_SCHEMA = :db AND REFERENCED_TABLE_NAME IS NOT NULL 
            ORDER BY CONSTRAINT_NAME ASC, ORDINAL_POSITION ASC");
        $stmt->execute(['db' => $dbName]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $constraints = [];
        foreach ($rows as $row) {
            $cName = $row['CONSTRAINT_NAME'];
            if (!isset($constraints[$cName])) {
                $constraints[$cName] = [
                    'child_table' => $row['TABLE_NAME'],
                    'parent_table' => $row['REFERENCED_TABLE_NAME'],
                    'columns' => [],
                ];
            }
            $constraints[$cName]['columns'][] = [
                'child_col' => $row['COLUMN_NAME'],
                'parent_col' => $row['REFERENCED_COLUMN_NAME'],
            ];
        }

        $orphanErrors = [];
        foreach ($constraints as $cName => $info) {
            $cTable = $info['child_table'];
            $pTable = $info['parent_table'];

            // Skip operational/audit tables excluded from restore
            if (in_array($cTable, self::EXCLUDED_PURGE_TABLES, true)) {
                continue;
            }

            $cols = $info['columns'];

            $joinParts = [];
            $notNullParts = [];
            $parentNullParts = [];

            foreach ($cols as $col) {
                $joinParts[] = "c.`{$col['child_col']}` = p.`{$col['parent_col']}`";
                $notNullParts[] = "c.`{$col['child_col']}` IS NOT NULL";
                $parentNullParts[] = "p.`{$col['parent_col']}` IS NULL";
            }

            $joinClause = implode(' AND ', $joinParts);
            $notNullClause = implode(' OR ', $notNullParts);
            $parentNullClause = implode(' AND ', $parentNullParts);

            $sql = "SELECT COUNT(*) as orphans FROM `{$cTable}` c LEFT JOIN `{$pTable}` p ON {$joinClause} WHERE ({$notNullClause}) AND ({$parentNullClause})";
            $resStmt = $pdo->query($sql);
            $res = $resStmt->fetch(PDO::FETCH_ASSOC);
            $orphanCount = (int) ($res['orphans'] ?? 0);

            if ($orphanCount > 0) {
                $colSummary = implode(',', array_map(fn($c) => "{$c['child_col']}->{$c['parent_col']}", $cols));
                $orphanErrors[] = "{$cName}: {$cTable}({$colSummary}) on {$pTable} ({$orphanCount} orphans)";
            }
        }

        if (!empty($orphanErrors)) {
            throw new RuntimeException("Post-restore referential integrity failure: Orphan records detected in database: " . implode('; ', $orphanErrors));
        }

        // 2. Protected Invariant 3234 Assertion
        $this->assertProtectedInvariant($pdo, $dbName);
    }

    /**
     * Dedicated validator for protected invariant stock_movements.id = 3234.
     */
    public function assertProtectedInvariant(PDO $pdo, string $dbName): void
    {
        $stmt = $pdo->prepare('SELECT `id`, `tenant_id`, `warehouse_id`, `product_id`, `type`, `quantity_change`, `quantity_before`, `quantity_after`, `unit_cost`, `reference_type`, `reference_id`, `note`, `user_id`, `created_at`, `updated_at` FROM `stock_movements` WHERE `id` = ' . self::PROTECTED_INVARIANT_ID);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            throw new RuntimeException("Critical invariant failure: stock_movements.id = 3234 does not exist in the database.");
        }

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
        if ($computedHash !== self::PROTECTED_INVARIANT_SHA256) {
            throw new RuntimeException("Critical invariant fingerprint mismatch for stock_movements.id = 3234. Expected: " . self::PROTECTED_INVARIANT_SHA256 . ", Computed: {$computedHash}");
        }

        // Verify required parent records
        $prodStmt = $pdo->prepare('SELECT 1 FROM `products` WHERE `id` = :pid LIMIT 1');
        $prodStmt->execute(['pid' => (int) $row['product_id']]);
        if (!$prodStmt->fetch()) {
            throw new RuntimeException("Invariant relational failure: Referenced product #{$row['product_id']} does not exist.");
        }

        $whStmt = $pdo->prepare('SELECT 1 FROM `warehouses` WHERE `id` = :wid LIMIT 1');
        $whStmt->execute(['wid' => (int) $row['warehouse_id']]);
        if (!$whStmt->fetch()) {
            throw new RuntimeException("Invariant relational failure: Referenced warehouse #{$row['warehouse_id']} does not exist.");
        }

        // Note: sales.id = 546 is explicitly not required (verified purged historically).
    }

    /**
     * Create an immutable full-system pre-restore recovery snapshot.
     */
    protected function createRecoverySnapshot(User $operator, string $encryptionKey, ?string $restoreUid = null): SystemBackup
    {
        $snapshot = $this->backupService->createBackup($operator, $encryptionKey, [
            'is_pre_restore_snapshot' => true,
            'restore_uid' => $restoreUid,
        ]);

        if ($snapshot->status !== SystemBackup::STATUS_COMPLETED && $snapshot->status !== SystemBackup::STATUS_VERIFIED) {
            throw new RuntimeException("Pre-restore recovery snapshot failed with status: {$snapshot->status}");
        }

        $filePath = storage_path('app/' . $snapshot->file_path);
        if (!File::exists($filePath)) {
            throw new RuntimeException("Pre-restore recovery snapshot file not found on disk at: {$filePath}");
        }

        $computedHash = hash_file('sha256', $filePath);
        if ($computedHash !== $snapshot->checksum) {
            throw new RuntimeException("Pre-restore recovery snapshot checksum mismatch. Expected: {$snapshot->checksum}, Computed: {$computedHash}");
        }

        return $snapshot;
    }

    /**
     * Update audit record stage metadata.
     */
    protected function updateAuditStage(SystemRestoreAudit $audit, string $stage): void
    {
        $current = $audit->tables_restored ?? [];
        if (!is_array($current)) {
            $current = [];
        }
        $current['stage'] = $stage;
        $audit->update(['tables_restored' => $current]);
    }

    /**
     * Atomically relocate active WAL journal to resolved/ archive folder.
     */
    public function relocateJournalToResolved(string $journalPath, string $restoreUid): bool
    {
        if (!file_exists($journalPath)) {
            return false;
        }

        $resolvedDir = dirname($journalPath) . '/resolved';
        if (!is_dir($resolvedDir)) {
            @mkdir($resolvedDir, 0750, true);
        }

        $destPath = $resolvedDir . "/restore_{$restoreUid}.wal";
        return @rename($journalPath, $destPath);
    }

    /**
     * Sanitize error message to ensure no secrets, keys, or passwords leak into logs.
     */
    protected function sanitizeErrorMessage(string $message): string
    {
        // Redact 64-character hex strings (potential encryption keys)
        $sanitized = preg_replace('/[a-f0-9]{64}/i', '[REDACTED_HEX_KEY]', $message);
        // Redact key parameters
        $sanitized = preg_replace('/(key|password|secret)[=:\s]+[^\s,;]+/i', '$1=[REDACTED]', $sanitized);
        return substr($sanitized, 0, 1000);
    }
}
