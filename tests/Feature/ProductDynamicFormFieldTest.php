<?php

namespace Tests\Feature;

use App\Models\BaseUnit;
use App\Models\Brand;
use App\Models\MainProduct;
use App\Models\MultiTenant;
use App\Models\Permission;
use App\Models\Plan;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Role;
use App\Models\Store;
use App\Models\Subscription;
use App\Models\Unit;
use App\Models\User;
use App\Models\UserStore;
use App\Services\DynamicForm\DynamicFormConfigurationService;
use App\Services\DynamicForm\DynamicFormFieldRegistry;
use App\Services\DynamicForm\DynamicFormValidationService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProductDynamicFormFieldTest extends TestCase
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

        $permissions = [
            'manage_products', 'create_products', 'edit_products', 'view_products', 'delete_products',
            'manage_product_categories', 'create_product_categories', 'edit_product_categories', 'view_product_categories',
            'manage_brands', 'manage_units', 'manage_setting',
        ];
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

        [$this->adminUser, $this->storeA] = $this->createTenantAdmin('ProdAdminA');
        [$this->otherUser, $this->storeB] = $this->createTenantAdmin('ProdAdminB');

        $this->superAdminUser = User::withoutGlobalScope('tenant')->create([
            'first_name' => 'Super',
            'last_name' => 'Admin',
            'email' => 'superadmin_prod_' . uniqid() . '@stockmate.local',
            'phone' => (string) random_int(1000000000, 9999999999),
            'password' => Hash::make('Password@123'),
            'email_verified_at' => now(),
            'status' => 1,
        ]);
        $this->superAdminUser->assignRole(Role::ADMIN);
        $superPerm = Permission::firstOrCreate(['name' => 'manage_setting', 'guard_name' => 'web']);
        $this->superAdminUser->givePermissionTo($superPerm);
    }

    private function createProductDependencies(User $user): array
    {
        $tenantId = $user->tenant_id;

        $category = ProductCategory::withoutGlobalScope('tenant')->create([
            'name' => 'Category ' . uniqid(),
            'tenant_id' => $tenantId,
        ]);

        $brand = Brand::withoutGlobalScope('tenant')->create([
            'name' => 'Brand ' . uniqid(),
            'tenant_id' => $tenantId,
        ]);

        $baseUnit = BaseUnit::withoutGlobalScope('tenant')->create([
            'name' => 'BaseUnit ' . uniqid(),
            'tenant_id' => $tenantId,
        ]);

        $unit = Unit::withoutGlobalScope('tenant')->create([
            'name' => 'Pieces ' . uniqid(),
            'short_name' => 'pc',
            'base_unit' => $baseUnit->id,
            'tenant_id' => $tenantId,
        ]);

        return [$category, $brand, $unit];
    }

    /** 1. Default product configuration verification */
    public function test_default_product_configuration_has_all_protected_and_configurable_fields(): void
    {
        $defaultConfig = DynamicFormFieldRegistry::getFormDefinition('product');

        $this->assertIsArray($defaultConfig);
        $this->assertArrayHasKey('fields', $defaultConfig);

        $fields = $defaultConfig['fields'];

        // 6 Protected fields
        $protectedFields = ['name', 'code', 'product_category_id', 'product_unit', 'product_cost', 'product_price'];
        foreach ($protectedFields as $fieldKey) {
            $this->assertArrayHasKey($fieldKey, $fields, "Missing protected field: {$fieldKey}");
            $this->assertTrue($fields[$fieldKey]['is_protected'], "Field {$fieldKey} should be protected");
            $this->assertTrue($fields[$fieldKey]['default_visible'], "Field {$fieldKey} should be visible");
            $this->assertTrue($fields[$fieldKey]['default_required'], "Field {$fieldKey} should be required");
        }

        // Configurable fields
        $configurableFields = ['brand_id', 'barcode_symbol', 'order_tax', 'tax_type', 'notes', 'stock_alert'];
        foreach ($configurableFields as $fieldKey) {
            $this->assertArrayHasKey($fieldKey, $fields, "Missing configurable field: {$fieldKey}");
            $this->assertFalse($fields[$fieldKey]['is_protected'], "Field {$fieldKey} should not be protected");
        }
    }

    /** 2. Store-specific configuration can hide brand and make tax optional */
    public function test_store_specific_configuration_can_hide_brand_and_make_tax_optional(): void
    {
        $this->configService->saveStoreConfiguration((int) $this->storeA->id, 'product', [
            'brand_id' => [
                'is_visible' => false,
                'is_required' => false,
            ],
            'order_tax' => [
                'is_visible' => true,
                'is_required' => false,
            ],
        ]);

        $config = $this->configService->getStoreConfiguration((int) $this->storeA->id, 'product');

        $this->assertFalse($config['fields']['brand_id']['is_visible']);
        $this->assertFalse($config['fields']['brand_id']['is_required']);
        $this->assertTrue($config['fields']['order_tax']['is_visible']);
        $this->assertFalse($config['fields']['order_tax']['is_required']);
    }

    /** 3. Store A and Store B configuration isolation */
    public function test_store_a_and_store_b_configuration_isolation(): void
    {
        $this->configService->saveStoreConfiguration((int) $this->storeA->id, 'product', [
            'brand_id' => ['is_visible' => false, 'is_required' => false],
        ]);

        $this->configService->saveStoreConfiguration((int) $this->storeB->id, 'product', [
            'brand_id' => ['is_visible' => true, 'is_required' => true],
        ]);

        $configA = $this->configService->getStoreConfiguration((int) $this->storeA->id, 'product');
        $configB = $this->configService->getStoreConfiguration((int) $this->storeB->id, 'product');

        $this->assertFalse($configA['fields']['brand_id']['is_visible']);
        $this->assertTrue($configB['fields']['brand_id']['is_visible']);
        $this->assertTrue($configB['fields']['brand_id']['is_required']);
    }

    /** 4. Unconfigured store falls back to system defaults */
    public function test_unconfigured_store_falls_back_to_system_defaults(): void
    {
        $storeC = Store::create([
            'name' => 'Store C ' . uniqid(),
            'user_id' => $this->adminUser->id,
            'status' => 1,
        ]);

        $config = $this->configService->getStoreConfiguration((int) $storeC->id, 'product');
        $defaultConfig = DynamicFormFieldRegistry::getFormDefinition('product');

        $this->assertSame(
            $defaultConfig['fields']['brand_id']['default_visible'],
            $config['fields']['brand_id']['is_visible']
        );
        $this->assertSame(
            $defaultConfig['fields']['name']['default_required'],
            $config['fields']['name']['is_required']
        );
    }

    /** 5. Protected name cannot be hidden or optional */
    public function test_protected_name_cannot_be_hidden_or_optional(): void
    {
        $this->configService->saveStoreConfiguration((int) $this->storeA->id, 'product', [
            'name' => ['is_visible' => false, 'is_required' => false],
        ]);

        $config = $this->configService->getStoreConfiguration((int) $this->storeA->id, 'product');
        $this->assertTrue($config['fields']['name']['is_visible'], 'Protected name must remain visible');
        $this->assertTrue($config['fields']['name']['is_required'], 'Protected name must remain required');
    }

    /** 6. Protected code cannot be hidden or optional */
    public function test_protected_code_cannot_be_hidden_or_optional(): void
    {
        $this->configService->saveStoreConfiguration((int) $this->storeA->id, 'product', [
            'code' => ['is_visible' => false, 'is_required' => false],
        ]);

        $config = $this->configService->getStoreConfiguration((int) $this->storeA->id, 'product');
        $this->assertTrue($config['fields']['code']['is_visible'], 'Protected code must remain visible');
        $this->assertTrue($config['fields']['code']['is_required'], 'Protected code must remain required');
    }

    /** 7. Protected category cannot be hidden or optional */
    public function test_protected_category_cannot_be_hidden_or_optional(): void
    {
        $this->configService->saveStoreConfiguration((int) $this->storeA->id, 'product', [
            'product_category_id' => ['is_visible' => false, 'is_required' => false],
        ]);

        $config = $this->configService->getStoreConfiguration((int) $this->storeA->id, 'product');
        $this->assertTrue($config['fields']['product_category_id']['is_visible'], 'Protected category must remain visible');
        $this->assertTrue($config['fields']['product_category_id']['is_required'], 'Protected category must remain required');
    }

    /** 8. Protected unit cannot be hidden or optional */
    public function test_protected_unit_cannot_be_hidden_or_optional(): void
    {
        $this->configService->saveStoreConfiguration((int) $this->storeA->id, 'product', [
            'product_unit' => ['is_visible' => false, 'is_required' => false],
        ]);

        $config = $this->configService->getStoreConfiguration((int) $this->storeA->id, 'product');
        $this->assertTrue($config['fields']['product_unit']['is_visible'], 'Protected unit must remain visible');
        $this->assertTrue($config['fields']['product_unit']['is_required'], 'Protected unit must remain required');
    }

    /** 9. Protected cost and price cannot be hidden or optional */
    public function test_protected_cost_and_price_cannot_be_hidden_or_optional(): void
    {
        $this->configService->saveStoreConfiguration((int) $this->storeA->id, 'product', [
            'product_cost' => ['is_visible' => false, 'is_required' => false],
            'product_price' => ['is_visible' => false, 'is_required' => false],
        ]);

        $config = $this->configService->getStoreConfiguration((int) $this->storeA->id, 'product');
        $this->assertTrue($config['fields']['product_cost']['is_visible'], 'Protected cost must remain visible');
        $this->assertTrue($config['fields']['product_cost']['is_required'], 'Protected cost must remain required');
        $this->assertTrue($config['fields']['product_price']['is_visible'], 'Protected price must remain visible');
        $this->assertTrue($config['fields']['product_price']['is_required'], 'Protected price must remain required');
    }

    /** 10. Unbranded product creation succeeds when brand is optional or hidden */
    public function test_unbranded_product_creation_succeeds_when_brand_is_optional_or_hidden(): void
    {
        $this->configService->saveStoreConfiguration((int) $this->storeA->id, 'product', [
            'brand_id' => ['is_visible' => false, 'is_required' => false],
        ]);

        [$category, $brand, $unit] = $this->createProductDependencies($this->adminUser);

        Sanctum::actingAs($this->adminUser);

        $code = 'NOBRAND_' . uniqid();
        $payload = [
            'store_id' => (int) $this->storeA->id,
            'name' => 'Unbranded Item',
            'product_code' => $code,
            'code' => $code,
            'product_type' => 1,
            'product_category_id' => $category->id,
            'brand_id' => null,
            'product_unit' => $unit->id,
            'sale_unit' => $unit->id,
            'purchase_unit' => $unit->id,
            'product_cost' => 50,
            'product_price' => 75,
            'barcode_symbol' => 1,
        ];

        $response = $this->postJson('/api/main-products', $payload);
        $response->assertSuccessful();

        $this->assertDatabaseHas('products', [
            'code' => $code,
            'brand_id' => null,
        ]);
    }

    /** 11. Optional notes and tax accept empty values */
    public function test_optional_notes_and_tax_accept_empty_values(): void
    {
        $this->configService->saveStoreConfiguration((int) $this->storeA->id, 'product', [
            'brand_id' => ['is_visible' => false, 'is_required' => false],
            'notes' => ['is_visible' => true, 'is_required' => false],
            'order_tax' => ['is_visible' => true, 'is_required' => false],
        ]);

        [$category, $brand, $unit] = $this->createProductDependencies($this->adminUser);

        Sanctum::actingAs($this->adminUser);

        $code = 'OPT_' . uniqid();
        $payload = [
            'store_id' => (int) $this->storeA->id,
            'name' => 'Optional Fields Item',
            'product_code' => $code,
            'code' => $code,
            'product_type' => 1,
            'product_category_id' => $category->id,
            'brand_id' => null,
            'product_unit' => $unit->id,
            'sale_unit' => $unit->id,
            'purchase_unit' => $unit->id,
            'product_cost' => 60,
            'product_price' => 90,
            'barcode_symbol' => 1,
            'notes' => null,
            'order_tax' => null,
        ];

        $response = $this->postJson('/api/main-products', $payload);
        $response->assertSuccessful();

        $this->assertDatabaseHas('products', [
            'code' => $code,
            'notes' => null,
        ]);
    }

    /** 12. Hidden existing values are preserved on update */
    public function test_hidden_existing_values_are_preserved_on_update(): void
    {
        [$category, $brand, $unit] = $this->createProductDependencies($this->adminUser);

        Sanctum::actingAs($this->adminUser);

        // First create with brand and note
        $code = 'ORIG_' . uniqid();
        $payload = [
            'store_id' => (int) $this->storeA->id,
            'name' => 'Product To Hide',
            'product_code' => $code,
            'code' => $code,
            'product_type' => 1,
            'product_category_id' => $category->id,
            'brand_id' => $brand->id,
            'product_unit' => $unit->id,
            'sale_unit' => $unit->id,
            'purchase_unit' => $unit->id,
            'product_cost' => 100,
            'product_price' => 150,
            'barcode_symbol' => 1,
            'notes' => 'Original Secret Note',
        ];

        $createRes = $this->postJson('/api/main-products', $payload);
        $createRes->assertSuccessful();

        $mainProduct = MainProduct::where('code', $code)->first();
        $this->assertNotNull($mainProduct);
        $mainProductId = $mainProduct->id;

        // Now store A hides brand_id and notes
        $this->configService->saveStoreConfiguration((int) $this->storeA->id, 'product', [
            'brand_id' => ['is_visible' => false, 'is_required' => false],
            'notes' => ['is_visible' => false, 'is_required' => false],
        ]);

        // Update product without brand_id and without notes
        $updatePayload = [
            'store_id' => (int) $this->storeA->id,
            'name' => 'Product Name Updated',
            'product_code' => $code,
            'product_category_id' => $category->id,
            'product_unit' => $unit->id,
            'sale_unit' => $unit->id,
            'purchase_unit' => $unit->id,
            'barcode_symbol' => 1,
        ];

        $updateRes = $this->putJson("/api/main-products/{$mainProductId}", $updatePayload);
        $updateRes->assertSuccessful();

        // Check that child product preserved brand_id and notes
        $childProduct = Product::where('main_product_id', $mainProductId)->first();
        $this->assertNotNull($childProduct);
        $this->assertEquals($brand->id, $childProduct->brand_id, 'Original brand_id must be preserved');
        $this->assertEquals('Original Secret Note', $childProduct->notes, 'Original notes must be preserved');
    }

    /** 13. Unauthorized user cannot update form field settings */
    public function test_unauthorized_user_cannot_update_form_field_settings(): void
    {
        $unauth = User::withoutGlobalScope('tenant')->create([
            'first_name' => 'NoPerm',
            'last_name' => 'User',
            'email' => 'noperm_' . uniqid() . '@stockmate.local',
            'phone' => (string) random_int(1000000000, 9999999999),
            'password' => Hash::make('Password@123'),
            'status' => 1,
        ]);

        Sanctum::actingAs($unauth);

        $res = $this->postJson('/api/form-field-settings', [
            'store_id' => (int) $this->storeA->id,
            'form_key' => 'product',
            'fields' => [
                'brand_id' => ['is_visible' => false, 'is_required' => false],
            ],
        ]);

        $res->assertForbidden();
    }

    /** 14. Cross-store configuration access denied */
    public function test_cross_store_configuration_access_denied(): void
    {
        Sanctum::actingAs($this->adminUser);

        // Admin User belongs to Store A, attempts to configure Store B
        $res = $this->postJson('/api/form-field-settings', [
            'store_id' => (int) $this->storeB->id,
            'form_key' => 'product',
            'fields' => [
                'brand_id' => ['is_visible' => false, 'is_required' => false],
            ],
        ]);

        $res->assertForbidden();
    }

    /** 15. Mass-assignment protection blocks tenant_id tampering */
    public function test_mass_assignment_protection_blocks_tenant_id_tampering(): void
    {
        Sanctum::actingAs($this->adminUser);

        [$category, $brand, $unit] = $this->createProductDependencies($this->adminUser);

        $fakeTenantId = 'fake-tenant-99999';
        $code = 'TENANT_' . uniqid();
        $payload = [
            'tenant_id' => $fakeTenantId,
            'store_id' => (int) $this->storeA->id,
            'name' => 'Tamper Tenant Test',
            'product_code' => $code,
            'code' => $code,
            'product_type' => 1,
            'product_category_id' => $category->id,
            'brand_id' => $brand->id,
            'product_unit' => $unit->id,
            'sale_unit' => $unit->id,
            'purchase_unit' => $unit->id,
            'product_cost' => 10,
            'product_price' => 20,
            'barcode_symbol' => 1,
        ];

        $res = $this->postJson('/api/main-products', $payload);
        $res->assertSuccessful();

        $createdProduct = Product::where('code', $code)->first();
        $this->assertNotNull($createdProduct);
        $this->assertEquals($this->adminUser->tenant_id, $createdProduct->tenant_id, 'Tenant ID must be authenticated user tenant');
        $this->assertNotEquals($fakeTenantId, $createdProduct->tenant_id, 'Tenant ID must not be tampered');
    }
}
