<?php

namespace App\Services\Importing\Handlers;

use App\Models\ImportJob;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\PurchaseReturn;
use App\Models\PurchaseReturnItem;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\SaleReturnItem;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\Warehouse;
use App\Services\Importing\ImportLineageService;
use App\Services\Importing\ImportModuleRegistry;

class HistoricalPurchasesAndReturnsImportHandler
{
    public function __construct(private ImportLineageService $lineageService)
    {
    }

    public function validateRow(array $row, string $module): void
    {
        if ($module === 'payments') {
            if (empty($row['purchase_reference'])) {
                throw new \InvalidArgumentException('purchase_reference is required for supplier payment.');
            }
            if (! isset($row['amount']) || ! is_numeric($row['amount']) || (float) $row['amount'] <= 0) {
                throw new \InvalidArgumentException('Supplier payment amount must be greater than zero.');
            }
            return;
        }

        if (empty($row['reference_code'])) {
            throw new \InvalidArgumentException("Historical {$module} reference_code is required.");
        }
        if (empty($row['code']) && empty($row['product_id'])) {
            throw new \InvalidArgumentException('Product SKU/code is required.');
        }
        if (! isset($row['quantity']) || ! is_numeric($row['quantity']) || (float) $row['quantity'] <= 0) {
            throw new \InvalidArgumentException('Quantity must be greater than zero.');
        }
        if ($module === 'sales_returns' && empty($row['sale_reference'])) {
            throw new \InvalidArgumentException('sale_reference is required to link historical sales return.');
        }
        if ($module === 'purchase_returns' && empty($row['purchase_reference'])) {
            throw new \InvalidArgumentException('purchase_reference is required to link historical purchase return.');
        }
    }

    public function processRow(array $row, ImportJob $job, Store $store, string $duplicateStrategy): string
    {
        $this->validateRow($row, $job->module);
        $tenantId = (string) $job->tenant_id;

        return match ($job->module) {
            'purchases' => $this->processHistoricalPurchase($row, $job, $tenantId, $duplicateStrategy),
            'purchase_returns' => $this->processHistoricalPurchaseReturn($row, $job, $tenantId, $duplicateStrategy),
            'sales_returns' => $this->processHistoricalSaleReturn($row, $job, $tenantId, $duplicateStrategy),
            'payments' => $this->processSupplierPaymentOnPurchase($row, $job, $tenantId),
            default => throw new \InvalidArgumentException("Unsupported historical purchase/return module: {$job->module}"),
        };
    }

