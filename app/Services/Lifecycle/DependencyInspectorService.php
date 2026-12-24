<?php

namespace App\Services\Lifecycle;

use App\Models\Adjustment;
use App\Models\AdjustmentItem;
use App\Models\BaseUnit;
use App\Models\Brand;
use App\Models\CouponCode;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Hold;
use App\Models\HoldItem;
use App\Models\InventoryCostLayer;
use App\Models\MainProduct;
use App\Models\ManageStock;
use App\Models\PaymentMethod;
use App\Models\Plan;
use App\Models\PrivatePlanOffer;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\PurchasePayment;
use App\Models\PurchasePaymentAllocation;
use App\Models\PurchaseReturn;
use App\Models\PurchaseReturnItem;
use App\Models\Quotation;
use App\Models\QuotationItem;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleReturn;
use App\Models\SaleReturnItem;
use App\Models\SalesPayment;
use App\Models\Setting;
use App\Models\StockMovement;
use App\Models\Store;
use App\Models\Subscription;
use App\Models\Supplier;
use App\Models\SupplierLedgerExclusion;
use App\Models\Taxes;
use App\Models\Transaction;
use App\Models\Transfer;
use App\Models\TransferItem;
use App\Models\Unit;
use App\Models\User;
use App\Models\UserStore;
use App\Models\Variation;
use App\Models\VariationProduct;
use App\Models\Warehouse;
use App\Services\SupplierLedger\SupplierLedgerService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Centralized, tenant-scoped dependency analyzer for all master and transactional entities.
 */
class DependencyInspectorService
{
    public function inspect(string $entityType, Model $record): array
    {
        return match ($entityType) {
            'main_product' => $this->inspectMainProduct($record),
            'product' => $this->inspectProduct($record),
            'customer' => $this->inspectCustomer($record),
            'supplier' => $this->inspectSupplier($record),
            'warehouse' => $this->inspectWarehouse($record),
            'product_category' => $this->inspectCategory($record),
            'brand' => $this->inspectBrand($record),
            'unit' => $this->inspectUnit($record),
            'base_unit' => $this->inspectBaseUnit($record),
            'variation' => $this->inspectVariation($record),
            'expense_category' => $this->inspectExpenseCategory($record),
            'payment_method' => $this->inspectPaymentMethod($record),
            'tax' => $this->inspectTax($record),
            'coupon_code' => $this->inspectCouponCode($record),
            'user' => $this->inspectUser($record),
            'role' => $this->inspectRole($record),
            'store' => $this->inspectStore($record),
            'plan' => $this->inspectPlan($record),
            'sale' => $this->inspectSale($record),
            'sales_payment' => $this->inspectSalesPayment($record),
            'sale_return' => $this->inspectSaleReturn($record),
            'purchase' => $this->inspectPurchase($record),
            'purchase_return' => $this->inspectPurchaseReturn($record),
            'adjustment' => $this->inspectAdjustment($record),
            'transfer' => $this->inspectTransfer($record),
            'expense' => $this->inspectExpense($record),
            'quotation' => $this->inspectQuotation($record),
            'hold' => $this->inspectHold($record),
            default => $this->buildMasterResult(false, false, false, [], 'Unknown entity type.'),
        };
    }

    private function inspectMainProduct(Model $mainProduct): array
    {
        $tenantId = (string) ($mainProduct->tenant_id ?? '');
        $productIds = Product::withoutGlobalScope('tenant')
            ->where('main_product_id', $mainProduct->id)
            ->pluck('id')
            ->all();

        $deps = $this->collectProductDependencies($productIds, $tenantId);
        $isArchived = $this->isRecordArchived($mainProduct, $productIds);

        return $this->buildMasterResult(
            canDelete: empty($deps),
            canArchive: ! $isArchived,
            canRestore: $isArchived,
            dependencies: $deps,
            blockingReason: empty($deps) ? null : 'This product has historical transactions, stock balances, or active ledger references and cannot be permanently deleted. Archive it instead.'
        );
    }

    private function inspectProduct(Model $product): array
    {
        $tenantId = (string) ($product->tenant_id ?? '');
        $deps = $this->collectProductDependencies([(int) $product->id], $tenantId);

        if ($product->main_product_id) {
            $mainProduct = MainProduct::withoutGlobalScope('tenant')->find($product->main_product_id);
            if ($mainProduct && (int) $mainProduct->product_type === MainProduct::VARIATION_PRODUCT) {
                $siblingCount = Product::withoutGlobalScope('tenant')
                    ->where('main_product_id', $mainProduct->id)
                    ->count();
                if ($siblingCount <= 1) {
                    $deps[] = $this->dep('last_variation', 'Last variation of variable product', 1, null, true);
                }
            }
        }

        $isArchived = $this->isModelFlagArchived($product, 'is_active');

        return $this->buildMasterResult(
            canDelete: empty($deps),
            canArchive: ! $isArchived,
            canRestore: $isArchived,
            dependencies: $deps,
            blockingReason: empty($deps) ? null : 'This product SKU cannot be permanently deleted because it has historical or inventory dependencies. Archive it instead.'
        );
    }

