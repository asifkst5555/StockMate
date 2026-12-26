<?php

namespace App\Http\Requests;

use App\Models\MainProduct;
use App\Models\Product;
use App\Models\Role;
use App\Services\DynamicForm\DynamicFormValidationService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class UpdateMainProductRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $actor = $this->user() ?? Auth::user();
        if (! $actor) {
            return false;
        }
        if ($actor->hasRole(Role::SUPER_ADMIN)) {
            return true;
        }

        $tenantId = getActiveStore()?->tenant_id ?? $actor->tenant_id;
        if (empty($tenantId)) {
            return false;
        }

        $mainProductId = $this->route('product') ?? $this->route('main_product');
        if (is_object($mainProductId)) {
            $mainProductId = $mainProductId->id;
        }

        if ($mainProductId) {
            $recordTenantId = MainProduct::withoutGlobalScope('tenant')->whereKey($mainProductId)->value('tenant_id');
            if ($recordTenantId !== null && (string) $recordTenantId !== (string) $tenantId) {
                return false;
            }
        }

        return true;
    }

    protected function prepareForValidation(): void
    {
        $updates = [];
        foreach (['notes', 'expiry_date', 'brand_id', 'sale_unit', 'purchase_unit', 'showroom_price', 'wholesale_price', 'pack_size', 'pack_size_unit', 'quantity_limit', 'order_tax', 'stock_alert'] as $field) {
            if ($this->has($field)) {
                $val = $this->input($field);
                if ($val === 'null' || $val === 'undefined' || $val === '') {
                    $updates[$field] = null;
                }
            }
        }
        if (! empty($updates)) {
            $this->merge($updates);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        $actor = $this->user() ?? Auth::user();
        $tenantId = getActiveStore()?->tenant_id ?? $actor?->tenant_id;
        $mainProductId = $this->route('product') ?? $this->route('main_product');
        if (is_object($mainProductId)) {
            $mainProductId = $mainProductId->id;
        }
        if (empty($tenantId) && $mainProductId && $actor && $actor->hasRole(Role::SUPER_ADMIN)) {
            $tenantId = MainProduct::withoutGlobalScope('tenant')->whereKey($mainProductId)->value('tenant_id');
        }

        $ignoreProductIds = [];
        if ($mainProductId) {
            $ignoreProductIds = Product::withoutGlobalScope('tenant')
                ->where('main_product_id', $mainProductId)
                ->when($tenantId, fn ($q) => $q->where('tenant_id', $tenantId))
                ->pluck('id')
                ->all();
        }

        $productCodeRule = Rule::unique('products', 'product_code');
        if ($tenantId) {
            $productCodeRule->where(fn ($q) => $q->where('tenant_id', $tenantId));
        } else {
            $productCodeRule->whereRaw('1 = 0');
        }
        if (! empty($ignoreProductIds)) {
            $productCodeRule->whereNotIn('id', $ignoreProductIds);
        }

        $storeId = $this->input('store_id') ? (int) $this->input('store_id') : null;
        /** @var DynamicFormValidationService $validationService */
        $validationService = app(DynamicFormValidationService::class);
        $dynamicRules = $validationService->getRules('product', $storeId, ['tenant_id' => $tenantId]);

        return [
            'name' => 'required',
            'product_code' => ['required', $productCodeRule],
            'product_category_id' => ['required', 'integer', new \App\Rules\TenantExists('product_categories')],
            'brand_id' => $dynamicRules['brand_id'] ?? ['nullable', 'integer', new \App\Rules\TenantExists('brands')],
            'product_unit' => ['required', 'integer', new \App\Rules\TenantUnitOrBaseUnit()],
            'sale_unit' => ['nullable', 'integer', new \App\Rules\TenantExists('units')],
            'purchase_unit' => ['nullable', 'integer', new \App\Rules\TenantExists('units')],
            'pack_size' => 'nullable|numeric|min:0',
            'pack_size_unit' => 'nullable|string|max:32',
            'quantity_limit' => 'nullable',
            'notes' => $dynamicRules['notes'] ?? 'nullable',
            'barcode_symbol' => $dynamicRules['barcode_symbol'] ?? 'required',
            'images.*' => 'file|image|mimes:jpg,jpeg,png,webp,gif,bmp|mimetypes:image/jpeg,image/png,image/webp,image/gif,image/bmp,image/x-ms-bmp|max:5120',
            'removed_image_ids' => 'nullable|array',
            'removed_image_ids.*' => 'integer',
            'image_order' => 'nullable|array',
            'image_order.*' => 'string|max:64',
        ];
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
            'images.*.max' => 'Product image size must not exceed 5 MB.',
            'images.*.image' => __('messages.error.invalid_image'),
            'images.*.mimes' => 'Product image must be a JPEG, PNG, WebP, GIF, or BMP file.',
            'images.*' => 'Failed to process uploaded product image.',
        ];
    }
}
