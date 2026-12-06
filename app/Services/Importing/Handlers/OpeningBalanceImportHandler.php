<?php

namespace App\Services\Importing\Handlers;

use App\Models\Customer;
use App\Models\ImportJob;
use App\Models\ManageStock;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\Warehouse;
use App\Services\Importing\ImportLineageService;
use App\Services\Importing\ImportModuleRegistry;
use App\Services\StockMovementService;

class OpeningBalanceImportHandler
{
    public function __construct(
        private ImportLineageService $lineageService,
        private StockMovementService $stockMovementService
    ) {
    }

    public function validateRow(array $row, string $module): void
    {
        if ($module === 'opening_stock') {
            if (empty($row['warehouse']) && empty($row['warehouse_id'])) {
                throw new \InvalidArgumentException('Warehouse is required for opening stock.');
            }
            if (empty($row['code']) && empty($row['product_id']) && empty($row['name'])) {
                throw new \InvalidArgumentException('Product SKU/code or name is required for opening stock.');
            }
            if (! isset($row['quantity']) || ! is_numeric($row['quantity']) || (float) $row['quantity'] <= 0) {
                throw new \InvalidArgumentException('Opening stock quantity must be greater than zero.');
            }
            return;
        }

        if ($module === 'customers') {
            if (empty($row['name']) && empty($row['email'])) {
                throw new \InvalidArgumentException('Customer name or email is required for opening due.');
            }
            $amount = $row['opening_due'] ?? $row['amount'] ?? null;
            if ($amount === null || ! is_numeric($amount) || (float) $amount <= 0) {
                throw new \InvalidArgumentException('Customer opening due amount must be greater than zero.');
            }
            return;
        }

        if ($module === 'suppliers') {
            if (empty($row['name']) && empty($row['email'])) {
                throw new \InvalidArgumentException('Supplier name or email is required for opening payable.');
            }
            $amount = $row['opening_payable'] ?? $row['amount'] ?? null;
            if ($amount === null || ! is_numeric($amount) || (float) $amount <= 0) {
                throw new \InvalidArgumentException('Supplier opening payable amount must be greater than zero.');
            }
        }
    }

    public function processRow(array $row, ImportJob $job, Store $store, string $duplicateStrategy): string
    {
        $this->validateRow($row, $job->module);
        $tenantId = (string) $job->tenant_id;

        return match ($job->module) {
            'opening_stock' => $this->processOpeningStock($row, $job, $tenantId, $duplicateStrategy),
            'customers' => $this->processCustomerOpeningDue($row, $job, $tenantId, $duplicateStrategy),
            'suppliers' => $this->processSupplierOpeningPayable($row, $job, $tenantId, $duplicateStrategy),
            default => throw new \InvalidArgumentException("Unsupported opening balance module: {$job->module}"),
        };
    }

    private function processOpeningStock(array $row, ImportJob $job, string $tenantId, string $duplicateStrategy): string
    {
        $warehouse = Warehouse::withoutGlobalScope('tenant')
            ->where('tenant_id', $tenantId)
            ->when(! empty($row['warehouse_id']), fn ($q) => $q->whereKey((int) $row['warehouse_id']))
            ->when(empty($row['warehouse_id']), fn ($q) => $q->where('name', trim((string) $row['warehouse'])))
            ->first();

        if (! $warehouse) {
            throw new \InvalidArgumentException('Warehouse not found in active tenant.');
        }

        $product = Product::withoutGlobalScope('tenant')
            ->where('tenant_id', $tenantId)
            ->when(! empty($row['product_id']), fn ($q) => $q->whereKey((int) $row['product_id']))
            ->when(empty($row['product_id']) && ! empty($row['code']), fn ($q) => $q->where('code', trim((string) $row['code'])))
            ->when(empty($row['product_id']) && empty($row['code']), fn ($q) => $q->where('name', trim((string) $row['name'])))
            ->first();

        if (! $product) {
            throw new \InvalidArgumentException('Product/SKU not found in active tenant.');
        }

        // Retry idempotency via StockMovementService::hasRecordedMovement
        if ($this->stockMovementService->hasRecordedMovement('opening_stock', ImportJob::class, (int) $job->id, (int) $warehouse->id, (int) $product->id)) {
            if ($duplicateStrategy === ImportModuleRegistry::DUPLICATE_REJECT) {
                throw new \InvalidArgumentException("Opening stock already recorded for {$product->code} in this import.");
            }
            return 'skipped';
        }

        $this->stockMovementService->lockStockRows([
            ['warehouse_id' => (int) $warehouse->id, 'product_id' => (int) $product->id],
        ]);

        $beforeStock = ManageStock::withoutGlobalScope('tenant')
            ->where('warehouse_id', $warehouse->id)
            ->where('product_id', $product->id)
            ->first();
        $beforeQty = $beforeStock ? (float) $beforeStock->quantity : 0.0;

        $qty = (float) $row['quantity'];
        $unitCost = isset($row['unit_cost']) && is_numeric($row['unit_cost'])
            ? (float) $row['unit_cost']
            : (float) $product->product_cost;

        $afterStock = $this->stockMovementService->increase(
            (int) $warehouse->id,
            (int) $product->id,
            $qty,
            'opening_stock',
            ImportJob::class,
            (int) $job->id,
            $unitCost,
            'Opening stock import #' . $job->id
        );

        if ($beforeStock) {
            $this->lineageService->recordUpdated(
                $job,
                ManageStock::class,
                $afterStock->id,
                ['quantity' => $beforeQty],
                ['quantity' => (float) $afterStock->quantity]
            );
            return 'updated';
        }

        $this->lineageService->recordCreated($job, ManageStock::class, $afterStock->id, [
            'warehouse_id' => $warehouse->id,
            'product_id' => $product->id,
            'quantity' => (float) $afterStock->quantity,
        ]);

        return 'created';
    }

