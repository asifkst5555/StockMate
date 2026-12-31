<?php

namespace App\Services\AI\Security;

class RedactionService
{
    private const PATTERNS = [
        '/(Bearer\s+)[A-Za-z0-9\-._~+\/]+=*/i' => '$1[REDACTED]',
        '/\b(sk-[A-Za-z0-9_\-]{10,})\b/' => '[REDACTED_API_KEY]',
        '/\b(sk-ant-[A-Za-z0-9_\-]{10,})\b/' => '[REDACTED_API_KEY]',
        '/\b(gsk_[A-Za-z0-9_\-]{10,})\b/' => '[REDACTED_API_KEY]',
        '/\b(AIza[0-9A-Za-z\-_]{16,})\b/' => '[REDACTED_API_KEY]',
        '/\b(xox[baprs]-[0-9A-Za-z\-]{10,})\b/' => '[REDACTED_TOKEN]',
        '/((?:api_key|apikey|authorization|x-api-key|x-goog-api-key|password|secret)\s*[:=]\s*["\']?)([^"\'\s,&]+)/i' => '$1[REDACTED]',
    ];

    private const PII_PATTERNS = [
        '/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i' => '[REDACTED_EMAIL]',
        '/(?<!\d)(?:\+?\d[\d\s\-().]{7,}\d)(?!\d)/' => '[REDACTED_PHONE]',
    ];

    public function redact(?string $text): string
    {
        if ($text === null || $text === '') {
            return '';
        }

        $sanitized = $text;
        foreach (self::PATTERNS as $pattern => $replacement) {
            $sanitized = preg_replace($pattern, $replacement, $sanitized) ?? $sanitized;
        }

        return $sanitized;
    }

    /**
     * Redact secrets plus personal contact PII (emails and phone numbers) before outbound LLM dispatch.
     */
    public function redactOutboundPii(?string $text): string
    {
        $sanitized = $this->redact($text);
        if ($sanitized === '') {
            return '';
        }

        foreach (self::PII_PATTERNS as $pattern => $replacement) {
            $sanitized = preg_replace($pattern, $replacement, $sanitized) ?? $sanitized;
        }

        return $sanitized;
    }
}
