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
            $inspection = $handler->inspect($entityType, $record, $actor);
            $flagKey = match ($action) {
                LifecycleAction::HARD_DELETE => 'can_delete',
                LifecycleAction::ARCHIVE => 'can_archive',
                LifecycleAction::RESTORE => 'can_restore',
                LifecycleAction::VOID => 'can_void',
                LifecycleAction::REVERSE => 'can_reverse',
                default => null,
            };
            if ($flagKey !== null && ! (bool) ($inspection[$flagKey] ?? false)) {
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

            $req = DB::transaction(function () use ($entityType, $record, $action, $actor, $payload) {
                $approval = $this->approvalService->createRequest($entityType, $record, $action, $actor, $payload);
                $this->auditService->record(
                    entityType: $entityType,
                    entityId: $record->getKey(),
                    action: 'approval_requested',
                    actor: $actor,
                    tenantId: $record->tenant_id ?? $actor->tenant_id,
                    entityReference: $approval->entity_reference,
                    reason: $approval->reason,
                    beforeValues: $this->snapshotModel($record),
                    afterValues: ['requested_action' => $action, 'status' => $approval->status],
                    approvalRequestId: $approval->id
                );

                return $approval;
            });

            return LifecycleResult::pendingApproval(
                action: $action,
                message: 'Operation submitted for supervisor approval.',
                approvalRequestId: $req->id,
                data: ['entity_type' => $entityType, 'entity_id' => $record->getKey()]
            );
        }

        $lockKey = "lifecycle:{$entityType}:{$record->getKey()}:{$action}";
        $lock = Cache::lock($lockKey, 15);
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
                $storeId = $execResult->data['store_id'] ?? null;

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
                    approvedBy: $approvedRequest?->reviewer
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

        $approvalRequest = DB::transaction(function () use ($approvalRequestId, $reviewer, $note) {
            $req = LifecycleApprovalRequest::whereKey($approvalRequestId)->lockForUpdate()->firstOrFail();
            $this->approvalService->assertCanReview($req, $reviewer);

            $handler = $this->resolveHandler($req->entity_type);
            $record = $handler->resolveRecord($req->entity_type, $req->entity_id, $reviewer);
            if (! $record) {
                throw new ModelNotFoundException('Target record no longer exists.');
            }

            $this->approvalService->assertTargetStateUnchanged($req, $record);

            $req->update([
                'status' => LifecycleApprovalRequest::STATUS_APPROVED,
                'reviewed_by' => $reviewer->id,
                'reviewed_role' => implode(',', $reviewer->resolveEffectiveRoleCached()['role_names'] ?? []),
                'review_note' => $note ? mb_substr(trim($note), 0, 500) : null,
                'reviewed_at' => now(),
            ]);

            $this->auditService->record(
                entityType: $req->entity_type,
                entityId: $req->entity_id,
                action: 'approval_approved',
                actor: $reviewer,
                tenantId: $req->tenant_id,
                storeId: $req->store_id,
                entityReference: $req->entity_reference,
                reason: $note ?: $req->reason,
                afterValues: ['approval_request_id' => $req->id, 'approved_action' => $req->action],
                approvalRequestId: $req->id,
                approvedBy: $reviewer
            );

            return $req->fresh('reviewer');
        });

        $maker = User::withoutGlobalScope('tenant')->find($approvalRequest->requested_by) ?? $reviewer;
        $payload = is_array($approvalRequest->payload_json) ? $approvalRequest->payload_json : [];
        $payload['reason'] = $approvalRequest->reason;

        return $this->execute(
            entityType: $approvalRequest->entity_type,
            id: $approvalRequest->entity_id,
            action: $approvalRequest->action,
            actor: $reviewer,
            payload: $payload,
            bypassApprovalGate: true,
            approvedRequest: $approvalRequest
        );
    }

    public function rejectRequest(int $approvalRequestId, User $reviewer, string $note): LifecycleApprovalRequest
    {
        return DB::transaction(function () use ($approvalRequestId, $reviewer, $note) {
            $req = LifecycleApprovalRequest::whereKey($approvalRequestId)->lockForUpdate()->firstOrFail();
            $this->approvalService->assertCanReview($req, $reviewer);

            $req->update([
                'status' => LifecycleApprovalRequest::STATUS_REJECTED,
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
                storeId: $req->store_id,
                entityReference: $req->entity_reference,
                reason: $note,
                afterValues: ['approval_request_id' => $req->id, 'rejected_action' => $req->action],
                approvalRequestId: $req->id,
                approvedBy: $reviewer
            );

            return $req->fresh();
        });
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
