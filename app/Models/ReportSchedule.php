<?php

namespace App\Models;

use App\Traits\Multitenantable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

class ReportSchedule extends BaseModel
{
    use HasFactory, BelongsToTenant, Multitenantable;

    protected $table = 'report_schedules';

    protected $fillable = [
        'tenant_id',
        'store_id',
        'user_id',
        'report_template_id',
        'frequency',
        'run_at',
        'day_of_week',
        'day_of_month',
        'format',
        'recipients_json',
        'is_active',
        'last_run_at',
        'next_run_at',
        'last_run_window',
    ];

    protected $casts = [
        'store_id' => 'integer',
        'user_id' => 'integer',
        'report_template_id' => 'integer',
        'day_of_week' => 'integer',
        'day_of_month' => 'integer',
        'recipients_json' => 'array',
        'is_active' => 'boolean',
        'last_run_at' => 'datetime',
        'next_run_at' => 'datetime',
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
