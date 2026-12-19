<?php

namespace App\Models;

use App\Traits\Multitenantable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

class PurchasePaymentAllocation extends BaseModel
{
    use HasFactory, BelongsToTenant, Multitenantable;

    protected $table = 'purchase_payment_allocations';

    public const TYPE_PAYMENT = 'payment';
    public const TYPE_OPENING_ADVANCE = 'opening_advance';
    public const TYPE_RETURN_CREDIT = 'return_credit';
    public const TYPE_REVERSAL = 'reversal';

    public const TARGET_PURCHASE = 'purchase';
    public const TARGET_OPENING_PAYABLE = 'opening_payable';

    public const STATUS_POSTED = 'posted';
    public const STATUS_REVERSED = 'reversed';

    protected $fillable = [
        'tenant_id',
        'supplier_id',
        'allocation_type',
        'target_type',
        'purchase_id',
        'payment_id',
        'purchase_return_id',
        'reverses_allocation_id',
        'status',
        'amount',
        'notes',
        'created_by',
    ];

    protected $casts = [
        'amount' => 'double',
    ];

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id', 'id');
    }

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class, 'purchase_id', 'id');
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(PurchasePayment::class, 'payment_id', 'id');
    }

    public function purchaseReturn(): BelongsTo
    {
        return $this->belongsTo(PurchaseReturn::class, 'purchase_return_id', 'id');
    }

    public function reversedAllocation(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reverses_allocation_id', 'id');
    }

    public function reversalEntry(): HasOne
    {
        return $this->hasOne(self::class, 'reverses_allocation_id', 'id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by', 'id');
    }
}
