<?php

namespace App\Http\Requests;

use App\Services\DynamicForm\DynamicFormValidationService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;

/**
 * Class UpdateWarehouseRequest
 */
class UpdateWarehouseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Normalize optional blank values and uppercase warehouse code prior to uniqueness validation.
     */
    protected function prepareForValidation(): void
    {
        $normalized = [];
        if ($this->has('code')) {
            $trimmedCode = trim((string) $this->input('code'));
            $normalized['code'] = $trimmedCode !== '' ? strtoupper($trimmedCode) : null;
        }
        foreach (['phone', 'email', 'address', 'city', 'zip_code', 'country', 'warehouse_type'] as $key) {
            if ($this->has($key) && $this->input($key) === '') {
                $normalized[$key] = null;
            }
        }
        if (! empty($normalized)) {
            $this->merge($normalized);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var DynamicFormValidationService $validationService */
        $validationService = app(DynamicFormValidationService::class);
        $storeId = $this->input('store_id') ? (int) $this->input('store_id') : null;
        $tenantId = Auth::user()?->tenant_id;
        $warehouseId = $this->route('warehouse');
        if (is_object($warehouseId)) {
            $warehouseId = $warehouseId->id;
        }

        $rules = $validationService->getRules('warehouse', $storeId, [
            'tenant_id' => $tenantId,
            'warehouse_id' => $warehouseId,
        ]);
        $rules['store_id'] = 'nullable|integer|exists:stores,id';
        $rules['pos_enabled'] = ['sometimes', 'boolean'];
        $rules['status'] = ['sometimes', 'boolean'];

        return $rules;
    }
}
