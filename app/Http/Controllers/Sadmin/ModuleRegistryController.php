<?php

namespace App\Http\Controllers\Sadmin;

use App\Http\Controllers\AppBaseController;
use App\Models\SaasModule;
use App\Services\Saas\ModuleRegistryService;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ModuleRegistryController extends AppBaseController
{
    public function __construct(private readonly ModuleRegistryService $registryService)
    {
    }

    public function index(): JsonResponse
    {
        $modules = $this->registryService->listModules();

        return $this->sendResponse($modules, 'Modules retrieved successfully.');
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'key' => ['required', 'string', 'max:100', 'alpha_dash', 'unique:saas_modules,key'],
            'name' => ['required', 'string', 'max:150'],
            'category' => ['nullable', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:500'],
            'icon' => ['nullable', 'string', 'max:80'],
            'is_core' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
        ]);

        $module = $this->registryService->createModule($validated, $request->user(), $request->ip());

        return $this->sendResponse($module, 'Module created successfully.');
    }

    public function update(Request $request, SaasModule $saasModule): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'category' => ['nullable', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:500'],
            'icon' => ['nullable', 'string', 'max:80'],
            'is_core' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
        ]);

        if ($saasModule->is_core && array_key_exists('is_active', $validated) && ! $validated['is_active']) {
            return $this->sendError('Core platform modules cannot be deactivated.', 422);
        }

        $module = $this->registryService->updateModule($saasModule, $validated, $request->user(), $request->ip());

        return $this->sendResponse($module, 'Module updated successfully.');
    }

    public function toggle(Request $request, SaasModule $saasModule): JsonResponse
    {
        try {
            $module = $this->registryService->toggleModuleActive($saasModule, $request->user(), $request->ip());

            return $this->sendResponse($module, 'Module status updated successfully.');
        } catch (DomainException $e) {
            return $this->sendError($e->getMessage(), 422);
        }
    }
}
