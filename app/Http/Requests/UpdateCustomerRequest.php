<?php

namespace App\Http\Requests;

use App\Models\Customer;
use App\Services\DynamicForm\DynamicFormValidationService;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Class UpdateCustomerRequest
 */
class UpdateCustomerRequest extends FormRequest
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
        $customerId = $this->route('customer');

        return $validationService->getRules('customer', $storeId, [
            'customer_id' => $customerId,
        ]);
    }

    public function messages(): array
    {
        $messages['email.unique'] = __('messages.error.email_taken');

        return $messages;
    }
}
