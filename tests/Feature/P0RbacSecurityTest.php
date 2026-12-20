<?php

namespace Tests\Feature;

use App\Models\BaseUnit;
use App\Models\Brand;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\MainProduct;
use App\Models\ManageStock;
use App\Models\MultiTenant;
use App\Models\PaymentMethod;
use App\Models\Plan;
use App\Models\PlanFeature;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Quotation;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockMovement;
use App\Models\Store;
use App\Models\Subscription;
use App\Models\Unit;
use App\Models\User;
use App\Models\UserStore;
use App\Models\Variation;
use App\Models\Warehouse;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class P0RbacSecurityTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::getDriverName() !== 'mysql') {
            $this->markTestSkipped('P0RbacSecurityTest requires MySQL testing database.');
        }

        $dbName = (string) DB::connection()->getDatabaseName();
        if ($dbName === 'digital_inventory_pos' || ! str_contains($dbName, 'testing')) {
            $this->fail("Unsafe database '{$dbName}' detected for P0RbacSecurityTest.");
        }
    }

    private function createOwnerEnv(string $prefix): array
    {
        $owner = User::withoutGlobalScope('tenant')->create([
            'first_name' => $prefix,
            'last_name' => 'Owner',
            'email' => $prefix . '_' . uniqid() . '@stockmate.test',
            'phone' => (string) random_int(1000000000, 9999999999),
            'password' => Hash::make('Password@123'),
            'email_verified_at' => now(),
            'status' => 1,
        ]);
        $owner->assignRole(Role::ADMIN);

        $store = Store::create([
            'name' => $prefix . ' Store',
            'user_id' => $owner->id,
            'status' => 1,
        ]);
        $tenant = MultiTenant::create(['store_id' => $store->id]);
        $store->update(['tenant_id' => $tenant->id]);
        $owner->update(['tenant_id' => $tenant->id]);
        UserStore::create(['user_id' => $owner->id, 'store_id' => $store->id]);

        $currency = Currency::first();
        $plan = Plan::create([
            'name' => $prefix . ' Plan ' . uniqid(),
            'price' => 10,
            'frequency' => Plan::MONTHLY,
            'currency_id' => $currency->id,
            'no_of_stores' => 5,
            'is_active' => 1,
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
            'user_id' => $owner->id,
            'plan_id' => $plan->id,
            'payment_type' => Subscription::TYPE_FREE,
            'plan_amount' => 0,
            'payable_amount' => 0,
            'plan_frequency' => Plan::MONTHLY,
            'start_date' => Carbon::now()->subDay(),
            'end_date' => Carbon::now()->addMonth(),
            'status' => Subscription::ACTIVE,
            'is_paid' => true,
        ]);

        // Operational fixtures
        $this->actingAs($owner, 'sanctum');
        $warehouse = Warehouse::create([
            'tenant_id' => $tenant->id,
            'store_id' => $store->id,
            'name' => 'WH ' . uniqid(),
            'phone' => '1112223333',
            'country' => 'US',
            'city' => 'NY',
            'email' => 'wh_' . uniqid() . '@stockmate.test',
        ]);
        $brand = Brand::create(['tenant_id' => $tenant->id, 'name' => 'Brand ' . uniqid()]);
        $cat = ProductCategory::create(['tenant_id' => $tenant->id, 'name' => 'Cat ' . uniqid()]);
        $variation = Variation::create(['tenant_id' => $tenant->id, 'name' => 'Size ' . uniqid()]);
        $baseUnit = BaseUnit::create(['tenant_id' => $tenant->id, 'name' => 'Piece ' . uniqid()]);
        $unit = Unit::create(['tenant_id' => $tenant->id, 'name' => 'Piece ' . uniqid(), 'short_name' => 'pc', 'base_unit' => $baseUnit->id]);
        $mainProduct = MainProduct::create(['tenant_id' => $tenant->id, 'name' => 'Widget ' . uniqid(), 'code' => 'W-' . uniqid(), 'product_unit' => $unit->id, 'product_type' => 1]);
        $product = Product::create([
            'tenant_id' => $tenant->id,
            'main_product_id' => $mainProduct->id,
            'name' => 'Widget SKU',
            'code' => 'SKU-' . uniqid(),
            'product_code' => 'BAR-' . random_int(100000, 999999),
            'product_category_id' => $cat->id,
            'brand_id' => $brand->id,
            'product_cost' => 42.50,
            'product_price' => 100.00,
            'product_unit' => $unit->id,
            'sale_unit' => $unit->id,
            'purchase_unit' => $unit->id,
            'stock_alert' => 50,
            'barcode_symbol' => 1,
            'tax_type' => 1,
            'order_tax' => 0,
        ]);
        ManageStock::create([
            'tenant_id' => $tenant->id,
            'warehouse_id' => $warehouse->id,
            'product_id' => $product->id,
            'quantity' => 15,
            'alert' => true,
        ]);
        StockMovement::create([
            'tenant_id' => $tenant->id,
            'warehouse_id' => $warehouse->id,
            'product_id' => $product->id,
            'type' => 'purchase',
            'quantity_change' => 15,
            'quantity_before' => 0,
            'quantity_after' => 15,
            'unit_cost' => 42.50,
            'user_id' => $owner->id,
        ]);
        $customer = Customer::create([
            'tenant_id' => $tenant->id,
            'name' => 'Walk-in Customer',
            'email' => 'cust_' . uniqid() . '@stockmate.test',
            'phone' => '2223334444',
            'country' => 'US',
            'city' => 'NY',
            'address' => '1 Main St',
        ]);
        $expCat = ExpenseCategory::create(['tenant_id' => $tenant->id, 'name' => 'Ops']);
        $paymentMethod = PaymentMethod::create(['tenant_id' => $tenant->id, 'name' => 'Cash', 'status' => 1]);
        $expense = Expense::create([
            'tenant_id' => $tenant->id,
            'date' => Carbon::today()->toDateString(),
            'warehouse_id' => $warehouse->id,
            'expense_category_id' => $expCat->id,
            'amount' => 25.00,
            'title' => 'Supplies',
            'user_id' => $owner->id,
        ]);
        $quotation = Quotation::create([
            'tenant_id' => $tenant->id,
            'date' => Carbon::today()->toDateString(),
            'customer_id' => $customer->id,
            'warehouse_id' => $warehouse->id,
            'grand_total' => 100.00,
            'status' => 1,
        ]);
        $sale = Sale::create([
            'tenant_id' => $tenant->id,
            'date' => Carbon::today()->toDateString(),
            'customer_id' => $customer->id,
            'warehouse_id' => $warehouse->id,
            'grand_total' => 100.00,
            'paid_amount' => 100.00,
            'payment_status' => Sale::PAID,
            'status' => Sale::COMPLETED,
            'user_id' => $owner->id,
        ]);
        $sale->saleItems()->create([
            'product_id' => $product->id,
            'product_price' => 100.00,
            'product_cost' => 42.50,
            'net_unit_price' => 100.00,
            'tax_type' => Sale::EXCLUSIVE,
            'tax_value' => 0,
            'tax_amount' => 0,
            'discount_type' => Sale::FIXED,
            'discount_value' => 0,
            'discount_amount' => 0,
            'sale_unit' => $unit->id,
            'quantity' => 1,
            'sub_total' => 100.00,
        ]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return compact('owner', 'store', 'tenant', 'warehouse', 'brand', 'cat', 'variation', 'product', 'customer', 'expCat', 'paymentMethod', 'expense', 'quotation', 'sale');
    }

    private function createStaffWithPermissions(array $env, string $roleName, array $permNames): User
    {
        $role = Role::withoutGlobalScope('tenant')->create([
            'name' => $roleName . '_' . uniqid(),
            'display_name' => $roleName,
            'guard_name' => 'web',
            'owner_user_id' => $env['owner']->id,
            'store_id' => $env['store']->id,
            'tenant_id' => $env['tenant']->id,
            'is_active' => true,
        ]);
        $permIds = Permission::where('guard_name', 'web')->whereIn('name', $permNames)->pluck('id')->all();
        $role->syncPermissions($permIds);

        $staff = User::withoutGlobalScope('tenant')->create([
            'first_name' => $roleName,
            'last_name' => 'Staff',
            'email' => strtolower($roleName) . '_' . uniqid() . '@stockmate.test',
            'phone' => (string) random_int(1000000000, 9999999999),
            'password' => Hash::make('Secret@123'),
            'email_verified_at' => now(),
            'tenant_id' => $env['tenant']->id,
            'status' => 1,
        ]);
        $staff->syncRoles([$role]);
        UserStore::create(['user_id' => $staff->id, 'store_id' => $env['store']->id]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $staff;
    }

    public function test_manager_least_privilege_api_hardening_and_expense_policy(): void
    {
        $env = $this->createOwnerEnv('mgr');
        $managerPerms = [
            'create_adjustments', 'edit_adjustments', 'view_adjustments',
            'create_transfers', 'edit_transfers', 'view_transfers',
            'create_brands', 'edit_brands', 'view_brands',
            'view_warehouses',
            'create_units', 'edit_units', 'view_units',
            'create_product_categories', 'edit_product_categories', 'view_product_categories',
            'create_products', 'edit_products', 'view_products',
            'create_suppliers', 'edit_suppliers', 'view_suppliers',
            'create_customers', 'edit_customers', 'view_customers',
            'view_expense_categories',
            'create_expenses', 'view_expenses',
            'view_dashboard', 'view_pos_screen',
            'create_purchase', 'edit_purchase', 'view_purchase',
            'create_sale', 'edit_sale', 'view_sale',
            'create_purchase_return', 'edit_purchase_return', 'view_purchase_return',
            'create_sale_return', 'edit_sale_return', 'view_sale_return',
            'create_quotations', 'edit_quotations', 'view_quotations',
            'create_variations', 'edit_variations', 'view_variations',
            'view_operational_reports', 'view_sales_reports',
        ];
        $manager = $this->createStaffWithPermissions($env, 'Manager', $managerPerms);

        $this->actingAs($manager, 'sanctum');

        // 1. ZERO delete access across modules
        $this->deleteJson('/api/brands/' . $env['brand']->id)->assertStatus(403);
        $this->deleteJson('/api/product-categories/' . $env['cat']->id)->assertStatus(403);
        $this->deleteJson('/api/variations/' . $env['variation']->id)->assertStatus(403);
        $this->deleteJson('/api/products/' . $env['product']->id)->assertStatus(403);
        $this->deleteJson('/api/customers/' . $env['customer']->id)->assertStatus(403);
        $this->deleteJson('/api/quotations/' . $env['quotation']->id)->assertStatus(403);
        $this->deleteJson('/api/expenses/' . $env['expense']->id)->assertStatus(403);
        $this->deleteJson('/api/expense-categories/' . $env['expCat']->id)->assertStatus(403);
        $this->deleteJson('/api/sales/' . $env['sale']->id)->assertStatus(403);
        $this->assertDatabaseHas('expenses', ['id' => $env['expense']->id]);
        $this->assertDatabaseHas('variations', ['id' => $env['variation']->id]);

        // 2. Financial, P&L, purchase-cost reports, valuation, user list/detail, custom exports, and store backups blocked (403)
        $this->getJson('/api/profit-loss-report')->assertStatus(403);
        $this->getJson('/api/dashboard-profitability-chart')->assertStatus(403);
        $this->getJson('/api/stock-valuation')->assertStatus(403);
        $this->getJson('/api/warehouse-inventory-valuation')->assertStatus(403);
        $this->getJson('/api/get-purchase-product-report?product_id=' . $env['product']->id)->assertStatus(403);
        $this->getJson('/api/get-purchase-return-product-report?product_id=' . $env['product']->id)->assertStatus(403);
        $this->getJson('/api/custom-reports/modules')->assertStatus(403);
        $this->getJson('/api/sales-report-excel')->assertStatus(403);
        $this->getJson('/api/users')->assertStatus(403);
        $this->getJson('/api/users/' . $env['owner']->id)->assertStatus(403);
        $this->getJson('/api/store-backups')->assertStatus(403);

        // 3. Operational, dashboard counts, & sales reports allowed WITHOUT leaking product_cost or profit metrics
        $this->getJson('/api/warehouse-report')->assertStatus(200);
        $stockRep = $this->getJson('/api/stock-report')->assertStatus(200);
        $this->assertArrayNotHasKey('product_cost', $stockRep->json('data.0.attributes.product') ?? []);

        $dashRes = $this->getJson('/api/today-sales-purchases-count')->assertStatus(200);
        $this->assertArrayNotHasKey('today_gross_profit', $dashRes->json('data') ?? []);
        $this->assertArrayNotHasKey('today_net_profit', $dashRes->json('data') ?? []);
        $this->assertArrayNotHasKey('today_product_cost', $dashRes->json('data') ?? []);

        $saleRepRes = $this->getJson('/api/get-sale-product-report?product_id=' . $env['product']->id)->assertStatus(200);
        $this->assertArrayNotHasKey('product_cost', $saleRepRes->json('data.0.attributes.sale_items.0') ?? []);

        $salesListRes = $this->getJson('/api/sales')->assertStatus(200);
        $this->assertArrayNotHasKey('product_cost', $salesListRes->json('data.0.attributes.sale_items.0') ?? []);

        $prodRes = $this->getJson('/api/products/' . $env['product']->id)->assertStatus(200);
        $this->assertArrayNotHasKey('product_cost', $prodRes->json('data.attributes') ?? []);

        $alertsRes = $this->getJson('/api/product-stock-alerts')->assertStatus(200);
        $firstAlert = $alertsRes->json('0.data.0') ?? [];
        $this->assertArrayNotHasKey('product_cost', $firstAlert);

        $dashAlertsRes = $this->getJson('/api/stock-alerts')->assertStatus(200);
        $this->assertArrayNotHasKey('product_cost', $dashAlertsRes->json('data.0') ?? []);

        $movementsRes = $this->getJson('/api/stock-movements')->assertStatus(200);
        $this->assertArrayNotHasKey('unit_cost', $movementsRes->json('data.data.0') ?? []);

        // Account Owner can create custom roles using the 8 seeded granular report permissions on real migrated DB
        $this->actingAs($env['owner'], 'sanctum')->postJson('/api/roles', [
            'name' => 'OwnerGranularReportRole_' . uniqid(),
            'permissions' => ['view_operational_reports', 'view_sales_reports'],
        ])->assertStatus(201);
        $this->actingAs($manager, 'sanctum');

        // 4. Decision 2B & split CRUD: Manager can GET and POST expenses, CANNOT PUT/PATCH or DELETE expenses by default;
        // Manager can read/create/edit brands/categories/variations/customers without delete, and cannot mutate expense categories
        $this->getJson('/api/brands')->assertStatus(200);
        $this->postJson('/api/brands', ['name' => 'Mgr Brand ' . uniqid()])->assertStatus(201);
        $this->getJson('/api/product-categories')->assertStatus(200);
        $this->postJson('/api/product-categories', ['name' => 'Mgr Cat ' . uniqid()])->assertStatus(201);
        $this->getJson('/api/variations')->assertStatus(200);
        $this->postJson('/api/variations', ['name' => 'Mgr Var ' . uniqid(), 'variation_types' => [['name' => 'Opt1']]])->assertStatus(201);
        $this->getJson('/api/quotations')->assertStatus(200);
        $this->getJson('/api/customers/' . $env['customer']->id)->assertStatus(200);
        $this->getJson('/api/expense-categories')->assertStatus(200);
        $this->postJson('/api/expense-categories', ['name' => 'Blocked ExpCat'])->assertStatus(403);
        $this->putJson('/api/expense-categories/' . $env['expCat']->id, ['name' => 'Blocked ExpCat'])->assertStatus(403);

        $this->getJson('/api/expenses')->assertStatus(200);
        $this->postJson('/api/expenses', [
            'date' => Carbon::today()->toDateString(),
            'warehouse_id' => $env['warehouse']->id,
            'expense_category_id' => $env['expCat']->id,
            'amount' => 15.50,
            'title' => 'Manager Petty Cash',
        ])->assertStatus(201);
        $this->putJson('/api/expenses/' . $env['expense']->id, [
            'date' => Carbon::today()->toDateString(),
            'warehouse_id' => $env['warehouse']->id,
            'expense_category_id' => $env['expCat']->id,
            'amount' => 99.00,
            'title' => 'Tampered Expense',
        ])->assertStatus(403);
        $this->deleteJson('/api/expenses/' . $env['expense']->id)->assertStatus(403);

        // Account-Owner-authorized edit_expenses opt-in permits PUT /expenses/{id} while keeping DELETE blocked
        $managerWithOptIn = $this->createStaffWithPermissions($env, 'ManagerExpenseOptIn', array_merge($managerPerms, ['edit_expenses']));
        $this->actingAs($managerWithOptIn, 'sanctum');
        $this->putJson('/api/expenses/' . $env['expense']->id, [
            'date' => Carbon::today()->toDateString(),
            'warehouse_id' => $env['warehouse']->id,
            'expense_category_id' => $env['expCat']->id,
            'amount' => 55.00,
            'title' => 'Owner Authorized Edit',
        ])->assertStatus(200);
        $this->deleteJson('/api/expenses/' . $env['expense']->id)->assertStatus(403);
    }

    public function test_pos_operator_frontline_works_while_reports_cost_price_override_imports_exports_blocked(): void
    {
        $env = $this->createOwnerEnv('pos');
        $posPerms = [
            'view_warehouses', 'view_units', 'view_products',
            'create_customers', 'view_customers',
            'view_pos_screen', 'create_sale', 'view_sale',
        ];
        $cashier = $this->createStaffWithPermissions($env, 'PosOperator', $posPerms);

        $this->actingAs($cashier, 'sanctum');

        // 1. Frontline POS operations work cleanly without manage_pos_screen or manage_customers
        $this->getJson('/api/products/by-barcode?barcode=' . $env['product']->product_code)->assertStatus(200);
        $this->getJson('/api/customers')->assertStatus(200);
        $this->postJson('/api/customers', [
            'name' => 'Walk In Two',
            'email' => 'walkin2_' . uniqid() . '@stockmate.test',
            'phone' => '3334445555',
            'country' => 'US',
            'city' => 'NY',
            'address' => '2 Main St',
        ])->assertStatus(201);
        $this->postJson('/api/register-entry', ['cash_in_hand' => 100])->assertStatus(200);
        $this->getJson('/api/get-register-details')->assertStatus(200);
        $this->postJson('/api/sales', [
            'date' => Carbon::today()->toDateString(),
            'customer_id' => $env['customer']->id,
            'warehouse_id' => $env['warehouse']->id,
            'payment_status' => Sale::PAID,
            'status' => Sale::COMPLETED,
            'discount' => 0,
            'shipping' => 0,
            'tax_rate' => 0,
            'tax_amount' => 0,
            'grand_total' => 100.00,
            'received_amount' => 100.00,
            'paid_amount' => 100.00,
            'payment_details' => [[
                'amount' => 100.00,
                'payment_type' => ['value' => $env['paymentMethod']->id],
            ]],
            'sale_items' => [[
                'product_id' => $env['product']->id,
                'product_price' => 100.00,
                'net_unit_price' => 100.00,
                'quantity' => 1,
                'tax_type' => Sale::EXCLUSIVE,
                'tax_value' => 0,
                'tax_amount' => 0,
                'discount_type' => Sale::FIXED,
                'discount_value' => 0,
                'discount_amount' => 0,
                'sale_unit' => $env['product']->sale_unit,
                'sub_total' => 100.00,
            ]],
        ])->assertStatus(201);
        $this->postJson('/api/register-close', ['cash_in_hand_while_closing' => 100])->assertStatus(200);

        // 2. Price override MUST be blocked (422)
        $this->postJson('/api/sales', [
            'date' => Carbon::today()->toDateString(),
            'customer_id' => $env['customer']->id,
            'warehouse_id' => $env['warehouse']->id,
            'payment_status' => Sale::PAID,
            'status' => Sale::COMPLETED,
            'discount' => 0,
            'shipping' => 0,
            'tax_rate' => 0,
            'tax_amount' => 0,
            'grand_total' => 1.00,
            'received_amount' => 1.00,
            'paid_amount' => 1.00,
            'payment_details' => [[
                'amount' => 1.00,
                'payment_type' => ['value' => $env['paymentMethod']->id],
            ]],
            'sale_items' => [[
                'product_id' => $env['product']->id,
                'product_price' => 1.00,
                'net_unit_price' => 1.00,
                'quantity' => 1,
                'tax_type' => Sale::EXCLUSIVE,
                'tax_value' => 0,
                'tax_amount' => 0,
                'discount_type' => Sale::FIXED,
                'discount_value' => 0,
                'discount_amount' => 0,
                'sale_unit' => $env['product']->sale_unit,
                'sub_total' => 1.00,
            ]],
        ])->assertStatus(422);

        // 3. Reports, valuation, P&L, imports, exports, product cost, sale edit/delete blocked (403)
        $this->getJson('/api/stock-valuation')->assertStatus(403);
        $this->getJson('/api/warehouse-inventory-valuation')->assertStatus(403);
        $this->getJson('/api/profit-loss-report')->assertStatus(403);
        $this->getJson('/api/today-sales-overall-report')->assertStatus(403);
        $this->getJson('/api/register-report')->assertStatus(403);
        $this->getJson('/api/import-jobs/modules')->assertStatus(403);
        $this->getJson('/api/custom-reports/modules')->assertStatus(403);
        $this->getJson('/api/sales-report-excel')->assertStatus(403);
        $this->getJson('/api/products-export-excel')->assertStatus(403);
        $this->putJson('/api/sales/' . $env['sale']->id, [])->assertStatus(403);
        $this->deleteJson('/api/sales/' . $env['sale']->id . '/payment')->assertStatus(403);
        $this->deleteJson('/api/customers/' . $env['customer']->id)->assertStatus(403);

        $prodRes = $this->getJson('/api/products/' . $env['product']->id)->assertStatus(200);
        $this->assertArrayNotHasKey('product_cost', $prodRes->json('data.attributes') ?? []);

        $saleInfoRes = $this->getJson('/api/sale-info/' . $env['sale']->id)->assertStatus(200);
        $this->assertArrayNotHasKey('profit_summary', $saleInfoRes->json('data') ?? []);
        $this->assertArrayNotHasKey('product_cost', $saleInfoRes->json('data.sale_items.0') ?? []);

        // 4. manage_dashboard & manage_pos_screen bypasses cannot generate report PDFs, read customers/{id}, read stock-valuation, edit/delete sales, or view register-report
        $dashOnly = $this->createStaffWithPermissions($env, 'DashOnly', ['manage_dashboard', 'manage_pos_screen']);
        $this->actingAs($dashOnly, 'sanctum');
        $this->postJson('/api/documents/pdf', [
            'document_type' => 'report',
            'document_data' => ['title' => 'Bypass', 'columns' => [], 'rows' => []],
        ])->assertStatus(403);
        $this->getJson('/api/customers/' . $env['customer']->id)->assertStatus(403);
        $this->getJson('/api/stock-valuation')->assertStatus(403);
        $this->getJson('/api/register-report')->assertStatus(403);
        $this->putJson('/api/sales/' . $env['sale']->id, [])->assertStatus(403);
        $this->deleteJson('/api/sales/' . $env['sale']->id . '/payment')->assertStatus(403);
    }

    public function test_mysql_on_delete_restrict_prevents_silent_store_or_owner_role_cascade(): void
    {
        $env = $this->createOwnerEnv('fk');
        $this->createStaffWithPermissions($env, 'FkRole', ['view_pos_screen']);

        $storeRestrictFailed = false;
        try {
            DB::table('stores')->where('id', $env['store']->id)->delete();
        } catch (QueryException $e) {
            $storeRestrictFailed = true;
        }
        $this->assertTrue($storeRestrictFailed, 'Expected ON DELETE RESTRICT to block raw store deletion while store-scoped role exists.');

        $ownerRestrictFailed = false;
        try {
            DB::table('users')->where('id', $env['owner']->id)->delete();
        } catch (QueryException $e) {
            $ownerRestrictFailed = true;
        }
        $this->assertTrue($ownerRestrictFailed, 'Expected ON DELETE RESTRICT to block raw owner deletion while owner-scoped role exists.');
    }

    public function test_store_backups_reject_non_admin_even_with_manage_setting(): void
    {
        $env = $this->createOwnerEnv('bkp');
        $settingsStaff = $this->createStaffWithPermissions($env, 'SettingsOnly', ['manage_setting']);

        $this->actingAs($settingsStaff, 'sanctum')->getJson('/api/store-backups')->assertStatus(403);
        $this->actingAs($settingsStaff, 'sanctum')->postJson('/api/store-backups', [])->assertStatus(403);
    }

    public function test_roleless_user_api_boundary_protects_tenant_and_workspace_endpoints(): void
    {
        $env = $this->createOwnerEnv('boundary');

        $tenantId = $env['tenant']->id;

        \App\Models\Setting::updateOrCreate(
            ['tenant_id' => $tenantId, 'key' => 'store_name'],
            ['value' => 'Confidential Boundary Store']
        );
        \App\Models\Setting::updateOrCreate(
            ['tenant_id' => $tenantId, 'key' => 'default_warehouse'],
            ['value' => (string) $env['warehouse']->id]
        );
        \App\Models\Setting::updateOrCreate(
            ['tenant_id' => $tenantId, 'key' => 'default_customer'],
            ['value' => (string) $env['customer']->id]
        );
        \App\Models\Setting::updateOrCreate(
            ['tenant_id' => $tenantId, 'key' => 'company_name'],
            ['value' => 'Confidential Boundary Co']
        );
        \App\Models\Setting::updateOrCreate(
            ['tenant_id' => $tenantId, 'key' => 'currency'],
            ['value' => (string) (Currency::first()?->id ?? 1)]
        );
        \App\Models\Setting::updateOrCreate(
            ['tenant_id' => $tenantId, 'key' => 'email'],
            ['value' => 'secret-store@boundary.test']
        );

        $rolelessUser = User::withoutGlobalScope('tenant')->create([
            'tenant_id' => $tenantId,
            'first_name' => 'Legacy',
            'last_name' => 'Roleless',
            'email' => 'roleless_' . uniqid() . '@stockmate.test',
            'phone' => (string) random_int(1000000000, 9999999999),
            'password' => Hash::make('Password@123'),
            'email_verified_at' => now(),
            'status' => 1,
        ]);
        UserStore::create(['user_id' => $rolelessUser->id, 'store_id' => $env['store']->id]);

        // 1. Unauthenticated requests must return 401 on all 8 endpoints (clear owner session from setup)
        $this->app['auth']->forgetGuards();
        foreach ([
            '/api/units',
            '/api/taxes',
            '/api/payment-methods',
            '/api/currencies',
            '/api/settings',
            '/api/front-setting',
            '/api/stores',
            '/api/permissions',
        ] as $endpoint) {
            $this->getJson($endpoint)->assertStatus(401);
        }

        // 2. Roleless authenticated user is blocked (403) on workspace/tenant/permission endpoints
        $this->actingAs($rolelessUser, 'sanctum');
        foreach ([
            '/api/units',
            '/api/taxes',
            '/api/payment-methods',
            '/api/currencies',
            '/api/settings',
            '/api/stores',
            '/api/permissions',
        ] as $blockedEndpoint) {
            $this->getJson($blockedEndpoint)
                ->assertStatus(403)
                ->assertJsonPath('error_code', 'ROLE_ASSIGNMENT_PENDING');
        }
        $this->postJson('/api/stores', ['name' => 'Unauthorized Store'])->assertStatus(403);

        // /api/front-setting remains 200 for SPA shell branding WITHOUT leaking tenant/store data
        $frontRoleless = $this->getJson('/api/front-setting')->assertStatus(200);
        $frontAttrs = $frontRoleless->json('data.value') ?? [];
        $this->assertArrayHasKey('app_name', $frontAttrs);
        $this->assertArrayNotHasKey('company_name', $frontAttrs);
        $this->assertArrayNotHasKey('warehouse_name', $frontAttrs);
        $this->assertArrayNotHasKey('customer_name', $frontAttrs);
        $this->assertStringNotContainsString('Confidential Boundary', $frontRoleless->getContent());
        $this->assertStringNotContainsString('secret-store@boundary.test', $frontRoleless->getContent());

        // /api/config remains 200 with pending status so PendingRoleAssignmentPage works cleanly
        $this->getJson('/api/config')
            ->assertStatus(200)
            ->assertJsonPath('data.role_status', 'pending')
            ->assertJsonPath('data.role_block_reason', 'NO_ROLE_ASSIGNED');

        // 3. Narrow active staff (expenses-only) gets global currencies/stores, but 403 on units/taxes/payment-methods/settings/permissions
        $expenseOnly = $this->createStaffWithPermissions($env, 'ExpenseOnly', ['view_expenses']);
        $this->actingAs($expenseOnly, 'sanctum');
        $this->getJson('/api/currencies')->assertStatus(200);
        $this->getJson('/api/stores')->assertStatus(200);
        $this->getJson('/api/units')->assertStatus(403);
        $this->getJson('/api/taxes')->assertStatus(403);
        $this->getJson('/api/payment-methods')->assertStatus(403);
        $this->getJson('/api/settings')->assertStatus(403);
        $this->getJson('/api/permissions')->assertStatus(403);

        // 4. POS/Sales active staff gains authorized lookup access without role-management escalation
        $posStaff = $this->createStaffWithPermissions($env, 'PosStaffBoundary', [
            'view_units',
            'view_products',
            'view_pos_screen',
            'create_sale',
            'view_sale',
        ]);
        $this->actingAs($posStaff, 'sanctum');
        $this->getJson('/api/units')->assertStatus(200);
        $this->getJson('/api/taxes')->assertStatus(200);
        $this->getJson('/api/payment-methods')->assertStatus(200);
        $this->getJson('/api/currencies')->assertStatus(200);
        $this->getJson('/api/settings')->assertStatus(200);
        $this->getJson('/api/stores')->assertStatus(200);
        $this->getJson('/api/permissions')->assertStatus(403);
        $posFront = $this->getJson('/api/front-setting')->assertStatus(200);
        $this->assertNotEmpty($posFront->json('data.value.company_name'));

        // 5. Store Admin can access all 8 endpoints and provision an active role to the legacy roleless user
        $this->actingAs($env['owner'], 'sanctum');
        foreach ([
            '/api/units',
            '/api/taxes',
            '/api/payment-methods',
            '/api/currencies',
            '/api/settings',
            '/api/front-setting',
            '/api/stores',
            '/api/permissions',
        ] as $adminEndpoint) {
            $this->getJson($adminEndpoint)->assertStatus(200);
        }

        $assignable = $this->getJson('/api/roles/assignable')->assertStatus(200);
        $posRoleEntry = collect($assignable->json('data'))->first(
            fn ($item) => str_starts_with((string) ($item['attributes']['name'] ?? ''), 'PosStaffBoundary')
        );
        $this->assertNotNull($posRoleEntry);
        $posPresetId = $posRoleEntry['id'];
        $this->putJson('/api/users/' . $rolelessUser->id, [
            'first_name' => 'Promoted',
            'last_name' => 'Staff',
            'email' => $rolelessUser->email,
            'phone' => $rolelessUser->phone,
            'role_id' => $posPresetId,
            'stores' => [$env['store']->id],
        ])->assertStatus(200);

        $promoted = $rolelessUser->fresh();
        $this->actingAs($promoted, 'sanctum');
        $this->getJson('/api/units')->assertStatus(200);
        $this->getJson('/api/taxes')->assertStatus(200);
        $this->getJson('/api/payment-methods')->assertStatus(200);
        $this->getJson('/api/settings')->assertStatus(200);
        $this->getJson('/api/permissions')->assertStatus(403);
    }

    public function test_residual_form_field_config_and_edit_profile_endpoints_enforced(): void
    {
        $envA = $this->createOwnerEnv('resA');
        $envB = $this->createOwnerEnv('resB');

        $roleless = User::withoutGlobalScope('tenant')->create([
            'tenant_id' => $envA['tenant']->id,
            'first_name' => 'Residual',
            'last_name' => 'Roleless',
            'email' => 'residual_roleless_' . uniqid() . '@stockmate.test',
            'phone' => (string) random_int(1000000000, 9999999999),
            'password' => Hash::make('Password@123'),
            'email_verified_at' => now(),
            'status' => 1,
        ]);
        UserStore::create(['user_id' => $roleless->id, 'store_id' => $envA['store']->id]);

        $expenseOnly = $this->createStaffWithPermissions($envA, 'ResExpenseOnly', ['view_expenses']);
        $manager = $this->createStaffWithPermissions($envA, 'ResManager', [
            'view_products', 'create_products', 'view_customers', 'create_customers', 'view_suppliers', 'create_suppliers',
        ]);
        $posOperator = $this->createStaffWithPermissions($envA, 'ResPosOp', [
            'view_warehouses', 'view_units', 'view_products', 'create_customers', 'view_customers', 'view_pos_screen', 'create_sale', 'view_sale',
        ]);

        // 1. Unauthenticated must return 401
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/form-field-settings/config?form_key=customer')->assertStatus(401);
        $this->getJson('/api/edit-profile')->assertStatus(401);

        // 2. Roleless authenticated user blocked (403) on both residual endpoints while pending-role flow keeps working
        $this->actingAs($roleless, 'sanctum');
        $this->getJson('/api/form-field-settings/config?form_key=customer')
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'ROLE_ASSIGNMENT_PENDING');
        $this->getJson('/api/form-field-settings/config?form_key=customer&store_id=' . $envA['store']->id)
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'ROLE_ASSIGNMENT_PENDING');
        $this->getJson('/api/edit-profile')
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'ROLE_ASSIGNMENT_PENDING');

        // Pending-role recovery endpoints stay functional
        $this->getJson('/api/config')
            ->assertStatus(200)
            ->assertJsonPath('data.role_status', 'pending')
            ->assertJsonPath('data.role_block_reason', 'NO_ROLE_ASSIGNED');
        $this->getJson('/api/front-setting')->assertStatus(200);

        // 3. Active narrow staff (expenses-only) is blocked on form-field config (403) but can inspect own profile (200)
        $this->actingAs($expenseOnly, 'sanctum');
        $this->getJson('/api/form-field-settings/config?form_key=customer')->assertStatus(403);
        $expProfile = $this->getJson('/api/edit-profile')->assertStatus(200);
        $this->assertSame((string) $expenseOnly->id, (string) $expProfile->json('data.id'));
        $this->assertSame($expenseOnly->email, $expProfile->json('data.attributes.email'));

        // 4. Active Manager, POS Operator, and Store Admin succeed on own store & own profile, and are blocked cross-tenant
        foreach ([$envA['owner'], $manager, $posOperator] as $actor) {
            $this->actingAs($actor, 'sanctum');

            $cfg = $this->getJson('/api/form-field-settings/config?form_key=customer')
                ->assertStatus(200)
                ->assertJsonPath('data.store.id', $envA['store']->id);
            $this->assertSame($envA['store']->name, $cfg->json('data.store.name'));

            // Cross-tenant store_id blocked (403)
            $this->getJson('/api/form-field-settings/config?form_key=customer&store_id=' . $envB['store']->id)
                ->assertStatus(403);

            // Edit profile strictly returns authenticated actor's own record (never Tenant B)
            $prof = $this->getJson('/api/edit-profile')->assertStatus(200);
            $this->assertSame((string) $actor->id, (string) $prof->json('data.id'));
            $this->assertSame($actor->email, $prof->json('data.attributes.email'));
            $this->assertNotSame($envB['owner']->email, $prof->json('data.attributes.email'));
        }

        // 5. Role-assignment recovery promotes roleless user cleanly and unlocks authorized endpoints
        $posRoleId = $posOperator->roles()->withoutGlobalScope('tenant')->firstOrFail()->id;
        $this->actingAs($envA['owner'], 'sanctum')->putJson('/api/users/' . $roleless->id, [
            'first_name' => 'Recovered',
            'last_name' => 'Staff',
            'email' => $roleless->email,
            'phone' => $roleless->phone,
            'role_id' => $posRoleId,
            'stores' => [$envA['store']->id],
        ])->assertStatus(200);

        $this->actingAs($roleless->fresh(), 'sanctum');
        $this->getJson('/api/config')
            ->assertStatus(200)
            ->assertJsonPath('data.role_status', 'active');
        $this->getJson('/api/form-field-settings/config?form_key=customer')->assertStatus(200);
        $this->getJson('/api/edit-profile')
            ->assertStatus(200)
            ->assertJsonPath('data.attributes.email', $roleless->email);
        $this->postJson('/api/logout')->assertStatus(200);
    }
}
