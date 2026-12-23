<?php

namespace App\Models;

use App\Traits\Archivable;
use App\Traits\HasJsonResourcefulData;
use App\Traits\Multitenantable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

/**
 * App\Models\Variation
 *
 * @property int $id
 * @property string $name
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\VariationType> $variation_types
 * @property-read int|null $variation_types_count
 * @method static \Illuminate\Database\Eloquent\Builder|Variation newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|Variation newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|Variation query()
 * @method static \Illuminate\Database\Eloquent\Builder|Variation whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Variation whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Variation whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Variation whereUpdatedAt($value)
 * @mixin \Eloquent
 */
class Variation extends BaseModel
{
    use HasFactory, HasJsonResourcefulData, BelongsToTenant, Multitenantable, Archivable;

    const JSON_API_TYPE = 'variations';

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

    public function prepareLinks(): array
    {
        return [
            'self' => route('variations.show', $this->id),
        ];
    }


    public function prepareAttributes(): array
    {

        foreach ($this->variation_types as $type) {
            $variation_types[] = [
                'id' => $type->id,
                'name' => $type->name,
            ];
        }

        $fields = [
            'id' => $this->id,
            'name' => $this->name,
            'is_active' => $this->is_active ?? true,
            'archived_at' => $this->archived_at,
            'variation_types' => $variation_types ?? [],
        ];

        return $fields;
    }

    /**
     *
     * @return HasMany
     */
    public function variation_types(): HasMany
    {
        return $this->hasMany(VariationType::class);
    }

    public function variationProducts(): HasMany
    {
        return $this->hasMany(VariationProduct::class);
    }
}
