<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\AppBaseController;
use App\Http\Requests\CreateMainProductRequest;
use App\Http\Requests\UpdateMainProductRequest;
use App\Http\Resources\MainProductCollection;
use App\Http\Resources\MainProductResource;
use App\Models\MainProduct;
use App\Models\Product;
use App\Models\PurchaseItem;
use App\Models\SaleItem;
use App\Models\VariationProduct;
use App\Models\Warehouse;
use App\Repositories\MainProductRepository;
use App\Repositories\ProductRepository;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

class MainProductAPIController extends AppBaseController
{
    /** @var MainProductRepository */
    private $mainProductRepository;

    public function __construct(MainProductRepository $mainProductRepository)
    {
        $this->mainProductRepository = $mainProductRepository;
    }


    /**
     * Resolve and validate warehouse_id within the authenticated user's active tenant/store.
     */
    private function resolveAuthorizedWarehouse(Request $request): Warehouse|JsonResponse|null
    {
        $rawWarehouseId = $request->get('warehouse_id');
        if ($rawWarehouseId === null || $rawWarehouseId === '' || $rawWarehouseId === 'null') {
            return null;
        }

        if (! is_scalar($rawWarehouseId) || ! ctype_digit((string) $rawWarehouseId) || (int) $rawWarehouseId <= 0) {
            return $this->sendError('Invalid warehouse selected.', 403);
        }

        $warehouse = Warehouse::whereKey((int) $rawWarehouseId)->first();
        if (! $warehouse) {
            return $this->sendError('Unauthorized or invalid warehouse.', 403);
        }

        $activeStore = getActiveStore();
        if (
            $activeStore
            && Schema::hasColumn('warehouses', 'store_id')
            && $warehouse->store_id !== null
            && (int) $warehouse->store_id !== (int) $activeStore->id
        ) {
            return $this->sendError('Unauthorized or invalid warehouse.', 403);
        }

        return $warehouse;
    }

    /**
     * Parse scalar or comma-separated ID filters safely into positive integers.
     *
     * @return int[]
     */
    private function parsePositiveIdList(mixed $raw): array
    {
        if ($raw === null || $raw === '' || $raw === '0' || $raw === 0) {
            return [];
        }

        $values = is_array($raw) ? $raw : explode(',', (string) $raw);

        return array_values(array_unique(array_filter(array_map(
            static fn ($item) => (is_scalar($item) && ctype_digit(trim((string) $item))) ? (int) trim((string) $item) : 0,
            $values
        ), static fn (int $id) => $id > 0)));
    }

