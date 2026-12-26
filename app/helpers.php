<?php

use App\Models\Currency;
use App\Models\Language;
use App\Models\ManageStock;
use App\Models\SadminSetting;
use App\Models\Setting;
use App\Models\Store;
use App\Models\Subscription;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Mccarlosen\LaravelMpdf\Facades\LaravelMpdf as Mpdf;
use Barryvdh\DomPDF\Facade\Pdf;

if (! function_exists('getPageSize')) {
    function getPageSize($request, int $default = 10, int $max = 100): int
    {
        $rawSize = $request->input('page.size');

        if (! is_scalar($rawSize) || is_bool($rawSize)) {
            return $default;
        }

        $validated = filter_var($rawSize, FILTER_VALIDATE_INT);
        if ($validated === false || $validated < 1) {
            return $default;
        }

        return min($validated, $max);
    }
}

function getAppName(): string
{
    $appName = getSadminSettingValue('app_name');

    return $appName ?? 'StockMate';
}

function getAppLogoUrl(): string
{
    $appLogo = getSadminSettingValue('app_logo');

    return ! empty($appLogo) ? (string) $appLogo : asset('images/logo/logo-black.webp');
}

function getAppFaviconUrl(): string
{
    $appFavicon = getSadminSettingValue('app_favicon');

    return ! empty($appFavicon) ? (string) $appFavicon : asset('images/logo/stockmate-favicon.png');
}

function getStoreLogo(): string
{
    $appStoreLogo = getSettingValue('store_logo');

    return ! empty($appStoreLogo) ? (string) $appStoreLogo : getAppLogoUrl();
}

if (! function_exists('encodeStoreLogoDataUrl')) {
    /**
     * Resolve store logo from the local filesystem and encode as data-url.
     * Prevents HTTP self-fetch deadlocks under single-threaded PHP servers and
     * safely handles missing optional logo files without crashing PDF generation.
     */
    function encodeStoreLogoDataUrl(?string $logoUrl = null): string
    {
        $source = $logoUrl ?: getStoreLogo();
        if (empty($source)) {
            return '';
        }

        if (str_starts_with($source, 'data:')) {
            return $source;
        }

        $decodedSource = rawurldecode((string) $source);
        if (str_contains($source, '..') || str_contains($decodedSource, '..') || str_contains($decodedSource, "\0")) {
            return '';
        }

        $parsedPath = parse_url($source, PHP_URL_PATH);
        $relative = ltrim(str_replace('\\', '/', (string) ($parsedPath ?: $source)), '/');
        if ($relative === '' || str_contains($relative, '..')) {
            return '';
        }

        $allowedRoots = array_filter([
            realpath(public_path()),
            realpath(storage_path('app/public')),
        ]);

        $candidates = [
            public_path($relative),
            storage_path('app/public/' . preg_replace('#^storage/#', '', $relative)),
            storage_path('app/public/' . preg_replace('#^uploads/#', '', $relative)),
        ];

        foreach ($candidates as $path) {
            $realPath = realpath($path);
            if (! $realPath || ! is_file($realPath) || ! is_readable($realPath)) {
                continue;
            }

            $withinAllowedRoot = false;
            foreach ($allowedRoots as $root) {
                $prefix = rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
                if ($realPath === $root || str_starts_with($realPath, $prefix)) {
                    $withinAllowedRoot = true;
                    break;
                }
            }

            if (! $withinAllowedRoot) {
                continue;
            }

            try {
                return (string) \Intervention\Image\Facades\Image::make($realPath)->encode('data-url');
            } catch (\Throwable $e) {
                // Fall through to safe empty return
            }
        }

        return '';
    }
}

