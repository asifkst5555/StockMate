<?php

namespace Tests\Feature\AI;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\UserStore;
use App\Models\Warehouse;
use App\Services\AI\DTO\AICopilotContext;
use App\Services\AI\DTO\AIRequestDTO;
use App\Services\AI\DTO\AIResponseDTO;
use App\Services\AI\DTO\AIToolCallDTO;
use App\Services\AI\Providers\StubAIProvider;
use App\Services\AI\Tools\ToolRegistry;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\AI\Concerns\BuildsAiTenantTestSchema;
use Tests\TestCase;

class Phase8BusinessToolsTest extends TestCase
{
    use BuildsAiTenantTestSchema;

    private array $tenantA;
    private array $tenantB;
    private Warehouse $tenantBWarehouse;
    private User $cashierUser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAiTenantSchema();
        $this->buildBusinessTables();
        $this->seedStubAiProvider();

        foreach ([
            'view_pos_screen',
            'view_products',
            'view_sale',
            'view_sales_reports',
            'view_profit_loss_reports',
            'view_cost_margin_reports',
            'manage_reports',
        ] as $permName) {
            $perm = new Permission();
            $perm->name = $permName;
            $perm->display_name = $permName;
            $perm->guard_name = 'web';
            $perm->save();
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->tenantA = $this->createTenantWithAiPlan('alpha', ['ai_copilot']);
        $this->tenantB = $this->createTenantWithAiPlan('beta', ['ai_copilot']);
        $this->tenantBWarehouse = $this->tenantB['warehouse'];

        // Restricted Cashier in Tenant A: POS + View Products ONLY (NO Profit/Loss, NO Cost Margin)
        $cashierRole = Role::withoutGlobalScope('tenant')->create([
            'name' => 'cashier',
            'guard_name' => 'web',
            'tenant_id' => $this->tenantA['tenant_id'],
            'display_name' => 'Cashier',
            'is_active' => true,
        ]);
        $cashierRole->syncPermissions(['view_pos_screen', 'view_products', 'view_sale']);

        $this->cashierUser = User::create([
            'first_name' => 'Cashier',
            'last_name' => 'One',
            'email' => 'cashier@alpha.test',
            'password' => Hash::make('secret123'),
            'email_verified_at' => now(),
            'tenant_id' => $this->tenantA['tenant_id'],
            'status' => 1,
        ]);
        $this->cashierUser->assignRole($cashierRole);
        UserStore::create(['user_id' => $this->cashierUser->id, 'store_id' => $this->tenantA['store']->id]);

        $this->seedBusinessFixtures();
    }

    protected function tearDown(): void
    {
        StubAIProvider::fakeUsing(null);
        parent::tearDown();
    }

    public function test_deterministic_sales_inventory_expenses_customers_purchases_and_pnl_return_exact_tenant_numbers(): void
    {
        /** @var ToolRegistry $registry */
        $registry = app(ToolRegistry::class);
        $ctxA = AICopilotContext::fromAuthenticatedUser($this->tenantA['owner']);

        $sales = $registry->execute('get_sales_summary', ['period' => 'today'], $ctxA);
        $this->assertTrue($sales->ok);
        $this->assertSame(2, $sales->data['metrics']['orders_count']);
        $this->assertEquals(1500.0, $sales->data['metrics']['gross_sales']);
        $this->assertEquals(100.0, $sales->data['metrics']['returns_total']);
        $this->assertEquals(1400.0, $sales->data['metrics']['net_sales']);

        $inv = $registry->execute('get_inventory_alerts', ['focus' => 'all'], $ctxA);
        $this->assertTrue($inv->ok);
        $this->assertSame(1, $inv->data['out_of_stock_count']);
        $this->assertSame(1, $inv->data['low_stock_count']);

        $products = $registry->execute('search_products_info', ['search' => 'Coffee'], $ctxA);
        $this->assertTrue($products->ok);
        $this->assertTrue($products->data['cost_included']);
        $this->assertEquals(300.0, $products->data['products'][0]['unit_cost']);

        $expenses = $registry->execute('get_expense_summary', ['period' => 'month'], $ctxA);
        $this->assertTrue($expenses->ok);
        $this->assertEquals(450.0, $expenses->data['total_expenses']);
        $this->assertSame('Rent', $expenses->data['by_category'][0]['category']);

        $customers = $registry->execute('get_customer_insights', ['period' => 'month'], $ctxA);
        $this->assertTrue($customers->ok);
        $this->assertSame(1, $customers->data['total_customers']);
        $this->assertSame(2, $customers->data['top_customers'][0]['orders_count']);

        $purchases = $registry->execute('get_purchase_and_supplier_summary', ['period' => 'month'], $ctxA);
        $this->assertTrue($purchases->ok);
        $this->assertEquals(2000.0, $purchases->data['total_amount']);
        $this->assertEquals(800.0, $purchases->data['due_amount']);

        $valuation = $registry->execute('get_warehouse_valuation', [], $ctxA);
        $this->assertTrue($valuation->ok);
        $this->assertEquals(900.0, $valuation->data['all_warehouses_total_cost']); // 3 units x 300 cost

        $pnl = $registry->execute('get_profit_and_loss', ['period' => 'today'], $ctxA);
        $this->assertTrue($pnl->ok);
        $this->assertArrayHasKey('net_profit', $pnl->data['pnl']);
    }

