<?php

namespace Tests\Feature\AI;

use App\Models\AI\AiActionProposal;
use App\Services\AI\Agents\AgentRegistry;
use App\Services\AI\DTO\AIRequestDTO;
use App\Services\AI\DTO\AIResponseDTO;
use App\Services\AI\DTO\AIToolCallDTO;
use App\Services\AI\Providers\StubAIProvider;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\AI\Concerns\BuildsAiTenantTestSchema;
use Tests\TestCase;

class Phase9AgentsAndSafeActionsTest extends TestCase
{
    use BuildsAiTenantTestSchema;

    private array $tenantA;
    private array $tenantB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAiTenantSchema();
        $this->seedStubAiProvider();

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->string('code')->nullable();
            $table->double('product_cost')->default(0);
            $table->double('product_price')->default(0);
            $table->string('stock_alert')->nullable();
            $table->string('lifecycle_state')->nullable();
            $table->text('notes')->nullable();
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
            $table->unsignedBigInteger('supplier_id')->nullable();
            $table->unsignedBigInteger('warehouse_id');
            $table->date('date');
            $table->string('reference_code')->nullable();
            $table->double('grand_total')->default(0);
            $table->double('paid_amount')->default(0);
            $table->string('lifecycle_state')->nullable();
            $table->timestamps();
        });

        $this->tenantA = $this->createTenantWithAiPlan('alpha', ['ai_copilot', 'ai_actions']);
        $this->tenantB = $this->createTenantWithAiPlan('beta', ['ai_copilot', 'ai_actions']);
    }

    protected function tearDown(): void
    {
        StubAIProvider::fakeUsing(null);
        parent::tearDown();
    }

    public function test_eight_domain_agents_are_registered_and_intent_detection_routes_accurately(): void
    {
        /** @var AgentRegistry $agents */
        $agents = app(AgentRegistry::class);

        $all = $agents->listAll();
        $this->assertCount(8, $all);
        $keys = array_column($all, 'agent_key');
        foreach ([
            'general_assistant',
            'sales_analyst',
            'inventory_agent',
            'product_assistant',
            'purchase_agent',
            'expense_analyst',
            'customer_insights',
            'report_agent',
        ] as $expected) {
            $this->assertContains($expected, $keys);
        }

        $this->assertSame('expense_analyst', $agents->detectBestAgent('আজকের খরচ দেখাও'));
        $this->assertSame('inventory_agent', $agents->detectBestAgent('Which items have low stock?'));
        $this->assertSame('product_assistant', $agents->detectBestAgent('Create product draft for Honey 500g'));
    }

    public function test_product_draft_proposal_requires_explicit_user_confirmation_and_prevents_replay_or_cross_tenant_confirm(): void
    {
        Sanctum::actingAs($this->tenantA['owner']);

        $hop = 0;
        StubAIProvider::fakeUsing(function () use (&$hop): AIResponseDTO {
            $hop++;
            if ($hop === 1) {
                return new AIResponseDTO(
                    content: '',
                    toolCalls: [new AIToolCallDTO('call_draft_1', 'propose_product_draft', [
                        'name' => 'Organic Black Tea',
                        'product_price' => 350,
                        'product_cost' => 210,
                    ])],
                    finishReason: 'tool_calls',
                    provider: 'stub',
                    model: 'stub-copilot',
                );
            }

            return new AIResponseDTO(
                content: 'I prepared a product draft for Organic Black Tea. Please confirm to save it.',
                toolCalls: [],
                finishReason: 'stop',
                provider: 'stub',
                model: 'stub-copilot',
            );
        });

        $convUuid = $this->postJson('/api/ai/conversations')->assertStatus(200)->json('data.uuid');
        $chatRes = $this->postJson("/api/ai/conversations/{$convUuid}/messages", [
            'message' => 'Create product draft for Organic Black Tea price 350 cost 210',
        ])->assertStatus(200);

        $proposalUuid = $chatRes->json('data.action_proposals.0.uuid');
        $this->assertNotEmpty($proposalUuid);
        $this->assertSame('product_assistant', $chatRes->json('data.assistant_message.metadata.agent_key'));

        // Zero direct mutations allowed before explicit confirmation!
        $this->assertSame(0, DB::table('products')->count());

        // Cross-tenant confirm attempt must be blocked
        Sanctum::actingAs($this->tenantB['owner']);
        $this->postJson("/api/ai/actions/{$proposalUuid}/confirm")->assertStatus(403);
        $this->assertSame(0, DB::table('products')->count());

        // Authorized owner confirms once -> product created as draft
        Sanctum::actingAs($this->tenantA['owner']);
        $confirmRes = $this->postJson("/api/ai/actions/{$proposalUuid}/confirm")->assertStatus(200);
        $this->assertSame('executed', $confirmRes->json('data.proposal.status'));
        $this->assertSame(1, DB::table('products')->where('tenant_id', $this->tenantA['tenant_id'])->where('lifecycle_state', 'draft')->count());

        // Replay confirm attempt blocked with 409 Conflict
        $this->postJson("/api/ai/actions/{$proposalUuid}/confirm")->assertStatus(409);
        $this->assertSame(1, DB::table('products')->count());
    }

    public function test_purchase_draft_rejects_foreign_supplier_and_supports_cancel_or_expiry(): void
    {
        $foreignSupId = DB::table('suppliers')->insertGetId(['tenant_id' => $this->tenantB['tenant_id'], 'name' => 'Beta Supply']);
        $ownSupId = DB::table('suppliers')->insertGetId(['tenant_id' => $this->tenantA['tenant_id'], 'name' => 'Alpha Supply']);
        $prodId = DB::table('products')->insertGetId([
            'tenant_id' => $this->tenantA['tenant_id'],
            'name' => 'Sugar 1kg',
            'product_price' => 140,
            'product_cost' => 110,
        ]);

        // Cross-tenant supplier rejected inside ProposePurchaseDraftTool
        Sanctum::actingAs($this->tenantA['owner']);
        $tool = app(\App\Services\AI\Tools\ProposePurchaseDraftTool::class);
        $ctxA = \App\Services\AI\DTO\AICopilotContext::fromAuthenticatedUser($this->tenantA['owner']);
        $denied = $tool->execute([
            'supplier_id' => $foreignSupId,
            'items' => [['product_id' => $prodId, 'quantity' => 5]],
        ], $ctxA);
        $this->assertFalse($denied->ok);

        // Valid draft -> cancel workflow
        $valid = $tool->execute([
            'supplier_id' => $ownSupId,
            'warehouse_id' => $this->tenantA['warehouse']->id,
            'items' => [['product_id' => $prodId, 'quantity' => 10]],
        ], $ctxA);
        $this->assertTrue($valid->ok);
        $uuid = $valid->data['action_proposal']['uuid'];

        $this->postJson("/api/ai/actions/{$uuid}/cancel")->assertStatus(200)->assertJsonPath('data.status', 'cancelled');
        $this->assertSame(0, DB::table('purchases')->count());

        // Expired proposal blocked on confirm
        $expired = AiActionProposal::create([
            'tenant_id' => $this->tenantA['tenant_id'],
            'store_id' => $this->tenantA['store']->id,
            'user_id' => $this->tenantA['owner']->id,
            'action_type' => 'create_product_draft',
            'title' => 'Expired Draft',
            'payload_json' => ['name' => 'Old', 'product_price' => 10],
            'status' => AiActionProposal::STATUS_PENDING,
            'expires_at' => now()->subMinute(),
        ]);

        $this->postJson("/api/ai/actions/{$expired->uuid}/confirm")->assertStatus(422);
    }
}
