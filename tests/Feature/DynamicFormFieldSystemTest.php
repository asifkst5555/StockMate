<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\MultiTenant;
use App\Models\Plan;
use App\Models\Role;
use App\Models\Permission;
use App\Models\Store;
use App\Models\Subscription;
use App\Models\User;
use App\Models\UserStore;
use App\Services\DynamicForm\DynamicFormConfigurationService;
use App\Services\DynamicForm\DynamicFormFieldRegistry;
use App\Services\DynamicForm\DynamicFormValidationService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DynamicFormFieldSystemTest extends TestCase
{
    use DatabaseTransactions;

    protected User $adminUser;
    protected User $otherUser;
    protected User $superAdminUser;
    protected Store $storeA;
    protected Store $storeB;
    protected DynamicFormConfigurationService $configService;
    protected DynamicFormValidationService $validationService;

    private function createTenantAdmin(string $prefix): array
    {
        $user = User::withoutGlobalScope('tenant')->create([
            'first_name' => $prefix,
            'last_name' => 'Admin',
            'email' => strtolower($prefix) . '_' . uniqid() . '@stockmate.local',
            'phone' => (string) random_int(1000000000, 9999999999),
            'password' => Hash::make('Password@123'),
            'email_verified_at' => now(),
            'status' => 1,
        ]);
        $user->assignRole(Role::ADMIN);

        // Ensure permissions exist and are granted
        $permissions = ['manage_customers', 'manage_setting'];
        foreach ($permissions as $permName) {
            $perm = Permission::firstOrCreate(['name' => $permName, 'guard_name' => 'web']);
            if (!$user->hasPermissionTo($permName)) {
                $user->givePermissionTo($perm);
            }
        }

        $store = Store::create([
            'name' => $prefix . ' Store ' . uniqid(),
            'user_id' => $user->id,
            'status' => 1,
        ]);

        $tenant = MultiTenant::create(['store_id' => $store->id]);
        $store->update(['tenant_id' => $tenant->id]);
        $user->update(['tenant_id' => $tenant->id]);
        UserStore::create(['user_id' => $user->id, 'store_id' => $store->id]);

        $plan = Plan::first();
        if ($plan) {
            Subscription::create([
                'user_id' => $user->id,
                'plan_id' => $plan->id,
                'payment_type' => Subscription::TYPE_FREE,
                'plan_amount' => 0,
                'payable_amount' => 0,
                'plan_frequency' => Plan::MONTHLY,
                'start_date' => now(),
                'end_date' => now()->addDays(30),
                'status' => Subscription::ACTIVE,
            ]);
        }

        return [$user->fresh(), $store->fresh(), $tenant->fresh()];
    }

    protected function setUp(): void
    {
        parent::setUp();
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        $this->configService = app(DynamicFormConfigurationService::class);
        $this->validationService = app(DynamicFormValidationService::class);

        [$this->adminUser, $this->storeA] = $this->createTenantAdmin('AdminUser');
        [$this->otherUser, $this->storeB] = $this->createTenantAdmin('OtherUser');

        $this->superAdminUser = User::withoutGlobalScope('tenant')->create([
            'first_name' => 'Super',
            'last_name' => 'Admin',
            'email' => 'superadmin_' . uniqid() . '@stockmate.local',
            'phone' => (string) random_int(1000000000, 9999999999),
            'password' => Hash::make('Password@123'),
            'email_verified_at' => now(),
            'status' => 1,
        ]);
        $this->superAdminUser->assignRole(Role::SUPER_ADMIN);

        $plan = Plan::first();
        if ($plan) {
            Subscription::create([
                'user_id' => $this->superAdminUser->id,
                'plan_id' => $plan->id,
                'payment_type' => Subscription::TYPE_FREE,
                'plan_amount' => 0,
                'payable_amount' => 0,
                'plan_frequency' => Plan::MONTHLY,
                'start_date' => now(),
                'end_date' => now()->addDays(30),
                'status' => Subscription::ACTIVE,
            ]);
        }
    }

    /**
     * Test 1: Baseline registry returns all customer fields with correct defaults.
     */
    public function test_default_customer_configuration_returns_expected_fields(): void
    {
        $defaults = DynamicFormFieldRegistry::getDefaultSettings('customer');

        $this->assertArrayHasKey('name', $defaults);
        $this->assertArrayHasKey('email', $defaults);
        $this->assertArrayHasKey('phone', $defaults);
        $this->assertArrayHasKey('dob', $defaults);
        $this->assertArrayHasKey('country', $defaults);
        $this->assertArrayHasKey('city', $defaults);
        $this->assertArrayHasKey('address', $defaults);

        $this->assertTrue($defaults['name']['is_protected']);
        $this->assertTrue($defaults['name']['is_visible']);
        $this->assertTrue($defaults['name']['is_required']);

        $this->assertFalse($defaults['email']['is_protected']);
        $this->assertTrue($defaults['email']['is_visible']);
        $this->assertTrue($defaults['email']['is_required']);

        $this->assertFalse($defaults['dob']['is_required']);
    }

    /**
     * Test 2: Protected mandatory fields (like name) cannot be hidden or made optional.
     */
    public function test_protected_mandatory_field_cannot_be_hidden_or_made_optional(): void
    {
        // Attempt to hide and make name optional
        $tamperedSettings = [
            'name' => [
                'field_key' => 'name',
                'is_visible' => false,
                'is_required' => false,
                'custom_label' => 'Custom Name',
            ],
        ];

        $saved = $this->configService->saveStoreConfiguration(
            $this->storeA->id,
            'customer',
            $tamperedSettings,
            $this->storeA->tenant_id
        );

        // Assert system protected logic forcefully kept name visible and required
        $nameField = $saved['fields']['name'];
        $this->assertTrue($nameField['is_protected']);
        $this->assertTrue($nameField['is_visible']);
        $this->assertTrue($nameField['is_required']);

        // Assert validation rules still mandate required for name
        $rules = $this->validationService->getRules('customer', $this->storeA->id);
        $this->assertStringContainsString('required', $rules['name']);
    }

    /**
     * Test 3: Store isolation ensures configuration does not bleed across stores.
     */
    public function test_store_isolation_settings_do_not_bleed_between_stores(): void
    {
        // Store A hides email and customizes address label
        $this->configService->saveStoreConfiguration(
            $this->storeA->id,
            'customer',
            [
                'email' => [
                    'field_key' => 'email',
                    'is_visible' => false,
                    'is_required' => false,
                ],
                'address' => [
                    'field_key' => 'address',
                    'is_visible' => true,
                    'is_required' => false,
                    'custom_label' => 'Store A Delivery Line',
                ],
            ],
            $this->storeA->tenant_id
        );

        $configA = $this->configService->getStoreConfiguration($this->storeA->id, 'customer');
        $configB = $this->configService->getStoreConfiguration($this->storeB->id, 'customer');

        // Store A has email hidden
        $this->assertFalse($configA['fields']['email']['is_visible']);
        $this->assertEquals('Store A Delivery Line', $configA['fields']['address']['custom_label']);

        // Store B retains system defaults (email is visible and required)
        $this->assertTrue($configB['fields']['email']['is_visible']);
        $this->assertTrue($configB['fields']['email']['is_required']);
        $this->assertNull($configB['fields']['address']['custom_label']);
    }

    /**
     * Test 4: Creating a customer without optional fields succeeds.
     */
    public function test_customer_creation_without_optional_fields_succeeds(): void
    {
        // Configure Store A to make phone, country, city, address optional
        $this->configService->saveStoreConfiguration(
            $this->storeA->id,
            'customer',
            [
                'phone' => ['field_key' => 'phone', 'is_visible' => true, 'is_required' => false],
                'country' => ['field_key' => 'country', 'is_visible' => true, 'is_required' => false],
                'city' => ['field_key' => 'city', 'is_visible' => true, 'is_required' => false],
                'address' => ['field_key' => 'address', 'is_visible' => true, 'is_required' => false],
                'email' => ['field_key' => 'email', 'is_visible' => true, 'is_required' => true],
            ],
            $this->storeA->tenant_id
        );

        Sanctum::actingAs($this->adminUser, ['*']);

        $response = $this->postJson('/api/customers', [
            'store_id' => $this->storeA->id,
            'name' => 'Minimal Customer ' . uniqid(),
            'email' => 'cust_' . uniqid() . '@test.com',
            // phone, country, city, address omitted
        ]);

        $response->assertStatus(201);
        $this->assertNotNull($response->json('data.id'));
    }

    /**
     * Test 5: Creating a customer when fields are hidden succeeds and leaves them null.
     */
    public function test_customer_creation_with_hidden_fields_succeeds(): void
    {
        // Configure Store A to hide email, phone, and address
        $this->configService->saveStoreConfiguration(
            $this->storeA->id,
            'customer',
            [
                'email' => ['field_key' => 'email', 'is_visible' => false, 'is_required' => false],
                'phone' => ['field_key' => 'phone', 'is_visible' => false, 'is_required' => false],
                'address' => ['field_key' => 'address', 'is_visible' => false, 'is_required' => false],
                'country' => ['field_key' => 'country', 'is_visible' => true, 'is_required' => false],
                'city' => ['field_key' => 'city', 'is_visible' => true, 'is_required' => false],
            ],
            $this->storeA->tenant_id
        );

        Sanctum::actingAs($this->adminUser, ['*']);

        $customerName = 'Hidden Fields Customer ' . uniqid();
        $response = $this->postJson('/api/customers', [
            'store_id' => $this->storeA->id,
            'name' => $customerName,
        ]);

        $response->assertStatus(201);
        $customerId = $response->json('data.id');

        $customer = Customer::withoutGlobalScopes()->find($customerId);
        $this->assertNotNull($customer);
        $this->assertEquals($customerName, $customer->name);
        $this->assertNull($customer->email);
        $this->assertNull($customer->phone);
    }

    /**
     * Test 6: Unauthorized store access is rejected with HTTP 403.
     */
    public function test_unauthorized_store_access_is_rejected(): void
    {
        // otherUser attempts to modify storeA which they do not own or have assignment to
        Sanctum::actingAs($this->otherUser, ['*']);

        $response = $this->postJson('/api/form-field-settings', [
            'store_id' => $this->storeA->id,
            'form_key' => 'customer',
            'fields' => [
                'email' => ['field_key' => 'email', 'is_visible' => false, 'is_required' => false],
            ],
        ]);

        $response->assertStatus(403);
    }

    /**
     * Test 7: Reset to defaults restores all original configurations.
     */
    public function test_reset_to_default_restores_all_fields(): void
    {
        // Customize Store A
        $this->configService->saveStoreConfiguration(
            $this->storeA->id,
            'customer',
            [
                'email' => [
                    'field_key' => 'email',
                    'is_visible' => false,
                    'is_required' => false,
                    'custom_label' => 'Custom Email Label',
                ],
            ],
            $this->storeA->tenant_id
        );

        Sanctum::actingAs($this->adminUser, ['*']);

        $response = $this->postJson('/api/form-field-settings/reset', [
            'store_id' => $this->storeA->id,
            'form_key' => 'customer',
        ]);

        $response->assertStatus(200);
        $fields = $response->json('data.fields');

        // Email is restored to visible and required, custom label reset to null
        $this->assertTrue($fields['email']['is_visible']);
        $this->assertTrue($fields['email']['is_required']);
        $this->assertNull($fields['email']['custom_label']);
    }

    /**
     * Test 8: Editing an existing customer must NEVER erase hidden field values.
     */
    public function test_edit_customer_preserves_existing_hidden_fields(): void
    {
        // Create an existing customer with full details
        $originalEmail = 'preserve_' . uniqid() . '@example.com';
        $originalPhone = '9876543210';
        $originalAddress = '123 Main Street Suite 4';

        $customer = Customer::create([
            'tenant_id' => $this->adminUser->tenant_id,
            'name' => 'Original Customer ' . uniqid(),
            'email' => $originalEmail,
            'phone' => $originalPhone,
            'country' => 'United States',
            'city' => 'New York',
            'address' => $originalAddress,
        ]);

        // Store A hides email and address
        $this->configService->saveStoreConfiguration(
            $this->storeA->id,
            'customer',
            [
                'email' => ['field_key' => 'email', 'is_visible' => false, 'is_required' => false],
                'address' => ['field_key' => 'address', 'is_visible' => false, 'is_required' => false],
                'phone' => ['field_key' => 'phone', 'is_visible' => true, 'is_required' => false],
                'country' => ['field_key' => 'country', 'is_visible' => true, 'is_required' => false],
                'city' => ['field_key' => 'city', 'is_visible' => true, 'is_required' => false],
            ],
            $this->storeA->tenant_id
        );

        Sanctum::actingAs($this->adminUser, ['*']);

        // Update customer with new name and new phone, with email and address omitted/null
        $response = $this->putJson("/api/customers/{$customer->id}", [
            'store_id' => $this->storeA->id,
            'name' => 'Updated Name ' . uniqid(),
            'phone' => '5551234567',
            'country' => 'United States',
            'city' => 'Buffalo',
            'email' => null, // Hidden field sent as null
            'address' => null, // Hidden field sent as null
        ]);

        $response->assertStatus(200);

        // Verify the database record has updated name and phone, but PRESERVED original email and address
        $refreshed = Customer::withoutGlobalScopes()->find($customer->id);
        $this->assertEquals('5551234567', $refreshed->phone);
        $this->assertEquals('Buffalo', $refreshed->city);
        $this->assertEquals($originalEmail, $refreshed->email, 'Hidden email must not be erased on edit');
        $this->assertEquals($originalAddress, $refreshed->address, 'Hidden address must not be erased on edit');
    }

    /**
     * Test 9: Super Admin can configure any store.
     */
    public function test_superadmin_can_manage_any_store_configuration(): void
    {
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
        $this->superAdminUser->load('permissions', 'roles');

        Sanctum::actingAs($this->superAdminUser, ['*']);

        // Super Admin configures Store A (owned by another user)
        $response = $this->postJson('/api/form-field-settings', [
            'store_id' => $this->storeA->id,
            'form_key' => 'customer',
            'fields' => [
                'email' => ['field_key' => 'email', 'is_visible' => true, 'is_required' => false],
            ],
        ]);

        $response->assertStatus(200);
        $this->assertFalse($response->json('data.fields.email.is_required'));
    }

    /**
     * Test 10: Missing configuration cleanly falls back to system defaults.
     */
    public function test_missing_configuration_fallback_to_defaults(): void
    {
        // Brand new store with zero database settings
        $newStore = Store::create([
            'name' => 'Clean Store ' . uniqid(),
            'user_id' => $this->adminUser->id,
            'status' => 1,
        ]);

        $config = $this->configService->getStoreConfiguration($newStore->id, 'customer');

        $this->assertNotEmpty($config['fields']);
        $this->assertTrue($config['fields']['name']['is_protected']);
        $this->assertTrue($config['fields']['name']['is_required']);
        $this->assertTrue($config['fields']['email']['is_required']);

        $rules = $this->validationService->getRules('customer', $newStore->id);
        $this->assertStringContainsString('required', $rules['name']);
        $this->assertStringContainsString('required', $rules['email']);
    }

    /**
     * Test 11: Unauthenticated request to form field settings is rejected.
     */
    public function test_unauthenticated_user_cannot_access_settings(): void
    {
        $responseGet = $this->getJson('/api/form-field-settings?store_id=' . $this->storeA->id);
        $responseGet->assertStatus(401);

        $responsePost = $this->postJson('/api/form-field-settings', [
            'store_id' => $this->storeA->id,
            'form_key' => 'customer',
            'fields' => [],
        ]);
        $responsePost->assertStatus(401);
    }

    /**
     * Test 12: User without manage_setting permission is rejected with HTTP 403.
     */
    public function test_user_without_permission_cannot_access_settings(): void
    {
        // Create user without manage_setting
        $limitedUser = User::withoutGlobalScope('tenant')->create([
            'first_name' => 'Cashier',
            'last_name' => 'Limited',
            'email' => 'cashier_' . uniqid() . '@stockmate.local',
            'phone' => (string) random_int(1000000000, 9999999999),
            'password' => Hash::make('Password@123'),
            'email_verified_at' => now(),
            'status' => 1,
        ]);
        UserStore::create(['user_id' => $limitedUser->id, 'store_id' => $this->storeA->id]);

        $plan = Plan::first();
        if ($plan) {
            Subscription::create([
                'user_id' => $limitedUser->id,
                'plan_id' => $plan->id,
                'payment_type' => Subscription::TYPE_FREE,
                'plan_amount' => 0,
                'payable_amount' => 0,
                'plan_frequency' => Plan::MONTHLY,
                'start_date' => now(),
                'end_date' => now()->addDays(30),
                'status' => Subscription::ACTIVE,
            ]);
        }

        Sanctum::actingAs($limitedUser, ['*']);

        $responseGet = $this->getJson('/api/form-field-settings?store_id=' . $this->storeA->id);
        $responseGet->assertStatus(403);

        $responsePost = $this->postJson('/api/form-field-settings', [
            'store_id' => $this->storeA->id,
            'form_key' => 'customer',
            'fields' => [],
        ]);
        $responsePost->assertStatus(403);
    }

    /**
     * Test 13: Required fields are rejected when empty (HTTP 422).
     */
    public function test_required_field_is_rejected_when_empty(): void
    {
        Sanctum::actingAs($this->adminUser, ['*']);

        // Attempt creating customer with empty name
        $response = $this->postJson('/api/customers', [
            'store_id' => $this->storeA->id,
            'name' => '',
            'email' => 'valid_' . uniqid() . '@example.com',
        ]);

        $response->assertStatus(422);
        $this->assertFalse($response->json('success') ?? true);
        $this->assertStringContainsString('name', strtolower($response->json('message') ?? ''));
    }

    /**
     * Test 14: Invalid email format is rejected even when email is configured as optional (HTTP 422).
     */
    public function test_invalid_email_format_is_rejected_when_supplied(): void
    {
        // Configure email as optional
        $this->configService->saveStoreConfiguration(
            $this->storeA->id,
            'customer',
            [
                'email' => ['field_key' => 'email', 'is_visible' => true, 'is_required' => false],
            ],
            $this->storeA->tenant_id
        );

        Sanctum::actingAs($this->adminUser, ['*']);

        // Supply an invalid email format
        $response = $this->postJson('/api/customers', [
            'store_id' => $this->storeA->id,
            'name' => 'Valid Name ' . uniqid(),
            'email' => 'not-an-email-address',
        ]);

        $response->assertStatus(422);
        $this->assertFalse($response->json('success') ?? true);
        $this->assertStringContainsString('email', strtolower($response->json('message') ?? ''));
    }

    /**
     * Test 15: Mass assignment protection ensures client cannot tamper with tenant_id.
     */
    public function test_mass_assignment_protection_on_customer(): void
    {
        // Configure Store A to make other fields optional
        $this->configService->saveStoreConfiguration(
            $this->storeA->id,
            'customer',
            [
                'phone' => ['field_key' => 'phone', 'is_visible' => true, 'is_required' => false],
                'country' => ['field_key' => 'country', 'is_visible' => true, 'is_required' => false],
                'city' => ['field_key' => 'city', 'is_visible' => true, 'is_required' => false],
                'address' => ['field_key' => 'address', 'is_visible' => true, 'is_required' => false],
            ],
            $this->storeA->tenant_id
        );

        Sanctum::actingAs($this->adminUser, ['*']);

        $fakeTenantId = 'tampered-tenant-' . uniqid();
        $response = $this->postJson('/api/customers', [
            'store_id' => $this->storeA->id,
            'name' => 'Security Audit Customer ' . uniqid(),
            'email' => 'audit_' . uniqid() . '@example.com',
            'tenant_id' => $fakeTenantId, // Tampered tenant ID
        ]);

        $response->assertStatus(201);
        $customerId = $response->json('data.id');

        $customer = Customer::withoutGlobalScopes()->find($customerId);
        $this->assertNotNull($customer);
        // Multitenantable trait automatically enforces the authenticated user's tenant_id
        $this->assertEquals($this->adminUser->tenant_id, $customer->tenant_id);
        $this->assertNotEquals($fakeTenantId, $customer->tenant_id);
    }
}
