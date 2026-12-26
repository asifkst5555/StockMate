<?php

namespace App\Models;

use App\Models\Contracts\JsonResourceful;
use App\Traits\HasJsonResourcefulData;
use App\Traits\HasLifecycleState;
use App\Traits\InvalidatesProfitCache;
use App\Traits\Multitenantable;
use Eloquent;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

/**
 * App\Models\Sale
 *
 * @property int $id
 * @property \Illuminate\Support\Carbon $date
 * @property int $customer_id
 * @property int $warehouse_id
 * @property float|null $tax_rate
 * @property float|null $tax_amount
 * @property float|null $discount
 * @property float|null $shipping
 * @property float|null $grand_total
 * @property float|null $received_amount
 * @property float|null $paid_amount
 * @property int|null $payment_type
 * @property string|null $note
 * @property string|null $reference_code
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property int|null $status
 * @property int|null $payment_status
 * @property-read \App\Models\Customer $customer
 * @property-read string $sale_pdf_url
 * @property-read \Spatie\MediaLibrary\MediaCollections\Models\Collections\MediaCollection|Media[] $media
 * @property-read int|null $media_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Models\SaleItem[] $saleItems
 * @property-read int|null $sale_items_count
 * @property-read \App\Models\Warehouse $warehouse
 * @property-read \App\Models\SalesPayment $latestPayment
 *
 * @method static \Illuminate\Database\Eloquent\Builder|Sale newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|Sale newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|Sale query()
 * @method static \Illuminate\Database\Eloquent\Builder|Sale whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Sale whereCustomerId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Sale whereDate($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Sale whereDiscount($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Sale whereGrandTotal($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Sale whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Sale whereNote($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Sale wherePaidAmount($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Sale wherePaymentStatus($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Sale wherePaymentType($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Sale whereReceivedAmount($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Sale whereReferenceCode($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Sale whereShipping($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Sale whereStatus($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Sale whereTaxAmount($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Sale whereTaxRate($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Sale whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Sale whereWarehouseId($value)
 *
 * @property int $is_return
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Models\SalesPayment[] $payments
 * @property-read int|null $payments_count
 *
 * @method static \Illuminate\Database\Eloquent\Builder|Sale whereIsReturn($value)
 *
 * @mixin Eloquent
 */
class Sale extends BaseModel implements HasMedia, JsonResourceful
{
    use HasFactory, InteractsWithMedia, HasJsonResourcefulData, BelongsToTenant, Multitenantable, InvalidatesProfitCache, HasLifecycleState;

    protected $table = 'sales';

    public const JSON_API_TYPE = 'sales';

    public const SALE_PDF = 'sale_pdf';

    public const SALE_BARCODE_PATH = 'sale_barcode_path';

    public const CODE128 = 1;

    public const CODE39 = 2;

    public const EAN8 = 3;

    public const UPC = 4;

    public const EAN13 = 5;

    protected $fillable = [
        'date',
        'customer_id',
        'warehouse_id',
        'tax_rate',
        'tax_amount',
        'discount',
        'discount_type',
        'discount_value',
        'shipping',
        'grand_total',
        'received_amount',
        'paid_amount',
        'payment_type',
        'note',
        'status',
        'payment_status',
        'reference_code',
        'barcode_symbol',
        'is_return',
        'user_id',
        'tenant_id',
    ];

    public static $rules = [
        'date' => 'date|required',
        'customer_id' => 'required|exists:customers,id',
        'warehouse_id' => 'required|exists:warehouses,id',
        'tax_rate' => 'nullable|numeric',
        'tax_amount' => 'nullable|numeric',
        'discount' => 'nullable|numeric',
        'discount_type' => 'nullable|integer|in:1,2',
        'discount_value' => 'nullable|numeric',
        'shipping' => 'nullable|numeric',
        'grand_total' => 'nullable|numeric',
        'received_amount' => 'numeric|nullable',
        'paid_amount' => 'numeric|nullable',
        'payment_type' => 'numeric|integer|nullable',
        'notes' => 'nullable',
        'status' => 'integer|required',
        'payment_status' => 'integer|required',
        'reference_code' => 'nullable',
    ];

    public $casts = [
        'date' => 'date',
        'tax_rate' => 'double',
        'tax_amount' => 'double',
        'discount' => 'double',
        'shipping' => 'double',
        'grand_total' => 'double',
        'received_amount' => 'double',
        'paid_amount' => 'double',
        'payment_status' => 'integer',
        'status' => 'integer',
        'payment_type' => 'integer',
    ];