    private function processHistoricalPurchase(array $row, ImportJob $job, string $tenantId, string $duplicateStrategy): string
    {
        $refCode = trim((string) $row['reference_code']);
        $existing = Purchase::withoutGlobalScope('tenant')
            ->where('tenant_id', $tenantId)
            ->where('reference_code', $refCode)
            ->first();

        $createdInThisJob = $existing
            ? $job->records()->where('entity_type', Purchase::class)->where('entity_id', $existing->id)->exists()
            : false;

        if ($existing && ! $createdInThisJob) {
            if ($duplicateStrategy === ImportModuleRegistry::DUPLICATE_REJECT) {
                throw new \InvalidArgumentException("Duplicate historical purchase reference_code: {$refCode}");
            }
            return 'skipped';
        }

        $product = $this->resolveProduct($row, $tenantId);
        $warehouse = $this->resolveWarehouse($row, $tenantId);
        $supplier = $this->resolveSupplier($row, $tenantId);

        $qty = (float) $row['quantity'];
        $unitCost = isset($row['product_cost']) && is_numeric($row['product_cost']) ? (float) $row['product_cost'] : (float) $product->product_cost;
        $subTotal = isset($row['sub_total']) && is_numeric($row['sub_total']) ? (float) $row['sub_total'] : round($unitCost * $qty, 2);

        $purchase = $existing;
        $action = 'updated';

        if (! $purchase) {
            $grandTotal = isset($row['grand_total']) && is_numeric($row['grand_total']) ? (float) $row['grand_total'] : $subTotal;
            $paidAmount = isset($row['paid_amount']) && is_numeric($row['paid_amount']) ? round((float) $row['paid_amount'], 2) : 0.0;
            $initialStatus = isset($row['payment_status']) && is_numeric($row['payment_status'])
                ? (int) $row['payment_status']
                : Purchase::UNPAID;

            $purchase = Purchase::create([
                'tenant_id' => $tenantId,
                'date' => $row['date'] ?? date('Y-m-d'),
                'supplier_id' => $supplier->id,
                'warehouse_id' => $warehouse->id,
                'user_id' => $job->user_id,
                'reference_code' => $refCode,
                'discount' => isset($row['order_discount']) && is_numeric($row['order_discount']) ? (float) $row['order_discount'] : 0.0,
                'tax_rate' => isset($row['tax_rate']) && is_numeric($row['tax_rate']) ? (float) $row['tax_rate'] : 0.0,
                'tax_amount' => isset($row['tax_amount']) && is_numeric($row['tax_amount']) ? (float) $row['tax_amount'] : 0.0,
                'shipping' => isset($row['shipping']) && is_numeric($row['shipping']) ? (float) $row['shipping'] : 0.0,
                'grand_total' => $grandTotal,
                'paid_amount' => 0,
                'status' => isset($row['status']) && is_numeric($row['status']) ? (int) $row['status'] : Purchase::RECEIVED,
                'payment_status' => $initialStatus === Purchase::UNPAID ? Purchase::UNPAID : $initialStatus,
                'notes' => $row['notes'] ?? 'Historical Purchase Migration (Import #' . $job->id . ')',
            ]);
            if (empty($purchase->tenant_id)) {
                $purchase->forceFill(['tenant_id' => $tenantId])->save();
            }

            if ($paidAmount > 0) {
                $actor = \App\Models\User::withoutGlobalScope('tenant')->find($job->user_id);
                $paymentMethodId = isset($row['payment_type']) && is_numeric($row['payment_type']) ? (int) $row['payment_type'] : null;
                $paymentService = app(\App\Services\SupplierLedger\PurchasePaymentService::class);
                $allocAmount = round(min($paidAmount, max(0.0, $grandTotal)), 2);
                if ($allocAmount == $paidAmount) {
                    $paymentService->recordPurchasePaymentAtCreation($purchase, [
                        'paid_amount' => $paidAmount,
                        'payment_type' => $paymentMethodId,
                        'payment_date' => $purchase->date,
                        'notes' => 'Historical Purchase Migration (Import #' . $job->id . ')',
                    ], $actor);
                } else {
                    $allocations = $allocAmount > 0 ? [[
                        'target_type' => 'purchase',
                        'purchase_id' => (int) $purchase->id,
                        'amount' => $allocAmount,
                    ]] : [];
                    $paymentService->recordPayment((int) $supplier->id, [
                        'amount' => $paidAmount,
                        'payment_date' => $purchase->date,
                        'payment_type' => $paymentMethodId,
                        'notes' => 'Historical Purchase Migration (Import #' . $job->id . ')',
                        'allocations' => $allocations,
                    ], $actor);
                }
                $purchase->refresh();
            }

            $this->lineageService->recordCreated($job, Purchase::class, $purchase->id, [
                'reference_code' => $purchase->reference_code,
                'grand_total' => (float) $purchase->grand_total,
                'paid_amount' => (float) $purchase->paid_amount,
            ]);
            $action = 'created';
        }

        // Closed historical purchases MUST NOT mutate live ManageStock
        $item = new PurchaseItem([
            'product_id' => $product->id,
            'product_cost' => $unitCost,
            'net_unit_cost' => $unitCost,
            'tax_type' => 1,
            'tax_value' => 0,
            'tax_amount' => 0,
            'discount_type' => 1,
            'discount_value' => 0,
            'discount_amount' => 0,
            'purchase_unit' => $product->purchase_unit ?: $product->product_unit,
            'quantity' => $qty,
            'sub_total' => $subTotal,
        ]);
        $purchase->purchaseItems()->save($item);

        $this->lineageService->recordCreated($job, PurchaseItem::class, $item->id, [
            'purchase_id' => $purchase->id,
            'product_id' => $product->id,
            'product_cost' => $unitCost,
            'quantity' => $qty,
            'sub_total' => $subTotal,
        ]);

        return $action;
    }

