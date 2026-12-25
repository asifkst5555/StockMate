<?php

namespace App\Repositories;

use App\Models\Setting;
use Exception;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Class SettingRepository
 */
class SettingRepository extends BaseRepository
{
    /**
     * @var array
     */
    protected $fieldSearchable = [
        'key',
        'value',
    ];

    /**
     * @var string[]
     */
    protected $allowedFields = [
        'key',
        'value',
    ];

    /**
     * Return searchable fields
     */
    public function getFieldsSearchable(): array
    {
        return $this->fieldSearchable;
    }

    /**
     * Configure the Model
     **/
    public function model(): string
    {
        return Setting::class;
    }

    /**
     * @return mixed
     */
    public function updateSettings($input)
    {
        try {
            DB::beginTransaction();
            $activeTenantId = getActiveStore()?->tenant_id ?? Auth::user()?->tenant_id;
            if (empty($activeTenantId)) {
                throw new UnprocessableEntityHttpException('Active store tenant context is required to update settings.');
            }

            if (isset($input['store_logo']) && !empty($input['store_logo'])) {
                /** @var Setting $setting */
                $setting = Setting::withoutGlobalScopes()
                    ->where('key', 'store_logo')
                    ->where('tenant_id', $activeTenantId)
                    ->first();
                if (! $setting) {
                    $setting = Setting::create([
                        'key' => 'store_logo',
                        'tenant_id' => $activeTenantId,
                    ]);
                }
                $media = app(\App\Services\Media\ImageProcessingService::class)->attachToMediaCollection(
                    $setting,
                    $input['store_logo'],
                    Setting::PATH,
                    config('app.media_disc'),
                    null,
                    true
                );
                $setting = $setting->refresh();
                $input['store_logo'] = $media->getFullUrl();
            }

            $settingInputArray = Arr::only($input, [
                'store_logo',
                'store_email',
                'store_phone',
                'store_postcode',
                'store_address',
                'currency',
                'country',
                'state',
                'city',
                'is_currency_right',
                'default_customer',
                'default_warehouse',
                'date_format',
                'stripe_key',
                'stripe_secret',
                'sms_gateway',
                'twillo_sid',
                'twillo_token',
                'twillo_from',
                'smtp_host',
                'smtp_port',
                'smtp_username',
                'smtp_password',
                'smtp_Encryption',
                'purchase_code',
                'purchase_return_code',
                'sale_code',
                'sale_return_code',
                'expense_code',
                'show_logo_in_receipt',
            ]);

            $tenantSecretKeys = ['stripe_secret', 'twillo_token', 'smtp_password'];
            $storeProfileOwnedKeys = [
                'store_logo',
                'store_email',
                'store_phone',
                'store_postcode',
                'store_address',
                'currency',
                'country',
                'state',
                'city',
            ];

            foreach ($settingInputArray as $key => $value) {
                // V-05: Preserve existing tenant secret if blank or masked placeholder submitted
                if (in_array($key, $tenantSecretKeys, true) && ($value === '' || $value === null || $value === '********')) {
                    continue;
                }
                // Store Profile is the single source of truth for identity/branding;
                // never overwrite existing Store Profile settings with blank/empty values via General Settings.
                if (in_array($key, $storeProfileOwnedKeys, true) && ($value === '' || $value === null)) {
                    continue;
                }
                $setting = Setting::withoutGlobalScopes()
                    ->where('key', '=', $key)
                    ->where('tenant_id', '=', $activeTenantId)
                    ->first();
                if ($setting) {
                    $setting->update(['value' => $value]);
                } else {
                    Setting::create([
                        'key' => $key,
                        'value' => $value,
                        'tenant_id' => $activeTenantId,
                    ]);
                }
            }
            DB::commit();

            // Return only allowlisted fields (never raw unvalidated $input or secret values)
            return Arr::except($settingInputArray, $tenantSecretKeys);
        } catch (Exception $exception) {
            DB::rollBack();
            throw new UnprocessableEntityHttpException($exception->getMessage());
        }
    }

