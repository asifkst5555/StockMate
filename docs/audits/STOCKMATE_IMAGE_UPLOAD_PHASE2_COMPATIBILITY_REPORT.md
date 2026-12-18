# StockMate POS — Phase 2: Backward Compatibility & Safety Report

---

## 1. Spatie MediaLibrary & URL Compatibility
- **Zero Parallel Storage:** `ImageProcessingService::attachToMediaCollection()` delegates storage, DB persistence, and URL generation directly to Spatie MediaLibrary (`$model->addMedia(...)->toMediaCollection(..., $disk)`).
- **Existing Collection Paths Preserved:** All 25 existing switch cases in `App\MediaLibrary\CustomPathGenerator` (`product`, `main_product`, `product_category`, `brand_image`, `user_image`, `settings`, `attachment`, PDF/barcode paths, and Sadmin CMS paths) produce the exact same directory layout (`{collection}/{media->id}/{file_name}`).
- **Bug Fix Added:** Added missing cases for `store_dashboard_banner` (`StoreDashboardSetting::BANNER_IMAGE_COLLECTION`) and `dashboard_category_image` (`StoreDashboardCategory::CATEGORY_IMAGE_COLLECTION`) plus a safe `default:` fallback.
- **Metadata Preserved:** Original client filename is saved in `media.custom_properties['original_filename']` alongside `processed_profile`, `processing_driver`, `width`, and `height`, while the stored file uses a random ULID `.webp` filename.

---

## 2. Existing Media, Non-Image Files & Tenant Safety
- **No Existing Images Modified:** Zero existing uploaded files or `media` records were converted or deleted.
- **Non-Image Files Unaffected:** PDFs (`Subscription::ATTACHMENT`), audio (`Setting::CLICK_AUDIO`), CSV/XLSX imports, and generated barcodes (`PRODUCT_BARCODE_PATH`, `SALE_BARCODE_PATH`) bypass the raster image processor.
- **SVG Protection:** `ImageProcessingService` explicitly rejects `image/svg+xml` so SVG payloads can never pass through raster conversion.
- **Tenant Isolation Preserved:** `ProductAPIController::productImageDelete()` (`SEC-A2`) continues blocking cross-tenant media deletion (`404` verified in `MediaLibraryImageProcessingIntegrationTest`).
