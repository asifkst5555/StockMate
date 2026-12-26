<?php

namespace App\Http\Requests;

use App\Models\CouponCode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCouponCodeRequest extends FormRequest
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
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = \App\Rules\TenantExists::scopeRules(
            CouponCode::$rules,
            ['products.*' => 'products']
        );
        $rules['products'] = 'required|array|min:1';
        $rules['code'] = [
            'required',
            Rule::unique('coupon_codes', 'code')->ignore($this->route('coupon_code')),
        ];

        return $rules;
    }
}
