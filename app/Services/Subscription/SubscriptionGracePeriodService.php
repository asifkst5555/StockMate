<?php

namespace App\Services\Subscription;

use App\Models\Subscription;
use App\Models\User;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class SubscriptionGracePeriodService
{
    protected SubscriptionAuditService $auditService;

    public function __construct(?SubscriptionAuditService $auditService = null)
    {
        $this->auditService = $auditService ?? app(SubscriptionAuditService::class);
    }

    /**
     * Calculate grace period end timestamp given an end date and optional custom grace days.
     */
    public function calculateGracePeriodEnd(Carbon|string $endDate, ?int $graceDays = null): Carbon
    {
        $days = $graceDays ?? (int) config('subscription.default_grace_period_days', 5);
        $base = is_string($endDate) ? Carbon::parse($endDate) : $endDate->copy();

        return $base->addDays($days)->endOfDay();
    }

    /**
     * Check whether a subscription is currently inside its active grace period window.
     */
    public function isInGracePeriod(Subscription $subscription): bool
    {
        if (empty($subscription->end_date) || empty($subscription->grace_period_ends_at)) {
            return false;
        }

        $now = Carbon::now();
        $endDate = Carbon::parse($subscription->end_date);
        $graceEndsAt = Carbon::parse($subscription->grace_period_ends_at);

        return $now->greaterThan($endDate) && $now->lessThanOrEqualTo($graceEndsAt);
    }

    /**
     * Check whether the grace period for a subscription has completely ended.
     */
    public function hasGracePeriodEnded(Subscription $subscription): bool
    {
        $now = Carbon::now();

        if (empty($subscription->grace_period_ends_at)) {
            if (empty($subscription->end_date)) {
                return false;
            }

            return $now->greaterThan(Carbon::parse($subscription->end_date));
        }

        return $now->greaterThan(Carbon::parse($subscription->grace_period_ends_at));
    }

    /**
     * Extend grace period days for a subscription under administrative authority.
     * Enforces non-empty reason and maximum allowable extension thresholds.
     *
     * @throws DomainException|InvalidArgumentException
     */
    public function extendGracePeriod(
        Subscription $subscription,
        int $days,
        User $actor,
        string $reason
    ): Subscription {
        if ($days <= 0) {
            throw new InvalidArgumentException("Grace extension days must be greater than zero.");
        }

        $maxDays = (int) config('subscription.max_grace_extension_days', 30);
        if ($days > $maxDays) {
            throw new DomainException("Grace period extension of {$days} days exceeds maximum allowable limit of {$maxDays} days.");
        }

        if (trim($reason) === '') {
            throw new InvalidArgumentException("A valid non-empty reason is mandatory for extending grace period.");
        }

        return DB::transaction(function () use ($subscription, $days, $actor, $reason) {
            /** @var Subscription $lockedSub */
            $lockedSub = Subscription::where('id', $subscription->id)->lockForUpdate()->firstOrFail();
            $previousState = $lockedSub->toArray();

            $baseDate = $lockedSub->grace_period_ends_at
                ? Carbon::parse($lockedSub->grace_period_ends_at)
                : ($lockedSub->end_date ? Carbon::parse($lockedSub->end_date) : Carbon::now());

            $newGrace = $baseDate->isPast()
                ? Carbon::now()->addDays($days)->endOfDay()
                : $baseDate->copy()->addDays($days)->endOfDay();

            $lockedSub->grace_period_ends_at = $newGrace;
            $lockedSub->save();

            $this->auditService->record(
                SubscriptionAuditService::ACTION_GRACE_PERIOD_EXTENDED,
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
