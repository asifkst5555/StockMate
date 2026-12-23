<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\AppBaseController;
use App\Http\Requests\CreateRoleRequest;
use App\Http\Requests\UpdateRoleRequest;
use App\Http\Resources\RoleCollection;
use App\Http\Resources\RoleResource;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use App\Models\UserStore;
use App\Repositories\RoleRepository;
use App\Services\Rbac\RbacAuditService;
use App\Services\Rbac\RoleResolutionService;
use App\Services\UserAuthorizationService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

class RoleAPIController extends AppBaseController
{
    /**
     * @var RoleRepository
     */
    private $roleRepository;

    /**
     * @var UserAuthorizationService
     */
    private $authService;

    public function __construct(RoleRepository $roleRepository, UserAuthorizationService $authService)
    {
        $this->roleRepository = $roleRepository;
        $this->authService = $authService;
    }

    /**
     * Compute assigned user counts strictly within the actor's authorized tenant scope
     * (prevents cross-tenant user count leakage on shared global templates).
     *
     * @param  array<int, int>  $roleIds
     * @return array<int, int>
     */
    private function getScopedRoleUserCounts(User $actor, array $roleIds): array
    {
        if (empty($roleIds)) {
            return [];
        }

        $modelHasRolesTable = config('permission.table_names.model_has_roles', 'model_has_roles');
        $query = DB::table($modelHasRolesTable . ' as mhr')
            ->join('users as u', 'u.id', '=', 'mhr.model_id')
            ->where('mhr.model_type', User::class)
            ->whereIn('mhr.role_id', $roleIds);

        if (! $actor->hasRole(Role::SUPER_ADMIN)) {
            $allowedTenants = $this->authService->authorizedTenantIds($actor);
            if (empty($allowedTenants)) {
                return [];
            }
            $query->whereIn('u.tenant_id', $allowedTenants);
        }

        return $query->select('mhr.role_id', DB::raw('COUNT(DISTINCT u.id) as cnt'))
            ->groupBy('mhr.role_id')
            ->pluck('cnt', 'mhr.role_id')
            ->map(fn ($cnt) => (int) $cnt)
            ->all();
    }

    public function index(Request $request): RoleCollection
    {
        $perPage = getPageSize($request);
        /** @var User $user */
        $user = Auth::user();
        $resolver = app(RoleResolutionService::class);
        $resolver->ensureAssignableSystemPresets();

        // SEC-11: Never expose Super Admin or root Account Owner role (`admin`), while listing
        // Store-level predefined role templates alongside the actor's authorized custom roles.
        $allowedTenants = $this->authService->authorizedTenantIds($user);
        $actorOwnerIds = $resolver->resolveActorOwnerIds($user);
        $hasOwnership = $resolver->hasOwnershipColumns();
        $hasPreset = $resolver->hasPresetColumns();

        $query = $this->roleRepository->withoutGlobalScope('tenant')
            ->with('permissions')
            ->whereNotIn('name', [Role::SUPER_ADMIN, Role::ADMIN]);

        $query->where(function ($scopeQuery) use ($hasOwnership, $hasPreset, $actorOwnerIds, $allowedTenants) {
            if ($hasPreset) {
                $scopeQuery->where('is_system_preset', true);
            }

            $customBranch = function ($custom) use ($hasOwnership, $actorOwnerIds, $allowedTenants) {
                if ($hasOwnership) {
                    $custom->where(function ($q) use ($actorOwnerIds, $allowedTenants) {
                        if (! empty($actorOwnerIds)) {
                            $q->whereIn('owner_user_id', $actorOwnerIds);
                        }
                        if (! empty($allowedTenants)) {
                            $q->orWhere(function ($legacy) use ($allowedTenants) {
                                $legacy->whereNull('owner_user_id')
                                    ->whereIn('tenant_id', $allowedTenants);
                            });
                        }
                    });
                } else {
                    $custom->whereIn('tenant_id', $allowedTenants);
                }
            };

            if ($hasPreset) {
                $scopeQuery->orWhere(function ($q) use ($customBranch) {
                    $q->where(function ($nonPreset) {
                        $nonPreset->where('is_system_preset', false)->orWhereNull('is_system_preset');
                    });
                    $customBranch($q);
                });
            } else {
                $customBranch($scopeQuery);
            }
        });

        if ($hasPreset) {
            $query->orderByDesc('is_system_preset');
        }
        $query->orderBy('id', 'asc');

        $roles = $query->paginate($perPage);
        $collection = $roles->getCollection();
        $roleIds = $collection->pluck('id')->map(fn ($id) => (int) $id)->all();
        $userCounts = $this->getScopedRoleUserCounts($user, $roleIds);
        $collection->each(function (Role $role) use ($userCounts) {
            $role->scoped_users_count = $userCounts[(int) $role->id] ?? 0;
        });

        RoleResource::usingWithCollection();

        return new RoleCollection($roles);
    }

