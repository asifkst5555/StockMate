<?php

namespace App\Http\Requests;

use App\Models\Hold;
use Illuminate\Foundation\Http\FormRequest;

class CreateHoldRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        $rules = \App\Rules\TenantExists::scopeRules(
            Hold::$rules,
            ['customer_id' => 'customers', 'warehouse_id' => 'warehouses'],
            []
        );

        $rules['warehouse_id'] = ['required', 'integer', new \App\Rules\TenantPosEnabledWarehouse()];
        $rules['tax_rate'] = 'nullable|numeric|min:0|max:100';
        $rules['discount'] = 'nullable|numeric|min:0';
        $rules['shipping'] = 'nullable|numeric|min:0';
        $rules['hold_items'] = 'required|array|min:1';
        $rules['hold_items.*.product_id'] = ['required', 'integer', new \App\Rules\TenantExists('products')];
        $rules['hold_items.*.quantity'] = 'required|numeric|gt:0';
        $rules['hold_items.*.product_price'] = 'nullable|numeric|min:0';
        $rules['hold_items.*.discount_value'] = 'nullable|numeric|min:0';
        $rules['hold_items.*.tax_value'] = 'nullable|numeric|min:0|max:100';
        $rules['hold_items.*.discount_type'] = 'nullable|integer|in:1,2';
        $rules['hold_items.*.tax_type'] = 'nullable|integer|in:1,2';
        $rules['hold_items.*.sale_unit'] = ['nullable', 'integer', new \App\Rules\TenantExists('units')];
        $rules['hold_items.*.warehouse_id'] = [
            'bail',
            'nullable',
            'integer',
            new \App\Rules\TenantExists('warehouses'),
            function (string $attribute, mixed $value, \Closure $fail): void {
                if ($value === null || $value === '') {
                    return;
                }
                if ((int) $value !== (int) $this->input('warehouse_id')) {
                    $fail("The {$attribute} must match the hold warehouse_id.");
                }
            },
        ];

        return $rules;
    }
}
