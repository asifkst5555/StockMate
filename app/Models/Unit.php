<?php

namespace App\Models;

use App\Traits\Archivable;
use App\Traits\HasJsonResourcefulData;
use App\Traits\Multitenantable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Facades\Auth;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

/**
 * Class Unit
 *
 * @property int $id
 * @property string $name
 * @property string $short_name
 * @property string $base_unit
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 *
 * @method static \Illuminate\Database\Eloquent\Builder|Unit newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|Unit newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|Unit query()
 * @method static \Illuminate\Database\Eloquent\Builder|Unit whereBaseUnit($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Unit whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Unit whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Unit whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Unit whereShortName($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Unit whereUpdatedAt($value)
 *
 * @mixin \Eloquent
 */
class Unit extends BaseModel
{
    use HasFactory, HasJsonResourcefulData, BelongsToTenant, Multitenantable, Archivable {
        Multitenantable::booted as protected bootMultitenantable;
    }

    protected $table = 'units';

    const JSON_API_TYPE = 'units';

    protected $fillable = [
        'tenant_id',
        'name',
        'short_name',
        'base_unit',
        'is_active',
        'archived_at',
        'archived_by',
        'archive_reason',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'archived_at' => 'datetime',
    ];

    protected static array $requestUnitCache = [];

    protected static function booted(): void
    {
        static::bootMultitenantable();

        static::saved(function () {
            static::$requestUnitCache = [];
        });
        static::deleted(function () {
            static::$requestUnitCache = [];
        });
    }

    /**
     * Resolve a unit row as an array using per-request tenant-scoped memoization.
     */
    public static function findCachedArray($id): ?array
    {
        if (empty($id)) {
            return null;
        }

        $tenantKey = (string) (Auth::user()?->tenant_id ?? '');
        if (! isset(static::$requestUnitCache[$tenantKey])) {
            static::$requestUnitCache[$tenantKey] = static::query()
                ->get()
                ->keyBy('id')
                ->map(fn (self $unit) => $unit->toArray())
                ->all();
        }

        return static::$requestUnitCache[$tenantKey][$id] ?? null;
    }

    public static function rules(): array
    {
        return [
            'name' => 'required|unique:units,name,NULL,id,tenant_id,' . Auth::user()->tenant_id,
            'short_name' => 'required',
            'base_unit' => ['required', 'integer', new \App\Rules\TenantExists('base_units')],
        ];
    }

    public function prepareLinks(): array
    {
        return [
            'self' => route('units.show', $this->id),
        ];
    }

    public function prepareAttributes(): array
    {
        $fields = [
            'name' => $this->name,
            'short_name' => $this->short_name,
            'base_unit' => $this->base_unit,
            'is_active' => $this->is_active ?? true,
            'archived_at' => $this->archived_at,
            'created_at' => $this->created_at,
            'base_unit_name' => $this->getBaseUnitName(),
        ];

        return $fields;
    }

    /**
     * @return array|string
     */
    public function getBaseUnitName()
    {
        return BaseUnit::findCachedArray($this->base_unit) ?? '';
    }
}
