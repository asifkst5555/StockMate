<?php

namespace Tests\Unit;

use RuntimeException;
use Tests\Support\ShadowAttestationValidator;
use Tests\TestCase;

class AttestationTokenLifecycleTest extends TestCase
{
    protected string $tmpDir;
    protected string $keyPair;
    protected string $secretKey;
    protected string $publicKey;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tmpDir = sys_get_temp_dir() . '/attestation_test_' . bin2hex(random_bytes(6));
        mkdir($this->tmpDir, 0700, true);

        $this->keyPair = sodium_crypto_sign_keypair();
        $this->secretKey = sodium_crypto_sign_secretkey($this->keyPair);
        $this->publicKey = sodium_crypto_sign_publickey($this->keyPair);
    }

    protected function tearDown(): void
    {
        if (is_dir($this->tmpDir)) {
            \Illuminate\Support\Facades\File::deleteDirectory($this->tmpDir);
        }
        parent::tearDown();
    }

    protected function generateSignedToken(array $claims): string
    {
        $claimsJson = json_encode($claims);
        $signature = sodium_crypto_sign_detached($claimsJson, $this->secretKey);

        return ShadowAttestationValidator::base64UrlEncode($claimsJson) . '.' . ShadowAttestationValidator::base64UrlEncode($signature);
    }

    public function test_valid_token_consumes_and_validates_successfully(): void
    {
        $tokenPath = $this->tmpDir . '/active.token';
        $claims = [
            'iat' => time(),
            'exp' => time() + 30,
            'expected_runner_image_id' => 'sha256:testimagehash123',
            'nonce' => bin2hex(random_bytes(16)),
        ];

        file_put_contents($tokenPath, $this->generateSignedToken($claims));

        $validated = ShadowAttestationValidator::consumeAndValidate($tokenPath, $this->publicKey, 'sha256:testimagehash123');

        $this->assertSame($claims['expected_runner_image_id'], $validated['expected_runner_image_id']);
        $this->assertFileDoesNotExist($tokenPath, 'Active token must be unlinked after consumption.');
    }

    public function test_expired_token_is_rejected_and_purged(): void
    {
        $tokenPath = $this->tmpDir . '/active.token';
        $claims = [
            'iat' => time() - 60,
            'exp' => time() - 10, // Expired
            'expected_runner_image_id' => 'sha256:testimagehash123',
            'nonce' => bin2hex(random_bytes(16)),
        ];

        file_put_contents($tokenPath, $this->generateSignedToken($claims));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Token has expired');

        try {
            ShadowAttestationValidator::consumeAndValidate($tokenPath, $this->publicKey, 'sha256:testimagehash123');
        } finally {
            $this->assertFileDoesNotExist($tokenPath);
        }
    }

    public function test_tampered_signature_is_rejected(): void
    {
        $tokenPath = $this->tmpDir . '/active.token';
        $claims = [
            'iat' => time(),
            'exp' => time() + 30,
            'expected_runner_image_id' => 'sha256:testimagehash123',
            'nonce' => bin2hex(random_bytes(16)),
        ];

        $token = $this->generateSignedToken($claims);
        // Tamper with payload
        $parts = explode('.', $token);
        $tamperedToken = $parts[0] . 'extra.' . $parts[1];
        file_put_contents($tokenPath, $tamperedToken);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('signature verification failed');

        ShadowAttestationValidator::consumeAndValidate($tokenPath, $this->publicKey, 'sha256:testimagehash123');
    }

    public function test_image_id_mismatch_is_rejected(): void
    {
        $tokenPath = $this->tmpDir . '/active.token';
        $claims = [
            'iat' => time(),
            'exp' => time() + 30,
            'expected_runner_image_id' => 'sha256:wrong_image_id',
            'nonce' => bin2hex(random_bytes(16)),
        ];

        file_put_contents($tokenPath, $this->generateSignedToken($claims));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Image identity mismatch');

        ShadowAttestationValidator::consumeAndValidate($tokenPath, $this->publicKey, 'sha256:expected_image_id');
    }

    public function test_token_cannot_be_replayed_once_consumed(): void
    {
        $tokenPath = $this->tmpDir . '/active.token';
        $claims = [
            'iat' => time(),
            'exp' => time() + 30,
            'expected_runner_image_id' => 'sha256:testimagehash123',
            'nonce' => bin2hex(random_bytes(16)),
        ];

        file_put_contents($tokenPath, $this->generateSignedToken($claims));

        // First consumption
        ShadowAttestationValidator::consumeAndValidate($tokenPath, $this->publicKey, 'sha256:testimagehash123');

        // Second consumption must fail closed
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Active token file not found');

        ShadowAttestationValidator::consumeAndValidate($tokenPath, $this->publicKey, 'sha256:testimagehash123');
    }
}
