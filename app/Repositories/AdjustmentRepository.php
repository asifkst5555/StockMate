<?php

namespace App\Repositories;

use App\Models\Adjustment;
use App\Models\AdjustmentItem;
use App\Models\ManageStock;
use App\Models\Product;
use App\Models\Warehouse;
use App\Services\InventoryCostingService;
use App\Services\StockMovementService;
use Exception;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Class SaleRepository
 */
class AdjustmentRepository extends BaseRepository
{
    /**
     * @var array
     */
    protected $fieldSearchable = [
        'date',
        'reference_code',
        'warehouse_id',
        'total_products',
        'created_at',
    ];

    /**
     * @var string[]
     */
    protected $allowedFields = [
        'date',
    ];

    /**
     * Return searchable fields
     */
    public function getFieldsSearchable(): array
    {
        return $this->fieldSearchable;
    }

    /**
     * Configure the Model
     **/
    public function model(): string
    {
        return Adjustment::class;
    }

    public function storeAdjustment($input): Adjustment
    {
        try {
            DB::beginTransaction();

            $whId = (int) ($input['warehouse_id'] ?? 0);
            $warehouse = Warehouse::whereKey($whId)->first();
            if (! $warehouse) {
                throw new UnprocessableEntityHttpException('Selected warehouse does not belong to the active store.');
            }
            if ($warehouse->status !== null && ! (bool) $warehouse->status) {
                throw new UnprocessableEntityHttpException('The selected warehouse is archived/inactive.');
            }

            $itemsInput = $input['adjustment_items'] ?? [];
            if (! is_array($itemsInput) || empty($itemsInput)) {
                throw new UnprocessableEntityHttpException('At least one adjustment item is required.');
            }

            $input['total_products'] = count($itemsInput);
            $input['date'] = $input['date'] ?? date('Y/m/d');
            $adjustmentInputArray = [
                'tenant_id' => $warehouse->tenant_id,
                'date' => $input['date'],
                'warehouse_id' => $whId,
                'total_products' => $input['total_products'],
            ];
            $adjustment = Adjustment::create($adjustmentInputArray);
            $reference_code = 'AD_111' . $adjustment->id;
            $adjustment->update(['reference_code' => $reference_code]);

            $adjustment = $this->storeAdjustmentItems($adjustment, $input, $warehouse);
            \App\Services\ProfitCalculationService::invalidateCacheForTenant($adjustment->tenant_id ? (string) $adjustment->tenant_id : null);

            DB::commit();

            return $adjustment;
        } catch (ModelNotFoundException|HttpExceptionInterface $e) {
            DB::rollBack();
            throw $e;
        } catch (Exception $e) {
            DB::rollBack();
            throw new UnprocessableEntityHttpException($e->getMessage());
        }
    }

    public function storeAdjustmentItems($adjustment, $input, ?Warehouse $warehouse = null)
    {
        /** @var StockMovementService $stockService */
        $stockService = app(StockMovementService::class);
        $warehouse = $warehouse ?: Warehouse::withoutGlobalScope('tenant')->findOrFail((int) $adjustment->warehouse_id);

        $productsById = $this->validateAndLoadProducts($input['adjustment_items'], (string) $warehouse->tenant_id, $stockService);
        /** @var \App\Services\InventoryCostingService $costingService */
        $costingService = app(\App\Services\InventoryCostingService::class);

        $pairs = [];
        foreach ($input['adjustment_items'] as $adjustmentItem) {
            $pairs[] = ['warehouse_id' => (int) $adjustment->warehouse_id, 'product_id' => (int) $adjustmentItem['product_id']];
        }
        $stockService->lockStockRows($pairs);

        foreach ($input['adjustment_items'] as $adjustmentItem) {
            $pid = (int) $adjustmentItem['product_id'];
            $qty = $stockService->assertPositiveQuantity($adjustmentItem['quantity'] ?? null, 'Adjustment quantity must be greater than zero.');
            $methodType = (int) ($adjustmentItem['method_type'] ?? 0);
            if (! in_array($methodType, [AdjustmentItem::METHOD_ADDITION, AdjustmentItem::METHOD_SUBTRACTION], true)) {
                throw new UnprocessableEntityHttpException('Invalid adjustment method type.');
            }

            $createdItem = AdjustmentItem::create([
                'adjustment_id' => $adjustment->id,
                'product_id' => $pid,
                'method_type' => $methodType,
                'quantity' => $qty,
            ]);

            $productModel = $productsById[$pid] ?? Product::withoutGlobalScope('tenant')->find($pid);
            $this->applyAdjustmentItemStockAndFifo(
                $adjustment,
                $createdItem,
                $methodType,
                $qty,
                $productModel,
                $stockService,
                $costingService
            );
        }

        return $adjustment;
    }

