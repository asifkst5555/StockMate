<?php

namespace App\Models;

use App\Traits\Multitenantable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

class PosRegisterShift extends Model
{
    use HasFactory, BelongsToTenant, Multitenantable;

    protected $table = 'pos_register_shifts';

    public const STATUS_OPEN = 'open';
    public const STATUS_CLOSED_PENDING_REVIEW = 'closed_pending_review';
    public const STATUS_RECONCILED = 'reconciled';
    public const STATUS_DISPUTED = 'disputed';

    protected $fillable = [
        'tenant_id',
        'legacy_pos_register_id',
        'terminal_id',
        'opened_by_user_id',
        'assigned_cashier_id',
        'closed_by_user_id',
        'approved_by_user_id',
        'currency_id',
        'status',
        'active_terminal_lock',
        'active_cashier_lock',
        'opening_float',
        'expected_cash_sales',
        'expected_cash_refunds',
        'expected_cash_in',
        'expected_cash_out',
        'expected_closing_cash',
        'counted_closing_cash',
        'cash_variance',
        'is_blind_close',
        'method_totals_snapshot',
        'opening_notes',
        'closing_notes',
        'approval_notes',
        'opened_at',
        'closed_at',
        'reconciled_at',
    ];

    protected $casts = [
        'opening_float' => 'float',
        'expected_cash_sales' => 'float',
        'expected_cash_refunds' => 'float',
        'expected_cash_in' => 'float',
        'expected_cash_out' => 'float',
        'expected_closing_cash' => 'float',
        'counted_closing_cash' => 'float',
        'cash_variance' => 'float',
        'is_blind_close' => 'boolean',
        'method_totals_snapshot' => 'array',
        'opened_at' => 'datetime',
        'closed_at' => 'datetime',
        'reconciled_at' => 'datetime',
    ];

    public function terminal(): BelongsTo
    {
        return $this->belongsTo(PosRegisterTerminal::class, 'terminal_id');
    }

    public function openedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by_user_id');
    }

    public function assignedCashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_cashier_id');
    }

    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by_user_id');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by_user_id');
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'currency_id');
    }

    public function legacyRegister(): BelongsTo
    {
        return $this->belongsTo(POSRegister::class, 'legacy_pos_register_id');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(CashDrawerMovement::class, 'shift_id');
    }

    public function cashCounts(): HasMany
    {
        return $this->hasMany(CashCount::class, 'shift_id');
    }

    public function drawerEvents(): HasMany
    {
        return $this->hasMany(CashDrawerEvent::class, 'shift_id');
    }

    public function isOpen(): bool
    {
        return $this->status === self::STATUS_OPEN && $this->closed_at === null;
    }

    public function isImmutable(): bool
    {
        return in_array($this->status, [self::STATUS_RECONCILED], true);
    }
}
