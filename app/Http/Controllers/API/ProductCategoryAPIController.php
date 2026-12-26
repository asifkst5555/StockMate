<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\AppBaseController;
use App\Http\Requests\CreateProductCategoryRequest;
use App\Http\Requests\UpdateProductCategoryRequest;
use App\Http\Resources\ProductCategoryCollection;
use App\Http\Resources\ProductCategoryResource;
use App\Models\Product;
use App\Repositories\ProductCategoryRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductCategoryAPIController extends AppBaseController
{
    /** @var productCategoryRepository */
    private $productCategoryRepository;

    public function __construct(ProductCategoryRepository $productCategoryRepository)
    {
        $this->productCategoryRepository = $productCategoryRepository;
    }

    public function index(Request $request): ProductCategoryCollection
    {
        $usePosSort = $request->boolean('pos_sort');
        $perPage = $usePosSort
            ? getPageSize($request, 100, 500)
            : getPageSize($request);
        $sort = null;
        if ($request->sort == 'products_count') {
            $sort = 'asc';
            $request->request->remove('sort');
        } elseif ($request->sort == '-products_count') {
            $sort = 'desc';
            $request->request->remove('sort');
        }

        $this->productCategoryRepository->resetScope();
        $activeStore = ($usePosSort && ! $sort && ! $request->filled('sort')) ? getActiveStore() : null;
        $displayOrderService = $activeStore ? app(\App\Services\PosDisplayOrderService::class) : null;
        $this->productCategoryRepository->scopeQuery(function ($query) use ($request, $activeStore, $displayOrderService) {
            $this->applyMasterLifecycleFilter($query, $request, 'product_categories', 'is_active');
            if ($displayOrderService && $activeStore) {
                $displayOrderService->applyCategoryPosOrdering($query, $activeStore);
            }

            return $query;
        });

        try {
            $isPurchaseCatalog = $request->boolean('purchase_catalog');
            $counts = $isPurchaseCatalog
                ? [
                    'products as products_count' => function ($q) {
                        if (\Illuminate\Support\Facades\Schema::hasColumn('products', 'is_active')) {
                            $q->where(function ($aq) {
                                $aq->where('products.is_active', true)->orWhereNull('products.is_active');
                            });
                        }
                    },
                    'products as main_products_count' => function ($q) {
                        $q->select(\Illuminate\Support\Facades\DB::raw('count(distinct main_product_id)'));
                        if (\Illuminate\Support\Facades\Schema::hasColumn('products', 'is_active')) {
                            $q->where(function ($aq) {
                                $aq->where('products.is_active', true)->orWhereNull('products.is_active');
                            });
                        }
                    },
                ]
                : ['products'];

            $productCategory = $this->productCategoryRepository->withCount($counts)->when(
                $sort,
                function ($q) use ($sort) {
                    $q->orderBy('products_count', $sort);
                }
            )->paginate($perPage);
        } finally {
            $this->productCategoryRepository->resetScope();
        }

        ProductCategoryResource::usingWithCollection();

        return new ProductCategoryCollection($productCategory);
    }

    public function store(CreateProductCategoryRequest $request): ProductCategoryResource
    {
        $input = \Illuminate\Support\Arr::only($request->validated(), ['name', 'image']);
        $productCategory = $this->productCategoryRepository->storeProductCategory($input);

        return new ProductCategoryResource($productCategory);
    }

    public function show($id): ProductCategoryResource
    {
        $productCategory = $this->productCategoryRepository->withCount('products')->find($id);

        return new ProductCategoryResource($productCategory);
    }

    public function update(UpdateProductCategoryRequest $request, $id): ProductCategoryResource
    {
        $input = \Illuminate\Support\Arr::only($request->validated(), ['name', 'image']);
        $productCategory = $this->productCategoryRepository->updateProductCategory($input, $id);

        return new ProductCategoryResource($productCategory);
    }

    public function destroy($id): JsonResponse
    {
        return app(\App\Services\Lifecycle\LifecycleOrchestratorService::class)
            ->execute(
                'product_category',
                $id,
                \App\Services\Lifecycle\LifecycleAction::HARD_DELETE,
                auth()->user()
            )
            ->toJsonResponse();
    }
}