    /**
     * Synchronize ManageStock, StockMovement (recording actual FIFO unit cost on subtractions),
     * and InventoryCostLayer for a newly added adjustment item.
     */
    private function applyAdjustmentItemStockAndFifo(
        Adjustment $adjustment,
        AdjustmentItem $createdItem,
        int $methodType,
        float $qty,
        ?Product $productModel,
        StockMovementService $stockService,
        InventoryCostingService $costingService,
        ?string $note = null
    ): void {
        $warehouseId = (int) $adjustment->warehouse_id;
        $productId = (int) $createdItem->product_id;

        if ($methodType === AdjustmentItem::METHOD_ADDITION) {
            $unitCost = ($productModel && $productModel->product_cost !== null && (float) $productModel->product_cost > 0)
                ? (float) $productModel->product_cost
                : null;

            $stockAfter = $stockService->increase(
                $warehouseId,
                $productId,
                $qty,
                'adjustment_add',
                Adjustment::class,
                (int) $adjustment->id,
                $unitCost,
                $note
            );

            if ($unitCost !== null) {
                $preQty = max(0.0, (float) $stockAfter->quantity - $qty);
                $costingService->recordPurchaseLayer(
                    $warehouseId,
                    $productId,
                    $qty,
                    $unitCost,
                    Adjustment::class,
                    (int) $adjustment->id,
                    (int) $createdItem->id,
                    $adjustment->date ?? now(),
                    $adjustment->tenant_id,
                    $preQty
                );
            }

            return;
        }

        $consumed = $costingService->consumeFifo($warehouseId, $productId, $qty);
        $consumedUnitCost = $consumed['unit_cost'] !== null ? (float) $consumed['unit_cost'] : null;

        $costingService->recordConsumedBatchSnapshots(
            'adjustment_out_batch',
            $warehouseId,
            $productId,
            (int) $adjustment->id,
            (int) $createdItem->id,
            $consumed['allocations'] ?? [],
            $consumedUnitCost,
            $qty,
            $adjustment->date ?? now(),
            $adjustment->tenant_id
        );

        $stockService->decrease(
            $warehouseId,
            $productId,
            $qty,
            'adjustment_sub',
            Adjustment::class,
            (int) $adjustment->id,
            $consumedUnitCost,
            $note,
            'Quantity exceeds quantity available in stock.'
        );
    }

    public function updateAdjustment($input, $id)
    {
        try {
            DB::beginTransaction();

            $adjustment = Adjustment::with('adjustmentItems')->whereKey($id)->lockForUpdate()->firstOrFail();

            if (in_array((string) ($adjustment->lifecycle_state ?? 'posted'), ['voided', 'reversed'], true)) {
                throw new UnprocessableEntityHttpException('Cannot edit a voided or reversed adjustment.');
            }

            if (isset($input['warehouse_id']) && (int) $input['warehouse_id'] !== (int) $adjustment->warehouse_id) {
                throw new UnprocessableEntityHttpException('Changing adjustment warehouse on update is not supported; delete and create a new adjustment instead.');
            }

            $warehouse = Warehouse::whereKey((int) $adjustment->warehouse_id)->first();
            if (! $warehouse) {
                throw new UnprocessableEntityHttpException('Selected warehouse does not belong to the active store.');
            }
            if ($warehouse->status !== null && ! (bool) $warehouse->status) {
                throw new UnprocessableEntityHttpException('The selected warehouse is archived/inactive.');
            }

            $itemsInput = $input['adjustment_items'] ?? [];
            if (! is_array($itemsInput) || empty($itemsInput)) {
                throw new UnprocessableEntityHttpException('At least one adjustment item is required.');
            }

            $input['total_products'] = count($itemsInput);
            $input['date'] = $input['date'] ?? date('Y/m/d');
            $adjustmentInputArray = Arr::only($input, [
                'date',
                'total_products',
            ]);
            $adjustment->update($adjustmentInputArray);

            $adjustment = $this->updateAdjustmentItems($adjustment, $input, $warehouse);
            \App\Services\ProfitCalculationService::invalidateCacheForTenant($adjustment->tenant_id ? (string) $adjustment->tenant_id : null);

            DB::commit();

            return $adjustment;
        } catch (ModelNotFoundException|HttpExceptionInterface $e) {
            DB::rollBack();
            throw $e;
        } catch (Exception $e) {
            DB::rollBack();
            throw new UnprocessableEntityHttpException($e->getMessage());
        }
    }

