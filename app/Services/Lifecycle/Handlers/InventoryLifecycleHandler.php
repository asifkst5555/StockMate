<?php

namespace App\Services\Lifecycle\Handlers;

use App\Models\Adjustment;
use App\Models\AdjustmentItem;
use App\Models\Product;
use App\Models\Transfer;
use App\Models\User;
use App\Models\Warehouse;
use App\Repositories\TransferRepository;
use App\Services\InventoryCostingService;
use App\Services\Lifecycle\DependencyInspectorService;
use App\Services\Lifecycle\LifecycleAction;
use App\Services\Lifecycle\LifecycleResult;
use App\Services\PlanFeatureService;
use App\Services\StockMovementService;
use App\Services\Subscription\SubscriptionQuotaService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class InventoryLifecycleHandler extends BaseLifecycleHandler
{
    public function __construct(
        DependencyInspectorService $inspector,
        PlanFeatureService $planFeatureService,
        private StockMovementService $stockService,
        private InventoryCostingService $costingService,
        private TransferRepository $transferRepository,
        private SubscriptionQuotaService $quotaService
    ) {
        parent::__construct($inspector, $planFeatureService);
    }

    public function entityTypes(): array
    {
        return ['warehouse', 'adjustment', 'transfer'];
    }

    public function resolveRecord(string $entityType, int|string $id, User $actor, bool $lockForUpdate = false): ?Model
    {
        return match ($entityType) {
            'warehouse' => $this->resolveTenantScopedQuery(Warehouse::class, $id, $actor, $lockForUpdate)->first(),
            'adjustment' => $this->resolveTenantScopedQuery(Adjustment::class, $id, $actor, $lockForUpdate)->with('adjustmentItems')->first(),
            'transfer' => $this->resolveTenantScopedQuery(Transfer::class, $id, $actor, $lockForUpdate)->with('transferItems')->first(),
        };
    }

    public function authorize(string $entityType, Model $record, string $action, User $actor): void
    {
        if ($entityType === 'warehouse') {
            $this->assertPlanFeature($actor, 'inventory_management');
            match ($action) {
                'view' => $this->assertAnyPermission($actor, ['view_warehouses', 'manage_warehouses']),
                LifecycleAction::HARD_DELETE => $this->assertAnyPermission($actor, ['delete_warehouses', 'manage_warehouses']),
                LifecycleAction::ARCHIVE => $this->assertAnyPermission($actor, ['archive_master_data', 'edit_warehouses', 'manage_warehouses']),
                LifecycleAction::RESTORE => $this->assertAnyPermission($actor, ['restore_master_data', 'edit_warehouses', 'manage_warehouses']),
                default => $this->assertAnyPermission($actor, ['edit_warehouses', 'manage_warehouses']),
            };

            return;
        }

        if ($entityType === 'adjustment') {
            $this->assertPlanFeature($actor, 'adjustments');
            match ($action) {
                'view' => $this->assertAnyPermission($actor, ['view_adjustments', 'manage_adjustments']),
                LifecycleAction::REVERSE, LifecycleAction::HARD_DELETE => $this->assertAnyPermission($actor, ['reverse_inventory_transactions', 'delete_adjustments', 'manage_adjustments']),
                default => $this->assertAnyPermission($actor, ['manage_stock_adjustments', 'edit_adjustments', 'manage_adjustments']),
            };

            return;
        }

        // transfer
        $this->assertPlanFeature($actor, 'inventory_management');
        match ($action) {
            'view' => $this->assertAnyPermission($actor, ['view_transfers', 'manage_transfers']),
            LifecycleAction::VOID, LifecycleAction::REVERSE, LifecycleAction::HARD_DELETE => $this->assertAnyPermission($actor, ['reverse_inventory_transactions', 'delete_transfers', 'manage_transfers']),
            default => $this->assertAnyPermission($actor, ['edit_transfers', 'manage_transfers']),
        };
    }

    public function execute(string $entityType, Model $record, string $action, User $actor, array $payload = []): LifecycleResult
    {
        return match ($entityType) {
            'warehouse' => $this->handleGenericMasterLifecycle(
                entityType: 'warehouse',
                record: $record,
                action: $action,
                actor: $actor,
                payload: $payload,
                flagColumn: 'status',
                beforeRestoreCallback: fn () => $this->quotaService->assertCanCreate($actor, SubscriptionQuotaService::RESOURCE_WAREHOUSES)
            ),
            'adjustment' => $this->executeAdjustment($record, $action, $actor, $payload),
            'transfer' => $this->executeTransfer($record, $action, $actor, $payload),
        };
    }

    private function executeAdjustment(Adjustment $adjustment, string $action, User $actor, array $payload): LifecycleResult
    {
        $inspection = $this->inspect('adjustment', $adjustment, $actor);

        if ($action === LifecycleAction::HARD_DELETE) {
            return $this->blockedFromInspection($action, $inspection);
        }

        if ($action !== LifecycleAction::REVERSE) {
            return LifecycleResult::blocked($action, "Unsupported action {$action} for adjustment.", 'UNSUPPORTED_LIFECYCLE_ACTION', 422);
        }

        if (! ($inspection['can_reverse'] ?? false)) {
            return $this->blockedFromInspection($action, $inspection);
        }

        $pairs = [];
        foreach ($adjustment->adjustmentItems as $item) {
            $pairs[] = ['warehouse_id' => (int) $adjustment->warehouse_id, 'product_id' => (int) $item->product_id];
        }
        $this->stockService->lockStockRows($pairs);

        $reason = trim((string) ($payload['reason'] ?? 'Adjustment reversed'));
        $note = 'Adjustment reversal (' . ($adjustment->reference_code ?? ('#' . $adjustment->id)) . '): ' . $reason;

        foreach ($adjustment->adjustmentItems as $adjustmentItem) {
            $whId = (int) $adjustment->warehouse_id;
            $pid = (int) $adjustmentItem->product_id;
            $qty = (float) $adjustmentItem->quantity;

            if ((int) $adjustmentItem->method_type === AdjustmentItem::METHOD_ADDITION) {
                $rev = $this->costingService->reduceOrReverseAdjustmentAdditionLayer(
                    (int) $adjustment->id,
                    (int) $adjustmentItem->id,
                    $whId,
                    $pid,
                    $qty
                );

                $this->stockService->reverse(
                    $whId,
                    $pid,
                    -$qty,
                    'adjustment_reversal',
                    Adjustment::class,
                    (int) $adjustment->id,
                    $rev['unit_cost'],
                    $note,
                    'Cannot reverse adjustment: insufficient stock available to reverse addition.'
                );
            } else {
                $fallbackCost = Product::withoutGlobalScope('tenant')->whereKey($pid)->value('product_cost');

                $restored = $this->costingService->restoreConsumedBatchSnapshotsDetailed(
                    'adjustment_out_batch',
                    'adjustment_reversal',
                    $whId,
                    $pid,
                    (int) $adjustment->id,
                    (int) $adjustmentItem->id,
                    $qty,
                    $fallbackCost !== null ? (float) $fallbackCost : null,
                    $adjustment->tenant_id
                );

                $this->stockService->reverse(
                    $whId,
                    $pid,
                    $qty,
                    'adjustment_reversal',
                    Adjustment::class,
                    (int) $adjustment->id,
                    $restored['unit_cost'],
                    $note
                );
            }
        }

        $this->costingService->clearBatchSnapshots('adjustment_out_batch', (int) $adjustment->id);

        $updates = ['lifecycle_state' => 'reversed'];
        if (Schema::hasColumn('adjustments', 'reversed_at')) {
            $updates['reversed_at'] = now();
        }
        if (Schema::hasColumn('adjustments', 'reversed_by')) {
            $updates['reversed_by'] = $actor->id;
        }
        if (Schema::hasColumn('adjustments', 'lifecycle_reason')) {
            $updates['lifecycle_reason'] = mb_substr($reason, 0, 500);
        }
        $adjustment->forceFill($updates)->save();

        return LifecycleResult::ok($action, 'Stock adjustment reversed with compensating movements.', [
            'record' => $adjustment->fresh('adjustmentItems'),
        ]);
    }

    private function executeTransfer(Transfer $transfer, string $action, User $actor, array $payload): LifecycleResult
    {
        $inspection = $this->inspect('transfer', $transfer, $actor);

        if ($action === LifecycleAction::HARD_DELETE) {
            return $this->blockedFromInspection($action, $inspection);
        }

        if (! in_array($action, [LifecycleAction::VOID, LifecycleAction::REVERSE], true)) {
            return LifecycleResult::blocked($action, "Unsupported action {$action} for transfer.", 'UNSUPPORTED_LIFECYCLE_ACTION', 422);
        }

        if ($action === LifecycleAction::VOID && ! ($inspection['can_void'] ?? false)) {
            return $this->blockedFromInspection($action, $inspection);
        }
        if ($action === LifecycleAction::REVERSE && ! ($inspection['can_reverse'] ?? false)) {
            return $this->blockedFromInspection($action, $inspection);
        }

        $reason = trim((string) ($payload['reason'] ?? ($action === LifecycleAction::VOID ? 'Transfer voided' : 'Transfer reversed')));

        if ($action === LifecycleAction::REVERSE) {
            $pairs = [];
            foreach ($transfer->transferItems as $item) {
                $pairs[] = ['warehouse_id' => (int) $transfer->from_warehouse_id, 'product_id' => (int) $item->product_id];
                $pairs[] = ['warehouse_id' => (int) $transfer->to_warehouse_id, 'product_id' => (int) $item->product_id];
            }
            $this->stockService->lockStockRows($pairs);

            $legacyStates = $this->transferRepository->inspectAndValidateLegacyState($transfer);

            foreach ($transfer->transferItems as $transferItem) {
                $state = $legacyStates[$transferItem->id];
                $product = Product::withoutGlobalScope('tenant')->find($transferItem->product_id);
                $resolvedCost = $this->transferRepository->resolveTransferFallbackCost(
                    (int) $transfer->id,
                    (int) $transfer->from_warehouse_id,
                    (int) $transferItem->product_id,
                    $product
                );

                $this->stockService->reconcileTransferItem(
                    (int) $transfer->from_warehouse_id,
                    (int) $transfer->to_warehouse_id,
                    (int) $transferItem->product_id,
                    $state['source_active'],
                    $state['dest_active'],
                    0.0,
                    0.0,
                    (int) $transfer->id,
                    $resolvedCost,
                    $transfer->reference_code
                );

                if ($state['dest_active'] > 0) {
                    $this->costingService->reduceOrReverseSourceLayer(
                        Transfer::class,
                        (int) $transfer->id,
                        (int) $transferItem->id,
                        (int) $transfer->to_warehouse_id,
                        (int) $transferItem->product_id,
                        (float) $state['dest_active']
                    );
                }

                if ($state['source_active'] > 0) {
                    $this->costingService->restoreConsumedBatchSnapshots(
                        'transfer_out_batch',
                        'transfer_reversal_in',
                        (int) $transfer->from_warehouse_id,
                        (int) $transferItem->product_id,
                        (int) $transfer->id,
                        (int) $transferItem->id,
                        (float) $state['source_active'],
                        $resolvedCost,
                        $transfer->tenant_id
                    );
                }
            }

            $this->costingService->markSourceLayersReversed(Transfer::class, (int) $transfer->id);
            $this->costingService->clearBatchSnapshots('transfer_out_batch', (int) $transfer->id);
        }

        $targetState = $action === LifecycleAction::VOID ? 'voided' : 'reversed';
        $updates = ['lifecycle_state' => $targetState];
        $timeCol = $targetState === 'voided' ? 'voided_at' : 'reversed_at';
        $byCol = $targetState === 'voided' ? 'voided_by' : 'reversed_by';
        if (Schema::hasColumn('transfers', $timeCol)) {
            $updates[$timeCol] = now();
        }
        if (Schema::hasColumn('transfers', $byCol)) {
            $updates[$byCol] = $actor->id;
        }
        if (Schema::hasColumn('transfers', 'lifecycle_reason')) {
            $updates['lifecycle_reason'] = mb_substr($reason, 0, 500);
        }
        $transfer->forceFill($updates)->save();

        return LifecycleResult::ok(
            $action,
            $action === LifecycleAction::VOID ? 'Pending transfer voided.' : 'Transfer reversed with compensating movements.',
            ['record' => $transfer->fresh('transferItems')]
        );
    }
}
