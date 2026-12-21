<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\PlanFeature;
use App\Models\Role;
use App\Models\Store;
use App\Models\Subscription;
use App\Models\User;
use App\Models\UserStore;
use App\Services\Rbac\RoleResolutionService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ProductionCrossStoreRoleRemediationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (DB::getDriverName() !== 'sqlite') {
            $this->markTestSkipped('ProductionCrossStoreRoleRemediationTest uses isolated sqlite :memory:.');
        }

        $this->buildSqliteSchema();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function buildSqliteSchema(): void
    {
        Schema::dropAllTables();

        Schema::create('languages', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('iso_code', 191)->unique();
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });
        DB::table('languages')->insert([
            'id' => 1,
            'name' => 'English',
            'iso_code' => 'en',
            'is_default' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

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

        Schema::create('personal_access_tokens', function (Blueprint $table) {
            $table->id();
            $table->morphs('tokenable');
            $table->string('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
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

        Schema::create('brands', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->timestamps();
        });
    }

    private function seedProductionLikeFixture(): array
    {
        $perms = [];
        foreach (['view_brands', 'view_pos_screen', 'view_users', 'create_users', 'edit_users', 'manage_users', 'view_units', 'manage_brands', 'view_operational_reports'] as $name) {
            $perm = new Permission();
            $perm->name = $name;
            $perm->display_name = ucwords(str_replace('_', ' ', $name));
            $perm->guard_name = 'web';
            $perm->save();
            $perms[$name] = $perm;
        }

        $superRole = Role::withoutGlobalScope('tenant')->create([
            'id' => 1,
            'name' => Role::SUPER_ADMIN,
            'display_name' => 'Superadmin',
            'guard_name' => 'web',
            'tenant_id' => null,
            'is_system' => true,
            'is_active' => true,
        ]);

        $adminRole = Role::withoutGlobalScope('tenant')->create([
            'id' => 2,
            'name' => Role::ADMIN,
            'display_name' => 'Admin',
            'guard_name' => 'web',
            'tenant_id' => null,
            'is_system' => true,
            'is_active' => true,
        ]);
        $adminRole->syncPermissions(Permission::all());

        $superAdmin = User::create([
            'id' => 1,
            'first_name' => 'Super',
            'last_name' => 'Admin',
            'email' => 'sa@stockmate.test',
            'phone' => '1000000001',
            'password' => Hash::make('Password@123'),
            'email_verified_at' => now(),
            'tenant_id' => null,
            'status' => 1,
        ]);
        $superAdmin->assignRole($superRole);

        // Owner A (stores 474, 475, 476) + Owner B (stores 1062, 1063)
        foreach (['t_474' => 474, 't_475' => 475, 't_476' => 476, 't_1062' => 1062, 't_1063' => 1063] as $tid => $sid) {
            DB::table('tenants')->insert(['id' => $tid, 'store_id' => $sid, 'created_at' => now(), 'updated_at' => now()]);
        }

        $ownerA = User::create([
            'id' => 2,
            'first_name' => 'Owner',
            'last_name' => 'A',
            'email' => 'owner.a@stockmate.test',
            'phone' => '1000000002',
            'password' => Hash::make('Password@123'),
            'email_verified_at' => now(),
            'tenant_id' => 't_474',
            'status' => 1,
        ]);
        $ownerA->assignRole($adminRole);

        $ownerB = User::create([
            'id' => 3,
            'first_name' => 'Owner',
            'last_name' => 'B',
            'email' => 'owner.b@stockmate.test',
            'phone' => '1000000003',
            'password' => Hash::make('Password@123'),
            'email_verified_at' => now(),
            'tenant_id' => 't_1062',
            'status' => 1,
        ]);
        $ownerB->assignRole($adminRole);

        $store474 = Store::create(['id' => 474, 'name' => 'Store 474', 'tenant_id' => 't_474', 'user_id' => $ownerA->id, 'status' => 1]);
        $store475 = Store::create(['id' => 475, 'name' => 'Store 475', 'tenant_id' => 't_475', 'user_id' => $ownerA->id, 'status' => 1]);
        $store476 = Store::create(['id' => 476, 'name' => 'Store 476', 'tenant_id' => 't_476', 'user_id' => $ownerA->id, 'status' => 1]);
        $store1062 = Store::create(['id' => 1062, 'name' => 'Store 1062', 'tenant_id' => 't_1062', 'user_id' => $ownerB->id, 'status' => 1]);
        $store1063 = Store::create(['id' => 1063, 'name' => 'Store 1063', 'tenant_id' => 't_1063', 'user_id' => $ownerB->id, 'status' => 1]);

        foreach ([$store474, $store475, $store476] as $s) {
            UserStore::create(['user_id' => $ownerA->id, 'store_id' => $s->id]);
        }
        foreach ([$store1062, $store1063] as $s) {
            UserStore::create(['user_id' => $ownerB->id, 'store_id' => $s->id]);
        }

        $plan = Plan::create(['name' => 'Pro', 'price' => 10, 'frequency' => Plan::MONTHLY, 'no_of_stores' => 10]);
        PlanFeature::create([
            'plan_id' => $plan->id,
            'pos_management' => true,
            'reports' => true,
            'emails_support' => true,
            'sms_support' => true,
            'inventory_management' => true,
            'adjustments' => true,
            'roles_permission' => true,
        ]);
        foreach ([$ownerA, $ownerB] as $owner) {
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
        }

        // Custom roles created before P0 ownership backfill (owner_user_id = NULL, store_id = NULL)
        $role474 = Role::withoutGlobalScope('tenant')->create([
            'name' => 'StaffRole474',
            'display_name' => 'StaffRole474',
            'guard_name' => 'web',
            'tenant_id' => 't_474',
            'owner_user_id' => null,
            'store_id' => null,
            'is_active' => true,
        ]);
        $role474->syncPermissions([$perms['view_brands']->id, $perms['view_pos_screen']->id]);

        $role1062 = Role::withoutGlobalScope('tenant')->create([
            'name' => 'MultiStoreRole1062',
            'display_name' => 'MultiStoreRole1062',
            'guard_name' => 'web',
            'tenant_id' => 't_1062',
            'owner_user_id' => null,
            'store_id' => null,
            'is_active' => true,
        ]);
        $role1062->syncPermissions([$perms['view_brands']->id, $perms['view_pos_screen']->id]);

        // Unaffected staff matched to store 474
        $matchedStaff = User::create([
            'id' => 400,
            'first_name' => 'Matched',
            'last_name' => 'Staff474',
            'email' => 'matched474@stockmate.test',
            'phone' => '1000000400',
            'password' => Hash::make('Password@123'),
            'email_verified_at' => now(),
            'tenant_id' => 't_474',
            'status' => 1,
        ]);
        $matchedStaff->assignRole($role474);
        UserStore::create(['user_id' => $matchedStaff->id, 'store_id' => $store474->id]);

        // Four mismatched staff users (549, 550, 553, 554) in stores 475/476 holding role474
        $affectedGroupA = [];
        foreach ([549 => $store475, 550 => $store475, 553 => $store476, 554 => $store476] as $uid => $st) {
            $u = User::create([
                'id' => $uid,
                'first_name' => 'Staff',
                'last_name' => (string) $uid,
                'email' => "u{$uid}@stockmate.test",
                'phone' => (string) (1000000000 + $uid),
                'password' => Hash::make('Password@123'),
                'email_verified_at' => now(),
                'tenant_id' => $st->tenant_id,
                'status' => 1,
            ]);
            $u->assignRole($role474);
            UserStore::create(['user_id' => $u->id, 'store_id' => $st->id]);
            $affectedGroupA[$uid] = $u;
        }

        // User 1161: multi-store (1062 & 1063), active in 1063, holding role1062
        $user1161 = User::create([
            'id' => 1161,
            'first_name' => 'Multi',
            'last_name' => '1161',
            'email' => 'u1161@stockmate.test',
            'phone' => '1000001161',
            'password' => Hash::make('Password@123'),
            'email_verified_at' => now(),
            'tenant_id' => 't_1063',
            'status' => 1,
        ]);
        $user1161->assignRole($role1062);
        UserStore::create(['user_id' => $user1161->id, 'store_id' => $store1062->id]);
        UserStore::create(['user_id' => $user1161->id, 'store_id' => $store1063->id]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return compact(
            'superAdmin',
            'ownerA',
            'ownerB',
            'store474',
            'store475',
            'store476',
            'store1062',
            'store1063',
            'role474',
            'role1062',
            'matchedStaff',
            'affectedGroupA',
            'user1161'
        );
    }

    public function test_unremediated_000001_locks_out_all_five_same_owner_cross_store_staff_but_preserves_superadmin_admin_and_matched_staff(): void
    {
        $f = $this->seedProductionLikeFixture();
        $resolver = app(RoleResolutionService::class);

        foreach ([549, 550, 553, 554] as $uid) {
            $user = $f['affectedGroupA'][$uid];
            $resolved = $resolver->resolveEffectiveRole($user->fresh());
            $this->assertFalse($resolved['has_role'], "User {$uid} should fail pre-backfill without owner_user_id");
            $this->assertSame('STORE_ROLE_MISMATCH', $resolved['block_reason']);

            $login = $this->postJson('/api/login', ['email' => $user->email, 'password' => 'Password@123'])->assertStatus(200);
            $this->assertFalse($login->json('data.has_role'));
            $this->assertSame('STORE_ROLE_MISMATCH', $login->json('data.role_block_reason'));

            $this->actingAs($user->fresh(), 'sanctum')->getJson('/api/brands')->assertStatus(403);
            $this->actingAs($user->fresh(), 'sanctum')->getJson('/api/units')->assertStatus(403)
                ->assertJsonPath('error_code', 'ROLE_ASSIGNMENT_PENDING')
                ->assertJsonPath('block_reason', 'STORE_ROLE_MISMATCH');
        }

        // Multi-store User 1161 is also locked out on active store 1063 before ownership remediation
        $res1161 = $resolver->resolveEffectiveRole($f['user1161']->fresh());
        $this->assertFalse($res1161['has_role']);
        $this->assertSame('STORE_ROLE_MISMATCH', $res1161['block_reason']);
        $this->actingAs($f['user1161']->fresh(), 'sanctum')->getJson('/api/units')->assertStatus(403)
            ->assertJsonPath('error_code', 'ROLE_ASSIGNMENT_PENDING')
            ->assertJsonPath('block_reason', 'STORE_ROLE_MISMATCH');

        // Superadmin, Admin, and unaffected matched staff work cleanly
        $this->postJson('/api/login', ['email' => $f['superAdmin']->email, 'password' => 'Password@123'])
            ->assertStatus(200)->assertJsonPath('data.has_role', true);
        $this->actingAs($f['superAdmin']->fresh(), 'sanctum')->getJson('/api/config')
            ->assertStatus(200)->assertJsonPath('data.resolved_from', 'superadmin');

        $this->postJson('/api/login', ['email' => $f['ownerA']->email, 'password' => 'Password@123'])
            ->assertStatus(200)->assertJsonPath('data.has_role', true);
        $this->actingAs($f['ownerA']->fresh(), 'sanctum')->getJson('/api/brands')->assertStatus(200);

        $this->postJson('/api/login', ['email' => $f['matchedStaff']->email, 'password' => 'Password@123'])
            ->assertStatus(200)->assertJsonPath('data.has_role', true);
        $this->actingAs($f['matchedStaff']->fresh(), 'sanctum')->getJson('/api/brands')->assertStatus(200);
    }

    public function test_store_specific_role_scope_breaks_multistore_1161_switching_and_user_update_validation(): void
    {
        $f = $this->seedProductionLikeFixture();

        // Locking role1062 to store_id = 1062 breaks 1161 on active store 1063
        $f['role1062']->update([
            'owner_user_id' => $f['ownerB']->id,
            'store_id' => $f['store1062']->id,
        ]);

        $res1063 = app(RoleResolutionService::class)->resolveEffectiveRole($f['user1161']->fresh());
        $this->assertFalse($res1063['has_role']);
        $this->assertSame('STORE_ROLE_MISMATCH', $res1063['block_reason']);

        // While stuck on 1063, EnsureActiveRole blocks even change-store/1062 (403 ROLE_ASSIGNMENT_PENDING)
        $this->actingAs($f['user1161']->fresh(), 'sanctum')->postJson('/api/change-store/' . $f['store1062']->id)
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'ROLE_ASSIGNMENT_PENDING')
            ->assertJsonPath('block_reason', 'STORE_ROLE_MISMATCH');

        // Even when active store starts on 1062, switching to 1063 is blocked (403) because role is locked to 1062
        $f['user1161']->update(['tenant_id' => $f['store1062']->tenant_id]);
        $this->actingAs($f['user1161']->fresh(), 'sanctum')->postJson('/api/change-store/' . $f['store1063']->id)->assertStatus(403);

        // Editing multi-store user 1161 via API with a store-specific role fails validation (422)
        $this->actingAs($f['ownerB'], 'sanctum')->putJson('/api/users/' . $f['user1161']->id, [
            'first_name' => 'Multi',
            'last_name' => '1161',
            'email' => $f['user1161']->email,
            'phone' => $f['user1161']->phone,
            'role_id' => $f['role1062']->id,
            'stores' => [$f['store1062']->id, $f['store1063']->id],
        ])->assertStatus(422);
    }

    public function test_owner_global_backfill_restores_all_five_users_and_preserves_multistore_switching_and_store_isolation(): void
    {
        $f = $this->seedProductionLikeFixture();

        // Safe ownership backfill via actual 000004 migration (keep original role IDs, permissions, model_has_roles, and user_stores untouched)
        // Add a strictly single-store Owner C role to verify single-store preservation alongside multi-store Owner-Global conversion
        DB::table('tenants')->insert(['id' => 't_900', 'store_id' => 900, 'created_at' => now(), 'updated_at' => now()]);
        $ownerC = User::create([
            'id' => 90,
            'first_name' => 'Owner',
            'last_name' => 'C',
            'email' => 'owner.c@stockmate.test',
            'phone' => '1000000090',
            'password' => Hash::make('Password@123'),
            'email_verified_at' => now(),
            'tenant_id' => 't_900',
            'status' => 1,
        ]);
        $ownerC->assignRole(Role::ADMIN);
        $store900 = Store::create(['id' => 900, 'name' => 'Store 900', 'tenant_id' => 't_900', 'user_id' => $ownerC->id, 'status' => 1]);
        UserStore::create(['user_id' => $ownerC->id, 'store_id' => $store900->id]);
        $singleStoreRole = Role::withoutGlobalScope('tenant')->create([
            'name' => 'SingleStore900',
            'display_name' => 'SingleStore900',
            'guard_name' => 'web',
            'tenant_id' => 't_900',
            'owner_user_id' => null,
            'store_id' => null,
            'is_active' => true,
        ]);
        $singleStoreRole->givePermissionTo('view_brands');
        $singleStaff = User::create([
            'id' => 901,
            'first_name' => 'Single',
            'last_name' => '901',
            'email' => 'u901@stockmate.test',
            'phone' => '1000000901',
            'password' => Hash::make('Password@123'),
            'email_verified_at' => now(),
            'tenant_id' => 't_900',
            'status' => 1,
        ]);
        $singleStaff->assignRole($singleStoreRole);
        UserStore::create(['user_id' => $singleStaff->id, 'store_id' => $store900->id]);

        $migration = require database_path('migrations/2026_12_20_000004_backfill_verified_custom_role_ownership.php');
        $migration->up();

        // Multi-store shared same-owner roles became Owner-Global (store_id = NULL)
        $role474After = $f['role474']->fresh();
        $role1062After = $f['role1062']->fresh();
        $singleAfter = $singleStoreRole->fresh();
        $this->assertSame((int) $f['ownerA']->id, (int) $role474After->owner_user_id);
        $this->assertNull($role474After->store_id);
        $this->assertSame((int) $f['ownerB']->id, (int) $role1062After->owner_user_id);
        $this->assertNull($role1062After->store_id);

        // Strictly single-store role remained store-specific ($store900->id)
        $this->assertSame((int) $ownerC->id, (int) $singleAfter->owner_user_id);
        $this->assertSame((int) $store900->id, (int) $singleAfter->store_id);

        // Audit snapshot & applied records created; idempotent second run inserts no duplicate updates
        $this->assertDatabaseHas('rbac_audit_logs', ['event_type' => 'role_ownership_backfill_snapshot']);
        $snapshotCountBefore = DB::table('rbac_audit_logs')->where('event_type', 'role_ownership_backfill_snapshot')->count();
        $migration->up();
        $this->assertSame($snapshotCountBefore, DB::table('rbac_audit_logs')->where('event_type', 'role_ownership_backfill_snapshot')->count());

        // Users 549, 550 (store 475) and 553, 554 (store 476) work in their assigned stores and stay isolated from store 474 and Owner B
        foreach ([549 => $f['store475'], 550 => $f['store475'], 553 => $f['store476'], 554 => $f['store476']] as $uid => $assignedStore) {
            $user = $f['affectedGroupA'][$uid]->fresh();
            $login = $this->postJson('/api/login', ['email' => $user->email, 'password' => 'Password@123'])->assertStatus(200);
            $this->assertTrue($login->json('data.has_role'));
            $this->assertContains('view_brands', $login->json('data.permissions'));

            $cfg = $this->actingAs($user, 'sanctum')->getJson('/api/config')->assertStatus(200);
            $this->assertTrue($cfg->json('data.has_role'));
            $this->assertSame('owner_global', $cfg->json('data.resolved_from'));

            $this->actingAs($user, 'sanctum')->getJson('/api/brands')->assertStatus(200);
            // Cannot switch into unlinked same-owner Store 474 or cross-owner Store 1062
            $this->actingAs($user, 'sanctum')->postJson('/api/change-store/' . $f['store474']->id)->assertStatus(403);
            $this->actingAs($user, 'sanctum')->postJson('/api/change-store/' . $f['store1062']->id)->assertStatus(403);
            $this->assertSame($assignedStore->tenant_id, $user->fresh()->tenant_id);
        }

        // User 1161 works in Store 1063, switches cleanly to Store 1062 and back to Store 1063, and remains blocked from Owner A
        $u1161 = $f['user1161']->fresh();
        $login1161 = $this->postJson('/api/login', ['email' => $u1161->email, 'password' => 'Password@123'])->assertStatus(200);
        $this->assertTrue($login1161->json('data.has_role'));

        $cfg1063 = $this->actingAs($u1161, 'sanctum')->getJson('/api/config')->assertStatus(200);
        $this->assertTrue($cfg1063->json('data.has_role'));
        $this->assertSame('owner_global', $cfg1063->json('data.resolved_from'));
        $this->actingAs($u1161, 'sanctum')->getJson('/api/brands')->assertStatus(200);

        $this->actingAs($u1161, 'sanctum')->postJson('/api/change-store/' . $f['store1062']->id)->assertStatus(200);
        $this->assertSame('t_1062', $u1161->fresh()->tenant_id);
        $this->actingAs($u1161->fresh(), 'sanctum')->getJson('/api/config')
            ->assertStatus(200)->assertJsonPath('data.has_role', true)->assertJsonPath('data.resolved_from', 'owner_global');
        $this->actingAs($u1161->fresh(), 'sanctum')->getJson('/api/brands')->assertStatus(200);

        $this->actingAs($u1161->fresh(), 'sanctum')->postJson('/api/change-store/' . $f['store1063']->id)->assertStatus(200);
        $this->assertSame('t_1063', $u1161->fresh()->tenant_id);
        $this->actingAs($u1161->fresh(), 'sanctum')->postJson('/api/change-store/' . $f['store474']->id)->assertStatus(403);

        // Editing User 1161 via API keeps both stores and existing owner-global role cleanly
        $this->actingAs($f['ownerB'], 'sanctum')->putJson('/api/users/' . $u1161->id, [
            'first_name' => 'Multi',
            'last_name' => '1161',
            'email' => $u1161->email,
            'phone' => $u1161->phone,
            'role_id' => $f['role1062']->id,
            'stores' => [$f['store1062']->id, $f['store1063']->id],
        ])->assertStatus(200);

        // Single-store staff 901 resolves from store_specific
        $this->actingAs($singleStaff->fresh(), 'sanctum')->getJson('/api/config')
            ->assertStatus(200)->assertJsonPath('data.has_role', true)->assertJsonPath('data.resolved_from', 'store_specific');

        // Admin store switching + unaffected matched staff + Superadmin continue working cleanly
        $this->actingAs($f['ownerA'], 'sanctum')->postJson('/api/change-store/' . $f['store475']->id)->assertStatus(200);
        $this->actingAs($f['ownerA']->fresh(), 'sanctum')->getJson('/api/config')
            ->assertStatus(200)->assertJsonPath('data.has_role', true)->assertJsonPath('data.resolved_from', 'admin');
        $this->actingAs($f['matchedStaff']->fresh(), 'sanctum')->getJson('/api/brands')->assertStatus(200);
        $this->actingAs($f['superAdmin']->fresh(), 'sanctum')->getJson('/api/config')
            ->assertStatus(200)->assertJsonPath('data.resolved_from', 'superadmin');

        // Rollback via down() cleanly restores NULL ownership without altering role IDs or pivots
        $migration->down();
        $this->assertNull($f['role474']->fresh()->owner_user_id);
        $this->assertNull($f['role474']->fresh()->store_id);
        $this->assertNull($singleStoreRole->fresh()->owner_user_id);
        $this->assertNull($singleStoreRole->fresh()->store_id);
        $this->assertDatabaseHas('rbac_audit_logs', ['event_type' => 'role_ownership_backfill_reverted']);
    }

    public function test_migration_000004_skips_collisions_cross_owner_and_orphans_safely_and_fails_on_missing_schema(): void
    {
        $f = $this->seedProductionLikeFixture();

        // Candidate collision: two roles with same case-insensitive name under Owner A both spanning multiple stores -> skipped safely
        $dup1 = Role::withoutGlobalScope('tenant')->create([
            'name' => 'DuplicateCashier',
            'display_name' => 'DuplicateCashier',
            'guard_name' => 'web',
            'tenant_id' => 't_474',
            'owner_user_id' => null,
            'store_id' => null,
        ]);
        $uDup1 = User::create([
            'id' => 910, 'first_name' => 'D1', 'last_name' => 'U', 'email' => 'd1@stockmate.test',
            'phone' => '1000000910', 'password' => Hash::make('Password@123'), 'email_verified_at' => now(),
            'tenant_id' => 't_475', 'status' => 1,
        ]);
        $uDup1->assignRole($dup1);

        $dup2 = Role::withoutGlobalScope('tenant')->create([
            'name' => 'duplicatecashier',
            'display_name' => 'duplicatecashier',
            'guard_name' => 'web',
            'tenant_id' => 't_475',
            'owner_user_id' => null,
            'store_id' => null,
        ]);
        $uDup2 = User::create([
            'id' => 911, 'first_name' => 'D2', 'last_name' => 'U', 'email' => 'd2@stockmate.test',
            'phone' => '1000000911', 'password' => Hash::make('Password@123'), 'email_verified_at' => now(),
            'tenant_id' => 't_476', 'status' => 1,
        ]);
        $uDup2->assignRole($dup2);

        // Cross-owner anomaly + orphaned tenant role -> skipped safely
        $crossRole = Role::withoutGlobalScope('tenant')->create([
            'name' => 'CrossOwnerRole',
            'display_name' => 'CrossOwnerRole',
            'guard_name' => 'web',
            'tenant_id' => 't_474',
            'owner_user_id' => null,
            'store_id' => null,
        ]);
        $uCross = User::create([
            'id' => 912, 'first_name' => 'C', 'last_name' => 'U', 'email' => 'cross@stockmate.test',
            'phone' => '1000000912', 'password' => Hash::make('Password@123'), 'email_verified_at' => now(),
            'tenant_id' => 't_1062', 'status' => 1,
        ]);
        $uCross->assignRole($crossRole);

        $orphanRole = Role::withoutGlobalScope('tenant')->create([
            'name' => 'OrphanTenantRole',
            'display_name' => 'OrphanTenantRole',
            'guard_name' => 'web',
            'tenant_id' => 't_nonexistent',
            'owner_user_id' => null,
            'store_id' => null,
        ]);

        $migration = require database_path('migrations/2026_12_20_000004_backfill_verified_custom_role_ownership.php');
        $migration->up();

        // Valid roles still succeed while colliding, cross-owner, and orphan roles stay untouched & logged
        $this->assertSame((int) $f['ownerA']->id, (int) $f['role474']->fresh()->owner_user_id);
        $this->assertNull($dup1->fresh()->owner_user_id);
        $this->assertNull($dup2->fresh()->owner_user_id);
        $this->assertNull($crossRole->fresh()->owner_user_id);
        $this->assertNull($orphanRole->fresh()->owner_user_id);
        $this->assertSame(4, DB::table('rbac_audit_logs')->where('event_type', 'role_ownership_backfill_skipped')->count());

        // Missing prerequisite schema throws RuntimeException cleanly
        Schema::table('roles', function (Blueprint $table) {
            $table->dropColumn('owner_user_id');
        });
        $this->expectException(\RuntimeException::class);
        $migration->up();
    }
}
