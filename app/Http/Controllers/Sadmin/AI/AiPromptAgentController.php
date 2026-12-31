<?php

namespace App\Http\Controllers\Sadmin\AI;

use App\Http\Controllers\AppBaseController;
use App\Models\AI\AiAgentConfig;
use App\Models\AI\AiPromptTemplate;
use App\Services\AI\Agents\AgentRegistry;
use App\Services\AI\Tools\ToolRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AiPromptAgentController extends AppBaseController
{
    public function index(): JsonResponse
    {
        $toolRegistry = app(ToolRegistry::class);
        $availableTools = [];
        foreach ($toolRegistry->allNames() as $toolName) {
            $tool = $toolRegistry->get($toolName);
            if (! $tool) {
                continue;
            }
            $meta = \App\Services\AI\Security\AiPermissionRegistry::toolMeta($tool);
            $availableTools[] = [
                'name' => $tool->name(),
                'description' => $tool->description(),
                'required_permissions' => $tool->requiredPermissions(),
                'is_mutating' => $tool->isMutating(),
                'risk_level' => $meta['risk_level'],
                'capability' => $meta['capability'],
                'report_key' => $meta['report_key'],
            ];
        }

        $defaultAgents = [];
        foreach (AgentRegistry::DEFAULT_AGENTS as $agentKey => $meta) {
            $defaultAgents[$agentKey] = [
                'agent_key' => $agentKey,
                'name' => $meta['name'],
                'description' => $meta['description'],
                'system_prompt' => $meta['system_prompt'],
                'allowed_tools' => $meta['allowed_tools'],
            ];
        }

        return $this->sendResponse([
            'prompts' => AiPromptTemplate::orderBy('key')->orderByDesc('version')->get(),
            'agents' => AiAgentConfig::orderBy('sort_order')->orderBy('id')->get(),
            'available_tools' => $availableTools,
            'default_agents' => $defaultAgents,
        ], 'Prompts and agents retrieved successfully.');
    }

    public function savePrompt(Request $request): JsonResponse
    {
        $agentKeys = array_keys(AgentRegistry::DEFAULT_AGENTS);

        $validated = $request->validate([
            'key' => ['required', 'string', 'max:64', 'regex:/^[a-zA-Z0-9_.-]+$/'],
            'agent_key' => ['nullable', 'string', 'max:64', Rule::in($agentKeys)],
            'system_prompt' => ['required', 'string', 'max:15000'],
            'guardrails' => ['nullable', 'array'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $latestVersion = (int) AiPromptTemplate::where('key', $validated['key'])->max('version');
        $newVersion = $latestVersion + 1;

        if ($validated['is_active'] ?? true) {
            AiPromptTemplate::where('key', $validated['key'])->update(['is_active' => false]);
        }

        $template = AiPromptTemplate::create([
            'key' => $validated['key'],
            'agent_key' => filled($validated['agent_key'] ?? null) ? $validated['agent_key'] : null,
            'version' => $newVersion,
            'system_prompt' => trim($validated['system_prompt']),
            'guardrails' => $validated['guardrails'] ?? [],
            'is_active' => (bool) ($validated['is_active'] ?? true),
            'updated_by' => $request->user()?->id,
        ]);

        return $this->sendResponse($template, 'Prompt template saved as v' . $newVersion . '.');
    }

    public function activatePromptVersion(AiPromptTemplate $aiPromptTemplate): JsonResponse
    {
        AiPromptTemplate::where('key', $aiPromptTemplate->key)->update(['is_active' => false]);
        $aiPromptTemplate->is_active = true;
        $aiPromptTemplate->save();

        return $this->sendResponse($aiPromptTemplate->fresh(), 'Prompt template version activated.');
    }

    public function updateAgent(Request $request, AiAgentConfig $aiAgentConfig): JsonResponse
    {
        $validToolNames = app(ToolRegistry::class)->allNames();

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'allowed_tools' => ['sometimes', 'nullable', 'array'],
            'allowed_tools.*' => ['string', 'max:80', Rule::in($validToolNames)],
            'is_active' => ['nullable', 'boolean'],
        ]);

        if (array_key_exists('allowed_tools', $validated)) {
            $validated['allowed_tools'] = array_values(array_unique($validated['allowed_tools'] ?? []));
        }

        $aiAgentConfig->update($validated);

        return $this->sendResponse($aiAgentConfig->fresh(), 'Agent configuration updated.');
    }
}
