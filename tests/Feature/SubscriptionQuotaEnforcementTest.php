<?php

namespace Tests\Feature;

use App\Models\Currency;
use App\Models\Plan;
use App\Models\PlanLimit;
use App\Models\Role;
use App\Models\SaasFeature;
use App\Models\SaasModule;
use App\Models\Store;
use App\Models\Subscription;
use App\Models\TenantEntitlementOverride;
use App\Models\User;
use App\Services\Subscription\SubscriptionQuotaService;
use Carbon\Carbon;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Phase 5B — Subscription Quota Enforcement Tests
 *
 * Uses SQLite in-memory database (never touches MySQL dev database).
 */
class SubscriptionQuotaEnforcementTest extends TestCase
{
    protected User $superAdmin;
    protected User $storeAdminA;
    protected User $storeAdminB;
    protected User $cashierA;
    protected Plan $limitedPlan;
    protected SubscriptionQuotaService $quotaService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createSchemaTables();
        $this->seedInitialData();
        $this->quotaService = app(SubscriptionQuotaService::class);
    }

    protected function createSchemaTables(): void
    {
        if (!Schema::hasTable('roles')) {
            Schema::create('roles', function ($t) {
                $t->id();
                $t->string('name');
                $t->string('guard_name')->default('web');
                $t->string('display_name')->nullable();
                $t->string('tenant_id')->nullable();
                $t->timestamps();
            });
        }
        if (!Schema::hasTable('permissions')) {
            Schema::create('permissions', function ($t) {
                $t->id();
                $t->string('name');
                $t->string('guard_name')->default('web');
                $t->timestamps();
            });
        }
        if (!Schema::hasTable('role_has_permissions')) {
            Schema::create('role_has_permissions', function ($t) {
                $t->unsignedBigInteger('permission_id');
                $t->unsignedBigInteger('role_id');
            });
        }
        if (!Schema::hasTable('model_has_roles')) {
            Schema::create('model_has_roles', function ($t) {
                $t->unsignedBigInteger('role_id');
                $t->string('model_type');
                $t->unsignedBigInteger('model_id');
                $t->index(['model_id', 'model_type']);
            });
        }
        if (!Schema::hasTable('model_has_permissions')) {
            Schema::create('model_has_permissions', function ($t) {
                $t->unsignedBigInteger('permission_id');
                $t->string('model_type');
                $t->unsignedBigInteger('model_id');
                $t->index(['model_id', 'model_type']);
            });
        }
        if (!Schema::hasTable('users')) {
            Schema::create('users', function ($t) {
                $t->id();
                $t->string('first_name')->nullable();
                $t->string('last_name')->nullable();
                $t->string('email')->unique();
                $t->string('password')->nullable();
                $t->unsignedBigInteger('role_id')->nullable();
                $t->string('tenant_id')->nullable();
                $t->unsignedBigInteger('owner_id')->nullable();
                $t->integer('store_limit_override')->nullable();
                $t->boolean('status')->default(true);
                $t->timestamp('email_verified_at')->nullable();
                $t->timestamps();
            });
        }
        if (!Schema::hasTable('stores')) {
            Schema::create('stores', function ($t) {
                $t->id();
                $t->string('name');
                $t->unsignedBigInteger('user_id')->nullable();
                $t->string('tenant_id')->nullable();
                $t->boolean('status')->default(true);
                $t->timestamps();
            });
        }
        if (!Schema::hasTable('currencies')) {
            Schema::create('currencies', function ($t) {
                $t->id();
                $t->string('name');
                $t->string('code');
                $t->string('symbol');
                $t->timestamps();
            });
        }
        if (!Schema::hasTable('plans')) {
            Schema::create('plans', function ($t) {
                $t->id();
                $t->string('name');
                $t->double('price')->default(0);
                $t->integer('frequency')->default(2);
                $t->unsignedBigInteger('currency_id')->nullable();
                $t->integer('trial_days')->default(0);
                $t->integer('no_of_stores')->default(1);
                $t->boolean('assign_while_register')->default(false);
                $t->string('tier', 50)->default('standard');
                $t->boolean('is_active')->default(true);
                $t->boolean('is_public')->default(true);
                $t->timestamps();
            });
        }
        if (!Schema::hasTable('plan_limits')) {
            Schema::create('plan_limits', function ($t) {
                $t->id();
                $t->unsignedBigInteger('plan_id')->unique();
                $t->integer('max_stores')->default(1);
                $t->integer('max_products')->default(-1);
                $t->integer('max_customers')->default(-1);
                $t->integer('max_suppliers')->default(-1);
                $t->integer('max_monthly_sales')->default(-1);
                $t->integer('max_users')->default(-1);
                $t->integer('max_warehouses')->default(-1);
                $t->timestamps();
            });
        }
        if (!Schema::hasTable('subscriptions')) {
            Schema::create('subscriptions', function ($t) {
                $t->id();
                $t->unsignedBigInteger('user_id');
                $t->unsignedBigInteger('plan_id');
                $t->string('plan_name')->nullable();
                $t->dateTime('start_date')->nullable();
                $t->dateTime('end_date')->nullable();
                $t->dateTime('trial_ends_at')->nullable();
                $t->dateTime('grace_period_ends_at')->nullable();
                $t->integer('status')->default(1);
                $t->double('plan_amount')->default(0);
                $t->double('payable_amount')->default(0);
                $t->boolean('is_paid')->default(false);
                $t->integer('payment_type')->default(3);
                $t->unsignedBigInteger('offer_id')->nullable();
                $t->timestamps();
            });
        }
        foreach (['products', 'customers', 'suppliers', 'warehouses'] as $tbl) {
            if (!Schema::hasTable($tbl)) {
                Schema::create($tbl, function ($t) {
                    $t->id();
                    $t->string('name');
                    $t->string('tenant_id')->nullable();
                    $t->timestamps();
                });
            }
        }
        if (!Schema::hasTable('sales')) {
            Schema::create('sales', function ($t) {
                $t->id();
                $t->string('tenant_id')->nullable();
                $t->timestamps();
            });
        }
        if (!Schema::hasTable('tenants')) {
            Schema::create('tenants', function ($t) {
                $t->string('id')->primary();
                $t->unsignedBigInteger('store_id')->nullable();
                $t->timestamps();
            });
        }
        if (!Schema::hasTable('saas_modules')) {
            $migration = require database_path('migrations/2026_12_05_000001_create_saas_module_feature_registry_tables.php');
            $migration->up();
        }
    }

    protected function seedInitialData(): void
    {
        $superAdminRole = Role::firstOrCreate(['name' => Role::SUPER_ADMIN], ['guard_name' => 'web']);
        $adminRole      = Role::firstOrCreate(['name' => Role::ADMIN],       ['guard_name' => 'web']);
        $cashierRole    = Role::firstOrCreate(['name' => 'cashier'],         ['guard_name' => 'web']);

        $currency = Currency::firstOrCreate(['code' => 'USD'], ['name' => 'US Dollar', 'symbol' => '$']);

        $this->limitedPlan = Plan::create([
            'name'        => 'Starter Limited Plan',
            'price'       => 19.99,
            'frequency'   => Plan::MONTHLY,
            'currency_id' => $currency->id,
            'no_of_stores'=> 2,
            'tier'        => 'starter',
            'is_active'   => true,
            'is_public'   => true,
        ]);

        PlanLimit::create([
            'plan_id'           => $this->limitedPlan->id,
            'max_stores'        => 2,
            'max_products'      => 2,
            'max_customers'     => 2,
            'max_suppliers'     => 2,
            'max_warehouses'    => 2,
            'max_users'         => 2,
            'max_monthly_sales' => 2,
        ]);

        $this->superAdmin = User::create([
            'first_name'        => 'Super',
            'last_name'         => 'Admin',
            'email'             => 'superadmin@p5b.test',
            'password'          => Hash::make('Secret123'),
            'role_id'           => $superAdminRole->id,
            'status'            => true,
            'email_verified_at' => now(),
        ]);
        $this->superAdmin->roles()->attach($superAdminRole->id);

        $this->storeAdminA = User::create([
            'first_name'        => 'Owner',
            'last_name'         => 'Alpha',
            'email'             => 'alpha@p5b.test',
            'password'          => Hash::make('Secret123'),
            'role_id'           => $adminRole->id,
            'tenant_id'         => 'tenant_alpha',
            'status'            => true,
            'email_verified_at' => now(),
        ]);
        $this->storeAdminA->roles()->attach($adminRole->id);

        $this->storeAdminB = User::create([
            'first_name'        => 'Owner',
            'last_name'         => 'Beta',
            'email'             => 'beta@p5b.test',
            'password'          => Hash::make('Secret123'),
            'role_id'           => $adminRole->id,
            'tenant_id'         => 'tenant_beta',
            'status'            => true,
            'email_verified_at' => now(),
        ]);
        $this->storeAdminB->roles()->attach($adminRole->id);

        $this->cashierA = User::create([
            'first_name'        => 'Cashier',
            'last_name'         => 'Alpha',
            'email'             => 'cashier@p5b.test',
            'password'          => Hash::make('Secret123'),
            'role_id'           => $cashierRole->id,
            'tenant_id'         => 'tenant_alpha',
            'status'            => true,
            'email_verified_at' => now(),
        ]);
        $this->cashierA->roles()->attach($cashierRole->id);

        Store::create([
            'name'      => 'Alpha Store 1',
            'user_id'   => $this->storeAdminA->id,
            'tenant_id' => 'tenant_alpha',
        ]);

        Subscription::create([
            'user_id'      => $this->storeAdminA->id,
            'plan_id'      => $this->limitedPlan->id,
            'start_date'   => Carbon::now()->subDay(),
            'end_date'     => Carbon::now()->addDays(29),
            'status'       => Subscription::ACTIVE,
            'plan_amount'  => 19.99,
            'payment_type' => Subscription::TYPE_MANUAL,
        ]);
    }

    public function test_feature_flag_off_allows_creation_even_above_limit(): void
    {
        config(['subscription.enforce_quotas' => false]);

        DB::table('products')->insert([
            ['name' => 'P1', 'tenant_id' => 'tenant_alpha', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'P2', 'tenant_id' => 'tenant_alpha', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'P3', 'tenant_id' => 'tenant_alpha', 'created_at' => now(), 'updated_at' => now()],
        ]);

        // Must NOT throw when enforce_quotas is false
        $this->quotaService->assertCanCreate($this->storeAdminA, SubscriptionQuotaService::RESOURCE_PRODUCTS);
        $this->assertTrue(true);
    }

    public function test_below_exact_and_above_limit_for_all_seven_resources(): void
    {
        config(['subscription.enforce_quotas' => true]);

        // Stores: 1 used out of 2 -> allowed; insert 2nd -> at limit (2/2) -> blocked
        $this->quotaService->assertCanCreate($this->storeAdminA, SubscriptionQuotaService::RESOURCE_STORES);
        Store::create(['name' => 'Alpha Store 2', 'user_id' => $this->storeAdminA->id, 'tenant_id' => 'tenant_alpha_2']);
        $this->assertQuotaExceeded($this->storeAdminA, SubscriptionQuotaService::RESOURCE_STORES, 2, 2);

        // Users: storeAdminA + cashierA already = 2 users in tenant_alpha -> blocked at 2/2
        $this->assertQuotaExceeded($this->storeAdminA, SubscriptionQuotaService::RESOURCE_USERS, 2, 2);

        // Products, Customers, Suppliers, Warehouses: 1 used (allowed), 2 used (blocked)
        foreach ([
            SubscriptionQuotaService::RESOURCE_PRODUCTS      => 'products',
            SubscriptionQuotaService::RESOURCE_CUSTOMERS     => 'customers',
            SubscriptionQuotaService::RESOURCE_SUPPLIERS     => 'suppliers',
            SubscriptionQuotaService::RESOURCE_WAREHOUSES    => 'warehouses',
        ] as $resource => $table) {
            DB::table($table)->insert(['name' => 'Item 1', 'tenant_id' => 'tenant_alpha', 'created_at' => now(), 'updated_at' => now()]);
            $this->quotaService->assertCanCreate($this->storeAdminA, $resource);

            DB::table($table)->insert(['name' => 'Item 2', 'tenant_id' => 'tenant_alpha', 'created_at' => now(), 'updated_at' => now()]);
            $this->assertQuotaExceeded($this->storeAdminA, $resource, 2, 2);
        }

        // Monthly Sales: 1 this month (allowed), 2 this month (blocked)
        DB::table('sales')->insert(['tenant_id' => 'tenant_alpha', 'created_at' => now(), 'updated_at' => now()]);
        $this->quotaService->assertCanCreate($this->storeAdminA, SubscriptionQuotaService::RESOURCE_MONTHLY_SALES);

        DB::table('sales')->insert(['tenant_id' => 'tenant_alpha', 'created_at' => now(), 'updated_at' => now()]);
        $this->assertQuotaExceeded($this->storeAdminA, SubscriptionQuotaService::RESOURCE_MONTHLY_SALES, 2, 2);
    }

    public function test_unlimited_minus_one_and_null_plan_limits_never_block(): void
    {
        config(['subscription.enforce_quotas' => true]);

        // Plan with -1 limits
        PlanLimit::where('plan_id', $this->limitedPlan->id)->update(['max_products' => -1]);
        DB::table('products')->insert([
            ['name' => 'P1', 'tenant_id' => 'tenant_alpha', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'P2', 'tenant_id' => 'tenant_alpha', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'P3', 'tenant_id' => 'tenant_alpha', 'created_at' => now(), 'updated_at' => now()],
        ]);
        $evalMinusOne = $this->quotaService->evaluateQuota($this->storeAdminA, SubscriptionQuotaService::RESOURCE_PRODUCTS);
        $this->assertTrue($evalMinusOne['allowed']);
        $this->assertTrue($evalMinusOne['is_unlimited']);
        $this->quotaService->assertCanCreate($this->storeAdminA, SubscriptionQuotaService::RESOURCE_PRODUCTS);

        // Plan with NO plan_limits row (null)
        PlanLimit::where('plan_id', $this->limitedPlan->id)->delete();
        $evalNull = $this->quotaService->evaluateQuota($this->storeAdminA->fresh(), SubscriptionQuotaService::RESOURCE_PRODUCTS);
        $this->assertTrue($evalNull['allowed']);
        $this->assertTrue($evalNull['is_unlimited']);
        $this->quotaService->assertCanCreate($this->storeAdminA, SubscriptionQuotaService::RESOURCE_PRODUCTS);
    }

    public function test_cross_tenant_isolation_and_multistore_aggregation(): void
    {
        config(['subscription.enforce_quotas' => true]);

        // Branch 2 for Alpha
        Store::create(['name' => 'Alpha Store 2', 'user_id' => $this->storeAdminA->id, 'tenant_id' => 'tenant_alpha_2']);

        // Beta tenant products must NOT count toward Alpha
        DB::table('products')->insert([
            ['name' => 'Beta 1', 'tenant_id' => 'tenant_beta', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Beta 2', 'tenant_id' => 'tenant_beta', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Beta 3', 'tenant_id' => 'tenant_beta', 'created_at' => now(), 'updated_at' => now()],
        ]);

        // 1 in Alpha Branch 1 -> allowed (1/2)
        DB::table('products')->insert(['name' => 'Alpha 1', 'tenant_id' => 'tenant_alpha', 'created_at' => now(), 'updated_at' => now()]);
        $this->quotaService->assertCanCreate($this->storeAdminA, SubscriptionQuotaService::RESOURCE_PRODUCTS);

        // 1 in Alpha Branch 2 -> total 2/2 across Alpha stores -> blocked for both owner and cashierA
        DB::table('products')->insert(['name' => 'Alpha 2', 'tenant_id' => 'tenant_alpha_2', 'created_at' => now(), 'updated_at' => now()]);
        $this->assertQuotaExceeded($this->storeAdminA, SubscriptionQuotaService::RESOURCE_PRODUCTS, 2, 2);
        $this->assertQuotaExceeded($this->cashierA, SubscriptionQuotaService::RESOURCE_PRODUCTS, 2, 2);
    }

    public function test_monthly_sales_respects_calendar_month_boundary(): void
    {
        config(['subscription.enforce_quotas' => true]);

        $lastMonth = Carbon::now()->subMonth()->startOfMonth()->addDays(5);

        // 5 sales last month must NOT count toward this month's limit of 2
        for ($i = 0; $i < 5; $i++) {
            DB::table('sales')->insert(['tenant_id' => 'tenant_alpha', 'created_at' => $lastMonth, 'updated_at' => $lastMonth]);
        }

        $eval = $this->quotaService->evaluateQuota($this->storeAdminA, SubscriptionQuotaService::RESOURCE_MONTHLY_SALES);
        $this->assertEquals(0, $eval['current_usage']);
        $this->assertTrue($eval['allowed']);
    }

    public function test_super_admin_bypasses_quotas_and_existing_over_limit_records_preserved(): void
    {
        config(['subscription.enforce_quotas' => true]);

        // 4 existing products (over newly reduced limit of 2)
        for ($i = 1; $i <= 4; $i++) {
            DB::table('products')->insert(['name' => "Legacy $i", 'tenant_id' => 'tenant_alpha', 'created_at' => now(), 'updated_at' => now()]);
        }

        // Existing records are NOT deleted; new creation is blocked with 4/2
        $this->assertQuotaExceeded($this->storeAdminA, SubscriptionQuotaService::RESOURCE_PRODUCTS, 4, 2);
        $this->assertEquals(4, DB::table('products')->where('tenant_id', 'tenant_alpha')->count());

        // Super Admin bypasses quota
        $this->quotaService->assertCanCreate($this->superAdmin, SubscriptionQuotaService::RESOURCE_PRODUCTS);
    }

    public function test_tenant_limit_override_changes_effective_product_quota(): void
    {
        config(['subscription.enforce_quotas' => true]);
        DB::table('tenants')->insertOrIgnore([
            'id' => 'tenant_alpha',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $module = SaasModule::create([
            'key' => 'inventory',
            'category' => 'inventory',
            'name' => 'Inventory',
            'is_core' => false,
            'is_active' => true,
        ]);
        $feature = SaasFeature::create([
            'module_id' => $module->id,
            'key' => 'inventory_management',
            'name' => 'Inventory Management',
            'is_active' => true,
        ]);

        TenantEntitlementOverride::create([
            'owner_user_id' => $this->storeAdminA->id,
            'tenant_id' => 'tenant_alpha',
            'module_id' => $module->id,
            'feature_id' => $feature->id,
            'scope_key' => 'tenant_alpha:feature:' . $feature->id,
            'override_mode' => TenantEntitlementOverride::MODE_LIMIT,
            'limit_value' => 5,
            'reason' => 'Temporary product allowance',
            'created_by' => $this->superAdmin->id,
        ]);

        $evaluation = $this->quotaService->evaluateQuota(
            $this->storeAdminA,
            SubscriptionQuotaService::RESOURCE_PRODUCTS
        );

        $this->assertEquals(5, $evaluation['max_allowed']);
        $this->assertTrue($evaluation['allowed']);
    }

    public function test_transactional_quota_check_serializes_inside_db_transaction(): void
    {
        config(['subscription.enforce_quotas' => true]);

        PlanLimit::where('plan_id', $this->limitedPlan->id)->update(['max_products' => 1]);

        DB::transaction(function () {
            $this->quotaService->assertCanCreate($this->storeAdminA, SubscriptionQuotaService::RESOURCE_PRODUCTS);
            DB::table('products')->insert(['name' => 'First', 'tenant_id' => 'tenant_alpha', 'created_at' => now(), 'updated_at' => now()]);
        });

        $this->assertQuotaExceeded($this->storeAdminA, SubscriptionQuotaService::RESOURCE_PRODUCTS, 1, 1);
    }

    protected function assertQuotaExceeded(User $actor, string $resource, int $expectedUsed, int $expectedMax): void
    {
        try {
            $this->quotaService->assertCanCreate($actor, $resource);
            $this->fail("Expected HttpResponseException QUOTA_EXCEEDED for {$resource}");
        } catch (HttpResponseException $e) {
            $response = $e->getResponse();
            $this->assertEquals(403, $response->getStatusCode());
            $payload = json_decode($response->getContent(), true);
            $this->assertTrue($payload['error']);
            $this->assertEquals('QUOTA_EXCEEDED', $payload['error_code']);
            $this->assertEquals($resource, $payload['resource']);
            $this->assertEquals($expectedUsed, $payload['current_usage']);
            $this->assertEquals($expectedMax, $payload['max_allowed']);
        }
    }
}
