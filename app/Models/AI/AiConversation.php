<?php

namespace App\Models\AI;

use App\Models\Store;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class AiConversation extends Model
{
    public const STATUS_ACTIVE = 'active';
    public const STATUS_ARCHIVED = 'archived';

    protected $table = 'ai_conversations';

    protected $fillable = [
        'uuid',
        'tenant_id',
        'store_id',
        'user_id',
        'title',
        'agent_key',
        'rolling_summary',
        'summary_through_message_id',
        'status',
        'last_message_at',
        'expires_at',
    ];

    protected $casts = [
        'store_id' => 'integer',
        'user_id' => 'integer',
        'summary_through_message_id' => 'integer',
        'last_message_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $conv) {
            if (empty($conv->uuid)) {
                $conv->uuid = (string) Str::uuid();
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(AiMessage::class, 'ai_conversation_id')->orderBy('id');
    }
}