    private function processCustomerOpeningDue(array $row, ImportJob $job, string $tenantId, string $duplicateStrategy): string
    {
        $customer = Customer::withoutGlobalScope('tenant')
            ->where('tenant_id', $tenantId)
            ->when(! empty($row['email']), fn ($q) => $q->where('email', trim((string) $row['email'])))
            ->when(empty($row['email']), fn ($q) => $q->where('name', trim((string) $row['name'])))
            ->first();

        if (! $customer) {
            throw new \InvalidArgumentException('Customer not found in active tenant for opening due.');
        }

        $warehouseId = $this->resolveDefaultWarehouseId($row, $tenantId);
        $refCode = $row['reference_code'] ?? ('OB_CUST_' . $job->id . '_' . $customer->id);
        $existing = Sale::withoutGlobalScope('tenant')
            ->where('tenant_id', $tenantId)
            ->where('reference_code', $refCode)
            ->first();

        if ($existing) {
            if ($duplicateStrategy === ImportModuleRegistry::DUPLICATE_REJECT) {
                throw new \InvalidArgumentException("Opening due already exists for reference {$refCode}.");
            }
            return 'skipped';
        }

        $amount = (float) ($row['opening_due'] ?? $row['amount']);
        $sale = Sale::create([
            'tenant_id' => $tenantId,
            'date' => $row['date'] ?? date('Y-m-d'),
            'customer_id' => $customer->id,
            'warehouse_id' => $warehouseId,
            'user_id' => $job->user_id,
            'reference_code' => $refCode,
            'grand_total' => $amount,
            'paid_amount' => 0,
            'discount' => 0,
            'tax_rate' => 0,
            'tax_amount' => 0,
            'shipping' => 0,
            'status' => Sale::COMPLETED,
            'payment_status' => Sale::UNPAID,
            'note' => 'Opening Balance Due (Import #' . $job->id . ')',
        ]);

        $this->lineageService->recordCreated($job, Sale::class, $sale->id, [
            'reference_code' => $sale->reference_code,
            'customer_id' => $sale->customer_id,
            'grand_total' => (float) $sale->grand_total,
        ]);

        return 'created';
    }

    private function processSupplierOpeningPayable(array $row, ImportJob $job, string $tenantId, string $duplicateStrategy): string
    {
        $supplier = Supplier::withoutGlobalScope('tenant')
            ->where('tenant_id', $tenantId)
            ->when(! empty($row['email']), fn ($q) => $q->where('email', trim((string) $row['email'])))
            ->when(empty($row['email']), fn ($q) => $q->where('name', trim((string) $row['name'])))
            ->first();

        if (! $supplier) {
            throw new \InvalidArgumentException('Supplier not found in active tenant for opening payable.');
        }

        $warehouseId = $this->resolveDefaultWarehouseId($row, $tenantId);
        $refCode = $row['reference_code'] ?? ('OB_SUPP_' . $job->id . '_' . $supplier->id);
        $existing = Purchase::withoutGlobalScope('tenant')
            ->where('tenant_id', $tenantId)
            ->where('reference_code', $refCode)
            ->first();

        if ($existing) {
            if ($duplicateStrategy === ImportModuleRegistry::DUPLICATE_REJECT) {
                throw new \InvalidArgumentException("Opening payable already exists for reference {$refCode}.");
            }
            return 'skipped';
        }

        $amount = (float) ($row['opening_payable'] ?? $row['amount']);
        $purchase = Purchase::create([
            'tenant_id' => $tenantId,
            'date' => $row['date'] ?? date('Y-m-d'),
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouseId,
            'user_id' => $job->user_id,
            'reference_code' => $refCode,
            'grand_total' => $amount,
            'paid_amount' => 0,
            'discount' => 0,
            'tax_rate' => 0,
            'tax_amount' => 0,
            'shipping' => 0,
            'status' => Purchase::RECEIVED,
            'payment_status' => Purchase::UNPAID,
            'notes' => 'Opening Balance Payable (Import #' . $job->id . ')',
        ]);
        if (empty($purchase->tenant_id)) {
            $purchase->forceFill(['tenant_id' => $tenantId])->save();
        }

        $this->lineageService->recordCreated($job, Purchase::class, $purchase->id, [
            'reference_code' => $purchase->reference_code,
            'supplier_id' => $purchase->supplier_id,
            'grand_total' => (float) $purchase->grand_total,
        ]);

        return 'created';
    }

    private function resolveDefaultWarehouseId(array $row, string $tenantId): int
    {
        $warehouse = Warehouse::withoutGlobalScope('tenant')
            ->where('tenant_id', $tenantId)
            ->when(! empty($row['warehouse_id']), fn ($q) => $q->whereKey((int) $row['warehouse_id']))
            ->when(empty($row['warehouse_id']) && ! empty($row['warehouse']), fn ($q) => $q->where('name', trim((string) $row['warehouse'])))
            ->first();

        if (! $warehouse) {
            throw new \InvalidArgumentException('Warehouse is required and must belong to the active tenant.');
        }

        return (int) $warehouse->id;
    }
}
