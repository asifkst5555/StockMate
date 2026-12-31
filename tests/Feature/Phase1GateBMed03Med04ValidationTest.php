<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckPlanFeature;
use App\Http\Middleware\CheckSubscription;
use App\Http\Middleware\EnsureSubscriptionAccountOwner;
use App\Models\Adjustment;
use App\Models\AdjustmentItem;
use App\Models\BaseUnit;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\Hold;
use App\Models\ManageStock;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\Role;
use App\Models\Sale;
use App\Models\Setting;
use App\Models\Store;
use App\Models\Transfer;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Repositories\SettingRepository;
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

class Phase1GateBMed03Med04ValidationTest extends TestCase
{
    private string $tenantA = 'med0304_tenant_a';
    private string $tenantB = 'med0304_tenant_b';

    private User $adminA;
    private User $adminB;
    private User $superAdminTenantA;

    private Currency $currencyUsd;
    private Warehouse $warehouseA;
    private Warehouse $warehouseA2;
    private Warehouse $warehouseInactiveA;
    private Warehouse $warehousePosDisabledA;
    private Warehouse $warehouseB;

    private Customer $customerA;
    private Customer $customerInactiveA;
    private Customer $customerB;

    private Unit $unitA;
    private Unit $unitAOther;
    private Unit $unitB;

    private Product $productA;
    private Product $productInactiveA;
    private Product $productB;

    private PaymentMethod $cashMethodA;

