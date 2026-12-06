<?php

namespace App\Services\Importing\Handlers;

use App\Models\Customer;
use App\Models\ImportJob;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalesPayment;
use App\Models\Store;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Importing\ImportLineageService;
use App\Services\Importing\ImportModuleRegistry;

class HistoricalSalesImportHandler
{
    public function __construct(private ImportLineageService $lineageService)
    {
    }

    public function validateRow(array $row, string $module): void
    {
        if ($module === 'payments') {
            if (empty($row['sale_reference']) && empty($row['purchase_reference'])) {
                throw new \InvalidArgumentException('Either sale_reference or purchase_reference is required.');
            }
            if (! isset($row['amount']) || ! is_numeric($row['amount']) || (float) $row['amount'] <= 0) {
                throw new \InvalidArgumentException('Payment amount must be greater than zero.');
            }
            return;
        }

        if (empty($row['reference_code'])) {
            throw new \InvalidArgumentException('Historical sale reference_code is required.');
        }
        if (empty($row['code']) && empty($row['product_id'])) {
            throw new \InvalidArgumentException('Product SKU/code is required.');
        }
        if (! isset($row['quantity']) || ! is_numeric($row['quantity']) || (float) $row['quantity'] <= 0) {
            throw new \InvalidArgumentException('Sale item quantity must be greater than zero.');
        }
        if (isset($row['price_type']) && $row['price_type'] !== '' && $row['price_type'] !== null) {
            $pt = strtolower(trim((string) $row['price_type']));
            if (! in_array($pt, SaleItem::VALID_PRICE_TYPES, true)) {
                throw new \InvalidArgumentException("Invalid historical price_type: {$row['price_type']}");
            }
        }
    }

    public function processRow(array $row, ImportJob $job, Store $store, string $duplicateStrategy): string
    {
        $this->validateRow($row, $job->module);
        $tenantId = (string) $job->tenant_id;

        if ($job->module === 'payments') {
            return $this->processSalePayment($row, $job, $tenantId, $duplicateStrategy);
        }

        return $this->processHistoricalSaleRow($row, $job, $tenantId, $duplicateStrategy);
    }

