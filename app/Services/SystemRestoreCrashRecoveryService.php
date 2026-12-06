<?php

namespace App\Services;

use App\Models\SystemRestoreAudit;
use App\Models\SystemRestoreCommitDecision;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use PDO;
use RuntimeException;

class SystemRestoreCrashRecoveryService
{
    public const CLASSIFICATION_CLEAN = 'CLEAN';
    public const CLASSIFICATION_COMMITTED = 'COMMITTED';
    public const CLASSIFICATION_NOT_COMMITTED = 'NOT_COMMITTED';
    public const CLASSIFICATION_UNCERTAIN_COMMIT = 'UNCERTAIN_COMMIT';
    public const CLASSIFICATION_JOURNAL_INVALID = 'JOURNAL_INVALID';
    public const CLASSIFICATION_INCOMPLETE = 'INCOMPLETE';

    public const STATE_CLEAN = 'CLEAN';
    public const STATE_ROLLED_FORWARD = 'ROLLED_FORWARD';
    public const STATE_ROLLED_BACK = 'ROLLED_BACK';
    public const STATE_UNCERTAIN_AMBIGUITY = 'CRITICAL_RESTORE_COMMIT_AMBIGUITY';

    protected MediaPromotionEngine $engine;
    protected RestoreWriterLock $writerLock;
    protected ?string $connectionName;
    protected ?string $customJournalsDir;
    protected ?string $customUploadsDir;
    protected ?string $customStorageAppDir;

    public function __construct(
        ?MediaPromotionEngine $engine = null,
        ?string $connectionName = null,
        ?RestoreWriterLock $writerLock = null,
        ?string $customJournalsDir = null,
        ?string $customUploadsDir = null,
        ?string $customStorageAppDir = null
    ) {
        $this->engine = $engine ?? new MediaPromotionEngine();
        $this->connectionName = $connectionName;
        $this->writerLock = $writerLock ?? new RestoreWriterLock();
        $this->customJournalsDir = $customJournalsDir;
        $this->customUploadsDir = $customUploadsDir;
        $this->customStorageAppDir = $customStorageAppDir;
    }

    public function getJournalsDir(): string
    {
        return $this->customJournalsDir ?? storage_path('app/private/journals');
    }

    public function getUploadsDir(): string
    {
        return $this->customUploadsDir ?? public_path('uploads');
    }

    public function getStorageAppDir(): string
    {
        return $this->customStorageAppDir ?? storage_path('app');
    }

    public function getPrivateDir(): string
    {
        return $this->getStorageAppDir() . '/private';
    }

