<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckSubscription;
use App\Models\Customer;
use App\Models\ManageStock;
use App\Models\MultiTenant;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Purchase;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Store;
use App\Models\StoreDashboardCategory;
use App\Models\StoreDashboardSetting;
use App\Models\Supplier;
use App\Models\User;
use App\Models\UserDashboardPreference;
use App\Models\UserStore;
use App\Models\Warehouse;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class DashboardPreferencesTest extends TestCase
{
    private string $tenantA = 'tenant_dp_a';
    private string $tenantB = 'tenant_dp_b';
    private Store $storeA1;
    private Store $storeA2;
    private Store $storeB1;
    private User $ownerA;
    private User $managerA;
    private User $cashierA;
    private User $ownerB;
    private User $noRoleUser;
    private Warehouse $whA1Main;
    private Warehouse $whA1Branch;
    private Warehouse $whA2Main;
    private Warehouse $whB1Main;
    private Customer $customerA;
    private Product $productA;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            CheckSubscription::class,
        ]);

        if (DB::getDriverName() === 'sqlite') {
            $this->buildSqliteSchema();
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->seedFixtures();
    }

    private function buildSqliteSchema(): void
    {
        Schema::dropAllTables();

        Schema::create('tenants', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('store_id')->nullable();
            $table->json('data')->nullable();
            $table->timestamps();
        });

        Schema::create('sadmin_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('first_name');
            $table->string('last_name')->nullable();
            $table->string('email')->unique();
            $table->string('phone')->nullable();
            $table->string('region')->nullable();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->string('language')->default('en');
            $table->boolean('status')->default(1);
            $table->integer('store_limit_override')->nullable();
            $table->timestamps();
        });

        Schema::create('stores', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->string('display_name')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->boolean('status')->default(1);
            $table->timestamps();
        });

        Schema::create('user_stores', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('store_id');
            $table->timestamps();
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('display_name')->nullable();
            $table->string('guard_name')->default('web');
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('owner_user_id')->nullable();
            $table->unsignedBigInteger('store_id')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_system')->default(false);
            $table->boolean('is_system_preset')->default(false);
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('display_name')->nullable();
            $table->string('guard_name')->default('web');
            $table->timestamps();
        });

        Schema::create('model_has_roles', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->primary(['role_id', 'model_id', 'model_type']);
        });

        Schema::create('model_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->primary(['permission_id', 'model_id', 'model_type']);
        });

        Schema::create('role_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
            $table->primary(['permission_id', 'role_id']);
        });

        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('store_id')->nullable();
            $table->string('name');
            $table->string('code')->nullable();
            $table->string('phone')->nullable();
            $table->string('country')->nullable();
            $table->string('city')->nullable();
            $table->string('address')->nullable();
            $table->string('warehouse_type')->default('branch');
            $table->boolean('status')->default(true);
            $table->boolean('pos_enabled')->default(true);
            $table->timestamps();
        });

        Schema::create('user_dashboard_preferences', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->unique();
            $table->string('default_date_range', 32)->default('today');
            $table->boolean('remember_last_date_range')->default(false);
            $table->string('last_date_preset', 32)->nullable();
            $table->date('last_start_date')->nullable();
            $table->date('last_end_date')->nullable();
            $table->string('default_warehouse_mode', 16)->default('all');
            $table->unsignedBigInteger('default_warehouse_id')->nullable();
            $table->boolean('remember_last_warehouse')->default(false);
            $table->unsignedSmallInteger('auto_refresh_interval')->default(0);
            $table->boolean('compare_previous_period')->default(false);
            $table->string('layout_density', 16)->default('comfortable');
            $table->json('visible_widgets')->nullable();
            $table->json('store_warehouse_preferences')->nullable();
            $table->timestamps();
        });

        Schema::create('store_dashboard_settings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('store_id')->unique();
            $table->string('tenant_id')->index();
            $table->string('banner_title')->nullable();
            $table->text('banner_description')->nullable();
            $table->string('banner_eyebrow')->nullable();
            $table->boolean('show_browse_catalog_btn')->default(true);
            $table->string('browse_catalog_btn_text')->default('Browse Catalog');
            $table->string('browse_catalog_btn_url')->default('/user/products');
            $table->boolean('show_open_pos_btn')->default(true);
            $table->string('open_pos_btn_text')->default('Open POS');
            $table->string('open_pos_btn_url')->default('/user/pos');
            $table->timestamps();
        });

        Schema::create('product_categories', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('store_dashboard_categories', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('store_id');
            $table->string('tenant_id');
            $table->unsignedBigInteger('product_category_id');
            $table->string('display_title');
            $table->text('description')->nullable();
            $table->string('icon')->default('leaf');
            $table->unsignedTinyInteger('sort_order')->default(1);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('country')->nullable();
            $table->string('city')->nullable();
            $table->string('address')->nullable();
            $table->timestamps();
        });

        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('main_product_id')->nullable();
            $table->string('name');
            $table->string('code')->nullable();
            $table->unsignedBigInteger('product_category_id')->nullable();
            $table->unsignedBigInteger('brand_id')->nullable();
            $table->double('product_cost')->default(0);
            $table->double('product_price')->default(0);
            $table->unsignedBigInteger('product_unit')->nullable();
            $table->unsignedBigInteger('sale_unit')->nullable();
            $table->unsignedBigInteger('purchase_unit')->nullable();
            $table->string('stock_alert')->nullable();
            $table->timestamps();
        });

        Schema::create('base_units', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });

        Schema::create('units', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('short_name')->nullable();
            $table->unsignedBigInteger('base_unit')->nullable();
            $table->timestamps();
        });

        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->date('date');
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('warehouse_id');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->double('discount')->default(0);
            $table->double('tax_rate')->default(0);
            $table->double('tax_amount')->default(0);
            $table->double('shipping')->default(0);
            $table->double('grand_total')->default(0);
            $table->double('received_amount')->default(0);
            $table->double('paid_amount')->default(0);
            $table->integer('payment_type')->nullable();
            $table->integer('payment_status')->default(1);
            $table->integer('status')->default(1);
            $table->string('reference_code')->nullable();
            $table->text('note')->nullable();
            $table->boolean('is_return')->default(0);
            $table->timestamps();
        });

        Schema::create('sale_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('sale_id');
            $table->unsignedBigInteger('product_id');
            $table->double('product_price')->default(0);
            $table->double('product_cost')->nullable();
            $table->double('net_unit_price')->default(0);
            $table->integer('tax_type')->nullable();
            $table->double('tax_value')->default(0);
            $table->double('tax_amount')->default(0);
            $table->integer('discount_type')->nullable();
            $table->double('discount_value')->default(0);
            $table->double('discount_amount')->default(0);
            $table->unsignedBigInteger('sale_unit')->nullable();
            $table->double('quantity')->default(0);
            $table->double('sub_total')->default(0);
            $table->timestamps();
        });

        Schema::create('sales_payments', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('sale_id');
            $table->date('payment_date')->nullable();
            $table->integer('payment_type')->nullable();
            $table->double('amount')->default(0);
            $table->timestamps();
        });

        Schema::create('sales_return', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->date('date');
            $table->unsignedBigInteger('sale_id')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('warehouse_id')->nullable();
            $table->double('grand_total')->default(0);
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        Schema::create('sale_return_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('sale_return_id');
            $table->unsignedBigInteger('product_id');
            $table->double('quantity')->default(0);
            $table->double('product_cost')->nullable();
            $table->double('sub_total')->default(0);
            $table->timestamps();
        });

        Schema::create('purchases', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->date('date');
            $table->unsignedBigInteger('supplier_id')->nullable();
            $table->unsignedBigInteger('warehouse_id');
            $table->double('grand_total')->default(0);
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        Schema::create('purchases_return', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->date('date');
            $table->unsignedBigInteger('supplier_id')->nullable();
            $table->unsignedBigInteger('warehouse_id');
            $table->double('grand_total')->default(0);
            $table->timestamps();
        });

        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->date('date');
            $table->unsignedBigInteger('warehouse_id')->nullable();
            $table->unsignedBigInteger('expense_category_id')->nullable();
            $table->double('amount')->default(0);
            $table->string('title')->nullable();
            $table->timestamps();
        });

        Schema::create('manage_stocks', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('warehouse_id');
            $table->unsignedBigInteger('product_id');
            $table->double('quantity')->default(0);
            $table->boolean('alert')->default(false);
            $table->timestamps();
        });

        Schema::create('media', function (Blueprint $table) {
            $table->id();
            $table->morphs('model');
            $table->uuid('uuid')->nullable();
            $table->string('collection_name');
            $table->string('name');
            $table->string('file_name');
            $table->string('mime_type')->nullable();
            $table->string('disk');
            $table->string('conversions_disk')->nullable();
            $table->unsignedBigInteger('size');
            $table->json('manipulations');
            $table->json('custom_properties');
            $table->json('generated_conversions');
            $table->json('responsive_images');
            $table->unsignedInteger('order_column')->nullable();
            $table->timestamps();
        });
    }

    private function seedFixtures(): void
    {
        $tenantA2 = 'tenant_dp_a2';
        MultiTenant::create(['id' => $this->tenantA, 'store_id' => '1']);
        MultiTenant::create(['id' => $tenantA2, 'store_id' => '2']);
        MultiTenant::create(['id' => $this->tenantB, 'store_id' => '3']);

        $perms = [
            'view_dashboard', 'manage_dashboard', 'manage_setting',
            'manage_sale', 'view_sale', 'manage_purchase', 'manage_reports',
            'view_profit_loss_reports', 'view_product_cost',
        ];
        foreach ($perms as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        $adminRole = Role::withoutGlobalScopes()->create([
            'name' => Role::ADMIN,
            'display_name' => 'Admin',
            'guard_name' => 'web',
            'is_active' => true,
        ]);
        $adminRole->givePermissionTo($perms);

        $this->ownerA = User::withoutGlobalScope('tenant')->create([
            'first_name' => 'OwnerA',
            'last_name' => 'User',
            'email' => 'ownera@test.local',
            'password' => Hash::make('Password@123'),
            'tenant_id' => $this->tenantA,
            'email_verified_at' => now(),
            'status' => 1,
        ]);
        $this->ownerA->assignRole($adminRole);

        $this->ownerB = User::withoutGlobalScope('tenant')->create([
            'first_name' => 'OwnerB',
            'last_name' => 'User',
            'email' => 'ownerb@test.local',
            'password' => Hash::make('Password@123'),
            'tenant_id' => $this->tenantB,
            'email_verified_at' => now(),
            'status' => 1,
        ]);
        $this->ownerB->assignRole($adminRole);

        $this->storeA1 = Store::create([
            'name' => 'Store A1',
            'display_name' => 'Store A1',
            'tenant_id' => $this->tenantA,
            'user_id' => $this->ownerA->id,
            'status' => 1,
        ]);
        $this->storeA2 = Store::create([
            'name' => 'Store A2',
            'display_name' => 'Store A2',
            'tenant_id' => $tenantA2,
            'user_id' => $this->ownerA->id,
            'status' => 1,
        ]);
        $this->storeB1 = Store::create([
            'name' => 'Store B1',
            'display_name' => 'Store B1',
            'tenant_id' => $this->tenantB,
            'user_id' => $this->ownerB->id,
            'status' => 1,
        ]);

        UserStore::create(['user_id' => $this->ownerA->id, 'store_id' => $this->storeA1->id]);
        UserStore::create(['user_id' => $this->ownerA->id, 'store_id' => $this->storeA2->id]);
        UserStore::create(['user_id' => $this->ownerB->id, 'store_id' => $this->storeB1->id]);

        // Manager role: has manage_dashboard & manage_reports, NO manage_setting
        $managerRole = Role::withoutGlobalScopes()->create([
            'name' => 'branch_manager_a',
            'display_name' => 'Branch Manager',
            'guard_name' => 'web',
            'tenant_id' => $this->tenantA,
            'owner_user_id' => $this->ownerA->id,
            'store_id' => $this->storeA1->id,
            'is_active' => true,
        ]);
        $managerRole->givePermissionTo(['view_dashboard', 'manage_dashboard', 'manage_sale', 'manage_reports', 'view_product_cost']);

        $this->managerA = User::withoutGlobalScope('tenant')->create([
            'first_name' => 'ManagerA',
            'last_name' => 'User',
            'email' => 'managera@test.local',
            'password' => Hash::make('Password@123'),
            'tenant_id' => $this->tenantA,
            'email_verified_at' => now(),
            'status' => 1,
        ]);
        $this->managerA->assignRole($managerRole);
        UserStore::create(['user_id' => $this->managerA->id, 'store_id' => $this->storeA1->id]);

        // Cashier role: has manage_dashboard & manage_sale ONLY (no profit/reports/settings)
        $cashierRole = Role::withoutGlobalScopes()->create([
            'name' => 'cashier_a',
            'display_name' => 'Cashier',
            'guard_name' => 'web',
            'tenant_id' => $this->tenantA,
            'owner_user_id' => $this->ownerA->id,
            'store_id' => $this->storeA1->id,
            'is_active' => true,
        ]);
        $cashierRole->givePermissionTo(['view_dashboard', 'manage_sale']);

        $this->cashierA = User::withoutGlobalScope('tenant')->create([
            'first_name' => 'CashierA',
            'last_name' => 'User',
            'email' => 'cashiera@test.local',
            'password' => Hash::make('Password@123'),
            'tenant_id' => $this->tenantA,
            'email_verified_at' => now(),
            'status' => 1,
        ]);
        $this->cashierA->assignRole($cashierRole);
        UserStore::create(['user_id' => $this->cashierA->id, 'store_id' => $this->storeA1->id]);

        $this->noRoleUser = User::withoutGlobalScope('tenant')->create([
            'first_name' => 'Pending',
            'last_name' => 'User',
            'email' => 'pending@test.local',
            'password' => Hash::make('Password@123'),
            'tenant_id' => $this->tenantA,
            'email_verified_at' => now(),
            'status' => 1,
        ]);

        // Warehouses across stores and tenants
        $this->whA1Main = Warehouse::withoutGlobalScope('tenant')->create([
            'tenant_id' => $this->tenantA,
            'store_id' => $this->storeA1->id,
            'name' => 'A1 Main Warehouse',
            'phone' => '111111',
            'country' => 'BD',
            'city' => 'Dhaka',
            'status' => true,
        ]);
        $this->whA1Branch = Warehouse::withoutGlobalScope('tenant')->create([
            'tenant_id' => $this->tenantA,
            'store_id' => $this->storeA1->id,
            'name' => 'A1 Branch Warehouse',
            'phone' => '222222',
            'country' => 'BD',
            'city' => 'Dhaka',
            'status' => true,
        ]);
        $this->whA2Main = Warehouse::withoutGlobalScope('tenant')->create([
            'tenant_id' => $tenantA2,
            'store_id' => $this->storeA2->id,
            'name' => 'A2 Main Warehouse',
            'phone' => '333333',
            'country' => 'BD',
            'city' => 'Chittagong',
            'status' => true,
        ]);
        $this->whB1Main = Warehouse::withoutGlobalScope('tenant')->create([
            'tenant_id' => $this->tenantB,
            'store_id' => $this->storeB1->id,
            'name' => 'B1 Main Warehouse',
            'phone' => '444444',
            'country' => 'BD',
            'city' => 'Sylhet',
            'status' => true,
        ]);

        $this->customerA = Customer::withoutGlobalScope('tenant')->create([
            'tenant_id' => $this->tenantA,
            'name' => 'Customer Alpha',
            'email' => 'cust@test.local',
        ]);
        $cat = ProductCategory::withoutGlobalScope('tenant')->create([
            'tenant_id' => $this->tenantA,
            'name' => 'Beverages',
        ]);
        $this->productA = Product::withoutGlobalScope('tenant')->create([
            'tenant_id' => $this->tenantA,
            'name' => 'Sparkling Water',
            'code' => 'SW-001',
            'product_category_id' => $cat->id,
            'product_cost' => 40,
            'product_price' => 100,
            'stock_alert' => '10',
        ]);
    }

    public function test_new_user_defaults_to_today_and_safe_defaults(): void
    {
        Sanctum::actingAs($this->ownerA);

        $today = Carbon::now(config('app.timezone', 'UTC'))->toDateString();

        $res = $this->getJson('/api/dashboard-preferences');
        $res->assertOk();

        $prefs = $res->json('data.preferences');
        $this->assertSame('today', $prefs['default_date_range']);
        $this->assertFalse($prefs['remember_last_date_range']);
        $this->assertSame('all', $prefs['default_warehouse_id']);
        $this->assertFalse($prefs['remember_last_warehouse']);
        $this->assertSame(0, $prefs['auto_refresh_interval']);
        $this->assertFalse($prefs['compare_previous_period']);
        $this->assertSame('comfortable', $prefs['layout_density']);
        $this->assertTrue($prefs['visible_widgets']['kpi_cards']);
        $this->assertTrue($prefs['visible_widgets']['profitability_chart']);
        $this->assertSame($today, $prefs['effective_date_range']['start_date']);
        $this->assertSame($today, $prefs['effective_date_range']['end_date']);
        $this->assertSame('today', $prefs['effective_date_range']['preset']);

        // Authorized warehouses strictly belong to Store A1
        $whIds = collect($res->json('data.authorized_warehouses'))->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$this->whA1Main->id, $this->whA1Branch->id], $whIds);
        $this->assertNotContains($this->whA2Main->id, $whIds);
        $this->assertNotContains($this->whB1Main->id, $whIds);
    }

    public function test_date_range_presets_and_timezone_boundaries(): void
    {
        Sanctum::actingAs($this->ownerA);

        // Pin travel time to 2026-12-23 20:30:00 UTC -> 2026-12-24 02:30:00 in Asia/Dhaka (+06:00)
        Carbon::setTestNow(Carbon::create(2026, 12, 23, 20, 30, 0, 'UTC'));
        config(['app.timezone' => 'Asia/Dhaka']);

        try {
            $resToday = $this->getJson('/api/dashboard-preferences');
            $resToday->assertOk();
            $this->assertSame('Asia/Dhaka', $resToday->json('data.timezone'));
            $this->assertSame('2026-12-24', $resToday->json('data.server_today'));
            $this->assertSame('2026-12-24', $resToday->json('data.preferences.effective_date_range.start_date'));

            $expectedPresets = [
                'today' => ['2026-12-24', '2026-12-24'],
                'yesterday' => ['2026-12-23', '2026-12-23'],
                'this_week' => ['2026-12-20', '2026-12-24'],
                'last_week' => ['2026-12-13', '2026-12-19'],
                'this_month' => ['2026-12-01', '2026-12-24'],
                'last_month' => ['2026-11-01', '2026-11-30'],
                'this_year' => ['2026-01-01', '2026-12-24'],
            ];

            foreach ($expectedPresets as $preset => [$expStart, $expEnd]) {
                $put = $this->putJson('/api/dashboard-preferences', [
                    'default_date_range' => $preset,
                ]);
                $put->assertOk();
                $this->assertSame($preset, $put->json('data.preferences.default_date_range'));
                $this->assertSame($expStart, $put->json('data.preferences.effective_date_range.start_date'), "Failed start for {$preset}");
                $this->assertSame($expEnd, $put->json('data.preferences.effective_date_range.end_date'), "Failed end for {$preset}");
            }
        } finally {
            Carbon::setTestNow();
            config(['app.timezone' => 'UTC']);
        }
    }

    public function test_remember_last_selection_persistence_and_cross_user_isolation(): void
    {
        Sanctum::actingAs($this->ownerA);

        $this->putJson('/api/dashboard-preferences', [
            'default_date_range' => 'today',
            'remember_last_date_range' => true,
            'default_warehouse_id' => $this->whA1Main->id,
            'remember_last_warehouse' => true,
            'auto_refresh_interval' => 60,
            'compare_previous_period' => true,
            'layout_density' => 'compact',
            'visible_widgets' => [
                'kpi_cards' => true,
                'category_shortcuts' => false,
                'profitability_chart' => true,
                'sales_chart' => true,
                'top_selling_products' => true,
                'recent_sales' => false,
                'stock_alerts' => false,
            ],
        ])->assertOk();

        // Remember custom date range & branch warehouse
        $this->patchJson('/api/dashboard-preferences/session-state', [
            'preset' => 'custom',
            'start_date' => '2026-12-10',
            'end_date' => '2026-12-15',
            'warehouse_id' => $this->whA1Branch->id,
        ])->assertOk();

        // Reloading returns remembered range & remembered warehouse for Owner A
        $reloadA = $this->getJson('/api/dashboard-preferences');
        $reloadA->assertOk();
        $prefsA = $reloadA->json('data.preferences');
        $this->assertSame('2026-12-10', $prefsA['effective_date_range']['start_date']);
        $this->assertSame('2026-12-15', $prefsA['effective_date_range']['end_date']);
        $this->assertSame('remembered', $prefsA['effective_date_range']['source']);
        $this->assertSame($this->whA1Branch->id, $prefsA['effective_warehouse_id']);
        $this->assertSame(60, $prefsA['auto_refresh_interval']);
        $this->assertSame('compact', $prefsA['layout_density']);
        $this->assertFalse($prefsA['visible_widgets']['category_shortcuts']);

        // Owner B & Manager A remain completely unaffected by Owner A's preferences
        Sanctum::actingAs($this->ownerB);
        $resB = $this->getJson('/api/dashboard-preferences');
        $resB->assertOk();
        $this->assertSame('today', $resB->json('data.preferences.default_date_range'));
        $this->assertSame('all', $resB->json('data.preferences.effective_warehouse_id'));
        $this->assertSame(0, $resB->json('data.preferences.auto_refresh_interval'));
        $this->assertSame('comfortable', $resB->json('data.preferences.layout_density'));
    }

    public function test_reset_only_resets_owning_user_and_preserves_store_customization(): void
    {
        StoreDashboardSetting::create([
            'store_id' => $this->storeA1->id,
            'tenant_id' => $this->tenantA,
            'banner_title' => 'Store A1 Custom Banner',
        ]);
        $cat = ProductCategory::withoutGlobalScope('tenant')->first();
        StoreDashboardCategory::create([
            'store_id' => $this->storeA1->id,
            'tenant_id' => $this->tenantA,
            'product_category_id' => $cat->id,
            'display_title' => 'Shortcut 1',
        ]);

        // Set preferences for Manager A and Owner A
        Sanctum::actingAs($this->managerA);
        $this->putJson('/api/dashboard-preferences', [
            'default_date_range' => 'this_year',
            'auto_refresh_interval' => 300,
        ])->assertOk();

        Sanctum::actingAs($this->ownerA);
        $this->putJson('/api/dashboard-preferences', [
            'default_date_range' => 'last_month',
            'layout_density' => 'compact',
            'auto_refresh_interval' => 30,
        ])->assertOk();

        // Owner A resets
        $reset = $this->postJson('/api/dashboard-preferences/reset');
        $reset->assertOk();
        $this->assertSame('today', $reset->json('data.preferences.default_date_range'));
        $this->assertSame('comfortable', $reset->json('data.preferences.layout_density'));
        $this->assertSame(0, $reset->json('data.preferences.auto_refresh_interval'));

        // Manager A's preferences are untouched
        Sanctum::actingAs($this->managerA);
        $resMgr = $this->getJson('/api/dashboard-preferences');
        $resMgr->assertOk();
        $this->assertSame('this_year', $resMgr->json('data.preferences.default_date_range'));
        $this->assertSame(300, $resMgr->json('data.preferences.auto_refresh_interval'));

        // Store customization untouched
        $this->assertDatabaseHas('store_dashboard_settings', [
            'store_id' => $this->storeA1->id,
            'banner_title' => 'Store A1 Custom Banner',
        ]);
        $this->assertDatabaseHas('store_dashboard_categories', [
            'store_id' => $this->storeA1->id,
            'display_title' => 'Shortcut 1',
        ]);
    }

    public function test_cross_store_and_cross_tenant_warehouse_authorization(): void
    {
        Sanctum::actingAs($this->ownerA);

        // Cannot save Warehouse from Tenant B
        $this->putJson('/api/dashboard-preferences', [
            'default_warehouse_id' => $this->whB1Main->id,
        ])->assertStatus(403);

        // Cannot save Warehouse from Store A2 while Store A1 is active
        $this->putJson('/api/dashboard-preferences', [
            'default_warehouse_id' => $this->whA2Main->id,
        ])->assertStatus(403);

        // Save valid Warehouse on Store A1
        $this->putJson('/api/dashboard-preferences', [
            'default_warehouse_id' => $this->whA1Branch->id,
        ])->assertOk();

        // Switch Owner A's active store to Store A2
        $this->ownerA->update(['tenant_id' => $this->storeA2->tenant_id]);
        $resA2 = $this->getJson('/api/dashboard-preferences');
        $resA2->assertOk();
        // Store A1's warehouse must NOT leak into Store A2
        $this->assertSame('all', $resA2->json('data.preferences.effective_warehouse_id'));
        $whIdsA2 = collect($resA2->json('data.authorized_warehouses'))->pluck('id')->all();
        $this->assertSame([$this->whA2Main->id], $whIdsA2);

        // Set Store A2's warehouse, then switch back to Store A1 -> remembers Store A1's warehouse separately
        $this->putJson('/api/dashboard-preferences', [
            'default_warehouse_id' => $this->whA2Main->id,
        ])->assertOk();

        $this->ownerA->update(['tenant_id' => $this->storeA1->tenant_id]);
        $resA1Again = $this->getJson('/api/dashboard-preferences');
        $resA1Again->assertOk();
        $this->assertSame($this->whA1Branch->id, $resA1Again->json('data.preferences.effective_warehouse_id'));
    }

    public function test_rbac_enforcement_for_manager_cashier_and_pending_role(): void
    {
        // Pending role user blocked by active_role middleware
        Sanctum::actingAs($this->noRoleUser);
        $this->getJson('/api/dashboard-preferences')->assertStatus(403);

        // Manager without manage_setting CAN manage their own personal dashboard preferences
        Sanctum::actingAs($this->managerA);
        $mgrRes = $this->getJson('/api/dashboard-preferences');
        $mgrRes->assertOk();
        $this->assertTrue($mgrRes->json('data.capabilities.can_view_profit'));
        $this->putJson('/api/dashboard-preferences', ['default_date_range' => 'this_week'])->assertOk();

        // Cashier CAN manage personal preferences, CANNOT access profit metrics or store customization writes
        Sanctum::actingAs($this->cashierA);
        $cashRes = $this->getJson('/api/dashboard-preferences');
        $cashRes->assertOk();
        $this->assertFalse($cashRes->json('data.capabilities.can_view_profit'));
        $this->assertFalse($cashRes->json('data.capabilities.can_manage_store_customization'));

        // Even if Cashier sets visible_widgets.profitability_chart = true, profit endpoints & KPI comparison remain forbidden/hidden
        $this->putJson('/api/dashboard-preferences', [
            'visible_widgets' => ['profitability_chart' => true],
        ])->assertOk();

        $this->getJson('/api/dashboard-profitability-chart?start_date=2026-12-01&end_date=2026-12-23')
            ->assertStatus(403);

        $today = Carbon::now('UTC')->toDateString();
        $kpiCashier = $this->getJson("/api/all-sales-purchases-count?start_date={$today}&end_date={$today}&compare=1");
        $kpiCashier->assertOk();
        $this->assertArrayNotHasKey('all_gross_profit', $kpiCashier->json('data'));
        $this->assertArrayNotHasKey('all_net_profit', $kpiCashier->json('data'));
        $this->assertArrayNotHasKey('gross_profit', $kpiCashier->json('data.comparison.metrics'));
        $this->assertArrayNotHasKey('net_profit', $kpiCashier->json('data.comparison.metrics'));

        // Cashier cannot modify Store Dashboard Customization
        $this->postJson('/api/dashboard-customization/banner', [
            'store_id' => $this->storeA1->id,
            'banner_title' => 'Hijacked',
        ])->assertStatus(403);
    }

    public function test_dashboard_metrics_comparison_and_synchronized_widget_filters(): void
    {
        Carbon::setTestNow(Carbon::create(2026, 12, 23, 12, 0, 0, 'UTC'));
        try {
            // Yesterday (2026-12-22): 1 sale in Main WH = 200 (cost 80)
            $saleYesterdayId = DB::table('sales')->insertGetId([
                'tenant_id' => $this->tenantA,
                'date' => '2026-12-22',
                'customer_id' => $this->customerA->id,
                'warehouse_id' => $this->whA1Main->id,
                'user_id' => $this->ownerA->id,
                'grand_total' => 200,
                'paid_amount' => 200,
                'received_amount' => 200,
                'payment_status' => 1,
                'status' => 1,
                'reference_code' => 'SL-YEST',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('sale_items')->insert([
                'sale_id' => $saleYesterdayId,
                'product_id' => $this->productA->id,
                'product_price' => 100,
                'product_cost' => 40,
                'net_unit_price' => 100,
                'quantity' => 2,
                'sub_total' => 200,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            // Today (2026-12-23): 1 sale in Main WH = 500, 1 sale in Branch WH = 300
            $saleTodayMainId = DB::table('sales')->insertGetId([
                'tenant_id' => $this->tenantA,
                'date' => '2026-12-23',
                'customer_id' => $this->customerA->id,
                'warehouse_id' => $this->whA1Main->id,
                'user_id' => $this->ownerA->id,
                'grand_total' => 500,
                'paid_amount' => 500,
                'received_amount' => 500,
                'payment_status' => 1,
                'status' => 1,
                'reference_code' => 'SL-TODAY-MAIN',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('sale_items')->insert([
                'sale_id' => $saleTodayMainId,
                'product_id' => $this->productA->id,
                'product_price' => 100,
                'product_cost' => 40,
                'net_unit_price' => 100,
                'quantity' => 5,
                'sub_total' => 500,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $saleTodayBranchId = DB::table('sales')->insertGetId([
                'tenant_id' => $this->tenantA,
                'date' => '2026-12-23',
                'customer_id' => $this->customerA->id,
                'warehouse_id' => $this->whA1Branch->id,
                'user_id' => $this->ownerA->id,
                'grand_total' => 300,
                'paid_amount' => 300,
                'received_amount' => 300,
                'payment_status' => 1,
                'status' => 1,
                'reference_code' => 'SL-TODAY-BRANCH',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('sale_items')->insert([
                'sale_id' => $saleTodayBranchId,
                'product_id' => $this->productA->id,
                'product_price' => 100,
                'product_cost' => 40,
                'net_unit_price' => 100,
                'quantity' => 3,
                'sub_total' => 300,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            \App\Services\ProfitCalculationService::invalidateCacheForTenant($this->tenantA);

            // Low-stock alerts in Main vs Branch
            ManageStock::withoutGlobalScope('tenant')->create([
                'tenant_id' => $this->tenantA,
                'warehouse_id' => $this->whA1Main->id,
                'product_id' => $this->productA->id,
                'quantity' => 2,
                'alert' => true,
            ]);
            ManageStock::withoutGlobalScope('tenant')->create([
                'tenant_id' => $this->tenantA,
                'warehouse_id' => $this->whA1Branch->id,
                'product_id' => $this->productA->id,
                'quantity' => 1,
                'alert' => true,
            ]);

            Sanctum::actingAs($this->ownerA);

            // Today + Main WH + Compare=1
            $kpi = $this->getJson("/api/all-sales-purchases-count?start_date=2026-12-23&end_date=2026-12-23&warehouse_id={$this->whA1Main->id}&compare=1");
            $kpi->assertOk();
            $this->assertEquals(500.0, (float) $kpi->json('data.all_sales_count'));
            $this->assertEquals(300.0, (float) $kpi->json('data.all_gross_profit'));
            $this->assertSame('2026-12-22', $kpi->json('data.comparison.previous_start_date'));
            $this->assertSame('2026-12-22', $kpi->json('data.comparison.previous_end_date'));
            $this->assertEquals(200.0, (float) $kpi->json('data.comparison.metrics.sales'));
            $this->assertEquals(120.0, (float) $kpi->json('data.comparison.metrics.gross_profit'));

            // Recent sales filtered to Main WH + Today
            $recent = $this->getJson("/api/recent-sales?start_date=2026-12-23&end_date=2026-12-23&warehouse_id={$this->whA1Main->id}");
            $recent->assertOk();
            $recentRefs = collect($recent->json('data'))->pluck('attributes.reference_code')->all();
            $this->assertSame(['SL-TODAY-MAIN'], $recentRefs);

            // Top selling products filtered to Branch WH + Today
            $topSelling = $this->getJson("/api/top-selling-products?start_date=2026-12-23&end_date=2026-12-23&warehouse_id={$this->whA1Branch->id}");
            $topSelling->assertOk();
            $this->assertEquals(3.0, (float) $topSelling->json('data.0.total_quantity'));

            // Stock alerts filtered to Main WH
            $alerts = $this->getJson("/api/stock-alerts?warehouse_id={$this->whA1Main->id}");
            $alerts->assertOk();
            $this->assertCount(1, $alerts->json('data'));
            $this->assertSame($this->whA1Main->id, (int) $alerts->json('data.0.stock.warehouse_id'));

            // Week sale purchases filtered to Branch WH
            $weekChart = $this->getJson("/api/week-selling-purchases?start_date=2026-12-23&end_date=2026-12-23&warehouse_id={$this->whA1Branch->id}");
            $weekChart->assertOk();
            $this->assertCount(7, $weekChart->json('data.dates'));
            $this->assertSame('2026-12-23', $weekChart->json('data.dates.6'));
            $this->assertEquals(300.0, (float) $weekChart->json('data.sales.6'));

            DB::table('purchases')->insert([
                [
                    'tenant_id' => $this->tenantA,
                    'date' => '2026-12-23',
                    'warehouse_id' => $this->whA1Main->id,
                    'grand_total' => 600,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
                [
                    'tenant_id' => $this->tenantA,
                    'date' => '2026-12-23',
                    'warehouse_id' => $this->whA1Branch->id,
                    'grand_total' => 400,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            ]);
            DB::table('purchases_return')->insert([
                [
                    'tenant_id' => $this->tenantA,
                    'date' => '2026-12-23',
                    'warehouse_id' => $this->whA1Main->id,
                    'grand_total' => 50,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
                [
                    'tenant_id' => $this->tenantA,
                    'date' => '2026-12-23',
                    'warehouse_id' => $this->whA1Branch->id,
                    'grand_total' => 25,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            ]);
            DB::table('sales_return')->insert([
                [
                    'tenant_id' => $this->tenantA,
                    'date' => '2026-12-23',
                    'sale_id' => $saleTodayMainId,
                    'customer_id' => $this->customerA->id,
                    'warehouse_id' => $this->whA1Main->id,
                    'grand_total' => 20,
                    'status' => 1,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
                [
                    'tenant_id' => $this->tenantA,
                    'date' => '2026-12-23',
                    'sale_id' => $saleTodayBranchId,
                    'customer_id' => $this->customerA->id,
                    'warehouse_id' => $this->whA1Branch->id,
                    'grand_total' => 10,
                    'status' => 1,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            ]);
            DB::table('expenses')->insert([
                [
                    'tenant_id' => $this->tenantA,
                    'date' => '2026-12-23',
                    'warehouse_id' => $this->whA1Main->id,
                    'amount' => 10,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
                [
                    'tenant_id' => $this->tenantA,
                    'date' => '2026-12-23',
                    'warehouse_id' => $this->whA1Branch->id,
                    'amount' => 5,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            ]);
            \App\Services\ProfitCalculationService::invalidateCacheForTenant($this->tenantA);

            // "All" is resolved server-side to both warehouses in the authorized store.
            $dateFilter = 'start_date=2026-12-23&end_date=2026-12-23';
            $allFilter = $dateFilter . '&warehouse_id=all';
            $allKpi = $this->getJson("/api/all-sales-purchases-count?{$allFilter}")->assertOk();
            $this->assertEquals(800.0, (float) $allKpi->json('data.all_sales_count'));
            $this->assertEquals(925.0, (float) $allKpi->json('data.all_purchases_count'));
            $this->assertEquals(30.0, (float) $allKpi->json('data.all_sale_return_count'));
            $this->assertEquals(15.0, (float) $allKpi->json('data.all_expense_count'));
            $todayKpi = $this->getJson("/api/today-sales-purchases-count?{$allFilter}")->assertOk();
            $this->assertEquals(800.0, (float) $todayKpi->json('data.today_sales'));

            $allProfitability = $this->getJson("/api/dashboard-profitability-chart?{$allFilter}&group_by=daily")->assertOk();
            $this->assertEquals(800.0, (float) $allProfitability->json('data.totals.sales'));

            $allRecent = $this->getJson("/api/recent-sales?{$allFilter}")->assertOk();
            $allRecentRefs = collect($allRecent->json('data'))->pluck('attributes.reference_code')->all();
            $this->assertEqualsCanonicalizing(['SL-TODAY-MAIN', 'SL-TODAY-BRANCH'], $allRecentRefs);

            $allTopSelling = $this->getJson("/api/top-selling-products?{$allFilter}")->assertOk();
            $this->assertEquals(8.0, (float) $allTopSelling->json('data.0.total_quantity'));

            $allAlerts = $this->getJson('/api/stock-alerts?warehouse_id=all')->assertOk();
            $this->assertCount(2, $allAlerts->json('data'));

            $allWeekChart = $this->getJson("/api/week-selling-purchases?{$allFilter}")->assertOk();
            $this->assertEquals(800.0, (float) $allWeekChart->json('data.sales.6'));

            $unauthorizedWarehouse = $this->getJson(
                "/api/all-sales-purchases-count?{$dateFilter}&warehouse_id={$this->whA2Main->id}"
            );
            $unauthorizedWarehouse->assertForbidden();
        } finally {
            Carbon::setTestNow();
        }
    }
}
