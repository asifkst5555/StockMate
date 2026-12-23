<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Class CreateUserRequest
 */
class CreateUserRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('custom_permissions'))) {
            $decoded = json_decode($this->input('custom_permissions'), true);
            if (is_array($decoded)) {
                $this->merge(['custom_permissions' => $decoded]);
            }
        }

        if (is_string($this->input('phone'))) {
            $this->merge(['phone' => User::normalizePhoneForStorage($this->input('phone'))]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        $rules = User::$rules;
        $rules['role_id'] = ['required', 'integer', 'exists:roles,id'];
        $rules['stores'] = ['required'];
        $rules['custom_permissions'] = ['nullable', 'array', 'min:1'];

        return $rules;
    }
}
