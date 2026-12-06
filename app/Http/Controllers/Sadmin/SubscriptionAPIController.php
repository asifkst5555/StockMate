<?php

namespace App\Http\Controllers\Sadmin;

use App\Http\Controllers\AppBaseController;
use App\Http\Requests\AdminExtendGraceRequest;
use App\Http\Requests\AdminExtendTrialRequest;
use App\Http\Requests\AdminSubscriptionActionRequest;
use App\Http\Resources\SubscriptionCollection;
use App\Http\Resources\SubscriptionResource;
use App\Http\Resources\TransactionCollection;
use App\Http\Resources\TransactionResource;
use App\Models\Plan;
use App\Models\Role;
use App\Models\Store;
use App\Models\Subscription;
use App\Models\SubscriptionAuditLog;
use App\Models\User;
use App\Models\UserStore;
use App\Repositories\SubscriptionRepository;
use App\Repositories\TransactionRepository;
use App\Services\Subscription\SubscriptionAuditService;
use App\Services\Subscription\SubscriptionGracePeriodService;
use App\Services\Subscription\SubscriptionTrialService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;

/**
 * Class SubscriptionAPIController
 */
class SubscriptionAPIController extends AppBaseController
{
    /** @var SubscriptionRepository */
    private $subscriptionRepository;

    protected SubscriptionTrialService $trialService;
    protected SubscriptionGracePeriodService $gracePeriodService;
    protected SubscriptionAuditService $auditService;

    public function __construct(
        SubscriptionRepository $subscriptionRepository,
        ?SubscriptionTrialService $trialService = null,
        ?SubscriptionGracePeriodService $gracePeriodService = null,
        ?SubscriptionAuditService $auditService = null
    ) {
        $this->subscriptionRepository = $subscriptionRepository;
        $this->trialService = $trialService ?? app(SubscriptionTrialService::class);
        $this->gracePeriodService = $gracePeriodService ?? app(SubscriptionGracePeriodService::class);
        $this->auditService = $auditService ?? app(SubscriptionAuditService::class);
    }

    public function getActiveSubscriptions(Request $request): SubscriptionCollection
    {
        abort_unless(auth()->user()?->hasRole(Role::SUPER_ADMIN), 403, 'Unauthorized.');

        $validated = $request->validate([
            'search' => 'nullable|string|max:150',
            'effective_status' => 'nullable|string|in:ALL,ACTIVE,TRIAL,GRACE_PERIOD,EXPIRED,SUSPENDED,CANCELLED,PENDING_PAYMENT',
            'plan_id' => 'nullable|integer|min:1',
            'payment_type' => 'nullable|integer|in:0,1,2,3,4,5',
            'start_date_from' => 'nullable|date',
            'start_date_to' => 'nullable|date',
            'end_date_from' => 'nullable|date',
            'end_date_to' => 'nullable|date',
            'created_from' => 'nullable|date',
            'created_to' => 'nullable|date',
            'min_amount' => 'nullable|numeric|min:0',
            'max_amount' => 'nullable|numeric|min:0',
            'billing_type' => 'nullable|string|in:free,paid',
            'trial_filter' => 'nullable|string|in:trial,non_trial',
            'grace_filter' => 'nullable|string|in:in_grace,has_grace',
            'user_id' => 'nullable|integer|min:1',
            'store_id' => 'nullable|integer|min:1',
            'sort_by' => 'nullable|string|in:id,created_at,start_date,end_date,payable_amount,status',
            'sort_dir' => 'nullable|string|in:asc,desc',
            'page_size' => 'nullable|integer|in:10,25,50,100',
            'per_page' => 'nullable|integer|in:10,25,50,100',
        ]);

        $perPage = (int) ($validated['page_size'] ?? $validated['per_page'] ?? getPageSize($request));
        if (! in_array($perPage, [10, 25, 50, 100], true)) {
            $perPage = 10;
        }

        $result = $this->subscriptionRepository->searchAdminSubscriptions($validated, $perPage);

        SubscriptionResource::usingWithCollection();

        return (new SubscriptionCollection($result['paginator']))->additional([
            'status_counts' => $result['status_counts'],
            'plans' => $result['plans'],
        ]);
    }

