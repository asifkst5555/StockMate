<?php

namespace App\Services\AI\Security;

use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Services\AI\Tools\ToolRegistry;
use App\Services\Rbac\RbacAuditService;
use App\Services\UserAuthorizationService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Manages user-wise AI access controls stored tenant-safely in the existing settings table.
 *
 * Policies strictly narrow a user's access within their assigned Role permissions and active
 * subscription PlanFeatures; they can NEVER grant permissions or SaaS entitlements the user lacks.
 */
class AiUserAccessService
{
    private const KEY_PREFIX = 'ai_user_policy:';

    /** @var array<string, array<string, mixed>> */
    private array $policyCache = [];

    /** @var array<string, array<string, mixed>> */
    private array $effectiveAccessCache = [];

    public static function settingKeyForUser(int $userId): string
    {
        return self::KEY_PREFIX . $userId;
    }

    /**
     * Load raw user-wise overrides (null values indicate inheriting role + subscription plan).
     *
     * @return array{
     *   copilot_enabled: ?bool,
     *   voice_enabled: ?bool,
     *   custom_instructions_enabled: ?bool,
     *   allowed_capabilities: ?array<int, string>,
     *   allowed_tools: ?array<int, string>,
     *   report_access: ?array<int, string>,
     *   updated_by: ?int,
     *   updated_at: ?string
     * }
     */
    public function getRawPolicy(User $user): array
    {
        $tenantScope = (string) ($user->tenant_id ?? '');
        $cacheKey = $tenantScope . ':' . $user->id;
        if (isset($this->policyCache[$cacheKey])) {
            return $this->policyCache[$cacheKey];
        }

        $defaults = [
            'copilot_enabled' => null,
            'voice_enabled' => null,
            'custom_instructions_enabled' => null,
            'allowed_capabilities' => null,
            'allowed_tools' => null,
            'report_access' => null,
            'updated_by' => null,
            'updated_at' => null,
        ];

        if (! Schema::hasTable('settings')) {
            return $this->policyCache[$cacheKey] = $defaults;
        }

        $query = Setting::withoutGlobalScope('tenant')
            ->where('key', self::settingKeyForUser((int) $user->id));

        if ($tenantScope !== '') {
            $query->where('tenant_id', $tenantScope);
        } else {
            $query->whereNull('tenant_id');
        }

        $raw = $query->value('value');
        if (! is_string($raw) || trim($raw) === '') {
            return $this->policyCache[$cacheKey] = $defaults;
        }

        $decoded = json_decode($raw, true);
        if (! is_array($decoded)) {
            return $this->policyCache[$cacheKey] = $defaults;
        }

        $normalized = [
            'copilot_enabled' => array_key_exists('copilot_enabled', $decoded) && $decoded['copilot_enabled'] !== null
                ? (bool) $decoded['copilot_enabled']
                : null,
            'voice_enabled' => array_key_exists('voice_enabled', $decoded) && $decoded['voice_enabled'] !== null
                ? (bool) $decoded['voice_enabled']
                : null,
            'custom_instructions_enabled' => array_key_exists('custom_instructions_enabled', $decoded) && $decoded['custom_instructions_enabled'] !== null
                ? (bool) $decoded['custom_instructions_enabled']
                : null,
            'allowed_capabilities' => is_array($decoded['allowed_capabilities'] ?? null)
                ? array_values(array_unique(array_map('strval', $decoded['allowed_capabilities'])))
                : null,
            'allowed_tools' => is_array($decoded['allowed_tools'] ?? null)
                ? array_values(array_unique(array_map('strval', $decoded['allowed_tools'])))
                : null,
            'report_access' => is_array($decoded['report_access'] ?? null)
                ? array_values(array_unique(array_map('strval', $decoded['report_access'])))
                : null,
            'updated_by' => isset($decoded['updated_by']) ? (int) $decoded['updated_by'] : null,
            'updated_at' => isset($decoded['updated_at']) ? (string) $decoded['updated_at'] : null,
        ];

        return $this->policyCache[$cacheKey] = $normalized;
    }

    public function forgetCache(User $user): void
    {
        $tenantScope = (string) ($user->tenant_id ?? '');
        unset($this->policyCache[$tenantScope . ':' . $user->id]);
        $this->effectiveAccessCache = [];
        AiPermissionRegistry::flushSecurityContextCache();
    }

    public function isCopilotEnabledFor(User $user): bool
    {
        $resolved = $this->resolveEffectiveAccess($user);

        return $resolved['copilot_enabled'];
    }

