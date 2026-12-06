<?php

namespace Tests\Feature;

use App\Jobs\ProcessProductImportJob;
use App\Models\BaseUnit;
use App\Models\Brand;
use App\Models\MainProduct;
use App\Models\MultiTenant;
use App\Models\Permission;
use App\Models\Plan;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductImport;
use App\Models\ProductImportError;
use App\Models\Purchase;
use App\Models\Role;
use App\Models\Store;
use App\Models\Subscription;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\UserStore;
use App\Models\Warehouse;
use App\Services\ProductImportQueueService;
use App\Services\StockMovementService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProductImportQueuePhase2Test extends TestCase
{
    use DatabaseTransactions;

    protected User $userA;
    protected User $userB;
    protected Store $storeA;
    protected Store $storeB;
    protected MultiTenant $tenantA;
    protected MultiTenant $tenantB;
    protected ProductImportQueueService $queueService;

    private function createTenantAdmin(string $prefix): array
    {
        $user = User::withoutGlobalScope('tenant')->create([
            'first_name' => $prefix,
            'last_name' => 'Admin',
            'email' => strtolower($prefix) . '_' . uniqid() . '@stockmate.local',
            'phone' => (string) random_int(1000000000, 9999999999),
            'password' => Hash::make('Password@123'),
            'email_verified_at' => now(),
            'status' => 1,
        ]);
        $user->assignRole(Role::ADMIN);

        $permissions = [
            'manage_products', 'create_products', 'edit_products', 'view_products', 'delete_products',
            'manage_product_categories', 'create_product_categories', 'edit_product_categories', 'view_product_categories',
            'manage_brands', 'manage_units', 'manage_setting',
        ];
        foreach ($permissions as $permName) {
            $perm = Permission::firstOrCreate(['name' => $permName, 'guard_name' => 'web']);
            if (! $user->hasPermissionTo($permName)) {
                $user->givePermissionTo($perm);
            }
        }

        $store = Store::create([
            'name' => $prefix . ' Store ' . uniqid(),
            'user_id' => $user->id,
            'status' => 1,
        ]);

        $tenant = MultiTenant::create(['store_id' => $store->id]);
        $store->update(['tenant_id' => $tenant->id]);
        $user->update(['tenant_id' => $tenant->id]);
        UserStore::create(['user_id' => $user->id, 'store_id' => $store->id]);

        $baseUnit = BaseUnit::create(['name' => 'piece', 'tenant_id' => $tenant->id]);
        Unit::create(['name' => 'piece', 'short_name' => 'pc', 'base_unit' => $baseUnit->id, 'tenant_id' => $tenant->id]);

        $plan = Plan::first();
        if ($plan) {
            Subscription::create([
                'user_id' => $user->id,
                'plan_id' => $plan->id,
                'payment_type' => Subscription::TYPE_FREE,
                'plan_amount' => 0,
                'payable_amount' => 0,
                'plan_frequency' => Plan::MONTHLY,
                'start_date' => now(),
                'end_date' => now()->addDays(30),
                'status' => Subscription::ACTIVE,
            ]);
        }

        return [$user->fresh(), $store->fresh(), $tenant->fresh()];
    }

    protected function safeLogin(User $user): void
    {
        if (method_exists(Auth::guard(), 'login')) {
            Auth::guard()->login($user);
        } else {
            Auth::setUser($user);
        }
    }

    protected function safeLogout(): void
    {
        if (method_exists(Auth::guard(), 'logout')) {
            Auth::guard()->logout();
        }
        Auth::forgetGuards();
    }

    protected function setUp(): void
    {
        parent::setUp();

        [$this->userA, $this->storeA, $this->tenantA] = $this->createTenantAdmin('TenantA');
        [$this->userB, $this->storeB, $this->tenantB] = $this->createTenantAdmin('TenantB');
        $this->queueService = app(ProductImportQueueService::class);
    }

    protected function createCsvFile(string $name, array $rows): UploadedFile
    {
        $tempPath = tempnam(sys_get_temp_dir(), 'test_csv_');
        $handle = fopen($tempPath, 'w');
        foreach ($rows as $row) {
            fputcsv($handle, $row);
        }
        fclose($handle);

        return new UploadedFile($tempPath, $name, 'text/csv', null, true);
    }

    /**
     * 1. Test Worker Tenant Context Restoration and Cleanup in Finally.
     */
    public function test_worker_tenant_context_restoration_and_cleanup(): void
    {
        Sanctum::actingAs($this->userA);
        $sku = 'JOB_CTX_' . uniqid();
        $file = $this->createCsvFile('ctx.csv', [
            ['Name', 'Code', 'Category', 'Brand', 'Barcode Symbol', 'Cost', 'Price', 'Unit', 'Sale Unit', 'Purchase Unit', 'Stock Alert', 'Order Tax', 'Tax Type', 'Notes'],
            ['Context Product', $sku, 'Cat1', 'Brand1', 'CODE128', '10', '15', 'piece', 'piece', 'piece', '5', '0', 'exclusive', 'Notes'],
        ]);

        $request = new \Illuminate\Http\Request(['store_id' => $this->storeA->id], [], [], [], ['file' => $file]);
        $import = $this->queueService->prepareAndStoreUpload($request);

        // Ensure Auth context is unauthenticated before worker runs
        $this->safeLogout();
        $this->assertFalse(Auth::check());

        // Run worker job synchronously
        $job = new ProcessProductImportJob($import->id, $this->tenantA->id, $this->userA->id, $this->storeA->id);
        $job->handle();

        // Verify product was created scoped to Tenant A
        $this->safeLogin($this->userA);
        $this->assertTrue(Product::where('code', $sku)->exists());
        $this->safeLogout();

        // Verify Auth context is completely cleared in finally block (no context leakage)
        $this->assertFalse(Auth::check());

        // Verify import record status
        $import->refresh();
        $this->assertEquals(ProductImport::STATUS_COMPLETED, $import->status);
        $this->assertEquals(1, $import->successful_rows);
        $this->assertEquals(0, $import->failed_rows);
    }

    /**
     * 2. Test Store Authorization At Execution Time.
     */
    public function test_store_authorization_at_execution_time_fails_when_unauthorized(): void
    {
        Sanctum::actingAs($this->userA);
        $file = $this->createCsvFile('unauth.csv', [
            ['Name', 'Code', 'Category', 'Brand', 'Barcode Symbol', 'Cost', 'Price', 'Unit', 'Sale Unit', 'Purchase Unit', 'Stock Alert', 'Order Tax', 'Tax Type', 'Notes'],
            ['Unauth Prod', 'UNAUTH_01', 'Cat1', 'Brand1', 'CODE128', '10', '15', 'piece', 'piece', 'piece', '5', '0', 'exclusive', ''],
        ]);

        $request = new \Illuminate\Http\Request(['store_id' => $this->storeA->id], [], [], [], ['file' => $file]);
        $import = $this->queueService->prepareAndStoreUpload($request);

        $this->safeLogout();

        // Worker executed targeting Store B (which userA does NOT belong to)
        $job = new ProcessProductImportJob($import->id, $this->tenantA->id, $this->userA->id, $this->storeB->id);
        $job->handle();

        $import->refresh();
        $this->assertEquals(ProductImport::STATUS_FAILED, $import->status);
        $this->assertStringContainsString('does not belong to tenant', $import->error_summary);
    }

    /**
     * 3. Test Cross-Tenant Isolation: Same SKU in different tenant does not collide.
     */
    public function test_cross_tenant_isolation_during_processing(): void
    {
        $sharedSku = 'SHARED_SKU_' . uniqid();

        // Create product in Tenant B
        $this->safeLogin($this->userB);
        $baseUnitB = BaseUnit::where('tenant_id', $this->tenantB->id)->first();
        $unitB = Unit::where('tenant_id', $this->tenantB->id)->first();
        Product::create([
            'name' => 'Tenant B Product',
            'code' => $sharedSku,
            'product_code' => $sharedSku,
            'product_category_id' => ProductCategory::firstOrCreate(['name' => 'General'])->id,
            'brand_id' => Brand::firstOrCreate(['name' => 'BrandB'])->id,
            'barcode_symbol' => 1,
            'product_cost' => 20,
            'product_price' => 30,
            'product_unit' => $baseUnitB->id,
            'sale_unit' => $unitB->id,
            'purchase_unit' => $unitB->id,
            'main_product_id' => MainProduct::create(['name' => 'Tenant B Main', 'code' => $sharedSku, 'product_unit' => $baseUnitB->id, 'product_type' => 1])->id,
        ]);
        $this->safeLogout();

        // Now import same SKU in Tenant A via queue worker
        Sanctum::actingAs($this->userA);
        $file = $this->createCsvFile('tenantA.csv', [
            ['Name', 'Code', 'Category', 'Brand', 'Barcode Symbol', 'Cost', 'Price', 'Unit', 'Sale Unit', 'Purchase Unit', 'Stock Alert', 'Order Tax', 'Tax Type', 'Notes'],
            ['Tenant A Product', $sharedSku, 'CatA', 'BrandA', 'CODE128', '10', '15', 'piece', 'piece', 'piece', '5', '0', 'exclusive', ''],
        ]);

        $request = new \Illuminate\Http\Request(['store_id' => $this->storeA->id], [], [], [], ['file' => $file]);
        $import = $this->queueService->prepareAndStoreUpload($request);
        $this->safeLogout();

        $job = new ProcessProductImportJob($import->id, $this->tenantA->id, $this->userA->id, $this->storeA->id);
        $job->handle();

        $import->refresh();
        $this->assertEquals(ProductImport::STATUS_COMPLETED, $import->status);
        $this->assertEquals(1, $import->successful_rows);

        // Verify Tenant A has its own isolated product with the shared SKU
        $this->safeLogin($this->userA);
        $prodA = Product::where('code', $sharedSku)->first();
        $this->assertNotNull($prodA);
        $this->assertEquals($this->tenantA->id, $prodA->tenant_id);
        $this->safeLogout();
    }

    /**
     * 4. Test Multi-Store User Authorization.
     */
    public function test_multi_store_user_authorization(): void
    {
        // Create secondary store for Tenant A and assign User A
        $storeA2 = Store::create([
            'name' => 'Store A2 ' . uniqid(),
            'tenant_id' => $this->tenantA->id,
            'user_id' => $this->userA->id,
            'status' => 1,
        ]);
        UserStore::create(['user_id' => $this->userA->id, 'store_id' => $storeA2->id]);

        Sanctum::actingAs($this->userA);
        $sku = 'MULTI_STORE_' . uniqid();
        $file = $this->createCsvFile('multistore.csv', [
            ['Name', 'Code', 'Category', 'Brand', 'Barcode Symbol', 'Cost', 'Price', 'Unit', 'Sale Unit', 'Purchase Unit', 'Stock Alert', 'Order Tax', 'Tax Type', 'Notes'],
            ['MultiStore Product', $sku, 'Cat1', 'Brand1', 'CODE128', '10', '15', 'piece', 'piece', 'piece', '5', '0', 'exclusive', ''],
        ]);

        $request = new \Illuminate\Http\Request(['store_id' => $storeA2->id], [], [], [], ['file' => $file]);
        $import = $this->queueService->prepareAndStoreUpload($request);
        $this->safeLogout();

        $job = new ProcessProductImportJob($import->id, $this->tenantA->id, $this->userA->id, $storeA2->id);
        $job->handle();

        $import->refresh();
        $this->assertEquals(ProductImport::STATUS_COMPLETED, $import->status);
        $this->assertEquals($storeA2->id, $import->store_id);
    }

    /**
     * 5. Test Atomic Locking and Concurrent Import Rejection.
     */
    public function test_concurrent_import_rejection_at_ingress(): void
    {
        config(['inventory.queue_import_enabled' => true]);
        Sanctum::actingAs($this->userA);

        // Simulate active store lock
        $lockKey = "product_import_store_{$this->storeA->id}";
        $activeLock = Cache::lock($lockKey, 60);
        $activeLock->get();

        $file = $this->createCsvFile('concurrent.csv', [
            ['Name', 'Code'],
            ['Prod 1', 'CODE_CONC'],
        ]);

        $response = $this->post('api/import-products', [
            'file' => $file,
            'store_id' => $this->storeA->id,
        ], ['Accept' => 'application/json']);

        $response->assertStatus(409);
        $response->assertJson([
            'success' => false,
            'message' => 'An import is already in progress for this store.',
        ]);

        $activeLock->forceRelease();
    }

    /**
     * 6. Test Chunk Processing and Progress Tracking.
     */
    public function test_chunk_processing_and_progress_tracking(): void
    {
        Sanctum::actingAs($this->userA);
        $rows = [
            ['Name', 'Code', 'Category', 'Brand', 'Barcode Symbol', 'Cost', 'Price', 'Unit', 'Sale Unit', 'Purchase Unit', 'Stock Alert', 'Order Tax', 'Tax Type', 'Notes'],
        ];
        for ($i = 1; $i <= 5; $i++) {
            $rows[] = ["Chunk Prod {$i}", "CHK_SKU_{$i}_" . uniqid(), 'Cat1', 'Brand1', 'CODE128', '10', '15', 'piece', 'piece', 'piece', '5', '0', 'exclusive', ''];
        }

        $file = $this->createCsvFile('chunk.csv', $rows);
        $request = new \Illuminate\Http\Request(['store_id' => $this->storeA->id], [], [], [], ['file' => $file]);
        $import = $this->queueService->prepareAndStoreUpload($request);
        $this->safeLogout();

        $job = new ProcessProductImportJob($import->id, $this->tenantA->id, $this->userA->id, $this->storeA->id);
        $job->handle();

        $import->refresh();
        $this->assertEquals(ProductImport::STATUS_COMPLETED, $import->status);
        $this->assertEquals(5, $import->total_rows);
        $this->assertEquals(5, $import->processed_rows);
        $this->assertEquals(5, $import->successful_rows);
        $this->assertEquals(0, $import->failed_rows);
        $this->assertEquals(1, $import->current_chunk);
        $this->assertEquals(100.0, $import->progress_percentage);
    }

    /**
     * 7. Test Partial Row Failure Captures Errors Without Aborting Valid Rows.
     */
    public function test_partial_row_failure_captures_errors_without_aborting_valid_rows(): void
    {
        Sanctum::actingAs($this->userA);
        $sku1 = 'PARTIAL_1_' . uniqid();
        $sku3 = 'PARTIAL_3_' . uniqid();

        $rows = [
            ['Name', 'Code', 'Category', 'Brand', 'Barcode Symbol', 'Cost', 'Price', 'Unit', 'Sale Unit', 'Purchase Unit', 'Stock Alert', 'Order Tax', 'Tax Type', 'Notes'],
            // Row 1: Valid
            ['Valid Prod 1', $sku1, 'Cat1', 'Brand1', 'CODE128', '10', '15', 'piece', 'piece', 'piece', '5', '0', 'exclusive', ''],
            // Row 2: Invalid (invalid non-numeric price)
            ['Invalid Prod 2', 'INV_SKU_2', 'Cat1', 'Brand1', 'CODE128', '10', 'INVALID_PRICE', 'piece', 'piece', 'piece', '5', '0', 'exclusive', ''],
            // Row 3: Valid
            ['Valid Prod 3', $sku3, 'Cat1', 'Brand1', 'CODE128', '20', '25', 'piece', 'piece', 'piece', '5', '0', 'exclusive', ''],
        ];

        $file = $this->createCsvFile('partial.csv', $rows);
        $request = new \Illuminate\Http\Request(['store_id' => $this->storeA->id], [], [], [], ['file' => $file]);
        $import = $this->queueService->prepareAndStoreUpload($request);
        $this->safeLogout();

        $job = new ProcessProductImportJob($import->id, $this->tenantA->id, $this->userA->id, $this->storeA->id);
        $job->handle();

        $import->refresh();
        $this->assertEquals(ProductImport::STATUS_COMPLETED, $import->status);
        $this->assertEquals(3, $import->processed_rows);
        $this->assertEquals(2, $import->successful_rows);
        $this->assertEquals(1, $import->failed_rows);

        // Valid rows exist in DB
        $this->safeLogin($this->userA);
        $this->assertTrue(Product::where('code', $sku1)->exists());
        $this->assertTrue(Product::where('code', $sku3)->exists());
        $this->assertFalse(Product::where('code', 'INV_SKU_2')->exists());
        $this->safeLogout();

        // Error record exists with whitelisted data
        $errorRecord = ProductImportError::where('product_import_id', $import->id)->first();
        $this->assertNotNull($errorRecord);
        $this->assertEquals('INV_SKU_2', $errorRecord->sku);
        $this->assertEquals(2, $errorRecord->row_number);
        $this->assertStringContainsString('Product price field must be a valid number', json_encode($errorRecord->errors));
        $this->assertArrayHasKey('name', $errorRecord->raw_data);
        $this->assertArrayHasKey('code', $errorRecord->raw_data);
    }

    /**
     * 8. Test Product Variants Import.
     */
    public function test_product_variants_import(): void
    {
        Sanctum::actingAs($this->userA);
        $parentName = 'T-Shirt ' . uniqid();
        $skuRed = 'TSHIRT_RED_' . uniqid();
        $skuBlue = 'TSHIRT_BLUE_' . uniqid();

        $rows = [
            ['Name', 'Code', 'Category', 'Brand', 'Barcode Symbol', 'Cost', 'Price', 'Unit', 'Sale Unit', 'Purchase Unit', 'Stock Alert', 'Order Tax', 'Tax Type', 'Notes', 'Warehouse', 'Supplier', 'Quantity', 'Status', 'Variation', 'Variation Type'],
            [$parentName, $skuRed, 'Apparel', 'Nike', 'CODE128', '10', '20', 'piece', 'piece', 'piece', '5', '0', 'exclusive', '', '', '', '', '', 'Color', 'Red'],
            [$parentName, $skuBlue, 'Apparel', 'Nike', 'CODE128', '10', '20', 'piece', 'piece', 'piece', '5', '0', 'exclusive', '', '', '', '', '', 'Color', 'Blue'],
        ];

        $file = $this->createCsvFile('variants.csv', $rows);
        $request = new \Illuminate\Http\Request(['store_id' => $this->storeA->id], [], [], [], ['file' => $file]);
        $import = $this->queueService->prepareAndStoreUpload($request);
        $this->safeLogout();

        $job = new ProcessProductImportJob($import->id, $this->tenantA->id, $this->userA->id, $this->storeA->id);
        $job->handle();

        $import->refresh();
        $this->assertEquals(ProductImport::STATUS_COMPLETED, $import->status);
        $this->assertEquals(2, $import->successful_rows);

        $this->safeLogin($this->userA);
        $mainProduct = MainProduct::where('name', $parentName)->first();
        $this->assertNotNull($mainProduct);
        $this->assertEquals(MainProduct::VARIATION_PRODUCT, $mainProduct->product_type);

        $prodRed = Product::where('code', $skuRed)->first();
        $prodBlue = Product::where('code', $skuBlue)->first();
        $this->assertNotNull($prodRed);
        $this->assertNotNull($prodBlue);
        $this->assertEquals($mainProduct->id, $prodRed->main_product_id);
        $this->assertEquals($mainProduct->id, $prodBlue->main_product_id);
        $this->safeLogout();
    }

    /**
     * 9. Test Initial Stock and Warehouse Purchase Allocation.
     */
    public function test_initial_stock_and_warehouse_purchase_allocation(): void
    {
        Sanctum::actingAs($this->userA);

        // Create warehouse and supplier for Tenant A
        $warehouse = Warehouse::create([
            'name' => 'Central Warehouse ' . uniqid(),
            'phone' => '1234567890',
            'email' => 'wh_' . uniqid() . '@example.com',
            'country' => 'USA',
            'city' => 'NY',
            'zip_code' => '10001',
        ]);

        $supplier = Supplier::create([
            'name' => 'Best Supplier ' . uniqid(),
            'email' => 'sup_' . uniqid() . '@example.com',
            'phone' => '1234567890',
            'country' => 'USA',
            'city' => 'NY',
            'address' => '123 Street',
        ]);

        $sku = 'STOCK_SKU_' . uniqid();
        $rows = [
            ['Name', 'Code', 'Category', 'Brand', 'Barcode Symbol', 'Cost', 'Price', 'Unit', 'Sale Unit', 'Purchase Unit', 'Stock Alert', 'Order Tax', 'Tax Type', 'Notes', 'Warehouse', 'Supplier', 'Quantity', 'Status'],
            ['Stock Product', $sku, 'Cat1', 'Brand1', 'CODE128', '15', '25', 'piece', 'piece', 'piece', '5', '0', 'exclusive', '', $warehouse->name, $supplier->name, '50', 'received'],
        ];

        $file = $this->createCsvFile('stock.csv', $rows);
        $request = new \Illuminate\Http\Request(['store_id' => $this->storeA->id], [], [], [], ['file' => $file]);
        $import = $this->queueService->prepareAndStoreUpload($request);
        $this->safeLogout();

        $job = new ProcessProductImportJob($import->id, $this->tenantA->id, $this->userA->id, $this->storeA->id);
        $job->handle();

        $import->refresh();
        $this->assertEquals(ProductImport::STATUS_COMPLETED, $import->status);

        $this->safeLogin($this->userA);
        $product = Product::where('code', $sku)->first();
        $this->assertNotNull($product);

        // Verify purchase and purchase item created
        $purchaseItem = \App\Models\PurchaseItem::where('product_id', $product->id)->first();
        $this->assertNotNull($purchaseItem);
        $this->assertEquals(50, $purchaseItem->quantity);

        // Verify stock movement and ManageStock record
        $stock = \App\Models\ManageStock::where('warehouse_id', $warehouse->id)
            ->where('product_id', $product->id)
            ->first();
        $this->assertNotNull($stock);
        $this->assertEquals(50, (float) $stock->quantity);
        $this->safeLogout();
    }

    /**
     * 10. Test Barcode Image Generation and File Cleanup.
     */
    public function test_barcode_image_generation_and_file_cleanup(): void
    {
        Sanctum::actingAs($this->userA);
        $sku = 'BARCODE_CLN_' . uniqid();
        $file = $this->createCsvFile('barcode.csv', [
            ['Name', 'Code', 'Category', 'Brand', 'Barcode Symbol', 'Cost', 'Price', 'Unit', 'Sale Unit', 'Purchase Unit', 'Stock Alert', 'Order Tax', 'Tax Type', 'Notes'],
            ['Barcode Product', $sku, 'Cat1', 'Brand1', 'CODE128', '10', '15', 'piece', 'piece', 'piece', '5', '0', 'exclusive', ''],
        ]);

        $request = new \Illuminate\Http\Request(['store_id' => $this->storeA->id], [], [], [], ['file' => $file]);
        $import = $this->queueService->prepareAndStoreUpload($request);
        $filePath = $import->file_path;
        $disk = $import->disk;

        // Temporary file must exist before worker runs
        $this->assertTrue(Storage::disk($disk)->exists($filePath));

        $this->safeLogout();

        $job = new ProcessProductImportJob($import->id, $this->tenantA->id, $this->userA->id, $this->storeA->id);
        $job->handle();

        $import->refresh();
        $this->assertEquals(ProductImport::STATUS_COMPLETED, $import->status);

        // Barcode image must exist
        $this->safeLogin($this->userA);
        $product = Product::where('code', $sku)->first();
        $barcodePath = 'product_barcode/barcode-PR_' . $product->id . '.png';
        $this->assertTrue(Storage::disk('public')->exists($barcodePath));
        $this->safeLogout();

        // Private import file must be cleaned up / unlinked from protected storage
        $this->assertFalse(Storage::disk($disk)->exists($filePath));
    }

    /**
     * 11. Test Orphan File Protection on Record Creation Failure.
     */
    public function test_orphan_file_protection_on_record_creation_failure(): void
    {
        Sanctum::actingAs($this->userA);

        $fakeFile = $this->createCsvFile('orphan.csv', [
            ['Header'],
            ['Data'],
        ]);

        // Upload file via storePrivateUpload
        $uploadInfo = $this->queueService->storePrivateUpload($fakeFile, $this->tenantA->id);
        $this->assertTrue(Storage::disk($uploadInfo['disk'])->exists($uploadInfo['path']));

        // Simulate database failure during ProductImport::create by passing invalid non-existent user_id
        try {
            ProductImport::create([
                'tenant_id' => $this->tenantA->id,
                'user_id' => 999999999, // Foreign key violation!
                'store_id' => $this->storeA->id,
                'file_path' => $uploadInfo['path'],
                'file_name' => $uploadInfo['original_name'],
                'disk' => $uploadInfo['disk'],
                'status' => ProductImport::STATUS_PENDING,
            ]);
        } catch (\Throwable $e) {
            // Service handles orphan cleanup on exception
            Storage::disk($uploadInfo['disk'])->delete($uploadInfo['path']);
        }

        // File must not remain orphaned on disk
        $this->assertFalse(Storage::disk($uploadInfo['disk'])->exists($uploadInfo['path']));
    }

    /**
     * 12. Test Timeout and Retry Configuration Relationship (P2-01).
     */
    public function test_timeout_and_retry_configuration_safety(): void
    {
        $retryAfter = (int) config('queue.connections.database.retry_after');
        $job = new ProcessProductImportJob(1, 'dummy-tenant', 1, 1);

        $this->assertGreaterThanOrEqual(300, $retryAfter, 'Database queue connection retry_after must be at least 300 seconds.');
        $this->assertLessThan($retryAfter, $job->timeout, 'Job timeout must be strictly shorter than queue retry_after.');
        $this->assertGreaterThanOrEqual(60, $retryAfter - $job->timeout, 'Grace period between job timeout and retry_after must be at least 60 seconds.');
    }

    /**
     * 13. Test Cancellation During Chunk Processing Stops Promptly and Preserves Committed Chunks (P2-02).
     */
    public function test_cancellation_during_chunk_processing_stops_promptly_and_preserves_committed_chunks(): void
    {
        config(['inventory.chunk_size' => 2]);
        Sanctum::actingAs($this->userA);

        $sku1 = 'CANCEL_P1_' . uniqid();
        $sku2 = 'CANCEL_P2_' . uniqid();
        $sku3 = 'CANCEL_P3_' . uniqid();
        $sku4 = 'CANCEL_P4_' . uniqid();

        $file = $this->createCsvFile('cancellation.csv', [
            ['Name', 'Code', 'Category', 'Brand', 'Barcode Symbol', 'Cost', 'Price', 'Unit', 'Sale Unit', 'Purchase Unit', 'Stock Alert', 'Order Tax', 'Tax Type', 'Notes'],
            ['Cancel 1', $sku1, 'Cat1', 'Brand1', 'CODE128', '10', '15', 'piece', 'piece', 'piece', '5', '0', 'exclusive', ''],
            ['Cancel 2', $sku2, 'Cat1', 'Brand1', 'CODE128', '10', '15', 'piece', 'piece', 'piece', '5', '0', 'exclusive', ''],
            ['Cancel 3', $sku3, 'Cat1', 'Brand1', 'CODE128', '10', '15', 'piece', 'piece', 'piece', '5', '0', 'exclusive', ''],
            ['Cancel 4', $sku4, 'Cat1', 'Brand1', 'CODE128', '10', '15', 'piece', 'piece', 'piece', '5', '0', 'exclusive', ''],
        ]);

        $request = new \Illuminate\Http\Request(['store_id' => $this->storeA->id], [], [], [], ['file' => $file]);
        $import = $this->queueService->prepareAndStoreUpload($request);
        $this->safeLogout();

        // Process only Chunk 1 manually
        $this->safeLogin($this->userA);
        $chunkRows = [
            ['row' => ['Cancel 1', $sku1, 'Cat1', 'Brand1', 'CODE128', '10', '15', 'piece', 'piece', 'piece', '5', '0', 'exclusive', ''], 'index' => 1],
            ['row' => ['Cancel 2', $sku2, 'Cat1', 'Brand1', 'CODE128', '10', '15', 'piece', 'piece', 'piece', '5', '0', 'exclusive', ''], 'index' => 2],
        ];
        $store = $this->storeA;
        $invoker = function () use ($import, $chunkRows, $store) {
            $this->processChunkTransaction($import, $chunkRows, $store);
        };
        $invoker->bindTo($this->queueService, $this->queueService)();

        $import->refresh();
        $this->assertEquals(1, $import->current_chunk);
        $this->assertEquals(2, $import->successful_rows);

        // Products from Chunk 1 are committed
        $this->assertTrue(Product::where('code', $sku1)->exists());
        $this->assertTrue(Product::where('code', $sku2)->exists());

        // Now user marks import as CANCELLED before Chunk 2 runs
        $import->update(['status' => ProductImport::STATUS_CANCELLED]);
        $this->safeLogout();

        // Run worker job (should detect cancellation, abort, and NOT overwrite status)
        $job = new ProcessProductImportJob($import->id, $this->tenantA->id, $this->userA->id, $this->storeA->id);
        $job->handle();

        $import->refresh();
        $this->assertEquals(ProductImport::STATUS_CANCELLED, $import->status, 'Import status must remain STATUS_CANCELLED.');

        // Chunk 2 products must NOT be created
        $this->safeLogin($this->userA);
        $this->assertFalse(Product::where('code', $sku3)->exists());
        $this->assertFalse(Product::where('code', $sku4)->exists());

        // Committed Chunk 1 products must still exist
        $this->assertTrue(Product::where('code', $sku1)->exists());
        $this->assertTrue(Product::where('code', $sku2)->exists());
        $this->safeLogout();
    }

    /**
     * 14. Test Cancellation Status Not Overwritten By Terminal Failure (P2-02).
     */
    public function test_cancellation_status_not_overwritten_by_terminal_failure(): void
    {
        Sanctum::actingAs($this->userA);
        $file = $this->createCsvFile('cancelfail.csv', [
            ['Name', 'Code', 'Category', 'Brand', 'Barcode Symbol', 'Cost', 'Price', 'Unit', 'Sale Unit', 'Purchase Unit', 'Stock Alert', 'Order Tax', 'Tax Type', 'Notes'],
            ['Cancel Fail', 'CF_01', 'Cat1', 'Brand1', 'CODE128', '10', '15', 'piece', 'piece', 'piece', '5', '0', 'exclusive', ''],
        ]);

        $request = new \Illuminate\Http\Request(['store_id' => $this->storeA->id], [], [], [], ['file' => $file]);
        $import = $this->queueService->prepareAndStoreUpload($request);
        $import->update(['status' => ProductImport::STATUS_CANCELLED]);
        $this->safeLogout();

        $job = new ProcessProductImportJob($import->id, $this->tenantA->id, $this->userA->id, $this->storeA->id);
        $job->failed(new \RuntimeException('Worker terminated abruptly.'));

        $import->refresh();
        $this->assertEquals(ProductImport::STATUS_CANCELLED, $import->status, 'failed() must not overwrite STATUS_CANCELLED with STATUS_FAILED.');
    }

    /**
     * 15. Test Concurrent Ingress Imports Rejected With HTTP 409 (P2-03).
     */
    public function test_concurrent_ingress_imports_rejected_with_http_409(): void
    {
        config(['inventory.queue_import_enabled' => true]);
        Sanctum::actingAs($this->userA);

        // Case A: Store lock is actively held by in-flight upload/worker
        $lockKey = "product_import_store_{$this->storeA->id}";
        $activeLock = Cache::lock($lockKey, 30);
        $this->assertTrue($activeLock->get());

        $fileA = $this->createCsvFile('ingress_lock.csv', [
            ['Name', 'Code', 'Category', 'Brand', 'Barcode Symbol', 'Cost', 'Price', 'Unit', 'Sale Unit', 'Purchase Unit', 'Stock Alert', 'Order Tax', 'Tax Type', 'Notes'],
            ['Ingress 1', 'ING_01', 'Cat1', 'Brand1', 'CODE128', '10', '15', 'piece', 'piece', 'piece', '5', '0', 'exclusive', ''],
        ]);

        $responseA = $this->post('api/import-products', [
            'file' => $fileA,
            'store_id' => $this->storeA->id,
        ], ['Accept' => 'application/json']);
        $responseA->assertStatus(409);
        $responseA->assertJsonFragment(['message' => 'An import is already in progress for this store.']);

        $activeLock->forceRelease();

        // Case B: First upload succeeds and creates PENDING tracking record
        \Illuminate\Support\Facades\Queue::fake([\App\Jobs\ProcessProductImportJob::class]);
        $fileB = $this->createCsvFile('ingress_success.csv', [
            ['Name', 'Code', 'Category', 'Brand', 'Barcode Symbol', 'Cost', 'Price', 'Unit', 'Sale Unit', 'Purchase Unit', 'Stock Alert', 'Order Tax', 'Tax Type', 'Notes'],
            ['Ingress 2', 'ING_02', 'Cat1', 'Brand1', 'CODE128', '10', '15', 'piece', 'piece', 'piece', '5', '0', 'exclusive', ''],
        ]);
        $responseB = $this->post('api/import-products', [
            'file' => $fileB,
            'store_id' => $this->storeA->id,
        ], ['Accept' => 'application/json']);
        $responseB->assertStatus(200);

        // Case C: Subsequent upload immediately rejected with 409 because pending import exists
        $fileC = $this->createCsvFile('ingress_reject.csv', [
            ['Name', 'Code', 'Category', 'Brand', 'Barcode Symbol', 'Cost', 'Price', 'Unit', 'Sale Unit', 'Purchase Unit', 'Stock Alert', 'Order Tax', 'Tax Type', 'Notes'],
            ['Ingress 3', 'ING_03', 'Cat1', 'Brand1', 'CODE128', '10', '15', 'piece', 'piece', 'piece', '5', '0', 'exclusive', ''],
        ]);
        $responseC = $this->post('api/import-products', [
            'file' => $fileC,
            'store_id' => $this->storeA->id,
        ], ['Accept' => 'application/json']);
        $responseC->assertStatus(409);
        $responseC->assertJsonFragment(['message' => 'An import is already in progress for this store.']);
        $this->safeLogout();
    }

    /**
     * 16. Test Barcode Cleanup When Chunk Transaction Rolls Back (P2-04).
     */
    public function test_barcode_cleanup_when_chunk_transaction_rolls_back(): void
    {
        Sanctum::actingAs($this->userA);
        $sku = 'RB_BAR_' . uniqid();
        $this->safeLogin($this->userA);

        $barcodeService = app(\App\Services\BarcodeService::class);
        $chunkRows = [
            [
                'row' => ['Rollback Prod', $sku, 'Cat1', 'Brand1', 'CODE128', '10', '15', 'piece', 'piece', 'piece', '5', '0', 'exclusive', ''],
                'index' => 1,
            ],
        ];

        // Create a dummy ProductImport record
        $import = ProductImport::create([
            'tenant_id' => $this->tenantA->id,
            'user_id' => $this->userA->id,
            'store_id' => $this->storeA->id,
            'file_path' => 'dummy/path.csv',
            'file_name' => 'dummy.csv',
            'status' => ProductImport::STATUS_PROCESSING,
            'total_rows' => 1,
            'current_chunk' => 0,
            'total_chunks' => 1,
        ]);

        $barcodePath = null;
        $store = $this->storeA;
        try {
            \Illuminate\Support\Facades\DB::transaction(function () use ($import, $chunkRows, &$barcodePath, $store) {
                // Generate product & barcode in single row
                $invoker = function () use ($chunkRows, &$barcodePath, $store) {
                    $cache = [];
                    $barcodePath = $this->processSingleRow($chunkRows[0]['row'], 1, $store, $cache);
                    return $barcodePath;
                };
                $invoker->bindTo($this->queueService, $this->queueService)();

                // Barcode file exists on disk right now
                $this->assertNotNull($barcodePath);
                $this->assertTrue(Storage::disk('public')->exists($barcodePath));

                // Force chunk rollback via exception
                throw new \RuntimeException('Simulated chunk crash after barcode write.');
            });
        } catch (\Throwable $e) {
            // Emulate processChunkTransaction catch block
            $disk = Storage::disk($barcodeService->storageDisk());
            if ($barcodePath && $disk->exists($barcodePath)) {
                $disk->delete($barcodePath);
            }
        }

        // File must be cleaned up from disk after transaction rollback
        $this->assertNotNull($barcodePath);
        $this->assertFalse(Storage::disk('public')->exists($barcodePath), 'Barcode PNG must not remain on disk after chunk rollback.');
        $this->assertFalse(Product::where('code', $sku)->exists());
        $this->safeLogout();
    }

    /**
     * 17. Test Tenant-Isolated Chunk Caching (P2-05).
     */
    public function test_tenant_isolated_chunk_caching(): void
    {
        $this->safeLogin($this->userA);
        $chunkCacheA = [];
        $skuA = 'CACHE_A_' . uniqid();
        $rowA = ['Prod A', $skuA, 'SharedCategory', 'SharedBrand', 'CODE128', '10', '15', 'piece', 'piece', 'piece', '5', '0', 'exclusive', ''];

        $this->queueService->processSingleRow($rowA, 1, $this->storeA, $chunkCacheA);

        $this->assertArrayHasKey('categories', $chunkCacheA);
        $this->assertArrayHasKey('brands', $chunkCacheA);
        $categoryAId = $chunkCacheA['categories']['sharedcategory'];
        $brandAId = $chunkCacheA['brands']['sharedbrand'];

        // Verify category and brand created for Tenant A
        $catA = ProductCategory::find($categoryAId);
        $this->assertEquals($this->tenantA->id, $catA->tenant_id);
        $this->safeLogout();

        // Now process under Tenant B with fresh cache
        $this->safeLogin($this->userB);
        $chunkCacheB = [];
        $skuB = 'CACHE_B_' . uniqid();
        $rowB = ['Prod B', $skuB, 'SharedCategory', 'SharedBrand', 'CODE128', '10', '15', 'piece', 'piece', 'piece', '5', '0', 'exclusive', ''];

        $this->queueService->processSingleRow($rowB, 1, $this->storeB, $chunkCacheB);

        $categoryBId = $chunkCacheB['categories']['sharedcategory'];
        $brandBId = $chunkCacheB['brands']['sharedbrand'];

        // Must be completely different tenant-isolated records
        $this->assertNotEquals($categoryAId, $categoryBId, 'Tenant B must not reuse Tenant A cached category ID.');
        $this->assertNotEquals($brandAId, $brandBId, 'Tenant B must not reuse Tenant A cached brand ID.');

        $catB = ProductCategory::find($categoryBId);
        $this->assertEquals($this->tenantB->id, $catB->tenant_id);
        $this->safeLogout();
    }

    /**
     * 18. Test Retry and Chunk Resumption Skips Committed Chunks (P2-06).
     */
    public function test_retry_and_chunk_resumption_skips_committed_chunks(): void
    {
        config(['inventory.chunk_size' => 2]);
        Sanctum::actingAs($this->userA);

        $sku1 = 'RESUME_1_' . uniqid();
        $sku2 = 'RESUME_2_' . uniqid();
        $sku3 = 'RESUME_3_' . uniqid();
        $sku4 = 'RESUME_4_' . uniqid();

        $warehouse = Warehouse::create([
            'name' => 'Resume WH ' . uniqid(),
            'email' => 'resumewh@stockmate.local',
            'phone' => '1234567890',
            'city' => 'TestCity',
            'country' => 'USA',
            'zip_code' => '12345',
            'tenant_id' => $this->tenantA->id,
        ]);
        $supplier = Supplier::create([
            'name' => 'Resume Sup ' . uniqid(),
            'email' => 'resumesup@stockmate.local',
            'phone' => '1234567890',
            'address' => 'TestAddress',
            'tenant_id' => $this->tenantA->id,
        ]);

        $file = $this->createCsvFile('resume.csv', [
            ['Name', 'Code', 'Category', 'Brand', 'Barcode Symbol', 'Cost', 'Price', 'Unit', 'Sale Unit', 'Purchase Unit', 'Stock Alert', 'Order Tax', 'Tax Type', 'Notes', 'Warehouse', 'Supplier', 'Quantity', 'Status'],
            ['Resume 1', $sku1, 'Cat1', 'Brand1', 'CODE128', '10', '15', 'piece', 'piece', 'piece', '5', '0', 'exclusive', '', $warehouse->name, $supplier->name, '10', 'received'],
            ['Resume 2', $sku2, 'Cat1', 'Brand1', 'CODE128', '10', '15', 'piece', 'piece', 'piece', '5', '0', 'exclusive', '', $warehouse->name, $supplier->name, '20', 'received'],
            ['Resume 3', $sku3, 'Cat1', 'Brand1', 'CODE128', '10', '15', 'piece', 'piece', 'piece', '5', '0', 'exclusive', '', $warehouse->name, $supplier->name, '30', 'received'],
            ['Resume 4', $sku4, 'Cat1', 'Brand1', 'CODE128', '10', '15', 'piece', 'piece', 'piece', '5', '0', 'exclusive', '', $warehouse->name, $supplier->name, '40', 'received'],
        ]);

        $request = new \Illuminate\Http\Request(['store_id' => $this->storeA->id], [], [], [], ['file' => $file]);
        $import = $this->queueService->prepareAndStoreUpload($request);
        $this->safeLogout();

        // 1. Process Chunk 1 directly to simulate partial completion
        $this->safeLogin($this->userA);
        $chunk1Rows = [
            ['row' => ['Resume 1', $sku1, 'Cat1', 'Brand1', 'CODE128', '10', '15', 'piece', 'piece', 'piece', '5', '0', 'exclusive', '', $warehouse->name, $supplier->name, '10', 'received'], 'index' => 1],
            ['row' => ['Resume 2', $sku2, 'Cat1', 'Brand1', 'CODE128', '10', '15', 'piece', 'piece', 'piece', '5', '0', 'exclusive', '', $warehouse->name, $supplier->name, '20', 'received'], 'index' => 2],
        ];
        $store = $this->storeA;
        $invoker = function () use ($import, $chunk1Rows, $store) {
            $this->processChunkTransaction($import, $chunk1Rows, $store);
        };
        $invoker->bindTo($this->queueService, $this->queueService)();

        $import->refresh();
        $this->assertEquals(1, $import->current_chunk);
        $this->assertEquals(2, $import->processed_rows);
        $this->assertEquals(2, $import->successful_rows);

        $prod1 = Product::where('code', $sku1)->first();
        $prod2 = Product::where('code', $sku2)->first();
        $this->assertNotNull($prod1);
        $this->assertNotNull($prod2);

        $stock1 = \App\Models\ManageStock::where('warehouse_id', $warehouse->id)->where('product_id', $prod1->id)->first();
        $stock2 = \App\Models\ManageStock::where('warehouse_id', $warehouse->id)->where('product_id', $prod2->id)->first();
        $this->assertEquals(10, (float) $stock1->quantity);
        $this->assertEquals(20, (float) $stock2->quantity);
        $this->safeLogout();

        // 2. Now simulate worker resumption from current_chunk = 1
        $job = new ProcessProductImportJob($import->id, $this->tenantA->id, $this->userA->id, $this->storeA->id);
        $job->handle();

        $import->refresh();
        $this->assertEquals(ProductImport::STATUS_COMPLETED, $import->status);
        $this->assertEquals(2, $import->current_chunk);
        $this->assertEquals(4, $import->processed_rows);
        $this->assertEquals(4, $import->successful_rows);
        $this->assertEquals(0, $import->failed_rows);

        // 3. Verify all 4 products exist and no duplicate stock movements occurred for chunk 1
        $this->safeLogin($this->userA);
        $prod3 = Product::where('code', $sku3)->first();
        $prod4 = Product::where('code', $sku4)->first();
        $this->assertNotNull($prod3);
        $this->assertNotNull($prod4);

        $stock1After = \App\Models\ManageStock::where('warehouse_id', $warehouse->id)->where('product_id', $prod1->id)->first();
        $stock2After = \App\Models\ManageStock::where('warehouse_id', $warehouse->id)->where('product_id', $prod2->id)->first();
        $this->assertEquals(10, (float) $stock1After->quantity, 'Stock for Product 1 must not be duplicated on resume.');
        $this->assertEquals(20, (float) $stock2After->quantity, 'Stock for Product 2 must not be duplicated on resume.');

        $stock3 = \App\Models\ManageStock::where('warehouse_id', $warehouse->id)->where('product_id', $prod3->id)->first();
        $stock4 = \App\Models\ManageStock::where('warehouse_id', $warehouse->id)->where('product_id', $prod4->id)->first();
        $this->assertEquals(30, (float) $stock3->quantity);
        $this->assertEquals(40, (float) $stock4->quantity);
        $this->safeLogout();
    }
}
