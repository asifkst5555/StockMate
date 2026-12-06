<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PrivatePlanOffer extends Model
{
    use HasFactory;

    protected $table = 'private_plan_offers';

    protected $fillable = [
        'plan_id',
        'name',
        'offer_code',
        'custom_price',
        'discount_percentage',
        'custom_duration_days',
        'trial_days',
        'max_redemptions',
        'redemptions_count',
        'starts_at',
        'expires_at',
        'is_active',
        'created_by',
        'notes',
    ];

    protected $casts = [
        'plan_id' => 'integer',
        'custom_price' => 'double',
        'discount_percentage' => 'double',
        'custom_duration_days' => 'integer',
        'trial_days' => 'integer',
        'max_redemptions' => 'integer',
        'redemptions_count' => 'integer',
        'starts_at' => 'datetime',
        'expires_at' => 'datetime',
        'is_active' => 'boolean',
        'created_by' => 'integer',
    ];

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'plan_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function targets(): HasMany
    {
        return $this->hasMany(PrivatePlanTarget::class, 'offer_id');
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class, 'offer_id');
    }

    public function isAvailable(): bool
    {
        if (! $this->is_active) {
            return false;
        }

        $now = Carbon::now();

        if ($this->starts_at && $this->starts_at->isFuture()) {
            return false;
        }

        if ($this->expires_at && $this->expires_at->isPast()) {
            return false;
        }

        if ($this->max_redemptions !== null && $this->redemptions_count >= $this->max_redemptions) {
            return false;
        }

        return true;
    }
}
