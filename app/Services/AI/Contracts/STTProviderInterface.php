<?php

namespace App\Services\AI\Contracts;

interface STTProviderInterface
{
    public function driver(): string;

    /**
     * @param  array<string, mixed>  $options
     * @return array{text: string, language: string, duration_seconds: float}
     */
    public function transcribe(string $filePath, string $mimeType, string $language = 'auto', array $options = []): array;
}
