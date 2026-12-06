<?php

namespace App\Models;

use App\Traits\Multitenantable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

class ImportJob extends BaseModel
{
    use HasFactory, BelongsToTenant, Multitenantable;

    public const STATUS_PENDING = 'pending';
    public const STATUS_PREVIEWED = 'previewed';
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_COMPLETED_WITH_ERRORS = 'completed_with_errors';
    public const STATUS_FAILED = 'failed';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_ROLLED_BACK = 'rolled_back';

    protected $table = 'import_jobs';

    protected $fillable = [
        'tenant_id',
        'store_id',
        'user_id',
        'module',
        'mode',
        'duplicate_strategy',
        'file_path',
        'file_name',
        'file_hash',
        'idempotency_key',
        'disk',
        'status',
        'mapping_json',
        'options_json',
        'total_rows',
        'processed_rows',
        'successful_rows',
        'failed_rows',
        'current_chunk',
        'total_chunks',
        'error_summary',
        'started_at',
        'completed_at',
        'rolled_back_at',
        'rolled_back_by',
    ];

    protected $casts = [
        'store_id' => 'integer',
        'user_id' => 'integer',
        'mapping_json' => 'array',
        'options_json' => 'array',
        'total_rows' => 'integer',
        'processed_rows' => 'integer',
        'successful_rows' => 'integer',
        'failed_rows' => 'integer',
        'current_chunk' => 'integer',
        'total_chunks' => 'integer',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
        'rolled_back_at' => 'datetime',
        'rolled_back_by' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class, 'store_id');
    }

    public function errors(): HasMany
    {
        return $this->hasMany(ImportJobError::class, 'import_job_id');
    }

    public function records(): HasMany
    {
        return $this->hasMany(ImportJobRecord::class, 'import_job_id');
    }
}
