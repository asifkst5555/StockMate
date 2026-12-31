<?php

namespace App\Services\AI\Providers;

use App\Models\AI\AiProvider;
use App\Services\AI\DTO\AIRequestDTO;
use App\Services\AI\DTO\AIResponseDTO;
use App\Services\AI\DTO\AIRouteCandidateDTO;
use App\Services\AI\Usage\AIUsageTracker;
use Illuminate\Support\Facades\Cache;

class AIFallbackManager
{
    public function __construct(
        private readonly AIProviderManager $providerManager,
        private readonly AIRequestRouter $router,
        private readonly AIUsageTracker $usageTracker,
    ) {
    }

    /**
     * @param  array<string, mixed>  $trackingContext
     */
    public function dispatchChat(AIRequestDTO $baseRequest, array $trackingContext = []): AIResponseDTO
    {
        return $this->dispatch($baseRequest, null, $trackingContext);
    }

    /**
     * @param  array<string, mixed>  $trackingContext
     */
    public function dispatchStream(AIRequestDTO $baseRequest, callable $onChunk, array $trackingContext = []): AIResponseDTO
    {
        return $this->dispatch($baseRequest, $onChunk, $trackingContext);
    }

    /**
     * @param  array<string, mixed>  $trackingContext
     */
    private function dispatch(AIRequestDTO $baseRequest, ?callable $onChunk, array $trackingContext): AIResponseDTO
    {
        $capability = $onChunk !== null ? 'streaming' : 'chat';
        $candidates = $this->router->resolveCandidates($baseRequest->featureKey, $capability);

        if (empty($candidates) && $onChunk !== null) {
            $candidates = $this->router->resolveCandidates($baseRequest->featureKey, 'chat');
        }

        if (empty($candidates)) {
            throw new AIProviderException(
                'No active AI provider is configured. Please configure an AI provider in Super Admin -> AI Management.',
                httpStatus: 503,
                errorCode: 'no_provider_configured',
                retryable: false,
            );
        }

        $lastException = null;
        $fallbackTriggered = false;

        foreach ($candidates as $index => $candidate) {
            if ($candidate->provider && $this->isCircuitOpen($candidate->provider)) {
                $fallbackTriggered = true;
                continue;
            }

            $driver = $candidate->isStub()
                ? new StubAIProvider()
                : $this->providerManager->make($candidate->provider);

            $modelKey = $candidate->model?->model_key ?: ($baseRequest->model ?: 'stub-copilot');
            $timeout = $candidate->provider ? max(5, (int) $candidate->provider->timeout_seconds) : $baseRequest->timeoutSeconds;
            $maxRetries = $candidate->provider ? max(0, (int) $candidate->provider->max_retries) : 0;

            $req = new AIRequestDTO(
                model: $modelKey,
                systemPrompt: $baseRequest->systemPrompt,
                messages: $baseRequest->messages,
                tools: $baseRequest->tools,
                temperature: $baseRequest->temperature,
                maxTokens: min($baseRequest->maxTokens, $candidate->maxTokens),
                timeoutSeconds: $timeout,
                jsonMode: $baseRequest->jsonMode,
                featureKey: $baseRequest->featureKey,
                metadata: $baseRequest->metadata,
            );

            for ($attempt = 0; $attempt <= $maxRetries; $attempt++) {
                try {
                    $response = $this->invokeDriver($driver, $req, $onChunk);
                    $response = $response->withFallback($fallbackTriggered || $index > 0 || $candidate->isFallback);

                    $this->resetCircuit($candidate->provider);
                    $this->usageTracker->markProviderHealth($candidate->provider, true);
                    $this->usageTracker->recordSuccess(
                        response: $response,
                        model: $candidate->model,
                        featureKey: $baseRequest->featureKey,
                        tenantId: $trackingContext['tenant_id'] ?? null,
                        storeId: $trackingContext['store_id'] ?? null,
                        userId: $trackingContext['user_id'] ?? null,
                        conversationId: $trackingContext['conversation_id'] ?? null,
                        agentKey: $trackingContext['agent_key'] ?? null,
                    );

                    return $response;
                } catch (AIProviderException $e) {
                    $lastException = $e;

                    if ($e->toolUnsupported && ! empty($req->tools)) {
                        try {
                            $strippedResponse = $this->invokeDriver($driver, $req->withoutTools(), $onChunk);
                            $strippedResponse = $strippedResponse->withFallback(true);
                            $this->resetCircuit($candidate->provider);
                            $this->usageTracker->recordSuccess(
                                response: $strippedResponse,
                                model: $candidate->model,
                                featureKey: $baseRequest->featureKey,
                                tenantId: $trackingContext['tenant_id'] ?? null,
                                storeId: $trackingContext['store_id'] ?? null,
                                userId: $trackingContext['user_id'] ?? null,
                                conversationId: $trackingContext['conversation_id'] ?? null,
                                agentKey: $trackingContext['agent_key'] ?? null,
                            );

                            return $strippedResponse;
                        } catch (AIProviderException $inner) {
                            $lastException = $inner;
                        }
                    }

                    $this->usageTracker->recordError(
                        featureKey: $baseRequest->featureKey,
                        provider: $candidate->provider?->driver ?? 'stub',
                        model: $modelKey,
                        httpStatus: $lastException->httpStatus,
                        errorCode: $lastException->errorCode,
                        message: $lastException->getMessage(),
                        tenantId: $trackingContext['tenant_id'] ?? null,
                        storeId: $trackingContext['store_id'] ?? null,
                        userId: $trackingContext['user_id'] ?? null,
                        conversationId: $trackingContext['conversation_id'] ?? null,
                    );

                    if ($lastException->httpStatus === 429 || ! $lastException->retryable) {
                        // A single deprecated/missing model (HTTP 404) or rate-limited endpoint (429)
                        // should immediately advance to fallback without wasting an immediate retry loop.
                        if (! in_array($lastException->httpStatus, [404, 429], true)) {
                            $this->usageTracker->markProviderHealth($candidate->provider, false, $lastException->getMessage());
                            $this->recordCircuitFailure($candidate->provider, forceOpen: in_array($lastException->httpStatus, [401, 403], true));
                        }
                        break;
                    }

                    $this->recordCircuitFailure($candidate->provider);
                }
            }

            $fallbackTriggered = true;
        }

        if ($lastException !== null) {
            foreach ($candidates as $candidate) {
                $this->usageTracker->markProviderHealth($candidate->provider, false, $lastException->getMessage());
            }
        }

        throw $lastException ?? new AIProviderException(
            'All configured AI providers failed to respond.',
            httpStatus: 503,
            errorCode: 'all_providers_failed',
            retryable: true,
        );
    }

