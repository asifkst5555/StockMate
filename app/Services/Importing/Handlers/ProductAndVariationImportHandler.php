<?php

namespace App\Services\Importing\Handlers;

use App\Models\Brand;
use App\Models\ImportJob;
use App\Models\MainProduct;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Store;
use App\Models\Unit;
use App\Models\Variation;
use App\Models\VariationProduct;
use App\Models\VariationType;
use App\Services\Importing\ImportLineageService;
use App\Services\Importing\ImportModuleRegistry;

class ProductAndVariationImportHandler
{
    public function __construct(private ImportLineageService $lineageService)
    {
    }

    public function validateRow(array $row, string $module): void
    {
        if (empty($row['name'])) {
            throw new \InvalidArgumentException('Product name is required.');
        }

        foreach (['product_cost', 'product_price', 'showroom_price', 'wholesale_price'] as $priceField) {
            if (isset($row[$priceField]) && $row[$priceField] !== '' && $row[$priceField] !== null) {
                if (! is_numeric($row[$priceField]) || (float) $row[$priceField] < 0) {
                    throw new \InvalidArgumentException("Field {$priceField} must be a non-negative number.");
                }
            }
        }
    }

    public function processRow(array $row, ImportJob $job, Store $store, string $duplicateStrategy): string
    {
        $this->validateRow($row, $job->module);

        $tenantId = (string) $job->tenant_id;
        $name = trim((string) $row['name']);
        $skuCode = ! empty($row['code']) ? trim((string) $row['code']) : null;
        $variationName = ! empty($row['variation_name']) ? trim((string) $row['variation_name']) : null;
        $variationTypeName = ! empty($row['variation_type']) ? trim((string) $row['variation_type']) : null;
        $isVariation = $job->module === 'variations' || ($variationName !== null && $variationTypeName !== null);

        $existing = null;
        if ($skuCode) {
            $existing = Product::withoutGlobalScope('tenant')
                ->where('tenant_id', $tenantId)
                ->where('code', $skuCode)
                ->first();
        }
        if (! $existing && ! $isVariation) {
            $existing = Product::withoutGlobalScope('tenant')
                ->where('tenant_id', $tenantId)
                ->where('name', $name)
                ->first();
        }

        if ($existing) {
            if ($duplicateStrategy === ImportModuleRegistry::DUPLICATE_REJECT) {
                throw new \InvalidArgumentException("Duplicate product/SKU: " . ($skuCode ?: $name));
            }
            if ($duplicateStrategy === ImportModuleRegistry::DUPLICATE_SKIP) {
                return 'skipped';
            }

            // update_existing or upsert: preserve existing images & SKU code when omitted
            $beforeSnapshot = [
                'name' => $existing->name,
                'code' => $existing->code,
                'product_cost' => (float) $existing->product_cost,
                'product_price' => (float) $existing->product_price,
                'showroom_price' => $existing->showroom_price !== null ? (float) $existing->showroom_price : null,
                'wholesale_price' => $existing->wholesale_price !== null ? (float) $existing->wholesale_price : null,
            ];

            $updates = [];
            foreach (['product_cost', 'product_price', 'showroom_price', 'wholesale_price'] as $priceField) {
                if (array_key_exists($priceField, $row) && $row[$priceField] !== '' && $row[$priceField] !== null) {
                    $updates[$priceField] = (float) $row[$priceField];
                }
            }
            if (! empty($updates)) {
                $existing->update($updates);
            }

            $fresh = $existing->fresh();
            $afterSnapshot = [
                'name' => $fresh->name,
                'code' => $fresh->code,
                'product_cost' => (float) $fresh->product_cost,
                'product_price' => (float) $fresh->product_price,
                'showroom_price' => $fresh->showroom_price !== null ? (float) $fresh->showroom_price : null,
                'wholesale_price' => $fresh->wholesale_price !== null ? (float) $fresh->wholesale_price : null,
            ];

            $this->lineageService->recordUpdated($job, Product::class, $existing->id, $beforeSnapshot, $afterSnapshot);

            return 'updated';
        }

        if ($duplicateStrategy === ImportModuleRegistry::DUPLICATE_UPDATE) {
            throw new \InvalidArgumentException("Product/SKU not found for update_existing: " . ($skuCode ?: $name));
        }

        $categoryId = $this->resolveCategoryId($row['category'] ?? 'General', $tenantId);
        $brandId = $this->resolveBrandId($row['brand'] ?? 'General', $tenantId);
        $unitId = $this->resolveUnitId($row['unit'] ?? 'Piece', $tenantId);

        $generatedCode = $skuCode ?: ('SKU-' . strtoupper(substr(md5($tenantId . '|' . $name . '|' . microtime(true)), 0, 8)));

        $mainProduct = null;
        if ($isVariation) {
            $mainProduct = MainProduct::withoutGlobalScope('tenant')
                ->where('tenant_id', $tenantId)
                ->where('name', $name)
                ->where('product_type', MainProduct::VARIATION_PRODUCT)
                ->first();
        }
        if (! $mainProduct) {
            $mainProduct = MainProduct::create([
                'tenant_id' => $tenantId,
                'name' => $name,
                'code' => $row['product_code'] ?? $generatedCode,
                'product_unit' => $unitId,
                'product_type' => $isVariation ? MainProduct::VARIATION_PRODUCT : MainProduct::SINGLE_PRODUCT,
            ]);
        }

        $productCost = isset($row['product_cost']) && $row['product_cost'] !== '' && $row['product_cost'] !== null
            ? (float) $row['product_cost']
            : 0.0;
        $productPrice = isset($row['product_price']) && $row['product_price'] !== '' && $row['product_price'] !== null
            ? (float) $row['product_price']
            : 0.0;
        $showroomPrice = isset($row['showroom_price']) && $row['showroom_price'] !== '' && $row['showroom_price'] !== null
            ? (float) $row['showroom_price']
            : null;
        $wholesalePrice = isset($row['wholesale_price']) && $row['wholesale_price'] !== '' && $row['wholesale_price'] !== null
            ? (float) $row['wholesale_price']
            : null;

        $product = Product::create([
            'tenant_id' => $tenantId,
            'main_product_id' => $mainProduct->id,
            'name' => $name,
            'code' => $generatedCode,
            'product_code' => $mainProduct->code,
            'product_category_id' => $categoryId,
            'brand_id' => $brandId,
            'barcode_symbol' => Product::CODE128,
            'product_cost' => $productCost,
            'product_price' => $productPrice,
            'showroom_price' => $showroomPrice,
            'wholesale_price' => $wholesalePrice,
            'product_unit' => $unitId,
            'sale_unit' => $unitId,
            'purchase_unit' => $unitId,
            'tax_type' => 1,
        ]);

        if ($isVariation && $variationName && $variationTypeName) {
            $variation = Variation::withoutGlobalScope('tenant')
                ->firstOrCreate(['name' => $variationName, 'tenant_id' => $tenantId]);
            $variationType = VariationType::firstOrCreate([
                'name' => $variationTypeName,
                'variation_id' => $variation->id,
            ]);
            VariationProduct::create([
                'main_product_id' => $mainProduct->id,
                'product_id' => $product->id,
                'variation_id' => $variation->id,
                'variation_type_id' => $variationType->id,
            ]);
        }

        $this->lineageService->recordCreated($job, Product::class, $product->id, [
            'name' => $product->name,
            'code' => $product->code,
            'product_cost' => (float) $product->product_cost,
            'product_price' => (float) $product->product_price,
            'showroom_price' => $product->showroom_price !== null ? (float) $product->showroom_price : null,
            'wholesale_price' => $product->wholesale_price !== null ? (float) $product->wholesale_price : null,
        ]);

        return 'created';
    }

