<?php

namespace Tests\Feature;

use App\Models\Currency;
use App\Models\MultiTenant;
use App\Models\Plan;
use App\Models\ProductCategory;
use App\Models\Role;
use App\Models\Permission;
use App\Models\Store;
use App\Models\StoreDashboardCategory;
use App\Models\StoreDashboardSetting;
use App\Models\Subscription;
use App\Models\User;
use App\Models\UserStore;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StoreDashboardSystemTest extends TestCase
{
    use DatabaseTransactions;

    private User $ownerA;
    private User $ownerB;
    private Store $storeA;
    private Store $storeB;

    private function createTenantAdmin(string $prefix): array
    {
        $user = User::withoutGlobalScope('tenant')->create([
            'first_name' => $prefix,
            'last_name' => 'Admin',
            'email' => strtolower($prefix) . '_' . uniqid() . '@example.com',
            'phone' => (string) random_int(1000000000, 9999999999),
            'password' => Hash::make('Password@123'),
            'email_verified_at' => now(),
            'status' => 1,
        ]);
        $user->assignRole(Role::ADMIN);

        $store = Store::create([
            'name' => $prefix . ' Store',
            'user_id' => $user->id,
            'status' => 1,
        ]);
        $tenant = MultiTenant::create(['store_id' => $store->id]);
        $store->update(['tenant_id' => $tenant->id]);
        $user->update(['tenant_id' => $tenant->id]);
        UserStore::create(['user_id' => $user->id, 'store_id' => $store->id]);

        $plan = Plan::first();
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

        return [$user->fresh(), $store->fresh(), $tenant->fresh()];
    }

    protected function setUp(): void
    {
        parent::setUp();
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        [$this->ownerA, $this->storeA] = $this->createTenantAdmin('OwnerA');
        [$this->ownerB, $this->storeB] = $this->createTenantAdmin('OwnerB');
    }

    public function test_store_a_and_store_b_have_isolated_dashboard_categories(): void
    {
        $this->actingAs($this->ownerA, 'sanctum');

        $catA = ProductCategory::create([
            'name' => 'Produce A',
            'tenant_id' => $this->storeA->tenant_id,
        ]);

        $dashCatA = StoreDashboardCategory::create([
            'store_id' => $this->storeA->id,
            'tenant_id' => $this->storeA->tenant_id,
            'product_category_id' => $catA->id,
            'display_title' => 'Fresh Produce Store A',
            'description' => 'Store A only description',
            'icon' => 'leaf',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        // Query Store A config
        $responseA = $this->getJson("/api/dashboard-store-config?store_id={$this->storeA->id}");
        $responseA->assertOk();
        $catsA = $responseA->json('data.categories');
        $this->assertCount(1, $catsA);
        $this->assertEquals('Fresh Produce Store A', $catsA[0]['display_title']);

        // Switch acting user to Owner B
        $this->actingAs($this->ownerB, 'sanctum');

        $catB = ProductCategory::create([
            'name' => 'Electronics B',
            'tenant_id' => $this->storeB->tenant_id,
        ]);

        $dashCatB = StoreDashboardCategory::create([
            'store_id' => $this->storeB->id,
            'tenant_id' => $this->storeB->tenant_id,
            'product_category_id' => $catB->id,
            'display_title' => 'Smartphones Store B',
            'description' => 'Store B only description',
            'icon' => 'tag',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        // Query Store B config
        $responseB = $this->getJson("/api/dashboard-store-config?store_id={$this->storeB->id}");
        $responseB->assertOk();
        $catsB = $responseB->json('data.categories');
        $this->assertCount(1, $catsB);
        $this->assertEquals('Smartphones Store B', $catsB[0]['display_title']);

        // Assert Store B categories NEVER contain Store A categories
        $this->assertFalse(collect($catsB)->contains('display_title', 'Fresh Produce Store A'));
    }

    public function test_maximum_8_dashboard_categories_enforced(): void
    {
        $this->actingAs($this->ownerA, 'sanctum');

        // Create 8 categories
        for ($i = 1; $i <= 8; $i++) {
            $cat = ProductCategory::create([
                'name' => "Category {$i}",
                'tenant_id' => $this->storeA->tenant_id,
            ]);

            StoreDashboardCategory::create([
                'store_id' => $this->storeA->id,
                'tenant_id' => $this->storeA->tenant_id,
                'product_category_id' => $cat->id,
                'display_title' => "Title {$i}",
                'sort_order' => $i,
                'is_active' => true,
            ]);
        }

        $this->assertEquals(8, StoreDashboardCategory::where('store_id', $this->storeA->id)->count());

        // Try creating 9th category via API
        $cat9 = ProductCategory::create([
            'name' => 'Category 9',
            'tenant_id' => $this->storeA->tenant_id,
        ]);

        $response = $this->postJson('/api/dashboard-customization/categories', [
            'store_id' => $this->storeA->id,
            'product_category_id' => $cat9->id,
            'display_title' => 'Title 9',
        ]);

        $response->assertStatus(422);
        $this->assertStringContainsString('Maximum 8 dashboard categories', $response->json('message'));
    }

    public function test_duplicate_main_category_mapping_rejected(): void
    {
        $this->actingAs($this->ownerA, 'sanctum');

        $cat = ProductCategory::create([
            'name' => 'Bakery',
            'tenant_id' => $this->storeA->tenant_id,
        ]);

        // First mapping succeeds
        $res1 = $this->postJson('/api/dashboard-customization/categories', [
            'store_id' => $this->storeA->id,
            'product_category_id' => $cat->id,
            'display_title' => 'Bakery Shortcut 1',
        ]);
        $res1->assertOk();

        // Second mapping to same main category fails
        $res2 = $this->postJson('/api/dashboard-customization/categories', [
            'store_id' => $this->storeA->id,
            'product_category_id' => $cat->id,
            'display_title' => 'Bakery Shortcut 2',
        ]);
        $res2->assertStatus(422);
        $this->assertStringContainsString('already added', $res2->json('message'));
    }

    public function test_disabled_dashboard_categories_not_displayed_in_public_endpoint(): void
    {
        $this->actingAs($this->ownerA, 'sanctum');

        $cat = ProductCategory::create([
            'name' => 'Beverages',
            'tenant_id' => $this->storeA->tenant_id,
        ]);

        $dashCat = StoreDashboardCategory::create([
            'store_id' => $this->storeA->id,
            'tenant_id' => $this->storeA->tenant_id,
            'product_category_id' => $cat->id,
            'display_title' => 'Beverages Shortcut',
            'is_active' => false, // disabled
        ]);

        // Endpoint returns only active categories
        $res = $this->getJson("/api/dashboard-store-config?store_id={$this->storeA->id}");
        $res->assertOk();
        $this->assertCount(0, $res->json('data.categories'));

        // Toggle to active
        $dashCat->is_active = true;
        $dashCat->save();

        $resActive = $this->getJson("/api/dashboard-store-config?store_id={$this->storeA->id}");
        $resActive->assertOk();
        $this->assertCount(1, $resActive->json('data.categories'));
    }

    public function test_unauthorized_store_access_prevented(): void
    {
        // Owner B attempts to add category to Store A
        $this->actingAs($this->ownerB, 'sanctum');

        $cat = ProductCategory::create([
            'name' => 'Hacker Cat',
            'tenant_id' => $this->storeA->tenant_id,
        ]);

        $response = $this->postJson('/api/dashboard-customization/categories', [
            'store_id' => $this->storeA->id,
            'product_category_id' => $cat->id,
            'display_title' => 'Hacked Shortcut',
        ]);

        $response->assertStatus(403);
    }

    public function test_deleting_dashboard_shortcut_does_not_delete_product_category(): void
    {
        $this->actingAs($this->ownerA, 'sanctum');

        $cat = ProductCategory::create([
            'name' => 'Safe Category',
            'tenant_id' => $this->storeA->tenant_id,
        ]);

        $dashCat = StoreDashboardCategory::create([
            'store_id' => $this->storeA->id,
            'tenant_id' => $this->storeA->tenant_id,
            'product_category_id' => $cat->id,
            'display_title' => 'Safe Shortcut',
            'is_active' => true,
        ]);

        $deleteRes = $this->deleteJson("/api/dashboard-customization/categories/{$dashCat->id}");
        $deleteRes->assertOk();

        // Dashboard shortcut is gone
        $this->assertNull(StoreDashboardCategory::find($dashCat->id));

        // Original main product category is 100% intact!
        $this->assertNotNull(ProductCategory::withoutGlobalScopes()->find($cat->id));
    }

    public function test_store_isolation_and_authorization_on_dashboard_config(): void
    {
        // OwnerB cannot access storeA's dashboard config by passing store_id=storeA
        $this->actingAs($this->ownerB, 'sanctum');

        $response = $this->getJson("/api/dashboard-store-config?store_id={$this->storeA->id}");
        $response->assertOk();
        // resolveStore returns null for unauthorized storeId, yielding default banner and null store
        $this->assertNull($response->json('data.store'));
        $this->assertEquals('No active store found', $response->json('message'));
    }
}
