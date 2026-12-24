<?php

namespace Tests\Feature;

use App\Exports\ExpenseWarehouseReportExport;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\MultiTenant;
use App\Models\Plan;
use App\Models\PlanFeature;
use Spatie\Permission\Models\Permission;
use App\Models\Role;
use App\Models\Setting;
use App\Models\Store;
use App\Models\Subscription;
use App\Models\User;
use App\Models\UserStore;
use App\Models\Warehouse;
use App\Services\DynamicForm\DynamicFormConfigurationService;
use App\Services\DynamicForm\DynamicFormFieldRegistry;
use App\Services\DynamicForm\DynamicFormValidationService;
use App\Services\ProfitCalculationService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ExpenseManagementDynamicFormTest extends TestCase
{
    protected User $storeAAdmin;
    protected User $storeBAdmin;
    protected Store $storeA;
    protected Store $storeB;
    protected Warehouse $warehouseA1;
    protected Warehouse $warehouseA2;
    protected Warehouse $warehouseB1;
    protected ExpenseCategory $categoryA;
    protected ExpenseCategory $categoryB;
    protected DynamicFormConfigurationService $configService;
    protected DynamicFormValidationService $validationService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildSchema();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->configService = app(DynamicFormConfigurationService::class);
        $this->validationService = app(DynamicFormValidationService::class);

        $this->seedPermissionsAndRoles();
        [$this->storeAAdmin, $this->storeA] = $this->createTenantAdmin('StoreA');
        [$this->storeBAdmin, $this->storeB] = $this->createTenantAdmin('StoreB');

        $this->warehouseA1 = Warehouse::withoutGlobalScopes()->create([
            'tenant_id' => $this->storeA->tenant_id,
            'name' => 'Store A Main Warehouse',
            'phone' => '1111111111',
            'country' => 'US',
            'city' => 'Austin',
            'email' => 'wha1@test.local',
        ]);
        $this->warehouseA2 = Warehouse::withoutGlobalScopes()->create([
            'tenant_id' => $this->storeA->tenant_id,
            'name' => 'Store A Secondary Warehouse',
            'phone' => '2222222222',
            'country' => 'US',
            'city' => 'Dallas',
            'email' => 'wha2@test.local',
        ]);
        $this->warehouseB1 = Warehouse::withoutGlobalScopes()->create([
            'tenant_id' => $this->storeB->tenant_id,
            'name' => 'Store B Warehouse',
            'phone' => '3333333333',
            'country' => 'US',
            'city' => 'Miami',
            'email' => 'whb1@test.local',
        ]);

        $this->categoryA = ExpenseCategory::withoutGlobalScopes()->create([
            'tenant_id' => $this->storeA->tenant_id,
            'name' => 'Utilities',
            'is_active' => true,
        ]);
        $this->categoryB = ExpenseCategory::withoutGlobalScopes()->create([
            'tenant_id' => $this->storeB->tenant_id,
            'name' => 'Store B Category',
            'is_active' => true,
        ]);

        Setting::create(['tenant_id' => $this->storeA->tenant_id, 'key' => 'expense_code', 'value' => 'EX']);
        Setting::create(['tenant_id' => $this->storeB->tenant_id, 'key' => 'expense_code', 'value' => 'EX']);
    }

    private function buildSchema(): void
    {
        Schema::dropAllTables();

        Schema::create('tenants', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->unsignedBigInteger('store_id')->nullable();
            $table->json('data')->nullable();
            $table->timestamps();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('first_name')->default('Test');
            $table->string('last_name')->default('User');
            $table->string('email')->unique();
            $table->string('phone')->nullable();
            $table->string('password');
            $table->string('language')->default('en');
            $table->timestamp('email_verified_at')->nullable();
            $table->tinyInteger('status')->default(1);
            $table->timestamps();
        });

        Schema::create('stores', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('user_id');
            $table->boolean('status')->default(true);
            $table->timestamps();
        });

        Schema::create('user_stores', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('store_id');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('owner_user_id')->nullable();
            $table->unsignedBigInteger('store_id')->nullable();
            $table->string('name');
            $table->string('display_name')->nullable();
            $table->string('guard_name')->default('web');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('display_name')->nullable();
            $table->string('guard_name')->default('web');
            $table->timestamps();
        });

        Schema::create('model_has_roles', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
        });

        Schema::create('model_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
        });

        Schema::create('role_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('key');
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::create('sadmin_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::create('system_notifications', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('category')->nullable();
            $table->string('event_type')->nullable();
            $table->string('priority')->nullable();
            $table->string('title')->nullable();
            $table->text('message')->nullable();
            $table->string('action_url')->nullable();
            $table->string('entity_type')->nullable();
            $table->unsignedBigInteger('entity_id')->nullable();
            $table->boolean('is_read')->default(false);
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });

        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('name')->default('Free');
            $table->integer('frequency')->default(1);
            $table->double('price')->default(0);
            $table->integer('no_of_stores')->nullable();
            $table->boolean('pos_management')->default(1);
            $table->boolean('reports')->default(1);
            $table->boolean('emails_support')->default(1);
            $table->boolean('sms_support')->default(1);
            $table->boolean('inventory_management')->default(1);
            $table->boolean('adjustments')->default(1);
            $table->boolean('roles_permission')->default(1);
            $table->timestamps();
        });

        Schema::create('plan_features', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('plan_id');
            $table->boolean('pos_management')->default(1);
            $table->boolean('reports')->default(1);
            $table->boolean('emails_support')->default(1);
            $table->boolean('sms_support')->default(1);
            $table->boolean('inventory_management')->default(1);
            $table->boolean('adjustments')->default(1);
            $table->boolean('roles_permission')->default(1);
            $table->timestamps();
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('plan_id');
            $table->integer('payment_type')->default(0);
            $table->double('plan_amount')->default(0);
            $table->double('payable_amount')->default(0);
            $table->integer('plan_frequency')->default(1);
            $table->dateTime('start_date');
            $table->dateTime('end_date');
            $table->integer('status')->default(1);
            $table->boolean('is_paid')->default(1);
            $table->timestamps();
        });

        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->string('phone')->nullable();
            $table->string('country')->nullable();
            $table->string('city')->nullable();
            $table->string('email')->nullable();
            $table->string('zip_code')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('archived_at')->nullable();
            $table->unsignedBigInteger('archived_by')->nullable();
            $table->string('archive_reason')->nullable();
            $table->timestamps();
        });

        Schema::create('expense_categories', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('archived_at')->nullable();
            $table->unsignedBigInteger('archived_by')->nullable();
            $table->string('archive_reason')->nullable();
            $table->timestamps();
        });

        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->date('date');
            $table->unsignedBigInteger('warehouse_id')->nullable();
            $table->unsignedBigInteger('expense_category_id');
            $table->double('amount');
            $table->string('reference_code')->nullable();
            $table->text('details')->nullable();
            $table->string('title')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('lifecycle_state')->default('posted');
            $table->timestamp('reversed_at')->nullable();
            $table->unsignedBigInteger('reversed_by')->nullable();
            $table->string('lifecycle_reason')->nullable();
            $table->timestamps();
        });

        Schema::create('store_form_field_settings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('store_id');
            $table->string('tenant_id')->nullable();
            $table->string('form_key', 100);
            $table->string('field_key', 100);
            $table->boolean('is_visible')->default(true);
            $table->boolean('is_required')->default(false);
            $table->string('custom_label')->nullable();
            $table->string('help_text')->nullable();
            $table->string('default_value')->nullable();
            $table->timestamps();
            $table->unique(['store_id', 'form_key', 'field_key'], 'store_form_field_unique');
        });

        // Minimal tables used by ProfitCalculationService
        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->date('date');
            $table->unsignedBigInteger('warehouse_id')->nullable();
            $table->double('grand_total')->default(0);
            $table->string('lifecycle_state')->default('posted');
            $table->timestamps();
        });
        Schema::create('sale_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('sale_id');
            $table->unsignedBigInteger('product_id');
            $table->double('quantity')->default(0);
            $table->double('product_cost')->nullable();
            $table->timestamps();
        });
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->double('product_cost')->nullable();
            $table->timestamps();
        });
        Schema::create('purchases', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->date('date');
            $table->unsignedBigInteger('warehouse_id')->nullable();
            $table->double('grand_total')->default(0);
            $table->string('lifecycle_state')->default('posted');
            $table->timestamps();
        });
        Schema::create('purchases_return', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->date('date');
            $table->unsignedBigInteger('warehouse_id')->nullable();
            $table->double('grand_total')->default(0);
            $table->string('lifecycle_state')->default('posted');
            $table->timestamps();
        });
        Schema::create('sales_return', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('sale_id')->nullable();
            $table->date('date');
            $table->unsignedBigInteger('warehouse_id')->nullable();
            $table->double('grand_total')->default(0);
            $table->integer('status')->default(1);
            $table->string('lifecycle_state')->default('posted');
            $table->timestamps();
        });
        Schema::create('sale_return_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('sale_return_id');
            $table->unsignedBigInteger('product_id');
            $table->double('quantity')->default(0);
            $table->double('product_cost')->nullable();
            $table->timestamps();
        });
        Schema::create('sales_payments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('sale_id');
            $table->date('payment_date');
            $table->double('amount')->default(0);
            $table->timestamps();
        });
    }

    private function seedPermissionsAndRoles(): void
    {
        Role::firstOrCreate(['name' => Role::SUPER_ADMIN, 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => Role::ADMIN, 'guard_name' => 'web']);

        $perms = [
            'manage_setting',
            'manage_expenses',
            'view_expenses',
            'create_expenses',
            'edit_expenses',
            'delete_expenses',
            'view_operational_reports',
            'view_profit_loss_reports',
            'manage_reports',
            'export_custom_reports',
            'manage_customers',
            'manage_suppliers',
            'manage_products',
        ];

        foreach ($perms as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }
    }

    private function createTenantAdmin(string $prefix): array
    {
        $user = User::withoutGlobalScope('tenant')->create([
            'first_name' => $prefix,
            'last_name' => 'Admin',
            'email' => strtolower($prefix) . '_' . uniqid() . '@stockmate.local',
            'phone' => '5550001111',
            'password' => Hash::make('Password@123'),
            'email_verified_at' => now(),
            'status' => 1,
        ]);
        $user->assignRole(Role::ADMIN);
        $user->givePermissionTo([
            'manage_setting',
            'manage_expenses',
            'view_expenses',
            'create_expenses',
            'edit_expenses',
            'delete_expenses',
            'view_operational_reports',
            'view_profit_loss_reports',
            'manage_reports',
            'export_custom_reports',
        ]);

        $store = Store::create([
            'name' => $prefix . ' Store',
            'user_id' => $user->id,
            'status' => 1,
        ]);

        $tenant = MultiTenant::create(['store_id' => $store->id]);
        $store->update(['tenant_id' => $tenant->id]);
        $user->update(['tenant_id' => $tenant->id]);
        UserStore::create(['user_id' => $user->id, 'store_id' => $store->id]);

        $plan = Plan::create([
            'name' => "{$prefix} Plan",
            'price' => 0,
            'frequency' => Plan::MONTHLY,
            'no_of_stores' => 5,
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
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'payment_type' => Subscription::TYPE_MANUAL,
            'plan_amount' => 0,
            'payable_amount' => 0,
            'plan_frequency' => Plan::MONTHLY,
            'start_date' => now()->subDay(),
            'end_date' => now()->addMonth(),
            'status' => Subscription::ACTIVE,
            'is_paid' => true,
        ]);

        return [$user->fresh(), $store->fresh()];
    }

    public function test_1_create_expense_without_warehouse_succeeds_as_store_level(): void
    {
        Sanctum::actingAs($this->storeAAdmin, ['*']);

        $response = $this->postJson('/api/expenses', [
            'date' => '2026-12-20',
            'expense_category_id' => $this->categoryA->id,
            'amount' => 125.75,
            'title' => 'Monthly Software Subscription',
            'details' => 'Store-wide SaaS license',
        ]);

        $response->assertStatus(201);
        $response->assertJsonPath('data.attributes.warehouse_id', null);
        $response->assertJsonPath('data.attributes.warehouse_name', null);
        $response->assertJsonPath('data.attributes.is_store_level', true);
        $response->assertJsonPath('data.attributes.amount', 125.75);

        $this->assertDatabaseHas('expenses', [
            'id' => $response->json('data.id'),
            'tenant_id' => $this->storeA->tenant_id,
            'warehouse_id' => null,
            'title' => 'Monthly Software Subscription',
        ]);
    }

    public function test_2_create_expense_with_warehouse_preserves_warehouse_relationship(): void
    {
        Sanctum::actingAs($this->storeAAdmin, ['*']);

        $response = $this->postJson('/api/expenses', [
            'date' => '2026-12-20',
            'warehouse_id' => $this->warehouseA1->id,
            'expense_category_id' => $this->categoryA->id,
            'amount' => 300.50,
            'title' => 'Forklift Fuel',
        ]);

        $response->assertStatus(201);
        $response->assertJsonPath('data.attributes.warehouse_id', $this->warehouseA1->id);
        $response->assertJsonPath('data.attributes.warehouse_name', 'Store A Main Warehouse');
        $response->assertJsonPath('data.attributes.is_store_level', false);
    }

    public function test_3_create_expense_without_title_succeeds(): void
    {
        Sanctum::actingAs($this->storeAAdmin, ['*']);

        $response = $this->postJson('/api/expenses', [
            'date' => '2026-12-20',
            'expense_category_id' => $this->categoryA->id,
            'amount' => 45.00,
            'title' => '',
            'warehouse_id' => '',
        ]);

        $response->assertStatus(201);
        $response->assertJsonPath('data.attributes.title', null);
        $response->assertJsonPath('data.attributes.warehouse_id', null);
    }

    public function test_4_reject_missing_or_non_positive_amount(): void
    {
        Sanctum::actingAs($this->storeAAdmin, ['*']);

        $missingAmount = $this->postJson('/api/expenses', [
            'date' => '2026-12-20',
            'expense_category_id' => $this->categoryA->id,
            'title' => 'Missing Amount',
        ]);
        $missingAmount->assertStatus(422);

        $zeroAmount = $this->postJson('/api/expenses', [
            'date' => '2026-12-20',
            'expense_category_id' => $this->categoryA->id,
            'amount' => 0,
            'title' => 'Zero Amount',
        ]);
        $zeroAmount->assertStatus(422);
    }

    public function test_5_reject_missing_date(): void
    {
        Sanctum::actingAs($this->storeAAdmin, ['*']);

        $response = $this->postJson('/api/expenses', [
            'expense_category_id' => $this->categoryA->id,
            'amount' => 50.00,
            'title' => 'Missing Date',
        ]);

        $response->assertStatus(422);
    }

    public function test_6_reject_invalid_or_cross_tenant_category(): void
    {
        Sanctum::actingAs($this->storeAAdmin, ['*']);

        $missingCat = $this->postJson('/api/expenses', [
            'date' => '2026-12-20',
            'amount' => 50.00,
        ]);
        $missingCat->assertStatus(422);

        $crossTenantCat = $this->postJson('/api/expenses', [
            'date' => '2026-12-20',
            'expense_category_id' => $this->categoryB->id,
            'amount' => 50.00,
        ]);
        $crossTenantCat->assertStatus(422);
    }

    public function test_7_and_8_store_level_and_warehouse_specific_reporting_and_filters(): void
    {
        Sanctum::actingAs($this->storeAAdmin, ['*']);

        // Store-level expense ($100) + Warehouse A1 expense ($250) + Warehouse A2 expense ($50)
        $storeLevel = Expense::create([
            'tenant_id' => $this->storeA->tenant_id,
            'date' => '2026-12-20',
            'warehouse_id' => null,
            'expense_category_id' => $this->categoryA->id,
            'amount' => 100.00,
            'title' => 'Store-Level Rent',
            'reference_code' => 'EX_111',
        ]);
        $wh1Expense = Expense::create([
            'tenant_id' => $this->storeA->tenant_id,
            'date' => '2026-12-20',
            'warehouse_id' => $this->warehouseA1->id,
            'expense_category_id' => $this->categoryA->id,
            'amount' => 250.00,
            'title' => 'Warehouse 1 Power',
            'reference_code' => 'EX_112',
        ]);
        $wh2Expense = Expense::create([
            'tenant_id' => $this->storeA->tenant_id,
            'date' => '2026-12-21',
            'warehouse_id' => $this->warehouseA2->id,
            'expense_category_id' => $this->categoryA->id,
            'amount' => 50.00,
            'title' => 'Warehouse 2 Water',
            'reference_code' => 'EX_113',
        ]);

        // 1. Listing all expenses returns both store-level and warehouse-specific
        $allList = $this->getJson('/api/expenses')->assertStatus(200);
        $this->assertCount(3, $allList->json('data'));

        // 2. Filtering by warehouse_id=all or null returns all 3 safely
        $allParamList = $this->getJson('/api/expenses?warehouse_id=all')->assertStatus(200);
        $this->assertCount(3, $allParamList->json('data'));

        // 3. Filtering by specific warehouse_id returns only that warehouse
        $wh1List = $this->getJson('/api/expenses?warehouse_id=' . $this->warehouseA1->id)->assertStatus(200);
        $this->assertCount(1, $wh1List->json('data'));
        $this->assertEquals($wh1Expense->id, $wh1List->json('data.0.id'));

        // 4. Filtering by store_level returns only null warehouse_id expenses
        $storeOnlyList = $this->getJson('/api/expenses?warehouse_id=store_level')->assertStatus(200);
        $this->assertCount(1, $storeOnlyList->json('data'));
        $this->assertEquals($storeLevel->id, $storeOnlyList->json('data.0.id'));

        // 5. ProfitCalculationService includes all 3 ($400) store-wide, and $250 when filtered to warehouseA1
        ProfitCalculationService::invalidateCacheForTenant($this->storeA->tenant_id);
        $profitService = app(ProfitCalculationService::class);

        $storeWideSummary = $profitService->getProfitLossSummary('2026-12-01', '2026-12-31', null);
        $this->assertEquals(400.0, $storeWideSummary['expenses']);
        $this->assertEquals(-400.0, $storeWideSummary['net_profit']);

        $storeWideChart = $profitService->getProfitabilityChartSeries('2026-12-20', '2026-12-22', null, 'daily');
        $this->assertEquals(400.0, $storeWideChart['totals']['expenses']);
        $this->assertEquals(350.0, $storeWideChart['series'][0]['expenses']); // 100 + 250 on Dec 20
        $this->assertEquals(50.0, $storeWideChart['series'][1]['expenses']);  // 50 on Dec 21

        $wh1Summary = $profitService->getProfitLossSummary('2026-12-01', '2026-12-31', $this->warehouseA1->id);
        $this->assertEquals(250.0, $wh1Summary['expenses']);

        // 6. ExpenseWarehouseReportExport handles all and specific warehouse safely
        request()->query->set('warehouse_id', 'all');
        $exportAll = (new ExpenseWarehouseReportExport())->view();
        $this->assertCount(3, $exportAll->getData()['expenses']);

        request()->query->set('warehouse_id', (string) $this->warehouseA2->id);
        $exportWh2 = (new ExpenseWarehouseReportExport())->view();
        $this->assertCount(1, $exportWh2->getData()['expenses']);
        $this->assertEquals($wh2Expense->id, $exportWh2->getData()['expenses']->first()->id);
        request()->query->remove('warehouse_id');
    }

    public function test_9_per_store_expense_form_configuration_and_isolation(): void
    {
        Sanctum::actingAs($this->storeAAdmin, ['*']);

        // Default config matches required baseline
        $defaultResp = $this->getJson("/api/form-field-settings?form_key=expense&store_id={$this->storeA->id}")
            ->assertStatus(200);
        $this->assertTrue($defaultResp->json('data.fields.date.is_visible'));
        $this->assertTrue($defaultResp->json('data.fields.date.is_required'));
        $this->assertTrue($defaultResp->json('data.fields.date.is_protected'));
        $this->assertTrue($defaultResp->json('data.fields.title.is_visible'));
        $this->assertFalse($defaultResp->json('data.fields.title.is_required'));
        $this->assertTrue($defaultResp->json('data.fields.warehouse_id.is_visible'));
        $this->assertFalse($defaultResp->json('data.fields.warehouse_id.is_required'));
        $this->assertTrue($defaultResp->json('data.fields.expense_category_id.is_required'));
        $this->assertTrue($defaultResp->json('data.fields.expense_category_id.is_protected'));
        $this->assertTrue($defaultResp->json('data.fields.user_id.is_visible'));
        $this->assertFalse($defaultResp->json('data.fields.user_id.is_required'));
        $this->assertTrue($defaultResp->json('data.fields.amount.is_required'));
        $this->assertTrue($defaultResp->json('data.fields.amount.is_protected'));
        $this->assertTrue($defaultResp->json('data.fields.details.is_visible'));
        $this->assertFalse($defaultResp->json('data.fields.details.is_required'));

        // Save custom configuration for Store A
        $this->postJson('/api/form-field-settings', [
            'store_id' => $this->storeA->id,
            'form_key' => 'expense',
            'fields' => [
                'title' => [
                    'field_key' => 'title',
                    'is_visible' => true,
                    'is_required' => true,
                    'custom_label' => 'Expense Name',
                    'help_text' => 'Short name for accounting ledger.',
                ],
                'warehouse_id' => [
                    'field_key' => 'warehouse_id',
                    'is_visible' => false,
                    'is_required' => false,
                ],
            ],
        ])->assertStatus(200);

        // Store B remains completely isolated with defaults
        Sanctum::actingAs($this->storeBAdmin, ['*']);
        $storeBResp = $this->getJson("/api/form-field-settings?form_key=expense&store_id={$this->storeB->id}")
            ->assertStatus(200);
        $this->assertTrue($storeBResp->json('data.fields.warehouse_id.is_visible'));
        $this->assertFalse($storeBResp->json('data.fields.title.is_required'));
        $this->assertNull($storeBResp->json('data.fields.title.custom_label'));

        // Store A cannot modify Store B
        Sanctum::actingAs($this->storeAAdmin, ['*']);
        $this->postJson('/api/form-field-settings', [
            'store_id' => $this->storeB->id,
            'form_key' => 'expense',
            'fields' => ['title' => ['field_key' => 'title', 'is_visible' => false]],
        ])->assertStatus(403);
    }

    public function test_10_hidden_optional_and_protected_fields_with_historical_preservation(): void
    {
        Sanctum::actingAs($this->storeAAdmin, ['*']);

        // Create legacy/full expense with warehouse, title, details, user
        $expense = Expense::create([
            'tenant_id' => $this->storeA->tenant_id,
            'date' => '2026-12-18',
            'warehouse_id' => $this->warehouseA1->id,
            'expense_category_id' => $this->categoryA->id,
            'user_id' => $this->storeAAdmin->id,
            'amount' => 200.00,
            'title' => 'Historical Utility Bill',
            'details' => 'Original confidential invoice details',
            'reference_code' => 'EX_HIST_1',
        ]);

        // Attempt to tamper with protected fields (date, amount, expense_category_id) and hide warehouse/title/user/details
        $saved = $this->postJson('/api/form-field-settings', [
            'store_id' => $this->storeA->id,
            'form_key' => 'expense',
            'fields' => [
                'date' => ['field_key' => 'date', 'is_visible' => false, 'is_required' => false],
                'amount' => ['field_key' => 'amount', 'is_visible' => false, 'is_required' => false],
                'expense_category_id' => ['field_key' => 'expense_category_id', 'is_visible' => false, 'is_required' => false],
                'title' => ['field_key' => 'title', 'is_visible' => false, 'is_required' => false],
                'warehouse_id' => ['field_key' => 'warehouse_id', 'is_visible' => false, 'is_required' => false],
                'user_id' => ['field_key' => 'user_id', 'is_visible' => false, 'is_required' => false],
                'details' => ['field_key' => 'details', 'is_visible' => false, 'is_required' => false],
            ],
        ])->assertStatus(200);

        // Protected fields stay visible and required
        $this->assertTrue($saved->json('data.fields.date.is_visible'));
        $this->assertTrue($saved->json('data.fields.date.is_required'));
        $this->assertTrue($saved->json('data.fields.amount.is_visible'));
        $this->assertTrue($saved->json('data.fields.amount.is_required'));
        $this->assertTrue($saved->json('data.fields.expense_category_id.is_visible'));
        $this->assertTrue($saved->json('data.fields.expense_category_id.is_required'));

        // Creating a new expense when optional fields are hidden succeeds
        $createRes = $this->postJson('/api/expenses', [
            'store_id' => $this->storeA->id,
            'date' => '2026-12-22',
            'expense_category_id' => $this->categoryA->id,
            'amount' => 75.25,
        ]);
        $createRes->assertStatus(201);

        // Editing existing expense while hidden fields are omitted/null preserves historical values
        $updateRes = $this->putJson("/api/expenses/{$expense->id}", [
            'store_id' => $this->storeA->id,
            'date' => '2026-12-18',
            'expense_category_id' => $this->categoryA->id,
            'amount' => 210.00,
            'title' => null,
            'warehouse_id' => null,
            'user_id' => null,
            'details' => null,
        ]);
        $updateRes->assertStatus(200);

        $expense->refresh();
        $this->assertEquals(210.00, (float) $expense->amount);
        $this->assertEquals('Historical Utility Bill', $expense->title);
        $this->assertEquals($this->warehouseA1->id, $expense->warehouse_id);
        $this->assertEquals($this->storeAAdmin->id, $expense->user_id);
        $this->assertEquals('Original confidential invoice details', $expense->details);
    }

    public function test_11_and_12_custom_labels_help_text_and_reset_to_defaults(): void
    {
        Sanctum::actingAs($this->storeAAdmin, ['*']);

        $saveRes = $this->postJson('/api/form-field-settings', [
            'store_id' => $this->storeA->id,
            'form_key' => 'expense',
            'fields' => [
                'title' => [
                    'field_key' => 'title',
                    'is_visible' => true,
                    'is_required' => true,
                    'custom_label' => 'Description',
                    'help_text' => 'Describe what was purchased.',
                ],
            ],
        ])->assertStatus(200);

        $this->assertEquals('Description', $saveRes->json('data.fields.title.custom_label'));
        $this->assertEquals('Description', $saveRes->json('data.fields.title.display_label'));
        $this->assertEquals('Describe what was purchased.', $saveRes->json('data.fields.title.help_text'));

        // Since title is now required for Store A, blank title must be rejected
        $this->postJson('/api/expenses', [
            'store_id' => $this->storeA->id,
            'date' => '2026-12-22',
            'expense_category_id' => $this->categoryA->id,
            'amount' => 30.00,
            'title' => '',
        ])->assertStatus(422);

        // Reset defaults
        $resetRes = $this->postJson('/api/form-field-settings/reset', [
            'store_id' => $this->storeA->id,
            'form_key' => 'expense',
        ])->assertStatus(200);

        $this->assertNull($resetRes->json('data.fields.title.custom_label'));
        $this->assertEquals('Expense Title', $resetRes->json('data.fields.title.display_label'));
        $this->assertFalse($resetRes->json('data.fields.title.is_required'));
        $this->assertFalse($resetRes->json('data.fields.warehouse_id.is_required'));

        // Blank title is accepted again after reset
        $this->postJson('/api/expenses', [
            'store_id' => $this->storeA->id,
            'date' => '2026-12-22',
            'expense_category_id' => $this->categoryA->id,
            'amount' => 30.00,
            'title' => '',
        ])->assertStatus(201);
    }

    public function test_13_and_14_existing_expenses_and_other_forms_regression_and_rbac(): void
    {
        // Existing customer, supplier, product forms remain registered and intact
        $forms = collect(DynamicFormFieldRegistry::getFormsList())->pluck('key')->all();
        $this->assertEquals(['customer', 'supplier', 'product', 'expense', 'warehouse'], $forms);

        $customerDefaults = DynamicFormFieldRegistry::getDefaultSettings('customer');
        $supplierDefaults = DynamicFormFieldRegistry::getDefaultSettings('supplier');
        $productDefaults = DynamicFormFieldRegistry::getDefaultSettings('product');
        $this->assertTrue($customerDefaults['name']['is_protected']);
        $this->assertTrue($supplierDefaults['name']['is_protected']);
        $this->assertTrue($productDefaults['code']['is_protected']);

        // Staff with create_expenses can load expense form config, while view_expenses-only stays blocked
        $cashierRole = Role::withoutGlobalScope('tenant')->create([
            'name' => 'CashierCreator_' . uniqid(),
            'guard_name' => 'web',
            'tenant_id' => $this->storeA->tenant_id,
            'owner_user_id' => $this->storeAAdmin->id,
            'store_id' => $this->storeA->id,
            'is_active' => true,
        ]);
        $cashierRole->syncPermissions(Permission::whereIn('name', ['create_expenses'])->pluck('id')->all());

        $cashierCreator = User::withoutGlobalScope('tenant')->create([
            'tenant_id' => $this->storeA->tenant_id,
            'first_name' => 'Cashier',
            'last_name' => 'Creator',
            'email' => 'cashier_exp_' . uniqid() . '@stockmate.local',
            'password' => Hash::make('Password@123'),
            'email_verified_at' => now(),
            'status' => 1,
        ]);
        $cashierCreator->syncRoles([$cashierRole]);
        UserStore::create(['user_id' => $cashierCreator->id, 'store_id' => $this->storeA->id]);

        $viewRole = Role::withoutGlobalScope('tenant')->create([
            'name' => 'ViewerOnly_' . uniqid(),
            'guard_name' => 'web',
            'tenant_id' => $this->storeA->tenant_id,
            'owner_user_id' => $this->storeAAdmin->id,
            'store_id' => $this->storeA->id,
            'is_active' => true,
        ]);
        $viewRole->syncPermissions(Permission::whereIn('name', ['view_expenses'])->pluck('id')->all());

        $viewOnly = User::withoutGlobalScope('tenant')->create([
            'tenant_id' => $this->storeA->tenant_id,
            'first_name' => 'Viewer',
            'last_name' => 'Only',
            'email' => 'viewer_exp_' . uniqid() . '@stockmate.local',
            'password' => Hash::make('Password@123'),
            'email_verified_at' => now(),
            'status' => 1,
        ]);
        $viewOnly->syncRoles([$viewRole]);
        UserStore::create(['user_id' => $viewOnly->id, 'store_id' => $this->storeA->id]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Sanctum::actingAs($cashierCreator, ['*']);
        $this->getJson('/api/form-field-settings/config?form_key=expense')
            ->assertStatus(200)
            ->assertJsonPath('data.form.key', 'expense');

        Sanctum::actingAs($viewOnly, ['*']);
        $this->getJson('/api/form-field-settings/config?form_key=customer')
            ->assertStatus(403);

        // Existing warehouse-bound expense can also be converted to store-level when warehouse_id is visible
        Sanctum::actingAs($this->storeAAdmin, ['*']);
        $legacyExpense = Expense::create([
            'tenant_id' => $this->storeA->tenant_id,
            'date' => Carbon::today()->toDateString(),
            'warehouse_id' => $this->warehouseA1->id,
            'expense_category_id' => $this->categoryA->id,
            'amount' => 88.00,
            'title' => 'Legacy Expense',
            'reference_code' => 'EX_LEG_1',
        ]);

        $this->putJson("/api/expenses/{$legacyExpense->id}", [
            'date' => Carbon::today()->toDateString(),
            'warehouse_id' => null,
            'expense_category_id' => $this->categoryA->id,
            'amount' => 88.00,
            'title' => 'Converted Store Expense',
        ])->assertStatus(200)
            ->assertJsonPath('data.attributes.warehouse_id', null)
            ->assertJsonPath('data.attributes.is_store_level', true);
    }
}
