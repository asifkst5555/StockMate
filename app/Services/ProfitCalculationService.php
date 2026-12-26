<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\Purchase;
use App\Models\PurchaseReturn;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleReturn;
use App\Models\SaleReturnItem;
use App\Models\SalesPayment;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Centralized Profit & Loss and Profitability Time-Series Service.
 *
 * Financial Single Source of Truth across Dashboard KPIs, Charts, Profit & Loss
 * Report, and Invoice-level profitability summaries.
 *
 * Accounting conventions preserved:
 *  - Gross Sales (`sales`): SUM(sales.grand_total) after item discounts/taxes, order discount, order tax & shipping.
 *  - Sales Returns (`sale_returns`): SUM(sales_return.grand_total) on sales_return.date.
 *  - Net Sales (`Revenue`): Gross Sales - Sales Returns.
 *  - COGS (`product_cost`): Historical FIFO/snapshot `sale_items.product_cost * qty` (plus clearly flagged legacy fallback when snapshot is NULL) minus returned `sale_return_items` historical cost for `SaleReturn::RECEIVED` returns.
 *  - Gross Profit (`gross_profit`): Net Sales - Net COGS.
 *  - Operating Expenses (`expenses`): SUM(expenses.amount).
 *  - Net Profit (`net_profit`): Gross Profit - Operating Expenses.
 *  - Purchases (`purchases`): SUM(purchases.grand_total) - SUM(purchases_return.grand_total) (kept strictly separate from COGS).
 *  - Cash Received (`payments_received`): SUM(sales_payments.amount) + SUM(purchases_return.grand_total) (never substitutes for sales revenue).
 */
class ProfitCalculationService
{
    private const CACHE_TTL_SECONDS = 300;

    public static function cacheVersionKey(?string $tenantId): string
    {
        return 'profit_cache_ver:' . ($tenantId ?: 'global');
    }

    public static function getCacheVersion(?string $tenantId): int
    {
        try {
            return (int) Cache::get(self::cacheVersionKey($tenantId), 1);
        } catch (\Throwable $e) {
            return 1;
        }
    }

    public static function invalidateCacheForTenant(?string $tenantId): void
    {
        try {
            $key = self::cacheVersionKey($tenantId);
            $next = self::getCacheVersion($tenantId) + 1;
            Cache::forever($key, $next);
        } catch (\Throwable $e) {
            // Cache backend unavailability must never break core financial transactions.
        }
    }

    public function getProfitLossSummary(
        string $startDate,
        string $endDate,
        ?int $warehouseId = null,
        ?array $warehouseIds = null
    ): array
    {
        $start = Carbon::parse($startDate)->toDateString();
        $end = Carbon::parse($endDate)->toDateString();

        $tenantKey = Auth::hasUser() ? (string) (Auth::user()->tenant_id ?? 'global') : 'global';
        $ver = self::getCacheVersion($tenantKey);
        $warehouseIds = $warehouseIds !== null
            ? array_values(array_unique(array_map('intval', $warehouseIds)))
            : null;
        if ($warehouseIds !== null) {
            sort($warehouseIds);
        }
        $whKey = $warehouseId !== null
            ? (string) $warehouseId
            : ($warehouseIds !== null ? 'authorized-' . sha1(implode(',', $warehouseIds)) : 'all');
        $cacheKey = "profit_summary:v{$ver}:t:{$tenantKey}:w:{$whKey}:{$start}:{$end}";

        return Cache::remember($cacheKey, self::CACHE_TTL_SECONDS, function () use ($start, $end, $warehouseId, $warehouseIds) {
            return $this->computeProfitLossSummary($start, $end, $warehouseId, $warehouseIds);
        });
    }

