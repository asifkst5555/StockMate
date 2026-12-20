<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckPlanFeature;
use App\Http\Middleware\CheckSubscription;
use App\Models\BaseUnit;
use App\Models\Brand;
use App\Models\MainProduct;
use App\Models\ManageStock;
use App\Models\MultiTenant;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Role;
use App\Models\Store;
use App\Models\Unit;
use App\Models\User;
use App\Models\UserStore;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Middlewares\PermissionMiddleware;
use Spatie\Permission\Middlewares\RoleMiddleware;
use Spatie\Permission\Middlewares\RoleOrPermissionMiddleware;
use Tests\TestCase;

class PosAllCategoriesPaginationTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            CheckSubscription::class,
            CheckPlanFeature::class,
            PermissionMiddleware::class,
            RoleMiddleware::class,
            RoleOrPermissionMiddleware::class,
        ]);
    }

    private function createStoreWithCatalog(string $suffix): array
    {
        $owner = User::create([
            'first_name' => 'Owner',
            'last_name' => $suffix,
            'email' => "poscat.{$suffix}." . Str::random(5) . '@example.test',
            'phone' => '017' . rand(10000000, 99999999),
            'password' => Hash::make('Password123!'),
            'email_verified_at' => now(),
            'status' => 1,
        ]);
        $store = Store::create([
            'name' => 'Catalog Store ' . $suffix,
            'user_id' => $owner->id,
            'status' => 1,
        ]);
        $tenant = MultiTenant::create(['store_id' => $store->id]);
        $store->update(['tenant_id' => $tenant->id]);
        $owner->update(['tenant_id' => $tenant->id]);
        UserStore::create(['user_id' => $owner->id, 'store_id' => $store->id]);

        $adminRole = Role::withoutGlobalScopes()->where('name', Role::ADMIN)->first();
        if ($adminRole) {
            $owner->assignRole($adminRole);
        }

        $warehouse = Warehouse::create([
            'tenant_id' => $tenant->id,
            'name' => "POS WH {$suffix}",
            'phone' => '01700000001',
            'country' => 'Bangladesh',
            'city' => 'Dhaka',
            'email' => "wh.{$suffix}@example.test",
            'zip_code' => '1207',
        ]);

        $baseUnit = BaseUnit::create([
            'tenant_id' => $tenant->id,
            'name' => 'piece_' . $suffix,
            'is_default' => 0,
        ]);
        $unit = Unit::create([
            'tenant_id' => $tenant->id,
            'name' => 'Piece ' . $suffix,
            'short_name' => 'pcs',
            'base_unit' => $baseUnit->id,
        ]);
        $brand = Brand::create([
            'tenant_id' => $tenant->id,
            'name' => 'Brand ' . $suffix,
        ]);

        $cat1 = ProductCategory::create(['tenant_id' => $tenant->id, 'name' => 'Category A ' . $suffix]);
        $cat2 = ProductCategory::create(['tenant_id' => $tenant->id, 'name' => 'Category B ' . $suffix]);
        $emptyCat = ProductCategory::create(['tenant_id' => $tenant->id, 'name' => 'Empty Cat ' . $suffix]);

        $makeProduct = function (string $name, string $code, int $catId, float $qty, bool $isActive = true) use (
            $tenant,
            $brand,
            $unit,
            $warehouse
        ): Product {
            $main = MainProduct::create([
                'tenant_id' => $tenant->id,
                'name' => $name,
                'code' => $code,
                'product_unit' => (string) $unit->id,
                'product_type' => MainProduct::SINGLE_PRODUCT,
            ]);
            $product = Product::create([
                'tenant_id' => $tenant->id,
                'main_product_id' => $main->id,
                'name' => $name,
                'code' => $code,
                'product_code' => $code,
                'product_category_id' => $catId,
                'brand_id' => $brand->id,
                'product_cost' => 50,
                'product_price' => 80,
                'product_unit' => (string) $unit->id,
                'sale_unit' => (string) $unit->id,
                'purchase_unit' => (string) $unit->id,
                'quantity_limit' => 0,
                'is_active' => $isActive,
            ]);
            ManageStock::create([
                'tenant_id' => $tenant->id,
                'warehouse_id' => $warehouse->id,
                'product_id' => $product->id,
                'quantity' => $qty,
            ]);

            return $product;
        };

        for ($i = 1; $i <= 15; $i++) {
            $makeProduct("Alpha {$suffix} {$i}", "ALP-{$suffix}-{$i}", $cat1->id, 10);
            $makeProduct("Beta {$suffix} {$i}", "BET-{$suffix}-{$i}", $cat2->id, 12);
        }

        $zeroStock = $makeProduct("Zero Stock {$suffix}", "ZERO-{$suffix}", $cat1->id, 0);
        $inactive = $makeProduct("Archived {$suffix}", "ARC-{$suffix}", $cat2->id, 5, false);

        return compact('owner', 'store', 'tenant', 'warehouse', 'brand', 'cat1', 'cat2', 'emptyCat', 'zeroStock', 'inactive');
    }

    public function test_all_categories_paginates_all_store_products_deterministically_without_duplicates_and_respects_filters(): void
    {
        $storeA = $this->createStoreWithCatalog('a_' . Str::lower(Str::random(4)));
        $storeB = $this->createStoreWithCatalog('b_' . Str::lower(Str::random(4)));

        Sanctum::actingAs($storeA['owner']);
        $whId = $storeA['warehouse']->id;

        // 1. All Categories Page 1 (page[size]=24, in_stock_only=1)
        $page1Resp = $this->getJson("/api/products?filter[brand_id]=&filter[product_category_id]=&warehouse_id={$whId}&filter[search]=&in_stock_only=1&page[size]=24&page[number]=1");
        $page1Resp->assertOk();
        $this->assertSame(30, $page1Resp->json('meta.total'));
        $page1Ids = collect($page1Resp->json('data'))->pluck('id')->all();
        $this->assertCount(24, $page1Ids);

        // 2. All Categories Page 2 -> remaining 6 products, zero overlap with Page 1
        $page2Resp = $this->getJson("/api/products?filter[brand_id]=&filter[product_category_id]=&warehouse_id={$whId}&filter[search]=&in_stock_only=1&page[size]=24&page[number]=2");
        $page2Resp->assertOk();
        $this->assertSame(30, $page2Resp->json('meta.total'));
        $page2Ids = collect($page2Resp->json('data'))->pluck('id')->all();
        $this->assertCount(6, $page2Ids);

        $combinedIds = array_merge($page1Ids, $page2Ids);
        $this->assertCount(30, array_unique($combinedIds));
        $this->assertNotContains($storeA['zeroStock']->id, $combinedIds);
        $this->assertNotContains($storeA['inactive']->id, $combinedIds);

        // Store B products never leak into Store A All Categories
        $storeBCheck = $this->getJson("/api/products?filter[brand_id]=&filter[product_category_id]=&warehouse_id={$storeB['warehouse']->id}&in_stock_only=1&page[size]=24&page[number]=1");
        $storeBCheck->assertOk();
        $this->assertEmpty(array_intersect($combinedIds, collect($storeBCheck->json('data'))->pluck('id')->all()));

        // 3. Individual category filter returns only that category's active in-stock products (15)
        $cat1Resp = $this->getJson("/api/products?filter[brand_id]=&filter[product_category_id]={$storeA['cat1']->id}&warehouse_id={$whId}&in_stock_only=1&page[size]=24&page[number]=1");
        $cat1Resp->assertOk();
        $this->assertSame(15, $cat1Resp->json('meta.total'));
        $this->assertCount(15, $cat1Resp->json('data'));

        // 4. Empty category returns 0 results cleanly
        $emptyResp = $this->getJson("/api/products?filter[brand_id]=&filter[product_category_id]={$storeA['emptyCat']->id}&warehouse_id={$whId}&in_stock_only=1&page[size]=24&page[number]=1");
        $emptyResp->assertOk();
        $this->assertSame(0, $emptyResp->json('meta.total'));
        $this->assertCount(0, $emptyResp->json('data'));

        // 5. Zero-stock products included when in_stock_only=0 (Show POS Stock Product ON)
        $withZeroResp = $this->getJson("/api/products?filter[brand_id]=&filter[product_category_id]=&warehouse_id={$whId}&in_stock_only=0&page[size]=24&page[number]=1");
        $withZeroResp->assertOk();
        $this->assertSame(31, $withZeroResp->json('meta.total'));
        // Newly created zeroStock product has highest ID so appears on page 1 under desc tie-breaker
        $this->assertContains($storeA['zeroStock']->id, collect($withZeroResp->json('data'))->pluck('id')->all());

        // 6. Search / barcode lookup works alongside warehouse and category
        $searchResp = $this->getJson("/api/products?filter[brand_id]=&filter[product_category_id]=&warehouse_id={$whId}&filter[search]=" . urlencode($storeA['zeroStock']->code) . "&in_stock_only=0&page[size]=24&page[number]=1");
        $searchResp->assertOk();
        $this->assertSame(1, $searchResp->json('meta.total'));
        $this->assertSame($storeA['zeroStock']->id, $searchResp->json('data.0.id'));
    }
}
