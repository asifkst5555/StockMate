<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckPlanFeature;
use App\Http\Middleware\CheckSubscription;
use App\Models\BaseUnit;
use App\Models\Brand;
use App\Models\CashCount;
use App\Models\CashDrawerMovement;
use App\Models\Currency;
use App\Models\CurrencyDenomination;
use App\Models\Customer;
use App\Models\MainProduct;
use App\Models\ManageStock;
use App\Models\PaymentMethod;
use App\Models\POSRegister;
use App\Models\PosRegisterShift;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Role;
use App\Models\Sale;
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
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Tests\TestCase;

class CashDrawerFinalAuditRemediationTest extends TestCase
{
    private string $suffix;
    private string $tenantA;
    private string $tenantB;

    private User $ownerA;
    private User $managerA;
    private User $cashierA;
    private User $cashierA2;
    private User $legacyCashierA;
    private User $ownerB;

    private Store $storeA;
    private Store $storeB;
    private Currency $bdt;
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
        $this->tenantA = 'rem_fin_tA_' . $this->suffix;
        $this->tenantB = 'rem_fin_tB_' . $this->suffix;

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
        app(\App\Services\CashDrawer\DenominationService::class)->ensureGlobalDefaultsForCurrency($this->bdt);

        DB::table('tenants')->insert([
            ['id' => $this->tenantA, 'store_id' => '1', 'created_at' => now(), 'updated_at' => now(), 'data' => '{}'],
            ['id' => $this->tenantB, 'store_id' => '2', 'created_at' => now(), 'updated_at' => now(), 'data' => '{}'],
        ]);

        foreach ([
            'view_dashboard', 'view_pos_screen', 'manage_pos_screen',
            'create_sale', 'view_sale', 'edit_sale', 'manage_sale',
            'manage_setting', 'manage_products', 'view_products',
            'view_sales_reports', 'manage_reports',
        ] as $permName) {
            Permission::firstOrCreate(['name' => $permName, 'guard_name' => 'web'], ['display_name' => $permName]);
        }

        $roleOwner = Role::create(['name' => Role::ADMIN, 'display_name' => 'Admin', 'guard_name' => 'web']);
        $roleManager = Role::create(['name' => 'system_preset_manager', 'display_name' => 'Manager', 'guard_name' => 'web', 'is_system_preset' => true, 'template_key' => 'manager']);
        $roleCashier = Role::create(['name' => 'system_preset_pos_operator', 'display_name' => 'POS Operator', 'guard_name' => 'web', 'is_system_preset' => true, 'template_key' => 'pos_operator']);
        $roleLegacyCashier = Role::create(['name' => 'legacy_pos_cashier_' . $this->suffix, 'display_name' => 'Legacy POS Cashier', 'guard_name' => 'web', 'tenant_id' => $this->tenantA]);

        $roleOwner->givePermissionTo(Permission::all());
        $roleManager->givePermissionTo([
            'view_pos_screen', 'manage_pos_screen', 'view_sale', 'create_sale', 'edit_sale', 'manage_sale',
            'view_all_pos_shifts', 'approve_shift_reconciliation', 'view_sales_reports', 'manage_reports',
        ]);
        $roleCashier->givePermissionTo([
            'view_pos_screen', 'create_sale', 'view_sale', 'record_cash_drawer_in_out', 'open_cash_drawer_manual',
        ]);
        $roleLegacyCashier->givePermissionTo([
            'view_pos_screen', 'manage_pos_screen', 'create_sale', 'view_sale', 'manage_sale',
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

        $this->legacyCashierA = User::create([
            'first_name' => 'Legacy', 'last_name' => 'Cashier',
            'email' => "legCash_{$this->suffix}@test.local", 'password' => Hash::make('secret123'),
            'tenant_id' => $this->tenantA, 'owner_user_id' => $this->ownerA->id, 'status' => 1, 'is_active' => true, 'email_verified_at' => now(),
        ]);
        $this->legacyCashierA->assignRole($roleLegacyCashier);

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

        foreach ([$this->ownerA, $this->managerA, $this->cashierA, $this->cashierA2, $this->legacyCashierA] as $u) {
            UserStore::create(['user_id' => $u->id, 'store_id' => $this->storeA->id]);
        }
        UserStore::create(['user_id' => $this->ownerB->id, 'store_id' => $this->storeB->id]);

        Setting::create(['tenant_id' => $this->tenantA, 'key' => 'currency', 'value' => (string) $this->bdt->id]);
        Setting::create(['tenant_id' => $this->tenantA, 'key' => 'pos_cash_drawer_enabled', 'value' => 'true']);
        Setting::create(['tenant_id' => $this->tenantA, 'key' => 'pos_cd_denomination_tracking', 'value' => 'true']);
        Setting::create(['tenant_id' => $this->tenantA, 'key' => 'pos_cd_allow_over_tender_change', 'value' => 'true']);
        Setting::create(['tenant_id' => $this->tenantA, 'key' => 'pos_cd_require_checkout_denominations', 'value' => 'false']);
        Setting::create(['tenant_id' => $this->tenantA, 'key' => 'pos_cd_blind_closing', 'value' => 'false']);
        Setting::create(['tenant_id' => $this->tenantB, 'key' => 'currency', 'value' => (string) $this->bdt->id]);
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
            'product_cost' => 100, 'product_price' => 200, 'product_unit' => (string) $base->id, 'sale_unit' => (string) $unit->id, 'purchase_unit' => (string) $unit->id,
        ]);
        ManageStock::create(['tenant_id' => $this->tenantA, 'warehouse_id' => $this->warehouseA->id, 'product_id' => $this->productA->id, 'quantity' => 100]);