    //tax type  const
    const EXCLUSIVE = 1;

    const INCLUSIVE = 2;

    // discount type const
    const PERCENTAGE = 1;

    const FIXED = 2;

    // payment type
    const CASH = 1;

    const CHEQUE = 2;

    const BANK_TRANSFER = 3;

    const OTHER = 4;

    // Order status
    const COMPLETED = 1;

    const PENDING = 2;

    const ORDERED = 3;

    // payment status
    const PAID = 1;

    const UNPAID = 2;

    const PARTIAL_PAID = 3;

    public function prepareLinks(): array
    {
        return [
            'self' => route('sales.show', $this->id),
        ];
    }

    public function getSalePdfUrlAttribute(): string
    {
        /** @var Media $media */
        $media = $this->getMedia(self::SALE_PDF)->first();
        if (! empty($media)) {
            return $media->getFullUrl();
        }

        return '';
    }

    public function prepareAttributes(): array
    {
        $firstName = $this->user->first_name ?? '';
        $lastName = $this->user->last_name ?? 'N/A';
        $cashierName = trim(($this->user->first_name ?? '') . ' ' . ($this->user->last_name ?? ''));

        $cashAppliedMinor = 0;
        $cashTenderedMinor = 0;
        $changeReturnedMinor = 0;
        $nonCashAppliedMinor = 0;
        $methodNames = [];
        $shiftId = null;
        $shiftRef = null;
        $registerName = null;

        if ($this->relationLoaded('payments')) {
            foreach ($this->payments as $payment) {
                $isReversed = ($payment->lifecycle_state ?? 'posted') === 'reversed'
                    || ($payment->entry_type ?? 'payment') === 'reversal';
                $appliedMinor = \App\Services\CashDrawer\DenominationService::toMinor($payment->amount ?? 0);
                $tenderedMinor = \App\Services\CashDrawer\DenominationService::toMinor(
                    $payment->tendered_amount ?? $payment->received_amount ?? $payment->amount ?? 0
                );
                $changeMinor = \App\Services\CashDrawer\DenominationService::toMinor($payment->change_amount ?? 0);

                $isCash = $payment->relationLoaded('paymentMethod') && $payment->paymentMethod
                    ? $payment->paymentMethod->isCashMethod()
                    : ((int) $payment->payment_type === self::CASH);

                if (! $isReversed) {
                    if ($isCash) {
                        $cashAppliedMinor += $appliedMinor;
                        $cashTenderedMinor += $tenderedMinor;
                        $changeReturnedMinor += $changeMinor;
                    } else {
                        $nonCashAppliedMinor += $appliedMinor;
                    }
                    if ($payment->relationLoaded('paymentMethod') && $payment->paymentMethod?->name) {
                        $methodNames[] = $payment->paymentMethod->name;
                    }
                }

                if ($shiftId === null && ! empty($payment->shift_id)) {
                    $shiftId = (int) $payment->shift_id;
                    if ($payment->relationLoaded('shift') && $payment->shift) {
                        $shiftRef = $payment->shift->reference_code ?? ('SH-' . $payment->shift->id);
                        if ($payment->shift->relationLoaded('terminal') && $payment->shift->terminal) {
                            $registerName = $payment->shift->terminal->name;
                        }
                    }
                }
            }
        }

        $refundAmountMinor = 0;
        if ($this->relationLoaded('saleReturns')) {
            foreach ($this->saleReturns as $ret) {
                if (in_array((string) ($ret->lifecycle_state ?? 'posted'), ['voided', 'reversed'], true)) {
                    continue;
                }
                $paid = (float) ($ret->paid_amount ?? 0);
                if ($paid <= 0 && (int) ($ret->payment_status ?? 0) === SaleReturn::PAID) {
                    $paid = (float) ($ret->grand_total ?? 0);
                }
                $refundAmountMinor += \App\Services\CashDrawer\DenominationService::toMinor($paid);
            }
        }

        $appliedTotalMinor = $cashAppliedMinor + $nonCashAppliedMinor;
        $paidAmountOut = $this->relationLoaded('payments') && $this->payments->isNotEmpty()
            ? \App\Services\CashDrawer\DenominationService::fromMinor(
                \App\Services\CashDrawer\DenominationService::toMinor($this->payments->sum('amount'))
            )
            : (float) $this->paid_amount;

        $fields = [
            'date' => $this->date,
            'is_return' => $this->is_return,
            'customer_id' => $this->customer_id,
            'customer_name' => $this->customer?->name ?? '',
            'user_id' => $this->user_id,
            'user_name' => $firstName . ' ' . $lastName,
            'cashier_name' => $cashierName !== '' ? $cashierName : ($firstName . ' ' . $lastName),
            'warehouse_id' => $this->warehouse_id,
            'warehouse_name' => $this->warehouse?->name ?? '',
            'tax_rate' => $this->tax_rate,
            'tax_amount' => $this->tax_amount,
            'discount' => $this->discount,
            'discount_value' => $this->discount_value,
            'discount_type' => $this->discount_type ?? 1,
            'shipping' => $this->shipping,
            'grand_total' => $this->grand_total,
            'received_amount' => $this->received_amount,
            'paid_amount' => $this->paid_amount,
            'applied_amount' => $paidAmountOut,
            'cash_applied' => \App\Services\CashDrawer\DenominationService::fromMinor($cashAppliedMinor),
            'cash_tendered' => \App\Services\CashDrawer\DenominationService::fromMinor($cashTenderedMinor),
            'change_returned' => \App\Services\CashDrawer\DenominationService::fromMinor($changeReturnedMinor),
            'non_cash_amount' => \App\Services\CashDrawer\DenominationService::fromMinor($nonCashAppliedMinor),
            'refund_amount' => \App\Services\CashDrawer\DenominationService::fromMinor($refundAmountMinor),
            'due_amount' => $this->dueAmount($this->id),
            'payment_type' => $this->payment_type,
            'payment_method_name' => ! empty($methodNames) ? implode(', ', array_values(array_unique($methodNames))) : null,
            'shift_id' => $shiftId,
            'shift_reference' => $shiftRef,
            'register_name' => $registerName,
            'note' => $this->note,
            'status' => $this->status,
            'payment_status' => $this->payment_status,
            'lifecycle_state' => $this->lifecycle_state ?? 'posted',
            'voided_at' => $this->voided_at ?? null,
            'reversed_at' => $this->reversed_at ?? null,
            'lifecycle_reason' => $this->lifecycle_reason ?? null,
            'reference_code' => $this->reference_code,
            'sale_items' => Product::canViewProductCost()
                ? $this->saleItems
                : $this->saleItems->map(function (SaleItem $item) {
                    $item->makeHidden(['product_cost']);
                    if ($item->relationLoaded('product') && $item->product) {
                        $item->product->makeHidden(['product_cost']);
                    }

                    return $item;
                }),
            'payments' => $this->payments ?? [],
            'created_at' => $this->created_at,
            'barcode_url' => Storage::url('sales/barcode-' . $this->reference_code . '.png'),
        ];

        return $fields;
    }

