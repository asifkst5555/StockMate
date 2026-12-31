<?php

namespace App\Http\Controllers\Sadmin\AI;

use App\Http\Controllers\AppBaseController;
use App\Models\AI\AiFeatureRoute;
use App\Models\AI\AiModel;
use App\Models\SadminSetting;
use App\Services\AI\Voice\GeminiVoiceProvider;
use App\Services\Saas\ModuleRegistryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AiRoutingController extends AppBaseController
{
    private const BOOLEAN_KEYS = [
        'ai_copilot_enabled',
        'ai_streaming_enabled',
        'ai_voice_enabled',
        'ai_live_voice_enabled',
        'ai_voice_auto_play_default',
        'ai_security_redaction_enabled',
    ];

    private const GLOBAL_KEYS = [
        'ai_copilot_enabled' => '1',
        'ai_default_language' => 'auto',
        'ai_default_tone' => 'professional',
        'ai_default_temperature' => '0.3',
        'ai_default_max_tokens' => '1200',
        'ai_default_timeout' => '30',
        'ai_streaming_enabled' => '1',
        'ai_voice_enabled' => '1',
        'ai_live_voice_enabled' => '1',
        'ai_voice_default_language' => 'auto',
        'ai_voice_default_voice' => 'Kore',
        'ai_voice_speaking_speed' => '1.0',
        'ai_voice_max_seconds' => '60',
        'ai_voice_max_audio_kb' => '10240',
        'ai_voice_max_tts_chars' => '1500',
        'ai_voice_max_session_seconds' => '300',
        'ai_voice_max_concurrent_sessions' => '100',
        'ai_voice_auto_play_default' => '0',
        'ai_security_max_input_chars' => '4000',
        'ai_security_max_tool_hops' => '5',
        'ai_security_chat_rate_limit' => '20',
        'ai_security_retention_days' => '90',
        'ai_security_redaction_enabled' => '1',
        'ai_security_action_ttl_minutes' => '15',
    ];

    public function __construct(private readonly ModuleRegistryService $auditService)
    {
    }

    public function index(): JsonResponse
    {
        $routes = AiFeatureRoute::with(['primaryModel.provider:id,name,driver'])
            ->orderBy('feature_key')
            ->get();

        $stored = SadminSetting::whereIn('key', array_keys(self::GLOBAL_KEYS))
            ->pluck('value', 'key')
            ->all();

        $settings = array_merge(self::GLOBAL_KEYS, $stored);

        return $this->sendResponse([
            'routes' => $routes,
            'settings' => $settings,
            'setting_definitions' => $this->settingDefinitions(),
            'feature_keys' => config('ai.feature_keys', []),
        ], 'AI routing and global settings retrieved successfully.');
    }

    public function updateRoute(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'feature_key' => ['required', 'string', 'max:64'],
            'primary_model_id' => ['nullable', 'integer', 'exists:ai_models,id'],
            'fallback_model_ids' => ['nullable', 'array'],
            'fallback_model_ids.*' => ['integer', 'exists:ai_models,id'],
            'temperature' => ['nullable', 'numeric', 'min:0', 'max:1'],
            'max_tokens' => ['nullable', 'integer', 'min:64', 'max:32000'],
            'streaming_enabled' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $fallbackIds = array_values(array_unique(array_map('intval', $validated['fallback_model_ids'] ?? [])));
        $checkIds = array_values(array_unique(array_filter([
            $validated['primary_model_id'] ?? null,
            ...$fallbackIds,
        ])));

        if (! empty($checkIds)) {
            $deprecated = config('ai.deprecated_models', []);
            $models = AiModel::whereIn('id', $checkIds)->get();
            foreach ($models as $model) {
                if (isset($deprecated[$model->model_key])) {
                    return $this->sendError(
                        sprintf('Cannot route %s to deprecated model "%s": %s', $validated['feature_key'], $model->model_key, (string) $deprecated[$model->model_key]),
                        422
                    );
                }
                if (! $model->is_active && ($validated['is_active'] ?? true)) {
                    return $this->sendError(
                        sprintf('Cannot route %s to inactive model "%s". Activate a supported model first.', $validated['feature_key'], $model->model_key),
                        422
                    );
                }
            }
        }

        $route = AiFeatureRoute::updateOrCreate(
            ['feature_key' => $validated['feature_key']],
            [
                'primary_model_id' => $validated['primary_model_id'] ?? null,
                'fallback_model_ids' => $fallbackIds,
                'temperature' => $validated['temperature'] ?? 0.30,
                'max_tokens' => $validated['max_tokens'] ?? 1200,
                'streaming_enabled' => $validated['streaming_enabled'] ?? true,
                'is_active' => $validated['is_active'] ?? true,
            ]
        );

        $this->auditService->logAudit(
            $request->user(),
            'ai_feature_route_updated',
            'ai_feature_route',
            $route->feature_key,
            null,
            $route->toArray(),
            null,
            $request->ip()
        );

        return $this->sendResponse($route->fresh('primaryModel.provider:id,name,driver'), 'Feature route updated successfully.');
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $allowedKeys = array_keys(self::GLOBAL_KEYS);
        $booleanValues = ['0', '1', 0, 1, true, false, 'true', 'false'];

        $validated = $request->validate([
            'settings' => ['required', 'array'],
            'settings.ai_copilot_enabled' => ['sometimes', Rule::in($booleanValues)],
            'settings.ai_streaming_enabled' => ['sometimes', Rule::in($booleanValues)],
            'settings.ai_voice_enabled' => ['sometimes', Rule::in($booleanValues)],
            'settings.ai_live_voice_enabled' => ['sometimes', Rule::in($booleanValues)],
            'settings.ai_voice_auto_play_default' => ['sometimes', Rule::in($booleanValues)],
            'settings.ai_security_redaction_enabled' => ['sometimes', Rule::in($booleanValues)],
            'settings.ai_default_language' => ['sometimes', 'string', Rule::in(['auto', 'en', 'bn'])],
            'settings.ai_default_tone' => ['sometimes', 'string', Rule::in(['professional', 'friendly', 'concise'])],
            'settings.ai_default_temperature' => ['sometimes', 'numeric', 'min:0', 'max:1'],
            'settings.ai_default_max_tokens' => ['sometimes', 'integer', 'min:64', 'max:8192'],
            'settings.ai_default_timeout' => ['sometimes', 'integer', 'min:5', 'max:120'],
            'settings.ai_voice_default_language' => ['sometimes', 'string', Rule::in(['auto', 'en', 'bn'])],
            'settings.ai_voice_default_voice' => ['sometimes', 'string', Rule::in(GeminiVoiceProvider::PREBUILT_VOICES)],
            'settings.ai_voice_speaking_speed' => ['sometimes', 'numeric', 'min:0.5', 'max:2.0'],
            'settings.ai_voice_max_seconds' => ['sometimes', 'integer', 'min:5', 'max:300'],
            'settings.ai_voice_max_audio_kb' => ['sometimes', 'integer', 'min:256', 'max:20480'],
            'settings.ai_voice_max_tts_chars' => ['sometimes', 'integer', 'min:100', 'max:4000'],
            'settings.ai_voice_max_session_seconds' => ['sometimes', 'integer', 'min:30', 'max:1800'],
            'settings.ai_voice_max_concurrent_sessions' => ['sometimes', 'integer', 'min:1', 'max:500'],
            'settings.ai_security_max_input_chars' => ['sometimes', 'integer', 'min:200', 'max:32000'],
            'settings.ai_security_max_tool_hops' => ['sometimes', 'integer', 'min:1', 'max:10'],
            'settings.ai_security_chat_rate_limit' => ['sometimes', 'integer', 'min:5', 'max:500'],
            'settings.ai_security_retention_days' => ['sometimes', 'integer', 'min:1', 'max:3650'],
            'settings.ai_security_action_ttl_minutes' => ['sometimes', 'integer', 'min:5', 'max:1440'],
        ]);

        $updated = [];
        foreach ($validated['settings'] as $key => $val) {
            if (! in_array($key, $allowedKeys, true)) {
                continue;
            }
            if (in_array($key, self::BOOLEAN_KEYS, true)) {
                $normalized = in_array(strtolower((string) $val), ['1', 'true'], true) || $val === true || $val === 1 ? '1' : '0';
            } else {
                $normalized = trim((string) $val);
            }
            SadminSetting::updateOrCreate(['key' => $key], ['value' => $normalized]);
            $updated[$key] = $normalized;
        }

        \App\Services\AI\Config\AIConfigurationService::flushRequestCache();

        $this->auditService->logAudit(
            $request->user(),
            'ai_global_settings_updated',
            'sadmin_setting',
            'ai_settings',
            null,
            $updated,
            null,
            $request->ip()
        );

        return $this->index();
    }

    /**
     * Describe supported global AI settings, bounds, and defaults for UI validation and hints.
     *
     * @return array<string, array<string, mixed>>
     */
    private function settingDefinitions(): array
    {
        return [
            'ai_default_language' => [
                'label' => 'Default Copilot Language',
                'description' => 'Default text language when a store has not set its own preference (auto, en, bn).',
                'default' => 'auto',
                'options' => ['auto', 'en', 'bn'],
            ],
            'ai_default_tone' => [
                'label' => 'Default Response Tone',
                'description' => 'Default assistant communication style when a store has not set an override.',
                'default' => 'professional',
                'options' => ['professional', 'friendly', 'concise'],
            ],
            'ai_default_temperature' => [
                'label' => 'Default Temperature',
                'description' => 'Response creativity for general assistant calls (0.0 deterministic – 1.0 creative).',
                'default' => '0.3',
                'min' => 0,
                'max' => 1,
            ],
            'ai_default_max_tokens' => [
                'label' => 'Default Max Output Tokens',
                'description' => 'Upper token cap per Copilot reply (64–8192).',
                'default' => '1200',
                'min' => 64,
                'max' => 8192,
            ],
            'ai_default_timeout' => [
                'label' => 'Provider Timeout (sec)',
                'description' => 'HTTP request timeout per provider turn (5–120 seconds).',
                'default' => '30',
                'min' => 5,
                'max' => 120,
            ],
            'ai_voice_default_language' => [
                'label' => 'Default Voice Language',
                'description' => 'Default STT/TTS/Live Voice language preference (auto, en, bn).',
                'default' => 'auto',
                'options' => ['auto', 'en', 'bn'],
            ],
            'ai_voice_default_voice' => [
                'label' => 'Default Voice Preset',
                'description' => 'Prebuilt voice profile for Gemini TTS and Live Voice.',
                'default' => 'Kore',
                'options' => GeminiVoiceProvider::PREBUILT_VOICES,
            ],
            'ai_voice_speaking_speed' => [
                'label' => 'Speaking Speed',
                'description' => 'Playback rate multiplier for synthesized voice replies (0.5x–2.0x).',
                'default' => '1.0',
                'min' => 0.5,
                'max' => 2.0,
            ],
            'ai_voice_max_seconds' => [
                'label' => 'Max Recording (sec)',
                'description' => 'Maximum single push-to-talk recording duration (5–300 seconds).',
                'default' => '60',
                'min' => 5,
                'max' => 300,
            ],
            'ai_voice_max_audio_kb' => [
                'label' => 'Max Audio Upload (KB)',
                'description' => 'Maximum uploaded audio payload size for STT (256–20480 KB).',
                'default' => '10240',
                'min' => 256,
                'max' => 20480,
            ],
            'ai_voice_max_tts_chars' => [
                'label' => 'Max TTS Characters',
                'description' => 'Maximum character count per synthesized TTS reply (100–4000 chars).',
                'default' => '1500',
                'min' => 100,
                'max' => 4000,
            ],
            'ai_voice_max_session_seconds' => [
                'label' => 'Max Live Session (sec)',
                'description' => 'Maximum continuous duration for a single Live Voice session (30–1800 seconds).',
                'default' => '300',
                'min' => 30,
                'max' => 1800,
            ],
            'ai_voice_max_concurrent_sessions' => [
                'label' => 'Concurrent Live Session Limit',
                'description' => 'Platform-wide concurrent Live Voice session ceiling (1–500).',
                'default' => '100',
                'min' => 1,
                'max' => 500,
            ],
        ];
    }
}