if (! function_exists('getSettingValue')) {
    /**
     * @return mixed
     */
    function getSettingValue($keyName)
    {
        if (app()->runningInConsole() && ! app()->runningUnitTests()) {
            /** @var Setting $setting */
            $setting = Setting::where('key', $keyName)->first();
            return $setting->value ?? null;
        }

        $requestId = app()->bound('request') ? spl_object_id(request()) : 'cli';
        $tenancyId = (function_exists('tenancy') && tenancy()->initialized)
            ? (string) tenant('id')
            : 'no-tenancy';
        $authKey = Auth::check() ? (Auth::id() . ':' . (Auth::user()->tenant_id ?? 'central')) : 'guest';
        $key = $requestId . ':' . $tenancyId . ':' . $authKey . ':setting-' . $keyName;

        static $settingValues = [];

        if (array_key_exists($key, $settingValues)) {
            return $settingValues[$key];
        }

        if (count($settingValues) > 256) {
            $settingValues = [];
        }

        /** @var Setting $setting */
        $setting = Setting::where('key', $keyName)->first();
        $settingValues[$key] = $setting->value ?? null;

        return $settingValues[$key];
    }
}

function canDelete(array $models, string $columnName, int $id): bool
{
    foreach ($models as $model) {
        $result = $model::where($columnName, $id)->exists();

        if ($result) {
            return true;
        }
    }

    return false;
}

function getCurrencyCode()
{
    $currencyId = Setting::where('key', '=', 'currency')->value('value');
    if ($currencyId === null || $currencyId === '') {
        return '';
    }

    return (string) (Currency::whereKey($currencyId)->value('symbol') ?? '');
}

function getLoginUserLanguage(): string
{
    return \Illuminate\Support\Facades\Auth::user()->language ?? 'en';
}

if (! function_exists('recordStockMovement')) {
    function recordStockMovement(
        int $warehouseID,
        int $productID,
        string $type,
        float $quantityChange,
        float $quantityBefore,
        float $quantityAfter,
        ?string $referenceType = null,
        ?int $referenceId = null,
        ?float $unitCost = null,
        ?string $note = null
    ): void {
        static $hasStockMovementsTable = null;
        if ($hasStockMovementsTable === null) {
            $hasStockMovementsTable = Schema::hasTable('stock_movements');
        }
        if (! $hasStockMovementsTable) {
            return;
        }

        app(\App\Services\StockMovementService::class)->recordMovement(
            $warehouseID,
            $productID,
            $type,
            $quantityChange,
            $quantityBefore,
            $quantityAfter,
            $referenceType,
            $referenceId,
            $unitCost,
            $note
        );
    }
}

if (! function_exists('manageStock')) {
    /**
     * Atomically mutate warehouse stock and record its ledger movement.
     * Never silently clamps negative stock to zero.
     *
     * @param  int|string  $warehouseID
     * @param  int|string  $productID
     * @param  float|int  $qty
     * @return \App\Models\ManageStock|null
     */
    function manageStock(
        $warehouseID,
        $productID,
        $qty = 0,
        string $type = 'manual',
        ?string $referenceType = null,
        ?int $referenceId = null,
        ?float $unitCost = null,
        ?string $note = null
    ) {
        return app(\App\Services\StockMovementService::class)->applyDelta(
            (int) $warehouseID,
            (int) $productID,
            (float) $qty,
            $type,
            $referenceType,
            $referenceId,
            $unitCost,
            $note
        );
    }
}

if (! function_exists('keyExist')) {
    function keyExist($key)
    {
        $exists = Setting::where('key', $key)->exists();

        return $exists;
    }
}

function getSupplierGrandTotalFilterIds($search)
{
    $supplierData = Supplier::with('purchases')->get();
    $ids = [];
    foreach ($supplierData as $key => $supplier) {
        $value = $supplier->purchases->sum('grand_total');
        if ($search != '') {
            if ($value == $search) {
                $ids[] = $supplier->id;
            }
        }
    }

    return $ids;
}

if (! function_exists('replaceArrayValue')) {
    function replaceArrayValue(&$array, $key, $replaceValue)
    {
        foreach ($array as $index => $value) {
            if (is_array($value)) {
                $array[$index] = replaceArrayValue($value, $key, $replaceValue);
            }
            if ($index == $key) {
                $array[$index] = $replaceValue;
            }
        }

        return $array;
    }
}