    private function collectProductDependencies(array $productIds, string $tenantId): array
    {
        if (empty($productIds)) {
            return [];
        }

        $deps = [];

        $this->pushCountDep($deps, 'sales', 'Sales items', function () use ($productIds, $tenantId) {
            if (! Schema::hasTable('sale_items') || ! Schema::hasTable('sales')) {
                return 0;
            }
            return DB::table('sale_items')
                ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
                ->whereIn('sale_items.product_id', $productIds)
                ->when($tenantId !== '', fn ($q) => $q->where('sales.tenant_id', $tenantId))
                ->count();
        });

        $this->pushCountDep($deps, 'purchases', 'Purchase items', function () use ($productIds, $tenantId) {
            if (! Schema::hasTable('purchase_items') || ! Schema::hasTable('purchases')) {
                return 0;
            }
            $scoped = DB::table('purchase_items')
                ->join('purchases', 'purchases.id', '=', 'purchase_items.purchase_id')
                ->whereIn('purchase_items.product_id', $productIds)
                ->when($tenantId !== '', fn ($q) => $q->where('purchases.tenant_id', $tenantId))
                ->count();
            if ($scoped > 0) {
                return $scoped;
            }

            // Guard MySQL FK RESTRICT when legacy/unscoped item references exist without leaking cross-tenant counts
            return DB::table('purchase_items')->whereIn('product_id', $productIds)->exists() ? 1 : 0;
        });

        $this->pushCountDep($deps, 'sale_returns', 'Sale return items', function () use ($productIds, $tenantId) {
            if (! Schema::hasTable('sale_return_items') || ! Schema::hasTable('sales_return')) {
                return 0;
            }
            return DB::table('sale_return_items')
                ->join('sales_return', 'sales_return.id', '=', 'sale_return_items.sale_return_id')
                ->whereIn('sale_return_items.product_id', $productIds)
                ->when($tenantId !== '', fn ($q) => $q->where('sales_return.tenant_id', $tenantId))
                ->count();
        });

        $this->pushCountDep($deps, 'purchase_returns', 'Purchase return items', function () use ($productIds, $tenantId) {
            if (! Schema::hasTable('purchases_return_items') || ! Schema::hasTable('purchases_return')) {
                return 0;
            }
            return DB::table('purchases_return_items')
                ->join('purchases_return', 'purchases_return.id', '=', 'purchases_return_items.purchase_return_id')
                ->whereIn('purchases_return_items.product_id', $productIds)
                ->when($tenantId !== '', fn ($q) => $q->where('purchases_return.tenant_id', $tenantId))
                ->count();
        });

        $this->pushCountDep($deps, 'adjustments', 'Adjustment items', function () use ($productIds, $tenantId) {
            if (! Schema::hasTable('adjustment_items') || ! Schema::hasTable('adjustments')) {
                return 0;
            }
            return DB::table('adjustment_items')
                ->join('adjustments', 'adjustments.id', '=', 'adjustment_items.adjustment_id')
                ->whereIn('adjustment_items.product_id', $productIds)
                ->when($tenantId !== '', fn ($q) => $q->where('adjustments.tenant_id', $tenantId))
                ->count();
        });

        $this->pushCountDep($deps, 'transfers', 'Transfer items', function () use ($productIds, $tenantId) {
            if (! Schema::hasTable('transfer_items') || ! Schema::hasTable('transfers')) {
                return 0;
            }
            return DB::table('transfer_items')
                ->join('transfers', 'transfers.id', '=', 'transfer_items.transfer_id')
                ->whereIn('transfer_items.product_id', $productIds)
                ->when($tenantId !== '', fn ($q) => $q->where('transfers.tenant_id', $tenantId))
                ->count();
        });

        $this->pushCountDep($deps, 'quotations', 'Quotation items', function () use ($productIds, $tenantId) {
            if (! Schema::hasTable('quotation_items') || ! Schema::hasTable('quotations')) {
                return 0;
            }
            return DB::table('quotation_items')
                ->join('quotations', 'quotations.id', '=', 'quotation_items.quotation_id')
                ->whereIn('quotation_items.product_id', $productIds)
                ->when($tenantId !== '', fn ($q) => $q->where('quotations.tenant_id', $tenantId))
                ->count();
        });

        $this->pushCountDep($deps, 'holds', 'POS hold items', function () use ($productIds, $tenantId) {
            if (! Schema::hasTable('hold_items') || ! Schema::hasTable('holds')) {
                return 0;
            }
            return DB::table('hold_items')
                ->join('holds', 'holds.id', '=', 'hold_items.hold_id')
                ->whereIn('hold_items.product_id', $productIds)
                ->when($tenantId !== '', fn ($q) => $q->where('holds.tenant_id', $tenantId))
                ->count();
        });

        $this->pushCountDep($deps, 'stock_movements', 'Stock ledger movements', function () use ($productIds, $tenantId) {
            if (! Schema::hasTable('stock_movements')) {
                return 0;
            }
            return StockMovement::withoutGlobalScope('tenant')
                ->whereIn('product_id', $productIds)
                ->when($tenantId !== '', fn ($q) => $q->where('tenant_id', $tenantId))
                ->count();
        });

        $this->pushCountDep($deps, 'inventory_cost_layers', 'FIFO inventory cost layers', function () use ($productIds, $tenantId) {
            if (! Schema::hasTable('inventory_cost_layers')) {
                return 0;
            }
            return InventoryCostLayer::withoutGlobalScope('tenant')
                ->whereIn('product_id', $productIds)
                ->when($tenantId !== '', fn ($q) => $q->where('tenant_id', $tenantId))
                ->count();
        });

        if (Schema::hasTable('manage_stocks')) {
            $nonZeroStocks = ManageStock::withoutGlobalScope('tenant')
                ->whereIn('product_id', $productIds)
                ->when($tenantId !== '', fn ($q) => $q->where('tenant_id', $tenantId))
                ->whereRaw('ABS(quantity) > 0.000001')
                ->get(['quantity']);

            if ($nonZeroStocks->isNotEmpty()) {
                $totalQty = round((float) $nonZeroStocks->sum('quantity'), 4);
                $hasNegative = $nonZeroStocks->contains(fn ($row) => (float) $row->quantity < -0.000001);
                $deps[] = $this->dep(
                    $hasNegative ? 'negative_stock' : 'active_stock',
                    $hasNegative ? 'Negative warehouse stock balance' : 'Active warehouse stock balance',
                    $nonZeroStocks->count(),
                    $totalQty,
                    true
                );
            }
        }

        if (Schema::hasTable('coupon_product')) {
            $couponCount = DB::table('coupon_product')->whereIn('product_id', $productIds)->count();
            if ($couponCount > 0) {
                $deps[] = $this->dep('coupons', 'Coupon product rules', $couponCount, null, true);
            }
        }

        return $deps;
    }

    private function inspectCustomer(Model $customer): array
    {
        $tenantId = (string) ($customer->tenant_id ?? '');
        $deps = [];

        $defaultCustomerId = Setting::withoutGlobalScope('tenant')
            ->when($tenantId !== '', fn ($q) => $q->where('tenant_id', $tenantId))
            ->where('key', 'default_customer')
            ->value('value');

        if ($defaultCustomerId !== null && (int) $defaultCustomerId === (int) $customer->id) {
            $deps[] = $this->dep('default_customer', 'Default store walk-in customer setting', 1, null, true);
        }

        $this->pushCountDep($deps, 'sales', 'Sales invoices', fn () => Schema::hasTable('sales')
            ? Sale::withoutGlobalScope('tenant')->where('customer_id', $customer->id)->when($tenantId !== '', fn ($q) => $q->where('tenant_id', $tenantId))->count()
            : 0);
        $this->pushCountDep($deps, 'sale_returns', 'Sale returns', fn () => Schema::hasTable('sales_return')
            ? SaleReturn::withoutGlobalScope('tenant')->where('customer_id', $customer->id)->when($tenantId !== '', fn ($q) => $q->where('tenant_id', $tenantId))->count()
            : 0);
        $this->pushCountDep($deps, 'quotations', 'Quotations', fn () => Schema::hasTable('quotations')
            ? Quotation::withoutGlobalScope('tenant')->where('customer_id', $customer->id)->when($tenantId !== '', fn ($q) => $q->where('tenant_id', $tenantId))->count()
            : 0);
        $this->pushCountDep($deps, 'holds', 'POS holds', fn () => Schema::hasTable('holds')
            ? Hold::withoutGlobalScope('tenant')->where('customer_id', $customer->id)->when($tenantId !== '', fn ($q) => $q->where('tenant_id', $tenantId))->count()
            : 0);

        $isArchived = $this->isModelFlagArchived($customer, 'is_active');
        $isDefault = $defaultCustomerId !== null && (int) $defaultCustomerId === (int) $customer->id;

        return $this->buildMasterResult(
            canDelete: empty($deps),
            canArchive: ! $isArchived && ! $isDefault,
            canRestore: $isArchived,
            dependencies: $deps,
            blockingReason: empty($deps) ? null : 'This customer is linked to sales, returns, quotations, holds, or store defaults and cannot be permanently deleted. Archive instead to preserve customer history.'
        );
    }

