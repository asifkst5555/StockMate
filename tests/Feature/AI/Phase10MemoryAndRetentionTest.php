<?php

namespace Tests\Feature\AI;

use App\Jobs\AI\SummarizeAIConversationJob;
use App\Models\AI\AiActionProposal;
use App\Models\AI\AiConversation;
use App\Models\AI\AiErrorLog;
use App\Models\AI\AiMessage;
use App\Models\AI\AiUsageLog;
use App\Services\AI\DTO\AIRequestDTO;
use App\Services\AI\DTO\AIResponseDTO;
use App\Services\AI\Memory\ConversationMemoryService;
use App\Services\AI\Providers\StubAIProvider;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\AI\Concerns\BuildsAiTenantTestSchema;
use Tests\TestCase;

class Phase10MemoryAndRetentionTest extends TestCase
{
    use BuildsAiTenantTestSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAiTenantSchema();
        $this->seedStubAiProvider();
        $this->seedStubAiProvider('summarization');
        StubAIProvider::fakeUsing(null);
    }

    protected function tearDown(): void
    {
        StubAIProvider::fakeUsing(null);
        parent::tearDown();
    }

    public function test_token_budgeted_window_and_rolling_summarization_work_without_cross_tenant_leakage(): void
    {
        $tenantA = $this->createTenantWithAiPlan('alpha', ['ai_copilot']);
        $tenantB = $this->createTenantWithAiPlan('beta', ['ai_copilot']);

        config(['ai.memory.recent_message_window' => 4, 'ai.memory.summarize_after_messages' => 6]);

        $convA = AiConversation::create([
            'tenant_id' => $tenantA['tenant_id'],
            'store_id' => $tenantA['store']->id,
            'user_id' => $tenantA['owner']->id,
            'title' => 'Alpha Monthly Thread',
            'expires_at' => now()->addDays(90),
        ]);

        for ($i = 1; $i <= 8; $i++) {
            AiMessage::create([
                'ai_conversation_id' => $convA->id,
                'role' => $i % 2 === 1 ? 'user' : 'assistant',
                'content' => "Alpha turn {$i}: sales discussion message",
            ]);
        }

        // Tenant B separate conversation must never bleed into Tenant A summary
        $convB = AiConversation::create([
            'tenant_id' => $tenantB['tenant_id'],
            'store_id' => $tenantB['store']->id,
            'user_id' => $tenantB['owner']->id,
            'title' => 'Secret Beta Thread',
            'expires_at' => now()->addDays(90),
        ]);
        AiMessage::create([
            'ai_conversation_id' => $convB->id,
            'role' => 'user',
            'content' => 'CONFIDENTIAL BETA SECRET',
        ]);

        /** @var ConversationMemoryService $memory */
        $memory = app(ConversationMemoryService::class);

        $window = $memory->buildContextMessages($convA);
        $this->assertCount(4, $window);
        $this->assertStringContainsString('Alpha turn 8', $window[3]['content']);

        StubAIProvider::fakeUsing(function (AIRequestDTO $req): AIResponseDTO {
            $joined = json_encode($req->messages);
            $this->assertStringNotContainsString('CONFIDENTIAL BETA SECRET', (string) $joined);

            return new AIResponseDTO(
                content: '- Discussed Alpha turns 1 to 4 sales metrics.',
                provider: 'stub',
                model: 'stub-copilot',
            );
        });

        $this->assertTrue($memory->shouldSummarize($convA));
        $this->assertTrue($memory->summarizeNow($convA));

        $convA->refresh();
        $this->assertStringContainsString('Alpha turns 1 to 4', (string) $convA->rolling_summary);
        $this->assertNotNull($convA->summary_through_message_id);
        $this->assertFalse($memory->shouldSummarize($convA));
    }

    public function test_orchestrator_dispatches_background_summarization_when_threshold_exceeded(): void
    {
        Queue::fake();
        config(['ai.memory.recent_message_window' => 2, 'ai.memory.summarize_after_messages' => 4]);

        $tenantA = $this->createTenantWithAiPlan('alpha', ['ai_copilot']);
        $conv = AiConversation::create([
            'tenant_id' => $tenantA['tenant_id'],
            'store_id' => $tenantA['store']->id,
            'user_id' => $tenantA['owner']->id,
            'expires_at' => now()->addDays(30),
        ]);
        foreach ([1, 2, 3] as $n) {
            AiMessage::create(['ai_conversation_id' => $conv->id, 'role' => 'user', 'content' => "Prev {$n}"]);
        }

        Sanctum::actingAs($tenantA['owner']);
        $this->postJson("/api/ai/conversations/{$conv->uuid}/messages", ['message' => 'Fourth question'])
            ->assertStatus(200);

        Queue::assertPushed(SummarizeAIConversationJob::class, fn ($job) => $job->conversationId === $conv->id);
    }

    public function test_purge_command_removes_expired_data_without_deleting_active_records(): void
    {
        $tenantA = $this->createTenantWithAiPlan('alpha', ['ai_copilot']);

        $expired = AiConversation::create([
            'tenant_id' => $tenantA['tenant_id'],
            'store_id' => $tenantA['store']->id,
            'user_id' => $tenantA['owner']->id,
            'expires_at' => now()->subDay(),
        ]);
        AiMessage::create(['ai_conversation_id' => $expired->id, 'role' => 'user', 'content' => 'Expired']);

        $active = AiConversation::create([
            'tenant_id' => $tenantA['tenant_id'],
            'store_id' => $tenantA['store']->id,
            'user_id' => $tenantA['owner']->id,
            'expires_at' => now()->addDays(30),
        ]);
        AiMessage::create(['ai_conversation_id' => $active->id, 'role' => 'user', 'content' => 'Active']);

        $oldLog = AiUsageLog::create([
            'tenant_id' => $tenantA['tenant_id'],
            'feature_key' => 'copilot_chat',
            'provider' => 'stub',
            'model' => 'stub-copilot',
            'status' => 'success',
            'created_at' => now()->subDays(120),
        ]);

        $oldErr = AiErrorLog::create([
            'tenant_id' => $tenantA['tenant_id'],
            'feature_key' => 'copilot_chat',
            'provider' => 'stub',
            'message' => 'Old error',
            'created_at' => now()->subDays(120),
        ]);

        $staleProp = AiActionProposal::create([
            'tenant_id' => $tenantA['tenant_id'],
            'store_id' => $tenantA['store']->id,
            'user_id' => $tenantA['owner']->id,
            'action_type' => 'create_product_draft',
            'title' => 'Stale',
            'payload_json' => ['name' => 'X', 'product_price' => 10],
            'status' => AiActionProposal::STATUS_PENDING,
            'expires_at' => now()->subHour(),
        ]);

        Artisan::call('ai:purge-expired', ['--days' => 90]);

        $this->assertNull(AiConversation::find($expired->id));
        $this->assertNotNull(AiConversation::find($active->id));
        $this->assertNull(AiUsageLog::find($oldLog->id));
        $this->assertNull(AiErrorLog::find($oldErr->id));
        $this->assertSame(AiActionProposal::STATUS_EXPIRED, $staleProp->fresh()->status);
    }
}
