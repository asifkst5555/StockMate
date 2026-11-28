<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use PDO;
use RuntimeException;

class RestoreOperationalGuard
{
    public const STATE_IDLE = 'IDLE';
    public const STATE_ACTIVE = 'ACTIVE';
    public const STATE_QUIESCING = 'QUIESCING';
    public const STATE_QUIESCED = 'QUIESCED';
    public const STATE_RESUMING = 'RESUMING';
    public const STATE_RESUMED = 'RESUMED';
    public const STATE_RECOVERY_REQUIRED = 'RECOVERY_REQUIRED';

    protected const VALID_TRANSITIONS = [
        self::STATE_IDLE => [self::STATE_ACTIVE],
        self::STATE_ACTIVE => [self::STATE_QUIESCING, self::STATE_IDLE],
        self::STATE_QUIESCING => [self::STATE_QUIESCED, self::STATE_RECOVERY_REQUIRED],
        self::STATE_QUIESCED => [self::STATE_RESUMING, self::STATE_RECOVERY_REQUIRED],
        self::STATE_RESUMING => [self::STATE_RESUMED, self::STATE_RECOVERY_REQUIRED],
        self::STATE_RESUMED => [self::STATE_IDLE],
        self::STATE_RECOVERY_REQUIRED => [self::STATE_RESUMING, self::STATE_IDLE, self::STATE_RECOVERY_REQUIRED],
    ];

    protected RestoreWriterLock $writerLock;
    protected DirectoryDurabilityHandler $durabilityHandler;
    protected ?string $customStateDir;
    protected ?string $customMaintenanceFile;
    protected ?string $connectionName;
    protected ?SystemRestoreCrashRecoveryService $crashRecoveryService;

    public function __construct(
        ?RestoreWriterLock $writerLock = null,
        ?string $customStateDir = null,
        ?string $customMaintenanceFile = null,
        ?string $connectionName = null,
        ?DirectoryDurabilityHandler $durabilityHandler = null,
        ?SystemRestoreCrashRecoveryService $crashRecoveryService = null
    ) {
        $this->writerLock = $writerLock ?? new RestoreWriterLock();
        $this->customStateDir = $customStateDir;
        $this->customMaintenanceFile = $customMaintenanceFile;
        $this->connectionName = $connectionName;
        $this->durabilityHandler = $durabilityHandler ?? new DirectoryDurabilityHandler();
        $this->crashRecoveryService = $crashRecoveryService;
    }

    public function getCrashRecoveryService(): SystemRestoreCrashRecoveryService
    {
        if ($this->crashRecoveryService === null) {
            $this->crashRecoveryService = app(SystemRestoreCrashRecoveryService::class);
        }
        return $this->crashRecoveryService;
    }

    public function setCrashRecoveryService(SystemRestoreCrashRecoveryService $service): self
    {
        $this->crashRecoveryService = $service;
        return $this;
    }

    public function getStateDir(): string
    {
        return $this->customStateDir ?? storage_path('app/private/operational');
    }

    public function getStateFilePath(): string
    {
        return $this->getStateDir() . '/restore_guard_state.json';
    }

    public function getWritersDir(): string
    {
        return $this->getStateDir() . '/writers';
    }

    public function getQueueFlagPath(): string
    {
        return $this->getStateDir() . '/queue_quiesced.flag';
    }

    public function getMaintenanceFilePath(): string
    {
        return $this->customMaintenanceFile ?? storage_path('framework/down');
    }

    public function getWriterLock(): RestoreWriterLock
    {
        return $this->writerLock;
    }

