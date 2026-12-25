<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CashCountItem extends Model
{
    use HasFactory;

    protected $table = 'cash_count_items';

    protected $fillable = [
        'cash_count_id',
        'denomination_id',
        'denomination_value',
        'value_minor',
        'denomination_type',
        'label',
        'quantity',
        'subtotal',
        'subtotal_minor',
    ];

    protected $casts = [
        'denomination_value' => 'float',
        'value_minor' => 'integer',
        'quantity' => 'integer',
        'subtotal' => 'float',
        'subtotal_minor' => 'integer',
    ];

    public function cashCount(): BelongsTo
    {
        return $this->belongsTo(CashCount::class, 'cash_count_id');
    }

    public function denomination(): BelongsTo
    {
        return $this->belongsTo(CurrencyDenomination::class, 'denomination_id');
    }
}
