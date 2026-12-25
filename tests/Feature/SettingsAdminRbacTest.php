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
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class SettingsAdminRbacTest extends TestCase
{
    private User $ownerAdmin;
    private User $delegatedAdmin;
    private User $restrictedStaff;
    private Store $store;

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

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('first_name')->default('Test');
            $table->string('last_name')->default('User');
            $table->string('email')->unique();
            $table->string('phone')->nullable();
            $table->string('password');
            $table->string('language')->default('en');
            $table->timestamp('email_verified_at')->nullable();
            $table->tinyInteger('status')->default(1);
            $table->timestamps();
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('owner_user_id')->nullable();
            $table->unsignedBigInteger('store_id')->nullable();
            $table->string('name');
            $table->string('display_name')->nullable();
            $table->string('template_key', 50)->nullable();
            $table->boolean('is_customized')->default(false);
            $table->string('guard_name')->default('web');
            $table->boolean('is_active')->default(true);
            $table->boolean('is_system')->default(false);
            $table->boolean('is_system_preset')->default(false);
            $table->timestamp('archived_at')->nullable();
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

        Schema::create('tenants', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->json('data')->nullable();
            $table->timestamps();
        });

        Schema::create('stores', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('name');
            $table->tinyInteger('status')->default(1);
            $table->boolean('is_default')->default(true);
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
            $table->double('price')->default(0);
            $table->integer('frequency')->default(1);
            $table->integer('no_of_stores')->default(1);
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
            $table->integer('status')->default(Subscription::ACTIVE);
            $table->dateTime('start_date')->nullable();
            $table->dateTime('end_date')->nullable();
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

        Schema::create('currencies', function (Blueprint $table) {
            $table->id();
            $table->string('name')->default('US Dollar');
            $table->string('code')->default('USD');
            $table->string('symbol')->default('$');
            $table->timestamps();
        });

        Schema::create('countries', function (Blueprint $table) {
            $table->id();
            $table->string('name')->default('United States');
            $table->string('short_code')->default('US');
            $table->timestamps();
        });

        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->boolean('pos_enabled')->default(true);
            $table->timestamps();
        });

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('sms_templates', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('template_name')->default('Sale');
            $table->text('content')->nullable();
            $table->tinyInteger('status')->default(1);
            $table->timestamps();
        });

        Schema::create('sms_settings', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('key');
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::create('mail_templates', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('template_name')->default('Sale');
            $table->text('content')->nullable();
            $table->tinyInteger('status')->default(1);
            $table->timestamps();
        });

        Schema::create('dynamic_form_field_settings', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('store_id');
            $table->string('form_key');
            $table->string('field_key');
            $table->boolean('is_visible')->default(true);
            $table->boolean('is_required')->default(false);
            $table->string('custom_label')->nullable();
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('payment_methods', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('store_id')->nullable();
            $table->string('name');
            $table->string('display_name')->nullable();
            $table->tinyInteger('status')->default(1);
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('cash_drawer_denominations', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('currency_id')->nullable();
            $table->decimal('value', 12, 2);
            $table->string('label');
            $table->string('type')->default('note');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    private function seedFixtures(): void
    {
        $permNames = [
            'view_dashboard',
            'view_sale',
            'manage_setting',
            'edit_setting',
            'manage_sms_templates',
            'edit_sms_templates',
            'manage_sms_apis',
            'edit_sms_apis',
            'manage_email_templates',
            'edit_email_templates',
        ];

        foreach ($permNames as $name) {
            Permission::findOrCreate($name, 'web');
        }

        $tenantId = 'tenant_settings_rbac_test';
        DB::table('tenants')->insert(['id' => $tenantId]);

        $plan = Plan::create([
            'name' => 'Pro',
            'price' => 50,
            'frequency' => 1,
            'no_of_stores' => 3,
        ]);
        PlanFeature::create([
            'plan_id' => $plan->id,
            'pos_management' => 1,
            'reports' => 1,
            'emails_support' => 1,
            'sms_support' => 1,
            'inventory_management' => 1,
            'adjustments' => 1,
            'roles_permission' => 1,
        ]);

        $this->ownerAdmin = User::create([
            'tenant_id' => $tenantId,
            'first_name' => 'Owner',
            'last_name' => 'Admin',
            'email' => 'owner-rbac@test.local',
            'password' => Hash::make('secret123'),
            'email_verified_at' => now(),
            'status' => 1,
        ]);

        Subscription::create([
            'user_id' => $this->ownerAdmin->id,
            'plan_id' => $plan->id,
            'status' => Subscription::ACTIVE,
            'start_date' => now()->subDay(),
            'end_date' => now()->addMonth(),
        ]);

        $this->store = Store::create([
            'tenant_id' => $tenantId,
            'user_id' => $this->ownerAdmin->id,
            'name' => 'Main Branch',
            'status' => 1,
            'is_default' => true,
        ]);

        $adminRole = Role::create([
            'name' => Role::ADMIN,
            'display_name' => 'Admin',
            'guard_name' => 'web',
            'is_system' => true,
            'is_active' => true,
        ]);
        $adminRole->syncPermissions($permNames);
        $this->ownerAdmin->assignRole($adminRole);

        $presetAdminRole = Role::create([
            'name' => 'system_preset_admin',
            'display_name' => 'Admin',
            'template_key' => 'admin',
            'guard_name' => 'web',
            'is_system' => true,
            'is_system_preset' => true,
            'is_active' => true,
        ]);
        $presetAdminRole->syncPermissions($permNames);

        $this->delegatedAdmin = User::create([
            'tenant_id' => $tenantId,
            'first_name' => 'Delegated',
            'last_name' => 'Admin',
            'email' => 'delegated-rbac@test.local',
            'password' => Hash::make('secret123'),
            'email_verified_at' => now(),
            'status' => 1,
        ]);
        $this->delegatedAdmin->assignRole($presetAdminRole);
        UserStore::create(['user_id' => $this->delegatedAdmin->id, 'store_id' => $this->store->id]);

        $staffRole = Role::create([
            'name' => 'system_preset_pos_operator',
            'display_name' => 'POS Operator / Cashier',
            'template_key' => 'pos_operator',
            'guard_name' => 'web',
            'is_system' => true,
            'is_system_preset' => true,
            'is_active' => true,
        ]);
        $staffRole->syncPermissions(['view_dashboard', 'view_sale']);

        $this->restrictedStaff = User::create([
            'tenant_id' => $tenantId,
            'first_name' => 'Cashier',
            'last_name' => 'User',
            'email' => 'cashier-rbac@test.local',
            'password' => Hash::make('secret123'),
            'email_verified_at' => now(),
            'status' => 1,
        ]);
        $this->restrictedStaff->assignRole($staffRole);
        UserStore::create(['user_id' => $this->restrictedStaff->id, 'store_id' => $this->store->id]);
    }

    public function test_owner_admin_and_delegated_admin_can_access_all_settings_endpoints_while_restricted_staff_gets_403(): void
    {
        $settingsEndpoints = [
            '/api/settings',
            '/api/pos-settings',
            '/api/dual-screen-settings',
            '/api/form-field-settings?form_key=customer&store_id=' . $this->store->id,
            '/api/sms-templates',
            '/api/sms-settings',
            '/api/mail-templates',
        ];

        foreach ([$this->ownerAdmin, $this->delegatedAdmin] as $actor) {
            foreach ($settingsEndpoints as $uri) {
                $this->actingAs($actor, 'sanctum')
                    ->getJson($uri)
                    ->assertStatus(200);
            }
        }

        // Restricted cashier (only view_dashboard + view_sale) is blocked from admin settings pages & writes
        $restrictedAdminSettings = [
            '/api/pos-settings',
            '/api/dual-screen-settings',
            '/api/form-field-settings?form_key=customer&store_id=' . $this->store->id,
            '/api/sms-templates',
            '/api/sms-settings',
            '/api/mail-templates',
        ];
        foreach ($restrictedAdminSettings as $uri) {
            $this->actingAs($this->restrictedStaff, 'sanctum')
                ->getJson($uri)
                ->assertStatus(403);
        }
        $this->actingAs($this->restrictedStaff, 'sanctum')
            ->postJson('/api/settings', ['store_name' => 'Unauthorized Edit'])
            ->assertStatus(403);

        // Ordinary user without sales/POS/settings permissions cannot even read GET /api/settings
        $narrowRole = Role::create([
            'tenant_id' => $this->store->tenant_id,
            'owner_user_id' => $this->ownerAdmin->id,
            'store_id' => $this->store->id,
            'name' => 'Expenses Viewer',
            'display_name' => 'Expenses Viewer',
            'guard_name' => 'web',
            'is_active' => true,
        ]);
        $narrowRole->syncPermissions(['view_dashboard']);
        $narrowUser = User::create([
            'tenant_id' => $this->store->tenant_id,
            'first_name' => 'Narrow',
            'last_name' => 'Viewer',
            'email' => 'narrow-viewer@test.local',
            'password' => Hash::make('secret123'),
            'email_verified_at' => now(),
            'status' => 1,
        ]);
        $narrowUser->assignRole($narrowRole);
        UserStore::create(['user_id' => $narrowUser->id, 'store_id' => $this->store->id]);

        foreach ($settingsEndpoints as $uri) {
            $this->actingAs($narrowUser, 'sanctum')
                ->getJson($uri)
                ->assertStatus(403);
        }
    }

    public function test_stale_spatie_permission_cache_missing_manage_setting_does_not_block_authorized_admin(): void
    {
        // Simulate a corrupted/stale permission cache missing manage_setting, manage_sms_templates, manage_sms_apis
        $cacheKey = config('permission.cache.key', 'spatie.permission.cache');
        Cache::forever($cacheKey, [
            'permissions' => [
                ['id' => 999, 'name' => 'view_dashboard', 'guard_name' => 'web'],
                ['id' => 1000, 'name' => 'view_sale', 'guard_name' => 'web'],
            ],
            'roles' => [],
        ]);
        app(PermissionRegistrar::class)->initializeCache();

        $this->assertTrue($this->ownerAdmin->can('manage_setting'));
        $this->assertTrue($this->delegatedAdmin->can('manage_setting'));
        $this->assertFalse($this->restrictedStaff->can('manage_setting'));

        $this->actingAs($this->ownerAdmin, 'sanctum')
            ->getJson('/api/pos-settings')
            ->assertStatus(200);

        $this->actingAs($this->delegatedAdmin, 'sanctum')
            ->getJson('/api/form-field-settings?form_key=customer&store_id=' . $this->store->id)
            ->assertStatus(200);

        $this->actingAs($this->restrictedStaff, 'sanctum')
            ->getJson('/api/pos-settings')
            ->assertStatus(403);
    }

    public function test_granular_edit_permissions_work_for_sms_and_email_templates_while_preserving_other_restrictions(): void
    {
        $customRole = Role::create([
            'tenant_id' => $this->store->tenant_id,
            'owner_user_id' => $this->ownerAdmin->id,
            'store_id' => $this->store->id,
            'name' => 'Comms Editor',
            'display_name' => 'Comms Editor',
            'guard_name' => 'web',
            'is_active' => true,
        ]);
        $customRole->syncPermissions(['edit_sms_templates', 'edit_sms_apis', 'edit_email_templates']);

        $commsUser = User::create([
            'tenant_id' => $this->store->tenant_id,
            'first_name' => 'Comms',
            'last_name' => 'Editor',
            'email' => 'comms-editor@test.local',
            'password' => Hash::make('secret123'),
            'email_verified_at' => now(),
            'status' => 1,
        ]);
        $commsUser->assignRole($customRole);
        UserStore::create(['user_id' => $commsUser->id, 'store_id' => $this->store->id]);

        $this->actingAs($commsUser, 'sanctum')->getJson('/api/sms-templates')->assertStatus(200);
        $this->actingAs($commsUser, 'sanctum')->getJson('/api/sms-settings')->assertStatus(200);
        $this->actingAs($commsUser, 'sanctum')->getJson('/api/mail-templates')->assertStatus(200);
        $this->actingAs($commsUser, 'sanctum')->getJson('/api/pos-settings')->assertStatus(403);
    }
}