    /**
     * P0-D / Phase 2-4: Return all eligible predefined Store-level role templates plus active
     * authorized custom roles for role-first user provisioning across every plan tier.
     */
    public function assignable(Request $request): JsonResponse
    {
        /** @var User $actor */
        $actor = Auth::user();
        $resolver = app(RoleResolutionService::class);
        $planFeatureService = app(\App\Services\PlanFeatureService::class);
        $hasCustomRolesFeature = $actor->hasRole(Role::SUPER_ADMIN)
            || $planFeatureService->hasFeature($actor, 'roles_permission');

        $targetStoreIds = [];
        if ($request->filled('store_id')) {
            try {
                $targetStoreIds = $this->authService->assertStoresAuthorized($actor, [$request->input('store_id')]);
            } catch (AuthorizationException $e) {
                return $this->sendError($e->getMessage(), 403);
            }
        } elseif ($request->filled('stores')) {
            try {
                $targetStoreIds = $this->authService->assertStoresAuthorized($actor, $request->input('stores'));
            } catch (AuthorizationException $e) {
                return $this->sendError($e->getMessage(), 403);
            }
        }

        $presets = $resolver->ensureAssignableSystemPresets();
        $isOwnerOrSuper = $actor->hasRole([Role::SUPER_ADMIN, Role::ADMIN]);
        $actorPermissions = $isOwnerOrSuper
            ? null
            : $resolver->resolveEffectiveRole($actor)['permission_names'];

        $assignablePresets = $presets->filter(function (Role $role) use ($isOwnerOrSuper, $actorPermissions) {
            if (
                ($role->name === \App\Services\Rbac\RoleTemplateRegistry::PRESET_ADMIN
                    || ($role->template_key ?? null) === 'admin')
                && ! $isOwnerOrSuper
            ) {
                return false;
            }

            if ($actorPermissions === null) {
                return true;
            }
            $rolePerms = $role->permissions->pluck('name')->all();

            return empty(array_diff($rolePerms, $actorPermissions));
        })->values();

        $assignableCustomRoles = collect();
        $hasOwnership = $resolver->hasOwnershipColumns();

        if ($hasCustomRolesFeature) {
            $allowedTenants = $this->authService->authorizedTenantIds($actor);
            $actorOwnerIds = $resolver->resolveActorOwnerIds($actor);

            $query = Role::withoutGlobalScope('tenant')
                ->with('permissions')
                ->whereNotIn('name', [Role::SUPER_ADMIN, Role::ADMIN]);

            if ($resolver->hasPresetColumns()) {
                $query->where(function ($q) {
                    $q->where('is_system_preset', false)->orWhereNull('is_system_preset');
                });
            }

            if ($hasOwnership) {
                $query->where('is_active', true)->whereNull('archived_at');
                $query->where(function ($q) use ($actorOwnerIds, $allowedTenants) {
                    if (! empty($actorOwnerIds)) {
                        $q->whereIn('owner_user_id', $actorOwnerIds);
                    }
                    if (! empty($allowedTenants)) {
                        $q->orWhere(function ($legacy) use ($allowedTenants) {
                            $legacy->whereNull('owner_user_id')->whereIn('tenant_id', $allowedTenants);
                        });
                    }
                });
            } else {
                $query->whereIn('tenant_id', $allowedTenants);
            }

            $assignableCustomRoles = $query->orderBy('id')->get()->filter(function (Role $role) use ($targetStoreIds, $actorPermissions, $hasOwnership) {
                if ($hasOwnership && $role->store_id !== null && ! empty($targetStoreIds)) {
                    foreach ($targetStoreIds as $sid) {
                        if ((int) $sid !== (int) $role->store_id) {
                            return false;
                        }
                    }
                }

                if ($actorPermissions !== null) {
                    $rolePerms = $role->permissions->pluck('name')->all();
                    if (! empty(array_diff($rolePerms, $actorPermissions))) {
                        return false;
                    }
                }

                return true;
            })->values();
        }

        $combined = $assignablePresets->concat($assignableCustomRoles)->values();
        $userCounts = $this->getScopedRoleUserCounts(
            $actor,
            $combined->pluck('id')->map(fn ($id) => (int) $id)->all()
        );

        $payload = $combined->map(function (Role $r) use ($hasOwnership, $userCounts) {
            $isPreset = (bool) ($r->is_system_preset ?? false);
            $templateMeta = \App\Services\Rbac\RoleTemplateRegistry::getTemplateMeta((string) $r->name);
            $perms = $r->permissions ?? collect();

            return [
                'type' => Role::JSON_API_TYPE,
                'id' => $r->id,
                'attributes' => [
                    'name' => $r->name,
                    'display_name' => $r->display_name ?: ($templateMeta['display_name'] ?? $r->name),
                    'description' => $templateMeta['description'] ?? ($r->is_customized ? 'Customized store role.' : 'Custom store role.'),
                    'template_key' => $r->template_key ?? ($templateMeta['template_key'] ?? null),
                    'is_admin_template' => (bool) ($templateMeta['is_admin_template'] ?? false),
                    'is_customized' => (bool) ($r->is_customized ?? false),
                    'is_active' => $hasOwnership ? (bool) ($r->is_active ?? true) : true,
                    'is_system_preset' => $isPreset,
                    'store_id' => $isPreset ? null : ($hasOwnership ? $r->store_id : null),
                    'users_count' => $userCounts[(int) $r->id] ?? 0,
                    'permission_names' => $perms->pluck('name')->values()->all(),
                    'permission_ids' => $perms->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
                    'permission_groups' => \App\Services\Rbac\RoleTemplateRegistry::groupPermissions($perms),
                ],
            ];
        })->all();

        $canCustomizePermissions = $actor->hasRole(Role::SUPER_ADMIN)
            || ($hasCustomRolesFeature && ($actor->hasRole(Role::ADMIN) || $actor->hasAnyPermission(['create_roles', 'manage_roles'])));

        return response()->json([
            'data' => $payload,
            'meta' => [
                'roles_permission_enabled' => $hasCustomRolesFeature,
                'can_customize_permissions' => $canCustomizePermissions,
                'requires_create_role_first' => count($payload) === 0,
                'mode' => $hasCustomRolesFeature ? 'templates_and_custom' : 'system_presets',
            ],
        ]);
    }

