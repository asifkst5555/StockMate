<?php

namespace App\Http\Middleware;

use App\Models\Role;
use App\Services\AI\Security\AiUserAccessService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Enforces user-wise AI Copilot and Voice availability server-side on /api/ai/* routes.
 */
class EnforceAiAccess
{
    public function __construct(private readonly AiUserAccessService $userAccessService)
    {
    }

    public function handle(Request $request, Closure $next, string $scope = 'copilot'): Response
    {
        $user = Auth::user();
        if (! $user) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated.',
            ], 401);
        }

        if ($user->hasRole(Role::SUPER_ADMIN)) {
            return $next($request);
        }

        if (! $this->userAccessService->isCopilotEnabledFor($user)) {
            return response()->json([
                'success' => false,
                'message' => 'AI Copilot access is disabled for your user account.',
                'error_code' => 'AI_USER_ACCESS_DISABLED',
            ], 403);
        }

        if ($scope === 'voice' && ! $this->userAccessService->isVoiceEnabledFor($user)) {
            return response()->json([
                'success' => false,
                'message' => 'Voice AI access is disabled for your user account.',
                'error_code' => 'AI_VOICE_USER_DISABLED',
            ], 403);
        }

        return $next($request);
    }
}
