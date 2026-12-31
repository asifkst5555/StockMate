<?php

namespace App\Services\Saas;

use App\Models\Plan;
use App\Models\PlanEntitlement;
use App\Models\PlanFeature;
use App\Models\Role;
use App\Models\SaasEntitlementAuditLog;
use App\Models\SaasFeature;
use App\Models\Subscription;
use App\Models\TenantEntitlementOverride;
use App\Models\User;
use Illuminate\Support\Facades\Schema;

class EntitlementResolverService
{
    public function __construct(private readonly ModuleRegistryService $registryService)
    {
    }

    /**
     * Resolve whether a user has a given feature key, honoring:
     * 1. Super Admin exemption
     * 2. Active subscription requirement
     * 3. Global module/feature active status
     * 4. Non-expired tenant entitlement overrides (store-level -> owner-level)
     * 5. PlanEntitlements with fallback to legacy plan_features
     * 6. Transitive feature dependencies
     */
    public function resolveFeature(
        User $user,
        string $featureKey,
        ?Subscription $activeSubscription = null,
        ?int $ownerUserId = null,
        array &$visited = []
    ): bool {
        if ($user->hasRole(Role::SUPER_ADMIN)) {
            return true;
        }

        if (isset($visited[$featureKey])) {
            return false;
        }
        $visited[$featureKey] = true;

        if (! $activeSubscription || ! $activeSubscription->plan) {
            return false;
        }

        if (! Schema::hasTable('saas_features') || ! Schema::hasTable('saas_modules')) {
            return $this->resolveLegacyPlanFeature($activeSubscription->plan->planFeature, $featureKey);
        }

        $feature = SaasFeature::with(['module', 'dependencies'])->where('key', $featureKey)->first();
        if (! $feature) {
            return $this->resolveLegacyPlanFeature($activeSubscription->plan->planFeature, $featureKey);
        }

        if (! $feature->is_active || ($feature->module && ! $feature->module->is_active)) {
            return false;
        }

        $enabled = null;

        // Check non-expired tenant overrides if table exists and ownerUserId is known
        if ($ownerUserId && Schema::hasTable('tenant_entitlement_overrides')) {
            $override = $this->findActiveOverride($ownerUserId, $user->tenant_id, $feature);
            if ($override) {
                if ($override->override_mode === TenantEntitlementOverride::MODE_DISABLE) {
                    return false;
                }
                if ($override->override_mode === TenantEntitlementOverride::MODE_ENABLE) {
                    $enabled = true;
                }
            }
        }

        // Check plan_entitlements if not overridden
        if ($enabled === null && Schema::hasTable('plan_entitlements')) {
            $entitlement = PlanEntitlement::where('plan_id', $activeSubscription->plan_id)
                ->where('entitlement_key', 'feature:' . $featureKey)
                ->first();
            if ($entitlement !== null) {
                $enabled = (bool) $entitlement->is_enabled;
            }
        }

        // Fallback to legacy plan_features
        if ($enabled === null) {
            $enabled = $this->resolveLegacyPlanFeature($activeSubscription->plan->planFeature, $featureKey);
        }

        if (! $enabled) {
            return false;
        }

        // Verify all dependencies recursively
        foreach ($feature->dependencies as $dep) {
            if (! $this->resolveFeature($user, $dep->key, $activeSubscription, $ownerUserId, $visited)) {
                return false;
            }
        }

        return true;
    }

    private function findActiveOverride(int $ownerUserId, ?string $tenantId, SaasFeature $feature): ?TenantEntitlementOverride
    {
        $now = now();
        $overrides = TenantEntitlementOverride::query()
            ->where('owner_user_id', $ownerUserId)
            ->where(function ($q) use ($now) {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', $now);
            })
            ->where(function ($q) use ($feature) {
                $q->where('feature_id', $feature->id)
                    ->orWhere(function ($q2) use ($feature) {
                        $q2->whereNull('feature_id')->where('module_id', $feature->module_id);
                    });
            })
            ->get();

        if ($overrides->isEmpty()) {
            return null;
        }

        // Store-specific feature override > store-specific module override > owner-wide feature override > owner-wide module override
        return $overrides->sortByDesc(function (TenantEntitlementOverride $ov) use ($tenantId, $feature) {
            $score = 0;
            if ($tenantId && (string) $ov->tenant_id === (string) $tenantId) {
                $score += 10;
            } elseif ($ov->tenant_id !== null) {
                return -1; // belongs to another store
            }
            if ((int) $ov->feature_id === (int) $feature->id) {
                $score += 5;
            }
            return $score;
        })->first(fn ($ov) => $ov->tenant_id === null || (string) $ov->tenant_id === (string) $tenantId);
    }

    private function resolveLegacyPlanFeature(?PlanFeature $planFeature, string $featureKey): bool
    {
        if (! $planFeature) {
            return true;
        }

        $fillable = $planFeature->getFillable();
        if (! in_array($featureKey, $fillable, true)) {
            return false;
        }

        return (bool) $planFeature->{$featureKey};
    }

    public function resolveEffectiveLimit(
        int $ownerUserId,
        ?string $tenantId,
        string $featureKey,
        int $planLimit
    ): int {
        if (! Schema::hasTable('tenant_entitlement_overrides')) {
            return $planLimit;
        }

        $feature = SaasFeature::with('module')->where('key', $featureKey)->first();
        if (! $feature) {
            return $planLimit;
        }

        $override = $this->findActiveOverride($ownerUserId, $tenantId, $feature);
        if (! $override || $override->override_mode !== TenantEntitlementOverride::MODE_LIMIT) {
            return $planLimit;
        }

        return $override->limit_value !== null
            ? (int) $override->limit_value
            : $planLimit;
    }

