<?php

namespace Tests\Feature;

use App\Models\BaseUnit;
use App\Models\Customer;
use App\Models\MainProduct;
use App\Models\ManageStock;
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

    protected function setUp(): void
    {
        parent::setUp();
        $this->createSchema();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->tenantId = 'del-' . Str::lower(Str::random(6));
        Store::create(['name' => 'QA Store', 'tenant_id' => $this->tenantId, 'status' => 1]);

        $role = Role::findOrCreate(Role::ADMIN, 'web');
        foreach (['manage_sale', 'delete_sales', 'view_sale'] as $perm) {
            \Spatie\Permission\Models\Permission::findOrCreate($perm, 'web');
        }
        $role->syncPermissions(['manage_sale', 'delete_sales', 'view_sale']);

        $this->admin = User::create([
            'first_name' => 'QA', 'last_name' => 'Admin', 'email' => 'qa-del@test.local',
            'password' => Hash::make('password'), 'tenant_id' => $this->tenantId, 'status' => 1, 'email_verified_at' => now(),
        ]);
        $this->admin->assignRole($role);

        $plan = \App\Models\Plan::create(['name' => 'Pro', 'price' => 0, 'no_of_stores' => 5, 'status' => 1]);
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
        PaymentMethod::create(['name' => 'Cash', 'status' => 1, 'tenant_id' => $this->tenantId]);
        $base = BaseUnit::create(['name' => 'piece', 'is_default' => 1, 'tenant_id' => $this->tenantId]);
        $unit = Unit::create(['name' => 'Piece', 'short_name' => 'pc', 'base_unit' => $base->id, 'tenant_id' => $this->tenantId]);

        $mp = MainProduct::create(['name' => 'Biryani', 'code' => 'P-01', 'product_unit' => $unit->id, 'product_type' => MainProduct::SINGLE_PRODUCT, 'tenant_id' => $this->tenantId]);
        $this->product = Product::create([
            'main_product_id' => $mp->id, 'name' => 'Biryani', 'code' => 'P-01',
            'product_price' => 180, 'product_cost' => 100,
            'product_unit' => $unit->id, 'sale_unit' => $unit->id, 'purchase_unit' => $unit->id,
            'tenant_id' => $this->tenantId,
        ]);
        ManageStock::create(['warehouse_id' => $this->warehouse->id, 'product_id' => $this->product->id, 'quantity' => 8, 'tenant_id' => $this->tenantId]);
    }

    public function test_sale_delete_reverses_stock_and_blocks_when_sale_return_exists(): void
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
            'payment_type' => 1,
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

        // 1. Delete succeeds and reverses stock from 8 -> 10
        $res = $this->actingAs($this->admin)->deleteJson('/api/sales/' . $sale->id);
        $this->assertSame(200, $res->status(), $res->getContent());
        $res->assertOk()->assertJsonPath('success', true);
        $this->assertDatabaseMissing('sales', ['id' => $sale->id]);
        $this->assertEquals(10.0, (float) ManageStock::where('product_id', $this->product->id)->value('quantity'));

        // 2. Sale with SaleReturn is blocked (422) and stock stays untouched
        $sale2 = Sale::create([
            'date' => now()->toDateString(),
            'customer_id' => $this->customer->id,
            'warehouse_id' => $this->warehouse->id,
            'reference_code' => 'SA_1002',
            'grand_total' => 180,
            'paid_amount' => 180,
            'status' => 1,
            'payment_status' => 1,
            'payment_type' => 1,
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

        $blocked = $this->actingAs($this->admin)->deleteJson('/api/sales/' . $sale2->id);
        $blocked->assertStatus(422);
        $this->assertDatabaseHas('sales', ['id' => $sale2->id]);
        $this->assertEquals(10.0, (float) ManageStock::where('product_id', $this->product->id)->value('quantity'));
    }

    private function createSchema(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            return;
        }

        $tables = [
            'stock_movements', 'media', 'sale_return_items', 'sales_return', 'sales_payments',
            'sale_items', 'sales', 'manage_stocks', 'products', 'main_products',
            'units', 'base_units', 'payment_methods', 'customers', 'warehouses',
            'subscriptions', 'plan_features', 'plans', 'sadmin_settings',
            'model_has_roles', 'model_has_permissions', 'role_has_permissions',
            'roles', 'permissions', 'users', 'stores',
        ];
        foreach ($tables as $t) {
            Schema::dropIfExists($t);
        }

        Schema::create('stores', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('tenant_id'); $t->tinyInteger('status')->default(1); $t->timestamps(); });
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
        Schema::create('base_units', function (Blueprint $t) { $t->id(); $t->string('name'); $t->tinyInteger('is_default')->default(1); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('units', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('short_name')->default('pc'); $t->unsignedBigInteger('base_unit')->default(1); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('main_products', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('code'); $t->unsignedBigInteger('product_unit')->default(1); $t->tinyInteger('product_type')->default(1); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('products', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('main_product_id')->nullable(); $t->string('name'); $t->string('code'); $t->float('product_price')->default(0); $t->float('product_cost')->default(0); $t->unsignedBigInteger('product_unit')->default(1); $t->unsignedBigInteger('sale_unit')->default(1); $t->unsignedBigInteger('purchase_unit')->default(1); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('manage_stocks', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('warehouse_id'); $t->unsignedBigInteger('product_id'); $t->float('quantity')->default(0); $t->tinyInteger('alert')->default(0); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('sales', function (Blueprint $t) { $t->id(); $t->date('date'); $t->unsignedBigInteger('customer_id'); $t->unsignedBigInteger('warehouse_id'); $t->string('reference_code')->nullable(); $t->float('grand_total')->default(0); $t->float('paid_amount')->default(0); $t->tinyInteger('status')->default(1); $t->tinyInteger('payment_status')->default(1); $t->tinyInteger('payment_type')->default(1); $t->unsignedBigInteger('user_id')->nullable(); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('sale_items', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('sale_id'); $t->unsignedBigInteger('product_id'); $t->float('product_price')->default(0); $t->float('net_unit_price')->default(0); $t->float('quantity')->default(0); $t->float('sub_total')->default(0); $t->unsignedBigInteger('sale_unit')->default(1); $t->timestamps(); });
        Schema::create('sales_payments', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('sale_id'); $t->float('amount')->default(0); $t->timestamps(); });
        Schema::create('sales_return', function (Blueprint $t) { $t->id(); $t->date('date'); $t->unsignedBigInteger('sale_id'); $t->unsignedBigInteger('customer_id'); $t->unsignedBigInteger('warehouse_id'); $t->string('reference_code')->nullable(); $t->float('grand_total')->default(0); $t->tinyInteger('status')->default(1); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('sale_return_items', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('sale_return_id'); $t->unsignedBigInteger('product_id'); $t->float('quantity')->default(0); $t->timestamps(); });
        Schema::create('media', function (Blueprint $t) { $t->id(); $t->string('model_type'); $t->unsignedBigInteger('model_id'); $t->string('collection_name')->nullable(); $t->string('name')->nullable(); $t->string('file_name')->nullable(); $t->timestamps(); });
        Schema::create('stock_movements', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('warehouse_id'); $t->unsignedBigInteger('product_id'); $t->string('type'); $t->float('quantity_change'); $t->float('quantity_before')->default(0); $t->float('quantity_after')->default(0); $t->float('unit_cost')->nullable(); $t->string('reference_type')->nullable(); $t->unsignedBigInteger('reference_id')->nullable(); $t->unsignedBigInteger('user_id')->nullable(); $t->string('note')->nullable(); $t->string('tenant_id')->nullable(); $t->timestamps(); });
    }
}
