<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Customer;
use App\Models\ExportJob;
use App\Models\MainProduct;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ReportSchedule;
use App\Models\ReportTemplate;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Store;
use App\Models\Unit;
use App\Models\User;
use App\Models\UserStore;
use App\Models\Warehouse;
use App\Services\Reporting\CustomExportService;
use App\Services\Reporting\CustomReportQueryService;
use App\Services\Reporting\ReportScheduleService;
use App\Services\Reporting\ReportTemplateService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Tests\TestCase;

class Phase4B4ReportingAndExportTest extends TestCase
{
    use DatabaseTransactions;

    private string $token;
    private string $tenantA;
    private string $tenantB;
    private User $adminA;
    private User $cashierA;
    private User $adminB;
    private Store $storeA;
    private Store $storeB;
    private Warehouse $warehouseA;
    private Customer $customerA;
    private Product $productA;
    private Sale $saleActual;
    private Sale $saleLegacy;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(CustomExportService::DISK);

        $this->token = Str::lower(Str::random(8));
        $this->tenantA = 'p4b4_tA_' . $this->token;
        $this->tenantB = 'p4b4_tB_' . $this->token;

        DB::table('tenants')->insert([
            ['id' => $this->tenantA, 'store_id' => 'p4b4_sA_' . $this->token, 'created_at' => now(), 'updated_at' => now(), 'data' => '{}'],
            ['id' => $this->tenantB, 'store_id' => 'p4b4_sB_' . $this->token, 'created_at' => now(), 'updated_at' => now(), 'data' => '{}'],
        ]);

        $this->adminA = $this->makeUser($this->tenantA, 'AdminA', Role::ADMIN);
        $this->adminB = $this->makeUser($this->tenantB, 'AdminB', Role::ADMIN);

