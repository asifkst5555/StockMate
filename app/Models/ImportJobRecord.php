<?php

namespace App\Models;

use App\Traits\Multitenantable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

class ImportJobRecord extends BaseModel
{
    use HasFactory, BelongsToTenant, Multitenantable;

    public const ACTION_CREATED = 'created';
    public const ACTION_UPDATED = 'updated';

    protected $table = 'import_job_records';

    protected $fillable = [
        'import_job_id',
        'tenant_id',
        'store_id',
        'entity_type',
        'entity_id',
        'action',
        'before_snapshot_json',
        'after_snapshot_json',
        'before_hash',
        'after_hash',
        'is_rolled_back',
        'rolled_back_at',
        'reversal_reference',
    ];

    protected $casts = [
        'import_job_id' => 'integer',
        'store_id' => 'integer',
        'entity_id' => 'integer',
        'before_snapshot_json' => 'array',
        'after_snapshot_json' => 'array',
        'is_rolled_back' => 'boolean',
        'rolled_back_at' => 'datetime',
    ];

    public function importJob(): BelongsTo
    {
        return $this->belongsTo(ImportJob::class, 'import_job_id');
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class, 'store_id');
    }
}
