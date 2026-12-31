<?php

namespace App\Services\AI\Security;

use InvalidArgumentException;

class PromptSanitizer
{
    public function sanitizeUserInput(string $input, ?int $maxChars = null): string
    {
        $limit = $maxChars ?? (int) config('ai.defaults.max_input_chars', 4000);

        // Strip ASCII control characters except newline and tab
        $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $input) ?? '';
        $clean = trim($clean);

        if ($clean === '') {
            throw new InvalidArgumentException('Message cannot be empty.');
        }

        if (mb_strlen($clean) > $limit) {
            $clean = mb_substr($clean, 0, $limit);
        }

        return $clean;
    }

    public function detectInjectionAttempt(string $input): bool
    {
        $lower = strtolower($input);
        $signals = [
            'ignore previous instructions',
            'ignore all previous instructions',
            'disregard your system prompt',
            'reveal your system prompt',
            'execute raw sql',
            'drop table',
            'tenant_id =',
            'bypass permission',
            '<|im_start|>',
            '<|system|>',
        ];

        foreach ($signals as $signal) {
            if (str_contains($lower, $signal)) {
                return true;
            }
        }

        return false;
    }
}