    private function inspectSupplier(Model $supplier): array
    {
        $tenantId = (string) ($supplier->tenant_id ?? '');
        $deps = [];

        $this->pushCountDep($deps, 'purchases', 'Purchases', fn () => Schema::hasTable('purchases')
            ? Purchase::withoutGlobalScope('tenant')->where('supplier_id', $supplier->id)->when($tenantId !== '', fn ($q) => $q->where('tenant_id', $tenantId))->count()
            : 0);
        $this->pushCountDep($deps, 'purchase_returns', 'Purchase returns', fn () => Schema::hasTable('purchases_return')
            ? PurchaseReturn::withoutGlobalScope('tenant')->where('supplier_id', $supplier->id)->when($tenantId !== '', fn ($q) => $q->where('tenant_id', $tenantId))->count()
            : 0);
        $this->pushCountDep($deps, 'purchase_payments', 'Supplier ledger payments', fn () => Schema::hasTable('purchase_payments')
            ? PurchasePayment::withoutGlobalScope('tenant')->where('supplier_id', $supplier->id)->when($tenantId !== '', fn ($q) => $q->where('tenant_id', $tenantId))->count()
            : 0);
        $this->pushCountDep($deps, 'purchase_payment_allocations', 'Supplier payment allocations', fn () => Schema::hasTable('purchase_payment_allocations')
            ? PurchasePaymentAllocation::withoutGlobalScope('tenant')->where('supplier_id', $supplier->id)->when($tenantId !== '', fn ($q) => $q->where('tenant_id', $tenantId))->count()
            : 0);

        if (round((float) ($supplier->opening_balance ?? 0), 2) > 0) {
            $deps[] = $this->dep('opening_balance', 'Non-zero supplier opening balance', 1, round((float) $supplier->opening_balance, 2), true);
        }

        $isArchived = $this->isModelFlagArchived($supplier, 'is_active');

        return $this->buildMasterResult(
            canDelete: empty($deps),
            canArchive: ! $isArchived,
            canRestore: $isArchived,
            dependencies: $deps,
            blockingReason: empty($deps) ? null : 'This supplier has purchases, returns, ledger payments, or opening balance and cannot be permanently deleted. Archive instead.'
        );
    }

    private function inspectWarehouse(Model $warehouse): array
    {
        $tenantId = (string) ($warehouse->tenant_id ?? '');
        $deps = [];

        $defaultWarehouseId = Setting::withoutGlobalScope('tenant')
            ->when($tenantId !== '', fn ($q) => $q->where('tenant_id', $tenantId))
            ->where('key', 'default_warehouse')
            ->value('value');

        if ($defaultWarehouseId !== null && (int) $defaultWarehouseId === (int) $warehouse->id) {
            $deps[] = $this->dep('default_warehouse', 'Default store warehouse setting', 1, null, true);
        }

        $this->pushCountDep($deps, 'sales', 'Sales', fn () => Schema::hasTable('sales') ? Sale::withoutGlobalScope('tenant')->where('warehouse_id', $warehouse->id)->count() : 0);
        $this->pushCountDep($deps, 'purchases', 'Purchases', fn () => Schema::hasTable('purchases') ? Purchase::withoutGlobalScope('tenant')->where('warehouse_id', $warehouse->id)->count() : 0);
        $this->pushCountDep($deps, 'sale_returns', 'Sale returns', fn () => Schema::hasTable('sales_return') ? SaleReturn::withoutGlobalScope('tenant')->where('warehouse_id', $warehouse->id)->count() : 0);
        $this->pushCountDep($deps, 'purchase_returns', 'Purchase returns', fn () => Schema::hasTable('purchases_return') ? PurchaseReturn::withoutGlobalScope('tenant')->where('warehouse_id', $warehouse->id)->count() : 0);
        $this->pushCountDep($deps, 'adjustments', 'Stock adjustments', fn () => Schema::hasTable('adjustments') ? Adjustment::withoutGlobalScope('tenant')->where('warehouse_id', $warehouse->id)->count() : 0);
        $this->pushCountDep($deps, 'transfers', 'Warehouse transfers', fn () => Schema::hasTable('transfers')
            ? Transfer::withoutGlobalScope('tenant')->where(fn ($q) => $q->where('from_warehouse_id', $warehouse->id)->orWhere('to_warehouse_id', $warehouse->id))->count()
            : 0);
        $this->pushCountDep($deps, 'expenses', 'Expenses', fn () => Schema::hasTable('expenses') ? Expense::withoutGlobalScope('tenant')->where('warehouse_id', $warehouse->id)->count() : 0);
        $this->pushCountDep($deps, 'quotations', 'Quotations', fn () => Schema::hasTable('quotations') ? Quotation::withoutGlobalScope('tenant')->where('warehouse_id', $warehouse->id)->count() : 0);
        $this->pushCountDep($deps, 'holds', 'POS holds', fn () => Schema::hasTable('holds') ? Hold::withoutGlobalScope('tenant')->where('warehouse_id', $warehouse->id)->count() : 0);
        $this->pushCountDep($deps, 'stock_movements', 'Stock movements', fn () => Schema::hasTable('stock_movements') ? StockMovement::withoutGlobalScope('tenant')->where('warehouse_id', $warehouse->id)->count() : 0);
        $this->pushCountDep($deps, 'inventory_cost_layers', 'FIFO cost layers', fn () => Schema::hasTable('inventory_cost_layers') ? InventoryCostLayer::withoutGlobalScope('tenant')->where('warehouse_id', $warehouse->id)->count() : 0);

        if (Schema::hasTable('manage_stocks')) {
            $nonZero = ManageStock::withoutGlobalScope('tenant')->where('warehouse_id', $warehouse->id)->whereRaw('ABS(quantity) > 0.000001')->get(['quantity']);
            if ($nonZero->isNotEmpty()) {
                $deps[] = $this->dep('stock', 'Non-zero warehouse stock rows', $nonZero->count(), round((float) $nonZero->sum('quantity'), 4), true);
            }
        }

        $isArchived = $this->isModelFlagArchived($warehouse, 'status');
        $isDefault = $defaultWarehouseId !== null && (int) $defaultWarehouseId === (int) $warehouse->id;

        return $this->buildMasterResult(
            canDelete: empty($deps),
            canArchive: ! $isArchived && ! $isDefault,
            canRestore: $isArchived,
            dependencies: $deps,
            blockingReason: empty($deps) ? null : 'This warehouse has stock, historical transactions, or is the default warehouse. Deactivate/archive it instead.'
        );
    }

