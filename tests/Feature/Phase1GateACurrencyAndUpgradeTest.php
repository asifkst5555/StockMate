<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckPlanFeature;
use App\Http\Middleware\CheckSubscription;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalesPayment;
use App\Models\Setting;
use App\Models\Store;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class Phase1GateACurrencyAndUpgradeTest extends TestCase
{
    private User $ownerA;
    private User $ownerB;
    private string $tenantA;
    private string $tenantB;
    private Currency $bdt;
    private Currency $eur;
    private Sale $saleB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            CheckSubscription::class,
            CheckPlanFeature::class,
        ]);

        $this->buildMinimalSqliteSchema();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->seedTenantFixtures();
    }

    private function buildMinimalSqliteSchema(): void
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
            $t->string('name');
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
        Schema::create('languages', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('iso_code');
            $t->boolean('is_default')->default(false);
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
            $t->timestamps();
        });
        Schema::create('units', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->string('name');
            $t->string('short_name')->nullable();
            $t->unsignedBigInteger('base_unit')->nullable();
            $t->timestamps();
        });
        Schema::create('products', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->unsignedBigInteger('main_product_id')->nullable();
            $t->string('name');
            $t->string('code')->nullable();
            $t->decimal('product_cost', 15, 2)->default(0);
            $t->decimal('product_price', 15, 2)->default(0);
            $t->string('sale_unit')->nullable();
            $t->timestamps();
        });
        Schema::create('main_products', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->string('name');
            $t->string('code')->nullable();
            $t->integer('product_type')->default(1);
            $t->timestamps();
        });
        Schema::create('variations', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->string('name');
            $t->timestamps();
        });
        Schema::create('variation_types', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('variation_id');
            $t->string('name');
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
        Schema::create('payment_methods', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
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
            $t->decimal('shipping', 15, 2)->default(0);
            $t->decimal('grand_total', 15, 2)->default(0);
            $t->decimal('received_amount', 15, 2)->default(0);
            $t->decimal('paid_amount', 15, 2)->default(0);
            $t->unsignedBigInteger('payment_type')->nullable();
            $t->string('reference_code')->nullable();
            $t->integer('status')->default(1);
            $t->integer('payment_status')->default(1);
            $t->integer('is_return')->default(0);
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('lifecycle_state', 32)->default('posted');
            $t->timestamps();
        });
        Schema::create('sale_items', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('sale_id');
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
        Schema::create('sales_payments', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('sale_id');
            $t->string('reference')->nullable();
            $t->string('payment_date')->nullable();
            $t->unsignedBigInteger('payment_type')->nullable();
            $t->decimal('amount', 15, 2)->default(0);
            $t->decimal('received_amount', 15, 2)->nullable();
            $t->string('entry_type', 32)->default('payment');
            $t->string('lifecycle_state', 32)->default('posted');
            $t->unsignedBigInteger('shift_id')->nullable();
            $t->timestamps();
        });
        Schema::create('sales_return', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id')->nullable();
            $t->unsignedBigInteger('sale_id')->nullable();
            $t->date('date')->nullable();
            $t->integer('status')->default(1);
            $t->decimal('grand_total', 15, 2)->default(0);
            $t->string('lifecycle_state', 32)->default('posted');
            $t->timestamps();
        });
        Schema::create('sale_return_items', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('sale_return_id');
            $t->unsignedBigInteger('product_id');
            $t->decimal('quantity', 15, 2)->default(0);
            $t->decimal('sub_total', 15, 2)->default(0);
            $t->timestamps();
        });
        Schema::create('cash_counts', function (Blueprint $t) {
            $t->id();
            $t->string('tenant_id');
            $t->unsignedBigInteger('shift_id')->nullable();
            $t->unsignedBigInteger('currency_id')->nullable();
            $t->string('currency_code', 16)->nullable();
            $t->string('currency_symbol', 16)->nullable();
            $t->string('context', 40);
            $t->string('reference_type', 40)->nullable();
            $t->unsignedBigInteger('reference_id')->nullable();
            $t->decimal('total_amount', 15, 2)->default(0);
            $t->bigInteger('total_minor')->default(0);
            $t->unsignedBigInteger('counted_by_user_id');
            $t->timestamp('counted_at')->nullable();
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
            $t->string('disk')->default('public');
            $t->string('conversions_disk')->nullable();
            $t->unsignedBigInteger('size')->default(0);
            $t->json('manipulations');
            $t->json('custom_properties');
            $t->json('generated_conversions');
            $t->json('responsive_images');
            $t->unsignedInteger('order_column')->nullable();
            $t->timestamps();
        });
    }

    private function seedTenantFixtures(): void
    {
        $suffix = Str::lower(Str::random(6));
        $this->tenantA = "ga_tA_{$suffix}";
        $this->tenantB = "ga_tB_{$suffix}";

        DB::table('tenants')->insert([
            ['id' => $this->tenantA, 'store_id' => 'sA', 'created_at' => now(), 'updated_at' => now(), 'data' => '{}'],
            ['id' => $this->tenantB, 'store_id' => 'sB', 'created_at' => now(), 'updated_at' => now(), 'data' => '{}'],
        ]);

        $this->bdt = Currency::create(['name' => 'Bangladeshi Taka', 'code' => 'BDT', 'symbol' => '৳']);
        $this->eur = Currency::create(['name' => 'Euro', 'code' => 'EUR', 'symbol' => '€']);

        $permView = Permission::create(['name' => 'view_sale', 'display_name' => 'View Sale', 'guard_name' => 'web']);
        $role = Role::create(['name' => Role::ADMIN, 'display_name' => 'Admin', 'guard_name' => 'web']);
        $role->givePermissionTo($permView);

        $this->ownerA = User::create([
            'tenant_id' => $this->tenantA,
            'first_name' => 'Owner',
            'last_name' => 'A',
            'email' => "ownerA_{$suffix}@test.local",
            'password' => Hash::make('Secret123!'),
            'status' => 1,
            'email_verified_at' => now(),
        ]);
        $this->ownerA->assignRole($role);

        $this->ownerB = User::create([
            'tenant_id' => $this->tenantB,
            'first_name' => 'Owner',
            'last_name' => 'B',
            'email' => "ownerB_{$suffix}@test.local",
            'password' => Hash::make('Secret123!'),
            'status' => 1,
            'email_verified_at' => now(),
        ]);
        $this->ownerB->assignRole($role);

        Store::create(['name' => 'Store A', 'tenant_id' => $this->tenantA, 'user_id' => $this->ownerA->id, 'status' => 1]);
        Store::create(['name' => 'Store B', 'tenant_id' => $this->tenantB, 'user_id' => $this->ownerB->id, 'status' => 1]);

        Setting::create(['tenant_id' => $this->tenantA, 'key' => 'currency', 'value' => (string) $this->bdt->id]);

        $whB = Warehouse::create(['tenant_id' => $this->tenantB, 'name' => 'WH B']);
        $custB = Customer::create(['tenant_id' => $this->tenantB, 'name' => 'Customer B']);
        $unitB = Unit::create(['tenant_id' => $this->tenantB, 'name' => 'Piece', 'short_name' => 'pc']);
        $prodB = Product::create(['tenant_id' => $this->tenantB, 'name' => 'Tea Pack', 'code' => 'TEA-B1', 'product_cost' => 50, 'product_price' => 100, 'sale_unit' => (string) $unitB->id]);
        $pmB = PaymentMethod::create(['tenant_id' => $this->tenantB, 'name' => 'Cash', 'status' => 1]);

        $this->saleB = Sale::create([
            'tenant_id' => $this->tenantB,
            'date' => date('Y-m-d'),
            'customer_id' => $custB->id,
            'warehouse_id' => $whB->id,
            'grand_total' => 100.00,
            'received_amount' => 100.00,
            'paid_amount' => 100.00,
            'payment_type' => $pmB->id,
            'reference_code' => 'SA_B_001',
            'user_id' => $this->ownerB->id,
        ]);
        DB::table('sale_items')->insert([
            'sale_id' => $this->saleB->id,
            'product_id' => $prodB->id,
            'product_price' => 100.00,
            'net_unit_price' => 100.00,
            'sale_unit' => $unitB->id,
            'quantity' => 1,
            'sub_total' => 100.00,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('sales_payments')->insert([
            'sale_id' => $this->saleB->id,
            'payment_type' => $pmB->id,
            'amount' => 100.00,
            'received_amount' => 100.00,
            'payment_date' => date('Y-m-d'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_get_currency_code_handles_missing_nonexistent_and_tenant_scoped_settings(): void
    {
        // Tenant B has NO currency setting -> must return '' (never assume $, USD, BDT)
        Sanctum::actingAs($this->ownerB);
        $this->assertSame('', getCurrencyCode());
        $this->assertSame('150.00', currencyAlignment('150.00'));

        // Tenant B references nonexistent currency ID -> must return '' safely
        Setting::create(['tenant_id' => $this->tenantB, 'key' => 'currency', 'value' => '999999']);
        $this->assertSame('', getCurrencyCode());
        $this->assertSame('150.00', currencyAlignment('150.00'));

        // Tenant A has valid BDT currency setting -> returns '৳' scoped to Tenant A
        Sanctum::actingAs($this->ownerA);
        $this->assertSame('৳', getCurrencyCode());
        $this->assertSame('৳ 150.00', currencyAlignment('150.00'));

        // Tenant B updated to EUR -> scoped to Tenant B without leaking Tenant A's BDT
        Sanctum::actingAs($this->ownerB);
        Setting::where('tenant_id', $this->tenantB)->where('key', 'currency')->update(['value' => (string) $this->eur->id]);
        $this->assertSame('€', getCurrencyCode());
        $this->assertSame('€ 150.00', currencyAlignment('150.00'));
    }

    public function test_sale_info_and_pdf_templates_succeed_when_currency_setting_is_missing(): void
    {
        Sanctum::actingAs($this->ownerB);
        $this->assertSame('', getCurrencyCode());

        // Sale info endpoint must not throw ErrorException when currency setting is absent
        $response = $this->getJson('/api/sale-info/' . $this->saleB->id);
        $response->assertStatus(200);
        $this->assertSame('SA_B_001', $response->json('data.reference_code'));

        // Both English and Arabic PDF blade templates render safely with empty currency string
        $sale = Sale::with(['saleItems.product', 'customer', 'warehouse', 'payments'])->findOrFail($this->saleB->id);
        $enHtml = view('pdf.sale-pdf', ['sale' => $sale, 'companyLogo' => '', 'taxes' => collect()])->render();
        $arHtml = view('pdf.ar.sale-pdf', ['sale' => $sale, 'companyLogo' => '', 'taxes' => collect()])->render();

        $this->assertStringContainsString('SA_B_001', $enHtml);
        $this->assertStringContainsString('SA_B_001', $arHtml);
    }

    public function test_unauthenticated_upgrade_routes_are_unavailable_even_when_upgrade_mode_is_enabled(): void
    {
        config(['app.upgrade_mode' => true]);

        Artisan::shouldReceive('call')->with('migrate', \Mockery::any())->never();

        foreach (['/upgrade-to-v1-2-0', '/upgrade/database'] as $uri) {
            $resp = $this->get($uri);
            $resp->assertStatus(404);
            $this->assertStringNotContainsString('UPGRADE_MODE', (string) $resp->getContent());
            $this->assertStringNotContainsString('.env', (string) $resp->getContent());
        }

        // Confirm normal application routes & authenticated API remain unaffected
        $this->get('/')->assertStatus(302)->assertRedirect('/login');
        $this->get('/login')->assertStatus(200);

        Sanctum::actingAs($this->ownerA);
        $this->getJson('/api/languages')->assertStatus(200);
    }
}
