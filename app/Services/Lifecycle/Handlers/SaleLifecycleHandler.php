<?php

namespace App\Services\Lifecycle\Handlers;

use App\Models\CashDrawerMovement;
use App\Models\Hold;
use App\Models\PaymentMethod;
use App\Models\PosRegisterShift;
use App\Models\Quotation;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\SalesPayment;
use App\Models\User;
use App\Services\CashDrawer\CashDrawerSettingsService;
use App\Services\CashDrawer\CashDrawerShiftService;
use App\Services\InventoryCostingService;
use App\Services\Lifecycle\ApprovalWorkflowService;
use App\Services\Lifecycle\DependencyInspectorService;
use App\Services\Lifecycle\LifecycleAction;
use App\Services\Lifecycle\LifecycleResult;
use App\Services\NotificationService;
use App\Services\PlanFeatureService;
use App\Services\StockMovementService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class SaleLifecycleHandler extends BaseLifecycleHandler
{
    public function __construct(
        DependencyInspectorService $inspector,
        PlanFeatureService $planFeatureService,
        private StockMovementService $stockService,
        private InventoryCostingService $costingService,
        private ApprovalWorkflowService $approvalService
    ) {
        parent::__construct($inspector, $planFeatureService);
    }

    public function entityTypes(): array
    {
        return ['sale', 'sales_payment', 'sale_return', 'quotation', 'hold'];
    }

    public function resolveRecord(string $entityType, int|string $id, User $actor, bool $lockForUpdate = false): ?Model
    {
        if ($entityType === 'sales_payment') {
            $query = SalesPayment::whereKey($id)->whereHas('sale', function ($q) use ($actor) {
                if (! $actor->hasRole(\App\Models\Role::SUPER_ADMIN)) {
                    $q->withoutGlobalScope('tenant')->where('tenant_id', $actor->tenant_id);
                }
            });
            if ($lockForUpdate) {
                $query->lockForUpdate();
            }

            return $query->first();
        }

        $modelClass = match ($entityType) {
            'sale' => Sale::class,
            'sale_return' => SaleReturn::class,
            'quotation' => Quotation::class,
            'hold' => Hold::class,
        };

        $query = $this->resolveTenantScopedQuery($modelClass, $id, $actor, $lockForUpdate);
        if ($entityType === 'sale') {
            $query->with(['saleItems', 'payments']);
        } elseif ($entityType === 'sale_return') {
            $query->with('saleReturnItems');
        } elseif ($entityType === 'hold') {
            $query->with('holdItems');
        }

        return $query->first();
    }

    public function authorize(string $entityType, Model $record, string $action, User $actor): void
    {
        $this->assertPlanFeature($actor, 'pos_management');

        if ($entityType === 'sale') {
            \App\Services\Reporting\SalesReportQueryService::assertWarehouseStoreAccess(
                $actor,
                (int) $record->getAttribute('warehouse_id')
            );
        } elseif ($entityType === 'sales_payment') {
            $sale = Sale::query()->find($record->getAttribute('sale_id'));
            if ($sale) {
                \App\Services\Reporting\SalesReportQueryService::assertWarehouseStoreAccess(
                    $actor,
                    (int) $sale->warehouse_id
                );
            }
        } elseif ($entityType === 'sale_return') {
            \App\Services\Reporting\SalesReportQueryService::assertWarehouseStoreAccess(
                $actor,
                (int) $record->getAttribute('warehouse_id')
            );
        }

        match ($entityType) {
            'sale' => match ($action) {
                'view' => $this->assertAnyPermission($actor, ['view_sale', 'manage_sale', 'view_pos_screen', 'manage_pos_screen']),
                LifecycleAction::VOID => $this->assertAnyPermission($actor, ['void_sales', 'delete_sale', 'manage_sale']),
                LifecycleAction::REVERSE, LifecycleAction::HARD_DELETE => $this->assertAnyPermission($actor, ['reverse_sales', 'void_sales', 'delete_sale', 'manage_sale']),
                default => $this->assertAnyPermission($actor, ['edit_sale', 'manage_sale']),
            },
            'sales_payment' => match ($action) {
                'view' => $this->assertAnyPermission($actor, ['view_sale', 'manage_sale']),
                default => $this->assertAnyPermission($actor, ['reverse_sales', 'edit_sale', 'manage_sale']),
            },
            'sale_return' => match ($action) {
                'view' => $this->assertAnyPermission($actor, ['view_sale_return', 'manage_sale_return']),
                LifecycleAction::VOID, LifecycleAction::REVERSE, LifecycleAction::HARD_DELETE => $this->assertAnyPermission($actor, ['reverse_sales', 'delete_sale_return', 'manage_sale_return']),
                default => $this->assertAnyPermission($actor, ['edit_sale_return', 'manage_sale_return']),
            },
            'quotation' => match ($action) {
                'view' => $this->assertAnyPermission($actor, ['view_quotations', 'manage_quotations']),
                LifecycleAction::VOID, LifecycleAction::HARD_DELETE => $this->assertAnyPermission($actor, ['delete_quotations', 'manage_quotations', 'void_sales']),
                default => $this->assertAnyPermission($actor, ['edit_quotations', 'manage_quotations']),
            },
            'hold' => $this->assertAnyPermission($actor, ['view_pos_screen', 'manage_pos_screen', 'manage_sale', 'void_sales']),
        };
    }

    public function execute(string $entityType, Model $record, string $action, User $actor, array $payload = []): LifecycleResult
    {
        return match ($entityType) {
            'sale' => $this->executeSale($record, $action, $actor, $payload),
            'sales_payment' => $this->executeSalesPayment($record, $action, $actor, $payload),
            'sale_return' => $this->executeSaleReturn($record, $action, $actor, $payload),
            'quotation' => $this->executeQuotation($record, $action, $actor, $payload),
            'hold' => $this->executeHold($record, $action, $actor, $payload),
        };
    }

    private function executeSale(Sale $sale, string $action, User $actor, array $payload): LifecycleResult
    {
        $inspection = $this->inspect('sale', $sale, $actor);

        if ($action === LifecycleAction::HARD_DELETE) {
            return $this->blockedFromInspection($action, $inspection);
        }

        if (! in_array($action, [LifecycleAction::VOID, LifecycleAction::REVERSE], true)) {
            return LifecycleResult::blocked($action, "Unsupported action {$action} for sale.", 'UNSUPPORTED_LIFECYCLE_ACTION', 422);
        }

        if ($action === LifecycleAction::VOID && ! ($inspection['can_void'] ?? false)) {
            return $this->blockedFromInspection($action, $inspection);
        }
        if ($action === LifecycleAction::REVERSE && ! ($inspection['can_reverse'] ?? false)) {
            return $this->blockedFromInspection($action, $inspection);
        }

        $reason = trim((string) ($payload['reason'] ?? ($action === LifecycleAction::VOID ? 'Sale voided' : 'Sale reversed')));
        $pairs = [];
        foreach ($sale->saleItems as $saleItem) {
            $pairs[] = ['warehouse_id' => (int) $sale->warehouse_id, 'product_id' => (int) $saleItem->product_id];
        }
        if (! empty($pairs)) {
            $this->stockService->lockStockRows($pairs);
        }

        $movementPrefix = $action === LifecycleAction::VOID ? 'sale_void_reversal' : 'sale_reversal';
        $relatedIds = ['stock_movement_sale_id' => $sale->id, 'reversed_payment_ids' => []];

        foreach ($sale->saleItems as $saleItem) {
            $restoredUnitCost = $saleItem->product_cost !== null ? (float) $saleItem->product_cost : null;
            $this->costingService->restoreLayer(
                (int) $sale->warehouse_id,
                (int) $saleItem->product_id,
                (float) $saleItem->quantity,
                $restoredUnitCost,
                $movementPrefix,
                (int) $sale->id,
                (int) $saleItem->id,
                now(),
                $sale->tenant_id
            );
            $this->stockService->reverse(
                (int) $sale->warehouse_id,
                (int) $saleItem->product_id,
                (float) $saleItem->quantity,
                $movementPrefix,
                Sale::class,
                (int) $sale->id,
                $restoredUnitCost,
                ucfirst(str_replace('_', ' ', $movementPrefix)) . ' (' . ($sale->reference_code ?? ('#' . $sale->id)) . '): ' . $reason
            );
        }

        // Preserve original SalesPayment rows and post compensating reversal entries
        foreach ($sale->payments as $payment) {
            $pState = (string) ($payment->lifecycle_state ?: 'posted');
            $pType = (string) ($payment->entry_type ?: 'payment');
            if ($pType !== 'payment' || in_array($pState, ['voided', 'reversed'], true)) {
                continue;
            }
            $reversalPayment = $this->createCompensatingSalesPayment($payment, $actor, $reason);
            $relatedIds['reversed_payment_ids'][] = $reversalPayment->id;
        }

        $targetState = $action === LifecycleAction::VOID ? 'voided' : 'reversed';
        $updates = [
            'lifecycle_state' => $targetState,
            'lifecycle_reason' => mb_substr($reason, 0, 500),
        ];
        if ($targetState === 'voided' && Schema::hasColumn('sales', 'voided_at')) {
            $updates['voided_at'] = now();
            $updates['voided_by'] = $actor->id;
        } elseif ($targetState === 'reversed' && Schema::hasColumn('sales', 'reversed_at')) {
            $updates['reversed_at'] = now();
            $updates['reversed_by'] = $actor->id;
        }

        if ($this->approvalService->isSaleInClosedRegister($sale)) {
            $relatedIds['closed_register_impact'] = true;
        }

        $sale->forceFill($updates)->save();

        try {
            app(NotificationService::class)->notify([
                'tenant_id' => $sale->tenant_id,
                'category' => \App\Models\SystemNotification::CATEGORY_SALES,
                'event_type' => $targetState === 'voided' ? 'sale_voided' : 'sale_reversed',
                'priority' => \App\Models\SystemNotification::PRIORITY_HIGH,
                'title' => $targetState === 'voided' ? 'Sale Voided' : 'Sale Reversed',
                'message' => sprintf(
                    'Sale %s (total %s) was %s and stock/payments reversed. Reason: %s',
                    $sale->reference_code ?? ('#' . $sale->id),
                    number_format((float) ($sale->grand_total ?? 0), 2),
                    $targetState,
                    $reason
                ),
                'action_url' => '/user/sales',
                'entity_type' => 'sale',
                'entity_id' => $sale->id,
                'required_permission' => 'manage_sale',
            ]);
        } catch (\Throwable) {
        }

        return LifecycleResult::ok(
            $action,
            $targetState === 'voided'
                ? 'Sale voided and compensating stock/payment reversals recorded.'
                : 'Sale reversed with compensating stock, FIFO, and payment reversals.',
            [
                'record' => $sale->fresh(['saleItems', 'payments']),
                'related_transaction_ids' => $relatedIds,
            ]
        );
    }

    private function executeSalesPayment(SalesPayment $payment, string $action, User $actor, array $payload): LifecycleResult
    {
        $inspection = $this->inspect('sales_payment', $payment, $actor);

        if ($action === LifecycleAction::HARD_DELETE) {
            return $this->blockedFromInspection($action, $inspection);
        }

        if ($action !== LifecycleAction::REVERSE) {
            return LifecycleResult::blocked($action, "Unsupported action {$action} for sales payment.", 'UNSUPPORTED_LIFECYCLE_ACTION', 422);
        }

        if (! ($inspection['can_reverse'] ?? false)) {
            return $this->blockedFromInspection($action, $inspection);
        }

        $reason = trim((string) ($payload['reason'] ?? 'Customer payment reversed'));
        $sale = Sale::withoutGlobalScope('tenant')->whereKey($payment->sale_id)->lockForUpdate()->firstOrFail();

        $reversal = $this->createCompensatingSalesPayment($payment, $actor, $reason);

        $activePaid = (float) SalesPayment::where('sale_id', $sale->id)
            ->where(fn ($q) => $q->where('entry_type', 'payment')->orWhereNull('entry_type'))
            ->where(fn ($q) => $q->whereNotIn('lifecycle_state', ['voided', 'reversed'])->orWhereNull('lifecycle_state'))
            ->sum('amount');

        $status = $activePaid <= 0.0001
            ? Sale::UNPAID
            : (round($activePaid, 2) >= round((float) $sale->grand_total, 2) ? Sale::PAID : Sale::PARTIAL_PAID);

        $latestActive = SalesPayment::where('sale_id', $sale->id)
            ->where(fn ($q) => $q->where('entry_type', 'payment')->orWhereNull('entry_type'))
            ->where(fn ($q) => $q->whereNotIn('lifecycle_state', ['voided', 'reversed'])->orWhereNull('lifecycle_state'))
            ->latest('id')
            ->first();

        $sale->update([
            'payment_status' => $status,
            'paid_amount' => round($activePaid, 2),
            'payment_type' => $latestActive?->payment_type,
        ]);

        return LifecycleResult::ok($action, 'Customer payment reversed with compensating entry.', [
            'record' => $reversal,
            'related_transaction_ids' => ['sale_id' => $sale->id, 'reversal_payment_id' => $reversal->id],
        ]);
    }

    private function createCompensatingSalesPayment(SalesPayment $original, User $actor, string $reason): SalesPayment
    {
        $updates = ['lifecycle_state' => 'reversed'];
        if (Schema::hasColumn('sales_payments', 'reversed_at')) {
            $updates['reversed_at'] = now();
        }
        if (Schema::hasColumn('sales_payments', 'reversed_by')) {
            $updates['reversed_by'] = $actor->id;
        }
        if (Schema::hasColumn('sales_payments', 'lifecycle_reason')) {
            $updates['lifecycle_reason'] = mb_substr($reason, 0, 500);
        }
        $original->forceFill($updates)->save();

        $revData = [
            'sale_id' => $original->sale_id,
            'reference' => 'REV-' . ($original->reference ?: $original->id),
            'payment_date' => now()->toDateString(),
            'payment_type' => $original->payment_type,
            'amount' => -abs((float) $original->amount),
            'received_amount' => 0,
        ];
        if (Schema::hasColumn('sales_payments', 'entry_type')) {
            $revData['entry_type'] = 'reversal';
        }
        if (Schema::hasColumn('sales_payments', 'reverses_payment_id')) {
            $revData['reverses_payment_id'] = $original->id;
        }
        if (Schema::hasColumn('sales_payments', 'lifecycle_state')) {
            $revData['lifecycle_state'] = 'posted';
        }
        if (Schema::hasColumn('sales_payments', 'lifecycle_reason')) {
            $revData['lifecycle_reason'] = mb_substr($reason, 0, 500);
        }

        $openOriginalShift = null;
        if (! empty($original->shift_id) && Schema::hasTable('pos_register_shifts')) {
            $candidateShift = PosRegisterShift::withoutGlobalScope('tenant')
                ->whereKey((int) $original->shift_id)
                ->first();
            if ($candidateShift && $candidateShift->isOpen()) {
                $openOriginalShift = $candidateShift;
                if (Schema::hasColumn('sales_payments', 'shift_id')) {
                    $revData['shift_id'] = $candidateShift->id;
                }
            }
        }

        $reversal = SalesPayment::create($revData);

        $reversedAmount = abs((float) $original->amount);
        if (
            $openOriginalShift
            && $reversedAmount > 0
            && Schema::hasTable('cash_drawer_movements')
            && app(CashDrawerSettingsService::class)->isEnabled((string) $openOriginalShift->tenant_id)
        ) {
            $method = $original->payment_type
                ? PaymentMethod::withoutGlobalScope('tenant')->whereKey((int) $original->payment_type)->first()
                : null;
            if ($method && $method->isCashMethod()) {
                app(CashDrawerShiftService::class)->recordMovement(
                    $openOriginalShift,
                    $actor,
                    CashDrawerMovement::TYPE_PAYMENT_REVERSAL,
                    CashDrawerMovement::DIRECTION_OUT,
                    $reversedAmount,
                    [
                        'reference_type' => 'sales_payment',
                        'reference_id' => $reversal->id,
                        'reason' => 'Reversal of cash payment #' . $original->id . ': ' . mb_substr($reason, 0, 300),
                    ]
                );
            }
        }

        return $reversal;
    }

    private function executeSaleReturn(SaleReturn $saleReturn, string $action, User $actor, array $payload): LifecycleResult
    {
        $inspection = $this->inspect('sale_return', $saleReturn, $actor);

        if ($action === LifecycleAction::HARD_DELETE) {
            return $this->blockedFromInspection($action, $inspection);
        }

        if (! in_array($action, [LifecycleAction::VOID, LifecycleAction::REVERSE], true)) {
            return LifecycleResult::blocked($action, "Unsupported action {$action} for sale return.", 'UNSUPPORTED_LIFECYCLE_ACTION', 422);
        }

        if ($action === LifecycleAction::VOID && ! ($inspection['can_void'] ?? false)) {
            return $this->blockedFromInspection($action, $inspection);
        }
        if ($action === LifecycleAction::REVERSE && ! ($inspection['can_reverse'] ?? false)) {
            return $this->blockedFromInspection($action, $inspection);
        }

        $reason = trim((string) ($payload['reason'] ?? 'Sale return reversed'));
        $sale = $saleReturn->sale_id
            ? Sale::withoutGlobalScope('tenant')->whereKey($saleReturn->sale_id)->lockForUpdate()->first()
            : null;

        if ($action === LifecycleAction::REVERSE && (int) $saleReturn->status === SaleReturn::RECEIVED) {
            $pairs = [];
            foreach ($saleReturn->saleReturnItems as $item) {
                $pairs[] = ['warehouse_id' => (int) $saleReturn->warehouse_id, 'product_id' => (int) $item->product_id];
            }
            $this->stockService->lockStockRows($pairs);

            foreach ($saleReturn->saleReturnItems as $saleReturnItem) {
                $this->stockService->reverse(
                    (int) $saleReturn->warehouse_id,
                    (int) $saleReturnItem->product_id,
                    -(float) $saleReturnItem->quantity,
                    'sale_return_reversal',
                    SaleReturn::class,
                    (int) $saleReturn->id,
                    null,
                    'Sale return reversal (' . ($saleReturn->reference_code ?? ('#' . $saleReturn->id)) . '): ' . $reason,
                    'Cannot reverse sale return: insufficient stock available to reverse returned quantity.'
                );
                $this->costingService->reduceOrReverseSourceLayer(
                    SaleReturn::class,
                    (int) $saleReturn->id,
                    (int) $saleReturnItem->id,
                    (int) $saleReturn->warehouse_id,
                    (int) $saleReturnItem->product_id,
                    (float) $saleReturnItem->quantity
                );
            }
            $this->costingService->markSourceLayersReversed(SaleReturn::class, (int) $saleReturn->id);
        }

        $targetState = $action === LifecycleAction::VOID ? 'voided' : 'reversed';
        $updates = ['lifecycle_state' => $targetState];
        $timeCol = $targetState === 'voided' ? 'voided_at' : 'reversed_at';
        $byCol = $targetState === 'voided' ? 'voided_by' : 'reversed_by';
        if (Schema::hasColumn('sales_return', $timeCol)) {
            $updates[$timeCol] = now();
        }
        if (Schema::hasColumn('sales_return', $byCol)) {
            $updates[$byCol] = $actor->id;
        }
        if (Schema::hasColumn('sales_return', 'lifecycle_reason')) {
            $updates['lifecycle_reason'] = mb_substr($reason, 0, 500);
        }
        $saleReturn->forceFill($updates)->save();

        // Restore drawer expected balance if a cash refund movement was recorded on a still-open shift
        if (
            Schema::hasTable('cash_drawer_movements')
            && Schema::hasTable('pos_register_shifts')
            && ! empty($saleReturn->shift_id)
        ) {
            $shift = PosRegisterShift::withoutGlobalScope('tenant')
                ->whereKey((int) $saleReturn->shift_id)
                ->first();
            if ($shift && $shift->isOpen() && app(CashDrawerSettingsService::class)->isEnabled((string) $shift->tenant_id)) {
                $refundedMinor = (int) CashDrawerMovement::withoutGlobalScope('tenant')
                    ->where('shift_id', $shift->id)
                    ->where('movement_type', CashDrawerMovement::TYPE_REFUND_CASH)
                    ->where('reference_type', 'sale_return')
                    ->where('reference_id', $saleReturn->id)
                    ->sum('amount_minor');

                if ($refundedMinor > 0) {
                    $alreadyReversedMinor = (int) CashDrawerMovement::withoutGlobalScope('tenant')
                        ->where('shift_id', $shift->id)
                        ->where('movement_type', CashDrawerMovement::TYPE_RECONCILIATION_ADJUSTMENT)
                        ->where('direction', CashDrawerMovement::DIRECTION_IN)
                        ->where('reference_type', 'sale_return_reversal')
                        ->where('reference_id', $saleReturn->id)
                        ->sum('amount_minor');

                    $compensateMinor = max(0, $refundedMinor - $alreadyReversedMinor);
                    if ($compensateMinor > 0) {
                        app(CashDrawerShiftService::class)->recordMovement(
                            $shift,
                            $actor,
                            CashDrawerMovement::TYPE_RECONCILIATION_ADJUSTMENT,
                            CashDrawerMovement::DIRECTION_IN,
                            \App\Services\CashDrawer\DenominationService::fromMinor($compensateMinor),
                            [
                                'reference_type' => 'sale_return_reversal',
                                'reference_id' => $saleReturn->id,
                                'reason' => "Refund reversal ({$targetState}) for " . ($saleReturn->reference_code ?? ('SR-' . $saleReturn->id)) . ': ' . mb_substr($reason, 0, 250),
                            ]
                        );
                    }
                }
            }
        }

        if ($sale) {
            $hasOtherActive = SaleReturn::withoutGlobalScope('tenant')
                ->where('sale_id', $sale->id)
                ->where('id', '!=', $saleReturn->id)
                ->where(fn ($q) => $q->whereNotIn('lifecycle_state', ['voided', 'reversed'])->orWhereNull('lifecycle_state'))
                ->exists();
            $sale->update(['is_return' => $hasOtherActive ? 1 : 0]);
        }

        return LifecycleResult::ok($action, "Sale return {$targetState} successfully.", [
            'record' => $saleReturn->fresh('saleReturnItems'),
        ]);
    }

    private function executeQuotation(Quotation $quotation, string $action, User $actor, array $payload): LifecycleResult
    {
        $inspection = $this->inspect('quotation', $quotation, $actor);

        if ($action === LifecycleAction::HARD_DELETE) {
            if (! ($inspection['can_delete'] ?? false)) {
                return $this->blockedFromInspection($action, $inspection);
            }
            $quotation->quotationItems()->delete();
            $quotation->delete();

            return LifecycleResult::ok($action, 'Draft quotation deleted permanently.');
        }

        if ($action === LifecycleAction::VOID) {
            if (! ($inspection['can_void'] ?? false)) {
                return $this->blockedFromInspection($action, $inspection);
            }
            $reason = trim((string) ($payload['reason'] ?? 'Quotation voided'));
            $updates = ['lifecycle_state' => 'voided'];
            if (Schema::hasColumn('quotations', 'voided_at')) {
                $updates['voided_at'] = now();
                $updates['voided_by'] = $actor->id;
                $updates['lifecycle_reason'] = mb_substr($reason, 0, 500);
            }
            $quotation->forceFill($updates)->save();

            return LifecycleResult::ok($action, 'Quotation voided successfully.', ['record' => $quotation->fresh()]);
        }

        return LifecycleResult::blocked($action, "Unsupported action {$action} for quotation.", 'UNSUPPORTED_LIFECYCLE_ACTION', 422);
    }

    private function executeHold(Hold $hold, string $action, User $actor, array $payload): LifecycleResult
    {
        if (! in_array($action, [LifecycleAction::HARD_DELETE, LifecycleAction::VOID], true)) {
            return LifecycleResult::blocked($action, "Unsupported action {$action} for hold.", 'UNSUPPORTED_LIFECYCLE_ACTION', 422);
        }

        $hold->holdItems()->delete();
        $hold->delete();

        return LifecycleResult::ok($action, __('messages.success.hold_deleted'));
    }
}
