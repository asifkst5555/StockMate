<?php

namespace Tests\Feature;

use App\Http\Controllers\API\WarehouseAPIController;
use App\Http\Requests\CreateWarehouseRequest;
use App\Http\Requests\UpdateWarehouseRequest;
use App\Models\MultiTenant;
use App\Models\Role;
use App\Models\StockMovement;
use App\Models\Store;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class Phase2WarehouseApiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->buildSchema();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function buildSchema(): void
    {
        Schema::dropAllTables();

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('first_name')->default('Test');
            $table->string('last_name')->default('User');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('language')->default('en');
            $table->timestamp('email_verified_at')->nullable();
            $table->tinyInteger('status')->default(1);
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

        Schema::create('tenants', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->unsignedBigInteger('store_id')->nullable();
            $table->json('data')->nullable();
            $table->timestamps();
        });

        Schema::create('stores', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('display_name')->nullable();
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('user_id');
            $table->boolean('status')->default(true);
            $table->timestamps();
        });

        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->string('phone');
            $table->string('country');
            $table->string('city');
            $table->string('email')->nullable();
            $table->string('zip_code')->nullable();
            $table->boolean('pos_enabled')->default(true);
            $table->timestamps();
        });

        $migration = require database_path('migrations/2026_12_05_190000_add_store_foundation_to_warehouses_table.php');
        $migration->up();

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('main_product_id')->nullable();
            $table->string('name');
            $table->string('code')->nullable();
            $table->decimal('product_cost', 15, 2)->default(0);
            $table->decimal('stock_alert', 10, 2)->default(5);
            $table->string('product_unit')->nullable();
            $table->timestamps();
        });

        Schema::create('manage_stocks', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('warehouse_id');
            $table->unsignedBigInteger('product_id');
            $table->decimal('quantity', 15, 2)->default(0);
            $table->boolean('alert')->default(false);
            $table->timestamps();
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('warehouse_id');
            $table->unsignedBigInteger('product_id');
            $table->string('type');
            $table->decimal('quantity_change', 15, 2);
            $table->decimal('quantity_before', 15, 2)->default(0);
            $table->decimal('quantity_after', 15, 2)->default(0);
            $table->decimal('unit_cost', 15, 2)->default(0);
            $table->string('reference_type')->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->text('note')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamps();
        });

        Schema::create('adjustments', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('warehouse_id');
            $table->string('reference_code')->nullable();
            $table->date('date')->nullable();
            $table->integer('total_products')->default(0);
            $table->timestamps();
        });

        Schema::create('transfers', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('from_warehouse_id');
            $table->unsignedBigInteger('to_warehouse_id');
            $table->string('reference_code')->nullable();
            $table->date('date')->nullable();
            $table->integer('status')->default(1);
            $table->decimal('grand_total', 15, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('purchases', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('warehouse_id');
            $table->unsignedBigInteger('supplier_id')->nullable();
            $table->string('reference_code')->nullable();
            $table->date('date')->nullable();
            $table->decimal('grand_total', 15, 2)->default(0);
            $table->integer('status')->default(1);
            $table->timestamps();
        });
    }

    public function test_warehouse_filtering_toggle_status_and_overview_respect_tenant_isolation(): void
    {
        $role = Role::create(['name' => Role::ADMIN, 'guard_name' => 'web', 'display_name' => 'Admin']);
        $user1063 = User::create([
            'tenant_id' => 'tenant-1063',
            'email' => 'u1063@test.local',
            'password' => Hash::make('secret123'),
        ]);
        $user1063->assignRole($role);

        MultiTenant::create(['id' => 'tenant-1062', 'store_id' => 1062]);
        MultiTenant::create(['id' => 'tenant-1063', 'store_id' => 1063]);

        DB::table('stores')->insert([
            ['id' => 1062, 'name' => 'Lounge By Hishna', 'display_name' => 'Lounge By Hishna', 'tenant_id' => 'tenant-1062', 'user_id' => $user1063->id, 'status' => 1],
            ['id' => 1063, 'name' => 'Hishna Agro Food', 'display_name' => 'Hishna Agro Food', 'tenant_id' => 'tenant-1063', 'user_id' => $user1063->id, 'status' => 1],
        ]);

        DB::table('warehouses')->insert([
            ['id' => 729, 'tenant_id' => 'tenant-1062', 'store_id' => 1062, 'name' => 'Lounge WH', 'code' => 'LNG-1', 'warehouse_type' => 'branch', 'status' => 1, 'pos_enabled' => 1, 'phone' => '111', 'country' => 'BD', 'city' => 'Kushtia'],
            ['id' => 731, 'tenant_id' => 'tenant-1063', 'store_id' => 1063, 'name' => 'Home', 'code' => 'HAF-HM', 'warehouse_type' => 'retail', 'status' => 1, 'pos_enabled' => 1, 'phone' => '222', 'country' => 'BD', 'city' => 'Dhaka'],
            ['id' => 732, 'tenant_id' => 'tenant-1063', 'store_id' => 1063, 'name' => 'Restaurant', 'code' => 'HAF-RS', 'warehouse_type' => 'backroom', 'status' => 0, 'pos_enabled' => 0, 'phone' => '333', 'country' => 'BD', 'city' => 'Dhaka'],
        ]);

        DB::table('products')->insert([
            ['id' => 10, 'tenant_id' => 'tenant-1063', 'name' => 'Basmati Rice', 'code' => 'SKU-10', 'product_cost' => 100, 'stock_alert' => 5],
        ]);
        DB::table('manage_stocks')->insert([
            ['tenant_id' => 'tenant-1063', 'warehouse_id' => 731, 'product_id' => 10, 'quantity' => 4, 'alert' => 1],
        ]);
        DB::table('stock_movements')->insert([
            ['tenant_id' => 'tenant-1063', 'warehouse_id' => 731, 'product_id' => 10, 'type' => 'purchase', 'quantity_change' => 4, 'quantity_before' => 0, 'quantity_after' => 4],
        ]);

        Auth::login($user1063);
        $controller = app(WarehouseAPIController::class);

        // 1. Filter by search code 'HAF-HM' returns only Home (never 729 from tenant-1062)
        $indexReq = Request::create('/api/warehouses', 'GET', ['search' => 'HAF-HM']);
        $indexRes = $controller->index($indexReq);
        $items = $indexRes->collection->map(fn ($r) => $r->resource->prepareAttributes())->values()->all();
        $this->assertCount(1, $items);
        $this->assertSame('Home', $items[0]['name']);
        $this->assertSame('Hishna Agro Food', $items[0]['store_name']);

        // 2. Filter by status=0 returns only Restaurant
        $inactiveReq = Request::create('/api/warehouses', 'GET', ['status' => '0']);
        $inactiveRes = $controller->index($inactiveReq);
        $this->assertCount(1, $inactiveRes->collection);

        // 3. Toggle status flips Home (1 -> 0) and back (0 -> 1)
        $toggled = $controller->toggleStatus(731);
        $this->assertFalse($toggled->resource->prepareAttributes()['status']);
        $restored = $controller->toggleStatus(731);
        $this->assertTrue($restored->resource->prepareAttributes()['status']);

        // 4. Warehouse overview returns real DB metrics
        $overviewResp = $controller->warehouseOverview(Request::create('/api/warehouse-overview/731', 'GET'), 731);
        $overviewData = $overviewResp->getData(true)['data'];
        $this->assertSame(1, $overviewData['summary']['total_products']);
        $this->assertEquals(4, $overviewData['summary']['total_stock_quantity']);
        $this->assertSame(1, $overviewData['summary']['low_stock_products']);
        $this->assertCount(1, $overviewData['recent_movements']);

        // 5. Cross-tenant overview for 729 is blocked (ModelNotFoundException via BelongsToTenant)
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        $controller->warehouseOverview(Request::create('/api/warehouse-overview/729', 'GET'), 729);
    }
}
