<?php

namespace App\Models;

use App\Traits\Multitenantable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

class ReportTemplate extends BaseModel
{
    use HasFactory, BelongsToTenant, Multitenantable;

    public const VISIBILITY_PRIVATE = 'private';
    public const VISIBILITY_STORE_SHARED = 'store_shared';

    protected $table = 'report_templates';

    protected $fillable = [
        'tenant_id',
        'store_id',
        'user_id',
        'name',
        'module',
        'config_json',
        'visibility',
    ];

    protected $casts = [
        'store_id' => 'integer',
        'user_id' => 'integer',
        'config_json' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class, 'store_id');
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(ReportSchedule::class, 'report_template_id');
    }
}
