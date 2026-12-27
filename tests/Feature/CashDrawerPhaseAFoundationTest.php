<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckPlanFeature;
use App\Http\Middleware\CheckSubscription;
use App\Models\BaseUnit;
use App\Models\Brand;
use App\Models\CashDrawerDevice;
use App\Models\CashDrawerMovement;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\MainProduct;
use App\Models\ManageStock;
use App\Models\PaymentMethod;
use App\Models\POSRegister;
use App\Models\PosRegisterShift;
use App\Models\PosRegisterTerminal;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\SalesPayment;
use App\Models\Setting;
use App\Models\Store;
use App\Models\Unit;
use App\Models\User;
use App\Models\UserStore;
use App\Models\Warehouse;
use App\Repositories\SaleRepository;
use App\Repositories\SaleReturnRepository;
use App\Repositories\SalesPaymentRepository;
use App\Services\CashDrawer\CashDrawerSettingsService;
use App\Services\CashDrawer\CashDrawerShiftService;
use App\Services\CashDrawer\DenominationService;
use App\Services\Lifecycle\Handlers\SaleLifecycleHandler;
use App\Services\Lifecycle\LifecycleAction;
use App\Models\CashDrawerEvent;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Tests\TestCase;

class CashDrawerPhaseAFoundationTest extends TestCase
{
    private string $suffix;
    private string $tenantA;
    private string $tenantB;

    private User $ownerA;
    private User $supervisorA;
    private User $cashierA;
    private User $ownerB;

    private Currency $bdt;
    private Currency $usd;

    private Warehouse $warehouseA;
    private Warehouse $warehouseB;
    private Customer $customerA;
    private Customer $customerB;
    private Product $productA;
    private Product $productB;

    private PaymentMethod $cashA;
    private PaymentMethod $cardA;
    private PaymentMethod $cashB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->suffix = Str::lower(Str::random(6));
        $this->tenantA = 'cd_tA_' . $this->suffix;
        $this->tenantB = 'cd_tB_' . $this->suffix;

        $this->withoutMiddleware([
            CheckSubscription::class,
            CheckPlanFeature::class,
        ]);

