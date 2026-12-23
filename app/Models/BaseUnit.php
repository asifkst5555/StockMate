<?php

namespace App\Models;

use App\Traits\Archivable;
use App\Traits\HasJsonResourcefulData;
use App\Traits\Multitenantable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Facades\Auth;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

/**
 * Class BaseUnit
 *
 * @property int $id
 * @property string $name
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 *
 * @method static \Illuminate\Database\Eloquent\Builder|BaseUnit newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|BaseUnit newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|BaseUnit query()
 * @method static \Illuminate\Database\Eloquent\Builder|BaseUnit whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|BaseUnit whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|BaseUnit whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder|BaseUnit whereUpdatedAt($value)
 *
 * @property int $is_default
 *
 * @method static \Illuminate\Database\Eloquent\Builder|BaseUnit whereIsDefault($value)
 *
 * @mixin \Eloquent
 */
class BaseUnit extends BaseModel
{
    use HasFactory, HasJsonResourcefulData, BelongsToTenant, Multitenantable, Archivable {
        Multitenantable::booted as protected bootMultitenantable;
    }

    protected $table = 'base_units';

    protected $fillable = [
        'tenant_id',
        'name',
        'is_active',
        'archived_at',
        'archived_by',
        'archive_reason',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'archived_at' => 'datetime',
    ];

    protected static array $requestBaseUnitCache = [];

    protected static function booted(): void
    {
        static::bootMultitenantable();

        static::saved(function () {
            static::$requestBaseUnitCache = [];
        });
        static::deleted(function () {
            static::$requestBaseUnitCache = [];
        });
    }

    /**
     * Resolve a base unit row as an array using per-request tenant-scoped memoization.
     */
    public static function findCachedArray($id): ?array
    {
        if (empty($id)) {
            return null;
        }

        $tenantKey = (string) (Auth::user()?->tenant_id ?? '');
        if (! isset(static::$requestBaseUnitCache[$tenantKey])) {
            static::$requestBaseUnitCache[$tenantKey] = static::query()
                ->get()
                ->keyBy('id')
                ->map(fn (self $unit) => $unit->toArray())
                ->all();
        }

        return static::$requestBaseUnitCache[$tenantKey][$id] ?? null;
    }

    public function prepareLinks(): array
    {
        return [
            'self' => route('base-units.show', $this->id),
        ];
    }

    public function prepareAttributes(): array
    {
        $fields = [
            'name' => $this->name,
            'is_active' => $this->is_active ?? true,
            'archived_at' => $this->archived_at,
        ];

        return $fields;
    }
}