    public function store(CreateRoleRequest $request)
    {
        /** @var User $actor */
        $actor = Auth::user();
        $input = $request->only(['name', 'permissions', 'store_id']);
        $storeId = isset($input['store_id']) && $input['store_id'] !== '' ? (int) $input['store_id'] : null;

        try {
            $resolvedPermissions = $this->authService->assertCanManageRolePermissions(
                $actor,
                (array) ($input['permissions'] ?? []),
                null,
                $input['name'] ?? null,
                $storeId
            );
        } catch (AuthorizationException $e) {
            return $this->sendError($e->getMessage(), 403);
        }

        $resolver = app(RoleResolutionService::class);
        if ($resolver->hasOwnershipColumns()) {
            $input['owner_user_id'] = $resolver->resolveOwnerUserIdForActor($actor, $storeId);
            $input['store_id'] = $storeId;
            if ($storeId !== null) {
                $storeTenantId = Store::withoutGlobalScope('tenant')->whereKey($storeId)->value('tenant_id');
                if ($storeTenantId) {
                    $input['tenant_id'] = $storeTenantId;
                }
            }
        }
        $input['resolved_permissions'] = $resolvedPermissions->pluck('id')->all();

        $role = $this->roleRepository->storeRole($input);

        return new RoleResource($role);
    }

    public function show($role)
    {
        /** @var User $actor */
        $actor = Auth::user();
        $roleModel = Role::withoutGlobalScope('tenant')->with('permissions')->findOrFail($role);
        try {
            $this->authService->assertRoleAccessibleByActor($actor, $roleModel, true);
        } catch (AuthorizationException $e) {
            return $this->sendError($e->getMessage(), 403);
        }

        $counts = $this->getScopedRoleUserCounts($actor, [(int) $roleModel->id]);
        $roleModel->scoped_users_count = $counts[(int) $roleModel->id] ?? 0;

        return new RoleResource($roleModel);
    }

