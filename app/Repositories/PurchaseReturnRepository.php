<?php

namespace App\Repositories;

use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\PurchaseReturn;
use App\Models\PurchaseReturnItem;
use App\Models\Supplier;
use App\Models\Warehouse;
use App\Services\StockMovementService;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Class PurchaseReturnRepository
 */
class PurchaseReturnRepository extends BaseRepository
{
    /**
     * @var array
     */
    protected $fieldSearchable = [
        'date',
        'reference_code',
        'tax_rate',
        'tax_amount',
        'discount',
        'shipping',
        'grand_total',
        'received_amount',
        'paid_amount',
        'payment_type',
        'notes',
        'created_at',
    ];

    /**
     * @var string[]
     */
    protected $allowedFields = [
        'date',
        'tax_rate',
        'tax_amount',
        'discount',
        'shipping',
        'grand_total',
        'received_amount',
        'notes',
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
        return PurchaseReturn::class;
    }

    /**
     * Validate and prepare all Purchase Return items, unit parity, pricing bounds,
     * shared linked+unlinked supplier/warehouse cumulative quota, and deterministic stock lock pairs.
     *
     * S1 Lock Order:
     * 1. Matching RECEIVED Purchases for (supplier_id, warehouse_id) + optional linked Purchase ID (sorted by ID ASC)
     * 2. Relevant PurchaseReturn rows (ordered by ID ASC)
     * 3. ManageStock rows (sorted by warehouse_id, product_id via StockMovementService::lockStockRows)
     *
     * @return array{
     *     linked_purchase: ?Purchase,
     *     items: array<int, array<string, mixed>>,
     *     pairs: array<int, array{warehouse_id: int, product_id: int}>,
     *     order: array<string, float>
     * }
     */
    private function parsePositivePaymentMethodId(mixed $rawPaymentType): int
    {
        if (is_int($rawPaymentType)) {
            if ($rawPaymentType > 0) {
                return $rawPaymentType;
            }
            throw new UnprocessableEntityHttpException('Selected payment method is invalid for this store.');
        }

        if (is_string($rawPaymentType) && preg_match('/^\d+$/', $rawPaymentType) === 1) {
            $parsed = (int) $rawPaymentType;
            if ($parsed > 0) {
                return $parsed;
            }
        }

        throw new UnprocessableEntityHttpException('Selected payment method is invalid for this store.');
    }

    private function resolveTenantScopedPaymentMethodId(mixed $rawPaymentType, string $tenantId): int
    {
        $paymentMethodId = $this->parsePositivePaymentMethodId($rawPaymentType);
        $exists = PaymentMethod::withoutGlobalScope('tenant')
            ->where('tenant_id', $tenantId)
            ->whereKey($paymentMethodId)
            ->exists();
        if (! $exists) {
            throw new UnprocessableEntityHttpException('Selected payment method is invalid for this store.');
        }

        return $paymentMethodId;
    }

    private function validateSubmittedReturnAmount(mixed $rawAmount, float $serverGrandTotal, string $fieldLabel): float
    {
        if (! is_numeric($rawAmount)) {
            throw new UnprocessableEntityHttpException("Invalid {$fieldLabel}.");
        }
        $submitted = (float) $rawAmount;
        if ($submitted < 0.0 || ! is_finite($submitted)) {
            throw new UnprocessableEntityHttpException("{$fieldLabel} cannot be negative.");
        }
        if (round($submitted, 6) > round($serverGrandTotal, 6)) {
            throw new UnprocessableEntityHttpException("{$fieldLabel} cannot exceed purchase return grand total.");
        }

        return $submitted;
    }

