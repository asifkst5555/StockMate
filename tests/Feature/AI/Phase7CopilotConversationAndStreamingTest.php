<?php

namespace Tests\Feature\AI;

use App\Models\AI\AiMessage;
use App\Models\Role;
use App\Models\User;
use App\Models\UserStore;
use App\Services\AI\DTO\AIRequestDTO;
use App\Services\AI\DTO\AIResponseDTO;
use App\Services\AI\Providers\StubAIProvider;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\AI\Concerns\BuildsAiTenantTestSchema;
use Tests\TestCase;

class Phase7CopilotConversationAndStreamingTest extends TestCase
{
    use BuildsAiTenantTestSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAiTenantSchema();
        $this->seedStubAiProvider();
        StubAIProvider::fakeUsing(null);
    }

    protected function tearDown(): void
    {
        StubAIProvider::fakeUsing(null);
        parent::tearDown();
    }

    public function test_unentitled_plan_is_blocked_from_ai_copilot_endpoints(): void
    {
        $tenantNoAi = $this->createTenantWithAiPlan('basic', []);
        Sanctum::actingAs($tenantNoAi['owner']);

        $this->getJson('/api/ai/conversations')->assertStatus(403);
        $this->postJson('/api/ai/conversations', ['title' => 'Blocked'])->assertStatus(403);
    }

    public function test_entitled_tenant_can_chat_stream_sse_strip_think_tags_give_feedback_and_save_store_settings(): void
    {
        $tenantA = $this->createTenantWithAiPlan('alpha', ['ai_copilot', 'ai_custom_instructions']);
        Sanctum::actingAs($tenantA['owner']);

        StubAIProvider::fakeUsing(function (AIRequestDTO $req): AIResponseDTO {
            return new AIResponseDTO(
                content: "<think>internal hidden reasoning</think>\nআজকের বিক্রির সারসংক্ষেপ প্রস্তুত।",
                toolCalls: [],
                finishReason: 'stop',
                provider: 'stub',
                model: 'stub-copilot',
                tokensIn: 25,
                tokensOut: 18,
                durationMs: 3,
            );
        });

        // Create conversation
        $convRes = $this->postJson('/api/ai/conversations', ['title' => 'Daily check'])
            ->assertStatus(200);
        $uuid = $convRes->json('data.uuid');
        $this->assertNotEmpty($uuid);

        // Synchronous message endpoint strips <think> blocks
        $msgRes = $this->postJson("/api/ai/conversations/{$uuid}/messages", [
            'message' => 'আজকের বিক্রি কত?',
            'current_path' => '/app/sales',
            'language' => 'bn',
        ])->assertStatus(200);

        $assistantContent = $msgRes->json('data.assistant_message.content');
        $assistantMsgId = $msgRes->json('data.assistant_message.id');
        $this->assertStringNotContainsString('<think>', $assistantContent);
        $this->assertStringNotContainsString('internal hidden reasoning', $assistantContent);
        $this->assertStringContainsString('আজকের বিক্রির সারসংক্ষেপ প্রস্তুত।', $assistantContent);

        // SSE streaming endpoint
        $streamRes = $this->post("/api/ai/conversations/{$uuid}/stream", [
            'message' => 'Give me a short status update',
            'current_path' => '/app/dashboard',
            'language' => 'en',
        ]);
        $streamRes->assertStatus(200);
        $rawStream = $streamRes->streamedContent();
        $this->assertStringContainsString('event: status', $rawStream);
        $this->assertStringContainsString('event: delta', $rawStream);
        $this->assertStringContainsString('event: done', $rawStream);
        $this->assertStringContainsString('আজকের বিক্রির সারসংক্ষেপ প্রস্তুত।', $rawStream);

        // Feedback endpoint
        $this->postJson("/api/ai/messages/{$assistantMsgId}/feedback", [
            'feedback' => 'up',
            'note' => 'Clear Bangla answer',
        ])->assertStatus(200)->assertJsonPath('data.feedback', 'up');

        // Search conversations
        $this->getJson('/api/ai/conversations?q=' . urlencode('Daily'))
            ->assertStatus(200)
            ->assertJsonCount(1, 'data');

        // Store AI instructions settings
        $this->putJson('/api/ai/store-settings', [
            'custom_instructions' => 'Always show amounts in BDT.',
            'preferred_language' => 'bn',
            'voice_auto_play' => false,
            'tone' => 'concise',
        ])->assertStatus(200)->assertJsonPath('data.preferred_language', 'bn');

        $this->getJson('/api/ai/store-settings')
            ->assertStatus(200)
            ->assertJsonPath('data.custom_instructions', 'Always show amounts in BDT.');

        // Soft archive conversation
        $this->deleteJson("/api/ai/conversations/{$uuid}")->assertStatus(200);
        $this->getJson('/api/ai/conversations')->assertStatus(200)->assertJsonCount(0, 'data');
    }

    public function test_strict_tenant_and_user_isolation_prevents_cross_tenant_or_sibling_conversation_access(): void
    {
        $tenantA = $this->createTenantWithAiPlan('alpha', ['ai_copilot', 'ai_custom_instructions']);
        $tenantB = $this->createTenantWithAiPlan('beta', ['ai_copilot']);

        // Sibling staff user inside same Tenant A
        $staffRole = Role::withoutGlobalScope('tenant')->firstOrCreate(
            ['name' => 'cashier', 'guard_name' => 'web', 'tenant_id' => $tenantA['tenant_id']],
            ['display_name' => 'Cashier', 'is_active' => true]
        );
        $siblingUser = User::create([
            'first_name' => 'Sibling',
            'last_name' => 'Staff',
            'email' => 'sibling@stockmate.test',
            'password' => Hash::make('secret123'),
            'email_verified_at' => now(),
            'tenant_id' => $tenantA['tenant_id'],
            'status' => 1,
        ]);
        $siblingUser->assignRole($staffRole);
        UserStore::create(['user_id' => $siblingUser->id, 'store_id' => $tenantA['store']->id]);

        Sanctum::actingAs($tenantA['owner']);
        $uuid = $this->postJson('/api/ai/conversations', ['title' => 'Confidential Financial Chat'])
            ->assertStatus(200)
            ->json('data.uuid');
        $msgId = $this->postJson("/api/ai/conversations/{$uuid}/messages", ['message' => 'Hello'])
            ->assertStatus(200)
            ->json('data.assistant_message.id');

        // Cross-tenant access blocked
        Sanctum::actingAs($tenantB['owner']);
        $this->getJson('/api/ai/conversations')->assertStatus(200)->assertJsonCount(0, 'data');
        $this->getJson("/api/ai/conversations/{$uuid}")->assertStatus(404);
        $this->postJson("/api/ai/conversations/{$uuid}/messages", ['message' => 'Hijack'])->assertStatus(404);
        $this->deleteJson("/api/ai/conversations/{$uuid}")->assertStatus(404);
        $this->postJson("/api/ai/messages/{$msgId}/feedback", ['feedback' => 'down'])->assertStatus(403);

        // Same-tenant different user access blocked
        Sanctum::actingAs($siblingUser);
        $this->getJson('/api/ai/conversations')->assertStatus(200)->assertJsonCount(0, 'data');
        $this->getJson("/api/ai/conversations/{$uuid}")->assertStatus(404);
        $this->postJson("/api/ai/messages/{$msgId}/feedback", ['feedback' => 'down'])->assertStatus(403);
    }
}
