<?php

namespace App\Services\Subscription;

use App\Models\Subscription;
use App\Models\SubscriptionAuditLog;
use App\Models\User;
use InvalidArgumentException;

class SubscriptionAuditService
{
    public const ACTION_PLAN_ASSIGNED = 'plan_assigned';
    public const ACTION_PLAN_CHANGED = 'plan_changed';
    public const ACTION_TRIAL_STARTED = 'trial_started';
    public const ACTION_TRIAL_GRANTED = 'trial_granted';
    public const ACTION_TRIAL_EXTENDED = 'trial_extended';
    public const ACTION_TRIAL_ASSIGNED = 'trial_assigned';
    public const ACTION_TRIAL_REVOKED = 'trial_revoked';
    public const ACTION_SUBSCRIPTION_CREATED = 'subscription_created';
    public const ACTION_SUBSCRIPTION_RENEWED = 'subscription_renewed';
    public const ACTION_SUBSCRIPTION_EXTENDED = 'subscription_extended';
    public const ACTION_GRACE_PERIOD_ENTERED = 'grace_period_entered';
    public const ACTION_GRACE_PERIOD_EXTENDED = 'grace_period_extended';
    public const ACTION_SUSPENDED = 'suspended';
    public const ACTION_REACTIVATED = 'reactivated';
    public const ACTION_CANCELLED = 'cancelled';
    public const ACTION_OFFER_ASSIGNED = 'offer_assigned';
    public const ACTION_OFFER_REVOKED = 'offer_revoked';
    public const ACTION_OFFER_REDEEMED = 'offer_redeemed';
    public const ACTION_STATUS_UPDATED = 'status_updated';
    public const ACTION_PRICE_OVERRIDDEN = 'price_overridden';
    public const ACTION_PLAN_LIMIT_MODIFIED = 'plan_limit_modified';

    /**
     * Actions that strictly require a non-empty administrative justification reason.
     */
    protected const MANDATORY_REASON_ACTIONS = [
        self::ACTION_TRIAL_EXTENDED,
        self::ACTION_TRIAL_ASSIGNED,
        self::ACTION_TRIAL_REVOKED,
        self::ACTION_SUBSCRIPTION_EXTENDED,
        self::ACTION_GRACE_PERIOD_EXTENDED,
        self::ACTION_SUSPENDED,
        self::ACTION_REACTIVATED,
        self::ACTION_CANCELLED,
        self::ACTION_OFFER_ASSIGNED,
        self::ACTION_OFFER_REVOKED,
        self::ACTION_STATUS_UPDATED,
        self::ACTION_PRICE_OVERRIDDEN,
        self::ACTION_PLAN_LIMIT_MODIFIED,
    ];

    /**
     * Record an immutable audit log entry.
     *
     * @throws InvalidArgumentException
     */
    public function record(
        string $actionType,
        ?Subscription $subscription = null,
        ?User $targetUser = null,
        ?User $actor = null,
        array $previousState = [],
        array $newState = [],
        ?string $reason = null,
        array $meta = []
    ): SubscriptionAuditLog {
        if (in_array($actionType, self::MANDATORY_REASON_ACTIONS, true)) {
            if ($reason === null || trim($reason) === '') {
                throw new InvalidArgumentException("A valid non-empty reason is mandatory for administrative action: '{$actionType}'.");
            }
        }

        $userId = $targetUser?->id ?? $subscription?->user_id;
        $performedBy = $actor?->id ?? (auth()->check() ? auth()->id() : null);

        $ipAddress = null;
        $userAgent = null;

        try {
            if (function_exists('request') && request()) {
                $ipAddress = request()->ip();
                $userAgent = request()->userAgent();
            }
        } catch (\Throwable $e) {
            // CLI or unit testing environments without HTTP request context
        }

        return SubscriptionAuditLog::create([
            'subscription_id' => $subscription?->id,
            'user_id' => $userId,
            'performed_by' => $performedBy,
            'action_type' => $actionType,
            'previous_state' => $previousState,
            'new_state' => $newState,
            'reason' => $reason !== null ? trim($reason) : null,
            'ip_address' => $ipAddress,
            'user_agent' => $userAgent,
            'meta' => $meta,
        ]);
    }
}
