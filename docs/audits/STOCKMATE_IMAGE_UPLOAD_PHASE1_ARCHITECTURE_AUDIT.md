# StockMate POS — Phase 1: Centralized Image Upload System Architecture Audit

**Status:** STRICTLY READ-ONLY AUDIT COMPLETE (No code, DB, storage, or production files modified)  
**Target Stack:** Laravel Backend + React (`resources/pos/src`) Frontend + Spatie MediaLibrary `^10.7`

---

## 1. Executive Summary

StockMate POS currently handles image uploads across **17+ backend controllers/repositories** and **25+ React frontend components**, using Spatie MediaLibrary (`spatie/laravel-medialibrary: ^10.7`) as the sole persistence layer. However, **no image processing library** (`intervention/image`, `spatie/image`, or custom GD/Imagick processor) is installed or invoked during upload:

1. **Zero Server-Side Transformation:** Images are stored verbatim at original resolution, original format (PNG/JPG/GIF/WebP/SVG), and with original EXIF/GPS metadata intact.
2. **No Interactive Crop/Upload UX:** The React frontend uses two basic `<input type="file">` wrappers (`ImagePicker.js` for single images and `MultipleImage.js` for product galleries) plus raw `<input type="file">` controls in `PosSetting.js`, `DualScreenSetting.js`, and `DashboardCustomization.jsx`—with no drag-and-drop, no zoom/rotate/reposition crop editor, and inconsistent `accept` attributes.
3. **Inconsistent Validation & Security Gaps:** While most Form Requests enforce `mimes` + `mimetypes` + `max:2048`, `StoreDashboardController` permits **unfiltered `svg` uploads** (`max:5120`), and `MultipleImage.js` explicitly advertises `.svg` in `accept`.
4. **Missing Path Generator Cases:** `App\MediaLibrary\CustomPathGenerator::getPath()` lacks cases for `StoreDashboardSetting::BANNER_IMAGE_COLLECTION` (`store_dashboard_banner`) and `StoreDashboardCategory::CATEGORY_IMAGE_COLLECTION` (`dashboard_category_image`).

---

## 2. Backend Upload Architecture Discovery

### 2.1 Media Library & Storage Configuration
- **Composer Package:** `spatie/laravel-medialibrary: ^10.7` (`composer.json`). No `intervention/image` or `spatie/image` installed.
- **Configured Media Disk:** `config('app.media_disc')` (`env('MEDIA_DISK', 'public')`, resolving to `public` in `config/app.php:62`).
- **Filesystem Disks (`config/filesystems.php`):**
  - `public` / `local`: `root => env('PUBLIC_PATH') ? rtrim(env('PUBLIC_PATH'), '/').'/uploads' : public_path('uploads')`, `url => rtrim(env('APP_URL', ''), '/').'/uploads'`.
  - `local_protected`: `root => storage_path('app/private')`, `visibility => 'private'` (used for `Subscription::ATTACHMENT` receipts).
  - `s3`, `s3_protected`, `s3_temp`: configured for optional cloud storage.
- **Path Generator (`config/media-library.php:60`):** `App\MediaLibrary\CustomPathGenerator` formats paths as `{COLLECTION_DIR}/{media->id}/{file_name}` (with `thumbnails/` for conversions and `rs-images/` for responsive images).
- **Important Bug Found in `CustomPathGenerator.php`:**
  - Lines 35–88 use a `switch ($media->collection_name)` with **no `default:` fallback** (only `case 'default': return '';`).
  - `store_dashboard_banner` (`StoreDashboardSetting::BANNER_IMAGE_COLLECTION`) and `dashboard_category_image` (`StoreDashboardCategory::CATEGORY_IMAGE_COLLECTION`) are **missing** from the `switch`, causing `getPath()` to return `null` instead of a dedicated directory.

### 2.2 Backend Upload Entrypoints & Persistence Patterns
- **Multi-image Products (`MainProductAPIController.php`):**
  - `store()` (`CreateMainProductRequest`) and `update()` (`UpdateMainProductRequest`) attach `$input['images']` to `MainProduct` (`MainProduct::PATH = 'main_product'`) on `config('app.media_disc')`.
  - `ProductAPIController::productImageDelete($mediaId)` (`DELETE products-image-delete/{mediaId}`) verifies tenant ownership via `BelongsToTenant` global scope (`SEC-A2`) before calling `$media->delete()`.
  - Note: Bulk imports (`ProductAndVariationImportHandler`, `Hishna Agro Food` migration) also attach media to `Product` (`Product::PATH = 'product'`).
