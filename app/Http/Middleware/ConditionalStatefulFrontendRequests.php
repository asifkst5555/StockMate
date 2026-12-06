<?php

namespace App\Http\Middleware;

use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;

/**
 * Bypass cookie/session middleware on API requests carrying a Bearer token.
 *
 * When a SPA makes parallel XHR calls from a stateful domain, Sanctum's
 * default middleware starts a file-backed PHP session on every API request,
 * serializing concurrent dashboard calls behind FileSessionHandler locks.
 * Skipping session startup whenever Authorization: Bearer is present keeps
 * token-authenticated API calls stateless while preserving cookie/CSRF
 * handling for any non-Bearer frontend requests.
 */
class ConditionalStatefulFrontendRequests extends EnsureFrontendRequestsAreStateful
{
    public function handle($request, $next)
    {
        if (filled($request->bearerToken())) {
            return $next($request);
        }

        return parent::handle($request, $next);
    }
}