    private function invokeDriver(\App\Services\AI\Contracts\AIProviderInterface $driver, AIRequestDTO $req, ?callable $onChunk): AIResponseDTO
    {
        if ($onChunk !== null && $driver->supportsStreaming()) {
            return $driver->stream($req, $onChunk);
        }

        $res = $driver->chat($req);
        if ($onChunk !== null && $res->content !== '') {
            $onChunk($res->content);
        }

        return $res;
    }

    private function circuitOpenKey(int $providerId): string
    {
        return "ai_cb_open:{$providerId}";
    }

    private function circuitCountKey(int $providerId): string
    {
        return "ai_cb_fail:{$providerId}";
    }

    private function isCircuitOpen(AiProvider $provider): bool
    {
        try {
            return (bool) Cache::get($this->circuitOpenKey($provider->id), false);
        } catch (\Throwable $e) {
            return false;
        }
    }

    private function recordCircuitFailure(?AiProvider $provider, bool $forceOpen = false): void
    {
        if (! $provider) {
            return;
        }

        try {
            $threshold = max(1, (int) config('ai.circuit_breaker.failure_threshold', 5));
            $window = max(10, (int) config('ai.circuit_breaker.failure_window_seconds', 60));
            $openSeconds = max(15, (int) config('ai.circuit_breaker.open_seconds', 120));

            if ($forceOpen) {
                Cache::put($this->circuitOpenKey($provider->id), true, $openSeconds);
                return;
            }

            $countKey = $this->circuitCountKey($provider->id);
            $count = (int) Cache::get($countKey, 0) + 1;
            Cache::put($countKey, $count, $window);

            if ($count >= $threshold) {
                Cache::put($this->circuitOpenKey($provider->id), true, $openSeconds);
                $this->usageTracker->markProviderHealth($provider, false, 'Circuit breaker opened after repeated failures.');
            }
        } catch (\Throwable $e) {
            // Cache backend unavailability must not break fallback iteration
        }
    }

    private function resetCircuit(?AiProvider $provider): void
    {
        if (! $provider) {
            return;
        }

        try {
            Cache::forget($this->circuitOpenKey($provider->id));
            Cache::forget($this->circuitCountKey($provider->id));
        } catch (\Throwable $e) {
            // Ignore cache cleanup errors
        }
    }
}
