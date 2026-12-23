<?php

namespace App\Services;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use App\Models\UserStore;
use App\Services\Rbac\RoleResolutionService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission as SpatiePermission;

class UserAuthorizationService
{
    /**
     * Resolve all store IDs the authenticated actor is authorized to manage/assign.
     *
     * @return array<int, int>
     */
    public function authorizedStoreIds(User $actor): array
    {
        if ($actor->hasRole(Role::SUPER_ADMIN)) {
            return Store::pluck('id')->map(fn ($id) => (int) $id)->all();
        }

        if ($actor->hasRole(Role::ADMIN)) {
            $owned = Store::where('user_id', $actor->id)->pluck('id')->map(fn ($id) => (int) $id)->all();
            if (! empty($owned)) {
                return $owned;
            }
        }

        $assigned = UserStore::where('user_id', $actor->id)->pluck('store_id')->map(fn ($id) => (int) $id)->all();
        if (! empty($assigned)) {
            return $assigned;
        }

        if (! empty($actor->tenant_id)) {
            return Store::where('tenant_id', $actor->tenant_id)->pluck('id')->map(fn ($id) => (int) $id)->all();
        }

        return [];
    }

    /**
     * Resolve all tenant IDs belonging to the actor's authorized stores.
     *
     * @return array<int, string>
     */
    public function authorizedTenantIds(User $actor): array
    {
        $storeIds = $this->authorizedStoreIds($actor);
        $tenants = [];

        if (! empty($storeIds)) {
            $tenants = Store::whereIn('id', $storeIds)
                ->pluck('tenant_id')
                ->filter()
                ->unique()
                ->values()
                ->all();
        }

        if (empty($tenants) && ! empty($actor->tenant_id)) {
            $tenants = [$actor->tenant_id];
        }

        return $tenants;
    }

    /**
     * Normalize store IDs from comma-separated string or array into positive ints.
     *
     * @param  mixed  $stores
     * @return array<int, int>
     */
    public function parseStoreIds($stores): array
    {
        if (is_string($stores)) {
            $stores = explode(',', $stores);
        }

        if (! is_array($stores)) {
            return [];
        }

        return array_values(array_unique(array_filter(
            array_map(fn ($id) => is_numeric(trim((string) $id)) ? (int) trim((string) $id) : 0, $stores),
            fn ($id) => $id > 0
        )));
    }

    /**
     * Validate that every submitted store ID belongs to the actor's authorized stores.
     *
     * @param  mixed  $stores
     * @return array<int, int>
     *
     * @throws AuthorizationException
     */
    public function assertStoresAuthorized(User $actor, $stores): array
    {
        $storeIds = $this->parseStoreIds($stores);
        if (empty($storeIds)) {
            throw new AuthorizationException('At least one authorized store must be assigned.');
        }

        $allowedStoreIds = $this->authorizedStoreIds($actor);
        $unauthorized = array_diff($storeIds, $allowedStoreIds);

        if (! empty($unauthorized)) {
            throw new AuthorizationException('You are not authorized to assign one or more selected stores.');
        }

        return $storeIds;
    }