    public function isVoiceEnabledFor(User $user): bool
    {
        $resolved = $this->resolveEffectiveAccess($user);

        return $resolved['copilot_enabled'] && $resolved['voice_enabled'];
    }

    public function isCustomInstructionsEnabledFor(User $user): bool
    {
        $resolved = $this->resolveEffectiveAccess($user);

        return $resolved['copilot_enabled'] && $resolved['custom_instructions_enabled'];
    }

    public function isToolAllowedByPolicy(User $user, string $toolName, ?string &$reason = null): bool
    {
        $resolved = $this->resolveEffectiveAccess($user);
        if (! $resolved['copilot_enabled']) {
            $reason = 'Permission denied: AI Copilot is disabled for your user account.';

            return false;
        }

        $meta = AiPermissionRegistry::toolMeta($toolName);
        if (($meta['plan_feature'] ?? null) === 'ai_actions' && ! $resolved['actions_enabled']) {
            $reason = 'Permission denied: AI draft action proposals require the ai_actions plan entitlement.';

            return false;
        }

        if (is_array($resolved['allowed_tools']) && ! in_array($toolName, $resolved['allowed_tools'], true)) {
            $reason = "Permission denied: tool '{$toolName}' is not permitted for your account.";

            return false;
        }

        $capKey = $meta['capability'] ?? null;
        if ($capKey !== null && ! in_array($capKey, $resolved['allowed_capabilities'], true)) {
            $reason = "Permission denied: capability '{$capKey}' is not permitted for your account.";

            return false;
        }

        $reportKey = $meta['report_key'] ?? null;
        if ($reportKey !== null && ! in_array($reportKey, $resolved['report_access'], true)) {
            $reason = "Permission denied: report scope '{$reportKey}' is restricted for your account.";

            return false;
        }

        return true;
    }

