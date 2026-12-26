<?php

namespace Tests\Feature;

use App\Models\Currency;
use App\Models\MainProduct;
use App\Models\ManageStock;
use App\Models\Product;
use App\Models\Role;
use App\Models\Setting;
use App\Models\Store;
use App\Models\Subscription;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class WarehouseInventoryValuationTest extends TestCase
{
    private User $hishnaAdmin;
    private User $cashierUser;
    private User $otherTenantAdmin;
    private Warehouse $homeWarehouse;
    private Warehouse $restaurantWarehouse;
    private Warehouse $emptyWarehouse;
    private Warehouse $otherTenantWarehouse;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createMinimalSchema();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $bdt = Currency::create([
            'name' => 'Bangladeshi Taka',
            'code' => 'BDT',
            'symbol' => '৳',
        ]);

        $hishnaTenantId = 'hishna-test-' . Str::lower(Str::random(6));
        $otherTenantId = 'other-test-' . Str::lower(Str::random(6));

        Store::create(['name' => 'Hishna Agro Food', 'tenant_id' => $hishnaTenantId, 'status' => 1]);
        Store::create(['name' => 'Other Store', 'tenant_id' => $otherTenantId, 'status' => 1]);

        Setting::create(['key' => 'currency', 'value' => (string) $bdt->id, 'tenant_id' => $hishnaTenantId]);

        $adminRole = \Spatie\Permission\Models\Role::findOrCreate(Role::ADMIN, 'web');
        $permReports = \Spatie\Permission\Models\Permission::findOrCreate('manage_reports', 'web');
        $permPos = \Spatie\Permission\Models\Permission::findOrCreate('manage_pos_screen', 'web');
        $adminRole->givePermissionTo([$permReports, $permPos]);

        $cashierRole = \Spatie\Permission\Models\Role::findOrCreate('cashier', 'web');
        $cashierRole->givePermissionTo($permPos);

        $this->hishnaAdmin = User::create([
            'first_name' => 'Hishna',
            'last_name' => 'Admin',
            'email' => 'hishna.admin@test.local',
            'password' => Hash::make('Secret123!'),
            'status' => 1,
            'email_verified_at' => now(),
            'tenant_id' => $hishnaTenantId,
        ]);
        $this->hishnaAdmin->assignRole($adminRole);

        $this->cashierUser = User::create([
            'first_name' => 'Pos',
            'last_name' => 'Cashier',
            'email' => 'cashier@test.local',
            'password' => Hash::make('Secret123!'),
            'status' => 1,
            'email_verified_at' => now(),
            'tenant_id' => $hishnaTenantId,
        ]);
        $this->cashierUser->assignRole($cashierRole);

        $this->otherTenantAdmin = User::create([
            'first_name' => 'Other',
            'last_name' => 'Admin',
            'email' => 'other.admin@test.local',
            'password' => Hash::make('Secret123!'),
            'status' => 1,
            'email_verified_at' => now(),
            'tenant_id' => $otherTenantId,
        ]);
        $this->otherTenantAdmin->assignRole($adminRole);

        \DB::table('plans')->insert([
            'id' => 1,
            'name' => 'Pro Plan',
            'price' => 0,
            'frequency' => 1,
            'is_default' => 1,
            'reports' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        \DB::table('plan_features')->insert([
            'plan_id' => 1,
            'reports' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ([$this->hishnaAdmin, $this->cashierUser, $this->otherTenantAdmin] as $user) {
            Subscription::create([
                'user_id' => $user->id,
                'plan_id' => 1,
                'plan_amount' => 0,
                'payable_amount' => 0,
                'plan_frequency' => 1,
                'start_date' => now()->subDay(),
                'end_date' => now()->addMonth(),
                'status' => Subscription::ACTIVE,
                'tenant_id' => $user->tenant_id,
            ]);
        }

        $this->homeWarehouse = Warehouse::create(['name' => 'Home', 'tenant_id' => $hishnaTenantId, 'pos_enabled' => 1]);
        $this->restaurantWarehouse = Warehouse::create(['name' => 'Restaurant', 'tenant_id' => $hishnaTenantId, 'pos_enabled' => 1]);
        $this->emptyWarehouse = Warehouse::create(['name' => 'Cold Storage', 'tenant_id' => $hishnaTenantId, 'pos_enabled' => 1]);
        $this->otherTenantWarehouse = Warehouse::create(['name' => 'Foreign Warehouse', 'tenant_id' => $otherTenantId, 'pos_enabled' => 1]);

        // 1. Single product: cost=120, retail=200, showroom=180, wholesale=160
        $singleMain = MainProduct::create(['name' => 'Mustard Oil 1L', 'code' => 'MO-1L', 'product_type' => MainProduct::SINGLE_PRODUCT, 'tenant_id' => $hishnaTenantId]);
        $singleProduct = Product::create([
            'name' => 'Mustard Oil 1L',
            'code' => 'MO-1L',
            'product_code' => 'MO-1L',
            'main_product_id' => $singleMain->id,
            'product_cost' => 120.00,
            'product_price' => 200.00,
            'showroom_price' => 180.00,
            'wholesale_price' => 160.00,
            'tenant_id' => $hishnaTenantId,
        ]);

        // Home: 10 * 120 = 1,200 | Restaurant: 5 * 120 = 600
        ManageStock::create(['warehouse_id' => $this->homeWarehouse->id, 'product_id' => $singleProduct->id, 'quantity' => 10, 'tenant_id' => $hishnaTenantId]);
        ManageStock::create(['warehouse_id' => $this->restaurantWarehouse->id, 'product_id' => $singleProduct->id, 'quantity' => 5, 'tenant_id' => $hishnaTenantId]);

        // 2. Variable product (Turmeric Powder): 100g cost=45, 500g cost=210
        $varMain = MainProduct::create(['name' => 'Turmeric Powder', 'code' => 'TP', 'product_type' => MainProduct::VARIATION_PRODUCT, 'tenant_id' => $hishnaTenantId]);
        $var100 = Product::create([
            'name' => 'Turmeric Powder - 100g',
            'code' => 'TP-100',
            'product_code' => 'TP-100',
            'main_product_id' => $varMain->id,
            'product_cost' => 45.00,
            'product_price' => 70.00,
            'tenant_id' => $hishnaTenantId,
        ]);
        $var500 = Product::create([
            'name' => 'Turmeric Powder - 500g',
            'code' => 'TP-500',
            'product_code' => 'TP-500',
            'main_product_id' => $varMain->id,
            'product_cost' => 210.00,
            'product_price' => 320.00,
            'tenant_id' => $hishnaTenantId,
        ]);

        // Home: 20 * 45 = 900 | Restaurant: 8 * 210 = 1,680
        ManageStock::create(['warehouse_id' => $this->homeWarehouse->id, 'product_id' => $var100->id, 'quantity' => 20, 'tenant_id' => $hishnaTenantId]);
        ManageStock::create(['warehouse_id' => $this->restaurantWarehouse->id, 'product_id' => $var500->id, 'quantity' => 8, 'tenant_id' => $hishnaTenantId]);

        // 3. Product with NULL cost in Home (qty=4) -> missing_cost_count = 1
        $nullCostMain = MainProduct::create(['name' => 'New Spice', 'code' => 'NS-1', 'product_type' => MainProduct::SINGLE_PRODUCT, 'tenant_id' => $hishnaTenantId]);
        $nullCostProduct = Product::create([
            'name' => 'New Spice',
            'code' => 'NS-1',
            'product_code' => 'NS-1',
            'main_product_id' => $nullCostMain->id,
            'product_cost' => null,
            'product_price' => 150.00,
            'tenant_id' => $hishnaTenantId,
        ]);
        ManageStock::create(['warehouse_id' => $this->homeWarehouse->id, 'product_id' => $nullCostProduct->id, 'quantity' => 4, 'tenant_id' => $hishnaTenantId]);

        // 4. Other tenant stock (must NEVER appear for Hishna)
        $otherMain = MainProduct::create(['name' => 'Other Item', 'code' => 'OT-1', 'product_type' => MainProduct::SINGLE_PRODUCT, 'tenant_id' => $otherTenantId]);
        $otherProduct = Product::create([
            'name' => 'Other Item',
            'code' => 'OT-1',
            'product_code' => 'OT-1',
            'main_product_id' => $otherMain->id,
            'product_cost' => 9999.00,
            'product_price' => 12000.00,
            'tenant_id' => $otherTenantId,
        ]);
        ManageStock::create(['warehouse_id' => $this->otherTenantWarehouse->id, 'product_id' => $otherProduct->id, 'quantity' => 10, 'tenant_id' => $otherTenantId]);
    }

    public function test_warehouse_inventory_valuation_calculates_independent_and_total_cost_accurately(): void
    {
        $response = $this->actingAs($this->hishnaAdmin, 'sanctum')
            ->getJson('/api/warehouse-inventory-valuation');

        $response->assertOk();
        $data = $response->json('data');

        $this->assertSame('৳', $data['currency_symbol']);
        $this->assertSame(3, $data['warehouse_count']);
        // Home: 1200 + 900 = 2100.00
        // Restaurant: 600 + 1680 = 2280.00
        // Cold Storage: 0.00
        // Total = 4380.00
        $this->assertEquals(4380.00, $data['all_warehouses_total_cost']);
        $this->assertSame(1, $data['missing_cost_count']);
        $this->assertSame(4, $data['all_warehouses_sku_count']);

        $byName = collect($data['warehouses'])->keyBy('warehouse_name');
        $this->assertArrayNotHasKey('Foreign Warehouse', $byName->toArray());

        $this->assertEquals(2100.00, $byName['Home']['total_cost_value']);
        $this->assertSame(1, $byName['Home']['missing_cost_count']);
        $this->assertEquals(2280.00, $byName['Restaurant']['total_cost_value']);
        $this->assertSame(0, $byName['Restaurant']['missing_cost_count']);
        $this->assertEquals(0.00, $byName['Cold Storage']['total_cost_value']);
        $this->assertSame(0, $byName['Cold Storage']['missing_cost_count']);
    }

    public function test_cross_tenant_warehouse_and_unauthorized_cost_user_are_blocked(): void
    {
        // Cross-tenant warehouse request -> 403
        $crossTenantResponse = $this->actingAs($this->hishnaAdmin, 'sanctum')
            ->getJson('/api/warehouse-inventory-valuation?warehouse_id=' . $this->otherTenantWarehouse->id);

        $crossTenantResponse->assertStatus(403);

        // Cashier without cost-viewing permission -> 403
        $cashierResponse = $this->actingAs($this->cashierUser, 'sanctum')
            ->getJson('/api/warehouse-inventory-valuation');

        $cashierResponse->assertStatus(403);
    }

    private function createMinimalSchema(): void
    {
        Schema::dropAllTables();

        Schema::create('tenants', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->json('data')->nullable();
            $table->timestamps();
        });

        Schema::create('stores', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('tenant_id')->nullable();
            $table->tinyInteger('status')->default(1);
            $table->timestamps();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('email')->unique();
            $table->string('phone')->nullable();
            $table->string('password');
            $table->tinyInteger('status')->default(1);
            $table->timestamp('email_verified_at')->nullable();
            $table->string('language')->default('en');
            $table->string('tenant_id')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->double('price')->default(0);
            $table->integer('frequency')->default(1);
            $table->tinyInteger('is_default')->default(0);
            $table->tinyInteger('reports')->default(1);
            $table->json('features')->nullable();
            $table->timestamps();
        });

        Schema::create('plan_features', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('plan_id');
            $table->tinyInteger('reports')->default(1);
            $table->timestamps();
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('plan_id')->default(1);
            $table->double('plan_amount')->default(0);
            $table->double('payable_amount')->default(0);
            $table->integer('plan_frequency')->default(1);
            $table->timestamp('start_date')->nullable();
            $table->timestamp('end_date')->nullable();
            $table->tinyInteger('status')->default(1);
            $table->string('tenant_id')->nullable();
            $table->timestamps();
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key');
            $table->text('value')->nullable();
            $table->string('tenant_id')->nullable();
            $table->timestamps();
        });

        Schema::create('sadmin_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::create('currencies', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('code')->nullable();
            $table->string('symbol')->nullable();
            $table->timestamps();
        });

        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->string('phone')->nullable();
            $table->string('country')->nullable();
            $table->string('city')->nullable();
            $table->tinyInteger('pos_enabled')->default(1);
            $table->timestamps();
        });

        Schema::create('main_products', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->string('code')->nullable();
            $table->tinyInteger('product_type')->default(1);
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('main_product_id')->nullable();
            $table->string('name');
            $table->string('code')->nullable();
            $table->string('product_code')->nullable();
            $table->double('product_cost')->nullable();
            $table->double('product_price')->nullable();
            $table->double('showroom_price')->nullable();
            $table->double('wholesale_price')->nullable();
            $table->timestamps();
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

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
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

        Schema::create('model_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->primary(['permission_id', 'model_id', 'model_type']);
        });

        Schema::create('model_has_roles', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->primary(['role_id', 'model_id', 'model_type']);
        });

        Schema::create('role_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
            $table->primary(['permission_id', 'role_id']);
        });
    }
}
