<?php

namespace App\Http\Controllers\Sadmin;

use App\Http\Controllers\AppBaseController;
use App\Models\Role;
use App\Models\Store;
use App\Models\TenantEntitlementOverride;
use App\Models\User;
use App\Services\Saas\EntitlementResolverService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TenantEntitlementController extends AppBaseController
{
    public function __construct(private readonly EntitlementResolverService $resolverService)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $query = TenantEntitlementOverride::with(['owner', 'module', 'feature', 'creator'])
            ->latest('id');

        if ($request->filled('owner_user_id')) {
            $query->where('owner_user_id', (int) $request->get('owner_user_id'));
        }

        if ($request->filled('tenant_id')) {
            $query->where('tenant_id', $request->get('tenant_id'));
        }

        if ($request->filled('override_mode')) {
            $query->where('override_mode', $request->get('override_mode'));
        }

        $overrides = $query->get();

        $owners = User::withoutGlobalScope('tenant')
            ->whereHas('roles', fn ($q) => $q->where('name', Role::ADMIN))
            ->select(['id', 'first_name', 'last_name', 'email', 'tenant_id'])
            ->orderBy('first_name')
            ->get();

        $stores = Store::select(['id', 'name', 'tenant_id', 'user_id'])
            ->orderBy('name')
            ->get();

        return $this->sendResponse([
            'overrides' => $overrides,
            'owners' => $owners,
            'stores' => $stores,
        ], 'Tenant entitlement overrides retrieved successfully.');
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'owner_user_id' => ['required', 'integer', 'exists:users,id'],
            'tenant_id' => ['nullable', 'string', 'max:255'],
            'feature_id' => ['nullable', 'integer', 'exists:saas_features,id'],
            'module_id' => ['nullable', 'integer', 'exists:saas_modules,id'],
            'override_mode' => ['required', 'in:enable,disable,limit'],
            'limit_value' => ['required_if:override_mode,limit', 'nullable', 'integer', 'min:-1', 'max:100000'],
            'reason' => ['nullable', 'string', 'max:500'],
            'expires_at' => ['nullable', 'date'],
        ]);

        if (empty($validated['feature_id']) && empty($validated['module_id'])) {
            return $this->sendError('Either feature_id or module_id is required.', 422);
        }

        if (! empty($validated['tenant_id'])) {
            $ownsStore = Store::where('tenant_id', $validated['tenant_id'])
                ->where('user_id', (int) $validated['owner_user_id'])
                ->exists();

            if (! $ownsStore) {
                return $this->sendError('The selected store does not belong to the specified tenant owner.', 422);
            }
        }

        $override = $this->resolverService->upsertTenantOverride($validated, $request->user(), $request->ip());

        return $this->sendResponse($override, 'Tenant entitlement override saved successfully.');
    }

    public function destroy(Request $request, TenantEntitlementOverride $tenantEntitlementOverride): JsonResponse
    {
        $this->resolverService->deleteTenantOverride($tenantEntitlementOverride, $request->user(), $request->ip());

        return $this->sendSuccess('Tenant entitlement override deleted successfully.');
    }

    public function planEntitlements(int $plan): JsonResponse
    {
        $data = $this->resolverService->getPlanEntitlements($plan);

        return $this->sendResponse($data, 'Plan entitlements retrieved successfully.');
    }

    public function syncPlanEntitlements(Request $request, int $plan): JsonResponse
    {
        $validated = $request->validate([
            'entitlements' => ['required', 'array'],
            'entitlements.*.feature_id' => ['required', 'integer', 'exists:saas_features,id'],
            'entitlements.*.is_enabled' => ['required', 'boolean'],
            'entitlements.*.limit_value' => ['nullable', 'integer', 'min:0'],
        ]);

        $data = $this->resolverService->syncPlanEntitlements(
            $plan,
            $validated['entitlements'],
            $request->user(),
            $request->ip()
        );

        return $this->sendResponse($data, 'Plan entitlements updated successfully.');
    }

    public function auditLogs(Request $request): JsonResponse
    {
        $perPage = (int) $request->get('per_page', 25);
        $logs = $this->resolverService->getAuditLogs($perPage);

        return $this->sendResponse($logs, 'Entitlement audit logs retrieved successfully.');
    }
}
