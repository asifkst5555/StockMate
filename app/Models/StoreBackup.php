<?php

namespace App\Models;

use App\Models\Contracts\JsonResourceful;
use App\Traits\HasJsonResourcefulData;
use App\Traits\Multitenantable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

class StoreBackup extends BaseModel implements JsonResourceful
{
    use HasFactory, HasJsonResourcefulData, BelongsToTenant, Multitenantable;

    public const STATUS_PENDING = 'pending';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_FAILED = 'failed';
    public const STATUS_VERIFIED = 'verified';

    protected $table = 'store_backups';

    protected $fillable = [
        'backup_uid',
        'tenant_id',
        'store_id',
        'user_id',
        'filename',
        'disk',
        'file_path',
        'file_size',
        'record_counts',
        'media_counts',
        'checksum',
        'manifest',
        'status',
        'error_message',
    ];

    protected $casts = [
        'record_counts' => 'array',
        'media_counts' => 'array',
        'manifest' => 'array',
        'file_size' => 'integer',
    ];

    public static function rules(): array
    {
        return [];
    }

    public function prepareLinks(): array
    {
        return [
            'download_url' => route('store-backups.download', ['backup' => $this->id]),
        ];
    }

    public function prepareAttributes(): array
    {
        return [
            'id' => $this->id,
            'backup_uid' => $this->backup_uid,
            'tenant_id' => $this->tenant_id,
            'store_id' => $this->store_id,
            'store_name' => $this->store?->name,
            'user_id' => $this->user_id,
            'user_name' => $this->user?->first_name . ' ' . $this->user?->last_name,
            'filename' => $this->filename,
            'file_size' => $this->file_size,
            'file_size_formatted' => $this->formatBytes($this->file_size),
            'record_counts' => $this->record_counts,
            'media_counts' => $this->media_counts,
            'total_records' => is_array($this->record_counts) ? array_sum($this->record_counts) : 0,
            'total_media' => is_array($this->media_counts) ? array_sum($this->media_counts) : 0,
            'checksum' => $this->checksum,
            'status' => $this->status,
            'error_message' => $this->error_message,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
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

    private function formatBytes(int $bytes, int $precision = 2): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $bytes = max($bytes, 0);
        $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = min($pow, count($units) - 1);
        $bytes /= (1 << (10 * $pow));

        return round($bytes, $precision) . ' ' . $units[$pow];
    }
}
