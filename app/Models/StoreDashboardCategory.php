<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class StoreDashboardCategory extends BaseModel implements HasMedia
{
    use HasFactory, InteractsWithMedia;

    protected $table = 'store_dashboard_categories';

    const CATEGORY_IMAGE_COLLECTION = 'dashboard_category_image';

    protected $fillable = [
        'store_id',
        'tenant_id',
        'product_category_id',
        'display_title',
        'description',
        'icon',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'sort_order' => 'integer',
        'product_category_id' => 'integer',
        'store_id' => 'integer',
    ];

    protected $appends = ['image_url'];

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class, 'store_id');
    }

    public function productCategory(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'product_category_id');
    }

    public function getImageUrlAttribute(): ?string
    {
        /** @var Media $media */
        $media = $this->getFirstMedia(self::CATEGORY_IMAGE_COLLECTION);
        if ($media) {
            return $media->getFullUrl();
        }

        // Independent fallback: if linked product category has an image, use it as initial fallback
        if ($this->relationLoaded('productCategory') && $this->productCategory) {
            return $this->productCategory->image_url;
        }

        $linkedCat = ProductCategory::withoutGlobalScopes()->find($this->product_category_id);
        if ($linkedCat && !empty($linkedCat->image_url)) {
            return $linkedCat->image_url;
        }

        return '/uploads/northstar/categories/cat-fresh-produce.webp';
    }
}
