<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TenantEntitlementOverride extends Model
{
    use HasFactory;

    protected $table = 'tenant_entitlement_overrides';

    const MODE_ENABLE = 'enable';
    const MODE_DISABLE = 'disable';
    const MODE_LIMIT = 'limit';

    protected $fillable = [
        'owner_user_id',
        'tenant_id',
        'module_id',
        'feature_id',
        'scope_key',
        'override_mode',
        'limit_value',
        'reason',
        'expires_at',
        'created_by',
    ];

    protected $casts = [
        'owner_user_id' => 'integer',
        'module_id' => 'integer',
        'feature_id' => 'integer',
        'limit_value' => 'integer',
        'expires_at' => 'datetime',
        'created_by' => 'integer',
    ];

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(MultiTenant::class, 'tenant_id');
    }

    public function module(): BelongsTo
    {
        return $this->belongsTo(SaasModule::class, 'module_id');
    }

    public function feature(): BelongsTo
    {
        return $this->belongsTo(SaasFeature::class, 'feature_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }
}
