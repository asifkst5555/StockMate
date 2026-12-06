<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SystemNotification extends Model
{
    use HasFactory;

    protected $table = 'system_notifications';

    protected $fillable = [
        'tenant_id',
        'store_id',
        'user_id',
        'subscription_id',
        'type',
        'category',
        'event_type',
        'priority',
        'title',
        'message',
        'action_url',
        'entity_type',
        'entity_id',
        'dedupe_key',
        'is_read',
        'read_at',
        'data',
    ];

    protected $casts = [
        'user_id' => 'integer',
        'store_id' => 'integer',
        'subscription_id' => 'integer',
        'entity_id' => 'integer',
        'is_read' => 'boolean',
        'read_at' => 'datetime',
        'data' => 'array',
    ];

    const TYPE_SUBSCRIPTION_EXPIRING = 'subscription_expiring';
    const TYPE_SUBSCRIPTION_EXPIRED = 'subscription_expired';
    const TYPE_SUBSCRIPTION_GRACE = 'subscription_grace_period';
    const TYPE_SUBSCRIPTION_SUSPENDED = 'subscription_suspended';
    const TYPE_PAYMENT_SUCCESS = 'payment_success';
    const TYPE_PAYMENT_FAILED = 'payment_failed';
    const TYPE_PRIVATE_OFFER = 'private_offer_granted';

    const CATEGORY_SALES = 'sales';
    const CATEGORY_INVENTORY = 'inventory';
    const CATEGORY_PURCHASES = 'purchases';
    const CATEGORY_CUSTOMERS = 'customers';
    const CATEGORY_FINANCE = 'finance';
    const CATEGORY_USERS = 'users';
    const CATEGORY_IMPORTS = 'imports';
    const CATEGORY_BACKUP = 'backup';
    const CATEGORY_SUBSCRIPTION = 'subscription';
    const CATEGORY_SYSTEM = 'system';

    const PRIORITY_LOW = 'low';
    const PRIORITY_NORMAL = 'normal';
    const PRIORITY_HIGH = 'high';
    const PRIORITY_CRITICAL = 'critical';

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class, 'store_id');
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class, 'subscription_id');
    }

    public function scopeForUser(Builder $query, User $user): Builder
    {
        $query->where('user_id', $user->id);
        if (!empty($user->tenant_id)) {
            $query->where(function (Builder $q) use ($user) {
                $q->where('tenant_id', $user->tenant_id)
                  ->orWhereNull('tenant_id');
            });
        }
        return $query;
    }

    public function markAsRead(): bool
    {
        if ($this->is_read) {
            return true;
        }
        return $this->update([
            'is_read' => true,
            'read_at' => now(),
        ]);
    }
}
