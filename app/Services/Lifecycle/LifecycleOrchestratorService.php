<?php

namespace App\Services\Lifecycle;

use App\Models\LifecycleApprovalRequest;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use App\Services\Lifecycle\Contracts\EntityLifecycleHandlerInterface;
use App\Services\PlanFeatureService;
use App\Services\ProfitCalculationService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

class LifecycleOrchestratorService
{
    /** @var array<string, EntityLifecycleHandlerInterface> */
    private array $handlers = [];

    public function __construct(
        private DependencyInspectorService $inspector,
        private LifecycleAuditService $auditService,
        private ApprovalWorkflowService $approvalService,
        private PlanFeatureService $planFeatureService,
        iterable $handlers = []
    ) {
        foreach ($handlers as $handler) {
            $this->registerHandler($handler);
        }
    }

    public function registerHandler(EntityLifecycleHandlerInterface $handler): void
    {
        foreach ($handler->entityTypes() as $type) {
            $this->handlers[$type] = $handler;
        }
    }

    public function hasHandler(string $entityType): bool
    {
        return isset($this->handlers[$entityType]);
    }

    public function eligibility(string $entityType, int|string $id, User $actor): LifecycleResult
    {
        $handler = $this->resolveHandler($entityType);
        $record = $handler->resolveRecord($entityType, $id, $actor);
        if (! $record) {
            throw new ModelNotFoundException("Record not found.");
        }

        $handler->authorize($entityType, $record, 'view', $actor);
        $inspection = $handler->inspect($entityType, $record, $actor);

        return LifecycleResult::ok('eligibility', 'Lifecycle eligibility retrieved.', [
            'entity_type' => $entityType,
            'entity_id' => $record->getKey(),
            'can_delete' => (bool) ($inspection['can_delete'] ?? false),
            'can_archive' => (bool) ($inspection['can_archive'] ?? false),
            'can_restore' => (bool) ($inspection['can_restore'] ?? false),
            'can_void' => (bool) ($inspection['can_void'] ?? false),
            'can_reverse' => (bool) ($inspection['can_reverse'] ?? false),
            'recommended_action' => $inspection['recommended_action'] ?? null,
            'blocking_reason' => $inspection['blocking_reason'] ?? null,
            'dependencies' => $inspection['dependencies'] ?? [],
            'requires_approval_for_reverse' => $this->approvalService->requiresApproval($entityType, $record, LifecycleAction::REVERSE, $actor),
        ]);
    }