    /**
     * Scan disk and database for all active restore artifacts and UIDs.
     *
     * @return array<string, array> Map of restore_uid to detected artifacts
     */
    public function scanArtifacts(): array
    {
        $operations = [];
        $journalsDir = $this->getJournalsDir();
        $uploadsDir = $this->getUploadsDir();
        $privateDir = $this->getPrivateDir();

        // 1. Scan active WAL journals (exclude resolved/ directory)
        if (is_dir($journalsDir)) {
            $files = @scandir($journalsDir) ?: [];
            foreach ($files as $file) {
                if ($file === '.' || $file === '..' || $file === 'resolved') {
                    continue;
                }
                if (preg_match('/^restore_(.+)\.wal$/', $file, $matches)) {
                    $uid = $matches[1];
                    $operations[$uid]['journal_path'] = $journalsDir . '/' . $file;
                }
            }
        }

        // 2. Scan public quarantine directories (uploads/.quarantine_*)
        if (is_dir($uploadsDir)) {
            $files = @scandir($uploadsDir) ?: [];
            foreach ($files as $file) {
                if ($file === '.' || $file === '..') {
                    continue;
                }
                if (preg_match('/^\.quarantine_(.+)$/', $file, $matches)) {
                    $uid = $matches[1];
                    $operations[$uid]['public_quarantine'] = $uploadsDir . '/' . $file;
                }
            }
        }

        // 3. Scan private quarantine directories (storage/app/private/.quarantine_*)
        if (is_dir($privateDir)) {
            $files = @scandir($privateDir) ?: [];
            foreach ($files as $file) {
                if ($file === '.' || $file === '..') {
                    continue;
                }
                if (preg_match('/^\.quarantine_(.+)$/', $file, $matches)) {
                    $uid = $matches[1];
                    $operations[$uid]['private_quarantine'] = $privateDir . '/' . $file;
                } elseif (preg_match('/^staging_media_(.+)$/', $file, $matches)) {
                    $uid = $matches[1];
                    $operations[$uid]['staging_dir'] = $privateDir . '/' . $file;
                } elseif (preg_match('/^temp_restore_(.+)$/', $file, $matches)) {
                    $uid = $matches[1];
                    $operations[$uid]['temp_dir'] = $privateDir . '/' . $file;
                } elseif (preg_match('/^temp_decrypted_(.+)\.zip$/', $file, $matches)) {
                    $uid = $matches[1];
                    $operations[$uid]['temp_zip'] = $privateDir . '/' . $file;
                }
            }
        }

        // Normalize operations structure
        foreach ($operations as $uid => &$meta) {
            $meta['restore_uid'] = $uid;
            $meta['journal_path'] = $meta['journal_path'] ?? null;
            $meta['public_quarantine'] = $meta['public_quarantine'] ?? null;
            $meta['private_quarantine'] = $meta['private_quarantine'] ?? null;
            $meta['staging_dir'] = $meta['staging_dir'] ?? null;
            $meta['temp_dir'] = $meta['temp_dir'] ?? null;
            $meta['temp_zip'] = $meta['temp_zip'] ?? null;
        }

        return $operations;
    }

    /**
     * Inspect and classify a specific restore operation.
     *
     * @param string $restoreUid
     * @param array $artifacts
     * @param string|null $hmacSecret
     * @return array
     */
    public function inspectOperation(string $restoreUid, array $artifacts, ?string $hmacSecret = null): array
    {
        $journalPath = $artifacts['journal_path'] ?? null;
        $hasJournal = $journalPath !== null && file_exists($journalPath);
        $hasPublicQuarantine = !empty($artifacts['public_quarantine']) && is_dir($artifacts['public_quarantine']);
        $hasPrivateQuarantine = !empty($artifacts['private_quarantine']) && is_dir($artifacts['private_quarantine']);
        $hasStaging = !empty($artifacts['staging_dir']) && is_dir($artifacts['staging_dir']);

        $journalInspection = null;
        if ($hasJournal) {
            $journalInspection = MediaPromotionJournal::inspectJournal($journalPath, $hmacSecret);
        }

        // Query database commit decision
        $dbDecision = $this->queryCommitAuthoritative($restoreUid);

        // Determine Classification
        if ($hasJournal && !$journalInspection['valid']) {
            $classification = self::CLASSIFICATION_JOURNAL_INVALID;
            $reason = "Journal integrity validation failed: " . ($journalInspection['error'] ?? 'Corrupted or truncated entries');
            $operatorRequired = true;
            $restoreBlocked = true;
        } elseif ($dbDecision === null) {
            $classification = self::CLASSIFICATION_UNCERTAIN_COMMIT;
            $reason = "Authoritative database commit outcome could not be established (MariaDB connection failed, timed out, or unverified).";
            $operatorRequired = true;
            $restoreBlocked = true;
        } elseif (!$hasJournal && ($hasPublicQuarantine || $hasPrivateQuarantine || $hasStaging)) {
            $classification = self::CLASSIFICATION_INCOMPLETE;
            $reason = "Orphaned quarantine or staging artifacts exist without a valid WAL journal.";
            $operatorRequired = true;
            $restoreBlocked = true;
        } elseif ($dbDecision === true) {
            $classification = self::CLASSIFICATION_COMMITTED;
            $reason = "Authoritative database decision confirms commit.";
            $operatorRequired = ($hasPublicQuarantine || $hasPrivateQuarantine || $hasJournal);
            $restoreBlocked = $operatorRequired;
        } elseif (!$hasJournal && !$hasPublicQuarantine && !$hasPrivateQuarantine && !$hasStaging) {
            $classification = self::CLASSIFICATION_CLEAN;
            $reason = "No active WAL journal, quarantine, or staging directories exist for this restore operation.";
            $operatorRequired = false;
            $restoreBlocked = false;
        } else {
            $classification = self::CLASSIFICATION_NOT_COMMITTED;
            $reason = "Authoritative database decision confirms no commit.";
            $operatorRequired = ($hasPublicQuarantine || $hasPrivateQuarantine || $hasJournal || $hasStaging);
            $restoreBlocked = $operatorRequired;
        }

        return [
            'restore_uid' => $restoreUid,
            'classification' => $classification,
            'reason' => $reason,
            'db_committed' => $dbDecision,
            'has_journal' => $hasJournal,
            'journal_path' => $journalPath,
            'journal_inspection' => $journalInspection,
            'public_quarantine' => $artifacts['public_quarantine'] ?? null,
            'private_quarantine' => $artifacts['private_quarantine'] ?? null,
            'staging_dir' => $artifacts['staging_dir'] ?? null,
            'temp_dir' => $artifacts['temp_dir'] ?? null,
            'temp_zip' => $artifacts['temp_zip'] ?? null,
            'operator_intervention_required' => $operatorRequired,
            'restore_blocked' => $restoreBlocked,
        ];
    }

