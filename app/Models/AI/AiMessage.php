<?php

namespace App\Models\AI;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiMessage extends Model
{
    protected $table = 'ai_messages';

    protected $fillable = [
        'ai_conversation_id',
        'role',
        'content',
        'tool_calls',
        'tool_name',
        'metadata',
        'provider',
        'model',
        'tokens_in',
        'tokens_out',
        'latency_ms',
        'feedback',
        'feedback_note',
    ];

    protected $casts = [
        'ai_conversation_id' => 'integer',
        'tool_calls' => 'array',
        'metadata' => 'array',
        'tokens_in' => 'integer',
        'tokens_out' => 'integer',
        'latency_ms' => 'integer',
    ];

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(AiConversation::class, 'ai_conversation_id');
    }
}
