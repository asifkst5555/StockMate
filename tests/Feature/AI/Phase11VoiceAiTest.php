<?php

namespace Tests\Feature\AI;

use App\Models\AI\AiFeatureRoute;
use App\Models\AI\AiModel;
use App\Models\AI\AiProvider;
use App\Models\AI\AiUsageLog;
use App\Services\AI\Voice\StubVoiceProvider;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\AI\Concerns\BuildsAiTenantTestSchema;
use Tests\TestCase;

class Phase11VoiceAiTest extends TestCase
{
    use BuildsAiTenantTestSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAiTenantSchema();
        $this->seedStubAiProvider('voice_stt');
        $this->seedStubAiProvider('voice_tts');
        StubVoiceProvider::fakeSttUsing(null);
        StubVoiceProvider::fakeTtsUsing(null);
    }

    protected function tearDown(): void
    {
        StubVoiceProvider::fakeSttUsing(null);
        StubVoiceProvider::fakeTtsUsing(null);
        parent::tearDown();
    }

    public function test_voice_endpoints_require_ai_voice_entitlement(): void
    {
        $tenantCopilotOnly = $this->createTenantWithAiPlan('novoice', ['ai_copilot']);
        Sanctum::actingAs($tenantCopilotOnly['owner']);

        $file = UploadedFile::fake()->create('voice.webm', 32, 'audio/webm');
        $this->post('/api/ai/voice/transcribe', ['audio' => $file])->assertStatus(403);
        $this->postJson('/api/ai/voice/synthesize', ['text' => 'Hello'])->assertStatus(403);
    }

    public function test_bangla_and_english_voice_transcription_and_tts_work_with_stub_and_log_usage(): void
    {
        $tenantVoice = $this->createTenantWithAiPlan('alpha', ['ai_copilot', 'ai_voice']);
        Sanctum::actingAs($tenantVoice['owner']);

        // Bangla STT
        $fileBn = UploadedFile::fake()->create('bn.webm', 64, 'audio/webm');
        $resBn = $this->post('/api/ai/voice/transcribe', [
            'audio' => $fileBn,
            'language' => 'bn',
        ])->assertStatus(200);
        $this->assertSame('bn', $resBn->json('data.language'));
        $this->assertStringContainsString('বিক্রি', $resBn->json('data.text'));

        // English STT
        $fileEn = UploadedFile::fake()->create('en.webm', 64, 'audio/webm');
        $resEn = $this->post('/api/ai/voice/transcribe', [
            'audio' => $fileEn,
            'language' => 'en',
        ])->assertStatus(200);
        $this->assertSame('en', $resEn->json('data.language'));

        // Bangla auto-detected TTS
        $ttsRes = $this->postJson('/api/ai/voice/synthesize', [
            'text' => 'আজকের বিক্রি খুব ভালো।',
            'language' => 'auto',
        ])->assertStatus(200);
        $ttsRes->assertHeader('X-AI-Language', 'bn');
        $ttsRes->assertHeader('Content-Type', 'audio/mpeg');
        $this->assertNotEmpty($ttsRes->getContent());

        // Usage logs recorded for STT + TTS
        $this->assertSame(2, AiUsageLog::where('tenant_id', $tenantVoice['tenant_id'])->where('feature_key', 'voice_stt')->count());
        $this->assertSame(1, AiUsageLog::where('tenant_id', $tenantVoice['tenant_id'])->where('feature_key', 'voice_tts')->count());
    }

    public function test_openai_and_google_voice_providers_work_over_mocked_http_transport(): void
    {
        $tenantVoice = $this->createTenantWithAiPlan('alpha', ['ai_copilot', 'ai_voice']);
        Sanctum::actingAs($tenantVoice['owner']);

        // Configure Groq/OpenAI Whisper STT + Google TTS
        $openai = AiProvider::create([
            'slug' => 'openai-voice',
            'name' => 'OpenAI Voice',
            'driver' => AiProvider::DRIVER_OPENAI,
            'base_url' => 'https://api.openai.com/v1',
            'is_active' => true,
            'priority' => 0,
        ]);
        $openai->setPlainApiKey('sk-voice-test-1234');
        $openai->save();
        $whisper = AiModel::create([
            'ai_provider_id' => $openai->id,
            'model_key' => 'whisper-1',
            'display_name' => 'Whisper',
            'capability' => 'stt',
            'is_active' => true,
        ]);

        $google = AiProvider::create([
            'slug' => 'google-voice',
            'name' => 'Google Voice',
            'driver' => AiProvider::DRIVER_GEMINI,
            'base_url' => 'https://generativelanguage.googleapis.com/v1beta',
            'is_active' => true,
            'priority' => 0,
        ]);
        $google->setPlainApiKey('AIza-test-voice-1234');
        $google->save();
        $gTts = AiModel::create([
            'ai_provider_id' => $google->id,
            'model_key' => 'bn-IN-Standard-A',
            'display_name' => 'Google Bangla TTS',
            'capability' => 'tts',
            'is_active' => true,
        ]);

        AiFeatureRoute::updateOrCreate(['feature_key' => 'voice_stt'], ['primary_model_id' => $whisper->id, 'is_enabled' => true]);
        AiFeatureRoute::updateOrCreate(['feature_key' => 'voice_tts'], ['primary_model_id' => $gTts->id, 'is_enabled' => true]);

        Http::fake([
            'https://api.openai.com/v1/audio/transcriptions' => Http::response([
                'text' => 'আমার স্টকের অবস্থা দেখাও',
                'language' => 'bn',
                'duration' => 3.2,
            ], 200),
            'https://texttospeech.googleapis.com/v1/text:synthesize*' => Http::response([
                'audioContent' => base64_encode('FAKE_MP3_BINARY_DATA'),
            ], 200),
        ]);

        $file = UploadedFile::fake()->create('bn-live.webm', 64, 'audio/webm');
        $this->post('/api/ai/voice/transcribe', ['audio' => $file, 'language' => 'bn'])
            ->assertStatus(200)
            ->assertJsonPath('data.provider', 'openai-voice')
            ->assertJsonPath('data.text', 'আমার স্টকের অবস্থা দেখাও');

        $tts = $this->postJson('/api/ai/voice/synthesize', ['text' => 'আপনার স্টক ভালো আছে', 'language' => 'bn'])
            ->assertStatus(200);
        $this->assertSame('FAKE_MP3_BINARY_DATA', $tts->getContent());
    }

    public function test_gemini_voice_stt_and_tts_and_live_session_security_and_limits(): void
    {
        $tenantA = $this->createTenantWithAiPlan('alpha', ['ai_copilot', 'ai_voice', 'ai_actions']);
        $tenantB = $this->createTenantWithAiPlan('beta', ['ai_copilot', 'ai_voice']);

        $gemini = AiProvider::create([
            'slug' => 'gemini-voice-ai',
            'name' => 'Google Gemini Voice',
            'driver' => AiProvider::DRIVER_GEMINI,
            'base_url' => 'https://generativelanguage.googleapis.com/v1beta',
            'is_active' => true,
            'is_default' => false,
        ]);
        $gemini->setPlainApiKey('AIzaGeminiTestVoiceKey9999');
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
        $liveModel = AiModel::create([
            'ai_provider_id' => $gemini->id,
            'model_key' => 'gemini-2.5-flash-native-audio-latest',
            'display_name' => 'Gemini Live Native Audio',
            'capabilities' => ['live_voice'],
            'is_active' => true,
        ]);

        AiFeatureRoute::updateOrCreate(['feature_key' => 'voice_stt'], ['primary_model_id' => $sttModel->id, 'is_active' => true]);
        AiFeatureRoute::updateOrCreate(['feature_key' => 'voice_tts'], ['primary_model_id' => $ttsModel->id, 'is_active' => true]);
        AiFeatureRoute::updateOrCreate(['feature_key' => 'voice_live'], ['primary_model_id' => $liveModel->id, 'is_active' => true]);

        $rawPcm = str_repeat("\x01\x00", 800);
        Http::fake([
            'https://generativelanguage.googleapis.com/v1beta/models/gemini-3.5-flash-lite:generateContent' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [['text' => json_encode(['text' => 'Show today sales', 'language' => 'en'])]]],
                ]],
            ], 200),
            'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash-preview-tts:generateContent' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [['inlineData' => ['mimeType' => 'audio/L16;codec=pcm;rate=24000', 'data' => base64_encode($rawPcm)]]]],
                ]],
            ], 200),
            'https://generativelanguage.googleapis.com/v1alpha/auth_tokens' => Http::response([
                'name' => 'auth_tokens/ephemeral-test-token-123',
            ], 200),
        ]);

        Sanctum::actingAs($tenantA['owner']);

        // Reject 0-byte empty file cleanly
        $emptyFile = UploadedFile::fake()->create('empty.webm', 0, 'audio/webm');
        $this->post('/api/ai/voice/transcribe', ['audio' => $emptyFile])->assertStatus(422);

        // Gemini STT
        $validFile = UploadedFile::fake()->createWithContent('speech.webm', str_repeat('WEBM_AUDIO', 20));
        $this->post('/api/ai/voice/transcribe', ['audio' => $validFile, 'language' => 'en'])
            ->assertStatus(200)
            ->assertJsonPath('data.provider', 'gemini-voice-ai')
            ->assertJsonPath('data.text', 'Show today sales');

        // Gemini TTS returns valid RIFF WAVE binary
        $ttsResp = $this->postJson('/api/ai/voice/synthesize', ['text' => 'Hello StockMate', 'language' => 'en'])
            ->assertStatus(200);
        $this->assertStringStartsWith('RIFF', $ttsResp->getContent());
        $ttsResp->assertHeader('Content-Type', 'audio/wav');

        // Live Voice session start (ephemeral token only — never master key!)
        config(['ai.voice.max_concurrent_sessions' => 1]);
        $liveRes = $this->postJson('/api/ai/voice/live/session', ['language' => 'auto'])
            ->assertStatus(200)
            ->assertJsonPath('data.ephemeral_token', 'auth_tokens/ephemeral-test-token-123');
        $this->assertStringNotContainsString('AIzaGeminiTestVoiceKey9999', $liveRes->getContent());

        $sessionId = $liveRes->json('data.session_id');

        // Concurrent session cap enforced (429) while slot active
        $this->postJson('/api/ai/voice/live/session', ['language' => 'en'])->assertStatus(429);

        // Cross-tenant hijack blocked (403)
        Sanctum::actingAs($tenantB['owner']);
        $this->postJson("/api/ai/voice/live/session/{$sessionId}/tool-call", ['tool_name' => 'get_sales_summary'])
            ->assertStatus(403);
        $this->postJson("/api/ai/voice/live/session/{$sessionId}/end", [])
            ->assertStatus(403);

        // Owner executes confirmation-gated draft tool cleanly via Live Voice and closes session (freeing slot)
        Sanctum::actingAs($tenantA['owner']);
        $this->postJson("/api/ai/voice/live/session/{$sessionId}/tool-call", [
            'tool_name' => 'propose_product_draft',
            'arguments' => ['name' => 'Live Voice Green Tea', 'product_price' => 250, 'product_cost' => 150],
        ])
            ->assertStatus(200)
            ->assertJsonPath('data.ok', true)
            ->assertJsonPath('data.action_proposal.action_type', 'create_product_draft');

        $this->postJson("/api/ai/voice/live/session/{$sessionId}/end", [
            'duration_seconds' => 14,
            'turns' => [
                ['role' => 'user', 'content' => 'আজকের বিক্রি দেখাও'],
                ['role' => 'assistant', 'content' => 'আজকের বিক্রি সফলভাবে যাচাই করা হয়েছে।'],
            ],
        ])->assertStatus(200)->assertJsonPath('data.already_ended', false);

        // Idempotent second end + slot reusable
        $this->postJson("/api/ai/voice/live/session/{$sessionId}/end", [])->assertStatus(200)->assertJsonPath('data.already_ended', true);
        $this->postJson('/api/ai/voice/live/session', ['language' => 'bn'])->assertStatus(200);
    }
}
