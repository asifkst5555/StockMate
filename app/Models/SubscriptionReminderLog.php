<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SubscriptionReminderLog extends Model
{
    use HasFactory;

    protected $table = 'subscription_reminder_logs';

    protected $fillable = [
        'subscription_id',
        'reminder_stage',
        'channel',
        'sent_to',
        'status',
        'attempts',
        'last_error',
        'sent_at',
        'meta',
    ];

    protected $casts = [
        'subscription_id' => 'integer',
        'attempts' => 'integer',
        'sent_at' => 'datetime',
        'meta' => 'array',
    ];

    const STAGE_TRIAL_ENDING_SOON = 'trial_ending_soon';
    const STAGE_7_DAYS_BEFORE = '7_days_before';
    const STAGE_5_DAYS_BEFORE = '5_days_before';
    const STAGE_3_DAYS_BEFORE = '3_days_before';
    const STAGE_1_DAY_BEFORE = '1_day_before';
    const STAGE_ON_EXPIRY = 'on_expiry';
    const STAGE_GRACE_STARTED = 'grace_started';
    const STAGE_GRACE_PERIOD_ENDING = 'grace_period_ending';
    const STAGE_SUSPENDED = 'suspended';
    const STAGE_PAYMENT_PENDING = 'payment_pending';

    const CHANNEL_EMAIL = 'email';
    const CHANNEL_IN_APP = 'in_app';
    const CHANNEL_SMS = 'sms';

    const STATUS_SENT = 'sent';
    const STATUS_FAILED = 'failed';
    const STATUS_PENDING_RETRY = 'pending_retry';

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class, 'subscription_id');
    }
}
