<?php

namespace App\Services\Lifecycle\Handlers;

use App\Models\MultiTenant;
use App\Models\Plan;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use App\Models\UserStore;
use App\Services\Lifecycle\DependencyInspectorService;
use App\Services\Lifecycle\LifecycleAction;
use App\Services\Lifecycle\LifecycleResult;
use App\Services\PlanFeatureService;
use App\Services\Rbac\RbacAuditService;
use App\Services\StoreLimitService;
use App\Services\Subscription\SubscriptionQuotaService;
use App\Services\UserAuthorizationService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

class AccessAndTenantLifecycleHandler extends BaseLifecycleHandler
{
    public function __construct(
        DependencyInspectorService $inspector,
        PlanFeatureService $planFeatureService,
        private UserAuthorizationService $userAuthService,
        private StoreLimitService $storeLimitService,
        private SubscriptionQuotaService $quotaService
    ) {
        parent::__construct($inspector, $planFeatureService);
    }

    public function entityTypes(): array
    {
        return ['user', 'role', 'store', 'plan'];
    }

    public function resolveRecord(string $entityType, int|string $id, User $actor, bool $lockForUpdate = false): ?Model
    {
        $query = match ($entityType) {
            'user' => User::withoutGlobalScope('tenant')->whereKey($id),
            'role' => Role::withoutGlobalScope('tenant')->whereKey($id),
            'store' => Store::withoutGlobalScope('tenant')->whereKey($id),
            'plan' => Plan::query()->whereKey($id),
        };

        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        $record = $query->first();
        if (! $record) {
            return null;
        }

        if ($entityType === 'user') {
            return $this->userAuthService->findAuthorizedTenantUserOrFail($actor, (int) $record->id);
        }

        if ($entityType === 'role') {
            $this->userAuthService->assertRoleAccessibleByActor($actor, $record, false);
        }

        if ($entityType === 'store' && ! $actor->hasRole(Role::SUPER_ADMIN)) {
            if ((int) $record->user_id !== (int) $actor->id) {
                throw new AuthorizationException('Only the store owner or Super Admin can manage store lifecycle.');
            }
        }

        return $record;
    }

    public function authorize(string $entityType, Model $record, string $action, User $actor): void
    {
        if ($entityType === 'user') {
            /** @var User $target */
            $target = $record;
            if ($actor->hasRole(Role::SUPER_ADMIN)) {
                $this->userAuthService->assertSuperAdminCanMutateTarget($actor, $target, true);
            } else {
                $this->assertAnyPermission($actor, match ($action) {
                    'view' => ['view_users', 'manage_users'],
                    LifecycleAction::HARD_DELETE => ['delete_users', 'manage_users'],
                    default => ['edit_users', 'manage_users'],
                });
                $this->userAuthService->assertCanMutateTenantUser($actor, $target);
            }

            return;
        }

        if ($entityType === 'role') {
            $this->assertPlanFeature($actor, 'roles_permission');
            $this->assertAnyPermission($actor, match ($action) {
                'view' => ['view_roles', 'manage_roles'],
                LifecycleAction::HARD_DELETE => ['delete_roles', 'manage_roles'],
                default => ['edit_roles', 'manage_roles'],
            });
            $this->userAuthService->assertRoleAccessibleByActor($actor, $record, false);

            return;
        }

        if ($entityType === 'store') {
            if (! $actor->hasRole([Role::SUPER_ADMIN, Role::ADMIN])) {
                throw new AuthorizationException('Only Store Admin owners or Super Admin may manage store lifecycle.');
            }
            if (! $actor->hasRole(Role::SUPER_ADMIN) && (int) $record->user_id !== (int) $actor->id) {
                throw new AuthorizationException('Unauthorized access to this store.');
            }

            return;
        }

        if ($entityType === 'plan') {
            if (! $actor->hasRole(Role::SUPER_ADMIN)) {
                throw new AuthorizationException('Only Platform Super Admin can manage subscription plans.');
            }
        }
    }

