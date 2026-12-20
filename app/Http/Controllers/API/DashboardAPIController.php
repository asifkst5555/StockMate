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
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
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
     * Resolve and authorize optional warehouse_id query parameter strictly within active tenant scope.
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
        $exists = Warehouse::whereKey($warehouseId)->exists();
        if (! $exists) {
            throw new AccessDeniedHttpException('You are not authorized to access data for this warehouse.');
        }

        return $warehouseId;
    }

    public function getPurchaseSalesCounts(Request $request): JsonResponse
    {
        $todayStr = Carbon::today()->toDateString();
        [$startDate, $endDate] = $this->resolveValidatedDateRange($request, $todayStr, $todayStr);
        $warehouseId = $this->resolveValidatedWarehouseId($request);

        $tenantKey = Auth::hasUser() ? (string) (Auth::user()->tenant_id ?? 'global') : 'global';
        $ver = ProfitCalculationService::getCacheVersion($tenantKey);
        $canProfit = $this->canViewProfitMetrics();
        $whKey = $warehouseId !== null ? (string) $warehouseId : 'all';
        $cacheKey = "dash_today:v{$ver}:t:{$tenantKey}:w:{$whKey}:{$startDate}:{$endDate}:p:" . ($canProfit ? '1' : '0');

        $data = Cache::remember($cacheKey, self::CACHE_TTL_SECONDS, function () use ($startDate, $endDate, $warehouseId, $canProfit) {
            $summary = app(ProfitCalculationService::class)->getProfitLossSummary($startDate, $endDate, $warehouseId);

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

        $profitStart = $startDate ?: '1970-01-01';
        $profitEnd = $endDate ?: Carbon::now()->toDateString();

        $tenantKey = Auth::hasUser() ? (string) (Auth::user()->tenant_id ?? 'global') : 'global';
        $ver = ProfitCalculationService::getCacheVersion($tenantKey);
        $canProfit = $this->canViewProfitMetrics();
        $whKey = $warehouseId !== null ? (string) $warehouseId : 'all';
        $cacheKey = "dash_all:v{$ver}:t:{$tenantKey}:w:{$whKey}:{$profitStart}:{$profitEnd}:p:" . ($canProfit ? '1' : '0');

        $data = Cache::remember($cacheKey, self::CACHE_TTL_SECONDS, function () use ($profitStart, $profitEnd, $warehouseId, $canProfit, $startDate, $endDate) {
            $summary = app(ProfitCalculationService::class)->getProfitLossSummary($profitStart, $profitEnd, $warehouseId);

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

        $rawGroup = strtolower(trim((string) $request->query('group_by', 'auto')));
        if (! in_array($rawGroup, ['auto', 'daily', 'weekly', 'monthly'], true)) {
            throw new UnprocessableEntityHttpException('Invalid group_by value. Allowed values: auto, daily, weekly, monthly.');
        }

        $data = app(ProfitCalculationService::class)->getProfitabilityChartSeries(
            $startDate,
            $endDate,
            $warehouseId,
            $rawGroup
        );
        $data['warehouse_id'] = $warehouseId;

        return $this->sendResponse($data, 'Profitability analytics retrieved successfully');
    }

    public function getRecentSales(): SaleCollection
    {
        $recentSales = Sale::with([
            'user',
            'customer',
            'warehouse',
            'saleItems',
            'payments',
        ])->latest()->take(5)->get();
        SaleResource::usingWithCollection();

        return new SaleCollection($recentSales);
    }

    public function getTopSellingProducts(): JsonResponse
    {
        $month = Carbon::now()->month;
        $year = Carbon::now()->year;
        $topSellings = Product::leftJoin('sale_items', 'products.id', '=', 'sale_items.product_id')
            ->whereMonth('sale_items.created_at', $month)
            ->whereYear('sale_items.created_at', $year)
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

    public function getWeekSalePurchases(): JsonResponse
    {
        $count = 7;
        $days = [];
        $date = Carbon::tomorrow();
        for ($i = 0; $i < $count; $i++) {
            $days[] = $date->subDay()->format('Y-m-d');
        }
        $day['days'] = array_reverse($days);
        $sales = Sale::whereBetween('date', [$day['days'][0], $day['days'][6]])
            ->orderBy('date', 'desc')
            ->groupBy('date')
            ->get([
                DB::raw('DATE_FORMAT(date,"%Y-%m-%d") as week'),
                DB::raw('SUM(grand_total) as grand_total'),
            ])->keyBy('week');
        $period = CarbonPeriod::create($day['days'][0], $day['days'][6]);
        $data['dates'] = array_map(function ($datePeriod) {
            return $datePeriod->format('Y-m-d');
        }, iterator_to_array($period));

        $data['sales'] = array_map(function ($datePeriod) use ($sales) {
            $week = $datePeriod->format('Y-m-d');

            return $sales->has($week) ? $sales->get($week)->grand_total : 0;
        }, iterator_to_array($period));

        $purchases = Purchase::whereHas('warehouse')->whereBetween('date', [$day['days'][0], $day['days'][6]])
            ->orderBy('date', 'desc')
            ->groupBy('date')
            ->get([
                DB::raw('DATE_FORMAT(date,"%Y-%m-%d") as week'),
                DB::raw('SUM(grand_total) as grand_total'),
            ])->keyBy('week');
        $data['purchases'] = array_map(function ($datePeriod) use ($purchases) {
            $week = $datePeriod->format('Y-m-d');

            return $purchases->has($week) ? $purchases->get($week)->grand_total : 0;
        }, iterator_to_array($period));

        return $this->sendResponse($data, 'Week of Sales Purchase Retrieved Successfully');
    }

    public function getYearlyTopSelling(): JsonResponse
    {
        $year = Carbon::now()->year;
        $topSellings = Product::leftJoin('sale_items', 'products.id', '=', 'sale_items.product_id')
            ->whereYear('sale_items.created_at', $year)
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

    public function getTopCustomer(): JsonResponse
    {
        $month = Carbon::now()->month;
        $topCustomers = Customer::withoutGlobalScope('tenant')
            ->where('customers.tenant_id', Auth::user()->tenant_id)
            ->leftJoin('sales', 'customers.id', '=', 'sales.customer_id')
            ->whereMonth('sales.date', $month)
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

    public function stockAlerts(): JsonResponse
    {
        $manageStocks = ManageStock::with(['warehouse', 'product.media', 'product.mainProduct.media'])
            ->where('alert', true)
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
