<?php

namespace App\Services;

use App\Exceptions\FilesystemDurabilityException;
use RuntimeException;

class MediaPromotionJournal
{
    public const EVENT_QUARANTINE_INTENT = 'INTENT_QUARANTINE';
    public const EVENT_QUARANTINE_COMMITTED = 'QUARANTINED';
    public const EVENT_PROMOTION_INTENT = 'INTENT_PROMOTE';
    public const EVENT_PROMOTION_COMMITTED = 'PROMOTED';
    public const EVENT_ROLLBACK_INTENT = 'INTENT_ROLLBACK';
    public const EVENT_ROLLBACK_COMMITTED = 'ROLLED_BACK';

    protected string $journalPath;
    protected string $hmacSecret;
    protected DirectoryDurabilityHandler $durabilityHandler;
    /** @var resource|null */
    protected $handle = null;
    protected int $lastSeq = 0;
    protected string $lastHash = '0000000000000000000000000000000000000000000000000000000000000000';

    public function __construct(
        string $journalPath,
        string $hmacSecret,
        ?DirectoryDurabilityHandler $durabilityHandler = null
    ) {
        $this->journalPath = $journalPath;
        $this->hmacSecret = $hmacSecret;
        $this->durabilityHandler = $durabilityHandler ?? new DirectoryDurabilityHandler();
    }

    /**
     * Open or initialize the WAL journal file.
     */
    public function open(): void
    {
        if ($this->handle !== null) {
            return;
        }

        $dir = dirname($this->journalPath);
        if (!is_dir($dir)) {
            if (!mkdir($dir, 0750, true) && !is_dir($dir)) {
                throw new RuntimeException("Failed to create journal directory: {$dir}");
            }
        }

        $exists = file_exists($this->journalPath);
        $this->handle = @fopen($this->journalPath, 'c+b');
        if ($this->handle === false) {
            throw new RuntimeException("Failed to open journal file: {$this->journalPath}");
        }

        if ($exists) {
            // Validate existing entries and position at end
            $this->validateAndSyncState();
        } else {
            $this->lastSeq = 0;
            $this->lastHash = '0000000000000000000000000000000000000000000000000000000000000000';
        }
    }

    /**
     * Append an event to the write-ahead journal.
     * Enforces monotonic sequence ordering, SHA-256 HMAC integrity chaining, and durable sync.
     *
     * @param string $action Action constant
     * @param array $payload Detailed operation metadata (e.g. source, destination, hash, mode)
     * @return array The recorded event entry
     * @throws FilesystemDurabilityException|RuntimeException
     */
    public function append(string $action, array $payload): array
    {
        if ($this->handle === null) {
            $this->open();
        }

        $seq = $this->lastSeq + 1;
        $timestamp = hrtime(true);

        $event = [
            'seq' => $seq,
            'timestamp' => $timestamp,
            'action' => $action,
            'prev_hash' => $this->lastHash,
            'payload' => $payload,
        ];

        $canonicalJson = json_encode($event, JSON_UNESCAPED_SLASHES);
        $hmac = hash_hmac('sha256', $canonicalJson, $this->hmacSecret);
        $event['hmac'] = $hmac;

        $recordLine = json_encode($event, JSON_UNESCAPED_SLASHES) . "\n";

        // Seek to end
        fseek($this->handle, 0, SEEK_END);
        $bytesWritten = @fwrite($this->handle, $recordLine);
        if ($bytesWritten === false || $bytesWritten !== strlen($recordLine)) {
            throw new RuntimeException("Failed to write entry {$seq} to journal: {$this->journalPath}");
        }

        // Fsync to ensure intent-before-filesystem-operation durability
        $this->durabilityHandler->syncFile($this->handle, $this->journalPath);

        $this->lastSeq = $seq;
        $this->lastHash = $hmac;

        return $event;
    }

