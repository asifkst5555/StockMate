<?php

namespace App\Services\AI\Voice;

use App\Models\AI\AiModel;
use App\Models\AI\AiProvider;
use App\Services\AI\Contracts\STTProviderInterface;
use App\Services\AI\Contracts\TTSProviderInterface;
use App\Services\AI\DTO\AIHealthResultDTO;
use App\Services\AI\Providers\AIProviderException;
use App\Services\AI\Providers\AIRequestRouter;
use App\Services\AI\Security\UrlSafetyValidator;
use Illuminate\Support\Facades\Http;

class VoiceProviderManager
{
    public function __construct(
        private readonly AIRequestRouter $router,
        private readonly UrlSafetyValidator $urlValidator,
    ) {
    }

    /**
     * @return array{provider: STTProviderInterface, model: ?AiModel, provider_slug: string, model_key: string, max_retries: int}
     */
    public function resolveStt(): array
    {
        return $this->resolveSttCandidates()[0];
    }

    /**
     * @return array<int, array{provider: STTProviderInterface, model: ?AiModel, provider_slug: string, model_key: string, max_retries: int}>
     */
    public function resolveSttCandidates(): array
    {
        $resolved = [];
        foreach ($this->router->resolveCandidates('voice_stt', 'stt') as $candidate) {
            $entry = $this->buildSttEntry($candidate->provider, $candidate->model, $candidate->isStub());
            if ($entry !== null) {
                $resolved[] = $entry;
            }
        }

        if (empty($resolved) && app()->environment('testing') && (bool) config('ai.allow_stub_fallback', false)) {
            $resolved[] = [
                'provider' => app(StubVoiceProvider::class),
                'model' => null,
                'provider_slug' => 'stub',
                'model_key' => 'stub-stt',
                'max_retries' => 0,
            ];
        }

        if (empty($resolved)) {
            throw new AIProviderException('No active Speech-to-Text provider is configured. Enable a Gemini, OpenAI, or Groq STT model in Super Admin -> AI Management.', 503, 'no_voice_provider', false);
        }

        return $resolved;
    }

    /**
     * @return array{provider: TTSProviderInterface, model: ?AiModel, provider_slug: string, model_key: string, max_retries: int}
     */
    public function resolveTts(): array
    {
        return $this->resolveTtsCandidates()[0];
    }

    /**
     * @return array<int, array{provider: TTSProviderInterface, model: ?AiModel, provider_slug: string, model_key: string, max_retries: int}>
     */
    public function resolveTtsCandidates(): array
    {
        $resolved = [];
        foreach ($this->router->resolveCandidates('voice_tts', 'tts') as $candidate) {
            $entry = $this->buildTtsEntry($candidate->provider, $candidate->model, $candidate->isStub());
            if ($entry !== null) {
                $resolved[] = $entry;
            }
        }

        if (empty($resolved) && app()->environment('testing') && (bool) config('ai.allow_stub_fallback', false)) {
            $resolved[] = [
                'provider' => app(StubVoiceProvider::class),
                'model' => null,
                'provider_slug' => 'stub',
                'model_key' => 'stub-tts',
                'max_retries' => 0,
            ];
        }

        if (empty($resolved)) {
            throw new AIProviderException('No active Text-to-Speech provider is configured. Enable a Gemini or OpenAI TTS model in Super Admin -> AI Management.', 503, 'no_voice_provider', false);
        }

        return $resolved;
    }

    /**
     * @return array{provider: AiProvider, model: AiModel, api_key: string, base_url: string}
     */
    public function resolveLive(): array
    {
        foreach ($this->router->resolveCandidates('voice_live', 'live_voice') as $candidate) {
            $provider = $candidate->provider;
            $model = $candidate->model;
            if (! $provider || ! $model || $provider->driver !== AiProvider::DRIVER_GEMINI) {
                continue;
            }

            $key = $provider->getPlainApiKey();
            if (! filled($key)) {
                continue;
            }

            $baseUrl = trim((string) ($provider->base_url ?: 'https://generativelanguage.googleapis.com'));
            $baseUrl = preg_replace('#/v1(alpha|beta)/?$#i', '', rtrim($baseUrl, '/')) ?: 'https://generativelanguage.googleapis.com';
            try {
                $baseUrl = $this->urlValidator->validate($baseUrl);
            } catch (\InvalidArgumentException) {
                continue;
            }

            return [
                'provider' => $provider,
                'model' => $model,
                'api_key' => (string) $key,
                'base_url' => $baseUrl,
            ];
        }

        throw new AIProviderException('Live Voice requires an active Google Gemini provider with an active live_voice model (e.g. gemini-2.5-flash-native-audio-latest).', 503, 'no_live_voice_provider', false);
    }

