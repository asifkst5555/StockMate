<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SaasFeature extends Model
{
    use HasFactory;

    protected $table = 'saas_features';

    protected $fillable = [
        'module_id',
        'key',
        'name',
        'description',
        'feature_type',
        'legacy_plan_feature_column',
        'permission_keys',
        'default_enabled',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'module_id' => 'integer',
        'permission_keys' => 'array',
        'default_enabled' => 'boolean',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function module(): BelongsTo
    {
        return $this->belongsTo(SaasModule::class, 'module_id');
    }

    public function dependencies(): BelongsToMany
    {
        return $this->belongsToMany(
            self::class,
            'saas_feature_dependencies',
            'feature_id',
            'depends_on_feature_id'
        )->withTimestamps();
    }

    public function dependents(): BelongsToMany
    {
        return $this->belongsToMany(
            self::class,
            'saas_feature_dependencies',
            'depends_on_feature_id',
            'feature_id'
        )->withTimestamps();
    }

    public function planEntitlements(): HasMany
    {
        return $this->hasMany(PlanEntitlement::class, 'feature_id');
    }
}
