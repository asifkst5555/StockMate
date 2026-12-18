<?php

namespace Tests\Feature;

use App\Models\Hold;
use App\Models\HoldItem;
use App\Models\Quotation;
use App\Models\QuotationItem;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Repositories\HoldRepository;
use App\Repositories\QuotationRepository;
use App\Repositories\SaleRepository;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class NullTaxItemPersistenceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (\Illuminate\Support\Facades\DB::getDriverName() !== 'sqlite') {
            $this->markTestSkipped('NullTaxItemPersistenceTest uses isolated SQLite :memory: pre-migration schema.');
        }

        Schema::dropIfExists('permissions');
        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('guard_name')->default('web');
            $table->timestamps();
        });

        Schema::dropIfExists('products');
        Schema::dropIfExists('hold_items');
        Schema::dropIfExists('holds');
        Schema::dropIfExists('sale_items');
        Schema::dropIfExists('sales');
        Schema::dropIfExists('quotation_items');
        Schema::dropIfExists('quotations');

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->double('product_cost')->nullable();
            $table->double('product_price')->nullable();
            $table->double('showroom_price')->nullable();
            $table->double('wholesale_price')->nullable();
            $table->string('tenant_id')->nullable();
            $table->timestamps();
        });
        \Illuminate\Support\Facades\DB::table('products')->insert([
            'id' => 1,
            'name' => 'D17 Product',
            'product_price' => 100,
            'product_cost' => 50,
            'tenant_id' => 'd17-tenant',
        ]);

        Schema::create('holds', function (Blueprint $table) {
            $table->id();
            $table->string('reference_code')->nullable();
            $table->date('date')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('warehouse_id')->nullable();
            $table->double('tax_rate')->nullable();
            $table->double('tax_amount')->nullable();
            $table->double('discount')->nullable();
            $table->double('shipping')->nullable();
            $table->double('grand_total')->nullable();
            $table->string('tenant_id')->nullable();
            $table->timestamps();
        });

        Schema::create('hold_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('hold_id');
            $table->unsignedBigInteger('product_id');
            $table->double('product_price')->nullable();
            $table->double('net_unit_price')->nullable();
            $table->integer('tax_type');
            $table->double('tax_value')->nullable();
            $table->double('tax_amount')->nullable();
            $table->integer('discount_type');
            $table->double('discount_value')->nullable();
            $table->double('discount_amount')->nullable();
            $table->integer('sale_unit');
            $table->double('quantity')->nullable();
            $table->double('sub_total')->nullable();
            $table->string('price_type')->nullable();
            $table->double('product_cost')->nullable();
            $table->timestamps();
        });

        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->date('date')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('warehouse_id')->nullable();
            $table->double('tax_rate')->nullable();
            $table->double('tax_amount')->nullable();
            $table->double('discount')->nullable();
            $table->double('shipping')->nullable();
            $table->double('grand_total')->nullable();
            $table->double('received_amount')->nullable();
            $table->double('paid_amount')->nullable();
            $table->integer('payment_type')->nullable();
            $table->integer('payment_status')->nullable();
            $table->integer('status')->nullable();
            $table->string('tenant_id')->nullable();
            $table->timestamps();
        });

        Schema::create('sale_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('sale_id');
            $table->unsignedBigInteger('product_id');
            $table->double('product_price')->nullable();
            $table->double('net_unit_price')->nullable();
            $table->integer('tax_type');
            $table->double('tax_value')->nullable();
            $table->double('tax_amount')->nullable();
            $table->integer('discount_type');
            $table->double('discount_value')->nullable();
            $table->double('discount_amount')->nullable();
            $table->integer('sale_unit');
            $table->double('quantity')->nullable();
            $table->double('sub_total')->nullable();
            $table->string('price_type')->nullable();
            $table->double('product_cost')->nullable();
            $table->timestamps();
        });

        Schema::create('quotations', function (Blueprint $table) {
            $table->id();
            $table->date('date')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('warehouse_id')->nullable();
            $table->double('tax_rate')->nullable();
            $table->double('tax_amount')->nullable();
            $table->double('discount')->nullable();
            $table->double('shipping')->nullable();
            $table->double('grand_total')->nullable();
            $table->integer('status')->nullable();
            $table->string('tenant_id')->nullable();
            $table->timestamps();
        });

        Schema::create('quotation_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('quotation_id');
            $table->unsignedBigInteger('product_id');
            $table->double('product_price')->nullable();
            $table->double('net_unit_price')->nullable();
            $table->integer('tax_type');
            $table->double('tax_value')->nullable();
            $table->double('tax_amount')->nullable();
            $table->integer('discount_type');
            $table->double('discount_value')->nullable();
            $table->double('discount_amount')->nullable();
            $table->integer('sale_unit');
            $table->double('quantity')->nullable();
            $table->double('sub_total')->nullable();
            $table->string('price_type')->nullable();
            $table->double('product_cost')->nullable();
            $table->timestamps();
        });
    }

    public function test_nullable_tax_type_migration_up_and_repository_persistence_for_hold_sale_and_quotation(): void
    {
        $migration = require database_path('migrations/2026_12_07_000001_make_item_tax_type_nullable.php');
        $migration->up();

        $baseItem = [
            'product_id' => 1,
            'product_price' => 100,
            'product_cost' => 50,
            'net_unit_price' => 100,
            'tax_type' => null,
            'tax_value' => 10,
            'tax_amount' => 0,
            'discount_type' => 1,
            'discount_value' => 0,
            'discount_amount' => 0,
            'sale_unit' => 1,
            'quantity' => 2,
            'sub_total' => 200,
        ];

        $hold = Hold::create(['reference_code' => 'D17-H1', 'date' => now()->toDateString(), 'customer_id' => 1, 'warehouse_id' => 1]);
        $holdRepo = app(HoldRepository::class);
        $calcHoldNull = $holdRepo->calculationHoldItems($baseItem);
        $holdItemNull = $hold->holdItems()->save(new HoldItem($calcHoldNull));
        $this->assertNull($holdItemNull->fresh()->tax_type);
        $this->assertEquals(0, $holdItemNull->fresh()->tax_amount);
        $this->assertEquals(200, $holdItemNull->fresh()->sub_total);

        $calcHoldExcl = $holdRepo->calculationHoldItems(array_merge($baseItem, ['tax_type' => 1]));
        $this->assertEquals(20, $calcHoldExcl['tax_amount']);
        $this->assertEquals(220, $calcHoldExcl['sub_total']);

        \Illuminate\Support\Facades\Gate::before(fn () => true);
        $user = new \App\Models\User(['tenant_id' => 'd17-tenant']);
        $user->setRelation('roles', collect());
        $this->be($user);

        $sale = Sale::create(['date' => now()->toDateString(), 'customer_id' => 1, 'warehouse_id' => 1]);
        $saleRepo = app(SaleRepository::class);
        $productModel = \App\Models\Product::find(1);
        $calcSaleNull = $saleRepo->calculationSaleItems($baseItem, $productModel);
        $saleItemNull = $sale->saleItems()->save(new SaleItem($calcSaleNull));
        $this->assertNull($saleItemNull->fresh()->tax_type);
        $this->assertEquals(0, $saleItemNull->fresh()->tax_amount);
        $this->assertEquals(200, $saleItemNull->fresh()->sub_total);

        $quot = Quotation::create(['date' => now()->toDateString(), 'customer_id' => 1, 'warehouse_id' => 1]);
        $quotRepo = app(QuotationRepository::class);
        $calcQuotNull = $quotRepo->calculationQuotationItems($baseItem);
        $quotItemNull = $quot->quotationItems()->save(new QuotationItem($calcQuotNull));
        $this->assertNull($quotItemNull->fresh()->tax_type);
        $this->assertEquals(0, $quotItemNull->fresh()->tax_amount);
        $this->assertEquals(200, $quotItemNull->fresh()->sub_total);
    }

    public function test_nullable_tax_type_migration_down_reverts_cleanly_when_no_nulls(): void
    {
        $migration = require database_path('migrations/2026_12_07_000001_make_item_tax_type_nullable.php');
        $migration->up();
        $migration->down();

        $this->assertTrue(Schema::hasColumn('hold_items', 'tax_type'));
        $this->assertTrue(Schema::hasColumn('sale_items', 'tax_type'));
        $this->assertTrue(Schema::hasColumn('quotation_items', 'tax_type'));
    }
}
