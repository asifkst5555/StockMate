<?php

namespace App\Http\Requests;

use App\Services\DynamicForm\DynamicFormValidationService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;

/**
 * Class UpdateExpenseRequest
 */
class UpdateExpenseRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Normalize optional blank values so store-level expenses remain valid.
     */
    protected function prepareForValidation(): void
    {
        $normalized = [];
        foreach (['warehouse_id', 'user_id', 'title', 'details'] as $key) {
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
        $tenantId = Auth::user()?->tenant_id;

        $rules = $validationService->getRules('expense', $storeId, [
            'tenant_id' => $tenantId,
            'expense_id' => $this->route('expense'),
        ]);

        // Essential accounting fields are always strictly enforced regardless of configuration.
        $rules['date'] = 'required|date';
        $rules['amount'] = 'required|numeric|gt:0';
        $rules['expense_category_id'] = ['required', 'integer', new \App\Rules\TenantExists('expense_categories')];

        return $rules;
    }
}
