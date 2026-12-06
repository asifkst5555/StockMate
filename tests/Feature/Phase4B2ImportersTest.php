<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Customer;
use App\Models\ImportJob;
use App\Models\ImportJobError;
use App\Models\ImportJobRecord;
use App\Models\ManageStock;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Purchase;
use App\Models\Role;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\UserStore;
use App\Models\Warehouse;
use App\Services\Importing\ImportModuleRegistry;
use App\Services\Importing\ImportOrchestratorService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Tests\TestCase;

class Phase4B2ImportersTest extends TestCase
{
    use DatabaseTransactions;

    private string $token;
    private string $tenantA;
    private string $tenantB;
    private User $adminA;
    private User $cashierA;
    private Store $storeA;
    private Store $storeB;
    private Warehouse $warehouseA;
    private ImportOrchestratorService $orchestrator;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(ImportOrchestratorService::DISK);

        $this->token = Str::lower(Str::random(8));
        $this->tenantA = 'p4b2_tA_' . $this->token;
        $this->tenantB = 'p4b2_tB_' . $this->token;

        DB::table('tenants')->insert([
            ['id' => $this->tenantA, 'store_id' => 'p4b2_sA_' . $this->token, 'created_at' => now(), 'updated_at' => now(), 'data' => '{}'],
            ['id' => $this->tenantB, 'store_id' => 'p4b2_sB_' . $this->token, 'created_at' => now(), 'updated_at' => now(), 'data' => '{}'],
        ]);

        $this->adminA = $this->makeUser($this->tenantA, 'AdminA', Role::ADMIN);
        $adminB = $this->makeUser($this->tenantB, 'AdminB', Role::ADMIN);

        $cashierRole = Role::withoutGlobalScopes()->create([
            'name' => 'p4b2_cashier_' . $this->token,
            'display_name' => 'Cashier',
            'guard_name' => 'web',
            'tenant_id' => $this->tenantA,
        ]);
        $perm = Permission::firstOrCreate(['name' => 'manage_pos_screen', 'guard_name' => 'web']);
        $cashierRole->givePermissionTo($perm);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->cashierA = $this->makeUser($this->tenantA, 'CashierA', $cashierRole->name);

        $this->storeA = Store::create(['name' => 'Store A ' . $this->token, 'tenant_id' => $this->tenantA, 'user_id' => $this->adminA->id, 'status' => 1]);
        $this->storeB = Store::create(['name' => 'Store B ' . $this->token, 'tenant_id' => $this->tenantB, 'user_id' => $adminB->id, 'status' => 1]);
        UserStore::create(['user_id' => $this->adminA->id, 'store_id' => $this->storeA->id]);
        UserStore::create(['user_id' => $this->cashierA->id, 'store_id' => $this->storeA->id]);

        $this->warehouseA = Warehouse::create([
            'name' => 'Main WH ' . $this->token,
            'phone' => '123456',
            'country' => 'US',
            'city' => 'NYC',
            'tenant_id' => $this->tenantA,
        ]);

