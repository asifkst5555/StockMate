<?php

namespace App\Models;

use App\Traits\HasJsonResourcefulData;
use App\Traits\Multitenantable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Auth;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

/**
 * App\Models\Warehouse
 *
 * @property int $id
 * @property string $name
 * @property string $phone
 * @property string $country
 * @property string $city
 * @property string|null $email
 * @property string|null $zip_code
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 *
 * @method static \Illuminate\Database\Eloquent\Builder|Warehouse newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|Warehouse newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|Warehouse query()
 * @method static \Illuminate\Database\Eloquent\Builder|Warehouse whereCity($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Warehouse whereCountry($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Warehouse whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Warehouse whereEmail($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Warehouse whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Warehouse whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Warehouse wherePhone($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Warehouse whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Warehouse whereZipCode($value)
 *
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Expense> $expenses
 * @property-read int|null $expenses_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Product> $products
 * @property-read int|null $products_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Purchase> $purchases
 * @property-read int|null $purchases_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Sale> $sales
 * @property-read int|null $sales_count
 *
 * @mixin \Eloquent
 */
class Warehouse extends BaseModel
{
    use HasFactory, HasJsonResourcefulData, BelongsToTenant, Multitenantable;

    protected $table = 'warehouses';

    const JSON_API_TYPE = 'warehouses';

    protected $fillable = [
        'tenant_id',
        'store_id',
        'name',
        'code',
        'phone',
        'country',
        'city',
        'address',
        'warehouse_type',
        'status',
        'email',
        'zip_code',
    ];

    protected $casts = [
        'store_id' => 'integer',
        'status' => 'boolean',
        'pos_enabled' => 'boolean',
    ];

    public static function boot()
    {
        parent::boot();

        static::saving(function (self $warehouse) {
            if (array_key_exists('code', $warehouse->getAttributes())) {
                $warehouse->code = ! empty($warehouse->code)
                    ? strtoupper(trim((string) $warehouse->code))
                    : null;
            }

            if (empty($warehouse->store_id) && ! empty($warehouse->tenant_id) && \Illuminate\Support\Facades\Schema::hasColumn('warehouses', 'store_id')) {
                $resolvedStoreId = Store::where('tenant_id', $warehouse->tenant_id)->value('id');
                if ($resolvedStoreId) {
                    $warehouse->store_id = (int) $resolvedStoreId;
                }
            }

            if (! empty($warehouse->store_id)) {
                $store = Store::whereKey((int) $warehouse->store_id)->first();
                if (! $store) {
                    throw new \InvalidArgumentException('Selected store does not exist.');
                }
                if (! empty($warehouse->tenant_id) && (string) $store->tenant_id !== (string) $warehouse->tenant_id) {
                    throw new \InvalidArgumentException('Warehouse store_id must belong to the same tenant.');
                }
                if (empty($warehouse->tenant_id) && ! empty($store->tenant_id)) {
                    $warehouse->tenant_id = $store->tenant_id;
                }
            }
        });
    }

    public static function rules(): array
    {
        $tenantId = Auth::user()?->tenant_id;

        return [
            'store_id' => 'nullable|integer|exists:stores,id',
            'name' => 'required|unique:warehouses,name,NULL,id,tenant_id,' . $tenantId,
            'code' => 'nullable|string|max:50|unique:warehouses,code,NULL,id,tenant_id,' . $tenantId,
            'phone' => 'required|numeric',
            'country' => 'required',
            'city' => 'required',
            'address' => 'nullable|string|max:500',
            'warehouse_type' => 'nullable|string|in:branch,retail,backroom,distribution,storage,central,pos,godown',
            'status' => 'sometimes|boolean',
            'email' => 'nullable|email|unique:warehouses,email,NULL,id,tenant_id,' . $tenantId,
            'zip_code' => 'nullable|numeric',
        ];
    }

    public function prepareLinks(): array
    {
        return [
            'self' => route('warehouses.show', $this->id),
        ];
    }

    public function prepareAttributes(): array
    {
        $fields = [
            'store_id' => $this->store_id ? (int) $this->store_id : null,
            'store_name' => $this->relationLoaded('store') ? ($this->store?->display_name ?: $this->store?->name) : null,
            'name' => $this->name,
            'code' => $this->code,
            'phone' => $this->phone,
            'country' => $this->country,
            'city' => $this->city,
            'address' => $this->address,
            'warehouse_type' => $this->warehouse_type ?? 'branch',
            'status' => $this->status !== null ? (bool) $this->status : true,
            'email' => $this->email,
            'zip_code' => $this->zip_code,
            'pos_enabled' => (bool) ($this->pos_enabled ?? true),
            'created_at' => $this->created_at,
        ];

        return $fields;
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class, 'store_id', 'id');
    }

    public function prepareWarehouses(): array
    {
        $fields = [
            'id' => $this->id,
            'name' => $this->name,
        ];

        return $fields;
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class, 'warehouse_id', 'id');
    }

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class, 'warehouse_id', 'id');
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class, 'warehouse_id', 'id');
    }

    public function purchases(): HasMany
    {
        return $this->hasMany(Purchase::class, 'warehouse_id', 'id');
    }
}
