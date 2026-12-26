<?php

namespace Tests\Feature;

use App\Exports\ExpenseWarehouseReportExport;
use App\Exports\ProductSaleReturnReportExport;
use App\Exports\PurchaseReportExport;
use App\Exports\PurchaseReturnWarehouseReportExport;
use App\Exports\PurchasesWarehouseReportExport;
use App\Exports\SaleReturnWarehouseReportExport;
use App\Exports\SalesWarehouseReportExport;
use App\Exports\StockReportExport;
use App\Exports\TopSellingProductReportExport;
use App\Http\Requests\CreateUserRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Models\BaseUnit;
use App\Models\Brand;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\MainProduct;
use App\Models\ManageStock;
use App\Models\MultiTenant;
use App\Models\PaymentMethod;
use App\Models\Plan;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Purchase;
use App\Models\ReportTemplate;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\SalesPayment;
use App\Models\Setting;
use App\Models\Store;
use App\Models\Subscription;
use App\Models\Supplier;
use App\Models\Transfer;
use App\Models\Unit;
use App\Models\User;
use App\Models\UserStore;
use App\Models\Warehouse;
use App\Services\Reporting\UniversalReportService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class Phase1GateCReportingIsolationTest extends TestCase
{
    private User $superAdmin;
    private User $adminA;
    private User $staffA1;
    private User $adminB;

    private Store $storeA1;
    private Store $storeA2;
    private Store $storeB;

    private Warehouse $whA1;
    private Warehouse $whA2;
    private Warehouse $whB;

    private Plan $planWithReports;
    private Plan $planWithoutReports;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildSchema();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->seedFixtures();
    }

    private function buildSchema(): void
    {
        Schema::dropAllTables();

        Schema::create('tenants', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->unsignedBigInteger('store_id')->nullable();
            $table->text('data')->nullable();
            $table->timestamps();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('store_id')->nullable();
            $table->string('first_name')->default('Test');
            $table->string('last_name')->default('User');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('language')->default('en');
            $table->timestamp('email_verified_at')->nullable();
            $table->tinyInteger('status')->default(1);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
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

        Schema::create('currencies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code');
            $table->string('symbol');
            $table->timestamps();
        });

        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->decimal('price', 10, 2)->default(0);
            $table->integer('frequency')->default(1);
            $table->integer('trial_days')->default(0);
            $table->unsignedBigInteger('currency_id')->default(1);
            $table->boolean('assign_while_register')->default(0);
            $table->boolean('is_active')->default(1);
            $table->timestamps();
        });

        Schema::create('plan_features', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('plan_id');
            $table->boolean('pos_management')->default(1);
            $table->boolean('reports')->default(1);
            $table->timestamps();
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('plan_id');
            $table->integer('status')->default(1);
            $table->dateTime('start_date')->nullable();
            $table->dateTime('end_date')->nullable();
            $table->dateTime('trial_ends_at')->nullable();
            $table->decimal('plan_amount', 10, 2)->default(0);
            $table->decimal('payable_amount', 10, 2)->default(0);
            $table->integer('payment_type')->default(1);
            $table->text('data')->nullable();
            $table->timestamps();
        });

        Schema::create('stores', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('name');
            $table->string('display_name')->nullable();
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->string('bin_vat_number')->nullable();
            $table->boolean('status')->default(1);
            $table->timestamps();
        });

        Schema::create('user_stores', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('store_id');
            $table->timestamps();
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
            $table->string('key');
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id');
            $table->unsignedBigInteger('store_id')->nullable();
            $table->string('name');
            $table->string('phone')->nullable();
            $table->string('country')->nullable();
            $table->string('city')->nullable();
            $table->string('email')->nullable();
            $table->string('zip_code')->nullable();
            $table->boolean('status')->default(1);
            $table->boolean('pos_enabled')->default(1);
            $table->timestamps();
        });

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id');
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->timestamps();
        });

        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id');
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('product_categories', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id');
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('brands', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id');
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('base_units', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id');
            $table->string('name');
            $table->boolean('is_default')->default(0);
            $table->timestamps();
        });

        Schema::create('units', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id');
            $table->string('name');
            $table->string('short_name')->nullable();
            $table->unsignedBigInteger('base_unit')->nullable();
            $table->timestamps();
        });

        Schema::create('main_products', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id');
            $table->string('name');
            $table->string('code')->nullable();
            $table->integer('product_unit')->nullable();
            $table->integer('product_type')->default(1);
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id');
            $table->unsignedBigInteger('main_product_id');
            $table->string('name');
            $table->string('code');
            $table->string('product_code')->nullable();
            $table->unsignedBigInteger('product_category_id')->nullable();
            $table->unsignedBigInteger('brand_id')->nullable();
            $table->decimal('product_cost', 15, 2)->default(0);
            $table->decimal('product_price', 15, 2)->default(0);
            $table->unsignedBigInteger('product_unit')->nullable();
            $table->unsignedBigInteger('sale_unit')->nullable();
            $table->unsignedBigInteger('purchase_unit')->nullable();
            $table->decimal('stock_alert', 10, 2)->default(5);
            $table->integer('quantity_limit')->nullable();
            $table->timestamps();
        });

        Schema::create('manage_stocks', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id');
            $table->unsignedBigInteger('warehouse_id');
            $table->unsignedBigInteger('product_id');
            $table->decimal('quantity', 15, 2)->default(0);
            $table->integer('alert')->default(0);
            $table->timestamps();
        });

        Schema::create('media', function (Blueprint $table) {
            $table->id();
            $table->morphs('model');
            $table->uuid('uuid')->nullable();
            $table->string('collection_name');
            $table->string('name');
            $table->string('file_name');
            $table->string('mime_type')->nullable();
            $table->string('disk')->default('public');
            $table->string('conversions_disk')->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->text('manipulations')->nullable();
            $table->text('custom_properties')->nullable();
            $table->text('generated_conversions')->nullable();
            $table->text('responsive_images')->nullable();
            $table->unsignedInteger('order_column')->nullable();
            $table->timestamps();
        });

        Schema::create('payment_methods', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->string('drawer_impact_type')->nullable();
            $table->boolean('status')->default(1);
            $table->timestamps();
        });

        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id');
            $table->date('date');
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('warehouse_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('reference_code')->nullable();
            $table->double('discount', 15, 2)->default(0);
            $table->double('tax_amount', 15, 2)->default(0);
            $table->double('shipping', 15, 2)->default(0);
            $table->double('grand_total', 15, 2)->default(0);
            $table->double('paid_amount', 15, 2)->default(0);
            $table->double('received_amount', 15, 2)->default(0);
            $table->integer('payment_type')->default(1);
            $table->integer('payment_status')->default(1);
            $table->integer('status')->default(1);
            $table->string('lifecycle_state')->default('posted');
            $table->timestamps();
        });

        Schema::create('sales_payments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('sale_id');
            $table->date('payment_date')->nullable();
            $table->integer('payment_type')->default(1);
            $table->double('amount', 15, 2)->default(0);
            $table->double('received_amount', 15, 2)->nullable();
            $table->double('tendered_amount', 15, 2)->nullable();
            $table->double('change_amount', 15, 2)->nullable();
            $table->string('reference')->nullable();
            $table->unsignedBigInteger('shift_id')->nullable();
            $table->string('lifecycle_state')->default('posted');
            $table->string('entry_type')->default('payment');
            $table->timestamps();
        });

        Schema::create('sale_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('sale_id');
            $table->unsignedBigInteger('product_id');
            $table->double('quantity', 15, 2)->default(0);
            $table->double('sub_total', 15, 2)->default(0);
            $table->double('product_cost', 15, 2)->nullable();
            $table->timestamps();
        });

        Schema::create('pos_register', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('user_id');
            $table->double('cash_in_hand')->default(0);
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('sales_return', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id');
            $table->unsignedBigInteger('sale_id')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('warehouse_id')->nullable();
            $table->date('date');
            $table->double('tax_rate', 15, 2)->nullable();
            $table->double('tax_amount', 15, 2)->default(0);
            $table->double('discount', 15, 2)->default(0);
            $table->double('shipping', 15, 2)->default(0);
            $table->double('grand_total', 15, 2)->default(0);
            $table->double('paid_amount', 15, 2)->default(0);
            $table->unsignedBigInteger('payment_type')->nullable();
            $table->unsignedBigInteger('refund_payment_method_id')->nullable();
            $table->integer('payment_status')->nullable();
            $table->integer('status')->default(1);
            $table->string('reference_code')->nullable();
            $table->text('note')->nullable();
            $table->unsignedBigInteger('shift_id')->nullable();
            $table->string('lifecycle_state')->default('posted');
            $table->timestamp('voided_at')->nullable();
            $table->timestamp('reversed_at')->nullable();
            $table->string('lifecycle_reason')->nullable();
            $table->timestamps();
        });
        Schema::create('sale_return_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('sale_return_id');
            $table->unsignedBigInteger('product_id');
            $table->double('quantity', 15, 2)->default(0);
            $table->double('sub_total', 15, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('purchases', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id');
            $table->date('date');
            $table->unsignedBigInteger('supplier_id')->nullable();
            $table->unsignedBigInteger('warehouse_id')->nullable();
            $table->string('reference_code')->nullable();
            $table->double('grand_total', 15, 2)->default(0);
            $table->double('paid_amount', 15, 2)->default(0);
            $table->string('lifecycle_state')->default('posted');
            $table->timestamps();
        });

        Schema::create('purchases_return', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id');
            $table->date('date');
            $table->unsignedBigInteger('supplier_id')->nullable();
            $table->unsignedBigInteger('warehouse_id')->nullable();
            $table->double('grand_total', 15, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('expense_categories', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id');
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id');
            $table->date('date');
            $table->unsignedBigInteger('warehouse_id')->nullable();
            $table->unsignedBigInteger('expense_category_id')->nullable();
            $table->double('amount', 15, 2)->default(0);
            $table->string('reference_code')->nullable();
            $table->string('title')->nullable();
            $table->string('lifecycle_state')->default('posted');
            $table->timestamps();
        });

        Schema::create('report_templates', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id');
            $table->unsignedBigInteger('store_id')->default(0);
            $table->unsignedBigInteger('user_id');
            $table->string('name');
            $table->string('module');
            $table->json('config_json');
            $table->string('visibility')->default('private');
            $table->timestamps();
        });
    }

    private function seedFixtures(): void
    {
        $currencyId = DB::table('currencies')->insertGetId(['name' => 'BDT', 'code' => 'BDT', 'symbol' => '৳']);

        $this->planWithReports = Plan::create([
            'name' => 'Reports Pro',
            'price' => 50,
            'frequency' => 1,
            'trial_days' => 0,
            'currency_id' => $currencyId,
            'is_active' => 1,
        ]);
        DB::table('plan_features')->insert([
            'plan_id' => $this->planWithReports->id,
            'pos_management' => 1,
            'reports' => 1,
        ]);

        $this->planWithoutReports = Plan::create([
            'name' => 'Basic No Reports',
            'price' => 0,
            'frequency' => 1,
            'trial_days' => 0,
            'currency_id' => $currencyId,
            'is_active' => 1,
        ]);
        DB::table('plan_features')->insert([
            'plan_id' => $this->planWithoutReports->id,
            'pos_management' => 1,
            'reports' => 0,
        ]);

        $allPerms = [
            'manage_reports',
            'export_custom_reports',
            'view_operational_reports',
            'view_sales_reports',
            'view_profit_loss_reports',
            'view_cost_margin_reports',
            'view_stock_valuation_reports',
            'view_warehouse_valuation_reports',
            'view_dashboard',
            'view_customer_supplier_reports',
            'manage_dashboard',
            'manage_products',
            'manage_purchase',
            'manage_expenses',
            'manage_sale',
            'view_sale',
            'view_sale_return',
            'manage_sale_return',
        ];
        foreach ($allPerms as $permName) {
            Permission::findOrCreate($permName, 'web');
        }

        $sadminRole = Role::create(['name' => Role::SUPER_ADMIN, 'display_name' => 'Super Admin', 'guard_name' => 'web']);
        $this->superAdmin = User::create([
            'tenant_id' => null,
            'email' => 'superadmin@gatec.test',
            'password' => Hash::make('Secret@123'),
            'email_verified_at' => now(),
            'status' => 1,
        ]);
        $this->superAdmin->assignRole($sadminRole);

        MultiTenant::create(['id' => 'tenant-a']);
        MultiTenant::create(['id' => 'tenant-b']);

        $adminRole = Role::create(['name' => Role::ADMIN, 'display_name' => 'Admin', 'guard_name' => 'web']);
        $adminRole->givePermissionTo(['manage_reports', 'export_custom_reports', 'view_operational_reports', 'view_sales_reports', 'view_cost_margin_reports', 'manage_products', 'manage_purchase', 'manage_expenses', 'manage_sale']);

        $this->adminA = User::create([
            'tenant_id' => 'tenant-a',
            'email' => 'adminA@gatec.test',
            'password' => Hash::make('Secret@123'),
            'email_verified_at' => now(),
            'status' => 1,
        ]);
        $this->adminA->assignRole($adminRole);

        $this->storeA1 = Store::create([
            'tenant_id' => 'tenant-a',
            'user_id' => $this->adminA->id,
            'name' => 'Store A1',
            'display_name' => 'Alpha Store One',
            'phone' => '01700000101',
            'status' => 1,
        ]);
        $this->storeA2 = Store::create([
            'tenant_id' => 'tenant-a',
            'user_id' => $this->adminA->id,
            'name' => 'Store A2',
            'display_name' => 'Alpha Store Two',
            'phone' => '01700000102',
            'status' => 1,
        ]);

        $staffRoleA1 = Role::create(['tenant_id' => 'tenant-a', 'name' => 'staff_a1', 'display_name' => 'Staff A1', 'guard_name' => 'web']);
        $staffRoleA1->givePermissionTo(['view_operational_reports', 'view_sales_reports', 'export_custom_reports']);
        $this->staffA1 = User::create([
            'tenant_id' => 'tenant-a',
            'store_id' => $this->storeA1->id,
            'email' => 'staffA1@gatec.test',
            'password' => Hash::make('Secret@123'),
            'email_verified_at' => now(),
            'status' => 1,
        ]);
        $this->staffA1->assignRole($staffRoleA1);
        UserStore::create(['user_id' => $this->staffA1->id, 'store_id' => $this->storeA1->id]);

        $this->adminB = User::create([
            'tenant_id' => 'tenant-b',
            'email' => 'adminB@gatec.test',
            'password' => Hash::make('Secret@123'),
            'email_verified_at' => now(),
            'status' => 1,
        ]);
        $this->adminB->assignRole($adminRole);

        $this->storeB = Store::create([
            'tenant_id' => 'tenant-b',
            'user_id' => $this->adminB->id,
            'name' => 'Store B',
            'display_name' => 'Secret Beta Store',
            'phone' => '01999999999',
            'bin_vat_number' => 'SECRET-VAT-B',
            'status' => 1,
        ]);

        Subscription::withoutGlobalScopes()->create([
            'tenant_id' => 'tenant-a',
            'user_id' => $this->adminA->id,
            'plan_id' => $this->planWithReports->id,
            'status' => Subscription::ACTIVE,
            'start_date' => now()->subDays(5),
            'end_date' => now()->addDays(25),
        ]);
        Subscription::withoutGlobalScopes()->create([
            'tenant_id' => 'tenant-b',
            'user_id' => $this->adminB->id,
            'plan_id' => $this->planWithReports->id,
            'status' => Subscription::ACTIVE,
            'start_date' => now()->subDays(2),
            'end_date' => now()->addDays(28),
        ]);

        $this->whA1 = Warehouse::withoutGlobalScopes()->create(['tenant_id' => 'tenant-a', 'store_id' => $this->storeA1->id, 'name' => 'WH-A1']);
        $this->whA2 = Warehouse::withoutGlobalScopes()->create(['tenant_id' => 'tenant-a', 'store_id' => $this->storeA2->id, 'name' => 'WH-A2']);
        $this->whB = Warehouse::withoutGlobalScopes()->create(['tenant_id' => 'tenant-b', 'store_id' => $this->storeB->id, 'name' => 'WH-B']);

        $unitA = Unit::withoutGlobalScopes()->create(['tenant_id' => 'tenant-a', 'name' => 'Piece', 'short_name' => 'pc']);
        $unitB = Unit::withoutGlobalScopes()->create(['tenant_id' => 'tenant-b', 'name' => 'Piece', 'short_name' => 'pc']);
        $mpA = MainProduct::withoutGlobalScopes()->create(['tenant_id' => 'tenant-a', 'name' => 'Tea', 'code' => 'TEA', 'product_unit' => $unitA->id]);
        $mpB = MainProduct::withoutGlobalScopes()->create(['tenant_id' => 'tenant-b', 'name' => 'Secret', 'code' => 'SEC', 'product_unit' => $unitB->id]);

        $prodA = Product::withoutGlobalScopes()->create([
            'tenant_id' => 'tenant-a',
            'main_product_id' => $mpA->id,
            'name' => '=CMD("calc")',
            'code' => 'TEA-01',
            'product_cost' => 777.77,
            'product_price' => 999.99,
            'product_unit' => $unitA->id,
        ]);
        $prodB = Product::withoutGlobalScopes()->create([
            'tenant_id' => 'tenant-b',
            'main_product_id' => $mpB->id,
            'name' => 'Secret Product B',
            'code' => 'SEC-99',
            'product_cost' => 500,
            'product_price' => 800,
            'product_unit' => $unitB->id,
        ]);

        ManageStock::withoutGlobalScopes()->create(['tenant_id' => 'tenant-a', 'warehouse_id' => $this->whA1->id, 'product_id' => $prodA->id, 'quantity' => 10]);
        ManageStock::withoutGlobalScopes()->create(['tenant_id' => 'tenant-a', 'warehouse_id' => $this->whA2->id, 'product_id' => $prodA->id, 'quantity' => 25]);
        ManageStock::withoutGlobalScopes()->create(['tenant_id' => 'tenant-b', 'warehouse_id' => $this->whB->id, 'product_id' => $prodB->id, 'quantity' => 99]);

        $custA = Customer::withoutGlobalScopes()->create(['tenant_id' => 'tenant-a', 'name' => 'Customer A']);
        $custVoidOnly = Customer::withoutGlobalScopes()->create(['tenant_id' => 'tenant-a', 'name' => 'VoidOnly Customer']);
        $custB = Customer::withoutGlobalScopes()->create(['tenant_id' => 'tenant-b', 'name' => 'Secret Customer B']);
        $pmA = PaymentMethod::withoutGlobalScopes()->create(['tenant_id' => 'tenant-a', 'name' => 'Cash', 'drawer_impact_type' => 'cash']);
        $pmB = PaymentMethod::withoutGlobalScopes()->create(['tenant_id' => 'tenant-b', 'name' => 'Cash', 'drawer_impact_type' => 'cash']);

        $saleA1 = Sale::withoutGlobalScopes()->create([
            'tenant_id' => 'tenant-a',
            'date' => now()->toDateString(),
            'customer_id' => $custA->id,
            'warehouse_id' => $this->whA1->id,
            'user_id' => $this->adminA->id,
            'reference_code' => 'SA-A1-001',
            'grand_total' => 500,
            'paid_amount' => 500,
            'payment_type' => $pmA->id,
            'lifecycle_state' => 'posted',
        ]);
        $saleA2 = Sale::withoutGlobalScopes()->create([
            'tenant_id' => 'tenant-a',
            'date' => now()->toDateString(),
            'customer_id' => $custA->id,
            'warehouse_id' => $this->whA2->id,
            'user_id' => $this->adminA->id,
            'reference_code' => 'SA-A2-002',
            'grand_total' => 700,
            'paid_amount' => 700,
            'payment_type' => $pmA->id,
            'lifecycle_state' => 'posted',
        ]);
        // Voided sale on Tenant A should be ignored by best customers PDF
        $voidSale = Sale::withoutGlobalScopes()->create([
            'tenant_id' => 'tenant-a',
            'date' => now()->toDateString(),
            'customer_id' => $custA->id,
            'warehouse_id' => $this->whA1->id,
            'user_id' => $this->adminA->id,
            'reference_code' => 'SA-A1-VOID',
            'grand_total' => 9000,
            'paid_amount' => 0,
            'payment_type' => $pmA->id,
        ]);
        $voidSale->lifecycle_state = 'voided';
        $voidSale->save();

        $voidOnlySale = Sale::withoutGlobalScopes()->create([
            'tenant_id' => 'tenant-a',
            'date' => now()->toDateString(),
            'customer_id' => $custVoidOnly->id,
            'warehouse_id' => $this->whA1->id,
            'user_id' => $this->adminA->id,
            'reference_code' => 'SA-VOID-ONLY',
            'grand_total' => 99999,
            'paid_amount' => 0,
            'payment_type' => $pmA->id,
        ]);
        $voidOnlySale->lifecycle_state = 'reversed';
        $voidOnlySale->save();

        $saleB = Sale::withoutGlobalScopes()->create([
            'tenant_id' => 'tenant-b',
            'date' => now()->toDateString(),
            'customer_id' => $custB->id,
            'warehouse_id' => $this->whB->id,
            'user_id' => $this->adminB->id,
            'reference_code' => 'SA-B-SECRET',
            'grand_total' => 8888,
            'paid_amount' => 8888,
            'payment_type' => $pmB->id,
            'lifecycle_state' => 'posted',
        ]);

        SalesPayment::create(['sale_id' => $saleA1->id, 'payment_date' => now()->toDateString(), 'payment_type' => $pmA->id, 'amount' => 500, 'reference' => 'PAY-A1']);
        SalesPayment::create(['sale_id' => $saleA2->id, 'payment_date' => now()->toDateString(), 'payment_type' => $pmA->id, 'amount' => 700, 'reference' => 'PAY-A2']);
        SalesPayment::create(['sale_id' => $saleB->id, 'payment_date' => now()->toDateString(), 'payment_type' => $pmB->id, 'amount' => 8888, 'reference' => 'PAY-B-SECRET']);

        $supA = Supplier::withoutGlobalScopes()->create(['tenant_id' => 'tenant-a', 'name' => 'Supplier A']);
        $supB = Supplier::withoutGlobalScopes()->create(['tenant_id' => 'tenant-b', 'name' => 'Secret Supplier B']);
        $pA = new Purchase([
            'date' => now()->toDateString(),
            'supplier_id' => $supA->id,
            'warehouse_id' => $this->whA1->id,
            'reference_code' => 'PU-A1-001',
            'grand_total' => 300,
            'paid_amount' => 300,
        ]);
        $pA->tenant_id = 'tenant-a';
        $pA->save();

        $pB = new Purchase([
            'date' => now()->toDateString(),
            'supplier_id' => $supB->id,
            'warehouse_id' => $this->whB->id,
            'reference_code' => 'PU-B-SECRET',
            'grand_total' => 9999,
            'paid_amount' => 9999,
        ]);
        $pB->tenant_id = 'tenant-b';
        $pB->save();

        $expCatA = ExpenseCategory::withoutGlobalScopes()->create(['tenant_id' => 'tenant-a', 'name' => 'Rent']);
        $eA = new Expense([
            'date' => now()->toDateString(),
            'warehouse_id' => $this->whA1->id,
            'expense_category_id' => $expCatA->id,
            'reference_code' => 'EX-A1-001',
            'title' => 'Shop Rent',
            'amount' => 150,
        ]);
        $eA->tenant_id = 'tenant-a';
        $eA->save();

        $eB = new Expense([
            'date' => now()->toDateString(),
            'warehouse_id' => $this->whB->id,
            'reference_code' => 'EX-B-SECRET',
            'title' => 'Secret Expense B',
            'amount' => 5555,
        ]);
        $eB->tenant_id = 'tenant-b';
        $eB->save();
    }

    private function makeUserWithPerms(string $tenantId, array $perms, ?int $storeId = null): User
    {
        $role = Role::create([
            'tenant_id' => $tenantId,
            'name' => 'role_' . Str::random(8),
            'display_name' => 'Custom',
            'guard_name' => 'web',
        ]);
        foreach ($perms as $p) {
            $role->givePermissionTo($p);
        }

        $user = User::create([
            'tenant_id' => $tenantId,
            'store_id' => $storeId,
            'email' => Str::lower(Str::random(8)) . '@gatec.test',
            'password' => Hash::make('Secret@123'),
            'email_verified_at' => now(),
            'status' => 1,
        ]);
        $user->assignRole($role);
        if ($storeId !== null) {
            UserStore::create(['user_id' => $user->id, 'store_id' => $storeId]);
        }

        return $user;
    }

    public function test_def1_foreign_store_id_branding_idor_is_blocked(): void
    {
        Sanctum::actingAs($this->adminA);

        // Tenant A cannot fetch Tenant B branding via /api/reports/preview
        $this->postJson('/api/reports/preview', [
            'module' => 'sales',
            'store_id' => $this->storeB->id,
        ])->assertStatus(403);

        // Tenant A cannot fetch Tenant B branding via /api/documents/pdf
        $this->postJson('/api/documents/pdf', [
            'document_type' => 'report',
            'store_id' => $this->storeB->id,
            'document_data' => [
                'title' => 'Probe',
                'columns' => [['key' => 'x', 'label' => 'X']],
                'rows' => [['x' => '1']],
            ],
        ])->assertStatus(403);

        // Store-restricted Staff A1 cannot spoof Store A2 branding within Tenant A
        Sanctum::actingAs($this->staffA1);
        $this->postJson('/api/reports/preview', [
            'module' => 'sales',
            'store_id' => $this->storeA2->id,
        ])->assertStatus(403);

        // Valid Store A1 branding works cleanly
        $ok = $this->postJson('/api/reports/preview', [
            'module' => 'sales',
            'store_id' => $this->storeA1->id,
        ])->assertStatus(200);
        $this->assertSame('Alpha Store One', $ok->json('data.store.name'));
        $this->assertNotSame('Secret Beta Store', $ok->json('data.store.name'));
    }

    public function test_def2_stock_report_excel_hides_product_cost_and_enforces_granular_permissions(): void
    {
        // 1. StockReportExport omits product_cost for non-cost-authorized user & neutralizes formulas
        $opsOnlyUser = $this->makeUserWithPerms('tenant-a', ['view_operational_reports', 'export_custom_reports'], $this->storeA1->id);
        Auth::login($opsOnlyUser);
        $htmlNoCost = (new StockReportExport())->view()->render();
        $this->assertStringNotContainsString('777.77', $htmlNoCost);
        $this->assertStringNotContainsString(__('messages.pdf.cost'), $htmlNoCost);
        $this->assertStringContainsString('999.99', $htmlNoCost);
        $this->assertStringContainsString('&#039;=CMD(&quot;calc&quot;)', $htmlNoCost);

        // 2. Cost-authorized user sees product_cost
        Auth::login($this->adminA);
        $htmlWithCost = (new StockReportExport())->view()->render();
        $this->assertStringContainsString('777.77', $htmlWithCost);
        $this->assertStringContainsString(__('messages.pdf.cost'), $htmlWithCost);

        // 3. Export-only permission cannot access module Excel exports
        $exportOnly = $this->makeUserWithPerms('tenant-a', ['export_custom_reports'], $this->storeA1->id);
        Sanctum::actingAs($exportOnly);
        $this->getJson('/api/sales-report-excel')->assertStatus(403);
        if (\Illuminate\Support\Facades\Route::has('payment-report-excel') || Schema::hasTable('pos_register_shifts')) {
            $this->getJson('/api/payment-report-excel')->assertStatus(403);
        }
        $this->getJson('/api/purchases-report-excel')->assertStatus(403);
        $this->getJson('/api/stock-report-excel')->assertStatus(403);
        $this->getJson('/api/expense-report-excel')->assertStatus(403);

        // 4. view_sales_reports WITHOUT export_custom_reports cannot hit sales-report-excel
        $salesViewOnly = $this->makeUserWithPerms('tenant-a', ['view_sales_reports'], $this->storeA1->id);
        Sanctum::actingAs($salesViewOnly);
        $this->getJson('/api/sales-report-excel')->assertStatus(403);

        // 5. view_operational_reports + export_custom_reports can export stock-report-excel, blocked from sales/purchases
        Sanctum::actingAs($opsOnlyUser);
        $this->getJson('/api/stock-report-excel')->assertStatus(200);
        $this->getJson('/api/sales-report-excel')->assertStatus(403);
        $this->getJson('/api/purchases-report-excel')->assertStatus(403);

        // 6. view_sales_reports + export_custom_reports can export payment/sales-report-excel, blocked from purchases/stock
        $salesExportUser = $this->makeUserWithPerms('tenant-a', ['view_sales_reports', 'export_custom_reports'], $this->storeA1->id);
        Sanctum::actingAs($salesExportUser);
        if (Schema::hasTable('pos_register_shifts')) {
            $this->getJson('/api/payment-report-excel')->assertStatus(200);
        }
        $this->getJson('/api/sales-report-excel')->assertStatus(200);
        $this->getJson('/api/purchases-report-excel')->assertStatus(403);
        $this->getJson('/api/stock-report-excel')->assertStatus(403);
    }

    public function test_def3_private_files_manage_dashboard_and_documents_pdf_plan_feature(): void
    {
        $disk = Storage::disk(config('filesystems.protected', 'local_protected'));
        $fileA = 'tenant-a/exports/pdf/gatec-a.pdf';
        $fileB = 'tenant-b/exports/pdf/gatec-b.pdf';
        $fileGlobal = 'global/exports/pdf/gatec-global.pdf';
        $disk->put($fileA, '%PDF-1.4 A');
        $disk->put($fileB, '%PDF-1.4 B');
        $disk->put($fileGlobal, '%PDF-1.4 G');

        try {
            // 1. Report viewer with view_operational_reports can download own tenant file, blocked from Tenant B
            $opsUser = $this->makeUserWithPerms('tenant-a', ['view_operational_reports'], $this->storeA1->id);
            Sanctum::actingAs($opsUser);
            $this->get('/api/private-files/' . $fileA)->assertStatus(200);
            $this->get('/api/private-files/' . $fileB)->assertStatus(403);

            // 2. manage_dashboard-only user is blocked from private-files and UniversalReportService
            $dashOnly = $this->makeUserWithPerms('tenant-a', ['manage_dashboard'], $this->storeA1->id);
            Sanctum::actingAs($dashOnly);
            $this->get('/api/private-files/' . $fileA)->assertStatus(403);

            $service = app(UniversalReportService::class);
            $dashBlockedSales = false;
            try {
                $service->assertAuthorized('sales', $dashOnly);
            } catch (AuthorizationException $e) {
                $dashBlockedSales = true;
            }
            $this->assertTrue($dashBlockedSales);

            $dashBlockedCustom = false;
            try {
                $service->assertAuthorized('custom_summary', $dashOnly);
            } catch (AuthorizationException $e) {
                $dashBlockedCustom = true;
            }
            $this->assertTrue($dashBlockedCustom);

            // 3. Super Admin without explicit permission rows can download global/, blocked from tenant-b/
            Sanctum::actingAs($this->superAdmin);
            $this->get('/api/private-files/' . $fileGlobal)->assertStatus(200);
            $this->get('/api/private-files/' . $fileB)->assertStatus(403);

            // 4. PlanFeatureService::hasFeature('reports') enforced on documents/pdf for document_type=report
            Subscription::withoutGlobalScopes()
                ->where('user_id', $this->adminA->id)
                ->update(['plan_id' => $this->planWithoutReports->id]);

            Sanctum::actingAs($this->adminA);
            $this->postJson('/api/documents/pdf', [
                'document_type' => 'report',
                'document_data' => [
                    'title' => 'Blocked Report',
                    'columns' => [['key' => 'a', 'label' => 'A']],
                    'rows' => [['a' => '1']],
                ],
            ])->assertStatus(403);

            // Restoring plan with reports=1 allows generation
            Subscription::withoutGlobalScopes()
                ->where('user_id', $this->adminA->id)
                ->update(['plan_id' => $this->planWithReports->id]);
            $this->postJson('/api/documents/pdf', [
                'document_type' => 'report',
                'document_data' => [
                    'title' => 'Allowed Report',
                    'columns' => [['key' => 'a', 'label' => 'A']],
                    'rows' => [['a' => '1']],
                ],
            ])->assertStatus(200);
        } finally {
            $disk->delete([$fileA, $fileB, $fileGlobal]);
        }
    }

    public function test_def4_superadmin_empty_query_fails_closed_and_store_id_scopes_cleanly(): void
    {
        $service = app(UniversalReportService::class);
        Sanctum::actingAs($this->superAdmin);

        // 1. UniversalReportService: Super Admin without store_id gets 0 rows (never all tenants)
        $emptySales = $service->buildDataset('sales', [], $this->superAdmin);
        $this->assertCount(0, $emptySales['rows']);

        // 2. Super Admin with store_id=storeB gets ONLY Tenant B's sales and branding
        $storeBSales = $service->buildDataset('sales', ['store_id' => $this->storeB->id], $this->superAdmin);
        $this->assertCount(1, $storeBSales['rows']);
        $this->assertSame('SA-B-SECRET', $storeBSales['rows'][0]['reference_code']);
        $this->assertSame('Secret Beta Store', $storeBSales['store']['name']);

        // 3. Payment Report (Release 4 Cash Drawer): Super Admin without store_id fails closed (0 rows)
        if (Schema::hasTable('pos_register_shifts')) {
            $sadminRoleWithPerm = Role::where('name', Role::SUPER_ADMIN)->firstOrFail();
            $sadminRoleWithPerm->givePermissionTo(['manage_reports', 'view_sales_reports']);
            app(PermissionRegistrar::class)->forgetCachedPermissions();
            $this->superAdmin->refresh();

            $emptyPay = $this->getJson('/api/payment-report')->assertStatus(200);
            $this->assertSame(0, (int) $emptyPay->json('data.summary.payment_count'));

            // 4. Payment Report: Super Admin with store_id=storeB gets ONLY Tenant B payments
            $storeBPay = $this->getJson('/api/payment-report?store_id=' . $this->storeB->id)->assertStatus(200);
            $this->assertSame(1, (int) $storeBPay->json('data.summary.payment_count'));
            $this->assertEquals(8888.0, (float) $storeBPay->json('data.summary.total_applied'));
            $this->assertSame('PAY-B-SECRET', $storeBPay->json('data.payments.data.0.payment_reference'));
        }

        // 5. Subscriptions report respects store_id / date filters
        $subsStoreB = $service->buildDataset('subscriptions', ['store_id' => $this->storeB->id], $this->superAdmin);
        $this->assertCount(1, $subsStoreB['rows']);
        $this->assertSame('adminB@gatec.test', $subsStoreB['rows'][0]['user_name']);
    }

    public function test_def5_authoritative_modules_ignore_forged_client_rows(): void
    {
        Sanctum::actingAs($this->adminA);

        foreach (['sales', 'purchases', 'expenses', 'stock'] as $module) {
            $res = $this->postJson('/api/reports/preview', [
                'module' => $module,
                'rows' => [
                    [
                        'reference_code' => 'FORGED-ROW-999',
                        'grand_total' => 999999,
                        'amount' => 999999,
                        'quantity' => 999999,
                    ],
                ],
            ])->assertStatus(200);

            $serialized = json_encode($res->json('data.rows'));
            $this->assertStringNotContainsString('FORGED-ROW-999', (string) $serialized);
            $this->assertStringNotContainsString('999999', (string) $serialized);
            $this->assertStringNotContainsString('SECRET', (string) $serialized);
        }
    }

    public function test_def6_and_def7_warehouse_scoping_templates_and_best_customers_lifecycle(): void
    {
        // 1. Cross-tenant warehouse_id on /api/stock-report preserves 200 + 0 rows contract
        Sanctum::actingAs($this->adminA);
        $crossWh = $this->getJson('/api/stock-report?warehouse_id=' . $this->whB->id)->assertStatus(200);
        $this->assertSame(0, (int) $crossWh->json('meta.total'));
        $this->assertCount(0, $crossWh->json('data'));

        // 2. Store-restricted Staff A1 within multi-store Tenant A:
        //    - omitted warehouse_id only shows WH-A1 (10 qty), never WH-A2 (25 qty)
        //    - explicit WH-A2 warehouse_id is blocked (403) across stock, sales, payment reports
        Sanctum::actingAs($this->staffA1);
        $scopedStock = $this->getJson('/api/stock-report')->assertStatus(200);
        $this->assertSame(1, (int) $scopedStock->json('meta.total'));
        $this->assertEquals(10.0, (float) $scopedStock->json('data.0.attributes.quantity'));

        $this->getJson('/api/stock-report?warehouse_id=' . $this->whA2->id)->assertStatus(403);
        if (Schema::hasTable('pos_register_shifts')) {
            $this->getJson('/api/payment-report?warehouse_id=' . $this->whA2->id)->assertStatus(403);
        }

        // 3. store_shared templates are filtered by active store_id
        ReportTemplate::create([
            'tenant_id' => 'tenant-a',
            'store_id' => $this->storeA1->id,
            'user_id' => $this->adminA->id,
            'name' => 'Store A1 Shared',
            'module' => 'sales',
            'config_json' => ['columns' => ['date']],
            'visibility' => 'store_shared',
        ]);
        ReportTemplate::create([
            'tenant_id' => 'tenant-a',
            'store_id' => $this->storeA2->id,
            'user_id' => $this->adminA->id,
            'name' => 'Store A2 Shared',
            'module' => 'sales',
            'config_json' => ['columns' => ['date']],
            'visibility' => 'store_shared',
        ]);

        Sanctum::actingAs($this->adminA);
        $tplA1 = $this->getJson('/api/reports/templates?module=sales&store_id=' . $this->storeA1->id)->assertStatus(200);
        $namesA1 = collect($tplA1->json('data'))->pluck('name')->all();
        $this->assertContains('Store A1 Shared', $namesA1);
        $this->assertNotContains('Store A2 Shared', $namesA1);

        // 4. CustomerAPIController::bestCustomersPdfDownload excludes voided/draft/reversed sales
        $bestJson = $this->getJson('/api/best-customers-report')->assertStatus(200);
        $bestGrandTotal = (float) ($bestJson->json('top_customers.0.grand_total') ?? 0);
        $bestSalesCount = (int) ($bestJson->json('top_customers.0.sales_count') ?? 0);
        $this->assertEquals(1200.0, $bestGrandTotal); // 500 + 700, excluding 9000 voided
        $this->assertSame(2, $bestSalesCount);
        $this->assertSame('Customer A', $bestJson->json('top_customers.0.name'));

        $pdfRes = $this->getJson('/api/best-customers-pdf-download')->assertStatus(200);
        $pdfUrl = (string) $pdfRes->json('data.best_customers_pdf_url');
        $this->assertStringContainsString('/api/private-files/tenant-a/exports/pdf/', $pdfUrl);
        $relPath = Str::after($pdfUrl, '/api/private-files/');
        $pdfBytes = (string) Storage::disk(config('filesystems.protected', 'local_protected'))->get($relPath);
        $this->assertNotEmpty($pdfBytes);
        Storage::disk(config('filesystems.protected', 'local_protected'))->delete($relPath);
    }

    public function test_store_scoped_users_cannot_access_other_store_sales_or_lifecycle_actions(): void
    {
        $storeScopedUser = $this->makeUserWithPerms(
            'tenant-a',
            ['view_sale', 'manage_sale'],
            $this->storeA1->id
        );
        $saleA2 = Sale::withoutGlobalScopes()
            ->where('reference_code', 'SA-A2-002')
            ->firstOrFail();
        $productA = Product::withoutGlobalScopes()
            ->where('tenant_id', 'tenant-a')
            ->firstOrFail();

        $this->actingAs($storeScopedUser, 'sanctum')
            ->getJson('/api/sales/' . $saleA2->id)
            ->assertStatus(403);

        $this->actingAs($storeScopedUser, 'sanctum')
            ->putJson('/api/sales/' . $saleA2->id, [
                'date' => now()->toDateString(),
                'customer_id' => $saleA2->customer_id,
                'warehouse_id' => $saleA2->warehouse_id,
                'status' => Sale::COMPLETED,
                'payment_status' => Sale::UNPAID,
                'sale_items' => [[
                    'product_id' => $productA->id,
                    'quantity' => 1,
                    'sale_unit' => $productA->product_unit,
                ]],
            ])
            ->assertStatus(403);

        $salesCount = Sale::withoutGlobalScopes()->where('tenant_id', 'tenant-a')->count();
        $createResponse = $this->actingAs($storeScopedUser, 'sanctum')
            ->postJson('/api/sales', [
                'date' => now()->toDateString(),
                'customer_id' => $saleA2->customer_id,
                'warehouse_id' => $saleA2->warehouse_id,
                'grand_total' => 25,
                'status' => Sale::COMPLETED,
                'payment_status' => Sale::UNPAID,
                'sale_items' => [[
                    'product_id' => $productA->id,
                    'quantity' => 1,
                    'sale_unit' => $productA->product_unit,
                ]],
            ]);
        $this->assertSame(403, $createResponse->status(), $createResponse->getContent());
        $this->assertSame(
            $salesCount,
            Sale::withoutGlobalScopes()->where('tenant_id', 'tenant-a')->count()
        );

        try {
            app(\App\Services\Lifecycle\Handlers\SaleLifecycleHandler::class)->authorize(
                'sale',
                $saleA2,
                \App\Services\Lifecycle\LifecycleAction::VOID,
                $storeScopedUser
            );
            $this->fail('Expected store-scoped lifecycle authorization to reject the sale.');
        } catch (\Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException) {
            $this->assertTrue(true);
        }
    }

    public function test_store_scoped_users_cannot_create_read_update_settle_or_reverse_other_store_returns(): void
    {
        $storeScopedUser = $this->makeUserWithPerms(
            'tenant-a',
            [
                'view_sale_return',
                'manage_sale_return',
                'view_sales_reports',
                'view_customer_supplier_reports',
                'view_operational_reports',
                'view_profit_loss_reports',
                'view_dashboard',
                'view_stock_valuation_reports',
                'view_warehouse_valuation_reports',
            ],
            $this->storeA1->id
        );
        $saleA1 = Sale::withoutGlobalScopes()
            ->where('reference_code', 'SA-A1-001')
            ->firstOrFail();
        $saleA2 = Sale::withoutGlobalScopes()
            ->where('reference_code', 'SA-A2-002')
            ->firstOrFail();
        $foreignStoreStock = fn (): array => DB::table('manage_stocks')
            ->where('warehouse_id', $saleA2->warehouse_id)
            ->orderBy('product_id')
            ->get(['product_id', 'quantity'])
            ->map(fn ($row) => [(int) $row->product_id, (float) $row->quantity])
            ->all();
        $foreignStoreStockBefore = $foreignStoreStock();

        $returnA1 = SaleReturn::withoutGlobalScopes()->forceCreate([
            'tenant_id' => 'tenant-a',
            'sale_id' => $saleA1->id,
            'customer_id' => $saleA1->customer_id,
            'warehouse_id' => $saleA1->warehouse_id,
            'date' => now()->toDateString(),
            'grand_total' => 10,
            'reference_code' => 'SR-A1-LOCAL',
            'status' => SaleReturn::RECEIVED,
            'payment_status' => SaleReturn::UNPAID,
        ]);
        $returnA2 = SaleReturn::withoutGlobalScopes()->forceCreate([
            'tenant_id' => 'tenant-a',
            'sale_id' => $saleA2->id,
            'customer_id' => $saleA2->customer_id,
            'warehouse_id' => $saleA2->warehouse_id,
            'date' => now()->toDateString(),
            'grand_total' => 20,
            'reference_code' => 'SR-A2-FOREIGN',
            'status' => SaleReturn::RECEIVED,
            'payment_status' => SaleReturn::UNPAID,
        ]);
        $otherStoreSaleForLocalCustomer = Sale::withoutGlobalScopes()->forceCreate([
            'tenant_id' => 'tenant-a',
            'date' => now()->toDateString(),
            'customer_id' => $saleA1->customer_id,
            'warehouse_id' => $saleA2->warehouse_id,
            'user_id' => $this->adminA->id,
            'reference_code' => 'SA-A2-SHARED-CUSTOMER',
            'grand_total' => 30,
            'status' => Sale::COMPLETED,
            'lifecycle_state' => 'posted',
        ]);
        SaleReturn::withoutGlobalScopes()->forceCreate([
            'tenant_id' => 'tenant-a',
            'sale_id' => $otherStoreSaleForLocalCustomer->id,
            'customer_id' => $saleA1->customer_id,
            'warehouse_id' => $saleA2->warehouse_id,
            'date' => now()->toDateString(),
            'grand_total' => 30,
            'reference_code' => 'SR-A1-OTHER-STORE',
            'status' => SaleReturn::RECEIVED,
            'payment_status' => SaleReturn::UNPAID,
        ]);
        $product = Product::withoutGlobalScopes()->where('tenant_id', 'tenant-a')->firstOrFail();
        $brandA = Brand::withoutGlobalScopes()->create([
            'tenant_id' => 'tenant-a',
            'name' => 'Brand A',
        ]);
        $product->brand_id = $brandA->id;
        $product->save();
        DB::table('sale_items')->insert([
            [
                'sale_id' => $saleA1->id,
                'product_id' => $product->id,
                'quantity' => 1,
                'sub_total' => 100,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'sale_id' => $saleA2->id,
                'product_id' => $product->id,
                'quantity' => 3,
                'sub_total' => 300,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
        $nullStoreWarehouse = Warehouse::withoutGlobalScopes()->findOrFail(
            DB::table('warehouses')->insertGetId([
                'tenant_id' => 'tenant-a',
                'store_id' => null,
                'name' => 'Unassigned Store Warehouse',
                'pos_enabled' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ])
        );
        $nullStoreStock = ManageStock::withoutGlobalScopes()->create([
            'tenant_id' => 'tenant-a',
            'warehouse_id' => $nullStoreWarehouse->id,
            'product_id' => $product->id,
            'quantity' => 100,
            'alert' => 1,
        ]);
        $nullStoreStockBefore = (float) $nullStoreStock->quantity;
        $nullStoreSale = Sale::withoutGlobalScopes()->forceCreate([
            'tenant_id' => 'tenant-a',
            'date' => now()->toDateString(),
            'customer_id' => $saleA1->customer_id,
            'warehouse_id' => $nullStoreWarehouse->id,
            'user_id' => $this->adminA->id,
            'reference_code' => 'SA-NULL-STORE',
            'grand_total' => 50,
            'status' => Sale::COMPLETED,
            'lifecycle_state' => 'posted',
        ]);
        $nullStoreReturn = SaleReturn::withoutGlobalScopes()->forceCreate([
            'tenant_id' => 'tenant-a',
            'sale_id' => $nullStoreSale->id,
            'customer_id' => $saleA1->customer_id,
            'warehouse_id' => $nullStoreWarehouse->id,
            'date' => now()->toDateString(),
            'grand_total' => 50,
            'reference_code' => 'SR-NULL-STORE',
            'status' => SaleReturn::RECEIVED,
            'payment_status' => SaleReturn::UNPAID,
        ]);
        DB::table('sale_return_items')->insert([
            [
                'sale_return_id' => $returnA1->id,
                'product_id' => $product->id,
                'quantity' => 1,
                'sub_total' => 10,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'sale_return_id' => $returnA2->id,
                'product_id' => $product->id,
                'quantity' => 1,
                'sub_total' => 20,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $this->actingAs($storeScopedUser, 'sanctum');
        $list = $this->getJson('/api/sales-return')->assertOk();
        $this->assertStringContainsString('SR-A1-LOCAL', $list->getContent());
        $this->assertStringNotContainsString('SR-A2-FOREIGN', $list->getContent());
        $this->assertStringNotContainsString('SR-NULL-STORE', $list->getContent());
        $this->getJson('/api/sales-return/' . $returnA1->id)->assertOk();
        $storeValuation = app(\App\Services\Reporting\WarehouseInventoryValuationService::class)
            ->getValuation($storeScopedUser);
        $this->assertSame(1, $storeValuation['warehouse_count']);
        $this->assertSame([$this->whA1->id], array_column($storeValuation['warehouses'], 'warehouse_id'));
        $this->getJson('/api/warehouse-inventory-valuation?warehouse_id=' . $this->whA2->id)->assertStatus(403);
        $this->getJson('/api/warehouse-inventory-valuation?warehouse_id=' . $nullStoreWarehouse->id)->assertStatus(403);
        $stockValuation = $this->getJson('/api/stock-valuation')->assertOk();
        $this->assertSame([$this->whA1->id], array_column($stockValuation->json('data.warehouses'), 'warehouse_id'));
        $stockAlerts = $this->getJson('/api/product-stock-alerts')->assertOk();
        $this->assertSame([], $stockAlerts->json('0.data'));
        $foreignRead = $this->getJson('/api/sales-return/' . $returnA2->id)->assertStatus(403);
        $this->assertStringNotContainsString('SR-A2-FOREIGN', $foreignRead->getContent());
        $this->getJson('/api/sales-return/' . $nullStoreReturn->id)->assertStatus(403);
        $this->getJson('/api/sale-return-info/' . $returnA2->id)->assertStatus(403);
        $this->getJson('/api/sales-return/paid/' . $returnA2->id)->assertStatus(403);
        $this->getJson('/api/sales-return/paid/' . $nullStoreReturn->id)->assertStatus(403);

        $returnsReportConfig = [
            'columns' => ['reference_code', 'grand_total'],
            'selected_ids' => [$returnA1->id, $returnA2->id],
        ];
        $customReportQuery = app(\App\Services\Reporting\CustomReportQueryService::class);
        foreach ([
            $customReportQuery->preview('returns', $returnsReportConfig, $storeScopedUser, $this->storeA1->id),
            $customReportQuery->fetchForExport('returns', $returnsReportConfig, $storeScopedUser, $this->storeA1->id),
        ] as $returnsReport) {
            $this->assertCount(1, $returnsReport['rows']);
            $this->assertSame('SR-A1-LOCAL', $returnsReport['rows'][0]['reference_code']);
        }

        Auth::shouldUse('web');
        Auth::login($storeScopedUser);
        request()->query->replace([]);
        $warehouseExportHtml = (new SaleReturnWarehouseReportExport())->view()->render();
        $this->assertStringContainsString('SR-A1-LOCAL', $warehouseExportHtml);
        $this->assertStringNotContainsString('SR-A2-FOREIGN', $warehouseExportHtml);

        request()->query->set('product_id', $product->id);
        $productExportHtml = (new ProductSaleReturnReportExport())->view()->render();
        $this->assertStringContainsString('SR-A1-LOCAL', $productExportHtml);
        $this->assertStringNotContainsString('SR-A2-FOREIGN', $productExportHtml);

        Storage::fake(config('filesystems.protected', 'local_protected'));
        $pdfOutput = \Mockery::mock(\Barryvdh\DomPDF\PDF::class);
        $pdfOutput->shouldReceive('output')->once()->andReturn('%PDF-1.4 test');
        \Barryvdh\DomPDF\Facade\Pdf::shouldReceive('loadHTML')
            ->once()
            ->withArgs(function (string $html): bool {
                $this->assertStringContainsString('SR-A1-LOCAL', $html);
                $this->assertStringNotContainsString('SR-A1-OTHER-STORE', $html);

                return true;
            })
            ->andReturn($pdfOutput);
        Sanctum::actingAs($storeScopedUser);
        $this->getJson('/api/customer-returns-pdf-download/' . $saleA1->customer_id)->assertOk();
        $todayReport = $this->getJson('/api/today-sales-overall-report')->assertOk();
        $this->assertEquals(500.0, (float) $todayReport->json('data.today_sales_total_amount'));
        $this->assertEquals(500.0, (float) $todayReport->json('data.today_sales_payment_amount'));
        $soldProducts = $todayReport->json('data.today_total_products_sold');
        $this->assertCount(1, $soldProducts);
        $this->assertEquals(100.0, (float) $soldProducts[0]['grand_total']);
        $this->assertEquals(1.0, (float) $soldProducts[0]['total_quantity']);
        $brandReport = $todayReport->json('data.today_brand_report');
        $this->assertCount(1, $brandReport);
        $this->assertEquals(100.0, (float) $brandReport[0]['grand_total']);
        $this->assertEquals(1.0, (float) $brandReport[0]['total_quantity']);
        $this->assertEquals(10.0, (float) $todayReport->json('data.today_sales_total_return_amount'));
        $this->getJson('/api/profit-loss-report')->assertStatus(422);
        $this->getJson('/api/profit-loss-report?warehouse_id=' . $this->whA2->id)->assertStatus(403);
        $this->assertContains(
            $this->storeA1->id,
            \App\Services\Reporting\SalesReportQueryService::resolveAccessibleStoreIds($storeScopedUser)
        );
        $this->assertSame(
            [$this->whA1->id],
            Warehouse::whereIn('store_id', [$this->storeA1->id])->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all()
        );
        $dashboardDate = now()->toDateString();
        $dashboardDateFilter = "start_date={$dashboardDate}&end_date={$dashboardDate}";
        $this->assertEquals(
            500.0,
            (float) Sale::lifecycleActive()->whereDate('date', $dashboardDate)->where('warehouse_id', $this->whA1->id)->sum('grand_total')
        );
        $directDashboardSummary = app(\App\Services\ProfitCalculationService::class)
            ->getProfitLossSummary($dashboardDate, $dashboardDate, (int) $this->whA1->id);
        $this->assertEquals(500.0, (float) $directDashboardSummary['sales']);
        $this->getJson('/api/all-sales-purchases-count?' . $dashboardDateFilter . '&warehouse_id=' . $this->whA1->id)
            ->assertOk()
            ->assertJsonPath('data.all_sales_count', 500);
        $dashboardSummary = $this->getJson('/api/all-sales-purchases-count?' . $dashboardDateFilter)->assertOk();
        $this->assertEquals(500.0, (float) $dashboardSummary->json('data.all_sales_count'));
        $dashboardChart = $this->getJson(
            '/api/dashboard-profitability-chart?' . $dashboardDateFilter . '&warehouse_id=all&group_by=daily'
        )->assertOk();
        $this->assertEquals(500.0, (float) $dashboardChart->json('data.totals.sales'));
        $this->getJson('/api/all-sales-purchases-count?' . $dashboardDateFilter . '&warehouse_id=' . $this->whA2->id)->assertStatus(403);

        $userWithoutStoreAccess = $this->makeUserWithPerms('tenant-a', ['view_dashboard']);
        Sanctum::actingAs($userWithoutStoreAccess);
        $emptyDashboard = $this->getJson('/api/all-sales-purchases-count?' . $dashboardDateFilter)->assertOk();
        $this->assertEquals(0.0, (float) $emptyDashboard->json('data.all_sales_count'));
        $this->getJson('/api/all-sales-purchases-count?' . $dashboardDateFilter . '&warehouse_id=' . $this->whA1->id)->assertStatus(403);

        $exportUser = $this->makeUserWithPerms(
            'tenant-a',
            ['view_sales_reports', 'export_custom_reports'],
            $this->storeA1->id
        );
        Sanctum::actingAs($exportUser);
        $this->getJson('/api/sales-return-report-excel')->assertOk();
        $this->getJson('/api/get-product-sale-return-report-excel?product_id=' . $product->id)->assertOk();

        Sanctum::actingAs($storeScopedUser);
        try {
            app(\App\Repositories\SaleReturnRepository::class)->storeSaleReturn([
                'sale_id' => $saleA2->id,
                'customer_id' => $saleA2->customer_id,
                'warehouse_id' => $saleA2->warehouse_id,
            ]);
            $this->fail('Expected cross-store sale-return creation to be rejected.');
        } catch (\Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException) {
            $this->assertSame(
                4,
                SaleReturn::withoutGlobalScopes()->where('tenant_id', 'tenant-a')->count()
            );
            $this->assertSame($foreignStoreStockBefore, $foreignStoreStock());
        }

        $saleReturnCountBeforeNullStoreAttempt = SaleReturn::withoutGlobalScopes()
            ->where('tenant_id', 'tenant-a')
            ->count();
        try {
            app(\App\Repositories\SaleReturnRepository::class)->storeSaleReturn([
                'sale_id' => $nullStoreSale->id,
                'customer_id' => $saleA1->customer_id,
                'warehouse_id' => $nullStoreWarehouse->id,
            ]);
            $this->fail('Expected null-store sale-return creation to be rejected.');
        } catch (\Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException) {
            $this->assertSame(
                $saleReturnCountBeforeNullStoreAttempt,
                SaleReturn::withoutGlobalScopes()->where('tenant_id', 'tenant-a')->count()
            );
            $this->assertSame($nullStoreStockBefore, (float) $nullStoreStock->fresh()->quantity);
        }

        try {
            app(\App\Repositories\SaleReturnRepository::class)->updateSaleReturn([], $returnA2->id);
            $this->fail('Expected cross-store sale-return updates to be rejected.');
        } catch (\Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException) {
            $this->assertSame(20.0, (float) $returnA2->fresh()->grand_total);
            $this->assertSame($foreignStoreStockBefore, $foreignStoreStock());
        }

        try {
            app(\App\Repositories\SaleReturnRepository::class)->updateSaleReturn([], $nullStoreReturn->id);
            $this->fail('Expected null-store sale-return updates to be rejected.');
        } catch (\Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException) {
            $this->assertSame(50.0, (float) $nullStoreReturn->fresh()->grand_total);
        }

        $this->postJson('/api/lifecycle/sale_return/' . $returnA2->id . '/reverse', [
            'reason' => 'Unauthorized cross-store return reversal',
        ])->assertStatus(403);
        $this->postJson('/api/lifecycle/sale_return/' . $nullStoreReturn->id . '/reverse', [
            'reason' => 'Unauthorized null-store return reversal',
        ])->assertStatus(403);
        $this->assertSame($foreignStoreStockBefore, $foreignStoreStock());
        $this->assertSame($nullStoreStockBefore, (float) $nullStoreStock->fresh()->quantity);
        $this->assertSame(SaleReturn::UNPAID, (int) $nullStoreReturn->fresh()->payment_status);

        try {
            app(\App\Services\Lifecycle\Handlers\SaleLifecycleHandler::class)->authorize(
                'sale_return',
                $returnA2,
                \App\Services\Lifecycle\LifecycleAction::REVERSE,
                $storeScopedUser
            );
            $this->fail('Expected cross-store sale-return lifecycle actions to be rejected.');
        } catch (\Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException) {
            $this->assertTrue(true);
        }

        $this->assertSame(SaleReturn::UNPAID, (int) $returnA2->fresh()->payment_status);
        $this->assertSame(0.0, (float) $returnA2->fresh()->paid_amount);
        $this->assertSame(1, SaleReturn::withoutGlobalScopes()->whereKey($returnA1->id)->count());

        $unassignedUser = $this->makeUserWithPerms(
            'tenant-a',
            [
                'view_sale_return',
                'manage_sale_return',
                'manage_reports',
                'view_operational_reports',
                'view_stock_valuation_reports',
                'view_warehouse_valuation_reports',
            ]
        );
        $this->assertSame(
            [],
            \App\Services\Reporting\SalesReportQueryService::resolveAccessibleStoreIds($unassignedUser)
        );
        $localStoreStock = fn (): array => DB::table('manage_stocks')
            ->where('warehouse_id', $saleA1->warehouse_id)
            ->orderBy('product_id')
            ->get(['product_id', 'quantity'])
            ->map(fn ($row) => [(int) $row->product_id, (float) $row->quantity])
            ->all();
        $localStoreStockBefore = $localStoreStock();
        $returnCountBefore = SaleReturn::withoutGlobalScopes()->where('tenant_id', 'tenant-a')->count();
        Sanctum::actingAs($unassignedUser);
        $unassignedList = $this->getJson('/api/sales-return')->assertOk();
        $this->assertStringNotContainsString('SR-A1-LOCAL', $unassignedList->getContent());
        $unassignedRead = $this->getJson('/api/sales-return/' . $returnA1->id)->assertStatus(403);
        $this->assertStringNotContainsString('SR-A1-LOCAL', $unassignedRead->getContent());
        $unassignedTodayReport = $this->getJson('/api/today-sales-overall-report')->assertOk();
        $this->assertEquals(0.0, (float) $unassignedTodayReport->json('data.today_sales_total_amount'));
        $this->assertEquals(0.0, (float) $unassignedTodayReport->json('data.today_sales_payment_amount'));
        $this->assertEquals(0.0, (float) $unassignedTodayReport->json('data.today_sales_total_return_amount'));
        $this->assertSame([], $unassignedTodayReport->json('data.today_total_products_sold'));
        $this->assertSame([], $unassignedTodayReport->json('data.today_brand_report'));
        $this->getJson('/api/stock-valuation')
            ->assertOk()
            ->assertJsonPath('data.warehouses', []);
        $this->getJson('/api/product-stock-alerts')
            ->assertOk()
            ->assertJsonPath('0.data', []);
        $unassignedValuation = $this->getJson('/api/warehouse-inventory-valuation')
            ->assertOk();
        $this->assertSame([], $unassignedValuation->json('data.warehouses'));
        $this->getJson('/api/warehouse-inventory-valuation?warehouse_id=' . $this->whA1->id)
            ->assertStatus(403);
        $this->getJson('/api/sales-return/paid/' . $returnA1->id)->assertStatus(403);
        $this->postJson('/api/lifecycle/sale_return/' . $returnA1->id . '/reverse', [
            'reason' => 'Unauthorized return reversal without store assignment',
        ])->assertStatus(403);

        try {
            app(\App\Repositories\SaleReturnRepository::class)->storeSaleReturn([
                'sale_id' => $saleA1->id,
                'customer_id' => $saleA1->customer_id,
                'warehouse_id' => $saleA1->warehouse_id,
            ]);
            $this->fail('Expected sale-return creation to reject a user with no accessible stores.');
        } catch (\Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException) {
            $this->assertSame(
                $returnCountBefore,
                SaleReturn::withoutGlobalScopes()->where('tenant_id', 'tenant-a')->count()
            );
        }

        try {
            app(\App\Repositories\SaleReturnRepository::class)->updateSaleReturn([], $returnA1->id);
            $this->fail('Expected sale-return update to reject a user with no accessible stores.');
        } catch (\Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException) {
            $this->assertSame(10.0, (float) $returnA1->fresh()->grand_total);
        }

        $this->assertSame(SaleReturn::UNPAID, (int) $returnA1->fresh()->payment_status);
        $this->assertSame(0.0, (float) $returnA1->fresh()->paid_amount);
        $this->assertSame($localStoreStockBefore, $localStoreStock());
    }

    public function test_remediated_document_template_export_customer_and_rbac_isolation(): void
    {
        if (! Schema::hasTable('suppliers')) {
            Schema::create('suppliers', function (Blueprint $table) {
                $table->id();
                $table->string('tenant_id')->nullable();
                $table->string('name');
                $table->string('email')->nullable();
                $table->string('phone')->nullable();
                $table->string('country')->nullable();
                $table->string('city')->nullable();
                $table->text('address')->nullable();
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('purchases')) {
            Schema::create('purchases', function (Blueprint $table) {
                $table->id();
                $table->string('tenant_id')->nullable();
                $table->date('date')->nullable();
                $table->unsignedBigInteger('supplier_id')->nullable();
                $table->unsignedBigInteger('warehouse_id');
                $table->double('tax_rate')->default(0);
                $table->double('tax_amount')->default(0);
                $table->double('discount')->default(0);
                $table->double('shipping')->default(0);
                $table->double('grand_total')->default(0);
                $table->double('received_amount')->default(0);
                $table->double('paid_amount')->default(0);
                $table->integer('payment_type')->nullable();
                $table->integer('status')->default(1);
                $table->string('reference_code')->nullable();
                $table->string('lifecycle_state')->default('posted');
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('transfer_items')) {
            Schema::create('transfer_items', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('transfer_id');
                $table->unsignedBigInteger('product_id');
                $table->double('quantity')->default(0);
                $table->double('sub_total')->default(0);
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('expenses')) {
            Schema::create('expenses', function (Blueprint $table) {
                $table->id();
                $table->string('tenant_id')->nullable();
                $table->date('date')->nullable();
                $table->unsignedBigInteger('warehouse_id')->nullable();
                $table->unsignedBigInteger('expense_category_id')->nullable();
                $table->double('amount')->default(0);
                $table->string('reference_code')->nullable();
                $table->string('title')->nullable();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('lifecycle_state')->default('posted');
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('transfer_items')) {
            Schema::create('transfer_items', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('transfer_id');
                $table->unsignedBigInteger('product_id');
                $table->double('quantity')->default(0);
                $table->double('sub_total')->default(0);
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('expense_categories')) {
            Schema::create('expense_categories', function (Blueprint $table) {
                $table->id();
                $table->string('tenant_id')->nullable();
                $table->string('name');
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('transfers')) {
            Schema::create('transfers', function (Blueprint $table) {
                $table->id();
                $table->string('tenant_id')->nullable();
                $table->date('date')->nullable();
                $table->unsignedBigInteger('from_warehouse_id');
                $table->unsignedBigInteger('to_warehouse_id');
                $table->double('tax_rate')->default(0);
                $table->double('tax_amount')->default(0);
                $table->double('discount')->default(0);
                $table->double('shipping')->default(0);
                $table->double('grand_total')->default(0);
                $table->integer('status')->default(1);
                $table->string('reference_code')->nullable();
                $table->string('lifecycle_state')->default('posted');
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('transfer_items')) {
            Schema::create('transfer_items', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('transfer_id');
                $table->unsignedBigInteger('product_id');
                $table->double('quantity')->default(0);
                $table->double('sub_total')->default(0);
                $table->timestamps();
            });
        }

        Permission::firstOrCreate(['name' => 'manage_reports', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'view_sales_reports', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'export_custom_reports', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'manage_customers', 'guard_name' => 'web']);

        $storeUser = $this->makeUserWithPerms('tenant-a', [
            'manage_reports',
            'view_sales_reports',
            'export_custom_reports',
            'manage_customers',
        ]);
        UserStore::create([
            'user_id' => $storeUser->id,
            'store_id' => $this->storeA1->id,
        ]);

        Sanctum::actingAs($this->adminA);

        $customer = Customer::create([
            'tenant_id' => 'tenant-a',
            'name' => 'Multi-Store Customer',
            'email' => 'cust-c2@tenant-a.test',
            'phone' => '01700000001',
        ]);
        $supplier = Supplier::create([
            'tenant_id' => 'tenant-a',
            'name' => 'Multi-Store Supplier',
        ]);

        $brand = Brand::create(['tenant_id' => 'tenant-a', 'name' => 'Rem Brand']);
        $cat = ProductCategory::create(['tenant_id' => 'tenant-a', 'name' => 'Rem Cat']);
        $bu = BaseUnit::create(['tenant_id' => 'tenant-a', 'name' => 'Pc', 'is_default' => true]);
        $unit = Unit::create(['tenant_id' => 'tenant-a', 'name' => 'Pc', 'short_name' => 'pc', 'base_unit' => $bu->id]);
        $mp = MainProduct::create(['tenant_id' => 'tenant-a', 'name' => 'Rem Product', 'code' => 'REM-P1', 'product_unit' => $unit->id, 'product_type' => 1]);
        $product = Product::create([
            'tenant_id' => 'tenant-a',
            'name' => 'Rem Product',
            'code' => 'REM-P1',
            'main_product_id' => $mp->id,
            'product_category_id' => $cat->id,
            'brand_id' => $brand->id,
            'product_cost' => 10,
            'product_price' => 25,
            'product_unit' => (string) $unit->id,
            'sale_unit' => (string) $unit->id,
            'purchase_unit' => (string) $unit->id,
        ]);

        $saleA1 = Sale::create([
            'tenant_id' => 'tenant-a',
            'date' => now()->toDateString(),
            'customer_id' => $customer->id,
            'warehouse_id' => $this->whA1->id,
            'grand_total' => 120,
            'paid_amount' => 120,
            'payment_status' => Sale::PAID,
            'status' => Sale::COMPLETED,
            'reference_code' => 'SALE-REM-A1',
        ]);
        $saleA2 = Sale::create([
            'tenant_id' => 'tenant-a',
            'date' => now()->toDateString(),
            'customer_id' => $customer->id,
            'warehouse_id' => $this->whA2->id,
            'grand_total' => 980,
            'paid_amount' => 980,
            'payment_status' => Sale::PAID,
            'status' => Sale::COMPLETED,
            'reference_code' => 'SALE-REM-A2',
        ]);

        DB::table('sale_items')->insert([
            [
                'sale_id' => $saleA1->id,
                'product_id' => $product->id,
                'quantity' => 2,
                'sub_total' => 50,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'sale_id' => $saleA2->id,
                'product_id' => $product->id,
                'quantity' => 10,
                'sub_total' => 250,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $purchaseA1 = Purchase::create([
            'tenant_id' => 'tenant-a',
            'date' => now()->toDateString(),
            'supplier_id' => $supplier->id,
            'warehouse_id' => $this->whA1->id,
            'grand_total' => 200,
            'reference_code' => 'PO-REM-A1',
        ]);
        $purchaseA2 = Purchase::create([
            'tenant_id' => 'tenant-a',
            'date' => now()->toDateString(),
            'supplier_id' => $supplier->id,
            'warehouse_id' => $this->whA2->id,
            'grand_total' => 800,
            'reference_code' => 'PO-REM-A2',
        ]);

        $expCat = ExpenseCategory::create(['tenant_id' => 'tenant-a', 'name' => 'Utilities']);
        $expA1 = Expense::create([
            'tenant_id' => 'tenant-a',
            'date' => now()->toDateString(),
            'warehouse_id' => $this->whA1->id,
            'expense_category_id' => $expCat->id,
            'amount' => 45,
            'reference_code' => 'EXP-REM-A1',
            'title' => 'Store A1 Expense',
        ]);
        $expA2 = Expense::create([
            'tenant_id' => 'tenant-a',
            'date' => now()->toDateString(),
            'warehouse_id' => $this->whA2->id,
            'expense_category_id' => $expCat->id,
            'amount' => 555,
            'reference_code' => 'EXP-REM-A2',
            'title' => 'Store A2 Expense',
        ]);
        $expNull = Expense::create([
            'tenant_id' => 'tenant-a',
            'date' => now()->toDateString(),
            'warehouse_id' => null,
            'expense_category_id' => $expCat->id,
            'amount' => 300,
            'reference_code' => 'EXP-REM-NULL',
            'title' => 'Tenant Expense',
        ]);

        $crossTransfer = Transfer::create([
            'tenant_id' => 'tenant-a',
            'date' => now()->toDateString(),
            'from_warehouse_id' => $this->whA1->id,
            'to_warehouse_id' => $this->whA2->id,
            'grand_total' => 100,
            'reference_code' => 'TR-REM-CROSS',
        ]);

        // 1. DocumentDataService warehouse-store isolation & userCanAccessStore fail-closed
        $docService = app(\App\Services\Documents\DocumentDataService::class);
        $ownDoc = $docService->resolve('sale', $saleA1->id, null, $storeUser);
        $this->assertSame('SALE-REM-A1', $ownDoc['reference']);

        foreach ([
            ['sale', $saleA2->id],
            ['transfer', $crossTransfer->id],
            ['expense', $expNull->id],
        ] as [$docType, $docId]) {
            try {
                $docService->resolve($docType, $docId, null, $storeUser);
                $this->fail("Expected DocumentDataService to deny unauthorized {$docType} document.");
            } catch (AuthorizationException) {
                $this->assertTrue(true);
            }
        }

        // 2. UniversalReportController::listTemplates() & saveTemplate() store_shared isolation
        ReportTemplate::create([
            'tenant_id' => 'tenant-a',
            'store_id' => $this->storeA1->id,
            'user_id' => $this->adminA->id,
            'name' => 'Store A1 Shared Template',
            'module' => 'sales',
            'config_json' => ['columns' => ['reference_code']],
            'visibility' => 'store_shared',
        ]);
        ReportTemplate::create([
            'tenant_id' => 'tenant-a',
            'store_id' => $this->storeA2->id,
            'user_id' => $this->adminA->id,
            'name' => 'Store A2 Shared Template',
            'module' => 'sales',
            'config_json' => ['columns' => ['reference_code']],
            'visibility' => 'store_shared',
        ]);

        Sanctum::actingAs($storeUser);
        $templatesResp = $this->getJson('/api/reports/templates?module=sales')->assertOk();
        $this->assertStringContainsString('Store A1 Shared Template', $templatesResp->getContent());
        $this->assertStringNotContainsString('Store A2 Shared Template', $templatesResp->getContent());

        $this->postJson('/api/reports/templates', [
            'module' => 'sales',
            'name' => 'Forbidden A2 Template',
            'config_json' => ['columns' => ['id']],
            'visibility' => 'store_shared',
            'store_id' => $this->storeA2->id,
        ])->assertStatus(403);

        // 3. Excel Exports & getSellingProductReport warehouse-store scoping
        Auth::setUser($storeUser);
        $this->app->instance('request', Request::create('/api/sales-report-excel', 'GET'));
        $salesView = (new SalesWarehouseReportExport())->view();
        $exportedSaleRefs = $salesView->getData()['sales']->pluck('reference_code')->all();
        $this->assertContains('SALE-REM-A1', $exportedSaleRefs);
        $this->assertNotContains('SALE-REM-A2', $exportedSaleRefs);

        $this->app->instance('request', Request::create('/api/purchases-report-excel', 'GET'));
        $purchaseView = (new PurchasesWarehouseReportExport())->view();
        $exportedPurchaseRefs = $purchaseView->getData()['purchases']->pluck('reference_code')->all();
        $this->assertContains('PO-REM-A1', $exportedPurchaseRefs);
        $this->assertNotContains('PO-REM-A2', $exportedPurchaseRefs);

        $this->app->instance('request', Request::create('/api/expenses-report-excel', 'GET'));
        $expenseView = (new ExpenseWarehouseReportExport())->view();
        $exportedExpenseRefs = $expenseView->getData()['expenses']->pluck('reference_code')->all();
        $this->assertContains('EXP-REM-A1', $exportedExpenseRefs);
        $this->assertNotContains('EXP-REM-A2', $exportedExpenseRefs);
        $this->assertNotContains('EXP-REM-NULL', $exportedExpenseRefs);

        $this->app->instance('request', Request::create('/api/sales-report-excel?warehouse_id=' . $this->whA2->id, 'GET'));
        try {
            (new SalesWarehouseReportExport())->view();
            $this->fail('Expected SalesWarehouseReportExport to block unauthorized warehouse_id.');
        } catch (\Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException) {
            $this->assertTrue(true);
        }

        $topSelling = $this->getJson('/api/top-selling-product-report')->assertOk();
        $topSellingRows = collect($topSelling->json('data'));
        $remProductRow = $topSellingRows->firstWhere('code', 'REM-P1');
        $this->assertNotNull($remProductRow);
        $this->assertEquals(2.0, (float) $remProductRow['total_quantity']);

        $topExportView = (new TopSellingProductReportExport())->view();
        $topExportRows = collect($topExportView->getData()['topSellingProducts']);
        $remExportRow = $topExportRows->firstWhere('code', 'REM-P1');
        $this->assertNotNull($remExportRow);
        $this->assertEquals(2, (int) $remExportRow['total_quantity']);

        // 4. Customer report, best customers & info summary scoped strictly to authorized store sales
        $customerInfo = $this->getJson('/api/customer-info/' . $customer->id)->assertOk();
        $this->assertSame(1, (int) $customerInfo->json('data.totalSale'));
        $this->assertEquals(120.0, (float) $customerInfo->json('data.totalAmount'));

        $customerReport = $this->getJson('/api/customer-report')->assertOk();
        $customerRow = collect($customerReport->json('data.data'))->firstWhere('id', $customer->id);
        $this->assertNotNull($customerRow);
        $this->assertSame(1, (int) $customerRow['sales_count']);
        $this->assertEquals(120.0, (float) $customerRow['total_grand_amount']);

        $bestCustomers = $this->getJson('/api/best-customers-report')->assertOk();
        $bestRow = collect($bestCustomers->json('top_customers'))->firstWhere('id', $customer->id);
        $this->assertNotNull($bestRow);
        $this->assertEquals(120.0, (float) $bestRow['grand_total']);
        $this->assertSame(1, (int) $bestRow['sales_count']);

        // 5. Unauthenticated FormRequest guards & User::hasAnyPermission active-role fallback
        Auth::forgetGuards();
        $this->assertFalse((new CreateUserRequest())->authorize());
        $this->assertFalse((new UpdateUserRequest())->authorize());

        $deactivatedRole = Role::create([
            'name' => 'Archived Cashier',
            'guard_name' => 'web',
            'tenant_id' => 'tenant-a',
            'is_active' => 0,
        ]);
        $permOnlyInArchived = Permission::firstOrCreate(['name' => 'manage_units', 'guard_name' => 'web']);
        $deactivatedRole->givePermissionTo($permOnlyInArchived);
        $storeUser->assignRole($deactivatedRole);
        $this->assertFalse($storeUser->fresh()->hasAnyPermission(['manage_units']));
    }
}
