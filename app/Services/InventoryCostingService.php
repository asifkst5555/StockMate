<?php

namespace App\Services;

use App\Models\InventoryCostLayer;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Warehouse;
use Carbon\Carbon;
use Illuminate\Support\Facades\Schema;

/**
 * Centralized FIFO inventory costing service.
 *
 * Maintains per-(warehouse, product) cost batches in `inventory_cost_layers`
 * and keeps `products.product_cost` synchronized to the weighted average of
 * active remaining stock layers while preserving frozen historical sale costs.
 */
class InventoryCostingService
{
    private const EPSILON = 1e-6;

    public function hasLayerTable(): bool
    {
        return Schema::hasTable('inventory_cost_layers');
    }

    /**
     * Record a cost layer for a newly received purchase item (or opening stock).
     */
    public function recordPurchaseLayer(
        int $warehouseId,
        int $productId,
        float $quantity,
        ?float $unitCost,
        string $sourceType,
        int $sourceId,
        ?int $sourceItemId = null,
        $receivedAt = null,
        ?string $tenantId = null,
        ?float $prePurchaseWarehouseQty = null
    ): ?InventoryCostLayer {
        if ($quantity <= self::EPSILON || ! $this->hasLayerTable()) {
            return null;
        }

        $resolvedTenantId = $this->resolveTenantId($warehouseId, $productId, $tenantId);
        $product = Product::withoutGlobalScope('tenant')->whereKey($productId)->first();
        $effectiveCost = $unitCost !== null ? round((float) $unitCost, 6) : ($product?->product_cost !== null ? round((float) $product->product_cost, 6) : 0.0);

        // Preserve cost of pre-existing warehouse stock that predated FIFO tracking
        if ($prePurchaseWarehouseQty !== null && $prePurchaseWarehouseQty > self::EPSILON) {
            $openLayerQty = (float) InventoryCostLayer::withoutGlobalScope('tenant')
                ->where('warehouse_id', $warehouseId)
                ->where('product_id', $productId)
                ->where('quantity_remaining', '>', 0)
                ->lockForUpdate()
                ->sum('quantity_remaining');

            $uncoveredQty = round($prePurchaseWarehouseQty - $openLayerQty, 6);
            if ($uncoveredQty > self::EPSILON && $product && $product->product_cost !== null) {
                InventoryCostLayer::create([
                    'tenant_id' => $resolvedTenantId,
                    'warehouse_id' => $warehouseId,
                    'product_id' => $productId,
                    'source_type' => 'opening_balance',
                    'source_id' => null,
                    'source_item_id' => null,
                    'unit_cost' => round((float) $product->product_cost, 6),
                    'quantity_initial' => $uncoveredQty,
                    'quantity_remaining' => $uncoveredQty,
                    'received_at' => Carbon::now()->subSecond(),
                ]);
            }
        }

        $layer = InventoryCostLayer::create([
            'tenant_id' => $resolvedTenantId,
            'warehouse_id' => $warehouseId,
            'product_id' => $productId,
            'source_type' => $sourceType,
            'source_id' => $sourceId,
            'source_item_id' => $sourceItemId,
            'unit_cost' => $effectiveCost,
            'quantity_initial' => round($quantity, 6),
            'quantity_remaining' => round($quantity, 6),
            'received_at' => $receivedAt ? Carbon::parse($receivedAt) : Carbon::now(),
        ]);

        $this->syncProductMasterCost($productId);

        return $layer;
    }

