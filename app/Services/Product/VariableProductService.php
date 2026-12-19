<?php

namespace App\Services\Product;

use App\Models\AdjustmentItem;
use App\Models\HoldItem;
use App\Models\MainProduct;
use App\Models\Product;
use App\Models\PurchaseItem;
use App\Models\PurchaseReturnItem;
use App\Models\QuotationItem;
use App\Models\SaleItem;
use App\Models\SaleReturnItem;
use App\Models\StockMovement;
use App\Models\TransferItem;
use App\Models\User;
use App\Models\Variation;
use App\Models\VariationProduct;
use App\Models\VariationType;
use App\Repositories\ProductRepository;
use App\Services\Media\ImageProcessingService;
use App\Services\Subscription\SubscriptionQuotaService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class VariableProductService
{
    public function getConversionPreview(MainProduct $mainProduct, ?User $user = null): array
    {
        $mainProduct->loadMissing([
            'media',
            'products.media',
            'products.stocks.warehouse',
            'products.variationProduct.variationType',
        ]);

        /** @var Product|null $originalProduct */
        $originalProduct = $mainProduct->products->first();
        if (! $originalProduct) {
            throw ValidationException::withMessages([
                'main_product' => ['No base product record found for this product.'],
            ]);
        }

        $canViewCost = Product::canViewProductCost($user);
        $warehouses = $originalProduct->stocks->map(function ($stock) {
            return [
                'warehouse_id' => $stock->warehouse_id,
                'warehouse_name' => $stock->warehouse?->name ?? ('Warehouse #' . $stock->warehouse_id),
                'quantity' => (float) $stock->quantity,
            ];
        })->values();

        $totalStock = (float) $warehouses->sum('quantity');

        $historyCounts = [
            'sales' => SaleItem::where('product_id', $originalProduct->id)->count(),
            'purchases' => PurchaseItem::where('product_id', $originalProduct->id)
                ->whereHas('purchase', fn ($q) => $q->withoutGlobalScope('tenant')->whereNotNull('purchases.tenant_id')->where('purchases.tenant_id', $originalProduct->tenant_id))
                ->count(),
            'sale_returns' => SaleReturnItem::where('product_id', $originalProduct->id)->count(),
            'purchase_returns' => PurchaseReturnItem::where('product_id', $originalProduct->id)->count(),
            'stock_movements' => StockMovement::where('product_id', $originalProduct->id)->count(),
            'adjustments' => AdjustmentItem::where('product_id', $originalProduct->id)->count(),
            'transfers' => TransferItem::where('product_id', $originalProduct->id)->count(),
            'quotations' => QuotationItem::where('product_id', $originalProduct->id)->count(),
            'holds' => HoldItem::where('product_id', $originalProduct->id)->count(),
        ];

        $imageUrls = $originalProduct->image_url['imageUrls'] ?? ($mainProduct->image_url['imageUrls'] ?? []);

        return [
            'main_product_id' => $mainProduct->id,
            'name' => $mainProduct->name,
            'product_type' => (int) $mainProduct->product_type,
            'can_convert' => (int) $mainProduct->product_type === MainProduct::SINGLE_PRODUCT,
            'original_product' => [
                'id' => $originalProduct->id,
                'code' => $originalProduct->code,
                'product_code' => $originalProduct->product_code,
                'product_cost' => $canViewCost ? $originalProduct->product_cost : null,
                'product_price' => $originalProduct->product_price,
                'showroom_price' => $originalProduct->showroom_price,
                'wholesale_price' => $originalProduct->wholesale_price,
                'pack_size' => $originalProduct->pack_size,
                'pack_size_unit' => $originalProduct->pack_size_unit,
                'image_url' => $imageUrls[0] ?? null,
                'total_stock' => $totalStock,
                'warehouses' => $warehouses,
            ],
            'history_counts' => $historyCounts,
        ];
    }

    public function convertSingleToVariable(MainProduct $mainProduct, array $payload, ?User $user = null): MainProduct
    {
        $newVariations = array_values($payload['new_variations'] ?? []);
        $existingVariationName = trim((string) ($payload['existing_variation_name'] ?? ''));

        if ($existingVariationName === '') {
            throw ValidationException::withMessages([
                'existing_variation_name' => ['Variation name for the existing product is required.'],
            ]);
        }

        $canEditCost = Product::canViewProductCost($user);
        if (! $canEditCost) {
            foreach ($newVariations as $idx => $item) {
                if (array_key_exists('product_cost', $item) && $item['product_cost'] !== null && $item['product_cost'] !== '') {
                    throw ValidationException::withMessages([
                        "new_variations.{$idx}.product_cost" => ['You do not have permission to set product cost.'],
                    ]);
                }
            }
        }

        return DB::transaction(function () use ($mainProduct, $existingVariationName, $newVariations, $payload, $user, $canEditCost) {
            /** @var MainProduct $lockedMain */
            $lockedMain = MainProduct::whereKey($mainProduct->id)->lockForUpdate()->firstOrFail();

            if ((int) $lockedMain->product_type !== MainProduct::SINGLE_PRODUCT) {
                throw ValidationException::withMessages([
                    'main_product' => ['This product has already been converted to a variable product.'],
                ]);
            }

            /** @var Product|null $originalProduct */
            $originalProduct = Product::where('main_product_id', $lockedMain->id)
                ->lockForUpdate()
                ->first();

            if (! $originalProduct) {
                throw ValidationException::withMessages([
                    'main_product' => ['No base product record found for conversion.'],
                ]);
            }

            $tenantId = $user?->tenant_id ?? $lockedMain->tenant_id;
            $this->validateBatchUniqueness($newVariations, $tenantId, [
                strtolower(trim((string) $originalProduct->code)),
            ], [
                strtolower(trim((string) $originalProduct->product_code)),
            ], 'new_variations');

            $preferredVariationId = isset($payload['variation_id']) ? (int) $payload['variation_id'] : null;

            [$variationId, $origTypeId] = $this->resolveVariationIds(
                $existingVariationName,
                null,
                $preferredVariationId,
                $tenantId,
                $preferredVariationId !== null
            );

            VariationProduct::firstOrCreate(
                [
                    'product_id' => $originalProduct->id,
                    'main_product_id' => $lockedMain->id,
                ],
                [
                    'variation_id' => $variationId,
                    'variation_type_id' => $origTypeId,
                    'tenant_id' => $tenantId,
                ]
            );

            $lockedMain->update([
                'product_type' => MainProduct::VARIATION_PRODUCT,
            ]);

            foreach ($newVariations as $item) {
                $this->createChildVariation(
                    $lockedMain,
                    $originalProduct,
                    $item,
                    $variationId,
                    $tenantId,
                    $canEditCost,
                    $user
                );
            }

            return $lockedMain->fresh([
                'media',
                'products.media',
                'products.productCategory',
                'products.brand',
                'products.stocks.warehouse',
                'products.variationProduct.variation',
                'products.variationProduct.variationType',
                'variations.variation_types',
                'variationTypes',
            ]);
        });
    }

    public function bulkAddVariations(MainProduct $mainProduct, array $variations, ?User $user = null): Collection
    {
        if ((int) $mainProduct->product_type !== MainProduct::VARIATION_PRODUCT) {
            throw ValidationException::withMessages([
                'main_product' => ['Bulk variations can only be added to variable products.'],
            ]);
        }

        $canEditCost = Product::canViewProductCost($user);
        if (! $canEditCost) {
            foreach ($variations as $idx => $item) {
                if (array_key_exists('product_cost', $item) && $item['product_cost'] !== null && $item['product_cost'] !== '') {
                    throw ValidationException::withMessages([
                        "variations.{$idx}.product_cost" => ['You do not have permission to set product cost.'],
                    ]);
                }
            }
        }

        return DB::transaction(function () use ($mainProduct, $variations, $user, $canEditCost) {
            /** @var MainProduct $lockedMain */
            $lockedMain = MainProduct::whereKey($mainProduct->id)->lockForUpdate()->firstOrFail();
            $tenantId = $user?->tenant_id ?? $lockedMain->tenant_id;

            $this->validateBatchUniqueness($variations, $tenantId, [], [], 'variations');

            $sibling = Product::with('variationProduct')
                ->where('main_product_id', $lockedMain->id)
                ->first();

            $preferredVariationId = $sibling?->variationProduct?->variation_id;

            $created = collect();
            foreach ($variations as $item) {
                $created->push(
                    $this->createChildVariation(
                        $lockedMain,
                        $sibling,
                        $item,
                        $preferredVariationId ? (int) $preferredVariationId : null,
                        $tenantId,
                        $canEditCost,
                        $user
                    )
                );
            }

            return $created;
        });
    }

    protected function createChildVariation(
        MainProduct $mainProduct,
        ?Product $template,
        array $item,
        ?int $preferredVariationId,
        $tenantId,
        bool $canEditCost,
        ?User $user = null
    ): Product {
        if ($user) {
            app(SubscriptionQuotaService::class)->assertCanCreate(
                $user,
                SubscriptionQuotaService::RESOURCE_PRODUCTS
            );
        }

        $variationName = trim((string) ($item['variation_name'] ?? ''));
        [$variationId, $variationTypeId] = $this->resolveVariationIds(
            $variationName,
            isset($item['variation_type_id']) ? (int) $item['variation_type_id'] : null,
            $preferredVariationId,
            $tenantId
        );

        $sku = trim((string) ($item['code'] ?? ''));
        $barcode = trim((string) ($item['product_code'] ?? ''));
        if ($barcode === '') {
            $barcode = $sku;
        }

        $isActive = array_key_exists('is_active', $item)
            ? filter_var($item['is_active'], FILTER_VALIDATE_BOOLEAN)
            : true;

        $productData = [
            'tenant_id' => $tenantId,
            'main_product_id' => $mainProduct->id,
            'name' => $mainProduct->name,
            'code' => $sku,
            'product_code' => $barcode,
            'product_category_id' => $template?->product_category_id,
            'brand_id' => $template?->brand_id,
            'product_unit' => $template?->product_unit ?? $mainProduct->product_unit,
            'sale_unit' => $template?->sale_unit,
            'purchase_unit' => $template?->purchase_unit,
            'barcode_symbol' => $template?->barcode_symbol ?? Product::CODE128,
            'product_cost' => $canEditCost ? (float) ($item['product_cost'] ?? 0) : 0,
            'product_price' => (float) ($item['product_price'] ?? 0),
            'showroom_price' => isset($item['showroom_price']) && $item['showroom_price'] !== ''
                ? (float) $item['showroom_price']
                : null,
            'wholesale_price' => isset($item['wholesale_price']) && $item['wholesale_price'] !== ''
                ? (float) $item['wholesale_price']
                : null,
            'pack_size' => isset($item['pack_size']) && $item['pack_size'] !== ''
                ? (float) $item['pack_size']
                : null,
            'pack_size_unit' => isset($item['pack_size']) && $item['pack_size'] !== ''
                ? trim((string) ($item['pack_size_unit'] ?? 'g'))
                : null,
            'is_active' => $isActive,
            'archived_at' => $isActive ? null : now(),
        ];

        $product = app(ProductRepository::class)->storeProduct($productData);

        VariationProduct::create([
            'product_id' => $product->id,
            'variation_id' => $variationId,
            'variation_type_id' => $variationTypeId,
            'main_product_id' => $mainProduct->id,
            'tenant_id' => $tenantId,
        ]);

        if (! empty($item['image']) && $item['image'] instanceof UploadedFile) {
            app(ImageProcessingService::class)->attachToMediaCollection(
                $product,
                $item['image'],
                Product::PATH,
                config('app.media_disc')
            );
        }

        return $product->fresh([
            'media',
            'mainProduct.media',
            'stocks.warehouse',
            'variationProduct.variation',
            'variationProduct.variationType',
        ]);
    }

    protected function validateBatchUniqueness(
        array $rows,
        $tenantId,
        array $reservedCodes = [],
        array $reservedBarcodes = [],
        string $prefix = 'variations'
    ): void {
        $seenCodes = array_fill_keys(array_filter($reservedCodes), true);
        $seenBarcodes = array_fill_keys(array_filter($reservedBarcodes), true);
        $errors = [];

        foreach ($rows as $idx => $row) {
            $sku = trim((string) ($row['code'] ?? ''));
            if ($sku === '') {
                $errors["{$prefix}.{$idx}.code"][] = 'SKU is required.';
                continue;
            }

            $skuLower = strtolower($sku);
            if (isset($seenCodes[$skuLower])) {
                $errors["{$prefix}.{$idx}.code"][] = "Duplicate SKU '{$sku}' in request.";
            } else {
                $seenCodes[$skuLower] = true;
                $exists = Product::withoutGlobalScopes()
                    ->where('code', $sku)
                    ->when($tenantId, fn ($q) => $q->where('tenant_id', $tenantId), fn ($q) => $q->whereNull('tenant_id'))
                    ->exists();
                if ($exists) {
                    $errors["{$prefix}.{$idx}.code"][] = "SKU '{$sku}' is already in use.";
                }
            }

            $barcode = trim((string) ($row['product_code'] ?? ''));
            if ($barcode === '') {
                $barcode = $sku;
            }
            $bcLower = strtolower($barcode);
            if (isset($seenBarcodes[$bcLower])) {
                $errors["{$prefix}.{$idx}.product_code"][] = "Duplicate barcode '{$barcode}' in request.";
            } else {
                $seenBarcodes[$bcLower] = true;
                $existsBc = Product::withoutGlobalScopes()
                    ->where('product_code', $barcode)
                    ->when($tenantId, fn ($q) => $q->where('tenant_id', $tenantId), fn ($q) => $q->whereNull('tenant_id'))
                    ->exists();
                if ($existsBc) {
                    $errors["{$prefix}.{$idx}.product_code"][] = "Barcode '{$barcode}' is already in use.";
                }
            }
        }

        if (! empty($errors)) {
            throw ValidationException::withMessages($errors);
        }
    }

    public function resolveVariationIds(
        string $variationName,
        ?int $variationTypeId,
        ?int $preferredVariationId,
        $tenantId,
        bool $strictVariationId = false
    ): array {
        if ($variationTypeId) {
            $type = VariationType::find($variationTypeId);
            if ($type) {
                return [(int) $type->variation_id, (int) $type->id];
            }
        }

        $variation = null;
        if ($preferredVariationId) {
            $variation = Variation::withoutGlobalScopes()
                ->whereKey($preferredVariationId)
                ->when(
                    $tenantId,
                    fn ($q) => $q->where('tenant_id', $tenantId),
                    fn ($q) => $q->whereNull('tenant_id')
                )
                ->first();

            if ($strictVariationId && ! $variation) {
                throw ValidationException::withMessages([
                    'variation_id' => ['Invalid or unauthorized variation ID.'],
                ]);
            }
        }
        if (! $variation) {
            $variation = Variation::when(
                $tenantId,
                fn ($q) => $q->where('tenant_id', $tenantId),
                fn ($q) => $q->whereNull('tenant_id')
            )->first();
        }
        if (! $variation) {
            $variation = Variation::create([
                'name' => 'Variant',
                'tenant_id' => $tenantId,
            ]);
        }

        $cleanName = trim($variationName);
        $type = VariationType::where('variation_id', $variation->id)
            ->where('name', $cleanName)
            ->first();

        if (! $type) {
            $type = VariationType::create([
                'variation_id' => $variation->id,
                'name' => $cleanName,
            ]);
        }

        return [(int) $variation->id, (int) $type->id];
    }
}