    public function execute(string $entityType, Model $record, string $action, User $actor, array $payload = []): LifecycleResult
    {
        return match ($entityType) {
            'user' => $this->executeUser($record, $action, $actor, $payload),
            'role' => $this->executeRole($record, $action, $actor, $payload),
            'store' => $this->executeStore($record, $action, $actor, $payload),
            'plan' => $this->executePlan($record, $action, $actor, $payload),
        };
    }

    private function executeUser(User $target, string $action, User $actor, array $payload): LifecycleResult
    {
        $inspection = $this->inspect('user', $target, $actor);

        if ($action === LifecycleAction::HARD_DELETE) {
            if (! ($inspection['can_delete'] ?? false)) {
                return $this->blockedFromInspection($action, $inspection);
            }

            if (Schema::hasTable('user_stores')) {
                UserStore::where('user_id', $target->id)->delete();
            }
            $this->userAuthService->revokeUserSessionsAndTokens($target);
            $target->delete();

            return LifecycleResult::ok($action, 'User deleted permanently.');
        }

        if ($action === LifecycleAction::ARCHIVE) {
            if (! ($inspection['can_archive'] ?? false)) {
                return $this->blockedFromInspection($action, $inspection, 'User is already deactivated.');
            }

            $this->applyArchiveAttributes($target, $actor, true, $payload['reason'] ?? null, 'status');
            $this->userAuthService->revokeUserSessionsAndTokens($target);

            return LifecycleResult::ok($action, 'User account deactivated safely while preserving historical attribution.', [
                'record' => $target->fresh(),
            ]);
        }

        if ($action === LifecycleAction::RESTORE) {
            if (! ($inspection['can_restore'] ?? false)) {
                return $this->blockedFromInspection($action, $inspection, 'User account is already active.');
            }

            $this->applyArchiveAttributes($target, $actor, false, null, 'status');

            return LifecycleResult::ok($action, 'User account reactivated successfully.', [
                'record' => $target->fresh(),
            ]);
        }

        return LifecycleResult::blocked($action, "Unsupported action {$action} for user.", 'UNSUPPORTED_LIFECYCLE_ACTION', 422);
    }

    private function executeRole(Role $role, string $action, User $actor, array $payload): LifecycleResult
    {
        $inspection = $this->inspect('role', $role, $actor);

        if ($action === LifecycleAction::HARD_DELETE) {
            if (! ($inspection['can_delete'] ?? false)) {
                return $this->blockedFromInspection($action, $inspection);
            }

            if (class_exists(RbacAuditService::class)) {
                app(RbacAuditService::class)->log(
                    'role_deleted',
                    $actor,
                    (int) $role->id,
                    null,
                    $role->owner_user_id ? (int) $role->owner_user_id : null,
                    $role->store_id ? (int) $role->store_id : null,
                    $role->tenant_id,
                    ['name' => $role->name]
                );
            }

            $role->delete();
            app(PermissionRegistrar::class)->forgetCachedPermissions();

            return LifecycleResult::ok($action, 'Role deleted permanently.');
        }

        if ($action === LifecycleAction::ARCHIVE) {
            if (! ($inspection['can_archive'] ?? false)) {
                return $this->blockedFromInspection($action, $inspection, 'Role cannot be archived or is already archived.');
            }

            $updates = ['is_active' => false, 'archived_at' => now()];
            if (Schema::hasColumn('roles', 'deactivated_at')) {
                $updates['deactivated_at'] = now();
            }
            if (Schema::hasColumn('roles', 'deactivated_by')) {
                $updates['deactivated_by'] = $actor->id;
            }
            $role->forceFill($updates)->save();
            app(PermissionRegistrar::class)->forgetCachedPermissions();

            return LifecycleResult::ok($action, 'Role archived successfully.', ['record' => $role->fresh()]);
        }

        if ($action === LifecycleAction::RESTORE) {
            if (! ($inspection['can_restore'] ?? false)) {
                return $this->blockedFromInspection($action, $inspection, 'Role is already active.');
            }

            $updates = ['is_active' => true, 'archived_at' => null];
            if (Schema::hasColumn('roles', 'deactivated_at')) {
                $updates['deactivated_at'] = null;
            }
            if (Schema::hasColumn('roles', 'deactivated_by')) {
                $updates['deactivated_by'] = null;
            }
            $role->forceFill($updates)->save();
            app(PermissionRegistrar::class)->forgetCachedPermissions();

            return LifecycleResult::ok($action, 'Role restored successfully.', ['record' => $role->fresh()]);
        }

        return LifecycleResult::blocked($action, "Unsupported action {$action} for role.", 'UNSUPPORTED_LIFECYCLE_ACTION', 422);
    }

