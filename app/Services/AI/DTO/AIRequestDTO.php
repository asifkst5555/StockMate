<?php

namespace App\Services\AI\DTO;

class AIRequestDTO
{
    /**
     * @param  array<int, array<string, mixed>>  $messages
     * @param  array<int, array<string, mixed>>  $tools
     * @param  array<string, mixed>  $metadata
     */
    public function __construct(
        public readonly string $model,
        public readonly string $systemPrompt,
        public readonly array $messages,
        public readonly array $tools = [],
        public readonly float $temperature = 0.3,
        public readonly int $maxTokens = 1200,
        public readonly int $timeoutSeconds = 30,
        public readonly bool $jsonMode = false,
        public readonly string $featureKey = 'copilot_chat',
        public readonly array $metadata = [],
    ) {
    }

    public function withoutTools(): self
    {
        return new self(
            model: $this->model,
            systemPrompt: $this->systemPrompt,
            messages: $this->messages,
            tools: [],
            temperature: $this->temperature,
            maxTokens: $this->maxTokens,
            timeoutSeconds: $this->timeoutSeconds,
            jsonMode: $this->jsonMode,
            featureKey: $this->featureKey,
            metadata: $this->metadata,
        );
    }

    public function withModel(string $model): self
    {
        return new self(
            model: $model,
            systemPrompt: $this->systemPrompt,
            messages: $this->messages,
            tools: $this->tools,
            temperature: $this->temperature,
            maxTokens: $this->maxTokens,
            timeoutSeconds: $this->timeoutSeconds,
            jsonMode: $this->jsonMode,
            featureKey: $this->featureKey,
            metadata: $this->metadata,
        );
    }
}