    /**
     * Build profitability time-series & period totals for Dashboard analytics.
     *
     * @return array{
     *   group_by: string,
     *   start_date: string,
     *   end_date: string,
     *   series: array<int, array<string, mixed>>,
     *   totals: array<string, mixed>,
     *   has_missing_cost: bool,
     *   has_estimated_cost: bool,
     *   missing_cost_item_count: int,
     *   cost_source: string
     * }
     */
    public function getProfitabilityChartSeries(
        string $startDate,
        string $endDate,
        ?int $warehouseId = null,
        string $groupBy = 'auto',
        ?array $warehouseIds = null
    ): array {
        $start = Carbon::parse($startDate)->toDateString();
        $end = Carbon::parse($endDate)->toDateString();

        $resolvedGroup = $this->resolveGroupBy($start, $end, $groupBy);

        $tenantKey = Auth::hasUser() ? (string) (Auth::user()->tenant_id ?? 'global') : 'global';
        $ver = self::getCacheVersion($tenantKey);
        $warehouseIds = $warehouseIds !== null
            ? array_values(array_unique(array_map('intval', $warehouseIds)))
            : null;
        if ($warehouseIds !== null) {
            sort($warehouseIds);
        }
        $whKey = $warehouseId !== null
            ? (string) $warehouseId
            : ($warehouseIds !== null ? 'authorized-' . sha1(implode(',', $warehouseIds)) : 'all');
        $cacheKey = "profit_chart:v{$ver}:t:{$tenantKey}:w:{$whKey}:{$start}:{$end}:{$resolvedGroup}";

        return Cache::remember($cacheKey, self::CACHE_TTL_SECONDS, function () use ($start, $end, $warehouseId, $warehouseIds, $resolvedGroup) {
            return $this->computeProfitabilityChartSeries($start, $end, $warehouseId, $warehouseIds, $resolvedGroup);
        });
    }

    private function resolveGroupBy(string $start, string $end, string $groupBy): string
    {
        $normalized = strtolower(trim($groupBy));
        if (in_array($normalized, ['daily', 'weekly', 'monthly'], true)) {
            return $normalized;
        }

        $days = Carbon::parse($start)->diffInDays(Carbon::parse($end)) + 1;
        if ($days <= 31) {
            return 'daily';
        }
        if ($days <= 120) {
            return 'weekly';
        }

        return 'monthly';
    }

    private function applyActiveLifecycleFilter($query, string $table)
    {
        if (! Schema::hasColumn($table, 'lifecycle_state')) {
            return $query;
        }

        return $query->where(function ($q) use ($table) {
            $q->whereNotIn($table . '.lifecycle_state', ['draft', 'pending_approval', 'voided', 'reversed'])
                ->orWhereNull($table . '.lifecycle_state');
        });
    }

    private function applyWarehouseFilter($query, ?int $warehouseId, ?array $warehouseIds, string $column)
    {
        if ($warehouseId !== null) {
            return $query->where($column, $warehouseId);
        }
        if ($warehouseIds !== null) {
            return $query->whereIn($column, $warehouseIds);
        }

        return $query;
    }

    private function applyDateRange($query, string $column, string $startDate, string $endDate)
    {
        return $query->whereDate($column, '>=', $startDate)
            ->whereDate($column, '<=', $endDate);
    }

