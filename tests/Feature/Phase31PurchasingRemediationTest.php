<?php

namespace Tests\Feature;

use App\Models\BaseUnit;
use App\Models\Brand;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\InventoryCostLayer;
use App\Models\MainProduct;
use App\Models\ManageStock;
use App\Models\PaymentMethod;
use App\Models\Plan;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Purchase;
use App\Models\PurchaseReturn;
use App\Models\Role;
use App\Models\StockMovement;
use App\Models\Store;
use App\Models\Subscription;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\UserStore;
use App\Models\Warehouse;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role as SpatieRole;
use Tests\TestCase;

class Phase31PurchasingRemediationTest extends TestCase
{
    private string $token;
    private string $tenantAId;
    private string $tenantBId;

    private ?User $adminA = null;
    private ?User $adminB = null;
    private ?User $limitedA = null;
    private ?SpatieRole $limitedRole = null;
    private ?Store $storeA = null;
    private ?Store $storeB = null;
    private ?Plan $plan = null;
    private ?Warehouse $whA = null;
    private ?Warehouse $whB = null;
    private ?Supplier $supplierA = null;
    private ?Supplier $supplierB = null;
    private ?Customer $customerA = null;
    private ?PaymentMethod $pmA = null;
    private ?BaseUnit $baseUnitA = null;
    private ?Unit $unitA = null;
    private ?ProductCategory $catA = null;
    private ?Brand $brandA = null;
    private ?Product $productA = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->token = Str::lower(Str::random(8));
        $this->tenantAId = 'p31_tA_' . $this->token;
        $this->tenantBId = 'p31_tB_' . $this->token;

        DB::table('tenants')->insert([
            ['id' => $this->tenantAId, 'store_id' => "p31_sA_{$this->token}", 'created_at' => now(), 'updated_at' => now(), 'data' => '{}'],
            ['id' => $this->tenantBId, 'store_id' => "p31_sB_{$this->token}", 'created_at' => now(), 'updated_at' => now(), 'data' => '{}'],
        ]);

        $this->adminA = $this->makeUser("P31AdminA_{$this->token}", "p31.a.{$this->token}@stockmate.test", $this->tenantAId, Role::ADMIN);
        $this->adminB = $this->makeUser("P31AdminB_{$this->token}", "p31.b.{$this->token}@stockmate.test", $this->tenantBId, Role::ADMIN);

        $this->limitedRole = SpatieRole::create([
            'name' => 'p31_cashier_' . $this->token,
            'display_name' => 'P31 Limited',
            'guard_name' => 'web',
        ]);
        $this->limitedRole->syncPermissions(['manage_pos_screen']);
        $this->limitedA = $this->makeUser("P31LimA_{$this->token}", "p31.lim.{$this->token}@stockmate.test", $this->tenantAId, $this->limitedRole->name);

        $this->storeA = Store::create(['name' => "P31 Store A {$this->token}", 'tenant_id' => $this->tenantAId, 'user_id' => $this->adminA->id, 'status' => 1]);
        $this->storeB = Store::create(['name' => "P31 Store B {$this->token}", 'tenant_id' => $this->tenantBId, 'user_id' => $this->adminB->id, 'status' => 1]);
        UserStore::create(['user_id' => $this->adminA->id, 'store_id' => $this->storeA->id]);
        UserStore::create(['user_id' => $this->limitedA->id, 'store_id' => $this->storeA->id]);
        UserStore::create(['user_id' => $this->adminB->id, 'store_id' => $this->storeB->id]);

        $currency = Currency::where('code', 'USD')->first() ?: Currency::first();
        $this->plan = Plan::create([
            'name' => "P31 Plan {$this->token}",
            'price' => 0,
            'frequency' => Plan::MONTHLY,
            'currency_id' => $currency->id,
            'no_of_stores' => 5,
            'trial_days' => 0,
            'assign_while_register' => 0,
        ]);

        foreach ([$this->adminA, $this->adminB] as $owner) {
            Subscription::create([
                'user_id' => $owner->id,
                'plan_id' => $this->plan->id,
                'payment_type' => Subscription::TYPE_FREE,
                'plan_amount' => 0,
                'plan_frequency' => Plan::MONTHLY,
                'start_date' => Carbon::now()->subDay(),
                'end_date' => Carbon::now()->addYear(),
                'status' => Subscription::ACTIVE,
                'no_of_stores' => 5,
            ]);
        }

