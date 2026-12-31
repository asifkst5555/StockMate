<?php

namespace Tests\Feature\AI;

use App\Models\AI\AiFeatureRoute;
use App\Models\AI\AiModel;
use App\Models\AI\AiProvider;
use App\Models\AI\AiUsageLog;
use App\Services\AI\Config\AIConfigurationService;
use App\Services\AI\DTO\AICopilotContext;
use App\Services\AI\DTO\AIRequestDTO;
use App\Services\AI\DTO\AIResponseDTO;
use App\Services\AI\Providers\AIProviderException;
use App\Services\AI\Providers\StubAIProvider;
use App\Services\AI\Security\AiPermissionRegistry;
use App\Services\AI\Security\AiUserAccessService;
use App\Services\AI\Tools\ToolRegistry;
use App\Services\AI\Voice\GoogleCloudVoiceProvider;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\AI\Concerns\BuildsAiTenantTestSchema;
use Tests\TestCase;

class Phase17VoiceLatencyOptimizationTest extends TestCase
{
    use BuildsAiTenantTestSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAiTenantSchema();
        $this->seedStubAiProvider();
        StubAIProvider::fakeUsing(null);
        AIConfigurationService::flushRequestCache();
        AiPermissionRegistry::flushSecurityContextCache();
    }

    protected function tearDown(): void
    {
        StubAIProvider::fakeUsing(null);
        AIConfigurationService::flushRequestCache();
        AiPermissionRegistry::flushSecurityContextCache();
        parent::tearDown();
    }

    public function test_voice_service_skips_redundant_retries_on_http_429_rate_limit(): void
    {
        $tenantA = $this->createTenantWithAiPlan('alpha', ['ai_copilot', 'ai_voice']);

        $gemini = AiProvider::create([
            'slug' => 'gemini',
            'name' => 'Google Gemini',
            'driver' => 'gemini',
            'base_url' => 'https://generativelanguage.googleapis.com/v1beta',
            'timeout_seconds' => 10,
            'max_retries' => 2, // Would make 3 attempts if 429 were retried!
            'is_active' => true,
        ]);
        $gemini->setPlainApiKey('AIzaTestRateLimitKey9999');
        $gemini->save();
        $sttModel = AiModel::create([
            'ai_provider_id' => $gemini->id,
            'model_key' => 'gemini-3.5-flash-lite',
            'display_name' => 'Gemini 3.5 Flash Lite',
            'capabilities' => ['chat', 'stt'],
            'is_active' => true,
        ]);
        $ttsModel = AiModel::create([
            'ai_provider_id' => $gemini->id,
            'model_key' => 'gemini-2.5-flash-preview-tts',
            'display_name' => 'Gemini 2.5 Flash TTS',
            'capabilities' => ['tts'],
            'is_active' => true,
        ]);

        AiFeatureRoute::updateOrCreate(['feature_key' => 'voice_stt'], ['primary_model_id' => $sttModel->id, 'is_active' => true]);
        AiFeatureRoute::updateOrCreate(['feature_key' => 'voice_tts'], ['primary_model_id' => $ttsModel->id, 'is_active' => true]);

        $callCount = 0;
        Http::fake(function () use (&$callCount) {
            $callCount++;
            return Http::response(['error' => ['message' => 'Resource exhausted']], 429);
        });

        Sanctum::actingAs($tenantA['owner']);

        // TTS 429 must fail fast in 1 attempt instead of sleeping & retrying 3 times
        $this->postJson('/api/ai/voice/synthesize', [
            'text' => 'আজকের বিক্রি কত?',
            'language' => 'bn',
        ])->assertStatus(429);
        $this->assertSame(1, $callCount, 'TTS should not retry same candidate after HTTP 429.');

        // STT 429 must also fail fast in 1 attempt
        $callCount = 0;
        $validFile = UploadedFile::fake()->createWithContent('speech.webm', str_repeat('WEBM_AUDIO', 20));
        $this->post('/api/ai/voice/transcribe', [
            'audio' => $validFile,
            'language' => 'en',
        ])->assertStatus(429);
        $this->assertSame(1, $callCount, 'STT should not retry same candidate after HTTP 429.');
    }

    public function test_google_cloud_voice_provider_connection_exception_throws_ai_provider_exception_without_type_error(): void
    {
        Http::fake(function () {
            throw new ConnectionException('Simulated network timeout');
        });

        $provider = new GoogleCloudVoiceProvider('dummy-key', 'https://speech.googleapis.com/v1', 'https://texttospeech.googleapis.com/v1', 5);

        $tmpFile = tempnam(sys_get_temp_dir(), 'voice_timeout_');
        file_put_contents($tmpFile, 'RIFF_FAKE_WAV');

        try {
            $this->expectException(AIProviderException::class);
            $provider->transcribe($tmpFile, 'en');
        } finally {
            @unlink($tmpFile);
        }
    }

    public function test_google_cloud_voice_provider_tts_connection_exception_throws_ai_provider_exception(): void
    {
        Http::fake(function () {
            throw new ConnectionException('Simulated TTS timeout');
        });

        $provider = new GoogleCloudVoiceProvider('dummy-key', 'https://speech.googleapis.com/v1', 'https://texttospeech.googleapis.com/v1', 5);
        $this->expectException(AIProviderException::class);
        $provider->synthesize('Hello StockMate', 'en');
    }

    public function test_copilot_stream_enables_voice_mode_concise_budget_and_streams_real_deltas(): void
    {
        $tenantA = $this->createTenantWithAiPlan('alpha', ['ai_copilot']);
        Sanctum::actingAs($tenantA['owner']);

        $capturedRequest = null;
        StubAIProvider::fakeUsing(function (AIRequestDTO $req) use (&$capturedRequest): AIResponseDTO {
            $capturedRequest = $req;
            return new AIResponseDTO(
                content: 'আজকের মোট বিক্রি ১৫,০০০ টাকা।',
                toolCalls: [],
                finishReason: 'stop',
                provider: 'stub',
                model: 'stub-copilot',
                tokensIn: 20,
                tokensOut: 12,
                durationMs: 2,
            );
        });

        $convRes = $this->postJson('/api/ai/conversations', ['title' => 'Voice latency check'])
            ->assertStatus(200);
        $uuid = $convRes->json('data.uuid');

        $streamRes = $this->post("/api/ai/conversations/{$uuid}/stream", [
            'message' => 'আজকের বিক্রি কত?',
            'language' => 'bn',
            'voice_mode' => true,
        ]);
        $streamRes->assertStatus(200);
        $rawStream = $streamRes->streamedContent();

        $this->assertStringContainsString('event: delta', $rawStream);
        $this->assertStringContainsString('আজকের মোট বিক্রি', $rawStream);
        $this->assertNotNull($capturedRequest);
        $this->assertLessThanOrEqual(450, $capturedRequest->maxTokens);
    }

    public function test_tool_registry_and_configuration_flush_operate_cleanly_under_rbac(): void
    {
        $tenantA = $this->createTenantWithAiPlan('alpha', ['ai_copilot', 'ai_voice']);
        Sanctum::actingAs($tenantA['owner']);

        $config = app(AIConfigurationService::class);
        $this->assertIsBool($config->bool('ai_copilot_enabled', 'ai.copilot.enabled', true));
        AIConfigurationService::flushRequestCache();

        $context = AICopilotContext::fromAuthenticatedUser($tenantA['owner'], 'en');
        $schemas = app(ToolRegistry::class)->schemasForContext($context);
        $this->assertNotEmpty($schemas);

        $access = app(AiUserAccessService::class);
        $resolved = $access->resolveEffectiveAccess($tenantA['owner']);
        $this->assertArrayHasKey('allowed_capabilities', $resolved);
        $access->forgetCache($tenantA['owner']);
    }

    public function test_live_voice_session_executes_permitted_tools_without_cross_tenant_leak(): void
    {
        $tenantA = $this->createTenantWithAiPlan('alpha', ['ai_copilot', 'ai_voice', 'ai_actions']);
        $tenantB = $this->createTenantWithAiPlan('beta', ['ai_copilot', 'ai_voice', 'ai_actions']);

        $gemini = AiProvider::create([
            'slug' => 'gemini',
            'name' => 'Google Gemini',
            'driver' => 'gemini',
            'base_url' => 'https://generativelanguage.googleapis.com/v1beta',
            'timeout_seconds' => 10,
            'max_retries' => 1,
            'is_active' => true,
        ]);
        $gemini->setPlainApiKey('AIzaTestLiveKey9999');
        $gemini->save();
        $liveModel = AiModel::create([
            'ai_provider_id' => $gemini->id,
            'model_key' => 'gemini-2.5-flash-native-audio-latest',
            'display_name' => 'Gemini Live Native Audio',
            'capabilities' => ['live_voice'],
            'is_active' => true,
        ]);
        AiFeatureRoute::updateOrCreate(['feature_key' => 'voice_live'], ['primary_model_id' => $liveModel->id, 'is_active' => true]);

        Http::fake([
            'https://generativelanguage.googleapis.com/v1alpha/auth_tokens' => Http::response([
                'name' => 'auth_tokens/ephemeral-opt-test',
            ], 200),
        ]);

        Sanctum::actingAs($tenantA['owner']);
        $res = $this->postJson('/api/ai/voice/live/session', ['language' => 'bn'])->assertStatus(200);
        $sessionId = $res->json('data.session_id');
        $cachedSession = Cache::get("ai:voice_live:session:{$sessionId}");
        $this->assertIsArray($cachedSession);
        $this->assertArrayHasKey('allowed_tools', $cachedSession);
        $this->assertContains('propose_product_draft', $cachedSession['allowed_tools']);

        // Permitted tool executes cleanly using session-cached allowed_tools
        $this->postJson("/api/ai/voice/live/session/{$sessionId}/tool-call", [
            'tool_name' => 'propose_product_draft',
            'arguments' => ['name' => 'Live Voice Green Tea', 'product_price' => 250, 'product_cost' => 150],
        ])->assertStatus(200)->assertJsonPath('data.ok', true);

        // Tenant B blocked from session
        Sanctum::actingAs($tenantB['owner']);
        $this->postJson("/api/ai/voice/live/session/{$sessionId}/tool-call", [
            'tool_name' => 'propose_product_draft',
            'arguments' => ['name' => 'Cross Tenant Hijack'],
        ])->assertStatus(403);

        Sanctum::actingAs($tenantA['owner']);
        $this->postJson("/api/ai/voice/live/session/{$sessionId}/end", ['duration_seconds' => 4])
            ->assertStatus(200);
        $this->assertGreaterThanOrEqual(0, AiUsageLog::where('tenant_id', $tenantA['tenant_id'])->count());
    }
}
