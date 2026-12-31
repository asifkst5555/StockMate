<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\AppBaseController;
use App\Http\Requests\CreateUserRequest;
use App\Http\Requests\UpdateChangePasswordRequest;
use App\Http\Requests\UpdateChangeUserPasswordRequest;
use App\Http\Requests\UpdateUserProfileRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Http\Resources\UserCollection;
use App\Http\Resources\UserResource;
use App\Models\POSRegister;
use App\Models\Role;
use App\Models\Store;
use App\Models\Subscription;
use App\Models\User;
use App\Models\UserStore;
use App\Repositories\UserRepository;
use App\Services\UserAuthorizationService;
use Carbon\Carbon;
use Exception;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * Class UserAPIController
 */
class UserAPIController extends AppBaseController
{
    /** @var UserRepository */
    private $userRepository;

    /** @var UserAuthorizationService */
    private $authService;

    public function __construct(UserRepository $userRepository, UserAuthorizationService $authService)
    {
        $this->userRepository = $userRepository;
        $this->authService = $authService;
    }

    public function index(Request $request): UserCollection
    {
        $perPage = getPageSize($request);
        $users = $this->userRepository->getUsers($perPage);
        UserResource::usingWithCollection();

        return new UserCollection($users);
    }

    public function store(CreateUserRequest $request)
    {
        /** @var User $actor */
        $actor = Auth::user();
        $input = $request->only([
            'first_name',
            'last_name',
            'email',
            'phone',
            'region',
            'password',
            'role_id',
            'stores',
            'image',
        ]);

        try {
            if (! isset($input['role_id']) || $input['role_id'] === '' || ! is_numeric($input['role_id'])) {
                return $this->sendError('A valid non-administrative role is required.', 422);
            }
            if ($actor) {
                app(\App\Services\Subscription\SubscriptionQuotaService::class)->assertCanCreate(
                    $actor,
                    \App\Services\Subscription\SubscriptionQuotaService::RESOURCE_USERS
                );
            }
            $authorizedStoreIds = $this->authService->assertStoresAuthorized($actor, $input['stores'] ?? []);
            $selectedRole = $this->authService->assertRoleAssignableByTenantUser($actor, (int) $input['role_id'], $authorizedStoreIds);
            if ($request->filled('custom_permissions')) {
                $input['custom_role_spec'] = $this->resolveUserCustomRoleSpec(
                    $actor,
                    $selectedRole,
                    (array) $request->input('custom_permissions'),
                    $authorizedStoreIds,
                    trim(($input['first_name'] ?? '') . ' ' . ($input['last_name'] ?? ''))
                );
            }
            $input['stores'] = $authorizedStoreIds;
        } catch (AuthorizationException $e) {
            return $this->sendError($e->getMessage(), 403);
        }

        $user = $this->userRepository->storeUser($input);

        app(\App\Services\NotificationService::class)->notify([
            'tenant_id' => $actor?->tenant_id ?? $user->tenant_id,
            'category' => \App\Models\SystemNotification::CATEGORY_USERS,
            'event_type' => 'user_created',
            'priority' => \App\Models\SystemNotification::PRIORITY_NORMAL,
            'title' => 'New User Added',
            'message' => sprintf('%s (%s) was added to the workspace.', trim($user->first_name . ' ' . $user->last_name), $user->email),
            'action_url' => '/user/users',
            'entity_type' => 'user',
            'entity_id' => $user->id,
            'required_permission' => 'manage_users',
        ]);

        return new UserResource($user);
    }

    public function show($id)
    {
        try {
            $user = $this->authService->findAuthorizedTenantUserOrFail(Auth::user(), (int) $id);
        } catch (AuthorizationException $e) {
            return $this->sendError($e->getMessage(), 403);
        }

        return new UserResource($user);
    }