    public function updateAdjustmentItems($adjustment, $input, ?Warehouse $warehouse = null)
    {
        /** @var StockMovementService $stockService */
        $stockService = app(StockMovementService::class);
        $adjustment->loadMissing('adjustmentItems');
        $warehouse = $warehouse ?: Warehouse::withoutGlobalScope('tenant')->findOrFail((int) $adjustment->warehouse_id);

        $productsById = $this->validateAndLoadProducts($input['adjustment_items'], (string) $warehouse->tenant_id, $stockService);
        /** @var \App\Services\InventoryCostingService $costingService */
        $costingService = app(\App\Services\InventoryCostingService::class);

        $existingItemsById = $adjustment->adjustmentItems->keyBy('id');
        $seenChildIds = [];
        $keptItemIds = [];

        foreach ($input['adjustment_items'] as $adjustmentItem) {
            $rawItemId = $adjustmentItem['adjustment_item_id'] ?? null;
            if ($rawItemId === null || $rawItemId === '') {
                continue;
            }
            if (! is_numeric($rawItemId) || (int) $rawItemId <= 0 || (string) (int) $rawItemId !== (string) $rawItemId) {
                throw new UnprocessableEntityHttpException('Invalid adjustment item ID.');
            }
            $childId = (int) $rawItemId;
            if (isset($seenChildIds[$childId])) {
                throw new UnprocessableEntityHttpException('Duplicate adjustment item IDs are not permitted.');
            }
            $seenChildIds[$childId] = true;

            /** @var AdjustmentItem|null $existingItem */
            $existingItem = $existingItemsById->get($childId);
            if (! $existingItem) {
                throw new UnprocessableEntityHttpException('Adjustment item not found or does not belong to this adjustment.');
            }
            if ((int) $adjustmentItem['product_id'] !== (int) $existingItem->product_id) {
                throw new UnprocessableEntityHttpException('Changing product on an existing adjustment item is not supported; remove the line and add the new product instead.');
            }
            $keptItemIds[] = $childId;
        }

        // Lock ALL involved (warehouse_id, product_id) rows upfront: existing/removed stored product_ids + incoming product_ids
        $pairs = [];
        foreach ($adjustment->adjustmentItems as $existingItem) {
            $pairs[] = ['warehouse_id' => (int) $adjustment->warehouse_id, 'product_id' => (int) $existingItem->product_id];
        }
        foreach ($input['adjustment_items'] as $item) {
            $pairs[] = ['warehouse_id' => (int) $adjustment->warehouse_id, 'product_id' => (int) $item['product_id']];
        }
        $stockService->lockStockRows($pairs);

        $adjustmentItmOldIds = $existingItemsById->keys()->map(fn ($v) => (int) $v)->all();
        $removeItemIds = array_values(array_diff($adjustmentItmOldIds, $keptItemIds));

        if (! empty($removeItemIds)) {
            foreach ($removeItemIds as $removeItemId) {
                /** @var AdjustmentItem $oldItem */
                $oldItem = $existingItemsById->get($removeItemId);
                $whId = (int) $adjustment->warehouse_id;
                $pid = (int) $oldItem->product_id;
                $oldQty = (float) $oldItem->quantity;
                $noteText = 'Adjustment item removed (' . ($adjustment->reference_code ?? ('#' . $adjustment->id)) . ')';

                if ((int) $oldItem->method_type === AdjustmentItem::METHOD_ADDITION) {
                    $rev = $costingService->reduceOrReverseAdjustmentAdditionLayer(
                        (int) $adjustment->id,
                        (int) $oldItem->id,
                        $whId,
                        $pid,
                        $oldQty
                    );
                    $stockService->reverse(
                        $whId,
                        $pid,
                        -$oldQty,
                        'adjustment_update_reversal',
                        Adjustment::class,
                        (int) $adjustment->id,
                        $rev['unit_cost'],
                        $noteText,
                        'Cannot remove adjustment item: insufficient stock available to reverse addition.'
                    );
                } else {
                    $fallbackCost = Product::withoutGlobalScope('tenant')->whereKey($pid)->value('product_cost');
                    $restored = $costingService->restoreConsumedBatchSnapshotsDetailed(
                        'adjustment_out_batch',
                        'adjustment_update_reversal',
                        $whId,
                        $pid,
                        (int) $adjustment->id,
                        (int) $oldItem->id,
                        $oldQty,
                        $fallbackCost !== null ? (float) $fallbackCost : null,
                        $adjustment->tenant_id
                    );
                    $stockService->reverse(
                        $whId,
                        $pid,
                        $oldQty,
                        'adjustment_update_reversal',
                        Adjustment::class,
                        (int) $adjustment->id,
                        $restored['unit_cost'],
                        $noteText,
                        'Cannot remove adjustment item: insufficient stock available to reverse addition.'
                    );
                    $costingService->clearBatchSnapshots('adjustment_out_batch', (int) $adjustment->id, (int) $oldItem->id);
                }
            }
            $adjustment->adjustmentItems()->whereIn('id', $removeItemIds)->delete();
        }

        foreach ($input['adjustment_items'] as $adjustmentItem) {
            $rawItemId = $adjustmentItem['adjustment_item_id'] ?? null;
            $qty = $stockService->assertPositiveQuantity($adjustmentItem['quantity'] ?? null, 'Adjustment quantity must be greater than zero.');
            $newMethod = (int) ($adjustmentItem['method_type'] ?? 0);
            if (! in_array($newMethod, [AdjustmentItem::METHOD_ADDITION, AdjustmentItem::METHOD_SUBTRACTION], true)) {
                throw new UnprocessableEntityHttpException('Invalid adjustment method type.');
            }

            if ($rawItemId === null || $rawItemId === '') {
                $pid = (int) $adjustmentItem['product_id'];
                $createdItem = AdjustmentItem::create([
                    'adjustment_id' => $adjustment->id,
                    'product_id' => $pid,
                    'method_type' => $newMethod,
                    'quantity' => $qty,
                ]);

                $productModel = $productsById[$pid] ?? Product::withoutGlobalScope('tenant')->find($pid);
                $this->applyAdjustmentItemStockAndFifo(
                    $adjustment,
                    $createdItem,
                    $newMethod,
                    $qty,
                    $productModel,
                    $stockService,
                    $costingService,
                    'Adjustment item added (' . ($adjustment->reference_code ?? ('#' . $adjustment->id)) . ')'
                );
            } else {
                /** @var AdjustmentItem $exitAdjustmentItem */
                $exitAdjustmentItem = $existingItemsById->get((int) $rawItemId);
                $this->applyUpdatedAdjustmentItemDelta(
                    $adjustment,
                    $exitAdjustmentItem,
                    $newMethod,
                    $qty,
                    $productsById,
                    $stockService,
                    $costingService
                );

                $exitAdjustmentItem->update([
                    'quantity' => $qty,
                    'method_type' => $newMethod,
                ]);
            }
        }

        return $adjustment;
    }

