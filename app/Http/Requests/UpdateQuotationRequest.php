<?php

namespace App\Http\Requests;

use App\Models\Quotation;
use Illuminate\Foundation\Http\FormRequest;

class UpdateQuotationRequest extends FormRequest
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
            Quotation::$rules,
            ['customer_id' => 'customers', 'warehouse_id' => 'warehouses'],
            []
        );

        $rules['tax_rate'] = 'nullable|numeric|min:0|max:100';
        $rules['discount'] = 'nullable|numeric|min:0';
        $rules['shipping'] = 'nullable|numeric|min:0';
        $rules['quotation_items'] = 'required|array|min:1';
        $rules['quotation_items.*.quotation_item_id'] = 'nullable|integer';
        $rules['quotation_items.*.product_id'] = ['required', 'integer', new \App\Rules\TenantExists('products')];
        $rules['quotation_items.*.quantity'] = 'required|numeric|gt:0';
        $rules['quotation_items.*.product_price'] = 'nullable|numeric|min:0';
        $rules['quotation_items.*.discount_value'] = 'nullable|numeric|min:0';
        $rules['quotation_items.*.tax_value'] = 'nullable|numeric|min:0|max:100';
        $rules['quotation_items.*.discount_type'] = 'nullable|integer|in:1,2';
        $rules['quotation_items.*.tax_type'] = 'nullable|integer|in:1,2';
        $rules['quotation_items.*.sale_unit'] = ['nullable', 'integer', new \App\Rules\TenantExists('units')];

        return $rules;
    }
}
