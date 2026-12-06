<?php

namespace App\Http\Requests;

use App\Services\DynamicForm\DynamicFormValidationService;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Class UpdateSupplierRequest
 */
class UpdateSupplierRequest extends FormRequest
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
        /** @var DynamicFormValidationService $validationService */
        $validationService = app(DynamicFormValidationService::class);
        $storeId = $this->input('store_id') ? (int) $this->input('store_id') : null;
        $supplierId = $this->route('supplier');

        return $validationService->getRules('supplier', $storeId, [
            'supplier_id' => $supplierId,
        ]);
    }

    public function messages(): array
    {
        $messages['email.unique'] = __('messages.error.email_taken');

        return $messages;
    }
}
