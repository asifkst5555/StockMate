<?php

namespace App\Models;

use App\Traits\Multitenantable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

class PosRegisterTerminal extends Model
{
    use HasFactory, BelongsToTenant, Multitenantable;

    protected $table = 'pos_register_terminals';

    protected $fillable = [
        'tenant_id',
        'name',
        'code',
        'warehouse_id',
        'is_active',
        'is_default',
    ];

    protected $casts = [
        'warehouse_id' => 'integer',
        'is_active' => 'boolean',
        'is_default' => 'boolean',
    ];

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_id');
    }

    public function shifts(): HasMany
    {
        return $this->hasMany(PosRegisterShift::class, 'terminal_id');
    }

    public function device(): HasOne
    {
        return $this->hasOne(CashDrawerDevice::class, 'terminal_id');
    }
}
