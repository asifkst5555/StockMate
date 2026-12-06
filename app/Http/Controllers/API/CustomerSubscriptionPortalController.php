<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\AppBaseController;
use App\Models\Customer;
use App\Models\Plan;
use App\Models\PrivatePlanOffer;
use App\Models\PrivatePlanTarget;
use App\Models\Product;
use App\Models\Store;
use App\Models\Subscription;
use App\Models\Supplier;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Warehouse;
use App\Repositories\SubscriptionRepository;
use App\Services\Subscription\PrivatePlanOfferService;
use App\Services\Subscription\SubscriptionAccessService;
use App\Services\Subscription\SubscriptionAuditService;
use App\Services\Subscription\SubscriptionLifecycleService;
use App\Services\Subscription\SubscriptionOwnershipResolver;
use App\Services\Subscription\SubscriptionPricingService;
use App\Services\Subscription\SubscriptionTrialService;
use Carbon\Carbon;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Phase 4 — Customer Subscription Portal API
 *
 * All endpoints are protected by auth:sanctum, verified, active_user middleware (registered in routes/api.php).
 * Ownership resolution uses SubscriptionOwnershipResolver for all subscription queries;
 * Auth::id() is never used directly for subscription data.
 */
class CustomerSubscriptionPortalController extends AppBaseController
{
    protected SubscriptionOwnershipResolver $ownershipResolver;
    protected SubscriptionLifecycleService  $lifecycleService;
    protected SubscriptionAccessService     $accessService;
    protected SubscriptionPricingService    $pricingService;
    protected PrivatePlanOfferService       $offerService;
    protected SubscriptionAuditService      $auditService;
    protected SubscriptionRepository        $subscriptionRepository;
    protected SubscriptionTrialService      $trialService;

    public function __construct(
        SubscriptionOwnershipResolver $ownershipResolver,
        SubscriptionLifecycleService  $lifecycleService,
        SubscriptionAccessService     $accessService,
        SubscriptionPricingService    $pricingService,
        PrivatePlanOfferService       $offerService,
        SubscriptionAuditService      $auditService,
        SubscriptionRepository        $subscriptionRepository,
        SubscriptionTrialService      $trialService
    ) {
        $this->ownershipResolver      = $ownershipResolver;
        $this->lifecycleService       = $lifecycleService;
        $this->accessService          = $accessService;
        $this->pricingService         = $pricingService;
        $this->offerService           = $offerService;
        $this->auditService           = $auditService;
        $this->subscriptionRepository = $subscriptionRepository;
        $this->trialService           = $trialService;
    }

    // ─────────────────────────────────────────────────
    // 1. GET /api/account/subscription
    //    Returns lifecycle-enriched current subscription + access mode.
    // ─────────────────────────────────────────────────
    public function currentSubscription(): JsonResponse
    {
        $user    = Auth::user();
        $summary = $this->accessService->getAccessSummary($user);
        $lc      = $summary['lifecycle'];

        // Load subscription record for display if one exists
        $sub = null;
        if ($lc['subscription_id']) {
            $sub = Subscription::with('plan.currency', 'plan.limits', 'plan.planFeature')
                ->find($lc['subscription_id']);
        }

        $data = [
            'access_mode'          => $summary['access_mode'],
            'can_read'             => $summary['can_read'],
            'can_write'            => $summary['can_write'],
            'is_read_only'         => $summary['is_read_only'],
            'is_grace_period'      => $summary['is_grace_period'],
            'is_restricted'        => $summary['is_restricted'],
            'lifecycle_state'      => $lc['lifecycle_state'],
            'is_trial'             => $lc['is_trial'],
            'is_in_grace'          => $lc['is_in_grace'],
            'days_remaining'       => $lc['days_remaining'],
            'grace_days_remaining' => $lc['grace_days_remaining'],
            'has_pending_renewal'  => $lc['has_pending_renewal'],
            'pending_renewal_id'   => $lc['pending_renewal_id'],
            'owner_id'                      => $lc['owner_id'],
            'is_owner'                      => $lc['is_owner'],
            'lifecycle_enforcement_enabled' => (bool) config('subscription.enforce_lifecycle_access', false),
            'subscription'                  => $sub ? $this->formatSubscription($sub) : null,
        ];

        return $this->sendResponse($data, 'Subscription portal data retrieved successfully.');
    }

