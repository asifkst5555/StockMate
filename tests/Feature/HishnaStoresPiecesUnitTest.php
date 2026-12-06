<?php

namespace Tests\Feature;

use App\Models\BaseUnit;
use App\Models\MainProduct;
use App\Models\MultiTenant;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Store;
use App\Models\Unit;
use App\Models\User;
use App\Services\Unit\HishnaPiecesUnitService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class HishnaStoresPiecesUnitTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->createMinimalSchema();
    }

    private function createMinimalSchema(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            return;
        }

        foreach ([
            'sale_items', 'sales', 'products', 'main_products',
            'units', 'base_units', 'stores', 'tenants', 'users',
        ] as $t) {
            Schema::dropIfExists($t);
        }

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('first_name');
            $t->string('last_name')->nullable();
            $t->string('email')->unique();
            $t->string('password');
            $t->string('tenant_id')->nullable();
            $t->integer('status')->default(1);
            $t->timestamps();
        });
        Schema::create('tenants', function (Blueprint $t) {
            $t->string('id')->primary();
            $t->string('store_id')->nullable();
            $t->text('data')->nullable();
            $t->timestamps();
        });
        Schema::create('stores', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('tenant_id')->unique();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->integer('status')->default(1);
            $t->timestamps();
        });
        Schema::create('base_units', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->boolean('is_default')->default(false);
            $t->string('tenant_id')->nullable();
            $t->timestamps();
        });
        Schema::create('units', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('short_name')->nullable();
            $t->unsignedBigInteger('base_unit')->nullable();
            $t->boolean('is_default')->default(false);
            $t->string('tenant_id')->nullable();
            $t->timestamps();
        });
        Schema::create('main_products', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('code')->nullable();
            $t->string('product_unit')->nullable();
            $t->integer('product_type')->default(1);
            $t->string('tenant_id')->nullable();
            $t->timestamps();
        });
        Schema::create('products', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('main_product_id')->nullable();
            $t->string('name');
            $t->string('code');
            $t->string('product_code')->nullable();
            $t->decimal('product_cost', 12, 2)->default(0);
            $t->decimal('product_price', 12, 2)->default(0);
            $t->string('product_unit')->nullable();
            $t->string('sale_unit')->nullable();
            $t->string('purchase_unit')->nullable();
            $t->string('tenant_id')->nullable();
            $t->timestamps();
        });
        Schema::create('sales', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->date('date')->nullable();
            $t->unsignedBigInteger('customer_id')->default(1);
            $t->unsignedBigInteger('warehouse_id')->default(1);
            $t->decimal('grand_total', 12, 2)->default(0);
            $t->string('reference_code')->nullable();
            $t->timestamps();
        });
        Schema::create('sale_items', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->unsignedBigInteger('sale_id');
            $t->unsignedBigInteger('product_id');
            $t->decimal('product_price', 12, 2)->default(0);
            $t->decimal('net_unit_price', 12, 2)->default(0);
            $t->integer('tax_type')->default(1);
            $t->decimal('tax_value', 12, 2)->default(0);
            $t->decimal('tax_amount', 12, 2)->default(0);
            $t->integer('discount_type')->default(1);
            $t->decimal('discount_value', 12, 2)->default(0);
            $t->decimal('discount_amount', 12, 2)->default(0);
            $t->unsignedBigInteger('sale_unit')->nullable();
            $t->decimal('quantity', 12, 2)->default(0);
            $t->decimal('sub_total', 12, 2)->default(0);
            $t->string('price_type')->default('mrp');
            $t->decimal('product_cost', 12, 2)->default(0);
            $t->timestamps();
        });
    }

    private function seedStoreWithUnits(int $storeId, string $tenantId, string $storeName): array
    {
        $owner = User::create([
            'first_name' => 'Owner',
            'last_name' => (string) $storeId,
            'email' => "owner_{$storeId}_" . Str::random(5) . '@example.com',
            'password' => Hash::make('password'),
            'tenant_id' => $tenantId,
            'status' => 1,
        ]);

        MultiTenant::query()->updateOrCreate(
            ['id' => $tenantId],
            ['store_id' => (string) $storeId]
        );

        $store = new Store();
        $store->id = $storeId;
        $store->name = $storeName;
        $store->tenant_id = $tenantId;
        $store->user_id = $owner->id;
        $store->status = 1;
        $store->save();

        $pieceBase = new BaseUnit();
        $pieceBase->name = 'piece';
        $pieceBase->tenant_id = $tenantId;
        $pieceBase->is_default = true;
        $pieceBase->save();

        $kgBase = new BaseUnit();
        $kgBase->name = 'kilogram';
        $kgBase->tenant_id = $tenantId;
        $kgBase->is_default = true;
        $kgBase->save();

        $literBase = new BaseUnit();
        $literBase->name = 'liter';
        $literBase->tenant_id = $tenantId;
        $literBase->is_default = true;
        $literBase->save();

        $pieceUnit = new Unit();
        $pieceUnit->name = 'Piece';
        $pieceUnit->short_name = 'pc';
        $pieceUnit->base_unit = $pieceBase->id;
        $pieceUnit->tenant_id = $tenantId;
        $pieceUnit->is_default = true;
        $pieceUnit->save();

        $gramUnit = new Unit();
        $gramUnit->name = 'Gram';
        $gramUnit->short_name = 'g';
        $gramUnit->base_unit = $kgBase->id;
        $gramUnit->tenant_id = $tenantId;
        $gramUnit->is_default = true;
        $gramUnit->save();

        $mlUnit = new Unit();
        $mlUnit->name = 'ML';
        $mlUnit->short_name = 'ml';
        $mlUnit->base_unit = $literBase->id;
        $mlUnit->tenant_id = $tenantId;
        $mlUnit->is_default = true;
        $mlUnit->save();

        return compact('owner', 'store', 'pieceBase', 'kgBase', 'literBase', 'pieceUnit', 'gramUnit', 'mlUnit');
    }

    private function createProductForTenant(string $tenantId, string $code, $mainUnit, $prodUnit, $saleUnit, $purchaseUnit): array
    {
        $main = new MainProduct();
        $main->name = "Product {$code}";
        $main->code = $code;
        $main->product_unit = (string) $mainUnit;
        $main->product_type = MainProduct::SINGLE_PRODUCT;
        $main->tenant_id = $tenantId;
        $main->save();

        $product = new Product();
        $product->name = "Product {$code}";
        $product->code = $code;
        $product->product_code = $code;
        $product->product_cost = 100;
        $product->product_price = 150;
        $product->product_unit = (string) $prodUnit;
        $product->sale_unit = (string) $saleUnit;
        $product->purchase_unit = (string) $purchaseUnit;
        $product->main_product_id = $main->id;
        $product->tenant_id = $tenantId;
        $product->save();

        return [$main, $product];
    }

    public function test_standardizes_store_1062_and_1063_products_to_pieces_and_leaves_other_stores_untouched(): void
    {
        $t1062 = HishnaPiecesUnitService::TARGET_STORES[1062];
        $t1063 = HishnaPiecesUnitService::TARGET_STORES[1063];
        $otherTenant = (string) Str::uuid();

        $s1062 = $this->seedStoreWithUnits(1062, $t1062, 'Lounge By Hishna');
        $s1063 = $this->seedStoreWithUnits(1063, $t1063, 'Hishna Agro Food');
        $sOther = $this->seedStoreWithUnits(9999, $otherTenant, 'Unrelated Store');

        [$m1062, $p1062] = $this->createProductForTenant(
            $t1062,
            'LBH-001',
            $s1062['pieceUnit']->id,
            $s1062['pieceUnit']->id,
            $s1062['pieceUnit']->id,
            $s1062['pieceUnit']->id
        );

        [$m1063Gram, $p1063Gram] = $this->createProductForTenant(
            $t1063,
            'HAF-G-001',
            $s1063['gramUnit']->id,
            $s1063['gramUnit']->id,
            $s1063['gramUnit']->id,
            $s1063['gramUnit']->id
        );
        [$m1063KgBase, $p1063KgBase] = $this->createProductForTenant(
            $t1063,
            'HAF-KG-001',
            $s1063['kgBase']->id,
            $s1063['kgBase']->id,
            $s1063['gramUnit']->id,
            $s1063['gramUnit']->id
        );
        [$m1063Ml, $p1063Ml] = $this->createProductForTenant(
            $t1063,
            'HAF-ML-001',
            $s1063['literBase']->id,
            $s1063['mlUnit']->id,
            $s1063['mlUnit']->id,
            $s1063['mlUnit']->id
        );

        [$mOther, $pOther] = $this->createProductForTenant(
            $otherTenant,
            'OTH-G-001',
            $sOther['gramUnit']->id,
            $sOther['gramUnit']->id,
            $sOther['gramUnit']->id,
            $sOther['gramUnit']->id
        );

        $exitDry = Artisan::call('stockmate:force-hishna-pieces-unit', ['--dry-run' => true]);
        $this->assertSame(0, $exitDry);
        $this->assertSame((string) $s1063['gramUnit']->id, (string) $p1063Gram->fresh()->sale_unit);

        $exitRun = Artisan::call('stockmate:force-hishna-pieces-unit');
        $this->assertSame(0, $exitRun);

        $expected1062 = (string) $s1062['pieceUnit']->id;
        $expected1063 = (string) $s1063['pieceUnit']->id;

        $this->assertSame($expected1062, (string) $m1062->fresh()->product_unit);
        $this->assertSame($expected1062, (string) $p1062->fresh()->sale_unit);

        foreach ([$m1063Gram, $m1063KgBase, $m1063Ml] as $m) {
            $this->assertSame($expected1063, (string) $m->fresh()->product_unit);
        }
        foreach ([$p1063Gram, $p1063KgBase, $p1063Ml] as $p) {
            $fresh = $p->fresh();
            $this->assertSame($expected1063, (string) $fresh->product_unit);
            $this->assertSame($expected1063, (string) $fresh->sale_unit);
            $this->assertSame($expected1063, (string) $fresh->purchase_unit);
        }

        // Unrelated store must remain completely untouched
        $this->assertSame((string) $sOther['gramUnit']->id, (string) $mOther->fresh()->product_unit);
        $this->assertSame((string) $sOther['gramUnit']->id, (string) $pOther->fresh()->sale_unit);
        $this->assertSame((string) $sOther['gramUnit']->id, (string) $pOther->fresh()->purchase_unit);

        // Idempotent second run updates 0 rows
        $service = app(HishnaPiecesUnitService::class);
        $res1063Second = $service->standardizeStoreProducts($s1063['store'], false);
        $this->assertSame(0, $res1063Second['main_products_updated']);
        $this->assertSame(0, $res1063Second['products_updated']);
    }

    public function test_enforce_pieces_on_product_input_applies_only_to_target_tenants(): void
    {
        $t1063 = HishnaPiecesUnitService::TARGET_STORES[1063];
        $otherTenant = (string) Str::uuid();

        $s1063 = $this->seedStoreWithUnits(1063, $t1063, 'Hishna Agro Food');
        $sOther = $this->seedStoreWithUnits(9998, $otherTenant, 'Other Store');

        $service = app(HishnaPiecesUnitService::class);

        $enforced = $service->enforcePiecesOnProductInput([
            'product_unit' => $s1063['gramUnit']->id,
            'sale_unit' => $s1063['gramUnit']->id,
            'purchase_unit' => $s1063['gramUnit']->id,
            'variation_data' => [
                ['product_unit' => $s1063['mlUnit']->id, 'sale_unit' => $s1063['mlUnit']->id, 'purchase_unit' => $s1063['mlUnit']->id],
            ],
        ], $t1063);

        $expected1063 = (string) $s1063['pieceUnit']->id;
        $this->assertSame($expected1063, (string) $enforced['product_unit']);
        $this->assertSame($expected1063, (string) $enforced['sale_unit']);
        $this->assertSame($expected1063, (string) $enforced['purchase_unit']);
        $this->assertSame($expected1063, (string) $enforced['variation_data'][0]['sale_unit']);

        $untouched = $service->enforcePiecesOnProductInput([
            'product_unit' => $sOther['gramUnit']->id,
            'sale_unit' => $sOther['gramUnit']->id,
            'purchase_unit' => $sOther['gramUnit']->id,
        ], $otherTenant);

        $this->assertSame($sOther['gramUnit']->id, $untouched['product_unit']);
        $this->assertSame($sOther['gramUnit']->id, $untouched['sale_unit']);
    }

    public function test_sale_item_renders_pc_for_target_tenant_without_mutating_historical_row(): void
    {
        $t1063 = HishnaPiecesUnitService::TARGET_STORES[1063];
        $s1063 = $this->seedStoreWithUnits(1063, $t1063, 'Hishna Agro Food');
        [, $product] = $this->createProductForTenant(
            $t1063,
            'HAF-HIST-001',
            $s1063['pieceUnit']->id,
            $s1063['pieceUnit']->id,
            $s1063['pieceUnit']->id,
            $s1063['pieceUnit']->id
        );

        $sale = new Sale();
        $sale->tenant_id = $t1063;
        $sale->reference_code = 'SA_HIST_1063';
        $sale->date = now()->toDateString();
        $sale->grand_total = 150;
        $sale->save();

        $item = new SaleItem();
        $item->sale_id = $sale->id;
        $item->product_id = $product->id;
        $item->product_price = 150;
        $item->net_unit_price = 150;
        $item->sale_unit = $s1063['gramUnit']->id;
        $item->quantity = 2;
        $item->sub_total = 300;
        $item->save();

        $this->actingAs($s1063['owner']);
        $loaded = SaleItem::with('sale')->find($item->id);
        $this->assertSame('pc', $loaded->sale_unit['short_name'] ?? null);
        $this->assertSame((int) $s1063['gramUnit']->id, (int) $loaded->getRawOriginal('sale_unit'));
    }
}
