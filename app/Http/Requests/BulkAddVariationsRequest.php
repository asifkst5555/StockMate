<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class BulkAddVariationsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'variations' => 'required|array|min:1|max:100',
            'variations.*.variation_name' => 'required|string|max:191',
            'variations.*.code' => 'required|string|max:191',
            'variations.*.product_code' => 'nullable|string|max:191',
            'variations.*.product_cost' => 'nullable|numeric|min:0',
            'variations.*.product_price' => 'required|numeric|min:0',
            'variations.*.showroom_price' => 'nullable|numeric|min:0',
            'variations.*.wholesale_price' => 'nullable|numeric|min:0',
            'variations.*.pack_size' => 'nullable|numeric|gt:0',
            'variations.*.pack_size_unit' => 'nullable|string|max:32|required_with:variations.*.pack_size',
            'variations.*.is_active' => 'nullable|boolean',
            'variations.*.image' => 'nullable|file|image|mimes:jpg,jpeg,png,webp,gif|max:2048',
        ];
    }
}