    public function index(Request $request)
    {
        $isPurchaseCatalog = $request->boolean('purchase_catalog');
        $perPage = getPageSize($request, $isPurchaseCatalog ? 24 : 10);
        $products = $this->mainProductRepository;

        $requestedSort = trim((string) $request->get('sort', ''));
        if (in_array($requestedSort, ['id', '-id', 'cost_asc', 'cost_desc'], true)) {
            $request->query->remove('sort');
            $request->request->remove('sort');
        }

        $warehouse = $this->resolveAuthorizedWarehouse($request);
        if ($warehouse instanceof JsonResponse) {
            return $warehouse;
        }

        $hasActiveFlag = Schema::hasColumn('products', 'is_active');
        $lifecycleFilter = strtolower(trim((string) $request->get('lifecycle_filter', 'active')));
        if ($lifecycleFilter === '' && filter_var($request->get('include_archived'), FILTER_VALIDATE_BOOLEAN)) {
            $lifecycleFilter = 'all';
        }
        $filterActiveChildren = $hasActiveFlag
            && ($isPurchaseCatalog || $request->boolean('active_children_only'))
            && $lifecycleFilter === 'active';

        $applyActiveChildScope = static function ($query) use ($filterActiveChildren): void {
            if ($filterActiveChildren) {
                $query->where(function ($aq) {
                    $aq->where('products.is_active', true)->orWhereNull('products.is_active');
                });
            }
        };

        $this->mainProductRepository->resetScope();

        try {
            if ($request->get('product_unit')) {
                $products->where('product_unit', $request->get('product_unit'));
            }

            if ($request->filled('product_type') && in_array((int) $request->get('product_type'), [MainProduct::SINGLE_PRODUCT, MainProduct::VARIATION_PRODUCT], true)) {
                $products->where('main_products.product_type', (int) $request->get('product_type'));
            }

            $brandIds = $this->parsePositiveIdList(
                $request->input('brand_id') ?? $request->input('filter.brand_id')
            );
            if (! empty($brandIds)) {
                $products->whereHas('products', function ($q) use ($brandIds, $applyActiveChildScope) {
                    $applyActiveChildScope($q);
                    $q->whereIn('products.brand_id', $brandIds);
                });
            }

            $categoryIds = $this->parsePositiveIdList(
                $request->input('category_id')
                    ?? $request->input('product_category_id')
                    ?? $request->input('filter.product_category_id')
            );
            if (! empty($categoryIds)) {
                $products->whereHas('products', function ($q) use ($categoryIds, $applyActiveChildScope) {
                    $applyActiveChildScope($q);
                    $q->whereIn('products.product_category_id', $categoryIds);
                });
            }

            $directSearch = trim((string) ($request->input('search') ?? ''));
            if ($directSearch !== '') {
                $products->where(function ($outer) use ($directSearch, $applyActiveChildScope) {
                    $outer->where('main_products.name', 'like', '%' . $directSearch . '%')
                        ->orWhere('main_products.code', 'like', '%' . $directSearch . '%')
                        ->orWhereHas('products', function ($q) use ($directSearch, $applyActiveChildScope) {
                            $applyActiveChildScope($q);
                            $q->where(function ($pq) use ($directSearch) {
                                $pq->where('products.name', 'like', '%' . $directSearch . '%')
                                    ->orWhere('products.code', 'like', '%' . $directSearch . '%')
                                    ->orWhere('products.product_code', 'like', '%' . $directSearch . '%')
                                    ->orWhereHas('variationProduct.variationType', function ($vq) use ($directSearch) {
                                        $vq->where('name', 'like', '%' . $directSearch . '%');
                                    });
                            });
                        });
                });
            }

            $rawStockStatus = strtolower(trim((string) $request->get('stock_status', '')));
            $inStockOnly = filter_var($request->get('in_stock_only'), FILTER_VALIDATE_BOOLEAN);
            if ($rawStockStatus === '' && $inStockOnly) {
                $rawStockStatus = 'in_stock';
            }
            if (! in_array($rawStockStatus, ['all', 'in_stock', 'out_of_stock'], true)) {
                $rawStockStatus = 'all';
            }

            if ($isPurchaseCatalog && ! $warehouse && in_array($rawStockStatus, ['in_stock', 'out_of_stock'], true)) {
                return $this->sendError('Please select a warehouse to filter by warehouse stock.', 422);
            }

            if ($warehouse && $rawStockStatus === 'in_stock') {
                $warehouseId = $warehouse->id;
                $products->whereHas('products', function ($q) use ($warehouseId, $applyActiveChildScope) {
                    $applyActiveChildScope($q);
                    $q->whereHas('stock', function ($sq) use ($warehouseId) {
                        $sq->where('manage_stocks.warehouse_id', $warehouseId)
                            ->where('manage_stocks.quantity', '>', 0);
                    });
                });
            } elseif ($warehouse && $rawStockStatus === 'out_of_stock') {
                $warehouseId = $warehouse->id;
                $products->whereHas('products', function ($q) use ($applyActiveChildScope) {
                    $applyActiveChildScope($q);
                })->whereDoesntHave('products', function ($q) use ($warehouseId, $applyActiveChildScope) {
                    $applyActiveChildScope($q);
                    $q->whereHas('stock', function ($sq) use ($warehouseId) {
                        $sq->where('manage_stocks.warehouse_id', $warehouseId)
                            ->where('manage_stocks.quantity', '>', 0);
                    });
                });
            } elseif (! $isPurchaseCatalog && ! $warehouse && $inStockOnly) {
                $products->whereHas('products', function ($q) use ($applyActiveChildScope) {
                    $applyActiveChildScope($q);
                    $q->whereHas('stocks', function ($sq) {
                        $sq->where('manage_stocks.quantity', '>', 0);
                    });
                });
            } elseif ($filterActiveChildren) {
                $products->whereHas('products', function ($q) use ($applyActiveChildScope) {
                    $applyActiveChildScope($q);
                });
            }

            $this->applyMasterLifecycleFilter($products, $request, 'main_products', 'is_active');

            $withRelations = [
                'media',
                'products.media',
                'products.productCategory',
                'products.brand',
                'products.stocks.warehouse',
                'products.variationProduct.variation',
                'products.variationProduct.variationType',
                'variations.variation_types',
                'variationTypes',
            ];

            if ($filterActiveChildren) {
                $withRelations['products'] = static function ($query) use ($applyActiveChildScope): void {
                    $applyActiveChildScope($query);
                };
            }

            if ($warehouse) {
                $warehouseId = $warehouse->id;
                $withRelations['products.stock'] = static function (HasOne $query) use ($warehouseId): void {
                    $query->where('manage_stocks.warehouse_id', $warehouseId);
                };
            } elseif (! $isPurchaseCatalog) {
                $withRelations[] = 'products.stock';
            }

            $products->with($withRelations);

            if ($requestedSort === 'name') {
                $products->orderBy('main_products.name', 'asc')->orderBy('main_products.id', 'desc');
            } elseif ($requestedSort === '-name') {
                $products->orderBy('main_products.name', 'desc')->orderBy('main_products.id', 'desc');
            } elseif ($requestedSort === 'id') {
                $products->orderBy('main_products.id', 'asc');
            } elseif (($requestedSort === 'cost_asc' || $requestedSort === 'cost_desc') && Product::canViewProductCost()) {
                $dir = $requestedSort === 'cost_asc' ? 'asc' : 'desc';
                $products->scopeQuery(static function ($query) use ($dir) {
                    return $query->orderByRaw(
                        '(SELECT COALESCE(MIN(p_sort.product_cost), 0) FROM products AS p_sort WHERE p_sort.main_product_id = main_products.id) ' . $dir
                    )->orderBy('main_products.id', 'desc');
                });
            } else {
                $products->orderBy('main_products.id', 'desc');
            }

            $paginator = $products->paginate($perPage);
        } finally {
            $this->mainProductRepository->resetScope();
        }

        if ($warehouse) {
            $paginator->getCollection()->each(function (MainProduct $mainProduct) use ($warehouse) {
                $mainProduct->catalogWarehouseId = $warehouse->id;
                $mainProduct->products->each(function (Product $childProduct) {
                    $childProduct->useWarehouseScopedInStock = true;
                });
            });
        }

        MainProductResource::usingWithCollection();

        return new MainProductCollection($paginator);
    }

