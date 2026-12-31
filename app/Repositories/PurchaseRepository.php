<?php

namespace App\Repositories;

use App\Models\ManageStock;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Supplier;
use App\Models\Warehouse;
use Exception;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Class PurchaseRepository
 */
class PurchaseRepository extends BaseRepository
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
        return Purchase::class;
    }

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

    public function storePurchase($input)
    {
        try {
            DB::beginTransaction();
            if (empty($input['purchase_items']) || ! is_array($input['purchase_items'])) {
                throw new UnprocessableEntityHttpException('At least one purchase item is required.');
            }
            foreach ($input['purchase_items'] as $purchase_items) {
                if (($purchase_items['quantity'] ?? 0) <= 0) {
                    throw new UnprocessableEntityHttpException('Please enter a quantity greater than zero.');
                }
            }

            $input['notes'] = $input['notes'] ?? ($input['note'] ?? null);
            $purchaseInputArray = Arr::only($input, [
                'supplier_id',
                'warehouse_id',
                'date',
                'tax_rate',
                'tax_amount',
                'discount',
                'shipping',
                'grand_total',
                'received_amount',
                'paid_amount',
                'partial_amount',
                'payment_type',
                'payment_status',
                'notes',
                'status',
            ]);

            $activeTenantId = (string) (getActiveStore()?->tenant_id ?? Auth::user()?->tenant_id ?? '');
            $whQuery = Warehouse::withoutGlobalScopes()
                ->whereKey((int) ($purchaseInputArray['warehouse_id'] ?? 0));
            if ($activeTenantId !== '') {
                $whQuery->where('tenant_id', $activeTenantId);
            }
            $warehouseCheck = $whQuery->first();
            if (! $warehouseCheck) {
                throw new UnprocessableEntityHttpException('Selected warehouse is invalid for this store.');
            }
            if ($warehouseCheck->status !== null && ! (bool) $warehouseCheck->status) {
                throw new UnprocessableEntityHttpException('The selected warehouse is archived/inactive.');
            }

            $tenantId = $activeTenantId !== '' ? $activeTenantId : (string) ($warehouseCheck->tenant_id ?? '');
            if ($tenantId === '') {
                throw new UnprocessableEntityHttpException('Active store tenant context is required to create a purchase.');
            }

            $supplierCheck = Supplier::withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->whereKey((int) ($purchaseInputArray['supplier_id'] ?? 0))
                ->first();
            if (! $supplierCheck) {
                throw new UnprocessableEntityHttpException('Selected supplier is invalid for this store.');
            }
            if ($supplierCheck->is_active !== null && ! (bool) $supplierCheck->is_active) {
                throw new UnprocessableEntityHttpException('Cannot create purchase for an archived supplier.');
            }

            $hasSubmittedPaymentType = array_key_exists('payment_type', $input)
                && $input['payment_type'] !== null
                && $input['payment_type'] !== '';
            if ($hasSubmittedPaymentType) {
                $resolvedMethodId = $this->resolveTenantScopedPaymentMethodId($input['payment_type'], $tenantId);
                $purchaseInputArray['payment_type'] = $resolvedMethodId;
                $input['payment_type'] = $resolvedMethodId;
            } else {
                $purchaseInputArray['payment_type'] = null;
                $input['payment_type'] = null;
            }

            /** @var \App\Services\StockMovementService $stockService */
            $stockService = app(\App\Services\StockMovementService::class);
            foreach ($input['purchase_items'] as $purchaseItem) {
                $stockService->assertPositiveQuantity($purchaseItem['quantity'] ?? null, 'Please enter a quantity greater than zero.');
                $productModel = Product::withoutGlobalScope('tenant')
                    ->where('tenant_id', $tenantId)
                    ->whereKey((int) ($purchaseItem['product_id'] ?? 0))
                    ->first();
                if (! $productModel) {
                    throw new UnprocessableEntityHttpException('Selected product does not belong to the active store.');
                }
                if ($productModel->is_active !== null && ! (bool) $productModel->is_active) {
                    throw new UnprocessableEntityHttpException("Product '{$productModel->name}' is archived and cannot be purchased.");
                }
                $stockService->assertSupportedUnitParity($productModel, $purchaseItem['purchase_unit'] ?? null, 'purchase');
            }

            /** @var Purchase $purchase */
            $purchase = Purchase::create($purchaseInputArray);

            $purchase = $this->storePurchaseItems($purchase, $input);

            // Only increment stock when purchase status is RECEIVED
            if ((int) ($purchase->status ?? Purchase::RECEIVED) === Purchase::RECEIVED) {
                $pairs = [];
                foreach ($input['purchase_items'] as $purchaseItem) {
                    $pairs[] = ['warehouse_id' => (int) $input['warehouse_id'], 'product_id' => (int) $purchaseItem['product_id']];
                }
                $stockService->lockStockRows($pairs);

                /** @var \App\Services\InventoryCostingService $costingService */
                $costingService = app(\App\Services\InventoryCostingService::class);
                $purchase->load('purchaseItems');

                foreach ($purchase->purchaseItems as $savedPurchaseItem) {
                    $unitCost = ($savedPurchaseItem->net_unit_cost !== null && (float) $savedPurchaseItem->net_unit_cost >= 0)
                        ? (float) $savedPurchaseItem->net_unit_cost
                        : (float) ($savedPurchaseItem->product_cost ?? 0);

                    $stockAfter = $stockService->increase(
                        (int) $input['warehouse_id'],
                        (int) $savedPurchaseItem->product_id,
                        (float) $savedPurchaseItem->quantity,
                        'purchase',
                        Purchase::class,
                        (int) $purchase->id,
                        $unitCost
                    );
                    $prePurchaseQty = max(0.0, (float) $stockAfter->quantity - (float) $savedPurchaseItem->quantity);

                    $costingService->recordPurchaseLayer(
                        (int) $input['warehouse_id'],
                        (int) $savedPurchaseItem->product_id,
                        (float) $savedPurchaseItem->quantity,
                        $unitCost,
                        Purchase::class,
                        (int) $purchase->id,
                        (int) $savedPurchaseItem->id,
                        $purchase->date ?? now(),
                        $purchase->tenant_id,
                        $prePurchaseQty
                    );
                }
            }

            \App\Services\ProfitCalculationService::invalidateCacheForTenant($purchase->tenant_id ? (string) $purchase->tenant_id : null);

            if ((float) ($purchase->paid_amount ?? 0) > 0.009) {
                app(\App\Services\SupplierLedger\PurchasePaymentService::class)
                    ->recordPurchasePaymentAtCreation($purchase, $input);
                $purchase->refresh();
                $purchase->load('purchaseItems');
            }

            DB::commit();

            return $purchase;
        } catch (ModelNotFoundException|HttpExceptionInterface $e) {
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
    public function calculationPurchaseItems($purchaseItem)
    {
        $validator = Validator::make($purchaseItem, PurchaseItem::$rules);
        if ($validator->fails()) {
            throw new UnprocessableEntityHttpException($validator->errors()->first());
        }

        //discount calculation
        $perItemDiscountAmount = 0;
        $purchaseItem['net_unit_cost'] = $purchaseItem['product_cost'];
        if ($purchaseItem['discount_type'] == Purchase::PERCENTAGE) {
            if ($purchaseItem['discount_value'] <= 100 && $purchaseItem['discount_value'] >= 0) {
                $purchaseItem['discount_amount'] = ($purchaseItem['discount_value'] * $purchaseItem['product_cost'] / 100) * $purchaseItem['quantity'];
                $perItemDiscountAmount = $purchaseItem['discount_amount'] / $purchaseItem['quantity'];
                $purchaseItem['net_unit_cost'] -= $perItemDiscountAmount;
            } else {
                throw new UnprocessableEntityHttpException('Please enter discount value between 0 to 100.');
            }
        } elseif ($purchaseItem['discount_type'] == Purchase::FIXED) {
            if ($purchaseItem['discount_value'] <= $purchaseItem['product_cost'] && $purchaseItem['discount_value'] >= 0) {
                $purchaseItem['discount_amount'] = $purchaseItem['discount_value'] * $purchaseItem['quantity'];
                $perItemDiscountAmount = $purchaseItem['discount_amount'] / $purchaseItem['quantity'];
                $purchaseItem['net_unit_cost'] -= $perItemDiscountAmount;
            } else {
                throw new UnprocessableEntityHttpException("Please enter  discount's value between product's price.");
            }
        }
        //tax calculation
        $perItemTaxAmount = 0;
        if ($purchaseItem['tax_value'] <= 100 && $purchaseItem['tax_value'] >= 0) {
            if ($purchaseItem['tax_type'] == Purchase::EXCLUSIVE) {
                $purchaseItem['tax_amount'] = (($purchaseItem['net_unit_cost'] * $purchaseItem['tax_value']) / 100) * $purchaseItem['quantity'];
                $perItemTaxAmount = $purchaseItem['tax_amount'] / $purchaseItem['quantity'];
            } elseif ($purchaseItem['tax_type'] == Purchase::INCLUSIVE) {
                $purchaseItem['tax_amount'] = ($purchaseItem['net_unit_cost'] * $purchaseItem['tax_value']) / (100 + $purchaseItem['tax_value']) * $purchaseItem['quantity'];
                $perItemTaxAmount = $purchaseItem['tax_amount'] / $purchaseItem['quantity'];
                $purchaseItem['net_unit_cost'] -= $perItemTaxAmount;
            }
        } else {
            throw new UnprocessableEntityHttpException('Please enter tax value between 0 to 100 ');
        }
        $purchaseItem['sub_total'] = ($purchaseItem['net_unit_cost'] + $perItemTaxAmount) * $purchaseItem['quantity'];

        return $purchaseItem;
    }

    /**
     * @return mixed
     */
    public function storePurchaseItems($purchase, $input)
    {
        foreach ($input['purchase_items'] as $purchaseItem) {
            $items = $this->calculationPurchaseItems($purchaseItem);
            $purchaseItem = new PurchaseItem($items);
            $purchase->purchaseItems()->save($purchaseItem);
        }

        $subTotalAmount = (float) $purchase->purchaseItems()->sum('sub_total');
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
        $input = $this->validateAndNormalizePurchasePayment($input, (float) $input['grand_total']);

        $input['reference_code'] = getSettingValue('purchase_code') . '_111' . $purchase->id;
        $purchase->update(Arr::only($input, [
            'tax_rate',
            'tax_amount',
            'discount',
            'shipping',
            'grand_total',
            'received_amount',
            'paid_amount',
            'partial_amount',
            'payment_type',
            'payment_status',
            'reference_code',
        ]));

        return $purchase;
    }

    /**
     * @return mixed
     */
    public function updatePurchase($input, $id)
    {
        try {
            DB::beginTransaction();

            $purchase = Purchase::with('purchaseItems')->whereKey($id)->lockForUpdate()->firstOrFail();

            $actor = Auth::user();
            $activeTenantId = (string) (getActiveStore()?->tenant_id ?? $actor?->tenant_id ?? '');
            $purchaseTenantId = (string) ($purchase->tenant_id ?? '');
            if ($purchaseTenantId === '' || ($activeTenantId !== '' && $purchaseTenantId !== $activeTenantId)) {
                throw new ModelNotFoundException();
            }

            if (in_array((string) ($purchase->lifecycle_state ?? 'posted'), ['voided', 'reversed'], true)) {
                throw new UnprocessableEntityHttpException('Cannot edit a voided or reversed purchase.');
            }
            if (empty($input['purchase_items']) || ! is_array($input['purchase_items'])) {
                throw new UnprocessableEntityHttpException('At least one purchase item is required.');
            }

            $wasReceived = ((int) $purchase->status === Purchase::RECEIVED);
            $newStatus = isset($input['status']) ? (int) $input['status'] : (int) $purchase->status;
            $willBeReceived = ($newStatus === Purchase::RECEIVED);

            if ($wasReceived && isset($input['warehouse_id']) && (int) $input['warehouse_id'] !== (int) $purchase->warehouse_id) {
                throw new UnprocessableEntityHttpException('Changing warehouse on a received purchase is not supported; reverse and create a new purchase instead.');
            }

            $effectiveWarehouseId = (int) ($input['warehouse_id'] ?? $purchase->warehouse_id);
            $warehouseCheck = Warehouse::withoutGlobalScopes()
                ->where('tenant_id', $purchaseTenantId)
                ->whereKey($effectiveWarehouseId)
                ->first();
            if (! $warehouseCheck) {
                throw new UnprocessableEntityHttpException('Selected warehouse is invalid for this store.');
            }
            if ($effectiveWarehouseId !== (int) $purchase->warehouse_id && $warehouseCheck->status !== null && ! (bool) $warehouseCheck->status) {
                throw new UnprocessableEntityHttpException('The selected warehouse is archived/inactive.');
            }

            $targetSupplierId = (int) ($input['supplier_id'] ?? $purchase->supplier_id);
            $supplierCheck = Supplier::withoutGlobalScopes()
                ->where('tenant_id', $purchaseTenantId)
                ->whereKey($targetSupplierId)
                ->first();
            if (! $supplierCheck) {
                throw new UnprocessableEntityHttpException('Selected supplier is invalid for this store.');
            }
            if ($targetSupplierId !== (int) $purchase->supplier_id && $supplierCheck->is_active !== null && ! (bool) $supplierCheck->is_active) {
                throw new UnprocessableEntityHttpException('Cannot assign purchase to an archived supplier.');
            }

            /** @var \App\Services\StockMovementService $stockService */
            $stockService = app(\App\Services\StockMovementService::class);

            foreach ($input['purchase_items'] as $purchase_items) {
                $stockService->assertPositiveQuantity($purchase_items['quantity'] ?? null, 'Please enter a quantity greater than zero.');
                $productModel = Product::withoutGlobalScope('tenant')
                    ->where('tenant_id', $purchaseTenantId)
                    ->whereKey((int) ($purchase_items['product_id'] ?? 0))
                    ->first();
                if (! $productModel) {
                    throw new UnprocessableEntityHttpException('Selected product does not belong to the active store.');
                }
                if (is_null($purchase_items['purchase_item_id'] ?? null) && $productModel->is_active !== null && ! (bool) $productModel->is_active) {
                    throw new UnprocessableEntityHttpException("Product '{$productModel->name}' is archived and cannot be purchased.");
                }
                $stockService->assertSupportedUnitParity($productModel, $purchase_items['purchase_unit'] ?? null, 'purchase');
            }

            // If transitioning RECEIVED -> non-RECEIVED, reverse all previously received items first
            if ($wasReceived && ! $willBeReceived) {
                $pairs = [];
                foreach ($purchase->purchaseItems as $existingItem) {
                    $pairs[] = ['warehouse_id' => (int) $purchase->warehouse_id, 'product_id' => (int) $existingItem->product_id];
                }
                $stockService->lockStockRows($pairs);

                foreach ($purchase->purchaseItems as $existingItem) {
                    $stockService->reverse(
                        (int) $purchase->warehouse_id,
                        (int) $existingItem->product_id,
                        -(float) $existingItem->quantity,
                        'purchase_status_reversal',
                        Purchase::class,
                        (int) $purchase->id,
                        isset($existingItem->product_cost) ? (float) $existingItem->product_cost : null,
                        'Purchase reverted from RECEIVED (' . ($purchase->reference_code ?? ('#' . $purchase->id)) . ')',
                        'Quantity must be less than Available quantity.'
                    );
                }
            }

            // Should individual item edits mutate stock right now? Only when remaining RECEIVED -> RECEIVED.
            $mutateStockDuringItemEdits = ($wasReceived && $willBeReceived);

            $purchaseItemIds = $purchase->purchaseItems()->pluck('id')->toArray();
            $purchaseItmOldIds = [];
            foreach ($input['purchase_items'] as $key => $purchaseItem) {
                $purchaseItmOldIds[$key] = $purchaseItem['purchase_item_id'] ?? null;
                $purchaseItemArr = Arr::only($purchaseItem, [
                    'purchase_item_id',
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
                if (! is_null($purchaseItemArr['purchase_item_id'] ?? null)) {
                    $this->updateItem($purchaseItemArr, $effectiveWarehouseId, $purchase, $mutateStockDuringItemEdits);
                }
                if (is_null($purchaseItemArr['purchase_item_id'] ?? null)) {
                    $purchaseItem = $this->calculationPurchaseItems($purchaseItem);
                    $purchaseItemArr = Arr::only($purchaseItem, [
                        'purchase_item_id',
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
                    $purchase->purchaseItems()->create($purchaseItemArr);
                    if ($mutateStockDuringItemEdits) {
                        $stockService->increase(
                            $effectiveWarehouseId,
                            (int) $purchaseItem['product_id'],
                            (float) $purchaseItem['quantity'],
                            'purchase_update_add',
                            Purchase::class,
                            (int) $purchase->id,
                            isset($purchaseItem['product_cost']) ? (float) $purchaseItem['product_cost'] : null
                        );
                    }
                }
            }

            $removeItemIds = array_diff($purchaseItemIds, $purchaseItmOldIds);
            if (! empty(array_values($removeItemIds))) {
                if ($mutateStockDuringItemEdits) {
                    foreach ($removeItemIds as $removeItemId) {
                        $oldProduct = $purchase->purchaseItems()->whereKey($removeItemId)->first();
                        if (! $oldProduct) {
                            continue;
                        }
                        $stockService->reverse(
                            $effectiveWarehouseId,
                            (int) $oldProduct->product_id,
                            -(float) $oldProduct->quantity,
                            'purchase_update_reversal',
                            Purchase::class,
                            (int) $purchase->id,
                            isset($oldProduct->product_cost) ? (float) $oldProduct->product_cost : null,
                            'Purchase item removed (' . ($purchase->reference_code ?? ('#' . $purchase->id)) . ')',
                            'Quantity must be less than Available quantity.'
                        );
                    }
                }
                $purchase->purchaseItems()->whereIn('id', array_values($removeItemIds))->delete();
            }

            $purchase = $this->updatePurchaseCalculation($input, $id);

            $ledgerPaymentService = app(\App\Services\SupplierLedger\PurchasePaymentService::class);
            $ledgerService = app(\App\Services\SupplierLedger\SupplierLedgerService::class);
            $activeAllocSum = (float) \App\Models\PurchasePaymentAllocation::withoutGlobalScopes()
                ->where('purchase_id', $purchase->id)
                ->where('target_type', \App\Models\PurchasePaymentAllocation::TARGET_PURCHASE)
                ->where('status', \App\Models\PurchasePaymentAllocation::STATUS_POSTED)
                ->where('allocation_type', '!=', \App\Models\PurchasePaymentAllocation::TYPE_REVERSAL)
                ->sum('amount');

            if ($wasReceived && ! $willBeReceived) {
                $ledgerPaymentService->guardPurchaseStatusTransitionToOpen($purchase, (float) $purchase->grand_total);
            } else {
                // Enforce grand_total >= SUM(active posted allocations) even when staying RECEIVED/OPEN
                if ($activeAllocSum > ((float) $purchase->grand_total + \App\Services\SupplierLedger\SupplierLedgerService::EPSILON)) {
                    throw new UnprocessableEntityHttpException(sprintf(
                        'Cannot update purchase grand total (%.2f) below existing posted allocations (%.2f). Reverse excess allocations first.',
                        (float) $purchase->grand_total,
                        $activeAllocSum
                    ));
                }
            }

            if ($activeAllocSum > \App\Services\SupplierLedger\SupplierLedgerService::EPSILON
                && (int) $purchase->payment_status === Purchase::UNPAID
            ) {
                throw new UnprocessableEntityHttpException('Cannot mark purchase unpaid while posted payment or credit allocations exist. Reverse allocations first.');
            }

            if ((int) $purchase->payment_status !== Purchase::UNPAID && ! $ledgerService->isExcludedRecord('purchases', (int) $purchase->id)) {
                $submittedPaid = null;
                if ((int) $purchase->payment_status === Purchase::PAID) {
                    $explicitCand = null;
                    foreach (['paid_amount', 'received_amount', 'partial_amount'] as $pf) {
                        if (isset($input[$pf]) && $input[$pf] !== null && $input[$pf] !== '' && is_numeric($input[$pf])) {
                            $explicitCand = round((float) $input[$pf], 2);
                            break;
                        }
                    }
                    $submittedPaid = $explicitCand ?? round((float) $purchase->grand_total, 2);
                } elseif ((int) $purchase->payment_status === Purchase::PARTIAL) {
                    $cand = $input['partial_amount'] ?? ($input['paid_amount'] ?? ($input['received_amount'] ?? null));
                    if ($cand !== null && is_numeric($cand)) {
                        $submittedPaid = round((float) $cand, 2);
                    }
                }

                if ($submittedPaid !== null
                    && $activeAllocSum > \App\Services\SupplierLedger\SupplierLedgerService::EPSILON
                    && $submittedPaid < ($activeAllocSum - \App\Services\SupplierLedger\SupplierLedgerService::EPSILON)
                    && (isset($input['paid_amount']) || isset($input['partial_amount']) || isset($input['received_amount']))
                ) {
                    throw new UnprocessableEntityHttpException(sprintf(
                        'Cannot reduce paid amount (%.2f) below active ledger allocations (%.2f). Reverse allocations from the supplier ledger instead.',
                        $submittedPaid,
                        $activeAllocSum
                    ));
                }

                if ($submittedPaid !== null && $submittedPaid > ($activeAllocSum + \App\Services\SupplierLedger\SupplierLedgerService::EPSILON)) {
                    $deltaPay = round($submittedPaid - $activeAllocSum, 2);
                    $ledgerPaymentService->recordPurchasePaymentAtCreation($purchase, array_merge($input, [
                        'paid_amount' => $deltaPay,
                        'notes' => $input['notes'] ?? ('Settlement update on purchase ' . ($purchase->reference_code ?? ('#' . $purchase->id))),
                    ]));
                    $purchase->refresh();
                    $activeAllocSum = round($activeAllocSum + $deltaPay, 2);
                }
            }

            if ($activeAllocSum > \App\Services\SupplierLedger\SupplierLedgerService::EPSILON) {
                $purchase = $ledgerService->syncPurchasePaymentSummary($purchase);
            }

            /** @var \App\Services\InventoryCostingService $costingService */
            $costingService = app(\App\Services\InventoryCostingService::class);

            if ($wasReceived && ! $willBeReceived) {
                $costingService->reverseSourceLayers(Purchase::class, (int) $purchase->id);
            } elseif ($wasReceived && $willBeReceived) {
                $costingService->syncPurchaseLayers($purchase);
            }

            // If transitioning PENDING/ORDERED -> RECEIVED, credit stock ONCE for all current items
            if (! $wasReceived && $willBeReceived) {
                $purchase->load('purchaseItems');
                $pairs = [];
                foreach ($purchase->purchaseItems as $item) {
                    $pairs[] = ['warehouse_id' => (int) $purchase->warehouse_id, 'product_id' => (int) $item->product_id];
                }
                $stockService->lockStockRows($pairs);

                foreach ($purchase->purchaseItems as $item) {
                    $unitCost = ($item->net_unit_cost !== null && (float) $item->net_unit_cost >= 0)
                        ? (float) $item->net_unit_cost
                        : (float) ($item->product_cost ?? 0);

                    $stockAfter = $stockService->increase(
                        (int) $purchase->warehouse_id,
                        (int) $item->product_id,
                        (float) $item->quantity,
                        'purchase',
                        Purchase::class,
                        (int) $purchase->id,
                        $unitCost,
                        'Purchase received (' . ($purchase->reference_code ?? ('#' . $purchase->id)) . ')'
                    );
                    $prePurchaseQty = max(0.0, (float) $stockAfter->quantity - (float) $item->quantity);

                    $costingService->recordPurchaseLayer(
                        (int) $purchase->warehouse_id,
                        (int) $item->product_id,
                        (float) $item->quantity,
                        $unitCost,
                        Purchase::class,
                        (int) $purchase->id,
                        (int) $item->id,
                        $purchase->date ?? now(),
                        $purchase->tenant_id,
                        $prePurchaseQty
                    );
                }
            }

            \App\Services\ProfitCalculationService::invalidateCacheForTenant($purchase->tenant_id ? (string) $purchase->tenant_id : null);

            DB::commit();

            return $purchase;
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
    public function updatePurchaseCalculation($input, $id)
    {
        $purchase = $id instanceof Purchase ? $id : Purchase::findOrFail($id);
        $tenantId = (string) ($purchase->tenant_id ?? '');
        $subTotalAmount = (float) $purchase->purchaseItems()->sum('sub_total');
        $discount = (float) ($input['discount'] ?? 0);
        $taxRate = (float) ($input['tax_rate'] ?? 0);
        $shipping = (float) ($input['shipping'] ?? 0);

        if ($discount > $subTotalAmount || $discount < 0) {
            throw new UnprocessableEntityHttpException('Discount amount should not be greater than total.');
        }
        $input['grand_total'] = $subTotalAmount - $discount;
        if ($taxRate > 100 || $taxRate < 0) {
            throw new UnprocessableEntityHttpException('Please enter tax value between 0 to 100.');
        }
        $input['tax_amount'] = $input['grand_total'] * $taxRate / 100;

        $input['grand_total'] += $input['tax_amount'];

        if ($shipping > $input['grand_total'] || $shipping < 0) {
            throw new UnprocessableEntityHttpException(__('messages.error.shipping_amount_not_be_greater'));
        }

        $input['grand_total'] += $shipping;
        $input['discount'] = $discount;
        $input['tax_rate'] = $taxRate;
        $input['shipping'] = $shipping;
        $input['notes'] = $input['notes'] ?? ($input['note'] ?? $purchase->notes);

        $hasSubmittedPaymentType = array_key_exists('payment_type', $input)
            && $input['payment_type'] !== null
            && $input['payment_type'] !== '';
        if ($hasSubmittedPaymentType) {
            $input['payment_type'] = $this->resolveTenantScopedPaymentMethodId($input['payment_type'], $tenantId);
        } else {
            unset($input['payment_type']);
        }

        $input = $this->validateAndNormalizePurchasePayment($input, (float) $input['grand_total'], $purchase);

        $allowedHeaderFields = [
            'supplier_id',
            'warehouse_id',
            'date',
            'tax_rate',
            'tax_amount',
            'discount',
            'shipping',
            'grand_total',
            'received_amount',
            'paid_amount',
            'partial_amount',
            'notes',
            'status',
            'payment_status',
        ];
        if ($hasSubmittedPaymentType) {
            $allowedHeaderFields[] = 'payment_type';
        }

        $purchaseInputArray = Arr::only($input, $allowedHeaderFields);
        $purchase->update($purchaseInputArray);

        return $purchase;
    }

    /**
     * Validate supplier payment amounts against server-computed grand total without silently rewriting values.
     */
    private function validateAndNormalizePurchasePayment(array $input, float $grandTotal, ?Purchase $existingPurchase = null): array
    {
        $maxPayable = round(max(0.0, $grandTotal), 2);
        $paymentStatus = isset($input['payment_status']) && $input['payment_status'] !== ''
            ? (int) $input['payment_status']
            : ($existingPurchase ? (int) $existingPurchase->payment_status : null);

        $explicitNonZero = false;
        foreach (['paid_amount', 'received_amount', 'partial_amount'] as $field) {
            if (! array_key_exists($field, $input) || $input[$field] === null || $input[$field] === '') {
                if (array_key_exists($field, $input) && $input[$field] === '') {
                    $input[$field] = null;
                }
                continue;
            }
            if (! is_numeric($input[$field])) {
                throw new UnprocessableEntityHttpException("Invalid {$field} amount.");
            }
            $value = (float) $input[$field];
            if ($value < 0) {
                throw new UnprocessableEntityHttpException('Payment amount cannot be negative.');
            }
            if (round($value, 2) > $maxPayable + 0.0001) {
                throw new UnprocessableEntityHttpException(sprintf(
                    'Payment amount (%.2f) cannot exceed purchase grand total (%.2f).',
                    $value,
                    $maxPayable
                ));
            }
            if ($value > 0.0001) {
                $explicitNonZero = true;
            }
        }

        if ($paymentStatus === Purchase::UNPAID) {
            if ($explicitNonZero) {
                throw new UnprocessableEntityHttpException('Unpaid purchase cannot have a non-zero payment amount.');
            }
            $input['paid_amount'] = 0.0;
            $input['received_amount'] = 0.0;
            $input['partial_amount'] = null;
        } elseif ($paymentStatus === Purchase::PARTIAL) {
            $resolvedPartial = $input['partial_amount']
                ?? ($input['paid_amount'] ?? ($input['received_amount'] ?? ($existingPurchase ? ($existingPurchase->partial_amount ?? $existingPurchase->paid_amount) : null)));
            if ($resolvedPartial !== null && is_numeric($resolvedPartial)) {
                $resolvedPartial = round((float) $resolvedPartial, 2);
                $input['paid_amount'] = $resolvedPartial;
                $input['received_amount'] = $resolvedPartial;
                $input['partial_amount'] = $resolvedPartial;
            }
        } elseif ($paymentStatus === Purchase::PAID) {
            $resolvedPaid = $input['paid_amount']
                ?? ($input['received_amount'] ?? ($input['partial_amount'] ?? null));
            if ($resolvedPaid !== null && is_numeric($resolvedPaid)) {
                $resolvedPaid = round((float) $resolvedPaid, 2);
                $input['paid_amount'] = $resolvedPaid;
                $input['received_amount'] = $resolvedPaid;
            } elseif ($existingPurchase === null) {
                $input['paid_amount'] = $maxPayable;
                $input['received_amount'] = $maxPayable;
                $input['partial_amount'] = null;
            }
        }

        if ($existingPurchase !== null) {
            $effectivePaid = array_key_exists('paid_amount', $input)
                ? ($input['paid_amount'] !== null ? (float) $input['paid_amount'] : null)
                : ($existingPurchase->paid_amount !== null ? (float) $existingPurchase->paid_amount : null);
            $effectivePartial = array_key_exists('partial_amount', $input)
                ? ($input['partial_amount'] !== null ? (float) $input['partial_amount'] : null)
                : ($existingPurchase->partial_amount !== null ? (float) $existingPurchase->partial_amount : null);

            if (($effectivePaid !== null && round($effectivePaid, 2) > $maxPayable + 0.0001)
                || ($effectivePartial !== null && round($effectivePartial, 2) > $maxPayable + 0.0001)) {
                throw new UnprocessableEntityHttpException(sprintf(
                    'Existing payment amount exceeds updated purchase grand total (%.2f); adjust payment amount accordingly.',
                    $maxPayable
                ));
            }
        }

        return $input;
    }

    public function updateItem($purchaseItem, $warehouseId, ?Purchase $purchase = null, bool $mutateStock = true): bool
    {
        try {
            $purchaseItem = $this->calculationPurchaseItems($purchaseItem);
            // SEC-A2: Resolve PurchaseItem strictly through the authorized parent Purchase
            $oldItem = $purchase
                ? $purchase->purchaseItems()->whereKey($purchaseItem['purchase_item_id'])->first()
                : PurchaseItem::whereKey($purchaseItem['purchase_item_id'])->whereHas('purchase')->first();
            if (! $oldItem) {
                throw new \Symfony\Component\HttpKernel\Exception\NotFoundHttpException('Purchase item not found.');
            }
            if ($mutateStock) {
                /** @var \App\Services\StockMovementService $stockService */
                $stockService = app(\App\Services\StockMovementService::class);
                $newQty = $stockService->assertPositiveQuantity($purchaseItem['quantity'] ?? null, 'Please enter a quantity greater than zero.');
                $oldQty = (float) $oldItem->quantity;
                if ($oldQty != $newQty) {
                    $delta = $newQty - $oldQty;
                    $stockService->applyDelta(
                        (int) $warehouseId,
                        (int) $purchaseItem['product_id'],
                        $delta,
                        $delta > 0 ? 'purchase_update_add' : 'purchase_update_sub',
                        Purchase::class,
                        (int) ($purchase?->id ?? $oldItem->purchase_id),
                        isset($purchaseItem['product_cost']) ? (float) $purchaseItem['product_cost'] : null,
                        null,
                        'Quantity must be less than Available quantity.'
                    );
                }
            }

            unset($purchaseItem['purchase_item_id'], $purchaseItem['purchase_id']);
            $oldItem->update($purchaseItem);

            return true;
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException|\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            throw $e;
        } catch (Exception $e) {
            throw new UnprocessableEntityHttpException($e->getMessage());
        }
    }
}