    /**
     * Consume inventory layers in FIFO order for a sale or outward movement.
     *
     * @return array{total_cost: float, unit_cost: float|null, source: string, has_missing_cost: bool, allocations: array<int, array<string, mixed>>}
     */
    public function consumeFifo(int $warehouseId, int $productId, float $quantity): array
    {
        if ($quantity <= self::EPSILON) {
            return [
                'total_cost' => 0.0,
                'unit_cost' => 0.0,
                'source' => 'none',
                'has_missing_cost' => false,
                'allocations' => [],
            ];
        }

        $product = Product::withoutGlobalScope('tenant')->whereKey($productId)->first();
        $masterCost = ($product && $product->product_cost !== null) ? (float) $product->product_cost : null;

        if (! $this->hasLayerTable()) {
            return $this->buildMasterFallbackResult($quantity, $masterCost);
        }

        $layersQuery = InventoryCostLayer::withoutGlobalScope('tenant')
            ->where('warehouse_id', $warehouseId)
            ->where('product_id', $productId)
            ->where('quantity_remaining', '>', 0);

        if (Schema::hasColumn('inventory_cost_layers', 'status')) {
            $layersQuery->where(function ($q) {
                $q->where('status', '!=', 'reversed')->orWhereNull('status');
            });
        }

        $layers = $layersQuery
            ->orderByRaw('COALESCE(received_at, created_at) ASC')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $remainingToConsume = $quantity;
        $totalCost = 0.0;
        $consumedFromLayers = 0.0;
        $allocations = [];

        foreach ($layers as $layer) {
            if ($remainingToConsume <= self::EPSILON) {
                break;
            }

            $available = (float) $layer->quantity_remaining;
            if ($available <= self::EPSILON) {
                continue;
            }

            $take = min($available, $remainingToConsume);
            $newRemaining = round($available - $take, 6);
            if ($newRemaining < self::EPSILON) {
                $newRemaining = 0.0;
            }

            $layer->update(['quantity_remaining' => $newRemaining]);

            $lineCost = $take * (float) $layer->unit_cost;
            $totalCost += $lineCost;
            $consumedFromLayers += $take;
            $remainingToConsume = round($remainingToConsume - $take, 6);

            $allocations[] = [
                'layer_id' => $layer->id,
                'quantity' => $take,
                'unit_cost' => (float) $layer->unit_cost,
                'received_at' => $layer->received_at?->toDateTimeString(),
            ];
        }

        $hasMissingCost = false;
        if ($remainingToConsume > self::EPSILON) {
            if ($masterCost !== null) {
                $totalCost += $remainingToConsume * $masterCost;
                $source = $consumedFromLayers > self::EPSILON ? 'mixed_fifo_fallback' : 'master_fallback';
            } else {
                $hasMissingCost = true;
                $source = $consumedFromLayers > self::EPSILON ? 'partial_missing' : 'missing';
            }
        } else {
            $source = 'fifo';
        }

        if ($consumedFromLayers > self::EPSILON) {
            $this->syncProductMasterCost($productId);
        }

        $unitCost = ($hasMissingCost && $consumedFromLayers <= self::EPSILON)
            ? null
            : round($totalCost / $quantity, 6);

        return [
            'total_cost' => round($totalCost, 6),
            'unit_cost' => $unitCost,
            'source' => $source,
            'has_missing_cost' => $hasMissingCost,
            'allocations' => $allocations,
        ];
    }

    /**
     * Restore a cost layer (for sale returns, sale edits/deletions, or incoming transfers).
     */
    public function restoreLayer(
        int $warehouseId,
        int $productId,
        float $quantity,
        ?float $unitCost,
        string $sourceType,
        int $sourceId,
        ?int $sourceItemId = null,
        $receivedAt = null,
        ?string $tenantId = null
    ): ?InventoryCostLayer {
        if ($quantity <= self::EPSILON || ! $this->hasLayerTable()) {
            return null;
        }

        if ($unitCost === null) {
            $masterCost = Product::withoutGlobalScope('tenant')->whereKey($productId)->value('product_cost');
            if ($masterCost === null) {
                return null;
            }
            $unitCost = (float) $masterCost;
        }

        $resolvedTenantId = $this->resolveTenantId($warehouseId, $productId, $tenantId);

        $layer = InventoryCostLayer::create([
            'tenant_id' => $resolvedTenantId,
            'warehouse_id' => $warehouseId,
            'product_id' => $productId,
            'source_type' => $sourceType,
            'source_id' => $sourceId,
            'source_item_id' => $sourceItemId,
            'unit_cost' => round((float) $unitCost, 6),
            'quantity_initial' => round($quantity, 6),
            'quantity_remaining' => round($quantity, 6),
            'received_at' => $receivedAt ? Carbon::parse($receivedAt) : Carbon::now(),
        ]);

        $this->syncProductMasterCost($productId);

        return $layer;
    }

