<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckPlanFeature;
use App\Http\Middleware\CheckSubscription;
use App\Models\BaseUnit;
use App\Models\Brand;
use App\Models\CashCount;
use App\Models\CashCountItem;
use App\Models\CashDrawerMovement;
use App\Models\Currency;
use App\Models\CurrencyDenomination;
use App\Models\Customer;
use App\Models\MainProduct;
use App\Models\ManageStock;
use App\Models\PaymentMethod;
use App\Models\PosRegisterShift;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleReturn;
use App\Models\SalesPayment;
use App\Models\Setting;
use App\Models\Store;
use App\Models\Unit;
use App\Models\User;
use App\Models\UserStore;
use App\Models\Warehouse;
use App\Repositories\SaleRepository;
use App\Repositories\SalesPaymentRepository;
use App\Services\CashDrawer\CashDrawerShiftService;
use App\Services\Documents\DocumentDataService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Tests\TestCase;

class CashDrawerReportingIntegrationTest extends TestCase
{
    private string $suffix;
    private string $tenantA;
    private string $tenantB;

    private User $ownerA;
    private User $managerA;
    private User $cashierA;
    private User $cashierA2;
    private User $ownerB;

    private Store $storeA;
    private Store $storeB;
    private Currency $bdt;
    private Currency $usd;
    private Warehouse $warehouseA;
    private Customer $customerA;
    private Product $productA;
    private PaymentMethod $cashA;
    private PaymentMethod $cardA;
    private PaymentMethod $cashB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->suffix = Str::lower(Str::random(6));
        $this->tenantA = 'rep_tA_' . $this->suffix;
        $this->tenantB = 'rep_tB_' . $this->suffix;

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
        Schema::create('variation_types', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->unsignedBigInteger('variation_id')->nullable();
            $t->timestamps();
        });
        Schema::create('variation_products', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('product_id');
            $t->unsignedBigInteger('main_product_id')->nullable();
            $t->unsignedBigInteger('variation_id')->nullable();
            $t->unsignedBigInteger('variation_type_id')->nullable();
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
        $this->usd = Currency::create(['name' => 'US Dollar', 'code' => 'USD', 'symbol' => '$']);

        $denomSvc = app(\App\Services\CashDrawer\DenominationService::class);
        $denomSvc->ensureGlobalDefaultsForCurrency($this->bdt);
        $denomSvc->ensureGlobalDefaultsForCurrency($this->usd);

        DB::table('tenants')->insert([
            ['id' => $this->tenantA, 'store_id' => '1', 'created_at' => now(), 'updated_at' => now(), 'data' => '{}'],
            ['id' => $this->tenantB, 'store_id' => '2', 'created_at' => now(), 'updated_at' => now(), 'data' => '{}'],
        ]);

        foreach ([
            'view_dashboard', 'view_pos_screen', 'manage_pos_screen',
            'create_sale', 'view_sale', 'manage_sale',
            'manage_setting', 'manage_products', 'view_products',
            'create_sale_return', 'manage_sale_return', 'edit_sale_return',
            'view_sales_reports', 'manage_reports', 'export_custom_reports',
        ] as $permName) {
            Permission::firstOrCreate(['name' => $permName, 'guard_name' => 'web'], ['display_name' => $permName]);
        }

        $roleOwner = Role::create(['name' => Role::ADMIN, 'display_name' => 'Admin', 'guard_name' => 'web']);
        $roleManager = Role::create(['name' => 'system_preset_manager', 'display_name' => 'Manager', 'guard_name' => 'web', 'is_system_preset' => true, 'template_key' => 'manager']);
        $roleCashier = Role::create(['name' => 'system_preset_pos_operator', 'display_name' => 'POS Operator', 'guard_name' => 'web', 'is_system_preset' => true, 'template_key' => 'pos_operator']);

        $roleOwner->givePermissionTo(Permission::all());
        $roleManager->givePermissionTo([
            'view_pos_screen', 'manage_pos_screen', 'view_sale', 'create_sale', 'manage_sale',
            'view_all_pos_shifts', 'approve_shift_reconciliation', 'view_sales_reports',
            'manage_reports', 'create_sale_return', 'edit_sale_return',
        ]);
        $roleCashier->givePermissionTo([
            'view_pos_screen', 'create_sale', 'view_sale', 'record_cash_drawer_in_out', 'open_cash_drawer_manual',
        ]);

        $this->ownerA = User::create([
            'first_name' => 'Owner', 'last_name' => 'Alpha',
            'email' => "ownerA_{$this->suffix}@test.local", 'password' => Hash::make('secret123'),
            'tenant_id' => $this->tenantA, 'status' => 1, 'is_active' => true, 'email_verified_at' => now(),
        ]);
        $this->ownerA->owner_user_id = $this->ownerA->id;
        $this->ownerA->save();
        $this->ownerA->assignRole($roleOwner);

        $this->managerA = User::create([
            'first_name' => 'Manager', 'last_name' => 'Alpha',
            'email' => "mgrA_{$this->suffix}@test.local", 'password' => Hash::make('secret123'),
            'tenant_id' => $this->tenantA, 'owner_user_id' => $this->ownerA->id, 'status' => 1, 'is_active' => true, 'email_verified_at' => now(),
        ]);
        $this->managerA->assignRole($roleManager);

        $this->cashierA = User::create([
            'first_name' => 'Cashier', 'last_name' => 'One',
            'email' => "cashA1_{$this->suffix}@test.local", 'password' => Hash::make('secret123'),
            'tenant_id' => $this->tenantA, 'owner_user_id' => $this->ownerA->id, 'status' => 1, 'is_active' => true, 'email_verified_at' => now(),
        ]);
        $this->cashierA->assignRole($roleCashier);

        $this->cashierA2 = User::create([
            'first_name' => 'Cashier', 'last_name' => 'Two',
            'email' => "cashA2_{$this->suffix}@test.local", 'password' => Hash::make('secret123'),
            'tenant_id' => $this->tenantA, 'owner_user_id' => $this->ownerA->id, 'status' => 1, 'is_active' => true, 'email_verified_at' => now(),
        ]);
        $this->cashierA2->assignRole($roleCashier);

        $this->ownerB = User::create([
            'first_name' => 'Owner', 'last_name' => 'Beta',
            'email' => "ownerB_{$this->suffix}@test.local", 'password' => Hash::make('secret123'),
            'tenant_id' => $this->tenantB, 'status' => 1, 'is_active' => true, 'email_verified_at' => now(),
        ]);
        $this->ownerB->owner_user_id = $this->ownerB->id;
        $this->ownerB->save();
        $this->ownerB->assignRole($roleOwner);

        $this->storeA = Store::create(['name' => 'Alpha Store', 'tenant_id' => $this->tenantA, 'user_id' => $this->ownerA->id, 'status' => 1]);
        $this->storeB = Store::create(['name' => 'Beta Store', 'tenant_id' => $this->tenantB, 'user_id' => $this->ownerB->id, 'status' => 1]);

        foreach ([$this->ownerA, $this->managerA, $this->cashierA, $this->cashierA2] as $u) {
            UserStore::create(['user_id' => $u->id, 'store_id' => $this->storeA->id]);
        }
        UserStore::create(['user_id' => $this->ownerB->id, 'store_id' => $this->storeB->id]);

        Setting::create(['tenant_id' => $this->tenantA, 'key' => 'currency', 'value' => (string) $this->bdt->id]);
        Setting::create(['tenant_id' => $this->tenantA, 'key' => 'pos_cash_drawer_enabled', 'value' => 'true']);
        Setting::create(['tenant_id' => $this->tenantA, 'key' => 'pos_cd_denomination_tracking', 'value' => 'true']);
        Setting::create(['tenant_id' => $this->tenantA, 'key' => 'pos_cd_allow_over_tender_change', 'value' => 'true']);
        Setting::create(['tenant_id' => $this->tenantA, 'key' => 'pos_cd_require_checkout_denominations', 'value' => 'false']);
        Setting::create(['tenant_id' => $this->tenantA, 'key' => 'pos_cd_blind_closing', 'value' => 'false']);
        Setting::create(['tenant_id' => $this->tenantB, 'key' => 'currency', 'value' => (string) $this->usd->id]);
        Setting::create(['tenant_id' => $this->tenantB, 'key' => 'pos_cash_drawer_enabled', 'value' => 'true']);

        $this->warehouseA = Warehouse::create(['tenant_id' => $this->tenantA, 'name' => 'Main Warehouse', 'status' => 1, 'pos_enabled' => true]);
        $this->customerA = Customer::create(['tenant_id' => $this->tenantA, 'name' => 'Walk-in A', 'phone' => '01700000001']);

        $brand = Brand::create(['tenant_id' => $this->tenantA, 'name' => 'Generic']);
        $cat = ProductCategory::create(['tenant_id' => $this->tenantA, 'name' => 'General']);
        $base = BaseUnit::create(['tenant_id' => $this->tenantA, 'name' => 'Piece', 'is_default' => true]);
        $unit = Unit::create(['tenant_id' => $this->tenantA, 'name' => 'Piece', 'short_name' => 'pc', 'base_unit' => $base->id, 'is_default' => true]);
        $mp = MainProduct::create(['tenant_id' => $this->tenantA, 'name' => 'Coffee Beans', 'code' => 'CF-01', 'product_unit' => $base->id]);
        $this->productA = Product::create([
            'tenant_id' => $this->tenantA, 'main_product_id' => $mp->id, 'name' => 'Coffee Beans', 'code' => 'CF-01',
            'product_category_id' => $cat->id, 'brand_id' => $brand->id,
            'product_cost' => 300, 'product_price' => 450, 'product_unit' => (string) $base->id, 'sale_unit' => (string) $unit->id, 'purchase_unit' => (string) $unit->id,
        ]);
        ManageStock::create(['tenant_id' => $this->tenantA, 'warehouse_id' => $this->warehouseA->id, 'product_id' => $this->productA->id, 'quantity' => 100]);

        $this->cashA = PaymentMethod::create(['tenant_id' => $this->tenantA, 'name' => 'Cash', 'status' => 1, 'drawer_impact_type' => PaymentMethod::IMPACT_CASH]);
        $this->cardA = PaymentMethod::create(['tenant_id' => $this->tenantA, 'name' => 'Card', 'status' => 1, 'drawer_impact_type' => PaymentMethod::IMPACT_NON_CASH]);
        $this->cashB = PaymentMethod::create(['tenant_id' => $this->tenantB, 'name' => 'Cash', 'status' => 1, 'drawer_impact_type' => PaymentMethod::IMPACT_CASH]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function createSaleWithPayments(User $cashier, array $saleOverrides, array $paymentRows): Sale
    {
        $sale = Sale::create(array_merge([
            'tenant_id' => $cashier->tenant_id,
            'date' => now()->toDateString(),
            'customer_id' => $this->customerA->id,
            'warehouse_id' => $this->warehouseA->id,
            'grand_total' => 1350.00,
            'paid_amount' => 1350.00,
            'received_amount' => 1350.00,
            'payment_type' => $this->cashA->id,
            'payment_status' => Sale::PAID,
            'status' => Sale::COMPLETED,
            'reference_code' => 'SA-' . Str::upper(Str::random(5)),
            'user_id' => $cashier->id,
            'lifecycle_state' => 'posted',
        ], $saleOverrides));

        $sale->saleItems()->create([
            'product_id' => $this->productA->id,
            'product_price' => 450,
            'product_cost' => 300,
            'net_unit_price' => 450,
            'quantity' => 3,
            'sub_total' => 1350,
        ]);

        foreach ($paymentRows as $idx => $pRow) {
            SalesPayment::create(array_merge([
                'sale_id' => $sale->id,
                'reference' => 'PAY-' . $sale->id . '-' . ($idx + 1),
                'payment_date' => now()->toDateString(),
                'payment_type' => $this->cashA->id,
                'amount' => 1350.00,
                'received_amount' => 1350.00,
                'tendered_amount' => 1350.00,
                'change_amount' => 0.00,
            ], $pRow));
        }

        return $sale->fresh();
    }

    public function test_installment_payment_rejects_zero_due_overpay_partial_change_and_enforces_denominations(): void
    {
        Sanctum::actingAs($this->cashierA);
        $shift = app(CashDrawerShiftService::class)->openShift($this->cashierA, $this->tenantA, [
            'opening_float' => 500,
        ]);

        $sale = $this->createSaleWithPayments($this->cashierA, [
            'grand_total' => 1000.00,
            'paid_amount' => 400.00,
            'received_amount' => 400.00,
            'payment_status' => Sale::PARTIAL_PAID,
        ], [
            [
                'payment_type' => $this->cashA->id,
                'amount' => 400.00,
                'tendered_amount' => 400.00,
                'change_amount' => 0.00,
                'shift_id' => $shift->id,
            ],
        ]);

        $repo = app(SalesPaymentRepository::class);

        // 1) Partial payment cannot return change while balance remains due
        try {
            $repo->storeSalePayment([
                'payment_type' => $this->cashA->id,
                'amount' => 200.00,
                'tendered_amount' => 300.00,
            ], $sale);
            $this->fail('Expected partial payment over-tender rejection.');
        } catch (UnprocessableEntityHttpException $e) {
            $this->assertStringContainsString('unpaid balance', $e->getMessage());
        }

        // 2) Full final settlement with over-tender and denomination snapshot succeeds
        $denom500 = CurrencyDenomination::whereNull('tenant_id')
            ->where('currency_id', $this->bdt->id)
            ->where('value_minor', 50000)
            ->first();
        $denom200 = CurrencyDenomination::whereNull('tenant_id')
            ->where('currency_id', $this->bdt->id)
            ->where('value_minor', 20000)
            ->first();

        $payment = $repo->storeSalePayment([
            'payment_type' => $this->cashA->id,
            'amount' => 600.00,
            'tendered_amount' => 700.00,
            'tendered_denominations' => [
                ['denomination_id' => $denom500->id, 'quantity' => 1],
                ['denomination_id' => $denom200->id, 'quantity' => 1],
            ],
        ], $sale->fresh());

        $this->assertEquals(600.00, (float) $payment->amount);
        $this->assertEquals(700.00, (float) $payment->tendered_amount);
        $this->assertEquals(100.00, (float) $payment->change_amount);

        $sale->refresh();
        $this->assertEquals(Sale::PAID, (int) $sale->payment_status);
        $this->assertEquals(1000.00, (float) $sale->paid_amount);

        // 3) Attempting another installment on already paid invoice is rejected 422
        try {
            $repo->storeSalePayment([
                'payment_type' => $this->cashA->id,
                'amount' => 50.00,
            ], $sale);
            $this->fail('Expected overpay rejection on already paid invoice.');
        } catch (UnprocessableEntityHttpException $e) {
            $this->assertStringContainsString('fully paid', $e->getMessage());
        }
    }

    public function test_historical_snapshot_survives_denomination_changes_and_missing_snapshots_return_null(): void
    {
        Sanctum::actingAs($this->cashierA);
        $shift = app(CashDrawerShiftService::class)->openShift($this->cashierA, $this->tenantA, [
            'opening_float' => 500,
        ]);

        $denom1000 = CurrencyDenomination::whereNull('tenant_id')
            ->where('currency_id', $this->bdt->id)
            ->where('value_minor', 100000)
            ->first();
        $denom500 = CurrencyDenomination::whereNull('tenant_id')
            ->where('currency_id', $this->bdt->id)
            ->where('value_minor', 50000)
            ->first();

        $saleRepo = app(SaleRepository::class);
        $sale = $saleRepo->storeSale([
            'customer_id' => $this->customerA->id,
            'warehouse_id' => $this->warehouseA->id,
            'date' => now()->toDateString(),
            'status' => Sale::COMPLETED,
            'payment_status' => Sale::PAID,
            'tax_rate' => 0,
            'tax_amount' => 0,
            'discount' => 0,
            'shipping' => 0,
            'grand_total' => 1350.00,
            'paid_amount' => 1350.00,
            'sale_items' => [
                [
                    'product_id' => $this->productA->id,
                    'product_price' => 450,
                    'net_unit_price' => 450,
                    'tax_type' => 1,
                    'tax_value' => 0,
                    'tax_amount' => 0,
                    'discount_type' => 2,
                    'discount_value' => 0,
                    'discount_amount' => 0,
                    'quantity' => 3,
                    'sub_total' => 1350,
                    'sale_unit' => $this->productA->sale_unit,
                ],
            ],
            'payment_details' => [
                [
                    'payment_type' => $this->cashA->id,
                    'amount' => 1350.00,
                    'tendered_amount' => 1500.00,
                ],
            ],
            'tendered_denominations' => [
                ['denomination_id' => $denom1000->id, 'quantity' => 1],
                ['denomination_id' => $denom500->id, 'quantity' => 1],
            ],
        ]);

        // Deactivate & delete denomination reference after sale, then change store currency to USD
        $denom1000->delete();
        Setting::where('tenant_id', $this->tenantA)->where('key', 'currency')->update(['value' => (string) $this->usd->id]);

        $infoRes = $this->getJson("/api/sale-info/{$sale->id}")->assertOk();
        $data = $infoRes->json('data');

        $this->assertEquals(1350.0, (float) $data['payment_summary']['applied_total']);
        $this->assertEquals(1500.0, (float) $data['payment_summary']['cash_tendered_total']);
        $this->assertEquals(150.0, (float) $data['payment_summary']['change_returned_total']);
        $this->assertCount(1, $data['cash_counts']);
        $this->assertEquals(1500.0, (float) $data['cash_counts'][0]['total_amount']);
        $this->assertEquals('1000', $data['cash_counts'][0]['items'][0]['label']);
        $this->assertEquals('৳', $data['cash_counts'][0]['currency_symbol']);

        // Legacy sale without CashCount snapshot must return null denominations (never reconstructed)
        $legacySale = $this->createSaleWithPayments($this->cashierA, [
            'grand_total' => 450.00,
            'paid_amount' => 450.00,
        ], [
            [
                'payment_type' => $this->cashA->id,
                'amount' => 450.00,
                'received_amount' => 450.00,
                'tendered_amount' => null,
                'change_amount' => 0.00,
            ],
        ]);

        $legacyRes = $this->getJson("/api/sale-info/{$legacySale->id}")->assertOk();
        $legacyData = $legacyRes->json('data');
        $this->assertEmpty($legacyData['cash_counts']);
        $this->assertNull($legacyData['payment_allocations'][0]['denominations']);

        // Pending additive snapshot migration executes cleanly when applied later
        $snapMig = require base_path('database/migrations/2026_12_26_100001_add_historical_cash_drawer_snapshots.php');
        $snapMig->up();
        $this->assertTrue(Schema::hasColumn('cash_count_items', 'label'));
        $this->assertTrue(Schema::hasColumn('cash_counts', 'currency_code'));
    }

    public function test_sales_report_and_payment_report_prevent_split_duplication_and_enforce_isolation(): void
    {
        Sanctum::actingAs($this->cashierA);
        $shift = app(CashDrawerShiftService::class)->openShift($this->cashierA, $this->tenantA, [
            'opening_float' => 500,
        ]);

        // Split payment sale: Card 800 + Cash 600 tendered (550 applied, 50 change) on Grand Total 1350
        $splitSale = $this->createSaleWithPayments($this->cashierA, [
            'grand_total' => 1350.00,
            'paid_amount' => 1350.00,
            'received_amount' => 1400.00,
            'payment_status' => Sale::PAID,
        ], [
            [
                'payment_type' => $this->cardA->id,
                'amount' => 800.00,
                'received_amount' => 800.00,
                'tendered_amount' => 800.00,
                'change_amount' => 0.00,
                'shift_id' => $shift->id,
            ],
            [
                'payment_type' => $this->cashA->id,
                'amount' => 550.00,
                'received_amount' => 600.00,
                'tendered_amount' => 600.00,
                'change_amount' => 50.00,
                'shift_id' => $shift->id,
            ],
        ]);

        // Partial sale: Grand Total 500, Paid 200 -> Due 300
        $partialSale = $this->createSaleWithPayments($this->cashierA2, [
            'grand_total' => 500.00,
            'paid_amount' => 200.00,
            'received_amount' => 200.00,
            'payment_status' => Sale::PARTIAL_PAID,
        ], [
            [
                'payment_type' => $this->cashA->id,
                'amount' => 200.00,
                'received_amount' => 200.00,
                'tendered_amount' => 200.00,
                'change_amount' => 0.00,
            ],
        ]);

        Sanctum::actingAs($this->managerA);

        $salesRes = $this->getJson('/api/sales?include_summary=1')->assertOk();
        $summary = $salesRes->json('report_summary');
        $this->assertEquals(2, (int) $summary['sales_count']);
        $this->assertEquals(1850.0, (float) $summary['grand_total']);
        $this->assertEquals(1550.0, (float) $summary['paid_amount']);
        $this->assertEquals(750.0, (float) $summary['cash_applied']);
        $this->assertEquals(800.0, (float) $summary['cash_tendered']);
        $this->assertEquals(50.0, (float) $summary['change_returned']);
        $this->assertEquals(800.0, (float) $summary['non_cash_amount']);
        $this->assertEquals(300.0, (float) $summary['due_amount']);

        // Filter sales by cashierA2 only
        $filteredSales = $this->getJson("/api/sales?include_summary=1&user_id={$this->cashierA2->id}")->assertOk();
        $this->assertEquals(1, (int) $filteredSales->json('report_summary.sales_count'));
        $this->assertEquals(300.0, (float) $filteredSales->json('report_summary.due_amount'));

        // Payment report check: split sale has 2 payment rows sharing due=0, partial sale has due=300
        $payRes = $this->getJson('/api/payment-report')->assertOk();
        $paySummary = $payRes->json('data.summary');
        $this->assertEquals(3, (int) $paySummary['payment_count']);
        $this->assertEquals(2, (int) $paySummary['distinct_sales_count']);
        $this->assertEquals(1550.0, (float) $paySummary['total_applied']);
        $this->assertEquals(750.0, (float) $paySummary['cash_applied']);
        $this->assertEquals(800.0, (float) $paySummary['cash_tendered']);
        $this->assertEquals(50.0, (float) $paySummary['change_returned']);
        $this->assertEquals(800.0, (float) $paySummary['non_cash_applied']);
        $this->assertEquals(300.0, (float) $paySummary['outstanding_due']);

        // Cross-tenant isolation check: Tenant B querying Tenant A store_id must get 403
        Sanctum::actingAs($this->ownerB);
        $this->getJson("/api/payment-report?store_id={$this->storeA->id}")->assertStatus(403);
        $tenantBPay = $this->getJson('/api/payment-report')->assertOk();
        $this->assertEquals(0, (int) $tenantBPay->json('data.summary.payment_count'));
    }

    public function test_cash_drawer_reports_refund_incremental_delta_and_blind_close_redaction(): void
    {
        $shiftService = app(CashDrawerShiftService::class);

        Sanctum::actingAs($this->cashierA);
        $denom500 = CurrencyDenomination::whereNull('tenant_id')
            ->where('currency_id', $this->bdt->id)
            ->where('value_minor', 50000)
            ->first();
        $denom10 = CurrencyDenomination::whereNull('tenant_id')
            ->where('currency_id', $this->bdt->id)
            ->where('value_minor', 1000)
            ->first();

        $shift = $shiftService->openShift($this->cashierA, $this->tenantA, [
            'denominations' => [
                ['denomination_id' => $denom500->id, 'quantity' => 1],
            ],
        ]);

        $shiftService->recordMovement($shift, $this->cashierA, CashDrawerMovement::TYPE_SALE_CASH, CashDrawerMovement::DIRECTION_IN, 400.00, [
            'tendered_amount' => 500.00,
            'change_amount' => 100.00,
            'reason' => 'Checkout cash',
        ]);
        $shiftService->recordMovement($shift, $this->cashierA, CashDrawerMovement::TYPE_CASH_IN, CashDrawerMovement::DIRECTION_IN, 100.00, [
            'denominations' => [
                ['denomination_id' => $denom10->id, 'quantity' => 10],
            ],
            'reason' => 'Added coins',
        ]);

        // Partial refund 150 followed by markAsPaid completing full 300 refund
        $ret = SaleReturn::create([
            'tenant_id' => $this->tenantA,
            'sale_id' => null,
            'date' => now()->toDateString(),
            'customer_id' => $this->customerA->id,
            'warehouse_id' => $this->warehouseA->id,
            'grand_total' => 300.00,
            'paid_amount' => 150.00,
            'payment_type' => SaleReturn::CASH,
            'refund_payment_method_id' => $this->cashA->id,
            'shift_id' => $shift->id,
            'payment_status' => SaleReturn::UNPAID,
            'status' => SaleReturn::RECEIVED,
            'reference_code' => 'SR-1001',
        ]);
        $shiftService->recordMovement($shift, $this->cashierA, CashDrawerMovement::TYPE_REFUND_CASH, CashDrawerMovement::DIRECTION_OUT, 150.00, [
            'reference_type' => 'sale_return',
            'reference_id' => $ret->id,
            'reason' => 'Partial return cash',
        ]);

        // Cashier without edit_sale_return cannot mark return paid; supervisor manager settles remaining 150
        $this->getJson("/api/sales-return/paid/{$ret->id}")->assertStatus(403);
        Sanctum::actingAs($this->managerA);
        $this->getJson("/api/sales-return/paid/{$ret->id}")->assertOk();

        // Total refund out on shift must equal 300.00 (150 + incremental 150), NOT 150 or 450
        $summary = $shiftService->summarizeShift($shift->fresh());
        $this->assertEquals(500.0, (float) $summary['opening_float']);
        $this->assertEquals(400.0, (float) $summary['cash_sales']);
        $this->assertEquals(100.0, (float) $summary['cash_in']);
        $this->assertEquals(300.0, (float) $summary['cash_refunds']);
        // Expected: 500 + 400 + 100 - 300 = 700
        $this->assertEquals(700.0, (float) $summary['expected_closing_cash']);

        // Supervisor can view full Cash Drawer Report sections A-E
        Sanctum::actingAs($this->managerA);
        $repRes = $this->getJson('/api/cash-drawer/reports')->assertOk();
        $rep = $repRes->json('data');
        $this->assertEquals(500.0, (float) $rep['overview']['opening_cash']);
        $this->assertEquals(700.0, (float) $rep['overview']['expected_cash']);
        // BDT 10 is classified as note (10x10 = 100) + opening 500 note = 600 notes_total
        $this->assertEquals(600.0, (float) $rep['denominations']['summary']['notes_total']);
        $this->assertEquals(600.0, (float) $rep['denominations']['summary']['total_value']);

        // Enable Blind Closing -> non-supervisor Cashier must have expected cash / ledger / denomination totals redacted
        Setting::where('tenant_id', $this->tenantA)->where('key', 'pos_cd_blind_closing')->update(['value' => 'true']);
        Sanctum::actingAs($this->cashierA);
        $blindRes = $this->getJson('/api/cash-drawer/reports')->assertOk();
        $blindData = $blindRes->json('data');
        $this->assertTrue((bool) $blindData['blind_closing_restricted']);
        $this->assertTrue((bool) $blindData['overview']['blind_closing']);
        $this->assertArrayNotHasKey('expected_cash', $blindData['overview']);
        $this->assertArrayNotHasKey('opening_cash', $blindData['overview']);
        $this->assertEmpty($blindData['movements']['data']);
        $this->assertEmpty($blindData['denominations']['items']);

        // Cross-cashier filter blocked with 403
        $this->getJson("/api/cash-drawer/reports?user_id={$this->cashierA2->id}")->assertStatus(403);
    }

    public function test_document_data_service_excludes_internal_ledger_and_formats_customer_payment_breakdown(): void
    {
        Sanctum::actingAs($this->cashierA);
        $sale = $this->createSaleWithPayments($this->cashierA, [
            'grand_total' => 1350.00,
            'paid_amount' => 1350.00,
            'received_amount' => 1500.00,
        ], [
            [
                'payment_type' => $this->cardA->id,
                'amount' => 800.00,
                'received_amount' => 800.00,
                'tendered_amount' => 800.00,
                'change_amount' => 0.00,
            ],
            [
                'payment_type' => $this->cashA->id,
                'amount' => 550.00,
                'received_amount' => 700.00,
                'tendered_amount' => 700.00,
                'change_amount' => 150.00,
            ],
        ]);

        $doc = app(DocumentDataService::class)->resolve('sale', $sale->id, null, $this->cashierA, $this->storeA->id);

        $this->assertEquals(1350.0, (float) $doc['payment']['paid']);
        $this->assertEquals(700.0, (float) $doc['payment']['tendered']);
        $this->assertEquals(150.0, (float) $doc['payment']['change']);
        $this->assertEquals(0.0, (float) $doc['payment']['due']);
        $this->assertCount(2, $doc['payment']['allocations']);
        $this->assertEquals('Cashier One', $doc['cashier']);
        $this->assertArrayNotHasKey('expected_closing_cash', $doc);
        $this->assertArrayNotHasKey('opening_float', $doc);
        $this->assertArrayNotHasKey('cash_variance', $doc);
    }

    public function test_installment_denominations_link_per_payment_and_return_update_posts_incremental_cash_refund(): void
    {
        $shiftService = app(CashDrawerShiftService::class);
        $denom500 = CurrencyDenomination::whereNull('tenant_id')
            ->where('currency_id', $this->bdt->id)
            ->where('value_minor', 50000)
            ->first();
        $denom100 = CurrencyDenomination::whereNull('tenant_id')
            ->where('currency_id', $this->bdt->id)
            ->where('value_minor', 10000)
            ->first();

        Sanctum::actingAs($this->managerA);
        $shift = $shiftService->openShift($this->managerA, $this->tenantA, [
            'opening_float' => 1000.00,
        ]);

        // Create partial sale (paid 500 of 1000)
        $sale = Sale::create([
            'tenant_id' => $this->tenantA,
            'date' => now()->toDateString(),
            'customer_id' => $this->customerA->id,
            'warehouse_id' => $this->warehouseA->id,
            'grand_total' => 1000.00,
            'paid_amount' => 0.00,
            'received_amount' => 0.00,
            'payment_type' => $this->cashA->id,
            'payment_status' => Sale::UNPAID,
            'status' => Sale::COMPLETED,
            'user_id' => $this->managerA->id,
            'reference_code' => 'SA-INST-2',
        ]);
        $sale->saleItems()->create([
            'product_id' => $this->productA->id,
            'product_price' => 1000.00,
            'net_unit_price' => 1000.00,
            'quantity' => 1,
            'sub_total' => 1000.00,
        ]);

        $paymentRepo = app(SalesPaymentRepository::class);
        $p1 = $paymentRepo->storeSalePayment([
            'payment_type' => $this->cashA->id,
            'amount' => 500.00,
            'tendered_amount' => 500.00,
            'payment_date' => now()->toDateString(),
            'tendered_denominations' => [
                ['denomination_id' => $denom500->id, 'quantity' => 1],
            ],
        ], $sale);
        $p2 = $paymentRepo->storeSalePayment([
            'payment_type' => $this->cashA->id,
            'amount' => 500.00,
            'tendered_amount' => 600.00,
            'payment_date' => now()->toDateString(),
            'tendered_denominations' => [
                ['denomination_id' => $denom500->id, 'quantity' => 1],
                ['denomination_id' => $denom100->id, 'quantity' => 1],
            ],
        ], $sale->fresh());

        $this->assertDatabaseHas('cash_counts', [
            'reference_type' => 'sales_payment',
            'reference_id' => $p1->id,
            'total_minor' => 50000,
        ]);
        $this->assertDatabaseHas('cash_counts', [
            'reference_type' => 'sales_payment',
            'reference_id' => $p2->id,
            'total_minor' => 60000,
        ]);

        $infoRes = $this->getJson("/api/sale-info/{$sale->id}")->assertOk();
        $allocs = $infoRes->json('data.payment_allocations');
        $this->assertCount(2, $allocs);
        $this->assertEquals('Paid', $allocs[0]['payment_status_label']);
        $this->assertEquals(500.0, (float) $allocs[0]['denominations']['total_amount']);
        $this->assertEquals(600.0, (float) $allocs[1]['denominations']['total_amount']);

        // Create partial return (paid 200) and then update return to full 400 paid via SaleReturnRepository::updateSaleReturn
        $returnRepo = app(\App\Repositories\SaleReturnRepository::class);
        $ret = $returnRepo->storeSaleReturn([
            'sale_id' => $sale->id,
            'customer_id' => $this->customerA->id,
            'warehouse_id' => $this->warehouseA->id,
            'date' => now()->toDateString(),
            'status' => SaleReturn::RECEIVED,
            'payment_type' => $this->cashA->id,
            'payment_status' => SaleReturn::UNPAID,
            'paid_amount' => 200.00,
            'tax_rate' => 0,
            'discount' => 0,
            'shipping' => 0,
            'sale_return_items' => [
                [
                    'product_id' => $this->productA->id,
                    'product_price' => 400.00,
                    'quantity' => 1,
                ],
            ],
        ]);

        $returnRepo->updateSaleReturn([
            'sale_id' => $sale->id,
            'customer_id' => $this->customerA->id,
            'warehouse_id' => $this->warehouseA->id,
            'date' => now()->toDateString(),
            'status' => SaleReturn::RECEIVED,
            'payment_type' => $this->cashA->id,
            'payment_status' => SaleReturn::PAID,
            'paid_amount' => 400.00,
            'tax_rate' => 0,
            'discount' => 0,
            'shipping' => 0,
            'sale_return_items' => [
                [
                    'sale_return_item_id' => $ret->saleReturnItems->first()->id,
                    'product_id' => $this->productA->id,
                    'product_price' => 400.00,
                    'quantity' => 1,
                ],
            ],
        ], $ret->id);

        // Expected cash: opening 1000 + sales 1000 (500+500) - refunds 400 (200+200) = 1600
        $shiftSummary = $shiftService->summarizeShift($shift->fresh());
        $this->assertEquals(400.0, (float) $shiftSummary['cash_refunds']);
        $this->assertEquals(1600.0, (float) $shiftSummary['expected_closing_cash']);

        // Verify store_name in cash drawer report denominations & terminal_id filter on /api/pos-shifts
        $cdReport = $this->getJson('/api/cash-drawer/reports')->assertOk();
        $byShift = $cdReport->json('data.denominations.by_shift');
        $this->assertNotEmpty($byShift);
        $this->assertEquals($this->storeA->name, $byShift[0]['store_name']);

        $this->getJson('/api/pos-shifts?terminal_id=' . $shift->terminal_id)->assertOk()
            ->assertJsonCount(1, 'data.data');
    }
}