        $this->whA = $this->createWithoutTenantScope(Warehouse::class, [
            'tenant_id' => $this->tenantAId, 'name' => "P31WHA_{$this->token}",
            'phone' => '1111111111', 'country' => 'US', 'city' => 'NY', 'email' => "wha.{$this->token}@test.local",
        ]);
        $this->whB = $this->createWithoutTenantScope(Warehouse::class, [
            'tenant_id' => $this->tenantBId, 'name' => "P31WHB_{$this->token}",
            'phone' => '2222222222', 'country' => 'US', 'city' => 'LA', 'email' => "whb.{$this->token}@test.local",
        ]);
        $this->supplierA = $this->createWithoutTenantScope(Supplier::class, [
            'tenant_id' => $this->tenantAId, 'name' => "P31SupA_{$this->token}",
            'email' => "supa.{$this->token}@test.local", 'phone' => '3333333333', 'country' => 'US', 'city' => 'NY', 'address' => '1 A St',
        ]);
        $this->supplierB = $this->createWithoutTenantScope(Supplier::class, [
            'tenant_id' => $this->tenantBId, 'name' => "P31SupB_{$this->token}",
            'email' => "supb.{$this->token}@test.local", 'phone' => '4444444444', 'country' => 'US', 'city' => 'LA', 'address' => '2 B St',
        ]);
        $this->customerA = $this->createWithoutTenantScope(Customer::class, [
            'tenant_id' => $this->tenantAId, 'name' => "P31CustA_{$this->token}",
            'email' => "ca.{$this->token}@test.local", 'phone' => '5555555555', 'country' => 'US', 'city' => 'NY', 'address' => '3 A St',
        ]);
        $this->pmA = $this->createWithoutTenantScope(PaymentMethod::class, [
            'tenant_id' => $this->tenantAId, 'name' => 'Cash', 'status' => 1,
        ]);
        $this->baseUnitA = $this->createWithoutTenantScope(BaseUnit::class, [
            'tenant_id' => $this->tenantAId, 'name' => "Piece_{$this->token}", 'is_default' => 0,
        ]);
        $this->unitA = $this->createWithoutTenantScope(Unit::class, [
            'tenant_id' => $this->tenantAId, 'name' => "Piece_{$this->token}", 'short_name' => 'pc', 'base_unit' => $this->baseUnitA->id, 'is_default' => 0,
        ]);
        $this->catA = $this->createWithoutTenantScope(ProductCategory::class, [
            'tenant_id' => $this->tenantAId, 'name' => "Cat_{$this->token}",
        ]);
        $this->brandA = $this->createWithoutTenantScope(Brand::class, [
            'tenant_id' => $this->tenantAId, 'name' => "Brand_{$this->token}",
        ]);

