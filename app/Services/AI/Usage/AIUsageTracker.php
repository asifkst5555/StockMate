<?php

namespace App\Services\AI\Usage;

use App\Models\AI\AiErrorLog;
use App\Models\AI\AiModel;
use App\Models\AI\AiProvider;
use App\Models\AI\AiUsageLog;
use App\Services\AI\DTO\AIResponseDTO;
use App\Services\AI\Security\RedactionService;
use Illuminate\Support\Str;

class AIUsageTracker
{
    public function __construct(private readonly RedactionService $redaction)
    {
    }

    public function recordSuccess(
        AIResponseDTO $response,
        ?AiModel $model,
        string $featureKey,
        ?string $tenantId = null,
        ?int $storeId = null,
        ?int $userId = null,
        ?int $conversationId = null,
        ?string $agentKey = null,
    ): AiUsageLog {
        $cost = $model
            ? $model->estimateCost($response->tokensIn, $response->tokensOut)
            : 0.0;

        return AiUsageLog::create([
            'tenant_id' => $tenantId,
            'store_id' => $storeId,
            'user_id' => $userId,
            'ai_conversation_id' => $conversationId,
            'feature_key' => $featureKey,
            'agent_key' => $agentKey,
            'provider' => $response->provider,
            'model' => $response->model,
            'tokens_in' => $response->tokensIn,
            'tokens_out' => $response->tokensOut,
            'duration_ms' => $response->durationMs,
            'estimated_cost_usd' => $cost,
            'status' => $response->fallbackUsed ? AiUsageLog::STATUS_FALLBACK : AiUsageLog::STATUS_SUCCESS,
            'fallback_used' => $response->fallbackUsed,
            'created_at' => now(),
        ]);
    }

    public function recordVoiceUsage(
        string $featureKey,
        string $provider,
        string $modelKey,
        ?AiModel $model,
        float $audioSeconds = 0.0,
        int $ttsChars = 0,
        int $durationMs = 0,
        ?string $tenantId = null,
        ?int $storeId = null,
        ?int $userId = null,
        ?int $conversationId = null,
    ): AiUsageLog {
        $cost = $model ? $model->estimateCost(0, 0, $audioSeconds, $ttsChars) : 0.0;

        return AiUsageLog::create([
            'tenant_id' => $tenantId,
            'store_id' => $storeId,
            'user_id' => $userId,
            'ai_conversation_id' => $conversationId,
            'feature_key' => $featureKey,
            'provider' => $provider,
            'model' => $modelKey,
            'audio_seconds' => $audioSeconds,
            'tts_chars' => $ttsChars,
            'duration_ms' => $durationMs,
            'estimated_cost_usd' => $cost,
            'status' => AiUsageLog::STATUS_SUCCESS,
            'fallback_used' => false,
            'created_at' => now(),
        ]);
    }

    public function recordError(
        string $featureKey,
        string $provider,
        ?string $model,
        ?int $httpStatus,
        string $errorCode,
        string $message,
        ?string $tenantId = null,
        ?int $storeId = null,
        ?int $userId = null,
        ?int $conversationId = null,
        int $durationMs = 0,
        string $usageStatus = AiUsageLog::STATUS_ERROR,
    ): void {
        $cleanMessage = Str::limit($this->redaction->redact($message), 1000, '');

        AiErrorLog::create([
            'tenant_id' => $tenantId,
            'user_id' => $userId,
            'feature_key' => $featureKey,
            'provider' => $provider,
            'model' => $model,
            'http_status' => $httpStatus,
            'error_code' => $errorCode,
            'message' => $cleanMessage,
            'trace_id' => (string) Str::uuid(),
            'created_at' => now(),
        ]);

        AiUsageLog::create([
            'tenant_id' => $tenantId,
            'store_id' => $storeId,
            'user_id' => $userId,
            'ai_conversation_id' => $conversationId,
            'feature_key' => $featureKey,
            'provider' => $provider,
            'model' => $model ?? 'unknown',
            'duration_ms' => $durationMs,
            'estimated_cost_usd' => 0,
            'status' => $usageStatus,
            'fallback_used' => false,
            'error_code' => $errorCode,
            'created_at' => now(),
        ]);
    }

    public function markProviderHealth(?AiProvider $provider, bool $healthy, ?string $errorMessage = null): void
    {
        if (! $provider) {
            return;
        }

        $provider->forceFill([
            'health_status' => $healthy ? 'healthy' : 'degraded',
            'last_tested_at' => now(),
            'last_error' => $healthy ? null : Str::limit($this->redaction->redact($errorMessage ?? ''), 500, ''),
        ])->save();
    }
}