    /**
     * Ensure a tenant actor can only assign active, non-administrative roles belonging to their
     * authorized owner/store scope and never escalate beyond their own permissions.
     *
     * @param  array<int, int>  $targetStoreIds
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function assertRoleAssignableByTenantUser(User $actor, int $roleId, array $targetStoreIds = []): Role
    {
        $role = Role::withoutGlobalScope('tenant')->with('permissions')->find($roleId);

        if (! $role) {
            throw ValidationException::withMessages([
                'role_id' => ['The selected role does not exist.'],
            ]);
        }

        if (
            in_array(strtolower((string) $role->name), [Role::SUPER_ADMIN, Role::ADMIN], true)
            || (Schema::hasColumn('roles', 'is_system') && (bool) ($role->is_system ?? false) && ! (bool) ($role->is_system_preset ?? false))
        ) {
            throw new AuthorizationException('You are not authorized to assign administrative roles.');
        }

        $resolver = app(RoleResolutionService::class);
        if (! $resolver->isRoleActive($role)) {
            throw ValidationException::withMessages([
                'role_id' => ['The selected role is inactive or archived and cannot be assigned.'],
            ]);
        }

        if (! $actor->hasRole(Role::SUPER_ADMIN)) {
            $isPreset = $resolver->hasPresetColumns() && (bool) ($role->is_system_preset ?? false);

            if (! $isPreset) {
                $hasOwnershipCols = $resolver->hasOwnershipColumns();
                $allowedTenants = $this->authorizedTenantIds($actor);
                $actorOwnerIds = $resolver->resolveActorOwnerIds($actor);

                if ($hasOwnershipCols && $role->owner_user_id !== null) {
                    if (! in_array((int) $role->owner_user_id, $actorOwnerIds, true)) {
                        throw new AuthorizationException('You are not authorized to assign roles belonging to another account owner.');
                    }

                    if ($role->store_id !== null && ! empty($targetStoreIds)) {
                        foreach ($targetStoreIds as $sid) {
                            if ((int) $sid !== (int) $role->store_id) {
                                throw ValidationException::withMessages([
                                    'role_id' => ['A store-specific role cannot be assigned to users of another store.'],
                                ]);
                            }
                        }
                    } elseif ($role->store_id !== null && ! in_array((int) $role->store_id, $this->authorizedStoreIds($actor), true)) {
                        throw ValidationException::withMessages([
                            'role_id' => ['A store-specific role cannot be assigned from another store.'],
                        ]);
                    }
                } else {
                    if (empty($role->tenant_id) || ! in_array($role->tenant_id, $allowedTenants, true)) {
                        throw new AuthorizationException('You are not authorized to assign roles from another tenant.');
                    }

                    if (! empty($targetStoreIds)) {
                        $targetTenantIds = Store::withoutGlobalScope('tenant')
                            ->whereIn('id', $targetStoreIds)
                            ->pluck('tenant_id')
                            ->filter()
                            ->unique()
                            ->all();
                        if (count($targetTenantIds) !== 1 || $targetTenantIds[0] !== (string) $role->tenant_id) {
                            throw ValidationException::withMessages([
                                'role_id' => ['The selected store-scoped role is not compatible with the target store(s).'],
                            ]);
                        }
                    }
                }
            } else {
                // Predefined Store Role Templates (is_system_preset = true) are assignable across all plans
                if (
                    ($role->name === \App\Services\Rbac\RoleTemplateRegistry::PRESET_ADMIN
                        || ($role->template_key ?? null) === 'admin')
                    && ! $actor->hasRole([Role::SUPER_ADMIN, Role::ADMIN])
                ) {
                    throw new AuthorizationException('Only the Account Owner or Super Admin can assign the Admin role template.');
                }
            }

            if (! $actor->hasRole(Role::ADMIN)) {
                $actorPermissions = $resolver->resolveEffectiveRole($actor)['permission_names'];
                $rolePermissions = $role->permissions->pluck('name')->all();
                $extraPermissions = array_diff($rolePermissions, $actorPermissions);
                if (! empty($extraPermissions)) {
                    throw new AuthorizationException('You cannot assign a role with permissions you do not possess.');
                }
            }
        }

        return $role;
    }

    /**
     * Fetch a target user strictly within the actor's authorized tenant scope.
     *
     * @throws AuthorizationException
     */
    public function findAuthorizedTenantUserOrFail(User $actor, int $targetUserId): User
    {
        $target = User::withoutGlobalScope('tenant')->find($targetUserId);

        if (! $target) {
            abort(404, 'User not found.');
        }

        if ($actor->hasRole(Role::SUPER_ADMIN)) {
            return $target;
        }

        if ($target->hasRole(Role::SUPER_ADMIN)) {
            throw new AuthorizationException('You are not authorized to access Super Admin accounts.');
        }

        $allowedTenants = $this->authorizedTenantIds($actor);
        if (empty($target->tenant_id) || ! in_array($target->tenant_id, $allowedTenants, true)) {
            throw new AuthorizationException('You are not authorized to access users outside your store.');
        }

        return $target;
    }

    /**
     * Ensure the actor can edit, delete, toggle status, or reset password of the target tenant user.
     *
     * @throws AuthorizationException
     */
    public function assertCanMutateTenantUser(User $actor, User $target): void
    {
        if ((int) $actor->id === (int) $target->id) {
            throw new AuthorizationException(__('messages.error.user_cant_updated'));
        }

        if ($target->hasRole(Role::SUPER_ADMIN)) {
            throw new AuthorizationException('You are not authorized to modify Super Admin accounts.');
        }

        if (! $actor->hasRole(Role::SUPER_ADMIN) && $target->hasRole(Role::ADMIN)) {
            throw new AuthorizationException('You are not authorized to modify Store Admin accounts.');
        }
    }

