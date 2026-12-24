<?php

namespace App\Services\Lifecycle\Handlers;

use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\PurchaseReturn;
use App\Models\PurchaseReturnItem;
use App\Models\Supplier;
use App\Models\User;
use App\Services\InventoryCostingService;
use App\Services\Lifecycle\DependencyInspectorService;
use App\Services\Lifecycle\LifecycleAction;
use App\Services\Lifecycle\LifecycleResult;
use App\Services\PlanFeatureService;
use App\Services\StockMovementService;
use App\Services\SupplierLedger\PurchasePaymentService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

class PurchaseLifecycleHandler extends BaseLifecycleHandler
{
    public function __construct(
        DependencyInspectorService $inspector,
        PlanFeatureService $planFeatureService,
        private StockMovementService $stockService,
        private InventoryCostingService $costingService,
        private PurchasePaymentService $purchasePaymentService
    ) {
        parent::__construct($inspector, $planFeatureService);
    }

    public function entityTypes(): array
    {
        return ['purchase', 'purchase_return'];
    }

    public function resolveRecord(string $entityType, int|string $id, User $actor, bool $lockForUpdate = false): ?Model
    {
        $modelClass = $entityType === 'purchase' ? Purchase::class : PurchaseReturn::class;
        $query = $this->resolveTenantScopedQuery($modelClass, $id, $actor, $lockForUpdate);

        if ($entityType === 'purchase') {
            $query->with('purchaseItems');
        } else {
            $query->with('purchaseReturnItems');
        }

        return $query->first();
    }

    public function authorize(string $entityType, Model $record, string $action, User $actor): void
    {
        $this->assertPlanFeature($actor, 'inventory_management');

        if ($entityType === 'purchase') {
            match ($action) {
                'view' => $this->assertAnyPermission($actor, ['view_purchase', 'manage_purchase']),
                LifecycleAction::VOID => $this->assertAnyPermission($actor, ['void_purchases', 'delete_purchase', 'manage_purchase']),
                LifecycleAction::REVERSE, LifecycleAction::HARD_DELETE => $this->assertAnyPermission($actor, ['reverse_purchases', 'void_purchases', 'delete_purchase', 'manage_purchase']),
                default => $this->assertAnyPermission($actor, ['edit_purchase', 'manage_purchase']),
            };

            return;
        }

        match ($action) {
            'view' => $this->assertAnyPermission($actor, ['view_purchase_return', 'manage_purchase_return']),
            LifecycleAction::VOID, LifecycleAction::REVERSE, LifecycleAction::HARD_DELETE => $this->assertAnyPermission($actor, ['reverse_purchases', 'delete_purchase_return', 'manage_purchase_return']),
            default => $this->assertAnyPermission($actor, ['edit_purchase_return', 'manage_purchase_return']),
        };
    }

    public function execute(string $entityType, Model $record, string $action, User $actor, array $payload = []): LifecycleResult
    {
        return $entityType === 'purchase'
            ? $this->executePurchase($record, $action, $actor, $payload)
            : $this->executePurchaseReturn($record, $action, $actor, $payload);
    }

