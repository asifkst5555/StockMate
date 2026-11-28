<?php

namespace App\Services;

use RuntimeException;

class RestoreWriterLock
{
    public const TYPE_RESTORE = 'restore';
    public const TYPE_BACKUP = 'backup';

    protected ?string $lockFilePath = null;
    /** @var resource|null */
    protected $handle = null;
    protected bool $isAcquired = false;
    protected ?string $ownerUid = null;
    protected string $lockType = self::TYPE_RESTORE;

    public function __construct(?string $lockFilePath = null)
    {
        $this->lockFilePath = $lockFilePath ?? storage_path('app/private/locks/system_restore.lock');
    }

    /**
     * Acquire exclusive non-blocking advisory lock using persistent-descriptor flock.
     * Never deletes or unlinks the lock file.
     *
     * @param string $ownerUid UUID or UID identifying the current operation
     * @param string $type Lock type (TYPE_RESTORE or TYPE_BACKUP)
     * @return bool True if acquired, false if held by another process
     */
    public function acquire(string $ownerUid, string $type = self::TYPE_RESTORE): bool
    {
        if ($this->isAcquired) {
            if ($this->ownerUid === $ownerUid) {
                return true;
            }
            throw new RuntimeException("RestoreWriterLock is already held by {$this->ownerUid} in this process.");
        }

        $dir = dirname($this->lockFilePath);
        if (!is_dir($dir)) {
            if (!mkdir($dir, 0750, true) && !is_dir($dir)) {
                throw new RuntimeException("Failed to create lock directory: {$dir}");
            }
        }

        $handle = @fopen($this->lockFilePath, 'c+');
        if ($handle === false) {
            throw new RuntimeException("Failed to open lock file: {$this->lockFilePath}");
        }

        if (!flock($handle, LOCK_EX | LOCK_NB)) {
            fclose($handle);
            return false;
        }

        // Successfully acquired lock on persistent inode
        $this->handle = $handle;
        $this->isAcquired = true;
        $this->ownerUid = $ownerUid;
        $this->lockType = $type;

        // Record metadata into lock file without unlinking
        @ftruncate($this->handle, 0);
        @rewind($this->handle);
        $payload = json_encode([
            'owner_uid' => $ownerUid,
            'type' => $type,
            'pid' => getmypid(),
            'acquired_at' => microtime(true),
        ], JSON_UNESCAPED_SLASHES);
        @fwrite($this->handle, $payload);
        @fflush($this->handle);

        return true;
    }

    /**
     * Release exclusive lock without unlinking or renaming the file inode.
     */
    public function release(): void
    {
        if (!$this->isAcquired || $this->handle === null) {
            return;
        }

        try {
            @ftruncate($this->handle, 0);
            @rewind($this->handle);
            @fwrite($this->handle, json_encode([
                'released_uid' => $this->ownerUid,
                'released_type' => $this->lockType,
                'released_at' => microtime(true),
            ], JSON_UNESCAPED_SLASHES));
            @fflush($this->handle);
            @flock($this->handle, LOCK_UN);
        } finally {
            @fclose($this->handle);
            $this->handle = null;
            $this->isAcquired = false;
            $this->ownerUid = null;
            $this->lockType = self::TYPE_RESTORE;
        }
    }

    /**
     * Inspect active lock metadata from file without modifying inode.
     */
    public function getActiveLockMetadata(): ?array
    {
        if (!file_exists($this->lockFilePath)) {
            return null;
        }

        $content = @file_get_contents($this->lockFilePath);
        if ($content === false || trim($content) === '') {
            return null;
        }

        $decoded = json_decode(trim($content), true);
        return is_array($decoded) ? $decoded : null;
    }

    public function isAcquired(): bool
    {
        return $this->isAcquired;
    }

    public function getOwnerUid(): ?string
    {
        return $this->ownerUid;
    }

    public function getLockType(): string
    {
        return $this->lockType;
    }

    public function getLockFilePath(): string
    {
        return $this->lockFilePath;
    }

    public function __destruct()
    {
        if ($this->isAcquired) {
            $this->release();
        }
    }
}