    /**
     * Ensure a role belongs to the actor's authorized owners/tenants (and is not a protected system role).
     *
     * @throws AuthorizationException
     */
    public function assertRoleAccessibleByActor(User $actor, Role $role, bool $allowGlobalRead = false): void
    {
        if ($actor->hasRole(Role::SUPER_ADMIN)) {
            return;
        }

        if (strtolower((string) $role->name) === Role::SUPER_ADMIN) {
            throw new AuthorizationException('You are not authorized to access the Super Admin role.');
        }

        if (strtolower((string) $role->name) === Role::ADMIN) {
            throw new AuthorizationException('Admin role cannot be modified or deleted.');
        }

        $resolver = app(RoleResolutionService::class);
        if ($resolver->hasPresetColumns() && (bool) ($role->is_system_preset ?? false)) {
            if ($allowGlobalRead) {
                return;
            }
            throw new AuthorizationException('System preset roles cannot be modified or deleted.');
        }

        if ($resolver->hasOwnershipColumns() && $role->owner_user_id !== null) {
            $actorOwnerIds = $resolver->resolveActorOwnerIds($actor);
            if (! in_array((int) $role->owner_user_id, $actorOwnerIds, true)) {
                throw new AuthorizationException('You are not authorized to access roles belonging to another account owner.');
            }

            $authorizedStores = $this->authorizedStoreIds($actor);
            if ($role->store_id !== null) {
                if (! in_array((int) $role->store_id, $authorizedStores, true)) {
                    throw new AuthorizationException('You are not authorized to access roles belonging to another store.');
                }
            } elseif (! $resolver->canActorManageOwnerGlobalRoles($actor, (int) $role->owner_user_id, $authorizedStores)) {
                throw new AuthorizationException('Branch-restricted administrators cannot manage owner-global roles.');
            }

            return;
        }

        $allowedTenants = $this->authorizedTenantIds($actor);
        if (empty($role->tenant_id) || ! in_array($role->tenant_id, $allowedTenants, true)) {
            throw new AuthorizationException('You are not authorized to access roles belonging to another tenant.');
        }
    }

    /**
     * Protect Super Admin accounts against self-lockout and removal/deactivation of the last active Super Admin.
     *
     * @throws AuthorizationException
     */
    public function assertSuperAdminCanMutateTarget(User $actor, User $target, bool $isDeactivatingOrDeleting = true): void
    {
        if ((int) $actor->id === (int) $target->id && $isDeactivatingOrDeleting) {
            throw new AuthorizationException('You cannot delete or deactivate your own Super Admin account.');
        }

        if ($isDeactivatingOrDeleting && $target->hasRole(Role::SUPER_ADMIN) && (int) $target->status === 1) {
            $activeSuperAdmins = User::withoutGlobalScope('tenant')
                ->role(Role::SUPER_ADMIN)
                ->where('status', 1)
                ->count();

            if ($activeSuperAdmins <= 1) {
                throw new AuthorizationException('Cannot delete or deactivate the last active Super Admin account.');
            }
        }
    }

    /**
     * POST-01: Revoke all Sanctum personal access tokens and active DB sessions for a deactivated user.
     */
    public function revokeUserSessionsAndTokens(User $user): void
    {
        $user->tokens()->delete();

        if (Schema::hasTable('sessions')) {
            DB::table('sessions')->where('user_id', $user->id)->delete();
        }
    }

    /**
     * Revoke Sanctum tokens and active sessions for all users holding the given role.
     */
    public function revokeUsersHoldingRole(Role $role): void
    {
        $modelHasRolesTable = config('permission.table_names.model_has_roles', 'model_has_roles');
        $userIds = DB::table($modelHasRolesTable)
            ->where('role_id', $role->id)
            ->where('model_type', User::class)
            ->pluck('model_id')
            ->all();

        if (empty($userIds)) {
            return;
        }

        $users = User::withoutGlobalScope('tenant')->whereIn('id', $userIds)->get();
        foreach ($users as $user) {
            $this->revokeUserSessionsAndTokens($user);
        }
    }

    /**
     * P0-B: Validate that incoming permissions strictly form a flat non-empty list of live
     * web-guard permission IDs or canonical permission names. Nested payloads fail loudly (422).
     *
     * @param  array<int, mixed>  $permissions
     * @return Collection<int, SpatiePermission>
     *
     * @throws ValidationException
     */
    public function resolveAndValidateCanonicalPermissions(array $permissions): Collection
    {
        if (empty($permissions)) {
            throw ValidationException::withMessages([
                'permissions' => ['Please select at least one valid permission.'],
            ]);
        }

        $numericIds = [];
        $permNames = [];

        foreach ($permissions as $perm) {
            if (is_array($perm) || is_object($perm) || is_bool($perm) || $perm === null) {
                throw ValidationException::withMessages([
                    'permissions' => ['Nested or structured permission payloads are not allowed. Submit flat canonical permission IDs or names only.'],
                ]);
            }

            if (is_int($perm) || (is_string($perm) && ctype_digit(trim($perm)))) {
                $id = (int) $perm;
                if ($id <= 0) {
                    throw ValidationException::withMessages([
                        'permissions' => ['Permission IDs must be positive integers.'],
                    ]);
                }
                $numericIds[] = $id;
            } elseif (is_string($perm) && trim($perm) !== '') {
                $permNames[] = trim($perm);
            } else {
                throw ValidationException::withMessages([
                    'permissions' => ['Invalid permission identifier provided.'],
                ]);
            }
        }

        $numericIds = array_values(array_unique($numericIds));
        $permNames = array_values(array_unique($permNames));

        $resolved = SpatiePermission::query()
            ->where('guard_name', 'web')
            ->where(function ($query) use ($numericIds, $permNames) {
                if (! empty($numericIds)) {
                    $query->whereIn('id', $numericIds);
                }
                if (! empty($permNames)) {
                    if (empty($numericIds)) {
                        $query->whereIn('name', $permNames);
                    } else {
                        $query->orWhereIn('name', $permNames);
                    }
                }
            })
            ->orderBy('id')
            ->get();

        $resolvedIds = $resolved->pluck('id')->map(fn ($id) => (int) $id)->all();
        $resolvedNames = $resolved->pluck('name')->all();

        if (! empty(array_diff($numericIds, $resolvedIds)) || ! empty(array_diff($permNames, $resolvedNames))) {
            throw ValidationException::withMessages([
                'permissions' => ['One or more requested canonical permissions do not exist on the web guard.'],
            ]);
        }

        return $resolved->unique('id')->values();
    }

