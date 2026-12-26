<?php

namespace App\Http\Requests;

use App\Models\PurchaseReturn;
use Illuminate\Foundation\Http\FormRequest;

class UpdatePurchaseReturnRequest extends FormRequest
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
            PurchaseReturn::$rules,
            ['supplier_id' => 'suppliers', 'warehouse_id' => 'warehouses'],
            ['purchase_id' => 'purchases']
        );

        $rules['status'] = 'required|integer|in:1,2';
        $rules['payment_status'] = 'required|integer|in:1,2';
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
                $routeParam = $this->route('purchases_return') ?? $this->route('purchase_return') ?? $this->route('id');
                $routeId = $routeParam instanceof PurchaseReturn
                    ? $routeParam->getKey()
                    : (is_scalar($routeParam) && is_numeric((string) $routeParam) ? (int) $routeParam : null);
                $recordTenantId = ($routeId && $routeId > 0)
                    ? (string) (PurchaseReturn::withoutGlobalScope('tenant')->whereKey($routeId)->value('tenant_id') ?? '')
                    : '';
                $actorTenantId = (string) (getActiveStore()?->tenant_id ?? $actor?->tenant_id ?? '');

                $purchaseIdInput = $this->input('purchase_id');
                $purchaseTenantId = (is_scalar($purchaseIdInput) && is_numeric((string) $purchaseIdInput) && (int) $purchaseIdInput > 0)
                    ? (string) (\App\Models\Purchase::withoutGlobalScope('tenant')->whereKey((int) $purchaseIdInput)->value('tenant_id') ?? '')
                    : '';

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
                    $purchaseTenantId,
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
        $rules['tax_rate'] = 'nullable|numeric|min:0|max:100';
        $rules['tax_amount'] = 'nullable|numeric|min:0';
        $rules['discount'] = 'nullable|numeric|min:0';
        $rules['shipping'] = 'nullable|numeric|min:0';
        $rules['grand_total'] = 'nullable|numeric|min:0';
        $rules['received_amount'] = 'nullable|numeric|min:0';
        $rules['paid_amount'] = 'nullable|numeric|min:0';
        $rules['notes'] = 'nullable|string';
        $rules['note'] = 'nullable|string';
        $rules['purchase_return_items'] = 'required|array|min:1';
        $rules['purchase_return_items.*.purchase_return_item_id'] = 'nullable|integer';
        $rules['purchase_return_items.*.product_id'] = ['required', 'integer', new \App\Rules\TenantExists('products')];
        $rules['purchase_return_items.*.quantity'] = 'required|numeric|gt:0';
        $rules['purchase_return_items.*.product_cost'] = 'required|numeric|min:0';
        $rules['purchase_return_items.*.discount_value'] = 'nullable|numeric|min:0';
        $rules['purchase_return_items.*.tax_value'] = 'nullable|numeric|min:0|max:100';
        $rules['purchase_return_items.*.discount_type'] = 'nullable|integer|in:1,2';
        $rules['purchase_return_items.*.tax_type'] = 'nullable|integer|in:1,2';
        $rules['purchase_return_items.*.purchase_unit'] = 'nullable|integer';

        return $rules;
    }
}
