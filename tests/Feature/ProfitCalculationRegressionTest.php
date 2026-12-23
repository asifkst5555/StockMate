<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\InventoryCostLayer;
use App\Models\MainProduct;
use App\Models\PaymentMethod;
use App\Models\Plan;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Purchase;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleReturn;
use App\Models\Store;
use App\Models\Subscription;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\UserStore;
use App\Models\Warehouse;
use App\Repositories\PurchaseRepository;
use App\Repositories\SaleRepository;
use App\Repositories\SaleReturnRepository;
use App\Repositories\TransferRepository;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ProfitCalculationRegressionTest extends TestCase
{
    use DatabaseTransactions;

    private string $token;
    private string $tenantId;
    private User $admin;
    private User $cashier;
    private Store $store;
    private Warehouse $warehouse;
    private Warehouse $warehouse2;
    private Supplier $supplier;
    private Customer $customer;
    private ProductCategory $category;
    private Brand $brand;
    private Unit $unit;
    private PaymentMethod $paymentMethod;

    protected function setUp(): void
    {
        parent::setUp();

        $this->token = Str::lower(Str::random(8));
        $this->tenantId = 'profit_t_' . $this->token;

        DB::table('tenants')->insert([
            'id' => $this->tenantId,
            'store_id' => 'profit_s_' . $this->token,
            'created_at' => now(),
            'updated_at' => now(),
            'data' => '{}',
        ]);

        $adminRole = Role::withoutGlobalScopes()->where('name', Role::ADMIN)->firstOrFail();
        foreach (['manage_reports', 'manage_dashboard', 'manage_sale', 'manage_pos_screen', 'manage_purchase', 'manage_products', 'manage_sale_return', 'manage_transfers', 'manage_expenses'] as $permName) {
            $perm = Permission::firstOrCreate(['name' => $permName, 'guard_name' => 'web']);
            if (! $adminRole->hasPermissionTo($perm)) {
                $adminRole->givePermissionTo($perm);
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->admin = User::create([
            'first_name' => 'ProfitAdmin',
            'last_name' => 'Test',
            'email' => "profit.admin.{$this->token}@stockmate.test",
            'email_verified_at' => now(),
            'phone' => (string) random_int(1000000000, 9999999999),
            'password' => Hash::make('Password123!'),
            'tenant_id' => $this->tenantId,
            'status' => 1,
        ]);
        $this->admin->assignRole(Role::ADMIN);

        $cashierRole = Role::withoutGlobalScopes()->create([
            'name' => 'profit_cashier_' . $this->token,
            'display_name' => 'Cashier',
            'guard_name' => 'web',
            'tenant_id' => $this->tenantId,
        ]);
        foreach (['manage_sale', 'manage_pos_screen', 'manage_dashboard'] as $permName) {
            $perm = Permission::firstOrCreate(['name' => $permName, 'guard_name' => 'web']);
            $cashierRole->givePermissionTo($perm);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->cashier = User::create([
            'first_name' => 'ProfitCashier',
            'last_name' => 'Test',
            'email' => "profit.cashier.{$this->token}@stockmate.test",
            'email_verified_at' => now(),
            'phone' => (string) random_int(1000000000, 9999999999),
            'password' => Hash::make('Password123!'),
            'tenant_id' => $this->tenantId,
            'status' => 1,
        ]);
        $this->cashier->assignRole($cashierRole);

        $this->store = Store::create([
            'name' => 'Profit Store ' . $this->token,
            'tenant_id' => $this->tenantId,
            'user_id' => $this->admin->id,
            'status' => 1,
        ]);
        UserStore::create(['user_id' => $this->admin->id, 'store_id' => $this->store->id]);
        UserStore::create(['user_id' => $this->cashier->id, 'store_id' => $this->store->id]);

        $currency = Currency::first();
        $plan = Plan::create([
            'name' => 'Profit Plan ' . $this->token,
            'price' => 0,
            'frequency' => Plan::MONTHLY,
            'currency_id' => $currency->id,
            'no_of_stores' => 5,
            'trial_days' => 0,
            'assign_while_register' => 0,
            'reports' => 1,
            'pos_management' => 1,
            'inventory_management' => 1,
        ]);
        \App\Models\PlanFeature::create([
            'plan_id' => $plan->id,
            'reports' => 1,
            'pos_management' => 1,
            'inventory_management' => 1,
        ]);
        Subscription::create([
            'user_id' => $this->admin->id,
            'plan_id' => $plan->id,
            'status' => Subscription::ACTIVE,
            'start_date' => Carbon::now()->subDay(),
            'end_date' => Carbon::now()->addDays(30),
            'payable_amount' => 0,
            'plan_amount' => 0,
        ]);

        $this->warehouse = Warehouse::create([
            'name' => 'Profit WH1 ' . $this->token,
            'phone' => '123456',
            'country' => 'BD',
            'city' => 'Dhaka',
            'tenant_id' => $this->tenantId,
        ]);
        $this->warehouse2 = Warehouse::create([
            'name' => 'Profit WH2 ' . $this->token,
            'phone' => '123457',
            'country' => 'BD',
            'city' => 'Dhaka',
            'tenant_id' => $this->tenantId,
        ]);
        $this->supplier = Supplier::create([
            'name' => 'Profit Supplier ' . $this->token,
            'email' => "sup.{$this->token}@stockmate.test",
            'phone' => '123456',
            'country' => 'BD',
            'city' => 'Dhaka',
            'address' => '123 Road',
            'tenant_id' => $this->tenantId,
        ]);
        $this->customer = Customer::create([
            'name' => 'Profit Customer ' . $this->token,
            'email' => "cust.{$this->token}@stockmate.test",
            'phone' => '123456',
            'country' => 'BD',
            'city' => 'Dhaka',
            'address' => '456 Road',
            'tenant_id' => $this->tenantId,
        ]);
        $this->category = ProductCategory::create(['name' => 'Profit Cat ' . $this->token, 'tenant_id' => $this->tenantId]);
        $this->brand = Brand::create(['name' => 'Profit Brand ' . $this->token, 'tenant_id' => $this->tenantId]);
        $this->unit = Unit::create(['name' => 'Piece ' . $this->token, 'short_name' => 'pc', 'base_unit' => 1, 'tenant_id' => $this->tenantId]);
        $this->paymentMethod = PaymentMethod::withoutGlobalScopes()->firstOrCreate(
            ['name' => 'Cash', 'tenant_id' => $this->tenantId],
            ['status' => 1]
        );
    }

    private function createProduct(float $initialCost, float $salePrice): Product
    {
        $sku = 'P-' . Str::upper(Str::random(6));
        $main = MainProduct::create([
            'name' => 'Prod ' . $sku,
            'code' => $sku,
            'product_unit' => $this->unit->id,
            'product_type' => MainProduct::SINGLE_PRODUCT,
            'tenant_id' => $this->tenantId,
        ]);

        return Product::create([
            'tenant_id' => $this->tenantId,
            'main_product_id' => $main->id,
            'name' => 'Prod ' . $sku,
            'code' => $sku,
            'product_code' => $sku,
            'product_category_id' => $this->category->id,
            'brand_id' => $this->brand->id,
            'barcode_symbol' => Product::CODE128,
            'product_cost' => $initialCost,
            'product_price' => $salePrice,
            'product_unit' => $this->unit->id,
            'sale_unit' => $this->unit->id,
            'purchase_unit' => $this->unit->id,
        ]);
    }

    private function receivePurchase(Product $product, float $qty, float $unitCost, string $date, ?Warehouse $wh = null): Purchase
    {
        $whId = ($wh ?? $this->warehouse)->id;

        return app(PurchaseRepository::class)->storePurchase([
            'supplier_id' => $this->supplier->id,
            'warehouse_id' => $whId,
            'date' => $date,
            'tax_rate' => 0,
            'discount' => 0,
            'shipping' => 0,
            'status' => Purchase::RECEIVED,
            'payment_status' => Purchase::PAID,
            'purchase_items' => [[
                'product_id' => $product->id,
                'product_cost' => $unitCost,
                'tax_type' => Purchase::EXCLUSIVE,
                'tax_value' => 0,
                'discount_type' => Purchase::FIXED,
                'discount_value' => 0,
                'purchase_unit' => $this->unit->id,
                'quantity' => $qty,
            ]],
        ]);
    }

    private function createSale(Product $product, float $qty, float $salePrice, float $orderDiscount, string $date, ?Warehouse $wh = null): Sale
    {
        $whId = ($wh ?? $this->warehouse)->id;
        $grandTotal = ($salePrice * $qty) - $orderDiscount;

        return app(SaleRepository::class)->storeSale([
            'customer_id' => $this->customer->id,
            'warehouse_id' => $whId,
            'date' => $date,
            'tax_rate' => 0,
            'discount' => $orderDiscount,
            'shipping' => 0,
            'grand_total' => $grandTotal,
            'status' => Sale::COMPLETED,
            'payment_status' => Sale::PAID,
            'payment_details' => [[
                'amount' => $grandTotal,
                'payment_type' => ['value' => $this->paymentMethod->id],
            ]],
            'sale_items' => [[
                'product_id' => $product->id,
                'product_price' => $salePrice,
                'tax_type' => Sale::EXCLUSIVE,
                'tax_value' => 0,
                'discount_type' => Sale::FIXED,
                'discount_value' => 0,
                'sale_unit' => $this->unit->id,
                'quantity' => $qty,
            ]],
        ]);
    }

    /** @test */
    public function single_purchase_and_discounted_sale_reflects_purchase_cost_in_profit_and_dashboard(): void
    {
        Sanctum::actingAs($this->admin);
        // Product initially created with 0 cost (or stale cost); purchase sets actual cost = 800
        $product = $this->createProduct(0.0, 1000.0);
        $this->receivePurchase($product, 5, 800.0, '2026-12-10');

        $this->assertEquals(800.0, (float) $product->fresh()->product_cost);

        // Sell 1 unit @ 1,000 with 50 discount => Net Revenue = 950, COGS = 800, Gross Profit = 150
        $sale = $this->createSale($product, 1, 1000.0, 50.0, '2026-12-10');

        $saleItem = SaleItem::where('sale_id', $sale->id)->firstOrFail();
        $this->assertEquals(800.0, (float) $saleItem->product_cost);

        // Add operating expense = 30 => Net Profit = 150 - 30 = 120
        $expCat = ExpenseCategory::create(['name' => 'Utilities ' . $this->token, 'tenant_id' => $this->tenantId]);
        Expense::create([
            'tenant_id' => $this->tenantId,
            'warehouse_id' => $this->warehouse->id,
            'expense_category_id' => $expCat->id,
            'user_id' => $this->admin->id,
            'date' => '2026-12-10',
            'amount' => 30.0,
            'title' => 'Electricity',
        ]);

        // Profit & Loss Report matches exact expected accounting figures
        $plResp = $this->getJson('/api/profit-loss-report?start_date=2026-12-10&end_date=2026-12-10')
            ->assertStatus(200);
        $plData = $plResp->json('data');
        $this->assertEquals(950.0, (float) $plData['Revenue']);
        $this->assertEquals(800.0, (float) $plData['product_cost']);
        $this->assertEquals(150.0, (float) $plData['gross_profit']);
        $this->assertEquals(120.0, (float) $plData['net_profit']);
        $this->assertSame('actual', $plData['cost_source']);

        // Dashboard summary matches Profit & Loss report
        $dashResp = $this->getJson('/api/all-sales-purchases-count?start_date=2026-12-10&end_date=2026-12-10')
            ->assertStatus(200);
        $this->assertEquals(150.0, (float) $dashResp->json('data.all_gross_profit'));
        $this->assertEquals(120.0, (float) $dashResp->json('data.all_net_profit'));

        // Invoice-level profit summary matches
        $saleInfoResp = $this->getJson("/api/sale-info/{$sale->id}")->assertStatus(200);
        $this->assertEquals(950.0, (float) $saleInfoResp->json('data.profit_summary.net_revenue'));
        $this->assertEquals(800.0, (float) $saleInfoResp->json('data.profit_summary.product_cost'));
        $this->assertEquals(150.0, (float) $saleInfoResp->json('data.profit_summary.gross_profit'));

        // Cashier must NOT receive sensitive profit/cost data on dashboard or sale-info
        Sanctum::actingAs($this->cashier);
        $cashierDash = $this->getJson('/api/all-sales-purchases-count?start_date=2026-12-10&end_date=2026-12-10')
            ->assertStatus(200);
        $this->assertArrayNotHasKey('all_gross_profit', $cashierDash->json('data'));
    }

    /** @test */
    public function multiple_purchase_batches_and_partial_sales_consume_fifo_and_preserve_historical_costs(): void
    {
        Sanctum::actingAs($this->admin);
        $product = $this->createProduct(0.0, 1200.0);

        // Batch 1: 10 units @ 800
        $this->receivePurchase($product, 10, 800.0, '2026-12-01');
        // Batch 2: 10 units @ 1000 -> weighted average master cost = 900
        $this->receivePurchase($product, 10, 1000.0, '2026-12-02');
        $this->assertEquals(900.0, (float) $product->fresh()->product_cost);

        // Partial sale across batches: 12 units @ 1200 = 14,400 revenue
        // FIFO COGS = (10 * 800) + (2 * 1000) = 10,000 => Gross Profit = 4,400
        $sale1 = $this->createSale($product, 12, 1200.0, 0.0, '2026-12-05');
        $item1 = SaleItem::where('sale_id', $sale1->id)->firstOrFail();
        $this->assertEquals(round(10000 / 12, 4), round((float) $item1->product_cost, 4));

        // Remaining stock (8 units) is exclusively from Batch 2 @ 1000
        $this->assertEquals(1000.0, (float) $product->fresh()->product_cost);

        // Second partial sale: 5 units @ 1200 = 6,000 revenue, COGS = 5 * 1000 = 5,000 => Profit = 1,000
        $sale2 = $this->createSale($product, 5, 1200.0, 0.0, '2026-12-06');
        $item2 = SaleItem::where('sale_id', $sale2->id)->firstOrFail();
        $this->assertEquals(1000.0, (float) $item2->product_cost);

        // Even if product master cost is manually changed today, historical sales keep original frozen costs
        $product->update(['product_cost' => 1500.0]);

        $plResp = $this->getJson('/api/profit-loss-report?start_date=2026-12-01&end_date=2026-12-06')
            ->assertStatus(200);
        $this->assertEquals(20400.0, (float) $plResp->json('data.sales'));
        $this->assertEquals(15000.0, (float) $plResp->json('data.product_cost'));
        $this->assertEquals(5400.0, (float) $plResp->json('data.gross_profit'));
    }

    /** @test */
    public function sale_returns_reverse_historical_cogs_on_return_date_not_sale_date(): void
    {
        Sanctum::actingAs($this->admin);
        $product = $this->createProduct(0.0, 1000.0);
        $this->receivePurchase($product, 5, 800.0, '2026-12-01');

        // Sale on Dec 02: 2 units @ 1000 = 2000 revenue, COGS = 1600, profit = 400
        $sale = $this->createSale($product, 2, 1000.0, 0.0, '2026-12-02');

        // Later purchase changes master cost to 950 (must NOT pollute return of Dec 02 sale!)
        $this->receivePurchase($product, 5, 950.0, '2026-12-10');

        // Return 1 unit on Dec 15 (Status RECEIVED)
        app(SaleReturnRepository::class)->storeSaleReturn([
            'sale_id' => $sale->id,
            'customer_id' => $this->customer->id,
            'warehouse_id' => $this->warehouse->id,
            'date' => '2026-12-15',
            'tax_rate' => 0,
            'discount' => 0,
            'shipping' => 0,
            'status' => SaleReturn::RECEIVED,
            'payment_status' => SaleReturn::PAID,
            'sale_return_items' => [[
                'product_id' => $product->id,
                'product_price' => 1000.0,
                'tax_type' => SaleReturn::EXCLUSIVE,
                'tax_value' => 0,
                'discount_type' => SaleReturn::FIXED,
                'discount_value' => 0,
                'sale_unit' => $this->unit->id,
                'quantity' => 1,
                'sold_quantity' => 2,
            ]],
        ]);

        // Dec 01..Dec 05 (before return): Revenue 2000, COGS 1600, Gross Profit 400
        $period1 = $this->getJson('/api/profit-loss-report?start_date=2026-12-01&end_date=2026-12-05')
            ->assertStatus(200)
            ->json('data');
        $this->assertEquals(2000.0, (float) $period1['Revenue']);
        $this->assertEquals(1600.0, (float) $period1['product_cost']);
        $this->assertEquals(400.0, (float) $period1['gross_profit']);

        // Dec 01..Dec 20 (includes return): Net Revenue 1000, Net COGS 800, Gross Profit 200
        $fullPeriod = $this->getJson('/api/profit-loss-report?start_date=2026-12-01&end_date=2026-12-20')
            ->assertStatus(200)
            ->json('data');
        $this->assertEquals(1000.0, (float) $fullPeriod['Revenue']);
        $this->assertEquals(800.0, (float) $fullPeriod['product_cost']);
        $this->assertEquals(200.0, (float) $fullPeriod['gross_profit']);
    }

    /** @test */
    public function warehouse_transfer_preserves_fifo_batch_cost_and_missing_cost_is_flagged(): void
    {
        Sanctum::actingAs($this->admin);
        $product = $this->createProduct(0.0, 500.0);
        $this->receivePurchase($product, 4, 320.0, '2026-12-01', $this->warehouse);

        // Transfer 2 units from WH1 -> WH2
        app(TransferRepository::class)->storeTransfer([
            'from_warehouse_id' => $this->warehouse->id,
            'to_warehouse_id' => $this->warehouse2->id,
            'date' => '2026-12-03',
            'tax_rate' => 0,
            'discount' => 0,
            'shipping' => 0,
            'status' => 1,
            'transfer_items' => [[
                'product_id' => $product->id,
                'quantity' => 2,
                'product_cost' => 320.0,
                'discount_type' => 2,
                'discount_value' => 0,
                'tax_type' => 1,
                'tax_value' => 0,
            ]],
        ]);

        // Sell from WH2 => should consume transferred 320 cost layer
        $saleWh2 = $this->createSale($product, 2, 500.0, 0.0, '2026-12-04', $this->warehouse2);
        $saleWh2Item = SaleItem::where('sale_id', $saleWh2->id)->firstOrFail();
        $this->assertEquals(320.0, (float) $saleWh2Item->product_cost);

        // Missing/zero cost product without purchases must be flagged in missing_cost_item_count
        $zeroCostProduct = $this->createProduct(0.0, 200.0);
        DB::table('manage_stocks')->insert([
            'tenant_id' => $this->tenantId,
            'warehouse_id' => $this->warehouse->id,
            'product_id' => $zeroCostProduct->id,
            'quantity' => 5,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $legacyZeroSale = Sale::create([
            'tenant_id' => $this->tenantId,
            'date' => '2026-12-04',
            'customer_id' => $this->customer->id,
            'warehouse_id' => $this->warehouse->id,
            'user_id' => $this->admin->id,
            'reference_code' => 'LEG-ZERO-' . $this->token,
            'grand_total' => 200.0,
            'paid_amount' => 200.0,
            'status' => Sale::COMPLETED,
            'payment_status' => Sale::PAID,
        ]);
        $legacyZeroSale->saleItems()->create([
            'product_id' => $zeroCostProduct->id,
            'product_price' => 200.0,
            'product_cost' => null,
            'net_unit_price' => 200.0,
            'tax_type' => 1,
            'tax_value' => 0,
            'tax_amount' => 0,
            'discount_type' => 2,
            'discount_value' => 0,
            'discount_amount' => 0,
            'sale_unit' => $this->unit->id,
            'quantity' => 1,
            'sub_total' => 200.0,
        ]);

        $plMissing = $this->getJson('/api/profit-loss-report?start_date=2026-12-04&end_date=2026-12-04')
            ->assertStatus(200)
            ->json('data');
        $this->assertSame(1, (int) $plMissing['missing_cost_item_count']);
        $this->assertSame('mixed', $plMissing['cost_source']);
    }

    /** @test */
    public function sale_update_and_deletion_preserve_and_restore_fifo_cost_layers(): void
    {
        Sanctum::actingAs($this->admin);
        $product = $this->createProduct(0.0, 1000.0);
        $this->receivePurchase($product, 5, 600.0, '2026-12-01');
        $this->receivePurchase($product, 5, 900.0, '2026-12-02');

        // Sell 3 units @ 600 = 1800 COGS (2 remaining @ 600, 5 remaining @ 900)
        $sale = $this->createSale($product, 3, 1000.0, 0.0, '2026-12-03');
        $item = SaleItem::where('sale_id', $sale->id)->firstOrFail();
        $this->assertEquals(600.0, (float) $item->product_cost);

        // Update sale quantity 3 -> 6: consumes 2 remaining @ 600 + 1 @ 900 = 1800 + 1200 + 900 = 3900 => unit_cost 650
        app(SaleRepository::class)->updateSale([
            'customer_id' => $this->customer->id,
            'warehouse_id' => $this->warehouse->id,
            'date' => '2026-12-03',
            'tax_rate' => 0,
            'discount' => 0,
            'shipping' => 0,
            'grand_total' => 6000.0,
            'status' => Sale::COMPLETED,
            'payment_status' => Sale::PAID,
            'payment_details' => [[
                'amount' => 6000.0,
                'payment_type' => ['value' => $this->paymentMethod->id],
            ]],
            'sale_items' => [[
                'sale_item_id' => $item->id,
                'product_id' => $product->id,
                'product_price' => 1000.0,
                'tax_type' => Sale::EXCLUSIVE,
                'tax_value' => 0,
                'discount_type' => Sale::FIXED,
                'discount_value' => 0,
                'sale_unit' => $this->unit->id,
                'quantity' => 6,
            ]],
        ], $sale->id);

        $this->assertEquals(650.0, (float) $item->fresh()->product_cost);

        // Hard delete is blocked (422); compensating reversal restores layer of 6 @ 650 (total 10.0)
        $this->deleteJson("/api/sales/{$sale->id}")->assertStatus(422);
        $this->postJson("/api/lifecycle/sale/{$sale->id}/reverse", ['reason' => 'FIFO layer restoration verification'])
            ->assertStatus(200);
        $remainingLayerQty = (float) InventoryCostLayer::withoutGlobalScope('tenant')
            ->where('product_id', $product->id)
            ->sum('quantity_remaining');
        $this->assertEquals(10.0, $remainingLayerQty);
    }
}
