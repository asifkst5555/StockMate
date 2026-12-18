# StockMate POS — Phase 2: Central Image Processing Implementation Report

**Status:** Phase 2 Complete — **Stopped Before Phase 3 (No UI Crop Editor, No Module-Wide Rollout, No Production Changes)**

---

## 1. Changed & Created Files
- `config/image_processing.php` *(new)* — Driver configuration (`auto` / `imagick` / `gd`), WebP quality (`82`), pixel/size safety limits (`8000×8000`, `40 MP`, `10 MB`), allowed raster MIME list, `square` and `aspect_preserving` profiles, and Spatie MediaLibrary collection-to-profile mapping.
- `app/Exceptions/ImageProcessingException.php` *(new)* — Typed exception for validation, decoding, and conversion failures.
- `app/Services/Media/ProcessedImage.php` *(new)* — Immutable value object holding temp `.webp` path, random ULID `.webp` filename, original filename, dimensions, profile, driver, and `cleanup()`.
- `app/Services/Media/ImageProcessingService.php` *(new)* — Central processing and Spatie MediaLibrary attachment engine.
- `app/MediaLibrary/CustomPathGenerator.php` *(modified)* — Added `StoreDashboardSetting::BANNER_IMAGE_COLLECTION` (`store_dashboard_banner`), `StoreDashboardCategory::CATEGORY_IMAGE_COLLECTION` (`dashboard_category_image`), and a safe `default:` branch while keeping all existing collection paths unchanged.
- `tests/Unit/ImageProcessingServiceTest.php` *(new)* — 8 unit tests covering conversions, EXIF, transparency, fallback, security, and cleanup.
- `tests/Feature/MediaLibraryImageProcessingIntegrationTest.php` *(new)* — 3 feature tests covering `CustomPathGenerator`, Spatie MediaLibrary attachment/replacement safety, `aspect_preserving` profile, and `SEC-A2` tenant isolation.

---

## 2. Service Architecture & Processing Driver Behavior
- **Local Environment (`PHP 8.2.36`):** Imagick is not installed; `ImageProcessingService::resolveDriver('auto')` selects **`gd`** (`WebP Support: true`).
- **Expected Production Behavior (Hostinger `PHP 8.3.37`):** Both **Imagick** (with `WEBP` + `HEIC`/`HEIF`) and **GD** (with `WebP`) are available; `resolveDriver('auto')` selects **`imagick`**, enabling native HEIC/HEIF decoding from mobile uploads and `stripImage()`, with automatic GD fallback if Imagick is ever unavailable.
- **Safety Pipeline:**
  1. Real MIME detection via `finfo_file` (never trusts extension), explicitly rejecting `image/svg+xml` and non-raster files.
  2. Header-only dimension check (`Imagick::pingImage` / `getimagesize`) before raster decode (`max 8000×8000`, `<= 40 MP`).
  3. EXIF orientation correction (`autoOrient()` / `exif_read_data` + `imagerotate` / `imageflip`) and metadata stripping.
  4. Optional focal/crop box (`crop.x, crop.y, crop.width, crop.height`) and rotation (`rotate`).
  5. Alpha transparency preservation and WebP encoding (`quality = 82`, random ULID `.webp` filename).
  6. Safe MediaLibrary replacement: old media is deleted **only after** the new `.webp` media row is persisted; temp files are always unlinked in `finally`.

---

## 3. Collection / Profile Mapping
| Profile | Dimensions & Behavior | Mapped Collections |
|---|---|---|
| `square` | Exact **500×500** WebP (center crop default or focal crop) | `product`, `main_product`, `product_category`, `dashboard_category_image`, `brand_image`, `user_image`, `testimonial_image` |
| `aspect_preserving` | **Max 500px** width/height, **no upscaling**, original aspect ratio preserved | `settings`, `dual_screen`, `store_dashboard_banner`, `app_logo`, `app_favicon`, `hero_image`, `service_icon`, `partner_img`, `business_info`, `why_choose_image`, `step_image`, `feature_image`, `attachment` (raster receipt images only; PDFs stay untouched) |

---

## 4. Known Limitations & Deployment Requirements
- **HEIC/HEIF in Local Dev:** Requires Imagick; local environments without Imagick reject HEIC/HEIF cleanly while production Hostinger (`imagick_heic = true`) decodes them.
- **No Existing Module Wiring Yet:** Controllers/repositories still call `addMedia()` directly until Phase 4 rollout (per Phase 2 scope).
- **Deployment Requirements:** Deploy the new/modified PHP & config files and ensure `storage/app/tmp_images` is writable (service falls back to `sys_get_temp_dir()` if needed). No DB migrations or Composer package installs are required.