    private function processHistoricalSaleRow(array $row, ImportJob $job, string $tenantId, string $duplicateStrategy): string
    {
        $refCode = trim((string) $row['reference_code']);
        $existingSale = Sale::withoutGlobalScope('tenant')
            ->where('tenant_id', $tenantId)
            ->where('reference_code', $refCode)
            ->first();

        // Allow appending multiple line items belonging to the same reference_code created by THIS import job
        $createdInThisJob = $existingSale
            ? $job->records()->where('entity_type', Sale::class)->where('entity_id', $existingSale->id)->exists()
            : false;

        if ($existingSale && ! $createdInThisJob) {
            if ($duplicateStrategy === ImportModuleRegistry::DUPLICATE_REJECT) {
                throw new \InvalidArgumentException("Duplicate historical sale reference_code: {$refCode}");
            }
            return 'skipped';
        }

        $product = Product::withoutGlobalScope('tenant')
            ->where('tenant_id', $tenantId)
            ->when(! empty($row['product_id']), fn ($q) => $q->whereKey((int) $row['product_id']))
            ->when(empty($row['product_id']), fn ($q) => $q->where('code', trim((string) $row['code'])))
            ->first();

        if (! $product) {
            throw new \InvalidArgumentException('Product/SKU not found in active tenant.');
        }

        $warehouse = $this->resolveWarehouse($row, $tenantId);
        $customer = $this->resolveCustomer($row, $tenantId);
        $staffId = $this->resolveStaffUserId($row, $tenantId, (int) $job->user_id);

        $qty = (float) $row['quantity'];
        $priceType = isset($row['price_type']) && $row['price_type'] !== ''
            ? strtolower(trim((string) $row['price_type']))
            : null;
        $unitPrice = isset($row['product_price']) && is_numeric($row['product_price'])
            ? (float) $row['product_price']
            : (float) $product->product_price;
        $netUnitPrice = isset($row['net_unit_price']) && is_numeric($row['net_unit_price'])
            ? (float) $row['net_unit_price']
            : $unitPrice;
        $productCost = isset($row['product_cost']) && $row['product_cost'] !== '' && is_numeric($row['product_cost'])
            ? (float) $row['product_cost']
            : null;
        $discountAmount = isset($row['discount_amount']) && is_numeric($row['discount_amount']) ? (float) $row['discount_amount'] : 0.0;
        $taxAmount = isset($row['tax_amount']) && is_numeric($row['tax_amount']) ? (float) $row['tax_amount'] : 0.0;
        $subTotal = isset($row['sub_total']) && is_numeric($row['sub_total'])
            ? (float) $row['sub_total']
            : round(($netUnitPrice * $qty) + $taxAmount - $discountAmount, 2);

        $sale = $existingSale;
        $action = 'updated';

        if (! $sale) {
            $paidAmount = isset($row['paid_amount']) && is_numeric($row['paid_amount']) ? (float) $row['paid_amount'] : 0.0;
            $grandTotal = isset($row['grand_total']) && is_numeric($row['grand_total']) ? (float) $row['grand_total'] : $subTotal;
            $paymentStatus = isset($row['payment_status']) && is_numeric($row['payment_status'])
                ? (int) $row['payment_status']
                : ($paidAmount >= $grandTotal ? Sale::PAID : ($paidAmount > 0 ? Sale::PARTIAL_PAID : Sale::UNPAID));

            $sale = Sale::create([
                'tenant_id' => $tenantId,
                'date' => $row['date'] ?? date('Y-m-d'),
                'customer_id' => $customer->id,
                'warehouse_id' => $warehouse->id,
                'user_id' => $staffId,
                'reference_code' => $refCode,
                'discount' => isset($row['order_discount']) && is_numeric($row['order_discount']) ? (float) $row['order_discount'] : 0.0,
                'tax_rate' => isset($row['tax_rate']) && is_numeric($row['tax_rate']) ? (float) $row['tax_rate'] : 0.0,
                'tax_amount' => isset($row['order_tax_amount']) && is_numeric($row['order_tax_amount']) ? (float) $row['order_tax_amount'] : $taxAmount,
                'shipping' => isset($row['shipping']) && is_numeric($row['shipping']) ? (float) $row['shipping'] : 0.0,
                'grand_total' => $grandTotal,
                'paid_amount' => $paidAmount,
                'status' => isset($row['status']) && is_numeric($row['status']) ? (int) $row['status'] : Sale::COMPLETED,
                'payment_status' => $paymentStatus,
                'note' => $row['note'] ?? 'Historical Migration (Import #' . $job->id . ')',
            ]);

            $this->lineageService->recordCreated($job, Sale::class, $sale->id, [
                'reference_code' => $sale->reference_code,
                'grand_total' => (float) $sale->grand_total,
                'paid_amount' => (float) $sale->paid_amount,
            ]);
            $action = 'created';
        }

        // Closed historical sales MUST NOT deduct current ManageStock
        $saleItem = new SaleItem([
            'product_id' => $product->id,
            'price_type' => $priceType,
            'product_price' => $unitPrice,
            'product_cost' => $productCost,
            'net_unit_price' => $netUnitPrice,
            'tax_type' => isset($row['tax_type']) && is_numeric($row['tax_type']) ? (int) $row['tax_type'] : Sale::EXCLUSIVE,
            'tax_value' => isset($row['tax_value']) && is_numeric($row['tax_value']) ? (float) $row['tax_value'] : 0.0,
            'tax_amount' => $taxAmount,
            'discount_type' => isset($row['discount_type']) && is_numeric($row['discount_type']) ? (int) $row['discount_type'] : Sale::FIXED,
            'discount_value' => isset($row['discount_value']) && is_numeric($row['discount_value']) ? (float) $row['discount_value'] : $discountAmount,
            'discount_amount' => $discountAmount,
            'sale_unit' => $product->sale_unit ?: $product->product_unit,
            'quantity' => $qty,
            'sub_total' => $subTotal,
        ]);
        $sale->saleItems()->save($saleItem);

        $this->lineageService->recordCreated($job, SaleItem::class, $saleItem->id, [
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'price_type' => $priceType,
            'product_price' => $unitPrice,
            'product_cost' => $productCost,
            'quantity' => $qty,
            'sub_total' => $subTotal,
        ]);

        return $action;
    }