    /**
     * Resolve effective user-wise AI access (intersection of Role RBAC, Plan Entitlements, and User Policy).
     *
     * @return array{
     *   has_role: bool,
     *   role_name: ?string,
     *   is_super_admin: bool,
     *   is_root_owner: bool,
     *   copilot_enabled: bool,
     *   voice_enabled: bool,
     *   actions_enabled: bool,
     *   custom_instructions_enabled: bool,
     *   can_edit_store_settings: bool,
     *   can_manage_user_access: bool,
     *   allowed_capabilities: array<int, string>,
     *   allowed_tools: array<int, string>,
     *   report_access: array<int, string>,
     *   capabilities_detail: array<string, array<string, mixed>>,
     *   policy: array<string, mixed>
     * }
     */
    public function resolveEffectiveAccess(User $user): array
    {
        $reqId = app()->bound('request') ? (string) spl_object_id(request()) : 'cli';
        $effKey = $reqId . ':' . ($user->tenant_id ?? '') . ':' . $user->id;
        if (! app()->environment('testing') && isset($this->effectiveAccessCache[$effKey])) {
            return $this->effectiveAccessCache[$effKey];
        }

        $sec = AiPermissionRegistry::resolveSecurityContext($user);
        $policy = $this->getRawPolicy($user);

        $isSuper = $sec['is_super_admin'];
        $isRoot = $sec['is_root_owner'];
        $hasRole = $sec['has_role'];
        $entitlements = $sec['entitlements'];
        $perms = $sec['effective_permissions'];

        $planCopilot = $isSuper || (($entitlements['ai_copilot'] ?? false) === true);
        $planVoice = $planCopilot && ($isSuper || (($entitlements['ai_voice'] ?? false) === true));
        $planActions = $planCopilot && ($isSuper || (($entitlements['ai_actions'] ?? false) === true));
        $planCustom = $planCopilot && ($isSuper || (($entitlements['ai_custom_instructions'] ?? false) === true));

        $copilotEnabled = $hasRole && $planCopilot && ($policy['copilot_enabled'] ?? true);
        $voiceEnabled = $copilotEnabled && $planVoice && ($policy['voice_enabled'] ?? true);
        $customEnabled = $copilotEnabled && $planCustom && ($policy['custom_instructions_enabled'] ?? true);

        $capEval = AiPermissionRegistry::evaluateCapabilitiesFromPermissions(
            $perms,
            $isSuper,
            $isRoot,
            $entitlements
        );

        $grantedCapabilities = [];
        foreach ($capEval as $capKey => $state) {
            if (! ($state['granted'] ?? false)) {
                continue;
            }
            if ($capKey === 'ai_voice' && ! $voiceEnabled) {
                continue;
            }
            if (! $copilotEnabled && $capKey !== 'sadmin_ai_management') {
                continue;
            }
            if (is_array($policy['allowed_capabilities']) && ! in_array($capKey, $policy['allowed_capabilities'], true)) {
                continue;
            }
            $grantedCapabilities[] = $capKey;
        }

        // Report access intersection
        $allPermittedReports = [];
        foreach (AiPermissionRegistry::CAPABILITIES as $capKey => $meta) {
            $rKey = $meta['report_key'] ?? null;
            if ($rKey && in_array($capKey, $grantedCapabilities, true)) {
                $allPermittedReports[] = $rKey;
            }
        }
        $allPermittedReports = array_values(array_unique($allPermittedReports));
        if (is_array($policy['report_access'])) {
            $allPermittedReports = array_values(array_intersect($allPermittedReports, $policy['report_access']));
        }

        // Tool list intersection (RBAC + Plan + Capability + Report + User Tool Policy)
        $permittedTools = [];
        /** @var ToolRegistry $toolRegistry */
        $toolRegistry = app(ToolRegistry::class);
        foreach ($toolRegistry->allNames() as $toolName) {
            $tool = $toolRegistry->get($toolName);
            if (! $tool) {
                continue;
            }
            $meta = AiPermissionRegistry::toolMeta($tool);
            $capKey = $meta['capability'] ?? null;
            if ($capKey && ! in_array($capKey, $grantedCapabilities, true)) {
                continue;
            }
            $reportKey = $meta['report_key'] ?? null;
            if ($reportKey && ! in_array($reportKey, $allPermittedReports, true)) {
                continue;
            }
            if ($tool->isMutating() && ! $planActions) {
                continue;
            }
            if (is_array($policy['allowed_tools']) && ! in_array($toolName, $policy['allowed_tools'], true)) {
                continue;
            }

            $required = $tool->requiredPermissions();
            if ($isSuper || $isRoot || empty($required) || ! empty(array_intersect($required, $perms))) {
                $permittedTools[] = $toolName;
            }
        }

        $canEditStoreSettings = $copilotEnabled && ($isSuper || $isRoot || ! empty(array_intersect(['manage_setting', 'edit_setting'], $perms)));
        $canManageUserAccess = $isSuper || $isRoot || ! empty(array_intersect(['manage_users', 'edit_users', 'manage_roles', 'edit_roles', 'manage_setting'], $perms));

        $result = [
            'has_role' => $hasRole,
            'role_name' => $sec['role_name'],
            'is_super_admin' => $isSuper,
            'is_root_owner' => $isRoot,
            'copilot_enabled' => $copilotEnabled,
            'voice_enabled' => $voiceEnabled,
            'actions_enabled' => $copilotEnabled && $planActions,
            'custom_instructions_enabled' => $customEnabled,
            'can_edit_store_settings' => $canEditStoreSettings,
            'can_manage_user_access' => $canManageUserAccess,
            'allowed_capabilities' => $grantedCapabilities,
            'allowed_tools' => $permittedTools,
            'report_access' => $allPermittedReports,
            'capabilities_detail' => $capEval,
            'policy' => $policy,
        ];

        if (! app()->environment('testing')) {
            if (count($this->effectiveAccessCache) > 64) {
                $this->effectiveAccessCache = [];
            }
            $this->effectiveAccessCache[$effKey] = $result;
        }

        return $result;
    }

