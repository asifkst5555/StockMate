<?php

namespace App\Http\Requests;

use App\Models\Product;
use App\Services\DynamicForm\DynamicFormValidationService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;

class CreateProductRequest extends FormRequest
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
        $tenantId = Auth::user()?->tenant_id ?: request()->get('tenant_id');
        $uniqueCode = 'unique:products,code,NULL,id' . ($tenantId ? ',tenant_id,' . $tenantId : '');
        $uniqueProductCode = 'unique:products,product_code,NULL,id' . ($tenantId ? ',tenant_id,' . $tenantId : '');

        $storeId = $this->input('store_id') ? (int) $this->input('store_id') : null;
        /** @var DynamicFormValidationService $validationService */
        $validationService = app(DynamicFormValidationService::class);
        $rules = $validationService->getRules('product', $storeId, ['tenant_id' => $tenantId]);

        $rules['code'] = 'required|' . $uniqueCode;
        $rules['product_code'] = 'required|' . $uniqueProductCode;
        $rules['product_unit'] = ['required', 'integer', new \App\Rules\TenantUnitOrBaseUnit()];
        $rules['sale_unit'] = ['nullable', 'integer', new \App\Rules\TenantExists('units')];
        $rules['purchase_unit'] = ['nullable', 'integer', new \App\Rules\TenantExists('units')];
        $rules['showroom_price'] = $rules['showroom_price'] ?? 'nullable|numeric|min:0';
        $rules['wholesale_price'] = $rules['wholesale_price'] ?? 'nullable|numeric|min:0';
        $rules['images.*'] = 'file|image|mimes:jpg,jpeg,png,webp,gif,bmp|mimetypes:image/jpeg,image/png,image/webp,image/gif,image/bmp,image/x-ms-bmp|max:5120';

        return $rules;
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $purchaseUnit = $this->input('purchase_unit');
            $saleUnit = $this->input('sale_unit');

            if (! empty($purchaseUnit) && ! empty($saleUnit) && (int) $purchaseUnit !== (int) $saleUnit) {
                $validator->errors()->add(
                    'sale_unit',
                    'Unsupported unit conversion: purchase unit and sale unit must match (1:1 unit parity required).'
                );
            }
        });
    }

    public function messages(): array
    {
        return [
            'code.unique' => __('messages.error.code_taken'),
            'product_code.unique' => __('messages.error.code_taken'),
            'images.*.max' => __('messages.error.images_max_size'),
        ];
    }
}
