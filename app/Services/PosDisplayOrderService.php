<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Store;
use App\Models\StorePosCategoryOrder;
use App\Models\StorePosProductOrder;
use App\Models\User;
use App\Models\UserStore;
use App\Services\Rbac\RoleResolutionService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Manages store-scoped custom POS category and product display ordering.
 */
class PosDisplayOrderService
{
    public function __construct(
        private RoleResolutionService $roleResolutionService
    ) {
    }

    /**
     * Resolve and authorize target store for POS Display Order operations.
     */
    public function resolveAuthorizedStore(User $actor, ?int $storeId = null): ?Store
    {
        $store = null;

        if ($storeId !== null && $storeId > 0) {
            $store = Store::whereKey($storeId)->first();
            if (! $store) {
                return null;
            }
        } else {
            $store = $this->roleResolutionService->resolveActiveStore($actor);
            if (! $store) {
                return null;
            }
        }

        if (empty($store->tenant_id)) {
            return null;
        }

        $isOwner = (int) $store->user_id === (int) $actor->id;
        $isAssigned = UserStore::where('user_id', $actor->id)
            ->where('store_id', $store->id)
            ->exists();

        if (! $isOwner && ! $isAssigned) {
            return null;
        }

        $effective = $this->roleResolutionService->resolveEffectiveRole($actor, $store);
        if (! ($effective['has_role'] ?? false)) {
            return null;
        }

        return $store;
    }

    /**
     * List all authorized stores manageable by the actor.
     */
    public function listAuthorizedStores(User $actor): array
    {
        $assignedStoreIds = UserStore::where('user_id', $actor->id)->pluck('store_id')->all();

        $stores = Store::query()
            ->where(function ($q) use ($actor, $assignedStoreIds) {
                $q->where('user_id', $actor->id);
                if (! empty($assignedStoreIds)) {
                    $q->orWhereIn('id', $assignedStoreIds);
                }
            })
            ->whereNotNull('tenant_id')
            ->orderBy('id', 'asc')
            ->get();

        $activeTenantId = (string) ($actor->tenant_id ?? '');

        return $stores->filter(function (Store $store) use ($actor) {
            $resolved = $this->roleResolutionService->resolveEffectiveRole($actor, $store);

            return (bool) ($resolved['has_role'] ?? false);
        })->map(function (Store $store) use ($activeTenantId) {
            return [
                'id' => (int) $store->id,
                'name' => $store->display_name ?: $store->name,
                'tenant_id' => (string) $store->tenant_id,
                'is_active_session_store' => (string) $store->tenant_id === $activeTenantId,
            ];
        })->values()->all();
    }

    /**
     * Retrieve categories for a store ordered by custom sort_order then id ASC.
     */
    public function getCategoriesForOrdering(Store $store): array
    {
        $tenantId = (string) $store->tenant_id;
        $hasOrderTable = Schema::hasTable('store_pos_category_orders');

        $query = ProductCategory::withoutGlobalScope('tenant')
            ->where('product_categories.tenant_id', $tenantId)
            ->with('media');

        $activeCountConstraint = function ($q) use ($tenantId) {
            $q->withoutGlobalScope('tenant')
                ->where('products.tenant_id', $tenantId)
                ->where(function ($activeQ) {
                    $activeQ->where('products.is_active', true)
                        ->orWhereNull('products.is_active');
                });
        };

        if ($hasOrderTable) {
            $query->leftJoin('store_pos_category_orders as spco', function ($join) use ($store, $tenantId) {
                $join->on('spco.category_id', '=', 'product_categories.id')
                    ->where('spco.store_id', '=', (int) $store->id)
                    ->where('spco.tenant_id', '=', $tenantId);
            })
                ->select('product_categories.*')
                ->withCount(['products' => $activeCountConstraint])
                ->addSelect('spco.sort_order as custom_sort_order')
                ->orderByRaw('CASE WHEN spco.sort_order IS NULL THEN 1 ELSE 0 END ASC')
                ->orderBy('spco.sort_order', 'asc')
                ->orderBy('product_categories.id', 'asc');
        } else {
            $query->select('product_categories.*')
                ->withCount(['products' => $activeCountConstraint])
                ->orderBy('product_categories.id', 'asc');
        }

        return $query->get()->map(function (ProductCategory $cat, int $index) {
            return [
                'id' => (int) $cat->id,
                'name' => $cat->name,
                'image' => $cat->image_url,
                'products_count' => (int) ($cat->products_count ?? 0),
                'sort_order' => $cat->custom_sort_order !== null ? (int) $cat->custom_sort_order : ($index + 1),
                'has_custom_order' => $cat->custom_sort_order !== null,
            ];
        })->values()->all();
    }

