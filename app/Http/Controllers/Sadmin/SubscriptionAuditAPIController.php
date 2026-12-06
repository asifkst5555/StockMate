<?php

namespace App\Http\Controllers\Sadmin;

use App\Http\Controllers\AppBaseController;
use App\Models\SubscriptionAuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SubscriptionAuditAPIController extends AppBaseController
{
    /**
     * Display a paginated listing of immutable subscription audit logs.
     * Strictly read-only endpoint.
     */
    public function index(Request $request): JsonResponse
    {
        $perPage = getPageSize($request);
        $search = $request->get('search');

        $query = SubscriptionAuditLog::with([
            'subscription.plan.currency',
            'user',
            'performer',
        ]);

        if (! empty($search)) {
            $query->where(function ($q) use ($search) {
                $q->where('action_type', 'like', "%{$search}%")
                    ->orWhere('reason', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($uq) use ($search) {
                        $uq->where('first_name', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    })
                    ->orWhereHas('performer', function ($pq) use ($search) {
                        $pq->where('first_name', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    });
            });
        }

        if ($request->filled('action_type')) {
            $query->where('action_type', $request->get('action_type'));
        }

        if ($request->filled('user_id')) {
            $query->where('user_id', (int) $request->get('user_id'));
        }

        if ($request->filled('subscription_id')) {
            $query->where('subscription_id', (int) $request->get('subscription_id'));
        }

        if ($request->filled('performed_by')) {
            $query->where('performed_by', (int) $request->get('performed_by'));
        }

        if ($request->filled('date_from')) {
            $query->where('created_at', '>=', $request->get('date_from'));
        }

        if ($request->filled('date_to')) {
            $query->where('created_at', '<=', $request->get('date_to'));
        }

        $logs = $query->latest('id')->paginate($perPage);

        return $this->sendResponse($logs, 'Subscription audit logs retrieved successfully');
    }

    /**
     * Show a single audit log entry.
     */
    public function show(SubscriptionAuditLog $subscriptionAuditLog): JsonResponse
    {
        $subscriptionAuditLog->load([
            'subscription.plan.currency',
            'user',
            'performer',
        ]);

        return $this->sendResponse($subscriptionAuditLog, 'Subscription audit log details retrieved successfully');
    }
}
