<?php

namespace Tests\Feature;

use App\Models\BaseUnit;
use App\Models\Customer;
use App\Models\MainProduct;
use App\Models\ManageStock;
use App\Models\MultiTenant;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleReturn;
use App\Models\Store;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class SaleDeleteSafetyTest extends TestCase
{
    private User $admin;
    private string $tenantId;
    private Warehouse $warehouse;
    private Customer $customer;
    private Product $product;
    private int $paymentTypeId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createSchema();
        if (DB::getDriverName() !== 'sqlite') {
            DB::beginTransaction();
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->tenantId = 'del-' . Str::lower(Str::random(6));
        DB::table('tenants')->insert(['id' => $this->tenantId, 'store_id' => 'st_' . $this->tenantId, 'created_at' => now(), 'updated_at' => now(), 'data' => '{}']);

        $role = Role::findOrCreate(Role::ADMIN, 'web');
        foreach (['manage_sale', 'delete_sales', 'view_sale', 'reverse_sales', 'void_sales'] as $perm) {
            \Spatie\Permission\Models\Permission::findOrCreate($perm, 'web');
        }
        $role->syncPermissions(['manage_sale', 'delete_sales', 'view_sale', 'reverse_sales', 'void_sales']);

        $this->admin = User::create([
            'first_name' => 'QA', 'last_name' => 'Admin', 'email' => 'qa-del-' . $this->tenantId . '@test.local',
            'password' => Hash::make('password'), 'tenant_id' => $this->tenantId, 'status' => 1, 'email_verified_at' => now(),
        ]);
        $this->admin->assignRole($role);

        Store::create(['name' => 'QA Store', 'tenant_id' => $this->tenantId, 'user_id' => $this->admin->id, 'status' => 1]);

        $planAttrs = ['name' => 'Pro', 'price' => 0, 'no_of_stores' => 5, 'status' => 1];
        if (Schema::hasColumn('plans', 'currency_id')) {
            $planAttrs['currency_id'] = \App\Models\Currency::first()?->id ?? 1;
        }
        $plan = \App\Models\Plan::create($planAttrs);
        \App\Models\PlanFeature::create(['plan_id' => $plan->id, 'inventory_management' => 1, 'pos_management' => 1, 'reports' => 1]);
        \App\Models\Subscription::create([
            'user_id' => $this->admin->id,
            'plan_id' => $plan->id,
            'status' => \App\Models\Subscription::ACTIVE,
            'start_date' => now()->subDay(),
            'end_date' => now()->addYear(),
        ]);

        $this->warehouse = Warehouse::create(['name' => 'Main', 'tenant_id' => $this->tenantId, 'pos_enabled' => 1]);
        $this->customer = Customer::create(['name' => 'Walk-In', 'tenant_id' => $this->tenantId]);
        $pm = PaymentMethod::create(['name' => 'Cash', 'status' => 1, 'tenant_id' => $this->tenantId]);
        $cat = \App\Models\ProductCategory::create(['name' => 'Food', 'tenant_id' => $this->tenantId]);
        $brand = \App\Models\Brand::create(['name' => 'House', 'tenant_id' => $this->tenantId]);
        $base = BaseUnit::create(['name' => 'piece', 'is_default' => 1, 'tenant_id' => $this->tenantId]);
        $unit = Unit::create(['name' => 'Piece', 'short_name' => 'pc', 'base_unit' => $base->id, 'tenant_id' => $this->tenantId]);

        $mp = MainProduct::create(['name' => 'Biryani', 'code' => 'P-01', 'product_unit' => $unit->id, 'product_type' => MainProduct::SINGLE_PRODUCT, 'tenant_id' => $this->tenantId]);
        $this->product = Product::create([
            'main_product_id' => $mp->id, 'name' => 'Biryani', 'code' => 'P-01',
            'product_category_id' => $cat->id, 'brand_id' => $brand->id,
            'product_price' => 180, 'product_cost' => 100,
            'product_unit' => $unit->id, 'sale_unit' => $unit->id, 'purchase_unit' => $unit->id,
            'tenant_id' => $this->tenantId,
        ]);
        $this->paymentTypeId = $pm->id;
        ManageStock::create(['warehouse_id' => $this->warehouse->id, 'product_id' => $this->product->id, 'quantity' => 8, 'tenant_id' => $this->tenantId]);
    }

    protected function tearDown(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            DB::rollBack();
        }
        parent::tearDown();
    }

    public function test_sale_delete_blocks_hard_delete_and_reversal_restores_stock_unless_sale_return_exists(): void
    {
        $sale = Sale::create([
            'date' => now()->toDateString(),
            'customer_id' => $this->customer->id,
            'warehouse_id' => $this->warehouse->id,
            'reference_code' => 'SA_1001',
            'grand_total' => 360,
            'paid_amount' => 360,
            'status' => 1,
            'payment_status' => 1,
            'payment_type' => $this->paymentTypeId,
            'user_id' => $this->admin->id,
            'tenant_id' => $this->tenantId,
        ]);
        $sale->saleItems()->create([
            'product_id' => $this->product->id,
            'product_price' => 180,
            'net_unit_price' => 180,
            'quantity' => 2,
            'sub_total' => 360,
            'sale_unit' => $this->product->sale_unit,
        ]);

        // 1. Posted sale cannot be hard-deleted (422) and recommends reverse
        $hardDelete = $this->actingAs($this->admin)->deleteJson('/api/sales/' . $sale->id);
        $hardDelete->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('data.can_reverse', true)
            ->assertJsonPath('data.recommended_action', 'reverse');
        $this->assertDatabaseHas('sales', ['id' => $sale->id]);
        $this->assertEquals(8.0, (float) ManageStock::where('product_id', $this->product->id)->value('quantity'));

        // 2. Compensating reversal succeeds, preserves original row as reversed, and restores stock from 8 -> 10
        $reverseRes = $this->actingAs($this->admin)->postJson('/api/lifecycle/sale/' . $sale->id . '/reverse', [
            'reason' => 'Customer cancelled invoice after posting',
        ]);
        $reverseRes->assertOk()->assertJsonPath('success', true);
        $this->assertDatabaseHas('sales', ['id' => $sale->id, 'lifecycle_state' => 'reversed']);
        $this->assertEquals(10.0, (float) ManageStock::where('product_id', $this->product->id)->value('quantity'));

        // 3. Duplicate reversal is idempotently blocked without double-restoring stock
        $dupRes = $this->actingAs($this->admin)->postJson('/api/lifecycle/sale/' . $sale->id . '/reverse', [
            'reason' => 'Duplicate retry',
        ]);
        $dupRes->assertStatus(422);
        $this->assertEquals(10.0, (float) ManageStock::where('product_id', $this->product->id)->value('quantity'));

        // 4. Sale with active SaleReturn is blocked (422) and stock stays untouched
        $sale2 = Sale::create([
            'date' => now()->toDateString(),
            'customer_id' => $this->customer->id,
            'warehouse_id' => $this->warehouse->id,
            'reference_code' => 'SA_1002',
            'grand_total' => 180,
            'paid_amount' => 180,
            'status' => 1,
            'payment_status' => 1,
            'payment_type' => $this->paymentTypeId,
            'user_id' => $this->admin->id,
            'tenant_id' => $this->tenantId,
        ]);
        SaleReturn::create([
            'date' => now()->toDateString(),
            'sale_id' => $sale2->id,
            'customer_id' => $this->customer->id,
            'warehouse_id' => $this->warehouse->id,
            'reference_code' => 'SR_1002',
            'grand_total' => 180,
            'status' => 1,
            'tenant_id' => $this->tenantId,
        ]);

        $blocked = $this->actingAs($this->admin)->postJson('/api/lifecycle/sale/' . $sale2->id . '/reverse', [
            'reason' => 'Attempt reverse with return present',
        ]);
        $blocked->assertStatus(422);
        $this->assertDatabaseHas('sales', ['id' => $sale2->id, 'lifecycle_state' => 'posted']);
        $this->assertEquals(10.0, (float) ManageStock::where('product_id', $this->product->id)->value('quantity'));
    }

    private function createSchema(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            return;
        }

        $tables = [
            'lifecycle_approval_requests', 'lifecycle_audit_logs', 'pos_register',
            'stock_movements', 'media', 'sale_return_items', 'sales_return', 'sales_payments',
            'sale_items', 'sales', 'manage_stocks', 'products', 'main_products',
            'units', 'base_units', 'brands', 'product_categories', 'payment_methods', 'customers', 'warehouses',
            'subscriptions', 'plan_features', 'plans', 'sadmin_settings',
            'model_has_roles', 'model_has_permissions', 'role_has_permissions',
            'roles', 'permissions', 'users', 'stores', 'tenants',
        ];
        foreach ($tables as $t) {
            Schema::dropIfExists($t);
        }

        Schema::create('lifecycle_audit_logs', function (Blueprint $t) { $t->id(); $t->string('tenant_id')->nullable(); $t->unsignedBigInteger('store_id')->nullable(); $t->unsignedBigInteger('actor_user_id')->nullable(); $t->string('actor_name')->nullable(); $t->string('actor_role')->nullable(); $t->string('entity_type'); $t->string('entity_id'); $t->string('entity_reference')->nullable(); $t->string('action'); $t->string('reason')->nullable(); $t->json('before_values')->nullable(); $t->json('after_values')->nullable(); $t->json('related_transaction_ids')->nullable(); $t->unsignedBigInteger('approval_request_id')->nullable(); $t->unsignedBigInteger('approved_by_user_id')->nullable(); $t->string('approved_by_role')->nullable(); $t->string('correlation_id')->nullable(); $t->string('ip_address')->nullable(); $t->string('user_agent')->nullable(); $t->timestamp('created_at')->nullable(); });
        Schema::create('lifecycle_approval_requests', function (Blueprint $t) { $t->id(); $t->string('tenant_id')->nullable(); $t->unsignedBigInteger('store_id')->nullable(); $t->string('entity_type'); $t->unsignedBigInteger('entity_id'); $t->string('entity_reference')->nullable(); $t->string('action'); $t->json('payload_json')->nullable(); $t->string('reason'); $t->string('target_state_hash')->nullable(); $t->string('status')->default('pending'); $t->unsignedBigInteger('requested_by'); $t->string('requested_role')->nullable(); $t->unsignedBigInteger('reviewed_by')->nullable(); $t->string('reviewed_role')->nullable(); $t->string('review_note')->nullable(); $t->timestamp('reviewed_at')->nullable(); $t->timestamp('expires_at')->nullable(); $t->timestamps(); });
        Schema::create('pos_register', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('user_id'); $t->string('tenant_id')->nullable(); $t->timestamp('closed_at')->nullable(); $t->timestamps(); });

        Schema::create('tenants', function (Blueprint $t) { $t->string('id')->primary(); $t->unsignedBigInteger('store_id')->nullable(); $t->json('data')->nullable(); $t->timestamps(); });
        Schema::create('stores', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('tenant_id'); $t->unsignedBigInteger('user_id')->nullable(); $t->tinyInteger('status')->default(1); $t->timestamps(); });
        Schema::create('sadmin_settings', function (Blueprint $t) { $t->id(); $t->string('key'); $t->text('value')->nullable(); $t->timestamps(); });
        Schema::create('plans', function (Blueprint $t) { $t->id(); $t->string('name'); $t->float('price')->default(0); $t->integer('no_of_stores')->default(5); $t->tinyInteger('status')->default(1); $t->timestamps(); });
        Schema::create('plan_features', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('plan_id'); $t->tinyInteger('inventory_management')->default(1); $t->tinyInteger('pos_management')->default(1); $t->tinyInteger('reports')->default(1); $t->timestamps(); });
        Schema::create('subscriptions', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('user_id'); $t->unsignedBigInteger('plan_id'); $t->tinyInteger('status')->default(1); $t->timestamp('start_date')->nullable(); $t->timestamp('end_date')->nullable(); $t->timestamps(); });
        Schema::create('users', function (Blueprint $t) { $t->id(); $t->string('first_name'); $t->string('last_name')->nullable(); $t->string('email')->unique(); $t->string('password'); $t->string('tenant_id')->nullable(); $t->tinyInteger('status')->default(1); $t->timestamp('email_verified_at')->nullable(); $t->timestamps(); });
        Schema::create('roles', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('guard_name')->default('web'); $t->string('display_name')->nullable(); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('permissions', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('guard_name')->default('web'); $t->string('display_name')->nullable(); $t->timestamps(); });
        Schema::create('role_has_permissions', function (Blueprint $t) { $t->unsignedBigInteger('permission_id'); $t->unsignedBigInteger('role_id'); });
        Schema::create('model_has_roles', function (Blueprint $t) { $t->unsignedBigInteger('role_id'); $t->string('model_type'); $t->unsignedBigInteger('model_id'); });
        Schema::create('model_has_permissions', function (Blueprint $t) { $t->unsignedBigInteger('permission_id'); $t->string('model_type'); $t->unsignedBigInteger('model_id'); });
        Schema::create('warehouses', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('tenant_id')->nullable(); $t->tinyInteger('pos_enabled')->default(1); $t->timestamps(); });
        Schema::create('customers', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('payment_methods', function (Blueprint $t) { $t->id(); $t->string('name'); $t->tinyInteger('status')->default(1); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('brands', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('product_categories', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('base_units', function (Blueprint $t) { $t->id(); $t->string('name'); $t->tinyInteger('is_default')->default(1); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('units', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('short_name')->default('pc'); $t->unsignedBigInteger('base_unit')->default(1); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('main_products', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('code'); $t->unsignedBigInteger('product_unit')->default(1); $t->tinyInteger('product_type')->default(1); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('products', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('main_product_id')->nullable(); $t->string('name'); $t->string('code'); $t->unsignedBigInteger('product_category_id')->nullable(); $t->unsignedBigInteger('brand_id')->nullable(); $t->float('product_price')->default(0); $t->float('product_cost')->default(0); $t->unsignedBigInteger('product_unit')->default(1); $t->unsignedBigInteger('sale_unit')->default(1); $t->unsignedBigInteger('purchase_unit')->default(1); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('manage_stocks', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('warehouse_id'); $t->unsignedBigInteger('product_id'); $t->float('quantity')->default(0); $t->tinyInteger('alert')->default(0); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('sales', function (Blueprint $t) { $t->id(); $t->date('date'); $t->unsignedBigInteger('customer_id'); $t->unsignedBigInteger('warehouse_id'); $t->string('reference_code')->nullable(); $t->float('grand_total')->default(0); $t->float('paid_amount')->default(0); $t->tinyInteger('status')->default(1); $t->tinyInteger('payment_status')->default(1); $t->tinyInteger('payment_type')->default(1); $t->unsignedBigInteger('user_id')->nullable(); $t->string('tenant_id')->nullable(); $t->string('lifecycle_state')->default('posted'); $t->timestamp('voided_at')->nullable(); $t->timestamp('reversed_at')->nullable(); $t->unsignedBigInteger('voided_by')->nullable(); $t->unsignedBigInteger('reversed_by')->nullable(); $t->string('lifecycle_reason')->nullable(); $t->unsignedBigInteger('reverses_id')->nullable(); $t->timestamps(); });
        Schema::create('sale_items', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('sale_id'); $t->unsignedBigInteger('product_id'); $t->float('product_price')->default(0); $t->float('net_unit_price')->default(0); $t->float('quantity')->default(0); $t->float('sub_total')->default(0); $t->unsignedBigInteger('sale_unit')->default(1); $t->timestamps(); });
        Schema::create('sales_payments', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('sale_id'); $t->string('reference')->nullable(); $t->date('payment_date')->nullable(); $t->tinyInteger('payment_type')->nullable(); $t->float('amount')->default(0); $t->float('received_amount')->default(0); $t->string('entry_type')->default('payment'); $t->unsignedBigInteger('reverses_payment_id')->nullable(); $t->string('lifecycle_state')->default('posted'); $t->timestamp('reversed_at')->nullable(); $t->unsignedBigInteger('reversed_by')->nullable(); $t->string('lifecycle_reason')->nullable(); $t->timestamps(); });
        Schema::create('sales_return', function (Blueprint $t) { $t->id(); $t->date('date'); $t->unsignedBigInteger('sale_id'); $t->unsignedBigInteger('customer_id'); $t->unsignedBigInteger('warehouse_id'); $t->string('reference_code')->nullable(); $t->float('grand_total')->default(0); $t->tinyInteger('status')->default(1); $t->string('tenant_id')->nullable(); $t->string('lifecycle_state')->default('posted'); $t->timestamps(); });
        Schema::create('sale_return_items', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('sale_return_id'); $t->unsignedBigInteger('product_id'); $t->float('quantity')->default(0); $t->timestamps(); });
        Schema::create('media', function (Blueprint $t) { $t->id(); $t->string('model_type'); $t->unsignedBigInteger('model_id'); $t->string('collection_name')->nullable(); $t->string('name')->nullable(); $t->string('file_name')->nullable(); $t->timestamps(); });
        Schema::create('stock_movements', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('warehouse_id'); $t->unsignedBigInteger('product_id'); $t->string('type'); $t->float('quantity_change'); $t->float('quantity_before')->default(0); $t->float('quantity_after')->default(0); $t->float('unit_cost')->nullable(); $t->string('reference_type')->nullable(); $t->unsignedBigInteger('reference_id')->nullable(); $t->unsignedBigInteger('user_id')->nullable(); $t->string('note')->nullable(); $t->string('tenant_id')->nullable(); $t->timestamps(); });
    }
}