    /**
     * Get overall recovery status across the entire system.
     * Strictly read-only; performs zero mutations.
     *
     * @param string|null $targetUid Optional filter for single restore UID
     * @param string|null $hmacSecret Optional HMAC secret for signature checks
     * @return array
     */
    public function getRecoveryStatus(?string $targetUid = null, ?string $hmacSecret = null): array
    {
        $allArtifacts = $this->scanArtifacts();

        if ($targetUid !== null) {
            $targetArtifacts = $allArtifacts[$targetUid] ?? [
                'restore_uid' => $targetUid,
                'journal_path' => $this->getJournalsDir() . "/restore_{$targetUid}.wal",
                'public_quarantine' => $this->getUploadsDir() . "/.quarantine_{$targetUid}",
                'private_quarantine' => $this->getPrivateDir() . "/.quarantine_{$targetUid}",
                'staging_dir' => $this->getPrivateDir() . "/staging_media_{$targetUid}",
                'temp_dir' => $this->getPrivateDir() . "/temp_restore_{$targetUid}",
                'temp_zip' => $this->getPrivateDir() . "/temp_decrypted_{$targetUid}.zip",
            ];
            $allArtifacts = [$targetUid => $targetArtifacts];
        }

        $inspections = [];
        $overallClassification = self::CLASSIFICATION_CLEAN;
        $operatorRequired = false;
        $restoreBlocked = false;

        foreach ($allArtifacts as $uid => $artifacts) {
            $inspection = $this->inspectOperation($uid, $artifacts, $hmacSecret);
            $inspections[$uid] = $inspection;

            if ($inspection['restore_blocked']) {
                $restoreBlocked = true;
            }
            if ($inspection['operator_intervention_required']) {
                $operatorRequired = true;
            }
        }

        // Determine overall classification by severity
        if (empty($inspections)) {
            $overallClassification = self::CLASSIFICATION_CLEAN;
        } else {
            $classifications = array_column($inspections, 'classification');
            if (in_array(self::CLASSIFICATION_UNCERTAIN_COMMIT, $classifications, true)) {
                $overallClassification = self::CLASSIFICATION_UNCERTAIN_COMMIT;
            } elseif (in_array(self::CLASSIFICATION_JOURNAL_INVALID, $classifications, true)) {
                $overallClassification = self::CLASSIFICATION_JOURNAL_INVALID;
            } elseif (in_array(self::CLASSIFICATION_INCOMPLETE, $classifications, true)) {
                $overallClassification = self::CLASSIFICATION_INCOMPLETE;
            } elseif (in_array(self::CLASSIFICATION_COMMITTED, $classifications, true)) {
                $overallClassification = self::CLASSIFICATION_COMMITTED;
            } elseif (in_array(self::CLASSIFICATION_NOT_COMMITTED, $classifications, true)) {
                $overallClassification = self::CLASSIFICATION_NOT_COMMITTED;
            } else {
                $overallClassification = self::CLASSIFICATION_CLEAN;
            }
        }

        // Lock status
        $lockMeta = $this->writerLock->getActiveLockMetadata();
        $isLockHeld = $this->writerLock->isAcquired();
        // Check if held by another process via non-blocking try
        $isExternalLockHeld = false;
        if (!$isLockHeld && file_exists($this->writerLock->getLockFilePath())) {
            $handle = @fopen($this->writerLock->getLockFilePath(), 'c+');
            if ($handle) {
                if (!@flock($handle, LOCK_EX | LOCK_NB)) {
                    $isExternalLockHeld = true;
                } else {
                    @flock($handle, LOCK_UN);
                }
                @fclose($handle);
            }
        }

        return [
            'overall_classification' => $overallClassification,
            'restore_blocked' => $restoreBlocked,
            'operator_intervention_required' => $operatorRequired,
            'lock' => [
                'is_acquired_in_memory' => $isLockHeld,
                'is_held_on_disk' => $isExternalLockHeld || $isLockHeld,
                'lock_file' => $this->writerLock->getLockFilePath(),
                'metadata' => $lockMeta,
            ],
            'operations_count' => count($inspections),
            'operations' => $inspections,
        ];
    }

