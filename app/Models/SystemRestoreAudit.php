<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SystemRestoreAudit extends BaseModel
{
    use HasFactory;

    protected $table = 'system_restore_audits';

    protected $fillable = [
        'restore_uid',
        'backup_uid',
        'user_id',
        'source_filename',
        'tables_restored',
        'media_files_restored',
        'pre_restore_snapshot_path',
        'status',
        'failure_reason',
        'ip_address',
        'user_agent',
    ];

    protected $casts = [
        'tables_restored' => 'array',
        'media_files_restored' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