    public function testCapability(AiProvider $provider, ?AiModel $model, string $capability): AIHealthResultDTO
    {
        $startedAt = microtime(true);
        $key = $provider->getPlainApiKey();
        if (! filled($key)) {
            return new AIHealthResultDTO(false, 0, 422, 'No API key configured for this provider.');
        }

        try {
            if ($capability === 'tts') {
                $entry = $this->buildTtsEntry($provider, $model, false);
                if (! $entry) {
                    return new AIHealthResultDTO(false, 0, 422, 'Provider/model cannot perform TTS.');
                }
                $res = $entry['provider']->synthesize('Hello, StockMate voice output is active and ready.', 'en');
                $ms = max(1, (int) round((microtime(true) - $startedAt) * 1000));

                return new AIHealthResultDTO(true, $ms, 200, sprintf('TTS verified (%d bytes, %s).', strlen($res['audio_binary']), $res['mime_type']));
            }

            if ($capability === 'stt') {
                $entry = $this->buildSttEntry($provider, $model, false);
                if (! $entry) {
                    return new AIHealthResultDTO(false, 0, 422, 'Provider/model cannot perform STT.');
                }
                // Generate tiny valid silent 0.3s PCM WAV clip for real endpoint probe
                $wav = $this->tinySilentWav();
                $tmp = tempnam(sys_get_temp_dir(), 'sm_stt_probe_');
                file_put_contents($tmp, $wav);
                try {
                    $entry['provider']->transcribe($tmp, 'audio/wav', 'en');
                } finally {
                    @unlink($tmp);
                }
                $ms = max(1, (int) round((microtime(true) - $startedAt) * 1000));

                return new AIHealthResultDTO(true, $ms, 200, 'STT endpoint verified.');
            }

            if ($capability === 'live_voice') {
                if ($provider->driver !== AiProvider::DRIVER_GEMINI) {
                    return new AIHealthResultDTO(false, 0, 422, 'Live Voice real-time bidirectional streaming is currently supported only by Google Gemini Live API.');
                }
                $modelKey = $model?->model_key ?: 'gemini-2.5-flash-native-audio-latest';
                $baseRoot = preg_replace('#/v1(alpha|beta)/?$#i', '', rtrim((string) ($provider->base_url ?: 'https://generativelanguage.googleapis.com'), '/')) ?: 'https://generativelanguage.googleapis.com';
                $resp = Http::timeout(15)->withHeaders(['x-goog-api-key' => $key])->post("{$baseRoot}/v1alpha/auth_tokens", [
                    'uses' => 1,
                    'expireTime' => gmdate('Y-m-d\TH:i:s\Z', time() + 120),
                    'newSessionExpireTime' => gmdate('Y-m-d\TH:i:s\Z', time() + 60),
                    'bidiGenerateContentSetup' => [
                        'model' => "models/{$modelKey}",
                        'generationConfig' => ['responseModalities' => ['AUDIO']],
                    ],
                ]);
                $ms = max(1, (int) round((microtime(true) - $startedAt) * 1000));
                if (! $resp->successful() || empty($resp->json('name'))) {
                    throw AIProviderException::fromHttpFailure($resp->status(), $resp->body(), 'gemini-live');
                }

                return new AIHealthResultDTO(true, $ms, 200, 'Gemini Live ephemeral token minting verified.');
            }

            return new AIHealthResultDTO(false, 0, 422, "Unknown capability '{$capability}'.");
        } catch (AIProviderException $e) {
            return new AIHealthResultDTO(false, (int) round((microtime(true) - $startedAt) * 1000), $e->httpStatus, $e->getMessage());
        }
    }

    /**
     * @return array{provider: STTProviderInterface, model: ?AiModel, provider_slug: string, model_key: string, max_retries: int}|null
     */
    private function buildSttEntry(?AiProvider $provider, ?AiModel $model, bool $isStub): ?array
    {
        if ($isStub || ! $provider || $provider->driver === AiProvider::DRIVER_STUB) {
            return app()->environment('testing') ? [
                'provider' => app(StubVoiceProvider::class),
                'model' => $model,
                'provider_slug' => $provider?->slug ?? 'stub',
                'model_key' => $model?->model_key ?? 'stub-stt',
                'max_retries' => 0,
            ] : null;
        }

        $key = $provider->getPlainApiKey();
        if (! filled($key)) {
            return null;
        }

        $baseUrl = $this->validatedBaseUrl($provider);
        if ($baseUrl === false) {
            return null;
        }

        $timeout = (int) ($provider->timeout_seconds ?? 30);
        $maxRetries = max(0, min(2, (int) ($provider->max_retries ?? 1)));
        $modelKey = $model?->model_key ?? 'whisper-1';

        if ($provider->driver === AiProvider::DRIVER_GEMINI) {
            if ($this->isLegacyGoogleCloudVoiceModel($modelKey)) {
                return [
                    'provider' => new GoogleCloudVoiceProvider(apiKey: (string) $key, timeoutSeconds: $timeout),
                    'model' => $model,
                    'provider_slug' => $provider->slug,
                    'model_key' => $modelKey,
                    'max_retries' => $maxRetries,
                ];
            }

            return [
                'provider' => new GeminiVoiceProvider(
                    apiKey: (string) $key,
                    baseUrl: $baseUrl !== '' ? $baseUrl : 'https://generativelanguage.googleapis.com/v1beta',
                    sttModel: $modelKey,
                    timeoutSeconds: $timeout,
                ),
                'model' => $model,
                'provider_slug' => $provider->slug,
                'model_key' => $modelKey,
                'max_retries' => $maxRetries,
            ];
        }

        if (str_contains(strtolower($provider->slug . ' ' . $baseUrl), 'groq')) {
            return [
                'provider' => new GroqWhisperVoiceProvider(
                    apiKey: (string) $key,
                    baseUrl: $baseUrl !== '' ? $baseUrl : 'https://api.groq.com/openai/v1',
                    model: $modelKey,
                    timeoutSeconds: $timeout,
                ),
                'model' => $model,
                'provider_slug' => $provider->slug,
                'model_key' => $modelKey,
                'max_retries' => $maxRetries,
            ];
        }

        return [
            'provider' => new OpenAIVoiceProvider(
                apiKey: (string) $key,
                baseUrl: $baseUrl !== '' ? $baseUrl : 'https://api.openai.com/v1',
                sttModel: $modelKey,
                timeoutSeconds: $timeout,
            ),
            'model' => $model,
            'provider_slug' => $provider->slug,
            'model_key' => $modelKey,
            'max_retries' => $maxRetries,
        ];
    }

