<?php

namespace App\Services\Lifecycle;

class AuditPayloadSanitizer
{
    public function sanitize(?array $payload): ?array
    {
        if ($payload === null) {
            return null;
        }

        $sensitiveKeys = array_map('strtolower', (array) config('lifecycle.audit_sensitive_keys', [
            'password',
            'remember_token',
            'api_key',
            'secret',
            'token',
        ]));

        return $this->cleanRecursive($payload, $sensitiveKeys);
    }

    private function cleanRecursive(array $data, array $sensitiveKeys): array
    {
        $clean = [];
        foreach ($data as $key => $value) {
            $lowerKey = strtolower((string) $key);
            $isSensitive = false;
            foreach ($sensitiveKeys as $needle) {
                if ($needle !== '' && str_contains($lowerKey, $needle)) {
                    $isSensitive = true;
                    break;
                }
            }

            if ($isSensitive) {
                $clean[$key] = '[REDACTED]';
                continue;
            }

            if (is_array($value)) {
                $clean[$key] = $this->cleanRecursive($value, $sensitiveKeys);
            } elseif (is_string($value) && strlen($value) > 2000) {
                $clean[$key] = substr($value, 0, 2000) . '...[TRUNCATED]';
            } else {
                $clean[$key] = $value;
            }
        }

        return $clean;
    }
}
