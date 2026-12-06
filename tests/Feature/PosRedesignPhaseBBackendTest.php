<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckPlanFeature;
use App\Http\Middleware\CheckSubscription;
use App\Models\Customer;
use App\Models\Hold;
use App\Models\MainProduct;
use App\Models\ManageStock;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Role;
use App\Models\Sale;
use App\Models\Setting;
use App\Models\User;
use App\Models\Warehouse;
use App\Repositories\SaleRepository;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Middlewares\PermissionMiddleware;
use Spatie\Permission\Middlewares\RoleMiddleware;
use Spatie\Permission\Middlewares\RoleOrPermissionMiddleware;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Tests\TestCase;

class PosRedesignPhaseBBackendTest extends TestCase
{
    private string $tenantA = 'tenant_pos_b_a';
    private string $tenantB = 'tenant_pos_b_b';
    private string $fixtureSuffix = '';
    private bool $manualTransactionActive = false;

    private User $adminA;
    private User $adminB;
    private Warehouse $warehouseA1;
    private Warehouse $warehouseA2;
    private Warehouse $warehouseB1;
    private Customer $customerA;
    private Product $productA;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fixtureSuffix = Str::lower(Str::random(6));
        $this->tenantA = 'tenant_pos_b_a_' . $this->fixtureSuffix;
        $this->tenantB = 'tenant_pos_b_b_' . $this->fixtureSuffix;

        $this->withoutMiddleware([
            CheckSubscription::class,
            CheckPlanFeature::class,
            PermissionMiddleware::class,
            RoleMiddleware::class,
            RoleOrPermissionMiddleware::class,
        ]);

        $this->createMinimalSchema();

        if (DB::getDriverName() !== 'sqlite') {
            DB::beginTransaction();
            $this->manualTransactionActive = true;
        }

