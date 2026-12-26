<?php

namespace App\Models;

use App\Traits\Multitenantable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

class CashDrawerMovement extends Model
{
    use HasFactory, BelongsToTenant, Multitenantable;

    protected $table = 'cash_drawer_movements';

    public const TYPE_OPENING_FLOAT = 'opening_float';
    public const TYPE_SALE_CASH = 'sale_cash';
    public const TYPE_REFUND_CASH = 'refund_cash';
    public const TYPE_CASH_IN = 'cash_in';
    public const TYPE_CASH_OUT = 'cash_out';
    public const TYPE_PAYMENT_REVERSAL = 'payment_reversal';
    public const TYPE_RECONCILIATION_ADJUSTMENT = 'reconciliation_adjustment';

    public const DIRECTION_IN = 'in';
    public const DIRECTION_OUT = 'out';

    protected $fillable = [
        'tenant_id',
        'shift_id',
        'actor_user_id',
        'movement_type',
        'direction',
        'amount',
        'amount_minor',
        'tendered_amount',
        'change_amount',
        'reference_type',
        'reference_id',
        'reason_code',
        'reason',
        'idempotency_key',
        'payload_hash',
        'cash_count_id',
        'occurred_at',
    ];

    protected $casts = [
        'amount' => 'float',
        'amount_minor' => 'integer',
        'tendered_amount' => 'float',
        'change_amount' => 'float',
        'occurred_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        // Append-only financial ledger: prevent retroactive modification or deletion
        static::updating(function () {
            throw new LogicException('CashDrawerMovement entries are append-only and cannot be modified.');
        });

        static::deleting(function () {
            throw new LogicException('CashDrawerMovement entries are append-only and cannot be deleted.');
        });
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(PosRegisterShift::class, 'shift_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }

    public function cashCount(): BelongsTo
    {
        return $this->belongsTo(CashCount::class, 'cash_count_id');
    }
}