    public function execute(
        string $entityType,
        int|string $id,
        string $action,
        User $actor,
        array $payload = [],
        bool $bypassApprovalGate = false,
        ?LifecycleApprovalRequest $approvedRequest = null
    ): LifecycleResult {
        if (! in_array($action, LifecycleAction::ALL, true)) {
            throw new UnprocessableEntityHttpException("Unsupported lifecycle action: {$action}");
        }

        $handler = $this->resolveHandler($entityType);
        $record = $handler->resolveRecord($entityType, $id, $actor);
        if (! $record) {
            throw new ModelNotFoundException('Record not found.');
        }

        $handler->authorize($entityType, $record, $action, $actor);

        if (in_array($action, [LifecycleAction::VOID, LifecycleAction::REVERSE], true)
            && config('lifecycle.require_reason_for_void_reverse', true)
        ) {
            $reason = trim((string) ($payload['reason'] ?? ''));
            if ($reason === '' && empty($payload['allow_empty_reason'])) {
                return LifecycleResult::blocked(
                    action: $action,
                    message: 'A reason is required to void or reverse a transaction.',
                    errorCode: 'REASON_REQUIRED',
                    statusCode: 422
                );
            }
        }

        // Maker-checker gate before executing sensitive action
        if (! $bypassApprovalGate && $this->approvalService->requiresApproval($entityType, $record, $action, $actor, $payload)) {
            $flagKey = match ($action) {
                LifecycleAction::HARD_DELETE => 'can_delete',
                LifecycleAction::ARCHIVE => 'can_archive',
                LifecycleAction::RESTORE => 'can_restore',
                LifecycleAction::VOID => 'can_void',
                LifecycleAction::REVERSE => 'can_reverse',
                default => null,
            };

            $lock = Cache::lock($this->recordLockKey($entityType, $record->getKey()), 15);
            if (! $lock->get()) {
                return LifecycleResult::blocked(
                    action: $action,
                    message: 'Another lifecycle operation is currently in progress for this record. Please retry.',
                    errorCode: 'LIFECYCLE_LOCK_CONFLICT',
                    statusCode: 409
                );
            }

            try {
                DB::beginTransaction();
                // Always lock the target entity first to serialize concurrent Maker requests reliably.
                $lockedRecord = $handler->resolveRecord($entityType, $record->getKey(), $actor, true);
                if (! $lockedRecord) {
                    throw new ModelNotFoundException('Record not found.');
                }

                $inspection = $handler->inspect($entityType, $lockedRecord, $actor);
                if ($flagKey !== null && ! (bool) ($inspection[$flagKey] ?? false)) {
                    DB::rollBack();

                    return LifecycleResult::blocked(
                        action: $action,
                        message: $inspection['blocking_reason'] ?? "Action {$action} is not eligible for this record.",
                        errorCode: 'LIFECYCLE_ACTION_NOT_ELIGIBLE',
                        statusCode: 422,
                        dependencies: $inspection['dependencies'] ?? [],
                        recommendedAction: $inspection['recommended_action'] ?? null,
                        flags: $inspection
                    );
                }

                $approval = $this->approvalService->createRequest($entityType, $lockedRecord, $action, $actor, $payload);
                $this->auditService->record(
                    entityType: $entityType,
                    entityId: $lockedRecord->getKey(),
                    action: 'approval_requested',
                    actor: $actor,
                    tenantId: $lockedRecord->tenant_id ?? $actor->tenant_id,
                    storeId: $approval->store_id,
                    entityReference: $approval->entity_reference,
                    reason: $approval->reason,
                    beforeValues: $this->snapshotModel($lockedRecord),
                    afterValues: ['requested_action' => $action, 'status' => $approval->status],
                    approvalRequestId: $approval->id,
                    record: $lockedRecord
                );
                DB::commit();

                return LifecycleResult::pendingApproval(
                    action: $action,
                    message: 'Operation submitted for supervisor approval.',
                    approvalRequestId: $approval->id,
                    data: ['entity_type' => $entityType, 'entity_id' => $lockedRecord->getKey()]
                );
            } catch (\Throwable $e) {
                DB::rollBack();
                throw $e;
            } finally {
                optional($lock)->release();
            }
        }

        $lock = Cache::lock($this->recordLockKey($entityType, $record->getKey()), 15);
        if (! $lock->get()) {
            return LifecycleResult::blocked(
                action: $action,
                message: 'Another lifecycle operation is currently in progress for this record. Please retry.',
                errorCode: 'LIFECYCLE_LOCK_CONFLICT',
                statusCode: 409
            );
        }

        try {
            $tenantIdForCache = $record->tenant_id ?? $actor->tenant_id;

            $result = DB::transaction(function () use ($handler, $entityType, $record, $action, $actor, $payload, $approvedRequest) {
                $lockedRecord = $handler->resolveRecord($entityType, $record->getKey(), $actor, true) ?? $record;
                $before = $this->snapshotModel($lockedRecord);

                $execResult = $handler->execute($entityType, $lockedRecord, $action, $actor, $payload);

                if (! $execResult->success) {
                    return $execResult;
                }

                $after = $execResult->data['after_snapshot'] ?? ($action === LifecycleAction::HARD_DELETE ? null : $this->snapshotModel($lockedRecord->fresh() ?? $lockedRecord));
                $relatedIds = $execResult->data['related_transaction_ids'] ?? null;
                $storeId = $execResult->data['store_id'] ?? $approvedRequest?->store_id ?? $this->auditService->resolveStoreId(
                    $lockedRecord->tenant_id ?? $actor->tenant_id,
                    $lockedRecord,
                    $actor
                );

                $audit = $this->auditService->record(
                    entityType: $entityType,
                    entityId: $lockedRecord->getKey(),
                    action: $action,
                    actor: $actor,
                    tenantId: $lockedRecord->tenant_id ?? $actor->tenant_id,
                    storeId: $storeId,
                    entityReference: $this->resolveEntityRef($lockedRecord),
                    reason: isset($payload['reason']) ? (string) $payload['reason'] : null,
                    beforeValues: $before,
                    afterValues: $after,
                    relatedTransactionIds: $relatedIds,
                    approvalRequestId: $approvedRequest?->id,
                    approvedBy: $approvedRequest?->reviewer,
                    record: $lockedRecord
                );

                return new LifecycleResult(
                    success: true,
                    statusCode: $execResult->statusCode,
                    action: $execResult->action,
                    message: $execResult->message,
                    data: $execResult->data,
                    auditLogId: $audit?->id,
                    approvalRequestId: $approvedRequest?->id,
                );
            });

            if ($result->success) {
                ProfitCalculationService::invalidateCacheForTenant($tenantIdForCache ? (string) $tenantIdForCache : null);
            }

            return $result;
        } catch (ModelNotFoundException|HttpExceptionInterface|AuthorizationException $e) {
            throw $e;
        } finally {
            optional($lock)->release();
        }
    }

