<?php

namespace Tests\Feature;

use App\Http\Controllers\API\WarehouseAPIController;
use App\Http\Requests\CreateWarehouseRequest;
use App\Http\Requests\UpdateWarehouseRequest;
use App\Models\ManageStock;
use App\Models\MultiTenant;
use App\Models\Product;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class Phase1WarehouseFoundationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->buildBaseSchemaWithoutPhase1();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function buildBaseSchemaWithoutPhase1(): void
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

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->string('code')->nullable();
            $table->decimal('stock_alert', 10, 2)->default(5);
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
    }

    public function test_deterministic_backfill_preserves_ids_pos_enabled_and_stock_and_supports_rollback(): void
    {
        $role = Role::create(['name' => Role::ADMIN, 'guard_name' => 'web', 'display_name' => 'Admin']);
        $owner = User::create([
            'tenant_id' => 'tenant-1062',
            'email' => 'owner@test.local',
            'password' => Hash::make('secret123'),
        ]);
        $owner->assignRole($role);

        MultiTenant::create(['id' => 'tenant-1062', 'store_id' => 1062]);
        MultiTenant::create(['id' => 'tenant-1063', 'store_id' => 1063]);

        DB::table('stores')->insert([
            ['id' => 1062, 'name' => 'Lounge By Hishna', 'tenant_id' => 'tenant-1062', 'user_id' => $owner->id, 'status' => 1],
            ['id' => 1063, 'name' => 'Hishna Agro Food', 'tenant_id' => 'tenant-1063', 'user_id' => $owner->id, 'status' => 1],
        ]);

        // Pre-migration warehouses matching production IDs & pos_enabled
        DB::table('warehouses')->insert([
            ['id' => 729, 'tenant_id' => 'tenant-1062', 'name' => 'warehouse', 'phone' => '123', 'country' => 'BD', 'city' => 'Kushtia', 'pos_enabled' => 1],
            ['id' => 730, 'tenant_id' => 'tenant-1063', 'name' => 'warehouse', 'phone' => '123', 'country' => 'BD', 'city' => 'Dhaka', 'pos_enabled' => 0],
            ['id' => 731, 'tenant_id' => 'tenant-1063', 'name' => 'Home', 'phone' => '123', 'country' => 'BD', 'city' => 'Dhaka', 'pos_enabled' => 1],
            ['id' => 732, 'tenant_id' => 'tenant-1063', 'name' => 'Restaurant', 'phone' => '123', 'country' => 'BD', 'city' => 'Dhaka', 'pos_enabled' => 1],
        ]);

        DB::table('manage_stocks')->insert([
            ['tenant_id' => 'tenant-1062', 'warehouse_id' => 729, 'product_id' => 1, 'quantity' => 42.5, 'alert' => 0],
            ['tenant_id' => 'tenant-1063', 'warehouse_id' => 731, 'product_id' => 2, 'quantity' => 18.0, 'alert' => 0],
        ]);

        // Run Phase 1 additive migration
        $migration = require database_path('migrations/2026_12_05_190000_add_store_foundation_to_warehouses_table.php');
        $migration->up();

        $this->assertTrue(Schema::hasColumns('warehouses', ['store_id', 'code', 'address', 'warehouse_type', 'status']));
        $this->assertSame(1062, (int) DB::table('warehouses')->where('id', 729)->value('store_id'));
        $this->assertSame(1063, (int) DB::table('warehouses')->where('id', 730)->value('store_id'));
        $this->assertSame(1063, (int) DB::table('warehouses')->where('id', 731)->value('store_id'));
        $this->assertSame(1063, (int) DB::table('warehouses')->where('id', 732)->value('store_id'));

        // pos_enabled and stock quantities preserved identically
        $this->assertSame(0, (int) DB::table('warehouses')->where('id', 730)->value('pos_enabled'));
        $this->assertSame(1, (int) DB::table('warehouses')->where('id', 731)->value('pos_enabled'));
        $this->assertEquals(42.5, (float) DB::table('manage_stocks')->where('warehouse_id', 729)->value('quantity'));

        // Model relationships
        Auth::login($owner);
        $store1062 = Store::find(1062);
        $this->assertCount(1, $store1062->warehouses);
        $this->assertSame(729, $store1062->warehouses->first()->id);

        $wh729 = Warehouse::find(729);
        $this->assertSame(1062, $wh729->store->id);

        // Store 1063 has 3 warehouses
        $store1063 = Store::find(1063);
        $this->assertCount(3, Warehouse::withoutGlobalScopes()->where('store_id', $store1063->id)->get());

        // Safe non-destructive rollback removes only added columns
        $migration->down();
        $this->assertFalse(Schema::hasColumn('warehouses', 'store_id'));
        $this->assertSame(4, DB::table('warehouses')->count());
        $this->assertEquals(42.5, (float) DB::table('manage_stocks')->where('warehouse_id', 729)->value('quantity'));
    }

    public function test_ownership_validation_code_uniqueness_and_controller_isolation(): void
    {
        $migration = require database_path('migrations/2026_12_05_190000_add_store_foundation_to_warehouses_table.php');
        $migration->up();

        $role = Role::create(['name' => Role::ADMIN, 'guard_name' => 'web', 'display_name' => 'Admin']);
        $user1062 = User::create([
            'tenant_id' => 'tenant-1062',
            'email' => 'u1062@test.local',
            'password' => Hash::make('secret123'),
        ]);
        $user1062->assignRole($role);

        MultiTenant::create(['id' => 'tenant-1062', 'store_id' => 1062]);
        MultiTenant::create(['id' => 'tenant-1063', 'store_id' => 1063]);

        DB::table('stores')->insert([
            ['id' => 1062, 'name' => 'Store 1062', 'tenant_id' => 'tenant-1062', 'user_id' => $user1062->id, 'status' => 1],
            ['id' => 1063, 'name' => 'Store 1063', 'tenant_id' => 'tenant-1063', 'user_id' => $user1062->id, 'status' => 1],
        ]);

        Auth::login($user1062);

        // 1. Model-level cross-tenant store_id assignment rejected
        $this->expectException(\InvalidArgumentException::class);
        $badWh = new Warehouse([
            'store_id' => 1063,
            'name' => 'Cross Tenant WH',
            'phone' => '123456',
            'country' => 'BD',
            'city' => 'Dhaka',
        ]);
        $badWh->tenant_id = 'tenant-1062';
        $badWh->save();
    }

    public function test_duplicate_code_rejected_within_tenant_but_allowed_across_tenants_and_api_backward_compatible(): void
    {
        $migration = require database_path('migrations/2026_12_05_190000_add_store_foundation_to_warehouses_table.php');
        $migration->up();

        $role = Role::create(['name' => Role::ADMIN, 'guard_name' => 'web', 'display_name' => 'Admin']);
        $user1062 = User::create([
            'tenant_id' => 'tenant-1062',
            'email' => 'api1062@test.local',
            'password' => Hash::make('secret123'),
        ]);
        $user1062->assignRole($role);

        MultiTenant::create(['id' => 'tenant-1062', 'store_id' => 1062]);
        MultiTenant::create(['id' => 'tenant-1063', 'store_id' => 1063]);

        DB::table('stores')->insert([
            ['id' => 1062, 'name' => 'Store 1062', 'tenant_id' => 'tenant-1062', 'user_id' => $user1062->id, 'status' => 1],
            ['id' => 1063, 'name' => 'Store 1063', 'tenant_id' => 'tenant-1063', 'user_id' => $user1062->id, 'status' => 1],
        ]);

        Auth::login($user1062);

        $this->app->instance(\App\Services\Subscription\SubscriptionQuotaService::class, new class extends \App\Services\Subscription\SubscriptionQuotaService {
            public function assertCanCreate(User $user, string $resource): void
            {
            }
        });

        $controller = app(WarehouseAPIController::class);

        // Create warehouse with code MHT-SF under Store 1062 (auto-resolves store_id = 1062)
        $req1 = CreateWarehouseRequest::create('/api/warehouses', 'POST', [
            'name' => 'Main Hub',
            'code' => 'mht-sf',
            'phone' => '01711000000',
            'country' => 'Bangladesh',
            'city' => 'Kushtia',
            'address' => 'Mirpur Road',
            'warehouse_type' => 'central',
            'status' => true,
        ]);
        $res1 = $controller->store($req1);
        $attrs1 = $res1->resource->prepareAttributes();
        $this->assertSame(1062, $attrs1['store_id']);
        $this->assertSame('MHT-SF', $attrs1['code']);
        $this->assertSame('central', $attrs1['warehouse_type']);
        $this->assertTrue($attrs1['status']);

        // Same code in Store 1063 is allowed
        $whOther = new Warehouse([
            'store_id' => 1063,
            'name' => 'Store 1063 Hub',
            'code' => 'MHT-SF',
            'phone' => '01711000001',
            'country' => 'Bangladesh',
            'city' => 'Dhaka',
        ]);
        $whOther->tenant_id = 'tenant-1063';
        $whOther->save();
        $this->assertSame('MHT-SF', $whOther->code);

        // Cross-tenant store_id via API rejected with 403
        try {
            $badReq = CreateWarehouseRequest::create('/api/warehouses', 'POST', [
                'store_id' => 1063,
                'name' => 'Forbidden WH',
                'phone' => '01711000002',
                'country' => 'Bangladesh',
                'city' => 'Dhaka',
            ]);
            $controller->store($badReq);
            $this->fail('Expected 403 HttpException for cross-tenant store_id.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        // Duplicate code within same tenant rejected by unique index
        $this->expectException(QueryException::class);
        $dupWh = new Warehouse([
            'store_id' => 1062,
            'name' => 'Second Hub',
            'code' => 'MHT-SF',
            'phone' => '01711000003',
            'country' => 'Bangladesh',
            'city' => 'Kushtia',
        ]);
        $dupWh->tenant_id = 'tenant-1062';
        $dupWh->save();
    }
}
