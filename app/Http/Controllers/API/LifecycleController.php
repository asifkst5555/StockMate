<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\AppBaseController;
use App\Models\LifecycleApprovalRequest;
use App\Models\LifecycleAuditLog;
use App\Models\Role;
use App\Services\Lifecycle\LifecycleAction;
use App\Services\Lifecycle\LifecycleOrchestratorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

class LifecycleController extends AppBaseController
{
    public function __construct(private LifecycleOrchestratorService $orchestrator)
    {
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
            return $this->sendResponse(['data' => [], 'total' => 0], 'Approval requests retrieved.');
        }

        $query = LifecycleApprovalRequest::with(['requester:id,first_name,last_name,email', 'reviewer:id,first_name,last_name,email'])
            ->orderByDesc('id');

        if (! $user->hasRole(Role::SUPER_ADMIN)) {
            $query->where('tenant_id', $user->tenant_id);
        }
        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }
        if ($request->filled('entity_type')) {
            $query->where('entity_type', $request->input('entity_type'));
        }

        $paginated = $query->paginate(getPageSize($request));

        return $this->sendResponse($paginated, 'Approval requests retrieved successfully.');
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
            return $this->sendResponse(['data' => [], 'total' => 0], 'Lifecycle audit logs retrieved.');
        }

        $query = LifecycleAuditLog::query()->orderByDesc('id');
        if (! $user->hasRole(Role::SUPER_ADMIN)) {
            $query->where('tenant_id', $user->tenant_id);
        }
        if ($request->filled('entity_type')) {
            $query->where('entity_type', $request->input('entity_type'));
        }
        if ($request->filled('entity_id')) {
            $query->where('entity_id', (string) $request->input('entity_id'));
        }
        if ($request->filled('action')) {
            $query->where('action', $request->input('action'));
        }
        if ($request->filled('start_date')) {
            $query->whereDate('created_at', '>=', $request->input('start_date'));
        }
        if ($request->filled('end_date')) {
            $query->whereDate('created_at', '<=', $request->input('end_date'));
        }

        return $this->sendResponse($query->paginate(getPageSize($request)), 'Lifecycle audit logs retrieved successfully.');
    }
}
