<?php

namespace App\Models;

use App\Models\Contracts\JsonResourceful;
use App\Traits\HasJsonResourcefulData;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

class Store extends BaseModel implements JsonResourceful
{
    use HasFactory, HasJsonResourcefulData;

    public const PROFILE_FIELDS = [
        'display_name',
        'logo_path',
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
        'currency_id',
        'invoice_header_text',
        'invoice_footer_text',
        'show_logo',
        'show_address',
        'show_contact',
        'default_print_format',
    ];

    protected $fillable = [
        'name',
        'tenant_id',
        'user_id',
        'status',
        'display_name',
        'logo_path',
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
        'currency_id',
        'invoice_header_text',
        'invoice_footer_text',
        'show_logo',
        'show_address',
        'show_contact',
        'default_print_format',
    ];

    protected $casts = [
        'status' => 'boolean',
        'currency_id' => 'integer',
        'show_logo' => 'boolean',
        'show_address' => 'boolean',
        'show_contact' => 'boolean',
    ];

    public static function rules(): array
    {
        return [
            'name' => 'required|string|max:255',
            'display_name' => 'nullable|string|max:255',
            'description' => 'nullable|string|max:2000',
            'phone' => 'nullable|string|max:50',
            'alt_phone' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:255',
            'website' => 'nullable|string|max:255',
            'address_line' => 'nullable|string|max:500',
            'holding_number' => 'nullable|string|max:100',
            'area' => 'nullable|string|max:255',
            'city' => 'nullable|string|max:100',
            'postal_code' => 'nullable|string|max:30',
            'country' => 'nullable|string|max:100',
            'business_registration_number' => 'nullable|string|max:100',
            'bin_vat_number' => 'nullable|string|max:100',
            'tin_number' => 'nullable|string|max:100',
            'currency_id' => 'nullable|integer|exists:currencies,id',
            'invoice_header_text' => 'nullable|string|max:500',
            'invoice_footer_text' => 'nullable|string|max:500',
            'show_logo' => 'nullable',
            'show_address' => 'nullable',
            'show_contact' => 'nullable',
            'default_print_format' => 'nullable|in:58mm,80mm,a4',
            'logo' => 'nullable|file|image|mimes:jpg,jpeg,png,webp|mimetypes:image/jpeg,image/png,image/webp|max:2048',
            'store_logo' => 'nullable|file|image|mimes:jpg,jpeg,png,webp|mimetypes:image/jpeg,image/png,image/webp|max:2048',
            'remove_logo' => 'nullable',
        ];
    }

    public function prepareLinks(): array
    {
        return [
            //
        ];
    }

    public function formattedAddress(?array $settings = null): string
    {
        $hasOwnAddress = collect([
            $this->holding_number,
            $this->address_line,
            $this->area,
            $this->city,
            $this->postal_code,
            $this->country,
        ])->contains(fn ($v) => is_string($v) && trim($v) !== '');

        if ($hasOwnAddress) {
            $rawParts = [
                $this->holding_number ? ('Holding: ' . trim($this->holding_number)) : null,
                $this->address_line,
                $this->area,
                $this->city,
                $this->postal_code,
                $this->country,
            ];
        } else {
            $legacyAddress = trim((string) ($settings['store_address'] ?? $settings['address'] ?? ''));
            // If legacy store_address already contains a full comma-separated address,
            // do not blindly append unrelated default city/country settings (e.g. Kushtia, Bangladesh).
            if ($legacyAddress !== '' && str_contains($legacyAddress, ',')) {
                $rawParts = [$legacyAddress];
            } else {
                $rawParts = [
                    $legacyAddress !== '' ? $legacyAddress : null,
                    $settings['city'] ?? null,
                    $settings['store_postcode'] ?? null,
                    $settings['country'] ?? null,
                ];
            }
        }

        $deduped = [];
        $combinedLower = '';
        foreach ($rawParts as $part) {
            if (! is_string($part)) {
                continue;
            }
            $trimmed = trim($part);
            if ($trimmed === '') {
                continue;
            }
            $lower = mb_strtolower($trimmed);
            if ($combinedLower !== '' && str_contains($combinedLower, $lower)) {
                continue;
            }
            $deduped[] = $trimmed;
            $combinedLower = mb_strtolower(implode(', ', $deduped));
        }

        return implode(', ', $deduped);
    }

