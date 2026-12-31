<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckPlanFeature;
use App\Http\Middleware\CheckSubscription;
use App\Http\Middleware\EnsureSubscriptionAccountOwner;
use App\Models\BaseUnit;
use App\Models\CashDrawerMovement;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\MainProduct;
use App\Models\ManageStock;
use App\Models\POSRegister;
use App\Models\PaymentMethod;
use App\Models\PosRegisterShift;
use App\Models\PosRegisterTerminal;
use App\Models\Product;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleReturn;
use App\Models\Setting;
use App\Models\Store;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Repositories\SaleReturnRepository;
use App\Services\CashDrawer\DenominationService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Tests\TestCase;

class Phase1GateBHigh03SaleReturnPaymentMethodSecurityTest extends TestCase
{
    private string $tenantA = 'high03_tenant_a';
    private string $tenantB = 'high03_tenant_b';

    private User $adminA;
    private User $adminB;
    private User $superAdminNull;
    private User $superAdminTenantA;

    private Warehouse $warehouseA;
    private Warehouse $warehouseB;
    private Customer $customerA;
    private Customer $customerB;
    private Unit $unitA;
    private Unit $unitB;
    private Product $productA;
    private Product $productB;

    private PaymentMethod $cashMethodA;
    private PaymentMethod $cardMethodA;
    private PaymentMethod $cashMethodB;
    private PaymentMethod $cardMethodB;

    private PosRegisterShift $shiftA;
    private PosRegisterShift $shiftB;

