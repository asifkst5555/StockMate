<?php

namespace App\Models;

use App\Models\Contracts\JsonResourceful;
use App\Traits\HasJsonResourcefulData;
use App\Traits\Multitenantable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

/**
 * App\Models\Product
 *
 * @property int $id
 * @property string $name
 * @property string $code
 * @property string $product_code
 * @property int $product_category_id
 * @property int $brand_id
 * @property int $main_product_id
 * @property float $product_cost
 * @property float $product_price
 * @property string $product_unit
 * @property string|null $sale_unit
 * @property string|null $purchase_unit
 * @property int $warehouse_id
 * @property string|null $stock_alert
 * @property float|null $order_tax
 * @property string|null $tax_type
 * @property string|null $notes
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \App\Models\Brand|null $brand
 * @property-read \App\Models\MainProduct|null $mainProduct
 * @property-read string $image_url
 * @property-read \Spatie\MediaLibrary\MediaCollections\Models\Collections\MediaCollection|Media[] $media
 * @property-read int|null $media_count
 * @property-read \App\Models\ProductCategory|null $productCategory
 * @property-read \App\Models\Warehouse|null $warehouse
 *
 * @method static \Illuminate\Database\Eloquent\Builder|Product newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|Product newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|Product query()
 * @method static \Illuminate\Database\Eloquent\Builder|Product whereBrandId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Product whereMainProductId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Product whereCode($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Product whereProductCode($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Product whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Product whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Product whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Product whereNotes($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Product whereOrderTax($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Product whereProductCategoryId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Product whereProductCost($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Product whereProductPrice($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Product whereProductUnit($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Product wherePurchaseUnit($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Product whereSaleUnit($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Product whereStockAlert($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Product whereTaxType($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Product whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Product whereWarehouseId($value)
 *
 * @property-read string $barcode_image_url
 * @property int|null $barcode_symbol
 *
 * @method static \Illuminate\Database\Eloquent\Builder|Product whereBarcodeSymbol($value)
 *
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Models\Purchase[] $purchases
 * @property-read int|null $purchases_count
 * @property-read \App\Models\ManageStock|null $stock
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Models\ManageStock[] $stocks
 * @property-read int|null $stocks_count
 * @property string|null $quantity_limit
 *
 * @method static \Illuminate\Database\Eloquent\Builder|Product whereQuantityLimit($value)
 *
 * @mixin \Eloquent
 */
class Product extends BaseModel implements HasMedia, JsonResourceful
{
    use HasFactory, InteractsWithMedia, HasJsonResourcefulData, BelongsToTenant, Multitenantable;

    protected $table = 'products';

    const JSON_API_TYPE = 'products';

    public const PATH = 'product';

    public const PRODUCT_BARCODE_PATH = 'product_barcode';

    public const CODE128 = 1;

    public const CODE39 = 2;

    public const EAN8 = 3;

    public const UPC = 4;

    public const EAN13 = 5;

    protected $appends = ['image_url', 'barcode_image_url'];

    protected $fillable = [
        'tenant_id',
        'name',
        'code',
        'product_code',
        'product_category_id',
        'main_product_id',
        'brand_id',
        'product_cost',
        'product_price',
        'showroom_price',
        'wholesale_price',
        'product_unit',
        'sale_unit',
        'purchase_unit',
        'pack_size',
        'pack_size_unit',
        'is_active',
        'archived_at',
        'stock_alert',
        'quantity_limit',
        'order_tax',
        'tax_type',
        'notes',
        'barcode_symbol',
        'expiry_date',
    ];

    public static function rules(): array
    {
        $tenantId = Auth::user()?->tenant_id;
        $uniqueCode = 'unique:products,code,NULL,id';
        $uniqueProductCode = 'unique:products,product_code,NULL,id';
        if ($tenantId) {
            $uniqueCode .= ',tenant_id,' . $tenantId;
            $uniqueProductCode .= ',tenant_id,' . $tenantId;
        }

        return [
            'name' => 'required',
            'code' => 'required|' . $uniqueCode,
            'product_code' => 'required|' . $uniqueProductCode,
            'product_category_id' => ['required', 'integer', new \App\Rules\TenantExists('product_categories')],
            'brand_id' => ['required', 'integer', new \App\Rules\TenantExists('brands')],
            'product_cost' => 'required|numeric|min:0',
            'product_price' => 'required|numeric|min:0',
            'showroom_price' => 'nullable|numeric|min:0',
            'wholesale_price' => 'nullable|numeric|min:0',
            'product_unit' => ['required', 'integer', new \App\Rules\TenantExists('units')],
            'sale_unit' => ['nullable', 'integer', new \App\Rules\TenantExists('units')],
            'purchase_unit' => ['nullable', 'integer', new \App\Rules\TenantExists('units')],
            'stock_alert' => 'nullable',
            'quantity_limit' => 'nullable',
            'order_tax' => 'nullable|numeric',
            'tax_type' => 'nullable',
            'notes' => 'nullable',
            'barcode_symbol' => 'required',
            'images.*' => 'file|image|mimes:jpg,jpeg,png,webp,gif,bmp|mimetypes:image/jpeg,image/png,image/webp,image/gif,image/bmp,image/x-ms-bmp|max:5120',
        ];
    }

