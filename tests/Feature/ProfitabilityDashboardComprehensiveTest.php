<?php

namespace Tests\Feature;

use App\Models\Adjustment;
use App\Models\AdjustmentItem;
use App\Models\Brand;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\InventoryCostLayer;
use App\Models\MainProduct;
use App\Models\ManageStock;
use App\Models\PaymentMethod;
use App\Models\Plan;
use App\Models\PlanFeature;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Purchase;
use App\Models\PurchaseReturn;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleReturn;
use App\Models\Store;
use App\Models\Subscription;
use App\Models\Supplier;
use App\Models\Transfer;
use App\Models\Unit;
use App\Models\User;
use App\Models\UserStore;
use App\Models\Warehouse;
use App\Repositories\AdjustmentRepository;
use App\Repositories\ExpenseRepository;
use App\Repositories\PurchaseRepository;
use App\Repositories\PurchaseReturnRepository;
use App\Repositories\SaleRepository;
use App\Repositories\SaleReturnRepository;
use App\Repositories\TransferRepository;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ProfitabilityDashboardComprehensiveTest extends TestCase
{
    use DatabaseTransactions;

    private string $token;
    private string $tenantA;
    private string $tenantB;
    private User $adminA;
    private User $cashierA;
    private User $adminB;
    private Warehouse $whA1;
    private Warehouse $whA2;
    private Warehouse $whB1;
    private Supplier $supplierA;
    private Customer $customerA;
    private ProductCategory $categoryA;
    private Brand $brandA;
    private Unit $unitA;
    private PaymentMethod $paymentMethodA;
    private ExpenseCategory $expenseCategoryA;

    protected function setUp(): void
    {
        parent::setUp();

        $this->token = Str::lower(Str::random(8));
        $this->tenantA = 'pda_' . $this->token;
        $this->tenantB = 'pdb_' . $this->token;

        DB::table('tenants')->insert([
            [
                'id' => $this->tenantA,
                'store_id' => 'sa_' . $this->token,
                'created_at' => now(),
                'updated_at' => now(),
                'data' => '{}',
            ],
            [
                'id' => $this->tenantB,
                'store_id' => 'sb_' . $this->token,
                'created_at' => now(),
                'updated_at' => now(),
                'data' => '{}',
            ],
        ]);

        $adminRole = Role::withoutGlobalScopes()->where('name', Role::ADMIN)->firstOrFail();
        $requiredPerms = [
            'manage_reports', 'manage_dashboard', 'manage_sale', 'manage_pos_screen',
            'manage_purchase', 'manage_products', 'manage_sale_return',
            'manage_purchase_return', 'manage_transfers', 'manage_adjustments', 'manage_expenses',
        ];
        foreach ($requiredPerms as $permName) {
            $perm = Permission::firstOrCreate(['name' => $permName, 'guard_name' => 'web']);
            if (! $adminRole->hasPermissionTo($perm)) {
                $adminRole->givePermissionTo($perm);
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->adminA = $this->makeTenantAdmin($this->tenantA, 'AdminA');
        $this->adminB = $this->makeTenantAdmin($this->tenantB, 'AdminB');

        $cashierRole = Role::withoutGlobalScopes()->create([
            'name' => 'cashier_' . $this->token,
            'display_name' => 'Cashier',
            'guard_name' => 'web',
            'tenant_id' => $this->tenantA,
        ]);
        foreach (['manage_dashboard', 'manage_sale', 'manage_pos_screen'] as $permName) {
            $perm = Permission::firstOrCreate(['name' => $permName, 'guard_name' => 'web']);
            $cashierRole->givePermissionTo($perm);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->cashierA = User::create([
            'first_name' => 'CashierA',
            'last_name' => 'Test',
            'email' => "cashier.a.{$this->token}@stockmate.test",
            'email_verified_at' => now(),
            'phone' => (string) random_int(1000000000, 9999999999),
            'password' => Hash::make('Password123!'),
            'tenant_id' => $this->tenantA,
            'status' => 1,
        ]);
        $this->cashierA->assignRole($cashierRole);

        $storeA = Store::where('tenant_id', $this->tenantA)->firstOrFail();
        UserStore::create(['user_id' => $this->cashierA->id, 'store_id' => $storeA->id]);

        $this->whA1 = Warehouse::create([
            'name' => 'WH A1 ' . $this->token,
            'phone' => '111111',
            'country' => 'BD',
            'city' => 'Dhaka',
            'tenant_id' => $this->tenantA,
        ]);
        $this->whA2 = Warehouse::create([
            'name' => 'WH A2 ' . $this->token,
            'phone' => '222222',
            'country' => 'BD',
            'city' => 'Chittagong',
            'tenant_id' => $this->tenantA,
        ]);
        $this->whB1 = Warehouse::create([
            'name' => 'WH B1 ' . $this->token,
            'phone' => '333333',
            'country' => 'BD',
            'city' => 'Sylhet',
            'tenant_id' => $this->tenantB,
        ]);

        $this->supplierA = Supplier::create([
            'name' => 'SupA ' . $this->token,
            'email' => "supa.{$this->token}@stockmate.test",
            'phone' => '123456',
            'country' => 'BD',
            'city' => 'Dhaka',
            'address' => 'Road 1',
            'tenant_id' => $this->tenantA,
        ]);
        $this->customerA = Customer::create([
            'name' => 'CustA ' . $this->token,
            'email' => "custa.{$this->token}@stockmate.test",
            'phone' => '654321',
            'country' => 'BD',
            'city' => 'Dhaka',
            'address' => 'Road 2',
            'tenant_id' => $this->tenantA,
        ]);
        $this->categoryA = ProductCategory::create(['name' => 'CatA ' . $this->token, 'tenant_id' => $this->tenantA]);
        $this->brandA = Brand::create(['name' => 'BrandA ' . $this->token, 'tenant_id' => $this->tenantA]);
        $this->unitA = Unit::create(['name' => 'UnitA ' . $this->token, 'short_name' => 'pc', 'base_unit' => 1, 'tenant_id' => $this->tenantA]);
        $this->paymentMethodA = PaymentMethod::withoutGlobalScopes()->firstOrCreate(
            ['name' => 'Cash', 'tenant_id' => $this->tenantA],
            ['status' => 1]
        );
        $this->expenseCategoryA = ExpenseCategory::create(['name' => 'Ops ' . $this->token, 'tenant_id' => $this->tenantA]);
    }

    private function makeTenantAdmin(string $tenantId, string $name): User
    {
        $user = User::create([
            'first_name' => $name,
            'last_name' => 'Owner',
            'email' => strtolower($name) . ".{$this->token}@stockmate.test",
            'email_verified_at' => now(),
            'phone' => (string) random_int(1000000000, 9999999999),
            'password' => Hash::make('Password123!'),
            'tenant_id' => $tenantId,
            'status' => 1,
        ]);
        $user->assignRole(Role::ADMIN);

        $store = Store::create([
            'name' => $name . ' Store ' . $this->token,
            'tenant_id' => $tenantId,
            'user_id' => $user->id,
            'status' => 1,
        ]);
        UserStore::create(['user_id' => $user->id, 'store_id' => $store->id]);

        $currency = Currency::first();
        $plan = Plan::create([
            'name' => 'Plan ' . $name . ' ' . $this->token,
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
        PlanFeature::create([
            'plan_id' => $plan->id,
            'reports' => 1,
            'pos_management' => 1,
            'inventory_management' => 1,
            'adjustments' => 1,
        ]);
        Subscription::create([
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'status' => Subscription::ACTIVE,
            'start_date' => Carbon::now()->subDay(),
            'end_date' => Carbon::now()->addDays(30),
            'payable_amount' => 0,
            'plan_amount' => 0,
        ]);

        return $user;
    }

    private function createProduct(float $cost = 0.0, float $price = 1000.0): Product
    {
        $sku = 'SKU-' . Str::upper(Str::random(6));
        $main = MainProduct::create([
            'name' => 'Product ' . $sku,
            'code' => $sku,
            'product_unit' => $this->unitA->id,
            'product_type' => MainProduct::SINGLE_PRODUCT,
            'tenant_id' => $this->tenantA,
        ]);

        return Product::create([
            'tenant_id' => $this->tenantA,
            'main_product_id' => $main->id,
            'name' => 'Product ' . $sku,
            'code' => $sku,
            'product_code' => $sku,
            'product_category_id' => $this->categoryA->id,
            'brand_id' => $this->brandA->id,
            'barcode_symbol' => Product::CODE128,
            'product_cost' => $cost,
            'product_price' => $price,
            'product_unit' => $this->unitA->id,
            'sale_unit' => $this->unitA->id,
            'purchase_unit' => $this->unitA->id,
        ]);
    }

    private function receivePurchase(Product $product, float $qty, float $unitCost, string $date, ?Warehouse $wh = null): Purchase
    {
        return app(PurchaseRepository::class)->storePurchase([
            'supplier_id' => $this->supplierA->id,
            'warehouse_id' => ($wh ?? $this->whA1)->id,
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
                'purchase_unit' => $this->unitA->id,
                'quantity' => $qty,
            ]],
        ]);
    }

    private function makeSale(
        Product $product,
        float $qty,
        float $price,
        string $date,
        ?Warehouse $wh = null,
        float $orderDiscount = 0.0,
        float $taxRate = 0.0,
        int $paymentStatus = Sale::PAID,
        float $paidAmount = null
    ): Sale {
        $subtotal = $price * $qty;
        $afterDiscount = $subtotal - $orderDiscount;
        $taxAmount = round($afterDiscount * $taxRate / 100, 2);
        $grandTotal = round($afterDiscount + $taxAmount, 2);
        $paid = $paymentStatus === Sale::UNPAID ? 0.0 : ($paidAmount ?? $grandTotal);

        return app(SaleRepository::class)->storeSale([
            'customer_id' => $this->customerA->id,
            'warehouse_id' => ($wh ?? $this->whA1)->id,
            'date' => $date,
            'tax_rate' => $taxRate,
            'discount' => $orderDiscount,
            'shipping' => 0,
            'grand_total' => $grandTotal,
            'status' => Sale::COMPLETED,
            'payment_status' => $paymentStatus,
            'payment_details' => $paymentStatus === Sale::UNPAID ? [] : [[
                'amount' => $paid,
                'date' => $date,
                'payment_type' => ['value' => $this->paymentMethodA->id],
            ]],
            'sale_items' => [[
                'product_id' => $product->id,
                'product_price' => $price,
                'tax_type' => Sale::EXCLUSIVE,
                'tax_value' => 0,
                'discount_type' => Sale::FIXED,
                'discount_value' => 0,
                'sale_unit' => $this->unitA->id,
                'quantity' => $qty,
            ]],
        ]);
    }

    /** @test */
    public function fixture_matches_exact_manual_profit_formulas_across_dashboard_chart_and_pnl(): void
    {
        Sanctum::actingAs($this->adminA);
        $product = $this->createProduct(0.0, 1000.0);

        // Purchase 150 units @ 650 (total stock value 97,500; NOT COGS until sold!)
        $this->receivePurchase($product, 150, 650.0, '2026-12-01');

        // Sell 100 units @ 1,000 => Gross Sales 100,000, Paid only 40,000 (partial payment / due 60,000!)
        // COGS MUST be 65,000 (100 * 650), NOT 97,500 purchases & NOT 40,000 cash received!
        $this->makeSale($product, 100, 1000.0, '2026-12-05', $this->whA1, 0.0, 0.0, Sale::PARTIAL_PAID, 40000.0);

        // Expenses = 10,000
        app(ExpenseRepository::class)->storeExpense([
            'warehouse_id' => $this->whA1->id,
            'expense_category_id' => $this->expenseCategoryA->id,
            'user_id' => $this->adminA->id,
            'date' => '2026-12-06',
            'amount' => 10000.0,
            'title' => 'Store Rent & Payroll',
        ]);

        // Assert exact: Net Sales = 100,000, COGS = 65,000, Gross Profit = 35,000, Expenses = 10,000, Net Profit = 25,000
        $pl = $this->getJson('/api/profit-loss-report?start_date=2026-12-01&end_date=2026-12-10')
            ->assertStatus(200)
            ->json('data');
        $this->assertEquals(100000.0, (float) $pl['Revenue']);
        $this->assertEquals(65000.0, (float) $pl['product_cost']);
        $this->assertEquals(35000.0, (float) $pl['gross_profit']);
        $this->assertEquals(10000.0, (float) $pl['expenses']);
        $this->assertEquals(25000.0, (float) $pl['net_profit']);
        $this->assertEquals(40000.0, (float) $pl['sales_payment_amount']);

        $dash = $this->getJson('/api/all-sales-purchases-count?start_date=2026-12-01&end_date=2026-12-10')
            ->assertStatus(200)
            ->json('data');
        $this->assertEquals(100000.0, (float) $dash['net_sales']);
        $this->assertEquals(65000.0, (float) $dash['all_product_cost']);
        $this->assertEquals(35000.0, (float) $dash['all_gross_profit']);
        $this->assertEquals(25000.0, (float) $dash['all_net_profit']);
        $this->assertEquals(40000.0, (float) $dash['all_sales_received_count']);

        $chart = $this->getJson('/api/dashboard-profitability-chart?start_date=2026-12-01&end_date=2026-12-10&group_by=daily')
            ->assertStatus(200)
            ->json('data');
        $this->assertSame('daily', $chart['group_by']);
        $this->assertCount(10, $chart['series']);
        $this->assertEquals(35000.0, (float) $chart['totals']['gross_profit']);
        $this->assertEquals(25000.0, (float) $chart['totals']['net_profit']);
        $this->assertEquals(65000.0, (float) $chart['totals']['product_cost']);

        $sumChartNetProfit = collect($chart['series'])->sum('net_profit');
        $this->assertEquals(25000.0, round($sumChartNetProfit, 2));
    }

    /** @test */
    public function adjustments_purchase_returns_and_decimal_partial_quantities_maintain_fifo_layers(): void
    {
        Sanctum::actingAs($this->adminA);
        $product = $this->createProduct(0.0, 200.0);

        // Purchase 5.5 @ 100.50 in WH1 and 4.0 @ 120.00 in WH2
        $p1 = $this->receivePurchase($product, 5.5, 100.5, '2026-12-01', $this->whA1);
        $this->receivePurchase($product, 4.0, 120.0, '2026-12-02', $this->whA2);

        // Purchase return of 1.5 units from P1 in WH1 => 4.0 @ 100.50 remaining
        app(PurchaseReturnRepository::class)->storePurchaseReturn([
            'purchase_id' => $p1->id,
            'supplier_id' => $this->supplierA->id,
            'warehouse_id' => $this->whA1->id,
            'date' => '2026-12-03',
            'tax_rate' => 0,
            'discount' => 0,
            'shipping' => 0,
            'status' => PurchaseReturn::COMPLETED,
            'payment_status' => PurchaseReturn::PAID,
            'purchase_return_items' => [[
                'product_id' => $product->id,
                'product_cost' => 100.5,
                'tax_type' => PurchaseReturn::EXCLUSIVE,
                'tax_value' => 0,
                'discount_type' => PurchaseReturn::FIXED,
                'discount_value' => 0,
                'purchase_unit' => $this->unitA->id,
                'quantity' => 1.5,
            ]],
        ]);

        // Subtraction adjustment of 1.0 unit (shrinkage) in WH1 => 3.0 @ 100.50 remaining in WH1
        $adj = app(AdjustmentRepository::class)->storeAdjustment([
            'warehouse_id' => $this->whA1->id,
            'date' => '2026-12-04',
            'adjustment_items' => [[
                'product_id' => $product->id,
                'method_type' => AdjustmentItem::METHOD_SUBTRACTION,
                'quantity' => 1.0,
            ]],
        ]);

        $wh1Remaining = (float) InventoryCostLayer::withoutGlobalScope('tenant')
            ->where('warehouse_id', $this->whA1->id)
            ->where('product_id', $product->id)
            ->sum('quantity_remaining');
        $this->assertEquals(3.0, $wh1Remaining);

        // Destructive DELETE on posted adjustment is blocked (422); reversing restores 1.0 layer back to 4.0 in WH1 cleanly
        $this->deleteJson("/api/adjustments/{$adj->id}")
            ->assertStatus(422)
            ->assertJsonPath('data.recommended_action', 'reverse');
        $this->postJson("/api/lifecycle/adjustment/{$adj->id}/reverse", [
            'reason' => 'Reverting test subtraction adjustment',
        ])->assertStatus(200);
        $this->assertDatabaseHas('adjustments', [
            'id' => $adj->id,
            'lifecycle_state' => 'reversed',
        ]);
        $wh1AfterDelete = (float) InventoryCostLayer::withoutGlobalScope('tenant')
            ->where('warehouse_id', $this->whA1->id)
            ->where('product_id', $product->id)
            ->sum('quantity_remaining');
        $this->assertEquals(4.0, $wh1AfterDelete);

        // Sell 2.5 units from WH2 (@ 120.00 = 300 COGS) -> WH2 filter isolates WH2 only
        $this->makeSale($product, 2.5, 200.0, '2026-12-05', $this->whA2);

        $wh2Summary = $this->getJson("/api/all-sales-purchases-count?start_date=2026-12-01&end_date=2026-12-10&warehouse_id={$this->whA2->id}")
            ->assertStatus(200)
            ->json('data');
        $this->assertEquals(500.0, (float) $wh2Summary['all_sales_count']);
        $this->assertEquals(300.0, (float) $wh2Summary['all_product_cost']);
        $this->assertEquals(200.0, (float) $wh2Summary['all_gross_profit']);
    }

    /** @test */
    public function negative_profit_cache_invalidation_tenant_isolation_and_permissions_are_enforced(): void
    {
        Sanctum::actingAs($this->adminA);
        $product = $this->createProduct(0.0, 500.0);
        $this->receivePurchase($product, 10, 400.0, '2026-12-10');
        // Sell 1 @ 300 (below 400 cost) => Gross Loss = -100; Expense 50 => Net Loss = -150
        $this->makeSale($product, 1, 300.0, '2026-12-10', $this->whA1);
        app(ExpenseRepository::class)->storeExpense([
            'warehouse_id' => $this->whA1->id,
            'expense_category_id' => $this->expenseCategoryA->id,
            'user_id' => $this->adminA->id,
            'date' => '2026-12-10',
            'amount' => 50.0,
            'title' => 'Shipping Loss',
        ]);

        // Prime cache
        $first = $this->getJson('/api/all-sales-purchases-count?start_date=2026-12-10&end_date=2026-12-10')
            ->assertStatus(200)
            ->json('data');
        $this->assertEquals(-100.0, (float) $first['all_gross_profit']);
        $this->assertEquals(-150.0, (float) $first['all_net_profit']);

        // Record another profitable sale (2 @ 500 => +1000 rev, -800 cost => +200 gross profit -> Net Profit flips to +50!)
        $this->makeSale($product, 2, 500.0, '2026-12-10', $this->whA1);
        $afterSale = $this->getJson('/api/all-sales-purchases-count?start_date=2026-12-10&end_date=2026-12-10')
            ->assertStatus(200)
            ->json('data');
        $this->assertEquals(100.0, (float) $afterSale['all_gross_profit']);
        $this->assertEquals(50.0, (float) $afterSale['all_net_profit']);

        // Chart weekly/monthly grouping works cleanly
        $this->getJson('/api/dashboard-profitability-chart?start_date=2026-12-01&end_date=2026-12-31&group_by=weekly')
            ->assertStatus(200)
            ->assertJsonPath('data.group_by', 'weekly');
        $this->getJson('/api/dashboard-profitability-chart?start_date=2026-01-01&end_date=2026-12-31&group_by=monthly')
            ->assertStatus(200)
            ->assertJsonPath('data.group_by', 'monthly');

        // Malformed / inverted dates fail 422 cleanly without raw DB error
        $this->getJson('/api/dashboard-profitability-chart?start_date=2026-12-20&end_date=2026-12-10')
            ->assertStatus(422);

        // Cross-tenant warehouse access blocked (403)
        $this->getJson("/api/all-sales-purchases-count?start_date=2026-12-10&end_date=2026-12-10&warehouse_id={$this->whB1->id}")
            ->assertStatus(403);
        $this->getJson("/api/dashboard-profitability-chart?start_date=2026-12-10&end_date=2026-12-10&warehouse_id={$this->whB1->id}")
            ->assertStatus(403);

        // Cashier without manage_reports / cost access cannot fetch profitability chart (403) or dashboard profit keys
        Sanctum::actingAs($this->cashierA);
        $this->getJson('/api/dashboard-profitability-chart?start_date=2026-12-10&end_date=2026-12-10')
            ->assertStatus(403);
        $cashierDash = $this->getJson('/api/all-sales-purchases-count?start_date=2026-12-10&end_date=2026-12-10')
            ->assertStatus(200)
            ->json('data');
        $this->assertArrayNotHasKey('all_gross_profit', $cashierDash);
        $this->assertArrayNotHasKey('all_net_profit', $cashierDash);
    }
}
