# StockMate POS — Phase 4: Production Deployment Readiness Checklist

**Current Status:** Local Implementation & Verification Complete — **NOT DEPLOYED to Hostinger (`pos.ddgbd.com`)**

---

## 1. Hostinger Environment Compatibility (Verified in Phase 1)
- **PHP `8.3.37`:** Imagick (`WEBP: true`, `HEIC/HEIF: true`) + GD (`WebP Support: true`) + `exif_read_data` are all available.
- **No New Composer or NPM Packages Required:** Zero `composer.json` or `package.json` dependency additions.
- **No Database Migrations Required:** Uses existing `media` table (`custom_properties` JSON column already exists).

---

## 2. Deployment Checklist (When Approved)
1. Take a fresh Hostinger pre-deployment code & DB backup.
2. Upload updated backend files (`config/image_processing.php`, `app/Exceptions/ImageProcessingException.php`, `app/Services/Media/*`, `app/MediaLibrary/CustomPathGenerator.php`, and all wired controllers/repositories).
3. Upload compiled frontend production assets (`public/js/*`, `public/css/*`, `public/mix-manifest.json`) built by `npm run production`.
4. Verify `storage/app/tmp_images` is writable (or writable fallback to `sys_get_temp_dir()`).
5. Run `php artisan config:clear && php artisan cache:clear` on production.
6. Smoke-test product `1:1` square crop upload, category upload, store logo upload, dashboard banner upload, and subscription PDF/image receipt upload on `https://pos.ddgbd.com`.

---

## 3. Known Limitations
- **Legacy Media Preserved:** Existing JPG/PNG images uploaded before Phase 4 remain untouched at their existing URLs until replaced or migrated separately.
- **HEIC Local Testing:** Local macOS PHP lacks Imagick; HEIC/HEIF decoding is enabled automatically on Hostinger (`imagick_heic = true`).
