<?php

namespace App\Services\AI\Providers;

use App\Models\AI\AiProvider;

class OpenAIProvider extends AbstractOpenAICompatibleProvider
{
    public function driver(): string
    {
        return AiProvider::DRIVER_OPENAI;
    }
}
