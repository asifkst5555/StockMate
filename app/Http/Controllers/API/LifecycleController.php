<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\AppBaseController;
use App\Models\LifecycleApprovalRequest;
use App\Models\LifecycleAuditLog;
use App\Models\Role;
use App\Services\Lifecycle\ApprovalWorkflowService;
use App\Services\Lifecycle\AuditPayloadSanitizer;
use App\Services\Lifecycle\LifecycleAction;
use App\Services\Lifecycle\LifecycleOrchestratorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

class LifecycleController extends AppBaseController
{
    public function __construct(
        private LifecycleOrchestratorService $orchestrator,
        private ApprovalWorkflowService $approvalWorkflowService,
        private AuditPayloadSanitizer $sanitizer
    ) {
    }

    public function eligibility(string $entity, int|string $id): JsonResponse
    {
        return $this->orchestrator
            ->eligibility($entity, $id, Auth::user())
            ->toJsonResponse();
    }

    public function archive(Request $request, string $entity, int|string $id): JsonResponse
    {
        $validated = $request->validate([
            'reason' => 'nullable|string|max:500',
        ]);

        return $this->orchestrator
            ->execute($entity, $id, LifecycleAction::ARCHIVE, Auth::user(), $validated)
            ->toJsonResponse();
    }

    public function restore(Request $request, string $entity, int|string $id): JsonResponse
    {
        $validated = $request->validate([
            'reason' => 'nullable|string|max:500',
        ]);

        return $this->orchestrator
            ->execute($entity, $id, LifecycleAction::RESTORE, Auth::user(), $validated)
            ->toJsonResponse();
    }

    public function void(Request $request, string $entity, int|string $id): JsonResponse
    {
        $validated = $request->validate([
            'reason' => 'required|string|min:2|max:500',
        ]);

        return $this->orchestrator
            ->execute($entity, $id, LifecycleAction::VOID, Auth::user(), $validated)
            ->toJsonResponse();
    }

    public function reverse(Request $request, string $entity, int|string $id): JsonResponse
    {
        $validated = $request->validate([
            'reason' => 'required|string|min:2|max:500',
        ]);

        return $this->orchestrator
            ->execute($entity, $id, LifecycleAction::REVERSE, Auth::user(), $validated)
            ->toJsonResponse();
    }

    public function approvals(Request $request): JsonResponse
    {
        $user = Auth::user();
        if (! $user || (! $user->hasRole([Role::SUPER_ADMIN, Role::ADMIN]) && ! $user->can('approve_sensitive_operations') && ! $user->can('view_lifecycle_audit'))) {
            return $this->sendError('You do not have permission to view lifecycle approvals.', 403);
        }

        if (! Schema::hasTable('lifecycle_approval_requests')) {
            return $this->sendResponse([
                'data' => [],
                'total' => 0,
                'summary' => ['total' => 0, 'pending' => 0, 'approved' => 0, 'rejected' => 0, 'expired' => 0],
            ], 'Approval requests retrieved.');
        }

        $validatedDates = $request->validate([
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
        ]);

        $isSuperAdmin = $user->hasRole(Role::SUPER_ADMIN);
        $this->approvalWorkflowService->syncExpiredRequests($isSuperAdmin ? null : (string) $user->tenant_id);

        $baseQuery = LifecycleApprovalRequest::query();
        if (! $isSuperAdmin) {
            $baseQuery->where('tenant_id', $user->tenant_id);
        }

        $summaryRow = (clone $baseQuery)
            ->selectRaw(
                "COUNT(*) as total_count,
                SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_count,
                SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) as approved_count,
                SUM(CASE WHEN status = 'rejected' THEN 1 ELSE 0 END) as rejected_count,
                SUM(CASE WHEN status = 'expired' THEN 1 ELSE 0 END) as expired_count"
            )
            ->first();

        $summary = [
            'total' => (int) ($summaryRow->total_count ?? 0),
            'pending' => (int) ($summaryRow->pending_count ?? 0),
            'approved' => (int) ($summaryRow->approved_count ?? 0),
            'rejected' => (int) ($summaryRow->rejected_count ?? 0),
            'expired' => (int) ($summaryRow->expired_count ?? 0),
        ];

        $query = (clone $baseQuery)
            ->with([
                'requester:id,first_name,last_name,email',
                'reviewer:id,first_name,last_name,email',
                'store:id,name',
            ])
            ->orderByDesc('id');