    /**
     * Detect unresolved restores that block preflight.
     * Returns empty array if clean; otherwise array of blocking operations.
     */
    public function detectUnresolvedRestores(?string $hmacSecret = null): array
    {
        $status = $this->getRecoveryStatus(null, $hmacSecret);
        if (!$status['restore_blocked']) {
            return [];
        }

        $blocking = [];
        foreach ($status['operations'] as $uid => $op) {
            if ($op['restore_blocked']) {
                $blocking[$uid] = $op;
            }
        }
        return $blocking;
    }

    /**
     * Safely and idempotently execute manual recovery for an unresolved restore.
     * Requires acquiring RestoreWriterLock.
     *
     * @param string $restoreUid
     * @param string|null $hmacSecret
     * @return array Report of recovery action
     * @throws RuntimeException
     */
    public function recoverOperation(string $restoreUid, ?string $hmacSecret = null): array
    {
        // 1. Acquire exclusive lock to prevent concurrent backup/restore/recovery
        if (!$this->writerLock->acquire($restoreUid, RestoreWriterLock::TYPE_RESTORE)) {
            throw new RuntimeException("Cannot perform recovery: Lock is currently held by another backup or restore process.");
        }

        try {
            $allArtifacts = $this->scanArtifacts();
            $artifacts = $allArtifacts[$restoreUid] ?? [
                'restore_uid' => $restoreUid,
                'journal_path' => $this->getJournalsDir() . "/restore_{$restoreUid}.wal",
                'public_quarantine' => $this->getUploadsDir() . "/.quarantine_{$restoreUid}",
                'private_quarantine' => $this->getPrivateDir() . "/.quarantine_{$restoreUid}",
                'staging_dir' => $this->getPrivateDir() . "/staging_media_{$restoreUid}",
                'temp_dir' => $this->getPrivateDir() . "/temp_restore_{$restoreUid}",
                'temp_zip' => $this->getPrivateDir() . "/temp_decrypted_{$restoreUid}.zip",
            ];

            // Check if already resolved
            $resolvedJournal = $this->getJournalsDir() . "/resolved/restore_{$restoreUid}.wal";
            $activeJournal = $artifacts['journal_path'];
            $hasActiveJournal = $activeJournal && file_exists($activeJournal);
            $hasQuarantine = (!empty($artifacts['public_quarantine']) && is_dir($artifacts['public_quarantine']))
                || (!empty($artifacts['private_quarantine']) && is_dir($artifacts['private_quarantine']));

            if (!$hasActiveJournal && !$hasQuarantine) {
                // Idempotent: already resolved
                return [
                    'restore_uid' => $restoreUid,
                    'classification' => self::CLASSIFICATION_CLEAN,
                    'action_taken' => 'ALREADY_RESOLVED',
                    'details' => "Restore '{$restoreUid}' has no active unresolved artifacts. System is clean.",
                ];
            }

            // Inspect operation
            $inspection = $this->inspectOperation($restoreUid, $artifacts, $hmacSecret);

            switch ($inspection['classification']) {
                case self::CLASSIFICATION_JOURNAL_INVALID:
                    Log::critical("Manual recovery rejected for {$restoreUid}: Journal is invalid or corrupted.");
                    throw new RuntimeException("Cannot recover restore '{$restoreUid}': Journal is invalid or corrupted ({$inspection['reason']}). Artifacts preserved for forensic analysis.");

                case self::CLASSIFICATION_UNCERTAIN_COMMIT:
                    Log::critical("Manual recovery rejected for {$restoreUid}: Database decision uncertain.");
                    throw new RuntimeException("CRITICAL_RESTORE_COMMIT_AMBIGUITY: Authoritative database commit outcome could not be established for {$restoreUid}. All artifacts preserved.");

                case self::CLASSIFICATION_INCOMPLETE:
                    Log::critical("Manual recovery rejected for {$restoreUid}: Incomplete artifacts.");
                    throw new RuntimeException("Cannot recover restore '{$restoreUid}': Operation is incomplete or missing valid journal. All artifacts preserved.");

                case self::CLASSIFICATION_COMMITTED:
                    Log::info("Manual recovery for {$restoreUid}: Rolling forward (COMMITTED confirmed).");
                    $this->executeRollForward($restoreUid, $artifacts);
                    return [
                        'restore_uid' => $restoreUid,
                        'classification' => self::CLASSIFICATION_COMMITTED,
                        'action_taken' => self::STATE_ROLLED_FORWARD,
                        'details' => "Database commit confirmed. Quarantined media purged and restore artifacts cleaned.",
                    ];

                case self::CLASSIFICATION_NOT_COMMITTED:
                    Log::warning("Manual recovery for {$restoreUid}: Rolling back (NOT_COMMITTED confirmed).");
                    $this->executeRollBack($restoreUid, $artifacts);
                    return [
                        'restore_uid' => $restoreUid,
                        'classification' => self::CLASSIFICATION_NOT_COMMITTED,
                        'action_taken' => self::STATE_ROLLED_BACK,
                        'details' => "No database commit found. Quarantined media safely restored to destination and quarantine purged.",
                    ];

                default:
                    return [
                        'restore_uid' => $restoreUid,
                        'classification' => self::CLASSIFICATION_CLEAN,
                        'action_taken' => 'NOOP',
                        'details' => "Restore '{$restoreUid}' is clean. No action required.",
                    ];
            }
        } finally {
            $this->writerLock->release();
        }
    }

