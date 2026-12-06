<?php

namespace App\Models;

use App\Traits\Multitenantable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

class ExportJob extends BaseModel
{
    use HasFactory, BelongsToTenant, Multitenantable;

    public const STATUS_PENDING = 'pending';
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_FAILED = 'failed';
    public const STATUS_EXPIRED = 'expired';

    protected $table = 'export_jobs';

    protected $fillable = [
        'tenant_id',
        'store_id',
        'user_id',
        'report_template_id',
        'module',
        'format',
        'status',
        'config_json',
        'idempotency_key',
        'file_path',
        'disk',
        'row_count',
        'expires_at',
        'error_message',
        'started_at',
        'completed_at',
    ];

    protected $casts = [
        'store_id' => 'integer',
        'user_id' => 'integer',
        'report_template_id' => 'integer',
        'config_json' => 'array',
        'row_count' => 'integer',
        'expires_at' => 'datetime',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    public function template(): BelongsTo
    {
        return $this->belongsTo(ReportTemplate::class, 'report_template_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class, 'store_id');
    }
}
