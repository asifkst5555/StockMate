<?php

namespace App\Services\Subscription;

use App\Models\Role;
use App\Models\Subscription;
use App\Models\User;
use Carbon\Carbon;

class SubscriptionLifecycleService
{
    public const STATE_TRIAL = 'TRIAL';
    public const STATE_ACTIVE = 'ACTIVE';
    public const STATE_PENDING_PAYMENT = 'PENDING_PAYMENT';
    public const STATE_PAST_DUE = 'PAST_DUE';
    public const STATE_GRACE_PERIOD = 'GRACE_PERIOD';
    public const STATE_SUSPENDED = 'SUSPENDED';
    public const STATE_EXPIRED = 'EXPIRED';
    public const STATE_CANCELLED = 'CANCELLED';

    protected SubscriptionOwnershipResolver $ownershipResolver;

    public function __construct(?SubscriptionOwnershipResolver $ownershipResolver = null)
    {
        $this->ownershipResolver = $ownershipResolver ?? app(SubscriptionOwnershipResolver::class);
    }

    /**
     * Authoritatively evaluate the current lifecycle state of a subscription record.
     * Pure evaluation; does not mutate any database record.
     */
    public function evaluateLifecycleState(?Subscription $subscription): string
    {
        if ($subscription === null) {
            return self::STATE_EXPIRED;
        }

        $status = (int) $subscription->status;

        if ($status === Subscription::REJECTED) {
            return self::STATE_CANCELLED;
        }

        if ($status === Subscription::PENDING) {
            return self::STATE_PENDING_PAYMENT;
        }

        $tz = config('app.timezone', 'UTC') ?: 'UTC';
        $now = Carbon::now($tz);
        $endDate = $this->parseLifecycleBoundary($subscription->end_date, $tz, true);
        $trialEndsAt = $this->parseLifecycleBoundary($subscription->trial_ends_at, $tz, true);
        $graceEndsAt = $this->parseLifecycleBoundary($subscription->grace_period_ends_at, $tz, true);

        if ($status === Subscription::INACTIVE) {
            if ($endDate && $now->greaterThan($endDate)) {
                return self::STATE_EXPIRED;
            }

            return self::STATE_SUSPENDED;
        }

        if ($status === Subscription::ACTIVE) {
            // Check active trial
            if ($trialEndsAt !== null && $now->lessThanOrEqualTo($trialEndsAt) && (int) $subscription->is_paid === 0) {
                return self::STATE_TRIAL;
            }

            // Check standard active period
            if ($endDate !== null && $now->lessThanOrEqualTo($endDate)) {
                return self::STATE_ACTIVE;
            }

            // Past end_date: check grace period
            if ($graceEndsAt !== null && $now->lessThanOrEqualTo($graceEndsAt)) {
                return self::STATE_GRACE_PERIOD;
            }

            // Grace period elapsed
            return self::STATE_EXPIRED;
        }

        return self::STATE_EXPIRED;
    }

    /**
     * Resolve the governing subscription for an account owner.
     *
     * Precedence:
     * 1. Active unexpired subscription (or trial) takes precedence over pending renewals.
     * 2. Active subscription currently inside its grace period.
     * 3. Latest subscription record (pending payment, expired, suspended, or cancelled).
     */
    public function resolveGoverningSubscription(int $ownerId): ?Subscription
    {
        $now = Carbon::now();

        // 1. Look for an active, unexpired subscription (including active trial)
        $activeSubscription = Subscription::with('plan')
            ->where('user_id', $ownerId)
            ->where('status', Subscription::ACTIVE)
            ->where('end_date', '>=', $now)
            ->latest('id')
            ->first();

        if ($activeSubscription) {
            return $activeSubscription;
        }

        // 2. Look for an active subscription currently within its grace period
        $graceSubscription = Subscription::with('plan')
            ->where('user_id', $ownerId)
            ->where('status', Subscription::ACTIVE)
            ->whereNotNull('grace_period_ends_at')
            ->where('grace_period_ends_at', '>=', $now)
            ->latest('id')
            ->first();

        if ($graceSubscription) {
            return $graceSubscription;
        }

        // 3. Fall back to the latest subscription record (e.g. pending payment, expired, suspended, cancelled)
        return Subscription::with('plan')
            ->where('user_id', $ownerId)
            ->latest('id')
            ->first();
    }