    public function prepareRecentSelling(): array
    {
        $fields = [
            'reference_code' => $this->reference_code,
            'customer_name' => $this->customer->name,
            'grand_total' => $this->grand_total,
            'paid_amount' => $this->paid_amount,
            'due_amount' => $this->dueAmount($this->id),
            'payment_status' => $this->payment_status,
            'status' => $this->status,
        ];

        return $fields;
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id', 'id');
    }
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_id', 'id');
    }

    public function saleItems(): HasMany
    {
        return $this->hasMany(SaleItem::class, 'sale_id', 'id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(SalesPayment::class, 'sale_id', 'id');
    }

    public function saleReturns(): HasMany
    {
        return $this->hasMany(SaleReturn::class, 'sale_id', 'id');
    }

    public function cashCounts(): HasMany
    {
        return $this->hasMany(CashCount::class, 'reference_id', 'id')
            ->where('reference_type', 'sale');
    }

    /**
     * @return int|mixed
     */
    public function dueAmount($id)
    {
        $grandTotal = ((int) $id === (int) $this->id && isset($this->grand_total))
            ? $this->grand_total
            : Sale::whereId($id)->value('grand_total');

        $paidAmount = ((int) $id === (int) $this->id && $this->relationLoaded('payments'))
            ? $this->payments->sum('amount')
            : SalesPayment::whereSaleId($id)->sum('amount');

        $dueAmount = $grandTotal - $paidAmount;

        if ($dueAmount < 0) {
            $dueAmount = 0;
        }

        return $dueAmount;
    }
}
