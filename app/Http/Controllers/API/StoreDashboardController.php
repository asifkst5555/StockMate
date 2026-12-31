<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\AppBaseController;
use App\Models\ProductCategory;
use App\Models\Store;
use App\Models\StoreDashboardCategory;
use App\Models\StoreDashboardSetting;
use App\Models\User;
use App\Models\UserStore;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;

class StoreDashboardController extends AppBaseController
{
    /**
     * Resolve target store based on request parameter or current active user tenant.
     */
    protected function resolveStore(?int $storeId = null): ?Store
    {
        $userId = Auth::id();
        /** @var User $user */
        $user = Auth::user();

        if ($storeId) {
            $store = Store::find($storeId);
            if (! $store) {
                return null;
            }

            // Check authorization: Owner or assigned user
            if ((int) $store->user_id === (int) $userId) {
                return $store;
            }

            $isAssigned = UserStore::where('user_id', $userId)
                ->where('store_id', $store->id)
                ->exists();

            if ($isAssigned) {
                return $store;
            }

            // Super Admin can access any store
            if ($user && $user->hasRole('superadmin')) {
                return $store;
            }

            return null;
        }

        // Default to store matching active tenant_id
        if ($user && $user->tenant_id) {
            $activeStore = Store::where('tenant_id', $user->tenant_id)->first();
            if ($activeStore) {
                return $activeStore;
            }
        }

        // Fallback to first authorized store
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

    /**
     * Get active store dashboard configuration for rendering on Dashboard.js.
     */
    public function getDashboardConfig(Request $request): JsonResponse
    {
        $storeId = $request->query('store_id') ? (int) $request->query('store_id') : null;
        $store = $this->resolveStore($storeId);

        if (! $store) {
            return $this->sendResponse([
                'store' => null,
                'banner' => $this->getDefaultBanner(null),
                'categories' => [],
            ], 'No active store found');
        }

        if (! Schema::hasTable('store_dashboard_settings') || ! Schema::hasTable('store_dashboard_categories')) {
            return $this->sendResponse([
                'store' => [
                    'id' => $store->id,
                    'name' => $store->name,
                    'tenant_id' => $store->tenant_id,
                ],
                'banner' => $this->getDefaultBanner($store),
                'categories' => [],
            ], 'Default store dashboard configuration (schema pending)');
        }

        $setting = StoreDashboardSetting::where('store_id', $store->id)->first();
        $bannerData = $setting ? [
            'id' => $setting->id,
            'store_id' => $setting->store_id,
            'banner_title' => $setting->banner_title ?: $store->name,
            'banner_description' => $setting->banner_description ?: 'Welcome to ' . $store->name,
            'banner_eyebrow' => $setting->banner_eyebrow ?: $store->name,
            'banner_image_url' => $setting->banner_image_url,
            'show_browse_catalog_btn' => $setting->show_browse_catalog_btn,
            'browse_catalog_btn_text' => $setting->browse_catalog_btn_text ?: 'Browse Catalog',
            'browse_catalog_btn_url' => $setting->browse_catalog_btn_url ?: '/user/products',
            'show_open_pos_btn' => $setting->show_open_pos_btn,
            'open_pos_btn_text' => $setting->open_pos_btn_text ?: 'Open POS',
            'open_pos_btn_url' => $setting->open_pos_btn_url ?: '/user/pos',
        ] : $this->getDefaultBanner($store);

        $categories = StoreDashboardCategory::where('store_id', $store->id)
            ->where('is_active', true)
            ->with(['productCategory' => function ($q) {
                $q->withoutGlobalScopes();
            }])
            ->orderBy('sort_order', 'asc')
            ->orderBy('id', 'asc')
            ->limit(8)
            ->get()
            ->map(function ($cat) {
                return [
                    'id' => $cat->id,
                    'store_id' => $cat->store_id,
                    'product_category_id' => $cat->product_category_id,
                    'category_name' => $cat->productCategory?->name ?: $cat->display_title,
                    'display_title' => $cat->display_title,
                    'description' => $cat->description ?: '',
                    'icon' => $cat->icon ?: 'leaf',
                    'image_url' => $cat->image_url,
                    'sort_order' => $cat->sort_order,
                    'is_active' => $cat->is_active,
                ];
            });

        return $this->sendResponse([
            'store' => [
                'id' => $store->id,
                'name' => $store->name,
                'tenant_id' => $store->tenant_id,
            ],
            'banner' => $bannerData,
            'categories' => $categories,
        ], 'Dashboard configuration retrieved successfully');
    }

    /**
     * Get customization data for management interface (all categories + banner + available main categories).
     */
    public function getCustomizationData(Request $request): JsonResponse
    {
        $storeId = $request->query('store_id') ? (int) $request->query('store_id') : null;
        $store = $this->resolveStore($storeId);

        if (! $store) {
            return $this->sendError('Store not found or unauthorized access.', 403);
        }

        if (! Schema::hasTable('store_dashboard_settings') || ! Schema::hasTable('store_dashboard_categories')) {
            return $this->sendResponse([
                'store' => [
                    'id' => $store->id,
                    'name' => $store->name,
                    'tenant_id' => $store->tenant_id,
                ],
                'banner' => $this->getDefaultBanner($store),
                'categories' => [],
                'all_categories' => [],
            ], 'Customization data (schema pending)');
        }

        $setting = StoreDashboardSetting::where('store_id', $store->id)->first();
        $bannerData = $setting ? [
            'id' => $setting->id,
            'store_id' => $setting->store_id,
            'banner_title' => $setting->banner_title ?: '',
            'banner_description' => $setting->banner_description ?: '',
            'banner_eyebrow' => $setting->banner_eyebrow ?: '',
            'banner_image_url' => $setting->banner_image_url,
            'show_browse_catalog_btn' => $setting->show_browse_catalog_btn,
            'browse_catalog_btn_text' => $setting->browse_catalog_btn_text ?: 'Browse Catalog',
            'browse_catalog_btn_url' => $setting->browse_catalog_btn_url ?: '/user/products',
            'show_open_pos_btn' => $setting->show_open_pos_btn,
            'open_pos_btn_text' => $setting->open_pos_btn_text ?: 'Open POS',
            'open_pos_btn_url' => $setting->open_pos_btn_url ?: '/user/pos',
        ] : $this->getDefaultBanner($store);

        $categories = StoreDashboardCategory::where('store_id', $store->id)
            ->with(['productCategory' => function ($q) {
                $q->withoutGlobalScopes();
            }])
            ->orderBy('sort_order', 'asc')
            ->orderBy('id', 'asc')
            ->get()
            ->map(function ($cat) {
                return [
                    'id' => $cat->id,
                    'store_id' => $cat->store_id,
                    'product_category_id' => $cat->product_category_id,
                    'category_name' => $cat->productCategory?->name ?: $cat->display_title,
                    'display_title' => $cat->display_title,
                    'description' => $cat->description ?: '',
                    'icon' => $cat->icon ?: 'leaf',
                    'image_url' => $cat->image_url,
                    'sort_order' => $cat->sort_order,
                    'is_active' => (bool) $cat->is_active,
                ];
            });

        // Available main product categories for this store's tenant
        $availableProductCategories = ProductCategory::withoutGlobalScopes()
            ->where('tenant_id', $store->tenant_id)
            ->orderBy('name', 'asc')
            ->get(['id', 'name'])
            ->map(function ($c) {
                return [
                    'id' => $c->id,
                    'name' => $c->name,
                ];
            });

        return $this->sendResponse([
            'store' => [
                'id' => $store->id,
                'name' => $store->name,
                'tenant_id' => $store->tenant_id,
            ],
            'banner' => $bannerData,
            'categories' => $categories,
            'available_product_categories' => $availableProductCategories,
            'max_allowed' => 8,
            'current_count' => $categories->count(),
        ], 'Customization data retrieved successfully');
    }

    /**
     * Save / update store dashboard banner settings.
     */
    public function saveBanner(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'store_id' => ['required', 'integer'],
            'banner_title' => ['nullable', 'string', 'max:255'],
            'banner_description' => ['nullable', 'string', 'max:1000'],
            'banner_eyebrow' => ['nullable', 'string', 'max:255'],
            'show_browse_catalog_btn' => ['nullable', 'boolean'],
            'browse_catalog_btn_text' => ['nullable', 'string', 'max:100'],
            'browse_catalog_btn_url' => ['nullable', 'string', 'max:255'],
            'show_open_pos_btn' => ['nullable', 'boolean'],
            'open_pos_btn_text' => ['nullable', 'string', 'max:100'],
            'open_pos_btn_url' => ['nullable', 'string', 'max:255'],
            'banner_image' => ['nullable', 'file', 'image', 'mimes:jpeg,png,jpg,webp,bmp', 'mimetypes:image/jpeg,image/png,image/webp,image/bmp,image/x-ms-bmp', 'max:5120'],
        ]);

