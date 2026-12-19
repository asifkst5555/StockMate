<?php

namespace Tests\Feature;

use App\Models\BaseUnit;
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
use App\Models\SaleReturn;
use App\Models\SaleReturnItem;
use App\Models\SalesPayment;
use App\Models\Store;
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

class SalesReportRegressionTest extends TestCase
{
    use DatabaseTransactions;

    private string $token;
    private string $tenantId;
    private string $otherTenantId;
    private User $admin;
    private User $otherAdmin;
    private Store $store;
    private Store $otherStore;
    private Warehouse $warehouseA;
    private Warehouse $warehouseB;
    private Warehouse $otherWarehouse;
    private Customer $customerAlpha;
    private Customer $customerBeta;
    private Customer $otherCustomer;
    private Product $product;
    private PaymentMethod $paymentMethod;

    protected function setUp(): void
    {
        parent::setUp();

        $this->token = Str::lower(Str::random(8));
        $this->tenantId = 'sr_t1_' . $this->token;
        $this->otherTenantId = 'sr_t2_' . $this->token;

        DB::table('tenants')->insert([
            ['id' => $this->tenantId, 'store_id' => 'sr_s1_' . $this->token, 'created_at' => now(), 'updated_at' => now(), 'data' => '{}'],
            ['id' => $this->otherTenantId, 'store_id' => 'sr_s2_' . $this->token, 'created_at' => now(), 'updated_at' => now(), 'data' => '{}'],
        ]);

        $adminRole = Role::withoutGlobalScopes()->where('name', Role::ADMIN)->firstOrFail();
        foreach ([
            'manage_sale',
            'view_sale',
            'create_sale',
            'manage_reports',
            'manage_dashboard',
            'manage_pos_screen',
        ] as $permName) {
            $perm = Permission::firstOrCreate(['name' => $permName, 'guard_name' => 'web']);
            if (! $adminRole->hasPermissionTo($perm)) {
                $adminRole->givePermissionTo($perm);
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->admin = User::create([
            'first_name' => 'SalesReport',
            'last_name' => 'Owner',
            'email' => "sr.admin.{$this->token}@stockmate.test",
            'email_verified_at' => now(),
            'phone' => (string) random_int(1000000000, 9999999999),
            'password' => Hash::make('Password123!'),
            'tenant_id' => $this->tenantId,
            'status' => 1,
        ]);
        $this->admin->assignRole(Role::ADMIN);

        $this->otherAdmin = User::create([
            'first_name' => 'Other',
            'last_name' => 'Owner',
            'email' => "sr.other.{$this->token}@stockmate.test",
            'email_verified_at' => now(),
            'phone' => (string) random_int(1000000000, 9999999999),
            'password' => Hash::make('Password123!'),
            'tenant_id' => $this->otherTenantId,
            'status' => 1,
        ]);
        $this->otherAdmin->assignRole(Role::ADMIN);

        $this->store = Store::create([
            'name' => 'SR Store 1 ' . $this->token,
            'tenant_id' => $this->tenantId,
            'user_id' => $this->admin->id,
            'status' => 1,
        ]);
        $this->otherStore = Store::create([
            'name' => 'SR Store 2 ' . $this->token,
            'tenant_id' => $this->otherTenantId,
            'user_id' => $this->otherAdmin->id,
            'status' => 1,
        ]);
        UserStore::create(['user_id' => $this->admin->id, 'store_id' => $this->store->id]);
        UserStore::create(['user_id' => $this->otherAdmin->id, 'store_id' => $this->otherStore->id]);

        $currency = Currency::first();
        $plan = Plan::create([
            'name' => 'SR Plan ' . $this->token,
            'price' => 0,
            'frequency' => Plan::MONTHLY,
            'currency_id' => $currency->id,
            'no_of_stores' => 5,
            'trial_days' => 0,
            'assign_while_register' => 0,
        ]);
        foreach ([$this->admin, $this->otherAdmin] as $owner) {
            Subscription::create([
                'user_id' => $owner->id,
                'plan_id' => $plan->id,
                'status' => Subscription::ACTIVE,
                'start_date' => Carbon::now()->subDay(),
                'end_date' => Carbon::now()->addDays(30),
                'payable_amount' => 0,
                'plan_amount' => 0,
            ]);
        }

        $this->warehouseA = Warehouse::create([
            'tenant_id' => $this->tenantId,
            'name' => 'Dhaka Hub ' . $this->token,
            'phone' => '01700000001',
            'country' => 'BD',
            'city' => 'Dhaka',
            'email' => "dha.{$this->token}@stockmate.test",
        ]);
        $this->warehouseB = Warehouse::create([
            'tenant_id' => $this->tenantId,
            'name' => 'Kushtia Hub ' . $this->token,
            'phone' => '01700000002',
            'country' => 'BD',
            'city' => 'Kushtia',
            'email' => "kus.{$this->token}@stockmate.test",
        ]);
        $this->otherWarehouse = Warehouse::create([
            'tenant_id' => $this->otherTenantId,
            'name' => 'Foreign Hub ' . $this->token,
            'phone' => '01700000003',
            'country' => 'BD',
            'city' => 'Sylhet',
            'email' => "fgn.{$this->token}@stockmate.test",
        ]);

        $this->customerAlpha = Customer::create([
            'tenant_id' => $this->tenantId,
            'name' => 'Alpha Enterprise ' . $this->token,
            'email' => "alpha.{$this->token}@stockmate.test",
            'phone' => '01711111111',
            'country' => 'BD',
            'city' => 'Dhaka',
            'address' => 'Road 1',
        ]);
        $this->customerBeta = Customer::create([
            'tenant_id' => $this->tenantId,
            'name' => 'Beta Traders ' . $this->token,
            'email' => "beta.{$this->token}@stockmate.test",
            'phone' => '01722222222',
            'country' => 'BD',
            'city' => 'Kushtia',
            'address' => 'Road 2',
        ]);
        $this->otherCustomer = Customer::create([
            'tenant_id' => $this->otherTenantId,
            'name' => 'Secret Other Customer ' . $this->token,
            'email' => "othercust.{$this->token}@stockmate.test",
            'phone' => '01733333333',
            'country' => 'BD',
            'city' => 'Sylhet',
            'address' => 'Road 3',
        ]);

        $category = ProductCategory::create(['tenant_id' => $this->tenantId, 'name' => 'SR Cat ' . $this->token]);
        $brand = Brand::create(['tenant_id' => $this->tenantId, 'name' => 'SR Brand ' . $this->token]);
        $baseUnit = BaseUnit::create(['tenant_id' => $this->tenantId, 'name' => 'Piece_' . $this->token, 'is_default' => false]);
        $unit = Unit::create(['tenant_id' => $this->tenantId, 'name' => 'Pcs_' . $this->token, 'short_name' => 'pc', 'base_unit' => $baseUnit->id]);
        $mainProduct = MainProduct::create(['tenant_id' => $this->tenantId, 'name' => 'Widget ' . $this->token, 'code' => 'WDG-' . $this->token, 'product_unit' => $unit->id, 'product_type' => MainProduct::SINGLE_PRODUCT]);
        $this->product = Product::create([
            'tenant_id' => $this->tenantId,
            'main_product_id' => $mainProduct->id,
            'name' => 'Widget ' . $this->token,
            'code' => 'WDG-' . $this->token,
            'product_category_id' => $category->id,
            'brand_id' => $brand->id,
            'product_cost' => 800,
            'product_price' => 1000,
            'product_unit' => $unit->id,
            'sale_unit' => $unit->id,
            'purchase_unit' => $unit->id,
            'quantity_limit' => 5,
        ]);
        ManageStock::create(['tenant_id' => $this->tenantId, 'warehouse_id' => $this->warehouseA->id, 'product_id' => $this->product->id, 'quantity' => 50]);
        ManageStock::create(['tenant_id' => $this->tenantId, 'warehouse_id' => $this->warehouseB->id, 'product_id' => $this->product->id, 'quantity' => 50]);
        $this->paymentMethod = PaymentMethod::create([
            'tenant_id' => $this->tenantId,
            'name' => 'Cash',
            'status' => 1,
        ]);
    }

    private function createSaleFixture(array $attrs): Sale
    {
        $sale = Sale::create(array_merge([
            'tenant_id' => $this->tenantId,
            'date' => '2026-12-10',
            'customer_id' => $this->customerAlpha->id,
            'warehouse_id' => $this->warehouseA->id,
            'user_id' => $this->admin->id,
            'tax_rate' => 0,
            'tax_amount' => 0,
            'discount' => 0,
            'discount_type' => Sale::FIXED,
            'discount_value' => 0,
            'shipping' => 0,
            'grand_total' => 1000,
            'received_amount' => 1000,
            'paid_amount' => 1000,
            'payment_type' => $this->paymentMethod->id,
            'payment_status' => Sale::PAID,
            'status' => Sale::COMPLETED,
            'reference_code' => 'SA_TEST_' . Str::upper(Str::random(5)),
        ], $attrs));

        $sale->saleItems()->create([
            'product_id' => $this->product->id,
            'product_price' => 1000,
            'product_cost' => 800,
            'net_unit_price' => 1000,
            'tax_type' => 1,
            'tax_value' => 0,
            'tax_amount' => $sale->tax_amount ?? 0,
            'discount_type' => Sale::FIXED,
            'discount_value' => $sale->discount ?? 0,
            'discount_amount' => $sale->discount ?? 0,
            'sale_unit' => $this->product->sale_unit,
            'quantity' => 1,
            'sub_total' => $sale->grand_total,
        ]);

        if (($sale->paid_amount ?? 0) > 0) {
            SalesPayment::create([
                'sale_id' => $sale->id,
                'payment_date' => $sale->date->toDateString(),
                'payment_type' => $this->paymentMethod->id,
                'amount' => $sale->paid_amount,
                'received_amount' => $sale->paid_amount,
                'reference' => 'PAY-' . $sale->reference_code,
            ]);
        }

        return $sale;
    }

    /** @test */
    public function sales_report_filters_totals_returns_pagination_and_search_work_accurately(): void
    {
        // Sale 1: Full paid with discount 50 + tax 25 -> grand_total 975, paid 975, due 0 (Warehouse A, Customer Alpha, 2026-12-10)
        $s1 = $this->createSaleFixture([
            'date' => '2026-12-10',
            'reference_code' => 'SA_ONE_' . $this->token,
            'warehouse_id' => $this->warehouseA->id,
            'customer_id' => $this->customerAlpha->id,
            'discount' => 50,
            'tax_amount' => 25,
            'grand_total' => 975,
            'paid_amount' => 975,
            'received_amount' => 975,
            'payment_status' => Sale::PAID,
        ]);

        // Sale 2: Partial payment (Warehouse B, Customer Beta, 2026-12-15) -> grand_total 1500, paid 600, due 900
        $s2 = $this->createSaleFixture([
            'date' => '2026-12-15',
            'reference_code' => 'SA_TWO_' . $this->token,
            'warehouse_id' => $this->warehouseB->id,
            'customer_id' => $this->customerBeta->id,
            'discount' => 100,
            'tax_amount' => 50,
            'grand_total' => 1500,
            'paid_amount' => 600,
            'received_amount' => 600,
            'payment_status' => Sale::PARTIAL_PAID,
        ]);

        // Sale 3: Foreign tenant sale — MUST NEVER appear in tenant 1 results or totals
        $otherPaymentMethod = PaymentMethod::create([
            'tenant_id' => $this->otherTenantId,
            'name' => 'Other Cash',
            'status' => 1,
        ]);
        $this->createSaleFixture([
            'tenant_id' => $this->otherTenantId,
            'date' => '2026-12-15',
            'reference_code' => 'SA_OTHER_' . $this->token,
            'warehouse_id' => $this->otherWarehouse->id,
            'customer_id' => $this->otherCustomer->id,
            'user_id' => $this->otherAdmin->id,
            'payment_type' => $otherPaymentMethod->id,
            'grand_total' => 99999,
            'paid_amount' => 99999,
        ]);

        // Sale Return on Sale 1 for 200.00 on 2026-12-10
        $ret = new SaleReturn([
            'date' => '2026-12-10',
            'sale_id' => $s1->id,
            'customer_id' => $this->customerAlpha->id,
            'warehouse_id' => $this->warehouseA->id,
            'grand_total' => 200,
            'paid_amount' => 200,
            'payment_status' => Sale::PAID,
            'status' => 1,
            'reference_code' => 'SR_RET_' . $this->token,
        ]);
        $ret->tenant_id = $this->tenantId;
        $ret->save();
        $ret->saleReturnItems()->create([
            'product_id' => $this->product->id,
            'product_price' => 200,
            'product_cost' => 160,
            'net_unit_price' => 200,
            'tax_type' => 1,
            'tax_value' => 0,
            'tax_amount' => 0,
            'discount_type' => Sale::FIXED,
            'discount_value' => 0,
            'discount_amount' => 0,
            'sale_unit' => $this->product->sale_unit,
            'quantity' => 1,
            'sold_quantity' => 1,
            'sub_total' => 200,
        ]);

        Sanctum::actingAs($this->admin);

        // 1. Default report + Pagination (pageSize=1, summary MUST still reflect all 2 tenant sales)
        $page1 = $this->getJson('/api/sales?include_summary=1&page[size]=1&page[number]=1')
            ->assertStatus(200);
        $this->assertCount(1, $page1->json('data'));
        $this->assertSame(2, $page1->json('meta.total'));
        $this->assertSame(2, $page1->json('report_summary.sales_count'));
        $this->assertEqualsWithDelta(2475.0, (float) $page1->json('report_summary.grand_total'), 0.01);
        $this->assertEqualsWithDelta(1575.0, (float) $page1->json('report_summary.paid_amount'), 0.01);
        $this->assertEqualsWithDelta(900.0, (float) $page1->json('report_summary.due_amount'), 0.01);
        $this->assertEqualsWithDelta(150.0, (float) $page1->json('report_summary.discount'), 0.01);
        $this->assertEqualsWithDelta(75.0, (float) $page1->json('report_summary.tax_amount'), 0.01);
        $this->assertSame(1, $page1->json('report_summary.returns_count'));
        $this->assertEqualsWithDelta(200.0, (float) $page1->json('report_summary.return_amount'), 0.01);
        $this->assertEqualsWithDelta(2275.0, (float) $page1->json('report_summary.net_sales_total'), 0.01);

        // 2. Single-day filtering (2026-12-15 -> only Sale 2)
        $singleDay = $this->getJson('/api/sales?include_summary=1&start_date=2026-12-15&end_date=2026-12-15')
            ->assertStatus(200);
        $this->assertCount(1, $singleDay->json('data'));
        $this->assertSame($s2->id, $singleDay->json('data.0.id'));
        $this->assertEqualsWithDelta(900.0, (float) $singleDay->json('report_summary.due_amount'), 0.01);

        // 3. Warehouse filtering + Customer filtering
        $whFilter = $this->getJson("/api/sales?include_summary=1&warehouse_id={$this->warehouseA->id}")
            ->assertStatus(200);
        $this->assertCount(1, $whFilter->json('data'));
        $this->assertSame($s1->id, $whFilter->json('data.0.id'));

        $custFilter = $this->getJson("/api/sales?include_summary=1&customer_id={$this->customerBeta->id}")
            ->assertStatus(200);
        $this->assertCount(1, $custFilter->json('data'));
        $this->assertSame($s2->id, $custFilter->json('data.0.id'));

        // 4. Search by reference code AND unmatched search returns EMPTY (never all sales!)
        $refSearch = $this->getJson("/api/sales?include_summary=1&filter[search]=SA_TWO_{$this->token}")
            ->assertStatus(200);
        $this->assertCount(1, $refSearch->json('data'));
        $this->assertSame($s2->id, $refSearch->json('data.0.id'));

        $emptySearch = $this->getJson('/api/sales?include_summary=1&filter[search]=DEFINITELY_NO_MATCH_XYZ_999')
            ->assertStatus(200);
        $this->assertCount(0, $emptySearch->json('data'));
        $this->assertSame(0, $emptySearch->json('meta.total'));
        $this->assertSame(0, $emptySearch->json('report_summary.sales_count'));
        $this->assertEqualsWithDelta(0.0, (float) $emptySearch->json('report_summary.grand_total'), 0.01);

        // 5. Excel & Universal Report export/preview endpoints succeed cleanly
        $this->getJson('/api/total-sale-report-excel?start_date=2026-12-10&end_date=2026-12-15')
            ->assertStatus(200)
            ->assertJsonStructure(['data' => ['total_sale_excel_url']]);

        $this->postJson('/api/reports/preview', [
            'module' => 'sales',
            'title' => 'SALES REPORT',
        ])->assertStatus(200);
    }

    /** @test */
    public function unauthorized_users_cannot_access_sales_report_endpoints(): void
    {
        $unprivRole = Role::withoutGlobalScopes()->create([
            'name' => 'sr_viewer_' . $this->token,
            'display_name' => 'Limited',
            'guard_name' => 'web',
            'tenant_id' => $this->tenantId,
        ]);
        $unprivUser = User::create([
            'first_name' => 'No',
            'last_name' => 'Perms',
            'email' => "sr.unpriv.{$this->token}@stockmate.test",
            'email_verified_at' => now(),
            'phone' => (string) random_int(1000000000, 9999999999),
            'password' => Hash::make('Password123!'),
            'tenant_id' => $this->tenantId,
            'status' => 1,
        ]);
        $unprivUser->assignRole($unprivRole);

        // Unauthenticated
        $this->getJson('/api/sales')->assertStatus(401);
        $this->getJson('/api/total-sale-report-excel')->assertStatus(401);

        // Authenticated without permission
        Sanctum::actingAs($unprivUser);
        $this->getJson('/api/sales')->assertStatus(403);
        $this->getJson('/api/total-sale-report-excel')->assertStatus(403);
    }
}
