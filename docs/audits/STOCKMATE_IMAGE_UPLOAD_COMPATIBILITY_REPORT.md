# StockMate POS — Image Upload Backward Compatibility Report

**Guarantee:** Phase 2–4 integration will **not** delete, move, or re-encode existing production images or break existing URLs, API contracts, or receipt/PDF rendering.

---

## 1. Existing URLs, Database Records & Storage Paths
- **Media Table (`media`):** All existing `Media` rows in Spatie MediaLibrary retain their `id`, `model_type`, `model_id`, `collection_name`, `disk`, and `file_name`.
- **Disk & URL Resolution:** `CustomPathGenerator` (`{collection}/{media->id}/{file_name}`) on disk `public` (`APP_URL/uploads/...`) remains unchanged for all existing collections.
- **Historical Data:** Existing JPG/PNG/WebP assets (including the 76 WebP images imported for Hishna Agro Food) remain readable at their existing URLs without any forced batch migration.

---

## 2. API Response & React Component Compatibility
- **Product & MainProduct JSON API (`MainProduct::prepareAttributes()`):**
  - Returns `images: { imageUrls: [...], id: [...] }` from `getImageUrlAttribute()`.
  - Consumed by `ProductForm.js`, `MultipleImage.js`, `ProductDetail.js`, and POS cart/catalog (`resources/pos/src/frontend/components/product/Product.js`).
  - Because `ImageProcessingService` produces a clean `.webp` temp file and passes it into Spatie's `addMedia($processedPath)->toMediaCollection(...)`, the `Media` model and JSON API shape (`images.imageUrls`, `images.id`) remain **100% identical**.
- **Single-Image Entities (`Brand`, `ProductCategory`, `User`, `Setting`, `StoreDashboardSetting`, `StoreDashboardCategory`, `Sadmin`):**
  - Continue returning `image_url`, `logo`, `store_logo`, `banner_image_url`, etc. via `getFirstMediaUrl(...)` / `image_url` accessors.
- **Multipart Upload Payloads:**
  - React uploaders continue submitting `FormData` with the exact existing field names (`images[0..n]`, `image`, `store_logo`, `app_logo`, `app_favicon`, `banner_image`, `attachment`, etc.), sending the cropped Blob/File (or original file + optional `crop_data` JSON if server-side crop fallback is needed).

---

## 3. PDFs, Receipts & Thermal Print Compatibility
- **Receipts & Payment Slips (`PrintData.js`, `PrintDataSales.js`, `SalePaymentSlipModal.js`, `PaymentSlipModal.js`):**
  - Render `frontSetting.value.store_logo` inside browser HTML/print views (`<img>` tags). All modern browsers (Chrome, Safari, Edge, Firefox) natively support WebP in HTML print views.
- **DomPDF / Blade PDF Templates:**
  - Verified `resources/views/` has **no** product/category `image_url` references in PDF templates; PDFs only use generated barcode PNGs (`Product::PRODUCT_BARCODE_PATH`, `Sale::SALE_BARCODE_PATH`) which are **not** routed through the WebP image processor.
  - *Note:* If any future DomPDF template embeds `store_logo`, ensure DomPDF/GD WebP support or keep a PNG fallback option only if DomPDF fails to render WebP; current Blade PDFs do not embed `store_logo`.

---

## 4. Non-Square Aspect Ratio Exceptions (Must NOT Force 1:1 Square Crop)
Forcing a `1:1` square crop on wide logos or banners would clip brand text or distort layout. The centralized processor and React crop editor must distinguish **Square (`1:1`, `500×500`)** vs **Aspect-Preserving (`max 500px` dimension)**:

| Category | Aspect Policy | Output Dimensions |
|---|---|---|
| **Products, Variations, Product Categories, Dashboard Categories, User/Admin Avatars, Testimonials** | Fixed `1:1` Square (default) | **500×500 WebP** |
| **Store Logo (`store_logo`), App Logo (`app_logo`), Brand Logos (`brand_image`), Partners (`partner_img`)** | Free / Custom / `16:9` / `4:3` / `1:1` | **Max 500px** (longest side ≤ 500px, aspect ratio preserved) WebP |
| **Hero Images, Banners (`store_dashboard_banner`), Dual Screen (`dual_screen`), Feature/Step Images** | Landscape (`16:9` / `3:1` / Free) | **Max 500px** (or configurable profile max dimension, aspect ratio preserved) WebP |
| **Subscription Receipt Images (`Subscription::ATTACHMENT`)** | Free / Original Aspect (never crop away receipt text!) | **Max 500px** (or readable receipt max width) WebP on `local_protected`; **PDF untouched** |