    /**
     * Validate and update user-wise AI access controls.
     * Enforces tenant boundaries, prevents escalation above subscription plan, and logs RBAC audit trail.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function updatePolicy(User $actor, User $target, array $input): array
    {
        $actorIsSuper = $actor->hasRole(Role::SUPER_ADMIN);

        if (! $actorIsSuper) {
            if ($target->hasRole(Role::SUPER_ADMIN)) {
                throw new AuthorizationException('You are not authorized to configure AI access for Super Admin accounts.');
            }

            /** @var UserAuthorizationService $authService */
            $authService = app(UserAuthorizationService::class);
            $allowedTenants = $authService->authorizedTenantIds($actor);
            if (empty($target->tenant_id) || ! in_array((string) $target->tenant_id, $allowedTenants, true)) {
                throw new AuthorizationException('You are not authorized to configure users outside your store.');
            }
        }

        if (! Schema::hasTable('settings')) {
            throw ValidationException::withMessages([
                'settings' => ['Settings storage table is unavailable.'],
            ]);
        }

        // Enforce subscription plan bounds when explicitly enabling optional add-ons
        $sec = AiPermissionRegistry::resolveSecurityContext($target);
        $entitlements = $sec['entitlements'];
        if (! $target->hasRole(Role::SUPER_ADMIN)) {
            if (($input['voice_enabled'] ?? null) === true && ! ($entitlements['ai_voice'] ?? false)) {
                throw ValidationException::withMessages([
                    'voice_enabled' => ['Cannot enable Voice AI: the user\'s active subscription plan does not include the ai_voice feature.'],
                ]);
            }
            if (($input['custom_instructions_enabled'] ?? null) === true && ! ($entitlements['ai_custom_instructions'] ?? false)) {
                throw ValidationException::withMessages([
                    'custom_instructions_enabled' => ['Cannot enable Custom Instructions: the user\'s active subscription plan does not include ai_custom_instructions.'],
                ]);
            }
        }

        $validCaps = AiPermissionRegistry::capabilityKeys();
        $validTools = app(ToolRegistry::class)->allNames();
        $validReports = AiPermissionRegistry::REPORT_KEYS;

        $allowedCaps = array_key_exists('allowed_capabilities', $input)
            ? ($input['allowed_capabilities'] === null
                ? null
                : array_values(array_intersect(array_map('strval', (array) $input['allowed_capabilities']), $validCaps)))
            : null;
        $allowedTools = array_key_exists('allowed_tools', $input)
            ? ($input['allowed_tools'] === null
                ? null
                : array_values(array_intersect(array_map('strval', (array) $input['allowed_tools']), $validTools)))
            : null;
        $reportAccess = array_key_exists('report_access', $input)
            ? ($input['report_access'] === null
                ? null
                : array_values(array_intersect(array_map('strval', (array) $input['report_access']), $validReports)))
            : null;

        $existing = $this->getRawPolicy($target);

        $policyPayload = [
            'copilot_enabled' => array_key_exists('copilot_enabled', $input)
                ? ($input['copilot_enabled'] === null ? null : (bool) $input['copilot_enabled'])
                : $existing['copilot_enabled'],
            'voice_enabled' => array_key_exists('voice_enabled', $input)
                ? ($input['voice_enabled'] === null ? null : (bool) $input['voice_enabled'])
                : $existing['voice_enabled'],
            'custom_instructions_enabled' => array_key_exists('custom_instructions_enabled', $input)
                ? ($input['custom_instructions_enabled'] === null ? null : (bool) $input['custom_instructions_enabled'])
                : $existing['custom_instructions_enabled'],
            'allowed_capabilities' => array_key_exists('allowed_capabilities', $input)
                ? $allowedCaps
                : $existing['allowed_capabilities'],
            'allowed_tools' => array_key_exists('allowed_tools', $input)
                ? $allowedTools
                : $existing['allowed_tools'],
            'report_access' => array_key_exists('report_access', $input)
                ? $reportAccess
                : $existing['report_access'],
            'updated_by' => (int) $actor->id,
            'updated_at' => now()->toIso8601String(),
        ];

        $tenantScope = $target->tenant_id ?: null;
        $settingKey = self::settingKeyForUser((int) $target->id);

        $existingRow = Setting::withoutGlobalScope('tenant')
            ->where('key', $settingKey)
            ->when($tenantScope !== null, fn ($q) => $q->where('tenant_id', $tenantScope), fn ($q) => $q->whereNull('tenant_id'))
            ->first();

        if ($existingRow) {
            $existingRow->value = (string) json_encode($policyPayload, JSON_UNESCAPED_SLASHES);
            $existingRow->save();
        } else {
            Setting::withoutGlobalScope('tenant')->create([
                'tenant_id' => $tenantScope,
                'key' => $settingKey,
                'value' => (string) json_encode($policyPayload, JSON_UNESCAPED_SLASHES),
            ]);
        }

        $this->forgetCache($target);

        app(RbacAuditService::class)->log(
            eventType: 'ai_user_access_updated',
            actor: $actor,
            targetRoleId: null,
            targetUserId: (int) $target->id,
            ownerUserId: null,
            storeId: null,
            tenantId: $tenantScope,
            payload: [
                'copilot_enabled' => $policyPayload['copilot_enabled'],
                'voice_enabled' => $policyPayload['voice_enabled'],
                'custom_instructions_enabled' => $policyPayload['custom_instructions_enabled'],
                'allowed_capabilities_count' => is_array($policyPayload['allowed_capabilities']) ? count($policyPayload['allowed_capabilities']) : null,
                'allowed_tools_count' => is_array($policyPayload['allowed_tools']) ? count($policyPayload['allowed_tools']) : null,
                'report_access' => $policyPayload['report_access'],
            ]
        );

        return $this->resolveEffectiveAccess($target);
    }
}
