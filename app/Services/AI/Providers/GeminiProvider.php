<?php

namespace App\Services\AI\Providers;

use App\Models\AI\AiModel;
use App\Models\AI\AiProvider;
use App\Services\AI\Contracts\AIProviderInterface;
use App\Services\AI\DTO\AIHealthResultDTO;
use App\Services\AI\DTO\AIRequestDTO;
use App\Services\AI\DTO\AIResponseDTO;
use App\Services\AI\DTO\AIToolCallDTO;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

class GeminiProvider implements AIProviderInterface
{
    public function __construct(
        private readonly string $apiKey,
        private readonly string $baseUrl = 'https://generativelanguage.googleapis.com/v1beta',
        private readonly int $timeoutSeconds = 30,
        private readonly array $extraHeaders = [],
    ) {
    }

    public function driver(): string
    {
        return AiProvider::DRIVER_GEMINI;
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
        $startedAt = microtime(true);
        $url = rtrim($this->baseUrl, '/') . "/models/{$request->model}:generateContent";

        try {
            $response = $this->client($request->timeoutSeconds)->post($url, $this->buildBody($request));
        } catch (ConnectionException $e) {
            throw new AIProviderException(
                '[gemini] Connection timeout or network error: ' . $e->getMessage(),
                httpStatus: null,
                errorCode: 'connection_error',
                retryable: true,
                previous: $e,
            );
        }

        if (! $response->successful()) {
            throw AIProviderException::fromHttpFailure($response->status(), $response->body(), $this->driver());
        }

        $json = $response->json() ?? [];
        $durationMs = (int) round((microtime(true) - $startedAt) * 1000);

        return $this->parseResponse($json, $request->model, $durationMs);
    }

    public function stream(AIRequestDTO $request, callable $onChunk): AIResponseDTO
    {
        $startedAt = microtime(true);
        $url = rtrim($this->baseUrl, '/') . "/models/{$request->model}:streamGenerateContent?alt=sse";

        try {
            $response = $this->client($request->timeoutSeconds)
                ->withOptions(['stream' => true])
                ->post($url, $this->buildBody($request));
        } catch (ConnectionException $e) {
            throw new AIProviderException(
                '[gemini] Streaming connection error: ' . $e->getMessage(),
                httpStatus: null,
                errorCode: 'connection_error',
                retryable: true,
                previous: $e,
            );
        }

        if (! $response->successful()) {
            throw AIProviderException::fromHttpFailure($response->status(), $response->body(), $this->driver());
        }

        $psrBody = $response->toPsrResponse()->getBody();
        $buffer = '';
        $fullText = '';
        $toolCalls = [];
        $tokensIn = 0;
        $tokensOut = 0;

        while (! $psrBody->eof()) {
            $buffer .= $psrBody->read(4096);
            while (($nlPos = strpos($buffer, "\n")) !== false) {
                $line = trim(substr($buffer, 0, $nlPos));
                $buffer = substr($buffer, $nlPos + 1);
                if (! str_starts_with($line, 'data:')) {
                    continue;
                }

                $chunk = json_decode(trim(substr($line, 5)), true);
                if (! is_array($chunk)) {
                    continue;
                }

                $tokensIn = (int) data_get($chunk, 'usageMetadata.promptTokenCount', $tokensIn);
                $tokensOut = (int) data_get($chunk, 'usageMetadata.candidatesTokenCount', $tokensOut);

                foreach (data_get($chunk, 'candidates.0.content.parts', []) as $part) {
                    if (isset($part['text']) && is_string($part['text']) && $part['text'] !== '' && empty($part['thought'])) {
                        $fullText .= $part['text'];
                        $onChunk($part['text']);
                    }
                    if (isset($part['functionCall'])) {
                        $sig = $part['thoughtSignature'] ?? $part['thought_signature'] ?? null;
                        $toolCalls[] = new AIToolCallDTO(
                            id: uniqid('gem_', true),
                            name: (string) ($part['functionCall']['name'] ?? ''),
                            arguments: (array) ($part['functionCall']['args'] ?? []),
                            thoughtSignature: is_string($sig) && $sig !== '' ? $sig : null,
                        );
                    }
                }
            }
        }

        return new AIResponseDTO(
            content: trim($fullText),
            toolCalls: $toolCalls,
            finishReason: ! empty($toolCalls) ? 'tool_calls' : 'stop',
            provider: $this->driver(),
            model: $request->model,
            tokensIn: $tokensIn,
            tokensOut: $tokensOut,
            durationMs: (int) round((microtime(true) - $startedAt) * 1000),
        );
    }

    public function testConnection(AiModel $model): AIHealthResultDTO
    {
        $startedAt = microtime(true);
        try {
            $res = $this->chat(new AIRequestDTO(
                model: $model->model_key,
                systemPrompt: 'Reply with OK.',
                messages: [['role' => 'user', 'content' => 'OK']],
                temperature: 0.0,
                maxTokens: 8,
                timeoutSeconds: min($this->timeoutSeconds, 15),
                featureKey: 'health_check',
            ));

            return new AIHealthResultDTO(true, max(1, $res->durationMs), 200, 'Gemini connection verified.');
        } catch (AIProviderException $e) {
            return new AIHealthResultDTO(false, (int) round((microtime(true) - $startedAt) * 1000), $e->httpStatus, $e->getMessage());
        }
    }