    private function processHistoricalSaleReturn(array $row, ImportJob $job, string $tenantId, string $duplicateStrategy): string
    {
        $saleRef = trim((string) $row['sale_reference']);
        $parentSale = Sale::withoutGlobalScope('tenant')
            ->where('tenant_id', $tenantId)
            ->where('reference_code', $saleRef)
            ->first();

        if (! $parentSale) {
            throw new \InvalidArgumentException("Parent sale not found for historical return: {$saleRef}");
        }

        $refCode = trim((string) $row['reference_code']);
        $existing = SaleReturn::withoutGlobalScope('tenant')
            ->where('tenant_id', $tenantId)
            ->where('reference_code', $refCode)
            ->first();

        if ($existing) {
            if ($duplicateStrategy === ImportModuleRegistry::DUPLICATE_REJECT) {
                throw new \InvalidArgumentException("Duplicate historical sales return reference_code: {$refCode}");
            }
            return 'skipped';
        }

        $product = $this->resolveProduct($row, $tenantId);
        $qty = (float) $row['quantity'];
        $unitPrice = isset($row['product_price']) && is_numeric($row['product_price']) ? (float) $row['product_price'] : (float) $product->product_price;
        $subTotal = isset($row['sub_total']) && is_numeric($row['sub_total']) ? (float) $row['sub_total'] : round($unitPrice * $qty, 2);

        $saleReturn = SaleReturn::create([
            'tenant_id' => $tenantId,
            'date' => $row['date'] ?? date('Y-m-d'),
            'sale_id' => $parentSale->id,
            'customer_id' => $parentSale->customer_id,
            'warehouse_id' => $parentSale->warehouse_id,
            'reference_code' => $refCode,
            'grand_total' => isset($row['grand_total']) && is_numeric($row['grand_total']) ? (float) $row['grand_total'] : $subTotal,
            'paid_amount' => isset($row['paid_amount']) && is_numeric($row['paid_amount']) ? (float) $row['paid_amount'] : $subTotal,
            'status' => isset($row['status']) && is_numeric($row['status']) ? (int) $row['status'] : SaleReturn::RECEIVED,
            'note' => $row['note'] ?? 'Historical Sale Return (Import #' . $job->id . ')',
        ]);

        $item = $saleReturn->saleReturnItems()->create([
            'product_id' => $product->id,
            'product_price' => $unitPrice,
            'net_unit_price' => $unitPrice,
            'tax_type' => 1,
            'tax_value' => 0,
            'tax_amount' => 0,
            'discount_type' => 1,
            'discount_value' => 0,
            'discount_amount' => 0,
            'sale_unit' => $product->sale_unit ?: $product->product_unit,
            'quantity' => $qty,
            'sub_total' => $subTotal,
        ]);

        $this->lineageService->recordCreated($job, SaleReturn::class, $saleReturn->id, [
            'sale_id' => $parentSale->id,
            'reference_code' => $refCode,
            'grand_total' => (float) $saleReturn->grand_total,
        ]);
        $this->lineageService->recordCreated($job, SaleReturnItem::class, $item->id, [
            'sale_return_id' => $saleReturn->id,
            'product_id' => $product->id,
            'quantity' => $qty,
        ]);

        return 'created';
    }

    private function processHistoricalPurchaseReturn(array $row, ImportJob $job, string $tenantId, string $duplicateStrategy): string
    {
        $purchaseRef = trim((string) $row['purchase_reference']);
        $parentPurchase = Purchase::withoutGlobalScope('tenant')
            ->where('tenant_id', $tenantId)
            ->where('reference_code', $purchaseRef)
            ->first();

        if (! $parentPurchase) {
            throw new \InvalidArgumentException("Parent purchase not found for historical return: {$purchaseRef}");
        }

        $refCode = trim((string) $row['reference_code']);
        $existing = PurchaseReturn::withoutGlobalScope('tenant')
            ->where('tenant_id', $tenantId)
            ->where('reference_code', $refCode)
            ->first();

        if ($existing) {
            if ($duplicateStrategy === ImportModuleRegistry::DUPLICATE_REJECT) {
                throw new \InvalidArgumentException("Duplicate historical purchase return reference_code: {$refCode}");
            }
            return 'skipped';
        }

        $product = $this->resolveProduct($row, $tenantId);
        $qty = (float) $row['quantity'];
        $unitCost = isset($row['product_cost']) && is_numeric($row['product_cost']) ? (float) $row['product_cost'] : (float) $product->product_cost;
        $subTotal = isset($row['sub_total']) && is_numeric($row['sub_total']) ? (float) $row['sub_total'] : round($unitCost * $qty, 2);

        $purchaseReturn = PurchaseReturn::create([
            'tenant_id' => $tenantId,
            'date' => $row['date'] ?? date('Y-m-d'),
            'purchase_id' => $parentPurchase->id,
            'supplier_id' => $parentPurchase->supplier_id,
            'warehouse_id' => $parentPurchase->warehouse_id,
            'reference_code' => $refCode,
            'grand_total' => isset($row['grand_total']) && is_numeric($row['grand_total']) ? (float) $row['grand_total'] : $subTotal,
            'status' => isset($row['status']) && is_numeric($row['status']) ? (int) $row['status'] : PurchaseReturn::COMPLETED,
            'notes' => $row['notes'] ?? 'Historical Purchase Return (Import #' . $job->id . ')',
        ]);
        if (empty($purchaseReturn->tenant_id)) {
            $purchaseReturn->forceFill(['tenant_id' => $tenantId])->save();
        }

        $item = $purchaseReturn->purchaseReturnItems()->create([
            'product_id' => $product->id,
            'product_cost' => $unitCost,
            'net_unit_cost' => $unitCost,
            'tax_type' => 1,
            'tax_value' => 0,
            'tax_amount' => 0,
            'discount_type' => 1,
            'discount_value' => 0,
            'discount_amount' => 0,
            'purchase_unit' => $product->purchase_unit ?: $product->product_unit,
            'quantity' => $qty,
            'sub_total' => $subTotal,
        ]);

        $this->lineageService->recordCreated($job, PurchaseReturn::class, $purchaseReturn->id, [
            'purchase_id' => $parentPurchase->id,
            'reference_code' => $refCode,
            'grand_total' => (float) $purchaseReturn->grand_total,
        ]);
        $this->lineageService->recordCreated($job, PurchaseReturnItem::class, $item->id, [
            'purchase_return_id' => $purchaseReturn->id,
            'product_id' => $product->id,
            'quantity' => $qty,
        ]);

        return 'created';
    }

