<?php

namespace App\Http\Requests;

use App\Models\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class UpdateRoleRequest extends FormRequest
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
        $rules = Role::rules();
        $routeRole = $this->route('role');
        $roleId = is_object($routeRole) ? $routeRole->id : (int) $routeRole;
        $targetRole = Role::withoutGlobalScope('tenant')->find($roleId);
        $targetTenantId = $targetRole ? $targetRole->tenant_id : Auth::user()?->tenant_id;
        $hasOwnership = \Illuminate\Support\Facades\Schema::hasTable('roles')
            && \Illuminate\Support\Facades\Schema::hasColumn('roles', 'owner_user_id');

        if ($hasOwnership && $targetRole && $targetRole->owner_user_id !== null) {
            $ownerId = (int) $targetRole->owner_user_id;
            $storeId = $this->has('store_id')
                ? ($this->filled('store_id') ? (int) $this->input('store_id') : null)
                : ($targetRole->store_id !== null ? (int) $targetRole->store_id : null);

            $rules['name'] = [
                'required',
                'string',
                'max:50',
                Rule::unique('roles', 'name')
                    ->ignore($roleId)
                    ->where(function ($query) use ($ownerId, $storeId) {
                        $query->where('owner_user_id', $ownerId)
                            ->where('guard_name', 'web');
                        if ($storeId === null) {
                            $query->whereNull('store_id');
                        } else {
                            $query->where('store_id', $storeId);
                        }
                    }),
            ];

            return $rules;
        }

        $rules['name'] = [
            'required',
            'string',
            'max:50',
            Rule::unique('roles', 'name')
                ->ignore($roleId)
                ->where(function ($query) use ($targetTenantId) {
                    if ($targetTenantId === null || $targetTenantId === '') {
                        $query->whereNull('tenant_id');
                    } else {
                        $query->where('tenant_id', $targetTenantId);
                    }
                }),
        ];

        return $rules;
    }

    /**
     * @return string[]
     */
    public function messages(): array
    {
        return [
            'permissions.required' => 'Please select any permission',
        ];
    }
}
