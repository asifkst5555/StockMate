<?php

namespace App\Models;

use App\Traits\Multitenantable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

class CashDrawerDevice extends Model
{
    use HasFactory, BelongsToTenant, Multitenantable;

    protected $table = 'cash_drawer_devices';

    public const MODE_MANUAL = 'manual';
    public const MODE_PHYSICAL = 'physical';
    public const MODE_HYBRID = 'hybrid';

    public const CONNECTION_NONE = 'none';
    public const CONNECTION_RECEIPT_PRINTER = 'receipt_printer';
    public const CONNECTION_USB = 'usb';
    public const CONNECTION_LAN = 'lan';

    public const TRANSPORT_NONE = 'none';
    public const TRANSPORT_LOCAL_BRIDGE = 'local_bridge';
    public const TRANSPORT_NETWORK_TCP = 'network_tcp';
    public const TRANSPORT_WEB_SERIAL = 'web_serial';
    public const TRANSPORT_WEB_USB = 'web_usb';

    protected $fillable = [
        'tenant_id',
        'terminal_id',
        'name',
        'drawer_mode',
        'connection_type',
        'transport',
        'host',
        'port',
        'printer_identifier',
        'paper_width',
        'drawer_kick_pin',
        'pulse_on_ms',
        'pulse_off_ms',
        'escpos_hex_override',
        'auto_open_on_cash_sale',
        'auto_open_on_refund',
        'auto_open_on_cash_in_out',
        'last_health_status',
        'last_health_checked_at',
        'last_error',
    ];

    protected $casts = [
        'port' => 'integer',
        'drawer_kick_pin' => 'integer',
        'pulse_on_ms' => 'integer',
        'pulse_off_ms' => 'integer',
        'auto_open_on_cash_sale' => 'boolean',
        'auto_open_on_refund' => 'boolean',
        'auto_open_on_cash_in_out' => 'boolean',
        'last_health_checked_at' => 'datetime',
    ];

    public function terminal(): BelongsTo
    {
        return $this->belongsTo(PosRegisterTerminal::class, 'terminal_id');
    }

    public function toSafePublicArray(): array
    {
        return [
            'id' => $this->id,
            'terminal_id' => $this->terminal_id,
            'name' => $this->name,
            'drawer_mode' => $this->drawer_mode,
            'connection_type' => $this->connection_type,
            'transport' => $this->transport,
            'paper_width' => $this->paper_width,
            'drawer_kick_pin' => $this->drawer_kick_pin,
            'auto_open_on_cash_sale' => $this->auto_open_on_cash_sale,
            'auto_open_on_refund' => $this->auto_open_on_refund,
            'auto_open_on_cash_in_out' => $this->auto_open_on_cash_in_out,
            'last_health_status' => $this->last_health_status,
            'last_health_checked_at' => $this->last_health_checked_at?->toIso8601String(),
        ];
    }
}
