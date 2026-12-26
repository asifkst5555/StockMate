<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class UpdateVariationRequest extends FormRequest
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
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $tenantId = Auth::user()?->tenant_id;
        $variationParam = $this->route('variation');
        $variationId = is_object($variationParam) ? $variationParam->getKey() : $variationParam;

        return [
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('variations', 'name')
                    ->ignore($variationId)
                    ->where('tenant_id', $tenantId),
            ],
            'variation_types' => 'nullable|array',
            'variation_types.*.id' => 'nullable|integer',
            'variation_types.*.name' => 'required|string|max:255',
            'deleted_variation_types' => 'nullable|array',
            'deleted_variation_types.*.id' => 'required|integer',
        ];
    }
}
