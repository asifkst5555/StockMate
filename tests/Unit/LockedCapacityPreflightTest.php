<?php

namespace Tests\Unit;

use App\Exceptions\FilesystemCapacityException;
use App\Models\Store;
use App\Models\SystemBackup;
use App\Models\User;
use App\Services\FilesystemCapacityService;
use App\Services\RestoreWriterLock;
use App\Services\StoreBackupService;
use App\Services\StoreRestoreService;
use App\Services\SystemBackupService;
use App\Services\SystemRestorePreflightService;
use App\Services\SystemRestoreService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

class LockedCapacityPreflightTest extends TestCase
{
    protected string $testLockPath;
    protected RestoreWriterLock $lock;

    protected function setUp(): void
    {
        // Safe lifecycle order: parent::setUp() creates application and passes TestDatabaseGuard
        parent::setUp();

        $this->testLockPath = storage_path('app/private/locks/test_locked_capacity_' . bin2hex(random_bytes(4)) . '.lock');
        File::ensureDirectoryExists(dirname($this->testLockPath));
        $this->lock = new RestoreWriterLock($this->testLockPath);
    }

    protected function tearDown(): void
    {
        if ($this->lock->isAcquired()) {
            $this->lock->release();
        }
        if (File::exists($this->testLockPath)) {
            @unlink($this->testLockPath);
        }
        parent::tearDown();
    }

    /**
     * Helper to create a valid minimal Store backup ZIP archive for testing.
     */
    protected function createValidStoreBackupArchive(string $zipPath, Store $store): void
    {
        File::ensureDirectoryExists(dirname($zipPath));
        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException("Cannot create test zip archive: {$zipPath}");
        }

        $dummyData = json_encode(['store' => [['id' => $store->id, 'name' => $store->name]]]);
        $dataEntry = 'data/stores.json';
        $zip->addFromString($dataEntry, $dummyData);

        $manifest = [
            'backup_uid' => 'bkp_test_fixture_' . bin2hex(random_bytes(4)),
            'app_name' => 'StockMate',
            'created_at' => now()->toIso8601String(),
            'store' => [
                'id' => $store->id,
                'name' => $store->name,
                'tenant_id' => $store->tenant_id,
            ],
            'files' => [
                $dataEntry => hash('sha256', $dummyData),
            ],
            'media_counts' => [],
        ];

