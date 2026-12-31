<?php

namespace App\Services\AI\Providers;

use App\Models\AI\AiModel;
use App\Models\AI\AiProvider;
use App\Services\AI\Contracts\AIProviderInterface;
use App\Services\AI\DTO\AIHealthResultDTO;
use App\Services\AI\DTO\AIRequestDTO;
use App\Services\AI\DTO\AIResponseDTO;

class StubAIProvider implements AIProviderInterface
{
    /** @var callable|null */
    private static $customResponder = null;

    public static function fakeUsing(?callable $responder): void
    {
        self::$customResponder = $responder;
    }

    public function driver(): string
    {
        return AiProvider::DRIVER_STUB;
    }

    public function supportsStreaming(): bool
    {
        return true;
    }

    public function supportsTools(): bool
    {
        return true;
    }

    public function chat(AIRequestDTO $request): AIResponseDTO
    {
        if (self::$customResponder !== null) {
            $res = (self::$customResponder)($request);
            if ($res instanceof AIResponseDTO) {
                return $res;
            }
        }

        $lastUser = '';
        foreach (array_reverse($request->messages) as $msg) {
            if (($msg['role'] ?? '') === 'user') {
                $lastUser = (string) ($msg['content'] ?? '');
                break;
            }
        }

        $isBangla = preg_match('/[\x{0980}-\x{09FF}]/u', $lastUser) === 1;
        $reply = $isBangla
            ? 'স্টকমেট এআই কোপাইলট প্রস্তুত। অনুগ্রহ করে লাইভ সেলস, স্টক বা রিপোর্টের প্রশ্ন জিজ্ঞাসা করুন।'
            : 'StockMate AI Copilot is active in offline stub mode. Configure an AI provider key in Super Admin -> AI Management for live responses.';

        return new AIResponseDTO(
            content: $reply,
            toolCalls: [],
            finishReason: 'stop',
            provider: $this->driver(),
            model: $request->model !== '' ? $request->model : 'stub-copilot',
            tokensIn: max(10, (int) ceil(strlen($lastUser) / 4)),
            tokensOut: max(12, (int) ceil(strlen($reply) / 4)),
            durationMs: 2,
        );
    }

    public function stream(AIRequestDTO $request, callable $onChunk): AIResponseDTO
    {
        $response = $this->chat($request);
        $words = preg_split('/(\s+)/u', $response->content, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$response->content];

        foreach ($words as $chunk) {
            if ($chunk !== '') {
                $onChunk($chunk);
            }
        }

        return $response;
    }

    public function testConnection(AiModel $model): AIHealthResultDTO
    {
        return new AIHealthResultDTO(true, 1, 200, 'Stub provider is healthy.');
    }
}
