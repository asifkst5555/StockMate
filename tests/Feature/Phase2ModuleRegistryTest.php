<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\PlanEntitlement;
use App\Models\PlanFeature;
use App\Models\Role;
use App\Models\SaasEntitlementAuditLog;
use App\Models\SaasFeature;
use App\Models\SaasModule;
use App\Models\Store;
use App\Models\Subscription;
use App\Models\TenantEntitlementOverride;
use App\Models\User;
use App\Services\PlanFeatureService;
use Database\Seeders\SaasModuleRegistrySeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use LogicException;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class Phase2ModuleRegistryTest extends TestCase
{
    private User $superAdmin;
    private User $tenantOwner;
    private Plan $plan;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildInMemorySchema();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $superRole = Role::create(['name' => Role::SUPER_ADMIN, 'guard_name' => 'web']);
        $adminRole = Role::create(['name' => Role::ADMIN, 'guard_name' => 'web']);

        $this->superAdmin = User::create([
            'first_name' => 'Super',
            'last_name' => 'Admin',
            'email' => 'superadmin@test.local',
            'password' => Hash::make('secret123'),
            'email_verified_at' => now(),
            'status' => 1,
        ]);
        $this->superAdmin->assignRole($superRole);

        DB::table('tenants')->insert(['id' => '1001', 'created_at' => now(), 'updated_at' => now()]);
        $this->tenantOwner = User::create([
            'first_name' => 'Tenant',
            'last_name' => 'Owner',
            'email' => 'owner@test.local',
            'password' => Hash::make('secret123'),
            'email_verified_at' => now(),
            'tenant_id' => '1001',
            'status' => 1,
        ]);
        $this->tenantOwner->assignRole($adminRole);

        Store::create([
            'name' => 'Store 1001',
            'tenant_id' => '1001',
            'user_id' => $this->tenantOwner->id,
            'status' => 1,
        ]);

        $this->plan = Plan::create([
            'name' => 'Growth Plan',
            'tier' => 'growth',
            'price' => 49,
            'frequency' => 1,
            'is_active' => 1,
            'is_public' => 1,
            'no_of_stores' => 3,
        ]);

        PlanFeature::create([
            'plan_id' => $this->plan->id,
            'pos_management' => 1,
            'reports' => 0,
            'emails_support' => 1,
            'sms_support' => 0,
            'inventory_management' => 0,
            'adjustments' => 1,
            'roles_permission' => 1,
        ]);

        Subscription::create([
            'user_id' => $this->tenantOwner->id,
            'plan_id' => $this->plan->id,
            'start_date' => now()->subDay(),
            'end_date' => now()->addMonth(),
            'status' => Subscription::ACTIVE,
            'is_paid' => 1,
        ]);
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
            $table->string('display_name')->nullable();
            $table->string('guard_name')->default('web');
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

        Schema::create('sadmin_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        $migration = require database_path('migrations/2026_12_05_000001_create_saas_module_feature_registry_tables.php');
        $migration->up();
    }

    public function test_seeder_populates_registry_idempotently_and_backfills_plan_entitlements(): void
    {
        (new SaasModuleRegistrySeeder())->run();
        (new SaasModuleRegistrySeeder())->run();

        $this->assertSame(6, SaasModule::count());
        $this->assertSame(7, SaasFeature::count());
        $this->assertSame(7, PlanEntitlement::where('plan_id', $this->plan->id)->count());

        $posEnt = PlanEntitlement::where('plan_id', $this->plan->id)
            ->where('entitlement_key', 'feature:pos_management')
            ->first();
        $reportsEnt = PlanEntitlement::where('plan_id', $this->plan->id)
            ->where('entitlement_key', 'feature:reports')
            ->first();

        $this->assertTrue((bool) $posEnt->is_enabled);
        $this->assertFalse((bool) $reportsEnt->is_enabled);
    }

    public function test_core_module_cannot_be_deactivated_and_circular_dependencies_are_rejected(): void
    {
        (new SaasModuleRegistrySeeder())->run();
        Sanctum::actingAs($this->superAdmin);

        $coreModule = SaasModule::where('is_core', true)->firstOrFail();
        $this->patchJson("/api/sadmin/modules/{$coreModule->id}/toggle")
            ->assertStatus(422);

        $inventory = SaasFeature::where('key', 'inventory_management')->firstOrFail();
        $adjustments = SaasFeature::where('key', 'adjustments')->firstOrFail();

        // adjustments already depends on inventory_management; making inventory depend on adjustments is circular
        $this->putJson("/api/sadmin/features/{$inventory->id}/dependencies", [
            'dependency_ids' => [$adjustments->id],
        ])->assertStatus(422);
    }

    public function test_entitlement_resolution_honors_overrides_expiry_and_dependencies(): void
    {
        (new SaasModuleRegistrySeeder())->run();
        $service = app(PlanFeatureService::class);

        // adjustments=1 in plan, but depends on inventory_management=0 -> must resolve false
        $this->assertFalse($service->hasFeature($this->tenantOwner, 'adjustments'));
        $this->assertFalse($service->hasFeature($this->tenantOwner, 'reports'));
        $this->assertTrue($service->hasFeature($this->tenantOwner, 'pos_management'));

        $reportsFeature = SaasFeature::where('key', 'reports')->firstOrFail();
        $smsFeature = SaasFeature::where('key', 'sms_support')->firstOrFail();

        // Active store-level enable override grants reports
        TenantEntitlementOverride::create([
            'owner_user_id' => $this->tenantOwner->id,
            'tenant_id' => '1001',
            'module_id' => $reportsFeature->module_id,
            'feature_id' => $reportsFeature->id,
            'scope_key' => '1001:feature:' . $reportsFeature->id,
            'override_mode' => TenantEntitlementOverride::MODE_ENABLE,
            'reason' => 'Pilot store grant',
            'created_by' => $this->superAdmin->id,
        ]);
        $this->assertTrue($service->hasFeature($this->tenantOwner, 'reports'));

        // Expired override does not grant sms_support
        TenantEntitlementOverride::create([
            'owner_user_id' => $this->tenantOwner->id,
            'tenant_id' => '1001',
            'module_id' => $smsFeature->module_id,
            'feature_id' => $smsFeature->id,
            'scope_key' => '1001:feature:' . $smsFeature->id,
            'override_mode' => TenantEntitlementOverride::MODE_ENABLE,
            'reason' => 'Expired grant',
            'expires_at' => now()->subDay(),
            'created_by' => $this->superAdmin->id,
        ]);
        $this->assertFalse($service->hasFeature($this->tenantOwner, 'sms_support'));

        // Global feature deactivation overrides tenant enable override
        $reportsFeature->update(['is_active' => false]);
        $this->assertFalse($service->hasFeature($this->tenantOwner, 'reports'));
    }

    public function test_entitlement_audit_logs_are_immutable(): void
    {
        (new SaasModuleRegistrySeeder())->run();
        Sanctum::actingAs($this->superAdmin);

        $this->postJson('/api/sadmin/modules', [
            'key' => 'analytics_pro',
            'name' => 'Analytics Pro',
            'category' => 'analytics',
        ])->assertStatus(200);

        $log = SaasEntitlementAuditLog::firstOrFail();

        $this->expectException(LogicException::class);
        $log->update(['action' => 'tampered']);
    }

    public function test_non_superadmin_cannot_access_sadmin_module_registry_endpoints(): void
    {
        (new SaasModuleRegistrySeeder())->run();
        Sanctum::actingAs($this->tenantOwner);

        $this->getJson('/api/sadmin/modules')->assertStatus(403);
        $this->postJson('/api/sadmin/modules', ['key' => 'x', 'name' => 'X'])->assertStatus(403);
        $this->getJson('/api/sadmin/features')->assertStatus(403);
        $this->getJson('/api/sadmin/tenant-entitlements')->assertStatus(403);

        Sanctum::actingAs($this->superAdmin);
        $reports = SaasFeature::where('key', 'reports')->firstOrFail();

        $this->putJson("/api/sadmin/plans/{$this->plan->id}/entitlements", [
            'entitlements' => [
                ['feature_id' => $reports->id, 'is_enabled' => true],
            ],
        ])->assertStatus(200);

        $this->assertTrue((bool) $this->plan->planFeature->fresh()->reports);
    }

    public function test_all_seven_legacy_plan_features_flags_are_honored_when_entitlements_absent(): void
    {
        (new SaasModuleRegistrySeeder())->run();
        PlanEntitlement::where('plan_id', $this->plan->id)->delete();

        $this->plan->planFeature->update([
            'pos_management' => 1,
            'reports' => 0,
            'emails_support' => 1,
            'sms_support' => 0,
            'inventory_management' => 1,
            'adjustments' => 0,
            'roles_permission' => 1,
        ]);

        $service = app(PlanFeatureService::class);

        $this->assertTrue($service->hasFeature($this->tenantOwner, 'pos_management'));
        $this->assertFalse($service->hasFeature($this->tenantOwner, 'reports'));
        $this->assertTrue($service->hasFeature($this->tenantOwner, 'emails_support'));
        $this->assertFalse($service->hasFeature($this->tenantOwner, 'sms_support'));
        $this->assertTrue($service->hasFeature($this->tenantOwner, 'inventory_management'));
        $this->assertFalse($service->hasFeature($this->tenantOwner, 'adjustments'));
        $this->assertTrue($service->hasFeature($this->tenantOwner, 'roles_permission'));

        $restricted = $service->getRestrictedPermissions($this->tenantOwner);
        $this->assertContains('manage_reports', $restricted);
        $this->assertContains('manage_sms_templates', $restricted);
        $this->assertContains('manage_adjustments', $restricted);
        $this->assertNotContains('manage_pos_screen', $restricted);
        $this->assertNotContains('manage_roles', $restricted);
    }

    public function test_store_override_precedence_and_tenant_isolation(): void
    {
        (new SaasModuleRegistrySeeder())->run();
        $reports = SaasFeature::where('key', 'reports')->firstOrFail();
        $service = app(PlanFeatureService::class);

        // Owner-level enable for reports
        TenantEntitlementOverride::create([
            'owner_user_id' => $this->tenantOwner->id,
            'tenant_id' => null,
            'module_id' => $reports->module_id,
            'feature_id' => $reports->id,
            'scope_key' => 'owner:feature:' . $reports->id,
            'override_mode' => TenantEntitlementOverride::MODE_ENABLE,
            'reason' => 'Owner enable',
            'created_by' => $this->superAdmin->id,
        ]);
        $this->assertTrue($service->hasFeature($this->tenantOwner, 'reports'));

        // Store-level disable on Store 1001 takes precedence over owner-level enable
        TenantEntitlementOverride::create([
            'owner_user_id' => $this->tenantOwner->id,
            'tenant_id' => '1001',
            'module_id' => $reports->module_id,
            'feature_id' => $reports->id,
            'scope_key' => '1001:feature:' . $reports->id,
            'override_mode' => TenantEntitlementOverride::MODE_DISABLE,
            'reason' => 'Store 1001 disable',
            'created_by' => $this->superAdmin->id,
        ]);
        $this->assertFalse($service->hasFeature($this->tenantOwner, 'reports'));

        // Separate tenant owner on same plan is unaffected by tenantOwner's overrides
        DB::table('tenants')->insert(['id' => '2001', 'created_at' => now(), 'updated_at' => now()]);
        $otherOwner = User::create([
            'first_name' => 'Other',
            'last_name' => 'Owner',
            'email' => 'other@test.local',
            'password' => Hash::make('secret123'),
            'email_verified_at' => now(),
            'tenant_id' => '2001',
            'status' => 1,
        ]);
        $otherOwner->assignRole(Role::where('name', Role::ADMIN)->firstOrFail());
        Store::create(['name' => 'Store 2001', 'tenant_id' => '2001', 'user_id' => $otherOwner->id, 'status' => 1]);
        Subscription::create([
            'user_id' => $otherOwner->id,
            'plan_id' => $this->plan->id,
            'start_date' => now()->subDay(),
            'end_date' => now()->addMonth(),
            'status' => Subscription::ACTIVE,
            'is_paid' => 1,
        ]);

        $this->assertFalse($service->hasFeature($otherOwner, 'reports'));

        // Cross-owner tenant_id override via API is rejected with 422
        Sanctum::actingAs($this->superAdmin);
        $auditCountBefore = SaasEntitlementAuditLog::count();

        $this->postJson('/api/sadmin/tenant-entitlements', [
            'owner_user_id' => $this->tenantOwner->id,
            'tenant_id' => '2001',
            'feature_id' => $reports->id,
            'override_mode' => 'enable',
            'reason' => 'Cross-owner test',
        ])->assertStatus(422);

        // Invalid/nonexistent tenant_id is rejected with 422 and creates no audit log
        $this->postJson('/api/sadmin/tenant-entitlements', [
            'owner_user_id' => $this->tenantOwner->id,
            'tenant_id' => 'nonexistent_9999',
            'feature_id' => $reports->id,
            'override_mode' => 'enable',
            'reason' => 'Invalid store test',
        ])->assertStatus(422);

        $this->assertSame($auditCountBefore, SaasEntitlementAuditLog::count());
    }

    public function test_inactive_subscription_and_disabled_module_cannot_be_bypassed_by_overrides(): void
    {
        (new SaasModuleRegistrySeeder())->run();
        $reports = SaasFeature::where('key', 'reports')->firstOrFail();
        $service = app(PlanFeatureService::class);

        // Grant store-level enable override for reports
        TenantEntitlementOverride::create([
            'owner_user_id' => $this->tenantOwner->id,
            'tenant_id' => '1001',
            'module_id' => $reports->module_id,
            'feature_id' => $reports->id,
            'scope_key' => '1001:feature:' . $reports->id,
            'override_mode' => TenantEntitlementOverride::MODE_ENABLE,
            'reason' => 'Active override',
            'created_by' => $this->superAdmin->id,
        ]);
        $this->assertTrue($service->hasFeature($this->tenantOwner, 'reports'));

        // Globally disabling the parent module blocks access despite active enable override
        $reports->module->update(['is_active' => false]);
        $this->assertFalse($service->hasFeature($this->tenantOwner, 'reports'));
        $reports->module->update(['is_active' => true]);
        $this->assertTrue($service->hasFeature($this->tenantOwner, 'reports'));

        // Expire/deactivate subscription -> override cannot bypass inactive subscription
        Subscription::where('user_id', $this->tenantOwner->id)->update([
            'status' => Subscription::INACTIVE,
            'end_date' => now()->subDay(),
        ]);
        $this->assertFalse($service->hasFeature($this->tenantOwner, 'reports'));
        $this->assertFalse($service->hasFeature($this->tenantOwner, 'pos_management'));
        $this->assertContains('manage_reports', $service->getRestrictedPermissions($this->tenantOwner));
    }

    public function test_same_owner_multistore_determinism_and_override_delete_authorization(): void
    {
        (new SaasModuleRegistrySeeder())->run();
        $reports = SaasFeature::where('key', 'reports')->firstOrFail();
        $service = app(PlanFeatureService::class);

        DB::table('tenants')->insert(['id' => '1002', 'created_at' => now(), 'updated_at' => now()]);
        Store::create([
            'name' => 'Store 1002',
            'tenant_id' => '1002',
            'user_id' => $this->tenantOwner->id,
            'status' => 1,
        ]);

        // Store 1001 gets enable override; Store 1002 (same owner) has no override (plan has reports=0)
        $override = TenantEntitlementOverride::create([
            'owner_user_id' => $this->tenantOwner->id,
            'tenant_id' => '1001',
            'module_id' => $reports->module_id,
            'feature_id' => $reports->id,
            'scope_key' => '1001:feature:' . $reports->id,
            'override_mode' => TenantEntitlementOverride::MODE_ENABLE,
            'reason' => 'Store 1001 only',
            'created_by' => $this->superAdmin->id,
        ]);

        $this->tenantOwner->tenant_id = '1001';
        $this->assertTrue($service->hasFeature($this->tenantOwner, 'reports'));

        $this->tenantOwner->tenant_id = '1002';
        $this->assertFalse($service->hasFeature($this->tenantOwner, 'reports'));

        // Non-superadmin cannot delete override
        Sanctum::actingAs($this->tenantOwner);
        $this->deleteJson("/api/sadmin/tenant-entitlements/{$override->id}")->assertStatus(403);

        // Superadmin can delete override and immutable audit log records actor + previous_state
        Sanctum::actingAs($this->superAdmin);
        $this->deleteJson("/api/sadmin/tenant-entitlements/{$override->id}")->assertStatus(200);

        $deleteLog = SaasEntitlementAuditLog::where('action', 'tenant_override_deleted')->latest('id')->firstOrFail();
        $this->assertSame($this->superAdmin->id, $deleteLog->actor_id);
        $this->assertNotNull($deleteLog->previous_state);
        $this->assertNull($deleteLog->new_state);
    }
}
