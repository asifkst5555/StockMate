<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\AppBaseController;
use App\Http\Resources\SaleCollection;
use App\Http\Resources\SaleResource;
use App\Models\BaseUnit;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\ManageStock;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseReturn;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\SalesPayment;
use App\Models\Warehouse;
use App\Services\ProfitCalculationService;
use App\Services\Rbac\RoleResolutionService;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

class DashboardAPIController extends AppBaseController
{
    private const CACHE_TTL_SECONDS = 300;

    private function canViewProfitMetrics(): bool
    {
        $actor = Auth::user();
        if (! $actor) {
            return false;
        }

        if (! Product::canViewProductCost($actor) && ! $actor->can('view_profit_loss_reports')) {
            return false;
        }

        return $actor->hasRole([Role::SUPER_ADMIN, Role::ADMIN])
            || $actor->can('manage_reports')
            || $actor->can('view_profit_loss_reports');
    }

    /**
     * Validate optional start_date & end_date query parameters safely.
     *
     * @return array{0: string|null, 1: string|null}
     */
    private function resolveValidatedDateRange(Request $request, ?string $defaultStart = null, ?string $defaultEnd = null): array
    {
        $rawStart = $request->query('start_date');
        $rawEnd = $request->query('end_date');

        $hasStart = $rawStart !== null && $rawStart !== '' && $rawStart !== 'null';
        $hasEnd = $rawEnd !== null && $rawEnd !== '' && $rawEnd !== 'null';

        if (! $hasStart && ! $hasEnd) {
            return [$defaultStart, $defaultEnd];
        }

        if ($hasStart xor $hasEnd) {
            throw new UnprocessableEntityHttpException('Both start_date and end_date are required when filtering by date range.');
        }

        try {
            $start = Carbon::createFromFormat('Y-m-d', trim((string) $rawStart));
            $end = Carbon::createFromFormat('Y-m-d', trim((string) $rawEnd));
            if (! $start || ! $end || $start->format('Y-m-d') !== trim((string) $rawStart) || $end->format('Y-m-d') !== trim((string) $rawEnd)) {
                throw new UnprocessableEntityHttpException('Invalid date format. Expected YYYY-MM-DD.');
            }
        } catch (UnprocessableEntityHttpException $e) {
            throw $e;
        } catch (\Throwable $e) {
            throw new UnprocessableEntityHttpException('Invalid date format. Expected YYYY-MM-DD.');
        }

        if ($start->gt($end)) {
            throw new UnprocessableEntityHttpException('The start_date cannot be after end_date.');
        }

        return [$start->toDateString(), $end->toDateString()];
    }

    /**
     * Resolve and authorize an explicit warehouse filter. "all" is scoped separately
     * to the authenticated user's accessible warehouses by each dashboard query.
     */
    private function resolveValidatedWarehouseId(Request $request): ?int
    {
        $raw = $request->query('warehouse_id');
        if ($raw === null || $raw === '' || $raw === 'null' || $raw === 'all') {
            return null;
        }

        if (! is_numeric($raw) || (int) $raw <= 0) {
            throw new UnprocessableEntityHttpException('Invalid warehouse filter.');
        }

        $warehouseId = (int) $raw;
        $warehouse = Warehouse::whereKey($warehouseId)->first();
        if (! $warehouse) {
            throw new AccessDeniedHttpException('You are not authorized to access data for this warehouse.');
        }

        $actor = Auth::user();
        if ($actor && ! $actor->hasRole(Role::SUPER_ADMIN) && Schema::hasColumn('warehouses', 'store_id') && ! empty($warehouse->store_id)) {
            $roleResolver = app(RoleResolutionService::class);
            $activeStore = $roleResolver->resolveActiveStore($actor);
            if ($activeStore && ((int) $warehouse->store_id !== (int) $activeStore->id || ! $roleResolver->userBelongsToStore($actor, $activeStore))) {
                throw new AccessDeniedHttpException('You are not authorized to access data for this warehouse.');
            }
        }
        \App\Services\Reporting\SalesReportQueryService::assertWarehouseStoreAccess($actor, $warehouseId);

        return $warehouseId;
    }

