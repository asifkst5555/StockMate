<?php

namespace App\Services\AI\DTO;

use App\Models\AI\AiModel;
use App\Models\AI\AiProvider;

class AIRouteCandidateDTO
{
    public function __construct(
        public readonly ?AiProvider $provider,
        public readonly ?AiModel $model,
        public readonly bool $isFallback = false,
        public readonly float $temperature = 0.3,
        public readonly int $maxTokens = 1200,
        public readonly bool $streamingEnabled = true,
    ) {
    }

    public function isStub(): bool
    {
        return $this->provider === null || $this->provider->driver === AiProvider::DRIVER_STUB;
    }
}
