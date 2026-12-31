<?php

namespace App\Services\AI\Voice;

use App\Services\AI\Contracts\STTProviderInterface;
use App\Services\AI\Contracts\TTSProviderInterface;
use App\Services\AI\Providers\AIProviderException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class GeminiVoiceProvider implements STTProviderInterface, TTSProviderInterface
{
    public const PREBUILT_VOICES = [
        'Kore',
        'Aoede',
        'Puck',
        'Charon',
        'Fenrir',
        'Leda',
        'Orus',
        'Zephyr',
    ];

    public function __construct(
        private readonly string $apiKey,
        private readonly string $baseUrl = 'https://generativelanguage.googleapis.com/v1beta',
        private readonly string $sttModel = 'gemini-3.5-flash-lite',
        private readonly string $ttsModel = 'gemini-2.5-flash-preview-tts',
        private readonly int $timeoutSeconds = 30,
    ) {
    }

    public function driver(): string
    {
        return 'gemini';
    }

    public function transcribe(string $filePath, string $mimeType, string $language = 'auto', array $options = []): array
    {
        $bytes = @file_get_contents($filePath);
        if ($bytes === false || strlen($bytes) === 0) {
            throw new AIProviderException('[gemini-stt] Audio payload is empty.', 422, 'empty_audio', false);
        }

        // Gemini inline_data enforces <= 20 MB total payload size.
        if (strlen($bytes) > 15 * 1024 * 1024) {
            throw new AIProviderException('[gemini-stt] Audio file exceeds inline transcription limit (15 MB).', 422, 'audio_too_large', false);
        }

        $cleanMime = strtolower(trim(explode(';', $mimeType)[0] ?: 'audio/webm'));
        if ($cleanMime === 'video/webm') {
            $cleanMime = 'audio/webm';
        } elseif ($cleanMime === 'audio/m4a' || $cleanMime === 'audio/x-m4a') {
            $cleanMime = 'audio/mp4';
        } elseif ($cleanMime === 'audio/x-wav') {
            $cleanMime = 'audio/wav';
        } elseif ($cleanMime === 'audio/mp3') {
            $cleanMime = 'audio/mpeg';
        }

        $langInstruction = match ($language) {
            'bn' => 'Default store language is Bangla (বাংলা). Understand both Bangla and English speech naturally: transcribe Bangla in Bengali script and English in Latin script without forcing translation.',
            'en' => 'Default store language is English. Understand both English and Bangla (বাংলা) speech naturally: transcribe English in Latin script and Bangla in Bengali script without forcing translation.',
            default => 'Bangla or English speech. Keep Bangla in Bengali script and English in Latin script.',
        };

        $prompt = "Accurate retail POS STT. {$langInstruction} Return JSON {\"text\":\"...\",\"language\":\"bn|en\"}. Empty text if silence.";

        $url = rtrim($this->baseUrl, '/') . "/models/{$this->sttModel}:generateContent";

        $genConfig = [
            'temperature' => 0.0,
            'maxOutputTokens' => 256,
            'responseMimeType' => 'application/json',
        ];
        $disableThinkCacheKey = "ai:gemini_no_think:{$this->sttModel}";
        $tryThinkingZero = str_starts_with($this->sttModel, 'gemini-2.5')
            && ! \Illuminate\Support\Facades\Cache::get($disableThinkCacheKey, false);

        $buildBody = static function (array $gc) use ($cleanMime, $bytes, $prompt): array {
            return [
                'contents' => [[
                    'parts' => [
                        [
                            'inline_data' => [
                                'mime_type' => $cleanMime,
                                'data' => base64_encode($bytes),
                            ],
                        ],
                        ['text' => $prompt],
                    ],
                ]],
                'generationConfig' => $gc,
            ];
        };

        try {
            $headers = [
                'x-goog-api-key' => $this->apiKey,
                'Content-Type' => 'application/json',
            ];
            $cfgWithThink = $tryThinkingZero
                ? array_merge($genConfig, ['thinkingConfig' => ['thinkingBudget' => 0]])
                : $genConfig;

            $response = Http::timeout($this->timeoutSeconds)
                ->withHeaders($headers)
                ->post($url, $buildBody($cfgWithThink));

            if ($tryThinkingZero && $response->status() === 400) {
                \Illuminate\Support\Facades\Cache::put($disableThinkCacheKey, true, 86400);
                $response = Http::timeout($this->timeoutSeconds)
                    ->withHeaders($headers)
                    ->post($url, $buildBody($genConfig));
            }
        } catch (ConnectionException $e) {
            throw new AIProviderException('[gemini-stt] Connection error: ' . $e->getMessage(), null, 'connection_error', true, false, $e);
        }

        if (! $response->successful()) {
            throw AIProviderException::fromHttpFailure($response->status(), $response->body(), 'gemini-stt');
        }

        $rawText = $this->extractFirstText($response->json() ?? []);
        $decoded = json_decode($rawText, true);

        $transcript = is_array($decoded) && array_key_exists('text', $decoded)
            ? trim((string) $decoded['text'])
            : trim($rawText);

        $detectedLang = is_array($decoded) && in_array($decoded['language'] ?? '', ['en', 'bn'], true)
            ? (string) $decoded['language']
            : (preg_match('/[\x{0980}-\x{09FF}]/u', $transcript) === 1 ? 'bn' : ($language === 'bn' ? 'bn' : 'en'));

        return [
            'text' => $transcript,
            'language' => $detectedLang,
            'duration_seconds' => $this->estimateAudioSeconds($bytes, $cleanMime),
        ];
    }

    public function synthesize(string $text, string $language = 'auto', ?string $voice = null): array
    {
        $cleanText = trim($text);
        if ($cleanText === '') {
            throw new AIProviderException('[gemini-tts] Cannot synthesize empty text.', 422, 'empty_tts_text', false);
        }

        $resolvedLang = $language === 'auto'
            ? (preg_match('/[\x{0980}-\x{09FF}]/u', $cleanText) === 1 ? 'bn' : 'en')
            : $language;

        $selectedVoice = ($voice && in_array($voice, self::PREBUILT_VOICES, true))
            ? $voice
            : ($resolvedLang === 'bn' ? 'Aoede' : 'Kore');

        $url = rtrim($this->baseUrl, '/') . "/models/{$this->ttsModel}:generateContent";
        $payloadFor = static fn (string $promptText): array => [
            'contents' => [[
                'parts' => [['text' => $promptText]],
            ]],
            'generationConfig' => [
                'responseModalities' => ['AUDIO'],
                'speechConfig' => [
                    'voiceConfig' => [
                        'prebuiltVoiceConfig' => [
                            'voiceName' => $selectedVoice,
                        ],
                    ],
                ],
            ],
        ];

        try {
            $headers = [
                'x-goog-api-key' => $this->apiKey,
                'Content-Type' => 'application/json',
            ];
            $response = Http::timeout($this->timeoutSeconds)->withHeaders($headers)->post($url, $payloadFor($cleanText));

            if ($response->status() === 400 && str_contains(strtolower($response->body()), 'model tried to generate text')) {
                $response = Http::timeout($this->timeoutSeconds)
                    ->withHeaders($headers)
                    ->post($url, $payloadFor("Read the following text aloud naturally:\n" . $cleanText));
            }
        } catch (ConnectionException $e) {
            throw new AIProviderException('[gemini-tts] Connection error: ' . $e->getMessage(), null, 'connection_error', true, false, $e);
        }

        if (! $response->successful()) {
            throw AIProviderException::fromHttpFailure($response->status(), $response->body(), 'gemini-tts');
        }

        $inline = $this->extractAudioInlineData($response->json() ?? []);
        if (! $inline || empty($inline['data'])) {
            throw new AIProviderException('[gemini-tts] Empty audio response returned.', 502, 'empty_audio', true);
        }

        $rawAudio = base64_decode((string) $inline['data'], true);
        if ($rawAudio === false || $rawAudio === '') {
            throw new AIProviderException('[gemini-tts] Invalid audio encoding returned.', 502, 'invalid_audio', true);
        }

        $mimeType = strtolower((string) ($inline['mimeType'] ?? 'audio/L16;codec=pcm;rate=24000'));
        if (str_contains($mimeType, 'l16') || str_contains($mimeType, 'pcm')) {
            $sampleRate = 24000;
            if (preg_match('/rate=(\d+)/i', $mimeType, $m)) {
                $sampleRate = max(8000, min(96000, (int) $m[1]));
            }
            $audioBinary = $this->pcmToWav($rawAudio, $sampleRate);
            $outMime = 'audio/wav';
        } else {
            $audioBinary = $rawAudio;
            $outMime = explode(';', $mimeType)[0] ?: 'audio/wav';
        }

        return [
            'audio_binary' => $audioBinary,
            'mime_type' => $outMime,
            'chars' => mb_strlen($cleanText),
            'language' => $resolvedLang,
        ];
    }

    /**
     * Wrap signed 16-bit little-endian mono PCM audio in a standard RIFF WAVE header.
     */
    private function pcmToWav(string $pcmBytes, int $sampleRate = 24000, int $channels = 1, int $bitsPerSample = 16): string
    {
        $dataLen = strlen($pcmBytes);
        $byteRate = $sampleRate * $channels * ($bitsPerSample / 8);
        $blockAlign = $channels * ($bitsPerSample / 8);

        return 'RIFF'
            . pack('V', 36 + $dataLen)
            . 'WAVEfmt '
            . pack('VvvVVvv', 16, 1, $channels, $sampleRate, (int) $byteRate, (int) $blockAlign, $bitsPerSample)
            . 'data'
            . pack('V', $dataLen)
            . $pcmBytes;
    }

    /**
     * @param  array<string, mixed>  $json
     */
    private function extractFirstText(array $json): string
    {
        $parts = data_get($json, 'candidates.0.content.parts', []);
        $chunks = [];
        foreach ($parts as $part) {
            if (isset($part['text']) && is_string($part['text']) && empty($part['thought'])) {
                $chunks[] = $part['text'];
            }
        }

        return trim(implode("\n", $chunks));
    }

    /**
     * @param  array<string, mixed>  $json
     * @return array<string, mixed>|null
     */
    private function extractAudioInlineData(array $json): ?array
    {
        $parts = data_get($json, 'candidates.0.content.parts', []);
        foreach ($parts as $part) {
            $inline = $part['inlineData'] ?? $part['inline_data'] ?? null;
            if (is_array($inline) && ! empty($inline['data'])) {
                return $inline;
            }
        }

        return null;
    }

    private function estimateAudioSeconds(string $bytes, string $mime): float
    {
        if (str_contains($mime, 'wav') && strlen($bytes) > 44 && str_starts_with($bytes, 'RIFF')) {
            $byteRate = unpack('Vrate', substr($bytes, 28, 4))['rate'] ?? 0;
            if ($byteRate > 0) {
                return round(max(0.5, (strlen($bytes) - 44) / $byteRate), 2);
            }
        }

        // Compressed speech (~24-32 kbps typical Opus/MP3)
        return round(max(1.0, strlen($bytes) / 4000.0), 2);
    }
}