    public function show($id, Request $request): MainProductResource|JsonResponse
    {
        $warehouse = $this->resolveAuthorizedWarehouse($request);
        if ($warehouse instanceof JsonResponse) {
            return $warehouse;
        }

        /** @var MainProduct $mainProduct */
        $mainProduct = $this->mainProductRepository->find($id);

        $hasActiveFlag = Schema::hasColumn('products', 'is_active');
        $filterActiveChildren = $hasActiveFlag
            && ($request->boolean('purchase_catalog') || $request->boolean('active_children_only'))
            && ! filter_var($request->get('include_archived'), FILTER_VALIDATE_BOOLEAN);

        $relations = [
            'media',
            'products.media',
            'products.productCategory',
            'products.brand',
            'products.stocks.warehouse',
            'products.variationProduct.variation',
            'products.variationProduct.variationType',
            'variations.variation_types',
            'variationTypes',
        ];

        if ($filterActiveChildren) {
            $relations['products'] = static function ($query): void {
                $query->where(function ($aq) {
                    $aq->where('products.is_active', true)->orWhereNull('products.is_active');
                });
            };
        }

        if ($warehouse) {
            $warehouseId = $warehouse->id;
            $relations['products.stock'] = static function (HasOne $query) use ($warehouseId): void {
                $query->where('manage_stocks.warehouse_id', $warehouseId);
            };
            $mainProduct->unsetRelation('products');
            $mainProduct->load($relations);
            $mainProduct->catalogWarehouseId = $warehouse->id;
            $mainProduct->products->each(function (Product $childProduct) {
                $childProduct->useWarehouseScopedInStock = true;
            });
        } else {
            if ($filterActiveChildren) {
                $mainProduct->unsetRelation('products');
                $mainProduct->load($relations);
            } else {
                $mainProduct->loadMissing($relations);
            }
        }

        return new MainProductResource($mainProduct);
    }