        $this->orchestrator = app(ImportOrchestratorService::class);
    }

    /** @test */
    public function product_import_supports_four_prices_header_aliases_blank_rows_preview_and_duplicate_strategies(): void
    {
        $csv = implode("\n", [
            '"Item Name ","Category ","Costing ","MRP","Showroom Price","Wholesale ",code',
            "Coffee Beans,Beverages,100.50,150.75,140.25,125.00,CB-{$this->token}",
            "Tea Leaves,Beverages,50.00,80.00,,,TL-{$this->token}",
            ",,,,,,",
            ",,,,,,",
        ]);

        $file = UploadedFile::fake()->createWithContent('master_list.csv', $csv);
        $job = $this->orchestrator->createImportJob(
            $this->adminA,
            $this->storeA->id,
            'products',
            ImportModuleRegistry::MODE_OPERATIONAL,
            ImportModuleRegistry::DUPLICATE_UPSERT,
            $file,
            [],
            [],
            'idem_prod_' . $this->token
        );

        // Preview skips blank rows and validates 2 rows without writing DB
        $preview = $this->orchestrator->previewImportJob($job, $this->adminA);
        $this->assertSame(2, $preview['skipped_blank_rows']);
        $this->assertCount(2, $preview['preview_rows']);
        $this->assertTrue($preview['preview_rows'][0]['valid']);
        $this->assertSame(ImportJob::STATUS_PREVIEWED, $job->fresh()->status);

        // Process job
        $completed = $this->orchestrator->processImportJob($job, $this->adminA);
        $this->assertSame(ImportJob::STATUS_COMPLETED, $completed->status);
        $this->assertSame(2, $completed->successful_rows);
        $this->assertSame(0, $completed->failed_rows);

        $cb = Product::withoutGlobalScope('tenant')->where('tenant_id', $this->tenantA)->where('code', "CB-{$this->token}")->firstOrFail();
        $this->assertSame(100.5, (float) $cb->product_cost);
        $this->assertSame(150.75, (float) $cb->product_price);
        $this->assertSame(140.25, (float) $cb->showroom_price);
        $this->assertSame(125.0, (float) $cb->wholesale_price);

        $tl = Product::withoutGlobalScope('tenant')->where('tenant_id', $this->tenantA)->where('code', "TL-{$this->token}")->firstOrFail();
        $this->assertNull($tl->showroom_price);
        $this->assertNull($tl->wholesale_price);

        // Upsert updates only changed price and records before/after lineage
        $csvUpdate = implode("\n", [
            'name,code,product_cost,product_price,showroom_price,wholesale_price',
            "Coffee Beans,CB-{$this->token},105.00,155.00,145.00,130.00",
        ]);
        $updateJob = $this->orchestrator->createImportJob(
            $this->adminA,
            $this->storeA->id,
            'products',
            ImportModuleRegistry::MODE_OPERATIONAL,
            ImportModuleRegistry::DUPLICATE_UPDATE,
            UploadedFile::fake()->createWithContent('update.csv', $csvUpdate)
        );
        $this->orchestrator->processImportJob($updateJob, $this->adminA);
        $this->assertSame(145.0, (float) $cb->fresh()->showroom_price);
        $this->assertSame(1, ImportJobRecord::withoutGlobalScope('tenant')->where('import_job_id', $updateJob->id)->where('action', 'updated')->count());

        // Reject strategy logs ImportJobError and streams failed-rows CSV
        $rejectJob = $this->orchestrator->createImportJob(
            $this->adminA,
            $this->storeA->id,
            'products',
            ImportModuleRegistry::MODE_OPERATIONAL,
            ImportModuleRegistry::DUPLICATE_REJECT,
            UploadedFile::fake()->createWithContent('reject.csv', $csvUpdate)
        );
        $failed = $this->orchestrator->processImportJob($rejectJob, $this->adminA);
        $this->assertSame(ImportJob::STATUS_FAILED, $failed->status);
        $this->assertSame(1, ImportJobError::withoutGlobalScope('tenant')->where('import_job_id', $rejectJob->id)->count());
        $csvStream = $this->orchestrator->exportFailedRowsCsv($rejectJob, $this->adminA);
        $this->assertSame(200, $csvStream->getStatusCode());
    }

    /** @test */
    public function variation_import_stores_independent_four_prices_per_sku(): void
    {
        $csv = implode("\n", [
            'name,code,variation_name,variation_type,product_cost,product_price,showroom_price,wholesale_price',
            "Polo Shirt,PS-S-{$this->token},Size,Small,50,90,85,75",
            "Polo Shirt,PS-L-{$this->token},Size,Large,60,110,,90",
        ]);

        $job = $this->orchestrator->createImportJob(
            $this->adminA,
            $this->storeA->id,
            'variations',
            ImportModuleRegistry::MODE_OPERATIONAL,
            ImportModuleRegistry::DUPLICATE_UPSERT,
            UploadedFile::fake()->createWithContent('variations.csv', $csv)
        );

        $completed = $this->orchestrator->processImportJob($job, $this->adminA);
        $this->assertSame(ImportJob::STATUS_COMPLETED, $completed->status);

        $small = Product::withoutGlobalScope('tenant')->where('tenant_id', $this->tenantA)->where('code', "PS-S-{$this->token}")->firstOrFail();
        $large = Product::withoutGlobalScope('tenant')->where('tenant_id', $this->tenantA)->where('code', "PS-L-{$this->token}")->firstOrFail();

        $this->assertSame(85.0, (float) $small->showroom_price);
        $this->assertSame(75.0, (float) $small->wholesale_price);
        $this->assertNull($large->showroom_price);
        $this->assertSame(90.0, (float) $large->wholesale_price);
    }

    /** @test */
    public function master_data_importers_and_opening_balance_importers_work_with_idempotency(): void
    {
        // 1. Category, Brand, Unit, Customer, Supplier, Warehouse
        $modules = [
            'categories' => "name\nSnacks {$this->token}",
            'brands' => "name\nAcme {$this->token}",
            'units' => "name,short_name\nBox {$this->token},box",
            'customers' => "name,email,phone\nWalkin {$this->token},walkin.{$this->token}@test.com,999000",
            'suppliers' => "name,email,phone\nVendor {$this->token},vendor.{$this->token}@test.com,888000",
            'warehouses' => "name,phone\nBranch WH {$this->token},777000",
        ];

        foreach ($modules as $mod => $csv) {
            $job = $this->orchestrator->createImportJob(
                $this->adminA,
                $this->storeA->id,
                $mod,
                ImportModuleRegistry::MODE_OPERATIONAL,
                ImportModuleRegistry::DUPLICATE_UPSERT,
                UploadedFile::fake()->createWithContent("{$mod}.csv", $csv)
            );
            $res = $this->orchestrator->processImportJob($job, $this->adminA);
            $this->assertSame(ImportJob::STATUS_COMPLETED, $res->status, "Failed module {$mod}");
        }

        // 2. Opening Stock via StockMovementService (idempotent on retry)
        $prodCsv = "name,code,product_cost,product_price\nOil {$this->token},OIL-{$this->token},40,60";
        $prodJob = $this->orchestrator->createImportJob(
            $this->adminA,
            $this->storeA->id,
            'products',
            ImportModuleRegistry::MODE_OPERATIONAL,
            ImportModuleRegistry::DUPLICATE_UPSERT,
            UploadedFile::fake()->createWithContent('oil.csv', $prodCsv)
        );
        $this->orchestrator->processImportJob($prodJob, $this->adminA);
        $oil = Product::withoutGlobalScope('tenant')->where('tenant_id', $this->tenantA)->where('code', "OIL-{$this->token}")->firstOrFail();

        $stockCsv = "warehouse,code,quantity,unit_cost\n{$this->warehouseA->name},OIL-{$this->token},25,40";
        $stockJob = $this->orchestrator->createImportJob(
            $this->adminA,
            $this->storeA->id,
            'opening_stock',
            ImportModuleRegistry::MODE_OPENING_BALANCE,
            ImportModuleRegistry::DUPLICATE_SKIP,
            UploadedFile::fake()->createWithContent('opening_stock.csv', $stockCsv)
        );
        $this->orchestrator->processImportJob($stockJob, $this->adminA);

        $this->assertEquals(25, ManageStock::where('warehouse_id', $this->warehouseA->id)->where('product_id', $oil->id)->value('quantity'));
        $this->assertSame(1, StockMovement::where('reference_type', ImportJob::class)->where('reference_id', $stockJob->id)->count());

        // 3. Customer Opening Due & Supplier Opening Payable
        $dueCsv = "email,warehouse,opening_due\nwalkin.{$this->token}@test.com,{$this->warehouseA->name},500.00";
        $dueJob = $this->orchestrator->createImportJob(
            $this->adminA,
            $this->storeA->id,
            'customers',
            ImportModuleRegistry::MODE_OPENING_BALANCE,
            ImportModuleRegistry::DUPLICATE_SKIP,
            UploadedFile::fake()->createWithContent('cust_due.csv', $dueCsv)
        );
        $this->orchestrator->processImportJob($dueJob, $this->adminA);
        $cust = Customer::withoutGlobalScope('tenant')->where('tenant_id', $this->tenantA)->where('email', "walkin.{$this->token}@test.com")->firstOrFail();
        $this->assertTrue(Sale::withoutGlobalScope('tenant')->where('customer_id', $cust->id)->where('grand_total', 500.0)->exists());

        $payCsv = "email,warehouse,opening_payable\nvendor.{$this->token}@test.com,{$this->warehouseA->name},750.00";
        $payJob = $this->orchestrator->createImportJob(
            $this->adminA,
            $this->storeA->id,
            'suppliers',
            ImportModuleRegistry::MODE_OPENING_BALANCE,
            ImportModuleRegistry::DUPLICATE_SKIP,
            UploadedFile::fake()->createWithContent('supp_pay.csv', $payCsv)
        );
        $this->orchestrator->processImportJob($payJob, $this->adminA);
        $supp = Supplier::withoutGlobalScope('tenant')->where('tenant_id', $this->tenantA)->where('email', "vendor.{$this->token}@test.com")->firstOrFail();
        $this->assertTrue(Purchase::withoutGlobalScope('tenant')->where('supplier_id', $supp->id)->where('grand_total', 750.0)->exists());
    }

    /** @test */
    public function rbac_cross_tenant_and_idempotency_conflict_are_enforced(): void
    {
        $file1 = UploadedFile::fake()->createWithContent('p1.csv', "name,code\nItem1,C1");
        $file2 = UploadedFile::fake()->createWithContent('p2.csv', "name,code\nItem2,C2");

        // Cashier cannot import products
        try {
            $this->orchestrator->createImportJob($this->cashierA, $this->storeA->id, 'products', ImportModuleRegistry::MODE_OPERATIONAL, ImportModuleRegistry::DUPLICATE_SKIP, $file1);
            $this->fail('Expected AuthorizationException');
        } catch (AuthorizationException $e) {
            $this->assertStringContainsString('permission', $e->getMessage());
        }

        // Cross-tenant store rejected
        try {
            $this->orchestrator->createImportJob($this->adminA, $this->storeB->id, 'products', ImportModuleRegistry::MODE_OPERATIONAL, ImportModuleRegistry::DUPLICATE_SKIP, $file1);
            $this->fail('Expected AuthorizationException');
        } catch (AuthorizationException $e) {
            $this->assertStringContainsString('Cross-tenant', $e->getMessage());
        }

        // Same idempotency key with different file hash throws 409 Conflict
        $this->orchestrator->createImportJob($this->adminA, $this->storeA->id, 'products', ImportModuleRegistry::MODE_OPERATIONAL, ImportModuleRegistry::DUPLICATE_SKIP, $file1, [], [], 'dup_key_' . $this->token);
        $this->expectException(ConflictHttpException::class);
        $this->orchestrator->createImportJob($this->adminA, $this->storeA->id, 'products', ImportModuleRegistry::MODE_OPERATIONAL, ImportModuleRegistry::DUPLICATE_SKIP, $file2, [], [], 'dup_key_' . $this->token);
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
