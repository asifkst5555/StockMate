<?php

namespace App\Services\AI\DTO;

class AIResponseDTO
{
    /**
     * @param  array<int, AIToolCallDTO>  $toolCalls
     * @param  array<string, mixed>  $rawUsage
     */
    public function __construct(
        public readonly string $content,
        public readonly array $toolCalls = [],
        public readonly string $finishReason = 'stop',
        public readonly string $provider = '',
        public readonly string $model = '',
        public readonly int $tokensIn = 0,
        public readonly int $tokensOut = 0,
        public readonly int $durationMs = 0,
        public readonly array $rawUsage = [],
        public readonly bool $fallbackUsed = false,
    ) {
    }

    public function hasToolCalls(): bool
    {
        return ! empty($this->toolCalls);
    }

    public function withFallback(bool $fallbackUsed): self
    {
        return new self(
            content: $this->content,
            toolCalls: $this->toolCalls,
            finishReason: $this->finishReason,
            provider: $this->provider,
            model: $this->model,
            tokensIn: $this->tokensIn,
            tokensOut: $this->tokensOut,
            durationMs: $this->durationMs,
            rawUsage: $this->rawUsage,
            fallbackUsed: $fallbackUsed,
        );
    }
}
