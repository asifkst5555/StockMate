<?php

namespace App\Http\Controllers\API;

use App\Exports\ProductExcelExport;
use App\Http\Controllers\AppBaseController;
use App\Http\Requests\BulkAddVariationsRequest;
use App\Http\Requests\ConvertSingleToVariableRequest;
use App\Http\Requests\CreateProductRequest;
use App\Http\Requests\UpdateProductRequest;
use App\Http\Resources\MainProductResource;
use App\Http\Resources\ProductCollection;
use App\Http\Resources\ProductResource;
use App\Services\Product\VariableProductService;
use App\Imports\ProductImport;
use App\Jobs\ProcessProductImportJob;
use App\Models\MainProduct;
use App\Models\Product;
use App\Models\ProductImport as ProductImportModel;
use App\Models\PurchaseItem;
use App\Models\SaleItem;
use App\Models\Variation;
use App\Models\VariationProduct;
use App\Models\VariationType;
use App\Models\Warehouse;
use App\Repositories\ProductRepository;
use App\Services\BarcodeService;
use App\Services\ProductImportQueueService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

class ProductAPIController extends AppBaseController
{
    /** @var ProductRepository */
    private $productRepository;

    public function __construct(ProductRepository $productRepository)
    {
        $this->productRepository = $productRepository;
    }

    public function index(Request $request): ProductCollection|JsonResponse
    {
        $isPurchaseCatalog = $request->boolean('purchase_catalog');
        $includeUnstocked = $isPurchaseCatalog || $request->boolean('include_unstocked');
        $perPage = getPageSize($request, $isPurchaseCatalog ? 24 : 10);
        $products = $this->productRepository;

        $this->applyMasterLifecycleFilter($products, $request, 'products', 'is_active');

        if ($request->get('product_unit')) {
            $products->where('product_unit', $request->get('product_unit'));
        }

        if ($request->filled('category_id') && (int) $request->get('category_id') > 0) {
            $products->where('products.product_category_id', (int) $request->get('category_id'));
        }

        if ($request->filled('brand_id') && (int) $request->get('brand_id') > 0) {
            $products->where('products.brand_id', (int) $request->get('brand_id'));
        }

        $hasWarehouseFilter = $request->get('warehouse_id') && $request->get('warehouse_id') != 'null';
        $rawStockStatus = strtolower(trim((string) $request->get('stock_status', '')));
        $inStockOnly = filter_var($request->get('in_stock_only'), FILTER_VALIDATE_BOOLEAN);
        if ($rawStockStatus === '' && $inStockOnly) {
            $rawStockStatus = 'in_stock';
        }
        if (! in_array($rawStockStatus, ['all', 'in_stock', 'out_of_stock'], true)) {
            $rawStockStatus = 'all';
        }

        if ($includeUnstocked && ! $hasWarehouseFilter && in_array($rawStockStatus, ['in_stock', 'out_of_stock'], true)) {
            return $this->sendError('Please select a warehouse to filter by warehouse stock.', 422);
        }

        if ($hasWarehouseFilter) {
            $rawWarehouseId = $request->get('warehouse_id');
            if ($includeUnstocked) {
                if (! is_scalar($rawWarehouseId) || ! ctype_digit((string) $rawWarehouseId) || (int) $rawWarehouseId <= 0) {
                    return $this->sendError('Invalid warehouse selected.', 403);
                }
                $warehouse = Warehouse::whereKey((int) $rawWarehouseId)->first();
                if (! $warehouse) {
                    return $this->sendError('Unauthorized or invalid warehouse.', 403);
                }
            }

            $warehouseId = (int) $rawWarehouseId;
            if (! $includeUnstocked) {
                $products->whereHas('stock', function ($q) use ($warehouseId, $inStockOnly) {
                    $q->where('manage_stocks.warehouse_id', $warehouseId);
                    if ($inStockOnly) {
                        $q->where('manage_stocks.quantity', '>', 0);
                    }
                });
            } elseif ($rawStockStatus === 'in_stock') {
                $products->whereHas('stock', function ($q) use ($warehouseId) {
                    $q->where('manage_stocks.warehouse_id', $warehouseId)
                        ->where('manage_stocks.quantity', '>', 0);
                });
            } elseif ($rawStockStatus === 'out_of_stock') {
                $products->whereDoesntHave('stock', function ($q) use ($warehouseId) {
                    $q->where('manage_stocks.warehouse_id', $warehouseId)
                        ->where('manage_stocks.quantity', '>', 0);
                });
            }

            $products->with([
                'stock' => function (HasOne $query) use ($warehouseId) {
                    $query->where('manage_stocks.warehouse_id', $warehouseId);
                },
            ]);
        } elseif (! $includeUnstocked && $inStockOnly) {
            $products->whereHas('stocks', function ($q) {
                $q->where('manage_stocks.quantity', '>', 0);
            });
        }

        $directSearch = $request->input('search');
        if ($directSearch !== null && trim((string) $directSearch) !== '') {
            $search = trim((string) $directSearch);
            $products->where(function ($outer) use ($search) {
                $outer->where('products.name', 'like', '%' . $search . '%')
                    ->orWhere('products.code', 'like', '%' . $search . '%')
                    ->orWhere('products.product_code', 'like', '%' . $search . '%')
                    ->orWhereHas('mainProduct', function ($query) use ($search) {
                        $query->where('name', 'like', '%' . $search . '%');
                    })
                    ->orWhereHas('variationProduct.variationType', function ($query) use ($search) {
                        $query->where('name', 'like', '%' . $search . '%');
                    });
            });
        }

        $withRelations = [
            'media',
            'mainProduct.media',
            'productCategory',
            'brand',
            'stocks.warehouse',
            'variationProduct.variation',
            'variationProduct.variationType',
        ];
        if (! $hasWarehouseFilter) {
            $withRelations[] = 'stock';
        }

        $products->with($withRelations);

        $usePosSort = $request->boolean('pos_sort') && ! $request->filled('sort');
        $activeStore = $usePosSort ? getActiveStore() : null;

        $products->resetScope();
        if ($usePosSort && $activeStore) {
            $rawCatFilter = $request->input('filter.product_category_id');
            $singleCategoryId = (is_scalar($rawCatFilter) && ctype_digit((string) $rawCatFilter) && (int) $rawCatFilter > 0)
                ? (int) $rawCatFilter
                : null;
            $displayOrderService = app(\App\Services\PosDisplayOrderService::class);
            $products->scopeQuery(function ($query) use ($displayOrderService, $activeStore, $singleCategoryId) {
                $displayOrderService->applyProductPosOrdering($query, $activeStore, $singleCategoryId);

                return $query;
            });
        } elseif (! $request->filled('sort')) {
            // Deterministic tie-breaker ensures sequential pagination never repeats or skips rows
            $products->orderBy('products.id', 'desc');
        }

        try {
            $products = $products->paginate($perPage);
        } finally {
            $this->productRepository->resetScope();
        }
        if ($hasWarehouseFilter) {
            $products->getCollection()->each(function (Product $product) {
                $product->useWarehouseScopedInStock = true;
            });
        }
        ProductResource::usingWithCollection();

        return new ProductCollection($products);
    }

