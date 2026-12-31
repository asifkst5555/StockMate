<?php

namespace App\Services\AI\Providers;

use App\Models\AI\AiFeatureRoute;
use App\Models\AI\AiModel;
use App\Models\AI\AiProvider;
use App\Services\AI\DTO\AIRouteCandidateDTO;

class AIRequestRouter
{
    /**
     * Resolve ordered candidate provider+model pairs for a feature key.
     *
     * @return array<int, AIRouteCandidateDTO>
     */
    public function resolveCandidates(string $featureKey, ?string $requiredCapability = 'chat'): array
    {
        $candidates = [];
        $seenModelIds = [];

        $route = AiFeatureRoute::with(['primaryModel.provider'])
            ->where('feature_key', $featureKey)
            ->where('is_active', true)
            ->first();

        $temperature = $route ? (float) $route->temperature : (float) config('ai.defaults.temperature', 0.3);
        $maxTokens = $route ? (int) $route->max_tokens : (int) config('ai.defaults.max_output_tokens', 1200);
        $streamingEnabled = $route ? (bool) $route->streaming_enabled : (bool) config('ai.defaults.streaming_enabled', true);

        if ($route && $route->primaryModel && $this->isUsable($route->primaryModel, $requiredCapability)) {
            $candidates[] = new AIRouteCandidateDTO(
                provider: $route->primaryModel->provider,
                model: $route->primaryModel,
                isFallback: false,
                temperature: $temperature,
                maxTokens: $maxTokens,
                streamingEnabled: $streamingEnabled,
            );
            $seenModelIds[$route->primaryModel->id] = true;
        }

        if ($route && is_array($route->fallback_model_ids) && ! empty($route->fallback_model_ids)) {
            $fallbackModels = AiModel::with('provider')
                ->whereIn('id', array_map('intval', $route->fallback_model_ids))
                ->get()
                ->keyBy('id');

            foreach ($route->fallback_model_ids as $fallbackId) {
                $model = $fallbackModels->get((int) $fallbackId);
                if ($model && ! isset($seenModelIds[$model->id]) && $this->isUsable($model, $requiredCapability)) {
                    $candidates[] = new AIRouteCandidateDTO(
                        provider: $model->provider,
                        model: $model,
                        isFallback: ! empty($candidates),
                        temperature: $temperature,
                        maxTokens: $maxTokens,
                        streamingEnabled: $streamingEnabled,
                    );
                    $seenModelIds[$model->id] = true;
                }
            }
        }

        // Global default active model if no route candidates found
        if (empty($candidates)) {
            $defaultModels = AiModel::with('provider')
                ->where('is_active', true)
                ->orderByDesc('is_default')
                ->orderBy('sort_order')
                ->get();

            foreach ($defaultModels as $model) {
                if ($this->isUsable($model, $requiredCapability)) {
                    $candidates[] = new AIRouteCandidateDTO(
                        provider: $model->provider,
                        model: $model,
                        isFallback: ! empty($candidates),
                        temperature: $temperature,
                        maxTokens: $maxTokens,
                        streamingEnabled: $streamingEnabled,
                    );
                    $seenModelIds[$model->id] = true;
                }
            }
        }

        if (empty($candidates) && config('ai.allow_stub_fallback', false)) {
            $candidates[] = new AIRouteCandidateDTO(
                provider: null,
                model: null,
                isFallback: true,
                temperature: $temperature,
                maxTokens: $maxTokens,
                streamingEnabled: $streamingEnabled,
            );
        }

        return $candidates;
    }

    private function isUsable(AiModel $model, ?string $requiredCapability): bool
    {
        if (! $model->is_active || ! $model->provider || ! $model->provider->is_active) {
            return false;
        }

        if ($model->provider->driver !== AiProvider::DRIVER_STUB && ! $model->provider->hasApiKey()) {
            return false;
        }

        if ($requiredCapability !== null && ! empty($model->capabilities) && ! $model->supports($requiredCapability)) {
            return false;
        }

        return true;
    }
}