if (! function_exists('getLogo')) {
    function getLogo()
    {
        /** @var Setting $setting */
        $logoImage = Setting::where('key', '=', 'logo')->first()->value;

        $logo = '';
        if (File::exists(asset($logoImage))) {
            $logo = base64_encode(file_get_contents(asset($logoImage)));
        }

        return 'data:image/png;base64,' . $logo;
    }
}

if (! function_exists('currencyAlignment')) {
    function currencyAlignment($amount)
    {
        $currencyCode = getCurrencyCode();
        if ($currencyCode === '') {
            return (string) $amount;
        }

        if (getSettingValue('is_currency_right') != 1) {
            return $currencyCode . ' ' . $amount;
        }

        return $amount . ' ' . $currencyCode;
    }
}

if (! function_exists('currentTenantId')) {
    function currentTenantId()
    {
        return Auth::check() ? Auth::user()->tenant_id : null;
    }
}

if (! function_exists('getSadminSettingValue')) {
    /**
     * @param string $keyName
     * @param bool $refresh
     * @return mixed
     */
    function getSadminSettingValue($keyName, bool $refresh = false)
    {
        $useStaticCache = ! (app()->runningInConsole() && ! app()->runningUnitTests());
        $requestId = app()->bound('request') ? spl_object_id(request()) : 'cli';
        $key = $requestId . ':v' . SadminSetting::$cacheVersion . ':sadmin-' . $keyName;

        static $sadminSettingValues = [];

        if ($refresh) {
            unset($sadminSettingValues[$key]);
            if (! SadminSetting::isSecretKey((string) $keyName)) {
                Cache::forget(SadminSetting::PUBLIC_CACHE_KEY);
            }
        }

        if ($useStaticCache && array_key_exists($key, $sadminSettingValues)) {
            return $sadminSettingValues[$key];
        }

        if (count($sadminSettingValues) > 256) {
            $sadminSettingValues = [];
        }

        if (! SadminSetting::isSecretKey((string) $keyName)) {
            $publicMap = Cache::remember(SadminSetting::PUBLIC_CACHE_KEY, 300, static function (): array {
                return SadminSetting::whereNotIn('key', SadminSetting::SECRET_KEYS)
                    ->pluck('value', 'key')
                    ->toArray();
            });
            $value = $publicMap[$keyName] ?? null;
            if ($useStaticCache) {
                $sadminSettingValues[$key] = $value;
            }

            return $value;
        }

        /** @var SadminSetting $sadminSetting */
        $sadminSetting = SadminSetting::where('key', '=', $keyName)->first();
        $rawValue = $sadminSetting->value ?? null;
        $decrypted = SadminSetting::decryptSecretIfNeeded($rawValue);
        if ($useStaticCache) {
            $sadminSettingValues[$key] = $decrypted;
        }

        return $decrypted;
    }
}

if (! function_exists('isEmailVerificationEnabled')) {
    /**
     * Check whether global email verification is required by Super Admin setting.
     * Default: true (enabled).
     *
     * @param bool $refresh
     * @return bool
     */
    function isEmailVerificationEnabled(bool $refresh = false): bool
    {
        $val = getSadminSettingValue('email_verification', $refresh);
        if ($val === null) {
            return true;
        }

        return filter_var($val, FILTER_VALIDATE_BOOLEAN);
    }
}
function getPayPalSupportedCurrencies()
{
    return [
        'AUD',
        'BRL',
        'CAD',
        'CNY',
        'CZK',
        'DKK',
        'EUR',
        'HKD',
        'HUF',
        'ILS',
        'JPY',
        'MYR',
        'MXN',
        'TWD',
        'NZD',
        'NOK',
        'PHP',
        'PLN',
        'GBP',
        'RUB',
        'SGD',
        'SEK',
        'CHF',
        'THB',
        'USD',
    ];
}

if (!function_exists('getPlanFeature')) {
    function getPlanFeature($plan): array
    {
        if (empty($plan) || empty($plan->planFeature)) {
            return [];
        }

        $features = $plan->planFeature->getFillable();
        $planFeatures = [];
        foreach ($features as $feature) {
            $planFeatures[$feature] = $plan->planFeature->$feature;
        }
        arsort($planFeatures);

        return Arr::except($planFeatures, 'plan_id');
    }
}