        if ($request->filled('status')) {
            $query->where('status', trim((string) $request->input('status')));
        }
        if ($request->filled('entity_type')) {
            $query->where('entity_type', trim((string) $request->input('entity_type')));
        }
        if (! empty($validatedDates['start_date'])) {
            $query->whereDate('created_at', '>=', $validatedDates['start_date']);
        }
        if (! empty($validatedDates['end_date'])) {
            $query->whereDate('created_at', '<=', $validatedDates['end_date']);
        }
        if ($request->filled('search')) {
            $rawSearch = trim((string) $request->input('search'));
            $numericTerm = ltrim($rawSearch, '#');
            $escaped = $this->escapeLike($rawSearch);
            $like = '%' . $escaped . '%';

            $query->where(function ($q) use ($numericTerm, $like) {
                if (ctype_digit($numericTerm) && $numericTerm !== '') {
                    $q->orWhere('id', (int) $numericTerm)
                        ->orWhere('entity_id', (int) $numericTerm);
                }
                $this->whereLike($q, 'entity_reference', $like, 'or');
                $this->whereLike($q, 'entity_type', $like, 'or');
                $this->whereLike($q, 'action', $like, 'or');
                $this->whereLike($q, 'reason', $like, 'or');
                $q->orWhereHas('requester', function ($rq) use ($like) {
                    $this->whereLike($rq, 'first_name', $like, 'and');
                    $this->whereLike($rq, 'last_name', $like, 'or');
                    $this->whereLike($rq, 'email', $like, 'or');
                });
            });
        }

        $paginated = $query->paginate($this->resolveLifecyclePageSize($request));
        $payload = $paginated->toArray();
        $payload['summary'] = $summary;