    /**
     * Retrieve active products in a category ordered by custom sort_order then id DESC.
     *
     * @return array{category: array, products: array, inactive_preserved_count: int}
     */
    public function getProductsForOrdering(Store $store, int $categoryId): array
    {
        $tenantId = (string) $store->tenant_id;

        $category = ProductCategory::withoutGlobalScope('tenant')
            ->where('id', $categoryId)
            ->where('tenant_id', $tenantId)
            ->first();

        if (! $category) {
            throw new ModelNotFoundException('Category not found for the selected store.');
        }

        $hasOrderTable = Schema::hasTable('store_pos_product_orders');

        $query = Product::withoutGlobalScope('tenant')
            ->where('products.tenant_id', $tenantId)
            ->where('products.product_category_id', (int) $category->id)
            ->where(function ($activeQ) {
                $activeQ->where('products.is_active', true)
                    ->orWhereNull('products.is_active');
            })
            ->with(['media', 'mainProduct.media', 'variationProduct.variationType']);

        if ($hasOrderTable) {
            $query->leftJoin('store_pos_product_orders as sppo', function ($join) use ($store, $tenantId, $category) {
                $join->on('sppo.product_id', '=', 'products.id')
                    ->where('sppo.store_id', '=', (int) $store->id)
                    ->where('sppo.tenant_id', '=', $tenantId)
                    ->where('sppo.category_id', '=', (int) $category->id);
            })
                ->select([
                    'products.*',
                    'sppo.sort_order as custom_sort_order',
                ])
                ->orderByRaw('CASE WHEN sppo.sort_order IS NULL THEN 1 ELSE 0 END ASC')
                ->orderBy('sppo.sort_order', 'asc')
                ->orderBy('products.id', 'desc');
        } else {
            $query->select('products.*')
                ->orderBy('products.id', 'desc');
        }

        $products = $query->get()->map(function (Product $product, int $index) {
            $media = $product->getMedia(Product::PATH)->first()
                ?? $product->mainProduct?->getMedia(\App\Models\MainProduct::PATH)->first();
            $imageUrls = $product->mainProduct?->image_url['imageUrls'] ?? [];
            $resolvedImage = $media ? $media->getFullUrl() : ($imageUrls[0] ?? '');

            return [
                'id' => (int) $product->id,
                'name' => $product->name,
                'code' => $product->code,
                'product_price' => (float) $product->product_price,
                'variation_name' => $product->variationProduct?->variationType?->name,
                'pack_size' => $product->pack_size !== null ? (float) $product->pack_size : null,
                'pack_size_unit' => $product->pack_size_unit,
                'image' => $resolvedImage,
                'sort_order' => $product->custom_sort_order !== null ? (int) $product->custom_sort_order : ($index + 1),
                'has_custom_order' => $product->custom_sort_order !== null,
            ];
        })->values()->all();

        $inactivePreservedCount = 0;
        if ($hasOrderTable) {
            $inactivePreservedCount = StorePosProductOrder::query()
                ->join('products', 'products.id', '=', 'store_pos_product_orders.product_id')
                ->where('store_pos_product_orders.store_id', (int) $store->id)
                ->where('store_pos_product_orders.tenant_id', $tenantId)
                ->where('store_pos_product_orders.category_id', (int) $category->id)
                ->where('products.is_active', false)
                ->count();
        }

        return [
            'category' => [
                'id' => (int) $category->id,
                'name' => $category->name,
            ],
            'products' => $products,
            'inactive_preserved_count' => (int) $inactivePreservedCount,
        ];
    }

