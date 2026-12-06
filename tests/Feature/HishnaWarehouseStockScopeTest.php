<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckPlanFeature;
use App\Http\Middleware\CheckSubscription;
use App\Models\Brand;
use App\Models\MainProduct;
use App\Models\ManageStock;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Middlewares\PermissionMiddleware;
use Spatie\Permission\Middlewares\RoleMiddleware;
use Spatie\Permission\Middlewares\RoleOrPermissionMiddleware;
use Tests\TestCase;

class HishnaWarehouseStockScopeTest extends TestCase
{
    private string $tenantHishna = '05322b3a-3170-45e2-9ac7-c56ca23ab23f';
    private string $tenantLounge = '7b5237f6-b0b5-4f2b-a554-59a772aeefca';

    private User $admin;
    private Warehouse $homeWarehouse;
    private Warehouse $restaurantWarehouse;
    private Warehouse $loungeWarehouse;
    private Product $homeOnlyProduct;
    private Product $restaurantOnlyProduct;
    private Product $loungeProduct;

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

        $this->createMinimalSchema();
        $this->seedFixtures();
    }

    private function createMinimalSchema(): void
    {
        Schema::dropAllTables();

        Schema::create('sadmin_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key');
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::create('tenants', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('store_id')->nullable();
            $table->text('data')->nullable();
            $table->timestamps();
        });

        Schema::create('stores', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('name');
            $table->boolean('status')->default(true);
            $table->timestamps();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->string('tenant_id')->nullable();
            $table->boolean('status')->default(true);
            $table->timestamps();
        });

        Schema::create('roles', function (Blueprint $table) {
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
        });

        Schema::create('role_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
        });

        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id');
            $table->string('name');
            $table->string('phone')->default('01700000000');
            $table->string('country')->default('BD');
            $table->string('city')->default('Dhaka');
            $table->string('email')->nullable();
            $table->string('zip_code')->nullable();
            $table->boolean('is_default')->default(false);
            $table->boolean('pos_enabled')->default(true);
            $table->timestamps();
        });

        Schema::create('product_categories', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id');
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('brands', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id');
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('units', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('short_name')->nullable();
            $table->string('base_unit')->nullable();
            $table->timestamps();
        });

        Schema::create('base_units', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });

        Schema::create('main_products', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id');
            $table->string('name');
            $table->string('code')->nullable();
            $table->tinyInteger('product_type')->default(1);
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id');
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
            $table->string('product_unit')->default('1');
            $table->string('sale_unit')->nullable();
            $table->string('purchase_unit')->nullable();
            $table->double('stock_alert')->nullable();
            $table->double('quantity_limit')->nullable();
            $table->double('order_tax')->nullable();
            $table->tinyInteger('tax_type')->nullable();
            $table->text('notes')->nullable();
            $table->tinyInteger('barcode_symbol')->default(1);
            $table->date('expiry_date')->nullable();
            $table->timestamps();
        });

        Schema::create('variations', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('variation_types', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('variation_id')->nullable();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('variation_products', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id')->nullable();
            $table->unsignedBigInteger('main_product_id')->nullable();
            $table->unsignedBigInteger('variation_id')->nullable();
            $table->unsignedBigInteger('variation_type_id')->nullable();
            $table->timestamps();
        });

        Schema::create('manage_stocks', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id');
            $table->unsignedBigInteger('warehouse_id');
            $table->unsignedBigInteger('product_id');
            $table->double('quantity')->default(0);
            $table->boolean('alert')->default(false);
            $table->timestamps();
        });

        Schema::create('media', function (Blueprint $table) {
            $table->id();
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->uuid('uuid')->nullable();
            $table->string('collection_name');
            $table->string('name');
            $table->string('file_name');
            $table->string('mime_type')->nullable();
            $table->string('disk')->default('public');
            $table->string('conversions_disk')->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->text('manipulations')->nullable();
            $table->text('custom_properties')->nullable();
            $table->text('generated_conversions')->nullable();
            $table->text('responsive_images')->nullable();
            $table->unsignedInteger('order_column')->nullable();
            $table->timestamps();
        });
    }

    private function seedFixtures(): void
    {
        DB::table('tenants')->insert([
            ['id' => $this->tenantHishna, 'store_id' => '1063'],
            ['id' => $this->tenantLounge, 'store_id' => '1062'],
        ]);

        $roleId = DB::table('roles')->insertGetId([
            'name' => Role::ADMIN,
            'display_name' => 'Admin',
            'guard_name' => 'web',
        ]);

        $this->admin = User::create([
            'first_name' => 'Hishna',
            'last_name' => 'Admin',
            'email' => 'admin@hishna.com',
            'email_verified_at' => now(),
            'password' => Hash::make('secret'),
            'tenant_id' => $this->tenantHishna,
            'status' => true,
        ]);

        DB::table('model_has_roles')->insert([
            'role_id' => $roleId,
            'model_type' => User::class,
            'model_id' => $this->admin->id,
        ]);

        $this->homeWarehouse = Warehouse::create([
            'id' => 731,
            'tenant_id' => $this->tenantHishna,
            'name' => 'Home',
            'pos_enabled' => true,
        ]);

        $this->restaurantWarehouse = Warehouse::create([
            'id' => 732,
            'tenant_id' => $this->tenantHishna,
            'name' => 'Restaurant',
            'pos_enabled' => true,
        ]);

        $this->loungeWarehouse = Warehouse::create([
            'id' => 729,
            'tenant_id' => $this->tenantLounge,
            'name' => 'Lounge Warehouse',
            'pos_enabled' => true,
        ]);

        $cat = ProductCategory::create(['tenant_id' => $this->tenantHishna, 'name' => 'Spices']);
        $brand = Brand::create(['tenant_id' => $this->tenantHishna, 'name' => 'Hishna']);
        $catLounge = ProductCategory::create(['tenant_id' => $this->tenantLounge, 'name' => 'Lounge']);
        $brandLounge = Brand::create(['tenant_id' => $this->tenantLounge, 'name' => 'Lounge']);
        $unit = Unit::create(['name' => 'Piece', 'short_name' => 'pc']);

        $mp1 = MainProduct::create(['tenant_id' => $this->tenantHishna, 'name' => 'Chili 100g', 'code' => 'H-2117']);
        $mp2 = MainProduct::create(['tenant_id' => $this->tenantHishna, 'name' => 'Chili 200g', 'code' => 'H-2118']);
        $mp3 = MainProduct::create(['tenant_id' => $this->tenantLounge, 'name' => 'Lounge Item', 'code' => 'L-1']);

        $this->homeOnlyProduct = Product::create([
            'tenant_id' => $this->tenantHishna,
            'name' => 'Chili 100g',
            'code' => 'H-2117',
            'product_code' => 'H-2117',
            'main_product_id' => $mp1->id,
            'product_category_id' => $cat->id,
            'brand_id' => $brand->id,
            'product_cost' => 35,
            'product_price' => 75,
            'showroom_price' => 60,
            'wholesale_price' => 55,
            'product_unit' => (string) $unit->id,
        ]);

        $this->restaurantOnlyProduct = Product::create([
            'tenant_id' => $this->tenantHishna,
            'name' => 'Chili 200g',
            'code' => 'H-2118',
            'product_code' => 'H-2118',
            'main_product_id' => $mp2->id,
            'product_category_id' => $cat->id,
            'brand_id' => $brand->id,
            'product_cost' => 60,
            'product_price' => 160,
            'showroom_price' => 128,
            'wholesale_price' => 100,
            'product_unit' => (string) $unit->id,
        ]);

        $this->loungeProduct = Product::create([
            'tenant_id' => $this->tenantLounge,
            'name' => 'Lounge Item',
            'code' => 'L-1',
            'product_code' => 'L-1',
            'main_product_id' => $mp3->id,
            'product_category_id' => $catLounge->id,
            'brand_id' => $brandLounge->id,
            'product_cost' => 10,
            'product_price' => 25,
            'product_unit' => (string) $unit->id,
        ]);

        // Home stock rows created first (lower ID), Restaurant second (higher ID)
        ManageStock::create(['tenant_id' => $this->tenantHishna, 'warehouse_id' => $this->homeWarehouse->id, 'product_id' => $this->homeOnlyProduct->id, 'quantity' => 23]);
        ManageStock::create(['tenant_id' => $this->tenantHishna, 'warehouse_id' => $this->restaurantWarehouse->id, 'product_id' => $this->homeOnlyProduct->id, 'quantity' => 0]);

        ManageStock::create(['tenant_id' => $this->tenantHishna, 'warehouse_id' => $this->homeWarehouse->id, 'product_id' => $this->restaurantOnlyProduct->id, 'quantity' => 0]);
        ManageStock::create(['tenant_id' => $this->tenantHishna, 'warehouse_id' => $this->restaurantWarehouse->id, 'product_id' => $this->restaurantOnlyProduct->id, 'quantity' => 2]);

        ManageStock::create(['tenant_id' => $this->tenantLounge, 'warehouse_id' => $this->loungeWarehouse->id, 'product_id' => $this->loungeProduct->id, 'quantity' => 50]);
    }

    public function test_home_and_restaurant_warehouse_api_return_strictly_requested_warehouse_stock_and_isolate_tenants(): void
    {
        Sanctum::actingAs($this->admin);

        // 1. Home Warehouse
        $homeRes = $this->getJson('/api/products?warehouse_id=' . $this->homeWarehouse->id . '&page[size]=0');
        $homeRes->assertOk();
        $homeData = collect($homeRes->json('data'))->keyBy('id');

        $this->assertEquals($this->homeWarehouse->id, $homeData[$this->homeOnlyProduct->id]['attributes']['stock']['warehouse_id']);
        $this->assertEquals(23, $homeData[$this->homeOnlyProduct->id]['attributes']['stock']['quantity']);
        $this->assertEquals($this->homeWarehouse->id, $homeData[$this->restaurantOnlyProduct->id]['attributes']['stock']['warehouse_id']);
        $this->assertEquals(0, $homeData[$this->restaurantOnlyProduct->id]['attributes']['stock']['quantity']);
        $this->assertArrayNotHasKey($this->loungeProduct->id, $homeData->all());

        // 2. Restaurant Warehouse — must NOT fall back to Home
        $restRes = $this->getJson('/api/products?warehouse_id=' . $this->restaurantWarehouse->id . '&page[size]=0');
        $restRes->assertOk();
        $restData = collect($restRes->json('data'))->keyBy('id');

        $this->assertEquals($this->restaurantWarehouse->id, $restData[$this->homeOnlyProduct->id]['attributes']['stock']['warehouse_id']);
        $this->assertEquals(0, $restData[$this->homeOnlyProduct->id]['attributes']['stock']['quantity']);
        $this->assertEquals($this->restaurantWarehouse->id, $restData[$this->restaurantOnlyProduct->id]['attributes']['stock']['warehouse_id']);
        $this->assertEquals(2, $restData[$this->restaurantOnlyProduct->id]['attributes']['stock']['quantity']);
        $this->assertArrayNotHasKey($this->loungeProduct->id, $restData->all());

        // 3. Cross-tenant / unauthorized warehouse (Lounge) returns 0 products for Hishna tenant
        $crossRes = $this->getJson('/api/products?warehouse_id=' . $this->loungeWarehouse->id . '&page[size]=0');
        $crossRes->assertOk();
        $this->assertCount(0, $crossRes->json('data'));
    }

    public function test_main_product_show_includes_per_warehouse_id_and_quantity_and_isolates_tenants(): void
    {
        Sanctum::actingAs($this->admin);

        $showRes = $this->getJson('/api/main-products/' . $this->homeOnlyProduct->main_product_id);
        $showRes->assertOk();
        $subProducts = $showRes->json('data.attributes.products');
        $this->assertNotEmpty($subProducts);

        $warehouses = collect($subProducts[0]['warehouse'])->keyBy('warehouse_id');
        $this->assertEquals(23, $warehouses[$this->homeWarehouse->id]['total_quantity']);
        $this->assertEquals('Home', $warehouses[$this->homeWarehouse->id]['name']);
        $this->assertEquals(0, $warehouses[$this->restaurantWarehouse->id]['total_quantity']);
        $this->assertEquals('Restaurant', $warehouses[$this->restaurantWarehouse->id]['name']);
        $this->assertEquals(23, $subProducts[0]['in_stock']);

        // Cross-tenant MainProduct show must fail (404/403)
        $crossShow = $this->getJson('/api/main-products/' . $this->loungeProduct->main_product_id);
        $this->assertTrue(in_array($crossShow->status(), [403, 404], true));
    }

    public function test_pos_in_stock_only_and_warehouse_scoped_in_stock_and_search_category_filters(): void
    {
        Sanctum::actingAs($this->admin);

        // 1. Restaurant (732) with in_stock_only=1 returns ONLY Restaurant positive-stock products and scopes in_stock to 732
        $restInStock = $this->getJson('/api/products?warehouse_id=' . $this->restaurantWarehouse->id . '&in_stock_only=1&page[size]=30&page[number]=1');
        $restInStock->assertOk();
        $restItems = collect($restInStock->json('data'))->keyBy('id');

        $this->assertCount(1, $restItems);
        $this->assertTrue($restItems->has($this->restaurantOnlyProduct->id));
        $this->assertFalse($restItems->has($this->homeOnlyProduct->id));
        $this->assertEquals(2, $restItems[$this->restaurantOnlyProduct->id]['attributes']['in_stock']);
        $this->assertEquals(2, $restItems[$this->restaurantOnlyProduct->id]['attributes']['stock']['quantity']);

        // 2. Home (731) with in_stock_only=1 returns ONLY Home positive-stock products and scopes in_stock to 731
        $homeInStock = $this->getJson('/api/products?warehouse_id=' . $this->homeWarehouse->id . '&in_stock_only=1&page[size]=30&page[number]=1');
        $homeInStock->assertOk();
        $homeItems = collect($homeInStock->json('data'))->keyBy('id');

        $this->assertCount(1, $homeItems);
        $this->assertTrue($homeItems->has($this->homeOnlyProduct->id));
        $this->assertEquals(23, $homeItems[$this->homeOnlyProduct->id]['attributes']['in_stock']);

        // 3. Zero-stock setting ON (no in_stock_only) returns both Home and Restaurant products, but in_stock is scoped to requested warehouse
        $restAll = $this->getJson('/api/products?warehouse_id=' . $this->restaurantWarehouse->id . '&page[size]=30&page[number]=1');
        $restAll->assertOk();
        $restAllItems = collect($restAll->json('data'))->keyBy('id');
        $this->assertCount(2, $restAllItems);
        $this->assertEquals(0, $restAllItems[$this->homeOnlyProduct->id]['attributes']['in_stock']);
        $this->assertEquals(2, $restAllItems[$this->restaurantOnlyProduct->id]['attributes']['in_stock']);

        // 4. Search + Category filter with warehouse_id + in_stock_only=1
        $catId = $this->homeOnlyProduct->product_category_id;
        $searchRes = $this->getJson('/api/products?filter[product_category_id]=' . $catId . '&filter[search]=Chili&warehouse_id=' . $this->homeWarehouse->id . '&in_stock_only=1');
        $searchRes->assertOk();
        $this->assertCount(1, $searchRes->json('data'));
        $this->assertEquals($this->homeOnlyProduct->id, $searchRes->json('data.0.id'));
    }
}
