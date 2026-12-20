<?php

namespace App\Http\Middleware;

use App\Models\Role;
use App\Services\Rbac\RoleResolutionService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveRole
{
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

        $resolved = app(RoleResolutionService::class)->resolveEffectiveRole($user);
        if (! ($resolved['has_role'] ?? false)) {
            return response()->json([
                'success' => false,
                'message' => 'Your account does not have an active role assigned.',
                'error_code' => 'ROLE_ASSIGNMENT_PENDING',
                'block_reason' => $resolved['block_reason'] ?? 'NO_ROLE_ASSIGNED',
            ], 403);
        }

        return $next($request);
    }
}