    /**
     * Read the current durable operational state.
     */
    public function getState(): array
    {
        $filePath = $this->getStateFilePath();
        if (!file_exists($filePath)) {
            return [
                'state' => self::STATE_IDLE,
                'restore_uid' => null,
                'operator_id' => null,
                'operator_name' => null,
                'transitioned_at' => null,
                'transitioned_at_iso' => null,
                'pre_existing_maintenance_mode' => false,
                'pre_existing_maintenance_payload' => null,
                'metadata' => [],
            ];
        }

        $content = @file_get_contents($filePath);
        if ($content === false || trim($content) === '') {
            return [
                'state' => self::STATE_IDLE,
                'restore_uid' => null,
                'operator_id' => null,
                'operator_name' => null,
                'transitioned_at' => null,
                'transitioned_at_iso' => null,
                'pre_existing_maintenance_mode' => false,
                'pre_existing_maintenance_payload' => null,
                'metadata' => [],
            ];
        }

        $decoded = json_decode(trim($content), true);
        if (!is_array($decoded) || !isset($decoded['state'])) {
            return [
                'state' => self::STATE_RECOVERY_REQUIRED,
                'restore_uid' => null,
                'operator_id' => null,
                'operator_name' => null,
                'transitioned_at' => null,
                'transitioned_at_iso' => null,
                'pre_existing_maintenance_mode' => false,
                'pre_existing_maintenance_payload' => null,
                'metadata' => ['corruption_reason' => 'Unreadable or invalid state file structure'],
            ];
        }

        return $decoded;
    }

    /**
     * Check whether system is in QUIESCING or QUIESCED state.
     */
    public function isQuiescingOrQuiesced(): bool
    {
        $current = $this->getState()['state'];
        return in_array($current, [self::STATE_QUIESCING, self::STATE_QUIESCED, self::STATE_RECOVERY_REQUIRED], true);
    }

    public function isIdle(): bool
    {
        return $this->getState()['state'] === self::STATE_IDLE;
    }

    public function isActive(): bool
    {
        return $this->getState()['state'] === self::STATE_ACTIVE;
    }

    public function isQuiescing(): bool
    {
        return $this->getState()['state'] === self::STATE_QUIESCING;
    }

    public function isQuiesced(): bool
    {
        return $this->getState()['state'] === self::STATE_QUIESCED;
    }

    public function isResuming(): bool
    {
        return $this->getState()['state'] === self::STATE_RESUMING;
    }

    public function isRecoveryRequired(): bool
    {
        return $this->getState()['state'] === self::STATE_RECOVERY_REQUIRED;
    }

