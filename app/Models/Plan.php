<?php

namespace App\Models;

use App\Models\Contracts\JsonResourceful;
use App\Traits\HasJsonResourcefulData;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Plan extends BaseModel implements JsonResourceful
{
    use HasFactory, HasJsonResourcefulData;

    const JSON_API_TYPE = 'plans';

    public const TIER_FREE = 'free';
    public const TIER_STARTER = 'starter';
    public const TIER_PROFESSIONAL = 'professional';
    public const TIER_BUSINESS = 'business';
    public const TIER_ENTERPRISE = 'enterprise';
    public const TIER_CUSTOM = 'custom';

    public const TIERS = [
        self::TIER_FREE => 'Free',
        self::TIER_STARTER => 'Starter',
        self::TIER_PROFESSIONAL => 'Professional',
        self::TIER_BUSINESS => 'Business',
        self::TIER_ENTERPRISE => 'Enterprise',
        self::TIER_CUSTOM => 'Custom',
    ];

    protected $fillable = [
        'name',
        'tier',
        'price',
        'frequency',
        'assign_while_register',
        'is_active',
        'is_public',
        'trial_days',
        'custom_duration_days',
        'currency_id',
        'no_of_stores',
    ];

    protected $casts = [
        'price' => 'double',
        'frequency' => 'integer',
        'assign_while_register' => 'boolean',
        'is_active' => 'boolean',
        'is_public' => 'boolean',
        'trial_days' => 'integer',
        'custom_duration_days' => 'integer',
        'currency_id' => 'integer',
        'no_of_stores' => 'integer',
    ];

    public static $rules = [
        'name' => 'required',
        'currency_id' => 'required',
        'price' => 'required|numeric|min:0',
        'frequency' => 'required|in:1,2,3,4',
        'no_of_stores' => 'required|integer|min:-1|not_in:0',
        'assign_while_register' => 'boolean',
        'trial_days' => 'nullable|numeric|min:0',
        'tier' => 'nullable|string|in:free,starter,professional,business,enterprise,custom,standard',
        'is_active' => 'nullable|boolean',
        'is_public' => 'nullable|boolean',
        'custom_duration_days' => 'nullable|integer|min:1',
    ];

    const WEEKLY = 1;

    const MONTHLY = 2;

    const YEARLY = 3;

    const UNLIMITED = 4;

    const FREQUENCY = [
        self::WEEKLY => 'Weekly',
        self::MONTHLY => 'Monthly',
        self::YEARLY => 'Yearly',
        self::UNLIMITED => 'Unlimited',
    ];

    public function prepareLinks(): array
    {
        return [
            'self' => route('plans.show', $this->id),
        ];
    }

    public function prepareAttributes(): array
    {
        return [
            'name' => $this->name,
            'tier' => $this->tier ?? 'standard',
            'price' => $this->price,
            'frequency' => $this->frequency,
            'assign_while_register' => (bool) $this->assign_while_register,
            'is_active' => (bool) $this->is_active,
            'is_public' => (bool) $this->is_public,
            'trial_days' => $this->trial_days,
            'custom_duration_days' => $this->custom_duration_days,
            'currency_id' => $this->currency_id,
            'no_of_stores' => $this->no_of_stores,
            'currency_symbol' => $this->currency->symbol ?? '$',
            'features' => $this->planFeature,
            'limits' => $this->limits,
            'created_at' => $this->created_at,
        ];
    }

    public function currency()
    {
        return $this->belongsTo(Currency::class);
    }

    public function planFeature(): HasOne
    {
        return $this->hasOne(PlanFeature::class, 'plan_id');
    }

    public function limits(): HasOne
    {
        return $this->hasOne(PlanLimit::class, 'plan_id');
    }

    public function privateOffers(): HasMany
    {
        return $this->hasMany(PrivatePlanOffer::class, 'plan_id');
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class, 'plan_id');
    }
}