    public function approveRequest(int $approvalRequestId, User $reviewer, ?string $note = null): LifecycleResult
    {
        if (! Schema::hasTable('lifecycle_approval_requests')) {
            throw new ModelNotFoundException('Approval request table is not initialized.');
        }

        $meta = LifecycleApprovalRequest::whereKey($approvalRequestId)->firstOrFail();

        // Enforce RBAC and tenant checks on metadata before acquiring record locks.
        $isAdminOrSuper = $reviewer->hasRole([Role::SUPER_ADMIN, Role::ADMIN]);
        if (! $isAdminOrSuper && ! $reviewer->can('approve_sensitive_operations')) {
            throw new AuthorizationException('You do not have permission to approve or reject sensitive lifecycle operations.');
        }
        if (! $reviewer->hasRole(Role::SUPER_ADMIN) && (string) $meta->tenant_id !== (string) $reviewer->tenant_id) {
            throw new AuthorizationException('Cross-tenant approval actions are forbidden.');
        }

        $lock = Cache::lock($this->recordLockKey($meta->entity_type, $meta->entity_id), 15);
        if (! $lock->get()) {
            return LifecycleResult::blocked(
                action: $meta->action,
                message: 'Another lifecycle operation is currently in progress for this record. Please retry.',
                errorCode: 'LIFECYCLE_LOCK_CONFLICT',
                statusCode: 409
            );
        }

        try {
            DB::beginTransaction();

            // Consistent lock order across execute() and approveRequest():
            // 1. Cache record lock -> 2. Target entity row lock -> 3. Approval request row lock.
            $handler = $this->resolveHandler($meta->entity_type);
            $lockedRecord = $handler->resolveRecord($meta->entity_type, $meta->entity_id, $reviewer, true);
            $req = LifecycleApprovalRequest::whereKey($approvalRequestId)->lockForUpdate()->firstOrFail();

            if (
                $req->status === LifecycleApprovalRequest::STATUS_PENDING
                && $req->expires_at
                && $req->expires_at->isPast()
            ) {
                $req->update(['status' => LifecycleApprovalRequest::STATUS_EXPIRED]);
                DB::commit();

                return LifecycleResult::blocked(
                    action: $req->action,
                    message: 'Approval request has expired. Please submit a new request.',
                    errorCode: 'APPROVAL_EXPIRED',
                    statusCode: 409
                );
            }

            $this->approvalService->assertCanReview($req, $reviewer);

            if (! $lockedRecord) {
                throw new ModelNotFoundException('Target record no longer exists.');
            }

            $handler->authorize($req->entity_type, $lockedRecord, $req->action, $reviewer);
            $this->approvalService->assertTargetStateUnchanged($req, $lockedRecord);

            $before = $this->snapshotModel($lockedRecord);
            $payload = is_array($req->payload_json) ? $req->payload_json : [];
            $payload['reason'] = $req->reason;

            $execResult = $handler->execute($req->entity_type, $lockedRecord, $req->action, $reviewer, $payload);
            if (! $execResult->success) {
                DB::rollBack();

                return $execResult;
            }

            $after = $execResult->data['after_snapshot']
                ?? ($req->action === LifecycleAction::HARD_DELETE ? null : $this->snapshotModel($lockedRecord->fresh() ?? $lockedRecord));
            $relatedIds = $execResult->data['related_transaction_ids'] ?? null;
            $storeId = $execResult->data['store_id']
                ?? $req->store_id
                ?? $this->auditService->resolveStoreId($req->tenant_id, $lockedRecord, $reviewer);
            $correlationId = $this->auditService->resolveCorrelationId();
            $reviewedRole = implode(',', $reviewer->resolveEffectiveRoleCached()['role_names'] ?? []);

            $req->update([
                'status' => LifecycleApprovalRequest::STATUS_APPROVED,
                'store_id' => $storeId,
                'reviewed_by' => $reviewer->id,
                'reviewed_role' => $reviewedRole ?: null,
                'review_note' => $note ? mb_substr(trim($note), 0, 500) : null,
                'reviewed_at' => now(),
            ]);
            $req->setRelation('reviewer', $reviewer);

            $this->auditService->record(
                entityType: $req->entity_type,
                entityId: $req->entity_id,
                action: 'approval_approved',
                actor: $reviewer,
                tenantId: $req->tenant_id,
                storeId: $storeId,
                entityReference: $req->entity_reference,
                reason: $note ?: $req->reason,
                afterValues: ['approval_request_id' => $req->id, 'approved_action' => $req->action],
                approvalRequestId: $req->id,
                approvedBy: $reviewer,
                correlationId: $correlationId,
                record: $lockedRecord
            );

            $audit = $this->auditService->record(
                entityType: $req->entity_type,
                entityId: $lockedRecord->getKey(),
                action: $req->action,
                actor: $reviewer,
                tenantId: $req->tenant_id ?? $lockedRecord->tenant_id ?? $reviewer->tenant_id,
                storeId: $storeId,
                entityReference: $this->resolveEntityRef($lockedRecord),
                reason: $req->reason,
                beforeValues: $before,
                afterValues: $after,
                relatedTransactionIds: $relatedIds,
                approvalRequestId: $req->id,
                approvedBy: $reviewer,
                correlationId: $correlationId,
                record: $lockedRecord
            );

            DB::commit();

            $tenantIdForCache = $req->tenant_id ?? $lockedRecord->tenant_id ?? $reviewer->tenant_id;
            ProfitCalculationService::invalidateCacheForTenant($tenantIdForCache ? (string) $tenantIdForCache : null);

            return new LifecycleResult(
                success: true,
                statusCode: $execResult->statusCode,
                action: $execResult->action,
                message: $execResult->message,
                data: $execResult->data,
                auditLogId: $audit?->id,
                approvalRequestId: $req->id,
            );
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        } finally {
            optional($lock)->release();
        }
    }

