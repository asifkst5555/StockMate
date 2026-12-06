<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckSubscription;
use App\Models\Customer;
use App\Models\MultiTenant;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalesPayment;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission as SpatiePermission;
use Spatie\Permission\Models\Role as SpatieRole;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class DashboardRecentSalesOptimizationTest extends TestCase
{
    private string $tenantA = 'tenant_dash_a';
    private string $tenantB = 'tenant_dash_b';
    private User $adminA;
    private User $noPermUserA;
    private Customer $customerA;
    private Warehouse $warehouseA;
    private int $paymentMethodId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            CheckSubscription::class,
        ]);

        $this->createMinimalSchema();
        $this->seedFixtures();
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

        Schema::create('sadmin_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('first_name');
            $table->string('last_name')->nullable();
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->boolean('status')->default(1);
            $table->timestamps();
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('display_name')->nullable();
            $table->string('guard_name')->default('web');
            $table->string('tenant_id')->nullable();
            $table->timestamps();
        });

        Schema::create('stores', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->boolean('status')->default(1);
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
            $table->primary(['role_id', 'model_id', 'model_type']);
        });

        Schema::create('model_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->primary(['permission_id', 'model_id', 'model_type']);
        });

        Schema::create('role_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
            $table->primary(['permission_id', 'role_id']);
        });

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->timestamps();
        });

        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->boolean('pos_enabled')->default(true);
            $table->timestamps();
        });

        Schema::create('payment_methods', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->boolean('status')->default(true);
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
            $table->double('discount_value')->default(0);
            $table->integer('discount_type')->default(1);
            $table->double('shipping')->default(0);
            $table->double('grand_total')->default(0);
            $table->double('received_amount')->default(0);
            $table->double('paid_amount')->default(0);
            $table->integer('payment_type')->nullable();
            $table->text('note')->nullable();
            $table->integer('status')->default(1);
            $table->integer('payment_status')->default(1);
            $table->string('reference_code')->nullable();
            $table->boolean('is_return')->default(false);
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamps();
        });

        Schema::create('sale_items', function (Blueprint $table) {
            $table->id();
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
            $table->integer('sale_unit')->nullable();
            $table->double('quantity')->default(1);
            $table->double('sub_total')->default(0);
            $table->timestamps();
        });

        Schema::create('sales_payments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('sale_id');
            $table->string('reference')->nullable();
            $table->date('payment_date')->nullable();
            $table->double('amount')->default(0);
            $table->double('received_amount')->default(0);
            $table->unsignedBigInteger('payment_type')->nullable();
            $table->timestamps();
        });
    }

    private function seedFixtures(): void
    {
        $suffix = Str::lower(Str::random(6));
        $this->tenantA = 'tenant_dash_a_' . $suffix;
        $this->tenantB = 'tenant_dash_b_' . $suffix;

        MultiTenant::create(['id' => $this->tenantA, 'store_id' => 'dash_a_' . $suffix]);
        MultiTenant::create(['id' => $this->tenantB, 'store_id' => 'dash_b_' . $suffix]);

        $perm = SpatiePermission::findOrCreate('manage_dashboard', 'web');
        $role = SpatieRole::findOrCreate(Role::ADMIN, 'web');
        $role->givePermissionTo($perm);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->adminA = User::create([
            'tenant_id' => $this->tenantA,
            'first_name' => 'Dash',
            'last_name' => 'Admin',
            'email' => "dash-admin-{$suffix}@test.local",
            'email_verified_at' => now(),
            'password' => Hash::make('password'),
            'status' => 1,
        ]);
        $this->adminA->assignRole($role);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->noPermUserA = User::create([
            'tenant_id' => $this->tenantA,
            'first_name' => 'Limited',
            'last_name' => 'User',
            'email' => "dash-limited-{$suffix}@test.local",
            'email_verified_at' => now(),
            'password' => Hash::make('password'),
            'status' => 1,
        ]);

        $this->customerA = Customer::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA,
            'name' => 'Customer Alpha',
            'email' => "cust-a-{$suffix}@test.local",
            'phone' => '01700000001',
        ]);

        $this->warehouseA = Warehouse::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantA,
            'name' => 'Main Warehouse A',
            'pos_enabled' => true,
        ]);

        $this->paymentMethodId = DB::table('payment_methods')->insertGetId([
            'tenant_id' => $this->tenantA,
            'name' => 'Cash',
            'status' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Seed 6 sales for Tenant A (latest 5 should be returned: SALE-6 down to SALE-2)
        for ($i = 1; $i <= 6; $i++) {
            $sale = Sale::withoutGlobalScopes()->create([
                'tenant_id' => $this->tenantA,
                'date' => now()->toDateString(),
                'customer_id' => $this->customerA->id,
                'warehouse_id' => $this->warehouseA->id,
                'grand_total' => 100 * $i,
                'received_amount' => $i === 6 ? 0 : 50 * $i,
                'paid_amount' => $i === 6 ? 0 : 50 * $i,
                'payment_type' => $this->paymentMethodId,
                'payment_status' => $i === 6 ? Sale::UNPAID : Sale::PARTIAL_PAID,
                'status' => Sale::COMPLETED,
                'reference_code' => "SALE-A-{$i}",
                'user_id' => $this->adminA->id,
            ]);
            DB::table('sales')->where('id', $sale->id)->update([
                'created_at' => now()->addSeconds($i)->format('Y-m-d H:i:s'),
                'updated_at' => now()->addSeconds($i)->format('Y-m-d H:i:s'),
            ]);

            $sale->saleItems()->save(new SaleItem([
                'product_id' => 1,
                'product_price' => 100 * $i,
                'net_unit_price' => 100 * $i,
                'quantity' => 1,
                'sub_total' => 100 * $i,
            ]));

            if ($i !== 6) {
                SalesPayment::create([
                    'sale_id' => $sale->id,
                    'payment_date' => now()->toDateString(),
                    'amount' => 50 * $i,
                    'received_amount' => 50 * $i,
                    'payment_type' => $this->paymentMethodId,
                ]);
            }
        }

        // Seed 1 sale for Tenant B (must never leak to Tenant A)
        $customerB = Customer::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantB,
            'name' => 'Customer Beta',
        ]);
        $warehouseB = Warehouse::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantB,
            'name' => 'Warehouse B',
            'pos_enabled' => true,
        ]);
        Sale::withoutGlobalScopes()->create([
            'tenant_id' => $this->tenantB,
            'date' => now()->toDateString(),
            'customer_id' => $customerB->id,
            'warehouse_id' => $warehouseB->id,
            'grand_total' => 999,
            'reference_code' => 'SALE-B-SECRET',
            'created_at' => now()->addMinutes(5),
            'updated_at' => now()->addMinutes(5),
        ]);
    }

    public function test_recent_sales_requires_authentication_and_dashboard_permission(): void
    {
        $this->getJson('/api/recent-sales')->assertStatus(401);

        Sanctum::actingAs($this->noPermUserA);
        $this->getJson('/api/recent-sales')->assertStatus(403);
    }

    public function test_recent_sales_returns_latest_five_for_tenant_without_n_plus_one_queries(): void
    {
        $this->actingAs($this->adminA);
        Sanctum::actingAs($this->adminA, ['*']);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $response = $this->getJson('/api/recent-sales');

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertSame(200, $response->status(), $response->getContent());
        $data = $response->json('data');
        $this->assertCount(5, $data);

        // Latest 5 sales of Tenant A only (SALE-A-6 .. SALE-A-2); Tenant B sale excluded
        $refs = array_map(fn ($row) => $row['attributes']['reference_code'], $data);
        $this->assertSame(['SALE-A-6', 'SALE-A-5', 'SALE-A-4', 'SALE-A-3', 'SALE-A-2'], $refs);

        // Verify serialized relationship attributes & due_amount (SALE-A-6 has 0 payments)
        $first = $data[0]['attributes'];
        $this->assertSame('Customer Alpha', $first['customer_name']);
        $this->assertSame('Dash Admin', $first['user_name']);
        $this->assertSame('Main Warehouse A', $first['warehouse_name']);
        $this->assertEquals(600, $first['due_amount']);
        $this->assertCount(1, $first['sale_items']);
        $this->assertCount(0, $first['payments']);

        $second = $data[1]['attributes'];
        $this->assertEquals(250, $second['due_amount']);
        $this->assertCount(1, $second['payments']);

        // Eager loading eliminates per-sale N+1 queries (well below unoptimized ~30+ queries)
        $this->assertLessThanOrEqual(15, count($queries), 'Expected eager-loaded recent-sales query count <= 15, got ' . count($queries));
    }
}
