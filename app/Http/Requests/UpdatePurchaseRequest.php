<?php

namespace App\Http\Requests;

use App\Models\Purchase;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Class UpdatePurchaseRequest
 */
class UpdatePurchaseRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return (bool) ($this->user() ?? \Illuminate\Support\Facades\Auth::user());
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        $rules = \App\Rules\TenantExists::scopeRules(
            Purchase::$rules,
            ['supplier_id' => 'suppliers', 'warehouse_id' => 'warehouses'],
            []
        );

        $rules['status'] = 'required|integer|in:1,2,3';
        $rules['tax_rate'] = 'nullable|numeric|min:0|max:100';
        $rules['discount'] = 'nullable|numeric|min:0';
        $rules['shipping'] = 'nullable|numeric|min:0';
        $rules['received_amount'] = 'nullable|numeric|min:0';
        $rules['paid_amount'] = 'nullable|numeric|min:0';
        $rules['partial_amount'] = 'nullable|numeric|min:0';
        $rules['payment_status'] = 'nullable|integer|in:1,2,3';
        $rules['payment_type'] = [
            'bail',
            'nullable',
            'integer',
            new \App\Rules\TenantExists('payment_methods'),
            function (string $attribute, mixed $value, \Closure $fail): void {
                if ($value === null || $value === '') {
                    return;
                }

                if (
                    is_bool($value)
                    || (! is_int($value) && ! (is_string($value) && preg_match('/^\d+$/', $value) === 1))
                    || (int) $value <= 0
                ) {
                    $fail("The selected {$attribute} is invalid.");

                    return;
                }

                $actor = \Illuminate\Support\Facades\Auth::user();
                $routeParam = $this->route('purchase') ?? $this->route('id');
                $routeId = $routeParam instanceof Purchase
                    ? $routeParam->getKey()
                    : (is_scalar($routeParam) && is_numeric((string) $routeParam) ? (int) $routeParam : null);
                $recordTenantId = ($routeId && $routeId > 0)
                    ? (string) (Purchase::withoutGlobalScope('tenant')->whereKey($routeId)->value('tenant_id') ?? '')
                    : '';
                $actorTenantId = (string) (getActiveStore()?->tenant_id ?? $actor?->tenant_id ?? '');

                $supplierIdInput = $this->input('supplier_id');
                $supplierTenantId = (is_scalar($supplierIdInput) && is_numeric((string) $supplierIdInput) && (int) $supplierIdInput > 0)
                    ? (string) (\App\Models\Supplier::withoutGlobalScope('tenant')->whereKey((int) $supplierIdInput)->value('tenant_id') ?? '')
                    : '';

                $warehouseIdInput = $this->input('warehouse_id');
                $warehouseTenantId = (is_scalar($warehouseIdInput) && is_numeric((string) $warehouseIdInput) && (int) $warehouseIdInput > 0)
                    ? (string) (\App\Models\Warehouse::withoutGlobalScope('tenant')->whereKey((int) $warehouseIdInput)->value('tenant_id') ?? '')
                    : '';

                $tenantCandidates = array_values(array_unique(array_filter([
                    $actorTenantId,
                    $recordTenantId,
                    $supplierTenantId,
                    $warehouseTenantId,
                ], static fn (string $t): bool => $t !== '')));

                if (count($tenantCandidates) !== 1) {
                    $fail("The selected {$attribute} is invalid.");

                    return;
                }

                $expectedTenantId = $tenantCandidates[0];
                if (
                    ! \Illuminate\Support\Facades\DB::table('payment_methods')
                        ->where('id', (int) $value)
                        ->where('tenant_id', $expectedTenantId)
                        ->exists()
                ) {
                    $fail("The selected {$attribute} is invalid.");
                }
            },
        ];
        $rules['purchase_items'] = 'required|array|min:1';
        $rules['purchase_items.*.product_id'] = ['required', 'integer', 'distinct', new \App\Rules\TenantExists('products')];
        $rules['purchase_items.*.quantity'] = 'required|numeric|gt:0';
        $rules['purchase_items.*.product_cost'] = 'required|numeric|min:0';
        $rules['purchase_items.*.purchase_unit'] = ['nullable', 'integer', new \App\Rules\TenantExists('units')];

        return $rules;
    }

    public function messages(): array
    {
        return [
            'purchase_items.*.product_id.distinct' => 'Duplicate products are not allowed in purchase items.',
        ];
    }
}
