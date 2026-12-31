<?php

namespace App\Services\AI\Voice;

use App\Services\AI\Config\AIConfigurationService;
use App\Services\AI\DTO\AICopilotContext;
use App\Services\AI\Providers\AIProviderException;
use App\Services\AI\Usage\AIBudgetGuard;
use App\Services\AI\Usage\AIUsageTracker;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;

class VoiceService
{
    public function __construct(
        private readonly VoiceProviderManager $providerManager,
        private readonly AIUsageTracker $usageTracker,
        private readonly AIBudgetGuard $budgetGuard,
        private readonly AIConfigurationService $configService,
    ) {
    }

    /**
     * @return array{text: string, language: string, duration_seconds: float, provider: string, model: string}
     */
    public function transcribeUpload(UploadedFile $file, AICopilotContext $context, string $language = 'auto'): array
    {
        if (! $this->configService->bool('ai_voice_enabled', 'ai.voice.enabled', true)) {
            throw new AIProviderException('Voice AI is disabled by platform configuration.', 503, 'voice_disabled');
        }

        $path = $file->getRealPath();
        $size = (int) ($file->getSize() ?: ($path ? (@filesize($path) ?: 0) : 0));
        if ($path === false || $size <= 0) {
            throw new AIProviderException('Uploaded audio recording is empty. Please try speaking again.', 422, 'empty_audio', false);
        }

        $maxKb = $this->configService->int('ai_voice_max_audio_kb', 'ai.voice.max_audio_kb', 10240, 256);
        if ($size > ($maxKb * 1024)) {
            throw new AIProviderException("Audio recording exceeds the {$maxKb} KB upload limit.", 422, 'audio_too_large', false);
        }

        $this->budgetGuard->assertAllowed($context, 'voice_stt');

        $startedAt = microtime(true);
        $candidates = $this->providerManager->resolveSttCandidates();
        $mime = $file->getMimeType() ?: ($file->getClientMimeType() ?: 'audio/webm');
        $lastException = null;

        foreach ($candidates as $resolved) {
            $maxRetries = $resolved['max_retries'] ?? 1;
            for ($attempt = 0; $attempt <= $maxRetries; $attempt++) {
                if ($attempt > 0) {
                    usleep((int) (150_000 * (2 ** ($attempt - 1))));
                }
                try {
                    $result = $resolved['provider']->transcribe($path, $mime, $language);
                    $durationMs = (int) round((microtime(true) - $startedAt) * 1000);
                    $audioSeconds = max(1.0, (float) ($result['duration_seconds'] ?? 1.0));

                    $this->usageTracker->recordVoiceUsage(
                        featureKey: 'voice_stt',
                        provider: $resolved['provider_slug'],
                        modelKey: $resolved['model_key'],
                        model: $resolved['model'],
                        audioSeconds: $audioSeconds,
                        ttsChars: 0,
                        durationMs: $durationMs,
                        tenantId: $context->tenantId,
                        storeId: $context->storeId,
                        userId: $context->user->id,
                    );

                    return [
                        'text' => $result['text'],
                        'language' => $result['language'],
                        'duration_seconds' => (float) ($result['duration_seconds'] ?? 0.0),
                        'provider' => $resolved['provider_slug'],
                        'model' => $resolved['model_key'],
                    ];
                } catch (AIProviderException $e) {
                    $lastException = $e;
                    $this->usageTracker->recordError(
                        featureKey: 'voice_stt',
                        provider: $resolved['provider_slug'],
                        model: $resolved['model_key'],
                        httpStatus: $e->httpStatus,
                        errorCode: $e->errorCode,
                        message: $e->getMessage(),
                        tenantId: $context->tenantId,
                        storeId: $context->storeId,
                        userId: $context->user->id,
                        durationMs: (int) round((microtime(true) - $startedAt) * 1000),
                    );
                    if ($e->httpStatus === 429 || ! $e->retryable) {
                        break;
                    }
                }
            }
        }

        throw $lastException ?? new AIProviderException('Speech-to-Text service is unavailable.', 503, 'voice_stt_failed');
    }

