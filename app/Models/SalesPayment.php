<?php

namespace App\Models;

use App\Models\Contracts\JsonResourceful;
use App\Traits\HasJsonResourcefulData;
use App\Traits\HasLifecycleState;
use App\Traits\InvalidatesProfitCache;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Query\Builder;

/**
 * App\Models\SalesPayment
 *
 * @property int $id
 * @property int $sale_id
 * @property int $reference
 * @property string $payment_date
 * @property int|null $payment_type
 * @property float|null $amount
 * @property float|null $received_amount
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 *
 * @method static \Illuminate\Database\Eloquent\Builder|SalesPayment newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|SalesPayment newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|SalesPayment query()
 * @method static \Illuminate\Database\Eloquent\Builder|SalesPayment whereAmount($value)
 * @method static \Illuminate\Database\Eloquent\Builder|SalesPayment whereReceivedAmount($value)
 * @method static \Illuminate\Database\Eloquent\Builder|SalesPayment whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|SalesPayment whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|SalesPayment wherePaymentDate($value)
 * @method static \Illuminate\Database\Eloquent\Builder|SalesPayment wherePaymentType($value)
 * @method static \Illuminate\Database\Eloquent\Builder|SalesPayment whereSaleId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|SalesPayment whereReference($value)
 * @method static \Illuminate\Database\Eloquent\Builder|SalesPayment whereUpdatedAt($value)
 *
 * @property-read \App\Models\Sale $sale
 *
 * @mixin \Eloquent
 */
class SalesPayment extends BaseModel implements JsonResourceful
{
    use HasFactory, HasJsonResourcefulData, InvalidatesProfitCache, HasLifecycleState;

    protected $table = 'sales_payments';

    public const JSON_API_TYPE = 'sales_payments';

    protected $with = ['paymentMethod'];

    public const CASH = 1;

    public const CHEQUE = 2;

    public const BANK_TRANSFER = 3;

    public const OTHER = 4;

    /**
     * @var string[]
     */
    protected $fillable = [
        'sale_id',
        'reference',
        'payment_date',
        'payment_type',
        'amount',
        'received_amount',
        'entry_type',
        'reverses_payment_id',
        'lifecycle_state',
        'reversed_at',
        'reversed_by',
        'lifecycle_reason',
    ];

    /**
     * @var string[]
     */
    public static $rules = [
        'payment_date' => 'date',
        'amount' => 'required|numeric',
    ];

    public function prepareLinks(): array
    {
        return [];
    }

    public function prepareAttributes(): array
    {
        $fields = [
            'sale_id' => $this->sale_id,
            'reference' => $this->reference,
            'payment_date' => $this->payment_date,
            'payment_type' => $this->payment_type,
            'amount' => $this->amount,
            'received_amount' => $this->received_amount,
            'entry_type' => $this->entry_type ?? 'payment',
            'reverses_payment_id' => $this->reverses_payment_id ?? null,
            'lifecycle_state' => $this->lifecycle_state ?? 'posted',
            'lifecycle_reason' => $this->lifecycle_reason ?? null,
        ];

        return $fields;
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class, 'sale_id', 'id');
    }

    public function scopeUser(Builder $builder, $userId)
    {
        return $builder->whereHas('sale', function ($query) use ($userId) {
            $query->where('user_id', $userId);
        });
    }

    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class, 'payment_type', 'id');
    }
}
