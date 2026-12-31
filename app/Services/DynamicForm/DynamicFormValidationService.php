<?php

namespace App\Services\DynamicForm;

use App\Models\Store;
use App\Models\UserStore;
use App\Services\Reporting\SalesReportQueryService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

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
        $user = Auth::user();
        $candidateStoreId = null;

        if ($explicitStoreId) {
            $candidateStoreId = $explicitStoreId;
        } elseif (request()->filled('store_id')) {
            $candidateStoreId = (int) request('store_id');
        } elseif (request()->header('X-Store-Id')) {
            $candidateStoreId = (int) request()->header('X-Store-Id');
        } elseif (session()->has('store_id')) {
            $candidateStoreId = (int) session('store_id');
        }

        if ($candidateStoreId !== null && $candidateStoreId > 0) {
            if (! $user) {
                return $candidateStoreId;
            }

            if (self::userCanAccessStore($user, $candidateStoreId)) {
                return $candidateStoreId;
            }
        }

        if ($user) {
            $accessibleStoreIds = SalesReportQueryService::resolveAccessibleStoreIds($user);
            if ($accessibleStoreIds !== null) {
                $preferredStoreId = (int) ($user->store_id ?? 0);

                if ($preferredStoreId > 0 && in_array($preferredStoreId, $accessibleStoreIds, true)) {
                    return $preferredStoreId;
                }

                return $accessibleStoreIds[0] ?? null;
            }

            if (
                ! $user->hasRole(\App\Models\Role::SUPER_ADMIN)
                && Schema::hasColumn('warehouses', 'store_id')
                && Schema::hasTable('user_stores')
                && Schema::hasTable('stores')
            ) {
                return null;
            }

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
     * Determine whether the given user is authorized to reference the given store ID.
     */
    public static function userCanAccessStore(?\App\Models\User $user, int $storeId): bool
    {
        if (! $user || $storeId <= 0) {
            return false;
        }

        if ($user->hasRole(\App\Models\Role::SUPER_ADMIN)) {
            return true;
        }

        $store = Store::withoutGlobalScope('tenant')->find($storeId);
        if (! $store || (string) ($store->tenant_id ?? '') !== (string) ($user->tenant_id ?? '')) {
            return false;
        }

        $hasStoreAccessSchema = Schema::hasColumn('warehouses', 'store_id')
            && Schema::hasTable('user_stores')
            && Schema::hasTable('stores');
        if (! $hasStoreAccessSchema) {
            return true;
        }

        $accessibleStoreIds = SalesReportQueryService::resolveAccessibleStoreIds($user);

        return $accessibleStoreIds !== null && in_array($storeId, $accessibleStoreIds, true);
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
                if ($formKey === 'warehouse' && in_array($fieldKey, ['code', 'email'], true)) {
                    // Hidden unique fields remain nullable, while preserving uniqueness if supplied directly via API
                    $tenantId = $context['tenant_id'] ?? (Auth::user()?->tenant_id ?? null);
                    $warehouseId = $context['warehouse_id'] ?? null;
                    $uniqueRule = Rule::unique('warehouses', $fieldKey)->ignore($warehouseId);
                    $tenantId ? $uniqueRule->where(fn ($q) => $q->where('tenant_id', $tenantId)) : $uniqueRule->whereNull('tenant_id');
                    $rules[$fieldKey] = $fieldKey === 'email'
                        ? ['nullable', 'email', 'max:191', $uniqueRule]
                        : ['nullable', 'string', 'max:50', $uniqueRule];
                } else {
                    $rules[$fieldKey] = 'nullable';
                }
                continue;
            }

            $prefix = $isRequired ? 'required' : 'nullable';

            switch ($fieldKey) {
                case 'name':
                    if ($formKey === 'warehouse') {
                        $tenantId = $context['tenant_id'] ?? (Auth::user()?->tenant_id ?? null);
                        $warehouseId = $context['warehouse_id'] ?? null;
                        $uniqueName = Rule::unique('warehouses', 'name')->ignore($warehouseId);
                        $tenantId ? $uniqueName->where(fn ($q) => $q->where('tenant_id', $tenantId)) : $uniqueName->whereNull('tenant_id');
                        $rules['name'] = ['required', 'string', 'max:191', $uniqueName];
                    } else {
                        $rules['name'] = 'required|string|max:191';
                    }
                    break;

                case 'email':
                    $tenantId = $context['tenant_id'] ?? (Auth::user()?->tenant_id ?? null);
                    $tableName = match ($formKey) {
                        'supplier' => 'suppliers',
                        'warehouse' => 'warehouses',
                        default => 'customers',
                    };
                    $entityId = match ($formKey) {
                        'supplier' => $context['supplier_id'] ?? null,
                        'warehouse' => $context['warehouse_id'] ?? null,
                        default => $context['customer_id'] ?? null,
                    };

                    $uniqueRule = Rule::unique($tableName, 'email')->ignore($entityId);
                    if ($tenantId) {
                        $uniqueRule->where(fn ($q) => $q->where('tenant_id', $tenantId));
                    }

                    $rules['email'] = [$prefix, 'email', 'max:191', $uniqueRule];
                    break;

                case 'phone':
                    $rules['phone'] = $formKey === 'warehouse'
                        ? "{$prefix}|numeric"
                        : "{$prefix}|max:50";
                    break;

                case 'dob':
                    $rules['dob'] = 'nullable|date';
                    break;

                case 'country':
                case 'city':
                    $maxLen = $formKey === 'warehouse' ? 191 : 100;
                    $rules[$fieldKey] = "{$prefix}|string|max:{$maxLen}";
                    break;

                case 'address':
                    $rules['address'] = $formKey === 'warehouse'
                        ? "{$prefix}|string|max:500"
                        : "{$prefix}|string";
                    break;

                case 'code':
                    $tenantId = $context['tenant_id'] ?? (Auth::user()?->tenant_id ?? null);
                    if ($formKey === 'warehouse') {
                        $warehouseId = $context['warehouse_id'] ?? null;
                        $uniqueCode = Rule::unique('warehouses', 'code')->ignore($warehouseId);
                        $tenantId ? $uniqueCode->where(fn ($q) => $q->where('tenant_id', $tenantId)) : $uniqueCode->whereNull('tenant_id');
                        $rules['code'] = [$prefix, 'string', 'max:50', $uniqueCode];
                    } else {
                        $productId = $context['product_id'] ?? 'NULL';
                        $uniqueCode = "unique:products,code,{$productId},id" . ($tenantId ? ",tenant_id,{$tenantId}" : "");
                        $rules['code'] = "required|string|max:191|{$uniqueCode}";
                    }
                    break;

                case 'warehouse_type':
                    $rules['warehouse_type'] = "{$prefix}|string|in:branch,retail,backroom,distribution,storage,central,pos,godown";
                    break;

                case 'zip_code':
                    $rules['zip_code'] = "{$prefix}|numeric";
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

                case 'date':
                    $rules['date'] = 'required|date';
                    break;

                case 'title':
                    $rules['title'] = "{$prefix}|string|max:191";
                    break;

                case 'warehouse_id':
                    $rules['warehouse_id'] = $isRequired
                        ? ['required', 'integer', new \App\Rules\TenantExists('warehouses')]
                        : ['nullable', 'integer', new \App\Rules\TenantExists('warehouses')];
                    break;

                case 'expense_category_id':
                    $rules['expense_category_id'] = ['required', 'integer', new \App\Rules\TenantExists('expense_categories')];
                    break;

                case 'user_id':
                    $userRule = function (string $attribute, mixed $value, \Closure $fail) use ($resolvedStoreId, $context): void {
                        if ($value === null || $value === '') {
                            return;
                        }
                        $actor = Auth::user();
                        $userRow = \Illuminate\Support\Facades\DB::table('users')->where('id', $value)->first();
                        if (! $userRow) {
                            $fail("The selected {$attribute} is invalid.");
                            return;
                        }
                        if ($actor && ! $actor->hasRole(\App\Models\Role::SUPER_ADMIN)) {
                            $tenantId = $context['tenant_id'] ?? $actor->tenant_id;
                            $belongsToTenant = $tenantId && (string) ($userRow->tenant_id ?? '') === (string) $tenantId;
                            $belongsToStore = $resolvedStoreId && (
                                \Illuminate\Support\Facades\DB::table('user_stores')
                                    ->where('user_id', $value)
                                    ->where('store_id', $resolvedStoreId)
                                    ->exists()
                                || \Illuminate\Support\Facades\DB::table('stores')
                                    ->where('id', $resolvedStoreId)
                                    ->where('user_id', $value)
                                    ->exists()
                            );
                            if (! $belongsToTenant && ! $belongsToStore) {
                                $fail("The selected {$attribute} is invalid.");
                            }
                        }
                    };
                    $rules['user_id'] = $isRequired
                        ? ['required', 'integer', $userRule]
                        : ['nullable', 'integer', $userRule];
                    break;

                case 'amount':
                    $rules['amount'] = 'required|numeric|gt:0';
                    break;

                case 'details':
                    $rules['details'] = "{$prefix}|string";
                    break;

                default:
                    $rules[$fieldKey] = $prefix;
                    break;
            }
        }

        return $rules;
    }
}