    /**
     * Execute roll-forward cleanup for a committed restore.
     */
    protected function executeRollForward(string $restoreUid, array $artifacts): void
    {
        // 1. Purge public and private quarantine
        if (!empty($artifacts['public_quarantine']) && is_dir($artifacts['public_quarantine'])) {
            $this->engine->purgeQuarantine($artifacts['public_quarantine']);
        }
        if (!empty($artifacts['private_quarantine']) && is_dir($artifacts['private_quarantine'])) {
            $this->engine->purgeQuarantine($artifacts['private_quarantine']);
        }

        // 2. Clean temporary staging / extraction directories
        $this->cleanTemporaryArtifacts($artifacts);

        // 3. Archive journal
        $this->archiveJournal($artifacts['journal_path'] ?? null, $restoreUid);

        // 4. Update audit record if present
        try {
            SystemRestoreAudit::where('restore_uid', $restoreUid)->update([
                'status' => 'completed',
            ]);
        } catch (\Throwable $e) {
            // Non-critical audit update failure
        }
    }

    /**
     * Execute rollback restoration for an uncommitted restore.
     */
    protected function executeRollBack(string $restoreUid, array $artifacts): void
    {
        $publicRoot = $this->getUploadsDir();
        $privateRoot = $this->getPrivateDir();

        $journal = null;
        if (!empty($artifacts['journal_path']) && file_exists($artifacts['journal_path'])) {
            try {
                $journal = new MediaPromotionJournal($artifacts['journal_path'], '');
            } catch (\Throwable $jEx) {
                // Non-critical journal instantiate failure
            }
        }

        $pubRes = ['success' => true, 'retained_ambiguous' => []];
        $privRes = ['success' => true, 'retained_ambiguous' => []];

        // 1. Restore quarantined files back to their original destinations AND clean newly promoted media
        if (!empty($artifacts['public_quarantine']) || $journal !== null) {
            $pubRes = $this->engine->rollbackQuarantine($artifacts['public_quarantine'] ?? '', $publicRoot, $journal);
            if (!empty($artifacts['public_quarantine']) && is_dir($artifacts['public_quarantine'])) {
                $this->engine->purgeQuarantine($artifacts['public_quarantine']);
            }
        }
        if (!empty($artifacts['private_quarantine']) || $journal !== null) {
            $privRes = $this->engine->rollbackQuarantine($artifacts['private_quarantine'] ?? '', $privateRoot, $journal);
            if (!empty($artifacts['private_quarantine']) && is_dir($artifacts['private_quarantine'])) {
                $this->engine->purgeQuarantine($artifacts['private_quarantine']);
            }
        }

        // 2. Clean temporary staging / extraction directories
        $this->cleanTemporaryArtifacts($artifacts);

        // 3. Archive journal only if rollback completed cleanly
        $complete = ($pubRes['success'] ?? false) && ($privRes['success'] ?? false) && empty($pubRes['retained_ambiguous']) && empty($privRes['retained_ambiguous']);
        if ($complete) {
            $this->archiveJournal($artifacts['journal_path'] ?? null, $restoreUid);
        } else {
            Log::warning("Crash recovery rollback for {$restoreUid} was incomplete or retained ambiguous files. Preserving active journal.", [
                'restore_uid' => $restoreUid,
                'public_ambiguous' => $pubRes['retained_ambiguous'] ?? [],
                'private_ambiguous' => $privRes['retained_ambiguous'] ?? [],
            ]);
        }

        // 4. Update audit record if present
        try {
            SystemRestoreAudit::where('restore_uid', $restoreUid)->update([
                'status' => 'rolled_back',
            ]);
        } catch (\Throwable $e) {
            // Non-critical audit update failure
        }
    }