    private function executeStore(Store $store, string $action, User $actor, array $payload): LifecycleResult
    {
        $inspection = $this->inspect('store', $store, $actor);

        if ($action === LifecycleAction::HARD_DELETE) {
            if ($actor->tenant_id && (string) $actor->tenant_id === (string) $store->tenant_id) {
                return LifecycleResult::blocked(
                    $action,
                    __('messages.error.cannot_delete_active_store'),
                    'CANNOT_DELETE_ACTIVE_STORE',
                    422,
                    $inspection['dependencies'] ?? [],
                    'archive',
                    $inspection
                );
            }

            if (! ($inspection['can_delete'] ?? false)) {
                return $this->blockedFromInspection($action, $inspection);
            }

            $tenant = MultiTenant::where('id', $store->tenant_id)
                ->where('store_id', $store->id)
                ->first();

            $store->delete();
            if ($tenant) {
                $tenant->deleteDatabaseIfExists();
                $tenant->unsetEventDispatcher();
                $tenant->forceDelete();
            }

            return LifecycleResult::ok($action, 'Empty store deleted permanently.');
        }

        if ($action === LifecycleAction::ARCHIVE) {
            if (! ($inspection['can_archive'] ?? false)) {
                return $this->blockedFromInspection($action, $inspection, 'Store is already deactivated.');
            }

            if ($actor->tenant_id && (string) $actor->tenant_id === (string) $store->tenant_id) {
                return LifecycleResult::blocked(
                    $action,
                    'Switch to another active store before deactivating your currently selected store.',
                    'CANNOT_ARCHIVE_ACTIVE_STORE',
                    422,
                    $inspection['dependencies'] ?? [],
                    null,
                    $inspection
                );
            }

            $this->applyArchiveAttributes($store, $actor, true, $payload['reason'] ?? null, 'status');

            return LifecycleResult::ok($action, 'Store deactivated safely while preserving all historical data.', [
                'record' => $store->fresh(),
            ]);
        }

        if ($action === LifecycleAction::RESTORE) {
            if (! ($inspection['can_restore'] ?? false)) {
                return $this->blockedFromInspection($action, $inspection, 'Store is already active.');
            }

            $owner = User::withoutGlobalScope('tenant')->find($store->user_id);
            if ($owner && ! $actor->hasRole(Role::SUPER_ADMIN)) {
                $limit = $this->storeLimitService->getStoreLimitSummary($owner);
                if (! ($limit['can_create_store'] ?? true)) {
                    return LifecycleResult::blocked(
                        $action,
                        'Store limit reached for your current subscription plan.',
                        'STORE_LIMIT_REACHED',
                        403
                    );
                }
                $this->quotaService->assertCanCreate($owner, SubscriptionQuotaService::RESOURCE_STORES);
            }

            $this->applyArchiveAttributes($store, $actor, false, null, 'status');

            return LifecycleResult::ok($action, 'Store reactivated successfully.', [
                'record' => $store->fresh(),
            ]);
        }

        return LifecycleResult::blocked($action, "Unsupported action {$action} for store.", 'UNSUPPORTED_LIFECYCLE_ACTION', 422);
    }

    private function executePlan(Plan $plan, string $action, User $actor, array $payload): LifecycleResult
    {
        return $this->handleGenericMasterLifecycle(
            entityType: 'plan',
            record: $plan,
            action: $action,
            actor: $actor,
            payload: $payload,
            flagColumn: 'is_active',
            hardDeleteCallback: function (Plan $lockedPlan) {
                $lockedPlan->limits()?->delete();
                $lockedPlan->planFeature()?->delete();
                $lockedPlan->delete();
            }
        );
    }
}
