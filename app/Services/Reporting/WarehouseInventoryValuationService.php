<?php

namespace App\Services\Reporting;

use App\Models\Currency;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class WarehouseInventoryValuationService
{
    /**
     * Compute current warehouse inventory cost valuation for the authenticated user's tenant.
     *
     * Uses canonical unit cost `products.product_cost` multiplied by current `manage_stocks.quantity`
     * at the individual product/variation SKU level (never parent `main_products`, never retail/wholesale price).
     */
    public function getValuation(User $user, ?int $warehouseId = null): array
    {
        if (! Product::canViewProductCost($user) && ! $user->can('view_warehouse_valuation_reports')) {
            throw new AccessDeniedHttpException('You do not have permission to view inventory cost valuation.');
        }

        $tenantId = (string) ($user->tenant_id ?? '');
        if ($tenantId === '') {
            return $this->emptyPayload();
        }

        if ($warehouseId !== null) {
            $ownsWarehouse = Warehouse::withoutGlobalScopes()
                ->where('id', $warehouseId)
                ->where('tenant_id', $tenantId)
                ->exists();

            if (! $ownsWarehouse) {
                throw new AccessDeniedHttpException('Warehouse not found or not authorized for this store.');
            }

            SalesReportQueryService::assertWarehouseStoreAccess($user, $warehouseId);
        }

        $accessibleStoreIds = SalesReportQueryService::resolveAccessibleStoreIds($user);
        if ($accessibleStoreIds === []) {
            return $this->emptyPayload();
        }

        $query = Warehouse::withoutGlobalScopes()
            ->where('warehouses.tenant_id', $tenantId)
            ->leftJoin('manage_stocks', function ($join) use ($tenantId) {
                $join->on('manage_stocks.warehouse_id', '=', 'warehouses.id')
                    ->where('manage_stocks.tenant_id', '=', $tenantId);
            })
            ->leftJoin('products', function ($join) use ($tenantId) {
                $join->on('products.id', '=', 'manage_stocks.product_id')
                    ->where('products.tenant_id', '=', $tenantId);
            })
            ->selectRaw(
                'warehouses.id as warehouse_id, ' .
                'warehouses.name as warehouse_name, ' .
                'warehouses.pos_enabled as pos_enabled, ' .
                'COUNT(DISTINCT CASE WHEN manage_stocks.quantity > 0 THEN manage_stocks.product_id END) as sku_count, ' .
                'COALESCE(SUM(CASE WHEN manage_stocks.quantity IS NOT NULL THEN manage_stocks.quantity ELSE 0 END), 0) as total_quantity, ' .
                'COALESCE(SUM(CASE WHEN products.id IS NOT NULL AND products.product_cost IS NOT NULL THEN manage_stocks.quantity * products.product_cost ELSE 0 END), 0) as total_cost_value, ' .
                'COUNT(DISTINCT CASE WHEN manage_stocks.quantity > 0 AND (products.id IS NULL OR products.product_cost IS NULL) THEN manage_stocks.product_id END) as missing_cost_count'
            )
            ->groupBy('warehouses.id', 'warehouses.name', 'warehouses.pos_enabled')
            ->orderBy('warehouses.name');

        if ($accessibleStoreIds !== null) {
            $query->whereIn('warehouses.store_id', $accessibleStoreIds);
        }

        if ($warehouseId !== null) {
            $query->where('warehouses.id', $warehouseId);
        }

        $rows = $query->get();

        $warehouses = [];
        $allTotalCost = 0.0;
        $allTotalQuantity = 0.0;

        foreach ($rows as $row) {
            $warehouseCost = round((float) $row->total_cost_value, 2);
            $warehouseQty = (float) $row->total_quantity;
            $allTotalCost += $warehouseCost;
            $allTotalQuantity += $warehouseQty;

            $warehouses[] = [
                'warehouse_id' => (int) $row->warehouse_id,
                'warehouse_name' => (string) $row->warehouse_name,
                'pos_enabled' => (bool) ($row->pos_enabled ?? true),
                'total_cost_value' => $warehouseCost,
                'total_quantity' => $warehouseQty,
                'sku_count' => (int) $row->sku_count,
                'missing_cost_count' => (int) $row->missing_cost_count,
            ];
        }

        // Distinct SKU count across authorized warehouses (avoids double-counting same SKU in multiple warehouses)
        $aggregateQuery = DB::table('manage_stocks')
            ->join('warehouses', function ($join) use ($tenantId) {
                $join->on('warehouses.id', '=', 'manage_stocks.warehouse_id')
                    ->where('warehouses.tenant_id', '=', $tenantId);
            })
            ->leftJoin('products', function ($join) use ($tenantId) {
                $join->on('products.id', '=', 'manage_stocks.product_id')
                    ->where('products.tenant_id', '=', $tenantId);
            })
            ->where('manage_stocks.tenant_id', $tenantId)
            ->where('manage_stocks.quantity', '>', 0);

        if ($accessibleStoreIds !== null) {
            $aggregateQuery->whereIn('warehouses.store_id', $accessibleStoreIds);
        }

        if ($warehouseId !== null) {
            $aggregateQuery->where('manage_stocks.warehouse_id', $warehouseId);
        }

        $distinctStats = $aggregateQuery->selectRaw(
            'COUNT(DISTINCT manage_stocks.product_id) as distinct_sku_count, ' .
            'COUNT(DISTINCT CASE WHEN products.id IS NULL OR products.product_cost IS NULL THEN manage_stocks.product_id END) as distinct_missing_cost_count'
        )->first();

        $currencyId = Setting::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('key', 'currency')
            ->value('value');

        $currencySymbol = $currencyId
            ? (string) (Currency::whereKey($currencyId)->value('symbol') ?? '')
            : '';

        return [
            'as_of' => now()->toIso8601String(),
            'currency_symbol' => $currencySymbol,
            'can_view_cost' => true,
            'all_warehouses_total_cost' => round($allTotalCost, 2),
            'all_warehouses_total_quantity' => $allTotalQuantity,
            'all_warehouses_sku_count' => (int) ($distinctStats->distinct_sku_count ?? 0),
            'missing_cost_count' => (int) ($distinctStats->distinct_missing_cost_count ?? 0),
            'warehouse_count' => count($warehouses),
            'warehouses' => $warehouses,
        ];
    }

    private function emptyPayload(): array
    {
        return [
            'as_of' => now()->toIso8601String(),
            'currency_symbol' => '',
            'can_view_cost' => true,
            'all_warehouses_total_cost' => 0.0,
            'all_warehouses_total_quantity' => 0.0,
            'all_warehouses_sku_count' => 0,
            'missing_cost_count' => 0,
            'warehouse_count' => 0,
            'warehouses' => [],
        ];
    }
}