    public function findActiveLimitOverride(
        int $ownerUserId,
        ?string $tenantId,
        string $featureKey
    ): ?TenantEntitlementOverride {
        if (! $tenantId || ! Schema::hasTable('tenant_entitlement_overrides')) {
            return null;
        }

        $feature = SaasFeature::with('module')->where('key', $featureKey)->first();
        if (! $feature) {
            return null;
        }

        $override = $this->findActiveOverride($ownerUserId, $tenantId, $feature);

        return $override && $override->override_mode === TenantEntitlementOverride::MODE_LIMIT
            ? $override
            : null;
    }

    public function getPlanEntitlements(int $planId): array
    {
        $plan = Plan::with('planFeature')->findOrFail($planId);
        $features = SaasFeature::with('module')->orderBy('sort_order')->get();
        $existing = PlanEntitlement::where('plan_id', $planId)->get()->keyBy('entitlement_key');

        $items = $features->map(function (SaasFeature $feat) use ($existing, $plan) {
            $key = 'feature:' . $feat->key;
            $row = $existing->get($key);
            $isEnabled = $row
                ? (bool) $row->is_enabled
                : $this->resolveLegacyPlanFeature($plan->planFeature, $feat->key);

            return [
                'feature_id' => $feat->id,
                'module_id' => $feat->module_id,
                'module_key' => $feat->module?->key,
                'module_name' => $feat->module?->name,
                'feature_key' => $feat->key,
                'feature_name' => $feat->name,
                'entitlement_key' => $key,
                'is_enabled' => $isEnabled,
                'limit_value' => $row?->limit_value,
            ];
        })->values()->all();

        return [
            'plan' => [
                'id' => $plan->id,
                'name' => $plan->name,
                'tier' => $plan->tier,
            ],
            'entitlements' => $items,
        ];
    }

    public function syncPlanEntitlements(int $planId, array $items, User $actor, ?string $ip = null): array
    {
        $plan = Plan::with('planFeature')->findOrFail($planId);
        $previous = PlanEntitlement::where('plan_id', $planId)->pluck('is_enabled', 'entitlement_key')->all();
        $legacyUpdates = [];

        foreach ($items as $item) {
            $feature = SaasFeature::findOrFail((int) $item['feature_id']);
            $enabled = (bool) ($item['is_enabled'] ?? false);
            $limitValue = isset($item['limit_value']) ? (int) $item['limit_value'] : null;

            PlanEntitlement::updateOrCreate(
                [
                    'plan_id' => $planId,
                    'entitlement_key' => 'feature:' . $feature->key,
                ],
                [
                    'module_id' => $feature->module_id,
                    'feature_id' => $feature->id,
                    'is_enabled' => $enabled,
                    'limit_value' => $limitValue,
                ]
            );

            if ($feature->legacy_plan_feature_column && Schema::hasColumn('plan_features', $feature->legacy_plan_feature_column)) {
                $legacyUpdates[$feature->legacy_plan_feature_column] = $enabled;
            }
        }

        if (! empty($legacyUpdates)) {
            PlanFeature::updateOrCreate(['plan_id' => $planId], $legacyUpdates);
        }

        $newState = PlanEntitlement::where('plan_id', $planId)->pluck('is_enabled', 'entitlement_key')->all();
        $this->registryService->logAudit($actor, 'plan_entitlements_updated', 'plan', (string) $planId, $previous, $newState, null, $ip);

        return $this->getPlanEntitlements($planId);
    }

    public function upsertTenantOverride(array $data, User $actor, ?string $ip = null): TenantEntitlementOverride
    {
        $owner = User::withoutGlobalScope('tenant')->findOrFail((int) $data['owner_user_id']);
        $moduleId = isset($data['module_id']) ? (int) $data['module_id'] : null;
        $featureId = isset($data['feature_id']) ? (int) $data['feature_id'] : null;
        $tenantId = $data['tenant_id'] ?? null;

        if ($featureId) {
            $feature = SaasFeature::findOrFail($featureId);
            $moduleId = $feature->module_id;
        }

        $scopeKey = ($tenantId ?: 'owner') . ':' . ($featureId ? "feature:{$featureId}" : "module:{$moduleId}");

        $existing = TenantEntitlementOverride::where('owner_user_id', $owner->id)
            ->where('scope_key', $scopeKey)
            ->first();
        $previous = $existing ? $existing->toArray() : null;

        $override = TenantEntitlementOverride::updateOrCreate(
            [
                'owner_user_id' => $owner->id,
                'scope_key' => $scopeKey,
            ],
            [
                'tenant_id' => $tenantId,
                'module_id' => $moduleId,
                'feature_id' => $featureId,
                'override_mode' => $data['override_mode'],
                'limit_value' => $data['limit_value'] ?? null,
                'reason' => $data['reason'] ?? '',
                'expires_at' => $data['expires_at'] ?? null,
                'created_by' => $actor->id,
            ]
        );

        $this->registryService->logAudit(
            $actor,
            'tenant_override_upserted',
            'tenant_override',
            (string) $override->id,
            $previous,
            $override->toArray(),
            $data['reason'] ?? null,
            $ip
        );

        return $override->load(['module', 'feature', 'owner']);
    }

    public function deleteTenantOverride(TenantEntitlementOverride $override, User $actor, ?string $ip = null): void
    {
        $previous = $override->toArray();
        $id = (string) $override->id;
        $override->delete();

        $this->registryService->logAudit($actor, 'tenant_override_deleted', 'tenant_override', $id, $previous, null, 'Override revoked', $ip);
    }

    public function getAuditLogs(int $perPage = 25)
    {
        return SaasEntitlementAuditLog::with('actor:id,first_name,last_name,email')
            ->latest('id')
            ->paginate($perPage);
    }
}
