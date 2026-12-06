<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\PlanEntitlement;
use App\Models\PlanFeature;
use App\Models\Role;
use App\Models\SaasFeature;
use App\Models\SaasModule;
use App\Models\Subscription;
use App\Models\TenantEntitlementOverride;
use App\Models\User;
use App\Services\PlanFeatureService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class AuthSettingsMenuEntitlementTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->buildSchema();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function buildSchema(): void
    {
        Schema::dropAllTables();

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('first_name')->default('Test');
            $table->string('last_name')->default('User');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('language')->default('en');
            $table->timestamp('email_verified_at')->nullable();
            $table->tinyInteger('status')->default(1);
            $table->timestamps();
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->string('display_name')->nullable();
            $table->string('guard_name')->default('web');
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

        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->decimal('price', 10, 2)->default(0);
            $table->integer('frequency')->default(1);
            $table->integer('no_of_stores')->default(1);
            $table->timestamps();
        });

        Schema::create('plan_features', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('plan_id');
            $table->boolean('pos_management')->default(true);
            $table->boolean('reports')->default(true);
            $table->boolean('emails_support')->default(true);
            $table->boolean('sms_support')->default(true);
            $table->boolean('inventory_management')->default(true);
            $table->boolean('adjustments')->default(true);
            $table->boolean('roles_permission')->default(true);
            $table->timestamps();
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('plan_id');
            $table->integer('status')->default(Subscription::ACTIVE);
            $table->dateTime('start_date')->nullable();
            $table->dateTime('end_date')->nullable();
            $table->timestamps();
        });

        Schema::create('saas_modules', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->boolean('is_core')->default(false);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('saas_features', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('module_id')->nullable();
            $table->string('key')->unique();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('saas_feature_dependencies', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('feature_id');
            $table->unsignedBigInteger('depends_on_feature_id');
            $table->timestamps();
        });

        Schema::create('plan_entitlements', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('plan_id');
            $table->string('entitlement_key');
            $table->boolean('is_enabled')->default(false);
            $table->timestamps();
        });

        Schema::create('tenant_entitlement_overrides', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('owner_user_id');
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('module_id')->nullable();
            $table->unsignedBigInteger('feature_id')->nullable();
            $table->string('override_mode');
            $table->dateTime('expires_at')->nullable();
            $table->timestamps();
        });
    }

    public function test_effective_entitlements_respect_global_plan_override_expiry_and_super_admin(): void
    {
        $adminRole = Role::create(['name' => Role::ADMIN, 'guard_name' => 'web', 'display_name' => 'Admin']);
        $superRole = Role::create(['name' => Role::SUPER_ADMIN, 'guard_name' => 'web', 'display_name' => 'Super Admin']);

        $storeAdmin = User::create([
            'tenant_id' => 'tenant-1062',
            'email' => 'store1062@test.local',
            'password' => Hash::make('secret123'),
        ]);
        $storeAdmin->assignRole($adminRole);

        $superAdmin = User::create([
            'email' => 'sadmin@test.local',
            'password' => Hash::make('secret123'),
        ]);
        $superAdmin->assignRole($superRole);

        $plan = Plan::create(['name' => 'Hishna Plan', 'price' => 1000, 'frequency' => 1, 'no_of_stores' => 2]);
        PlanFeature::create(['plan_id' => $plan->id]);

        $sub = Subscription::create([
            'user_id' => $storeAdmin->id,
            'plan_id' => $plan->id,
            'status' => Subscription::ACTIVE,
            'start_date' => now()->subDay(),
            'end_date' => now()->addMonth(),
        ]);

        $module = SaasModule::create(['key' => 'platform_security', 'name' => 'Platform Security', 'is_active' => true]);
        $feature = SaasFeature::create(['module_id' => $module->id, 'key' => 'auth_settings', 'name' => 'Auth Settings', 'is_active' => true]);

        $service = app(PlanFeatureService::class);

        // 1. Not included in plan -> false for Store Admin, true for Super Admin
        PlanEntitlement::create(['plan_id' => $plan->id, 'entitlement_key' => 'feature:auth_settings', 'is_enabled' => false]);
        $this->assertFalse($service->getEffectiveEntitlements($storeAdmin)['auth_settings']);
        $this->assertTrue($service->getEffectiveEntitlements($superAdmin)['auth_settings']);

        // 2. Enabled in plan -> true for Store Admin
        PlanEntitlement::where('plan_id', $plan->id)->update(['is_enabled' => true]);
        $this->assertTrue($service->getEffectiveEntitlements($storeAdmin)['auth_settings']);

        // 3. Tenant override disabled -> false for Store Admin
        $override = TenantEntitlementOverride::create([
            'owner_user_id' => $storeAdmin->id,
            'tenant_id' => 'tenant-1062',
            'feature_id' => $feature->id,
            'override_mode' => TenantEntitlementOverride::MODE_DISABLE,
        ]);
        $this->assertFalse($service->getEffectiveEntitlements($storeAdmin)['auth_settings']);
        $override->delete();

        // 4. Disabled globally -> false for Store Admin, true for Super Admin
        $feature->update(['is_active' => false]);
        $this->assertFalse($service->getEffectiveEntitlements($storeAdmin)['auth_settings']);
        $this->assertTrue($service->getEffectiveEntitlements($superAdmin)['auth_settings']);
        $feature->update(['is_active' => true]);

        // 5. Expired subscription -> false for Store Admin
        $sub->update(['end_date' => now()->subDay()]);
        $this->assertFalse($service->getEffectiveEntitlements($storeAdmin)['auth_settings']);
    }

    public function test_store_admin_and_unauthenticated_cannot_access_sadmin_auth_settings_api(): void
    {
        // Unauthenticated -> 401
        $this->getJson('/api/sadmin/settings')->assertStatus(401);

        $adminRole = Role::create(['name' => Role::ADMIN, 'guard_name' => 'web', 'display_name' => 'Admin']);
        $storeAdmin = User::create([
            'tenant_id' => 'tenant-1062',
            'email' => 'blocked@test.local',
            'password' => Hash::make('secret123'),
        ]);
        $storeAdmin->assignRole($adminRole);

        // Store Admin -> 403
        $this->actingAs($storeAdmin, 'sanctum')
            ->getJson('/api/sadmin/settings')
            ->assertStatus(403);
    }
}
