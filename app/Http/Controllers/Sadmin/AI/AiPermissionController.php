<?php

namespace App\Http\Controllers\Sadmin\AI;

use App\Http\Controllers\AppBaseController;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use App\Repositories\RoleRepository;
use App\Services\AI\Security\AiPermissionRegistry;
use App\Services\AI\Security\AiUserAccessService;
use App\Services\AI\Tools\ToolRegistry;
use App\Services\PlanFeatureService;
use App\Services\Rbac\RoleResolutionService;
use App\Services\Rbac\RoleTemplateRegistry;
use App\Services\UserAuthorizationService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

/**
 * Super Admin AI Permission & User-Wise Access Management Control Center API.
 */
class AiPermissionController extends AppBaseController
{
    public function __construct(
        private readonly AiUserAccessService $userAccessService,
        private readonly UserAuthorizationService $authService,
        private readonly RoleRepository $roleRepository,
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $resolver = app(RoleResolutionService::class);
        $resolver->ensureAssignableSystemPresets();

        $allEntitlementsTrue = [
            'ai_copilot' => true,
            'ai_actions' => true,
            'ai_voice' => true,
            'ai_custom_instructions' => true,
        ];

        $modelHasRolesTable = config('permission.table_names.model_has_roles', 'model_has_roles');
        $userCounts = DB::table($modelHasRolesTable)
            ->where('model_type', User::class)
            ->select('role_id', DB::raw('COUNT(DISTINCT model_id) as cnt'))
            ->groupBy('role_id')
            ->pluck('cnt', 'role_id')
            ->all();

        $storeNamesByTenant = Schema::hasTable('stores')
            ? Store::withoutGlobalScope('tenant')->pluck('name', 'tenant_id')->all()
            : [];

        $roles = Role::withoutGlobalScope('tenant')
            ->with('permissions:id,name,display_name')
            ->orderByDesc('is_system')
            ->orderByDesc('is_system_preset')
            ->orderBy('id')
            ->get()
            ->map(function (Role $role) use ($userCounts, $allEntitlementsTrue, $storeNamesByTenant) {
                $isSuper = strtolower((string) $role->name) === Role::SUPER_ADMIN;
                $isRootAdmin = strtolower((string) $role->name) === Role::ADMIN;
                $isPreset = (bool) ($role->is_system_preset ?? false);
                $templateMeta = RoleTemplateRegistry::getTemplateMeta((string) $role->name);
                $permNames = $role->permissions->pluck('name')->values()->all();

                $caps = AiPermissionRegistry::evaluateCapabilitiesFromPermissions(
                    $permNames,
                    $isSuper,
                    $isRootAdmin,
                    $allEntitlementsTrue
                );
                $grantedCaps = array_keys(array_filter($caps, fn (array $c) => (bool) ($c['granted'] ?? false)));

                return [
                    'id' => (int) $role->id,
                    'name' => (string) $role->name,
                    'display_name' => (string) ($role->display_name ?: ($templateMeta['display_name'] ?? $role->name)),
                    'description' => (string) ($templateMeta['description'] ?? ($isSuper ? 'Full platform control across tenants, providers, and RBAC.' : ($isRootAdmin ? 'Root Account Owner with full store administration.' : 'Custom tenant role.'))),
                    'tenant_id' => $role->tenant_id,
                    'store_name' => $role->tenant_id ? ($storeNamesByTenant[$role->tenant_id] ?? $role->tenant_id) : 'Global / Platform',
                    'is_system' => (bool) ($role->is_system ?? false),
                    'is_system_preset' => $isPreset,
                    'is_editable' => ! $isSuper && ! $isRootAdmin && ! $isPreset && ! (bool) ($role->is_system ?? false),
                    'is_active' => (bool) ($role->is_active ?? true),
                    'template_key' => $role->template_key ?? ($templateMeta['template_key'] ?? null),
                    'users_count' => (int) ($userCounts[$role->id] ?? 0),
                    'permissions' => $permNames,
                    'permission_count' => count($permNames),
                    'granted_capabilities' => $grantedCaps,
                ];
            })
            ->values();

        // Tools with risk & capability metadata
        $toolRegistry = app(ToolRegistry::class);
        $tools = [];
        foreach ($toolRegistry->allNames() as $toolName) {
            $tool = $toolRegistry->get($toolName);
            if (! $tool) {
                continue;
            }
            $meta = AiPermissionRegistry::toolMeta($tool);
            $tools[] = [
                'name' => $tool->name(),
                'description' => $tool->description(),
                'required_permissions' => $tool->requiredPermissions(),
                'is_mutating' => $tool->isMutating(),
                'risk_level' => $meta['risk_level'],
                'capability' => $meta['capability'],
                'report_key' => $meta['report_key'],
                'requires_confirmation' => $meta['requires_confirmation'],
                'plan_feature' => $meta['plan_feature'],
            ];
        }

        // Canonical permissions with descriptions (preferring DB IDs when present)
        $dbPerms = Schema::hasTable('permissions')
            ? Permission::where('guard_name', 'web')->get(['id', 'name', 'display_name'])->keyBy('name')
            : collect();
        $describedPerms = collect(AiPermissionRegistry::describeAllAiRelevantPermissions())
            ->map(function (array $item) use ($dbPerms) {
                $dbPerm = $dbPerms->get($item['name']);

                return array_merge($item, [
                    'id' => $dbPerm ? (int) $dbPerm->id : null,
                    'display_name' => $dbPerm?->display_name ?: ucwords(str_replace('_', ' ', $item['name'])),
                    'exists_in_db' => (bool) $dbPerm,
                ]);
            })
            ->values();

        // Append any remaining DB permissions so custom role editor stays complete
        $seen = $describedPerms->pluck('name')->all();
        foreach ($dbPerms as $permName => $permModel) {
            if (in_array($permName, $seen, true)) {
                continue;
            }
            $describedPerms->push([
                'id' => (int) $permModel->id,
                'name' => $permName,
                'display_name' => $permModel->display_name ?: ucwords(str_replace('_', ' ', $permName)),
                'category' => RoleTemplateRegistry::categorizePermission($permName),
                'description' => AiPermissionRegistry::describePermission($permName),
                'capability_keys' => [],
                'exists_in_db' => true,
            ]);
        }

        // Store & user AI access overview (search/limit safe)
        $userSearch = trim((string) $request->input('q', ''));
        $planService = app(PlanFeatureService::class);
        $userQuery = User::withoutGlobalScope('tenant')
            ->with(['roles' => fn ($q) => $q->withoutGlobalScope('tenant')])
            ->orderBy('id');

        if ($userSearch !== '') {
            $userQuery->where(function ($q) use ($userSearch) {
                $q->where('first_name', 'like', "%{$userSearch}%")
                    ->orWhere('last_name', 'like', "%{$userSearch}%")
                    ->orWhere('email', 'like', "%{$userSearch}%")
                    ->orWhere('tenant_id', 'like', "%{$userSearch}%");
            });
        }

        $users = $userQuery->limit(100)->get()->map(function (User $u) use ($storeNamesByTenant, $planService) {
            $access = $this->userAccessService->resolveEffectiveAccess($u);
            $ent = $planService->getEffectiveEntitlements($u);

            return [
                'id' => (int) $u->id,
                'name' => trim(($u->first_name ?? '') . ' ' . ($u->last_name ?? '')) ?: $u->email,
                'email' => $u->email,
                'tenant_id' => $u->tenant_id,
                'store_name' => $u->tenant_id ? ($storeNamesByTenant[$u->tenant_id] ?? $u->tenant_id) : 'Platform',
                'role_name' => $access['role_name'],
                'is_super_admin' => $access['is_super_admin'],
                'has_role' => $access['has_role'],
                'plan_entitlements' => [
                    'ai_copilot' => (bool) ($ent['ai_copilot'] ?? false),
                    'ai_actions' => (bool) ($ent['ai_actions'] ?? false),
                    'ai_voice' => (bool) ($ent['ai_voice'] ?? false),
                    'ai_custom_instructions' => (bool) ($ent['ai_custom_instructions'] ?? false),
                ],
                'policy' => $access['policy'],
                'effective' => [
                    'copilot_enabled' => $access['copilot_enabled'],
                    'voice_enabled' => $access['voice_enabled'],
                    'actions_enabled' => $access['actions_enabled'],
                    'custom_instructions_enabled' => $access['custom_instructions_enabled'],
                    'can_edit_store_settings' => $access['can_edit_store_settings'],
                    'allowed_capabilities' => $access['allowed_capabilities'],
                    'allowed_tools' => $access['allowed_tools'],
                    'report_access' => $access['report_access'],
                ],
            ];
        })->values();

        // Permission & AI Access Audit History
        $auditLogs = [];
        if (Schema::hasTable('rbac_audit_logs')) {
            $actorNames = User::withoutGlobalScope('tenant')->pluck('email', 'id')->all();
            $auditLogs = DB::table('rbac_audit_logs')
                ->whereIn('event_type', ['role_created', 'role_updated', 'role_deleted', 'user_role_assigned', 'ai_user_access_updated'])
                ->orderByDesc('id')
                ->limit(40)
                ->get()
                ->map(fn ($row) => [
                    'id' => (int) $row->id,
                    'event_type' => (string) $row->event_type,
                    'actor' => $row->actor_user_id ? ($actorNames[$row->actor_user_id] ?? "User #{$row->actor_user_id}") : 'System',
                    'tenant_id' => $row->tenant_id,
                    'target_role_id' => $row->target_role_id ? (int) $row->target_role_id : null,
                    'target_user_id' => $row->target_user_id ? (int) $row->target_user_id : null,
                    'payload' => $row->payload_json ? json_decode((string) $row->payload_json, true) : null,
                    'created_at' => (string) $row->created_at,
                ])
                ->all();
        }

        return $this->sendResponse([
            'roles' => $roles,
            'capabilities' => AiPermissionRegistry::capabilities(),
            'tools' => $tools,
            'permissions' => $describedPerms,
            'report_keys' => AiPermissionRegistry::REPORT_KEYS,
            'users' => $users,
            'audit_logs' => $auditLogs,
        ], 'AI RBAC matrix and user access controls retrieved.');
    }

