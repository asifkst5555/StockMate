<?php

namespace App\Services\AI\Contracts;

interface TTSProviderInterface
{
    public function driver(): string;

    /**
     * @return array{audio_binary: string, mime_type: string, chars: int, language: string}
     */
    public function synthesize(string $text, string $language = 'auto', ?string $voice = null): array;
}
