<?php

namespace App\Http\Requests;

use App\Models\Product;
use App\Models\Role;
use App\Services\DynamicForm\DynamicFormValidationService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class CreateMainProductRequest extends FormRequest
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

        return ! empty(getActiveStore()?->tenant_id ?? $actor->tenant_id);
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
        if ($this->has('barcode_symbol')) {
            $bs = $this->input('barcode_symbol');
            if ($bs === 'null' || $bs === 'undefined' || $bs === '') {
                $updates['barcode_symbol'] = null;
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
        $tenantId = getActiveStore()?->tenant_id ?? Auth::user()?->tenant_id;
        $productCodeRule = Rule::unique('products', 'product_code');
        $codeRule = Rule::unique('products', 'code');
        if ($tenantId) {
            $productCodeRule->where(fn ($q) => $q->where('tenant_id', $tenantId));
            $codeRule->where(fn ($q) => $q->where('tenant_id', $tenantId));
        } else {
            $productCodeRule->whereRaw('1 = 0');
            $codeRule->whereRaw('1 = 0');
        }

        $storeId = $this->input('store_id') ? (int) $this->input('store_id') : null;
        /** @var DynamicFormValidationService $validationService */
        $validationService = app(DynamicFormValidationService::class);
        $dynamicRules = $validationService->getRules('product', $storeId, ['tenant_id' => $tenantId]);

        $productType = $this->input('product_type', request()->get('product_type'));

        if ($productType == 1) {
            $rules = $dynamicRules;
            $rules['product_code'] = ['required', $productCodeRule];
            $rules['code'] = ['required', $codeRule];
            $rules['product_unit'] = ['required', 'integer', new \App\Rules\TenantUnitOrBaseUnit()];
            $rules['sale_unit'] = ['nullable', 'integer', new \App\Rules\TenantExists('units')];
            $rules['purchase_unit'] = ['nullable', 'integer', new \App\Rules\TenantExists('units')];
            $rules['showroom_price'] = $rules['showroom_price'] ?? 'nullable|numeric|min:0';
            $rules['wholesale_price'] = $rules['wholesale_price'] ?? 'nullable|numeric|min:0';
            $rules['pack_size'] = 'nullable|numeric|min:0';
            $rules['pack_size_unit'] = 'nullable|string|max:32';
            $rules['images.*'] = 'file|image|mimes:jpg,jpeg,png,webp,gif,bmp|mimetypes:image/jpeg,image/png,image/webp,image/gif,image/bmp,image/x-ms-bmp|max:5120';

            return $rules;
        }

        if ($productType == 2) {
            $variationData = $this->input('variation_data');
            if (is_string($variationData)) {
                $variationData = json_decode($variationData, true);
            }
            if (is_array($variationData)) {
                $variationData = array_map(function ($variation) {
                    if (is_array($variation)) {
                        foreach (['showroom_price', 'wholesale_price'] as $field) {
                            if (array_key_exists($field, $variation) && $variation[$field] === '') {
                                $variation[$field] = null;
                            }
                        }
                    }

                    return $variation;
                }, $variationData);
            }
            $this->merge([
                'variation_data' => $variationData,
            ]);

            return [
                'name' => 'required',
                'product_code' => ['required', $productCodeRule],
                'product_category_id' => ['required', 'integer', new \App\Rules\TenantExists('product_categories')],
                'brand_id' => $dynamicRules['brand_id'] ?? ['required', 'integer', new \App\Rules\TenantExists('brands')],
                'product_unit' => ['required', 'integer', new \App\Rules\TenantUnitOrBaseUnit()],
                'sale_unit' => ['nullable', 'integer', new \App\Rules\TenantExists('units')],
                'purchase_unit' => ['nullable', 'integer', new \App\Rules\TenantExists('units')],
                'quantity_limit' => 'nullable',
                'notes' => 'nullable',
                'barcode_symbol' => $dynamicRules['barcode_symbol'] ?? 'required',
                'images.*' => 'file|image|mimes:jpg,jpeg,png,webp,gif,bmp|mimetypes:image/jpeg,image/png,image/webp,image/gif,image/bmp,image/x-ms-bmp|max:5120',
                'variation_data.*.product_cost' => $dynamicRules['product_cost'] ?? 'required|numeric|min:0',
                'variation_data.*.product_price' => $dynamicRules['product_price'] ?? 'required|numeric|min:0',
                'variation_data.*.showroom_price' => $dynamicRules['showroom_price'] ?? 'nullable|numeric|min:0',
                'variation_data.*.wholesale_price' => $dynamicRules['wholesale_price'] ?? 'nullable|numeric|min:0',
                'variation_data.*.stock_alert' => 'nullable',
                'variation_data.*.order_tax' => 'nullable|numeric|min:0|max:100',
                'variation_data.*.tax_type' => 'nullable',
                'variation_data.*.code' => ['required', $codeRule],
            ];
        }

        return [];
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

            if ((int) $this->input('product_type') === 2 && is_array($this->input('variation_data'))) {
                $seenCodes = [];
                $seenBarcodes = [];
                foreach ($this->input('variation_data') as $idx => $var) {
                    $sku = trim((string) ($var['code'] ?? ''));
                    if ($sku !== '') {
                        $skuKey = strtolower($sku);
                        if (isset($seenCodes[$skuKey])) {
                            $validator->errors()->add(
                                "variation_data.{$idx}.code",
                                "Duplicate variation SKU '{$sku}'."
                            );
                        }
                        $seenCodes[$skuKey] = true;
                    }
                    $barcode = trim((string) ($var['product_code'] ?? ''));
                    if ($barcode !== '') {
                        $bcKey = strtolower($barcode);
                        if (isset($seenBarcodes[$bcKey])) {
                            $validator->errors()->add(
                                "variation_data.{$idx}.product_code",
                                "Duplicate variation barcode '{$barcode}'."
                            );
                        }
                        $seenBarcodes[$bcKey] = true;
                    }
                }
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
