<?php

namespace App\Http\Controllers\Sadmin\AI;

use App\Http\Controllers\AppBaseController;
use App\Models\AI\AiBudgetRule;
use App\Models\AI\AiErrorLog;
use App\Models\AI\AiUsageLog;
use App\Models\SaasEntitlementAuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AiBudgetUsageController extends AppBaseController
{
    public function usage(Request $request): JsonResponse
    {
        $perPage = min(100, max(10, (int) $request->input('per_page', 25)));

        $query = AiUsageLog::query()->latest('id');

        if ($request->filled('tenant_id')) {
            $query->where('tenant_id', (string) $request->input('tenant_id'));
        }
        if ($request->filled('provider')) {
            $query->where('provider', (string) $request->input('provider'));
        }
        if ($request->filled('feature_key')) {
            $query->where('feature_key', (string) $request->input('feature_key'));
        }
        if ($request->filled('status')) {
            $query->where('status', (string) $request->input('status'));
        }
        if ($request->filled('start_date')) {
            $query->whereDate('created_at', '>=', (string) $request->input('start_date'));
        }
        if ($request->filled('end_date')) {
            $query->whereDate('created_at', '<=', (string) $request->input('end_date'));
        }

        return $this->sendResponse($query->paginate($perPage), 'AI usage logs retrieved successfully.');
    }

    public function budgets(): JsonResponse
    {
        return $this->sendResponse(
            AiBudgetRule::orderBy('scope_type')->orderBy('id')->get(),
            'AI budget rules retrieved successfully.'
        );
    }

    public function saveBudget(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'scope_type' => ['required', 'string', 'in:global,plan,tenant,user'],
            'scope_id' => ['nullable', 'string', 'max:191'],
            'monthly_budget_usd' => ['nullable', 'numeric', 'min:0'],
            'monthly_token_limit' => ['nullable', 'integer', 'min:0'],
            'daily_request_limit' => ['nullable', 'integer', 'min:0'],
            'daily_voice_minutes_limit' => ['nullable', 'integer', 'min:0'],
            'alert_threshold_pct' => ['nullable', 'integer', 'min:10', 'max:100'],
            'hard_stop' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $scopeId = $validated['scope_type'] === 'global' ? 'global' : ($validated['scope_id'] ?? null);

        $rule = AiBudgetRule::updateOrCreate(
            [
                'scope_type' => $validated['scope_type'],
                'scope_id' => $scopeId,
            ],
            [
                'monthly_budget_usd' => $validated['monthly_budget_usd'] ?? null,
                'monthly_token_limit' => $validated['monthly_token_limit'] ?? null,
                'daily_request_limit' => $validated['daily_request_limit'] ?? null,
                'daily_voice_minutes_limit' => $validated['daily_voice_minutes_limit'] ?? null,
                'alert_threshold_pct' => $validated['alert_threshold_pct'] ?? 80,
                'hard_stop' => $validated['hard_stop'] ?? true,
                'is_active' => $validated['is_active'] ?? true,
            ]
        );

        return $this->sendResponse($rule, 'AI budget rule saved successfully.');
    }

    public function deleteBudget(AiBudgetRule $aiBudgetRule): JsonResponse
    {
        $aiBudgetRule->delete();

        return $this->sendSuccess('AI budget rule deleted.');
    }

    public function logs(Request $request): JsonResponse
    {
        $perPage = min(100, max(10, (int) $request->input('per_page', 25)));
        $errors = AiErrorLog::latest('id')->paginate($perPage);
        $auditLogs = SaasEntitlementAuditLog::where('action', 'like', 'ai_%')
            ->latest('id')
            ->limit(50)
            ->get();

        return $this->sendResponse([
            'error_logs' => $errors,
            'audit_logs' => $auditLogs,
        ], 'AI error and audit logs retrieved successfully.');
    }
}
