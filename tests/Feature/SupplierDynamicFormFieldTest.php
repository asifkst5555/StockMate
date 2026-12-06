<?php

namespace Tests\Feature;

use App\Models\MultiTenant;
use App\Models\Plan;
use App\Models\Role;
use App\Models\Permission;
use App\Models\Store;
use App\Models\Subscription;
use App\Models\Supplier;
use App\Models\User;
use App\Models\UserStore;
use App\Services\DynamicForm\DynamicFormConfigurationService;
use App\Services\DynamicForm\DynamicFormFieldRegistry;
use App\Services\DynamicForm\DynamicFormValidationService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SupplierDynamicFormFieldTest extends TestCase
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
        $permissions = ['manage_suppliers', 'view_suppliers', 'create_suppliers', 'edit_suppliers', 'manage_setting'];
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

        [$this->adminUser, $this->storeA] = $this->createTenantAdmin('SupplierAdminA');
        [$this->otherUser, $this->storeB] = $this->createTenantAdmin('SupplierAdminB');

        $this->superAdminUser = User::withoutGlobalScope('tenant')->create([
            'first_name' => 'Super',
            'last_name' => 'Admin',
            'email' => 'superadmin_' . uniqid() . '@stockmate.local',
            'phone' => (string) random_int(1000000000, 9999999999),
            'password' => Hash::make('Password@123'),
            'email_verified_at' => now(),
            'status' => 1,
        ]);
        $this->superAdminUser->assignRole('superadmin');
    }

    /**
     * 1. Default Supplier configuration is returned for unconfigured store
     */
    public function test_default_supplier_configuration_is_returned_for_unconfigured_store(): void
    {
        Sanctum::actingAs($this->adminUser);

        $response = $this->getJson("/api/form-field-settings?form_key=supplier&store_id={$this->storeA->id}");

        $response->assertStatus(200);
        $response->assertJsonPath('data.form.key', 'supplier');
        $response->assertJsonPath('data.fields.name.is_protected', true);
        $response->assertJsonPath('data.fields.name.is_visible', true);
        $response->assertJsonPath('data.fields.name.is_required', true);
        $response->assertJsonPath('data.fields.email.is_protected', false);
        $response->assertJsonPath('data.fields.phone.is_protected', false);
        $response->assertJsonPath('data.fields.country.is_protected', false);
        $response->assertJsonPath('data.fields.city.is_protected', false);
        $response->assertJsonPath('data.fields.address.is_protected', false);
    }

    /**
     * 2. Store Admin can save store-specific supplier configuration
     */
    public function test_store_admin_can_save_store_specific_supplier_configuration(): void
    {
        Sanctum::actingAs($this->adminUser);

        $payload = [
            'store_id' => $this->storeA->id,
            'form_key' => 'supplier',
            'fields' => [
                'name' => ['field_key' => 'name', 'is_visible' => true, 'is_required' => true],
                'email' => ['field_key' => 'email', 'is_visible' => true, 'is_required' => false, 'custom_label' => 'Order Email'],
                'phone' => ['field_key' => 'phone', 'is_visible' => true, 'is_required' => true],
                'country' => ['field_key' => 'country', 'is_visible' => false, 'is_required' => false],
                'city' => ['field_key' => 'city', 'is_visible' => false, 'is_required' => false],
                'address' => ['field_key' => 'address', 'is_visible' => true, 'is_required' => false],
            ],
        ];

        $response = $this->postJson('/api/form-field-settings', $payload);

        $response->assertStatus(200);
        $response->assertJsonPath('data.fields.email.is_required', false);
        $response->assertJsonPath('data.fields.email.custom_label', 'Order Email');
        $response->assertJsonPath('data.fields.country.is_visible', false);
        $response->assertJsonPath('data.fields.city.is_visible', false);
    }

    /**
     * 3. Supplier settings are isolated between Store A and Store B
     */
    public function test_supplier_settings_are_isolated_between_store_a_and_store_b(): void
    {
        Sanctum::actingAs($this->adminUser);

        // Store A hides country
        $this->postJson('/api/form-field-settings', [
            'store_id' => $this->storeA->id,
            'form_key' => 'supplier',
            'fields' => [
                'country' => ['field_key' => 'country', 'is_visible' => false, 'is_required' => false],
            ],
        ])->assertStatus(200);

        // Store B is unconfigured and retains default country visibility
        Sanctum::actingAs($this->otherUser);
        $responseB = $this->getJson("/api/form-field-settings?form_key=supplier&store_id={$this->storeB->id}");

        $responseB->assertStatus(200);
        $responseB->assertJsonPath('data.fields.country.is_visible', true);
    }

    /**
     * 4. Unconfigured store falls back to registry defaults
     */
    public function test_unconfigured_store_falls_back_to_registry_defaults(): void
    {
        $defaults = DynamicFormFieldRegistry::getDefaultSettings('supplier');

        $this->assertArrayHasKey('name', $defaults);
        $this->assertArrayHasKey('email', $defaults);
        $this->assertArrayHasKey('phone', $defaults);
        $this->assertArrayHasKey('country', $defaults);
        $this->assertArrayHasKey('city', $defaults);
        $this->assertArrayHasKey('address', $defaults);
        $this->assertTrue($defaults['name']['is_protected']);
        $this->assertTrue($defaults['name']['is_required']);
    }

    /**
     * 5. Protected name cannot be hidden
     */
    public function test_protected_name_cannot_be_hidden(): void
    {
        Sanctum::actingAs($this->adminUser);

        $this->postJson('/api/form-field-settings', [
            'store_id' => $this->storeA->id,
            'form_key' => 'supplier',
            'fields' => [
                'name' => ['field_key' => 'name', 'is_visible' => false, 'is_required' => false],
            ],
        ])->assertStatus(200);

        // Name must remain visible
        $config = $this->configService->getStoreConfiguration($this->storeA->id, 'supplier');
        $this->assertTrue($config['fields']['name']['is_visible']);
    }

    /**
     * 6. Protected name cannot be made optional
     */
    public function test_protected_name_cannot_be_made_optional(): void
    {
        Sanctum::actingAs($this->adminUser);

        $this->postJson('/api/form-field-settings', [
            'store_id' => $this->storeA->id,
            'form_key' => 'supplier',
            'fields' => [
                'name' => ['field_key' => 'name', 'is_visible' => true, 'is_required' => false],
            ],
        ])->assertStatus(200);

        // Name must remain required
        $config = $this->configService->getStoreConfiguration($this->storeA->id, 'supplier');
        $this->assertTrue($config['fields']['name']['is_required']);
    }

    /**
     * 7. Hidden email is not required during creation
     */
    public function test_hidden_email_is_not_required_during_creation(): void
    {
        Sanctum::actingAs($this->adminUser);

        // Store A hides email and address
        $this->postJson('/api/form-field-settings', [
            'store_id' => $this->storeA->id,
            'form_key' => 'supplier',
            'fields' => [
                'email' => ['field_key' => 'email', 'is_visible' => false, 'is_required' => false],
                'address' => ['field_key' => 'address', 'is_visible' => false, 'is_required' => false],
            ],
        ])->assertStatus(200);

        $supplierName = 'Acme Supplies ' . uniqid();
        // Create supplier without email and address
        $response = $this->postJson('/api/suppliers', [
            'store_id' => $this->storeA->id,
            'name' => $supplierName,
            'phone' => '1234567890',
            'country' => 'United States',
            'city' => 'Chicago',
        ]);

        $response->assertStatus(201);
        $this->assertDatabaseHas('suppliers', [
            'name' => $supplierName,
            'tenant_id' => $this->adminUser->tenant_id,
        ]);
    }

    /**
     * 8. Optional email accepts empty value
     */
    public function test_optional_email_accepts_empty_value(): void
    {
        Sanctum::actingAs($this->adminUser);

        // Configure email as visible but optional
        $this->postJson('/api/form-field-settings', [
            'store_id' => $this->storeA->id,
            'form_key' => 'supplier',
            'fields' => [
                'email' => ['field_key' => 'email', 'is_visible' => true, 'is_required' => false],
            ],
        ])->assertStatus(200);

        $response = $this->postJson('/api/suppliers', [
            'store_id' => $this->storeA->id,
            'name' => 'Optional Email Supplier ' . uniqid(),
            'email' => null,
            'phone' => '9876543210',
            'country' => 'United States',
            'city' => 'Austin',
            'address' => '100 Main St',
        ]);

        $response->assertStatus(201);
    }

    /**
     * 9. Invalid supplied email is rejected even when email is optional
     */
    public function test_invalid_supplied_email_is_rejected_even_when_email_is_optional(): void
    {
        Sanctum::actingAs($this->adminUser);

        // Optional email
        $this->postJson('/api/form-field-settings', [
            'store_id' => $this->storeA->id,
            'form_key' => 'supplier',
            'fields' => [
                'email' => ['field_key' => 'email', 'is_visible' => true, 'is_required' => false],
            ],
        ])->assertStatus(200);

        $response = $this->postJson('/api/suppliers', [
            'store_id' => $this->storeA->id,
            'name' => 'Bad Email Supplier ' . uniqid(),
            'email' => 'not-an-email-at-all',
            'phone' => '1234567890',
            'country' => 'United States',
            'city' => 'Austin',
            'address' => '100 Main St',
        ]);

        $response->assertStatus(422);
    }

    /**
     * 10. Hidden existing values are preserved on update
     */
    public function test_hidden_existing_values_are_preserved_on_update(): void
    {
        Sanctum::actingAs($this->adminUser);

        // Create a supplier with full details
        $originalEmail = 'original_' . uniqid() . '@supplier.com';
        $supplier = Supplier::create([
            'tenant_id' => $this->adminUser->tenant_id,
            'name' => 'Preserved Supplier ' . uniqid(),
            'email' => $originalEmail,
            'phone' => '5551234567',
            'country' => 'Canada',
            'city' => 'Toronto',
            'address' => '456 King St',
        ]);

        // Hide email and country in Store A
        $this->postJson('/api/form-field-settings', [
            'store_id' => $this->storeA->id,
            'form_key' => 'supplier',
            'fields' => [
                'email' => ['field_key' => 'email', 'is_visible' => false, 'is_required' => false],
                'country' => ['field_key' => 'country', 'is_visible' => false, 'is_required' => false],
            ],
        ])->assertStatus(200);

        // Update supplier omitting email and country
        $updateResponse = $this->putJson("/api/suppliers/{$supplier->id}", [
            'store_id' => $this->storeA->id,
            'name' => 'Updated Supplier Name',
            'phone' => '5559998888',
            'city' => 'Vancouver',
            'address' => '789 Queen St',
        ]);

        $updateResponse->assertStatus(200);

        $supplier->refresh();
        $this->assertEquals('Updated Supplier Name', $supplier->name);
        $this->assertEquals($originalEmail, $supplier->email);
        $this->assertEquals('Canada', $supplier->country);
        $this->assertEquals('Vancouver', $supplier->city);
    }

    /**
     * 11. Unauthorized user cannot change settings
     */
    public function test_unauthorized_user_cannot_change_settings(): void
    {
        $unauth = User::withoutGlobalScope('tenant')->create([
            'first_name' => 'Unauthorized',
            'last_name' => 'User',
            'email' => 'unauth_' . uniqid() . '@stockmate.local',
            'phone' => (string) random_int(1000000000, 9999999999),
            'password' => Hash::make('Password@123'),
            'status' => 1,
        ]);

        Sanctum::actingAs($unauth);

        $response = $this->postJson('/api/form-field-settings', [
            'store_id' => $this->storeA->id,
            'form_key' => 'supplier',
            'fields' => [
                'email' => ['field_key' => 'email', 'is_visible' => false, 'is_required' => false],
            ],
        ]);

        $response->assertStatus(403);
    }

    /**
     * 12. Cross-store configuration access is denied
     */
    public function test_cross_store_configuration_access_is_denied(): void
    {
        Sanctum::actingAs($this->adminUser);

        // Admin A tries to save configuration for Store B
        $response = $this->postJson('/api/form-field-settings', [
            'store_id' => $this->storeB->id,
            'form_key' => 'supplier',
            'fields' => [
                'email' => ['field_key' => 'email', 'is_visible' => false, 'is_required' => false],
            ],
        ]);

        $response->assertStatus(403);
    }

    /**
     * 13. tenant_id/store_id injection is rejected / blocked
     */
    public function test_mass_assignment_protection_blocks_tenant_and_id_tampering(): void
    {
        Sanctum::actingAs($this->adminUser);

        $fakeTenantId = 'injected_fake_tenant_' . uniqid();
        $securitySupplierName = 'Security Test Supplier ' . uniqid();

        $response = $this->postJson('/api/suppliers', [
            'store_id' => $this->storeA->id,
            'tenant_id' => $fakeTenantId,
            'id' => 999999,
            'name' => $securitySupplierName,
            'email' => 'security_' . uniqid() . '@supplier.com',
            'phone' => '1234567890',
            'country' => 'United States',
            'city' => 'Dallas',
            'address' => '300 Elm St',
        ]);

        $response->assertStatus(201);

        // Supplier must be bound to auth user's tenant_id, not the fake injected one
        $this->assertDatabaseHas('suppliers', [
            'name' => $securitySupplierName,
            'tenant_id' => $this->adminUser->tenant_id,
        ]);
        $this->assertDatabaseMissing('suppliers', [
            'tenant_id' => $fakeTenantId,
        ]);
    }

    /**
     * 14. Existing Supplier creation still works with full valid payload
     */
    public function test_existing_supplier_creation_still_works_with_full_valid_payload(): void
    {
        Sanctum::actingAs($this->adminUser);

        $name = 'Legacy Full Supplier ' . uniqid();
        $email = 'legacy_' . uniqid() . '@vendor.com';

        $response = $this->postJson('/api/suppliers', [
            'store_id' => $this->storeA->id,
            'name' => $name,
            'email' => $email,
            'phone' => '1112223333',
            'country' => 'United States',
            'city' => 'Seattle',
            'address' => '500 Pike St',
        ]);

        $response->assertStatus(201);
        $this->assertEquals($name, $response->json('data.attributes.name'));
        $this->assertEquals($email, $response->json('data.attributes.email'));
    }

    /**
     * 15. Existing Supplier update still works with valid payload
     */
    public function test_existing_supplier_update_still_works_with_valid_payload(): void
    {
        Sanctum::actingAs($this->adminUser);

        $supplier = Supplier::create([
            'tenant_id' => $this->adminUser->tenant_id,
            'name' => 'Initial Supplier ' . uniqid(),
            'email' => 'initial_' . uniqid() . '@vendor.com',
            'phone' => '2223334444',
            'country' => 'United States',
            'city' => 'Boston',
            'address' => '100 Beacon St',
        ]);

        $updatedName = 'Renamed Supplier ' . uniqid();
        $response = $this->putJson("/api/suppliers/{$supplier->id}", [
            'store_id' => $this->storeA->id,
            'name' => $updatedName,
            'email' => $supplier->email,
            'phone' => '9998887777',
            'country' => 'United States',
            'city' => 'Cambridge',
            'address' => '200 Main St',
        ]);

        $response->assertStatus(200);
        $supplier->refresh();
        $this->assertEquals($updatedName, $supplier->name);
        $this->assertEquals('Cambridge', $supplier->city);
    }
}
