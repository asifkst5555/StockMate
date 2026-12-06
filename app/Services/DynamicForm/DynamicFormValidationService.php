<?php

namespace App\Services\DynamicForm;

use App\Models\Store;
use App\Models\UserStore;
use Illuminate\Support\Facades\Auth;

class DynamicFormValidationService
{
    protected DynamicFormConfigurationService $configService;

    public function __construct(DynamicFormConfigurationService $configService)
    {
        $this->configService = $configService;
    }

    /**
     * Resolve the active store ID from the request or authenticated user context.
     */
    public static function resolveStoreId(?int $explicitStoreId = null): ?int
    {
        if ($explicitStoreId) {
            return $explicitStoreId;
        }

        if (request()->filled('store_id')) {
            return (int) request('store_id');
        }

        if (request()->header('X-Store-Id')) {
            return (int) request()->header('X-Store-Id');
        }

        if (session()->has('store_id')) {
            return (int) session('store_id');
        }

        $user = Auth::user();
        if ($user) {
            if ($user->tenant_id) {
                $storeId = Store::where('tenant_id', $user->tenant_id)->value('id');
                if ($storeId) {
                    return (int) $storeId;
                }
            }

            $userStore = UserStore::where('user_id', $user->id)->value('store_id');
            if ($userStore) {
                return (int) $userStore;
            }

            $ownedStore = Store::where('user_id', $user->id)->value('id');
            if ($ownedStore) {
                return (int) $ownedStore;
            }
        }

        return null;
    }

    /**
     * Get dynamic validation rules for a form.
     *
     * @param string $formKey
     * @param int|null $storeId
     * @param array $context e.g. ['customer_id' => $id, 'tenant_id' => $tenantId]
     * @return array
     */
    public function getRules(string $formKey, ?int $storeId = null, array $context = []): array
    {
        $resolvedStoreId = self::resolveStoreId($storeId);

        $config = $resolvedStoreId
            ? $this->configService->getStoreConfiguration($resolvedStoreId, $formKey)
            : ['fields' => DynamicFormFieldRegistry::getDefaultSettings($formKey)];

        $fields = $config['fields'] ?? [];
        $rules = [];

        foreach ($fields as $fieldKey => $fieldConfig) {
            $isProtected = DynamicFormFieldRegistry::isProtected($formKey, $fieldKey);
            $isVisible = $isProtected ? true : (bool)($fieldConfig['is_visible'] ?? true);
            $isRequired = $isProtected ? true : (bool)($fieldConfig['is_required'] ?? false);

            if (!$isVisible) {
                $rules[$fieldKey] = 'nullable';
                continue;
            }

            $prefix = $isRequired ? 'required' : 'nullable';

            switch ($fieldKey) {
                case 'name':
                    $rules['name'] = 'required|string|max:191';
                    break;

                case 'email':
                    $tenantId = $context['tenant_id'] ?? (Auth::user()?->tenant_id ?? null);
                    $tableName = $formKey === 'supplier' ? 'suppliers' : 'customers';
                    $entityId = $formKey === 'supplier'
                        ? ($context['supplier_id'] ?? 'NULL')
                        : ($context['customer_id'] ?? 'NULL');

                    if ($tenantId) {
                        $uniqueRule = "unique:{$tableName},email,{$entityId},id,tenant_id,{$tenantId}";
                    } else {
                        $uniqueRule = "unique:{$tableName},email,{$entityId},id";
                    }

                    $rules['email'] = "{$prefix}|email|max:191|{$uniqueRule}";
                    break;

                case 'phone':
                    $rules['phone'] = "{$prefix}|max:50";
                    break;

                case 'dob':
                    $rules['dob'] = 'nullable|date';
                    break;

                case 'country':
                case 'city':
                    $rules[$fieldKey] = "{$prefix}|string|max:100";
                    break;

                case 'address':
                    $rules['address'] = "{$prefix}|string";
                    break;

                case 'code':
                    $tenantId = $context['tenant_id'] ?? (Auth::user()?->tenant_id ?? null);
                    $productId = $context['product_id'] ?? 'NULL';
                    $uniqueCode = "unique:products,code,{$productId},id" . ($tenantId ? ",tenant_id,{$tenantId}" : "");
                    $rules['code'] = "required|string|max:191|{$uniqueCode}";
                    break;

                case 'product_category_id':
                    $rules['product_category_id'] = ['required', 'integer', new \App\Rules\TenantExists('product_categories')];
                    break;

                case 'product_unit':
                    $rules['product_unit'] = ['required', 'integer', new \App\Rules\TenantExists('units')];
                    break;

                case 'product_cost':
                case 'product_price':
                case 'showroom_price':
                case 'wholesale_price':
                    $rules[$fieldKey] = $isRequired ? 'required|numeric|min:0' : 'nullable|numeric|min:0';
                    break;

                case 'brand_id':
                    $rules['brand_id'] = $isRequired
                        ? ['required', 'integer', new \App\Rules\TenantExists('brands')]
                        : ['nullable', 'integer', new \App\Rules\TenantExists('brands')];
                    break;

                case 'barcode_symbol':
                    $rules['barcode_symbol'] = $isRequired ? 'required' : 'nullable';
                    break;

                case 'order_tax':
                    $rules['order_tax'] = 'nullable|numeric|min:0|max:100';
                    break;

                case 'tax_type':
                    $rules['tax_type'] = 'nullable';
                    break;

                case 'stock_alert':
                case 'quantity_limit':
                    $rules[$fieldKey] = 'nullable';
                    break;

                case 'expiry_date':
                    $rules['expiry_date'] = 'nullable|date';
                    break;

                case 'notes':
                    $rules['notes'] = 'nullable|string';
                    break;

                default:
                    $rules[$fieldKey] = $prefix;
                    break;
            }
        }

        return $rules;
    }
}