    /**
     * Apply incremental FIFO, snapshot, and StockMovement updates when editing an existing adjustment item line.
     *
     * @param  array<int, Product>  $productsById
     */
    private function applyUpdatedAdjustmentItemDelta(
        Adjustment $adjustment,
        AdjustmentItem $exitAdjustmentItem,
        int $newMethod,
        float $newQty,
        array $productsById,
        StockMovementService $stockService,
        InventoryCostingService $costingService
    ): void {
        $whId = (int) $adjustment->warehouse_id;
        $pid = (int) $exitAdjustmentItem->product_id;
        $itemId = (int) $exitAdjustmentItem->id;
        $oldMethod = (int) $exitAdjustmentItem->method_type;
        $oldQty = (float) $exitAdjustmentItem->quantity;
        $oldSigned = ($oldMethod === AdjustmentItem::METHOD_ADDITION) ? $oldQty : -$oldQty;
        $newSigned = ($newMethod === AdjustmentItem::METHOD_ADDITION) ? $newQty : -$newQty;
        $netDelta = round($newSigned - $oldSigned, 6);

        if (abs($netDelta) <= 1e-6 && $oldMethod === $newMethod) {
            return;
        }

        $note = 'Adjustment item updated (' . ($adjustment->reference_code ?? ('#' . $adjustment->id)) . ')';

        if ($oldMethod === $newMethod) {
            if ($oldMethod === AdjustmentItem::METHOD_SUBTRACTION) {
                if ($newQty > $oldQty) {
                    $extra = round($newQty - $oldQty, 6);
                    $consumed = $costingService->consumeFifo($whId, $pid, $extra);
                    $unitCost = $consumed['unit_cost'] !== null ? (float) $consumed['unit_cost'] : null;
                    $costingService->recordConsumedBatchSnapshots(
                        'adjustment_out_batch',
                        $whId,
                        $pid,
                        (int) $adjustment->id,
                        $itemId,
                        $consumed['allocations'] ?? [],
                        $unitCost,
                        $extra,
                        $adjustment->date ?? now(),
                        $adjustment->tenant_id
                    );
                    $stockService->applyDelta($whId, $pid, -$extra, 'adjustment_sub', Adjustment::class, (int) $adjustment->id, $unitCost, $note, 'Quantity exceeds quantity available in stock.');
                } else {
                    $restoreQty = round($oldQty - $newQty, 6);
                    $fallbackCost = Product::withoutGlobalScope('tenant')->whereKey($pid)->value('product_cost');
                    $restored = $costingService->restoreConsumedBatchSnapshotsDetailed(
                        'adjustment_out_batch',
                        'adjustment_update_reversal',
                        $whId,
                        $pid,
                        (int) $adjustment->id,
                        $itemId,
                        $restoreQty,
                        $fallbackCost !== null ? (float) $fallbackCost : null,
                        $adjustment->tenant_id
                    );
                    $stockService->applyDelta($whId, $pid, $restoreQty, 'adjustment_add', Adjustment::class, (int) $adjustment->id, $restored['unit_cost'], $note, 'Quantity exceeds quantity available in stock.');
                }

                return;
            }

            // Both ADDITION
            if ($newQty > $oldQty) {
                $extra = round($newQty - $oldQty, 6);
                $productModel = $productsById[$pid] ?? Product::withoutGlobalScope('tenant')->find($pid);
                $unitCost = ($productModel && $productModel->product_cost !== null && (float) $productModel->product_cost > 0)
                    ? (float) $productModel->product_cost
                    : null;
                $stockAfter = $stockService->applyDelta($whId, $pid, $extra, 'adjustment_add', Adjustment::class, (int) $adjustment->id, $unitCost, $note);
                if ($unitCost !== null) {
                    $preQty = max(0.0, (float) ($stockAfter?->quantity ?? $extra) - $extra);
                    $costingService->recordPurchaseLayer($whId, $pid, $extra, $unitCost, Adjustment::class, (int) $adjustment->id, $itemId, $adjustment->date ?? now(), $adjustment->tenant_id, $preQty);
                }
            } else {
                $reduceQty = round($oldQty - $newQty, 6);
                $reduced = $costingService->reduceOrReverseAdjustmentAdditionLayer((int) $adjustment->id, $itemId, $whId, $pid, $reduceQty);
                $stockService->applyDelta($whId, $pid, -$reduceQty, 'adjustment_sub', Adjustment::class, (int) $adjustment->id, $reduced['unit_cost'], $note, 'Quantity exceeds quantity available in stock.');
            }

            return;
        }

        // Method flipped: reverse old impact cleanly, apply new impact cleanly, record exact combined movement unit_cost
        if ($oldMethod === AdjustmentItem::METHOD_ADDITION) {
            $rev = $costingService->reduceOrReverseAdjustmentAdditionLayer((int) $adjustment->id, $itemId, $whId, $pid, $oldQty);
            $consumed = $costingService->consumeFifo($whId, $pid, $newQty);
            $consumedUnitCost = $consumed['unit_cost'] !== null ? (float) $consumed['unit_cost'] : null;
            $costingService->recordConsumedBatchSnapshots(
                'adjustment_out_batch',
                $whId,
                $pid,
                (int) $adjustment->id,
                $itemId,
                $consumed['allocations'] ?? [],
                $consumedUnitCost,
                $newQty,
                $adjustment->date ?? now(),
                $adjustment->tenant_id
            );

            $revCost = $rev['unit_cost'] ?? (Product::withoutGlobalScope('tenant')->whereKey($pid)->value('product_cost') !== null ? (float) Product::withoutGlobalScope('tenant')->whereKey($pid)->value('product_cost') : null);
            $totalOut = ($oldQty * ($revCost ?? 0.0)) + ($newQty * ($consumedUnitCost ?? 0.0));
            $combinedUnitCost = ($revCost !== null || $consumedUnitCost !== null) && ($oldQty + $newQty) > 1e-6
                ? round($totalOut / ($oldQty + $newQty), 6)
                : null;

            $stockService->applyDelta($whId, $pid, $netDelta, 'adjustment_sub', Adjustment::class, (int) $adjustment->id, $combinedUnitCost, $note, 'Quantity exceeds quantity available in stock.');

            return;
        }

        // SUBTRACTION -> ADDITION
        $fallbackCost = Product::withoutGlobalScope('tenant')->whereKey($pid)->value('product_cost');
        $restored = $costingService->restoreConsumedBatchSnapshotsDetailed(
            'adjustment_out_batch',
            'adjustment_update_reversal',
            $whId,
            $pid,
            (int) $adjustment->id,
            $itemId,
            $oldQty,
            $fallbackCost !== null ? (float) $fallbackCost : null,
            $adjustment->tenant_id
        );
        $costingService->clearBatchSnapshots('adjustment_out_batch', (int) $adjustment->id, $itemId);

        $freshCost = Product::withoutGlobalScope('tenant')->whereKey($pid)->value('product_cost');
        $addUnitCost = ($freshCost !== null && (float) $freshCost > 0) ? (float) $freshCost : null;
        $revUnitCost = $restored['unit_cost'] ?? ($freshCost !== null ? (float) $freshCost : null);
        $totalIn = ($oldQty * ($revUnitCost ?? 0.0)) + ($newQty * ($addUnitCost ?? 0.0));
        $combinedUnitCost = ($revUnitCost !== null || $addUnitCost !== null) && ($oldQty + $newQty) > 1e-6
            ? round($totalIn / ($oldQty + $newQty), 6)
            : null;

        $stockAfter = $stockService->applyDelta($whId, $pid, $netDelta, 'adjustment_add', Adjustment::class, (int) $adjustment->id, $combinedUnitCost, $note);
        if ($addUnitCost !== null) {
            $preQty = max(0.0, (float) ($stockAfter?->quantity ?? $newQty) - $newQty);
            $costingService->recordPurchaseLayer($whId, $pid, $newQty, $addUnitCost, Adjustment::class, (int) $adjustment->id, $itemId, $adjustment->date ?? now(), $adjustment->tenant_id, $preQty);
        }
    }

