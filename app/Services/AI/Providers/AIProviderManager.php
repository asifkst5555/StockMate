<?php

namespace App\Services\AI\Providers;

use App\Models\AI\AiProvider;
use App\Services\AI\Contracts\AIProviderInterface;
use App\Services\AI\Security\UrlSafetyValidator;
use InvalidArgumentException;

class AIProviderManager
{
    public function __construct(private readonly UrlSafetyValidator $urlValidator)
    {
    }

    public function make(AiProvider $provider): AIProviderInterface
    {
        $driver = strtolower(trim($provider->driver));

        if ($driver === AiProvider::DRIVER_STUB) {
            return new StubAIProvider();
        }

        $apiKey = (string) ($provider->getPlainApiKey() ?? '');
        $timeout = max(5, (int) $provider->timeout_seconds);
        $extraHeaders = $provider->getCustomHeaders();

        $defaultUrl = match ($driver) {
            AiProvider::DRIVER_OPENAI => 'https://api.openai.com/v1',
            AiProvider::DRIVER_GEMINI => 'https://generativelanguage.googleapis.com/v1beta',
            AiProvider::DRIVER_ANTHROPIC => 'https://api.anthropic.com/v1',
            default => '',
        };

        $rawBaseUrl = filled($provider->base_url) ? (string) $provider->base_url : $defaultUrl;
        $allowLocal = $driver === AiProvider::DRIVER_CUSTOM || $driver === AiProvider::DRIVER_OPENAI_COMPATIBLE
            ? (bool) config('ai.allow_local_providers', false)
            : false;

        $baseUrl = $this->urlValidator->validate($rawBaseUrl, $allowLocal);

        return match ($driver) {
            AiProvider::DRIVER_OPENAI => new OpenAIProvider($apiKey, $baseUrl, $timeout, $extraHeaders),
            AiProvider::DRIVER_GEMINI => new GeminiProvider($apiKey, $baseUrl, $timeout, $extraHeaders),
            AiProvider::DRIVER_ANTHROPIC => new AnthropicProvider($apiKey, $baseUrl, $timeout, $extraHeaders),
            AiProvider::DRIVER_OPENAI_COMPATIBLE, AiProvider::DRIVER_CUSTOM => new OpenAICompatibleProvider(
                $apiKey,
                $baseUrl,
                $timeout,
                $extraHeaders,
                $driver
            ),
            default => throw new InvalidArgumentException("Unsupported AI driver: {$driver}"),
        };
    }
}