        $cashierRole = Role::withoutGlobalScopes()->create([
            'name' => 'p4b4_cashier_' . $this->token,
            'display_name' => 'Cashier',
            'guard_name' => 'web',
            'tenant_id' => $this->tenantA,
        ]);
        foreach (['manage_sale', 'manage_pos_screen'] as $permName) {
            $perm = Permission::firstOrCreate(['name' => $permName, 'guard_name' => 'web']);
            $cashierRole->givePermissionTo($perm);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->cashierA = $this->makeUser($this->tenantA, 'CashierA', $cashierRole->name);

        $this->storeA = Store::create(['name' => 'Store A ' . $this->token, 'tenant_id' => $this->tenantA, 'user_id' => $this->adminA->id, 'status' => 1]);
        $this->storeB = Store::create(['name' => 'Store B ' . $this->token, 'tenant_id' => $this->tenantB, 'user_id' => $this->adminB->id, 'status' => 1]);
        UserStore::create(['user_id' => $this->adminA->id, 'store_id' => $this->storeA->id]);
        UserStore::create(['user_id' => $this->cashierA->id, 'store_id' => $this->storeA->id]);
        UserStore::create(['user_id' => $this->adminB->id, 'store_id' => $this->storeB->id]);

        $this->warehouseA = Warehouse::create([
            'name' => 'WH 4B4 ' . $this->token,
            'phone' => '123456',
            'country' => 'US',
            'city' => 'NYC',
            'tenant_id' => $this->tenantA,
        ]);
        $this->customerA = Customer::create([
            'name' => 'Cust 4B4 ' . $this->token,
            'email' => "cust.{$this->token}@test.com",
            'phone' => '123456',
            'country' => 'US',
            'city' => 'NYC',
            'address' => '123 Main',
            'tenant_id' => $this->tenantA,
        ]);

        $cat = ProductCategory::create(['name' => 'Cat 4B4 ' . $this->token, 'tenant_id' => $this->tenantA]);
        $brand = Brand::create(['name' => 'Brand 4B4 ' . $this->token, 'tenant_id' => $this->tenantA]);
        $unit = Unit::create(['name' => 'Piece 4B4 ' . $this->token, 'short_name' => 'pc', 'base_unit' => 1, 'tenant_id' => $this->tenantA]);
        $main = MainProduct::create([
            'name' => 'Item 4B4 ' . $this->token,
            'code' => 'I4B4-' . $this->token,
            'product_unit' => $unit->id,
            'product_type' => MainProduct::SINGLE_PRODUCT,
            'tenant_id' => $this->tenantA,
        ]);

        $this->productA = Product::create([
            'tenant_id' => $this->tenantA,
            'main_product_id' => $main->id,
            'name' => 'Item 4B4 ' . $this->token,
            'code' => 'I4B4-' . $this->token,
            'product_code' => 'I4B4-' . $this->token,
            'product_category_id' => $cat->id,
            'brand_id' => $brand->id,
            'barcode_symbol' => Product::CODE128,
            'product_cost' => 70.0,
            'product_price' => 120.0,
            'showroom_price' => 110.0,
            'wholesale_price' => 95.0,
            'product_unit' => $unit->id,
            'sale_unit' => $unit->id,
            'purchase_unit' => $unit->id,
        ]);

        // Sale 1: actual sale-time cost = 55.0 (Showroom 110 * 2 = 220)
        $this->saleActual = Sale::create([
            'tenant_id' => $this->tenantA,
            'date' => '2026-12-01',
            'customer_id' => $this->customerA->id,
            'warehouse_id' => $this->warehouseA->id,
            'user_id' => $this->adminA->id,
            'reference_code' => 'S4B4-ACT-' . $this->token,
            'grand_total' => 220.0,
            'paid_amount' => 220.0,
            'status' => Sale::COMPLETED,
            'payment_status' => Sale::PAID,
        ]);
        $itemActual = new SaleItem([
            'product_id' => $this->productA->id,
            'price_type' => 'showroom',
            'product_price' => 110.0,
            'product_cost' => 55.0,
            'net_unit_price' => 110.0,
            'tax_type' => 1,
            'tax_value' => 0,
            'tax_amount' => 0,
            'discount_type' => 1,
            'discount_value' => 0,
            'discount_amount' => 0,
            'sale_unit' => $unit->id,
            'quantity' => 2,
            'sub_total' => 220.0,
        ]);
        $this->saleActual->saleItems()->save($itemActual);

        // Sale 2: legacy sale with NULL product_cost (uses estimated product->product_cost = 70.0 * 1)
        $this->saleLegacy = Sale::create([
            'tenant_id' => $this->tenantA,
            'date' => '2026-12-01',
            'customer_id' => $this->customerA->id,
            'warehouse_id' => $this->warehouseA->id,
            'user_id' => $this->adminA->id,
            'reference_code' => 'S4B4-LEG-' . $this->token,
            'grand_total' => 120.0,
            'paid_amount' => 120.0,
            'status' => Sale::COMPLETED,
            'payment_status' => Sale::PAID,
        ]);
        $itemLegacy = new SaleItem([
            'product_id' => $this->productA->id,
            'price_type' => null,
            'product_price' => 120.0,
            'product_cost' => null,
            'net_unit_price' => 120.0,
            'tax_type' => 1,
            'tax_value' => 0,
            'tax_amount' => 0,
            'discount_type' => 1,
            'discount_value' => 0,
            'discount_amount' => 0,
            'sale_unit' => $unit->id,
            'quantity' => 1,
            'sub_total' => 120.0,
        ]);
        $this->saleLegacy->saleItems()->save($itemLegacy);
    }

    /** @test */
    public function custom_report_builder_computes_actual_vs_estimated_cost_and_enforces_rbac_and_filters(): void
    {
        /** @var CustomReportQueryService $queryService */
        $queryService = app(CustomReportQueryService::class);

        // 1. Grouped report with AND/OR filters & calculated actual vs estimated cost
        $result = $queryService->preview('sales', [
            'group_by' => ['warehouse_id'],
            'date_grouping' => 'month',
            'aggregations' => [
                ['function' => 'sum', 'field' => 'quantity'],
                ['function' => 'count', 'field' => '*'],
            ],
            'metrics' => ['revenue', 'actual_cost', 'estimated_cost', 'gross_profit', 'profit_margin'],
            'filters' => [
                'logic' => 'AND',
                'conditions' => [
                    ['field' => 'warehouse_id', 'operator' => '=', 'value' => $this->warehouseA->id],
                ],
            ],
        ], $this->adminA, $this->storeA->id);

        $this->assertTrue($result['is_grouped']);
        $this->assertCount(1, $result['rows']);
        $row = $result['rows'][0];
        $this->assertSame('2026-12', $row['date_bucket']);
        $this->assertEquals(340.0, (float) $row['revenue']); // 220 + 120
        $this->assertEquals(110.0, (float) $row['actual_cost']); // 55 * 2
        $this->assertEquals(70.0, (float) $row['estimated_cost']); // 70 * 1
        $this->assertEquals(160.0, (float) $row['gross_profit']); // 340 - 180

        // 2. Selected-record flat export
        $flat = $queryService->preview('sales', [
            'columns' => ['reference_code', 'grand_total'],
            'selected_ids' => [$this->saleActual->id],
        ], $this->cashierA, $this->storeA->id);
        $this->assertCount(1, $flat['rows']);
        $this->assertSame('S4B4-ACT-' . $this->token, $flat['rows'][0]['reference_code']);

        // 3. Cashier blocked from requesting actual_cost / gross_profit
        $this->expectException(UnprocessableEntityHttpException::class);
        $queryService->preview('sales', [
            'metrics' => ['gross_profit'],
        ], $this->cashierA, $this->storeA->id);
    }

