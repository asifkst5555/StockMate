<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlanEntitlement extends Model
{
    use HasFactory;

    protected $table = 'plan_entitlements';

    protected $fillable = [
        'plan_id',
        'module_id',
        'feature_id',
        'entitlement_key',
        'is_enabled',
        'limit_value',
        'config_json',
    ];

    protected $casts = [
        'plan_id' => 'integer',
        'module_id' => 'integer',
        'feature_id' => 'integer',
        'is_enabled' => 'boolean',
        'limit_value' => 'integer',
        'config_json' => 'array',
    ];

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'plan_id');
    }

    public function module(): BelongsTo
    {
        return $this->belongsTo(SaasModule::class, 'module_id');
    }

    public function feature(): BelongsTo
    {
        return $this->belongsTo(SaasFeature::class, 'feature_id');
    }
}
