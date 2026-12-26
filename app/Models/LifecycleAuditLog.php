<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LifecycleAuditLog extends Model
{
    use HasFactory;

    protected $table = 'lifecycle_audit_logs';

    public const UPDATED_AT = null;

    protected $fillable = [
        'tenant_id',
        'store_id',
        'actor_user_id',
        'actor_name',
        'actor_role',
        'entity_type',
        'entity_id',
        'entity_reference',
        'action',
        'reason',
        'before_values',
        'after_values',
        'related_transaction_ids',
        'approval_request_id',
        'approved_by_user_id',
        'approved_by_role',
        'correlation_id',
        'ip_address',
        'user_agent',
        'created_at',
    ];

    protected $casts = [
        'store_id' => 'integer',
        'actor_user_id' => 'integer',
        'approval_request_id' => 'integer',
        'approved_by_user_id' => 'integer',
        'before_values' => 'array',
        'after_values' => 'array',
        'related_transaction_ids' => 'array',
        'created_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(function () {
            throw new \LogicException('Lifecycle audit logs are immutable.');
        });

        static::deleting(function () {
            throw new \LogicException('Lifecycle audit logs are immutable.');
        });
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id')->withoutGlobalScope('tenant');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by_user_id')->withoutGlobalScope('tenant');
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class, 'store_id');
    }

    public function approvalRequest(): BelongsTo
    {
        return $this->belongsTo(LifecycleApprovalRequest::class, 'approval_request_id');
    }
}
