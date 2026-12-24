<?php

namespace Tests\Feature\Lifecycle;

use App\Models\Adjustment;
use App\Models\AdjustmentItem;
use App\Models\BaseUnit;
use App\Models\Brand;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\InventoryCostLayer;
use App\Models\MainProduct;
use App\Models\ManageStock;
use App\Models\MultiTenant;
use App\Models\POSRegister;
use App\Models\PaymentMethod;
use App\Models\Plan;
use App\Models\PlanFeature;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalesPayment;
use App\Models\Store;
use App\Models\Subscription;
use App\Models\Supplier;
use App\Models\Transfer;
use App\Models\TransferItem;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\ProfitCalculationService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class TransactionReversalEngineTest extends TestCase
{
    private string $tenantId;
    private User $admin;
    private Warehouse $whA;
    private Warehouse $whB;
    private Product $product;
    private Customer $customer;
    private Supplier $supplier;
    private PaymentMethod $cashMethod;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createSqliteSchema();
        if (DB::getDriverName() !== 'sqlite') {
            DB::beginTransaction();
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->tenantId = 'tx-' . Str::lower(Str::random(6));
        DB::table('tenants')->insert(['id' => $this->tenantId, 'store_id' => 'st_' . $this->tenantId, 'created_at' => now(), 'updated_at' => now(), 'data' => '{}']);

        $adminRole = Role::findOrCreate(Role::ADMIN, 'web');
        $perms = [
            'manage_sale', 'delete_sales', 'void_sales', 'reverse_sales',
            'manage_purchase', 'delete_purchase', 'void_purchases', 'reverse_purchases',
            'manage_adjustments', 'delete_adjustments', 'manage_stock_adjustments',
            'manage_transfers', 'delete_transfers', 'reverse_inventory_transactions',
            'manage_expenses', 'delete_expenses', 'reverse_expenses', 'manage_reports', 'view_profit_loss_reports',
            'view_dashboard', 'manage_dashboard',
        ];
        foreach ($perms as $p) {
            Permission::findOrCreate($p, 'web');
        }
        $adminRole->syncPermissions($perms);

        $this->admin = User::create([
            'first_name' => 'Fin', 'last_name' => 'Admin', 'email' => 'fin-' . $this->tenantId . '@test.local',
            'password' => Hash::make('secret123'), 'tenant_id' => $this->tenantId, 'status' => 1, 'email_verified_at' => now(),
        ]);
        $this->admin->assignRole($adminRole);

        Store::create(['name' => 'Tx Store', 'tenant_id' => $this->tenantId, 'user_id' => $this->admin->id, 'status' => 1]);

        $planAttrs = ['name' => 'Enterprise', 'price' => 0, 'no_of_stores' => 5, 'status' => 1];
        if (Schema::hasColumn('plans', 'currency_id')) {
            $planAttrs['currency_id'] = \App\Models\Currency::first()?->id ?? 1;
        }
        $plan = Plan::create($planAttrs);
        PlanFeature::create(['plan_id' => $plan->id, 'inventory_management' => 1, 'pos_management' => 1, 'adjustments' => 1, 'reports' => 1]);
        Subscription::create([
            'user_id' => $this->admin->id, 'plan_id' => $plan->id, 'status' => Subscription::ACTIVE,
            'start_date' => now()->subDay(), 'end_date' => now()->addYear(),
        ]);

        $this->whA = Warehouse::create(['name' => 'WH A', 'tenant_id' => $this->tenantId, 'status' => 1]);
        $this->whB = Warehouse::create(['name' => 'WH B', 'tenant_id' => $this->tenantId, 'status' => 1]);
        $this->customer = Customer::create(['name' => 'Buyer One', 'tenant_id' => $this->tenantId]);
        $this->supplier = Supplier::create(['name' => 'Vendor One', 'tenant_id' => $this->tenantId]);
        $this->cashMethod = PaymentMethod::create(['name' => 'Cash', 'status' => 1, 'tenant_id' => $this->tenantId]);
        $base = BaseUnit::create(['name' => 'Piece', 'is_default' => 1, 'tenant_id' => $this->tenantId]);
        $unit = Unit::create(['name' => 'Pc', 'short_name' => 'pc', 'base_unit' => $base->id, 'tenant_id' => $this->tenantId]);
        $cat = ProductCategory::create(['name' => 'General', 'tenant_id' => $this->tenantId]);
        $brand = Brand::create(['name' => 'Generic', 'tenant_id' => $this->tenantId]);

        $mp = MainProduct::create(['name' => 'Widget', 'code' => 'WDG-1', 'product_unit' => $unit->id, 'product_type' => MainProduct::SINGLE_PRODUCT, 'tenant_id' => $this->tenantId]);
        $this->product = Product::create([
            'main_product_id' => $mp->id, 'name' => 'Widget', 'code' => 'WDG-1', 'product_category_id' => $cat->id, 'brand_id' => $brand->id,
            'product_price' => 100, 'product_cost' => 60,
            'product_unit' => $unit->id, 'sale_unit' => $unit->id, 'purchase_unit' => $unit->id, 'tenant_id' => $this->tenantId,
        ]);
        ManageStock::create(['warehouse_id' => $this->whA->id, 'product_id' => $this->product->id, 'quantity' => 10, 'tenant_id' => $this->tenantId]);

        $this->actingAs($this->admin);
    }

    protected function tearDown(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            DB::rollBack();
        }
        parent::tearDown();
    }

    public function test_purchase_reversal_blocks_when_fifo_layer_consumed_and_succeeds_when_unconsumed(): void
    {
        $unconsumed = Purchase::forceCreate([
            'date' => now()->toDateString(), 'supplier_id' => $this->supplier->id, 'warehouse_id' => $this->whA->id,
            'reference_code' => 'PU_1', 'grand_total' => 300, 'paid_amount' => 0, 'status' => Purchase::RECEIVED,
            'payment_status' => Purchase::UNPAID, 'tenant_id' => $this->tenantId,
        ]);
        $unconsumed->purchaseItems()->create(['product_id' => $this->product->id, 'quantity' => 5, 'product_cost' => 60, 'sub_total' => 300]);
        InventoryCostLayer::create([
            'tenant_id' => $this->tenantId, 'warehouse_id' => $this->whA->id, 'product_id' => $this->product->id,
            'source_type' => Purchase::class, 'source_id' => $unconsumed->id, 'unit_cost' => 60, 'quantity_initial' => 5, 'quantity_remaining' => 5, 'received_at' => now(),
        ]);

        // Consumed purchase must block reversal cleanly
        $consumed = Purchase::forceCreate([
            'date' => now()->toDateString(), 'supplier_id' => $this->supplier->id, 'warehouse_id' => $this->whA->id,
            'reference_code' => 'PU_2', 'grand_total' => 300, 'paid_amount' => 0, 'status' => Purchase::RECEIVED,
            'payment_status' => Purchase::UNPAID, 'tenant_id' => $this->tenantId,
        ]);
        $consumed->purchaseItems()->create(['product_id' => $this->product->id, 'quantity' => 5, 'product_cost' => 60, 'sub_total' => 300]);
        InventoryCostLayer::create([
            'tenant_id' => $this->tenantId, 'warehouse_id' => $this->whA->id, 'product_id' => $this->product->id,
            'source_type' => Purchase::class, 'source_id' => $consumed->id, 'unit_cost' => 60, 'quantity_initial' => 5, 'quantity_remaining' => 2, 'received_at' => now(),
        ]);

        $this->actingAs($this->admin)
            ->postJson('/api/lifecycle/purchase/' . $consumed->id . '/reverse', ['reason' => 'Wrong supplier'])
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        // Unconsumed purchase reverses stock 10 -> 5 & keeps row as reversed
        $this->actingAs($this->admin)
            ->postJson('/api/lifecycle/purchase/' . $unconsumed->id . '/reverse', ['reason' => 'Entered against wrong warehouse'])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('purchases', ['id' => $unconsumed->id, 'lifecycle_state' => 'reversed']);
        $this->assertEquals(5.0, (float) ManageStock::where('warehouse_id', $this->whA->id)->where('product_id', $this->product->id)->value('quantity'));
        $this->assertDatabaseHas('inventory_cost_layers', ['source_id' => $unconsumed->id, 'status' => 'reversed', 'quantity_remaining' => 0]);
    }

    public function test_sale_reversal_creates_compensating_payment_updates_profit_and_preserves_closed_register_snapshot(): void
    {
        $closedReg = POSRegister::create([
            'user_id' => $this->admin->id, 'tenant_id' => $this->tenantId,
            'cash_in_hand' => 100, 'total_sale' => 200, 'total_return' => 0, 'total_amount' => 200,
            'created_at' => now()->subHours(2), 'closed_at' => now()->subHour(),
        ]);

        $sale = Sale::forceCreate([
            'date' => now()->toDateString(), 'customer_id' => $this->customer->id, 'warehouse_id' => $this->whA->id,
            'reference_code' => 'SA_PNL_1', 'grand_total' => 200, 'paid_amount' => 200, 'status' => 1,
            'payment_status' => Sale::PAID, 'payment_type' => $this->cashMethod->id,
            'user_id' => $this->admin->id, 'tenant_id' => $this->tenantId, 'created_at' => now()->subMinutes(90),
        ]);
        $sale->saleItems()->create([
            'product_id' => $this->product->id, 'product_price' => 100, 'product_cost' => 60,
            'net_unit_price' => 100, 'quantity' => 2, 'sub_total' => 200, 'sale_unit' => $this->product->sale_unit,
        ]);
        SalesPayment::create([
            'sale_id' => $sale->id, 'reference' => 'SP-1', 'payment_date' => now()->toDateString(),
            'payment_type' => $this->cashMethod->id, 'amount' => 200, 'received_amount' => 200,
        ]);

        $cat = ExpenseCategory::create(['name' => 'Utilities', 'tenant_id' => $this->tenantId]);
        $expense = Expense::create([
            'date' => now()->toDateString(), 'warehouse_id' => $this->whA->id, 'expense_category_id' => $cat->id,
            'user_id' => $this->admin->id, 'title' => 'Water Bill', 'amount' => 30, 'tenant_id' => $this->tenantId,
        ]);

        $this->actingAs($this->admin);
        ProfitCalculationService::invalidateCacheForTenant($this->tenantId);
        $beforePnl = app(ProfitCalculationService::class)->getProfitLossSummary(now()->subDay()->toDateString(), now()->addDay()->toDateString());
        $this->assertEquals(200.0, $beforePnl['sales']);
        $this->assertEquals(30.0, $beforePnl['expenses']);
        $this->assertEquals(50.0, $beforePnl['net_profit']); // (200 - 120) - 30

        // Reverse sale
        $this->actingAs($this->admin)
            ->postJson('/api/lifecycle/sale/' . $sale->id . '/reverse', ['reason' => 'Duplicate POS checkout'])
            ->assertOk();

        // Compensating negative payment row posted while original payment row stays intact
        $this->assertDatabaseHas('sales_payments', ['sale_id' => $sale->id, 'amount' => 200, 'lifecycle_state' => 'reversed']);
        $this->assertDatabaseHas('sales_payments', ['sale_id' => $sale->id, 'amount' => -200, 'entry_type' => 'reversal']);
        $this->assertEquals(0.0, (float) SalesPayment::where('sale_id', $sale->id)->sum('amount'));

        // Reverse expense
        $this->actingAs($this->admin)
            ->postJson('/api/lifecycle/expense/' . $expense->id . '/reverse', ['reason' => 'Posted to wrong store'])
            ->assertOk();
        $this->assertDatabaseHas('expenses', ['id' => $expense->id, 'lifecycle_state' => 'reversed']);

        // Closed POS register snapshot stays immutable
        $this->assertDatabaseHas('pos_register', ['id' => $closedReg->id, 'total_sale' => 200, 'total_amount' => 200]);

        // P&L excludes reversed sale & reversed expense cleanly without double counting
        ProfitCalculationService::invalidateCacheForTenant($this->tenantId);
        $afterPnl = app(ProfitCalculationService::class)->getProfitLossSummary(now()->subDay()->toDateString(), now()->addDay()->toDateString());
        $this->assertEquals(0.0, $afterPnl['sales']);
        $this->assertEquals(0.0, $afterPnl['expenses']);
        $this->assertEquals(0.0, $afterPnl['net_profit']);
    }

    public function test_transfer_and_adjustment_reversal_respect_warehouse_stock_bounds(): void
    {
        ManageStock::create(['warehouse_id' => $this->whB->id, 'product_id' => $this->product->id, 'quantity' => 4, 'tenant_id' => $this->tenantId]);

        $transfer = Transfer::forceCreate([
            'date' => now()->toDateString(), 'from_warehouse_id' => $this->whA->id, 'to_warehouse_id' => $this->whB->id,
            'reference_code' => 'TR_1', 'status' => Transfer::COMPLETED, 'grand_total' => 240, 'tenant_id' => $this->tenantId,
        ]);
        $transfer->transferItems()->create([
            'product_id' => $this->product->id, 'quantity' => 4, 'net_unit_cost' => 60, 'sub_total' => 240,
        ]);
        \App\Models\StockMovement::create([
            'warehouse_id' => $this->whA->id, 'product_id' => $this->product->id, 'type' => 'transfer_out',
            'quantity_change' => -4, 'quantity_before' => 14, 'quantity_after' => 10, 'unit_cost' => 60,
            'reference_type' => Transfer::class, 'reference_id' => $transfer->id, 'tenant_id' => $this->tenantId,
        ]);
        \App\Models\StockMovement::create([
            'warehouse_id' => $this->whB->id, 'product_id' => $this->product->id, 'type' => 'transfer_in',
            'quantity_change' => 4, 'quantity_before' => 0, 'quantity_after' => 4, 'unit_cost' => 60,
            'reference_type' => Transfer::class, 'reference_id' => $transfer->id, 'tenant_id' => $this->tenantId,
        ]);

        // Reverses transfer cleanly: WH B 4 -> 0, WH A 10 -> 14
        $this->actingAs($this->admin)
            ->postJson('/api/lifecycle/transfer/' . $transfer->id . '/reverse', ['reason' => 'Misdirected transfer'])
            ->assertOk();

        $this->assertEquals(14.0, (float) ManageStock::where('warehouse_id', $this->whA->id)->value('quantity'));
        $this->assertEquals(0.0, (float) ManageStock::where('warehouse_id', $this->whB->id)->value('quantity'));
        $this->assertDatabaseHas('transfers', ['id' => $transfer->id, 'lifecycle_state' => 'reversed']);

        // Adjustment reversal
        $adj = Adjustment::forceCreate(['date' => now()->toDateString(), 'warehouse_id' => $this->whA->id, 'reference_code' => 'ADJ_1', 'tenant_id' => $this->tenantId]);
        $adj->adjustmentItems()->create(['product_id' => $this->product->id, 'quantity' => 4, 'method_type' => AdjustmentItem::METHOD_ADDITION]);

        $this->actingAs($this->admin)
            ->postJson('/api/lifecycle/adjustment/' . $adj->id . '/reverse', ['reason' => 'Count sheet recount'])
            ->assertOk();

        $this->assertEquals(10.0, (float) ManageStock::where('warehouse_id', $this->whA->id)->value('quantity'));
        $this->assertDatabaseHas('adjustments', ['id' => $adj->id, 'lifecycle_state' => 'reversed']);
    }

    public function test_duplicate_reversal_is_blocked_sales_payment_reverses_idempotently_and_reports_exclude_reversed(): void
    {
        $sale = Sale::forceCreate([
            'date' => now()->toDateString(), 'customer_id' => $this->customer->id, 'warehouse_id' => $this->whA->id,
            'reference_code' => 'SA_DUP_1', 'grand_total' => 200, 'paid_amount' => 200, 'status' => 1,
            'payment_status' => Sale::PAID, 'payment_type' => $this->cashMethod->id,
            'user_id' => $this->admin->id, 'tenant_id' => $this->tenantId,
        ]);
        $sale->saleItems()->create([
            'product_id' => $this->product->id, 'product_price' => 100, 'product_cost' => 60,
            'net_unit_price' => 100, 'quantity' => 2, 'sub_total' => 200, 'sale_unit' => $this->product->sale_unit,
        ]);
        $payment = SalesPayment::create([
            'sale_id' => $sale->id, 'reference' => 'SP-DUP-1', 'payment_date' => now()->toDateString(),
            'payment_type' => $this->cashMethod->id, 'amount' => 200, 'received_amount' => 200,
        ]);

        // Individual payment reversal creates compensating entry and resets Sale payment status to UNPAID
        $this->actingAs($this->admin)
            ->postJson('/api/lifecycle/sales_payment/' . $payment->id . '/reverse', ['reason' => 'Bounced transfer'])
            ->assertOk();

        $this->assertDatabaseHas('sales_payments', ['id' => $payment->id, 'lifecycle_state' => 'reversed']);
        $this->assertDatabaseHas('sales_payments', ['sale_id' => $sale->id, 'entry_type' => 'reversal', 'amount' => -200]);
        $this->assertDatabaseHas('sales', ['id' => $sale->id, 'paid_amount' => 0, 'payment_status' => Sale::UNPAID]);

        // Duplicate payment reversal is blocked
        $this->actingAs($this->admin)
            ->postJson('/api/lifecycle/sales_payment/' . $payment->id . '/reverse', ['reason' => 'Retry duplicate'])
            ->assertStatus(422);

        // Reverse sale once (10 -> 12), second reverse blocked (remains 12)
        $this->actingAs($this->admin)
            ->postJson('/api/lifecycle/sale/' . $sale->id . '/reverse', ['reason' => 'Full invoice reversal'])
            ->assertOk();
        $this->assertEquals(12.0, (float) ManageStock::where('warehouse_id', $this->whA->id)->value('quantity'));

        $this->actingAs($this->admin)
            ->postJson('/api/lifecycle/sale/' . $sale->id . '/reverse', ['reason' => 'Duplicate retry'])
            ->assertStatus(422);
        $this->assertEquals(12.0, (float) ManageStock::where('warehouse_id', $this->whA->id)->value('quantity'));

        // Recent sales & Best customers exclude reversed sales
        $recent = $this->actingAs($this->admin)->getJson('/api/recent-sales')->assertOk()->json('data');
        $this->assertCount(0, $recent);
    }

    private function createSqliteSchema(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            return;
        }

        $tables = [
            'lifecycle_approval_requests', 'lifecycle_audit_logs', 'pos_register', 'fifo_consumption_snapshots',
            'inventory_cost_layers', 'stock_movements', 'expenses', 'expense_categories',
            'transfer_items', 'transfers', 'adjustment_items', 'adjustments',
            'purchase_return_items', 'purchases_return', 'purchase_payment_allocations', 'purchase_payments',
            'purchase_items', 'purchases', 'sale_return_items', 'sales_return', 'sales_payments',
            'sale_items', 'sales', 'manage_stocks', 'products', 'main_products',
            'units', 'base_units', 'brands', 'product_categories', 'payment_methods', 'customers', 'suppliers', 'warehouses',
            'subscriptions', 'plan_features', 'plans', 'settings', 'sadmin_settings',
            'model_has_roles', 'model_has_permissions', 'role_has_permissions', 'roles', 'permissions', 'users', 'stores', 'tenants',
        ];
        foreach ($tables as $t) {
            Schema::dropIfExists($t);
        }

        Schema::create('tenants', function (Blueprint $t) { $t->string('id')->primary(); $t->unsignedBigInteger('store_id')->nullable(); $t->json('data')->nullable(); $t->timestamps(); });
        Schema::create('stores', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('tenant_id'); $t->unsignedBigInteger('user_id')->nullable(); $t->tinyInteger('status')->default(1); $t->timestamps(); });
        Schema::create('settings', function (Blueprint $t) { $t->id(); $t->string('key'); $t->text('value')->nullable(); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('sadmin_settings', function (Blueprint $t) { $t->id(); $t->string('key'); $t->text('value')->nullable(); $t->timestamps(); });
        Schema::create('plans', function (Blueprint $t) { $t->id(); $t->string('name'); $t->float('price')->default(0); $t->integer('no_of_stores')->default(5); $t->tinyInteger('status')->default(1); $t->timestamps(); });
        Schema::create('plan_features', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('plan_id'); $t->tinyInteger('inventory_management')->default(1); $t->tinyInteger('pos_management')->default(1); $t->tinyInteger('adjustments')->default(1); $t->tinyInteger('reports')->default(1); $t->timestamps(); });
        Schema::create('subscriptions', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('user_id'); $t->unsignedBigInteger('plan_id'); $t->tinyInteger('status')->default(1); $t->timestamp('start_date')->nullable(); $t->timestamp('end_date')->nullable(); $t->timestamps(); });
        Schema::create('users', function (Blueprint $t) { $t->id(); $t->string('first_name'); $t->string('last_name')->nullable(); $t->string('email')->unique(); $t->string('password'); $t->string('tenant_id')->nullable(); $t->tinyInteger('status')->default(1); $t->timestamp('email_verified_at')->nullable(); $t->timestamps(); });
        Schema::create('roles', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('guard_name')->default('web'); $t->string('display_name')->nullable(); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('permissions', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('guard_name')->default('web'); $t->string('display_name')->nullable(); $t->timestamps(); });
        Schema::create('role_has_permissions', function (Blueprint $t) { $t->unsignedBigInteger('permission_id'); $t->unsignedBigInteger('role_id'); });
        Schema::create('model_has_roles', function (Blueprint $t) { $t->unsignedBigInteger('role_id'); $t->string('model_type'); $t->unsignedBigInteger('model_id'); });
        Schema::create('model_has_permissions', function (Blueprint $t) { $t->unsignedBigInteger('permission_id'); $t->string('model_type'); $t->unsignedBigInteger('model_id'); });
        Schema::create('warehouses', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('tenant_id')->nullable(); $t->tinyInteger('status')->default(1); $t->timestamps(); });
        Schema::create('customers', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('suppliers', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('payment_methods', function (Blueprint $t) { $t->id(); $t->string('name'); $t->tinyInteger('status')->default(1); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('brands', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('product_categories', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('base_units', function (Blueprint $t) { $t->id(); $t->string('name'); $t->tinyInteger('is_default')->default(1); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('units', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('short_name')->default('pc'); $t->unsignedBigInteger('base_unit')->default(1); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('main_products', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('code'); $t->unsignedBigInteger('product_unit')->default(1); $t->tinyInteger('product_type')->default(1); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('products', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('main_product_id')->nullable(); $t->string('name'); $t->string('code'); $t->unsignedBigInteger('product_category_id')->nullable(); $t->unsignedBigInteger('brand_id')->nullable(); $t->float('product_price')->default(0); $t->float('product_cost')->default(0); $t->unsignedBigInteger('product_unit')->default(1); $t->unsignedBigInteger('sale_unit')->default(1); $t->unsignedBigInteger('purchase_unit')->default(1); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('manage_stocks', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('warehouse_id'); $t->unsignedBigInteger('product_id'); $t->float('quantity')->default(0); $t->tinyInteger('alert')->default(0); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('inventory_cost_layers', function (Blueprint $t) { $t->id(); $t->string('tenant_id')->nullable(); $t->unsignedBigInteger('warehouse_id'); $t->unsignedBigInteger('product_id'); $t->string('source_type'); $t->unsignedBigInteger('source_id'); $t->unsignedBigInteger('source_item_id')->nullable(); $t->float('unit_cost')->default(0); $t->float('quantity_initial')->default(0); $t->float('quantity_remaining')->default(0); $t->timestamp('received_at')->nullable(); $t->string('status')->default('active'); $t->timestamp('reversed_at')->nullable(); $t->timestamps(); });
        Schema::create('fifo_consumption_snapshots', function (Blueprint $t) { $t->id(); $t->string('consumer_type'); $t->unsignedBigInteger('consumer_id'); $t->unsignedBigInteger('consumer_item_id')->nullable(); $t->unsignedBigInteger('layer_id'); $t->float('quantity')->default(0); $t->float('unit_cost')->default(0); $t->timestamps(); });
        Schema::create('stock_movements', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('warehouse_id'); $t->unsignedBigInteger('product_id'); $t->string('type'); $t->float('quantity_change'); $t->float('quantity_before')->default(0); $t->float('quantity_after')->default(0); $t->float('unit_cost')->nullable(); $t->string('reference_type')->nullable(); $t->unsignedBigInteger('reference_id')->nullable(); $t->unsignedBigInteger('user_id')->nullable(); $t->string('note')->nullable(); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('sales', function (Blueprint $t) { $t->id(); $t->date('date'); $t->unsignedBigInteger('customer_id'); $t->unsignedBigInteger('warehouse_id'); $t->string('reference_code')->nullable(); $t->float('grand_total')->default(0); $t->float('paid_amount')->default(0); $t->tinyInteger('status')->default(1); $t->tinyInteger('payment_status')->default(1); $t->tinyInteger('payment_type')->nullable(); $t->unsignedBigInteger('user_id')->nullable(); $t->string('tenant_id')->nullable(); $t->string('lifecycle_state')->default('posted'); $t->timestamp('voided_at')->nullable(); $t->timestamp('reversed_at')->nullable(); $t->unsignedBigInteger('voided_by')->nullable(); $t->unsignedBigInteger('reversed_by')->nullable(); $t->string('lifecycle_reason')->nullable(); $t->unsignedBigInteger('reverses_id')->nullable(); $t->timestamps(); });
        Schema::create('sale_items', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('sale_id'); $t->unsignedBigInteger('product_id'); $t->float('product_price')->default(0); $t->float('product_cost')->nullable(); $t->float('net_unit_price')->default(0); $t->float('quantity')->default(0); $t->float('sub_total')->default(0); $t->unsignedBigInteger('sale_unit')->default(1); $t->timestamps(); });
        Schema::create('sales_payments', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('sale_id'); $t->string('reference')->nullable(); $t->date('payment_date')->nullable(); $t->tinyInteger('payment_type')->nullable(); $t->float('amount')->default(0); $t->float('received_amount')->default(0); $t->string('entry_type')->default('payment'); $t->unsignedBigInteger('reverses_payment_id')->nullable(); $t->string('lifecycle_state')->default('posted'); $t->timestamp('reversed_at')->nullable(); $t->unsignedBigInteger('reversed_by')->nullable(); $t->string('lifecycle_reason')->nullable(); $t->timestamps(); });
        Schema::create('sales_return', function (Blueprint $t) { $t->id(); $t->date('date'); $t->unsignedBigInteger('sale_id')->nullable(); $t->unsignedBigInteger('customer_id')->nullable(); $t->unsignedBigInteger('warehouse_id')->nullable(); $t->string('reference_code')->nullable(); $t->float('grand_total')->default(0); $t->tinyInteger('status')->default(1); $t->string('tenant_id')->nullable(); $t->string('lifecycle_state')->default('posted'); $t->timestamps(); });
        Schema::create('sale_return_items', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('sale_return_id'); $t->unsignedBigInteger('product_id'); $t->float('quantity')->default(0); $t->float('product_cost')->nullable(); $t->timestamps(); });
        Schema::create('purchases', function (Blueprint $t) { $t->id(); $t->date('date'); $t->unsignedBigInteger('supplier_id'); $t->unsignedBigInteger('warehouse_id'); $t->string('reference_code')->nullable(); $t->float('grand_total')->default(0); $t->float('paid_amount')->default(0); $t->tinyInteger('status')->default(1); $t->tinyInteger('payment_status')->default(2); $t->string('tenant_id')->nullable(); $t->string('lifecycle_state')->default('posted'); $t->timestamp('voided_at')->nullable(); $t->timestamp('reversed_at')->nullable(); $t->unsignedBigInteger('voided_by')->nullable(); $t->unsignedBigInteger('reversed_by')->nullable(); $t->string('lifecycle_reason')->nullable(); $t->unsignedBigInteger('reverses_id')->nullable(); $t->timestamps(); });
        Schema::create('purchase_items', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('purchase_id'); $t->unsignedBigInteger('product_id'); $t->float('quantity')->default(0); $t->float('product_cost')->default(0); $t->float('sub_total')->default(0); $t->timestamps(); });
        Schema::create('purchases_return', function (Blueprint $t) { $t->id(); $t->date('date'); $t->unsignedBigInteger('purchase_id')->nullable(); $t->unsignedBigInteger('supplier_id'); $t->unsignedBigInteger('warehouse_id'); $t->float('grand_total')->default(0); $t->tinyInteger('status')->default(1); $t->string('tenant_id')->nullable(); $t->string('lifecycle_state')->default('posted'); $t->timestamps(); });
        Schema::create('purchase_return_items', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('purchase_return_id'); $t->unsignedBigInteger('product_id'); $t->float('quantity')->default(0); $t->timestamps(); });
        Schema::create('purchase_payments', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('supplier_id')->nullable(); $t->unsignedBigInteger('purchase_return_id')->nullable(); $t->string('entry_type')->default('payment'); $t->string('status')->default('posted'); $t->float('amount')->default(0); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('purchase_payment_allocations', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('supplier_id')->nullable(); $t->unsignedBigInteger('purchase_id')->nullable(); $t->string('target_type')->nullable(); $t->string('status')->default('posted'); $t->string('allocation_type')->nullable(); $t->float('amount')->default(0); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('adjustments', function (Blueprint $t) { $t->id(); $t->date('date'); $t->unsignedBigInteger('warehouse_id'); $t->string('reference_code')->nullable(); $t->string('tenant_id')->nullable(); $t->string('lifecycle_state')->default('posted'); $t->timestamp('reversed_at')->nullable(); $t->unsignedBigInteger('reversed_by')->nullable(); $t->string('lifecycle_reason')->nullable(); $t->timestamps(); });
        Schema::create('adjustment_items', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('adjustment_id'); $t->unsignedBigInteger('product_id'); $t->float('quantity')->default(0); $t->tinyInteger('method_type')->default(1); $t->timestamps(); });
        Schema::create('transfers', function (Blueprint $t) { $t->id(); $t->date('date'); $t->unsignedBigInteger('from_warehouse_id'); $t->unsignedBigInteger('to_warehouse_id'); $t->string('reference_code')->nullable(); $t->tinyInteger('status')->default(1); $t->float('grand_total')->default(0); $t->string('tenant_id')->nullable(); $t->string('lifecycle_state')->default('posted'); $t->timestamp('voided_at')->nullable(); $t->timestamp('reversed_at')->nullable(); $t->unsignedBigInteger('voided_by')->nullable(); $t->unsignedBigInteger('reversed_by')->nullable(); $t->string('lifecycle_reason')->nullable(); $t->timestamps(); });
        Schema::create('transfer_items', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('transfer_id'); $t->unsignedBigInteger('product_id'); $t->float('quantity')->default(0); $t->float('net_unit_cost')->default(0); $t->float('sub_total')->default(0); $t->timestamps(); });
        Schema::create('expense_categories', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('tenant_id')->nullable(); $t->timestamps(); });
        Schema::create('expenses', function (Blueprint $t) { $t->id(); $t->date('date'); $t->unsignedBigInteger('warehouse_id'); $t->unsignedBigInteger('expense_category_id')->nullable(); $t->unsignedBigInteger('user_id')->nullable(); $t->string('title'); $t->float('amount')->default(0); $t->string('tenant_id')->nullable(); $t->string('lifecycle_state')->default('posted'); $t->timestamp('reversed_at')->nullable(); $t->unsignedBigInteger('reversed_by')->nullable(); $t->string('lifecycle_reason')->nullable(); $t->timestamps(); });
        Schema::create('pos_register', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('user_id'); $t->string('tenant_id')->nullable(); $t->float('cash_in_hand')->default(0); $t->float('total_sale')->default(0); $t->float('total_return')->default(0); $t->float('total_amount')->default(0); $t->timestamp('closed_at')->nullable(); $t->timestamps(); });
        Schema::create('lifecycle_audit_logs', function (Blueprint $t) { $t->id(); $t->string('tenant_id')->nullable(); $t->unsignedBigInteger('store_id')->nullable(); $t->unsignedBigInteger('actor_user_id')->nullable(); $t->string('actor_name')->nullable(); $t->string('actor_role')->nullable(); $t->string('entity_type'); $t->string('entity_id'); $t->string('entity_reference')->nullable(); $t->string('action'); $t->string('reason')->nullable(); $t->json('before_values')->nullable(); $t->json('after_values')->nullable(); $t->json('related_transaction_ids')->nullable(); $t->unsignedBigInteger('approval_request_id')->nullable(); $t->unsignedBigInteger('approved_by_user_id')->nullable(); $t->string('approved_by_role')->nullable(); $t->string('correlation_id')->nullable(); $t->string('ip_address')->nullable(); $t->string('user_agent')->nullable(); $t->timestamp('created_at')->nullable(); });
        Schema::create('lifecycle_approval_requests', function (Blueprint $t) { $t->id(); $t->string('tenant_id')->nullable(); $t->unsignedBigInteger('store_id')->nullable(); $t->string('entity_type'); $t->unsignedBigInteger('entity_id'); $t->string('entity_reference')->nullable(); $t->string('action'); $t->json('payload_json')->nullable(); $t->string('reason'); $t->string('target_state_hash')->nullable(); $t->string('status')->default('pending'); $t->unsignedBigInteger('requested_by'); $t->string('requested_role')->nullable(); $t->unsignedBigInteger('reviewed_by')->nullable(); $t->string('reviewed_role')->nullable(); $t->string('review_note')->nullable(); $t->timestamp('reviewed_at')->nullable(); $t->timestamp('expires_at')->nullable(); $t->timestamps(); });
    }
}