    /**
     * Return the warehouse IDs visible to a store-restricted actor, or null when the
     * actor has no store-level restriction. An empty list intentionally matches no data.
     *
     * @return array<int, int>|null
     */
    private function resolveAuthorizedWarehouseIds(): ?array
    {
        $storeIds = \App\Services\Reporting\SalesReportQueryService::resolveAccessibleStoreIds(Auth::user());
        if ($storeIds === null) {
            return null;
        }

        return Warehouse::query()
            ->whereIn('store_id', $storeIds)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    private function warehouseScopeCacheKey(?int $warehouseId, ?array $warehouseIds): string
    {
        if ($warehouseId !== null) {
            return (string) $warehouseId;
        }
        if ($warehouseIds === null) {
            return 'all';
        }

        sort($warehouseIds);

        return 'authorized-' . sha1(implode(',', $warehouseIds));
    }

    public function getPurchaseSalesCounts(Request $request): JsonResponse
    {
        $todayStr = Carbon::today()->toDateString();
        [$startDate, $endDate] = $this->resolveValidatedDateRange($request, $todayStr, $todayStr);
        $warehouseId = $this->resolveValidatedWarehouseId($request);
        $warehouseIds = $warehouseId === null ? $this->resolveAuthorizedWarehouseIds() : null;

        $tenantKey = Auth::hasUser() ? (string) (Auth::user()->tenant_id ?? 'global') : 'global';
        $ver = ProfitCalculationService::getCacheVersion($tenantKey);
        $canProfit = $this->canViewProfitMetrics();
        $whKey = $this->warehouseScopeCacheKey($warehouseId, $warehouseIds);
        $cacheKey = "dash_today:v{$ver}:t:{$tenantKey}:w:{$whKey}:{$startDate}:{$endDate}:p:" . ($canProfit ? '1' : '0');

        $data = Cache::remember($cacheKey, self::CACHE_TTL_SECONDS, function () use ($startDate, $endDate, $warehouseId, $warehouseIds, $canProfit) {
            $summary = app(ProfitCalculationService::class)->getProfitLossSummary($startDate, $endDate, $warehouseId, $warehouseIds);

            $result = [
                'today_sales' => $summary['sales'],
                'today_purchases' => $summary['purchases'],
                'today_sale_return' => $summary['sale_returns'],
                'today_purchase_return' => $summary['purchase_returns'],
                'today_sales_received_count' => $summary['sales_payment_amount'],
                'today_expense_count' => $summary['expenses'],
            ];

            if ($canProfit) {
                $result['today_gross_profit'] = $summary['gross_profit'];
                $result['today_net_profit'] = $summary['net_profit'];
                $result['today_product_cost'] = $summary['product_cost'];
                $result['today_missing_cost_item_count'] = $summary['missing_cost_item_count'];
                $result['today_cost_source'] = $summary['cost_source'];
            }

            return $result;
        });

        return $this->sendResponse($data, 'Sales Purchase Count Retrieved Successfully');
    }

    public function getAllPurchaseSalesCounts(Request $request): JsonResponse
    {
        [$startDate, $endDate] = $this->resolveValidatedDateRange($request, null, null);
        $warehouseId = $this->resolveValidatedWarehouseId($request);
        $warehouseIds = $warehouseId === null ? $this->resolveAuthorizedWarehouseIds() : null;
        $includeComparison = filter_var($request->query('compare', false), FILTER_VALIDATE_BOOLEAN);

        $profitStart = $startDate ?: '1970-01-01';
        $profitEnd = $endDate ?: Carbon::now()->toDateString();

        $tenantKey = Auth::hasUser() ? (string) (Auth::user()->tenant_id ?? 'global') : 'global';
        $ver = ProfitCalculationService::getCacheVersion($tenantKey);
        $canProfit = $this->canViewProfitMetrics();
        $whKey = $this->warehouseScopeCacheKey($warehouseId, $warehouseIds);
        $cmpKey = ($includeComparison && $startDate && $endDate) ? '1' : '0';
        $cacheKey = "dash_all:v{$ver}:t:{$tenantKey}:w:{$whKey}:{$profitStart}:{$profitEnd}:p:" . ($canProfit ? '1' : '0') . ":c:{$cmpKey}";

        $data = Cache::remember($cacheKey, self::CACHE_TTL_SECONDS, function () use ($profitStart, $profitEnd, $warehouseId, $warehouseIds, $canProfit, $startDate, $endDate, $includeComparison) {
            $profitService = app(ProfitCalculationService::class);
            $summary = $profitService->getProfitLossSummary($profitStart, $profitEnd, $warehouseId, $warehouseIds);

            $result = [
                'all_sales_count' => $summary['sales'],
                'all_sale_return_count' => $summary['sale_returns'],
                'all_purchase_return_count' => $summary['purchase_returns'],
                'all_purchases_count' => $summary['purchases'],
                'all_sales_received_count' => $summary['sales_payment_amount'],
                'all_expense_count' => $summary['expenses'],
                'net_sales' => $summary['Revenue'],
                'start_date' => $startDate ?: $profitStart,
                'end_date' => $endDate ?: $profitEnd,
                'warehouse_id' => $warehouseId,
            ];

            if ($canProfit) {
                $result['all_gross_profit'] = $summary['gross_profit'];
                $result['all_net_profit'] = $summary['net_profit'];
                $result['all_product_cost'] = $summary['product_cost'];
                $result['actual_product_cost'] = $summary['actual_product_cost'];
                $result['estimated_product_cost'] = $summary['estimated_product_cost'];
                $result['returned_product_cost'] = $summary['returned_product_cost'];
                $result['missing_cost_item_count'] = $summary['missing_cost_item_count'];
                $result['estimated_cost_item_count'] = $summary['estimated_cost_item_count'];
                $result['has_missing_cost'] = $summary['has_missing_cost'];
                $result['has_estimated_cost'] = $summary['has_estimated_cost'];
                $result['cost_source'] = $summary['cost_source'];
            }

            if ($includeComparison && $startDate && $endDate) {
                $startDt = Carbon::parse($startDate);
                $endDt = Carbon::parse($endDate);
                $days = $startDt->diffInDays($endDt) + 1;
                $prevEndDt = $startDt->copy()->subDay();
                $prevStartDt = $prevEndDt->copy()->subDays($days - 1);

                $prevSummary = $profitService->getProfitLossSummary(
                    $prevStartDt->toDateString(),
                    $prevEndDt->toDateString(),
                    $warehouseId,
                    $warehouseIds
                );

                $prevMetrics = [
                    'sales' => $prevSummary['sales'],
                    'purchases' => $prevSummary['purchases'],
                    'sale_returns' => $prevSummary['sale_returns'],
                    'purchase_returns' => $prevSummary['purchase_returns'],
                    'net_sales' => $prevSummary['Revenue'],
                    'payments_received' => $prevSummary['sales_payment_amount'],
                    'expenses' => $prevSummary['expenses'],
                ];

                if ($canProfit) {
                    $prevMetrics['gross_profit'] = $prevSummary['gross_profit'];
                    $prevMetrics['net_profit'] = $prevSummary['net_profit'];
                }

                $result['comparison'] = [
                    'previous_start_date' => $prevStartDt->toDateString(),
                    'previous_end_date' => $prevEndDt->toDateString(),
                    'metrics' => $prevMetrics,
                ];
            }

            return $result;
        });

        return $this->sendResponse($data, 'All Sales Purchase and Returns Count Retrieved Successfully');
    }

    public function getProfitabilityChart(Request $request): JsonResponse
    {
        if (! $this->canViewProfitMetrics()) {
            return $this->sendError('You are not authorized to view profitability analytics.', 403);
        }

        $defaultStart = Carbon::now()->startOfMonth()->toDateString();
        $defaultEnd = Carbon::now()->toDateString();
        [$startDate, $endDate] = $this->resolveValidatedDateRange($request, $defaultStart, $defaultEnd);
        $warehouseId = $this->resolveValidatedWarehouseId($request);
        $warehouseIds = $warehouseId === null ? $this->resolveAuthorizedWarehouseIds() : null;

        $rawGroup = strtolower(trim((string) $request->query('group_by', 'auto')));
        if (! in_array($rawGroup, ['auto', 'daily', 'weekly', 'monthly'], true)) {
            throw new UnprocessableEntityHttpException('Invalid group_by value. Allowed values: auto, daily, weekly, monthly.');
        }

        $data = app(ProfitCalculationService::class)->getProfitabilityChartSeries(
            $startDate,
            $endDate,
            $warehouseId,
            $rawGroup,
            $warehouseIds
        );
        $data['warehouse_id'] = $warehouseId;

        return $this->sendResponse($data, 'Profitability analytics retrieved successfully');
    }

    public function getRecentSales(Request $request): SaleCollection
    {
        [$startDate, $endDate] = $this->resolveValidatedDateRange($request, null, null);
        $warehouseId = $this->resolveValidatedWarehouseId($request);

        $query = Sale::lifecycleActive()->with([
            'user',
            'customer',
            'warehouse',
            'saleItems',
            'payments',
        ]);

        if ($warehouseId !== null) {
            $query->where('warehouse_id', $warehouseId);
        } else {
            \App\Services\Reporting\SalesReportQueryService::scopeWarehouseQueryByStoreAccess(
                $query,
                Auth::user(),
                'warehouse'
            );
        }
        if ($startDate && $endDate) {
            $query->whereBetween('date', [$startDate, $endDate]);
        }

        $recentSales = $query->latest()->take(5)->get();
        SaleResource::usingWithCollection();

        return new SaleCollection($recentSales);
    }

    public function getTopSellingProducts(Request $request): JsonResponse
    {
        [$startDate, $endDate] = $this->resolveValidatedDateRange($request, null, null);
        $warehouseId = $this->resolveValidatedWarehouseId($request);
        $warehouseIds = $warehouseId === null ? $this->resolveAuthorizedWarehouseIds() : null;

        $query = Product::leftJoin('sale_items', 'products.id', '=', 'sale_items.product_id');

        $hasLifecycleCol = Schema::hasColumn('sales', 'lifecycle_state');
        if (($startDate && $endDate) || $warehouseId !== null || $warehouseIds !== null || $hasLifecycleCol) {
            $query->join('sales', 'sales.id', '=', 'sale_items.sale_id');
            if ($hasLifecycleCol) {
                $query->where(function ($q) {
                    $q->whereNotIn('sales.lifecycle_state', ['draft', 'pending_approval', 'voided', 'reversed'])
                        ->orWhereNull('sales.lifecycle_state');
                });
            }
            if ($startDate && $endDate) {
                $query->whereBetween('sales.date', [$startDate, $endDate]);
            } elseif ($warehouseId === null) {
                $month = Carbon::now()->month;
                $year = Carbon::now()->year;
                $query->whereMonth('sale_items.created_at', $month)
                    ->whereYear('sale_items.created_at', $year);
            }
            if ($warehouseId !== null) {
                $query->where('sales.warehouse_id', $warehouseId);
            } elseif ($warehouseIds !== null) {
                $query->whereIn('sales.warehouse_id', $warehouseIds);
            }
        } else {
            $month = Carbon::now()->month;
            $year = Carbon::now()->year;
            $query->whereMonth('sale_items.created_at', $month)
                ->whereYear('sale_items.created_at', $year);
        }

        $topSellings = $query
            ->selectRaw('products.*, COALESCE(sum(sale_items.sub_total),0) grand_total')
            ->selectRaw('products.*, COALESCE(sum(sale_items.quantity),0) total_quantity')
            ->groupBy('products.id')
            ->orderBy('total_quantity', 'desc')
            ->latest()
            ->take(10)
            ->get();
        $data = [];
        foreach ($topSellings as $topSelling) {
            $data[] = $topSelling->prepareTopSelling();
        }

        return $this->sendResponse($data, 'Top Selling Products Retrieved Successfully');
    }

    public function getWeekSalePurchases(Request $request): JsonResponse
    {
        [$startDate, $endDate] = $this->resolveValidatedDateRange($request, null, null);
        $warehouseId = $this->resolveValidatedWarehouseId($request);
        $warehouseIds = $warehouseId === null ? $this->resolveAuthorizedWarehouseIds() : null;

        if ($startDate && $endDate) {
            $startDt = Carbon::parse($startDate);
            $endDt = Carbon::parse($endDate);
            $dayCount = $startDt->diffInDays($endDt) + 1;

            if ($dayCount === 1) {
                $rangeStart = $endDt->copy()->subDays(6)->toDateString();
                $rangeEnd = $endDt->toDateString();
                $useMonthly = false;
            } elseif ($dayCount <= 31) {
                $rangeStart = $startDt->toDateString();
                $rangeEnd = $endDt->toDateString();
                $useMonthly = false;
            } else {
                $rangeStart = $startDt->toDateString();
                $rangeEnd = $endDt->toDateString();
                $useMonthly = true;
            }
        } else {
            $endDt = Carbon::today();
            $rangeStart = $endDt->copy()->subDays(6)->toDateString();
            $rangeEnd = $endDt->toDateString();
            $useMonthly = false;
        }

        $bucketExpr = $useMonthly
            ? (DB::getDriverName() === 'sqlite' ? "strftime('%Y-%m', date) as bucket" : 'DATE_FORMAT(date,"%Y-%m") as bucket')
            : (DB::getDriverName() === 'sqlite' ? "strftime('%Y-%m-%d', date) as bucket" : 'DATE_FORMAT(date,"%Y-%m-%d") as bucket');

        $sales = Sale::lifecycleActive()
            ->whereBetween('date', [$rangeStart, $rangeEnd])
            ->when($warehouseId !== null, fn ($q) => $q->where('warehouse_id', $warehouseId))
            ->when($warehouseId === null && $warehouseIds !== null, fn ($q) => $q->whereIn('warehouse_id', $warehouseIds))
            ->groupBy('bucket')
            ->orderBy('bucket')
            ->get([
                DB::raw($bucketExpr),
                DB::raw('SUM(grand_total) as grand_total'),
            ])->keyBy('bucket');

        $purchases = Purchase::lifecycleActive()
            ->whereHas('warehouse')
            ->whereBetween('date', [$rangeStart, $rangeEnd])
            ->when($warehouseId !== null, fn ($q) => $q->where('warehouse_id', $warehouseId))
            ->when($warehouseId === null && $warehouseIds !== null, fn ($q) => $q->whereIn('warehouse_id', $warehouseIds))
            ->groupBy('bucket')
            ->orderBy('bucket')
            ->get([
                DB::raw($bucketExpr),
                DB::raw('SUM(grand_total) as grand_total'),
            ])->keyBy('bucket');

        if ($useMonthly) {
            $period = CarbonPeriod::create(
                Carbon::parse($rangeStart)->startOfMonth(),
                '1 month',
                Carbon::parse($rangeEnd)->startOfMonth()
            );
            $buckets = array_map(fn ($d) => $d->format('Y-m'), iterator_to_array($period));
        } else {
            $period = CarbonPeriod::create($rangeStart, $rangeEnd);
            $buckets = array_map(fn ($d) => $d->format('Y-m-d'), iterator_to_array($period));
        }

        $data['dates'] = $buckets;
        $data['sales'] = array_map(fn ($b) => $sales->has($b) ? $sales->get($b)->grand_total : 0, $buckets);
        $data['purchases'] = array_map(fn ($b) => $purchases->has($b) ? $purchases->get($b)->grand_total : 0, $buckets);

        return $this->sendResponse($data, 'Week of Sales Purchase Retrieved Successfully');
    }

    public function getYearlyTopSelling(Request $request): JsonResponse
    {
        [$startDate, $endDate] = $this->resolveValidatedDateRange($request, null, null);
        $warehouseId = $this->resolveValidatedWarehouseId($request);
        $warehouseIds = $warehouseId === null ? $this->resolveAuthorizedWarehouseIds() : null;

        $query = Product::leftJoin('sale_items', 'products.id', '=', 'sale_items.product_id');

        $hasLifecycleCol = Schema::hasColumn('sales', 'lifecycle_state');
        if (($startDate && $endDate) || $warehouseId !== null || $warehouseIds !== null || $hasLifecycleCol) {
            $query->join('sales', 'sales.id', '=', 'sale_items.sale_id');
            if ($hasLifecycleCol) {
                $query->where(function ($q) {
                    $q->whereNotIn('sales.lifecycle_state', ['draft', 'pending_approval', 'voided', 'reversed'])
                        ->orWhereNull('sales.lifecycle_state');
                });
            }
            if ($startDate && $endDate) {
                $query->whereBetween('sales.date', [$startDate, $endDate]);
            } else {
                $query->whereYear('sales.date', Carbon::now()->year);
            }
            if ($warehouseId !== null) {
                $query->where('sales.warehouse_id', $warehouseId);
            } elseif ($warehouseIds !== null) {
                $query->whereIn('sales.warehouse_id', $warehouseIds);
            }
        } else {
            $year = Carbon::now()->year;
            $query->whereYear('sale_items.created_at', $year);
        }

        $topSellings = $query
            ->selectRaw('products.*, COALESCE(sum(sale_items.sub_total),0) grand_total')
            ->selectRaw('products.*, COALESCE(sum(sale_items.quantity),0) total_quantity')
            ->groupBy('products.id')
            ->orderBy('total_quantity', 'desc')
            ->take(5)
            ->get();
        $data = [];
        foreach ($topSellings as $topSelling) {
            $data['name'][] = $topSelling->name;
            $data['total_quantity'][] = $topSelling->total_quantity;
        }

        return $this->sendResponse($data, 'Yearly TopSelling Products Retrieved Successfully');
    }

    public function getTopCustomer(Request $request): JsonResponse
    {
        [$startDate, $endDate] = $this->resolveValidatedDateRange($request, null, null);
        $warehouseId = $this->resolveValidatedWarehouseId($request);
        $warehouseIds = $warehouseId === null ? $this->resolveAuthorizedWarehouseIds() : null;

        $query = Customer::withoutGlobalScope('tenant')
            ->where('customers.tenant_id', Auth::user()->tenant_id)
            ->leftJoin('sales', 'customers.id', '=', 'sales.customer_id');

        if (Schema::hasColumn('sales', 'lifecycle_state')) {
            $query->where(function ($q) {
                $q->whereNotIn('sales.lifecycle_state', ['draft', 'pending_approval', 'voided', 'reversed'])
                    ->orWhereNull('sales.lifecycle_state');
            });
        }

        if ($startDate && $endDate) {
            $query->whereBetween('sales.date', [$startDate, $endDate]);
        } else {
            $month = Carbon::now()->month;
            $query->whereMonth('sales.date', $month);
        }

        if ($warehouseId !== null) {
            $query->where('sales.warehouse_id', $warehouseId);
        } elseif ($warehouseIds !== null) {
            $query->whereIn('sales.warehouse_id', $warehouseIds);
        }

        $topCustomers = $query
            ->select('customers.*', DB::raw('sum(sales.grand_total) as grand_total'))
            ->groupBy('customers.id')
            ->orderBy('grand_total', 'desc')
            ->latest()
            ->take(5)
            ->get();
        $data = [];
        foreach ($topCustomers as $topCustomer) {
            $data['name'][] = $topCustomer->name;
            $data['grand_total'][] = (float) $topCustomer->grand_total;
        }

        return $this->sendResponse($data, 'Top Customers Retrieved Successfully');
    }

    public function stockAlerts(Request $request): JsonResponse
    {
        $warehouseId = $this->resolveValidatedWarehouseId($request);
        $warehouseIds = $warehouseId === null ? $this->resolveAuthorizedWarehouseIds() : null;

        $manageStocks = ManageStock::with(['warehouse', 'product.media', 'product.mainProduct.media'])
            ->where('alert', true)
            ->when($warehouseId !== null, fn ($q) => $q->where('warehouse_id', $warehouseId))
            ->when($warehouseId === null && $warehouseIds !== null, fn ($q) => $q->whereIn('warehouse_id', $warehouseIds))
            ->limit(10)
            ->latest()
            ->get();

        $unitIds = $manageStocks
            ->pluck('product.product_unit')
            ->filter()
            ->unique()
            ->values();
        $unitNames = $unitIds->isNotEmpty()
            ? BaseUnit::whereIn('id', $unitIds)->pluck('name', 'id')
            : collect();

        $canViewCost = Product::canViewProductCost(Auth::user());
        $productResponse = [];
        foreach ($manageStocks as $stock) {
            $product = $stock->product;
            if (!empty($product)) {
                if (! $canViewCost) {
                    $product->makeHidden(['product_cost']);
                }
                $stock->unsetRelation('product');
                $stock['product_unit_name'] = $unitNames->get($product->product_unit);
                $product->stock = $stock;
                $productResponse[] = $product;
            }
        }

        return $this->sendResponse($productResponse, 'Stocks retrieved successfully');
    }
}
