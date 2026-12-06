<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Image Processing Driver
    |--------------------------------------------------------------------------
    | Supported: "auto" (prefers Imagick, falls back to GD), "imagick", "gd"
    */
    'driver' => env('IMAGE_PROCESSING_DRIVER', 'auto'),

    /*
    |--------------------------------------------------------------------------
    | WebP Encoding Quality (1 - 100)
    */
    'webp_quality' => (int) env('IMAGE_WEBP_QUALITY', 82),

    /*
    |--------------------------------------------------------------------------
    | Decompression Bomb & Input Safety Limits
    */
    'max_width' => (int) env('IMAGE_MAX_WIDTH', 8000),
    'max_height' => (int) env('IMAGE_MAX_HEIGHT', 8000),
    'max_pixels' => (int) env('IMAGE_MAX_PIXELS', 40_000_000),
    'max_file_size_bytes' => (int) env('IMAGE_MAX_FILE_SIZE_BYTES', 10 * 1024 * 1024),

    /*
    |--------------------------------------------------------------------------
    | Allowed Raster MIME Types (SVG & Documents Explicitly Excluded)
    */
    'allowed_mimes' => [
        'image/jpeg',
        'image/png',
        'image/webp',
        'image/bmp',
        'image/x-ms-bmp',
        'image/heic',
        'image/heif',
    ],

    /*
    |--------------------------------------------------------------------------
    | Output Profiles
    |--------------------------------------------------------------------------
    */
    'profiles' => [
        'square' => [
            'mode' => 'square',
            'width' => 500,
            'height' => 500,
            'upscale' => true,
        ],
        'aspect_preserving' => [
            'mode' => 'aspect_preserving',
            'max_width' => 500,
            'max_height' => 500,
            'upscale' => false,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Spatie MediaLibrary Collection -> Profile Mapping
    |--------------------------------------------------------------------------
    */
    'collection_profiles' => [
        'product' => 'square',
        'main_product' => 'square',
        'product_category' => 'square',
        'dashboard_category_image' => 'square',
        'brand_image' => 'square',
        'user_image' => 'square',
        'testimonial_image' => 'square',

        'settings' => 'aspect_preserving',
        'dual_screen' => 'aspect_preserving',
        'store_dashboard_banner' => 'aspect_preserving',
        'app_logo' => 'aspect_preserving',
        'app_favicon' => 'aspect_preserving',
        'hero_image' => 'aspect_preserving',
        'service_icon' => 'aspect_preserving',
        'partner_img' => 'aspect_preserving',
        'business_info' => 'aspect_preserving',
        'why_choose_image' => 'aspect_preserving',
        'step_image' => 'aspect_preserving',
        'feature_image' => 'aspect_preserving',
        'attachment' => 'aspect_preserving',
    ],
];