    /**
     * Consume layers specifically for a Purchase Return (linked purchase first, else FIFO/cost-matched).
     *
     * @return array<int, array<string, mixed>>
     */
    public function consumeForPurchaseReturn(
        int $warehouseId,
        int $productId,
        float $quantity,
        ?int $linkedPurchaseId = null,
        ?float $unitCost = null
    ): array {
        if ($quantity <= self::EPSILON || ! $this->hasLayerTable()) {
            return [];
        }

        $remainingToDeduct = $quantity;
        $allocations = [];

        if ($linkedPurchaseId !== null) {
            $linkedLayers = InventoryCostLayer::withoutGlobalScope('tenant')
                ->where('warehouse_id', $warehouseId)
                ->where('product_id', $productId)
                ->where('source_type', Purchase::class)
                ->where('source_id', $linkedPurchaseId)
                ->where('quantity_remaining', '>', 0)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            foreach ($linkedLayers as $layer) {
                if ($remainingToDeduct <= self::EPSILON) {
                    break;
                }
                $avail = (float) $layer->quantity_remaining;
                $take = min($avail, $remainingToDeduct);
                $newRemaining = round($avail - $take, 6);
                $layer->update(['quantity_remaining' => $newRemaining < self::EPSILON ? 0.0 : $newRemaining]);
                $remainingToDeduct = round($remainingToDeduct - $take, 6);
                $allocations[] = [
                    'layer_id' => $layer->id,
                    'quantity' => $take,
                    'unit_cost' => (float) $layer->unit_cost,
                    'received_at' => $layer->received_at?->toDateTimeString(),
                ];
            }
        }

        if ($remainingToDeduct > self::EPSILON) {
            $query = InventoryCostLayer::withoutGlobalScope('tenant')
                ->where('warehouse_id', $warehouseId)
                ->where('product_id', $productId)
                ->where('quantity_remaining', '>', 0);

            if ($unitCost !== null) {
                $exactLayers = (clone $query)
                    ->whereRaw('ABS(unit_cost - ?) < 0.0001', [$unitCost])
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                foreach ($exactLayers as $layer) {
                    if ($remainingToDeduct <= self::EPSILON) {
                        break;
                    }
                    $avail = (float) $layer->quantity_remaining;
                    $take = min($avail, $remainingToDeduct);
                    $newRemaining = round($avail - $take, 6);
                    $layer->update(['quantity_remaining' => $newRemaining < self::EPSILON ? 0.0 : $newRemaining]);
                    $remainingToDeduct = round($remainingToDeduct - $take, 6);
                    $allocations[] = [
                        'layer_id' => $layer->id,
                        'quantity' => $take,
                        'unit_cost' => (float) $layer->unit_cost,
                        'received_at' => $layer->received_at?->toDateTimeString(),
                    ];
                }
            }

            if ($remainingToDeduct > self::EPSILON) {
                $fifoRes = $this->consumeFifo($warehouseId, $productId, $remainingToDeduct);
                foreach ($fifoRes['allocations'] ?? [] as $alloc) {
                    $allocations[] = $alloc;
                }

                return $allocations;
            }
        }

        $this->syncProductMasterCost($productId);

        return $allocations;
    }

    /**
     * Compute quantity-weighted average unit cost from FIFO layer allocations.
     *
     * @param  array<int, array<string, mixed>>  $allocations
     */
    public function weightedCostFromAllocations(array $allocations, ?float $fallbackCost = null): ?float
    {
        $totalQty = 0.0;
        $totalCost = 0.0;
        foreach ($allocations as $alloc) {
            $sliceQty = (float) ($alloc['quantity'] ?? 0);
            if ($sliceQty <= self::EPSILON) {
                continue;
            }
            $totalQty += $sliceQty;
            $totalCost += $sliceQty * (float) ($alloc['unit_cost'] ?? 0);
        }

        if ($totalQty <= self::EPSILON) {
            return $fallbackCost;
        }

        return round($totalCost / $totalQty, 6);
    }