        $this->seedFixtures();
    }

    protected function tearDown(): void
    {
        try {
            if ($this->manualTransactionActive && DB::transactionLevel() > 0) {
                DB::rollBack();
            }
        } finally {
            $this->manualTransactionActive = false;
            parent::tearDown();
        }
    }

    private function createMinimalSchema(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            return;
        }

        Schema::dropAllTables();

        Schema::create('tenants', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('store_id')->nullable();
            $table->json('data')->nullable();
            $table->timestamps();
        });

        Schema::create('stores', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('name');
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('display_name')->nullable();
            $table->string('guard_name')->default('web');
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

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('email')->unique();
            $table->string('phone')->nullable();
            $table->string('password');
            $table->string('tenant_id')->nullable();
            $table->timestamp('email_verified_at')->nullable();
            $table->integer('status')->default(1);
            $table->string('language')->default('en');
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
            $table->boolean('is_default')->default(false);
            $table->boolean('pos_enabled')->default(true);
            $table->timestamps();
        });

        Schema::create('user_warehouses', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('warehouse_id');
            $table->timestamps();
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('key');
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::create('currencies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code');
            $table->string('symbol');
            $table->timestamps();
        });

        Schema::create('countries', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('short_code')->nullable();
            $table->string('phone_code')->nullable();
            $table->timestamps();
        });

        Schema::create('payment_methods', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        Schema::create('sadmin_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key');
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('country')->nullable();
            $table->string('city')->nullable();
            $table->text('address')->nullable();
            $table->date('dob')->nullable();
            $table->timestamps();
        });

        Schema::create('product_categories', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('brands', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('units', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->string('short_name')->nullable();
            $table->unsignedBigInteger('base_unit')->nullable();
            $table->timestamps();
        });

        Schema::create('main_products', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->string('code')->nullable();
            $table->integer('product_type')->default(1);
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('main_product_id')->nullable();
            $table->string('name');
            $table->string('code')->nullable();
            $table->unsignedBigInteger('product_category_id')->nullable();
            $table->unsignedBigInteger('brand_id')->nullable();
            $table->double('product_cost')->default(10);
            $table->double('product_price')->default(20);
            $table->string('product_unit')->default('1');
            $table->string('sale_unit')->nullable();
            $table->string('purchase_unit')->nullable();
            $table->integer('stock_alert')->nullable();
            $table->integer('quantity_limit')->nullable();
            $table->integer('barcode_symbol')->default(1);
            $table->string('variant_id')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('variation_products', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('main_product_id')->nullable();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('variation_id');
            $table->unsignedBigInteger('variation_type_id');
            $table->timestamps();

            $table->foreign('product_id')->references('id')->on('products')->onDelete('cascade');
            $table->foreign('main_product_id')->references('id')->on('main_products')->onDelete('cascade');
        });

        Schema::create('media', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->morphs('model');
            $table->uuid('uuid')->nullable()->unique();
            $table->string('collection_name');
            $table->string('name');
            $table->string('file_name');
            $table->string('mime_type')->nullable();
            $table->string('disk');
            $table->string('conversions_disk')->nullable();
            $table->unsignedBigInteger('size');
            $table->json('manipulations');
            $table->json('custom_properties');
            $table->json('generated_conversions');
            $table->json('responsive_images');
            $table->unsignedInteger('order_column')->nullable()->index();
            $table->nullableTimestamps();
        });

        Schema::create('manage_stocks', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('warehouse_id');
            $table->unsignedBigInteger('product_id');
            $table->double('quantity')->default(0);
            $table->double('alert')->default(0);
            $table->timestamps();
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('warehouse_id');
            $table->unsignedBigInteger('product_id');
            $table->string('type')->nullable();
            $table->double('quantity_change')->default(0);
            $table->double('quantity_before')->default(0);
            $table->double('quantity_after')->default(0);
            $table->double('unit_cost')->nullable();
            $table->string('reference_type')->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->string('note')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamps();
        });

        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->date('date');
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('warehouse_id');
            $table->double('tax_rate')->default(0);
            $table->double('tax_amount')->default(0);
            $table->double('discount')->default(0);
            $table->double('shipping')->default(0);
            $table->double('grand_total')->default(0);
            $table->double('received_amount')->nullable()->default(0);
            $table->double('paid_amount')->nullable()->default(0);
            $table->integer('payment_type')->nullable();
            $table->integer('payment_status')->default(Sale::UNPAID);
            $table->integer('status')->default(Sale::COMPLETED);
            $table->text('note')->nullable();
            $table->string('reference_code')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->boolean('is_return')->default(false);
            $table->timestamps();
        });

        Schema::create('sale_items', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('sale_id');
            $table->unsignedBigInteger('product_id');
            $table->double('product_price')->default(0);
            $table->double('net_unit_price')->default(0);
            $table->integer('tax_type')->default(1);
            $table->double('tax_value')->default(0);
            $table->double('tax_amount')->default(0);
            $table->integer('discount_type')->default(1);
            $table->double('discount_value')->default(0);
            $table->double('discount_amount')->default(0);
            $table->unsignedBigInteger('sale_unit')->nullable();
            $table->double('quantity')->default(1);
            $table->double('sub_total')->default(0);
            $table->string('price_type')->nullable();
            $table->double('product_cost')->default(0);
            $table->timestamps();
        });

        Schema::create('sales_payments', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('sale_id');
            $table->string('reference')->nullable();
            $table->date('payment_date')->nullable();
            $table->integer('payment_type')->nullable();
            $table->double('amount')->default(0);
            $table->double('received_amount')->default(0);
            $table->timestamps();
        });

        Schema::create('holds', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('reference_code')->nullable();
            $table->date('date');
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('warehouse_id');
            $table->double('tax_rate')->default(0);
            $table->double('tax_amount')->default(0);
            $table->double('discount')->default(0);
            $table->double('shipping')->default(0);
            $table->double('grand_total')->default(0);
            $table->double('received_amount')->nullable()->default(0);
            $table->double('paid_amount')->nullable()->default(0);
            $table->integer('status')->default(1);
            $table->text('note')->nullable();
            $table->timestamps();
        });

        Schema::create('hold_items', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('hold_id');
            $table->unsignedBigInteger('product_id');
            $table->double('product_price')->default(0);
            $table->double('net_unit_price')->default(0);
            $table->integer('tax_type')->default(1);
            $table->double('tax_value')->default(0);
            $table->double('tax_amount')->default(0);
            $table->integer('discount_type')->default(1);
            $table->double('discount_value')->default(0);
            $table->double('discount_amount')->default(0);
            $table->unsignedBigInteger('sale_unit')->nullable();
            $table->double('quantity')->default(1);
            $table->double('sub_total')->default(0);
            $table->string('price_type')->nullable();
            $table->double('product_cost')->default(0);
            $table->timestamps();
        });
    }

    private function seedFixtures(): void
    {
        DB::table('tenants')->insert([
            ['id' => $this->tenantA, 'store_id' => 'store_a_' . $this->fixtureSuffix, 'data' => '{}', 'created_at' => now(), 'updated_at' => now()],
            ['id' => $this->tenantB, 'store_id' => 'store_b_' . $this->fixtureSuffix, 'data' => '{}', 'created_at' => now(), 'updated_at' => now()],
        ]);

        Role::findOrCreate(Role::ADMIN, 'web');

        $this->adminA = User::create([
            'first_name' => 'Admin',
            'last_name' => 'A',
            'email' => 'admin.a.' . Str::random(5) . '@stockmate.test',
            'phone' => '01700000001',
            'password' => Hash::make('password'),
            'tenant_id' => $this->tenantA,
            'email_verified_at' => now(),
            'status' => 1,
        ]);
        $this->adminA->assignRole(Role::ADMIN);

        $this->adminB = User::create([
            'first_name' => 'Admin',
            'last_name' => 'B',
            'email' => 'admin.b.' . Str::random(5) . '@stockmate.test',
            'phone' => '01700000002',
            'password' => Hash::make('password'),
            'tenant_id' => $this->tenantB,
            'email_verified_at' => now(),
            'status' => 1,
        ]);
        $this->adminB->assignRole(Role::ADMIN);

        DB::table('stores')->insert([
            ['tenant_id' => $this->tenantA, 'user_id' => $this->adminA->id, 'name' => 'Store A', 'status' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['tenant_id' => $this->tenantB, 'user_id' => $this->adminB->id, 'name' => 'Store B', 'status' => 1, 'created_at' => now(), 'updated_at' => now()],
        ]);

        DB::table('warehouses')->insert([
            [
                'tenant_id' => $this->tenantA,
                'name' => 'Tenant A Main Warehouse',
                'phone' => '01711111111',
                'country' => 'Bangladesh',
                'city' => 'Dhaka',
                'email' => 'wh1@a.test',
                'zip_code' => '1200',
                'is_default' => true,
                'pos_enabled' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'tenant_id' => $this->tenantA,
                'name' => 'Tenant A Disabled Warehouse',
                'phone' => '01711111112',
                'country' => 'Bangladesh',
                'city' => 'Dhaka',
                'email' => 'wh2@a.test',
                'zip_code' => '1200',
                'is_default' => false,
                'pos_enabled' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'tenant_id' => $this->tenantB,
                'name' => 'Tenant B Warehouse',
                'phone' => '01722222222',
                'country' => 'Bangladesh',
                'city' => 'Chattogram',
                'email' => 'wh1@b.test',
                'zip_code' => '4000',
                'is_default' => true,
                'pos_enabled' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $this->warehouseA1 = Warehouse::withoutGlobalScopes()->where('tenant_id', $this->tenantA)->where('name', 'Tenant A Main Warehouse')->firstOrFail();
        $this->warehouseA2 = Warehouse::withoutGlobalScopes()->where('tenant_id', $this->tenantA)->where('name', 'Tenant A Disabled Warehouse')->firstOrFail();
        $this->warehouseB1 = Warehouse::withoutGlobalScopes()->where('tenant_id', $this->tenantB)->where('name', 'Tenant B Warehouse')->firstOrFail();

        $this->customerA = Customer::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA,
            'name' => 'Walk-in Customer A',
            'email' => 'cust@a.test',
            'phone' => '01800000001',
            'country' => 'Bangladesh',
            'city' => 'Dhaka',
            'address' => 'Dhaka',
        ]);

        $cat = ProductCategory::withoutGlobalScopes()->create(['tenant_id' => $this->tenantA, 'name' => 'Beverages']);
        $unit = DB::table('units')->insertGetId(['tenant_id' => $this->tenantA, 'name' => 'Piece', 'short_name' => 'pc']);
        $main = MainProduct::withoutGlobalScopes()->create(['tenant_id' => $this->tenantA, 'name' => 'Sparkling Water', 'code' => 'SW-01-' . $this->fixtureSuffix]);

        $this->productA = Product::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA,
            'main_product_id' => $main->id,
            'name' => 'Sparkling Water 500ml',
            'code' => 'SW-01-' . $this->fixtureSuffix,
            'product_category_id' => $cat->id,
            'product_cost' => 10,
            'product_price' => 25,
            'product_unit' => (string) $unit,
            'sale_unit' => (string) $unit,
            'purchase_unit' => (string) $unit,
        ]);

        ManageStock::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA,
            'warehouse_id' => $this->warehouseA1->id,
            'product_id' => $this->productA->id,
            'quantity' => 50,
            'alert' => 5,
        ]);

        ManageStock::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA,
            'warehouse_id' => $this->warehouseA2->id,
            'product_id' => $this->productA->id,
            'quantity' => 50,
            'alert' => 5,
        ]);

        $currencyId = DB::table('currencies')
            ->where('code', 'USD')
            ->orWhere('name', 'US Dollar')
            ->value('id')
            ?? DB::table('currencies')->insertGetId([
                'name' => 'US Dollar',
                'code' => 'USD',
                'symbol' => '$',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

        DB::table('settings')->insert([
            ['tenant_id' => $this->tenantA, 'key' => 'default_warehouse', 'value' => (string) $this->warehouseA1->id, 'created_at' => now(), 'updated_at' => now()],
            ['tenant_id' => $this->tenantA, 'key' => 'default_customer', 'value' => (string) $this->customerA->id, 'created_at' => now(), 'updated_at' => now()],
            ['tenant_id' => $this->tenantA, 'key' => 'currency', 'value' => (string) $currencyId, 'created_at' => now(), 'updated_at' => now()],
        ]);
    }

    private function actingAsTenant(User $user): void
    {
        Sanctum::actingAs($user, ['*']);
        $this->actingAs($user);
    }

    public function test_migration_adds_and_removes_pos_enabled_column_safely(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            $this->markTestSkipped('Inline warehouses migration rollback test requires isolated SQLite schema.');
        }

        Schema::dropIfExists('warehouses');
        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });

        $migration = require database_path('migrations/2026_12_03_131000_add_pos_enabled_to_warehouses_table.php');
        $migration->up();

        $this->assertTrue(Schema::hasColumn('warehouses', 'pos_enabled'));

        DB::table('warehouses')->insert(['name' => 'Legacy Warehouse', 'is_default' => 0]);
        $row = DB::table('warehouses')->where('name', 'Legacy Warehouse')->first();
        $this->assertEquals(1, $row->pos_enabled);

        $migration->down();
        $this->assertFalse(Schema::hasColumn('warehouses', 'pos_enabled'));
    }

    public function test_warehouse_index_filter_and_toggle_respect_pos_enabled_and_tenant_isolation(): void
    {
        $this->actingAsTenant($this->adminA);

        $allResponse = $this->getJson('/api/warehouses');
        $allResponse->assertStatus(200);
        $this->assertCount(2, $allResponse->json('data'));

        $posOnlyResponse = $this->getJson('/api/warehouses?pos_enabled=1');
        $posOnlyResponse->assertStatus(200);
        $posData = $posOnlyResponse->json('data');
        $this->assertCount(1, $posData);
        $this->assertSame($this->warehouseA1->id, $posData[0]['id']);
        $this->assertTrue($posData[0]['attributes']['pos_enabled']);

        // Mass-assignment protection: pos_enabled is NOT in $fillable
        $massAssigned = Warehouse::create([
            'tenant_id' => $this->tenantA,
            'name' => 'Mass Assigned Check',
            'phone' => '01733333333',
            'country' => 'Bangladesh',
            'city' => 'Dhaka',
            'email' => 'ma@a.test',
            'zip_code' => '1200',
            'pos_enabled' => false,
        ]);
        $massAssigned->refresh();
        $this->assertTrue((bool) $massAssigned->pos_enabled);

        // Authorized update toggles pos_enabled
        $toggleResp = $this->putJson("/api/warehouses/{$this->warehouseA2->id}", [
            'name' => $this->warehouseA2->name,
            'phone' => $this->warehouseA2->phone,
            'country' => $this->warehouseA2->country,
            'city' => $this->warehouseA2->city,
            'email' => $this->warehouseA2->email,
            'zip_code' => $this->warehouseA2->zip_code,
            'pos_enabled' => true,
        ]);
        $toggleResp->assertStatus(200);
        $this->assertTrue((bool) $this->warehouseA2->fresh()->pos_enabled);

        // Tenant isolation: Tenant B cannot toggle Tenant A warehouse
        $this->actingAsTenant($this->adminB);
        $crossResp = $this->putJson("/api/warehouses/{$this->warehouseA2->id}", [
            'name' => $this->warehouseA2->name,
            'phone' => $this->warehouseA2->phone,
            'country' => $this->warehouseA2->country,
            'city' => $this->warehouseA2->city,
            'email' => $this->warehouseA2->email,
            'zip_code' => $this->warehouseA2->zip_code,
            'pos_enabled' => false,
        ]);
        $this->assertContains($crossResp->status(), [403, 404]);
        $this->assertTrue((bool) $this->warehouseA2->fresh()->pos_enabled);
    }

    public function test_pos_settings_get_update_defaults_validation_and_tenant_isolation(): void
    {
        $this->actingAsTenant($this->adminA);

        $getResp = $this->getJson('/api/pos-settings');
        $getResp->assertStatus(200);
        $attrs = $getResp->json('data.attributes');
        $this->assertSame('6', $attrs['pos_grid_columns']);
        $this->assertSame('true', $attrs['pos_show_product_image']);
        $this->assertSame('false', $attrs['pos_show_sku']);
        $this->assertCount(2, $attrs['warehouses']);

        // Invalid grid columns must fail validation
        $badResp = $this->postJson('/api/pos-settings/update', [
            'pos_grid_columns' => '7',
        ]);
        $badResp->assertStatus(422);

        // Cross-tenant warehouse toggle attempt is rejected
        $crossWhResp = $this->postJson('/api/pos-settings/update', [
            'pos_warehouses' => [
                ['id' => $this->warehouseB1->id, 'pos_enabled' => false],
            ],
        ]);
        $crossWhResp->assertStatus(422);
        $this->assertTrue((bool) $this->warehouseB1->fresh()->pos_enabled);

        // Valid update persists grid columns, visibility flags, and warehouse toggle
        $updateResp = $this->postJson('/api/pos-settings/update', [
            'enable_pos_click_audio' => 'true',
            'pos_grid_columns' => 4,
            'pos_show_product_image' => true,
            'pos_show_product_name' => true,
            'pos_show_product_price' => true,
            'pos_show_stock_badge' => false,
            'pos_show_sku' => true,
            'pos_show_brand' => false,
            'pos_show_category_filter' => true,
            'pos_show_brand_filter' => false,
            'pos_warehouses' => [
                ['id' => $this->warehouseA1->id, 'pos_enabled' => false],
                ['id' => $this->warehouseA2->id, 'pos_enabled' => true],
            ],
        ]);
        $updateResp->assertStatus(200);

        $this->assertFalse((bool) $this->warehouseA1->fresh()->pos_enabled);
        $this->assertTrue((bool) $this->warehouseA2->fresh()->pos_enabled);

        $settingsResp = $this->getJson('/api/settings');
        $settingsResp->assertStatus(200);
        $sAttrs = $settingsResp->json('data.attributes');
        $this->assertSame('4', $sAttrs['pos_grid_columns']);
        $this->assertSame('false', $sAttrs['pos_show_stock_badge']);
        $this->assertSame('true', $sAttrs['pos_show_sku']);
        $this->assertSame('false', $sAttrs['pos_show_brand_filter']);
    }

    public function test_pos_sales_and_holds_enforce_warehouse_pos_enabled_without_breaking_non_pos_or_history(): void
    {
        $this->actingAsTenant($this->adminA);

        $pmId = DB::table('payment_methods')
            ->where('tenant_id', $this->tenantA)
            ->where('status', 1)
            ->value('id');

        if (! $pmId) {
            $pmId = DB::table('payment_methods')->insertGetId([
                'tenant_id' => $this->tenantA,
                'name' => 'Cash',
                'status' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // 1. POS sale against disabled warehouse fails (422) and leaves stock untouched
        $disabledSalePayload = [
            'is_pos' => true,
            'date' => now()->toDateString(),
            'customer_id' => $this->customerA->id,
            'warehouse_id' => $this->warehouseA2->id,
            'tax_rate' => 0,
            'tax_amount' => 0,
            'discount' => 0,
            'shipping' => 0,
            'grand_total' => 25,
            'received_amount' => 25,
            'paid_amount' => 25,
            'payment_type' => $pmId,
            'payment_status' => Sale::PAID,
            'status' => Sale::COMPLETED,
            'payment_details' => [['payment_type' => ['value' => $pmId], 'amount' => 25]],
            'sale_items' => [[
                'product_id' => $this->productA->id,
                'product_price' => 25,
                'net_unit_price' => 25,
                'tax_type' => 1,
                'tax_value' => 0,
                'tax_amount' => 0,
                'discount_type' => 1,
                'discount_value' => 0,
                'discount_amount' => 0,
                'sale_unit' => $this->productA->sale_unit,
                'quantity' => 1,
                'sub_total' => 25,
            ]],
        ];

        $this->postJson('/api/sales', $disabledSalePayload)->assertStatus(422);
        $this->assertSame(
            50.0,
            (float) ManageStock::withoutGlobalScopes()
                ->where('warehouse_id', $this->warehouseA2->id)
                ->where('product_id', $this->productA->id)
                ->value('quantity')
        );

        // 2. Repository-level guard rejects disabled warehouse even if FormRequest bypassed
        $this->expectExceptionForDisabledRepoSale($disabledSalePayload);

        // 3. POS sale against enabled warehouse succeeds
        $enabledSalePayload = $disabledSalePayload;
        $enabledSalePayload['warehouse_id'] = $this->warehouseA1->id;
        $okSale = $this->postJson('/api/sales', $enabledSalePayload);
        $this->assertSame(201, $okSale->status(), $okSale->getContent());
        $saleId = $okSale->json('data.id');

        // 4. Disable warehouseA1 AFTER sale -> historical sale read still succeeds
        $this->warehouseA1->pos_enabled = false;
        $this->warehouseA1->save();

        $this->getJson('/api/sales')->assertStatus(200);
        $this->getJson("/api/sales/{$saleId}")->assertStatus(200);

        // 5. Non-POS sale against disabled warehouse still succeeds (non-POS workflows preserved)
        $nonPosPayload = $disabledSalePayload;
        unset($nonPosPayload['is_pos'], $nonPosPayload['payment_details']);
        $nonPosPayload['payment_status'] = Sale::UNPAID;
        $nonPosPayload['paid_amount'] = 0;
        $nonPosPayload['received_amount'] = 0;
        $nonPosResp = $this->postJson('/api/sales', $nonPosPayload);
        $this->assertSame(201, $nonPosResp->status(), $nonPosResp->getContent());

        // 6. Re-enable warehouseA1 -> POS hold & POS sale work
        $this->warehouseA1->pos_enabled = true;
        $this->warehouseA1->save();

        $holdPayload = [
            'reference_code' => 'HOLD-TEST-1',
            'date' => now()->toDateString(),
            'customer_id' => $this->customerA->id,
            'warehouse_id' => $this->warehouseA2->id, // disabled!
            'tax_rate' => 0,
            'tax_amount' => 0,
            'discount' => 0,
            'shipping' => 0,
            'grand_total' => 25,
            'hold_items' => [[
                'product_id' => $this->productA->id,
                'product_price' => 25,
                'net_unit_price' => 25,
                'tax_type' => 1,
                'tax_value' => 0,
                'tax_amount' => 0,
                'discount_type' => 1,
                'discount_value' => 0,
                'discount_amount' => 0,
                'sale_unit' => $this->productA->sale_unit,
                'quantity' => 1,
                'sub_total' => 25,
            ]],
        ];

        // Hold creation on disabled warehouse rejected
        $this->postJson('/api/holds', $holdPayload)->assertStatus(422);

        // Hold creation on enabled warehouse succeeds
        $holdPayload['warehouse_id'] = $this->warehouseA1->id;
        $holdResp = $this->postJson('/api/holds', $holdPayload);
        $this->assertSame(201, $holdResp->status(), $holdResp->getContent());
        $holdId = $holdResp->json('data.id');

        // Updating hold to disabled warehouse rejected
        $holdPayload['warehouse_id'] = $this->warehouseA2->id;
        $this->putJson("/api/holds/{$holdId}", $holdPayload)->assertStatus(422);
    }

    private function expectExceptionForDisabledRepoSale(array $payload): void
    {
        $repo = app(SaleRepository::class);
        try {
            $repo->storeSale($payload);
            $this->fail('Expected UnprocessableEntityHttpException when storing POS sale in disabled warehouse.');
        } catch (UnprocessableEntityHttpException $e) {
            $this->assertStringContainsString('disabled for POS', $e->getMessage());
        }
    }
}
