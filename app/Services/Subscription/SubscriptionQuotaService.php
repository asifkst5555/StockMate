<?php

namespace App\Services\Subscription;

use App\Models\Customer;
use App\Models\PlanLimit;
use App\Models\Product;
use App\Models\Role;
use App\Models\Store;
use App\Models\Subscription;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use Carbon\Carbon;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class SubscriptionQuotaService
{
    public const RESOURCE_STORES        = 'stores';
    public const RESOURCE_PRODUCTS      = 'products';
    public const RESOURCE_CUSTOMERS     = 'customers';
    public const RESOURCE_SUPPLIERS     = 'suppliers';
    public const RESOURCE_WAREHOUSES    = 'warehouses';
    public const RESOURCE_USERS         = 'users';
    public const RESOURCE_MONTHLY_SALES = 'monthly_sales';

    protected const RESOURCE_LIMIT_MAP = [
        self::RESOURCE_STORES        => 'max_stores',
        self::RESOURCE_PRODUCTS      => 'max_products',
        self::RESOURCE_CUSTOMERS     => 'max_customers',
        self::RESOURCE_SUPPLIERS     => 'max_suppliers',
        self::RESOURCE_WAREHOUSES    => 'max_warehouses',
        self::RESOURCE_USERS         => 'max_users',
        self::RESOURCE_MONTHLY_SALES => 'max_monthly_sales',
    ];

    protected const RESOURCE_LABELS = [
        self::RESOURCE_STORES        => 'Stores',
        self::RESOURCE_PRODUCTS      => 'Products',
        self::RESOURCE_CUSTOMERS     => 'Customers',
        self::RESOURCE_SUPPLIERS     => 'Suppliers',
        self::RESOURCE_WAREHOUSES    => 'Warehouses',
        self::RESOURCE_USERS         => 'Users',
        self::RESOURCE_MONTHLY_SALES => 'Monthly Sales',
    ];

    protected SubscriptionOwnershipResolver $ownershipResolver;
    protected SubscriptionLifecycleService  $lifecycleService;

    public function __construct(
        ?SubscriptionOwnershipResolver $ownershipResolver = null,
        ?SubscriptionLifecycleService  $lifecycleService = null
    ) {
        $this->ownershipResolver = $ownershipResolver ?? app(SubscriptionOwnershipResolver::class);
        $this->lifecycleService  = $lifecycleService ?? app(SubscriptionLifecycleService::class);
    }

    /**
     * Evaluate current usage and effective limit for a resource without throwing.
     * Treats null and -1 (-1 === PlanLimit::UNLIMITED) as Unlimited.
     */
    public function evaluateQuota(User $actor, string $resource): array
    {
        if (! isset(self::RESOURCE_LIMIT_MAP[$resource])) {
            throw new InvalidArgumentException("Unsupported quota resource: '{$resource}'.");
        }

        if ($actor->hasRole(Role::SUPER_ADMIN)) {
            return [
                'allowed'       => true,
                'resource'      => $resource,
                'current_usage' => 0,
                'max_allowed'   => null,
                'is_unlimited'  => true,
                'owner_id'      => $actor->id,
            ];
        }

        $owner   = $this->ownershipResolver->resolveAccountOwner($actor);
        $ownerId = $owner ? (int) $owner->id : (int) $actor->id;

        // Lock owner row when inside an active DB transaction to serialize concurrent creations
        if (DB::transactionLevel() > 0) {
            User::withoutGlobalScopes()->whereKey($ownerId)->lockForUpdate()->first();
        }

        $ownerUser = User::withoutGlobalScopes()->find($ownerId);
        $limit     = $this->resolveEffectiveLimit($ownerId, $ownerUser, $resource);
        $used      = $this->countUsage($ownerId, $ownerUser, $resource);

        $isUnlimited = ($limit === null || $limit === PlanLimit::UNLIMITED);
        $allowed     = $isUnlimited || ($used < $limit);

        return [
            'allowed'       => $allowed,
            'resource'      => $resource,
            'current_usage' => $used,
            'max_allowed'   => $isUnlimited ? null : $limit,
            'is_unlimited'  => $isUnlimited,
            'owner_id'      => $ownerId,
        ];
    }

    /**
     * Enforce quota when config('subscription.enforce_quotas') is enabled.
     * Throws HttpResponseException (HTTP 403) with structured QUOTA_EXCEEDED payload.
     */
    public function assertCanCreate(User $actor, string $resource): void
    {
        if (! config('subscription.enforce_quotas', false)) {
            return;
        }

        $result = $this->evaluateQuota($actor, $resource);

        if ($result['allowed']) {
            return;
        }

        $label = self::RESOURCE_LABELS[$resource] ?? ucfirst($resource);
        $used  = $result['current_usage'];
        $max   = $result['max_allowed'];

        throw new HttpResponseException(response()->json([
            'error'         => true,
            'error_code'    => 'QUOTA_EXCEEDED',
            'resource'      => $resource,
            'current_usage' => $used,
            'max_allowed'   => $max,
            'message'       => "{$label} limit reached ({$used}/{$max} used). Please upgrade your subscription plan in the Subscription Portal to add more.",
        ], 403));
    }

    /**
     * Resolve effective limit for an Account Owner and resource.
     * Returns null or -1 for Unlimited. Never treats null or -1 as 0.
     */
    protected function resolveEffectiveLimit(int $ownerId, ?User $ownerUser, string $resource): ?int
    {
        $subscription = $this->lifecycleService->resolveGoverningSubscription($ownerId);
        $plan         = $subscription?->plan;
        $limits       = $plan?->limits;

        if ($resource === self::RESOURCE_STORES) {
            if ($ownerUser && $ownerUser->store_limit_override !== null) {
                return (int) $ownerUser->store_limit_override;
            }
            if ($limits && $limits->max_stores !== null) {
                return (int) $limits->max_stores;
            }
            if ($plan && $plan->no_of_stores !== null) {
                return (int) $plan->no_of_stores;
            }

            return PlanLimit::UNLIMITED;
        }

        if (! $limits) {
            return PlanLimit::UNLIMITED;
        }

        $column = self::RESOURCE_LIMIT_MAP[$resource];
        $value  = $limits->{$column};

        return $value === null ? PlanLimit::UNLIMITED : (int) $value;
    }

    /**
     * Count current usage across all stores/tenants belonging to the Account Owner.
     */
    protected function countUsage(int $ownerId, ?User $ownerUser, string $resource): int
    {
        if ($resource === self::RESOURCE_STORES) {
            return Store::withoutGlobalScopes()->where('user_id', $ownerId)->count();
        }

        $tenantIds = Store::withoutGlobalScopes()
            ->where('user_id', $ownerId)
            ->pluck('tenant_id')
            ->filter()
            ->unique()
            ->values()
            ->all();

        if (empty($tenantIds) && $ownerUser?->tenant_id) {
            $tenantIds = [$ownerUser->tenant_id];
        }

        if (empty($tenantIds)) {
            return 0;
        }

        return match ($resource) {
            self::RESOURCE_PRODUCTS      => Product::withoutGlobalScopes()->whereIn('tenant_id', $tenantIds)->count(),
            self::RESOURCE_CUSTOMERS     => Customer::withoutGlobalScopes()->whereIn('tenant_id', $tenantIds)->count(),
            self::RESOURCE_SUPPLIERS     => Supplier::withoutGlobalScopes()->whereIn('tenant_id', $tenantIds)->count(),
            self::RESOURCE_WAREHOUSES    => Warehouse::withoutGlobalScopes()->whereIn('tenant_id', $tenantIds)->count(),
            self::RESOURCE_USERS         => User::withoutGlobalScopes()->whereIn('tenant_id', $tenantIds)->count(),
            self::RESOURCE_MONTHLY_SALES => DB::table('sales')
                ->whereIn('tenant_id', $tenantIds)
                ->whereBetween('created_at', [
                    Carbon::now()->startOfMonth(),
                    Carbon::now()->endOfMonth(),
                ])
                ->count(),
            default => 0,
        };
    }
}
