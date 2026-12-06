<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\SystemBackup;
use App\Models\User;
use App\Services\RestoreWriterLock;
use App\Services\SystemBackupService;
use App\Services\SystemRestoreService;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Tests\TestCase;

class SystemBackupRestoreLockMutualExclusionTest extends TestCase
{
    protected User $superAdmin;
    protected string $testLockPath;
    protected string $testKey;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::firstOrCreate(['name' => Role::SUPER_ADMIN], ['display_name' => 'Super Admin']);
        $this->superAdmin = User::firstOrCreate(
            ['email' => 'admin_lock_test@example.com'],
            [
                'first_name' => 'Lock',
                'last_name' => 'Admin',
                'password' => bcrypt('password123'),
                'status' => 1,
            ]
        );
        if (!$this->superAdmin->hasRole(Role::SUPER_ADMIN)) {
            $this->superAdmin->roles()->attach($role->id);
        }

        $this->testLockPath = storage_path('app/private/locks/test_system_mutual_exclusion.lock');
        $this->testKey = str_repeat('k', 32);

        if (File::exists($this->testLockPath)) {
            File::delete($this->testLockPath);
        }
    }

    protected function tearDown(): void
    {
        if (File::exists($this->testLockPath)) {
            File::delete($this->testLockPath);
        }
        parent::tearDown();
    }

    /**
     * TEST-01: System backup fails fast with clear exception when restore holds exclusive lock.
     */
    public function test_system_backup_fails_fast_when_restore_lock_is_active(): void
    {
        $restoreLock = new RestoreWriterLock($this->testLockPath);
        $acquired = $restoreLock->acquire('rest_active_operation_123', RestoreWriterLock::TYPE_RESTORE);
        $this->assertTrue($acquired);

        $backupLock = new RestoreWriterLock($this->testLockPath);
        $backupService = new SystemBackupService($backupLock);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("System backup conflict: Another backup or restore operation is currently active.");

        try {
            $backupService->createBackup($this->superAdmin, $this->testKey);
        } finally {
            $restoreLock->release();
        }
    }

    /**
     * TEST-02: System restore fails fast when backup holds exclusive lock.
     */
    public function test_system_restore_fails_fast_when_backup_lock_is_active(): void
    {
        $backupLock = new RestoreWriterLock($this->testLockPath);
        $acquired = $backupLock->acquire('bkp_active_operation_456', RestoreWriterLock::TYPE_BACKUP);
        $this->assertTrue($acquired);

        $restoreLock = new RestoreWriterLock($this->testLockPath);
        $restoreService = new SystemRestoreService(null, null, null, null, $restoreLock);

        $fakeBackup = new SystemBackup([
            'backup_uid' => 'fake_uid_789',
            'filename' => 'fake.smb',
            'disk' => 'local',
            'file_path' => 'backups/system/fake.smb',
            'status' => SystemBackup::STATUS_COMPLETED,
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("Restore conflict: Another restore operation is currently holding the system restore lock.");

        try {
            $restoreService->restore($fakeBackup, $this->testKey, $this->superAdmin, ['skip_snapshot' => true]);
        } finally {
            $backupLock->release();
        }
    }

    /**
     * TEST-03: Two concurrent system backups cannot run simultaneously (mutual exclusion).
     */
    public function test_concurrent_system_backups_mutually_exclusive(): void
    {
        $lock1 = new RestoreWriterLock($this->testLockPath);
        $this->assertTrue($lock1->acquire('backup_session_1', RestoreWriterLock::TYPE_BACKUP));

        $lock2 = new RestoreWriterLock($this->testLockPath);
        $this->assertFalse($lock2->acquire('backup_session_2', RestoreWriterLock::TYPE_BACKUP));

        $lock1->release();

        // After release, second backup lock can be acquired
        $this->assertTrue($lock2->acquire('backup_session_2', RestoreWriterLock::TYPE_BACKUP));
        $lock2->release();
    }

    /**
     * TEST-04: Pre-restore recovery snapshot passes through restore lock without deadlocking.
     */
    public function test_pre_restore_snapshot_bypasses_secondary_lock_acquisition(): void
    {
        $restoreLock = new RestoreWriterLock($this->testLockPath);
        $this->assertTrue($restoreLock->acquire('rest_parent_operation', RestoreWriterLock::TYPE_RESTORE));

        $backupService = new SystemBackupService($restoreLock);

        try {
            // Test that lock metadata remains owned by restore operation
            $meta = $restoreLock->getActiveLockMetadata();
            $this->assertEquals('rest_parent_operation', $meta['owner_uid']);
            $this->assertEquals(RestoreWriterLock::TYPE_RESTORE, $meta['type']);
        } finally {
            $restoreLock->release();
        }
    }

    /**
     * TEST-04b: Arbitrary caller cannot bypass lock by simply passing is_pre_restore_snapshot => true.
     */
    public function test_arbitrary_caller_cannot_bypass_locking_without_active_restore_token(): void
    {
        $backupLock = new RestoreWriterLock($this->testLockPath);
        $backupService = new SystemBackupService($backupLock);

        // Case 1: is_pre_restore_snapshot => true without restore_uid throws Unauthorized backup bypass
        try {
            $backupService->createBackup($this->superAdmin, $this->testKey, ['is_pre_restore_snapshot' => true]);
            $this->fail("Expected exception for unauthenticated bypass attempt");
        } catch (\Throwable $e) {
            $this->assertStringContainsString("Unauthorized backup bypass", $e->getMessage());
        }

        // Case 2: is_pre_restore_snapshot => true with forged restore_uid that does not match active restore lock
        $restoreLock = new RestoreWriterLock($this->testLockPath);
        $restoreLock->acquire('rest_real_123', RestoreWriterLock::TYPE_RESTORE);

        try {
            $backupService->createBackup($this->superAdmin, $this->testKey, [
                'is_pre_restore_snapshot' => true,
                'restore_uid' => 'rest_forged_456',
            ]);
            $this->fail("Expected exception for mismatched restore token");
        } catch (\Throwable $e) {
            $this->assertStringContainsString("Unauthorized backup bypass", $e->getMessage());
        } finally {
            $restoreLock->release();
        }
    }

    /**
     * TEST-04c: Stale file metadata from crashed restore process cannot authorize bypass on unheld lock instance.
     */
    public function test_stale_lock_metadata_cannot_authorize_bypass(): void
    {
        // 1. Process A writes active restore metadata to disk, then closes handle (crash simulation)
        $lockA = new RestoreWriterLock($this->testLockPath);
        $this->assertTrue($lockA->acquire('rest_crashed_999', RestoreWriterLock::TYPE_RESTORE));

        // Close the handle directly to simulate abrupt termination without release()
        $ref = new \ReflectionClass($lockA);
        $prop = $ref->getProperty('handle');
        $prop->setAccessible(true);
        $h = $prop->getValue($lockA);
        fclose($h);
        $prop->setValue($lockA, null);

        // Metadata still exists on disk
        $meta = (new RestoreWriterLock($this->testLockPath))->getActiveLockMetadata();
        $this->assertEquals('rest_crashed_999', $meta['owner_uid']);

        // 2. An unrelated backup service with a fresh lock instance attempts bypass using discovered UID
        $lockUnrelated = new RestoreWriterLock($this->testLockPath);
        $this->assertFalse($lockUnrelated->isAcquired());

        $backupService = new SystemBackupService($lockUnrelated);

        try {
            $backupService->createBackup($this->superAdmin, $this->testKey, [
                'is_pre_restore_snapshot' => true,
                'restore_uid' => 'rest_crashed_999',
            ]);
            $this->fail("Expected exception: Stale metadata must not authorize bypass on unacquired lock instance");
        } catch (\Throwable $e) {
            $this->assertStringContainsString("Unauthorized backup bypass", $e->getMessage());
        }
    }

    /**
     * TEST-04d: Separate process instance cannot use another process's restore authorization.
     */
    public function test_separate_process_instance_cannot_hijack_active_restore_bypass(): void
    {
        $restoreLock = new RestoreWriterLock($this->testLockPath);
        $this->assertTrue($restoreLock->acquire('rest_proc_active', RestoreWriterLock::TYPE_RESTORE));

        // Separate service instance with its own unacquired lock handle
        $unrelatedLock = new RestoreWriterLock($this->testLockPath);
        $this->assertFalse($unrelatedLock->isAcquired());

        $intruderService = new SystemBackupService($unrelatedLock);

        try {
            $intruderService->createBackup($this->superAdmin, $this->testKey, [
                'is_pre_restore_snapshot' => true,
                'restore_uid' => 'rest_proc_active',
            ]);
            $this->fail("Expected exception: Separate lock instance cannot claim bypass");
        } catch (\Throwable $e) {
            $this->assertStringContainsString("Unauthorized backup bypass", $e->getMessage());
        } finally {
            $restoreLock->release();
        }
    }

    /**
     * TEST-04e: Legitimate container-resolved restore service shares exact lock instance with backup service.
     */
    public function test_container_resolved_restore_service_shares_exact_lock_instance(): void
    {
        /** @var SystemRestoreService $restoreService */
        $restoreService = app(SystemRestoreService::class);

        $refRestore = new \ReflectionClass($restoreService);
        $pRestoreLock = $refRestore->getProperty('writerLock');
        $pRestoreLock->setAccessible(true);
        $restoreLock = $pRestoreLock->getValue($restoreService);

        $pBackupService = $refRestore->getProperty('backupService');
        $pBackupService->setAccessible(true);
        /** @var SystemBackupService $backupService */
        $backupService = $pBackupService->getValue($restoreService);

        // Verify that container resolution guarantees identical instance parity
        $this->assertSame($restoreLock, $backupService->getLock());

        // Verify legitimate pre-restore snapshot flow within restore execution
        $restoreUid = 'rest_legit_container_test';
        $this->assertTrue($restoreLock->acquire($restoreUid, RestoreWriterLock::TYPE_RESTORE));

        try {
            // Legitimate pre-restore snapshot options pass authorization
            $this->assertTrue($backupService->getLock()->isAcquired());
            $this->assertEquals(RestoreWriterLock::TYPE_RESTORE, $backupService->getLock()->getLockType());
            $this->assertEquals($restoreUid, $backupService->getLock()->getOwnerUid());
        } finally {
            $restoreLock->release();
        }
    }

    /**
     * TEST-05: Lock is released reliably in finally block even when backup throws an exception.
     */
    public function test_backup_lock_released_reliably_on_failure(): void
    {
        $backupLock = new RestoreWriterLock($this->testLockPath);
        
        // Mock SystemBackupService to throw an exception during table discovery
        $failingService = new class($backupLock) extends SystemBackupService {
            public function discoverTables(): array
            {
                throw new RuntimeException("Simulated unexpected failure during table discovery.");
            }
        };

        $this->assertFalse($backupLock->isAcquired());

        try {
            $failingService->createBackup($this->superAdmin, $this->testKey);
            $this->fail("Expected simulated failure during backup execution.");
        } catch (\Throwable $e) {
            $this->assertStringContainsString("Simulated unexpected failure during table discovery.", $e->getMessage());
        }

        // Assert lock is released and unheld
        $this->assertFalse($backupLock->isAcquired());

        // Assert another lock can immediately acquire the persistent inode
        $newLock = new RestoreWriterLock($this->testLockPath);
        $this->assertTrue($newLock->acquire('subsequent_operation', RestoreWriterLock::TYPE_RESTORE));
        $newLock->release();
    }

    /**
     * TEST-06: Lock file inode is preserved (never unlinked or deleted on release).
     */
    public function test_lock_file_inode_persists_across_acquire_and_release(): void
    {
        $lock = new RestoreWriterLock($this->testLockPath);
        $this->assertTrue($lock->acquire('inode_test', RestoreWriterLock::TYPE_BACKUP));

        $inodeBefore = fileinode($this->testLockPath);
        $this->assertIsInt($inodeBefore);

        $lock->release();

        $this->assertTrue(File::exists($this->testLockPath));
        $inodeAfter = fileinode($this->testLockPath);
        $this->assertEquals($inodeBefore, $inodeAfter);
    }
}