    /**
     * Synchronize inventory cost layers when a RECEIVED Purchase is edited.
     */
    public function syncPurchaseLayers(Purchase $purchase): void
    {
        if (! $this->hasLayerTable()) {
            return;
        }

        $purchase->load('purchaseItems');
        $existingLayers = InventoryCostLayer::withoutGlobalScope('tenant')
            ->where('source_type', Purchase::class)
            ->where('source_id', (int) $purchase->id)
            ->lockForUpdate()
            ->get()
            ->keyBy('source_item_id');

        $affectedProductIds = [];
        $seenItemIds = [];

        foreach ($purchase->purchaseItems as $item) {
            $itemId = (int) $item->id;
            $seenItemIds[] = $itemId;
            $affectedProductIds[] = (int) $item->product_id;

            $effectiveCost = ($item->net_unit_cost !== null && (float) $item->net_unit_cost >= 0)
                ? round((float) $item->net_unit_cost, 6)
                : round((float) ($item->product_cost ?? 0), 6);
            $newQty = round((float) $item->quantity, 6);

            $layer = $existingLayers->get($itemId);
            if ($layer) {
                $consumedQty = max(0.0, (float) $layer->quantity_initial - (float) $layer->quantity_remaining);
                $newRemaining = max(0.0, round($newQty - $consumedQty, 6));
                $layer->update([
                    'warehouse_id' => (int) $purchase->warehouse_id,
                    'unit_cost' => $effectiveCost,
                    'quantity_initial' => $newQty,
                    'quantity_remaining' => $newRemaining,
                ]);
            } else {
                InventoryCostLayer::create([
                    'tenant_id' => $purchase->tenant_id ?? $this->resolveTenantId((int) $purchase->warehouse_id, (int) $item->product_id),
                    'warehouse_id' => (int) $purchase->warehouse_id,
                    'product_id' => (int) $item->product_id,
                    'source_type' => Purchase::class,
                    'source_id' => (int) $purchase->id,
                    'source_item_id' => $itemId,
                    'unit_cost' => $effectiveCost,
                    'quantity_initial' => $newQty,
                    'quantity_remaining' => $newQty,
                    'received_at' => $purchase->date ? Carbon::parse($purchase->date) : Carbon::now(),
                ]);
            }
        }

        // Remove layers belonging to deleted purchase items
        foreach ($existingLayers as $itemId => $layer) {
            if (! in_array((int) $itemId, $seenItemIds, true)) {
                $affectedProductIds[] = (int) $layer->product_id;
                $layer->delete();
            }
        }

        foreach (array_unique($affectedProductIds) as $productId) {
            $this->syncProductMasterCost($productId);
        }
    }

    /**
     * Reverse/remove all layers created by a specific source transaction (or a specific item line).
     */
    public function reverseSourceLayers(string $sourceType, int $sourceId, ?int $sourceItemId = null): void
    {
        if (! $this->hasLayerTable()) {
            return;
        }

        $query = InventoryCostLayer::withoutGlobalScope('tenant')
            ->where('source_type', $sourceType)
            ->where('source_id', $sourceId);

        if ($sourceItemId !== null) {
            $query->where('source_item_id', $sourceItemId);
        }

        $layers = $query->lockForUpdate()->get();

        if ($layers->isEmpty()) {
            return;
        }

        $affectedProductIds = $layers->pluck('product_id')->map(fn ($id) => (int) $id)->unique()->all();

        $deleteQuery = InventoryCostLayer::withoutGlobalScope('tenant')
            ->where('source_type', $sourceType)
            ->where('source_id', $sourceId);

        if ($sourceItemId !== null) {
            $deleteQuery->where('source_item_id', $sourceItemId);
        }

        $deleteQuery->delete();

        foreach ($affectedProductIds as $productId) {
            $this->syncProductMasterCost($productId);
        }
    }

    /**
     * Mark cost layers created by a reversed source transaction as reversed instead of hard-deleting them,
     * preserving historical batch auditability while zeroing remaining quantity.
     */
    public function markSourceLayersReversed(string $sourceType, int $sourceId, ?int $sourceItemId = null): void
    {
        if (! $this->hasLayerTable()) {
            return;
        }

        if (! Schema::hasColumn('inventory_cost_layers', 'status')) {
            $this->reverseSourceLayers($sourceType, $sourceId, $sourceItemId);

            return;
        }

        $query = InventoryCostLayer::withoutGlobalScope('tenant')
            ->where('source_type', $sourceType)
            ->where('source_id', $sourceId);

        if ($sourceItemId !== null) {
            $query->where('source_item_id', $sourceItemId);
        }

        $layers = $query->lockForUpdate()->get();
        if ($layers->isEmpty()) {
            return;
        }

        $affectedProductIds = $layers->pluck('product_id')->map(fn ($id) => (int) $id)->unique()->all();

        $updateQuery = InventoryCostLayer::withoutGlobalScope('tenant')
            ->where('source_type', $sourceType)
            ->where('source_id', $sourceId);

        if ($sourceItemId !== null) {
            $updateQuery->where('source_item_id', $sourceItemId);
        }

        $updates = ['quantity_remaining' => 0.0, 'status' => 'reversed'];
        if (Schema::hasColumn('inventory_cost_layers', 'reversed_at')) {
            $updates['reversed_at'] = now();
        }
        $updateQuery->update($updates);

        foreach ($affectedProductIds as $productId) {
            $this->syncProductMasterCost($productId);
        }
    }