    private function resolveCategoryId(string $name, string $tenantId): int
    {
        $cat = ProductCategory::withoutGlobalScope('tenant')
            ->where('tenant_id', $tenantId)
            ->where('name', trim($name))
            ->first();
        if (! $cat) {
            $cat = ProductCategory::create(['name' => trim($name), 'tenant_id' => $tenantId]);
        }

        return (int) $cat->id;
    }

    private function resolveBrandId(string $name, string $tenantId): int
    {
        $brand = Brand::withoutGlobalScope('tenant')
            ->where('tenant_id', $tenantId)
            ->where('name', trim($name))
            ->first();
        if (! $brand) {
            $brand = Brand::create(['name' => trim($name), 'tenant_id' => $tenantId]);
        }

        return (int) $brand->id;
    }

    private function resolveUnitId(string $name, string $tenantId): int
    {
        $unit = Unit::withoutGlobalScope('tenant')
            ->where('tenant_id', $tenantId)
            ->where('name', trim($name))
            ->first();
        if (! $unit) {
            $unit = Unit::create([
                'name' => trim($name),
                'short_name' => strtolower(substr(trim($name), 0, 5)),
                'base_unit' => 1,
                'tenant_id' => $tenantId,
            ]);
        }

        return (int) $unit->id;
    }
}
