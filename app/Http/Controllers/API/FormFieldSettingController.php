<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\AppBaseController;
use App\Models\Store;
use App\Models\UserStore;
use App\Services\DynamicForm\DynamicFormConfigurationService;
use App\Services\DynamicForm\DynamicFormFieldRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class FormFieldSettingController extends AppBaseController
{
    protected DynamicFormConfigurationService $configService;

    public function __construct(DynamicFormConfigurationService $configService)
    {
        $this->configService = $configService;
    }

    /**
     * Get list of configurable forms.
     */
    public function getForms(): JsonResponse
    {
        return $this->sendResponse(
            DynamicFormFieldRegistry::getFormsList(),
            'Forms list retrieved successfully.'
        );
    }

    /**
     * Get field configuration for a given store and form.
     */
    public function getConfiguration(Request $request): JsonResponse
    {
        $formKey = $request->query('form_key', 'customer');
        if (!DynamicFormFieldRegistry::getFormDefinition($formKey)) {
            return $this->sendError("Form '{$formKey}' is not supported.", 404);
        }

        $storeId = $request->query('store_id') ? (int) $request->query('store_id') : null;
        $store = $this->resolveStore($storeId);

        if (!$store) {
            return $this->sendError('Store not found or access denied.', 403);
        }

        $config = $this->configService->getStoreConfiguration($store->id, $formKey);

        return $this->sendResponse([
            'store' => [
                'id' => $store->id,
                'name' => $store->name,
            ],
            'form' => [
                'key' => $formKey,
                'name' => DynamicFormFieldRegistry::getFormDefinition($formKey)['name'] ?? $formKey,
            ],
            'fields' => $config['fields'],
        ], 'Form field settings retrieved successfully.');
    }

    /**
     * Save field configuration for a store and form.
     */
    public function saveConfiguration(Request $request): JsonResponse
    {
        $request->validate([
            'store_id' => 'required|integer',
            'form_key' => 'required|string',
            'fields' => 'required|array',
        ]);

        $store = $this->resolveStore((int) $request->input('store_id'));
        if (!$store) {
            return $this->sendError('Store not found or access denied.', 403);
        }

        $formKey = $request->input('form_key');
        if (!DynamicFormFieldRegistry::getFormDefinition($formKey)) {
            return $this->sendError("Form '{$formKey}' is not supported.", 404);
        }

        $fieldsSettings = $request->input('fields');
        $tenantId = $store->tenant_id ?: (Auth::user()?->tenant_id ?? null);

        try {
            $savedConfig = $this->configService->saveStoreConfiguration(
                $store->id,
                $formKey,
                $fieldsSettings,
                $tenantId
            );

            return $this->sendResponse([
                'store' => [
                    'id' => $store->id,
                    'name' => $store->name,
                ],
                'form' => [
                    'key' => $formKey,
                    'name' => DynamicFormFieldRegistry::getFormDefinition($formKey)['name'] ?? $formKey,
                ],
                'fields' => $savedConfig['fields'],
            ], 'Form field settings updated successfully.');
        } catch (\Exception $e) {
            return $this->sendError($e->getMessage(), 400);
        }
    }

    /**
     * Reset field configuration to default for a store and form.
     */
    public function resetConfiguration(Request $request): JsonResponse
    {
        $request->validate([
            'store_id' => 'required|integer',
            'form_key' => 'required|string',
        ]);

        $store = $this->resolveStore((int) $request->input('store_id'));
        if (!$store) {
            return $this->sendError('Store not found or access denied.', 403);
        }

        $formKey = $request->input('form_key');
        if (!DynamicFormFieldRegistry::getFormDefinition($formKey)) {
            return $this->sendError("Form '{$formKey}' is not supported.", 404);
        }

        $resetConfig = $this->configService->resetToDefault($store->id, $formKey);

        return $this->sendResponse([
            'store' => [
                'id' => $store->id,
                'name' => $store->name,
            ],
            'form' => [
                'key' => $formKey,
                'name' => DynamicFormFieldRegistry::getFormDefinition($formKey)['name'] ?? $formKey,
            ],
            'fields' => $resetConfig['fields'],
        ], 'Form field settings reset to default successfully.');
    }

    /**
     * Resolve store and verify authorization.
     */
    protected function resolveStore(?int $storeId): ?Store
    {
        $user = Auth::user();
        $userId = $user ? $user->id : null;

        if ($storeId) {
            $store = Store::find($storeId);
            if (!$store) {
                return null;
            }

            if ((int) $store->user_id === (int) $userId) {
                return $store;
            }

            $isAssigned = UserStore::where('user_id', $userId)
                ->where('store_id', $store->id)
                ->exists();

            if ($isAssigned) {
                return $store;
            }

            if ($user && $user->hasRole('superadmin')) {
                return $store;
            }

            return null;
        }

        if ($user && $user->tenant_id) {
            $activeStore = Store::where('tenant_id', $user->tenant_id)->first();
            if ($activeStore) {
                return $activeStore;
            }
        }

        $firstStore = Store::where('user_id', $userId)->first();
        if ($firstStore) {
            return $firstStore;
        }

        $assignedStoreId = UserStore::where('user_id', $userId)->value('store_id');
        if ($assignedStoreId) {
            return Store::find($assignedStoreId);
        }

        return null;
    }
}
