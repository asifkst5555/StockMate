<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\AppBaseController;
use App\Http\Resources\PlanCollection;
use App\Http\Resources\PlanResource;
use App\Http\Resources\SubscriptionCollection;
use App\Http\Resources\SubscriptionResource;
use App\Models\Plan;
use App\Models\SadminSetting;
use App\Models\Store;
use App\Models\Subscription;
use App\Repositories\SubscriptionRepository;
use App\Services\Subscription\SubscriptionOwnershipResolver;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Class SubscriptionAPIController
 */
class SubscriptionAPIController extends AppBaseController
{
    /** @var SubscriptionRepository */
    private $subscriptionRepository;

    /** @var SubscriptionOwnershipResolver */
    private $ownershipResolver;

    public function __construct(
        SubscriptionRepository $subscriptionRepository,
        ?SubscriptionOwnershipResolver $ownershipResolver = null
    ) {
        $this->subscriptionRepository = $subscriptionRepository;
        $this->ownershipResolver = $ownershipResolver ?? app(SubscriptionOwnershipResolver::class);
    }

    public function index(Request $request): SubscriptionCollection
    {
        $perPage = getPageSize($request);
        $subscriptions = $this->subscriptionRepository->getUserSubscriptions($perPage);
        SubscriptionResource::usingWithCollection();

        return new SubscriptionCollection($subscriptions);
    }

    public function getPlans(Request $request)
    {
        $perPage = getPageSize($request);
        $plans = Plan::whereNot('assign_while_register', 1)->paginate($perPage);
        PlanResource::usingWithCollection();

        return new PlanCollection($plans);
    }

    public function getCurrentPlan()
    {
        $currentSubscription = Subscription::where('user_id', Auth::id())->where('status', Subscription::ACTIVE)->first();
        if (!empty($currentSubscription)) {
            $currentSubscription['currency_symbol'] = $currentSubscription->plan->currency->symbol;
            $currentSubscription['used_days'] = round(abs(Carbon::now()->diffInDays($currentSubscription->start_date)));

            $currentSubscription['total_days'] = Carbon::parse($currentSubscription->start_date)->diffInDays(Carbon::parse($currentSubscription->end_date));

            $currentSubscription['remaining_days'] = round($currentSubscription['total_days'] - $currentSubscription['used_days']);
            $perDayPrice = round($currentSubscription->plan_amount / $currentSubscription['total_days'], 2);
            $currentSubscription['remaining_balance'] = round($currentSubscription->plan_amount - ($perDayPrice * $currentSubscription['used_days']));
            $currentSubscription['used_balance'] = round($currentSubscription->plan_amount - $currentSubscription['remaining_balance']);

            return $this->sendResponse($currentSubscription->toArray(), 'Current Plan retrieved successfully');
        }

        return $this->sendError('Current Plan not found');
    }

    public function getComparePlans(Plan $plan)
    {
        $plan['currency_symbol'] = $plan->currency->symbol ?? '';
        $plan['start_date'] = Carbon::now()->format('jS F, Y');
        $end_date = Carbon::now()->addDays(7);
        if ($plan->trial_days > 0) {
            $end_date = Carbon::now()->addDays($plan->trial_days);
        } else {
            if ($plan->frequency == Plan::WEEKLY) {
                $end_date = Carbon::now()->addDays(7)->endOfDay();
            } elseif ($plan->frequency == Plan::MONTHLY) {
                $end_date = Carbon::now()->addMonths(1)->endOfDay();
            } elseif ($plan->frequency == Plan::YEARLY) {
                $end_date = Carbon::now()->addYears(1)->endOfDay();
            } elseif ($plan->frequency == Plan::UNLIMITED) {
                $end_date = Carbon::now()->addYears(1)->endOfDay();
            }
        }
        $plan['end_date'] = $end_date->format('jS F, Y');
        $plan['total_days'] = Carbon::parse($plan['start_date'])->diffInDays(Carbon::parse($plan['end_date']));

        $currentSubscription = Subscription::where('user_id', Auth::id())->where('status', Subscription::ACTIVE)->first();
        if (!empty($currentSubscription)) {
            $totalDays = (int) Carbon::parse($currentSubscription->start_date)->diffInDays($currentSubscription->end_date);
            $usedDays = (int) round(Carbon::parse($currentSubscription->start_date)->diffInDays(Carbon::now()));
            $remainingDays = $totalDays > $usedDays ? $totalDays - $usedDays : 0;
            if ($totalDays == 0) {
                $totalDays = 1;
            }
            $perDayPrice = (int) round($currentSubscription->plan_amount / $totalDays, 2);
            if ($currentSubscription->isExpired()) {
                $remainingBalance = 0.00;
                $usedBalance = 0.00;
            } else {
                $remainingBalance = (int) round($currentSubscription->plan_amount - ($perDayPrice * $usedDays));
                $usedBalance = (int) round($currentSubscription->plan_amount - $remainingBalance);
            }

            $currentSubscription['total_days'] = $totalDays;
            $currentSubscription['used_days'] = $usedDays;
            $currentSubscription['remaining_days'] = $remainingDays;
            $currentSubscription['currency_symbol'] = $currentSubscription->plan->currency->symbol;
            $currentSubscription['start_date'] = Carbon::parse($currentSubscription->start_date)->format('jS F, Y');
            $currentSubscription['end_date'] = Carbon::parse($currentSubscription->end_date)->format('jS F, Y');
            $currentSubscription['total_days'] = $totalDays;
            $currentSubscription['remaining_balance'] = $remainingBalance;
            $currentSubscription['used_balance'] = $usedBalance;
            $payableAmount = $remainingBalance > 0 ? $plan['price'] - $remainingBalance : $plan['price'];
        } else {
            $payableAmount = $plan['price'];
        }
        $plan['payable_amount'] = $payableAmount > 0 ? (int) $payableAmount : 0;

        $data = [
            'current_plan' => $currentSubscription,
            'new_plan' => $plan,
        ];
        return $this->sendResponse($data, 'Current Plan retrieved successfully');
    }

