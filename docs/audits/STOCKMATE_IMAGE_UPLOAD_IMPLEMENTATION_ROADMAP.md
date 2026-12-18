# StockMate POS — Centralized Image Upload Implementation Roadmap

**Current Status:** Phase 1 Audit Complete — **Awaiting Explicit User Approval Before Phase 2**

---

## Phase 2: Central Backend `ImageProcessingService`
1. **Create `app/Services/Media/ImageProcessingService.php`:**
   - **Validation & Safety:** Verify `UploadedFile::isValid()`, real MIME + magic-byte signature via `finfo` / `getimagesize()` / `Imagick::pingImage()`, reject SVG, and enforce max pixel dimensions (`<= 8000×8000`, `<= 40 MP`) before decoding.
   - **Driver Abstraction:** Prefer **Imagick** when available (supporting **HEIC/HEIF** on Hostinger production) with automatic **PHP GD** fallback (supporting local Docker/macOS without Imagick).
   - **Transform Pipeline:** Apply EXIF orientation correction -> apply optional normalized crop box (`x, y, width, height, rotate`) -> resize to `500×500` (square mode) or `max 500px` longest edge (aspect-preserving mode) -> preserve alpha transparency -> strip all EXIF/XMP/IPTC metadata -> encode to **WebP** (quality `82`, target compact size) -> write with random ULID `.webp` filename in temp storage -> clean up temp files in `finally`.
2. **Fix `App\MediaLibrary\CustomPathGenerator.php`:**
   - Add missing cases for `StoreDashboardSetting::BANNER_IMAGE_COLLECTION` and `StoreDashboardCategory::CATEGORY_IMAGE_COLLECTION`, plus a safe `default:` branch.
3. **Unit & Feature Tests:**
   - Test JPEG/PNG/GIF/WebP conversion to WebP, EXIF rotation, alpha transparency preservation, pixel-bomb rejection, SVG rejection, and temp-file cleanup.

---

## Phase 3: Reusable React Crop & Upload Component
1. **Install Lightweight Frontend Crop Library (or Canvas-based Editor):**
   - Evaluate `react-easy-crop` (zero heavy deps, smooth Facebook-style drag/zoom/rotate/aspect-ratio UX) + HTML5 Canvas export to WebP/PNG Blob.
2. **Create Reusable `ImageCropUpload` & `MultiImageCropUpload` Components (`resources/pos/src/shared/image-upload/`):**
   - **Features:** Click-to-select + drag-and-drop zone, interactive Facebook-style crop modal (`1:1`, `4:3`, `16:9`, portrait, free/custom), zoom slider, 90°/fine rotate, drag/reposition, live preview, Reset, Cancel, Confirm Crop.
   - **Client Guards:** Reject unsupported types (no SVG) and oversized files before opening cropper; properly call `URL.revokeObjectURL` on unmount/removal to prevent memory leaks.

---

## Phase 4: Integration Across All Existing Upload Modules
1. **Backend Integration:**
   - Update `MainProductAPIController`, `ProductCategoryRepository`, `BrandRepository`, `UserRepository`, `AdminRepository`, `SettingRepository`, `SadminSettingRepository`, `StoreDashboardController` (remove `svg`!), `BusinessInformationAPIController`, `Sadmin\*APIController`, and `SubscriptionRepository` (images only, preserve PDF) to route image uploads through `ImageProcessingService` before `addMedia(...)`.
   - Standardize Form Request validation rules (`jpg,jpeg,png,webp,gif` + `heic,heif` where supported).
2. **Frontend Integration:**
   - Upgrade `ImagePicker.js` and `MultipleImage.js` (or swap in `ImageCropUpload` / `MultiImageCropUpload`) with appropriate aspect presets per module (`1:1` for products/categories/avatars; flexible/landscape for logos/banners).
   - Migrate ad-hoc file inputs (`PosSetting.js`, `DualScreenSetting.js`, `DashboardCustomization.jsx`) to the shared component.

---

## Phase 5: Regression, Security, Performance & Hostinger Compatibility Testing
1. **Security Tests:** Verify stored SVG rejection, spoofed MIME rejection (`evil.php` renamed to `.jpg`), oversized pixel-dimension rejection, and cross-tenant media delete protection (`SEC-A2`).
2. **Regression & Backward Compatibility:** Verify existing product galleries, POS cart thumbnails, receipts (`store_logo`), category icons, and subscription receipt downloads remain intact.
3. **Hostinger Production Parity Check:** Verify Imagick + HEIC/HEIF + WebP encoding, temp file cleanup, and memory usage under Hostinger web SAPI limits before deploying.
