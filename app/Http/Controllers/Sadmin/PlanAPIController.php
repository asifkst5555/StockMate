<?php

namespace App\Http\Controllers\Sadmin;

use App\Http\Controllers\AppBaseController;
use App\Http\Requests\CreatePlanRequest;
use App\Http\Requests\UpdatePlanRequest;
use App\Http\Resources\PlanCollection;
use App\Http\Resources\PlanResource;
use App\Models\Plan;
use App\Models\PlanFeature;
use App\Models\Store;
use App\Models\Subscription;
use App\Models\User;
use App\Repositories\PlanRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Class PlanAPIController
 */
class PlanAPIController extends AppBaseController
{
    /** @var PlanRepository */
    private $planRepository;

    public function __construct(PlanRepository $planRepository)
    {
        $this->planRepository = $planRepository;
    }

    public function index(Request $request): PlanCollection
    {
        $perPage = getPageSize($request);
        $plans = $this->planRepository->getPlans($perPage);
        PlanResource::usingWithCollection();

        return new PlanCollection($plans);
    }

    private const PLAN_ALLOWED_FIELDS = [
        'name',
        'tier',
        'price',
        'frequency',
        'assign_while_register',
        'is_active',
        'is_public',
        'trial_days',
        'custom_duration_days',
        'currency_id',
        'no_of_stores',
        'features',
        'max_stores',
        'max_products',
        'max_customers',
        'max_suppliers',
        'max_monthly_sales',
        'max_users',
        'max_warehouses',
    ];

    public function store(CreatePlanRequest $request): PlanResource
    {
        $input = $request->only(self::PLAN_ALLOWED_FIELDS);
        $plan = $this->planRepository->storePlan($input);

        return new PlanResource($plan);
    }

    public function show(Plan $plan): PlanResource
    {
        return new PlanResource($plan);
    }

    /**
     * @return PlanResource|JsonResponse
     */
    public function update(UpdatePlanRequest $request, Plan $plan)
    {
        $input = $request->only(self::PLAN_ALLOWED_FIELDS);
        $plan = $this->planRepository->updatePlan($input, $plan->id);

        return new PlanResource($plan);
    }

    public function destroy(Plan $plan): JsonResponse
    {
        return \Illuminate\Support\Facades\DB::transaction(function () use ($plan) {
            $lockedPlan = Plan::whereKey($plan->id)->lockForUpdate()->first();
            if (! $lockedPlan) {
                return $this->sendError('Plan not found.', 404);
            }

            $totalSubscriptions = \App\Models\Subscription::where('plan_id', $lockedPlan->id)->count();
            if ($totalSubscriptions > 0) {
                $activeSubscriptions = \App\Models\Subscription::where('plan_id', $lockedPlan->id)
                    ->where('status', \App\Models\Subscription::ACTIVE)
                    ->count();

                return response()->json([
                    'success' => false,
                    'error_code' => 'PLAN_HAS_SUBSCRIPTIONS',
                    'message' => $activeSubscriptions > 0
                        ? "Cannot delete plan because {$activeSubscriptions} active subscription(s) reference it. Deactivate the plan instead to preserve subscription history."
                        : "Cannot delete plan because {$totalSubscriptions} historical subscription record(s) reference it. Deactivate the plan instead to preserve subscription history.",
                    'active_subscriptions' => $activeSubscriptions,
                    'total_subscriptions' => $totalSubscriptions,
                    'can_deactivate' => true,
                ], 422);
            }

            if (\App\Models\PrivatePlanOffer::where('plan_id', $lockedPlan->id)->exists()) {
                return response()->json([
                    'success' => false,
                    'error_code' => 'PLAN_HAS_OFFERS',
                    'message' => 'Cannot delete plan because private plan offers reference it. Deactivate the plan instead.',
                    'can_deactivate' => true,
                ], 422);
            }

            $lockedPlan->limits()?->delete();
            $lockedPlan->planFeature()?->delete();
            $this->planRepository->delete($lockedPlan->id);

            return $this->sendSuccess('Plan deleted successfully');
        });
    }