    /**
     * Move active WAL journal to resolved/ archive folder.
     */
    protected function archiveJournal(?string $journalPath, string $restoreUid): void
    {
        if (!$journalPath || !file_exists($journalPath)) {
            return;
        }

        $resolvedDir = dirname($journalPath) . '/resolved';
        if (!is_dir($resolvedDir)) {
            @mkdir($resolvedDir, 0750, true);
        }

        $destPath = $resolvedDir . "/restore_{$restoreUid}.wal";
        @rename($journalPath, $destPath);
    }

    /**
     * Clean operation-owned staging and temporary files.
     */
    protected function cleanTemporaryArtifacts(array $artifacts): void
    {
        if (!empty($artifacts['staging_dir']) && is_dir($artifacts['staging_dir'])) {
            File::deleteDirectory($artifacts['staging_dir']);
        }
        if (!empty($artifacts['temp_dir']) && is_dir($artifacts['temp_dir'])) {
            File::deleteDirectory($artifacts['temp_dir']);
        }
        if (!empty($artifacts['temp_zip']) && file_exists($artifacts['temp_zip'])) {
            @unlink($artifacts['temp_zip']);
        }
    }

    /**
     * Backward-compatible recovery interface used by existing Phase 2B-2C-2 tests.
     */
    public function recover(
        string $restoreUid,
        string $journalPath,
        string $hmacSecret,
        string $publicQuarantine,
        string $privateQuarantine,
        string $publicRoot,
        string $privateRoot
    ): string {
        $journal = new MediaPromotionJournal($journalPath, $hmacSecret);
        $events = $journal->readAll();

        if (empty($events)) {
            return self::STATE_CLEAN;
        }

        $isCommitted = $this->queryCommitAuthoritative($restoreUid);

        if ($isCommitted === null) {
            Log::critical("CRITICAL: Ambiguous restore commit outcome for {$restoreUid}. Failing closed to prevent data divergence.", [
                'restore_uid' => $restoreUid,
            ]);
            throw new RuntimeException("CRITICAL_RESTORE_COMMIT_AMBIGUITY: Authoritative database commit outcome could not be established for {$restoreUid}.");
        }

        if ($isCommitted === true) {
            Log::info("Crash recovery: Restore {$restoreUid} was COMMITTED. Rolling forward and purging quarantine.");
            $this->engine->purgeQuarantine($publicQuarantine);
            $this->engine->purgeQuarantine($privateQuarantine);
            return self::STATE_ROLLED_FORWARD;
        } else {
            Log::warning("Crash recovery: Restore {$restoreUid} was NOT committed. Rolling back media promotions from quarantine.");
            $this->engine->rollbackQuarantine($publicQuarantine, $publicRoot);
            $this->engine->rollbackQuarantine($privateQuarantine, $privateRoot);
            $this->engine->purgeQuarantine($publicQuarantine);
            $this->engine->purgeQuarantine($privateQuarantine);
            return self::STATE_ROLLED_BACK;
        }
    }

