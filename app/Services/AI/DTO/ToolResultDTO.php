<?php

namespace App\Services\AI\DTO;

class ToolResultDTO
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function __construct(
        public readonly bool $ok,
        public readonly string $toolName,
        public readonly array $data = [],
        public readonly string $summary = '',
        public readonly ?string $error = null,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'ok' => $this->ok,
            'tool' => $this->toolName,
            'summary' => $this->summary,
            'data' => $this->data,
            'error' => $this->error,
        ];
    }

    public function toModelPayload(): string
    {
        return (string) json_encode($this->toArray(), JSON_UNESCAPED_UNICODE);
    }
}
