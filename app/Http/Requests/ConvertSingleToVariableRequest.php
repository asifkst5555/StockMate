<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ConvertSingleToVariableRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'existing_variation_name' => 'required|string|max:191',
            'variation_id' => 'nullable|integer',
            'new_variations' => 'nullable|array|max:100',
            'new_variations.*.variation_name' => 'required|string|max:191',
            'new_variations.*.code' => 'required|string|max:191',
            'new_variations.*.product_code' => 'nullable|string|max:191',
            'new_variations.*.product_cost' => 'nullable|numeric|min:0',
            'new_variations.*.product_price' => 'required|numeric|min:0',
            'new_variations.*.showroom_price' => 'nullable|numeric|min:0',
            'new_variations.*.wholesale_price' => 'nullable|numeric|min:0',
            'new_variations.*.pack_size' => 'nullable|numeric|gt:0',
            'new_variations.*.pack_size_unit' => 'nullable|string|max:32|required_with:new_variations.*.pack_size',
            'new_variations.*.is_active' => 'nullable|boolean',
            'new_variations.*.image' => 'nullable|file|image|mimes:jpg,jpeg,png,webp,gif,bmp|mimetypes:image/jpeg,image/png,image/webp,image/gif,image/bmp,image/x-ms-bmp|max:5120',
        ];
    }
}