    /**
     * @return array<int, Product>
     */
    private function validateAndLoadProducts(array $itemsInput, string $tenantId, StockMovementService $stockService): array
    {
        $productsById = [];
        $seenProductIds = [];

        foreach ($itemsInput as $adjustmentItem) {
            $stockService->assertPositiveQuantity($adjustmentItem['quantity'] ?? null, 'Adjustment quantity must be greater than zero.');
            $methodType = (int) ($adjustmentItem['method_type'] ?? 0);
            if (! in_array($methodType, [AdjustmentItem::METHOD_ADDITION, AdjustmentItem::METHOD_SUBTRACTION], true)) {
                throw new UnprocessableEntityHttpException('Invalid adjustment method type.');
            }

            $pid = (int) ($adjustmentItem['product_id'] ?? 0);
            if ($pid <= 0) {
                throw new UnprocessableEntityHttpException('Selected adjustment product does not belong to the active store.');
            }
            if (isset($seenProductIds[$pid])) {
                throw new UnprocessableEntityHttpException('Duplicate product lines are not permitted in an adjustment.');
            }
            $seenProductIds[$pid] = true;

            $productModel = Product::withoutGlobalScope('tenant')
                ->where('tenant_id', $tenantId)
                ->whereKey($pid)
                ->first();
            if (! $productModel) {
                throw new UnprocessableEntityHttpException('Selected adjustment product does not belong to the active store.');
            }
            if ($productModel->is_active !== null && ! (bool) $productModel->is_active) {
                throw new UnprocessableEntityHttpException("Product '{$productModel->name}' is archived and cannot be adjusted.");
            }

            $submittedUnit = $adjustmentItem['sale_unit'] ?? ($adjustmentItem['purchase_unit'] ?? null);
            $stockService->assertSupportedUnitParity($productModel, $submittedUnit, 'sale');

            $productsById[$pid] = $productModel;
        }

        return $productsById;
    }
}