        $this->cashA = PaymentMethod::create(['tenant_id' => $this->tenantA, 'name' => 'Cash', 'status' => 1, 'drawer_impact_type' => PaymentMethod::IMPACT_CASH]);
        $this->cardA = PaymentMethod::create(['tenant_id' => $this->tenantA, 'name' => 'Card', 'status' => 1, 'drawer_impact_type' => PaymentMethod::IMPACT_NON_CASH]);
        $this->cashB = PaymentMethod::create(['tenant_id' => $this->tenantB, 'name' => 'Cash', 'status' => 1, 'drawer_impact_type' => PaymentMethod::IMPACT_CASH]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function createSalePayload(float $qty = 1, array $paymentDetails = [], array $overrides = []): array
    {
        $price = 200.00;
        $total = $price * $qty;

        return array_merge([
            'customer_id' => $this->customerA->id,
            'warehouse_id' => $this->warehouseA->id,
            'date' => now()->toDateString(),
            'status' => Sale::COMPLETED,
            'payment_status' => Sale::PAID,
            'tax_rate' => 0,
            'tax_amount' => 0,
            'discount' => 0,
            'shipping' => 0,
            'grand_total' => $total,
            'paid_amount' => $total,
            'sale_items' => [[
                'product_id' => $this->productA->id,
                'product_price' => $price,
                'net_unit_price' => $price,
                'tax_type' => Sale::EXCLUSIVE,
                'tax_value' => 0,
                'tax_amount' => 0,
                'discount_type' => Sale::FIXED,
                'discount_value' => 0,
                'discount_amount' => 0,
                'quantity' => $qty,
                'sub_total' => $total,
                'sale_unit' => $this->productA->sale_unit,
            ]],
            'payment_details' => $paymentDetails ?: [[
                'payment_type' => $this->cashA->id,
                'amount' => $total,
                'tendered_amount' => $total,
            ]],
        ], $overrides);
    }

    /**
     * Tests 1, 3, 4, 5:
     * - Editing cash payment in open shift
     * - Cash over-tender & allow_over_tender_change enforcement during legacy payment update
     * - Cash payment increase/decrease and compensating ledger movements
     * - Repeated update / idempotency behavior
     */
    public function test_p1_01_legacy_update_sale_payment_enforces_over_tender_ledger_compensation_and_idempotency(): void
    {
        $shiftService = app(CashDrawerShiftService::class);
        $saleRepo = app(SaleRepository::class);
        $payRepo = app(SalesPaymentRepository::class);

        Sanctum::actingAs($this->managerA);
        $shift = $shiftService->openShift($this->managerA, $this->tenantA, [
            'opening_float' => 500.00,
        ]);

        // Create partial sale (grand_total = 400, initial cash payment = 200)
        $sale = $saleRepo->storeSale($this->createSalePayload(2, [[
            'payment_type' => $this->cashA->id,
            'amount' => 200.00,
            'tendered_amount' => 200.00,
        ]], ['payment_status' => Sale::PARTIAL_PAID]));

        /** @var SalesPayment $payment */
        $payment = $sale->payments()->firstOrFail();

        // Test 3a: Partial payment with over-tender change must be rejected
        try {
            $payRepo->updateSalePayment([
                'payment_type' => $this->cashA->id,
                'amount' => 250.00,
                'tendered_amount' => 300.00,
            ], $payment);
            $this->fail('Expected partial payment over-tender rejection.');
        } catch (UnprocessableEntityHttpException $e) {
            $this->assertStringContainsString('unpaid balance', $e->getMessage());
        }

        // Test 3b: Non-cash over-tender must be rejected (both tendered > applied and > remaining due)
        try {
            $payRepo->updateSalePayment([
                'payment_type' => $this->cardA->id,
                'amount' => 300.00,
                'tendered_amount' => 350.00,
            ], $payment->fresh());
            $this->fail('Expected non-cash over-tender rejection.');
        } catch (UnprocessableEntityHttpException $e) {
            $this->assertStringContainsString('Only cash payment rows', $e->getMessage());
        }

        try {
            $payRepo->updateSalePayment([
                'payment_type' => $this->cardA->id,
                'amount' => 450.00,
                'tendered_amount' => 450.00,
            ], $payment->fresh());
            $this->fail('Expected non-cash overpay rejection.');
        } catch (UnprocessableEntityHttpException $e) {
            $this->assertStringContainsString('remaining due balance', $e->getMessage());
        }

        // Test 3c: allow_over_tender_change = false rejects cash over-tender during legacy update
        Setting::where('tenant_id', $this->tenantA)->where('key', 'pos_cd_allow_over_tender_change')->update(['value' => 'false']);
        try {
            $payRepo->updateSalePayment([
                'payment_type' => $this->cashA->id,
                'amount' => 400.00,
                'tendered_amount' => 500.00,
            ], $payment->fresh());
            $this->fail('Expected allow_over_tender_change=false rejection.');
        } catch (UnprocessableEntityHttpException $e) {
            $this->assertStringContainsString('disabled', $e->getMessage());
        }
        Setting::where('tenant_id', $this->tenantA)->where('key', 'pos_cd_allow_over_tender_change')->update(['value' => 'true']);

        // Test 1 & 4a: Increase cash payment in open shift from 200 -> 400 (with tendered 500, change 100)
        $updated = $payRepo->updateSalePayment([
            'payment_type' => $this->cashA->id,
            'amount' => 450.00, // exceeds 400 grand_total -> applied capped at 400, change 100
            'tendered_amount' => 500.00,
        ], $payment->fresh());

        $this->assertEquals(400.00, (float) $updated->amount);
        $this->assertEquals(500.00, (float) $updated->tendered_amount);
        $this->assertEquals(100.00, (float) $updated->change_amount);

        $summary = $shiftService->summarizeShift($shift->fresh());
        $this->assertEquals(400.00, (float) $summary['cash_sales']);
        $this->assertEquals(900.00, (float) $summary['expected_closing_cash']); // 500 + 400

        // Test 5a: Repeated identical update without Idempotency-Key emits ZERO duplicate ledger movements
        $movCountBefore = CashDrawerMovement::withoutGlobalScope('tenant')->where('shift_id', $shift->id)->count();
        $payRepo->updateSalePayment([
            'payment_type' => $this->cashA->id,
            'amount' => 400.00,
            'tendered_amount' => 500.00,
        ], $payment->fresh());
        $this->assertSame($movCountBefore, CashDrawerMovement::withoutGlobalScope('tenant')->where('shift_id', $shift->id)->count());

        // Test 4b: Decrease cash payment in open shift from 400 -> 250 -> posts compensating TYPE_PAYMENT_REVERSAL (150)
        $decreased = $payRepo->updateSalePayment([
            'payment_type' => $this->cashA->id,
            'amount' => 250.00,
            'tendered_amount' => 250.00,
            'idempotency_key' => 'pay-dec-1',
        ], $payment->fresh());

        $this->assertEquals(250.00, (float) $decreased->amount);
        $this->assertEquals(Sale::PARTIAL_PAID, (int) $sale->fresh()->payment_status);
        $summaryAfterDec = $shiftService->summarizeShift($shift->fresh());
        $this->assertEquals(150.00, (float) $summaryAfterDec['payment_reversals']);
        $this->assertEquals(750.00, (float) $summaryAfterDec['expected_closing_cash']); // 500 + 400 - 150

        // Test 5b: Explicit Idempotency-Key replay returns cleanly with zero duplicate movements; mismatched payload throws 409
        $movCountAfterDec = CashDrawerMovement::withoutGlobalScope('tenant')->where('shift_id', $shift->id)->count();
        $replayed = $this->postJson("/api/sales/{$payment->id}/payment", [
            'payment_type' => $this->cashA->id,
            'amount' => 250.00,
            'tendered_amount' => 250.00,
        ], ['Idempotency-Key' => 'pay-dec-1'])->assertOk();
        $this->assertEquals(250.00, (float) $replayed->json('data.attributes.amount'));
        $this->assertSame($movCountAfterDec, CashDrawerMovement::withoutGlobalScope('tenant')->where('shift_id', $shift->id)->count());

        try {
            $payRepo->updateSalePayment([
                'payment_type' => $this->cashA->id,
                'amount' => 300.00,
                'tendered_amount' => 300.00,
                'idempotency_key' => 'pay-dec-1',
            ], $payment->fresh());
            $this->fail('Expected Idempotency-Key conflict.');
        } catch (ConflictHttpException $e) {
            $this->assertStringContainsString('different payment update payload', $e->getMessage());
        }
    }

    /**
     * Test 2:
     * Editing payment linked to a closed shift is blocked on both updateSalePayment and updateSale.
     */
    public function test_closed_shift_payments_cannot_be_edited_via_legacy_payment_or_sale_update_routes(): void
    {
        $shiftService = app(CashDrawerShiftService::class);
        $saleRepo = app(SaleRepository::class);
        $payRepo = app(SalesPaymentRepository::class);

        Sanctum::actingAs($this->managerA);
        $shift = $shiftService->openShift($this->managerA, $this->tenantA, [
            'opening_float' => 500.00,
        ]);

        $sale = $saleRepo->storeSale($this->createSalePayload(1, [[
            'payment_type' => $this->cashA->id,
            'amount' => 200.00,
            'tendered_amount' => 200.00,
        ]]));
        $payment = $sale->payments()->firstOrFail();

        // Close shift (exact count 700 -> reconciled/closed)
        $shiftService->closeShift($shift, $this->managerA, ['counted_closing_cash' => 700.00]);

        // 1) Legacy SalesPayment update blocked via API & Repository
        $this->postJson("/api/sales/{$payment->id}/payment", [
            'payment_type' => $this->cardA->id,
            'amount' => 200.00,
        ])->assertStatus(422);

        try {
            $payRepo->updateSalePayment([
                'payment_type' => $this->cashA->id,
                'amount' => 150.00,
            ], $payment->fresh());
            $this->fail('Expected closed-shift payment edit rejection.');
        } catch (UnprocessableEntityHttpException $e) {
            $this->assertStringContainsString('closed', strtolower($e->getMessage()));
        }

        // 2) Legacy Sale update (PUT /api/sales/{id}) attempting to modify payment or mark UNPAID blocked
        $saleItem = $sale->saleItems()->firstOrFail();
        $unpaidPayload = $this->createSalePayload(1, [], ['payment_status' => Sale::UNPAID]);
        $unpaidPayload['sale_items'][0]['sale_item_id'] = $saleItem->id;

        try {
            $saleRepo->updateSale($unpaidPayload, $sale->id);
            $this->fail('Expected closed-shift sale UNPAID edit rejection.');
        } catch (UnprocessableEntityHttpException $e) {
            $this->assertStringContainsString('closed', strtolower($e->getMessage()));
        }

        $splitModifyPayload = $this->createSalePayload(1, [[
            'id' => $payment->id,
            'payment_type' => $this->cardA->id,
            'amount' => 200.00,
        ]]);
        $splitModifyPayload['sale_items'][0]['sale_item_id'] = $saleItem->id;

        $this->putJson("/api/sales/{$sale->id}", $splitModifyPayload)->assertStatus(422);

        // Historical payment & shift totals remain completely untouched
        $this->assertEquals($this->cashA->id, (int) $payment->fresh()->payment_type);
        $this->assertEquals(200.00, (float) $payment->fresh()->amount);
    }

    /**
     * Test 6 (P1-02):
     * Split payment update via SaleRepository::updateSale (applySalePaymentDetails $isUpdate=true):
     * - Enforces over-tender validation
     * - Produces auditable reversal and replacement cash drawer movements
     * - Prevents duplicate movements on repeated identical updates
     * - Preserves historical payment & denomination snapshots
     */
    public function test_p1_02_apply_sale_payment_details_split_update_ledger_consistency_and_denomination_preservation(): void
    {
        $shiftService = app(CashDrawerShiftService::class);
        $saleRepo = app(SaleRepository::class);

        $denom500 = CurrencyDenomination::whereNull('tenant_id')
            ->where('currency_id', $this->bdt->id)
            ->where('value_minor', 50000)
            ->firstOrFail();

        Sanctum::actingAs($this->managerA);
        $shift = $shiftService->openShift($this->managerA, $this->tenantA, [
            'opening_float' => 1000.00,
        ]);

        // Initial sale: 2 units = 400.00, paid Cash 400 with 500 tendered (100 change) and denomination snapshot
        $sale = $saleRepo->storeSale($this->createSalePayload(2, [[
            'payment_type' => $this->cashA->id,
            'amount' => 400.00,
            'tendered_amount' => 500.00,
        ]], [
            'tendered_denominations' => [
                ['denomination_id' => $denom500->id, 'quantity' => 1],
            ],
        ]));
        $saleItem = $sale->saleItems()->firstOrFail();
        $origPayment = $sale->payments()->firstOrFail();

        // Over-tender validation on $isUpdate = true when allow_over_tender_change = false
        Setting::where('tenant_id', $this->tenantA)->where('key', 'pos_cd_allow_over_tender_change')->update(['value' => 'false']);
        $blockedOverTender = $this->createSalePayload(2, [[
            'id' => $origPayment->id,
            'payment_type' => $this->cashA->id,
            'amount' => 400.00,
            'tendered_amount' => 500.00,
        ]]);
        $blockedOverTender['sale_items'][0]['sale_item_id'] = $saleItem->id;
        $this->putJson("/api/sales/{$sale->id}", $blockedOverTender)->assertStatus(422);

        // Non-cash over-tender via received_amount also blocked on update
        $blockedCardOver = $this->createSalePayload(2, [[
            'id' => $origPayment->id,
            'payment_type' => $this->cardA->id,
            'amount' => 400.00,
            'received_amount' => 450.00,
        ]]);
        $blockedCardOver['sale_items'][0]['sale_item_id'] = $saleItem->id;
        $this->putJson("/api/sales/{$sale->id}", $blockedCardOver)->assertStatus(422);
        Setting::where('tenant_id', $this->tenantA)->where('key', 'pos_cd_allow_over_tender_change')->update(['value' => 'true']);

        // Split payment update: replace single Cash 400 with Card 250 + Cash 150 (tendered 200, change 50)
        $splitPayload = $this->createSalePayload(2, [
            [
                'payment_type' => $this->cardA->id,
                'amount' => 250.00,
            ],
            [
                'payment_type' => $this->cashA->id,
                'amount' => 150.00,
                'tendered_amount' => 200.00,
            ],
        ]);
        $splitPayload['sale_items'][0]['sale_item_id'] = $saleItem->id;

        $updatedSale = $saleRepo->updateSale($splitPayload, $sale->id);
        $this->assertEquals(400.00, (float) $updatedSale->paid_amount);
        $this->assertEquals(450.00, (float) $updatedSale->received_amount);
        $this->assertCount(2, $updatedSale->payments()->get());

        // Auditable reversal (400 OUT) + replacement (150 IN) movements exist
        $reversalMov = CashDrawerMovement::withoutGlobalScope('tenant')
            ->where('shift_id', $shift->id)
            ->where('movement_type', CashDrawerMovement::TYPE_PAYMENT_REVERSAL)
            ->where('reference_type', 'sales_payment')
            ->where('reference_id', $origPayment->id)
            ->first();
        $this->assertNotNull($reversalMov);
        $this->assertEquals(400.00, (float) $reversalMov->amount);
        $this->assertStringContainsString('reversal', strtolower($reversalMov->reason));

        // Shift summary expected cash = 1000 + 150 = 1150
        $summary = $shiftService->summarizeShift($shift->fresh());
        $this->assertEquals(1150.00, (float) $summary['expected_closing_cash']);

        // Repeated identical split update (even without IDs) must NOT emit duplicate cash movements
        $movCountBeforeRepeat = CashDrawerMovement::withoutGlobalScope('tenant')->where('shift_id', $shift->id)->count();
        $saleRepo->updateSale($splitPayload, $sale->id);
        $this->assertSame($movCountBeforeRepeat, CashDrawerMovement::withoutGlobalScope('tenant')->where('shift_id', $shift->id)->count());

        // Historical denomination snapshot from original sale checkout remains preserved in CashCount
        $this->assertDatabaseHas('cash_counts', [
            'reference_type' => 'sale',
            'reference_id' => $sale->id,
            'total_minor' => 50000,
        ]);

        // Closing shift reconciles cleanly without double-counting untracked cash
        $closed = $shiftService->closeShift($shift->fresh(), $this->managerA, ['counted_closing_cash' => 1150.00]);
        $this->assertEquals(1150.00, (float) $closed->expected_closing_cash);
        $this->assertEquals(0.00, (float) $closed->cash_variance);
    }

    /**
     * Tests 7 (backend) & 8:
     * - DocumentDataService includes denominations only when include_denominations=1
     * - Arabic sale PDF renders RTL Cash Received, Change Returned, split payment breakdown, and optional denominations
     */
    public function test_p2_universal_pdf_data_and_arabic_sale_pdf_render_payment_breakdown_and_denominations(): void
    {
        $shiftService = app(CashDrawerShiftService::class);
        $saleRepo = app(SaleRepository::class);

        $denom500 = CurrencyDenomination::whereNull('tenant_id')
            ->where('currency_id', $this->bdt->id)
            ->where('value_minor', 50000)
            ->firstOrFail();

        Sanctum::actingAs($this->managerA);
        $shiftService->openShift($this->managerA, $this->tenantA, ['opening_float' => 500.00]);

        // Split sale: Card 100 + Cash 300 applied (500 tendered, 200 change)
        $sale = $saleRepo->storeSale($this->createSalePayload(2, [
            ['payment_type' => $this->cardA->id, 'amount' => 100.00],
            ['payment_type' => $this->cashA->id, 'amount' => 300.00, 'tendered_amount' => 500.00],
        ], [
            'tendered_denominations' => [
                ['denomination_id' => $denom500->id, 'quantity' => 1],
            ],
        ]));

        // Default DocumentDataService without include_denominations omits denominations
        $docWithout = app(DocumentDataService::class)->resolve('sale', $sale->id, null, $this->managerA, $this->storeA->id);
        $this->assertEmpty($docWithout['payment']['denominations']);

        // With include_denominations=1, DocumentDataService includes persisted denominations
        request()->merge(['include_denominations' => '1']);
        $docWith = app(DocumentDataService::class)->resolve('sale', $sale->id, null, $this->managerA, $this->storeA->id);
        $this->assertNotEmpty($docWith['payment']['denominations']);
        $this->assertEquals(500.0, (float) $docWith['payment']['denominations'][0]['total_amount']);

        // Render Arabic sale PDF template with app locale 'ar'
        $prevLocale = app()->getLocale();
        app()->setLocale('ar');
        try {
            $saleLoaded = $sale->fresh(['user', 'customer', 'saleItems.product', 'payments.paymentMethod']);
            $taxes = collect();
            $companyLogo = '';
            $html = view('pdf.ar.sale-pdf', [
                'sale' => $saleLoaded,
                'companyLogo' => $companyLogo,
                'taxes' => $taxes,
            ])->render();
        } finally {
            app()->setLocale($prevLocale);
            request()->request->remove('include_denominations');
        }

        $this->assertStringContainsString('dir="rtl"', $html);
        $this->assertStringContainsString('النقد المستلم', $html);
        $this->assertStringContainsString('500.00', $html);
        $this->assertStringContainsString('الباقي المرتجع', $html);
        $this->assertStringContainsString('200.00', $html);
        $this->assertStringContainsString('Card', $html);
        $this->assertStringContainsString('Cash', $html);
        $this->assertStringContainsString('الفئة النقدية', $html);
    }

    /**
     * Tests 9 & 10 (P3-01):
     * - Cashier (including legacy cashier with manage_pos_screen & manage_sale) cannot inspect another cashier's register details (403)
     * - Cross-tenant register ID returns 403
     * - Cashier's own POS screen get-register-details still works
     * - Supervisor & Account Owner can inspect other cashiers' registers
     * - Blind-closing redaction remains enforced for cashiers on both open and own closed registers
     */
    public function test_p3_01_register_details_authorization_and_blind_close_redaction(): void
    {
        $shiftService = app(CashDrawerShiftService::class);

        Sanctum::actingAs($this->cashierA);
        $shift1 = $shiftService->openShift($this->cashierA, $this->tenantA, ['opening_float' => 500.00]);
        $reg1 = POSRegister::where('shift_id', $shift1->id)->firstOrFail();

        $terminal2 = \App\Models\PosRegisterTerminal::create([
            'tenant_id' => $this->tenantA,
            'name' => 'Counter 2',
            'code' => 'REG-02',
            'warehouse_id' => $this->warehouseA->id,
            'is_active' => true,
            'is_default' => false,
        ]);

        Sanctum::actingAs($this->cashierA2);
        $shift2 = $shiftService->openShift($this->cashierA2, $this->tenantA, [
            'terminal_id' => $terminal2->id,
            'opening_float' => 300.00,
        ]);
        $reg2 = POSRegister::where('shift_id', $shift2->id)->firstOrFail();

        Sanctum::actingAs($this->ownerB);
        $shiftB = $shiftService->openShift($this->ownerB, $this->tenantB, ['opening_float' => 200.00]);
        $regB = POSRegister::withoutGlobalScope('tenant')->where('shift_id', $shiftB->id)->firstOrFail();

        // 1) Own POS screen access works when blind_closing=false
        Sanctum::actingAs($this->cashierA);
        $own = $this->getJson('/api/get-register-details')->assertOk()->json('data');
        $this->assertEquals(500.0, (float) $own['cash_in_hand']);

        // 2) CashierA cannot inspect CashierA2's register -> 403
        $this->getJson("/api/get-register-details/{$reg2->id}")->assertStatus(403);

        // 3) Legacy cashier WITH manage_pos_screen & manage_sale STILL cannot inspect CashierA2's register -> 403
        Sanctum::actingAs($this->legacyCashierA);
        $this->getJson("/api/get-register-details/{$reg2->id}")->assertStatus(403);

        // 4) Cross-tenant register ID returns 403 (even for Manager/Owner of Tenant A)
        Sanctum::actingAs($this->managerA);
        $this->getJson("/api/get-register-details/{$regB->id}")->assertStatus(403);

        // 5) Supervisor (Manager) & Account Owner CAN inspect CashierA2's register -> 200
        $mgrView = $this->getJson("/api/get-register-details/{$reg2->id}")->assertOk()->json('data');
        $this->assertEquals(300.0, (float) $mgrView['cash_in_hand']);

        Sanctum::actingAs($this->ownerA);
        $ownerView = $this->getJson("/api/get-register-details/{$reg2->id}")->assertOk()->json('data');
        $this->assertEquals(300.0, (float) $ownerView['cash_in_hand']);

        // 6) Blind-close redaction remains enforced for cashiers (even legacy cashier with manage_pos_screen)
        Setting::where('tenant_id', $this->tenantA)->where('key', 'pos_cd_blind_closing')->update(['value' => 'true']);
        Sanctum::actingAs($this->cashierA);
        $blindOwn = $this->getJson('/api/get-register-details')->assertOk()->json('data');
        $this->assertTrue((bool) $blindOwn['blind_closing']);
        $this->assertArrayNotHasKey('expected_closing_cash', $blindOwn);
        $this->assertArrayNotHasKey('total_cash_amount', $blindOwn);
        $this->assertArrayNotHasKey('cash_in_hand', $blindOwn);
        $this->assertArrayNotHasKey('payment_methods', $blindOwn);

        $blindOwnById = $this->getJson("/api/get-register-details/{$reg1->id}")->assertOk()->json('data');
        $this->assertTrue((bool) $blindOwnById['blind_closing']);
        $this->assertArrayNotHasKey('expected_closing_cash', $blindOwnById);

        // Supervisor still sees full details under blind closing
        Sanctum::actingAs($this->managerA);
        $mgrBlind = $this->getJson("/api/get-register-details/{$reg1->id}")->assertOk()->json('data');
        $this->assertArrayNotHasKey('blind_closing', $mgrBlind);
        $this->assertEquals(500.0, (float) $mgrBlind['expected_closing_cash']);
    }
}
