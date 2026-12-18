# StockMate POS — Phase 5: Hostinger Compatibility & Performance Report

---

## 1. Hostinger Production Environment Parity (Phase 1 CLI Verified)
- **PHP Version:** `8.3.37`
- **Available Drivers:** `Imagick` (`WEBP: true`, `HEIC/HEIF: true`) + `GD` (`WebP Support: true`) + `exif_read_data` (`true`).
- **Driver Selection:** `ImageProcessingService::resolveDriver('auto')` selects **`imagick`** on Hostinger (supporting mobile HEIC/HEIF uploads + Lanczos resampling + `stripImage()`), with automatic **`gd`** fallback.
- **PHP CLI INI Observed in Phase 1:** `upload_max_filesize = 2048M`, `post_max_size = 2048M`, `memory_limit = 2048M`, `max_file_uploads = 20`. *(Note: Hostinger web SAPI / LiteSpeed limits may be stricter than CLI and should be checked post-deploy.)*

---

## 2. Performance & Stability Controls
- **Single-Pass Processing:** Images are cropped once on the client for UX/preview (bounded to max `1000px` canvas) and processed once on the backend into `≤500px` WebP (`quality = 82`).
- **Memory & Timeout Protection:** Header-only `pingImage()` / `getimagesize()` rejects oversized pixel dimensions (`> 40 MP` or `> 8000×8000`) before allocating pixel buffers.
- **Cleanup Guarantees:** Backend temp files (`storage/app/tmp_images`) are always unlinked in `finally`; frontend `URL.createObjectURL` handles are revoked on cancel, removal, and unmount.
- **No Existing Media Overhead:** Legacy JPG/PNG/WebP images are served directly without runtime re-encoding.
