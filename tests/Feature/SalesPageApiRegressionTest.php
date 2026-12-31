<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\MultiTenant;
use App\Models\PaymentMethod;
use App\Models\Plan;
use App\Models\Role;
use App\Models\Sale;
use App\Models\Store;
use App\Models\Subscription;
use App\Models\User;
use App\Models\UserStore;
use App\Models\Warehouse;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class SalesPageApiRegressionTest extends TestCase
{
    private User $superAdmin;
    private User $adminA;
    private User $storeRestrictedUser;
    private User $multiWarehouseUser;
    private User $noWarehouseUser;
    private Store $storeA1;
    private Store $storeA2;
    private Warehouse $whA1;
    private Warehouse $whA2;
    private Warehouse $whA3;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildSchema();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->seedFixtures();
    }

    private function buildSchema(): void
    {
        Schema::dropAllTables();

        Schema::create('tenants', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->unsignedBigInteger('store_id')->nullable();
            $table->text('data')->nullable();
            $table->timestamps();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('store_id')->nullable();
            $table->string('first_name')->default('Test');
            $table->string('last_name')->default('User');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('language')->default('en');
            $table->timestamp('email_verified_at')->nullable();
            $table->tinyInteger('status')->default(1);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->string('display_name')->nullable();
            $table->string('guard_name')->default('web');
            $table->boolean('is_active')->default(true);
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
        });

        Schema::create('model_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
        });

        Schema::create('role_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
        });

        Schema::create('currencies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code');
            $table->string('symbol');
            $table->timestamps();
        });

        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->decimal('price', 10, 2)->default(0);
            $table->integer('frequency')->default(1);
            $table->integer('trial_days')->default(0);
            $table->unsignedBigInteger('currency_id')->default(1);
            $table->boolean('assign_while_register')->default(0);
            $table->boolean('is_active')->default(1);
            $table->timestamps();
        });

        Schema::create('plan_features', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('plan_id');
            $table->boolean('pos_management')->default(1);
            $table->boolean('reports')->default(1);
            $table->timestamps();
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('plan_id');
            $table->integer('status')->default(1);
            $table->dateTime('start_date')->nullable();
            $table->dateTime('end_date')->nullable();
            $table->dateTime('trial_ends_at')->nullable();
            $table->decimal('plan_amount', 10, 2)->default(0);
            $table->decimal('payable_amount', 10, 2)->default(0);
            $table->integer('payment_type')->default(1);
            $table->text('data')->nullable();
            $table->timestamps();
        });

        Schema::create('stores', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('name');
            $table->string('display_name')->nullable();
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->string('bin_vat_number')->nullable();
            $table->boolean('status')->default(1);
            $table->timestamps();
        });

        Schema::create('user_stores', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('store_id');
            $table->timestamps();
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('key');
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::create('sadmin_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key');
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id');
            $table->unsignedBigInteger('store_id')->nullable();
            $table->string('name');
            $table->boolean('status')->default(1);
            $table->boolean('pos_enabled')->default(1);
            $table->timestamps();
        });

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id');
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('payment_methods', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->string('drawer_impact_type')->nullable();
            $table->boolean('status')->default(1);
            $table->timestamps();
        });

        Schema::create('taxes', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->string('number')->nullable();
            $table->boolean('status')->default(1);
            $table->timestamps();
        });

        Schema::create('countries', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id');
            $table->date('date');
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('warehouse_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('reference_code')->nullable();
            $table->double('discount', 15, 2)->default(0);
            $table->double('tax_amount', 15, 2)->default(0);
            $table->double('shipping', 15, 2)->default(0);
            $table->double('grand_total', 15, 2)->default(0);
            $table->double('paid_amount', 15, 2)->default(0);
            $table->double('received_amount', 15, 2)->default(0);
            $table->integer('payment_type')->default(1);
            $table->integer('payment_status')->default(1);
            $table->integer('status')->default(1);
            $table->string('lifecycle_state')->default('posted');
            $table->timestamps();
        });

        Schema::create('sales_payments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('sale_id');
            $table->date('payment_date')->nullable();
            $table->integer('payment_type')->default(1);
            $table->double('amount', 15, 2)->default(0);
            $table->double('received_amount', 15, 2)->nullable();
            $table->double('tendered_amount', 15, 2)->nullable();
            $table->double('change_amount', 15, 2)->nullable();
            $table->string('reference')->nullable();
            $table->unsignedBigInteger('shift_id')->nullable();
            $table->string('lifecycle_state')->default('posted');
            $table->string('entry_type')->default('payment');
            $table->timestamps();
        });

        Schema::create('sale_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('sale_id');
            $table->unsignedBigInteger('product_id');
            $table->double('quantity', 15, 2)->default(0);
            $table->double('sub_total', 15, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('pos_register', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('user_id');
            $table->double('cash_in_hand')->default(0);
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
        });
    }

    private function seedFixtures(): void
    {
        $currencyId = DB::table('currencies')->insertGetId([
            'name' => 'BDT',
            'code' => 'BDT',
            'symbol' => '৳',
        ]);

        $plan = Plan::create([
            'name' => 'Pro',
            'price' => 50,
            'frequency' => 1,
            'trial_days' => 0,
            'currency_id' => $currencyId,
            'is_active' => 1,
        ]);
        DB::table('plan_features')->insert([
            'plan_id' => $plan->id,
            'pos_management' => 1,
            'reports' => 1,
        ]);

        foreach (['view_sale', 'create_sale', 'edit_sale', 'delete_sale', 'manage_sale'] as $perm) {
            Permission::findOrCreate($perm, 'web');
        }

        $sadminRole = Role::create(['name' => Role::SUPER_ADMIN, 'display_name' => 'Super Admin', 'guard_name' => 'web']);
        $this->superAdmin = User::create([
            'tenant_id' => null,
            'email' => 'sadmin@salesreg.test',
            'password' => Hash::make('Secret@123'),
            'email_verified_at' => now(),
            'status' => 1,
        ]);
        $this->superAdmin->assignRole($sadminRole);

        MultiTenant::create(['id' => 'tenant-sales']);

        $adminRole = Role::create(['name' => Role::ADMIN, 'display_name' => 'Admin', 'guard_name' => 'web']);
        $adminRole->givePermissionTo(['view_sale', 'create_sale', 'edit_sale', 'delete_sale', 'manage_sale']);

        $this->adminA = User::create([
            'tenant_id' => 'tenant-sales',
            'email' => 'admin@salesreg.test',
            'password' => Hash::make('Secret@123'),
            'email_verified_at' => now(),
            'status' => 1,
        ]);
        $this->adminA->assignRole($adminRole);

        $this->storeA1 = Store::create([
            'tenant_id' => 'tenant-sales',
            'user_id' => $this->adminA->id,
            'name' => 'Store One',
            'status' => 1,
        ]);
        $this->storeA2 = Store::create([
            'tenant_id' => 'tenant-sales',
            'user_id' => $this->adminA->id,
            'name' => 'Store Two',
            'status' => 1,
        ]);

        Subscription::withoutGlobalScopes()->create([
            'tenant_id' => 'tenant-sales',
            'user_id' => $this->adminA->id,
            'plan_id' => $plan->id,
            'status' => Subscription::ACTIVE,
            'start_date' => now()->subDays(5),
            'end_date' => now()->addDays(25),
        ]);

        $salesRole = Role::create([
            'tenant_id' => 'tenant-sales',
            'name' => 'cashier_salesreg',
            'display_name' => 'Cashier',
            'guard_name' => 'web',
        ]);
        $salesRole->givePermissionTo(['view_sale']);

        $this->storeRestrictedUser = User::create([
            'tenant_id' => 'tenant-sales',
            'store_id' => $this->storeA1->id,
            'email' => 'store1@salesreg.test',
            'password' => Hash::make('Secret@123'),
            'email_verified_at' => now(),
            'status' => 1,
        ]);
        $this->storeRestrictedUser->assignRole($salesRole);
        UserStore::create(['user_id' => $this->storeRestrictedUser->id, 'store_id' => $this->storeA1->id]);

        $this->multiWarehouseUser = User::create([
            'tenant_id' => 'tenant-sales',
            'store_id' => $this->storeA1->id,
            'email' => 'multi@salesreg.test',
            'password' => Hash::make('Secret@123'),
            'email_verified_at' => now(),
            'status' => 1,
        ]);
        $this->multiWarehouseUser->assignRole($salesRole);
        UserStore::create(['user_id' => $this->multiWarehouseUser->id, 'store_id' => $this->storeA1->id]);
        UserStore::create(['user_id' => $this->multiWarehouseUser->id, 'store_id' => $this->storeA2->id]);

        $this->noWarehouseUser = User::create([
            'tenant_id' => 'tenant-sales',
            'store_id' => null,
            'email' => 'nowh@salesreg.test',
            'password' => Hash::make('Secret@123'),
            'email_verified_at' => now(),
            'status' => 1,
        ]);
        $this->noWarehouseUser->assignRole($salesRole);

        $this->whA1 = Warehouse::withoutGlobalScopes()->create(['tenant_id' => 'tenant-sales', 'store_id' => $this->storeA1->id, 'name' => 'WH-One-A']);
        $this->whA2 = Warehouse::withoutGlobalScopes()->create(['tenant_id' => 'tenant-sales', 'store_id' => $this->storeA1->id, 'name' => 'WH-One-B']);
        $this->whA3 = Warehouse::withoutGlobalScopes()->create(['tenant_id' => 'tenant-sales', 'store_id' => $this->storeA2->id, 'name' => 'WH-Two-A']);

        $customer = Customer::withoutGlobalScopes()->create(['tenant_id' => 'tenant-sales', 'name' => 'Walk-in']);
        PaymentMethod::withoutGlobalScopes()->create(['tenant_id' => 'tenant-sales', 'name' => 'Cash', 'status' => 1]);
        DB::table('settings')->insert([
            ['tenant_id' => 'tenant-sales', 'key' => 'currency', 'value' => (string) $currencyId],
            ['tenant_id' => 'tenant-sales', 'key' => 'date_format', 'value' => 'y-m-d'],
        ]);

        Sale::withoutGlobalScopes()->create([
            'tenant_id' => 'tenant-sales',
            'date' => '2026-12-20',
            'customer_id' => $customer->id,
            'warehouse_id' => $this->whA1->id,
            'user_id' => $this->adminA->id,
            'reference_code' => 'SA-S1-WH1',
            'grand_total' => 100,
            'paid_amount' => 100,
            'status' => Sale::COMPLETED,
            'payment_status' => Sale::PAID,
        ]);
        Sale::withoutGlobalScopes()->create([
            'tenant_id' => 'tenant-sales',
            'date' => '2026-12-25',
            'customer_id' => $customer->id,
            'warehouse_id' => $this->whA2->id,
            'user_id' => $this->adminA->id,
            'reference_code' => 'SA-S1-WH2',
            'grand_total' => 200,
            'paid_amount' => 200,
            'status' => Sale::COMPLETED,
            'payment_status' => Sale::PAID,
        ]);
        Sale::withoutGlobalScopes()->create([
            'tenant_id' => 'tenant-sales',
            'date' => '2026-12-26',
            'customer_id' => $customer->id,
            'warehouse_id' => $this->whA3->id,
            'user_id' => $this->adminA->id,
            'reference_code' => 'SA-S2-WH3',
            'grand_total' => 300,
            'paid_amount' => 300,
            'status' => Sale::COMPLETED,
            'payment_status' => Sale::PAID,
        ]);
    }

    public function test_sales_page_initialization_endpoints_succeed_for_authorized_user(): void
    {
        $this->actingAs($this->storeRestrictedUser, 'sanctum');

        $this->getJson('/api/config')->assertOk()->assertJsonPath('data.has_role', true);
        $this->getJson('/api/front-setting')->assertOk();
        $this->getJson('/api/settings')->assertOk();
        $this->getJson('/api/payment-methods?page[size]=0')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/taxes?page[size]=0')->assertOk()->assertJsonStructure(['data', 'meta']);
        $this->getJson('/api/sales?sort=-created_at&page[size]=10&page[number]=1')->assertOk();
    }

    public function test_store_restricted_user_with_multiple_authorized_warehouses_and_single_warehouse_filter(): void
    {
        $this->actingAs($this->storeRestrictedUser, 'sanctum');

        $res = $this->getJson('/api/sales')->assertOk();
        $refs = collect($res->json('data'))->pluck('attributes.reference_code')->all();
        $this->assertEqualsCanonicalizing(['SA-S1-WH1', 'SA-S1-WH2'], $refs);
        $this->assertNotContains('SA-S2-WH3', $refs);

        $singleWh = $this->getJson('/api/sales?warehouse_id=' . $this->whA1->id)->assertOk();
        $singleRefs = collect($singleWh->json('data'))->pluck('attributes.reference_code')->all();
        $this->assertSame(['SA-S1-WH1'], $singleRefs);

        $this->getJson('/api/sales?warehouse_id=' . $this->whA3->id)->assertStatus(403);
    }

    public function test_multi_store_authorized_user_sees_all_authorized_warehouses(): void
    {
        $this->actingAs($this->multiWarehouseUser, 'sanctum');

        $res = $this->getJson('/api/sales')->assertOk();
        $refs = collect($res->json('data'))->pluck('attributes.reference_code')->all();
        $this->assertEqualsCanonicalizing(['SA-S1-WH1', 'SA-S1-WH2', 'SA-S2-WH3'], $refs);
    }

    public function test_user_with_no_warehouse_access_receives_empty_sales_collection(): void
    {
        $this->actingAs($this->noWarehouseUser, 'sanctum');

        $res = $this->getJson('/api/sales')->assertOk();
        $this->assertSame([], $res->json('data'));
        $this->assertSame(0, (int) $res->json('meta.total'));
    }

    public function test_super_admin_can_fetch_config_and_receives_clean_403_on_tenant_sales_endpoint(): void
    {
        $this->actingAs($this->superAdmin, 'sanctum');

        $this->getJson('/api/config')->assertOk()->assertJsonPath('data.is_super_admin', true);
        $this->getJson('/api/sales')->assertStatus(403);
    }

    public function test_pagination_and_date_filtering_on_sales_api(): void
    {
        $this->actingAs($this->adminA, 'sanctum');

        $page1 = $this->getJson('/api/sales?page[size]=1&page[number]=1')->assertOk();
        $this->assertCount(1, $page1->json('data'));
        $this->assertSame(3, (int) $page1->json('meta.total'));

        $page2 = $this->getJson('/api/sales?page[size]=1&page[number]=2')->assertOk();
        $this->assertCount(1, $page2->json('data'));
        $this->assertNotSame(
            $page1->json('data.0.id'),
            $page2->json('data.0.id')
        );

        $dateFiltered = $this->getJson('/api/sales?start_date=2026-12-24&end_date=2026-12-27')->assertOk();
        $refs = collect($dateFiltered->json('data'))->pluck('attributes.reference_code')->all();
        $this->assertEqualsCanonicalizing(['SA-S1-WH2', 'SA-S2-WH3'], $refs);
    }
}
