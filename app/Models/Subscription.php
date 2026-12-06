<?php

namespace App\Models;

use App\Models\Contracts\JsonResourceful;
use App\Traits\HasJsonResourcefulData;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class Subscription extends Model implements JsonResourceful, HasMedia
{
    use HasFactory, HasJsonResourcefulData, InteractsWithMedia;

    protected $fillable = [
        'user_id',
        'plan_id',
        'offer_id',
        'transaction_id',
        'payment_type',
        'plan_amount',
        'payable_amount',
        'plan_frequency',
        'start_date',
        'end_date',
        'trial_ends_at',
        'grace_period_ends_at',
        'status',
        'is_paid',
        'data',
        'notes',
    ];

    const ATTACHMENT = 'attachment';

    const INACTIVE = 0;

    const ACTIVE = 1;

    const PENDING = 2;

    const REJECTED = 3;

    const STATUS = [
        self::INACTIVE => 'Inactive',
        self::ACTIVE => 'Active',
        self::PENDING => 'Pending',
        self::REJECTED => 'Rejected',
    ];

    const TYPE_FREE = 0;

    const TYPE_STRIPE = 1;

    const TYPE_PAYPAL = 2;

    const TYPE_MANUAL = 3;

    const TYPE_RAZORPAY = 4;

    const TYPE_PAYSTACK = 5;

    const PAYMENT_TYPES = [
        self::TYPE_FREE => 'Free',
        self::TYPE_STRIPE => 'Stripe',
        self::TYPE_PAYPAL => 'PayPal',
        self::TYPE_MANUAL => 'Manual',
        self::TYPE_RAZORPAY => 'RazorPay',
        self::TYPE_PAYSTACK => 'Paystack',
    ];

    public function prepareLinks(): array
    {
        return [
            'self' => route('subscriptions.show', $this->id),
        ];
    }

    public function prepareAttributes(): array
    {
        $lifecycleService = app(\App\Services\Subscription\SubscriptionLifecycleService::class);
        $effectiveStatus = $lifecycleService->evaluateLifecycleState($this);
        $user = $this->relationLoaded('user')
            ? $this->getRelation('user')
            : $this->user()->withoutGlobalScopes()->first();

        return [
            'user_id' => $this->user_id,
            'user_name' => $user->full_name ?? '',
            'user_email' => $user->email ?? '',
            'user_phone' => $user->phone ?? '',
            'plan_id' => $this->plan_id,
            'plan_name' => $this->plan->name ?? '',
            'payment_type' => $this->payment_type,
            'transaction_id' => $this->transaction_id,
            'transaction_reference' => $this->transaction->transaction_id ?? null,
            'transaction_date' => $this->transaction->created_at ?? null,
            'plan_amount' => $this->plan_amount,
            'payable_amount' => $this->payable_amount,
            'plan_frequency' => $this->plan_frequency,
            'start_date' => $this->start_date,
            'end_date' => $this->end_date,
            'trial_ends_at' => $this->trial_ends_at,
            'grace_period_ends_at' => $this->grace_period_ends_at,
            'currency_symbol' => $this->plan->currency->symbol ?? '',
            'status' => $this->status,
            'effective_status' => $effectiveStatus,
            'effective_status_label' => match ($effectiveStatus) {
                \App\Services\Subscription\SubscriptionLifecycleService::STATE_ACTIVE => 'Active',
                \App\Services\Subscription\SubscriptionLifecycleService::STATE_TRIAL => 'Trial',
                \App\Services\Subscription\SubscriptionLifecycleService::STATE_GRACE_PERIOD => 'Grace Period',
                \App\Services\Subscription\SubscriptionLifecycleService::STATE_EXPIRED => 'Expired',
                \App\Services\Subscription\SubscriptionLifecycleService::STATE_SUSPENDED => 'Suspended',
                \App\Services\Subscription\SubscriptionLifecycleService::STATE_CANCELLED => 'Cancelled',
                \App\Services\Subscription\SubscriptionLifecycleService::STATE_PENDING_PAYMENT => 'Pending',
                default => 'Expired',
            },
            'notes' => $this->notes ?? null,
            'attachment' => $this->attachment_url,
        ];
    }

    public function getAttachmentUrlAttribute()
    {
        $media = $this->getMedia(self::ATTACHMENT)->first();
        if ($media) {
            return url("/api/subscriptions/{$this->id}/attachment");
        }
        return null;
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function plan()
    {
        return $this->belongsTo(Plan::class);
    }

    public function transaction()
    {
        return $this->belongsTo(Transaction::class);
    }

    public function offer(): BelongsTo
    {
        return $this->belongsTo(PrivatePlanOffer::class, 'offer_id');
    }

    public function reminderLogs(): HasMany
    {
        return $this->hasMany(SubscriptionReminderLog::class, 'subscription_id');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(SubscriptionAuditLog::class, 'subscription_id');
    }

    public function isTrial(): bool
    {
        return ! empty($this->trial_ends_at) && $this->trial_ends_at > $this->start_date;
    }

    public function isInGracePeriod(): bool
    {
        $now = Carbon::now();

        return ! empty($this->grace_period_ends_at)
            && $this->end_date <= $now
            && $this->grace_period_ends_at >= $now;
    }

    public function isExpired(): bool
    {
        $now = Carbon::now();

        if ($this->end_date > $now) {
            return false;
        }

        if ((! empty($this->trial_ends_at) && $this->trial_ends_at < $now) || $this->end_date < $now) {
            return true;
        }

        return false;
    }
}