    /**
     * Transactionally persist custom category order for a store while preserving omitted valid categories.
     *
     * @param  array<int, int>  $orderedCategoryIds
     */
    public function saveCategoryOrder(Store $store, array $orderedCategoryIds): array
    {
        $tenantId = (string) $store->tenant_id;
        $orderedCategoryIds = array_values(array_map('intval', $orderedCategoryIds));

        if (! empty($orderedCategoryIds)) {
            $validIds = ProductCategory::withoutGlobalScope('tenant')
                ->where('tenant_id', $tenantId)
                ->whereIn('id', $orderedCategoryIds)
                ->pluck('id')
                ->map(fn ($v) => (int) $v)
                ->all();

            $invalidIds = array_values(array_diff($orderedCategoryIds, $validIds));
            if (! empty($invalidIds)) {
                throw ValidationException::withMessages([
                    'category_ids' => ['One or more selected categories do not belong to this store.'],
                ]);
            }
        }

        DB::transaction(function () use ($store, $tenantId, $orderedCategoryIds) {
            $existingIds = StorePosCategoryOrder::query()
                ->where('store_id', (int) $store->id)
                ->where('tenant_id', $tenantId)
                ->orderBy('sort_order', 'asc')
                ->orderBy('id', 'asc')
                ->lockForUpdate()
                ->pluck('category_id')
                ->map(fn ($v) => (int) $v)
                ->all();

            $omittedExistingIds = array_values(array_diff($existingIds, $orderedCategoryIds));
            if (! empty($omittedExistingIds)) {
                $omittedValidIds = ProductCategory::withoutGlobalScope('tenant')
                    ->where('tenant_id', $tenantId)
                    ->whereIn('id', $omittedExistingIds)
                    ->pluck('id')
                    ->map(fn ($v) => (int) $v)
                    ->all();
                $omittedExistingIds = array_values(array_intersect($omittedExistingIds, $omittedValidIds));
            }

            $finalSequence = array_values(array_merge($orderedCategoryIds, $omittedExistingIds));

            StorePosCategoryOrder::query()
                ->where('store_id', (int) $store->id)
                ->where('tenant_id', $tenantId)
                ->delete();

            $now = now();
            $rows = [];
            foreach ($finalSequence as $index => $categoryId) {
                $rows[] = [
                    'tenant_id' => $tenantId,
                    'store_id' => (int) $store->id,
                    'category_id' => (int) $categoryId,
                    'sort_order' => $index + 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            if (! empty($rows)) {
                StorePosCategoryOrder::insert($rows);
            }
        });

        return $this->getCategoriesForOrdering($store);
    }

    /**
     * Transactionally persist custom product order for a store + category, preserving inactive/omitted rows.
     *
     * @param  array<int, int>  $orderedProductIds
     */
    public function saveProductOrder(Store $store, int $categoryId, array $orderedProductIds): array
    {
        $tenantId = (string) $store->tenant_id;

        $categoryExists = ProductCategory::withoutGlobalScope('tenant')
            ->where('id', $categoryId)
            ->where('tenant_id', $tenantId)
            ->exists();

        if (! $categoryExists) {
            throw ValidationException::withMessages([
                'category_id' => ['Selected category does not belong to this store.'],
            ]);
        }

        $orderedProductIds = array_values(array_map('intval', $orderedProductIds));

        if (! empty($orderedProductIds)) {
            $validIds = Product::withoutGlobalScope('tenant')
                ->where('tenant_id', $tenantId)
                ->where('product_category_id', $categoryId)
                ->whereIn('id', $orderedProductIds)
                ->pluck('id')
                ->map(fn ($v) => (int) $v)
                ->all();

            $invalidIds = array_values(array_diff($orderedProductIds, $validIds));
            if (! empty($invalidIds)) {
                throw ValidationException::withMessages([
                    'product_ids' => ['One or more products do not belong to the selected category and store.'],
                ]);
            }
        }

        DB::transaction(function () use ($store, $tenantId, $categoryId, $orderedProductIds) {
            $existingIds = StorePosProductOrder::query()
                ->where('store_id', (int) $store->id)
                ->where('tenant_id', $tenantId)
                ->where('category_id', $categoryId)
                ->orderBy('sort_order', 'asc')
                ->orderBy('id', 'asc')
                ->lockForUpdate()
                ->pluck('product_id')
                ->map(fn ($v) => (int) $v)
                ->all();

            // Preserve omitted (e.g. inactive/archived) products still belonging to this category & store
            $omittedExistingIds = array_values(array_diff($existingIds, $orderedProductIds));
            if (! empty($omittedExistingIds)) {
                $omittedValidIds = Product::withoutGlobalScope('tenant')
                    ->where('tenant_id', $tenantId)
                    ->where('product_category_id', $categoryId)
                    ->whereIn('id', $omittedExistingIds)
                    ->pluck('id')
                    ->map(fn ($v) => (int) $v)
                    ->all();
                $omittedExistingIds = array_values(array_intersect($omittedExistingIds, $omittedValidIds));
            }

            $finalSequence = array_values(array_merge($orderedProductIds, $omittedExistingIds));

            StorePosProductOrder::query()
                ->where('store_id', (int) $store->id)
                ->where('tenant_id', $tenantId)
                ->where('category_id', $categoryId)
                ->delete();

            $now = now();
            $rows = [];
            foreach ($finalSequence as $index => $productId) {
                $rows[] = [
                    'tenant_id' => $tenantId,
                    'store_id' => (int) $store->id,
                    'category_id' => $categoryId,
                    'product_id' => (int) $productId,
                    'sort_order' => $index + 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            if (! empty($rows)) {
                StorePosProductOrder::insert($rows);
            }
        });

        return $this->getProductsForOrdering($store, $categoryId);
    }

    /**
     * Reset category display order strictly for the target store.
     */
    public function resetCategoryOrder(Store $store): array
    {
        StorePosCategoryOrder::query()
            ->where('store_id', (int) $store->id)
            ->where('tenant_id', (string) $store->tenant_id)
            ->delete();

        return $this->getCategoriesForOrdering($store);
    }

    /**
     * Reset product display order strictly for the target store + category.
     */
    public function resetProductOrder(Store $store, int $categoryId): array
    {
        $categoryExists = ProductCategory::withoutGlobalScope('tenant')
            ->where('id', $categoryId)
            ->where('tenant_id', (string) $store->tenant_id)
            ->exists();

        if (! $categoryExists) {
            throw new ModelNotFoundException('Category not found for the selected store.');
        }

        StorePosProductOrder::query()
            ->where('store_id', (int) $store->id)
            ->where('tenant_id', (string) $store->tenant_id)
            ->where('category_id', $categoryId)
            ->delete();

        return $this->getProductsForOrdering($store, $categoryId);
    }

    /**
     * Remove stale custom product order rows when a product changes category.
     */
    public function cleanupStaleCategoryOrdersForProduct(int $productId, int $newCategoryId, string $tenantId): void
    {
        if (! Schema::hasTable('store_pos_product_orders')) {
            return;
        }

        StorePosProductOrder::query()
            ->where('product_id', $productId)
            ->where('tenant_id', $tenantId)
            ->where('category_id', '!=', $newCategoryId)
            ->delete();
    }

    /**
     * Apply store-scoped POS custom ordering to category query before pagination.
     */
    public function applyCategoryPosOrdering(mixed $query, Store $store): void
    {
        $baseQuery = method_exists($query, 'getQuery') ? $query->getQuery() : $query;
        $existingOrders = $baseQuery->orders ?? [];

        if (! Schema::hasTable('store_pos_category_orders')) {
            if (empty($existingOrders)) {
                $query->orderBy('product_categories.id', 'asc');
            }

            return;
        }

        $storeId = (int) $store->id;
        $tenantId = (string) $store->tenant_id;

        if (empty($baseQuery->columns)) {
            $query->select('product_categories.*');
        }

        $alreadyJoined = collect($baseQuery->joins ?? [])->contains(
            static fn ($join) => str_contains((string) $join->table, 'store_pos_category_orders')
        );

        if (! $alreadyJoined) {
            $spcoSub = StorePosCategoryOrder::query()
                ->select(['category_id', 'sort_order'])
                ->where('store_id', $storeId)
                ->where('tenant_id', $tenantId);

            $query->leftJoinSub($spcoSub, 'spco', function ($join) {
                $join->on('spco.category_id', '=', 'product_categories.id');
            });
        }

        if (empty($existingOrders)) {
            $query->orderByRaw('CASE WHEN spco.sort_order IS NULL THEN 1 ELSE 0 END ASC')
                ->orderBy('spco.sort_order', 'asc')
                ->orderBy('product_categories.id', 'asc');
        }
    }

    /**
     * Apply store-scoped POS custom ordering to product query before pagination.
     *
     * When a single category is selected:
     *   - configured products first by sppo.sort_order ASC, then unconfigured by products.id DESC.
     * When All Categories is active:
     *   - configured categories first by spco.sort_order ASC,
     *   - unconfigured categories afterward by product_category_id ASC (preserving strict category grouping),
     *   - within each category: configured products by sppo.sort_order ASC, then unconfigured by products.id DESC.
     */
    public function applyProductPosOrdering(mixed $query, Store $store, ?int $categoryId = null): void
    {
        $baseQuery = method_exists($query, 'getQuery') ? $query->getQuery() : $query;
        $existingOrders = $baseQuery->orders ?? [];

        $hasCatTable = Schema::hasTable('store_pos_category_orders');
        $hasProdTable = Schema::hasTable('store_pos_product_orders');

        if (! $hasProdTable && ! $hasCatTable) {
            if (empty($existingOrders)) {
                $query->orderBy('products.id', 'desc');
            }

            return;
        }

        $storeId = (int) $store->id;
        $tenantId = (string) $store->tenant_id;

        if (empty($baseQuery->columns)) {
            $query->select('products.*');
        }

        $existingJoinTables = collect($baseQuery->joins ?? [])->map(static fn ($j) => (string) $j->table);
        $joinedSpco = $existingJoinTables->contains(static fn ($t) => str_contains($t, 'store_pos_category_orders') || str_contains($t, 'as `spco`') || str_contains($t, 'as "spco"') || str_contains($t, ' spco'));
        $joinedSppo = $existingJoinTables->contains(static fn ($t) => str_contains($t, 'store_pos_product_orders') || str_contains($t, 'as `sppo`') || str_contains($t, 'as "sppo"') || str_contains($t, ' sppo'));

        if ($categoryId !== null && $categoryId > 0) {
            if ($hasProdTable && ! $joinedSppo) {
                $sppoSub = StorePosProductOrder::query()
                    ->select(['product_id', 'sort_order'])
                    ->where('store_id', $storeId)
                    ->where('tenant_id', $tenantId)
                    ->where('category_id', $categoryId);

                $query->leftJoinSub($sppoSub, 'sppo', function ($join) {
                    $join->on('sppo.product_id', '=', 'products.id');
                });
            }

            if (empty($existingOrders)) {
                if ($hasProdTable) {
                    $query->orderByRaw('CASE WHEN sppo.sort_order IS NULL THEN 1 ELSE 0 END ASC')
                        ->orderBy('sppo.sort_order', 'asc');
                }
                $query->orderBy('products.id', 'desc');
            }

            return;
        }

        if ($hasCatTable && ! $joinedSpco) {
            $spcoSub = StorePosCategoryOrder::query()
                ->select(['category_id', 'sort_order'])
                ->where('store_id', $storeId)
                ->where('tenant_id', $tenantId);

            $query->leftJoinSub($spcoSub, 'spco', function ($join) {
                $join->on('spco.category_id', '=', 'products.product_category_id');
            });
        }

        if ($hasProdTable && ! $joinedSppo) {
            $sppoSub = StorePosProductOrder::query()
                ->select(['product_id', 'category_id', 'sort_order'])
                ->where('store_id', $storeId)
                ->where('tenant_id', $tenantId);

            $query->leftJoinSub($sppoSub, 'sppo', function ($join) {
                $join->on('sppo.product_id', '=', 'products.id')
                    ->on('sppo.category_id', '=', 'products.product_category_id');
            });
        }

        if (empty($existingOrders)) {
            if ($hasCatTable) {
                $query->orderByRaw('CASE WHEN spco.sort_order IS NULL THEN 1 ELSE 0 END ASC')
                    ->orderBy('spco.sort_order', 'asc');
            }

            // Strict category grouping tie-breaker (configured & unconfigured categories never interleave)
            $query->orderByRaw('COALESCE(products.product_category_id, 2147483647) ASC');

            if ($hasProdTable) {
                $query->orderByRaw('CASE WHEN sppo.sort_order IS NULL THEN 1 ELSE 0 END ASC')
                    ->orderBy('sppo.sort_order', 'asc');
            }

            $query->orderBy('products.id', 'desc');
        }
    }
}
