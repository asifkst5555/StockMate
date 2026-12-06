<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SaasEntitlementAuditLog extends Model
{
    use HasFactory;

    protected $table = 'saas_entitlement_audit_logs';

    protected $fillable = [
        'actor_id',
        'action',
        'target_type',
        'target_id',
        'previous_state',
        'new_state',
        'reason',
        'ip_address',
    ];

    protected $casts = [
        'actor_id' => 'integer',
        'previous_state' => 'array',
        'new_state' => 'array',
    ];

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    protected static function booted(): void
    {
        static::updating(function () {
            throw new \LogicException('SaaS entitlement audit logs are immutable.');
        });

        static::deleting(function () {
            throw new \LogicException('SaaS entitlement audit logs are immutable.');
        });
    }
}