    public function getCashPaymentRequests(Request $request): SubscriptionCollection
    {
        $perPage = getPageSize($request);
        $subscriptions = $this->subscriptionRepository->getManualSubscriptions($perPage);
        SubscriptionResource::usingWithCollection();

        return new SubscriptionCollection($subscriptions);
    }

    public function show(Subscription $subscription): SubscriptionResource
    {
        return new SubscriptionResource($subscription);
    }

    public function updateStatus(Request $request, Subscription $subscription)
    {
        $validated = $request->validate([
            'status' => 'required|integer|in:' . Subscription::ACTIVE . ',' . Subscription::REJECTED,
            'reason' => 'nullable|string|max:500',
        ]);

        if ($subscription->status != Subscription::PENDING) {
            return $this->sendError('Status can\'t be updated', 422);
        }

        $targetStatus = (int) $validated['status'];
        $reason = trim((string) ($validated['reason'] ?? ''));
        if ($reason === '') {
            $reason = $targetStatus === Subscription::ACTIVE
                ? 'Subscription approved by Super Admin'
                : 'Subscription rejected by Super Admin';
        }

        \Illuminate\Support\Facades\DB::transaction(function () use ($subscription, $targetStatus, $reason) {
            $lockedSub = Subscription::whereKey($subscription->id)->lockForUpdate()->firstOrFail();
            if ($lockedSub->status != Subscription::PENDING) {
                throw new \Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException('Status can\'t be updated');
            }

            $previousState = [
                'status' => (int) $lockedSub->status,
                'is_paid' => (int) $lockedSub->is_paid,
            ];

            if ($targetStatus === Subscription::ACTIVE) {
                $storeUser = User::withoutGlobalScope('tenant')->find($lockedSub->user_id);
                $userStores = Store::where('user_id', $lockedSub->user_id)->get();

                if ($lockedSub->data) {
                    $decodedData = json_decode($lockedSub->data);
                    $dataActiveStore = null;
                    $activeStoreTenantId = $decodedData->active_store ?? null;
                    $dataStores = $decodedData->stores ?? [];
                    if ($activeStoreTenantId) {
                        $dataActiveStore = Store::where('tenant_id', $activeStoreTenantId)->first();
                    }

                    if ($dataStores) {
                        Store::where('user_id', $lockedSub->user_id)
                            ->whereNotIn('id', $dataStores)
                            ->update(['status' => 0]);

                        if ($dataActiveStore && $storeUser) {
                            $dataActiveStore->update(['status' => 1]);
                            $storeUser->update(['tenant_id' => $dataActiveStore->tenant_id]);
                        }

                        $disabledStores = Store::where('user_id', $lockedSub->user_id)->where('status', 0)->get();
                        foreach ($disabledStores as $store) {
                            UserStore::where('store_id', $store->id)->delete();
                            $disabledStoresUsers = User::withoutGlobalScope('tenant')->where('tenant_id', $store->tenant_id)->get();
                            foreach ($disabledStoresUsers as $disabledStoreUser) {
                                $firstActiveStore = UserStore::where('user_id', $disabledStoreUser->id)->first();
                                if ($firstActiveStore && $firstActiveStore->store && $firstActiveStore->store->tenant_id) {
                                    $disabledStoreUser->update(['tenant_id' => $firstActiveStore->store->tenant_id]);
                                }
                            }
                        }
                    }
                }

                $activeStores = Store::where('user_id', $lockedSub->user_id)->where('status', 1)->get();
                $planLimit = (int) ($lockedSub->plan->no_of_stores ?? 1);
                $override = ($storeUser && $storeUser->store_limit_override !== null)
                    ? (int) $storeUser->store_limit_override
                    : null;
                $effectiveLimit = $override !== null ? $override : $planLimit;

                // SEC-A3: Respect unlimited (-1) plans & fix == comparison bug
                if ($effectiveLimit !== \App\Services\StoreLimitService::UNLIMITED && $effectiveLimit >= 0 && $activeStores->count() > $effectiveLimit) {
                    $storeIdsToDisable = $activeStores->sortBy('id')->pluck('id')->slice($effectiveLimit)->values()->toArray();
                    $disableStores = Store::whereIn('id', $storeIdsToDisable)->get();
                    $fallbackActive = $activeStores->sortBy('id')->first();
                    foreach ($disableStores as $store) {
                        if ($storeUser && $storeUser->tenant_id == $store->tenant_id && $fallbackActive) {
                            $storeUser->update(['tenant_id' => $fallbackActive->tenant_id]);
                        }
                        $store->status = 0;
                        $store->save();
                    }
                }
            }

            $lockedSub->update([
                'status' => $targetStatus,
                'is_paid' => $targetStatus === Subscription::ACTIVE ? 1 : 0,
            ]);

            if ($lockedSub->status == Subscription::ACTIVE) {
                Subscription::where('user_id', $lockedSub->user_id)
                    ->whereNot('id', $lockedSub->id)
                    ->where('status', Subscription::ACTIVE)
                    ->update(['status' => Subscription::INACTIVE]);
            }

            app(\App\Services\Subscription\SubscriptionAuditService::class)->record(
                \App\Services\Subscription\SubscriptionAuditService::ACTION_STATUS_UPDATED,
                $lockedSub,
                null,
                auth()->user(),
                $previousState,
                [
                    'status' => (int) $lockedSub->status,
                    'is_paid' => (int) $lockedSub->is_paid,
                ],
                $reason
            );
        });

        return $this->sendSuccess(__('messages.success.status_updated'));
    }

