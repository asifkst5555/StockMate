<?php

namespace App\Services;

use App\Models\AdjustmentItem;
use App\Models\ManageStock;
use App\Models\Product;
use App\Models\Warehouse;
use App\Repositories\AdjustmentRepository;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Normalizer;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

class WarehouseStockImportService
{
    private const NON_STOCK_ITEMS = [
        'ডেলিভারি চার্জ',
        'ডিসকাউন্ট',
    ];

    public function __construct(
        private AdjustmentRepository $adjustmentRepository,
        private StockMovementService $stockMovementService
    ) {
    }

    public function preview(
        UploadedFile|string $fileOrPath,
        string $tenantId,
        int $homeWarehouseId,
        int $restaurantWarehouseId
    ): array {
        $homeWh = Warehouse::withoutGlobalScope('tenant')
            ->where('id', $homeWarehouseId)
            ->where('tenant_id', $tenantId)
            ->first();
        $restWh = Warehouse::withoutGlobalScope('tenant')
            ->where('id', $restaurantWarehouseId)
            ->where('tenant_id', $tenantId)
            ->first();

        if (! $homeWh || ! $restWh) {
            throw new UnprocessableEntityHttpException('Authorized Home and Restaurant warehouses are required for this store.');
        }

        $path = $fileOrPath instanceof UploadedFile ? $fileOrPath->getRealPath() : $fileOrPath;
        $spreadsheet = IOFactory::load($path);
        $sheet = $spreadsheet->getSheetByName('Master List') ?? $spreadsheet->getActiveSheet();
        $rows = $sheet->toArray(null, true, true, false);

        if (count($rows) < 2) {
            throw new UnprocessableEntityHttpException('Workbook contains no data rows.');
        }

        $headers = array_map(fn ($h) => $this->normalizeText((string) $h), $rows[0]);
        $colIdx = $this->resolveColumns($headers);

        $products = Product::withoutGlobalScope('tenant')
            ->with(['mainProduct', 'variationProduct.variationType'])
            ->where('tenant_id', $tenantId)
            ->get();

        $bySku = [];
        $byNormName = [];
        $singleByBaseName = [];
        foreach ($products as $p) {
            if (! empty($p->code)) {
                $bySku[strtoupper(trim((string) $p->code))] = $p;
            }
            $norm = $this->normalizeText((string) $p->name);
            $byNormName[$norm][] = $p;
            if ((int) ($p->mainProduct?->product_type ?? 1) === 1) {
                $base = $this->stripTrailingWeight($norm);
                $singleByBaseName[$base][] = $p;
            }
        }

        $stocks = ManageStock::withoutGlobalScope('tenant')
            ->whereIn('warehouse_id', [$homeWarehouseId, $restaurantWarehouseId])
            ->whereIn('product_id', $products->pluck('id')->all())
            ->get()
            ->groupBy('product_id');

        $previewRows = [];
        $excludedNonStock = [];
        $matchedCount = 0;
        $unmatchedCount = 0;
        $ambiguousCount = 0;
        $homeDiffCount = 0;
        $restDiffCount = 0;

        for ($i = 1; $i < count($rows); $i++) {
            $r = $rows[$i];
            $itemName = trim((string) ($r[$colIdx['name']] ?? ''));
            if ($itemName === '') {
                continue;
            }

            $normName = $this->normalizeText($itemName);
            $rawHome = $r[$colIdx['home']] ?? null;
            $rawRest = $r[$colIdx['restaurant']] ?? null;
            $rawTotal = $colIdx['total'] !== null ? ($r[$colIdx['total']] ?? null) : null;
            $rawSku = $colIdx['sku'] !== null ? trim((string) ($r[$colIdx['sku']] ?? '')) : '';

            if (in_array($normName, self::NON_STOCK_ITEMS, true) || ($rawHome === null && $rawRest === null)) {
                $excludedNonStock[] = [
                    'excel_row' => $i + 1,
                    'excel_item_name' => $itemName,
                    'reason' => 'Non-stock accounting/service row',
                ];
                continue;
            }

            $excelHome = (float) ($rawHome ?? 0);
            $excelRest = (float) ($rawRest ?? 0);
            $excelTotal = $rawTotal !== null ? (float) $rawTotal : ($excelHome + $excelRest);
            $totalValid = abs(($excelHome + $excelRest) - $excelTotal) < 0.0001;

            [$matchedProduct, $confidence, $status] = $this->matchProduct(
                $rawSku,
                $normName,
                $bySku,
                $byNormName,
                $singleByBaseName
            );

            $dbHome = 0.0;
            $dbRest = 0.0;
            if ($matchedProduct) {
                $matchedCount++;
                $pStocks = $stocks->get($matchedProduct->id, collect());
                $dbHome = (float) ($pStocks->firstWhere('warehouse_id', $homeWarehouseId)?->quantity ?? 0);
                $dbRest = (float) ($pStocks->firstWhere('warehouse_id', $restaurantWarehouseId)?->quantity ?? 0);
                if (abs($excelHome - $dbHome) > 0.0001) {
                    $homeDiffCount++;
                }
                if (abs($excelRest - $dbRest) > 0.0001) {
                    $restDiffCount++;
                }
            } elseif ($status === 'AMBIGUOUS') {
                $ambiguousCount++;
            } else {
                $unmatchedCount++;
            }

            $previewRows[] = [
                'excel_row' => $i + 1,
                'excel_item_name' => $itemName,
                'product_id' => $matchedProduct?->id,
                'sku' => $matchedProduct?->code,
                'variation' => $matchedProduct?->variationProduct?->variationType?->name ?? '-',
                'excel_home_stock' => $excelHome,
                'db_home_stock' => $matchedProduct ? $dbHome : null,
                'home_diff' => $matchedProduct ? ($excelHome - $dbHome) : null,
                'excel_restaurant_stock' => $excelRest,
                'db_restaurant_stock' => $matchedProduct ? $dbRest : null,
                'restaurant_diff' => $matchedProduct ? ($excelRest - $dbRest) : null,
                'total_validation_ok' => $totalValid,
                'match_confidence' => $confidence,
                'status' => $status,
            ];
        }

        return [
            'home_warehouse_id' => $homeWarehouseId,
            'restaurant_warehouse_id' => $restaurantWarehouseId,
            'summary' => [
                'total_product_rows' => count($previewRows),
                'matched' => $matchedCount,
                'unmatched' => $unmatchedCount,
                'ambiguous' => $ambiguousCount,
                'excluded_non_stock' => count($excludedNonStock),
                'home_diff_count' => $homeDiffCount,
                'restaurant_diff_count' => $restDiffCount,
            ],
            'excluded_non_stock' => $excludedNonStock,
            'rows' => $previewRows,
        ];
    }

