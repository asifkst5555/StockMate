<?php

namespace App\Jobs\Middleware;

use App\Services\RestoreOperationalGuard;
use Closure;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class RestoreQuiescenceQueueMiddleware
{
    protected ?RestoreOperationalGuard $guard;

    public function __construct(?RestoreOperationalGuard $guard = null)
    {
        $this->guard = $guard;
    }

    protected function getGuard(): RestoreOperationalGuard
    {
        if ($this->guard === null) {
            $this->guard = app(RestoreOperationalGuard::class);
        }
        return $this->guard;
    }

    /**
     * Intercept commands and queued jobs entering the dispatch pipeline.
     */
    public function handle($command, Closure $next)
    {
        $guard = $this->getGuard();

        if ($guard->isQuiescingOrQuiesced()) {
            // Check if command is a queued job with InteractsWithQueue (e.g. $this->release())
            if (method_exists($command, 'release')) {
                Log::info("RestoreQuiescenceQueueMiddleware: Quiescence active. Releasing job back to queue with 20s backoff: " . get_class($command));
                $command->release(20);
                return null;
            }

            // Check if the underlying job instance is attached and releasable
            if (isset($command->job) && method_exists($command->job, 'release')) {
                Log::info("RestoreQuiescenceQueueMiddleware: Quiescence active. Releasing underlying job with 20s backoff: " . get_class($command));
                $command->job->release(20);
                return null;
            }

            // If command cannot be released safely (e.g. synchronous command during quiescence):
            Log::warning("RestoreQuiescenceQueueMiddleware: Blocking non-releasable command execution during quiescence: " . get_class($command));
            throw new RuntimeException("Operational traffic is quiesced: Command '" . get_class($command) . "' execution blocked for data protection.");
        }

        return $next($command);
    }
}
