<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SubscriptionAuditLog extends Model
{
    use HasFactory;

    protected $table = 'subscription_audit_logs';

    protected $fillable = [
        'subscription_id',
        'user_id',
        'performed_by',
        'action_type',
        'previous_state',
        'new_state',
        'reason',
        'ip_address',
        'user_agent',
        'meta',
    ];

    protected $casts = [
        'subscription_id' => 'integer',
        'user_id' => 'integer',
        'performed_by' => 'integer',
        'previous_state' => 'array',
        'new_state' => 'array',
        'meta' => 'array',
    ];

    const ACTION_PLAN_ASSIGNED = 'plan_assigned';
    const ACTION_PLAN_CHANGED = 'plan_changed';
    const ACTION_TRIAL_GRANTED = 'trial_granted';
    const ACTION_SUBSCRIPTION_EXTENDED = 'subscription_extended';
    const ACTION_SUSPENDED = 'suspended';
    const ACTION_REACTIVATED = 'reactivated';
    const ACTION_CANCELLED = 'cancelled';
    const ACTION_OFFER_ASSIGNED = 'offer_assigned';
    const ACTION_STATUS_UPDATED = 'status_updated';
    const ACTION_PRICE_OVERRIDDEN = 'price_overridden';

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class, 'subscription_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function performer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'performed_by');
    }

    /**
     * Enforce application-level immutability.
     */
    protected static function booted(): void
    {
        static::updating(function () {
            throw new \LogicException('Subscription audit logs are immutable and cannot be modified.');
        });

        static::deleting(function () {
            throw new \LogicException('Subscription audit logs are immutable and cannot be deleted.');
        });
    }
}
