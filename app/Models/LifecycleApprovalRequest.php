<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LifecycleApprovalRequest extends Model
{
    use HasFactory;

    protected $table = 'lifecycle_approval_requests';

    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_EXPIRED = 'expired';

    protected $fillable = [
        'tenant_id',
        'store_id',
        'entity_type',
        'entity_id',
        'entity_reference',
        'action',
        'payload_json',
        'reason',
        'target_state_hash',
        'status',
        'requested_by',
        'requested_role',
        'reviewed_by',
        'reviewed_role',
        'review_note',
        'reviewed_at',
        'expires_at',
    ];

    protected $casts = [
        'store_id' => 'integer',
        'entity_id' => 'integer',
        'requested_by' => 'integer',
        'reviewed_by' => 'integer',
        'payload_json' => 'array',
        'reviewed_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by')->withoutGlobalScope('tenant');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by')->withoutGlobalScope('tenant');
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class, 'store_id');
    }
}
