<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\AppBaseController;
use App\Http\Resources\ManageStockCollection;
use App\Http\Resources\ManageStockResource;
use App\Models\ManageStock;
use App\Models\StockMovement;
use App\Repositories\ManageStockRepository;
use App\Services\Reporting\SalesReportQueryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Class UserAPIController
 */
class ManageStockAPIController extends AppBaseController
{
    private $manageStockRepository;

    public function __construct(ManageStockRepository $manageStockRepository)
    {
        $this->manageStockRepository = $manageStockRepository;
    }

    public function stockReport(Request $request): ManageStockCollection
    {
        $request->request->remove('filter');
        $perPage = getPageSize($request);
        $search = trim((string) $request->get('search', ''));
        $warehouseId = $request->get('warehouse_id');

        $hasWarehouseFilter = ! empty($warehouseId)
            && ! in_array(strtolower((string) $warehouseId), ['null', 'undefined', 'all'], true);
        $hasSearchFilter = $search !== '' && strtolower($search) !== 'null';

        $actor = $request->user();
        if ($hasWarehouseFilter) {
            SalesReportQueryService::assertWarehouseStoreAccess($actor, (int) $warehouseId);
        }

        $canSearchCost = \App\Models\Product::canViewProductCost($actor);

        $stocks = $this->manageStockRepository
            ->whereHas('warehouse', function ($query) {})
            ->with([
                'warehouse',
                'product' => function ($query) {
                    $query->with([
                        'productCategory',
                        'brand',
                        'mainProduct.media',
                        'media',
                    ]);
                },
            ])
            ->scopeQuery(function ($query) use ($hasWarehouseFilter, $warehouseId, $hasSearchFilter, $search, $canSearchCost, $actor) {
                if ($hasWarehouseFilter) {
                    $query->where('manage_stocks.warehouse_id', (int) $warehouseId);
                }

                SalesReportQueryService::scopeWarehouseQueryByStoreAccess($query, $actor, 'warehouse');

                if ($hasSearchFilter) {
                    $query->whereHas('product', function ($productQuery) use ($search, $canSearchCost) {
                        $productQuery->where(function ($subQuery) use ($search, $canSearchCost) {
                            $subQuery->where('products.code', 'like', '%' . $search . '%')
                                ->orWhere('products.name', 'like', '%' . $search . '%')
                                ->when($canSearchCost, function ($q) use ($search) {
                                    $q->orWhere('products.product_cost', 'like', '%' . $search . '%');
                                })
                                ->orWhere('products.product_price', 'like', '%' . $search . '%')
                                ->orWhereHas('productCategory', function ($catQuery) use ($search) {
                                    $catQuery->where('product_categories.name', 'like', '%' . $search . '%');
                                });
                        });
                    });
                }

                return $query;
            })
            ->paginate($perPage);

        ManageStockResource::usingWithCollection();

        return new ManageStockCollection($stocks);
    }

    public function stockMovements(Request $request): JsonResponse
    {
        $perPage = getPageSize($request);
        $query = StockMovement::with([
            'warehouse:id,name',
            'product:id,name,code,main_product_id',
            'product.mainProduct:id,name',
            'product.variationProduct',
            'user:id,first_name,last_name',
        ])->latest('id');

        if ($request->filled('warehouse_id')) {
            SalesReportQueryService::assertWarehouseStoreAccess($request->user(), (int) $request->get('warehouse_id'));
            $query->where('warehouse_id', (int) $request->get('warehouse_id'));
        }
        SalesReportQueryService::scopeWarehouseQueryByStoreAccess($query, $request->user(), 'warehouse');
        if ($request->filled('product_ids')) {
            $ids = is_array($request->get('product_ids'))
                ? $request->get('product_ids')
                : explode(',', (string) $request->get('product_ids'));
            $ids = array_values(array_filter(array_map('intval', $ids), fn ($id) => $id > 0));
            if (! empty($ids)) {
                $query->whereIn('product_id', $ids);
            }
        } elseif ($request->filled('product_id')) {
            $query->where('product_id', $request->get('product_id'));
        }
        if ($request->filled('type')) {
            $query->where('type', $request->get('type'));
        }

        $movements = $query->paginate($perPage);
        if (! \App\Models\Product::canViewProductCost($request->user())) {
            $movements->getCollection()->each(function (StockMovement $movement) {
                $movement->makeHidden(['unit_cost']);
            });
        }

        return $this->sendResponse($movements, 'Stock movements retrieved successfully.');
    }

    public function stockValuation(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user || (! \App\Models\Product::canViewProductCost($user) && ! $user->can('view_stock_valuation_reports'))) {
            return $this->sendError('You are not authorized to view stock valuation.', 403);
        }

        $query = ManageStock::query()
            ->join('products', 'products.id', '=', 'manage_stocks.product_id')
            ->join('warehouses', 'warehouses.id', '=', 'manage_stocks.warehouse_id')
            ->selectRaw('manage_stocks.warehouse_id, warehouses.name as warehouse_name, COUNT(DISTINCT manage_stocks.product_id) as sku_count, COALESCE(SUM(manage_stocks.quantity), 0) as total_quantity, COALESCE(SUM(manage_stocks.quantity * products.product_cost), 0) as cost_valuation, COALESCE(SUM(manage_stocks.quantity * products.product_price), 0) as retail_valuation')
            ->groupBy('manage_stocks.warehouse_id', 'warehouses.name');

        if ($request->filled('warehouse_id')) {
            SalesReportQueryService::assertWarehouseStoreAccess($user, (int) $request->get('warehouse_id'));
            $query->where('manage_stocks.warehouse_id', (int) $request->get('warehouse_id'));
        }
        $allowedStoreIds = SalesReportQueryService::resolveAccessibleStoreIds($user);
        if ($allowedStoreIds === []) {
            $query->whereRaw('1 = 0');
        } elseif ($allowedStoreIds !== null) {
            $query->whereIn('warehouses.store_id', $allowedStoreIds);
        }

        $byWarehouse = $query->get();

        $summary = [
            'total_quantity' => (float) $byWarehouse->sum('total_quantity'),
            'total_cost_valuation' => round((float) $byWarehouse->sum('cost_valuation'), 2),
            'total_retail_valuation' => round((float) $byWarehouse->sum('retail_valuation'), 2),
            'potential_profit' => round((float) $byWarehouse->sum('retail_valuation') - (float) $byWarehouse->sum('cost_valuation'), 2),
            'warehouses' => $byWarehouse,
        ];

        return $this->sendResponse($summary, 'Stock valuation retrieved successfully.');
    }
}