    /**
     * POST-02 / P0-B: Prevent role self-escalation, reserved system role name collision,
     * nested escalation payloads, and permission delegation above the actor's own permission ceiling.
     *
     * @param  array<int, mixed>  $permissions
     * @return Collection<int, SpatiePermission>
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function assertCanManageRolePermissions(
        User $actor,
        array $permissions,
        ?Role $targetRole = null,
        ?string $newName = null,
        ?int $targetStoreId = null
    ): Collection {
        $resolver = app(RoleResolutionService::class);

        if ($newName !== null) {
            $normalizedName = strtolower(trim($newName));
            if (in_array($normalizedName, \App\Services\Rbac\RoleTemplateRegistry::reservedRoleNames(), true)) {
                throw new AuthorizationException('Reserved system role names cannot be used.');
            }
        }

        if (
            $targetRole !== null
            && (
                in_array(strtolower((string) $targetRole->name), [Role::SUPER_ADMIN, Role::ADMIN], true)
                || (Schema::hasColumn('roles', 'is_system') && (bool) ($targetRole->is_system ?? false))
                || ($resolver->hasPresetColumns() && (bool) ($targetRole->is_system_preset ?? false))
            )
        ) {
            throw new AuthorizationException('Protected system roles cannot be modified.');
        }

        // Prevent any non-Super Admin from editing their own assigned role
        if (
            ! $actor->hasRole(Role::SUPER_ADMIN)
            && $targetRole !== null
            && $actor->roles()->withoutGlobalScope('tenant')->where('roles.id', $targetRole->id)->exists()
        ) {
            throw new AuthorizationException('You cannot modify your own assigned role.');
        }

        if ($targetStoreId !== null && ! $actor->hasRole(Role::SUPER_ADMIN)) {
            $this->assertStoresAuthorized($actor, [$targetStoreId]);
        } elseif ($targetStoreId === null && $resolver->hasOwnershipColumns() && ! $actor->hasRole([Role::SUPER_ADMIN, Role::ADMIN])) {
            $ownerId = $resolver->resolveOwnerUserIdForActor($actor, null);
            if ($ownerId === null || ! $resolver->canActorManageOwnerGlobalRoles($actor, $ownerId, $this->authorizedStoreIds($actor))) {
                throw new AuthorizationException('Branch-restricted administrators must scope custom roles to an authorized store.');
            }
        }

        $resolvedPermissions = $this->resolveAndValidateCanonicalPermissions($permissions);

        if ($actor->hasRole(Role::SUPER_ADMIN)) {
            return $resolvedPermissions;
        }

        // Account Owner (Role::ADMIN) may assign any valid live web-guard store permission;
        // subscription plan features continue bounding runtime access via PlanFeatureService.
        if ($actor->hasRole(Role::ADMIN)) {
            return $resolvedPermissions;
        }

        $resolvedNames = $resolvedPermissions->pluck('name')->all();

        // Decision 2B: edit_expenses opt-in on staff/manager roles requires explicit Account Owner authorization
        if (in_array('edit_expenses', $resolvedNames, true)) {
            throw new AuthorizationException('Granting edit_expenses requires explicit Account Owner authorization.');
        }

        // Enforce permission delegation ceiling against actor's own effective permissions
        $actorPermissions = $resolver->resolveEffectiveRole($actor)['permission_names'];
        $unauthorizedPermissions = array_diff($resolvedNames, $actorPermissions);
        if (! empty($unauthorizedPermissions)) {
            throw new AuthorizationException('You cannot grant permissions that you do not possess.');
        }

        return $resolvedPermissions;
    }
}