    public function rejectRequest(int $approvalRequestId, User $reviewer, string $note): LifecycleApprovalRequest
    {
        try {
            DB::beginTransaction();

            $req = LifecycleApprovalRequest::whereKey($approvalRequestId)->lockForUpdate()->firstOrFail();

            if (
                $req->status === LifecycleApprovalRequest::STATUS_PENDING
                && $req->expires_at
                && $req->expires_at->isPast()
            ) {
                $req->update(['status' => LifecycleApprovalRequest::STATUS_EXPIRED]);
                DB::commit();

                throw new \Symfony\Component\HttpKernel\Exception\ConflictHttpException('Approval request has expired. Please submit a new request.');
            }

            $this->approvalService->assertCanReview($req, $reviewer);

            $record = null;
            if ($this->hasHandler($req->entity_type)) {
                $record = $this->resolveHandler($req->entity_type)->resolveRecord($req->entity_type, $req->entity_id, $reviewer);
            }
            $storeId = $req->store_id ?? $this->auditService->resolveStoreId($req->tenant_id, $record, $reviewer);

            $req->update([
                'status' => LifecycleApprovalRequest::STATUS_REJECTED,
                'store_id' => $storeId,
                'reviewed_by' => $reviewer->id,
                'reviewed_role' => implode(',', $reviewer->resolveEffectiveRoleCached()['role_names'] ?? []),
                'review_note' => mb_substr(trim($note), 0, 500),
                'reviewed_at' => now(),
            ]);

            $this->auditService->record(
                entityType: $req->entity_type,
                entityId: $req->entity_id,
                action: 'approval_rejected',
                actor: $reviewer,
                tenantId: $req->tenant_id,
                storeId: $storeId,
                entityReference: $req->entity_reference,
                reason: $note,
                afterValues: ['approval_request_id' => $req->id, 'rejected_action' => $req->action],
                approvalRequestId: $req->id,
                approvedBy: $reviewer,
                record: $record
            );

            DB::commit();

            return $req->fresh(['requester:id,first_name,last_name,email', 'reviewer:id,first_name,last_name,email', 'store:id,name']);
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }
    }

    private function recordLockKey(string $entityType, int|string $id): string
    {
        return "lifecycle:{$entityType}:{$id}";
    }

    private function resolveHandler(string $entityType): EntityLifecycleHandlerInterface
    {
        if (! isset($this->handlers[$entityType])) {
            throw new UnprocessableEntityHttpException("Unsupported lifecycle entity type: {$entityType}");
        }

        return $this->handlers[$entityType];
    }

    private function snapshotModel(Model $record): array
    {
        $attrs = $record->attributesToArray();
        if (isset($attrs['password'])) {
            unset($attrs['password']);
        }
        if (isset($attrs['remember_token'])) {
            unset($attrs['remember_token']);
        }

        return $attrs;
    }

    private function resolveEntityRef(Model $record): ?string
    {
        foreach (['reference_code', 'reference', 'code', 'name', 'email', 'title'] as $attr) {
            if (! empty($record->{$attr})) {
                return mb_substr((string) $record->{$attr}, 0, 191);
            }
        }

        return '#' . $record->getKey();
    }
}
