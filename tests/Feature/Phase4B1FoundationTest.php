<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\ExportJob;
use App\Models\ImportJob;
use App\Models\ImportJobRecord;
use App\Models\ReportTemplate;
use App\Models\Role;
use App\Models\Sale;
use App\Models\Store;
use App\Models\User;
use App\Models\UserStore;
use App\Services\Importing\ImportLineageService;
use App\Services\Importing\ImportModuleRegistry;
use App\Services\Reporting\ReportAuthorizationService;
use App\Services\Reporting\ReportModuleRegistry;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Tests\TestCase;

class Phase4B1FoundationTest extends TestCase
{
    use DatabaseTransactions;

    private string $token;
    private string $tenantA;
    private string $tenantB;
    private User $adminA;
    private User $staffA1;
    private User $staffA2;
    private User $adminB;
    private Store $storeA1;
    private Store $storeA2;
    private Store $storeB1;

    protected function setUp(): void
    {
        parent::setUp();

        $this->token = Str::lower(Str::random(8));
        $this->tenantA = 'p4b1_tA_' . $this->token;
        $this->tenantB = 'p4b1_tB_' . $this->token;

        DB::table('tenants')->insert([
            ['id' => $this->tenantA, 'store_id' => 'p4b1_sA_' . $this->token, 'created_at' => now(), 'updated_at' => now(), 'data' => '{}'],
            ['id' => $this->tenantB, 'store_id' => 'p4b1_sB_' . $this->token, 'created_at' => now(), 'updated_at' => now(), 'data' => '{}'],
        ]);

        $this->adminA = $this->makeUser($this->tenantA, 'AdminA', Role::ADMIN);
        $this->adminB = $this->makeUser($this->tenantB, 'AdminB', Role::ADMIN);

        $cashierRole = Role::withoutGlobalScopes()->create([
            'name' => 'p4b1_cashier_' . $this->token,
            'display_name' => 'Cashier',
            'guard_name' => 'web',
            'tenant_id' => $this->tenantA,
        ]);
        foreach (['manage_sale', 'manage_pos_screen'] as $permName) {
            $perm = Permission::firstOrCreate(['name' => $permName, 'guard_name' => 'web']);
            $cashierRole->givePermissionTo($perm);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->staffA1 = $this->makeUser($this->tenantA, 'StaffA1', $cashierRole->name);
        $this->staffA2 = $this->makeUser($this->tenantA, 'StaffA2', $cashierRole->name);

        $this->storeA1 = Store::create(['name' => 'Store A1 ' . $this->token, 'tenant_id' => $this->tenantA, 'user_id' => $this->adminA->id, 'status' => 1]);
        $this->storeA2 = Store::create(['name' => 'Store A2 ' . $this->token, 'tenant_id' => $this->tenantA, 'user_id' => $this->adminA->id, 'status' => 1]);
        $this->storeB1 = Store::create(['name' => 'Store B1 ' . $this->token, 'tenant_id' => $this->tenantB, 'user_id' => $this->adminB->id, 'status' => 1]);

        UserStore::create(['user_id' => $this->adminA->id, 'store_id' => $this->storeA1->id]);
        UserStore::create(['user_id' => $this->adminA->id, 'store_id' => $this->storeA2->id]);
        UserStore::create(['user_id' => $this->staffA1->id, 'store_id' => $this->storeA1->id]);
        UserStore::create(['user_id' => $this->staffA2->id, 'store_id' => $this->storeA1->id]);
        UserStore::create(['user_id' => $this->adminB->id, 'store_id' => $this->storeB1->id]);
    }

    /** @test */
    public function registries_enforce_cost_rbac_and_valid_modes_and_operators(): void
    {
        // Cashier without manage_products/ADMIN cannot see sensitive cost/profit fields/metrics
        $cashierModules = ReportModuleRegistry::getModulesForUser($this->staffA1);
        $this->assertArrayHasKey('sales', $cashierModules);
        $this->assertArrayNotHasKey('product_cost', $cashierModules['sales']['fields']);
        $this->assertArrayNotHasKey('gross_profit', $cashierModules['sales']['calculated_metrics']);
        $this->assertFalse(ReportModuleRegistry::isFieldAllowedForUser('sales', 'product_cost', $this->staffA1));

        // Admin sees cost/profit fields
        $adminModules = ReportModuleRegistry::getModulesForUser($this->adminA);
        $this->assertArrayHasKey('product_cost', $adminModules['sales']['fields']);
        $this->assertArrayHasKey('gross_profit', $adminModules['sales']['calculated_metrics']);
        $this->assertTrue(ReportModuleRegistry::isFieldAllowedForUser('sales', 'product_cost', $this->adminA));

        // Operators & Aggregations
        $this->assertTrue(ReportModuleRegistry::isValidOperator('between'));
        $this->assertFalse(ReportModuleRegistry::isValidOperator('RAW_SQL'));
        $this->assertTrue(ReportModuleRegistry::isValidAggregation('sum'));
        $this->assertFalse(ReportModuleRegistry::isValidAggregation('exec'));

        // ImportModuleRegistry
        $this->assertTrue(ImportModuleRegistry::supportsMode('products', ImportModuleRegistry::MODE_OPERATIONAL));
        $this->assertTrue(ImportModuleRegistry::supportsMode('opening_stock', ImportModuleRegistry::MODE_OPENING_BALANCE));
        $this->assertTrue(ImportModuleRegistry::supportsMode('sales', ImportModuleRegistry::MODE_HISTORICAL_MIGRATION));
        $this->assertTrue(ImportModuleRegistry::isFinancialOrStockModule('sales'));
        $this->assertFalse(ImportModuleRegistry::isFinancialOrStockModule('brands'));
    }

    /** @test */
    public function tenant_isolation_store_ownership_and_template_visibility_work_strictly(): void
    {
        $auth = app(ReportAuthorizationService::class);

        // Store membership
        $this->assertSame($this->storeA1->id, $auth->assertUserBelongsToStore($this->staffA1, $this->storeA1->id)->id);

        // StaffA1 does NOT belong to StoreA2 or StoreB1
        try {
            $auth->assertUserBelongsToStore($this->staffA1, $this->storeA2->id);
            $this->fail('Expected AuthorizationException for non-member store');
        } catch (AuthorizationException $e) {
            $this->assertStringContainsString('does not belong', $e->getMessage());
        }

        try {
            $auth->assertUserBelongsToStore($this->staffA1, $this->storeB1->id);
            $this->fail('Expected AuthorizationException for cross-tenant store');
        } catch (AuthorizationException $e) {
            $this->assertStringContainsString('Cross-tenant', $e->getMessage());
        }

        // Private template: visible only to creator
        $privateTpl = ReportTemplate::create([
            'tenant_id' => $this->tenantA,
            'store_id' => $this->storeA1->id,
            'user_id' => $this->staffA1->id,
            'name' => 'My Private Sales',
            'module' => 'sales',
            'config_json' => ['columns' => ['reference_code', 'grand_total']],
            'visibility' => ReportTemplate::VISIBILITY_PRIVATE,
        ]);

        $this->assertTrue($auth->canViewTemplate($privateTpl, $this->staffA1));
        $this->assertFalse($auth->canViewTemplate($privateTpl, $this->staffA2));
        $this->assertFalse($auth->canViewTemplate($privateTpl, $this->adminB));

        // Store-shared template: visible to StaffA2 in same store, editable by creator or AdminA only
        $sharedTpl = ReportTemplate::create([
            'tenant_id' => $this->tenantA,
            'store_id' => $this->storeA1->id,
            'user_id' => $this->staffA1->id,
            'name' => 'Store Shared Sales',
            'module' => 'sales',
            'config_json' => ['columns' => ['reference_code', 'grand_total']],
            'visibility' => ReportTemplate::VISIBILITY_STORE_SHARED,
        ]);

        $this->assertTrue($auth->canViewTemplate($sharedTpl, $this->staffA2));
        $this->assertFalse($auth->canModifyTemplate($sharedTpl, $this->staffA2));
        $this->assertTrue($auth->canModifyTemplate($sharedTpl, $this->adminA));
        $this->assertFalse($auth->canViewTemplate($sharedTpl, $this->adminB));
    }

    /** @test */
    public function export_download_authorization_revalidates_expiry_ownership_and_cost_rbac(): void
    {
        $auth = app(ReportAuthorizationService::class);

        $validExport = ExportJob::create([
            'tenant_id' => $this->tenantA,
            'store_id' => $this->storeA1->id,
            'user_id' => $this->staffA1->id,
            'module' => 'sales',
            'format' => 'xlsx',
            'status' => ExportJob::STATUS_COMPLETED,
            'config_json' => ['columns' => ['reference_code', 'grand_total']],
            'file_path' => 'exports/test.xlsx',
            'expires_at' => now()->addHours(24),
        ]);

        $this->assertTrue($auth->canDownloadExport($validExport, $this->staffA1));
        $this->assertFalse($auth->canDownloadExport($validExport, $this->adminB));

        // Expired export denied
        $validExport->expires_at = now()->subMinute();
        $this->assertFalse($auth->canDownloadExport($validExport, $this->staffA1));

        // Export containing product_cost denied for cashier even if owned
        $costExport = ExportJob::create([
            'tenant_id' => $this->tenantA,
            'store_id' => $this->storeA1->id,
            'user_id' => $this->staffA1->id,
            'module' => 'sales',
            'format' => 'xlsx',
            'status' => ExportJob::STATUS_COMPLETED,
            'config_json' => ['columns' => ['reference_code', 'product_cost'], 'includes_cost' => true],
            'file_path' => 'exports/cost.xlsx',
            'expires_at' => now()->addHours(24),
        ]);

        $this->assertFalse($auth->canDownloadExport($costExport, $this->staffA1));
        $this->assertTrue($auth->canDownloadExport($costExport, $this->adminA));
    }

    /** @test */
    public function import_lineage_tracks_hashes_and_enforces_safe_rollback_and_financial_protection(): void
    {
        /** @var ImportLineageService $lineage */
        $lineage = app(ImportLineageService::class);

        // 1. Master data update rollback restores before_snapshot_json when unmodified
        $brand = Brand::create(['name' => 'Original Brand ' . $this->token, 'tenant_id' => $this->tenantA]);
        $brandJob = ImportJob::create([
            'tenant_id' => $this->tenantA,
            'store_id' => $this->storeA1->id,
            'user_id' => $this->adminA->id,
            'module' => 'brands',
            'mode' => ImportModuleRegistry::MODE_OPERATIONAL,
            'duplicate_strategy' => ImportModuleRegistry::DUPLICATE_UPDATE,
            'file_path' => 'imports/brands.csv',
            'file_name' => 'brands.csv',
            'status' => ImportJob::STATUS_COMPLETED,
        ]);

        $before = ['name' => $brand->name];
        $brand->update(['name' => 'Imported Brand ' . $this->token]);
        $after = ['name' => $brand->name];

        $rec = $lineage->recordUpdated($brandJob, Brand::class, $brand->id, $before, $after);
        $this->assertNotNull($rec->before_hash);
        $this->assertNotNull($rec->after_hash);
        $this->assertNotSame($rec->before_hash, $rec->after_hash);

        $result = $lineage->rollbackImportJob($brandJob, $this->adminA);
        $this->assertSame(1, $result['reversed_records']);
        $this->assertSame('Original Brand ' . $this->token, $brand->fresh()->name);

        // 2. Financial/stock import job CANNOT silently delete records without compensating reverser
        $salesJob = ImportJob::create([
            'tenant_id' => $this->tenantA,
            'store_id' => $this->storeA1->id,
            'user_id' => $this->adminA->id,
            'module' => 'sales',
            'mode' => ImportModuleRegistry::MODE_HISTORICAL_MIGRATION,
            'duplicate_strategy' => ImportModuleRegistry::DUPLICATE_SKIP,
            'file_path' => 'imports/sales.csv',
            'file_name' => 'sales.csv',
            'status' => ImportJob::STATUS_COMPLETED,
        ]);
        $lineage->recordCreated($salesJob, Sale::class, 999999, ['reference_code' => 'HIST-001']);

        try {
            $lineage->rollbackImportJob($salesJob, $this->adminA);
            $this->fail('Expected UnprocessableEntityHttpException when no compensating reverser is provided');
        } catch (UnprocessableEntityHttpException $e) {
            $this->assertStringContainsString('controlled compensating reversal handler is required', $e->getMessage());
        }

        // With controlled compensating reverser, reversal_reference is recorded
        $compResult = $lineage->rollbackImportJob(
            $salesJob,
            $this->adminA,
            null,
            fn (ImportJobRecord $r) => 'REV_' . $r->id
        );
        $this->assertSame(1, $compResult['compensated_records']);
        $this->assertSame(ImportJob::STATUS_ROLLED_BACK, $salesJob->fresh()->status);
    }

    /** @test */
    public function phase_4b1_tables_exist_and_legacy_product_import_tables_remain_intact(): void
    {
        foreach ([
            'report_templates',
            'report_schedules',
            'export_jobs',
            'import_jobs',
            'import_job_errors',
            'import_job_records',
            'product_imports',
            'product_import_errors',
        ] as $table) {
            $this->assertTrue(Schema::hasTable($table), "Missing table {$table}");
        }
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
