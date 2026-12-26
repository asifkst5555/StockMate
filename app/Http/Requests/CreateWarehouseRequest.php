<?php

namespace App\Http\Requests;

use App\Models\Role;
use App\Services\DynamicForm\DynamicFormValidationService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;

/**
 * Class CreateWarehouseRequest
 */
class CreateWarehouseRequest extends FormRequest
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
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        /** @var DynamicFormValidationService $validationService */
        $validationService = app(DynamicFormValidationService::class);
        $storeId = $this->input('store_id') ? (int) $this->input('store_id') : null;
        $tenantId = getActiveStore()?->tenant_id ?? Auth::user()?->tenant_id;

        $rules = $validationService->getRules('warehouse', $storeId, ['tenant_id' => $tenantId]);
        $rules['store_id'] = [
            'nullable',
            'integer',
            new \App\Rules\TenantExists('stores'),
            function ($attribute, $value, $fail): void {
                $storeId = filter_var($value, FILTER_VALIDATE_INT);
                if (
                    $storeId !== false
                    && $storeId > 0
                    && ! DynamicFormValidationService::userCanAccessStore(Auth::user(), $storeId)
                ) {
                    $fail('The selected store is not accessible.');
                }
            },
        ];
        $rules['status'] = ['sometimes', 'boolean'];
        $rules['pos_enabled'] = ['sometimes', 'boolean'];

        return $rules;
    }
}
