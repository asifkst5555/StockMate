<?php

namespace App\Http\Requests;

use App\Models\User;
use App\Services\Rbac\RoleResolutionService;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Class UpdateUserRequest
 */
class UpdateUserRequest extends FormRequest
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
        $rules = User::$rules;
        $targetUserId = (int) $this->route('user');
        $rules['email'] = 'required|email|unique:users,email,' . $targetUserId;
        $rules['phone'] = 'required|numeric|unique:users,phone,' . $targetUserId;

        $targetUser = User::withoutGlobalScope('tenant')->find($targetUserId);
        $needsActiveRole = false;
        if ($targetUser) {
            $effective = app(RoleResolutionService::class)->resolveEffectiveRole($targetUser);
            $needsActiveRole = ! $effective['has_role'];
        }

        $rules['role_id'] = $needsActiveRole
            ? ['required', 'integer', 'exists:roles,id']
            : ['sometimes', 'required', 'integer', 'exists:roles,id'];
        $rules['stores'] = ['required'];
        $rules['password'] = 'nullable';
        $rules['confirm_password'] = 'nullable';

        return $rules;
    }
}
