<?php

namespace App\Models;

use App\Traits\Multitenantable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

class InventoryCostLayer extends Model
{
    use HasFactory, BelongsToTenant, Multitenantable;

    protected $table = 'inventory_cost_layers';

    protected $fillable = [
        'tenant_id',
        'warehouse_id',
        'product_id',
        'source_type',
        'source_id',
        'source_item_id',
        'unit_cost',
        'quantity_initial',
        'quantity_remaining',
        'received_at',
    ];

    protected $casts = [
        'warehouse_id' => 'integer',
        'product_id' => 'integer',
        'source_id' => 'integer',
        'source_item_id' => 'integer',
        'unit_cost' => 'float',
        'quantity_initial' => 'float',
        'quantity_remaining' => 'float',
        'received_at' => 'datetime',
    ];

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_id', 'id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id', 'id');
    }
}
