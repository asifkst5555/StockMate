<?php

namespace App\Services\AI\Providers;

use App\Models\AI\AiProvider;

class OpenAICompatibleProvider extends AbstractOpenAICompatibleProvider
{
    public function __construct(
        string $apiKey,
        string $baseUrl,
        int $timeoutSeconds = 30,
        array $extraHeaders = [],
        private readonly string $driverLabel = AiProvider::DRIVER_OPENAI_COMPATIBLE,
    ) {
        parent::__construct($apiKey, $baseUrl, $timeoutSeconds, $extraHeaders);
    }

    public function driver(): string
    {
        return $this->driverLabel;
    }
}
