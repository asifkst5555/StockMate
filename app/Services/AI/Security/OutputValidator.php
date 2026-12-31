<?php

namespace App\Services\AI\Security;

class OutputValidator
{
    public function __construct(private readonly RedactionService $redaction)
    {
    }

    public function cleanAssistantOutput(string $text): string
    {
        $patterns = [
            '/<think>[\s\S]*?<\/think>/i',
            '/<thinking>[\s\S]*?<\/thinking>/i',
            '/<reasoning>[\s\S]*?<\/reasoning>/i',
            '/\[thinking\][\s\S]*?\[\/thinking\]/i',
            '/\[reasoning\][\s\S]*?\[\/reasoning\]/i',
            '/\[INST\][\s\S]*?\[\/INST\]/i',
            '/```think[\s\S]*?```/i',
        ];

        $clean = preg_replace($patterns, '', $text) ?? $text;
        $clean = $this->redaction->redact($clean);
        $clean = preg_replace("/\n{3,}/", "\n\n", $clean) ?? $clean;

        return trim($clean);
    }
}
