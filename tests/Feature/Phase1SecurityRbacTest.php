<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Plan;
use App\Models\PlanFeature;
use App\Models\Role;
use App\Models\Setting;
use App\Models\Store;
use App\Models\Subscription;
use App\Models\User;
use App\Models\UserStore;
use App\Models\Warehouse;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class Phase1SecurityRbacTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->buildInMemorySchema();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function buildInMemorySchema(): void
    {
        Schema::dropAllTables();

        Schema::create('tenants', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->unsignedBigInteger('store_id')->nullable();
            $table->json('data')->nullable();
            $table->timestamps();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('email')->unique();
            $table->string('phone')->nullable();
            $table->string('password');
            $table->timestamp('email_verified_at')->nullable();
            $table->string('tenant_id')->nullable();
            $table->boolean('status')->default(1);
            $table->integer('store_limit_override')->nullable();
            $table->string('language')->default('en');
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('stores', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('tenant_id');
            $table->unsignedBigInteger('user_id');
            $table->boolean('status')->default(1);
            $table->timestamps();
        });

        Schema::create('user_stores', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('store_id');
            $table->timestamps();
        });

        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('tier')->default('standard');
            $table->double('price')->default(0);
            $table->integer('frequency')->default(2);
            $table->boolean('assign_while_register')->default(0);
            $table->boolean('is_active')->default(1);
            $table->boolean('is_public')->default(1);
            $table->integer('trial_days')->nullable();
            $table->integer('custom_duration_days')->nullable();
            $table->unsignedBigInteger('currency_id')->nullable();
            $table->integer('no_of_stores')->default(-1);
            $table->timestamps();
        });

        Schema::create('plan_features', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('plan_id');
            $table->boolean('pos_management')->default(1);
            $table->boolean('reports')->default(1);
            $table->boolean('emails_support')->default(1);
            $table->boolean('sms_support')->default(1);
            $table->boolean('inventory_management')->default(1);
            $table->boolean('adjustments')->default(1);
            $table->boolean('roles_permission')->default(1);
            $table->timestamps();
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('plan_id');
            $table->unsignedBigInteger('offer_id')->nullable();
            $table->unsignedBigInteger('transaction_id')->nullable();
            $table->integer('payment_type')->default(0);
            $table->double('plan_amount')->default(0);
            $table->double('payable_amount')->default(0);
            $table->integer('plan_frequency')->default(2);
            $table->dateTime('start_date');
            $table->dateTime('end_date');
            $table->dateTime('trial_ends_at')->nullable();
            $table->dateTime('grace_period_ends_at')->nullable();
            $table->integer('status')->default(1);
            $table->boolean('is_paid')->default(1);
            $table->json('data')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('display_name')->nullable();
            $table->string('guard_name')->default('web');
            $table->timestamps();
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('owner_user_id')->nullable();
            $table->unsignedBigInteger('store_id')->nullable();
            $table->string('display_name')->nullable();
            $table->string('template_key', 50)->nullable();
            $table->boolean('is_customized')->default(false);
            $table->string('guard_name')->default('web');
            $table->boolean('is_active')->default(true);
            $table->boolean('is_system')->default(false);
            $table->boolean('is_system_preset')->default(false);
            $table->timestamp('archived_at')->nullable();
            $table->timestamp('deactivated_at')->nullable();
            $table->unsignedBigInteger('deactivated_by')->nullable();
            $table->timestamps();
        });

        Schema::create('rbac_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('owner_user_id')->nullable();
            $table->unsignedBigInteger('store_id')->nullable();
            $table->unsignedBigInteger('actor_user_id')->nullable();
            $table->string('event_type', 64);
            $table->unsignedBigInteger('target_role_id')->nullable();
            $table->unsignedBigInteger('target_user_id')->nullable();
            $table->text('payload_json')->nullable();
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('model_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->primary(['permission_id', 'model_id', 'model_type'], 'model_has_permissions_primary');
        });

        Schema::create('model_has_roles', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->primary(['role_id', 'model_id', 'model_type'], 'model_has_roles_primary');
        });

        Schema::create('role_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
            $table->primary(['permission_id', 'role_id'], 'role_has_permissions_primary');
        });

        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('store_id')->nullable();
            $table->string('name');
            $table->string('phone');
            $table->string('country');
            $table->string('city');
            $table->string('email')->nullable();
            $table->string('zip_code')->nullable();
            $table->string('warehouse_type')->nullable();
            $table->boolean('pos_enabled')->default(true);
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
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        foreach (['sales', 'purchases', 'sales_return', 'purchases_return', 'manage_stocks', 'transfers'] as $tbl) {
            Schema::create($tbl, function (Blueprint $table) {
                $table->id();
                $table->string('tenant_id')->nullable();
                $table->unsignedBigInteger('warehouse_id')->nullable();
                $table->unsignedBigInteger('from_warehouse_id')->nullable();
                $table->unsignedBigInteger('to_warehouse_id')->nullable();
                $table->timestamps();
            });
        }
    }

    private function seedPermissions(): array
    {
        $names = [
            'manage_roles', 'view_roles', 'create_roles', 'edit_roles', 'delete_roles',
            'manage_warehouses', 'view_warehouses', 'create_warehouses', 'edit_warehouses', 'delete_warehouses',
            'manage_products', 'view_products', 'create_products', 'edit_products', 'delete_products',
            'manage_users', 'create_users', 'edit_users',
            'manage_dashboard',
        ];

        $perms = [];
        foreach ($names as $name) {
            $perm = new Permission();
            $perm->name = $name;
            $perm->display_name = ucwords(str_replace('_', ' ', $name));
            $perm->guard_name = 'web';
            $perm->save();
            $perms[$name] = $perm;
        }

        return $perms;
    }

    private function createTenantSetup(string $prefix, array $featureOverrides = []): array
    {
        $tenantId = "tenant-{$prefix}";
        DB::table('tenants')->insert(['id' => $tenantId, 'created_at' => now(), 'updated_at' => now()]);

        $adminRole = Role::withoutGlobalScope('tenant')->firstOrCreate(
            ['name' => Role::ADMIN, 'guard_name' => 'web', 'tenant_id' => null],
            ['display_name' => 'Admin', 'is_system' => true, 'is_active' => true]
        );
        $adminRole->syncPermissions(\Spatie\Permission\Models\Permission::all());

        $user = User::create([
            'first_name' => $prefix,
            'last_name' => 'Owner',
            'email' => "{$prefix}@example.test",
            'phone' => '1234567890',
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
            'tenant_id' => $tenantId,
            'status' => 1,
        ]);
        $user->assignRole($adminRole);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $store = Store::create([
            'name' => "{$prefix} Store",
            'tenant_id' => $tenantId,
            'user_id' => $user->id,
            'status' => 1,
        ]);

        UserStore::create(['user_id' => $user->id, 'store_id' => $store->id]);

        $plan = Plan::create([
            'name' => "{$prefix} Plan",
            'price' => 10,
            'frequency' => Plan::MONTHLY,
            'no_of_stores' => 5,
        ]);

        PlanFeature::create(array_merge([
            'plan_id' => $plan->id,
            'pos_management' => true,
            'reports' => true,
            'emails_support' => true,
            'sms_support' => true,
            'inventory_management' => true,
            'adjustments' => true,
            'roles_permission' => true,
        ], $featureOverrides));

        Subscription::create([
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'payment_type' => Subscription::TYPE_MANUAL,
            'plan_amount' => 10,
            'payable_amount' => 10,
            'plan_frequency' => Plan::MONTHLY,
            'start_date' => now()->subDay(),
            'end_date' => now()->addMonth(),
            'status' => Subscription::ACTIVE,
            'is_paid' => true,
        ]);

        return compact('tenantId', 'user', 'store', 'plan', 'adminRole');
    }

    public function test_warehouse_cross_tenant_mass_assignment_and_isolation_are_enforced(): void
    {
        $this->seedPermissions();
        $tenantA = $this->createTenantSetup('a');
        $tenantB = $this->createTenantSetup('b');

        $whB = new Warehouse([
            'name' => 'Tenant B Main',
            'phone' => '999000111',
            'country' => 'US',
            'city' => 'NYC',
            'email' => 'whb@example.test',
        ]);
        $whB->tenant_id = $tenantB['tenantId'];
        $whB->save();

        // 1. Tenant A cannot create a warehouse under Tenant B via mass assignment
        $createRes = $this->actingAs($tenantA['user'], 'sanctum')
            ->postJson('/api/warehouses', [
                'tenant_id' => $tenantB['tenantId'],
                'name' => 'Tenant A Wh',
                'phone' => '111222333',
                'country' => 'US',
                'city' => 'LA',
                'email' => 'wha@example.test',
            ]);
        $this->assertSame(201, $createRes->status(), $createRes->getContent());
        $createdId = $createRes->json('data.id');
        $createdWh = Warehouse::withoutGlobalScope('tenant')->findOrFail($createdId);
        $this->assertSame($tenantA['tenantId'], $createdWh->tenant_id);

        // 2. Tenant A cannot update Tenant B's warehouse
        $this->actingAs($tenantA['user'], 'sanctum')
            ->putJson("/api/warehouses/{$whB->id}", [
                'name' => 'Hijacked',
                'phone' => '111222333',
                'country' => 'US',
                'city' => 'LA',
            ])
            ->assertStatus(404);

        // 3. Tenant A cannot reassign its own warehouse's tenant_id to Tenant B
        $this->actingAs($tenantA['user'], 'sanctum')
            ->putJson("/api/warehouses/{$createdId}", [
                'tenant_id' => $tenantB['tenantId'],
                'name' => 'Tenant A Wh Updated',
                'phone' => '111222333',
                'country' => 'US',
                'city' => 'SF',
            ])
            ->assertStatus(200);
        $this->assertSame($tenantA['tenantId'], $createdWh->fresh()->tenant_id);
        $this->assertSame('Tenant A Wh Updated', $createdWh->fresh()->name);

        // 4. Tenant A cannot delete Tenant B's warehouse
        $this->actingAs($tenantA['user'], 'sanctum')
            ->deleteJson("/api/warehouses/{$whB->id}")
            ->assertStatus(404);
    }

    public function test_roles_and_warehouses_index_routes_enforce_auth_permissions_and_plan_features(): void
    {
        $perms = $this->seedPermissions();
        $tenantA = $this->createTenantSetup('a');
        $tenantNoPlan = $this->createTenantSetup('noplan', [
            'roles_permission' => false,
            'inventory_management' => false,
        ]);

        // Unauthenticated -> 401
        $this->getJson('/api/roles')->assertStatus(401);
        $this->getJson('/api/warehouses')->assertStatus(401);

        // Sub-user without permissions -> 403
        $limitedRole = new Role(['name' => 'DashboardOnly', 'display_name' => 'DashboardOnly', 'guard_name' => 'web']);
        $limitedRole->tenant_id = $tenantA['tenantId'];
        $limitedRole->save();
        $limitedRole->givePermissionTo($perms['manage_dashboard']);

        $subUser = User::create([
            'first_name' => 'Sub',
            'last_name' => 'User',
            'email' => 'sub@example.test',
            'phone' => '5555555',
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
            'tenant_id' => $tenantA['tenantId'],
            'status' => 1,
        ]);
        $subUser->assignRole($limitedRole);

        $this->actingAs($subUser, 'sanctum')->getJson('/api/roles')->assertStatus(403);
        $this->actingAs($subUser, 'sanctum')->getJson('/api/warehouses')->assertStatus(403);

        // Plan with roles_permission=false & inventory_management=false -> 403
        $this->actingAs($tenantNoPlan['user'], 'sanctum')->getJson('/api/roles')->assertStatus(403);
        $this->actingAs($tenantNoPlan['user'], 'sanctum')->getJson('/api/warehouses')->assertStatus(403);

        // Authorized tenant admin -> 200
        $this->actingAs($tenantA['user'], 'sanctum')->getJson('/api/roles')->assertStatus(200);
        $this->actingAs($tenantA['user'], 'sanctum')->getJson('/api/warehouses')->assertStatus(200);
    }

    public function test_spatie_role_model_is_configured_and_multistore_role_update_succeeds(): void
    {
        $perms = $this->seedPermissions();
        $this->assertSame(Role::class, config('permission.models.role'));

        $tenantA = $this->createTenantSetup('a');
        $storeBId = 'tenant-a-branch2';
        DB::table('tenants')->insert(['id' => $storeBId, 'created_at' => now(), 'updated_at' => now()]);
        $storeB = Store::create([
            'name' => 'Branch 2',
            'tenant_id' => $storeBId,
            'user_id' => $tenantA['user']->id,
            'status' => 1,
        ]);
        UserStore::create(['user_id' => $tenantA['user']->id, 'store_id' => $storeB->id]);

        // Both Store A and Store B have a role named "Cashier"
        $cashierA = new Role(['name' => 'Cashier', 'display_name' => 'Cashier', 'guard_name' => 'web']);
        $cashierA->tenant_id = $tenantA['tenantId'];
        $cashierA->save();
        $cashierA->givePermissionTo($perms['manage_dashboard']);

        $cashierB = new Role(['name' => 'Cashier', 'display_name' => 'Cashier', 'guard_name' => 'web']);
        $cashierB->tenant_id = $storeBId;
        $cashierB->save();
        $cashierB->givePermissionTo($perms['manage_dashboard']);

        // Duplicate name within Store B is rejected
        $dupB = new Role(['name' => 'Supervisor', 'display_name' => 'Supervisor', 'guard_name' => 'web']);
        $dupB->tenant_id = $storeBId;
        $dupB->save();
        $dupB->givePermissionTo($perms['manage_dashboard']);

        // While Store A is active, Admin updates Store B's "Cashier" role -> MUST succeed (previously failed with duplicate name!)
        $this->actingAs($tenantA['user'], 'sanctum')
            ->putJson("/api/roles/{$cashierB->id}", [
                'name' => 'Cashier',
                'permissions' => [$perms['manage_dashboard']->id, $perms['view_products']->id],
            ])
            ->assertStatus(200);

        // Renaming Supervisor in Store B to "Cashier" (which already exists in Store B) -> 422
        $this->actingAs($tenantA['user'], 'sanctum')
            ->putJson("/api/roles/{$dupB->id}", [
                'name' => 'Cashier',
                'permissions' => [$perms['manage_dashboard']->id],
            ])
            ->assertStatus(422);

        // Admin still resolves system Role::ADMIN despite tenant_id = null
        $this->actingAs($tenantA['user']);
        $this->assertTrue($tenantA['user']->fresh()->hasRole(Role::ADMIN));
    }

    public function test_cross_tenant_role_deletion_is_not_blocked_by_same_name_and_assigned_role_is_blocked(): void
    {
        $perms = $this->seedPermissions();
        $tenantA = $this->createTenantSetup('a');
        $tenantB = $this->createTenantSetup('b');

        $roleA = new Role(['name' => 'Cashier', 'display_name' => 'Cashier', 'guard_name' => 'web']);
        $roleA->tenant_id = $tenantA['tenantId'];
        $roleA->save();
        $roleA->givePermissionTo($perms['manage_dashboard']);

        $staffA = User::create([
            'first_name' => 'Staff',
            'last_name' => 'A',
            'email' => 'staffa@example.test',
            'phone' => '1111111',
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
            'tenant_id' => $tenantA['tenantId'],
            'status' => 1,
        ]);
        $staffA->assignRole($roleA);

        $roleB = new Role(['name' => 'Cashier', 'display_name' => 'Cashier', 'guard_name' => 'web']);
        $roleB->tenant_id = $tenantB['tenantId'];
        $roleB->save();
        $roleB->givePermissionTo($perms['manage_dashboard']);

        // Tenant A cannot delete roleA because staffA is assigned to it
        $this->actingAs($tenantA['user'], 'sanctum')
            ->deleteJson("/api/roles/{$roleA->id}")
            ->assertStatus(422);

        // Tenant B CAN delete its unused "Cashier" role despite Tenant A having users on "Cashier"
        $this->actingAs($tenantB['user'], 'sanctum')
            ->deleteJson("/api/roles/{$roleB->id}")
            ->assertStatus(200);

        // Tenant A cannot delete Tenant B's system/other role or protected admin role
        $this->actingAs($tenantA['user'], 'sanctum')
            ->deleteJson("/api/roles/{$tenantA['adminRole']->id}")
            ->assertStatus(403);
    }

    public function test_granular_permissions_without_manage_parent_persist_and_serialize_on_reload(): void
    {
        $perms = $this->seedPermissions();
        $tenantA = $this->createTenantSetup('a');

        // Assign view_products and create_products WITHOUT manage_products
        $createRes = $this->actingAs($tenantA['user'], 'sanctum')
            ->postJson('/api/roles', [
                'name' => 'CatalogViewer',
                'permissions' => [$perms['view_products']->id, $perms['create_products']->id],
            ])
            ->assertStatus(201);

        $roleId = $createRes->json('data.id');

        $showRes = $this->actingAs($tenantA['user'], 'sanctum')
            ->getJson("/api/roles/{$roleId}")
            ->assertStatus(200);

        $assignedNames = collect($showRes->json('data.attributes.assigned_permissions'))->pluck('name')->all();
        $this->assertContains('view_products', $assignedNames);
        $this->assertContains('create_products', $assignedNames);

        $productsGroup = collect($showRes->json('data.attributes.permissions'))
            ->firstWhere('name', 'manage_products');
        $this->assertNotNull($productsGroup);
        $this->assertFalse($productsGroup['selected']);

        $selectedChildren = collect($productsGroup['child_permissions'])
            ->where('selected', true)
            ->pluck('name')
            ->all();
        $this->assertSame(['create_products', 'view_products'], array_values($selectedChildren));
    }
}
