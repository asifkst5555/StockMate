<?php

namespace App\Models;

use App\Models\Contracts\JsonResourceful;
use App\Traits\HasJsonResourcefulData;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SystemBackup extends BaseModel implements JsonResourceful
{
    use HasFactory, HasJsonResourcefulData;

    public const STATUS_PENDING = 'pending';
    public const STATUS_IN_PROGRESS = 'in_progress';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_FAILED = 'failed';
    public const STATUS_VERIFIED = 'verified';

    protected $table = 'system_backups';

    protected $fillable = [
        'backup_uid',
        'user_id',
        'filename',
        'disk',
        'file_path',
        'file_size',
        'table_counts',
        'media_counts',
        'checksum',
        'manifest',
        'is_encrypted',
        'status',
        'error_message',
    ];

    protected $casts = [
        'table_counts' => 'array',
        'media_counts' => 'array',
        'manifest' => 'array',
        'file_size' => 'integer',
        'is_encrypted' => 'boolean',
    ];

    public static function rules(): array
    {
        return [];
    }

    public function prepareLinks(): array
    {
        return [
            'download_url' => route('sadmin.system-backups.download', ['systemBackup' => $this->id]),
        ];
    }

    public function prepareAttributes(): array
    {
        return [
            'id' => $this->id,
            'backup_uid' => $this->backup_uid,
            'filename' => $this->filename,
            'file_size' => $this->file_size,
            'table_counts' => $this->table_counts,
            'media_counts' => $this->media_counts,
            'checksum' => $this->checksum,
            'is_encrypted' => $this->is_encrypted,
            'status' => $this->status,
            'error_message' => $this->error_message,
            'created_at' => $this->created_at,
            'user' => $this->user ? [
                'id' => $this->user->id,
                'name' => trim(($this->user->first_name ?? '') . ' ' . ($this->user->last_name ?? '')),
                'email' => $this->user->email,
            ] : null,
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