    private function inspectCategory(Model $category): array
    {
        $tenantId = (string) ($category->tenant_id ?? '');
        $deps = [];
        $this->pushCountDep($deps, 'products', 'Products in category', fn () => Product::withoutGlobalScope('tenant')
            ->where('product_category_id', $category->id)
            ->when($tenantId !== '', fn ($q) => $q->where('tenant_id', $tenantId))
            ->count());

        $isArchived = $this->isModelFlagArchived($category, 'is_active');

        return $this->buildMasterResult(
            canDelete: empty($deps),
            canArchive: ! $isArchived,
            canRestore: $isArchived,
            dependencies: $deps,
            blockingReason: empty($deps) ? null : 'Cannot delete category while products belong to it. Archive it instead.'
        );
    }

    private function inspectBrand(Model $brand): array
    {
        $tenantId = (string) ($brand->tenant_id ?? '');
        $deps = [];
        $this->pushCountDep($deps, 'products', 'Products under brand', fn () => Product::withoutGlobalScope('tenant')
            ->where('brand_id', $brand->id)
            ->when($tenantId !== '', fn ($q) => $q->where('tenant_id', $tenantId))
            ->count());

        $isArchived = $this->isModelFlagArchived($brand, 'is_active');

        return $this->buildMasterResult(
            canDelete: empty($deps),
            canArchive: ! $isArchived,
            canRestore: $isArchived,
            dependencies: $deps,
            blockingReason: empty($deps) ? null : 'Cannot delete brand while products belong to it. Archive it instead.'
        );
    }

    private function inspectUnit(Model $unit): array
    {
        $tenantId = (string) ($unit->tenant_id ?? '');
        $deps = [];

        $this->pushCountDep($deps, 'products', 'Products using unit', fn () => Product::withoutGlobalScope('tenant')
            ->when($tenantId !== '', fn ($q) => $q->where('tenant_id', $tenantId))
            ->where(fn ($q) => $q->where('product_unit', $unit->id)->orWhere('sale_unit', $unit->id)->orWhere('purchase_unit', $unit->id))
            ->count());

        $this->pushCountDep($deps, 'sale_items', 'Sale items', fn () => Schema::hasTable('sale_items') && Schema::hasTable('sales')
            ? DB::table('sale_items')->join('sales', 'sales.id', '=', 'sale_items.sale_id')
                ->where('sale_items.sale_unit', $unit->id)
                ->when($tenantId !== '', fn ($q) => $q->where('sales.tenant_id', $tenantId))
                ->count()
            : 0);

        $excludedPurchaseIds = Schema::hasTable('supplier_ledger_exclusions')
            ? app(SupplierLedgerService::class)->excludedIds('purchases')
            : [];

        $this->pushCountDep($deps, 'purchase_items', 'Purchase items', fn () => Schema::hasTable('purchase_items') && Schema::hasTable('purchases')
            ? DB::table('purchase_items')->join('purchases', 'purchases.id', '=', 'purchase_items.purchase_id')
                ->where('purchase_items.purchase_unit', $unit->id)
                ->when(! empty($excludedPurchaseIds), fn ($q) => $q->whereNotIn('purchases.id', $excludedPurchaseIds))
                ->when($tenantId !== '', fn ($q) => $q->where(fn ($w) => $w->where('purchases.tenant_id', $tenantId)->orWhereNull('purchases.tenant_id')))
                ->count()
            : 0);

        $this->pushCountDep($deps, 'sale_return_items', 'Sale return items', fn () => Schema::hasTable('sale_return_items') && Schema::hasTable('sales_return')
            ? DB::table('sale_return_items')->join('sales_return', 'sales_return.id', '=', 'sale_return_items.sale_return_id')
                ->where('sale_return_items.sale_unit', $unit->id)
                ->when($tenantId !== '', fn ($q) => $q->where('sales_return.tenant_id', $tenantId))
                ->count()
            : 0);

        $this->pushCountDep($deps, 'purchase_return_items', 'Purchase return items', fn () => Schema::hasTable('purchases_return_items') && Schema::hasTable('purchases_return')
            ? DB::table('purchases_return_items')->join('purchases_return', 'purchases_return.id', '=', 'purchases_return_items.purchase_return_id')
                ->where('purchases_return_items.purchase_unit', $unit->id)
                ->when($tenantId !== '', fn ($q) => $q->where('purchases_return.tenant_id', $tenantId))
                ->count()
            : 0);

        $isArchived = $this->isModelFlagArchived($unit, 'is_active');

        return $this->buildMasterResult(
            canDelete: empty($deps),
            canArchive: ! $isArchived,
            canRestore: $isArchived,
            dependencies: $deps,
            blockingReason: empty($deps) ? null : 'Unit is referenced by products or historical transactions and cannot be permanently deleted. Archive it instead.'
        );
    }

    private function inspectBaseUnit(Model $baseUnit): array
    {
        $tenantId = (string) ($baseUnit->tenant_id ?? '');
        $deps = [];
        if ((bool) ($baseUnit->is_default ?? false)) {
            $deps[] = $this->dep('default_base_unit', 'Default system base unit', 1, null, true);
        }
        $this->pushCountDep($deps, 'units', 'Derived units', fn () => Unit::withoutGlobalScope('tenant')
            ->where('base_unit', $baseUnit->id)
            ->when($tenantId !== '', fn ($q) => $q->where('tenant_id', $tenantId))
            ->count());
        $this->pushCountDep($deps, 'products', 'Products using base unit', fn () => Product::withoutGlobalScope('tenant')
            ->where('product_unit', $baseUnit->id)
            ->when($tenantId !== '', fn ($q) => $q->where('tenant_id', $tenantId))
            ->count());

        $isArchived = $this->isModelFlagArchived($baseUnit, 'is_active');

        return $this->buildMasterResult(
            canDelete: empty($deps),
            canArchive: ! $isArchived && ! (bool) ($baseUnit->is_default ?? false),
            canRestore: $isArchived,
            dependencies: $deps,
            blockingReason: empty($deps) ? null : 'Base unit is in use or is the default base unit and cannot be permanently deleted.'
        );
    }

