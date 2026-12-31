<?php

namespace App\Services\AI\DTO;

class AIToolCallDTO
{
    /**
     * @param  array<string, mixed>  $arguments
     */
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly array $arguments = [],
        public readonly ?string $thoughtSignature = null,
    ) {
    }
}