        if ($validator->fails()) {
            return $this->sendError($validator->errors()->first(), 422);
        }

        $store = $this->resolveStore((int) $request->input('store_id'));
        if (! $store) {
            return $this->sendError('Unauthorized access to this store.', 403);
        }

        try {
            DB::beginTransaction();

            /** @var StoreDashboardSetting $setting */
            $setting = StoreDashboardSetting::firstOrNew(['store_id' => $store->id]);
            $setting->tenant_id = $store->tenant_id;
            $setting->banner_title = $request->input('banner_title');
            $setting->banner_description = $request->input('banner_description');
            $setting->banner_eyebrow = $request->input('banner_eyebrow');
            $setting->show_browse_catalog_btn = filter_var($request->input('show_browse_catalog_btn', true), FILTER_VALIDATE_BOOLEAN);
            $setting->browse_catalog_btn_text = $request->input('browse_catalog_btn_text') ?: 'Browse Catalog';
            $setting->browse_catalog_btn_url = $request->input('browse_catalog_btn_url') ?: '/user/products';
            $setting->show_open_pos_btn = filter_var($request->input('show_open_pos_btn', true), FILTER_VALIDATE_BOOLEAN);
            $setting->open_pos_btn_text = $request->input('open_pos_btn_text') ?: 'Open POS';
            $setting->open_pos_btn_url = $request->input('open_pos_btn_url') ?: '/user/pos';
            $setting->save();

            if ($request->hasFile('banner_image')) {
                app(\App\Services\Media\ImageProcessingService::class)->attachToMediaCollection(
                    $setting,
                    $request->file('banner_image'),
                    StoreDashboardSetting::BANNER_IMAGE_COLLECTION,
                    config('app.media_disc', 'public'),
                    null,
                    true
                );
            }

            DB::commit();

            return $this->sendResponse([
                'id' => $setting->id,
                'store_id' => $setting->store_id,
                'banner_title' => $setting->banner_title,
                'banner_description' => $setting->banner_description,
                'banner_eyebrow' => $setting->banner_eyebrow,
                'banner_image_url' => $setting->banner_image_url,
                'show_browse_catalog_btn' => $setting->show_browse_catalog_btn,
                'browse_catalog_btn_text' => $setting->browse_catalog_btn_text,
                'browse_catalog_btn_url' => $setting->browse_catalog_btn_url,
                'show_open_pos_btn' => $setting->show_open_pos_btn,
                'open_pos_btn_text' => $setting->open_pos_btn_text,
                'open_pos_btn_url' => $setting->open_pos_btn_url,
            ], 'Store dashboard banner updated successfully');
        } catch (Exception $e) {
            DB::rollBack();
            return $this->sendError('Failed to save banner: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Add a dashboard category shortcut.
     */
    public function storeCategory(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'store_id' => ['required', 'integer'],
            'product_category_id' => ['required', 'integer'],
            'display_title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:500'],
            'icon' => ['nullable', 'string', 'max:100'],
            'sort_order' => ['nullable', 'integer', 'min:1', 'max:8'],
            'is_active' => ['nullable'],
            'image' => ['nullable', 'file', 'image', 'mimes:jpeg,png,jpg,webp,bmp', 'mimetypes:image/jpeg,image/png,image/webp,image/bmp,image/x-ms-bmp', 'max:5120'],
        ]);