    // ─────────────────────────────────────────────────
    // 2. GET /api/account/subscription/usage
    //    Returns per-tenant quota usage counts (safe null handling).
    // ─────────────────────────────────────────────────
    public function usageMetrics(): JsonResponse
    {
        $user    = Auth::user();
        $owner   = $this->ownershipResolver->resolveAccountOwner($user);
        $ownerId = $owner ? $owner->id : $user->id;

        // Resolve all tenant_ids belonging to the Account Owner (supports multi-store owners)
        $ownerUser  = User::withoutGlobalScopes()->find($ownerId);
        $tenantIds  = Store::where('user_id', $ownerId)
            ->pluck('tenant_id')
            ->filter()
            ->unique()
            ->values()
            ->all();

        if (empty($tenantIds) && $ownerUser?->tenant_id) {
            $tenantIds = [$ownerUser->tenant_id];
        }

        // Get governing subscription + plan limits
        $sub    = $this->resolveGoverningSubscriptionForOwner($ownerId);
        $plan   = $sub?->plan ?? null;
        $limits = $plan?->limits ?? null; // PlanLimit or null

        // Count actual usage across all stores owned by the Account Owner
        $storesCount     = Store::withoutGlobalScopes()->where('user_id', $ownerId)->count();
        $productsCount   = ! empty($tenantIds) ? Product::withoutGlobalScopes()->whereIn('tenant_id', $tenantIds)->count() : 0;
        $customersCount  = ! empty($tenantIds) ? Customer::withoutGlobalScopes()->whereIn('tenant_id', $tenantIds)->count() : 0;
        $suppliersCount  = ! empty($tenantIds) ? Supplier::withoutGlobalScopes()->whereIn('tenant_id', $tenantIds)->count() : 0;
        $warehousesCount = ! empty($tenantIds) ? Warehouse::withoutGlobalScopes()->whereIn('tenant_id', $tenantIds)->count() : 0;
        $usersCount      = ! empty($tenantIds) ? User::withoutGlobalScopes()->whereIn('tenant_id', $tenantIds)->count() : 0;

        // For monthly sales: count Sale records this month across owner's tenants
        $salesCount = 0;
        if (! empty($tenantIds)) {
            $salesCount = DB::table('sales')
                ->whereIn('tenant_id', $tenantIds)
                ->whereYear('created_at', Carbon::now()->year)
                ->whereMonth('created_at', Carbon::now()->month)
                ->count();
        }

        // Plan store limit: respect customer-specific override, then plan_limits, then plan->no_of_stores
        $override   = $ownerUser?->store_limit_override !== null ? (int) $ownerUser->store_limit_override : null;
        $storeLimit = $override !== null ? $override : ($limits?->max_stores ?? ($plan?->no_of_stores ?? -1));

        $data = [
            'plan_id'   => $plan?->id,
            'plan_name' => $plan?->name,
            'quotas'    => [
                'stores'         => $this->formatQuota($storesCount, $storeLimit),
                'products'       => $this->formatQuota($productsCount, $limits?->max_products ?? -1),
                'customers'      => $this->formatQuota($customersCount, $limits?->max_customers ?? -1),
                'suppliers'      => $this->formatQuota($suppliersCount, $limits?->max_suppliers ?? -1),
                'warehouses'     => $this->formatQuota($warehousesCount, $limits?->max_warehouses ?? -1),
                'users'          => $this->formatQuota($usersCount, $limits?->max_users ?? -1),
                'monthly_sales'  => $this->formatQuota($salesCount, $limits?->max_monthly_sales ?? -1),
            ],
        ];

        return $this->sendResponse($data, 'Usage metrics retrieved successfully.');
    }

