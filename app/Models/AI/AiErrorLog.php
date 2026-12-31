<?php

namespace App\Models\AI;

use Illuminate\Database\Eloquent\Model;

class AiErrorLog extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'ai_error_logs';

    protected $fillable = [
        'tenant_id',
        'user_id',
        'feature_key',
        'provider',
        'model',
        'http_status',
        'error_code',
        'message',
        'trace_id',
        'created_at',
    ];

    protected $casts = [
        'user_id' => 'integer',
        'http_status' => 'integer',
        'created_at' => 'datetime',
    ];
}