    public function updateReceiptSetting($input)
    {
        try {
            DB::beginTransaction();

            $settingInputArray = Arr::only($input, ['show_note', 'show_phone', 'show_customer', 'show_address', 'show_email', 'show_warehouse', 'show_tax_discount_shipping', 'show_logo_in_receipt', 'show_barcode_in_receipt', 'notes', 'show_product_code', 'show_tax']);

            foreach ($settingInputArray as $key => $value) {
                $setting = Setting::where('key', $key)->first();
                if ($setting) {
                    $setting->update(['value' => $value]);
                } else {
                    $setting = new Setting();
                    $setting->key = $key;
                    $setting->value = $value;
                    $setting->save();
                }
            }
            DB::commit();

            return $input;
        } catch (Exception $exception) {
            DB::rollBack();
            throw new UnprocessableEntityHttpException($exception->getMessage());
        }
    }

    public function updatePosSettings($input)
    {
        try {
            DB::beginTransaction();
            if (isset($input['enable_pos_click_audio']) && $input['enable_pos_click_audio'] == 'false') {
                $setting = Setting::where('key', 'click_audio')->first();
                if ($setting) {
                    $setting->clearMediaCollection(Setting::CLICK_AUDIO);
                    $setting->delete();
                }
            } else {
                if (isset($input['click_audio']) && !empty($input['click_audio'])) {
                    /** @var Setting $setting */
                    $setting = Setting::where('key', 'click_audio')->first();
                    if (! $setting) {
                        $setting = Setting::create([
                            'tenant_id' => Auth::user()->tenant_id,
                            'key' => 'click_audio'
                        ]);
                    }
                    $setting->clearMediaCollection(Setting::CLICK_AUDIO);
                    $audioExt = strtolower($input['click_audio']->guessExtension() ?: $input['click_audio']->getClientOriginalExtension() ?: 'mp3');
                    $media = $setting->addMedia($input['click_audio'])
                        ->usingFileName(\Illuminate\Support\Str::uuid() . '.' . $audioExt)
                        ->toMediaCollection(Setting::CLICK_AUDIO, config('app.media_disc'));
                    $setting = $setting->refresh();
                    $input['click_audio'] = $media->getFullUrl();
                }
            }

            $booleanKeys = [
                'pos_show_product_image',
                'pos_show_product_name',
                'pos_show_product_price',
                'pos_show_stock_badge',
                'pos_show_sku',
                'pos_show_brand',
                'pos_show_category_filter',
                'pos_show_brand_filter',
                'pos_use_default_warehouse',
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

            $settingInputArray = Arr::only($input, array_merge([
                'enable_pos_click_audio',
                'click_audio',
                'show_pos_stock_product',
                'pos_grid_columns',
                'pos_cash_drawer_mode',
            ], $booleanKeys));

            foreach ($booleanKeys as $bKey) {
                if (array_key_exists($bKey, $settingInputArray)) {
                    $settingInputArray[$bKey] = filter_var($settingInputArray[$bKey], FILTER_VALIDATE_BOOLEAN) ? 'true' : 'false';
                }
            }
            if (array_key_exists('pos_grid_columns', $settingInputArray)) {
                $settingInputArray['pos_grid_columns'] = (string) (int) $settingInputArray['pos_grid_columns'];
            }
            if (array_key_exists('pos_cash_drawer_mode', $settingInputArray)) {
                $mode = strtolower(trim((string) $settingInputArray['pos_cash_drawer_mode']));
                if (in_array($mode, ['manual', 'physical', 'hybrid'], true)) {
                    $settingInputArray['pos_cash_drawer_mode'] = $mode;
                    if ($mode === 'manual') {
                        $settingInputArray['pos_cd_auto_open_on_cash_sale'] = 'false';
                    }
                } else {
                    unset($settingInputArray['pos_cash_drawer_mode']);
                }
            }
            if (! empty($input['pos_cd_bridge_secret'])) {
                $settingInputArray['pos_cd_bridge_secret'] = (string) $input['pos_cd_bridge_secret'];
            }

            $activeTenantId = getActiveStore()?->tenant_id ?? Auth::user()?->tenant_id;
            if (empty($activeTenantId)) {
                throw new UnprocessableEntityHttpException('Active store tenant context is required to update POS settings.');
            }

            foreach ($settingInputArray as $key => $value) {
                $setting = Setting::withoutGlobalScopes()
                    ->where('key', '=', $key)
                    ->where('tenant_id', '=', $activeTenantId)
                    ->first();
                if ($setting) {
                    $setting->update(['value' => $value]);
                } else {
                    Setting::create([
                        'tenant_id' => $activeTenantId,
                        'key' => $key,
                        'value' => $value
                    ]);
                }
            }

            if (! empty($input['pos_warehouses']) && is_array($input['pos_warehouses'])) {
                foreach ($input['pos_warehouses'] as $whItem) {
                    if (! is_array($whItem) || empty($whItem['id'])) {
                        continue;
                    }
                    $wh = \App\Models\Warehouse::whereKey((int) $whItem['id'])->first();
                    if ($wh) {
                        $wh->pos_enabled = filter_var($whItem['pos_enabled'] ?? true, FILTER_VALIDATE_BOOLEAN);
                        $wh->save();
                    }
                }
            }
            DB::commit();

            return $input;
        } catch (Exception $exception) {
            DB::rollBack();
            throw new UnprocessableEntityHttpException($exception->getMessage());
        }
    }

    public function updateDualScreenSettings($input)
    {
        try {
            DB::beginTransaction();

            if (!empty(array_filter([
                $input['image1'] ?? null,
                $input['image2'] ?? null,
                $input['image3'] ?? null,
                $input['image4'] ?? null,
                $input['image5'] ?? null
            ]))) {
                /** @var Setting $setting */
                $setting = Setting::firstOrCreate(['key' => 'dual_screen_images']);

                $existingMedia = $setting->getMedia(Setting::DUAL_SCREEN);
                $imageUrls = [];
                $incomingUrls = [];
                foreach (['image1', 'image2', 'image3', 'image4', 'image5'] as $field) {
                    if (!empty($input[$field])) {
                        if ($input[$field] instanceof \Illuminate\Http\UploadedFile) {
                            $media = app(\App\Services\Media\ImageProcessingService::class)->attachToMediaCollection(
                                $setting,
                                $input[$field],
                                Setting::DUAL_SCREEN,
                                config('app.media_disc')
                            );
                            $url = $media->getFullUrl();
                            $imageUrls[] = $url;
                            $incomingUrls[] = $url;
                        } elseif (filter_var($input[$field], FILTER_VALIDATE_URL)) {
                            $imageUrls[] = $input[$field];
                            $incomingUrls[] = $input[$field];
                        }
                    }
                }
                foreach ($existingMedia as $media) {
                    if (!in_array($media->getFullUrl(), $incomingUrls)) {
                        $media->delete();
                    }
                }
                $input['dual_screen_images'] = json_encode($imageUrls);
            } else {
                /** @var Setting $setting */
                $setting = Setting::firstOrCreate(['key' => 'dual_screen_images']);
                $setting->clearMediaCollection(Setting::DUAL_SCREEN);
                $input['dual_screen_images'] = json_encode([]);
            }

            $settingInputArray = Arr::only($input, [
                'dual_screen_header_text',
                'dual_screen_images',
            ]);

            foreach ($settingInputArray as $key => $value) {
                $setting = Setting::where('key', '=', $key)->first();
                if ($setting) {
                    $setting->update(['value' => $value]);
                } else {
                    Setting::create([
                        'tenant_id' => Auth::user()->tenant_id,
                        'key' => $key,
                        'value' => $value,
                    ]);
                }
            }
            DB::commit();

            return $input;
        } catch (Exception $exception) {
            DB::rollBack();
            throw new UnprocessableEntityHttpException($exception->getMessage());
        }
    }
}
