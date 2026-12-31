<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckPlanFeature;
use App\Http\Middleware\CheckSubscription;
use App\Http\Middleware\EnsureSubscriptionAccountOwner;
use App\Models\BaseUnit;
use App\Models\Currency;
use App\Models\ManageStock;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchasePayment;
use App\Models\PurchaseReturn;
use App\Models\Role;
use App\Models\Setting;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Repositories\PurchaseRepository;
use App\Repositories\PurchaseReturnRepository;
use App\Services\SupplierLedger\PurchasePaymentService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Tests\TestCase;

class Phase1GateBHigh03PurchasePaymentMethodSecurityTest extends TestCase
{
    private string $tenantA = 'high03p_tenant_a';
    private string $tenantB = 'high03p_tenant_b';

    private User $adminA;
    private User $adminB;
    private User $superAdminNull;
    private User $superAdminTenantA;

    private Warehouse $warehouseA;
    private Warehouse $warehouseB;
    private Supplier $supplierA;
    private Supplier $supplierB;
    private Unit $unitA;
    private Unit $unitB;
    private Product $productA;
    private Product $productB;

    private PaymentMethod $cashMethodA;
    private PaymentMethod $bankMethodA;
    private PaymentMethod $cashMethodB;

    protected function setUp(): void
    {
        parent::setUp();

        if (
            DB::connection()->getDriverName() !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:'
        ) {
            $this->fail('HIGH-03 Purchase regression tests must run strictly against isolated SQLite :memory:.');
        }

        $this->withoutMiddleware([
            CheckSubscription::class,
            CheckPlanFeature::class,
            EnsureSubscriptionAccountOwner::class,
        ]);

        $this->buildSqliteSchema();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->seedFixtures();
    }