    private function executePurchase(Purchase $purchase, string $action, User $actor, array $payload): LifecycleResult
    {
        $inspection = $this->inspect('purchase', $purchase, $actor);

        if ($action === LifecycleAction::HARD_DELETE) {
            return $this->blockedFromInspection($action, $inspection);
        }

        if (! in_array($action, [LifecycleAction::VOID, LifecycleAction::REVERSE], true)) {
            return LifecycleResult::blocked($action, "Unsupported action {$action} for purchase.", 'UNSUPPORTED_LIFECYCLE_ACTION', 422);
        }

        if ($action === LifecycleAction::VOID && ! ($inspection['can_void'] ?? false)) {
            return $this->blockedFromInspection($action, $inspection);
        }
        if ($action === LifecycleAction::REVERSE && ! ($inspection['can_reverse'] ?? false)) {
            return $this->blockedFromInspection($action, $inspection);
        }

        if ($purchase->supplier_id) {
            Supplier::withoutGlobalScopes()->whereKey($purchase->supplier_id)->lockForUpdate()->first();
        }

        $lockIds = Purchase::withoutGlobalScope('tenant')
            ->where('supplier_id', $purchase->supplier_id)
            ->where('warehouse_id', $purchase->warehouse_id)
            ->where('status', Purchase::RECEIVED)
            ->where(fn ($q) => $q->whereNotIn('lifecycle_state', ['voided', 'reversed'])->orWhereNull('lifecycle_state'))
            ->pluck('id')
            ->all();
        $lockIds[] = (int) $purchase->id;
        $lockIds = array_values(array_unique(array_map('intval', $lockIds)));
        sort($lockIds);
        $lockedPurchases = Purchase::withoutGlobalScope('tenant')->whereIn('id', $lockIds)->orderBy('id')->lockForUpdate()->get();

        // Guard unlinked return pool coverage before reversing a RECEIVED purchase
        if ((int) $purchase->status === Purchase::RECEIVED) {
            $poolReturns = PurchaseReturn::withoutGlobalScope('tenant')
                ->where('supplier_id', $purchase->supplier_id)
                ->where('warehouse_id', $purchase->warehouse_id)
                ->where(fn ($q) => $q->whereNotIn('lifecycle_state', ['voided', 'reversed'])->orWhereNull('lifecycle_state'))
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $hasUnlinkedReturns = $poolReturns->contains(static fn (PurchaseReturn $r): bool => $r->purchase_id === null);
            if ($hasUnlinkedReturns && $purchase->purchaseItems->isNotEmpty()) {
                $remainingReceivedIds = $lockedPurchases
                    ->filter(static fn (Purchase $p): bool => (int) $p->id !== (int) $purchase->id && (int) $p->status === Purchase::RECEIVED)
                    ->pluck('id')
                    ->all();
                $poolReturnIds = $poolReturns->pluck('id')->all();
                $affectedProductIds = $purchase->purchaseItems->pluck('product_id')->map(static fn ($pid): int => (int) $pid)->unique()->values()->all();

                foreach ($affectedProductIds as $productId) {
                    $returnedQty = (float) PurchaseReturnItem::whereIn('purchase_return_id', $poolReturnIds)
                        ->where('product_id', $productId)
                        ->sum('quantity');
                    if ($returnedQty <= 0.0) {
                        continue;
                    }
                    $remainingQty = ! empty($remainingReceivedIds)
                        ? (float) PurchaseItem::whereIn('purchase_id', $remainingReceivedIds)->where('product_id', $productId)->sum('quantity')
                        : 0.0;
                    if ($returnedQty > ($remainingQty + 1e-9)) {
                        throw new UnprocessableEntityHttpException(
                            'Cannot reverse purchase: remaining received purchases for this supplier and warehouse cannot cover existing purchase returns.'
                        );
                    }
                }
            }
        }

        // Re-assert zero active payment allocations under lock (never detach/mutate existing posted allocations silently)
        $this->purchasePaymentService->guardPurchaseStatusTransitionToOpen($purchase, 0.0);

        $reason = trim((string) ($payload['reason'] ?? ($action === LifecycleAction::VOID ? 'Purchase voided' : 'Purchase reversed')));

        if ((int) $purchase->status === Purchase::RECEIVED) {
            $pairs = [];
            foreach ($purchase->purchaseItems as $purchaseItem) {
                $pairs[] = ['warehouse_id' => (int) $purchase->warehouse_id, 'product_id' => (int) $purchaseItem->product_id];
            }
            $this->stockService->lockStockRows($pairs);

            foreach ($purchase->purchaseItems as $purchaseItem) {
                $this->stockService->reverse(
                    (int) $purchase->warehouse_id,
                    (int) $purchaseItem->product_id,
                    -(float) $purchaseItem->quantity,
                    'purchase_reversal',
                    Purchase::class,
                    (int) $purchase->id,
                    isset($purchaseItem->product_cost) ? (float) $purchaseItem->product_cost : null,
                    'Purchase reversal (' . ($purchase->reference_code ?? ('#' . $purchase->id)) . '): ' . $reason,
                    __('messages.error.available_quantity')
                );
            }

            $this->costingService->markSourceLayersReversed(Purchase::class, (int) $purchase->id);

            if (Schema::hasTable('purchases_return')) {
                $reversedReturnIds = PurchaseReturn::withoutGlobalScope('tenant')
                    ->where('purchase_id', $purchase->id)
                    ->where('lifecycle_state', 'reversed')
                    ->pluck('id')
                    ->all();
                foreach ($reversedReturnIds as $revRetId) {
                    $this->costingService->markSourceLayersReversed('purchase_return_reversal', (int) $revRetId);
                }
            }
        }

        $targetState = $action === LifecycleAction::VOID ? 'voided' : 'reversed';
        $updates = ['lifecycle_state' => $targetState];
        $timeCol = $targetState === 'voided' ? 'voided_at' : 'reversed_at';
        $byCol = $targetState === 'voided' ? 'voided_by' : 'reversed_by';
        if (Schema::hasColumn('purchases', $timeCol)) {
            $updates[$timeCol] = now();
        }
        if (Schema::hasColumn('purchases', $byCol)) {
            $updates[$byCol] = $actor->id;
        }
        if (Schema::hasColumn('purchases', 'lifecycle_reason')) {
            $updates['lifecycle_reason'] = mb_substr($reason, 0, 500);
        }
        $purchase->forceFill($updates)->save();

        return LifecycleResult::ok(
            $action,
            $targetState === 'voided'
                ? 'Purchase voided successfully.'
                : 'Purchase reversed with compensating stock and FIFO layer updates.',
            ['record' => $purchase->fresh('purchaseItems')]
        );
    }

