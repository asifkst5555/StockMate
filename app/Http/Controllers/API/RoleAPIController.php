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

    public function index(Request $request): RoleCollection
    {
        $perPage = getPageSize($request);
        /** @var User $user */
        $user = Auth::user();
        $resolver = app(RoleResolutionService::class);

        // SEC-11: Do not expose global Super Admin, global Admin, or system presets in custom role list
        $allowedTenants = $this->authService->authorizedTenantIds($user);
        $actorOwnerIds = $resolver->resolveActorOwnerIds($user);
        $hasOwnership = $resolver->hasOwnershipColumns();

        $query = $this->roleRepository->withoutGlobalScope('tenant')
            ->whereNotIn('name', [Role::SUPER_ADMIN, Role::ADMIN]);

        if ($resolver->hasPresetColumns()) {
            $query->where(function ($q) {
                $q->where('is_system_preset', false)->orWhereNull('is_system_preset');
            });
        }

        if ($hasOwnership) {
            $query->where(function ($q) use ($actorOwnerIds, $allowedTenants) {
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
            $query->whereIn('tenant_id', $allowedTenants);
        }

        $roles = $query->paginate($perPage);

        RoleResource::usingWithCollection();

        return new RoleCollection($roles);
    }

    /**
     * P0-D: Return assignable active roles for user provisioning without deadlocking
     * lower-tier plans that disable custom role creation (roles_permission).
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

        if (! $hasCustomRolesFeature) {
            $presets = $resolver->ensureAssignableSystemPresets();
            $actorPermissions = $actor->hasRole([Role::SUPER_ADMIN, Role::ADMIN])
                ? null
                : $resolver->resolveEffectiveRole($actor)['permission_names'];

            $assignablePresets = $presets->filter(function (Role $role) use ($actorPermissions) {
                if ($actorPermissions === null) {
                    return true;
                }
                $rolePerms = $role->permissions->pluck('name')->all();

                return empty(array_diff($rolePerms, $actorPermissions));
            })->values();

            $payload = $assignablePresets->map(fn (Role $r) => [
                'type' => Role::JSON_API_TYPE,
                'id' => $r->id,
                'attributes' => [
                    'name' => $r->name,
                    'display_name' => $r->display_name ?? $r->name,
                    'is_active' => true,
                    'is_system_preset' => true,
                    'store_id' => null,
                ],
            ])->all();

            return response()->json([
                'data' => $payload,
                'meta' => [
                    'roles_permission_enabled' => false,
                    'requires_create_role_first' => false,
                    'mode' => 'system_presets',
                ],
            ]);
        }

        $allowedTenants = $this->authService->authorizedTenantIds($actor);
        $actorOwnerIds = $resolver->resolveActorOwnerIds($actor);
        $hasOwnership = $resolver->hasOwnershipColumns();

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

        $actorPermissions = $actor->hasRole([Role::SUPER_ADMIN, Role::ADMIN])
            ? null
            : $resolver->resolveEffectiveRole($actor)['permission_names'];

        $assignableRoles = $query->orderBy('id')->get()->filter(function (Role $role) use ($targetStoreIds, $actorPermissions, $hasOwnership) {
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

        $payload = $assignableRoles->map(fn (Role $r) => [
            'type' => Role::JSON_API_TYPE,
            'id' => $r->id,
            'attributes' => [
                'name' => $r->name,
                'display_name' => $r->display_name ?? $r->name,
                'is_active' => $hasOwnership ? (bool) ($r->is_active ?? true) : true,
                'is_system_preset' => false,
                'store_id' => $hasOwnership ? $r->store_id : null,
            ],
        ])->all();

        return response()->json([
            'data' => $payload,
            'meta' => [
                'roles_permission_enabled' => true,
                'requires_create_role_first' => count($payload) === 0,
                'mode' => 'custom_roles',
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
        $roleModel = Role::withoutGlobalScope('tenant')->findOrFail($role);
        try {
            $this->authService->assertRoleAccessibleByActor(Auth::user(), $roleModel, false);
        } catch (AuthorizationException $e) {
            return $this->sendError($e->getMessage(), 403);
        }

        return new RoleResource($roleModel);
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