    public function prepareAttributes(): array
    {
        $settings = [];
        if (! empty($this->tenant_id)) {
            $settings = Setting::withoutGlobalScopes()
                ->where('tenant_id', $this->tenant_id)
                ->whereIn('key', [
                    'store_logo',
                    'store_email',
                    'email',
                    'store_phone',
                    'phone',
                    'store_address',
                    'address',
                    'store_postcode',
                    'city',
                    'country',
                    'currency',
                    'website',
                    'tax_number',
                    'vat_number',
                    'notes',
                    'show_logo_in_receipt',
                    'show_address',
                    'show_phone',
                    'show_email',
                ])
                ->pluck('value', 'key')
                ->all();
        }

        $logoUrl = trim((string) ($this->logo_path ?: ($settings['store_logo'] ?? '')));
        $currencyId = $this->currency_id ?: (! empty($settings['currency']) ? (int) $settings['currency'] : null);
        $currencySymbol = $currencyId ? (Currency::where('id', $currencyId)->value('symbol') ?? '') : '';

        return [
            'name' => $this->name,
            'display_name' => $this->display_name ?? '',
            'logo_url' => $logoUrl,
            'logo_path' => $this->logo_path ?? '',
            'description' => $this->description ?? '',
            'phone' => $this->phone ?: ($settings['store_phone'] ?? $settings['phone'] ?? ''),
            'alt_phone' => $this->alt_phone ?? '',
            'email' => $this->email ?: ($settings['store_email'] ?? $settings['email'] ?? ''),
            'website' => $this->website ?: ($settings['website'] ?? ''),
            'address_line' => $this->address_line ?: ($settings['store_address'] ?? $settings['address'] ?? ''),
            'holding_number' => $this->holding_number ?? '',
            'area' => $this->area ?? '',
            'city' => $this->city ?: ($settings['city'] ?? ''),
            'postal_code' => $this->postal_code ?: ($settings['store_postcode'] ?? ''),
            'country' => $this->country ?: ($settings['country'] ?? ''),
            'formatted_address' => $this->formattedAddress($settings),
            'business_registration_number' => $this->business_registration_number ?? '',
            'bin_vat_number' => $this->bin_vat_number ?: ($settings['vat_number'] ?? $settings['tax_number'] ?? ''),
            'tin_number' => $this->tin_number ?? '',
            'currency_id' => $currencyId,
            'currency_symbol' => $currencySymbol,
            'invoice_header_text' => $this->invoice_header_text ?? '',
            'invoice_footer_text' => $this->invoice_footer_text ?: ($settings['notes'] ?? ''),
            'show_logo' => $this->show_logo !== null ? (bool) $this->show_logo : (($settings['show_logo_in_receipt'] ?? '1') == '1'),
            'show_address' => $this->show_address !== null ? (bool) $this->show_address : (($settings['show_address'] ?? '1') == '1'),
            'show_contact' => $this->show_contact !== null ? (bool) $this->show_contact : ((($settings['show_phone'] ?? '1') == '1') || (($settings['show_email'] ?? '1') == '1')),
            'default_print_format' => $this->default_print_format ?: 'a4',
            'tenant_id' => $this->tenant_id,
            'status' => $this->status,
            'users' => UserStore::where('store_id', $this->id)->count(),
            'active' => Auth::check() && Auth::user()->tenant_id === $this->tenant_id,
        ];
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'currency_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function dashboardSetting(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(StoreDashboardSetting::class, 'store_id');
    }

    public function dashboardCategories(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(StoreDashboardCategory::class, 'store_id');
    }

    public function warehouses(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Warehouse::class, 'store_id', 'id');
    }

    public function posCategoryOrders(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(StorePosCategoryOrder::class, 'store_id', 'id');
    }

    public function posProductOrders(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(StorePosProductOrder::class, 'store_id', 'id');
    }
}