if (!function_exists('getLoginUser')) {
    function getLoginUser()
    {
        $userId = session('auth');
        if ($userId) {
            return User::find($userId);
        }
        return null;
    }
}

if (!function_exists('getLoginUser')) {
    function getLoginUser()
    {
        $userId = session('auth');
        if ($userId) {
            return User::find($userId);
        }
        return null;
    }
}


/**
 * @return mixed
 */
if (!function_exists('getCurrentSubscription')) {
    function getCurrentSubscription()
    {
        if (getLoginUser()) {
            $subscription = Subscription::with(['plan'])->where('user_id', getLoginUser()->id)->where('status', Subscription::ACTIVE)->latest()->first();
            return $subscription;
        }
        return null;
    }
}

if (!function_exists('getAllLanguages')) {
    function getAllLanguages()
    {
        if (Schema::hasColumn('languages', 'status')) {
            return Language::where('status', true)->get();
        }

        return Language::all();
    }
}

if (!function_exists('getLocalLanguage')) {

    function getLocalLanguage()
    {
        $language = session()->get('locale');
        if (!$language) {
            $user = User::find(session()->get('auth'));
            if ($user) {
                $language = $user->language;
            }
        }

        return $language ?? 'en';
    }
}

if (!function_exists('getActiveStore')) {
    function getActiveStore()
    {
        if (Auth::check() && Auth::user()->tenant_id) {
            $tenantId = (string) Auth::user()->tenant_id;
            if (app()->runningInConsole() && ! app()->runningUnitTests()) {
                return Store::where('tenant_id', $tenantId)->first();
            }

            $requestId = app()->bound('request') ? spl_object_id(request()) : 'cli';
            $key = $requestId . ':' . Auth::id() . ':' . $tenantId;
            static $activeStores = [];

            if (! array_key_exists($key, $activeStores)) {
                if (count($activeStores) > 128) {
                    $activeStores = [];
                }
                $activeStores[$key] = Store::where('tenant_id', $tenantId)->first();
            }

            return $activeStores[$key];
        }
        return null;
    }
}

if (!function_exists('getActiveStoreName')) {
    function getActiveStoreName()
    {
        if (Auth::check() && Auth::user()->tenant_id) {
            $store = getActiveStore();
            return $store->name ?? (getSettingValue('store_name') ?? null);
        }
        return getSettingValue('store_name') ?? null;
    }
}

if (!function_exists('generatePDF')) {
    /**
     * Generate PDF with proper Arabic font support using MPDF
     * 
     * @param string $viewPath Path to the blade template
     * @param array $data Data to pass to the view
     * @param array $config PDF configuration options
     * @return string PDF content
     */
    function generatePDF(string $viewPath, array $data, array $config = []): string
    {
        $lang = getLoginUserLanguage();
        if ($lang == 'ar') {
            $pdf = Mpdf::loadView($viewPath, $data);
            return $pdf->output();
        }

        $html = view($viewPath, $data)->render();
        $hasBengali = $lang === 'bn' || (bool) preg_match('/\p{Bengali}/u', $html);

        if ($hasBengali) {
            // FreeSerifBold lacks Bengali glyphs; normalize bold elements to regular FreeSerif for mPDF
            $html = str_ireplace(
                ['<th', '</th>', '<b>', '</b>', '<strong>', '</strong>', 'font-weight: bold', 'font-weight:bold'],
                ['<td style="background:#f3f4f6;"', '</td>', '<span>', '</span>', '<span>', '</span>', 'font-weight: normal', 'font-weight: normal'],
                $html
            );
            $mpdfConfig = array_merge([
                'autoScriptToLang' => true,
                'autoLangToFont' => true,
                'default_font' => 'freeserif',
            ], $config['mpdf'] ?? []);
            $pdf = Mpdf::loadHTML($html, $mpdfConfig);
            return $pdf->output();
        }

        // Use DomPDF for other languages
        $pdf = PDF::loadHTML($html);
        if (! empty($config['paper'])) {
            $pdf->setPaper($config['paper'], $config['orientation'] ?? 'portrait');
        }
        return $pdf->output();
    }
}
