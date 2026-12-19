<?php

namespace Tests\Feature;

use App\Models\Currency;
use App\Models\Plan;
use App\Models\Role;
use App\Models\Store;
use App\Models\Subscription;
use App\Models\User;
use App\Models\UserStore;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class UserRoleAndLoginRegressionTest extends TestCase
{
    use DatabaseTransactions;

    private string $token;
    private string $tenantId;
    private string $otherTenantId;
    private User $admin;
    private User $otherAdmin;
    private Store $store;
    private Store $otherStore;
    private Role $cashierRole;
    private Role $otherTenantRole;

    protected function setUp(): void
    {
        parent::setUp();

        $this->token = Str::lower(Str::random(8));
        $this->tenantId = 'role_t1_' . $this->token;
        $this->otherTenantId = 'role_t2_' . $this->token;

        DB::table('tenants')->insert([
            ['id' => $this->tenantId, 'store_id' => 'role_s1_' . $this->token, 'created_at' => now(), 'updated_at' => now(), 'data' => '{}'],
            ['id' => $this->otherTenantId, 'store_id' => 'role_s2_' . $this->token, 'created_at' => now(), 'updated_at' => now(), 'data' => '{}'],
        ]);

        $adminRole = Role::withoutGlobalScopes()->where('name', Role::ADMIN)->firstOrFail();
        foreach (['manage_users', 'view_users', 'create_users', 'edit_users', 'delete_users', 'manage_roles', 'manage_dashboard', 'manage_sale', 'manage_reports'] as $permName) {
            $perm = Permission::firstOrCreate(['name' => $permName, 'guard_name' => 'web']);
            if (! $adminRole->hasPermissionTo($perm)) {
                $adminRole->givePermissionTo($perm);
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->admin = User::create([
            'first_name' => 'RoleAdmin',
            'last_name' => 'One',
            'email' => "role.admin1.{$this->token}@stockmate.test",
            'email_verified_at' => now(),
            'phone' => (string) random_int(1000000000, 9999999999),
            'password' => Hash::make('Password123!'),
            'tenant_id' => $this->tenantId,
            'status' => 1,
        ]);
        $this->admin->assignRole(Role::ADMIN);

        $this->otherAdmin = User::create([
            'first_name' => 'RoleAdmin',
            'last_name' => 'Two',
            'email' => "role.admin2.{$this->token}@stockmate.test",
            'email_verified_at' => now(),
            'phone' => (string) random_int(1000000000, 9999999999),
            'password' => Hash::make('Password123!'),
            'tenant_id' => $this->otherTenantId,
            'status' => 1,
        ]);
        $this->otherAdmin->assignRole(Role::ADMIN);

        $this->store = Store::create([
            'name' => 'Role Store 1 ' . $this->token,
            'tenant_id' => $this->tenantId,
            'user_id' => $this->admin->id,
            'status' => 1,
        ]);
        $this->otherStore = Store::create([
            'name' => 'Role Store 2 ' . $this->token,
            'tenant_id' => $this->otherTenantId,
            'user_id' => $this->otherAdmin->id,
            'status' => 1,
        ]);
        UserStore::create(['user_id' => $this->admin->id, 'store_id' => $this->store->id]);
        UserStore::create(['user_id' => $this->otherAdmin->id, 'store_id' => $this->otherStore->id]);

        $currency = Currency::first();
        $plan = Plan::create([
            'name' => 'Role Plan ' . $this->token,
            'price' => 0,
            'frequency' => Plan::MONTHLY,
            'currency_id' => $currency->id,
            'no_of_stores' => 5,
            'trial_days' => 0,
            'assign_while_register' => 0,
        ]);
        foreach ([$this->admin, $this->otherAdmin] as $owner) {
            Subscription::create([
                'user_id' => $owner->id,
                'plan_id' => $plan->id,
                'status' => Subscription::ACTIVE,
                'start_date' => Carbon::now()->subDay(),
                'end_date' => Carbon::now()->addDays(30),
                'payable_amount' => 0,
                'plan_amount' => 0,
            ]);
        }

        $this->cashierRole = Role::withoutGlobalScopes()->create([
            'name' => 'role_cashier_' . $this->token,
            'display_name' => 'Cashier',
            'guard_name' => 'web',
            'tenant_id' => $this->tenantId,
        ]);
        foreach (['manage_sale', 'manage_pos_screen'] as $permName) {
            $perm = Permission::firstOrCreate(['name' => $permName, 'guard_name' => 'web']);
            $this->cashierRole->givePermissionTo($perm);
        }

        $this->otherTenantRole = Role::withoutGlobalScopes()->create([
            'name' => 'role_other_' . $this->token,
            'display_name' => 'Other',
            'guard_name' => 'web',
            'tenant_id' => $this->otherTenantId,
        ]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** @test */
    public function user_creation_requires_valid_non_admin_role_and_blocks_missing_invalid_or_privileged_roles(): void
    {
        Sanctum::actingAs($this->admin);

        // 1. Missing role_id -> 422 validation error, user NOT created
        $missingEmail = "norole.{$this->token}@stockmate.test";
        $this->postJson('/api/users', [
            'first_name' => 'No',
            'last_name' => 'Role',
            'email' => $missingEmail,
            'phone' => (string) random_int(1000000000, 9999999999),
            'password' => 'Secret@123',
            'confirm_password' => 'Secret@123',
            'stores' => (string) $this->store->id,
        ])->assertStatus(422);
        $this->assertDatabaseMissing('users', ['email' => $missingEmail]);

        // 2. Empty string / null role_id -> 422
        $this->postJson('/api/users', [
            'first_name' => 'Empty',
            'last_name' => 'Role',
            'email' => $missingEmail,
            'phone' => (string) random_int(1000000000, 9999999999),
            'password' => 'Secret@123',
            'confirm_password' => 'Secret@123',
            'role_id' => '',
            'stores' => (string) $this->store->id,
        ])->assertStatus(422);
        $this->assertDatabaseMissing('users', ['email' => $missingEmail]);

        // 3. Invalid role_id -> 422
        $this->postJson('/api/users', [
            'first_name' => 'Bad',
            'last_name' => 'Role',
            'email' => $missingEmail,
            'phone' => (string) random_int(1000000000, 9999999999),
            'password' => 'Secret@123',
            'confirm_password' => 'Secret@123',
            'role_id' => 99999999,
            'stores' => (string) $this->store->id,
        ])->assertStatus(422);

        // 4. Attempting to assign ADMIN or SUPER_ADMIN role -> 403
        $adminRoleId = Role::withoutGlobalScope('tenant')->where('name', Role::ADMIN)->value('id');
        $superAdminRoleId = Role::withoutGlobalScope('tenant')->where('name', Role::SUPER_ADMIN)->value('id');
        foreach ([$adminRoleId, $superAdminRoleId] as $privRoleId) {
            $this->postJson('/api/users', [
                'first_name' => 'Priv',
                'last_name' => 'Attempt',
                'email' => "priv.{$privRoleId}.{$this->token}@stockmate.test",
                'phone' => (string) random_int(1000000000, 9999999999),
                'password' => 'Secret@123',
                'confirm_password' => 'Secret@123',
                'role_id' => $privRoleId,
                'stores' => (string) $this->store->id,
            ])->assertStatus(403);
        }

        // 5. Cross-tenant role assignment -> 403
        $this->postJson('/api/users', [
            'first_name' => 'Cross',
            'last_name' => 'Tenant',
            'email' => "cross.{$this->token}@stockmate.test",
            'phone' => (string) random_int(1000000000, 9999999999),
            'password' => 'Secret@123',
            'confirm_password' => 'Secret@123',
            'role_id' => $this->otherTenantRole->id,
            'stores' => (string) $this->store->id,
        ])->assertStatus(403);

        // 6. Valid tenant non-admin role succeeds (201)
        $validEmail = "valid.cashier.{$this->token}@stockmate.test";
        $createResp = $this->postJson('/api/users', [
            'first_name' => 'Valid',
            'last_name' => 'Cashier',
            'email' => $validEmail,
            'phone' => (string) random_int(1000000000, 9999999999),
            'password' => 'Secret@123',
            'confirm_password' => 'Secret@123',
            'role_id' => $this->cashierRole->id,
            'stores' => (string) $this->store->id,
        ])->assertStatus(201);
        $this->assertSame($this->cashierRole->name, $createResp->json('data.attributes.role.name'));
    }

    /** @test */
    public function legacy_user_without_role_logs_in_safely_with_no_permissions_and_is_blocked_from_privileged_apis(): void
    {
        // Simulate legacy user without any role (both with tenant and without tenant)
        $rolelessWithTenant = User::create([
            'first_name' => 'Legacy',
            'last_name' => 'NoRole',
            'email' => "legacy.norole.{$this->token}@stockmate.test",
            'email_verified_at' => now(),
            'phone' => (string) random_int(1000000000, 9999999999),
            'password' => Hash::make('Password123!'),
            'tenant_id' => $this->tenantId,
            'status' => 1,
        ]);

        $rolelessNoTenant = User::create([
            'first_name' => 'Orphan',
            'last_name' => 'NoRole',
            'email' => "orphan.norole.{$this->token}@stockmate.test",
            'email_verified_at' => now(),
            'phone' => (string) random_int(1000000000, 9999999999),
            'password' => Hash::make('Password123!'),
            'tenant_id' => null,
            'status' => 1,
        ]);

        // 1. Login returns clean payload with has_role: false, roles: null, permissions: []
        $loginResp = $this->postJson('/api/login', [
            'email' => $rolelessWithTenant->email,
            'password' => 'Password123!',
        ])->assertStatus(200);
        $this->assertNull($loginResp->json('data.roles'));
        $this->assertFalse((bool) $loginResp->json('data.has_role'));
        $this->assertSame([], $loginResp->json('data.permissions'));

        // 2. /api/config succeeds without 500 crash for BOTH tenant and tenant-less roleless users
        foreach ([$rolelessWithTenant, $rolelessNoTenant] as $u) {
            Sanctum::actingAs($u);
            $cfg = $this->getJson('/api/config')->assertStatus(200);
            $this->assertFalse((bool) $cfg->json('data.has_role'));
            $this->assertSame([], $cfg->json('data.roles'));
            $this->assertSame([], $cfg->json('data.permissions'));

            // 3. Direct API access to protected endpoints is strictly blocked with 403
            $this->getJson('/api/users')->assertStatus(403);
            $this->getJson('/api/sales')->assertStatus(403);
            $this->getJson('/api/profit-loss-report')->assertStatus(403);
            $this->postJson('/api/users', [
                'first_name' => 'Hack',
                'last_name' => 'User',
                'email' => 'hack@stockmate.test',
                'phone' => '1234567890',
                'password' => 'Secret@123',
                'confirm_password' => 'Secret@123',
                'role_id' => $this->cashierRole->id,
                'stores' => (string) $this->store->id,
            ])->assertStatus(403);
        }

        // 4. Store Admin can reset password & assign a role to a legacy roleless user without crashing
        Sanctum::actingAs($this->admin);
        $this->postJson('/api/change-user-password', [
            'user_id' => $rolelessWithTenant->id,
            'password' => 'NewPass@123',
            'confirm_password' => 'NewPass@123',
        ])->assertStatus(200);

        $this->putJson("/api/users/{$rolelessWithTenant->id}", [
            'first_name' => 'Legacy',
            'last_name' => 'Assigned',
            'email' => $rolelessWithTenant->email,
            'phone' => $rolelessWithTenant->phone,
            'role_id' => $this->cashierRole->id,
            'stores' => [$this->store->id],
        ])->assertStatus(200);

        $this->assertTrue($rolelessWithTenant->fresh()->hasRole($this->cashierRole->name));
    }

    /** @test */
    public function superadmin_admin_and_normal_user_api_access_and_role_escalation_controls(): void
    {
        $superAdmin = User::withoutGlobalScopes()->whereHas('roles', fn ($q) => $q->where('name', Role::SUPER_ADMIN))->first();
        if (! $superAdmin) {
            $superAdmin = User::create([
                'first_name' => 'SA',
                'last_name' => 'Test',
                'email' => "sa.{$this->token}@stockmate.test",
                'email_verified_at' => now(),
                'phone' => (string) random_int(1000000000, 9999999999),
                'password' => Hash::make('Password123!'),
                'status' => 1,
            ]);
            $superAdmin->assignRole(Role::SUPER_ADMIN);
        }

        // Superadmin can access /api/sadmin/admin-users and /api/config
        Sanctum::actingAs($superAdmin);
        $this->getJson('/api/sadmin/admin-users')->assertStatus(200);
        $saConfig = $this->getJson('/api/config')->assertStatus(200);
        $this->assertTrue((bool) $saConfig->json('data.is_super_admin'));
        $this->assertTrue((bool) $saConfig->json('data.has_role'));

        // Store Admin CANNOT access /api/sadmin/admin-users (403)
        Sanctum::actingAs($this->admin);
        $this->getJson('/api/sadmin/admin-users')->assertStatus(403);

        // Normal user (cashier) CANNOT access /api/users, /api/roles, /api/profit-loss-report, or /api/sadmin/admin-users
        $cashier = User::create([
            'first_name' => 'Normal',
            'last_name' => 'Cashier',
            'email' => "norm.cashier.{$this->token}@stockmate.test",
            'email_verified_at' => now(),
            'phone' => (string) random_int(1000000000, 9999999999),
            'password' => Hash::make('Password123!'),
            'tenant_id' => $this->tenantId,
            'status' => 1,
        ]);
        $cashier->assignRole($this->cashierRole);

        Sanctum::actingAs($cashier);
        $this->getJson('/api/config')->assertStatus(200)->assertJsonPath('data.has_role', true);
        $this->getJson('/api/users')->assertStatus(403);
        $this->getJson('/api/roles')->assertStatus(403);
        $this->getJson('/api/profit-loss-report')->assertStatus(403);
        $this->getJson('/api/sadmin/admin-users')->assertStatus(403);

        // Staff user with manage_users ONLY cannot assign a role containing manage_purchase they do not possess
        $userMgrRole = Role::withoutGlobalScopes()->create([
            'name' => 'role_usermgr_' . $this->token,
            'display_name' => 'User Manager',
            'guard_name' => 'web',
            'tenant_id' => $this->tenantId,
        ]);
        $userMgrRole->givePermissionTo(Permission::firstOrCreate(['name' => 'manage_users', 'guard_name' => 'web']));

        $higherRole = Role::withoutGlobalScopes()->create([
            'name' => 'role_buyer_' . $this->token,
            'display_name' => 'Buyer',
            'guard_name' => 'web',
            'tenant_id' => $this->tenantId,
        ]);
        $higherRole->givePermissionTo(Permission::firstOrCreate(['name' => 'manage_purchase', 'guard_name' => 'web']));
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $userMgr = User::create([
            'first_name' => 'User',
            'last_name' => 'Mgr',
            'email' => "usermgr.{$this->token}@stockmate.test",
            'email_verified_at' => now(),
            'phone' => (string) random_int(1000000000, 9999999999),
            'password' => Hash::make('Password123!'),
            'tenant_id' => $this->tenantId,
            'status' => 1,
        ]);
        $userMgr->assignRole($userMgrRole);
        UserStore::create(['user_id' => $userMgr->id, 'store_id' => $this->store->id]);

        Sanctum::actingAs($userMgr);
        $rolelessInTenant = User::create([
            'first_name' => 'Visible',
            'last_name' => 'NoRole',
            'email' => "vis.norole.{$this->token}@stockmate.test",
            'email_verified_at' => now(),
            'phone' => (string) random_int(1000000000, 9999999999),
            'password' => Hash::make('Password123!'),
            'tenant_id' => $this->tenantId,
            'status' => 1,
        ]);
        $userListResp = $this->getJson('/api/users')->assertStatus(200);
        $returnedIds = collect($userListResp->json('data'))->pluck('id')->all();
        $this->assertContains($rolelessInTenant->id, $returnedIds);
        $this->assertNotContains($this->admin->id, $returnedIds);

        $this->postJson('/api/users', [
            'first_name' => 'Esc',
            'last_name' => 'User',
            'email' => "esc.{$this->token}@stockmate.test",
            'phone' => (string) random_int(1000000000, 9999999999),
            'password' => 'Secret@123',
            'confirm_password' => 'Secret@123',
            'role_id' => $higherRole->id,
            'stores' => (string) $this->store->id,
        ])->assertStatus(403);
    }
}
