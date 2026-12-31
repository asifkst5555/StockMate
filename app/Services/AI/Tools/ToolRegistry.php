<?php

namespace App\Services\AI\Tools;

use App\Services\AI\Contracts\AIToolInterface;
use App\Services\AI\DTO\AICopilotContext;
use App\Services\AI\DTO\ToolResultDTO;
use App\Services\AI\Security\AiPermissionRegistry;
use App\Services\AI\Security\AiUserAccessService;
use App\Services\PlanFeatureService;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

class ToolRegistry
{
    /** @var array<string, AIToolInterface> */
    private array $tools = [];

    /**
     * @param  iterable<int, AIToolInterface>  $tools
     */
    public function __construct(iterable $tools = [])
    {
        foreach ($tools as $tool) {
            $this->register($tool);
        }
    }

    public function register(AIToolInterface $tool): void
    {
        $this->tools[$tool->name()] = $tool;
    }

    public function has(string $name): bool
    {
        return isset($this->tools[$name]);
    }

    public function get(string $name): ?AIToolInterface
    {
        return $this->tools[$name] ?? null;
    }

    /**
     * @return array<int, string>
     */
    public function allNames(): array
    {
        return array_keys($this->tools);
    }

    public function userCanExecute(AIToolInterface $tool, AICopilotContext $context, ?string &$denyReason = null): bool
    {
        if ($context->isSuperAdmin) {
            return true;
        }

        /** @var AiUserAccessService $userAccess */
        $userAccess = app(AiUserAccessService::class);
        if (! $userAccess->isToolAllowedByPolicy($context->user, $tool->name(), $denyReason)) {
            return false;
        }

        if ($tool->isMutating() && ! app(PlanFeatureService::class)->hasFeature($context->user, 'ai_actions')) {
            $denyReason = 'Permission denied: your subscription plan does not include ai_actions.';

            return false;
        }

        $sec = AiPermissionRegistry::resolveSecurityContext($context->user);
        if (! $sec['has_role']) {
            $denyReason = 'Permission denied: no active role assigned for this store.';

            return false;
        }

        if ($sec['is_root_owner']) {
            return true;
        }

        $required = $tool->requiredPermissions();
        if (empty($required)) {
            return true;
        }

        // Strict RBAC + plan-restricted permission enforcement (zero role-name grants)
        if (! empty(array_intersect($required, $sec['effective_permissions']))) {
            return true;
        }

        $denyReason = 'Permission denied: you are not authorized to access this data.';

        return false;
    }

    /**
     * Return provider-ready function schemas for permitted tools only.
     *
     * @param  array<int, string>|null  $allowedToolNames
     * @return array<int, array<string, mixed>>
     */
    public function schemasForContext(AICopilotContext $context, ?array $allowedToolNames = null): array
    {
        $schemas = [];

        if (! $context->isSuperAdmin) {
            /** @var AiUserAccessService $userAccess */
            $userAccess = app(AiUserAccessService::class);
            $effective = $userAccess->resolveEffectiveAccess($context->user);
            $permittedSet = array_flip($effective['allowed_tools']);

            foreach ($this->tools as $name => $tool) {
                if ($allowedToolNames !== null && ! in_array($name, $allowedToolNames, true)) {
                    continue;
                }
                if (! isset($permittedSet[$name])) {
                    continue;
                }

                $schemas[] = [
                    'name' => $tool->name(),
                    'description' => $tool->description(),
                    'parameters' => $tool->parametersSchema(),
                ];
            }

            return $schemas;
        }

        foreach ($this->tools as $name => $tool) {
            if ($allowedToolNames !== null && ! in_array($name, $allowedToolNames, true)) {
                continue;
            }
            if (! $this->userCanExecute($tool, $context)) {
                continue;
            }

            $schemas[] = [
                'name' => $tool->name(),
                'description' => $tool->description(),
                'parameters' => $tool->parametersSchema(),
            ];
        }

        return $schemas;
    }

    /**
     * Execute a named tool AFTER re-verifying agent allowlist, user AI policy, plan entitlements,
     * and RBAC permissions at runtime.
     *
     * @param  array<string, mixed>  $arguments
     * @param  array<int, string>|null  $allowedToolNames
     */
    public function execute(
        string $toolName,
        array $arguments,
        AICopilotContext $context,
        ?array $allowedToolNames = null
    ): ToolResultDTO {
        $tool = $this->tools[$toolName] ?? null;
        if (! $tool) {
            return new ToolResultDTO(false, $toolName, [], '', "Unknown tool: {$toolName}");
        }

        if ($allowedToolNames !== null && ! in_array($toolName, $allowedToolNames, true)) {
            Log::warning('ai.tool.agent_blocked', [
                'tool' => $toolName,
                'tenant_id' => $context->tenantId,
                'user_id' => $context->user->id,
            ]);

            return new ToolResultDTO(false, $toolName, [], '', 'Tool is not permitted for the active agent.');
        }

        $denyReason = null;
        if (! $this->userCanExecute($tool, $context, $denyReason)) {
            Log::warning('ai.tool.permission_denied', [
                'tool' => $toolName,
                'tenant_id' => $context->tenantId,
                'user_id' => $context->user->id,
                'reason' => $denyReason,
            ]);

            return new ToolResultDTO(
                false,
                $toolName,
                [],
                '',
                $denyReason ?: 'Permission denied: you are not authorized to access this data.'
            );
        }

        try {
            $meta = AiPermissionRegistry::toolMeta($tool);
            $result = $tool->execute($arguments, $context);

            if ($tool->isMutating() || ($meta['risk_level'] ?? null) === AiPermissionRegistry::RISK_HIGH_RISK) {
                Log::info('ai.tool.sensitive_executed', [
                    'tool' => $toolName,
                    'risk_level' => $meta['risk_level'] ?? AiPermissionRegistry::RISK_DRAFT,
                    'tenant_id' => $context->tenantId,
                    'user_id' => $context->user->id,
                    'ok' => $result->ok,
                ]);
            }

            return $result;
        } catch (InvalidArgumentException $e) {
            return new ToolResultDTO(false, $toolName, [], '', $e->getMessage());
        } catch (Throwable $e) {
            return new ToolResultDTO(false, $toolName, [], '', 'Unable to complete tool execution safely.');
        }
    }
}