    /**
     * @return array{provider: TTSProviderInterface, model: ?AiModel, provider_slug: string, model_key: string, max_retries: int}|null
     */
    private function buildTtsEntry(?AiProvider $provider, ?AiModel $model, bool $isStub): ?array
    {
        if ($isStub || ! $provider || $provider->driver === AiProvider::DRIVER_STUB) {
            return app()->environment('testing') ? [
                'provider' => app(StubVoiceProvider::class),
                'model' => $model,
                'provider_slug' => $provider?->slug ?? 'stub',
                'model_key' => $model?->model_key ?? 'stub-tts',
                'max_retries' => 0,
            ] : null;
        }

        $key = $provider->getPlainApiKey();
        if (! filled($key)) {
            return null;
        }

        $baseUrl = $this->validatedBaseUrl($provider);
        if ($baseUrl === false) {
            return null;
        }

        $timeout = (int) ($provider->timeout_seconds ?? 30);
        $maxRetries = max(0, min(2, (int) ($provider->max_retries ?? 1)));
        $modelKey = $model?->model_key ?? 'gpt-4o-mini-tts';

        if ($provider->driver === AiProvider::DRIVER_GEMINI) {
            if ($this->isLegacyGoogleCloudVoiceModel($modelKey)) {
                return [
                    'provider' => new GoogleCloudVoiceProvider(apiKey: (string) $key, timeoutSeconds: $timeout),
                    'model' => $model,
                    'provider_slug' => $provider->slug,
                    'model_key' => $modelKey,
                    'max_retries' => $maxRetries,
                ];
            }

            return [
                'provider' => new GeminiVoiceProvider(
                    apiKey: (string) $key,
                    baseUrl: $baseUrl !== '' ? $baseUrl : 'https://generativelanguage.googleapis.com/v1beta',
                    ttsModel: $modelKey,
                    timeoutSeconds: $timeout,
                ),
                'model' => $model,
                'provider_slug' => $provider->slug,
                'model_key' => $modelKey,
                'max_retries' => $maxRetries,
            ];
        }

        return [
            'provider' => new OpenAIVoiceProvider(
                apiKey: (string) $key,
                baseUrl: $baseUrl !== '' ? $baseUrl : 'https://api.openai.com/v1',
                ttsModel: $modelKey,
                timeoutSeconds: $timeout,
            ),
            'model' => $model,
            'provider_slug' => $provider->slug,
            'model_key' => $modelKey,
            'max_retries' => $maxRetries,
        ];
    }

    private function validatedBaseUrl(AiProvider $provider): string|false
    {
        $baseUrl = (string) ($provider->base_url ?? '');
        if ($baseUrl === '') {
            return '';
        }

        try {
            return $this->urlValidator->validate($baseUrl);
        } catch (\InvalidArgumentException) {
            return false;
        }
    }

    private function isLegacyGoogleCloudVoiceModel(string $modelKey): bool
    {
        return (bool) preg_match('/-(Standard|Wavenet|Neural2|Chirp|Polyglot)-/i', $modelKey);
    }

    private function tinySilentWav(): string
    {
        $pcm = str_repeat("\x00\x00", 2400); // 0.3s @ 8kHz mono 16-bit
        $len = strlen($pcm);

        return 'RIFF' . pack('V', 36 + $len) . 'WAVEfmt ' . pack('VvvVVvv', 16, 1, 1, 8000, 16000, 2, 16) . 'data' . pack('V', $len) . $pcm;
    }
}
