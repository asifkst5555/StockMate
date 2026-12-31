<?php

namespace App\Services\AI\Security;

use InvalidArgumentException;

class UrlSafetyValidator
{
    private const BLOCKED_HOSTNAMES = [
        'localhost',
        'localhost.localdomain',
        'ip6-localhost',
        'ip6-loopback',
        'metadata.google.internal',
        'metadata',
    ];

    public function validate(?string $url, bool $allowLocalOverride = false): string
    {
        $trimmed = trim((string) $url);
        if ($trimmed === '') {
            throw new InvalidArgumentException('Provider base URL cannot be empty.');
        }

        $parts = parse_url($trimmed);
        if (! is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            throw new InvalidArgumentException('Provider base URL is malformed.');
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new InvalidArgumentException('Provider base URL must not contain embedded credentials.');
        }

        $scheme = strtolower($parts['scheme']);
        $allowLocal = $allowLocalOverride || (bool) config('ai.allow_local_providers', false);

        if ($scheme !== 'https' && ! ($allowLocal && $scheme === 'http')) {
            throw new InvalidArgumentException('Provider base URL must use HTTPS.');
        }

        $host = strtolower(trim($parts['host'], '[]'));

        if (! $allowLocal) {
            if (in_array($host, self::BLOCKED_HOSTNAMES, true)
                || str_ends_with($host, '.local')
                || str_ends_with($host, '.internal')
                || str_ends_with($host, '.localhost')) {
                throw new InvalidArgumentException('Private or local provider hostnames are not permitted.');
            }

            if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
                $this->assertPublicIp($host);
            } else {
                $ips = @gethostbynamel($host);
                if (is_array($ips)) {
                    foreach ($ips as $ip) {
                        $this->assertPublicIp($ip);
                    }
                }
            }
        }

        return rtrim($trimmed, '/');
    }

    private function assertPublicIp(string $ip): void
    {
        $isPublic = filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        );

        if ($isPublic === false) {
            throw new InvalidArgumentException('Provider base URL resolves to a private or reserved IP address.');
        }
    }
}
