<?php

namespace App\Models;

use App\Traits\Multitenantable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

class CashDrawerEvent extends Model
{
    use HasFactory, BelongsToTenant, Multitenantable;

    protected $table = 'cash_drawer_events';

    public const TRIGGER_SALE_CHECKOUT = 'sale_checkout';
    public const TRIGGER_REFUND = 'refund';
    public const TRIGGER_CASH_IN = 'cash_in';
    public const TRIGGER_CASH_OUT = 'cash_out';
    public const TRIGGER_SHIFT_OPEN = 'shift_open';
    public const TRIGGER_SHIFT_CLOSE = 'shift_close';
    public const TRIGGER_MANUAL_OPEN = 'manual_open';
    public const TRIGGER_DEVICE_TEST = 'device_test';

    public const EXECUTION_HARDWARE_ESCPOS = 'hardware_escpos';
    public const EXECUTION_MANUAL = 'manual';

    public const STATUS_HARDWARE_CONFIRMED = 'hardware_confirmed';
    public const STATUS_HARDWARE_FAILED = 'hardware_failed';
    public const STATUS_MANUAL_RECORDED = 'manual_recorded';
    public const STATUS_LOGGED = 'logged';

    protected $fillable = [
        'tenant_id',
        'shift_id',
        'terminal_id',
        'device_id',
        'actor_user_id',
        'trigger_type',
        'execution_mode',
        'status',
        'reference_type',
        'reference_id',
        'reason',
        'error_message',
        'idempotency_key',
        'payload_hash',
        'occurred_at',
    ];

    protected $casts = [
        'occurred_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(function () {
            throw new LogicException('CashDrawerEvent records are append-only audit logs and cannot be modified.');
        });

        static::deleting(function () {
            throw new LogicException('CashDrawerEvent records are append-only audit logs and cannot be deleted.');
        });
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(PosRegisterShift::class, 'shift_id');
    }

    public function terminal(): BelongsTo
    {
        return $this->belongsTo(PosRegisterTerminal::class, 'terminal_id');
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(CashDrawerDevice::class, 'device_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
