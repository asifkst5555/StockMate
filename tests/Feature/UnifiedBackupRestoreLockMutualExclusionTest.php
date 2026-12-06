<?php

namespace Tests\Feature;

use App\Models\MultiTenant;
use App\Models\Role;
use App\Models\Store;
use App\Models\StoreBackup;
use App\Models\SystemBackup;
use App\Models\User;
use App\Services\RestoreOperationalGuard;
use App\Services\RestoreWriterLock;
use App\Services\StoreBackupService;
use App\Services\StoreRestoreService;
use App\Services\SystemBackupService;
use App\Services\SystemRestoreService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class UnifiedBackupRestoreLockMutualExclusionTest extends TestCase
{
    use DatabaseTransactions;

    protected User $superAdmin;
    protected User $storeAdmin;
    protected Store $store;
    protected string $tenantId;
    protected string $testLockPath;
    protected RestoreWriterLock $lock;
    protected string $testKey;

    protected function setUp(): void
    {
        parent::setUp();

        $this->testLockPath = storage_path('app/private/locks/test_unified_mutual_exclusion.lock');
        $this->testKey = str_repeat('u', 32);

        if (File::exists($this->testLockPath)) {
            File::delete($this->testLockPath);
        }

        $this->lock = new RestoreWriterLock($this->testLockPath);

        // Create Super Admin
        $sadminRole = Role::firstOrCreate(['name' => Role::SUPER_ADMIN], ['display_name' => 'Super Admin']);
        $this->superAdmin = User::firstOrCreate(
            ['email' => 'sadmin_unified_lock@example.com'],
            [
                'first_name' => 'Super',
                'last_name' => 'Admin',
                'password' => bcrypt('password123'),
                'status' => 1,
            ]
        );
        if (!$this->superAdmin->hasRole(Role::SUPER_ADMIN)) {
            $this->superAdmin->roles()->attach($sadminRole->id);
        }

        // Setup Tenant and Store
        $this->tenantId = 'tenant_unified_' . uniqid();
        MultiTenant::create(['id' => $this->tenantId, 'store_id' => 'su_' . uniqid()]);

        $adminRole = Role::firstOrCreate(['name' => Role::ADMIN], ['display_name' => 'Admin']);
        $this->storeAdmin = User::create([
            'first_name' => 'Store',
            'last_name' => 'Admin',
            'email' => 'admin_unified_' . uniqid() . '@stockmate.test',
            'password' => bcrypt('password123'),
            'email_verified_at' => now(),
            'tenant_id' => $this->tenantId,
            'status' => 1,
        ]);
        $this->storeAdmin->assignRole(Role::ADMIN);

        $this->store = Store::create([
            'name' => 'Unified Store',
            'tenant_id' => $this->tenantId,
            'user_id' => $this->storeAdmin->id,
            'status' => 1,
        ]);
    }

    protected function tearDown(): void
    {
        if (File::exists($this->testLockPath)) {
            File::delete($this->testLockPath);
        }
        parent::tearDown();
    }

    // ==========================================
    // 1. System Backup Blocks Store Backup
    // ==========================================
    public function test_system_backup_blocks_store_backup(): void
    {
        $sysLock = new RestoreWriterLock($this->testLockPath);
        $this->assertTrue($sysLock->acquire('sys_bkp_001', RestoreWriterLock::TYPE_BACKUP));

        $storeBackupService = new StoreBackupService(new RestoreWriterLock($this->testLockPath));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Store backup conflict: Another backup or restore operation is currently holding the system lock.');

        try {
            $storeBackupService->createBackup($this->store, $this->storeAdmin);
        } finally {
            $sysLock->release();
        }
    }

    // ==========================================
    // 2. System Backup Blocks Store Restore
    // ==========================================
    public function test_system_backup_blocks_store_restore(): void
    {
        $sysLock = new RestoreWriterLock($this->testLockPath);
        $this->assertTrue($sysLock->acquire('sys_bkp_002', RestoreWriterLock::TYPE_BACKUP));

        $storeRestoreService = new StoreRestoreService(
            new StoreBackupService(new RestoreWriterLock($this->testLockPath)),
            new RestoreWriterLock($this->testLockPath)
        );

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Store restore conflict: Another backup or restore operation is currently holding the system lock.');

        try {
            $storeRestoreService->executeRestore('/tmp/fake.zip', $this->store, $this->storeAdmin);
        } finally {
            $sysLock->release();
        }
    }

    // ==========================================
    // 3. System Restore Blocks Store Backup
    // ==========================================
    public function test_system_restore_blocks_store_backup(): void
    {
        $sysLock = new RestoreWriterLock($this->testLockPath);
        $this->assertTrue($sysLock->acquire('sys_rst_003', RestoreWriterLock::TYPE_RESTORE));

        $storeBackupService = new StoreBackupService(new RestoreWriterLock($this->testLockPath));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Store backup conflict: Another backup or restore operation is currently holding the system lock.');

        try {
            $storeBackupService->createBackup($this->store, $this->storeAdmin);
        } finally {
            $sysLock->release();
        }
    }

    // ==========================================
    // 4. System Restore Blocks Store Restore
    // ==========================================
    public function test_system_restore_blocks_store_restore(): void
    {
        $sysLock = new RestoreWriterLock($this->testLockPath);
        $this->assertTrue($sysLock->acquire('sys_rst_004', RestoreWriterLock::TYPE_RESTORE));

        $storeRestoreService = new StoreRestoreService(
            new StoreBackupService(new RestoreWriterLock($this->testLockPath)),
            new RestoreWriterLock($this->testLockPath)
        );

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Store restore conflict: Another backup or restore operation is currently holding the system lock.');

        try {
            $storeRestoreService->executeRestore('/tmp/fake.zip', $this->store, $this->storeAdmin);
        } finally {
            $sysLock->release();
        }
    }

    // ==========================================
    // 5. Store Backup Blocks System Backup
    // ==========================================
    public function test_store_backup_blocks_system_backup(): void
    {
        $storeLock = new RestoreWriterLock($this->testLockPath);
        $this->assertTrue($storeLock->acquire('store_bkp_005', RestoreWriterLock::TYPE_BACKUP));

        $sysBackupService = new SystemBackupService(new RestoreWriterLock($this->testLockPath));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('System backup conflict: Another backup or restore operation is currently active.');

        try {
            $sysBackupService->createBackup($this->superAdmin, $this->testKey);
        } finally {
            $storeLock->release();
        }
    }

    // ==========================================
    // 6. Store Backup Blocks System Restore
    // ==========================================
    public function test_store_backup_blocks_system_restore(): void
    {
        $storeLock = new RestoreWriterLock($this->testLockPath);
        $this->assertTrue($storeLock->acquire('store_bkp_006', RestoreWriterLock::TYPE_BACKUP));

        $sysRestoreService = new SystemRestoreService(null, null, null, null, new RestoreWriterLock($this->testLockPath));

        $fakeBackup = new SystemBackup([
            'backup_uid' => 'fake_uid_006',
            'filename' => 'fake.smb',
            'disk' => 'local',
            'file_path' => 'backups/system/fake.smb',
            'status' => SystemBackup::STATUS_COMPLETED,
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Restore conflict: Another restore operation is currently holding the system restore lock.');

        try {
            $sysRestoreService->restore($fakeBackup, $this->testKey, $this->superAdmin, ['skip_snapshot' => true]);
        } finally {
            $storeLock->release();
        }
    }

    // ==========================================
    // 7. Store Restore Blocks System Backup
    // ==========================================
    public function test_store_restore_blocks_system_backup(): void
    {
        $storeLock = new RestoreWriterLock($this->testLockPath);
        $this->assertTrue($storeLock->acquire('store_rst_007', RestoreWriterLock::TYPE_RESTORE));

        $sysBackupService = new SystemBackupService(new RestoreWriterLock($this->testLockPath));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('System backup conflict: Another backup or restore operation is currently active.');

        try {
            $sysBackupService->createBackup($this->superAdmin, $this->testKey);
        } finally {
            $storeLock->release();
        }
    }

    // ==========================================
    // 8. Store Restore Blocks System Restore
    // ==========================================
    public function test_store_restore_blocks_system_restore(): void
    {
        $storeLock = new RestoreWriterLock($this->testLockPath);
        $this->assertTrue($storeLock->acquire('store_rst_008', RestoreWriterLock::TYPE_RESTORE));

        $sysRestoreService = new SystemRestoreService(null, null, null, null, new RestoreWriterLock($this->testLockPath));

        $fakeBackup = new SystemBackup([
            'backup_uid' => 'fake_uid_008',
            'filename' => 'fake.smb',
            'disk' => 'local',
            'file_path' => 'backups/system/fake.smb',
            'status' => SystemBackup::STATUS_COMPLETED,
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Restore conflict: Another restore operation is currently holding the system restore lock.');

        try {
            $sysRestoreService->restore($fakeBackup, $this->testKey, $this->superAdmin, ['skip_snapshot' => true]);
        } finally {
            $storeLock->release();
        }
    }

    // ==========================================
    // 9. Store Backup Blocks Another Store Backup
    // ==========================================
    public function test_store_backup_blocks_another_store_backup(): void
    {
        $lock1 = new RestoreWriterLock($this->testLockPath);
        $this->assertTrue($lock1->acquire('store_bkp_009_a', RestoreWriterLock::TYPE_BACKUP));

        $storeBackupService2 = new StoreBackupService(new RestoreWriterLock($this->testLockPath));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Store backup conflict: Another backup or restore operation is currently holding the system lock.');

        try {
            $storeBackupService2->createBackup($this->store, $this->storeAdmin);
        } finally {
            $lock1->release();
        }
    }

    // ==========================================
    // 10. Store Restore Blocks Another Store Restore
    // ==========================================
    public function test_store_restore_blocks_another_store_restore(): void
    {
        $lock1 = new RestoreWriterLock($this->testLockPath);
        $this->assertTrue($lock1->acquire('store_rst_010_a', RestoreWriterLock::TYPE_RESTORE));

        $storeRestoreService2 = new StoreRestoreService(
            new StoreBackupService(new RestoreWriterLock($this->testLockPath)),
            new RestoreWriterLock($this->testLockPath)
        );

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Store restore conflict: Another backup or restore operation is currently holding the system lock.');

        try {
            $storeRestoreService2->executeRestore('/tmp/fake.zip', $this->store, $this->storeAdmin);
        } finally {
            $lock1->release();
        }
    }

    // ==========================================
    // 11. Store Backup Blocks Store Restore
    // ==========================================
    public function test_store_backup_blocks_store_restore(): void
    {
        $lock1 = new RestoreWriterLock($this->testLockPath);
        $this->assertTrue($lock1->acquire('store_bkp_011', RestoreWriterLock::TYPE_BACKUP));

        $storeRestoreService = new StoreRestoreService(
            new StoreBackupService(new RestoreWriterLock($this->testLockPath)),
            new RestoreWriterLock($this->testLockPath)
        );

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Store restore conflict: Another backup or restore operation is currently holding the system lock.');

        try {
            $storeRestoreService->executeRestore('/tmp/fake.zip', $this->store, $this->storeAdmin);
        } finally {
            $lock1->release();
        }
    }

    // ==========================================
    // 12. Store Restore Blocks Store Backup
    // ==========================================
    public function test_store_restore_blocks_store_backup(): void
    {
        $lock1 = new RestoreWriterLock($this->testLockPath);
        $this->assertTrue($lock1->acquire('store_rst_012', RestoreWriterLock::TYPE_RESTORE));

        $storeBackupService = new StoreBackupService(new RestoreWriterLock($this->testLockPath));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Store backup conflict: Another backup or restore operation is currently holding the system lock.');

        try {
            $storeBackupService->createBackup($this->store, $this->storeAdmin);
        } finally {
            $lock1->release();
        }
    }

    // ==========================================
    // 13. Exception-Safe Lock Release in Store Backup
    // ==========================================
    public function test_store_backup_releases_lock_on_exception(): void
    {
        $lock = new RestoreWriterLock($this->testLockPath);
        $service = new class($lock) extends StoreBackupService {
            protected function extractStoreDatabaseRecords(Store $store, array &$recordCounts): array
            {
                throw new RuntimeException("Simulated catastrophic crash during record extraction.");
            }
        };

        $this->assertFalse($lock->isAcquired());

        try {
            $service->createBackup($this->store, $this->storeAdmin);
            $this->fail("Expected simulated failure.");
        } catch (\Throwable $e) {
            $this->assertStringContainsString("Simulated catastrophic crash during record extraction.", $e->getMessage());
        }

        // Verify lock was cleanly released in finally block
        $this->assertFalse($lock->isAcquired());

        // Verify a subsequent operation can immediately acquire the lock
        $subsequentLock = new RestoreWriterLock($this->testLockPath);
        $this->assertTrue($subsequentLock->acquire('subsequent_op', RestoreWriterLock::TYPE_BACKUP));
        $subsequentLock->release();
    }

    // ==========================================
    // 13B. Exception-Safe Lock Release in Store Restore (FINDING-333-01)
    // ==========================================
    public function test_store_restore_releases_lock_on_exception(): void
    {
        $lock = new RestoreWriterLock($this->testLockPath);
        $backupService = new StoreBackupService($lock);
        
        // Create a real valid store backup first to obtain a valid archive
        $backup = $backupService->createBackup($this->store, $this->storeAdmin, 'Pre-exception backup');
        $disk = Storage::disk(config('filesystems.protected', 'local_protected'));
        $zipPath = $disk->path($backup->file_path);

        $this->assertFalse($lock->isAcquired());

        // Create StoreRestoreService with injected failure during restore lifecycle
        $restoreService = new class($backupService, $lock) extends StoreRestoreService {
            public function inspectArchive(string $zipFilePath, Store $targetStore): array
            {
                // Verify lock is already actively held by this restore operation before inspectArchive runs
                if (!$this->lock->isAcquired() || $this->lock->getLockType() !== RestoreWriterLock::TYPE_RESTORE) {
                    throw new RuntimeException("Test assertion failed: Lock was not acquired prior to inspectArchive.");
                }

                // Inject controlled catastrophic mid-restore failure
                throw new RuntimeException("Simulated catastrophic crash midway through store restore execution.");
            }
        };

        try {
            $restoreService->executeRestore($zipPath, $this->store, $this->storeAdmin);
            $this->fail("Expected simulated mid-restore failure.");
        } catch (\Throwable $e) {
            $this->assertStringContainsString("Simulated catastrophic crash midway through store restore execution.", $e->getMessage());
        }

        // Verify lock is cleanly released in finally block
        $this->assertFalse($lock->isAcquired(), "Lock remained acquired on StoreRestoreService after exception!");

        // Verify a completely separate RestoreWriterLock instance can immediately acquire the same physical lock
        $separateLock = new RestoreWriterLock($this->testLockPath);
        $this->assertTrue($separateLock->acquire('subsequent_restore_op', RestoreWriterLock::TYPE_RESTORE), "Separate lock instance failed to acquire lock after store restore exception!");
        $separateLock->release();

        // Verify the lock file inode was preserved and never unlinked/recreated
        $this->assertTrue(File::exists($this->testLockPath));
    }

    // ==========================================
    // 13B2. Deep Store Restore Failure (Mid-Database / Media Promotion Phase)
    // ==========================================
    public function test_store_restore_releases_lock_after_database_or_media_failure(): void
    {
        $lock = new RestoreWriterLock($this->testLockPath);
        $backupService = new StoreBackupService($lock);

        // 1. Create a valid test backup archive fixture
        $backup = $backupService->createBackup($this->store, $this->storeAdmin, 'Pre-deep-failure backup');
        $disk = Storage::disk(config('filesystems.protected', 'local_protected'));
        $zipPath = $disk->path($backup->file_path);

        $this->assertFalse($lock->isAcquired());
        $inodeBefore = fileinode($this->testLockPath);

        // 2. Subclass StoreRestoreService to inject a controlled failure AFTER pre-restore snapshot
        // and media staging have succeeded, right inside the database restoration loop
        $dbFailureRestoreService = new class($backupService, $lock) extends StoreRestoreService {
            public bool $stagedMediaExistsBeforeFailure = false;
            public string $observedStagingDir = '';

            public function inspectArchive(string $zipFilePath, Store $targetStore): array
            {
                // Let archive inspection succeed normally
                return parent::inspectArchive($zipFilePath, $targetStore);
            }

            public function executeRestore(
                string $zipFilePath,
                Store $targetStore,
                User $user,
                string $mode = 'safe_merge',
                ?string $ipAddress = null
            ): array {
                // Intercept and throw failure after database transaction has begun
                // We use DB::listen or override behavior
                return parent::executeRestore($zipFilePath, $targetStore, $user, $mode, $ipAddress);
            }
        };

        // Inject catastrophic database failure on DB query using a temporary DB query listener
        \Illuminate\Support\Facades\DB::listen(function ($query) use ($lock) {
            if (\Illuminate\Support\Facades\DB::transactionLevel() > 0 && str_contains(strtolower($query->sql), 'base_units')) {
                // Verify lock is actively held with TYPE_RESTORE right now
                if (!$lock->isAcquired() || $lock->getLockType() !== RestoreWriterLock::TYPE_RESTORE) {
                    throw new RuntimeException("Assertion failed: lock not held during database insertion!");
                }
                throw new \PDOException("Simulated catastrophic SQL error during table restoration");
            }
        });

        try {
            $dbFailureRestoreService->executeRestore($zipPath, $this->store, $this->storeAdmin);
            $this->fail("Expected simulated database restoration failure.");
        } catch (\Throwable $e) {
            $this->assertStringContainsString("Simulated catastrophic SQL error during table restoration", $e->getMessage());
        }

        // Verify active lock on the service instance was released in finally
        $this->assertFalse($lock->isAcquired(), "Lock was not released after database failure in StoreRestoreService!");

        // Verify a separate lock instance can immediately acquire the persistent lock
        $subsequentLock = new RestoreWriterLock($this->testLockPath);
        $this->assertTrue($subsequentLock->acquire('subsequent_after_db_failure', RestoreWriterLock::TYPE_RESTORE), "Failed to acquire lock after database restoration failure!");
        $subsequentLock->release();

        // Verify lock file inode was never unlinked or replaced
        $inodeAfter = fileinode($this->testLockPath);
        $this->assertSame($inodeBefore, $inodeAfter, "Lock file inode changed or was unlinked during failure cleanup!");
    }

    // ==========================================
    // 13B3. Store Restore Releases Lock on Media Promotion Failure
    // ==========================================
    public function test_store_restore_releases_lock_after_media_promotion_failure(): void
    {
        $lock = new RestoreWriterLock($this->testLockPath);
        $backupService = new StoreBackupService($lock);

        // 1. Create a valid test backup archive fixture
        $backup = $backupService->createBackup($this->store, $this->storeAdmin, 'Pre-media-failure backup');
        $disk = Storage::disk(config('filesystems.protected', 'local_protected'));
        $zipPath = $disk->path($backup->file_path);

        // 2. Inject an allowed media file into the backup ZIP archive and register it in manifest.json
        $mediaContent = 'fake image binary content for promotion test';
        $mediaRelPath = 'media/brand_image/symlink_test.png';
        $mediaHash = hash('sha256', $mediaContent);

        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($zipPath) === true);
        $manifest = json_decode($zip->getFromName('manifest.json'), true);
        $manifest['files'][$mediaRelPath] = $mediaHash;
        $manifest['media_files'] = ($manifest['media_files'] ?? 0) + 1;
        $zip->addFromString('manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        $zip->addFromString($mediaRelPath, $mediaContent);
        $zip->close();

        $inodeBefore = fileinode($this->testLockPath);

        // 3. Create destination symlink to trigger SEC-05 during media promotion phase (after DB commit)
        $destDir = public_path('uploads/brand_image');
        File::ensureDirectoryExists($destDir);
        $symlinkPath = "{$destDir}/symlink_test.png";
        if (File::exists($symlinkPath) || is_link($symlinkPath)) {
            unlink($symlinkPath);
        }
        symlink('/etc/passwd', $symlinkPath);

        $storeRestoreService = new StoreRestoreService($backupService, $lock);

        try {
            $storeRestoreService->executeRestore($zipPath, $this->store, $this->storeAdmin);
            $this->fail("Expected media promotion security exception.");
        } catch (\Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException $e) {
            $this->assertStringContainsString("Destination path escape detected: symlink", $e->getMessage());
        } finally {
            if (is_link($symlinkPath)) {
                unlink($symlinkPath);
            }
        }

        // 4. Verify lock was cleanly released in finally block
        $this->assertFalse($lock->isAcquired(), "Lock was not released after media promotion failure in StoreRestoreService!");

        // 5. Verify another lock instance can immediately acquire the persistent lock
        $subsequentLock = new RestoreWriterLock($this->testLockPath);
        $this->assertTrue($subsequentLock->acquire('subsequent_after_media_failure', RestoreWriterLock::TYPE_RESTORE), "Failed to acquire lock after media promotion failure!");
        $subsequentLock->release();

        // 6. Verify lock file inode was never unlinked or replaced
        $inodeAfter = fileinode($this->testLockPath);
        $this->assertSame($inodeBefore, $inodeAfter, "Lock file inode changed or was unlinked during media failure cleanup!");
    }

    // ==========================================
    // 13C. Quiescence Race Condition Mutual Exclusion (FINDING-333-02)
    // ==========================================
    public function test_quiescence_race_condition_prevented_by_shared_lock(): void
    {
        // Simulate race condition scenario:
        // 1. Store operation checks quiescence while system is IDLE
        // 2. Before store operation acquires lock, Quiescence process acquires RestoreWriterLock
        // 3. Store operation attempts to acquire lock -> MUST fail immediately without writing

        $lockA = new RestoreWriterLock($this->testLockPath);
        $lockB = new RestoreWriterLock($this->testLockPath);

        // Quiescence acquires the lock first
        $this->assertTrue($lockA->acquire('quiesce_process_uid', RestoreWriterLock::TYPE_RESTORE));

        $storeBackupService = new StoreBackupService($lockB);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Store backup conflict: Another backup or restore operation is currently holding the system lock.');

        try {
            $storeBackupService->createBackup($this->store, $this->storeAdmin);
        } finally {
            $lockA->release();
        }
    }

    // ==========================================
    // 14. Operational Quiescence Blocks Store Operations
    // ==========================================
    public function test_store_backup_and_restore_blocked_during_all_quiescence_states(): void
    {
        $testDir = storage_path('app/private/test_quiescence_' . bin2hex(random_bytes(4)));
        $stateDir = $testDir . '/operational';
        $maintenanceFile = $testDir . '/framework_down';
        File::ensureDirectoryExists($stateDir);

        $guard = new RestoreOperationalGuard(
            new RestoreWriterLock($this->testLockPath),
            $stateDir,
            $maintenanceFile
        );

        $storeBackupService = new StoreBackupService(new RestoreWriterLock($this->testLockPath), $guard);
        $storeRestoreService = new StoreRestoreService($storeBackupService, new RestoreWriterLock($this->testLockPath), $guard);

        $activeStates = [
            RestoreOperationalGuard::STATE_QUIESCING,
            RestoreOperationalGuard::STATE_QUIESCED,
            RestoreOperationalGuard::STATE_RESUMING,
            RestoreOperationalGuard::STATE_RECOVERY_REQUIRED,
        ];

        foreach ($activeStates as $state) {
            $guard->resetToIdleForce();

            if ($state === RestoreOperationalGuard::STATE_QUIESCING) {
                $guard->transitionTo(RestoreOperationalGuard::STATE_ACTIVE, 'uid-q-test');
                $guard->transitionTo(RestoreOperationalGuard::STATE_QUIESCING, 'uid-q-test');
            } elseif ($state === RestoreOperationalGuard::STATE_QUIESCED) {
                $guard->transitionTo(RestoreOperationalGuard::STATE_ACTIVE, 'uid-q-test');
                $guard->transitionTo(RestoreOperationalGuard::STATE_QUIESCING, 'uid-q-test');
                $guard->transitionTo(RestoreOperationalGuard::STATE_QUIESCED, 'uid-q-test');
            } elseif ($state === RestoreOperationalGuard::STATE_RESUMING) {
                $guard->transitionTo(RestoreOperationalGuard::STATE_ACTIVE, 'uid-q-test');
                $guard->transitionTo(RestoreOperationalGuard::STATE_QUIESCING, 'uid-q-test');
                $guard->transitionTo(RestoreOperationalGuard::STATE_QUIESCED, 'uid-q-test');
                $guard->transitionTo(RestoreOperationalGuard::STATE_RESUMING, 'uid-q-test');
            } elseif ($state === RestoreOperationalGuard::STATE_RECOVERY_REQUIRED) {
                $guard->transitionTo(RestoreOperationalGuard::STATE_ACTIVE, 'uid-q-test');
                $guard->transitionTo(RestoreOperationalGuard::STATE_QUIESCING, 'uid-q-test');
                $guard->transitionTo(RestoreOperationalGuard::STATE_QUIESCED, 'uid-q-test');
                $guard->transitionTo(RestoreOperationalGuard::STATE_RESUMING, 'uid-q-test');
                $guard->transitionTo(RestoreOperationalGuard::STATE_RECOVERY_REQUIRED, 'uid-q-test');
            }

            // Test Store Backup is blocked
            $backupBlocked = false;
            try {
                $storeBackupService->createBackup($this->store, $this->storeAdmin);
            } catch (RuntimeException $e) {
                $backupBlocked = str_contains($e->getMessage(), 'Operational quiescence active');
            }
            $this->assertTrue($backupBlocked, "Store backup failed to be blocked in state: {$state}");

            // Test Store Restore is blocked
            $restoreBlocked = false;
            try {
                $storeRestoreService->executeRestore('/tmp/fake.zip', $this->store, $this->storeAdmin);
            } catch (RuntimeException $e) {
                $restoreBlocked = str_contains($e->getMessage(), 'Operational quiescence active');
            }
            $this->assertTrue($restoreBlocked, "Store restore failed to be blocked in state: {$state}");
        }

        $guard->resetToIdleForce();
        File::deleteDirectory($testDir);
    }

    // ==========================================
    // 15. Controller Returns HTTP 423 on Conflict
    // ==========================================
    public function test_controller_returns_423_locked_on_conflict(): void
    {
        $activeLock = app(RestoreWriterLock::class);
        $this->assertTrue($activeLock->acquire('active_conflict_uid', RestoreWriterLock::TYPE_BACKUP));

        try {
            $controller = app(\App\Http\Controllers\API\StoreBackupController::class);

            // 1. Test backup creation conflict returns 423
            auth()->login($this->storeAdmin);
            session(['active_store' => $this->store->id]);

            $reqBackup = \Illuminate\Http\Request::create('/api/store-backups', 'POST', ['note' => 'Conflict test']);
            $reqBackup->setUserResolver(fn() => $this->storeAdmin);

            $resBackup = $controller->store($reqBackup);
            $this->assertSame(423, $resBackup->getStatusCode());
            $dataBackup = json_decode($resBackup->getContent(), true);
            $this->assertFalse($dataBackup['success']);
            $this->assertSame('System backup or restore is currently in progress. Please retry shortly.', $dataBackup['message']);

            // 2. Test restore conflict returns 423
            $uploadedFile = \Illuminate\Http\UploadedFile::fake()->create('test.zip', 100);
            $reqRestore = \Illuminate\Http\Request::create('/api/store-backups/restore', 'POST', [
                'confirmed' => true,
                'mode' => 'safe_merge',
            ], [], ['file' => $uploadedFile]);
            $reqRestore->setUserResolver(fn() => $this->storeAdmin);

            $resRestore = $controller->restore($reqRestore);
            $this->assertSame(423, $resRestore->getStatusCode());
            $dataRestore = json_decode($resRestore->getContent(), true);
            $this->assertFalse($dataRestore['success']);
            $this->assertSame('System backup or restore is currently in progress. Please retry shortly.', $dataRestore['message']);
        } finally {
            $activeLock->release();
        }
    }
}