    /**
     * Read and validate all entries from the journal.
     * Fails closed if sequence is broken, HMAC is invalid, or line is torn/corrupt.
     *
     * @return array List of validated events
     * @throws RuntimeException
     */
    public function readAll(): array
    {
        if (!file_exists($this->journalPath)) {
            return [];
        }

        $handle = @fopen($this->journalPath, 'rb');
        if ($handle === false) {
            throw new RuntimeException("Failed to open journal for reading: {$this->journalPath}");
        }

        $events = [];
        $expectedSeq = 1;
        $expectedPrevHash = '0000000000000000000000000000000000000000000000000000000000000000';
        $lineNum = 0;

        try {
            while (($line = fgets($handle, 65536)) !== false) {
                $lineNum++;
                $trimmed = trim($line);
                if ($trimmed === '') {
                    continue;
                }

                $record = json_decode($trimmed, true);
                if (!is_array($record) || !isset($record['seq'], $record['action'], $record['prev_hash'], $record['hmac'], $record['payload'])) {
                    throw new RuntimeException("Corrupted or incomplete journal entry at line {$lineNum} in {$this->journalPath}");
                }

                // Sequence check
                if ($record['seq'] !== $expectedSeq) {
                    throw new RuntimeException("Journal sequence gap/violation at line {$lineNum}: expected {$expectedSeq}, found {$record['seq']}");
                }

                // Prev hash chain check
                if ($record['prev_hash'] !== $expectedPrevHash) {
                    throw new RuntimeException("Journal hash chain violation at line {$lineNum}: expected {$expectedPrevHash}, found {$record['prev_hash']}");
                }

                // Verify HMAC
                $hmacToCheck = $record['hmac'];
                $unsignedRecord = $record;
                unset($unsignedRecord['hmac']);
                $canonicalJson = json_encode($unsignedRecord, JSON_UNESCAPED_SLASHES);
                $expectedHmac = hash_hmac('sha256', $canonicalJson, $this->hmacSecret);

                if (!hash_equals($expectedHmac, $hmacToCheck)) {
                    throw new RuntimeException("Journal HMAC integrity mismatch at line {$lineNum} for seq {$record['seq']}");
                }

                $events[] = $record;
                $expectedPrevHash = $hmacToCheck;
                $expectedSeq++;
            }
        } finally {
            fclose($handle);
        }

        if (!empty($events)) {
            $lastEvent = end($events);
            $this->lastSeq = $lastEvent['seq'];
            $this->lastHash = $lastEvent['hmac'];
        }

        return $events;
    }

    /**
     * Validate and synchronize in-memory state with disk journal.
     */
    protected function validateAndSyncState(): void
    {
        $events = $this->readAll();
        if (empty($events)) {
            $this->lastSeq = 0;
            $this->lastHash = '0000000000000000000000000000000000000000000000000000000000000000';
        } else {
            $lastEvent = end($events);
            $this->lastSeq = $lastEvent['seq'];
            $this->lastHash = $lastEvent['hmac'];
        }
    }

    public function getLastSeq(): int
    {
        return $this->lastSeq;
    }

    public function getLastHash(): string
    {
        return $this->lastHash;
    }

