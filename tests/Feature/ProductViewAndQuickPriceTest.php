<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Currency;
use App\Models\MainProduct;
use App\Models\Plan;
use App\Models\PlanFeature;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Role;
use App\Models\Store;
use App\Models\Subscription;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ProductViewAndQuickPriceTest extends TestCase
{
    use DatabaseTransactions;

    private string $tenantA;
    private string $tenantB;
    private User $adminA;
    private User $editorWithoutCostA;
    private MainProduct $mainProduct;
    private Product $sku1;
    private Product $sku2;
    private MainProduct $foreignMainProduct;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->tenantA = (string) Str::uuid();
        $this->tenantB = (string) Str::uuid();

        DB::table('tenants')->insert([
            [
                'id' => $this->tenantA,
                'store_id' => 'pv_sA_' . uniqid(),
                'data' => '{}',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id' => $this->tenantB,
                'store_id' => 'pv_sB_' . uniqid(),
                'data' => '{}',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $manageProducts = Permission::firstOrCreate(['name' => 'manage_products', 'guard_name' => 'web']);
        $viewProducts = Permission::firstOrCreate(['name' => 'view_products', 'guard_name' => 'web']);
        $editProducts = Permission::firstOrCreate(['name' => 'edit_products', 'guard_name' => 'web']);

        $adminRole = Role::firstOrCreate(['name' => Role::ADMIN, 'guard_name' => 'web']);
        $adminRole->givePermissionTo([$manageProducts, $viewProducts, $editProducts]);

        $editorRole = Role::withoutGlobalScopes()->create([
            'name' => 'pv_editor_' . uniqid(),
            'display_name' => 'Editor No Cost',
            'guard_name' => 'web',
            'tenant_id' => $this->tenantA,
        ]);
        $editorRole->givePermissionTo([$viewProducts, $editProducts]);

        $this->adminA = User::create([
            'tenant_id' => $this->tenantA,
            'first_name' => 'Prod',
            'last_name' => 'Admin',
            'email' => 'pv_admin_' . uniqid() . '@example.com',
            'email_verified_at' => now(),
            'password' => Hash::make('password123'),
            'status' => true,
        ]);
        $this->adminA->assignRole($adminRole);
        $this->adminA->givePermissionTo([$manageProducts, $viewProducts, $editProducts]);

        $this->editorWithoutCostA = User::create([
            'tenant_id' => $this->tenantA,
            'first_name' => 'NoCost',
            'last_name' => 'Editor',
            'email' => 'pv_editor_' . uniqid() . '@example.com',
            'email_verified_at' => now(),
            'password' => Hash::make('password123'),
            'status' => true,
        ]);
        $this->editorWithoutCostA->assignRole($editorRole);
        $this->editorWithoutCostA->givePermissionTo([$viewProducts, $editProducts]);

        Store::create([
            'tenant_id' => $this->tenantA,
            'user_id' => $this->adminA->id,
            'name' => 'PV Store A',
            'status' => true,
        ]);

        $currencyId = DB::table('currencies')->value('id')
            ?: Currency::create(['name' => 'USD', 'code' => 'USD', 'symbol' => '$'])->id;

        $plan = Plan::create([
            'name' => 'PV Plan ' . uniqid(),
            'price' => 0,
            'frequency' => Plan::MONTHLY ?? 1,
            'currency_id' => $currencyId,
        ]);

        PlanFeature::create([
            'plan_id' => $plan->id,
            'inventory_management' => true,
            'reports' => true,
            'pos_management' => true,
        ]);

        Subscription::create([
            'user_id' => $this->adminA->id,
            'plan_id' => $plan->id,
            'status' => Subscription::ACTIVE,
            'start_date' => now()->subDay(),
            'end_date' => now()->addYear(),
        ]);

        $cat = ProductCategory::create(['name' => 'PV Cat', 'tenant_id' => $this->tenantA]);
        $brand = Brand::create(['name' => 'PV Brand', 'tenant_id' => $this->tenantA]);
        $unit = Unit::create(['name' => 'Piece', 'short_name' => 'pc', 'base_unit' => 1, 'tenant_id' => $this->tenantA]);

        $this->mainProduct = MainProduct::create([
            'tenant_id' => $this->tenantA,
            'name' => 'Variable Shirt',
            'code' => 'VAR-SHIRT',
            'product_unit' => $unit->id,
            'product_type' => MainProduct::SINGLE_PRODUCT,
        ]);

        $this->sku1 = Product::create([
            'tenant_id' => $this->tenantA,
            'main_product_id' => $this->mainProduct->id,
            'name' => 'Variable Shirt',
            'code' => 'VAR-SHIRT-S',
            'product_code' => 'VAR-SHIRT-S',
            'product_category_id' => $cat->id,
            'brand_id' => $brand->id,
            'product_cost' => 50,
            'product_price' => 100,
            'showroom_price' => 90,
            'wholesale_price' => 80,
            'product_unit' => $unit->id,
            'sale_unit' => $unit->id,
            'purchase_unit' => $unit->id,
            'barcode_symbol' => Product::CODE128,
        ]);

        $this->sku2 = Product::create([
            'tenant_id' => $this->tenantA,
            'main_product_id' => $this->mainProduct->id,
            'name' => 'Variable Shirt',
            'code' => 'VAR-SHIRT-L',
            'product_code' => 'VAR-SHIRT-L',
            'product_category_id' => $cat->id,
            'brand_id' => $brand->id,
            'product_cost' => 55,
            'product_price' => 110,
            'showroom_price' => 100,
            'wholesale_price' => 85,
            'product_unit' => $unit->id,
            'sale_unit' => $unit->id,
            'purchase_unit' => $unit->id,
            'barcode_symbol' => Product::CODE128,
        ]);

        $this->foreignMainProduct = MainProduct::create([
            'tenant_id' => $this->tenantB,
            'name' => 'Foreign Product',
            'code' => 'FOR-001',
            'product_unit' => $unit->id,
            'product_type' => MainProduct::SINGLE_PRODUCT,
        ]);
    }

    public function test_main_product_show_loads_own_product_and_blocks_missing_or_foreign_product(): void
    {
        $this->actingAs($this->adminA, 'sanctum');

        $res = $this->getJson("/api/main-products/{$this->mainProduct->id}");
        $res->assertStatus(200)
            ->assertJsonPath('data.id', $this->mainProduct->id)
            ->assertJsonPath('data.attributes.name', 'Variable Shirt');

        $this->getJson('/api/main-products/99999999')->assertStatus(404);
        $this->getJson("/api/main-products/{$this->foreignMainProduct->id}")->assertStatus(404);
    }

    public function test_quick_update_prices_supports_four_prices_optional_tiers_variation_isolation_and_cost_rbac(): void
    {
        $this->actingAs($this->adminA, 'sanctum');

        // Update only SKU 2, leaving SKU 1 untouched
        $res = $this->patchJson("/api/products/{$this->sku2->id}/quick-prices", [
            'product_cost' => 60,
            'product_price' => 125,
            'showroom_price' => null,
            'wholesale_price' => 95,
        ]);
        $res->assertStatus(200);

        $this->sku1->refresh();
        $this->sku2->refresh();

        $this->assertEquals(50.0, (float) $this->sku1->product_cost);
        $this->assertEquals(100.0, (float) $this->sku1->product_price);
        $this->assertEquals(60.0, (float) $this->sku2->product_cost);
        $this->assertEquals(125.0, (float) $this->sku2->product_price);
        $this->assertNull($this->sku2->showroom_price);
        $this->assertEquals(95.0, (float) $this->sku2->wholesale_price);

        // Negative price rejected
        $this->patchJson("/api/products/{$this->sku2->id}/quick-prices", [
            'product_price' => -10,
        ])->assertStatus(422);

        // User without cost permission cannot modify product_cost (403)
        $this->actingAs($this->editorWithoutCostA, 'sanctum');
        $this->patchJson("/api/products/{$this->sku2->id}/quick-prices", [
            'product_cost' => 1,
            'product_price' => 130,
        ])->assertStatus(403);

        // User without cost permission CAN update retail/optional prices without product_cost
        $this->patchJson("/api/products/{$this->sku2->id}/quick-prices", [
            'product_price' => 135,
            'showroom_price' => 120,
        ])->assertStatus(200);

        $this->sku2->refresh();
        $this->assertEquals(60.0, (float) $this->sku2->product_cost);
        $this->assertEquals(135.0, (float) $this->sku2->product_price);
        $this->assertEquals(120.0, (float) $this->sku2->showroom_price);
    }
}
