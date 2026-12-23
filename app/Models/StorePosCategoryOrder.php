<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Stores per-store custom POS category sort order.
 */
class StorePosCategoryOrder extends Model
{
    use HasFactory;

    protected $table = 'store_pos_category_orders';

    protected $fillable = [
        'tenant_id',
        'store_id',
        'category_id',
        'sort_order',
    ];

    protected $casts = [
        'store_id' => 'integer',
        'category_id' => 'integer',
        'sort_order' => 'integer',
    ];

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class, 'store_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'category_id');
    }
}
