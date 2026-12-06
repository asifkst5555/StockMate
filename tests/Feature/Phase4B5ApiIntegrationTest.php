<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\PlanFeature;
use App\Models\Role;
use App\Models\Store;
use App\Models\Subscription;
use App\Models\User;
use App\Models\UserStore;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class Phase4B5ApiIntegrationTest extends TestCase
{
    use DatabaseTransactions;

    private string $tenantA;
    private string $tenantB;
    private Store $storeA;
    private Store $storeB;
    private User $adminA;
    private User $adminB;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->tenantA = (string) Str::uuid();
        $this->tenantB = (string) Str::uuid();

        DB::table('tenants')->insert([
            [
                'id' => $this->tenantA,
                'store_id' => 'p4b5_sA_' . uniqid(),
                'data' => json_encode(['email' => 'tenant_a_' . uniqid() . '@example.com']),
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id' => $this->tenantB,
                'store_id' => 'p4b5_sB_' . uniqid(),
                'data' => json_encode(['email' => 'tenant_b_' . uniqid() . '@example.com']),
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $manageReports = Permission::firstOrCreate([
            'name' => 'manage_reports',
            'guard_name' => 'web',
        ]);
        $manageProducts = Permission::firstOrCreate([
            'name' => 'manage_products',
            'guard_name' => 'web',
        ]);

        $adminRole = Role::firstOrCreate(['name' => Role::ADMIN, 'guard_name' => 'web']);
        $adminRole->givePermissionTo([$manageReports, $manageProducts]);

        $this->adminA = User::create([
            'tenant_id' => $this->tenantA,
            'first_name' => 'Admin',
            'last_name' => 'A',
            'email' => 'p4b5_admin_a_' . uniqid() . '@example.com',
            'email_verified_at' => now(),
            'password' => Hash::make('password123'),
            'status' => true,
        ]);
        $this->adminA->assignRole($adminRole);
        $this->adminA->givePermissionTo([$manageReports, $manageProducts]);

        $this->adminB = User::create([
            'tenant_id' => $this->tenantB,
            'first_name' => 'Admin',
            'last_name' => 'B',
            'email' => 'p4b5_admin_b_' . uniqid() . '@example.com',
            'email_verified_at' => now(),
            'password' => Hash::make('password123'),
            'status' => true,
        ]);
        $this->adminB->assignRole($adminRole);

        $this->storeA = Store::create([
            'tenant_id' => $this->tenantA,
            'user_id' => $this->adminA->id,
            'name' => 'Phase4B5 Store A',
            'status' => true,
        ]);

        $this->storeB = Store::create([
            'tenant_id' => $this->tenantB,
            'user_id' => $this->adminB->id,
            'name' => 'Phase4B5 Store B',
            'status' => true,
        ]);

        UserStore::create([
            'user_id' => $this->adminA->id,
            'store_id' => $this->storeA->id,
            'is_default' => true,
        ]);
        UserStore::create([
            'user_id' => $this->adminB->id,
            'store_id' => $this->storeB->id,
            'is_default' => true,
        ]);

        $currencyId = DB::table('currencies')->value('id');
        if (! $currencyId) {
            $currencyId = DB::table('currencies')->insertGetId([
                'name' => 'US Dollar',
                'code' => 'USD',
                'symbol' => '$',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $plan = Plan::create([
            'name' => 'Phase4B5 Plan ' . uniqid(),
            'price' => 0,
            'frequency' => Plan::MONTHLY ?? 1,
            'currency_id' => $currencyId,
        ]);

        PlanFeature::create([
            'plan_id' => $plan->id,
            'pos_management' => true,
            'reports' => true,
            'emails_support' => true,
            'sms_support' => true,
            'inventory_management' => true,
            'adjustments' => true,
            'roles_permission' => true,
        ]);

        Subscription::create([
            'user_id' => $this->adminA->id,
            'plan_id' => $plan->id,
            'status' => Subscription::ACTIVE,
            'start_date' => now()->subDay(),
            'end_date' => now()->addYear(),
        ]);

        Subscription::create([
            'user_id' => $this->adminB->id,
            'plan_id' => $plan->id,
            'status' => Subscription::ACTIVE,
            'start_date' => now()->subDay(),
            'end_date' => now()->addYear(),
        ]);
    }

    public function test_import_jobs_api_workflow_preview_process_reconcile_and_rollback(): void
    {
        Storage::fake('local');

        $this->actingAs($this->adminA, 'sanctum');

        $modRes = $this->getJson('/api/import-jobs/modules');
        $modRes->assertStatus(200)->assertJsonPath('success', true);

        $csv = "name\nP4B5 Test Brand\n";
        $file = UploadedFile::fake()->createWithContent('brands.csv', $csv);

        $createRes = $this->post('/api/import-jobs', [
            'store_id' => $this->storeA->id,
            'module' => 'brands',
            'mode' => 'operational',
            'duplicate_strategy' => 'skip',
            'file' => $file,
        ]);
        $createRes->assertStatus(200)->assertJsonPath('success', true);
        $jobId = $createRes->json('data.id');
        $this->assertNotEmpty($jobId);

        $previewRes = $this->postJson("/api/import-jobs/{$jobId}/preview", [
            'mapping' => ['name' => 'name'],
        ]);
        $previewRes->assertStatus(200)->assertJsonPath('success', true);
        $this->assertCount(1, $previewRes->json('data.preview_rows'));

        $processRes = $this->postJson("/api/import-jobs/{$jobId}/process", [
            'queue' => false,
        ]);
        $processRes->assertStatus(200)->assertJsonPath('data.status', 'completed');

        $reconcileRes = $this->getJson("/api/import-jobs/{$jobId}/reconcile");
        $reconcileRes->assertStatus(200)->assertJsonPath('success', true);

        $rollbackRes = $this->postJson("/api/import-jobs/{$jobId}/rollback");
        $rollbackRes->assertStatus(200)->assertJsonPath('success', true);
    }

    public function test_custom_reports_exports_list_enforces_store_isolation(): void
    {
        $this->actingAs($this->adminA, 'sanctum');

        $okRes = $this->getJson("/api/custom-reports/exports?store_id={$this->storeA->id}");
        $okRes->assertStatus(200)->assertJsonPath('success', true);

        $crossTenantRes = $this->getJson("/api/custom-reports/exports?store_id={$this->storeB->id}");
        $crossTenantRes->assertStatus(403);
    }
}