    /**
     * @return ProductResource|JsonResponse
     */
    public function store(CreateProductRequest $request)
    {
        if (auth()->user()) {
            app(\App\Services\Subscription\SubscriptionQuotaService::class)->assertCanCreate(
                auth()->user(),
                \App\Services\Subscription\SubscriptionQuotaService::RESOURCE_PRODUCTS
            );
        }

        $input = $request->only([
            'name',
            'code',
            'product_code',
            'product_category_id',
            'main_product_id',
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
            'variation_id',
            'variation_type',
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

        if (! empty($input['main_product_id'])) {
            $mainProduct = MainProduct::find($input['main_product_id']);
            if (! $mainProduct) {
                return $this->sendError('Main product not found.', 404);
            }
            if ($mainProduct->product_type == MainProduct::SINGLE_PRODUCT) {
                return $this->sendError('You can add variations for single type product');
            }
        }

        if (($input['barcode_symbol'] ?? null) == Product::EAN8 && strlen((string) ($input['code'] ?? '')) != 7) {
            return $this->sendError('Please enter 7 digit code');
        }

        if (($input['barcode_symbol'] ?? null) == Product::UPC && strlen((string) ($input['code'] ?? '')) != 11) {
            return $this->sendError(' Please enter 11 digit code');
        }

        $product = $this->productRepository->storeProduct($input);

        VariationProduct::create([
            'product_id' => $product->id,
            'variation_id' => $input['variation_id'] ?? null,
            'variation_type_id' => $input['variation_type'] ?? null,
            'main_product_id' => $input['main_product_id'] ?? null,
        ]);

        return new ProductResource($product);
    }

    public function show($id): ProductResource
    {
        $product = $this->productRepository->find($id);

        return new ProductResource($product);
    }

    public function update(UpdateProductRequest $request, $id): ProductResource|JsonResponse
    {
        $existingProduct = Product::findOrFail($id);

        $storeId = null;
        if ($request->filled('store_id')) {
            $requestedStoreId = (int) $request->input('store_id');
            $store = \App\Models\Store::whereKey($requestedStoreId)->first();
            $actor = auth()->user();
            if (
                ! $store
                || (! $actor?->hasRole(\App\Models\Role::SUPER_ADMIN)
                    && (! \App\Services\DynamicForm\DynamicFormValidationService::userCanAccessStore($actor, $requestedStoreId)
                        || ($existingProduct->tenant_id && (string) $store->tenant_id !== (string) $existingProduct->tenant_id)))
            ) {
                return $this->sendError('Unauthorized access to this store.', 403);
            }
            $storeId = $requestedStoreId;
        }

        $input = $request->only([
            'name',
            'code',
            'product_code',
            'product_category_id',
            'main_product_id',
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
            ->enforcePiecesOnProductInput($input, $existingProduct->tenant_id ?? auth()->user()?->tenant_id);

        // Preserve hidden field values when editing existing product
        /** @var \App\Services\DynamicForm\DynamicFormConfigurationService $configService */
        $configService = app(\App\Services\DynamicForm\DynamicFormConfigurationService::class);
        $input = $configService->preserveHiddenFields(
            'product',
            $input,
            $existingProduct,
            $storeId
        );

        $product = $this->productRepository->updateProduct($input, $id);

        if ($product->mainProduct && $product->mainProduct->product_type == MainProduct::SINGLE_PRODUCT) {
            $product->mainProduct->code = $product->code;
            $product->mainProduct->save();
        }

        return new ProductResource($product);
    }

    /**
     * Quick-update pricing tiers for a single product or specific variation SKU.
     */
    public function quickUpdatePrices(Request $request, $id): ProductResource|JsonResponse
    {
        $product = Product::findOrFail($id);
        $user = auth()->user();

        $canEditCost = $user && (
            $user->hasRole([\App\Models\Role::SUPER_ADMIN, \App\Models\Role::ADMIN]) ||
            $user->can('manage_products') ||
            $user->can('manage_purchase') ||
            $user->can('manage_reports')
        );

        if (! $canEditCost && $request->has('product_cost')) {
            return response()->json([
                'success' => false,
                'message' => 'You do not have permission to view or modify product cost.',
            ], 403);
        }

        $validated = $request->validate([
            'product_cost' => 'sometimes|required|numeric|min:0',
            'product_price' => 'sometimes|required|numeric|min:0',
            'showroom_price' => 'sometimes|nullable|numeric|min:0',
            'wholesale_price' => 'sometimes|nullable|numeric|min:0',
            'store_id' => 'sometimes|nullable|integer',
        ]);

        $priceInput = [];
        foreach (['product_price', 'showroom_price', 'wholesale_price'] as $field) {
            if (array_key_exists($field, $validated)) {
                $priceInput[$field] = $validated[$field] === null || $validated[$field] === ''
                    ? null
                    : (float) $validated[$field];
            }
        }

        if ($canEditCost && array_key_exists('product_cost', $validated)) {
            $priceInput['product_cost'] = (float) $validated['product_cost'];
        }

        /** @var \App\Services\DynamicForm\DynamicFormConfigurationService $configService */
        $configService = app(\App\Services\DynamicForm\DynamicFormConfigurationService::class);
        $priceInput = $configService->preserveHiddenFields(
            'product',
            $priceInput,
            $product,
            $request->filled('store_id') ? (int) $request->input('store_id') : null
        );

        \Illuminate\Support\Facades\DB::transaction(function () use ($product, $priceInput) {
            if (! empty($priceInput)) {
                $product->update($priceInput);
            }
        });

        return new ProductResource($product->fresh());
    }

    /**
     * Add a new variation to an existing variable MainProduct.
     */
    public function addVariation(Request $request, $mainProductId): ProductResource|JsonResponse
    {
        $user = auth()->user();
        if ($user) {
            app(\App\Services\Subscription\SubscriptionQuotaService::class)->assertCanCreate(
                $user,
                \App\Services\Subscription\SubscriptionQuotaService::RESOURCE_PRODUCTS
            );
        }

        $mainProduct = MainProduct::whereKey($mainProductId)->firstOrFail();
        if ((int) $mainProduct->product_type !== MainProduct::VARIATION_PRODUCT) {
            return $this->sendError('Variations can only be added to variable products.', 422);
        }

        $tenantId = $user?->tenant_id;
        $canEditCost = Product::canViewProductCost($user);

        $codeRule = Rule::unique('products', 'code');
        $productCodeRule = Rule::unique('products', 'product_code');
        if ($tenantId) {
            $codeRule->where(fn ($q) => $q->where('tenant_id', $tenantId));
            $productCodeRule->where(fn ($q) => $q->where('tenant_id', $tenantId));
        } else {
            $codeRule->whereNull('tenant_id');
            $productCodeRule->whereNull('tenant_id');
        }

        $validated = $request->validate([
            'variation_name' => 'required_without:variation_type_id|nullable|string|max:191',
            'variation_type_id' => 'nullable|integer',
            'variation_id' => 'nullable|integer',
            'code' => ['required', 'string', 'max:191', $codeRule],
            'product_code' => ['nullable', 'string', 'max:191', $productCodeRule],
            'product_cost' => 'nullable|numeric|min:0',
            'product_price' => 'required|numeric|min:0',
            'showroom_price' => 'nullable|numeric|min:0',
            'wholesale_price' => 'nullable|numeric|min:0',
            'pack_size' => 'nullable|numeric|gt:0',
            'pack_size_unit' => 'nullable|string|max:32|required_with:pack_size',
            'is_active' => 'nullable|boolean',
            'image' => 'nullable|file|image|mimes:jpg,jpeg,png,webp,gif,bmp|mimetypes:image/jpeg,image/png,image/webp,image/gif,image/bmp,image/x-ms-bmp|max:5120',
        ]);

        if (! $canEditCost && $request->has('product_cost')) {
            return $this->sendError('You do not have permission to set product cost.', 403);
        }

        $sibling = Product::with('variationProduct')
            ->where('main_product_id', $mainProduct->id)
            ->first();

        $preferredVariationId = $validated['variation_id']
            ?? $sibling?->variationProduct?->variation_id
            ?? null;

        [$variationId, $variationTypeId] = $this->resolveVariationIds(
            (string) ($validated['variation_name'] ?? ''),
            isset($validated['variation_type_id']) ? (int) $validated['variation_type_id'] : null,
            $preferredVariationId ? (int) $preferredVariationId : null,
            $tenantId
        );

        $uploadedMedia = null;
        try {
            $product = DB::transaction(function () use (
                $validated,
                $mainProduct,
                $sibling,
                $tenantId,
                $canEditCost,
                $variationId,
                $variationTypeId,
                $request,
                &$uploadedMedia
            ) {
                $barcode = trim((string) ($validated['product_code'] ?? ''));
                if ($barcode === '') {
                    $barcode = trim((string) $validated['code']);
                }

                $isActive = array_key_exists('is_active', $validated)
                    ? filter_var($validated['is_active'], FILTER_VALIDATE_BOOLEAN)
                    : true;

                $productData = [
                    'tenant_id' => $tenantId,
                    'main_product_id' => $mainProduct->id,
                    'name' => $mainProduct->name,
                    'code' => trim((string) $validated['code']),
                    'product_code' => $barcode,
                    'product_category_id' => $sibling?->product_category_id,
                    'brand_id' => $sibling?->brand_id,
                    'product_unit' => $sibling?->product_unit ?? $mainProduct->product_unit,
                    'sale_unit' => $sibling?->sale_unit,
                    'purchase_unit' => $sibling?->purchase_unit,
                    'barcode_symbol' => $sibling?->barcode_symbol ?? Product::CODE128,
                    'product_cost' => $canEditCost && isset($validated['product_cost'])
                        ? (float) $validated['product_cost']
                        : 0,
                    'product_price' => (float) $validated['product_price'],
                    'showroom_price' => isset($validated['showroom_price']) && $validated['showroom_price'] !== ''
                        ? (float) $validated['showroom_price']
                        : null,
                    'wholesale_price' => isset($validated['wholesale_price']) && $validated['wholesale_price'] !== ''
                        ? (float) $validated['wholesale_price']
                        : null,
                    'pack_size' => isset($validated['pack_size']) && $validated['pack_size'] !== ''
                        ? (float) $validated['pack_size']
                        : null,
                    'pack_size_unit' => isset($validated['pack_size']) && $validated['pack_size'] !== ''
                        ? trim((string) ($validated['pack_size_unit'] ?? 'g'))
                        : null,
                    'is_active' => $isActive,
                    'archived_at' => $isActive ? null : now(),
                ];

                $product = $this->productRepository->storeProduct($productData);

                VariationProduct::create([
                    'product_id' => $product->id,
                    'variation_id' => $variationId,
                    'variation_type_id' => $variationTypeId,
                    'main_product_id' => $mainProduct->id,
                ]);

                if ($request->hasFile('image')) {
                    $uploadedMedia = app(\App\Services\Media\ImageProcessingService::class)->attachToMediaCollection(
                        $product,
                        $request->file('image'),
                        Product::PATH,
                        config('app.media_disc')
                    );
                }

                return $product->fresh(['variationProduct.variation', 'variationProduct.variationType', 'media', 'mainProduct.media']);
            });
        } catch (\Throwable $e) {
            if ($uploadedMedia) {
                try {
                    $uploadedMedia->delete();
                } catch (\Throwable) {
                }
            }
            throw $e;
        }

        return new ProductResource($product);
    }

    /**
     * Preview Single -> Variable conversion impact (identity, stock, and transaction counts).
     */
    public function conversionPreview($mainProductId, VariableProductService $service): JsonResponse
    {
        $mainProduct = MainProduct::whereKey($mainProductId)->firstOrFail();

        return $this->sendResponse(
            $service->getConversionPreview($mainProduct, auth()->user()),
            'Conversion preview retrieved successfully.'
        );
    }

    /**
     * Convert a Single Product into a Variable Product inside a locked transaction.
     */
    public function convertToVariable(
        ConvertSingleToVariableRequest $request,
        $mainProductId,
        VariableProductService $service
    ): MainProductResource {
        $mainProduct = MainProduct::whereKey($mainProductId)->firstOrFail();
        $updated = $service->convertSingleToVariable($mainProduct, $request->validated(), auth()->user());

        return new MainProductResource($updated);
    }

    /**
     * Bulk add multiple variations to an existing Variable Product.
     */
    public function bulkAddVariations(
        BulkAddVariationsRequest $request,
        $mainProductId,
        VariableProductService $service
    ): JsonResponse {
        $mainProduct = MainProduct::whereKey($mainProductId)->firstOrFail();
        $created = $service->bulkAddVariations(
            $mainProduct,
            $request->validated()['variations'] ?? [],
            auth()->user()
        );

        return $this->sendResponse([
            'created_count' => $created->count(),
            'variations' => ProductResource::collection($created),
        ], 'Variations added successfully.');
    }

    /**
     * Independently update an existing variation without deleting or recreating it.
     */
    public function updateVariation(Request $request, $id): ProductResource|JsonResponse
    {
        $user = auth()->user();
        $product = Product::with('variationProduct', 'mainProduct')->whereKey($id)->firstOrFail();
        $tenantId = $product->tenant_id ?? $user?->tenant_id;
        $canEditCost = Product::canViewProductCost($user);

        if (! $canEditCost && $request->has('product_cost')) {
            return $this->sendError('You do not have permission to view or modify product cost.', 403);
        }

        $codeRule = Rule::unique('products', 'code')->ignore($product->id);
        $productCodeRule = Rule::unique('products', 'product_code')->ignore($product->id);
        if ($tenantId) {
            $codeRule->where(fn ($q) => $q->where('tenant_id', $tenantId));
            $productCodeRule->where(fn ($q) => $q->where('tenant_id', $tenantId));
        } else {
            $codeRule->whereNull('tenant_id');
            $productCodeRule->whereNull('tenant_id');
        }

        $validated = $request->validate([
            'variation_name' => 'sometimes|required|string|max:191',
            'code' => ['sometimes', 'required', 'string', 'max:191', $codeRule],
            'product_code' => ['sometimes', 'nullable', 'string', 'max:191', $productCodeRule],
            'product_cost' => 'sometimes|nullable|numeric|min:0',
            'product_price' => 'sometimes|required|numeric|min:0',
            'showroom_price' => 'sometimes|nullable|numeric|min:0',
            'wholesale_price' => 'sometimes|nullable|numeric|min:0',
            'pack_size' => 'sometimes|nullable|numeric|gt:0',
            'pack_size_unit' => 'sometimes|nullable|string|max:32|required_with:pack_size',
            'is_active' => 'sometimes|boolean',
            'image' => 'nullable|file|image|mimes:jpg,jpeg,png,webp,gif,bmp|mimetypes:image/jpeg,image/png,image/webp,image/gif,image/bmp,image/x-ms-bmp|max:5120',
            'remove_image' => 'sometimes|boolean',
        ]);

        $shouldRemoveImage = ! $request->hasFile('image')
            && filter_var($validated['remove_image'] ?? false, FILTER_VALIDATE_BOOLEAN);

        $updated = DB::transaction(function () use ($validated, $product, $canEditCost, $tenantId, $request) {
            $updates = [];
            if (array_key_exists('code', $validated)) {
                $updates['code'] = trim((string) $validated['code']);
            }
            if (array_key_exists('product_code', $validated)) {
                $barcode = trim((string) ($validated['product_code'] ?? ''));
                $updates['product_code'] = $barcode !== '' ? $barcode : ($updates['code'] ?? $product->code);
            }
            if ($canEditCost && array_key_exists('product_cost', $validated)) {
                $updates['product_cost'] = $validated['product_cost'] === null || $validated['product_cost'] === ''
                    ? 0
                    : (float) $validated['product_cost'];
            }
            foreach (['product_price', 'showroom_price', 'wholesale_price'] as $priceField) {
                if (array_key_exists($priceField, $validated)) {
                    $updates[$priceField] = $validated[$priceField] === null || $validated[$priceField] === ''
                        ? ($priceField === 'product_price' ? 0 : null)
                        : (float) $validated[$priceField];
                }
            }
            if (array_key_exists('pack_size', $validated)) {
                $hasPack = $validated['pack_size'] !== null && $validated['pack_size'] !== '';
                $updates['pack_size'] = $hasPack ? (float) $validated['pack_size'] : null;
                $updates['pack_size_unit'] = $hasPack
                    ? trim((string) ($validated['pack_size_unit'] ?? $product->pack_size_unit ?? 'g'))
                    : null;
            } elseif (array_key_exists('pack_size_unit', $validated) && $product->pack_size !== null) {
                $updates['pack_size_unit'] = trim((string) ($validated['pack_size_unit'] ?? '')) ?: null;
            }
            if (array_key_exists('is_active', $validated)) {
                $isActive = filter_var($validated['is_active'], FILTER_VALIDATE_BOOLEAN);
                $updates['is_active'] = $isActive;
                $updates['archived_at'] = $isActive ? null : ($product->archived_at ?? now());
            }

            if (! empty($updates)) {
                $product->update($updates);
            }

            if (array_key_exists('variation_name', $validated)) {
                $preferredVariationId = $product->variationProduct?->variation_id;
                [$variationId, $variationTypeId] = $this->resolveVariationIds(
                    (string) $validated['variation_name'],
                    null,
                    $preferredVariationId ? (int) $preferredVariationId : null,
                    $tenantId
                );

                if ($product->variationProduct) {
                    $product->variationProduct->update([
                        'variation_id' => $variationId,
                        'variation_type_id' => $variationTypeId,
                    ]);
                } else {
                    VariationProduct::create([
                        'product_id' => $product->id,
                        'variation_id' => $variationId,
                        'variation_type_id' => $variationTypeId,
                        'main_product_id' => $product->main_product_id,
                    ]);
                }
            }

            if ($request->hasFile('image')) {
                app(\App\Services\Media\ImageProcessingService::class)->attachToMediaCollection(
                    $product,
                    $request->file('image'),
                    Product::PATH,
                    config('app.media_disc'),
                    'square',
                    true
                );
            }

            return $product->fresh(['variationProduct.variation', 'variationProduct.variationType', 'media', 'mainProduct.media']);
        });

        if ($shouldRemoveImage) {
            $updated->clearMediaCollection(Product::PATH);
            $updated = $updated->fresh(['variationProduct.variation', 'variationProduct.variationType', 'media', 'mainProduct.media']);
        }

        return new ProductResource($updated);
    }

    /**
     * Archive or restore a variation cleanly without removing historical records.
     */
    public function toggleVariationArchive(Request $request, $id)
    {
        $product = Product::whereKey($id)->firstOrFail();
        $isActive = $request->has('is_active')
            ? filter_var($request->input('is_active'), FILTER_VALIDATE_BOOLEAN)
            : ! (bool) ($product->is_active ?? true);

        $action = $isActive
            ? \App\Services\Lifecycle\LifecycleAction::RESTORE
            : \App\Services\Lifecycle\LifecycleAction::ARCHIVE;

        $result = app(\App\Services\Lifecycle\LifecycleOrchestratorService::class)->execute(
            'product',
            $product->id,
            $action,
            auth()->user(),
            ['reason' => $request->input('reason')]
        );

        if (! $result->success) {
            return $result->toJsonResponse();
        }

        return new ProductResource($product->fresh(['variationProduct.variation', 'variationProduct.variationType']));
    }

    /**
     * Bulk activate or archive selected variations belonging to the current tenant.
     */
    public function bulkVariationStatus(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'product_ids' => 'required|array|min:1',
            'product_ids.*' => 'integer',
            'is_active' => 'required|boolean',
            'reason' => 'nullable|string|max:500',
        ]);

        $isActive = filter_var($validated['is_active'], FILTER_VALIDATE_BOOLEAN);
        $action = $isActive
            ? \App\Services\Lifecycle\LifecycleAction::RESTORE
            : \App\Services\Lifecycle\LifecycleAction::ARCHIVE;
        $ids = array_values(array_unique(array_map('intval', $validated['product_ids'])));
        $orchestrator = app(\App\Services\Lifecycle\LifecycleOrchestratorService::class);
        $actor = auth()->user();

        $updatedCount = 0;
        $errors = [];

        foreach ($ids as $productId) {
            $result = $orchestrator->execute('product', $productId, $action, $actor, [
                'reason' => $validated['reason'] ?? null,
            ]);
            if ($result->success) {
                $updatedCount++;
            } else {
                $errors[] = ['id' => $productId, 'message' => $result->message];
            }
        }

        if ($updatedCount === 0 && ! empty($errors)) {
            return $this->sendError($errors[0]['message'] ?? 'Unable to update variations.', 422);
        }

        return $this->sendResponse([
            'updated_count' => $updatedCount,
            'is_active' => $isActive,
            'errors' => $errors,
        ], 'Variation statuses updated successfully.');
    }

    private function resolveVariationIds(
        string $variationName,
        ?int $variationTypeId,
        ?int $preferredVariationId,
        ?string $tenantId
    ): array {
        if ($variationTypeId) {
            $existingType = VariationType::whereKey($variationTypeId)->firstOrFail();
            return [(int) $existingType->variation_id, (int) $existingType->id];
        }

        $variation = $preferredVariationId
            ? Variation::whereKey($preferredVariationId)->first()
            : null;

        if (! $variation) {
            $variation = Variation::query()->first();
        }

        if (! $variation) {
            $variation = Variation::create([
                'name' => 'Variant',
                'tenant_id' => $tenantId,
            ]);
        }

        $trimmedName = trim($variationName);
        $variationType = VariationType::where('variation_id', $variation->id)
            ->where('name', $trimmedName)
            ->first();

        if (! $variationType) {
            $variationType = VariationType::create([
                'variation_id' => $variation->id,
                'name' => $trimmedName,
            ]);
        }

        return [(int) $variation->id, (int) $variationType->id];
    }

    public function destroy($id): JsonResponse
    {
        $this->authorizeModuleAction('products', 'delete');

        return app(\App\Services\Lifecycle\LifecycleOrchestratorService::class)
            ->execute(
                'product',
                $id,
                \App\Services\Lifecycle\LifecycleAction::HARD_DELETE,
                auth()->user()
            )
            ->toJsonResponse();
    }

    public function productImageDelete($mediaId): JsonResponse
    {
        if (! is_numeric($mediaId) || (int) $mediaId <= 0) {
            return $this->sendError('Product image not found.', 404);
        }

        // SEC-A2: Ensure media belongs to a Product/MainProduct owned by the current tenant
        $media = Media::whereKey((int) $mediaId)
            ->whereIn('model_type', [MainProduct::class, Product::class])
            ->first();

        if (! $media) {
            return $this->sendError('Product image not found.', 404);
        }

        $ownerClass = $media->model_type;
        $owner = $ownerClass::whereKey($media->model_id)->first();
        if (! $owner) {
            return $this->sendError('Product image not found.', 404);
        }

        $media->delete();

        return $this->sendSuccess('Product image deleted successfully');
    }

    public function importProducts(Request $request): JsonResponse
    {
        $maxSizeKb = (int) config('inventory.max_upload_size_kb', 5120);
        $request->validate([
            'file' => 'required|file|mimes:csv,txt,xlsx,xls|max:' . $maxSizeKb,
            'store_id' => 'nullable|integer',
        ]);

        if (config('inventory.queue_import_enabled', false)) {
            try {
                $queueService = app(ProductImportQueueService::class);
                $user = auth()->user();
                $store = $queueService->validateAndResolveStore($request->input('store_id'), $user);

                // Acquire store-level atomic lock for the duration of ingress upload & tracking creation
                $lockKey = "product_import_store_{$store->id}";
                $storeLock = Cache::lock($lockKey, 60);

                if (! $storeLock->get()) {
                    return $this->sendError('An import is already in progress for this store.', 409);
                }

                try {
                    $hasActiveImport = ProductImportModel::where('store_id', $store->id)
                        ->whereIn('status', [ProductImportModel::STATUS_PENDING, ProductImportModel::STATUS_PROCESSING])
                        ->exists();

                    if ($hasActiveImport) {
                        return $this->sendError('An import is already in progress for this store.', 409);
                    }

                    $productImport = $queueService->prepareAndStoreUpload($request);
                } finally {
                    $storeLock->release();
                }

                // Dispatch database queue job
                ProcessProductImportJob::dispatch(
                    $productImport->id,
                    $user->tenant_id,
                    $user->id,
                    $store->id
                );

                return $this->sendResponse([
                    'import_id' => $productImport->id,
                    'status' => $productImport->status,
                    'total_rows' => $productImport->total_rows,
                    'total_chunks' => $productImport->total_chunks,
                    'queued' => true,
                ], 'Product import queued successfully');
            } catch (AuthorizationException $e) {
                return $this->sendError($e->getMessage(), 403);
            }
        }

        Excel::import(new ProductImport, $request->file('file'));

        return $this->sendSuccess('Products imported successfully');
    }

    public function getImportStatus($id): JsonResponse
    {
        try {
            $user = auth()->user();
            $status = app(ProductImportQueueService::class)->getImportStatus((int) $id, $user);

            return $this->sendResponse($status, 'Import status retrieved successfully');
        } catch (ModelNotFoundException $e) {
            return $this->sendError('Import record not found.', 404);
        } catch (AuthorizationException $e) {
            return $this->sendError($e->getMessage(), 403);
        } catch (\Throwable $e) {
            return $this->sendError($e->getMessage(), 500);
        }
    }

    public function cancelImport($id): JsonResponse
    {
        try {
            $user = auth()->user();
            $import = app(ProductImportQueueService::class)->cancelImport((int) $id, $user);

            return $this->sendResponse([
                'id' => $import->id,
                'status' => $import->status,
                'completed_at' => $import->completed_at?->toIso8601String(),
            ], 'Import cancelled successfully');
        } catch (ModelNotFoundException $e) {
            return $this->sendError('Import record not found.', 404);
        } catch (AuthorizationException $e) {
            return $this->sendError($e->getMessage(), 403);
        } catch (ValidationException $e) {
            return $this->sendError($e->getMessage(), 422);
        } catch (\Throwable $e) {
            return $this->sendError($e->getMessage(), 500);
        }
    }

    public function getActiveImport(Request $request): JsonResponse
    {
        try {
            $user = auth()->user();
            $storeId = $request->filled('store_id') ? (int) $request->input('store_id') : null;
            $activeImport = app(ProductImportQueueService::class)->getActiveImport($storeId, $user);

            if (! $activeImport) {
                return $this->sendResponse(null, 'No active import found');
            }

            return $this->sendResponse(
                app(ProductImportQueueService::class)->getImportStatus($activeImport->id, $user),
                'Active import retrieved successfully'
            );
        } catch (AuthorizationException $e) {
            return $this->sendError($e->getMessage(), 403);
        } catch (ValidationException $e) {
            return $this->sendError($e->getMessage(), 422);
        } catch (\Throwable $e) {
            return $this->sendError($e->getMessage(), 500);
        }
    }

    public function getImportErrors($id, Request $request): JsonResponse
    {
        try {
            $user = auth()->user();
            $perPage = (int) $request->input('per_page', 25);
            $errors = app(ProductImportQueueService::class)->getImportErrors((int) $id, $user, $perPage);

            return $this->sendResponse($errors, 'Import errors retrieved successfully');
        } catch (ModelNotFoundException $e) {
            return $this->sendError('Import record not found.', 404);
        } catch (AuthorizationException $e) {
            return $this->sendError($e->getMessage(), 403);
        } catch (\Throwable $e) {
            return $this->sendError($e->getMessage(), 500);
        }
    }

    public function exportFailedRowsCsv($id)
    {
        try {
            $user = auth()->user();

            return app(ProductImportQueueService::class)->exportFailedRowsCsv((int) $id, $user);
        } catch (ModelNotFoundException $e) {
            return $this->sendError('Import record not found.', 404);
        } catch (AuthorizationException $e) {
            return $this->sendError($e->getMessage(), 403);
        } catch (\Throwable $e) {
            return $this->sendError($e->getMessage(), 500);
        }
    }

    public function getImportHistory(Request $request): JsonResponse
    {
        try {
            $user = auth()->user();
            $storeId = $request->filled('store_id') ? (int) $request->input('store_id') : null;
            $perPage = (int) $request->input('per_page', 10);
            $history = app(ProductImportQueueService::class)->getImportHistory($storeId, $user, $perPage);

            return $this->sendResponse($history, 'Import history retrieved successfully');
        } catch (AuthorizationException $e) {
            return $this->sendError($e->getMessage(), 403);
        } catch (ValidationException $e) {
            return $this->sendError($e->getMessage(), 422);
        } catch (\Throwable $e) {
            return $this->sendError($e->getMessage(), 500);
        }
    }

    public function getProductExportExcel(Request $request): JsonResponse
    {
        $data['product_excel_url'] = \App\Services\ProtectedExportService::storeExcel(
            new ProductExcelExport,
            'product-excel-export'
        );

        return $this->sendResponse($data, 'Product retrieved successfully');
    }

    public function getAllProducts(Request $request)
    {
        $query = Product::query();
        if (
            \Illuminate\Support\Facades\Schema::hasColumn('products', 'is_active')
            && ! filter_var($request->get('include_archived'), FILTER_VALIDATE_BOOLEAN)
        ) {
            $query->where(function ($q) {
                $q->where('is_active', true)->orWhereNull('is_active');
            });
        }
        $products = $query->get();
        $data = [];

        foreach ($products as $product) {
            $data[] = [
                'id' => $product->id,
                'name' => $product->name,
            ];
        }

        return $this->sendResponse($data, 'Products retrieve successfully.');
    }

    public function generateStandaloneBarcode(Request $request): JsonResponse
    {
        $code = trim((string) $request->input('code', ''));
        $symbol = (int) $request->input('barcode_symbol', Product::CODE128);

        if ($code === '') {
            return $this->sendError('Barcode value is required.', 422);
        }

        try {
            $barcode = $this->productRepository->generateBarcodeBase64($code, $symbol);
        } catch (UnprocessableEntityHttpException $e) {
            return $this->sendError($e->getMessage(), 422);
        }

        return $this->sendResponse($barcode, 'Barcode generated successfully.');
    }

    /**
     * Exact barcode lookup for POS scanner workflows (tenant & warehouse scoped).
     */
    public function findByBarcode(Request $request): ProductResource|JsonResponse
    {
        $barcode = trim((string) $request->query('barcode', ''));
        $warehouseId = $request->query('warehouse_id');

        if ($barcode === '') {
            return $this->sendError('Barcode is required.', 422);
        }

        $hasWarehouse = $warehouseId !== null && $warehouseId !== '' && $warehouseId !== 'null';
        if ($hasWarehouse) {
            if (!is_numeric($warehouseId) || !Warehouse::where('id', (int) $warehouseId)->exists()) {
                return $this->sendError('Warehouse not found.', 404);
            }
        }

        $query = Product::query()
            ->where(function ($q) use ($barcode) {
                $q->where('code', $barcode)
                    ->orWhere('product_code', $barcode);
            })
            ->orderByRaw('CASE WHEN code = ? THEN 0 ELSE 1 END', [$barcode]);

        if (
            \Illuminate\Support\Facades\Schema::hasColumn('products', 'is_active')
            && ! filter_var($request->query('include_archived'), FILTER_VALIDATE_BOOLEAN)
        ) {
            $query->where(function ($q) {
                $q->where('is_active', true)->orWhereNull('is_active');
            });
        }

        $query->with([
            'media',
            'mainProduct.media',
            'productCategory',
            'brand',
            'stocks.warehouse',
            'variationProduct.variation',
            'variationProduct.variationType',
        ]);

        if ($hasWarehouse) {
            $wid = (int) $warehouseId;
            $query->with([
                'stock' => function (HasOne $q) use ($wid) {
                    $q->where('manage_stocks.warehouse_id', $wid);
                },
            ]);
        }

        $product = $query->first();

        if (!$product) {
            return $this->sendError('Product not found for barcode.', 404);
        }

        if ($hasWarehouse) {
            $product->useWarehouseScopedInStock = true;
        }

        return new ProductResource($product);
    }

    /**
     * Ensure a product's barcode PNG exists on the active storage disk.
     */
    public function ensureBarcode(int $id): JsonResponse
    {
        $product = Product::find($id);

        if (!$product) {
            return $this->sendError('Product not found.', 404);
        }

        $barcodeService = app(BarcodeService::class);
        $result = $barcodeService->ensureProductBarcodePng($product, false, false);

        if ($result['status'] === 'failed_validation') {
            return $this->sendError($result['error'] ?? 'Invalid product barcode.', 422);
        }

        return $this->sendResponse([
            'status' => $result['status'],
            'barcode_url' => $barcodeService->resolveProductBarcodeUrl($product),
        ], 'Barcode ready.');
    }

    public function previewWarehouseStockImport(Request $request): JsonResponse
    {
        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls,csv',
            'home_warehouse_id' => ['required', 'integer', new \App\Rules\TenantExists('warehouses')],
            'restaurant_warehouse_id' => ['required', 'integer', new \App\Rules\TenantExists('warehouses')],
        ]);

        $tenantId = (string) auth()->user()->tenant_id;
        $service = app(\App\Services\WarehouseStockImportService::class);
        $preview = $service->preview(
            $request->file('file'),
            $tenantId,
            (int) $request->input('home_warehouse_id'),
            (int) $request->input('restaurant_warehouse_id')
        );

        return $this->sendResponse($preview, 'Warehouse stock import preview generated.');
    }

    public function applyWarehouseStockImport(Request $request): JsonResponse
    {
        $request->validate([
            'warehouse_id' => ['required', 'integer', new \App\Rules\TenantExists('warehouses')],
            'confirm' => 'required|boolean',
            'items' => 'required|array|min:1',
            'items.*.product_id' => ['required', 'integer', 'distinct', new \App\Rules\TenantExists('products')],
            'items.*.target_quantity' => 'required|numeric|min:0',
            'items.*.expected_current_quantity' => 'nullable|numeric|min:0',
        ]);

        $tenantId = (string) auth()->user()->tenant_id;
        $service = app(\App\Services\WarehouseStockImportService::class);
        try {
            $result = $service->applyConfirmedAdjustments(
                $tenantId,
                (int) $request->input('warehouse_id'),
                $request->input('items', []),
                filter_var($request->input('confirm'), FILTER_VALIDATE_BOOLEAN)
            );
        } catch (\Symfony\Component\HttpKernel\Exception\ConflictHttpException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 409);
        }

        return $this->sendResponse($result, 'Warehouse stock adjustments applied.');
    }
}