    private function processSalePayment(array $row, ImportJob $job, string $tenantId, string $duplicateStrategy): string
    {
        $saleRef = trim((string) $row['sale_reference']);
        $sale = Sale::withoutGlobalScope('tenant')
            ->where('tenant_id', $tenantId)
            ->where('reference_code', $saleRef)
            ->first();

        if (! $sale) {
            throw new \InvalidArgumentException("Parent sale not found for reference {$saleRef}.");
        }

        $paymentRef = ! empty($row['reference']) ? trim((string) $row['reference']) : ('HIST_PAY_' . $sale->id . '_' . ($row['__row_number'] ?? 0));
        $duplicate = SalesPayment::where('sale_id', $sale->id)
            ->where('reference', $paymentRef)
            ->exists();

        if ($duplicate) {
            if ($duplicateStrategy === ImportModuleRegistry::DUPLICATE_REJECT) {
                throw new \InvalidArgumentException("Duplicate payment reference {$paymentRef} for sale {$saleRef}.");
            }
            return 'skipped';
        }

        $paymentTypeId = $this->resolvePaymentMethodId($row['payment_method'] ?? 'Cash', $tenantId);
        $amount = (float) $row['amount'];

        $beforeSale = [
            'paid_amount' => (float) $sale->paid_amount,
            'payment_status' => (int) $sale->payment_status,
        ];

        $payment = SalesPayment::create([
            'sale_id' => $sale->id,
            'reference' => $paymentRef,
            'payment_date' => $row['payment_date'] ?? $sale->date ?? date('Y-m-d'),
            'payment_type' => $paymentTypeId,
            'amount' => $amount,
            'received_amount' => isset($row['received_amount']) && is_numeric($row['received_amount']) ? (float) $row['received_amount'] : $amount,
        ]);

        $newPaid = (float) SalesPayment::where('sale_id', $sale->id)->sum('amount');
        $newStatus = $newPaid >= (float) $sale->grand_total ? Sale::PAID : ($newPaid > 0 ? Sale::PARTIAL_PAID : Sale::UNPAID);
        $sale->update([
            'paid_amount' => $newPaid,
            'payment_status' => $newStatus,
            'payment_type' => $paymentTypeId,
        ]);

        $this->lineageService->recordCreated($job, SalesPayment::class, $payment->id, [
            'sale_id' => $sale->id,
            'reference' => $paymentRef,
            'amount' => $amount,
            'before_sale' => $beforeSale,
        ]);

        return 'created';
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

    private function resolveCustomer(array $row, string $tenantId): Customer
    {
        $customer = Customer::withoutGlobalScope('tenant')
            ->where('tenant_id', $tenantId)
            ->when(! empty($row['customer_email']), fn ($q) => $q->where('email', trim((string) $row['customer_email'])))
            ->when(empty($row['customer_email']) && ! empty($row['customer']), fn ($q) => $q->where('name', trim((string) $row['customer'])))
            ->first();

        if (! $customer) {
            throw new \InvalidArgumentException('Customer not found in active tenant.');
        }

        return $customer;
    }

    private function resolveStaffUserId(array $row, string $tenantId, int $fallbackUserId): int
    {
        if (! empty($row['staff_email'])) {
            $user = User::withoutGlobalScope('tenant')
                ->where('tenant_id', $tenantId)
                ->where('email', trim((string) $row['staff_email']))
                ->first();
            if ($user) {
                return (int) $user->id;
            }
        }

        return $fallbackUserId;
    }

    private function resolvePaymentMethodId(string $name, string $tenantId): int
    {
        $pm = PaymentMethod::withoutGlobalScope('tenant')
            ->where('tenant_id', $tenantId)
            ->where('name', trim($name))
            ->first();

        if (! $pm) {
            $pm = PaymentMethod::create([
                'name' => trim($name),
                'tenant_id' => $tenantId,
                'status' => 1,
            ]);
        }

        return (int) $pm->id;
    }
}