        $zip->addFromString('manifest.json', json_encode($manifest, JSON_PRETTY_PRINT));
        $zip->close();
    }

    // ==========================================
    // 1. SystemBackupService: Locked Capacity Verification & Clean Lock Release
    // ==========================================
    public function test_system_backup_verifies_capacity_under_lock_and_releases_lock_on_failure(): void
    {
        $mockCapacity = $this->createMock(FilesystemCapacityService::class);
        $callCount = 0;

        $mockCapacity->expects($this->atLeast(2))
            ->method('assertCapacity')
            ->willReturnCallback(function () use (&$callCount) {
                $callCount++;
                if ($callCount === 1) {
                    // Pre-lock check succeeds
                    return ['valid' => true, 'failures' => [], 'destinations' => []];
                }
                // Post-lock check: Assert that the lock IS actively held!
                $this->assertTrue($this->lock->isAcquired(), 'Exclusive lock MUST be actively held during post-lock capacity validation.');
                $this->assertSame(RestoreWriterLock::TYPE_BACKUP, $this->lock->getLockType(), 'Lock type must be TYPE_BACKUP.');
                throw new FilesystemCapacityException(
                    "Post-lock storage capacity exhausted during system backup",
                    ['Storage volume full under exclusive lock']
                );
            });

        $service = new SystemBackupService($this->lock, $mockCapacity);
        $user = new User(['id' => 1, 'email' => 'sadmin@test.com']);

        $this->expectException(FilesystemCapacityException::class);
        $this->expectExceptionMessage('Post-lock storage capacity exhausted during system backup');

        try {
            $service->createBackup($user, 'test-encryption-key-32-chars-long!');
        } finally {
            // Verify lock was cleanly released in finally
            $this->assertFalse($this->lock->isAcquired(), 'Lock MUST be released in finally if post-lock capacity validation fails.');
        }
    }

    // ==========================================
    // 2. SystemBackupService: Exception During Record Creation Releases Lock
    // ==========================================
    public function test_system_backup_releases_lock_if_exception_occurs_after_lock_acquisition(): void
    {
        $mockCapacity = $this->createMock(FilesystemCapacityService::class);
        // Capacity check succeeds both before and after lock
        $mockCapacity->method('assertCapacity')
            ->willReturn(['valid' => true, 'failures' => [], 'destinations' => []]);

        $service = new SystemBackupService($this->lock, $mockCapacity);
        $user = new User(['id' => 1, 'email' => 'sadmin@test.com']);

        // When SystemBackup::create runs on unmigrated SQLite :memory:, QueryException is thrown
        $this->expectException(QueryException::class);

        try {
            $service->createBackup($user, 'test-encryption-key-32-chars-long!');
        } finally {
            $this->assertFalse($this->lock->isAcquired(), 'Lock MUST be released in finally even if an exception occurs during backup record creation.');
        }
    }

    // ==========================================
    // 3. StoreBackupService: Locked Capacity Verification & Clean Lock Release
    // ==========================================
    public function test_store_backup_verifies_capacity_under_lock_and_releases_lock_on_failure(): void
    {
        $mockCapacity = $this->createMock(FilesystemCapacityService::class);
        $callCount = 0;

        $mockCapacity->expects($this->atLeast(2))
            ->method('assertCapacity')
            ->willReturnCallback(function () use (&$callCount) {
                $callCount++;
                if ($callCount === 1) {
                    // Pre-lock check passes
                    return ['valid' => true, 'failures' => [], 'destinations' => []];
                }
                // Post-lock check: Assert that the lock IS actively held!
                $this->assertTrue($this->lock->isAcquired(), 'Exclusive lock MUST be actively held during StoreBackup post-lock capacity validation.');
                $this->assertSame(RestoreWriterLock::TYPE_BACKUP, $this->lock->getLockType());
                throw new FilesystemCapacityException(
                    "Store backup capacity validation failed under exclusive lock",
                    ['Staging directory full under lock']
                );
            });

        $storeBackupService = new StoreBackupService($this->lock, null, $mockCapacity);

        $store = new Store([
            'id' => 999,
            'name' => 'Capacity Store',
            'tenant_id' => 'tenant_test_999',
        ]);
        $user = new User(['id' => 2, 'email' => 'admin@test.com']);

        $this->expectException(FilesystemCapacityException::class);
        $this->expectExceptionMessage('Store backup capacity validation failed under exclusive lock');

        try {
            $storeBackupService->createBackup($store, $user);
        } finally {
            $this->assertFalse($this->lock->isAcquired(), 'Store backup lock MUST be released in finally after capacity failure.');
        }
    }

    // ==========================================
    // 4. StoreRestoreService: Valid Fixture Reaches Locked Capacity Check
    // ==========================================
    public function test_store_restore_with_valid_fixture_reaches_locked_capacity_and_releases_lock(): void
    {
        $store = new Store([
            'id' => 888,
            'name' => 'Restore Store',
            'tenant_id' => 'tenant_restore_888',
        ]);
        $user = new User(['id' => 3, 'email' => 'admin_rst@test.com']);

        $zipPath = storage_path('app/private/temp_test_valid_fixture_' . bin2hex(random_bytes(4)) . '.zip');
        $this->createValidStoreBackupArchive($zipPath, $store);

        $mockCapacity = $this->createMock(FilesystemCapacityService::class);
        $callCount = 0;

        $mockCapacity->expects($this->atLeast(2))
            ->method('assertCapacity')
            ->willReturnCallback(function () use (&$callCount) {
                $callCount++;
                if ($callCount === 1) {
                    // Pre-lock check passes
                    return ['valid' => true, 'failures' => [], 'destinations' => []];
                }
                // Post-lock check: Assert lock is held by TYPE_RESTORE!
                $this->assertTrue($this->lock->isAcquired(), 'Store restore MUST hold lock during post-lock capacity validation.');
                $this->assertSame(RestoreWriterLock::TYPE_RESTORE, $this->lock->getLockType());
                throw new FilesystemCapacityException(
                    "Store restore post-lock capacity check failed",
                    ['Destination uploads disk full']
                );
            });

        $storeBackupService = new StoreBackupService($this->lock, null, $mockCapacity);
        $storeRestoreService = new StoreRestoreService($storeBackupService, $this->lock, null, $mockCapacity);

        $this->expectException(FilesystemCapacityException::class);
        $this->expectExceptionMessage('Store restore post-lock capacity check failed');

        try {
            $storeRestoreService->executeRestore($zipPath, $store, $user);
        } finally {
            if (File::exists($zipPath)) {
                @unlink($zipPath);
            }
            $this->assertFalse($this->lock->isAcquired(), 'Store restore lock MUST be released in finally after capacity failure.');
        }
    }

    // ==========================================
    // 5. SystemRestoreService: Controlled Test Double Reaches Locked Capacity & Releases Lock
    // ==========================================
    public function test_system_restore_reaches_locked_capacity_preflight_and_releases_lock(): void
    {
        // Define temporary in-memory audit table schema for SQLite test isolation
        if (!\Illuminate\Support\Facades\Schema::hasTable('system_restore_audits')) {
            \Illuminate\Support\Facades\Schema::create('system_restore_audits', function ($table) {
                $table->id();
                $table->string('restore_uid', 64)->nullable();
                $table->string('backup_uid', 64)->nullable();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('source_filename', 255)->nullable();
                $table->json('tables_restored')->nullable();
                $table->unsignedInteger('media_files_restored')->default(0);
                $table->string('pre_restore_snapshot_path', 255)->nullable();
                $table->string('status', 32)->default('started');
                $table->text('failure_reason')->nullable();
                $table->string('ip_address', 45)->nullable();
                $table->text('user_agent')->nullable();
                $table->timestamps();
            });
        }

        $mockPreflight = $this->createMock(SystemRestorePreflightService::class);
        $mockPreflight->expects($this->once())
            ->method('runPreflight')
            ->willReturnCallback(function () {
                // Assert lock is actively held with TYPE_RESTORE!
                $this->assertTrue($this->lock->isAcquired(), 'System restore MUST hold exclusive lock during preflight capacity validation.');
                $this->assertSame(RestoreWriterLock::TYPE_RESTORE, $this->lock->getLockType());
                throw new RuntimeException("Insufficient free disk space for recovery snapshot. Required: 1000000 bytes, Available: 0 bytes.");
            });

        $systemRestoreService = new SystemRestoreService(null, $mockPreflight, null, null, $this->lock);

        $backupModel = new SystemBackup([
            'id' => 777,
            'backup_uid' => 'bkp_test_777',
            'filename' => 'system_backup_test.smb',
            'file_path' => 'backups/system/system_backup_test.smb',
            'disk' => 'local',
        ]);
        $user = new User(['id' => 1, 'email' => 'sadmin@test.com']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Insufficient free disk space for recovery snapshot');

        try {
            $systemRestoreService->restore($backupModel, 'dummy-key-32-characters-required!', $user);
        } finally {
            $this->assertFalse($this->lock->isAcquired(), 'System restore lock MUST be released in finally after preflight capacity failure.');
        }
    }
}
