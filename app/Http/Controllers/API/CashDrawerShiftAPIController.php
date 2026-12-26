<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\AppBaseController;
use App\Models\CashDrawerDevice;
use App\Models\CashDrawerEvent;
use App\Models\PosRegisterShift;
use App\Models\PosRegisterTerminal;
use App\Models\Role;
use App\Models\Warehouse;
use App\Rules\TenantExists;
use App\Rules\TenantPosEnabledWarehouse;
use App\Services\CashDrawer\CashDrawerReportService;
use App\Services\CashDrawer\CashDrawerSettingsService;
use App\Services\CashDrawer\CashDrawerShiftService;
use App\Services\Reporting\SalesReportQueryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class CashDrawerShiftAPIController extends AppBaseController
{
    private const BLIND_REDACTED_SHIFT_KEYS = [
        'opening_float',
        'expected_cash_sales',
        'expected_cash_refunds',
        'expected_cash_in',
        'expected_cash_out',
        'expected_closing_cash',
        'cash_variance',
        'method_totals_snapshot',
        'movements',
        'cash_counts',
    ];

    public function __construct(
        private CashDrawerShiftService $shiftService,
        private CashDrawerSettingsService $settingsService
    ) {
    }

    private function assertShiftStoreAccess(PosRegisterShift $shift, $actor): void
    {
        $shift->loadMissing('terminal:id,warehouse_id');
        if (! empty($shift->terminal?->warehouse_id)) {
            SalesReportQueryService::assertWarehouseStoreAccess($actor, (int) $shift->terminal->warehouse_id);
        }
    }

    private function canActorViewExpectedCash($actor): bool
    {
        if (! $actor) {
            return false;
        }

        return $actor->hasRole([Role::SUPER_ADMIN, Role::ADMIN])
            || $actor->hasAnyPermission(['view_all_pos_shifts', 'approve_shift_reconciliation', 'view_sales_reports', 'manage_reports']);
    }

    private function isBlindRestrictedForShift($actor, PosRegisterShift $shift): bool
    {
        if ($this->canActorViewExpectedCash($actor)) {
            return false;
        }

        if ((bool) $shift->is_blind_close) {
            return true;
        }

        return (bool) ($this->settingsService->getResolvedConfig((string) $shift->tenant_id)['blind_closing'] ?? false);
    }

    private function redactBlindShiftArray(array $payload): array
    {
        foreach (self::BLIND_REDACTED_SHIFT_KEYS as $key) {
            unset($payload[$key]);
        }
        $payload['blind_closing'] = true;

        return $payload;
    }

    public function current(): JsonResponse
    {
        $actor = Auth::user();
        $tenantId = (string) (getActiveStore()?->tenant_id ?? $actor?->tenant_id ?? '');
        if ($tenantId === '') {
            return $this->sendError('Active store tenant context is required.', 422);
        }

        $settings = $this->settingsService->getSafeRuntimePayload($tenantId);
        $shift = $this->shiftService->getCurrentOpenShift($tenantId, (int) $actor->id);

        if (! $shift) {
            return $this->sendResponse([
                'shift' => null,
                'has_open_shift' => false,
                'settings' => $settings,
            ], 'No active POS shift.');
        }

        $shiftLoaded = $shift->load(['terminal:id,name,code', 'currency:id,code,symbol']);
        $isBlindRestricted = (($settings['pos_cd_blind_closing'] ?? false) || (bool) $shift->is_blind_close)
            && ! $this->canActorViewExpectedCash($actor);

        if ($isBlindRestricted) {
            return $this->sendResponse([
                'shift' => $this->redactBlindShiftArray($shiftLoaded->toArray()),
                'has_open_shift' => true,
                'ledger_summary' => ['blind_closing' => true],
                'settings' => $settings,
            ], 'Active POS shift retrieved successfully.');
        }

        $summary = $this->shiftService->summarizeShift($shift);

        return $this->sendResponse([
            'shift' => $shiftLoaded,
            'has_open_shift' => true,
            'ledger_summary' => $summary,
            'settings' => $settings,
        ], 'Active POS shift retrieved successfully.');
    }

    public function index(Request $request): JsonResponse
    {
        $actor = Auth::user();
        $perPage = getPageSize($request);

        $canViewAll = $this->canActorViewExpectedCash($actor);
        $isSuperAdmin = $actor && $actor->hasRole(Role::SUPER_ADMIN);

        $query = PosRegisterShift::with([
            'terminal:id,name,code',
            'assignedCashier:id,first_name,last_name,email',
            'closedBy:id,first_name,last_name',
            'approvedBy:id,first_name,last_name',
            'currency:id,code,symbol',
        ]);

        if ($request->filled('store_id')) {
            $store = \App\Models\Store::whereKey((int) $request->input('store_id'))->first();
            if (! $store || (! $isSuperAdmin && (string) $store->tenant_id !== (string) ($actor?->tenant_id ?? ''))) {
                return $this->sendError('Cross-store shift access is forbidden.', 403);
            }
            if (! $isSuperAdmin) {
                $allowedStoreIds = SalesReportQueryService::resolveAccessibleStoreIds($actor);
                if ($allowedStoreIds !== null && ! in_array((int) $store->id, $allowedStoreIds, true)) {
                    return $this->sendError('Cross-store shift access is forbidden.', 403);
                }
            }
            $query->withoutGlobalScope('tenant')->where('tenant_id', (string) $store->tenant_id);
            $query->whereHas('terminal.warehouse', fn ($wq) => $wq->where('warehouses.store_id', (int) $store->id));
        } elseif (! $isSuperAdmin) {
            $allowedStoreIds = SalesReportQueryService::resolveAccessibleStoreIds($actor);
            if ($allowedStoreIds !== null) {
                $tenantStoreIds = \App\Models\Store::withoutGlobalScope('tenant')
                    ->where('tenant_id', (string) ($actor?->tenant_id ?? ''))
                    ->pluck('id')
                    ->map(fn ($id) => (int) $id)
                    ->all();
                $hasAllTenantStores = ! empty($tenantStoreIds) && array_diff($tenantStoreIds, $allowedStoreIds) === [];
                if ($allowedStoreIds === []) {
                    $query->whereRaw('1 = 0');
                } elseif (! $hasAllTenantStores) {
                    $query->whereHas('terminal.warehouse', fn ($wq) => $wq->whereIn('warehouses.store_id', $allowedStoreIds));
                }
            }
        }

        $cashierFilter = $request->input('cashier_id') ?? $request->input('user_id');
        if (! $canViewAll) {
            if ($cashierFilter !== null && $cashierFilter !== '' && (int) $cashierFilter !== (int) $actor->id) {
                return $this->sendError('You are not authorized to view other cashiers shifts.', 403);
            }
            $query->where('assigned_cashier_id', $actor->id);
        } elseif ($cashierFilter !== null && $cashierFilter !== '') {
            $query->where('assigned_cashier_id', (int) $cashierFilter);
        }

        if ($request->filled('terminal_id')) {
            $query->where('terminal_id', (int) $request->input('terminal_id'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }
        if ($request->filled('start_date')) {
            $query->whereDate('opened_at', '>=', $request->input('start_date'));
        }
        if ($request->filled('end_date')) {
            $query->whereDate('opened_at', '<=', $request->input('end_date'));
        }

        $shifts = $query->orderByDesc('opened_at')->paginate($perPage);
        $shifts->getCollection()->transform(function (PosRegisterShift $shift) use ($actor) {
            $row = $shift->toArray();
            if ($this->isBlindRestrictedForShift($actor, $shift)) {
                return $this->redactBlindShiftArray($row);
            }

            return $row;
        });

        return $this->sendResponse($shifts, 'POS shifts retrieved successfully.');
    }

    public function show(int $id): JsonResponse
    {
        $actor = Auth::user();
        $shift = PosRegisterShift::with([
            'terminal:id,name,code',
            'assignedCashier:id,first_name,last_name,email',
            'closedBy:id,first_name,last_name',
            'approvedBy:id,first_name,last_name',
            'currency:id,code,symbol',
            'drawerEvents',
        ])->whereKey($id)->first();

        if (! $shift) {
            return $this->sendError('POS shift not found.', 404);
        }

        $this->assertShiftStoreAccess($shift, $actor);

        $canViewAll = $this->canActorViewExpectedCash($actor);

        if (! $canViewAll && (int) $shift->assigned_cashier_id !== (int) $actor->id) {
            return $this->sendError('You are not authorized to inspect another cashier shift.', 403);
        }

        if ($this->isBlindRestrictedForShift($actor, $shift)) {
            return $this->sendResponse(
                $this->redactBlindShiftArray($shift->toArray()),
                'POS shift details retrieved successfully.'
            );
        }

        $shift->load(['movements', 'cashCounts.items']);

        return $this->sendResponse($shift->toArray(), 'POS shift details retrieved successfully.');
    }

    public function open(Request $request): JsonResponse
    {
        $actor = Auth::user();
        $tenantId = (string) (getActiveStore()?->tenant_id ?? $actor?->tenant_id ?? '');
        if ($tenantId === '') {
            return $this->sendError('Active store tenant context is required.', 422);
        }

        $validated = $request->validate([
            'terminal_id' => ['nullable', 'integer', new TenantExists('pos_register_terminals')],
            'warehouse_id' => ['nullable', 'integer', new TenantPosEnabledWarehouse()],
            'currency_id' => ['nullable', 'integer', 'exists:currencies,id'],
            'opening_float' => ['nullable', 'numeric', 'min:0'],
            'cash_in_hand' => ['nullable', 'numeric', 'min:0'],
            'opening_notes' => ['nullable', 'string', 'max:1000'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'denominations' => ['nullable', 'array'],
        ]);

        $warehouseId = array_key_exists('warehouse_id', $validated) && $validated['warehouse_id'] !== null
            ? (int) $validated['warehouse_id']
            : null;
        if ($warehouseId !== null) {
            $warehouse = Warehouse::withoutGlobalScope('tenant')
                ->where('tenant_id', $tenantId)
                ->whereKey($warehouseId)
                ->first();

            if (! $warehouse) {
                return $this->sendError('Selected warehouse is invalid for this store.', 422);
            }
            if ($warehouse->status !== null && ! (bool) $warehouse->status) {
                return $this->sendError('The selected warehouse is archived/inactive.', 422);
            }
            if (! (bool) ($warehouse->pos_enabled ?? true)) {
                return $this->sendError('The selected warehouse is disabled for POS operations.', 422);
            }
            SalesReportQueryService::assertWarehouseStoreAccess($actor, (int) $warehouse->id);
        }

        if (array_key_exists('terminal_id', $validated) && $validated['terminal_id'] !== null) {
            $terminal = PosRegisterTerminal::withoutGlobalScope('tenant')
                ->where('tenant_id', $tenantId)
                ->whereKey((int) $validated['terminal_id'])
                ->where('is_active', true)
                ->first();
            if (! $terminal) {
                return $this->sendError('Selected POS register terminal is invalid or inactive for this store.', 422);
            }
            if ($warehouseId !== null && $terminal->warehouse_id !== null && (int) $terminal->warehouse_id !== $warehouseId) {
                return $this->sendError('Selected POS register terminal does not belong to the specified warehouse.', 422);
            }
        }

        try {
            $shift = $this->shiftService->openShift($actor, $tenantId, $validated);
        } catch (ConflictHttpException $e) {
            return $this->sendError($e->getMessage(), 409);
        }

        return $this->sendResponse($shift, 'POS register shift opened successfully.');
    }

    public function recordMovement(Request $request): JsonResponse
    {
        $actor = Auth::user();
        $tenantId = (string) (getActiveStore()?->tenant_id ?? $actor?->tenant_id ?? '');
        if ($tenantId === '') {
            return $this->sendError('Active store tenant context is required.', 422);
        }

        if (! $this->settingsService->isEnabled($tenantId)) {
            return $this->sendError('Cash Drawer is currently disabled for this store.', 422);
        }

        $config = $this->settingsService->getResolvedConfig($tenantId);
        if (! $config['cash_in_out']) {
            return $this->sendError('Cash In / Cash Out is disabled in POS Cash Drawer settings.', 422);
        }

        $validated = $request->validate([
            'shift_id' => ['nullable', 'integer', new TenantExists('pos_register_shifts')],
            'movement_type' => ['required', 'string', 'in:cash_in,cash_out'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
            'reason_code' => ['nullable', 'string', 'max:50'],
            'denominations' => ['nullable', 'array'],
        ]);

        $shift = ! empty($validated['shift_id'])
            ? PosRegisterShift::whereKey((int) $validated['shift_id'])->first()
            : $this->shiftService->getCurrentOpenShift($tenantId, (int) $actor->id);

        if (! $shift) {
            return $this->sendError('No active open POS shift found.', 404);
        }

        $this->assertShiftStoreAccess($shift, $actor);

        $isSupervisor = $actor->hasRole([Role::SUPER_ADMIN, Role::ADMIN])
            || $actor->hasAnyPermission(['manage_pos_screen', 'view_all_pos_shifts']);
        if ((int) $shift->assigned_cashier_id !== (int) $actor->id && ! $isSupervisor) {
            return $this->sendError('Cannot post cash movements to another cashier shift.', 403);
        }

        $direction = $validated['movement_type'] === 'cash_out' ? 'out' : 'in';
        try {
            $movement = $this->shiftService->recordMovement(
                $shift,
                $actor,
                $validated['movement_type'],
                $direction,
                (float) $validated['amount'],
                [
                    'reason' => $validated['reason'],
                    'reason_code' => $validated['reason_code'] ?? null,
                    'denominations' => $validated['denominations'] ?? null,
                    'idempotency_key' => $request->header('Idempotency-Key'),
                ]
            );
        } catch (ConflictHttpException $e) {
            return $this->sendError($e->getMessage(), 409);
        }

        return $this->sendResponse($movement, 'Cash drawer movement recorded successfully.');
    }

    public function close(Request $request, int $id): JsonResponse
    {
        $actor = Auth::user();
        $shift = PosRegisterShift::whereKey($id)->first();
        if (! $shift) {
            return $this->sendError('POS shift not found.', 404);
        }

        $this->assertShiftStoreAccess($shift, $actor);

        $isSupervisor = $actor->hasRole([Role::SUPER_ADMIN, Role::ADMIN])
            || $actor->hasAnyPermission(['manage_pos_screen', 'manage_sale', 'approve_shift_reconciliation']);
        if ((int) $shift->assigned_cashier_id !== (int) $actor->id && ! $isSupervisor) {
            return $this->sendError('You are not authorized to close another cashier shift.', 403);
        }

        $validated = $request->validate([
            'counted_closing_cash' => ['nullable', 'numeric', 'min:0'],
            'cash_in_hand_while_closing' => ['nullable', 'numeric', 'min:0'],
            'closing_notes' => ['nullable', 'string', 'max:1000'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'denominations' => ['nullable', 'array'],
        ]);

        $closed = $this->shiftService->closeShift($shift, $actor, $validated);
        if ($this->isBlindRestrictedForShift($actor, $closed)) {
            return $this->sendResponse(
                $this->redactBlindShiftArray($closed->toArray()),
                'POS shift closed successfully.'
            );
        }

        return $this->sendResponse($closed, 'POS shift closed successfully.');
    }

    public function reconcile(Request $request, int $id): JsonResponse
    {
        $actor = Auth::user();
        $shift = PosRegisterShift::whereKey($id)->first();
        if (! $shift) {
            return $this->sendError('POS shift not found.', 404);
        }

        $this->assertShiftStoreAccess($shift, $actor);

        $validated = $request->validate([
            'status' => ['nullable', 'string', 'in:reconciled,disputed'],
            'approval_notes' => ['required', 'string', 'min:3', 'max:1000'],
            'recount_denominations' => ['nullable', 'array'],
            'resolve_dispute' => ['nullable', 'boolean'],
        ]);

        $reconciled = $this->shiftService->reconcileShift($shift, $actor, $validated);

        return $this->sendResponse($reconciled, 'POS shift reconciliation updated successfully.');
    }

    public function recordEvent(Request $request): JsonResponse
    {
        $actor = Auth::user();
        $tenantId = (string) (getActiveStore()?->tenant_id ?? $actor?->tenant_id ?? '');
        if ($tenantId === '') {
            return $this->sendError('Active store tenant context is required.', 422);
        }

        if (! $this->settingsService->isEnabled($tenantId)) {
            return $this->sendError('Cash Drawer is currently disabled for this store.', 422);
        }

        $validated = $request->validate([
            'shift_id' => ['nullable', 'integer', new TenantExists('pos_register_shifts')],
            'terminal_id' => ['nullable', 'integer', new TenantExists('pos_register_terminals')],
            'device_id' => ['nullable', 'integer', new TenantExists('cash_drawer_devices')],
            'trigger_type' => ['required', 'string', 'in:sale_checkout,refund,cash_in,cash_out,shift_open,shift_close,manual_open,device_test'],
            'execution_mode' => ['required', 'string', 'in:hardware_escpos,manual'],
            'status' => ['nullable', 'string', 'in:hardware_confirmed,hardware_failed,manual_recorded,logged'],
            'reference_type' => ['nullable', 'string', 'max:40'],
            'reference_id' => ['nullable', 'integer'],
            'reason' => ['nullable', 'string', 'max:500'],
            'error_message' => ['nullable', 'string', 'max:500'],
        ]);

        $config = $this->settingsService->getResolvedConfig($tenantId);
        if (
            ($config['mode'] ?? CashDrawerDevice::MODE_HYBRID) === CashDrawerDevice::MODE_MANUAL
            && (
                $validated['execution_mode'] === CashDrawerEvent::EXECUTION_HARDWARE_ESCPOS
                || $validated['trigger_type'] === CashDrawerEvent::TRIGGER_DEVICE_TEST
            )
        ) {
            return $this->sendError('Physical hardware drawer operations are disabled while Cash Drawer is in Manual mode.', 422);
        }

        if (! empty($validated['device_id'])) {
            $device = CashDrawerDevice::whereKey((int) $validated['device_id'])->first();
            if (
                $device
                && $device->drawer_mode === CashDrawerDevice::MODE_MANUAL
                && (
                    $validated['execution_mode'] === CashDrawerEvent::EXECUTION_HARDWARE_ESCPOS
                    || $validated['trigger_type'] === CashDrawerEvent::TRIGGER_DEVICE_TEST
                )
            ) {
                return $this->sendError('Selected cash drawer device is configured for Manual mode only.', 422);
            }
        }

        $isSupervisor = $actor->hasRole([Role::SUPER_ADMIN, Role::ADMIN])
            || $actor->hasAnyPermission(['manage_setting', 'manage_pos_screen', 'view_all_pos_shifts', 'approve_shift_reconciliation']);

        if (
            $validated['trigger_type'] === CashDrawerEvent::TRIGGER_MANUAL_OPEN
            && ! $actor->hasRole([Role::SUPER_ADMIN, Role::ADMIN])
            && ! $actor->hasAnyPermission(['open_cash_drawer_manual', 'manage_pos_screen'])
        ) {
            return $this->sendError('You do not have permission to perform a manual cash drawer open.', 403);
        }

        if (
            $validated['trigger_type'] === CashDrawerEvent::TRIGGER_DEVICE_TEST
            && ! $actor->hasRole([Role::SUPER_ADMIN, Role::ADMIN])
            && ! $actor->hasAnyPermission(['manage_setting', 'manage_pos_screen'])
        ) {
            return $this->sendError('You do not have permission to test hardware cash drawer devices.', 403);
        }

        if (! empty($validated['shift_id'])) {
            $targetShift = PosRegisterShift::whereKey((int) $validated['shift_id'])->first();
            if ($targetShift) {
                $this->assertShiftStoreAccess($targetShift, $actor);
            }
            if ($targetShift && (int) $targetShift->assigned_cashier_id !== (int) $actor->id && ! $isSupervisor) {
                return $this->sendError('You are not authorized to record cash drawer events on another cashier shift.', 403);
            }
        }

        try {
            $event = $this->shiftService->recordDrawerEvent($actor, $tenantId, array_merge($validated, [
                'idempotency_key' => $request->header('Idempotency-Key'),
            ]));
        } catch (ConflictHttpException $e) {
            return $this->sendError($e->getMessage(), 409);
        }

        return $this->sendResponse($event, 'Cash drawer event logged successfully.');
    }

    public function reports(Request $request): JsonResponse
    {
        $actor = Auth::user();
        $tenantId = (string) (getActiveStore()?->tenant_id ?? $actor?->tenant_id ?? '');
        if ($tenantId === '') {
            return $this->sendError('Active store tenant context is required.', 422);
        }

        $payload = app(CashDrawerReportService::class)->buildReport($actor, $tenantId, $request);

        return $this->sendResponse($payload, 'Cash drawer report retrieved successfully.');
    }
}
