<?php

namespace App\Http\Controllers\Sadmin;

use App\Http\Controllers\AppBaseController;
use App\Models\SaasFeature;
use App\Services\Saas\ModuleRegistryService;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FeatureRegistryController extends AppBaseController
{
    public function __construct(private readonly ModuleRegistryService $registryService)
    {
    }

    public function index(): JsonResponse
    {
        $features = $this->registryService->listFeatures();

        return $this->sendResponse($features, 'Features retrieved successfully.');
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'module_id' => ['required', 'integer', 'exists:saas_modules,id'],
            'key' => ['required', 'string', 'max:100', 'alpha_dash', 'unique:saas_features,key'],
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:500'],
            'legacy_plan_feature_column' => ['nullable', 'string', 'max:100'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
            'dependency_ids' => ['sometimes', 'array'],
            'dependency_ids.*' => ['integer', 'exists:saas_features,id'],
        ]);

        $dependencyIds = $validated['dependency_ids'] ?? null;
        unset($validated['dependency_ids']);

        $feature = $this->registryService->createFeature($validated, $request->user(), $request->ip());

        if (is_array($dependencyIds)) {
            try {
                $feature = $this->registryService->syncFeatureDependencies($feature, $dependencyIds, $request->user(), $request->ip());
            } catch (DomainException $e) {
                return $this->sendError($e->getMessage(), 422);
            }
        }

        return $this->sendResponse($feature, 'Feature created successfully.');
    }

    public function update(Request $request, SaasFeature $saasFeature): JsonResponse
    {
        $validated = $request->validate([
            'module_id' => ['sometimes', 'required', 'integer', 'exists:saas_modules,id'],
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:500'],
            'legacy_plan_feature_column' => ['nullable', 'string', 'max:100'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
            'dependency_ids' => ['sometimes', 'array'],
            'dependency_ids.*' => ['integer', 'exists:saas_features,id'],
        ]);

        $dependencyIds = $validated['dependency_ids'] ?? null;
        unset($validated['dependency_ids']);

        $feature = $this->registryService->updateFeature($saasFeature, $validated, $request->user(), $request->ip());

        if (is_array($dependencyIds)) {
            try {
                $feature = $this->registryService->syncFeatureDependencies($feature, $dependencyIds, $request->user(), $request->ip());
            } catch (DomainException $e) {
                return $this->sendError($e->getMessage(), 422);
            }
        }

        return $this->sendResponse($feature, 'Feature updated successfully.');
    }

    public function toggle(Request $request, SaasFeature $saasFeature): JsonResponse
    {
        $feature = $this->registryService->toggleFeatureActive($saasFeature, $request->user(), $request->ip());

        return $this->sendResponse($feature, 'Feature status updated successfully.');
    }

    public function syncDependencies(Request $request, SaasFeature $saasFeature): JsonResponse
    {
        $validated = $request->validate([
            'dependency_ids' => ['present', 'array'],
            'dependency_ids.*' => ['integer', 'exists:saas_features,id'],
        ]);

        try {
            $feature = $this->registryService->syncFeatureDependencies(
                $saasFeature,
                $validated['dependency_ids'],
                $request->user(),
                $request->ip()
            );

            return $this->sendResponse($feature, 'Feature dependencies updated successfully.');
        } catch (DomainException $e) {
            return $this->sendError($e->getMessage(), 422);
        }
    }
}