    private function computeProfitLossSummary(
        string $startDate,
        string $endDate,
        ?int $warehouseId = null,
        ?array $warehouseIds = null
    ): array
    {
        $salesQuery = $this->applyActiveLifecycleFilter(
            $this->applyDateRange(Sale::query(), 'date', $startDate, $endDate),
            'sales'
        );
        $purchaseReturnQuery = $this->applyActiveLifecycleFilter(
            $this->applyDateRange(PurchaseReturn::whereHas('warehouse'), 'date', $startDate, $endDate),
            'purchases_return'
        );
        $purchaseQuery = $this->applyActiveLifecycleFilter(
            $this->applyDateRange(Purchase::whereHas('warehouse'), 'date', $startDate, $endDate),
            'purchases'
        );
        $saleReturnQuery = $this->applyActiveLifecycleFilter(
            $this->applyDateRange(SaleReturn::whereHas('warehouse'), 'date', $startDate, $endDate),
            'sales_return'
        );
        $expenseQuery = $this->applyActiveLifecycleFilter(
            $this->applyDateRange(Expense::query(), 'date', $startDate, $endDate),
            'expenses'
        );
        $salesPaymentQuery = SalesPayment::whereHas('sale', function ($q) use ($warehouseId, $warehouseIds) {
            $this->applyActiveLifecycleFilter($q, 'sales');
            $this->applyWarehouseFilter($q, $warehouseId, $warehouseIds, 'warehouse_id');
        });
        $this->applyDateRange($salesPaymentQuery, 'payment_date', $startDate, $endDate);

        $this->applyWarehouseFilter($salesQuery, $warehouseId, $warehouseIds, 'warehouse_id');
        $this->applyWarehouseFilter($purchaseReturnQuery, $warehouseId, $warehouseIds, 'warehouse_id');
        $this->applyWarehouseFilter($purchaseQuery, $warehouseId, $warehouseIds, 'warehouse_id');
        $this->applyWarehouseFilter($saleReturnQuery, $warehouseId, $warehouseIds, 'warehouse_id');
        $this->applyWarehouseFilter($expenseQuery, $warehouseId, $warehouseIds, 'warehouse_id');

        $salesTotal = (float) $salesQuery->sum('grand_total');
        $purchaseReturnsTotal = (float) $purchaseReturnQuery->sum('grand_total');
        $purchasesTotal = (float) $purchaseQuery->sum('grand_total') - $purchaseReturnsTotal;
        $saleReturnsTotal = (float) $saleReturnQuery->sum('grand_total');
        $expensesTotal = (float) $expenseQuery->sum('amount');
        $salesPaymentAmount = (float) $salesPaymentQuery->sum('amount');

        $revenue = $salesTotal - $saleReturnsTotal;
        $paymentsReceived = $salesPaymentAmount + $purchaseReturnsTotal;

        // SQL aggregation for sold COGS (eliminates N+1 Eloquent hydration across large ranges)
        $cogsQuery = $this->applyActiveLifecycleFilter(Sale::query(), 'sales')
            ->join('sale_items', 'sale_items.sale_id', '=', 'sales.id')
            ->leftJoin('products', 'products.id', '=', 'sale_items.product_id');
        $this->applyDateRange($cogsQuery, 'sales.date', $startDate, $endDate);
        $this->applyWarehouseFilter($cogsQuery, $warehouseId, $warehouseIds, 'sales.warehouse_id');
        $cogsRow = $cogsQuery->selectRaw('
                COALESCE(SUM(CASE WHEN sale_items.product_cost IS NOT NULL THEN sale_items.quantity * sale_items.product_cost ELSE 0 END), 0) AS actual_cost,
                COALESCE(SUM(CASE WHEN sale_items.product_cost IS NULL AND products.product_cost IS NOT NULL THEN sale_items.quantity * products.product_cost ELSE 0 END), 0) AS estimated_cost,
                COALESCE(SUM(CASE WHEN sale_items.product_cost IS NOT NULL THEN 1 ELSE 0 END), 0) AS actual_count,
                COALESCE(SUM(CASE WHEN sale_items.product_cost IS NULL AND products.product_cost IS NOT NULL THEN 1 ELSE 0 END), 0) AS estimated_count,
                COALESCE(SUM(CASE WHEN sale_items.product_cost IS NULL AND (products.product_cost IS NULL OR products.product_cost <= 0) THEN 1 ELSE 0 END), 0) AS missing_count
            ')
            ->first();

        $actualProductCost = (float) ($cogsRow->actual_cost ?? 0.0);
        $estimatedProductCost = (float) ($cogsRow->estimated_cost ?? 0.0);
        $actualCostItemCount = (int) ($cogsRow->actual_count ?? 0);
        $estimatedCostItemCount = (int) ($cogsRow->estimated_count ?? 0);
        $missingCostItemCount = (int) ($cogsRow->missing_count ?? 0);
        $soldProductCost = $actualProductCost + $estimatedProductCost;

        // Sale returns: match return date (not original sale date) and RECEIVED returns only for inventory COGS reversal.
        $hasReturnCostCol = Schema::hasColumn('sale_return_items', 'product_cost');
        $returnSelectCols = [
            'sale_return_items.quantity',
            'sale_return_items.product_id',
            'sales_return.sale_id as orig_sale_id',
            'products.product_cost as master_product_cost',
        ];
        if ($hasReturnCostCol) {
            $returnSelectCols[] = 'sale_return_items.product_cost as return_item_cost';
        }

        $returnItemsQuery = $this->applyActiveLifecycleFilter(SaleReturn::query(), 'sales_return')
            ->join('sale_return_items', 'sale_return_items.sale_return_id', '=', 'sales_return.id')
            ->leftJoin('products', 'products.id', '=', 'sale_return_items.product_id')
            ->whereHas('warehouse')
            ->where('sales_return.status', SaleReturn::RECEIVED);
        $this->applyDateRange($returnItemsQuery, 'sales_return.date', $startDate, $endDate);
        $this->applyWarehouseFilter($returnItemsQuery, $warehouseId, $warehouseIds, 'sales_return.warehouse_id');
        $allSaleReturnsItems = $returnItemsQuery->get($returnSelectCols);

        $needOrigLookupSaleIds = $allSaleReturnsItems
            ->filter(fn ($row) => (! $hasReturnCostCol || $row->return_item_cost === null) && ! empty($row->orig_sale_id))
            ->pluck('orig_sale_id')
            ->unique()
            ->values()
            ->all();

        $origSaleCostMap = $this->buildOrigSaleCostMap($needOrigLookupSaleIds);

        $returnedProductCost = 0.0;
        foreach ($allSaleReturnsItems as $returnItem) {
            $qty = (float) ($returnItem->quantity ?? 0);
            $unitCost = null;

            if ($hasReturnCostCol && $returnItem->return_item_cost !== null) {
                $unitCost = (float) $returnItem->return_item_cost;
            } else {
                $origKey = ($returnItem->orig_sale_id ?? '') . ':' . $returnItem->product_id;
                if (isset($origSaleCostMap[$origKey])) {
                    $unitCost = (float) $origSaleCostMap[$origKey];
                } elseif ($returnItem->master_product_cost !== null) {
                    $unitCost = (float) $returnItem->master_product_cost;
                }
            }

            if ($unitCost !== null) {
                $returnedProductCost += ($unitCost * $qty);
            }
        }

        $netProductCost = round($soldProductCost - $returnedProductCost, 2);
        $grossProfit = round($revenue - $netProductCost, 2);
        $netProfit = round($grossProfit - $expensesTotal, 2);

        $costSource = ($actualCostItemCount > 0 && $estimatedCostItemCount > 0)
            ? 'mixed'
            : ($actualCostItemCount > 0 ? 'actual' : ($estimatedCostItemCount > 0 ? 'estimated' : 'none'));

        return [
            'sales' => round($salesTotal, 2),
            'purchase_returns' => round($purchaseReturnsTotal, 2),
            'purchases' => round($purchasesTotal, 2),
            'sale_returns' => round($saleReturnsTotal, 2),
            'expenses' => round($expensesTotal, 2),
            'sales_payment_amount' => round($salesPaymentAmount, 2),
            'Revenue' => round($revenue, 2),
            'payments_received' => round($paymentsReceived, 2),
            'product_cost' => $netProductCost,
            'actual_product_cost' => round($actualProductCost, 2),
            'estimated_product_cost' => round($estimatedProductCost, 2),
            'returned_product_cost' => round($returnedProductCost, 2),
            'actual_cost_item_count' => $actualCostItemCount,
            'estimated_cost_item_count' => $estimatedCostItemCount,
            'missing_cost_item_count' => $missingCostItemCount,
            'has_missing_cost' => $missingCostItemCount > 0,
            'has_estimated_cost' => $estimatedCostItemCount > 0,
            'cost_source' => $costSource,
            'gross_profit' => $grossProfit,
            'net_profit' => $netProfit,
        ];
    }

    private function computeProfitabilityChartSeries(
        string $startDate,
        string $endDate,
        ?int $warehouseId,
        ?array $warehouseIds,
        string $groupBy
    ): array {
        $totals = $this->computeProfitLossSummary($startDate, $endDate, $warehouseId, $warehouseIds);

        // Daily SQL aggregates (100% SQLite & MySQL portable)
        $dailySalesQuery = $this->applyActiveLifecycleFilter(Sale::query(), 'sales');
        $this->applyDateRange($dailySalesQuery, 'date', $startDate, $endDate);
        $this->applyWarehouseFilter($dailySalesQuery, $warehouseId, $warehouseIds, 'warehouse_id');
        $dailySales = $dailySalesQuery->groupBy('date')->get([
                'date',
                DB::raw('COALESCE(SUM(grand_total), 0) AS total_amount'),
            ])
            ->keyBy(fn ($r) => Carbon::parse($r->date)->toDateString());

        $dailyReturnsQuery = $this->applyActiveLifecycleFilter(SaleReturn::query(), 'sales_return')
            ->whereHas('warehouse');
        $this->applyDateRange($dailyReturnsQuery, 'date', $startDate, $endDate);
        $this->applyWarehouseFilter($dailyReturnsQuery, $warehouseId, $warehouseIds, 'warehouse_id');
        $dailyReturns = $dailyReturnsQuery->groupBy('date')->get([
                'date',
                DB::raw('COALESCE(SUM(grand_total), 0) AS total_amount'),
            ])
            ->keyBy(fn ($r) => Carbon::parse($r->date)->toDateString());

        $dailyExpensesQuery = $this->applyActiveLifecycleFilter(Expense::query(), 'expenses');
        $this->applyDateRange($dailyExpensesQuery, 'date', $startDate, $endDate);
        $this->applyWarehouseFilter($dailyExpensesQuery, $warehouseId, $warehouseIds, 'warehouse_id');
        $dailyExpenses = $dailyExpensesQuery->groupBy('date')->get([
                'date',
                DB::raw('COALESCE(SUM(amount), 0) AS total_amount'),
            ])
            ->keyBy(fn ($r) => Carbon::parse($r->date)->toDateString());

        $dailySoldCogsQuery = $this->applyActiveLifecycleFilter(Sale::query(), 'sales')
            ->join('sale_items', 'sale_items.sale_id', '=', 'sales.id')
            ->leftJoin('products', 'products.id', '=', 'sale_items.product_id');
        $this->applyDateRange($dailySoldCogsQuery, 'sales.date', $startDate, $endDate);
        $this->applyWarehouseFilter($dailySoldCogsQuery, $warehouseId, $warehouseIds, 'sales.warehouse_id');
        $dailySoldCogs = $dailySoldCogsQuery->groupBy('sales.date')->get([
                'sales.date as tx_date',
                DB::raw('COALESCE(SUM(CASE WHEN sale_items.product_cost IS NOT NULL THEN sale_items.quantity * sale_items.product_cost WHEN products.product_cost IS NOT NULL THEN sale_items.quantity * products.product_cost ELSE 0 END), 0) AS cogs_amount'),
                DB::raw('COALESCE(SUM(CASE WHEN sale_items.product_cost IS NULL AND products.product_cost IS NOT NULL THEN 1 ELSE 0 END), 0) AS estimated_count'),
                DB::raw('COALESCE(SUM(CASE WHEN sale_items.product_cost IS NULL AND (products.product_cost IS NULL OR products.product_cost <= 0) THEN 1 ELSE 0 END), 0) AS missing_count'),
            ])
            ->keyBy(fn ($r) => Carbon::parse($r->tx_date)->toDateString());

        $hasReturnCostCol = Schema::hasColumn('sale_return_items', 'product_cost');
        $retSelectCols = [
            'sales_return.date as tx_date',
            'sale_return_items.quantity',
            'sale_return_items.product_id',
            'sales_return.sale_id as orig_sale_id',
            'products.product_cost as master_product_cost',
        ];
        if ($hasReturnCostCol) {
            $retSelectCols[] = 'sale_return_items.product_cost as return_item_cost';
        }

        $returnCostQuery = $this->applyActiveLifecycleFilter(SaleReturn::query(), 'sales_return')
            ->join('sale_return_items', 'sale_return_items.sale_return_id', '=', 'sales_return.id')
            ->leftJoin('products', 'products.id', '=', 'sale_return_items.product_id')
            ->whereHas('warehouse')
            ->where('sales_return.status', SaleReturn::RECEIVED);
        $this->applyDateRange($returnCostQuery, 'sales_return.date', $startDate, $endDate);
        $this->applyWarehouseFilter($returnCostQuery, $warehouseId, $warehouseIds, 'sales_return.warehouse_id');
        $returnCostRows = $returnCostQuery->get($retSelectCols);

        $needOrigIds = $returnCostRows
            ->filter(fn ($row) => (! $hasReturnCostCol || $row->return_item_cost === null) && ! empty($row->orig_sale_id))
            ->pluck('orig_sale_id')
            ->unique()
            ->values()
            ->all();
        $origCostMap = $this->buildOrigSaleCostMap($needOrigIds);

        $dailyReturnedCogs = [];
        foreach ($returnCostRows as $rItem) {
            $dateStr = Carbon::parse($rItem->tx_date)->toDateString();
            $qty = (float) ($rItem->quantity ?? 0);
            $unitCost = null;
            if ($hasReturnCostCol && $rItem->return_item_cost !== null) {
                $unitCost = (float) $rItem->return_item_cost;
            } else {
                $origKey = ($rItem->orig_sale_id ?? '') . ':' . $rItem->product_id;
                if (isset($origCostMap[$origKey])) {
                    $unitCost = (float) $origCostMap[$origKey];
                } elseif ($rItem->master_product_cost !== null) {
                    $unitCost = (float) $rItem->master_product_cost;
                }
            }
            if ($unitCost !== null) {
                $dailyReturnedCogs[$dateStr] = ($dailyReturnedCogs[$dateStr] ?? 0.0) + ($unitCost * $qty);
            }
        }

        // Build contiguous buckets matching $groupBy
        $buckets = $this->buildPeriodBuckets($startDate, $endDate, $groupBy);
        $period = CarbonPeriod::create($startDate, $endDate);

        foreach ($period as $day) {
            $d = $day->toDateString();
            $bKey = $this->bucketKeyForDate($day, $groupBy);
            if (! isset($buckets[$bKey])) {
                continue;
            }

            $gSales = (float) ($dailySales->get($d)->total_amount ?? 0.0);
            $sRet = (float) ($dailyReturns->get($d)->total_amount ?? 0.0);
            $exp = (float) ($dailyExpenses->get($d)->total_amount ?? 0.0);
            $soldCogs = (float) ($dailySoldCogs->get($d)->cogs_amount ?? 0.0);
            $retCogs = (float) ($dailyReturnedCogs[$d] ?? 0.0);
            $estCount = (int) ($dailySoldCogs->get($d)->estimated_count ?? 0);
            $missCount = (int) ($dailySoldCogs->get($d)->missing_count ?? 0);

            $buckets[$bKey]['gross_sales'] += $gSales;
            $buckets[$bKey]['sale_returns'] += $sRet;
            $buckets[$bKey]['expenses'] += $exp;
            $buckets[$bKey]['sold_cogs'] += $soldCogs;
            $buckets[$bKey]['returned_cogs'] += $retCogs;
            $buckets[$bKey]['estimated_cost_item_count'] += $estCount;
            $buckets[$bKey]['missing_cost_item_count'] += $missCount;
        }

        $series = [];
        foreach ($buckets as $b) {
            $netSales = round($b['gross_sales'] - $b['sale_returns'], 2);
            $cogs = round($b['sold_cogs'] - $b['returned_cogs'], 2);
            $grossProfit = round($netSales - $cogs, 2);
            $expenses = round($b['expenses'], 2);
            $netProfit = round($grossProfit - $expenses, 2);

            $series[] = [
                'label' => $b['label'],
                'period_start' => $b['period_start'],
                'period_end' => $b['period_end'],
                'gross_sales' => round($b['gross_sales'], 2),
                'sale_returns' => round($b['sale_returns'], 2),
                'net_sales' => $netSales,
                'cogs' => $cogs,
                'gross_profit' => $grossProfit,
                'expenses' => $expenses,
                'net_profit' => $netProfit,
                'estimated_cost_item_count' => $b['estimated_cost_item_count'],
                'missing_cost_item_count' => $b['missing_cost_item_count'],
                'has_missing_cost' => $b['missing_cost_item_count'] > 0,
            ];
        }

        return [
            'group_by' => $groupBy,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'series' => $series,
            'totals' => $totals,
            'has_missing_cost' => (bool) ($totals['has_missing_cost'] ?? false),
            'has_estimated_cost' => (bool) ($totals['has_estimated_cost'] ?? false),
            'missing_cost_item_count' => (int) ($totals['missing_cost_item_count'] ?? 0),
            'cost_source' => (string) ($totals['cost_source'] ?? 'none'),
        ];
    }

    private function buildOrigSaleCostMap(array $saleIds): array
    {
        if (empty($saleIds)) {
            return [];
        }

        $rows = SaleItem::whereIn('sale_id', $saleIds)
            ->whereNotNull('product_cost')
            ->get(['sale_id', 'product_id', 'product_cost', 'quantity']);

        $grouped = [];
        foreach ($rows as $osi) {
            $key = $osi->sale_id . ':' . $osi->product_id;
            $q = max(0.0, (float) $osi->quantity);
            if (! isset($grouped[$key])) {
                $grouped[$key] = ['cost' => 0.0, 'qty' => 0.0];
            }
            $grouped[$key]['cost'] += ((float) $osi->product_cost) * $q;
            $grouped[$key]['qty'] += $q;
        }

        $map = [];
        foreach ($grouped as $key => $agg) {
            if ($agg['qty'] > 0.0) {
                $map[$key] = $agg['cost'] / $agg['qty'];
            }
        }

        return $map;
    }

    private function bucketKeyForDate(Carbon $date, string $groupBy): string
    {
        if ($groupBy === 'monthly') {
            return $date->format('Y-m');
        }
        if ($groupBy === 'weekly') {
            return $date->copy()->startOfWeek(Carbon::MONDAY)->format('Y-m-d');
        }

        return $date->toDateString();
    }

    private function buildPeriodBuckets(string $startDate, string $endDate, string $groupBy): array
    {
        $buckets = [];
        $period = CarbonPeriod::create($startDate, $endDate);
        $rangeStart = Carbon::parse($startDate);
        $rangeEnd = Carbon::parse($endDate);

        foreach ($period as $day) {
            $key = $this->bucketKeyForDate($day, $groupBy);
            if (isset($buckets[$key])) {
                continue;
            }

            if ($groupBy === 'monthly') {
                $pStart = max($rangeStart->copy(), $day->copy()->startOfMonth())->toDateString();
                $pEnd = min($rangeEnd->copy(), $day->copy()->endOfMonth())->toDateString();
                $label = $day->format('M Y');
            } elseif ($groupBy === 'weekly') {
                $wStart = $day->copy()->startOfWeek(Carbon::MONDAY);
                $wEnd = $day->copy()->endOfWeek(Carbon::SUNDAY);
                $pStart = max($rangeStart->copy(), $wStart)->toDateString();
                $pEnd = min($rangeEnd->copy(), $wEnd)->toDateString();
                $label = Carbon::parse($pStart)->format('M d') . ' - ' . Carbon::parse($pEnd)->format('M d');
            } else {
                $pStart = $day->toDateString();
                $pEnd = $pStart;
                $label = $day->format('M d');
            }

            $buckets[$key] = [
                'label' => $label,
                'period_start' => $pStart,
                'period_end' => $pEnd,
                'gross_sales' => 0.0,
                'sale_returns' => 0.0,
                'expenses' => 0.0,
                'sold_cogs' => 0.0,
                'returned_cogs' => 0.0,
                'estimated_cost_item_count' => 0,
                'missing_cost_item_count' => 0,
            ];
        }

        return $buckets;
    }

    /**
     * Calculate invoice-level gross profit & COGS for a single Sale (accounting for discounts and RECEIVED returns).
     */
    public function calculateSaleProfit(Sale $sale): array
    {
        $sale->loadMissing(['saleItems.product']);

        $soldCost = 0.0;
        $hasEstimated = false;
        $hasMissing = false;

        foreach ($sale->saleItems as $item) {
            $qty = (float) ($item->quantity ?? 0);
            if ($item->product_cost !== null) {
                $soldCost += ((float) $item->product_cost) * $qty;
            } elseif ($item->product && $item->product->product_cost !== null) {
                $hasEstimated = true;
                $masterCost = (float) $item->product->product_cost;
                $soldCost += $masterCost * $qty;
                if ($masterCost <= 0.0) {
                    $hasMissing = true;
                }
            } else {
                $hasMissing = true;
            }
        }

        $returns = $this->applyActiveLifecycleFilter(SaleReturn::where('sale_id', $sale->id), 'sales_return')
            ->where('status', SaleReturn::RECEIVED)
            ->with('saleReturnItems.product')
            ->get();

        $returnedRevenue = (float) $returns->sum('grand_total');
        $returnedCost = 0.0;
        $hasReturnCostCol = Schema::hasColumn('sale_return_items', 'product_cost');

        foreach ($returns as $ret) {
            foreach ($ret->saleReturnItems as $retItem) {
                $qty = (float) ($retItem->quantity ?? 0);
                if ($hasReturnCostCol && $retItem->product_cost !== null) {
                    $returnedCost += ((float) $retItem->product_cost) * $qty;
                } else {
                    $origItem = $sale->saleItems->firstWhere('product_id', $retItem->product_id);
                    $unitCost = $origItem && $origItem->product_cost !== null
                        ? (float) $origItem->product_cost
                        : (float) ($retItem->product?->product_cost ?? 0.0);
                    $returnedCost += $unitCost * $qty;
                }
            }
        }

        $netRevenue = round((float) ($sale->grand_total ?? 0) - $returnedRevenue, 2);
        $netCost = round($soldCost - $returnedCost, 2);
        $grossProfit = round($netRevenue - $netCost, 2);
        $margin = $netRevenue > 0.0 ? round(($grossProfit / $netRevenue) * 100, 2) : 0.0;

        return [
            'net_revenue' => $netRevenue,
            'product_cost' => $netCost,
            'gross_profit' => $grossProfit,
            'profit_margin' => $margin,
            'has_estimated_cost' => $hasEstimated,
            'has_missing_cost' => $hasMissing,
        ];
    }
}
