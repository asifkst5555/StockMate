<?php

namespace App\Services\CashDrawer;

use App\Models\CashDrawerDevice;
use App\Models\Setting;
use Illuminate\Support\Facades\Schema;

class CashDrawerSettingsService
{
    public const DEFAULTS = [
        'pos_cash_drawer_enabled' => 'false',
        'pos_cash_drawer_mode' => 'hybrid',
        'pos_cd_denomination_tracking' => 'true',
        'pos_cd_require_checkout_denominations' => 'false',
        'pos_cd_allow_over_tender_change' => 'true',
        'pos_cd_opening_cash_balance' => 'true',
        'pos_cd_cash_in_out' => 'true',
        'pos_cd_closing_cash_count' => 'true',
        'pos_cd_blind_closing' => 'false',
        'pos_cd_variance_tracking' => 'true',
        'pos_cd_auto_open_on_cash_sale' => 'false',
    ];

    public const BOOLEAN_KEYS = [
        'pos_cash_drawer_enabled',
        'pos_cd_denomination_tracking',
        'pos_cd_require_checkout_denominations',
        'pos_cd_allow_over_tender_change',
        'pos_cd_opening_cash_balance',
        'pos_cd_cash_in_out',
        'pos_cd_closing_cash_count',
        'pos_cd_blind_closing',
        'pos_cd_variance_tracking',
        'pos_cd_auto_open_on_cash_sale',
    ];

    public const SECRET_KEYS = [
        'pos_cd_bridge_secret',
    ];

    public function getRawSettings(?string $tenantId): array
    {
        $resolved = self::DEFAULTS;
        if (! $tenantId || ! Schema::hasTable('settings')) {
            return $resolved;
        }

        $keys = array_merge(array_keys(self::DEFAULTS), self::SECRET_KEYS);
        $stored = Setting::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereIn('key', $keys)
            ->pluck('value', 'key')
            ->toArray();

        foreach ($resolved as $key => $default) {
            if (array_key_exists($key, $stored) && $stored[$key] !== null && $stored[$key] !== '') {
                $resolved[$key] = (string) $stored[$key];
            }
        }

        foreach (self::SECRET_KEYS as $secretKey) {
            $resolved[$secretKey . '_configured'] = ! empty($stored[$secretKey]);
        }

        return $resolved;
    }

    public function isEnabled(?string $tenantId): bool
    {
        $raw = $this->getRawSettings($tenantId);

        return filter_var($raw['pos_cash_drawer_enabled'] ?? 'false', FILTER_VALIDATE_BOOLEAN);
    }

    public function getResolvedConfig(?string $tenantId): array
    {
        $raw = $this->getRawSettings($tenantId);
        $enabled = filter_var($raw['pos_cash_drawer_enabled'], FILTER_VALIDATE_BOOLEAN);
        $mode = in_array($raw['pos_cash_drawer_mode'], [
            CashDrawerDevice::MODE_MANUAL,
            CashDrawerDevice::MODE_PHYSICAL,
            CashDrawerDevice::MODE_HYBRID,
        ], true) ? $raw['pos_cash_drawer_mode'] : CashDrawerDevice::MODE_HYBRID;

        $denomTracking = filter_var($raw['pos_cd_denomination_tracking'], FILTER_VALIDATE_BOOLEAN);
        $closingCount = filter_var($raw['pos_cd_closing_cash_count'], FILTER_VALIDATE_BOOLEAN);

        return [
            'enabled' => $enabled,
            'mode' => $mode,
            'denomination_tracking' => $enabled && $denomTracking,
            'require_checkout_denominations' => $enabled && $denomTracking && filter_var($raw['pos_cd_require_checkout_denominations'], FILTER_VALIDATE_BOOLEAN),
            'allow_over_tender_change' => filter_var($raw['pos_cd_allow_over_tender_change'], FILTER_VALIDATE_BOOLEAN),
            'opening_cash_balance' => $enabled && filter_var($raw['pos_cd_opening_cash_balance'], FILTER_VALIDATE_BOOLEAN),
            'cash_in_out' => $enabled && filter_var($raw['pos_cd_cash_in_out'], FILTER_VALIDATE_BOOLEAN),
            'closing_cash_count' => $enabled && $closingCount,
            'blind_closing' => $enabled && $closingCount && filter_var($raw['pos_cd_blind_closing'], FILTER_VALIDATE_BOOLEAN),
            'variance_tracking' => $enabled && $closingCount && filter_var($raw['pos_cd_variance_tracking'], FILTER_VALIDATE_BOOLEAN),
            'auto_open_on_cash_sale' => $enabled
                && in_array($mode, [CashDrawerDevice::MODE_PHYSICAL, CashDrawerDevice::MODE_HYBRID], true)
                && filter_var($raw['pos_cd_auto_open_on_cash_sale'], FILTER_VALIDATE_BOOLEAN),
            'bridge_secret_configured' => (bool) ($raw['pos_cd_bridge_secret_configured'] ?? false),
        ];
    }

    /**
     * Safe runtime payload exposed to POS cashiers (strictly excludes hardware credentials/secrets).
     */
    public function getSafeRuntimePayload(?string $tenantId): array
    {
        $cfg = $this->getResolvedConfig($tenantId);

        return [
            'pos_cash_drawer_enabled' => $cfg['enabled'],
            'pos_cash_drawer_mode' => $cfg['mode'],
            'pos_cd_denomination_tracking' => $cfg['denomination_tracking'],
            'pos_cd_require_checkout_denominations' => $cfg['require_checkout_denominations'],
            'pos_cd_allow_over_tender_change' => $cfg['allow_over_tender_change'],
            'pos_cd_opening_cash_balance' => $cfg['opening_cash_balance'],
            'pos_cd_cash_in_out' => $cfg['cash_in_out'],
            'pos_cd_closing_cash_count' => $cfg['closing_cash_count'],
            'pos_cd_blind_closing' => $cfg['blind_closing'],
            'pos_cd_variance_tracking' => $cfg['variance_tracking'],
            'pos_cd_auto_open_on_cash_sale' => $cfg['auto_open_on_cash_sale'],
        ];
    }
}
