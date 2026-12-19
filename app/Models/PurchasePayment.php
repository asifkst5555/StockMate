<?php

namespace App\Models;

use App\Traits\Multitenantable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

class PurchasePayment extends BaseModel
{
    use HasFactory, BelongsToTenant, Multitenantable;

    protected $table = 'purchase_payments';

    public const ENTRY_PAYMENT = 'payment';
    public const ENTRY_REFUND = 'refund';
    public const ENTRY_REVERSAL = 'reversal';

    public const STATUS_POSTED = 'posted';
    public const STATUS_REVERSED = 'reversed';

    protected $fillable = [
        'tenant_id',
        'supplier_id',
        'purchase_return_id',
        'entry_type',
        'reverses_payment_id',
        'status',
        'payment_date',
        'payment_type',
        'amount',
        'reference',
        'notes',
        'created_by',
    ];

    protected $casts = [
        'amount' => 'double',
        'payment_date' => 'date:Y-m-d',
    ];

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id', 'id');
    }

    public function purchaseReturn(): BelongsTo
    {
        return $this->belongsTo(PurchaseReturn::class, 'purchase_return_id', 'id');
    }

    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class, 'payment_type', 'id');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(PurchasePaymentAllocation::class, 'payment_id', 'id');
    }

    public function reversedPayment(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reverses_payment_id', 'id');
    }

    public function reversalEntry(): HasOne
    {
        return $this->hasOne(self::class, 'reverses_payment_id', 'id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by', 'id');
    }
}
