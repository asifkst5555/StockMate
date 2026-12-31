<?php

namespace App\Models\AI;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class AiActionProposal extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_EXECUTED = 'executed';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_EXPIRED = 'expired';
    public const STATUS_FAILED = 'failed';

    protected $table = 'ai_action_proposals';

    protected $fillable = [
        'uuid',
        'tenant_id',
        'store_id',
        'user_id',
        'ai_conversation_id',
        'ai_message_id',
        'agent_key',
        'action_type',
        'title',
        'summary',
        'payload_json',
        'status',
        'expires_at',
        'confirmed_at',
        'confirmed_by',
        'executed_at',
        'result_json',
        'error_message',
    ];

    protected $casts = [
        'store_id' => 'integer',
        'user_id' => 'integer',
        'ai_conversation_id' => 'integer',
        'ai_message_id' => 'integer',
        'confirmed_by' => 'integer',
        'payload_json' => 'array',
        'result_json' => 'array',
        'expires_at' => 'datetime',
        'confirmed_at' => 'datetime',
        'executed_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $proposal) {
            if (empty($proposal->uuid)) {
                $proposal->uuid = (string) Str::uuid();
            }
        });
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(AiConversation::class, 'ai_conversation_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
