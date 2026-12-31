<?php

namespace App\Models\AI;

use Illuminate\Database\Eloquent\Model;

class AiPromptTemplate extends Model
{
    protected $table = 'ai_prompt_templates';

    protected $fillable = [
        'key',
        'agent_key',
        'version',
        'system_prompt',
        'guardrails',
        'is_active',
        'updated_by',
    ];

    protected $casts = [
        'version' => 'integer',
        'guardrails' => 'array',
        'is_active' => 'boolean',
        'updated_by' => 'integer',
    ];
}
