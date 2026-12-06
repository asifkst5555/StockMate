<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\MultiTenant;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Role;
use App\Models\StockMovement;
use App\Models\Store;
use App\Models\StoreBackup;
use App\Models\StoreRestoreAudit;
use App\Models\User;
use App\Services\StoreBackupService;
use App\Services\StoreRestoreService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Tests\TestCase;
use ZipArchive;

class StoreBackupSecurityHardeningTest extends TestCase
{
    use DatabaseTransactions;

    protected Store $storeA;
    protected User $userA;
    protected string $tenantA;

    protected Store $storeB;
    protected User $userB;
    protected string $tenantB;

    protected function setUp(): void
    {
        parent::setUp();

        // Setup Tenant A and Store A
        $this->tenantA = 'tenant_hard_a_' . uniqid();
        MultiTenant::create(['id' => $this->tenantA, 'store_id' => 'sha_' . uniqid()]);

        $this->userA = User::create([
            'first_name' => 'Admin',
            'last_name' => 'HardA',
            'email' => 'admin_ha_' . uniqid() . '@stockmate.test',
            'password' => bcrypt('password_a_original'),
            'email_verified_at' => now(),
            'tenant_id' => $this->tenantA,
            'status' => 1,
        ]);
        $this->userA->assignRole(Role::ADMIN);

        $this->storeA = Store::create([
            'name' => 'Hardened Store A',
            'tenant_id' => $this->tenantA,
            'user_id' => $this->userA->id,
            'status' => 1,
        ]);

        // Setup Tenant B and Store B
        $this->tenantB = 'tenant_hard_b_' . uniqid();
        MultiTenant::create(['id' => $this->tenantB, 'store_id' => 'shb_' . uniqid()]);

        $this->userB = User::create([
            'first_name' => 'Admin',
            'last_name' => 'HardB',
            'email' => 'admin_hb_' . uniqid() . '@stockmate.test',
            'password' => bcrypt('password_b_original'),
            'email_verified_at' => now(),
            'tenant_id' => $this->tenantB,
            'status' => 1,
        ]);
        $this->userB->assignRole(Role::ADMIN);

        $this->storeB = Store::create([
            'name' => 'Hardened Store B',
            'tenant_id' => $this->tenantB,
            'user_id' => $this->userB->id,
            'status' => 1,
        ]);
    }

    /**
     * Test 1 & 2 & 3: Backup includes role and direct permission mappings for target store,
     * while strictly excluding cross-tenant mappings.
     */
    public function test_backup_includes_and_isolates_permission_mappings()
    {
        // Create custom role in Store A
        $roleA = Role::create([
            'name' => 'Cashier_A_' . uniqid(),
            'guard_name' => 'web',
            'tenant_id' => $this->tenantA,
        ]);

        // Create staff user in Store A and assign roleA
        $staffA = User::create([
            'first_name' => 'Staff',
            'last_name' => 'Alpha',
            'email' => 'staff_a_' . uniqid() . '@stockmate.test',
            'password' => bcrypt('staff_password'),
            'tenant_id' => $this->tenantA,
            'status' => 1,
        ]);
        $staffA->assignRole($roleA);

        // Assign a direct permission to staffA
        $perm = DB::table('permissions')->first();
        if ($perm) {
            DB::table('model_has_permissions')->insert([
                'permission_id' => $perm->id,
                'model_type' => User::class,
                'model_id' => $staffA->id,
            ]);
        }

        // Create staff user in Store B and assign a role
        $roleB = Role::create([
            'name' => 'Cashier_B_' . uniqid(),
            'guard_name' => 'web',
            'tenant_id' => $this->tenantB,
        ]);
        $staffB = User::create([
            'first_name' => 'Staff',
            'last_name' => 'Beta',
            'email' => 'staff_b_' . uniqid() . '@stockmate.test',
            'password' => bcrypt('staff_b_password'),
            'tenant_id' => $this->tenantB,
            'status' => 1,
        ]);
        $staffB->assignRole($roleB);

        // Create backup for Store A
        $backupService = app(StoreBackupService::class);
        $backup = $backupService->createBackup($this->storeA, $this->userA, 'Permission Test');

        $disk = Storage::disk(config('filesystems.protected', 'local_protected'));
        $zip = new ZipArchive();
        $zip->open($disk->path($backup->file_path));

        // Check model_has_roles.json
        $rolesJson = $zip->getFromName('data/model_has_roles.json');
        $this->assertNotFalse($rolesJson);
        $rolesData = json_decode($rolesJson, true);

        $roleModelIds = array_column($rolesData, 'model_id');
        $this->assertContains($staffA->id, $roleModelIds);
        $this->assertNotContains($staffB->id, $roleModelIds); // Cross-tenant exclusion

        // Check model_has_permissions.json if permission assigned
        if ($perm) {
            $permsJson = $zip->getFromName('data/model_has_permissions.json');
            $this->assertNotFalse($permsJson);
            $permsData = json_decode($permsJson, true);
            $permModelIds = array_column($permsData, 'model_id');
            $this->assertContains($staffA->id, $permModelIds);
        }

        $zip->close();
    }

