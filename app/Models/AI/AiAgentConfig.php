<?php

namespace App\Models\AI;

use Illuminate\Database\Eloquent\Model;

class AiAgentConfig extends Model
{
    protected $table = 'ai_agent_configs';

    protected $fillable = [
        'agent_key',
        'name',
        'description',
        'allowed_tools',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'allowed_tools' => 'array',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];
}