        $mainA = $this->createWithoutTenantScope(MainProduct::class, [
            'tenant_id' => $this->tenantAId, 'name' => "Main_{$this->token}", 'code' => "P31M_{$this->token}",
            'product_unit' => (string) $this->baseUnitA->id, 'product_type' => MainProduct::SINGLE_PRODUCT,
        ]);
        $this->productA = $this->createWithoutTenantScope(Product::class, [
            'tenant_id' => $this->tenantAId, 'main_product_id' => $mainA->id,
            'name' => "Prod_{$this->token}", 'code' => "P31-{$this->token}", 'product_code' => "P31SK-{$this->token}",
            'product_category_id' => $this->catA->id, 'brand_id' => $this->brandA->id,
            'product_cost' => 10.00, 'product_price' => 25.00,
            'product_unit' => (string) $this->baseUnitA->id,
            'sale_unit' => (string) $this->unitA->id,
            'purchase_unit' => (string) $this->unitA->id,
            'barcode_symbol' => Product::CODE128, 'tax_type' => 1, 'order_tax' => 0,
        ]);
    }

    protected function tearDown(): void
    {
        $tenantIds = [$this->tenantAId, $this->tenantBId];
        $saleIds = DB::table('sales')->whereIn('tenant_id', $tenantIds)->pluck('id')->all();
        if (! empty($saleIds)) {
            DB::table('sales_payments')->whereIn('sale_id', $saleIds)->delete();
            DB::table('sale_items')->whereIn('sale_id', $saleIds)->delete();
            DB::table('sales')->whereIn('id', $saleIds)->delete();
        }
        DB::table('purchase_payment_allocations')->whereIn('tenant_id', $tenantIds)->whereNotNull('reverses_allocation_id')->delete();
        DB::table('purchase_payment_allocations')->whereIn('tenant_id', $tenantIds)->delete();
        DB::table('purchase_payments')->whereIn('tenant_id', $tenantIds)->whereNotNull('reverses_payment_id')->delete();
        DB::table('purchase_payments')->whereIn('tenant_id', $tenantIds)->delete();
        $prIds = DB::table('purchases_return')->whereIn('tenant_id', $tenantIds)->pluck('id')->all();
        if (! empty($prIds)) {
            DB::table('purchases_return_items')->whereIn('purchase_return_id', $prIds)->delete();
            DB::table('purchases_return')->whereIn('id', $prIds)->delete();
        }
        $pIds = DB::table('purchases')->whereIn('tenant_id', $tenantIds)->pluck('id')->all();
        if (! empty($pIds)) {
            DB::table('purchase_items')->whereIn('purchase_id', $pIds)->delete();
            DB::table('purchases')->whereIn('id', $pIds)->delete();
        }
        DB::table('inventory_cost_layers')->whereIn('tenant_id', $tenantIds)->delete();
        DB::table('stock_movements')->whereIn('tenant_id', $tenantIds)->delete();
        DB::table('manage_stocks')->whereIn('tenant_id', $tenantIds)->delete();
        DB::table('products')->whereIn('tenant_id', $tenantIds)->delete();
        DB::table('main_products')->whereIn('tenant_id', $tenantIds)->delete();
        DB::table('units')->whereIn('tenant_id', $tenantIds)->delete();
        DB::table('base_units')->whereIn('tenant_id', $tenantIds)->delete();
        DB::table('product_categories')->whereIn('tenant_id', $tenantIds)->delete();
        DB::table('brands')->whereIn('tenant_id', $tenantIds)->delete();
        DB::table('payment_methods')->whereIn('tenant_id', $tenantIds)->delete();
        DB::table('customers')->whereIn('tenant_id', $tenantIds)->delete();
        DB::table('suppliers')->whereIn('tenant_id', $tenantIds)->delete();
        DB::table('warehouses')->whereIn('tenant_id', $tenantIds)->delete();

        $userIds = array_filter([$this->adminA?->id, $this->adminB?->id, $this->limitedA?->id]);
        if (! empty($userIds)) {
            Subscription::whereIn('user_id', $userIds)->delete();
            UserStore::whereIn('user_id', $userIds)->delete();
            Store::whereIn('user_id', $userIds)->delete();
            DB::table('model_has_roles')->whereIn('model_id', $userIds)->delete();
            User::whereIn('id', $userIds)->forceDelete();
        }
        if ($this->limitedRole) {
            DB::table('role_has_permissions')->where('role_id', $this->limitedRole->id)->delete();
            $this->limitedRole->delete();
        }
        if ($this->plan) {
            $this->plan->delete();
        }
        DB::table('tenants')->whereIn('id', $tenantIds)->delete();

        parent::tearDown();
    }

    private function makeUser(string $name, string $email, string $tenantId, string $roleName): User
    {
        $user = User::withoutGlobalScope('tenant')->create([
            'first_name' => $name, 'last_name' => 'Test', 'email' => $email,
            'phone' => '92317' . random_int(1000000, 9999999),
            'password' => Hash::make('Password123!'), 'tenant_id' => $tenantId,
            'status' => 1, 'email_verified_at' => now(), 'language' => 'en',
        ]);
        $user->assignRole($roleName);
        return $user;
    }

    private function createWithoutTenantScope(string $modelClass, array $attributes)
    {
        return $modelClass::withoutEvents(function () use ($modelClass, $attributes) {
            $instance = new $modelClass();
            $instance->forceFill($attributes);
            $instance->save();
            return $instance;
        });
    }

    private function purchasePayload(float $qty = 2, float $cost = 10.0, array $overrides = []): array
    {
        return array_merge([
            'date' => Carbon::today()->toDateString(),
            'supplier_id' => $this->supplierA->id,
            'warehouse_id' => $this->whA->id,
            'tax_rate' => 0, 'tax_amount' => 0, 'discount' => 0, 'shipping' => 0,
            'grand_total' => $qty * $cost,
            'received_amount' => 0, 'paid_amount' => 0, 'partial_amount' => 0,
            'payment_type' => $this->pmA->id,
            'payment_status' => Purchase::UNPAID,
            'status' => Purchase::RECEIVED,
            'purchase_items' => [[
                'product_id' => $this->productA->id,
                'product_cost' => $cost, 'net_unit_cost' => $cost,
                'tax_type' => 1, 'tax_value' => 0, 'tax_amount' => 0,
                'discount_type' => 2, 'discount_value' => 0, 'discount_amount' => 0,
                'purchase_unit' => $this->unitA->id,
                'quantity' => $qty, 'sub_total' => $qty * $cost,
            ]],
        ], $overrides);
    }

    public function test_finding_1_purchase_overpayment_rejected_and_valid_payments_accepted(): void
    {
        Sanctum::actingAs($this->adminA);

        // 1. Overpayment ($999 on $20 purchase) must fail 422 and roll back atomically
        $over = $this->postJson('/api/purchases', $this->purchasePayload(2, 10.0, [
            'payment_status' => Purchase::PAID,
            'paid_amount' => 999.00,
            'received_amount' => 999.00,
        ]));
        $over->assertStatus(422);
        $this->assertEquals(0, Purchase::withoutGlobalScope('tenant')->where('tenant_id', $this->tenantAId)->count());
        $this->assertEquals(0, InventoryCostLayer::withoutGlobalScope('tenant')->where('tenant_id', $this->tenantAId)->count());

        // 2. partial_amount > grand_total rejected
        $this->postJson('/api/purchases', $this->purchasePayload(2, 10.0, [
            'payment_status' => Purchase::PARTIAL,
            'partial_amount' => 25.00,
        ]))->assertStatus(422);

        // 3. UNPAID with non-zero payment rejected
        $this->postJson('/api/purchases', $this->purchasePayload(2, 10.0, [
            'payment_status' => Purchase::UNPAID,
            'paid_amount' => 5.00,
        ]))->assertStatus(422);

        // 4. Exact zero payment UNPAID succeeds (201)
        $this->postJson('/api/purchases', $this->purchasePayload(1, 10.0, [
            'status' => Purchase::PENDING,
            'payment_status' => Purchase::UNPAID,
            'paid_amount' => 0,
        ]))->assertStatus(201);

        // 5. Exact payment PAID succeeds ($20) & partial payment succeeds ($8 on $20) then settles -> rejects overpayment on edit
        $exact = $this->postJson('/api/purchases', $this->purchasePayload(2, 10.0, [
            'payment_status' => Purchase::PAID,
            'paid_amount' => 20.00,
            'received_amount' => 20.00,
        ]))->assertStatus(201);

        $partialRes = $this->postJson('/api/purchases', $this->purchasePayload(2, 10.0, [
            'payment_status' => Purchase::PARTIAL,
            'partial_amount' => 8.00,
            'paid_amount' => 8.00,
            'received_amount' => 8.00,
        ]))->assertStatus(201);
        $purId = (int) $partialRes->json('data.id');
        $purItemId = (int) DB::table('purchase_items')->where('purchase_id', $purId)->value('id');

        $editPayload = $this->purchasePayload(2, 10.0, [
            'payment_status' => Purchase::PAID,
            'paid_amount' => 25.00,
            'received_amount' => 25.00,
        ]);
        $editPayload['purchase_items'][0]['purchase_item_id'] = $purItemId;
        $this->putJson("/api/purchases/{$purId}", $editPayload)->assertStatus(422);

        // Lowering grand total from $20 -> $10 without reducing $20 payment must reject
        $exactId = (int) $exact->json('data.id');
        $exactItemId = (int) DB::table('purchase_items')->where('purchase_id', $exactId)->value('id');
        $shrinkPayload = [
            'date' => Carbon::today()->toDateString(),
            'supplier_id' => $this->supplierA->id,
            'warehouse_id' => $this->whA->id,
            'tax_rate' => 0, 'discount' => 0, 'shipping' => 0,
            'payment_type' => $this->pmA->id, 'payment_status' => Purchase::PAID, 'status' => Purchase::RECEIVED,
            'purchase_items' => [[
                'purchase_item_id' => $exactItemId,
                'product_id' => $this->productA->id,
                'product_cost' => 10.0, 'net_unit_cost' => 10.0,
                'tax_type' => 1, 'tax_value' => 0, 'tax_amount' => 0,
                'discount_type' => 2, 'discount_value' => 0, 'discount_amount' => 0,
                'purchase_unit' => $this->unitA->id, 'quantity' => 1, 'sub_total' => 10.0,
            ]],
        ];
        $this->putJson("/api/purchases/{$exactId}", $shrinkPayload)->assertStatus(422);

        // Valid full settlement $20 -> 200
        $editPayload['paid_amount'] = 20.00;
        $editPayload['received_amount'] = 20.00;
        $editPayload['partial_amount'] = 20.00;
        $this->putJson("/api/purchases/{$purId}", $editPayload)->assertStatus(200);
        $this->assertEquals(20.0, (float) Purchase::withoutGlobalScope('tenant')->whereKey($purId)->value('paid_amount'));
    }

    public function test_finding_2_cross_tenant_supplier_report_endpoints_return_404_and_same_tenant_passes(): void
    {
        Sanctum::actingAs($this->adminA);

        $this->postJson('/api/purchases', $this->purchasePayload(3, 12.0, [
            'payment_status' => Purchase::PAID, 'paid_amount' => 36.0,
        ]))->assertStatus(201);

        // Foreign tenant B supplier must return 404 across all supplier report endpoints
        $this->getJson("/api/supplier-report-info/{$this->supplierB->id}")->assertStatus(404);
        $this->getJson("/api/supplier-purchases-report/{$this->supplierB->id}")->assertStatus(404);
        $this->getJson("/api/supplier-purchases-return-report/{$this->supplierB->id}")->assertStatus(404);
        $this->getJson("/api/supplier-pdf-download/{$this->supplierB->id}")->assertStatus(404);

        // Non-existent supplier returns 404
        $this->getJson('/api/supplier-report-info/99999999')->assertStatus(404);

        // Same-tenant supplier succeeds with exact values
        $info = $this->getJson("/api/supplier-report-info/{$this->supplierA->id}")->assertStatus(200);
        $this->assertEquals(1, (int) $info->json('data.purchases_count'));
        $this->assertEquals(36.0, (float) $info->json('data.purchases_total_amount'));
        $this->getJson("/api/supplier-purchases-report/{$this->supplierA->id}")->assertStatus(200);
        $this->getJson("/api/supplier-purchases-return-report/{$this->supplierA->id}")->assertStatus(200);

        // Unauthorized limited user without report permissions fails 403
        Sanctum::actingAs($this->limitedA);
        $this->getJson("/api/supplier-report-info/{$this->supplierA->id}")->assertStatus(403);
    }

    public function test_finding_3_purchase_return_movement_cost_matches_actual_fifo_layers(): void
    {
        Sanctum::actingAs($this->adminA);

        // Purchase #1: 5 @ $10.00
        $p1 = $this->postJson('/api/purchases', $this->purchasePayload(5, 10.0))->assertStatus(201);
        $p1Id = (int) $p1->json('data.id');

        // Sale consumes all 5 @ $10.00, depleting Purchase #1 layer completely
        $this->postJson('/api/sales', [
            'date' => Carbon::today()->toDateString(),
            'customer_id' => $this->customerA->id,
            'warehouse_id' => $this->whA->id,
            'tax_rate' => 0, 'tax_amount' => 0, 'discount' => 0, 'discount_type' => 2, 'discount_value' => 0, 'shipping' => 0,
            'grand_total' => 125.0, 'received_amount' => 125.0, 'paid_amount' => 125.0,
            'payment_status' => 1, 'payment_type' => $this->pmA->id, 'status' => 1,
            'payment_details' => [['payment_type' => ['value' => $this->pmA->id], 'amount' => 125.0]],
            'sale_items' => [[
                'product_id' => $this->productA->id, 'product_price' => 25.0, 'net_unit_price' => 25.0,
                'tax_type' => 1, 'tax_value' => 0, 'tax_amount' => 0,
                'discount_type' => 2, 'discount_value' => 0, 'discount_amount' => 0,
                'sale_unit' => $this->unitA->id, 'quantity' => 5, 'sub_total' => 125.0,
            ]],
        ])->assertStatus(201);

        // Purchase #2: 3 @ $14.00, then Purchase #3: 3 @ $18.00
        $this->postJson('/api/purchases', $this->purchasePayload(3, 14.0))->assertStatus(201);
        $this->postJson('/api/purchases', $this->purchasePayload(3, 18.0))->assertStatus(201);

        // Purchase Return linked to depleted Purchase #1 (qty 4, supplier credit = 4 * $10 = $40)
        // Must consume 3 @ $14 + 1 @ $18 -> FIFO cost = $60 -> weighted movement unit_cost = $15.00!
        $prRes = $this->postJson('/api/purchases-return', [
            'date' => Carbon::today()->toDateString(),
            'supplier_id' => $this->supplierA->id,
            'warehouse_id' => $this->whA->id,
            'purchase_id' => $p1Id,
            'tax_rate' => 0, 'discount' => 0, 'shipping' => 0,
            'grand_total' => 40.0, 'received_amount' => 0.0, 'paid_amount' => 0.0,
            'payment_status' => PurchaseReturn::UNPAID, 'payment_type' => $this->pmA->id, 'status' => PurchaseReturn::COMPLETED,
            'purchase_return_items' => [[
                'product_id' => $this->productA->id,
                'product_cost' => 10.0, 'net_unit_cost' => 10.0,
                'tax_type' => 1, 'tax_value' => 0, 'tax_amount' => 0,
                'discount_type' => 2, 'discount_value' => 0, 'discount_amount' => 0,
                'purchase_unit' => $this->unitA->id, 'quantity' => 4, 'sub_total' => 40.0,
            ]],
        ])->assertStatus(201);
        $prId = (int) $prRes->json('data.id');

        // Verify supplier refund accounting preserved ($40.00) while stock_movement recorded actual FIFO ($15.00)
        $this->assertEquals(40.0, (float) PurchaseReturn::withoutGlobalScope('tenant')->whereKey($prId)->value('grand_total'));
        $mvOut = StockMovement::withoutGlobalScope('tenant')
            ->where('reference_type', PurchaseReturn::class)->where('reference_id', $prId)->where('type', 'purchase_return')
            ->first();
        $this->assertNotNull($mvOut);
        $this->assertEquals(15.0, (float) $mvOut->unit_cost);
        $this->assertEquals(2.0, (float) ManageStock::withoutGlobalScope('tenant')->where('warehouse_id', $this->whA->id)->where('product_id', $this->productA->id)->value('quantity'));
        $this->assertEquals(2.0, (float) InventoryCostLayer::withoutGlobalScope('tenant')->where('tenant_id', $this->tenantAId)->sum('quantity_remaining'));
        $this->assertEquals(36.0, round((float) InventoryCostLayer::withoutGlobalScope('tenant')->where('tenant_id', $this->tenantAId)->selectRaw('SUM(quantity_remaining * unit_cost) as v')->value('v'), 2));

        // Edit PR qty 4 -> 2 (restores 1 @ $18 + 1 @ $14 = $16.00/unit!)
        $prItemId = (int) DB::table('purchases_return_items')->where('purchase_return_id', $prId)->value('id');
        $this->putJson("/api/purchases-return/{$prId}", [
            'date' => Carbon::today()->toDateString(),
            'supplier_id' => $this->supplierA->id,
            'warehouse_id' => $this->whA->id,
            'purchase_id' => $p1Id,
            'tax_rate' => 0, 'discount' => 0, 'shipping' => 0,
            'grand_total' => 20.0, 'received_amount' => 0.0, 'paid_amount' => 0.0,
            'payment_status' => PurchaseReturn::UNPAID, 'payment_type' => $this->pmA->id, 'status' => PurchaseReturn::COMPLETED,
            'purchase_return_items' => [[
                'purchase_return_item_id' => $prItemId,
                'product_id' => $this->productA->id,
                'product_cost' => 10.0, 'net_unit_cost' => 10.0,
                'tax_type' => 1, 'tax_value' => 0, 'tax_amount' => 0,
                'discount_type' => 2, 'discount_value' => 0, 'discount_amount' => 0,
                'purchase_unit' => $this->unitA->id, 'quantity' => 2, 'sub_total' => 20.0,
            ]],
        ])->assertStatus(200);

        $mvEditRev = StockMovement::withoutGlobalScope('tenant')
            ->where('reference_type', PurchaseReturn::class)->where('reference_id', $prId)->where('type', 'purchase_return_update_reversal')
            ->first();
        $this->assertNotNull($mvEditRev);
        $this->assertEquals(16.0, (float) $mvEditRev->unit_cost);

        // Delete remaining return (2 @ $14 restored = $14.00/unit)
        $this->deleteJson("/api/purchases-return/{$prId}")->assertStatus(200);
        $mvDelRev = StockMovement::withoutGlobalScope('tenant')
            ->where('reference_type', PurchaseReturn::class)->where('reference_id', $prId)->where('type', 'purchase_return_delete_reversal')
            ->first();
        $this->assertNotNull($mvDelRev);
        $this->assertEquals(14.0, (float) $mvDelRev->unit_cost);
        $this->assertEquals(6.0, (float) ManageStock::withoutGlobalScope('tenant')->where('warehouse_id', $this->whA->id)->where('product_id', $this->productA->id)->value('quantity'));
        $this->assertEquals(6.0, (float) InventoryCostLayer::withoutGlobalScope('tenant')->where('tenant_id', $this->tenantAId)->sum('quantity_remaining'));
        $this->assertEquals(96.0, round((float) InventoryCostLayer::withoutGlobalScope('tenant')->where('tenant_id', $this->tenantAId)->selectRaw('SUM(quantity_remaining * unit_cost) as v')->value('v'), 2));
    }

    public function test_finding_4_purchase_idempotency_replay_conflict_and_error_release(): void
    {
        Sanctum::actingAs($this->adminA);
        $key = 'pur_idem_' . $this->token;

        // 1. Overpayment failure (422) with idempotency key must release lock cleanly for corrected retry
        $badPayload = $this->purchasePayload(4, 10.0, ['payment_status' => Purchase::PAID, 'paid_amount' => 500.0]);
        $this->withHeaders(['Idempotency-Key' => $key])->postJson('/api/purchases', $badPayload)->assertStatus(422);

        $goodPayload = $this->purchasePayload(4, 10.0, ['payment_status' => Purchase::PAID, 'paid_amount' => 40.0]);
        $first = $this->withHeaders(['Idempotency-Key' => $key])->postJson('/api/purchases', $goodPayload);
        $first->assertStatus(201);
        $purchaseId = (int) $first->json('data.id');

        // 2. Exact replay returns 200 with X-Idempotency-Replayed header and ZERO duplicate DB writes
        $replay = $this->withHeaders(['Idempotency-Key' => $key])->postJson('/api/purchases', $goodPayload);
        $replay->assertStatus(200);
        $replay->assertHeader('X-Idempotency-Replayed', 'true');
        $this->assertEquals($purchaseId, (int) $replay->json('data.id'));
        $this->assertEquals(1, Purchase::withoutGlobalScope('tenant')->where('tenant_id', $this->tenantAId)->count());
        $this->assertEquals(4.0, (float) ManageStock::withoutGlobalScope('tenant')->where('warehouse_id', $this->whA->id)->where('product_id', $this->productA->id)->value('quantity'));
        $this->assertEquals(1, InventoryCostLayer::withoutGlobalScope('tenant')->where('tenant_id', $this->tenantAId)->count());

        // 3. Reusing key with conflicting payload returns 409 Conflict
        $conflictPayload = $this->purchasePayload(5, 10.0, ['payment_status' => Purchase::PAID, 'paid_amount' => 50.0]);
        $this->withHeaders(['Idempotency-Key' => $key])->postJson('/api/purchases', $conflictPayload)->assertStatus(409);
    }
}