- **Single-Image Repository Pattern:**
  - `ProductCategoryRepository`, `BrandRepository`, `UserRepository`, `AdminRepository`, `SettingRepository`, `SadminSettingRepository` call `$model->clearMediaCollection(...)` then `$model->addMedia(...)->toMediaCollection(..., config('app.media_disc'))`.
- **Single-Image Controller Pattern:**
  - `StoreDashboardController` (`store_dashboard_banner`, `dashboard_category_image`), `BusinessInformationAPIController`, and `Sadmin\*APIController` (`Feature`, `WhyChooseUs`, `Step`, `Partner`, `Testimonial`, `FrontCMS`).
- **Protected Receipt Upload:**
  - `SubscriptionRepository` stores `Subscription::ATTACHMENT` (`jpg,jpeg,png,webp,pdf`, max `5120` KB) on `'local_protected'` disk (`storage/app/private`), served via authenticated controller check (`SubscriptionAPIController.php:259`).
- **Non-Image Uploads (Out of Scope for Image Cropping, Audited for Completeness):**
  - CSV/XLSX imports (`ProductAPIController::importProducts`, `CustomerAPIController`, `SupplierAPIController`, `ImportJobAPIController`), `click_audio` (`SettingRepository`, `mp3,wav,ogg`), `StoreBackupController`, and generated PDFs (`Sale`, `Purchase`, `SaleReturn`, `PurchaseReturn`) + barcode PNGs (`Product::PRODUCT_BARCODE_PATH`, `Sale::SALE_BARCODE_PATH`).

---

## 3. Frontend Upload Architecture Discovery

- **`resources/pos/src/shared/image-picker/ImagePicker.js`:**
  - Single-file `<input type='file' accept={accept || '.png, .jpg, .jpeg, .webp'} />` wrapped in `.image-picker`.
  - No drag-and-drop, no crop/zoom/rotate, no client-side size/MIME validation, passes raw `ChangeEvent` directly to parent forms.
  - Used across: `ProductCategoryForm.js`, `BrandsForm.js`, `UserForm.js` (tenant & admin), `UpdateProfile.js`, `Settings.js`, `SystemSettings.jsx`, and all `front-cms/*` forms.
- **`resources/pos/src/components/product/MultipleImage.js`:**
  - Multi-file `<Form.Control type='file' accept='.png, .jpg, .jpeg, .svg, image/png, image/jpeg, image/svg+xml' multiple />`.
  - Used in `ProductForm.js` (`formData.append(\`images[\${index}]\`, image)`).
  - Issues: advertises `.svg` (which backend `CreateMainProductRequest` rejects), omits `.webp`, lacks drag-and-drop/cropper, and calls `URL.createObjectURL(image)` without `URL.revokeObjectURL(...)` cleanup.
- **Ad-hoc `<input type="file">` Components:**
  - `PosSetting.js` (line 174), `DualScreenSetting.js`, and `DashboardCustomization.jsx` (lines 569, 817) bypass `ImagePicker.js` completely.

---

## 4. Runtime Capabilities (Local vs Hostinger Production)

| Capability | Hostinger Production (`PHP 8.3.37`, CLI verified) | Local macOS Host (`PHP 8.2.36`, CLI verified) |
|---|---|---|
| **GD Extension** | Available (`WebP Support: true`, `imagewebp: true`) | Available (`WebP Support: true`) |
| **EXIF Extension (`exif_read_data`)** | Available (`true`) | Not checked separately (standard in PHP; must guard with `function_exists`) |
| **Imagick Extension** | Available (`WEBP: true`, **`HEIC/HEIF: true`**) | Not installed (`false`) |
| **CLI `upload_max_filesize` / `post_max_size`** | `2048M` / `2048M` (web SAPI may be stricter) | Host default |
| **CLI `memory_limit` / `max_execution_time`** | `2048M` / `0` (web SAPI typically `128M–512M` / `30–120s`) | Host default |

**Safest Processing Strategy:** Implement `ImageProcessingService` with an **Imagick-preferred, GD-fallback driver abstraction**:
- Use **Imagick** automatically when available (enabling native **HEIC/HEIF** decoding from iPhone uploads on Hostinger, faster Lanczos resampling, and clean `stripImage()`).
- Fall back transparently to **PHP GD** (`imagecreatefrom*`, `imagecreatetruecolor`, `imagealphablending(false)`, `imagesavealpha(true)`, `imagewebp(..., 82)`) so local development environments without Imagick work identically for JPEG/PNG/GIF/WebP.