    private function executePurchaseReturn(PurchaseReturn $purchaseReturn, string $action, User $actor, array $payload): LifecycleResult
    {
        $inspection = $this->inspect('purchase_return', $purchaseReturn, $actor);

        if ($action === LifecycleAction::HARD_DELETE) {
            return $this->blockedFromInspection($action, $inspection);
        }

        if (! in_array($action, [LifecycleAction::VOID, LifecycleAction::REVERSE], true)) {
            return LifecycleResult::blocked($action, "Unsupported action {$action} for purchase return.", 'UNSUPPORTED_LIFECYCLE_ACTION', 422);
        }

        if ($action === LifecycleAction::VOID && ! ($inspection['can_void'] ?? false)) {
            return $this->blockedFromInspection($action, $inspection);
        }
        if ($action === LifecycleAction::REVERSE && ! ($inspection['can_reverse'] ?? false)) {
            return $this->blockedFromInspection($action, $inspection);
        }

        if ($purchaseReturn->supplier_id) {
            Supplier::withoutGlobalScopes()->whereKey($purchaseReturn->supplier_id)->lockForUpdate()->first();
        }

        $lockPurchaseIds = Purchase::withoutGlobalScope('tenant')
            ->where('supplier_id', $purchaseReturn->supplier_id)
            ->where('warehouse_id', $purchaseReturn->warehouse_id)
            ->where('status', Purchase::RECEIVED)
            ->pluck('id')
            ->all();
        if ($purchaseReturn->purchase_id) {
            $lockPurchaseIds[] = (int) $purchaseReturn->purchase_id;
        }
        $lockPurchaseIds = array_values(array_unique(array_map('intval', $lockPurchaseIds)));
        sort($lockPurchaseIds);
        if (! empty($lockPurchaseIds)) {
            Purchase::withoutGlobalScope('tenant')->whereIn('id', $lockPurchaseIds)->orderBy('id')->lockForUpdate()->get();
        }

        $reason = trim((string) ($payload['reason'] ?? 'Purchase return reversed'));

        if ($action === LifecycleAction::REVERSE && (int) $purchaseReturn->status === PurchaseReturn::COMPLETED) {
            $pairs = [];
            foreach ($purchaseReturn->purchaseReturnItems as $item) {
                $pairs[] = ['warehouse_id' => (int) $purchaseReturn->warehouse_id, 'product_id' => (int) $item->product_id];
            }
            $this->stockService->lockStockRows($pairs);

            foreach ($purchaseReturn->purchaseReturnItems as $purchaseReturnItem) {
                $fallbackUnitCost = isset($purchaseReturnItem->product_cost) ? (float) $purchaseReturnItem->product_cost : null;
                $restored = $this->costingService->restoreConsumedBatchSnapshotsDetailed(
                    'purchase_return_out_batch',
                    'purchase_return_reversal',
                    (int) $purchaseReturn->warehouse_id,
                    (int) $purchaseReturnItem->product_id,
                    (int) $purchaseReturn->id,
                    (int) $purchaseReturnItem->id,
                    (float) $purchaseReturnItem->quantity,
                    $fallbackUnitCost,
                    $purchaseReturn->tenant_id
                );
                $movementUnitCost = $restored['unit_cost'] !== null ? (float) $restored['unit_cost'] : $fallbackUnitCost;
                $this->stockService->reverse(
                    (int) $purchaseReturn->warehouse_id,
                    (int) $purchaseReturnItem->product_id,
                    (float) $purchaseReturnItem->quantity,
                    'purchase_return_reversal',
                    PurchaseReturn::class,
                    (int) $purchaseReturn->id,
                    $movementUnitCost,
                    'Purchase return reversal (' . ($purchaseReturn->reference_code ?? ('#' . $purchaseReturn->id)) . '): ' . $reason
                );
            }
            $this->costingService->clearBatchSnapshots('purchase_return_out_batch', (int) $purchaseReturn->id);
        }

        // Preserve return ID on ledger rows (pass false instead of deleting FK reference)
        $this->purchasePaymentService->guardAndReverseReturnSettlementForMutation($purchaseReturn, false);

        $targetState = $action === LifecycleAction::VOID ? 'voided' : 'reversed';
        $updates = ['lifecycle_state' => $targetState];
        $timeCol = $targetState === 'voided' ? 'voided_at' : 'reversed_at';
        $byCol = $targetState === 'voided' ? 'voided_by' : 'reversed_by';
        if (Schema::hasColumn('purchases_return', $timeCol)) {
            $updates[$timeCol] = now();
        }
        if (Schema::hasColumn('purchases_return', $byCol)) {
            $updates[$byCol] = $actor->id;
        }
        if (Schema::hasColumn('purchases_return', 'lifecycle_reason')) {
            $updates['lifecycle_reason'] = mb_substr($reason, 0, 500);
        }
        $purchaseReturn->forceFill($updates)->save();

        if ($purchaseReturn->purchase_id) {
            $purchase = Purchase::withoutGlobalScope('tenant')->whereKey($purchaseReturn->purchase_id)->lockForUpdate()->first();
            if ($purchase) {
                $hasOtherActive = PurchaseReturn::withoutGlobalScope('tenant')
                    ->where('purchase_id', $purchase->id)
                    ->where('id', '!=', $purchaseReturn->id)
                    ->where(fn ($q) => $q->whereNotIn('lifecycle_state', ['voided', 'reversed'])->orWhereNull('lifecycle_state'))
                    ->exists();
                $purchase->update(['is_return' => $hasOtherActive ? 1 : 0]);
            }
        }

        return LifecycleResult::ok($action, "Purchase return {$targetState} successfully.", [
            'record' => $purchaseReturn->fresh('purchaseReturnItems'),
        ]);
    }
}