        if ($validator->fails()) {
            return $this->sendError($validator->errors()->first(), 422);
        }

        $store = $this->resolveStore((int) $request->input('store_id'));
        if (! $store) {
            return $this->sendError('Unauthorized access to this store.', 403);
        }

        // Enforce maximum 8 categories per store
        $currentCount = StoreDashboardCategory::where('store_id', $store->id)->count();
        if ($currentCount >= 8) {
            return $this->sendError('Maximum 8 dashboard categories allowed per store.', 422);
        }

        // Check linked main category exists for this tenant
        $productCategory = ProductCategory::withoutGlobalScopes()
            ->where('id', $request->input('product_category_id'))
            ->where('tenant_id', $store->tenant_id)
            ->first();

        if (! $productCategory) {
            return $this->sendError('Selected product category does not exist for this store.', 422);
        }

        // Prevent duplicate mapping to the same main product category within this store
        $duplicate = StoreDashboardCategory::where('store_id', $store->id)
            ->where('product_category_id', $productCategory->id)
            ->exists();

        if ($duplicate) {
            return $this->sendError('This product category is already added to the dashboard.', 422);
        }

        try {
            DB::beginTransaction();

            $sortOrder = $request->input('sort_order') ? (int) $request->input('sort_order') : ($currentCount + 1);

            $cat = new StoreDashboardCategory();
            $cat->store_id = $store->id;
            $cat->tenant_id = $store->tenant_id;
            $cat->product_category_id = $productCategory->id;
            $cat->display_title = $request->input('display_title');
            $cat->description = $request->input('description');
            $cat->icon = $request->input('icon') ?: 'leaf';
            $cat->sort_order = min(8, max(1, $sortOrder));
            $cat->is_active = filter_var($request->input('is_active', true), FILTER_VALIDATE_BOOLEAN);
            $cat->save();

            if ($request->hasFile('image')) {
                app(\App\Services\Media\ImageProcessingService::class)->attachToMediaCollection(
                    $cat,
                    $request->file('image'),
                    StoreDashboardCategory::CATEGORY_IMAGE_COLLECTION,
                    config('app.media_disc', 'public')
                );
            }

            DB::commit();

            return $this->sendResponse([
                'id' => $cat->id,
                'store_id' => $cat->store_id,
                'product_category_id' => $cat->product_category_id,
                'category_name' => $productCategory->name,
                'display_title' => $cat->display_title,
                'description' => $cat->description ?: '',
                'icon' => $cat->icon,
                'image_url' => $cat->image_url,
                'sort_order' => $cat->sort_order,
                'is_active' => $cat->is_active,
            ], 'Dashboard category created successfully');
        } catch (Exception $e) {
            DB::rollBack();
            return $this->sendError('Failed to create dashboard category: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Update an existing dashboard category.
     */
    public function updateCategory(Request $request, int $id): JsonResponse
    {
        $cat = StoreDashboardCategory::find($id);
        if (! $cat) {
            return $this->sendError('Dashboard category not found.', 404);
        }

        $store = $this->resolveStore($cat->store_id);
        if (! $store) {
            return $this->sendError('Unauthorized access to this store.', 403);
        }

        $validator = Validator::make($request->all(), [
            'product_category_id' => ['required', 'integer'],
            'display_title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:500'],
            'icon' => ['nullable', 'string', 'max:100'],
            'sort_order' => ['nullable', 'integer', 'min:1', 'max:8'],
            'is_active' => ['nullable'],
            'image' => ['nullable', 'file', 'image', 'mimes:jpeg,png,jpg,webp,bmp', 'mimetypes:image/jpeg,image/png,image/webp,image/bmp,image/x-ms-bmp', 'max:5120'],
        ]);

        if ($validator->fails()) {
            return $this->sendError($validator->errors()->first(), 422);
        }

        $newProdCatId = (int) $request->input('product_category_id');
        $categoryBelongsToTenant = ProductCategory::withoutGlobalScopes()
            ->where('id', $newProdCatId)
            ->where('tenant_id', $store->tenant_id)
            ->exists();

        if (! $categoryBelongsToTenant) {
            return $this->sendError('Selected product category does not exist for this store.', 422);
        }

        if ($newProdCatId !== $cat->product_category_id) {
            $duplicate = StoreDashboardCategory::where('store_id', $store->id)
                ->where('product_category_id', $newProdCatId)
                ->where('id', '!=', $cat->id)
                ->exists();

            if ($duplicate) {
                return $this->sendError('This product category is already linked to another dashboard shortcut.', 422);
            }
        }

        try {
            DB::beginTransaction();

            $cat->product_category_id = $newProdCatId;
            $cat->display_title = $request->input('display_title');
            $cat->description = $request->input('description');
            $cat->icon = $request->input('icon') ?: $cat->icon;
            if ($request->has('sort_order')) {
                $cat->sort_order = min(8, max(1, (int) $request->input('sort_order')));
            }
            if ($request->has('is_active')) {
                $cat->is_active = filter_var($request->input('is_active'), FILTER_VALIDATE_BOOLEAN);
            }
            $cat->save();

            if ($request->hasFile('image')) {
                app(\App\Services\Media\ImageProcessingService::class)->attachToMediaCollection(
                    $cat,
                    $request->file('image'),
                    StoreDashboardCategory::CATEGORY_IMAGE_COLLECTION,
                    config('app.media_disc', 'public'),
                    null,
                    true
                );
            }

            DB::commit();

            return $this->sendResponse([
                'id' => $cat->id,
                'store_id' => $cat->store_id,
                'product_category_id' => $cat->product_category_id,
                'display_title' => $cat->display_title,
                'description' => $cat->description ?: '',
                'icon' => $cat->icon,
                'image_url' => $cat->image_url,
                'sort_order' => $cat->sort_order,
                'is_active' => $cat->is_active,
            ], 'Dashboard category updated successfully');
        } catch (Exception $e) {
            DB::rollBack();
            return $this->sendError('Failed to update dashboard category: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Delete a dashboard category shortcut without deleting the underlying product category.
     */
    public function deleteCategory(int $id): JsonResponse
    {
        $cat = StoreDashboardCategory::find($id);
        if (! $cat) {
            return $this->sendError('Dashboard category not found.', 404);
        }

        $store = $this->resolveStore($cat->store_id);
        if (! $store) {
            return $this->sendError('Unauthorized access to this store.', 403);
        }

        try {
            $cat->clearMediaCollection(StoreDashboardCategory::CATEGORY_IMAGE_COLLECTION);
            $cat->delete();

            return $this->sendSuccess('Dashboard shortcut deleted successfully');
        } catch (Exception $e) {
            return $this->sendError('Failed to delete shortcut: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Toggle category active state.
     */
    public function toggleCategoryStatus(int $id): JsonResponse
    {
        $cat = StoreDashboardCategory::find($id);
        if (! $cat) {
            return $this->sendError('Dashboard category not found.', 404);
        }

        $store = $this->resolveStore($cat->store_id);
        if (! $store) {
            return $this->sendError('Unauthorized access to this store.', 403);
        }

        $cat->is_active = ! $cat->is_active;
        $cat->save();

        return $this->sendResponse([
            'id' => $cat->id,
            'is_active' => $cat->is_active,
        ], 'Category status updated successfully');
    }

    /**
     * Reorder dashboard categories.
     */
    public function reorderCategories(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'store_id' => ['required', 'integer'],
            'order' => ['required', 'array'],
            'order.*.id' => ['required', 'integer'],
            'order.*.sort_order' => ['required', 'integer', 'min:1', 'max:8'],
        ]);

        if ($validator->fails()) {
            return $this->sendError($validator->errors()->first(), 422);
        }

        $store = $this->resolveStore((int) $request->input('store_id'));
        if (! $store) {
            return $this->sendError('Unauthorized access to this store.', 403);
        }

        try {
            DB::beginTransaction();

            foreach ($request->input('order') as $item) {
                StoreDashboardCategory::where('id', $item['id'])
                    ->where('store_id', $store->id)
                    ->update(['sort_order' => (int) $item['sort_order']]);
            }

            DB::commit();

            return $this->sendSuccess('Categories reordered successfully');
        } catch (Exception $e) {
            DB::rollBack();
            return $this->sendError('Failed to reorder categories: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Build default banner structure for stores without custom banner.
     */
    protected function getDefaultBanner(?Store $store): array
    {
        $title = $store ? $store->name : 'StockMate POS – Everyday Essentials';
        return [
            'id' => null,
            'store_id' => $store ? $store->id : null,
            'banner_title' => $title,
            'banner_description' => 'Real-time multi-branch store inventory management with live pricing and POS checkout.',
            'banner_eyebrow' => $store ? $store->name : 'StockMate POS',
            'banner_image_url' => '/uploads/northstar/banners/banner-northstar-hero.webp',
            'show_browse_catalog_btn' => true,
            'browse_catalog_btn_text' => 'Browse Catalog',
            'browse_catalog_btn_url' => '/user/products',
            'show_open_pos_btn' => true,
            'open_pos_btn_text' => 'Open POS',
            'open_pos_btn_url' => '/user/pos',
        ];
    }
}
