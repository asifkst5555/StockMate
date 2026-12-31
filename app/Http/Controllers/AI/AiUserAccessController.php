<?php

namespace App\Http\Controllers\AI;

use App\Http\Controllers\AppBaseController;
use App\Models\Role;
use App\Models\User;
use App\Services\AI\Security\AiPermissionRegistry;
use App\Services\AI\Security\AiUserAccessService;
use App\Services\AI\Tools\ToolRegistry;
use App\Services\PlanFeatureService;
use App\Services\UserAuthorizationService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * Tenant-scoped Store Admin endpoint to inspect and configure per-user AI access
 * within their own authorized store/tenant and subscription plan boundaries.
 */
class AiUserAccessController extends AppBaseController
{
    public function __construct(
        private readonly AiUserAccessService $userAccessService,
        private readonly UserAuthorizationService $authService,
    ) {
    }

    public function index(): JsonResponse
    {
        /** @var User $actor */
        $actor = Auth::user();
        if (! $this->userAccessService->resolveEffectiveAccess($actor)['can_manage_user_access']) {
            return $this->sendError('You are not authorized to manage team AI access.', 403);
        }

        $allowedTenants = $this->authService->authorizedTenantIds($actor);
        $users = User::withoutGlobalScope('tenant')
            ->whereIn('tenant_id', $allowedTenants)
            ->whereDoesntHave('roles', fn ($q) => $q->where('name', Role::SUPER_ADMIN))
            ->with(['roles' => fn ($q) => $q->withoutGlobalScope('tenant')])
            ->orderBy('first_name')
            ->orderBy('id')
            ->get()
            ->map(function (User $u) {
                $access = $this->userAccessService->resolveEffectiveAccess($u);

                return [
                    'id' => (int) $u->id,
                    'name' => trim(($u->first_name ?? '') . ' ' . ($u->last_name ?? '')) ?: $u->email,
                    'email' => $u->email,
                    'tenant_id' => $u->tenant_id,
                    'role_name' => $access['role_name'],
                    'has_role' => $access['has_role'],
                    'policy' => $access['policy'],
                    'effective' => [
                        'copilot_enabled' => $access['copilot_enabled'],
                        'voice_enabled' => $access['voice_enabled'],
                        'actions_enabled' => $access['actions_enabled'],
                        'custom_instructions_enabled' => $access['custom_instructions_enabled'],
                        'allowed_capabilities' => $access['allowed_capabilities'],
                        'allowed_tools' => $access['allowed_tools'],
                        'report_access' => $access['report_access'],
                    ],
                ];
            })
            ->values();

        $planService = app(PlanFeatureService::class);
        $entitlements = $planService->getEffectiveEntitlements($actor);
        $toolRegistry = app(ToolRegistry::class);
        $tools = [];
        foreach ($toolRegistry->allNames() as $name) {
            $tool = $toolRegistry->get($name);
            if (! $tool) {
                continue;
            }
            $meta = AiPermissionRegistry::toolMeta($tool);
            $tools[] = [
                'name' => $name,
                'description' => $tool->description(),
                'capability' => $meta['capability'] ?? 'staff_operations',
                'risk_level' => $meta['risk_level'] ?? AiPermissionRegistry::RISK_READ_ONLY,
            ];
        }

        $capabilities = [];
        foreach (AiPermissionRegistry::CAPABILITIES as $key => $meta) {
            if (! empty($meta['superadmin_only'])) {
                continue;
            }
            $capabilities[$key] = [
                'section' => $meta['section'],
                'label' => $meta['label'],
                'description' => $meta['description'],
                'risk_level' => $meta['risk_level'],
                'plan_feature' => $meta['plan_feature'],
            ];
        }

        return $this->sendResponse([
            'users' => $users,
            'plan_entitlements' => [
                'ai_copilot' => (bool) ($entitlements['ai_copilot'] ?? false),
                'ai_actions' => (bool) ($entitlements['ai_actions'] ?? false),
                'ai_voice' => (bool) ($entitlements['ai_voice'] ?? false),
                'ai_custom_instructions' => (bool) ($entitlements['ai_custom_instructions'] ?? false),
            ],
            'capabilities' => $capabilities,
            'tools' => $tools,
            'report_keys' => AiPermissionRegistry::REPORT_KEYS,
        ], 'Team AI access controls retrieved.');
    }

    public function update(Request $request, int $user): JsonResponse
    {
        /** @var User $actor */
        $actor = Auth::user();
        if (! $this->userAccessService->resolveEffectiveAccess($actor)['can_manage_user_access']) {
            return $this->sendError('You are not authorized to update team AI access.', 403);
        }

        $targetUser = User::withoutGlobalScope('tenant')->findOrFail($user);
        $validTools = app(ToolRegistry::class)->allNames();
        $validCaps = array_values(array_diff(AiPermissionRegistry::capabilityKeys(), ['sadmin_ai_management']));

        $validated = $request->validate([
            'copilot_enabled' => ['sometimes', 'nullable', 'boolean'],
            'voice_enabled' => ['sometimes', 'nullable', 'boolean'],
            'custom_instructions_enabled' => ['sometimes', 'nullable', 'boolean'],
            'allowed_capabilities' => ['sometimes', 'nullable', 'array'],
            'allowed_capabilities.*' => ['string', Rule::in($validCaps)],
            'allowed_tools' => ['sometimes', 'nullable', 'array'],
            'allowed_tools.*' => ['string', Rule::in($validTools)],
            'report_access' => ['sometimes', 'nullable', 'array'],
            'report_access.*' => ['string', Rule::in(AiPermissionRegistry::REPORT_KEYS)],
        ]);

        try {
            $updated = $this->userAccessService->updatePolicy($actor, $targetUser, $validated);
        } catch (AuthorizationException $e) {
            return $this->sendError($e->getMessage(), 403);
        }

        return $this->sendResponse($updated, 'User AI access updated successfully.');
    }
}