    public function changeDefaultPlan(Plan $plan): JsonResponse
    {

        Plan::where('assign_while_register', true)->update(['assign_while_register' => false]);
        $plan->update(['assign_while_register' => true]);
        return $this->sendSuccess(__('messages.success.default_plan_updated'));
    }

    public function planFeatures(): JsonResponse
    {
        $features = [
            'pos_management',
            'reports',
            'emails_support',
            'sms_support',
            'inventory_management',
            'adjustments',
            'roles_permission',
        ];
        return $this->sendResponse($features, 'Plan features retrieved successfully');
    }

    public function dashboard(): JsonResponse
    {
        $totalPlans = Plan::count();
        $activePlans = Plan::where('is_active', true)->count();
        $inactivePlans = Plan::where('is_active', false)->count();
        $publicPlans = Plan::where('is_public', true)->count();
        $privatePlans = Plan::where('is_public', false)->count();

        $plansWithSubscribers = Plan::whereHas('subscriptions', function ($q) {
            $q->where('status', Subscription::ACTIVE);
        })->count();

        $subscriptionsByPlan = Plan::withCount(['subscriptions' => function ($q) {
            $q->where('status', Subscription::ACTIVE);
        }])->get()->map(function ($plan) {
            return [
                'id' => $plan->id,
                'name' => $plan->name,
                'tier' => $plan->tier ?? 'standard',
                'active_subscribers' => $plan->subscriptions_count,
            ];
        });

        $tierCounts = Plan::selectRaw('tier, count(*) as count')
            ->groupBy('tier')
            ->pluck('count', 'tier')
            ->all();

        return $this->sendResponse([
            'total_plans' => $totalPlans,
            'active_plans' => $activePlans,
            'inactive_plans' => $inactivePlans,
            'public_plans' => $publicPlans,
            'private_plans' => $privatePlans,
            'plans_with_subscribers' => $plansWithSubscribers,
            'active_subscriptions_by_plan' => $subscriptionsByPlan,
            'tier_breakdown' => $tierCounts,
        ], 'Plan dashboard statistics retrieved successfully');
    }

    public function toggleActive(Plan $plan): JsonResponse
    {
        $plan->update(['is_active' => ! $plan->is_active]);

        return $this->sendResponse(new PlanResource($plan), 'Plan status updated successfully');
    }

    public function togglePublic(Plan $plan): JsonResponse
    {
        $plan->update(['is_public' => ! $plan->is_public]);

        return $this->sendResponse(new PlanResource($plan), 'Plan visibility updated successfully');
    }

    public function changeUserPlan(Request $request)
    {
        $validated = $request->validate([
            'plan_id' => 'required|exists:plans,id',
            'user_id' => 'required|exists:users,id',
        ]);

        $user = User::withoutGlobalScope('tenant')->find($validated['user_id']);
        $plan = Plan::find($validated['plan_id']);
        $data = [];
        $currentSubscription = Subscription::where('user_id', $user->id)->where('status', Subscription::ACTIVE)->first();
        if (!empty($currentSubscription)) {
            $data['current_plan_stores'] = $currentSubscription->plan->no_of_stores ?? 0;
        }
        $data['new_plan_stores'] = $plan->no_of_stores ?? 0;
        $userStores = Store::where('user_id', $user->id)->get();
        $data['user_stores_count'] = $userStores->count();
        $data['user_active_stores'] = $userStores->where('status', 1)->count();
        $data['user_stores'] = $userStores->where('status', 1)->map(function ($store) use ($user) {
            return [
                'id' => $store->id,
                'active' => $store->tenant_id == $user->tenant_id,
                'name' => $store->name,
            ];
        })->toArray();

        return $this->sendResponse($data, 'Success');
    }
}
