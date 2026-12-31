<?php

namespace App\Services\AI\Providers;

use App\Models\AI\AiModel;
use App\Services\AI\Contracts\AIProviderInterface;
use App\Services\AI\DTO\AIHealthResultDTO;
use App\Services\AI\DTO\AIRequestDTO;
use App\Services\AI\DTO\AIResponseDTO;
use App\Services\AI\DTO\AIToolCallDTO;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

abstract class AbstractOpenAICompatibleProvider implements AIProviderInterface
{
    /**
     * @param  array<string, string>  $extraHeaders
     */
    public function __construct(
        protected readonly string $apiKey,
        protected readonly string $baseUrl,
        protected readonly int $timeoutSeconds = 30,
        protected readonly array $extraHeaders = [],
    ) {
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
        $payload = $this->buildPayload($request, false);

        try {
            $response = $this->client($request->timeoutSeconds)
                ->post($this->endpoint('chat/completions'), $payload);
        } catch (ConnectionException $e) {
            throw new AIProviderException(
                sprintf('[%s] Connection timeout or network error: %s', $this->driver(), $e->getMessage()),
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
        $payload = $this->buildPayload($request, true);

        try {
            $response = $this->client($request->timeoutSeconds)
                ->withOptions(['stream' => true])
                ->post($this->endpoint('chat/completions'), $payload);
        } catch (ConnectionException $e) {
            throw new AIProviderException(
                sprintf('[%s] Streaming connection error: %s', $this->driver(), $e->getMessage()),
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
        $fullContent = '';
        $finishReason = 'stop';
        $modelUsed = $request->model;
        $tokensIn = 0;
        $tokensOut = 0;
        $toolCallMap = [];

        while (! $psrBody->eof()) {
            $buffer .= $psrBody->read(4096);
            while (($nlPos = strpos($buffer, "\n")) !== false) {
                $line = trim(substr($buffer, 0, $nlPos));
                $buffer = substr($buffer, $nlPos + 1);

                if ($line === '' || ! str_starts_with($line, 'data:')) {
                    continue;
                }

                $dataStr = trim(substr($line, 5));
                if ($dataStr === '[DONE]') {
                    continue;
                }

                $chunk = json_decode($dataStr, true);
                if (! is_array($chunk)) {
                    continue;
                }

                if (! empty($chunk['model'])) {
                    $modelUsed = (string) $chunk['model'];
                }

                if (isset($chunk['usage'])) {
                    $tokensIn = (int) ($chunk['usage']['prompt_tokens'] ?? $tokensIn);
                    $tokensOut = (int) ($chunk['usage']['completion_tokens'] ?? $tokensOut);
                }

                $choice = $chunk['choices'][0] ?? null;
                if (! is_array($choice)) {
                    continue;
                }

                if (! empty($choice['finish_reason'])) {
                    $finishReason = (string) $choice['finish_reason'];
                }

                $deltaText = $choice['delta']['content'] ?? null;
                if (is_string($deltaText) && $deltaText !== '') {
                    $fullContent .= $deltaText;
                    $onChunk($deltaText);
                }

                foreach ($choice['delta']['tool_calls'] ?? [] as $tc) {
                    $idx = (int) ($tc['index'] ?? 0);
                    if (! isset($toolCallMap[$idx])) {
                        $toolCallMap[$idx] = ['id' => '', 'name' => '', 'arguments' => ''];
                    }
                    if (! empty($tc['id'])) {
                        $toolCallMap[$idx]['id'] = (string) $tc['id'];
                    }
                    if (! empty($tc['function']['name'])) {
                        $toolCallMap[$idx]['name'] .= (string) $tc['function']['name'];
                    }
                    if (isset($tc['function']['arguments'])) {
                        $toolCallMap[$idx]['arguments'] .= (string) $tc['function']['arguments'];
                    }
                }
            }
        }

        $toolCalls = $this->decodeToolCalls($toolCallMap);
        if ($fullContent === '' && empty($toolCalls)) {
            $fallbackJson = json_decode(trim($buffer), true);
            if (is_array($fallbackJson) && isset($fallbackJson['choices'])) {
                return $this->parseResponse($fallbackJson, $request->model, (int) round((microtime(true) - $startedAt) * 1000));
            }
        }

        return new AIResponseDTO(
            content: trim($fullContent),
            toolCalls: $toolCalls,
            finishReason: ! empty($toolCalls) ? 'tool_calls' : $finishReason,
            provider: $this->driver(),
            model: $modelUsed,
            tokensIn: $tokensIn,
            tokensOut: $tokensOut,
            durationMs: (int) round((microtime(true) - $startedAt) * 1000),
        );
    }

    public function testConnection(AiModel $model): AIHealthResultDTO
    {
        $startedAt = microtime(true);
        try {
            $response = $this->chat(new AIRequestDTO(
                model: $model->model_key,
                systemPrompt: 'Reply with OK.',
                messages: [['role' => 'user', 'content' => 'OK']],
                temperature: 0.0,
                maxTokens: 8,
                timeoutSeconds: min($this->timeoutSeconds, 15),
                featureKey: 'health_check',
            ));

            return new AIHealthResultDTO(
                ok: true,
                latencyMs: max(1, $response->durationMs),
                httpStatus: 200,
                message: 'Connection verified (' . $response->model . ').',
            );
        } catch (AIProviderException $e) {
            return new AIHealthResultDTO(
                ok: false,
                latencyMs: (int) round((microtime(true) - $startedAt) * 1000),
                httpStatus: $e->httpStatus,
                message: $e->getMessage(),
            );
        }
    }

    protected function client(int $timeoutSeconds): PendingRequest
    {
        $headers = array_merge([
            'Content-Type' => 'application/json',
        ], $this->extraHeaders);

        $request = Http::timeout(max(5, $timeoutSeconds))
            ->acceptJson()
            ->withHeaders($headers);

        if ($this->apiKey !== '') {
            $request = $request->withToken($this->apiKey);
        }

        return $request;
    }

    protected function endpoint(string $path): string
    {
        return rtrim($this->baseUrl, '/') . '/' . ltrim($path, '/');
    }

    /**
     * @return array<string, mixed>
     */
    protected function buildPayload(AIRequestDTO $request, bool $stream): array
    {
        $messages = [];
        if (trim($request->systemPrompt) !== '') {
            $messages[] = ['role' => 'system', 'content' => $request->systemPrompt];
        }

        foreach ($request->messages as $msg) {
            $messages[] = $msg;
        }

        $payload = [
            'model' => $request->model,
            'messages' => $messages,
            'temperature' => $request->temperature,
            'max_tokens' => $request->maxTokens,
        ];

        if ($stream) {
            $payload['stream'] = true;
            $payload['stream_options'] = ['include_usage' => true];
        }

        if ($request->jsonMode) {
            $payload['response_format'] = ['type' => 'json_object'];
        }

        if (! empty($request->tools)) {
            $payload['tools'] = array_map(static fn (array $tool) => [
                'type' => 'function',
                'function' => [
                    'name' => $tool['name'],
                    'description' => $tool['description'] ?? '',
                    'parameters' => $tool['parameters'] ?? ['type' => 'object', 'properties' => new \stdClass()],
                ],
            ], $request->tools);
        }

        return $payload;
    }

    protected function parseResponse(array $json, string $fallbackModel, int $durationMs): AIResponseDTO
    {
        $choice = $json['choices'][0] ?? [];
        $message = $choice['message'] ?? [];
        $rawContent = $message['content'] ?? '';
        $content = is_string($rawContent) ? trim($rawContent) : '';

        $toolCalls = [];
        foreach ($message['tool_calls'] ?? [] as $tc) {
            $argsRaw = $tc['function']['arguments'] ?? '{}';
            $args = is_string($argsRaw) ? (json_decode($argsRaw, true) ?? []) : (is_array($argsRaw) ? $argsRaw : []);
            $toolCalls[] = new AIToolCallDTO(
                id: (string) ($tc['id'] ?? uniqid('tc_', true)),
                name: (string) ($tc['function']['name'] ?? ''),
                arguments: is_array($args) ? $args : [],
            );
        }

        if ($content === '' && empty($toolCalls)) {
            throw new AIProviderException(
                sprintf('[%s] Empty response content returned by provider.', $this->driver()),
                httpStatus: 200,
                errorCode: 'empty_response',
                retryable: true,
            );
        }

        return new AIResponseDTO(
            content: $content,
            toolCalls: $toolCalls,
            finishReason: (string) ($choice['finish_reason'] ?? (! empty($toolCalls) ? 'tool_calls' : 'stop')),
            provider: $this->driver(),
            model: (string) ($json['model'] ?? $fallbackModel),
            tokensIn: (int) data_get($json, 'usage.prompt_tokens', 0),
            tokensOut: (int) data_get($json, 'usage.completion_tokens', 0),
            durationMs: $durationMs,
            rawUsage: (array) ($json['usage'] ?? []),
        );
    }

    /**
     * @param  array<int, array{id: string, name: string, arguments: string}>  $toolCallMap
     * @return array<int, AIToolCallDTO>
     */
    private function decodeToolCalls(array $toolCallMap): array
    {
        $calls = [];
        foreach ($toolCallMap as $tc) {
            if ($tc['name'] === '') {
                continue;
            }
            $decoded = json_decode($tc['arguments'] ?: '{}', true);
            $calls[] = new AIToolCallDTO(
                id: $tc['id'] !== '' ? $tc['id'] : uniqid('tc_', true),
                name: $tc['name'],
                arguments: is_array($decoded) ? $decoded : [],
            );
        }

        return $calls;
    }
}
