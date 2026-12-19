<?php

namespace Tests\Feature;

use App\Models\MultiTenant;
use App\Models\Plan;
use App\Models\PlanFeature;
use App\Models\Store;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class PhaseH2RouteAuthorizationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (DB::getDriverName() === 'sqlite') {
            $this->createSqliteSchema();
        }
    }

    private function createSqliteSchema(): void
    {
        foreach ([
            'tenants', 'stores', 'plans', 'plan_features', 'sadmin_settings', 'subscriptions',
            'users', 'roles', 'permissions', 'model_has_permissions', 'model_has_roles', 'role_has_permissions',
            'customers', 'suppliers', 'sales', 'quotations', 'sale_returns', 'purchases', 'purchases_return',
        ] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::create('tenants', function (Blueprint $t) {
            $t->string('id')->primary();
            $t->string('store_id')->nullable();
            $t->json('data')->nullable();
            $t->timestamps();
        });

        Schema::create('stores', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('tenant_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->tinyInteger('status')->default(1);
            $t->timestamps();
        });

        Schema::create('plans', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->double('price')->default(0);
            $t->integer('frequency')->default(1);
            $t->integer('no_of_stores')->default(1);
            $t->tinyInteger('is_active')->default(1);
            $t->timestamps();
        });

        Schema::create('plan_features', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('plan_id');
            $t->boolean('pos_management')->default(0);
            $t->boolean('inventory_management')->default(0);
            $t->boolean('reports')->default(0);
            $t->boolean('emails_support')->default(0);
            $t->boolean('sms_support')->default(0);
            $t->boolean('adjustments')->default(0);
            $t->boolean('roles_permission')->default(0);
            $t->timestamps();
        });

        Schema::create('sadmin_settings', function (Blueprint $t) {
            $t->id();
            $t->string('key')->unique();
            $t->text('value')->nullable();
            $t->timestamps();
        });

        Schema::create('subscriptions', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->unsignedBigInteger('plan_id')->nullable();
            $t->integer('status')->default(1);
            $t->timestamp('start_date')->nullable();
            $t->timestamp('end_date')->nullable();
            $t->double('payable_amount')->default(0);
            $t->timestamps();
        });

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('first_name');
            $t->string('last_name')->nullable();
            $t->string('email')->unique();
            $t->string('phone')->nullable();
            $t->timestamp('email_verified_at')->nullable();
            $t->string('password');
            $t->string('tenant_id')->nullable();
            $t->tinyInteger('status')->default(1);
            $t->string('language')->default('en');
            $t->rememberToken();
            $t->timestamps();
        });

        Schema::create('roles', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('display_name')->nullable();
            $t->string('guard_name')->default('web');
            $t->string('tenant_id')->nullable();
            $t->timestamps();
        });

        Schema::create('permissions', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('display_name')->nullable();
            $t->string('guard_name')->default('web');
            $t->timestamps();
        });

        Schema::create('model_has_permissions', function (Blueprint $t) {
            $t->unsignedBigInteger('permission_id');
            $t->string('model_type');
            $t->unsignedBigInteger('model_id');
        });

        Schema::create('model_has_roles', function (Blueprint $t) {
            $t->unsignedBigInteger('role_id');
            $t->string('model_type');
            $t->unsignedBigInteger('model_id');
        });

        Schema::create('role_has_permissions', function (Blueprint $t) {
            $t->unsignedBigInteger('permission_id');
            $t->unsignedBigInteger('role_id');
        });

        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->string('name')->nullable();
            $t->timestamps();
        });

        Schema::create('suppliers', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->string('name')->nullable();
            $t->timestamps();
        });

        Schema::create('sales', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->timestamps();
        });

        Schema::create('quotations', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->timestamps();
        });

        Schema::create('sale_returns', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->timestamps();
        });

        Schema::create('purchases', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->timestamps();
        });

        Schema::create('purchases_return', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->timestamps();
        });
    }

    private function createTenantWithPlan(array $planFeatures, array $permissions): User
    {
        $tenantId = 'h2_auth_' . Str::lower(Str::random(8));
        MultiTenant::create(['id' => $tenantId, 'store_id' => 'h2_' . Str::lower(Str::random(6))]);

        $plan = Plan::create([
            'name' => 'Plan ' . Str::random(4),
            'price' => 10,
            'frequency' => 1,
            'no_of_stores' => 1,
            'is_active' => 1,
        ]);

        PlanFeature::create(array_merge([
            'plan_id' => $plan->id,
            'pos_management' => 0,
            'inventory_management' => 0,
            'reports' => 0,
            'emails_support' => 0,
            'sms_support' => 0,
            'adjustments' => 0,
            'roles_permission' => 0,
        ], $planFeatures));

        $role = Role::findOrCreate('h2_role_' . Str::random(6), 'web');
        foreach ($permissions as $permissionName) {
            $permission = Permission::findOrCreate($permissionName, 'web');
            $role->givePermissionTo($permission);
        }

        $user = User::factory()->create([
            'tenant_id' => $tenantId,
            'email' => 'h2.' . Str::random(6) . '@stockmate.test',
            'status' => 1,
            'email_verified_at' => now(),
        ]);
        $user->assignRole($role);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $user->unsetRelation('roles')->unsetRelation('permissions');

        Store::create([
            'name' => 'H2 Auth Store',
            'tenant_id' => $tenantId,
            'user_id' => $user->id,
            'status' => 1,
        ]);

        Subscription::create([
            'tenant_id' => $tenantId,
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'status' => Subscription::ACTIVE,
            'start_date' => now()->subDay(),
            'end_date' => now()->addMonth(),
            'payable_amount' => 10,
        ]);

        return $user;
    }

    public function test_pos_management_disabled_blocks_pos_sales_customers_quotations_and_sales_return(): void
    {
        $user = $this->createTenantWithPlan(
            ['pos_management' => 0, 'inventory_management' => 1],
            ['manage_customers', 'manage_sale', 'manage_quotations', 'manage_sale_return']
        );

        $this->actingAs($user, 'sanctum');

        $this->getJson('/api/customers')->assertStatus(403);
        $this->postJson('/api/customers', [])->assertStatus(403);
        $this->postJson('/api/import-customers', [])->assertStatus(403);
        $this->getJson('/api/sales')->assertStatus(403);
        $this->getJson('/api/quotations')->assertStatus(403);
        $this->getJson('/api/sales-return')->assertStatus(403);
    }

    public function test_inventory_management_disabled_blocks_suppliers_purchases_and_purchases_return(): void
    {
        $user = $this->createTenantWithPlan(
            ['pos_management' => 1, 'inventory_management' => 0],
            ['manage_suppliers', 'manage_purchase', 'manage_purchase_return']
        );

        $this->actingAs($user, 'sanctum');

        $this->getJson('/api/suppliers')->assertStatus(403);
        $this->postJson('/api/suppliers', [])->assertStatus(403);
        $this->getJson('/api/purchases')->assertStatus(403);
        $this->getJson('/api/purchases-return')->assertStatus(403);
    }

    public function test_enabled_plan_features_allow_authorized_users_past_plan_gate(): void
    {
        $user = $this->createTenantWithPlan(
            ['pos_management' => 1, 'inventory_management' => 1],
            ['manage_customers', 'manage_sale', 'manage_quotations', 'manage_sale_return', 'manage_suppliers', 'manage_purchase', 'manage_purchase_return']
        );

        $this->actingAs($user, 'sanctum');

        // Validation 422 proves both permission and plan_feature middleware allowed the request through.
        $this->postJson('/api/customers', [])->assertStatus(422);
        $this->postJson('/api/import-customers', [])->assertStatus(422);
        $this->postJson('/api/suppliers', [])->assertStatus(422);
        $this->postJson('/api/sales', [])->assertStatus(422);
        $this->postJson('/api/quotations', [])->assertStatus(422);
        $this->postJson('/api/sales-return', [])->assertStatus(422);
        $this->postJson('/api/purchases', [])->assertStatus(422);
        $this->postJson('/api/purchases-return', [])->assertStatus(422);
    }

    public function test_sub_user_without_permission_is_still_blocked_when_plan_feature_is_enabled(): void
    {
        $user = $this->createTenantWithPlan(
            ['pos_management' => 1, 'inventory_management' => 1],
            []
        );

        $this->actingAs($user, 'sanctum');

        $this->getJson('/api/customers')->assertStatus(403);
        $this->postJson('/api/customers', [])->assertStatus(403);
        $this->postJson('/api/import-customers', [])->assertStatus(403);
        $this->getJson('/api/sales')->assertStatus(403);
        $this->getJson('/api/quotations')->assertStatus(403);
        $this->getJson('/api/sales-return')->assertStatus(403);
        $this->getJson('/api/suppliers')->assertStatus(403);
        $this->postJson('/api/suppliers', [])->assertStatus(403);
        $this->getJson('/api/purchases')->assertStatus(403);
        $this->getJson('/api/purchases-return')->assertStatus(403);
    }

    public function test_import_customers_requires_authentication_and_allows_super_admin_without_subscription(): void
    {
        $this->postJson('/api/import-customers', [])->assertStatus(401);

        $superAdminRole = Role::findOrCreate(\App\Models\Role::SUPER_ADMIN, 'web');
        $perm = Permission::findOrCreate('manage_customers', 'web');
        $superAdminRole->givePermissionTo($perm);

        $superAdmin = User::factory()->create([
            'tenant_id' => null,
            'email' => 'sa.' . Str::random(6) . '@stockmate.test',
            'status' => 1,
            'email_verified_at' => now(),
        ]);
        $superAdmin->assignRole($superAdminRole);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $superAdmin->unsetRelation('roles')->unsetRelation('permissions');

        $this->actingAs($superAdmin, 'sanctum');

        $this->postJson('/api/import-customers', [])->assertStatus(422);
    }
}
