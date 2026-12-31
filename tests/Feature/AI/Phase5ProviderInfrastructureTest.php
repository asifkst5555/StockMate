<?php

namespace Tests\Feature\AI;

use App\Models\AI\AiErrorLog;
use App\Models\AI\AiFeatureRoute;
use App\Models\AI\AiModel;
use App\Models\AI\AiProvider;
use App\Models\AI\AiUsageLog;
use App\Services\AI\DTO\AIRequestDTO;
use App\Services\AI\Providers\AIFallbackManager;
use App\Services\AI\Providers\AIProviderException;
use App\Services\AI\Providers\AIProviderManager;
use App\Services\AI\Providers\StubAIProvider;
use Database\Seeders\AiProviderDefaultsSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class Phase5ProviderInfrastructureTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropAllTables();
        foreach ([
            'database/migrations/2026_12_30_100001_create_ai_providers_table.php',
            'database/migrations/2026_12_30_100002_create_ai_models_table.php',
            'database/migrations/2026_12_30_100003_create_ai_feature_routes_table.php',
            'database/migrations/2026_12_30_100004_create_ai_usage_logs_table.php',
            'database/migrations/2026_12_30_100005_create_ai_error_logs_table.php',
        ] as $migration) {
            Artisan::call('migrate', ['--path' => $migration, '--force' => true]);
        }

        Cache::flush();
        StubAIProvider::fakeUsing(null);
    }

    public function test_provider_encrypts_and_masks_credentials_without_exposing_secrets(): void
    {
        $provider = new AiProvider([
            'slug' => 'openai-main',
            'name' => 'OpenAI Main',
            'driver' => AiProvider::DRIVER_OPENAI,
            'base_url' => 'https://api.openai.com/v1',
            'is_active' => true,
        ]);
        $provider->setPlainApiKey('sk-test-secret-key-9876');
        $provider->setCustomHeaders(['X-Custom-Header' => 'tenant-val']);
        $provider->save();

        $fresh = AiProvider::findOrFail($provider->id);
        $this->assertNotSame('sk-test-secret-key-9876', $fresh->api_key_encrypted);
        $this->assertSame('sk-test-secret-key-9876', $fresh->getPlainApiKey());
        $this->assertSame('sk-t••••••••9876', $fresh->maskedApiKey());
        $this->assertSame(['X-Custom-Header' => 'tenant-val'], $fresh->getCustomHeaders());
        $this->assertArrayNotHasKey('api_key_encrypted', $fresh->toArray());
        $this->assertArrayNotHasKey('custom_headers_encrypted', $fresh->toArray());
    }

    public function test_openai_gemini_and_anthropic_adapters_normalize_requests_and_responses(): void
    {
        Http::fake([
            'https://api.openai.com/v1/chat/completions' => Http::response([
                'model' => 'gpt-4o-mini',
                'choices' => [[
                    'finish_reason' => 'tool_calls',
                    'message' => [
                        'content' => '',
                        'tool_calls' => [[
                            'id' => 'call_1',
                            'type' => 'function',
                            'function' => ['name' => 'get_sales_summary', 'arguments' => '{"period":"today"}'],
                        ]],
                    ],
                ]],
                'usage' => ['prompt_tokens' => 120, 'completion_tokens' => 30],
            ], 200),
            'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [['text' => 'Gemini verified reply']]],
                ]],
                'usageMetadata' => ['promptTokenCount' => 80, 'candidatesTokenCount' => 20],
            ], 200),
            'https://api.anthropic.com/v1/messages' => Http::response([
                'model' => 'claude-3-5-sonnet-latest',
                'stop_reason' => 'end_turn',
                'content' => [['type' => 'text', 'text' => 'Claude verified reply']],
                'usage' => ['input_tokens' => 100, 'output_tokens' => 25],
            ], 200),
        ]);

        $manager = app(AIProviderManager::class);

        $openai = $this->createProviderWithModel('openai-p', AiProvider::DRIVER_OPENAI, 'https://api.openai.com/v1', 'sk-openai-1234', 'gpt-4o-mini');
        $resOpenAI = $manager->make($openai['provider'])->chat(new AIRequestDTO(
            model: 'gpt-4o-mini',
            systemPrompt: 'System',
            messages: [['role' => 'user', 'content' => 'Sales today?']],
            tools: [['name' => 'get_sales_summary', 'description' => 'Sales', 'parameters' => ['type' => 'object']]],
        ));
        $this->assertTrue($resOpenAI->hasToolCalls());
        $this->assertSame('get_sales_summary', $resOpenAI->toolCalls[0]->name);
        $this->assertSame(['period' => 'today'], $resOpenAI->toolCalls[0]->arguments);
        $this->assertSame(120, $resOpenAI->tokensIn);

        $gemini = $this->createProviderWithModel('gemini-p', AiProvider::DRIVER_GEMINI, 'https://generativelanguage.googleapis.com/v1beta', 'AIzaTestKey12345', 'gemini-2.5-flash');
        $resGemini = $manager->make($gemini['provider'])->chat(new AIRequestDTO(
            model: 'gemini-2.5-flash',
            systemPrompt: 'System',
            messages: [['role' => 'user', 'content' => 'Hi']],
        ));
        $this->assertSame('Gemini verified reply', $resGemini->content);
        $this->assertSame(80, $resGemini->tokensIn);

        $claude = $this->createProviderWithModel('claude-p', AiProvider::DRIVER_ANTHROPIC, 'https://api.anthropic.com/v1', 'sk-ant-123456', 'claude-3-5-sonnet-latest');
        $resClaude = $manager->make($claude['provider'])->chat(new AIRequestDTO(
            model: 'claude-3-5-sonnet-latest',
            systemPrompt: 'System',
            messages: [['role' => 'user', 'content' => 'Hi']],
        ));
        $this->assertSame('Claude verified reply', $resClaude->content);
        $this->assertSame(25, $resClaude->tokensOut);

        Http::assertSent(fn ($req) => $req->hasHeader('x-goog-api-key', 'AIzaTestKey12345'));
        Http::assertSent(fn ($req) => $req->hasHeader('x-api-key', 'sk-ant-123456') && $req->hasHeader('anthropic-version', '2023-06-01'));
    }

    public function test_fallback_manager_routes_retries_falls_back_and_tracks_cost_and_errors(): void
    {
        $primary = $this->createProviderWithModel('openai-primary', AiProvider::DRIVER_OPENAI, 'https://api.openai.com/v1', 'sk-primary-1111', 'gpt-4o-mini', maxRetries: 1);
        $secondary = $this->createProviderWithModel('gemini-secondary', AiProvider::DRIVER_GEMINI, 'https://generativelanguage.googleapis.com/v1beta', 'AIzaSecondary2222', 'gemini-2.5-flash', inputCost: 0.15, outputCost: 0.60);

        AiFeatureRoute::create([
            'feature_key' => 'copilot_chat',
            'primary_model_id' => $primary['model']->id,
            'fallback_model_ids' => [$secondary['model']->id],
            'temperature' => 0.25,
            'max_tokens' => 1000,
            'streaming_enabled' => true,
            'is_active' => true,
        ]);

        Http::fake([
            'https://api.openai.com/v1/chat/completions' => Http::response(['error' => ['message' => 'Upstream down']], 503),
            'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => 'Fallback succeeded']]]]],
                'usageMetadata' => ['promptTokenCount' => 1000, 'candidatesTokenCount' => 500],
            ], 200),
        ]);

        $fallbackManager = app(AIFallbackManager::class);
        $response = $fallbackManager->dispatchChat(
            new AIRequestDTO(
                model: '',
                systemPrompt: 'Help',
                messages: [['role' => 'user', 'content' => 'Test fallback']],
                featureKey: 'copilot_chat',
            ),
            ['tenant_id' => 'tenant-abc', 'store_id' => 7, 'user_id' => 42]
        );

        $this->assertSame('Fallback succeeded', $response->content);
        $this->assertTrue($response->fallbackUsed);
        $this->assertSame('gemini', $response->provider);

        $this->assertSame(2, AiErrorLog::count()); // 2 attempts (0 + 1 retry)
        $successLog = AiUsageLog::where('status', AiUsageLog::STATUS_FALLBACK)->first();
        $this->assertNotNull($successLog);
        $this->assertSame('tenant-abc', $successLog->tenant_id);
        $this->assertSame(7, $successLog->store_id);
        $this->assertSame(42, $successLog->user_id);
        // 1000 * 0.15/1M + 500 * 0.60/1M = 0.00015 + 0.0003 = 0.00045
        $this->assertEqualsWithDelta(0.00045, $successLog->estimated_cost_usd, 0.000001);
    }

    public function test_tool_unsupported_400_retries_cleanly_without_tools(): void
    {
        $groq = $this->createProviderWithModel('groq-compat', AiProvider::DRIVER_OPENAI_COMPATIBLE, 'https://api.groq.com/openai/v1', 'gsk_test1234', 'llama-3.3-70b-versatile');

        AiFeatureRoute::create([
            'feature_key' => 'copilot_chat',
            'primary_model_id' => $groq['model']->id,
            'fallback_model_ids' => [],
            'is_active' => true,
        ]);

        Http::fakeSequence('https://api.groq.com/openai/v1/chat/completions')
            ->push(['error' => ['message' => 'This model does not support tool use']], 400)
            ->push([
                'model' => 'llama-3.3-70b-versatile',
                'choices' => [['message' => ['content' => 'Answered without tools']]],
                'usage' => ['prompt_tokens' => 40, 'completion_tokens' => 10],
            ], 200);

        $res = app(AIFallbackManager::class)->dispatchChat(new AIRequestDTO(
            model: '',
            systemPrompt: 'Sys',
            messages: [['role' => 'user', 'content' => 'Hello']],
            tools: [['name' => 'get_sales_summary', 'description' => 'Sales', 'parameters' => ['type' => 'object']]],
            featureKey: 'copilot_chat',
        ));

        $this->assertSame('Answered without tools', $res->content);
        $this->assertTrue($res->fallbackUsed);
    }

    public function test_auth_failure_degrades_provider_and_opens_circuit_breaker(): void
    {
        $bad = $this->createProviderWithModel('bad-openai', AiProvider::DRIVER_OPENAI, 'https://api.openai.com/v1', 'sk-invalid-key', 'gpt-4o-mini', maxRetries: 2);

        AiFeatureRoute::create([
            'feature_key' => 'copilot_chat',
            'primary_model_id' => $bad['model']->id,
            'fallback_model_ids' => [],
            'is_active' => true,
        ]);

        Http::fake([
            'https://api.openai.com/v1/chat/completions' => Http::response(['error' => ['message' => 'Incorrect API key provided']], 401),
        ]);

        try {
            app(AIFallbackManager::class)->dispatchChat(new AIRequestDTO(
                model: '',
                systemPrompt: 'Sys',
                messages: [['role' => 'user', 'content' => 'Hi']],
                featureKey: 'copilot_chat',
            ));
            $this->fail('Expected AIProviderException on 401');
        } catch (AIProviderException $e) {
            $this->assertSame(401, $e->httpStatus);
        }

        // Only 1 HTTP attempt (401 must fail fast, never retry 2 more times)
        Http::assertSentCount(1);
        $this->assertSame('degraded', $bad['provider']->fresh()->health_status);
        $this->assertTrue((bool) Cache::get('ai_cb_open:' . $bad['provider']->id));
    }

    public function test_stub_provider_supports_bangla_english_and_streaming_chunks(): void
    {
        $chunks = [];
        $stub = new StubAIProvider();
        $res = $stub->stream(
            new AIRequestDTO(
                model: 'stub-copilot',
                systemPrompt: 'Sys',
                messages: [['role' => 'user', 'content' => 'আজকের বিক্রি কত?']],
            ),
            function (string $delta) use (&$chunks) {
                $chunks[] = $delta;
            }
        );

        $this->assertNotEmpty($chunks);
        $this->assertSame(implode('', $chunks), $res->content);
        $this->assertStringContainsString('স্টকমেট', $res->content);
    }

    public function test_default_seeder_is_idempotent_and_seeds_disabled_providers(): void
    {
        $this->seed(AiProviderDefaultsSeeder::class);
        $this->seed(AiProviderDefaultsSeeder::class);

        $this->assertSame(4, AiProvider::count());
        $this->assertSame(0, AiProvider::where('is_active', true)->count());
        $this->assertSame(11, AiModel::count());
        $this->assertSame(8, AiFeatureRoute::count());
    }

    /**
     * @return array{provider: AiProvider, model: AiModel}
     */
    private function createProviderWithModel(
        string $slug,
        string $driver,
        string $baseUrl,
        string $apiKey,
        string $modelKey,
        int $maxRetries = 0,
        float $inputCost = 0.15,
        float $outputCost = 0.60,
    ): array {
        $provider = new AiProvider([
            'slug' => $slug,
            'name' => strtoupper($slug),
            'driver' => $driver,
            'base_url' => $baseUrl,
            'timeout_seconds' => 15,
            'max_retries' => $maxRetries,
            'is_active' => true,
            'is_default' => true,
        ]);
        $provider->setPlainApiKey($apiKey);
        $provider->save();

        $model = AiModel::create([
            'ai_provider_id' => $provider->id,
            'model_key' => $modelKey,
            'display_name' => $modelKey,
            'capabilities' => ['chat', 'streaming', 'tools'],
            'input_cost_per_1m' => $inputCost,
            'output_cost_per_1m' => $outputCost,
            'is_active' => true,
            'is_default' => true,
        ]);

        return ['provider' => $provider, 'model' => $model];
    }
}