    public static $availableRelations = [
        'product_category_id' => 'productCategory',
        'brand_id' => 'brand',
    ];

    protected $casts = [
        'product_cost' => 'float',
        'product_price' => 'float',
        'showroom_price' => 'float',
        'wholesale_price' => 'float',
        'grand_total' => 'float',
        'order_tax' => 'float',
        'pack_size' => 'float',
        'pack_size_unit' => 'string',
        'is_active' => 'boolean',
        'archived_at' => 'datetime',
    ];

    /**
     * Determine whether the given (or authenticated) user is authorized to view purchase cost fields.
     */
    public static function canViewProductCost(?User $user = null): bool
    {
        $user = $user ?? Auth::user();
        if (! $user) {
            return false;
        }

        $effective = $user->resolveEffectiveRoleCached();
        if (! $effective['has_role']) {
            return false;
        }

        if (
            in_array(Role::SUPER_ADMIN, $effective['role_names'], true)
            || in_array(Role::ADMIN, $effective['role_names'], true)
        ) {
            return true;
        }

        return ! empty(array_intersect(
            ['manage_products', 'manage_purchase', 'manage_reports', 'view_cost_margin_reports'],
            $effective['permission_names']
        ));
    }

    /**
     * @return array|string
     */
    public function getImageUrlAttribute()
    {
        /** @var Media $media */
        $medias = $this->getMedia(Product::PATH);
        $images = [];
        if ($medias->isNotEmpty()) {
            foreach ($medias as $key => $media) {
                $images['imageUrls'][$key] = $media->getFullUrl();
                $images['id'][$key] = $media->id;
            }

            return $images;
        }

        $categoryName = $this->relationLoaded('productCategory') ? $this->productCategory?->name : null;
        $curated = \App\Services\FreshMartImageCatalog::resolveProductImage($this->name, $categoryName);
        if ($curated) {
            return [
                'imageUrls' => [url($curated['main'])],
                'thumbUrl' => url($curated['thumb']),
                'id' => [0],
            ];
        }

        return '';
    }

    public function getBarcodeImageUrlAttribute(): string
    {
        // Phase B (BAR-02/BAR-03): Unify barcode_image_url & barcode_url via BarcodeService on MEDIA_DISK
        return app(\App\Services\BarcodeService::class)->resolveProductBarcodeUrl($this);
    }

    public function prepareLinks(): array
    {
        return [
            'self' => route('products.show', $this->id),
        ];
    }

    public bool $useWarehouseScopedInStock = false;

    public function prepareAttributes(): array
    {
        if (! $this->relationLoaded('variationProduct') || ! $this->relationLoaded('mainProduct')) {
            $this->loadMissing('variationProduct', 'mainProduct');
        }

        $variationMedias = $this->getMedia(Product::PATH);
        $hasOwnVariationImage = $variationMedias->isNotEmpty();
        $resolvedImages = null;
        if ($hasOwnVariationImage) {
            $resolvedImages = [
                'imageUrls' => [],
                'id' => [],
            ];
            foreach ($variationMedias as $media) {
                $resolvedImages['imageUrls'][] = $media->getFullUrl();
                $resolvedImages['id'][] = $media->id;
            }
        } else {
            $resolvedImages = $this->mainProduct?->image_url ?? '';
        }

        $fields = [
            'name' => $this->name,
            'code' => $this->code,
            'product_code' => $this->product_code,
            'main_product_id' => $this->main_product_id,
            'product_category_id' => $this->product_category_id,
            'brand_id' => $this->brand_id,
            'product_price' => $this->product_price,
            'showroom_price' => $this->showroom_price,
            'wholesale_price' => $this->wholesale_price,
            'product_unit' => $this->product_unit,
            'sale_unit' => $this->sale_unit,
            'purchase_unit' => $this->purchase_unit,
            'pack_size' => $this->pack_size,
            'pack_size_unit' => $this->pack_size_unit,
            'is_active' => $this->is_active ?? true,
            'archived_at' => $this->archived_at,
            'stock_alert' => $this->stock_alert,
            'quantity_limit' => $this->quantity_limit,
            'order_tax' => $this->order_tax,
            'tax_type' => $this->tax_type,
            'notes' => $this->notes,
            'images' => $resolvedImages,
            'has_own_image' => $hasOwnVariationImage,
            'product_category_name' => $this->productCategory?->name,
            'brand_name' => $this->brand?->name,
            'barcode_image_url' => $this->barcode_image_url,
            'barcode_symbol' => $this->barcode_symbol,
            'expiry_date' => $this->expiry_date,
            'created_at' => $this->created_at,
            'product_unit_name' => $this->getProductUnitName(),
            'purchase_unit_name' => $this->getPurchaseUnitName(),
            'sale_unit_name' => $this->getSaleUnitName(),
            'stock' => $this->stock,
            'warehouse' => $this->warehouse($this->id) ?? '',
            'barcode_url' => $this->barcode_image_url,
            'in_stock' => ($this->useWarehouseScopedInStock && $this->relationLoaded('stock'))
                ? (float) ($this->stock?->quantity ?? 0)
                : $this->inStock($this->id),
        ];

        if (self::canViewProductCost()) {
            $fields['product_cost'] = $this->product_cost;
        }

        if ($this->variationProduct) {
            $fields['variation_product'] = $this->variationProduct->prepareAttributes();
        }

        return $fields;
    }

