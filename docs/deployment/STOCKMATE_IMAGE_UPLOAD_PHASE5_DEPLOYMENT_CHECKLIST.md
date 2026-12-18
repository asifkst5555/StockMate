# StockMate POS — Phase 5: Production Deployment & Rollback Checklist

**Verdict:** **READY FOR PRODUCTION DEPLOYMENT** *(pending explicit user approval)*

---

## 1. Recommended Deployment Sequence
1. **Pre-Deploy Backup:** Create and verify a Hostinger MySQL dump (`mysqldump`) + tarball of modified PHP/built `public/` files before uploading.
2. **Upload Backend Files:**
   - `config/image_processing.php`
   - `app/Exceptions/ImageProcessingException.php`
   - `app/Services/Media/ProcessedImage.php`
   - `app/Services/Media/ImageProcessingService.php`
   - `app/MediaLibrary/CustomPathGenerator.php`
   - Wired controllers & repositories (`MainProductAPIController.php`, `ProductCategoryRepository.php`, `BrandRepository.php`, `UserRepository.php`, `AdminRepository.php`, `SettingRepository.php`, `SadminSettingRepository.php`, `StoreDashboardController.php`, `BusinessInformationAPIController.php`, `SubscriptionRepository.php`, `app/Http/Controllers/Sadmin/*.php`).
3. **Upload Compiled Frontend Assets:** `public/js/*`, `public/css/*`, `public/mix-manifest.json` (freshly built via `npm run production`).
4. **Permissions & Cache Clear:** Ensure `storage/app/tmp_images` is writable, then run `php artisan config:clear && php artisan cache:clear`.
5. **Post-Deploy Smoke Tests:**
   - Product `1:1` square crop upload & gallery delete.
   - Category & Brand `1:1` WebP upload.
   - Profile `1:1` square save (with circular thumbnail preview).
   - Store logo & Dashboard banner (`landscape`) WebP upload + PDF invoice logo check.
   - Subscription PDF receipt upload (remains PDF on `local_protected`).

---

## 2. Rollback Plan
- Because **no DB migrations** and **no bulk media conversions** were performed, rollback consists solely of restoring the pre-deploy PHP files and `public/js/*`, `public/css/*`, `public/mix-manifest.json` from the pre-deploy tarball and clearing Laravel config/route/view caches. All existing `media` rows and URLs remain 100% compatible.
