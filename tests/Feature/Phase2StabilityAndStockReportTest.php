<?php

namespace Tests\Feature;

use App\Http\Middleware\ConditionalStatefulFrontendRequests;
use App\Models\Brand;
use App\Models\MainProduct;
use App\Models\ManageStock;
use App\Models\MultiTenant;
use App\Models\Permission;
use App\Models\Plan;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Role;
use App\Models\Subscription;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Phase 2 Production Stability — Stock Report & Stateless Bearer Middleware Tests
 *
 * Uses SQLite in-memory database (never touches MySQL dev/production databases).
 */
class Phase2StabilityAndStockReportTest extends TestCase
{
    protected User $userA;
    protected User $userB;
    protected string $tenantAId;
    protected string $tenantBId;
    protected Warehouse $whA1;
    protected Warehouse $whA2;
    protected Warehouse $whB1;
    protected string $tokenA;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createSchemaTables();
        $this->seedFixtures();
    }

    protected function createSchemaTables(): void
    {
        $tables = [
            'roles' => function ($t) {
                $t->id();
                $t->string('name');
                $t->string('guard_name')->default('web');
                $t->string('display_name')->nullable();
                $t->string('tenant_id')->nullable();
                $t->timestamps();
            },
            'permissions' => function ($t) {
                $t->id();
                $t->string('name');
                $t->string('guard_name')->default('web');
                $t->string('display_name')->nullable();
                $t->timestamps();
            },
            'role_has_permissions' => function ($t) {
                $t->unsignedBigInteger('permission_id');
                $t->unsignedBigInteger('role_id');
            },
            'model_has_roles' => function ($t) {
                $t->unsignedBigInteger('role_id');
                $t->string('model_type');
                $t->unsignedBigInteger('model_id');
            },
            'model_has_permissions' => function ($t) {
                $t->unsignedBigInteger('permission_id');
                $t->string('model_type');
                $t->unsignedBigInteger('model_id');
            },
            'tenants' => function ($t) {
                $t->string('id')->primary();
                $t->unsignedBigInteger('store_id')->nullable();
                $t->text('data')->nullable();
                $t->timestamps();
            },
            'stores' => function ($t) {
                $t->id();
                $t->string('tenant_id')->nullable();
                $t->unsignedBigInteger('user_id')->nullable();
                $t->string('name');
                $t->boolean('status')->default(1);
                $t->timestamps();
            },
            'users' => function ($t) {
                $t->id();
                $t->string('first_name')->nullable();
                $t->string('last_name')->nullable();
                $t->string('email')->unique();
                $t->string('phone')->nullable();
                $t->timestamp('email_verified_at')->nullable();
                $t->string('password');
                $t->boolean('status')->default(1);
                $t->string('language')->default('en');
                $t->string('tenant_id')->nullable();
                $t->rememberToken();
                $t->timestamps();
            },
            'personal_access_tokens' => function ($t) {
                $t->id();
                $t->morphs('tokenable');
                $t->string('name');
                $t->string('token', 64)->unique();
                $t->text('abilities')->nullable();
                $t->timestamp('last_used_at')->nullable();
                $t->timestamp('expires_at')->nullable();
                $t->timestamps();
            },
            'currencies' => function ($t) {
                $t->id();
                $t->string('name');
                $t->string('code');
                $t->string('symbol');
                $t->timestamps();
            },
            'plans' => function ($t) {
                $t->id();
                $t->string('name');
                $t->decimal('price', 10, 2)->default(0);
                $t->integer('frequency')->default(1);
                $t->integer('trial_days')->default(0);
                $t->unsignedBigInteger('currency_id')->default(1);
                $t->boolean('assign_while_register')->default(0);
                $t->boolean('is_active')->default(1);
                $t->timestamps();
            },
            'plan_features' => function ($t) {
                $t->id();
                $t->unsignedBigInteger('plan_id');
                $t->boolean('pos_management')->default(1);
                $t->boolean('reports')->default(1);
                $t->timestamps();
            },
            'subscriptions' => function ($t) {
                $t->id();
                $t->string('tenant_id')->nullable();
                $t->unsignedBigInteger('user_id');
                $t->unsignedBigInteger('plan_id');
                $t->integer('status')->default(1);
                $t->dateTime('start_date')->nullable();
                $t->dateTime('end_date')->nullable();
                $t->dateTime('trial_ends_at')->nullable();
                $t->decimal('plan_amount', 10, 2)->default(0);
                $t->decimal('payable_amount', 10, 2)->default(0);
                $t->integer('payment_type')->default(1);
                $t->text('data')->nullable();
                $t->timestamps();
            },
            'warehouses' => function ($t) {
                $t->id();
                $t->string('tenant_id');
                $t->string('name');
                $t->string('phone')->nullable();
                $t->string('country')->nullable();
                $t->string('city')->nullable();
                $t->string('email')->nullable();
                $t->string('zip_code')->nullable();
                $t->timestamps();
            },
            'product_categories' => function ($t) {
                $t->id();
                $t->string('tenant_id');
                $t->string('name');
                $t->timestamps();
            },
            'brands' => function ($t) {
                $t->id();
                $t->string('tenant_id');
                $t->string('name');
                $t->text('description')->nullable();
                $t->timestamps();
            },
            'base_units' => function ($t) {
                $t->id();
                $t->string('tenant_id');
                $t->string('name');
                $t->boolean('is_default')->default(0);
                $t->timestamps();
            },
            'units' => function ($t) {
                $t->id();
                $t->string('tenant_id');
                $t->string('name');
                $t->string('short_name')->nullable();
                $t->string('base_unit')->nullable();
                $t->timestamps();
            },
            'main_products' => function ($t) {
                $t->id();
                $t->string('tenant_id');
                $t->string('name');
                $t->string('code')->nullable();
                $t->integer('product_unit')->nullable();
                $t->integer('product_type')->default(1);
                $t->timestamps();
            },
            'products' => function ($t) {
                $t->id();
                $t->string('tenant_id');
                $t->unsignedBigInteger('main_product_id');
                $t->string('name');
                $t->string('code');
                $t->string('product_code')->nullable();
                $t->unsignedBigInteger('product_category_id')->nullable();
                $t->unsignedBigInteger('brand_id')->nullable();
                $t->decimal('product_cost', 10, 2)->default(0);
                $t->decimal('product_price', 10, 2)->default(0);
                $t->unsignedBigInteger('product_unit')->nullable();
                $t->unsignedBigInteger('sale_unit')->nullable();
                $t->unsignedBigInteger('purchase_unit')->nullable();
                $t->decimal('stock_alert', 10, 2)->default(5);
                $t->integer('quantity_limit')->nullable();
                $t->decimal('order_tax', 10, 2)->default(0);
                $t->integer('tax_type')->default(1);
                $t->text('notes')->nullable();
                $t->string('barcode_symbol')->nullable();
                $t->date('expiry_date')->nullable();
                $t->timestamps();
            },
            'manage_stocks' => function ($t) {
                $t->id();
                $t->string('tenant_id');
                $t->unsignedBigInteger('warehouse_id');
                $t->unsignedBigInteger('product_id');
                $t->decimal('quantity', 10, 2)->default(0);
                $t->decimal('alert', 10, 2)->default(0);
                $t->timestamps();
            },
            'media' => function ($t) {
                $t->id();
                $t->morphs('model');
                $t->uuid('uuid')->nullable();
                $t->string('collection_name');
                $t->string('name');
                $t->string('file_name');
                $t->string('mime_type')->nullable();
                $t->string('disk')->default('public');
                $t->string('conversions_disk')->nullable();
                $t->unsignedBigInteger('size')->default(0);
                $t->text('manipulations')->nullable();
                $t->text('custom_properties')->nullable();
                $t->text('generated_conversions')->nullable();
                $t->text('responsive_images')->nullable();
                $t->unsignedInteger('order_column')->nullable();
                $t->timestamps();
            },
            'settings' => function ($t) {
                $t->id();
                $t->string('tenant_id')->nullable();
                $t->string('key');
                $t->text('value')->nullable();
                $t->timestamps();
            },
            'sadmin_settings' => function ($t) {
                $t->id();
                $t->string('key');
                $t->text('value')->nullable();
                $t->timestamps();
            },
        ];

        foreach ($tables as $name => $definition) {
            if (! Schema::hasTable($name)) {
                Schema::create($name, $definition);
            }
        }
    }

    protected function seedFixtures(): void
    {
        $role = Role::create(['name' => Role::ADMIN, 'guard_name' => 'web']);
        $perm = \Spatie\Permission\Models\Permission::findOrCreate('manage_reports', 'web');
        $role->givePermissionTo($perm);

        $currency = \DB::table('currencies')->insertGetId(['name' => 'BDT', 'code' => 'BDT', 'symbol' => '৳']);
        $plan = Plan::create([
            'name' => 'Pro',
            'price' => 100,
            'frequency' => 1,
            'trial_days' => 14,
            'currency_id' => $currency,
            'is_active' => 1,
        ]);
        \DB::table('plan_features')->insert([
            'plan_id' => $plan->id,
            'pos_management' => 1,
            'reports' => 1,
        ]);

        $tenantA = MultiTenant::create(['id' => 'tenant-a']);
        $tenantB = MultiTenant::create(['id' => 'tenant-b']);
        $this->tenantAId = $tenantA->id;
        $this->tenantBId = $tenantB->id;

        $this->userA = User::withoutGlobalScopes()->create([
            'first_name' => 'TenantA',
            'last_name' => 'Admin',
            'email' => 'tenanta@example.com',
            'password' => Hash::make('Secret@123'),
            'email_verified_at' => now(),
            'status' => 1,
            'tenant_id' => $this->tenantAId,
        ]);
        $this->userA->assignRole($role);
        \DB::table('stores')->insert(['tenant_id' => $this->tenantAId, 'user_id' => $this->userA->id, 'name' => 'Store A', 'status' => 1]);

        $this->userB = User::withoutGlobalScopes()->create([
            'first_name' => 'TenantB',
            'last_name' => 'Admin',
            'email' => 'tenantb@example.com',
            'password' => Hash::make('Secret@123'),
            'email_verified_at' => now(),
            'status' => 1,
            'tenant_id' => $this->tenantBId,
        ]);
        $this->userB->assignRole($role);
        \DB::table('stores')->insert(['tenant_id' => $this->tenantBId, 'user_id' => $this->userB->id, 'name' => 'Store B', 'status' => 1]);

        Subscription::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantAId,
            'user_id' => $this->userA->id,
            'plan_id' => $plan->id,
            'status' => Subscription::ACTIVE,
            'start_date' => now()->subDay(),
            'end_date' => now()->addMonth(),
            'payment_type' => Subscription::TYPE_FREE,
        ]);

        $this->whA1 = Warehouse::withoutGlobalScopes()->create(['tenant_id' => $this->tenantAId, 'name' => 'Dhaka Main']);
        $this->whA2 = Warehouse::withoutGlobalScopes()->create(['tenant_id' => $this->tenantAId, 'name' => 'Chattogram Branch']);
        $this->whB1 = Warehouse::withoutGlobalScopes()->create(['tenant_id' => $this->tenantBId, 'name' => 'TenantB Warehouse']);

        $catA = ProductCategory::withoutGlobalScopes()->create(['tenant_id' => $this->tenantAId, 'name' => 'Beverages']);
        $brandA = Brand::withoutGlobalScopes()->create(['tenant_id' => $this->tenantAId, 'name' => 'Acme']);
        $unitA = Unit::withoutGlobalScopes()->create(['tenant_id' => $this->tenantAId, 'name' => 'Piece', 'short_name' => 'pc']);

        $mpA = MainProduct::withoutGlobalScopes()->create(['tenant_id' => $this->tenantAId, 'name' => 'Coffee', 'code' => 'COF', 'product_unit' => $unitA->id]);
        $mpB = MainProduct::withoutGlobalScopes()->create(['tenant_id' => $this->tenantBId, 'name' => 'Secret Item', 'code' => 'SEC', 'product_unit' => $unitA->id]);

        $p1 = Product::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantAId,
            'main_product_id' => $mpA->id,
            'name' => 'Espresso Blend',
            'code' => 'ESP-001',
            'product_category_id' => $catA->id,
            'brand_id' => $brandA->id,
            'product_cost' => 100,
            'product_price' => 180,
            'product_unit' => $unitA->id,
        ]);
        $p2 = Product::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantAId,
            'main_product_id' => $mpA->id,
            'name' => 'Uncategorized Mug',
            'code' => 'MUG-002',
            'product_category_id' => null,
            'brand_id' => $brandA->id,
            'product_cost' => 50,
            'product_price' => 90,
            'product_unit' => $unitA->id,
        ]);
        $p3 = Product::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantAId,
            'main_product_id' => $mpA->id,
            'name' => 'Green Tea',
            'code' => 'TEA-003',
            'product_category_id' => $catA->id,
            'brand_id' => $brandA->id,
            'product_cost' => 40,
            'product_price' => 75,
            'product_unit' => $unitA->id,
        ]);
        $pB = Product::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantBId,
            'main_product_id' => $mpB->id,
            'name' => 'TenantB Espresso',
            'code' => 'TB-999',
            'product_cost' => 10,
            'product_price' => 20,
            'product_unit' => $unitA->id,
        ]);

        ManageStock::withoutGlobalScopes()->create(['tenant_id' => $this->tenantAId, 'warehouse_id' => $this->whA1->id, 'product_id' => $p1->id, 'quantity' => 25, 'alert' => 0]);
        ManageStock::withoutGlobalScopes()->create(['tenant_id' => $this->tenantAId, 'warehouse_id' => $this->whA1->id, 'product_id' => $p2->id, 'quantity' => 12, 'alert' => 0]);
        ManageStock::withoutGlobalScopes()->create(['tenant_id' => $this->tenantAId, 'warehouse_id' => $this->whA2->id, 'product_id' => $p3->id, 'quantity' => 40, 'alert' => 0]);
        ManageStock::withoutGlobalScopes()->create(['tenant_id' => $this->tenantBId, 'warehouse_id' => $this->whB1->id, 'product_id' => $pB->id, 'quantity' => 99, 'alert' => 0]);

        $this->tokenA = $this->userA->createToken('test-token')->plainTextToken;
    }

    public function test_stock_report_returns_paginated_warehouse_results_without_argument_count_error(): void
    {
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->tokenA,
            'Accept' => 'application/json',
        ])->getJson('/api/stock-report?warehouse_id=' . $this->whA1->id . '&page[size]=1&page[number]=1');

        $response->assertStatus(200)
            ->assertJsonPath('meta.total', 2)
            ->assertJsonCount(1, 'data');

        $page2 = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->tokenA,
            'Accept' => 'application/json',
        ])->getJson('/api/stock-report?warehouse_id=' . $this->whA1->id . '&page[size]=1&page[number]=2');

        $page2->assertStatus(200)
            ->assertJsonPath('meta.total', 2)
            ->assertJsonCount(1, 'data');
    }

    public function test_stock_report_handles_omitted_or_null_warehouse_and_search_safely(): void
    {
        // Omitted warehouse_id returns all tenant A stock rows (3 rows across 2 warehouses, never Tenant B)
        $allTenantA = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->tokenA,
            'Accept' => 'application/json',
        ])->getJson('/api/stock-report?warehouse_id=null&page[size]=10');

        $allTenantA->assertStatus(200)
            ->assertJsonPath('meta.total', 3)
            ->assertJsonCount(3, 'data');

        // Search matches uncategorized product by code without throwing null category error
        $uncatSearch = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->tokenA,
            'Accept' => 'application/json',
        ])->getJson('/api/stock-report?warehouse_id=' . $this->whA1->id . '&search=MUG-002');

        $uncatSearch->assertStatus(200)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.attributes.product.code', 'MUG-002')
            ->assertJsonPath('data.0.attributes.product_category_name', '');

        // Search matches category name
        $catSearch = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->tokenA,
            'Accept' => 'application/json',
        ])->getJson('/api/stock-report?search=Beverages');

        $catSearch->assertStatus(200)
            ->assertJsonPath('meta.total', 2);
    }

    public function test_stock_report_enforces_tenant_isolation_and_auth(): void
    {
        $unauth = $this->getJson('/api/stock-report');
        $unauth->assertStatus(401);

        // Tenant A requesting Tenant B's warehouse_id must receive 0 rows
        $crossTenant = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->tokenA,
            'Accept' => 'application/json',
        ])->getJson('/api/stock-report?warehouse_id=' . $this->whB1->id);

        $crossTenant->assertStatus(200)
            ->assertJsonPath('meta.total', 0)
            ->assertJsonCount(0, 'data');
    }

    public function test_conditional_stateful_middleware_skips_session_for_bearer_and_blocks_invalid_bearer(): void
    {
        config(['sanctum.stateful' => ['pos.ddgbd.com']]);

        // 1. Valid Bearer + stateful Referer succeeds and does NOT attach a PHP session
        $capturedHasSession = null;
        $middleware = app(ConditionalStatefulFrontendRequests::class);

        $bearerReq = Request::create('/api/stock-report', 'GET', [], [], [], [
            'HTTP_REFERER' => 'https://pos.ddgbd.com/user/dashboard',
            'HTTP_AUTHORIZATION' => 'Bearer ' . $this->tokenA,
            'HTTP_ACCEPT' => 'application/json',
        ]);
        $middleware->handle($bearerReq, function (Request $req) use (&$capturedHasSession) {
            $capturedHasSession = $req->hasSession();
            return response('ok', 200);
        });
        $this->assertFalse($capturedHasSession);

        // 2. Invalid Bearer + stateful Referer cannot fall back to cookie session and gets 401
        $invalidBearer = $this->withHeaders([
            'Referer' => 'https://pos.ddgbd.com/user/dashboard',
            'Authorization' => 'Bearer invalid-token-value',
            'Accept' => 'application/json',
        ])->getJson('/api/stock-report');
        $invalidBearer->assertStatus(401);

        // 3. Non-Bearer request from stateful Referer still engages Sanctum stateful pipeline
        $capturedSanctumAttr = null;
        $cookieReq = Request::create('/api/stock-report', 'GET', [], [], [], [
            'HTTP_REFERER' => 'https://pos.ddgbd.com/user/dashboard',
            'HTTP_ACCEPT' => 'application/json',
        ]);
        $middleware->handle($cookieReq, function (Request $req) use (&$capturedSanctumAttr) {
            $capturedSanctumAttr = $req->attributes->get('sanctum');
            return response('ok', 200);
        });
        $this->assertTrue($capturedSanctumAttr);
    }

    public function test_console_schedule_uses_in_process_callbacks_for_shared_hosting(): void
    {
        $schedule = app(\Illuminate\Console\Scheduling\Schedule::class);
        $events = $schedule->events();

        $this->assertCount(4, $events);
        foreach ($events as $event) {
            $this->assertInstanceOf(\Illuminate\Console\Scheduling\CallbackEvent::class, $event);
            $this->assertNotEmpty($event->description);
        }
    }
}