    public function store(CreateMainProductRequest $request)
    {
        $input = $request->only([
            'name',
            'code',
            'product_code',
            'product_type',
            'product_category_id',
            'brand_id',
            'product_cost',
            'product_price',
            'showroom_price',
            'wholesale_price',
            'product_unit',
            'sale_unit',
            'purchase_unit',
            'pack_size',
            'pack_size_unit',
            'stock_alert',
            'quantity_limit',
            'order_tax',
            'tax_type',
            'notes',
            'barcode_symbol',
            'expiry_date',
            'variation_data',
            'purchase_quantity',
            'purchase_warehouse_id',
            'purchase_supplier_id',
            'purchase_status',
            'purchase_date',
        ]);
        $tenantId = getActiveStore()?->tenant_id ?? auth()->user()?->tenant_id;
        if ($tenantId) {
            $input['tenant_id'] = $tenantId;
        }
        $input = app(\App\Services\Unit\HishnaPiecesUnitService::class)
            ->enforcePiecesOnProductInput($input, $tenantId);

        $uploadedMedias = [];

        try {
            DB::beginTransaction();

            if (auth()->user()) {
                app(\App\Services\Subscription\SubscriptionQuotaService::class)->assertCanCreate(
                    auth()->user(),
                    \App\Services\Subscription\SubscriptionQuotaService::RESOURCE_PRODUCTS
                );
            }

            $productRepo = app(ProductRepository::class);
            $mainProduct = MainProduct::create([
                'name' => $input['name'],
                'code' => $input['product_code'],
                'product_unit' => $input['product_unit'],
                'product_type' => $input['product_type'],
            ]);

            if ($request->hasFile('images')) {
                $imageService = app(\App\Services\Media\ImageProcessingService::class);
                foreach ((array) $request->file('images') as $image) {
                    if ($image) {
                        $uploadedMedias[] = $imageService->attachToMediaCollection(
                            $mainProduct,
                            $image,
                            MainProduct::PATH,
                            config('app.media_disc')
                        );
                    }
                }
            }

            $input['main_product_id'] = $mainProduct->id;
            $product = null;
            if ($input['product_type'] == 2) {
                $commonProductInput = Arr::except($input, [
                    'variation_data',
                    'product_cost',
                    'product_price',
                    'showroom_price',
                    'wholesale_price',
                ]);

                $variationData = $input['variation_data'];
                foreach ($variationData as $variation) {
                    $safeVariation = Arr::only((array) $variation, [
                        'variation_id',
                        'variation_type_id',
                        'name',
                        'code',
                        'product_code',
                        'product_cost',
                        'product_price',
                        'showroom_price',
                        'wholesale_price',
                        'pack_size',
                        'pack_size_unit',
                        'stock_alert',
                        'quantity_limit',
                        'order_tax',
                        'tax_type',
                        'notes',
                        'barcode_symbol',
                        'expiry_date',
                        'purchase_quantity',
                        'purchase_warehouse_id',
                        'purchase_supplier_id',
                        'purchase_status',
                        'purchase_date',
                    ]);
                    $variation = array_merge($commonProductInput, $safeVariation);
                    if (isset($commonProductInput['tenant_id'])) {
                        $variation['tenant_id'] = $commonProductInput['tenant_id'];
                    }
                    $product = $productRepo->storeProduct($variation);

                    VariationProduct::create([
                        'product_id' => $product->id,
                        'variation_id' => $variation['variation_id'],
                        'variation_type_id' => $variation['variation_type_id'],
                        'main_product_id' => $mainProduct->id,
                    ]);
                }
            } else {
                $product = $productRepo->storeProduct($input);
            }
            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            foreach ($uploadedMedias as $media) {
                try {
                    $media->delete();
                } catch (\Throwable) {
                }
            }
            throw new UnprocessableEntityHttpException($e->getMessage(), $e);
        }

        return new MainProductResource($product ?? $mainProduct->fresh(['media', 'products']));
    }