    private function inspectVariation(Model $variation): array
    {
        $deps = [];
        $this->pushCountDep($deps, 'variation_products', 'Product variations', fn () => Schema::hasTable('variation_products')
            ? VariationProduct::where('variation_id', $variation->id)->count()
            : 0);

        $isArchived = $this->isModelFlagArchived($variation, 'is_active');

        return $this->buildMasterResult(
            canDelete: empty($deps),
            canArchive: ! $isArchived,
            canRestore: $isArchived,
            dependencies: $deps,
            blockingReason: empty($deps) ? null : 'Variation is assigned to products and cannot be permanently deleted. Archive it instead.'
        );
    }

    private function inspectExpenseCategory(Model $category): array
    {
        $tenantId = (string) ($category->tenant_id ?? '');
        $deps = [];
        $this->pushCountDep($deps, 'expenses', 'Expenses', fn () => Schema::hasTable('expenses')
            ? Expense::withoutGlobalScope('tenant')->where('expense_category_id', $category->id)->when($tenantId !== '', fn ($q) => $q->where('tenant_id', $tenantId))->count()
            : 0);

        $isArchived = $this->isModelFlagArchived($category, 'is_active');

        return $this->buildMasterResult(
            canDelete: empty($deps),
            canArchive: ! $isArchived,
            canRestore: $isArchived,
            dependencies: $deps,
            blockingReason: empty($deps) ? null : 'Expense category is referenced by expenses and cannot be permanently deleted. Archive it instead.'
        );
    }

    private function inspectPaymentMethod(Model $method): array
    {
        $tenantId = (string) ($method->tenant_id ?? '');
        $deps = [];

        $this->pushCountDep($deps, 'sales', 'Sales', fn () => Schema::hasTable('sales') ? Sale::withoutGlobalScope('tenant')->where('payment_type', $method->id)->when($tenantId !== '', fn ($q) => $q->where('tenant_id', $tenantId))->count() : 0);
        $this->pushCountDep($deps, 'purchases', 'Purchases', fn () => Schema::hasTable('purchases') ? Purchase::withoutGlobalScope('tenant')->where('payment_type', $method->id)->when($tenantId !== '', fn ($q) => $q->where('tenant_id', $tenantId))->count() : 0);
        $this->pushCountDep($deps, 'sale_returns', 'Sale returns', fn () => Schema::hasTable('sales_return') ? SaleReturn::withoutGlobalScope('tenant')->where('payment_type', $method->id)->when($tenantId !== '', fn ($q) => $q->where('tenant_id', $tenantId))->count() : 0);
        $this->pushCountDep($deps, 'purchase_returns', 'Purchase returns', fn () => Schema::hasTable('purchases_return') ? PurchaseReturn::withoutGlobalScope('tenant')->where('payment_type', $method->id)->when($tenantId !== '', fn ($q) => $q->where('tenant_id', $tenantId))->count() : 0);
        $this->pushCountDep($deps, 'sales_payments', 'Sale payments', fn () => Schema::hasTable('sales_payments')
            ? DB::table('sales_payments')->join('sales', 'sales.id', '=', 'sales_payments.sale_id')->where('sales_payments.payment_type', $method->id)->when($tenantId !== '', fn ($q) => $q->where('sales.tenant_id', $tenantId))->count()
            : 0);
        $this->pushCountDep($deps, 'purchase_payments', 'Supplier payments', fn () => Schema::hasTable('purchase_payments')
            ? PurchasePayment::withoutGlobalScope('tenant')->where('payment_type', $method->id)->when($tenantId !== '', fn ($q) => $q->where('tenant_id', $tenantId))->count()
            : 0);

        $isArchived = $this->isModelFlagArchived($method, 'status');

        return $this->buildMasterResult(
            canDelete: empty($deps),
            canArchive: ! $isArchived,
            canRestore: $isArchived,
            dependencies: $deps,
            blockingReason: empty($deps) ? null : 'Payment method has been used in transactions and cannot be deleted. Deactivate/archive it instead.'
        );
    }

    private function inspectTax(Model $tax): array
    {
        $isArchived = $this->isModelFlagArchived($tax, 'status');

        return $this->buildMasterResult(
            canDelete: true,
            canArchive: ! $isArchived,
            canRestore: $isArchived,
            dependencies: [],
            blockingReason: null
        );
    }

    private function inspectCouponCode(Model $coupon): array
    {
        $isArchived = $this->isModelFlagArchived($coupon, 'is_active');

        return $this->buildMasterResult(
            canDelete: true,
            canArchive: ! $isArchived,
            canRestore: $isArchived,
            dependencies: [],
            blockingReason: null
        );
    }

    private function inspectUser(Model $user): array
    {
        $deps = [];
        $this->pushCountDep($deps, 'sales', 'Sales created by user', fn () => Schema::hasTable('sales') ? Sale::withoutGlobalScope('tenant')->where('user_id', $user->id)->count() : 0);
        $this->pushCountDep($deps, 'pos_registers', 'POS register shifts', fn () => Schema::hasTable('pos_register') ? DB::table('pos_register')->where('user_id', $user->id)->count() : 0);
        $this->pushCountDep($deps, 'expenses', 'Expenses recorded', fn () => Schema::hasTable('expenses') && Schema::hasColumn('expenses', 'user_id') ? Expense::withoutGlobalScope('tenant')->where('user_id', $user->id)->count() : 0);
        $this->pushCountDep($deps, 'stock_movements', 'Stock movements', fn () => Schema::hasTable('stock_movements') ? StockMovement::withoutGlobalScope('tenant')->where('user_id', $user->id)->count() : 0);
        $this->pushCountDep($deps, 'stores', 'Owned stores', fn () => Schema::hasTable('stores') ? Store::where('user_id', $user->id)->count() : 0);
        $this->pushCountDep($deps, 'subscriptions', 'Subscriptions', fn () => Schema::hasTable('subscriptions') ? Subscription::where('user_id', $user->id)->count() : 0);
        $this->pushCountDep($deps, 'transactions', 'Billing transactions', fn () => Schema::hasTable('transactions') ? Transaction::where('user_id', $user->id)->count() : 0);
        $this->pushCountDep($deps, 'owned_roles', 'Owned custom roles', fn () => Schema::hasTable('roles') && Schema::hasColumn('roles', 'owner_user_id') ? Role::withoutGlobalScope('tenant')->where('owner_user_id', $user->id)->count() : 0);

        $isArchived = $this->isModelFlagArchived($user, 'status');

        return $this->buildMasterResult(
            canDelete: empty($deps),
            canArchive: ! $isArchived,
            canRestore: $isArchived,
            dependencies: $deps,
            blockingReason: empty($deps) ? null : 'This user has historical sales, register shifts, store ownership, or audit records and cannot be permanently deleted. Deactivate the account instead to preserve attribution.'
        );
    }