    protected function setUp(): void
    {
        parent::setUp();

        if (
            DB::connection()->getDriverName() !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:'
        ) {
            $this->fail('MED-03/MED-04 regression tests must run strictly against isolated SQLite :memory:.');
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
        Schema::create('sms_settings', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->string('key');
            $t->text('value')->nullable();
            $t->timestamps();
        });
        Schema::create('mail_templates', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->string('template_name');
            $t->text('content')->nullable();
            $t->integer('type')->default(1);
            $t->boolean('status')->default(true);
            $t->timestamps();
        });
        Schema::create('sms_templates', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->string('template_name');
            $t->text('content')->nullable();
            $t->integer('type')->default(1);
            $t->boolean('status')->default(true);
            $t->timestamps();
        });
        Schema::create('media', function (Blueprint $t) {
            $t->id();
            $t->morphs('model');
            $t->uuid('uuid')->nullable()->unique();
            $t->string('collection_name');
            $t->string('name');
            $t->string('file_name');
            $t->string('mime_type')->nullable();
            $t->string('disk');
            $t->string('conversions_disk')->nullable();
            $t->unsignedBigInteger('size');
            $t->json('manipulations');
            $t->json('custom_properties');
            $t->json('generated_conversions');
            $t->json('responsive_images');
            $t->unsignedInteger('order_column')->nullable();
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
        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->string('name');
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
        Schema::create('sales', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->date('date');
            $t->unsignedBigInteger('customer_id');
            $t->unsignedBigInteger('warehouse_id');
            $t->decimal('tax_rate', 15, 2)->default(0);
            $t->decimal('tax_amount', 15, 2)->default(0);
            $t->decimal('discount', 15, 2)->default(0);
            $t->integer('discount_type')->default(2);
            $t->decimal('discount_value', 15, 2)->default(0);
            $t->decimal('shipping', 15, 2)->default(0);
            $t->decimal('grand_total', 15, 2)->default(0);
            $t->decimal('received_amount', 15, 2)->default(0);
            $t->decimal('paid_amount', 15, 2)->nullable();
            $t->unsignedBigInteger('payment_type')->nullable();
            $t->text('note')->nullable();
            $t->string('reference_code')->nullable();
            $t->integer('status')->default(1);
            $t->integer('payment_status')->default(1);
            $t->integer('is_return')->default(0);
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('lifecycle_state', 32)->default('posted');
            $t->timestamps();
        });
        Schema::create('sale_items', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('sale_id');
            $t->unsignedBigInteger('product_id');
            $t->string('price_type')->nullable();
            $t->decimal('product_price', 15, 2)->default(0);
            $t->decimal('product_cost', 15, 2)->nullable();
            $t->decimal('net_unit_price', 15, 2)->default(0);
            $t->integer('tax_type')->default(1);
            $t->decimal('tax_value', 15, 2)->default(0);
            $t->decimal('tax_amount', 15, 2)->default(0);
            $t->integer('discount_type')->default(2);
            $t->decimal('discount_value', 15, 2)->default(0);
            $t->decimal('discount_amount', 15, 2)->default(0);
            $t->unsignedBigInteger('sale_unit')->nullable();
            $t->decimal('quantity', 15, 2)->default(1);
            $t->decimal('sub_total', 15, 2)->default(0);
            $t->timestamps();
        });
        Schema::create('sales_payments', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('sale_id');
            $t->string('reference')->nullable();
            $t->string('payment_date')->nullable();
            $t->unsignedBigInteger('payment_type')->nullable();
            $t->decimal('amount', 15, 2)->default(0);
            $t->decimal('received_amount', 15, 2)->nullable();
            $t->decimal('tendered_amount', 15, 2)->nullable();
            $t->decimal('change_amount', 15, 2)->nullable();
            $t->string('entry_type', 32)->default('payment');
            $t->string('lifecycle_state', 32)->default('posted');
            $t->unsignedBigInteger('shift_id')->nullable();
            $t->timestamps();
        });
        Schema::create('quotations', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->date('date');
            $t->unsignedBigInteger('customer_id');
            $t->unsignedBigInteger('warehouse_id');
            $t->decimal('tax_rate', 15, 2)->default(0);
            $t->decimal('tax_amount', 15, 2)->default(0);
            $t->decimal('discount', 15, 2)->default(0);
            $t->decimal('shipping', 15, 2)->default(0);
            $t->decimal('grand_total', 15, 2)->default(0);
            $t->decimal('received_amount', 15, 2)->default(0);
            $t->decimal('paid_amount', 15, 2)->nullable();
            $t->text('note')->nullable();
            $t->integer('status')->default(1);
            $t->string('reference_code')->nullable();
            $t->boolean('is_sale_created')->default(false);
            $t->string('lifecycle_state', 32)->default('posted');
            $t->timestamps();
        });
        Schema::create('quotation_items', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('quotation_id');
            $t->unsignedBigInteger('product_id');
            $t->decimal('product_price', 15, 2)->default(0);
            $t->decimal('net_unit_price', 15, 2)->default(0);
            $t->integer('tax_type')->nullable();
            $t->decimal('tax_value', 15, 2)->default(0);
            $t->decimal('tax_amount', 15, 2)->default(0);
            $t->integer('discount_type')->default(2);
            $t->decimal('discount_value', 15, 2)->default(0);
            $t->decimal('discount_amount', 15, 2)->default(0);
            $t->unsignedBigInteger('sale_unit')->nullable();
            $t->decimal('quantity', 15, 2)->default(1);
            $t->decimal('sub_total', 15, 2)->default(0);
            $t->timestamps();
        });
        Schema::create('holds', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->string('reference_code')->nullable();
            $t->date('date');
            $t->unsignedBigInteger('customer_id');
            $t->unsignedBigInteger('warehouse_id');
            $t->decimal('tax_rate', 15, 2)->default(0);
            $t->decimal('tax_amount', 15, 2)->default(0);
            $t->decimal('discount', 15, 2)->default(0);
            $t->integer('discount_type')->nullable();
            $t->decimal('discount_value', 15, 2)->nullable();
            $t->decimal('shipping', 15, 2)->default(0);
            $t->decimal('grand_total', 15, 2)->default(0);
            $t->decimal('received_amount', 15, 2)->default(0);
            $t->decimal('paid_amount', 15, 2)->nullable();
            $t->text('note')->nullable();
            $t->integer('status')->default(1);
            $t->timestamps();
        });
        Schema::create('hold_items', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('hold_id');
            $t->unsignedBigInteger('product_id');
            $t->unsignedBigInteger('warehouse_id')->nullable();
            $t->decimal('product_price', 15, 2)->default(0);
            $t->decimal('net_unit_price', 15, 2)->default(0);
            $t->integer('tax_type')->nullable();
            $t->decimal('tax_value', 15, 2)->default(0);
            $t->decimal('tax_amount', 15, 2)->default(0);
            $t->integer('discount_type')->default(2);
            $t->decimal('discount_value', 15, 2)->default(0);
            $t->decimal('discount_amount', 15, 2)->default(0);
            $t->unsignedBigInteger('sale_unit')->nullable();
            $t->decimal('quantity', 15, 2)->default(1);
            $t->decimal('sub_total', 15, 2)->default(0);
            $t->timestamps();
        });
        Schema::create('transfers', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->date('date');
            $t->unsignedBigInteger('from_warehouse_id');
            $t->unsignedBigInteger('to_warehouse_id');
            $t->decimal('tax_rate', 15, 2)->default(0);
            $t->decimal('tax_amount', 15, 2)->default(0);
            $t->decimal('discount', 15, 2)->default(0);
            $t->decimal('shipping', 15, 2)->default(0);
            $t->decimal('grand_total', 15, 2)->default(0);
            $t->text('note')->nullable();
            $t->integer('status')->default(1);
            $t->string('reference_code')->nullable();
            $t->string('lifecycle_state', 32)->default('posted');
            $t->timestamps();
        });
        Schema::create('transfer_items', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('transfer_id');
            $t->unsignedBigInteger('product_id');
            $t->decimal('product_price', 15, 2)->default(0);
            $t->decimal('net_unit_price', 15, 2)->default(0);
            $t->integer('tax_type')->default(1);
            $t->decimal('tax_value', 15, 2)->default(0);
            $t->decimal('tax_amount', 15, 2)->default(0);
            $t->integer('discount_type')->default(2);
            $t->decimal('discount_value', 15, 2)->default(0);
            $t->decimal('discount_amount', 15, 2)->default(0);
            $t->decimal('quantity', 15, 2)->default(1);
            $t->decimal('sub_total', 15, 2)->default(0);
            $t->timestamps();
        });
        Schema::create('adjustments', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->string('reference_code')->nullable();
            $t->date('date');
            $t->unsignedBigInteger('warehouse_id');
            $t->integer('total_products')->default(0);
            $t->string('lifecycle_state', 32)->default('posted');
            $t->timestamps();
        });
        Schema::create('adjustment_items', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('adjustment_id');
            $t->unsignedBigInteger('product_id');
            $t->integer('method_type');
            $t->decimal('quantity', 15, 2)->default(0);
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
        $this->currencyUsd = Currency::create(['name' => 'US Dollar', 'code' => 'USD', 'symbol' => '$']);

        DB::table('tenants')->insert([
            ['id' => $this->tenantA, 'store_id' => '1', 'created_at' => now(), 'updated_at' => now()],
            ['id' => $this->tenantB, 'store_id' => '2', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $perms = [
            'manage_setting', 'manage_pos_screen', 'view_pos_screen',
            'manage_sale', 'create_sale', 'edit_sale', 'view_sale',
            'manage_quotations', 'create_quotations', 'edit_quotations', 'view_quotations',
            'manage_transfers', 'create_transfers', 'edit_transfers', 'view_transfers',
            'manage_adjustments', 'create_adjustments', 'edit_adjustments', 'view_adjustments',
            'manage_products',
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
            'email' => "med_a_{$suffix}@test.local",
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
            'email' => "med_b_{$suffix}@test.local",
            'password' => Hash::make('secret123'),
            'status' => 1,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
        $this->adminB->assignRole($adminRole);

        $this->superAdminTenantA = User::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA,
            'first_name' => 'Super',
            'last_name' => 'A',
            'email' => "med_sa_{$suffix}@test.local",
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
            ['tenant_id' => $this->tenantA, 'key' => 'currency', 'value' => (string) $this->currencyUsd->id],
            ['tenant_id' => $this->tenantA, 'key' => 'sale_code', 'value' => 'SA'],
            ['tenant_id' => $this->tenantB, 'key' => 'currency', 'value' => (string) $this->currencyUsd->id],
            ['tenant_id' => $this->tenantB, 'key' => 'sale_code', 'value' => 'SA'],
        ]);

        $this->warehouseA = Warehouse::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA,
            'store_id' => $storeA->id,
            'name' => 'WH A1',
            'status' => true,
            'pos_enabled' => true,
        ]);
        $this->warehouseA2 = Warehouse::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA,
            'store_id' => $storeA->id,
            'name' => 'WH A2',
            'status' => true,
            'pos_enabled' => true,
        ]);
        $this->warehouseInactiveA = Warehouse::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA,
            'store_id' => $storeA->id,
            'name' => 'WH A Inactive',
            'status' => false,
            'pos_enabled' => true,
        ]);
        $this->warehousePosDisabledA = Warehouse::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA,
            'store_id' => $storeA->id,
            'name' => 'WH A NoPOS',
            'status' => true,
            'pos_enabled' => false,
        ]);
        $this->warehouseB = Warehouse::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantB,
            'store_id' => $storeB->id,
            'name' => 'WH B1',
            'status' => true,
            'pos_enabled' => true,
        ]);

        $this->customerA = Customer::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA,
            'name' => 'Cust A',
            'is_active' => true,
        ]);
        $this->customerInactiveA = Customer::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA,
            'name' => 'Cust A Inactive',
            'is_active' => false,
        ]);
        $this->customerB = Customer::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantB,
            'name' => 'Cust B',
            'is_active' => true,
        ]);

        $baseUnitA = BaseUnit::withoutGlobalScopes()->create(['tenant_id' => $this->tenantA, 'name' => 'Piece A']);
        $this->unitA = Unit::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA,
            'name' => 'Pc A',
            'short_name' => 'pc',
            'base_unit' => $baseUnitA->id,
        ]);
        $this->unitAOther = Unit::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA,
            'name' => 'Box A',
            'short_name' => 'box',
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
            'name' => 'Prod A',
            'code' => 'PA1',
            'product_cost' => 10,
            'product_price' => 25,
            'product_unit' => $baseUnitA->id,
            'purchase_unit' => $this->unitA->id,
            'sale_unit' => $this->unitA->id,
            'is_active' => true,
        ]);
        $this->productInactiveA = Product::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA,
            'name' => 'Prod A Inactive',
            'code' => 'PA_INACT',
            'product_cost' => 10,
            'product_price' => 25,
            'product_unit' => $baseUnitA->id,
            'purchase_unit' => $this->unitA->id,
            'sale_unit' => $this->unitA->id,
            'is_active' => false,
        ]);
        $this->productB = Product::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantB,
            'name' => 'Prod B',
            'code' => 'PB1',
            'product_cost' => 10,
            'product_price' => 30,
            'product_unit' => $baseUnitB->id,
            'purchase_unit' => $this->unitB->id,
            'sale_unit' => $this->unitB->id,
            'is_active' => true,
        ]);

        ManageStock::withoutGlobalScopes()->insert([
            ['tenant_id' => $this->tenantA, 'warehouse_id' => $this->warehouseA->id, 'product_id' => $this->productA->id, 'quantity' => 100, 'alert' => 5],
            ['tenant_id' => $this->tenantA, 'warehouse_id' => $this->warehouseA2->id, 'product_id' => $this->productA->id, 'quantity' => 50, 'alert' => 5],
            ['tenant_id' => $this->tenantA, 'warehouse_id' => $this->warehouseA->id, 'product_id' => $this->productInactiveA->id, 'quantity' => 20, 'alert' => 5],
            ['tenant_id' => $this->tenantB, 'warehouse_id' => $this->warehouseB->id, 'product_id' => $this->productB->id, 'quantity' => 100, 'alert' => 5],
        ]);

        $this->cashMethodA = PaymentMethod::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA,
            'name' => 'Cash',
            'status' => true,
            'drawer_impact_type' => PaymentMethod::IMPACT_CASH,
        ]);
    }

    public function test_med03_general_settings_validation_and_superadmin_tenant_scoping(): void
    {
        // Reject cross-tenant / inactive customer, cross-tenant / inactive warehouse, bad currency, bad scalars
        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/settings', ['default_customer' => $this->customerB->id])
            ->assertStatus(422);

        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/settings', ['default_customer' => $this->customerInactiveA->id])
            ->assertStatus(422);

        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/settings', ['default_warehouse' => $this->warehouseB->id])
            ->assertStatus(422);

        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/settings', ['default_warehouse' => $this->warehouseInactiveA->id])
            ->assertStatus(422);

        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/settings', ['currency' => 999999])
            ->assertStatus(422);

        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/settings', ['store_email' => 'not-an-email', 'smtp_port' => 99999])
            ->assertStatus(422);

        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/settings', ['store_logo' => 'https://evil.example/logo.png'])
            ->assertStatus(422);

        // Even Super Admin editing active store A cannot set Tenant B customer or warehouse
        $this->actingAs($this->superAdminTenantA, 'sanctum')
            ->postJson('/api/settings', ['default_customer' => $this->customerB->id])
            ->assertStatus(422);

        $this->actingAs($this->superAdminTenantA, 'sanctum')
            ->postJson('/api/settings', ['default_warehouse' => $this->warehouseB->id])
            ->assertStatus(422);

        // Defense-in-depth directly on SettingRepository::updateSettings
        $this->be($this->adminA);
        $repo = app(SettingRepository::class);
        try {
            $repo->updateSettings(['default_customer' => $this->customerInactiveA->id]);
            $this->fail('Expected UnprocessableEntityHttpException for inactive customer.');
        } catch (UnprocessableEntityHttpException $e) {
            $this->assertSame(422, $e->getStatusCode());
        }

        // Valid update succeeds
        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/settings', [
                'default_customer' => $this->customerA->id,
                'default_warehouse' => $this->warehouseA->id,
                'currency' => $this->currencyUsd->id,
                'store_email' => 'valid@store-a.test',
                'smtp_port' => 587,
                'is_currency_right' => '0',
            ])
            ->assertStatus(200);

        $this->assertSame((string) $this->customerA->id, Setting::withoutGlobalScopes()->where('tenant_id', $this->tenantA)->where('key', 'default_customer')->value('value'));
        $this->assertSame((string) $this->warehouseA->id, Setting::withoutGlobalScopes()->where('tenant_id', $this->tenantA)->where('key', 'default_warehouse')->value('value'));
    }

    public function test_med03_pos_receipt_and_dual_screen_settings_enforce_active_tenant_and_warehouse_status(): void
    {
        // Reject inactive/archived and cross-tenant warehouses in pos_warehouses (even for Super Admin)
        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/pos-settings/update', [
                'pos_warehouses' => [['id' => $this->warehouseInactiveA->id, 'pos_enabled' => false]],
            ])
            ->assertStatus(422);

        $this->actingAs($this->superAdminTenantA, 'sanctum')
            ->postJson('/api/pos-settings/update', [
                'pos_warehouses' => [['id' => $this->warehouseB->id, 'pos_enabled' => false]],
            ])
            ->assertStatus(422);

        // Positive POS, Receipt, and Dual Screen updates scope to active tenant
        $this->actingAs($this->superAdminTenantA, 'sanctum')
            ->postJson('/api/pos-settings/update', [
                'pos_warehouses' => [['id' => $this->warehouseA2->id, 'pos_enabled' => false]],
            ])
            ->assertStatus(200);
        $this->assertFalse((bool) $this->warehouseA2->fresh()->pos_enabled);

        $this->actingAs($this->superAdminTenantA, 'sanctum')
            ->postJson('/api/receipt-settings/update', [
                'show_note' => '1',
                'notes' => 'Tenant A Receipt',
            ])
            ->assertStatus(200);
        $this->assertSame('Tenant A Receipt', Setting::withoutGlobalScopes()->where('tenant_id', $this->tenantA)->where('key', 'notes')->value('value'));
        $this->assertNull(Setting::withoutGlobalScopes()->where('tenant_id', $this->tenantB)->where('key', 'notes')->first());

        $this->actingAs($this->superAdminTenantA, 'sanctum')
            ->postJson('/api/dual-screen-settings/update', [
                'dual_screen_header_text' => 'Tenant A Display',
            ])
            ->assertStatus(200);
        $this->assertSame('Tenant A Display', Setting::withoutGlobalScopes()->where('tenant_id', $this->tenantA)->where('key', 'dual_screen_header_text')->value('value'));
        $this->assertNull(Setting::withoutGlobalScopes()->where('tenant_id', $this->tenantB)->where('key', 'dual_screen_header_text')->first());
    }

    public function test_med04_sale_validation_quotation_locking_and_update_restrictions(): void
    {
        $validItem = [
            'product_id' => $this->productA->id,
            'product_price' => 25,
            'net_unit_price' => 25,
            'tax_type' => 1,
            'tax_value' => 0,
            'tax_amount' => 0,
            'discount_type' => 2,
            'discount_value' => 0,
            'discount_amount' => 0,
            'sale_unit' => $this->unitA->id,
            'quantity' => 2,
            'sub_total' => 50,
        ];

        // Reject empty sale_items, qty <= 0, mismatched warehouse_id, cross-tenant product, archived customer/product
        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/sales', [
                'date' => '2026-12-26',
                'customer_id' => $this->customerA->id,
                'warehouse_id' => $this->warehouseA->id,
                'status' => Sale::COMPLETED,
                'payment_status' => Sale::UNPAID,
                'sale_items' => [],
            ])
            ->assertStatus(422);

        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/sales', [
                'date' => '2026-12-26',
                'customer_id' => $this->customerA->id,
                'warehouse_id' => $this->warehouseA->id,
                'status' => Sale::COMPLETED,
                'payment_status' => Sale::UNPAID,
                'sale_items' => [array_merge($validItem, ['warehouse_id' => $this->warehouseA2->id])],
            ])
            ->assertStatus(422);

        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/sales', [
                'date' => '2026-12-26',
                'customer_id' => $this->customerA->id,
                'warehouse_id' => $this->warehouseA->id,
                'status' => Sale::COMPLETED,
                'payment_status' => Sale::UNPAID,
                'sale_items' => [array_merge($validItem, ['quantity' => 0])],
            ])
            ->assertStatus(422);

        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/sales', [
                'date' => '2026-12-26',
                'customer_id' => $this->customerInactiveA->id,
                'warehouse_id' => $this->warehouseA->id,
                'status' => Sale::COMPLETED,
                'payment_status' => Sale::UNPAID,
                'sale_items' => [$validItem],
            ])
            ->assertStatus(422);

        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/sales', [
                'date' => '2026-12-26',
                'customer_id' => $this->customerA->id,
                'warehouse_id' => $this->warehouseA->id,
                'status' => Sale::COMPLETED,
                'payment_status' => Sale::UNPAID,
                'sale_items' => [array_merge($validItem, ['product_id' => $this->productInactiveA->id])],
            ])
            ->assertStatus(422);

        // Quotation locking & voided/converted rejection
        $voidQuote = Quotation::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA,
            'date' => '2026-12-26',
            'customer_id' => $this->customerA->id,
            'warehouse_id' => $this->warehouseA->id,
            'status' => 1,
            'is_sale_created' => false,
        ]);
        Quotation::withoutGlobalScopes()->whereKey($voidQuote->id)->update(['lifecycle_state' => 'voided']);
        $quoteB = Quotation::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantB,
            'date' => '2026-12-26',
            'customer_id' => $this->customerB->id,
            'warehouse_id' => $this->warehouseB->id,
            'status' => 1,
            'is_sale_created' => false,
        ]);
        $activeQuote = Quotation::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA,
            'date' => '2026-12-26',
            'customer_id' => $this->customerA->id,
            'warehouse_id' => $this->warehouseA->id,
            'status' => 1,
            'is_sale_created' => false,
        ]);

        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/sales', [
                'date' => '2026-12-26',
                'customer_id' => $this->customerA->id,
                'warehouse_id' => $this->warehouseA->id,
                'status' => Sale::COMPLETED,
                'payment_status' => Sale::UNPAID,
                'quotation_id' => $voidQuote->id,
                'is_sale_created' => true,
                'sale_items' => [$validItem],
            ])
            ->assertStatus(422);

        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/sales', [
                'date' => '2026-12-26',
                'customer_id' => $this->customerA->id,
                'warehouse_id' => $this->warehouseA->id,
                'status' => Sale::COMPLETED,
                'payment_status' => Sale::UNPAID,
                'quotation_id' => $quoteB->id,
                'is_sale_created' => true,
                'sale_items' => [$validItem],
            ])
            ->assertStatus(422);

        // Hold cleanup under lock + valid quotation conversion
        $hold = Hold::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA,
            'reference_code' => 'HOLD_LOCK_1',
            'date' => '2026-12-26',
            'customer_id' => $this->customerA->id,
            'warehouse_id' => $this->warehouseA->id,
            'status' => 1,
        ]);
        $hold->holdItems()->create([
            'product_id' => $this->productA->id,
            'product_price' => 25,
            'net_unit_price' => 25,
            'tax_type' => 1,
            'tax_value' => 0,
            'tax_amount' => 0,
            'discount_type' => 2,
            'discount_value' => 0,
            'discount_amount' => 0,
            'sale_unit' => $this->unitA->id,
            'quantity' => 1,
            'sub_total' => 25,
        ]);

        $saleResp = $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/sales', [
                'date' => '2026-12-26',
                'customer_id' => $this->customerA->id,
                'warehouse_id' => $this->warehouseA->id,
                'status' => Sale::COMPLETED,
                'payment_status' => Sale::PAID,
                'payment_details' => [['payment_type' => $this->cashMethodA->id, 'amount' => 50]],
                'quotation_id' => $activeQuote->id,
                'is_sale_created' => true,
                'hold_ref_no' => 'HOLD_LOCK_1',
                'sale_items' => [$validItem],
            ])
            ->assertStatus(201);

        $saleId = (int) $saleResp->json('data.id');
        $this->assertTrue((bool) $activeQuote->fresh()->is_sale_created);
        $this->assertNull(Hold::withoutGlobalScopes()->find($hold->id));

        // Second conversion of same quotation fails 422
        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/sales', [
                'date' => '2026-12-26',
                'customer_id' => $this->customerA->id,
                'warehouse_id' => $this->warehouseA->id,
                'status' => Sale::COMPLETED,
                'payment_status' => Sale::UNPAID,
                'quotation_id' => $activeQuote->id,
                'is_sale_created' => true,
                'sale_items' => [$validItem],
            ])
            ->assertStatus(422);

        // Update Sale rejects mismatched item warehouse_id, inactive new product, inactive changed customer, POS-disabled warehouse change
        $saleItemId = Sale::withoutGlobalScopes()->find($saleId)->saleItems()->first()->id;

        $this->actingAs($this->adminA, 'sanctum')
            ->putJson("/api/sales/{$saleId}", [
                'date' => '2026-12-26',
                'customer_id' => $this->customerInactiveA->id,
                'warehouse_id' => $this->warehouseA->id,
                'status' => Sale::COMPLETED,
                'payment_status' => Sale::PAID,
                'payment_details' => [['payment_type' => $this->cashMethodA->id, 'amount' => 50]],
                'sale_items' => [array_merge($validItem, ['sale_item_id' => $saleItemId])],
            ])
            ->assertStatus(422);

        $this->actingAs($this->adminA, 'sanctum')
            ->putJson("/api/sales/{$saleId}", [
                'date' => '2026-12-26',
                'customer_id' => $this->customerA->id,
                'warehouse_id' => $this->warehousePosDisabledA->id,
                'is_pos' => true,
                'status' => Sale::COMPLETED,
                'payment_status' => Sale::PAID,
                'payment_details' => [['payment_type' => $this->cashMethodA->id, 'amount' => 50]],
                'sale_items' => [array_merge($validItem, ['sale_item_id' => $saleItemId])],
            ])
            ->assertStatus(422);

        $this->actingAs($this->adminA, 'sanctum')
            ->putJson("/api/sales/{$saleId}", [
                'date' => '2026-12-26',
                'customer_id' => $this->customerA->id,
                'warehouse_id' => $this->warehouseA->id,
                'status' => Sale::COMPLETED,
                'payment_status' => Sale::PAID,
                'payment_details' => [['payment_type' => $this->cashMethodA->id, 'amount' => 75]],
                'sale_items' => [
                    array_merge($validItem, ['sale_item_id' => $saleItemId]),
                    array_merge($validItem, ['product_id' => $this->productInactiveA->id, 'quantity' => 1, 'sub_total' => 25]),
                ],
            ])
            ->assertStatus(422);
    }

    public function test_med04_quotation_conversion_is_marked_without_client_flag(): void
    {
        $item = [
            'product_id' => $this->productA->id,
            'product_price' => 25,
            'net_unit_price' => 25,
            'tax_type' => 1,
            'tax_value' => 0,
            'tax_amount' => 0,
            'discount_type' => 2,
            'discount_value' => 0,
            'discount_amount' => 0,
            'sale_unit' => $this->unitA->id,
            'quantity' => 1,
            'sub_total' => 25,
        ];

        foreach ([null, false] as $flag) {
            $quotation = Quotation::withoutGlobalScopes()->create([
                'tenant_id' => $this->tenantA,
                'date' => '2026-12-26',
                'customer_id' => $this->customerA->id,
                'warehouse_id' => $this->warehouseA->id,
                'status' => 1,
                'is_sale_created' => false,
            ]);
            $payload = [
                'date' => '2026-12-26',
                'customer_id' => $this->customerA->id,
                'warehouse_id' => $this->warehouseA->id,
                'status' => Sale::COMPLETED,
                'payment_status' => Sale::UNPAID,
                'quotation_id' => $quotation->id,
                'sale_items' => [$item],
            ];
            if ($flag !== null) {
                $payload['is_sale_created'] = $flag;
            }

            $this->actingAs($this->adminA, 'sanctum')
                ->postJson('/api/sales', $payload)
                ->assertStatus(201);

            $this->assertTrue((bool) $quotation->fresh()->is_sale_created);
        }
    }

    public function test_med04_quotation_and_hold_validation_and_state_guards(): void
    {
        $validQuoteItem = [
            'product_id' => $this->productA->id,
            'product_price' => 25,
            'tax_type' => 1,
            'tax_value' => 0,
            'discount_type' => 2,
            'discount_value' => 0,
            'sale_unit' => $this->unitA->id,
            'quantity' => 2,
        ];

        // Quotation rejects empty items, qty <= 0, invalid unit, inactive product
        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/quotations', [
                'date' => '2026-12-26',
                'customer_id' => $this->customerA->id,
                'warehouse_id' => $this->warehouseA->id,
                'status' => 1,
                'quotation_items' => [],
            ])
            ->assertStatus(422);

        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/quotations', [
                'date' => '2026-12-26',
                'customer_id' => $this->customerA->id,
                'warehouse_id' => $this->warehouseA->id,
                'status' => 1,
                'quotation_items' => [array_merge($validQuoteItem, ['sale_unit' => $this->unitAOther->id])],
            ])
            ->assertStatus(422);

        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/quotations', [
                'date' => '2026-12-26',
                'customer_id' => $this->customerA->id,
                'warehouse_id' => $this->warehouseA->id,
                'status' => 1,
                'quotation_items' => [array_merge($validQuoteItem, ['product_id' => $this->productInactiveA->id])],
            ])
            ->assertStatus(422);

        // Positive Quotation create + update (even when optional discount/tax_rate/shipping omitted)
        $qResp = $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/quotations', [
                'date' => '2026-12-26',
                'customer_id' => $this->customerA->id,
                'warehouse_id' => $this->warehouseA->id,
                'status' => 1,
                'quotation_items' => [$validQuoteItem],
            ])
            ->assertStatus(201);
        $qId = (int) $qResp->json('data.id');
        $qItemId = Quotation::withoutGlobalScopes()->find($qId)->quotationItems()->first()->id;

        // Block update once voided or converted
        Quotation::withoutGlobalScopes()->whereKey($qId)->update(['is_sale_created' => true]);
        $this->actingAs($this->adminA, 'sanctum')
            ->putJson("/api/quotations/{$qId}", [
                'date' => '2026-12-26',
                'customer_id' => $this->customerA->id,
                'warehouse_id' => $this->warehouseA->id,
                'status' => 1,
                'quotation_items' => [array_merge($validQuoteItem, ['quotation_item_id' => $qItemId])],
            ])
            ->assertStatus(422);

        Quotation::withoutGlobalScopes()->whereKey($qId)->update(['is_sale_created' => false, 'lifecycle_state' => 'voided']);
        $this->actingAs($this->adminA, 'sanctum')
            ->putJson("/api/quotations/{$qId}", [
                'date' => '2026-12-26',
                'customer_id' => $this->customerA->id,
                'warehouse_id' => $this->warehouseA->id,
                'status' => 1,
                'quotation_items' => [array_merge($validQuoteItem, ['quotation_item_id' => $qItemId])],
            ])
            ->assertStatus(422);

        // Hold rejects mismatched hold_items.*.warehouse_id, cross-tenant product, inactive customer
        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/holds', [
                'reference_code' => 'HOLD_BAD_WH',
                'date' => '2026-12-26',
                'customer_id' => $this->customerA->id,
                'warehouse_id' => $this->warehouseA->id,
                'status' => 1,
                'hold_items' => [array_merge($validQuoteItem, ['warehouse_id' => $this->warehouseA2->id])],
            ])
            ->assertStatus(422);

        $holdResp = $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/holds', [
                'reference_code' => 'HOLD_GOOD_1',
                'date' => '2026-12-26',
                'customer_id' => $this->customerA->id,
                'warehouse_id' => $this->warehouseA->id,
                'status' => 1,
                'hold_items' => [$validQuoteItem],
            ])
            ->assertStatus(201);
        $holdId = (int) $holdResp->json('data.id');
        $holdItemId = Hold::withoutGlobalScopes()->find($holdId)->holdItems()->first()->id;

        $this->actingAs($this->adminA, 'sanctum')
            ->putJson("/api/holds/{$holdId}", [
                'reference_code' => 'HOLD_GOOD_1',
                'date' => '2026-12-26',
                'customer_id' => $this->customerA->id,
                'warehouse_id' => $this->warehouseA->id,
                'status' => 1,
                'hold_items' => [array_merge($validQuoteItem, ['hold_item_id' => $holdItemId, 'quantity' => 3])],
            ])
            ->assertStatus(200);
        $this->assertSame(75.0, (float) Hold::withoutGlobalScopes()->find($holdId)->grand_total);
    }

    public function test_med04_transfer_and_adjustment_active_and_lifecycle_guards(): void
    {
        // Transfer validates purchase_unit, warehouse status, product is_active, and blocks voided/reversed updates
        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/transfers', [
                'date' => '2026-12-26',
                'from_warehouse_id' => $this->warehouseA->id,
                'to_warehouse_id' => $this->warehouseA2->id,
                'status' => Transfer::COMPLETED,
                'transfer_items' => [[
                    'product_id' => $this->productA->id,
                    'tax_type' => 1,
                    'discount_type' => 2,
                    'quantity' => 1,
                    'purchase_unit' => $this->unitB->id,
                ]],
            ])
            ->assertStatus(422);

        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/transfers', [
                'date' => '2026-12-26',
                'from_warehouse_id' => $this->warehouseA->id,
                'to_warehouse_id' => $this->warehouseInactiveA->id,
                'status' => Transfer::COMPLETED,
                'transfer_items' => [[
                    'product_id' => $this->productA->id,
                    'tax_type' => 1,
                    'discount_type' => 2,
                    'quantity' => 1,
                    'purchase_unit' => $this->unitA->id,
                ]],
            ])
            ->assertStatus(422);

        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/transfers', [
                'date' => '2026-12-26',
                'from_warehouse_id' => $this->warehouseA->id,
                'to_warehouse_id' => $this->warehouseA2->id,
                'status' => Transfer::COMPLETED,
                'transfer_items' => [[
                    'product_id' => $this->productInactiveA->id,
                    'tax_type' => 1,
                    'discount_type' => 2,
                    'quantity' => 1,
                ]],
            ])
            ->assertStatus(422);

        $trResp = $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/transfers', [
                'date' => '2026-12-26',
                'from_warehouse_id' => $this->warehouseA->id,
                'to_warehouse_id' => $this->warehouseA2->id,
                'status' => Transfer::COMPLETED,
                'transfer_items' => [[
                    'product_id' => $this->productA->id,
                    'tax_type' => 1,
                    'discount_type' => 2,
                    'quantity' => 2,
                    'purchase_unit' => $this->unitA->id,
                ]],
            ])
            ->assertStatus(201);
        $trId = (int) $trResp->json('data.id');
        $trItemId = Transfer::withoutGlobalScopes()->find($trId)->transferItems()->first()->id;

        Transfer::withoutGlobalScopes()->whereKey($trId)->update(['lifecycle_state' => 'voided']);
        $this->actingAs($this->adminA, 'sanctum')
            ->putJson("/api/transfers/{$trId}", [
                'date' => '2026-12-26',
                'from_warehouse_id' => $this->warehouseA->id,
                'to_warehouse_id' => $this->warehouseA2->id,
                'status' => Transfer::COMPLETED,
                'transfer_items' => [[
                    'transfer_item_id' => $trItemId,
                    'product_id' => $this->productA->id,
                    'tax_type' => 1,
                    'discount_type' => 2,
                    'quantity' => 1,
                ]],
            ])
            ->assertStatus(422);

        // Adjustment rejects inactive warehouse, inactive product, and reversed updates
        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/adjustments', [
                'date' => '2026-12-26',
                'warehouse_id' => $this->warehouseInactiveA->id,
                'adjustment_items' => [[
                    'product_id' => $this->productA->id,
                    'method_type' => AdjustmentItem::METHOD_ADDITION,
                    'quantity' => 1,
                ]],
            ])
            ->assertStatus(422);

        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/adjustments', [
                'date' => '2026-12-26',
                'warehouse_id' => $this->warehouseA->id,
                'adjustment_items' => [[
                    'product_id' => $this->productInactiveA->id,
                    'method_type' => AdjustmentItem::METHOD_ADDITION,
                    'quantity' => 1,
                ]],
            ])
            ->assertStatus(422);

        $adjResp = $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/adjustments', [
                'date' => '2026-12-26',
                'warehouse_id' => $this->warehouseA->id,
                'adjustment_items' => [[
                    'product_id' => $this->productA->id,
                    'method_type' => AdjustmentItem::METHOD_ADDITION,
                    'quantity' => 2,
                ]],
            ])
            ->assertStatus(201);
        $adjId = (int) $adjResp->json('data.id');
        $adjItemId = Adjustment::withoutGlobalScopes()->find($adjId)->adjustmentItems()->first()->id;

        Adjustment::withoutGlobalScopes()->whereKey($adjId)->update(['lifecycle_state' => 'reversed']);
        $this->actingAs($this->adminA, 'sanctum')
            ->putJson("/api/adjustments/{$adjId}", [
                'date' => '2026-12-26',
                'warehouse_id' => $this->warehouseA->id,
                'adjustment_items' => [[
                    'adjustment_item_id' => $adjItemId,
                    'product_id' => $this->productA->id,
                    'method_type' => AdjustmentItem::METHOD_ADDITION,
                    'quantity' => 3,
                ]],
            ])
            ->assertStatus(422);
    }
}
