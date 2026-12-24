<?php

namespace Tests\Feature\Lifecycle;

use App\Models\BaseUnit;
use App\Models\Brand;
use App\Models\Customer;
use App\Models\InventoryCostLayer;
use App\Models\MainProduct;
use App\Models\ManageStock;
use App\Models\MultiTenant;
use App\Models\PaymentMethod;
use App\Models\Plan;
use App\Models\PlanFeature;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Role;
use App\Models\Sale;
use App\Models\Store;
use App\Models\Subscription;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Repositories\StoreRepository;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

class MasterLifecycleSafetyTest extends TestCase
{
    private string $tenantId;
    private User $admin;
    private User $superAdmin;
    private Store $store;
    private Warehouse $warehouse;
    private Unit $unit;
    private PaymentMethod $paymentMethod;
    private ProductCategory $category;
    private Brand $brand;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createSqliteSchema();
        if (DB::getDriverName() !== 'sqlite') {
            DB::beginTransaction();
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->tenantId = 'ml-' . Str::lower(Str::random(6));
        DB::table('tenants')->insert(['id' => $this->tenantId, 'store_id' => 'st_' . $this->tenantId, 'created_at' => now(), 'updated_at' => now(), 'data' => '{}']);

        $adminRole = Role::findOrCreate(Role::ADMIN, 'web');
        $superRole = Role::findOrCreate(Role::SUPER_ADMIN, 'web');
        $perms = [
            'manage_products', 'view_products', 'create_products', 'edit_products', 'delete_products',
            'archive_products', 'restore_products', 'manage_customers', 'delete_customers', 'archive_customers',
            'manage_suppliers', 'archive_suppliers', 'manage_users', 'manage_store',
            'archive_master_data', 'restore_master_data', 'manage_setting',
        ];
        foreach ($perms as $p) {
            Permission::findOrCreate($p, 'web');
        }
        $adminRole->syncPermissions($perms);

        $this->admin = User::create([
            'first_name' => 'Owner', 'last_name' => 'One', 'email' => 'owner-' . $this->tenantId . '@test.local',
            'password' => Hash::make('secret123'), 'tenant_id' => $this->tenantId, 'status' => 1, 'email_verified_at' => now(),
        ]);
        $this->admin->assignRole($adminRole);

        $this->superAdmin = User::create([
            'first_name' => 'Root', 'last_name' => 'Super', 'email' => 'super-' . $this->tenantId . '@test.local',
            'password' => Hash::make('secret123'), 'status' => 1, 'email_verified_at' => now(),
        ]);
        $this->superAdmin->assignRole($superRole);

        $this->store = Store::create([
            'name' => 'Lifecycle Main Store',
            'tenant_id' => $this->tenantId,
            'user_id' => $this->admin->id,
            'status' => 1,
        ]);
        MultiTenant::whereKey($this->tenantId)->update(['store_id' => $this->store->id]);

        $planAttrs = ['name' => 'Growth', 'price' => 0, 'no_of_stores' => 5, 'status' => 1];
        if (Schema::hasColumn('plans', 'currency_id')) {
            $planAttrs['currency_id'] = \App\Models\Currency::first()?->id ?? 1;
        }
        $plan = Plan::create($planAttrs);
        PlanFeature::create(['plan_id' => $plan->id, 'inventory_management' => 1, 'pos_management' => 1, 'reports' => 1]);
        Subscription::create([
            'user_id' => $this->admin->id, 'plan_id' => $plan->id, 'status' => Subscription::ACTIVE,
            'start_date' => now()->subDay(), 'end_date' => now()->addYear(),
        ]);

        $this->warehouse = Warehouse::create(['name' => 'Main Warehouse', 'tenant_id' => $this->tenantId, 'store_id' => $this->store->id, 'status' => 1]);
        $base = BaseUnit::create(['name' => 'Piece', 'is_default' => 1, 'tenant_id' => $this->tenantId]);
        $this->unit = Unit::create(['name' => 'Pc', 'short_name' => 'pc', 'base_unit' => $base->id, 'tenant_id' => $this->tenantId]);
        $this->paymentMethod = PaymentMethod::create(['name' => 'Cash', 'status' => 1, 'tenant_id' => $this->tenantId]);
        $this->category = ProductCategory::create(['name' => 'General', 'tenant_id' => $this->tenantId]);
        $this->brand = Brand::create(['name' => 'Generic', 'tenant_id' => $this->tenantId]);
    }

