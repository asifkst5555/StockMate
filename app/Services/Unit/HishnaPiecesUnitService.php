<?php

namespace App\Services\Unit;

use App\Models\BaseUnit;
use App\Models\MainProduct;
use App\Models\Product;
use App\Models\Store;
use App\Models\Unit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class HishnaPiecesUnitService
{
    /**
     * Store ID => tenant_id map for the two target stores ONLY.
     */
    public const TARGET_STORES = [
        1062 => '7b5237f6-b0b5-4f2b-a554-59a772aeefca',
        1063 => '05322b3a-3170-45e2-9ac7-c56ca23ab23f',
    ];

    public const TARGET_STORE_IDS = [1062, 1063];

    public const TARGET_TENANT_IDS = [
        '7b5237f6-b0b5-4f2b-a554-59a772aeefca',
        '05322b3a-3170-45e2-9ac7-c56ca23ab23f',
    ];

    public static function isTargetStoreId($storeId): bool
    {
        if ($storeId === null || $storeId === '') {
            return false;
        }

        return in_array((int) $storeId, self::TARGET_STORE_IDS, true);
    }

    public static function isTargetTenant(?string $tenantId): bool
    {
        if ($tenantId === null || $tenantId === '') {
            return false;
        }

        return in_array((string) $tenantId, self::TARGET_TENANT_IDS, true);
    }

    public static function isTargetStoreOrTenant($storeId = null, ?string $tenantId = null): bool
    {
        return self::isTargetStoreId($storeId) || self::isTargetTenant($tenantId);
    }

    /**
     * Resolve the target Store models strictly scoped to Store IDs 1062 and 1063
     * and their authoritative tenant IDs.
     */
    public function resolveTargetStores(): Collection
    {
        return Store::query()
            ->where(function ($query) {
                $query->whereIn('id', self::TARGET_STORE_IDS)
                    ->orWhereIn('tenant_id', self::TARGET_TENANT_IDS);
            })
            ->orderBy('id')
            ->get()
            ->filter(function (Store $store) {
                if (isset(self::TARGET_STORES[(int) $store->id])) {
                    return (string) $store->tenant_id === self::TARGET_STORES[(int) $store->id];
                }

                return self::isTargetTenant($store->tenant_id);
            })
            ->values();
    }

    /**
     * Find (or create if missing) the canonical Piece (pc) Unit & BaseUnit for a target tenant.
     *
     * @return array{unit: Unit, unit_id: int, base_unit_id: int}
     */
    public function resolveCanonicalPieceUnit(string $tenantId): array
    {
        $units = Unit::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->orderBy('id')
            ->get();

        $unit = $units->first(function (Unit $u) {
            return strtolower(trim((string) $u->short_name)) === 'pc'
                && in_array(strtolower(trim((string) $u->name)), ['piece', 'pieces'], true);
        });

        if (! $unit) {
            $unit = $units->first(function (Unit $u) {
                $short = strtolower(trim((string) $u->short_name));
                $name = strtolower(trim((string) $u->name));

                return in_array($short, ['pc', 'pcs'], true)
                    || in_array($name, ['piece', 'pieces', 'pc', 'pcs'], true);
            });
        }

        $baseUnits = BaseUnit::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->orderBy('id')
            ->get();

        $baseUnit = $baseUnits->first(function (BaseUnit $b) {
            return in_array(strtolower(trim((string) $b->name)), ['piece', 'pieces', 'pc', 'pcs'], true);
        });

        if (! $baseUnit) {
            $baseUnit = new BaseUnit();
            $baseUnit->name = 'piece';
            $baseUnit->tenant_id = $tenantId;
            $baseUnit->is_default = true;
            $baseUnit->save();
        }

        if (! $unit) {
            $unit = new Unit();
            $unit->name = 'Piece';
            $unit->short_name = 'pc';
            $unit->base_unit = (int) $baseUnit->id;
            $unit->tenant_id = $tenantId;
            $unit->is_default = true;
            $unit->save();
        }

        $baseUnitId = (int) ($unit->base_unit ?: $baseUnit->id);

        return [
            'unit' => $unit,
            'unit_id' => (int) $unit->id,
            'base_unit_id' => $baseUnitId,
        ];
    }

    /**
     * Standardize all existing MainProduct and Product rows for a single target store
     * to its canonical Piece (pc) unit ID without touching any other store/tenant,
     * stock, prices, SKUs, barcodes, or historical sale_items.
     */
    public function standardizeStoreProducts(Store $store, bool $dryRun = false): array
    {
        if (! self::isTargetStoreOrTenant($store->id, $store->tenant_id)) {
            throw new \InvalidArgumentException("Refusing to modify non-target store {$store->id} ({$store->tenant_id}).");
        }

        $tenantId = (string) $store->tenant_id;
        $canonical = $this->resolveCanonicalPieceUnit($tenantId);
        $unitIdStr = (string) $canonical['unit_id'];

        $mainProductsQuery = MainProduct::withoutGlobalScopes()->where('tenant_id', $tenantId);
        $mainProductsTotal = (clone $mainProductsQuery)->count();
        $mainProductsToUpdateQuery = (clone $mainProductsQuery)->where(function ($q) use ($unitIdStr) {
            $q->whereNull('product_unit')
                ->orWhere('product_unit', '!=', $unitIdStr);
        });
        $mainProductsToUpdate = (clone $mainProductsToUpdateQuery)->count();

        $productsQuery = Product::withoutGlobalScopes()->where('tenant_id', $tenantId);
        $productsTotal = (clone $productsQuery)->count();
        $productsToUpdateQuery = (clone $productsQuery)->where(function ($q) use ($unitIdStr) {
            $q->whereNull('product_unit')
                ->orWhere('product_unit', '!=', $unitIdStr)
                ->orWhereNull('sale_unit')
                ->orWhere('sale_unit', '!=', $unitIdStr)
                ->orWhereNull('purchase_unit')
                ->orWhere('purchase_unit', '!=', $unitIdStr);
        });
        $productsToUpdate = (clone $productsToUpdateQuery)->count();

        $mainProductsUpdated = 0;
        $productsUpdated = 0;

        if (! $dryRun && ($mainProductsToUpdate > 0 || $productsToUpdate > 0)) {
            DB::transaction(function () use (
                $mainProductsToUpdateQuery,
                $productsToUpdateQuery,
                $unitIdStr,
                &$mainProductsUpdated,
                &$productsUpdated
            ) {
                $mainProductsUpdated = $mainProductsToUpdateQuery->update([
                    'product_unit' => $unitIdStr,
                ]);

                $productsUpdated = $productsToUpdateQuery->update([
                    'product_unit' => $unitIdStr,
                    'sale_unit' => $unitIdStr,
                    'purchase_unit' => $unitIdStr,
                ]);
            });
        }

        return [
            'store_id' => (int) $store->id,
            'store_name' => (string) $store->name,
            'tenant_id' => $tenantId,
            'canonical_unit_id' => $canonical['unit_id'],
            'canonical_unit_name' => (string) $canonical['unit']->name,
            'canonical_unit_short_name' => (string) $canonical['unit']->short_name,
            'canonical_base_unit_id' => $canonical['base_unit_id'],
            'main_products_total' => $mainProductsTotal,
            'main_products_needing_update' => $mainProductsToUpdate,
            'main_products_updated' => $dryRun ? 0 : $mainProductsUpdated,
            'products_total' => $productsTotal,
            'products_needing_update' => $productsToUpdate,
            'products_updated' => $dryRun ? 0 : $productsUpdated,
            'dry_run' => $dryRun,
        ];
    }

    /**
     * Enforce canonical Piece unit on product payload array for target tenants only.
     */
    public function enforcePiecesOnProductInput(array $input, ?string $tenantId): array
    {
        if (! self::isTargetTenant($tenantId)) {
            return $input;
        }

        $canonical = $this->resolveCanonicalPieceUnit($tenantId);
        $unitIdStr = (string) $canonical['unit_id'];

        $input['product_unit'] = $unitIdStr;
        $input['sale_unit'] = $unitIdStr;
        $input['purchase_unit'] = $unitIdStr;

        if (! empty($input['variation_data']) && is_array($input['variation_data'])) {
            foreach ($input['variation_data'] as $key => $variation) {
                if (is_array($variation)) {
                    $input['variation_data'][$key]['product_unit'] = $unitIdStr;
                    $input['variation_data'][$key]['sale_unit'] = $unitIdStr;
                    $input['variation_data'][$key]['purchase_unit'] = $unitIdStr;
                }
            }
        }

        return $input;
    }
}
