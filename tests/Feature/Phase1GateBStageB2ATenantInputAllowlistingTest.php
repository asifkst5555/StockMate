<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckPlanFeature;
use App\Http\Middleware\CheckSubscription;
use App\Http\Middleware\EnsureSubscriptionAccountOwner;
use App\Models\Adjustment;
use App\Models\AdjustmentItem;
use App\Models\BaseUnit;
use App\Models\Brand;
use App\Models\Customer;
use App\Models\ExpenseCategory;
use App\Models\Hold;
use App\Models\LifecycleAuditLog;
use App\Models\MailTemplate;
use App\Models\ManageStock;
use App\Models\PaymentMethod;
use App\Models\POSRegister;
use App\Models\PosRegisterShift;
use App\Models\PosRegisterTerminal;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Purchase;
use App\Models\PurchaseReturn;
use App\Models\Quotation;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\SalesPayment;
use App\Models\Setting;
use App\Models\SmsSetting;
use App\Models\SmsTemplate;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\Taxes;
use App\Models\Transfer;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\CashDrawer\CashDrawerShiftService;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Tests\TestCase;

class Phase1GateBStageB2ATenantInputAllowlistingTest extends TestCase
{
    private string $tenantA = 'b2a_tenant_a';
    private string $tenantB = 'b2a_tenant_b';
    private Role $adminRole;
    private User $adminA;
    private User $adminB;
    private Store $storeA;
    private Warehouse $warehouseA;
    private Warehouse $warehouseA2;
    private Warehouse $warehouseB;
    private Customer $customerA;
    private Supplier $supplierA;
    private BaseUnit $baseUnitA;
    private Unit $unitA;
    private Product $productA;
    private PaymentMethod $cashMethodA;
    private PosRegisterTerminal $terminalA;
    private PosRegisterTerminal $terminalB;

    protected function setUp(): void
    {
        parent::setUp();

        if (
            DB::connection()->getDriverName() !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:'
        ) {
            $this->fail('Gate B Stage B2A tests must run strictly against isolated SQLite :memory:.');
        }

        $this->withoutMiddleware([
            CheckSubscription::class,
            CheckPlanFeature::class,
            EnsureSubscriptionAccountOwner::class,
        ]);

        $this->buildSqliteSchema();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->seedFixtures();
    }