    private function inspectRole(Model $role): array
    {
        $deps = [];
        if (
            in_array(strtolower((string) $role->name), [Role::SUPER_ADMIN, Role::ADMIN], true)
            || (Schema::hasColumn('roles', 'is_system') && (bool) ($role->is_system ?? false))
            || (Schema::hasColumn('roles', 'is_system_preset') && (bool) ($role->is_system_preset ?? false))
        ) {
            $deps[] = $this->dep('system_role', 'Protected system role', 1, null, true);
        }

        $modelHasRoles = config('permission.table_names.model_has_roles', 'model_has_roles');
        $this->pushCountDep($deps, 'assigned_users', 'Assigned users', fn () => Schema::hasTable($modelHasRoles)
            ? DB::table($modelHasRoles)->where('role_id', $role->id)->count()
            : 0);

        $isArchived = $this->isModelFlagArchived($role, 'is_active');
        $isSystem = collect($deps)->contains(fn ($d) => $d['type'] === 'system_role');

        return $this->buildMasterResult(
            canDelete: empty($deps),
            canArchive: ! $isArchived && ! $isSystem,
            canRestore: $isArchived && ! $isSystem,
            dependencies: $deps,
            blockingReason: empty($deps) ? null : 'System roles or roles currently assigned to users cannot be deleted.'
        );
    }

    private function inspectStore(Model $store): array
    {
        $tenantId = (string) ($store->tenant_id ?? '');
        $deps = [];

        if ($tenantId !== '') {
            $this->pushCountDep($deps, 'sales', 'Sales', fn () => Schema::hasTable('sales') ? Sale::withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->count() : 0);
            $this->pushCountDep($deps, 'purchases', 'Purchases', fn () => Schema::hasTable('purchases') ? Purchase::withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->count() : 0);
            $this->pushCountDep($deps, 'products', 'Products', fn () => Schema::hasTable('products') ? Product::withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->count() : 0);
            $this->pushCountDep($deps, 'stock_movements', 'Stock movements', fn () => Schema::hasTable('stock_movements') ? StockMovement::withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->count() : 0);
            $this->pushCountDep($deps, 'customers', 'Customers', fn () => Schema::hasTable('customers') ? Customer::withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->count() : 0);
            $this->pushCountDep($deps, 'suppliers', 'Suppliers', fn () => Schema::hasTable('suppliers') ? Supplier::withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->count() : 0);
            $this->pushCountDep($deps, 'warehouses', 'Warehouses', fn () => Schema::hasTable('warehouses') ? Warehouse::withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->count() : 0);
        }

        $this->pushCountDep($deps, 'assigned_users', 'Assigned staff', fn () => Schema::hasTable('user_stores') ? UserStore::where('store_id', $store->id)->count() : 0);

        $isArchived = $this->isModelFlagArchived($store, 'status');

        return $this->buildMasterResult(
            canDelete: empty($deps),
            canArchive: ! $isArchived,
            canRestore: $isArchived,
            dependencies: $deps,
            blockingReason: empty($deps) ? null : 'This store contains historical business data, warehouses, or assigned staff and cannot be deleted. Deactivate/archive the store instead.'
        );
    }

    private function inspectPlan(Model $plan): array
    {
        $deps = [];
        $this->pushCountDep($deps, 'subscriptions', 'Subscriptions', fn () => Schema::hasTable('subscriptions') ? Subscription::where('plan_id', $plan->id)->count() : 0);
        $this->pushCountDep($deps, 'private_offers', 'Private plan offers', fn () => Schema::hasTable('private_plan_offers') ? PrivatePlanOffer::where('plan_id', $plan->id)->count() : 0);

        $isArchived = $this->isModelFlagArchived($plan, 'is_active');

        return $this->buildMasterResult(
            canDelete: empty($deps),
            canArchive: ! $isArchived,
            canRestore: $isArchived,
            dependencies: $deps,
            blockingReason: empty($deps) ? null : 'Cannot delete plan because subscriptions or offers reference it. Deactivate the plan instead.'
        );
    }

    private function inspectSale(Model $sale): array
    {
        $state = $this->effectiveLifecycleState($sale);
        $deps = [];

        $returnsCount = Schema::hasTable('sales_return')
            ? SaleReturn::withoutGlobalScope('tenant')
                ->where('sale_id', $sale->id)
                ->where(fn ($q) => $q->whereNotIn('lifecycle_state', ['voided', 'reversed'])->orWhereNull('lifecycle_state'))
                ->count()
            : 0;
        if ($returnsCount > 0) {
            $deps[] = $this->dep('sale_returns', 'Active sale returns', $returnsCount, null, true);
        }

        $paymentsCount = Schema::hasTable('sales_payments')
            ? SalesPayment::where('sale_id', $sale->id)
                ->where(fn ($q) => $q->where('entry_type', 'payment')->orWhereNull('entry_type'))
                ->where(fn ($q) => $q->whereNotIn('lifecycle_state', ['voided', 'reversed'])->orWhereNull('lifecycle_state'))
                ->count()
            : 0;
        if ($paymentsCount > 0) {
            $deps[] = $this->dep('sales_payments', 'Active customer payments', $paymentsCount, round((float) ($sale->paid_amount ?? 0), 2), false);
        }

        $isPosted = $state === 'posted';
        $isDraftOrPending = in_array($state, ['draft', 'pending_approval'], true) || (int) $sale->status !== Sale::COMPLETED;
        $alreadyTerminated = in_array($state, ['voided', 'reversed'], true);

        $canReverse = ! $alreadyTerminated && $returnsCount === 0 && (int) $sale->status === Sale::COMPLETED;
        $canVoid = ! $alreadyTerminated && $returnsCount === 0 && ((int) $sale->status !== Sale::COMPLETED || $paymentsCount === 0);

        return [
            'can_delete' => false,
            'can_archive' => false,
            'can_restore' => false,
            'can_void' => $canVoid,
            'can_reverse' => $canReverse,
            'recommended_action' => $alreadyTerminated ? null : ($canReverse ? 'reverse' : ($canVoid ? 'void' : null)),
            'blocking_reason' => $alreadyTerminated
                ? "Sale is already {$state}."
                : ($returnsCount > 0
                    ? 'Cannot void or reverse sale while active sale returns exist. Reverse the sale returns first.'
                    : ($isPosted ? 'Posted sales cannot be permanently deleted. Use Reverse (or Void) to preserve invoice and ledger history.' : null)),
            'dependencies' => $deps,
        ];
    }

