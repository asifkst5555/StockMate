<?php

namespace App\Services\Reporting;

use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\Store;
use App\Models\User;
use App\Models\UserStore;
use App\Models\Warehouse;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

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
            self::assertWarehouseStoreAccess(Auth::user(), (int) $warehouseId);
            $query->where('sales.warehouse_id', (int) $warehouseId);
        }

        self::scopeWarehouseQueryByStoreAccess($query, Auth::user(), 'warehouse');

        if ($customerId = self::normalizeFilterValue($request->get('customer_id'))) {
            $query->where('sales.customer_id', $customerId);
        }

        if ($cashierId = self::normalizeFilterValue($request->get('user_id'))) {
            $query->where('sales.user_id', (int) $cashierId);
        }

        if ($shiftId = self::normalizeFilterValue($request->get('shift_id'))) {
            if (\Illuminate\Support\Facades\Schema::hasColumn('sales_payments', 'shift_id')) {
                $query->whereHas('payments', function (Builder $q) use ($shiftId) {
                    $q->where('shift_id', (int) $shiftId);
                });
            }
        }

        if ($terminalId = self::normalizeFilterValue($request->get('terminal_id'))) {
            if (\Illuminate\Support\Facades\Schema::hasColumn('sales_payments', 'shift_id')) {
                $query->whereHas('payments.shift', function (Builder $q) use ($terminalId) {
                    $q->where('terminal_id', (int) $terminalId);
                });
            }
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

        $hasImpactCol = \Illuminate\Support\Facades\Schema::hasColumn('payment_methods', 'drawer_impact_type');
        $hasTenderedCol = \Illuminate\Support\Facades\Schema::hasColumn('sales_payments', 'tendered_amount');
        $hasChangeCol = \Illuminate\Support\Facades\Schema::hasColumn('sales_payments', 'change_amount');
        $hasPayLifecycle = \Illuminate\Support\Facades\Schema::hasColumn('sales_payments', 'lifecycle_state');
        $hasPayEntryType = \Illuminate\Support\Facades\Schema::hasColumn('sales_payments', 'entry_type');

        $isCashExpr = $hasImpactCol
            ? "(pm.drawer_impact_type = 'cash' OR (pm.drawer_impact_type IS NULL AND (LOWER(COALESCE(pm.name, '')) = 'cash' OR sales_payments.payment_type = " . Sale::CASH . ')))'
            : "(LOWER(COALESCE(pm.name, '')) = 'cash' OR sales_payments.payment_type = " . Sale::CASH . ')';

        $isActivePayExpr = '1 = 1';
        if ($hasPayLifecycle && $hasPayEntryType) {
            $isActivePayExpr = "((sales_payments.lifecycle_state IS NULL OR sales_payments.lifecycle_state != 'reversed') AND (sales_payments.entry_type IS NULL OR sales_payments.entry_type != 'reversal'))";
        }

        $tenderedExpr = $hasTenderedCol
            ? 'COALESCE(sales_payments.tendered_amount, sales_payments.received_amount, sales_payments.amount, 0)'
            : 'COALESCE(sales_payments.received_amount, sales_payments.amount, 0)';
        $changeExpr = $hasChangeCol
            ? 'COALESCE(sales_payments.change_amount, 0)'
            : '0';

        $paymentTotalsSub = DB::table('sales_payments')
            ->leftJoin('payment_methods as pm', 'pm.id', '=', 'sales_payments.payment_type')
            ->select('sales_payments.sale_id')
            ->selectRaw('SUM(sales_payments.amount) AS paid_sum')
            ->selectRaw("SUM(CASE WHEN {$isActivePayExpr} AND {$isCashExpr} THEN COALESCE(sales_payments.amount, 0) ELSE 0 END) AS cash_applied_sum")
            ->selectRaw("SUM(CASE WHEN {$isActivePayExpr} AND {$isCashExpr} THEN {$tenderedExpr} ELSE 0 END) AS cash_tendered_sum")
            ->selectRaw("SUM(CASE WHEN {$isActivePayExpr} AND {$isCashExpr} THEN {$changeExpr} ELSE 0 END) AS change_returned_sum")
            ->selectRaw("SUM(CASE WHEN {$isActivePayExpr} AND NOT {$isCashExpr} THEN COALESCE(sales_payments.amount, 0) ELSE 0 END) AS non_cash_sum")
            ->groupBy('sales_payments.sale_id');

        $agg = (clone $salesQuery)
            ->leftJoinSub($paymentTotalsSub, 'sp', function ($join) {
                $join->on('sp.sale_id', '=', 'sales.id');
            })
            ->selectRaw('COUNT(sales.id) AS sales_count')
            ->selectRaw('COALESCE(SUM(COALESCE(sales.grand_total, 0)), 0) AS total_grand_total')
            ->selectRaw('COALESCE(SUM(COALESCE(sp.paid_sum, sales.paid_amount, 0)), 0) AS total_paid_amount')
            ->selectRaw('COALESCE(SUM(COALESCE(sp.cash_applied_sum, 0)), 0) AS total_cash_applied')
            ->selectRaw('COALESCE(SUM(COALESCE(sp.cash_tendered_sum, 0)), 0) AS total_cash_tendered')
            ->selectRaw('COALESCE(SUM(COALESCE(sp.change_returned_sum, 0)), 0) AS total_change_returned')
            ->selectRaw('COALESCE(SUM(COALESCE(sp.non_cash_sum, 0)), 0) AS total_non_cash_amount')
            ->selectRaw('COALESCE(SUM(CASE WHEN (COALESCE(sales.grand_total, 0) - COALESCE(sp.paid_sum, sales.paid_amount, 0)) > 0 THEN (COALESCE(sales.grand_total, 0) - COALESCE(sp.paid_sum, sales.paid_amount, 0)) ELSE 0 END), 0) AS total_due_amount')
            ->selectRaw('COALESCE(SUM(COALESCE(sales.discount, 0)), 0) AS total_discount')
            ->selectRaw('COALESCE(SUM(COALESCE(sales.tax_amount, 0)), 0) AS total_tax_amount')
            ->first();

        $returnsQuery = SaleReturn::query();
        self::scopeWarehouseQueryByStoreAccess($returnsQuery, Auth::user(), 'warehouse');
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
            || self::normalizeFilterValue($request->get('payment_type')) !== null
            || self::normalizeFilterValue($request->get('user_id')) !== null
            || self::normalizeFilterValue($request->get('shift_id')) !== null
            || self::normalizeFilterValue($request->get('terminal_id')) !== null;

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
        $cashApplied = round((float) ($agg->total_cash_applied ?? 0), 2);
        $cashTendered = round((float) ($agg->total_cash_tendered ?? 0), 2);
        $changeReturned = round((float) ($agg->total_change_returned ?? 0), 2);
        $nonCashAmount = round((float) ($agg->total_non_cash_amount ?? 0), 2);
        $dueAmount = round((float) ($agg->total_due_amount ?? 0), 2);
        $discount = round((float) ($agg->total_discount ?? 0), 2);
        $taxAmount = round((float) ($agg->total_tax_amount ?? 0), 2);
        $returnAmount = round((float) ($returnsAgg->total_return_amount ?? 0), 2);

        return [
            'sales_count' => (int) ($agg->sales_count ?? 0),
            'grand_total' => $grandTotal,
            'paid_amount' => $paidAmount,
            'cash_applied' => $cashApplied,
            'cash_tendered' => $cashTendered,
            'change_returned' => $changeReturned,
            'non_cash_amount' => $nonCashAmount,
            'due_amount' => $dueAmount,
            'discount' => $discount,
            'tax_amount' => $taxAmount,
            'returns_count' => (int) ($returnsAgg->returns_count ?? 0),
            'return_amount' => $returnAmount,
            'refund_amount' => $returnAmount,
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

    /**
     * Resolve accessible store IDs for a store-restricted user within a multi-store tenant.
     * Returns null when no store-level restriction applies (Super Admin or minimal schemas).
     *
     * @return array<int, int>|null
     */
    public static function resolveAccessibleStoreIds(?User $user): ?array
    {
        if (! $user || $user->hasRole(Role::SUPER_ADMIN)) {
            return null;
        }

        if (
            ! Schema::hasColumn('warehouses', 'store_id')
            || ! Schema::hasTable('user_stores')
            || ! Schema::hasTable('stores')
            || ! Schema::hasColumn('stores', 'tenant_id')
        ) {
            return null;
        }

        $tenantStores = Store::withoutGlobalScope('tenant')
            ->where('tenant_id', $user->tenant_id)
            ->get(['id', 'user_id']);
        $tenantStoreIds = $tenantStores->pluck('id')->map(fn ($id) => (int) $id)->all();

        $assignedStoreIds = UserStore::where('user_id', $user->id)
            ->whereIn('store_id', $tenantStoreIds)
            ->pluck('store_id')
            ->map(fn ($id) => (int) $id)
            ->all();
        $ownedStoreIds = $tenantStores
            ->filter(fn ($s) => (int) $s->user_id === (int) $user->id)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $merged = array_values(array_unique(array_merge($ownedStoreIds, $assignedStoreIds)));
        if (! empty($merged)) {
            return $merged;
        }

        if (
            Schema::hasColumn('users', 'store_id')
            && ! empty($user->store_id)
            && in_array((int) $user->store_id, $tenantStoreIds, true)
        ) {
            return [(int) $user->store_id];
        }

        return [];
    }

    public static function assertWarehouseStoreAccess(?User $user, ?int $warehouseId): void
    {
        if (! $warehouseId || $warehouseId <= 0) {
            return;
        }

        $allowedStoreIds = self::resolveAccessibleStoreIds($user);
        if ($allowedStoreIds === null) {
            return;
        }

        $warehouse = Warehouse::withoutGlobalScopes()->find($warehouseId);
        if (
            $warehouse
            && (string) ($warehouse->tenant_id ?? '') === (string) ($user?->tenant_id ?? '')
            && (
                $allowedStoreIds === []
                || $warehouse->store_id === null
                || ! in_array((int) $warehouse->store_id, $allowedStoreIds, true)
            )
        ) {
            throw new AccessDeniedHttpException('You are not authorized to access data for this store warehouse.');
        }
    }

    public static function scopeWarehouseQueryByStoreAccess(
        Builder $query,
        ?User $user,
        string $relation = 'warehouse',
        bool $allowNullWarehouse = false,
        string $warehouseColumn = 'warehouse_id'
    ): void {
        $allowedStoreIds = self::resolveAccessibleStoreIds($user);
        if ($allowedStoreIds === null) {
            return;
        }
        if ($allowedStoreIds === []) {
            $query->whereRaw('1 = 0');

            return;
        }

        $applyRelation = function (Builder $q) use ($relation, $allowedStoreIds) {
            $q->whereHas($relation, function (Builder $wq) use ($allowedStoreIds) {
                $wq->whereIn('warehouses.store_id', $allowedStoreIds);
            });
        };

        if ($allowNullWarehouse) {
            $query->where(function (Builder $outer) use ($warehouseColumn, $applyRelation) {
                $outer->whereNull($warehouseColumn);
                $outer->orWhere(function (Builder $inner) use ($applyRelation) {
                    $applyRelation($inner);
                });
            });
        } else {
            $applyRelation($query);
        }
    }

    /**
     * Normalize a warehouse filter parameter, assert store access when specified,
     * and enforce store-level scoping on the query's warehouse relationship.
     */
    public static function applyWarehouseFilterAndStoreScope(
        Builder $query,
        ?User $user,
        mixed $rawWarehouseId,
        string $relation = 'warehouse',
        string $warehouseColumn = 'warehouse_id'
    ): void {
        $warehouseId = self::normalizeFilterValue($rawWarehouseId);
        if ($warehouseId !== null) {
            self::assertWarehouseStoreAccess($user, (int) $warehouseId);
            $query->where($warehouseColumn, (int) $warehouseId);
        }

        self::scopeWarehouseQueryByStoreAccess($query, $user, $relation, false, $warehouseColumn);
    }

    /**
     * Restrict a query joined directly with the `sales` table to warehouses in accessible stores.
     */
    public static function applySaleStoreScopeToJoinedSales(Builder $query, ?User $user): void
    {
        $allowedStoreIds = self::resolveAccessibleStoreIds($user);
        if ($allowedStoreIds === null) {
            return;
        }
        if ($allowedStoreIds === []) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->whereExists(function ($warehouseQuery) use ($allowedStoreIds) {
            $warehouseQuery->selectRaw('1')
                ->from('warehouses')
                ->whereColumn('warehouses.id', 'sales.warehouse_id')
                ->whereIn('warehouses.store_id', $allowedStoreIds);
        });
    }
}
