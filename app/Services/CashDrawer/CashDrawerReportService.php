<?php

namespace App\Services\CashDrawer;

use App\Models\CashCount;
use App\Models\CashCountItem;
use App\Models\CashDrawerMovement;
use App\Models\LifecycleAuditLog;
use App\Models\PosRegisterShift;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use App\Services\Reporting\SalesReportQueryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class CashDrawerReportService
{
    private const BLIND_REDACTED_KEYS = [
        'opening_float',
        'expected_cash_sales',
        'expected_cash_refunds',
        'expected_cash_in',
        'expected_cash_out',
        'expected_closing_cash',
        'cash_variance',
        'method_totals_snapshot',
    ];

    public function __construct(
        private CashDrawerSettingsService $settingsService,
        private CashDrawerShiftService $shiftService
    ) {
    }

    public function canActorViewExpectedCash(?User $actor): bool
    {
        if (! $actor) {
            return false;
        }

        return $actor->hasRole([Role::SUPER_ADMIN, Role::ADMIN])
            || $actor->hasAnyPermission(['view_all_pos_shifts', 'approve_shift_reconciliation', 'view_sales_reports', 'manage_reports']);
    }

    public function buildReport(User $actor, string $tenantId, Request $request): array
    {
        $isSuperAdmin = $actor->hasRole(Role::SUPER_ADMIN);
        $canViewExpected = $this->canActorViewExpectedCash($actor);

        if ($request->filled('store_id')) {
            $store = Store::whereKey((int) $request->input('store_id'))->first();
            if (! $store) {
                throw new AccessDeniedHttpException('Requested store not found or inaccessible.');
            }
            if (! $isSuperAdmin && (string) $store->tenant_id !== (string) $actor->tenant_id) {
                throw new AccessDeniedHttpException('Cross-store Cash Drawer reporting access is forbidden.');
            }
            if (! $isSuperAdmin) {
                $allowedStoreIds = SalesReportQueryService::resolveAccessibleStoreIds($actor);
                if ($allowedStoreIds !== null && ! in_array((int) $store->id, $allowedStoreIds, true)) {
                    throw new AccessDeniedHttpException('You are not authorized to access Cash Drawer reports for this store.');
                }
            }
            $tenantId = (string) $store->tenant_id;
        } elseif (! $isSuperAdmin && (string) $tenantId !== (string) $actor->tenant_id) {
            throw new AccessDeniedHttpException('Cross-tenant Cash Drawer reporting access is forbidden.');
        }

        $cashierFilter = SalesReportQueryService::normalizeFilterValue($request->get('user_id') ?? $request->get('cashier_id'));
        if (! $canViewExpected) {
            if ($cashierFilter !== null && (int) $cashierFilter !== (int) $actor->id) {
                throw new AccessDeniedHttpException('You are not authorized to view other cashiers Cash Drawer reports.');
            }
            $cashierFilter = (string) $actor->id;
        }

        $settings = $this->settingsService->getResolvedConfig($tenantId);
        $storeBlindDefault = (bool) ($settings['blind_closing'] ?? false);

        $shiftQuery = PosRegisterShift::withoutGlobalScope('tenant')
            ->where('tenant_id', $tenantId)
            ->with([
                'terminal:id,name,code,warehouse_id',
                'terminal.warehouse:id,name',
                'assignedCashier:id,first_name,last_name,email',
                'closedBy:id,first_name,last_name',
                'approvedBy:id,first_name,last_name',
                'currency:id,code,symbol',
            ]);

        if ($cashierFilter !== null) {
            $shiftQuery->where('assigned_cashier_id', (int) $cashierFilter);
        }
        if ($terminalId = SalesReportQueryService::normalizeFilterValue($request->get('terminal_id'))) {
            $shiftQuery->where('terminal_id', (int) $terminalId);
        }
        if ($shiftId = SalesReportQueryService::normalizeFilterValue($request->get('shift_id'))) {
            $shiftQuery->where('id', (int) $shiftId);
        }
        if ($status = SalesReportQueryService::normalizeFilterValue($request->get('status'))) {
            $shiftQuery->where('status', $status);
        }
        if ($warehouseId = SalesReportQueryService::normalizeFilterValue($request->get('warehouse_id'))) {
            SalesReportQueryService::assertWarehouseStoreAccess($actor, (int) $warehouseId);
            $shiftQuery->whereHas('terminal', fn ($tq) => $tq->where('warehouse_id', (int) $warehouseId));
        }

        $explicitStoreId = $request->filled('store_id') ? (int) $request->input('store_id') : null;
        if ($explicitStoreId) {
            $shiftQuery->whereHas('terminal.warehouse', fn ($wq) => $wq->where('warehouses.store_id', $explicitStoreId));
        } elseif (! $isSuperAdmin) {
            $allowedStoreIds = SalesReportQueryService::resolveAccessibleStoreIds($actor);
            if ($allowedStoreIds !== null) {
                $tenantStoreIds = Store::withoutGlobalScope('tenant')
                    ->where('tenant_id', $tenantId)
                    ->pluck('id')
                    ->map(fn ($id) => (int) $id)
                    ->all();
                $hasAllTenantStores = ! empty($tenantStoreIds) && array_diff($tenantStoreIds, $allowedStoreIds) === [];
                if ($allowedStoreIds === []) {
                    $shiftQuery->whereRaw('1 = 0');
                } elseif (! $hasAllTenantStores) {
                    $shiftQuery->whereHas('terminal.warehouse', function ($wq) use ($allowedStoreIds) {
                        $wq->whereIn('warehouses.store_id', $allowedStoreIds);
                    });
                }
            }
        }

        $startDate = SalesReportQueryService::normalizeDate($request->get('start_date'));
        $endDate = SalesReportQueryService::normalizeDate($request->get('end_date'));
        if ($startDate) {
            $shiftQuery->whereDate('opened_at', '>=', $startDate);
        }
        if ($endDate) {
            $shiftQuery->whereDate('opened_at', '<=', $endDate);
        }

        $allMatchingShifts = (clone $shiftQuery)->orderByDesc('opened_at')->get();
        $matchingShiftIds = $allMatchingShifts->pluck('id')->all();

        $anyBlindRestricted = ! $canViewExpected && (
            $storeBlindDefault
            || $allMatchingShifts->contains(fn (PosRegisterShift $s) => (bool) $s->is_blind_close)
        );

        // Section A: Cash Drawer Overview
        $overview = $this->buildOverview($allMatchingShifts, $anyBlindRestricted);

        // Section B: Paginated Shift History
        $perPage = getPageSize($request);
        $shiftsPage = (clone $shiftQuery)->orderByDesc('opened_at')->paginate($perPage, ['*'], 'shifts_page', (int) $request->input('shifts_page', 1));
        $shiftsPage->getCollection()->transform(function (PosRegisterShift $shift) use ($canViewExpected, $storeBlindDefault) {
            $isBlind = ! $canViewExpected && ($storeBlindDefault || (bool) $shift->is_blind_close);
            $arr = $shift->toArray();
            if ($isBlind) {
                foreach (self::BLIND_REDACTED_KEYS as $key) {
                    unset($arr[$key]);
                }
                $arr['blind_closing'] = true;
            } else {
                $arr['blind_closing'] = (bool) $shift->is_blind_close;
            }

            return $arr;
        });

        // Section C: Cash Movement Ledger
        $movementsPage = $this->buildMovementsLedger($tenantId, $matchingShiftIds, $request, $anyBlindRestricted);

        // Section D: Denomination Reports (Notes vs Coins, Cashier, Shift, Store)
        $denominations = $this->buildDenominationReport($tenantId, $matchingShiftIds, $request, $anyBlindRestricted);

        // Section E: Reconciliation & Dispute History
        $reconciliation = $this->buildReconciliationHistory($tenantId, $allMatchingShifts, $canViewExpected, $storeBlindDefault);

        return [
            'overview' => $overview,
            'shifts' => $shiftsPage,
            'movements' => $movementsPage,
            'denominations' => $denominations,
            'reconciliation' => $reconciliation,
            'blind_closing_restricted' => $anyBlindRestricted,
        ];
    }

    private function buildOverview($shifts, bool $blindRestricted): array
    {
        if ($blindRestricted) {
            return [
                'blind_closing' => true,
                'shift_count' => $shifts->count(),
                'open_shifts_count' => $shifts->where('status', PosRegisterShift::STATUS_OPEN)->count(),
                'closed_shifts_count' => $shifts->where('status', PosRegisterShift::STATUS_CLOSED_PENDING_REVIEW)->count(),
                'reconciled_shifts_count' => $shifts->where('status', PosRegisterShift::STATUS_RECONCILED)->count(),
                'disputed_shifts_count' => $shifts->where('status', PosRegisterShift::STATUS_DISPUTED)->count(),
            ];
        }

        $openingMinor = 0;
        $cashSalesMinor = 0;
        $cashRefundsMinor = 0;
        $cashInMinor = 0;
        $cashOutMinor = 0;
        $expectedMinor = 0;
        $actualMinor = 0;
        $varianceMinor = 0;

        foreach ($shifts as $shift) {
            /** @var PosRegisterShift $shift */
            if ($shift->isOpen()) {
                $summary = $this->shiftService->summarizeShift($shift);
                $openingMinor += DenominationService::toMinor($summary['opening_float'] ?? 0);
                $cashSalesMinor += DenominationService::toMinor($summary['cash_sales'] ?? 0);
                $cashRefundsMinor += DenominationService::toMinor($summary['cash_refunds'] ?? 0);
                $cashInMinor += DenominationService::toMinor($summary['cash_in'] ?? 0);
                $cashOutMinor += DenominationService::toMinor($summary['cash_out'] ?? 0);
                $expectedMinor += DenominationService::toMinor($summary['expected_closing_cash'] ?? 0);
            } else {
                $openingMinor += DenominationService::toMinor($shift->opening_float ?? 0);
                $cashSalesMinor += DenominationService::toMinor($shift->expected_cash_sales ?? 0);
                $cashRefundsMinor += DenominationService::toMinor($shift->expected_cash_refunds ?? 0);
                $cashInMinor += DenominationService::toMinor($shift->expected_cash_in ?? 0);
                $cashOutMinor += DenominationService::toMinor($shift->expected_cash_out ?? 0);
                $expectedMinor += DenominationService::toMinor($shift->expected_closing_cash ?? 0);
                if ($shift->counted_closing_cash !== null) {
                    $actualMinor += DenominationService::toMinor($shift->counted_closing_cash);
                }
                if ($shift->cash_variance !== null) {
                    $varianceMinor += DenominationService::toMinor($shift->cash_variance);
                }
            }
        }

        return [
            'blind_closing' => false,
            'shift_count' => $shifts->count(),
            'open_shifts_count' => $shifts->where('status', PosRegisterShift::STATUS_OPEN)->count(),
            'closed_shifts_count' => $shifts->where('status', PosRegisterShift::STATUS_CLOSED_PENDING_REVIEW)->count(),
            'reconciled_shifts_count' => $shifts->where('status', PosRegisterShift::STATUS_RECONCILED)->count(),
            'disputed_shifts_count' => $shifts->where('status', PosRegisterShift::STATUS_DISPUTED)->count(),
            'opening_cash' => DenominationService::fromMinor($openingMinor),
            'cash_sales' => DenominationService::fromMinor($cashSalesMinor),
            'cash_refunds' => DenominationService::fromMinor($cashRefundsMinor),
            'cash_in' => DenominationService::fromMinor($cashInMinor),
            'cash_out' => DenominationService::fromMinor($cashOutMinor),
            'expected_cash' => DenominationService::fromMinor($expectedMinor),
            'actual_cash' => DenominationService::fromMinor($actualMinor),
            'variance' => DenominationService::fromMinor($varianceMinor),
        ];
    }

    private function buildMovementsLedger(string $tenantId, array $matchingShiftIds, Request $request, bool $blindRestricted)
    {
        $perPage = getPageSize($request);
        $query = CashDrawerMovement::withoutGlobalScope('tenant')
            ->where('tenant_id', $tenantId)
            ->with(['actor:id,first_name,last_name', 'shift.terminal:id,name,code']);

        if ($blindRestricted) {
            // Do not allow blind-close cashiers to sum ledger entries into expected cash
            $query->whereRaw('1 = 0');
        } elseif (! empty($matchingShiftIds)) {
            $query->whereIn('shift_id', $matchingShiftIds);
        } else {
            $query->whereRaw('1 = 0');
        }

        if ($movementType = SalesReportQueryService::normalizeFilterValue($request->get('movement_type'))) {
            $query->where('movement_type', $movementType);
        }

        $page = $query->orderByDesc('occurred_at')->orderByDesc('id')
            ->paginate($perPage, ['*'], 'movements_page', (int) $request->input('movements_page', 1));

        $page->getCollection()->transform(function (CashDrawerMovement $m) {
            $actorName = $m->actor ? trim(($m->actor->first_name ?? '') . ' ' . ($m->actor->last_name ?? '')) : 'System';

            return [
                'id' => $m->id,
                'movement_reference' => 'CDM-' . $m->id,
                'movement_type' => $m->movement_type,
                'direction' => $m->direction,
                'amount' => (float) $m->amount,
                'tendered_amount' => $m->tendered_amount !== null ? (float) $m->tendered_amount : null,
                'change_amount' => $m->change_amount !== null ? (float) $m->change_amount : null,
                'reason' => $m->reason,
                'user_name' => $actorName ?: 'System',
                'register_name' => $m->shift?->terminal?->name ?? '—',
                'shift_id' => $m->shift_id,
                'shift_reference' => $m->shift?->reference_code ?? ('SH-' . $m->shift_id),
                'reference_type' => $m->reference_type,
                'reference_id' => $m->reference_id,
                'occurred_at' => optional($m->occurred_at ?? $m->created_at)->toIso8601String(),
            ];
        });

        return $page;
    }

    private function buildDenominationReport(string $tenantId, array $matchingShiftIds, Request $request, bool $blindRestricted): array
    {
        if ($blindRestricted || empty($matchingShiftIds) || ! Schema::hasTable('cash_counts')) {
            return [
                'blind_closing' => $blindRestricted,
                'summary' => [
                    'notes_total' => 0.0,
                    'coins_total' => 0.0,
                    'total_value' => 0.0,
                ],
                'items' => [],
                'by_cashier' => [],
                'by_shift' => [],
            ];
        }

        $countQuery = CashCount::withoutGlobalScope('tenant')
            ->where('tenant_id', $tenantId)
            ->whereIn('shift_id', $matchingShiftIds)
            ->with(['items.denomination', 'countedBy:id,first_name,last_name', 'shift.terminal:id,name', 'currency:id,code,symbol']);

        if ($context = SalesReportQueryService::normalizeFilterValue($request->get('context'))) {
            $countQuery->where('context', $context);
        }

        $counts = $countQuery->get();
        $denomFilter = SalesReportQueryService::normalizeFilterValue($request->get('denomination_type'));
        $hasLabelCol = Schema::hasColumn('cash_count_items', 'label');
        $hasSymCol = Schema::hasColumn('cash_counts', 'currency_symbol');
        $resolvedStoreName = Store::where('tenant_id', $tenantId)->value('name') ?: 'Store';

        $byDenom = [];
        $byCashier = [];
        $byShift = [];
        $notesMinor = 0;
        $coinsMinor = 0;

        foreach ($counts as $count) {
            $cashierKey = (int) ($count->counted_by_user_id ?? 0);
            $cashierName = $count->countedBy
                ? trim(($count->countedBy->first_name ?? '') . ' ' . ($count->countedBy->last_name ?? ''))
                : 'Unknown';
            $shiftKey = (int) ($count->shift_id ?? 0);
            $shiftRef = $count->shift?->reference_code ?? ('SH-' . $shiftKey);
            $registerName = $count->shift?->terminal?->name ?? 'Default Register';
            $storeName = $resolvedStoreName;
            $sym = ($hasSymCol ? $count->currency_symbol : null) ?: ($count->currency?->symbol ?? '');

            foreach ($count->items as $item) {
                /** @var CashCountItem $item */
                if ($denomFilter && $item->denomination_type !== $denomFilter) {
                    continue;
                }

                $subMinor = (int) $item->subtotal_minor;
                $qty = (int) $item->quantity;
                if ($item->denomination_type === 'coin') {
                    $coinsMinor += $subMinor;
                } else {
                    $notesMinor += $subMinor;
                }

                $label = ($hasLabelCol ? ($item->label ?? null) : null)
                    ?: ($item->denomination?->label ?? DenominationService::formatLabel((float) $item->denomination_value));
                $denomKey = $item->value_minor . ':' . $item->denomination_type;

                if (! isset($byDenom[$denomKey])) {
                    $byDenom[$denomKey] = [
                        'denomination_value' => (float) $item->denomination_value,
                        'value_minor' => (int) $item->value_minor,
                        'label' => $label,
                        'display_label' => $sym !== '' ? ($sym . $label) : $label,
                        'denomination_type' => $item->denomination_type,
                        'quantity' => 0,
                        'total_minor' => 0,
                    ];
                }
                $byDenom[$denomKey]['quantity'] += $qty;
                $byDenom[$denomKey]['total_minor'] += $subMinor;

                if (! isset($byCashier[$cashierKey])) {
                    $byCashier[$cashierKey] = [
                        'cashier_id' => $cashierKey,
                        'cashier_name' => $cashierName ?: 'Unknown',
                        'notes_minor' => 0,
                        'coins_minor' => 0,
                        'total_minor' => 0,
                    ];
                }
                $byCashier[$cashierKey][$item->denomination_type === 'coin' ? 'coins_minor' : 'notes_minor'] += $subMinor;
                $byCashier[$cashierKey]['total_minor'] += $subMinor;

                if (! isset($byShift[$shiftKey])) {
                    $byShift[$shiftKey] = [
                        'shift_id' => $shiftKey,
                        'shift_reference' => $shiftRef,
                        'register_name' => $registerName,
                        'store_name' => $storeName,
                        'cashier_name' => $cashierName ?: 'Unknown',
                        'notes_minor' => 0,
                        'coins_minor' => 0,
                        'total_minor' => 0,
                    ];
                }
                $byShift[$shiftKey][$item->denomination_type === 'coin' ? 'coins_minor' : 'notes_minor'] += $subMinor;
                $byShift[$shiftKey]['total_minor'] += $subMinor;
            }
        }

        usort($byDenom, fn ($a, $b) => $b['value_minor'] <=> $a['value_minor']);

        return [
            'blind_closing' => false,
            'summary' => [
                'notes_total' => DenominationService::fromMinor($notesMinor),
                'coins_total' => DenominationService::fromMinor($coinsMinor),
                'total_value' => DenominationService::fromMinor($notesMinor + $coinsMinor),
            ],
            'items' => array_map(fn ($d) => [
                'label' => $d['label'],
                'display_label' => $d['display_label'],
                'denomination_value' => $d['denomination_value'],
                'denomination_type' => $d['denomination_type'],
                'quantity' => $d['quantity'],
                'total_value' => DenominationService::fromMinor($d['total_minor']),
            ], $byDenom),
            'by_cashier' => array_values(array_map(fn ($c) => [
                'cashier_id' => $c['cashier_id'],
                'cashier_name' => $c['cashier_name'],
                'notes_total' => DenominationService::fromMinor($c['notes_minor']),
                'coins_total' => DenominationService::fromMinor($c['coins_minor']),
                'total_value' => DenominationService::fromMinor($c['total_minor']),
            ], $byCashier)),
            'by_shift' => array_values(array_map(fn ($s) => [
                'shift_id' => $s['shift_id'],
                'shift_reference' => $s['shift_reference'],
                'register_name' => $s['register_name'],
                'store_name' => $s['store_name'],
                'cashier_name' => $s['cashier_name'],
                'notes_total' => DenominationService::fromMinor($s['notes_minor']),
                'coins_total' => DenominationService::fromMinor($s['coins_minor']),
                'total_value' => DenominationService::fromMinor($s['total_minor']),
            ], $byShift)),
        ];
    }

    private function buildReconciliationHistory(string $tenantId, $shifts, bool $canViewExpected, bool $storeBlindDefault): array
    {
        $shiftIds = $shifts->pluck('id')->all();
        $auditLogsByShift = [];

        if (! empty($shiftIds) && Schema::hasTable('lifecycle_audit_logs')) {
            $logs = LifecycleAuditLog::query()
                ->where('tenant_id', $tenantId)
                ->where('entity_type', 'pos_register_shift')
                ->whereIn('entity_id', $shiftIds)
                ->orderByDesc('created_at')
                ->get();

            foreach ($logs as $log) {
                $sid = (int) $log->entity_id;
                $auditLogsByShift[$sid][] = [
                    'id' => $log->id,
                    'action' => $log->action,
                    'actor_name' => $log->actor_name,
                    'actor_role' => $log->actor_role,
                    'reason' => $log->reason,
                    'before_values' => $log->before_values,
                    'after_values' => $log->after_values,
                    'created_at' => optional($log->created_at)->toIso8601String(),
                ];
            }
        }

        return $shifts->map(function (PosRegisterShift $shift) use ($canViewExpected, $storeBlindDefault, $auditLogsByShift) {
            $isBlind = ! $canViewExpected && ($storeBlindDefault || (bool) $shift->is_blind_close);
            $cashierName = $shift->assignedCashier
                ? trim(($shift->assignedCashier->first_name ?? '') . ' ' . ($shift->assignedCashier->last_name ?? ''))
                : 'N/A';
            $approverName = $shift->approvedBy
                ? trim(($shift->approvedBy->first_name ?? '') . ' ' . ($shift->approvedBy->last_name ?? ''))
                : null;

            $row = [
                'shift_id' => $shift->id,
                'shift_reference' => $shift->reference_code ?? ('SH-' . $shift->id),
                'cashier_name' => $cashierName,
                'register_name' => $shift->terminal?->name ?? 'Default Register',
                'status' => $shift->status,
                'actual_closing_cash' => $shift->counted_closing_cash !== null ? (float) $shift->counted_closing_cash : null,
                'approver_name' => $approverName,
                'approved_at' => optional($shift->approved_at)->toIso8601String(),
                'approval_notes' => $shift->approval_notes,
                'dispute_history' => $isBlind ? [] : ($auditLogsByShift[$shift->id] ?? []),
                'blind_closing' => $isBlind,
            ];

            if (! $isBlind) {
                $row['expected_closing_cash'] = $shift->expected_closing_cash !== null ? (float) $shift->expected_closing_cash : null;
                $row['cash_variance'] = $shift->cash_variance !== null ? (float) $shift->cash_variance : null;
            }

            return $row;
        })->values()->all();
    }
}