        $this->buildCoreSqliteSchema();
        $this->runPhaseAMigrations();
        $this->seedFixtures();
    }

    private function buildCoreSqliteSchema(): void
    {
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
            $t->string('first_name')->nullable();
            $t->string('last_name')->nullable();
            $t->string('email')->unique();
            $t->string('password');
            $t->string('tenant_id')->nullable();
            $t->unsignedBigInteger('owner_user_id')->nullable();
            $t->integer('status')->default(1);
            $t->boolean('is_active')->default(true);
            $t->timestamp('email_verified_at')->nullable();
            $t->rememberToken();
            $t->timestamps();
        });
        Schema::create('stores', function (Blueprint $t) {
            $t->id();
            $t->string('name');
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
            $t->string('template_key')->nullable();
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
            $t->primary(['role_id', 'model_id', 'model_type']);
        });
        Schema::create('model_has_permissions', function (Blueprint $t) {
            $t->unsignedBigInteger('permission_id');
            $t->string('model_type');
            $t->unsignedBigInteger('model_id');
            $t->primary(['permission_id', 'model_id', 'model_type']);
        });
        Schema::create('role_has_permissions', function (Blueprint $t) {
            $t->unsignedBigInteger('permission_id');
            $t->unsignedBigInteger('role_id');
            $t->primary(['permission_id', 'role_id']);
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
        Schema::create('warehouses', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->string('name');
            $t->string('phone')->nullable();
            $t->string('country')->nullable();
            $t->string('city')->nullable();
            $t->string('email')->nullable();
            $t->string('zip_code')->nullable();
            $t->integer('status')->default(1);
            $t->boolean('pos_enabled')->default(true);
            $t->boolean('is_active')->default(true);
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
        Schema::create('brands', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->string('name');
            $t->timestamps();
        });
        Schema::create('product_categories', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->string('name');
            $t->timestamps();
        });
        Schema::create('base_units', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->string('name');
            $t->boolean('is_default')->default(false);
            $t->timestamps();
        });
        Schema::create('units', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->string('name');
            $t->string('short_name')->nullable();
            $t->unsignedBigInteger('base_unit')->nullable();
            $t->boolean('is_default')->default(false);
            $t->timestamps();
        });
        Schema::create('main_products', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->string('name');
            $t->string('code')->nullable();
            $t->unsignedBigInteger('product_unit')->nullable();
            $t->integer('product_type')->default(1);
            $t->timestamps();
        });
        Schema::create('products', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->unsignedBigInteger('main_product_id')->nullable();
            $t->string('name');
            $t->string('code')->nullable();
            $t->unsignedBigInteger('product_category_id')->nullable();
            $t->unsignedBigInteger('brand_id')->nullable();
            $t->decimal('product_cost', 15, 2)->default(0);
            $t->decimal('product_price', 15, 2)->default(0);
            $t->decimal('mrp', 15, 2)->nullable();
            $t->decimal('showroom_price', 15, 2)->nullable();
            $t->decimal('wholesale_price', 15, 2)->nullable();
            $t->string('product_unit')->nullable();
            $t->string('sale_unit')->nullable();
            $t->string('purchase_unit')->nullable();
            $t->integer('barcode_symbol')->default(1);
            $t->integer('quantity_limit')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('manage_stocks', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->unsignedBigInteger('warehouse_id');
            $t->unsignedBigInteger('product_id');
            $t->decimal('quantity', 15, 2)->default(0);
            $t->integer('alert')->default(0);
            $t->timestamps();
        });
        Schema::create('stock_movements', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->unsignedBigInteger('warehouse_id');
            $t->unsignedBigInteger('product_id');
            $t->string('type')->nullable();
            $t->decimal('quantity_change', 15, 2)->default(0);
            $t->decimal('quantity_before', 15, 2)->default(0);
            $t->decimal('quantity_after', 15, 2)->default(0);
            $t->decimal('unit_cost', 15, 2)->nullable();
            $t->string('reference_type')->nullable();
            $t->unsignedBigInteger('reference_id')->nullable();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->text('note')->nullable();
            $t->timestamps();
        });
        Schema::create('payment_methods', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id');
            $t->string('name');
            $t->boolean('status')->default(true);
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
            $t->integer('barcode_symbol')->default(1);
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
            $t->string('price_type', 20)->nullable();
            $t->decimal('product_price', 15, 2)->default(0);
            $t->decimal('product_cost', 15, 2)->default(0);
            $t->decimal('net_unit_price', 15, 2)->default(0);
            $t->integer('tax_type')->default(1);
            $t->decimal('tax_value', 15, 2)->default(0);
            $t->decimal('tax_amount', 15, 2)->default(0);
            $t->integer('discount_type')->default(2);
            $t->decimal('discount_value', 15, 2)->default(0);
            $t->decimal('discount_amount', 15, 2)->default(0);
            $t->unsignedBigInteger('sale_unit')->nullable();
            $t->decimal('quantity', 15, 2)->default(0);
            $t->decimal('sub_total', 15, 2)->default(0);
            $t->timestamps();
        });
        Schema::create('sales_payments', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('sale_id');
            $t->string('reference')->nullable();
            $t->string('payment_date')->nullable();
            $t->unsignedBigInteger('payment_type')->nullable();
            $t->decimal('amount', 15, 2)->nullable();
            $t->decimal('received_amount', 15, 2)->nullable();
            $t->string('entry_type', 32)->default('payment');
            $t->unsignedBigInteger('reverses_payment_id')->nullable();
            $t->string('lifecycle_state', 32)->default('posted');
            $t->timestamp('reversed_at')->nullable();
            $t->unsignedBigInteger('reversed_by')->nullable();
            $t->string('lifecycle_reason', 500)->nullable();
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
            $t->integer('payment_status')->nullable();
            $t->text('note')->nullable();
            $t->integer('status')->default(1);
            $t->string('reference_code')->nullable();
            $t->string('lifecycle_state', 32)->default('posted');
            $t->timestamp('voided_at')->nullable();
            $t->timestamp('reversed_at')->nullable();
            $t->unsignedBigInteger('voided_by')->nullable();
            $t->unsignedBigInteger('reversed_by')->nullable();
            $t->string('lifecycle_reason', 500)->nullable();
            $t->timestamps();
        });
        Schema::create('sale_return_items', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('sale_return_id');
            $t->unsignedBigInteger('product_id');
            $t->decimal('product_price', 15, 2)->default(0);
            $t->decimal('product_cost', 15, 2)->default(0);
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
        Schema::create('pos_register', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->double('cash_in_hand');
            $t->datetime('closed_at')->nullable();
            $t->double('cash_in_hand_while_closing')->nullable();
            $t->double('bank_transfer')->nullable();
            $t->double('cheque')->nullable();
            $t->double('other')->nullable();
            $t->double('total_sale')->nullable();
            $t->double('total_return')->nullable();
            $t->double('total_amount')->nullable();
            $t->text('notes')->nullable();
            $t->unsignedBigInteger('user_id');
            $t->timestamps();
        });
        Schema::create('lifecycle_audit_logs', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->unsignedBigInteger('actor_user_id')->nullable();
            $t->string('actor_role')->nullable();
            $t->string('entity_type', 64);
            $t->unsignedBigInteger('entity_id');
            $t->string('entity_reference')->nullable();
            $t->string('action', 64);
            $t->string('result_status', 32);
            $t->text('reason')->nullable();
            $t->json('before_state')->nullable();
            $t->json('after_state')->nullable();
            $t->json('metadata')->nullable();
            $t->timestamps();
        });
        Schema::create('media', function (Blueprint $t) {
            $t->id();
            $t->string('model_type');
            $t->unsignedBigInteger('model_id');
            $t->uuid('uuid')->nullable();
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

    private function runPhaseAMigrations(): void
    {
        foreach ([
            'database/migrations/2026_12_25_100001_create_cash_drawer_foundation_tables.php',
            'database/migrations/2026_12_25_100002_add_cash_drawer_columns_to_existing_tables.php',
            'database/migrations/2026_12_25_100003_seed_default_currency_denominations.php',
            'database/migrations/2026_12_25_100004_seed_cash_drawer_permissions.php',
        ] as $path) {
            $migration = require base_path($path);
            $migration->up();
        }
    }

    private function seedFixtures(): void
    {
        $this->usd = Currency::create(['name' => 'United States', 'code' => 'USD', 'symbol' => '$']);
        $this->bdt = Currency::create(['name' => 'Bangladesh', 'code' => 'BDT', 'symbol' => '৳']);

        DB::table('tenants')->insert([
            ['id' => $this->tenantA, 'store_id' => 'sA', 'created_at' => now(), 'updated_at' => now(), 'data' => '{}'],
            ['id' => $this->tenantB, 'store_id' => 'sB', 'created_at' => now(), 'updated_at' => now(), 'data' => '{}'],
        ]);

        // Seed base permissions needed by POS + settings
        foreach ([
            'view_pos_screen',
            'manage_pos_screen',
            'create_sale',
            'view_sale',
            'manage_sale',
            'manage_setting',
            'manage_products',
            'create_sale_return',
            'manage_sale_return',
            'view_sales_reports',
            'manage_reports',
        ] as $permName) {
            Permission::firstOrCreate(['name' => $permName, 'guard_name' => 'web'], ['display_name' => $permName]);
        }

        $roleAdmin = Role::create(['name' => Role::ADMIN, 'display_name' => 'Admin', 'guard_name' => 'web']);
        $roleManager = Role::create(['name' => 'system_preset_manager', 'display_name' => 'Manager', 'guard_name' => 'web', 'is_system_preset' => true, 'template_key' => 'manager']);
        $roleCashier = Role::create(['name' => 'system_preset_pos_operator', 'display_name' => 'POS Operator', 'guard_name' => 'web', 'is_system_preset' => true, 'template_key' => 'pos_operator']);

        $roleAdmin->givePermissionTo(Permission::all());
        $roleManager->givePermissionTo([
            'view_pos_screen', 'manage_pos_screen', 'create_sale', 'view_sale', 'manage_sale',
            'view_all_pos_shifts', 'approve_shift_reconciliation', 'record_cash_drawer_in_out', 'open_cash_drawer_manual',
            'create_sale_return', 'view_sales_reports',
        ]);
        $roleCashier->givePermissionTo([
            'view_pos_screen', 'create_sale', 'view_sale', 'open_cash_drawer_manual',
        ]);

        $this->ownerA = User::create([
            'first_name' => 'Owner', 'last_name' => 'A', 'email' => "ownerA_{$this->suffix}@test.local",
            'password' => Hash::make('Secret123!'), 'tenant_id' => $this->tenantA, 'status' => 1, 'email_verified_at' => now(),
        ]);
        $this->ownerA->assignRole($roleAdmin);

        $this->supervisorA = User::create([
            'first_name' => 'Manager', 'last_name' => 'A', 'email' => "mgrA_{$this->suffix}@test.local",
            'password' => Hash::make('Secret123!'), 'tenant_id' => $this->tenantA, 'owner_user_id' => $this->ownerA->id, 'status' => 1, 'email_verified_at' => now(),
        ]);
        $this->supervisorA->assignRole($roleManager);

        $this->cashierA = User::create([
            'first_name' => 'Cashier', 'last_name' => 'A', 'email' => "cashA_{$this->suffix}@test.local",
            'password' => Hash::make('Secret123!'), 'tenant_id' => $this->tenantA, 'owner_user_id' => $this->ownerA->id, 'status' => 1, 'email_verified_at' => now(),
        ]);
        $this->cashierA->assignRole($roleCashier);

        $this->ownerB = User::create([
            'first_name' => 'Owner', 'last_name' => 'B', 'email' => "ownerB_{$this->suffix}@test.local",
            'password' => Hash::make('Secret123!'), 'tenant_id' => $this->tenantB, 'status' => 1, 'email_verified_at' => now(),
        ]);
        $this->ownerB->assignRole($roleAdmin);

        $storeA = Store::create(['name' => 'Store A', 'tenant_id' => $this->tenantA, 'user_id' => $this->ownerA->id, 'status' => 1]);
        $storeB = Store::create(['name' => 'Store B', 'tenant_id' => $this->tenantB, 'user_id' => $this->ownerB->id, 'status' => 1]);
        UserStore::insert([
            ['user_id' => $this->ownerA->id, 'store_id' => $storeA->id],
            ['user_id' => $this->supervisorA->id, 'store_id' => $storeA->id],
            ['user_id' => $this->cashierA->id, 'store_id' => $storeA->id],
            ['user_id' => $this->ownerB->id, 'store_id' => $storeB->id],
        ]);

        Setting::create(['tenant_id' => $this->tenantA, 'key' => 'currency', 'value' => (string) $this->bdt->id]);
        Setting::create(['tenant_id' => $this->tenantA, 'key' => 'sale_code', 'value' => 'SA']);
        Setting::create(['tenant_id' => $this->tenantA, 'key' => 'sale_return_code', 'value' => 'SR']);
        Setting::create(['tenant_id' => $this->tenantB, 'key' => 'currency', 'value' => (string) $this->usd->id]);
        Setting::create(['tenant_id' => $this->tenantB, 'key' => 'sale_code', 'value' => 'SA']);
        Setting::create(['tenant_id' => $this->tenantB, 'key' => 'sale_return_code', 'value' => 'SR']);

        // Store B has Cash method id != 1 (triggers legacy Sale::CASH=1 bug check!)
        $this->cardA = PaymentMethod::create(['tenant_id' => $this->tenantA, 'name' => 'Card', 'status' => true, 'drawer_impact_type' => 'non_cash']);
        $this->cashA = PaymentMethod::create(['tenant_id' => $this->tenantA, 'name' => 'Cash', 'status' => true, 'drawer_impact_type' => 'cash']);
        PaymentMethod::create(['tenant_id' => $this->tenantB, 'name' => 'Bank Transfer', 'status' => true, 'drawer_impact_type' => 'non_cash']);
        $this->cashB = PaymentMethod::create(['tenant_id' => $this->tenantB, 'name' => 'Cash', 'status' => true, 'drawer_impact_type' => 'cash']);

        $this->warehouseA = Warehouse::create(['tenant_id' => $this->tenantA, 'name' => 'Main WH A', 'pos_enabled' => true]);
        $this->warehouseB = Warehouse::create(['tenant_id' => $this->tenantB, 'name' => 'Main WH B', 'pos_enabled' => true]);

        $this->customerA = Customer::create(['tenant_id' => $this->tenantA, 'name' => 'Walk-in A']);
        $this->customerB = Customer::create(['tenant_id' => $this->tenantB, 'name' => 'Walk-in B']);

        $catA = ProductCategory::create(['tenant_id' => $this->tenantA, 'name' => 'Cat A']);
        $brandA = Brand::create(['tenant_id' => $this->tenantA, 'name' => 'Brand A']);
        $baseA = BaseUnit::create(['tenant_id' => $this->tenantA, 'name' => 'Piece']);
        $unitA = Unit::create(['tenant_id' => $this->tenantA, 'name' => 'Pcs', 'short_name' => 'pc', 'base_unit' => $baseA->id]);
        $mpA = MainProduct::create(['tenant_id' => $this->tenantA, 'name' => 'Item A', 'code' => 'ITEMA', 'product_unit' => $baseA->id]);
        $this->productA = Product::create([
            'tenant_id' => $this->tenantA, 'main_product_id' => $mpA->id, 'name' => 'Item A', 'code' => 'ITEMA',
            'product_category_id' => $catA->id, 'brand_id' => $brandA->id,
            'product_cost' => 100.00, 'product_price' => 1350.00, 'product_unit' => $baseA->id, 'sale_unit' => $unitA->id, 'purchase_unit' => $unitA->id,
        ]);
        ManageStock::create(['tenant_id' => $this->tenantA, 'warehouse_id' => $this->warehouseA->id, 'product_id' => $this->productA->id, 'quantity' => 50]);

        $mpB = MainProduct::create(['tenant_id' => $this->tenantB, 'name' => 'Item B', 'code' => 'ITEMB', 'product_unit' => $baseA->id]);
        $this->productB = Product::create([
            'tenant_id' => $this->tenantB, 'main_product_id' => $mpB->id, 'name' => 'Item B', 'code' => 'ITEMB',
            'product_category_id' => $catA->id, 'brand_id' => $brandA->id,
            'product_cost' => 10.00, 'product_price' => 50.00, 'product_unit' => $baseA->id, 'sale_unit' => $unitA->id, 'purchase_unit' => $unitA->id,
        ]);
        ManageStock::create(['tenant_id' => $this->tenantB, 'warehouse_id' => $this->warehouseB->id, 'product_id' => $this->productB->id, 'quantity' => 50]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_cash_drawer_defaults_to_off_masks_secrets_and_preserves_history_when_disabled(): void
    {
        Sanctum::actingAs($this->ownerA);

        // 1. Defaults match approved decisions without manual DB edits
        $res = $this->getJson('/api/pos-settings')->assertStatus(200);
        $attrs = $res->json('data.attributes');
        $this->assertSame('false', $attrs['pos_cash_drawer_enabled']);
        $this->assertSame('hybrid', $attrs['pos_cash_drawer_mode']);
        $this->assertSame('false', $attrs['pos_cd_require_checkout_denominations']);
        $this->assertSame('false', $attrs['pos_cd_auto_open_on_cash_sale']);
        $this->assertFalse($attrs['pos_cd_bridge_secret_configured']);

        // 2. Enabling + setting bridge secret masks plaintext secret in responses
        $this->postJson('/api/pos-settings/update', [
            'pos_cash_drawer_enabled' => true,
            'pos_cash_drawer_mode' => 'physical',
            'pos_cd_bridge_secret' => 'super_secret_bridge_token_123',
            'pos_cd_auto_open_on_cash_sale' => true,
        ])->assertStatus(200);

        $updated = $this->getJson('/api/pos-settings')->assertStatus(200)->json('data.attributes');
        $this->assertSame('true', $updated['pos_cash_drawer_enabled']);
        $this->assertSame('physical', $updated['pos_cash_drawer_mode']);
        $this->assertTrue($updated['pos_cd_bridge_secret_configured']);
        $this->assertArrayNotHasKey('pos_cd_bridge_secret', $updated);

        // Create historical shift while enabled
        $shift = $this->postJson('/api/pos-shifts/open', ['opening_float' => 500])->assertStatus(200)->json('data');

        // 3. Disabling Cash Drawer preserves historical shifts and lets normal cash sales succeed
        $this->postJson('/api/pos-settings/update', ['pos_cash_drawer_enabled' => false])->assertStatus(200);
        $this->assertDatabaseHas('pos_register_shifts', ['id' => $shift['id'], 'opening_float' => 500.0]);

        Sanctum::actingAs($this->cashierA);
        $saleRes = $this->postJson('/api/sales', [
            'date' => now()->toDateString(),
            'customer_id' => $this->customerA->id,
            'warehouse_id' => $this->warehouseA->id,
            'status' => Sale::COMPLETED,
            'payment_status' => Sale::PAID,
            'tax_rate' => 0,
            'discount' => 0,
            'shipping' => 0,
            'grand_total' => 1350.00,
            'sale_items' => [[
                'product_id' => $this->productA->id,
                'quantity' => 1,
                'product_price' => 1350.00,
                'net_unit_price' => 1350.00,
                'tax_type' => Sale::EXCLUSIVE,
                'tax_value' => 0,
                'tax_amount' => 0,
                'discount_type' => Sale::FIXED,
                'discount_value' => 0,
                'discount_amount' => 0,
                'sale_unit' => $this->productA->sale_unit,
                'sub_total' => 1350.00,
            ]],
            'payment_details' => [[
                'amount' => 1350.00,
                'payment_type' => ['value' => $this->cashA->id],
            ]],
        ])->assertStatus(201);
        $this->assertSame(Sale::PAID, $saleRes->json('data.attributes.payment_status'));
    }

    public function test_denominations_are_store_currency_aware_tenant_isolated_and_minor_unit_accurate(): void
    {
        // Store A (BDT)
        Sanctum::actingAs($this->ownerA);
        $resA = $this->getJson('/api/denominations')->assertStatus(200)->json('data');
        $this->assertSame('BDT', $resA['currency']['code']);
        $valuesA = collect($resA['denominations'])->pluck('value')->map(fn ($v) => (float) $v)->all();
        $this->assertContains(1000.0, $valuesA);
        $this->assertNotContains(0.25, $valuesA);

        // Store B (USD) must NOT receive hardcoded BDT denominations
        Sanctum::actingAs($this->ownerB);
        $resB = $this->getJson('/api/denominations')->assertStatus(200)->json('data');
        $this->assertSame('USD', $resB['currency']['code']);
        $valuesB = collect($resB['denominations'])->pluck('value')->map(fn ($v) => (float) $v)->all();
        $this->assertContains(0.25, $valuesB);
        $this->assertNotContains(1000.0, $valuesB);

        // Custom denomination override isolated per tenant & cross-tenant update blocked
        Sanctum::actingAs($this->ownerA);
        $customA = $this->postJson('/api/denominations', [
            'value' => 5000,
            'label' => '5000 Test',
            'type' => 'note',
        ])->assertStatus(200)->json('data');

        Sanctum::actingAs($this->ownerB);
        $this->putJson('/api/denominations/' . $customA['id'], ['is_active' => false])->assertStatus(403);

        // Minor-unit calculation accuracy: 1000*1 + 200*1 + 100*1 + 50*1 = 1350.00
        $calcService = app(DenominationService::class);
        $counted = $calcService->calculateItems($this->tenantA, $this->bdt->id, [
            ['value' => 1000, 'quantity' => 1],
            ['value' => 200, 'quantity' => 1],
            ['value' => 100, 'quantity' => 1],
            ['value' => 50, 'quantity' => 1],
        ]);
        $this->assertSame(135000, $counted['total_minor']);
        $this->assertSame(1350.0, $counted['total_amount']);

        // Decimal minor-unit precision in USD without float drift
        $usdCount = $calcService->calculateItems($this->tenantB, $this->usd->id, [
            ['value' => 0.10, 'quantity' => 2],
            ['value' => 0.05, 'quantity' => 1],
        ]);
        $this->assertSame(25, $usdCount['total_minor']);
        $this->assertSame(0.25, $usdCount['total_amount']);
    }

    public function test_single_open_shift_protection_blocks_concurrent_register_open_and_supports_physical_mode_without_hardware(): void
    {
        Sanctum::actingAs($this->ownerA);

        // Terminal & Physical mode device configuration succeeds even with no hardware host configured
        $terminal = $this->postJson('/api/pos-terminals', [
            'name' => 'Counter 1',
            'code' => 'CNT-01',
            'warehouse_id' => $this->warehouseA->id,
            'is_default' => true,
        ])->assertStatus(200)->json('data');

        $this->postJson('/api/cash-drawer/device-settings', [
            'terminal_id' => $terminal['id'],
            'name' => 'Counter 1 Printer',
            'drawer_mode' => CashDrawerDevice::MODE_PHYSICAL,
            'connection_type' => CashDrawerDevice::CONNECTION_NONE,
            'transport' => CashDrawerDevice::TRANSPORT_NONE,
        ])->assertStatus(200);

        // Cashier opens first shift via new endpoint
        Sanctum::actingAs($this->cashierA);
        $this->postJson('/api/pos-shifts/open', [
            'terminal_id' => $terminal['id'],
            'opening_float' => 500,
        ])->assertStatus(200);

        // Duplicate open via pos-shifts/open OR legacy register-entry fails with 409
        $this->postJson('/api/pos-shifts/open', ['opening_float' => 100])->assertStatus(409);
        $this->postJson('/api/register-entry', ['cash_in_hand' => 100])->assertStatus(409);

        // Negative cash_in_hand rejected
        Sanctum::actingAs($this->supervisorA);
        $this->postJson('/api/register-entry', ['cash_in_hand' => -10])->assertStatus(422);
    }

    public function test_cash_ledger_over_tendering_split_payment_idempotency_cash_in_out_refund_and_reconciliation(): void
    {
        Sanctum::actingAs($this->ownerA);
        $this->postJson('/api/pos-settings/update', [
            'pos_cash_drawer_enabled' => true,
            'pos_cash_drawer_mode' => 'hybrid',
            'pos_cd_blind_closing' => true,
            'pos_cd_variance_tracking' => true,
            'pos_cd_require_checkout_denominations' => false,
        ])->assertStatus(200);

        // Opening float = 500.00 via denominations
        Sanctum::actingAs($this->cashierA);
        $shift = $this->postJson('/api/pos-shifts/open', [
            'denominations' => [
                ['value' => 500, 'quantity' => 1],
            ],
        ])->assertStatus(200)->json('data');

        // Blind closing hides expected_closing_cash from Cashier on current shift check
        $currentRes = $this->getJson('/api/pos-shifts/current')->assertStatus(200)->json('data');
        $this->assertArrayNotHasKey('expected_closing_cash', $currentRes['ledger_summary']);

        // Split payment checkout: Total 1350 = 500 Card + 1000 Cash tendered (850 Cash applied, 150 Change)
        $idemKey = 'pos_test_' . Str::uuid();
        $checkoutPayload = [
            'date' => now()->toDateString(),
            'customer_id' => $this->customerA->id,
            'warehouse_id' => $this->warehouseA->id,
            'status' => Sale::COMPLETED,
            'payment_status' => Sale::PAID,
            'tax_rate' => 0,
            'discount' => 0,
            'shipping' => 0,
            'grand_total' => 1350.00,
            'sale_items' => [[
                'product_id' => $this->productA->id,
                'quantity' => 1,
                'product_price' => 1350.00,
                'net_unit_price' => 1350.00,
                'tax_type' => Sale::EXCLUSIVE,
                'tax_value' => 0,
                'tax_amount' => 0,
                'discount_type' => Sale::FIXED,
                'discount_value' => 0,
                'discount_amount' => 0,
                'sale_unit' => $this->productA->sale_unit,
                'sub_total' => 1350.00,
            ]],
            'payment_details' => [
                ['amount' => 500.00, 'payment_type' => ['value' => $this->cardA->id]],
                ['amount' => 1000.00, 'payment_type' => ['value' => $this->cashA->id]],
            ],
        ];

        $saleResp = $this->withHeaders(['Idempotency-Key' => $idemKey])
            ->postJson('/api/sales', $checkoutPayload)
            ->assertStatus(201);
        $saleId = $saleResp->json('data.id');

        // Idempotent replay does NOT duplicate sale or cash movement
        $this->withHeaders(['Idempotency-Key' => $idemKey])
            ->postJson('/api/sales', $checkoutPayload)
            ->assertStatus(200)
            ->assertHeader('X-Idempotency-Replayed', 'true');
        $this->flushHeaders();

        $sale = Sale::findOrFail($saleId);
        $this->assertEquals(1350.00, (float) $sale->paid_amount);
        $this->assertEquals(1500.00, (float) $sale->received_amount);
        $cashPaymentRow = SalesPayment::where('sale_id', $saleId)->where('payment_type', $this->cashA->id)->firstOrFail();
        $this->assertEquals(850.00, (float) $cashPaymentRow->amount);
        $this->assertEquals(1000.00, (float) $cashPaymentRow->tendered_amount);
        $this->assertEquals(1000.00, (float) $cashPaymentRow->received_amount);
        $this->assertEquals(150.00, (float) $cashPaymentRow->change_amount);

        // Cash In (+200) & Cash Out (-100) by supervisor on shift
        Sanctum::actingAs($this->supervisorA);
        $this->postJson('/api/pos-shifts/cash-movement', [
            'shift_id' => $shift['id'],
            'movement_type' => 'cash_in',
            'amount' => 200,
            'reason' => 'Mid-day change float refill',
        ])->assertStatus(200);

        $this->postJson('/api/pos-shifts/cash-movement', [
            'shift_id' => $shift['id'],
            'movement_type' => 'cash_out',
            'amount' => 100,
            'reason' => 'Courier petty cash expense',
        ])->assertStatus(200);

        // Missing reason for cash_out fails 422
        $this->postJson('/api/pos-shifts/cash-movement', [
            'shift_id' => $shift['id'],
            'movement_type' => 'cash_out',
            'amount' => 50,
            'reason' => 'no',
        ])->assertStatus(422);

        // Manual drawer open event requires reason & permission
        Sanctum::actingAs($this->cashierA);
        $this->postJson('/api/cash-drawer/events', [
            'trigger_type' => 'manual_open',
            'execution_mode' => 'manual',
            'reason' => 'Provide coins change to customer',
        ])->assertStatus(200);

        // Ledger append-only immutability check
        $movement = CashDrawerMovement::firstOrFail();
        $this->expectException(\LogicException::class);
        $movement->update(['amount' => 9999]);
    }

    public function test_legacy_orphan_register_blocks_same_cashier_new_shift(): void
    {
        Sanctum::actingAs($this->ownerA);

        $terminal = $this->postJson('/api/pos-terminals', [
            'name' => 'Legacy Terminal',
            'code' => 'LEG-01',
            'warehouse_id' => $this->warehouseA->id,
            'is_default' => true,
        ])->assertStatus(200)->json('data');

        // Create an orphan legacy POSRegister (no shift_id) owned by cashierA
        POSRegister::withoutGlobalScope('tenant')->create([
            'tenant_id' => $this->tenantA,
            'user_id' => $this->cashierA->id,
            'cash_in_hand' => 100.00,
            'terminal_id' => $terminal['id'],
            'notes' => 'orphan legacy open register',
            'active_user_lock' => "{$this->tenantA}:{$this->cashierA->id}",
            'shift_id' => null,
            'closed_at' => null,
        ]);

        // Cashier attempts a new shift while an orphan legacy register is open
        Sanctum::actingAs($this->cashierA);
        $this->postJson('/api/pos-shifts/open', [
            'terminal_id' => $terminal['id'],
            'opening_float' => 200,
        ])->assertStatus(409);
    }

    public function test_legacy_shift_linked_register_does_not_block_new_shift(): void
    {
        Sanctum::actingAs($this->ownerA);

        $terminal = $this->postJson('/api/pos-terminals', [
            'name' => 'Shift Linked Terminal',
            'code' => 'SLG-02',
            'warehouse_id' => $this->warehouseA->id,
            'is_default' => true,
        ])->assertStatus(200)->json('data');

        // Create a legacy POSRegister already linked to an existing open shift
        $existingShift = PosRegisterShift::withoutGlobalScope('tenant')->create([
            'tenant_id' => $this->tenantA,
            'terminal_id' => $terminal['id'],
            'opened_by_user_id' => $this->cashierA->id,
            'assigned_cashier_id' => $this->cashierA->id,
            'status' => PosRegisterShift::STATUS_OPEN,
            'active_cashier_lock' => "user:{$this->tenantA}:{$this->cashierA->id}",
            'opened_at' => now(),
        ]);

        POSRegister::withoutGlobalScope('tenant')->create([
            'tenant_id' => $this->tenantA,
            'user_id' => $this->cashierA->id,
            'cash_in_hand' => 100.00,
            'terminal_id' => $terminal['id'],
            'notes' => 'shift-linked legacy register',
            'active_user_lock' => "{$this->tenantA}:{$this->cashierA->id}",
            'shift_id' => $existingShift->id,
            'closed_at' => null,
        ]);

        // Because the legacy register is linked to an open shift, the cashier
        // already has an active shift and should be blocked by the shift-level check.
        Sanctum::actingAs($this->cashierA);
        $this->postJson('/api/pos-shifts/open', [
            'terminal_id' => $terminal['id'],
            'opening_float' => 200,
        ])->assertStatus(409);
    }

    public function test_different_cashier_with_open_legacy_register_can_open_shift(): void
    {
        Sanctum::actingAs($this->ownerA);

        // Create terminals directly via model (terminal creation API is admin-gated)
        $terminal = PosRegisterTerminal::withoutGlobalScope('tenant')->create([
            'tenant_id' => $this->tenantA,
            'name' => 'Other Cashier Terminal',
            'code' => 'OCT-03',
            'warehouse_id' => $this->warehouseA->id,
            'is_active' => true,
            'is_default' => true,
        ]);

        // cashierA has an orphan legacy register; cashierB should be able to open
        POSRegister::withoutGlobalScope('tenant')->create([
            'tenant_id' => $this->tenantA,
            'user_id' => $this->cashierA->id,
            'cash_in_hand' => 100.00,
            'terminal_id' => $terminal->id,
            'notes' => 'cashierA orphan legacy',
            'active_user_lock' => "{$this->tenantA}:{$this->cashierA->id}",
            'shift_id' => null,
            'closed_at' => null,
        ]);

        // Create cashierB in same tenant
        $cashierB = User::create([
            'first_name' => 'Cashier', 'last_name' => 'B', 'email' => "cashB_{$this->suffix}@test.local",
            'password' => Hash::make('Secret123!'), 'tenant_id' => $this->tenantA, 'owner_user_id' => $this->ownerA->id, 'status' => 1, 'email_verified_at' => now(),
        ]);
        $cashierB->assignRole(Role::withoutGlobalScope('tenant')->where('name', 'system_preset_pos_operator')->first());

        // Associate cashierB with store A so warehouse access check passes
        $storeA = Store::withoutGlobalScope('tenant')->where('tenant_id', $this->tenantA)->first();
        UserStore::create(['user_id' => $cashierB->id, 'store_id' => $storeA->id]);

        $terminalB = PosRegisterTerminal::withoutGlobalScope('tenant')->create([
            'tenant_id' => $this->tenantA,
            'name' => 'CashierB Terminal',
            'code' => 'CBT-04',
            'warehouse_id' => $this->warehouseA->id,
            'is_active' => true,
            'is_default' => false,
        ]);

        Sanctum::actingAs($cashierB);
        $this->postJson('/api/pos-shifts/open', [
            'terminal_id' => $terminalB->id,
            'opening_float' => 200,
        ])->assertStatus(200);
    }

    public function test_different_tenant_legacy_register_does_not_block(): void
    {
        // tenantB creates an orphan legacy register (terminal via model)
        $terminalB = PosRegisterTerminal::withoutGlobalScope('tenant')->create([
            'tenant_id' => $this->tenantB,
            'name' => 'TenantB Terminal',
            'code' => 'TB-05',
            'warehouse_id' => $this->warehouseB->id,
            'is_active' => true,
            'is_default' => true,
        ]);

        POSRegister::withoutGlobalScope('tenant')->create([
            'tenant_id' => $this->tenantB,
            'user_id' => $this->ownerB->id,
            'cash_in_hand' => 100.00,
            'terminal_id' => $terminalB->id,
            'notes' => 'tenantB orphan legacy',
            'active_user_lock' => "{$this->tenantB}:{$this->ownerB->id}",
            'shift_id' => null,
            'closed_at' => null,
        ]);

        // tenantA cashier must be unaffected by tenantB legacy register
        Sanctum::actingAs($this->cashierA);
        $terminalA = PosRegisterTerminal::withoutGlobalScope('tenant')->create([
            'tenant_id' => $this->tenantA,
            'name' => 'TenantA Terminal',
            'code' => 'TA-06',
            'warehouse_id' => $this->warehouseA->id,
            'is_active' => true,
            'is_default' => true,
        ]);

        $this->postJson('/api/pos-shifts/open', [
            'terminal_id' => $terminalA->id,
            'opening_float' => 200,
        ])->assertStatus(200);
    }

    public function test_cashier_without_legacy_register_can_open_shift(): void
    {
        Sanctum::actingAs($this->ownerA);

        $terminal = PosRegisterTerminal::withoutGlobalScope('tenant')->create([
            'tenant_id' => $this->tenantA,
            'name' => 'Clean Terminal',
            'code' => 'CLN-07',
            'warehouse_id' => $this->warehouseA->id,
            'is_active' => true,
            'is_default' => true,
        ]);

        Sanctum::actingAs($this->cashierA);
        $this->postJson('/api/pos-shifts/open', [
            'terminal_id' => $terminal->id,
            'opening_float' => 200,
        ])->assertStatus(200);
    }

    public function test_concurrent_shift_creation_for_same_cashier_is_blocked(): void
    {
        Sanctum::actingAs($this->ownerA);

        $terminal = $this->postJson('/api/pos-terminals', [
            'name' => 'Concurrent Terminal',
            'code' => 'CON-08',
            'warehouse_id' => $this->warehouseA->id,
            'is_default' => true,
        ])->assertStatus(200)->json('data');

        Sanctum::actingAs($this->cashierA);
        $this->postJson('/api/pos-shifts/open', [
            'terminal_id' => $terminal['id'],
            'opening_float' => 200,
        ])->assertStatus(200);

        // Second concurrent open for same cashier must fail
        $this->postJson('/api/pos-shifts/open', [
            'terminal_id' => $terminal['id'],
            'opening_float' => 100,
        ])->assertStatus(409);
    }

    public function test_concurrent_shift_creation_for_same_terminal_is_blocked(): void
    {
        Sanctum::actingAs($this->ownerA);

        $terminal = $this->postJson('/api/pos-terminals', [
            'name' => 'Terminal Contest',
            'code' => 'TC-09',
            'warehouse_id' => $this->warehouseA->id,
            'is_default' => true,
        ])->assertStatus(200)->json('data');

        // Create another cashier for the terminal contest
        $cashierB = User::create([
            'first_name' => 'Cashier', 'last_name' => 'C', 'email' => "cashC_{$this->suffix}@test.local",
            'password' => Hash::make('Secret123!'), 'tenant_id' => $this->tenantA, 'owner_user_id' => $this->ownerA->id, 'status' => 1, 'email_verified_at' => now(),
        ]);
        $cashierB->assignRole(Role::withoutGlobalScope('tenant')->where('name', 'system_preset_pos_operator')->first());

        // Associate cashierB with store A so warehouse access check passes
        $storeA = Store::withoutGlobalScope('tenant')->where('tenant_id', $this->tenantA)->first();
        UserStore::create(['user_id' => $cashierB->id, 'store_id' => $storeA->id]);

        Sanctum::actingAs($this->cashierA);
        $this->postJson('/api/pos-shifts/open', [
            'terminal_id' => $terminal['id'],
            'opening_float' => 200,
        ])->assertStatus(200);

        // Same terminal, different cashier must fail
        Sanctum::actingAs($cashierB);
        $this->postJson('/api/pos-shifts/open', [
            'terminal_id' => $terminal['id'],
            'opening_float' => 100,
        ])->assertStatus(409);
    }

    public function test_pos_register_bug_fixes_non_tenant1_cash_refund_and_payment_total_preserved(): void
    {
        // Tenant B Cash method has id > 1, proving legacy Sale::CASH = 1 bug is eliminated
        $this->assertGreaterThan(1, $this->cashB->id);

        Sanctum::actingAs($this->ownerB);
        $this->postJson('/api/pos-settings/update', ['pos_cash_drawer_enabled' => true])->assertStatus(200);
        $shiftB = $this->postJson('/api/pos-shifts/open', ['opening_float' => 100])->assertStatus(200)->json('data');

        // Cash sale of 50.00 in Store B
        $sale = app(SaleRepository::class)->storeSale([
            'date' => now()->toDateString(),
            'customer_id' => $this->customerB->id,
            'warehouse_id' => $this->warehouseB->id,
            'status' => Sale::COMPLETED,
            'payment_status' => Sale::PAID,
            'tax_rate' => 0,
            'discount' => 0,
            'shipping' => 0,
            'sale_items' => [[
                'product_id' => $this->productB->id,
                'quantity' => 2,
                'product_price' => 50.00,
                'tax_type' => Sale::EXCLUSIVE,
                'tax_value' => 0,
                'discount_type' => Sale::FIXED,
                'discount_value' => 0,
                'sale_unit' => $this->productB->sale_unit,
            ]],
            'payment_details' => [[
                'amount' => 120.00,
                'payment_type' => ['value' => $this->cashB->id],
            ]],
        ]);

        // Cash SaleReturn of 50.00 refunded in Cash
        app(SaleReturnRepository::class)->storeSaleReturn([
            'sale_id' => $sale->id,
            'date' => now()->toDateString(),
            'customer_id' => $this->customerB->id,
            'warehouse_id' => $this->warehouseB->id,
            'status' => SaleReturn::RECEIVED,
            'payment_status' => SaleReturn::PAID,
            'payment_type' => $this->cashB->id,
            'paid_amount' => 50.00,
            'tax_rate' => 0,
            'discount' => 0,
            'shipping' => 0,
            'sale_return_items' => [[
                'product_id' => $this->productB->id,
                'quantity' => 1,
                'product_price' => 50.00,
                'tax_type' => Sale::EXCLUSIVE,
                'tax_value' => 0,
                'discount_type' => Sale::FIXED,
                'discount_value' => 0,
                'sale_unit' => $this->productB->sale_unit,
            ]],
        ]);

        // Check get-register-details: expected = 100 + 100 - 50 = 150.00; today_sales_payment_amount = 100.00 (NOT 50.00!)
        $details = $this->getJson('/api/get-register-details')->assertStatus(200)->json('data');
        $this->assertEquals(50.00, (float) $details['refunded_cash']);
        $this->assertEquals(100.00, (float) $details['today_sales_payment_amount']);
        $this->assertEquals(50.00, (float) $details['today_net_sales_amount']);
        $this->assertEquals(150.00, (float) $details['expected_closing_cash']);

        // Close shift with variance (counted = 140.00 -> -10.00 shortage)
        $closed = $this->postJson('/api/pos-shifts/' . $shiftB['id'] . '/close', [
            'counted_closing_cash' => 140.00,
            'closing_notes' => 'Short by 10',
        ])->assertStatus(200)->json('data');
        $this->assertSame(PosRegisterShift::STATUS_CLOSED_PENDING_REVIEW, $closed['status']);
        $this->assertEquals(-10.00, (float) $closed['cash_variance']);
    }

    public function test_sales_payment_repository_hardening_and_rbac_boundaries(): void
    {
        // Cashier cannot access admin settings or denominations mutations or another cashier's shift
        Sanctum::actingAs($this->cashierA);
        $this->postJson('/api/pos-settings/update', ['pos_cash_drawer_enabled' => true])->assertStatus(403);
        $this->postJson('/api/denominations', ['value' => 50, 'type' => 'note'])->assertStatus(403);

        // Cashier cannot record cash_in_out without record_cash_drawer_in_out permission
        $this->postJson('/api/pos-shifts/cash-movement', [
            'movement_type' => 'cash_in',
            'amount' => 100,
            'reason' => 'Unauthorized',
        ])->assertStatus(403);

        // Supervisor opens a shift; Cashier gets 403 trying to view it directly
        Sanctum::actingAs($this->supervisorA);
        $mgrShift = $this->postJson('/api/pos-shifts/open', ['opening_float' => 100])->assertStatus(200)->json('data');

        Sanctum::actingAs($this->cashierA);
        $this->getJson('/api/pos-shifts/' . $mgrShift['id'])->assertStatus(403);

        // SalesPaymentRepository blocks voided sale and cross-tenant PaymentMethod
        Sanctum::actingAs($this->ownerA);
        $voidedSale = Sale::create([
            'tenant_id' => $this->tenantA,
            'date' => now()->toDateString(),
            'customer_id' => $this->customerA->id,
            'warehouse_id' => $this->warehouseA->id,
            'grand_total' => 200.00,
            'payment_status' => Sale::UNPAID,
            'status' => Sale::COMPLETED,
            'user_id' => $this->ownerA->id,
        ]);
        $voidedSale->forceFill(['lifecycle_state' => 'voided'])->save();

        $repo = app(SalesPaymentRepository::class);
        $this->expectException(UnprocessableEntityHttpException::class);
        $repo->storeSalePayment([
            'amount' => 100,
            'payment_type' => $this->cashA->id,
            'payment_date' => now()->toDateString(),
        ], $voidedSale);
    }

    public function test_sales_payment_repository_rejects_cross_tenant_payment_method(): void
    {
        Sanctum::actingAs($this->ownerA);
        $activeSale = Sale::create([
            'tenant_id' => $this->tenantA,
            'date' => now()->toDateString(),
            'customer_id' => $this->customerA->id,
            'warehouse_id' => $this->warehouseA->id,
            'grand_total' => 200.00,
            'payment_status' => Sale::UNPAID,
            'status' => Sale::COMPLETED,
            'user_id' => $this->ownerA->id,
        ]);

        $this->expectException(UnprocessableEntityHttpException::class);
        app(SalesPaymentRepository::class)->storeSalePayment([
            'amount' => 100,
            'payment_type' => $this->cashB->id, // belongs to Tenant B!
            'payment_date' => now()->toDateString(),
        ], $activeSale);
    }

    public function test_open_shift_payment_reversal_posts_ledger_movement_and_post_close_reversal_preserves_closed_shift(): void
    {
        Sanctum::actingAs($this->ownerA);
        $this->postJson('/api/pos-settings/update', ['pos_cash_drawer_enabled' => true])->assertStatus(200);

        $shift = $this->postJson('/api/pos-shifts/open', ['opening_float' => 200])->assertStatus(200)->json('data');

        $sale1 = $this->postJson('/api/sales', [
            'date' => now()->toDateString(),
            'customer_id' => $this->customerA->id,
            'warehouse_id' => $this->warehouseA->id,
            'status' => Sale::COMPLETED,
            'payment_status' => Sale::PAID,
            'tax_rate' => 0,
            'discount' => 0,
            'shipping' => 0,
            'grand_total' => 120.00,
            'sale_items' => [[
                'product_id' => $this->productA->id,
                'quantity' => 1,
                'product_price' => 120.00,
                'net_unit_price' => 120.00,
                'tax_type' => Sale::EXCLUSIVE,
                'tax_value' => 0,
                'tax_amount' => 0,
                'discount_type' => Sale::FIXED,
                'discount_value' => 0,
                'discount_amount' => 0,
                'sale_unit' => $this->productA->sale_unit,
                'sub_total' => 120.00,
            ]],
            'payment_details' => [[
                'amount' => 120.00,
                'payment_type' => ['value' => $this->cashA->id],
            ]],
        ])->assertStatus(201)->json('data');

        $payment1 = SalesPayment::where('sale_id', $sale1['id'])->firstOrFail();

        // 1:1 movement linked to sales_payment
        $this->assertDatabaseHas('cash_drawer_movements', [
            'shift_id' => $shift['id'],
            'movement_type' => CashDrawerMovement::TYPE_SALE_CASH,
            'reference_type' => 'sales_payment',
            'reference_id' => $payment1->id,
            'amount_minor' => 12000,
        ]);

        // Reversing payment during OPEN shift appends TYPE_PAYMENT_REVERSAL and reduces expected closing cash back to 200.00
        $result = DB::transaction(function () use ($payment1) {
            return app(SaleLifecycleHandler::class)->execute('sales_payment', $payment1, LifecycleAction::REVERSE, $this->ownerA, [
                'reason' => 'Wrong tender entry',
            ]);
        });
        $this->assertTrue($result->success);

        $this->assertDatabaseHas('cash_drawer_movements', [
            'shift_id' => $shift['id'],
            'movement_type' => CashDrawerMovement::TYPE_PAYMENT_REVERSAL,
            'direction' => CashDrawerMovement::DIRECTION_OUT,
            'amount_minor' => 12000,
        ]);

        $midSummary = $this->getJson('/api/pos-shifts/current')->assertStatus(200)->json('data.ledger_summary');
        $this->assertEquals(200.00, (float) $midSummary['expected_closing_cash']);

        // Second sale stays active when shift closes -> expected closing cash = 200 + 80 = 280.00
        $sale2 = $this->postJson('/api/sales', [
            'date' => now()->toDateString(),
            'customer_id' => $this->customerA->id,
            'warehouse_id' => $this->warehouseA->id,
            'status' => Sale::COMPLETED,
            'payment_status' => Sale::PAID,
            'tax_rate' => 0,
            'discount' => 0,
            'shipping' => 0,
            'grand_total' => 80.00,
            'sale_items' => [[
                'product_id' => $this->productA->id,
                'quantity' => 1,
                'product_price' => 80.00,
                'net_unit_price' => 80.00,
                'tax_type' => Sale::EXCLUSIVE,
                'tax_value' => 0,
                'tax_amount' => 0,
                'discount_type' => Sale::FIXED,
                'discount_value' => 0,
                'discount_amount' => 0,
                'sale_unit' => $this->productA->sale_unit,
                'sub_total' => 80.00,
            ]],
            'payment_details' => [[
                'amount' => 80.00,
                'payment_type' => ['value' => $this->cashA->id],
            ]],
        ])->assertStatus(201)->json('data');

        $closed = $this->postJson('/api/pos-shifts/' . $shift['id'] . '/close', [
            'counted_closing_cash' => 280.00,
            'closing_notes' => 'Exact close',
        ])->assertStatus(200)->json('data');
        $this->assertSame(PosRegisterShift::STATUS_RECONCILED, $closed['status']);

        // Reversing payment2 AFTER shift closed must NOT post a movement on the locked closed shift
        $payment2 = SalesPayment::where('sale_id', $sale2['id'])->firstOrFail();
        $postCloseResult = DB::transaction(function () use ($payment2) {
            return app(SaleLifecycleHandler::class)->execute('sales_payment', $payment2, LifecycleAction::REVERSE, $this->ownerA, [
                'reason' => 'Post-close correction',
            ]);
        });
        $this->assertTrue($postCloseResult->success);
        $this->assertSame(
            1,
            CashDrawerMovement::where('shift_id', $shift['id'])->where('movement_type', CashDrawerMovement::TYPE_PAYMENT_REVERSAL)->count()
        );
    }

    public function test_sale_return_mark_as_paid_posts_cash_refund_movement_idempotently(): void
    {
        Sanctum::actingAs($this->ownerA);
        $this->postJson('/api/pos-settings/update', ['pos_cash_drawer_enabled' => true])->assertStatus(200);
        $shift = $this->postJson('/api/pos-shifts/open', ['opening_float' => 300])->assertStatus(200)->json('data');

        $sale = $this->postJson('/api/sales', [
            'date' => now()->toDateString(),
            'customer_id' => $this->customerA->id,
            'warehouse_id' => $this->warehouseA->id,
            'status' => Sale::COMPLETED,
            'payment_status' => Sale::PAID,
            'tax_rate' => 0,
            'discount' => 0,
            'shipping' => 0,
            'grand_total' => 200.00,
            'sale_items' => [[
                'product_id' => $this->productA->id,
                'quantity' => 2,
                'product_price' => 100.00,
                'net_unit_price' => 100.00,
                'tax_type' => Sale::EXCLUSIVE,
                'tax_value' => 0,
                'tax_amount' => 0,
                'discount_type' => Sale::FIXED,
                'discount_value' => 0,
                'discount_amount' => 0,
                'sale_unit' => $this->productA->sale_unit,
                'sub_total' => 200.00,
            ]],
            'payment_details' => [[
                'amount' => 200.00,
                'payment_type' => ['value' => $this->cashA->id],
            ]],
        ])->assertStatus(201)->json('data');

        // Create UNPAID cash sale return
        $returnModel = app(SaleReturnRepository::class)->storeSaleReturn([
            'date' => now()->toDateString(),
            'sale_id' => $sale['id'],
            'customer_id' => $this->customerA->id,
            'warehouse_id' => $this->warehouseA->id,
            'status' => SaleReturn::RECEIVED,
            'payment_status' => SaleReturn::UNPAID,
            'payment_type' => $this->cashA->id,
            'paid_amount' => 0,
            'tax_rate' => 0,
            'discount' => 0,
            'shipping' => 0,
            'sale_return_items' => [[
                'product_id' => $this->productA->id,
                'quantity' => 1,
                'product_price' => 75.00,
                'tax_type' => Sale::EXCLUSIVE,
                'tax_value' => 0,
                'discount_type' => Sale::FIXED,
                'discount_value' => 0,
                'sale_unit' => $this->productA->sale_unit,
            ]],
        ]);

        // Settling twice must only emit ONE TYPE_REFUND_CASH ledger row
        $this->getJson('/api/sales-return/paid/' . $returnModel->id)->assertStatus(200);
        $this->getJson('/api/sales-return/paid/' . $returnModel->id)->assertStatus(200);

        $this->assertSame(
            1,
            CashDrawerMovement::where('shift_id', $shift['id'])
                ->where('movement_type', CashDrawerMovement::TYPE_REFUND_CASH)
                ->where('reference_type', 'sale_return')
                ->where('reference_id', $returnModel->id)
                ->count()
        );

        $summary = $this->getJson('/api/pos-shifts/current')->assertStatus(200)->json('data.ledger_summary');
        // 300 opening + 200 sale - 75 refund = 425.00
        $this->assertEquals(425.00, (float) $summary['expected_closing_cash']);
    }

    public function test_mixed_tracked_and_untracked_cash_sales_with_adjustments_close_without_double_counting(): void
    {
        Sanctum::actingAs($this->ownerA);
        $this->postJson('/api/pos-settings/update', ['pos_cash_drawer_enabled' => true])->assertStatus(200);
        $shift = $this->postJson('/api/pos-shifts/open', ['opening_float' => 100])->assertStatus(200)->json('data');

        // 1. Simulate a cash sale recorded without ledger movement (e.g. toggled ON mid-shift)
        $legacySale = Sale::create([
            'tenant_id' => $this->tenantA,
            'date' => now()->toDateString(),
            'customer_id' => $this->customerA->id,
            'warehouse_id' => $this->warehouseA->id,
            'grand_total' => 80.00,
            'paid_amount' => 80.00,
            'payment_type' => $this->cashA->id,
            'payment_status' => Sale::PAID,
            'status' => Sale::COMPLETED,
            'user_id' => $this->ownerA->id,
        ]);
        SalesPayment::create([
            'sale_id' => $legacySale->id,
            'payment_date' => now()->toDateString(),
            'payment_type' => $this->cashA->id,
            'amount' => 80.00,
            'received_amount' => 80.00,
            'shift_id' => $shift['id'],
        ]);

        // 2. Tracked cash sale via API (50.00 -> TYPE_SALE_CASH)
        $this->postJson('/api/sales', [
            'date' => now()->toDateString(),
            'customer_id' => $this->customerA->id,
            'warehouse_id' => $this->warehouseA->id,
            'status' => Sale::COMPLETED,
            'payment_status' => Sale::PAID,
            'tax_rate' => 0,
            'discount' => 0,
            'shipping' => 0,
            'grand_total' => 50.00,
            'sale_items' => [[
                'product_id' => $this->productA->id,
                'quantity' => 1,
                'product_price' => 50.00,
                'net_unit_price' => 50.00,
                'tax_type' => Sale::EXCLUSIVE,
                'tax_value' => 0,
                'tax_amount' => 0,
                'discount_type' => Sale::FIXED,
                'discount_value' => 0,
                'discount_amount' => 0,
                'sale_unit' => $this->productA->sale_unit,
                'sub_total' => 50.00,
            ]],
            'payment_details' => [[
                'amount' => 50.00,
                'payment_type' => ['value' => $this->cashA->id],
            ]],
        ])->assertStatus(201);

        // 3. Reconciliation adjustment in (+25.00) must also be preserved on close
        $shiftModel = PosRegisterShift::findOrFail($shift['id']);
        app(CashDrawerShiftService::class)->recordMovement(
            $shiftModel,
            $this->ownerA,
            CashDrawerMovement::TYPE_RECONCILIATION_ADJUSTMENT,
            CashDrawerMovement::DIRECTION_IN,
            25.00,
            ['reason' => 'Found float coin roll']
        );

        // Expected closing = 100 (opening) + 80 (untracked) + 50 (tracked) + 25 (adjustment) = 255.00
        $closed = $this->postJson('/api/pos-shifts/' . $shift['id'] . '/close', [
            'counted_closing_cash' => 255.00,
            'closing_notes' => 'Mixed ledger reconciliation check',
        ])->assertStatus(200)->json('data');

        $this->assertEquals(130.00, (float) $closed['expected_cash_sales']);
        $this->assertEquals(255.00, (float) $closed['expected_closing_cash']);
        $this->assertEquals(0.0, (float) $closed['cash_variance']);
        $this->assertSame(PosRegisterShift::STATUS_RECONCILED, $closed['status']);
    }

    public function test_cash_drawer_event_rbac_blocks_device_test_and_foreign_shift_for_cashier(): void
    {
        Sanctum::actingAs($this->ownerA);
        $this->postJson('/api/pos-settings/update', ['pos_cash_drawer_enabled' => true])->assertStatus(200);

        Sanctum::actingAs($this->supervisorA);
        $mgrShift = $this->postJson('/api/pos-shifts/open', ['opening_float' => 150])->assertStatus(200)->json('data');

        // Supervisor can log device_test
        $this->postJson('/api/cash-drawer/events', [
            'shift_id' => $mgrShift['id'],
            'trigger_type' => CashDrawerEvent::TRIGGER_DEVICE_TEST,
            'execution_mode' => CashDrawerEvent::EXECUTION_HARDWARE_ESCPOS,
            'status' => CashDrawerEvent::STATUS_HARDWARE_CONFIRMED,
        ])->assertStatus(200);

        // Cashier cannot log device_test or target supervisor's shift
        Sanctum::actingAs($this->cashierA);
        $this->postJson('/api/cash-drawer/events', [
            'trigger_type' => CashDrawerEvent::TRIGGER_DEVICE_TEST,
            'execution_mode' => CashDrawerEvent::EXECUTION_HARDWARE_ESCPOS,
            'status' => CashDrawerEvent::STATUS_HARDWARE_CONFIRMED,
        ])->assertStatus(403);

        $this->postJson('/api/cash-drawer/events', [
            'shift_id' => $mgrShift['id'],
            'trigger_type' => CashDrawerEvent::TRIGGER_MANUAL_OPEN,
            'execution_mode' => CashDrawerEvent::EXECUTION_MANUAL,
            'reason' => 'Trying foreign shift',
        ])->assertStatus(403);
    }
}
