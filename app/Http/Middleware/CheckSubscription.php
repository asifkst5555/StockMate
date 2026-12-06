<?php

namespace App\Http\Middleware;

use App\Models\Role;
use App\Models\Store;
use App\Models\Subscription;
use App\Services\Subscription\SubscriptionAccessService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class CheckSubscription
{
    protected SubscriptionAccessService $accessService;

    public function __construct(?SubscriptionAccessService $accessService = null)
    {
        $this->accessService = $accessService ?? app(SubscriptionAccessService::class);
    }

    /**
     * Explicit, minimal GET allowlist for expired/missing/restricted subscriptions so the SPA
     * can render account context, language, and subscription renewal without redirect loops.
     */
    protected array $expiredAllowedGetRoutes = [
        'api/config',
        'api/permissions',
        'api/front-setting',
        'api/edit-profile',
        'api/languages',
        'api/languages/*',
    ];

    /**
     * Renewal, portal, auth, and payment recovery routes that must never be blocked
     * by lifecycle enforcement (prevents self-lockout in READ_ONLY or RESTRICTED states).
     */
    protected array $renewalAndRecoveryRoutes = [
        'api/logout',
        'api/account/subscription',
        'api/account/subscription/*',
        'api/subscriptions',
        'api/plans',
        'api/current-plan',
        'api/compare/*',
        'api/subscription',
        'api/subscription/payment-methods',
        'api/stripe/*',
        'api/paypal/*',
        'api/razorpay/*',
        'api/paystack/*',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();

        if (! $user) {
            return response()->json([
                'error' => true,
                'message' => 'Unauthenticated.',
            ], 401);
        }

        if ($user->hasRole(Role::SUPER_ADMIN)) {
            return $next($request);
        }

        if ($request->isMethod('GET') && $this->matchesRouteList($request, $this->expiredAllowedGetRoutes)) {
            return $next($request);
        }

        // Phase 5A feature flag: preserve exact legacy behavior when disabled
        if (! config('subscription.enforce_lifecycle_access', false)) {
            return $this->handleLegacy($request, $next, $user);
        }

        // Always allow subscription portal, renewal, logout, and payment recovery routes
        if ($this->matchesRouteList($request, $this->renewalAndRecoveryRoutes)) {
            return $next($request);
        }

        $summary = $this->accessService->getAccessSummary($user);
        $accessMode = $summary['access_mode'];
        $lifecycleState = $summary['lifecycle']['lifecycle_state'] ?? 'EXPIRED';

        // TRIAL / ACTIVE -> FULL_ACCESS, GRACE_PERIOD -> GRACE_ACCESS
        if (in_array($accessMode, [
            SubscriptionAccessService::MODE_FULL_ACCESS,
            SubscriptionAccessService::MODE_GRACE_ACCESS,
        ], true)) {
            $response = $next($request);

            return $this->attachLifecycleHeaders($response, $accessMode, $lifecycleState);
        }

        // EXPIRED / PAST_DUE -> READ_ONLY (GET/HEAD/OPTIONS allowed; writes blocked)
        if ($accessMode === SubscriptionAccessService::MODE_READ_ONLY) {
            if ($request->isMethodSafe()) {
                $response = $next($request);

                return $this->attachLifecycleHeaders($response, $accessMode, $lifecycleState);
            }

            return response()->json([
                'error'           => true,
                'error_code'      => 'SUBSCRIPTION_READ_ONLY',
                'access_mode'     => $accessMode,
                'lifecycle_state' => $lifecycleState,
                'message'         => 'Your subscription has expired. Account is in read-only mode. Please renew your subscription to make changes.',
            ], 403);
        }

        // SUSPENDED / CANCELLED / PENDING_PAYMENT -> RESTRICTED (non-exempt business routes blocked)
        return response()->json([
            'error'           => true,
            'error_code'      => 'SUBSCRIPTION_RESTRICTED',
            'access_mode'     => $accessMode,
            'lifecycle_state' => $lifecycleState,
            'message'         => 'Your subscription access is currently restricted. Please contact support or renew your subscription.',
        ], 403);
    }

    /**
     * Legacy binary check preserved when config('subscription.enforce_lifecycle_access') is false.
     */
    private function handleLegacy(Request $request, Closure $next, $user): Response
    {
        if ($user->hasRole(Role::ADMIN) && $user->subscriptions->count() > 0) {
            if ($this->hasActiveSubscription($user->id)) {
                return $next($request);
            }
        } else {
            $store = Store::where('tenant_id', $user->tenant_id)->first();
            if ($store && $this->hasActiveSubscription($store->user_id)) {
                return $next($request);
            }
        }

        return response()->json([
            'error' => true,
            'message' => 'You must have an active subscription to access this resource.',
        ], 403);
    }

    private function hasActiveSubscription($userId): bool
    {
        $activeSubscription = Subscription::where('user_id', $userId)
            ->where('status', Subscription::ACTIVE)
            ->where('end_date', '>=', now())
            ->first();

        return ! empty($activeSubscription);
    }

    private function matchesRouteList(Request $request, array $patterns): bool
    {
        foreach ($patterns as $pattern) {
            if (Str::is($pattern, $request->path())) {
                return true;
            }
        }

        return false;
    }

    private function attachLifecycleHeaders(Response $response, string $accessMode, string $lifecycleState): Response
    {
        $response->headers->set('X-Subscription-Access-Mode', $accessMode);
        $response->headers->set('X-Subscription-Lifecycle-State', $lifecycleState);

        return $response;
    }
}