    public function resetToIdleForce(?string $restoreUid = null): void
    {
        $dir = $this->getStateDir();
        if (!is_dir($dir)) {
            File::ensureDirectoryExists($dir);
        }

        $stateFile = $this->getStateFilePath();
        $payload = json_encode([
            'state' => self::STATE_IDLE,
            'restore_uid' => null,
            'operator_id' => null,
            'operator_name' => null,
            'transitioned_at' => microtime(true),
            'transitioned_at_iso' => now()->toIso8601String(),
            'pre_existing_maintenance_mode' => false,
            'pre_existing_maintenance_payload' => null,
            'metadata' => ['force_reset' => true, 'previous_uid' => $restoreUid],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        $tempFile = $stateFile . '.tmp.' . bin2hex(random_bytes(4));
        file_put_contents($tempFile, $payload);
        $fh = fopen($tempFile, 'rb');
        if ($fh) {
            $this->durabilityHandler->syncFile($fh, $tempFile);
            fclose($fh);
        }
        rename($tempFile, $stateFile);
        $this->durabilityHandler->syncDirectory($dir);

        // Clean active writers
        $writersDir = $this->getWritersDir();
        if (is_dir($writersDir)) {
            File::cleanDirectory($writersDir);
        }

        // Clean queue flag
        $queueFlag = $this->getQueueFlagPath();
        if (file_exists($queueFlag)) {
            @unlink($queueFlag);
        }

        // Release lock if held
        if ($this->writerLock->isAcquired()) {
            $this->writerLock->release();
        }
    }

    /**
     * Transition the operational state machine durably.
     * Enforces transition validation and atomic disk write.
     *
     * @param string $newState
     * @param string|null $restoreUid
     * @param array $extra
     * @return array The updated state representation
     * @throws RuntimeException
     */
    public function transitionTo(string $newState, ?string $restoreUid = null, array $extra = []): array
    {
        $currentState = $this->getState();
        $fromState = $currentState['state'];

        // Validate state transition
        $allowed = self::VALID_TRANSITIONS[$fromState] ?? [];
        if (!in_array($newState, $allowed, true)) {
            throw new RuntimeException("Invalid operational state transition from '{$fromState}' to '{$newState}'. Fails closed.");
        }

        $dir = $this->getStateDir();
        if (!is_dir($dir)) {
            File::ensureDirectoryExists($dir);
        }

        $now = microtime(true);
        $updatedState = [
            'state' => $newState,
            'restore_uid' => $restoreUid ?? $currentState['restore_uid'],
            'operator_id' => $extra['operator_id'] ?? $currentState['operator_id'],
            'operator_name' => $extra['operator_name'] ?? $currentState['operator_name'],
            'transitioned_at' => $now,
            'transitioned_at_iso' => now()->toIso8601String(),
            'pre_existing_maintenance_mode' => $extra['pre_existing_maintenance_mode'] ?? $currentState['pre_existing_maintenance_mode'],
            'pre_existing_maintenance_payload' => $extra['pre_existing_maintenance_payload'] ?? $currentState['pre_existing_maintenance_payload'],
            'metadata' => array_merge($currentState['metadata'] ?? [], $extra['metadata'] ?? []),
        ];

        // Durable atomic write via temp file + rename + directory sync
        $stateFile = $this->getStateFilePath();
        $tempFile = $stateFile . '.tmp.' . bin2hex(random_bytes(4));
        $payload = json_encode($updatedState, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        $fh = @fopen($tempFile, 'wb');
        if ($fh === false) {
            throw new RuntimeException("Failed to open temp operational state file for writing: {$tempFile}");
        }
        @fwrite($fh, $payload);
        $this->durabilityHandler->syncFile($fh, $tempFile);
        @fclose($fh);

        if (!@rename($tempFile, $stateFile)) {
            @unlink($tempFile);
            throw new RuntimeException("Failed to atomically replace operational state file: {$stateFile}");
        }
        $this->durabilityHandler->syncDirectory($dir);

        Log::info("RestoreOperationalGuard: Transitioned state from '{$fromState}' to '{$newState}' for restore UID '{$updatedState['restore_uid']}'.");

        return $updatedState;
    }

    /**
     * Register an in-flight business-writing request.
     * Fails closed if system is in QUIESCING, QUIESCED, or RECOVERY_REQUIRED state.
     *
     * @param string $idOrMethod
     * @param string $typeOrUri
     * @param array|string|null $metaOrIp
     * @return string Writer ID
     * @throws RuntimeException
     */
    public function registerWriter(string $idOrMethod, string $typeOrUri = 'generic', $metaOrIp = null): string
    {
        $state = $this->getState()['state'];
        if (in_array($state, [self::STATE_QUIESCING, self::STATE_QUIESCED, self::STATE_RECOVERY_REQUIRED], true)) {
            throw new RuntimeException("Cannot register writer: System is in '{$state}' operational state. New writers blocked.");
        }

        $writersDir = $this->getWritersDir();
        if (!is_dir($writersDir)) {
            File::ensureDirectoryExists($writersDir);
        }

        $now = microtime(true);

        if (is_array($metaOrIp)) {
            $writerId = $idOrMethod;
            $type = $typeOrUri;
            $method = strtoupper($metaOrIp['method'] ?? 'POST');
            $uri = $metaOrIp['path'] ?? $metaOrIp['uri'] ?? 'generic';
            $ip = $metaOrIp['ip'] ?? '127.0.0.1';
            $pid = isset($metaOrIp['pid']) ? (int) $metaOrIp['pid'] : getmypid();
        } else {
            $isMethod = in_array(strtoupper($idOrMethod), ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], true);
            if ($isMethod) {
                $writerId = 'wr_' . bin2hex(random_bytes(8));
                $method = strtoupper($idOrMethod);
                $uri = $typeOrUri;
                $type = $typeOrUri;
                $ip = is_string($metaOrIp) ? $metaOrIp : '127.0.0.1';
                $pid = getmypid();
            } else {
                $writerId = $idOrMethod;
                $method = 'POST';
                $uri = $typeOrUri;
                $type = $typeOrUri;
                $ip = is_string($metaOrIp) ? $metaOrIp : '127.0.0.1';
                $pid = getmypid();
            }
        }

        $filePath = $writersDir . '/' . $writerId . '.json';
        $payload = json_encode([
            'writer_id' => $writerId,
            'type' => $type,
            'pid' => $pid,
            'method' => $method,
            'uri' => $uri,
            'ip' => $ip,
            'registered_at' => $now,
            'started_at' => $now,
            'expires_at' => $now + 60.0,
        ], JSON_UNESCAPED_SLASHES);

        @file_put_contents($filePath, $payload, LOCK_EX);

        return $writerId;
    }

    /**
     * Unregister a completed in-flight writer.
     */
    public function unregisterWriter(string $writerId): void
    {
        $filePath = $this->getWritersDir() . '/' . $writerId . '.json';
        if (file_exists($filePath)) {
            @unlink($filePath);
        }
    }

    /**
     * List all active in-flight writers.
     */
    public function getActiveWriters(): array
    {
        $writersDir = $this->getWritersDir();
        if (!is_dir($writersDir)) {
            return [];
        }

        $files = @scandir($writersDir) ?: [];
        $writers = [];

        foreach ($files as $file) {
            if ($file === '.' || $file === '..' || !str_ends_with($file, '.json')) {
                continue;
            }
            $fullPath = $writersDir . '/' . $file;
            $content = @file_get_contents($fullPath);
            if ($content !== false && trim($content) !== '') {
                $decoded = json_decode(trim($content), true);
                if (is_array($decoded) && isset($decoded['writer_id'])) {
                    $writers[$decoded['writer_id']] = $decoded;
                }
            }
        }

        return $writers;
    }

    /**
     * Query count of active uncommitted InnoDB transactions in MariaDB.
     */
    public function getActiveDatabaseTransactionsCount(): int
    {
        try {
            $connName = $this->connectionName ?: config('database.default');
            $rows = DB::connection($connName)->select("SELECT COUNT(*) as cnt FROM information_schema.innodb_trx");
            return (int) ($rows[0]->cnt ?? 0);
        } catch (\Throwable $e) {
            Log::warning("Failed to query information_schema.innodb_trx: " . $e->getMessage());
            // Fail closed: assume at least 1 active transaction when database cannot be verified
            return 1;
        }
    }

    /**
     * Query count of reserved (actively executing) queue jobs in MariaDB database queue driver.
     */
    public function getActiveQueueJobsCount(): int
    {
        try {
            $connName = $this->connectionName ?: config('database.default');
            if (!Schema::connection($connName)->hasTable('jobs')) {
                return 0;
            }
            return (int) DB::connection($connName)->table('jobs')->whereNotNull('reserved_at')->count();
        } catch (\Throwable $e) {
            Log::warning("Failed to query jobs table reserved_at count: " . $e->getMessage());
            return 1;
        }
    }

    /**
     * Query count of pending (unreserved) queue jobs in database queue driver.
     */
    public function getPendingQueueJobsCount(): int
    {
        try {
            $connName = $this->connectionName ?: config('database.default');
            if (!Schema::connection($connName)->hasTable('jobs')) {
                return 0;
            }
            return (int) DB::connection($connName)->table('jobs')->whereNull('reserved_at')->count();
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /**
     * Wait for in-flight business writers to drain within bounded timeout.
     * Also verifies that no uncommitted InnoDB transactions remain open.
     *
     * @param int $timeoutSeconds
     * @param int $pollIntervalMs
     * @return bool True if drained cleanly, false if timed out
     */
    public function drainWriters(int $timeoutSeconds = 15, int $pollIntervalMs = 100): bool
    {
        $deadline = hrtime(true) + ($timeoutSeconds * 1000000000);

        while (true) {
            $writers = $this->getActiveWriters();
            $now = microtime(true);

            // Reconcile writers: check for dead PIDs where no open DB transaction exists
            foreach ($writers as $wid => $wdata) {
                $pid = (int) ($wdata['pid'] ?? 0);
                $isPidAlive = $this->isProcessAlive($pid);
                $isExpired = $now > ($wdata['expires_at'] ?? 0);

                if (!$isPidAlive || $isExpired) {
                    // Check if open DB transaction exists
                    $trxCount = $this->getActiveDatabaseTransactionsCount();
                    if ($trxCount === 0) {
                        // Safe to purge abandoned writer registration
                        $this->unregisterWriter($wid);
                        unset($writers[$wid]);
                    }
                }
            }

            $openTrx = $this->getActiveDatabaseTransactionsCount();

            if (empty($writers) && $openTrx === 0) {
                return true;
            }

            if (hrtime(true) > $deadline) {
                Log::warning("RestoreOperationalGuard: Writer draining timed out after {$timeoutSeconds}s. Active writers: " . count($writers) . ", Open DB Transactions: {$openTrx}");
                return false;
            }

            usleep($pollIntervalMs * 1000);
        }
    }

    /**
     * Signal queue workers to quiesce and wait for reserved jobs to finish.
     *
     * @param int $timeoutSeconds
     * @param int $pollIntervalMs
     * @return bool True if workers drained, false if timed out
     */
    public function drainQueueWorkers(int $timeoutSeconds = 15, int $pollIntervalMs = 100): bool
    {
        // 1. Set persistent queue quiesced flag
        File::ensureDirectoryExists($this->getStateDir());
        @file_put_contents($this->getQueueFlagPath(), json_encode(['quiesced_at' => microtime(true)]));

        // 2. Dispatch queue:restart signal so active workers gracefully exit after their current job
        try {
            Artisan::call('queue:restart');
        } catch (\Throwable $e) {
            Log::warning("Failed to trigger queue:restart: " . $e->getMessage());
        }

        $deadline = hrtime(true) + ($timeoutSeconds * 1000000000);

        while (true) {
            $activeJobs = $this->getActiveQueueJobsCount();
            if ($activeJobs === 0) {
                // Short settling verification (50ms) to ensure no worker is in between popping a job
                usleep(50000);
                if ($this->getActiveQueueJobsCount() === 0) {
                    return true;
                }
            }

            if (hrtime(true) > $deadline) {
                Log::warning("RestoreOperationalGuard: Queue worker draining timed out after {$timeoutSeconds}s. Active reserved jobs: {$activeJobs}");
                return false;
            }

            usleep($pollIntervalMs * 1000);
        }
    }

    /**
     * Execute full operational quiescence protocol under RestoreWriterLock.
     *
     * @param string $restoreUid Operation identifier
     * @param int $drainTimeout Bounded timeout in seconds for draining
     * @param int|null $operatorId
     * @param string|null $operatorName
     * @return array Quiescence execution report
     * @throws RuntimeException
     */
    public function quiesce(
        string $restoreUid,
        int $drainTimeout = 15,
        ?int $operatorId = null,
        ?string $operatorName = null
    ): array {
        // 1. Acquire exclusive RestoreWriterLock to prevent concurrent transitions
        try {
            $acquired = $this->writerLock->acquire($restoreUid, RestoreWriterLock::TYPE_RESTORE);
        } catch (\Throwable $e) {
            throw new RuntimeException("Cannot initiate operational quiescence: Lock is currently held by another backup, restore, or recovery operation: " . $e->getMessage(), 0, $e);
        }

        if (!$acquired) {
            throw new RuntimeException("Cannot initiate operational quiescence: Lock is currently held by another backup, restore, or recovery operation.");
        }

        $startTime = hrtime(true);

        try {
            $currentState = $this->getState();
            if ($currentState['state'] === self::STATE_QUIESCED && $currentState['restore_uid'] === $restoreUid) {
                // Idempotent: already quiesced for this restore UID
                return [
                    'status' => 'ALREADY_QUIESCED',
                    'restore_uid' => $restoreUid,
                    'state' => self::STATE_QUIESCED,
                    'details' => 'Environment is already quiesced for this restore UID.',
                ];
            }

            if ($currentState['state'] === self::STATE_IDLE) {
                $this->transitionTo(self::STATE_ACTIVE, $restoreUid, [
                    'operator_id' => $operatorId,
                    'operator_name' => $operatorName,
                ]);
            }

            // 2. Transition to QUIESCING (blocks incoming business write requests)
            $mFile = $this->getMaintenanceFilePath();
            $preExistingMaint = file_exists($mFile);
            $preExistingPayload = $preExistingMaint ? @file_get_contents($mFile) : null;

            $this->transitionTo(self::STATE_QUIESCING, $restoreUid, [
                'operator_id' => $operatorId,
                'operator_name' => $operatorName,
                'pre_existing_maintenance_mode' => $preExistingMaint,
                'pre_existing_maintenance_payload' => $preExistingPayload,
            ]);

            // 3. Set maintenance mode file if not already present (without overwriting pre-existing state)
            if (!$preExistingMaint) {
                File::ensureDirectoryExists(dirname($mFile));
                @file_put_contents($mFile, json_encode([
                    'time' => time(),
                    'status' => 503,
                    'retry' => 30,
                    'secret' => null,
                    'template' => null,
                    'restore_uid' => $restoreUid,
                ], JSON_UNESCAPED_SLASHES));
            }

            // 4. Drain active in-flight writers
            $writersDrained = $this->drainWriters($drainTimeout);
            if (!$writersDrained) {
                $this->transitionTo(self::STATE_RECOVERY_REQUIRED, $restoreUid, [
                    'metadata' => ['failure_reason' => 'In-flight writer drain timeout'],
                ]);
                throw new RuntimeException("Operational quiescence failed: In-flight business writers could not be drained within {$drainTimeout} seconds.");
            }

            // 5. Drain active queue workers
            $workersDrained = $this->drainQueueWorkers($drainTimeout);
            if (!$workersDrained) {
                $this->transitionTo(self::STATE_RECOVERY_REQUIRED, $restoreUid, [
                    'metadata' => ['failure_reason' => 'Queue worker drain timeout'],
                ]);
                throw new RuntimeException("Operational quiescence failed: Active queue workers could not be drained within {$drainTimeout} seconds.");
            }

            // 6. Final verification of active transactions
            $openTrx = $this->getActiveDatabaseTransactionsCount();
            if ($openTrx > 0) {
                $this->transitionTo(self::STATE_RECOVERY_REQUIRED, $restoreUid, [
                    'metadata' => ['failure_reason' => 'Uncommitted database transactions remain open'],
                ]);
                throw new RuntimeException("Operational quiescence failed: Database transaction uncertainty detected ({$openTrx} uncommitted transactions).");
            }

            $elapsedMs = round((hrtime(true) - $startTime) / 1000000, 2);

            // 7. Transition to QUIESCED
            $finalState = $this->transitionTo(self::STATE_QUIESCED, $restoreUid, [
                'metadata' => [
                    'drain_elapsed_ms' => $elapsedMs,
                    'pre_existing_maintenance' => $preExistingMaint,
                ],
            ]);

            return [
                'status' => 'SUCCESS',
                'restore_uid' => $restoreUid,
                'state' => self::STATE_QUIESCED,
                'transitioned_at_iso' => $finalState['transitioned_at_iso'] ?? null,
                'elapsed_ms' => $elapsedMs,
                'pre_existing_maintenance_mode' => $preExistingMaint,
                'details' => 'Operational quiescence achieved successfully. In-flight requests, queue workers, and transactions are quiescent.',
            ];
        } finally {
            $this->writerLock->release();
        }
    }

    /**
     * Resume normal operational traffic and background processing safely under lock.
     * Enforces that crash recovery state for the restore UID is strictly CLEAN.
     *
     * @param string $restoreUid
     * @param int|null $operatorId
     * @param string|null $operatorName
     * @param string|null $hmacSecret
     * @return array Resume execution report
     * @throws RuntimeException
     */
    public function resume(
        string $restoreUid,
        ?int $operatorId = null,
        ?string $operatorName = null,
        ?string $hmacSecret = null
    ): array {
        if (!$this->writerLock->acquire($restoreUid, RestoreWriterLock::TYPE_RESTORE)) {
            throw new RuntimeException("Cannot resume operational traffic: Lock is currently held by another operation.");
        }

        try {
            $currentState = $this->getState();
            $state = $currentState['state'];

            // 0A. Verify Restore UID consistency
            if ($currentState['restore_uid'] !== null && $currentState['restore_uid'] !== $restoreUid) {
                throw new RuntimeException("Cannot resume operational traffic: State machine is locked to restore UID '{$currentState['restore_uid']}', but resume was requested for '{$restoreUid}'.");
            }

            if ($state === self::STATE_IDLE) {
                return [
                    'status' => 'ALREADY_IDLE',
                    'restore_uid' => $restoreUid,
                    'state' => self::STATE_IDLE,
                    'details' => 'System is already idle and accepting traffic.',
                ];
            }

            if (!in_array($state, [self::STATE_QUIESCED, self::STATE_RECOVERY_REQUIRED, self::STATE_QUIESCING], true)) {
                throw new RuntimeException("Cannot resume from state '{$state}'. Resume is only valid from QUIESCED, QUIESCING, or RECOVERY_REQUIRED.");
            }

            // 0B. Recovery-Aware Safety Check: Permit resume ONLY when recovery state is explicitly CLEAN
            try {
                $recoveryService = $this->getCrashRecoveryService();
                $recoveryStatus = $recoveryService->getRecoveryStatus($restoreUid, $hmacSecret);
                $classification = $recoveryStatus['overall_classification'] ?? 'UNKNOWN';
                $isBlocked = (bool) ($recoveryStatus['restore_blocked'] ?? false);

                if ($classification !== SystemRestoreCrashRecoveryService::CLASSIFICATION_CLEAN || $isBlocked) {
                    $this->transitionTo(self::STATE_RECOVERY_REQUIRED, $restoreUid, [
                        'metadata' => [
                            'unresolved_recovery_classification' => $classification,
                            'restore_blocked' => $isBlocked,
                        ],
                    ]);
                    throw new RuntimeException("Cannot resume operational traffic: Unresolved crash recovery state detected for restore UID '{$restoreUid}' (Classification: '{$classification}'). Recovery must be completed before traffic can be resumed.");
                }
            } catch (RuntimeException $e) {
                throw $e;
            } catch (\Throwable $e) {
                $this->transitionTo(self::STATE_RECOVERY_REQUIRED, $restoreUid, [
                    'metadata' => ['recovery_inspection_error' => $e->getMessage()],
                ]);
                throw new RuntimeException("Cannot resume operational traffic: Crash recovery safety inspection failed: " . $e->getMessage(), 0, $e);
            }

            // 1. Transition to RESUMING
            $this->transitionTo(self::STATE_RESUMING, $restoreUid, [
                'operator_id' => $operatorId,
                'operator_name' => $operatorName,
            ]);

            // 2. Remove queue quiescence flag
            $qFlag = $this->getQueueFlagPath();
            if (file_exists($qFlag)) {
                @unlink($qFlag);
            }

            // 3. Signal queue restart so workers resume processing pending jobs
            try {
                Artisan::call('queue:restart');
            } catch (\Throwable $e) {
                Log::warning("Resume: Failed to trigger queue:restart: " . $e->getMessage());
            }

            // 4. Restore maintenance mode state
            $preExisting = (bool) ($currentState['pre_existing_maintenance_mode'] ?? false);
            $mFile = $this->getMaintenanceFilePath();

            if ($preExisting) {
                // Pre-existing maintenance mode must NEVER be cleared! Preserve it!
                Log::info("Resume: Pre-existing maintenance mode detected; preserving framework maintenance file.");
            } else {
                if (file_exists($mFile)) {
                    @unlink($mFile);
                }
            }

            // 5. Clean writer registrations
            $writersDir = $this->getWritersDir();
            if (is_dir($writersDir)) {
                File::cleanDirectory($writersDir);
            }

            // 6. Transition RESUMED -> IDLE
            $resumedState = $this->transitionTo(self::STATE_RESUMED, $restoreUid);
            $idleState = $this->transitionTo(self::STATE_IDLE, null, [
                'pre_existing_maintenance_mode' => false,
                'pre_existing_maintenance_payload' => null,
            ]);

            return [
                'status' => 'SUCCESS',
                'restore_uid' => $restoreUid,
                'state' => self::STATE_IDLE,
                'transitioned_at_iso' => $idleState['transitioned_at_iso'] ?? null,
                'pre_existing_maintenance_mode' => $preExisting,
                'pre_existing_maintenance_preserved' => $preExisting,
                'details' => 'Operational traffic and background queues resumed successfully.',
            ];
        } finally {
            $this->writerLock->release();
        }
    }

    /**
     * Inspect complete quiescence status (strictly read-only).
     */
    public function getQuiescenceStatus(?string $restoreUid = null): array
    {
        $state = $this->getState();
        $writers = $this->getActiveWriters();
        $openTrx = $this->getActiveDatabaseTransactionsCount();
        $activeJobs = $this->getActiveQueueJobsCount();
        $pendingJobs = $this->getPendingQueueJobsCount();
        $mFile = $this->getMaintenanceFilePath();
        $isMaintActive = file_exists($mFile);
        $qFlag = $this->getQueueFlagPath();
        $isQueueQuiesced = file_exists($qFlag);

        $lockHeld = $this->writerLock->isAcquired();
        $lockMeta = $this->writerLock->getActiveLockMetadata();

        $isSafeForRestorePreparation = ($state['state'] === self::STATE_QUIESCED)
            && count($writers) === 0
            && $openTrx === 0
            && $activeJobs === 0;

        return [
            'state' => $state['state'],
            'operational_state' => $state['state'],
            'restore_uid' => $state['restore_uid'],
            'operator_id' => $state['operator_id'],
            'operator_name' => $state['operator_name'],
            'transitioned_at' => $state['transitioned_at'],
            'transitioned_at_iso' => $state['transitioned_at_iso'],
            'is_quiesced' => ($state['state'] === self::STATE_QUIESCED),
            'pre_existing_maintenance_mode' => (bool) ($state['pre_existing_maintenance_mode'] ?? false),
            'active_writers_count' => count($writers),
            'active_writers' => array_values($writers),
            'open_innodb_transactions' => $openTrx,
            'active_database_transactions_count' => $openTrx,
            'queue_quiesced_flag' => $isQueueQuiesced,
            'queue_jobs_reserved' => $activeJobs,
            'queue_jobs_pending' => $pendingJobs,
            'writer_lock_status' => [
                'is_locked' => $lockHeld,
                'lock_type' => $lockMeta['lock_type'] ?? null,
                'restore_uid' => $lockMeta['restore_uid'] ?? null,
            ],
            'queue' => [
                'quiesced_flag_active' => $isQueueQuiesced,
                'active_reserved_jobs_count' => $activeJobs,
                'pending_jobs_count' => $pendingJobs,
            ],
            'maintenance_mode' => [
                'active' => $isMaintActive,
                'pre_existing' => (bool) ($state['pre_existing_maintenance_mode'] ?? false),
                'file_path' => $mFile,
            ],
            'lock' => [
                'is_held' => $lockHeld,
                'metadata' => $lockMeta,
            ],
            'safe_for_restore_preparation' => $isSafeForRestorePreparation,
        ];
    }

    /**
     * Check if a given process ID is still alive.
     */
    protected function isProcessAlive(int $pid): bool
    {
        if ($pid <= 0) {
            return false;
        }

        if (function_exists('posix_kill')) {
            return @posix_kill($pid, 0);
        }

        return false;
    }
}
