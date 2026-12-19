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
use Illuminate\Support\Facades\Schema;

/**
 * Centralized profit & loss calculation service.
 *
 * Ensures consistent gross profit and net profit formulas across
 * Profit & Loss reports, Dashboard summaries, and Invoice-level queries.
 */
class ProfitCalculationService
{
    public function getProfitLossSummary(string $startDate, string $endDate, ?int $warehouseId = null): array
    {
        $salesQuery = Sale::whereBetween('date', [$startDate, $endDate]);
        $purchaseReturnQuery = PurchaseReturn::whereHas('warehouse')->whereBetween('date', [$startDate, $endDate]);
        $purchaseQuery = Purchase::whereHas('warehouse')->whereBetween('date', [$startDate, $endDate]);
        $saleReturnQuery = SaleReturn::whereHas('warehouse')->whereBetween('date', [$startDate, $endDate]);
        $expenseQuery = Expense::whereHas('warehouse')->whereBetween('date', [$startDate, $endDate]);
        $salesPaymentQuery = SalesPayment::whereHas('sale')->whereBetween('payment_date', [$startDate, $endDate]);

        if ($warehouseId !== null) {
            $salesQuery->where('warehouse_id', $warehouseId);
            $purchaseReturnQuery->where('warehouse_id', $warehouseId);
            $purchaseQuery->where('warehouse_id', $warehouseId);
            $saleReturnQuery->where('warehouse_id', $warehouseId);
            $expenseQuery->where('warehouse_id', $warehouseId);
            $salesPaymentQuery->whereHas('sale', fn ($q) => $q->where('warehouse_id', $warehouseId));
        }

        $salesTotal = (float) $salesQuery->sum('grand_total');
        $purchaseReturnsTotal = (float) $purchaseReturnQuery->sum('grand_total');
        $purchasesTotal = (float) $purchaseQuery->sum('grand_total') - $purchaseReturnsTotal;
        $saleReturnsTotal = (float) $saleReturnQuery->sum('grand_total');
        $expensesTotal = (float) $expenseQuery->sum('amount');
        $salesPaymentAmount = (float) $salesPaymentQuery->sum('amount');

        $revenue = $salesTotal - $saleReturnsTotal;
        $paymentsReceived = $salesPaymentAmount + $purchaseReturnsTotal;

        $sales = (clone $salesQuery)->with('saleItems.product')->get();

        $soldProductCost = 0.0;
        $actualProductCost = 0.0;
        $estimatedProductCost = 0.0;
        $actualCostItemCount = 0;
        $estimatedCostItemCount = 0;
        $missingCostItemCount = 0;

        foreach ($sales as $sale) {
            foreach ($sale->saleItems as $saleItem) {
                $qty = (float) ($saleItem->quantity ?? 0);
                if ($saleItem->product_cost !== null) {
                    $lineCost = ((float) $saleItem->product_cost) * $qty;
                    $actualProductCost += $lineCost;
                    $actualCostItemCount++;
                    $soldProductCost += $lineCost;
                } elseif ($saleItem->product && $saleItem->product->product_cost !== null) {
                    $masterCost = (float) $saleItem->product->product_cost;
                    $lineCost = $masterCost * $qty;
                    $estimatedProductCost += $lineCost;
                    $estimatedCostItemCount++;
                    $soldProductCost += $lineCost;
                    if ($masterCost <= 0.0) {
                        $missingCostItemCount++;
                    }
                } else {
                    $missingCostItemCount++;
                }
            }
        }

        // Sale returns: match return date (not original sale date) and RECEIVED returns only for inventory COGS reversal.
        $hasReturnCostCol = Schema::hasColumn('sale_return_items', 'product_cost');
        $returnSelectCols = [
            'sale_return_items.quantity',
            'sale_return_items.product_id',
            'sales_return.sale_id as orig_sale_id',
        ];
        if ($hasReturnCostCol) {
            $returnSelectCols[] = 'sale_return_items.product_cost as return_item_cost';
        }

        $returnItemsQuery = SaleReturnItem::join('sales_return', 'sales_return.id', '=', 'sale_return_items.sale_return_id')
            ->whereHas('saleReturn', function ($q) use ($warehouseId) {
                $q->whereHas('warehouse');
                if ($warehouseId !== null) {
                    $q->where('warehouse_id', $warehouseId);
                }
            })
            ->whereBetween('sales_return.date', [$startDate, $endDate])
            ->where('sales_return.status', SaleReturn::RECEIVED)
            ->select($returnSelectCols)
            ->with('product');

        $allSaleReturnsItems = $returnItemsQuery->get();

        // Preload original sale_items costs keyed by "sale_id:product_id" for historical return cost lookup
        $origSaleIds = $allSaleReturnsItems->pluck('orig_sale_id')->filter()->unique()->values()->all();
        $origSaleCostMap = [];
        if (! empty($origSaleIds)) {
            $origSaleItems = SaleItem::whereIn('sale_id', $origSaleIds)
                ->get(['sale_id', 'product_id', 'product_cost', 'quantity']);
            $grouped = [];
            foreach ($origSaleItems as $osi) {
                if ($osi->product_cost === null) {
                    continue;
                }
                $key = $osi->sale_id . ':' . $osi->product_id;
                $q = max(0.0, (float) $osi->quantity);
                if (! isset($grouped[$key])) {
                    $grouped[$key] = ['cost' => 0.0, 'qty' => 0.0];
                }
                $grouped[$key]['cost'] += ((float) $osi->product_cost) * $q;
                $grouped[$key]['qty'] += $q;
            }
            foreach ($grouped as $key => $agg) {
                if ($agg['qty'] > 0.0) {
                    $origSaleCostMap[$key] = $agg['cost'] / $agg['qty'];
                }
            }
        }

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
                } elseif ($returnItem->product && $returnItem->product->product_cost !== null) {
                    $unitCost = (float) $returnItem->product->product_cost;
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
            'cost_source' => $costSource,
            'gross_profit' => $grossProfit,
            'net_profit' => $netProfit,
        ];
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

        $returns = SaleReturn::where('sale_id', $sale->id)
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
