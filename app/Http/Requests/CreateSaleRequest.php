<?php

namespace App\Http\Requests;

use App\Models\Sale;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Class CreateSaleRequest
 */
class CreateSaleRequest extends FormRequest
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

        $rules['tax_rate'] = 'nullable|numeric|min:0|max:100';
        $rules['discount'] = 'nullable|numeric|min:0';
        $rules['shipping'] = 'nullable|numeric|min:0';
        $rules['quotation_id'] = ['nullable', 'integer', new \App\Rules\TenantExists('quotations')];
        $rules['is_sale_created'] = 'nullable|boolean';
        $rules['hold_ref_no'] = 'nullable|string|max:191';
        $rules['sale_items'] = 'required|array|min:1';
        $rules['sale_items.*.product_id'] = ['required', 'integer', new \App\Rules\TenantExists('products')];
        $rules['sale_items.*.quantity'] = 'required|numeric|gt:0';
        $rules['sale_items.*.sale_unit'] = 'nullable|integer';
        $rules['sale_items.*.warehouse_id'] = [
            'bail',
            'nullable',
            'integer',
            new \App\Rules\TenantExists('warehouses'),
            function (string $attribute, mixed $value, \Closure $fail): void {
                if ($value === null || $value === '') {
                    return;
                }
                if ((int) $value !== (int) $this->input('warehouse_id')) {
                    $fail("The {$attribute} must match the sale warehouse_id.");
                }
            },
        ];

        if ($this->boolean('is_pos') || $this->filled('hold_ref_no') || $this->has('payment_details')) {
            $rules['warehouse_id'] = ['required', 'integer', new \App\Rules\TenantPosEnabledWarehouse()];
        }

        return $rules;
    }
}