    /**
     * Inspect and validate a journal file without throwing exceptions.
     * Uses streaming O(1) memory to validate even multi-hundred-megabyte WAL journals.
     *
     * @param string $journalPath Path to journal file
     * @param string|null $hmacSecret Optional HMAC secret to verify signatures
     * @param bool $retainEvents Whether to accumulate all events in memory (default: false)
     * @return array Assessment report containing valid, error, error_type, line, events_count, last_seq, last_hash
     */
    public static function inspectJournal(string $journalPath, ?string $hmacSecret = null, bool $retainEvents = false): array
    {
        if (!file_exists($journalPath)) {
            return [
                'exists' => false,
                'valid' => false,
                'error' => "Journal file does not exist: {$journalPath}",
                'error_type' => 'missing_file',
                'line' => 0,
                'events_count' => 0,
                'last_seq' => 0,
                'last_hash' => null,
                'events' => [],
            ];
        }

        $handle = @fopen($journalPath, 'rb');
        if ($handle === false) {
            return [
                'exists' => true,
                'valid' => false,
                'error' => "Failed to open journal for reading: {$journalPath}",
                'error_type' => 'unreadable',
                'line' => 0,
                'events_count' => 0,
                'last_seq' => 0,
                'last_hash' => null,
                'events' => [],
            ];
        }

        $events = [];
        $eventsCount = 0;
        $expectedSeq = 1;
        $expectedPrevHash = '0000000000000000000000000000000000000000000000000000000000000000';
        $lineNum = 0;

        try {
            while (($line = fgets($handle, 65536)) !== false) {
                $lineNum++;
                $trimmed = trim($line);
                if ($trimmed === '') {
                    continue;
                }

                $record = json_decode($trimmed, true);
                if (!is_array($record) || !isset($record['seq'], $record['action'], $record['prev_hash'], $record['hmac'], $record['payload'])) {
                    return [
                        'exists' => true,
                        'valid' => false,
                        'error' => "Corrupted or incomplete journal entry at line {$lineNum}",
                        'error_type' => 'corrupt_json',
                        'line' => $lineNum,
                        'events_count' => $eventsCount,
                        'last_seq' => $expectedSeq - 1,
                        'last_hash' => $expectedPrevHash,
                        'events' => $events,
                    ];
                }

                if ($record['seq'] !== $expectedSeq) {
                    return [
                        'exists' => true,
                        'valid' => false,
                        'error' => "Journal sequence gap at line {$lineNum}: expected {$expectedSeq}, found {$record['seq']}",
                        'error_type' => 'sequence_gap',
                        'line' => $lineNum,
                        'events_count' => $eventsCount,
                        'last_seq' => $expectedSeq - 1,
                        'last_hash' => $expectedPrevHash,
                        'events' => $events,
                    ];
                }

                if ($record['prev_hash'] !== $expectedPrevHash) {
                    return [
                        'exists' => true,
                        'valid' => false,
                        'error' => "Journal hash chain violation at line {$lineNum}: expected {$expectedPrevHash}, found {$record['prev_hash']}",
                        'error_type' => 'hash_chain_violation',
                        'line' => $lineNum,
                        'events_count' => $eventsCount,
                        'last_seq' => $expectedSeq - 1,
                        'last_hash' => $expectedPrevHash,
                        'events' => $events,
                    ];
                }

                if ($hmacSecret !== null) {
                    $hmacToCheck = $record['hmac'];
                    $unsignedRecord = $record;
                    unset($unsignedRecord['hmac']);
                    $canonicalJson = json_encode($unsignedRecord, JSON_UNESCAPED_SLASHES);
                    $expectedHmac = hash_hmac('sha256', $canonicalJson, $hmacSecret);

                    if (!hash_equals($expectedHmac, $hmacToCheck)) {
                        return [
                            'exists' => true,
                            'valid' => false,
                            'error' => "Journal HMAC integrity mismatch at line {$lineNum} for seq {$record['seq']}",
                            'error_type' => 'hmac_mismatch',
                            'line' => $lineNum,
                            'events_count' => $eventsCount,
                            'last_seq' => $expectedSeq - 1,
                            'last_hash' => $expectedPrevHash,
                            'events' => $events,
                        ];
                    }
                }

                if ($retainEvents) {
                    $events[] = $record;
                }
                $eventsCount++;
                $expectedPrevHash = $record['hmac'];
                $expectedSeq++;
            }
        } finally {
            fclose($handle);
        }

        return [
            'exists' => true,
            'valid' => true,
            'error' => null,
            'error_type' => null,
            'line' => $lineNum,
            'events_count' => $eventsCount,
            'last_seq' => $eventsCount,
            'last_hash' => $expectedPrevHash,
            'events' => $events,
        ];
    }

    public function close(): void
    {
        if ($this->handle !== null) {
            @fclose($this->handle);
            $this->handle = null;
        }
    }

    public function __destruct()
    {
        $this->close();
    }
}