    /**
     * @return array{audio_binary: string, mime_type: string, chars: int, language: string, provider: string, model: string, voice: string, speed: float}
     */
    public function synthesizeSpeech(string $text, AICopilotContext $context, string $language = 'auto', ?string $voice = null, ?float $speed = null): array
    {
        if (! $this->configService->bool('ai_voice_enabled', 'ai.voice.enabled', true)) {
            throw new AIProviderException('Voice AI is disabled by platform configuration.', 503, 'voice_disabled');
        }

        $cleanInput = trim($text);
        if ($cleanInput === '') {
            throw new AIProviderException('Cannot synthesize speech for empty text.', 422, 'empty_tts_text', false);
        }

        $this->budgetGuard->assertAllowed($context, 'voice_tts');

        $maxChars = $this->configService->int('ai_voice_max_tts_chars', 'ai.voice.max_tts_chars', 1500, 100);
        $trimmed = mb_substr($cleanInput, 0, $maxChars);

        $defaultVoice = $this->configService->string('ai_voice_default_voice', 'ai.voice.default_voice', 'Kore');
        $resolvedVoice = filled($voice) ? (string) $voice : $defaultVoice;
        $resolvedSpeed = $speed ?? $this->configService->float('ai_voice_speaking_speed', 'ai.voice.default_speed', 1.0);
        $resolvedSpeed = max(0.5, min(2.0, $resolvedSpeed));

        $startedAt = microtime(true);
        $candidates = $this->providerManager->resolveTtsCandidates();
        $primary = $candidates[0] ?? null;

        // Fast repeat-phrase TTS micro-cache (eliminates duplicate upstream quota hits on short confirmations)
        $cacheable = ! app()->environment('testing') && mb_strlen($trimmed) <= 400 && $primary !== null;
        $cacheKey = $cacheable
            ? 'ai:voice_tts:v1:' . sha1(($primary['provider_slug'] ?? '') . '|' . ($primary['model_key'] ?? '') . '|' . $resolvedVoice . '|' . $language . '|' . $trimmed)
            : null;
        if ($cacheKey !== null) {
            $cached = Cache::get($cacheKey);
            if (is_array($cached) && ! empty($cached['audio_b64'])) {
                $audioBin = base64_decode((string) $cached['audio_b64'], true);
                if (is_string($audioBin) && $audioBin !== '') {
                    return [
                        'audio_binary' => $audioBin,
                        'mime_type' => (string) ($cached['mime_type'] ?? 'audio/wav'),
                        'chars' => (int) ($cached['chars'] ?? mb_strlen($trimmed)),
                        'language' => (string) ($cached['language'] ?? $language),
                        'provider' => (string) ($cached['provider'] ?? $primary['provider_slug']),
                        'model' => (string) ($cached['model'] ?? $primary['model_key']),
                        'voice' => $resolvedVoice,
                        'speed' => $resolvedSpeed,
                    ];
                }
            }
        }

        $lastException = null;

        foreach ($candidates as $resolved) {
            $maxRetries = $resolved['max_retries'] ?? 1;
            for ($attempt = 0; $attempt <= $maxRetries; $attempt++) {
                if ($attempt > 0) {
                    usleep((int) (150_000 * (2 ** ($attempt - 1))));
                }
                try {
                    $result = $resolved['provider']->synthesize($trimmed, $language, $resolvedVoice);
                    $durationMs = (int) round((microtime(true) - $startedAt) * 1000);

                    if ($cacheKey !== null && strlen((string) $result['audio_binary']) <= 1048576) {
                        Cache::put($cacheKey, [
                            'audio_b64' => base64_encode((string) $result['audio_binary']),
                            'mime_type' => $result['mime_type'],
                            'chars' => (int) ($result['chars'] ?? mb_strlen($trimmed)),
                            'language' => $result['language'],
                            'provider' => $resolved['provider_slug'],
                            'model' => $resolved['model_key'],
                        ], 600);
                    }

                    $this->usageTracker->recordVoiceUsage(
                        featureKey: 'voice_tts',
                        provider: $resolved['provider_slug'],
                        modelKey: $resolved['model_key'],
                        model: $resolved['model'],
                        audioSeconds: 0.0,
                        ttsChars: (int) ($result['chars'] ?? mb_strlen($trimmed)),
                        durationMs: $durationMs,
                        tenantId: $context->tenantId,
                        storeId: $context->storeId,
                        userId: $context->user->id,
                    );

                    return [
                        'audio_binary' => $result['audio_binary'],
                        'mime_type' => $result['mime_type'],
                        'chars' => (int) ($result['chars'] ?? mb_strlen($trimmed)),
                        'language' => $result['language'],
                        'provider' => $resolved['provider_slug'],
                        'model' => $resolved['model_key'],
                        'voice' => $resolvedVoice,
                        'speed' => $resolvedSpeed,
                    ];
                } catch (AIProviderException $e) {
                    $lastException = $e;
                    $this->usageTracker->recordError(
                        featureKey: 'voice_tts',
                        provider: $resolved['provider_slug'],
                        model: $resolved['model_key'],
                        httpStatus: $e->httpStatus,
                        errorCode: $e->errorCode,
                        message: $e->getMessage(),
                        tenantId: $context->tenantId,
                        storeId: $context->storeId,
                        userId: $context->user->id,
                        durationMs: (int) round((microtime(true) - $startedAt) * 1000),
                    );
                    if ($e->httpStatus === 429 || ! $e->retryable) {
                        break;
                    }
                }
            }
        }

        throw $lastException ?? new AIProviderException('Text-to-Speech service is unavailable.', 503, 'voice_tts_failed');
    }
}