    public function applyConfirmedAdjustments(
        string $tenantId,
        int $warehouseId,
        array $items,
        bool $confirmed
    ): ?array {
        if (! $confirmed) {
            throw new UnprocessableEntityHttpException('Explicit confirmation is required before applying warehouse stock adjustments.');
        }

        $warehouse = Warehouse::withoutGlobalScope('tenant')
            ->where('id', $warehouseId)
            ->where('tenant_id', $tenantId)
            ->first();
        if (! $warehouse) {
            throw new UnprocessableEntityHttpException('Selected warehouse does not belong to the active store.');
        }

        $seenProductIds = [];
        $pairs = [];
        $normalizedItems = [];
        foreach ($items as $item) {
            $productId = (int) ($item['product_id'] ?? 0);
            $targetQty = (float) ($item['target_quantity'] ?? 0);
            if ($productId <= 0 || $targetQty < 0) {
                continue;
            }
            if (isset($seenProductIds[$productId])) {
                throw new UnprocessableEntityHttpException("Duplicate product_id {$productId} in warehouse stock import.");
            }
            $seenProductIds[$productId] = true;
            $pairs[] = ['warehouse_id' => $warehouseId, 'product_id' => $productId];
            $normalizedItems[] = [
                'product_id' => $productId,
                'target_quantity' => $targetQty,
                'has_expected' => array_key_exists('expected_current_quantity', $item) && $item['expected_current_quantity'] !== null,
                'expected_current_quantity' => array_key_exists('expected_current_quantity', $item) && $item['expected_current_quantity'] !== null
                    ? (float) $item['expected_current_quantity']
                    : null,
            ];
        }

        if (empty($normalizedItems)) {
            return null;
        }

        return DB::transaction(function () use ($warehouseId, $pairs, $normalizedItems) {
            $this->stockMovementService->lockStockRows($pairs);

            $adjustmentItems = [];
            foreach ($normalizedItems as $item) {
                $productId = $item['product_id'];
                $targetQty = $item['target_quantity'];
                $currentQty = (float) (ManageStock::withoutGlobalScope('tenant')
                    ->where('warehouse_id', $warehouseId)
                    ->where('product_id', $productId)
                    ->value('quantity') ?? 0);

                if ($item['has_expected'] && abs($item['expected_current_quantity'] - $currentQty) >= 0.0001) {
                    throw new ConflictHttpException(
                        "Stale preview detected for product_id {$productId}: expected current stock {$item['expected_current_quantity']}, actual locked stock {$currentQty}."
                    );
                }

                $delta = $targetQty - $currentQty;
                if (abs($delta) < 0.0001) {
                    continue;
                }

                $adjustmentItems[] = [
                    'product_id' => $productId,
                    'quantity' => abs($delta),
                    'method_type' => $delta > 0 ? AdjustmentItem::METHOD_ADDITION : AdjustmentItem::METHOD_SUBTRACTION,
                ];
            }

            if (empty($adjustmentItems)) {
                return null;
            }

            $adjustment = $this->adjustmentRepository->storeAdjustment([
                'warehouse_id' => $warehouseId,
                'date' => date('Y/m/d'),
                'adjustment_items' => $adjustmentItems,
            ]);

            return [
                'adjustment_id' => $adjustment->id,
                'reference_code' => $adjustment->reference_code,
                'warehouse_id' => $warehouseId,
                'items_adjusted' => count($adjustmentItems),
            ];
        });
    }

