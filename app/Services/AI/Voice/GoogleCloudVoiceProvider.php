<?php

namespace App\Services\AI\Voice;

use App\Services\AI\Contracts\STTProviderInterface;
use App\Services\AI\Contracts\TTSProviderInterface;
use App\Services\AI\Providers\AIProviderException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class GoogleCloudVoiceProvider implements STTProviderInterface, TTSProviderInterface
{
    public function __construct(
        private readonly string $apiKey,
        private readonly string $sttBaseUrl = 'https://speech.googleapis.com/v1',
        private readonly string $ttsBaseUrl = 'https://texttospeech.googleapis.com/v1',
        private readonly int $timeoutSeconds = 30,
    ) {
    }

    public function driver(): string
    {
        return 'google_cloud';
    }

    public function transcribe(string $filePath, string $mimeType, string $language = 'auto', array $options = []): array
    {
        $langCode = $language === 'bn' ? 'bn-BD' : 'en-US';
        $altCodes = $language === 'auto' ? ['bn-BD', 'en-US'] : [];
        $encoding = str_contains($mimeType, 'wav') ? 'LINEAR16' : (str_contains($mimeType, 'mp3') || str_contains($mimeType, 'mpeg') ? 'MP3' : 'WEBM_OPUS');

        $url = rtrim($this->sttBaseUrl, '/') . '/speech:recognize?key=' . urlencode($this->apiKey);
        $config = [
            'encoding' => $encoding,
            'languageCode' => $langCode,
            'enableAutomaticPunctuation' => true,
        ];
        if (! empty($altCodes)) {
            $config['alternativeLanguageCodes'] = $altCodes;
        }

        try {
            $response = Http::timeout($this->timeoutSeconds)->post($url, [
                'config' => $config,
                'audio' => ['content' => base64_encode(file_get_contents($filePath) ?: '')],
            ]);
        } catch (ConnectionException $e) {
            throw new AIProviderException('[google-stt] Connection error: ' . $e->getMessage(), null, 'connection_error', true, false, $e);
        }

        if (! $response->successful()) {
            throw AIProviderException::fromHttpFailure($response->status(), $response->body(), 'google-stt');
        }

        $results = $response->json('results', []);
        $transcript = collect($results)
            ->map(fn ($r) => (string) ($r['alternatives'][0]['transcript'] ?? ''))
            ->filter()
            ->implode(' ');

        return [
            'text' => trim($transcript),
            'language' => $language === 'bn' ? 'bn' : 'en',
            'duration_seconds' => 0.0,
        ];
    }

    public function synthesize(string $text, string $language = 'auto', ?string $voice = null): array
    {
        $resolvedLang = $language === 'auto'
            ? (preg_match('/[\x{0980}-\x{09FF}]/u', $text) === 1 ? 'bn' : 'en')
            : $language;

        $langCode = $resolvedLang === 'bn' ? 'bn-IN' : 'en-US';
        $voiceName = $voice ?: ($resolvedLang === 'bn' ? 'bn-IN-Standard-A' : 'en-US-Standard-F');

        $url = rtrim($this->ttsBaseUrl, '/') . '/text:synthesize?key=' . urlencode($this->apiKey);

        try {
            $response = Http::timeout($this->timeoutSeconds)->post($url, [
                'input' => ['text' => $text],
                'voice' => ['languageCode' => $langCode, 'name' => $voiceName],
                'audioConfig' => ['audioEncoding' => 'MP3'],
            ]);
        } catch (ConnectionException $e) {
            throw new AIProviderException('[google-tts] Connection error: ' . $e->getMessage(), null, 'connection_error', true, false, $e);
        }

        if (! $response->successful()) {
            throw AIProviderException::fromHttpFailure($response->status(), $response->body(), 'google-tts');
        }

        $audioContent = (string) ($response->json('audioContent') ?? '');
        $decoded = base64_decode($audioContent, true);
        if ($decoded === false || $decoded === '') {
            throw new AIProviderException('[google-tts] Empty audio response.', 502, 'empty_audio', true);
        }

        return [
            'audio_binary' => $decoded,
            'mime_type' => 'audio/mpeg',
            'chars' => mb_strlen($text),
            'language' => $resolvedLang,
        ];
    }
}
