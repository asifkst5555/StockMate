<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\ImportJob;
use App\Models\ImportJobRecord;
use App\Models\MainProduct;
use App\Models\ManageStock;
use App\Models\POSRegister;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Purchase;
use App\Models\PurchaseReturn;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleReturn;
use App\Models\SalesPayment;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\UserStore;
use App\Models\Warehouse;
use App\Services\Importing\ImportLineageService;
use App\Services\Importing\ImportModuleRegistry;
use App\Services\Importing\ImportOrchestratorService;
use App\Services\Importing\ImportReconciliationService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class Phase4B3HistoricalMigrationTest extends TestCase
{
    use DatabaseTransactions;

    private string $token;
    private string $tenantA;
    private User $adminA;
    private Store $storeA;
    private Warehouse $warehouseA;
    private Customer $customerA;
    private Supplier $supplierA;
    private Product $productA;
    private ImportOrchestratorService $orchestrator;
    private ImportReconciliationService $reconciler;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(ImportOrchestratorService::DISK);

        $this->token = Str::lower(Str::random(8));
        $this->tenantA = 'p4b3_tA_' . $this->token;

        DB::table('tenants')->insert([
            'id' => $this->tenantA,
            'store_id' => 'p4b3_sA_' . $this->token,
            'created_at' => now(),
            'updated_at' => now(),
            'data' => '{}',
        ]);

        $this->adminA = User::create([
            'first_name' => 'Admin',
            'last_name' => '4B3',
            'email' => "admin.{$this->token}@stockmate.test",
            'email_verified_at' => now(),
            'phone' => '123456',
            'password' => Hash::make('Password123!'),
            'tenant_id' => $this->tenantA,
            'status' => 1,
        ]);
        $role = Role::withoutGlobalScopes()->where('name', Role::ADMIN)->first();
        if ($role) {
            $this->adminA->assignRole($role);
        }

        $this->storeA = Store::create(['name' => 'Store 4B3 ' . $this->token, 'tenant_id' => $this->tenantA, 'user_id' => $this->adminA->id, 'status' => 1]);
        UserStore::create(['user_id' => $this->adminA->id, 'store_id' => $this->storeA->id]);

        $this->warehouseA = Warehouse::create([
            'name' => 'WH-4B3-' . $this->token,
            'phone' => '111222',
            'country' => 'US',
            'city' => 'NYC',
            'tenant_id' => $this->tenantA,
        ]);

        $this->customerA = Customer::create([
            'name' => 'Cust 4B3 ' . $this->token,
            'email' => "cust.{$this->token}@test.com",
            'phone' => '222333',
            'country' => 'US',
            'city' => 'NYC',
            'address' => '100 Main',
            'tenant_id' => $this->tenantA,
        ]);

        $this->supplierA = Supplier::create([
            'name' => 'Supp 4B3 ' . $this->token,
            'email' => "supp.{$this->token}@test.com",
            'phone' => '333444',
            'country' => 'US',
            'city' => 'NYC',
            'address' => '200 Main',
            'tenant_id' => $this->tenantA,
        ]);

        $category = ProductCategory::create(['name' => 'Cat 4B3 ' . $this->token, 'tenant_id' => $this->tenantA]);
        $brand = Brand::create(['name' => 'Brand 4B3 ' . $this->token, 'tenant_id' => $this->tenantA]);
        $unit = Unit::create(['name' => 'Piece 4B3 ' . $this->token, 'short_name' => 'pc', 'base_unit' => 1, 'tenant_id' => $this->tenantA]);
        $mainProduct = MainProduct::create([
            'name' => 'Coffee 4B3 ' . $this->token,
            'code' => 'C4B3-' . $this->token,
            'product_unit' => $unit->id,
            'product_type' => MainProduct::SINGLE_PRODUCT,
            'tenant_id' => $this->tenantA,
        ]);

        $this->productA = Product::create([
            'tenant_id' => $this->tenantA,
            'main_product_id' => $mainProduct->id,
            'name' => 'Coffee 4B3 ' . $this->token,
            'code' => 'C4B3-' . $this->token,
            'product_code' => 'C4B3-' . $this->token,
            'product_category_id' => $category->id,
            'brand_id' => $brand->id,
            'barcode_symbol' => Product::CODE128,
            'product_cost' => 60.0,
            'product_price' => 120.0,
            'showroom_price' => 110.0,
            'wholesale_price' => 95.0,
            'product_unit' => $unit->id,
            'sale_unit' => $unit->id,
            'purchase_unit' => $unit->id,
        ]);

        ManageStock::create([
            'tenant_id' => $this->tenantA,
            'warehouse_id' => $this->warehouseA->id,
            'product_id' => $this->productA->id,
            'quantity' => 50,
        ]);

        $this->orchestrator = app(ImportOrchestratorService::class);
        $this->reconciler = app(ImportReconciliationService::class);
    }

    /** @test */
    public function historical_sales_payments_and_returns_preserve_prices_and_never_mutate_live_stock(): void
    {
        $salesCsv = implode("\n", [
            'reference_code,date,customer_email,warehouse,code,quantity,price_type,product_price,product_cost,grand_total,paid_amount',
            "HIST-INV-1-{$this->token},2025-11-15,{$this->customerA->email},{$this->warehouseA->name},{$this->productA->code},3,showroom,110.00,55.00,330.00,200.00",
        ]);
        $salesJob = $this->orchestrator->createImportJob(
            $this->adminA,
            $this->storeA->id,
            'sales',
            ImportModuleRegistry::MODE_HISTORICAL_MIGRATION,
            ImportModuleRegistry::DUPLICATE_REJECT,
            UploadedFile::fake()->createWithContent('hist_sales.csv', $salesCsv)
        );
        $salesRes = $this->orchestrator->processImportJob($salesJob, $this->adminA);
        $this->assertSame(ImportJob::STATUS_COMPLETED, $salesRes->status);

        // Live stock MUST remain 50 (never deducted for closed historical sales)
        $this->assertEquals(50, ManageStock::where('warehouse_id', $this->warehouseA->id)->where('product_id', $this->productA->id)->value('quantity'));

        $sale = Sale::withoutGlobalScope('tenant')->where('reference_code', "HIST-INV-1-{$this->token}")->firstOrFail();
        $this->assertSame('2025-11-15', $sale->date->format('Y-m-d'));
        $item = SaleItem::where('sale_id', $sale->id)->firstOrFail();
        $this->assertSame('showroom', $item->price_type);
        $this->assertSame(110.0, (float) $item->product_price);
        $this->assertSame(55.0, (float) $item->product_cost);

        // Historical payment linked to sale
        $payCsv = "sale_reference,reference,payment_date,payment_method,amount\nHIST-INV-1-{$this->token},PAY-1-{$this->token},2025-11-16,Cash,130.00";
        $payJob = $this->orchestrator->createImportJob(
            $this->adminA,
            $this->storeA->id,
            'payments',
            ImportModuleRegistry::MODE_HISTORICAL_MIGRATION,
            ImportModuleRegistry::DUPLICATE_SKIP,
            UploadedFile::fake()->createWithContent('hist_payments.csv', $payCsv)
        );
        $this->orchestrator->processImportJob($payJob, $this->adminA);
        $this->assertTrue(SalesPayment::where('sale_id', $sale->id)->where('reference', "PAY-1-{$this->token}")->exists());

        // Historical sales return linked to parent sale without mutating stock
        $retCsv = "reference_code,sale_reference,date,code,quantity,product_price\nHIST-SR-1-{$this->token},HIST-INV-1-{$this->token},2025-11-18,{$this->productA->code},1,110.00";
        $retJob = $this->orchestrator->createImportJob(
            $this->adminA,
            $this->storeA->id,
            'sales_returns',
            ImportModuleRegistry::MODE_HISTORICAL_MIGRATION,
            ImportModuleRegistry::DUPLICATE_SKIP,
            UploadedFile::fake()->createWithContent('hist_sale_returns.csv', $retCsv)
        );
        $this->orchestrator->processImportJob($retJob, $this->adminA);
        $this->assertTrue(SaleReturn::withoutGlobalScope('tenant')->where('sale_id', $sale->id)->where('reference_code', "HIST-SR-1-{$this->token}")->exists());
        $this->assertEquals(50, ManageStock::where('warehouse_id', $this->warehouseA->id)->where('product_id', $this->productA->id)->value('quantity'));

        // Reconciliation report
        $recon = $this->reconciler->reconcileImportJob($salesJob, $this->adminA);
        $this->assertSame(1, $recon['metrics']['sales_count']);
        $this->assertSame(330.0, $recon['metrics']['grand_total_sum']);
    }

    /** @test */
    public function historical_purchases_supplier_payments_expenses_registers_and_controlled_rollback_work(): void
    {
        $purchCsv = "reference_code,date,supplier_email,warehouse,code,quantity,product_cost,grand_total,paid_amount\nHIST-PO-1-{$this->token},2025-10-01,{$this->supplierA->email},{$this->warehouseA->name},{$this->productA->code},10,58.00,580.00,200.00";
        $purchJob = $this->orchestrator->createImportJob(
            $this->adminA,
            $this->storeA->id,
            'purchases',
            ImportModuleRegistry::MODE_HISTORICAL_MIGRATION,
            ImportModuleRegistry::DUPLICATE_REJECT,
            UploadedFile::fake()->createWithContent('hist_purch.csv', $purchCsv)
        );
        $this->orchestrator->processImportJob($purchJob, $this->adminA);
        $purchase = Purchase::withoutGlobalScope('tenant')->where('reference_code', "HIST-PO-1-{$this->token}")->firstOrFail();

        // Stock still 50
        $this->assertEquals(50, ManageStock::where('warehouse_id', $this->warehouseA->id)->where('product_id', $this->productA->id)->value('quantity'));

        // Supplier payment updates purchases.paid_amount
        $suppPayCsv = "purchase_reference,amount\nHIST-PO-1-{$this->token},180.00";
        $suppPayJob = $this->orchestrator->createImportJob(
            $this->adminA,
            $this->storeA->id,
            'payments',
            ImportModuleRegistry::MODE_HISTORICAL_MIGRATION,
            ImportModuleRegistry::DUPLICATE_SKIP,
            UploadedFile::fake()->createWithContent('supp_pay.csv', $suppPayCsv)
        );
        $suppPayRes = $this->orchestrator->processImportJob($suppPayJob, $this->adminA);
        $this->assertSame(ImportJob::STATUS_COMPLETED, $suppPayRes->status, (string) optional($suppPayRes->errors()->first())->error_message);
        $this->assertEquals(380.0, (float) $purchase->fresh()->paid_amount);

        // Historical Purchase Return
        $prCsv = "reference_code,purchase_reference,date,code,quantity,product_cost\nHIST-PR-1-{$this->token},HIST-PO-1-{$this->token},2025-10-05,{$this->productA->code},2,58.00";
        $prJob = $this->orchestrator->createImportJob(
            $this->adminA,
            $this->storeA->id,
            'purchase_returns',
            ImportModuleRegistry::MODE_HISTORICAL_MIGRATION,
            ImportModuleRegistry::DUPLICATE_SKIP,
            UploadedFile::fake()->createWithContent('hist_pr.csv', $prCsv)
        );
        $this->orchestrator->processImportJob($prJob, $this->adminA);
        $this->assertTrue(PurchaseReturn::withoutGlobalScope('tenant')->where('purchase_id', $purchase->id)->exists());

        // Historical Expense & Cash Register
        $expCsv = "reference_code,date,warehouse,category,title,amount\nHIST-EXP-1-{$this->token},2025-10-10,{$this->warehouseA->name},Utilities,Power Bill,120.00";
        $expJob = $this->orchestrator->createImportJob(
            $this->adminA,
            $this->storeA->id,
            'expenses',
            ImportModuleRegistry::MODE_HISTORICAL_MIGRATION,
            ImportModuleRegistry::DUPLICATE_SKIP,
            UploadedFile::fake()->createWithContent('hist_exp.csv', $expCsv)
        );
        $this->orchestrator->processImportJob($expJob, $this->adminA);
        $this->assertTrue(Expense::withoutGlobalScope('tenant')->where('reference_code', "HIST-EXP-1-{$this->token}")->exists());

        $regCsv = "cash_in_hand,closed_at,total_sale\n100.00,2025-10-10 21:00:00,850.00";
        $regJob = $this->orchestrator->createImportJob(
            $this->adminA,
            $this->storeA->id,
            'cash_registers',
            ImportModuleRegistry::MODE_HISTORICAL_MIGRATION,
            ImportModuleRegistry::DUPLICATE_SKIP,
            UploadedFile::fake()->createWithContent('hist_reg.csv', $regCsv)
        );
        $this->orchestrator->processImportJob($regJob, $this->adminA);
        $this->assertTrue(POSRegister::withoutGlobalScope('tenant')->where('tenant_id', $this->tenantA)->where('total_sale', 850.0)->exists());

        // Controlled compensating rollback on Expense job
        /** @var ImportLineageService $lineage */
        $lineage = app(ImportLineageService::class);
        $res = $lineage->rollbackImportJob($expJob, $this->adminA, null, $this->reconciler->createCompensatingReversalHandler());
        $this->assertSame(ImportJob::STATUS_ROLLED_BACK, $res['status']);
        $this->assertEquals(0.0, (float) Expense::withoutGlobalScope('tenant')->where('reference_code', "HIST-EXP-1-{$this->token}")->value('amount'));

        // Unsupported standalone income import is rejected cleanly
        $incCsv = "title,amount\nMisc Income,500";
        $incJob = $this->orchestrator->createImportJob(
            $this->adminA,
            $this->storeA->id,
            'income',
            ImportModuleRegistry::MODE_HISTORICAL_MIGRATION,
            ImportModuleRegistry::DUPLICATE_SKIP,
            UploadedFile::fake()->createWithContent('income.csv', $incCsv)
        );
        $failedInc = $this->orchestrator->processImportJob($incJob, $this->adminA);
        $this->assertSame(ImportJob::STATUS_FAILED, $failedInc->status);
    }
}