    /**
     * Query authoritative commit decision record using a fresh dedicated connection with READ COMMITTED.
     */
    public function queryCommitAuthoritative(string $restoreUid): ?bool
    {
        try {
            $connName = $this->connectionName ?: config('database.default');
            $config = config("database.connections.{$connName}");
            if (!is_array($config)) {
                throw new RuntimeException("Database connection config '{$connName}' not found.");
            }
            if (($config['driver'] ?? '') === 'sqlite') {
                $pdo = DB::connection($connName)->getPdo();
            } else {
                $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=%s',
                    $config['host'] ?? '127.0.0.1',
                    $config['port'] ?? 3306,
                    $config['database'] ?? '',
                    $config['charset'] ?? 'utf8mb4'
                );

                $pdo = new PDO($dsn, $config['username'] ?? '', $config['password'] ?? '', [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_TIMEOUT => 5,
                ]);

                $pdo->exec("SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED");
            }

            $stmt = $pdo->prepare("SELECT status FROM system_restore_commit_decisions WHERE restore_uid = :uid LIMIT 1");
            $stmt->execute(['uid' => $restoreUid]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($row && ($row['status'] === 'COMMITTED' || $row['status'] === 'SUCCESS')) {
                return true;
            }

            if ($row && ($row['status'] === 'UNCERTAIN_COMMIT' || $row['status'] === 'AMBIGUOUS')) {
                return null;
            }

            return false;
        } catch (\Throwable $e) {
            Log::error("Failed to authoritatively query system_restore_commit_decisions: " . $e->getMessage());
            return null;
        }
    }
}