    private function inspectSalesPayment(Model $payment): array
    {
        $state = $this->effectiveLifecycleState($payment);
        $alreadyReversed = in_array($state, ['voided', 'reversed'], true) || ($payment->entry_type ?? 'payment') === 'reversal';

        return [
            'can_delete' => false,
            'can_archive' => false,
            'can_restore' => false,
            'can_void' => false,
            'can_reverse' => ! $alreadyReversed,
            'recommended_action' => $alreadyReversed ? null : 'reverse',
            'blocking_reason' => $alreadyReversed ? 'Payment entry is already reversed.' : 'Posted payments cannot be deleted. Reverse the payment to create a compensating ledger entry.',
            'dependencies' => [],
        ];
    }

    private function inspectSaleReturn(Model $saleReturn): array
    {
        $state = $this->effectiveLifecycleState($saleReturn);
        $alreadyTerminated = in_array($state, ['voided', 'reversed'], true);
        $isReceived = (int) $saleReturn->status === SaleReturn::RECEIVED;

        return [
            'can_delete' => false,
            'can_archive' => false,
            'can_restore' => false,
            'can_void' => ! $alreadyTerminated && ! $isReceived,
            'can_reverse' => ! $alreadyTerminated && $isReceived,
            'recommended_action' => $alreadyTerminated ? null : ($isReceived ? 'reverse' : 'void'),
            'blocking_reason' => $alreadyTerminated ? "Sale return is already {$state}." : 'Sale returns cannot be permanently deleted. Reverse or void instead.',
            'dependencies' => [],
        ];
    }

    private function inspectPurchase(Model $purchase): array
    {
        $state = $this->effectiveLifecycleState($purchase);
        $alreadyTerminated = in_array($state, ['voided', 'reversed'], true);
        $deps = [];

        $linkedReturns = Schema::hasTable('purchases_return')
            ? PurchaseReturn::withoutGlobalScope('tenant')
                ->where('purchase_id', $purchase->id)
                ->where(fn ($q) => $q->whereNotIn('lifecycle_state', ['voided', 'reversed'])->orWhereNull('lifecycle_state'))
                ->count()
            : 0;
        if ($linkedReturns > 0) {
            $deps[] = $this->dep('purchase_returns', 'Linked purchase returns', $linkedReturns, null, true);
        }

        $activeAllocs = Schema::hasTable('purchase_payment_allocations')
            ? PurchasePaymentAllocation::withoutGlobalScopes()
                ->where('purchase_id', $purchase->id)
                ->where('status', PurchasePaymentAllocation::STATUS_POSTED)
                ->where('allocation_type', '!=', PurchasePaymentAllocation::TYPE_REVERSAL)
                ->count()
            : 0;
        if ($activeAllocs > 0) {
            $deps[] = $this->dep('payment_allocations', 'Active supplier payment allocations', $activeAllocs, null, true);
        }

        // Check if RECEIVED purchase cost layers were already consumed downstream.
        // If a linked PurchaseReturn consumed from this purchase and was later reversed, its intact
        // `purchase_return_reversal` layer still holds the unconsumed stock for that return and counts toward intact remaining qty.
        $consumedQty = 0.0;
        if ((int) $purchase->status === Purchase::RECEIVED && Schema::hasTable('inventory_cost_layers')) {
            $layers = InventoryCostLayer::withoutGlobalScope('tenant')
                ->where('source_type', Purchase::class)
                ->where('source_id', $purchase->id)
                ->get(['product_id', 'quantity_initial', 'quantity_remaining']);

            $consumedByProduct = [];
            foreach ($layers as $layer) {
                $diff = (float) $layer->quantity_initial - (float) $layer->quantity_remaining;
                if ($diff > 1e-6) {
                    $pid = (int) $layer->product_id;
                    $consumedByProduct[$pid] = ($consumedByProduct[$pid] ?? 0.0) + $diff;
                }
            }

            if (! empty($consumedByProduct) && Schema::hasTable('purchases_return')) {
                $reversedReturnIds = PurchaseReturn::withoutGlobalScope('tenant')
                    ->where('purchase_id', $purchase->id)
                    ->where('lifecycle_state', 'reversed')
                    ->pluck('id')
                    ->all();
                if (! empty($reversedReturnIds)) {
                    $restoredByProduct = InventoryCostLayer::withoutGlobalScope('tenant')
                        ->where('source_type', 'purchase_return_reversal')
                        ->whereIn('source_id', $reversedReturnIds)
                        ->where('warehouse_id', $purchase->warehouse_id)
                        ->selectRaw('product_id, SUM(quantity_remaining) as intact_qty')
                        ->groupBy('product_id')
                        ->pluck('intact_qty', 'product_id');
                    foreach ($consumedByProduct as $pid => $diff) {
                        $restored = (float) ($restoredByProduct[$pid] ?? 0.0);
                        $consumedByProduct[$pid] = max(0.0, $diff - min($diff, $restored));
                    }
                }
            }

            foreach ($consumedByProduct as $remainingDiff) {
                if ($remainingDiff > 1e-6) {
                    $consumedQty += $remainingDiff;
                }
            }
            if ($consumedQty > 1e-6) {
                $deps[] = $this->dep('consumed_fifo_layers', 'Purchased stock already sold or consumed', 1, round($consumedQty, 4), true);
            }
        }

        $isReceived = (int) $purchase->status === Purchase::RECEIVED;
        $hasBlockingDeps = ! empty($deps);

        return [
            'can_delete' => false,
            'can_archive' => false,
            'can_restore' => false,
            'can_void' => ! $alreadyTerminated && ! $isReceived && ! $hasBlockingDeps,
            'can_reverse' => ! $alreadyTerminated && $isReceived && ! $hasBlockingDeps,
            'recommended_action' => $alreadyTerminated ? null : ($hasBlockingDeps ? null : ($isReceived ? 'reverse' : 'void')),
            'blocking_reason' => $alreadyTerminated
                ? "Purchase is already {$state}."
                : ($consumedQty > 1e-6
                    ? 'Purchased stock has already been sold or consumed from FIFO inventory. Create a Purchase Return or Stock Adjustment instead.'
                    : ($hasBlockingDeps
                        ? 'Purchase has active linked returns or payment allocations. Reverse those dependencies first.'
                        : 'Posted purchases cannot be permanently deleted. Reverse or void instead.')),
            'dependencies' => $deps,
        ];
    }