    public function updateRolePermissions(Request $request, int $role): JsonResponse
    {
        /** @var User $actor */
        $actor = Auth::user();
        $roleModel = Role::withoutGlobalScope('tenant')->findOrFail($role);

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:50'],
            'permissions' => ['required', 'array', 'min:1'],
        ]);

        try {
            $resolvedPerms = $this->authService->assertCanManageRolePermissions(
                $actor,
                $validated['permissions'],
                $roleModel,
                $validated['name'] ?? null,
                $roleModel->store_id ? (int) $roleModel->store_id : null
            );
        } catch (AuthorizationException $e) {
            return $this->sendError($e->getMessage(), 403);
        }

        $updated = $this->roleRepository->updateRole([
            'name' => $validated['name'] ?? $roleModel->name,
            'resolved_permissions' => $resolvedPerms->pluck('id')->all(),
        ], $roleModel->id);

        $this->authService->revokeUsersHoldingRole($roleModel);

        return $this->sendResponse([
            'id' => (int) $updated->id,
            'name' => $updated->name,
            'permissions' => $updated->permissions->pluck('name')->values()->all(),
        ], 'Role permissions updated and logged to RBAC audit trail.');
    }

    public function updateUserAccess(Request $request, int $user): JsonResponse
    {
        /** @var User $actor */
        $actor = Auth::user();
        $targetUser = User::withoutGlobalScope('tenant')->findOrFail($user);
        $validTools = app(ToolRegistry::class)->allNames();
        $validCaps = AiPermissionRegistry::capabilityKeys();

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

        return $this->sendResponse($updated, 'User-wise AI access updated and audited.');
    }
}