    // ─────────────────────────────────────────────────
    // 3. GET /api/account/subscription/plans
    //    Public plan catalog: active + public only.
    // ─────────────────────────────────────────────────
    public function publicPlanCatalog(): JsonResponse
    {
        $plans = Plan::where('is_active', true)
            ->where('is_public', true)
            ->with(['limits', 'planFeature', 'currency'])
            ->orderBy('price', 'asc')
            ->get()
            ->map(function (Plan $plan) {
                return $this->formatPlan($plan);
            });

        return $this->sendResponse($plans, 'Public plan catalog retrieved successfully.');
    }

    // ─────────────────────────────────────────────────
    // 4. POST /api/account/subscription/validate-offer
    //    Validate a private offer code for the calling Account Owner.
    //    Sub-users are blocked (403).
    // ─────────────────────────────────────────────────
    public function validateOffer(Request $request): JsonResponse
    {
        $user = Auth::user();

        if (! $this->ownershipResolver->isAccountOwner($user) && ! $this->ownershipResolver->isSuperAdmin($user)) {
            return $this->sendError('Only Account Owners can validate private offers.', 403);
        }

        $validated = $request->validate([
            'offer_code' => 'required|string|max:100',
            'plan_id'    => 'nullable|integer|exists:plans,id',
        ]);

        $offer = PrivatePlanOffer::where('offer_code', $validated['offer_code'])->first();

        if (! $offer) {
            return $this->sendError('Offer code not found.', 404);
        }

        if (! $this->offerService->isOfferAvailableForUser($offer, $user)) {
            return $this->sendError('This offer is not available for your account or has expired.', 422);
        }

        $plan = $offer->plan;

        if (! $plan || ! $plan->is_active) {
            return $this->sendError('The plan associated with this offer is no longer active.', 422);
        }

        if (! empty($validated['plan_id']) && (int) $validated['plan_id'] !== (int) $plan->id) {
            return $this->sendError('This offer is not valid for the selected plan.', 422);
        }

        try {
            $pricing = $this->pricingService->calculateOfferPrice($plan, $offer);
        } catch (DomainException $e) {
            return $this->sendError($e->getMessage(), 422);
        }

        return $this->sendResponse([
            'offer_id'        => $offer->id,
            'offer_code'      => $offer->offer_code,
            'plan'            => $this->formatPlan($plan),
            'pricing'         => $pricing,
            'expires_at'      => $offer->expires_at?->toDateTimeString(),
            'max_redemptions' => $offer->max_redemptions,
            'redemptions'     => $offer->redemptions_count,
        ], 'Offer validated successfully.');
    }

