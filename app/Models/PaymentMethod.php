<?php

namespace App\Models;

use App\Models\Contracts\JsonResourceful;
use App\Traits\HasJsonResourcefulData;
use App\Traits\Multitenantable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Facades\Auth;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

class PaymentMethod extends BaseModel implements JsonResourceful
{
    use HasFactory, HasJsonResourcefulData, BelongsToTenant, Multitenantable;

    protected $table = 'payment_methods';

    const JSON_API_TYPE = 'payment-methods';

    protected $fillable = [
        'tenant_id',
        'name',
        'status',
        'drawer_impact_type',
        'is_system_default',
    ];

    protected $casts = [
        'status' => 'boolean',
        'is_system_default' => 'boolean',
    ];

    public const IMPACT_CASH = 'cash';
    public const IMPACT_NON_CASH = 'non_cash';
    public const IMPACT_NONE = 'none';

    private const CASH_METHOD_NAMES = [
        'cash',
        'efectivo',
        'contant',
        'bargeld',
        'gotówka',
        'gotowka',
        'наличные',
    ];

    public function isCashMethod(): bool
    {
        if (! empty($this->drawer_impact_type)) {
            return $this->drawer_impact_type === self::IMPACT_CASH;
        }

        return in_array(mb_strtolower(trim((string) $this->name)), self::CASH_METHOD_NAMES, true);
    }

    public static function rules(): array
    {
        return [
            'name' => 'required|string|max:255|unique:payment_methods,name,NULL,id,tenant_id,' . Auth::user()->tenant_id,
            'status' => 'sometimes|boolean',
            'drawer_impact_type' => 'sometimes|string|in:cash,non_cash,none',
        ];
    }

    public function prepareLinks(): array
    {
        return [
            // 'self' => route('products.show', $this->id),
        ];
    }

    public function prepareAttributes(): array
    {
        return [
            'name' => $this->name,
            'status' => $this->status,
            'drawer_impact_type' => $this->drawer_impact_type ?? ($this->isCashMethod() ? self::IMPACT_CASH : self::IMPACT_NON_CASH),
            'is_system_default' => (bool) ($this->is_system_default ?? false),
        ];
    }

    public function sales()
    {
        return $this->hasMany(Sale::class, 'payment_type', 'id');
    }

    public function purchases()
    {
        return $this->hasMany(Purchase::class, 'payment_type', 'id');
    }

    public function salesReturn()
    {
        return $this->hasMany(SaleReturn::class, 'payment_type', 'id');
    }

    public function purchasesReturn()
    {
        return $this->hasMany(PurchaseReturn::class, 'payment_type', 'id');
    }

    public function salesPayments()
    {
        return $this->hasMany(SalesPayment::class, 'payment_type', 'id');
    }
}
