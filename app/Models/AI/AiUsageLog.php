<?php

namespace App\Models\AI;

use Illuminate\Database\Eloquent\Model;

class AiUsageLog extends Model
{
    public const UPDATED_AT = null;

    public const STATUS_SUCCESS = 'success';
    public const STATUS_FALLBACK = 'fallback';
    public const STATUS_ERROR = 'error';
    public const STATUS_BUDGET_BLOCKED = 'budget_blocked';

    protected $table = 'ai_usage_logs';

    protected $fillable = [
        'tenant_id',
        'store_id',
        'user_id',
        'ai_conversation_id',
        'feature_key',
        'agent_key',
        'provider',
        'model',
        'tokens_in',
        'tokens_out',
        'audio_seconds',
        'tts_chars',
        'duration_ms',
        'estimated_cost_usd',
        'status',
        'fallback_used',
        'error_code',
        'created_at',
    ];

    protected $casts = [
        'store_id' => 'integer',
        'user_id' => 'integer',
        'ai_conversation_id' => 'integer',
        'tokens_in' => 'integer',
        'tokens_out' => 'integer',
        'audio_seconds' => 'float',
        'tts_chars' => 'integer',
        'duration_ms' => 'integer',
        'estimated_cost_usd' => 'float',
        'fallback_used' => 'boolean',
        'created_at' => 'datetime',
    ];
}