    public function test_rbac_blocks_cashier_from_pnl_and_redacts_unit_cost_while_rejecting_cross_tenant_warehouses(): void
    {
        /** @var ToolRegistry $registry */
        $registry = app(ToolRegistry::class);
        $cashierCtx = AICopilotContext::fromAuthenticatedUser($this->cashierUser);

        // Cashier schema excludes get_profit_and_loss & get_warehouse_valuation
        $schemaNames = array_column($registry->schemasForContext($cashierCtx), 'name');
        $this->assertContains('search_products_info', $schemaNames);
        $this->assertNotContains('get_profit_and_loss', $schemaNames);
        $this->assertNotContains('get_warehouse_valuation', $schemaNames);

        // Runtime recheck still denies direct execution if model hallucinates tool name
        $deniedPnl = $registry->execute('get_profit_and_loss', ['period' => 'today'], $cashierCtx);
        $this->assertFalse($deniedPnl->ok);
        $this->assertStringContainsString('Permission denied', (string) $deniedPnl->error);

        // Product search hides cost & margin fields for cashier
        $prodRes = $registry->execute('search_products_info', ['search' => 'Coffee'], $cashierCtx);
        $this->assertTrue($prodRes->ok);
        $this->assertFalse($prodRes->data['cost_included']);
        $this->assertArrayNotHasKey('unit_cost', $prodRes->data['products'][0]);
        $this->assertArrayNotHasKey('margin_pct', $prodRes->data['products'][0]);

        // Cross-tenant warehouse spoofing denied
        $ownerCtx = AICopilotContext::fromAuthenticatedUser($this->tenantA['owner']);
        $spoofed = $registry->execute('get_sales_summary', ['warehouse_id' => $this->tenantBWarehouse->id], $ownerCtx);
        $this->assertFalse($spoofed->ok);
        $this->assertStringContainsString('does not belong', (string) $spoofed->error);
    }

    public function test_orchestrator_executes_multi_hop_tool_calls_and_records_tool_metadata(): void
    {
        Sanctum::actingAs($this->tenantA['owner']);

        $hop = 0;
        StubAIProvider::fakeUsing(function (AIRequestDTO $req) use (&$hop): AIResponseDTO {
            $hop++;
            if ($hop === 1) {
                return new AIResponseDTO(
                    content: '',
                    toolCalls: [new AIToolCallDTO('call_sales_1', 'get_sales_summary', ['period' => 'today'])],
                    finishReason: 'tool_calls',
                    provider: 'stub',
                    model: 'stub-copilot',
                    tokensIn: 30,
                    tokensOut: 15,
                    durationMs: 2,
                );
            }

            $toolMsg = collect($req->messages)->last(fn ($m) => ($m['role'] ?? '') === 'tool');
            $payload = json_decode((string) ($toolMsg['content'] ?? '{}'), true);
            $netSales = $payload['data']['metrics']['net_sales'] ?? 0;

            return new AIResponseDTO(
                content: "Verified net sales today: {$netSales}",
                toolCalls: [],
                finishReason: 'stop',
                provider: 'stub',
                model: 'stub-copilot',
                tokensIn: 50,
                tokensOut: 14,
                durationMs: 2,
            );
        });

        $uuid = $this->postJson('/api/ai/conversations', ['title' => 'Sales audit'])
            ->assertStatus(200)
            ->json('data.uuid');

        $res = $this->postJson("/api/ai/conversations/{$uuid}/messages", [
            'message' => 'What are today net sales?',
        ])->assertStatus(200);

        $this->assertStringContainsString('Verified net sales today: 1400', $res->json('data.assistant_message.content'));
        $this->assertSame('get_sales_summary', $res->json('data.assistant_message.tool_calls.0.tool'));
        $this->assertTrue((bool) $res->json('data.assistant_message.tool_calls.0.ok'));
    }

