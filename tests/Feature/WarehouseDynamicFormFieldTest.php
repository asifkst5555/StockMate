<?php

namespace Tests\Feature;

use App\Models\MultiTenant;
use App\Models\Plan;
use App\Models\PlanFeature;
use App\Models\Role;
use App\Models\Store;
use App\Models\Subscription;
use App\Models\User;
use App\Models\UserStore;
use App\Models\Warehouse;
use App\Services\DynamicForm\DynamicFormConfigurationService;
use App\Services\DynamicForm\DynamicFormFieldRegistry;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class WarehouseDynamicFormFieldTest extends TestCase
{
    protected User $storeAAdmin;
    protected User $storeBAdmin;
    protected Store $storeA;
    protected Store $storeB;
    protected DynamicFormConfigurationService $configService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildSchema();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->configService = app(DynamicFormConfigurationService::class);

        $this->seedPermissionsAndRoles();
        [$this->storeAAdmin, $this->storeA] = $this->createTenantAdmin('WhAdminA');
        [$this->storeBAdmin, $this->storeB] = $this->createTenantAdmin('WhAdminB');
    }

    private function buildSchema(): void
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

        Schema::create('stores', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('display_name')->nullable();
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('user_id');
            $table->boolean('status')->default(true);
            $table->timestamps();
        });

        Schema::create('user_stores', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('store_id');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('owner_user_id')->nullable();
            $table->unsignedBigInteger('store_id')->nullable();
            $table->string('name');
            $table->string('display_name')->nullable();
            $table->string('guard_name')->default('web');
            $table->boolean('is_active')->default(true);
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

        Schema::create('sadmin_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('name')->default('Free');
            $table->integer('frequency')->default(1);
            $table->double('price')->default(0);
            $table->integer('no_of_stores')->nullable();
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
            $table->integer('max_warehouses')->nullable();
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
            $table->integer('payment_type')->default(0);
            $table->double('plan_amount')->default(0);
            $table->double('payable_amount')->default(0);
            $table->integer('plan_frequency')->default(1);
            $table->dateTime('start_date');
            $table->dateTime('end_date');
            $table->integer('status')->default(1);
            $table->boolean('is_paid')->default(1);
            $table->timestamps();
        });

        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('store_id')->nullable();
            $table->string('name');
            $table->string('code', 50)->nullable();
            $table->string('phone')->nullable();
            $table->string('country')->nullable();
            $table->string('city')->nullable();
            $table->string('address', 500)->nullable();
            $table->string('warehouse_type', 30)->default('branch');
            $table->boolean('status')->default(true);
            $table->string('email')->nullable();
            $table->string('zip_code')->nullable();
            $table->boolean('pos_enabled')->default(true);
            $table->timestamps();
            $table->unique(['tenant_id', 'code'], 'uniq_warehouses_tenant_code');
        });

        Schema::create('store_form_field_settings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('store_id');
            $table->string('tenant_id')->nullable();
            $table->string('form_key', 100);
            $table->string('field_key', 100);
            $table->boolean('is_visible')->default(true);
            $table->boolean('is_required')->default(false);
            $table->string('custom_label')->nullable();
            $table->string('help_text')->nullable();
            $table->string('default_value')->nullable();
            $table->timestamps();
            $table->unique(['store_id', 'form_key', 'field_key'], 'store_form_field_unique');
        });
    }

    private function seedPermissionsAndRoles(): void
    {
        Role::firstOrCreate(['name' => Role::SUPER_ADMIN, 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => Role::ADMIN, 'guard_name' => 'web']);

        $perms = [
            'manage_setting',
            'manage_warehouses',
            'view_warehouses',
            'create_warehouses',
            'edit_warehouses',
            'delete_warehouses',
            'view_expenses',
        ];
        foreach ($perms as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }
    }

    private function createTenantAdmin(string $prefix): array
    {
        $user = User::withoutGlobalScope('tenant')->create([
            'first_name' => $prefix,
            'last_name' => 'Admin',
            'email' => strtolower($prefix) . '_' . uniqid() . '@stockmate.local',
            'phone' => '5550001111',
            'password' => Hash::make('Password@123'),
            'email_verified_at' => now(),
            'status' => 1,
        ]);
        $user->assignRole(Role::ADMIN);
        $user->givePermissionTo([
            'manage_setting',
            'manage_warehouses',
            'view_warehouses',
            'create_warehouses',
            'edit_warehouses',
            'delete_warehouses',
        ]);

        $store = Store::create([
            'name' => $prefix . ' Store',
            'display_name' => $prefix . ' Store',
            'user_id' => $user->id,
            'status' => 1,
        ]);

        $tenant = MultiTenant::create(['store_id' => $store->id]);
        $store->update(['tenant_id' => $tenant->id]);
        $user->update(['tenant_id' => $tenant->id]);
        UserStore::create(['user_id' => $user->id, 'store_id' => $store->id]);

        $plan = Plan::create([
            'name' => "{$prefix} Plan",
            'price' => 0,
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
            'roles_permission' => true,
        ]);
        DB::table('plan_limits')->insert([
            'plan_id' => $plan->id,
            'max_stores' => -1,
            'max_users' => -1,
            'max_products' => -1,
            'max_customers' => -1,
            'max_suppliers' => -1,
            'max_warehouses' => -1,
        ]);
        Subscription::create([
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'payment_type' => Subscription::TYPE_MANUAL,
            'plan_amount' => 0,
            'payable_amount' => 0,
            'plan_frequency' => Plan::MONTHLY,
            'start_date' => now()->subDay(),
            'end_date' => now()->addMonth(),
            'status' => Subscription::ACTIVE,
            'is_paid' => true,
        ]);

        return [$user->fresh(), $store->fresh()];
    }

    public function test_1_warehouse_default_configuration_and_all_registered_forms(): void
    {
        Sanctum::actingAs($this->storeAAdmin, ['*']);

        $formsRes = $this->getJson('/api/form-field-settings/forms')->assertStatus(200);
        $keys = collect($formsRes->json('data'))->pluck('key')->all();
        $this->assertEquals(['customer', 'supplier', 'product', 'expense', 'warehouse'], $keys);

        $resp = $this->getJson("/api/form-field-settings?form_key=warehouse&store_id={$this->storeA->id}")
            ->assertStatus(200);

        $fields = $resp->json('data.fields');
        $this->assertTrue($fields['name']['is_protected']);
        $this->assertTrue($fields['name']['is_visible']);
        $this->assertTrue($fields['name']['is_required']);

        foreach (['code', 'warehouse_type', 'phone', 'email', 'address', 'city', 'zip_code', 'country'] as $optField) {
            $this->assertArrayHasKey($optField, $fields);
            $this->assertFalse($fields[$optField]['is_protected']);
            $this->assertTrue($fields[$optField]['is_visible']);
            $this->assertFalse($fields[$optField]['is_required']);
        }
    }

    public function test_3_4_5_6_store_isolation_save_reload_custom_labels_help_text_and_reset(): void
    {
        Sanctum::actingAs($this->storeAAdmin, ['*']);

        $saveResp = $this->postJson('/api/form-field-settings', [
            'store_id' => $this->storeA->id,
            'form_key' => 'warehouse',
            'fields' => [
                'code' => [
                    'field_key' => 'code',
                    'is_visible' => true,
                    'is_required' => true,
                    'custom_label' => 'Branch Code',
                    'help_text' => 'Unique short identifier for this branch.',
                ],
                'phone' => [
                    'field_key' => 'phone',
                    'is_visible' => false,
                    'is_required' => true, // Must be auto-unrequired since hidden
                ],
            ],
        ])->assertStatus(200);

        $this->assertEquals('Branch Code', $saveResp->json('data.fields.code.custom_label'));
        $this->assertEquals('Branch Code', $saveResp->json('data.fields.code.display_label'));
        $this->assertEquals('Unique short identifier for this branch.', $saveResp->json('data.fields.code.help_text'));
        $this->assertTrue($saveResp->json('data.fields.code.is_required'));
        $this->assertFalse($saveResp->json('data.fields.phone.is_visible'));
        $this->assertFalse($saveResp->json('data.fields.phone.is_required'));

        // Reload Store A configuration
        $reloadResp = $this->getJson("/api/form-field-settings?form_key=warehouse&store_id={$this->storeA->id}")
            ->assertStatus(200);
        $this->assertEquals('Branch Code', $reloadResp->json('data.fields.code.custom_label'));
        $this->assertFalse($reloadResp->json('data.fields.phone.is_visible'));

        // Store B remains isolated with defaults
        Sanctum::actingAs($this->storeBAdmin, ['*']);
        $storeBResp = $this->getJson("/api/form-field-settings?form_key=warehouse&store_id={$this->storeB->id}")
            ->assertStatus(200);
        $this->assertNull($storeBResp->json('data.fields.code.custom_label'));
        $this->assertFalse($storeBResp->json('data.fields.code.is_required'));
        $this->assertTrue($storeBResp->json('data.fields.phone.is_visible'));

        // Reset Store A defaults
        Sanctum::actingAs($this->storeAAdmin, ['*']);
        $resetResp = $this->postJson('/api/form-field-settings/reset', [
            'store_id' => $this->storeA->id,
            'form_key' => 'warehouse',
        ])->assertStatus(200);

        $this->assertNull($resetResp->json('data.fields.code.custom_label'));
        $this->assertFalse($resetResp->json('data.fields.code.is_required'));
        $this->assertTrue($resetResp->json('data.fields.phone.is_visible'));
    }

    public function test_7_8_9_10_protected_name_optional_hidden_fields_and_code_uniqueness(): void
    {
        Sanctum::actingAs($this->storeAAdmin, ['*']);

        // Attempt to hide/unrequire protected name and hide phone/city/country/email/address
        $saved = $this->postJson('/api/form-field-settings', [
            'store_id' => $this->storeA->id,
            'form_key' => 'warehouse',
            'fields' => [
                'name' => ['field_key' => 'name', 'is_visible' => false, 'is_required' => false],
                'phone' => ['field_key' => 'phone', 'is_visible' => false, 'is_required' => false],
                'country' => ['field_key' => 'country', 'is_visible' => false, 'is_required' => false],
                'city' => ['field_key' => 'city', 'is_visible' => false, 'is_required' => false],
                'email' => ['field_key' => 'email', 'is_visible' => false, 'is_required' => false],
                'address' => ['field_key' => 'address', 'is_visible' => false, 'is_required' => false],
            ],
        ])->assertStatus(200);

        // Protected name stays visible and required
        $this->assertTrue($saved->json('data.fields.name.is_visible'));
        $this->assertTrue($saved->json('data.fields.name.is_required'));

        // Missing warehouse name is rejected (422)
        $this->postJson('/api/warehouses', [
            'store_id' => $this->storeA->id,
            'code' => 'WH-01',
        ])->assertStatus(422);

        // Creating warehouse with only name + code succeeds when contact/address fields are hidden
        $create1 = $this->postJson('/api/warehouses', [
            'store_id' => $this->storeA->id,
            'name' => 'Central Hub',
            'code' => 'wh-01',
        ])->assertStatus(201);
        $this->assertEquals('WH-01', $create1->json('data.attributes.code'));

        // Duplicate code within same tenant (even lowercase) is rejected with 422
        $this->postJson('/api/warehouses', [
            'store_id' => $this->storeA->id,
            'name' => 'Second Hub',
            'code' => 'wh-01',
        ])->assertStatus(422);

        // Duplicate name within same tenant is rejected with 422
        $this->postJson('/api/warehouses', [
            'store_id' => $this->storeA->id,
            'name' => 'Central Hub',
            'code' => 'WH-02',
        ])->assertStatus(422);

        // Duplicate code across different tenant (Store B) IS allowed
        Sanctum::actingAs($this->storeBAdmin, ['*']);
        $this->postJson('/api/warehouses', [
            'store_id' => $this->storeB->id,
            'name' => 'Central Hub',
            'code' => 'wh-01',
        ])->assertStatus(201);
    }

    public function test_11_12_tenant_isolation_and_rbac_restrictions(): void
    {
        // Unauthenticated rejected (401)
        $this->getJson('/api/form-field-settings/config?form_key=warehouse')->assertStatus(401);

        // Store A admin cannot read or mutate Store B settings (403)
        Sanctum::actingAs($this->storeAAdmin, ['*']);
        $this->getJson("/api/form-field-settings?form_key=warehouse&store_id={$this->storeB->id}")
            ->assertStatus(403);
        $this->postJson('/api/form-field-settings', [
            'store_id' => $this->storeB->id,
            'form_key' => 'warehouse',
            'fields' => ['phone' => ['field_key' => 'phone', 'is_visible' => false]],
        ])->assertStatus(403);

        // Staff with create_warehouses can read form-field-settings/config?form_key=warehouse (200)
        $whRole = Role::withoutGlobalScope('tenant')->create([
            'name' => 'WhCreator_' . uniqid(),
            'guard_name' => 'web',
            'tenant_id' => $this->storeA->tenant_id,
            'owner_user_id' => $this->storeAAdmin->id,
            'store_id' => $this->storeA->id,
            'is_active' => true,
        ]);
        $whRole->syncPermissions(Permission::whereIn('name', ['create_warehouses'])->pluck('id')->all());

        $whCreator = User::withoutGlobalScope('tenant')->create([
            'tenant_id' => $this->storeA->tenant_id,
            'first_name' => 'Wh',
            'last_name' => 'Staff',
            'email' => 'wh_staff_' . uniqid() . '@stockmate.local',
            'password' => Hash::make('Password@123'),
            'email_verified_at' => now(),
            'status' => 1,
        ]);
        $whCreator->syncRoles([$whRole]);
        UserStore::create(['user_id' => $whCreator->id, 'store_id' => $this->storeA->id]);

        // View-only staff cannot fetch config or mutate settings (403)
        $viewRole = Role::withoutGlobalScope('tenant')->create([
            'name' => 'WhViewer_' . uniqid(),
            'guard_name' => 'web',
            'tenant_id' => $this->storeA->tenant_id,
            'owner_user_id' => $this->storeAAdmin->id,
            'store_id' => $this->storeA->id,
            'is_active' => true,
        ]);
        $viewRole->syncPermissions(Permission::whereIn('name', ['view_warehouses', 'view_expenses'])->pluck('id')->all());

        $whViewer = User::withoutGlobalScope('tenant')->create([
            'tenant_id' => $this->storeA->tenant_id,
            'first_name' => 'Wh',
            'last_name' => 'Viewer',
            'email' => 'wh_view_' . uniqid() . '@stockmate.local',
            'password' => Hash::make('Password@123'),
            'email_verified_at' => now(),
            'status' => 1,
        ]);
        $whViewer->syncRoles([$viewRole]);
        UserStore::create(['user_id' => $whViewer->id, 'store_id' => $this->storeA->id]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Sanctum::actingAs($whCreator, ['*']);
        $this->getJson('/api/form-field-settings/config?form_key=warehouse')
            ->assertStatus(200)
            ->assertJsonPath('data.form.key', 'warehouse');
        $this->postJson('/api/form-field-settings', [
            'store_id' => $this->storeA->id,
            'form_key' => 'warehouse',
            'fields' => ['phone' => ['field_key' => 'phone', 'is_visible' => false]],
        ])->assertStatus(403);

        Sanctum::actingAs($whViewer, ['*']);
        $this->getJson('/api/form-field-settings/config?form_key=warehouse')->assertStatus(403);
    }

    public function test_13_14_15_hidden_field_preservation_full_crud_and_existing_forms_regression(): void
    {
        Sanctum::actingAs($this->storeAAdmin, ['*']);

        // Create warehouse with full details (legacy/full behavior)
        $createRes = $this->postJson('/api/warehouses', [
            'store_id' => $this->storeA->id,
            'name' => 'Full Legacy Warehouse',
            'code' => 'LEG-01',
            'warehouse_type' => 'retail',
            'phone' => '01711112222',
            'email' => 'legacy@wh.local',
            'address' => '42 Harbor Road',
            'city' => 'Dhaka',
            'zip_code' => '1205',
            'country' => 'Bangladesh',
            'status' => true,
            'pos_enabled' => true,
        ])->assertStatus(201);

        $whId = $createRes->json('data.id');

        // Hide code, phone, email, address, city, zip_code, country, warehouse_type
        $this->postJson('/api/form-field-settings', [
            'store_id' => $this->storeA->id,
            'form_key' => 'warehouse',
            'fields' => [
                'code' => ['field_key' => 'code', 'is_visible' => false, 'is_required' => false],
                'warehouse_type' => ['field_key' => 'warehouse_type', 'is_visible' => false, 'is_required' => false],
                'phone' => ['field_key' => 'phone', 'is_visible' => false, 'is_required' => false],
                'email' => ['field_key' => 'email', 'is_visible' => false, 'is_required' => false],
                'address' => ['field_key' => 'address', 'is_visible' => false, 'is_required' => false],
                'city' => ['field_key' => 'city', 'is_visible' => false, 'is_required' => false],
                'zip_code' => ['field_key' => 'zip_code', 'is_visible' => false, 'is_required' => false],
                'country' => ['field_key' => 'country', 'is_visible' => false, 'is_required' => false],
            ],
        ])->assertStatus(200);

        // Update only name, status, and pos_enabled (hidden fields omitted or null)
        $updateRes = $this->putJson("/api/warehouses/{$whId}", [
            'store_id' => $this->storeA->id,
            'name' => 'Renamed Legacy Warehouse',
            'code' => null,
            'phone' => null,
            'email' => null,
            'address' => null,
            'city' => null,
            'zip_code' => null,
            'country' => null,
            'status' => false,
            'pos_enabled' => false,
        ])->assertStatus(200);

        // All historical hidden values are preserved, while name/status/pos_enabled updated
        $this->assertEquals('Renamed Legacy Warehouse', $updateRes->json('data.attributes.name'));
        $this->assertFalse($updateRes->json('data.attributes.status'));
        $this->assertFalse($updateRes->json('data.attributes.pos_enabled'));

        $fresh = Warehouse::withoutGlobalScopes()->find($whId);
        $this->assertEquals('LEG-01', $fresh->code);
        $this->assertEquals('retail', $fresh->warehouse_type);
        $this->assertEquals('01711112222', $fresh->phone);
        $this->assertEquals('legacy@wh.local', $fresh->email);
        $this->assertEquals('42 Harbor Road', $fresh->address);
        $this->assertEquals('Dhaka', $fresh->city);
        $this->assertEquals('1205', $fresh->zip_code);
        $this->assertEquals('Bangladesh', $fresh->country);

        // Existing forms (customer, supplier, product, expense) remain intact in Registry
        foreach (['customer', 'supplier', 'product', 'expense', 'warehouse'] as $formKey) {
            $def = DynamicFormFieldRegistry::getFormDefinition($formKey);
            $this->assertNotNull($def);
            $this->assertNotEmpty($def['fields']);
        }
    }
}
