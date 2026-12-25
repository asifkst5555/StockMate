<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\AppBaseController;
use App\Http\Resources\SettingResource;
use App\Models\Country;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\Setting;
use App\Models\State;
use App\Models\Warehouse;
use App\Repositories\SettingRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

/**
 * Class SettingAPIController
 */
class SettingAPIController extends AppBaseController
{
    /** @var SettingRepository */
    private $settingRepository;

    public function __construct(SettingRepository $productRepository)
    {
        $this->settingRepository = $productRepository;
    }

    private const POS_SETTING_DEFAULTS = [
        'pos_grid_columns' => '6',
        'pos_show_product_image' => 'true',
        'pos_show_product_name' => 'true',
        'pos_show_product_price' => 'true',
        'pos_show_stock_badge' => 'true',
        'pos_show_sku' => 'false',
        'pos_show_brand' => 'true',
        'pos_show_category_filter' => 'true',
        'pos_show_brand_filter' => 'true',
        'pos_use_default_warehouse' => 'true',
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

    private const TENANT_SECRET_KEYS = [
        'stripe_secret',
        'stripe_webhook_secret',
        'paypal_secret',
        'paypal_webhook_id',
        'razorpay_secret',
        'razorpay_webhook_secret',
        'paystack_secret',
        'twillo_token',
        'smtp_password',
        'pos_cd_bridge_secret',
    ];

    public function index(): JsonResponse
    {
        $settings = Setting::all()->pluck('value', 'key')->toArray();
        // SEC-A3/F-02/V-05: Never expose plaintext secret credentials in tenant settings responses
        foreach (self::TENANT_SECRET_KEYS as $secretKey) {
            if (array_key_exists($secretKey, $settings)) {
                $settings[$secretKey . '_configured'] = ! empty($settings[$secretKey]);
                unset($settings[$secretKey]);
            }
        }
        $settings['store_logo'] = getStoreLogo();
        $settings['store_name'] = getActiveStoreName() ? getActiveStoreName() : ($settings['store_name'] ?? null);
        $settings['click_audio'] = $this->resolveClickAudioUrl($settings['click_audio'] ?? null);
        $defaultWarehouse = ! empty($settings['default_warehouse'])
            ? Warehouse::whereId($settings['default_warehouse'])->first(['id', 'name', 'pos_enabled'])
            : null;
        $settings['warehouse_name'] = $defaultWarehouse->name ?? '';
        $settings['default_warehouse_pos_enabled'] = $defaultWarehouse
            ? ((bool) ($defaultWarehouse->pos_enabled ?? true) ? 'true' : 'false')
            : 'false';
        $settings['customer_name'] = ! empty($settings['default_customer'])
            ? (Customer::whereId($settings['default_customer'])->first()->name ?? '')
            : '';
        $settings['currency_symbol'] = ! empty($settings['currency'])
            ? (Currency::whereId($settings['currency'])->first()->symbol ?? '')
            : '';
        $settings['countries'] = Cache::remember('stockmate_countries_all_v1', 3600, static function () {
            return Country::all();
        });
        foreach (self::POS_SETTING_DEFAULTS as $posKey => $posDefault) {
            if (! array_key_exists($posKey, $settings) || $settings[$posKey] === null || $settings[$posKey] === '') {
                $settings[$posKey] = $posDefault;
            }
        }

        return $this->sendResponse(
            new SettingResource(['type' => 'settings', 'attributes' => $settings]),
            'Setting data retrieved successfully.'
        );
    }

    public function update(Request $request): JsonResponse
    {
        if ($request->hasFile('store_logo')) {
            $request->validate([
                'store_logo' => 'file|image|mimes:jpg,jpeg,png,webp|mimetypes:image/jpeg,image/png,image/webp|dimensions:min_width=1,min_height=1|max:2048',
            ]);
        }

        $input = $request->all();
        $settings = $this->settingRepository->updateSettings($input);

        // V-05: Never echo submitted secret values back in HTTP responses
        $safeSettings = is_array($settings) ? $settings : [];
        foreach (self::TENANT_SECRET_KEYS as $secretKey) {
            if (array_key_exists($secretKey, $safeSettings)) {
                $safeSettings[$secretKey . '_configured'] = ! empty($safeSettings[$secretKey]);
                unset($safeSettings[$secretKey]);
            }
        }

        return $this->sendResponse(
            new SettingResource(['type' => 'settings', 'attributes' => $safeSettings]),
            'Setting data updated successfully'
        );
    }

    public function clearCache(): JsonResponse
    {
        $user = Auth::user();
        if ($user && $user->hasRole(\App\Models\Role::SUPER_ADMIN)) {
            Artisan::call('cache:clear');
        } else {
            // C2-35: Never allow tenant users to flush global cache (protects cross-tenant idempotency & payment caches)
            $tenantId = $user?->tenant_id;
            if ($tenantId) {
                \Illuminate\Support\Facades\Cache::forget('settings_' . $tenantId);
            }
        }

        return $this->sendSuccess(__('messages.success.cache_clear_successfully'));
    }

    public function getFrontSettingsValue(): JsonResponse
    {
        $keyName = [
            'currency',
            'is_currency_right',
            'default_customer',
            'default_warehouse',
            'date_format',
            'store_name',
            'company_name',
            'store_address',
            'address',
            'store_phone',
            'phone',
            'store_email',
            'email',
            'website',
            'tax_number',
            'vat_number',
            'notes',
        ];

        $authUser = Auth::guard('sanctum')->user();
        $hasActiveTenantRole = false;
        if ($authUser && ! $authUser->hasRole('superadmin')) {
            $resolvedRole = app(\App\Services\Rbac\RoleResolutionService::class)->resolveEffectiveRole($authUser);
            $hasActiveTenantRole = (bool) ($resolvedRole['has_role'] ?? false);
        }

        if ($authUser && ! $authUser->hasRole('superadmin') && $hasActiveTenantRole) {
            $user = $authUser;
            $settings = Setting::whereIn('key', $keyName)->where('tenant_id', $user->tenant_id)->pluck('value', 'key')->toArray();
            $defaultWarehouse = ! empty($settings['default_warehouse'])
            ? Warehouse::whereId($settings['default_warehouse'])->first(['id', 'name', 'pos_enabled'])
            : null;
        $settings['warehouse_name'] = $defaultWarehouse->name ?? '';
        $settings['default_warehouse_pos_enabled'] = $defaultWarehouse
            ? ((bool) ($defaultWarehouse->pos_enabled ?? true) ? 'true' : 'false')
            : 'false';
            $settings['customer_name'] = ! empty($settings['default_customer'])
                ? (Customer::whereId($settings['default_customer'])->first()->name ?? '')
                : '';
            $settings['currency_symbol'] = ! empty($settings['currency'])
                ? (Currency::whereId($settings['currency'])->first()->symbol ?? '')
                : '';
            $settings['store_name'] = getActiveStoreName() ? getActiveStoreName() : ($settings['store_name'] ?? null);

            $activeStore = getActiveStore();
            if ($activeStore) {
                $storeMeta = app(\App\Services\Documents\DocumentDataService::class)->resolveStoreMeta((string) $user->tenant_id, (int) $activeStore->id);
                $settings['company_name'] = $storeMeta['name'];
                $settings['store_address'] = $storeMeta['address'];
                $settings['address'] = $storeMeta['address'];
                $settings['store_phone'] = $storeMeta['phone'];
                $settings['phone'] = $storeMeta['phone'];
                $settings['store_email'] = $storeMeta['email'];
                $settings['email'] = $storeMeta['email'];
                $settings['website'] = $storeMeta['website'];
                $settings['tax_number'] = $storeMeta['tax_number'];
                $settings['invoice_header_text'] = $storeMeta['header_text'];
                $settings['invoice_footer_text'] = $storeMeta['footer_text'];
                $settings['show_logo'] = $storeMeta['show_logo'];
                $settings['show_address'] = $storeMeta['show_address'];
                $settings['show_contact'] = $storeMeta['show_contact'];
                $settings['default_print_format'] = $storeMeta['default_print_format'];
            }
        }
        if ($authUser && $authUser->hasRole('superadmin')) {
            $settings['admin_default_currency_symbol'] = getSadminSettingValue('admin_default_currency_symbol');
        }
        $settings['app_logo'] = getAppLogoUrl();
        $settings['app_favicon'] = getAppFaviconUrl();
        $settings['app_name'] = getAppName();
        $settings['show_app_name_in_sidebar'] = getSadminSettingValue('show_app_name_in_sidebar');
        $settings['show_version_on_footer'] = getSadminSettingValue('show_version_on_footer');
        $settings['default_country_code'] = getSadminSettingValue('default_country_code');
        $settings['footer'] = getSadminSettingValue('footer');
        $settings['store_logo'] = ($authUser && ! $authUser->hasRole('superadmin') && ! $hasActiveTenantRole)
            ? getAppLogoUrl()
            : getStoreLogo();


        return $this->sendResponse(
            new SettingResource(['type' => 'settings', 'value' => $settings]),
            'Setting value retrieved successfully.'
        );
    }

    public function getFrontCms(): JsonResponse
    {
        $settings['app_logo'] = getAppLogoUrl();
        $settings['app_favicon'] = getAppFaviconUrl();
        $settings['app_name'] = getAppName();
        $settings['show_app_name_in_sidebar'] = getSadminSettingValue('show_app_name_in_sidebar');
        $settings['show_version_on_footer'] = getSadminSettingValue('show_version_on_footer');
        $settings['footer'] = getSadminSettingValue('footer');
        $settings['default_country_code'] = getSadminSettingValue('default_country_code');
        $settings['local_quick_login_enabled'] = app()->environment('local');
        $settings['demo_quick_login_enabled'] = (bool) config('app.demo_quick_login_enabled', false);

        return $this->sendResponse(
            new SettingResource(['type' => 'settings', 'value' => $settings]),
            'Setting value retrieved successfully.'
        );
    }

    public function updateReceiptSetting(Request $request)
    {
        $settings = $this->settingRepository->updateReceiptSetting($request->all());

        return $this->sendResponse(
            new SettingResource(['type' => 'settings', 'attributes' => $settings]),
            'Setting data updated successfully'
        );
    }

    public function getStates($countryId): JsonResponse
    {
        $states = State::whereCountryId($countryId)->pluck('name');

        return $this->sendResponse(
            new SettingResource(['type' => 'states', 'value' => $states]),
            'States retrieved successfully.'
        );
    }

    public function getPosSettings(): JsonResponse
    {
        $getArray = array_merge([
            'enable_pos_click_audio',
            'click_audio',
            'show_pos_stock_product',
            'pos_cd_bridge_secret',
        ], array_keys(self::POS_SETTING_DEFAULTS));

        $settings = Setting::whereIn('key', $getArray)->pluck('value', 'key')->toArray();
        $settings['pos_cd_bridge_secret_configured'] = ! empty($settings['pos_cd_bridge_secret']);
        unset($settings['pos_cd_bridge_secret']);
        $settings['enable_pos_click_audio'] = $settings['enable_pos_click_audio'] ?? false;
        $settings['show_pos_stock_product'] = $settings['show_pos_stock_product'] ?? false;
        foreach (self::POS_SETTING_DEFAULTS as $posKey => $posDefault) {
            if (! array_key_exists($posKey, $settings) || $settings[$posKey] === null || $settings[$posKey] === '') {
                $settings[$posKey] = $posDefault;
            }
        }
        $tenantId = getActiveStore()?->tenant_id ?? Auth::user()?->tenant_id;
        $denomCatalog = app(\App\Services\CashDrawer\DenominationService::class)->getStoreCatalog($tenantId);
        $settings['cash_drawer_currency'] = $denomCatalog['currency'] ? [
            'id' => $denomCatalog['currency']->id,
            'code' => $denomCatalog['currency']->code,
            'symbol' => $denomCatalog['currency']->symbol,
            'name' => $denomCatalog['currency']->name,
        ] : null;
        $settings['cash_drawer_denominations'] = $denomCatalog['denominations']->map(fn ($d) => [
            'id' => $d->id,
            'value' => $d->value,
            'label' => $d->label,
            'type' => $d->type,
            'is_active' => (bool) $d->is_active,
        ])->values()->all();
        if (!isset($settings['click_audio'])) {
            $settings['click_audio'] = asset('images/click_audio.mp3');
            Setting::updateOrCreate(['key' => 'click_audio'], ['value' => $settings['click_audio']]);
        } else {
            $settings['click_audio'] = $this->resolveClickAudioUrl($settings['click_audio']);
        }

        $settings['warehouses'] = Warehouse::query()
            ->orderBy('name')
            ->get(['id', 'name', 'pos_enabled'])
            ->map(fn (Warehouse $wh) => [
                'id' => (int) $wh->id,
                'name' => $wh->name,
                'pos_enabled' => (bool) ($wh->pos_enabled ?? true),
            ])
            ->values()
            ->all();

        return $this->sendResponse(
            new SettingResource(['type' => 'settings', 'attributes' => $settings]),
            'POS Setting data retrieved successfully.'
        );
    }

    public function updatePosSettings(Request $request): JsonResponse
    {
        $booleanLikeRule = function (string $attribute, mixed $value, \Closure $fail): void {
            if ($value === null || $value === '') {
                return;
            }
            if (is_bool($value) || in_array($value, [0, 1, '0', '1', 'true', 'false', 'TRUE', 'FALSE'], true)) {
                return;
            }
            $fail("The {$attribute} field must be true or false.");
        };

        $rules = [
            'pos_grid_columns' => ['nullable', 'integer', 'in:2,3,4,5,6'],
            'pos_show_product_image' => ['nullable', $booleanLikeRule],
            'pos_show_product_name' => ['nullable', $booleanLikeRule],
            'pos_show_product_price' => ['nullable', $booleanLikeRule],
            'pos_show_stock_badge' => ['nullable', $booleanLikeRule],
            'pos_show_sku' => ['nullable', $booleanLikeRule],
            'pos_show_brand' => ['nullable', $booleanLikeRule],
            'pos_show_category_filter' => ['nullable', $booleanLikeRule],
            'pos_show_brand_filter' => ['nullable', $booleanLikeRule],
            'pos_use_default_warehouse' => ['nullable', $booleanLikeRule],
            'pos_cash_drawer_enabled' => ['nullable', $booleanLikeRule],
            'pos_cash_drawer_mode' => ['nullable', 'string', 'in:manual,physical,hybrid'],
            'pos_cd_denomination_tracking' => ['nullable', $booleanLikeRule],
            'pos_cd_require_checkout_denominations' => ['nullable', $booleanLikeRule],
            'pos_cd_allow_over_tender_change' => ['nullable', $booleanLikeRule],
            'pos_cd_opening_cash_balance' => ['nullable', $booleanLikeRule],
            'pos_cd_cash_in_out' => ['nullable', $booleanLikeRule],
            'pos_cd_closing_cash_count' => ['nullable', $booleanLikeRule],
            'pos_cd_blind_closing' => ['nullable', $booleanLikeRule],
            'pos_cd_variance_tracking' => ['nullable', $booleanLikeRule],
            'pos_cd_auto_open_on_cash_sale' => ['nullable', $booleanLikeRule],
            'pos_cd_bridge_secret' => ['nullable', 'string', 'max:255'],
            'pos_warehouses' => ['nullable', 'array'],
            'pos_warehouses.*.id' => ['required_with:pos_warehouses', 'integer', new \App\Rules\TenantExists('warehouses')],
            'pos_warehouses.*.pos_enabled' => ['required_with:pos_warehouses', 'boolean'],
        ];
        if ($request->hasFile('click_audio')) {
            $rules['click_audio'] = 'file|mimes:mp3,wav,ogg|mimetypes:audio/mpeg,audio/mp3,audio/wav,audio/x-wav,audio/ogg|max:2048';
        }
        $request->validate($rules);

        $input = $request->all();
        $this->settingRepository->updatePosSettings($input);
        return $this->sendSuccess(__('messages.success.pos_settings_updated'));
    }

    /**
     * Normalize stale localhost/127.0.0.1 click_audio URLs to the active application URL.
     */
    private function resolveClickAudioUrl(?string $value): string
    {
        $trimmed = trim((string) $value);
        if ($trimmed === '') {
            return asset('images/click_audio.mp3');
        }

        $parsed = parse_url($trimmed);
        $host = strtolower((string) ($parsed['host'] ?? ''));
        if ($host === '127.0.0.1' || $host === 'localhost') {
            $path = ltrim((string) ($parsed['path'] ?? ''), '/');
            return asset($path !== '' ? $path : 'images/click_audio.mp3');
        }

        return $trimmed;
    }

    public function getDualScreenSettings(): JsonResponse
    {
        $getArray = [
            'dual_screen_header_text',
            'dual_screen_images',
        ];

        $settings = Setting::whereIn('key', $getArray)->pluck('value', 'key')->toArray();
        if (isset($settings['dual_screen_images'])) {
            $settings['dual_screen_images'] = json_decode($settings['dual_screen_images'], true);
        } else {
            $settings['dual_screen_images'] = [];
        }
        $settings['dual_screen_header_text'] = $settings['dual_screen_header_text'] ?? null;

        return $this->sendResponse(
            new SettingResource(['type' => 'dual-screen', 'attributes' => $settings]),
            'POS Setting data retrieved successfully.'
        );
    }

    public function updateDualScreenSettings(Request $request): JsonResponse
    {
        $fileRules = [];
        foreach (['image1', 'image2', 'image3', 'image4', 'image5'] as $field) {
            if ($request->hasFile($field)) {
                $fileRules[$field] = 'file|image|mimes:jpg,jpeg,png,webp|mimetypes:image/jpeg,image/png,image/webp|dimensions:min_width=1,min_height=1|max:2048';
            }
        }
        if (! empty($fileRules)) {
            $request->validate($fileRules);
        }

        $input = $request->all();
        $this->settingRepository->updateDualScreenSettings($input);
        return $this->sendSuccess(__('messages.success.dual_screen_settings_updated'));
    }
}