    // ─────────────────────────────────────────────────
    // 5. POST /api/account/subscription/redeem-offer
    //    Redeem an assigned private offer. Account Owners only.
    // ─────────────────────────────────────────────────
    public function redeemOffer(Request $request): JsonResponse
    {
        $user = Auth::user();

        if (! $this->ownershipResolver->isAccountOwner($user) && ! $this->ownershipResolver->isSuperAdmin($user)) {
            return $this->sendError('Only Account Owners can redeem private offers.', 403);
        }

        $validated = $request->validate([
            'offer_code'   => 'required|string|max:100',
            'payment_type' => 'required|integer',
            'notes'        => 'nullable|string|max:1000',
        ]);

        $offer = PrivatePlanOffer::where('offer_code', $validated['offer_code'])->first();

        if (! $offer) {
            return $this->sendError('Offer code not found.', 404);
        }

        if (! $this->offerService->isOfferAvailableForUser($offer, $user)) {
            return $this->sendError('This offer is not available for your account or has expired.', 422);
        }

        $plan        = $offer->plan;
        $paymentType = (int) $validated['payment_type'];

        if (! $plan || ! $plan->is_active) {
            return $this->sendError('The plan associated with this offer is no longer active.', 422);
        }

        // Only MANUAL or FREE are allowed (same as existing createSubscription)
        if (! in_array($paymentType, [Subscription::TYPE_MANUAL, Subscription::TYPE_FREE], true)) {
            return $this->sendError('Selected payment type is not available for offer redemption.', 422);
        }

        try {
            $pricing = $this->pricingService->calculateOfferPrice($plan, $offer);
        } catch (DomainException $e) {
            return $this->sendError($e->getMessage(), 422);
        }

        if ($paymentType === Subscription::TYPE_FREE && (float) $pricing['final_price'] > 0) {
            return $this->sendError('Paid offers cannot be redeemed as free subscriptions.', 422);
        }

        $redeemedSubscription = null;
        $availabilityError    = null;

        DB::transaction(function () use ($plan, $offer, $paymentType, $validated, $user, $pricing, &$redeemedSubscription, &$availabilityError) {
            $lockedOffer = PrivatePlanOffer::whereKey($offer->id)->lockForUpdate()->first();
            if (! $lockedOffer || ! $this->offerService->isOfferAvailableForUser($lockedOffer, $user)) {
                $availabilityError = 'This offer is not available for your account or has expired.';

                return;
            }

            $redeemedSubscription = $this->subscriptionRepository->createSubscription([
                'plan_id'              => $plan->id,
                'user_id'              => $user->id,
                'payment_type'         => $paymentType,
                'offer_id'             => $lockedOffer->id,
                'offer_payable_amount' => $pricing['final_price'],
                'notes'                => $validated['notes'] ?? null,
            ]);

            PrivatePlanTarget::where('offer_id', $lockedOffer->id)
                ->where('user_id', $user->id)
                ->where('status', PrivatePlanTarget::STATUS_AVAILABLE)
                ->update([
                    'status'      => PrivatePlanTarget::STATUS_REDEEMED,
                    'redeemed_at' => Carbon::now(),
                ]);

            $lockedOffer->increment('redemptions_count');

            $this->auditService->record(
                SubscriptionAuditService::ACTION_OFFER_REDEEMED,
                $redeemedSubscription,
                $user,
                $user,
                [],
                [
                    'offer_id'    => $lockedOffer->id,
                    'offer_code'  => $lockedOffer->offer_code,
                    'final_price' => $pricing['final_price'],
                    'status'      => $redeemedSubscription->status,
                ],
                "Redeemed private offer {$lockedOffer->offer_code}"
            );
        });

        if ($availabilityError !== null) {
            return $this->sendError($availabilityError, 422);
        }

        $message = $paymentType === Subscription::TYPE_FREE
            ? 'Offer redeemed and subscription activated successfully.'
            : 'Offer redeemed successfully. Your subscription is pending approval.';

        return $this->sendSuccess($message);
    }

    // ─────────────────────────────────────────────────
    // 5B. GET /api/account/subscription/trial-options
    //     Retrieve trial eligibility and available durations for customer.
    // ─────────────────────────────────────────────────
    public function trialOptions(): JsonResponse
    {
        $user = Auth::user();

        if (! $this->ownershipResolver->isAccountOwner($user) && ! $this->ownershipResolver->isSuperAdmin($user)) {
            return $this->sendError('Only Account Owners can access trial options.', 403);
        }

        $options = $this->trialService->getTrialOptions($user);

        return $this->sendResponse($options, 'Trial options retrieved successfully.');
    }

    // ─────────────────────────────────────────────────
    // 5C. POST /api/account/subscription/start-trial
    //     Customer self-service trial initiation.
    // ─────────────────────────────────────────────────
    public function startTrial(Request $request): JsonResponse
    {
        $user = Auth::user();

        if (! $this->ownershipResolver->isAccountOwner($user) && ! $this->ownershipResolver->isSuperAdmin($user)) {
            return $this->sendError('Only Account Owners can initiate a trial.', 403);
        }

        $validated = $request->validate([
            'plan_id'    => 'required|integer|exists:plans,id',
            'trial_days' => 'required|integer',
        ]);

        $plan = Plan::findOrFail($validated['plan_id']);

        if (! $plan->is_active) {
            return $this->sendError('Selected plan is not active.', 422);
        }

        $trialDays = (int) $validated['trial_days'];

        // Enforce supported self-service durations
        if (! in_array($trialDays, SubscriptionTrialService::ALLOWED_SELF_SERVICE_DURATIONS, true)) {
            return $this->sendError('Invalid trial duration selected. Allowed durations: 3, 5, or 7 days.', 422);
        }

        try {
            $subscription = $this->trialService->startTrial(
                accountOwner: $user,
                plan: $plan,
                trialDays: $trialDays,
                actor: $user,
                reason: "Customer self-service {$trialDays}-day free trial started."
            );

            return $this->sendResponse(
                $this->formatSubscription($subscription->load('plan.currency')),
                'Free trial started successfully!'
            );
        } catch (\DomainException $e) {
            return $this->sendError($e->getMessage(), 422);
        } catch (\InvalidArgumentException $e) {
            return $this->sendError($e->getMessage(), 422);
        }
    }

