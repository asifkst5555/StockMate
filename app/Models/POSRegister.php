<?php

namespace App\Models;

use App\Models\Contracts\JsonResourceful;
use App\Traits\HasJsonResourcefulData;
use App\Traits\Multitenantable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

/**
 * App\Models\POSRegister
 *
 * @property int $id
 * @property float $cash_in_hand
 * @property \Illuminate\Support\Carbon|null $closed_at
 * @property float|null $cash_in_hand_while_closing
 * @property float|null $bank_transfer
 * @property float|null $cheque
 * @property float|null $other
 * @property int $user_id
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 *
 * @method static \Illuminate\Database\Eloquent\Builder|POSRegister newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|POSRegister newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|POSRegister query()
 * @method static \Illuminate\Database\Eloquent\Builder|POSRegister whereBankTransfer($value)
 * @method static \Illuminate\Database\Eloquent\Builder|POSRegister whereCashInHand($value)
 * @method static \Illuminate\Database\Eloquent\Builder|POSRegister whereCashInHandWhileClosing($value)
 * @method static \Illuminate\Database\Eloquent\Builder|POSRegister whereCheque($value)
 * @method static \Illuminate\Database\Eloquent\Builder|POSRegister whereClosedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|POSRegister whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|POSRegister whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|POSRegister whereOther($value)
 * @method static \Illuminate\Database\Eloquent\Builder|POSRegister whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|POSRegister whereUserId($value)
 *
 * @mixin \Eloquent
 */
class POSRegister extends BaseModel implements JsonResourceful
{
    use HasFactory, HasJsonResourcefulData, BelongsToTenant, Multitenantable;

    protected $table = 'pos_register';

    public $fillable = [
        'cash_in_hand',
        'closed_at',
        'cash_in_hand_while_closing',
        'cash_sales',
        'refunded_cash',
        'cash_in',
        'cash_out',
        'expected_closing_cash',
        'cash_variance',
        'bank_transfer',
        'cheque',
        'other',
        'total_sale',
        'total_return',
        'total_amount',
        'notes',
        'tenant_id',
        'user_id',
        'shift_id',
        'terminal_id',
        'active_user_lock',
    ];

    public $casts = [
        'closed_at' => 'datetime',
        'cash_in_hand_while_closing' => 'double',
        'cash_sales' => 'double',
        'refunded_cash' => 'double',
        'cash_in' => 'double',
        'cash_out' => 'double',
        'expected_closing_cash' => 'double',
        'cash_variance' => 'double',
        'bank_transfer' => 'double',
        'cheque' => 'double',
        'other' => 'double',
        'notes' => 'string',
        'total_sale' => 'double',
        'total_return' => 'double',
        'total_amount' => 'double',
    ];

    public static $rules = [
        'cash_in_hand' => 'required|numeric|min:0',
    ];

    /**
     * @return string[]
     */
    public function getIdFilterFields(): array
    {
        return [
            'id' => self::class,
        ];
    }

    public function prepareLinks(): array
    {
        return [];
    }

    public function prepareAttributes(): array
    {
        $fields = [
            'cash_in_hand_while_closing' => $this->cash_in_hand_while_closing,
            'cash_in_hand' => $this->cash_in_hand,
            'cash_sales' => $this->cash_sales,
            'refunded_cash' => $this->refunded_cash,
            'cash_in' => $this->cash_in,
            'cash_out' => $this->cash_out,
            'expected_closing_cash' => $this->expected_closing_cash,
            'cash_variance' => $this->cash_variance,
            'total_sale' => $this->total_sale,
            'total_return' => $this->total_return,
            'total_amount' => $this->total_amount,
            'shift_id' => $this->shift_id,
            'terminal_id' => $this->terminal_id,
            'bank_transfer' => $this->bank_transfer,
            'cheque' => $this->cheque,
            'other' => $this->other,
            'notes' => $this->notes,
            'closed_at' => $this->closed_at,
            'created_at' => $this->created_at,
            'user' => $this->user,
            'tenant' => $this->tenant,
            'terminal' => $this->relationLoaded('terminal') ? $this->terminal : null,
            'shift' => $this->relationLoaded('shift') ? $this->shift : null,
        ];

        return $fields;
    }

    /**
     * Get the user that owns the POSRegister
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(MultiTenant::class, 'tenant_id');
    }

    public function terminal(): BelongsTo
    {
        return $this->belongsTo(PosRegisterTerminal::class, 'terminal_id');
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(PosRegisterShift::class, 'shift_id');
    }
}
