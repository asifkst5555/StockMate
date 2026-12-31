<?php

namespace App\Services\AI\Config;

use App\Models\SadminSetting;
use Illuminate\Support\Facades\Schema;

class AIConfigurationService
{
    /** @var array<string, array<string, string>> */
    private static array $requestSettingsCache = [];

    /** @var array<string, bool> */
    private static array $hasTableCache = [];

    public static function flushRequestCache(): void
    {
        self::$requestSettingsCache = [];
        self::$hasTableCache = [];
    }

    public function bool(string $sadminKey, string $configKey, bool $default = true): bool
    {
        $val = $this->raw($sadminKey);
        if ($val === null) {
            return (bool) config($configKey, $default);
        }

        return in_array(strtolower(trim($val)), ['1', 'true', 'yes', 'on'], true);
    }

    public function int(string $sadminKey, string $configKey, int $default, int $min = 1): int
    {
        $val = $this->raw($sadminKey);
        if ($val !== null && is_numeric($val)) {
            return max($min, (int) $val);
        }

        return max($min, (int) config($configKey, $default));
    }

    public function float(string $sadminKey, string $configKey, float $default): float
    {
        $val = $this->raw($sadminKey);
        if ($val !== null && is_numeric($val)) {
            return (float) $val;
        }

        return (float) config($configKey, $default);
    }

    public function string(string $sadminKey, string $configKey, string $default = ''): string
    {
        $val = $this->raw($sadminKey);
        if ($val !== null && trim($val) !== '') {
            return trim($val);
        }

        return (string) config($configKey, $default);
    }

    public function actionTtlMinutes(): int
    {
        $val = $this->raw('ai_security_action_ttl_minutes');
        if ($val !== null && is_numeric($val)) {
            return max(5, (int) $val);
        }

        return max(5, (int) config('ai.actions.confirmation_ttl_minutes', 15));
    }

    private function raw(string $sadminKey): ?string
    {
        try {
            $scopeKey = app()->bound('request') ? (string) spl_object_id(request()) : 'cli';
            $connKey = $scopeKey . ':' . (string) config('database.default', 'default');

            if (! app()->environment('testing')) {
                $hasTable = self::$hasTableCache[$connKey] ??= Schema::hasTable('sadmin_settings');
                if (! $hasTable) {
                    return null;
                }

                if (! isset(self::$requestSettingsCache[$connKey])) {
                    if (count(self::$requestSettingsCache) > 32) {
                        self::$requestSettingsCache = [];
                    }
                    self::$requestSettingsCache[$connKey] = SadminSetting::where('key', 'like', 'ai_%')
                        ->pluck('value', 'key')
                        ->map(fn ($v) => $v !== null ? (string) $v : '')
                        ->all();
                }

                $val = self::$requestSettingsCache[$connKey][$sadminKey] ?? null;

                return $val !== null && $val !== '' ? (string) $val : null;
            }

            if (! Schema::hasTable('sadmin_settings')) {
                return null;
            }

            $val = SadminSetting::where('key', $sadminKey)->value('value');

            return $val !== null && $val !== '' ? (string) $val : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
