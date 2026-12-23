<?php

namespace App\Services\Reporting;

use App\Models\Sale;
use App\Models\SaleReturn;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Shared filter and summary aggregation service for Sales Report listing and exports.
 */
class SalesReportQueryService
{
    /**
     * Apply consistent search, date-range, warehouse, customer, status, and payment filters to a Sale query.
     */
    public static function applyFilters(Builder $query, Request $request): Builder
    {
        $filterParam = $request->input('filter');
        $rawSearch = is_array($filterParam)
            ? ($filterParam['search'] ?? '')
            : ($request->input('search') ?? '');
        $search = trim((string) $rawSearch);

        if ($search !== '') {
            $query->where(function (Builder $q) use ($search) {
                $q->where('sales.reference_code', 'LIKE', "%{$search}%")
                    ->orWhereHas('customer', function (Builder $sub) use ($search) {
                        $sub->where('name', 'LIKE', "%{$search}%");
                    })
                    ->orWhereHas('warehouse', function (Builder $sub) use ($search) {
                        $sub->where('name', 'LIKE', "%{$search}%");
                    })
                    ->orWhereHas('saleItems.product', function (Builder $sub) use ($search) {
                        $sub->where('name', 'LIKE', "%{$search}%")
                            ->orWhere('code', 'LIKE', "%{$search}%");
                    });
            });
        }

        $startDate = self::normalizeDate($request->get('start_date'));
        $endDate = self::normalizeDate($request->get('end_date'));

        if ($startDate && $endDate) {
            $query->whereBetween('sales.date', [$startDate, $endDate]);
        } elseif ($startDate) {
            $query->whereDate('sales.date', '>=', $startDate);
        } elseif ($endDate) {
            $query->whereDate('sales.date', '<=', $endDate);
        }

        if ($warehouseId = self::normalizeFilterValue($request->get('warehouse_id'))) {
            $query->where('sales.warehouse_id', $warehouseId);
        }

        if ($customerId = self::normalizeFilterValue($request->get('customer_id'))) {
            $query->where('sales.customer_id', $customerId);
        }

        if ($status = self::normalizeFilterValue($request->get('status'))) {
            $query->where('sales.status', $status);
        }

        if ($paymentStatus = self::normalizeFilterValue($request->get('payment_status'))) {
            $query->where('sales.payment_status', $paymentStatus);
        }

        if ($paymentType = self::normalizeFilterValue($request->get('payment_type'))) {
            $query->where('sales.payment_type', $paymentType);
        }

        if (\Illuminate\Support\Facades\Schema::hasColumn('sales', 'lifecycle_state')) {
            $lf = strtolower(trim((string) $request->get('lifecycle_filter', '')));
            if (in_array($lf, ['voided', 'reversed', 'draft', 'pending_approval'], true)) {
                $query->where('sales.lifecycle_state', $lf);
            } elseif (in_array($lf, ['posted', 'active'], true)) {
                $query->where(function (Builder $q) {
                    $q->whereNotIn('sales.lifecycle_state', ['draft', 'pending_approval', 'voided', 'reversed'])
                        ->orWhereNull('sales.lifecycle_state');
                });
            }
        }

        return $query;
    }

    /**
     * Apply safe, allowlisted sorting matching SaleRepository defaults.
     */
    public static function applySorting(Builder $query, Request $request): Builder
    {
        $sort = trim((string) $request->get('sort', '-created_at'));
        if ($sort === '') {
            $sort = '-created_at';
        }

        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';
        $field = ltrim($sort, '-');

        $allowed = [
            'id' => 'sales.id',
            'date' => 'sales.date',
            'grand_total' => 'sales.grand_total',
            'paid_amount' => 'sales.paid_amount',
            'created_at' => 'sales.created_at',
            'reference_code' => 'sales.reference_code',
        ];

        $column = $allowed[$field] ?? 'sales.created_at';

        return $query->orderBy($column, $direction)->orderBy('sales.id', 'desc');
    }