    private function buildBusinessTables(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->string('code')->nullable();
            $table->double('product_cost')->default(0);
            $table->double('product_price')->default(0);
            $table->string('stock_alert')->nullable();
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

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->string('phone')->nullable();
            $table->timestamps();
        });

        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->date('date');
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('warehouse_id');
            $table->double('grand_total')->default(0);
            $table->double('paid_amount')->default(0);
            $table->string('lifecycle_state')->nullable();
            $table->timestamps();
        });

        Schema::create('sale_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('sale_id');
            $table->unsignedBigInteger('product_id');
            $table->double('quantity')->default(0);
            $table->double('product_cost')->nullable();
            $table->double('sub_total')->default(0);
            $table->timestamps();
        });

        Schema::create('sale_return_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('sale_return_id');
            $table->unsignedBigInteger('product_id');
            $table->double('quantity')->default(0);
            $table->double('product_cost')->nullable();
            $table->timestamps();
        });

        Schema::create('sales_payments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('sale_id');
            $table->date('payment_date')->nullable();
            $table->double('amount')->default(0);
            $table->timestamps();
        });

        Schema::create('sales_return', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->date('date');
            $table->unsignedBigInteger('sale_id')->nullable();
            $table->unsignedBigInteger('warehouse_id');
            $table->double('grand_total')->default(0);
            $table->integer('status')->default(1);
            $table->string('lifecycle_state')->nullable();
            $table->timestamps();
        });

        Schema::create('purchases', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->date('date');
            $table->unsignedBigInteger('supplier_id')->nullable();
            $table->unsignedBigInteger('warehouse_id');
            $table->string('reference_code')->nullable();
            $table->double('grand_total')->default(0);
            $table->double('paid_amount')->default(0);
            $table->string('lifecycle_state')->nullable();
            $table->timestamps();
        });

        Schema::create('purchases_return', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->date('date');
            $table->unsignedBigInteger('warehouse_id');
            $table->double('grand_total')->default(0);
            $table->string('lifecycle_state')->nullable();
            $table->timestamps();
        });

        Schema::create('expense_categories', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->date('date');
            $table->unsignedBigInteger('warehouse_id')->nullable();
            $table->unsignedBigInteger('expense_category_id')->nullable();
            $table->double('amount')->default(0);
            $table->string('lifecycle_state')->nullable();
            $table->timestamps();
        });
    }

    private function seedBusinessFixtures(): void
    {
        $whA = $this->tenantA['warehouse']->id;
        $tA = $this->tenantA['tenant_id'];
        $today = now()->toDateString();

        $custId = DB::table('customers')->insertGetId(['tenant_id' => $tA, 'name' => 'Rahim Traders', 'phone' => '01711111111']);
        $supId = DB::table('suppliers')->insertGetId(['tenant_id' => $tA, 'name' => 'Bengal Imports']);

        $prod1 = DB::table('products')->insertGetId(['tenant_id' => $tA, 'name' => 'Arabica Coffee', 'code' => 'COF-01', 'product_cost' => 300, 'product_price' => 500, 'stock_alert' => '5']);
        $prod2 = DB::table('products')->insertGetId(['tenant_id' => $tA, 'name' => 'Green Tea', 'code' => 'TEA-01', 'product_cost' => 100, 'product_price' => 200, 'stock_alert' => '5']);

        DB::table('manage_stocks')->insert([
            ['tenant_id' => $tA, 'warehouse_id' => $whA, 'product_id' => $prod1, 'quantity' => 3, 'alert' => 1],
            ['tenant_id' => $tA, 'warehouse_id' => $whA, 'product_id' => $prod2, 'quantity' => 0, 'alert' => 1],
        ]);

        // 2 active sales = 1500 + 1 voided sale ignored = 5000
        $s1 = DB::table('sales')->insertGetId(['tenant_id' => $tA, 'date' => $today, 'customer_id' => $custId, 'warehouse_id' => $whA, 'grand_total' => 1000, 'paid_amount' => 1000, 'lifecycle_state' => null]);
        $s2 = DB::table('sales')->insertGetId(['tenant_id' => $tA, 'date' => $today, 'customer_id' => $custId, 'warehouse_id' => $whA, 'grand_total' => 500, 'paid_amount' => 300, 'lifecycle_state' => 'posted']);
        DB::table('sales')->insert(['tenant_id' => $tA, 'date' => $today, 'customer_id' => $custId, 'warehouse_id' => $whA, 'grand_total' => 5000, 'paid_amount' => 5000, 'lifecycle_state' => 'voided']);
        DB::table('sales')->insert(['tenant_id' => $this->tenantB['tenant_id'], 'date' => $today, 'warehouse_id' => $this->tenantBWarehouse->id, 'grand_total' => 9999, 'paid_amount' => 9999]);

        DB::table('sale_items')->insert([
            ['sale_id' => $s1, 'product_id' => $prod1, 'quantity' => 2, 'sub_total' => 1000],
            ['sale_id' => $s2, 'product_id' => $prod1, 'quantity' => 1, 'sub_total' => 500],
        ]);

        DB::table('sales_return')->insert(['tenant_id' => $tA, 'date' => $today, 'warehouse_id' => $whA, 'grand_total' => 100]);
        DB::table('purchases')->insert(['tenant_id' => $tA, 'date' => $today, 'supplier_id' => $supId, 'warehouse_id' => $whA, 'reference_code' => 'PO-101', 'grand_total' => 2000, 'paid_amount' => 1200]);

        $catId = DB::table('expense_categories')->insertGetId(['tenant_id' => $tA, 'name' => 'Rent']);
        DB::table('expenses')->insert(['tenant_id' => $tA, 'date' => $today, 'warehouse_id' => $whA, 'expense_category_id' => $catId, 'amount' => 450]);
    }
}
