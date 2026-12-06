<?php

namespace App\Services\Subscription;

use App\Models\Role;
use App\Models\User;

class SubscriptionAccessService
{
    public const MODE_FULL_ACCESS = 'FULL_ACCESS';
    public const MODE_GRACE_ACCESS = 'GRACE_ACCESS';
    public const MODE_READ_ONLY = 'READ_ONLY';
    public const MODE_RESTRICTED = 'RESTRICTED';

    protected SubscriptionLifecycleService $lifecycleService;

    public function __construct(?SubscriptionLifecycleService $lifecycleService = null)
    {
        $this->lifecycleService = $lifecycleService ?? app(SubscriptionLifecycleService::class);
    }

    /**
     * Resolve the effective operational access mode for a given user.
     */
    public function resolveAccessMode(User $user): string
    {
        if ($user->hasRole(Role::SUPER_ADMIN)) {
            return self::MODE_FULL_ACCESS;
        }

        $lifecycle = $this->lifecycleService->evaluateUserLifecycle($user);
        $state = $lifecycle['lifecycle_state'] ?? SubscriptionLifecycleService::STATE_EXPIRED;

        return match ($state) {
            SubscriptionLifecycleService::STATE_ACTIVE,
            SubscriptionLifecycleService::STATE_TRIAL => self::MODE_FULL_ACCESS,

            SubscriptionLifecycleService::STATE_GRACE_PERIOD => self::MODE_GRACE_ACCESS,

            SubscriptionLifecycleService::STATE_PAST_DUE,
            SubscriptionLifecycleService::STATE_EXPIRED => self::MODE_READ_ONLY,

            SubscriptionLifecycleService::STATE_SUSPENDED,
            SubscriptionLifecycleService::STATE_CANCELLED,
            SubscriptionLifecycleService::STATE_PENDING_PAYMENT => self::MODE_RESTRICTED,

            default => self::MODE_READ_ONLY,
        };
    }

    /**
     * Determine whether the user is permitted to perform read operations.
     */
    public function canRead(User $user): bool
    {
        $mode = $this->resolveAccessMode($user);

        return in_array($mode, [
            self::MODE_FULL_ACCESS,
            self::MODE_GRACE_ACCESS,
            self::MODE_READ_ONLY,
        ], true);
    }

    /**
     * Determine whether the user is permitted to perform mutating / write operations.
     */
    public function canWrite(User $user): bool
    {
        $mode = $this->resolveAccessMode($user);

        return in_array($mode, [
            self::MODE_FULL_ACCESS,
            self::MODE_GRACE_ACCESS,
        ], true);
    }

    /**
     * Determine whether the tenant is in post-grace read-only mode.
     */
    public function isReadOnly(User $user): bool
    {
        return $this->resolveAccessMode($user) === self::MODE_READ_ONLY;
    }

    /**
     * Determine whether the tenant is currently in active grace period access.
     */
    public function isGracePeriod(User $user): bool
    {
        return $this->resolveAccessMode($user) === self::MODE_GRACE_ACCESS;
    }

    /**
     * Return a comprehensive access and permissions status payload for the user.
     */
    public function getAccessSummary(User $user): array
    {
        $mode = $this->resolveAccessMode($user);
        $lifecycle = $this->lifecycleService->evaluateUserLifecycle($user);

        return [
            'user_id' => $user->id,
            'access_mode' => $mode,
            'can_read' => $this->canRead($user),
            'can_write' => $this->canWrite($user),
            'is_read_only' => $mode === self::MODE_READ_ONLY,
            'is_grace_period' => $mode === self::MODE_GRACE_ACCESS,
            'is_restricted' => $mode === self::MODE_RESTRICTED,
            'lifecycle' => $lifecycle,
        ];
    }
}
