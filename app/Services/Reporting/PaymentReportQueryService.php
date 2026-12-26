<?php

namespace App\Services\Reporting;

use App\Models\PaymentMethod;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SalesPayment;
use App\Models\Store;
use App\Services\CashDrawer\DenominationService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class PaymentReportQueryService
{
    public static function buildQuery(Request $request): Builder
    {
        $actor = Auth::user();
        $isSuperAdmin = $actor && $actor->hasRole(Role::SUPER_ADMIN);
        $activeTenantId = $isSuperAdmin
            ? (string) ($actor?->tenant_id ?? '')
            : (string) (getActiveStore()?->tenant_id ?? $actor?->tenant_id ?? '');

        $requestedStoreId = SalesReportQueryService::normalizeFilterValue($request->get('store_id'));
        $targetTenantId = $activeTenantId;
        if ($requestedStoreId !== null) {
            $store = Store::whereKey((int) $requestedStoreId)->first();
            if (! $store) {
                $targetTenantId = '__none__';
            } elseif (! $isSuperAdmin) {
                if (
                    (string) ($actor?->tenant_id ?? '') === ''
                    || (string) $store->tenant_id !== (string) $actor->tenant_id
                ) {
                    throw new AccessDeniedHttpException('Cross-store payment report access is forbidden.');
                }

                $allowedStoreIds = SalesReportQueryService::resolveAccessibleStoreIds($actor);
                if ($allowedStoreIds !== null && ! in_array((int) $store->id, $allowedStoreIds, true)) {
                    throw new AccessDeniedHttpException('Cross-store payment report access is forbidden.');
                }

                $targetTenantId = (string) $store->tenant_id;
            } else {
                $targetTenantId = (string) ($store->tenant_id ?? '') !== '' ? (string) $store->tenant_id : '__none__';
            }
        }

        $query = SalesPayment::query()->with([
            'sale' => function ($saleQuery) use ($isSuperAdmin) {
                if ($isSuperAdmin) {
                    $saleQuery->withoutGlobalScope('tenant');
                }
                $saleQuery->with([
                    'customer' => fn ($q) => $isSuperAdmin ? $q->withoutGlobalScope('tenant')->select(['id', 'name']) : $q->select(['id', 'name']),
                    'warehouse' => fn ($q) => $isSuperAdmin ? $q->withoutGlobalScope('tenant')->select(['id', 'name']) : $q->select(['id', 'name']),
                    'user:id,first_name,last_name',
                ]);
            },
            'paymentMethod' => fn ($q) => $isSuperAdmin ? $q->withoutGlobalScope('tenant') : $q,
            'shift.terminal:id,name,code',
        ]);

        if (Schema::hasColumn('sales_payments', 'lifecycle_state')) {
            $query->where(function (Builder $q) {
                $q->where('sales_payments.lifecycle_state', '!=', 'reversed')
                    ->orWhereNull('sales_payments.lifecycle_state');
            });
        }
        if (Schema::hasColumn('sales_payments', 'entry_type')) {
            $query->where(function (Builder $q) {
                $q->where('sales_payments.entry_type', '!=', 'reversal')
                    ->orWhereNull('sales_payments.entry_type');
            });
        }

        $query->whereHas('sale', function (Builder $saleQ) use ($request, $targetTenantId, $isSuperAdmin, $actor) {
            if ($isSuperAdmin) {
                $saleQ->withoutGlobalScope('tenant');
            }

            if ($targetTenantId !== '') {
                $saleQ->where('sales.tenant_id', $targetTenantId);
            } else {
                $saleQ->whereRaw('1 = 0');
            }

            if (Schema::hasColumn('sales', 'lifecycle_state')) {
                $saleQ->where(function (Builder $sub) {
                    $sub->whereNotIn('sales.lifecycle_state', ['draft', 'pending_approval', 'voided', 'reversed'])
                        ->orWhereNull('sales.lifecycle_state');
                });
            }

            if ($warehouseId = SalesReportQueryService::normalizeFilterValue($request->get('warehouse_id'))) {
                SalesReportQueryService::assertWarehouseStoreAccess($actor, (int) $warehouseId);
                $saleQ->where('sales.warehouse_id', (int) $warehouseId);
            }

            SalesReportQueryService::scopeWarehouseQueryByStoreAccess($saleQ, $actor, 'warehouse');

            if ($cashierId = SalesReportQueryService::normalizeFilterValue($request->get('user_id'))) {
                $saleQ->where('sales.user_id', (int) $cashierId);
            }

            if ($paymentStatus = SalesReportQueryService::normalizeFilterValue($request->get('payment_status'))) {
                $saleQ->where('sales.payment_status', (int) $paymentStatus);
            }
        });

        $startDate = SalesReportQueryService::normalizeDate($request->get('start_date'));
        $endDate = SalesReportQueryService::normalizeDate($request->get('end_date'));
        if ($startDate && $endDate) {
            $query->where(function (Builder $q) use ($startDate, $endDate) {
                $q->whereBetween('sales_payments.payment_date', [$startDate, $endDate])
                    ->orWhere(function (Builder $inner) use ($startDate, $endDate) {
                        $inner->whereNull('sales_payments.payment_date')
                            ->whereDate('sales_payments.created_at', '>=', $startDate)
                            ->whereDate('sales_payments.created_at', '<=', $endDate);
                    });
            });
        } elseif ($startDate) {
            $query->where(function (Builder $q) use ($startDate) {
                $q->whereDate('sales_payments.payment_date', '>=', $startDate)
                    ->orWhere(function (Builder $inner) use ($startDate) {
                        $inner->whereNull('sales_payments.payment_date')
                            ->whereDate('sales_payments.created_at', '>=', $startDate);
                    });
            });
        } elseif ($endDate) {
            $query->where(function (Builder $q) use ($endDate) {
                $q->whereDate('sales_payments.payment_date', '<=', $endDate)
                    ->orWhere(function (Builder $inner) use ($endDate) {
                        $inner->whereNull('sales_payments.payment_date')
                            ->whereDate('sales_payments.created_at', '<=', $endDate);
                    });
            });
        }

        if ($paymentType = SalesReportQueryService::normalizeFilterValue($request->get('payment_type'))) {
            $query->where('sales_payments.payment_type', (int) $paymentType);
        }

        if (Schema::hasColumn('sales_payments', 'shift_id')) {
            if ($shiftId = SalesReportQueryService::normalizeFilterValue($request->get('shift_id'))) {
                $query->where('sales_payments.shift_id', (int) $shiftId);
            }
            if ($terminalId = SalesReportQueryService::normalizeFilterValue($request->get('terminal_id'))) {
                $query->whereHas('shift', function (Builder $sq) use ($terminalId) {
                    $sq->where('terminal_id', (int) $terminalId);
                });
            }
        }

        $filterParam = $request->input('filter');
        $rawSearch = is_array($filterParam)
            ? ($filterParam['search'] ?? '')
            : ($request->input('search') ?? '');
        $search = trim((string) $rawSearch);
        if ($search !== '') {
            $query->where(function (Builder $q) use ($search, $isSuperAdmin) {
                $q->where('sales_payments.reference', 'LIKE', "%{$search}%")
                    ->orWhereHas('sale', function (Builder $sq) use ($search, $isSuperAdmin) {
                        if ($isSuperAdmin) {
                            $sq->withoutGlobalScope('tenant');
                        }
                        $sq->where('reference_code', 'LIKE', "%{$search}%")
                            ->orWhereHas('customer', function (Builder $cq) use ($search, $isSuperAdmin) {
                                if ($isSuperAdmin) {
                                    $cq->withoutGlobalScope('tenant');
                                }
                                $cq->where('name', 'LIKE', "%{$search}%");
                            });
                    });
            });
        }

        $sort = trim((string) $request->get('sort', '-id'));
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';
        $field = ltrim($sort, '-');
        $allowedSort = [
            'id' => 'sales_payments.id',
            'payment_date' => 'sales_payments.payment_date',
            'amount' => 'sales_payments.amount',
            'created_at' => 'sales_payments.created_at',
        ];
        $query->orderBy($allowedSort[$field] ?? 'sales_payments.id', $direction);

        return $query;
    }

    public static function paginateAndSummarize(Request $request): array
    {
        $perPage = getPageSize($request);
        $baseQuery = self::buildQuery($request);

        /** @var LengthAwarePaginator $paginator */
        $paginator = (clone $baseQuery)->paginate($perPage);

        $saleDueMap = self::buildSaleDueMap($paginator->getCollection()->pluck('sale_id')->unique()->filter()->all());
        $formattedRows = $paginator->getCollection()->map(fn (SalesPayment $p) => self::formatPaymentRow($p, $saleDueMap))->values();
        $paginator->setCollection($formattedRows);

        $summary = self::computeSummary($baseQuery);

        return [
            'payments' => $paginator,
            'summary' => $summary,
        ];
    }

    public static function formatPaymentRow(SalesPayment $payment, array $saleDueMap = []): array
    {
        $sale = $payment->sale;
        $method = $payment->paymentMethod;
        $isCash = $method ? $method->isCashMethod() : ((int) $payment->payment_type === Sale::CASH);

        $appliedMinor = DenominationService::toMinor($payment->amount ?? 0);
        $tenderedMinor = $isCash
            ? DenominationService::toMinor($payment->tendered_amount ?? $payment->received_amount ?? $payment->amount ?? 0)
            : $appliedMinor;
        $changeMinor = $isCash
            ? DenominationService::toMinor($payment->change_amount ?? max(0, DenominationService::fromMinor($tenderedMinor - $appliedMinor)))
            : 0;

        $outstandingDue = $saleDueMap[$payment->sale_id] ?? ($sale ? (float) $sale->dueAmount($sale->id) : 0.0);
        $cashier = $sale?->user;
        $cashierName = $cashier ? trim(($cashier->first_name ?? '') . ' ' . ($cashier->last_name ?? '')) : null;
        $shift = $payment->shift;
        $terminal = $shift?->terminal;

        $statusInt = (int) ($sale?->payment_status ?? Sale::UNPAID);
        $statusLabel = match ($statusInt) {
            Sale::PAID => 'Paid',
            Sale::PARTIAL_PAID => 'Partial',
            default => 'Unpaid',
        };

        $dateStr = $payment->payment_date
            ? Carbon::parse($payment->payment_date)->toDateString()
            : optional($payment->created_at)->toDateString();

        return [
            'id' => $payment->id,
            'payment_reference' => $payment->reference ?: ('PAY-' . $payment->id),
            'sale_id' => $payment->sale_id,
            'sale_reference' => $sale?->reference_code ?? ('SA-' . $payment->sale_id),
            'customer_name' => $sale?->customer?->name ?? 'Walk-in Customer',
            'warehouse_name' => $sale?->warehouse?->name ?? '—',
            'payment_type' => $payment->payment_type,
            'payment_method_name' => $method?->name ?? ($isCash ? 'Cash' : 'Other'),
            'is_cash' => $isCash,
            'amount_applied' => DenominationService::fromMinor($appliedMinor),
            'cash_tendered' => $isCash ? DenominationService::fromMinor($tenderedMinor) : null,
            'change_returned' => $isCash ? DenominationService::fromMinor($changeMinor) : 0.0,
            'outstanding_due' => round((float) $outstandingDue, 2),
            'payment_status' => $statusInt,
            'payment_status_label' => $statusLabel,
            'cashier_id' => $cashier?->id,
            'cashier_name' => $cashierName ?: 'N/A',
            'terminal_id' => $terminal?->id,
            'register_name' => $terminal?->name ?? '—',
            'shift_id' => $payment->shift_id,
            'shift_reference' => $shift?->reference_code ?? ($shift ? ('SH-' . $shift->id) : null),
            'payment_date' => $dateStr,
            'created_at' => optional($payment->created_at)->toIso8601String(),
        ];
    }

    public static function buildSaleDueMap(array $saleIds): array
    {
        if (empty($saleIds)) {
            return [];
        }

        $sales = Sale::withoutGlobalScope('tenant')
            ->whereIn('id', $saleIds)
            ->get(['id', 'grand_total']);

        $paidBySale = DB::table('sales_payments')
            ->whereIn('sale_id', $saleIds)
            ->selectRaw('sale_id, SUM(amount) AS paid_sum')
            ->groupBy('sale_id')
            ->pluck('paid_sum', 'sale_id');

        $dueMap = [];
        foreach ($sales as $sale) {
            $grandMinor = DenominationService::toMinor($sale->grand_total ?? 0);
            $paidMinor = DenominationService::toMinor($paidBySale[$sale->id] ?? 0);
            $dueMap[(int) $sale->id] = DenominationService::fromMinor(max(0, $grandMinor - $paidMinor));
        }

        return $dueMap;
    }

    public static function computeSummary(Builder $baseQuery): array
    {
        $rows = (clone $baseQuery)
            ->get(['sales_payments.id', 'sales_payments.sale_id', 'sales_payments.payment_type', 'sales_payments.amount', 'sales_payments.received_amount', 'sales_payments.tendered_amount', 'sales_payments.change_amount']);

        $cashMethodIds = PaymentMethod::withoutGlobalScope('tenant')
            ->get(['id', 'name', 'drawer_impact_type'])
            ->filter(fn (PaymentMethod $m) => $m->isCashMethod())
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $totalAppliedMinor = 0;
        $cashAppliedMinor = 0;
        $cashTenderedMinor = 0;
        $changeReturnedMinor = 0;
        $nonCashAppliedMinor = 0;
        $saleIds = [];

        foreach ($rows as $row) {
            $isCash = in_array((int) $row->payment_type, $cashMethodIds, true) || ((int) $row->payment_type === Sale::CASH);
            $appliedMinor = DenominationService::toMinor($row->amount ?? 0);
            $totalAppliedMinor += $appliedMinor;
            $saleIds[(int) $row->sale_id] = true;

            if ($isCash) {
                $tenderedMinor = DenominationService::toMinor($row->tendered_amount ?? $row->received_amount ?? $row->amount ?? 0);
                $changeMinor = DenominationService::toMinor($row->change_amount ?? 0);
                $cashAppliedMinor += $appliedMinor;
                $cashTenderedMinor += $tenderedMinor;
                $changeReturnedMinor += $changeMinor;
            } else {
                $nonCashAppliedMinor += $appliedMinor;
            }
        }

        $dueMap = self::buildSaleDueMap(array_keys($saleIds));
        $outstandingDueMinor = 0;
        foreach ($dueMap as $due) {
            $outstandingDueMinor += DenominationService::toMinor($due);
        }

        return [
            'payment_count' => $rows->count(),
            'distinct_sales_count' => count($saleIds),
            'total_applied' => DenominationService::fromMinor($totalAppliedMinor),
            'cash_applied' => DenominationService::fromMinor($cashAppliedMinor),
            'cash_tendered' => DenominationService::fromMinor($cashTenderedMinor),
            'change_returned' => DenominationService::fromMinor($changeReturnedMinor),
            'non_cash_applied' => DenominationService::fromMinor($nonCashAppliedMinor),
            'outstanding_due' => DenominationService::fromMinor($outstandingDueMinor),
        ];
    }
}