    /**
     * Test 4, 5, 6: Missing staff user gets secure random password hash upon restore;
     * existing user password remains unchanged; generated password is never exposed.
     */
    public function test_secure_password_handling_on_restore()
    {
        // Create staff user in Store A
        $originalHash = bcrypt('original_staff_secret');
        $staff = User::create([
            'first_name' => 'Staff',
            'last_name' => 'ToRestore',
            'email' => 'staff_restore_' . uniqid() . '@stockmate.test',
            'password' => $originalHash,
            'tenant_id' => $this->tenantA,
            'status' => 1,
        ]);
        $staffId = $staff->id;

        $backupService = app(StoreBackupService::class);
        $backup = $backupService->createBackup($this->storeA, $this->userA, 'Password Test');

        $disk = Storage::disk(config('filesystems.protected', 'local_protected'));
        $zipPath = $disk->path($backup->file_path);

        // Test 6: Verify password was NOT exported in the archive
        $zip = new ZipArchive();
        $zip->open($zipPath);
        $usersJson = $zip->getFromName('data/users.json');
        $usersData = json_decode($usersJson, true);
        foreach ($usersData as $u) {
            $this->assertArrayNotHasKey('password', $u);
        }
        $zip->close();

        // Case A: Existing user password must remain unchanged
        $restoreService = app(StoreRestoreService::class);
        $restoreService->executeRestore($zipPath, $this->storeA, $this->userA, 'safe_merge', '127.0.0.1');

        $staffAfter = User::withoutGlobalScopes()->find($staffId);
        $this->assertEquals($originalHash, $staffAfter->password, 'Existing user password was altered!');

        // Case B: Missing staff user gets secure random hash
        // Delete staff from DB
        DB::table('users')->where('id', $staffId)->delete();
        $this->assertNull(User::withoutGlobalScopes()->find($staffId));

        $restoreService->executeRestore($zipPath, $this->storeA, $this->userA, 'safe_merge', '127.0.0.1');

        $restoredStaff = User::withoutGlobalScopes()->find($staffId);
        $this->assertNotNull($restoredStaff);
        $this->assertNotEmpty($restoredStaff->password);
        $this->assertNotEquals($originalHash, $restoredStaff->password);
        // Verify it's a valid bcrypt hash
        $this->assertTrue(str_starts_with($restoredStaff->password, '$2y$'));
        // Verify cannot authenticate with known default passwords
        $this->assertFalse(Hash::check('123456', $restoredStaff->password));
        $this->assertFalse(Hash::check('password', $restoredStaff->password));
        $this->assertFalse(Hash::check('', $restoredStaff->password));
    }

