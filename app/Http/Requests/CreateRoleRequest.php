<?php

namespace App\Http\Requests;

use App\Models\Role;
use App\Services\Rbac\RoleResolutionService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class CreateRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $rules = Role::rules();
        $actor = Auth::user();
        $storeId = $this->filled('store_id') ? (int) $this->input('store_id') : null;
        $hasOwnership = Schema::hasTable('roles') && Schema::hasColumn('roles', 'owner_user_id');

        if ($actor && $hasOwnership) {
            $ownerId = app(RoleResolutionService::class)->resolveOwnerUserIdForActor($actor, $storeId);
            if ($ownerId !== null) {
                $rules['name'] = [
                    'required',
                    'string',
                    'max:50',
                    Rule::unique('roles', 'name')->where(function ($query) use ($ownerId, $storeId) {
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
        }

        $tenantId = $actor?->tenant_id;
        $rules['name'] = [
            'required',
            'string',
            'max:50',
            Rule::unique('roles', 'name')->where(function ($query) use ($tenantId) {
                $query->where('guard_name', 'web');
                if ($tenantId === null || $tenantId === '') {
                    $query->whereNull('tenant_id');
                } else {
                    $query->where('tenant_id', $tenantId);
                }
            }),
        ];

        return $rules;
    }

    public function messages(): array
    {
        return [
            'permissions.required' => 'Please select any permission',
        ];
    }
}