    // ─────────────────────────────────────────────────
    // 6. GET /api/account/subscription/history
    //    Tenant-isolated subscription history for the Account Owner.
    // ─────────────────────────────────────────────────
    public function subscriptionHistory(Request $request): JsonResponse
    {
        $user    = Auth::user();
        $owner   = $this->ownershipResolver->resolveAccountOwner($user);
        $ownerId = $owner ? $owner->id : $user->id;

        $perPage = min(max(1, (int) $request->input('per_page', 15)), 100);
        $page    = max(1, (int) $request->input('page', 1));

        $subscriptions = Subscription::with(['plan.currency'])
            ->where('user_id', $ownerId)
            ->orderByDesc('created_at')
            ->paginate($perPage, ['*'], 'page', $page);

        $data = $subscriptions->through(function (Subscription $sub) {
            return [
                'id'              => $sub->id,
                'plan_id'         => $sub->plan_id,
                'plan_name'       => $sub->plan?->name,
                'plan_tier'       => $sub->plan?->tier,
                'payment_type'    => $sub->payment_type,
                'payment_type_label' => Subscription::PAYMENT_TYPES[$sub->payment_type] ?? 'Unknown',
                'status'          => $sub->status,
                'status_label'    => $this->getStatusLabel($sub->status),
                'is_paid'         => (bool) $sub->is_paid,
                'plan_amount'     => $sub->plan_amount,
                'start_date'      => $sub->start_date,
                'end_date'        => $sub->end_date,
                'trial_ends_at'   => $sub->trial_ends_at,
                'grace_period_ends_at' => $sub->grace_period_ends_at,
                'created_at'      => $sub->created_at,
                'currency_symbol' => $sub->plan?->currency?->symbol,
            ];
        });

        return $this->sendResponse($data, 'Subscription history retrieved successfully.');
    }

    // ─────────────────────────────────────────────────
    // 7. GET /api/account/subscription/payments
    //    Read-only transaction records for the Account Owner.
    // ─────────────────────────────────────────────────
    public function paymentHistory(Request $request): JsonResponse
    {
        $user    = Auth::user();
        $owner   = $this->ownershipResolver->resolveAccountOwner($user);
        $ownerId = $owner ? $owner->id : $user->id;

        $perPage = min(max(1, (int) $request->input('per_page', 15)), 100);
        $page    = max(1, (int) $request->input('page', 1));

        $transactions = Transaction::where('user_id', $ownerId)
            ->orderByDesc('created_at')
            ->paginate($perPage, ['*'], 'page', $page);

        $data = $transactions->through(function (Transaction $tx) {
            return [
                'id'                       => $tx->id,
                'transaction_id'           => $tx->transaction_id,
                'amount'                   => $tx->amount,
                'type'                     => $tx->type,
                'status'                   => $tx->status,
                'status_label'             => $tx->status === Transaction::PAID ? 'Paid' : 'Unpaid',
                'created_at'               => $tx->created_at,
            ];
        });

        return $this->sendResponse($data, 'Payment history retrieved successfully.');
    }

    // ─────────────────────────────────────────────────
    // Private helpers
    // ─────────────────────────────────────────────────

    /**
     * Resolve the governing (highest-precedence) subscription for an owner user ID.
     * Replicates the logic from SubscriptionLifecycleService::resolveGoverningSubscription.
     */
    private function resolveGoverningSubscriptionForOwner(int $ownerId): ?Subscription
    {
        // Priority: ACTIVE > latest PENDING > latest INACTIVE (grace/suspended)
        $active = Subscription::with(['plan.currency', 'plan.limits'])
            ->where('user_id', $ownerId)
            ->where('status', Subscription::ACTIVE)
            ->where(function ($q) {
                $q->whereNull('end_date')->orWhere('end_date', '>=', Carbon::now());
            })
            ->latest('id')
            ->first();

        if ($active) {
            return $active;
        }

        // Fall back to most recent overall
        return Subscription::with(['plan.currency', 'plan.limits'])
            ->where('user_id', $ownerId)
            ->latest('id')
            ->first();
    }

