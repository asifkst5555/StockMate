<?php

namespace App\Http\Requests;

use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use App\Services\Rbac\RoleResolutionService;
use App\Services\UserAuthorizationService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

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
        $actor = $this->user() ?? Auth::user();
        if (! $actor) {
            return false;
        }
        if ($actor->hasRole(Role::SUPER_ADMIN)) {
            return true;
        }

        $authService = app(UserAuthorizationService::class);
        if ($this->filled('stores')) {
            $storeIds = $authService->parseStoreIds($this->input('stores'));
            if (! empty($storeIds) && ! empty(array_diff($storeIds, $authService->authorizedStoreIds($actor)))) {
                return false;
            }
        }

        if ($this->filled('role_id') && is_numeric($this->input('role_id'))) {
            $role = Role::withoutGlobalScope('tenant')->find((int) $this->input('role_id'));
            if ($role) {
                if (
                    in_array(strtolower((string) $role->name), [Role::SUPER_ADMIN, Role::ADMIN], true)
                    || (Schema::hasColumn('roles', 'is_system') && (bool) ($role->is_system ?? false) && ! (bool) ($role->is_system_preset ?? false))
                ) {
                    return false;
                }

                $resolver = app(RoleResolutionService::class);
                $isPreset = $resolver->hasPresetColumns() && (bool) ($role->is_system_preset ?? false);
                if (! $isPreset) {
                    if ($resolver->hasOwnershipColumns() && $role->owner_user_id !== null) {
                        if (! in_array((int) $role->owner_user_id, $resolver->resolveActorOwnerIds($actor), true)) {
                            return false;
                        }
                    } elseif (empty($role->tenant_id) || ! in_array($role->tenant_id, $authService->authorizedTenantIds($actor), true)) {
                        return false;
                    }
                }
            }
        }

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
        $rules['stores'] = [
            'required',
            function (string $attribute, mixed $value, \Closure $fail): void {
                $storeIds = app(UserAuthorizationService::class)->parseStoreIds($value);
                if (empty($storeIds)) {
                    $fail('At least one valid store must be selected.');

                    return;
                }
                $existingCount = Store::withoutGlobalScope('tenant')
                    ->whereIn('id', $storeIds)
                    ->count();
                if ($existingCount !== count($storeIds)) {
                    $fail("One or more selected {$attribute} are invalid.");
                }
            },
        ];
        $rules['custom_permissions'] = ['nullable', 'array', 'min:1'];

        return $rules;
    }
}