    private function buildSqliteSchema(): void
    {
        Schema::dropAllTables();

        Schema::create('tenants', function (Blueprint $t) {
            $t->string('id')->primary();
            $t->string('store_id')->nullable();
            $t->text('data')->nullable();
            $t->timestamps();
        });
        Schema::create('currencies', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
            $t->string('code');
            $t->string('symbol');
            $t->timestamps();
        });
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->unsignedBigInteger('owner_user_id')->nullable();
            $t->string('first_name')->nullable();
            $t->string('last_name')->nullable();
            $t->string('email')->unique();
            $t->string('password');
            $t->string('language')->default('en');
            $t->integer('status')->default(1);
            $t->boolean('is_active')->default(true);
            $t->timestamp('email_verified_at')->nullable();
            $t->timestamps();
        });
        Schema::create('stores', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('display_name')->nullable();
            $t->string('tenant_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->integer('status')->default(1);
            $t->timestamps();
        });
        Schema::create('user_stores', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('store_id');
            $t->timestamps();
        });
        Schema::create('roles', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('display_name')->nullable();
            $t->string('guard_name')->default('web');
            $t->string('tenant_id')->nullable();
            $t->unsignedBigInteger('owner_user_id')->nullable();
            $t->boolean('is_system_preset')->default(false);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('permissions', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('display_name')->nullable();
            $t->string('guard_name')->default('web');
            $t->timestamps();
        });
        Schema::create('model_has_roles', function (Blueprint $t) {
            $t->unsignedBigInteger('role_id');
            $t->string('model_type');
            $t->unsignedBigInteger('model_id');
        });
        Schema::create('model_has_permissions', function (Blueprint $t) {
            $t->unsignedBigInteger('permission_id');
            $t->string('model_type');
            $t->unsignedBigInteger('model_id');
        });
        Schema::create('role_has_permissions', function (Blueprint $t) {
            $t->unsignedBigInteger('permission_id');
            $t->unsignedBigInteger('role_id');
        });
        Schema::create('settings', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->string('key');
            $t->text('value')->nullable();
            $t->timestamps();
        });
        Schema::create('sadmin_settings', function (Blueprint $t) {
            $t->id();
            $t->string('key');
            $t->text('value')->nullable();
            $t->timestamps();
        });
        Schema::create('base_units', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->string('name');
            $t->boolean('is_default')->default(false);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('units', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->string('name');
            $t->string('short_name')->nullable();
            $t->unsignedBigInteger('base_unit')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('payment_methods', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->string('name');
            $t->boolean('status')->default(true);
            $t->string('drawer_impact_type', 20)->nullable();
            $t->boolean('is_system_default')->default(false);
            $t->timestamps();
        });
        Schema::create('warehouses', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->unsignedBigInteger('store_id')->nullable();
            $t->string('name');
            $t->boolean('status')->default(true);
            $t->boolean('pos_enabled')->default(true);
            $t->timestamps();
        });
        Schema::create('suppliers', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->string('name');
            $t->string('email')->nullable();
            $t->string('phone')->nullable();
            $t->string('country')->nullable();
            $t->string('city')->nullable();
            $t->string('address')->nullable();
            $t->decimal('opening_balance', 15, 2)->default(0);
            $t->string('opening_balance_type', 32)->default('payable');
            $t->date('opening_balance_date')->nullable();
            $t->text('opening_balance_notes')->nullable();
            $t->unsignedBigInteger('opening_balance_updated_by')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('products', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->unsignedBigInteger('main_product_id')->nullable();
            $t->string('name');
            $t->string('code')->nullable();
            $t->decimal('product_cost', 15, 2)->default(0);
            $t->decimal('product_price', 15, 2)->default(0);
            $t->unsignedBigInteger('product_unit')->nullable();
            $t->unsignedBigInteger('purchase_unit')->nullable();
            $t->unsignedBigInteger('sale_unit')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('manage_stocks', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->unsignedBigInteger('warehouse_id');
            $t->unsignedBigInteger('product_id');
            $t->decimal('quantity', 15, 2)->default(0);
            $t->decimal('alert', 15, 2)->default(0);
            $t->timestamps();
        });
        Schema::create('stock_movements', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->unsignedBigInteger('warehouse_id');
            $t->unsignedBigInteger('product_id');
            $t->string('type')->nullable();
            $t->decimal('quantity_change', 15, 4)->default(0);
            $t->decimal('quantity_before', 15, 4)->default(0);
            $t->decimal('quantity_after', 15, 4)->default(0);
            $t->decimal('unit_cost', 15, 4)->nullable();
            $t->string('reference_type')->nullable();
            $t->unsignedBigInteger('reference_id')->nullable();
            $t->string('note')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->timestamps();
        });
        Schema::create('inventory_cost_layers', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->unsignedBigInteger('warehouse_id');
            $t->unsignedBigInteger('product_id');
            $t->string('source_type')->nullable();
            $t->unsignedBigInteger('source_id')->nullable();
            $t->unsignedBigInteger('source_item_id')->nullable();
            $t->decimal('unit_cost', 15, 6)->default(0);
            $t->decimal('quantity_initial', 15, 6)->default(0);
            $t->decimal('quantity_remaining', 15, 6)->default(0);
            $t->timestamp('received_at')->nullable();
            $t->string('status', 30)->nullable();
            $t->timestamp('reversed_at')->nullable();
            $t->timestamps();
        });
        Schema::create('inventory_cost_batch_snapshots', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->string('batch_type', 50);
            $t->unsignedBigInteger('warehouse_id');
            $t->unsignedBigInteger('product_id');
            $t->unsignedBigInteger('reference_id');
            $t->unsignedBigInteger('reference_item_id')->nullable();
            $t->unsignedBigInteger('layer_id')->nullable();
            $t->decimal('quantity', 15, 6)->default(0);
            $t->decimal('unit_cost', 15, 6)->default(0);
            $t->timestamp('occurred_at')->nullable();
            $t->timestamps();
        });
        Schema::create('purchases', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->date('date');
            $t->unsignedBigInteger('supplier_id');
            $t->unsignedBigInteger('warehouse_id');
            $t->decimal('tax_rate', 15, 2)->default(0);
            $t->decimal('tax_amount', 15, 2)->default(0);
            $t->decimal('discount', 15, 2)->default(0);
            $t->decimal('shipping', 15, 2)->default(0);
            $t->decimal('grand_total', 15, 2)->default(0);
            $t->decimal('received_amount', 15, 2)->default(0);
            $t->decimal('paid_amount', 15, 2)->nullable();
            $t->decimal('partial_amount', 15, 2)->nullable();
            $t->unsignedBigInteger('payment_type')->nullable();
            $t->integer('payment_status')->default(2);
            $t->text('notes')->nullable();
            $t->integer('status')->default(1);
            $t->string('reference_code')->nullable();
            $t->integer('is_return')->default(0);
            $t->string('lifecycle_state', 32)->default('posted');
            $t->timestamps();
        });
        Schema::create('purchase_items', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('purchase_id');
            $t->unsignedBigInteger('product_id');
            $t->decimal('product_cost', 15, 2)->default(0);
            $t->decimal('net_unit_cost', 15, 2)->default(0);
            $t->integer('tax_type')->default(1);
            $t->decimal('tax_value', 15, 2)->default(0);
            $t->decimal('tax_amount', 15, 2)->default(0);
            $t->integer('discount_type')->default(2);
            $t->decimal('discount_value', 15, 2)->default(0);
            $t->decimal('discount_amount', 15, 2)->default(0);
            $t->unsignedBigInteger('purchase_unit')->nullable();
            $t->decimal('quantity', 15, 2)->default(1);
            $t->decimal('sub_total', 15, 2)->default(0);
            $t->timestamps();
        });
        Schema::create('purchases_return', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->unsignedBigInteger('purchase_id')->nullable();
            $t->date('date');
            $t->unsignedBigInteger('supplier_id');
            $t->unsignedBigInteger('warehouse_id');
            $t->decimal('tax_rate', 15, 2)->default(0);
            $t->decimal('tax_amount', 15, 2)->default(0);
            $t->decimal('discount', 15, 2)->default(0);
            $t->decimal('shipping', 15, 2)->default(0);
            $t->decimal('grand_total', 15, 2)->default(0);
            $t->decimal('received_amount', 15, 2)->default(0);
            $t->decimal('paid_amount', 15, 2)->nullable();
            $t->unsignedBigInteger('payment_type')->nullable();
            $t->integer('payment_status')->default(2);
            $t->text('notes')->nullable();
            $t->integer('status')->default(1);
            $t->string('reference_code')->nullable();
            $t->string('lifecycle_state', 32)->default('posted');
            $t->timestamps();
        });
        Schema::create('purchases_return_items', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('purchase_return_id');
            $t->unsignedBigInteger('product_id');
            $t->decimal('product_cost', 15, 2)->default(0);
            $t->decimal('net_unit_cost', 15, 2)->default(0);
            $t->integer('tax_type')->default(1);
            $t->decimal('tax_value', 15, 2)->default(0);
            $t->decimal('tax_amount', 15, 2)->default(0);
            $t->integer('discount_type')->default(2);
            $t->decimal('discount_value', 15, 2)->default(0);
            $t->decimal('discount_amount', 15, 2)->default(0);
            $t->unsignedBigInteger('purchase_unit')->nullable();
            $t->decimal('quantity', 15, 2)->default(1);
            $t->decimal('sub_total', 15, 2)->default(0);
            $t->timestamps();
        });
        Schema::create('purchase_payments', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->unsignedBigInteger('supplier_id');
            $t->unsignedBigInteger('purchase_return_id')->nullable();
            $t->string('entry_type', 32)->default('payment');
            $t->unsignedBigInteger('reverses_payment_id')->nullable();
            $t->string('status', 32)->default('posted');
            $t->date('payment_date')->nullable();
            $t->unsignedBigInteger('payment_type')->nullable();
            $t->decimal('amount', 15, 2)->default(0);
            $t->string('reference')->nullable();
            $t->text('notes')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
        });
        Schema::create('purchase_payment_allocations', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->unsignedBigInteger('supplier_id');
            $t->string('allocation_type', 32);
            $t->string('target_type', 32);
            $t->unsignedBigInteger('purchase_id')->nullable();
            $t->unsignedBigInteger('payment_id')->nullable();
            $t->unsignedBigInteger('purchase_return_id')->nullable();
            $t->unsignedBigInteger('reverses_allocation_id')->nullable();
            $t->string('status', 32)->default('posted');
            $t->decimal('amount', 15, 2)->default(0);
            $t->text('notes')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
        });
        Schema::create('ledger_quarantine_exclusions', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->string('table_name');
            $t->unsignedBigInteger('record_id');
            $t->timestamps();
        });
        Schema::create('system_notifications', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->string('category')->nullable();
            $t->string('event_type')->nullable();
            $t->string('priority')->nullable();
            $t->string('title')->nullable();
            $t->text('message')->nullable();
            $t->string('action_url')->nullable();
            $t->string('entity_type')->nullable();
            $t->unsignedBigInteger('entity_id')->nullable();
            $t->string('required_permission')->nullable();
            $t->string('dedupe_key')->nullable();
            $t->timestamp('read_at')->nullable();
            $t->timestamps();
        });
    }

    private function seedFixtures(): void
    {
        $usd = Currency::create(['name' => 'US Dollar', 'code' => 'USD', 'symbol' => '$']);

        DB::table('tenants')->insert([
            ['id' => $this->tenantA, 'store_id' => '1', 'created_at' => now(), 'updated_at' => now()],
            ['id' => $this->tenantB, 'store_id' => '2', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $perms = [
            'manage_purchase', 'create_purchase', 'edit_purchase', 'view_purchase',
            'manage_purchase_return', 'create_purchase_return', 'edit_purchase_return', 'view_purchase_return',
            'manage_suppliers', 'view_suppliers',
        ];
        $adminRole = Role::withoutGlobalScopes()->create([
            'name' => Role::ADMIN,
            'display_name' => 'Admin',
            'guard_name' => 'web',
            'is_system_preset' => true,
        ]);
        $superRole = Role::withoutGlobalScopes()->create([
            'name' => Role::SUPER_ADMIN,
            'display_name' => 'Super Admin',
            'guard_name' => 'web',
            'is_system_preset' => true,
        ]);
        foreach ($perms as $p) {
            $perm = Permission::create([
                'name' => $p,
                'display_name' => $p,
                'guard_name' => 'web',
            ]);
            $adminRole->givePermissionTo($perm);
            $superRole->givePermissionTo($perm);
        }

        $suffix = Str::lower(Str::random(6));
        $this->adminA = User::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA,
            'first_name' => 'Admin',
            'last_name' => 'A',
            'email' => "h3p_a_{$suffix}@test.local",
            'password' => Hash::make('secret123'),
            'status' => 1,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
        $this->adminA->assignRole($adminRole);

        $this->adminB = User::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantB,
            'first_name' => 'Admin',
            'last_name' => 'B',
            'email' => "h3p_b_{$suffix}@test.local",
            'password' => Hash::make('secret123'),
            'status' => 1,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
        $this->adminB->assignRole($adminRole);

        $this->superAdminNull = User::withoutGlobalScopes()->create([
            'tenant_id' => null,
            'first_name' => 'Super',
            'last_name' => 'Null',
            'email' => "h3p_sanull_{$suffix}@test.local",
            'password' => Hash::make('secret123'),
            'status' => 1,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
        $this->superAdminNull->assignRole($superRole);

        $this->superAdminTenantA = User::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA,
            'first_name' => 'Super',
            'last_name' => 'A',
            'email' => "h3p_saa_{$suffix}@test.local",
            'password' => Hash::make('secret123'),
            'status' => 1,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
        $this->superAdminTenantA->assignRole($superRole);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $storeA = Store::create(['name' => 'Store A', 'tenant_id' => $this->tenantA, 'user_id' => $this->adminA->id, 'status' => 1]);
        $storeB = Store::create(['name' => 'Store B', 'tenant_id' => $this->tenantB, 'user_id' => $this->adminB->id, 'status' => 1]);

        DB::table('user_stores')->insert([
            ['user_id' => $this->adminA->id, 'store_id' => $storeA->id, 'created_at' => now(), 'updated_at' => now()],
            ['user_id' => $this->adminB->id, 'store_id' => $storeB->id, 'created_at' => now(), 'updated_at' => now()],
            ['user_id' => $this->superAdminTenantA->id, 'store_id' => $storeA->id, 'created_at' => now(), 'updated_at' => now()],
        ]);

        Setting::insert([
            ['tenant_id' => $this->tenantA, 'key' => 'currency', 'value' => (string) $usd->id],
            ['tenant_id' => $this->tenantA, 'key' => 'purchase_code', 'value' => 'PU'],
            ['tenant_id' => $this->tenantA, 'key' => 'purchase_return_code', 'value' => 'PR'],
            ['tenant_id' => $this->tenantB, 'key' => 'currency', 'value' => (string) $usd->id],
            ['tenant_id' => $this->tenantB, 'key' => 'purchase_code', 'value' => 'PU'],
            ['tenant_id' => $this->tenantB, 'key' => 'purchase_return_code', 'value' => 'PR'],
        ]);

        $this->warehouseA = Warehouse::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA,
            'store_id' => $storeA->id,
            'name' => 'WH A',
            'status' => true,
            'pos_enabled' => true,
        ]);
        $this->warehouseB = Warehouse::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantB,
            'store_id' => $storeB->id,
            'name' => 'WH B',
            'status' => true,
            'pos_enabled' => true,
        ]);

        $this->supplierA = Supplier::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA,
            'name' => 'Supplier A',
            'is_active' => true,
        ]);
        $this->supplierB = Supplier::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantB,
            'name' => 'Supplier B',
            'is_active' => true,
        ]);

        $baseUnitA = BaseUnit::withoutGlobalScopes()->create(['tenant_id' => $this->tenantA, 'name' => 'Piece A']);
        $this->unitA = Unit::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA,
            'name' => 'Pc A',
            'short_name' => 'pc',
            'base_unit' => $baseUnitA->id,
        ]);
        $baseUnitB = BaseUnit::withoutGlobalScopes()->create(['tenant_id' => $this->tenantB, 'name' => 'Piece B']);
        $this->unitB = Unit::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantB,
            'name' => 'Pc B',
            'short_name' => 'pc',
            'base_unit' => $baseUnitB->id,
        ]);

        $this->productA = Product::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA,
            'name' => 'Widget A',
            'code' => "PWA_{$suffix}",
            'product_cost' => 10,
            'product_price' => 25,
            'product_unit' => $baseUnitA->id,
            'purchase_unit' => $this->unitA->id,
            'sale_unit' => $this->unitA->id,
            'is_active' => true,
        ]);
        $this->productB = Product::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantB,
            'name' => 'Widget B',
            'code' => "PWB_{$suffix}",
            'product_cost' => 10,
            'product_price' => 30,
            'product_unit' => $baseUnitB->id,
            'purchase_unit' => $this->unitB->id,
            'sale_unit' => $this->unitB->id,
            'is_active' => true,
        ]);

        ManageStock::withoutGlobalScopes()->insert([
            ['tenant_id' => $this->tenantA, 'warehouse_id' => $this->warehouseA->id, 'product_id' => $this->productA->id, 'quantity' => 50, 'alert' => 5],
            ['tenant_id' => $this->tenantB, 'warehouse_id' => $this->warehouseB->id, 'product_id' => $this->productB->id, 'quantity' => 50, 'alert' => 5],
        ]);

        $this->cashMethodA = PaymentMethod::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA,
            'name' => 'Cash',
            'status' => true,
            'drawer_impact_type' => PaymentMethod::IMPACT_CASH,
        ]);
        $this->bankMethodA = PaymentMethod::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA,
            'name' => 'Bank',
            'status' => true,
            'drawer_impact_type' => PaymentMethod::IMPACT_NON_CASH,
        ]);
        $this->cashMethodB = PaymentMethod::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantB,
            'name' => 'Cash B',
            'status' => true,
            'drawer_impact_type' => PaymentMethod::IMPACT_CASH,
        ]);
    }

    private function purchasePayload(array $overrides = []): array
    {
        $qty = 4;
        $cost = 10.0;
        $sub = $qty * $cost;

        return array_merge([
            'date' => '2026-12-26',
            'supplier_id' => $this->supplierA->id,
            'warehouse_id' => $this->warehouseA->id,
            'tax_rate' => 0,
            'discount' => 0,
            'shipping' => 0,
            'status' => Purchase::RECEIVED,
            'payment_status' => Purchase::PAID,
            'payment_type' => $this->cashMethodA->id,
            'paid_amount' => $sub,
            'received_amount' => $sub,
            'purchase_items' => [[
                'product_id' => $this->productA->id,
                'product_cost' => $cost,
                'tax_type' => 1,
                'tax_value' => 0,
                'discount_type' => 2,
                'discount_value' => 0,
                'purchase_unit' => $this->unitA->id,
                'quantity' => $qty,
            ]],
        ], $overrides);
    }

    public function test_purchase_create_and_update_reject_invalid_and_cross_tenant_payment_types(): void
    {
        $badValues = [true, false, 1.5, '1.5', '1abc', 'cash', 0, -1, $this->cashMethodB->id, 999999];
        foreach ($badValues as $bad) {
            $this->actingAs($this->adminA, 'sanctum')
                ->postJson('/api/purchases', $this->purchasePayload(['payment_type' => $bad]))
                ->assertStatus(422);
        }

        // Super Admin cannot mix Tenant B payment_type with Tenant A supplier/warehouse (with or without active store)
        $this->actingAs($this->superAdminNull, 'sanctum')
            ->postJson('/api/purchases', $this->purchasePayload(['payment_type' => $this->cashMethodB->id]))
            ->assertStatus(422);

        $this->actingAs($this->superAdminTenantA, 'sanctum')
            ->postJson('/api/purchases', $this->purchasePayload(['payment_type' => $this->cashMethodB->id]))
            ->assertStatus(422);

        // Positive create with valid Tenant A payment method
        $resp = $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/purchases', $this->purchasePayload())
            ->assertStatus(201);
        $purchaseId = (int) $resp->json('data.id');
        $purchase = Purchase::withoutGlobalScopes()->with('purchaseItems')->findOrFail($purchaseId);
        $this->assertSame($this->cashMethodA->id, (int) $purchase->payment_type);
        $this->assertSame($this->cashMethodA->id, (int) PurchasePayment::withoutGlobalScopes()->where('tenant_id', $this->tenantA)->value('payment_type'));

        $pItemId = $purchase->purchaseItems->first()->id;
        $updateItem = [
            'purchase_item_id' => $pItemId,
            'product_id' => $this->productA->id,
            'product_cost' => 10.0,
            'tax_type' => 1,
            'tax_value' => 0,
            'discount_type' => 2,
            'discount_value' => 0,
            'purchase_unit' => $this->unitA->id,
            'quantity' => 4,
        ];

        // Update rejects invalid & cross-tenant payment_type (including Super Admin cross-tenant)
        foreach ([true, 1.5, '1abc', 0, -2, $this->cashMethodB->id] as $bad) {
            $this->actingAs($this->adminA, 'sanctum')
                ->putJson("/api/purchases/{$purchaseId}", $this->purchasePayload([
                    'payment_type' => $bad,
                    'purchase_items' => [$updateItem],
                ]))
                ->assertStatus(422);
        }

        $this->actingAs($this->superAdminNull, 'sanctum')
            ->putJson("/api/purchases/{$purchaseId}", $this->purchasePayload([
                'payment_type' => $this->cashMethodB->id,
                'purchase_items' => [$updateItem],
            ]))
            ->assertStatus(422);

        // Update with omitted/null payment_type preserves existing payment_type
        $updateOmitPayload = $this->purchasePayload(['purchase_items' => [$updateItem], 'notes' => 'Updated note']);
        unset($updateOmitPayload['payment_type']);
        $this->actingAs($this->adminA, 'sanctum')
            ->putJson("/api/purchases/{$purchaseId}", $updateOmitPayload)
            ->assertStatus(200);
        $this->assertSame($this->cashMethodA->id, (int) $purchase->fresh()->payment_type);

        $this->actingAs($this->adminA, 'sanctum')
            ->putJson("/api/purchases/{$purchaseId}", $this->purchasePayload([
                'payment_type' => null,
                'purchase_items' => [$updateItem],
            ]))
            ->assertStatus(200);
        $this->assertSame($this->cashMethodA->id, (int) $purchase->fresh()->payment_type);

        // Update with valid bankMethodA updates payment_type
        $this->actingAs($this->adminA, 'sanctum')
            ->putJson("/api/purchases/{$purchaseId}", $this->purchasePayload([
                'payment_type' => $this->bankMethodA->id,
                'purchase_items' => [$updateItem],
            ]))
            ->assertStatus(200);
        $this->assertSame($this->bankMethodA->id, (int) $purchase->fresh()->payment_type);

        // Reject updating voided/reversed purchase
        Purchase::withoutGlobalScopes()->whereKey($purchaseId)->update(['lifecycle_state' => 'voided']);
        $this->actingAs($this->adminA, 'sanctum')
            ->putJson("/api/purchases/{$purchaseId}", $this->purchasePayload([
                'purchase_items' => [$updateItem],
            ]))
            ->assertStatus(422);
    }

    public function test_purchase_return_create_and_update_enforce_high03_payment_security_and_amount_bounds(): void
    {
        $purchase = Purchase::withoutGlobalScopes()->create([
            'date' => '2026-12-26',
            'supplier_id' => $this->supplierA->id,
            'warehouse_id' => $this->warehouseA->id,
            'grand_total' => 40,
            'received_amount' => 40,
            'paid_amount' => 40,
            'payment_type' => $this->cashMethodA->id,
            'payment_status' => Purchase::PAID,
            'status' => Purchase::RECEIVED,
            'reference_code' => 'PU_TEST_1',
        ]);
        $purchase->forceFill(['tenant_id' => $this->tenantA])->save();
        $purchase->purchaseItems()->create([
            'product_id' => $this->productA->id,
            'product_cost' => 10,
            'net_unit_cost' => 10,
            'tax_type' => 1,
            'tax_value' => 0,
            'tax_amount' => 0,
            'discount_type' => 2,
            'discount_value' => 0,
            'discount_amount' => 0,
            'purchase_unit' => $this->unitA->id,
            'quantity' => 4,
            'sub_total' => 40,
        ]);

        $buildReturn = fn (array $overrides = []): array => array_merge([
            'date' => '2026-12-26',
            'purchase_id' => $purchase->id,
            'supplier_id' => $this->supplierA->id,
            'warehouse_id' => $this->warehouseA->id,
            'tax_rate' => 0,
            'discount' => 0,
            'shipping' => 0,
            'status' => PurchaseReturn::COMPLETED,
            'payment_status' => PurchaseReturn::PAID,
            'payment_type' => $this->cashMethodA->id,
            'paid_amount' => 20,
            'received_amount' => 20,
            'purchase_return_items' => [[
                'product_id' => $this->productA->id,
                'product_cost' => 10,
                'tax_type' => 1,
                'tax_value' => 0,
                'discount_type' => 2,
                'discount_value' => 0,
                'purchase_unit' => $this->unitA->id,
                'quantity' => 2,
            ]],
        ], $overrides);

        // Reject invalid/cross-tenant payment_type
        foreach ([true, false, 1.5, '1abc', 'cash', 0, -1, $this->cashMethodB->id] as $bad) {
            $this->actingAs($this->adminA, 'sanctum')
                ->postJson('/api/purchases-return', $buildReturn(['payment_type' => $bad]))
                ->assertStatus(422);
        }

        $this->actingAs($this->superAdminNull, 'sanctum')
            ->postJson('/api/purchases-return', $buildReturn(['payment_type' => $this->cashMethodB->id]))
            ->assertStatus(422);

        // Reject overpayment and UNPAID with paid_amount/received_amount > 0
        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/purchases-return', $buildReturn(['paid_amount' => 50, 'received_amount' => 20]))
            ->assertStatus(422);

        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/purchases-return', $buildReturn(['paid_amount' => 20, 'received_amount' => 50]))
            ->assertStatus(422);

        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/purchases-return', $buildReturn([
                'payment_status' => PurchaseReturn::UNPAID,
                'paid_amount' => 10,
                'received_amount' => 0,
            ]))
            ->assertStatus(422);

        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/purchases-return', $buildReturn([
                'payment_status' => PurchaseReturn::UNPAID,
                'paid_amount' => 0,
                'received_amount' => 10,
            ]))
            ->assertStatus(422);

        // Positive PAID return create
        $prResp = $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/purchases-return', $buildReturn());
        $this->assertSame(201, $prResp->status(), $prResp->getContent());
        $prId = (int) $prResp->json('data.id');
        $pr = PurchaseReturn::withoutGlobalScopes()->with('purchaseReturnItems')->findOrFail($prId);
        $this->assertSame($this->cashMethodA->id, (int) $pr->payment_type);

        // Update with UNPAID overpayment or cross-tenant payment_type rejected 422
        $prItemId = $pr->purchaseReturnItems->first()->id;
        $updateItem = [
            'purchase_return_item_id' => $prItemId,
            'product_id' => $this->productA->id,
            'product_cost' => 10,
            'tax_type' => 1,
            'tax_value' => 0,
            'discount_type' => 2,
            'discount_value' => 0,
            'purchase_unit' => $this->unitA->id,
            'quantity' => 2,
        ];

        $this->actingAs($this->adminA, 'sanctum')
            ->putJson("/api/purchases-return/{$prId}", $buildReturn([
                'payment_type' => $this->cashMethodB->id,
                'purchase_return_items' => [$updateItem],
            ]))
            ->assertStatus(422);

        $this->actingAs($this->adminA, 'sanctum')
            ->putJson("/api/purchases-return/{$prId}", $buildReturn([
                'paid_amount' => 25,
                'purchase_return_items' => [$updateItem],
            ]))
            ->assertStatus(422);

        // Update with null/omitted payment_type preserves existing payment_type
        $omitPayload = $buildReturn(['purchase_return_items' => [$updateItem]]);
        unset($omitPayload['payment_type']);
        $this->actingAs($this->adminA, 'sanctum')
            ->putJson("/api/purchases-return/{$prId}", $omitPayload)
            ->assertStatus(200);
        $this->assertSame($this->cashMethodA->id, (int) $pr->fresh()->payment_type);

        // Repository updatePurchaseReturnCalculation transactionally locks, preserves payment_type, rejects cross-tenant
        $this->be($this->adminA);
        $repo = app(PurchaseReturnRepository::class);
        $updated = $repo->updatePurchaseReturnCalculation(['discount' => 0, 'tax_rate' => 0, 'shipping' => 0, 'payment_type' => null], $prId);
        $this->assertSame($this->cashMethodA->id, (int) $updated->payment_type);

        $this->be($this->adminB);
        try {
            $repo->updatePurchaseReturnCalculation(['discount' => 0, 'tax_rate' => 0, 'shipping' => 0], $prId);
            $this->fail('Expected ModelNotFoundException for cross-tenant updatePurchaseReturnCalculation.');
        } catch (ModelNotFoundException $e) {
            $this->assertTrue(true);
        }

        // Reject updating voided return
        $this->be($this->adminA);
        PurchaseReturn::withoutGlobalScopes()->whereKey($prId)->update(['lifecycle_state' => 'voided']);
        $this->actingAs($this->adminA, 'sanctum')
            ->putJson("/api/purchases-return/{$prId}", $buildReturn(['purchase_return_items' => [$updateItem]]))
            ->assertStatus(422);
    }

    public function test_supplier_record_payment_and_purchase_payment_service_reject_invalid_and_cross_tenant_methods(): void
    {
        // SupplierAPIController::recordPayment rejects booleans, floats, non-digits, <=0, cross-tenant payment_type
        foreach ([true, false, 1.5, '1abc', 'cash', 0, -1, $this->cashMethodB->id] as $bad) {
            $this->actingAs($this->adminA, 'sanctum')
                ->postJson("/api/suppliers/{$this->supplierA->id}/payments", [
                    'amount' => 15,
                    'payment_type' => $bad,
                ])
                ->assertStatus(422);
        }

        // Super Admin with active store Tenant A cannot pass Tenant B payment_type for Tenant A supplier
        $this->actingAs($this->superAdminTenantA, 'sanctum')
            ->postJson("/api/suppliers/{$this->supplierA->id}/payments", [
                'amount' => 15,
                'payment_type' => $this->cashMethodB->id,
            ])
            ->assertStatus(422);

        // Positive recordPayment succeeds (201)
        $this->actingAs($this->adminA, 'sanctum')
            ->postJson("/api/suppliers/{$this->supplierA->id}/payments", [
                'amount' => 15,
                'payment_type' => $this->bankMethodA->id,
            ])
            ->assertStatus(201);

        // Direct PurchasePaymentService checks: NO coercive (int) or silent null downgrade
        $service = app(PurchasePaymentService::class);
        foreach (['1abc', true, 1.5, 0, -5, $this->cashMethodB->id] as $bad) {
            try {
                $service->recordPayment($this->supplierA->id, ['amount' => 10, 'payment_type' => $bad], $this->adminA);
                $this->fail('Expected UnprocessableEntityHttpException in recordPayment.');
            } catch (UnprocessableEntityHttpException $e) {
                $this->assertSame(422, $e->getStatusCode());
            }
        }

        $po = Purchase::withoutGlobalScopes()->create([
            'date' => '2026-12-26',
            'supplier_id' => $this->supplierA->id,
            'warehouse_id' => $this->warehouseA->id,
            'grand_total' => 20,
            'received_amount' => 20,
            'paid_amount' => 20,
            'payment_type' => $this->cashMethodB->id, // injected foreign method
            'payment_status' => Purchase::PAID,
            'status' => Purchase::RECEIVED,
            'reference_code' => 'PU_BAD_PM',
        ]);
        $po->forceFill(['tenant_id' => $this->tenantA])->save();
        try {
            $service->recordPurchasePaymentAtCreation($po, ['paid_amount' => 20, 'payment_type' => $this->cashMethodB->id], $this->adminA);
            $this->fail('Expected UnprocessableEntityHttpException instead of silent null downgrade.');
        } catch (UnprocessableEntityHttpException $e) {
            $this->assertSame(422, $e->getStatusCode());
        }

        $pr = PurchaseReturn::withoutGlobalScopes()->create([
            'date' => '2026-12-26',
            'supplier_id' => $this->supplierA->id,
            'warehouse_id' => $this->warehouseA->id,
            'grand_total' => 20,
            'received_amount' => 20,
            'paid_amount' => 20,
            'payment_type' => $this->cashMethodB->id, // injected foreign method
            'payment_status' => PurchaseReturn::PAID,
            'status' => PurchaseReturn::COMPLETED,
            'reference_code' => 'PR_BAD_PM',
        ]);
        $pr->forceFill(['tenant_id' => $this->tenantA])->save();
        try {
            $service->applyPurchaseReturnSettlement($pr, $this->adminA);
            $this->fail('Expected UnprocessableEntityHttpException in applyPurchaseReturnSettlement instead of silent null downgrade.');
        } catch (UnprocessableEntityHttpException $e) {
            $this->assertSame(422, $e->getStatusCode());
        }

        // Defense-in-depth PurchaseRepository rejects cross-tenant supplier/warehouse/product
        $this->be($this->adminA);
        $purchaseRepo = app(PurchaseRepository::class);
        try {
            $purchaseRepo->storePurchase($this->purchasePayload(['supplier_id' => $this->supplierB->id]));
            $this->fail('Expected UnprocessableEntityHttpException for cross-tenant supplier.');
        } catch (UnprocessableEntityHttpException $e) {
            $this->assertSame(422, $e->getStatusCode());
        }
    }

    public function test_purchase_pdf_download_is_null_safe_when_payment_method_missing(): void
    {
        $purchase = Purchase::withoutGlobalScopes()->create([
            'date' => '2026-12-26',
            'supplier_id' => $this->supplierA->id,
            'warehouse_id' => $this->warehouseA->id,
            'grand_total' => 40,
            'received_amount' => 40,
            'paid_amount' => 40,
            'payment_type' => 999999, // missing/deleted method
            'payment_status' => Purchase::PAID,
            'status' => Purchase::RECEIVED,
            'reference_code' => 'PU_PDF_NULLSAFE',
        ]);
        $purchase->forceFill(['tenant_id' => $this->tenantA])->save();

        $resp = $this->actingAs($this->adminA, 'sanctum')
            ->getJson("/api/purchase-pdf-download/{$purchase->id}");
        $this->assertSame(200, $resp->status(), $resp->getContent());
        $this->assertNotEmpty($resp->json('data.purchase_pdf_url'));

        // Cross-tenant payment method ID on a Purchase never resolves Tenant B's PaymentMethod name
        $purchase->forceFill(['payment_type' => $this->cashMethodB->id])->save();
        $respCross = $this->actingAs($this->adminA, 'sanctum')
            ->getJson("/api/purchase-pdf-download/{$purchase->id}");
        $this->assertSame(200, $respCross->status(), $respCross->getContent());
        $this->assertNotEmpty($respCross->json('data.purchase_pdf_url'));
    }

    public function test_superadmin_cross_tenant_mixing_on_purchase_and_purchase_return_is_rejected(): void
    {
        // Super Admin cannot mix Supplier A + Warehouse B or Supplier A + Warehouse A + PaymentMethod B
        $this->actingAs($this->superAdminNull, 'sanctum')
            ->postJson('/api/purchases', $this->purchasePayload([
                'supplier_id' => $this->supplierA->id,
                'warehouse_id' => $this->warehouseB->id,
                'payment_type' => $this->cashMethodA->id,
            ]))
            ->assertStatus(422);

        $this->actingAs($this->superAdminNull, 'sanctum')
            ->postJson('/api/purchases-return', [
                'date' => '2026-12-26',
                'supplier_id' => $this->supplierA->id,
                'warehouse_id' => $this->warehouseB->id,
                'tax_rate' => 0,
                'discount' => 0,
                'shipping' => 0,
                'status' => PurchaseReturn::COMPLETED,
                'payment_status' => PurchaseReturn::PAID,
                'payment_type' => $this->cashMethodB->id,
                'paid_amount' => 10,
                'received_amount' => 10,
                'purchase_return_items' => [[
                    'product_id' => $this->productA->id,
                    'product_cost' => 10,
                    'tax_type' => 1,
                    'tax_value' => 0,
                    'discount_type' => 2,
                    'discount_value' => 0,
                    'purchase_unit' => $this->unitA->id,
                    'quantity' => 1,
                ]],
            ])
            ->assertStatus(422);
    }
}
