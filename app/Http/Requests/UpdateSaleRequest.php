<?php

namespace App\Http\Requests;

use App\Models\Sale;
use Illuminate\Foundation\Http\FormRequest;

class UpdateSaleRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return (bool) ($this->user() ?? \Illuminate\Support\Facades\Auth::user());
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        $rules = \App\Rules\TenantExists::scopeRules(
            Sale::$rules,
            ['customer_id' => 'customers', 'warehouse_id' => 'warehouses'],
            []
        );

        $routeParam = $this->route('sale') ?? $this->route('id');
        $saleId = $routeParam instanceof Sale
            ? $routeParam->getKey()
            : (is_scalar($routeParam) && is_numeric((string) $routeParam) ? (int) $routeParam : null);
        $existingSale = ($saleId && $saleId > 0)
            ? Sale::withoutGlobalScope('tenant')->whereKey($saleId)->first(['id', 'warehouse_id'])
            : null;
        $expectedWarehouseId = $existingSale ? (int) $existingSale->warehouse_id : (int) $this->input('warehouse_id');

        if (
            $existingSale
            && $this->filled('warehouse_id')
            && (int) $this->input('warehouse_id') !== (int) $existingSale->warehouse_id
            && ($this->boolean('is_pos') || $this->filled('hold_ref_no') || $this->has('payment_details'))
        ) {
            $rules['warehouse_id'] = ['required', 'integer', new \App\Rules\TenantPosEnabledWarehouse()];
        }

        $rules['tax_rate'] = 'nullable|numeric|min:0|max:100';
        $rules['discount'] = 'nullable|numeric|min:0';
        $rules['shipping'] = 'nullable|numeric|min:0';
        $rules['reason'] = 'nullable|string|max:500';
        $rules['sale_items'] = 'required|array|min:1';
        $rules['sale_items.*.sale_item_id'] = 'nullable|integer';
        $rules['sale_items.*.product_id'] = ['required', 'integer', new \App\Rules\TenantExists('products')];
        $rules['sale_items.*.quantity'] = 'required|numeric|gt:0';
        $rules['sale_items.*.sale_unit'] = 'nullable|integer';
        $rules['sale_items.*.warehouse_id'] = [
            'bail',
            'nullable',
            'integer',
            new \App\Rules\TenantExists('warehouses'),
            function (string $attribute, mixed $value, \Closure $fail) use ($expectedWarehouseId): void {
                if ($value === null || $value === '') {
                    return;
                }
                if ((int) $value !== $expectedWarehouseId) {
                    $fail("The {$attribute} must match the sale warehouse_id.");
                }
            },
        ];

        return $rules;
    }
}
