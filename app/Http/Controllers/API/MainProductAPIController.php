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
use App\Repositories\MainProductRepository;
use App\Repositories\ProductRepository;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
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


    public function index(Request $request)
    {
        $perPage = getPageSize($request);
        $products = $this->mainProductRepository;

        if ($request->get('product_unit')) {
            $products->where('product_unit', $request->get('product_unit'));
        }

        if ($request->get('brand_id')) {
            $products->whereHas('products.brand', function ($q) use ($request) {
                $q->where('brands.id', $request->get('brand_id'));
            });
        }

        if ($request->get('product_category_id')) {
            $products->whereHas('products.productCategory', function ($q) use ($request) {
                $q->where('product_categories.id', $request->get('product_category_id'));
            });
        }

        if ($request->get('warehouse_id') && $request->get('warehouse_id') != 'null') {
            $warehouseId = $request->get('warehouse_id');
            $products->whereHas('stock', function ($q) use ($warehouseId) {
                $q->where('manage_stocks.warehouse_id', $warehouseId);
            })->with([
                'stock' => function (HasOne $query) use ($warehouseId) {
                    $query->where('manage_stocks.warehouse_id', $warehouseId);
                },
            ]);
        }

        $products->with([
            'media',
            'products.media',
            'products.productCategory',
            'products.brand',
            'products.stock',
            'products.stocks.warehouse',
            'products.variationProduct.variation',
            'products.variationProduct.variationType',
            'variations.variation_types',
            'variationTypes',
        ]);

        $products = $products->paginate($perPage);
        MainProductResource::usingWithCollection();

        return new MainProductCollection($products);
    }

    public function show($id): MainProductResource
    {
        /** @var MainProduct $mainProduct */
        $mainProduct = $this->mainProductRepository->find($id);
        $mainProduct->loadMissing([
            'media',
            'products.media',
            'products.productCategory',
            'products.brand',
            'products.stocks.warehouse',
            'products.variationProduct.variation',
            'products.variationProduct.variationType',
            'variations.variation_types',
            'variationTypes',
        ]);

        return new MainProductResource($mainProduct);
    }

    public function store(CreateMainProductRequest $request)
    {
        $input = $request->except(['tenant_id', 'id']);
        if (auth()->user()?->tenant_id) {
            $input['tenant_id'] = auth()->user()->tenant_id;
        }
        $input = app(\App\Services\Unit\HishnaPiecesUnitService::class)
            ->enforcePiecesOnProductInput($input, auth()->user()?->tenant_id);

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
                    $variation = array_merge($commonProductInput, $variation);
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

    public function update(UpdateMainProductRequest $request, $id): MainProductResource
    {
        $input = $request->except(['tenant_id', 'id', 'removed_image_ids', 'image_order']);
        $mainProduct = MainProduct::whereKey($id)->firstOrFail();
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

        try {
            DB::beginTransaction();
            $mainProduct = MainProduct::whereKey($id)->firstOrFail();
            $products = Product::where('main_product_id', $mainProduct->id)->get();

            $linkedItemModels = [
                SaleItem::class,
                \App\Models\PurchaseReturnItem::class,
                \App\Models\SaleReturnItem::class,
                \App\Models\AdjustmentItem::class,
                \App\Models\TransferItem::class,
                \App\Models\QuotationItem::class,
                \App\Models\HoldItem::class,
                \App\Models\StockMovement::class,
            ];

            // Pre-check ALL variations before deleting any child product or barcode file
            foreach ($products as $product) {
                $hasLinkedPurchases = PurchaseItem::where('product_id', $product->id)
                    ->whereHas('purchase', fn ($q) => $q->withoutGlobalScope('tenant')->whereNotNull('purchases.tenant_id')->where('purchases.tenant_id', $product->tenant_id))
                    ->exists();
                $hasLinkedRecords = $hasLinkedPurchases || canDelete($linkedItemModels, 'product_id', $product->id);
                $hasActiveStock = \App\Models\ManageStock::where('product_id', $product->id)
                    ->where('quantity', '>', 0)
                    ->exists();

                if ($hasLinkedRecords || $hasActiveStock) {
                    DB::rollBack();

                    return $this->sendError(__('messages.error.product_cant_deleted'));
                }
            }

            foreach ($products as $product) {
                if (File::exists(Storage::path('product_barcode/barcode-PR_' . $product->id . '.png'))) {
                    File::delete(Storage::path('product_barcode/barcode-PR_' . $product->id . '.png'));
                }
                $product->delete();
            }

            VariationProduct::where('main_product_id', $mainProduct->id)->delete();

            $this->mainProductRepository->delete($mainProduct->id);
            DB::commit();
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            DB::rollBack();
            throw $e;
        } catch (\Exception $e) {
            DB::rollBack();

            return $this->sendError($e->getMessage());
        }

        return $this->sendSuccess('Product deleted successfully');
    }
}