    public function getPaymentMethods()
    {
        $keyName = [
            'manual_payment_enabled',
            'stripe_enabled',
            'paypal_enabled',
            'razorpay_enabled',
            'paystack_enabled',
        ];

        $paymentTypeKeys = [
            'manual_payment_enabled' => Subscription::TYPE_MANUAL,
            'stripe_enabled' => Subscription::TYPE_STRIPE,
            'paypal_enabled' => Subscription::TYPE_PAYPAL,
            'razorpay_enabled' => Subscription::TYPE_RAZORPAY,
            'paystack_enabled' => Subscription::TYPE_PAYSTACK,
        ];

        $settings = SadminSetting::whereIn('key', $keyName)
            ->where('value', 1)
            ->pluck('key')
            ->map(function ($key) use ($paymentTypeKeys) {
                return $paymentTypeKeys[$key] ?? null;
            })
            ->filter()
            ->map(function ($type) {
                return [
                    'type' => $type,
                    'name' => Subscription::PAYMENT_TYPES[$type]
                ];
            })
            ->values();
        $data['payment_methods'] = $settings;
        $data['manual_payment_guide'] = getSadminSettingValue('manual_payment_guide') ?? null;

        return $this->sendResponse($data, 'Payment Methods retrieved successfully');
    }

    public function createSubscription(Request $request)
    {
        $user = Auth::user();

        if (! $this->ownershipResolver->isAccountOwner($user) && ! $this->ownershipResolver->isSuperAdmin($user)) {
            return $this->sendError('Only Account Owners can create or modify subscriptions.', 403);
        }

        $validated = $request->validate([
            'plan_id' => 'required|integer|exists:plans,id',
            'payment_type' => 'required|integer',
            'notes' => 'nullable|string|max:1000',
            'stores' => 'nullable|array',
            'stores.*' => 'integer',
            'attachment' => 'nullable|file|mimes:jpg,jpeg,png,webp,pdf|mimetypes:image/jpeg,image/png,image/webp,application/pdf|max:' . (int) config('subscription.max_receipt_kb', 5120),
        ]);

        $ownerId = $this->ownershipResolver->resolveSubscriptionOwnerId($user) ?? (int) Auth::id();
        $paymentType = (int) $validated['payment_type'];
        $plan = Plan::findOrFail($validated['plan_id']);

        if ($plan->is_active === false) {
            return $this->sendError('Selected plan is not active.', 422);
        }

        if (! empty($validated['stores'])) {
            $uniqueStoreIds = array_values(array_unique(array_map('intval', $validated['stores'])));
            $ownedCount = Store::withoutGlobalScopes()
                ->where('user_id', $ownerId)
                ->whereIn('id', $uniqueStoreIds)
                ->count();
            if ($ownedCount !== count($uniqueStoreIds)) {
                return $this->sendError('Unauthorized store selection.', 403);
            }
        }

        // SEC-A3: Only allow MANUAL (pending approval) or FREE (strictly when DB plan price == 0)
        // Strictly allowlist fields and force user_id = resolved Account Owner; ignore client status/is_paid/amount/discount.
        if ($paymentType === Subscription::TYPE_MANUAL) {
            $this->subscriptionRepository->createSubscription([
                'plan_id' => $plan->id,
                'user_id' => $ownerId,
                'payment_type' => Subscription::TYPE_MANUAL,
                'notes' => $validated['notes'] ?? null,
                'attachment' => $request->file('attachment'),
                'stores' => $validated['stores'] ?? null,
            ]);

            return $this->sendSuccess(__('messages.success.subscription_created'));
        }

        if ($paymentType === Subscription::TYPE_FREE) {
            if ((float) $plan->price > 0) {
                return $this->sendError('Paid plans cannot be activated as free subscriptions.', 422);
            }

            $this->subscriptionRepository->createSubscription([
                'plan_id' => $plan->id,
                'user_id' => $ownerId,
                'payment_type' => Subscription::TYPE_FREE,
                'notes' => $validated['notes'] ?? null,
                'stores' => $validated['stores'] ?? null,
            ]);

            return $this->sendSuccess(__('messages.success.subscription_created'));
        }

        return $this->sendError('Selected payment type is not available', 422);
    }

    public function downloadAttachment(Subscription $subscription)
    {
        $user = Auth::user();

        if (! $this->ownershipResolver->isSuperAdmin($user) && ! $this->ownershipResolver->isAccountOwner($user)) {
            return $this->sendError('Only Account Owners can access subscription receipts.', 403);
        }

        try {
            $this->ownershipResolver->assertCanAccessSubscription($user, $subscription);
        } catch (\Illuminate\Auth\Access\AuthorizationException $e) {
            return $this->sendError('Unauthorized access to subscription receipt.', 403);
        }

        $media = $subscription->getMedia(Subscription::ATTACHMENT)->first();
        if (! $media) {
            return $this->sendError('Receipt attachment not found.', 404);
        }

        $diskName = $media->disk ?: 'local_protected';
        $relativePath = ltrim((string) $media->getPathRelativeToRoot(), '/');

        if ($relativePath === '' || str_contains($relativePath, '..') || str_contains($media->file_name, '..')) {
            return $this->sendError('Invalid attachment path.', 400);
        }

        $disk = \Illuminate\Support\Facades\Storage::disk($diskName);
        if (! $disk->exists($relativePath)) {
            return $this->sendError('Receipt file missing from storage.', 404);
        }

        return $disk->response($relativePath, basename($media->file_name), [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
