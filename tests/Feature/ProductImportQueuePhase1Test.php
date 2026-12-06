<?php

namespace Tests\Feature;

use App\Models\BaseUnit;
use App\Models\MultiTenant;
use App\Models\Permission;
use App\Models\Plan;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductImport;
use App\Models\ProductImportError;
use App\Models\Role;
use App\Models\Store;
use App\Models\Subscription;
use App\Models\Unit;
use App\Models\User;
use App\Models\UserStore;
use App\Services\ProductImportQueueService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProductImportQueuePhase1Test extends TestCase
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

    protected function setUp(): void
    {
        parent::setUp();

        [$this->userA, $this->storeA, $this->tenantA] = $this->createTenantAdmin('TenantA');
        [$this->userB, $this->storeB, $this->tenantB] = $this->createTenantAdmin('TenantB');
        $this->queueService = app(ProductImportQueueService::class);
    }

    /**
     * Helper to create a fake CSV file with given rows.
     */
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
     * 1. Test Feature Flag Disabled: Preserves existing synchronous import workflow.
     */
    public function test_feature_flag_disabled_preserves_existing_synchronous_import(): void
    {
        config(['inventory.queue_import_enabled' => false]);
        Sanctum::actingAs($this->userA);

        // Ensure prerequisite base units and units exist
        $baseUnit = BaseUnit::firstOrCreate(['name' => 'piece']);
        Unit::firstOrCreate(
            ['name' => 'piece', 'base_unit' => $baseUnit->id],
            ['short_name' => 'pc', 'tenant_id' => $this->tenantA->id]
        );

        $sku = 'SYNC_' . uniqid();
        $csvRows = [
            // Header
            ['Name', 'Code', 'Category', 'Brand', 'Barcode Symbol', 'Cost', 'Price', 'Unit', 'Sale Unit', 'Purchase Unit', 'Stock Alert', 'Order Tax', 'Tax Type', 'Notes'],
            // Data row
            ['Sync Product ' . $sku, $sku, 'General', 'BrandX', 'CODE128', '10.00', '15.00', 'piece', 'piece', 'piece', '5', '0', 'exclusive', 'Initial stock'],
        ];
        $file = $this->createCsvFile('sync_products.csv', $csvRows);

        $response = $this->post('api/import-products', [
            'file' => $file,
            'store_id' => $this->storeA->id,
        ], ['Accept' => 'application/json']);

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
            'message' => 'Products imported successfully',
        ]);

        // Verify product was created synchronously
        $this->assertTrue(Product::where('code', $sku)->exists());

        // Verify no ProductImport queue tracking record was created
        $this->assertDatabaseMissing('product_imports', [
            'user_id' => $this->userA->id,
        ]);
    }

    /**
     * 2. Test Feature Flag Enabled: Queues import and creates tracking record.
     */
    public function test_feature_flag_enabled_queues_import_and_creates_tracking_record(): void
    {
        \Illuminate\Support\Facades\Queue::fake([\App\Jobs\ProcessProductImportJob::class]);
        config(['inventory.queue_import_enabled' => true]);
        Sanctum::actingAs($this->userA);

        $csvRows = [
            ['Name', 'Code', 'Category', 'Brand', 'Barcode Symbol', 'Cost', 'Price', 'Unit', 'Sale Unit', 'Purchase Unit'],
            ['Row 1', 'SKU1', 'Cat1', 'Brand1', 'CODE128', '10', '15', 'piece', 'piece', 'piece'],
            ['Row 2', 'SKU2', 'Cat1', 'Brand1', 'CODE128', '10', '15', 'piece', 'piece', 'piece'],
            ['Row 3', 'SKU3', 'Cat1', 'Brand1', 'CODE128', '10', '15', 'piece', 'piece', 'piece'],
        ];
        $file = $this->createCsvFile('queue_test.csv', $csvRows);

        $response = $this->post('api/import-products', [
            'file' => $file,
            'store_id' => $this->storeA->id,
        ], ['Accept' => 'application/json']);

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
            'message' => 'Product import queued successfully',
            'data' => [
                'status' => ProductImport::STATUS_PENDING,
                'total_rows' => 3,
                'total_chunks' => 1,
                'queued' => true,
            ],
        ]);

        $importId = $response->json('data.import_id');
        $this->assertNotNull($importId);

        $this->assertDatabaseHas('product_imports', [
            'id' => $importId,
            'tenant_id' => $this->tenantA->id,
            'user_id' => $this->userA->id,
            'store_id' => $this->storeA->id,
            'status' => ProductImport::STATUS_PENDING,
            'total_rows' => 3,
            'processed_rows' => 0,
            'successful_rows' => 0,
            'failed_rows' => 0,
        ]);
    }

    /**
     * 3. Test Authorized Store Access: Succeeded when passing assigned store_id.
     */
    public function test_authorized_store_access_succeeds(): void
    {
        config(['inventory.queue_import_enabled' => true]);
        Sanctum::actingAs($this->userA);

        $file = $this->createCsvFile('auth_store.csv', [
            ['Header'],
            ['Row 1'],
        ]);

        $response = $this->post('api/import-products', [
            'file' => $file,
            'store_id' => $this->storeA->id,
        ], ['Accept' => 'application/json']);

        $response->assertStatus(200);
        $this->assertEquals($this->storeA->id, ProductImport::latest('id')->first()->store_id);
    }

    /**
     * 4. Test Cross-Store Access Rejection: Access to Store B by User A is rejected with HTTP 403.
     */
    public function test_cross_store_access_rejection(): void
    {
        config(['inventory.queue_import_enabled' => true]);
        Sanctum::actingAs($this->userA);

        $file = $this->createCsvFile('cross_store.csv', [
            ['Header'],
            ['Row 1'],
        ]);

        $response = $this->post('api/import-products', [
            'file' => $file,
            'store_id' => $this->storeB->id, // Store belonging to Tenant B
        ], ['Accept' => 'application/json']);

        $response->assertStatus(403);
        $response->assertJson([
            'success' => false,
            'message' => 'User is not authorized for the requested store.',
        ]);
    }

    /**
     * 5. Test Auto Store Resolution: When store_id is omitted, auto-resolves primary store.
     */
    public function test_auto_store_resolution_when_store_id_omitted(): void
    {
        config(['inventory.queue_import_enabled' => true]);
        Sanctum::actingAs($this->userA);

        $file = $this->createCsvFile('auto_store.csv', [
            ['Header'],
            ['Row 1'],
        ]);

        $response = $this->post('api/import-products', [
            'file' => $file,
            // store_id omitted
        ], ['Accept' => 'application/json']);

        $response->assertStatus(200);
        $import = ProductImport::latest('id')->first();
        $this->assertEquals($this->storeA->id, $import->store_id);
    }

    /**
     * 6. Test Cross-Tenant Record Isolation: Tenant A cannot see Tenant B's ProductImport records.
     */
    public function test_cross_tenant_record_isolation(): void
    {
        // Create an import record for Tenant A
        $importA = ProductImport::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA->id,
            'user_id' => $this->userA->id,
            'store_id' => $this->storeA->id,
            'file_path' => 'tenantA/imports/products/test.csv',
            'file_name' => 'test_a.csv',
            'disk' => 'local_protected',
            'status' => ProductImport::STATUS_PENDING,
            'total_rows' => 10,
        ]);

        // Create an import record for Tenant B
        $importB = ProductImport::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantB->id,
            'user_id' => $this->userB->id,
            'store_id' => $this->storeB->id,
            'file_path' => 'tenantB/imports/products/test.csv',
            'file_name' => 'test_b.csv',
            'disk' => 'local_protected',
            'status' => ProductImport::STATUS_PENDING,
            'total_rows' => 20,
        ]);

        // Authenticate as User A
        Auth::login($this->userA);
        $visibleImportsUserA = ProductImport::pluck('id')->toArray();
        $this->assertContains($importA->id, $visibleImportsUserA);
        $this->assertNotContains($importB->id, $visibleImportsUserA);
        Auth::logout();

        // Authenticate as User B
        Auth::login($this->userB);
        $visibleImportsUserB = ProductImport::pluck('id')->toArray();
        $this->assertContains($importB->id, $visibleImportsUserB);
        $this->assertNotContains($importA->id, $visibleImportsUserB);
        Auth::logout();
    }

    /**
     * 7. Test Error Record Isolation: ProductImportError records are isolated per tenant.
     */
    public function test_error_record_isolation(): void
    {
        $importA = ProductImport::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA->id,
            'user_id' => $this->userA->id,
            'store_id' => $this->storeA->id,
            'file_path' => 'tenantA/test.csv',
            'file_name' => 'test_a.csv',
            'status' => ProductImport::STATUS_FAILED,
        ]);

        $importB = ProductImport::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantB->id,
            'user_id' => $this->userB->id,
            'store_id' => $this->storeB->id,
            'file_path' => 'tenantB/test.csv',
            'file_name' => 'test_b.csv',
            'status' => ProductImport::STATUS_FAILED,
        ]);

        $errorA = ProductImportError::withoutGlobalScopes()->create([
            'product_import_id' => $importA->id,
            'tenant_id' => $this->tenantA->id,
            'row_number' => 2,
            'sku' => 'SKU_ERR_A',
            'product_name' => 'Invalid Product A',
            'errors' => ['price' => ['Price is required']],
        ]);

        $errorB = ProductImportError::withoutGlobalScopes()->create([
            'product_import_id' => $importB->id,
            'tenant_id' => $this->tenantB->id,
            'row_number' => 3,
            'sku' => 'SKU_ERR_B',
            'product_name' => 'Invalid Product B',
            'errors' => ['cost' => ['Cost must be numeric']],
        ]);

        Auth::login($this->userA);
        $visibleErrorsA = ProductImportError::pluck('id')->toArray();
        $this->assertContains($errorA->id, $visibleErrorsA);
        $this->assertNotContains($errorB->id, $visibleErrorsA);
        Auth::logout();

        Auth::login($this->userB);
        $visibleErrorsB = ProductImportError::pluck('id')->toArray();
        $this->assertContains($errorB->id, $visibleErrorsB);
        $this->assertNotContains($errorA->id, $visibleErrorsB);
        Auth::logout();
    }

    /**
     * 8. Test Upload Validation: Rejects invalid file types with HTTP 422.
     */
    public function test_upload_validation_rejects_invalid_file_type(): void
    {
        config(['inventory.queue_import_enabled' => true]);
        Sanctum::actingAs($this->userA);

        $fakePdf = UploadedFile::fake()->create('malicious.pdf', 100, 'application/pdf');

        $response = $this->post('api/import-products', [
            'file' => $fakePdf,
            'store_id' => $this->storeA->id,
        ], ['Accept' => 'application/json']);

        $response->assertStatus(422);
        $response->assertJson([
            'success' => false,
            'message' => 'The file field must be a file of type: csv, txt, xlsx, xls.',
        ]);
    }

    /**
     * 9. Test Private File Ownership and Storage Path: File is stored on protected disk.
     */
    public function test_private_file_ownership_and_storage_path(): void
    {
        \Illuminate\Support\Facades\Queue::fake([\App\Jobs\ProcessProductImportJob::class]);
        config(['inventory.queue_import_enabled' => true]);
        Sanctum::actingAs($this->userA);

        $file = $this->createCsvFile('secure_import.csv', [
            ['Name', 'Code'],
            ['Item 1', 'CODE01'],
        ]);

        $response = $this->post('api/import-products', [
            'file' => $file,
            'store_id' => $this->storeA->id,
        ], ['Accept' => 'application/json']);

        $response->assertStatus(200);
        $import = ProductImport::latest('id')->first();

        // Must be on protected disk
        $this->assertEquals('local_protected', $import->disk);

        // Path must be prefixed by tenant id
        $expectedTenantPrefix = preg_replace('/[^A-Za-z0-9_\-]/', '_', $this->tenantA->id);
        $this->assertStringStartsWith("{$expectedTenantPrefix}/imports/products/", $import->file_path);

        // Must exist on protected disk
        $this->assertTrue(Storage::disk('local_protected')->exists($import->file_path));

        // Must NOT be in public storage
        $this->assertFalse(Storage::disk('public')->exists($import->file_path));

        // Cleanup
        $this->queueService->cleanupImportFile($import);
        $this->assertFalse(Storage::disk('local_protected')->exists($import->file_path));
    }

    /**
     * 10. Test Cascade Deletion: Deleting ProductImport cascades to ProductImportError.
     */
    public function test_cascade_deletion_cleans_up_errors(): void
    {
        $import = ProductImport::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA->id,
            'user_id' => $this->userA->id,
            'store_id' => $this->storeA->id,
            'file_path' => 'tenantA/test.csv',
            'file_name' => 'test_a.csv',
            'status' => ProductImport::STATUS_FAILED,
        ]);

        $error = ProductImportError::withoutGlobalScopes()->create([
            'product_import_id' => $import->id,
            'tenant_id' => $this->tenantA->id,
            'row_number' => 2,
            'sku' => 'SKU_DEL',
            'product_name' => 'To Delete',
            'errors' => ['name' => ['Name required']],
        ]);

        $this->assertDatabaseHas('product_import_errors', ['id' => $error->id]);

        $import->delete();

        $this->assertDatabaseMissing('product_import_errors', ['id' => $error->id]);
    }
}
