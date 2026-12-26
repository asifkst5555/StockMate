<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckPlanFeature;
use App\Http\Middleware\CheckSubscription;
use App\Http\Middleware\EnsureSubscriptionAccountOwner;
use App\Models\BaseUnit;
use App\Models\Brand;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\ImportJob;
use App\Models\Language;
use App\Models\MainProduct;
use App\Models\PaymentMethod;
use App\Models\Plan;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Role;
use App\Models\SadminSetting;
use App\Models\Setting;
use App\Models\Store;
use App\Models\StoreDashboardCategory;
use App\Models\Taxes;
use App\Models\Unit;
use App\Models\User;
use App\Models\UserStore;
use App\Models\Variation;
use App\Models\VariationProduct;
use App\Models\VariationType;
use App\Models\Warehouse;
use App\Repositories\ExpenseRepository;
use App\Services\DynamicForm\DynamicFormConfigurationService;
use App\Services\DynamicForm\DynamicFormValidationService;
use App\Services\Importing\ImportModuleRegistry;
use App\Services\Importing\ImportOrchestratorService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class Phase1GateBStageB2BTenantIsolationTest extends TestCase
{
    private string $tenantA = 'b2b_tenant_a';
    private string $tenantA2 = 'b2b_tenant_a2';
    private string $tenantB = 'b2b_tenant_b';

    private User $superAdmin;
    private User $adminA;
    private User $adminB;

    private Store $storeA;
    private Store $storeA2;
    private Store $storeB;

    private ProductCategory $categoryA;
    private ProductCategory $categoryA2;
    private ProductCategory $categoryB;
    private Brand $brandA;
    private Unit $unitA;
    private Warehouse $warehouseA;
    private Warehouse $warehouseB;
    private Role $staffRoleA;
    private Role $staffRoleB;

    protected function setUp(): void
    {
        parent::setUp();

        if (
            DB::connection()->getDriverName() !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:'
        ) {
            $this->fail('Gate B Stage B2B tests must run strictly against isolated SQLite :memory:.');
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
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->unsignedBigInteger('owner_user_id')->nullable();
            $t->string('first_name')->nullable();
            $t->string('last_name')->nullable();
            $t->string('email')->unique();
            $t->string('phone')->nullable();
            $t->string('region')->nullable();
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
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('roles', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('display_name')->nullable();
            $t->string('guard_name')->default('web');
            $t->string('tenant_id')->nullable();
            $t->unsignedBigInteger('owner_user_id')->nullable();
            $t->unsignedBigInteger('store_id')->nullable();
            $t->boolean('is_system')->default(false);
            $t->boolean('is_system_preset')->default(false);
            $t->boolean('is_active')->default(true);
            $t->timestamp('archived_at')->nullable();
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
        Schema::create('rbac_audit_logs', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->unsignedBigInteger('owner_user_id')->nullable();
            $t->unsignedBigInteger('store_id')->nullable();
            $t->unsignedBigInteger('actor_user_id')->nullable();
            $t->string('event_type', 64);
            $t->unsignedBigInteger('target_role_id')->nullable();
            $t->unsignedBigInteger('target_user_id')->nullable();
            $t->text('payload_json')->nullable();
            $t->timestamp('created_at')->nullable();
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
            $t->string('key')->unique();
            $t->text('value')->nullable();
            $t->timestamps();
        });
        Schema::create('currencies', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
            $t->string('code');
            $t->string('symbol');
            $t->timestamps();
        });
        Schema::create('languages', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
            $t->string('iso_code', 10)->unique();
            $t->boolean('is_default')->default(false);
            $t->boolean('status')->default(true);
            $t->timestamps();
        });
        Schema::create('plans', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('tier')->default('starter');
            $t->double('price')->default(0);
            $t->integer('frequency')->default(2);
            $t->boolean('assign_while_register')->default(false);
            $t->boolean('is_active')->default(true);
            $t->boolean('is_public')->default(true);
            $t->integer('trial_days')->nullable();
            $t->integer('custom_duration_days')->nullable();
            $t->unsignedBigInteger('currency_id')->nullable();
            $t->integer('no_of_stores')->default(-1);
            $t->timestamps();
        });
        Schema::create('plan_features', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('plan_id');
            $t->boolean('pos_management')->default(true);
            $t->boolean('reports')->default(true);
            $t->boolean('emails_support')->default(true);
            $t->boolean('sms_support')->default(true);
            $t->boolean('inventory_management')->default(true);
            $t->boolean('adjustments')->default(true);
            $t->boolean('roles_permission')->default(true);
            $t->timestamps();
        });
        Schema::create('plan_limits', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('plan_id');
            $t->integer('max_stores')->default(-1);
            $t->integer('max_products')->default(-1);
            $t->integer('max_customers')->default(-1);
            $t->integer('max_suppliers')->default(-1);
            $t->integer('max_monthly_sales')->default(-1);
            $t->integer('max_users')->default(-1);
            $t->integer('max_warehouses')->default(-1);
            $t->timestamps();
        });
        Schema::create('subscriptions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('plan_id');
            $t->integer('payment_type')->default(0);
            $t->double('plan_amount')->default(0);
            $t->double('payable_amount')->default(0);
            $t->integer('plan_frequency')->default(2);
            $t->dateTime('start_date');
            $t->dateTime('end_date');
            $t->integer('status')->default(1);
            $t->boolean('is_paid')->default(true);
            $t->timestamps();
        });
        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->string('name');
            $t->string('email')->nullable();
            $t->string('phone')->nullable();
            $t->string('country')->nullable();
            $t->string('city')->nullable();
            $t->text('address')->nullable();
            $t->string('dob')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamp('archived_at')->nullable();
            $t->unsignedBigInteger('archived_by')->nullable();
            $t->string('archive_reason')->nullable();
            $t->timestamps();
        });
        Schema::create('product_categories', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->string('name');
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('brands', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->string('name');
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('base_units', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->string('name');
            $t->boolean('is_default')->default(false);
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
        Schema::create('main_products', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->string('name');
            $t->string('code');
            $t->string('product_unit');
            $t->integer('product_type')->default(1);
            $t->boolean('is_active')->default(true);
            $t->timestamp('archived_at')->nullable();
            $t->unsignedBigInteger('archived_by')->nullable();
            $t->string('archive_reason')->nullable();
            $t->timestamps();
        });
        Schema::create('products', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->unsignedBigInteger('main_product_id')->nullable();
            $t->string('name');
            $t->string('code');
            $t->string('product_code')->nullable();
            $t->unsignedBigInteger('product_category_id')->nullable();
            $t->unsignedBigInteger('brand_id')->nullable();
            $t->double('product_cost')->default(0);
            $t->double('product_price')->default(0);
            $t->double('showroom_price')->nullable();
            $t->double('wholesale_price')->nullable();
            $t->string('product_unit')->nullable();
            $t->string('sale_unit')->nullable();
            $t->string('purchase_unit')->nullable();
            $t->double('pack_size')->nullable();
            $t->string('pack_size_unit')->nullable();
            $t->string('stock_alert')->nullable();
            $t->string('quantity_limit')->nullable();
            $t->double('order_tax')->nullable();
            $t->string('tax_type')->nullable();
            $t->text('notes')->nullable();
            $t->integer('barcode_symbol')->nullable();
            $t->date('expiry_date')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamp('archived_at')->nullable();
            $t->unsignedBigInteger('archived_by')->nullable();
            $t->string('archive_reason')->nullable();
            $t->timestamps();
        });
        Schema::create('variations', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->string('name');
            $t->timestamps();
        });
        Schema::create('variation_types', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('variation_id');
            $t->string('name');
            $t->timestamps();
        });
        Schema::create('variation_products', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('product_id');
            $t->unsignedBigInteger('variation_id')->nullable();
            $t->unsignedBigInteger('variation_type_id')->nullable();
            $t->unsignedBigInteger('main_product_id')->nullable();
            $t->timestamps();
        });
        Schema::create('warehouses', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->unsignedBigInteger('store_id')->nullable();
            $t->string('name');
            $t->string('code')->nullable();
            $t->string('phone')->nullable();
            $t->string('country')->nullable();
            $t->string('city')->nullable();
            $t->string('address')->nullable();
            $t->string('warehouse_type')->default('branch');
            $t->boolean('status')->default(true);
            $t->string('email')->nullable();
            $t->string('zip_code')->nullable();
            $t->boolean('pos_enabled')->default(true);
            $t->timestamps();
        });
        Schema::create('manage_stocks', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->unsignedBigInteger('warehouse_id');
            $t->unsignedBigInteger('product_id');
            $t->double('quantity')->default(0);
            $t->timestamps();
        });
        Schema::create('store_dashboard_settings', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('store_id');
            $t->string('tenant_id')->nullable();
            $t->string('banner_title')->nullable();
            $t->timestamps();
        });
        Schema::create('store_dashboard_categories', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('store_id');
            $t->string('tenant_id')->nullable();
            $t->unsignedBigInteger('product_category_id');
            $t->string('display_title');
            $t->string('description')->nullable();
            $t->string('icon')->nullable();
            $t->integer('sort_order')->default(1);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('store_form_field_settings', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('store_id');
            $t->string('tenant_id')->nullable();
            $t->string('form_key', 100);
            $t->string('field_key', 100);
            $t->boolean('is_visible')->default(true);
            $t->boolean('is_required')->default(false);
            $t->string('custom_label')->nullable();
            $t->string('help_text')->nullable();
            $t->string('default_value')->nullable();
            $t->timestamps();
        });
        Schema::create('payment_methods', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->string('name');
            $t->boolean('status')->default(true);
            $t->string('drawer_impact_type')->default('non_cash');
            $t->boolean('is_system_default')->default(false);
            $t->timestamps();
        });
        Schema::create('taxes', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->string('name');
            $t->string('number');
            $t->integer('status')->default(0);
            $t->timestamps();
        });
        Schema::create('import_jobs', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->unsignedBigInteger('store_id');
            $t->unsignedBigInteger('user_id');
            $t->string('module');
            $t->string('mode');
            $t->string('duplicate_strategy');
            $t->string('file_path');
            $t->string('file_name')->nullable();
            $t->string('file_hash')->nullable();
            $t->string('idempotency_key')->nullable();
            $t->string('disk')->default('local_protected');
            $t->string('status')->default('pending');
            $t->json('mapping_json')->nullable();
            $t->json('options_json')->nullable();
            $t->integer('total_rows')->default(0);
            $t->integer('processed_rows')->default(0);
            $t->integer('successful_rows')->default(0);
            $t->integer('failed_rows')->default(0);
            $t->integer('total_chunks')->default(0);
            $t->integer('current_chunk')->default(0);
            $t->timestamp('started_at')->nullable();
            $t->timestamp('completed_at')->nullable();
            $t->timestamps();
        });
        Schema::create('import_job_errors', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('import_job_id');
            $t->string('tenant_id')->nullable();
            $t->integer('row_number')->default(0);
            $t->text('error_message');
            $t->json('raw_data_json')->nullable();
            $t->timestamps();
        });
        Schema::create('expense_categories', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->string('name');
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('expenses', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->date('date');
            $t->unsignedBigInteger('warehouse_id')->nullable();
            $t->unsignedBigInteger('expense_category_id');
            $t->double('amount');
            $t->string('reference_code')->nullable();
            $t->text('details')->nullable();
            $t->string('title')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('lifecycle_state')->default('posted');
            $t->timestamp('reversed_at')->nullable();
            $t->unsignedBigInteger('reversed_by')->nullable();
            $t->string('lifecycle_reason')->nullable();
            $t->timestamps();
        });
        Schema::create('media', function (Blueprint $t) {
            $t->id();
            $t->string('model_type');
            $t->unsignedBigInteger('model_id');
            $t->string('uuid')->nullable();
            $t->string('collection_name');
            $t->string('name');
            $t->string('file_name');
            $t->string('mime_type')->nullable();
            $t->string('disk');
            $t->string('conversions_disk')->nullable();
            $t->unsignedBigInteger('size');
            $t->text('manipulations')->nullable();
            $t->text('custom_properties')->nullable();
            $t->text('generated_conversions')->nullable();
            $t->text('responsive_images')->nullable();
            $t->unsignedInteger('order_column')->nullable();
            $t->timestamps();
        });
        Schema::create('system_notifications', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('category')->nullable();
            $t->string('event_type')->nullable();
            $t->string('priority')->nullable();
            $t->string('title')->nullable();
            $t->text('message')->nullable();
            $t->string('action_url')->nullable();
            $t->string('entity_type')->nullable();
            $t->unsignedBigInteger('entity_id')->nullable();
            $t->boolean('is_read')->default(false);
            $t->timestamp('read_at')->nullable();
            $t->timestamps();
        });
    }

    private function seedFixtures(): void
    {
        DB::table('tenants')->insert([
            ['id' => $this->tenantA, 'created_at' => now(), 'updated_at' => now()],
            ['id' => $this->tenantA2, 'created_at' => now(), 'updated_at' => now()],
            ['id' => $this->tenantB, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $superRole = Role::withoutGlobalScope('tenant')->create([
            'name' => Role::SUPER_ADMIN,
            'display_name' => 'Super Admin',
            'guard_name' => 'web',
            'is_system' => true,
            'is_active' => true,
        ]);
        $adminRole = Role::withoutGlobalScope('tenant')->create([
            'name' => Role::ADMIN,
            'display_name' => 'Admin',
            'guard_name' => 'web',
            'is_system' => true,
            'is_active' => true,
        ]);

        $perms = [
            'manage_customers', 'create_customers', 'edit_customers',
            'manage_products', 'create_products', 'edit_products',
            'manage_setting', 'manage_dashboard', 'view_dashboard',
            'manage_warehouses', 'create_warehouses', 'edit_warehouses',
            'manage_users', 'create_users', 'edit_users',
            'manage_taxes', 'manage_payment_methods', 'view_pos_screen',
        ];
        foreach ($perms as $p) {
            $perm = Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
            $adminRole->givePermissionTo($perm);
            $superRole->givePermissionTo($perm);
        }

        $this->superAdmin = User::withoutGlobalScope('tenant')->create([
            'first_name' => 'Super',
            'last_name' => 'Admin',
            'email' => 'sa_b2b@test.local',
            'phone' => '1000000001',
            'password' => Hash::make('Password@123'),
            'email_verified_at' => now(),
            'tenant_id' => null,
            'status' => 1,
        ]);
        $this->superAdmin->assignRole($superRole);

        $this->adminA = User::withoutGlobalScope('tenant')->create([
            'first_name' => 'Admin',
            'last_name' => 'A',
            'email' => 'admina_b2b@test.local',
            'phone' => '1000000002',
            'password' => Hash::make('Password@123'),
            'email_verified_at' => now(),
            'tenant_id' => $this->tenantA,
            'status' => 1,
        ]);
        $this->adminA->assignRole($adminRole);

        $this->adminB = User::withoutGlobalScope('tenant')->create([
            'first_name' => 'Admin',
            'last_name' => 'B',
            'email' => 'adminb_b2b@test.local',
            'phone' => '1000000003',
            'password' => Hash::make('Password@123'),
            'email_verified_at' => now(),
            'tenant_id' => $this->tenantB,
            'status' => 1,
        ]);
        $this->adminB->assignRole($adminRole);

        $this->storeA = Store::create(['name' => 'Store A', 'tenant_id' => $this->tenantA, 'user_id' => $this->adminA->id, 'status' => 1]);
        $this->storeA2 = Store::create(['name' => 'Store A2', 'tenant_id' => $this->tenantA2, 'user_id' => $this->adminA->id, 'status' => 1]);
        $this->storeB = Store::create(['name' => 'Store B', 'tenant_id' => $this->tenantB, 'user_id' => $this->adminB->id, 'status' => 1]);

        UserStore::create(['user_id' => $this->adminA->id, 'store_id' => $this->storeA->id]);
        UserStore::create(['user_id' => $this->adminA->id, 'store_id' => $this->storeA2->id]);
        UserStore::create(['user_id' => $this->adminB->id, 'store_id' => $this->storeB->id]);

        $currency = Currency::create(['name' => 'US Dollar', 'code' => 'USD', 'symbol' => '$']);
        Language::create(['name' => 'English', 'iso_code' => 'en', 'status' => true, 'is_default' => false]);
        $plan = Plan::create(['name' => 'Starter', 'currency_id' => $currency->id, 'price' => 0, 'frequency' => Plan::MONTHLY, 'no_of_stores' => 5]);
        DB::table('plan_features')->insert(['plan_id' => $plan->id, 'inventory_management' => 1, 'pos_management' => 1, 'reports' => 1, 'roles_permission' => 1]);
        DB::table('plan_limits')->insert(['plan_id' => $plan->id, 'max_stores' => 5]);
        DB::table('subscriptions')->insert([
            ['user_id' => $this->adminA->id, 'plan_id' => $plan->id, 'start_date' => now()->subDay(), 'end_date' => now()->addMonth(), 'status' => 1],
            ['user_id' => $this->adminB->id, 'plan_id' => $plan->id, 'start_date' => now()->subDay(), 'end_date' => now()->addMonth(), 'status' => 1],
        ]);

        $this->categoryA = ProductCategory::withoutGlobalScopes()->create(['name' => 'Cat A1', 'tenant_id' => $this->tenantA]);
        $this->categoryA2 = ProductCategory::withoutGlobalScopes()->create(['name' => 'Cat A2', 'tenant_id' => $this->tenantA]);
        $this->categoryB = ProductCategory::withoutGlobalScopes()->create(['name' => 'Cat B', 'tenant_id' => $this->tenantB]);

        $this->brandA = Brand::withoutGlobalScopes()->create(['name' => 'Brand A', 'tenant_id' => $this->tenantA]);
        $baseUnitA = BaseUnit::withoutGlobalScopes()->create(['name' => 'Piece', 'tenant_id' => $this->tenantA]);
        $this->unitA = Unit::withoutGlobalScopes()->create(['name' => 'Piece', 'short_name' => 'pc', 'base_unit' => $baseUnitA->id, 'tenant_id' => $this->tenantA]);

        $this->warehouseA = Warehouse::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA,
            'store_id' => $this->storeA->id,
            'name' => 'Warehouse A',
            'phone' => '1111111111',
            'country' => 'US',
            'city' => 'NYC',
        ]);
        $this->warehouseB = Warehouse::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantB,
            'store_id' => $this->storeB->id,
            'name' => 'Warehouse B',
            'phone' => '2222222222',
            'country' => 'US',
            'city' => 'LA',
        ]);

        $this->staffRoleA = Role::withoutGlobalScope('tenant')->create([
            'name' => 'Cashier A',
            'display_name' => 'Cashier A',
            'guard_name' => 'web',
            'tenant_id' => $this->tenantA,
            'owner_user_id' => $this->adminA->id,
            'is_active' => true,
        ]);
        $this->staffRoleA->givePermissionTo('view_pos_screen');

        $this->staffRoleB = Role::withoutGlobalScope('tenant')->create([
            'name' => 'Cashier B',
            'display_name' => 'Cashier B',
            'guard_name' => 'web',
            'tenant_id' => $this->tenantB,
            'owner_user_id' => $this->adminB->id,
            'is_active' => true,
        ]);
        $this->staffRoleB->givePermissionTo('view_pos_screen');

        Setting::create(['tenant_id' => $this->tenantA, 'key' => 'expense_code', 'value' => 'EX']);
    }

    public function test_customer_store_and_update_allowlist_and_store_ownership(): void
    {
        app(DynamicFormConfigurationService::class)->saveStoreConfiguration(
            $this->storeA->id,
            'customer',
            [
                'email' => ['field_key' => 'email', 'is_visible' => false, 'is_required' => false],
                'address' => ['field_key' => 'address', 'is_visible' => false, 'is_required' => false],
            ],
            $this->tenantA
        );

        $createRes = $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/customers', [
                'name' => 'Legit Customer',
                'phone' => '5551112222',
                'country' => 'US',
                'city' => 'Austin',
                'dob' => '1995-05-05',
                'email' => 'legit@cust.test',
                'address' => '100 Main St',
                'tenant_id' => $this->tenantB,
                'id' => 99999,
                'is_active' => false,
                'archived_at' => '2026-01-01 00:00:00',
                'archived_by' => 888,
                'archive_reason' => 'injected',
            ]);

        $createRes->assertStatus(201);
        $customerId = $createRes->json('data.id');
        $this->assertNotEquals(99999, $customerId);

        $customer = Customer::withoutGlobalScopes()->findOrFail($customerId);
        $this->assertSame($this->tenantA, $customer->tenant_id);
        $this->assertTrue((bool) $customer->is_active);
        $this->assertNull($customer->archived_at);
        $this->assertNull($customer->archived_by);
        $this->assertNull($customer->archive_reason);
        $this->assertSame('1995-05-05', $customer->dob);

        // Update with foreign store_id must be rejected with 403 before preserveHiddenFields
        $this->actingAs($this->adminA, 'sanctum')
            ->putJson("/api/customers/{$customer->id}", [
                'store_id' => $this->storeB->id,
                'name' => 'Attempt Foreign Store',
                'phone' => '5551112222',
                'country' => 'US',
                'city' => 'Austin',
            ])->assertStatus(403);

        // Valid update preserves hidden email/address and ignores injected tenant/lifecycle fields
        $this->actingAs($this->adminA, 'sanctum')
            ->putJson("/api/customers/{$customer->id}", [
                'store_id' => $this->storeA->id,
                'name' => 'Updated Customer',
                'phone' => '5559990000',
                'country' => 'US',
                'city' => 'Dallas',
                'email' => null,
                'address' => null,
                'tenant_id' => $this->tenantB,
                'is_active' => false,
                'archived_at' => '2026-01-01 00:00:00',
                'archive_reason' => 'injected',
            ])->assertStatus(200);

        $fresh = $customer->fresh();
        $this->assertSame($this->tenantA, $fresh->tenant_id);
        $this->assertTrue((bool) $fresh->is_active);
        $this->assertNull($fresh->archived_at);
        $this->assertSame('Updated Customer', $fresh->name);
        $this->assertSame('legit@cust.test', $fresh->email);
        $this->assertSame('100 Main St', $fresh->address);
    }

    public function test_product_and_main_product_allowlists_preserve_multiprice_pack_size_and_handle_null_main_product(): void
    {
        // 1. Single MainProduct store preserves multi-price + pack_size while stripping injected fields
        $singleRes = $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/main-products', [
                'name' => 'Single MultiPrice',
                'code' => 'SMP-001',
                'product_code' => 'SMP-001',
                'product_type' => MainProduct::SINGLE_PRODUCT,
                'product_category_id' => $this->categoryA->id,
                'brand_id' => $this->brandA->id,
                'product_unit' => $this->unitA->id,
                'sale_unit' => $this->unitA->id,
                'purchase_unit' => $this->unitA->id,
                'barcode_symbol' => Product::CODE128,
                'product_cost' => 50,
                'product_price' => 100,
                'showroom_price' => 95,
                'wholesale_price' => 80,
                'pack_size' => 500,
                'pack_size_unit' => 'g',
                'tenant_id' => $this->tenantB,
                'is_active' => false,
                'archived_at' => '2026-01-01',
            ]);
        $singleRes->assertStatus(201);

        $singleProduct = Product::withoutGlobalScopes()->where('code', 'SMP-001')->firstOrFail();
        $this->assertSame($this->tenantA, $singleProduct->tenant_id);
        $this->assertTrue((bool) $singleProduct->is_active);
        $this->assertNull($singleProduct->archived_at);
        $this->assertSame(95.0, (float) $singleProduct->showroom_price);
        $this->assertSame(80.0, (float) $singleProduct->wholesale_price);
        $this->assertSame(500.0, (float) $singleProduct->pack_size);
        $this->assertSame('g', $singleProduct->pack_size_unit);

        // 2. Variable MainProduct store strips injected tenant_id/is_active even inside variation_data items
        $variation = Variation::create(['name' => 'Size', 'tenant_id' => $this->tenantA]);
        $vSmall = VariationType::create(['variation_id' => $variation->id, 'name' => 'Small']);

        $varRes = $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/main-products', [
                'name' => 'Var MultiPrice',
                'product_code' => 'VMP-001',
                'product_type' => MainProduct::VARIATION_PRODUCT,
                'product_category_id' => $this->categoryA->id,
                'brand_id' => $this->brandA->id,
                'product_unit' => $this->unitA->id,
                'sale_unit' => $this->unitA->id,
                'purchase_unit' => $this->unitA->id,
                'barcode_symbol' => Product::CODE128,
                'variation_data' => [
                    [
                        'variation_id' => $variation->id,
                        'variation_type_id' => $vSmall->id,
                        'code' => 'VMP-S',
                        'product_cost' => 40,
                        'product_price' => 90,
                        'showroom_price' => 85,
                        'wholesale_price' => 70,
                        'tenant_id' => $this->tenantB,
                        'is_active' => false,
                    ],
                ],
            ]);
        $varRes->assertStatus(201);

        $varChild = Product::withoutGlobalScopes()->where('code', 'VMP-S')->firstOrFail();
        $this->assertSame($this->tenantA, $varChild->tenant_id);
        $this->assertTrue((bool) $varChild->is_active);
        $this->assertSame(85.0, (float) $varChild->showroom_price);
        $this->assertSame(70.0, (float) $varChild->wholesale_price);

        // 3. MainProduct update rejects foreign store_id (403) and ignores injected tenant_id/is_active
        $mainId = $singleProduct->main_product_id;
        $this->actingAs($this->adminA, 'sanctum')
            ->postJson("/api/main-products/{$mainId}", [
                'store_id' => $this->storeB->id,
                'name' => 'Foreign Store Attempt',
                'product_code' => 'SMP-001',
                'product_category_id' => $this->categoryA->id,
                'brand_id' => $this->brandA->id,
                'product_unit' => $this->unitA->id,
                'barcode_symbol' => Product::CODE128,
            ])->assertStatus(403);

        $this->actingAs($this->adminA, 'sanctum')
            ->postJson("/api/main-products/{$mainId}", [
                'name' => 'Single MultiPrice Updated',
                'product_code' => 'SMP-001',
                'product_category_id' => $this->categoryA->id,
                'brand_id' => $this->brandA->id,
                'product_unit' => $this->unitA->id,
                'barcode_symbol' => Product::CODE128,
                'showroom_price' => 98,
                'tenant_id' => $this->tenantB,
                'is_active' => false,
                'archived_at' => '2026-01-01',
            ])->assertStatus(200);

        $this->assertSame($this->tenantA, $singleProduct->fresh()->tenant_id);
        $this->assertTrue((bool) $singleProduct->fresh()->is_active);
        $this->assertSame(98.0, (float) $singleProduct->fresh()->showroom_price);

        // 4. ProductAPIController::store returns 404 (never 500) for missing/cross-tenant main_product_id
        $foreignMain = MainProduct::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantB,
            'name' => 'Foreign Main',
            'code' => 'FM-1',
            'product_unit' => $this->unitA->id,
            'product_type' => MainProduct::VARIATION_PRODUCT,
        ]);

        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/products', [
                'name' => 'Orphan Variation',
                'code' => 'ORPH-1',
                'product_code' => 'ORPH-1',
                'main_product_id' => $foreignMain->id,
                'product_category_id' => $this->categoryA->id,
                'brand_id' => $this->brandA->id,
                'product_unit' => $this->unitA->id,
                'product_cost' => 10,
                'product_price' => 20,
                'barcode_symbol' => Product::CODE128,
            ])->assertStatus(404);

        // 5. ProductAPIController::update ignores tenant_id/is_active and rejects foreign store_id
        $this->actingAs($this->adminA, 'sanctum')
            ->postJson("/api/products/{$singleProduct->id}", [
                'store_id' => $this->storeB->id,
                'name' => 'Hack',
                'code' => 'SMP-001',
                'product_code' => 'SMP-001',
                'product_category_id' => $this->categoryA->id,
                'brand_id' => $this->brandA->id,
                'product_unit' => $this->unitA->id,
                'product_cost' => 50,
                'product_price' => 100,
                'barcode_symbol' => Product::CODE128,
            ])->assertStatus(403);

        $this->actingAs($this->adminA, 'sanctum')
            ->postJson("/api/products/{$singleProduct->id}", [
                'name' => 'Direct Product Updated',
                'code' => 'SMP-001',
                'product_code' => 'SMP-001',
                'product_category_id' => $this->categoryA->id,
                'brand_id' => $this->brandA->id,
                'product_unit' => $this->unitA->id,
                'product_cost' => 55,
                'product_price' => 110,
                'wholesale_price' => 88,
                'barcode_symbol' => Product::CODE128,
                'tenant_id' => $this->tenantB,
                'is_active' => false,
                'archived_at' => '2026-01-01',
            ])->assertStatus(200);

        $this->assertSame($this->tenantA, $singleProduct->fresh()->tenant_id);
        $this->assertTrue((bool) $singleProduct->fresh()->is_active);
        $this->assertSame(88.0, (float) $singleProduct->fresh()->wholesale_price);

        // 6. Super Admin (with active store tenantA) updateVariation scopes uniqueness check to $product->tenant_id
        Product::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantB,
            'name' => 'Tenant B SKU',
            'code' => 'TB-DUP-SKU',
            'product_code' => 'TB-DUP-SKU',
            'product_category_id' => $this->categoryB->id,
            'product_unit' => $this->unitA->id,
            'product_cost' => 10,
            'product_price' => 20,
        ]);

        // Super Admin switched into tenantA can update tenantA variation to 'TB-DUP-SKU' because it's unique inside tenantA
        $saWithTenant = $this->superAdmin->replicate();
        $saWithTenant->id = $this->superAdmin->id;
        $saWithTenant->exists = true;
        $saWithTenant->tenant_id = $this->tenantA;

        $this->actingAs($saWithTenant, 'sanctum')
            ->postJson("/api/products/{$varChild->id}/variation", [
                'code' => 'TB-DUP-SKU',
                'product_price' => 99,
            ])->assertStatus(200);
        $this->assertSame('TB-DUP-SKU', $varChild->fresh()->code);
    }

    public function test_payment_method_update_and_tax_store_allowlist_and_tenant_scoping(): void
    {
        $pm = PaymentMethod::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA,
            'name' => 'Card A',
            'status' => true,
            'is_system_default' => false,
        ]);

        $this->actingAs($this->adminA, 'sanctum')
            ->putJson("/api/payment-methods/{$pm->id}", [
                'name' => 'Card A Updated',
                'status' => false,
                'tenant_id' => $this->tenantB,
                'is_system_default' => true,
            ])->assertStatus(200);

        $pmFresh = $pm->fresh();
        $this->assertSame($this->tenantA, $pmFresh->tenant_id);
        $this->assertSame('Card A Updated', $pmFresh->name);
        $this->assertFalse((bool) $pmFresh->status);
        $this->assertFalse((bool) $pmFresh->is_system_default);

        $taxRes = $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/taxes', [
                'name' => 'VAT 15',
                'number' => '15',
                'tenant_id' => $this->tenantB,
                'status' => 1,
            ])->assertStatus(201);

        $tax = Taxes::withoutGlobalScopes()->findOrFail($taxRes->json('data.id'));
        $this->assertSame($this->tenantA, $tax->tenant_id);
        $this->assertSame(0, (int) $tax->status);
    }

    public function test_import_job_preview_validates_mapping_keys_and_rejects_protected_fields(): void
    {
        Storage::fake(ImportOrchestratorService::DISK);
        $csvPath = "imports/{$this->tenantA}/sample.csv";
        Storage::disk(ImportOrchestratorService::DISK)->put($csvPath, "Item Name,Costing,MRP,Code\nApple,10,20,APL-1\n");

        $job = ImportJob::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA,
            'store_id' => $this->storeA->id,
            'user_id' => $this->adminA->id,
            'module' => 'products',
            'mode' => ImportModuleRegistry::MODE_OPERATIONAL,
            'duplicate_strategy' => ImportModuleRegistry::DUPLICATE_SKIP,
            'file_path' => $csvPath,
            'file_name' => 'sample.csv',
            'disk' => ImportOrchestratorService::DISK,
            'status' => ImportJob::STATUS_PENDING,
        ]);

        // Protected target field mapping rejected with 422
        $this->actingAs($this->adminA, 'sanctum')
            ->postJson("/api/import-jobs/{$job->id}/preview", [
                'mapping' => ['Item Name' => 'tenant_id'],
            ])->assertStatus(422);

        // Invalid target characters rejected with 422
        $this->actingAs($this->adminA, 'sanctum')
            ->postJson("/api/import-jobs/{$job->id}/preview", [
                'mapping' => ['Item Name' => 'bad field!'],
            ])->assertStatus(422);

        // Valid mapping succeeds and updates mapping_json
        $this->actingAs($this->adminA, 'sanctum')
            ->postJson("/api/import-jobs/{$job->id}/preview", [
                'mapping' => [
                    'Item Name' => 'name',
                    'Costing' => 'product_cost',
                    'MRP' => 'product_price',
                    'Code' => 'code',
                ],
            ])->assertStatus(200);

        $this->assertSame('name', $job->fresh()->mapping_json['Item Name'] ?? null);
    }

    public function test_sadmin_controllers_allowlist_and_preserve_legitimate_flows(): void
    {
        $currency = Currency::first();
        $lang = Language::first();

        // Currency store & update
        $curRes = $this->actingAs($this->superAdmin, 'sanctum')
            ->postJson('/api/sadmin/currencies', [
                'name' => 'Euro',
                'code' => 'EUR',
                'symbol' => '€',
                'unexpected_field' => 'ignored',
            ])->assertStatus(201);
        $curId = $curRes->json('data.id');
        $this->actingAs($this->superAdmin, 'sanctum')
            ->putJson("/api/sadmin/currencies/{$curId}", [
                'name' => 'Euro Updated',
                'code' => 'EUR',
                'symbol' => '€',
            ])->assertStatus(200);

        // Language update (keeping iso_code unchanged so no disk files are mutated)
        $this->actingAs($this->superAdmin, 'sanctum')
            ->putJson("/api/sadmin/languages/{$lang->id}", [
                'name' => 'English UK',
                'iso_code' => 'en',
                'status' => true,
                'is_default' => true,
            ])->assertStatus(200);
        $this->assertFalse((bool) $lang->fresh()->is_default);

        // Plan store & update preserves features + limits
        $planRes = $this->actingAs($this->superAdmin, 'sanctum')
            ->postJson('/api/sadmin/plans', [
                'name' => 'Growth Plan',
                'currency_id' => $currency->id,
                'price' => 49.99,
                'frequency' => Plan::MONTHLY,
                'no_of_stores' => 3,
                'tier' => 'professional',
                'features' => ['pos_management', 'reports'],
                'max_products' => 500,
                'max_monthly_sales' => 2000,
                'evil_column' => 'ignored',
            ])->assertStatus(201);
        $planId = $planRes->json('data.id');
        $createdPlan = Plan::with(['limits', 'planFeature'])->findOrFail($planId);
        $this->assertSame(500, (int) $createdPlan->limits->max_products);
        $this->assertSame(2000, (int) $createdPlan->limits->max_monthly_sales);
        $this->assertTrue((bool) $createdPlan->planFeature->pos_management);

        // SadminSetting update allows settings keys and ignores arbitrary unknown keys
        $this->actingAs($this->superAdmin, 'sanctum')
            ->postJson('/api/sadmin/settings', [
                'app_name' => 'StockMate Pro',
                'email_verification' => '1',
                'arbitrary_secret_key' => 'evil_value',
            ])->assertStatus(200);

        $this->assertSame('StockMate Pro', SadminSetting::where('key', 'app_name')->value('value'));
        $this->assertFalse(SadminSetting::where('key', 'arbitrary_secret_key')->exists());
    }

    public function test_store_dashboard_update_category_rejects_cross_tenant_category_and_allows_own(): void
    {
        $dashCat = StoreDashboardCategory::create([
            'store_id' => $this->storeA->id,
            'tenant_id' => $this->tenantA,
            'product_category_id' => $this->categoryA->id,
            'display_title' => 'Cat A1 Tile',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        // Cross-tenant product_category_id rejected with 422
        $this->actingAs($this->adminA, 'sanctum')
            ->postJson("/api/dashboard-customization/categories/{$dashCat->id}", [
                'product_category_id' => $this->categoryB->id,
                'display_title' => 'Cross Tenant Attempt',
            ])->assertStatus(422);

        $this->assertSame($this->categoryA->id, (int) $dashCat->fresh()->product_category_id);

        // Same-tenant product_category_id succeeds (200)
        $this->actingAs($this->adminA, 'sanctum')
            ->postJson("/api/dashboard-customization/categories/{$dashCat->id}", [
                'product_category_id' => $this->categoryA2->id,
                'display_title' => 'Cat A2 Tile',
            ])->assertStatus(200);

        $this->assertSame($this->categoryA2->id, (int) $dashCat->fresh()->product_category_id);
    }

    public function test_dynamic_form_validation_service_ignores_foreign_store_id_and_preserves_authorized_stores(): void
    {
        $configService = app(DynamicFormConfigurationService::class);
        $unassignedStoreA = Store::create([
            'name' => 'Unassigned Store A',
            'tenant_id' => $this->tenantA,
            'user_id' => null,
            'status' => 1,
        ]);

        // Store B hides customer email; Store A keeps default (required)
        $configService->saveStoreConfiguration(
            $this->storeB->id,
            'customer',
            ['email' => ['field_key' => 'email', 'is_visible' => false, 'is_required' => false]],
            $this->tenantB
        );
        // Secondary Store A2 owned by adminA also hides email
        $configService->saveStoreConfiguration(
            $this->storeA2->id,
            'customer',
            ['email' => ['field_key' => 'email', 'is_visible' => false, 'is_required' => false]],
            $this->tenantA2
        );
        $configService->saveStoreConfiguration(
            $unassignedStoreA->id,
            'customer',
            ['email' => ['field_key' => 'email', 'is_visible' => false, 'is_required' => false]],
            $this->tenantA
        );

        // Admin A attempts to bypass Store A required email by supplying Store B ID -> rejected 422!
        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/customers', [
                'store_id' => $this->storeB->id,
                'name' => 'Bypass Attempt',
                'phone' => '5551234567',
                'country' => 'US',
                'city' => 'NYC',
                'address' => '123 St',
            ])->assertStatus(422);

        // Direct DynamicFormValidationService::resolveStoreId ignores foreign store B and resolves Store A
        $this->actingAs($this->adminA);
        $this->assertSame($this->storeA->id, DynamicFormValidationService::resolveStoreId($this->storeB->id));
        $this->assertSame($this->storeA->id, DynamicFormValidationService::resolveStoreId($this->storeA2->id));
        $this->assertSame($this->storeA->id, DynamicFormValidationService::resolveStoreId($unassignedStoreA->id));
        $this->assertTrue(DynamicFormValidationService::userCanAccessStore($this->adminA, $this->storeA->id));
        $this->assertFalse(DynamicFormValidationService::userCanAccessStore($this->adminA, $this->storeA2->id));
        $this->assertFalse(DynamicFormValidationService::userCanAccessStore($this->adminA, $unassignedStoreA->id));

        $unauthorizedCustomerName = 'Unassigned Store Customer';
        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/customers', [
                'store_id' => $unassignedStoreA->id,
                'name' => $unauthorizedCustomerName,
                'phone' => '5551234568',
                'country' => 'US',
                'city' => 'NYC',
                'address' => '123 St',
            ])
            ->assertStatus(422);
        $this->assertDatabaseMissing('customers', ['name' => $unauthorizedCustomerName]);

        // X-Store-Id header with foreign store B is also ignored
        $this->app['request']->headers->set('X-Store-Id', (string) $this->storeB->id);
        $this->assertSame($this->storeA->id, DynamicFormValidationService::resolveStoreId());
        $this->app['request']->headers->remove('X-Store-Id');

        // Assigned staff (via user_stores, not owning store) can resolve assigned Store A2, but not foreign Store B
        $staff = User::withoutGlobalScope('tenant')->create([
            'first_name' => 'Assigned',
            'last_name' => 'Staff',
            'email' => 'assigned_df@test.local',
            'phone' => '5550009999',
            'password' => Hash::make('Password@123'),
            'email_verified_at' => now(),
            'tenant_id' => $this->tenantA,
            'status' => 1,
        ]);
        $staff->assignRole($this->staffRoleA);
        UserStore::create(['user_id' => $staff->id, 'store_id' => $unassignedStoreA->id]);
        $this->actingAs($staff);
        $this->assertSame($unassignedStoreA->id, DynamicFormValidationService::resolveStoreId($unassignedStoreA->id));
        $this->assertSame($unassignedStoreA->id, DynamicFormValidationService::resolveStoreId($this->storeB->id));
        $this->assertTrue(DynamicFormValidationService::userCanAccessStore($staff, $unassignedStoreA->id));
        $this->assertFalse(DynamicFormValidationService::userCanAccessStore($staff, $this->storeA->id));

        // Super Admin CAN resolve any store
        $this->actingAs($this->superAdmin);
        $this->assertSame($this->storeB->id, DynamicFormValidationService::resolveStoreId($this->storeB->id));
    }

    public function test_warehouse_and_user_requests_enforce_tenant_scoping_and_preserve_super_admin(): void
    {
        $unassignedStoreA = Store::create([
            'name' => 'Unassigned Warehouse Store A',
            'tenant_id' => $this->tenantA,
            'user_id' => null,
            'status' => 1,
        ]);
        $unassignedWarehouseA = Warehouse::withoutGlobalScopes()->findOrFail(
            DB::table('warehouses')->insertGetId([
                'tenant_id' => $this->tenantA,
                'store_id' => null,
                'name' => 'Unassigned Store Warehouse A',
                'created_at' => now(),
                'updated_at' => now(),
            ])
        );

        // Admin A cannot create/update warehouse with foreign Store B -> 422
        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/warehouses', [
                'store_id' => $this->storeB->id,
                'name' => 'Cross Store WH',
                'phone' => '1234567890',
                'country' => 'US',
                'city' => 'NYC',
            ])->assertStatus(422);

        $this->actingAs($this->adminA, 'sanctum')
            ->putJson("/api/warehouses/{$this->warehouseA->id}", [
                'store_id' => $this->storeB->id,
                'name' => 'Cross Store WH Update',
                'phone' => '1234567890',
                'country' => 'US',
                'city' => 'NYC',
            ])->assertStatus(422);

        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/warehouses', [
                'store_id' => $this->storeA->id,
                'name' => 'Authorized Store A Warehouse',
                'phone' => '1234567890',
                'country' => 'US',
                'city' => 'NYC',
            ])->assertStatus(201);
        $warehouseList = $this->actingAs($this->adminA, 'sanctum')
            ->getJson('/api/warehouses')
            ->assertOk();
        $this->assertStringNotContainsString($unassignedWarehouseA->name, $warehouseList->getContent());

        $unauthorizedWarehouseName = 'Unassigned Store A Warehouse';
        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/warehouses', [
                'store_id' => $unassignedStoreA->id,
                'name' => $unauthorizedWarehouseName,
                'phone' => '1234567890',
                'country' => 'US',
                'city' => 'NYC',
            ])->assertStatus(422);
        $this->assertDatabaseMissing('warehouses', ['name' => $unauthorizedWarehouseName]);

        $this->actingAs($this->adminA, 'sanctum')
            ->putJson("/api/warehouses/{$this->warehouseA->id}", [
                'store_id' => $unassignedStoreA->id,
                'name' => 'Unauthorized Warehouse Update',
                'phone' => '1234567890',
                'country' => 'US',
                'city' => 'NYC',
            ])->assertStatus(422);
        $this->assertSame($this->warehouseA->name, $this->warehouseA->fresh()->name);

        // Super Admin (even with null tenant_id) passes UpdateWarehouseRequest validation for Store B
        $this->actingAs($this->superAdmin);
        $saWhReq = \App\Http\Requests\UpdateWarehouseRequest::create("/api/warehouses/{$this->warehouseB->id}", 'PUT', [
            'store_id' => $this->storeB->id,
            'name' => 'SA Validated WH B',
            'phone' => '2222222222',
            'country' => 'US',
            'city' => 'LA',
        ]);
        $saWhReq->setRouteResolver(fn () => new class($this->warehouseB->id) {
            public function __construct(private int $id) {}
            public function parameter($key, $default = null) { return $key === 'warehouse' ? $this->id : $default; }
        });
        $saValidator = \Illuminate\Support\Facades\Validator::make($saWhReq->all(), $saWhReq->rules());
        $this->assertTrue($saValidator->passes());

        // Super Admin switched into Store B CAN update Warehouse B via HTTP
        $saInStoreB = $this->superAdmin->replicate();
        $saInStoreB->id = $this->superAdmin->id;
        $saInStoreB->exists = true;
        $saInStoreB->tenant_id = $this->tenantB;

        $this->actingAs($saInStoreB, 'sanctum')
            ->putJson("/api/warehouses/{$this->warehouseB->id}", [
                'store_id' => $this->storeB->id,
                'name' => 'SuperAdmin Updated WH B',
                'phone' => '2222222222',
                'country' => 'US',
                'city' => 'LA',
            ])->assertStatus(200);
        $this->assertSame('SuperAdmin Updated WH B', $this->warehouseB->fresh()->name);

        // Admin A cannot create user with foreign role_id or foreign stores -> 403
        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/users', [
                'first_name' => 'Cross',
                'last_name' => 'Role',
                'email' => 'cross_role@test.local',
                'phone' => '1234567890',
                'password' => 'Secret@123',
                'confirm_password' => 'Secret@123',
                'role_id' => $this->staffRoleB->id,
                'stores' => (string) $this->storeA->id,
            ])->assertStatus(403);

        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/users', [
                'first_name' => 'Cross',
                'last_name' => 'Store',
                'email' => 'cross_store@test.local',
                'phone' => '1234567891',
                'password' => 'Secret@123',
                'confirm_password' => 'Secret@123',
                'role_id' => $this->staffRoleA->id,
                'stores' => (string) $this->storeB->id,
            ])->assertStatus(403);

        // Valid user creation by Admin A succeeds (201)
        $userRes = $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/users', [
                'first_name' => 'Legit',
                'last_name' => 'Staff',
                'email' => 'legit_staff@test.local',
                'phone' => '1234567892',
                'password' => 'Secret@123',
                'confirm_password' => 'Secret@123',
                'role_id' => $this->staffRoleA->id,
                'stores' => (string) $this->storeA->id,
            ])->assertStatus(201);

        $staffId = $userRes->json('data.id');

        // Super Admin CAN update staff user
        $this->actingAs($this->superAdmin, 'sanctum')
            ->putJson("/api/users/{$staffId}", [
                'first_name' => 'SA Updated',
                'last_name' => 'Staff',
                'email' => 'legit_staff@test.local',
                'phone' => '1234567892',
                'role_id' => $this->staffRoleA->id,
                'stores' => (string) $this->storeA->id,
            ])->assertStatus(200);
        $this->assertSame('SA Updated', User::withoutGlobalScopes()->findOrFail($staffId)->first_name);
    }

    public function test_expense_repository_store_expense_strips_tenant_lifecycle_and_reference_code(): void
    {
        $this->actingAs($this->adminA);
        $cat = ExpenseCategory::withoutGlobalScopes()->create(['name' => 'Office', 'tenant_id' => $this->tenantA]);

        $expense = app(ExpenseRepository::class)->storeExpense([
            'date' => '2026-12-26',
            'warehouse_id' => $this->warehouseA->id,
            'expense_category_id' => $cat->id,
            'amount' => 125.50,
            'title' => 'Supplies',
            'details' => 'Printer paper',
            'tenant_id' => $this->tenantB,
            'lifecycle_state' => 'reversed',
            'reference_code' => 'HIJACK_999',
        ]);

        $fresh = Expense::withoutGlobalScopes()->findOrFail($expense->id);
        $this->assertSame($this->tenantA, $fresh->tenant_id);
        $this->assertSame('posted', $fresh->lifecycle_state);
        $this->assertSame('EX_11' . $fresh->id, $fresh->reference_code);
    }

    public function test_fail_closed_form_requests_and_tenant_rules_when_unauthenticated(): void
    {
        \Illuminate\Support\Facades\Auth::forgetGuards();

        foreach ([
            \App\Http\Requests\CreateProductRequest::class,
            \App\Http\Requests\UpdateProductRequest::class,
            \App\Http\Requests\CreateMainProductRequest::class,
            \App\Http\Requests\UpdateMainProductRequest::class,
            \App\Http\Requests\UpdatePaymentMethodRequest::class,
            \App\Http\Requests\CreateWarehouseRequest::class,
            \App\Http\Requests\UpdateWarehouseRequest::class,
            \App\Http\Requests\CreatePOSRegisterRequest::class,
            \App\Http\Requests\CreateSaleRequest::class,
            \App\Http\Requests\UpdateSaleRequest::class,
            \App\Http\Requests\CreateSaleReturnRequest::class,
            \App\Http\Requests\UpdateSaleReturnRequest::class,
            \App\Http\Requests\CreatePurchaseRequest::class,
            \App\Http\Requests\UpdatePurchaseRequest::class,
            \App\Http\Requests\CreatePurchaseReturnRequest::class,
            \App\Http\Requests\UpdatePurchaseReturnRequest::class,
        ] as $requestClass) {
            $this->assertFalse((new $requestClass())->authorize(), "Expected {$requestClass}::authorize() to fail closed unauthenticated.");
        }

        $tenantExistsFailed = false;
        (new \App\Rules\TenantExists('warehouses'))->validate('warehouse_id', $this->warehouseA->id, function () use (&$tenantExistsFailed): void {
            $tenantExistsFailed = true;
        });
        $this->assertTrue($tenantExistsFailed, 'Expected TenantExists to fail closed when unauthenticated.');

        $posWarehouseFailed = false;
        (new \App\Rules\TenantPosEnabledWarehouse())->validate('warehouse_id', $this->warehouseA->id, function () use (&$posWarehouseFailed): void {
            $posWarehouseFailed = true;
        });
        $this->assertTrue($posWarehouseFailed, 'Expected TenantPosEnabledWarehouse to fail closed when unauthenticated.');
    }
}
