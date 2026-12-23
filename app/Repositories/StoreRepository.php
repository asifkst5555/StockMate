<?php

namespace App\Repositories;

use App\Models\BaseUnit;
use App\Models\Customer;
use App\Models\MailTemplate;
use App\Models\MultiTenant;
use App\Models\Setting;
use App\Models\SmsSetting;
use App\Models\SmsTemplate;
use App\Models\Store;
use App\Models\Subscription;
use App\Models\UserStore;
use App\Models\Warehouse;
use Exception;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Class StoreRepository
 */
class StoreRepository extends BaseRepository
{
    /**
     * @var array
     */
    protected $fieldSearchable = [
        'name',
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
    public function model()
    {
        return Store::class;
    }

    public function store($input)
    {
        try {
            DB::beginTransaction();

            $profileData = $this->extractProfilePayload($input, true);

            $store = Store::create(array_merge([
                'name' => $input['name'],
                'user_id' => Auth::id(),
            ], $profileData));

            $tenant = MultiTenant::create(['store_id' => $store->id]);

            $store->update(['tenant_id' => $tenant->id]);

            $overrides = [
                'store_email' => $profileData['email'] ?? null,
                'store_phone' => $profileData['phone'] ?? null,
                'store_address' => $store->formattedAddress() ?: ($profileData['address_line'] ?? null),
                'country' => $profileData['country'] ?? 'Bangladesh',
                'currency' => $profileData['currency_id'] ?? null,
            ];

            App::make(AdminRepository::class)->defaultSettings($tenant->id, $overrides);

            $logoFile = $input['logo'] ?? $input['store_logo'] ?? null;
            if ($logoFile instanceof \Illuminate\Http\UploadedFile) {
                $logoUrl = $this->storeLogoForTenant($tenant->id, $logoFile);
                $store->update(['logo_path' => $logoUrl]);
            }

            $this->syncSettingsForTenant($store->refresh());

            DB::commit();
            return $store->refresh();
        } catch (Exception $exception) {
            DB::rollBack();
            throw new UnprocessableEntityHttpException($exception->getMessage());
        }
    }

    public function updateStore($input, $storeId)
    {
        try {
            DB::beginTransaction();

            $store = Store::findOrFail($storeId);
            $updates = [];

            if (array_key_exists('name', $input) && trim((string) $input['name']) !== '') {
                $updates['name'] = trim((string) $input['name']);
            }

            $updates = array_merge($updates, $this->extractProfilePayload($input, false));

            $removeLogo = isset($input['remove_logo']) && filter_var($input['remove_logo'], FILTER_VALIDATE_BOOLEAN);
            $logoFile = $input['logo'] ?? $input['store_logo'] ?? null;

            if ($removeLogo && ! ($logoFile instanceof \Illuminate\Http\UploadedFile)) {
                $this->clearLogoForTenant($store->tenant_id);
                $updates['logo_path'] = null;
            } elseif ($logoFile instanceof \Illuminate\Http\UploadedFile) {
                $updates['logo_path'] = $this->storeLogoForTenant($store->tenant_id, $logoFile);
            }

            if (! empty($updates)) {
                $store->update($updates);
            }

            $this->syncSettingsForTenant($store->refresh());

            DB::commit();
            return $store->refresh();
        } catch (Exception $exception) {
            DB::rollBack();
            throw new UnprocessableEntityHttpException($exception->getMessage());
        }
    }

    private function extractProfilePayload(array $input, bool $isCreate): array
    {
        $stringFields = [
            'display_name',
            'description',
            'phone',
            'alt_phone',
            'email',
            'website',
            'address_line',
            'holding_number',
            'area',
            'city',
            'postal_code',
            'country',
            'business_registration_number',
            'bin_vat_number',
            'tin_number',
            'invoice_header_text',
            'invoice_footer_text',
            'default_print_format',
        ];

        $payload = [];
        foreach ($stringFields as $field) {
            if (array_key_exists($field, $input)) {
                $val = $input[$field];
                $payload[$field] = ($val === null || $val === '') ? null : trim((string) $val);
            }
        }

        if (array_key_exists('currency_id', $input)) {
            $payload['currency_id'] = ! empty($input['currency_id']) ? (int) $input['currency_id'] : null;
        }

        foreach (['show_logo', 'show_address', 'show_contact'] as $boolField) {
            if (array_key_exists($boolField, $input)) {
                $payload[$boolField] = filter_var($input[$boolField], FILTER_VALIDATE_BOOLEAN);
            } elseif ($isCreate) {
                $payload[$boolField] = true;
            }
        }

        if ($isCreate && empty($payload['default_print_format'])) {
            $payload['default_print_format'] = 'a4';
        }

        return $payload;
    }

    private function storeLogoForTenant(?string $tenantId, \Illuminate\Http\UploadedFile $file): string
    {
        if (empty($tenantId)) {
            return '';
        }

        $setting = Setting::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('key', 'store_logo')
            ->first();

        if (! $setting) {
            $setting = new Setting([
                'tenant_id' => $tenantId,
                'key' => 'store_logo',
                'value' => '',
            ]);
            $setting->tenant_id = $tenantId;
            $setting->save();
        }

        $media = app(\App\Services\Media\ImageProcessingService::class)->attachToMediaCollection(
            $setting,
            $file,
            Setting::PATH,
            config('app.media_disc'),
            null,
            true
        );

        $url = $media->getFullUrl();
        $setting->update(['value' => $url]);

        return $url;
    }

    private function clearLogoForTenant(?string $tenantId): void
    {
        if (empty($tenantId)) {
            return;
        }

        $setting = Setting::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('key', 'store_logo')
            ->first();

        if ($setting) {
            $setting->clearMediaCollection(Setting::PATH);
            $setting->update(['value' => '']);
        }
    }

    private function syncSettingsForTenant(Store $store): void
    {
        if (empty($store->tenant_id)) {
            return;
        }

        $formattedAddr = $store->formattedAddress();
        $map = [
            'company_name' => $store->display_name ?: $store->name,
            'store_name' => $store->name,
            'store_email' => $store->email,
            'email' => $store->email,
            'store_phone' => $store->phone,
            'phone' => $store->phone,
            'store_address' => $formattedAddr ?: $store->address_line,
            'address' => $formattedAddr ?: $store->address_line,
            'store_postcode' => $store->postal_code,
            'city' => $store->city,
            'country' => $store->country,
            'website' => $store->website,
            'vat_number' => $store->bin_vat_number,
            'tax_number' => $store->bin_vat_number ?: $store->tin_number,
            'notes' => $store->invoice_footer_text,
            'show_logo_in_receipt' => $store->show_logo ? '1' : '0',
            'show_address' => $store->show_address ? '1' : '0',
            'show_phone' => $store->show_contact ? '1' : '0',
            'show_email' => $store->show_contact ? '1' : '0',
        ];

        if ($store->currency_id) {
            $map['currency'] = (string) $store->currency_id;
        }

        foreach ($map as $key => $value) {
            if ($value === null) {
                continue;
            }
            $existing = Setting::withoutGlobalScopes()
                ->where('tenant_id', $store->tenant_id)
                ->where('key', $key)
                ->first();
            if ($existing) {
                $existing->update(['value' => (string) $value]);
            } else {
                $setting = new Setting([
                    'tenant_id' => $store->tenant_id,
                    'key' => $key,
                    'value' => (string) $value,
                ]);
                $setting->tenant_id = $store->tenant_id;
                $setting->save();
            }
        }
    }

    public function deleteStore($storeId)
    {
        try {
            DB::beginTransaction();

            $store = Store::find($storeId);
            if (! $store) {
                throw new UnprocessableEntityHttpException('Store not found.');
            }

            $inspection = app(\App\Services\Lifecycle\DependencyInspectorService::class)->inspect('store', $store);
            if (! ($inspection['can_delete'] ?? false)) {
                throw new UnprocessableEntityHttpException(
                    $inspection['blocking_reason'] ?? 'Store has historical business records and cannot be permanently deleted. Deactivate the store instead.'
                );
            }

            $tenant = MultiTenant::where('id', $store->tenant_id)
                ->where('store_id', $store->id)
                ->first();

            if ($tenant) {
                $user = Auth::user();
                if ($user && $user->tenant_id == $tenant->id) {
                    throw new UnprocessableEntityHttpException(__('messages.error.cannot_delete_active_store'));
                }

                if (UserStore::where('store_id', $store->id)->exists()) {
                    throw new UnprocessableEntityHttpException(__('messages.error.cannot_delete_assigned_store'));
                }

                if ($user && Subscription::where('user_id', $user->id)->where('status', Subscription::PENDING)->exists()) {
                    throw new UnprocessableEntityHttpException(__('messages.error.cannot_delete_store_with_pending_payment'));
                }

                $tenant->deleteDatabaseIfExists();

                $tenant->unsetEventDispatcher();
                $tenant->forceDelete();
            }

            $store->delete();

            DB::commit();
            return true;
        } catch (Exception $exception) {
            DB::rollBack();
            throw new UnprocessableEntityHttpException($exception->getMessage());
        }
    }
}
