<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Stores per-store, per-category custom POS product sort order.
 */
class StorePosProductOrder extends Model
{
    use HasFactory;

    protected $table = 'store_pos_product_orders';

    protected $fillable = [
        'tenant_id',
        'store_id',
        'category_id',
        'product_id',
        'sort_order',
    ];

    protected $casts = [
        'store_id' => 'integer',
        'category_id' => 'integer',
        'product_id' => 'integer',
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

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }
}