    /**
     * @return string[]
     */
    public function getIdFilterFields(): array
    {
        return [
            'id' => self::class,
            'product_category_id' => ProductCategory::class,
            'brand_id' => Brand::class,
        ];
    }

    /**
     * @return array|string
     */
    public function getProductUnitName()
    {
        return Unit::findCachedArray($this->product_unit)
            ?? BaseUnit::findCachedArray($this->product_unit)
            ?? '';
    }

    /**
     * @return array|string
     */
    public function getPurchaseUnitName()
    {
        return Unit::findCachedArray($this->purchase_unit) ?? '';
    }

    /**
     * @return array|string
     */
    public function getSaleUnitName()
    {
        return Unit::findCachedArray($this->sale_unit) ?? '';
    }

    public function productCategory(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'product_category_id', 'id');
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class, 'brand_id', 'id');
    }

    public function stock(): HasOne
    {
        return $this->hasOne(ManageStock::class, 'product_id', 'id');
    }

    public function purchases(): HasMany
    {
        return $this->hasMany(Purchase::class, 'purchase_id', 'id');
    }

    public function prepareTopSelling(): array
    {
        return [
            'name' => $this->name,
            'total_quantity' => $this->total_quantity,
            'grand_total' => $this->grand_total,
            'sale_unit' => isset($this->getSaleUnitName()['short_name']) ? $this->getSaleUnitName()['short_name'] : null,
            'image' => $this->image_url,
        ];
    }

    public function prepareProducts(): array
    {
        $imageUrls = $this->mainProduct->image_url;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'code' => $this->code,
            'product_code' => $this->product_code,
            'price' => $this->product_price,
            'sale_unit' => array_values($this->getProductUnitName())[1],
            'remaining_quantity' => $this->stock->quantity ?? 0,
            'images' => $imageUrls['imageUrls'] ?? [],
        ];
    }

    public function prepareTopSellingReport(): array
    {
        return [
            'name' => $this->name,
            'total_quantity' => $this->total_quantity,
            'price' => $this->product_price,
            'grand_total' => $this->grand_total,
            'code' => $this->code,
            'product_code' => $this->product_code,
            'sale_unit' => isset($this->getSaleUnitName()['short_name']) ? $this->getSaleUnitName()['short_name'] : null,
        ];
    }

    public function yearlyTopSelling(): array
    {
        return [
            'name' => $this->name,
            'total_quantity' => $this->total_quantity,
            'grand_total' => $this->grand_total,
            'sale_unit' => isset($this->getSaleUnitName()['short_name']) ? $this->getSaleUnitName()['short_name'] : null,
        ];
    }

    /**
     * @return mixed
     */
    public function warehouse($id)
    {
        if ((int) $id === (int) $this->id && $this->relationLoaded('stocks')) {
            return $this->stocks
                ->groupBy('warehouse_id')
                ->map(function ($group) {
                    $first = $group->first();

                    return (object) [
                        'warehouse_id' => $first?->warehouse_id,
                        'total_quantity' => $group->sum('quantity'),
                        'name' => $first?->warehouse?->name ?? '',
                    ];
                })
                ->values();
        }

        return Managestock::where('product_id', $id)->Join(
            'warehouses',
            'manage_stocks.warehouse_id',
            'warehouses.id'
        )->select(
            'warehouses.id as warehouse_id',
            DB::raw('sum(quantity) as total_quantity'),
            'warehouses.name'
        )->groupBy('warehouse_id', 'warehouses.name')->get();
    }

    /**
     * @return mixed
     */
    public function inStock($id)
    {
        if ((int) $id === (int) $this->id && $this->relationLoaded('stocks')) {
            return $this->stocks->sum('quantity');
        }

        $totalQuantity = Managestock::where('product_id', $id)->sum('quantity');

        return $totalQuantity;
    }

    public function stocks(): HasMany
    {
        return $this->hasMany(ManageStock::class, 'product_id', 'id');
    }

    public function mainProduct(): BelongsTo
    {
        return $this->belongsTo(MainProduct::class, 'main_product_id', 'id');
    }

    public function prepareProductReport()
    {
        return [
            'reference_code' => $this->code,
            'name' => $this->name,
            'total_quantity' => $this->total_quantity,
            'grand_total' => $this->grand_total,
            'product_unit' => $this->product_unit,
        ];
    }

    public function variationProduct(): HasOne
    {
        return $this->hasOne(VariationProduct::class, 'product_id', 'id');
    }

    public function variationType(): HasOneThrough
    {
        return $this->hasOneThrough(VariationType::class, VariationProduct::class, 'product_id', 'id', 'id', 'variation_type_id');
    }
}
