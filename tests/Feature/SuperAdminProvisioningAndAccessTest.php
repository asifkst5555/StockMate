<?php

namespace Tests\Feature;

use App\Models\Currency;
use App\Models\Plan;
use App\Models\PlanFeature;
use App\Models\Role;
use App\Models\SadminSetting;
use App\Models\Store;
use App\Models\User;
use App\Models\UserStore;
use App\Services\Rbac\RoleResolutionService;
use App\Services\Rbac\RoleTemplateRegistry;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class SuperAdminProvisioningAndAccessTest extends TestCase
{
    private User $superAdmin;

    private Currency $currency;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createSchema();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $allPerms = array_values(array_unique(array_merge(
            ...array_map(fn ($t) => $t['permissions'], array_values(RoleTemplateRegistry::templates()))
        )));
        foreach ($allPerms as $permName) {
            Permission::firstOrCreate(
                ['name' => $permName, 'guard_name' => 'web'],
                ['display_name' => ucwords(str_replace('_', ' ', $permName))]
            );
        }

        $saRole = Role::withoutGlobalScope('tenant')->firstOrCreate(
            ['name' => Role::SUPER_ADMIN, 'guard_name' => 'web'],
            ['display_name' => 'Super Admin', 'is_system' => 1, 'is_active' => 1]
        );
        $adminRole = Role::withoutGlobalScope('tenant')->firstOrCreate(
            ['name' => Role::ADMIN, 'guard_name' => 'web'],
            ['display_name' => 'Admin', 'is_system' => 1, 'is_active' => 1]
        );
        $adminRole->syncPermissions(Permission::where('guard_name', 'web')->pluck('id')->all());

        app(RoleResolutionService::class)->ensureAssignableSystemPresets();

        $this->currency = Currency::create([
            'name' => 'Bangladeshi Taka',
            'code' => 'BDT',
            'symbol' => '৳',
        ]);

        $this->superAdmin = User::withoutGlobalScope('tenant')->create([
            'first_name' => 'Platform',
            'last_name' => 'SuperAdmin',
            'email' => 'sa_qa@stockmate.test',
            'phone' => '8801700000001',
            'password' => Hash::make('Secret@123'),
            'email_verified_at' => now(),
            'status' => 1,
            'language' => 'en',
        ]);
        $this->superAdmin->assignRole($saRole);
    }

    private function createPlanWithFeatures(array $flags, string $namePrefix = 'QAPlan'): Plan
    {
        $plan = Plan::create([
            'name' => $namePrefix . '_' . uniqid(),
            'price' => 29,
            'frequency' => Plan::MONTHLY,
            'no_of_stores' => 2,
            'currency_id' => $this->currency->id,
            'is_active' => 1,
            'assign_while_register' => 0,
        ]);

        PlanFeature::create(array_merge([
            'plan_id' => $plan->id,
            'pos_management' => 1,
            'reports' => 1,
            'emails_support' => 1,
            'sms_support' => 1,
            'inventory_management' => 1,
            'adjustments' => 1,
            'roles_permission' => 1,
        ], $flags));

        return $plan->fresh('planFeature');
    }

    public function test_super_admin_provisions_store_owner_with_automatic_admin_access_and_bd_phone(): void
    {
        $fullPlan = $this->createPlanWithFeatures([]);

        // Existing user before provisioning
        $existingAdmin = User::withoutGlobalScope('tenant')->create([
            'first_name' => 'Existing',
            'last_name' => 'Owner',
            'email' => 'existing_owner@stockmate.test',
            'phone' => '8801700000002',
            'password' => Hash::make('Secret@123'),
            'email_verified_at' => now(),
            'status' => 1,
        ]);
        $existingAdmin->assignRole(Role::ADMIN);
        $existingRoleIds = $existingAdmin->roles()->withoutGlobalScope('tenant')->pluck('id')->all();

        SadminSetting::updateOrCreate(['key' => 'email_verification'], ['value' => 'true']);
        isEmailVerificationEnabled(true);

        $email = 'qa_owner_' . uniqid() . '@stockmate.test';
        $rawPhone = '+8801712345678';
        $expectedPhone = '8801712345678';

        $res = $this->actingAs($this->superAdmin, 'sanctum')
            ->postJson('/api/sadmin/admin-users', [
                'first_name' => 'Provisioned',
                'last_name' => 'Owner',
                'email' => $email,
                'phone' => $rawPhone,
                'store_name' => 'Dhaka Flagship Store',
                'plan_id' => $fullPlan->id,
                'password' => 'Secret@123',
                'confirm_password' => 'Secret@123',
            ]);

        $this->assertSame(201, $res->status(), $res->getContent());

        $owner = User::withoutGlobalScope('tenant')->where('email', $email)->firstOrFail();
        $this->assertSame($expectedPhone, $owner->phone);
        $this->assertNotNull($owner->email_verified_at);
        $this->assertTrue($owner->hasRole(Role::ADMIN));
        $this->assertFalse($owner->hasRole(Role::SUPER_ADMIN));
        $this->assertNotNull($owner->tenant_id);

        $store = Store::withoutGlobalScope('tenant')->where('user_id', $owner->id)->firstOrFail();
        $this->assertSame('Dhaka Flagship Store', $store->name);
        $this->assertSame(1, (int) $store->status);
        $this->assertTrue(
            UserStore::where('user_id', $owner->id)->where('store_id', $store->id)->exists()
        );

        // Immediate login works even when global email verification is enabled
        $loginRes = $this->postJson('/api/login', [
            'email' => $email,
            'password' => 'Secret@123',
        ])->assertStatus(200);

        $this->assertSame('admin', $loginRes->json('data.roles'));
        $this->assertTrue((bool) $loginRes->json('data.has_role'));
        $this->assertTrue((bool) $loginRes->json('data.is_account_owner'));
        $this->assertFalse((bool) $loginRes->json('data.is_super_admin'));
        $this->assertContains('delete_products', $loginRes->json('data.permissions'));

        // Cannot access Platform Super Admin routes
        $this->actingAs($owner, 'sanctum')->getJson('/api/sadmin/admin-users')->assertStatus(403);
        $this->actingAs($owner, 'sanctum')->getJson('/api/sadmin/settings')->assertStatus(403);

        // All 5 predefined role templates are immediately assignable without manual setup
        $assignableRes = $this->actingAs($owner, 'sanctum')->getJson('/api/roles/assignable')->assertStatus(200);
        $presetKeys = collect($assignableRes->json('data.roles') ?? $assignableRes->json('data'))
            ->map(fn ($r) => $r['attributes']['template_key'] ?? $r['template_key'] ?? null)
            ->filter()
            ->values()
            ->all();
        $this->assertEqualsCanonicalizing(
            ['admin', 'manager', 'pos_operator', 'inventory_staff', 'accountant'],
            $presetKeys
        );

        // Existing user roles were not modified
        $this->assertSame(
            $existingRoleIds,
            $existingAdmin->fresh()->roles()->withoutGlobalScope('tenant')->pluck('id')->all()
        );

        // Omitting plan_id safely falls back to an active default plan without null dereference
        $fallbackEmail = 'qa_fallback_' . uniqid() . '@stockmate.test';
        $this->actingAs($this->superAdmin, 'sanctum')
            ->postJson('/api/sadmin/admin-users', [
                'first_name' => 'Fallback',
                'last_name' => 'Owner',
                'email' => $fallbackEmail,
                'phone' => '+8801712349999',
                'password' => 'Secret@123',
                'confirm_password' => 'Secret@123',
            ])->assertStatus(201);
        $fallbackOwner = User::withoutGlobalScope('tenant')->where('email', $fallbackEmail)->firstOrFail();
        $this->assertTrue($fallbackOwner->hasRole(Role::ADMIN));
    }

    public function test_subscription_and_module_entitlements_constrain_store_admin_and_update_dynamically(): void
    {
        $inventoryOnlyPlan = $this->createPlanWithFeatures([
            'inventory_management' => 1,
            'pos_management' => 0,
            'reports' => 0,
            'adjustments' => 1,
            'roles_permission' => 1,
        ], 'InvOnly');

        $email = 'qa_ent_' . uniqid() . '@stockmate.test';
        $this->actingAs($this->superAdmin, 'sanctum')
            ->postJson('/api/sadmin/admin-users', [
                'first_name' => 'Ent',
                'last_name' => 'Owner',
                'email' => $email,
                'phone' => '+8801812345678',
                'plan_id' => $inventoryOnlyPlan->id,
                'password' => 'Secret@123',
                'confirm_password' => 'Secret@123',
            ])->assertStatus(201);

        $owner = User::withoutGlobalScope('tenant')->where('email', $email)->firstOrFail();

        // Both /api/login AND /api/config clip disabled plan features from permissions
        $loginRes = $this->postJson('/api/login', [
            'email' => $email,
            'password' => 'Secret@123',
        ])->assertStatus(200);
        $loginPerms = $loginRes->json('data.permissions');
        $this->assertContains('manage_products', $loginPerms);
        $this->assertNotContains('view_pos_screen', $loginPerms);
        $this->assertNotContains('manage_reports', $loginPerms);

        $configRes = $this->actingAs($owner, 'sanctum')->getJson('/api/config')->assertStatus(200);
        $configPerms = $configRes->json('data.permissions');
        $this->assertContains('manage_products', $configPerms);
        $this->assertNotContains('view_pos_screen', $configPerms);
        $this->assertNotContains('manage_reports', $configPerms);

        // Authorized module API succeeds, disabled modules fail with 403
        $this->actingAs($owner, 'sanctum')->getJson('/api/products')->assertStatus(200);
        $this->actingAs($owner, 'sanctum')->getJson('/api/pos-settings')->assertStatus(403);
        $this->actingAs($owner, 'sanctum')->getJson('/api/sales')->assertStatus(403);
        $this->actingAs($owner, 'sanctum')->getJson('/api/profit-loss-report')->assertStatus(403);
        $this->actingAs($owner, 'sanctum')->getJson('/api/stock-report')->assertStatus(403);

        // Super Admin upgrades plan -> Store Admin immediately gains POS & Reports access
        $fullPlan = $this->createPlanWithFeatures([
            'inventory_management' => 1,
            'pos_management' => 1,
            'reports' => 1,
        ], 'Full');

        $this->actingAs($this->superAdmin, 'sanctum')
            ->patchJson("/api/sadmin/admin-users/{$owner->id}", [
                'first_name' => $owner->first_name,
                'last_name' => $owner->last_name,
                'email' => $owner->email,
                'phone' => $owner->phone,
                'plan_id' => $fullPlan->id,
            ])->assertStatus(200);

        $this->actingAs($owner->fresh(), 'sanctum')->getJson('/api/pos-settings')->assertStatus(200);
        $this->actingAs($owner->fresh(), 'sanctum')->getJson('/api/sales')->assertStatus(200);
        $this->actingAs($owner->fresh(), 'sanctum')->getJson('/api/stock-report')->assertStatus(200);
    }

    public function test_provisioned_store_admin_creates_staff_across_templates_with_strict_isolation(): void
    {
        $plan = $this->createPlanWithFeatures([]);

        $ownerAEmail = 'qa_ownerA_' . uniqid() . '@stockmate.test';
        $ownerBEmail = 'qa_ownerB_' . uniqid() . '@stockmate.test';

        $this->actingAs($this->superAdmin, 'sanctum')->postJson('/api/sadmin/admin-users', [
            'first_name' => 'OwnerA',
            'last_name' => 'One',
            'email' => $ownerAEmail,
            'phone' => '+8801912345678',
            'plan_id' => $plan->id,
            'password' => 'Secret@123',
            'confirm_password' => 'Secret@123',
        ])->assertStatus(201);

        $this->actingAs($this->superAdmin, 'sanctum')->postJson('/api/sadmin/admin-users', [
            'first_name' => 'OwnerB',
            'last_name' => 'Two',
            'email' => $ownerBEmail,
            'phone' => '+8801612345678',
            'plan_id' => $plan->id,
            'password' => 'Secret@123',
            'confirm_password' => 'Secret@123',
        ])->assertStatus(201);

        $ownerA = User::withoutGlobalScope('tenant')->where('email', $ownerAEmail)->firstOrFail();
        $ownerB = User::withoutGlobalScope('tenant')->where('email', $ownerBEmail)->firstOrFail();
        $storeA = Store::withoutGlobalScope('tenant')->where('user_id', $ownerA->id)->firstOrFail();
        $storeB = Store::withoutGlobalScope('tenant')->where('user_id', $ownerB->id)->firstOrFail();

        $templates = Role::withoutGlobalScope('tenant')
            ->whereIn('name', [
                RoleTemplateRegistry::PRESET_MANAGER,
                RoleTemplateRegistry::PRESET_POS_OPERATOR,
                RoleTemplateRegistry::PRESET_INVENTORY_STAFF,
                RoleTemplateRegistry::PRESET_ACCOUNTANT,
            ])->get()->keyBy('name');

        $i = 0;
        foreach ($templates as $role) {
            $i++;
            $staffEmail = 'staff_' . $role->template_key . '_' . uniqid() . '@stockmate.test';
            $this->actingAs($ownerA, 'sanctum')
                ->postJson('/api/users', [
                    'first_name' => 'Staff',
                    'last_name' => $role->template_key,
                    'email' => $staffEmail,
                    'phone' => '+88015123456' . sprintf('%02d', $i),
                    'password' => 'Secret@123',
                    'confirm_password' => 'Secret@123',
                    'role_id' => $role->id,
                    'stores' => (string) $storeA->id,
                ])->assertStatus(201);

            $staff = User::withoutGlobalScope('tenant')->where('email', $staffEmail)->firstOrFail();
            $this->assertFalse($staff->hasPermissionTo('delete_products'), "{$role->name} must not have delete_products");

            // Cannot access Platform Super Admin or delete products
            $this->actingAs($staff, 'sanctum')->getJson('/api/sadmin/admin-users')->assertStatus(403);
            $this->actingAs($staff, 'sanctum')->deleteJson('/api/products/999999')->assertStatus(403);
        }

        // Cross-tenant isolation: Owner A cannot provision staff inside Owner B's store
        $this->actingAs($ownerA, 'sanctum')
            ->postJson('/api/users', [
                'first_name' => 'Cross',
                'last_name' => 'Intruder',
                'email' => 'cross_' . uniqid() . '@stockmate.test',
                'phone' => '+8801312345678',
                'password' => 'Secret@123',
                'confirm_password' => 'Secret@123',
                'role_id' => $templates[RoleTemplateRegistry::PRESET_MANAGER]->id,
                'stores' => (string) $storeB->id,
            ])->assertStatus(403);
    }

    private function createSchema(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            return;
        }

        $tables = [
            'pos_register', 'personal_access_tokens', 'rbac_audit_logs', 'system_notifications',
            'user_notification_preferences', 'media', 'payment_methods', 'mail_templates',
            'sms_settings', 'sms_templates', 'customers', 'sales', 'purchases',
            'manage_stocks', 'products', 'main_products', 'warehouses', 'base_units', 'units',
            'product_categories', 'brands', 'suppliers',
            'settings', 'sadmin_settings', 'languages', 'subscriptions', 'plan_features',
            'plans', 'currencies', 'user_stores', 'model_has_roles', 'model_has_permissions',
            'role_has_permissions', 'roles', 'permissions', 'users', 'stores', 'tenants',
        ];
        foreach ($tables as $t) {
            Schema::dropIfExists($t);
        }

        Schema::create('tenants', function (Blueprint $t) { $t->string('id')->primary(); $t->string('store_id')->nullable(); $t->text('data')->nullable(); $t->timestamps(); });
        Schema::create('stores', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('tenant_id')->nullable(); $t->unsignedBigInteger('user_id')->nullable(); $t->tinyInteger('status')->default(1); $t->timestamps(); });
        Schema::create('users', function (Blueprint $t) { $t->id(); $t->string('first_name'); $t->string('last_name')->nullable(); $t->string('email')->unique(); $t->string('phone')->nullable(); $t->string('region')->nullable(); $t->string('password'); $t->string('tenant_id')->nullable(); $t->tinyInteger('status')->default(1); $t->string('language')->default('en'); $t->timestamp('email_verified_at')->nullable(); $t->integer('store_limit_override')->nullable(); $t->timestamps(); });
        Schema::create('user_stores', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('user_id'); $t->unsignedBigInteger('store_id'); $t->timestamps(); });
        Schema::create('roles', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('guard_name')->default('web'); $t->string('display_name')->nullable(); $t->string('template_key', 50)->nullable(); $t->tinyInteger('is_customized')->default(0); $t->string('tenant_id')->nullable(); $t->unsignedBigInteger('owner_user_id')->nullable(); $t->unsignedBigInteger('store_id')->nullable(); $t->tinyInteger('is_active')->default(1); $t->timestamp('archived_at')->nullable(); $t->timestamp('deactivated_at')->nullable(); $t->unsignedBigInteger('deactivated_by')->nullable(); $t->tinyInteger('is_system')->default(0); $t->tinyInteger('is_system_preset')->default(0); $t->timestamps(); });
        Schema::create('permissions', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('guard_name')->default('web'); $t->string('display_name')->nullable(); $t->timestamps(); });
        Schema::create('role_has_permissions', function (Blueprint $t) { $t->unsignedBigInteger('permission_id'); $t->unsignedBigInteger('role_id'); });
        Schema::create('model_has_roles', function (Blueprint $t) { $t->unsignedBigInteger('role_id'); $t->string('model_type'); $t->unsignedBigInteger('model_id'); });
        Schema::create('model_has_permissions', function (Blueprint $t) { $t->unsignedBigInteger('permission_id'); $t->string('model_type'); $t->unsignedBigInteger('model_id'); });
        Schema::create('personal_access_tokens', function (Blueprint $t) { $t->id(); $t->morphs('tokenable'); $t->string('name'); $t->string('token', 64)->unique(); $t->text('abilities')->nullable(); $t->timestamp('last_used_at')->nullable(); $t->timestamp('expires_at')->nullable(); $t->timestamps(); });
        Schema::create('languages', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('iso_code'); $t->tinyInteger('status')->default(1); $t->timestamps(); });
        Schema::create('currencies', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('code'); $t->string('symbol'); $t->timestamps(); });
        Schema::create('plans', function (Blueprint $t) { $t->id(); $t->string('name'); $t->float('price')->default(0); $t->integer('frequency')->default(2); $t->integer('no_of_stores')->default(2); $t->unsignedBigInteger('currency_id')->default(1); $t->tinyInteger('assign_while_register')->default(0); $t->tinyInteger('is_active')->default(1); $t->integer('trial_days')->default(0); $t->timestamps(); });
        Schema::create('plan_features', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('plan_id'); $t->tinyInteger('pos_management')->default(1); $t->tinyInteger('reports')->default(1); $t->tinyInteger('emails_support')->default(1); $t->tinyInteger('sms_support')->default(1); $t->tinyInteger('inventory_management')->default(1); $t->tinyInteger('adjustments')->default(1); $t->tinyInteger('roles_permission')->default(1); $t->timestamps(); });
        Schema::create('subscriptions', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('user_id'); $t->unsignedBigInteger('plan_id'); $t->unsignedBigInteger('offer_id')->nullable(); $t->unsignedBigInteger('transaction_id')->nullable(); $t->integer('payment_type')->nullable(); $t->float('plan_amount')->default(0); $t->float('payable_amount')->default(0); $t->integer('plan_frequency')->nullable(); $t->timestamp('start_date')->nullable(); $t->timestamp('end_date')->nullable(); $t->timestamp('trial_ends_at')->nullable(); $t->tinyInteger('status')->default(1); $t->tinyInteger('is_paid')->default(1); $t->string('notes')->nullable(); $t->text('data')->nullable(); $t->timestamps(); });
        Schema::create('sadmin_settings', function (Blueprint $t) { $t->id(); $t->string('key'); $t->text('value')->nullable(); $t->timestamps(); });
        Schema::create('settings', function (Blueprint $t) { $t->id(); $t->string('key'); $t->text('value')->nullable(); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('base_units', function (Blueprint $t) { $t->id(); $t->string('name'); $t->tinyInteger('is_default')->default(1); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('units', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('short_name')->default('pc'); $t->unsignedBigInteger('base_unit')->default(1); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('product_categories', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('brands', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('suppliers', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('mail_templates', function (Blueprint $t) { $t->id(); $t->string('tenant_id')->nullable(); $t->string('template_name'); $t->text('content')->nullable(); $t->integer('type')->nullable(); $t->timestamps(); });
        Schema::create('sms_settings', function (Blueprint $t) { $t->id(); $t->string('tenant_id')->nullable(); $t->string('key'); $t->text('value')->nullable(); $t->timestamps(); });
        Schema::create('sms_templates', function (Blueprint $t) { $t->id(); $t->string('tenant_id')->nullable(); $t->string('template_name'); $t->text('content')->nullable(); $t->integer('type')->nullable(); $t->timestamps(); });
        Schema::create('customers', function (Blueprint $t) { $t->id(); $t->string('tenant_id')->nullable(); $t->string('name'); $t->string('email')->nullable(); $t->string('phone')->nullable(); $t->string('country')->nullable(); $t->string('city')->nullable(); $t->string('address')->nullable(); $t->timestamps(); });
        Schema::create('warehouses', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('phone')->nullable(); $t->string('country')->nullable(); $t->string('city')->nullable(); $t->string('email')->nullable(); $t->string('zip_code')->nullable(); $t->unsignedBigInteger('store_id')->nullable(); $t->string('warehouse_type')->nullable(); $t->tinyInteger('status')->default(1); $t->tinyInteger('pos_enabled')->default(1); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('payment_methods', function (Blueprint $t) { $t->id(); $t->string('tenant_id')->nullable(); $t->string('name'); $t->tinyInteger('status')->default(1); $t->timestamps(); });
        Schema::create('main_products', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('code'); $t->string('product_unit')->default('1'); $t->tinyInteger('product_type')->default(1); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('products', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('main_product_id')->nullable(); $t->string('name'); $t->string('code'); $t->string('product_code')->nullable(); $t->unsignedBigInteger('product_category_id')->nullable(); $t->unsignedBigInteger('brand_id')->nullable(); $t->float('product_price')->default(0); $t->float('product_cost')->default(0); $t->string('product_unit')->default('1'); $t->tinyInteger('is_active')->default(1); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('manage_stocks', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('warehouse_id'); $t->unsignedBigInteger('product_id'); $t->float('quantity')->default(0); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('sales', function (Blueprint $t) { $t->id(); $t->string('tenant_id')->nullable(); $t->date('date')->nullable(); $t->unsignedBigInteger('customer_id')->nullable(); $t->unsignedBigInteger('warehouse_id')->nullable(); $t->string('reference_code')->nullable(); $t->float('grand_total')->default(0); $t->tinyInteger('status')->default(1); $t->integer('payment_type')->nullable(); $t->integer('payment_status')->nullable(); $t->unsignedBigInteger('user_id')->nullable(); $t->timestamps(); });
        Schema::create('purchases', function (Blueprint $t) { $t->id(); $t->string('tenant_id')->nullable(); $t->date('date')->nullable(); $t->unsignedBigInteger('warehouse_id')->nullable(); $t->float('grand_total')->default(0); $t->timestamps(); });
        Schema::create('pos_register', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('user_id'); $t->string('tenant_id')->nullable(); $t->timestamp('closed_at')->nullable(); $t->timestamps(); });
        Schema::create('rbac_audit_logs', function (Blueprint $t) { $t->id(); $t->string('tenant_id')->nullable(); $t->unsignedBigInteger('owner_user_id')->nullable(); $t->unsignedBigInteger('store_id')->nullable(); $t->unsignedBigInteger('actor_user_id')->nullable(); $t->string('event_type', 64); $t->unsignedBigInteger('target_role_id')->nullable(); $t->unsignedBigInteger('target_user_id')->nullable(); $t->json('payload_json')->nullable(); $t->timestamp('created_at')->nullable(); });
        Schema::create('system_notifications', function (Blueprint $t) { $t->id(); $t->string('tenant_id')->nullable(); $t->string('category')->nullable(); $t->string('event_type')->nullable(); $t->string('priority')->nullable(); $t->string('title')->nullable(); $t->text('message')->nullable(); $t->string('action_url')->nullable(); $t->string('entity_type')->nullable(); $t->unsignedBigInteger('entity_id')->nullable(); $t->string('required_permission')->nullable(); $t->unsignedBigInteger('user_id')->nullable(); $t->timestamp('read_at')->nullable(); $t->timestamps(); });
        Schema::create('user_notification_preferences', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('user_id'); $t->timestamps(); });
        Schema::create('media', function (Blueprint $t) { $t->id(); $t->string('model_type'); $t->unsignedBigInteger('model_id'); $t->string('collection_name')->nullable(); $t->string('name')->nullable(); $t->string('file_name')->nullable(); $t->timestamps(); });
    }
}
