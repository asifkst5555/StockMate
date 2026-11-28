<?php

namespace App\Models;

use App\Models\Contracts\JsonResourceful;
use App\Traits\HasJsonResourcefulData;
use App\Traits\Multitenantable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

class StoreRestoreAudit extends BaseModel implements JsonResourceful
{
    use HasFactory, HasJsonResourcefulData, BelongsToTenant, Multitenantable;

    protected $table = 'store_restore_audits';

    protected $fillable = [
        'restore_uid',
        'tenant_id',
        'store_id',
        'user_id',
        'backup_id',
        'mode',
        'status',
        'snapshot_backup_id',
        'source_filename',
        'source_checksum',
        'manifest_summary',
        'dry_run_results',
        'execution_results',
        'error_message',
        'ip_address',
    ];

    protected $casts = [
        'manifest_summary' => 'array',
        'dry_run_results' => 'array',
        'execution_results' => 'array',
    ];

    public static function rules(): array
    {
        return [];
    }

    public function prepareLinks(): array
    {
        return [];
    }

    public function prepareAttributes(): array
    {
        return [
            'id' => $this->id,
            'restore_uid' => $this->restore_uid,
            'tenant_id' => $this->tenant_id,
            'store_id' => $this->store_id,
            'user_id' => $this->user_id,
            'backup_id' => $this->backup_id,
            'mode' => $this->mode,
            'status' => $this->status,
            'snapshot_backup_id' => $this->snapshot_backup_id,
            'source_filename' => $this->source_filename,
            'manifest_summary' => $this->manifest_summary,
            'dry_run_results' => $this->dry_run_results,
            'execution_results' => $this->execution_results,
            'error_message' => $this->error_message,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function backup(): BelongsTo
    {
        return $this->belongsTo(StoreBackup::class, 'backup_id');
    }
}