    /** @test */
    public function custom_exports_support_xlsx_csv_pdf_idempotency_and_secure_download(): void
    {
        /** @var CustomExportService $exportService */
        $exportService = app(CustomExportService::class);

        $config = [
            'columns' => ['reference_code', 'grand_total'],
            'selected_ids' => [$this->saleActual->id],
        ];

        foreach (['xlsx', 'csv', 'pdf'] as $format) {
            $job = $exportService->requestExport(
                $this->adminA,
                $this->storeA->id,
                'sales',
                $format,
                $config,
                null,
                false,
                "exp_{$format}_{$this->token}"
            );
            $this->assertSame(ExportJob::STATUS_COMPLETED, $job->status);
            $this->assertTrue(Storage::disk(CustomExportService::DISK)->exists($job->file_path));
            $this->assertSame(1, $job->row_count);

            $download = $exportService->downloadExport($job, $this->adminA);
            $this->assertSame(200, $download->getStatusCode());
        }

        // Idempotency replay returns same ExportJob
        $job1 = ExportJob::withoutGlobalScope('tenant')->where('idempotency_key', "exp_xlsx_{$this->token}")->firstOrFail();
        $job2 = $exportService->requestExport($this->adminA, $this->storeA->id, 'sales', 'xlsx', $config, null, false, "exp_xlsx_{$this->token}");
        $this->assertSame($job1->id, $job2->id);

        // Expired export returns 410 Gone
        $job1->update(['expires_at' => now()->subMinute()]);
        $this->expectException(HttpException::class);
        $exportService->downloadExport($job1->fresh(), $this->adminA);
    }

    /** @test */
    public function saved_templates_and_scheduled_reports_prevent_duplicate_runs(): void
    {
        /** @var ReportTemplateService $tplService */
        $tplService = app(ReportTemplateService::class);
        /** @var ReportScheduleService $schedService */
        $schedService = app(ReportScheduleService::class);

        $tpl = $tplService->create(
            $this->adminA,
            $this->storeA->id,
            'Monthly Profit ' . $this->token,
            'sales',
            ['columns' => ['reference_code', 'grand_total']],
            ReportTemplate::VISIBILITY_STORE_SHARED
        );

        $copy = $tplService->duplicate($tpl, $this->cashierA, 'Cashier Copy');
        $this->assertSame(ReportTemplate::VISIBILITY_PRIVATE, $copy->visibility);
        $this->assertSame($this->cashierA->id, $copy->user_id);

        $schedule = $schedService->create($this->adminA, $this->storeA->id, $tpl->id, [
            'frequency' => 'daily',
            'run_at' => '08:00',
            'format' => 'csv',
            'next_run_at' => now()->subMinute(),
        ]);

        // First dispatch executes 1 schedule; immediate second dispatch in same window executes 0
        $first = $schedService->dispatchDueSchedules(now());
        $this->assertGreaterThanOrEqual(1, $first);
        $this->assertNotNull($schedule->fresh()->last_run_window);

        $schedule->update(['next_run_at' => now()->subSecond()]);
        $second = $schedService->dispatchDueSchedules(now());
        $this->assertSame(0, $second);
    }

    private function makeUser(string $tenantId, string $firstName, string $roleName): User
    {
        $user = User::create([
            'first_name' => $firstName,
            'last_name' => 'Test',
            'email' => Str::lower($firstName) . '.' . $this->token . '@stockmate.test',
            'email_verified_at' => now(),
            'phone' => '123456',
            'password' => Hash::make('Password123!'),
            'tenant_id' => $tenantId,
            'status' => 1,
        ]);
        $role = Role::withoutGlobalScopes()->where('name', $roleName)->where('tenant_id', $tenantId)->first()
            ?: Role::withoutGlobalScopes()->where('name', $roleName)->first();
        if ($role) {
            $user->assignRole($role);
        }

        return $user;
    }
}