    protected function setUp(): void
    {
        parent::setUp();

        if (
            DB::connection()->getDriverName() !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:'
        ) {
            $this->fail('HIGH-03 regression tests must run strictly against isolated SQLite :memory:.');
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
        Schema::create('currencies', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
            $t->string('code');
            $t->string('symbol');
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
            $t->boolean('is_system_preset')->default(false);
            $t->boolean('is_active')->default(true);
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
        Schema::create('base_units', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->string('name');
            $t->boolean('is_default')->default(false);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('units', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->string('name');
            $t->string('short_name')->nullable();
            $t->unsignedBigInteger('base_unit')->nullable();
            $t->boolean('is_active')->default(true);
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
            $t->integer('payment_status')->default(1);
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
            $t->string('active_terminal_lock', 128)->nullable()->unique('prs_active_terminal_lock_unique');
            $t->string('active_cashier_lock', 128)->nullable()->unique('prs_active_cashier_lock_unique');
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

        $usd = Currency::create(['name' => 'United States Dollar', 'code' => 'USD', 'symbol' => '$']);

        DB::table('tenants')->insert([
            ['id' => $this->tenantA, 'store_id' => '1', 'data' => '{}', 'created_at' => now(), 'updated_at' => now()],
            ['id' => $this->tenantB, 'store_id' => '2', 'data' => '{}', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $adminRole = Role::withoutGlobalScopes()->create([
            'name' => Role::ADMIN,
            'display_name' => 'Admin',
            'guard_name' => 'web',
        ]);
        $superAdminRole = Role::withoutGlobalScopes()->create([
            'name' => Role::SUPER_ADMIN,
            'display_name' => 'Super Admin',
            'guard_name' => 'web',
        ]);

        $permNames = [
            'manage_setting',
            'create_sale', 'edit_sale', 'view_sale', 'manage_sale',
            'create_sale_return', 'edit_sale_return', 'view_sale_return', 'manage_sale_return',
            'view_pos_screen', 'manage_pos_screen',
            'view_all_pos_shifts', 'approve_shift_reconciliation', 'record_cash_drawer_in_out', 'open_cash_drawer_manual',
            'view_sales_reports', 'manage_reports',
        ];
        foreach ($permNames as $permName) {
            $perm = Permission::create([
                'name' => $permName,
                'display_name' => $permName,
                'guard_name' => 'web',
            ]);
            $adminRole->givePermissionTo($perm);
            $superAdminRole->givePermissionTo($perm);
        }

        $this->adminA = User::withoutGlobalScopes()->create([
            'first_name' => 'Admin',
            'last_name' => 'A',
            'email' => "high03.a.{$suffix}@test.local",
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
            'email' => "high03.b.{$suffix}@test.local",
            'password' => Hash::make('secret123'),
            'tenant_id' => $this->tenantB,
            'status' => 1,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
        $this->adminB->assignRole($adminRole);

        $this->superAdminNull = User::withoutGlobalScopes()->create([
            'first_name' => 'Super',
            'last_name' => 'Null',
            'email' => "high03.sa.null.{$suffix}@test.local",
            'password' => Hash::make('secret123'),
            'tenant_id' => null,
            'status' => 1,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
        $this->superAdminNull->assignRole($superAdminRole);

        $this->superAdminTenantA = User::withoutGlobalScopes()->create([
            'first_name' => 'Super',
            'last_name' => 'TenantA',
            'email' => "high03.sa.a.{$suffix}@test.local",
            'password' => Hash::make('secret123'),
            'tenant_id' => $this->tenantA,
            'status' => 1,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
        $this->superAdminTenantA->assignRole($superAdminRole);

        $storeA = Store::create([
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
            ['user_id' => $this->adminA->id, 'store_id' => $storeA->id, 'created_at' => now(), 'updated_at' => now()],
            ['user_id' => $this->adminB->id, 'store_id' => $storeB->id, 'created_at' => now(), 'updated_at' => now()],
            ['user_id' => $this->superAdminTenantA->id, 'store_id' => $storeA->id, 'created_at' => now(), 'updated_at' => now()],
        ]);

        Setting::withoutGlobalScopes()->insert([
            ['tenant_id' => $this->tenantA, 'key' => 'currency', 'value' => (string) $usd->id],
            ['tenant_id' => $this->tenantA, 'key' => 'sale_code', 'value' => 'SA'],
            ['tenant_id' => $this->tenantA, 'key' => 'sale_return_code', 'value' => 'SR'],
            ['tenant_id' => $this->tenantA, 'key' => 'pos_cash_drawer_enabled', 'value' => 'true'],
            ['tenant_id' => $this->tenantB, 'key' => 'currency', 'value' => (string) $usd->id],
            ['tenant_id' => $this->tenantB, 'key' => 'sale_code', 'value' => 'SA'],
            ['tenant_id' => $this->tenantB, 'key' => 'sale_return_code', 'value' => 'SR'],
            ['tenant_id' => $this->tenantB, 'key' => 'pos_cash_drawer_enabled', 'value' => 'true'],
        ]);

        $this->warehouseA = Warehouse::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA,
            'store_id' => $storeA->id,
            'name' => 'Warehouse A',
            'status' => true,
            'pos_enabled' => true,
        ]);
        $this->warehouseB = Warehouse::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantB,
            'store_id' => $storeB->id,
            'name' => 'Warehouse B',
            'status' => true,
            'pos_enabled' => true,
        ]);

        $this->customerA = Customer::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA,
            'name' => 'Customer A',
            'is_active' => true,
        ]);
        $this->customerB = Customer::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantB,
            'name' => 'Customer B',
            'is_active' => true,
        ]);

        $baseUnitA = BaseUnit::withoutGlobalScopes()->create(['tenant_id' => $this->tenantA, 'name' => 'Piece A']);
        $this->unitA = Unit::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA,
            'name' => 'Pc A',
            'short_name' => 'pc',
            'base_unit' => $baseUnitA->id,
        ]);
        $baseUnitB = BaseUnit::withoutGlobalScopes()->create(['tenant_id' => $this->tenantB, 'name' => 'Piece B']);
        $this->unitB = Unit::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantB,
            'name' => 'Pc B',
            'short_name' => 'pc',
            'base_unit' => $baseUnitB->id,
        ]);

        $this->productA = Product::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA,
            'name' => 'Widget A',
            'code' => "WA_{$suffix}",
            'product_cost' => 10,
            'product_price' => 25,
            'product_unit' => $baseUnitA->id,
            'purchase_unit' => $this->unitA->id,
            'sale_unit' => $this->unitA->id,
            'is_active' => true,
        ]);
        ManageStock::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA,
            'warehouse_id' => $this->warehouseA->id,
            'product_id' => $this->productA->id,
            'quantity' => 100,
            'alert' => 5,
        ]);

        $this->productB = Product::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantB,
            'name' => 'Widget B',
            'code' => "WB_{$suffix}",
            'product_cost' => 10,
            'product_price' => 30,
            'product_unit' => $baseUnitB->id,
            'purchase_unit' => $this->unitB->id,
            'sale_unit' => $this->unitB->id,
            'is_active' => true,
        ]);
        ManageStock::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantB,
            'warehouse_id' => $this->warehouseB->id,
            'product_id' => $this->productB->id,
            'quantity' => 100,
            'alert' => 5,
        ]);

        $this->cashMethodA = PaymentMethod::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA,
            'name' => 'Cash',
            'status' => true,
            'drawer_impact_type' => PaymentMethod::IMPACT_CASH,
        ]);
        $this->cardMethodA = PaymentMethod::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA,
            'name' => 'Card',
            'status' => true,
            'drawer_impact_type' => PaymentMethod::IMPACT_NON_CASH,
        ]);
        $this->cashMethodB = PaymentMethod::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantB,
            'name' => 'Cash',
            'status' => true,
            'drawer_impact_type' => PaymentMethod::IMPACT_CASH,
        ]);
        $this->cardMethodB = PaymentMethod::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantB,
            'name' => 'Bank Transfer',
            'status' => true,
            'drawer_impact_type' => PaymentMethod::IMPACT_NON_CASH,
        ]);

        $terminalA = PosRegisterTerminal::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA,
            'name' => 'Register A',
            'code' => 'REG-A1',
            'warehouse_id' => $this->warehouseA->id,
            'is_active' => true,
            'is_default' => true,
        ]);
        $terminalB = PosRegisterTerminal::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantB,
            'name' => 'Register B',
            'code' => 'REG-B1',
            'warehouse_id' => $this->warehouseB->id,
            'is_active' => true,
            'is_default' => true,
        ]);

        $legacyRegA = POSRegister::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA,
            'user_id' => $this->adminA->id,
            'cash_in_hand' => 500,
            'terminal_id' => $terminalA->id,
            'active_user_lock' => "{$this->tenantA}:{$this->adminA->id}",
        ]);
        $this->shiftA = PosRegisterShift::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA,
            'legacy_pos_register_id' => $legacyRegA->id,
            'terminal_id' => $terminalA->id,
            'opened_by_user_id' => $this->adminA->id,
            'assigned_cashier_id' => $this->adminA->id,
            'currency_id' => $usd->id,
            'status' => PosRegisterShift::STATUS_OPEN,
            'active_terminal_lock' => "term:{$this->tenantA}:{$terminalA->id}",
            'active_cashier_lock' => "user:{$this->tenantA}:{$this->adminA->id}",
            'opening_float' => 500,
            'expected_closing_cash' => 500,
            'opened_at' => now(),
        ]);
        $legacyRegA->update(['shift_id' => $this->shiftA->id]);

        $legacyRegB = POSRegister::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantB,
            'user_id' => $this->adminB->id,
            'cash_in_hand' => 500,
            'terminal_id' => $terminalB->id,
            'active_user_lock' => "{$this->tenantB}:{$this->adminB->id}",
        ]);
        $this->shiftB = PosRegisterShift::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantB,
            'legacy_pos_register_id' => $legacyRegB->id,
            'terminal_id' => $terminalB->id,
            'opened_by_user_id' => $this->adminB->id,
            'assigned_cashier_id' => $this->adminB->id,
            'currency_id' => $usd->id,
            'status' => PosRegisterShift::STATUS_OPEN,
            'active_terminal_lock' => "term:{$this->tenantB}:{$terminalB->id}",
            'active_cashier_lock' => "user:{$this->tenantB}:{$this->adminB->id}",
            'opening_float' => 500,
            'expected_closing_cash' => 500,
            'opened_at' => now(),
        ]);
        $legacyRegB->update(['shift_id' => $this->shiftB->id]);
    }

    private function createSaleForTenant(string $tenantId, ?int $paymentMethodId = null, float $qty = 4.0, float $unitPrice = 25.0): Sale
    {
        $isA = $tenantId === $this->tenantA;
        $customer = $isA ? $this->customerA : $this->customerB;
        $warehouse = $isA ? $this->warehouseA : $this->warehouseB;
        $product = $isA ? $this->productA : $this->productB;
        $unit = $isA ? $this->unitA : $this->unitB;
        $user = $isA ? $this->adminA : $this->adminB;
        $methodId = $paymentMethodId ?? ($isA ? $this->cashMethodA->id : $this->cashMethodB->id);
        $total = $qty * $unitPrice;

        $sale = Sale::withoutGlobalScopes()->create([
            'tenant_id' => $tenantId,
            'date' => now()->toDateString(),
            'customer_id' => $customer->id,
            'warehouse_id' => $warehouse->id,
            'grand_total' => $total,
            'received_amount' => $total,
            'paid_amount' => $total,
            'payment_type' => $methodId,
            'status' => Sale::COMPLETED,
            'payment_status' => Sale::PAID,
            'user_id' => $user->id,
            'reference_code' => 'SA_TEST_' . Str::upper(Str::random(6)),
        ]);

        $sale->saleItems()->create([
            'product_id' => $product->id,
            'product_price' => $unitPrice,
            'product_cost' => 10,
            'net_unit_price' => $unitPrice,
            'tax_type' => Sale::EXCLUSIVE,
            'tax_value' => 0,
            'tax_amount' => 0,
            'discount_type' => Sale::FIXED,
            'discount_value' => 0,
            'discount_amount' => 0,
            'sale_unit' => $unit->id,
            'quantity' => $qty,
            'sub_total' => $total,
        ]);

        return $sale;
    }

    private function buildReturnPayload(Sale $sale, array $overrides = []): array
    {
        $isA = $sale->tenant_id === $this->tenantA;
        $product = $isA ? $this->productA : $this->productB;
        $unit = $isA ? $this->unitA : $this->unitB;
        $qty = (float) ($overrides['item_quantity'] ?? 1);
        $unitPrice = (float) ($overrides['item_price'] ?? $product->product_price);
        $subTotal = $qty * $unitPrice;
        unset($overrides['item_quantity'], $overrides['item_price']);

        $payload = [
            'date' => now()->toDateString(),
            'sale_id' => $sale->id,
            'customer_id' => $sale->customer_id,
            'warehouse_id' => $sale->warehouse_id,
            'tax_rate' => 0,
            'discount' => 0,
            'shipping' => 0,
            'grand_total' => $subTotal,
            'status' => SaleReturn::RECEIVED,
            'payment_status' => SaleReturn::UNPAID,
            'note' => 'Regression test return',
            'sale_return_items' => [
                [
                    'product_id' => $product->id,
                    'product_price' => $unitPrice,
                    'net_unit_price' => $unitPrice,
                    'tax_type' => SaleReturn::EXCLUSIVE,
                    'tax_value' => 0,
                    'tax_amount' => 0,
                    'discount_type' => SaleReturn::FIXED,
                    'discount_value' => 0,
                    'discount_amount' => 0,
                    'sale_unit' => $unit->id,
                    'quantity' => $qty,
                    'sold_quantity' => 4,
                    'sub_total' => $subTotal,
                ],
            ],
        ];

        if (array_key_exists('sale_return_item_id', $overrides)) {
            $payload['sale_return_items'][0]['sale_return_item_id'] = $overrides['sale_return_item_id'];
            unset($overrides['sale_return_item_id']);
        }

        return array_merge($payload, $overrides);
    }

    private function assertRepositoryRejects422(callable $callback): void
    {
        try {
            $callback();
            $this->fail('Expected UnprocessableEntityHttpException (422) was not thrown.');
        } catch (UnprocessableEntityHttpException $e) {
            $this->assertSame(422, $e->getStatusCode());
        }
    }

    // -------------------------------------------------------------------------
    // 1. TENANT OWNERSHIP TESTS
    // -------------------------------------------------------------------------

    public function test_tenant_a_can_create_and_update_sale_return_with_own_cash_and_non_cash_methods_via_http_and_repository(): void
    {
        $saleA = $this->createSaleForTenant($this->tenantA, $this->cashMethodA->id, 10, 25);

        // HTTP Create with Tenant A Cash method
        $createResp = $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/sales-return', $this->buildReturnPayload($saleA, [
                'payment_type' => $this->cashMethodA->id,
                'payment_status' => SaleReturn::UNPAID,
            ]))
            ->assertStatus(201);

        $srHttpId = (int) $createResp->json('data.id');
        $srHttp = SaleReturn::withoutGlobalScopes()->with('saleReturnItems')->findOrFail($srHttpId);
        $this->assertSame($this->cashMethodA->id, (int) $srHttp->payment_type);
        $this->assertSame($this->cashMethodA->id, (int) $srHttp->refund_payment_method_id);

        // HTTP Update to Tenant A Non-Cash method
        $this->actingAs($this->adminA, 'sanctum')
            ->putJson("/api/sales-return/{$srHttpId}", $this->buildReturnPayload($saleA, [
                'sale_return_item_id' => $srHttp->saleReturnItems->first()->id,
                'payment_type' => $this->cardMethodA->id,
                'payment_status' => SaleReturn::UNPAID,
            ]))
            ->assertStatus(200);

        $srHttp->refresh();
        $this->assertSame($this->cardMethodA->id, (int) $srHttp->payment_type);
        $this->assertSame($this->cardMethodA->id, (int) $srHttp->refund_payment_method_id);

        // Direct Repository Create with Tenant A Non-Cash method
        $this->actingAs($this->adminA, 'sanctum');
        /** @var SaleReturnRepository $repo */
        $repo = app(SaleReturnRepository::class);
        $srRepo = $repo->storeSaleReturn($this->buildReturnPayload($saleA, [
            'payment_type' => $this->cardMethodA->id,
            'payment_status' => SaleReturn::UNPAID,
        ]));
        $this->assertSame($this->cardMethodA->id, (int) $srRepo->payment_type);
        $this->assertSame($this->cardMethodA->id, (int) $srRepo->refund_payment_method_id);

        // Direct Repository Update to Tenant A Cash method
        $srRepoUpdated = $repo->updateSaleReturn($this->buildReturnPayload($saleA, [
            'sale_return_item_id' => $srRepo->saleReturnItems->first()->id,
            'payment_type' => $this->cashMethodA->id,
            'payment_status' => SaleReturn::UNPAID,
        ]), $srRepo->id);
        $this->assertSame($this->cashMethodA->id, (int) $srRepoUpdated->payment_type);
        $this->assertSame($this->cashMethodA->id, (int) $srRepoUpdated->refund_payment_method_id);

        // Direct Repository updateSaleReturnCalculation to Tenant A Non-Cash method
        $srCalcUpdated = $repo->updateSaleReturnCalculation([
            'discount' => 0,
            'tax_rate' => 0,
            'shipping' => 0,
            'payment_type' => $this->cardMethodA->id,
        ], $srRepo->id);
        $this->assertSame($this->cardMethodA->id, (int) $srCalcUpdated->payment_type);
        $this->assertSame($this->cardMethodA->id, (int) $srCalcUpdated->refund_payment_method_id);
    }

    public function test_tenant_a_cannot_use_tenant_b_payment_method_on_create_or_update_via_http_and_repository(): void
    {
        $saleA = $this->createSaleForTenant($this->tenantA, $this->cashMethodA->id, 10, 25);

        // HTTP Create with Tenant B cash & non-cash methods -> 422
        foreach ([$this->cashMethodB->id, $this->cardMethodB->id] as $foreignMethodId) {
            $this->actingAs($this->adminA, 'sanctum')
                ->postJson('/api/sales-return', $this->buildReturnPayload($saleA, [
                    'payment_type' => $foreignMethodId,
                    'payment_status' => SaleReturn::PAID,
                ]))
                ->assertStatus(422)
                ->assertJson(['success' => false]);
        }
        $this->assertSame(0, SaleReturn::withoutGlobalScopes()->where('sale_id', $saleA->id)->count());
        $this->assertSame(0, CashDrawerMovement::withoutGlobalScopes()->count());

        // Seed legitimate unpaid return for update tests
        $this->actingAs($this->adminA, 'sanctum');
        /** @var SaleReturnRepository $repo */
        $repo = app(SaleReturnRepository::class);
        $existingSr = $repo->storeSaleReturn($this->buildReturnPayload($saleA, [
            'payment_type' => $this->cashMethodA->id,
            'payment_status' => SaleReturn::UNPAID,
        ]));
        $existingItemId = $existingSr->saleReturnItems->first()->id;

        // HTTP Update with Tenant B method -> 422 and state unchanged
        foreach ([$this->cashMethodB->id, $this->cardMethodB->id] as $foreignMethodId) {
            $this->actingAs($this->adminA, 'sanctum')
                ->putJson("/api/sales-return/{$existingSr->id}", $this->buildReturnPayload($saleA, [
                    'sale_return_item_id' => $existingItemId,
                    'payment_type' => $foreignMethodId,
                    'payment_status' => SaleReturn::PAID,
                ]))
                ->assertStatus(422)
                ->assertJson(['success' => false]);
        }
        $existingSr->refresh();
        $this->assertSame($this->cashMethodA->id, (int) $existingSr->payment_type);
        $this->assertSame($this->cashMethodA->id, (int) $existingSr->refund_payment_method_id);
        $this->assertSame(SaleReturn::UNPAID, (int) $existingSr->payment_status);

        // Direct Repository storeSaleReturn with Tenant B method -> 422
        $countBefore = SaleReturn::withoutGlobalScopes()->count();
        $this->assertRepositoryRejects422(function () use ($repo, $saleA): void {
            $repo->storeSaleReturn($this->buildReturnPayload($saleA, [
                'payment_type' => $this->cashMethodB->id,
                'payment_status' => SaleReturn::PAID,
            ]));
        });
        $this->assertSame($countBefore, SaleReturn::withoutGlobalScopes()->count());

        // Direct Repository updateSaleReturn with Tenant B method -> 422
        $this->assertRepositoryRejects422(function () use ($repo, $saleA, $existingSr, $existingItemId): void {
            $repo->updateSaleReturn($this->buildReturnPayload($saleA, [
                'sale_return_item_id' => $existingItemId,
                'payment_type' => $this->cardMethodB->id,
                'payment_status' => SaleReturn::PAID,
            ]), $existingSr->id);
        });
        $existingSr->refresh();
        $this->assertSame($this->cashMethodA->id, (int) $existingSr->payment_type);
        $this->assertSame($this->cashMethodA->id, (int) $existingSr->refund_payment_method_id);

        // Direct Repository updateSaleReturnCalculation with Tenant B method -> 422
        $this->assertRepositoryRejects422(function () use ($repo, $existingSr): void {
            $repo->updateSaleReturnCalculation([
                'discount' => 0,
                'tax_rate' => 0,
                'shipping' => 0,
                'payment_type' => $this->cashMethodB->id,
            ], $existingSr->id);
        });
        $existingSr->refresh();
        $this->assertSame($this->cashMethodA->id, (int) $existingSr->payment_type);
        $this->assertSame($this->cashMethodA->id, (int) $existingSr->refund_payment_method_id);
        $this->assertSame(0, CashDrawerMovement::withoutGlobalScopes()->count());
    }

    public function test_super_admin_with_null_and_scoped_tenant_cannot_assign_cross_tenant_payment_method(): void
    {
        $saleA = $this->createSaleForTenant($this->tenantA, $this->cashMethodA->id, 10, 25);
        $saleB = $this->createSaleForTenant($this->tenantB, $this->cashMethodB->id, 10, 30);

        // Seed legitimate return for each tenant for update checks
        $this->actingAs($this->adminA, 'sanctum');
        $srA = app(SaleReturnRepository::class)->storeSaleReturn($this->buildReturnPayload($saleA, [
            'payment_type' => $this->cashMethodA->id,
            'payment_status' => SaleReturn::UNPAID,
        ]));
        $this->actingAs($this->adminB, 'sanctum');
        $srB = app(SaleReturnRepository::class)->storeSaleReturn($this->buildReturnPayload($saleB, [
            'payment_type' => $this->cashMethodB->id,
            'payment_status' => SaleReturn::UNPAID,
        ]));

        // Case 1: Super Admin with tenant_id = null
        $this->actingAs($this->superAdminNull, 'sanctum')
            ->postJson('/api/sales-return', $this->buildReturnPayload($saleA, [
                'payment_type' => $this->cashMethodB->id,
            ]))
            ->assertStatus(422)
            ->assertJson(['success' => false]);

        $this->actingAs($this->superAdminNull, 'sanctum')
            ->postJson('/api/sales-return', $this->buildReturnPayload($saleB, [
                'payment_type' => $this->cashMethodA->id,
            ]))
            ->assertStatus(422)
            ->assertJson(['success' => false]);

        $this->actingAs($this->superAdminNull, 'sanctum')
            ->putJson("/api/sales-return/{$srA->id}", $this->buildReturnPayload($saleA, [
                'sale_return_item_id' => $srA->saleReturnItems->first()->id,
                'payment_type' => $this->cashMethodB->id,
            ]))
            ->assertStatus(422)
            ->assertJson(['success' => false]);

        $this->actingAs($this->superAdminNull, 'sanctum')
            ->putJson("/api/sales-return/{$srB->id}", $this->buildReturnPayload($saleB, [
                'sale_return_item_id' => $srB->saleReturnItems->first()->id,
                'payment_type' => $this->cashMethodA->id,
            ]))
            ->assertStatus(422)
            ->assertJson(['success' => false]);

        $this->actingAs($this->superAdminNull, 'sanctum');
        $this->assertRepositoryRejects422(function () use ($saleA): void {
            app(SaleReturnRepository::class)->storeSaleReturn($this->buildReturnPayload($saleA, [
                'payment_type' => $this->cashMethodB->id,
            ]));
        });

        // Case 2: Super Admin with tenant_id = tenantA
        // Legitimate Tenant A action succeeds
        $this->actingAs($this->superAdminTenantA, 'sanctum')
            ->postJson('/api/sales-return', $this->buildReturnPayload($saleA, [
                'payment_type' => $this->cashMethodA->id,
                'payment_status' => SaleReturn::UNPAID,
            ]))
            ->assertStatus(201);

        // Assigning Tenant B method to Tenant A return rejected (HTTP + Repository)
        $this->actingAs($this->superAdminTenantA, 'sanctum')
            ->postJson('/api/sales-return', $this->buildReturnPayload($saleA, [
                'payment_type' => $this->cashMethodB->id,
            ]))
            ->assertStatus(422)
            ->assertJson(['success' => false]);

        $this->actingAs($this->superAdminTenantA, 'sanctum')
            ->putJson("/api/sales-return/{$srA->id}", $this->buildReturnPayload($saleA, [
                'sale_return_item_id' => $srA->saleReturnItems->first()->id,
                'payment_type' => $this->cashMethodB->id,
            ]))
            ->assertStatus(422)
            ->assertJson(['success' => false]);

        // Assigning Tenant A method to Tenant B return rejected (HTTP + Repository)
        $this->actingAs($this->superAdminTenantA, 'sanctum')
            ->postJson('/api/sales-return', $this->buildReturnPayload($saleB, [
                'payment_type' => $this->cashMethodA->id,
            ]))
            ->assertStatus(422)
            ->assertJson(['success' => false]);

        $this->actingAs($this->superAdminTenantA, 'sanctum')
            ->putJson("/api/sales-return/{$srB->id}", $this->buildReturnPayload($saleB, [
                'sale_return_item_id' => $srB->saleReturnItems->first()->id,
                'payment_type' => $this->cashMethodA->id,
            ]))
            ->assertStatus(422);

        $this->actingAs($this->superAdminTenantA, 'sanctum');
        $repo = app(SaleReturnRepository::class);
        $this->assertRepositoryRejects422(fn () => $repo->storeSaleReturn($this->buildReturnPayload($saleA, [
            'payment_type' => $this->cashMethodB->id,
        ])));
        $this->assertRepositoryRejects422(fn () => $repo->storeSaleReturn($this->buildReturnPayload($saleB, [
            'payment_type' => $this->cashMethodA->id,
        ])));
        $this->assertRepositoryRejects422(fn () => $repo->updateSaleReturn($this->buildReturnPayload($saleA, [
            'sale_return_item_id' => $srA->saleReturnItems->first()->id,
            'payment_type' => $this->cashMethodB->id,
        ]), $srA->id));

        $this->assertSame($this->cashMethodA->id, (int) $srA->fresh()->payment_type);
        $this->assertSame($this->cashMethodB->id, (int) $srB->fresh()->payment_type);
    }

    public function test_invalid_and_nonexistent_payment_methods_are_rejected_with_422_without_500(): void
    {
        $saleA = $this->createSaleForTenant($this->tenantA, $this->cashMethodA->id, 10, 25);

        // Confirm PaymentMethod ID 1 exists for Tenant A so boolean `true` coercion to (int) 1 would resolve a valid method if unguarded
        $this->assertSame(1, $this->cashMethodA->id);

        $this->actingAs($this->adminA, 'sanctum');
        /** @var SaleReturnRepository $repo */
        $repo = app(SaleReturnRepository::class);
        $srA = $repo->storeSaleReturn($this->buildReturnPayload($saleA, [
            'payment_type' => $this->cashMethodA->id,
            'payment_status' => SaleReturn::UNPAID,
        ]));
        $itemId = $srA->saleReturnItems->first()->id;

        $httpInvalidValues = [999999, 0, -1, '0', 'abc', '1abc', 1.5, true, false, ['value' => 1], ['tamper']];
        foreach ($httpInvalidValues as $invalid) {
            $this->actingAs($this->adminA, 'sanctum')
                ->postJson('/api/sales-return', $this->buildReturnPayload($saleA, [
                    'payment_type' => $invalid,
                    'payment_status' => SaleReturn::PAID,
                ]))
                ->assertStatus(422)
                ->assertJson(['success' => false]);

            $this->actingAs($this->adminA, 'sanctum')
                ->putJson("/api/sales-return/{$srA->id}", $this->buildReturnPayload($saleA, [
                    'sale_return_item_id' => $itemId,
                    'payment_type' => $invalid,
                    'payment_status' => SaleReturn::PAID,
                ]))
                ->assertStatus(422)
                ->assertJson(['success' => false]);
        }

        // Repository rejects malformed, non-existent, and coercive values cleanly with 422 without PHP warnings or 500s
        $repoInvalidValues = [999999, 0, -1, '0', 'abc', '1abc', 1.5, true, false, ['value' => 1], ['tamper'], new \stdClass()];
        foreach ($repoInvalidValues as $invalid) {
            $this->assertRepositoryRejects422(fn () => $repo->storeSaleReturn($this->buildReturnPayload($saleA, [
                'payment_type' => $invalid,
                'payment_status' => SaleReturn::PAID,
            ])));
            $this->assertRepositoryRejects422(fn () => $repo->updateSaleReturn($this->buildReturnPayload($saleA, [
                'sale_return_item_id' => $itemId,
                'payment_type' => $invalid,
                'payment_status' => SaleReturn::PAID,
            ]), $srA->id));
            $this->assertRepositoryRejects422(fn () => $repo->updateSaleReturnCalculation([
                'discount' => 0,
                'tax_rate' => 0,
                'shipping' => 0,
                'payment_type' => $invalid,
                'payment_status' => SaleReturn::PAID,
            ], $srA->id));
        }

        $srA->refresh();
        $this->assertSame($this->cashMethodA->id, (int) $srA->payment_type);
        $this->assertSame($this->cashMethodA->id, (int) $srA->refund_payment_method_id);
        $this->assertSame(SaleReturn::UNPAID, (int) $srA->payment_status);
        $this->assertSame(1, SaleReturn::withoutGlobalScopes()->where('sale_id', $saleA->id)->count());
        $this->assertSame(0, CashDrawerMovement::withoutGlobalScopes()->count());

        // Valid numeric string succeeds on HTTP POST, HTTP PUT, and direct repository calls
        $numericCardId = (string) $this->cardMethodA->id;
        $httpCreateResp = $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/sales-return', $this->buildReturnPayload($saleA, [
                'payment_type' => $numericCardId,
                'payment_status' => SaleReturn::UNPAID,
            ]))
            ->assertStatus(201);

        $srNumericHttp = SaleReturn::withoutGlobalScopes()->with('saleReturnItems')->findOrFail((int) $httpCreateResp->json('data.id'));
        $this->assertSame($this->cardMethodA->id, (int) $srNumericHttp->payment_type);
        $this->assertSame($this->cardMethodA->id, (int) $srNumericHttp->refund_payment_method_id);

        $numericCashId = (string) $this->cashMethodA->id;
        $this->actingAs($this->adminA, 'sanctum')
            ->putJson("/api/sales-return/{$srNumericHttp->id}", $this->buildReturnPayload($saleA, [
                'sale_return_item_id' => $srNumericHttp->saleReturnItems->first()->id,
                'payment_type' => $numericCashId,
                'payment_status' => SaleReturn::UNPAID,
            ]))
            ->assertStatus(200);

        $srNumericHttp->refresh();
        $this->assertSame($this->cashMethodA->id, (int) $srNumericHttp->payment_type);
        $this->assertSame($this->cashMethodA->id, (int) $srNumericHttp->refund_payment_method_id);

        $this->actingAs($this->adminA, 'sanctum');
        $srNumericRepo = $repo->storeSaleReturn($this->buildReturnPayload($saleA, [
            'payment_type' => $numericCardId,
            'payment_status' => SaleReturn::UNPAID,
        ]));
        $this->assertSame($this->cardMethodA->id, (int) $srNumericRepo->payment_type);
        $this->assertSame($this->cardMethodA->id, (int) $srNumericRepo->refund_payment_method_id);

        $srNumericRepoUpdated = $repo->updateSaleReturn($this->buildReturnPayload($saleA, [
            'sale_return_item_id' => $srNumericRepo->saleReturnItems->first()->id,
            'payment_type' => $numericCashId,
            'payment_status' => SaleReturn::UNPAID,
        ]), $srNumericRepo->id);
        $this->assertSame($this->cashMethodA->id, (int) $srNumericRepoUpdated->payment_type);
        $this->assertSame($this->cashMethodA->id, (int) $srNumericRepoUpdated->refund_payment_method_id);

        $srNumericCalc = $repo->updateSaleReturnCalculation([
            'discount' => 0,
            'tax_rate' => 0,
            'shipping' => 0,
            'payment_type' => $numericCardId,
        ], $srNumericRepo->id);
        $this->assertSame($this->cardMethodA->id, (int) $srNumericCalc->payment_type);
        $this->assertSame($this->cardMethodA->id, (int) $srNumericCalc->refund_payment_method_id);
    }

    public function test_null_and_omitted_payment_type_and_client_injected_protected_fields(): void
    {
        $saleA = $this->createSaleForTenant($this->tenantA, $this->cardMethodA->id, 10, 25);

        // 1. React SaleReturnForm.js pattern: payment_type: null + client-injected protected fields
        $nullResp = $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/sales-return', $this->buildReturnPayload($saleA, [
                'payment_type' => null,
                'refund_payment_method_id' => $this->cashMethodB->id,
                'tenant_id' => $this->tenantB,
                'shift_id' => $this->shiftB->id,
                'payment_status' => SaleReturn::UNPAID,
            ]))
            ->assertStatus(201);

        $srNull = SaleReturn::withoutGlobalScopes()->with('saleReturnItems')->findOrFail((int) $nullResp->json('data.id'));
        $this->assertNull($srNull->payment_type);
        $this->assertNull($srNull->refund_payment_method_id);
        $this->assertSame($this->tenantA, $srNull->tenant_id);
        $this->assertSame($this->shiftA->id, (int) $srNull->shift_id);

        // 2. Omitted payment_type + client-injected protected fields
        $omittedPayload = $this->buildReturnPayload($saleA, [
            'refund_payment_method_id' => $this->cashMethodB->id,
            'tenant_id' => $this->tenantB,
            'shift_id' => $this->shiftB->id,
            'payment_status' => SaleReturn::UNPAID,
        ]);
        unset($omittedPayload['payment_type']);

        $omitResp = $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/sales-return', $omittedPayload)
            ->assertStatus(201);

        $srOmit = SaleReturn::withoutGlobalScopes()->findOrFail((int) $omitResp->json('data.id'));
        $this->assertNull($srOmit->payment_type);
        $this->assertNull($srOmit->refund_payment_method_id);
        $this->assertSame($this->tenantA, $srOmit->tenant_id);
        $this->assertSame($this->shiftA->id, (int) $srOmit->shift_id);

        // 3. HTTP Update with client-injected protected fields cannot override server values
        $this->actingAs($this->adminA, 'sanctum')
            ->putJson("/api/sales-return/{$srNull->id}", $this->buildReturnPayload($saleA, [
                'sale_return_item_id' => $srNull->saleReturnItems->first()->id,
                'payment_type' => $this->cardMethodA->id,
                'refund_payment_method_id' => $this->cashMethodB->id,
                'tenant_id' => $this->tenantB,
                'shift_id' => $this->shiftB->id,
            ]))
            ->assertStatus(200);

        $srNull->refresh();
        $this->assertSame($this->cardMethodA->id, (int) $srNull->payment_type);
        $this->assertSame($this->cardMethodA->id, (int) $srNull->refund_payment_method_id);
        $this->assertSame($this->tenantA, $srNull->tenant_id);
        $this->assertSame($this->shiftA->id, (int) $srNull->shift_id);

        // 4. Direct Repository storeSaleReturn & updateSaleReturn ignore injected protected fields
        $this->actingAs($this->adminA, 'sanctum');
        /** @var SaleReturnRepository $repo */
        $repo = app(SaleReturnRepository::class);
        $srRepo = $repo->storeSaleReturn($this->buildReturnPayload($saleA, [
            'payment_type' => null,
            'refund_payment_method_id' => $this->cashMethodB->id,
            'tenant_id' => $this->tenantB,
            'shift_id' => $this->shiftB->id,
            'payment_status' => SaleReturn::UNPAID,
        ]));
        $this->assertNull($srRepo->payment_type);
        $this->assertNull($srRepo->refund_payment_method_id);
        $this->assertSame($this->tenantA, $srRepo->tenant_id);
        $this->assertSame($this->shiftA->id, (int) $srRepo->shift_id);

        $srRepoUpdated = $repo->updateSaleReturn($this->buildReturnPayload($saleA, [
            'sale_return_item_id' => $srRepo->saleReturnItems->first()->id,
            'payment_type' => $this->cashMethodA->id,
            'refund_payment_method_id' => $this->cashMethodB->id,
            'tenant_id' => $this->tenantB,
            'shift_id' => $this->shiftB->id,
        ]), $srRepo->id);
        $this->assertSame($this->cashMethodA->id, (int) $srRepoUpdated->payment_type);
        $this->assertSame($this->cashMethodA->id, (int) $srRepoUpdated->refund_payment_method_id);
        $this->assertSame($this->tenantA, $srRepoUpdated->tenant_id);
        $this->assertSame($this->shiftA->id, (int) $srRepoUpdated->shift_id);
    }

    // -------------------------------------------------------------------------
    // 2. REFUND METHOD SYNCHRONIZATION & FINANCIAL INTEGRITY
    // -------------------------------------------------------------------------

    public function test_payment_type_and_refund_payment_method_id_stay_synchronized_including_legacy_rows(): void
    {
        $saleA = $this->createSaleForTenant($this->tenantA, $this->cashMethodA->id, 10, 25);

        $this->actingAs($this->adminA, 'sanctum');
        /** @var SaleReturnRepository $repo */
        $repo = app(SaleReturnRepository::class);

        // Create sync
        $sr = $repo->storeSaleReturn($this->buildReturnPayload($saleA, [
            'payment_type' => $this->cashMethodA->id,
            'payment_status' => SaleReturn::UNPAID,
        ]));
        $this->assertSame($this->cashMethodA->id, (int) $sr->payment_type);
        $this->assertSame($this->cashMethodA->id, (int) $sr->refund_payment_method_id);

        // Update sync
        $sr = $repo->updateSaleReturn($this->buildReturnPayload($saleA, [
            'sale_return_item_id' => $sr->saleReturnItems->first()->id,
            'payment_type' => $this->cardMethodA->id,
            'payment_status' => SaleReturn::UNPAID,
        ]), $sr->id);
        $this->assertSame($this->cardMethodA->id, (int) $sr->payment_type);
        $this->assertSame($this->cardMethodA->id, (int) $sr->refund_payment_method_id);

        // Legacy row 1: payment_type set, refund_payment_method_id is null -> markAsPaid syncs refund_payment_method_id
        $legacyOnlyPaymentType = $repo->storeSaleReturn($this->buildReturnPayload($saleA, [
            'payment_type' => $this->cashMethodA->id,
            'payment_status' => SaleReturn::UNPAID,
        ]));
        DB::table('sales_return')->where('id', $legacyOnlyPaymentType->id)->update([
            'refund_payment_method_id' => null,
        ]);
        $this->actingAs($this->adminA, 'sanctum')
            ->getJson("/api/sales-return/paid/{$legacyOnlyPaymentType->id}")
            ->assertStatus(200);
        $legacyOnlyPaymentType->refresh();
        $this->assertSame($this->cashMethodA->id, (int) $legacyOnlyPaymentType->payment_type);
        $this->assertSame($this->cashMethodA->id, (int) $legacyOnlyPaymentType->refund_payment_method_id);

        // Legacy row 2: payment_type is null, refund_payment_method_id set -> updateSaleReturn syncs payment_type
        $legacyOnlyRefundMethod = $repo->storeSaleReturn($this->buildReturnPayload($saleA, [
            'payment_type' => $this->cardMethodA->id,
            'payment_status' => SaleReturn::UNPAID,
        ]));
        DB::table('sales_return')->where('id', $legacyOnlyRefundMethod->id)->update([
            'payment_type' => null,
        ]);
        $legacyOnlyRefundMethod->refresh();
        $settled = $repo->updateSaleReturn($this->buildReturnPayload($saleA, [
            'sale_return_item_id' => $legacyOnlyRefundMethod->saleReturnItems->first()->id,
            'payment_type' => null,
            'payment_status' => SaleReturn::PAID,
        ]), $legacyOnlyRefundMethod->id);
        $this->assertSame($this->cardMethodA->id, (int) $settled->payment_type);
        $this->assertSame($this->cardMethodA->id, (int) $settled->refund_payment_method_id);

        // Legacy row 3: payment_type is null, refund_payment_method_id set -> markAsPaid syncs payment_type
        $legacyOnlyRefundMethodMarkPaid = $repo->storeSaleReturn($this->buildReturnPayload($saleA, [
            'payment_type' => $this->cashMethodA->id,
            'payment_status' => SaleReturn::UNPAID,
        ]));
        DB::table('sales_return')->where('id', $legacyOnlyRefundMethodMarkPaid->id)->update([
            'payment_type' => null,
        ]);
        $this->actingAs($this->adminA, 'sanctum')
            ->getJson("/api/sales-return/paid/{$legacyOnlyRefundMethodMarkPaid->id}")
            ->assertStatus(200);
        $legacyOnlyRefundMethodMarkPaid->refresh();
        $this->assertSame($this->cashMethodA->id, (int) $legacyOnlyRefundMethodMarkPaid->payment_type);
        $this->assertSame($this->cashMethodA->id, (int) $legacyOnlyRefundMethodMarkPaid->refund_payment_method_id);
    }

    public function test_cash_vs_non_cash_refund_movements_and_foreign_attempt_isolation(): void
    {
        $saleA = $this->createSaleForTenant($this->tenantA, $this->cashMethodA->id, 10, 25);

        // 1. Valid paid cash refund records exact TYPE_REFUND_CASH CashDrawerMovement
        $cashResp = $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/sales-return', $this->buildReturnPayload($saleA, [
                'item_quantity' => 2,
                'item_price' => 25,
                'payment_type' => $this->cashMethodA->id,
                'payment_status' => SaleReturn::PAID,
            ]))
            ->assertStatus(201);
        $cashSrId = (int) $cashResp->json('data.id');

        $movements = CashDrawerMovement::withoutGlobalScopes()
            ->where('reference_type', 'sale_return')
            ->where('reference_id', $cashSrId)
            ->get();
        $this->assertCount(1, $movements);
        $movement = $movements->first();
        $this->assertSame(CashDrawerMovement::TYPE_REFUND_CASH, $movement->movement_type);
        $this->assertSame(CashDrawerMovement::DIRECTION_OUT, $movement->direction);
        $this->assertSame($this->tenantA, $movement->tenant_id);
        $this->assertSame($this->adminA->id, (int) $movement->actor_user_id);
        $this->assertSame($this->shiftA->id, (int) $movement->shift_id);
        $this->assertSame('sale_return', $movement->reference_type);
        $this->assertSame($cashSrId, (int) $movement->reference_id);
        $this->assertEquals(50.00, (float) $movement->amount);
        $this->assertSame(DenominationService::toMinor(50.00), (int) $movement->amount_minor);

        // 2. Valid paid non-cash refund records ZERO TYPE_REFUND_CASH movements
        $cardResp = $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/sales-return', $this->buildReturnPayload($saleA, [
                'item_quantity' => 1,
                'item_price' => 25,
                'payment_type' => $this->cardMethodA->id,
                'payment_status' => SaleReturn::PAID,
            ]))
            ->assertStatus(201);
        $cardSrId = (int) $cardResp->json('data.id');

        $this->assertSame(
            0,
            CashDrawerMovement::withoutGlobalScopes()
                ->where('reference_type', 'sale_return')
                ->where('reference_id', $cardSrId)
                ->count()
        );

        // 3. Foreign payment method attempt on an unpaid return cannot alter classification, create movement, or mutate persisted methods
        $unpaidCardResp = $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/sales-return', $this->buildReturnPayload($saleA, [
                'item_quantity' => 1,
                'item_price' => 25,
                'payment_type' => $this->cardMethodA->id,
                'payment_status' => SaleReturn::UNPAID,
            ]))
            ->assertStatus(201);
        $unpaidCardSr = SaleReturn::withoutGlobalScopes()->with('saleReturnItems')->findOrFail((int) $unpaidCardResp->json('data.id'));

        $this->actingAs($this->adminA, 'sanctum')
            ->putJson("/api/sales-return/{$unpaidCardSr->id}", $this->buildReturnPayload($saleA, [
                'sale_return_item_id' => $unpaidCardSr->saleReturnItems->first()->id,
                'payment_type' => $this->cashMethodB->id, // foreign cash method!
                'payment_status' => SaleReturn::PAID,
            ]))
            ->assertStatus(422);

        $unpaidCardSr->refresh();
        $this->assertSame($this->cardMethodA->id, (int) $unpaidCardSr->payment_type);
        $this->assertSame($this->cardMethodA->id, (int) $unpaidCardSr->refund_payment_method_id);
        $this->assertSame(SaleReturn::UNPAID, (int) $unpaidCardSr->payment_status);
        $this->assertSame(
            0,
            CashDrawerMovement::withoutGlobalScopes()
                ->where('reference_type', 'sale_return')
                ->where('reference_id', $unpaidCardSr->id)
                ->count()
        );
    }

    public function test_omitting_or_null_payment_type_on_update_preserves_previously_selected_method(): void
    {
        $saleA = $this->createSaleForTenant($this->tenantA, $this->cashMethodA->id, 10, 25);

        // Unpaid Cash return -> update with omitted payment_type preserves Cash
        $cashSrResp = $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/sales-return', $this->buildReturnPayload($saleA, [
                'payment_type' => $this->cashMethodA->id,
                'payment_status' => SaleReturn::UNPAID,
            ]))
            ->assertStatus(201);
        $cashSr = SaleReturn::withoutGlobalScopes()->with('saleReturnItems')->findOrFail((int) $cashSrResp->json('data.id'));

        $omitPayload = $this->buildReturnPayload($saleA, [
            'sale_return_item_id' => $cashSr->saleReturnItems->first()->id,
            'payment_status' => SaleReturn::PAID,
        ]);
        unset($omitPayload['payment_type']);

        $this->actingAs($this->adminA, 'sanctum')
            ->putJson("/api/sales-return/{$cashSr->id}", $omitPayload)
            ->assertStatus(200);

        $cashSr->refresh();
        $this->assertSame($this->cashMethodA->id, (int) $cashSr->payment_type);
        $this->assertSame($this->cashMethodA->id, (int) $cashSr->refund_payment_method_id);
        $this->assertSame(
            1,
            CashDrawerMovement::withoutGlobalScopes()
                ->where('movement_type', CashDrawerMovement::TYPE_REFUND_CASH)
                ->where('reference_type', 'sale_return')
                ->where('reference_id', $cashSr->id)
                ->count()
        );

        // Unpaid Non-Cash return -> update with payment_type: null preserves Non-Cash and records 0 cash movements
        $cardSrResp = $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/sales-return', $this->buildReturnPayload($saleA, [
                'payment_type' => $this->cardMethodA->id,
                'payment_status' => SaleReturn::UNPAID,
            ]))
            ->assertStatus(201);
        $cardSr = SaleReturn::withoutGlobalScopes()->with('saleReturnItems')->findOrFail((int) $cardSrResp->json('data.id'));

        $this->actingAs($this->adminA, 'sanctum')
            ->putJson("/api/sales-return/{$cardSr->id}", $this->buildReturnPayload($saleA, [
                'sale_return_item_id' => $cardSr->saleReturnItems->first()->id,
                'payment_type' => null,
                'payment_status' => SaleReturn::PAID,
            ]))
            ->assertStatus(200);

        $cardSr->refresh();
        $this->assertSame($this->cardMethodA->id, (int) $cardSr->payment_type);
        $this->assertSame($this->cardMethodA->id, (int) $cardSr->refund_payment_method_id);
        $this->assertSame(
            0,
            CashDrawerMovement::withoutGlobalScopes()
                ->where('reference_type', 'sale_return')
                ->where('reference_id', $cardSr->id)
                ->count()
        );
    }

    public function test_changing_refund_method_on_unpaid_return_updates_columns_and_drawer_movements_accurately(): void
    {
        $saleA = $this->createSaleForTenant($this->tenantA, $this->cashMethodA->id, 10, 25);

        // 1. Cash -> Non-Cash before settlement: updates both columns to cardMethodA and emits 0 cash movements on settlement
        $sr1Resp = $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/sales-return', $this->buildReturnPayload($saleA, [
                'payment_type' => $this->cashMethodA->id,
                'payment_status' => SaleReturn::UNPAID,
            ]))
            ->assertStatus(201);
        $sr1 = SaleReturn::withoutGlobalScopes()->with('saleReturnItems')->findOrFail((int) $sr1Resp->json('data.id'));

        $this->actingAs($this->adminA, 'sanctum')
            ->putJson("/api/sales-return/{$sr1->id}", $this->buildReturnPayload($saleA, [
                'sale_return_item_id' => $sr1->saleReturnItems->first()->id,
                'payment_type' => $this->cardMethodA->id,
                'payment_status' => SaleReturn::UNPAID,
            ]))
            ->assertStatus(200);

        $sr1->refresh();
        $this->assertSame($this->cardMethodA->id, (int) $sr1->payment_type);
        $this->assertSame($this->cardMethodA->id, (int) $sr1->refund_payment_method_id);

        $this->actingAs($this->adminA, 'sanctum')
            ->getJson("/api/sales-return/paid/{$sr1->id}")
            ->assertStatus(200);

        $this->assertSame(
            0,
            CashDrawerMovement::withoutGlobalScopes()
                ->where('reference_type', 'sale_return')
                ->where('reference_id', $sr1->id)
                ->count()
        );

        // 2. Non-Cash -> Cash on settlement: updates both columns to cashMethodA and emits 1 TYPE_REFUND_CASH movement
        $sr2Resp = $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/sales-return', $this->buildReturnPayload($saleA, [
                'item_quantity' => 2,
                'item_price' => 25,
                'payment_type' => $this->cardMethodA->id,
                'payment_status' => SaleReturn::UNPAID,
            ]))
            ->assertStatus(201);
        $sr2 = SaleReturn::withoutGlobalScopes()->with('saleReturnItems')->findOrFail((int) $sr2Resp->json('data.id'));

        $this->actingAs($this->adminA, 'sanctum')
            ->putJson("/api/sales-return/{$sr2->id}", $this->buildReturnPayload($saleA, [
                'sale_return_item_id' => $sr2->saleReturnItems->first()->id,
                'item_quantity' => 2,
                'item_price' => 25,
                'payment_type' => $this->cashMethodA->id,
                'payment_status' => SaleReturn::PAID,
            ]))
            ->assertStatus(200);

        $sr2->refresh();
        $this->assertSame($this->cashMethodA->id, (int) $sr2->payment_type);
        $this->assertSame($this->cashMethodA->id, (int) $sr2->refund_payment_method_id);
        $this->assertSame(SaleReturn::PAID, (int) $sr2->payment_status);

        $sr2Movements = CashDrawerMovement::withoutGlobalScopes()
            ->where('reference_type', 'sale_return')
            ->where('reference_id', $sr2->id)
            ->get();
        $this->assertCount(1, $sr2Movements);
        $this->assertSame(CashDrawerMovement::TYPE_REFUND_CASH, $sr2Movements->first()->movement_type);
        $this->assertSame(CashDrawerMovement::DIRECTION_OUT, $sr2Movements->first()->direction);
        $this->assertSame(DenominationService::toMinor(50.00), (int) $sr2Movements->first()->amount_minor);
    }

    // -------------------------------------------------------------------------
    // 3. MARK-AS-PAID TESTS
    // -------------------------------------------------------------------------

    public function test_mark_as_paid_same_tenant_cash_and_non_cash_methods_and_idempotency(): void
    {
        $saleA = $this->createSaleForTenant($this->tenantA, $this->cashMethodA->id, 10, 25);

        $this->actingAs($this->adminA, 'sanctum');
        /** @var SaleReturnRepository $repo */
        $repo = app(SaleReturnRepository::class);

        // Cash return settled twice -> 1 movement (idempotent)
        $cashSr = $repo->storeSaleReturn($this->buildReturnPayload($saleA, [
            'item_quantity' => 2,
            'item_price' => 25,
            'payment_type' => $this->cashMethodA->id,
            'payment_status' => SaleReturn::UNPAID,
        ]));

        $this->actingAs($this->adminA, 'sanctum')
            ->getJson("/api/sales-return/paid/{$cashSr->id}")
            ->assertStatus(200);
        $this->actingAs($this->adminA, 'sanctum')
            ->getJson("/api/sales-return/paid/{$cashSr->id}")
            ->assertStatus(200);

        $cashSr->refresh();
        $this->assertSame(SaleReturn::PAID, (int) $cashSr->payment_status);
        $this->assertEquals(50.00, (float) $cashSr->paid_amount);

        $cashMovements = CashDrawerMovement::withoutGlobalScopes()
            ->where('reference_type', 'sale_return')
            ->where('reference_id', $cashSr->id)
            ->get();
        $this->assertCount(1, $cashMovements);
        $this->assertSame(CashDrawerMovement::TYPE_REFUND_CASH, $cashMovements->first()->movement_type);
        $this->assertSame(CashDrawerMovement::DIRECTION_OUT, $cashMovements->first()->direction);
        $this->assertSame($this->tenantA, $cashMovements->first()->tenant_id);
        $this->assertSame($this->shiftA->id, (int) $cashMovements->first()->shift_id);
        $this->assertSame(DenominationService::toMinor(50.00), (int) $cashMovements->first()->amount_minor);

        // Non-cash return settled twice -> 0 cash movements
        $cardSr = $repo->storeSaleReturn($this->buildReturnPayload($saleA, [
            'item_quantity' => 1,
            'item_price' => 25,
            'payment_type' => $this->cardMethodA->id,
            'payment_status' => SaleReturn::UNPAID,
        ]));

        $this->actingAs($this->adminA, 'sanctum')
            ->getJson("/api/sales-return/paid/{$cardSr->id}")
            ->assertStatus(200);
        $this->actingAs($this->adminA, 'sanctum')
            ->getJson("/api/sales-return/paid/{$cardSr->id}")
            ->assertStatus(200);

        $cardSr->refresh();
        $this->assertSame(SaleReturn::PAID, (int) $cardSr->payment_status);
        $this->assertEquals(25.00, (float) $cardSr->paid_amount);
        $this->assertSame(
            0,
            CashDrawerMovement::withoutGlobalScopes()
                ->where('reference_type', 'sale_return')
                ->where('reference_id', $cardSr->id)
                ->count()
        );
    }

    public function test_mark_as_paid_rejects_foreign_or_zero_payment_method_with_422_and_no_mutation(): void
    {
        $saleA = $this->createSaleForTenant($this->tenantA, $this->cashMethodA->id, 10, 25);

        $this->actingAs($this->adminA, 'sanctum');
        /** @var SaleReturnRepository $repo */
        $repo = app(SaleReturnRepository::class);

        $cases = [
            'foreign payment_type' => ['payment_type' => $this->cashMethodB->id, 'refund_payment_method_id' => null],
            'foreign refund_payment_method_id' => ['payment_type' => null, 'refund_payment_method_id' => $this->cashMethodB->id],
            'zero payment_type and refund_payment_method_id' => ['payment_type' => 0, 'refund_payment_method_id' => 0],
        ];

        foreach ($cases as $label => $columns) {
            $sr = $repo->storeSaleReturn($this->buildReturnPayload($saleA, [
                'payment_type' => $this->cashMethodA->id,
                'payment_status' => SaleReturn::UNPAID,
                'paid_amount' => 0,
            ]));
            DB::table('sales_return')->where('id', $sr->id)->update($columns);

            $this->actingAs($this->adminA, 'sanctum')
                ->getJson("/api/sales-return/paid/{$sr->id}")
                ->assertStatus(422);

            $sr->refresh();
            $this->assertSame(SaleReturn::UNPAID, (int) $sr->payment_status, "Failed case: {$label}");
            $this->assertEquals(0.0, (float) ($sr->paid_amount ?? 0), "Failed case: {$label}");
            $this->assertSame(
                0,
                CashDrawerMovement::withoutGlobalScopes()
                    ->where('reference_type', 'sale_return')
                    ->where('reference_id', $sr->id)
                    ->count(),
                "Failed case: {$label}"
            );
        }
    }

    public function test_mark_as_paid_rejects_foreign_sale_return_id_with_404_and_no_mutation(): void
    {
        $saleA = $this->createSaleForTenant($this->tenantA, $this->cashMethodA->id, 4, 25);

        $this->actingAs($this->adminA, 'sanctum');
        $srA = app(SaleReturnRepository::class)->storeSaleReturn($this->buildReturnPayload($saleA, [
            'payment_type' => $this->cashMethodA->id,
            'payment_status' => SaleReturn::UNPAID,
            'paid_amount' => 0,
        ]));

        // Tenant B attempts to settle Tenant A's SaleReturn -> 404
        $this->actingAs($this->adminB, 'sanctum')
            ->getJson("/api/sales-return/paid/{$srA->id}")
            ->assertStatus(404);

        $srA->refresh();
        $this->assertSame(SaleReturn::UNPAID, (int) $srA->payment_status);
        $this->assertEquals(0.0, (float) ($srA->paid_amount ?? 0));
        $this->assertSame($this->cashMethodA->id, (int) $srA->payment_type);
        $this->assertSame(
            0,
            CashDrawerMovement::withoutGlobalScopes()
                ->where('reference_type', 'sale_return')
                ->where('reference_id', $srA->id)
                ->count()
        );
    }

    // -------------------------------------------------------------------------
    // 4. ALREADY-PAID IDEMPOTENCY, LEGACY ROWS, CALCULATION LOCKING & LIFECYCLE
    // -------------------------------------------------------------------------

    public function test_already_paid_sale_return_idempotency_and_legacy_invalid_method_handling(): void
    {
        $saleA = $this->createSaleForTenant($this->tenantA, $this->cashMethodA->id, 20, 25);

        $this->actingAs($this->adminA, 'sanctum');
        /** @var SaleReturnRepository $repo */
        $repo = app(SaleReturnRepository::class);

        // 1. Already-PAID same-tenant cash & non-cash returns -> GET /api/sales-return/paid/{id} is a 200 no-op with 0 duplicate movements
        $paidCash = $repo->storeSaleReturn($this->buildReturnPayload($saleA, [
            'item_quantity' => 1,
            'item_price' => 25,
            'payment_type' => $this->cashMethodA->id,
            'payment_status' => SaleReturn::PAID,
        ]));
        $paidCard = $repo->storeSaleReturn($this->buildReturnPayload($saleA, [
            'item_quantity' => 1,
            'item_price' => 25,
            'payment_type' => $this->cardMethodA->id,
            'payment_status' => SaleReturn::PAID,
        ]));

        $this->assertSame(1, CashDrawerMovement::withoutGlobalScopes()->where('reference_id', $paidCash->id)->count());
        $this->assertSame(0, CashDrawerMovement::withoutGlobalScopes()->where('reference_id', $paidCard->id)->count());

        $cashBefore = DB::table('sales_return')->where('id', $paidCash->id)->first();
        $cardBefore = DB::table('sales_return')->where('id', $paidCard->id)->first();

        $this->actingAs($this->adminA, 'sanctum')
            ->getJson("/api/sales-return/paid/{$paidCash->id}")
            ->assertStatus(200);
        $this->actingAs($this->adminA, 'sanctum')
            ->getJson("/api/sales-return/paid/{$paidCard->id}")
            ->assertStatus(200);

        $this->assertEquals((array) $cashBefore, (array) DB::table('sales_return')->where('id', $paidCash->id)->first());
        $this->assertEquals((array) $cardBefore, (array) DB::table('sales_return')->where('id', $paidCard->id)->first());
        $this->assertSame(1, CashDrawerMovement::withoutGlobalScopes()->where('reference_id', $paidCash->id)->count());
        $this->assertSame(0, CashDrawerMovement::withoutGlobalScopes()->where('reference_id', $paidCard->id)->count());

        // Cross-tenant Tenant B calling markAsPaid on Tenant A's already-PAID return -> 404 (tenant check precedes early exit)
        $this->actingAs($this->adminB, 'sanctum')
            ->getJson("/api/sales-return/paid/{$paidCash->id}")
            ->assertStatus(404);
        $this->assertSame(1, CashDrawerMovement::withoutGlobalScopes()->where('reference_id', $paidCash->id)->count());

        // 2. Already-PAID legacy rows with foreign/nonexistent/zero method IDs -> 200 safe no-op, historical columns intact, 0 movements, no Tenant B leak on sale-return-info
        $legacyPaidCases = [
            'foreign cashMethodB' => ['payment_type' => $this->cashMethodB->id, 'refund_payment_method_id' => $this->cashMethodB->id],
            'nonexistent 999999' => ['payment_type' => 999999, 'refund_payment_method_id' => 999999],
            'zero 0' => ['payment_type' => 0, 'refund_payment_method_id' => 0],
        ];
        foreach ($legacyPaidCases as $label => $columns) {
            $this->actingAs($this->adminA, 'sanctum');
            $legacyPaid = $repo->storeSaleReturn($this->buildReturnPayload($saleA, [
                'item_quantity' => 1,
                'item_price' => 25,
                'payment_type' => $this->cardMethodA->id,
                'payment_status' => SaleReturn::PAID,
            ]));
            DB::table('sales_return')->where('id', $legacyPaid->id)->update($columns);
            $beforeRow = (array) DB::table('sales_return')->where('id', $legacyPaid->id)->first();

            $this->actingAs($this->adminA, 'sanctum')
                ->getJson("/api/sales-return/paid/{$legacyPaid->id}")
                ->assertStatus(200);

            $this->assertEquals($beforeRow, (array) DB::table('sales_return')->where('id', $legacyPaid->id)->first(), "Legacy PAID mutated: {$label}");
            $this->assertSame(
                0,
                CashDrawerMovement::withoutGlobalScopes()
                    ->where('reference_type', 'sale_return')
                    ->where('reference_id', $legacyPaid->id)
                    ->count(),
                "Unexpected movement for legacy PAID: {$label}"
            );

            $infoResp = $this->actingAs($this->adminA, 'sanctum')
                ->getJson("/api/sale-return-info/{$legacyPaid->id}")
                ->assertStatus(200);
            $this->assertNull($infoResp->json('data.refund_payment_method'), "Foreign/invalid method leaked in sale-return-info: {$label}");
        }

        // 3. Inconsistent legacy row (payment_status = PAID, paid_amount = 0 < grand_total) with foreign/zero method -> does NOT hit early exit, rejects 422, zero mutations
        $inconsistentCases = [
            'foreign cashMethodB' => ['payment_type' => $this->cashMethodB->id, 'refund_payment_method_id' => $this->cashMethodB->id],
            'zero 0' => ['payment_type' => 0, 'refund_payment_method_id' => 0],
        ];
        foreach ($inconsistentCases as $label => $columns) {
            $inconsistent = $repo->storeSaleReturn($this->buildReturnPayload($saleA, [
                'item_quantity' => 1,
                'item_price' => 25,
                'payment_type' => $this->cardMethodA->id,
                'payment_status' => SaleReturn::UNPAID,
            ]));
            DB::table('sales_return')->where('id', $inconsistent->id)->update(array_merge($columns, [
                'payment_status' => SaleReturn::PAID,
                'paid_amount' => 0,
            ]));
            $beforeRow = (array) DB::table('sales_return')->where('id', $inconsistent->id)->first();

            $this->actingAs($this->adminA, 'sanctum')
                ->getJson("/api/sales-return/paid/{$inconsistent->id}")
                ->assertStatus(422);

            $this->assertEquals($beforeRow, (array) DB::table('sales_return')->where('id', $inconsistent->id)->first(), "Inconsistent PAID mutated: {$label}");
            $this->assertSame(
                0,
                CashDrawerMovement::withoutGlobalScopes()
                    ->where('reference_type', 'sale_return')
                    ->where('reference_id', $inconsistent->id)
                    ->count(),
                "Unexpected movement for inconsistent PAID: {$label}"
            );
        }
    }

    public function test_update_sale_return_calculation_tenant_isolation_and_atomic_rollback(): void
    {
        $saleA = $this->createSaleForTenant($this->tenantA, $this->cashMethodA->id, 10, 25);

        $this->actingAs($this->adminA, 'sanctum');
        /** @var SaleReturnRepository $repo */
        $repo = app(SaleReturnRepository::class);
        $srA = $repo->storeSaleReturn($this->buildReturnPayload($saleA, [
            'item_quantity' => 2,
            'item_price' => 25,
            'payment_type' => $this->cashMethodA->id,
            'payment_status' => SaleReturn::UNPAID,
        ]));

        $snapshotBefore = (array) DB::table('sales_return')->where('id', $srA->id)->first();

        // 1. Tenant B calling updateSaleReturnCalculation() for Tenant A's SaleReturn -> throws ModelNotFoundException (404), no DB/drawer mutations
        $this->actingAs($this->adminB, 'sanctum');
        try {
            $repo->updateSaleReturnCalculation([
                'discount' => 5,
                'tax_rate' => 10,
                'shipping' => 2,
                'payment_type' => $this->cashMethodB->id,
                'payment_status' => SaleReturn::PAID,
            ], $srA->id);
            $this->fail('Expected ModelNotFoundException when Tenant B calls updateSaleReturnCalculation on Tenant A SaleReturn.');
        } catch (ModelNotFoundException $e) {
            $this->addToAssertionCount(1);
        }

        $this->assertEquals($snapshotBefore, (array) DB::table('sales_return')->where('id', $srA->id)->first());
        $this->assertSame(0, CashDrawerMovement::withoutGlobalScopes()->count());

        // 2. Mid-call 422 in applyServerComputedSaleReturnUpdate rolls back the entire transaction atomically
        $this->actingAs($this->adminA, 'sanctum');
        foreach ([$this->cashMethodB->id, '1abc', true] as $badPaymentType) {
            $this->assertRepositoryRejects422(fn () => $repo->updateSaleReturnCalculation([
                'discount' => 10,
                'tax_rate' => 10,
                'shipping' => 5,
                'payment_type' => $badPaymentType,
                'payment_status' => SaleReturn::PAID,
            ], $srA->id));

            $srA->refresh();
            $this->assertEquals($snapshotBefore, (array) DB::table('sales_return')->where('id', $srA->id)->first());
            $this->assertSame(0.0, (float) $srA->discount);
            $this->assertSame(0.0, (float) $srA->tax_rate);
            $this->assertSame(0.0, (float) $srA->tax_amount);
            $this->assertSame(0.0, (float) $srA->shipping);
            $this->assertSame(50.0, (float) $srA->grand_total);
            $this->assertSame($this->cashMethodA->id, (int) $srA->payment_type);
            $this->assertSame(SaleReturn::UNPAID, (int) $srA->payment_status);
            $this->assertSame(0, CashDrawerMovement::withoutGlobalScopes()->count());
        }
    }

    public function test_partial_settlement_overpayment_cap_and_pending_vs_received_lifecycle(): void
    {
        $this->actingAs($this->adminA, 'sanctum');
        /** @var SaleReturnRepository $repo */
        $repo = app(SaleReturnRepository::class);

        // 1. Partial payment (30.00 of 100.00, UNPAID) followed by markAsPaid() logs ONLY delta (70.00), capped at grand_total across repeated calls
        $salePartial = $this->createSaleForTenant($this->tenantA, $this->cashMethodA->id, 10, 25);
        $partialSr = $repo->storeSaleReturn($this->buildReturnPayload($salePartial, [
            'item_quantity' => 4,
            'item_price' => 25,
            'payment_type' => $this->cashMethodA->id,
            'payment_status' => SaleReturn::UNPAID,
            'paid_amount' => 30.00,
        ]));

        $this->assertSame(SaleReturn::UNPAID, (int) $partialSr->payment_status);
        $this->assertEquals(30.00, (float) $partialSr->paid_amount);
        $this->assertEquals(100.00, (float) $partialSr->grand_total);

        $initialMovements = CashDrawerMovement::withoutGlobalScopes()
            ->where('reference_type', 'sale_return')
            ->where('reference_id', $partialSr->id)
            ->orderBy('id')
            ->get();
        $this->assertCount(1, $initialMovements);
        $this->assertSame(DenominationService::toMinor(30.00), (int) $initialMovements->first()->amount_minor);

        $this->actingAs($this->adminA, 'sanctum')
            ->getJson("/api/sales-return/paid/{$partialSr->id}")
            ->assertStatus(200);
        // Repeated calls must remain no-op and never exceed grand_total
        $this->actingAs($this->adminA, 'sanctum')
            ->getJson("/api/sales-return/paid/{$partialSr->id}")
            ->assertStatus(200);
        $this->actingAs($this->adminA, 'sanctum')
            ->getJson("/api/sales-return/paid/{$partialSr->id}")
            ->assertStatus(200);

        $partialSr->refresh();
        $this->assertSame(SaleReturn::PAID, (int) $partialSr->payment_status);
        $this->assertEquals(100.00, (float) $partialSr->paid_amount);

        $allPartialMovements = CashDrawerMovement::withoutGlobalScopes()
            ->where('reference_type', 'sale_return')
            ->where('reference_id', $partialSr->id)
            ->orderBy('id')
            ->get();
        $this->assertCount(2, $allPartialMovements);
        $this->assertSame(DenominationService::toMinor(30.00), (int) $allPartialMovements[0]->amount_minor);
        $this->assertSame(DenominationService::toMinor(70.00), (int) $allPartialMovements[1]->amount_minor);
        $this->assertSame(
            DenominationService::toMinor(100.00),
            (int) $allPartialMovements->sum('amount_minor')
        );

        // 2. PENDING unpaid & already-paid returns preserve PENDING status after markAsPaid() and log cash refund only once
        $salePending = $this->createSaleForTenant($this->tenantA, $this->cashMethodA->id, 10, 25);
        $stockBeforePending = (float) ManageStock::withoutGlobalScopes()
            ->where('warehouse_id', $this->warehouseA->id)
            ->where('product_id', $this->productA->id)
            ->value('quantity');

        $this->actingAs($this->adminA, 'sanctum');
        $pendingUnpaid = $repo->storeSaleReturn($this->buildReturnPayload($salePending, [
            'item_quantity' => 2,
            'item_price' => 25,
            'status' => SaleReturn::PENDING,
            'payment_type' => $this->cashMethodA->id,
            'payment_status' => SaleReturn::UNPAID,
        ]));
        $this->assertSame(SaleReturn::PENDING, (int) $pendingUnpaid->status);
        $this->assertSame(
            $stockBeforePending,
            (float) ManageStock::withoutGlobalScopes()
                ->where('warehouse_id', $this->warehouseA->id)
                ->where('product_id', $this->productA->id)
                ->value('quantity')
        );

        $this->actingAs($this->adminA, 'sanctum')
            ->getJson("/api/sales-return/paid/{$pendingUnpaid->id}")
            ->assertStatus(200);
        $this->actingAs($this->adminA, 'sanctum')
            ->getJson("/api/sales-return/paid/{$pendingUnpaid->id}")
            ->assertStatus(200);

        $pendingUnpaid->refresh();
        $this->assertSame(SaleReturn::PENDING, (int) $pendingUnpaid->status);
        $this->assertSame(SaleReturn::PAID, (int) $pendingUnpaid->payment_status);
        $this->assertEquals(50.00, (float) $pendingUnpaid->paid_amount);
        $this->assertSame(
            1,
            CashDrawerMovement::withoutGlobalScopes()
                ->where('reference_type', 'sale_return')
                ->where('reference_id', $pendingUnpaid->id)
                ->count()
        );
        $this->assertSame(
            DenominationService::toMinor(50.00),
            (int) CashDrawerMovement::withoutGlobalScopes()
                ->where('reference_type', 'sale_return')
                ->where('reference_id', $pendingUnpaid->id)
                ->sum('amount_minor')
        );

        $this->actingAs($this->adminA, 'sanctum');
        $pendingPaid = $repo->storeSaleReturn($this->buildReturnPayload($salePending, [
            'item_quantity' => 1,
            'item_price' => 25,
            'status' => SaleReturn::PENDING,
            'payment_type' => $this->cashMethodA->id,
            'payment_status' => SaleReturn::PAID,
        ]));
        $this->actingAs($this->adminA, 'sanctum')
            ->getJson("/api/sales-return/paid/{$pendingPaid->id}")
            ->assertStatus(200);
        $pendingPaid->refresh();
        $this->assertSame(SaleReturn::PENDING, (int) $pendingPaid->status);
        $this->assertSame(SaleReturn::PAID, (int) $pendingPaid->payment_status);
        $this->assertSame(
            1,
            CashDrawerMovement::withoutGlobalScopes()
                ->where('reference_type', 'sale_return')
                ->where('reference_id', $pendingPaid->id)
                ->count()
        );

        // 3. RECEIVED return preserves RECEIVED status after markAsPaid() and logs cash refund once (and 0 for non-cash)
        $saleReceived = $this->createSaleForTenant($this->tenantA, $this->cashMethodA->id, 10, 25);
        $this->actingAs($this->adminA, 'sanctum');
        $receivedCash = $repo->storeSaleReturn($this->buildReturnPayload($saleReceived, [
            'item_quantity' => 2,
            'item_price' => 25,
            'status' => SaleReturn::RECEIVED,
            'payment_type' => $this->cashMethodA->id,
            'payment_status' => SaleReturn::UNPAID,
        ]));
        $this->actingAs($this->adminA, 'sanctum')
            ->getJson("/api/sales-return/paid/{$receivedCash->id}")
            ->assertStatus(200);
        $this->actingAs($this->adminA, 'sanctum')
            ->getJson("/api/sales-return/paid/{$receivedCash->id}")
            ->assertStatus(200);
        $receivedCash->refresh();
        $this->assertSame(SaleReturn::RECEIVED, (int) $receivedCash->status);
        $this->assertSame(SaleReturn::PAID, (int) $receivedCash->payment_status);
        $this->assertSame(
            1,
            CashDrawerMovement::withoutGlobalScopes()
                ->where('reference_type', 'sale_return')
                ->where('reference_id', $receivedCash->id)
                ->count()
        );

        // 4. Refund paid_amount > grand_total is rejected with 422 across HTTP and repository methods
        $saleOverpay = $this->createSaleForTenant($this->tenantA, $this->cashMethodA->id, 10, 25);
        $this->actingAs($this->adminA, 'sanctum')
            ->postJson('/api/sales-return', $this->buildReturnPayload($saleOverpay, [
                'item_quantity' => 1,
                'item_price' => 25,
                'payment_type' => $this->cashMethodA->id,
                'payment_status' => SaleReturn::PAID,
                'paid_amount' => 25.01,
            ]))
            ->assertStatus(422)
            ->assertJson(['success' => false]);

        $this->actingAs($this->adminA, 'sanctum');
        $this->assertRepositoryRejects422(fn () => $repo->storeSaleReturn($this->buildReturnPayload($saleOverpay, [
            'item_quantity' => 1,
            'item_price' => 25,
            'payment_type' => $this->cashMethodA->id,
            'payment_status' => SaleReturn::PAID,
            'paid_amount' => 30.00,
        ])));
        $this->assertSame(0, SaleReturn::withoutGlobalScopes()->where('sale_id', $saleOverpay->id)->count());

        $legitSr = $repo->storeSaleReturn($this->buildReturnPayload($saleOverpay, [
            'item_quantity' => 1,
            'item_price' => 25,
            'payment_type' => $this->cashMethodA->id,
            'payment_status' => SaleReturn::UNPAID,
        ]));
        $legitItemId = $legitSr->saleReturnItems->first()->id;

        $this->actingAs($this->adminA, 'sanctum')
            ->putJson("/api/sales-return/{$legitSr->id}", $this->buildReturnPayload($saleOverpay, [
                'sale_return_item_id' => $legitItemId,
                'item_quantity' => 1,
                'item_price' => 25,
                'payment_type' => $this->cashMethodA->id,
                'payment_status' => SaleReturn::PAID,
                'paid_amount' => 25.01,
            ]))
            ->assertStatus(422)
            ->assertJson(['success' => false]);

        $this->actingAs($this->adminA, 'sanctum');
        $this->assertRepositoryRejects422(fn () => $repo->updateSaleReturn($this->buildReturnPayload($saleOverpay, [
            'sale_return_item_id' => $legitItemId,
            'item_quantity' => 1,
            'item_price' => 25,
            'payment_type' => $this->cashMethodA->id,
            'payment_status' => SaleReturn::PAID,
            'paid_amount' => 50.00,
        ]), $legitSr->id));

        $this->assertRepositoryRejects422(fn () => $repo->updateSaleReturnCalculation([
            'discount' => 0,
            'tax_rate' => 0,
            'shipping' => 0,
            'payment_type' => $this->cashMethodA->id,
            'payment_status' => SaleReturn::PAID,
            'paid_amount' => 25.01,
        ], $legitSr->id));

        $legitSr->refresh();
        $this->assertSame(SaleReturn::UNPAID, (int) $legitSr->payment_status);
        $this->assertEquals(0.0, (float) ($legitSr->paid_amount ?? 0));
        $this->assertSame(
            0,
            CashDrawerMovement::withoutGlobalScopes()
                ->where('reference_type', 'sale_return')
                ->where('reference_id', $legitSr->id)
                ->count()
        );
    }
}
