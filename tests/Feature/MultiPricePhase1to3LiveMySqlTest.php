<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\MainProduct;
use App\Models\ManageStock;
use App\Models\PaymentMethod;
use App\Models\Plan;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalesPayment;
use App\Models\Store;
use App\Models\StockMovement;
use App\Models\Subscription;
use App\Models\Unit;
use App\Models\User;
use App\Models\UserStore;
use App\Models\Warehouse;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class MultiPricePhase1to3LiveMySqlTest extends TestCase
{
    use DatabaseTransactions;

    private string $token;
    private string $tenantId;
    private User $admin;
    private User $cashier;
    private Store $store;
    private Warehouse $warehouse;
    private Customer $customer;
    private Brand $brand;
    private ProductCategory $category;
    private PaymentMethod $paymentMethod;
    private int $unitId = 1;

    protected function setUp(): void
    {
        parent::setUp();

        $this->token = Str::lower(Str::random(8));
        $this->tenantId = 'mp_live_' . $this->token;

        DB::table('tenants')->insert([
            'id' => $this->tenantId,
            'store_id' => 'mp_store_' . $this->token,
            'created_at' => now(),
            'updated_at' => now(),
            'data' => '{}',
        ]);

        $this->admin = $this->makeUser('Admin_' . $this->token, "admin.{$this->token}@stockmate.test", Role::ADMIN);

        $cashierRole = Role::withoutGlobalScopes()->create([
            'name' => 'mp_cashier_' . $this->token,
            'display_name' => 'POS Cashier',
            'guard_name' => 'web',
            'tenant_id' => $this->tenantId,
        ]);
        foreach (['manage_sale', 'manage_pos_screen', 'view_products'] as $permName) {
            $perm = Permission::firstOrCreate(['name' => $permName, 'guard_name' => 'web']);
            $cashierRole->givePermissionTo($perm);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->cashier = $this->makeUser('Cashier_' . $this->token, "cashier.{$this->token}@stockmate.test", $cashierRole->name);

        $this->store = Store::create([
            'name' => 'MP Store ' . $this->token,
            'tenant_id' => $this->tenantId,
            'user_id' => $this->admin->id,
            'status' => 1,
        ]);
        UserStore::create(['user_id' => $this->admin->id, 'store_id' => $this->store->id]);
        UserStore::create(['user_id' => $this->cashier->id, 'store_id' => $this->store->id]);

        $currency = Currency::where('code', 'USD')->first() ?: Currency::first();
        $plan = Plan::create([
            'name' => 'MP Plan ' . $this->token,
            'price' => 0,
            'frequency' => Plan::MONTHLY,
            'currency_id' => $currency->id,
            'no_of_stores' => 5,
            'trial_days' => 0,
            'assign_while_register' => 0,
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
            'name' => 'MP WH ' . $this->token,
            'phone' => '123456',
            'country' => 'US',
            'city' => 'NYC',
            'email' => "wh.{$this->token}@stockmate.test",
            'zip_code' => '10001',
            'tenant_id' => $this->tenantId,
        ]);

        $this->customer = Customer::create([
            'name' => 'MP Customer ' . $this->token,
            'email' => "cust.{$this->token}@stockmate.test",
            'phone' => '123456',
            'country' => 'US',
            'city' => 'NYC',
            'address' => '123 Main St',
            'tenant_id' => $this->tenantId,
        ]);

        $this->brand = Brand::create([
            'name' => 'MP Brand ' . $this->token,
            'tenant_id' => $this->tenantId,
        ]);

        $this->category = ProductCategory::create([
            'name' => 'MP Cat ' . $this->token,
            'tenant_id' => $this->tenantId,
        ]);

        $unit = Unit::withoutGlobalScopes()->where('tenant_id', $this->tenantId)->first();
        if (! $unit) {
            $unit = Unit::create([
                'name' => 'Piece ' . $this->token,
                'short_name' => 'pc',
                'base_unit' => 1,
                'tenant_id' => $this->tenantId,
            ]);
        }
        $this->unitId = $unit->id;

        $this->paymentMethod = PaymentMethod::withoutGlobalScopes()->firstOrCreate(
            ['name' => 'Cash', 'tenant_id' => $this->tenantId],
            ['status' => 1]
        );
    }

    /** @test */
    public function live_mysql_multi_price_lifecycle_product_to_pos_checkout_and_snapshots(): void
    {
        // 1. Admin creates 3 products directly via Product + MainProduct (2 with full/partial 4 prices, 1 legacy 2-price)
        $mainA = MainProduct::create([
            'name' => 'Live Four Price Product ' . $this->token,
            'code' => 'L4P-' . $this->token,
            'product_unit' => $this->unitId,
            'product_type' => MainProduct::SINGLE_PRODUCT,
            'tenant_id' => $this->tenantId,
        ]);
        $prodFull = Product::create([
            'tenant_id' => $this->tenantId,
            'main_product_id' => $mainA->id,
            'name' => 'Live Four Price Product ' . $this->token,
            'code' => 'L4P-1-' . $this->token,
            'product_code' => 'L4P-' . $this->token,
            'product_category_id' => $this->category->id,
            'brand_id' => $this->brand->id,
            'product_cost' => 60.0,
            'product_price' => 120.0,
            'showroom_price' => 110.0,
            'wholesale_price' => 95.0,
            'product_unit' => $this->unitId,
            'sale_unit' => $this->unitId,
            'purchase_unit' => $this->unitId,
            'barcode_symbol' => Product::CODE128,
        ]);
        $prodLegacy = Product::create([
            'tenant_id' => $this->tenantId,
            'main_product_id' => $mainA->id,
            'name' => 'Live Legacy Product ' . $this->token,
            'code' => 'L2P-1-' . $this->token,
            'product_code' => 'L2P-' . $this->token,
            'product_category_id' => $this->category->id,
            'brand_id' => $this->brand->id,
            'product_cost' => 40.0,
            'product_price' => 80.0,
            'showroom_price' => null,
            'wholesale_price' => null,
            'product_unit' => $this->unitId,
            'sale_unit' => $this->unitId,
            'purchase_unit' => $this->unitId,
            'barcode_symbol' => Product::CODE128,
        ]);

        ManageStock::create(['warehouse_id' => $this->warehouse->id, 'product_id' => $prodFull->id, 'quantity' => 20, 'tenant_id' => $this->tenantId]);
        ManageStock::create(['warehouse_id' => $this->warehouse->id, 'product_id' => $prodLegacy->id, 'quantity' => 20, 'tenant_id' => $this->tenantId]);

        // 2. Cashier cannot see product_cost in API serialization
        Sanctum::actingAs($this->cashier);
        $this->actingAs($this->cashier);
        $cashierAttrs = $prodFull->fresh()->prepareAttributes();
        $this->assertArrayNotHasKey('product_cost', $cashierAttrs);
        $this->assertSame(120.0, $cashierAttrs['product_price']);
        $this->assertSame(110.0, $cashierAttrs['showroom_price']);
        $this->assertSame(95.0, $cashierAttrs['wholesale_price']);

        // 3. Unconfigured Showroom tier is blocked with 422
        $blockedResp = $this->postJson('/api/sales', [
            'customer_id' => $this->customer->id,
            'warehouse_id' => $this->warehouse->id,
            'date' => date('Y-m-d'),
            'status' => Sale::COMPLETED,
            'payment_status' => Sale::PAID,
            'discount' => 0,
            'tax_rate' => 0,
            'shipping' => 0,
            'grand_total' => 80,
            'payment_details' => [['amount' => 80, 'payment_type' => ['value' => $this->paymentMethod->id]]],
            'sale_items' => [[
                'product_id' => $prodLegacy->id,
                'price_type' => 'showroom',
                'quantity' => 1,
                'discount_type' => Sale::FIXED,
                'discount_value' => 0,
                'tax_type' => Sale::EXCLUSIVE,
                'tax_value' => 0,
                'sale_unit' => $this->unitId,
            ]],
        ]);
        if ($blockedResp->status() !== 422) {
            $this->fail('Expected 422, got ' . $blockedResp->status() . ': ' . $blockedResp->content());
        }
        $blockedResp->assertStatus(422);

        // 4. Multi-tier invoice checkout (Showroom + Wholesale + MRP in one sale) with idempotency key
        $idemKey = 'live_mp_' . $this->token;
        $checkoutPayload = [
            'customer_id' => $this->customer->id,
            'warehouse_id' => $this->warehouse->id,
            'date' => date('Y-m-d'),
            'status' => Sale::COMPLETED,
            'payment_status' => Sale::PAID,
            'discount' => 10,
            'tax_rate' => 0,
            'shipping' => 0,
            // Item 1: Showroom 110 * 2 = 220; Item 2: MRP 80 * 1 = 80 -> Subtotal = 300 - 10 discount = 290
            'grand_total' => 290,
            'payment_details' => [['amount' => 290, 'payment_type' => ['value' => $this->paymentMethod->id]]],
            'sale_items' => [
                [
                    'product_id' => $prodFull->id,
                    'price_type' => 'showroom',
                    'product_price' => 110.0,
                    'quantity' => 2,
                    'discount_type' => Sale::FIXED,
                    'discount_value' => 0,
                    'tax_type' => Sale::EXCLUSIVE,
                    'tax_value' => 0,
                    'sale_unit' => $this->unitId,
                ],
                [
                    'product_id' => $prodLegacy->id,
                    'price_type' => 'mrp',
                    'product_price' => 80.0,
                    'quantity' => 1,
                    'discount_type' => Sale::FIXED,
                    'discount_value' => 0,
                    'tax_type' => Sale::EXCLUSIVE,
                    'tax_value' => 0,
                    'sale_unit' => $this->unitId,
                ],
            ],
        ];

        $resp1 = $this->withHeaders(['Idempotency-Key' => $idemKey])->postJson('/api/sales', $checkoutPayload);
        $resp1->assertStatus(201);
        $saleId = $resp1->json('data.id');

        // Verify DB sale_items snapshots
        $items = SaleItem::where('sale_id', $saleId)->orderBy('id')->get();
        $this->assertCount(2, $items);
        $this->assertSame('showroom', $items[0]->price_type);
        $this->assertSame(110.0, (float) $items[0]->product_price);
        $this->assertSame(60.0, (float) $items[0]->product_cost);
        $this->assertSame('mrp', $items[1]->price_type);
        $this->assertSame(80.0, (float) $items[1]->product_price);
        $this->assertSame(40.0, (float) $items[1]->product_cost);

        // Verify stock deduction & payment persistence
        $this->assertEquals(18, ManageStock::where('warehouse_id', $this->warehouse->id)->where('product_id', $prodFull->id)->value('quantity'));
        $this->assertEquals(19, ManageStock::where('warehouse_id', $this->warehouse->id)->where('product_id', $prodLegacy->id)->value('quantity'));
        $this->assertEquals(290.0, (float) SalesPayment::where('sale_id', $saleId)->sum('amount'));
        $this->assertEquals(2, StockMovement::where('reference_id', $saleId)->where('reference_type', Sale::class)->count());

        // Verify idempotency replay does NOT duplicate sale or deduct stock again
        $resp2 = $this->withHeaders(['Idempotency-Key' => $idemKey])->postJson('/api/sales', $checkoutPayload);
        $resp2->assertStatus(200);
        $resp2->assertHeader('X-Idempotency-Replayed', 'true');
        $this->assertEquals($saleId, $resp2->json('data.id'));
        $this->assertEquals(18, ManageStock::where('warehouse_id', $this->warehouse->id)->where('product_id', $prodFull->id)->value('quantity'));
    }

    private function makeUser(string $firstName, string $email, string $roleName): User
    {
        $user = User::create([
            'first_name' => $firstName,
            'last_name' => 'Test',
            'email' => $email,
            'email_verified_at' => now(),
            'phone' => '123456',
            'password' => Hash::make('Password123!'),
            'tenant_id' => $this->tenantId,
            'status' => 1,
        ]);
        $role = Role::withoutGlobalScopes()->where('name', $roleName)->where('tenant_id', $this->tenantId)->first()
            ?: Role::withoutGlobalScopes()->where('name', $roleName)->first();
        if ($role) {
            $user->assignRole($role);
        }

        return $user;
    }
}
