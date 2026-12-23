<?php

namespace Tests\Feature;

use App\Http\Controllers\API\ProductAPIController;
use App\Models\BaseUnit;
use App\Models\Brand;
use App\Models\Currency;
use App\Models\MainProduct;
use App\Models\PaymentMethod;
use App\Models\Plan;
use App\Models\PlanFeature;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\PurchasePayment;
use App\Models\PurchasePaymentAllocation;
use App\Models\PurchaseReturn;
use App\Models\Role;
use App\Models\Store;
use App\Models\Subscription;
use App\Models\Supplier;
use App\Models\SupplierLedgerExclusion;
use App\Models\Unit;
use App\Models\User;
use App\Models\UserStore;
use App\Models\Warehouse;
use App\Services\Product\VariableProductService;
use App\Services\SupplierLedger\SupplierLedgerService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role as SpatieRole;
use Tests\TestCase;

class Phase33SupplierLedgerTest extends TestCase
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
    private ?PaymentMethod $pmA = null;
    private ?BaseUnit $baseUnitA = null;
    private ?Unit $unitA = null;
    private ?ProductCategory $catA = null;
    private ?Brand $brandA = null;
    private ?Product $productA = null;
    private ?Product $productAUnused = null;
    private ?int $quarantinedNullPurchaseId = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->token = Str::lower(Str::random(8));
        $this->tenantAId = 'p33_tA_' . $this->token;
        $this->tenantBId = 'p33_tB_' . $this->token;

        DB::table('tenants')->insert([
            ['id' => $this->tenantAId, 'store_id' => "p33_sA_{$this->token}", 'created_at' => now(), 'updated_at' => now(), 'data' => '{}'],
            ['id' => $this->tenantBId, 'store_id' => "p33_sB_{$this->token}", 'created_at' => now(), 'updated_at' => now(), 'data' => '{}'],
        ]);

        $this->adminA = $this->makeUser("P33AdminA_{$this->token}", "p33.a.{$this->token}@stockmate.test", $this->tenantAId, Role::ADMIN);
        $this->adminB = $this->makeUser("P33AdminB_{$this->token}", "p33.b.{$this->token}@stockmate.test", $this->tenantBId, Role::ADMIN);

        $this->limitedRole = SpatieRole::create([
            'name' => 'p33_cashier_' . $this->token,
            'display_name' => 'P33 Limited',
            'guard_name' => 'web',
        ]);
        $this->limitedRole->syncPermissions(['manage_pos_screen']);
        $this->limitedA = $this->makeUser("P33LimA_{$this->token}", "p33.lim.{$this->token}@stockmate.test", $this->tenantAId, $this->limitedRole->name);

        $this->storeA = Store::create(['name' => "P33 Store A {$this->token}", 'tenant_id' => $this->tenantAId, 'user_id' => $this->adminA->id, 'status' => 1]);
        $this->storeB = Store::create(['name' => "P33 Store B {$this->token}", 'tenant_id' => $this->tenantBId, 'user_id' => $this->adminB->id, 'status' => 1]);
        UserStore::create(['user_id' => $this->adminA->id, 'store_id' => $this->storeA->id]);
        UserStore::create(['user_id' => $this->limitedA->id, 'store_id' => $this->storeA->id]);
        UserStore::create(['user_id' => $this->adminB->id, 'store_id' => $this->storeB->id]);

        $currency = Currency::where('code', 'USD')->first() ?: Currency::first();
        $this->plan = Plan::create([
            'name' => "P33 Plan {$this->token}",
            'price' => 0,
            'frequency' => Plan::MONTHLY,
            'currency_id' => $currency->id,
            'no_of_stores' => 5,
            'trial_days' => 0,
            'assign_while_register' => 0,
        ]);

        PlanFeature::create([
            'plan_id' => $this->plan->id,
            'inventory_management' => true,
            'pos_management' => true,
            'reports' => true,
            'adjustments' => true,
            'roles_permission' => true,
            'sms_support' => true,
            'emails_support' => true,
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
            'tenant_id' => $this->tenantAId, 'name' => "P33WHA_{$this->token}",
            'phone' => '1111111111', 'country' => 'US', 'city' => 'NY', 'email' => "wha.{$this->token}@test.local",
        ]);
        $this->whB = $this->createWithoutTenantScope(Warehouse::class, [
            'tenant_id' => $this->tenantBId, 'name' => "P33WHB_{$this->token}",
            'phone' => '2222222222', 'country' => 'US', 'city' => 'LA', 'email' => "whb.{$this->token}@test.local",
        ]);
        $this->supplierA = $this->createWithoutTenantScope(Supplier::class, [
            'tenant_id' => $this->tenantAId, 'name' => "P33SupA_{$this->token}",
            'email' => "supa.{$this->token}@test.local", 'phone' => '3333333333', 'country' => 'US', 'city' => 'NY', 'address' => '1 A St',
        ]);
        $this->supplierB = $this->createWithoutTenantScope(Supplier::class, [
            'tenant_id' => $this->tenantBId, 'name' => "P33SupB_{$this->token}",
            'email' => "supb.{$this->token}@test.local", 'phone' => '4444444444', 'country' => 'US', 'city' => 'LA', 'address' => '2 B St',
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
            'tenant_id' => $this->tenantAId, 'name' => "Main_{$this->token}", 'code' => "P33M_{$this->token}",
            'product_unit' => (string) $this->baseUnitA->id, 'product_type' => MainProduct::SINGLE_PRODUCT,
        ]);
        $this->productA = $this->createWithoutTenantScope(Product::class, [
            'tenant_id' => $this->tenantAId, 'main_product_id' => $mainA->id,
            'name' => "Prod_{$this->token}", 'code' => "P33-{$this->token}", 'product_code' => "P33SK-{$this->token}",
            'product_category_id' => $this->catA->id, 'brand_id' => $this->brandA->id,
            'product_cost' => 10.00, 'product_price' => 25.00,
            'product_unit' => (string) $this->baseUnitA->id,
            'sale_unit' => (string) $this->unitA->id,
            'purchase_unit' => (string) $this->unitA->id,
            'barcode_symbol' => Product::CODE128, 'tax_type' => 1, 'order_tax' => 0,
        ]);

        $mainUnused = $this->createWithoutTenantScope(MainProduct::class, [
            'tenant_id' => $this->tenantAId, 'name' => "UnusedMain_{$this->token}", 'code' => "P33UM_{$this->token}",
            'product_unit' => (string) $this->baseUnitA->id, 'product_type' => MainProduct::SINGLE_PRODUCT,
        ]);
        $this->productAUnused = $this->createWithoutTenantScope(Product::class, [
            'tenant_id' => $this->tenantAId, 'main_product_id' => $mainUnused->id,
            'name' => "UnusedProd_{$this->token}", 'code' => "P33U-{$this->token}", 'product_code' => "P33USK-{$this->token}",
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

        if ($this->quarantinedNullPurchaseId !== null) {
            DB::table('supplier_ledger_exclusions')
                ->where('record_table', 'purchases')
                ->where('record_id', $this->quarantinedNullPurchaseId)
                ->delete();
            DB::table('purchase_items')->where('purchase_id', $this->quarantinedNullPurchaseId)->delete();
            DB::table('purchases')->where('id', $this->quarantinedNullPurchaseId)->delete();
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
            PlanFeature::where('plan_id', $this->plan->id)->delete();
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

    private function purchasePayload(float $qty = 5, float $cost = 10.0, array $overrides = []): array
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

    public function test_opening_balance_multi_po_batch_payment_advance_application_and_reversals_reconcile_invariants(): void
    {
        Sanctum::actingAs($this->adminA);

        // 1. Set Opening Payable $300
        $this->putJson("/api/suppliers/{$this->supplierA->id}/opening-balance", [
            'opening_balance' => 300.00,
            'opening_balance_type' => Supplier::OPENING_PAYABLE,
            'opening_balance_date' => '2026-12-01',
            'opening_balance_notes' => 'Initial verified OB',
        ])->assertStatus(200);

        // 2. Create two UNPAID RECEIVED purchases: PO1=$100, PO2=$150
        $po1Res = $this->postJson('/api/purchases', $this->purchasePayload(10, 10.0))->assertStatus(201);
        $po2Res = $this->postJson('/api/purchases', $this->purchasePayload(15, 10.0))->assertStatus(201);
        $po1Id = (int) $po1Res->json('data.id');
        $po2Id = (int) $po2Res->json('data.id');

        // 3. Batch Cash Payment $400: allocate $100 to Opening Payable, $100 to PO1, $80 to PO2 -> $120 Advance Remainder!
        $payKey = 'batch-pay-' . $this->token;
        $payRes = $this->withHeaders(['Idempotency-Key' => $payKey])->postJson("/api/suppliers/{$this->supplierA->id}/payments", [
            'amount' => 400.00,
            'payment_date' => Carbon::today()->toDateString(),
            'payment_type' => $this->pmA->id,
            'notes' => 'Batch settlement + advance',
            'allocations' => [
                ['target_type' => 'opening_payable', 'amount' => 100.00],
                ['target_type' => 'purchase', 'purchase_id' => $po1Id, 'amount' => 100.00],
                ['target_type' => 'purchase', 'purchase_id' => $po2Id, 'amount' => 80.00],
            ],
        ])->assertStatus(201);
        $paymentId = (int) $payRes->json('data.payment.id');

        // Idempotent replay -> 200 + X-Idempotency-Replayed, 0 duplicate rows
        $replay = $this->withHeaders(['Idempotency-Key' => $payKey])->postJson("/api/suppliers/{$this->supplierA->id}/payments", [
            'amount' => 400.00,
            'payment_date' => Carbon::today()->toDateString(),
            'payment_type' => $this->pmA->id,
            'notes' => 'Batch settlement + advance',
            'allocations' => [
                ['target_type' => 'opening_payable', 'amount' => 100.00],
                ['target_type' => 'purchase', 'purchase_id' => $po1Id, 'amount' => 100.00],
                ['target_type' => 'purchase', 'purchase_id' => $po2Id, 'amount' => 80.00],
            ],
        ]);
        $replay->assertStatus(200);
        $this->assertSame('true', $replay->headers->get('X-Idempotency-Replayed'));

        // Conflicting payload reuse with same key -> 409
        $this->withHeaders(['Idempotency-Key' => $payKey])->postJson("/api/suppliers/{$this->supplierA->id}/payments", [
            'amount' => 410.00,
            'payment_date' => Carbon::today()->toDateString(),
            'payment_type' => $this->pmA->id,
            'allocations' => [],
        ])->assertStatus(409);

        // Verify OB safeguards: cannot lower payable below allocated $100 or flip type to advance
        $this->putJson("/api/suppliers/{$this->supplierA->id}/opening-balance", [
            'opening_balance' => 50.00,
            'opening_balance_type' => Supplier::OPENING_PAYABLE,
        ])->assertStatus(422);
        $this->putJson("/api/suppliers/{$this->supplierA->id}/opening-balance", [
            'opening_balance' => 300.00,
            'opening_balance_type' => Supplier::OPENING_ADVANCE,
        ])->assertStatus(422);

        // 4. Verify PO payment statuses & CreditAvail ($120 unallocated) + Statement Balance ($300 + $250 - $400 = $150)
        $this->assertEquals(100.00, (float) Purchase::withoutGlobalScope('tenant')->whereKey($po1Id)->value('paid_amount'));
        $this->assertEquals(Purchase::PAID, (int) Purchase::withoutGlobalScope('tenant')->whereKey($po1Id)->value('payment_status'));
        $this->assertEquals(80.00, (float) Purchase::withoutGlobalScope('tenant')->whereKey($po2Id)->value('paid_amount'));
        $this->assertEquals(Purchase::PARTIAL, (int) Purchase::withoutGlobalScope('tenant')->whereKey($po2Id)->value('payment_status'));

        $ledgerRes = $this->getJson("/api/suppliers/{$this->supplierA->id}/ledger")->assertStatus(200);
        $this->assertEquals(200.00, (float) $ledgerRes->json('data.summary.opening_payable_due'));
        $this->assertEquals(120.00, (float) $ledgerRes->json('data.summary.credit_available'));
        $this->assertEquals(150.00, (float) $ledgerRes->json('data.summary.statement_balance'));
        $this->assertEquals(0.0, (float) $ledgerRes->json('data.summary.reconciliation_delta'));

        // 5. Apply $70 of the unallocated cash advance onto PO2 ($80+$70=$150 PAID!)
        $applyKey = 'apply-pay-' . $this->token;
        $this->withHeaders(['Idempotency-Key' => $applyKey])->postJson("/api/suppliers/{$this->supplierA->id}/apply-credit", [
            'source_type' => PurchasePaymentAllocation::TYPE_PAYMENT,
            'payment_id' => $paymentId,
            'allocations' => [
                ['target_type' => 'purchase', 'purchase_id' => $po2Id, 'amount' => 70.00],
            ],
        ])->assertStatus(201);

        $this->assertEquals(Purchase::PAID, (int) Purchase::withoutGlobalScope('tenant')->whereKey($po2Id)->value('payment_status'));

        // 6. Reverse just the $70 allocation -> returns $70 back to CreditAvail & PO2 returns to PARTIAL ($80)
        $alloc70 = PurchasePaymentAllocation::withoutGlobalScopes()
            ->where('payment_id', $paymentId)
            ->where('purchase_id', $po2Id)
            ->where('amount', 70.00)
            ->firstOrFail();

        $revAllocKey = 'reva-' . $this->token;
        $this->withHeaders(['Idempotency-Key' => $revAllocKey])
            ->postJson("/api/purchase-payment-allocations/{$alloc70->id}/reverse", ['notes' => 'Re-allocate elsewhere'])
            ->assertStatus(200);

        $this->assertEquals(Purchase::PARTIAL, (int) Purchase::withoutGlobalScope('tenant')->whereKey($po2Id)->value('payment_status'));
        $this->assertEquals(80.00, (float) Purchase::withoutGlobalScope('tenant')->whereKey($po2Id)->value('paid_amount'));

        // 7. Reverse the entire $400 Cash Payment -> cascades to reverse remaining $100 OB, $100 PO1, $80 PO2 allocations!
        $revPayKey = 'revp-' . $this->token;
        $this->withHeaders(['Idempotency-Key' => $revPayKey])
            ->postJson("/api/purchase-payments/{$paymentId}/reverse", ['notes' => 'Bounced check'])
            ->assertStatus(200);

        $this->assertEquals(0.0, (float) Purchase::withoutGlobalScope('tenant')->whereKey($po1Id)->value('paid_amount'));
        $this->assertEquals(Purchase::UNPAID, (int) Purchase::withoutGlobalScope('tenant')->whereKey($po1Id)->value('payment_status'));
        $this->assertEquals(550.00, (float) $this->getJson("/api/suppliers/{$this->supplierA->id}/ledger")->json('data.summary.statement_balance'));

        // Verify ALL SQL Invariants 1-5B
        $violations = app(SupplierLedgerService::class)->verifyInvariants($this->tenantAId);
        $this->assertEmpty(array_filter($violations), 'Expected zero invariant violations: ' . json_encode($violations));
    }

    public function test_return_credit_excess_cash_refund_reversal_and_po_status_guards(): void
    {
        Sanctum::actingAs($this->adminA);

        // 1. Opening Advance $200 applied partially ($60) to PO1 ($100) -> PO1 due = $40
        $this->putJson("/api/suppliers/{$this->supplierA->id}/opening-balance", [
            'opening_balance' => 200.00,
            'opening_balance_type' => Supplier::OPENING_ADVANCE,
        ])->assertStatus(200);

        $po1Id = (int) $this->postJson('/api/purchases', $this->purchasePayload(10, 10.0))->assertStatus(201)->json('data.id');
        $po2Id = (int) $this->postJson('/api/purchases', $this->purchasePayload(10, 10.0))->assertStatus(201)->json('data.id');

        $this->postJson("/api/suppliers/{$this->supplierA->id}/apply-credit", [
            'source_type' => PurchasePaymentAllocation::TYPE_OPENING_ADVANCE,
            'allocations' => [['target_type' => 'purchase', 'purchase_id' => $po1Id, 'amount' => 60.00]],
        ])->assertStatus(201);

        // 2. COMPLETED + UNPAID PurchaseReturn $80 against PO1 ($40 due) -> auto-applies $40 to PO1 (PAID) and leaves $40 excess return_credit in pool!
        $prRes = $this->postJson('/api/purchases-return', [
            'date' => Carbon::today()->toDateString(),
            'supplier_id' => $this->supplierA->id,
            'warehouse_id' => $this->whA->id,
            'purchase_id' => $po1Id,
            'tax_rate' => 0, 'discount' => 0, 'shipping' => 0,
            'payment_status' => PurchaseReturn::UNPAID,
            'payment_type' => $this->pmA->id,
            'status' => PurchaseReturn::COMPLETED,
            'purchase_return_items' => [[
                'product_id' => $this->productA->id,
                'product_cost' => 10.0, 'net_unit_cost' => 10.0,
                'tax_type' => 1, 'tax_value' => 0, 'tax_amount' => 0,
                'discount_type' => 2, 'discount_value' => 0, 'discount_amount' => 0,
                'purchase_unit' => $this->unitA->id, 'quantity' => 8, 'sub_total' => 80.0,
            ]],
        ])->assertStatus(201);
        $prId = (int) $prRes->json('data.id');

        $this->assertEquals(Purchase::PAID, (int) Purchase::withoutGlobalScope('tenant')->whereKey($po1Id)->value('payment_status'));

        // Apply remaining $40 return_credit onto PO2!
        $this->postJson("/api/suppliers/{$this->supplierA->id}/apply-credit", [
            'source_type' => PurchasePaymentAllocation::TYPE_RETURN_CREDIT,
            'purchase_return_id' => $prId,
            'allocations' => [['target_type' => 'purchase', 'purchase_id' => $po2Id, 'amount' => 40.00]],
        ])->assertStatus(201);
        $this->assertEquals(0.0, (float) Purchase::withoutGlobalScope('tenant')->whereKey($po2Id)->value('paid_amount'));
        $this->assertEquals(Purchase::PARTIAL, (int) Purchase::withoutGlobalScope('tenant')->whereKey($po2Id)->value('payment_status'));
        $po2Summary = $this->getJson("/api/suppliers/{$this->supplierA->id}/ledger")->json("data.summary.purchase_breakdown.{$po2Id}");
        $this->assertEquals(40.00, (float) ($po2Summary['return_credit_amount'] ?? 0));
        $this->assertEquals(60.00, (float) ($po2Summary['due_amount'] ?? 0));

        // PO1 has return_credit & PurchaseReturn -> transitioning PO1 RECEIVED->PENDING must block 422!
        $po1ItemId = (int) DB::table('purchase_items')->where('purchase_id', $po1Id)->value('id');
        $openTransition = $this->purchasePayload(10, 10.0, ['status' => Purchase::PENDING]);
        $openTransition['purchase_items'][0]['purchase_item_id'] = $po1ItemId;
        $this->putJson("/api/purchases/{$po1Id}", $openTransition)->assertStatus(422);

        // Deleting PO1 or PO2 while posted allocations exist must block 422!
        $this->deleteJson("/api/purchases/{$po2Id}")->assertStatus(422);

        // Creating PO3 with cash deposit ($50) and flipping RECEIVED -> PENDING stays allowed with DepositHeldOnOpenOrders = $50!
        $po3Id = (int) $this->postJson('/api/purchases', $this->purchasePayload(5, 10.0, [
            'payment_status' => Purchase::PAID, 'paid_amount' => 50.00,
        ]))->assertStatus(201)->json('data.id');
        $po3ItemId = (int) DB::table('purchase_items')->where('purchase_id', $po3Id)->value('id');
        $po3Pending = $this->purchasePayload(5, 10.0, [
            'status' => Purchase::PENDING, 'payment_status' => Purchase::PAID, 'paid_amount' => 50.00,
        ]);
        $po3Pending['purchase_items'][0]['purchase_item_id'] = $po3ItemId;
        $this->putJson("/api/purchases/{$po3Id}", $po3Pending)->assertStatus(200);

        $ledgerMid = $this->getJson("/api/suppliers/{$this->supplierA->id}/ledger")->assertStatus(200);
        $this->assertEquals(50.00, (float) $ledgerMid->json('data.summary.deposit_held_on_open_orders'));

        // 3. COMPLETED + PAID PurchaseReturn PR2 ($20) against PO2 creates ENTRY_REFUND, and blocks DELETE until refund reversed!
        $pr2Id = (int) $this->postJson('/api/purchases-return', [
            'date' => Carbon::today()->toDateString(),
            'supplier_id' => $this->supplierA->id,
            'warehouse_id' => $this->whA->id,
            'purchase_id' => $po2Id,
            'tax_rate' => 0, 'discount' => 0, 'shipping' => 0,
            'payment_status' => PurchaseReturn::PAID,
            'payment_type' => $this->pmA->id,
            'status' => PurchaseReturn::COMPLETED,
            'purchase_return_items' => [[
                'product_id' => $this->productA->id,
                'product_cost' => 10.0, 'net_unit_cost' => 10.0,
                'tax_type' => 1, 'tax_value' => 0, 'tax_amount' => 0,
                'discount_type' => 2, 'discount_value' => 0, 'discount_amount' => 0,
                'purchase_unit' => $this->unitA->id, 'quantity' => 2, 'sub_total' => 20.0,
            ]],
        ])->assertStatus(201)->json('data.id');

        $this->assertEquals(20.00, (float) PurchaseReturn::withoutGlobalScope('tenant')->whereKey($pr2Id)->value('paid_amount'));
        $this->deleteJson("/api/purchases-return/{$pr2Id}")->assertStatus(422);

        $refundPayment = PurchasePayment::withoutGlobalScopes()
            ->where('purchase_return_id', $pr2Id)
            ->where('entry_type', PurchasePayment::ENTRY_REFUND)
            ->firstOrFail();

        // Reverse Cash Refund -> PR2 stays COMPLETED, becomes UNPAID ($0 paid), +$20 returns to CreditAvail!
        $this->postJson("/api/purchase-payments/{$refundPayment->id}/reverse", ['notes' => 'Refund bounced'])
            ->assertStatus(200);

        $pr2After = PurchaseReturn::withoutGlobalScope('tenant')->whereKey($pr2Id)->firstOrFail();
        $this->assertEquals(PurchaseReturn::COMPLETED, (int) $pr2After->status);
        $this->assertEquals(PurchaseReturn::UNPAID, (int) $pr2After->payment_status);
        $this->assertEquals(0.0, (float) $pr2After->paid_amount);

        // Now CreditAvail includes $140 opening advance + $20 from reversed PR2 refund = $160
        $ledgerEnd = $this->getJson("/api/suppliers/{$this->supplierA->id}/ledger")->assertStatus(200);
        $this->assertEquals(160.00, (float) $ledgerEnd->json('data.summary.credit_available'));
        $this->assertEquals(0.0, (float) $ledgerEnd->json('data.summary.reconciliation_delta'));

        $violations = app(SupplierLedgerService::class)->verifyInvariants($this->tenantAId);
        $this->assertEmpty(array_filter($violations), 'Expected zero invariant violations: ' . json_encode($violations));
    }

    public function test_cross_tenant_rbac_quarantine_and_unscoped_purchase_item_metadata_protection(): void
    {
        Sanctum::actingAs($this->adminA);
        $poAId = (int) $this->postJson('/api/purchases', $this->purchasePayload(2, 10.0, [
            'payment_status' => Purchase::PAID, 'paid_amount' => 20.00,
        ]))->assertStatus(201)->json('data.id');
        $payA = PurchasePayment::withoutGlobalScopes()->where('supplier_id', $this->supplierA->id)->firstOrFail();
        $allocA = PurchasePaymentAllocation::withoutGlobalScopes()->where('purchase_id', $poAId)->firstOrFail();

        // Tenant B cannot view or mutate Tenant A supplier ledger/payments/allocations -> 404
        Sanctum::actingAs($this->adminB);
        $this->getJson("/api/suppliers/{$this->supplierA->id}/ledger")->assertStatus(404);
        $this->putJson("/api/suppliers/{$this->supplierA->id}/opening-balance", [
            'opening_balance' => 100, 'opening_balance_type' => 'payable',
        ])->assertStatus(404);
        $this->postJson("/api/suppliers/{$this->supplierA->id}/payments", [
            'amount' => 10, 'payment_date' => Carbon::today()->toDateString(),
        ])->assertStatus(404);
        $this->postJson("/api/suppliers/{$this->supplierA->id}/apply-credit", [
            'source_type' => 'opening_advance', 'allocations' => [['target_type' => 'opening_payable', 'amount' => 5]],
        ])->assertStatus(404);
        $this->postJson("/api/purchase-payments/{$payA->id}/reverse")->assertStatus(404);
        $this->postJson("/api/purchase-payment-allocations/{$allocA->id}/reverse")->assertStatus(404);

        // Limited cashier role inside Tenant A -> 403
        Sanctum::actingAs($this->limitedA);
        $this->getJson("/api/suppliers/{$this->supplierA->id}/ledger")->assertStatus(403);
        $this->putJson("/api/suppliers/{$this->supplierA->id}/opening-balance", [
            'opening_balance' => 100, 'opening_balance_type' => 'payable',
        ])->assertStatus(403);
        $this->postJson("/api/suppliers/{$this->supplierA->id}/payments", [
            'amount' => 10, 'payment_date' => Carbon::today()->toDateString(),
        ])->assertStatus(403);

        // Simulate Quarantined NULL-tenant purchase referencing Tenant A unused product + check VariableProductService & delete
        Sanctum::actingAs($this->adminA);
        $this->quarantinedNullPurchaseId = (int) DB::table('purchases')->insertGetId([
            'tenant_id' => null,
            'date' => '2025-12-01',
            'supplier_id' => $this->supplierA->id,
            'warehouse_id' => $this->whA->id,
            'reference_code' => 'QUAR_TEST_' . $this->token,
            'grand_total' => 50.00,
            'paid_amount' => 50.00,
            'status' => Purchase::RECEIVED,
            'payment_status' => Purchase::PAID,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('purchase_items')->insert([
            'purchase_id' => $this->quarantinedNullPurchaseId,
            'product_id' => $this->productAUnused->id,
            'product_cost' => 10.0, 'net_unit_cost' => 10.0,
            'tax_type' => 1, 'tax_value' => 0, 'tax_amount' => 0,
            'discount_type' => 2, 'discount_value' => 0, 'discount_amount' => 0,
            'purchase_unit' => $this->unitA->id, 'quantity' => 5, 'sub_total' => 50.0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        SupplierLedgerExclusion::create([
            'record_table' => 'purchases',
            'record_id' => $this->quarantinedNullPurchaseId,
            'exclusion_group' => 'D',
            'reference_code' => 'QUAR_TEST_' . $this->token,
            'reason' => 'Test quarantined NULL-tenant purchase',
        ]);

        // Quarantined purchase is excluded from Tenant A ledger breakdown & cannot receive allocations
        $ledgerA = $this->getJson("/api/suppliers/{$this->supplierA->id}/ledger")->assertStatus(200);
        $breakdownIds = collect($ledgerA->json('data.summary.purchase_breakdown'))->pluck('purchase_id')->all();
        $this->assertNotContains($this->quarantinedNullPurchaseId, $breakdownIds);

        $this->postJson("/api/suppliers/{$this->supplierA->id}/payments", [
            'amount' => 10.00,
            'payment_date' => Carbon::today()->toDateString(),
            'allocations' => [['target_type' => 'purchase', 'purchase_id' => $this->quarantinedNullPurchaseId, 'amount' => 10.00]],
        ])->assertStatus(422);

        // VariableProductService ignores NULL-tenant quarantined PurchaseItem, while FK RESTRICT blocks hard delete & permits archive
        $mainUnused = MainProduct::withoutGlobalScope('tenant')->whereKey($this->productAUnused->main_product_id)->firstOrFail();
        $history = app(VariableProductService::class)->getConversionPreview($mainUnused);
        $this->assertEquals(0, (int) ($history['history_counts']['purchases'] ?? -1));
        $this->deleteJson("/api/products/{$this->productAUnused->id}")->assertStatus(422);
        $this->postJson("/api/lifecycle/product/{$this->productAUnused->id}/archive", ['reason' => 'Retire product with legacy quarantined FK row'])->assertStatus(200);
    }

    public function test_purchase_form_payloads_deleted_parent_invariants_and_downstream_credit_guards(): void
    {
        Sanctum::actingAs($this->adminA);

        // 1. PurchaseForm.js style PAID creation (paid_amount='', received_amount='') creates ledger payment + allocation automatically
        $uiPaidRes = $this->postJson('/api/purchases', $this->purchasePayload(4, 10.0, [
            'payment_status' => Purchase::PAID,
            'paid_amount' => '',
            'received_amount' => '',
            'partial_amount' => '',
        ]))->assertStatus(201);
        $uiPaidId = (int) $uiPaidRes->json('data.id');
        $this->assertEquals(40.00, (float) Purchase::withoutGlobalScope('tenant')->whereKey($uiPaidId)->value('paid_amount'));
        $uiAlloc = PurchasePaymentAllocation::withoutGlobalScopes()->where('purchase_id', $uiPaidId)->firstOrFail();
        $this->assertEquals(40.00, (float) $uiAlloc->amount);

        // 2. PurchaseForm.js style PARTIAL creation (partial_amount=15, paid_amount='') creates ledger payment + allocation ($15)
        $uiPartialRes = $this->postJson('/api/purchases', $this->purchasePayload(4, 10.0, [
            'payment_status' => Purchase::PARTIAL,
            'partial_amount' => 15.00,
            'paid_amount' => '',
            'received_amount' => '',
        ]))->assertStatus(201);
        $uiPartialId = (int) $uiPartialRes->json('data.id');
        $this->assertEquals(15.00, (float) Purchase::withoutGlobalScope('tenant')->whereKey($uiPartialId)->value('paid_amount'));

        // Reducing paid_amount explicitly via PUT below active ledger allocation ($15) must reject 422
        $uiPartialItemId = (int) DB::table('purchase_items')->where('purchase_id', $uiPartialId)->value('id');
        $shrinkPaid = $this->purchasePayload(4, 10.0, [
            'payment_status' => Purchase::PARTIAL,
            'partial_amount' => 5.00,
            'paid_amount' => 5.00,
        ]);
        $shrinkPaid['purchase_items'][0]['purchase_item_id'] = $uiPartialItemId;
        $this->putJson("/api/purchases/{$uiPartialId}", $shrinkPaid)->assertStatus(422);

        // 3. Reverse allocation + reverse Purchase -> preserves audit history WITHOUT failing Invariant 5A!
        $this->postJson("/api/purchase-payment-allocations/{$uiAlloc->id}/reverse", ['notes' => 'Releasing PO before reverse'])->assertStatus(200);
        $this->deleteJson("/api/purchases/{$uiPaidId}")->assertStatus(422);
        $this->postJson("/api/lifecycle/purchase/{$uiPaidId}/reverse", ['reason' => 'Reverse paid PO after allocation release'])->assertStatus(200);

        $violations = app(SupplierLedgerService::class)->verifyInvariants($this->tenantAId);
        $this->assertEmpty(array_filter($violations), 'Expected zero invariant violations after PO delete: ' . json_encode($violations));

        // 4. Direct reversal of same-PO return_credit allocation blocked 422; downstream credit consumption blocks payment reversal
        $poUnpaidId = (int) $this->postJson('/api/purchases', $this->purchasePayload(5, 10.0))->assertStatus(201)->json('data.id');
        $prRes = $this->postJson('/api/purchases-return', [
            'date' => Carbon::today()->toDateString(),
            'supplier_id' => $this->supplierA->id,
            'warehouse_id' => $this->whA->id,
            'purchase_id' => $poUnpaidId,
            'tax_rate' => 0, 'discount' => 0, 'shipping' => 0,
            'payment_status' => PurchaseReturn::UNPAID,
            'payment_type' => $this->pmA->id,
            'status' => PurchaseReturn::COMPLETED,
            'purchase_return_items' => [[
                'product_id' => $this->productA->id, 'product_cost' => 10.0, 'net_unit_cost' => 10.0,
                'tax_type' => 1, 'tax_value' => 0, 'tax_amount' => 0,
                'discount_type' => 2, 'discount_value' => 0, 'discount_amount' => 0,
                'purchase_unit' => $this->unitA->id, 'quantity' => 2, 'sub_total' => 20.0,
            ]],
        ])->assertStatus(201);
        $samePoAlloc = PurchasePaymentAllocation::withoutGlobalScopes()
            ->where('purchase_return_id', (int) $prRes->json('data.id'))
            ->where('allocation_type', PurchasePaymentAllocation::TYPE_RETURN_CREDIT)
            ->firstOrFail();

        $this->postJson("/api/purchase-payment-allocations/{$samePoAlloc->id}/reverse")->assertStatus(422);

        // Purchase index & info expose return_credit_amount and due_amount accurately ($50 - $20 = $30)
        $listRes = $this->getJson('/api/purchases')->assertStatus(200);
        $listed = collect($listRes->json('data'))->firstWhere('id', (string) $poUnpaidId)
            ?? collect($listRes->json('data'))->firstWhere('id', $poUnpaidId);
        $this->assertNotNull($listed);
        $this->assertEquals(20.00, (float) ($listed['attributes']['return_credit_amount'] ?? -1));
        $this->assertEquals(30.00, (float) ($listed['attributes']['due_amount'] ?? -1));
    }
}