    private function processSupplierPaymentOnPurchase(array $row, ImportJob $job, string $tenantId): string
    {
        $purchaseRef = trim((string) $row['purchase_reference']);
        $purchase = Purchase::withoutGlobalScope('tenant')
            ->where('tenant_id', $tenantId)
            ->where('reference_code', $purchaseRef)
            ->first();

        if (! $purchase) {
            throw new \InvalidArgumentException("Parent purchase not found for supplier payment: {$purchaseRef}");
        }

        $amount = round((float) $row['amount'], 2);
        $before = [
            'paid_amount' => (float) $purchase->paid_amount,
            'payment_status' => (int) $purchase->payment_status,
        ];

        $actor = \App\Models\User::withoutGlobalScope('tenant')->find($job->user_id);
        $paymentMethodId = isset($row['payment_type']) && is_numeric($row['payment_type']) ? (int) $row['payment_type'] : null;
        $paymentService = app(\App\Services\SupplierLedger\PurchasePaymentService::class);
        $remainingDue = max(0.0, round((float) $purchase->grand_total - (float) $purchase->paid_amount, 2));
        $allocAmount = round(min($amount, $remainingDue), 2);
        $payment = $paymentService->recordPayment((int) $purchase->supplier_id, [
            'amount' => $amount,
            'payment_date' => $row['payment_date'] ?? date('Y-m-d'),
            'payment_type' => $paymentMethodId,
            'reference' => $row['payment_reference'] ?? ($row['reference'] ?? null),
            'notes' => 'Historical Supplier Payment Import #' . $job->id,
            'allocations' => $allocAmount > 0 ? [[
                'target_type' => 'purchase',
                'purchase_id' => (int) $purchase->id,
                'amount' => $allocAmount,
            ]] : [],
        ], $actor);
        $purchase->refresh();

        $after = [
            'paid_amount' => (float) $purchase->paid_amount,
            'payment_status' => (int) $purchase->payment_status,
            'ledger_payment_id' => (int) $payment->id,
        ];

        $this->lineageService->recordUpdated($job, Purchase::class, $purchase->id, $before, $after);

        return 'updated';
    }

    private function resolveProduct(array $row, string $tenantId): Product
    {
        $product = Product::withoutGlobalScope('tenant')
            ->where('tenant_id', $tenantId)
            ->when(! empty($row['product_id']), fn ($q) => $q->whereKey((int) $row['product_id']))
            ->when(empty($row['product_id']), fn ($q) => $q->where('code', trim((string) $row['code'])))
            ->first();

        if (! $product) {
            throw new \InvalidArgumentException('Product/SKU not found in active tenant.');
        }

        return $product;
    }

    private function resolveWarehouse(array $row, string $tenantId): Warehouse
    {
        $warehouse = Warehouse::withoutGlobalScope('tenant')
            ->where('tenant_id', $tenantId)
            ->when(! empty($row['warehouse_id']), fn ($q) => $q->whereKey((int) $row['warehouse_id']))
            ->when(empty($row['warehouse_id']) && ! empty($row['warehouse']), fn ($q) => $q->where('name', trim((string) $row['warehouse'])))
            ->first();

        if (! $warehouse) {
            throw new \InvalidArgumentException('Warehouse not found in active tenant.');
        }

        return $warehouse;
    }

    private function resolveSupplier(array $row, string $tenantId): Supplier
    {
        $supplier = Supplier::withoutGlobalScope('tenant')
            ->where('tenant_id', $tenantId)
            ->when(! empty($row['supplier_email']), fn ($q) => $q->where('email', trim((string) $row['supplier_email'])))
            ->when(empty($row['supplier_email']) && ! empty($row['supplier']), fn ($q) => $q->where('name', trim((string) $row['supplier'])))
            ->first();

        if (! $supplier) {
            throw new \InvalidArgumentException('Supplier not found in active tenant.');
        }

        return $supplier;
    }
}
