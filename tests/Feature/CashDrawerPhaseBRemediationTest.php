<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckPlanFeature;
use App\Http\Middleware\CheckSubscription;
use App\Models\BaseUnit;
use App\Models\Brand;
use App\Models\CashDrawerDevice;
use App\Models\CashDrawerEvent;
use App\Models\CashDrawerMovement;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\LifecycleAuditLog;
use App\Models\MainProduct;
use App\Models\ManageStock;
use App\Models\PaymentMethod;
use App\Models\PosRegisterShift;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Role;
use App\Models\Sale;
use App\Models\Setting;
use App\Models\Store;
use App\Models\Unit;
use App\Models\User;
use App\Models\UserStore;
use App\Models\Warehouse;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class CashDrawerPhaseBRemediationTest extends TestCase
{
    private string $suffix;
    private string $tenantA;
    private string $tenantB;

    private User $accountOwnerA;
    private User $storeAdminA;
    private User $managerA;
    private User $managerA2;
    private User $cashierA;
    private User $cashierA2;
    private User $ownerB;

    private Currency $bdt;
    private Warehouse $warehouseA;
    private Customer $customerA;
    private Product $productA;
    private PaymentMethod $cashA;
    private PaymentMethod $cardA;

    protected function setUp(): void
    {
        parent::setUp();

        $this->suffix = Str::lower(Str::random(6));
        $this->tenantA = 'rem_tA_' . $this->suffix;
        $this->tenantB = 'rem_tB_' . $this->suffix;

        $this->withoutMiddleware([
            CheckSubscription::class,
            CheckPlanFeature::class,
        ]);

        $this->buildCoreSqliteSchema();
        $this->runPhaseMigrations();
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
            $t->unsignedBigInteger('store_id')->nullable();
            $t->unsignedBigInteger('actor_user_id')->nullable();
            $t->string('actor_name')->nullable();
            $t->string('actor_role')->nullable();
            $t->string('entity_type', 64);
            $t->string('entity_id', 64);
            $t->string('entity_reference')->nullable();
            $t->string('action', 64);
            $t->text('reason')->nullable();
            $t->json('before_values')->nullable();
            $t->json('after_values')->nullable();
            $t->json('related_transaction_ids')->nullable();
            $t->unsignedBigInteger('approval_request_id')->nullable();
            $t->unsignedBigInteger('approved_by_user_id')->nullable();
            $t->string('approved_by_role')->nullable();
            $t->string('correlation_id')->nullable();
            $t->string('ip_address')->nullable();
            $t->string('user_agent')->nullable();
            $t->timestamp('created_at')->nullable();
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

    private function runPhaseMigrations(): void
    {
        foreach ([
            'database/migrations/2026_12_25_100001_create_cash_drawer_foundation_tables.php',
            'database/migrations/2026_12_25_100002_add_cash_drawer_columns_to_existing_tables.php',
            'database/migrations/2026_12_25_100003_seed_default_currency_denominations.php',
            'database/migrations/2026_12_25_100004_seed_cash_drawer_permissions.php',
            'database/migrations/2026_12_25_100005_add_idempotency_to_cash_drawer_events.php',
        ] as $path) {
            $migration = require base_path($path);
            $migration->up();
        }
    }

    private function seedFixtures(): void
    {
        $this->bdt = Currency::create(['name' => 'Bangladesh', 'code' => 'BDT', 'symbol' => '৳']);

        DB::table('tenants')->insert([
            ['id' => $this->tenantA, 'store_id' => 'sA', 'created_at' => now(), 'updated_at' => now(), 'data' => '{}'],
            ['id' => $this->tenantB, 'store_id' => 'sB', 'created_at' => now(), 'updated_at' => now(), 'data' => '{}'],
        ]);

        foreach ([
            'view_dashboard', 'view_pos_screen', 'manage_pos_screen',
            'create_sale', 'view_sale', 'manage_sale',
            'manage_setting', 'manage_products', 'view_products',
            'create_sale_return', 'manage_sale_return',
            'view_sales_reports', 'manage_reports',
        ] as $permName) {
            Permission::firstOrCreate(['name' => $permName, 'guard_name' => 'web'], ['display_name' => $permName]);
        }

        $roleOwner = Role::create(['name' => Role::ADMIN, 'display_name' => 'Admin', 'guard_name' => 'web']);
        $roleStoreAdmin = Role::create(['name' => 'system_preset_admin', 'display_name' => 'Store Admin', 'guard_name' => 'web', 'is_system_preset' => true, 'template_key' => 'admin']);
        $roleManager = Role::create(['name' => 'system_preset_manager', 'display_name' => 'Manager', 'guard_name' => 'web', 'is_system_preset' => true, 'template_key' => 'manager']);
        $roleCashier = Role::create(['name' => 'system_preset_pos_operator', 'display_name' => 'POS Operator', 'guard_name' => 'web', 'is_system_preset' => true, 'template_key' => 'pos_operator']);

        $roleOwner->givePermissionTo(Permission::all());
        $roleStoreAdmin->givePermissionTo(Permission::all());
        $roleManager->givePermissionTo([
            'view_pos_screen', 'manage_pos_screen', 'create_sale', 'view_sale', 'manage_sale',
            'view_all_pos_shifts', 'approve_shift_reconciliation', 'record_cash_drawer_in_out', 'open_cash_drawer_manual',
            'create_sale_return', 'view_sales_reports',
        ]);
        $roleCashier->givePermissionTo([
            'view_pos_screen', 'create_sale', 'view_sale', 'open_cash_drawer_manual',
        ]);

        $this->accountOwnerA = User::create([
            'first_name' => 'Owner', 'last_name' => 'A', 'email' => "ownerA_{$this->suffix}@test.local",
            'password' => Hash::make('Secret123!'), 'tenant_id' => $this->tenantA, 'status' => 1, 'email_verified_at' => now(),
        ]);
        $this->accountOwnerA->assignRole($roleOwner);

        $this->storeAdminA = User::create([
            'first_name' => 'StoreAdmin', 'last_name' => 'A', 'email' => "sadminA_{$this->suffix}@test.local",
            'password' => Hash::make('Secret123!'), 'tenant_id' => $this->tenantA, 'owner_user_id' => $this->accountOwnerA->id, 'status' => 1, 'email_verified_at' => now(),
        ]);
        $this->storeAdminA->assignRole($roleStoreAdmin);

        $this->managerA = User::create([
            'first_name' => 'Manager', 'last_name' => 'One', 'email' => "mgr1A_{$this->suffix}@test.local",
            'password' => Hash::make('Secret123!'), 'tenant_id' => $this->tenantA, 'owner_user_id' => $this->accountOwnerA->id, 'status' => 1, 'email_verified_at' => now(),
        ]);
        $this->managerA->assignRole($roleManager);

        $this->managerA2 = User::create([
            'first_name' => 'Manager', 'last_name' => 'Two', 'email' => "mgr2A_{$this->suffix}@test.local",
            'password' => Hash::make('Secret123!'), 'tenant_id' => $this->tenantA, 'owner_user_id' => $this->accountOwnerA->id, 'status' => 1, 'email_verified_at' => now(),
        ]);
        $this->managerA2->assignRole($roleManager);

        $this->cashierA = User::create([
            'first_name' => 'Cashier', 'last_name' => 'One', 'email' => "cash1A_{$this->suffix}@test.local",
            'password' => Hash::make('Secret123!'), 'tenant_id' => $this->tenantA, 'owner_user_id' => $this->accountOwnerA->id, 'status' => 1, 'email_verified_at' => now(),
        ]);
        $this->cashierA->assignRole($roleCashier);

        $this->cashierA2 = User::create([
            'first_name' => 'Cashier', 'last_name' => 'Two', 'email' => "cash2A_{$this->suffix}@test.local",
            'password' => Hash::make('Secret123!'), 'tenant_id' => $this->tenantA, 'owner_user_id' => $this->accountOwnerA->id, 'status' => 1, 'email_verified_at' => now(),
        ]);
        $this->cashierA2->assignRole($roleCashier);

        $this->ownerB = User::create([
            'first_name' => 'Owner', 'last_name' => 'B', 'email' => "ownerB_{$this->suffix}@test.local",
            'password' => Hash::make('Secret123!'), 'tenant_id' => $this->tenantB, 'status' => 1, 'email_verified_at' => now(),
        ]);
        $this->ownerB->assignRole($roleOwner);

        $storeA = Store::create(['name' => 'Store A', 'tenant_id' => $this->tenantA, 'user_id' => $this->accountOwnerA->id, 'status' => 1]);
        $storeB = Store::create(['name' => 'Store B', 'tenant_id' => $this->tenantB, 'user_id' => $this->ownerB->id, 'status' => 1]);
        foreach ([$this->accountOwnerA, $this->storeAdminA, $this->managerA, $this->managerA2, $this->cashierA, $this->cashierA2] as $u) {
            UserStore::create(['user_id' => $u->id, 'store_id' => $storeA->id]);
        }
        UserStore::create(['user_id' => $this->ownerB->id, 'store_id' => $storeB->id]);

        Setting::create(['tenant_id' => $this->tenantA, 'key' => 'currency', 'value' => (string) $this->bdt->id]);
        Setting::create(['tenant_id' => $this->tenantA, 'key' => 'sale_code', 'value' => 'SA']);

        $this->cardA = PaymentMethod::create(['tenant_id' => $this->tenantA, 'name' => 'Card', 'status' => true, 'drawer_impact_type' => 'non_cash']);
        $this->cashA = PaymentMethod::create(['tenant_id' => $this->tenantA, 'name' => 'Cash', 'status' => true, 'drawer_impact_type' => 'cash']);

        $this->warehouseA = Warehouse::create(['tenant_id' => $this->tenantA, 'name' => 'Main WH A', 'pos_enabled' => true]);
        $this->customerA = Customer::create(['tenant_id' => $this->tenantA, 'name' => 'Walk-in A']);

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
        ManageStock::create(['tenant_id' => $this->tenantA, 'warehouse_id' => $this->warehouseA->id, 'product_id' => $this->productA->id, 'quantity' => 100]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function makeSalePayload(array $paymentDetails, array $overrides = []): array
    {
        return array_merge([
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
            'payment_details' => $paymentDetails,
        ], $overrides);
    }

    public function test_cd_b_01_and_cd_b_06_reconciliation_dispute_and_audit_trail(): void
    {
        Sanctum::actingAs($this->accountOwnerA);
        $this->postJson('/api/pos-settings/update', [
            'pos_cash_drawer_enabled' => true,
            'pos_cd_variance_tracking' => true,
        ])->assertStatus(200);

        Sanctum::actingAs($this->cashierA);
        $shift = $this->postJson('/api/pos-shifts/open', ['opening_float' => 500])->assertStatus(200)->json('data');
        $closed = $this->postJson('/api/pos-shifts/' . $shift['id'] . '/close', [
            'counted_closing_cash' => 450,
            'closing_notes' => 'Short 50',
        ])->assertStatus(200)->json('data');
        $this->assertSame(PosRegisterShift::STATUS_CLOSED_PENDING_REVIEW, $closed['status']);

        // 1. Supervisor marks shift disputed (recount allowed once on closed_pending_review)
        Sanctum::actingAs($this->managerA);
        $disputed = $this->postJson('/api/pos-shifts/' . $shift['id'] . '/reconcile', [
            'status' => 'disputed',
            'approval_notes' => 'Verified shortage of 50',
        ])->assertStatus(200)->json('data');
        $this->assertSame(PosRegisterShift::STATUS_DISPUTED, $disputed['status']);
        $this->assertEquals(450.0, (float) $disputed['counted_closing_cash']);
        $this->assertEquals(-50.0, (float) $disputed['cash_variance']);

        $this->assertDatabaseHas('lifecycle_audit_logs', [
            'entity_type' => 'pos_register_shift',
            'entity_id' => (string) $shift['id'],
            'action' => 'reconcile_disputed',
            'actor_user_id' => $this->managerA->id,
        ]);

        // 2. Repeated disputed submission & recount attempts on disputed shift are rejected
        $this->postJson('/api/pos-shifts/' . $shift['id'] . '/reconcile', [
            'status' => 'disputed',
            'approval_notes' => 'Repeating dispute',
        ])->assertStatus(422);

        $this->postJson('/api/pos-shifts/' . $shift['id'] . '/reconcile', [
            'status' => 'reconciled',
            'approval_notes' => 'Without resolve_dispute flag',
        ])->assertStatus(422);

        Sanctum::actingAs($this->managerA2);
        $this->postJson('/api/pos-shifts/' . $shift['id'] . '/reconcile', [
            'status' => 'reconciled',
            'resolve_dispute' => true,
            'approval_notes' => 'Attempt recount on disputed',
            'recount_denominations' => [['value' => 500, 'quantity' => 1]],
        ])->assertStatus(422);

        // Same supervisor cannot self-resolve their own dispute (non-owner)
        Sanctum::actingAs($this->managerA);
        $this->postJson('/api/pos-shifts/' . $shift['id'] . '/reconcile', [
            'status' => 'reconciled',
            'resolve_dispute' => true,
            'approval_notes' => 'Self resolve',
        ])->assertStatus(422);

        // 3. Second supervisor resolves dispute preserving original count & variance
        Sanctum::actingAs($this->managerA2);
        $resolved = $this->postJson('/api/pos-shifts/' . $shift['id'] . '/reconcile', [
            'status' => 'reconciled',
            'resolve_dispute' => true,
            'approval_notes' => 'Shortage deducted per policy',
        ])->assertStatus(200)->json('data');

        $this->assertSame(PosRegisterShift::STATUS_RECONCILED, $resolved['status']);
        $this->assertEquals(450.0, (float) $resolved['counted_closing_cash']);
        $this->assertEquals(-50.0, (float) $resolved['cash_variance']);
        $this->assertSame(1, LifecycleAuditLog::where('action', 'resolve_disputed_shift')->where('entity_id', (string) $shift['id'])->count());

        // 4. Reconciled shift is locked permanently
        $this->postJson('/api/pos-shifts/' . $shift['id'] . '/reconcile', [
            'status' => 'reconciled',
            'approval_notes' => 'Repeat after reconciled',
        ])->assertStatus(422);
    }

    public function test_cd_b_02_blind_closing_redacts_all_five_endpoints_for_cashier_and_preserves_supervisor_access(): void
    {
        Sanctum::actingAs($this->accountOwnerA);
        $this->postJson('/api/pos-settings/update', [
            'pos_cash_drawer_enabled' => true,
            'pos_cd_blind_closing' => true,
            'pos_cd_variance_tracking' => true,
        ])->assertStatus(200);

        Sanctum::actingAs($this->cashierA);
        $shift = $this->postJson('/api/pos-shifts/open', ['opening_float' => 500])->assertStatus(200)->json('data');
        $shiftId = $shift['id'];

        $this->postJson('/api/sales', $this->makeSalePayload([
            ['amount' => 1350.00, 'payment_type' => ['value' => $this->cashA->id]],
        ]))->assertStatus(201);

        Sanctum::actingAs($this->managerA);
        $this->postJson('/api/pos-shifts/cash-movement', [
            'shift_id' => $shiftId,
            'movement_type' => 'cash_in',
            'amount' => 200,
            'reason' => 'Float top up',
        ])->assertStatus(200);
        $this->postJson('/api/pos-shifts/cash-movement', [
            'shift_id' => $shiftId,
            'movement_type' => 'cash_out',
            'amount' => 100,
            'reason' => 'Petty payout',
        ])->assertStatus(200);

        $sensitiveKeys = [
            'opening_float',
            'expected_cash_sales',
            'expected_cash_refunds',
            'expected_cash_in',
            'expected_cash_out',
            'expected_closing_cash',
            'cash_variance',
            'method_totals_snapshot',
            'movements',
            'cash_counts',
        ];

        // Assert cashier responses omit all sensitive keys
        Sanctum::actingAs($this->cashierA);
        $cur = $this->getJson('/api/pos-shifts/current')->assertStatus(200)->json('data');
        $this->assertTrue($cur['ledger_summary']['blind_closing']);
        foreach (['opening_float', 'cash_sales', 'cash_refunds', 'cash_in', 'cash_out', 'payment_reversals', 'adjustments_net', 'expected_closing_cash'] as $k) {
            $this->assertArrayNotHasKey($k, $cur['ledger_summary']);
        }
        foreach ($sensitiveKeys as $k) {
            $this->assertArrayNotHasKey($k, $cur['shift']);
        }

        $idx = $this->getJson('/api/pos-shifts')->assertStatus(200)->json('data.data.0');
        foreach ($sensitiveKeys as $k) {
            $this->assertArrayNotHasKey($k, $idx);
        }

        $show = $this->getJson('/api/pos-shifts/' . $shiftId)->assertStatus(200)->json('data');
        foreach ($sensitiveKeys as $k) {
            $this->assertArrayNotHasKey($k, $show);
        }

        $reg = $this->getJson('/api/get-register-details')->assertStatus(200)->json('data');
        $this->assertTrue($reg['blind_closing']);
        foreach (['expected_closing_cash', 'total_cash_amount', 'cash_in_hand', 'cash_in', 'cash_out', 'today_sales_cash_payment', 'todays_specific_sales_cash_payment', 'today_sales_payment_amount', 'today_sales_amount', 'refunded_cash', 'payment_methods'] as $k) {
            $this->assertArrayNotHasKey($k, $reg);
        }

        $closed = $this->postJson('/api/pos-shifts/' . $shiftId . '/close', [
            'counted_closing_cash' => 1900,
        ])->assertStatus(200)->json('data');
        foreach ($sensitiveKeys as $k) {
            $this->assertArrayNotHasKey($k, $closed);
        }

        // Closed shift stays redacted for cashier on show & index
        $showClosed = $this->getJson('/api/pos-shifts/' . $shiftId)->assertStatus(200)->json('data');
        foreach ($sensitiveKeys as $k) {
            $this->assertArrayNotHasKey($k, $showClosed);
        }

        // Supervisor retains full access to expected closing cash (1950) & variance (-50)
        Sanctum::actingAs($this->managerA);
        $supShow = $this->getJson('/api/pos-shifts/' . $shiftId)->assertStatus(200)->json('data');
        $this->assertEquals(1950.0, (float) $supShow['expected_closing_cash']);
        $this->assertEquals(-50.0, (float) $supShow['cash_variance']);
        $this->assertNotEmpty($supShow['movements']);
    }

    public function test_cd_b_03_cd_b_05_and_cd_b_10_checkout_allocation_paid_integrity_and_idempotency(): void
    {
        Sanctum::actingAs($this->accountOwnerA);
        $this->postJson('/api/pos-settings/update', [
            'pos_cash_drawer_enabled' => true,
            'pos_cd_require_checkout_denominations' => true,
        ])->assertStatus(200);

        Sanctum::actingAs($this->cashierA);
        $shift = $this->postJson('/api/pos-shifts/open', ['opening_float' => 100])->assertStatus(200)->json('data');

        // CD-B-03: Zero-applied-cash split (Card 1350 + Cash 500) rejected 422 even with or without denoms
        $this->postJson('/api/sales', $this->makeSalePayload([
            ['amount' => 1350.00, 'payment_type' => ['value' => $this->cardA->id]],
            ['amount' => 500.00, 'payment_type' => ['value' => $this->cashA->id]],
        ]))->assertStatus(422);

        $this->postJson('/api/sales', $this->makeSalePayload([
            ['amount' => 1350.00, 'payment_type' => ['value' => $this->cardA->id]],
            ['amount' => 500.00, 'payment_type' => ['value' => $this->cashA->id]],
        ], [
            'tendered_denominations' => [['value' => 500, 'quantity' => 1]],
        ]))->assertStatus(422);

        // CD-B-05: PAID with underpayment (500 on 1350) rejected 422
        $this->postJson('/api/sales', $this->makeSalePayload([
            ['amount' => 500.00, 'payment_type' => ['value' => $this->cashA->id]],
        ], [
            'tendered_denominations' => [['value' => 500, 'quantity' => 1]],
        ]))->assertStatus(422);

        // CD-B-05: PAID with amount=500 & tendered_amount=1500 rejected 422
        $this->postJson('/api/sales', $this->makeSalePayload([
            ['amount' => 500.00, 'tendered_amount' => 1500.00, 'payment_type' => ['value' => $this->cashA->id]],
        ], [
            'tendered_denominations' => [['value' => 1000, 'quantity' => 1], ['value' => 500, 'quantity' => 1]],
        ]))->assertStatus(422);

        // Legitimate split: Card 500 + Cash 1000 (applied 850, change 150) with denoms = 1000
        $idem = 'sale_idem_' . Str::uuid();
        $validSplit = $this->withHeaders(['Idempotency-Key' => $idem])
            ->postJson('/api/sales', $this->makeSalePayload([
                ['amount' => 500.00, 'payment_type' => ['value' => $this->cardA->id]],
                ['amount' => 1000.00, 'payment_type' => ['value' => $this->cashA->id]],
            ], [
                'denomination_breakdown' => [['value' => 1000, 'quantity' => 1]],
            ]))
            ->assertStatus(201)
            ->json('data.attributes');
        $this->assertEquals(1350.0, (float) $validSplit['paid_amount']);
        $this->assertEquals(1500.0, (float) $validSplit['received_amount']);
        $this->assertSame(1, CashDrawerMovement::where('shift_id', $shift['id'])->where('movement_type', CashDrawerMovement::TYPE_SALE_CASH)->count());

        // CD-B-10: Changing denomination_breakdown or change_denominations on same Idempotency-Key -> 409
        $this->withHeaders(['Idempotency-Key' => $idem])
            ->postJson('/api/sales', $this->makeSalePayload([
                ['amount' => 500.00, 'payment_type' => ['value' => $this->cardA->id]],
                ['amount' => 1000.00, 'payment_type' => ['value' => $this->cashA->id]],
            ], [
                'denomination_breakdown' => [['value' => 500, 'quantity' => 2]],
            ]))
            ->assertStatus(409);
    }

    public function test_cd_b_04_cd_b_07_cd_b_08_cd_b_09_and_migration_rollback(): void
    {
        Sanctum::actingAs($this->accountOwnerA);
        $this->postJson('/api/pos-settings/update', [
            'pos_cash_drawer_enabled' => true,
            'pos_cash_drawer_mode' => 'manual',
            'pos_cd_auto_open_on_cash_sale' => true, // forced false in manual mode
        ])->assertStatus(200);

        $settingsAfter = $this->getJson('/api/pos-settings')->assertStatus(200)->json('data.attributes');
        $this->assertSame('false', $settingsAfter['pos_cd_auto_open_on_cash_sale']);

        $term = $this->postJson('/api/pos-terminals', ['name' => 'Reg 1', 'code' => 'R1'])->assertStatus(200)->json('data');

        // CD-B-08: Reject auto_open=true in manual mode on device upsert
        $this->postJson('/api/cash-drawer/device-settings', [
            'terminal_id' => $term['id'],
            'name' => 'Dev 1',
            'drawer_mode' => 'manual',
            'connection_type' => 'none',
            'transport' => 'none',
            'auto_open_on_cash_sale' => true,
        ])->assertStatus(422);

        // CD-B-04 & CD-B-08: Manual mode rejects hardware_escpos event; manual_open idempotency deduplicates & conflicts
        Sanctum::actingAs($this->cashierA);
        $shift = $this->postJson('/api/pos-shifts/open', ['opening_float' => 100])->assertStatus(200)->json('data');

        $this->postJson('/api/cash-drawer/events', [
            'shift_id' => $shift['id'],
            'trigger_type' => CashDrawerEvent::TRIGGER_SALE_CHECKOUT,
            'execution_mode' => CashDrawerEvent::EXECUTION_HARDWARE_ESCPOS,
            'status' => CashDrawerEvent::STATUS_HARDWARE_CONFIRMED,
        ])->assertStatus(422);

        $ev1 = $this->withHeaders(['Idempotency-Key' => 'ev_k_1'])
            ->postJson('/api/cash-drawer/events', [
                'shift_id' => $shift['id'],
                'trigger_type' => CashDrawerEvent::TRIGGER_MANUAL_OPEN,
                'execution_mode' => CashDrawerEvent::EXECUTION_MANUAL,
                'reason' => 'Make change',
            ])->assertStatus(200)->json('data');
        $ev2 = $this->withHeaders(['Idempotency-Key' => 'ev_k_1'])
            ->postJson('/api/cash-drawer/events', [
                'shift_id' => $shift['id'],
                'trigger_type' => CashDrawerEvent::TRIGGER_MANUAL_OPEN,
                'execution_mode' => CashDrawerEvent::EXECUTION_MANUAL,
                'reason' => 'Make change',
            ])->assertStatus(200)->json('data');
        $this->assertSame($ev1['id'], $ev2['id']);
        $this->assertSame(1, CashDrawerEvent::where('idempotency_key', 'ev_k_1')->count());

        // Different payload with same key -> 409
        $this->withHeaders(['Idempotency-Key' => 'ev_k_1'])
            ->postJson('/api/cash-drawer/events', [
                'shift_id' => $shift['id'],
                'trigger_type' => CashDrawerEvent::TRIGGER_MANUAL_OPEN,
                'execution_mode' => CashDrawerEvent::EXECUTION_MANUAL,
                'reason' => 'Different reason',
            ])->assertStatus(409);

        // CD-B-07: Cash movement idempotency replay vs 409 conflict
        Sanctum::actingAs($this->managerA);
        $mv1 = $this->withHeaders(['Idempotency-Key' => 'mv_k_1'])
            ->postJson('/api/pos-shifts/cash-movement', [
                'shift_id' => $shift['id'],
                'movement_type' => 'cash_in',
                'amount' => 100,
                'reason' => 'Initial drop',
            ])->assertStatus(200)->json('data');
        $mv2 = $this->withHeaders(['Idempotency-Key' => 'mv_k_1'])
            ->postJson('/api/pos-shifts/cash-movement', [
                'shift_id' => $shift['id'],
                'movement_type' => 'cash_in',
                'amount' => 100,
                'reason' => 'Initial drop',
            ])->assertStatus(200)->json('data');
        $this->assertSame($mv1['id'], $mv2['id']);

        $this->withHeaders(['Idempotency-Key' => 'mv_k_1'])
            ->postJson('/api/pos-shifts/cash-movement', [
                'shift_id' => $shift['id'],
                'movement_type' => 'cash_in',
                'amount' => 999,
                'reason' => 'Tampered amount',
            ])->assertStatus(409);

        // CD-B-09: Switch to hybrid, test host validation & persistence across partial upsert
        Sanctum::actingAs($this->accountOwnerA);
        $this->postJson('/api/pos-settings/update', ['pos_cash_drawer_mode' => 'hybrid'])->assertStatus(200);

        foreach (['http://192.168.1.50', '192.168.1.50; rm -rf /', '127.0.0.1', 'localhost', '169.254.169.254', '::1'] as $badHost) {
            $this->postJson('/api/cash-drawer/device-settings', [
                'terminal_id' => $term['id'],
                'name' => 'LAN Printer',
                'drawer_mode' => 'physical',
                'connection_type' => 'lan',
                'transport' => 'network_tcp',
                'host' => $badHost,
                'port' => 9100,
            ])->assertStatus(422);
        }

        // Valid LAN IPv4 saved & returned to manage_setting admin, and preserved if omitted on subsequent upsert
        $this->postJson('/api/cash-drawer/device-settings', [
            'terminal_id' => $term['id'],
            'name' => 'LAN Printer',
            'drawer_mode' => 'physical',
            'connection_type' => 'lan',
            'transport' => 'network_tcp',
            'host' => '192.168.1.50',
            'port' => 9100,
        ])->assertStatus(200);

        $devicesAdmin = $this->getJson('/api/cash-drawer/device-settings')->assertStatus(200)->json('data');
        $this->assertSame('192.168.1.50', $devicesAdmin[0]['connection_details']['host']);

        $this->postJson('/api/cash-drawer/device-settings', [
            'terminal_id' => $term['id'],
            'name' => 'LAN Printer Renamed',
            'drawer_mode' => 'physical',
            'connection_type' => 'lan',
            'transport' => 'network_tcp',
            'port' => 9100,
        ])->assertStatus(200);
        $devicesAfter = $this->getJson('/api/cash-drawer/device-settings')->assertStatus(200)->json('data');
        $this->assertSame('192.168.1.50', $devicesAfter[0]['connection_details']['host']);

        // Non-admin cashier does not receive connection_details.host
        Sanctum::actingAs($this->cashierA);
        $devicesCashier = $this->getJson('/api/cash-drawer/device-settings')->assertStatus(200)->json('data');
        $this->assertArrayNotHasKey('connection_details', $devicesCashier[0]);

        // Account Owner vs Store Admin payment method restriction preserved
        Sanctum::actingAs($this->storeAdminA);
        $this->postJson('/api/payment-methods', ['name' => 'Blocked'])->assertStatus(403);
        Sanctum::actingAs($this->accountOwnerA);
        $this->postJson('/api/payment-methods', ['name' => 'Nagad', 'status' => true])->assertStatus(201);

        // Verify migration 100005 down() and up() rollback cleanly on isolated SQLite DB
        $mig = require base_path('database/migrations/2026_12_25_100005_add_idempotency_to_cash_drawer_events.php');
        $mig->down();
        $this->assertFalse(Schema::hasColumn('cash_drawer_events', 'payload_hash'));
        $mig->up();
        $this->assertTrue(Schema::hasColumn('cash_drawer_events', 'payload_hash'));
    }

    public function test_cd_b_09_device_host_ipv4_ipv6_mapped_and_hostname_validation(): void
    {
        Sanctum::actingAs($this->accountOwnerA);
        $this->postJson('/api/pos-settings/update', ['pos_cash_drawer_mode' => 'hybrid'])->assertStatus(200);

        $term = $this->postJson('/api/pos-terminals', [
            'warehouse_id' => $this->warehouseA->id,
            'name' => 'Counter CD-B-09',
            'code' => 'T_CDB09',
        ])->assertStatus(200)->json('data');

        $rejectedHosts = [
            // Existing scheme, command injection, loopback, metadata, IPv6 loopback/link-local
            'http://192.168.1.50',
            '192.168.1.50; rm -rf /',
            '127.0.0.1',
            'localhost',
            '169.254.169.254',
            '::1',
            'fe80::1',
            // Invalid dotted-numeric / integer IPv4 octets
            '999.999.1.1',
            '256.256.256.256',
            '192.168.1.300',
            '192.168.1',
            '1.2.3.4.5',
            '0177.0.0.1',
            '2130706433',
            // IPv4-mapped IPv6 loopback & unspecified
            '::ffff:127.0.0.1',
            '::ffff:7f00:1',
            '0:0:0:0:0:ffff:127.0.0.1',
            '::ffff:0.0.0.0',
            // IPv4-mapped IPv6 link-local / metadata
            '::ffff:169.254.169.254',
            '::ffff:a9fe:a9fe',
        ];

        foreach ($rejectedHosts as $badHost) {
            $this->postJson('/api/cash-drawer/device-settings', [
                'terminal_id' => $term['id'],
                'name' => 'LAN Printer',
                'drawer_mode' => 'physical',
                'connection_type' => 'lan',
                'transport' => 'network_tcp',
                'host' => $badHost,
                'port' => 9100,
            ])->assertStatus(422);
        }

        $acceptedHosts = [
            '192.168.1.50',
            '2001:db8::50',
            'fd00::10',
            '::ffff:192.168.1.50',
            'printer-01.store.local',
            'epson-pos-01',
        ];

        foreach ($acceptedHosts as $goodHost) {
            $this->postJson('/api/cash-drawer/device-settings', [
                'terminal_id' => $term['id'],
                'name' => 'LAN Printer',
                'drawer_mode' => 'physical',
                'connection_type' => 'lan',
                'transport' => 'network_tcp',
                'host' => $goodHost,
                'port' => 9100,
            ])->assertStatus(200);

            $devices = $this->getJson('/api/cash-drawer/device-settings')->assertStatus(200)->json('data');
            $this->assertSame($goodHost, $devices[0]['connection_details']['host']);
        }
    }
}
