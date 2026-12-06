<?php

namespace App\Http\Middleware;

use App\Services\Subscription\SubscriptionOwnershipResolver;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Restrict customer subscription and payment APIs to the account owner.
 * Super Admin access is preserved for existing support and administration flows.
 */
class EnsureSubscriptionAccountOwner
{
    private SubscriptionOwnershipResolver $ownershipResolver;

    public function __construct(SubscriptionOwnershipResolver $ownershipResolver)
    {
        $this->ownershipResolver = $ownershipResolver;
    }

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && (
            $this->ownershipResolver->isSuperAdmin($user) ||
            ($this->ownershipResolver->isAccountOwner($user) &&
                (int) $this->ownershipResolver->resolveSubscriptionOwnerId($user) === (int) $user->id)
        )) {
            return $next($request);
        }

        return response()->json([
            'error' => true,
            'message' => 'Only Account Owners can access subscription and payment information.',
        ], 403);
    }
}
