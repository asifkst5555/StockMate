<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StoreFormFieldSetting extends BaseModel
{
    use HasFactory;

    protected $table = 'store_form_field_settings';

    protected $fillable = [
        'store_id',
        'tenant_id',
        'form_key',
        'field_key',
        'is_visible',
        'is_required',
        'custom_label',
        'help_text',
        'default_value',
    ];

    protected $casts = [
        'is_visible' => 'boolean',
        'is_required' => 'boolean',
    ];

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class, 'store_id');
    }
}
