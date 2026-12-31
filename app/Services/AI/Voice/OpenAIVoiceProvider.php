<?php

namespace App\Services\AI\Voice;

use App\Services\AI\Contracts\STTProviderInterface;
use App\Services\AI\Contracts\TTSProviderInterface;
use App\Services\AI\Providers\AIProviderException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class OpenAIVoiceProvider implements STTProviderInterface, TTSProviderInterface
{
    public function __construct(
        private readonly string $apiKey,
        private readonly string $baseUrl = 'https://api.openai.com/v1',
        private readonly string $sttModel = 'whisper-1',
        private readonly string $ttsModel = 'gpt-4o-mini-tts',
        private readonly int $timeoutSeconds = 30,
    ) {
    }

    public function driver(): string
    {
        return 'openai';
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
            ['name' => 'model', 'contents' => $this->sttModel],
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
            throw new AIProviderException('[openai-stt] Connection error: ' . $e->getMessage(), null, 'connection_error', true, false, $e);
        }

        if (! $response->successful()) {
            throw AIProviderException::fromHttpFailure($response->status(), $response->body(), 'openai-stt');
        }

        $json = $response->json() ?? [];

        return [
            'text' => trim((string) ($json['text'] ?? '')),
            'language' => (string) ($json['language'] ?? ($language === 'auto' ? 'en' : $language)),
            'duration_seconds' => round((float) ($json['duration'] ?? 0.0), 2),
        ];
    }

    public function synthesize(string $text, string $language = 'auto', ?string $voice = null): array
    {
        $url = rtrim($this->baseUrl, '/') . '/audio/speech';
        $resolvedLang = $language === 'auto'
            ? (preg_match('/[\x{0980}-\x{09FF}]/u', $text) === 1 ? 'bn' : 'en')
            : $language;

        try {
            $response = Http::timeout($this->timeoutSeconds)
                ->withToken($this->apiKey)
                ->post($url, [
                    'model' => $this->ttsModel,
                    'input' => $text,
                    'voice' => $voice ?: 'alloy',
                    'response_format' => 'mp3',
                ]);
        } catch (ConnectionException $e) {
            throw new AIProviderException('[openai-tts] Connection error: ' . $e->getMessage(), null, 'connection_error', true, false, $e);
        }

        if (! $response->successful()) {
            throw AIProviderException::fromHttpFailure($response->status(), $response->body(), 'openai-tts');
        }

        return [
            'audio_binary' => $response->body(),
            'mime_type' => 'audio/mpeg',
            'chars' => mb_strlen($text),
            'language' => $resolvedLang,
        ];
    }
}
