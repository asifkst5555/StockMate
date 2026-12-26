<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CurrencyDenomination extends Model
{
    use HasFactory;

    protected $table = 'currency_denominations';

    public const TYPE_NOTE = 'note';
    public const TYPE_COIN = 'coin';

    protected $fillable = [
        'tenant_id',
        'currency_id',
        'value',
        'value_minor',
        'label',
        'type',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'value' => 'float',
        'value_minor' => 'integer',
        'sort_order' => 'integer',
        'is_active' => 'boolean',
    ];

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'currency_id');
    }

    public function scopeForCurrencyAndTenant(Builder $query, int $currencyId, ?string $tenantId): Builder
    {
        return $query
            ->where('currency_id', $currencyId)
            ->where(function (Builder $q) use ($tenantId) {
                if ($tenantId !== null && $tenantId !== '') {
                    $q->where('tenant_id', $tenantId)->orWhereNull('tenant_id');
                } else {
                    $q->whereNull('tenant_id');
                }
            });
    }
}