    protected function tearDown(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            DB::rollBack();
        }
        parent::tearDown();
    }

    public function test_customer_with_sale_cannot_be_hard_deleted_and_archives_safely(): void
    {
        $customer = Customer::create(['name' => 'Loyal Buyer', 'tenant_id' => $this->tenantId]);
        $unusedCustomer = Customer::create(['name' => 'Unused Prospect', 'tenant_id' => $this->tenantId]);

        $sale = Sale::create([
            'date' => now()->toDateString(), 'customer_id' => $customer->id, 'warehouse_id' => $this->warehouse->id,
            'reference_code' => 'SA_CUST_1', 'grand_total' => 250, 'paid_amount' => 250, 'status' => 1,
            'payment_status' => 1, 'payment_type' => $this->paymentMethod->id, 'user_id' => $this->admin->id, 'tenant_id' => $this->tenantId,
        ]);

        // Blocked hard delete (P0 cascade prevention)
        $this->actingAs($this->admin)
            ->deleteJson('/api/customers/' . $customer->id)
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('data.can_archive', true)
            ->assertJsonPath('data.recommended_action', 'archive');

        $this->assertDatabaseHas('customers', ['id' => $customer->id]);
        $this->assertDatabaseHas('sales', ['id' => $sale->id]);

        // Archive hides from default active list & dropdown, preserves historical sale & shows in archived filter
        $this->actingAs($this->admin)
            ->postJson('/api/lifecycle/customer/' . $customer->id . '/archive', ['reason' => 'Inactive account'])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('customers', ['id' => $customer->id, 'is_active' => 0]);

        $activeIds = collect($this->actingAs($this->admin)->getJson('/api/customers')->json('data'))->pluck('id')->all();
        $archivedIds = collect($this->actingAs($this->admin)->getJson('/api/customers?lifecycle_filter=archived')->json('data'))->pluck('id')->all();

        $this->assertNotContains((string) $customer->id, array_map('strval', $activeIds));
        $this->assertContains((string) $customer->id, array_map('strval', $archivedIds));

        // Unreferenced customer deletes permanently cleanly
        $this->actingAs($this->admin)
            ->deleteJson('/api/customers/' . $unusedCustomer->id)
            ->assertOk();
        $this->assertDatabaseMissing('customers', ['id' => $unusedCustomer->id]);
    }

    public function test_user_and_store_with_historical_records_cannot_be_deleted(): void
    {
        $cashier = User::create([
            'first_name' => 'Cashier', 'last_name' => 'Historical', 'email' => 'cashier-' . $this->tenantId . '@test.local',
            'password' => Hash::make('secret123'), 'tenant_id' => $this->tenantId, 'status' => 1, 'email_verified_at' => now(),
        ]);

        $sale = Sale::create([
            'date' => now()->toDateString(),
            'customer_id' => Customer::create(['name' => 'Walk-in', 'tenant_id' => $this->tenantId])->id,
            'warehouse_id' => $this->warehouse->id, 'reference_code' => 'SA_USR_1', 'grand_total' => 90,
            'paid_amount' => 90, 'status' => 1, 'payment_status' => 1, 'payment_type' => $this->paymentMethod->id,
            'user_id' => $cashier->id, 'tenant_id' => $this->tenantId,
        ]);

        $this->actingAs($this->admin)
            ->deleteJson('/api/users/' . $cashier->id)
            ->assertStatus(422)
            ->assertJsonPath('data.recommended_action', 'archive');

        $this->assertDatabaseHas('users', ['id' => $cashier->id]);
        $this->assertDatabaseHas('sales', ['id' => $sale->id]);

        // StoreRepository::deleteStore must throw and NEVER force-delete tenant with historical data
        $thrown = false;
        try {
            app(StoreRepository::class)->deleteStore($this->store->id);
        } catch (HttpExceptionInterface $e) {
            $thrown = true;
            $this->assertSame(422, $e->getStatusCode());
        }
        $this->assertTrue($thrown);
        $this->assertDatabaseHas('stores', ['id' => $this->store->id]);
        $this->assertDatabaseHas('tenants', ['id' => $this->tenantId]);
        $this->assertDatabaseHas('sales', ['id' => $sale->id]);

        // Super Admin tenant user delete also blocked when historical data exists
        $this->actingAs($this->superAdmin)
            ->deleteJson('/api/sadmin/admin-users/' . $this->admin->id)
            ->assertStatus(422);
        $this->assertDatabaseHas('users', ['id' => $this->admin->id]);
    }

    public function test_product_negative_stock_and_fifo_layer_block_delete_and_archive_syncs_parent_child(): void
    {
        $mpNeg = MainProduct::create(['name' => 'Oversold Item', 'code' => 'NEG-1', 'product_unit' => $this->unit->id, 'product_type' => MainProduct::SINGLE_PRODUCT, 'tenant_id' => $this->tenantId]);
        $pNeg = Product::create(['main_product_id' => $mpNeg->id, 'name' => 'Oversold Item', 'code' => 'NEG-1', 'product_category_id' => $this->category->id, 'brand_id' => $this->brand->id, 'product_price' => 100, 'product_cost' => 60, 'product_unit' => $this->unit->id, 'sale_unit' => $this->unit->id, 'purchase_unit' => $this->unit->id, 'tenant_id' => $this->tenantId]);
        ManageStock::create(['warehouse_id' => $this->warehouse->id, 'product_id' => $pNeg->id, 'quantity' => -3, 'tenant_id' => $this->tenantId]);

        $this->actingAs($this->admin)
            ->deleteJson('/api/main-products/' . $mpNeg->id)
            ->assertStatus(422);

        $mpLayer = MainProduct::create(['name' => 'Costed Item', 'code' => 'FIFO-1', 'product_unit' => $this->unit->id, 'product_type' => MainProduct::SINGLE_PRODUCT, 'tenant_id' => $this->tenantId]);
        $pLayer = Product::create(['main_product_id' => $mpLayer->id, 'name' => 'Costed Item', 'code' => 'FIFO-1', 'product_category_id' => $this->category->id, 'brand_id' => $this->brand->id, 'product_price' => 120, 'product_cost' => 70, 'product_unit' => $this->unit->id, 'sale_unit' => $this->unit->id, 'purchase_unit' => $this->unit->id, 'tenant_id' => $this->tenantId]);
        InventoryCostLayer::create([
            'tenant_id' => $this->tenantId, 'warehouse_id' => $this->warehouse->id, 'product_id' => $pLayer->id,
            'source_type' => 'opening_stock', 'source_id' => 1, 'unit_cost' => 70, 'quantity_initial' => 5, 'quantity_remaining' => 5, 'received_at' => now(),
        ]);

        $this->actingAs($this->admin)
            ->deleteJson('/api/products/' . $pLayer->id)
            ->assertStatus(422);

        // Archive MainProduct syncs child Product & hides from active list, then Restore reactivates both
        $this->actingAs($this->admin)
            ->postJson('/api/lifecycle/main_product/' . $mpLayer->id . '/archive', ['reason' => 'End of season'])
            ->assertOk();

        $this->assertDatabaseHas('main_products', ['id' => $mpLayer->id, 'is_active' => 0]);
        $this->assertDatabaseHas('products', ['id' => $pLayer->id, 'is_active' => 0]);

        $activeProducts = collect($this->actingAs($this->admin)->getJson('/api/products')->json('data'))->pluck('id')->all();
        $this->assertNotContains((string) $pLayer->id, array_map('strval', $activeProducts));

        $this->actingAs($this->admin)
            ->postJson('/api/lifecycle/main_product/' . $mpLayer->id . '/restore')
            ->assertOk();

        $this->assertDatabaseHas('main_products', ['id' => $mpLayer->id, 'is_active' => 1]);
        $this->assertDatabaseHas('products', ['id' => $pLayer->id, 'is_active' => 1]);
    }

    public function test_archived_products_excluded_from_barcode_and_catalog_and_used_payment_method_can_archive(): void
    {
        $mp = MainProduct::create(['name' => 'Barcode Item', 'code' => 'BC-99', 'product_unit' => $this->unit->id, 'product_type' => MainProduct::SINGLE_PRODUCT, 'tenant_id' => $this->tenantId]);
        $product = Product::create([
            'main_product_id' => $mp->id, 'name' => 'Barcode Item', 'code' => 'BC-99', 'product_code' => 'BC-99',
            'product_category_id' => $this->category->id, 'brand_id' => $this->brand->id,
            'product_price' => 50, 'product_cost' => 30, 'product_unit' => $this->unit->id, 'sale_unit' => $this->unit->id, 'purchase_unit' => $this->unit->id,
            'tenant_id' => $this->tenantId, 'is_active' => true,
        ]);

        // Active product appears in barcode lookup & get-all-products
        $this->actingAs($this->admin)
            ->getJson('/api/products/by-barcode?barcode=BC-99')
            ->assertOk()
            ->assertJsonPath('data.id', $product->id);

        $allBefore = collect($this->actingAs($this->admin)->getJson('/api/get-all-products')->json('data'))->pluck('id')->all();
        $this->assertContains($product->id, $allBefore);

        // Archive product -> barcode lookup returns 404, get-all-products excludes it
        $this->actingAs($this->admin)
            ->postJson('/api/lifecycle/product/' . $product->id . '/archive', ['reason' => 'Discontinued'])
            ->assertOk();

        $this->actingAs($this->admin)
            ->getJson('/api/products/by-barcode?barcode=BC-99')
            ->assertStatus(404);

        $allAfter = collect($this->actingAs($this->admin)->getJson('/api/get-all-products')->json('data'))->pluck('id')->all();
        $this->assertNotContains($product->id, $allAfter);

        // Historically used payment method cannot be hard-deleted, but CAN be archived (fixes legacy blocker)
        $customer = Customer::create(['name' => 'PM Cust', 'tenant_id' => $this->tenantId]);
        Sale::create([
            'date' => now()->toDateString(), 'customer_id' => $customer->id, 'warehouse_id' => $this->warehouse->id,
            'reference_code' => 'SA_PM_1', 'grand_total' => 50, 'paid_amount' => 50, 'status' => 1,
            'payment_status' => 1, 'payment_type' => $this->paymentMethod->id, 'user_id' => $this->admin->id, 'tenant_id' => $this->tenantId,
        ]);

        $this->actingAs($this->admin)
            ->deleteJson('/api/payment-methods/' . $this->paymentMethod->id)
            ->assertStatus(422)
            ->assertJsonPath('data.recommended_action', 'archive');

        $this->actingAs($this->admin)
            ->postJson('/api/payment-methods/status-change/' . $this->paymentMethod->id, ['reason' => 'Retired terminal'])
            ->assertOk();

        $this->assertDatabaseHas('payment_methods', ['id' => $this->paymentMethod->id, 'status' => 0]);

        // Archived customer / warehouse / product blocked on new transaction creation
        $archivedCust = Customer::create(['name' => 'Archived Buyer', 'tenant_id' => $this->tenantId, 'is_active' => false]);
        $archivedWh = Warehouse::create(['name' => 'Closed WH', 'tenant_id' => $this->tenantId, 'store_id' => $this->store->id, 'status' => 0]);

        $this->expectException(\Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException::class);
        app(\App\Repositories\SaleRepository::class)->storeSale([
            'customer_id' => $archivedCust->id,
            'warehouse_id' => $archivedWh->id,
            'date' => now()->toDateString(),
            'status' => 1,
            'payment_status' => 1,
            'grand_total' => 50,
            'paid_amount' => 50,
            'sale_items' => [['product_id' => $product->id, 'quantity' => 1, 'product_price' => 50]],
        ]);
    }

    private function createSqliteSchema(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            return;
        }

        $tables = [
            'lifecycle_approval_requests', 'lifecycle_audit_logs', 'inventory_cost_layers',
            'stock_movements', 'media', 'sale_return_items', 'sales_return', 'sales_payments',
            'sale_items', 'sales', 'purchases', 'purchase_items', 'purchases_return',
            'purchase_return_items', 'purchase_payments', 'purchase_payment_allocations',
            'adjustments', 'adjustment_items', 'transfers', 'transfer_items',
            'quotations', 'quotation_items', 'holds', 'hold_items', 'expenses',
            'manage_stocks', 'variation_products', 'products', 'main_products',
            'units', 'base_units', 'brands', 'product_categories', 'payment_methods', 'customers', 'suppliers', 'warehouses',
            'pos_register', 'subscriptions', 'plan_features', 'plans', 'settings', 'sadmin_settings',
            'user_store', 'tenants', 'stores', 'model_has_roles', 'model_has_permissions',
            'role_has_permissions', 'roles', 'permissions', 'users',
        ];
        foreach ($tables as $t) {
            Schema::dropIfExists($t);
        }

        Schema::create('tenants', function (Blueprint $t) { $t->string('id')->primary(); $t->unsignedBigInteger('store_id')->nullable(); $t->json('data')->nullable(); $t->timestamps(); });
        Schema::create('stores', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('tenant_id'); $t->unsignedBigInteger('user_id')->nullable(); $t->tinyInteger('status')->default(1); $t->timestamp('archived_at')->nullable(); $t->unsignedBigInteger('archived_by')->nullable(); $t->string('archive_reason')->nullable(); $t->timestamps(); });
        Schema::create('user_store', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('user_id'); $t->unsignedBigInteger('store_id'); $t->timestamps(); });
        Schema::create('settings', function (Blueprint $t) { $t->id(); $t->string('key'); $t->text('value')->nullable(); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('sadmin_settings', function (Blueprint $t) { $t->id(); $t->string('key'); $t->text('value')->nullable(); $t->timestamps(); });
        Schema::create('plans', function (Blueprint $t) { $t->id(); $t->string('name'); $t->float('price')->default(0); $t->integer('no_of_stores')->default(5); $t->tinyInteger('status')->default(1); $t->timestamps(); });
        Schema::create('plan_features', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('plan_id'); $t->tinyInteger('inventory_management')->default(1); $t->tinyInteger('pos_management')->default(1); $t->tinyInteger('reports')->default(1); $t->timestamps(); });
        Schema::create('subscriptions', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('user_id'); $t->unsignedBigInteger('plan_id'); $t->tinyInteger('status')->default(1); $t->timestamp('start_date')->nullable(); $t->timestamp('end_date')->nullable(); $t->timestamps(); });
        Schema::create('users', function (Blueprint $t) { $t->id(); $t->string('first_name'); $t->string('last_name')->nullable(); $t->string('email')->unique(); $t->string('password'); $t->string('tenant_id')->nullable(); $t->tinyInteger('status')->default(1); $t->timestamp('email_verified_at')->nullable(); $t->timestamp('archived_at')->nullable(); $t->unsignedBigInteger('archived_by')->nullable(); $t->string('archive_reason')->nullable(); $t->timestamps(); });
        Schema::create('roles', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('guard_name')->default('web'); $t->string('display_name')->nullable(); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('permissions', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('guard_name')->default('web'); $t->string('display_name')->nullable(); $t->timestamps(); });
        Schema::create('role_has_permissions', function (Blueprint $t) { $t->unsignedBigInteger('permission_id'); $t->unsignedBigInteger('role_id'); });
        Schema::create('model_has_roles', function (Blueprint $t) { $t->unsignedBigInteger('role_id'); $t->string('model_type'); $t->unsignedBigInteger('model_id'); });
        Schema::create('model_has_permissions', function (Blueprint $t) { $t->unsignedBigInteger('permission_id'); $t->string('model_type'); $t->unsignedBigInteger('model_id'); });
        Schema::create('warehouses', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('tenant_id')->nullable(); $t->unsignedBigInteger('store_id')->nullable(); $t->tinyInteger('status')->default(1); $t->tinyInteger('pos_enabled')->default(1); $t->timestamps(); });
        Schema::create('customers', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('email')->nullable(); $t->string('phone')->nullable(); $t->string('country')->nullable(); $t->string('city')->nullable(); $t->text('address')->nullable(); $t->string('tenant_id')->nullable(); $t->boolean('is_active')->default(true); $t->timestamp('archived_at')->nullable(); $t->unsignedBigInteger('archived_by')->nullable(); $t->string('archive_reason')->nullable(); $t->timestamps(); });
        Schema::create('suppliers', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('tenant_id')->nullable(); $t->boolean('is_active')->default(true); $t->timestamps(); });
        Schema::create('payment_methods', function (Blueprint $t) { $t->id(); $t->string('name'); $t->tinyInteger('status')->default(1); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('brands', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('tenant_id')->nullable(); $t->boolean('is_active')->default(true); $t->timestamps(); });
        Schema::create('product_categories', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('tenant_id')->nullable(); $t->boolean('is_active')->default(true); $t->timestamps(); });
        Schema::create('base_units', function (Blueprint $t) { $t->id(); $t->string('name'); $t->tinyInteger('is_default')->default(1); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('units', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('short_name')->default('pc'); $t->unsignedBigInteger('base_unit')->default(1); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('main_products', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('code'); $t->unsignedBigInteger('product_unit')->default(1); $t->tinyInteger('product_type')->default(1); $t->string('tenant_id')->nullable(); $t->boolean('is_active')->default(true); $t->timestamp('archived_at')->nullable(); $t->unsignedBigInteger('archived_by')->nullable(); $t->string('archive_reason')->nullable(); $t->timestamps(); });
        Schema::create('products', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('main_product_id')->nullable(); $t->string('name'); $t->string('code'); $t->string('product_code')->nullable(); $t->float('product_price')->default(0); $t->float('product_cost')->default(0); $t->unsignedBigInteger('product_unit')->default(1); $t->unsignedBigInteger('sale_unit')->default(1); $t->unsignedBigInteger('purchase_unit')->default(1); $t->unsignedBigInteger('product_category_id')->nullable(); $t->unsignedBigInteger('brand_id')->nullable(); $t->string('tenant_id')->nullable(); $t->boolean('is_active')->default(true); $t->timestamp('archived_at')->nullable(); $t->unsignedBigInteger('archived_by')->nullable(); $t->string('archive_reason')->nullable(); $t->timestamps(); });
        Schema::create('variation_products', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('main_product_id'); $t->unsignedBigInteger('product_id'); $t->unsignedBigInteger('variation_id')->nullable(); $t->unsignedBigInteger('variation_type_id')->nullable(); $t->timestamps(); });
        Schema::create('manage_stocks', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('warehouse_id'); $t->unsignedBigInteger('product_id'); $t->float('quantity')->default(0); $t->tinyInteger('alert')->default(0); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('inventory_cost_layers', function (Blueprint $t) { $t->id(); $t->string('tenant_id')->nullable(); $t->unsignedBigInteger('warehouse_id'); $t->unsignedBigInteger('product_id'); $t->string('source_type'); $t->unsignedBigInteger('source_id'); $t->unsignedBigInteger('source_item_id')->nullable(); $t->float('unit_cost')->default(0); $t->float('quantity_initial')->default(0); $t->float('quantity_remaining')->default(0); $t->timestamp('received_at')->nullable(); $t->string('status')->default('active'); $t->timestamp('reversed_at')->nullable(); $t->timestamps(); });
        Schema::create('sales', function (Blueprint $t) { $t->id(); $t->date('date'); $t->unsignedBigInteger('customer_id'); $t->unsignedBigInteger('warehouse_id'); $t->string('reference_code')->nullable(); $t->float('grand_total')->default(0); $t->float('paid_amount')->default(0); $t->tinyInteger('status')->default(1); $t->tinyInteger('payment_status')->default(1); $t->tinyInteger('payment_type')->default(1); $t->unsignedBigInteger('user_id')->nullable(); $t->string('tenant_id')->nullable(); $t->string('lifecycle_state')->default('posted'); $t->timestamps(); });
        Schema::create('sale_items', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('sale_id'); $t->unsignedBigInteger('product_id'); $t->float('quantity')->default(0); $t->timestamps(); });
        Schema::create('sales_payments', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('sale_id'); $t->tinyInteger('payment_type')->nullable(); $t->float('amount')->default(0); $t->string('lifecycle_state')->default('posted'); $t->timestamps(); });
        Schema::create('sales_return', function (Blueprint $t) { $t->id(); $t->date('date')->nullable(); $t->unsignedBigInteger('sale_id')->nullable(); $t->unsignedBigInteger('customer_id')->nullable(); $t->unsignedBigInteger('warehouse_id')->nullable(); $t->tinyInteger('payment_type')->nullable(); $t->float('grand_total')->default(0); $t->string('tenant_id')->nullable(); $t->string('lifecycle_state')->default('posted'); $t->timestamps(); });
        Schema::create('sale_return_items', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('sale_return_id'); $t->unsignedBigInteger('product_id'); $t->float('quantity')->default(0); $t->timestamps(); });
        Schema::create('purchases', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('supplier_id')->nullable(); $t->unsignedBigInteger('warehouse_id')->nullable(); $t->tinyInteger('payment_type')->nullable(); $t->tinyInteger('status')->default(1); $t->string('tenant_id')->nullable(); $t->string('lifecycle_state')->default('posted'); $t->timestamps(); });
        Schema::create('purchase_items', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('purchase_id'); $t->unsignedBigInteger('product_id'); $t->float('quantity')->default(0); $t->timestamps(); });
        Schema::create('purchases_return', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('supplier_id')->nullable(); $t->unsignedBigInteger('warehouse_id')->nullable(); $t->tinyInteger('payment_type')->nullable(); $t->string('tenant_id')->nullable(); $t->string('lifecycle_state')->default('posted'); $t->timestamps(); });
        Schema::create('purchase_return_items', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('purchase_return_id'); $t->unsignedBigInteger('product_id'); $t->float('quantity')->default(0); $t->timestamps(); });
        Schema::create('purchase_payments', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('supplier_id')->nullable(); $t->tinyInteger('payment_type')->nullable(); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('purchase_payment_allocations', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('supplier_id')->nullable(); $t->unsignedBigInteger('purchase_id')->nullable(); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('adjustments', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('warehouse_id')->nullable(); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('adjustment_items', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('adjustment_id'); $t->unsignedBigInteger('product_id'); $t->timestamps(); });
        Schema::create('transfers', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('from_warehouse_id')->nullable(); $t->unsignedBigInteger('to_warehouse_id')->nullable(); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('transfer_items', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('transfer_id'); $t->unsignedBigInteger('product_id'); $t->timestamps(); });
        Schema::create('quotations', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('customer_id')->nullable(); $t->unsignedBigInteger('warehouse_id')->nullable(); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('quotation_items', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('quotation_id'); $t->unsignedBigInteger('product_id'); $t->timestamps(); });
        Schema::create('holds', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('customer_id')->nullable(); $t->unsignedBigInteger('warehouse_id')->nullable(); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('hold_items', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('hold_id'); $t->unsignedBigInteger('product_id'); $t->timestamps(); });
        Schema::create('expenses', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('warehouse_id')->nullable(); $t->unsignedBigInteger('user_id')->nullable(); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('pos_register', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('user_id'); $t->string('tenant_id')->nullable(); $t->timestamp('closed_at')->nullable(); $t->timestamps(); });
        Schema::create('media', function (Blueprint $t) { $t->id(); $t->string('model_type'); $t->unsignedBigInteger('model_id'); $t->string('collection_name')->nullable(); $t->string('name')->nullable(); $t->string('file_name')->nullable(); $t->timestamps(); });
        Schema::create('stock_movements', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('warehouse_id'); $t->unsignedBigInteger('product_id'); $t->string('type'); $t->float('quantity_change'); $t->float('quantity_before')->default(0); $t->float('quantity_after')->default(0); $t->float('unit_cost')->nullable(); $t->string('reference_type')->nullable(); $t->unsignedBigInteger('reference_id')->nullable(); $t->unsignedBigInteger('user_id')->nullable(); $t->string('note')->nullable(); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('lifecycle_audit_logs', function (Blueprint $t) { $t->id(); $t->string('tenant_id')->nullable(); $t->unsignedBigInteger('store_id')->nullable(); $t->unsignedBigInteger('actor_user_id')->nullable(); $t->string('actor_name')->nullable(); $t->string('actor_role')->nullable(); $t->string('entity_type'); $t->string('entity_id'); $t->string('entity_reference')->nullable(); $t->string('action'); $t->string('reason')->nullable(); $t->json('before_values')->nullable(); $t->json('after_values')->nullable(); $t->json('related_transaction_ids')->nullable(); $t->unsignedBigInteger('approval_request_id')->nullable(); $t->unsignedBigInteger('approved_by_user_id')->nullable(); $t->string('approved_by_role')->nullable(); $t->string('correlation_id')->nullable(); $t->string('ip_address')->nullable(); $t->string('user_agent')->nullable(); $t->timestamp('created_at')->nullable(); });
        Schema::create('lifecycle_approval_requests', function (Blueprint $t) { $t->id(); $t->string('tenant_id')->nullable(); $t->unsignedBigInteger('store_id')->nullable(); $t->string('entity_type'); $t->unsignedBigInteger('entity_id'); $t->string('entity_reference')->nullable(); $t->string('action'); $t->json('payload_json')->nullable(); $t->string('reason'); $t->string('target_state_hash')->nullable(); $t->string('status')->default('pending'); $t->unsignedBigInteger('requested_by'); $t->string('requested_role')->nullable(); $t->unsignedBigInteger('reviewed_by')->nullable(); $t->string('reviewed_role')->nullable(); $t->string('review_note')->nullable(); $t->timestamp('reviewed_at')->nullable(); $t->timestamp('expires_at')->nullable(); $t->timestamps(); });
    }
}