    /**
     * @return UserResource|JsonResponse
     */
    public function update(UpdateUserRequest $request, $user)
    {
        /** @var User $actor */
        $actor = Auth::user();

        try {
            $target = $this->authService->findAuthorizedTenantUserOrFail($actor, (int) $user);
            $this->authService->assertCanMutateTenantUser($actor, $target);

            $input = $request->only([
                'first_name',
                'last_name',
                'email',
                'phone',
                'region',
                'role_id',
                'stores',
                'image',
            ]);

            $authorizedStoreIds = $this->authService->assertStoresAuthorized($actor, $input['stores'] ?? []);
            $selectedRole = null;
            if (array_key_exists('role_id', $input)) {
                if (! is_numeric($input['role_id']) || (int) $input['role_id'] <= 0) {
                    throw ValidationException::withMessages([
                        'role_id' => ['A valid active role is required.'],
                    ]);
                }
                $selectedRole = $this->authService->assertRoleAssignableByTenantUser($actor, (int) $input['role_id'], $authorizedStoreIds);
            } else {
                // Ensure existing role remains compatible with any newly assigned stores
                $existingEffective = app(\App\Services\Rbac\RoleResolutionService::class)->resolveEffectiveRole($target);
                if (! $existingEffective['has_role']) {
                    throw ValidationException::withMessages([
                        'role_id' => ['A valid active role must be assigned to this user.'],
                    ]);
                }
                $selectedRole = $this->authService->assertRoleAssignableByTenantUser($actor, (int) $existingEffective['role']->id, $authorizedStoreIds);
            }
            if ($request->filled('custom_permissions') && $selectedRole) {
                $input['custom_role_spec'] = $this->resolveUserCustomRoleSpec(
                    $actor,
                    $selectedRole,
                    (array) $request->input('custom_permissions'),
                    $authorizedStoreIds,
                    trim(($input['first_name'] ?? $target->first_name) . ' ' . ($input['last_name'] ?? $target->last_name))
                );
            }
            $input['stores'] = $authorizedStoreIds;
        } catch (AuthorizationException $e) {
            return $this->sendError($e->getMessage(), 403);
        }

        $updatedUser = $this->userRepository->updateUser($input, $target->id);

        return new UserResource($updatedUser);
    }

    /**
     * Validate customized permissions for a newly provisioned or updated user without
     * ever mutating the underlying predefined role template.
     *
     * @param  array<int, mixed>  $requestedPermissions
     * @param  array<int, int>  $authorizedStoreIds
     */
    private function resolveUserCustomRoleSpec(
        User $actor,
        Role $baseRole,
        array $requestedPermissions,
        array $authorizedStoreIds,
        string $userDisplayName
    ): ?array {
        $planFeatureService = app(\App\Services\PlanFeatureService::class);
        $hasCustomRolesFeature = $actor->hasRole(Role::SUPER_ADMIN)
            || $planFeatureService->hasFeature($actor, 'roles_permission');
        $canCustomize = $actor->hasRole(Role::SUPER_ADMIN)
            || ($hasCustomRolesFeature && ($actor->hasRole(Role::ADMIN) || $actor->hasAnyPermission(['create_roles', 'manage_roles'])));

        if (! $canCustomize) {
            throw new AuthorizationException('You are not authorized to customize role permissions.');
        }

        $targetStoreId = count($authorizedStoreIds) === 1 ? (int) $authorizedStoreIds[0] : null;
        $resolvedPerms = $this->authService->assertCanManageRolePermissions(
            $actor,
            $requestedPermissions,
            null,
            null,
            $targetStoreId
        );

        $requestedIds = $resolvedPerms->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all();
        $baseIds = $baseRole->permissions()->pluck('permissions.id')->map(fn ($id) => (int) $id)->sort()->values()->all();

        // If submitted permissions are identical to the selected role's granular set, reuse base role directly
        $baseGranularIds = $baseRole->permissions()
            ->where('permissions.name', 'not like', 'manage_%')
            ->pluck('permissions.id')
            ->map(fn ($id) => (int) $id)
            ->sort()
            ->values()
            ->all();

        if ($requestedIds === $baseIds || $requestedIds === $baseGranularIds) {
            return null;
        }

        $resolver = app(\App\Services\Rbac\RoleResolutionService::class);
        $baseTitle = $baseRole->display_name ?: $baseRole->name;
        $shortUser = trim($userDisplayName) !== '' ? trim($userDisplayName) : 'Staff';
        $customName = mb_substr($baseTitle . ' - ' . $shortUser, 0, 42) . ' #' . \Illuminate\Support\Str::lower(\Illuminate\Support\Str::random(4));

        $ownerUserId = $resolver->resolveOwnerUserIdForActor($actor, $targetStoreId);
        $storeTenantId = $targetStoreId
            ? Store::withoutGlobalScope('tenant')->whereKey($targetStoreId)->value('tenant_id')
            : $actor->tenant_id;

        return [
            'name' => $customName,
            'template_key' => $baseRole->template_key ?: null,
            'owner_user_id' => $ownerUserId,
            'store_id' => $targetStoreId,
            'tenant_id' => $storeTenantId,
            'permission_ids' => $requestedIds,
        ];
    }

