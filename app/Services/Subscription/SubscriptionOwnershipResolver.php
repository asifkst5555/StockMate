<?php

namespace App\Services\Subscription;

use App\Models\Role;
use App\Models\Store;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

class SubscriptionOwnershipResolver
{
    /**
     * Resolve the governing Store Admin / Account Owner for any given user.
     * Store Admins (Role::ADMIN) are their own account owners.
     * Sub-users inherit their account owner via Store::where('tenant_id', $user->tenant_id)->first()->user_id.
     */
    public function resolveAccountOwner(User $user): ?User
    {
        if ($user->hasRole(Role::SUPER_ADMIN)) {
            return $user;
        }

        if ($user->hasRole(Role::ADMIN)) {
            return $user;
        }

        if (! empty($user->tenant_id)) {
            $store = Store::where('tenant_id', $user->tenant_id)->first();
            if ($store && $store->user_id) {
                $owner = User::withoutGlobalScopes()->find($store->user_id);
                if ($owner) {
                    return $owner;
                }
            }
        }

        return $user;
    }

    /**
     * Resolve the governing account owner user ID.
     */
    public function resolveSubscriptionOwnerId(User $user): ?int
    {
        $owner = $this->resolveAccountOwner($user);

        return $owner ? (int) $owner->id : null;
    }

    /**
     * Check whether a user is an Account Owner (Role::ADMIN).
     */
    public function isAccountOwner(User $user): bool
    {
        return $user->hasRole(Role::ADMIN);
    }

    /**
     * Check whether a user is a Super Admin (Role::SUPER_ADMIN).
     */
    public function isSuperAdmin(User $user): bool
    {
        return $user->hasRole(Role::SUPER_ADMIN);
    }

    /**
     * Assert that the actor has permission to access or operate on the given subscription.
     * Strict multi-tenant isolation guard.
     *
     * @throws AuthorizationException
     */
    public function assertCanAccessSubscription(User $actor, Subscription $subscription): void
    {
        if ($this->isSuperAdmin($actor)) {
            return;
        }

        $owner = $this->resolveAccountOwner($actor);

        if (! $owner || (int) $subscription->user_id !== (int) $owner->id) {
            throw new AuthorizationException("User #{$actor->id} is not authorized to access subscription #{$subscription->id}. Cross-tenant access denied.");
        }
    }
}
