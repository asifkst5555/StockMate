<?php

namespace App\Services\AI\Providers;

use RuntimeException;

class AIProviderException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?int $httpStatus = null,
        public readonly string $errorCode = 'provider_error',
        public readonly bool $retryable = true,
        public readonly bool $toolUnsupported = false,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public static function fromHttpFailure(int $status, string $body, string $provider): self
    {
        $lower = strtolower($body);
        $toolUnsupported = in_array($status, [400, 404, 422], true) && (
            str_contains($lower, 'tool') && (
                str_contains($lower, 'not support')
                || str_contains($lower, 'unsupported')
                || str_contains($lower, 'tool use')
                || str_contains($lower, 'tool_choice')
            )
        );

        $isAuthError = in_array($status, [401, 403], true);
        $retryable = ! $isAuthError && ($status === 408 || $status === 429 || $status >= 500);
        $errorCode = match (true) {
            $isAuthError => 'auth_failed',
            $status === 429 => 'rate_limited',
            $toolUnsupported => 'tools_unsupported',
            $status >= 500 => 'upstream_unavailable',
            default => 'bad_request',
        };

        $decoded = json_decode($body, true);
        $detail = data_get($decoded, 'error.message')
            ?? data_get($decoded, 'message')
            ?? substr(trim($body), 0, 240);

        return new self(
            message: sprintf('[%s] HTTP %d: %s', $provider, $status, (string) $detail),
            httpStatus: $status,
            errorCode: $errorCode,
            retryable: $retryable,
            toolUnsupported: $toolUnsupported,
        );
    }

    /**
     * Produce a clean tenant-facing error message without exposing internal traces or provider secrets.
     */
    public function toClientSafeMessage(): string
    {
        if (in_array($this->errorCode, [
            'budget_exceeded',
            'rate_limit_exceeded',
            'no_provider_configured',
            'no_voice_provider',
            'no_live_voice_provider',
            'ai_disabled',
            'ai_globally_disabled',
            'plan_entitlement_required',
            'voice_disabled',
            'live_voice_disabled',
            'live_capacity_exceeded',
            'empty_audio',
            'audio_too_large',
            'empty_tts_text',
        ], true)) {
            return $this->getMessage();
        }

        if ($this->errorCode === 'auth_failed') {
            return 'AI provider authentication failed. Please contact your administrator.';
        }

        if ($this->errorCode === 'rate_limited') {
            return 'AI service is temporarily busy due to rate limits. Please try again in a moment.';
        }

        if ($this->httpStatus === 404 || $this->errorCode === 'bad_request') {
            return 'The configured AI model is unavailable or rejected the request. Please ask your administrator to verify AI model routing.';
        }

        return 'StockMate AI is temporarily unavailable. Please try again shortly.';
    }
}
