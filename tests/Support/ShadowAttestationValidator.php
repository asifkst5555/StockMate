<?php

namespace Tests\Support;

use RuntimeException;

class ShadowAttestationValidator
{
    public const MAX_TOKEN_AGE_SECONDS = 30;

    /**
     * Consume and validate single-use attestation token using Ed25519 public key.
     *
     * @param string $activeTokenPath Path to active token (/run/attestation/active.token)
     * @param string $publicKeyHexOrRaw 32-byte Ed25519 public key
     * @param string $expectedImageId Pinned image ID expected for this container
     * @return array Validated claims payload
     * @throws RuntimeException
     */
    public static function consumeAndValidate(
        string $activeTokenPath,
        string $publicKeyHexOrRaw,
        string $expectedImageId
    ): array {
        if (!file_exists($activeTokenPath)) {
            throw new RuntimeException("ATTESTATION REJECTED: Active token file not found at: {$activeTokenPath}");
        }

        // 1. Atomic consumption: rename to unique consumed filename on the same filesystem
        $consumedPath = dirname($activeTokenPath) . '/consumed_' . bin2hex(random_bytes(8)) . '.token';
        $acquired = @rename($activeTokenPath, $consumedPath);
        if (!$acquired) {
            throw new RuntimeException("ATTESTATION CONCURRENCY REJECTION: Token already consumed or locked.");
        }

        try {
            $rawContent = file_get_contents($consumedPath);
            if ($rawContent === false || empty($rawContent)) {
                throw new RuntimeException("ATTESTATION REJECTED: Consumed token payload is empty.");
            }

            // 2. Parse token: base64url(claims) . "." . base64url(signature)
            $parts = explode('.', trim($rawContent));
            if (count($parts) !== 2) {
                throw new RuntimeException("ATTESTATION REJECTED: Malformed token structure.");
            }

            $claimsJson = self::base64UrlDecode($parts[0]);
            $signature = self::base64UrlDecode($parts[1]);

            if ($claimsJson === false || $signature === false) {
                throw new RuntimeException("ATTESTATION REJECTED: Base64URL decoding failed.");
            }

            // 3. Ed25519 detached signature verification
            $publicKey = strlen($publicKeyHexOrRaw) === 64
                ? hex2bin($publicKeyHexOrRaw)
                : $publicKeyHexOrRaw;

            if (strlen($publicKey) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
                throw new RuntimeException("ATTESTATION REJECTED: Invalid Ed25519 public key length.");
            }

            if (!sodium_crypto_sign_verify_detached($signature, $claimsJson, $publicKey)) {
                throw new RuntimeException("ATTESTATION REJECTED: Cryptographic Ed25519 signature verification failed.");
            }

            $claims = json_decode($claimsJson, true);
            if (!is_array($claims)) {
                throw new RuntimeException("ATTESTATION REJECTED: Invalid claims JSON structure.");
            }

            // 4. Timestamp & Expiry verification
            $now = time();
            if (!isset($claims['exp']) || !is_numeric($claims['exp']) || $claims['exp'] < $now) {
                throw new RuntimeException("ATTESTATION REJECTED: Token has expired.");
            }

            if (isset($claims['iat']) && is_numeric($claims['iat']) && ($now - $claims['iat']) > self::MAX_TOKEN_AGE_SECONDS) {
                throw new RuntimeException("ATTESTATION REJECTED: Token age exceeds maximum threshold (30s).");
            }

            // 5. Image identity verification
            if (!isset($claims['expected_runner_image_id']) || $claims['expected_runner_image_id'] !== $expectedImageId) {
                throw new RuntimeException(
                    "ATTESTATION REJECTED: Image identity mismatch. Expected '{$expectedImageId}', received '{$claims['expected_runner_image_id']}'."
                );
            }

            return $claims;
        } finally {
            // Strictly delete the consumed token file immediately
            @unlink($consumedPath);
        }
    }

    public static function base64UrlDecode(string $data): string|false
    {
        $remainder = strlen($data) % 4;
        if ($remainder) {
            $data .= str_repeat('=', 4 - $remainder);
        }
        return base64_decode(strtr($data, '-_', '+/'));
    }

    public static function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