    public function endDateUpdate(Request $request, Subscription $subscription)
    {
        $validated = $request->validate([
            'end_date' => [
                'required',
                'date',
                'after:' . Carbon::now()->toDateTimeString(),
            ],
            'reason' => 'nullable|string|max:500',
        ]);

        $previousEndDate = $subscription->end_date ? Carbon::parse($subscription->end_date)->toDateTimeString() : null;
        $reason = trim((string) ($validated['reason'] ?? '')) ?: 'Subscription end date updated by Super Admin';

        \Illuminate\Support\Facades\DB::transaction(function () use ($subscription, $validated, $previousEndDate, $reason) {
            $lockedSub = Subscription::whereKey($subscription->id)->lockForUpdate()->firstOrFail();
            $lockedSub->update([
                'end_date' => $validated['end_date'],
            ]);

            app(\App\Services\Subscription\SubscriptionAuditService::class)->record(
                \App\Services\Subscription\SubscriptionAuditService::ACTION_SUBSCRIPTION_EXTENDED,
                $lockedSub,
                null,
                auth()->user(),
                ['end_date' => $previousEndDate],
                ['end_date' => $lockedSub->end_date ? Carbon::parse($lockedSub->end_date)->toDateTimeString() : $validated['end_date']],
                $reason
            );
        });

        return $this->sendSuccess('Subscription end date updated successfully');
    }

    public function getTransactions(Request $request): TransactionCollection
    {
        $perPage = getPageSize($request);
        $transactions = App::make(TransactionRepository::class)->getTransactions($perPage);
        TransactionResource::usingWithCollection();

        return new TransactionCollection($transactions);
    }

    public function assignTrial(Request $request): JsonResponse
    {
        $adminAssignEnabled = getSadminSettingValue('trial_admin_assign_enabled', true);
        if ($adminAssignEnabled !== null && ((string) $adminAssignEnabled === '0' || ! (bool) $adminAssignEnabled)) {
            return $this->sendError('Manual trial assignment by administrators is currently disabled in trial settings.', 422);
        }

        $validated = $request->validate([
            'user_id' => 'required|integer',
            'plan_id' => 'required|integer|exists:plans,id',
            'duration_type' => 'required|in:3,5,7,custom',
            'custom_days' => 'required_if:duration_type,custom|nullable|integer|min:1|max:365',
            'reason' => 'required|string|min:3|max:1000',
        ]);

        $targetUser = User::withoutGlobalScope('tenant')->findOrFail($validated['user_id']);
        $plan = Plan::findOrFail($validated['plan_id']);

        if (! $plan->is_active) {
            return $this->sendError('The selected plan is not active.', 422);
        }

        $effectiveDays = $validated['duration_type'] === 'custom'
            ? (int) $validated['custom_days']
            : (int) $validated['duration_type'];

        try {
            $subscription = $this->trialService->startTrial(
                accountOwner: $targetUser,
                plan: $plan,
                trialDays: $effectiveDays,
                actor: auth()->user(),
                reason: $validated['reason'],
                isAdminAssigned: true
            );

            return $this->sendResponse(new SubscriptionResource($subscription), 'Free trial assigned successfully.');
        } catch (\DomainException $e) {
            return $this->sendError($e->getMessage(), 422);
        } catch (\InvalidArgumentException $e) {
            return $this->sendError($e->getMessage(), 422);
        }
    }