    /**
     * Evaluate the governing lifecycle state for a given user (or sub-user).
     */
    public function evaluateUserLifecycle(User $user): array
    {
        if ($user->hasRole(Role::SUPER_ADMIN)) {
            return [
                'user_id' => $user->id,
                'owner_id' => $user->id,
                'is_owner' => true,
                'is_super_admin' => true,
                'lifecycle_state' => self::STATE_ACTIVE,
                'subscription_id' => null,
                'plan_id' => null,
                'plan_name' => 'Super Admin Bypass',
                'is_trial' => false,
                'is_in_grace' => false,
                'has_pending_renewal' => false,
                'pending_renewal_id' => null,
                'days_remaining' => null,
                'grace_days_remaining' => null,
            ];
        }

        $owner = $this->ownershipResolver->resolveAccountOwner($user);
        $ownerId = $owner ? (int) $owner->id : (int) $user->id;

        $subscription = $this->resolveGoverningSubscription($ownerId);

        $state = $this->evaluateLifecycleState($subscription);

        // Detect pending renewal
        $pendingRenewal = Subscription::where('user_id', $ownerId)
            ->where('status', Subscription::PENDING)
            ->latest('id')
            ->first();

        $hasPendingRenewal = false;
        $pendingRenewalId = null;

        if ($pendingRenewal) {
            $hasPendingRenewal = true;
            $pendingRenewalId = (int) $pendingRenewal->id;
        }

        $now = Carbon::now();
        $daysRemaining = 0;
        $graceDaysRemaining = 0;
        $isTrial = false;
        $isInGrace = false;

        if ($subscription) {
            $endDate = $subscription->end_date ? Carbon::parse($subscription->end_date) : null;
            $trialEndsAt = $subscription->trial_ends_at ? Carbon::parse($subscription->trial_ends_at) : null;
            $graceEndsAt = $subscription->grace_period_ends_at ? Carbon::parse($subscription->grace_period_ends_at) : null;

            if ($state === self::STATE_TRIAL && $trialEndsAt) {
                $daysRemaining = max(0, (int) ceil($now->floatDiffInDays($trialEndsAt, false)));
                $isTrial = true;
            } elseif ($endDate && $endDate->isFuture()) {
                $daysRemaining = max(0, (int) ceil($now->floatDiffInDays($endDate, false)));
            }

            if ($state === self::STATE_GRACE_PERIOD && $graceEndsAt) {
                $graceDaysRemaining = max(0, (int) ceil($now->floatDiffInDays($graceEndsAt, false)));
                $isInGrace = true;
            }
        }

        return [
            'user_id' => $user->id,
            'owner_id' => $ownerId,
            'is_owner' => $user->id === $ownerId,
            'is_super_admin' => false,
            'lifecycle_state' => $state,
            'subscription_id' => $subscription?->id,
            'plan_id' => $subscription?->plan_id,
            'plan_name' => $subscription?->plan?->name,
            'status' => $subscription?->status,
            'is_paid' => (bool) $subscription?->is_paid,
            'is_trial' => $isTrial,
            'is_in_grace' => $isInGrace,
            'has_pending_renewal' => $hasPendingRenewal,
            'pending_renewal_id' => $pendingRenewalId,
            'start_date' => $subscription?->start_date,
            'end_date' => $subscription?->end_date,
            'trial_ends_at' => $subscription?->trial_ends_at,
            'grace_period_ends_at' => $subscription?->grace_period_ends_at,
            'days_remaining' => $daysRemaining,
            'grace_days_remaining' => $graceDaysRemaining,
        ];
    }

    /**
     * Parse a subscription boundary timestamp consistently in the app timezone.
     * Date-only strings or midnight timestamps (00:00:00) extend through end-of-day.
     */
    private function parseLifecycleBoundary(mixed $value, string $timezone, bool $endOfDayIfDateOnly = false): ?Carbon
    {
        if (empty($value)) {
            return null;
        }

        if ($value instanceof Carbon) {
            $dt = $value->copy()->setTimezone($timezone);
        } else {
            $raw = trim((string) $value);
            $dt = Carbon::parse($raw, $timezone);
            if ($endOfDayIfDateOnly && preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw)) {
                return $dt->endOfDay();
            }
        }

        if ($endOfDayIfDateOnly && $dt->format('H:i:s') === '00:00:00') {
            return $dt->endOfDay();
        }

        return $dt;
    }
}