    /**
     * Compute aggregate sales and return totals across the entire filtered dataset.
     */
    public static function computeSummary(Request $request): array
    {
        $salesQuery = self::applyFilters(Sale::query(), $request);
        $lf = strtolower(trim((string) $request->get('lifecycle_filter', '')));
        if (\Illuminate\Support\Facades\Schema::hasColumn('sales', 'lifecycle_state') && ! in_array($lf, ['voided', 'reversed', 'all'], true)) {
            $salesQuery->where(function (Builder $q) {
                $q->whereNotIn('sales.lifecycle_state', ['draft', 'pending_approval', 'voided', 'reversed'])
                    ->orWhereNull('sales.lifecycle_state');
            });
        }

        $paymentTotalsSub = DB::table('sales_payments')
            ->selectRaw('sale_id, SUM(amount) AS paid_sum')
            ->groupBy('sale_id');

        $agg = (clone $salesQuery)
            ->leftJoinSub($paymentTotalsSub, 'sp', function ($join) {
                $join->on('sp.sale_id', '=', 'sales.id');
            })
            ->selectRaw('COUNT(sales.id) AS sales_count')
            ->selectRaw('COALESCE(SUM(COALESCE(sales.grand_total, 0)), 0) AS total_grand_total')
            ->selectRaw('COALESCE(SUM(COALESCE(sp.paid_sum, sales.paid_amount, 0)), 0) AS total_paid_amount')
            ->selectRaw('COALESCE(SUM(GREATEST(COALESCE(sales.grand_total, 0) - COALESCE(sp.paid_sum, sales.paid_amount, 0), 0)), 0) AS total_due_amount')
            ->selectRaw('COALESCE(SUM(COALESCE(sales.discount, 0)), 0) AS total_discount')
            ->selectRaw('COALESCE(SUM(COALESCE(sales.tax_amount, 0)), 0) AS total_tax_amount')
            ->first();

        $returnsQuery = SaleReturn::query();
        if (\Illuminate\Support\Facades\Schema::hasColumn('sales_return', 'lifecycle_state') && ! in_array($lf, ['voided', 'reversed', 'all'], true)) {
            $returnsQuery->where(function (Builder $q) {
                $q->whereNotIn('sales_return.lifecycle_state', ['draft', 'pending_approval', 'voided', 'reversed'])
                    ->orWhereNull('sales_return.lifecycle_state');
            });
        }
        $filterParam = $request->input('filter');
        $rawSearch = is_array($filterParam)
            ? ($filterParam['search'] ?? '')
            : ($request->input('search') ?? '');
        $hasSaleOnlyFilter = trim((string) $rawSearch) !== ''
            || self::normalizeFilterValue($request->get('status')) !== null
            || self::normalizeFilterValue($request->get('payment_status')) !== null
            || self::normalizeFilterValue($request->get('payment_type')) !== null;

        if ($hasSaleOnlyFilter) {
            $returnsQuery->whereIn('sales_return.sale_id', (clone $salesQuery)->select('sales.id'));
        } else {
            $startDate = self::normalizeDate($request->get('start_date'));
            $endDate = self::normalizeDate($request->get('end_date'));
            if ($startDate && $endDate) {
                $returnsQuery->whereBetween('sales_return.date', [$startDate, $endDate]);
            } elseif ($startDate) {
                $returnsQuery->whereDate('sales_return.date', '>=', $startDate);
            } elseif ($endDate) {
                $returnsQuery->whereDate('sales_return.date', '<=', $endDate);
            }

            if ($warehouseId = self::normalizeFilterValue($request->get('warehouse_id'))) {
                $returnsQuery->where('sales_return.warehouse_id', $warehouseId);
            }

            if ($customerId = self::normalizeFilterValue($request->get('customer_id'))) {
                $returnsQuery->where('sales_return.customer_id', $customerId);
            }
        }

        $returnsAgg = $returnsQuery
            ->selectRaw('COUNT(sales_return.id) AS returns_count')
            ->selectRaw('COALESCE(SUM(COALESCE(sales_return.grand_total, 0)), 0) AS total_return_amount')
            ->first();

        $grandTotal = round((float) ($agg->total_grand_total ?? 0), 2);
        $paidAmount = round((float) ($agg->total_paid_amount ?? 0), 2);
        $dueAmount = round((float) ($agg->total_due_amount ?? 0), 2);
        $discount = round((float) ($agg->total_discount ?? 0), 2);
        $taxAmount = round((float) ($agg->total_tax_amount ?? 0), 2);
        $returnAmount = round((float) ($returnsAgg->total_return_amount ?? 0), 2);

        return [
            'sales_count' => (int) ($agg->sales_count ?? 0),
            'grand_total' => $grandTotal,
            'paid_amount' => $paidAmount,
            'due_amount' => $dueAmount,
            'discount' => $discount,
            'tax_amount' => $taxAmount,
            'returns_count' => (int) ($returnsAgg->returns_count ?? 0),
            'return_amount' => $returnAmount,
            'net_sales_total' => round($grandTotal - $returnAmount, 2),
        ];
    }

    public static function normalizeFilterValue($value): ?string
    {
        if ($value === null || $value === '' || $value === false) {
            return null;
        }
        $str = trim((string) $value);
        if ($str === '' || in_array(strtolower($str), ['null', 'undefined', 'all', '0'], true)) {
            return null;
        }

        return $str;
    }

    public static function normalizeDate($value): ?string
    {
        $str = self::normalizeFilterValue($value);
        if ($str === null) {
            return null;
        }

        try {
            return Carbon::parse($str)->toDateString();
        } catch (\Throwable $e) {
            return null;
        }
    }
}