    private function client(int $timeoutSeconds): PendingRequest
    {
        $headers = array_merge([
            'x-goog-api-key' => $this->apiKey,
            'Content-Type' => 'application/json',
        ], $this->extraHeaders);

        return Http::timeout(max(5, $timeoutSeconds))
            ->acceptJson()
            ->withHeaders($headers);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildBody(AIRequestDTO $request): array
    {
        $contents = [];
        foreach ($request->messages as $msg) {
            $role = $msg['role'] ?? 'user';
            if ($role === 'system') {
                continue;
            }

            if ($role === 'tool') {
                $frPart = [
                    'functionResponse' => [
                        'name' => (string) ($msg['name'] ?? 'tool'),
                        'response' => ['result' => $msg['content'] ?? ''],
                    ],
                ];
                $lastIdx = count($contents) - 1;
                if ($lastIdx >= 0 && ($contents[$lastIdx]['role'] ?? '') === 'user' && isset($contents[$lastIdx]['parts'][0]['functionResponse'])) {
                    $contents[$lastIdx]['parts'][] = $frPart;
                } else {
                    $contents[] = [
                        'role' => 'user',
                        'parts' => [$frPart],
                    ];
                }
                continue;
            }

            if ($role === 'assistant' && ! empty($msg['tool_calls'])) {
                $parts = [];
                if (filled($msg['content'] ?? null)) {
                    $parts[] = ['text' => (string) $msg['content']];
                }
                foreach ($msg['tool_calls'] as $tc) {
                    $args = $tc['function']['arguments'] ?? ($tc['arguments'] ?? []);
                    if (is_string($args)) {
                        $args = json_decode($args, true) ?? [];
                    }
                    $part = [
                        'functionCall' => [
                            'name' => (string) ($tc['function']['name'] ?? ($tc['name'] ?? '')),
                            'args' => empty($args) ? new \stdClass() : $args,
                        ],
                    ];
                    if (! empty($tc['thought_signature'])) {
                        $part['thoughtSignature'] = (string) $tc['thought_signature'];
                    }
                    $parts[] = $part;
                }
                $contents[] = ['role' => 'model', 'parts' => $parts];
                continue;
            }

            $contents[] = [
                'role' => $role === 'assistant' ? 'model' : 'user',
                'parts' => [['text' => (string) ($msg['content'] ?? '')]],
            ];
        }

        $body = [
            'contents' => $contents,
            'generationConfig' => [
                'temperature' => $request->temperature,
                'maxOutputTokens' => $request->maxTokens,
            ],
        ];

        if ($request->jsonMode) {
            $body['generationConfig']['responseMimeType'] = 'application/json';
        }

        if (trim($request->systemPrompt) !== '') {
            $body['system_instruction'] = ['parts' => [['text' => $request->systemPrompt]]];
        }

        if (! empty($request->tools)) {
            $body['tools'] = [[
                'functionDeclarations' => array_map(static fn (array $tool) => [
                    'name' => $tool['name'],
                    'description' => $tool['description'] ?? '',
                    'parameters' => $tool['parameters'] ?? ['type' => 'object', 'properties' => new \stdClass()],
                ], $request->tools),
            ]];
        }

        return $body;
    }

    private function parseResponse(array $json, string $model, int $durationMs): AIResponseDTO
    {
        $parts = data_get($json, 'candidates.0.content.parts', []);
        $texts = [];
        $toolCalls = [];

        foreach ($parts as $part) {
            if (isset($part['text']) && is_string($part['text']) && empty($part['thought'])) {
                $texts[] = $part['text'];
            }
            if (isset($part['functionCall'])) {
                $sig = $part['thoughtSignature'] ?? $part['thought_signature'] ?? null;
                $toolCalls[] = new AIToolCallDTO(
                    id: uniqid('gem_', true),
                    name: (string) ($part['functionCall']['name'] ?? ''),
                    arguments: (array) ($part['functionCall']['args'] ?? []),
                    thoughtSignature: is_string($sig) && $sig !== '' ? $sig : null,
                );
            }
        }

        $content = trim(implode("\n", $texts));
        if ($content === '' && empty($toolCalls)) {
            throw new AIProviderException('[gemini] Empty response content returned.', 200, 'empty_response', true);
        }

        return new AIResponseDTO(
            content: $content,
            toolCalls: $toolCalls,
            finishReason: ! empty($toolCalls) ? 'tool_calls' : 'stop',
            provider: $this->driver(),
            model: $model,
            tokensIn: (int) data_get($json, 'usageMetadata.promptTokenCount', 0),
            tokensOut: (int) data_get($json, 'usageMetadata.candidatesTokenCount', 0),
            durationMs: $durationMs,
            rawUsage: (array) ($json['usageMetadata'] ?? []),
        );
    }
}
