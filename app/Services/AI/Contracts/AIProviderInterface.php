<?php

namespace App\Services\AI\Contracts;

use App\Models\AI\AiModel;
use App\Services\AI\DTO\AIHealthResultDTO;
use App\Services\AI\DTO\AIRequestDTO;
use App\Services\AI\DTO\AIResponseDTO;

interface AIProviderInterface
{
    public function driver(): string;

    public function supportsStreaming(): bool;

    public function supportsTools(): bool;

    public function chat(AIRequestDTO $request): AIResponseDTO;

    /**
     * Stream incremental text chunks via $onChunk(string $delta).
     */
    public function stream(AIRequestDTO $request, callable $onChunk): AIResponseDTO;

    public function testConnection(AiModel $model): AIHealthResultDTO;
}
