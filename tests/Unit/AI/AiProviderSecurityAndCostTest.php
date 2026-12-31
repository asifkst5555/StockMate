<?php

namespace Tests\Unit\AI;

use App\Models\AI\AiModel;
use App\Services\AI\Security\RedactionService;
use App\Services\AI\Security\UrlSafetyValidator;
use InvalidArgumentException;
use Tests\TestCase;

class AiProviderSecurityAndCostTest extends TestCase
{
    public function test_url_safety_validator_allows_public_https_and_blocks_ssrf_targets(): void
    {
        config(['ai.allow_local_providers' => false]);
        $validator = new UrlSafetyValidator();

        $this->assertSame('https://api.openai.com/v1', $validator->validate('https://api.openai.com/v1/'));

        $blocked = [
            '',
            'http://api.openai.com/v1',
            'https://user:pass@api.openai.com/v1',
            'https://localhost/v1',
            'https://127.0.0.1/v1',
            'https://169.254.169.254/latest/meta-data',
            'https://10.0.0.5/v1',
            'https://172.16.0.10/v1',
            'https://192.168.1.50/v1',
            'https://service.internal/v1',
        ];

        foreach ($blocked as $badUrl) {
            try {
                $validator->validate($badUrl);
                $this->fail("Expected InvalidArgumentException for URL: {$badUrl}");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_url_safety_validator_allows_local_http_when_explicitly_enabled(): void
    {
        config(['ai.allow_local_providers' => true]);
        $validator = new UrlSafetyValidator();

        $this->assertSame(
            'http://127.0.0.1:11434/v1',
            $validator->validate('http://127.0.0.1:11434/v1/')
        );
    }

    public function test_redaction_service_scrubs_api_keys_and_bearer_tokens(): void
    {
        $redactor = new RedactionService();
        $raw = 'Authorization: Bearer sk-proj-abc1234567890 failed with x-api-key=AIzaSyDummyKeyValue123456 and gsk_1234567890abcdef';
        $clean = $redactor->redact($raw);

        $this->assertStringNotContainsString('sk-proj-abc1234567890', $clean);
        $this->assertStringNotContainsString('AIzaSyDummyKeyValue123456', $clean);
        $this->assertStringNotContainsString('gsk_1234567890abcdef', $clean);
        $this->assertStringContainsString('[REDACTED]', $clean);
    }

    public function test_model_estimates_text_and_voice_costs_from_metadata(): void
    {
        $model = new AiModel([
            'input_cost_per_1m' => 0.15,
            'output_cost_per_1m' => 0.60,
            'audio_input_cost_per_min' => 0.006,
            'audio_output_cost_per_1k_chars' => 0.015,
        ]);

        // 2,000 in ($0.0003) + 500 out ($0.0003) = $0.0006
        $this->assertSame(0.0006, $model->estimateCost(2000, 500));

        // 30s audio ($0.003) + 2,000 TTS chars ($0.030) = $0.033
        $this->assertSame(0.033, $model->estimateCost(0, 0, 30.0, 2000));
    }
}
