<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class StoreDashboardSetting extends BaseModel implements HasMedia
{
    use HasFactory, InteractsWithMedia;

    protected $table = 'store_dashboard_settings';

    const BANNER_IMAGE_COLLECTION = 'store_dashboard_banner';

    protected $fillable = [
        'store_id',
        'tenant_id',
        'banner_title',
        'banner_description',
        'banner_eyebrow',
        'show_browse_catalog_btn',
        'browse_catalog_btn_text',
        'browse_catalog_btn_url',
        'show_open_pos_btn',
        'open_pos_btn_text',
        'open_pos_btn_url',
    ];

    protected $casts = [
        'show_browse_catalog_btn' => 'boolean',
        'show_open_pos_btn' => 'boolean',
    ];

    protected $appends = ['banner_image_url'];

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class, 'store_id');
    }

    public function getBannerImageUrlAttribute(): ?string
    {
        /** @var Media $media */
        $media = $this->getFirstMedia(self::BANNER_IMAGE_COLLECTION);
        if ($media) {
            return $media->getFullUrl();
        }

        // Return store-specific default if available, or universal default
        return '/uploads/northstar/banners/banner-northstar-hero.webp';
    }
}