    /**
     * Record exact consumed FIFO batch snapshots (quantity_remaining = 0) so later
     * transfer completions/edits/cancellations or purchase return reversals restore exact batch costs.
     *
     * @param  array<int, array<string, mixed>>  $allocations
     */
    public function recordConsumedBatchSnapshots(
        string $batchSourceType,
        int $warehouseId,
        int $productId,
        int $sourceId,
        int $sourceItemId,
        array $allocations,
        ?float $fallbackUnitCost = null,
        ?float $fallbackQty = null,
        $fallbackReceivedAt = null,
        ?string $tenantId = null
    ): void {
        if (! $this->hasLayerTable()) {
            return;
        }

        $resolvedTenantId = $this->resolveTenantId($warehouseId, $productId, $tenantId);
        $entries = [];

        foreach ($allocations as $alloc) {
            $q = round((float) ($alloc['quantity'] ?? 0), 6);
            if ($q <= self::EPSILON) {
                continue;
            }
            $entries[] = [
                'unit_cost' => round((float) ($alloc['unit_cost'] ?? 0), 6),
                'quantity' => $q,
                'received_at' => ! empty($alloc['received_at'])
                    ? Carbon::parse($alloc['received_at'])
                    : ($fallbackReceivedAt ? Carbon::parse($fallbackReceivedAt) : Carbon::now()),
            ];
        }

        $recordedQty = array_sum(array_column($entries, 'quantity'));
        $remainingFallback = $fallbackQty !== null ? round($fallbackQty - $recordedQty, 6) : 0.0;
        if ($remainingFallback > self::EPSILON && $fallbackUnitCost !== null) {
            $entries[] = [
                'unit_cost' => round($fallbackUnitCost, 6),
                'quantity' => $remainingFallback,
                'received_at' => $fallbackReceivedAt ? Carbon::parse($fallbackReceivedAt) : Carbon::now(),
            ];
        }

        foreach ($entries as $entry) {
            InventoryCostLayer::create([
                'tenant_id' => $resolvedTenantId,
                'warehouse_id' => $warehouseId,
                'product_id' => $productId,
                'source_type' => $batchSourceType,
                'source_id' => $sourceId,
                'source_item_id' => $sourceItemId,
                'unit_cost' => $entry['unit_cost'],
                'quantity_initial' => $entry['quantity'],
                'quantity_remaining' => 0.0,
                'received_at' => $entry['received_at'],
            ]);
        }
    }

    /**
     * Restore exact source layers from previously recorded consumed batch snapshots (LIFO),
     * falling back to legacy cost only when no snapshot rows exist.
     */
    public function restoreConsumedBatchSnapshots(
        string $batchSourceType,
        string $restoreSourceType,
        int $warehouseId,
        int $productId,
        int $sourceId,
        ?int $sourceItemId,
        float $qtyToRestore,
        ?float $legacyFallbackCost = null,
        ?string $tenantId = null
    ): void {
        $this->restoreConsumedBatchSnapshotsDetailed(
            $batchSourceType,
            $restoreSourceType,
            $warehouseId,
            $productId,
            $sourceId,
            $sourceItemId,
            $qtyToRestore,
            $legacyFallbackCost,
            $tenantId
        );
    }

