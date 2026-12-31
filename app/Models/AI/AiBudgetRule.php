<?php

namespace App\Models\AI;

use Illuminate\Database\Eloquent\Model;

class AiBudgetRule extends Model
{
    public const SCOPE_GLOBAL = 'global';
    public const SCOPE_PLAN = 'plan';
    public const SCOPE_TENANT = 'tenant';
    public const SCOPE_USER = 'user';

    protected $table = 'ai_budget_rules';

    protected $fillable = [
        'scope_type',
        'scope_id',
        'monthly_budget_usd',
        'monthly_token_limit',
        'daily_request_limit',
        'daily_voice_minutes_limit',
        'alert_threshold_pct',
        'hard_stop',
        'is_active',
    ];

    protected $casts = [
        'monthly_budget_usd' => 'float',
        'monthly_token_limit' => 'integer',
        'daily_request_limit' => 'integer',
        'daily_voice_minutes_limit' => 'integer',
        'alert_threshold_pct' => 'integer',
        'hard_stop' => 'boolean',
        'is_active' => 'boolean',
    ];
}
