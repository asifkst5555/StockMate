<?php

namespace Database\Seeders;

use App\Models\AI\AiAgentConfig;
use App\Models\AI\AiFeatureRoute;
use App\Models\AI\AiModel;
use App\Models\AI\AiProvider;
use App\Services\AI\Agents\AgentRegistry;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;

class AiProviderDefaultsSeeder extends Seeder
{
    public function run(): void
    {
        $openai = AiProvider::updateOrCreate(
            ['slug' => 'openai'],
            [
                'name' => 'OpenAI',
                'driver' => AiProvider::DRIVER_OPENAI,
                'base_url' => 'https://api.openai.com/v1',
                'timeout_seconds' => 30,
                'max_retries' => 1,
                'is_active' => false,
                'is_default' => false,
                'health_status' => 'untested',
            ]
        );

        $gemini = AiProvider::updateOrCreate(
            ['slug' => 'gemini'],
            [
                'name' => 'Google Gemini',
                'driver' => AiProvider::DRIVER_GEMINI,
                'base_url' => 'https://generativelanguage.googleapis.com/v1beta',
                'timeout_seconds' => 30,
                'max_retries' => 1,
                'is_active' => false,
                'is_default' => false,
                'health_status' => 'untested',
            ]
        );

        $anthropic = AiProvider::updateOrCreate(
            ['slug' => 'anthropic'],
            [
                'name' => 'Anthropic Claude',
                'driver' => AiProvider::DRIVER_ANTHROPIC,
                'base_url' => 'https://api.anthropic.com/v1',
                'timeout_seconds' => 35,
                'max_retries' => 1,
                'is_active' => false,
                'is_default' => false,
                'health_status' => 'untested',
            ]
        );

        $groq = AiProvider::updateOrCreate(
            ['slug' => 'groq'],
            [
                'name' => 'Groq (OpenAI Compatible)',
                'driver' => AiProvider::DRIVER_OPENAI_COMPATIBLE,
                'base_url' => 'https://api.groq.com/openai/v1',
                'timeout_seconds' => 25,
                'max_retries' => 1,
                'is_active' => false,
                'is_default' => false,
                'health_status' => 'untested',
            ]
        );

        $gpt4oMini = AiModel::updateOrCreate(
            ['ai_provider_id' => $openai->id, 'model_key' => 'gpt-4o-mini'],
            [
                'display_name' => 'GPT-4o Mini',
                'capabilities' => ['chat', 'streaming', 'tools', 'json_mode'],
                'context_window' => 128000,
                'max_output_tokens' => 4096,
                'input_cost_per_1m' => 0.15,
                'output_cost_per_1m' => 0.60,
                'is_active' => true,
                'is_default' => true,
                'sort_order' => 10,
            ]
        );

        AiModel::updateOrCreate(
            ['ai_provider_id' => $openai->id, 'model_key' => 'gpt-4.1-mini'],
            [
                'display_name' => 'GPT-4.1 Mini',
                'capabilities' => ['chat', 'streaming', 'tools', 'json_mode'],
                'context_window' => 128000,
                'max_output_tokens' => 8192,
                'input_cost_per_1m' => 0.40,
                'output_cost_per_1m' => 1.60,
                'is_active' => true,
                'is_default' => false,
                'sort_order' => 20,
            ]
        );

        $sttOpenAI = AiModel::updateOrCreate(
            ['ai_provider_id' => $openai->id, 'model_key' => 'gpt-4o-mini-transcribe'],
            [
                'display_name' => 'OpenAI Transcribe (STT)',
                'capabilities' => ['stt'],
                'context_window' => 0,
                'max_output_tokens' => 0,
                'audio_input_cost_per_min' => 0.003,
                'is_active' => true,
                'sort_order' => 30,
            ]
        );

        $ttsOpenAI = AiModel::updateOrCreate(
            ['ai_provider_id' => $openai->id, 'model_key' => 'gpt-4o-mini-tts'],
            [
                'display_name' => 'OpenAI Mini TTS',
                'capabilities' => ['tts'],
                'context_window' => 0,
                'max_output_tokens' => 0,
                'audio_output_cost_per_1k_chars' => 0.015,
                'is_active' => true,
                'sort_order' => 40,
            ]
        );

        // Retire legacy Gemini 2.5 Flash if previously seeded
        AiModel::where('ai_provider_id', $gemini->id)
            ->where('model_key', 'gemini-2.5-flash')
            ->update(['is_active' => false, 'is_default' => false]);

        $geminiFlashLite = AiModel::updateOrCreate(
            ['ai_provider_id' => $gemini->id, 'model_key' => 'gemini-3.5-flash-lite'],
            [
                'display_name' => 'Gemini 3.5 Flash Lite',
                'capabilities' => ['chat', 'streaming', 'tools', 'json_mode', 'stt'],
                'context_window' => 1000000,
                'max_output_tokens' => 8192,
                'input_cost_per_1m' => 0.10,
                'output_cost_per_1m' => 0.40,
                'audio_input_cost_per_min' => 0.002,
                'is_active' => true,
                'is_default' => true,
                'sort_order' => 0,
            ]
        );

        $geminiAltFlashLite = AiModel::updateOrCreate(
            ['ai_provider_id' => $gemini->id, 'model_key' => 'gemini-3.1-flash-lite'],
            [
                'display_name' => 'Gemini 3.1 Flash Lite',
                'capabilities' => ['chat', 'streaming', 'tools', 'json_mode', 'stt'],
                'context_window' => 1000000,
                'max_output_tokens' => 8192,
                'input_cost_per_1m' => 0.10,
                'output_cost_per_1m' => 0.40,
                'audio_input_cost_per_min' => 0.002,
                'is_active' => true,
                'is_default' => false,
                'sort_order' => 10,
            ]
        );

        $geminiTts = AiModel::updateOrCreate(
            ['ai_provider_id' => $gemini->id, 'model_key' => 'gemini-2.5-flash-preview-tts'],
            [
                'display_name' => 'Gemini 2.5 Flash TTS',
                'capabilities' => ['tts'],
                'context_window' => 8192,
                'max_output_tokens' => 0,
                'audio_output_cost_per_1k_chars' => 0.004,
                'is_active' => true,
                'is_default' => false,
                'sort_order' => 20,
            ]
        );

        $geminiLive = AiModel::updateOrCreate(
            ['ai_provider_id' => $gemini->id, 'model_key' => 'gemini-2.5-flash-native-audio-latest'],
            [
                'display_name' => 'Gemini Live Native Audio',
                'capabilities' => ['live_voice'],
                'context_window' => 128000,
                'max_output_tokens' => 8192,
                'audio_input_cost_per_min' => 0.006,
                'audio_output_cost_per_1k_chars' => 0.010,
                'is_active' => true,
                'is_default' => false,
                'sort_order' => 30,
            ]
        );

        $claudeSonnet = AiModel::updateOrCreate(
            ['ai_provider_id' => $anthropic->id, 'model_key' => 'claude-3-5-sonnet-latest'],
            [
                'display_name' => 'Claude 3.5 Sonnet',
                'capabilities' => ['chat', 'streaming', 'tools'],
                'context_window' => 200000,
                'max_output_tokens' => 4096,
                'input_cost_per_1m' => 3.00,
                'output_cost_per_1m' => 15.00,
                'is_active' => true,
                'sort_order' => 10,
            ]
        );

        AiModel::updateOrCreate(
            ['ai_provider_id' => $groq->id, 'model_key' => 'llama-3.3-70b-versatile'],
            [
                'display_name' => 'Groq Llama 3.3 70B',
                'capabilities' => ['chat', 'streaming', 'tools'],
                'context_window' => 128000,
                'max_output_tokens' => 4096,
                'input_cost_per_1m' => 0.59,
                'output_cost_per_1m' => 0.79,
                'is_active' => true,
                'sort_order' => 10,
            ]
        );

        $groqWhisper = AiModel::updateOrCreate(
            ['ai_provider_id' => $groq->id, 'model_key' => 'whisper-large-v3-turbo'],
            [
                'display_name' => 'Groq Whisper Large v3 Turbo (STT)',
                'capabilities' => ['stt'],
                'context_window' => 0,
                'max_output_tokens' => 0,
                'audio_input_cost_per_min' => 0.00067,
                'is_active' => true,
                'sort_order' => 20,
            ]
        );

        $defaultRoutes = [
            'copilot_chat' => [$geminiFlashLite->id, [$geminiAltFlashLite->id, $gpt4oMini->id], 0.30, 1200, true],
            'analytics_reasoning' => [$geminiFlashLite->id, [$geminiAltFlashLite->id, $claudeSonnet->id, $gpt4oMini->id], 0.20, 1600, true],
            'report_summary' => [$geminiFlashLite->id, [$geminiAltFlashLite->id, $gpt4oMini->id], 0.20, 1500, true],
            'draft_generation' => [$geminiFlashLite->id, [$geminiAltFlashLite->id, $gpt4oMini->id], 0.15, 1200, false],
            'summarization' => [$geminiFlashLite->id, [$geminiAltFlashLite->id, $gpt4oMini->id], 0.10, 600, false],
            'voice_stt' => [$geminiFlashLite->id, [$geminiAltFlashLite->id, $sttOpenAI->id, $groqWhisper->id], 0.00, 0, false],
            'voice_tts' => [$geminiTts->id, [$ttsOpenAI->id], 0.00, 0, false],
            'voice_live' => [$geminiLive->id, [], 0.30, 1200, true],
        ];

        foreach ($defaultRoutes as $key => [$primaryId, $fallbacks, $temp, $maxTokens, $streaming]) {
            AiFeatureRoute::updateOrCreate(
                ['feature_key' => $key],
                [
                    'primary_model_id' => $primaryId,
                    'fallback_model_ids' => $fallbacks,
                    'temperature' => $temp,
                    'max_tokens' => $maxTokens,
                    'streaming_enabled' => $streaming,
                    'is_active' => true,
                ]
            );
        }

        if (Schema::hasTable('ai_agent_configs')) {
            $sortOrder = 1;
            foreach (AgentRegistry::DEFAULT_AGENTS as $agentKey => $agentMeta) {
                AiAgentConfig::updateOrCreate(
                    ['agent_key' => $agentKey],
                    [
                        'name' => $agentMeta['name'],
                        'description' => $agentMeta['description'],
                        'allowed_tools' => $agentMeta['allowed_tools'],
                        'is_active' => true,
                        'sort_order' => $sortOrder++,
                    ]
                );
            }
        }
    }
}
