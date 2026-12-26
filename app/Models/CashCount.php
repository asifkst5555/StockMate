<?php

namespace App\Models;

use App\Traits\Multitenantable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

class CashCount extends Model
{
    use HasFactory, BelongsToTenant, Multitenantable;

    protected $table = 'cash_counts';

    public const CONTEXT_OPENING_FLOAT = 'opening_float';
    public const CONTEXT_CHECKOUT_TENDERED = 'checkout_tendered';
    public const CONTEXT_CHECKOUT_CHANGE = 'checkout_change';
    public const CONTEXT_CASH_IN = 'cash_in';
    public const CONTEXT_CASH_OUT = 'cash_out';
    public const CONTEXT_SPOT_CHECK = 'spot_check';
    public const CONTEXT_CLOSING_COUNT = 'closing_count';
    public const CONTEXT_RECONCILIATION_RECOUNT = 'reconciliation_recount';

    protected $fillable = [
        'tenant_id',
        'shift_id',
        'currency_id',
        'currency_code',
        'currency_symbol',
        'context',
        'reference_type',
        'reference_id',
        'total_amount',
        'total_minor',
        'counted_by_user_id',
        'notes',
        'counted_at',
    ];

    protected $casts = [
        'total_amount' => 'float',
        'total_minor' => 'integer',
        'counted_at' => 'datetime',
    ];

    public function shift(): BelongsTo
    {
        return $this->belongsTo(PosRegisterShift::class, 'shift_id');
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'currency_id');
    }

    public function countedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'counted_by_user_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(CashCountItem::class, 'cash_count_id');
    }
}
