<?php

namespace Tests\Feature;

use App\Models\BaseUnit;
use App\Models\Brand;
use App\Models\MainProduct;
use App\Models\ManageStock;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Role;
use App\Models\Store;
use App\Models\StorePosCategoryOrder;
use App\Models\StorePosProductOrder;
use App\Models\Subscription;
use App\Models\Unit;
use App\Models\User;
use App\Models\UserStore;
use App\Models\Warehouse;
use App\Repositories\ProductRepository;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class StorePosDisplayOrderTest extends TestCase
{
    private User $owner;
    private User $managerA;
    private User $cashierA;
    private User $otherOwner;

    private string $tenantA;
    private string $tenantB;
    private string $tenantOther;

    private Store $storeA;
    private Store $storeB;
    private Store $storeOther;

    private Warehouse $warehouseA1;
    private Warehouse $warehouseA2;
    private Warehouse $warehouseB1;

    private Brand $brandA;
    private Unit $unitA;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createMinimalSchema();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->tenantA = 'pos-sort-a-' . Str::lower(Str::random(6));
        $this->tenantB = 'pos-sort-b-' . Str::lower(Str::random(6));
        $this->tenantOther = 'pos-sort-c-' . Str::lower(Str::random(6));

        $ownerRole = \App\Models\Role::withoutGlobalScopes()->create([
            'name' => Role::ADMIN,
            'display_name' => 'Admin',
            'guard_name' => 'web',
            'tenant_id' => null,
            'is_active' => true,
        ]);
        $cashierRole = \App\Models\Role::withoutGlobalScopes()->create([
            'name' => 'Cashier',
            'display_name' => 'Cashier',
            'guard_name' => 'web',
            'tenant_id' => $this->tenantA,
            'owner_user_id' => $this->owner->id ?? null,
            'store_id' => null,
            'is_active' => true,
        ]);
        $managerRole = \App\Models\Role::withoutGlobalScopes()->create([
            'name' => 'Manager',
            'display_name' => 'Manager',
            'guard_name' => 'web',
            'tenant_id' => $this->tenantA,
            'owner_user_id' => $this->owner->id ?? null,
            'store_id' => null,
            'is_active' => true,
        ]);

        $allPerms = [
            'manage_setting',
            'manage_pos_screen',
            'view_pos_screen',
            'manage_products',
            'edit_products',
            'view_products',
            'view_product_categories',
            'manage_product_categories',
        ];
        foreach ($allPerms as $permName) {
            \Spatie\Permission\Models\Permission::findOrCreate($permName, 'web');
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $ownerRole->syncPermissions($allPerms);
        $managerRole->syncPermissions($allPerms);
        $cashierRole->syncPermissions(['manage_pos_screen', 'view_pos_screen', 'view_products', 'view_product_categories']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->owner = User::create([
            'first_name' => 'Owner',
            'last_name' => 'MultiStore',
            'email' => 'owner.pos@stockmate.test',
            'password' => Hash::make('Secret123!'),
            'status' => 1,
            'email_verified_at' => now(),
            'tenant_id' => $this->tenantA,
        ]);
        $this->owner->assignRole($ownerRole);

        $this->managerA = User::create([
            'first_name' => 'Manager',
            'last_name' => 'StoreA',
            'email' => 'manager.a@stockmate.test',
            'password' => Hash::make('Secret123!'),
            'status' => 1,
            'email_verified_at' => now(),
            'tenant_id' => $this->tenantA,
        ]);
        $this->managerA->assignRole($managerRole);

        $this->cashierA = User::create([
            'first_name' => 'Cashier',
            'last_name' => 'StoreA',
            'email' => 'cashier.a@stockmate.test',
            'password' => Hash::make('Secret123!'),
            'status' => 1,
            'email_verified_at' => now(),
            'tenant_id' => $this->tenantA,
        ]);
        $this->cashierA->assignRole($cashierRole);

        $this->otherOwner = User::create([
            'first_name' => 'Other',
            'last_name' => 'Owner',
            'email' => 'other.owner@stockmate.test',
            'password' => Hash::make('Secret123!'),
            'status' => 1,
            'email_verified_at' => now(),
            'tenant_id' => $this->tenantOther,
        ]);
        $this->otherOwner->assignRole($ownerRole);

        $this->storeA = Store::create([
            'name' => 'NorthStar Manhattan',
            'tenant_id' => $this->tenantA,
            'user_id' => $this->owner->id,
            'status' => 1,
        ]);
        $this->storeB = Store::create([
            'name' => 'Hishna Brooklyn',
            'tenant_id' => $this->tenantB,
            'user_id' => $this->owner->id,
            'status' => 1,
        ]);
        $this->storeOther = Store::create([
            'name' => 'Competitor Store',
            'tenant_id' => $this->tenantOther,
            'user_id' => $this->otherOwner->id,
            'status' => 1,
        ]);

        UserStore::create(['user_id' => $this->owner->id, 'store_id' => $this->storeA->id]);
        UserStore::create(['user_id' => $this->owner->id, 'store_id' => $this->storeB->id]);
        UserStore::create(['user_id' => $this->managerA->id, 'store_id' => $this->storeA->id]);
        UserStore::create(['user_id' => $this->cashierA->id, 'store_id' => $this->storeA->id]);
        UserStore::create(['user_id' => $this->otherOwner->id, 'store_id' => $this->storeOther->id]);

        \App\Models\Role::withoutGlobalScopes()->whereIn('id', [$cashierRole->id, $managerRole->id])->update([
            'owner_user_id' => $this->owner->id,
            'store_id' => $this->storeA->id,
        ]);

        DB::table('plans')->insert([
            'id' => 1,
            'name' => 'Pro',
            'price' => 0,
            'frequency' => 1,
            'is_default' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('plan_features')->insert([
            'plan_id' => 1,
            'inventory_management' => 1,
            'pos_management' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ([$this->owner, $this->managerA, $this->cashierA, $this->otherOwner] as $u) {
            Subscription::create([
                'user_id' => $u->id,
                'plan_id' => 1,
                'plan_amount' => 0,
                'payable_amount' => 0,
                'plan_frequency' => 1,
                'start_date' => now()->subDay(),
                'end_date' => now()->addMonth(),
                'status' => Subscription::ACTIVE,
                'tenant_id' => $u->tenant_id,
            ]);
        }

        $this->warehouseA1 = Warehouse::create([
            'name' => 'Front Display',
            'tenant_id' => $this->tenantA,
            'store_id' => $this->storeA->id,
            'pos_enabled' => 1,
        ]);
        $this->warehouseA2 = Warehouse::create([
            'name' => 'Backroom Stock',
            'tenant_id' => $this->tenantA,
            'store_id' => $this->storeA->id,
            'pos_enabled' => 1,
        ]);
        $this->warehouseB1 = Warehouse::create([
            'name' => 'Brooklyn WH',
            'tenant_id' => $this->tenantB,
            'store_id' => $this->storeB->id,
            'pos_enabled' => 1,
        ]);

        $this->brandA = Brand::withoutEvents(fn () => Brand::create([
            'name' => 'Brand Alpha',
            'tenant_id' => $this->tenantA,
        ]));
        $baseA = BaseUnit::withoutEvents(fn () => BaseUnit::create([
            'name' => 'piece',
            'tenant_id' => $this->tenantA,
        ]));
        $this->unitA = Unit::withoutEvents(fn () => Unit::create([
            'name' => 'Piece',
            'short_name' => 'pc',
            'base_unit' => $baseA->id,
            'tenant_id' => $this->tenantA,
        ]));
    }

    public function test_store_isolation_cross_tenant_authorization_and_rbac_permissions(): void
    {
        $catA1 = $this->makeCategory('Beverages', $this->tenantA);
        $catA2 = $this->makeCategory('Snacks', $this->tenantA);
        $catB1 = $this->makeCategory('Spices', $this->tenantB);
        $catB2 = $this->makeCategory('Dairy', $this->tenantB);
        $catOther = $this->makeCategory('Foreign', $this->tenantOther);

        $pA1 = $this->makeProduct('Cola', $catA1, $this->tenantA, $this->warehouseA1, 5);
        $pA2 = $this->makeProduct('Water', $catA1, $this->tenantA, $this->warehouseA1, 5);
        $pB1 = $this->makeProduct('Turmeric', $catB1, $this->tenantB, $this->warehouseB1, 5);
        $pB2 = $this->makeProduct('Chili', $catB1, $this->tenantB, $this->warehouseB1, 5);

        // 1. Multi-store owner can configure Store A AND Store B independently without switching session tenant
        $resSaveA = $this->actingAs($this->owner, 'sanctum')->postJson('/api/pos-display-order/categories/reorder', [
            'store_id' => $this->storeA->id,
            'category_ids' => [$catA2->id, $catA1->id],
        ]);
        $resSaveA->assertOk();

        $resSaveB = $this->actingAs($this->owner, 'sanctum')->postJson('/api/pos-display-order/categories/reorder', [
            'store_id' => $this->storeB->id,
            'category_ids' => [$catB2->id, $catB1->id],
        ]);
        $resSaveB->assertOk();

        $this->actingAs($this->owner, 'sanctum')->postJson('/api/pos-display-order/products/reorder', [
            'store_id' => $this->storeA->id,
            'category_id' => $catA1->id,
            'product_ids' => [$pA1->id, $pA2->id],
        ])->assertOk();

        $this->actingAs($this->owner, 'sanctum')->postJson('/api/pos-display-order/products/reorder', [
            'store_id' => $this->storeB->id,
            'category_id' => $catB1->id,
            'product_ids' => [$pB1->id, $pB2->id],
        ])->assertOk();

        // Verify accurate active products_count returned for Store A ordering UI
        $catConfigCheck = $this->actingAs($this->owner, 'sanctum')
            ->getJson("/api/pos-display-order/categories?store_id={$this->storeA->id}");
        $catConfigCheck->assertOk();
        $catA1Row = collect($catConfigCheck->json('data.categories'))->firstWhere('id', $catA1->id);
        $this->assertSame(2, $catA1Row['products_count']);

        // 2. Cashier cannot write or read admin display-order config endpoints (403)
        $this->actingAs($this->cashierA, 'sanctum')
            ->getJson("/api/pos-display-order/categories?store_id={$this->storeA->id}")
            ->assertStatus(403);
        $this->actingAs($this->cashierA, 'sanctum')
            ->postJson('/api/pos-display-order/categories/reorder', [
                'store_id' => $this->storeA->id,
                'category_ids' => [$catA1->id, $catA2->id],
            ])->assertStatus(403);

        // Cashier CAN read POS catalog endpoints sorted by Store A custom order across ANY warehouse of Store A
        $posCats = $this->actingAs($this->cashierA, 'sanctum')
            ->getJson('/api/product-categories?page[size]=100&pos_sort=1');
        $this->assertSame(200, $posCats->status(), $posCats->getContent());
        $this->assertSame([$catA2->id, $catA1->id], collect($posCats->json('data'))->pluck('id')->all());

        // Switching warehouse within Store A still uses Store A's product order (not reset per warehouse)
        ManageStock::create(['warehouse_id' => $this->warehouseA2->id, 'product_id' => $pA1->id, 'quantity' => 3]);
        ManageStock::create(['warehouse_id' => $this->warehouseA2->id, 'product_id' => $pA2->id, 'quantity' => 3]);
        $posProdWh1 = $this->actingAs($this->cashierA, 'sanctum')
            ->getJson("/api/products?filter[product_category_id]={$catA1->id}&warehouse_id={$this->warehouseA1->id}&pos_sort=1&page[size]=24");
        $posProdWh2 = $this->actingAs($this->cashierA, 'sanctum')
            ->getJson("/api/products?filter[product_category_id]={$catA1->id}&warehouse_id={$this->warehouseA2->id}&pos_sort=1&page[size]=24");
        $this->assertSame([$pA1->id, $pA2->id], collect($posProdWh1->json('data'))->pluck('id')->all());
        $this->assertSame([$pA1->id, $pA2->id], collect($posProdWh2->json('data'))->pluck('id')->all());

        // 3. Assigned manager for Store A can manage Store A, blocked from Store B (no UserStore on B)
        $this->actingAs($this->managerA, 'sanctum')
            ->getJson("/api/pos-display-order/categories?store_id={$this->storeA->id}")
            ->assertOk();
        $this->actingAs($this->managerA, 'sanctum')
            ->getJson("/api/pos-display-order/categories?store_id={$this->storeB->id}")
            ->assertStatus(403);

        // 4. Cross-tenant owner blocked from Store A and foreign IDs rejected
        $this->actingAs($this->otherOwner, 'sanctum')
            ->getJson("/api/pos-display-order/categories?store_id={$this->storeA->id}")
            ->assertStatus(403);
        $this->actingAs($this->owner, 'sanctum')
            ->postJson('/api/pos-display-order/categories/reorder', [
                'store_id' => $this->storeA->id,
                'category_ids' => [$catOther->id],
            ])->assertStatus(422);

        // 5. Reset Store A category order does not affect Store B
        $this->actingAs($this->owner, 'sanctum')
            ->postJson('/api/pos-display-order/categories/reset', ['store_id' => $this->storeA->id])
            ->assertOk();
        $this->assertSame(0, StorePosCategoryOrder::where('store_id', $this->storeA->id)->count());
        $this->assertSame(2, StorePosCategoryOrder::where('store_id', $this->storeB->id)->count());
    }

    public function test_inactive_product_preservation_and_reassignment_cleanup_and_all_categories_grouping(): void
    {
        $cat1 = $this->makeCategory('Cat One', $this->tenantA);
        $cat2 = $this->makeCategory('Cat Two', $this->tenantA);
        $cat3 = $this->makeCategory('Cat Three (Unconfigured)', $this->tenantA);

        // Order Cat Two BEFORE Cat One; Cat Three stays unconfigured (appended in id ASC)
        $this->actingAs($this->owner, 'sanctum')->postJson('/api/pos-display-order/categories/reorder', [
            'store_id' => $this->storeA->id,
            'category_ids' => [$cat2->id, $cat1->id],
        ])->assertOk();

        // Products inside Cat One: P1 (ordered 1st), P2_inactive (ordered 2nd), P3 (ordered 3rd), P4 (unconfigured)
        $p1 = $this->makeProduct('C1-First', $cat1, $this->tenantA, $this->warehouseA1, 5);
        $p2Inactive = $this->makeProduct('C1-Hidden', $cat1, $this->tenantA, $this->warehouseA1, 5, false);
        $p3 = $this->makeProduct('C1-Third', $cat1, $this->tenantA, $this->warehouseA1, 5);
        $p4Unconfigured = $this->makeProduct('C1-NewUnordered', $cat1, $this->tenantA, $this->warehouseA1, 5);

        // Seed initial custom order including p2Inactive, then reorder ONLY active products [p3, p1]
        $this->actingAs($this->owner, 'sanctum')->postJson('/api/pos-display-order/products/reorder', [
            'store_id' => $this->storeA->id,
            'category_id' => $cat1->id,
            'product_ids' => [$p1->id, $p2Inactive->id, $p3->id],
        ])->assertOk();

        $reorderActiveOnly = $this->actingAs($this->owner, 'sanctum')->postJson('/api/pos-display-order/products/reorder', [
            'store_id' => $this->storeA->id,
            'category_id' => $cat1->id,
            'product_ids' => [$p3->id, $p1->id],
        ]);
        $reorderActiveOnly->assertOk();
        $this->assertSame(1, $reorderActiveOnly->json('data.inactive_preserved_count'));
        // Confirm inactive product's custom order row still exists at sort_order=3
        $this->assertSame(3, StorePosProductOrder::where('store_id', $this->storeA->id)->where('product_id', $p2Inactive->id)->value('sort_order'));

        // Products inside Cat Two and Cat Three
        $c2p1 = $this->makeProduct('C2-Alpha', $cat2, $this->tenantA, $this->warehouseA1, 5);
        $c2p2 = $this->makeProduct('C2-Beta', $cat2, $this->tenantA, $this->warehouseA1, 5);
        $c3p1 = $this->makeProduct('C3-Old', $cat3, $this->tenantA, $this->warehouseA1, 5);
        $c3p2 = $this->makeProduct('C3-New', $cat3, $this->tenantA, $this->warehouseA1, 5);

        $this->actingAs($this->owner, 'sanctum')->postJson('/api/pos-display-order/products/reorder', [
            'store_id' => $this->storeA->id,
            'category_id' => $cat2->id,
            'product_ids' => [$c2p1->id, $c2p2->id],
        ])->assertOk();

        // All Categories POS query must NEVER interleave products across categories:
        // Group 1 (Cat Two, cat sort 1): [c2p1, c2p2]
        // Group 2 (Cat One, cat sort 2): [p3, p1, p4Unconfigured] (inactive omitted by active filter, unconfigured p4 inside Cat One, NOT pushed into Cat Three!)
        // Group 3 (Cat Three, unconfigured): [c3p2, c3p1] (id DESC within unconfigured category)
        $allCatsPos = $this->actingAs($this->owner, 'sanctum')
            ->getJson("/api/products?warehouse_id={$this->warehouseA1->id}&pos_sort=1&page[size]=24");
        $allCatsPos->assertOk();
        $actualAllIds = collect($allCatsPos->json('data'))->pluck('id')->all();
        $this->assertSame(
            [$c2p1->id, $c2p2->id, $p3->id, $p1->id, $p4Unconfigured->id, $c3p2->id, $c3p1->id],
            $actualAllIds
        );

        // Verify Admin product listing WITHOUT pos_sort=1 preserves standard id DESC order
        $adminList = $this->actingAs($this->owner, 'sanctum')->getJson('/api/products?page[size]=24');
        $adminIds = collect($adminList->json('data'))->pluck('id')->all();
        $this->assertSame($c3p2->id, $adminIds[0]);

        // Verify new category appends after configured categories without breaking order
        $cat4New = $this->makeCategory('Cat Four (Appended)', $this->tenantA);
        $posCats = $this->actingAs($this->owner, 'sanctum')->getJson('/api/product-categories?page[size]=100&pos_sort=1');
        $this->assertSame([$cat2->id, $cat1->id, $cat3->id, $cat4New->id], collect($posCats->json('data'))->pluck('id')->all());

        // Verify Product category reassignment clears stale category order
        app(ProductRepository::class)->updateProduct([
            'name' => $p3->name,
            'code' => $p3->code,
            'product_code' => $p3->product_code,
            'product_category_id' => $cat3->id,
            'brand_id' => $this->brandA->id,
            'product_unit' => $this->unitA->id,
            'sale_unit' => $this->unitA->id,
            'purchase_unit' => $this->unitA->id,
            'product_cost' => 10,
            'product_price' => 20,
            'barcode_symbol' => Product::CODE128,
        ], $p3->id);

        $this->assertDatabaseMissing('store_pos_product_orders', [
            'product_id' => $p3->id,
            'category_id' => $cat1->id,
        ]);
    }

    public function test_pagination_across_pages_and_search_stock_filters_with_pos_sort(): void
    {
        $cat = $this->makeCategory('Paginated Cat', $this->tenantA);

        // Create 26 active products; put lowest IDs at front via custom order to prove sorting runs BEFORE pagination
        $created = [];
        for ($i = 1; $i <= 26; $i++) {
            $qty = ($i === 25) ? 0 : 10; // #25 zero stock
            $created[] = $this->makeProduct(sprintf('Item-%02d', $i), $cat, $this->tenantA, $this->warehouseA1, $qty);
        }

        // Order first 3 items explicitly (Item-01, Item-02, Item-03), rest unconfigured (id DESC)
        $this->actingAs($this->owner, 'sanctum')->postJson('/api/pos-display-order/products/reorder', [
            'store_id' => $this->storeA->id,
            'category_id' => $cat->id,
            'product_ids' => [$created[0]->id, $created[1]->id, $created[2]->id],
        ])->assertOk();

        $page1 = $this->actingAs($this->owner, 'sanctum')
            ->getJson("/api/products?filter[product_category_id]={$cat->id}&warehouse_id={$this->warehouseA1->id}&pos_sort=1&page[size]=24&page[number]=1");
        $this->assertSame(200, $page1->status(), $page1->getContent());
        $page2 = $this->actingAs($this->owner, 'sanctum')
            ->getJson("/api/products?filter[product_category_id]={$cat->id}&warehouse_id={$this->warehouseA1->id}&pos_sort=1&page[size]=24&page[number]=2");
        $this->assertSame(200, $page2->status(), $page2->getContent());

        $page1Ids = collect($page1->json('data'))->pluck('id')->all();
        $page2Ids = collect($page2->json('data'))->pluck('id')->all();

        $this->assertCount(24, $page1Ids, 'PAGE1 DEBUG: ' . $page1->getContent());
        $this->assertCount(2, $page2Ids);
        $this->assertEmpty(array_intersect($page1Ids, $page2Ids), 'Pagination pages must never overlap');
        $this->assertSame([$created[0]->id, $created[1]->id, $created[2]->id], array_slice($page1Ids, 0, 3));
        // Unconfigured items descend in id order across page 1 -> page 2, ending at created[4] then created[3]
        $this->assertSame([$created[4]->id, $created[3]->id], $page2Ids);

        // in_stock_only=1 excludes created[24] (0 stock) while keeping custom sort intact
        $inStockPage1 = $this->actingAs($this->owner, 'sanctum')
            ->getJson("/api/products?filter[product_category_id]={$cat->id}&warehouse_id={$this->warehouseA1->id}&in_stock_only=1&pos_sort=1&page[size]=30&page[number]=1");
        $inStockIds = collect($inStockPage1->json('data'))->pluck('id')->all();
        $this->assertNotContains($created[24]->id, $inStockIds);
        $this->assertSame([$created[0]->id, $created[1]->id, $created[2]->id], array_slice($inStockIds, 0, 3));

        // Search respects custom sort order first
        $searchRes = $this->actingAs($this->owner, 'sanctum')
            ->getJson("/api/products?filter[product_category_id]={$cat->id}&filter[search]=Item-0&warehouse_id={$this->warehouseA1->id}&pos_sort=1&page[size]=24");
        $this->assertSame(200, $searchRes->status(), $searchRes->getContent());
        $searchIds = collect($searchRes->json('data'))->pluck('id')->all();
        $this->assertSame([$created[0]->id, $created[1]->id, $created[2]->id], array_slice($searchIds, 0, 3));
    }

    private function makeCategory(string $name, string $tenantId): ProductCategory
    {
        return ProductCategory::withoutEvents(fn () => ProductCategory::create([
            'name' => $name,
            'tenant_id' => $tenantId,
            'is_default' => 0,
        ]));
    }

    private function makeProduct(
        string $name,
        ProductCategory $category,
        string $tenantId,
        Warehouse $warehouse,
        float $qty,
        bool $isActive = true
    ): Product {
        $sku = 'SKU-' . strtoupper(Str::random(6));
        $main = MainProduct::withoutEvents(fn () => MainProduct::create([
            'name' => $name,
            'code' => $sku,
            'product_unit' => $this->unitA->id,
            'product_type' => MainProduct::SINGLE_PRODUCT,
            'tenant_id' => $tenantId,
        ]));

        $product = Product::withoutEvents(fn () => Product::create([
            'name' => $name,
            'code' => $sku,
            'product_code' => $sku,
            'main_product_id' => $main->id,
            'product_category_id' => $category->id,
            'brand_id' => $this->brandA->id,
            'product_cost' => 10,
            'product_price' => 25,
            'product_unit' => $this->unitA->id,
            'sale_unit' => $this->unitA->id,
            'purchase_unit' => $this->unitA->id,
            'stock_alert' => 2,
            'order_tax' => 0,
            'tax_type' => 1,
            'barcode_symbol' => Product::CODE128,
            'is_active' => $isActive,
            'tenant_id' => $tenantId,
        ]));

        ManageStock::create([
            'warehouse_id' => $warehouse->id,
            'product_id' => $product->id,
            'quantity' => $qty,
            'tenant_id' => $tenantId,
        ]);

        return $product;
    }

    private function createMinimalSchema(): void
    {
        Schema::dropAllTables();

        Schema::create('tenants', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->json('data')->nullable();
            $table->timestamps();
        });
        Schema::create('stores', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('display_name')->nullable();
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->tinyInteger('status')->default(1);
            $table->timestamps();
        });
        Schema::create('user_stores', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('store_id');
            $table->timestamps();
        });
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('email')->unique();
            $table->string('password');
            $table->tinyInteger('status')->default(1);
            $table->timestamp('email_verified_at')->nullable();
            $table->string('tenant_id')->nullable();
            $table->timestamps();
        });
        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->double('price')->default(0);
            $table->integer('frequency')->default(1);
            $table->tinyInteger('is_default')->default(0);
            $table->timestamps();
        });
        Schema::create('plan_features', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('plan_id');
            $table->tinyInteger('inventory_management')->default(1);
            $table->tinyInteger('pos_management')->default(1);
            $table->timestamps();
        });
        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('plan_id')->default(1);
            $table->double('plan_amount')->default(0);
            $table->double('payable_amount')->default(0);
            $table->integer('plan_frequency')->default(1);
            $table->timestamp('start_date')->nullable();
            $table->timestamp('end_date')->nullable();
            $table->tinyInteger('status')->default(1);
            $table->string('tenant_id')->nullable();
            $table->timestamps();
        });
        Schema::create('sadmin_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('display_name')->nullable();
            $table->string('guard_name')->default('web');
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('owner_user_id')->nullable();
            $table->unsignedBigInteger('store_id')->nullable();
            $table->string('expiry_date')->nullable();
            $table->text('notes')->nullable();
            $table->string('quantity_limit')->nullable();
            $table->tinyInteger('is_active')->default(1);
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
        });
        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('guard_name')->default('web');
            $table->timestamps();
        });
        Schema::create('model_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->primary(['permission_id', 'model_id', 'model_type']);
        });
        Schema::create('model_has_roles', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->primary(['role_id', 'model_id', 'model_type']);
        });
        Schema::create('role_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
            $table->primary(['permission_id', 'role_id']);
        });
        Schema::create('product_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('tenant_id')->nullable();
            $table->tinyInteger('is_default')->default(0);
            $table->timestamps();
        });
        Schema::create('brands', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('tenant_id')->nullable();
            $table->timestamps();
        });
        Schema::create('base_units', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->tinyInteger('is_default')->default(0);
            $table->string('tenant_id')->nullable();
            $table->timestamps();
        });
        Schema::create('units', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('short_name')->nullable();
            $table->unsignedBigInteger('base_unit')->nullable();
            $table->tinyInteger('is_default')->default(0);
            $table->string('tenant_id')->nullable();
            $table->timestamps();
        });
        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('store_id')->nullable();
            $table->tinyInteger('pos_enabled')->default(1);
            $table->timestamps();
        });
        Schema::create('main_products', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code')->nullable();
            $table->unsignedBigInteger('product_unit')->nullable();
            $table->integer('product_type')->default(1);
            $table->string('tenant_id')->nullable();
            $table->timestamps();
        });
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code');
            $table->string('product_code')->nullable();
            $table->unsignedBigInteger('main_product_id')->nullable();
            $table->unsignedBigInteger('product_category_id')->nullable();
            $table->unsignedBigInteger('brand_id')->nullable();
            $table->double('product_cost')->default(0);
            $table->double('product_price')->default(0);
            $table->double('showroom_price')->nullable();
            $table->double('wholesale_price')->nullable();
            $table->string('product_unit')->nullable();
            $table->string('sale_unit')->nullable();
            $table->string('purchase_unit')->nullable();
            $table->string('stock_alert')->nullable();
            $table->double('order_tax')->nullable();
            $table->integer('tax_type')->default(1);
            $table->integer('barcode_symbol')->default(1);
            $table->decimal('pack_size', 10, 3)->nullable();
            $table->string('pack_size_unit', 32)->nullable();
            $table->string('expiry_date')->nullable();
            $table->text('notes')->nullable();
            $table->string('quantity_limit')->nullable();
            $table->tinyInteger('is_active')->default(1);
            $table->timestamp('archived_at')->nullable();
            $table->string('tenant_id')->nullable();
            $table->timestamps();
        });
        Schema::create('variations', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('tenant_id')->nullable();
            $table->timestamps();
        });
        Schema::create('variation_types', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('variation_id');
            $table->string('name');
            $table->string('tenant_id')->nullable();
            $table->timestamps();
        });
        Schema::create('variation_products', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('main_product_id');
            $table->unsignedBigInteger('variation_id')->nullable();
            $table->unsignedBigInteger('variation_type_id')->nullable();
            $table->timestamps();
        });
        Schema::create('manage_stocks', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('warehouse_id');
            $table->unsignedBigInteger('product_id');
            $table->double('quantity')->default(0);
            $table->double('alert')->default(0);
            $table->string('tenant_id')->nullable();
            $table->timestamps();
        });
        Schema::create('store_pos_category_orders', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id');
            $table->unsignedBigInteger('store_id');
            $table->unsignedBigInteger('category_id');
            $table->unsignedInteger('sort_order');
            $table->timestamps();
            $table->unique(['store_id', 'category_id'], 'uniq_spco_store_category');
        });
        Schema::create('store_pos_product_orders', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id');
            $table->unsignedBigInteger('store_id');
            $table->unsignedBigInteger('category_id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedInteger('sort_order');
            $table->timestamps();
            $table->unique(['store_id', 'category_id', 'product_id'], 'uniq_sppo_store_cat_prod');
        });
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('key');
            $table->text('value')->nullable();
            $table->timestamps();
        });
        Schema::create('media', function (Blueprint $table) {
            $table->id();
            $table->morphs('model');
            $table->uuid('uuid')->nullable();
            $table->string('collection_name');
            $table->string('name');
            $table->string('file_name');
            $table->string('mime_type')->nullable();
            $table->string('disk');
            $table->string('conversions_disk')->nullable();
            $table->unsignedBigInteger('size');
            $table->json('manipulations');
            $table->json('custom_properties');
            $table->json('generated_conversions');
            $table->json('responsive_images');
            $table->unsignedInteger('order_column')->nullable();
            $table->nullableTimestamps();
        });
    }
}
