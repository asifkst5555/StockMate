<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\PlanFeature;
use App\Models\Role;
use App\Models\Store;
use App\Models\Subscription;
use App\Models\User;
use App\Models\UserStore;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class P0RbacSqliteTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (DB::getDriverName() === 'sqlite') {
            $this->buildSqliteSchema();
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function buildSqliteSchema(): void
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
            $table->string('region')->nullable();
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

        Schema::create('plan_limits', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('plan_id');
            $table->integer('max_stores')->nullable();
            $table->integer('max_users')->nullable();
            $table->integer('max_products')->nullable();
            $table->integer('max_customers')->nullable();
            $table->integer('max_suppliers')->nullable();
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

        Schema::create('system_notifications', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('category')->nullable();
            $table->string('event_type')->nullable();
            $table->string('priority')->nullable();
            $table->string('title')->nullable();
            $table->text('message')->nullable();
            $table->string('action_url')->nullable();
            $table->string('entity_type')->nullable();
            $table->unsignedBigInteger('entity_id')->nullable();
            $table->boolean('is_read')->default(false);
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });

        Schema::create('pos_register', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('user_id');
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('media', function (Blueprint $table) {
            $table->id();
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->string('uuid')->nullable();
            $table->string('collection_name');
            $table->string('name');
            $table->string('file_name');
            $table->string('mime_type')->nullable();
            $table->string('disk');
            $table->string('conversions_disk')->nullable();
            $table->unsignedBigInteger('size');
            $table->text('manipulations')->nullable();
            $table->text('custom_properties')->nullable();
            $table->text('generated_conversions')->nullable();
            $table->text('responsive_images')->nullable();
            $table->unsignedInteger('order_column')->nullable();
            $table->timestamps();
        });

        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('store_id')->nullable();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('brands', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('payment_methods', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->tinyInteger('status')->default(1);
            $table->string('tenant_id')->nullable();
            $table->timestamps();
        });

        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->timestamps();
        });
    }

    private function seedCanonicalPermissions(): array
    {
        $names = [
            'manage_roles', 'view_roles', 'create_roles', 'edit_roles', 'delete_roles',
            'manage_users', 'view_users', 'create_users', 'edit_users', 'delete_users',
            'manage_products', 'view_products', 'create_products', 'edit_products', 'delete_products',
            'manage_brands', 'view_brands', 'create_brands', 'edit_brands', 'delete_brands',
            'manage_warehouses', 'view_warehouses',
            'manage_units', 'view_units',
            'manage_customers', 'view_customers', 'create_customers',
            'manage_dashboard', 'view_dashboard',
            'manage_pos_screen', 'view_pos_screen',
            'manage_sale', 'create_sale', 'view_sale', 'edit_sale',
            'manage_expenses', 'view_expenses', 'create_expenses', 'edit_expenses', 'delete_expenses',
            'manage_reports', 'view_operational_reports', 'view_sales_reports',
        ];

        $map = [];
        foreach ($names as $name) {
            $perm = new Permission();
            $perm->name = $name;
            $perm->display_name = ucwords(str_replace('_', ' ', $name));
            $perm->guard_name = 'web';
            $perm->save();
            $map[$name] = $perm;
        }

        return $map;
    }

    private function createOwner(string $prefix, bool $rolesFeature = true): array
    {
        $tenantId = "tenant-{$prefix}";
        DB::table('tenants')->insert(['id' => $tenantId, 'created_at' => now(), 'updated_at' => now()]);

        $adminRole = Role::withoutGlobalScope('tenant')->firstOrCreate(
            ['name' => Role::ADMIN, 'guard_name' => 'web', 'tenant_id' => null],
            ['display_name' => 'Admin', 'is_system' => true, 'is_active' => true]
        );
        $adminRole->syncPermissions(\Spatie\Permission\Models\Permission::all());

        $owner = User::create([
            'first_name' => $prefix,
            'last_name' => 'Owner',
            'email' => "{$prefix}@stockmate.test",
            'phone' => (string) random_int(1000000000, 9999999999),
            'password' => Hash::make('Password@123'),
            'email_verified_at' => now(),
            'tenant_id' => $tenantId,
            'status' => 1,
        ]);
        $owner->assignRole($adminRole);

        $store = Store::create([
            'name' => "{$prefix} Store 1",
            'tenant_id' => $tenantId,
            'user_id' => $owner->id,
            'status' => 1,
        ]);
        UserStore::create(['user_id' => $owner->id, 'store_id' => $store->id]);

        $plan = Plan::create([
            'name' => "{$prefix} Plan",
            'price' => 10,
            'frequency' => Plan::MONTHLY,
            'no_of_stores' => 5,
        ]);
        PlanFeature::create([
            'plan_id' => $plan->id,
            'pos_management' => true,
            'reports' => true,
            'emails_support' => true,
            'sms_support' => true,
            'inventory_management' => true,
            'adjustments' => true,
            'roles_permission' => $rolesFeature,
        ]);
        Subscription::create([
            'user_id' => $owner->id,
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

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return compact('owner', 'store', 'tenantId', 'plan');
    }

    public function test_multistore_owner_global_and_store_specific_role_isolation_and_no_unioning(): void
    {
        $perms = $this->seedCanonicalPermissions();
        $a = $this->createOwner('alpha');
        $b = $this->createOwner('beta');

        // Owner Alpha creates Store 2
        $tenant2 = 'tenant-alpha-2';
        DB::table('tenants')->insert(['id' => $tenant2, 'created_at' => now(), 'updated_at' => now()]);
        $store2 = Store::create([
            'name' => 'Alpha Store 2',
            'tenant_id' => $tenant2,
            'user_id' => $a['owner']->id,
            'status' => 1,
        ]);
        UserStore::create(['user_id' => $a['owner']->id, 'store_id' => $store2->id]);

        // Owner-global role (store_id = null) created while Store 1 is active
        $globalRes = $this->actingAs($a['owner'], 'sanctum')->postJson('/api/roles', [
            'name' => 'GlobalCashier',
            'permissions' => [$perms['view_pos_screen']->id, $perms['view_brands']->id, $perms['create_brands']->id],
        ])->assertStatus(201);
        $globalRoleId = $globalRes->json('data.id');
        $globalRole = Role::withoutGlobalScope('tenant')->findOrFail($globalRoleId);
        $this->assertSame((int) $a['owner']->id, (int) $globalRole->owner_user_id);
        $this->assertNull($globalRole->store_id);

        // Store-specific role locked to Store 1
        $branchRes = $this->actingAs($a['owner'], 'sanctum')->postJson('/api/roles', [
            'name' => 'Branch1Only',
            'store_id' => $a['store']->id,
            'permissions' => [$perms['view_pos_screen']->id],
        ])->assertStatus(201);
        $branchRoleId = $branchRes->json('data.id');

        // Staff assigned to BOTH Store 1 and Store 2 with Owner-Global role
        $staffRes = $this->actingAs($a['owner'], 'sanctum')->postJson('/api/users', [
            'first_name' => 'Multi',
            'last_name' => 'Staff',
            'email' => 'multi.staff@stockmate.test',
            'phone' => '15550001111',
            'password' => 'Secret@123',
            'confirm_password' => 'Secret@123',
            'role_id' => $globalRoleId,
            'stores' => [$a['store']->id, $store2->id],
        ])->assertStatus(201);
        $staff = User::withoutGlobalScope('tenant')->findOrFail($staffRes->json('data.id'));

        // Switch from Store 1 to Store 2 -> succeeds & preserves permissions across stores
        $this->actingAs($staff, 'sanctum')->postJson("/api/change-store/{$store2->id}")->assertStatus(200);
        $cfg = $this->actingAs($staff->fresh(), 'sanctum')->getJson('/api/config')->assertStatus(200);
        $this->assertTrue($cfg->json('data.has_role'));
        $this->assertSame('owner_global', $cfg->json('data.resolved_from'));
        $this->assertContains('view_brands', $cfg->json('data.permissions'));
        $this->actingAs($staff->fresh(), 'sanctum')->getJson('/api/brands')->assertStatus(200);

        // Store-specific user blocked from switching to Store 2
        $branchStaffRes = $this->actingAs($a['owner'], 'sanctum')->postJson('/api/users', [
            'first_name' => 'Branch',
            'last_name' => 'Only',
            'email' => 'branch.only@stockmate.test',
            'phone' => '15550002222',
            'password' => 'Secret@123',
            'confirm_password' => 'Secret@123',
            'role_id' => $branchRoleId,
            'stores' => [$a['store']->id],
        ])->assertStatus(201);
        $branchStaff = User::withoutGlobalScope('tenant')->findOrFail($branchStaffRes->json('data.id'));
        $this->actingAs($branchStaff, 'sanctum')->postJson("/api/change-store/{$store2->id}")->assertStatus(403);

        // Foreign-owner role assignment rejected (403)
        $betaRoleRes = $this->actingAs($b['owner'], 'sanctum')->postJson('/api/roles', [
            'name' => 'BetaRole',
            'permissions' => [$perms['view_pos_screen']->id],
        ])->assertStatus(201);
        $this->actingAs($a['owner'], 'sanctum')->postJson('/api/users', [
            'first_name' => 'Cross',
            'last_name' => 'Owner',
            'email' => 'cross.owner@stockmate.test',
            'phone' => '15550003333',
            'password' => 'Secret@123',
            'confirm_password' => 'Secret@123',
            'role_id' => $betaRoleRes->json('data.id'),
            'stores' => [$a['store']->id],
        ])->assertStatus(403);

        // Multiple unrelated roles NEVER union permissions: Store 1 role (view_pos_screen only) takes precedence over Global role (view_pos_screen + view_brands + create_brands)
        $branchStaff->assignRole($globalRole);
        $this->assertFalse($branchStaff->fresh()->can('create_brands'));
        $this->actingAs($branchStaff->fresh(), 'sanctum')->postJson('/api/brands', ['name' => 'BlockedBrand'])->assertStatus(403);
    }

    public function test_flat_permission_pipeline_creator_ceiling_and_direct_permission_bypass_prevention(): void
    {
        $perms = $this->seedCanonicalPermissions();
        $a = $this->createOwner('p0b');

        // 1. Nested escalation payload rejected with 422
        $this->actingAs($a['owner'], 'sanctum')->postJson('/api/roles', [
            'name' => 'NestedHack',
            'permissions' => [
                ['id' => $perms['manage_products']->id, 'child_permission' => [$perms['view_products']->id]],
            ],
        ])->assertStatus(422);
        $this->assertNull(Role::withoutGlobalScope('tenant')->where('name', 'NestedHack')->first());

        // 2. Nonexistent canonical permission fails loudly (422)
        $this->actingAs($a['owner'], 'sanctum')->postJson('/api/roles', [
            'name' => 'UnknownPerm',
            'permissions' => ['nonexistent_permission_xyz'],
        ])->assertStatus(422);

        // 3. Delegated Store Admin with limited ceiling (create_roles, view_pos_screen, view_expenses, create_expenses)
        $delegatedRoleRes = $this->actingAs($a['owner'], 'sanctum')->postJson('/api/roles', [
            'name' => 'DelegatedMgr',
            'permissions' => [
                $perms['create_roles']->id,
                $perms['view_pos_screen']->id,
                $perms['view_expenses']->id,
                $perms['create_expenses']->id,
            ],
        ])->assertStatus(201);
        $delegatedRole = Role::withoutGlobalScope('tenant')->findOrFail($delegatedRoleRes->json('data.id'));

        $clerkRes = $this->actingAs($a['owner'], 'sanctum')->postJson('/api/users', [
            'first_name' => 'Delegated',
            'last_name' => 'Admin',
            'email' => 'delegated@stockmate.test',
            'phone' => '15550004444',
            'password' => 'Secret@123',
            'confirm_password' => 'Secret@123',
            'role_id' => $delegatedRole->id,
            'stores' => [$a['store']->id],
        ])->assertStatus(201);
        $delegated = User::withoutGlobalScope('tenant')->findOrFail($clerkRes->json('data.id'));

        // Delegated Store Admin CANNOT grant manage_products (exceeds ceiling) -> 403
        $this->actingAs($delegated, 'sanctum')->postJson('/api/roles', [
            'name' => 'EscalatedRole',
            'permissions' => [$perms['view_pos_screen']->id, $perms['manage_products']->id],
        ])->assertStatus(403);

        // Decision 2B: Non-Account-Owner cannot grant edit_expenses even if attempting -> 403
        $this->actingAs($delegated, 'sanctum')->postJson('/api/roles', [
            'name' => 'ExpenseEditorUnauthorized',
            'permissions' => [$perms['view_expenses']->id, $perms['edit_expenses']->id],
        ])->assertStatus(403);

        // Decision 2B: Account Owner CAN grant edit_expenses opt-in explicitly -> 201
        $this->actingAs($a['owner'], 'sanctum')->postJson('/api/roles', [
            'name' => 'ExpenseEditorOwnerApproved',
            'permissions' => [$perms['view_expenses']->id, $perms['edit_expenses']->id],
        ])->assertStatus(201);

        // Direct model_has_permissions CANNOT bypass active role bounds for staff
        $delegated->givePermissionTo($perms['manage_products']);
        $this->assertFalse($delegated->fresh()->can('manage_products'));
        $this->actingAs($delegated->fresh(), 'sanctum')->postJson('/api/products', [])->assertStatus(403);

        // Super Admin and Account Owner roles cannot be created or assigned by Store Admin / delegated admin
        $superAdminRole = Role::withoutGlobalScope('tenant')->firstOrCreate(
            ['name' => Role::SUPER_ADMIN, 'guard_name' => 'web', 'tenant_id' => null],
            ['display_name' => 'Super Admin', 'is_system' => true, 'is_active' => true]
        );
        $adminRole = Role::withoutGlobalScope('tenant')->where('name', Role::ADMIN)->firstOrFail();

        $this->actingAs($a['owner'], 'sanctum')->postJson('/api/roles', [
            'name' => 'superadmin',
            'permissions' => [$perms['view_pos_screen']->id],
        ])->assertStatus(403);
        $this->actingAs($a['owner'], 'sanctum')->postJson('/api/roles', [
            'name' => 'Admin',
            'permissions' => [$perms['view_pos_screen']->id],
        ])->assertStatus(403);

        foreach ([$superAdminRole->id, $adminRole->id] as $protectedId) {
            $email = "escalate_{$protectedId}@stockmate.test";
            $this->actingAs($a['owner'], 'sanctum')->postJson('/api/users', [
                'first_name' => 'Escalate',
                'last_name' => 'Attempt',
                'email' => $email,
                'phone' => '1555999' . (1000 + $protectedId),
                'password' => 'Secret@123',
                'confirm_password' => 'Secret@123',
                'role_id' => $protectedId,
                'stores' => [$a['store']->id],
            ])->assertStatus(403);
            $this->assertDatabaseMissing('users', ['email' => $email]);
        }

        // Branch-restricted delegated admin (Store 1 only while Owner has Store 1 & Store 2) cannot create, edit, or delete owner-global roles
        $t2 = 'tenant-p0b-2';
        DB::table('tenants')->insert(['id' => $t2, 'created_at' => now(), 'updated_at' => now()]);
        $store2 = Store::create([
            'name' => 'P0B Store 2',
            'tenant_id' => $t2,
            'user_id' => $a['owner']->id,
            'status' => 1,
        ]);
        UserStore::create(['user_id' => $a['owner']->id, 'store_id' => $store2->id]);

        $ownerGlobalRole = Role::withoutGlobalScope('tenant')->create([
            'name' => 'OwnerGlobalProtected',
            'display_name' => 'OwnerGlobalProtected',
            'guard_name' => 'web',
            'owner_user_id' => $a['owner']->id,
            'store_id' => null,
            'tenant_id' => $a['tenantId'],
            'is_active' => true,
        ]);
        $ownerGlobalRole->givePermissionTo($perms['view_pos_screen']);

        $branchAdminRole = Role::withoutGlobalScope('tenant')->create([
            'name' => 'BranchAdminRole',
            'display_name' => 'BranchAdminRole',
            'guard_name' => 'web',
            'owner_user_id' => $a['owner']->id,
            'store_id' => $a['store']->id,
            'tenant_id' => $a['tenantId'],
            'is_active' => true,
        ]);
        $branchAdminRole->givePermissionTo([
            $perms['view_roles'],
            $perms['create_roles'],
            $perms['edit_roles'],
            $perms['delete_roles'],
            $perms['view_pos_screen'],
        ]);
        $branchAdmin = User::create([
            'first_name' => 'Branch',
            'last_name' => 'Admin',
            'email' => 'branch.admin@stockmate.test',
            'phone' => '15550009999',
            'password' => Hash::make('Secret@123'),
            'email_verified_at' => now(),
            'tenant_id' => $a['tenantId'],
            'status' => 1,
        ]);
        $branchAdmin->syncRoles([$branchAdminRole]);
        UserStore::create(['user_id' => $branchAdmin->id, 'store_id' => $a['store']->id]);

        $this->actingAs($branchAdmin, 'sanctum')->postJson('/api/roles', [
            'name' => 'AttemptedGlobal',
            'permissions' => [$perms['view_pos_screen']->id],
        ])->assertStatus(403);
        $this->actingAs($branchAdmin, 'sanctum')->putJson("/api/roles/{$ownerGlobalRole->id}", [
            'name' => 'TamperedGlobal',
            'permissions' => [$perms['view_pos_screen']->id],
        ])->assertStatus(403);
        $this->actingAs($branchAdmin, 'sanctum')->deleteJson("/api/roles/{$ownerGlobalRole->id}")->assertStatus(403);
        // Same branch-restricted admin CAN create a store-specific role scoped to their authorized store
        $this->actingAs($branchAdmin, 'sanctum')->postJson('/api/roles', [
            'name' => 'ValidBranchRole',
            'store_id' => $a['store']->id,
            'permissions' => [$perms['view_pos_screen']->id],
        ])->assertStatus(201);

        // Direct model_has_permissions on inactive-role user cannot grant access either
        $delegatedRole->update(['is_active' => false]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->assertFalse($delegated->fresh()->can('view_pos_screen'));
        $this->assertFalse($delegated->fresh()->can('manage_products'));
    }

    public function test_role_first_provisioning_validation_legacy_block_and_assignable_subscription_policy(): void
    {
        $perms = $this->seedCanonicalPermissions();
        $adv = $this->createOwner('adv', true);
        $basic = $this->createOwner('basic', false);

        // Create second store under adv
        $t2 = 'tenant-adv-2';
        DB::table('tenants')->insert(['id' => $t2, 'created_at' => now(), 'updated_at' => now()]);
        $store2 = Store::create([
            'name' => 'Adv Store 2',
            'tenant_id' => $t2,
            'user_id' => $adv['owner']->id,
            'status' => 1,
        ]);
        UserStore::create(['user_id' => $adv['owner']->id, 'store_id' => $store2->id]);

        // Inactive role, Archived role, and Store-1-locked role
        $inactiveRole = Role::withoutGlobalScope('tenant')->create([
            'name' => 'InactiveRole', 'display_name' => 'InactiveRole', 'guard_name' => 'web',
            'owner_user_id' => $adv['owner']->id, 'store_id' => null, 'tenant_id' => $adv['tenantId'], 'is_active' => false,
        ]);
        $archivedRole = Role::withoutGlobalScope('tenant')->create([
            'name' => 'ArchivedRole', 'display_name' => 'ArchivedRole', 'guard_name' => 'web',
            'owner_user_id' => $adv['owner']->id, 'store_id' => null, 'tenant_id' => $adv['tenantId'], 'is_active' => true, 'archived_at' => now(),
        ]);
        $store1OnlyRole = Role::withoutGlobalScope('tenant')->create([
            'name' => 'Store1Role', 'display_name' => 'Store1Role', 'guard_name' => 'web',
            'owner_user_id' => $adv['owner']->id, 'store_id' => $adv['store']->id, 'tenant_id' => $adv['tenantId'], 'is_active' => true,
        ]);

        // Missing, null, empty, inactive, archived, and foreign-store roles return 422 & roll back user creation
        $invalidRolePayloads = [
            ['email' => 'missing_role@stockmate.test', 'omit' => true, 'stores' => [$adv['store']->id]],
            ['email' => 'null_role@stockmate.test', 'role_id' => null, 'stores' => [$adv['store']->id]],
            ['email' => 'empty_role@stockmate.test', 'role_id' => '', 'stores' => [$adv['store']->id]],
            ['email' => 'inactive_role@stockmate.test', 'role_id' => $inactiveRole->id, 'stores' => [$adv['store']->id]],
            ['email' => 'archived_role@stockmate.test', 'role_id' => $archivedRole->id, 'stores' => [$adv['store']->id]],
            ['email' => 'foreign_store_role@stockmate.test', 'role_id' => $store1OnlyRole->id, 'stores' => [$store2->id]],
        ];

        foreach ($invalidRolePayloads as $idx => $case) {
            $payload = [
                'first_name' => 'Bad',
                'last_name' => 'User',
                'email' => $case['email'],
                'phone' => '1666000' . (1000 + $idx),
                'password' => 'Secret@123',
                'confirm_password' => 'Secret@123',
                'stores' => $case['stores'],
            ];
            if (empty($case['omit'])) {
                $payload['role_id'] = $case['role_id'];
            }
            $res = $this->actingAs($adv['owner'], 'sanctum')->postJson('/api/users', $payload)->assertStatus(422);
            $this->assertFalse((bool) $res->json('success'));
            $this->assertNotEmpty($res->json('message'));
            $this->assertDatabaseMissing('users', ['email' => $case['email']]);
        }

        // Assignable endpoint on store2 returns all 5 predefined Store role templates even with 0 custom roles on store2 (and excludes Store1Role)
        $advStore2Assignable = $this->actingAs($adv['owner'], 'sanctum')
            ->getJson('/api/roles/assignable?store_id=' . $store2->id)
            ->assertStatus(200);
        $this->assertFalse($advStore2Assignable->json('meta.requires_create_role_first'));
        $this->assertSame('templates_and_custom', $advStore2Assignable->json('meta.mode'));
        $store2RoleNames = collect($advStore2Assignable->json('data'))->pluck('attributes.name')->all();
        $this->assertContains('system_preset_manager', $store2RoleNames);
        $this->assertContains('system_preset_pos_operator', $store2RoleNames);
        $this->assertNotContains('Store1Role', $store2RoleNames);

        // Legacy roleless user stays blocked until authorized admin assigns valid active role
        $legacyUser = User::create([
            'first_name' => 'Legacy',
            'last_name' => 'Roleless',
            'email' => 'legacy.roleless@stockmate.test',
            'phone' => '17770001111',
            'password' => Hash::make('Secret@123'),
            'email_verified_at' => now(),
            'tenant_id' => $adv['tenantId'],
            'status' => 1,
        ]);
        UserStore::create(['user_id' => $legacyUser->id, 'store_id' => $adv['store']->id]);
        $legacyCfg = $this->actingAs($legacyUser, 'sanctum')->getJson('/api/config')->assertStatus(200);
        $this->assertFalse($legacyCfg->json('data.has_role'));
        $this->assertSame('pending', $legacyCfg->json('data.role_status'));
        $this->actingAs($legacyUser, 'sanctum')->getJson('/api/products')->assertStatus(403);

        // Editing legacy roleless user without role_id is blocked (422); assigning Store1Role unblocks them
        $this->actingAs($adv['owner'], 'sanctum')->putJson("/api/users/{$legacyUser->id}", [
            'first_name' => 'Legacy',
            'last_name' => 'Roleless',
            'email' => 'legacy.roleless@stockmate.test',
            'phone' => '17770001111',
            'stores' => [$adv['store']->id],
        ])->assertStatus(422);
        $store1OnlyRole->givePermissionTo($perms['view_products']);
        $this->actingAs($adv['owner'], 'sanctum')->putJson("/api/users/{$legacyUser->id}", [
            'first_name' => 'Legacy',
            'last_name' => 'Roleless',
            'email' => 'legacy.roleless@stockmate.test',
            'phone' => '17770001111',
            'role_id' => $store1OnlyRole->id,
            'stores' => [$adv['store']->id],
        ])->assertStatus(200);
        $this->assertTrue($legacyUser->fresh()->can('view_products'));

        // Lower-tier plan (roles_permission = false): /api/roles stays 403, /api/roles/assignable returns presets & allows provisioning!
        $this->actingAs($basic['owner'], 'sanctum')->getJson('/api/roles')->assertStatus(403);
        $basicAssignable = $this->actingAs($basic['owner'], 'sanctum')->getJson('/api/roles/assignable')->assertStatus(200);
        $this->assertFalse($basicAssignable->json('meta.roles_permission_enabled'));
        $this->assertSame('system_presets', $basicAssignable->json('meta.mode'));
        $presetId = collect($basicAssignable->json('data'))->firstWhere('attributes.name', 'system_preset_pos_operator')['id'];
        $this->actingAs($basic['owner'], 'sanctum')->postJson('/api/users', [
            'first_name' => 'Preset',
            'last_name' => 'Cashier',
            'email' => 'preset.cashier@stockmate.test',
            'phone' => '18880001111',
            'password' => 'Secret@123',
            'confirm_password' => 'Secret@123',
            'role_id' => $presetId,
            'stores' => [$basic['store']->id],
        ])->assertStatus(201);
    }

    public function test_payment_methods_mutations_restricted_to_account_owner_only(): void
    {
        $this->seedCanonicalPermissions();
        Permission::findOrCreate('manage_setting', 'web');
        $adv = $this->createOwner('pmowner', true);

        $delegatedRole = Role::withoutGlobalScope('tenant')->create([
            'name' => 'DelegatedAdminWithSetting',
            'display_name' => 'Delegated Admin',
            'guard_name' => 'web',
            'owner_user_id' => $adv['owner']->id,
            'tenant_id' => $adv['tenantId'],
            'is_active' => true,
        ]);
        $delegatedRole->syncPermissions(['manage_setting', 'view_pos_screen']);

        $delegatedUser = User::create([
            'first_name' => 'Delegated',
            'last_name' => 'Admin',
            'email' => 'delegated.pm@stockmate.test',
            'phone' => '19990001111',
            'password' => Hash::make('Secret@123'),
            'email_verified_at' => now(),
            'tenant_id' => $adv['tenantId'],
            'status' => 1,
        ]);
        UserStore::create(['user_id' => $delegatedUser->id, 'store_id' => $adv['store']->id]);
        $delegatedUser->assignRole($delegatedRole);

        // Account Owner CAN create, read, update, and toggle payment methods
        $created = $this->actingAs($adv['owner'], 'sanctum')
            ->postJson('/api/payment-methods', ['name' => 'bKash'])
            ->assertStatus(201);
        $pmId = $created->json('data.id');

        $this->actingAs($adv['owner'], 'sanctum')
            ->getJson('/api/payment-methods/' . $pmId)
            ->assertStatus(200);

        $this->actingAs($adv['owner'], 'sanctum')
            ->putJson('/api/payment-methods/' . $pmId, ['name' => 'bKash Merchant'])
            ->assertStatus(200);

        // Delegated staff WITH manage_setting CAN read index list for POS/checkout,
        // but CANNOT show/create/update/delete/status-change payment methods (403)
        $this->actingAs($delegatedUser, 'sanctum')
            ->getJson('/api/payment-methods')
            ->assertStatus(200);

        $this->actingAs($delegatedUser, 'sanctum')
            ->getJson('/api/payment-methods/' . $pmId)
            ->assertStatus(403);

        $this->actingAs($delegatedUser, 'sanctum')
            ->postJson('/api/payment-methods', ['name' => 'Nagad'])
            ->assertStatus(403);

        $this->actingAs($delegatedUser, 'sanctum')
            ->putJson('/api/payment-methods/' . $pmId, ['name' => 'Hacked'])
            ->assertStatus(403);

        $this->actingAs($delegatedUser, 'sanctum')
            ->postJson('/api/payment-methods/status-change/' . $pmId)
            ->assertStatus(403);

        $this->actingAs($delegatedUser, 'sanctum')
            ->deleteJson('/api/payment-methods/' . $pmId)
            ->assertStatus(403);
    }
}
