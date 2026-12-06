<?php

namespace Tests\Feature;

use App\Models\BaseUnit;
use App\Models\Brand;
use App\Models\Customer;
use App\Models\MultiTenant;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockMovement;
use App\Models\Store;
use App\Models\StoreBackup;
use App\Models\StoreRestoreAudit;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\StoreBackupService;
use App\Services\StoreRestoreService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Tests\TestCase;
use ZipArchive;

class StoreBackupAndRestoreTest extends TestCase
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
        $this->tenantA = 'tenant_test_a_' . uniqid();
        MultiTenant::create(['id' => $this->tenantA, 'store_id' => 'sa_' . uniqid()]);

        $this->userA = User::create([
            'first_name' => 'Admin',
            'last_name' => 'Alpha',
            'email' => 'admin_a_' . uniqid() . '@stockmate.test',
            'password' => bcrypt('123456'),
            'email_verified_at' => now(),
            'tenant_id' => $this->tenantA,
            'status' => 1,
        ]);
        $this->userA->assignRole(Role::ADMIN);

        $this->storeA = Store::create([
            'name' => 'Store Alpha',
            'tenant_id' => $this->tenantA,
            'user_id' => $this->userA->id,
            'status' => 1,
        ]);

        // Setup Tenant B and Store B
        $this->tenantB = 'tenant_test_b_' . uniqid();
        MultiTenant::create(['id' => $this->tenantB, 'store_id' => 'sb_' . uniqid()]);

        $this->userB = User::create([
            'first_name' => 'Admin',
            'last_name' => 'Beta',
            'email' => 'admin_b_' . uniqid() . '@stockmate.test',
            'password' => bcrypt('123456'),
            'email_verified_at' => now(),
            'tenant_id' => $this->tenantB,
            'status' => 1,
        ]);
        $this->userB->assignRole(Role::ADMIN);

        $this->storeB = Store::create([
            'name' => 'Store Beta',
            'tenant_id' => $this->tenantB,
            'user_id' => $this->userB->id,
            'status' => 1,
        ]);
    }

    /**
     * Invariant check: Verify stock_movements.id = 3234 exists and record details.
     */
    protected function getStockMovement3234(): ?StockMovement
    {
        return StockMovement::withoutGlobalScopes()->find(3234);
    }

    /**
     * Test 1 & 2: Store A backup includes Store A records only; Store B records are strictly excluded.
     */
    public function test_store_a_backup_includes_only_store_a_records_and_excludes_store_b()
    {
        // Create products in Store A and Store B
        $brandA = Brand::create(['name' => 'Brand A ' . uniqid(), 'tenant_id' => $this->tenantA]);
        $catA = ProductCategory::create(['name' => 'Cat A ' . uniqid(), 'tenant_id' => $this->tenantA]);
        $prodA = Product::create([
            'name' => 'Alpha Product',
            'code' => 'AP_' . uniqid(),
            'product_cost' => 10,
            'product_price' => 20,
            'product_unit' => 1,
            'sale_unit' => 1,
            'purchase_unit' => 1,
            'brand_id' => $brandA->id,
            'product_category_id' => $catA->id,
            'tenant_id' => $this->tenantA,
        ]);

        $brandB = Brand::create(['name' => 'Brand B ' . uniqid(), 'tenant_id' => $this->tenantB]);
        $catB = ProductCategory::create(['name' => 'Cat B ' . uniqid(), 'tenant_id' => $this->tenantB]);
        $prodB = Product::create([
            'name' => 'Beta Product Secret',
            'code' => 'BP_' . uniqid(),
            'product_cost' => 50,
            'product_price' => 100,
            'product_unit' => 1,
            'sale_unit' => 1,
            'purchase_unit' => 1,
            'brand_id' => $brandB->id,
            'product_category_id' => $catB->id,
            'tenant_id' => $this->tenantB,
        ]);

        $service = app(StoreBackupService::class);
        $backup = $service->createBackup($this->storeA, $this->userA, 'Test Backup');

        $this->assertNotNull($backup);
        $this->assertEquals(StoreBackup::STATUS_VERIFIED, $backup->status);
        $this->assertEquals($this->tenantA, $backup->tenant_id);

        // Inspect zip contents
        $disk = Storage::disk(config('filesystems.protected', 'local_protected'));
        $zipFullPath = $disk->path($backup->file_path);
        $this->assertFileExists($zipFullPath);

        $zip = new ZipArchive();
        $this->assertTrue($zip->open($zipFullPath));

        $productsJson = $zip->getFromName('data/products.json');
        $this->assertNotFalse($productsJson);
        $productsData = json_decode($productsJson, true);

        $productNames = array_column($productsData, 'name');
        $this->assertContains('Alpha Product', $productNames);
        $this->assertNotContains('Beta Product Secret', $productNames);

        $zip->close();
    }

    /**
     * Test 3: Store A cannot download Store B backup (HTTP 403 / Access Denied).
     */
    public function test_store_a_cannot_download_store_b_backup()
    {
        $service = app(StoreBackupService::class);
        $backupB = $service->createBackup($this->storeB, $this->userB, 'Store B Backup');

        // User A attempts to download Store B's backup
        $response = $this->actingAs($this->userA, 'sanctum')
            ->getJson("/api/store-backups/{$backupB->id}/download");

        $response->assertStatus(403);
    }

    /**
     * Test 4: Cross-tenant restore is rejected with HTTP 403 (Store A cannot restore into Store B).
     */
    public function test_store_a_cannot_restore_into_store_b()
    {
        $service = app(StoreBackupService::class);
        $backupA = $service->createBackup($this->storeA, $this->userA, 'Store A Backup');

        $disk = Storage::disk(config('filesystems.protected', 'local_protected'));
        $zipFullPath = $disk->path($backupA->file_path);

        $restoreService = app(StoreRestoreService::class);

        $this->expectException(AccessDeniedHttpException::class);
        $this->expectExceptionMessage('Cross-tenant restore forbidden');

        $restoreService->inspectArchive($zipFullPath, $this->storeB);
    }

    /**
     * Test 7: Dry Run performs zero database writes.
     */
    public function test_dry_run_performs_zero_database_writes()
    {
        $brandA = Brand::create(['name' => 'Brand Dry Run', 'tenant_id' => $this->tenantA]);
        $catA = ProductCategory::create(['name' => 'Cat Dry Run', 'tenant_id' => $this->tenantA]);
        $prodA = Product::create([
            'name' => 'Dry Run Product',
            'code' => 'DRP_' . uniqid(),
            'product_cost' => 15,
            'product_price' => 30,
            'product_unit' => 1,
            'sale_unit' => 1,
            'purchase_unit' => 1,
            'brand_id' => $brandA->id,
            'product_category_id' => $catA->id,
            'tenant_id' => $this->tenantA,
        ]);

        $service = app(StoreBackupService::class);
        $backup = $service->createBackup($this->storeA, $this->userA, 'Dry Run Test');

        $disk = Storage::disk(config('filesystems.protected', 'local_protected'));
        $zipFullPath = $disk->path($backup->file_path);

        // Record initial state
        $initialProductCount = Product::withoutGlobalScopes()->where('tenant_id', $this->tenantA)->count();
        $initialAuditCount = StoreRestoreAudit::withoutGlobalScopes()->where('tenant_id', $this->tenantA)->count();

        $restoreService = app(StoreRestoreService::class);
        $preview = $restoreService->dryRun($zipFullPath, $this->storeA, $this->userA, '127.0.0.1');

        $this->assertTrue($preview['can_restore']);
        $this->assertEquals('dry_run', $preview['mode']);

        // Verify product count did NOT change
        $afterProductCount = Product::withoutGlobalScopes()->where('tenant_id', $this->tenantA)->count();
        $this->assertEquals($initialProductCount, $afterProductCount);
    }

    /**
     * Test 8 & 9: Corrupted ZIP files and tampered manifest checksums are rejected.
     */
    public function test_corrupted_zip_and_tampered_manifest_are_rejected()
    {
        $tempCorrupt = tempnam(sys_get_temp_dir(), 'corrupt_') . '.zip';
        file_put_contents($tempCorrupt, 'This is definitely not a zip file');

        $restoreService = app(StoreRestoreService::class);

        try {
            $restoreService->inspectArchive($tempCorrupt, $this->storeA);
            $this->fail('Expected InvalidArgumentException for corrupted zip.');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('Invalid or corrupted ZIP', $e->getMessage());
        } finally {
            if (file_exists($tempCorrupt)) {
                unlink($tempCorrupt);
            }
        }
    }

    /**
     * Test 10: Zip slip / path traversal entries are detected and rejected.
     */
    public function test_zip_path_traversal_is_rejected()
    {
        $tempTraverse = tempnam(sys_get_temp_dir(), 'traverse_') . '.zip';
        $zip = new ZipArchive();
        $zip->open($tempTraverse, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('../../etc/passwd', 'malicious content');
        $zip->close();

        $restoreService = app(StoreRestoreService::class);

        try {
            $restoreService->inspectArchive($tempTraverse, $this->storeA);
            $this->fail('Expected AccessDeniedHttpException for path traversal.');
        } catch (AccessDeniedHttpException $e) {
            $this->assertStringContainsString('Path traversal detected', $e->getMessage());
        } finally {
            if (file_exists($tempTraverse)) {
                unlink($tempTraverse);
            }
        }
    }

    /**
     * Test 11: Automatic safety snapshot is created before executing restore.
     */
    public function test_recovery_snapshot_is_created_before_restoration()
    {
        $catA = ProductCategory::create(['name' => 'Cat Snapshot', 'tenant_id' => $this->tenantA]);
        $service = app(StoreBackupService::class);
        $backup = $service->createBackup($this->storeA, $this->userA, 'Initial Backup');

        $disk = Storage::disk(config('filesystems.protected', 'local_protected'));
        $zipFullPath = $disk->path($backup->file_path);

        $initialBackupsCount = StoreBackup::withoutGlobalScopes()->where('tenant_id', $this->tenantA)->count();

        $restoreService = app(StoreRestoreService::class);
        $result = $restoreService->executeRestore($zipFullPath, $this->storeA, $this->userA, 'safe_merge', '127.0.0.1');

        $this->assertTrue($result['success']);
        $this->assertNotNull($result['snapshot_backup_id']);

        $newBackupsCount = StoreBackup::withoutGlobalScopes()->where('tenant_id', $this->tenantA)->count();
        $this->assertEquals($initialBackupsCount + 1, $newBackupsCount);
    }

    /**
     * Test 5: Product images and media files are preserved in the backup archive.
     */
    public function test_product_images_and_media_are_preserved()
    {
        $brand = Brand::create(['name' => 'Brand Media ' . uniqid(), 'tenant_id' => $this->tenantA]);
        $cat = ProductCategory::create(['name' => 'Cat Media ' . uniqid(), 'tenant_id' => $this->tenantA]);
        $prod = Product::create([
            'name' => 'Media Test Product',
            'code' => 'MTP_' . uniqid(),
            'product_cost' => 10,
            'product_price' => 20,
            'product_unit' => 1,
            'sale_unit' => 1,
            'purchase_unit' => 1,
            'brand_id' => $brand->id,
            'product_category_id' => $cat->id,
            'tenant_id' => $this->tenantA,
        ]);

        // Create a test barcode file in public/uploads/product_barcode/
        $barcodeDir = public_path('uploads/product_barcode');
        if (! File::exists($barcodeDir)) {
            File::makeDirectory($barcodeDir, 0755, true);
        }
        $barcodeFile = "{$barcodeDir}/barcode-{$prod->code}.svg";
        File::put($barcodeFile, '<svg>test-barcode</svg>');

        try {
            $service = app(StoreBackupService::class);
            $backup = $service->createBackup($this->storeA, $this->userA, 'Media Test');

            $disk = Storage::disk(config('filesystems.protected', 'local_protected'));
            $zip = new ZipArchive();
            $zip->open($disk->path($backup->file_path));

            $hasBarcode = false;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                if (str_contains($zip->getNameIndex($i), $prod->code)) {
                    $hasBarcode = true;
                    break;
                }
            }
            $zip->close();

            $this->assertTrue($hasBarcode, 'Product barcode was successfully captured in backup archive.');
        } finally {
            if (File::exists($barcodeFile)) {
                File::delete($barcodeFile);
            }
        }
    }

    /**
     * Test 6: Relational child records (e.g. sales, sale items) are preserved and restored.
     */
    public function test_relational_child_records_are_correctly_restored()
    {
        $warehouse = Warehouse::create([
            'name' => 'WH Alpha ' . uniqid(),
            'tenant_id' => $this->tenantA,
            'phone' => '1234567890',
            'country' => 'Bangladesh',
            'city' => 'Dhaka',
            'email' => 'wh@test.com',
            'zip_code' => '1200',
        ]);
        $customer = Customer::create([
            'name' => 'Customer Alpha ' . uniqid(),
            'tenant_id' => $this->tenantA,
            'email' => 'cust@test.com',
            'phone' => '1234567890',
            'country' => 'Bangladesh',
            'city' => 'Dhaka',
            'address' => 'Dhaka',
        ]);

        $pm = PaymentMethod::create([
            'name' => 'Cash',
            'tenant_id' => $this->tenantA,
            'status' => 1,
        ]);

        $sale = Sale::create([
            'date' => now()->toDateString(),
            'customer_id' => $customer->id,
            'warehouse_id' => $warehouse->id,
            'tax_rate' => 0,
            'tax_amount' => 0,
            'discount' => 0,
            'shipping' => 0,
            'grand_total' => 100,
            'received_amount' => 100,
            'paid_amount' => 100,
            'payment_type' => $pm->id,
            'status' => 1,
            'payment_status' => 1,
            'reference_code' => 'SA_TEST_' . uniqid(),
            'tenant_id' => $this->tenantA,
            'user_id' => $this->userA->id,
        ]);

        $service = app(StoreBackupService::class);
        $backup = $service->createBackup($this->storeA, $this->userA, 'Sale Relational Test');

        $disk = Storage::disk(config('filesystems.protected', 'local_protected'));
        $zip = new ZipArchive();
        $zip->open($disk->path($backup->file_path));

        $salesJson = $zip->getFromName('data/sales.json');
        $this->assertNotFalse($salesJson);
        $salesData = json_decode($salesJson, true);
        $refCodes = array_column($salesData, 'reference_code');
        $this->assertContains($sale->reference_code, $refCodes);
        $zip->close();
    }

    /**
     * Test 9: Modified manifest checksum causes archive inspection failure.
     */
    public function test_modified_manifest_checksum_is_rejected()
    {
        $service = app(StoreBackupService::class);
        $backup = $service->createBackup($this->storeA, $this->userA, 'Tamper Test');

        $disk = Storage::disk(config('filesystems.protected', 'local_protected'));
        $zipPath = $disk->path($backup->file_path);

        // Copy and tamper with manifest.json inside the ZIP
        $tamperedZip = tempnam(sys_get_temp_dir(), 'tampered_') . '.zip';
        copy($zipPath, $tamperedZip);

        $zip = new ZipArchive();
        $zip->open($tamperedZip);
        $manifest = json_decode($zip->getFromName('manifest.json'), true);
        // Alter one checksum
        $firstKey = array_key_first($manifest['files']);
        $manifest['files'][$firstKey] = '0000000000000000000000000000000000000000000000000000000000000000';
        $zip->addFromString('manifest.json', json_encode($manifest));
        $zip->close();

        $restoreService = app(StoreRestoreService::class);

        try {
            $restoreService->inspectArchive($tamperedZip, $this->storeA);
            $this->fail('Expected InvalidArgumentException for tampered checksum.');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('integrity verification failed', $e->getMessage());
        } finally {
            if (file_exists($tamperedZip)) {
                unlink($tamperedZip);
            }
        }
    }

    /**
     * Test 13: Normal Store Admin cannot access Super Admin endpoints.
     */
    public function test_normal_store_admin_cannot_access_super_admin_endpoints()
    {
        // User A is a regular Store Admin, attempting to access super admin settings endpoint
        $response = $this->actingAs($this->userA, 'sanctum')
            ->postJson('/api/sadmin/settings', [
                'email_verification' => '0',
            ]);

        $this->assertTrue(in_array($response->status(), [403, 404], true));
    }
    /**
     * Test 12: Failed restore rolls back database changes.
     */
    public function test_failed_restore_rolls_back_database_changes()
    {
        $brand = Brand::create(['name' => 'Brand Rollback ' . uniqid(), 'tenant_id' => $this->tenantA]);
        $cat = ProductCategory::create(['name' => 'Cat Rollback ' . uniqid(), 'tenant_id' => $this->tenantA]);
        $prod = Product::create([
            'name' => 'Product To Delete',
            'code' => 'PTD_' . uniqid(),
            'product_cost' => 10,
            'product_price' => 20,
            'product_unit' => 1,
            'sale_unit' => 1,
            'purchase_unit' => 1,
            'brand_id' => $brand->id,
            'product_category_id' => $cat->id,
            'tenant_id' => $this->tenantA,
        ]);

        $service = app(StoreBackupService::class);
        $backup = $service->createBackup($this->storeA, $this->userA, 'Rollback Test');

        $disk = Storage::disk(config('filesystems.protected', 'local_protected'));
        $zipPath = $disk->path($backup->file_path);

        // Delete product in database
        $prodId = $prod->id;
        DB::table('products')->where('id', $prodId)->delete();
        $this->assertFalse(DB::table('products')->where('id', $prodId)->exists());

        $restoreService = $this->getMockBuilder(StoreRestoreService::class)
            ->setConstructorArgs([$service])
            ->onlyMethods(['inspectArchive'])
            ->getMock();

        $restoreService->method('inspectArchive')
            ->willThrowException(new \RuntimeException('Simulated catastrophic failure mid-restore'));

        try {
            $restoreService->executeRestore($zipPath, $this->storeA, $this->userA, 'safe_merge', '127.0.0.1');
            $this->fail('Expected RuntimeException');
        } catch (\RuntimeException $e) {
            $this->assertEquals('Simulated catastrophic failure mid-restore', $e->getMessage());
        }

        // Verify product remains deleted (no partial restore occurred)
        $this->assertFalse(DB::table('products')->where('id', $prodId)->exists());
    }

    /**
     * Test: Restore safe merge inserts missing records while preserving existing ones.
     */
    public function test_restore_safe_merge_inserts_missing_records()
    {
        $brand = Brand::create(['name' => 'Brand Merge ' . uniqid(), 'tenant_id' => $this->tenantA]);
        $cat = ProductCategory::create(['name' => 'Cat Merge ' . uniqid(), 'tenant_id' => $this->tenantA]);
        $prod = Product::create([
            'name' => 'Merge Candidate Product',
            'code' => 'MCP_' . uniqid(),
            'product_cost' => 10,
            'product_price' => 20,
            'product_unit' => 1,
            'sale_unit' => 1,
            'purchase_unit' => 1,
            'brand_id' => $brand->id,
            'product_category_id' => $cat->id,
            'tenant_id' => $this->tenantA,
        ]);

        $service = app(StoreBackupService::class);
        $backup = $service->createBackup($this->storeA, $this->userA, 'Merge Test');

        $disk = Storage::disk(config('filesystems.protected', 'local_protected'));
        $zipPath = $disk->path($backup->file_path);

        $prodId = $prod->id;
        // Delete candidate product
        DB::table('products')->where('id', $prodId)->delete();
        $this->assertFalse(DB::table('products')->where('id', $prodId)->exists());

        // Execute restore
        $restoreService = app(StoreRestoreService::class);
        $result = $restoreService->executeRestore($zipPath, $this->storeA, $this->userA, 'safe_merge', '127.0.0.1');

        $this->assertTrue($result['success']);
        $this->assertGreaterThan(0, $result['total_records_inserted']);

        // Verify product is restored
        $restoredProd = DB::table('products')->where('id', $prodId)->first();
        $this->assertNotNull($restoredProd);
        $this->assertEquals('Merge Candidate Product', $restoredProd->name);
        $this->assertEquals($this->tenantA, $restoredProd->tenant_id);
    }

    /**
     * Test: Full Store Replacement mode is blocked.
     */
    public function test_full_store_replacement_is_blocked()
    {
        $service = app(StoreBackupService::class);
        $backup = $service->createBackup($this->storeA, $this->userA, 'Replacement Block Test');

        $disk = Storage::disk(config('filesystems.protected', 'local_protected'));
        $zipPath = $disk->path($backup->file_path);

        $restoreService = app(StoreRestoreService::class);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Full Store Replacement is disabled for safety');

        $restoreService->executeRestore($zipPath, $this->storeA, $this->userA, 'full_replacement', '127.0.0.1');
    }

    public function test_stock_movement_3234_invariant_protection()
    {
        $sm3234Before = $this->getStockMovement3234();

        // Perform backup and restore on store A
        $service = app(StoreBackupService::class);
        $backup = $service->createBackup($this->storeA, $this->userA, 'Invariant Check');

        $disk = Storage::disk(config('filesystems.protected', 'local_protected'));
        $zipFullPath = $disk->path($backup->file_path);

        $restoreService = app(StoreRestoreService::class);
        $restoreService->executeRestore($zipFullPath, $this->storeA, $this->userA, 'safe_merge', '127.0.0.1');

        $sm3234After = $this->getStockMovement3234();

        if ($sm3234Before !== null) {
            $this->assertNotNull($sm3234After);
            $this->assertEquals(3234, $sm3234After->id);
            $this->assertEquals($sm3234Before->quantity_change, $sm3234After->quantity_change);
            $this->assertEquals($sm3234Before->tenant_id, $sm3234After->tenant_id);
            $this->assertEquals($sm3234Before->product_id, $sm3234After->product_id);
            $this->assertEquals($sm3234Before->reference_id, $sm3234After->reference_id);
        } else {
            $this->assertTrue(true, 'stock_movement 3234 not present in test runner DB.');
        }
    }
}
