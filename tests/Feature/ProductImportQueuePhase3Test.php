<?php

namespace Tests\Feature;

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
use App\Models\Role;
use App\Models\Store;
use App\Models\Subscription;
use App\Models\Unit;
use App\Models\User;
use App\Models\UserStore;
use App\Services\ProductImportQueueService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProductImportQueuePhase3Test extends TestCase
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

        return [$user, $store, $tenant];
    }

    protected function setUp(): void
    {
        parent::setUp();

        [$this->userA, $this->storeA, $this->tenantA] = $this->createTenantAdmin('TenantA_P3');
        [$this->userB, $this->storeB, $this->tenantB] = $this->createTenantAdmin('TenantB_P3');

        $this->queueService = app(ProductImportQueueService::class);
    }

    /**
     * Test 1: GET /api/import-products/active returns null when no active import exists.
     */
    public function test_get_active_import_returns_null_when_none_running(): void
    {
        Sanctum::actingAs($this->userA);

        $response = $this->getJson("/api/import-products/active?store_id={$this->storeA->id}");

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
            'data' => null,
        ]);
    }

    /**
     * Test 2: GET /api/import-products/active returns the active import when one is processing.
     */
    public function test_get_active_import_returns_active_import(): void
    {
        $import = ProductImport::create([
            'tenant_id' => $this->tenantA->id,
            'store_id' => $this->storeA->id,
            'user_id' => $this->userA->id,
            'file_path' => 'private/product_imports/test_active.csv',
            'file_name' => 'products_catalog.csv',
            'status' => ProductImport::STATUS_PROCESSING,
            'total_rows' => 100,
            'processed_rows' => 45,
            'successful_rows' => 40,
            'failed_rows' => 5,
            'started_at' => now(),
        ]);

        Sanctum::actingAs($this->userA);

        $response = $this->getJson("/api/import-products/active?store_id={$this->storeA->id}");

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
            'data' => [
                'id' => $import->id,
                'status' => ProductImport::STATUS_PROCESSING,
                'total_rows' => 100,
                'processed_rows' => 45,
                'successful_rows' => 40,
                'imported_rows' => 40,
                'failed_rows' => 5,
                'progress_percentage' => 45,
            ],
        ]);
    }

    /**
     * Test 3: GET /api/import-products/{id}/status returns calculated progress percentage and metrics.
     */
    public function test_get_import_status_returns_progress_and_metrics(): void
    {
        $import = ProductImport::create([
            'tenant_id' => $this->tenantA->id,
            'store_id' => $this->storeA->id,
            'user_id' => $this->userA->id,
            'file_path' => 'private/product_imports/test_status.csv',
            'file_name' => 'inventory_batch.csv',
            'status' => ProductImport::STATUS_PROCESSING,
            'total_rows' => 200,
            'processed_rows' => 150,
            'successful_rows' => 140,
            'failed_rows' => 10,
            'started_at' => now()->subMinutes(2),
        ]);

        Sanctum::actingAs($this->userA);

        $response = $this->getJson("/api/import-products/{$import->id}/status");

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
            'data' => [
                'id' => $import->id,
                'status' => ProductImport::STATUS_PROCESSING,
                'total_rows' => 200,
                'processed_rows' => 150,
                'successful_rows' => 140,
                'imported_rows' => 140,
                'failed_rows' => 10,
                'progress_percentage' => 75,
            ],
        ]);
    }

    /**
     * Test 4: GET /api/import-products/{id}/status blocks cross-tenant access.
     */
    public function test_get_import_status_tenant_isolation_forbidden(): void
    {
        $importA = ProductImport::create([
            'tenant_id' => $this->tenantA->id,
            'store_id' => $this->storeA->id,
            'user_id' => $this->userA->id,
            'file_path' => 'private/product_imports/tenant_a.csv',
            'file_name' => 'tenant_a_products.csv',
            'status' => ProductImport::STATUS_PROCESSING,
            'total_rows' => 50,
            'processed_rows' => 10,
            'successful_rows' => 10,
            'failed_rows' => 0,
        ]);

        // User B attempts to access User A's import status
        Sanctum::actingAs($this->userB);

        $response = $this->getJson("/api/import-products/{$importA->id}/status");

        $this->assertContains($response->status(), [403, 404]);
    }

    /**
     * Test 5: GET /api/import-products/{id}/status blocks cross-store access within the same tenant.
     */
    public function test_get_import_status_cross_store_forbidden(): void
    {
        // Create Store C under Tenant A without assigning User A
        $storeC = Store::create([
            'name' => 'Store C Unauthorized',
            'user_id' => $this->userA->id,
            'tenant_id' => $this->tenantA->id,
            'status' => 1,
        ]);

        $importC = ProductImport::create([
            'tenant_id' => $this->tenantA->id,
            'store_id' => $storeC->id,
            'user_id' => $this->userA->id,
            'file_path' => 'private/product_imports/store_c.csv',
            'file_name' => 'store_c.csv',
            'status' => ProductImport::STATUS_PENDING,
            'total_rows' => 10,
            'processed_rows' => 0,
            'successful_rows' => 0,
            'failed_rows' => 0,
        ]);

        // Create a restricted user who belongs ONLY to Store A
        $restrictedUser = User::withoutGlobalScope('tenant')->create([
            'first_name' => 'Restricted',
            'last_name' => 'User',
            'email' => 'restricted_' . uniqid() . '@stockmate.local',
            'phone' => (string) random_int(1000000000, 9999999999),
            'password' => Hash::make('Password@123'),
            'email_verified_at' => now(),
            'tenant_id' => $this->tenantA->id,
            'status' => 1,
        ]);
        $restrictedUser->assignRole(Role::ADMIN);
        $restrictedUser->givePermissionTo('manage_products');
        UserStore::create(['user_id' => $restrictedUser->id, 'store_id' => $this->storeA->id]);

        Sanctum::actingAs($restrictedUser);

        $response = $this->getJson("/api/import-products/{$importC->id}/status");

        $this->assertContains($response->status(), [403, 404]);
    }

    /**
     * Test 6: POST /api/import-products/{id}/cancel aborts in-flight import and releases lock.
     */
    public function test_cancel_import_aborts_and_releases_lock(): void
    {
        Storage::fake('private');
        Storage::disk('private')->put('product_imports/cancellable.csv', "name,code\ntest,123");

        $import = ProductImport::create([
            'tenant_id' => $this->tenantA->id,
            'store_id' => $this->storeA->id,
            'user_id' => $this->userA->id,
            'file_path' => 'product_imports/cancellable.csv',
            'file_name' => 'cancellable.csv',
            'status' => ProductImport::STATUS_PROCESSING,
            'total_rows' => 100,
            'processed_rows' => 20,
            'successful_rows' => 20,
            'failed_rows' => 0,
            'started_at' => now(),
        ]);

        // Place the store lock
        $lockKey = "product_import_store_{$this->storeA->id}";
        Cache::lock($lockKey, 300)->acquire();

        Sanctum::actingAs($this->userA);

        $response = $this->postJson("/api/import-products/{$import->id}/cancel");

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
            'data' => [
                'id' => $import->id,
                'status' => ProductImport::STATUS_CANCELLED,
            ],
        ]);

        $this->assertEquals(ProductImport::STATUS_CANCELLED, $import->fresh()->status);

        // Verify store lock was released and can be acquired again
        $canAcquire = Cache::lock($lockKey, 30)->acquire();
        $this->assertTrue($canAcquire);
        Cache::lock($lockKey)->forceRelease();
    }

    /**
     * Test 7: POST /api/import-products/{id}/cancel fails if import is already completed.
     */
    public function test_cancel_completed_import_returns_validation_error(): void
    {
        $import = ProductImport::create([
            'tenant_id' => $this->tenantA->id,
            'store_id' => $this->storeA->id,
            'user_id' => $this->userA->id,
            'file_path' => 'product_imports/completed.csv',
            'file_name' => 'completed.csv',
            'status' => ProductImport::STATUS_COMPLETED,
            'total_rows' => 100,
            'processed_rows' => 100,
            'successful_rows' => 100,
            'failed_rows' => 0,
            'completed_at' => now(),
        ]);

        Sanctum::actingAs($this->userA);

        $response = $this->postJson("/api/import-products/{$import->id}/cancel");

        $response->assertStatus(422);
        $response->assertJson([
            'success' => false,
        ]);
    }

    /**
     * Test 8: GET /api/import-products/{id}/errors returns paginated row-level error details.
     */
    public function test_get_import_errors_returns_paginated_row_errors(): void
    {
        $import = ProductImport::create([
            'tenant_id' => $this->tenantA->id,
            'store_id' => $this->storeA->id,
            'user_id' => $this->userA->id,
            'file_path' => 'product_imports/errors.csv',
            'file_name' => 'errors.csv',
            'status' => ProductImport::STATUS_COMPLETED,
            'total_rows' => 2,
            'processed_rows' => 2,
            'successful_rows' => 0,
            'failed_rows' => 2,
        ]);

        Sanctum::actingAs($this->userA);

        ProductImportError::create([
            'product_import_id' => $import->id,
            'tenant_id' => $this->tenantA->id,
            'row_number' => 2,
            'sku' => 'SKU-002',
            'product_name' => 'Product Without Price',
            'errors' => ['product_price' => ['The product price field is required.']],
            'raw_data' => ['name' => 'Product Without Price'],
        ]);

        ProductImportError::create([
            'product_import_id' => $import->id,
            'tenant_id' => $this->tenantA->id,
            'row_number' => 3,
            'sku' => 'SKU-003',
            'product_name' => 'Duplicate Code Product',
            'errors' => ['product_code' => ['The code has already been taken.']],
            'raw_data' => ['name' => 'Duplicate Code Product'],
        ]);

        $response = $this->getJson("/api/import-products/{$import->id}/errors");

        $response->assertStatus(200);
        $response->assertJson([
            'success' => true,
            'data' => [
                'total' => 2,
                'data' => [
                    [
                        'row_number' => 2,
                        'error_message' => 'The product price field is required.',
                    ],
                    [
                        'row_number' => 3,
                        'error_message' => 'The code has already been taken.',
                    ],
                ],
            ],
        ]);
    }

    /**
     * Test 9: GET /api/import-products/{id}/export-errors streams CSV with Error Reason appended.
     */
    public function test_export_failed_rows_csv_streams_csv_with_error_reasons(): void
    {
        $import = ProductImport::create([
            'tenant_id' => $this->tenantA->id,
            'store_id' => $this->storeA->id,
            'user_id' => $this->userA->id,
            'file_path' => 'product_imports/export_errors.csv',
            'file_name' => 'export_errors.csv',
            'status' => ProductImport::STATUS_COMPLETED,
            'total_rows' => 1,
            'processed_rows' => 1,
            'successful_rows' => 0,
            'failed_rows' => 1,
        ]);

        Sanctum::actingAs($this->userA);

        ProductImportError::create([
            'product_import_id' => $import->id,
            'tenant_id' => $this->tenantA->id,
            'row_number' => 2,
            'sku' => 'WIDGET-01',
            'product_name' => 'Invalid Cost Widget',
            'errors' => ['product_cost' => ['The product cost must be a number.']],
            'raw_data' => [
                'name' => 'Invalid Cost Widget',
                'code' => 'WIDGET-01',
                'product_cost' => 'INVALID_COST',
            ],
        ]);

        $response = $this->get("/api/import-products/{$import->id}/export-errors");

        $response->assertStatus(200);
        $this->assertEquals('text/csv; charset=UTF-8', $response->headers->get('content-type'));
        $this->assertStringContainsString("attachment; filename=\"failed_products_import_{$import->id}.csv\"", $response->headers->get('content-disposition'));

        ob_start();
        $response->sendContent();
        $csvContent = ob_get_clean();

        $this->assertStringContainsString('Error Reason', $csvContent);
        $this->assertStringContainsString('Invalid Cost Widget', $csvContent);
        $this->assertStringContainsString('The product cost must be a number.', $csvContent);
    }

    /**
     * Test 10: GET /api/import-products/history returns only the authenticated store's imports.
     */
    public function test_get_import_history_returns_scoped_store_imports(): void
    {
        // 2 imports for Store A
        $importA1 = ProductImport::create([
            'tenant_id' => $this->tenantA->id,
            'store_id' => $this->storeA->id,
            'user_id' => $this->userA->id,
            'file_path' => 'product_imports/store_a1.csv',
            'file_name' => 'store_a1.csv',
            'status' => ProductImport::STATUS_COMPLETED,
            'total_rows' => 10,
            'processed_rows' => 10,
            'successful_rows' => 10,
            'failed_rows' => 0,
            'created_at' => now()->subHours(2),
        ]);

        $importA2 = ProductImport::create([
            'tenant_id' => $this->tenantA->id,
            'store_id' => $this->storeA->id,
            'user_id' => $this->userA->id,
            'file_path' => 'product_imports/store_a2.csv',
            'file_name' => 'store_a2.csv',
            'status' => ProductImport::STATUS_FAILED,
            'total_rows' => 20,
            'processed_rows' => 5,
            'successful_rows' => 0,
            'failed_rows' => 5,
            'created_at' => now()->subHour(),
        ]);

        // 1 import for Store B
        ProductImport::create([
            'tenant_id' => $this->tenantB->id,
            'store_id' => $this->storeB->id,
            'user_id' => $this->userB->id,
            'file_path' => 'product_imports/store_b.csv',
            'file_name' => 'store_b.csv',
            'status' => ProductImport::STATUS_COMPLETED,
            'total_rows' => 50,
            'processed_rows' => 50,
            'successful_rows' => 50,
            'failed_rows' => 0,
        ]);

        Sanctum::actingAs($this->userA);

        $response = $this->getJson("/api/import-products/history?store_id={$this->storeA->id}");

        $response->assertStatus(200);
        $data = $response->json('data.data');

        $this->assertCount(2, $data);
        $ids = array_column($data, 'id');
        $this->assertContains($importA1->id, $ids);
        $this->assertContains($importA2->id, $ids);
        // Verify newest is first
        $this->assertEquals($importA2->id, $data[0]['id']);
    }
}
