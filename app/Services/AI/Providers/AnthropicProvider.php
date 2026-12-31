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

class AnthropicProvider implements AIProviderInterface
{
    public function __construct(
        private readonly string $apiKey,
        private readonly string $baseUrl = 'https://api.anthropic.com/v1',
        private readonly int $timeoutSeconds = 30,
        private readonly array $extraHeaders = [],
    ) {
    }

    public function driver(): string
    {
        return AiProvider::DRIVER_ANTHROPIC;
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
        $url = rtrim($this->baseUrl, '/') . '/messages';

        try {
            $response = $this->client($request->timeoutSeconds)->post($url, $this->buildPayload($request, false));
        } catch (ConnectionException $e) {
            throw new AIProviderException(
                '[anthropic] Connection timeout or network error: ' . $e->getMessage(),
                httpStatus: null,
                errorCode: 'connection_error',
                retryable: true,
                previous: $e,
            );
        }

        if (! $response->successful()) {
            throw AIProviderException::fromHttpFailure($response->status(), $response->body(), $this->driver());
        }

        return $this->parseResponse($response->json() ?? [], $request->model, (int) round((microtime(true) - $startedAt) * 1000));
    }

    public function stream(AIRequestDTO $request, callable $onChunk): AIResponseDTO
    {
        $startedAt = microtime(true);
        $url = rtrim($this->baseUrl, '/') . '/messages';

        try {
            $response = $this->client($request->timeoutSeconds)
                ->withOptions(['stream' => true])
                ->post($url, $this->buildPayload($request, true));
        } catch (ConnectionException $e) {
            throw new AIProviderException(
                '[anthropic] Streaming connection error: ' . $e->getMessage(),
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
        $tokensIn = 0;
        $tokensOut = 0;
        $finishReason = 'stop';
        $toolBlocks = [];

        while (! $psrBody->eof()) {
            $buffer .= $psrBody->read(4096);
            while (($nlPos = strpos($buffer, "\n")) !== false) {
                $line = trim(substr($buffer, 0, $nlPos));
                $buffer = substr($buffer, $nlPos + 1);
                if (! str_starts_with($line, 'data:')) {
                    continue;
                }

                $event = json_decode(trim(substr($line, 5)), true);
                if (! is_array($event)) {
                    continue;
                }

                $type = $event['type'] ?? '';
                if ($type === 'message_start') {
                    $tokensIn = (int) data_get($event, 'message.usage.input_tokens', $tokensIn);
                } elseif ($type === 'content_block_start' && data_get($event, 'content_block.type') === 'tool_use') {
                    $idx = (int) ($event['index'] ?? 0);
                    $toolBlocks[$idx] = [
                        'id' => (string) data_get($event, 'content_block.id', uniqid('ant_', true)),
                        'name' => (string) data_get($event, 'content_block.name', ''),
                        'input_json' => '',
                    ];
                } elseif ($type === 'content_block_delta') {
                    $deltaType = data_get($event, 'delta.type');
                    if ($deltaType === 'text_delta') {
                        $deltaText = (string) data_get($event, 'delta.text', '');
                        if ($deltaText !== '') {
                            $fullText .= $deltaText;
                            $onChunk($deltaText);
                        }
                    } elseif ($deltaType === 'input_json_delta') {
                        $idx = (int) ($event['index'] ?? 0);
                        if (isset($toolBlocks[$idx])) {
                            $toolBlocks[$idx]['input_json'] .= (string) data_get($event, 'delta.partial_json', '');
                        }
                    }
                } elseif ($type === 'message_delta') {
                    $tokensOut = (int) data_get($event, 'usage.output_tokens', $tokensOut);
                    $finishReason = (string) data_get($event, 'delta.stop_reason', $finishReason);
                }
            }
        }

        $toolCalls = [];
        foreach ($toolBlocks as $tb) {
            if ($tb['name'] === '') {
                continue;
            }
            $args = json_decode($tb['input_json'] ?: '{}', true);
            $toolCalls[] = new AIToolCallDTO(
                id: $tb['id'],
                name: $tb['name'],
                arguments: is_array($args) ? $args : [],
            );
        }

        return new AIResponseDTO(
            content: trim($fullText),
            toolCalls: $toolCalls,
            finishReason: ! empty($toolCalls) ? 'tool_calls' : $finishReason,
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

            return new AIHealthResultDTO(true, max(1, $res->durationMs), 200, 'Anthropic connection verified.');
        } catch (AIProviderException $e) {
            return new AIHealthResultDTO(false, (int) round((microtime(true) - $startedAt) * 1000), $e->httpStatus, $e->getMessage());
        }
    }

    private function client(int $timeoutSeconds): PendingRequest
    {
        $headers = array_merge([
            'x-api-key' => $this->apiKey,
            'anthropic-version' => '2023-06-01',
            'Content-Type' => 'application/json',
        ], $this->extraHeaders);

        return Http::timeout(max(5, $timeoutSeconds))
            ->acceptJson()
            ->withHeaders($headers);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildPayload(AIRequestDTO $request, bool $stream): array
    {
        $messages = [];
        foreach ($request->messages as $msg) {
            $role = $msg['role'] ?? 'user';
            if ($role === 'system') {
                continue;
            }

            if ($role === 'tool') {
                $messages[] = [
                    'role' => 'user',
                    'content' => [[
                        'type' => 'tool_result',
                        'tool_use_id' => (string) ($msg['tool_call_id'] ?? ''),
                        'content' => (string) ($msg['content'] ?? ''),
                    ]],
                ];
                continue;
            }

            if ($role === 'assistant' && ! empty($msg['tool_calls'])) {
                $blocks = [];
                if (filled($msg['content'] ?? null)) {
                    $blocks[] = ['type' => 'text', 'text' => (string) $msg['content']];
                }
                foreach ($msg['tool_calls'] as $tc) {
                    $args = $tc['function']['arguments'] ?? ($tc['arguments'] ?? []);
                    if (is_string($args)) {
                        $args = json_decode($args, true) ?? [];
                    }
                    $blocks[] = [
                        'type' => 'tool_use',
                        'id' => (string) ($tc['id'] ?? uniqid('ant_', true)),
                        'name' => (string) ($tc['function']['name'] ?? ($tc['name'] ?? '')),
                        'input' => empty($args) ? new \stdClass() : $args,
                    ];
                }
                $messages[] = ['role' => 'assistant', 'content' => $blocks];
                continue;
            }

            $messages[] = [
                'role' => $role === 'assistant' ? 'assistant' : 'user',
                'content' => (string) ($msg['content'] ?? ''),
            ];
        }

        $payload = [
            'model' => $request->model,
            'max_tokens' => $request->maxTokens,
            'temperature' => $request->temperature,
            'messages' => $messages,
        ];

        if (trim($request->systemPrompt) !== '') {
            $payload['system'] = $request->systemPrompt;
        }

        if ($stream) {
            $payload['stream'] = true;
        }

        if (! empty($request->tools)) {
            $payload['tools'] = array_map(static fn (array $tool) => [
                'name' => $tool['name'],
                'description' => $tool['description'] ?? '',
                'input_schema' => $tool['parameters'] ?? ['type' => 'object', 'properties' => new \stdClass()],
            ], $request->tools);
        }

        return $payload;
    }

    private function parseResponse(array $json, string $fallbackModel, int $durationMs): AIResponseDTO
    {
        $texts = [];
        $toolCalls = [];

        foreach ($json['content'] ?? [] as $block) {
            if (($block['type'] ?? '') === 'text') {
                $texts[] = (string) ($block['text'] ?? '');
            } elseif (($block['type'] ?? '') === 'tool_use') {
                $toolCalls[] = new AIToolCallDTO(
                    id: (string) ($block['id'] ?? uniqid('ant_', true)),
                    name: (string) ($block['name'] ?? ''),
                    arguments: (array) ($block['input'] ?? []),
                );
            }
        }

        $content = trim(implode("\n", $texts));
        if ($content === '' && empty($toolCalls)) {
            throw new AIProviderException('[anthropic] Empty response content returned.', 200, 'empty_response', true);
        }

        return new AIResponseDTO(
            content: $content,
            toolCalls: $toolCalls,
            finishReason: ! empty($toolCalls) ? 'tool_calls' : (string) ($json['stop_reason'] ?? 'stop'),
            provider: $this->driver(),
            model: (string) ($json['model'] ?? $fallbackModel),
            tokensIn: (int) data_get($json, 'usage.input_tokens', 0),
            tokensOut: (int) data_get($json, 'usage.output_tokens', 0),
            durationMs: $durationMs,
            rawUsage: (array) ($json['usage'] ?? []),
        );
    }
}