    /**
     * Restore consumed batch snapshots (LIFO) and return total/unit restored cost metadata.
     *
     * @return array{total_cost: float, unit_cost: float|null, restored_qty: float}
     */
    public function restoreConsumedBatchSnapshotsDetailed(
        string $batchSourceType,
        string $restoreSourceType,
        int $warehouseId,
        int $productId,
        int $sourceId,
        ?int $sourceItemId,
        float $qtyToRestore,
        ?float $legacyFallbackCost = null,
        ?string $tenantId = null
    ): array {
        if ($qtyToRestore <= self::EPSILON || ! $this->hasLayerTable()) {
            return ['total_cost' => 0.0, 'unit_cost' => null, 'restored_qty' => 0.0];
        }

        $query = InventoryCostLayer::withoutGlobalScope('tenant')
            ->where('source_type', $batchSourceType)
            ->where('source_id', $sourceId)
            ->where('warehouse_id', $warehouseId)
            ->where('product_id', $productId)
            ->orderByDesc('id');

        if ($sourceItemId !== null) {
            $query->where('source_item_id', $sourceItemId);
        }

        $snapshots = $query->lockForUpdate()->get();
        $remaining = round($qtyToRestore, 6);
        $restoredQty = 0.0;
        $totalCost = 0.0;

        foreach ($snapshots as $snap) {
            if ($remaining <= self::EPSILON) {
                break;
            }
            $avail = round((float) $snap->quantity_initial, 6);
            if ($avail <= self::EPSILON) {
                $snap->delete();
                continue;
            }

            $take = min($avail, $remaining);
            $sliceCost = (float) $snap->unit_cost;
            $this->restoreLayer(
                $warehouseId,
                $productId,
                $take,
                $sliceCost,
                $restoreSourceType,
                $sourceId,
                $sourceItemId,
                $snap->received_at ?? Carbon::now(),
                $tenantId
            );

            $restoredQty = round($restoredQty + $take, 6);
            $totalCost += $take * $sliceCost;

            $left = round($avail - $take, 6);
            if ($left <= self::EPSILON) {
                $snap->delete();
            } else {
                $snap->update(['quantity_initial' => $left]);
            }

            $remaining = round($remaining - $take, 6);
        }

        if ($remaining > self::EPSILON && $legacyFallbackCost !== null) {
            $this->restoreLayer(
                $warehouseId,
                $productId,
                $remaining,
                $legacyFallbackCost,
                $restoreSourceType,
                $sourceId,
                $sourceItemId,
                Carbon::now(),
                $tenantId
            );
            $restoredQty = round($restoredQty + $remaining, 6);
            $totalCost += $remaining * (float) $legacyFallbackCost;
        }

        return [
            'total_cost' => round($totalCost, 6),
            'unit_cost' => $restoredQty > self::EPSILON ? round($totalCost / $restoredQty, 6) : null,
            'restored_qty' => $restoredQty,
        ];
    }

    /**
     * Credit destination warehouse layers using the exact FIFO batch snapshots consumed at source.
     */
    public function creditLayersFromConsumedSnapshots(
        string $batchSourceType,
        string $destSourceType,
        int $destWarehouseId,
        int $productId,
        int $sourceId,
        int $sourceItemId,
        float $qtyToCredit,
        ?float $fallbackUnitCost = null,
        $receivedAt = null,
        ?string $tenantId = null
    ): void {
        if ($qtyToCredit <= self::EPSILON || ! $this->hasLayerTable()) {
            return;
        }

        $snapshots = InventoryCostLayer::withoutGlobalScope('tenant')
            ->where('source_type', $batchSourceType)
            ->where('source_id', $sourceId)
            ->where('source_item_id', $sourceItemId)
            ->where('product_id', $productId)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        // Skip slice quantities already credited to destination for this source item
        $alreadyCredited = (float) InventoryCostLayer::withoutGlobalScope('tenant')
            ->where('source_type', $destSourceType)
            ->where('source_id', $sourceId)
            ->where('source_item_id', $sourceItemId)
            ->where('warehouse_id', $destWarehouseId)
            ->where('product_id', $productId)
            ->lockForUpdate()
            ->sum('quantity_initial');

        $skip = round($alreadyCredited, 6);
        $need = round($qtyToCredit, 6);

        foreach ($snapshots as $snap) {
            if ($need <= self::EPSILON) {
                break;
            }
            $batchQty = round((float) $snap->quantity_initial, 6);
            if ($skip > self::EPSILON) {
                $consumeSkip = min($skip, $batchQty);
                $batchQty = round($batchQty - $consumeSkip, 6);
                $skip = round($skip - $consumeSkip, 6);
            }
            if ($batchQty <= self::EPSILON) {
                continue;
            }

            $take = min($batchQty, $need);
            $this->restoreLayer(
                $destWarehouseId,
                $productId,
                $take,
                (float) $snap->unit_cost,
                $destSourceType,
                $sourceId,
                $sourceItemId,
                $receivedAt ?? ($snap->received_at ?? Carbon::now()),
                $tenantId
            );
            $need = round($need - $take, 6);
        }

        if ($need > self::EPSILON && $fallbackUnitCost !== null) {
            $this->restoreLayer(
                $destWarehouseId,
                $productId,
                $need,
                $fallbackUnitCost,
                $destSourceType,
                $sourceId,
                $sourceItemId,
                $receivedAt ?? Carbon::now(),
                $tenantId
            );
        }
    }