    public function destroy($user): JsonResponse
    {
        /** @var User $actor */
        $actor = Auth::user();

        try {
            $target = $this->authService->findAuthorizedTenantUserOrFail($actor, (int) $user);
            $this->authService->assertCanMutateTenantUser($actor, $target);
        } catch (AuthorizationException $e) {
            return $this->sendError($e->getMessage(), 403);
        }

        return app(\App\Services\Lifecycle\LifecycleOrchestratorService::class)
            ->execute(
                'user',
                $target->id,
                \App\Services\Lifecycle\LifecycleAction::HARD_DELETE,
                $actor
            )
            ->toJsonResponse();
    }

    public function editProfile(): UserResource
    {
        $user = Auth::user();

        return new UserResource($user);
    }

    public function updateProfile(UpdateUserProfileRequest $request): UserResource
    {
        // SEC-04: Explicit allowlist prevents mass assignment of tenant_id, status, password, email_verified_at, or role_id
        $input = $request->only(['first_name', 'last_name', 'email', 'phone', 'image']);
        $updateUser = $this->userRepository->updateUserProfile($input);

        return new UserResource($updateUser);
    }

    public function changePassword(UpdateChangePasswordRequest $request): JsonResponse
    {
        $input = $request->only(['current_password', 'new_password', 'confirm_password']);
        try {
            $this->userRepository->updatePassword($input);

            return $this->sendSuccess(__('messages.success.password_updated'));
        } catch (Exception $e) {
            return $this->sendError($e->getMessage());
        }
    }

    public function changeUserPassword(UpdateChangeUserPasswordRequest $request): JsonResponse
    {
        /** @var User $actor */
        $actor = Auth::user();
        $input = $request->only(['user_id', 'password', 'confirm_password']);

        try {
            $target = $this->authService->findAuthorizedTenantUserOrFail($actor, (int) $input['user_id']);
            if ($actor->hasRole(Role::SUPER_ADMIN)) {
                if ((int) $actor->id === (int) $target->id || $target->hasRole(Role::SUPER_ADMIN)) {
                    throw new AuthorizationException(__('messages.error.user_cant_updated'));
                }
            } else {
                $this->authService->assertCanMutateTenantUser($actor, $target);
            }

            $this->userRepository->updateUserPassword($input);

            return $this->sendSuccess(__('messages.success.password_updated'));
        } catch (AuthorizationException $e) {
            return $this->sendError($e->getMessage(), 403);
        } catch (Exception $e) {
            return $this->sendError($e->getMessage());
        }
    }