    private function resolveColumns(array $headers): array
    {
        $find = function (array $candidates) use ($headers) {
            foreach ($headers as $idx => $h) {
                $low = mb_strtolower($h);
                foreach ($candidates as $c) {
                    if ($low === mb_strtolower($c)) {
                        return $idx;
                    }
                }
            }
            return null;
        };

        $name = $find(['Item Name', 'Name', 'Product Name']);
        $home = $find(['Stock @ Home', 'Home Stock', 'Home']);
        $rest = $find(['Stock @ Resturant', 'Stock @ Restaurant', 'Restaurant Stock', 'Restaurant']);
        if ($name === null || $home === null || $rest === null) {
            throw new UnprocessableEntityHttpException('Missing required columns (Item Name, Stock @ Home, Stock @ Resturant).');
        }

        return [
            'name' => $name,
            'home' => $home,
            'restaurant' => $rest,
            'total' => $find(['TOTAL STOCK', 'Total Stock']),
            'sku' => $find(['SKU', 'Code', 'Product Code']),
        ];
    }

    private function matchProduct(
        string $rawSku,
        string $normName,
        array $bySku,
        array $byNormName,
        array $singleByBaseName
    ): array {
        if ($rawSku !== '') {
            $skuKey = strtoupper($rawSku);
            if (isset($bySku[$skuKey])) {
                return [$bySku[$skuKey], 'SKU_EXACT', 'MATCHED'];
            }
        }

        $exact = $byNormName[$normName] ?? [];
        if (count($exact) === 1) {
            return [$exact[0], 'EXACT_NORMALIZED_NAME', 'MATCHED'];
        }
        if (count($exact) > 1) {
            return [null, 'AMBIGUOUS_NAME', 'AMBIGUOUS'];
        }

        $base = $this->stripTrailingWeight($normName);
        if ($base !== $normName) {
            $baseCands = $singleByBaseName[$base] ?? [];
            if (count($baseCands) === 1) {
                return [$baseCands[0], 'SINGLE_BASE_NAME', 'MATCHED'];
            }
            if (count($baseCands) > 1) {
                return [null, 'AMBIGUOUS_BASE_NAME', 'AMBIGUOUS'];
            }
        }

        return [null, 'NO_MATCH', 'UNMATCHED'];
    }

    private function normalizeText(string $value): string
    {
        if (class_exists(Normalizer::class)) {
            $value = Normalizer::normalize($value, Normalizer::FORM_C) ?: $value;
        }
        $value = str_replace(['(', ')'], ' ', $value);
        return trim((string) preg_replace('/\s+/u', ' ', $value));
    }

    private function stripTrailingWeight(string $norm): string
    {
        return trim((string) preg_replace('/\s+\d+\s*(?:গ্রাম|মিঃলিঃ|কেজি|লিটার|g|kg|ml|l)$/u', '', $norm));
    }
}
