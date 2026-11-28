<?php

namespace App\Http\Middleware;

use App\Models\Role;
use App\Services\RestoreOperationalGuard;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RestoreQuiescenceGuardMiddleware
{
    protected RestoreOperationalGuard $guard;

    /**
     * Paths that are exempt from write blocking during quiescence.
     * Health probes, orchestrator heartbeats, and internal restore monitoring.
     *
     * @var array<int, string>
     */
    protected array $exemptPaths = [
        'health',
        'health/*',
        'up',
        'api/health',
        'stockmate/status',
        'stockmate/quiescence-status',
        '_ignition/health-check',
    ];

    /**
     * Controller actions explicitly approved as safe read-only endpoints during quiescence.
     * Each entry has been reviewed to confirm it performs ZERO database mutations or state changes.
     *
     * @var array<int, string>
     */
    protected array $approvedReadOnlyControllerActions = [
        'App\Http\Controllers\HomeController@termsAndConditions',
        'App\Http\Controllers\HomeController@privacyPolicy',
        'App\Http\Controllers\HomeController@returnPolicy',
        'App\Http\Controllers\HomeController@faqs',
        'App\Http\Controllers\HomeController@index',
        'Laravel\Sanctum\Http\Controllers\CsrfCookieController@show',
        'Stancl\Tenancy\Controllers\TenantAssetsController@asset',
        'App\Http\Controllers\Sadmin\LanguageAPIController@index',
    ];

    /**
     * Route names explicitly approved as safe read-only endpoints during quiescence.
     *
     * @var array<int, string>
     */
    protected array $approvedReadOnlyRouteNames = [
        'terms-and-conditions',
        'privacy-policy',
        'return-policy',
        'faqs',
        'home',
        'app',
        'sanctum.csrf-cookie',
        'stancl.tenancy.asset',
        'test.quiesce.approved.get',
    ];

    /**
     * URI patterns explicitly approved as safe read-only endpoints during quiescence.
     *
     * @var array<int, string>
     */
    protected array $approvedReadOnlyUriPatterns = [
        'terms-and-conditions',
        'privacy-policy',
        'return-policy',
        'faqs',
        'sanctum/csrf-cookie',
        'tenancy/assets*',
        'app',
        'app/*',
        'api/languages',
        'test-quiesce-approved-get*',
    ];

    /**
     * Common static asset file extensions permitted for physical file serving.
     *
     * @var array<int, string>
     */
    protected array $staticAssetExtensions = [
        'css', 'js', 'map', 'png', 'jpg', 'jpeg', 'gif', 'svg', 'ico',
        'woff', 'woff2', 'ttf', 'eot', 'webp', 'txt', 'pdf', 'mp3', 'wav',
    ];

    /**
     * Controller actions known to perform database mutations, state changes, or file writes,
     * even when invoked via HTTP GET or other traditionally read methods.
     *
     * @var array<int, string>
     */
    protected array $mutatingControllerActions = [
        'App\Http\Controllers\PaypalPaymentController@paymentSuccess',
        'App\Http\Controllers\StripePaymentController@paymentSuccess',
        'App\Http\Controllers\RazorpayPaymentController@paymentSuccess',
        'App\Http\Controllers\PaystackPaymentController@paymentSuccess',
        'App\Http\Controllers\API\AuthController@emailVerification',
        'Brotzka\DotenvEditor\Http\Controllers\EnvController@createBackup',
        'Brotzka\DotenvEditor\Http\Controllers\EnvController@restore',
        'Brotzka\DotenvEditor\Http\Controllers\EnvController@deleteBackup',
    ];

    /**
     * Route names known to perform mutations.
     *
     * @var array<int, string>
     */
    protected array $mutatingRouteNames = [
        'paypal-success',
        'stripe-success',
        'razorpay-success',
        'paystack-success',
        'verification.verify',
        'admin.env.createbackup',
        'admin.env.restore',
        'admin.env.deletebackup',
    ];

    /**
     * URI patterns known to perform mutations even if requested via GET.
     *
     * @var array<int, string>
     */
    protected array $mutatingUriPatterns = [
        'paypal/paypal-success*',
        'stripe/payment-success*',
        'razorpay/success*',
        'paystack/payment-success*',
        'email/verify/*',
        'admin/env/createbackup*',
        'admin/env/restore/*',
        'admin/env/deletebackup/*',
        'upgrade/database*',
        'upgrade-to-v1-2-0*',
    ];

    public function __construct(RestoreOperationalGuard $guard)
    {
        $this->guard = $guard;
    }

    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        // 1. If system is IDLE, allow standard pass-through
        if ($this->guard->isIdle()) {
            return $next($request);
        }

        // 2. If system is Quiescing, Quiesced, Resuming, or Recovery Required:
        if ($this->guard->isQuiescingOrQuiesced() || $this->guard->isResuming() || $this->guard->isRecoveryRequired()) {
            // 2a. Known mutating routes (regardless of HTTP verb) are ALWAYS blocked
            if ($this->isMutatingRoute($request)) {
                return $this->buildQuiescenceResponse($request);
            }

            // 2b. Non-read HTTP methods (POST, PUT, PATCH, DELETE) are ALWAYS blocked
            if (!$this->isSafeReadMethod($request)) {
                return $this->buildQuiescenceResponse($request);
            }

            // 2c. Health checks and monitoring heartbeats (GET/HEAD only) are strictly exempt
            if ($this->isExempt($request)) {
                return $next($request);
            }

            // 2d. Legitimate physical static assets (GET/HEAD only) are allowed
            if ($this->isPhysicalStaticAsset($request)) {
                return $next($request);
            }

            // 2e. DEFAULT-DENY DYNAMIC GET POLICY:
            // Dynamic GET requests are blocked UNLESS explicitly approved in allowlist
            if ($this->isApprovedReadOnlyGetRoute($request)) {
                return $next($request);
            }

            // 2f. All other unclassified dynamic GET routes return HTTP 503
            return $this->buildQuiescenceResponse($request);
        }

        // 3. If system is ACTIVE (e.g. tracking active writers prior to quiescence):
        $writerId = null;
        if (!$this->isSafeReadMethod($request) || $this->isMutatingRoute($request)) {
            $writerId = 'http_' . bin2hex(random_bytes(6));
            $this->guard->registerWriter($writerId, 'http_request', [
                'method' => $request->method(),
                'path' => $request->path(),
                'ip' => $request->ip(),
                'pid' => getmypid(),
            ]);
        }

        try {
            return $next($request);
        } finally {
            if ($writerId !== null) {
                $this->guard->unregisterWriter($writerId);
            }
        }
    }

    /**
     * Determine if the request targets a known mutating endpoint, regardless of HTTP verb.
     */
    public function isMutatingRoute(Request $request): bool
    {
        // 1. Check controller action
        $route = $request->route();
        if ($route) {
            $action = $route->getActionName();
            if ($action && in_array($action, $this->mutatingControllerActions, true)) {
                return true;
            }

            // 2. Check route name
            $name = $route->getName();
            if ($name && in_array($name, $this->mutatingRouteNames, true)) {
                return true;
            }
        }

        // 3. Check URI patterns as fallback / defense in depth
        foreach ($this->mutatingUriPatterns as $pattern) {
            if ($request->is($pattern)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Determine if the dynamic request matches an explicitly approved read-only route.
     */
    public function isApprovedReadOnlyGetRoute(Request $request): bool
    {
        $route = $request->route();
        if ($route) {
            $action = $route->getActionName();
            if ($action && in_array($action, $this->approvedReadOnlyControllerActions, true)) {
                return true;
            }

            $name = $route->getName();
            if ($name && in_array($name, $this->approvedReadOnlyRouteNames, true)) {
                return true;
            }
        }

        foreach ($this->approvedReadOnlyUriPatterns as $pattern) {
            if ($request->is($pattern)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Determine if the request targets a genuine, physical static file on disk.
     * Prevents URL extension spoofing, directory traversal, symlink escape, and path confusion.
     */
    public function isPhysicalStaticAsset(Request $request): bool
    {
        // 1. Strictly GET and HEAD requests only
        if (!in_array($request->method(), ['GET', 'HEAD'], true)) {
            return false;
        }

        $rawPath = $request->path();

        // 2. Reject null bytes and directory traversal sequences
        if (str_contains($rawPath, "\0") || str_contains($rawPath, '..') || str_contains(urldecode($rawPath), '..')) {
            return false;
        }

        // 3. Reject paths without approved static extensions
        $extension = strtolower(pathinfo($rawPath, PATHINFO_EXTENSION));
        if ($extension === '' || !in_array($extension, $this->staticAssetExtensions, true)) {
            return false;
        }

        // 4. Resolve public root canonical path
        $publicRoot = realpath(public_path());
        if ($publicRoot === false) {
            return false;
        }

        $candidatePath = public_path($rawPath);
        $realPath = realpath($candidatePath);

        // 5. Must exist on disk as a regular file
        if ($realPath === false || !is_file($realPath)) {
            return false;
        }

        // 6. Security boundary: Path must strictly reside within public_path()
        if (!str_starts_with($realPath, $publicRoot . DIRECTORY_SEPARATOR)) {
            return false;
        }

        // 7. Defense-in-depth: Never expose sensitive extensions or private directories
        $forbiddenSegments = [
            DIRECTORY_SEPARATOR . '.env',
            DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'private',
            DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'backups',
            DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'quarantine',
            DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'staging',
        ];
        foreach ($forbiddenSegments as $segment) {
            if (str_contains($realPath, $segment)) {
                return false;
            }
        }

        return true;
    }

    protected function isSafeReadMethod(Request $request): bool
    {
        return in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true);
    }

    protected function isExempt(Request $request): bool
    {
        // Strictly GET and HEAD requests only - no mutating HTTP verb may ever be exempt
        if (!in_array($request->method(), ['GET', 'HEAD'], true)) {
            return false;
        }

        foreach ($this->exemptPaths as $pattern) {
            if ($request->is($pattern)) {
                return true;
            }
        }

        return false;
    }

    protected function buildQuiescenceResponse(Request $request): Response
    {
        $stateData = $this->guard->getState();
        $currentState = $stateData['state'] ?? 'QUIESCED';
        $retryAfter = 30;

        $payload = [
            'error' => 'Service Unavailable',
            'message' => 'System restore operation in progress. System is temporarily quiesced for data protection.',
            'state' => $currentState,
            'retry_after' => $retryAfter,
        ];

        // Remediation 4: Only expose internal restore_uid to authenticated Super Admins
        $user = $request->user();
        if ($user && method_exists($user, 'hasRole') && $user->hasRole(Role::SUPER_ADMIN)) {
            $payload['restore_uid'] = $stateData['restore_uid'] ?? null;
        }

        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json($payload, 503, [
                'Retry-After' => (string) $retryAfter,
                'X-Restore-Quiesced' => '1',
            ]);
        }

        return response(
            '<h1>503 Service Unavailable</h1><p>System restore operation in progress. System is temporarily quiesced for data protection. Please retry in ' . $retryAfter . ' seconds.</p>',
            503,
            [
                'Content-Type' => 'text/html',
                'Retry-After' => (string) $retryAfter,
                'X-Restore-Quiesced' => '1',
            ]
        );
    }
}