    public function revokeTrial(Request $request, Subscription $subscription): JsonResponse
    {
        $validated = $request->validate([
            'reason' => 'required|string|min:3|max:1000',
        ]);

        try {
            $updated = $this->trialService->revokeTrial(
                $subscription,
                auth()->user(),
                $validated['reason']
            );

            return $this->sendResponse(new SubscriptionResource($updated), 'Trial revoked successfully.');
        } catch (\DomainException $e) {
            return $this->sendError($e->getMessage(), 422);
        } catch (\InvalidArgumentException $e) {
            return $this->sendError($e->getMessage(), 422);
        }
    }

    public function extendTrial(AdminExtendTrialRequest $request, Subscription $subscription): JsonResponse
    {
        try {
            $updated = $this->trialService->grantTrialDays(
                $subscription,
                (int) $request->input('days'),
                auth()->user(),
                $request->input('reason')
            );

            return $this->sendResponse(new SubscriptionResource($updated), 'Trial extended successfully');
        } catch (\DomainException $e) {
            return $this->sendError($e->getMessage(), 422);
        }
    }

    public function extendGrace(AdminExtendGraceRequest $request, Subscription $subscription): JsonResponse
    {
        try {
            $updated = $this->gracePeriodService->extendGracePeriod(
                $subscription,
                (int) $request->input('days'),
                auth()->user(),
                $request->input('reason')
            );

            return $this->sendResponse(new SubscriptionResource($updated), 'Grace period extended successfully');
        } catch (\DomainException $e) {
            return $this->sendError($e->getMessage(), 422);
        }
    }

    public function suspend(AdminSubscriptionActionRequest $request, Subscription $subscription): JsonResponse
    {
        if ($subscription->status === Subscription::INACTIVE) {
            return $this->sendError('Subscription is already suspended / inactive.', 422);
        }

        $previous = $subscription->toArray();
        $subscription->status = Subscription::INACTIVE;
        $subscription->save();

        $this->auditService->record(
            SubscriptionAuditService::ACTION_SUSPENDED,
            $subscription,
            $subscription->user,
            auth()->user(),
            $previous,
            $subscription->toArray(),
            $request->input('reason')
        );

        return $this->sendResponse(new SubscriptionResource($subscription), 'Subscription suspended successfully');
    }

    public function reactivate(AdminSubscriptionActionRequest $request, Subscription $subscription): JsonResponse
    {
        if ($subscription->status === Subscription::ACTIVE) {
            return $this->sendError('Subscription is already active.', 422);
        }

        $previous = $subscription->toArray();
        $subscription->status = Subscription::ACTIVE;
        $subscription->save();

        $this->auditService->record(
            SubscriptionAuditService::ACTION_REACTIVATED,
            $subscription,
            $subscription->user,
            auth()->user(),
            $previous,
            $subscription->toArray(),
            $request->input('reason')
        );

        return $this->sendResponse(new SubscriptionResource($subscription), 'Subscription reactivated successfully');
    }

    public function cancel(AdminSubscriptionActionRequest $request, Subscription $subscription): JsonResponse
    {
        if ($subscription->status === Subscription::REJECTED) {
            return $this->sendError('Subscription is already cancelled.', 422);
        }

        $previous = $subscription->toArray();
        $subscription->status = Subscription::REJECTED;
        $subscription->save();

        $this->auditService->record(
            SubscriptionAuditService::ACTION_CANCELLED,
            $subscription,
            $subscription->user,
            auth()->user(),
            $previous,
            $subscription->toArray(),
            $request->input('reason')
        );

        return $this->sendResponse(new SubscriptionResource($subscription), 'Subscription cancelled successfully');
    }

    public function history(Subscription $subscription): JsonResponse
    {
        $auditLogs = SubscriptionAuditLog::with(['performer'])
            ->where(function ($q) use ($subscription) {
                $q->where('subscription_id', $subscription->id)
                    ->orWhere('user_id', $subscription->user_id);
            })
            ->latest('id')
            ->get();

        return $this->sendResponse($auditLogs, 'Subscription history retrieved successfully');
    }
}
