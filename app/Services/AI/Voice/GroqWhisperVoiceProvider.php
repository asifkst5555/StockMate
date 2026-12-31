<?php

namespace App\Services\AI\Voice;

use App\Services\AI\Contracts\STTProviderInterface;
use App\Services\AI\Providers\AIProviderException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class GroqWhisperVoiceProvider implements STTProviderInterface
{
    public function __construct(
        private readonly string $apiKey,
        private readonly string $baseUrl = 'https://api.groq.com/openai/v1',
        private readonly string $model = 'whisper-large-v3-turbo',
        private readonly int $timeoutSeconds = 30,
    ) {
    }

    public function driver(): string
    {
        return 'groq_whisper';
    }

    public function transcribe(string $filePath, string $mimeType, string $language = 'auto', array $options = []): array
    {
        $url = rtrim($this->baseUrl, '/') . '/audio/transcriptions';
        $parts = [
            [
                'name' => 'file',
                'contents' => @file_get_contents($filePath) ?: ' ',
                'filename' => basename($filePath) ?: 'audio.webm',
                'headers' => ['Content-Type' => $mimeType],
            ],
            ['name' => 'model', 'contents' => $this->model],
            ['name' => 'response_format', 'contents' => 'verbose_json'],
        ];
        if (in_array($language, ['en', 'bn'], true)) {
            $parts[] = ['name' => 'language', 'contents' => $language];
        }

        try {
            $response = Http::timeout($this->timeoutSeconds)
                ->withToken($this->apiKey)
                ->asMultipart()
                ->post($url, $parts);
        } catch (ConnectionException $e) {
            throw new AIProviderException('[groq-stt] Connection error: ' . $e->getMessage(), null, 'connection_error', true, false, $e);
        }

        if (! $response->successful()) {
            throw AIProviderException::fromHttpFailure($response->status(), $response->body(), 'groq-stt');
        }

        $json = $response->json() ?? [];

        return [
            'text' => trim((string) ($json['text'] ?? '')),
            'language' => (string) ($json['language'] ?? ($language === 'auto' ? 'en' : $language)),
            'duration_seconds' => round((float) ($json['duration'] ?? 0.0), 2),
        ];
    }
}