    /**
     * Clone an accessible predefined role template or custom role into an editable custom role.
     */
    public function clone(Request $request, $role)
    {
        /** @var User $actor */
        $actor = Auth::user();
        $source = Role::withoutGlobalScope('tenant')->with('permissions')->findOrFail($role);

        try {
            $this->authService->assertRoleAccessibleByActor($actor, $source, true);
            if (
                ($source->name === \App\Services\Rbac\RoleTemplateRegistry::PRESET_ADMIN
                    || ($source->template_key ?? null) === 'admin')
                && ! $actor->hasRole([Role::SUPER_ADMIN, Role::ADMIN])
            ) {
                throw new AuthorizationException('Only the Account Owner or Super Admin can clone the Admin role template.');
            }
        } catch (AuthorizationException $e) {
            return $this->sendError($e->getMessage(), 403);
        }

        $name = trim((string) $request->input('name', ''));
        if ($name === '') {
            $baseLabel = $source->display_name ?: $source->name;
            $name = mb_substr($baseLabel . ' Custom', 0, 50);
        }
        $request->validate([
            'name' => 'nullable|string|max:50',
            'permissions' => 'nullable|array|min:1',
            'store_id' => 'nullable|integer|exists:stores,id',
        ]);

        $storeId = $request->filled('store_id') ? (int) $request->input('store_id') : ($source->store_id ? (int) $source->store_id : null);
        $requestedPerms = $request->input('permissions');
        if (empty($requestedPerms)) {
            // Custom roles/clones never receive delete_products by default unless explicitly requested
            $requestedPerms = $source->permissions
                ->reject(fn ($p) => $p->name === 'delete_products')
                ->pluck('id')
                ->all();
            if (empty($requestedPerms)) {
                $requestedPerms = $source->permissions->pluck('id')->all();
            }
        }

        try {
            $resolvedPermissions = $this->authService->assertCanManageRolePermissions(
                $actor,
                (array) $requestedPerms,
                null,
                $name,
                $storeId
            );
        } catch (AuthorizationException $e) {
            return $this->sendError($e->getMessage(), 403);
        }

        $resolver = app(RoleResolutionService::class);
        $input = [
            'name' => $name,
            'template_key' => $source->template_key ?? null,
            'is_customized' => true,
            'is_system' => false,
            'is_system_preset' => false,
            'resolved_permissions' => $resolvedPermissions->pluck('id')->all(),
        ];

        if ($resolver->hasOwnershipColumns()) {
            $input['owner_user_id'] = $resolver->resolveOwnerUserIdForActor($actor, $storeId);
            $input['store_id'] = $storeId;
            if ($storeId !== null) {
                $storeTenantId = Store::withoutGlobalScope('tenant')->whereKey($storeId)->value('tenant_id');
                if ($storeTenantId) {
                    $input['tenant_id'] = $storeTenantId;
                }
            }
        }

        $clonedRole = $this->roleRepository->storeRole($input);
        $clonedRole->scoped_users_count = 0;

        return new RoleResource($clonedRole);
    }

    /**
     * @return RoleResource|JsonResponse
     */
    public function update(UpdateRoleRequest $request, $role)
    {
        /** @var User $actor */
        $actor = Auth::user();
        $roleModel = Role::withoutGlobalScope('tenant')->findOrFail($role);
        $input = $request->only(['name', 'permissions', 'store_id']);
        $storeId = array_key_exists('store_id', $input)
            ? ($input['store_id'] !== null && $input['store_id'] !== '' ? (int) $input['store_id'] : null)
            : ($roleModel->store_id !== null ? (int) $roleModel->store_id : null);

        try {
            $this->authService->assertRoleAccessibleByActor($actor, $roleModel, false);
            $resolvedPermissions = $this->authService->assertCanManageRolePermissions(
                $actor,
                (array) ($input['permissions'] ?? []),
                $roleModel,
                $input['name'] ?? null,
                $storeId
            );
        } catch (AuthorizationException $e) {
            return $this->sendError($e->getMessage(), 403);
        }

        $resolver = app(RoleResolutionService::class);
        if ($resolver->hasOwnershipColumns() && array_key_exists('store_id', $input)) {
            $input['store_id'] = $storeId;
        }
        $input['resolved_permissions'] = $resolvedPermissions->pluck('id')->all();

        $updatedRole = $this->roleRepository->updateRole($input, $roleModel->id);
        $this->authService->revokeUsersHoldingRole($roleModel);

        return new RoleResource($updatedRole);
    }

    public function destroy($id): JsonResponse
    {
        /** @var Role $role */
        $role = Role::withoutGlobalScope('tenant')->findOrFail($id);

        try {
            $this->authService->assertRoleAccessibleByActor(Auth::user(), $role, false);
        } catch (AuthorizationException $e) {
            return $this->sendError($e->getMessage(), 403);
        }

        if (
            in_array(strtolower((string) $role->name), [Role::SUPER_ADMIN, Role::ADMIN], true)
            || (Schema::hasColumn('roles', 'is_system') && (bool) ($role->is_system ?? false))
            || (Schema::hasColumn('roles', 'is_system_preset') && (bool) ($role->is_system_preset ?? false))
        ) {
            return $this->sendError('Protected system roles cannot be deleted.', 403);
        }

        $modelHasRolesTable = config('permission.table_names.model_has_roles', 'model_has_roles');
        $assignedUsersCount = DB::table($modelHasRolesTable)
            ->where('role_id', $role->id)
            ->count();

        if ($assignedUsersCount > 0) {
            return $this->sendError(__('messages.error.role_cant_delete', ['role' => $role->display_name]));
        }

        app(RbacAuditService::class)->log(
            'role_deleted',
            Auth::user(),
            (int) $role->id,
            null,
            $role->owner_user_id ? (int) $role->owner_user_id : null,
            $role->store_id ? (int) $role->store_id : null,
            $role->tenant_id,
            ['name' => $role->name]
        );

        $role->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $this->sendSuccess('Role deleted successfully');
    }
}
