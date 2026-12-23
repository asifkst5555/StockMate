<?php

namespace App\Services\Lifecycle\Handlers;

use App\Models\Role;
use App\Models\User;
use App\Services\Lifecycle\Contracts\EntityLifecycleHandlerInterface;
use App\Services\Lifecycle\DependencyInspectorService;
use App\Services\Lifecycle\LifecycleAction;
use App\Services\Lifecycle\LifecycleResult;
use App\Services\PlanFeatureService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

abstract class BaseLifecycleHandler implements EntityLifecycleHandlerInterface
{
    public function __construct(
        protected DependencyInspectorService $inspector,
        protected PlanFeatureService $planFeatureService
    ) {
    }

    public function inspect(string $entityType, Model $record, User $actor): array
    {
        return $this->inspector->inspect($entityType, $record);
    }

    protected function resolveTenantScopedQuery(string $modelClass, int|string $id, User $actor, bool $lockForUpdate = false, bool $tenantScoped = true): Builder
    {
        $query = $modelClass::withoutGlobalScope('tenant')->whereKey($id);

        if ($tenantScoped && ! $actor->hasRole(Role::SUPER_ADMIN)) {
            $query->where('tenant_id', $actor->tenant_id);
        }

        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        return $query;
    }

    protected function assertAnyPermission(User $actor, array $permissions): void
    {
        if ($actor->hasRole([Role::SUPER_ADMIN, Role::ADMIN])) {
            return;
        }

        foreach ($permissions as $permission) {
            if ($actor->can($permission)) {
                return;
            }
        }

        throw new AuthorizationException('User does not have the right permission.');
    }

    protected function assertPlanFeature(User $actor, string $featureKey): void
    {
        if ($actor->hasRole(Role::SUPER_ADMIN)) {
            return;
        }

        if (! $this->planFeatureService->hasFeature($actor, $featureKey)) {
            throw new AuthorizationException('Your current subscription plan does not include access to this feature.');
        }
    }

    protected function applyArchiveAttributes(Model $record, User $actor, bool $archive, ?string $reason = null, string $flagColumn = 'is_active'): void
    {
        $table = $record->getTable();
        $updates = [$flagColumn => ! $archive];

        if (Schema::hasColumn($table, 'archived_at')) {
            $updates['archived_at'] = $archive ? now() : null;
        }
        if (Schema::hasColumn($table, 'archived_by')) {
            $updates['archived_by'] = $archive ? $actor->id : null;
        }
        if (Schema::hasColumn($table, 'archive_reason')) {
            $updates['archive_reason'] = $archive && $reason !== null ? mb_substr(trim($reason), 0, 500) : null;
        }

        $record->forceFill($updates)->save();
    }

    protected function blockedFromInspection(string $action, array $inspection, ?string $overrideMessage = null): LifecycleResult
    {
        return LifecycleResult::blocked(
            action: $action,
            message: $overrideMessage ?: ($inspection['blocking_reason'] ?? "Cannot perform {$action} on this record."),
            errorCode: ($inspection['recommended_action'] ?? null) === 'archive'
                ? 'RECORD_REFERENCED_ARCHIVE_RECOMMENDED'
                : 'LIFECYCLE_ACTION_BLOCKED',
            statusCode: 422,
            dependencies: $inspection['dependencies'] ?? [],
            recommendedAction: $inspection['recommended_action'] ?? null,
            flags: $inspection
        );
    }

    protected function handleGenericMasterLifecycle(
        string $entityType,
        Model $record,
        string $action,
        User $actor,
        array $payload,
        string $flagColumn = 'is_active',
        ?callable $hardDeleteCallback = null,
        ?callable $beforeRestoreCallback = null
    ): LifecycleResult {
        $inspection = $this->inspect($entityType, $record, $actor);

        if ($action === LifecycleAction::HARD_DELETE) {
            if (! ($inspection['can_delete'] ?? false)) {
                return $this->blockedFromInspection($action, $inspection);
            }

            if ($hardDeleteCallback) {
                $hardDeleteCallback($record);
            } else {
                $record->delete();
            }

            return LifecycleResult::ok($action, ucfirst(str_replace('_', ' ', $entityType)) . ' deleted permanently.');
        }

        if ($action === LifecycleAction::ARCHIVE) {
            if (! ($inspection['can_archive'] ?? false)) {
                return $this->blockedFromInspection($action, $inspection, 'Record is already archived or protected from archiving.');
            }

            $this->applyArchiveAttributes($record, $actor, true, $payload['reason'] ?? null, $flagColumn);

            return LifecycleResult::ok(
                $action,
                ucfirst(str_replace('_', ' ', $entityType)) . ' archived successfully.',
                ['record' => $record->fresh()]
            );
        }

        if ($action === LifecycleAction::RESTORE) {
            if (! ($inspection['can_restore'] ?? false)) {
                return $this->blockedFromInspection($action, $inspection, 'Record is already active.');
            }

            if ($beforeRestoreCallback) {
                $beforeRestoreCallback($record, $actor);
            }

            $this->applyArchiveAttributes($record, $actor, false, null, $flagColumn);

            return LifecycleResult::ok(
                $action,
                ucfirst(str_replace('_', ' ', $entityType)) . ' restored successfully.',
                ['record' => $record->fresh()]
            );
        }

        return LifecycleResult::blocked($action, "Action {$action} is not supported for {$entityType}.", 'UNSUPPORTED_LIFECYCLE_ACTION', 422);
    }
}
