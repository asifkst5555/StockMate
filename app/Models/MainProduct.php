<?php

namespace App\Models;

use App\Models\Contracts\JsonResourceful;
use App\Traits\Archivable;
use App\Traits\HasJsonResourcefulData;
use App\Traits\Multitenantable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

class MainProduct extends Model implements HasMedia, JsonResourceful
{
    use HasFactory, HasJsonResourcefulData, InteractsWithMedia, BelongsToTenant, Multitenantable, Archivable;

    protected $fillable = [
        'tenant_id',
        'name',
        'code',
        'product_unit',
        'product_type',
        'is_active',
        'archived_at',
        'archived_by',
        'archive_reason',
    ];

    const JSON_API_TYPE = 'products';

    const SINGLE_PRODUCT = 1;
    const VARIATION_PRODUCT = 2;

    const PATH = 'main_product';


    public ?int $catalogWarehouseId = null;

    protected $appends = ['image_url'];

    public static $rules = [
        'images.*' => 'file|image|mimes:jpg,jpeg,png,webp,gif,bmp|mimetypes:image/jpeg,image/png,image/webp,image/gif,image/bmp,image/x-ms-bmp|max:5120',
    ];

    protected $casts = [
        'name' => 'string',
        'code' => 'string',
        'product_unit' => 'string',
        'product_type' => 'integer',
        'is_active' => 'boolean',
        'archived_at' => 'datetime',
    ];

    public function getIdFilterFields(): array
    {
        return [
            'id' => self::class,
        ];
    }

    public function prepareLinks(): array
    {
        return [
            'self' => route('products.show', $this->id),
        ];
    }

    public function prepareAttributes(): array
    {
        if (! $this->relationLoaded('products')) {
            $this->load('products');
        }
        $prices = collect($this->products)->pluck('product_price')->toArray();
        $prices = !empty($prices) ? $prices : [0];
        $firstChild = $this->products->first();
        $canViewCost = Product::canViewProductCost();

        $fields = [
            'name' => $this->name,
            'code' => $this->code,
            'is_active' => $this->is_active ?? true,
            'archived_at' => $this->archived_at,
            'archive_reason' => $this->archive_reason ?? null,
            'product_unit' => $this->getProductUnitName($this->product_unit),
            'product_type' => $this->product_type,
            'product_category_id' => $firstChild?->product_category_id,
            'product_category_name' => $firstChild?->relationLoaded('productCategory')
                ? $firstChild->productCategory?->name
                : null,
            'brand_id' => $firstChild?->brand_id,
            'brand_name' => $firstChild?->relationLoaded('brand')
                ? $firstChild->brand?->name
                : null,
            'variations_count' => $this->products->count(),
            'warehouse_stock_total' => $this->catalogWarehouseId !== null
                ? (float) $this->products->sum(fn ($product) => (float) ($product->stock?->quantity ?? 0))
                : null,
            'min_price' => min($prices),
            'max_price' => max($prices),
            'images' => $this->image_url,
            'products' => $this->products->map(function ($product) {
                $productData = $product->prepareAttributes();
                $productData['id'] = $product->id;

                return $productData;
            }),
        ];

        if ($canViewCost) {
            $costs = collect($this->products)
                ->pluck('product_cost')
                ->filter(fn ($cost) => $cost !== null && is_numeric($cost))
                ->map(fn ($cost) => (float) $cost)
                ->values()
                ->all();
            $fields['min_cost'] = ! empty($costs) ? min($costs) : 0.0;
            $fields['max_cost'] = ! empty($costs) ? max($costs) : 0.0;
        }

        if ($this->product_type == self::VARIATION_PRODUCT) {
            $fields['variation'] = $this->variations?->prepareAttributes();
            $fields['variation_types'] = $this->variationTypes->map(function ($variationType) {
                return $variationType->only('id', 'name');
            });
        }

        return $fields;
    }

    /**
     * @return array|string
     */
    public function getImageUrlAttribute()
    {
        /** @var Media $media */
        $medias = $this->getMedia(MainProduct::PATH);
        $images = [];
        if ($medias->isNotEmpty()) {
            foreach ($medias as $key => $media) {
                $images['imageUrls'][$key] = $media->getFullUrl();
                $images['id'][$key] = $media->id;
            }

            return $images;
        }

        $curated = \App\Services\FreshMartImageCatalog::resolveProductImage($this->name);
        if ($curated) {
            return [
                'imageUrls' => [url($curated['main'])],
                'thumbUrl' => url($curated['thumb']),
                'id' => [0],
            ];
        }

        return '';
    }

    public function products()
    {
        return $this->hasMany(Product::class);
    }

    public function variations()
    {
        return $this->hasOneThrough(Variation::class, VariationProduct::class, 'main_product_id', 'id', 'id', 'variation_id');
    }
    public function variationTypes()
    {
        return $this->hasManyThrough(VariationType::class, VariationProduct::class, 'main_product_id', 'id', 'id', 'variation_type_id');
    }

    /**
     * @return array|string
     */
    public function getProductUnitName()
    {
        $productUnit = BaseUnit::findCachedArray($this->product_unit);
        if ($productUnit) {
            return $productUnit;
        }

        $unit = Unit::findCachedArray($this->product_unit);
        if ($unit) {
            if (! empty($unit['base_unit'])) {
                $baseUnit = BaseUnit::findCachedArray($unit['base_unit']);
                if ($baseUnit) {
                    return $baseUnit;
                }
            }

            return $unit;
        }

        return '';
    }
}
