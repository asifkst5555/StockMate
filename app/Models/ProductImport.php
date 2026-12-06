<?php

namespace App\Models;

use App\Traits\Multitenantable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProductImport extends BaseModel
{
    use HasFactory, Multitenantable;

    public const STATUS_PENDING = 'pending';
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_FAILED = 'failed';
    public const STATUS_CANCELLED = 'cancelled';

    protected $table = 'product_imports';

    protected $fillable = [
        'tenant_id',
        'user_id',
        'store_id',
        'file_path',
        'file_name',
        'disk',
        'status',
        'total_rows',
        'processed_rows',
        'successful_rows',
        'failed_rows',
        'current_chunk',
        'total_chunks',
        'error_summary',
        'started_at',
        'completed_at',
    ];

    protected $casts = [
        'total_rows' => 'integer',
        'processed_rows' => 'integer',
        'successful_rows' => 'integer',
        'failed_rows' => 'integer',
        'current_chunk' => 'integer',
        'total_chunks' => 'integer',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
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
        return $this->hasMany(ProductImportError::class, 'product_import_id');
    }

    public function getProgressPercentageAttribute(): float
    {
        if ($this->total_rows <= 0) {
            return 0.0;
        }

        return round(($this->processed_rows / $this->total_rows) * 100, 1);
    }
}
