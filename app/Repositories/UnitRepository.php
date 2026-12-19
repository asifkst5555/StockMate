<?php

namespace App\Repositories;

use App\Models\Product;
use App\Models\PurchaseItem;
use App\Models\SaleItem;
use App\Models\Unit;

/**
 * Class RoleRepository
 */
class UnitRepository extends BaseRepository
{
    /**
     * @var array
     */
    protected $fieldSearchable = [
        'name',
        'base_unit',
        'short_name',
        'created_at',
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
    public function model()
    {
        return Unit::class;
    }

    public function unitCantDelete($id): bool
    {
        $productModels = [
            Product::class,
        ];
        $purchaseItemModels = [
            \App\Models\PurchaseReturnItem::class,
        ];
        $saleItemModels = [
            SaleItem::class,
            \App\Models\SaleReturnItem::class,
        ];

        $productUnitResult = canDelete($productModels, 'product_unit', $id);
        $productPurchaseResult = canDelete($productModels, 'purchase_unit', $id);
        $productSaleResult = canDelete($productModels, 'sale_unit', $id);
        $unitTenantId = Unit::withoutGlobalScope('tenant')->whereKey($id)->value('tenant_id');
        $excludedPurchaseIds = app(\App\Services\SupplierLedger\SupplierLedgerService::class)->excludedIds('purchases');
        $purchaseItemTenantScoped = PurchaseItem::where('purchase_unit', $id)
            ->whereHas('purchase', fn ($q) => $q->withoutGlobalScopes()
                ->when(! empty($excludedPurchaseIds), fn ($eq) => $eq->whereNotIn('purchases.id', $excludedPurchaseIds))
                ->when($unitTenantId, fn ($tq) => $tq->where(fn ($w) => $w->where('purchases.tenant_id', $unitTenantId)->orWhereNull('purchases.tenant_id'))))
            ->exists();
        $purchaseResult = $purchaseItemTenantScoped || canDelete($purchaseItemModels, 'purchase_unit', $id);
        $saleResult = canDelete($saleItemModels, 'sale_unit', $id);

        if ($productUnitResult || $productPurchaseResult || $productSaleResult || $purchaseResult || $saleResult) {
            return true;
        }

        return false;
    }
}
