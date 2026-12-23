<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\AppBaseController;
use App\Models\User;
use App\Services\PosDisplayOrderService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Manages Store-wise POS Category and Product display ordering.
 */
class PosDisplayOrderController extends AppBaseController
{
    public function __construct(
        private PosDisplayOrderService $displayOrderService
    ) {
    }

    /**
     * Get authorized store's POS category order list.
     */
    public function categories(Request $request): JsonResponse
    {
        if (! Schema::hasTable('store_pos_category_orders')) {
            return $this->sendError('POS display order schema has not been migrated yet.', 503);
        }

        $actor = Auth::user();
        if (! $actor instanceof User) {
            return $this->sendError('Unauthenticated.', 401);
        }

        $requestedStoreId = $request->filled('store_id') ? (int) $request->query('store_id') : null;
        $store = $this->displayOrderService->resolveAuthorizedStore($actor, $requestedStoreId);
        if (! $store) {
            return $this->sendError('Unauthorized access to the selected store.', 403);
        }

        return $this->sendResponse([
            'store' => [
                'id' => (int) $store->id,
                'name' => $store->display_name ?: $store->name,
                'tenant_id' => (string) $store->tenant_id,
            ],
            'stores' => $this->displayOrderService->listAuthorizedStores($actor),
            'categories' => $this->displayOrderService->getCategoriesForOrdering($store),
        ], 'POS category display order retrieved successfully.');
    }

    /**
     * Reorder POS categories for the authorized store.
     */
    public function reorderCategories(Request $request): JsonResponse
    {
        if (! Schema::hasTable('store_pos_category_orders')) {
            return $this->sendError('POS display order schema has not been migrated yet.', 503);
        }

        $validated = $request->validate([
            'store_id' => ['nullable', 'integer'],
            'category_ids' => ['required', 'array', 'min:1'],
            'category_ids.*' => ['required', 'integer', 'distinct'],
        ]);

        $actor = Auth::user();
        if (! $actor instanceof User) {
            return $this->sendError('Unauthenticated.', 401);
        }

        $storeId = isset($validated['store_id']) ? (int) $validated['store_id'] : null;
        $store = $this->displayOrderService->resolveAuthorizedStore($actor, $storeId);
        if (! $store) {
            return $this->sendError('Unauthorized access to the selected store.', 403);
        }

        try {
            $categories = $this->displayOrderService->saveCategoryOrder($store, $validated['category_ids']);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => collect($e->errors())->flatten()->first() ?: 'Validation failed.',
                'errors' => $e->errors(),
            ], 422);
        }

        return $this->sendResponse([
            'store_id' => (int) $store->id,
            'categories' => $categories,
        ], 'POS category order saved successfully.');
    }

    /**
     * Reset POS category display order back to default for the authorized store.
     */
    public function resetCategories(Request $request): JsonResponse
    {
        if (! Schema::hasTable('store_pos_category_orders')) {
            return $this->sendError('POS display order schema has not been migrated yet.', 503);
        }

        $validated = $request->validate([
            'store_id' => ['nullable', 'integer'],
        ]);

        $actor = Auth::user();
        if (! $actor instanceof User) {
            return $this->sendError('Unauthenticated.', 401);
        }

        $storeId = isset($validated['store_id']) ? (int) $validated['store_id'] : null;
        $store = $this->displayOrderService->resolveAuthorizedStore($actor, $storeId);
        if (! $store) {
            return $this->sendError('Unauthorized access to the selected store.', 403);
        }

        $categories = $this->displayOrderService->resetCategoryOrder($store);

        return $this->sendResponse([
            'store_id' => (int) $store->id,
            'categories' => $categories,
        ], 'POS category order reset to default.');
    }

    /**
     * Get authorized store's POS products within a category ordered by custom order.
     */
    public function products(Request $request): JsonResponse
    {
        if (! Schema::hasTable('store_pos_product_orders')) {
            return $this->sendError('POS display order schema has not been migrated yet.', 503);
        }

        $validated = $request->validate([
            'store_id' => ['nullable', 'integer'],
            'category_id' => ['required', 'integer'],
        ]);

        $actor = Auth::user();
        if (! $actor instanceof User) {
            return $this->sendError('Unauthenticated.', 401);
        }

        $storeId = isset($validated['store_id']) ? (int) $validated['store_id'] : null;
        $store = $this->displayOrderService->resolveAuthorizedStore($actor, $storeId);
        if (! $store) {
            return $this->sendError('Unauthorized access to the selected store.', 403);
        }

        try {
            $data = $this->displayOrderService->getProductsForOrdering($store, (int) $validated['category_id']);
        } catch (ModelNotFoundException $e) {
            return $this->sendError($e->getMessage(), 404);
        }

        return $this->sendResponse(array_merge([
            'store_id' => (int) $store->id,
        ], $data), 'POS product display order retrieved successfully.');
    }

    /**
     * Reorder POS products within a category for the authorized store.
     */
    public function reorderProducts(Request $request): JsonResponse
    {
        if (! Schema::hasTable('store_pos_product_orders')) {
            return $this->sendError('POS display order schema has not been migrated yet.', 503);
        }

        $validated = $request->validate([
            'store_id' => ['nullable', 'integer'],
            'category_id' => ['required', 'integer'],
            'product_ids' => ['required', 'array', 'min:1'],
            'product_ids.*' => ['required', 'integer', 'distinct'],
        ]);

        $actor = Auth::user();
        if (! $actor instanceof User) {
            return $this->sendError('Unauthenticated.', 401);
        }

        $storeId = isset($validated['store_id']) ? (int) $validated['store_id'] : null;
        $store = $this->displayOrderService->resolveAuthorizedStore($actor, $storeId);
        if (! $store) {
            return $this->sendError('Unauthorized access to the selected store.', 403);
        }

        try {
            $data = $this->displayOrderService->saveProductOrder(
                $store,
                (int) $validated['category_id'],
                $validated['product_ids']
            );
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => collect($e->errors())->flatten()->first() ?: 'Validation failed.',
                'errors' => $e->errors(),
            ], 422);
        }

        return $this->sendResponse(array_merge([
            'store_id' => (int) $store->id,
        ], $data), 'POS product order saved successfully.');
    }

    /**
     * Reset POS product display order for a specific category within the authorized store.
     */
    public function resetProducts(Request $request): JsonResponse
    {
        if (! Schema::hasTable('store_pos_product_orders')) {
            return $this->sendError('POS display order schema has not been migrated yet.', 503);
        }

        $validated = $request->validate([
            'store_id' => ['nullable', 'integer'],
            'category_id' => ['required', 'integer'],
        ]);

        $actor = Auth::user();
        if (! $actor instanceof User) {
            return $this->sendError('Unauthenticated.', 401);
        }

        $storeId = isset($validated['store_id']) ? (int) $validated['store_id'] : null;
        $store = $this->displayOrderService->resolveAuthorizedStore($actor, $storeId);
        if (! $store) {
            return $this->sendError('Unauthorized access to the selected store.', 403);
        }

        try {
            $data = $this->displayOrderService->resetProductOrder($store, (int) $validated['category_id']);
        } catch (ModelNotFoundException $e) {
            return $this->sendError($e->getMessage(), 404);
        }

        return $this->sendResponse(array_merge([
            'store_id' => (int) $store->id,
        ], $data), 'POS product order reset to default.');
    }
}