    private function buildSqliteSchema(): void
    {
        Schema::dropAllTables();

        Schema::create('tenants', function (Blueprint $t) {
            $t->string('id')->primary();
            $t->string('store_id')->nullable();
            $t->text('data')->nullable();
            $t->timestamps();
        });
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->unsignedBigInteger('owner_user_id')->nullable();
            $t->string('first_name')->nullable();
            $t->string('last_name')->nullable();
            $t->string('email')->unique();
            $t->string('password');
            $t->string('language')->default('en');
            $t->integer('status')->default(1);
            $t->boolean('is_active')->default(true);
            $t->timestamp('email_verified_at')->nullable();
            $t->timestamps();
        });
        Schema::create('stores', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('display_name')->nullable();
            $t->string('tenant_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->integer('status')->default(1);
            $t->string('email')->nullable();
            $t->string('phone')->nullable();
            $t->string('city')->nullable();
            $t->string('country')->nullable();
            $t->timestamps();
        });
        Schema::create('user_stores', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('store_id');
            $t->timestamps();
        });
        Schema::create('roles', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('display_name')->nullable();
            $t->string('guard_name')->default('web');
            $t->string('tenant_id')->nullable();
            $t->unsignedBigInteger('owner_user_id')->nullable();
            $t->timestamps();
        });
        Schema::create('permissions', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('display_name')->nullable();
            $t->string('guard_name')->default('web');
            $t->timestamps();
        });
        Schema::create('model_has_roles', function (Blueprint $t) {
            $t->unsignedBigInteger('role_id');
            $t->string('model_type');
            $t->unsignedBigInteger('model_id');
        });
        Schema::create('model_has_permissions', function (Blueprint $t) {
            $t->unsignedBigInteger('permission_id');
            $t->string('model_type');
            $t->unsignedBigInteger('model_id');
        });
        Schema::create('role_has_permissions', function (Blueprint $t) {
            $t->unsignedBigInteger('permission_id');
            $t->unsignedBigInteger('role_id');
        });
        Schema::create('settings', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->string('key');
            $t->text('value')->nullable();
            $t->timestamps();
        });
        Schema::create('sadmin_settings', function (Blueprint $t) {
            $t->id();
            $t->string('key');
            $t->text('value')->nullable();
            $t->timestamps();
        });
        Schema::create('sms_settings', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->string('key');
            $t->text('value')->nullable();
            $t->timestamps();
        });
        Schema::create('mail_templates', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->string('template_name');
            $t->text('content')->nullable();
            $t->integer('type')->default(1);
            $t->boolean('status')->default(true);
            $t->timestamps();
        });
        Schema::create('sms_templates', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->string('template_name');
            $t->text('content')->nullable();
            $t->integer('type')->default(1);
            $t->boolean('status')->default(true);
            $t->timestamps();
        });
        Schema::create('brands', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->string('name');
            $t->text('description')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamp('archived_at')->nullable();
            $t->unsignedBigInteger('archived_by')->nullable();
            $t->string('archive_reason', 500)->nullable();
            $t->timestamps();
        });
        Schema::create('product_categories', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->string('name');
            $t->boolean('is_active')->default(true);
            $t->timestamp('archived_at')->nullable();
            $t->unsignedBigInteger('archived_by')->nullable();
            $t->string('archive_reason', 500)->nullable();
            $t->timestamps();
        });
        Schema::create('base_units', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->string('name');
            $t->boolean('is_default')->default(false);
            $t->boolean('is_active')->default(true);
            $t->timestamp('archived_at')->nullable();
            $t->unsignedBigInteger('archived_by')->nullable();
            $t->string('archive_reason', 500)->nullable();
            $t->timestamps();
        });
        Schema::create('units', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->string('name');
            $t->string('short_name')->nullable();
            $t->unsignedBigInteger('base_unit')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamp('archived_at')->nullable();
            $t->unsignedBigInteger('archived_by')->nullable();
            $t->string('archive_reason', 500)->nullable();
            $t->timestamps();
        });
        Schema::create('expense_categories', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->string('name');
            $t->text('description')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamp('archived_at')->nullable();
            $t->unsignedBigInteger('archived_by')->nullable();
            $t->string('archive_reason', 500)->nullable();
            $t->timestamps();
        });
        Schema::create('payment_methods', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->string('name');
            $t->boolean('status')->default(true);
            $t->string('drawer_impact_type', 20)->nullable();
            $t->boolean('is_system_default')->default(false);
            $t->timestamps();
        });
        Schema::create('taxes', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->string('name');
            $t->string('number');
            $t->boolean('status')->default(false);
            $t->timestamps();
        });
        Schema::create('warehouses', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->unsignedBigInteger('store_id')->nullable();
            $t->string('name');
            $t->string('phone')->nullable();
            $t->string('country')->nullable();
            $t->string('city')->nullable();
            $t->string('email')->nullable();
            $t->boolean('status')->default(true);
            $t->boolean('pos_enabled')->default(true);
            $t->timestamps();
        });
        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->string('name');
            $t->string('email')->nullable();
            $t->string('phone')->nullable();
            $t->string('country')->nullable();
            $t->string('city')->nullable();
            $t->string('address')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('suppliers', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->string('name');
            $t->string('email')->nullable();
            $t->string('phone')->nullable();
            $t->string('country')->nullable();
            $t->string('city')->nullable();
            $t->string('address')->nullable();
            $t->boolean('is_active')->default(true);
            $t->boolean('is_default')->default(false);
            $t->decimal('opening_balance', 15, 2)->default(0);
            $t->string('opening_balance_type', 16)->default('payable');
            $t->date('opening_balance_date')->nullable();
            $t->text('opening_balance_notes')->nullable();
            $t->unsignedBigInteger('opening_balance_updated_by')->nullable();
            $t->timestamps();
        });
        Schema::create('main_products', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->string('name');
            $t->string('code')->nullable();
            $t->integer('product_type')->default(1);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('products', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->unsignedBigInteger('main_product_id')->nullable();
            $t->unsignedBigInteger('product_category_id')->nullable();
            $t->unsignedBigInteger('brand_id')->nullable();
            $t->string('name');
            $t->string('code')->nullable();
            $t->decimal('product_cost', 15, 2)->default(0);
            $t->decimal('product_price', 15, 2)->default(0);
            $t->unsignedBigInteger('product_unit')->nullable();
            $t->unsignedBigInteger('purchase_unit')->nullable();
            $t->unsignedBigInteger('sale_unit')->nullable();
            $t->string('quantity_limit')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('manage_stocks', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->unsignedBigInteger('warehouse_id');
            $t->unsignedBigInteger('product_id');
            $t->decimal('quantity', 15, 2)->default(0);
            $t->decimal('alert', 15, 2)->default(0);
            $t->timestamps();
        });
        Schema::create('stock_movements', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->unsignedBigInteger('warehouse_id');
            $t->unsignedBigInteger('product_id');
            $t->string('type')->nullable();
            $t->decimal('quantity_change', 15, 4)->default(0);
            $t->decimal('quantity_before', 15, 4)->default(0);
            $t->decimal('quantity_after', 15, 4)->default(0);
            $t->decimal('unit_cost', 15, 4)->nullable();
            $t->string('reference_type')->nullable();
            $t->unsignedBigInteger('reference_id')->nullable();
            $t->string('note')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->timestamps();
        });
        Schema::create('inventory_cost_layers', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->unsignedBigInteger('warehouse_id');
            $t->unsignedBigInteger('product_id');
            $t->string('source_type')->nullable();
            $t->unsignedBigInteger('source_id')->nullable();
            $t->unsignedBigInteger('source_item_id')->nullable();
            $t->decimal('unit_cost', 15, 6)->default(0);
            $t->decimal('quantity_initial', 15, 6)->default(0);
            $t->decimal('quantity_remaining', 15, 6)->default(0);
            $t->timestamp('received_at')->nullable();
            $t->string('status', 30)->nullable();
            $t->timestamp('reversed_at')->nullable();
            $t->timestamps();
        });
        Schema::create('sales', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->date('date');
            $t->unsignedBigInteger('customer_id');
            $t->unsignedBigInteger('warehouse_id');
            $t->decimal('tax_rate', 15, 2)->default(0);
            $t->decimal('tax_amount', 15, 2)->default(0);
            $t->decimal('discount', 15, 2)->default(0);
            $t->integer('discount_type')->default(2);
            $t->decimal('discount_value', 15, 2)->default(0);
            $t->decimal('shipping', 15, 2)->default(0);
            $t->decimal('grand_total', 15, 2)->default(0);
            $t->decimal('received_amount', 15, 2)->default(0);
            $t->decimal('paid_amount', 15, 2)->nullable();
            $t->unsignedBigInteger('payment_type')->nullable();
            $t->text('note')->nullable();
            $t->string('reference_code')->nullable();
            $t->integer('status')->default(1);
            $t->integer('payment_status')->default(2);
            $t->integer('is_return')->default(0);
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('lifecycle_state', 32)->default('posted');
            $t->timestamp('voided_at')->nullable();
            $t->timestamp('reversed_at')->nullable();
            $t->unsignedBigInteger('voided_by')->nullable();
            $t->unsignedBigInteger('reversed_by')->nullable();
            $t->string('lifecycle_reason', 500)->nullable();
            $t->unsignedBigInteger('reverses_id')->nullable();
            $t->timestamps();
        });
        Schema::create('sale_items', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('sale_id');
            $t->unsignedBigInteger('product_id');
            $t->string('price_type')->nullable();
            $t->decimal('product_price', 15, 2)->default(0);
            $t->decimal('product_cost', 15, 2)->nullable();
            $t->decimal('net_unit_price', 15, 2)->default(0);
            $t->integer('tax_type')->default(1);
            $t->decimal('tax_value', 15, 2)->default(0);
            $t->decimal('tax_amount', 15, 2)->default(0);
            $t->integer('discount_type')->default(2);
            $t->decimal('discount_value', 15, 2)->default(0);
            $t->decimal('discount_amount', 15, 2)->default(0);
            $t->unsignedBigInteger('sale_unit')->nullable();
            $t->decimal('quantity', 15, 2)->default(1);
            $t->decimal('sub_total', 15, 2)->default(0);
            $t->timestamps();
        });
        Schema::create('sales_payments', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('sale_id');
            $t->string('reference')->nullable();
            $t->string('payment_date')->nullable();
            $t->unsignedBigInteger('payment_type')->nullable();
            $t->decimal('amount', 15, 2)->default(0);
            $t->decimal('received_amount', 15, 2)->nullable();
            $t->decimal('tendered_amount', 15, 2)->nullable();
            $t->decimal('change_amount', 15, 2)->nullable();
            $t->string('entry_type', 32)->default('payment');
            $t->string('lifecycle_state', 32)->default('posted');
            $t->unsignedBigInteger('shift_id')->nullable();
            $t->timestamps();
        });
        Schema::create('sales_return', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->unsignedBigInteger('sale_id')->nullable();
            $t->date('date');
            $t->unsignedBigInteger('customer_id');
            $t->unsignedBigInteger('warehouse_id');
            $t->decimal('tax_rate', 15, 2)->default(0);
            $t->decimal('tax_amount', 15, 2)->default(0);
            $t->decimal('discount', 15, 2)->default(0);
            $t->decimal('shipping', 15, 2)->default(0);
            $t->decimal('grand_total', 15, 2)->default(0);
            $t->decimal('paid_amount', 15, 2)->nullable();
            $t->unsignedBigInteger('payment_type')->nullable();
            $t->unsignedBigInteger('refund_payment_method_id')->nullable();
            $t->integer('payment_status')->nullable();
            $t->integer('status')->default(1);
            $t->text('note')->nullable();
            $t->string('reference_code')->nullable();
            $t->unsignedBigInteger('shift_id')->nullable();
            $t->string('lifecycle_state', 32)->default('posted');
            $t->timestamps();
        });
        Schema::create('sale_return_items', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('sale_return_id');
            $t->unsignedBigInteger('product_id');
            $t->decimal('product_price', 15, 2)->default(0);
            $t->decimal('product_cost', 15, 2)->nullable();
            $t->decimal('net_unit_price', 15, 2)->default(0);
            $t->integer('tax_type')->default(1);
            $t->decimal('tax_value', 15, 2)->default(0);
            $t->decimal('tax_amount', 15, 2)->default(0);
            $t->integer('discount_type')->default(2);
            $t->decimal('discount_value', 15, 2)->default(0);
            $t->decimal('discount_amount', 15, 2)->default(0);
            $t->unsignedBigInteger('sale_unit')->nullable();
            $t->decimal('quantity', 15, 2)->default(0);
            $t->decimal('sold_quantity', 15, 2)->default(0);
            $t->decimal('sub_total', 15, 2)->default(0);
            $t->timestamps();
        });
        Schema::create('purchases', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->date('date');
            $t->unsignedBigInteger('supplier_id');
            $t->unsignedBigInteger('warehouse_id');
            $t->decimal('tax_rate', 15, 2)->default(0);
            $t->decimal('tax_amount', 15, 2)->default(0);
            $t->decimal('discount', 15, 2)->default(0);
            $t->decimal('shipping', 15, 2)->default(0);
            $t->decimal('grand_total', 15, 2)->default(0);
            $t->decimal('received_amount', 15, 2)->nullable();
            $t->decimal('paid_amount', 15, 2)->nullable();
            $t->decimal('partial_amount', 15, 2)->nullable();
            $t->unsignedBigInteger('payment_type')->nullable();
            $t->integer('payment_status')->nullable();
            $t->integer('status')->default(1);
            $t->integer('is_return')->default(0);
            $t->text('notes')->nullable();
            $t->string('reference_code')->nullable();
            $t->string('lifecycle_state', 32)->default('posted');
            $t->timestamps();
        });
        Schema::create('purchase_items', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('purchase_id');
            $t->unsignedBigInteger('product_id');
            $t->decimal('product_cost', 15, 2)->default(0);
            $t->decimal('net_unit_cost', 15, 2)->default(0);
            $t->integer('tax_type')->default(1);
            $t->decimal('tax_value', 15, 2)->default(0);
            $t->decimal('tax_amount', 15, 2)->default(0);
            $t->integer('discount_type')->default(2);
            $t->decimal('discount_value', 15, 2)->default(0);
            $t->decimal('discount_amount', 15, 2)->default(0);
            $t->unsignedBigInteger('purchase_unit')->nullable();
            $t->decimal('quantity', 15, 2)->default(1);
            $t->decimal('sub_total', 15, 2)->default(0);
            $t->timestamps();
        });
        Schema::create('purchases_return', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->unsignedBigInteger('purchase_id')->nullable();
            $t->date('date');
            $t->unsignedBigInteger('supplier_id');
            $t->unsignedBigInteger('warehouse_id');
            $t->decimal('tax_rate', 15, 2)->default(0);
            $t->decimal('tax_amount', 15, 2)->default(0);
            $t->decimal('discount', 15, 2)->default(0);
            $t->decimal('shipping', 15, 2)->default(0);
            $t->decimal('grand_total', 15, 2)->default(0);
            $t->decimal('received_amount', 15, 2)->nullable();
            $t->decimal('paid_amount', 15, 2)->nullable();
            $t->unsignedBigInteger('payment_type')->nullable();
            $t->integer('payment_status')->nullable();
            $t->integer('status')->default(1);
            $t->text('notes')->nullable();
            $t->string('reference_code')->nullable();
            $t->string('lifecycle_state', 32)->default('posted');
            $t->timestamps();
        });
        Schema::create('purchases_return_items', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('purchase_return_id');
            $t->unsignedBigInteger('product_id');
            $t->decimal('product_cost', 15, 2)->default(0);
            $t->decimal('net_unit_cost', 15, 2)->default(0);
            $t->integer('tax_type')->default(1);
            $t->decimal('tax_value', 15, 2)->default(0);
            $t->decimal('tax_amount', 15, 2)->default(0);
            $t->integer('discount_type')->default(2);
            $t->decimal('discount_value', 15, 2)->default(0);
            $t->decimal('discount_amount', 15, 2)->default(0);
            $t->unsignedBigInteger('purchase_unit')->nullable();
            $t->decimal('quantity', 15, 2)->default(1);
            $t->decimal('sub_total', 15, 2)->default(0);
            $t->timestamps();
        });
        Schema::create('purchase_payments', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->unsignedBigInteger('supplier_id');
            $t->unsignedBigInteger('purchase_return_id')->nullable();
            $t->string('entry_type', 24)->default('payment');
            $t->unsignedBigInteger('reverses_payment_id')->nullable();
            $t->string('status', 24)->default('posted');
            $t->date('payment_date');
            $t->unsignedBigInteger('payment_type')->nullable();
            $t->decimal('amount', 15, 2)->default(0);
            $t->string('reference')->nullable();
            $t->text('notes')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
        });
        Schema::create('purchase_payment_allocations', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->unsignedBigInteger('supplier_id');
            $t->string('allocation_type', 32)->default('payment');
            $t->string('target_type', 32)->default('purchase');
            $t->unsignedBigInteger('purchase_id')->nullable();
            $t->unsignedBigInteger('payment_id')->nullable();
            $t->unsignedBigInteger('purchase_return_id')->nullable();
            $t->unsignedBigInteger('reverses_allocation_id')->nullable();
            $t->string('status', 32)->default('posted');
            $t->decimal('amount', 15, 2)->default(0);
            $t->text('notes')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
        });
        Schema::create('quotations', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->date('date');
            $t->unsignedBigInteger('customer_id');
            $t->unsignedBigInteger('warehouse_id');
            $t->decimal('tax_rate', 15, 2)->default(0);
            $t->decimal('tax_amount', 15, 2)->default(0);
            $t->decimal('discount', 15, 2)->default(0);
            $t->decimal('shipping', 15, 2)->default(0);
            $t->decimal('grand_total', 15, 2)->default(0);
            $t->decimal('received_amount', 15, 2)->default(0);
            $t->decimal('paid_amount', 15, 2)->default(0);
            $t->text('note')->nullable();
            $t->string('reference_code')->nullable();
            $t->integer('status')->default(1);
            $t->boolean('is_sale_created')->default(false);
            $t->timestamps();
        });
        Schema::create('quotation_items', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('quotation_id');
            $t->unsignedBigInteger('product_id');
            $t->decimal('product_price', 15, 2)->default(0);
            $t->decimal('net_unit_price', 15, 2)->default(0);
            $t->integer('tax_type')->default(1);
            $t->decimal('tax_value', 15, 2)->default(0);
            $t->decimal('tax_amount', 15, 2)->default(0);
            $t->integer('discount_type')->default(2);
            $t->decimal('discount_value', 15, 2)->default(0);
            $t->decimal('discount_amount', 15, 2)->default(0);
            $t->unsignedBigInteger('sale_unit')->nullable();
            $t->decimal('quantity', 15, 2)->default(1);
            $t->decimal('sub_total', 15, 2)->default(0);
            $t->timestamps();
        });
        Schema::create('holds', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->string('reference_code');
            $t->date('date');
            $t->unsignedBigInteger('customer_id');
            $t->unsignedBigInteger('warehouse_id');
            $t->decimal('tax_rate', 15, 2)->default(0);
            $t->decimal('tax_amount', 15, 2)->default(0);
            $t->decimal('discount', 15, 2)->default(0);
            $t->integer('discount_type')->default(2);
            $t->decimal('discount_value', 15, 2)->default(0);
            $t->decimal('shipping', 15, 2)->default(0);
            $t->decimal('grand_total', 15, 2)->default(0);
            $t->decimal('received_amount', 15, 2)->default(0);
            $t->decimal('paid_amount', 15, 2)->default(0);
            $t->integer('payment_status')->nullable();
            $t->text('note')->nullable();
            $t->integer('status')->default(1);
            $t->timestamps();
        });
        Schema::create('hold_items', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('hold_id');
            $t->unsignedBigInteger('product_id');
            $t->unsignedBigInteger('warehouse_id')->nullable();
            $t->decimal('product_price', 15, 2)->default(0);
            $t->decimal('net_unit_price', 15, 2)->default(0);
            $t->integer('tax_type')->default(1);
            $t->decimal('tax_value', 15, 2)->default(0);
            $t->decimal('tax_amount', 15, 2)->default(0);
            $t->integer('discount_type')->default(2);
            $t->decimal('discount_value', 15, 2)->default(0);
            $t->decimal('discount_amount', 15, 2)->default(0);
            $t->unsignedBigInteger('sale_unit')->nullable();
            $t->decimal('quantity', 15, 2)->default(1);
            $t->decimal('sub_total', 15, 2)->default(0);
            $t->timestamps();
        });
        Schema::create('adjustments', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->string('reference_code')->nullable();
            $t->date('date');
            $t->unsignedBigInteger('warehouse_id');
            $t->integer('total_products')->default(0);
            $t->string('lifecycle_state', 32)->default('posted');
            $t->timestamps();
        });
        Schema::create('adjustment_items', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('adjustment_id');
            $t->unsignedBigInteger('product_id');
            $t->decimal('quantity', 15, 2)->default(0);
            $t->integer('method_type')->default(1);
            $t->timestamps();
        });
        Schema::create('transfers', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->string('reference_code')->nullable();
            $t->date('date');
            $t->unsignedBigInteger('from_warehouse_id');
            $t->unsignedBigInteger('to_warehouse_id');
            $t->decimal('tax_rate', 15, 2)->default(0);
            $t->decimal('tax_amount', 15, 2)->default(0);
            $t->decimal('discount', 15, 2)->default(0);
            $t->decimal('shipping', 15, 2)->default(0);
            $t->decimal('grand_total', 15, 2)->default(0);
            $t->text('note')->nullable();
            $t->integer('status')->default(1);
            $t->string('lifecycle_state', 32)->default('posted');
            $t->timestamps();
        });
        Schema::create('transfer_items', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('transfer_id');
            $t->unsignedBigInteger('product_id');
            $t->decimal('product_price', 15, 2)->default(0);
            $t->decimal('net_unit_price', 15, 2)->default(0);
            $t->integer('tax_type')->default(1);
            $t->decimal('tax_value', 15, 2)->default(0);
            $t->decimal('tax_amount', 15, 2)->default(0);
            $t->integer('discount_type')->default(2);
            $t->decimal('discount_value', 15, 2)->default(0);
            $t->decimal('discount_amount', 15, 2)->default(0);
            $t->unsignedBigInteger('purchase_unit')->nullable();
            $t->decimal('quantity', 15, 2)->default(1);
            $t->decimal('sub_total', 15, 2)->default(0);
            $t->timestamps();
        });
        Schema::create('pos_register_terminals', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id');
            $t->string('name', 100);
            $t->string('code', 32);
            $t->unsignedBigInteger('warehouse_id')->nullable();
            $t->boolean('is_active')->default(true);
            $t->boolean('is_default')->default(false);
            $t->timestamps();
            $t->unique(['tenant_id', 'code'], 'prt_tenant_code_unique');
        });
        Schema::create('pos_register', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->unsignedBigInteger('user_id');
            $t->decimal('cash_in_hand', 15, 2)->default(0);
            $t->timestamp('closed_at')->nullable();
            $t->decimal('cash_in_hand_while_closing', 15, 2)->nullable();
            $t->decimal('cash_sales', 15, 2)->default(0);
            $t->decimal('refunded_cash', 15, 2)->default(0);
            $t->decimal('cash_in', 15, 2)->default(0);
            $t->decimal('cash_out', 15, 2)->default(0);
            $t->decimal('expected_closing_cash', 15, 2)->default(0);
            $t->decimal('cash_variance', 15, 2)->default(0);
            $t->decimal('bank_transfer', 15, 2)->default(0);
            $t->decimal('cheque', 15, 2)->default(0);
            $t->decimal('other', 15, 2)->default(0);
            $t->decimal('total_sale', 15, 2)->default(0);
            $t->decimal('total_return', 15, 2)->default(0);
            $t->decimal('total_amount', 15, 2)->default(0);
            $t->text('notes')->nullable();
            $t->unsignedBigInteger('shift_id')->nullable();
            $t->unsignedBigInteger('terminal_id')->nullable();
            $t->string('active_user_lock')->nullable();
            $t->timestamps();
            $t->unique('active_user_lock', 'pr_active_user_lock_unique');
        });
        Schema::create('lifecycle_audit_logs', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->unsignedBigInteger('store_id')->nullable();
            $t->unsignedBigInteger('actor_user_id')->nullable();
            $t->string('actor_name', 191)->nullable();
            $t->string('actor_role', 100)->nullable();
            $t->string('entity_type', 64);
            $t->string('entity_id', 64);
            $t->string('entity_reference', 191)->nullable();
            $t->string('action', 40);
            $t->string('reason', 500)->nullable();
            $t->json('before_values')->nullable();
            $t->json('after_values')->nullable();
            $t->json('related_transaction_ids')->nullable();
            $t->unsignedBigInteger('approval_request_id')->nullable();
            $t->unsignedBigInteger('approved_by_user_id')->nullable();
            $t->string('approved_by_role', 100)->nullable();
            $t->string('correlation_id', 64)->nullable();
            $t->string('ip_address', 45)->nullable();
            $t->string('user_agent', 500)->nullable();
            $t->timestamp('created_at')->nullable();
        });
        Schema::create('media', function (Blueprint $t) {
            $t->id();
            $t->morphs('model');
            $t->uuid('uuid')->nullable()->unique();
            $t->string('collection_name');
            $t->string('name');
            $t->string('file_name');
            $t->string('mime_type')->nullable();
            $t->string('disk');
            $t->string('conversions_disk')->nullable();
            $t->unsignedBigInteger('size');
            $t->json('manipulations');
            $t->json('custom_properties');
            $t->json('generated_conversions');
            $t->json('responsive_images');
            $t->unsignedInteger('order_column')->nullable();
            $t->timestamps();
        });
    }

    private function seedFixtures(): void
    {
        $suffix = Str::lower(Str::random(6));

        DB::table('tenants')->insert([
            ['id' => $this->tenantA, 'store_id' => '1', 'data' => '{}', 'created_at' => now(), 'updated_at' => now()],
            ['id' => $this->tenantB, 'store_id' => '2', 'data' => '{}', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $adminRole = Role::withoutGlobalScopes()->create([
            'name' => Role::ADMIN,
            'display_name' => 'Admin',
            'guard_name' => 'web',
        ]);
        $this->adminRole = $adminRole;

        $permNames = [
            'create_brands', 'edit_brands', 'view_brands', 'manage_brands',
            'create_product_categories', 'edit_product_categories', 'view_product_categories', 'manage_product_categories',
            'create_units', 'edit_units', 'view_units', 'manage_units',
            'create_expense_categories', 'edit_expense_categories', 'view_expense_categories', 'manage_expense_categories',
            'manage_setting',
            'create_sale', 'edit_sale', 'view_sale', 'manage_sale',
            'create_sale_return', 'edit_sale_return', 'view_sale_return', 'manage_sale_return',
            'create_purchase', 'edit_purchase', 'view_purchase', 'manage_purchase',
            'create_purchase_return', 'edit_purchase_return', 'view_purchase_return', 'manage_purchase_return',
            'create_quotations', 'edit_quotations', 'view_quotations', 'manage_quotations',
            'create_adjustments', 'edit_adjustments', 'view_adjustments', 'manage_adjustments',
            'create_transfers', 'edit_transfers', 'view_transfers', 'manage_transfers',
            'view_pos_screen', 'manage_pos_screen',
            'view_all_pos_shifts', 'approve_shift_reconciliation', 'record_cash_drawer_in_out', 'open_cash_drawer_manual',
            'view_sales_reports', 'manage_reports',
            'edit_email_templates', 'manage_email_templates',
            'edit_sms_templates', 'manage_sms_templates',
            'edit_sms_apis', 'manage_sms_apis',
        ];
        foreach ($permNames as $permName) {
            $perm = Permission::create([
                'name' => $permName,
                'display_name' => $permName,
                'guard_name' => 'web',
            ]);
            $adminRole->givePermissionTo($perm);
        }

        $this->adminA = User::withoutGlobalScopes()->create([
            'first_name' => 'Admin',
            'last_name' => 'A',
            'email' => "b2a.a.{$suffix}@test.local",
            'password' => Hash::make('secret123'),
            'tenant_id' => $this->tenantA,
            'status' => 1,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
        $this->adminA->assignRole($adminRole);

        $this->adminB = User::withoutGlobalScopes()->create([
            'first_name' => 'Admin',
            'last_name' => 'B',
            'email' => "b2a.b.{$suffix}@test.local",
            'password' => Hash::make('secret123'),
            'tenant_id' => $this->tenantB,
            'status' => 1,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
        $this->adminB->assignRole($adminRole);

        $this->storeA = Store::create([
            'name' => 'Store A',
            'tenant_id' => $this->tenantA,
            'user_id' => $this->adminA->id,
            'status' => 1,
        ]);
        $storeB = Store::create([
            'name' => 'Store B',
            'tenant_id' => $this->tenantB,
            'user_id' => $this->adminB->id,
            'status' => 1,
        ]);
        DB::table('user_stores')->insert([
            ['user_id' => $this->adminA->id, 'store_id' => $this->storeA->id, 'created_at' => now(), 'updated_at' => now()],
            ['user_id' => $this->adminB->id, 'store_id' => $storeB->id, 'created_at' => now(), 'updated_at' => now()],
        ]);

        Setting::withoutGlobalScopes()->insert([
            ['tenant_id' => $this->tenantA, 'key' => 'sale_code', 'value' => 'SA'],
            ['tenant_id' => $this->tenantA, 'key' => 'sale_return_code', 'value' => 'SR'],
            ['tenant_id' => $this->tenantA, 'key' => 'purchase_code', 'value' => 'PU'],
            ['tenant_id' => $this->tenantA, 'key' => 'purchase_return_code', 'value' => 'PR'],
            ['tenant_id' => $this->tenantA, 'key' => 'enable_product_barcode_generation', 'value' => '0'],
            ['tenant_id' => $this->tenantA, 'key' => 'store_name', 'value' => 'Store A'],
        ]);

        $this->warehouseA = Warehouse::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA,
            'store_id' => $this->storeA->id,
            'name' => 'Main Warehouse A',
            'phone' => '111',
            'country' => 'US',
            'city' => 'NY',
            'email' => 'wh@a.local',
            'status' => true,
            'pos_enabled' => true,
        ]);
        $this->warehouseA2 = Warehouse::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA,
            'store_id' => $this->storeA->id,
            'name' => 'Secondary Warehouse A',
            'phone' => '112',
            'country' => 'US',
            'city' => 'NJ',
            'email' => 'wh2@a.local',
            'status' => true,
            'pos_enabled' => true,
        ]);
        $this->warehouseB = Warehouse::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantB,
            'store_id' => $storeB->id,
            'name' => 'Foreign Warehouse B',
            'phone' => '222',
            'country' => 'US',
            'city' => 'LA',
            'email' => 'wh@b.local',
            'status' => true,
            'pos_enabled' => true,
        ]);

        $this->terminalA = PosRegisterTerminal::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA,
            'name' => 'Main Terminal A',
            'code' => 'REG-A1',
            'warehouse_id' => $this->warehouseA->id,
            'is_active' => true,
            'is_default' => true,
        ]);
        $this->terminalB = PosRegisterTerminal::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantB,
            'name' => 'Foreign Terminal B',
            'code' => 'REG-B1',
            'warehouse_id' => $this->warehouseB->id,
            'is_active' => true,
            'is_default' => true,
        ]);

        $this->customerA = Customer::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA,
            'name' => 'Walk-in A',
            'email' => 'cust@a.local',
            'phone' => '111',
            'country' => 'US',
            'city' => 'NY',
            'address' => 'Street 1',
            'is_active' => true,
        ]);
        $this->supplierA = Supplier::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA,
            'name' => 'Supplier A',
            'email' => 'sup@a.local',
            'phone' => '111',
            'country' => 'US',
            'city' => 'NY',
            'address' => 'Sup Street 1',
            'is_active' => true,
        ]);
        $this->baseUnitA = BaseUnit::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA,
            'name' => 'PieceBaseA',
        ]);
        $this->unitA = Unit::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA,
            'name' => 'PieceA',
            'short_name' => 'pc',
            'base_unit' => $this->baseUnitA->id,
        ]);
        $this->productA = Product::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA,
            'name' => 'Widget A',
            'code' => "WA_{$suffix}",
            'product_cost' => 10,
            'product_price' => 25,
            'product_unit' => $this->baseUnitA->id,
            'purchase_unit' => $this->unitA->id,
            'sale_unit' => $this->unitA->id,
            'is_active' => true,
        ]);
        ManageStock::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA,
            'warehouse_id' => $this->warehouseA->id,
            'product_id' => $this->productA->id,
            'quantity' => 50,
            'alert' => 5,
        ]);
        ManageStock::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA,
            'warehouse_id' => $this->warehouseA2->id,
            'product_id' => $this->productA->id,
            'quantity' => 10,
            'alert' => 5,
        ]);
        $this->cashMethodA = PaymentMethod::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA,
            'name' => 'Cash',
            'status' => true,
            'drawer_impact_type' => PaymentMethod::IMPACT_CASH,
        ]);
    }

    public function test_master_data_endpoints_block_tenant_id_and_lifecycle_injection_and_preserve_fields(): void
    {
        $tamperPayload = [
            'tenant_id' => $this->tenantB,
            'id' => 99999,
            'is_active' => false,
            'archived_at' => '2026-01-01 00:00:00',
            'archived_by' => 999,
            'archive_reason' => 'Tampered archive',
        ];

        // 1. Brands POST & PUT (preserving description)
        $brandResp = $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/brands', array_merge($tamperPayload, [
                'name' => 'Brand Alpha',
                'description' => 'Legitimate description',
            ]))
            ->assertStatus(201);
        $brandId = (int) $brandResp->json('data.id');
        $this->assertNotSame(99999, $brandId);
        $brand = Brand::withoutGlobalScopes()->findOrFail($brandId);
        $this->assertSame($this->tenantA, $brand->tenant_id);
        $this->assertSame('Legitimate description', $brand->description);
        $this->assertTrue((bool) $brand->is_active);
        $this->assertNull($brand->archived_at);

        $this->actingAs($this->adminA, 'sanctum')
            ->putJson("/api/brands/{$brandId}", array_merge($tamperPayload, [
                'name' => 'Brand Alpha Updated',
                'description' => 'Updated description',
            ]))
            ->assertStatus(200);
        $this->assertSame($this->tenantA, $brand->fresh()->tenant_id);
        $this->assertSame('Updated description', $brand->fresh()->description);
        $this->assertTrue((bool) $brand->fresh()->is_active);
        $this->assertNull($brand->fresh()->archived_at);

        // 2. Product Categories POST & PUT
        $catResp = $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/product-categories', array_merge($tamperPayload, [
                'name' => 'Category Alpha',
            ]))
            ->assertStatus(201);
        $catId = (int) $catResp->json('data.id');
        $cat = ProductCategory::withoutGlobalScopes()->findOrFail($catId);
        $this->assertSame($this->tenantA, $cat->tenant_id);
        $this->assertTrue((bool) $cat->is_active);
        $this->assertNull($cat->archived_at);

        $this->actingAs($this->adminA, 'sanctum')
            ->putJson("/api/product-categories/{$catId}", array_merge($tamperPayload, [
                'name' => 'Category Alpha Updated',
            ]))
            ->assertStatus(200);
        $this->assertSame($this->tenantA, $cat->fresh()->tenant_id);
        $this->assertNull($cat->fresh()->archived_at);

        // 3. BaseUnits POST & PUT (including is_default protection)
        $buResp = $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/base-units', array_merge($tamperPayload, [
                'name' => 'BoxBase',
                'is_default' => 1,
            ]))
            ->assertStatus(201);
        $buId = (int) $buResp->json('data.id');
        $bu = BaseUnit::withoutGlobalScopes()->findOrFail($buId);
        $this->assertSame($this->tenantA, $bu->tenant_id);
        $this->assertFalse((bool) $bu->is_default);
        $this->assertNull($bu->archived_at);

        $this->actingAs($this->adminA, 'sanctum')
            ->putJson("/api/base-units/{$buId}", array_merge($tamperPayload, [
                'name' => 'BoxBase Updated',
                'is_default' => 1,
            ]))
            ->assertStatus(200);
        $this->assertSame($this->tenantA, $bu->fresh()->tenant_id);
        $this->assertFalse((bool) $bu->fresh()->is_default);

        // 4. Units POST & PUT
        $unitResp = $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/units', array_merge($tamperPayload, [
                'name' => 'BoxUnit',
                'short_name' => 'bx',
                'base_unit' => $buId,
            ]))
            ->assertStatus(201);
        $unitId = (int) $unitResp->json('data.id');
        $unit = Unit::withoutGlobalScopes()->findOrFail($unitId);
        $this->assertSame($this->tenantA, $unit->tenant_id);
        $this->assertSame('bx', $unit->short_name);

        $this->actingAs($this->adminA, 'sanctum')
            ->putJson("/api/units/{$unitId}", array_merge($tamperPayload, [
                'name' => 'BoxUnit Updated',
                'short_name' => 'bxu',
                'base_unit' => $buId,
            ]))
            ->assertStatus(200);
        $this->assertSame($this->tenantA, $unit->fresh()->tenant_id);
        $this->assertSame('bxu', $unit->fresh()->short_name);

        // 5. Expense Categories POST & PUT
        $ecResp = $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/expense-categories', array_merge($tamperPayload, [
                'name' => 'Utilities Alpha',
                'description' => 'Power and internet',
            ]))
            ->assertStatus(201);
        $ecId = (int) $ecResp->json('data.id');
        $ec = ExpenseCategory::withoutGlobalScopes()->findOrFail($ecId);
        $this->assertSame($this->tenantA, $ec->tenant_id);
        $this->assertSame('Power and internet', $ec->description);

        $this->actingAs($this->adminA, 'sanctum')
            ->putJson("/api/expense-categories/{$ecId}", array_merge($tamperPayload, [
                'name' => 'Utilities Updated',
                'description' => 'Updated expense desc',
            ]))
            ->assertStatus(200);
        $this->assertSame($this->tenantA, $ec->fresh()->tenant_id);
        $this->assertSame('Updated expense desc', $ec->fresh()->description);

        // 6. Payment Methods POST & PUT
        $pmResp = $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/payment-methods', array_merge($tamperPayload, [
                'name' => 'bKash Mobile',
                'status' => true,
                'drawer_impact_type' => PaymentMethod::IMPACT_NON_CASH,
                'is_system_default' => true,
            ]))
            ->assertStatus(201);
        $pm = PaymentMethod::withoutGlobalScopes()->findOrFail((int) $pmResp->json('data.id'));
        $this->assertSame($this->tenantA, $pm->tenant_id);
        $this->assertSame(PaymentMethod::IMPACT_NON_CASH, $pm->drawer_impact_type);
        $this->assertFalse((bool) $pm->is_system_default);

        $this->actingAs($this->adminA, 'sanctum')
            ->putJson("/api/payment-methods/{$pm->id}", array_merge($tamperPayload, [
                'name' => 'bKash Updated',
                'status' => true,
                'drawer_impact_type' => PaymentMethod::IMPACT_CASH,
                'is_system_default' => true,
            ]))
            ->assertStatus(200);
        $this->assertSame('bKash Updated', $pm->fresh()->name);
        $this->assertSame($this->tenantA, $pm->fresh()->tenant_id);
        $this->assertSame(PaymentMethod::IMPACT_CASH, $pm->fresh()->drawer_impact_type);
        $this->assertFalse((bool) $pm->fresh()->is_system_default);

        // 7. Taxes POST & PUT
        $taxResp = $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/taxes', array_merge($tamperPayload, [
                'name' => 'VAT Alpha',
                'number' => '15',
            ]))
            ->assertStatus(201);
        $taxId = (int) $taxResp->json('data.id');
        $tax = Taxes::withoutGlobalScopes()->findOrFail($taxId);
        $this->assertSame($this->tenantA, $tax->tenant_id);
        $this->assertFalse((bool) $tax->status);

        $this->actingAs($this->adminA, 'sanctum')
            ->putJson("/api/taxes/{$taxId}", array_merge($tamperPayload, [
                'name' => 'VAT Updated',
                'number' => '10',
                'status' => true,
            ]))
            ->assertStatus(200);
        $this->assertSame($this->tenantA, $tax->fresh()->tenant_id);
        $this->assertSame('10', $tax->fresh()->number);
        $this->assertFalse((bool) $tax->fresh()->status);

        $this->assertSame(0, Brand::withoutGlobalScopes()->where('tenant_id', $this->tenantB)->count());
        $this->assertSame(0, Taxes::withoutGlobalScopes()->where('tenant_id', $this->tenantB)->count());
    }

    public function test_sale_quotation_financial_status_audit_reason_and_sales_payments(): void
    {
        // 8. Sale POST (PAID) & PUT with explicit audit 'reason'
        $saleResp = $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/sales', [
                'tenant_id' => $this->tenantB,
                'id' => 99999,
                'user_id' => $this->adminB->id,
                'lifecycle_state' => 'voided',
                'voided_at' => '2026-01-01 00:00:00',
                'reversed_at' => '2026-01-01 00:00:00',
                'voided_by' => 999,
                'reversed_by' => 999,
                'lifecycle_reason' => 'Tampered void reason',
                'reverses_id' => 99999,
                'reference_code' => 'FORGED_REF',
                'date' => '2026-12-26',
                'customer_id' => $this->customerA->id,
                'warehouse_id' => $this->warehouseA->id,
                'tax_rate' => 0,
                'discount' => 0,
                'shipping' => 0,
                'grand_total' => 50,
                'status' => Sale::COMPLETED,
                'payment_status' => Sale::PAID,
                'note' => 'Legitimate sale note',
                'sale_items' => [
                    [
                        'product_id' => $this->productA->id,
                        'product_price' => 25,
                        'net_unit_price' => 25,
                        'tax_type' => 1,
                        'tax_value' => 0,
                        'tax_amount' => 0,
                        'discount_type' => 2,
                        'discount_value' => 0,
                        'discount_amount' => 0,
                        'sale_unit' => $this->unitA->id,
                        'quantity' => 2,
                        'sub_total' => 50,
                    ],
                ],
                'payment_details' => [
                    ['payment_type' => $this->cashMethodA->id, 'amount' => 50],
                ],
            ])
            ->assertStatus(201);
        $saleId = (int) $saleResp->json('data.id');
        $this->assertNotSame(99999, $saleId);
        $sale = Sale::withoutGlobalScopes()->with('saleItems')->findOrFail($saleId);
        $this->assertSame($this->tenantA, $sale->tenant_id);
        $this->assertSame($this->adminA->id, (int) $sale->user_id);
        $this->assertSame('posted', $sale->lifecycle_state);
        $this->assertNull($sale->voided_at);
        $this->assertNull($sale->reversed_at);
        $this->assertNull($sale->voided_by);
        $this->assertNull($sale->reversed_by);
        $this->assertNull($sale->lifecycle_reason);
        $this->assertNull($sale->reverses_id);
        $this->assertSame('SA_111' . $saleId, $sale->reference_code);
        $this->assertSame(50.0, (float) $sale->grand_total);
        $this->assertSame(Sale::PAID, (int) $sale->payment_status);

        $saleItemId = $sale->saleItems->first()->id;
        $this->actingAs($this->adminA, 'sanctum')
            ->putJson("/api/sales/{$saleId}", [
                'tenant_id' => $this->tenantB,
                'user_id' => $this->adminB->id,
                'lifecycle_state' => 'reversed',
                'reason' => 'Corrected billed quantity for customer',
                'date' => '2026-12-26',
                'customer_id' => $this->customerA->id,
                'warehouse_id' => $this->warehouseA->id,
                'tax_rate' => 0,
                'discount' => 0,
                'shipping' => 0,
                'grand_total' => 75,
                'status' => Sale::COMPLETED,
                'payment_status' => Sale::PAID,
                'note' => 'Updated sale note',
                'sale_items' => [
                    [
                        'sale_item_id' => $saleItemId,
                        'product_id' => $this->productA->id,
                        'product_price' => 25,
                        'net_unit_price' => 25,
                        'tax_type' => 1,
                        'tax_value' => 0,
                        'tax_amount' => 0,
                        'discount_type' => 2,
                        'discount_value' => 0,
                        'discount_amount' => 0,
                        'sale_unit' => $this->unitA->id,
                        'quantity' => 3,
                        'sub_total' => 75,
                    ],
                ],
                'payment_details' => [
                    ['payment_type' => $this->cashMethodA->id, 'amount' => 75],
                ],
            ])
            ->assertStatus(200);
        $freshSale = $sale->fresh();
        $this->assertSame($this->tenantA, $freshSale->tenant_id);
        $this->assertSame($this->adminA->id, (int) $freshSale->user_id);
        $this->assertSame('posted', $freshSale->lifecycle_state);
        $this->assertSame(75.0, (float) $freshSale->grand_total);
        $this->assertSame('Updated sale note', $freshSale->note);

        // Verify submitted 'reason' reached LifecycleAuditLog while protected fields remained immutable
        $audit = LifecycleAuditLog::where('entity_type', 'sale')
            ->where('entity_id', (string) $saleId)
            ->latest('id')
            ->first();
        $this->assertNotNull($audit);
        $this->assertSame('Corrected billed quantity for customer', $audit->reason);

        // Sale UNPAID workflow -> forces paid_amount = null, received_amount = 0
        $unpaidSaleResp = $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/sales', [
                'tenant_id' => $this->tenantB,
                'date' => '2026-12-26',
                'customer_id' => $this->customerA->id,
                'warehouse_id' => $this->warehouseA->id,
                'tax_rate' => 0,
                'discount' => 0,
                'shipping' => 0,
                'grand_total' => 50,
                'paid_amount' => 999,
                'received_amount' => 999,
                'status' => Sale::COMPLETED,
                'payment_status' => Sale::UNPAID,
                'sale_items' => [
                    [
                        'product_id' => $this->productA->id,
                        'product_price' => 25,
                        'net_unit_price' => 25,
                        'tax_type' => 1,
                        'tax_value' => 0,
                        'tax_amount' => 0,
                        'discount_type' => 2,
                        'discount_value' => 0,
                        'discount_amount' => 0,
                        'sale_unit' => $this->unitA->id,
                        'quantity' => 2,
                        'sub_total' => 50,
                    ],
                ],
            ])
            ->assertStatus(201);
        $unpaidSale = Sale::withoutGlobalScopes()->findOrFail((int) $unpaidSaleResp->json('data.id'));
        $this->assertSame($this->tenantA, $unpaidSale->tenant_id);
        $this->assertNull($unpaidSale->paid_amount);
        $this->assertSame(0.0, (float) $unpaidSale->received_amount);
        $this->assertSame(Sale::UNPAID, (int) $unpaidSale->payment_status);

        // Sale PARTIAL_PAID workflow + SalesPayment create & update
        $partialSaleResp = $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/sales', [
                'tenant_id' => $this->tenantB,
                'date' => '2026-12-26',
                'customer_id' => $this->customerA->id,
                'warehouse_id' => $this->warehouseA->id,
                'tax_rate' => 0,
                'discount' => 0,
                'shipping' => 0,
                'grand_total' => 100,
                'status' => Sale::COMPLETED,
                'payment_status' => Sale::PARTIAL_PAID,
                'sale_items' => [
                    [
                        'product_id' => $this->productA->id,
                        'product_price' => 25,
                        'net_unit_price' => 25,
                        'tax_type' => 1,
                        'tax_value' => 0,
                        'tax_amount' => 0,
                        'discount_type' => 2,
                        'discount_value' => 0,
                        'discount_amount' => 0,
                        'sale_unit' => $this->unitA->id,
                        'quantity' => 4,
                        'sub_total' => 100,
                    ],
                ],
                'payment_details' => [
                    ['payment_type' => $this->cashMethodA->id, 'amount' => 40],
                ],
            ])
            ->assertStatus(201);
        $partialSale = Sale::withoutGlobalScopes()->findOrFail((int) $partialSaleResp->json('data.id'));
        $this->assertSame(Sale::PARTIAL_PAID, (int) $partialSale->payment_status);
        $this->assertSame(40.0, (float) $partialSale->paid_amount);

        // SalesPayment capture-payment & update payment (blocking sale_id / entry_type / lifecycle_state / shift_id)
        $payResp = $this->actingAs($this->adminA, 'sanctum')
            ->postJson("/api/sales/{$partialSale->id}/capture-payment", [
                'payment_date' => '2026-12-26',
                'payment_type' => $this->cashMethodA->id,
                'amount' => 20,
                'received_amount' => 20,
                'reference' => 'PAY-CAP-1',
                'sale_id' => $saleId,
                'entry_type' => 'reversal',
                'lifecycle_state' => 'voided',
                'shift_id' => 99999,
            ])
            ->assertStatus(201);
        $capturedPayment = SalesPayment::findOrFail((int) $payResp->json('data.id'));
        $this->assertSame($partialSale->id, (int) $capturedPayment->sale_id);
        $this->assertSame('payment', $capturedPayment->entry_type);
        $this->assertSame('posted', $capturedPayment->lifecycle_state);
        $this->assertNull($capturedPayment->shift_id);

        $this->actingAs($this->adminA, 'sanctum')
            ->postJson("/api/sales/{$capturedPayment->id}/payment", [
                'payment_date' => '2026-12-26',
                'payment_type' => $this->cashMethodA->id,
                'amount' => 30,
                'received_amount' => 30,
                'reference' => 'PAY-UPD-1',
                'sale_id' => $saleId,
                'entry_type' => 'reversal',
                'lifecycle_state' => 'voided',
            ])
            ->assertStatus(200);
        $this->assertSame(30.0, (float) $capturedPayment->fresh()->amount);
        $this->assertSame($partialSale->id, (int) $capturedPayment->fresh()->sale_id);
        $this->assertSame('payment', $capturedPayment->fresh()->entry_type);

        // 9. Quotation POST, PUT, and Quotation-to-Sale conversion
        $quoteResp = $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/quotations', [
                'tenant_id' => $this->tenantB,
                'id' => 88888,
                'is_sale_created' => true,
                'reference_code' => 'FORGED_QA',
                'date' => '2026-12-26',
                'customer_id' => $this->customerA->id,
                'warehouse_id' => $this->warehouseA->id,
                'tax_rate' => 0,
                'discount' => 0,
                'shipping' => 0,
                'grand_total' => 50,
                'status' => 1,
                'note' => 'Quote note',
                'quotation_items' => [
                    [
                        'product_id' => $this->productA->id,
                        'product_price' => 25,
                        'net_unit_price' => 25,
                        'tax_type' => 1,
                        'tax_value' => 0,
                        'tax_amount' => 0,
                        'discount_type' => 2,
                        'discount_value' => 0,
                        'discount_amount' => 0,
                        'sale_unit' => $this->unitA->id,
                        'quantity' => 2,
                        'sub_total' => 50,
                    ],
                ],
            ])
            ->assertStatus(201);
        $quoteId = (int) $quoteResp->json('data.id');
        $this->assertNotSame(88888, $quoteId);
        $quote = Quotation::withoutGlobalScopes()->with('quotationItems')->findOrFail($quoteId);
        $this->assertSame($this->tenantA, $quote->tenant_id);
        $this->assertFalse((bool) $quote->is_sale_created);
        $this->assertSame('QA_111' . $quoteId, $quote->reference_code);

        $quoteItemId = $quote->quotationItems->first()->id;
        $this->actingAs($this->adminA, 'sanctum')
            ->putJson("/api/quotations/{$quoteId}", [
                'tenant_id' => $this->tenantB,
                'is_sale_created' => true,
                'date' => '2026-12-26',
                'customer_id' => $this->customerA->id,
                'warehouse_id' => $this->warehouseA->id,
                'tax_rate' => 0,
                'discount' => 0,
                'shipping' => 0,
                'grand_total' => 75,
                'status' => 2,
                'note' => 'Quote updated',
                'quotation_items' => [
                    [
                        'quotation_item_id' => $quoteItemId,
                        'product_id' => $this->productA->id,
                        'product_price' => 25,
                        'net_unit_price' => 25,
                        'tax_type' => 1,
                        'tax_value' => 0,
                        'tax_amount' => 0,
                        'discount_type' => 2,
                        'discount_value' => 0,
                        'discount_amount' => 0,
                        'sale_unit' => $this->unitA->id,
                        'quantity' => 3,
                        'sub_total' => 75,
                    ],
                ],
            ])
            ->assertStatus(200);
        $this->assertFalse((bool) $quote->fresh()->is_sale_created);
        $this->assertSame(75.0, (float) $quote->fresh()->grand_total);

        // Convert Quotation to Sale
        $convResp = $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/sales', [
                'tenant_id' => $this->tenantB,
                'date' => '2026-12-26',
                'is_sale_created' => true,
                'quotation_id' => $quoteId,
                'customer_id' => $this->customerA->id,
                'warehouse_id' => $this->warehouseA->id,
                'tax_rate' => 0,
                'discount' => 0,
                'shipping' => 0,
                'grand_total' => 25,
                'status' => Sale::COMPLETED,
                'payment_status' => Sale::UNPAID,
                'sale_items' => [
                    [
                        'product_id' => $this->productA->id,
                        'product_price' => 25,
                        'net_unit_price' => 25,
                        'tax_type' => 1,
                        'tax_value' => 0,
                        'tax_amount' => 0,
                        'discount_type' => 2,
                        'discount_value' => 0,
                        'discount_amount' => 0,
                        'sale_unit' => $this->unitA->id,
                        'quantity' => 1,
                        'sub_total' => 25,
                    ],
                ],
            ])
            ->assertStatus(201);
        $convertedSale = Sale::withoutGlobalScopes()->findOrFail((int) $convResp->json('data.id'));
        $this->assertSame($this->tenantA, $convertedSale->tenant_id);
        $this->assertTrue((bool) $quote->fresh()->is_sale_created);
    }

    public function test_purchase_returns_hold_adjustment_and_transfer_endpoints(): void
    {
        // 1. Purchase POST & PUT (testing PurchaseAPIController allowlist + stock mutation)
        $purchResp = $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/purchases', [
                'tenant_id' => $this->tenantB,
                'lifecycle_state' => 'voided',
                'is_return' => 1,
                'reference_code' => 'FORGED_PU',
                'date' => '2026-12-26',
                'supplier_id' => $this->supplierA->id,
                'warehouse_id' => $this->warehouseA->id,
                'tax_rate' => 0,
                'discount' => 0,
                'shipping' => 0,
                'grand_total' => 40,
                'status' => Purchase::RECEIVED,
                'payment_status' => Purchase::UNPAID,
                'notes' => 'Purchase A note',
                'purchase_items' => [
                    [
                        'product_id' => $this->productA->id,
                        'product_cost' => 10,
                        'net_unit_cost' => 10,
                        'tax_type' => 1,
                        'tax_value' => 0,
                        'tax_amount' => 0,
                        'discount_type' => 2,
                        'discount_value' => 0,
                        'discount_amount' => 0,
                        'purchase_unit' => $this->unitA->id,
                        'quantity' => 4,
                        'sub_total' => 40,
                    ],
                ],
            ])
            ->assertStatus(201);
        $purchaseId = (int) $purchResp->json('data.id');
        $purchase = Purchase::withoutGlobalScopes()->with('purchaseItems')->findOrFail($purchaseId);
        $this->assertSame($this->tenantA, $purchase->tenant_id);
        $this->assertSame('posted', $purchase->lifecycle_state);
        $this->assertSame(0, (int) $purchase->is_return);
        $this->assertSame('PU_111' . $purchaseId, $purchase->reference_code);

        $purchaseItemId = $purchase->purchaseItems->first()->id;
        $this->actingAs($this->adminA, 'sanctum')
            ->putJson("/api/purchases/{$purchaseId}", [
                'tenant_id' => $this->tenantB,
                'lifecycle_state' => 'voided',
                'date' => '2026-12-26',
                'supplier_id' => $this->supplierA->id,
                'warehouse_id' => $this->warehouseA->id,
                'tax_rate' => 0,
                'discount' => 0,
                'shipping' => 0,
                'grand_total' => 50,
                'status' => Purchase::RECEIVED,
                'payment_status' => Purchase::UNPAID,
                'notes' => 'Purchase A updated',
                'purchase_items' => [
                    [
                        'purchase_item_id' => $purchaseItemId,
                        'product_id' => $this->productA->id,
                        'product_cost' => 10,
                        'net_unit_cost' => 10,
                        'tax_type' => 1,
                        'tax_value' => 0,
                        'tax_amount' => 0,
                        'discount_type' => 2,
                        'discount_value' => 0,
                        'discount_amount' => 0,
                        'purchase_unit' => $this->unitA->id,
                        'quantity' => 5,
                        'sub_total' => 50,
                    ],
                ],
            ])
            ->assertStatus(200);
        $this->assertSame(50.0, (float) $purchase->fresh()->grand_total);
        $this->assertSame('posted', $purchase->fresh()->lifecycle_state);

        // 2. Purchase Return POST & PUT
        $prResp = $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/purchases-return', [
                'tenant_id' => $this->tenantB,
                'lifecycle_state' => 'voided',
                'reference_code' => 'FORGED_PR',
                'date' => '2026-12-26',
                'supplier_id' => $this->supplierA->id,
                'warehouse_id' => $this->warehouseA->id,
                'purchase_id' => $purchaseId,
                'tax_rate' => 0,
                'discount' => 0,
                'shipping' => 0,
                'grand_total' => 10,
                'status' => PurchaseReturn::COMPLETED,
                'payment_status' => PurchaseReturn::UNPAID,
                'notes' => 'Return defect 1',
                'purchase_return_items' => [
                    [
                        'product_id' => $this->productA->id,
                        'product_cost' => 10,
                        'net_unit_cost' => 10,
                        'tax_type' => 1,
                        'tax_value' => 0,
                        'tax_amount' => 0,
                        'discount_type' => 2,
                        'discount_value' => 0,
                        'discount_amount' => 0,
                        'purchase_unit' => $this->unitA->id,
                        'quantity' => 1,
                        'sub_total' => 10,
                    ],
                ],
            ])
            ->assertStatus(201);
        $prId = (int) $prResp->json('data.id');
        $pr = PurchaseReturn::withoutGlobalScopes()->with('purchaseReturnItems')->findOrFail($prId);
        $this->assertSame($this->tenantA, $pr->tenant_id);
        $this->assertSame('posted', $pr->lifecycle_state);
        $this->assertSame('PR_111' . $prId, $pr->reference_code);

        $prItemId = $pr->purchaseReturnItems->first()->id;
        $this->actingAs($this->adminA, 'sanctum')
            ->putJson("/api/purchases-return/{$prId}", [
                'tenant_id' => $this->tenantB,
                'lifecycle_state' => 'voided',
                'date' => '2026-12-26',
                'supplier_id' => $this->supplierA->id,
                'warehouse_id' => $this->warehouseA->id,
                'purchase_id' => $purchaseId,
                'tax_rate' => 0,
                'discount' => 0,
                'shipping' => 0,
                'grand_total' => 20,
                'status' => PurchaseReturn::COMPLETED,
                'payment_status' => PurchaseReturn::UNPAID,
                'notes' => 'Return defect updated',
                'purchase_return_items' => [
                    [
                        'purchase_return_item_id' => $prItemId,
                        'product_id' => $this->productA->id,
                        'product_cost' => 10,
                        'net_unit_cost' => 10,
                        'tax_type' => 1,
                        'tax_value' => 0,
                        'tax_amount' => 0,
                        'discount_type' => 2,
                        'discount_value' => 0,
                        'discount_amount' => 0,
                        'purchase_unit' => $this->unitA->id,
                        'quantity' => 2,
                        'sub_total' => 20,
                    ],
                ],
            ])
            ->assertStatus(200);
        $this->assertSame(20.0, (float) $pr->fresh()->grand_total);
        $this->assertSame('posted', $pr->fresh()->lifecycle_state);

        // 3. Sale Return POST & PUT
        $saleForReturn = $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/sales', [
                'date' => '2026-12-26',
                'customer_id' => $this->customerA->id,
                'warehouse_id' => $this->warehouseA->id,
                'tax_rate' => 0,
                'discount' => 0,
                'shipping' => 0,
                'grand_total' => 75,
                'status' => Sale::COMPLETED,
                'payment_status' => Sale::PAID,
                'sale_items' => [
                    [
                        'product_id' => $this->productA->id,
                        'product_price' => 25,
                        'net_unit_price' => 25,
                        'tax_type' => 1,
                        'tax_value' => 0,
                        'tax_amount' => 0,
                        'discount_type' => 2,
                        'discount_value' => 0,
                        'discount_amount' => 0,
                        'sale_unit' => $this->unitA->id,
                        'quantity' => 3,
                        'sub_total' => 75,
                    ],
                ],
                'payment_details' => [
                    ['payment_type' => $this->cashMethodA->id, 'amount' => 75],
                ],
            ])
            ->assertStatus(201);
        $saleId = (int) $saleForReturn->json('data.id');

        $srResp = $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/sales-return', [
                'tenant_id' => $this->tenantB,
                'lifecycle_state' => 'voided',
                'reference_code' => 'FORGED_SR',
                'date' => '2026-12-26',
                'customer_id' => $this->customerA->id,
                'warehouse_id' => $this->warehouseA->id,
                'sale_id' => $saleId,
                'tax_rate' => 0,
                'discount' => 0,
                'shipping' => 0,
                'grand_total' => 25,
                'status' => SaleReturn::RECEIVED,
                'payment_status' => SaleReturn::UNPAID,
                'note' => 'Customer return 1',
                'sale_return_items' => [
                    [
                        'product_id' => $this->productA->id,
                        'product_price' => 25,
                        'net_unit_price' => 25,
                        'tax_type' => 1,
                        'tax_value' => 0,
                        'tax_amount' => 0,
                        'discount_type' => 2,
                        'discount_value' => 0,
                        'discount_amount' => 0,
                        'sale_unit' => $this->unitA->id,
                        'quantity' => 1,
                        'sold_quantity' => 3,
                        'sub_total' => 25,
                    ],
                ],
            ])
            ->assertStatus(201);
        $srId = (int) $srResp->json('data.id');
        $sr = SaleReturn::withoutGlobalScopes()->with('saleReturnItems')->findOrFail($srId);
        $this->assertSame($this->tenantA, $sr->tenant_id);
        $this->assertSame('posted', $sr->lifecycle_state);
        $this->assertSame('SR_111' . $srId, $sr->reference_code);

        $srItemId = $sr->saleReturnItems->first()->id;
        $this->actingAs($this->adminA, 'sanctum')
            ->putJson("/api/sales-return/{$srId}", [
                'tenant_id' => $this->tenantB,
                'lifecycle_state' => 'voided',
                'date' => '2026-12-26',
                'customer_id' => $this->customerA->id,
                'warehouse_id' => $this->warehouseA->id,
                'sale_id' => $saleId,
                'tax_rate' => 0,
                'discount' => 0,
                'shipping' => 0,
                'grand_total' => 50,
                'status' => SaleReturn::RECEIVED,
                'payment_status' => SaleReturn::UNPAID,
                'note' => 'Customer return updated',
                'sale_return_items' => [
                    [
                        'sale_return_item_id' => $srItemId,
                        'product_id' => $this->productA->id,
                        'product_price' => 25,
                        'net_unit_price' => 25,
                        'tax_type' => 1,
                        'tax_value' => 0,
                        'tax_amount' => 0,
                        'discount_type' => 2,
                        'discount_value' => 0,
                        'discount_amount' => 0,
                        'sale_unit' => $this->unitA->id,
                        'quantity' => 2,
                        'sold_quantity' => 3,
                        'sub_total' => 50,
                    ],
                ],
            ])
            ->assertStatus(200);
        $this->assertSame(50.0, (float) $sr->fresh()->grand_total);
        $this->assertSame('posted', $sr->fresh()->lifecycle_state);

        // 4. Hold POST & PUT
        $holdResp = $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/holds', [
                'tenant_id' => $this->tenantB,
                'id' => 77777,
                'reference_code' => 'HOLD_A_001',
                'date' => '2026-12-26',
                'customer_id' => $this->customerA->id,
                'warehouse_id' => $this->warehouseA->id,
                'tax_rate' => 0,
                'discount' => 0,
                'shipping' => 0,
                'grand_total' => 25,
                'status' => 1,
                'hold_items' => [
                    [
                        'product_id' => $this->productA->id,
                        'product_price' => 25,
                        'net_unit_price' => 25,
                        'tax_type' => 1,
                        'tax_value' => 0,
                        'tax_amount' => 0,
                        'discount_type' => 2,
                        'discount_value' => 0,
                        'discount_amount' => 0,
                        'sale_unit' => $this->unitA->id,
                        'quantity' => 1,
                        'sub_total' => 25,
                    ],
                ],
            ])
            ->assertStatus(201);
        $holdId = (int) $holdResp->json('data.id');
        $this->assertNotSame(77777, $holdId);
        $hold = Hold::withoutGlobalScopes()->with('holdItems')->findOrFail($holdId);
        $this->assertSame($this->tenantA, $hold->tenant_id);

        $holdItemId = $hold->holdItems->first()->id;
        $this->actingAs($this->adminA, 'sanctum')
            ->putJson("/api/holds/{$holdId}", [
                'tenant_id' => $this->tenantB,
                'reference_code' => 'HOLD_A_001',
                'date' => '2026-12-26',
                'customer_id' => $this->customerA->id,
                'warehouse_id' => $this->warehouseA->id,
                'tax_rate' => 0,
                'discount' => 0,
                'shipping' => 0,
                'grand_total' => 50,
                'status' => 1,
                'hold_items' => [
                    [
                        'hold_item_id' => $holdItemId,
                        'product_id' => $this->productA->id,
                        'product_price' => 25,
                        'net_unit_price' => 25,
                        'tax_type' => 1,
                        'tax_value' => 0,
                        'tax_amount' => 0,
                        'discount_type' => 2,
                        'discount_value' => 0,
                        'discount_amount' => 0,
                        'sale_unit' => $this->unitA->id,
                        'quantity' => 2,
                        'sub_total' => 50,
                    ],
                ],
            ])
            ->assertStatus(200);
        $this->assertSame($this->tenantA, $hold->fresh()->tenant_id);
        $this->assertSame(50.0, (float) $hold->fresh()->grand_total);

        // 5. Adjustment POST & PUT
        $adjResp = $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/adjustments', [
                'tenant_id' => $this->tenantB,
                'reference_code' => 'FORGED_AD',
                'lifecycle_state' => 'voided',
                'date' => '2026-12-26',
                'warehouse_id' => $this->warehouseA->id,
                'adjustment_items' => [
                    [
                        'product_id' => $this->productA->id,
                        'quantity' => 2,
                        'method_type' => AdjustmentItem::METHOD_ADDITION,
                    ],
                ],
            ])
            ->assertStatus(201);
        $adjId = (int) $adjResp->json('data.id');
        $adj = Adjustment::withoutGlobalScopes()->with('adjustmentItems')->findOrFail($adjId);
        $this->assertSame($this->tenantA, $adj->tenant_id);
        $this->assertSame('AD_111' . $adjId, $adj->reference_code);
        $this->assertSame('posted', $adj->lifecycle_state);

        $adjItemId = $adj->adjustmentItems->first()->id;
        $this->actingAs($this->adminA, 'sanctum')
            ->putJson("/api/adjustments/{$adjId}", [
                'tenant_id' => $this->tenantB,
                'lifecycle_state' => 'voided',
                'date' => '2026-12-26',
                'warehouse_id' => $this->warehouseA->id,
                'adjustment_items' => [
                    [
                        'adjustment_item_id' => $adjItemId,
                        'product_id' => $this->productA->id,
                        'quantity' => 3,
                        'method_type' => AdjustmentItem::METHOD_ADDITION,
                    ],
                ],
            ])
            ->assertStatus(200);
        $this->assertSame($this->tenantA, $adj->fresh()->tenant_id);
        $this->assertSame('posted', $adj->fresh()->lifecycle_state);

        // 6. Transfer POST & PUT
        $trResp = $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/transfers', [
                'tenant_id' => $this->tenantB,
                'reference_code' => 'FORGED_TR',
                'lifecycle_state' => 'voided',
                'date' => '2026-12-26',
                'from_warehouse_id' => $this->warehouseA->id,
                'to_warehouse_id' => $this->warehouseA2->id,
                'tax_rate' => 0,
                'discount' => 0,
                'shipping' => 0,
                'status' => Transfer::COMPLETED,
                'note' => 'Stock transfer A -> A2',
                'transfer_items' => [
                    [
                        'product_id' => $this->productA->id,
                        'product_price' => 25,
                        'tax_type' => 1,
                        'tax_value' => 0,
                        'discount_type' => 2,
                        'discount_value' => 0,
                        'quantity' => 2,
                    ],
                ],
            ])
            ->assertStatus(201);
        $trId = (int) $trResp->json('data.id');
        $tr = Transfer::withoutGlobalScopes()->with('transferItems')->findOrFail($trId);
        $this->assertSame($this->tenantA, $tr->tenant_id);
        $this->assertSame('TR_111' . $trId, $tr->reference_code);
        $this->assertSame('posted', $tr->lifecycle_state);

        $trItemId = $tr->transferItems->first()->id;
        $this->actingAs($this->adminA, 'sanctum')
            ->putJson("/api/transfers/{$trId}", [
                'tenant_id' => $this->tenantB,
                'lifecycle_state' => 'voided',
                'date' => '2026-12-26',
                'from_warehouse_id' => $this->warehouseA->id,
                'to_warehouse_id' => $this->warehouseA2->id,
                'tax_rate' => 0,
                'discount' => 0,
                'shipping' => 0,
                'status' => Transfer::COMPLETED,
                'note' => 'Updated transfer note',
                'transfer_items' => [
                    [
                        'transfer_item_id' => $trItemId,
                        'product_id' => $this->productA->id,
                        'product_price' => 25,
                        'tax_type' => 1,
                        'tax_value' => 0,
                        'discount_type' => 2,
                        'discount_value' => 0,
                        'quantity' => 1,
                    ],
                ],
            ])
            ->assertStatus(200);
        $this->assertSame('Updated transfer note', $tr->fresh()->note);
        $this->assertSame('posted', $tr->fresh()->lifecycle_state);
    }

    public function test_pos_register_store_settings_sms_receipt_dual_screen_and_templates(): void
    {
        // Fallback POS Register Entry rejects foreign terminal_id & foreign warehouse_id
        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/register-entry', [
                'cash_in_hand' => 100,
                'terminal_id' => $this->terminalB->id,
            ])
            ->assertStatus(422);

        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/register-entry', [
                'cash_in_hand' => 100,
                'warehouse_id' => $this->warehouseB->id,
            ])
            ->assertStatus(422);

        // Fallback POS Register Entry ignores assigned_cashier_id, closed_at, cash_sales, active_user_lock
        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/register-entry', [
                'cash_in_hand' => 200,
                'notes' => 'Morning open',
                'terminal_id' => $this->terminalA->id,
                'warehouse_id' => $this->warehouseA->id,
                'assigned_cashier_id' => $this->adminB->id,
                'tenant_id' => $this->tenantB,
                'user_id' => $this->adminB->id,
                'closed_at' => '2026-12-26 12:00:00',
                'cash_sales' => 9999,
                'active_user_lock' => "{$this->tenantB}:{$this->adminB->id}",
            ])
            ->assertStatus(200);

        $register = POSRegister::withoutGlobalScopes()->firstOrFail();
        $this->assertSame($this->tenantA, $register->tenant_id);
        $this->assertSame($this->adminA->id, (int) $register->user_id);
        $this->assertSame($this->terminalA->id, (int) $register->terminal_id);
        $this->assertSame(200.0, (float) $register->cash_in_hand);
        $this->assertSame('Morning open', $register->notes);
        $this->assertNull($register->closed_at);
        $this->assertSame(0.0, (float) $register->cash_sales);
        $this->assertSame("{$this->tenantA}:{$this->adminA->id}", $register->active_user_lock);

        // Close fallback register & inspect register report
        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/register-close', [
                'cash_in_hand_while_closing' => 210,
                'notes' => 'Evening close',
                'tenant_id' => $this->tenantB,
                'user_id' => $this->adminB->id,
            ])
            ->assertStatus(200);
        $this->assertNotNull($register->fresh()->closed_at);
        $this->assertSame('Evening close', $register->fresh()->notes);

        $reportResp = $this->actingAs($this->adminA, 'sanctum')
            ->getJson('/api/register-report')
            ->assertStatus(200);
        $this->assertCount(1, $reportResp->json('data'));

        // Store update blocks tenant_id and user_id injection
        $this->actingAs($this->adminA, 'sanctum')
            ->putJson("/api/stores/{$this->storeA->id}", [
                'name' => 'Store A Renamed',
                'tenant_id' => $this->tenantB,
                'user_id' => $this->adminB->id,
            ])
            ->assertStatus(200);
        $this->assertSame('Store A Renamed', $this->storeA->fresh()->name);
        $this->assertSame($this->tenantA, $this->storeA->fresh()->tenant_id);
        $this->assertSame($this->adminA->id, (int) $this->storeA->fresh()->user_id);

        // General Settings
        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/settings', [
                'tenant_id' => $this->tenantB,
                'sale_code' => 'INV',
                'arbitrary_key' => 'ignored_value',
            ])
            ->assertStatus(200);
        $this->assertSame('INV', Setting::withoutGlobalScopes()->where('tenant_id', $this->tenantA)->where('key', 'sale_code')->value('value'));
        $this->assertNull(Setting::withoutGlobalScopes()->where('key', 'arbitrary_key')->first());

        // Receipt Settings
        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/receipt-settings/update', [
                'show_note' => '1',
                'notes' => 'Thank you for visiting',
                'tenant_id' => $this->tenantB,
                'unauthorized_receipt_key' => 'evil',
            ])
            ->assertStatus(200);
        $this->assertSame('Thank you for visiting', Setting::withoutGlobalScopes()->where('tenant_id', $this->tenantA)->where('key', 'notes')->value('value'));
        $this->assertNull(Setting::withoutGlobalScopes()->where('key', 'unauthorized_receipt_key')->first());

        // POS Settings
        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/pos-settings/update', [
                'pos_grid_columns' => 4,
                'pos_show_sku' => true,
                'pos_cash_drawer_enabled' => true,
                'pos_cash_drawer_mode' => 'hybrid',
                'pos_warehouses' => [['id' => $this->warehouseA->id, 'pos_enabled' => true]],
                'tenant_id' => $this->tenantB,
                'unauthorized_pos_key' => 'evil',
            ])
            ->assertStatus(200);
        $this->assertSame('4', Setting::withoutGlobalScopes()->where('tenant_id', $this->tenantA)->where('key', 'pos_grid_columns')->value('value'));
        $this->assertNull(Setting::withoutGlobalScopes()->where('key', 'unauthorized_pos_key')->first());

        // Dual Screen Settings
        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/dual-screen-settings/update', [
                'dual_screen_header_text' => 'Welcome to StockMate',
                'tenant_id' => $this->tenantB,
                'unauthorized_dual_key' => 'evil',
            ])
            ->assertStatus(200);
        $this->assertSame('Welcome to StockMate', Setting::withoutGlobalScopes()->where('tenant_id', $this->tenantA)->where('key', 'dual_screen_header_text')->value('value'));
        $this->assertNull(Setting::withoutGlobalScopes()->where('key', 'unauthorized_dual_key')->first());

        // SMS Settings update
        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/sms-settings', [
                'tenant_id' => $this->tenantB,
                'unauthorized_sms_key' => 'evil',
                'sms_data' => [
                    ['key' => 'url', 'value' => 'https://sms.example.test/send'],
                    ['key' => 'mobile_key', 'value' => 'to'],
                ],
            ])
            ->assertStatus(200);
        $this->assertSame(
            'https://sms.example.test/send',
            SmsSetting::withoutGlobalScopes()->where('tenant_id', $this->tenantA)->where('key', 'url')->value('value')
        );
        $this->assertSame(0, SmsSetting::withoutGlobalScopes()->where('tenant_id', $this->tenantB)->count());

        // Mail & SMS Templates
        $mailTemplate = MailTemplate::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA,
            'template_name' => 'Sale Greeting',
            'content' => '<p>Old</p>',
            'type' => MailTemplate::MAIL_TYPE_SALE,
        ]);
        $this->actingAs($this->adminA, 'sanctum')
            ->putJson("/api/mail-templates/{$mailTemplate->id}", [
                'content' => '<p>Updated Mail</p>',
                'tenant_id' => $this->tenantB,
                'template_name' => 'Hacked Template Name',
            ])
            ->assertStatus(200);
        $this->assertSame('<p>Updated Mail</p>', $mailTemplate->fresh()->content);
        $this->assertSame($this->tenantA, $mailTemplate->fresh()->tenant_id);
        $this->assertSame('Sale Greeting', $mailTemplate->fresh()->template_name);

        $smsTemplate = SmsTemplate::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA,
            'template_name' => 'SMS Greeting',
            'content' => 'Old SMS',
            'type' => SmsTemplate::SMS_TYPE_SALE,
        ]);
        $this->actingAs($this->adminA, 'sanctum')
            ->putJson("/api/sms-templates/{$smsTemplate->id}", [
                'content' => 'Updated SMS',
                'tenant_id' => $this->tenantB,
                'template_name' => 'Hacked SMS Name',
            ])
            ->assertStatus(200);
        $this->assertSame('Updated SMS', $smsTemplate->fresh()->content);
        $this->assertSame($this->tenantA, $smsTemplate->fresh()->tenant_id);
        $this->assertSame('SMS Greeting', $smsTemplate->fresh()->template_name);
    }

    private function createShiftTables(): void
    {
        Schema::create('currencies', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('code');
            $t->string('symbol');
            $t->timestamps();
        });
        Schema::create('currency_denominations', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->unsignedBigInteger('currency_id');
            $t->decimal('value', 15, 2);
            $t->unsignedBigInteger('value_minor');
            $t->string('label', 32);
            $t->string('type', 16)->default('note');
            $t->unsignedSmallInteger('sort_order')->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('pos_register_shifts', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id');
            $t->unsignedBigInteger('legacy_pos_register_id')->nullable();
            $t->unsignedBigInteger('terminal_id')->nullable();
            $t->unsignedBigInteger('opened_by_user_id');
            $t->unsignedBigInteger('assigned_cashier_id');
            $t->unsignedBigInteger('closed_by_user_id')->nullable();
            $t->unsignedBigInteger('approved_by_user_id')->nullable();
            $t->unsignedBigInteger('currency_id')->nullable();
            $t->string('status', 32)->default('open');
            $t->string('active_terminal_lock', 128)->nullable();
            $t->string('active_cashier_lock', 128)->nullable();
            $t->decimal('opening_float', 15, 2)->default(0);
            $t->decimal('expected_cash_sales', 15, 2)->default(0);
            $t->decimal('expected_cash_refunds', 15, 2)->default(0);
            $t->decimal('expected_cash_in', 15, 2)->default(0);
            $t->decimal('expected_cash_out', 15, 2)->default(0);
            $t->decimal('expected_closing_cash', 15, 2)->default(0);
            $t->decimal('counted_closing_cash', 15, 2)->nullable();
            $t->decimal('cash_variance', 15, 2)->nullable();
            $t->boolean('is_blind_close')->default(false);
            $t->json('method_totals_snapshot')->nullable();
            $t->text('opening_notes')->nullable();
            $t->text('closing_notes')->nullable();
            $t->text('approval_notes')->nullable();
            $t->timestamp('opened_at')->nullable();
            $t->timestamp('closed_at')->nullable();
            $t->timestamp('reconciled_at')->nullable();
            $t->timestamps();
            $t->unique('active_terminal_lock', 'prs_active_terminal_lock_unique');
            $t->unique('active_cashier_lock', 'prs_active_cashier_lock_unique');
        });
        Schema::create('cash_counts', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id');
            $t->unsignedBigInteger('shift_id')->nullable();
            $t->unsignedBigInteger('currency_id')->nullable();
            $t->string('context', 40);
            $t->string('reference_type', 40)->nullable();
            $t->unsignedBigInteger('reference_id')->nullable();
            $t->decimal('total_amount', 15, 2)->default(0);
            $t->bigInteger('total_minor')->default(0);
            $t->unsignedBigInteger('counted_by_user_id');
            $t->string('notes', 500)->nullable();
            $t->timestamp('counted_at')->nullable();
            $t->timestamps();
        });
        Schema::create('cash_count_items', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('cash_count_id');
            $t->unsignedBigInteger('denomination_id')->nullable();
            $t->decimal('denomination_value', 15, 2);
            $t->unsignedBigInteger('value_minor');
            $t->string('denomination_type', 16)->default('note');
            $t->unsignedInteger('quantity');
            $t->decimal('subtotal', 15, 2);
            $t->unsignedBigInteger('subtotal_minor');
            $t->timestamps();
        });
        Schema::create('cash_drawer_movements', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id');
            $t->unsignedBigInteger('shift_id');
            $t->unsignedBigInteger('actor_user_id');
            $t->string('movement_type', 40);
            $t->string('direction', 8);
            $t->decimal('amount', 15, 2);
            $t->unsignedBigInteger('amount_minor');
            $t->decimal('tendered_amount', 15, 2)->nullable();
            $t->decimal('change_amount', 15, 2)->nullable();
            $t->string('reference_type', 40)->nullable();
            $t->unsignedBigInteger('reference_id')->nullable();
            $t->string('reason_code', 50)->nullable();
            $t->string('reason', 500)->nullable();
            $t->string('idempotency_key', 128)->nullable();
            $t->string('payload_hash', 64)->nullable();
            $t->unsignedBigInteger('cash_count_id')->nullable();
            $t->timestamp('occurred_at')->nullable();
            $t->timestamps();
            $t->unique(['tenant_id', 'actor_user_id', 'idempotency_key'], 'cdm_tenant_actor_idem_unique');
        });
        Schema::create('cash_drawer_devices', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id');
            $t->unsignedBigInteger('terminal_id');
            $t->string('name', 100);
            $t->string('drawer_mode', 24)->default('hybrid');
            $t->string('connection_type', 24)->default('none');
            $t->string('transport', 24)->default('none');
            $t->string('host', 191)->nullable();
            $t->unsignedSmallInteger('port')->nullable();
            $t->string('printer_identifier', 191)->nullable();
            $t->string('paper_width', 16)->default('80mm');
            $t->unsignedTinyInteger('drawer_kick_pin')->default(2);
            $t->unsignedSmallInteger('pulse_on_ms')->default(100);
            $t->unsignedSmallInteger('pulse_off_ms')->default(500);
            $t->string('escpos_hex_override', 64)->nullable();
            $t->boolean('auto_open_on_cash_sale')->default(false);
            $t->boolean('auto_open_on_refund')->default(false);
            $t->boolean('auto_open_on_cash_in_out')->default(false);
            $t->string('last_health_status', 32)->nullable();
            $t->timestamp('last_health_checked_at')->nullable();
            $t->string('last_error', 500)->nullable();
            $t->timestamps();
            $t->unique(['tenant_id', 'terminal_id'], 'cdd_tenant_terminal_unique');
        });
        Schema::create('cash_drawer_events', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id');
            $t->unsignedBigInteger('shift_id')->nullable();
            $t->unsignedBigInteger('terminal_id')->nullable();
            $t->unsignedBigInteger('device_id')->nullable();
            $t->unsignedBigInteger('actor_user_id');
            $t->string('trigger_type', 32);
            $t->string('execution_mode', 24);
            $t->string('status', 32);
            $t->string('reference_type', 40)->nullable();
            $t->unsignedBigInteger('reference_id')->nullable();
            $t->string('reason', 500)->nullable();
            $t->string('error_message', 500)->nullable();
            $t->string('idempotency_key', 128)->nullable();
            $t->string('payload_hash', 64)->nullable();
            $t->timestamp('occurred_at')->nullable();
            $t->timestamps();
        });

        DB::table('currencies')->insert([
            'name' => 'US Dollar',
            'code' => 'USD',
            'symbol' => '$',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createUserWithoutTenant(?string $tenantId = null): User
    {
        $user = User::withoutGlobalScopes()->create([
            'first_name' => 'NoTenant',
            'last_name' => 'Actor',
            'email' => 'notenant.' . Str::lower(Str::random(8)) . '@test.local',
            'password' => Hash::make('secret123'),
            'tenant_id' => $tenantId,
            'status' => 1,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
        // Bypass Multitenantable::saving() if an earlier actingAs() user is still bound on Auth
        DB::table('users')->where('id', $user->id)->update(['tenant_id' => $tenantId]);
        $user = User::withoutGlobalScopes()->findOrFail($user->id);
        $user->assignRole($this->adminRole);

        $this->assertSame($tenantId, $user->tenant_id);

        return $user;
    }

    private function createSecondaryWarehouse(array $overrides = []): Warehouse
    {
        $wh = Warehouse::withoutGlobalScopes()->create(array_merge([
            'tenant_id' => $this->tenantA,
            'store_id' => $this->storeA->id,
            'name' => 'Extra Warehouse ' . Str::random(4),
            'phone' => '113',
            'country' => 'US',
            'city' => 'NY',
            'email' => 'extra.' . Str::lower(Str::random(6)) . '@a.local',
            'status' => true,
        ], array_diff_key($overrides, ['pos_enabled' => true])));

        if (array_key_exists('pos_enabled', $overrides)) {
            DB::table('warehouses')
                ->where('id', $wh->id)
                ->update(['pos_enabled' => (bool) $overrides['pos_enabled']]);
            $wh = $wh->fresh();
        }

        return $wh;
    }

    private function buildSaleUpdatePayload(Sale $sale, int $saleItemId, array $overrides = []): array
    {
        $payload = [
            'date' => '2026-12-26',
            'customer_id' => $sale->customer_id,
            'warehouse_id' => $sale->warehouse_id,
            'tax_rate' => 0,
            'discount' => 0,
            'shipping' => 0,
            'grand_total' => 50,
            'status' => Sale::COMPLETED,
            'payment_status' => Sale::PAID,
            'note' => 'Audit test update',
            'sale_items' => [
                [
                    'sale_item_id' => $saleItemId,
                    'product_id' => $this->productA->id,
                    'product_price' => 25,
                    'net_unit_price' => 25,
                    'tax_type' => 1,
                    'tax_value' => 0,
                    'tax_amount' => 0,
                    'discount_type' => 2,
                    'discount_value' => 0,
                    'discount_amount' => 0,
                    'sale_unit' => $this->unitA->id,
                    'quantity' => 2,
                    'sub_total' => 50,
                ],
            ],
            'payment_details' => [
                ['payment_type' => $this->cashMethodA->id, 'amount' => 50],
            ],
        ];

        return array_merge($payload, $overrides);
    }

    public function test_shift_enabled_pos_register_entry_ignores_assigned_cashier_id_and_validates_terminal(): void
    {
        $this->createShiftTables();

        // Reject foreign terminal & mismatched warehouse
        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/register-entry', [
                'cash_in_hand' => 150,
                'terminal_id' => $this->terminalB->id,
            ])
            ->assertStatus(422);

        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/register-entry', [
                'cash_in_hand' => 150,
                'terminal_id' => $this->terminalA->id,
                'warehouse_id' => $this->warehouseA2->id,
            ])
            ->assertStatus(422);

        // Shift-enabled entry ignores client-supplied assigned_cashier_id and binds shift to actor
        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/register-entry', [
                'cash_in_hand' => 300,
                'notes' => 'Shift open A',
                'terminal_id' => $this->terminalA->id,
                'warehouse_id' => $this->warehouseA->id,
                'assigned_cashier_id' => $this->adminB->id,
                'tenant_id' => $this->tenantB,
            ])
            ->assertStatus(200);

        $shift = PosRegisterShift::withoutGlobalScopes()->firstOrFail();
        $this->assertSame($this->tenantA, $shift->tenant_id);
        $this->assertSame($this->adminA->id, (int) $shift->opened_by_user_id);
        $this->assertSame($this->adminA->id, (int) $shift->assigned_cashier_id);
        $this->assertSame($this->terminalA->id, (int) $shift->terminal_id);
        $this->assertSame(300.0, (float) $shift->opening_float);

        // Close shift through POSRegisterAPIController::closeRegister()
        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/register-close', [
                'cash_in_hand_while_closing' => 300,
                'notes' => 'Shift close A',
            ])
            ->assertStatus(200);

        $this->assertNotNull($shift->fresh()->closed_at);
        $this->assertSame(300.0, (float) $shift->fresh()->counted_closing_cash);
    }

    public function test_terminal_resolution_multi_warehouse_store_wide_fallback_and_inactive_reg01_b2a_high_01_02(): void
    {
        $this->createShiftTables();
        $shiftService = app(CashDrawerShiftService::class);

        // 1. Multi-warehouse terminal selection: terminalA (default, warehouseA) + terminalA2 (non-default, warehouseA2)
        $terminalA2 = PosRegisterTerminal::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA,
            'name' => 'Secondary Terminal A2',
            'code' => 'REG-A2',
            'warehouse_id' => $this->warehouseA2->id,
            'is_active' => true,
            'is_default' => false,
        ]);

        $openResp = $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/pos-shifts/open', [
                'warehouse_id' => $this->warehouseA2->id,
                'opening_float' => 100,
            ])
            ->assertStatus(200);
        $shiftId = (int) $openResp->json('data.id');
        $shift = PosRegisterShift::withoutGlobalScopes()->findOrFail($shiftId);
        $this->assertSame($terminalA2->id, (int) $shift->terminal_id);

        $this->actingAs($this->adminA, 'sanctum')
            ->postJson("/api/pos-shifts/{$shiftId}/close", [
                'counted_closing_cash' => 100,
            ])
            ->assertStatus(200);

        // Same behavior via /api/register-entry without terminal_id
        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/register-entry', [
                'cash_in_hand' => 120,
                'warehouse_id' => $this->warehouseA2->id,
            ])
            ->assertStatus(200);
        $latestShift = PosRegisterShift::withoutGlobalScopes()->latest('id')->firstOrFail();
        $this->assertSame($terminalA2->id, (int) $latestShift->terminal_id);
        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/register-close', ['cash_in_hand_while_closing' => 120])
            ->assertStatus(200);

        // 2. Store-wide terminal fallback when no warehouse-specific terminal exists for warehouseA2
        $terminalA2->delete();
        $storeWideTerminal = PosRegisterTerminal::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA,
            'name' => 'Store-wide Fallback Terminal',
            'code' => 'REG-SW',
            'warehouse_id' => null,
            'is_active' => true,
            'is_default' => false,
        ]);

        $swResp = $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/pos-shifts/open', [
                'warehouse_id' => $this->warehouseA2->id,
                'opening_float' => 150,
            ])
            ->assertStatus(200);
        $swShiftId = (int) $swResp->json('data.id');
        $this->assertSame($storeWideTerminal->id, (int) PosRegisterShift::withoutGlobalScopes()->findOrFail($swShiftId)->terminal_id);

        $this->actingAs($this->adminA, 'sanctum')
            ->postJson("/api/pos-shifts/{$swShiftId}/close", ['counted_closing_cash' => 150])
            ->assertStatus(200);

        // Also when store-wide terminal is default
        $this->terminalA->update(['is_default' => false]);
        $storeWideTerminal->update(['is_default' => true]);
        $this->assertSame(
            $storeWideTerminal->id,
            $shiftService->resolveOrCreateDefaultTerminal($this->tenantA, $this->warehouseA2->id)->id
        );
        $this->terminalA->update(['is_default' => true]);

        // 3. Wrong-warehouse default rejection: only terminalA (bound to warehouseA) exists
        $storeWideTerminal->delete();
        $openCountBefore = PosRegisterShift::withoutGlobalScopes()->count();
        $registerCountBefore = POSRegister::withoutGlobalScopes()->count();

        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/pos-shifts/open', [
                'warehouse_id' => $this->warehouseA2->id,
                'opening_float' => 100,
            ])
            ->assertStatus(422)
            ->assertJsonFragment(['message' => 'No compatible active POS register terminal is available for the selected warehouse.']);

        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/register-entry', [
                'cash_in_hand' => 100,
                'warehouse_id' => $this->warehouseA2->id,
            ])
            ->assertStatus(422)
            ->assertJsonFragment(['message' => 'No compatible active POS register terminal is available for the selected warehouse.']);

        $this->assertSame(1, PosRegisterTerminal::withoutGlobalScopes()->where('tenant_id', $this->tenantA)->count());
        $this->assertNull(PosRegisterTerminal::withoutGlobalScopes()->where('tenant_id', $this->tenantA)->where('code', 'REG-01')->first());
        $this->assertSame($openCountBefore, PosRegisterShift::withoutGlobalScopes()->count());
        $this->assertSame($registerCountBefore, POSRegister::withoutGlobalScopes()->count());

        // 4. Inactive REG-01 behavior: must fail 422, never reactivate REG-01, never hit prt_tenant_code_unique
        $this->terminalA->delete();
        $inactiveReg01 = PosRegisterTerminal::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA,
            'name' => 'Main Register',
            'code' => 'REG-01',
            'warehouse_id' => $this->warehouseA->id,
            'is_active' => false,
            'is_default' => true,
        ]);

        try {
            $shiftService->resolveOrCreateDefaultTerminal($this->tenantA);
            $this->fail('Expected UnprocessableEntityHttpException when only REG-01 is inactive.');
        } catch (UnprocessableEntityHttpException $e) {
            $this->assertSame('No active POS register terminal is available for this store.', $e->getMessage());
        }

        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/register-entry', ['cash_in_hand' => 100])
            ->assertStatus(422)
            ->assertJsonFragment(['message' => 'No active POS register terminal is available for this store.']);

        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/pos-shifts/open', ['opening_float' => 100])
            ->assertStatus(422)
            ->assertJsonFragment(['message' => 'No active POS register terminal is available for this store.']);

        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/pos-shifts/open', [
                'warehouse_id' => $this->warehouseA->id,
                'opening_float' => 100,
            ])
            ->assertStatus(422)
            ->assertJsonFragment(['message' => 'No compatible active POS register terminal is available for the selected warehouse.']);

        $this->assertFalse((bool) $inactiveReg01->fresh()->is_active);
        $this->assertSame(1, PosRegisterTerminal::withoutGlobalScopes()->where('tenant_id', $this->tenantA)->count());

        // 5. Auto-creation when zero terminals exist + repeated calls + prt_tenant_code_unique enforcement
        $inactiveReg01->delete();
        $createdReg01 = $shiftService->resolveOrCreateDefaultTerminal($this->tenantA, $this->warehouseA->id);
        $this->assertSame('REG-01', $createdReg01->code);
        $this->assertTrue((bool) $createdReg01->is_active);
        $this->assertTrue((bool) $createdReg01->is_default);
        $this->assertSame($this->warehouseA->id, (int) $createdReg01->warehouse_id);

        $repeatedReg01 = $shiftService->resolveOrCreateDefaultTerminal($this->tenantA, $this->warehouseA->id);
        $this->assertSame($createdReg01->id, $repeatedReg01->id);
        $this->assertSame(1, PosRegisterTerminal::withoutGlobalScopes()->where('tenant_id', $this->tenantA)->count());

        // Confirm prt_tenant_code_unique constraint is actively enforced by SQLite
        $this->expectException(QueryException::class);
        PosRegisterTerminal::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA,
            'name' => 'Duplicate REG-01',
            'code' => 'REG-01',
            'warehouse_id' => $this->warehouseA->id,
            'is_active' => true,
            'is_default' => false,
        ]);
    }

    public function test_fallback_pos_register_validation_and_empty_tenant_fail_closed_b2a_med_01_02(): void
    {
        $this->assertFalse(Schema::hasTable('pos_register_shifts'));

        $inactiveTerminal = PosRegisterTerminal::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA,
            'name' => 'Inactive Terminal A',
            'code' => 'REG-INACT',
            'warehouse_id' => $this->warehouseA->id,
            'is_active' => false,
            'is_default' => false,
        ]);
        $inactiveWarehouse = $this->createSecondaryWarehouse(['status' => false]);
        $posDisabledWarehouse = $this->createSecondaryWarehouse(['pos_enabled' => false]);

        // Reject inactive terminal, mismatched warehouse, foreign warehouse, inactive warehouse, POS-disabled warehouse
        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/register-entry', [
                'cash_in_hand' => 100,
                'terminal_id' => $inactiveTerminal->id,
            ])
            ->assertStatus(422);

        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/register-entry', [
                'cash_in_hand' => 100,
                'terminal_id' => $this->terminalA->id,
                'warehouse_id' => $this->warehouseA2->id,
            ])
            ->assertStatus(422);

        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/register-entry', [
                'cash_in_hand' => 100,
                'warehouse_id' => $this->warehouseB->id,
            ])
            ->assertStatus(422);

        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/register-entry', [
                'cash_in_hand' => 100,
                'warehouse_id' => $inactiveWarehouse->id,
            ])
            ->assertStatus(422);

        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/register-entry', [
                'cash_in_hand' => 100,
                'warehouse_id' => $posDisabledWarehouse->id,
            ])
            ->assertStatus(422);

        // Empty / null tenant_id actors fail closed on both entry() and closeRegister()
        foreach ([null, ''] as $emptyTenant) {
            $noTenantActor = $this->createUserWithoutTenant($emptyTenant);
            $this->actingAs($noTenantActor, 'sanctum')
                ->postJson('/api/register-entry', ['cash_in_hand' => 100])
                ->assertStatus(422)
                ->assertJsonFragment(['message' => 'Active store tenant context is required.']);

            $this->actingAs($noTenantActor, 'sanctum')
                ->postJson('/api/register-close', ['cash_in_hand_while_closing' => 100])
                ->assertStatus(422)
                ->assertJsonFragment(['message' => 'Active store tenant context is required.']);
        }

        $this->assertSame(
            0,
            POSRegister::withoutGlobalScopes()
                ->where(fn ($q) => $q->whereNull('tenant_id')->orWhere('tenant_id', ''))
                ->count()
        );

        // Exercise pr_active_user_lock_unique + conflict + close/reopen
        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/register-entry', [
                'cash_in_hand' => 100,
                'terminal_id' => $this->terminalA->id,
                'warehouse_id' => $this->warehouseA->id,
            ])
            ->assertStatus(200);

        $openReg = POSRegister::withoutGlobalScopes()->latest('id')->firstOrFail();
        $this->assertSame("{$this->tenantA}:{$this->adminA->id}", $openReg->active_user_lock);

        try {
            POSRegister::withoutGlobalScopes()->create([
                'tenant_id' => $this->tenantA,
                'user_id' => $this->adminA->id,
                'cash_in_hand' => 50,
                'active_user_lock' => "{$this->tenantA}:{$this->adminA->id}",
            ]);
            $this->fail('Expected QueryException for duplicate pr_active_user_lock_unique.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('UNIQUE', strtoupper($e->getMessage()));
        }

        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/register-entry', ['cash_in_hand' => 100])
            ->assertStatus(409);

        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/register-close', ['cash_in_hand_while_closing' => 100])
            ->assertStatus(200);

        $this->assertNull($openReg->fresh()->active_user_lock);
        $this->assertNotNull($openReg->fresh()->closed_at);
    }

    public function test_shift_enabled_pos_register_and_pos_shifts_endpoints_b2a_med_01_02(): void
    {
        $this->createShiftTables();

        $inactiveTerminal = PosRegisterTerminal::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA,
            'name' => 'Inactive Terminal A',
            'code' => 'REG-INACT',
            'warehouse_id' => $this->warehouseA->id,
            'is_active' => false,
            'is_default' => false,
        ]);
        $inactiveWarehouse = $this->createSecondaryWarehouse(['status' => false]);
        $posDisabledWarehouse = $this->createSecondaryWarehouse(['pos_enabled' => false]);

        // Part 1: Shift-enabled /api/register-entry & /api/register-close validation + fail-closed + dual-write
        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/register-entry', [
                'cash_in_hand' => 100,
                'warehouse_id' => $this->warehouseB->id,
            ])
            ->assertStatus(422);

        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/register-entry', [
                'cash_in_hand' => 100,
                'warehouse_id' => $inactiveWarehouse->id,
            ])
            ->assertStatus(422);

        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/register-entry', [
                'cash_in_hand' => 100,
                'warehouse_id' => $posDisabledWarehouse->id,
            ])
            ->assertStatus(422);

        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/register-entry', [
                'cash_in_hand' => 100,
                'terminal_id' => $inactiveTerminal->id,
            ])
            ->assertStatus(422);

        foreach ([null, ''] as $emptyTenant) {
            $noTenantActor = $this->createUserWithoutTenant($emptyTenant);
            $this->actingAs($noTenantActor, 'sanctum')
                ->postJson('/api/register-entry', ['cash_in_hand' => 100])
                ->assertStatus(422)
                ->assertJsonFragment(['message' => 'Active store tenant context is required.']);

            $this->actingAs($noTenantActor, 'sanctum')
                ->postJson('/api/register-close', ['cash_in_hand_while_closing' => 100])
                ->assertStatus(422)
                ->assertJsonFragment(['message' => 'Active store tenant context is required.']);
        }

        $this->assertSame(
            0,
            POSRegister::withoutGlobalScopes()
                ->where(fn ($q) => $q->whereNull('tenant_id')->orWhere('tenant_id', ''))
                ->count()
        );
        $this->assertSame(
            0,
            PosRegisterShift::withoutGlobalScopes()
                ->where(fn ($q) => $q->whereNull('tenant_id')->orWhere('tenant_id', ''))
                ->count()
        );

        // Valid open & close via register-entry / register-close with dual-write & lock verification
        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/register-entry', [
                'cash_in_hand' => 250,
                'notes' => 'Shift dual-write open',
                'terminal_id' => $this->terminalA->id,
                'warehouse_id' => $this->warehouseA->id,
            ])
            ->assertStatus(200);

        $shift = PosRegisterShift::withoutGlobalScopes()->latest('id')->firstOrFail();
        $legacy = POSRegister::withoutGlobalScopes()->findOrFail((int) $shift->legacy_pos_register_id);
        $this->assertSame($shift->id, (int) $legacy->shift_id);
        $this->assertSame($this->terminalA->id, (int) $legacy->terminal_id);
        $this->assertSame("{$this->tenantA}:{$this->adminA->id}", $legacy->active_user_lock);
        $this->assertSame("term:{$this->tenantA}:{$this->terminalA->id}", $shift->active_terminal_lock);
        $this->assertSame("user:{$this->tenantA}:{$this->adminA->id}", $shift->active_cashier_lock);

        // Exercise prs_active_terminal_lock_unique and prs_active_cashier_lock_unique at SQLite DB level
        try {
            PosRegisterShift::withoutGlobalScopes()->create([
                'tenant_id' => $this->tenantA,
                'terminal_id' => $this->terminalA->id,
                'opened_by_user_id' => $this->adminA->id,
                'assigned_cashier_id' => $this->adminA->id,
                'status' => PosRegisterShift::STATUS_OPEN,
                'active_terminal_lock' => $shift->active_terminal_lock,
                'opening_float' => 10,
                'opened_at' => now(),
            ]);
            $this->fail('Expected QueryException for duplicate prs_active_terminal_lock_unique.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('UNIQUE', strtoupper($e->getMessage()));
        }

        try {
            PosRegisterShift::withoutGlobalScopes()->create([
                'tenant_id' => $this->tenantA,
                'terminal_id' => $this->terminalA->id,
                'opened_by_user_id' => $this->adminA->id,
                'assigned_cashier_id' => $this->adminA->id,
                'status' => PosRegisterShift::STATUS_OPEN,
                'active_cashier_lock' => $shift->active_cashier_lock,
                'opening_float' => 10,
                'opened_at' => now(),
            ]);
            $this->fail('Expected QueryException for duplicate prs_active_cashier_lock_unique.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('UNIQUE', strtoupper($e->getMessage()));
        }

        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/register-close', [
                'cash_in_hand_while_closing' => 250,
                'notes' => 'Shift dual-write close',
            ])
            ->assertStatus(200);

        $shift = $shift->fresh();
        $legacy = $legacy->fresh();
        $this->assertNotNull($shift->closed_at);
        $this->assertSame(250.0, (float) $shift->counted_closing_cash);
        $this->assertSame(250.0, (float) $shift->expected_closing_cash);
        $this->assertSame(0.0, (float) $shift->cash_variance);
        $this->assertNull($shift->active_terminal_lock);
        $this->assertNull($shift->active_cashier_lock);
        $this->assertNotNull($legacy->closed_at);
        $this->assertSame(250.0, (float) $legacy->cash_in_hand_while_closing);
        $this->assertSame(250.0, (float) $legacy->expected_closing_cash);
        $this->assertSame(0.0, (float) $legacy->cash_variance);
        $this->assertNull($legacy->active_user_lock);

        // Part 2: /api/pos-shifts/open & /api/pos-shifts/{id}/close
        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/pos-shifts/open', [
                'warehouse_id' => $this->warehouseB->id,
                'opening_float' => 100,
            ])
            ->assertStatus(422);

        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/pos-shifts/open', [
                'warehouse_id' => $inactiveWarehouse->id,
                'opening_float' => 100,
            ])
            ->assertStatus(422);

        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/pos-shifts/open', [
                'warehouse_id' => $posDisabledWarehouse->id,
                'opening_float' => 100,
            ])
            ->assertStatus(422);

        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/pos-shifts/open', [
                'terminal_id' => $inactiveTerminal->id,
                'opening_float' => 100,
            ])
            ->assertStatus(422);

        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/pos-shifts/open', [
                'terminal_id' => $this->terminalA->id,
                'warehouse_id' => $this->warehouseA2->id,
                'opening_float' => 100,
            ])
            ->assertStatus(422);

        // Same-tenant active POS-enabled warehouse: forces assigned_cashier_id to actor despite injection
        $openResp = $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/pos-shifts/open', [
                'warehouse_id' => $this->warehouseA->id,
                'terminal_id' => $this->terminalA->id,
                'opening_float' => 400,
                'assigned_cashier_id' => $this->adminB->id,
                'tenant_id' => $this->tenantB,
            ])
            ->assertStatus(200);

        $openedShiftId = (int) $openResp->json('data.id');
        $openedShift = PosRegisterShift::withoutGlobalScopes()->findOrFail($openedShiftId);
        $this->assertSame($this->tenantA, $openedShift->tenant_id);
        $this->assertSame($this->adminA->id, (int) $openedShift->assigned_cashier_id);
        $this->assertSame($this->adminA->id, (int) $openedShift->opened_by_user_id);

        $this->actingAs($this->adminA, 'sanctum')
            ->postJson("/api/pos-shifts/{$openedShiftId}/close", [
                'counted_closing_cash' => 400,
                'closing_notes' => 'Closed via pos-shifts endpoint',
            ])
            ->assertStatus(200);

        $this->assertNotNull($openedShift->fresh()->closed_at);
        $this->assertSame(400.0, (float) $openedShift->fresh()->counted_closing_cash);
        $this->assertNull($openedShift->fresh()->active_terminal_lock);
        $this->assertNull($openedShift->fresh()->active_cashier_lock);

        // Omitted warehouse behavior on /api/pos-shifts/open
        $omittedResp = $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/pos-shifts/open', [
                'opening_float' => 50,
            ])
            ->assertStatus(200);

        $omittedShiftId = (int) $omittedResp->json('data.id');
        $omittedShift = PosRegisterShift::withoutGlobalScopes()->findOrFail($omittedShiftId);
        $this->assertSame($this->terminalA->id, (int) $omittedShift->terminal_id);

        $this->actingAs($this->adminA, 'sanctum')
            ->postJson("/api/pos-shifts/{$omittedShiftId}/close", [
                'counted_closing_cash' => 50,
            ])
            ->assertStatus(200);
        $this->assertNotNull($omittedShift->fresh()->closed_at);
    }

    public function test_sale_update_audit_reason_normalization_and_validation_b2a_med_06(): void
    {
        $saleResp = $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/sales', [
                'date' => '2026-12-26',
                'customer_id' => $this->customerA->id,
                'warehouse_id' => $this->warehouseA->id,
                'tax_rate' => 0,
                'discount' => 0,
                'shipping' => 0,
                'grand_total' => 50,
                'status' => Sale::COMPLETED,
                'payment_status' => Sale::PAID,
                'sale_items' => [
                    [
                        'product_id' => $this->productA->id,
                        'product_price' => 25,
                        'net_unit_price' => 25,
                        'tax_type' => 1,
                        'tax_value' => 0,
                        'tax_amount' => 0,
                        'discount_type' => 2,
                        'discount_value' => 0,
                        'discount_amount' => 0,
                        'sale_unit' => $this->unitA->id,
                        'quantity' => 2,
                        'sub_total' => 50,
                    ],
                ],
                'payment_details' => [
                    ['payment_type' => $this->cashMethodA->id, 'amount' => 50],
                ],
            ])
            ->assertStatus(201);

        $sale = Sale::withoutGlobalScopes()->with('saleItems')->findOrFail((int) $saleResp->json('data.id'));
        $saleItemId = (int) $sale->saleItems->first()->id;

        $assertAuditEntry = function (string $expectedReason, int $expectedTotalCount) use ($sale): void {
            $logs = LifecycleAuditLog::where('entity_type', 'sale')
                ->where('entity_id', (string) $sale->id)
                ->orderBy('id')
                ->get();

            $this->assertCount($expectedTotalCount, $logs);
            $latest = $logs->last();
            $this->assertNotNull($latest);
            $this->assertSame($this->tenantA, $latest->tenant_id);
            $this->assertSame($this->storeA->id, (int) $latest->store_id);
            $this->assertSame($this->adminA->id, (int) $latest->actor_user_id);
            $this->assertSame('correct', $latest->action);
            $this->assertSame($expectedReason, $latest->reason);
        };

        // 1. Normal reason persisted verbatim
        $this->actingAs($this->adminA, 'sanctum')
            ->putJson("/api/sales/{$sale->id}", $this->buildSaleUpdatePayload($sale, $saleItemId, [
                'reason' => 'Customer requested invoice item adjustment',
            ]))
            ->assertStatus(200);
        $assertAuditEntry('Customer requested invoice item adjustment', 1);

        // 2. Leading/trailing whitespace trimmed before persistence
        $this->actingAs($this->adminA, 'sanctum')
            ->putJson("/api/sales/{$sale->id}", $this->buildSaleUpdatePayload($sale, $saleItemId, [
                'reason' => "  Trimmed audit reason\t\n ",
            ]))
            ->assertStatus(200);
        $assertAuditEntry('Trimmed audit reason', 2);

        // 3. Missing reason key -> default
        $this->actingAs($this->adminA, 'sanctum')
            ->putJson("/api/sales/{$sale->id}", $this->buildSaleUpdatePayload($sale, $saleItemId))
            ->assertStatus(200);
        $assertAuditEntry('Sale controlled correction', 3);

        // 4. Null reason -> default
        $this->actingAs($this->adminA, 'sanctum')
            ->putJson("/api/sales/{$sale->id}", $this->buildSaleUpdatePayload($sale, $saleItemId, [
                'reason' => null,
            ]))
            ->assertStatus(200);
        $assertAuditEntry('Sale controlled correction', 4);

        // 5. Blank/whitespace-only reason -> default
        $this->actingAs($this->adminA, 'sanctum')
            ->putJson("/api/sales/{$sale->id}", $this->buildSaleUpdatePayload($sale, $saleItemId, [
                'reason' => '   ',
            ]))
            ->assertStatus(200);
        $assertAuditEntry('Sale controlled correction', 5);

        // 6. Max-length (500 chars) accepted & persisted
        $maxReason = str_repeat('a', 500);
        $this->actingAs($this->adminA, 'sanctum')
            ->putJson("/api/sales/{$sale->id}", $this->buildSaleUpdatePayload($sale, $saleItemId, [
                'reason' => $maxReason,
            ]))
            ->assertStatus(200);
        $assertAuditEntry($maxReason, 6);

        // 7. Over-limit (501 chars) rejected 422 without creating audit log
        $overLimitResp = $this->actingAs($this->adminA, 'sanctum')
            ->putJson("/api/sales/{$sale->id}", $this->buildSaleUpdatePayload($sale, $saleItemId, [
                'reason' => str_repeat('b', 501),
            ]))
            ->assertStatus(422)
            ->assertJson(['success' => false]);
        $this->assertStringContainsString('reason', strtolower((string) $overLimitResp->json('message')));

        // 8. Non-string reason rejected 422 rather than TypeError/skipped audit log
        $nonStringResp = $this->actingAs($this->adminA, 'sanctum')
            ->putJson("/api/sales/{$sale->id}", $this->buildSaleUpdatePayload($sale, $saleItemId, [
                'reason' => ['tamper'],
            ]))
            ->assertStatus(422)
            ->assertJson(['success' => false]);
        $this->assertStringContainsString('reason', strtolower((string) $nonStringResp->json('message')));

        $this->assertSame(
            6,
            LifecycleAuditLog::where('entity_type', 'sale')
                ->where('entity_id', (string) $sale->id)
                ->count()
        );
    }
}