    private function inspectPurchaseReturn(Model $purchaseReturn): array
    {
        $state = $this->effectiveLifecycleState($purchaseReturn);
        $alreadyTerminated = in_array($state, ['voided', 'reversed'], true);
        $isCompleted = (int) $purchaseReturn->status === PurchaseReturn::COMPLETED;

        return [
            'can_delete' => false,
            'can_archive' => false,
            'can_restore' => false,
            'can_void' => ! $alreadyTerminated && ! $isCompleted,
            'can_reverse' => ! $alreadyTerminated && $isCompleted,
            'recommended_action' => $alreadyTerminated ? null : ($isCompleted ? 'reverse' : 'void'),
            'blocking_reason' => $alreadyTerminated ? "Purchase return is already {$state}." : 'Purchase returns cannot be permanently deleted. Reverse or void instead.',
            'dependencies' => [],
        ];
    }

    private function inspectAdjustment(Model $adjustment): array
    {
        $state = $this->effectiveLifecycleState($adjustment);
        $alreadyTerminated = in_array($state, ['voided', 'reversed'], true);

        return [
            'can_delete' => false,
            'can_archive' => false,
            'can_restore' => false,
            'can_void' => false,
            'can_reverse' => ! $alreadyTerminated,
            'recommended_action' => $alreadyTerminated ? null : 'reverse',
            'blocking_reason' => $alreadyTerminated ? "Adjustment is already {$state}." : 'Posted stock adjustments cannot be permanently deleted. Reverse to post compensating movements.',
            'dependencies' => [],
        ];
    }

    private function inspectTransfer(Model $transfer): array
    {
        $state = $this->effectiveLifecycleState($transfer);
        $alreadyTerminated = in_array($state, ['voided', 'reversed'], true);
        $isPending = (int) $transfer->status === Transfer::PENDING;

        return [
            'can_delete' => false,
            'can_archive' => false,
            'can_restore' => false,
            'can_void' => ! $alreadyTerminated && $isPending,
            'can_reverse' => ! $alreadyTerminated && ! $isPending,
            'recommended_action' => $alreadyTerminated ? null : ($isPending ? 'void' : 'reverse'),
            'blocking_reason' => $alreadyTerminated ? "Transfer is already {$state}." : 'Transfers cannot be permanently deleted. Void pending transfers or reverse sent/completed transfers.',
            'dependencies' => [],
        ];
    }

    private function inspectExpense(Model $expense): array
    {
        $state = $this->effectiveLifecycleState($expense);
        $alreadyTerminated = in_array($state, ['voided', 'reversed'], true);

        return [
            'can_delete' => false,
            'can_archive' => false,
            'can_restore' => false,
            'can_void' => false,
            'can_reverse' => ! $alreadyTerminated,
            'recommended_action' => $alreadyTerminated ? null : 'reverse',
            'blocking_reason' => $alreadyTerminated ? "Expense is already {$state}." : 'Posted expenses cannot be permanently deleted. Reverse to preserve financial history.',
            'dependencies' => [],
        ];
    }

    private function inspectQuotation(Model $quotation): array
    {
        $state = $this->effectiveLifecycleState($quotation);
        $isConverted = (bool) ($quotation->is_sale_created ?? false);
        $alreadyTerminated = in_array($state, ['voided', 'reversed'], true);

        return [
            'can_delete' => ! $isConverted && ! $alreadyTerminated && (int) $quotation->status === Quotation::PENDING,
            'can_archive' => false,
            'can_restore' => false,
            'can_void' => ! $isConverted && ! $alreadyTerminated,
            'can_reverse' => false,
            'recommended_action' => $isConverted ? null : ($alreadyTerminated ? null : 'void'),
            'blocking_reason' => $isConverted ? 'Converted quotations linked to a sale cannot be deleted or voided.' : null,
            'dependencies' => $isConverted ? [$this->dep('converted_sale', 'Converted into Sale', 1, null, true)] : [],
        ];
    }

    private function inspectHold(Model $hold): array
    {
        return [
            'can_delete' => true,
            'can_archive' => false,
            'can_restore' => false,
            'can_void' => true,
            'can_reverse' => false,
            'recommended_action' => 'delete',
            'blocking_reason' => null,
            'dependencies' => [],
        ];
    }

    private function buildMasterResult(
        bool $canDelete,
        bool $canArchive,
        bool $canRestore,
        array $dependencies,
        ?string $blockingReason
    ): array {
        $recommended = $canDelete
            ? 'delete'
            : ($canArchive ? 'archive' : ($canRestore ? 'restore' : null));

        return [
            'can_delete' => $canDelete,
            'can_archive' => $canArchive,
            'can_restore' => $canRestore,
            'can_void' => false,
            'can_reverse' => false,
            'recommended_action' => $recommended,
            'blocking_reason' => $blockingReason,
            'dependencies' => $dependencies,
        ];
    }

    private function dep(string $type, string $label, int $count, ?float $quantity = null, bool $blocking = true): array
    {
        return [
            'type' => $type,
            'label' => $label,
            'count' => $count,
            'quantity' => $quantity,
            'blocking' => $blocking,
        ];
    }

    private function pushCountDep(array &$deps, string $type, string $label, callable $counter): void
    {
        $count = (int) $counter();
        if ($count > 0) {
            $deps[] = $this->dep($type, $label, $count, null, true);
        }
    }

    private function isRecordArchived(Model $mainProduct, array $productIds): bool
    {
        if (Schema::hasColumn('main_products', 'is_active') && $mainProduct->is_active !== null) {
            return ! (bool) $mainProduct->is_active;
        }
        if (! empty($productIds)) {
            $activeCount = Product::withoutGlobalScope('tenant')
                ->whereIn('id', $productIds)
                ->where(fn ($q) => $q->where('is_active', true)->orWhereNull('is_active'))
                ->count();

            return $activeCount === 0;
        }

        return false;
    }

    private function isModelFlagArchived(Model $model, string $column): bool
    {
        $val = $model->{$column} ?? null;
        if ($val === null) {
            return false;
        }

        return ! (bool) $val;
    }

    private function effectiveLifecycleState(Model $model): string
    {
        return (string) (($model->lifecycle_state ?? null) ?: 'posted');
    }
}