    private function prepareAndValidatePurchaseReturn(
        array $input,
        ?PurchaseReturn $existingReturn,
        StockMovementService $stockService,
        ?string $tenantId = null
    ): array {
        $items = $input['purchase_return_items'] ?? [];
        if (empty($items) || ! is_array($items)) {
            throw new UnprocessableEntityHttpException('At least one purchase return item is required.');
        }

        $supplierId = (int) ($input['supplier_id'] ?? 0);
        $warehouseId = (int) ($input['warehouse_id'] ?? 0);
        $purchaseId = ! empty($input['purchase_id']) ? (int) $input['purchase_id'] : null;

        // Deterministic S1 lock on all active matching RECEIVED supplier+warehouse purchases (plus explicit purchase_id if given)
        $lockQuery = Purchase::withoutGlobalScope('tenant')
            ->when($tenantId !== null && $tenantId !== '', static fn ($q) => $q->where('tenant_id', $tenantId))
            ->where('supplier_id', $supplierId)
            ->where('warehouse_id', $warehouseId)
            ->where('status', Purchase::RECEIVED);
        if (Schema::hasColumn('purchases', 'lifecycle_state')) {
            $lockQuery->where(static function ($q): void {
                $q->whereNotIn('lifecycle_state', ['voided', 'reversed'])->orWhereNull('lifecycle_state');
            });
        }
        $lockIds = $lockQuery->pluck('id')->all();
        if ($purchaseId !== null) {
            $lockIds[] = $purchaseId;
        }
        $lockIds = array_values(array_unique(array_map('intval', $lockIds)));
        sort($lockIds);

        $lockedPurchases = ! empty($lockIds)
            ? Purchase::withoutGlobalScope('tenant')
                ->when($tenantId !== null && $tenantId !== '', static fn ($q) => $q->where('tenant_id', $tenantId))
                ->whereIn('id', $lockIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id')
            : collect();

        $linkedPurchase = null;
        if ($purchaseId !== null) {
            $linkedPurchase = $lockedPurchases->get($purchaseId);
            if (! $linkedPurchase) {
                throw new UnprocessableEntityHttpException('Purchase Does Not exist');
            }
            if (Schema::hasColumn('purchases', 'lifecycle_state') && in_array((string) ($linkedPurchase->lifecycle_state ?? ''), ['voided', 'reversed'], true)) {
                throw new UnprocessableEntityHttpException('Cannot return items from a voided or reversed purchase.');
            }
            if ((int) $linkedPurchase->status !== Purchase::RECEIVED) {
                throw new UnprocessableEntityHttpException('Cannot return items from a purchase that has not been received.');
            }
            if ((int) $linkedPurchase->supplier_id !== $supplierId || (int) $linkedPurchase->warehouse_id !== $warehouseId) {
                throw new UnprocessableEntityHttpException('Purchase return supplier and warehouse must match the original purchase.');
            }
        }

        $hasLifecycleCol = Schema::hasColumn('purchases', 'lifecycle_state');
        $eligiblePurchases = $lockedPurchases->filter(static function (Purchase $p) use ($supplierId, $warehouseId, $hasLifecycleCol): bool {
            if ($hasLifecycleCol && in_array((string) ($p->lifecycle_state ?? ''), ['voided', 'reversed'], true)) {
                return false;
            }

            return (int) $p->supplier_id === $supplierId
                && (int) $p->warehouse_id === $warehouseId
                && (int) $p->status === Purchase::RECEIVED;
        });

        if ($eligiblePurchases->isEmpty()) {
            throw new UnprocessableEntityHttpException('Purchase Does Not exist');
        }

        $eligiblePurchaseIds = $eligiblePurchases->keys()->all();

        // Lock all active PurchaseReturn rows for this supplier+warehouse (voided/reversed returns release quota)
        $poolReturnsQuery = PurchaseReturn::withoutGlobalScope('tenant')
            ->when($tenantId !== null && $tenantId !== '', static fn ($q) => $q->where('tenant_id', $tenantId))
            ->where('supplier_id', $supplierId)
            ->where('warehouse_id', $warehouseId);
        if (Schema::hasColumn('purchases_return', 'lifecycle_state')) {
            $poolReturnsQuery->where(static function ($q): void {
                $q->whereNotIn('lifecycle_state', ['voided', 'reversed'])->orWhereNull('lifecycle_state');
            });
        }
        if ($existingReturn) {
            $poolReturnsQuery->where('id', '!=', $existingReturn->id);
        }
        $poolOtherReturns = $poolReturnsQuery->orderBy('id')->lockForUpdate()->get();
        $poolOtherReturnIds = $poolOtherReturns->pluck('id')->all();
        $linkedOtherReturns = $linkedPurchase
            ? $poolOtherReturns->filter(static fn (PurchaseReturn $r): bool => (int) $r->purchase_id === (int) $linkedPurchase->id)
            : collect();
        $linkedOtherReturnIds = $linkedOtherReturns->pluck('id')->all();

        $allPurchaseItems = PurchaseItem::whereIn('purchase_id', $eligiblePurchaseIds)->get();
        $purchaseItemsByPurchase = $allPurchaseItems->groupBy('purchase_id');

        // Track linked returns per (purchase_id, product_id) so exhausted purchases cannot mask lower-cost remaining lots
        $linkedReturnIds = $poolOtherReturns->whereNotNull('purchase_id')->pluck('id')->all();
        $linkedQtyRemainingByPurchaseProduct = [];
        if (! empty($linkedReturnIds)) {
            $linkedItems = PurchaseReturnItem::whereIn('purchase_return_id', $linkedReturnIds)
                ->get(['purchase_return_id', 'product_id', 'quantity']);
            $purchaseByReturnId = $poolOtherReturns->pluck('purchase_id', 'id');
            foreach ($linkedItems as $li) {
                $pIdForReturn = (int) ($purchaseByReturnId->get($li->purchase_return_id) ?? 0);
                $prodIdForReturn = (int) $li->product_id;
                if ($pIdForReturn > 0 && $prodIdForReturn > 0) {
                    $key = "{$pIdForReturn}:{$prodIdForReturn}";
                    $linkedQtyRemainingByPurchaseProduct[$key] = ($linkedQtyRemainingByPurchaseProduct[$key] ?? 0.0) + (float) $li->quantity;
                }
            }
        }

        $poolMetaByProduct = [];
        $poolOrigGrandTotal = 0.0;
        $poolOrigTotalNetWithTax = 0.0;

        foreach ($eligiblePurchases as $ep) {
            $poolOrigGrandTotal += max(0.0, (float) ($ep->grand_total ?? 0));
            $epItems = $purchaseItemsByPurchase->get($ep->id, collect());
            $epSubTotal = (float) $epItems->sum('sub_total');
            $epNetWithTax = $epSubTotal > 0.0
                ? max(0.0, ($epSubTotal - max(0.0, (float) ($ep->discount ?? 0))) + max(0.0, (float) ($ep->tax_amount ?? 0)))
                : 0.0;
            $poolOrigTotalNetWithTax += $epNetWithTax;
            $epOrderFactor = $epSubTotal > 0.0 ? ($epNetWithTax / $epSubTotal) : 1.0;

            foreach ($epItems as $epItem) {
                $pid = (int) $epItem->product_id;
                $qty = (float) ($epItem->quantity ?? 0);
                $cost = (float) ($epItem->product_cost ?? 0);
                $sub = (float) ($epItem->sub_total ?? 0);
                $rawUnit = $epItem->getRawOriginal('purchase_unit');
                $effUnitSub = $qty > 0.0 ? ($sub / $qty) : 0.0;
                $effNetWithTaxPerUnit = $effUnitSub * $epOrderFactor;

                // Deduct prior linked returns attributed to this exact purchase before marking lot as unexhausted
                $linkedKey = "{$ep->id}:{$pid}";
                $linkedToConsume = min($qty, $linkedQtyRemainingByPurchaseProduct[$linkedKey] ?? 0.0);
                $linkedQtyRemainingByPurchaseProduct[$linkedKey] = max(0.0, ($linkedQtyRemainingByPurchaseProduct[$linkedKey] ?? 0.0) - $linkedToConsume);
                $unlinkedAvailableQtyInLine = max(0.0, $qty - $linkedToConsume);

                if (! isset($poolMetaByProduct[$pid])) {
                    $poolMetaByProduct[$pid] = [
                        'purchased_qty' => 0.0,
                        'max_unit_cost' => 0.0,
                        'orig_sub_total' => 0.0,
                        'max_effective_unit_sub' => 0.0,
                        'max_effective_net_with_tax_unit' => 0.0,
                        'unexhausted_distinct_costs' => [],
                        'min_unexhausted_cost' => null,
                        'max_unexhausted_cost' => null,
                        'min_unexhausted_effective_unit_sub' => null,
                        'min_unexhausted_net_with_tax_unit' => null,
                        'max_unexhausted_effective_unit_sub' => 0.0,
                        'max_unexhausted_net_with_tax_unit' => 0.0,
                        'raw_units' => [],
                    ];
                }
                $poolMetaByProduct[$pid]['purchased_qty'] += $qty;
                $poolMetaByProduct[$pid]['max_unit_cost'] = max($poolMetaByProduct[$pid]['max_unit_cost'], $cost);
                $poolMetaByProduct[$pid]['orig_sub_total'] += $sub;
                $poolMetaByProduct[$pid]['max_effective_unit_sub'] = max($poolMetaByProduct[$pid]['max_effective_unit_sub'], $effUnitSub);
                $poolMetaByProduct[$pid]['max_effective_net_with_tax_unit'] = max($poolMetaByProduct[$pid]['max_effective_net_with_tax_unit'], $effNetWithTaxPerUnit);
                if ($unlinkedAvailableQtyInLine > 1e-9) {
                    $costKey = number_format($cost, 4, '.', '');
                    $poolMetaByProduct[$pid]['unexhausted_distinct_costs'][$costKey] = true;
                    $poolMetaByProduct[$pid]['min_unexhausted_cost'] = $poolMetaByProduct[$pid]['min_unexhausted_cost'] === null
                        ? $cost
                        : min($poolMetaByProduct[$pid]['min_unexhausted_cost'], $cost);
                    $poolMetaByProduct[$pid]['max_unexhausted_cost'] = $poolMetaByProduct[$pid]['max_unexhausted_cost'] === null
                        ? $cost
                        : max($poolMetaByProduct[$pid]['max_unexhausted_cost'], $cost);
                    $poolMetaByProduct[$pid]['min_unexhausted_effective_unit_sub'] = $poolMetaByProduct[$pid]['min_unexhausted_effective_unit_sub'] === null
                        ? $effUnitSub
                        : min($poolMetaByProduct[$pid]['min_unexhausted_effective_unit_sub'], $effUnitSub);
                    $poolMetaByProduct[$pid]['min_unexhausted_net_with_tax_unit'] = $poolMetaByProduct[$pid]['min_unexhausted_net_with_tax_unit'] === null
                        ? $effNetWithTaxPerUnit
                        : min($poolMetaByProduct[$pid]['min_unexhausted_net_with_tax_unit'], $effNetWithTaxPerUnit);
                    $poolMetaByProduct[$pid]['max_unexhausted_effective_unit_sub'] = max(
                        $poolMetaByProduct[$pid]['max_unexhausted_effective_unit_sub'],
                        $effUnitSub
                    );
                    $poolMetaByProduct[$pid]['max_unexhausted_net_with_tax_unit'] = max(
                        $poolMetaByProduct[$pid]['max_unexhausted_net_with_tax_unit'],
                        $effNetWithTaxPerUnit
                    );
                }
                if (! empty($rawUnit) && is_numeric($rawUnit)) {
                    $poolMetaByProduct[$pid]['raw_units'][] = (int) $rawUnit;
                }
            }
        }
        foreach ($poolMetaByProduct as &$pm) {
            $pm['raw_units'] = array_values(array_unique($pm['raw_units']));
        }
        unset($pm);

        $linkedMetaByProduct = [];
        $linkedItemsTotalSubTotal = 0.0;
        if ($linkedPurchase) {
            foreach ($purchaseItemsByPurchase->get($linkedPurchase->id, collect()) as $origItem) {
                $pid = (int) $origItem->product_id;
                $qty = (float) ($origItem->quantity ?? 0);
                $cost = (float) ($origItem->product_cost ?? 0);
                $sub = (float) ($origItem->sub_total ?? 0);
                $rawUnit = $origItem->getRawOriginal('purchase_unit');

                if (! isset($linkedMetaByProduct[$pid])) {
                    $linkedMetaByProduct[$pid] = [
                        'purchased_qty' => 0.0,
                        'max_unit_cost' => 0.0,
                        'orig_sub_total' => 0.0,
                        'raw_units' => [],
                    ];
                }
                $linkedMetaByProduct[$pid]['purchased_qty'] += $qty;
                $linkedMetaByProduct[$pid]['max_unit_cost'] = max($linkedMetaByProduct[$pid]['max_unit_cost'], $cost);
                $linkedMetaByProduct[$pid]['orig_sub_total'] += $sub;
                if (! empty($rawUnit) && is_numeric($rawUnit)) {
                    $linkedMetaByProduct[$pid]['raw_units'][] = (int) $rawUnit;
                }
                $linkedItemsTotalSubTotal += $sub;
            }
            foreach ($linkedMetaByProduct as &$lm) {
                $lm['raw_units'] = array_values(array_unique($lm['raw_units']));
            }
            unset($lm);
        }

        $existingReturnItemsById = $existingReturn
            ? $existingReturn->purchaseReturnItems->keyBy('id')
            : collect();

        $seenEditItemIds = [];
        $preparedItems = [];
        $requestedQtyByProduct = [];
        $requestedSubTotalByProduct = [];
        $pairs = [];

        foreach ($items as $rawItem) {
            $productId = (int) ($rawItem['product_id'] ?? 0);
            if ($productId <= 0) {
                throw new UnprocessableEntityHttpException('Invalid product specified for purchase return.');
            }

            // Tenant-scoped Product verification (S4)
            $product = Product::withoutGlobalScope('tenant')
                ->when($tenantId !== null && $tenantId !== '', static fn ($q) => $q->where('tenant_id', $tenantId))
                ->whereKey($productId)
                ->first();
            if (! $product) {
                throw new UnprocessableEntityHttpException('Selected product does not belong to the active store.');
            }

            if ($linkedPurchase && (! isset($linkedMetaByProduct[$productId]) || $linkedMetaByProduct[$productId]['purchased_qty'] <= 0.0)) {
                throw new UnprocessableEntityHttpException('Purchase Does Not exist');
            }
            if (! isset($poolMetaByProduct[$productId]) || $poolMetaByProduct[$productId]['purchased_qty'] <= 0.0) {
                throw new UnprocessableEntityHttpException('Purchase Does Not exist');
            }

            $refMeta = $linkedPurchase ? $linkedMetaByProduct[$productId] : $poolMetaByProduct[$productId];

            if (! is_null($rawItem['purchase_return_item_id'] ?? null)) {
                $editItemId = (int) $rawItem['purchase_return_item_id'];
                if (! $existingReturn || ! $existingReturnItemsById->has($editItemId)) {
                    throw new NotFoundHttpException('Purchase return item not found.');
                }
                if (isset($seenEditItemIds[$editItemId])) {
                    throw new UnprocessableEntityHttpException('Duplicate purchase_return_item_id in update payload.');
                }
                $seenEditItemIds[$editItemId] = true;

                $existingItem = $existingReturnItemsById->get($editItemId);
                if ((int) $existingItem->product_id !== $productId) {
                    throw new UnprocessableEntityHttpException('Cannot change product_id on an existing purchase return item.');
                }
            }

            $qty = $stockService->assertPositiveQuantity($rawItem['quantity'] ?? null, 'Return quantity must be greater than zero.');

            // Unit ownership & parity + original PurchaseItem unit validation (E)
            $submittedUnit = is_array($rawItem['purchase_unit'] ?? null)
                ? ($rawItem['purchase_unit']['id'] ?? $rawItem['purchase_unit']['value'] ?? null)
                : ($rawItem['purchase_unit'] ?? null);
            $stockService->assertSupportedUnitParity($product, $submittedUnit, 'purchase');

            if (! empty($submittedUnit) && is_numeric($submittedUnit) && ! empty($refMeta['raw_units'])) {
                if (! in_array((int) $submittedUnit, $refMeta['raw_units'], true)) {
                    throw new UnprocessableEntityHttpException('Return unit must match the original purchase item unit.');
                }
            }

            $resolvedUnit = (! empty($submittedUnit) && is_numeric($submittedUnit))
                ? (int) $submittedUnit
                : ($refMeta['raw_units'][0] ?? (is_numeric($product->purchase_unit) ? (int) $product->purchase_unit : 0));

            // Pricing bound D3/H + Microfix 3 conservative unlinked multi-cost safeguard:
            // For linked returns: bound to linkedPurchase item cost.
            // For standalone unlinked returns: only consider unexhausted purchases; if multiple distinct unit costs exist
            // across unexhausted lots, fail closed above minimum eligible cost so caller must link exact purchase_id.
            $hasSubmittedCost = isset($rawItem['product_cost']) && $rawItem['product_cost'] !== '' && $rawItem['product_cost'] !== null;
            if ($linkedPurchase) {
                $allowedUnitCostUpper = $refMeta['max_unit_cost'];
                $defaultUnitCost = round($allowedUnitCostUpper, 4);
            } else {
                if ($refMeta['min_unexhausted_cost'] === null) {
                    throw new UnprocessableEntityHttpException('Remaining purchased quantity to return is 0.');
                }
                $hasMultipleUnexhaustedCosts = count($refMeta['unexhausted_distinct_costs']) > 1;
                $allowedUnitCostUpper = $hasMultipleUnexhaustedCosts
                    ? $refMeta['min_unexhausted_cost']
                    : $refMeta['max_unexhausted_cost'];
                $defaultUnitCost = round($allowedUnitCostUpper, 4);
            }

            $submittedCost = $hasSubmittedCost ? (float) $rawItem['product_cost'] : $defaultUnitCost;

            if ($submittedCost < 0.0 || ! is_finite($submittedCost)) {
                throw new UnprocessableEntityHttpException('Return product cost cannot be negative.');
            }
            if ($submittedCost > ($allowedUnitCostUpper + 1e-6)) {
                $msg = (! $linkedPurchase && count($refMeta['unexhausted_distinct_costs']) > 1)
                    ? 'Multiple received purchases exist with different unit costs for this product; specify purchase_id to return above the minimum eligible unit cost.'
                    : 'Return unit cost cannot exceed the original purchase item unit cost.';
                throw new UnprocessableEntityHttpException($msg);
            }

            $normalizedItem = $rawItem;
            $normalizedItem['product_id'] = $productId;
            $normalizedItem['product_cost'] = $submittedCost;
            $normalizedItem['quantity'] = $qty;
            $normalizedItem['purchase_unit'] = $resolvedUnit;
            $normalizedItem['discount_type'] = $rawItem['discount_type'] ?? PurchaseReturn::FIXED;
            $normalizedItem['discount_value'] = $rawItem['discount_value'] ?? 0;
            $normalizedItem['tax_type'] = $rawItem['tax_type'] ?? PurchaseReturn::EXCLUSIVE;
            $normalizedItem['tax_value'] = $rawItem['tax_value'] ?? 0;

            $calculated = $this->calculationPurchaseReturnItems($normalizedItem);
            $preparedItems[] = $calculated;

            $requestedQtyByProduct[$productId] = ($requestedQtyByProduct[$productId] ?? 0.0) + $qty;
            $requestedSubTotalByProduct[$productId] = ($requestedSubTotalByProduct[$productId] ?? 0.0) + (float) $calculated['sub_total'];
            $pairs[] = ['warehouse_id' => $warehouseId, 'product_id' => $productId];
        }

        // Cumulative quantity & line refundable cap checks (BOTH linked per-purchase AND D2 shared pool)
        $linkedReturnedOrigMerchandiseShare = 0.0;
        $poolMaxNetWithTaxAllowed = 0.0;

        foreach ($requestedQtyByProduct as $productId => $requestedQty) {
            if ($linkedPurchase) {
                $lMeta = $linkedMetaByProduct[$productId];
                $linkedPriorQty = 0.0;
                $linkedPriorSub = 0.0;
                if (! empty($linkedOtherReturnIds)) {
                    $linkedPriorQty = (float) PurchaseReturnItem::whereIn('purchase_return_id', $linkedOtherReturnIds)
                        ->where('product_id', $productId)
                        ->sum('quantity');
                    $linkedPriorSub = (float) PurchaseReturnItem::whereIn('purchase_return_id', $linkedOtherReturnIds)
                        ->where('product_id', $productId)
                        ->sum('sub_total');
                }
                $linkedRemaining = max(0.0, round($lMeta['purchased_qty'] - $linkedPriorQty, 6));
                if ($requestedQty > ($linkedRemaining + 1e-9)) {
                    throw new UnprocessableEntityHttpException(
                        'Remaining purchased quantity to return is ' . $linkedRemaining . ' and you are trying to return ' . $requestedQty
                    );
                }

                $linkedOrigEffUnit = $lMeta['purchased_qty'] > 0.0 ? ($lMeta['orig_sub_total'] / $lMeta['purchased_qty']) : 0.0;
                $maxLinkedLineRefund = $linkedOrigEffUnit * $requestedQty;
                if ($requestedSubTotalByProduct[$productId] > ($maxLinkedLineRefund + 0.02)) {
                    throw new UnprocessableEntityHttpException(
                        'Purchase return line amount exceeds the original purchase line refundable amount after line discount and tax.'
                    );
                }
                if (($linkedPriorSub + $requestedSubTotalByProduct[$productId]) > ($lMeta['orig_sub_total'] + 0.02)) {
                    throw new UnprocessableEntityHttpException(
                        'Cumulative purchase return line amount exceeds the original purchase line total.'
                    );
                }
                $linkedReturnedOrigMerchandiseShare += $maxLinkedLineRefund;
            }

            // Shared supplier+warehouse pool quota check (applies to BOTH linked and unlinked per D2)
            $pMeta = $poolMetaByProduct[$productId];
            $poolPriorQty = 0.0;
            $poolPriorSub = 0.0;
            if (! empty($poolOtherReturnIds)) {
                $poolPriorQty = (float) PurchaseReturnItem::whereIn('purchase_return_id', $poolOtherReturnIds)
                    ->where('product_id', $productId)
                    ->sum('quantity');
                $poolPriorSub = (float) PurchaseReturnItem::whereIn('purchase_return_id', $poolOtherReturnIds)
                    ->where('product_id', $productId)
                    ->sum('sub_total');
            }
            $poolRemaining = max(0.0, round($pMeta['purchased_qty'] - $poolPriorQty, 6));
            if ($requestedQty > ($poolRemaining + 1e-9)) {
                throw new UnprocessableEntityHttpException(
                    'Remaining purchased quantity to return is ' . $poolRemaining . ' and you are trying to return ' . $requestedQty
                );
            }

            $effectiveUnitSubUpper = $linkedPurchase
                ? $pMeta['max_effective_unit_sub']
                : (count($pMeta['unexhausted_distinct_costs']) > 1
                    ? ($pMeta['min_unexhausted_effective_unit_sub'] ?? 0.0)
                    : $pMeta['max_unexhausted_effective_unit_sub']);

            if ($requestedSubTotalByProduct[$productId] > (($effectiveUnitSubUpper * $requestedQty) + 0.02)) {
                throw new UnprocessableEntityHttpException(
                    'Purchase return line amount exceeds original purchased line refundable amount.'
                );
            }
            if (($poolPriorSub + $requestedSubTotalByProduct[$productId]) > ($pMeta['orig_sub_total'] + 0.02)) {
                throw new UnprocessableEntityHttpException(
                    'Cumulative purchase return line amount exceeds total received purchase line value.'
                );
            }

            $effectiveNetWithTaxUnitUpper = $linkedPurchase
                ? $pMeta['max_effective_net_with_tax_unit']
                : (count($pMeta['unexhausted_distinct_costs']) > 1
                    ? ($pMeta['min_unexhausted_net_with_tax_unit'] ?? 0.0)
                    : $pMeta['max_unexhausted_net_with_tax_unit']);
            $poolMaxNetWithTaxAllowed += $effectiveNetWithTaxUnitUpper * $requestedQty;
        }

        // Server-side order totals calculation (S2)
        $subTotalAmount = array_reduce($preparedItems, static fn (float $carry, array $item): float => $carry + (float) $item['sub_total'], 0.0);
        $orderDiscount = (float) ($input['discount'] ?? 0);
        if ($orderDiscount < 0.0 || $orderDiscount > ($subTotalAmount + 1e-6)) {
            throw new UnprocessableEntityHttpException('Discount amount should not be greater than total.');
        }

        $afterDiscount = max(0.0, $subTotalAmount - $orderDiscount);
        $taxRate = (float) ($input['tax_rate'] ?? 0);
        if ($taxRate < 0.0 || $taxRate > 100.0) {
            throw new UnprocessableEntityHttpException('Please enter tax value between 0 to 100.');
        }

        $taxAmount = $afterDiscount * $taxRate / 100;
        $preShippingTotal = $afterDiscount + $taxAmount;

        $shipping = (float) ($input['shipping'] ?? 0);
        if ($shipping < 0.0 || $shipping > ($preShippingTotal + 1e-6)) {
            throw new UnprocessableEntityHttpException(__('messages.error.shipping_amount_not_be_greater'));
        }

        $grandTotal = $preShippingTotal + $shipping;

        if ($linkedPurchase) {
            $linkedPriorGrandTotal = (float) $linkedOtherReturns->sum('grand_total');
            $linkedOrigGrandTotal = max(0.0, (float) ($linkedPurchase->grand_total ?? 0));

            if ($linkedItemsTotalSubTotal > 0.0) {
                $linkedNetWithTax = max(
                    0.0,
                    ($linkedItemsTotalSubTotal - max(0.0, (float) ($linkedPurchase->discount ?? 0))) + max(0.0, (float) ($linkedPurchase->tax_amount ?? 0))
                );
                $maxLinkedProRata = $linkedNetWithTax * ($linkedReturnedOrigMerchandiseShare / $linkedItemsTotalSubTotal);

                if ($preShippingTotal > ($maxLinkedProRata + 0.02)) {
                    throw new UnprocessableEntityHttpException(
                        'Purchase return credit exceeds original purchase net refundable total (accounting for original discount and tax).'
                    );
                }
            }

            if (($linkedPriorGrandTotal + $grandTotal) > ($linkedOrigGrandTotal + 0.02)) {
                throw new UnprocessableEntityHttpException(
                    'Cumulative purchase return total cannot exceed original purchase grand total.'
                );
            }
        } else {
            if ($preShippingTotal > ($poolMaxNetWithTaxAllowed + 0.02)) {
                throw new UnprocessableEntityHttpException(
                    'Purchase return credit exceeds eligible received purchases net refundable total.'
                );
            }
        }

        $poolPriorNetBeforeShipping = (float) $poolOtherReturns->sum(
            static fn (PurchaseReturn $r): float => max(0.0, (float) ($r->grand_total ?? 0) - max(0.0, (float) ($r->shipping ?? 0)))
        );
        if (($poolPriorNetBeforeShipping + $preShippingTotal) > ($poolOrigTotalNetWithTax + 0.02)) {
            throw new UnprocessableEntityHttpException(
                'Cumulative supplier purchase return credit exceeds eligible received purchase values after discounts and taxes.'
            );
        }

        $poolPriorGrandTotal = (float) $poolOtherReturns->sum('grand_total');
        if (($poolPriorGrandTotal + $grandTotal) > ($poolOrigGrandTotal + 0.02)) {
            throw new UnprocessableEntityHttpException(
                'Cumulative supplier purchase return total cannot exceed total received purchase grand totals.'
            );
        }

        return [
            'linked_purchase' => $linkedPurchase,
            'items' => $preparedItems,
            'pairs' => $pairs,
            'order' => [
                'discount' => $orderDiscount,
                'tax_rate' => $taxRate,
                'tax_amount' => $taxAmount,
                'shipping' => $shipping,
                'grand_total' => $grandTotal,
            ],
        ];
    }

    /**
     * @return mixed
     */
    public function storePurchaseReturn($input)
    {
        try {
            DB::beginTransaction();

            /** @var StockMovementService $stockService */
            $stockService = app(StockMovementService::class);

            $activeTenantId = (string) (getActiveStore()?->tenant_id ?? Auth::user()?->tenant_id ?? '');
            $warehouseQuery = Warehouse::withoutGlobalScopes()
                ->whereKey((int) ($input['warehouse_id'] ?? 0));
            if ($activeTenantId !== '') {
                $warehouseQuery->where('tenant_id', $activeTenantId);
            }
            $warehouse = $warehouseQuery->first();
            if (! $warehouse) {
                throw new UnprocessableEntityHttpException('Selected warehouse is invalid for this store.');
            }
            if ($warehouse->status !== null && ! (bool) $warehouse->status) {
                throw new UnprocessableEntityHttpException('The selected warehouse is archived/inactive.');
            }
            $tenantId = $activeTenantId !== '' ? $activeTenantId : (string) ($warehouse->tenant_id ?? '');
            if ($tenantId === '') {
                throw new UnprocessableEntityHttpException('Active store tenant context is required to create a purchase return.');
            }

            $supplier = Supplier::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->whereKey((int) ($input['supplier_id'] ?? 0))
                ->first();
            if (! $supplier) {
                throw new UnprocessableEntityHttpException('Selected supplier is invalid for this store.');
            }
            if ($supplier->is_active !== null && ! (bool) $supplier->is_active) {
                throw new UnprocessableEntityHttpException('Cannot create purchase return for an archived supplier.');
            }

            $input['notes'] = $input['notes'] ?? ($input['note'] ?? null);
            $status = (int) ($input['status'] ?? PurchaseReturn::COMPLETED);
            if (! in_array($status, [PurchaseReturn::COMPLETED, PurchaseReturn::PENDING], true)) {
                throw new UnprocessableEntityHttpException('Invalid purchase return status.');
            }
            $input['status'] = $status;

            $prepared = $this->prepareAndValidatePurchaseReturn($input, null, $stockService, $tenantId);
            $linkedPurchase = $prepared['linked_purchase'];
            $grandTotal = (float) $prepared['order']['grand_total'];

            $purchaseReturnInputArray = Arr::only($input, [
                'supplier_id',
                'warehouse_id',
                'date',
                'tax_rate',
                'discount',
                'shipping',
                'received_amount',
                'paid_amount',
                'payment_type',
                'notes',
                'status',
                'payment_status',
            ]);
            $purchaseReturnInputArray['tax_rate'] = $prepared['order']['tax_rate'];
            $purchaseReturnInputArray['tax_amount'] = $prepared['order']['tax_amount'];
            $purchaseReturnInputArray['discount'] = $prepared['order']['discount'];
            $purchaseReturnInputArray['shipping'] = $prepared['order']['shipping'];
            $purchaseReturnInputArray['grand_total'] = $grandTotal;

            $hasSubmittedPaymentType = array_key_exists('payment_type', $input)
                && $input['payment_type'] !== null
                && $input['payment_type'] !== '';
            if ($hasSubmittedPaymentType) {
                $purchaseReturnInputArray['payment_type'] = $this->resolveTenantScopedPaymentMethodId($input['payment_type'], $tenantId);
            } else {
                $purchaseReturnInputArray['payment_type'] = null;
            }

            $hasSubmittedPaid = array_key_exists('paid_amount', $input)
                && $input['paid_amount'] !== null
                && $input['paid_amount'] !== '';
            $submittedPaid = $hasSubmittedPaid
                ? $this->validateSubmittedReturnAmount($input['paid_amount'], $grandTotal, 'Paid amount')
                : null;

            $hasSubmittedReceived = array_key_exists('received_amount', $input)
                && $input['received_amount'] !== null
                && $input['received_amount'] !== '';
            $submittedReceived = $hasSubmittedReceived
                ? $this->validateSubmittedReturnAmount($input['received_amount'], $grandTotal, 'Received amount')
                : null;

            $paymentStatus = (int) ($input['payment_status'] ?? PurchaseReturn::UNPAID);
            if ($paymentStatus === PurchaseReturn::PAID) {
                $purchaseReturnInputArray['received_amount'] = $grandTotal;
                $purchaseReturnInputArray['paid_amount'] = $grandTotal;
            } else {
                if (($submittedPaid !== null && $submittedPaid > 0.0001) || ($submittedReceived !== null && $submittedReceived > 0.0001)) {
                    throw new UnprocessableEntityHttpException('Unpaid purchase return cannot have a non-zero payment amount.');
                }
                $purchaseReturnInputArray['received_amount'] = 0.0;
                $purchaseReturnInputArray['paid_amount'] = 0.0;
            }

            if ($linkedPurchase) {
                $purchaseReturnInputArray['purchase_id'] = $linkedPurchase->id;
            }

            $purchaseReturn = PurchaseReturn::create($purchaseReturnInputArray);
            if ($linkedPurchase) {
                $linkedPurchase->update(['is_return' => 1]);
            }

            $createdReturnItems = [];
            foreach ($prepared['items'] as $preparedItem) {
                $itemRow = Arr::only($preparedItem, [
                    'product_id',
                    'product_cost',
                    'net_unit_cost',
                    'tax_type',
                    'tax_value',
                    'tax_amount',
                    'discount_type',
                    'discount_value',
                    'discount_amount',
                    'purchase_unit',
                    'quantity',
                    'sub_total',
                ]);
                $createdItem = $purchaseReturn->purchaseReturnItems()->create($itemRow);
                $preparedItem['created_item_id'] = (int) $createdItem->id;
                $createdReturnItems[] = $preparedItem;
            }

            $purchaseReturn->update([
                'reference_code' => getSettingValue('purchase_return_code') . '_111' . $purchaseReturn->id,
            ]);

            // D1: Only COMPLETED purchase returns decrease stock; PENDING returns reserve quota only
            if ($status === PurchaseReturn::COMPLETED) {
                $stockService->lockStockRows($prepared['pairs']);
                $costingService = app(\App\Services\InventoryCostingService::class);

                foreach ($createdReturnItems as $preparedItem) {
                    $fallbackUnitCost = isset($preparedItem['product_cost']) ? (float) $preparedItem['product_cost'] : null;
                    $qty = (float) $preparedItem['quantity'];
                    $this->deductPurchaseReturnItemStockAndFifo(
                        $stockService,
                        $costingService,
                        $purchaseReturn,
                        (int) $preparedItem['product_id'],
                        (int) $preparedItem['created_item_id'],
                        $qty,
                        $fallbackUnitCost,
                        'purchase_return'
                    );
                }
            }

            if ($status === PurchaseReturn::COMPLETED) {
                app(\App\Services\SupplierLedger\PurchasePaymentService::class)
                    ->applyPurchaseReturnSettlement($purchaseReturn);
                $purchaseReturn->refresh();
            }

            DB::commit();

            return $purchaseReturn->load('purchaseReturnItems');
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException|\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            DB::rollBack();
            throw $e;
        } catch (Exception $e) {
            DB::rollBack();
            throw new UnprocessableEntityHttpException($e->getMessage());
        }
    }

    /**
     * @return mixed
     */
    public function storePurchaseReturnItems($purchaseReturn, $input)
    {
        foreach ($input['purchase_return_items'] as $purchaseReturnItem) {
            $items = $this->calculationPurchaseReturnItems($purchaseReturnItem);
            $purchaseReturnItem = new PurchaseReturnItem($items);
            $purchaseReturn->purchaseReturnItems()->save($purchaseReturnItem);
        }

        $subTotalAmount = (float) $purchaseReturn->purchaseReturnItems()->sum('sub_total');
        $discount = (float) ($input['discount'] ?? 0);
        $taxRate = (float) ($input['tax_rate'] ?? 0);
        $shipping = (float) ($input['shipping'] ?? 0);

        if ($discount >= 0 && $discount <= $subTotalAmount) {
            $input['grand_total'] = $subTotalAmount - $discount;
        } else {
            throw new UnprocessableEntityHttpException('Discount amount should not be greater than total.');
        }
        if ($taxRate <= 100 && $taxRate >= 0) {
            $input['tax_amount'] = $input['grand_total'] * $taxRate / 100;
        } else {
            throw new UnprocessableEntityHttpException('Please enter tax value between 0 to 100.');
        }
        $input['grand_total'] = $input['grand_total'] + $input['tax_amount'];
        if ($shipping <= $input['grand_total'] && $shipping >= 0) {
            $input['grand_total'] += $shipping;
        } else {
            throw new UnprocessableEntityHttpException(__('messages.error.shipping_amount_not_be_greater'));
        }

        $input['discount'] = $discount;
        $input['tax_rate'] = $taxRate;
        $input['shipping'] = $shipping;

        if ((int) ($input['payment_status'] ?? PurchaseReturn::UNPAID) === PurchaseReturn::PAID) {
            $input['received_amount'] = $input['grand_total'];
            $input['paid_amount'] = $input['grand_total'];
        }

        $input['reference_code'] = getSettingValue('purchase_return_code').'_111'.$purchaseReturn->id;
        $purchaseReturn->update(Arr::only($input, [
            'tax_rate',
            'tax_amount',
            'discount',
            'shipping',
            'grand_total',
            'received_amount',
            'paid_amount',
            'payment_type',
            'payment_status',
            'reference_code',
        ]));

        return $purchaseReturn;
    }

    /**
     * @return mixed
     */
    public function calculationPurchaseReturnItems($purchaseReturnItem)
    {
        $validator = Validator::make($purchaseReturnItem, PurchaseReturnItem::$rules);
        if ($validator->fails()) {
            throw new UnprocessableEntityHttpException($validator->errors()->first());
        }

        //discount calculation
        $perItemDiscountAmount = 0;
        $purchaseReturnItem['net_unit_cost'] = $purchaseReturnItem['product_cost'];
        $discountType = (int) ($purchaseReturnItem['discount_type'] ?? PurchaseReturn::FIXED);
        $discountValue = (float) ($purchaseReturnItem['discount_value'] ?? 0);
        $taxType = (int) ($purchaseReturnItem['tax_type'] ?? PurchaseReturn::EXCLUSIVE);
        $taxValue = (float) ($purchaseReturnItem['tax_value'] ?? 0);

        if ($discountType == PurchaseReturn::PERCENTAGE) {
            if ($discountValue <= 100 && $discountValue >= 0) {
                $purchaseReturnItem['discount_amount'] = ($discountValue * $purchaseReturnItem['product_cost'] / 100) * $purchaseReturnItem['quantity'];
                if ($purchaseReturnItem['quantity'] == 0) {
                    $perItemDiscountAmount = 0;
                } else {
                    $perItemDiscountAmount = $purchaseReturnItem['discount_amount'] / $purchaseReturnItem['quantity'];
                }
                $purchaseReturnItem['net_unit_cost'] -= $perItemDiscountAmount;
            } else {
                throw new UnprocessableEntityHttpException('Please enter discount value between 0 to 100.');
            }
        } elseif ($discountType == PurchaseReturn::FIXED) {
            if ($discountValue <= $purchaseReturnItem['product_cost'] && $discountValue >= 0) {
                $purchaseReturnItem['discount_amount'] = $discountValue * $purchaseReturnItem['quantity'];
                if ($purchaseReturnItem['quantity'] == 0) {
                    $perItemDiscountAmount = 0;
                } else {
                    $perItemDiscountAmount = $purchaseReturnItem['discount_amount'] / $purchaseReturnItem['quantity'];
                }
                $purchaseReturnItem['net_unit_cost'] -= $perItemDiscountAmount;
            } else {
                throw new UnprocessableEntityHttpException("Please enter  discount's value between product's price.");
            }
        }
        //tax calculation
        $perItemTaxAmount = 0;
        if ($taxValue <= 100 && $taxValue >= 0) {
            if ($taxType == PurchaseReturn::EXCLUSIVE) {
                $purchaseReturnItem['tax_amount'] = (($purchaseReturnItem['net_unit_cost'] * $taxValue) / 100) * $purchaseReturnItem['quantity'];
                if ($purchaseReturnItem['quantity'] == 0) {
                    $perItemTaxAmount = 0;
                } else {
                    $perItemTaxAmount = $purchaseReturnItem['tax_amount'] / $purchaseReturnItem['quantity'];
                }
            } elseif ($taxType == PurchaseReturn::INCLUSIVE) {
                $purchaseReturnItem['tax_amount'] = ($purchaseReturnItem['net_unit_cost'] * $taxValue) / (100 + $taxValue) * $purchaseReturnItem['quantity'];
                if ($purchaseReturnItem['quantity'] == 0) {
                    $perItemTaxAmount = 0;
                } else {
                    $perItemTaxAmount = $purchaseReturnItem['tax_amount'] / $purchaseReturnItem['quantity'];
                }
                $purchaseReturnItem['net_unit_cost'] -= $perItemTaxAmount;
            }
        } else {
            throw new UnprocessableEntityHttpException('Please enter tax value between 0 to 100 ');
        }
        $purchaseReturnItem['discount_type'] = $discountType;
        $purchaseReturnItem['discount_value'] = $discountValue;
        $purchaseReturnItem['tax_type'] = $taxType;
        $purchaseReturnItem['tax_value'] = $taxValue;
        $purchaseReturnItem['sub_total'] = ($purchaseReturnItem['net_unit_cost'] + $perItemTaxAmount) * $purchaseReturnItem['quantity'];

        return $purchaseReturnItem;
    }

    /**
     * @return mixed
     */
    public function updatePurchaseReturn($input, $id)
    {
        try {
            DB::beginTransaction();

            // S1 pre-read without lock so purchases are locked in ascending ID order FIRST
            $meta = PurchaseReturn::whereKey($id)->first(['id', 'purchase_id', 'supplier_id', 'warehouse_id']);
            if ($meta) {
                if ($meta->supplier_id) {
                    \App\Models\Supplier::withoutGlobalScopes()->whereKey($meta->supplier_id)->lockForUpdate()->first();
                }
                $preLockIds = Purchase::where('supplier_id', $meta->supplier_id)
                    ->where('warehouse_id', $meta->warehouse_id)
                    ->where('status', Purchase::RECEIVED)
                    ->pluck('id')
                    ->all();
                if ($meta->purchase_id) {
                    $preLockIds[] = (int) $meta->purchase_id;
                }
                $preLockIds = array_values(array_unique(array_map('intval', $preLockIds)));
                sort($preLockIds);
                if (! empty($preLockIds)) {
                    Purchase::whereIn('id', $preLockIds)->orderBy('id')->lockForUpdate()->get();
                }
            }

            $purchaseReturn = PurchaseReturn::with('purchaseReturnItems')->whereKey($id)->lockForUpdate()->firstOrFail();

            $actor = Auth::user();
            $activeTenantId = (string) (getActiveStore()?->tenant_id ?? $actor?->tenant_id ?? '');
            $returnTenantId = (string) ($purchaseReturn->tenant_id ?? '');
            if ($returnTenantId === '' || ($activeTenantId !== '' && $returnTenantId !== $activeTenantId)) {
                throw new ModelNotFoundException();
            }

            if (in_array((string) ($purchaseReturn->lifecycle_state ?? 'posted'), ['voided', 'reversed'], true)) {
                throw new UnprocessableEntityHttpException('Cannot edit a voided or reversed purchase return.');
            }

            if (! is_null($input['purchase_id'] ?? null) && (int) $input['purchase_id'] !== (int) $purchaseReturn->purchase_id) {
                throw new UnprocessableEntityHttpException('Cannot reassign purchase_id on an existing purchase return.');
            }
            if (isset($input['supplier_id']) && (int) $input['supplier_id'] !== (int) $purchaseReturn->supplier_id) {
                throw new UnprocessableEntityHttpException('Purchase return supplier must match the original purchase.');
            }
            if (isset($input['warehouse_id']) && (int) $input['warehouse_id'] !== (int) $purchaseReturn->warehouse_id) {
                throw new UnprocessableEntityHttpException('Purchase return warehouse must match the original purchase.');
            }

            $warehouse = Warehouse::withoutGlobalScopes()
                ->where('tenant_id', $returnTenantId)
                ->whereKey((int) $purchaseReturn->warehouse_id)
                ->first();
            if (! $warehouse) {
                throw new UnprocessableEntityHttpException('Selected warehouse is invalid for this store.');
            }
            $supplier = Supplier::withoutGlobalScopes()
                ->where('tenant_id', $returnTenantId)
                ->whereKey((int) $purchaseReturn->supplier_id)
                ->first();
            if (! $supplier) {
                throw new UnprocessableEntityHttpException('Selected supplier is invalid for this store.');
            }

            if ($purchaseReturn->purchase_id) {
                $input['purchase_id'] = $purchaseReturn->purchase_id;
            } else {
                unset($input['purchase_id']);
            }
            $input['warehouse_id'] = $purchaseReturn->warehouse_id;
            $input['supplier_id'] = $purchaseReturn->supplier_id;
            $input['notes'] = $input['notes'] ?? ($input['note'] ?? $purchaseReturn->notes);

            $wasCompleted = ((int) $purchaseReturn->status === PurchaseReturn::COMPLETED);
            $newStatus = isset($input['status']) ? (int) $input['status'] : (int) $purchaseReturn->status;
            if (! in_array($newStatus, [PurchaseReturn::COMPLETED, PurchaseReturn::PENDING], true)) {
                throw new UnprocessableEntityHttpException('Invalid purchase return status.');
            }
            $input['status'] = $newStatus;
            $willBeCompleted = ($newStatus === PurchaseReturn::COMPLETED);

            /** @var StockMovementService $stockService */
            $stockService = app(StockMovementService::class);
            $prepared = $this->prepareAndValidatePurchaseReturn($input, $purchaseReturn, $stockService, $returnTenantId);

            // Deterministically lock ALL affected stock rows BEFORE any mutation
            $allPairs = $prepared['pairs'];
            foreach ($purchaseReturn->purchaseReturnItems as $existingItem) {
                $allPairs[] = ['warehouse_id' => (int) $purchaseReturn->warehouse_id, 'product_id' => (int) $existingItem->product_id];
            }
            $stockService->lockStockRows($allPairs);

            $costingService = app(\App\Services\InventoryCostingService::class);
            $ledgerPaymentService = app(\App\Services\SupplierLedger\PurchasePaymentService::class);

            $prevPaymentStatus = (int) $purchaseReturn->payment_status;
            $nextPaymentStatus = (int) ($input['payment_status'] ?? $purchaseReturn->payment_status);
            $totalChanged = abs((float) $purchaseReturn->grand_total - (float) $prepared['order']['grand_total']) > \App\Services\SupplierLedger\SupplierLedgerService::EPSILON;
            $settlementRelevantMutation = ($wasCompleted && (! $willBeCompleted || $totalChanged || $prevPaymentStatus !== $nextPaymentStatus));

            if ($settlementRelevantMutation) {
                $ledgerPaymentService->guardAndReverseReturnSettlementForMutation($purchaseReturn, false);
            }

            // If transitioning COMPLETED -> PENDING, reverse all previously deducted items & FIFO layers first
            if ($wasCompleted && ! $willBeCompleted) {
                foreach ($purchaseReturn->purchaseReturnItems as $existingItem) {
                    $fallbackUnitCost = isset($existingItem->product_cost) ? (float) $existingItem->product_cost : null;
                    $this->reversePurchaseReturnItemStockAndFifo(
                        $stockService,
                        $costingService,
                        $purchaseReturn,
                        (int) $existingItem->product_id,
                        (int) $existingItem->id,
                        (float) $existingItem->quantity,
                        $fallbackUnitCost,
                        'purchase_return_status_reversal',
                        'Purchase return reverted from COMPLETED (' . ($purchaseReturn->reference_code ?? ('#' . $purchaseReturn->id)) . ')'
                    );
                }
                $costingService->clearBatchSnapshots('purchase_return_out_batch', (int) $purchaseReturn->id);
            }

            $mutateStockDuringItemEdits = ($wasCompleted && $willBeCompleted);

            $purchaseReturnItemIds = $purchaseReturn->purchaseReturnItems->pluck('id')->toArray();
            $purchaseReturnItemOldIds = [];
            foreach ($prepared['items'] as $key => $preparedItem) {
                $editItemId = $preparedItem['purchase_return_item_id'] ?? null;
                $purchaseReturnItemOldIds[$key] = $editItemId;

                $purchaseReturnItemArr = Arr::only($preparedItem, [
                    'purchase_return_item_id',
                    'product_id',
                    'product_cost',
                    'net_unit_cost',
                    'tax_type',
                    'tax_value',
                    'tax_amount',
                    'discount_type',
                    'discount_value',
                    'discount_amount',
                    'purchase_unit',
                    'quantity',
                    'sub_total',
                ]);

                if (! is_null($editItemId)) {
                    $this->updateItem($purchaseReturnItemArr, (int) $purchaseReturn->warehouse_id, $purchaseReturn, $mutateStockDuringItemEdits);
                } else {
                    unset($purchaseReturnItemArr['purchase_return_item_id']);
                    $createdItem = $purchaseReturn->purchaseReturnItems()->create($purchaseReturnItemArr);
                    if ($mutateStockDuringItemEdits) {
                        $fallbackUnitCost = isset($purchaseReturnItemArr['product_cost']) ? (float) $purchaseReturnItemArr['product_cost'] : null;
                        $qty = (float) $purchaseReturnItemArr['quantity'];
                        $this->deductPurchaseReturnItemStockAndFifo(
                            $stockService,
                            $costingService,
                            $purchaseReturn,
                            (int) $purchaseReturnItemArr['product_id'],
                            (int) $createdItem->id,
                            $qty,
                            $fallbackUnitCost,
                            'purchase_return_update_add'
                        );
                    }
                }
            }

            $removeItemIds = array_diff($purchaseReturnItemIds, array_filter($purchaseReturnItemOldIds, static fn ($v) => ! is_null($v)));
            if (! empty(array_values($removeItemIds))) {
                if ($mutateStockDuringItemEdits) {
                    foreach ($removeItemIds as $removeItemId) {
                        $oldProduct = $purchaseReturn->purchaseReturnItems()->whereKey($removeItemId)->first();
                        if (! $oldProduct) {
                            continue;
                        }
                        $fallbackUnitCost = isset($oldProduct->product_cost) ? (float) $oldProduct->product_cost : null;
                        $this->reversePurchaseReturnItemStockAndFifo(
                            $stockService,
                            $costingService,
                            $purchaseReturn,
                            (int) $oldProduct->product_id,
                            (int) $oldProduct->id,
                            (float) $oldProduct->quantity,
                            $fallbackUnitCost,
                            'purchase_return_update_reversal',
                            'Purchase return item removed (' . ($purchaseReturn->reference_code ?? ('#' . $purchaseReturn->id)) . ')'
                        );
                        $costingService->clearBatchSnapshots('purchase_return_out_batch', (int) $purchaseReturn->id, (int) $oldProduct->id);
                    }
                }
                $purchaseReturn->purchaseReturnItems()->whereIn('id', array_values($removeItemIds))->delete();
            }

            $purchaseReturn = $this->applyServerComputedPurchaseReturnUpdate($purchaseReturn, $input, $prepared['order']);

            // If transitioning PENDING -> COMPLETED, deduct stock & FIFO layers ONCE for all current items
            if (! $wasCompleted && $willBeCompleted) {
                $purchaseReturn->load('purchaseReturnItems');
                foreach ($purchaseReturn->purchaseReturnItems as $currentItem) {
                    $fallbackUnitCost = isset($currentItem->product_cost) ? (float) $currentItem->product_cost : null;
                    $qty = (float) $currentItem->quantity;
                    $this->deductPurchaseReturnItemStockAndFifo(
                        $stockService,
                        $costingService,
                        $purchaseReturn,
                        (int) $currentItem->product_id,
                        (int) $currentItem->id,
                        $qty,
                        $fallbackUnitCost,
                        'purchase_return',
                        'Purchase return completed (' . ($purchaseReturn->reference_code ?? ('#' . $purchaseReturn->id)) . ')'
                    );
                }
            }

            \App\Services\ProfitCalculationService::invalidateCacheForTenant($purchaseReturn->tenant_id ? (string) $purchaseReturn->tenant_id : null);

            if ((! $wasCompleted && $willBeCompleted) || ($willBeCompleted && $settlementRelevantMutation)) {
                $ledgerPaymentService->applyPurchaseReturnSettlement($purchaseReturn);
                $purchaseReturn = $purchaseReturn->fresh();
            }

            DB::commit();

            return $purchaseReturn->load('purchaseReturnItems');
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException|\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            DB::rollBack();
            throw $e;
        } catch (Exception $e) {
            DB::rollBack();
            throw new UnprocessableEntityHttpException($e->getMessage());
        }
    }

    public function updateItem($purchaseReturnItem, $warehouseId, ?PurchaseReturn $purchaseReturn = null, bool $mutateStock = true): bool
    {
        try {
            $oldItem = $purchaseReturn
                ? $purchaseReturn->purchaseReturnItems()->whereKey($purchaseReturnItem['purchase_return_item_id'])->first()
                : PurchaseReturnItem::whereKey($purchaseReturnItem['purchase_return_item_id'])->whereHas('purchaseReturn')->first();
            if (! $oldItem) {
                throw new NotFoundHttpException('Purchase return item not found.');
            }

            if ($mutateStock) {
                /** @var StockMovementService $stockService */
                $stockService = app(StockMovementService::class);
                $newQty = $stockService->assertPositiveQuantity($purchaseReturnItem['quantity'] ?? null, 'Return quantity must be greater than zero.');
                $oldQty = (float) $oldItem->quantity;
                if (abs($oldQty - $newQty) > 1e-9) {
                    $delta = $oldQty - $newQty; // positive restores stock; negative deducts more returned stock
                    $fallbackUnitCost = isset($purchaseReturnItem['product_cost'])
                        ? (float) $purchaseReturnItem['product_cost']
                        : ($oldItem->product_cost !== null ? (float) $oldItem->product_cost : null);
                    $purchaseReturnId = (int) ($purchaseReturn?->id ?? $oldItem->purchase_return_id);

                    /** @var \App\Services\InventoryCostingService $costingService */
                    $costingService = app(\App\Services\InventoryCostingService::class);
                    if ($delta > 0) {
                        $restored = $costingService->restoreConsumedBatchSnapshotsDetailed(
                            'purchase_return_out_batch',
                            'purchase_return_update_reversal',
                            (int) $warehouseId,
                            (int) $purchaseReturnItem['product_id'],
                            $purchaseReturnId,
                            (int) $oldItem->id,
                            $delta,
                            $fallbackUnitCost,
                            $purchaseReturn?->tenant_id
                        );
                        $movementUnitCost = $restored['unit_cost'] !== null ? (float) $restored['unit_cost'] : $fallbackUnitCost;
                    } else {
                        $extraQty = abs($delta);
                        $linkedPurchaseId = $purchaseReturn?->purchase_id ? (int) $purchaseReturn->purchase_id : null;
                        $allocations = $costingService->consumeForPurchaseReturn(
                            (int) $warehouseId,
                            (int) $purchaseReturnItem['product_id'],
                            $extraQty,
                            $linkedPurchaseId,
                            $fallbackUnitCost
                        );
                        $movementUnitCost = $costingService->weightedCostFromAllocations($allocations, $fallbackUnitCost);
                        $costingService->recordConsumedBatchSnapshots(
                            'purchase_return_out_batch',
                            (int) $warehouseId,
                            (int) $purchaseReturnItem['product_id'],
                            $purchaseReturnId,
                            (int) $oldItem->id,
                            $allocations,
                            $movementUnitCost,
                            $extraQty,
                            $purchaseReturn?->date ?? now(),
                            $purchaseReturn?->tenant_id
                        );
                    }

                    $stockService->applyDelta(
                        (int) $warehouseId,
                        (int) $purchaseReturnItem['product_id'],
                        $delta,
                        $delta > 0 ? 'purchase_return_update_reversal' : 'purchase_return_update_sub',
                        PurchaseReturn::class,
                        $purchaseReturnId,
                        $movementUnitCost,
                        null,
                        'Quantity must be less than Available quantity.'
                    );
                }
            }

            unset($purchaseReturnItem['purchase_return_item_id'], $purchaseReturnItem['purchase_return_id']);
            $oldItem->update($purchaseReturnItem);

            return true;
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException|\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            throw $e;
        } catch (Exception $e) {
            throw new UnprocessableEntityHttpException($e->getMessage());
        }
    }

    /**
     * Persist server-computed Purchase Return header fields while preserving valid partial
     * received_amount when payment_status != PAID (C2-B3-06).
     */
    private function applyServerComputedPurchaseReturnUpdate(PurchaseReturn $purchaseReturn, array $input, array $orderTotals): PurchaseReturn
    {
        $actor = Auth::user();
        $activeTenantId = (string) (getActiveStore()?->tenant_id ?? $actor?->tenant_id ?? '');
        $returnTenantId = (string) ($purchaseReturn->tenant_id ?? '');
        if ($returnTenantId === '' || ($activeTenantId !== '' && $returnTenantId !== $activeTenantId)) {
            throw new ModelNotFoundException();
        }
        $tenantId = $returnTenantId;

        $purchaseReturnInputArray = Arr::only($input, [
            'date',
            'notes',
            'status',
            'payment_status',
        ]);
        $purchaseReturnInputArray['tax_rate'] = $orderTotals['tax_rate'];
        $purchaseReturnInputArray['tax_amount'] = $orderTotals['tax_amount'];
        $purchaseReturnInputArray['discount'] = $orderTotals['discount'];
        $purchaseReturnInputArray['shipping'] = $orderTotals['shipping'];
        $purchaseReturnInputArray['grand_total'] = $orderTotals['grand_total'];

        $hasSubmittedPaymentType = array_key_exists('payment_type', $input)
            && $input['payment_type'] !== null
            && $input['payment_type'] !== '';
        if ($hasSubmittedPaymentType) {
            $purchaseReturnInputArray['payment_type'] = $this->resolveTenantScopedPaymentMethodId($input['payment_type'], $tenantId);
        }

        $grandTotal = (float) $orderTotals['grand_total'];
        $hasSubmittedPaid = array_key_exists('paid_amount', $input)
            && $input['paid_amount'] !== null
            && $input['paid_amount'] !== '';
        $submittedPaid = $hasSubmittedPaid
            ? $this->validateSubmittedReturnAmount($input['paid_amount'], $grandTotal, 'Paid amount')
            : null;

        $hasSubmittedReceived = array_key_exists('received_amount', $input)
            && $input['received_amount'] !== null
            && $input['received_amount'] !== '';
        $submittedReceived = $hasSubmittedReceived
            ? $this->validateSubmittedReturnAmount($input['received_amount'], $grandTotal, 'Received amount')
            : null;

        $effectivePaymentStatus = (int) ($input['payment_status'] ?? $purchaseReturn->payment_status);
        if ($effectivePaymentStatus === PurchaseReturn::PAID) {
            $purchaseReturnInputArray['received_amount'] = $grandTotal;
            $purchaseReturnInputArray['paid_amount'] = $grandTotal;
        } else {
            if (($submittedPaid !== null && $submittedPaid > 0.0001) || ($submittedReceived !== null && $submittedReceived > 0.0001)) {
                throw new UnprocessableEntityHttpException('Unpaid purchase return cannot have a non-zero payment amount.');
            }
            if ($hasSubmittedReceived) {
                $purchaseReturnInputArray['received_amount'] = $submittedReceived;
            } else {
                $purchaseReturnInputArray['received_amount'] = $purchaseReturn->received_amount;
            }
            if ($hasSubmittedPaid) {
                $purchaseReturnInputArray['paid_amount'] = $submittedPaid;
            }
        }

        $purchaseReturn->update($purchaseReturnInputArray);

        return $purchaseReturn;
    }

    /**
     * @return mixed
     */
    public function updatePurchaseReturnCalculation($input, $id)
    {
        try {
            DB::beginTransaction();

            // S1 lock order: Supplier -> eligible Purchases -> PurchaseReturn
            $meta = PurchaseReturn::withoutGlobalScope('tenant')
                ->whereKey($id)
                ->first(['id', 'tenant_id', 'purchase_id', 'supplier_id', 'warehouse_id']);
            if ($meta) {
                if ($meta->supplier_id) {
                    Supplier::withoutGlobalScopes()->whereKey($meta->supplier_id)->lockForUpdate()->first();
                }
                $preLockIds = Purchase::withoutGlobalScope('tenant')
                    ->where('supplier_id', $meta->supplier_id)
                    ->where('warehouse_id', $meta->warehouse_id)
                    ->where('status', Purchase::RECEIVED)
                    ->pluck('id')
                    ->all();
                if ($meta->purchase_id) {
                    $preLockIds[] = (int) $meta->purchase_id;
                }
                $preLockIds = array_values(array_unique(array_map('intval', $preLockIds)));
                sort($preLockIds);
                if (! empty($preLockIds)) {
                    Purchase::withoutGlobalScope('tenant')->whereIn('id', $preLockIds)->orderBy('id')->lockForUpdate()->get();
                }
            }

            $purchaseReturn = PurchaseReturn::withoutGlobalScope('tenant')->whereKey($id)->lockForUpdate()->firstOrFail();

            $actor = Auth::user();
            $activeTenantId = (string) (getActiveStore()?->tenant_id ?? $actor?->tenant_id ?? '');
            $returnTenantId = (string) ($purchaseReturn->tenant_id ?? '');
            if ($returnTenantId === '' || ($activeTenantId !== '' && $returnTenantId !== $activeTenantId)) {
                throw new ModelNotFoundException();
            }

            if (in_array((string) ($purchaseReturn->lifecycle_state ?? 'posted'), ['voided', 'reversed'], true)) {
                throw new UnprocessableEntityHttpException('Cannot edit a voided or reversed purchase return.');
            }

            $subTotalAmount = (float) $purchaseReturn->purchaseReturnItems()->sum('sub_total');
            $discount = (float) ($input['discount'] ?? 0);
            $taxRate = (float) ($input['tax_rate'] ?? 0);
            $shipping = (float) ($input['shipping'] ?? 0);

            if ($discount > $subTotalAmount || $discount < 0) {
                throw new UnprocessableEntityHttpException('Discount amount should not be greater than total.');
            }
            $grandTotal = $subTotalAmount - $discount;
            if ($taxRate > 100 || $taxRate < 0) {
                throw new UnprocessableEntityHttpException('Please enter tax value between 0 to 100.');
            }
            $taxAmount = $grandTotal * $taxRate / 100;
            $grandTotal += $taxAmount;

            if ($shipping > $grandTotal || $shipping < 0) {
                throw new UnprocessableEntityHttpException(__('messages.error.shipping_amount_not_be_greater'));
            }
            $grandTotal += $shipping;

            $updated = $this->applyServerComputedPurchaseReturnUpdate($purchaseReturn, $input, [
                'discount' => $discount,
                'tax_rate' => $taxRate,
                'tax_amount' => $taxAmount,
                'shipping' => $shipping,
                'grand_total' => $grandTotal,
            ]);

            DB::commit();

            return $updated;
        } catch (ModelNotFoundException|HttpExceptionInterface $e) {
            DB::rollBack();
            throw $e;
        } catch (Exception $e) {
            DB::rollBack();
            throw new UnprocessableEntityHttpException($e->getMessage());
        }
    }

    /**
     * Consume FIFO layers first so stock_movements audit cost records the exact FIFO cost consumed.
     */
    private function deductPurchaseReturnItemStockAndFifo(
        StockMovementService $stockService,
        \App\Services\InventoryCostingService $costingService,
        PurchaseReturn $purchaseReturn,
        int $productId,
        int $returnItemId,
        float $qty,
        ?float $fallbackUnitCost,
        string $movementType,
        ?string $note = null
    ): void {
        $allocations = $costingService->consumeForPurchaseReturn(
            (int) $purchaseReturn->warehouse_id,
            $productId,
            $qty,
            $purchaseReturn->purchase_id ? (int) $purchaseReturn->purchase_id : null,
            $fallbackUnitCost
        );
        $movementUnitCost = $costingService->weightedCostFromAllocations($allocations, $fallbackUnitCost);

        $costingService->recordConsumedBatchSnapshots(
            'purchase_return_out_batch',
            (int) $purchaseReturn->warehouse_id,
            $productId,
            (int) $purchaseReturn->id,
            $returnItemId,
            $allocations,
            $movementUnitCost,
            $qty,
            $purchaseReturn->date ?? now(),
            $purchaseReturn->tenant_id
        );

        $stockService->decrease(
            (int) $purchaseReturn->warehouse_id,
            $productId,
            $qty,
            $movementType,
            PurchaseReturn::class,
            (int) $purchaseReturn->id,
            $movementUnitCost,
            $note
        );
    }

    /**
     * Restore exact FIFO batch snapshots first so reversal movements reflect restored batch cost.
     */
    private function reversePurchaseReturnItemStockAndFifo(
        StockMovementService $stockService,
        \App\Services\InventoryCostingService $costingService,
        PurchaseReturn $purchaseReturn,
        int $productId,
        int $returnItemId,
        float $qty,
        ?float $fallbackUnitCost,
        string $movementType,
        string $note
    ): void {
        $restored = $costingService->restoreConsumedBatchSnapshotsDetailed(
            'purchase_return_out_batch',
            $movementType,
            (int) $purchaseReturn->warehouse_id,
            $productId,
            (int) $purchaseReturn->id,
            $returnItemId,
            $qty,
            $fallbackUnitCost,
            $purchaseReturn->tenant_id
        );
        $movementUnitCost = $restored['unit_cost'] !== null ? (float) $restored['unit_cost'] : $fallbackUnitCost;

        $stockService->reverse(
            (int) $purchaseReturn->warehouse_id,
            $productId,
            $qty,
            $movementType,
            PurchaseReturn::class,
            (int) $purchaseReturn->id,
            $movementUnitCost,
            $note
        );
    }
}
