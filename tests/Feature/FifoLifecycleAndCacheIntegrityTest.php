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
use App\Services\ProfitCalculationService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class FifoLifecycleAndCacheIntegrityTest extends TestCase
{
    use DatabaseTransactions;

    private string $token;
    private string $tenantA;
    private string $tenantB;
    private User $adminA;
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
        $this->tenantA = 'fifo_a_' . $this->token;
        $this->tenantB = 'fifo_b_' . $this->token;

        DB::table('tenants')->insert([
            ['id' => $this->tenantA, 'store_id' => 'sa_' . $this->token, 'created_at' => now(), 'updated_at' => now(), 'data' => '{}'],
            ['id' => $this->tenantB, 'store_id' => 'sb_' . $this->token, 'created_at' => now(), 'updated_at' => now(), 'data' => '{}'],
        ]);

        $adminRole = Role::withoutGlobalScopes()->where('name', Role::ADMIN)->firstOrFail();
        $perms = [
            'manage_reports', 'manage_dashboard', 'manage_sale', 'manage_pos_screen',
            'manage_purchase', 'manage_products', 'manage_sale_return',
            'manage_purchase_return', 'manage_transfers', 'manage_adjustments', 'manage_expenses',
        ];
        foreach ($perms as $p) {
            $perm = Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
            if (! $adminRole->hasPermissionTo($perm)) {
                $adminRole->givePermissionTo($perm);
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->adminA = $this->makeAdmin($this->tenantA, 'AdminA');
        $this->adminB = $this->makeAdmin($this->tenantB, 'AdminB');

        $this->whA1 = Warehouse::create(['name' => 'WH1 ' . $this->token, 'phone' => '111', 'country' => 'BD', 'city' => 'Dhaka', 'tenant_id' => $this->tenantA]);
        $this->whA2 = Warehouse::create(['name' => 'WH2 ' . $this->token, 'phone' => '222', 'country' => 'BD', 'city' => 'Chittagong', 'tenant_id' => $this->tenantA]);
        $this->whB1 = Warehouse::create(['name' => 'WHB ' . $this->token, 'phone' => '333', 'country' => 'BD', 'city' => 'Sylhet', 'tenant_id' => $this->tenantB]);

        $this->supplierA = Supplier::create(['name' => 'Sup ' . $this->token, 'email' => "sup.{$this->token}@test.local", 'phone' => '123', 'country' => 'BD', 'city' => 'Dhaka', 'address' => 'R1', 'tenant_id' => $this->tenantA]);
        $this->customerA = Customer::create(['name' => 'Cust ' . $this->token, 'email' => "cust.{$this->token}@test.local", 'phone' => '456', 'country' => 'BD', 'city' => 'Dhaka', 'address' => 'R2', 'tenant_id' => $this->tenantA]);
        $this->categoryA = ProductCategory::create(['name' => 'Cat ' . $this->token, 'tenant_id' => $this->tenantA]);
        $this->brandA = Brand::create(['name' => 'Br ' . $this->token, 'tenant_id' => $this->tenantA]);
        $this->unitA = Unit::create(['name' => 'Unit ' . $this->token, 'short_name' => 'pc', 'base_unit' => 1, 'tenant_id' => $this->tenantA]);
        $this->paymentMethodA = PaymentMethod::withoutGlobalScopes()->firstOrCreate(['name' => 'Cash', 'tenant_id' => $this->tenantA], ['status' => 1]);
        $this->expenseCategoryA = ExpenseCategory::create(['name' => 'Ops ' . $this->token, 'tenant_id' => $this->tenantA]);
    }

    private function makeAdmin(string $tenantId, string $name): User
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
        $store = Store::create(['name' => $name . ' Store', 'tenant_id' => $tenantId, 'user_id' => $user->id, 'status' => 1]);
        UserStore::create(['user_id' => $user->id, 'store_id' => $store->id]);

        $currency = Currency::first();
        $plan = Plan::create([
            'name' => 'Plan ' . $name . ' ' . $this->token, 'price' => 0, 'frequency' => Plan::MONTHLY,
            'currency_id' => $currency->id, 'no_of_stores' => 5, 'trial_days' => 0, 'assign_while_register' => 0,
            'reports' => 1, 'pos_management' => 1, 'inventory_management' => 1,
        ]);
        PlanFeature::create(['plan_id' => $plan->id, 'reports' => 1, 'pos_management' => 1, 'inventory_management' => 1, 'adjustments' => 1]);
        Subscription::create([
            'user_id' => $user->id, 'plan_id' => $plan->id, 'status' => Subscription::ACTIVE,
            'start_date' => Carbon::now()->subDay(), 'end_date' => Carbon::now()->addDays(30), 'payable_amount' => 0, 'plan_amount' => 0,
        ]);

        return $user;
    }

    private function makeProduct(float $cost = 0.0, float $price = 500.0): Product
    {
        $sku = 'FIFO-' . Str::upper(Str::random(6));
        $main = MainProduct::create(['name' => $sku, 'code' => $sku, 'product_unit' => $this->unitA->id, 'product_type' => MainProduct::SINGLE_PRODUCT, 'tenant_id' => $this->tenantA]);

        return Product::create([
            'tenant_id' => $this->tenantA, 'main_product_id' => $main->id, 'name' => $sku, 'code' => $sku, 'product_code' => $sku,
            'product_category_id' => $this->categoryA->id, 'brand_id' => $this->brandA->id, 'barcode_symbol' => Product::CODE128,
            'product_cost' => $cost, 'product_price' => $price, 'product_unit' => $this->unitA->id, 'sale_unit' => $this->unitA->id, 'purchase_unit' => $this->unitA->id,
        ]);
    }

    private function receivePurchase(Product $product, float $qty, float $unitCost, string $date, ?Warehouse $wh = null): Purchase
    {
        return app(PurchaseRepository::class)->storePurchase([
            'supplier_id' => $this->supplierA->id,
            'warehouse_id' => ($wh ?? $this->whA1)->id,
            'date' => $date,
            'tax_rate' => 0, 'discount' => 0, 'shipping' => 0,
            'status' => Purchase::RECEIVED, 'payment_status' => Purchase::PAID,
            'purchase_items' => [[
                'product_id' => $product->id, 'product_cost' => $unitCost,
                'tax_type' => Purchase::EXCLUSIVE, 'tax_value' => 0, 'discount_type' => Purchase::FIXED, 'discount_value' => 0,
                'purchase_unit' => $this->unitA->id, 'quantity' => $qty,
            ]],
        ]);
    }

    private function makeSale(Product $product, float $qty, float $price, string $date, ?Warehouse $wh = null): Sale
    {
        $total = round($qty * $price, 2);

        return app(SaleRepository::class)->storeSale([
            'customer_id' => $this->customerA->id,
            'warehouse_id' => ($wh ?? $this->whA1)->id,
            'date' => $date,
            'tax_rate' => 0, 'discount' => 0, 'shipping' => 0, 'grand_total' => $total,
            'status' => Sale::COMPLETED, 'payment_status' => Sale::PAID,
            'payment_details' => [['amount' => $total, 'date' => $date, 'payment_type' => ['value' => $this->paymentMethodA->id]]],
            'sale_items' => [[
                'product_id' => $product->id, 'product_price' => $price,
                'tax_type' => Sale::EXCLUSIVE, 'tax_value' => 0, 'discount_type' => Sale::FIXED, 'discount_value' => 0,
                'sale_unit' => $this->unitA->id, 'quantity' => $qty,
            ]],
        ]);
    }

    private function layerQty(Warehouse $wh, Product $product): float
    {
        return round((float) InventoryCostLayer::withoutGlobalScope('tenant')
            ->where('warehouse_id', $wh->id)
            ->where('product_id', $product->id)
            ->where('quantity_remaining', '>', 0)
            ->sum('quantity_remaining'), 6);
    }

    private function stockQty(Warehouse $wh, Product $product): float
    {
        return round((float) ManageStock::where('warehouse_id', $wh->id)->where('product_id', $product->id)->value('quantity'), 6);
    }

    /** @test */
    public function purchase_return_status_transitions_item_edits_and_deletion_synchronize_fifo_layers(): void
    {
        Sanctum::actingAs($this->adminA);
        $pA = $this->makeProduct(0.0, 300.0);
        $pB = $this->makeProduct(0.0, 400.0);

        $purchase = app(PurchaseRepository::class)->storePurchase([
            'supplier_id' => $this->supplierA->id,
            'warehouse_id' => $this->whA1->id,
            'date' => '2026-12-01',
            'tax_rate' => 0, 'discount' => 0, 'shipping' => 0,
            'status' => Purchase::RECEIVED, 'payment_status' => Purchase::PAID,
            'purchase_items' => [
                ['product_id' => $pA->id, 'product_cost' => 100.0, 'tax_type' => Purchase::EXCLUSIVE, 'tax_value' => 0, 'discount_type' => Purchase::FIXED, 'discount_value' => 0, 'purchase_unit' => $this->unitA->id, 'quantity' => 10.5],
                ['product_id' => $pB->id, 'product_cost' => 200.0, 'tax_type' => Purchase::EXCLUSIVE, 'tax_value' => 0, 'discount_type' => Purchase::FIXED, 'discount_value' => 0, 'purchase_unit' => $this->unitA->id, 'quantity' => 5.0],
            ],
        ]);

        // 1. Create PENDING purchase return for 2.5 units of pA => stock & FIFO layers unchanged
        $prRepo = app(PurchaseReturnRepository::class);
        $pr = $prRepo->storePurchaseReturn([
            'purchase_id' => $purchase->id, 'supplier_id' => $this->supplierA->id, 'warehouse_id' => $this->whA1->id,
            'date' => '2026-12-02', 'tax_rate' => 0, 'discount' => 0, 'shipping' => 0,
            'status' => PurchaseReturn::PENDING, 'payment_status' => PurchaseReturn::UNPAID,
            'purchase_return_items' => [[
                'product_id' => $pA->id, 'product_cost' => 100.0, 'tax_type' => PurchaseReturn::EXCLUSIVE, 'tax_value' => 0,
                'discount_type' => PurchaseReturn::FIXED, 'discount_value' => 0, 'purchase_unit' => $this->unitA->id, 'quantity' => 2.5,
            ]],
        ]);
        $this->assertEquals(10.5, $this->stockQty($this->whA1, $pA));
        $this->assertEquals(10.5, $this->layerQty($this->whA1, $pA));

        // 2. PENDING -> COMPLETED => consumes 2.5 from both ManageStock and FIFO layers
        $itemAId = $pr->purchaseReturnItems->first()->id;
        $pr = $prRepo->updatePurchaseReturn([
            'purchase_id' => $purchase->id, 'supplier_id' => $this->supplierA->id, 'warehouse_id' => $this->whA1->id,
            'date' => '2026-12-02', 'tax_rate' => 0, 'discount' => 0, 'shipping' => 0,
            'status' => PurchaseReturn::COMPLETED, 'payment_status' => PurchaseReturn::UNPAID,
            'purchase_return_items' => [[
                'purchase_return_item_id' => $itemAId, 'product_id' => $pA->id, 'product_cost' => 100.0,
                'tax_type' => PurchaseReturn::EXCLUSIVE, 'tax_value' => 0, 'discount_type' => PurchaseReturn::FIXED, 'discount_value' => 0,
                'purchase_unit' => $this->unitA->id, 'quantity' => 2.5,
            ]],
        ], $pr->id);
        $this->assertEquals(8.0, $this->stockQty($this->whA1, $pA));
        $this->assertEquals(8.0, $this->layerQty($this->whA1, $pA));

        // 3. Re-saving COMPLETED -> COMPLETED (duplicate/no-op) must NOT double-consume
        $pr = $prRepo->updatePurchaseReturn([
            'purchase_id' => $purchase->id, 'supplier_id' => $this->supplierA->id, 'warehouse_id' => $this->whA1->id,
            'date' => '2026-12-02', 'tax_rate' => 0, 'discount' => 0, 'shipping' => 0,
            'status' => PurchaseReturn::COMPLETED, 'payment_status' => PurchaseReturn::UNPAID,
            'purchase_return_items' => [[
                'purchase_return_item_id' => $itemAId, 'product_id' => $pA->id, 'product_cost' => 100.0,
                'tax_type' => PurchaseReturn::EXCLUSIVE, 'tax_value' => 0, 'discount_type' => PurchaseReturn::FIXED, 'discount_value' => 0,
                'purchase_unit' => $this->unitA->id, 'quantity' => 2.5,
            ]],
        ], $pr->id);
        $this->assertEquals(8.0, $this->layerQty($this->whA1, $pA));

        // 4. Edit COMPLETED: change pA 2.5 -> 4.0 and add pB 1.25
        $pr = $prRepo->updatePurchaseReturn([
            'purchase_id' => $purchase->id, 'supplier_id' => $this->supplierA->id, 'warehouse_id' => $this->whA1->id,
            'date' => '2026-12-02', 'tax_rate' => 0, 'discount' => 0, 'shipping' => 0,
            'status' => PurchaseReturn::COMPLETED, 'payment_status' => PurchaseReturn::UNPAID,
            'purchase_return_items' => [
                ['purchase_return_item_id' => $itemAId, 'product_id' => $pA->id, 'product_cost' => 100.0, 'tax_type' => PurchaseReturn::EXCLUSIVE, 'tax_value' => 0, 'discount_type' => PurchaseReturn::FIXED, 'discount_value' => 0, 'purchase_unit' => $this->unitA->id, 'quantity' => 4.0],
                ['product_id' => $pB->id, 'product_cost' => 200.0, 'tax_type' => PurchaseReturn::EXCLUSIVE, 'tax_value' => 0, 'discount_type' => PurchaseReturn::FIXED, 'discount_value' => 0, 'purchase_unit' => $this->unitA->id, 'quantity' => 1.25],
            ],
        ], $pr->id);
        $this->assertEquals(6.5, $this->stockQty($this->whA1, $pA));
        $this->assertEquals(6.5, $this->layerQty($this->whA1, $pA));
        $this->assertEquals(3.75, $this->stockQty($this->whA1, $pB));
        $this->assertEquals(3.75, $this->layerQty($this->whA1, $pB));

        // 5. Edit COMPLETED: reduce pA 4.0 -> 1.5 and remove pB
        $pr = $prRepo->updatePurchaseReturn([
            'purchase_id' => $purchase->id, 'supplier_id' => $this->supplierA->id, 'warehouse_id' => $this->whA1->id,
            'date' => '2026-12-02', 'tax_rate' => 0, 'discount' => 0, 'shipping' => 0,
            'status' => PurchaseReturn::COMPLETED, 'payment_status' => PurchaseReturn::UNPAID,
            'purchase_return_items' => [
                ['purchase_return_item_id' => $itemAId, 'product_id' => $pA->id, 'product_cost' => 100.0, 'tax_type' => PurchaseReturn::EXCLUSIVE, 'tax_value' => 0, 'discount_type' => PurchaseReturn::FIXED, 'discount_value' => 0, 'purchase_unit' => $this->unitA->id, 'quantity' => 1.5],
            ],
        ], $pr->id);
        $this->assertEquals(9.0, $this->stockQty($this->whA1, $pA));
        $this->assertEquals(9.0, $this->layerQty($this->whA1, $pA));
        $this->assertEquals(5.0, $this->stockQty($this->whA1, $pB));
        $this->assertEquals(5.0, $this->layerQty($this->whA1, $pB));

        // 6. COMPLETED -> PENDING => restores 1.5 back to pA layers
        $pr = $prRepo->updatePurchaseReturn([
            'purchase_id' => $purchase->id, 'supplier_id' => $this->supplierA->id, 'warehouse_id' => $this->whA1->id,
            'date' => '2026-12-02', 'tax_rate' => 0, 'discount' => 0, 'shipping' => 0,
            'status' => PurchaseReturn::PENDING, 'payment_status' => PurchaseReturn::UNPAID,
            'purchase_return_items' => [
                ['purchase_return_item_id' => $itemAId, 'product_id' => $pA->id, 'product_cost' => 100.0, 'tax_type' => PurchaseReturn::EXCLUSIVE, 'tax_value' => 0, 'discount_type' => PurchaseReturn::FIXED, 'discount_value' => 0, 'purchase_unit' => $this->unitA->id, 'quantity' => 1.5],
            ],
        ], $pr->id);
        $this->assertEquals(10.5, $this->stockQty($this->whA1, $pA));
        $this->assertEquals(10.5, $this->layerQty($this->whA1, $pA));

        // 7. Re-complete and DELETE via controller => restores full 10.5
        $prRepo->updatePurchaseReturn([
            'purchase_id' => $purchase->id, 'supplier_id' => $this->supplierA->id, 'warehouse_id' => $this->whA1->id,
            'date' => '2026-12-02', 'tax_rate' => 0, 'discount' => 0, 'shipping' => 0,
            'status' => PurchaseReturn::COMPLETED, 'payment_status' => PurchaseReturn::UNPAID,
            'purchase_return_items' => [
                ['purchase_return_item_id' => $itemAId, 'product_id' => $pA->id, 'product_cost' => 100.0, 'tax_type' => PurchaseReturn::EXCLUSIVE, 'tax_value' => 0, 'discount_type' => PurchaseReturn::FIXED, 'discount_value' => 0, 'purchase_unit' => $this->unitA->id, 'quantity' => 1.5],
            ],
        ], $pr->id);
        // Hard delete blocked (422); compensating lifecycle reversal restores full 10.5
        $this->deleteJson("/api/purchases-return/{$pr->id}")->assertStatus(422);
        $this->postJson("/api/lifecycle/purchase_return/{$pr->id}/reverse", ['reason' => 'Reverse return in FIFO test'])->assertStatus(200);
        $this->assertEquals(10.5, $this->stockQty($this->whA1, $pA));
        $this->assertEquals(10.5, $this->layerQty($this->whA1, $pA));
    }

    /** @test */
    public function sale_return_edits_and_removals_synchronize_fifo_layers_and_profit(): void
    {
        Sanctum::actingAs($this->adminA);
        $pA = $this->makeProduct(0.0, 200.0);
        $pB = $this->makeProduct(0.0, 300.0);
        $this->receivePurchase($pA, 10.0, 100.0, '2026-12-01');
        $this->receivePurchase($pB, 10.0, 150.0, '2026-12-01');

        $sale = app(SaleRepository::class)->storeSale([
            'customer_id' => $this->customerA->id, 'warehouse_id' => $this->whA1->id, 'date' => '2026-12-03',
            'tax_rate' => 0, 'discount' => 0, 'shipping' => 0, 'grand_total' => 2200.0,
            'status' => Sale::COMPLETED, 'payment_status' => Sale::PAID,
            'payment_details' => [['amount' => 2200.0, 'date' => '2026-12-03', 'payment_type' => ['value' => $this->paymentMethodA->id]]],
            'sale_items' => [
                ['product_id' => $pA->id, 'product_price' => 200.0, 'tax_type' => Sale::EXCLUSIVE, 'tax_value' => 0, 'discount_type' => Sale::FIXED, 'discount_value' => 0, 'sale_unit' => $this->unitA->id, 'quantity' => 5.0],
                ['product_id' => $pB->id, 'product_price' => 300.0, 'tax_type' => Sale::EXCLUSIVE, 'tax_value' => 0, 'discount_type' => Sale::FIXED, 'discount_value' => 0, 'sale_unit' => $this->unitA->id, 'quantity' => 4.0],
            ],
        ]);
        $this->assertEquals(5.0, $this->layerQty($this->whA1, $pA));
        $this->assertEquals(6.0, $this->layerQty($this->whA1, $pB));

        // Return 2.0 of pA and 1.0 of pB (RECEIVED)
        $srRepo = app(SaleReturnRepository::class);
        $sr = $srRepo->storeSaleReturn([
            'sale_id' => $sale->id, 'customer_id' => $this->customerA->id, 'warehouse_id' => $this->whA1->id,
            'date' => '2026-12-04', 'tax_rate' => 0, 'discount' => 0, 'shipping' => 0,
            'status' => SaleReturn::RECEIVED, 'payment_status' => SaleReturn::PAID,
            'sale_return_items' => [
                ['product_id' => $pA->id, 'product_price' => 200.0, 'tax_type' => SaleReturn::EXCLUSIVE, 'tax_value' => 0, 'discount_type' => SaleReturn::FIXED, 'discount_value' => 0, 'sale_unit' => $this->unitA->id, 'quantity' => 2.0],
                ['product_id' => $pB->id, 'product_price' => 300.0, 'tax_type' => SaleReturn::EXCLUSIVE, 'tax_value' => 0, 'discount_type' => SaleReturn::FIXED, 'discount_value' => 0, 'sale_unit' => $this->unitA->id, 'quantity' => 1.0],
            ],
        ]);
        $this->assertEquals(7.0, $this->layerQty($this->whA1, $pA));
        $this->assertEquals(7.0, $this->layerQty($this->whA1, $pB));

        $itemAId = $sr->saleReturnItems->firstWhere('product_id', $pA->id)->id;

        // Edit: increase pA 2.0 -> 3.5 AND remove pB
        $sr = $srRepo->updateSaleReturn([
            'sale_id' => $sale->id, 'customer_id' => $this->customerA->id, 'warehouse_id' => $this->whA1->id,
            'date' => '2026-12-04', 'tax_rate' => 0, 'discount' => 0, 'shipping' => 0,
            'status' => SaleReturn::RECEIVED, 'payment_status' => SaleReturn::PAID,
            'sale_return_items' => [
                ['sale_return_item_id' => $itemAId, 'product_id' => $pA->id, 'product_price' => 200.0, 'tax_type' => SaleReturn::EXCLUSIVE, 'tax_value' => 0, 'discount_type' => SaleReturn::FIXED, 'discount_value' => 0, 'sale_unit' => $this->unitA->id, 'quantity' => 3.5],
            ],
        ], $sr->id, $sale);
        $this->assertEquals(8.5, $this->stockQty($this->whA1, $pA));
        $this->assertEquals(8.5, $this->layerQty($this->whA1, $pA));
        $this->assertEquals(6.0, $this->stockQty($this->whA1, $pB));
        $this->assertEquals(6.0, $this->layerQty($this->whA1, $pB));

        // Edit: decrease pA 3.5 -> 1.5
        $sr = $srRepo->updateSaleReturn([
            'sale_id' => $sale->id, 'customer_id' => $this->customerA->id, 'warehouse_id' => $this->whA1->id,
            'date' => '2026-12-04', 'tax_rate' => 0, 'discount' => 0, 'shipping' => 0,
            'status' => SaleReturn::RECEIVED, 'payment_status' => SaleReturn::PAID,
            'sale_return_items' => [
                ['sale_return_item_id' => $itemAId, 'product_id' => $pA->id, 'product_price' => 200.0, 'tax_type' => SaleReturn::EXCLUSIVE, 'tax_value' => 0, 'discount_type' => SaleReturn::FIXED, 'discount_value' => 0, 'sale_unit' => $this->unitA->id, 'quantity' => 1.5],
            ],
        ], $sr->id, $sale);
        $this->assertEquals(6.5, $this->stockQty($this->whA1, $pA));
        $this->assertEquals(6.5, $this->layerQty($this->whA1, $pA));

        // Verify P&L reflects exact net revenue & COGS:
        // Sold: 5*200 + 4*300 = 2200, COGS: 5*100 + 4*150 = 1100
        // Returned: 1.5*200 = 300, Returned COGS: 1.5*100 = 150
        // Net Sales = 1900, Net COGS = 950, GP = 950
        $pnl = $this->getJson('/api/profit-loss-report?start_date=2026-12-01&end_date=2026-12-05')
            ->assertStatus(200)
            ->json('data');
        $this->assertEquals(1900.0, (float) $pnl['Revenue']);
        $this->assertEquals(950.0, (float) $pnl['product_cost']);
        $this->assertEquals(950.0, (float) $pnl['gross_profit']);

        // Hard delete blocked (422); lifecycle reversal restores layers back to 5.0 and P&L GP back to 1100
        $this->deleteJson("/api/sales-return/{$sr->id}")->assertStatus(422);
        $this->postJson("/api/lifecycle/sale_return/{$sr->id}/reverse", ['reason' => 'Reverse sale return in FIFO test'])->assertStatus(200);
        $this->assertEquals(5.0, $this->layerQty($this->whA1, $pA));
        $pnlAfterDel = $this->getJson('/api/profit-loss-report?start_date=2026-12-01&end_date=2026-12-05')
            ->assertStatus(200)
            ->json('data');
        $this->assertEquals(2200.0, (float) $pnlAfterDel['Revenue']);
        $this->assertEquals(1100.0, (float) $pnlAfterDel['product_cost']);
    }

    /** @test */
    public function transfer_preserves_exact_fifo_batch_costs_across_send_complete_cancel_and_delete(): void
    {
        Sanctum::actingAs($this->adminA);
        $product = $this->makeProduct(0.0, 400.0);

        // Two distinct batches in WH1: 4.0 @ 100.00, then 6.0 @ 150.00
        $this->receivePurchase($product, 4.0, 100.0, '2026-12-01', $this->whA1);
        $this->receivePurchase($product, 6.0, 150.0, '2026-12-02', $this->whA1);

        // Create SENT transfer of 6.0 units (4 @ 100 + 2 @ 150 = 700 total)
        $trRepo = app(TransferRepository::class);
        $tr = $trRepo->storeTransfer([
            'from_warehouse_id' => $this->whA1->id, 'to_warehouse_id' => $this->whA2->id, 'date' => '2026-12-03',
            'status' => Transfer::SENT, 'tax_rate' => 0, 'discount' => 0, 'shipping' => 0,
            'transfer_items' => [[
                'product_id' => $product->id, 'product_price' => 100.0, 'tax_type' => Transfer::EXCLUSIVE, 'tax_value' => 0,
                'discount_type' => Transfer::FIXED, 'discount_value' => 0, 'quantity' => 6.0,
            ]],
        ]);

        // Deliberately tamper global catalog cost to verify transfer completion/cancellation NEVER uses it
        $product->update(['product_cost' => 999.0]);

        $trItemId = $tr->transferItems->first()->id;
        // Complete SENT -> COMPLETED => WH2 must receive exact [4.0 @ 100.00, 2.0 @ 150.00]
        $tr = $trRepo->updateTransfer([
            'from_warehouse_id' => $this->whA1->id, 'to_warehouse_id' => $this->whA2->id, 'date' => '2026-12-03',
            'status' => Transfer::COMPLETED, 'tax_rate' => 0, 'discount' => 0, 'shipping' => 0,
            'transfer_items' => [[
                'transfer_item_id' => $trItemId, 'product_id' => $product->id, 'product_price' => 100.0, 'tax_type' => Transfer::EXCLUSIVE, 'tax_value' => 0,
                'discount_type' => Transfer::FIXED, 'discount_value' => 0, 'quantity' => 6.0,
            ]],
        ], $tr->id);

        $wh2Layers = InventoryCostLayer::withoutGlobalScope('tenant')
            ->where('warehouse_id', $this->whA2->id)
            ->where('product_id', $product->id)
            ->where('quantity_remaining', '>', 0)
            ->orderBy('id')
            ->get(['quantity_remaining', 'unit_cost'])
            ->map(fn ($l) => [(float) $l->quantity_remaining, (float) $l->unit_cost])
            ->values()
            ->all();
        $this->assertEquals([[4.0, 100.0], [2.0, 150.0]], $wh2Layers);

        // Cancel COMPLETED -> PENDING => WH2 goes to 0 and WH1 gets exact [4 @ 100, 2 @ 150] restored alongside remaining 4 @ 150
        $tr = $trRepo->updateTransfer([
            'from_warehouse_id' => $this->whA1->id, 'to_warehouse_id' => $this->whA2->id, 'date' => '2026-12-03',
            'status' => Transfer::PENDING, 'tax_rate' => 0, 'discount' => 0, 'shipping' => 0,
            'transfer_items' => [[
                'transfer_item_id' => $trItemId, 'product_id' => $product->id, 'product_price' => 100.0, 'tax_type' => Transfer::EXCLUSIVE, 'tax_value' => 0,
                'discount_type' => Transfer::FIXED, 'discount_value' => 0, 'quantity' => 6.0,
            ]],
        ], $tr->id);

        $this->assertEquals(0.0, $this->layerQty($this->whA2, $product));
        $wh1TotalVal = (float) InventoryCostLayer::withoutGlobalScope('tenant')
            ->where('warehouse_id', $this->whA1->id)
            ->where('product_id', $product->id)
            ->where('quantity_remaining', '>', 0)
            ->selectRaw('COALESCE(SUM(quantity_remaining * unit_cost), 0) as total_val')
            ->value('total_val');
        // Original value: 4*100 + 6*150 = 1,300.00 (never polluted by 999.00)
        $this->assertEquals(1300.0, round($wh1TotalVal, 2));

        // Re-complete 5.0 units (4 @ 100 + 1 @ 150 = 550) and sell 5.0 units in WH2 -> COGS must be 550.00!
        $trRepo->updateTransfer([
            'from_warehouse_id' => $this->whA1->id, 'to_warehouse_id' => $this->whA2->id, 'date' => '2026-12-03',
            'status' => Transfer::COMPLETED, 'tax_rate' => 0, 'discount' => 0, 'shipping' => 0,
            'transfer_items' => [[
                'transfer_item_id' => $trItemId, 'product_id' => $product->id, 'product_price' => 100.0, 'tax_type' => Transfer::EXCLUSIVE, 'tax_value' => 0,
                'discount_type' => Transfer::FIXED, 'discount_value' => 0, 'quantity' => 5.0,
            ]],
        ], $tr->id);
        $this->makeSale($product, 5.0, 400.0, '2026-12-04', $this->whA2);

        $wh2Pnl = $this->getJson("/api/profit-loss-report?start_date=2026-12-01&end_date=2026-12-05&warehouse_id={$this->whA2->id}")
            ->assertStatus(200)
            ->json('data');
        $this->assertEquals(2000.0, (float) $wh2Pnl['Revenue']);
        $this->assertEquals(550.0, (float) $wh2Pnl['product_cost']);
        $this->assertEquals(1450.0, (float) $wh2Pnl['gross_profit']);
    }

    /** @test */
    public function cache_invalidates_across_bulk_deletes_and_tenant_isolation_holds(): void
    {
        Sanctum::actingAs($this->adminA);
        $p1 = $this->makeProduct(0.0, 200.0);
        $p2 = $this->makeProduct(0.0, 300.0);
        $this->receivePurchase($p1, 10.0, 100.0, '2026-12-01');
        $this->receivePurchase($p2, 10.0, 150.0, '2026-12-01');

        $sale = app(SaleRepository::class)->storeSale([
            'customer_id' => $this->customerA->id, 'warehouse_id' => $this->whA1->id, 'date' => '2026-12-05',
            'tax_rate' => 0, 'discount' => 0, 'shipping' => 0, 'grand_total' => 500.0,
            'status' => Sale::COMPLETED, 'payment_status' => Sale::PAID,
            'payment_details' => [['amount' => 500.0, 'date' => '2026-12-05', 'payment_type' => ['value' => $this->paymentMethodA->id]]],
            'sale_items' => [
                ['product_id' => $p1->id, 'product_price' => 200.0, 'tax_type' => Sale::EXCLUSIVE, 'tax_value' => 0, 'discount_type' => Sale::FIXED, 'discount_value' => 0, 'sale_unit' => $this->unitA->id, 'quantity' => 1.0],
                ['product_id' => $p2->id, 'product_price' => 300.0, 'tax_type' => Sale::EXCLUSIVE, 'tax_value' => 0, 'discount_type' => Sale::FIXED, 'discount_value' => 0, 'sale_unit' => $this->unitA->id, 'quantity' => 1.0],
            ],
        ]);
        $sale->load('saleItems');
        $item1Id = $sale->saleItems->firstWhere('product_id', $p1->id)->id;

        // Prime cache
        $initial = $this->getJson('/api/all-sales-purchases-count?start_date=2026-12-01&end_date=2026-12-10')
            ->assertStatus(200)->json('data');
        $this->assertEquals(500.0, (float) $initial['all_sales_count']);
        $this->assertEquals(250.0, (float) $initial['all_product_cost']);

        $vBefore = ProfitCalculationService::getCacheVersion($this->tenantA);
        // Remove p2 via updateSale (triggers bulk whereIn delete on saleItems)
        app(SaleRepository::class)->updateSale([
            'customer_id' => $this->customerA->id, 'warehouse_id' => $this->whA1->id, 'date' => '2026-12-05',
            'tax_rate' => 0, 'discount' => 0, 'shipping' => 0, 'grand_total' => 200.0,
            'status' => Sale::COMPLETED, 'payment_status' => Sale::PAID,
            'payment_details' => [['id' => $sale->payments()->value('id'), 'amount' => 200.0, 'date' => '2026-12-05', 'payment_type' => ['value' => $this->paymentMethodA->id]]],
            'sale_items' => [
                ['sale_item_id' => $item1Id, 'product_id' => $p1->id, 'product_price' => 200.0, 'tax_type' => Sale::EXCLUSIVE, 'tax_value' => 0, 'discount_type' => Sale::FIXED, 'discount_value' => 0, 'sale_unit' => $this->unitA->id, 'quantity' => 1.0],
            ],
        ], $sale->id);

        $vAfter = ProfitCalculationService::getCacheVersion($this->tenantA);
        $this->assertGreaterThan($vBefore, $vAfter);

        $updated = $this->getJson('/api/all-sales-purchases-count?start_date=2026-12-01&end_date=2026-12-10')
            ->assertStatus(200)->json('data');
        $this->assertEquals(200.0, (float) $updated['all_sales_count']);
        $this->assertEquals(100.0, (float) $updated['all_product_cost']);

        // Add & delete expense -> updates Net Profit immediately
        $exp = app(ExpenseRepository::class)->storeExpense([
            'warehouse_id' => $this->whA1->id, 'expense_category_id' => $this->expenseCategoryA->id,
            'user_id' => $this->adminA->id, 'date' => '2026-12-06', 'amount' => 40.0, 'title' => 'Utilities',
        ]);
        $withExp = $this->getJson('/api/all-sales-purchases-count?start_date=2026-12-01&end_date=2026-12-10')
            ->assertStatus(200)->json('data');
        $this->assertEquals(60.0, (float) $withExp['all_net_profit']);

        $this->deleteJson("/api/expenses/{$exp->id}")->assertStatus(422);
        $this->postJson("/api/lifecycle/expense/{$exp->id}/reverse", ['reason' => 'Reverse expense for P&L test'])->assertStatus(200);
        $afterExpDel = $this->getJson('/api/all-sales-purchases-count?start_date=2026-12-01&end_date=2026-12-10')
            ->assertStatus(200)->json('data');
        $this->assertEquals(100.0, (float) $afterExpDel['all_net_profit']);

        // Tenant B cannot access Tenant A warehouse or see Tenant A metrics
        Sanctum::actingAs($this->adminB);
        $this->getJson("/api/profit-loss-report?start_date=2026-12-01&end_date=2026-12-10&warehouse_id={$this->whA1->id}")
            ->assertStatus(403);
        $tenantBDash = $this->getJson('/api/all-sales-purchases-count?start_date=2026-12-01&end_date=2026-12-10')
            ->assertStatus(200)->json('data');
        $this->assertEquals(0.0, (float) $tenantBDash['all_sales_count']);
    }

    /** @test */
    public function adjustment_subtraction_records_actual_fifo_cost_on_stock_movement(): void
    {
        Sanctum::actingAs($this->adminA);
        $product = $this->makeProduct(5.0);

        // Build two distinct FIFO cost layers in whA1: 5 @ $5.00 and 5 @ $10.00 (weighted avg = $7.50)
        $this->receivePurchase($product, 5.0, 5.0, '2026-12-01');
        $this->receivePurchase($product, 5.0, 10.0, '2026-12-02');
        $this->assertEqualsWithDelta(7.5, (float) $product->fresh()->product_cost, 0.001);

        // Subtract 3 units: must consume oldest $5.00 layer and record unit_cost = 5.00 (not 7.50 weighted avg)
        $adj1 = app(AdjustmentRepository::class)->storeAdjustment([
            'warehouse_id' => $this->whA1->id,
            'date' => '2026-12-03',
            'adjustment_items' => [
                ['product_id' => $product->id, 'method_type' => AdjustmentItem::METHOD_SUBTRACTION, 'quantity' => 3.0],
            ],
        ]);

        $mv1 = \App\Models\StockMovement::withoutGlobalScope('tenant')
            ->where('reference_type', Adjustment::class)
            ->where('reference_id', $adj1->id)
            ->where('product_id', $product->id)
            ->firstOrFail();

        $this->assertEqualsWithDelta(-3.0, (float) $mv1->quantity_change, 0.0001);
        $this->assertEqualsWithDelta(5.0, (float) $mv1->unit_cost, 0.0001);

        // Subtract 4 more units: spans remaining 2 @ $5.00 ($10) + 2 @ $10.00 ($20) = $30 / 4 = $7.50
        $adj2 = app(AdjustmentRepository::class)->storeAdjustment([
            'warehouse_id' => $this->whA1->id,
            'date' => '2026-12-04',
            'adjustment_items' => [
                ['product_id' => $product->id, 'method_type' => AdjustmentItem::METHOD_SUBTRACTION, 'quantity' => 4.0],
            ],
        ]);

        $mv2 = \App\Models\StockMovement::withoutGlobalScope('tenant')
            ->where('reference_type', Adjustment::class)
            ->where('reference_id', $adj2->id)
            ->where('product_id', $product->id)
            ->firstOrFail();

        $this->assertEqualsWithDelta(-4.0, (float) $mv2->quantity_change, 0.0001);
        $this->assertEqualsWithDelta(7.5, (float) $mv2->unit_cost, 0.0001);

        // Verify updateAdjustment adding a new subtraction item also records FIFO cost ($10.00)
        $product2 = $this->makeProduct(6.0);
        $this->receivePurchase($product2, 4.0, 6.0, '2026-12-01');
        $this->receivePurchase($product2, 4.0, 12.0, '2026-12-02');
        $item1Id = $adj2->adjustmentItems()->firstOrFail()->id;
        app(AdjustmentRepository::class)->updateAdjustment([
            'warehouse_id' => $this->whA1->id,
            'date' => '2026-12-04',
            'adjustment_items' => [
                ['adjustment_item_id' => $item1Id, 'product_id' => $product->id, 'method_type' => AdjustmentItem::METHOD_SUBTRACTION, 'quantity' => 4.0],
                ['product_id' => $product2->id, 'method_type' => AdjustmentItem::METHOD_SUBTRACTION, 'quantity' => 2.0],
            ],
        ], $adj2->id);

        $mvAdded = \App\Models\StockMovement::withoutGlobalScope('tenant')
            ->where('reference_type', Adjustment::class)
            ->where('reference_id', $adj2->id)
            ->where('product_id', $product2->id)
            ->firstOrFail();

        $this->assertEqualsWithDelta(-2.0, (float) $mvAdded->quantity_change, 0.0001);
        $this->assertEqualsWithDelta(6.0, (float) $mvAdded->unit_cost, 0.0001);

        $remainingFifoVal = (float) InventoryCostLayer::where('warehouse_id', $this->whA1->id)
            ->where('product_id', $product->id)
            ->selectRaw('COALESCE(SUM(quantity_remaining * unit_cost), 0) as val')
            ->value('val');
        $this->assertEqualsWithDelta(30.0, $remainingFifoVal, 0.01);
    }

    /** @test */
    public function adjustment_subtraction_edits_removals_and_deletions_preserve_exact_fifo_snapshots_and_valuation(): void
    {
        Sanctum::actingAs($this->adminA);
        $product = $this->makeProduct(5.0);

        // WH1: 5 @ $5.00 + 5 @ $10.00 = $75.00; WH2: 4 @ $20.00 = $80.00 (warehouse isolation check)
        $this->receivePurchase($product, 5.0, 5.0, '2026-12-01', $this->whA1);
        $this->receivePurchase($product, 5.0, 10.0, '2026-12-02', $this->whA1);
        $this->receivePurchase($product, 4.0, 20.0, '2026-12-02', $this->whA2);

        // Seed cached P&L summary before adjustment
        $profitSvc = app(ProfitCalculationService::class);
        $this->makeSale($product, 1.0, 20.0, '2026-12-03', $this->whA2);
        $profitSvc->getProfitLossSummary('2026-12-01', '2026-12-10');
        $cacheVer0 = ProfitCalculationService::getCacheVersion($this->tenantA);

        // Create subtraction -3 in WH1 => consumes 3 @ $5.00, remaining WH1 FIFO = 2 @ $5 + 5 @ $10 = $60.00
        $adj = app(AdjustmentRepository::class)->storeAdjustment([
            'warehouse_id' => $this->whA1->id,
            'date' => '2026-12-05',
            'adjustment_items' => [
                ['product_id' => $product->id, 'method_type' => AdjustmentItem::METHOD_SUBTRACTION, 'quantity' => 3.0],
            ],
        ]);
        $itemId = $adj->adjustmentItems()->firstOrFail()->id;
        $cacheVer1 = ProfitCalculationService::getCacheVersion($this->tenantA);
        $this->assertGreaterThan($cacheVer0, $cacheVer1);

        // Edit -3 -> -4 (increase subtraction): must consume extra 1 @ $5.00 -> WH1 FIFO = $55.00, movement unit_cost = 5.00
        app(AdjustmentRepository::class)->updateAdjustment([
            'warehouse_id' => $this->whA1->id,
            'date' => '2026-12-05',
            'adjustment_items' => [
                ['adjustment_item_id' => $itemId, 'product_id' => $product->id, 'method_type' => AdjustmentItem::METHOD_SUBTRACTION, 'quantity' => 4.0],
            ],
        ], $adj->id);

        $mvInc = \App\Models\StockMovement::withoutGlobalScope('tenant')
            ->where('reference_type', Adjustment::class)->where('reference_id', $adj->id)->orderByDesc('id')->firstOrFail();
        $this->assertEqualsWithDelta(-1.0, (float) $mvInc->quantity_change, 0.0001);
        $this->assertEqualsWithDelta(5.0, (float) $mvInc->unit_cost, 0.0001);
        $this->assertEqualsWithDelta(6.0, (float) ManageStock::whereWarehouseId($this->whA1->id)->whereProductId($product->id)->value('quantity'), 0.0001);
        $this->assertEqualsWithDelta(55.0, (float) InventoryCostLayer::where('warehouse_id', $this->whA1->id)->where('product_id', $product->id)->selectRaw('COALESCE(SUM(quantity_remaining * unit_cost), 0) as val')->value('val'), 0.01);

        // Edit -4 -> -1 (decrease subtraction): must LIFO restore 3 @ $5.00 -> WH1 FIFO = $70.00, movement unit_cost = 5.00
        app(AdjustmentRepository::class)->updateAdjustment([
            'warehouse_id' => $this->whA1->id,
            'date' => '2026-12-05',
            'adjustment_items' => [
                ['adjustment_item_id' => $itemId, 'product_id' => $product->id, 'method_type' => AdjustmentItem::METHOD_SUBTRACTION, 'quantity' => 1.0],
            ],
        ], $adj->id);

        $mvDec = \App\Models\StockMovement::withoutGlobalScope('tenant')
            ->where('reference_type', Adjustment::class)->where('reference_id', $adj->id)->orderByDesc('id')->firstOrFail();
        $this->assertEqualsWithDelta(3.0, (float) $mvDec->quantity_change, 0.0001);
        $this->assertEqualsWithDelta(5.0, (float) $mvDec->unit_cost, 0.0001);
        $this->assertEqualsWithDelta(9.0, (float) ManageStock::whereWarehouseId($this->whA1->id)->whereProductId($product->id)->value('quantity'), 0.0001);
        $this->assertEqualsWithDelta(70.0, (float) InventoryCostLayer::where('warehouse_id', $this->whA1->id)->where('product_id', $product->id)->selectRaw('COALESCE(SUM(quantity_remaining * unit_cost), 0) as val')->value('val'), 0.01);

        // Repeated identical update is idempotent (no new movements)
        $mvCountBefore = \App\Models\StockMovement::withoutGlobalScope('tenant')
            ->where('reference_type', Adjustment::class)->where('reference_id', $adj->id)->count();
        app(AdjustmentRepository::class)->updateAdjustment([
            'warehouse_id' => $this->whA1->id,
            'date' => '2026-12-05',
            'adjustment_items' => [
                ['adjustment_item_id' => $itemId, 'product_id' => $product->id, 'method_type' => AdjustmentItem::METHOD_SUBTRACTION, 'quantity' => 1.0],
            ],
        ], $adj->id);
        $this->assertEquals($mvCountBefore, \App\Models\StockMovement::withoutGlobalScope('tenant')
            ->where('reference_type', Adjustment::class)->where('reference_id', $adj->id)->count());

        // Insufficient-stock edit rolls back atomically (leaving 9 units & $70.00 intact)
        try {
            app(AdjustmentRepository::class)->updateAdjustment([
                'warehouse_id' => $this->whA1->id,
                'date' => '2026-12-05',
                'adjustment_items' => [
                    ['adjustment_item_id' => $itemId, 'product_id' => $product->id, 'method_type' => AdjustmentItem::METHOD_SUBTRACTION, 'quantity' => 15.0],
                ],
            ], $adj->id);
            $this->fail('Expected insufficient stock exception.');
        } catch (\Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException $e) {
            $this->assertStringContainsString('Quantity exceeds', $e->getMessage());
        }
        $this->assertEqualsWithDelta(9.0, (float) ManageStock::whereWarehouseId($this->whA1->id)->whereProductId($product->id)->value('quantity'), 0.0001);
        $this->assertEqualsWithDelta(70.0, (float) InventoryCostLayer::where('warehouse_id', $this->whA1->id)->where('product_id', $product->id)->selectRaw('COALESCE(SUM(quantity_remaining * unit_cost), 0) as val')->value('val'), 0.01);

        // Remove subtraction item & add sibling product => restores last 1 @ $5.00 cleanly back to $75.00
        $productB = $this->makeProduct(4.0);
        $this->receivePurchase($productB, 5.0, 4.0, '2026-12-01', $this->whA1);
        app(AdjustmentRepository::class)->updateAdjustment([
            'warehouse_id' => $this->whA1->id,
            'date' => '2026-12-05',
            'adjustment_items' => [
                ['product_id' => $productB->id, 'method_type' => AdjustmentItem::METHOD_SUBTRACTION, 'quantity' => 2.0],
            ],
        ], $adj->id);

        $this->assertEqualsWithDelta(10.0, (float) ManageStock::whereWarehouseId($this->whA1->id)->whereProductId($product->id)->value('quantity'), 0.0001);
        $this->assertEqualsWithDelta(75.0, (float) InventoryCostLayer::where('warehouse_id', $this->whA1->id)->where('product_id', $product->id)->selectRaw('COALESCE(SUM(quantity_remaining * unit_cost), 0) as val')->value('val'), 0.01);
        $this->assertEquals(0, InventoryCostLayer::where('source_type', 'adjustment_out_batch')->where('source_id', $adj->id)->where('product_id', $product->id)->count());

        // Hard delete blocked (422); lifecycle reversal restores productB back to 5 @ $4.00 ($20.00), clears snapshots, invalidates cache
        $verBeforeDel = ProfitCalculationService::getCacheVersion($this->tenantA);
        $this->deleteJson("/api/adjustments/{$adj->id}")->assertStatus(422);
        $this->postJson("/api/lifecycle/adjustment/{$adj->id}/reverse", ['reason' => 'Reverse adjustment in FIFO test'])->assertStatus(200);
        $this->assertGreaterThan($verBeforeDel, ProfitCalculationService::getCacheVersion($this->tenantA));
        $this->assertEqualsWithDelta(5.0, (float) ManageStock::whereWarehouseId($this->whA1->id)->whereProductId($productB->id)->value('quantity'), 0.0001);
        $this->assertEqualsWithDelta(20.0, (float) InventoryCostLayer::where('warehouse_id', $this->whA1->id)->where('product_id', $productB->id)->selectRaw('COALESCE(SUM(quantity_remaining * unit_cost), 0) as val')->value('val'), 0.01);
        $this->assertEquals(0, InventoryCostLayer::where('source_type', 'adjustment_out_batch')->where('source_id', $adj->id)->count());

        // Repeated reversal returns 422 without creating duplicate reversal movements
        $this->postJson("/api/lifecycle/adjustment/{$adj->id}/reverse", ['reason' => 'Duplicate retry'])->assertStatus(422);
        // WH2 remained isolated throughout
        $this->assertEqualsWithDelta(3.0, (float) ManageStock::whereWarehouseId($this->whA2->id)->whereProductId($product->id)->value('quantity'), 0.0001);
    }

    /** @test */
    public function adjustment_addition_deletion_blocks_consumed_batches_and_preserves_subsequent_purchases(): void
    {
        Sanctum::actingAs($this->adminA);

        // Case 1: Delete addition BEFORE sale while subsequent purchase exists -> removes ONLY adjustment layer, preserves purchase
        $pClean = $this->makeProduct(10.0);
        $adjClean = app(AdjustmentRepository::class)->storeAdjustment([
            'warehouse_id' => $this->whA1->id,
            'date' => '2026-12-01',
            'adjustment_items' => [
                ['product_id' => $pClean->id, 'method_type' => AdjustmentItem::METHOD_ADDITION, 'quantity' => 4.0],
            ],
        ]);
        $this->receivePurchase($pClean, 6.0, 8.0, '2026-12-03', $this->whA1);

        $this->deleteJson("/api/adjustments/{$adjClean->id}")->assertStatus(422);
        $this->postJson("/api/lifecycle/adjustment/{$adjClean->id}/reverse", ['reason' => 'Reverse unconsumed adjustment addition'])->assertStatus(200);
        $this->assertEqualsWithDelta(6.0, (float) ManageStock::whereWarehouseId($this->whA1->id)->whereProductId($pClean->id)->value('quantity'), 0.0001);
        $this->assertEqualsWithDelta(6.0, (float) InventoryCostLayer::where('warehouse_id', $this->whA1->id)->where('product_id', $pClean->id)->sum('quantity_remaining'), 0.0001);
        $this->assertEqualsWithDelta(48.0, (float) InventoryCostLayer::where('warehouse_id', $this->whA1->id)->where('product_id', $pClean->id)->selectRaw('COALESCE(SUM(quantity_remaining * unit_cost), 0) as val')->value('val'), 0.01);

        // Case 2: Delete addition AFTER partial sale (4 added, 2 sold, +6 @ $8 purchased) -> 422, nothing modified
        $pPartial = $this->makeProduct(5.0);
        $adjPartial = app(AdjustmentRepository::class)->storeAdjustment([
            'warehouse_id' => $this->whA1->id,
            'date' => '2026-12-01',
            'adjustment_items' => [
                ['product_id' => $pPartial->id, 'method_type' => AdjustmentItem::METHOD_ADDITION, 'quantity' => 4.0],
            ],
        ]);
        $this->makeSale($pPartial, 2.0, 12.0, '2026-12-02', $this->whA1);
        $this->receivePurchase($pPartial, 6.0, 8.0, '2026-12-03', $this->whA1);

        $this->deleteJson("/api/adjustments/{$adjPartial->id}")->assertStatus(422);
        $this->assertDatabaseHas('adjustments', ['id' => $adjPartial->id]);
        $this->assertEqualsWithDelta(8.0, (float) ManageStock::whereWarehouseId($this->whA1->id)->whereProductId($pPartial->id)->value('quantity'), 0.0001);
        $this->assertEqualsWithDelta(8.0, (float) InventoryCostLayer::where('warehouse_id', $this->whA1->id)->where('product_id', $pPartial->id)->sum('quantity_remaining'), 0.0001);
        $this->assertEqualsWithDelta(58.0, (float) InventoryCostLayer::where('warehouse_id', $this->whA1->id)->where('product_id', $pPartial->id)->selectRaw('COALESCE(SUM(quantity_remaining * unit_cost), 0) as val')->value('val'), 0.01);

        // Partial reduction on consumed addition (+4 -> +1 after 2 sold => reducing 3 > 2 remaining) -> rejected cleanly with 422
        $partialItemId = $adjPartial->adjustmentItems()->firstOrFail()->id;
        $this->putJson("/api/adjustments/{$adjPartial->id}", [
            'warehouse_id' => $this->whA1->id,
            'date' => '2026-12-01',
            'adjustment_items' => [
                ['adjustment_item_id' => $partialItemId, 'product_id' => $pPartial->id, 'method_type' => AdjustmentItem::METHOD_ADDITION, 'quantity' => 1.0],
            ],
        ])->assertStatus(422);
        $this->assertEqualsWithDelta(8.0, (float) ManageStock::whereWarehouseId($this->whA1->id)->whereProductId($pPartial->id)->value('quantity'), 0.0001);
        $this->assertEqualsWithDelta(8.0, (float) InventoryCostLayer::where('warehouse_id', $this->whA1->id)->where('product_id', $pPartial->id)->sum('quantity_remaining'), 0.0001);

        // Safe reduction on unconsumed portion (+4 -> +3 after 2 sold => reducing 1 <= 2 remaining) -> succeeds & preserves Purchase 6 @ $8
        $this->putJson("/api/adjustments/{$adjPartial->id}", [
            'warehouse_id' => $this->whA1->id,
            'date' => '2026-12-01',
            'adjustment_items' => [
                ['adjustment_item_id' => $partialItemId, 'product_id' => $pPartial->id, 'method_type' => AdjustmentItem::METHOD_ADDITION, 'quantity' => 3.0],
            ],
        ])->assertStatus(200);
        $this->assertEqualsWithDelta(7.0, (float) ManageStock::whereWarehouseId($this->whA1->id)->whereProductId($pPartial->id)->value('quantity'), 0.0001);
        $this->assertEqualsWithDelta(7.0, (float) InventoryCostLayer::where('warehouse_id', $this->whA1->id)->where('product_id', $pPartial->id)->sum('quantity_remaining'), 0.0001);
        $this->assertEqualsWithDelta(53.0, (float) InventoryCostLayer::where('warehouse_id', $this->whA1->id)->where('product_id', $pPartial->id)->selectRaw('COALESCE(SUM(quantity_remaining * unit_cost), 0) as val')->value('val'), 0.01);

        // Case 3 (S8B exact failure): Delete addition AFTER full sale (4 added, 4 sold, +6 @ $8 purchased) -> 422, ManageStock=6 == FIFO=6
        $pFull = $this->makeProduct(5.0);
        $adjFull = app(AdjustmentRepository::class)->storeAdjustment([
            'warehouse_id' => $this->whA1->id,
            'date' => '2026-12-01',
            'adjustment_items' => [
                ['product_id' => $pFull->id, 'method_type' => AdjustmentItem::METHOD_ADDITION, 'quantity' => 4.0],
            ],
        ]);
        $this->makeSale($pFull, 4.0, 12.0, '2026-12-02', $this->whA1);
        $this->receivePurchase($pFull, 6.0, 8.0, '2026-12-03', $this->whA1);

        $this->deleteJson("/api/adjustments/{$adjFull->id}")->assertStatus(422);
        $this->assertDatabaseHas('adjustments', ['id' => $adjFull->id]);
        $this->assertEqualsWithDelta(6.0, (float) ManageStock::whereWarehouseId($this->whA1->id)->whereProductId($pFull->id)->value('quantity'), 0.0001);
        $this->assertEqualsWithDelta(6.0, (float) InventoryCostLayer::where('warehouse_id', $this->whA1->id)->where('product_id', $pFull->id)->sum('quantity_remaining'), 0.0001);
        $this->assertEqualsWithDelta(48.0, (float) InventoryCostLayer::where('warehouse_id', $this->whA1->id)->where('product_id', $pFull->id)->selectRaw('COALESCE(SUM(quantity_remaining * unit_cost), 0) as val')->value('val'), 0.01);

        // Tenant isolation: Tenant B cannot delete Tenant A's adjustment
        Sanctum::actingAs($this->adminB);
        $this->deleteJson("/api/adjustments/{$adjFull->id}")->assertStatus(404);
    }
}