    public function updateLanguage(Request $request): JsonResponse
    {
        $language = $request->get('language');
        $user = Auth::user();
        $user->update([
            'language' => $language,
        ]);

        return $this->sendResponse($user->language, 'Language Updated Successfully');
    }

    public function config(Request $request)
    {
        $user = Auth::user();
        $roleResolutionService = app(\App\Services\Rbac\RoleResolutionService::class);

        $checkSubscription = false;
        $storeModal = false;
        $isSuperAdmin = true;
        $isSubUser = false;

        $userMutated = false;

        if (!$user->hasRole(Role::SUPER_ADMIN)) {
            $isSuperAdmin = false;
            if ($user->hasRole(Role::ADMIN) && $user->subscriptions->count() > 0) {
                $activeSubscription = Subscription::where('user_id', $user->id)->where('status', Subscription::ACTIVE)->first();
                if (!empty($activeSubscription)) {
                    $checkSubscription = $activeSubscription->end_date <= Carbon::now();
                }
            } else {
                $isSubUser = true;
                $store = ! empty($user->tenant_id) ? Store::where('tenant_id', $user->tenant_id)->first() : null;
                if ($store) {
                    $activeSubscription = Subscription::where('user_id', $store->user_id)->where('status', Subscription::ACTIVE)->first();
                    if (!empty($activeSubscription)) {
                        $checkSubscription = $activeSubscription->end_date <= Carbon::now();
                    }
                }
                $assignedRolesExist = $user->roles()->withoutGlobalScope('tenant')->exists();
                if ($assignedRolesExist) {
                    $userActiveStore = ! empty($user->tenant_id)
                        ? Store::where('tenant_id', $user->tenant_id)->where('status', 1)->first()
                        : null;
                    $userStoreAvailable = $userActiveStore ? UserStore::where('user_id', $user->id)->where('store_id', $userActiveStore->id)->first() : null;
                    if (!empty($userStoreAvailable)) {
                        $storeModal = false;
                    } else {
                        $userStores = UserStore::where('user_id', $user->id)->get();
                        if ($userStores->count() > 0) {
                            foreach ($userStores as $userStore) {
                                if ($userStore->store && $userStore->store->status == 1) {
                                    $storeModal = false;
                                    $user->update([
                                        'tenant_id' => $userStore->store->tenant_id
                                    ]);
                                    $userMutated = true;
                                    break;
                                } else {
                                    $userStore->delete();
                                    $storeModal = true;
                                }
                            }
                        } else {
                            $storeModal = true;
                        }
                    }
                }
            }
        }

        $effectiveUser = $userMutated ? $user->fresh() : $user;
        $resolvedRole = $effectiveUser->resolveEffectiveRoleCached();
        $roleNames = $resolvedRole['role_names'];
        $hasRole = $resolvedRole['has_role'];
        $userPermissions = $resolvedRole['permission_names'];

        $planFeatureService = app(\App\Services\PlanFeatureService::class);
        $restrictedPermissions = $planFeatureService->getRestrictedPermissions($effectiveUser);
        if (! empty($restrictedPermissions)) {
            $userPermissions = array_values(array_diff($userPermissions, $restrictedPermissions));
        }
        $effectiveEntitlements = $planFeatureService->getEffectiveEntitlements($effectiveUser);

        $aiAccess = app(\App\Services\AI\Security\AiUserAccessService::class)->resolveEffectiveAccess($effectiveUser);
        $effectiveEntitlements['ai_copilot'] = ($effectiveEntitlements['ai_copilot'] ?? false) && $aiAccess['copilot_enabled'];
        $effectiveEntitlements['ai_voice'] = ($effectiveEntitlements['ai_voice'] ?? false) && $aiAccess['voice_enabled'];
        $effectiveEntitlements['ai_actions'] = ($effectiveEntitlements['ai_actions'] ?? false) && $aiAccess['actions_enabled'];
        $effectiveEntitlements['ai_custom_instructions'] = ($effectiveEntitlements['ai_custom_instructions'] ?? false) && $aiAccess['custom_instructions_enabled'];

        $composerFile = file_get_contents(base_path('composer.json'));
        $composerData = json_decode($composerFile, true);
        $currentVersion = isset($composerData['version']) ? $composerData['version'] : '';
        $dateFormat = getSettingValue('date_format');

        $openRegister = POSRegister::where('user_id', Auth::id())
            ->whereNull('closed_at')
            ->exists();

        $storeLimitSummary = $user->hasRole(Role::ADMIN)
            ? app(\App\Services\StoreLimitService::class)->getStoreLimitSummary($user)
            : null;
        $isAccountOwner = ! $isSuperAdmin
            && $user->hasRole(Role::ADMIN)
            && (int) app(\App\Services\Subscription\SubscriptionOwnershipResolver::class)->resolveSubscriptionOwnerId($user) === (int) $user->id;

        return $this->sendResponse([
            'store_name' => getActiveStoreName(),
            'permissions' => $userPermissions,
            'roles' => $roleNames,
            'role' => $roleNames[0] ?? null,
            'has_role' => $hasRole,
            'role_status' => $resolvedRole['role_status'],
            'role_block_reason' => $resolvedRole['block_reason'],
            'resolved_from' => $resolvedRole['resolved_from'],
            'entitlements' => $effectiveEntitlements,
            'ai_access' => [
                'copilot_enabled' => $aiAccess['copilot_enabled'],
                'voice_enabled' => $aiAccess['voice_enabled'],
                'actions_enabled' => $aiAccess['actions_enabled'],
                'custom_instructions_enabled' => $aiAccess['custom_instructions_enabled'],
                'can_edit_store_settings' => $aiAccess['can_edit_store_settings'],
                'can_manage_user_access' => $aiAccess['can_manage_user_access'],
                'allowed_capabilities' => $aiAccess['allowed_capabilities'],
                'allowed_tools' => $aiAccess['allowed_tools'],
                'report_access' => $aiAccess['report_access'],
            ],
            'version' => $currentVersion,
            'date_format' => $dateFormat,
            'store_modal' => $storeModal,
            'is_super_admin' => $isSuperAdmin,
            'is_sub_user' => $isSubUser,
            'is_account_owner' => $isAccountOwner,
            'is_expired' => $checkSubscription,
            'no_of_stores' => $storeLimitSummary ? $storeLimitSummary['effective_store_limit'] : 0,
            'plan_store_limit' => $storeLimitSummary['plan_store_limit'] ?? 0,
            'store_limit_override' => $storeLimitSummary['store_limit_override'] ?? null,
            'is_unlimited_stores' => $storeLimitSummary['is_unlimited'] ?? false,
            'active_store_count' => $storeLimitSummary['active_store_count'] ?? 0,
            'total_store_count' => $storeLimitSummary['total_store_count'] ?? 0,
            'remaining_store_slots' => $storeLimitSummary['remaining_store_slots'] ?? 0,
            'is_version' => getSadminSettingValue('show_version_on_footer'),
            'is_currency_right' => getSettingValue('is_currency_right'),
            'open_register' => $openRegister ? false : true,
        ], 'Config retrieved successfully.');
    }

    public function statusUpdate($user_id): JsonResponse
    {
        /** @var User $actor */
        $actor = Auth::user();

        try {
            $user = $this->authService->findAuthorizedTenantUserOrFail($actor, (int) $user_id);
            $this->authService->assertCanMutateTenantUser($actor, $user);
        } catch (AuthorizationException $e) {
            return $this->sendError($e->getMessage(), 403);
        }

        $user->status = $user->status == 1 ? 0 : 1;
        $user->save();

        if ((int) $user->status === 0) {
            $this->authService->revokeUserSessionsAndTokens($user);
        }

        return $this->sendSuccess(__('messages.success.status_updated'));
    }
}
