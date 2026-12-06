<?php

namespace App\Models;

use App\Traits\Multitenantable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductImportError extends BaseModel
{
    use HasFactory, Multitenantable;

    protected $table = 'product_import_errors';

    protected $fillable = [
        'product_import_id',
        'tenant_id',
        'row_number',
        'sku',
        'product_name',
        'errors',
        'raw_data',
    ];

    protected $casts = [
        'row_number' => 'integer',
        'errors' => 'array',
        'raw_data' => 'array',
    ];

    protected $appends = [
        'error_message',
    ];

    public function getErrorMessageAttribute(): string
    {
        if (is_array($this->errors)) {
            $messages = [];
            foreach ($this->errors as $fieldErrors) {
                if (is_array($fieldErrors)) {
                    $messages = array_merge($messages, $fieldErrors);
                } else {
                    $messages[] = (string) $fieldErrors;
                }
            }
            return implode('; ', $messages);
        }

        return (string) ($this->errors ?? 'Validation failed');
    }

    public function import(): BelongsTo
    {
        return $this->belongsTo(ProductImport::class, 'product_import_id');
    }
}