        return $this->sendResponse($payload, 'Approval requests retrieved successfully.');
    }

    public function approve(Request $request, int $approvalRequestId): JsonResponse
    {
        $validated = $request->validate([
            'note' => 'nullable|string|max:500',
            'notes' => 'nullable|string|max:500',
        ]);

        $note = $validated['note'] ?? $validated['notes'] ?? null;

        return $this->orchestrator
            ->approveRequest($approvalRequestId, Auth::user(), $note)
            ->toJsonResponse();
    }

    public function reject(Request $request, int $approvalRequestId): JsonResponse
    {
        if (! $request->filled('note') && $request->filled('notes')) {
            $request->merge(['note' => $request->input('notes')]);
        }

        $validated = $request->validate([
            'note' => 'required|string|min:2|max:500',
        ]);

        $rejected = $this->orchestrator->rejectRequest($approvalRequestId, Auth::user(), $validated['note']);

        return $this->sendResponse($rejected, 'Approval request rejected.');
    }

    public function auditLogs(Request $request): JsonResponse
    {
        $user = Auth::user();
        if (! $user || (! $user->hasRole([Role::SUPER_ADMIN, Role::ADMIN]) && ! $user->can('view_lifecycle_audit'))) {
            return $this->sendError('You do not have permission to view lifecycle audit logs.', 403);
        }

        if (! Schema::hasTable('lifecycle_audit_logs')) {
            return $this->sendResponse([
                'data' => [],
                'total' => 0,
                'summary' => ['total' => 0, 'reversals' => 0, 'voids' => 0, 'archives_restores' => 0, 'approvals' => 0, 'hard_deletes' => 0],
                'actors' => [],
            ], 'Lifecycle audit logs retrieved.');
        }

        $validatedDates = $request->validate([
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
        ]);

        $isSuperAdmin = $user->hasRole(Role::SUPER_ADMIN);
        $baseQuery = LifecycleAuditLog::query();
        if (! $isSuperAdmin) {
            $baseQuery->where('tenant_id', $user->tenant_id);
        }

        $summaryRow = (clone $baseQuery)
            ->selectRaw(
                "COUNT(*) as total_count,
                SUM(CASE WHEN action = 'reverse' THEN 1 ELSE 0 END) as reversals_count,
                SUM(CASE WHEN action = 'void' THEN 1 ELSE 0 END) as voids_count,
                SUM(CASE WHEN action IN ('archive', 'restore') THEN 1 ELSE 0 END) as archives_restores_count,
                SUM(CASE WHEN action IN ('approval_requested', 'approval_approved', 'approval_rejected') THEN 1 ELSE 0 END) as approvals_count,
                SUM(CASE WHEN action = 'hard_delete' THEN 1 ELSE 0 END) as hard_deletes_count"
            )
            ->first();

        $summary = [
            'total' => (int) ($summaryRow->total_count ?? 0),
            'reversals' => (int) ($summaryRow->reversals_count ?? 0),
            'voids' => (int) ($summaryRow->voids_count ?? 0),
            'archives_restores' => (int) ($summaryRow->archives_restores_count ?? 0),
            'approvals' => (int) ($summaryRow->approvals_count ?? 0),
            'hard_deletes' => (int) ($summaryRow->hard_deletes_count ?? 0),
        ];

        $actors = (clone $baseQuery)
            ->whereNotNull('actor_user_id')
            ->selectRaw('actor_user_id as id, MAX(actor_name) as name')
            ->groupBy('actor_user_id')
            ->orderBy('name')
            ->limit(100)
            ->get()
            ->map(fn ($row) => ['id' => (int) $row->id, 'name' => $row->name ?: ('User #' . $row->id)])
            ->values()
            ->all();

        $query = (clone $baseQuery)
            ->with([
                'store:id,name',
                'approver:id,first_name,last_name,email',
                'approvalRequest' => function ($q) {
                    $q->select([
                        'id',
                        'entity_type',
                        'entity_id',
                        'entity_reference',
                        'action',
                        'status',
                        'reason',
                        'requested_by',
                        'requested_role',
                        'reviewed_by',
                        'reviewed_role',
                        'review_note',
                        'reviewed_at',
                        'expires_at',
                        'created_at',
                    ])->with([
                        'requester:id,first_name,last_name,email',
                        'reviewer:id,first_name,last_name,email',
                    ]);
                },
            ])
            ->orderByDesc('id');

        if ($request->filled('entity_type')) {
            $query->where('entity_type', trim((string) $request->input('entity_type')));
        }
        if ($request->filled('entity_id')) {
            $query->where('entity_id', trim((string) $request->input('entity_id')));
        }
        if ($request->filled('action')) {
            $query->where('action', trim((string) $request->input('action')));
        }
        $actorFilter = $request->input('actor_user_id') ?? $request->input('actor_id');
        if ($actorFilter !== null && $actorFilter !== '') {
            $query->where('actor_user_id', (int) $actorFilter);
        }
        if (! empty($validatedDates['start_date'])) {
            $query->whereDate('created_at', '>=', $validatedDates['start_date']);
        }
        if (! empty($validatedDates['end_date'])) {
            $query->whereDate('created_at', '<=', $validatedDates['end_date']);
        }
        if ($request->filled('search')) {
            $rawSearch = trim((string) $request->input('search'));
            $numericTerm = ltrim($rawSearch, '#');
            $escaped = $this->escapeLike($rawSearch);
            $like = '%' . $escaped . '%';

            $query->where(function ($q) use ($numericTerm, $rawSearch, $like) {
                if (ctype_digit($numericTerm) && $numericTerm !== '') {
                    $q->orWhere('id', (int) $numericTerm)
                        ->orWhere('approval_request_id', (int) $numericTerm)
                        ->orWhere('entity_id', $numericTerm);
                } else {
                    $q->orWhere('entity_id', $rawSearch);
                }
                $this->whereLike($q, 'entity_reference', $like, 'or');
                $this->whereLike($q, 'entity_type', $like, 'or');
                $this->whereLike($q, 'action', $like, 'or');
                $this->whereLike($q, 'actor_name', $like, 'or');
                $this->whereLike($q, 'reason', $like, 'or');
                $this->whereLike($q, 'correlation_id', $like, 'or');
            });
        }

        $paginated = $query->paginate($this->resolveLifecyclePageSize($request));
        $sanitizer = $this->sanitizer;
        $paginated->getCollection()->transform(function (LifecycleAuditLog $log) use ($sanitizer) {
            $row = $log->toArray();
            $row['before_values'] = $sanitizer->sanitize($log->before_values);
            $row['after_values'] = $sanitizer->sanitize($log->after_values);
            $row['related_transaction_ids'] = $sanitizer->sanitize($log->related_transaction_ids);

            return $row;
        });

        $payload = $paginated->toArray();
        $payload['summary'] = $summary;
        $payload['actors'] = $actors;

        return $this->sendResponse($payload, 'Lifecycle audit logs retrieved successfully.');
    }

    private function resolveLifecyclePageSize(Request $request): int
    {
        $rawPerPage = $request->input('per_page');
        if ($rawPerPage !== null && $rawPerPage !== '' && is_scalar($rawPerPage) && ! is_bool($rawPerPage)) {
            $validated = filter_var($rawPerPage, FILTER_VALIDATE_INT);
            if ($validated !== false && $validated >= 1) {
                return min($validated, 100);
            }
        }

        return getPageSize($request, 15, 100);
    }

    private function escapeLike(string $value): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value);
    }

    private function whereLike($query, string $column, string $likePattern, string $boolean = 'or'): void
    {
        $method = $boolean === 'and' ? 'whereRaw' : 'orWhereRaw';
        $query->{$method}("{$column} LIKE ? ESCAPE '!'", [$likePattern]);
    }
}
