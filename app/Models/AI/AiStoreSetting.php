<?php

namespace App\Models\AI;

use Illuminate\Database\Eloquent\Model;

class AiStoreSetting extends Model
{
    protected $table = 'ai_store_settings';

    protected $fillable = [
        'tenant_id',
        'store_id',
        'custom_instructions',
        'preferred_language',
        'voice_auto_play',
        'tone',
        'updated_by',
    ];

    protected $casts = [
        'store_id' => 'integer',
        'voice_auto_play' => 'boolean',
        'updated_by' => 'integer',
    ];
}