    private function formatSubscription(Subscription $sub): array
    {
        return [
            'id'                   => $sub->id,
            'plan_id'              => $sub->plan_id,
            'plan_name'            => $sub->plan?->name,
            'plan_tier'            => $sub->plan?->tier,
            'payment_type'         => $sub->payment_type,
            'payment_type_label'   => Subscription::PAYMENT_TYPES[$sub->payment_type] ?? 'Unknown',
            'status'               => $sub->status,
            'status_label'         => $this->getStatusLabel($sub->status),
            'is_paid'              => (bool) $sub->is_paid,
            'plan_amount'          => $sub->plan_amount,
            'start_date'           => $sub->start_date,
            'end_date'             => $sub->end_date,
            'trial_ends_at'        => $sub->trial_ends_at,
            'grace_period_ends_at' => $sub->grace_period_ends_at,
            'offer_id'             => $sub->offer_id,
            'created_at'           => $sub->created_at,
            'currency_symbol'      => $sub->plan?->currency?->symbol,
            'plan'                 => $sub->plan ? $this->formatPlan($sub->plan) : null,
        ];
    }

    private function formatPlan(Plan $plan): array
    {
        $limits = $plan->limits;

        return [
            'id'              => $plan->id,
            'name'            => $plan->name,
            'description'     => $plan->description,
            'tier'            => $plan->tier,
            'price'           => $plan->price,
            'currency_symbol' => $plan->currency?->symbol,
            'currency_code'   => $plan->currency?->code,
            'frequency'       => $plan->frequency,
            'frequency_label' => $this->getFrequencyLabel($plan->frequency),
            'trial_days'      => $plan->trial_days,
            'is_active'       => (bool) $plan->is_active,
            'is_public'       => (bool) $plan->is_public,
            'no_of_stores'    => $plan->no_of_stores,
            'limits'          => $limits ? [
                'max_stores'         => $limits->max_stores,
                'max_products'       => $limits->max_products,
                'max_customers'      => $limits->max_customers,
                'max_suppliers'      => $limits->max_suppliers,
                'max_monthly_sales'  => $limits->max_monthly_sales,
                'max_users'          => $limits->max_users,
                'max_warehouses'     => $limits->max_warehouses,
            ] : null,
            'features'        => $plan->planFeature ? [
                'inventory_management' => (bool) $plan->planFeature->inventory_management,
                'hrm'                  => (bool) $plan->planFeature->hrm,
                'barcode'              => (bool) $plan->planFeature->barcode,
                'pos'                  => (bool) $plan->planFeature->pos,
            ] : null,
        ];
    }

    private function formatQuota(int $used, int $limit): array
    {
        $isUnlimited = $limit === -1;
        $percentage  = ($isUnlimited || $limit === 0) ? 0 : min(100, (int) round(($used / $limit) * 100));

        return [
            'used'         => $used,
            'limit'        => $isUnlimited ? null : $limit,
            'is_unlimited' => $isUnlimited,
            'percentage'   => $isUnlimited ? 0 : $percentage,
            'is_over'      => !$isUnlimited && $used > $limit,
        ];
    }

    private function getStatusLabel(int $status): string
    {
        return match ($status) {
            Subscription::ACTIVE   => 'Active',
            Subscription::INACTIVE => 'Inactive',
            Subscription::PENDING  => 'Pending',
            Subscription::REJECTED => 'Rejected',
            default                => 'Unknown',
        };
    }

    private function getFrequencyLabel(int $frequency): string
    {
        return match ($frequency) {
            Plan::WEEKLY    => 'Weekly',
            Plan::MONTHLY   => 'Monthly',
            Plan::YEARLY    => 'Yearly',
            Plan::UNLIMITED => 'Unlimited',
            default         => 'Unknown',
        };
    }
}
