<?php

namespace App\Services\AI\Voice;

use App\Models\AI\AiConversation;
use App\Models\AI\AiErrorLog;
use App\Models\AI\AiMessage;
use App\Models\AI\AiStoreSetting;
use App\Models\AI\AiUsageLog;
use App\Services\AI\Agents\AgentRegistry;
use App\Services\AI\Config\AIConfigurationService;
use App\Services\AI\DTO\AICopilotContext;
use App\Services\AI\Providers\AIProviderException;
use App\Services\AI\Security\OutputValidator;
use App\Services\AI\Security\PromptSanitizer;
use App\Services\AI\Tools\ToolRegistry;
use App\Services\AI\Usage\AIBudgetGuard;
use App\Services\AI\Usage\AIUsageTracker;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class LiveVoiceSessionService
{
    private const GLOBAL_ACTIVE_KEY = 'ai:voice_live:active_global';

    public function __construct(
        private readonly VoiceProviderManager $providerManager,
        private readonly ToolRegistry $toolRegistry,
        private readonly AgentRegistry $agentRegistry,
        private readonly AIBudgetGuard $budgetGuard,
        private readonly AIUsageTracker $usageTracker,
        private readonly AIConfigurationService $configService,
        private readonly OutputValidator $outputValidator,
        private readonly PromptSanitizer $sanitizer,
    ) {
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function startSession(AICopilotContext $context, array $options = []): array
    {
        if (! $this->configService->bool('ai_voice_enabled', 'ai.voice.enabled', true)
            || ! $this->configService->bool('ai_live_voice_enabled', 'ai.voice.live_enabled', true)) {
            throw new AIProviderException('Live Voice AI is currently disabled by administrator.', 503, 'live_voice_disabled', false);
        }

        $this->budgetGuard->assertAllowed($context, 'voice_live');

        $live = $this->providerManager->resolveLive();
        $maxSessionSec = $this->configService->int('ai_voice_max_session_seconds', 'ai.voice.max_live_session_seconds', 300, 30);
        $globalLimit = $this->configService->int('ai_voice_max_concurrent_sessions', 'ai.voice.max_concurrent_sessions', 100, 1);
        $tenantLimit = max(1, (int) config('ai.voice.max_tenant_live_sessions', 15));

        $sessionId = (string) Str::uuid();
        $nowTs = time();
        $expiresTs = $nowTs + $maxSessionSec;

        $this->acquireSlot($sessionId, $context->tenantId, $expiresTs, $globalLimit, $tenantLimit);

        try {
            $agent = $this->agentRegistry->resolve('general_assistant');
            $toolSchemas = $this->toolRegistry->schemasForContext($context, $agent['allowed_tools']);
            $defaultVoice = $this->configService->string('ai_voice_default_voice', 'ai.voice.default_voice', 'Kore');
            $voice = in_array($options['voice'] ?? '', GeminiVoiceProvider::PREBUILT_VOICES, true)
                ? (string) $options['voice']
                : $defaultVoice;

            $storeSetting = AiStoreSetting::where('tenant_id', $context->tenantId)->first();
            $requestedLang = in_array($options['language'] ?? '', ['auto', 'en', 'bn'], true)
                ? (string) $options['language']
                : null;
            $storeLang = in_array($storeSetting?->preferred_language, ['auto', 'en', 'bn'], true)
                ? (string) $storeSetting->preferred_language
                : null;
            $defaultVoiceLang = $this->configService->string('ai_voice_default_language', 'ai.voice.default_language', 'auto');
            if (! in_array($defaultVoiceLang, ['auto', 'en', 'bn'], true)) {
                $defaultVoiceLang = 'auto';
            }
            $lang = ($requestedLang !== null && $requestedLang !== 'auto')
                ? $requestedLang
                : ($storeLang ?? ($requestedLang ?? $defaultVoiceLang));

            $systemInstruction = $this->buildLiveSystemInstruction($context, $lang, $storeSetting);

            $setup = [
                'model' => 'models/' . $live['model']->model_key,
                'generationConfig' => [
                    'responseModalities' => ['AUDIO'],
                    'speechConfig' => [
                        'voiceConfig' => [
                            'prebuiltVoiceConfig' => [
                                'voiceName' => $voice,
                            ],
                        ],
                    ],
                ],
                'systemInstruction' => [
                    'parts' => [['text' => $systemInstruction]],
                ],
                'inputAudioTranscription' => new \stdClass(),
                'outputAudioTranscription' => new \stdClass(),
            ];

            if (! empty($toolSchemas)) {
                $setup['tools'] = [[
                    'functionDeclarations' => $this->toGeminiLiveDeclarations($toolSchemas),
                ]];
            }

            $tokenResp = $this->mintEphemeralToken($live['api_key'], $live['base_url'], $setup, $maxSessionSec);

            $sessionRecord = [
                'session_id' => $sessionId,
                'tenant_id' => $context->tenantId,
                'store_id' => $context->storeId,
                'user_id' => $context->user->id,
                'conversation_uuid' => (string) ($options['conversation_uuid'] ?? ''),
                'provider_slug' => $live['provider']->slug,
                'model_id' => $live['model']->id,
                'model_key' => $live['model']->model_key,
                'language' => $lang,
                'voice' => $voice,
                'started_at' => $nowTs,
                'expires_at' => $expiresTs,
                'max_session_seconds' => $maxSessionSec,
                'allowed_tools' => $agent['allowed_tools'],
                'tool_calls_count' => 0,
                'ended' => false,
            ];

            Cache::put($this->sessionKey($sessionId), $sessionRecord, $maxSessionSec + 120);

            $wsHost = preg_replace('#^https?://#i', 'wss://', rtrim($live['base_url'], '/'));
            $wsUrl = "{$wsHost}/ws/google.ai.generativelanguage.v1alpha.GenerativeService.BidiGenerateContentConstrained";

            return [
                'session_id' => $sessionId,
                'ws_url' => $wsUrl,
                'ephemeral_token' => $tokenResp['name'],
                'model' => $live['model']->model_key,
                'provider' => $live['provider']->slug,
                'voice' => $voice,
                'language' => $lang,
                'max_session_seconds' => $maxSessionSec,
                'expires_at' => gmdate('c', $expiresTs),
                'tool_count' => count($toolSchemas),
                'tools_enabled' => ! empty($toolSchemas),
            ];
        } catch (\Throwable $e) {
            $this->releaseSlot($sessionId, $context->tenantId);
            if ($e instanceof AIProviderException) {
                $this->usageTracker->recordError(
                    featureKey: 'voice_live',
                    provider: $live['provider']->slug,
                    model: $live['model']->model_key,
                    httpStatus: $e->httpStatus,
                    errorCode: $e->errorCode,
                    message: $e->getMessage(),
                    tenantId: $context->tenantId,
                    storeId: $context->storeId,
                    userId: $context->user->id,
                );
                throw $e;
            }
            throw new AIProviderException('Unable to initialize Live Voice session.', 503, 'live_session_init_failed', true, false, $e);
        }
    }

    /**
     * Execute an authorized business tool on behalf of an active Live Voice session.
     *
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    public function executeToolCall(string $sessionId, AICopilotContext $context, string $toolName, array $arguments = []): array
    {
        $session = $this->getAuthorizedSession($sessionId, $context);
        $allowedTools = is_array($session['allowed_tools'] ?? null)
            ? $session['allowed_tools']
            : $this->agentRegistry->resolve('general_assistant')['allowed_tools'];
        $result = $this->toolRegistry->execute($toolName, $arguments, $context, $allowedTools);

        if (! $result->ok && (
            str_contains((string) $result->error, 'Permission denied')
            || str_contains((string) $result->error, 'not permitted')
            || str_contains((string) $result->error, 'disabled')
            || str_contains((string) $result->error, 'restricted')
            || str_contains((string) $result->error, 'entitlement')
        )) {
            throw new AIProviderException((string) $result->error, 403, 'permission_denied', false);
        }

        $session['tool_calls_count'] = (int) ($session['tool_calls_count'] ?? 0) + 1;
        $ttl = max(30, ((int) $session['expires_at'] - time()) + 60);
        Cache::put($this->sessionKey($sessionId), $session, $ttl);

        $actionProposal = ! empty($result->data['action_proposal']) && is_array($result->data['action_proposal'])
            ? $result->data['action_proposal']
            : null;

        if ($actionProposal && ! empty($session['conversation_uuid']) && ! empty($actionProposal['uuid'])) {
            $conv = AiConversation::where('uuid', $session['conversation_uuid'])
                ->where('tenant_id', $context->tenantId)
                ->where('user_id', $context->user->id)
                ->first();
            if ($conv) {
                \App\Models\AI\AiActionProposal::where('uuid', $actionProposal['uuid'])
                    ->update(['ai_conversation_id' => $conv->id]);
            }
        }

        return [
            'ok' => $result->ok,
            'tool' => $toolName,
            'summary' => $result->summary,
            'error' => $result->error,
            'data' => $result->data,
            'action_proposal' => $actionProposal,
        ];
    }

    /**
     * Close a live session idempotently, release concurrency slots, log usage, and save conversation turns.
     *
     * @param  array<int, array{role: string, content: string}>  $turns
     * @return array<string, mixed>
     */
    public function endSession(
        string $sessionId,
        AICopilotContext $context,
        ?int $clientDurationSeconds = null,
        array $turns = [],
        string $endReason = 'user_ended',
    ): array {
        $lock = Cache::lock("ai:voice_live:end:{$sessionId}", 5);

        return $lock->block(3, function () use ($sessionId, $context, $clientDurationSeconds, $turns, $endReason) {
            $session = $this->getAuthorizedSession($sessionId, $context, allowEnded: true);
            $this->releaseSlot($sessionId, $context->tenantId);

            if (! empty($session['ended'])) {
                return [
                    'session_id' => $sessionId,
                    'already_ended' => true,
                    'duration_seconds' => (float) ($session['final_duration_seconds'] ?? 0.0),
                ];
            }

            $serverElapsed = max(1, time() - (int) ($session['started_at'] ?? time()));
            $maxAllowed = (int) ($session['max_session_seconds'] ?? 300) + 30;
            $durationSeconds = min($maxAllowed, max(1, $clientDurationSeconds ?? $serverElapsed));

            $model = ! empty($session['model_id'])
                ? \App\Models\AI\AiModel::find((int) $session['model_id'])
                : null;

            if ($endReason === 'error') {
                $this->usageTracker->recordError(
                    featureKey: 'voice_live',
                    provider: (string) ($session['provider_slug'] ?? 'gemini'),
                    model: (string) ($session['model_key'] ?? 'gemini-2.5-flash-native-audio-latest'),
                    httpStatus: 502,
                    errorCode: 'live_session_error',
                    message: 'Live voice session ended due to stream error.',
                    tenantId: $context->tenantId,
                    storeId: $context->storeId,
                    userId: $context->user->id,
                    durationMs: $durationSeconds * 1000,
                );
            } else {
                $this->usageTracker->recordVoiceUsage(
                    featureKey: 'voice_live',
                    provider: (string) ($session['provider_slug'] ?? 'gemini'),
                    modelKey: (string) ($session['model_key'] ?? 'gemini-2.5-flash-native-audio-latest'),
                    model: $model,
                    audioSeconds: (float) $durationSeconds,
                    ttsChars: 0,
                    durationMs: $durationSeconds * 1000,
                    tenantId: $context->tenantId,
                    storeId: $context->storeId,
                    userId: $context->user->id,
                );
            }

            $savedMessages = $this->persistTurns($session, $context, $turns);

            $session['ended'] = true;
            $session['final_duration_seconds'] = $durationSeconds;
            Cache::put($this->sessionKey($sessionId), $session, 120);

            return [
                'session_id' => $sessionId,
                'already_ended' => false,
                'duration_seconds' => (float) $durationSeconds,
                'saved_messages' => $savedMessages,
            ];
        });
    }

    /**
     * Aggregated voice telemetry for Super Admin Control Center.
     *
     * @return array<string, mixed>
     */
    public function getMonitoringStats(): array
    {
        $since30d = now()->subDays(30);
        $voiceFeatures = ['voice_stt', 'voice_tts', 'voice_live'];

        $logs = AiUsageLog::whereIn('feature_key', $voiceFeatures)
            ->where('created_at', '>=', $since30d)
            ->get(['feature_key', 'audio_seconds', 'tts_chars', 'duration_ms', 'estimated_cost_usd', 'status']);

        $totalSessions = $logs->count();
        $successful = $logs->whereIn('status', [AiUsageLog::STATUS_SUCCESS, AiUsageLog::STATUS_FALLBACK])->count();
        $failed = $logs->whereIn('status', [AiUsageLog::STATUS_ERROR, AiUsageLog::STATUS_BUDGET_BLOCKED])->count();
        $avgLatencyMs = $totalSessions > 0 ? (int) round($logs->where('duration_ms', '>', 0)->avg('duration_ms') ?? 0) : 0;

        $sttLogs = $logs->where('feature_key', 'voice_stt');
        $ttsLogs = $logs->where('feature_key', 'voice_tts');
        $liveLogs = $logs->where('feature_key', 'voice_live');

        $activeMap = Cache::get(self::GLOBAL_ACTIVE_KEY, []);
        $nowTs = time();
        $activeLiveCount = is_array($activeMap)
            ? count(array_filter($activeMap, static fn ($exp) => (int) $exp > $nowTs))
            : 0;

        return [
            'total_voice_sessions' => $totalSessions,
            'successful_sessions' => $successful,
            'failed_sessions' => $failed,
            'avg_response_latency_ms' => $avgLatencyMs,
            'stt_requests' => $sttLogs->count(),
            'stt_audio_seconds' => round((float) $sttLogs->sum('audio_seconds'), 2),
            'tts_requests' => $ttsLogs->count(),
            'tts_chars' => (int) $ttsLogs->sum('tts_chars'),
            'live_sessions' => $liveLogs->count(),
            'live_duration_seconds' => round((float) $liveLogs->sum('audio_seconds'), 2),
            'active_live_sessions' => $activeLiveCount,
            'estimated_voice_cost_usd' => round((float) $logs->sum('estimated_cost_usd'), 4),
            'recent_voice_errors' => AiErrorLog::whereIn('feature_key', $voiceFeatures)
                ->where('created_at', '>=', $since30d)
                ->count(),
        ];
    }

    /**
     * @param  array<string, mixed>  $setup
     * @return array<string, mixed>
     */
    private function mintEphemeralToken(string $apiKey, string $baseUrl, array $setup, int $maxSessionSec): array
    {
        $expireIso = gmdate('Y-m-d\TH:i:s\Z', time() + $maxSessionSec + 60);
        $newSessIso = gmdate('Y-m-d\TH:i:s\Z', time() + 60);

        try {
            $response = Http::timeout(15)
                ->withHeaders([
                    'x-goog-api-key' => $apiKey,
                    'Content-Type' => 'application/json',
                ])
                ->post(rtrim($baseUrl, '/') . '/v1alpha/auth_tokens', [
                    'uses' => 1,
                    'expireTime' => $expireIso,
                    'newSessionExpireTime' => $newSessIso,
                    'bidiGenerateContentSetup' => $setup,
                ]);
        } catch (ConnectionException $e) {
            throw new AIProviderException('[gemini-live] Unable to reach Live token endpoint: ' . $e->getMessage(), null, 'connection_error', true, false, $e);
        }

        if (! $response->successful()) {
            throw AIProviderException::fromHttpFailure($response->status(), $response->body(), 'gemini-live');
        }

        $json = $response->json() ?? [];
        if (empty($json['name'])) {
            throw new AIProviderException('[gemini-live] Missing ephemeral token name in API response.', 502, 'invalid_token_response', true);
        }

        return $json;
    }

    /**
     * @return array<string, mixed>
     */
    private function getAuthorizedSession(string $sessionId, AICopilotContext $context, bool $allowEnded = false): array
    {
        $session = Cache::get($this->sessionKey($sessionId));
        if (! is_array($session)) {
            throw new AIProviderException('Live Voice session not found or expired.', 404, 'live_session_not_found', false);
        }

        if ((string) ($session['tenant_id'] ?? '') !== (string) $context->tenantId
            || (int) ($session['user_id'] ?? 0) !== (int) $context->user->id) {
            throw new AIProviderException('Unauthorized Live Voice session access.', 403, 'live_session_forbidden', false);
        }

        if (! $allowEnded && (! empty($session['ended']) || time() > (int) ($session['expires_at'] ?? 0))) {
            throw new AIProviderException('Live Voice session has already expired.', 410, 'live_session_expired', false);
        }

        return $session;
    }

    private function acquireSlot(string $sessionId, string $tenantId, int $expiresTs, int $globalLimit, int $tenantLimit): void
    {
        $lock = Cache::lock('ai:voice_live:slot_lock', 5);
        $lock->block(3, function () use ($sessionId, $tenantId, $expiresTs, $globalLimit, $tenantLimit) {
            $now = time();
            $global = array_filter((array) Cache::get(self::GLOBAL_ACTIVE_KEY, []), static fn ($exp) => (int) $exp > $now);
            if (count($global) >= $globalLimit) {
                throw new AIProviderException('Platform concurrent live voice session limit reached. Please try again in a moment.', 429, 'live_capacity_exceeded', true);
            }

            $tenantKey = $this->tenantActiveKey($tenantId);
            $tenantSlots = array_filter((array) Cache::get($tenantKey, []), static fn ($exp) => (int) $exp > $now);
            if (count($tenantSlots) >= $tenantLimit) {
                throw new AIProviderException('Your store has reached the active Live Voice session limit.', 429, 'live_capacity_exceeded', true);
            }

            $global[$sessionId] = $expiresTs;
            $tenantSlots[$sessionId] = $expiresTs;
            Cache::put(self::GLOBAL_ACTIVE_KEY, $global, 3600);
            Cache::put($tenantKey, $tenantSlots, 3600);
        });
    }

    private function releaseSlot(string $sessionId, string $tenantId): void
    {
        $lock = Cache::lock('ai:voice_live:slot_lock', 5);
        $lock->block(3, function () use ($sessionId, $tenantId) {
            $now = time();
            $global = array_filter((array) Cache::get(self::GLOBAL_ACTIVE_KEY, []), static fn ($exp, $id) => $id !== $sessionId && (int) $exp > $now, ARRAY_FILTER_USE_BOTH);
            $tenantKey = $this->tenantActiveKey($tenantId);
            $tenantSlots = array_filter((array) Cache::get($tenantKey, []), static fn ($exp, $id) => $id !== $sessionId && (int) $exp > $now, ARRAY_FILTER_USE_BOTH);

            Cache::put(self::GLOBAL_ACTIVE_KEY, $global, 3600);
            Cache::put($tenantKey, $tenantSlots, 3600);
        });
    }

    private function buildLiveSystemInstruction(AICopilotContext $context, string $language, ?AiStoreSetting $storeSetting): string
    {
        $langRule = match ($language) {
            'bn' => 'Respond naturally and concisely in conversational Bangla (বাংলা) by default, while understanding both Bangla and English seamlessly; match English if the user speaks clearly in English.',
            'en' => 'Respond naturally and concisely in spoken English by default, while understanding both English and Bangla (বাংলা) seamlessly; reply in Bangla if the user speaks clearly in Bangla.',
            default => 'Automatically detect whether the user speaks Bangla (বাংলা) or English and respond naturally and concisely in the same language.',
        };

        $custom = filled($storeSetting?->custom_instructions)
            ? "\nStore Instructions: " . trim((string) $storeSetting->custom_instructions)
            : '';

        return implode("\n", [
            'You are StockMate AI, a real-time voice business assistant for a multi-tenant retail POS & inventory platform.',
            "Active Store: {$context->storeName} (Currency: {$context->currencySymbol})",
            'CRITICAL RULES:',
            '- Keep spoken replies concise (1-3 clear sentences unless the user asks for details).',
            '- Always call verified tools for real sales, inventory, profit, customer, purchase, or draft actions. Never invent numbers.',
            '- Never execute catalog writes directly; use draft proposal tools which require user confirmation in UI.',
            '- ' . $langRule,
        ]) . $custom;
    }

    /**
     * @param  array<int, array<string, mixed>>  $toolSchemas
     * @return array<int, array<string, mixed>>
     */
    private function toGeminiLiveDeclarations(array $toolSchemas): array
    {
        $normalize = static function ($node) use (&$normalize) {
            if (! is_array($node)) {
                return $node;
            }
            $out = [];
            foreach ($node as $k => $v) {
                if ($k === 'type' && is_string($v)) {
                    $out[$k] = strtoupper($v);
                } else {
                    $out[$k] = is_array($v) ? $normalize($v) : $v;
                }
            }

            return $out;
        };

        return array_map(static function (array $tool) use ($normalize): array {
            $params = $tool['parameters'] ?? ['type' => 'OBJECT', 'properties' => new \stdClass()];

            return [
                'name' => $tool['name'],
                'description' => $tool['description'] ?? '',
                'parameters' => is_array($params) ? $normalize($params) : $params,
            ];
        }, $toolSchemas);
    }

    /**
     * @param  array<string, mixed>  $session
     * @param  array<int, array{role: string, content: string}>  $turns
     */
    private function persistTurns(array $session, AICopilotContext $context, array $turns): int
    {
        if (empty($session['conversation_uuid']) || empty($turns)) {
            return 0;
        }

        $conv = AiConversation::where('uuid', $session['conversation_uuid'])
            ->where('tenant_id', $context->tenantId)
            ->where('user_id', $context->user->id)
            ->first();

        if (! $conv) {
            return 0;
        }

        $saved = 0;
        foreach (array_slice($turns, 0, 20) as $turn) {
            $role = ($turn['role'] ?? '') === 'assistant' ? 'assistant' : 'user';
            $text = $role === 'user'
                ? $this->sanitizer->sanitizeUserInput((string) ($turn['content'] ?? ''), 2000)
                : $this->outputValidator->cleanAssistantOutput((string) ($turn['content'] ?? ''));

            if ($text === '') {
                continue;
            }

            AiMessage::create([
                'ai_conversation_id' => $conv->id,
                'role' => $role,
                'content' => $text,
                'provider' => $role === 'assistant' ? ($session['provider_slug'] ?? 'gemini') : null,
                'model' => $role === 'assistant' ? ($session['model_key'] ?? null) : null,
                'metadata' => ['channel' => 'voice_live', 'session_id' => $session['session_id']],
            ]);
            $saved++;
        }

        if ($saved > 0) {
            if (blank($conv->title)) {
                $firstUser = collect($turns)->first(fn ($t) => ($t['role'] ?? '') === 'user');
                $conv->title = Str::limit((string) ($firstUser['content'] ?? 'Live Voice Session'), 80, '...');
            }
            $conv->last_message_at = now();
            $conv->save();
        }

        return $saved;
    }

    private function sessionKey(string $sessionId): string
    {
        return "ai:voice_live:session:{$sessionId}";
    }

    private function tenantActiveKey(string $tenantId): string
    {
        return "ai:voice_live:tenant:{$tenantId}";
    }
}