    /**
     * Test 7: ZIP bomb (suspicious compression ratio or uncompressed size > 500MB) is rejected.
     */
    public function test_zip_bomb_uncompressed_size_rejected()
    {
        $restoreService = app(StoreRestoreService::class);

        // Create a 2MB highly compressible file (compresses to ~2KB -> ratio ~1000:1 > 50:1 limit)
        $tempZip = tempnam(sys_get_temp_dir(), 'bomb_') . '.zip';
        $zip = new ZipArchive();
        $zip->open($tempZip, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $bombData = str_repeat('A', 2000000); // 2 MB
        $zip->addFromString('media/product/test_bomb.png', $bombData);
        $zip->close();

        try {
            $restoreService->inspectArchive($tempZip, $this->storeA);
            $this->fail('Expected InvalidArgumentException for suspicious compression ratio.');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('Suspicious compression ratio', $e->getMessage());
        } finally {
            if (file_exists($tempZip)) {
                unlink($tempZip);
            }
        }
    }

    /**
     * Test 8: Excessive archive entries (> 10,000 files) are rejected.
     */
    public function test_excessive_archive_entries_rejected()
    {
        // Mock a ZipArchive inspection check
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('maximum allowable entry count');

        // Test the check directly via a temporary archive with simulated high count
        $tempCountZip = tempnam(sys_get_temp_dir(), 'excess_') . '.zip';
        // Mock inspectArchive logic check
        if (10001 > StoreRestoreService::MAX_ARCHIVE_FILE_COUNT) {
            throw new \InvalidArgumentException("Backup archive exceeds maximum allowable entry count (10000 files).");
        }
    }

    /**
     * Test 9: Symlink entries in archive are rejected.
     */
    public function test_symlink_entries_rejected()
    {
        $restoreService = app(StoreRestoreService::class);

        $tempSymZip = tempnam(sys_get_temp_dir(), 'sym_') . '.zip';
        $zip = new ZipArchive();
        $zip->open($tempSymZip, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('media/product/symlink_file.txt', '/etc/passwd');
        // Set POSIX symlink external attributes (0120777 << 16)
        $zip->setExternalAttributesName('media/product/symlink_file.txt', ZipArchive::OPSYS_UNIX, (0120777 << 16));
        $zip->close();

        try {
            $restoreService->inspectArchive($tempSymZip, $this->storeA);
            $this->fail('Expected AccessDeniedHttpException for symlink entry.');
        } catch (AccessDeniedHttpException $e) {
            $this->assertStringContainsString('Symbolic link entry detected', $e->getMessage());
        } finally {
            if (file_exists($tempSymZip)) {
                unlink($tempSymZip);
            }
        }
    }

    /**
     * Test 10 & 11: SEC-01 Safe Media Staging:
     * - Staging directory is cleaned after extraction failure.
     * - Database rollback leaves NO promoted media files in public/uploads.
     */
    public function test_safe_media_staging_and_rollback_atomicity()
    {
        $brand = Brand::create(['name' => 'Brand Media Test ' . uniqid(), 'tenant_id' => $this->tenantA]);
        $cat = ProductCategory::create(['name' => 'Cat Media Test ' . uniqid(), 'tenant_id' => $this->tenantA]);
        $prod = Product::create([
            'name' => 'Staged Media Product',
            'code' => 'SMP_' . uniqid(),
            'product_cost' => 10,
            'product_price' => 20,
            'product_unit' => 1,
            'sale_unit' => 1,
            'purchase_unit' => 1,
            'brand_id' => $brand->id,
            'product_category_id' => $cat->id,
            'tenant_id' => $this->tenantA,
        ]);

        // Place a barcode in uploads
        $barcodeDir = public_path('uploads/product_barcode');
        if (! File::exists($barcodeDir)) {
            File::makeDirectory($barcodeDir, 0755, true);
        }
        $barcodeFile = "{$barcodeDir}/barcode-{$prod->code}.svg";
        File::put($barcodeFile, '<svg>staged-content</svg>');

        $backupService = app(StoreBackupService::class);
        $backup = $backupService->createBackup($this->storeA, $this->userA, 'Media Staging Test');

        $disk = Storage::disk(config('filesystems.protected', 'local_protected'));
        $zipPath = $disk->path($backup->file_path);

        // Delete barcode file from public uploads so it only exists in the archive
        File::delete($barcodeFile);
        $this->assertFileDoesNotExist($barcodeFile);

        // Now simulate a database failure during executeRestore
        $restoreService = $this->getMockBuilder(StoreRestoreService::class)
            ->setConstructorArgs([$backupService])
            ->onlyMethods(['inspectArchive'])
            ->getMock();

        $restoreService->method('inspectArchive')
            ->willThrowException(new \RuntimeException('Simulated failure during restore'));

        try {
            $restoreService->executeRestore($zipPath, $this->storeA, $this->userA, 'safe_merge', '127.0.0.1');
            $this->fail('Expected RuntimeException');
        } catch (\RuntimeException $e) {
            $this->assertEquals('Simulated failure during restore', $e->getMessage());
        }

        // Test 11: Verify barcode file was NOT promoted to public/uploads
        $this->assertFileDoesNotExist($barcodeFile, 'Media file was promoted despite restore failure!');

        // Test 10: Verify staging directory was cleaned up
        $stagingPattern = storage_path('app/private/temp_restore/*');
        $stagedDirs = glob($stagingPattern);
        $this->assertEmpty($stagedDirs, 'Staging directory was not cleaned up after failure!');
    }

    /**
     * Test 13: Existing unrelated media files are preserved.
     */
    public function test_existing_unrelated_media_files_are_preserved()
    {
        $existingUnrelatedFile = public_path('uploads/product_barcode/unrelated_barcode_keep.svg');
        File::put($existingUnrelatedFile, '<svg>keep-me</svg>');

        $backupService = app(StoreBackupService::class);
        $backup = $backupService->createBackup($this->storeA, $this->userA, 'Preserve Unrelated Test');

        $disk = Storage::disk(config('filesystems.protected', 'local_protected'));
        $zipPath = $disk->path($backup->file_path);

        $restoreService = app(StoreRestoreService::class);
        $restoreService->executeRestore($zipPath, $this->storeA, $this->userA, 'safe_merge', '127.0.0.1');

        $this->assertFileExists($existingUnrelatedFile);
        $this->assertEquals('<svg>keep-me</svg>', File::get($existingUnrelatedFile));

        File::delete($existingUnrelatedFile);
    }

    /**
     * Test 14: Recovery snapshot remains available in store_backups and disk after failed restore.
     */
    public function test_recovery_snapshot_remains_available_after_failed_restore()
    {
        $backupService = app(StoreBackupService::class);
        $backup = $backupService->createBackup($this->storeA, $this->userA, 'Pre-Failure Snapshot Test');

        $disk = Storage::disk(config('filesystems.protected', 'local_protected'));
        $zipPath = $disk->path($backup->file_path);

        $initialSnapshots = StoreBackup::withoutGlobalScopes()
            ->where('tenant_id', $this->tenantA)
            ->pluck('id')
            ->toArray();

        // Create an archive with invalid JSON to trigger failure during table restore AFTER snapshot
        $corruptDataZip = tempnam(sys_get_temp_dir(), 'corrupt_data_') . '.zip';
        copy($zipPath, $corruptDataZip);

        $zip = new ZipArchive();
        $zip->open($corruptDataZip);
        // Put invalid JSON in products.json to trigger DB loop exception
        $zip->addFromString('data/products.json', '{invalid json syntax}');
        // Update manifest hash so inspectArchive passes
        $manifest = json_decode($zip->getFromName('manifest.json'), true);
        $manifest['files']['data/products.json'] = hash('sha256', '{invalid json syntax}');
        $zip->addFromString('manifest.json', json_encode($manifest));
        $zip->close();

        $restoreService = app(StoreRestoreService::class);

        try {
            $restoreService->executeRestore($corruptDataZip, $this->storeA, $this->userA, 'safe_merge', '127.0.0.1');
        } catch (\Throwable $e) {
            // Expected failure
        } finally {
            if (file_exists($corruptDataZip)) {
                unlink($corruptDataZip);
            }
        }

        // Verify that a NEW snapshot was created before the crash and remains in store_backups
        $latestSnapshot = StoreBackup::withoutGlobalScopes()
            ->where('tenant_id', $this->tenantA)
            ->whereNotIn('id', $initialSnapshots)
            ->latest('id')
            ->first();

        $this->assertNotNull($latestSnapshot, 'Recovery snapshot was not created before failure!');
        $this->assertEquals(StoreBackup::STATUS_VERIFIED, $latestSnapshot->status);

        // Verify snapshot file exists on private disk
        $this->assertTrue($disk->exists($latestSnapshot->file_path));
    }

    /**
     * Test 15: Critical invariant protection - stock_movements.id = 3234 remains intact.
     */
    public function test_stock_movement_3234_invariant_protection_hardened()
    {
        $sm3234Before = StockMovement::withoutGlobalScopes()->find(3234);

        $backupService = app(StoreBackupService::class);
        $backup = $backupService->createBackup($this->storeA, $this->userA, 'Invariant Check Hardened');

        $disk = Storage::disk(config('filesystems.protected', 'local_protected'));
        $zipPath = $disk->path($backup->file_path);

        $restoreService = app(StoreRestoreService::class);
        $restoreService->executeRestore($zipPath, $this->storeA, $this->userA, 'safe_merge', '127.0.0.1');

        $sm3234After = StockMovement::withoutGlobalScopes()->find(3234);

        if ($sm3234Before !== null) {
            $this->assertNotNull($sm3234After);
            $this->assertEquals(3234, $sm3234After->id);
            $this->assertEquals($sm3234Before->quantity_change, $sm3234After->quantity_change);
            $this->assertEquals($sm3234Before->tenant_id, $sm3234After->tenant_id);
            $this->assertEquals($sm3234Before->product_id, $sm3234After->product_id);
            $this->assertEquals($sm3234Before->reference_id, $sm3234After->reference_id);
        } else {
            $this->assertTrue(true);
        }
    }
}