    /**
     * Reduce or reverse layers created by a specific source transaction/item,
     * consuming any shortfall from remaining warehouse FIFO layers if part of the layer was already sold.
     */
    public function reduceOrReverseSourceLayer(
        string $sourceType,
        int $sourceId,
        ?int $sourceItemId,
        int $warehouseId,
        int $productId,
        float $qtyToReduce
    ): void {
        if ($qtyToReduce <= self::EPSILON || ! $this->hasLayerTable()) {
            return;
        }

        $query = InventoryCostLayer::withoutGlobalScope('tenant')
            ->where('source_type', $sourceType)
            ->where('source_id', $sourceId)
            ->where('warehouse_id', $warehouseId)
            ->where('product_id', $productId)
            ->orderByDesc('id');

        if ($sourceItemId !== null) {
            $query->where('source_item_id', $sourceItemId);
        }

        $layers = $query->lockForUpdate()->get();
        $remainingToReduce = round($qtyToReduce, 6);
        $touched = false;

        foreach ($layers as $layer) {
            if ($remainingToReduce <= self::EPSILON) {
                break;
            }
            $avail = round((float) $layer->quantity_remaining, 6);
            $initial = round((float) $layer->quantity_initial, 6);

            if ($avail > self::EPSILON) {
                $take = min($avail, $remainingToReduce);
                $newRem = round($avail - $take, 6);
                $newInit = max(0.0, round($initial - $take, 6));
                if ($newInit <= self::EPSILON && $newRem <= self::EPSILON) {
                    $layer->delete();
                } else {
                    $layer->update([
                        'quantity_initial' => $newInit,
                        'quantity_remaining' => $newRem < self::EPSILON ? 0.0 : $newRem,
                    ]);
                }
                $remainingToReduce = round($remainingToReduce - $take, 6);
                $touched = true;
            } else {
                // Layer already consumed downstream; delete empty placeholder if removing full item
                if ($initial <= $remainingToReduce + self::EPSILON) {
                    $layer->delete();
                }
            }
        }

        if ($remainingToReduce > self::EPSILON) {
            $this->consumeFifo($warehouseId, $productId, $remainingToReduce);
        } elseif ($touched) {
            $this->syncProductMasterCost($productId);
        }
    }

