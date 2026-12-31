<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * The path to the "home" route for your application.
     *
     * This is used by Laravel authentication to redirect users after login.
     *
     * @var string
     */
    public const HOME = '/home';

    /**
     * Define your route model bindings, pattern filters, etc.
     */
    public function boot(): void
    {
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(150)->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('ai-chat', function (Request $request) {
            $limit = app(\App\Services\AI\Config\AIConfigurationService::class)
                ->int('ai_security_chat_rate_limit', 'ai.rate_limits.chat_per_minute', 20, 5);
            return Limit::perMinute($limit)->by(($request->user()?->tenant_id ?? 'anon') . ':' . ($request->user()?->id ?: $request->ip()));
        });

        RateLimiter::for('ai-voice', function (Request $request) {
            $limit = max(5, (int) config('ai.rate_limits.voice_per_minute', 15));
            return Limit::perMinute($limit)->by(($request->user()?->tenant_id ?? 'anon') . ':' . ($request->user()?->id ?: $request->ip()));
        });

        $this->routes(function () {
            Route::prefix('api')
                ->middleware('api')
                ->group(base_path('routes/api.php'));

            Route::prefix('api/sadmin')
                ->middleware('api')
                ->group(base_path('routes/sadmin.php'));

            Route::middleware('web')
                ->group(base_path('routes/web.php'));
        });
    }
}
