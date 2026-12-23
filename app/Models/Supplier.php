<?php

namespace App\Models;

use App\Traits\Archivable;
use App\Traits\HasJsonResourcefulData;
use App\Traits\Multitenantable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Auth;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

/**
 * App\Models\Supplier
 *
 * @method static \Illuminate\Database\Eloquent\Builder|Supplier newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|Supplier newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|Supplier query()
 *
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string $phone
 * @property string $country
 * @property string $city
 * @property string $address
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 *
 * @method static \Illuminate\Database\Eloquent\Builder|Supplier whereAddress($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Supplier whereCity($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Supplier whereCountry($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Supplier whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Supplier whereEmail($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Supplier whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Supplier whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Supplier wherePhone($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Supplier whereUpdatedAt($value)
 *
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Purchase> $purchases
 * @property-read int|null $purchases_count
 *
 * @mixin \Eloquent
 */
class Supplier extends BaseModel
{
    use HasFactory, HasJsonResourcefulData, BelongsToTenant, Multitenantable, Archivable;

    protected $table = 'suppliers';

    const JSON_API_TYPE = 'suppliers';

    public const OPENING_PAYABLE = 'payable';
    public const OPENING_ADVANCE = 'advance';

    protected $fillable = [
        'tenant_id',
        'name',
        'email',
        'phone',
        'country',
        'city',
        'address',
        'opening_balance',
        'opening_balance_type',
        'opening_balance_date',
        'opening_balance_notes',
        'opening_balance_updated_by',
        'is_active',
        'archived_at',
        'archived_by',
        'archive_reason',
    ];

    protected $casts = [
        'opening_balance' => 'double',
        'opening_balance_date' => 'date:Y-m-d',
        'is_active' => 'boolean',
        'archived_at' => 'datetime',
    ];

    public static function rules(): array
    {
        return [
            'name' => 'required',
            'email' => 'required|email|unique:suppliers,email,NULL,id,tenant_id,' . Auth::user()->tenant_id,
            'phone' => 'required|numeric',
            'country' => 'required',
            'city' => 'required',
            'address' => 'required',
        ];
    }

    public function prepareLinks(): array
    {
        return [
            'self' => route('suppliers.show', $this->id),
        ];
    }

    public function prepareAttributes(): array
    {
        $fields = [
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'country' => $this->country,
            'city' => $this->city,
            'address' => $this->address,
            'opening_balance' => round((float) ($this->opening_balance ?? 0), 2),
            'opening_balance_type' => $this->opening_balance_type ?? self::OPENING_PAYABLE,
            'opening_balance_date' => $this->opening_balance_date?->format('Y-m-d'),
            'opening_balance_notes' => $this->opening_balance_notes,
            'opening_balance_updated_by' => $this->opening_balance_updated_by,
            'is_active' => $this->is_active ?? true,
            'archived_at' => $this->archived_at,
            'archive_reason' => $this->archive_reason ?? null,
            'created_at' => $this->created_at,
        ];

        return $fields;
    }

    /**
     * Minimal safe supplier fields for non-supplier-management dropdowns
     * (prevents exposing contact PII or financial opening-balance metadata).
     */
    public function prepareDropdownAttributes(): array
    {
        return [
            'name' => $this->name,
        ];
    }

    public function purchases(): HasMany
    {
        return $this->hasMany(Purchase::class, 'supplier_id', 'id');
    }

    public function purchasePayments(): HasMany
    {
        return $this->hasMany(PurchasePayment::class, 'supplier_id', 'id');
    }

    public function purchasePaymentAllocations(): HasMany
    {
        return $this->hasMany(PurchasePaymentAllocation::class, 'supplier_id', 'id');
    }
}
