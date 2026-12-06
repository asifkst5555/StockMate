<?php

namespace Tests\Feature;

use App\Models\BaseUnit;
use App\Models\Brand;
use App\Models\MainProduct;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Role;
use App\Models\MultiTenant;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProductCategoryManagementTest extends TestCase
{
    use DatabaseTransactions;

    private function createTenantUser(array $permissionNames): array
    {
        $tenantId = 'cat_test_' . Str::lower(Str::random(8));
        MultiTenant::create(['id' => $tenantId, 'store_id' => 'ct_' . Str::lower(Str::random(6))]);

        $role = Role::create([
            'name' => 'cat_role_' . Str::random(6),
            'display_name' => 'Cat Role',
            'guard_name' => 'web',
        ]);

        foreach ($permissionNames as $permName) {
            $perm = Permission::firstOrCreate(
                ['name' => $permName, 'guard_name' => 'web'],
                ['display_name' => $permName]
            );
            $role->givePermissionTo($perm);
        }

        $user = User::factory()->create([
            'tenant_id' => $tenantId,
            'email' => 'cat.' . Str::random(6) . '@stockmate.test',
        ]);
        $user->assignRole($role);

        return [$tenantId, $user];
    }

    private function createProductInCategory(string $tenantId, ProductCategory $category, string $name, string $code): Product
    {
        $brand = Brand::firstOrCreate(
            ['tenant_id' => $tenantId, 'name' => 'Test Brand'],
            ['description' => 'Test']
        );
        $baseUnit = BaseUnit::firstOrCreate(
            ['tenant_id' => $tenantId, 'name' => 'Piece'],
            ['is_default' => true]
        );
        $unit = Unit::firstOrCreate(
            ['tenant_id' => $tenantId, 'name' => 'Piece'],
            ['short_name' => 'pc', 'base_unit' => $baseUnit->id]
        );

        $mainProduct = MainProduct::create([
            'tenant_id' => $tenantId,
            'name' => $name,
            'code' => $code,
            'product_unit' => $unit->id,
            'product_type' => 1,
        ]);

        return Product::create([
            'tenant_id' => $tenantId,
            'main_product_id' => $mainProduct->id,
            'name' => $name,
            'code' => $code,
            'product_code' => $code,
            'barcode_symbol' => 1,
            'product_category_id' => $category->id,
            'brand_id' => $brand->id,
            'product_cost' => 10,
            'product_price' => 20,
            'product_unit' => $unit->id,
            'sale_unit' => $unit->id,
            'purchase_unit' => $unit->id,
            'stock_alert' => 5,
            'order_tax' => 0,
            'tax_type' => 1,
        ]);
    }

    public function test_category_list_search_product_count_and_category_scoped_products(): void
    {
        [$tenantId, $user] = $this->createTenantUser([
            'manage_product_categories',
            'view_products',
        ]);
        Sanctum::actingAs($user);

        $dairy = ProductCategory::create(['tenant_id' => $tenantId, 'name' => 'Dairy & Eggs']);
        $bakery = ProductCategory::create(['tenant_id' => $tenantId, 'name' => 'Fresh Bakery']);

        $this->createProductInCategory($tenantId, $dairy, 'Organic Milk 1L', 'SKU-MILK-1');
        $this->createProductInCategory($tenantId, $dairy, 'Cheddar Cheese', 'SKU-CHEESE-1');
        $this->createProductInCategory($tenantId, $bakery, 'Sourdough Bread', 'SKU-BREAD-1');

        // 1. Category list & search
        $listRes = $this->getJson('/api/product-categories?filter[search]=Dairy');
        $listRes->assertOk();
        $listData = $listRes->json('data');
        $this->assertCount(1, $listData);
        $this->assertEquals('Dairy & Eggs', $listData[0]['attributes']['name']);
        $this->assertEquals(2, $listData[0]['attributes']['products_count']);

        // 2. Category show by ID
        $showRes = $this->getJson('/api/product-categories/' . $dairy->id);
        $showRes->assertOk()
            ->assertJsonPath('data.id', $dairy->id)
            ->assertJsonPath('data.attributes.name', 'Dairy & Eggs')
            ->assertJsonPath('data.attributes.products_count', 2);

        // 3. Products filtered strictly by product_category_id
        $prodRes = $this->getJson('/api/main-products?product_category_id=' . $dairy->id);
        $prodRes->assertOk();
        $names = collect($prodRes->json('data'))->pluck('attributes.name')->all();
        $this->assertCount(2, $names);
        $this->assertContains('Organic Milk 1L', $names);
        $this->assertContains('Cheddar Cheese', $names);
        $this->assertNotContains('Sourdough Bread', $names);

        // 4. Search inside category preserves category scope
        $searchInCat = $this->getJson('/api/main-products?product_category_id=' . $dairy->id . '&filter[search]=Bread');
        $searchInCat->assertOk();
        $this->assertCount(0, $searchInCat->json('data'));
    }

    public function test_category_delete_blocks_when_products_exist_and_allows_when_empty(): void
    {
        [$tenantId, $user] = $this->createTenantUser(['manage_product_categories']);
        Sanctum::actingAs($user);

        $populated = ProductCategory::create(['tenant_id' => $tenantId, 'name' => 'Populated Cat']);
        $empty = ProductCategory::create(['tenant_id' => $tenantId, 'name' => 'Empty Cat']);
        $this->createProductInCategory($tenantId, $populated, 'Cat Product', 'SKU-CAT-1');

        // Block deleting category with products
        $blocked = $this->deleteJson('/api/product-categories/' . $populated->id);
        $blocked->assertStatus(422);
        $this->assertDatabaseHas('product_categories', ['id' => $populated->id]);
        $this->assertDatabaseHas('products', ['product_category_id' => $populated->id]);

        // Allow deleting empty category
        $deleted = $this->deleteJson('/api/product-categories/' . $empty->id);
        $deleted->assertOk();
        $this->assertDatabaseMissing('product_categories', ['id' => $empty->id]);
    }

    public function test_category_tenant_isolation_and_authorization(): void
    {
        [$tenantA, $userA] = $this->createTenantUser(['manage_product_categories', 'view_products']);
        [$tenantB, $userB] = $this->createTenantUser(['manage_product_categories', 'view_products']);

        $catA = ProductCategory::create(['tenant_id' => $tenantA, 'name' => 'Tenant A Only']);
        $this->createProductInCategory($tenantA, $catA, 'Tenant A Milk', 'SKU-TA-1');

        // Tenant B cannot see Tenant A's category or products
        Sanctum::actingAs($userB);
        $this->getJson('/api/product-categories/' . $catA->id)->assertStatus(404);
        $prodRes = $this->getJson('/api/main-products?product_category_id=' . $catA->id);
        $prodRes->assertOk();
        $this->assertCount(0, $prodRes->json('data'));

        // User without manage_product_categories is forbidden
        [$tenantC, $userNoPerm] = $this->createTenantUser(['view_products']);
        Sanctum::actingAs($userNoPerm);
        $this->getJson('/api/product-categories')->assertStatus(403);
    }
}
