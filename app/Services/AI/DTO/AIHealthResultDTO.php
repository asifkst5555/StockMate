<?php

namespace App\Services\AI\DTO;

class AIHealthResultDTO
{
    public function __construct(
        public readonly bool $ok,
        public readonly int $latencyMs,
        public readonly ?int $httpStatus = null,
        public readonly string $message = '',
    ) {
    }
}