    /**
     * Safely reduce or reverse an Adjustment addition layer using ONLY its own remaining unconsumed stock.
     * Rejects reversal/reduction if any portion of the requested quantity was already sold or consumed downstream,
     * preserving subsequent Purchase/Transfer layers intact.
     *
     * @return array{total_cost: float, unit_cost: float|null, reduced_qty: float, has_layer: bool}
     */
    public function reduceOrReverseAdjustmentAdditionLayer(
        int $adjustmentId,
        int $adjustmentItemId,
        int $warehouseId,
        int $productId,
        float $qtyToReduce
    ): array {
        if ($qtyToReduce <= self::EPSILON || ! $this->hasLayerTable()) {
            return ['total_cost' => 0.0, 'unit_cost' => null, 'reduced_qty' => 0.0, 'has_layer' => false];
        }

        $layers = InventoryCostLayer::withoutGlobalScope('tenant')
            ->where('source_type', \App\Models\Adjustment::class)
            ->where('source_id', $adjustmentId)
            ->where('source_item_id', $adjustmentItemId)
            ->where('warehouse_id', $warehouseId)
            ->where('product_id', $productId)
            ->orderByDesc('id')
            ->lockForUpdate()
            ->get();

        if ($layers->isEmpty()) {
            return ['total_cost' => 0.0, 'unit_cost' => null, 'reduced_qty' => 0.0, 'has_layer' => false];
        }

        $remainingInLayer = round((float) $layers->sum('quantity_remaining'), 6);
        if (($remainingInLayer + self::EPSILON) < $qtyToReduce) {
            $alreadyConsumed = round(max(0.0, $qtyToReduce - $remainingInLayer), 6);
            throw new \Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException(
                "Cannot reverse adjustment addition: {$alreadyConsumed} unit(s) from this adjustment batch have already been sold or consumed."
            );
        }

        $remainingToDeduct = round($qtyToReduce, 6);
        $totalCost = 0.0;
        $reducedQty = 0.0;

        foreach ($layers as $layer) {
            if ($remainingToDeduct <= self::EPSILON) {
                break;
            }
            $avail = round((float) $layer->quantity_remaining, 6);
            $initial = round((float) $layer->quantity_initial, 6);
            if ($avail <= self::EPSILON) {
                continue;
            }

            $take = min($avail, $remainingToDeduct);
            $newRem = round($avail - $take, 6);
            $newInit = max(0.0, round($initial - $take, 6));
            $layerCost = (float) $layer->unit_cost;

            if ($newInit <= self::EPSILON && $newRem <= self::EPSILON) {
                $layer->delete();
            } else {
                $layer->update([
                    'quantity_initial' => $newInit,
                    'quantity_remaining' => $newRem < self::EPSILON ? 0.0 : $newRem,
                ]);
            }

            $totalCost += $take * $layerCost;
            $reducedQty = round($reducedQty + $take, 6);
            $remainingToDeduct = round($remainingToDeduct - $take, 6);
        }

        if ($reducedQty > self::EPSILON) {
            $this->syncProductMasterCost($productId);
        }

        return [
            'total_cost' => round($totalCost, 6),
            'unit_cost' => $reducedQty > self::EPSILON ? round($totalCost / $reducedQty, 6) : null,
            'reduced_qty' => $reducedQty,
            'has_layer' => true,
        ];
    }

    /**
     * Delete all batch snapshot rows belonging to a source transaction (or item).
     */
    public function clearBatchSnapshots(string $batchSourceType, int $sourceId, ?int $sourceItemId = null): void
    {
        if (! $this->hasLayerTable()) {
            return;
        }

        $query = InventoryCostLayer::withoutGlobalScope('tenant')
            ->where('source_type', $batchSourceType)
            ->where('source_id', $sourceId);

        if ($sourceItemId !== null) {
            $query->where('source_item_id', $sourceItemId);
        }

        $query->delete();
    }

    /**
     * Sync `products.product_cost` to weighted average unit cost of active remaining layers.
     * Only updates when positive active layers exist (preserves last known cost when sold out).
     */
    public function syncProductMasterCost(int $productId): void
    {
        if (! $this->hasLayerTable()) {
            return;
        }

        $activeLayers = InventoryCostLayer::withoutGlobalScope('tenant')
            ->where('product_id', $productId)
            ->where('quantity_remaining', '>', 0)
            ->get(['quantity_remaining', 'unit_cost']);

        $totalQty = 0.0;
        $totalVal = 0.0;
        foreach ($activeLayers as $layer) {
            $q = (float) $layer->quantity_remaining;
            if ($q <= self::EPSILON) {
                continue;
            }
            $totalQty += $q;
            $totalVal += $q * (float) $layer->unit_cost;
        }

        if ($totalQty > self::EPSILON) {
            $weightedAvg = round($totalVal / $totalQty, 4);
            Product::withoutGlobalScope('tenant')
                ->whereKey($productId)
                ->update(['product_cost' => $weightedAvg]);
        }
    }

    private function buildMasterFallbackResult(float $quantity, ?float $masterCost): array
    {
        if ($masterCost === null) {
            return [
                'total_cost' => 0.0,
                'unit_cost' => null,
                'source' => 'missing',
                'has_missing_cost' => true,
                'allocations' => [],
            ];
        }

        return [
            'total_cost' => round($quantity * $masterCost, 6),
            'unit_cost' => round($masterCost, 6),
            'source' => 'master_fallback',
            'has_missing_cost' => false,
            'allocations' => [],
        ];
    }

    private function resolveTenantId(int $warehouseId, int $productId, ?string $tenantId = null): ?string
    {
        return $tenantId
            ?? Warehouse::withoutGlobalScope('tenant')->whereKey($warehouseId)->value('tenant_id')
            ?? Product::withoutGlobalScope('tenant')->whereKey($productId)->value('tenant_id');
    }
}
