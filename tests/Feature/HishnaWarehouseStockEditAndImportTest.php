<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckPlanFeature;
use App\Http\Middleware\CheckSubscription;
use App\Models\Adjustment;
use App\Models\AdjustmentItem;
use App\Models\Brand;
use App\Models\MainProduct;
use App\Models\ManageStock;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use App\Models\Variation;
use App\Models\VariationProduct;
use App\Models\VariationType;
use App\Models\Warehouse;
use App\Services\WarehouseStockImportService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Middlewares\PermissionMiddleware;
use Spatie\Permission\Middlewares\RoleMiddleware;
use Spatie\Permission\Middlewares\RoleOrPermissionMiddleware;
use Tests\TestCase;

class HishnaWarehouseStockEditAndImportTest extends TestCase
{
    private string $tenantHishna = '05322b3a-3170-45e2-9ac7-c56ca23ab23f';
    private string $tenantOther = '7b5237f6-b0b5-4f2b-a554-59a772aeefca';

    private User $admin;
    private Warehouse $homeWh;
    private Warehouse $restWh;
    private Warehouse $otherWh;
    private Product $haf4;
    private Product $haf5;
    private Product $haf6;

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
        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->boolean('is_default')->default(false);
            $table->boolean('pos_enabled')->default(true);
            $table->timestamps();
        });
        Schema::create('product_categories', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->timestamps();
        });
        Schema::create('brands', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->timestamps();
        });
        Schema::create('units', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('short_name')->nullable();
            $table->timestamps();
        });
        Schema::create('main_products', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->string('code')->nullable();
            $table->tinyInteger('product_type')->default(1);
            $table->timestamps();
        });
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('main_product_id')->nullable();
            $table->string('name');
            $table->string('code')->nullable();
            $table->string('product_code')->nullable();
            $table->unsignedBigInteger('product_category_id')->nullable();
            $table->unsignedBigInteger('brand_id')->nullable();
            $table->float('product_cost')->default(0);
            $table->float('product_price')->default(0);
            $table->string('product_unit')->default('1');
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
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('main_product_id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('variation_id');
            $table->unsignedBigInteger('variation_type_id');
            $table->timestamps();
        });
        Schema::create('manage_stocks', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('warehouse_id');
            $table->unsignedBigInteger('product_id');
            $table->float('quantity')->default(0);
            $table->integer('alert')->default(0);
            $table->timestamps();
        });
        Schema::create('adjustments', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->date('date');
            $table->unsignedBigInteger('warehouse_id');
            $table->integer('total_products')->default(0);
            $table->string('reference_code')->nullable();
            $table->timestamps();
        });
        Schema::create('adjustment_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('adjustment_id');
            $table->unsignedBigInteger('product_id');
            $table->float('quantity')->default(0);
            $table->tinyInteger('method_type');
            $table->timestamps();
        });
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('warehouse_id');
            $table->unsignedBigInteger('product_id');
            $table->string('type');
            $table->float('quantity_change');
            $table->float('quantity_before');
            $table->float('quantity_after');
            $table->float('unit_cost')->nullable();
            $table->string('reference_type')->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->text('note')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamps();
        });
    }

    private function seedFixtures(): void
    {
        DB::table('tenants')->insert([
            ['id' => $this->tenantHishna, 'store_id' => '1063'],
            ['id' => $this->tenantOther, 'store_id' => '1062'],
        ]);
        DB::table('stores')->insert([
            ['id' => 1063, 'tenant_id' => $this->tenantHishna, 'name' => 'Hishna Agro Food', 'status' => true],
            ['id' => 1062, 'tenant_id' => $this->tenantOther, 'name' => 'Lounge By Hishna', 'status' => true],
        ]);

        $roleId = DB::table('roles')->insertGetId(['name' => Role::ADMIN, 'guard_name' => 'web']);
        $this->admin = User::create([
            'first_name' => 'Hishna',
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

        DB::table('warehouses')->insert([
            ['id' => 731, 'tenant_id' => $this->tenantHishna, 'name' => 'Home', 'pos_enabled' => true],
            ['id' => 732, 'tenant_id' => $this->tenantHishna, 'name' => 'Restaurant', 'pos_enabled' => true],
            ['id' => 729, 'tenant_id' => $this->tenantOther, 'name' => 'Lounge', 'pos_enabled' => true],
        ]);
        $this->homeWh = Warehouse::withoutGlobalScopes()->find(731);
        $this->restWh = Warehouse::withoutGlobalScopes()->find(732);
        $this->otherWh = Warehouse::withoutGlobalScopes()->find(729);

        $cat = ProductCategory::create(['tenant_id' => $this->tenantHishna, 'name' => 'গুড়া মসলা']);
        $brand = Brand::create(['tenant_id' => $this->tenantHishna, 'name' => 'Hishna']);
        Unit::create(['id' => 1, 'name' => 'Piece', 'short_name' => 'pc']);

        $mp = MainProduct::create(['id' => 2120, 'tenant_id' => $this->tenantHishna, 'name' => 'হলুদের গুঁড়া (কৌটা)', 'code' => 'HAF-0004', 'product_type' => 2]);
        $var = Variation::create(['tenant_id' => $this->tenantHishna, 'name' => 'Pack Size']);
        $vt100 = VariationType::create(['tenant_id' => $this->tenantHishna, 'variation_id' => $var->id, 'name' => '১০০ গ্রাম']);
        $vt200 = VariationType::create(['tenant_id' => $this->tenantHishna, 'variation_id' => $var->id, 'name' => '২০০ গ্রাম']);
        $vt500 = VariationType::create(['tenant_id' => $this->tenantHishna, 'variation_id' => $var->id, 'name' => '৫০০ গ্রাম']);

        DB::table('products')->insert([
            ['id' => 2120, 'tenant_id' => $this->tenantHishna, 'main_product_id' => $mp->id, 'name' => 'হলুদের গুঁড়া (কৌটা) ১০০ গ্রাম', 'code' => 'HAF-0004', 'product_code' => 'HAF-0004', 'product_category_id' => $cat->id, 'brand_id' => $brand->id, 'product_cost' => 47, 'product_price' => 75],
            ['id' => 2121, 'tenant_id' => $this->tenantHishna, 'main_product_id' => $mp->id, 'name' => 'হলুদের গুঁড়া (কৌটা) ২০০ গ্রাম', 'code' => 'HAF-0005', 'product_code' => 'HAF-0005', 'product_category_id' => $cat->id, 'brand_id' => $brand->id, 'product_cost' => 86, 'product_price' => 160],
            ['id' => 2122, 'tenant_id' => $this->tenantHishna, 'main_product_id' => $mp->id, 'name' => 'হলুদের গুঁড়া (কৌটা) ৫০০ গ্রাম', 'code' => 'HAF-0006', 'product_code' => 'HAF-0006', 'product_category_id' => $cat->id, 'brand_id' => $brand->id, 'product_cost' => 197, 'product_price' => 335],
        ]);
        $this->haf4 = Product::withoutGlobalScopes()->find(2120);
        $this->haf5 = Product::withoutGlobalScopes()->find(2121);
        $this->haf6 = Product::withoutGlobalScopes()->find(2122);

        VariationProduct::create(['tenant_id' => $this->tenantHishna, 'main_product_id' => $mp->id, 'product_id' => $this->haf4->id, 'variation_id' => $var->id, 'variation_type_id' => $vt100->id]);
        VariationProduct::create(['tenant_id' => $this->tenantHishna, 'main_product_id' => $mp->id, 'product_id' => $this->haf5->id, 'variation_id' => $var->id, 'variation_type_id' => $vt200->id]);
        VariationProduct::create(['tenant_id' => $this->tenantHishna, 'main_product_id' => $mp->id, 'product_id' => $this->haf6->id, 'variation_id' => $var->id, 'variation_type_id' => $vt500->id]);

        ManageStock::create(['tenant_id' => $this->tenantHishna, 'warehouse_id' => 731, 'product_id' => $this->haf4->id, 'quantity' => 144]);
        ManageStock::create(['tenant_id' => $this->tenantHishna, 'warehouse_id' => 732, 'product_id' => $this->haf4->id, 'quantity' => 0]);
        ManageStock::create(['tenant_id' => $this->tenantHishna, 'warehouse_id' => 731, 'product_id' => $this->haf5->id, 'quantity' => 25]);
        ManageStock::create(['tenant_id' => $this->tenantHishna, 'warehouse_id' => 732, 'product_id' => $this->haf5->id, 'quantity' => 0]);
        ManageStock::create(['tenant_id' => $this->tenantHishna, 'warehouse_id' => 731, 'product_id' => $this->haf6->id, 'quantity' => 0]);
        ManageStock::create(['tenant_id' => $this->tenantHishna, 'warehouse_id' => 732, 'product_id' => $this->haf6->id, 'quantity' => 0]);
    }

    public function test_editing_home_does_not_change_restaurant_and_preserves_adjustment_history(): void
    {
        Sanctum::actingAs($this->admin);

        // Edit HAF-0004 in Home (731): 144 -> 150 (+6)
        $res = $this->postJson('/api/adjustments', [
            'date' => '2026/12/04',
            'warehouse_id' => 731,
            'adjustment_items' => [
                ['product_id' => $this->haf4->id, 'quantity' => 6, 'method_type' => AdjustmentItem::METHOD_ADDITION],
            ],
        ]);
        if ($res->status() !== 201) {
            $this->fail($res->getContent());
        }
        $res->assertCreated();

        $this->assertEquals(150, ManageStock::where('warehouse_id', 731)->where('product_id', $this->haf4->id)->value('quantity'));
        $this->assertEquals(0, ManageStock::where('warehouse_id', 732)->where('product_id', $this->haf4->id)->value('quantity'));
        $this->assertEquals(25, ManageStock::where('warehouse_id', 731)->where('product_id', $this->haf5->id)->value('quantity'));
        $this->assertEquals(0, ManageStock::where('warehouse_id', 731)->where('product_id', $this->haf6->id)->value('quantity'));
        $this->assertEquals(1, Adjustment::count());
        $this->assertEquals(1, AdjustmentItem::count());

        // Edit HAF-0005 in Restaurant (732): 0 -> 4 (+4) — Home must remain 25
        $res2 = $this->postJson('/api/adjustments', [
            'date' => '2026/12/04',
            'warehouse_id' => 732,
            'adjustment_items' => [
                ['product_id' => $this->haf5->id, 'quantity' => 4, 'method_type' => AdjustmentItem::METHOD_ADDITION],
            ],
        ]);
        $res2->assertCreated();

        $this->assertEquals(25, ManageStock::where('warehouse_id', 731)->where('product_id', $this->haf5->id)->value('quantity'));
        $this->assertEquals(4, ManageStock::where('warehouse_id', 732)->where('product_id', $this->haf5->id)->value('quantity'));
        $this->assertEquals(2, Adjustment::count());
    }

    public function test_excel_import_preview_matches_variations_without_cross_matching_and_enforces_tenant_isolation(): void
    {
        Sanctum::actingAs($this->admin);

        $service = app(WarehouseStockImportService::class);
        $preview = $service->preview(
            base_path('Hishna_Agro_Food_Opening_Stock_2026.xlsx'),
            $this->tenantHishna,
            731,
            732
        );

        $this->assertEquals(2, $preview['summary']['excluded_non_stock']);
        $rows = collect($preview['rows'])->keyBy('sku');

        $this->assertEquals(144, $rows['HAF-0004']['excel_home_stock']);
        $this->assertEquals(144, $rows['HAF-0004']['db_home_stock']);
        $this->assertEquals(0, $rows['HAF-0004']['excel_restaurant_stock']);
        $this->assertEquals(25, $rows['HAF-0005']['excel_home_stock']);
        $this->assertEquals(0, $rows['HAF-0006']['excel_home_stock']);

        // Tenant isolation: foreign warehouse 729 rejected
        $this->expectException(\Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException::class);
        $service->preview(
            base_path('Hishna_Agro_Food_Opening_Stock_2026.xlsx'),
            $this->tenantHishna,
            729,
            732
        );
    }

    public function test_apply_warehouse_stock_import_succeeds_then_rejects_replay_and_stale_preview_with_full_rollback(): void
    {
        Sanctum::actingAs($this->admin);

        // 1. Successful apply when expected_current_quantity matches (HAF-0004: 144 -> 150)
        $res = $this->postJson('/api/warehouse-stock-import/apply', [
            'warehouse_id' => 731,
            'confirm' => true,
            'items' => [
                ['product_id' => $this->haf4->id, 'target_quantity' => 150, 'expected_current_quantity' => 144],
            ],
        ]);
        $res->assertOk();
        $this->assertEquals(150, ManageStock::where('warehouse_id', 731)->where('product_id', $this->haf4->id)->value('quantity'));
        $this->assertEquals(0, ManageStock::where('warehouse_id', 732)->where('product_id', $this->haf4->id)->value('quantity'));
        $this->assertEquals(1, Adjustment::count());
        $this->assertEquals(1, DB::table('stock_movements')->count());

        // 2. Duplicate / replayed Apply request with stale expected_current_quantity=144 returns 409 and does NOT double-adjust
        $replay = $this->postJson('/api/warehouse-stock-import/apply', [
            'warehouse_id' => 731,
            'confirm' => true,
            'items' => [
                ['product_id' => $this->haf4->id, 'target_quantity' => 150, 'expected_current_quantity' => 144],
            ],
        ]);
        $replay->assertStatus(409);
        $this->assertEquals(150, ManageStock::where('warehouse_id', 731)->where('product_id', $this->haf4->id)->value('quantity'));
        $this->assertEquals(1, Adjustment::count());

        // 3. Entire import rolls back if ONE item is stale (HAF-0005 is valid 25->30, HAF-0004 has stale expected 144)
        $partialStale = $this->postJson('/api/warehouse-stock-import/apply', [
            'warehouse_id' => 731,
            'confirm' => true,
            'items' => [
                ['product_id' => $this->haf5->id, 'target_quantity' => 30, 'expected_current_quantity' => 25],
                ['product_id' => $this->haf4->id, 'target_quantity' => 160, 'expected_current_quantity' => 144],
            ],
        ]);
        $partialStale->assertStatus(409);
        // HAF-0005 must remain 25 (zero partial commits)
        $this->assertEquals(25, ManageStock::where('warehouse_id', 731)->where('product_id', $this->haf5->id)->value('quantity'));
        $this->assertEquals(150, ManageStock::where('warehouse_id', 731)->where('product_id', $this->haf4->id)->value('quantity'));
        $this->assertEquals(1, Adjustment::count());
    }

    public function test_apply_warehouse_stock_import_rejects_duplicate_product_ids_and_enforces_adjustment_middleware(): void
    {
        Sanctum::actingAs($this->admin);

        // Duplicate product_id rejected with 422
        $dup = $this->postJson('/api/warehouse-stock-import/apply', [
            'warehouse_id' => 731,
            'confirm' => true,
            'items' => [
                ['product_id' => $this->haf4->id, 'target_quantity' => 150, 'expected_current_quantity' => 144],
                ['product_id' => $this->haf4->id, 'target_quantity' => 155, 'expected_current_quantity' => 144],
            ],
        ]);
        $dup->assertStatus(422);

        // Route middleware enforces adjustment permission and plan feature
        $route = collect(app('router')->getRoutes()->getRoutes())
            ->first(fn ($r) => str_contains($r->uri(), 'warehouse-stock-import/apply'));
        $this->assertNotNull($route);
        $middlewares = $route->gatherMiddleware();
        $this->assertContains('permission:create_adjustments|manage_adjustments', $middlewares);
        $this->assertContains('plan_feature:adjustments', $middlewares);
    }
}