    public function update(UpdateMainProductRequest $request, $id): MainProductResource|JsonResponse
    {
        $mainProduct = MainProduct::whereKey($id)->firstOrFail();

        if ($request->filled('store_id')) {
            $requestedStoreId = (int) $request->input('store_id');
            $store = \App\Models\Store::whereKey($requestedStoreId)->first();
            $actor = auth()->user();
            if (
                ! $store
                || (! $actor?->hasRole(\App\Models\Role::SUPER_ADMIN)
                    && (! \App\Services\DynamicForm\DynamicFormValidationService::userCanAccessStore($actor, $requestedStoreId)
                        || ($mainProduct->tenant_id && (string) $store->tenant_id !== (string) $mainProduct->tenant_id)))
            ) {
                return $this->sendError('Unauthorized access to this store.', 403);
            }
        }

        $input = $request->only([
            'name',
            'code',
            'product_code',
            'product_category_id',
            'brand_id',
            'product_cost',
            'product_price',
            'showroom_price',
            'wholesale_price',
            'product_unit',
            'sale_unit',
            'purchase_unit',
            'pack_size',
            'pack_size_unit',
            'stock_alert',
            'quantity_limit',
            'order_tax',
            'tax_type',
            'notes',
            'barcode_symbol',
            'expiry_date',
        ]);
        $input = app(\App\Services\Unit\HishnaPiecesUnitService::class)
            ->enforcePiecesOnProductInput($input, $mainProduct?->tenant_id ?? auth()->user()?->tenant_id);

        if ($mainProduct->product_type == MainProduct::SINGLE_PRODUCT && Product::where('code', $input['product_code'])->whereNot('main_product_id', $mainProduct->id)->exists()) {
            throw new UnprocessableEntityHttpException(__('validation.unique', ['attribute' => __('messages.pdf.product_code')]));
        }

        $uploadedMediasByIndex = [];
        $lastUpdatedProduct = null;

        try {
            DB::beginTransaction();

            $mainProduct->update([
                'name' => $input['name'],
                'code' => $input['product_code'],
                'product_unit' => $input['product_unit'],
            ]);

            // 1. Process and store newly uploaded images BEFORE deleting or reordering any existing images
            if ($request->hasFile('images')) {
                $imageService = app(\App\Services\Media\ImageProcessingService::class);
                foreach ((array) $request->file('images') as $index => $image) {
                    if ($image) {
                        $uploadedMediasByIndex[$index] = $imageService->attachToMediaCollection(
                            $mainProduct,
                            $image,
                            MainProduct::PATH,
                            config('app.media_disc')
                        );
                    }
                }
            }

            // 2. Update child products within the same transaction
            /** @var \App\Services\DynamicForm\DynamicFormConfigurationService $configService */
            $configService = app(\App\Services\DynamicForm\DynamicFormConfigurationService::class);
            $storeId = \App\Services\DynamicForm\DynamicFormValidationService::resolveStoreId(
                $request->filled('store_id') ? (int) $request->input('store_id') : null
            );

            $products = Product::with('variationType')->where('main_product_id', $mainProduct->id)->get();
            $productRepo = app(ProductRepository::class);

            foreach ($products as $product) {
                $productInput = Arr::except($input, ['images']);
                if ($mainProduct->product_type == MainProduct::VARIATION_PRODUCT) {
                    $productInput['code'] = $product->code ?? $input['product_code'];
                } else {
                    $productInput['code'] = $input['product_code'];
                }

                $productInput = $configService->preserveHiddenFields('product', $productInput, $product, $storeId);
                if ($mainProduct->product_type == MainProduct::VARIATION_PRODUCT) {
                    $productInput = Arr::except($productInput, [
                        'product_cost',
                        'product_price',
                        'showroom_price',
                        'wholesale_price',
                        'pack_size',
                        'pack_size_unit',
                    ]);
                }

                $lastUpdatedProduct = $productRepo->updateProduct($productInput, $product->id);
            }

            // 3. Apply explicit gallery order (primary image = first entry) and staged removals safely
            $removedIds = array_values(array_unique(array_filter(
                array_map('intval', (array) $request->input('removed_image_ids', [])),
                static fn (int $mid) => $mid > 0
            )));

            $currentMedias = \Spatie\MediaLibrary\MediaCollections\Models\Media::query()
                ->where('model_type', MainProduct::class)
                ->where('model_id', $mainProduct->id)
                ->where('collection_name', MainProduct::PATH)
                ->orderBy('order_column')
                ->orderBy('id')
                ->get();

            $validExistingIds = $currentMedias->pluck('id')->map(fn ($v) => (int) $v)->all();

            $rawOrder = (array) $request->input('image_order', []);
            if (! empty($rawOrder)) {
                $orderedIds = [];
                foreach ($rawOrder as $token) {
                    $token = trim((string) $token);
                    if (str_starts_with($token, 'new:')) {
                        $idx = substr($token, 4);
                        if (is_numeric($idx) && isset($uploadedMediasByIndex[(int) $idx])) {
                            $orderedIds[] = (int) $uploadedMediasByIndex[(int) $idx]->id;
                        }
                    } elseif (str_starts_with($token, 'existing:')) {
                        $eid = (int) substr($token, 9);
                        if ($eid > 0 && in_array($eid, $validExistingIds, true) && ! in_array($eid, $removedIds, true)) {
                            $orderedIds[] = $eid;
                        }
                    }
                }
                foreach ($validExistingIds as $eid) {
                    if (! in_array($eid, $removedIds, true) && ! in_array($eid, $orderedIds, true)) {
                        $orderedIds[] = $eid;
                    }
                }
                foreach ($uploadedMediasByIndex as $media) {
                    if (! in_array((int) $media->id, $orderedIds, true)) {
                        $orderedIds[] = (int) $media->id;
                    }
                }
                if (! empty($orderedIds)) {
                    \Spatie\MediaLibrary\MediaCollections\Models\Media::setNewOrder($orderedIds);
                }
            }

            DB::commit();

            // 4. Delete staged removed media only after transaction & new uploads committed
            if (! empty($removedIds)) {
                $mainProduct->unsetRelation('media');
                $mainProduct->getMedia(MainProduct::PATH)
                    ->whereIn('id', $removedIds)
                    ->each(static fn (\Spatie\MediaLibrary\MediaCollections\Models\Media $old) => $old->delete());
            }
        } catch (\Throwable $e) {
            DB::rollBack();
            foreach ($uploadedMediasByIndex as $media) {
                try {
                    $media->delete();
                } catch (\Throwable) {
                }
            }
            if ($e instanceof UnprocessableEntityHttpException) {
                throw $e;
            }
            throw new UnprocessableEntityHttpException($e->getMessage(), $e);
        }

        return new MainProductResource($lastUpdatedProduct ?? $mainProduct->fresh(['media', 'products']));
    }

    public function destroy($id): JsonResponse
    {
        $this->authorizeModuleAction('products', 'delete');

        $result = app(\App\Services\Lifecycle\LifecycleOrchestratorService::class)
            ->execute(
                'main_product',
                $id,
                \App\Services\Lifecycle\LifecycleAction::HARD_DELETE,
                auth()->user()
            );

        if (! $result->success && $result->statusCode === 422) {
            $payload = $result->toArray();
            $payload['data']['detailed_message'] = $result->message;
            $payload['message'] = __('messages.error.product_cant_deleted');

            return response()->json($payload, 422);
        }

        return $result->toJsonResponse();
    }
}
