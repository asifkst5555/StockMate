<?php

namespace App\Models;

use App\Traits\Multitenantable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

class ImportJobError extends BaseModel
{
    use HasFactory, BelongsToTenant, Multitenantable;

    protected $table = 'import_job_errors';

    protected $fillable = [
        'import_job_id',
        'tenant_id',
        'row_number',
        'error_message',
        'raw_data_json',
    ];

    protected $casts = [
        'import_job_id' => 'integer',
        'row_number' => 'integer',
        'raw_data_json' => 'array',
    ];

    public function importJob(): BelongsTo
    {
        return $this->belongsTo(ImportJob::class, 'import_job_id');
    }
}
