<?php

namespace App\Services\Subscription;

use App\Models\Plan;
use App\Models\Role;
use App\Models\Subscription;
use App\Models\User;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class SubscriptionTrialService
{
    public const DURATION_3 = 3;
    public const DURATION_5 = 5;
    public const DURATION_7 = 7;
    public const ALLOWED_SELF_SERVICE_DURATIONS = [self::DURATION_3, self::DURATION_5, self::DURATION_7];

    protected SubscriptionAuditService $auditService;
    protected SubscriptionOwnershipResolver $ownershipResolver;

    public function __construct(
        ?SubscriptionAuditService $auditService = null,
        ?SubscriptionOwnershipResolver $ownershipResolver = null
    ) {
        $this->auditService = $auditService ?? app(SubscriptionAuditService::class);
        $this->ownershipResolver = $ownershipResolver ?? app(SubscriptionOwnershipResolver::class);
    }

    /**
     * Check whether an Account Owner is eligible to receive a free trial.
     * Must be Role::ADMIN and must not possess any existing trial or active subscription history.
     */
    public function isEligibleForTrial(User $accountOwner, bool $isSuperAdmin = false): bool
    {
        $status = $this->checkTrialEligibility($accountOwner, $isSuperAdmin);
        return $status['eligible'];
    }

    /**
     * Detailed trial eligibility check returning status and reason.
     */
    public function checkTrialEligibility(User $accountOwner, bool $isSuperAdmin = false): array
    {
        if (! $accountOwner->hasRole(Role::ADMIN) && ! $accountOwner->hasRole(Role::SUPER_ADMIN)) {
            return [
                'eligible' => false,
                'reason' => 'Only Account Owners can initiate a trial.',
            ];
        }

        if ((int) $accountOwner->status !== 1) {
            return [
                'eligible' => false,
                'reason' => 'Account is suspended or deactivated.',
            ];
        }

        $selfServiceEnabled = getSadminSettingValue('trial_self_service_enabled', true);
        if ($selfServiceEnabled !== null && ((string) $selfServiceEnabled === '0' || ! (bool) $selfServiceEnabled) && ! $isSuperAdmin) {
            return [
                'eligible' => false,
                'reason' => 'Self-service trials are currently disabled.',
            ];
        }

        // Active subscription check
        $hasActiveSubscription = Subscription::where('user_id', $accountOwner->id)
            ->where('status', Subscription::ACTIVE)
            ->where('end_date', '>=', Carbon::now())
            ->exists();

        if ($hasActiveSubscription) {
            return [
                'eligible' => false,
                'reason' => 'Your account already has an active subscription.',
            ];
        }

        // Repeat trial protection
        $allowRepeat = (bool) (getSadminSettingValue('trial_allow_repeat', true) ?? config('subscription.trial_allow_repeat', false));
        if (! $allowRepeat && ! $isSuperAdmin) {
            $hasExistingTrial = Subscription::where('user_id', $accountOwner->id)
                ->whereNotNull('trial_ends_at')
                ->exists();

            if ($hasExistingTrial) {
                return [
                    'eligible' => false,
                    'reason' => 'Free trial has already been used on this account.',
                ];
            }
        }

        return [
            'eligible' => true,
            'reason' => null,
        ];
    }

    /**
     * Get trial options available for the given user.
     */
    public function getTrialOptions(User $accountOwner): array
    {
        $eligibility = $this->checkTrialEligibility($accountOwner);
        $settings = [
            'trial_duration_3_enabled' => (bool) (getSadminSettingValue('trial_duration_3_enabled', true) ?? true),
            'trial_duration_5_enabled' => (bool) (getSadminSettingValue('trial_duration_5_enabled', true) ?? true),
            'trial_duration_7_enabled' => (bool) (getSadminSettingValue('trial_duration_7_enabled', true) ?? true),
        ];

        $durations = [];
        if ($settings['trial_duration_3_enabled']) {
            $durations[] = ['days' => self::DURATION_3, 'label' => '3 Days (Short Trial)'];
        }
        if ($settings['trial_duration_5_enabled']) {
            $durations[] = ['days' => self::DURATION_5, 'label' => '5 Days (Standard Trial)'];
        }
        if ($settings['trial_duration_7_enabled']) {
            $durations[] = ['days' => self::DURATION_7, 'label' => '7 Days (Extended Trial)'];
        }

        $plans = Plan::with(['currency', 'limits', 'planFeature'])
            ->where('is_active', true)
            ->where('is_public', true)
            ->orderBy('price', 'asc')
            ->get();

        return [
            'is_eligible' => $eligibility['eligible'],
            'ineligibility_reason' => $eligibility['reason'],
            'durations' => $durations,
            'plans' => $plans,
            'requires_plan' => (bool) (getSadminSettingValue('trial_requires_plan', true) ?? config('subscription.trial_requires_plan', true)),
            'terms' => 'Free trials provide full system access. No credit card required. Account data is preserved upon trial expiration.',
        ];
    }

    /**
     * Provision and start a free trial for an Account Owner.
     * Wrapped in a pessimistic-locking database transaction to eliminate race conditions.
     *
     * @throws DomainException|InvalidArgumentException
     */
    public function startTrial(
        User $accountOwner,
        Plan $plan,
        ?int $trialDays = null,
        ?User $actor = null,
        ?string $reason = null,
        bool $isAdminAssigned = false
    ): Subscription {
        if (! $accountOwner->hasRole(Role::ADMIN) && ! $accountOwner->hasRole(Role::SUPER_ADMIN)) {
            throw new DomainException("Only Account Owners (Role::ADMIN) are eligible to initiate a trial.");
        }

        $effectiveDays = $trialDays ?? (int) config('subscription.default_trial_days', 7);
        $maxDays = (int) (getSadminSettingValue('trial_max_custom_days', true) ?? config('subscription.max_trial_extension_days', 60));

        if ($effectiveDays <= 0) {
            throw new InvalidArgumentException("Trial days must be a positive integer greater than zero.");
        }

        if ($effectiveDays > $maxDays) {
            throw new DomainException("Requested trial duration ({$effectiveDays} days) exceeds maximum allowable limit ({$maxDays} days).");
        }

        if (! $isAdminAssigned && ! in_array($effectiveDays, self::ALLOWED_SELF_SERVICE_DURATIONS, true)) {
            throw new DomainException("Custom trial durations ({$effectiveDays} days) can only be assigned by an administrator.");
        }

        if (! $isAdminAssigned) {
            $durationKey = "trial_duration_{$effectiveDays}_enabled";
            $isDurationEnabled = (bool) (getSadminSettingValue($durationKey, true) ?? true);
            if (! $isDurationEnabled) {
                throw new DomainException("The {$effectiveDays}-day trial duration is currently disabled.");
            }
        }

        if ($isAdminAssigned) {
            $adminAssignEnabled = getSadminSettingValue('trial_admin_assign_enabled', true);
            if ($adminAssignEnabled !== null && ((string) $adminAssignEnabled === '0' || ! (bool) $adminAssignEnabled)) {
                throw new DomainException("Manual trial assignment by administrators is currently disabled in trial settings.");
            }

            if ($reason === null || trim($reason) === '') {
                throw new InvalidArgumentException("A valid non-empty reason is mandatory for administrative trial assignment.");
            }
        }

        return DB::transaction(function () use ($accountOwner, $plan, $effectiveDays, $actor, $reason, $isAdminAssigned) {
            // Lock user row against concurrent trial provisioning
            User::withoutGlobalScopes()
                ->where('id', $accountOwner->id)
                ->lockForUpdate()
                ->first();

            $eligibility = $this->checkTrialEligibility($accountOwner, $isAdminAssigned);
            if (! $eligibility['eligible'] && ! $isAdminAssigned) {
                throw new DomainException($eligibility['reason'] ?? "Account Owner #{$accountOwner->id} is not eligible for a trial.");
            }

            // Deactivate any existing active trials or pending requests when an admin overrides or assigns
            if ($isAdminAssigned) {
                Subscription::where('user_id', $accountOwner->id)
                    ->where('status', Subscription::ACTIVE)
                    ->update(['status' => Subscription::INACTIVE]);
            }

            $startDate = Carbon::now();
            $trialEndsAt = Carbon::now()->addDays($effectiveDays)->endOfDay();
            $graceDays = (int) config('subscription.default_grace_period_days', 5);
            $gracePeriodEndsAt = (clone $trialEndsAt)->addDays($graceDays)->endOfDay();

            $subscription = Subscription::create([
                'user_id' => $accountOwner->id,
                'plan_id' => $plan->id,
                'offer_id' => null,
                'transaction_id' => null,
                'payment_type' => Subscription::TYPE_FREE,
                'plan_amount' => $plan->price ?? 0,
                'payable_amount' => 0,
                'plan_frequency' => $plan->frequency ?? 1,
                'start_date' => $startDate,
                'end_date' => $trialEndsAt,
                'trial_ends_at' => $trialEndsAt,
                'grace_period_ends_at' => $gracePeriodEndsAt,
                'status' => Subscription::ACTIVE,
                'is_paid' => 0,
                'notes' => $reason ?? ($isAdminAssigned ? "Admin assigned {$effectiveDays}-day trial." : "{$effectiveDays}-day self-service trial started."),
            ]);

            $actionType = $isAdminAssigned
                ? SubscriptionAuditService::ACTION_TRIAL_ASSIGNED
                : SubscriptionAuditService::ACTION_TRIAL_STARTED;

            $this->auditService->record(
                $actionType,
                $subscription,
                $accountOwner,
                $actor ?? $accountOwner,
                [],
                $subscription->toArray(),
                $reason ?? "Trial provisioned ({$effectiveDays} days).",
                [
                    'trial_days' => $effectiveDays,
                    'is_admin_assigned' => $isAdminAssigned,
                    'plan_id' => $plan->id,
                ]
            );

            return $subscription;
        });
    }

    /**
     * Revoke an active trial subscription.
     *
     * @throws DomainException|InvalidArgumentException
     */
    public function revokeTrial(
        Subscription $subscription,
        User $actor,
        string $reason
    ): Subscription {
        if (trim($reason) === '') {
            throw new InvalidArgumentException("A valid non-empty reason is mandatory for revoking a trial.");
        }

        return DB::transaction(function () use ($subscription, $actor, $reason) {
            /** @var Subscription $lockedSub */
            $lockedSub = Subscription::where('id', $subscription->id)->lockForUpdate()->firstOrFail();
            $previousState = $lockedSub->toArray();

            if ($lockedSub->trial_ends_at === null) {
                throw new DomainException("Subscription #{$lockedSub->id} is not a trial subscription.");
            }

            if ($lockedSub->status === Subscription::INACTIVE && $lockedSub->end_date && Carbon::parse($lockedSub->end_date)->isPast()) {
                throw new DomainException("Trial is already inactive/revoked.");
            }

            $lockedSub->status = Subscription::INACTIVE;
            $lockedSub->trial_ends_at = Carbon::now();
            $lockedSub->end_date = Carbon::now();
            $lockedSub->save();

            $this->auditService->record(
                SubscriptionAuditService::ACTION_TRIAL_REVOKED,
                $lockedSub,
                $lockedSub->user,
                $actor,
                $previousState,
                $lockedSub->toArray(),
                $reason,
                ['revoked_at' => Carbon::now()->toIso8601String()]
            );

            return $lockedSub;
        });
    }

    /**
     * Grant additional trial days to an existing subscription.
     * Enforces non-empty reason and maximum allowable extension thresholds.
     *
     * @throws DomainException|InvalidArgumentException
     */
    public function grantTrialDays(
        Subscription $subscription,
        int $days,
        User $actor,
        string $reason
    ): Subscription {
        if ($days <= 0) {
            throw new InvalidArgumentException("Trial extension days must be greater than zero.");
        }

        $maxDays = (int) config('subscription.max_trial_extension_days', 60);
        if ($days > $maxDays) {
            throw new DomainException("Trial extension of {$days} days exceeds maximum allowable limit of {$maxDays} days.");
        }

        if (trim($reason) === '') {
            throw new InvalidArgumentException("A valid non-empty reason is mandatory for granting trial days.");
        }

        return DB::transaction(function () use ($subscription, $days, $actor, $reason) {
            /** @var Subscription $lockedSub */
            $lockedSub = Subscription::where('id', $subscription->id)->lockForUpdate()->firstOrFail();
            $previousState = $lockedSub->toArray();

            $baseDate = $lockedSub->trial_ends_at ? Carbon::parse($lockedSub->trial_ends_at) : Carbon::parse($lockedSub->end_date);
            $newTrialEnd = $baseDate->isPast()
                ? Carbon::now()->addDays($days)->endOfDay()
                : $baseDate->copy()->addDays($days)->endOfDay();

            $lockedSub->trial_ends_at = $newTrialEnd;

            if ($lockedSub->end_date === null || Carbon::parse($lockedSub->end_date)->lessThan($newTrialEnd)) {
                $lockedSub->end_date = $newTrialEnd;
            }

            $graceDays = (int) config('subscription.default_grace_period_days', 5);
            $lockedSub->grace_period_ends_at = (clone $newTrialEnd)->addDays($graceDays)->endOfDay();
            $lockedSub->status = Subscription::ACTIVE;
            $lockedSub->save();

            $this->auditService->record(
                SubscriptionAuditService::ACTION_TRIAL_EXTENDED,
                $lockedSub,
                null,
                $actor,
                $previousState,
                $lockedSub->toArray(),
                $reason,
                ['extension_days' => $days]
            );

            return $lockedSub;
        });
    }
}
