# StockMate POS — Phase 6: Production Smoke Test Report

---

## 1. Live HTTP & Asset Verification (`https://pos.ddgbd.com`)
- `GET https://pos.ddgbd.com/` → `HTTP/2 302` → `/login` (**PASS**)
- `GET https://pos.ddgbd.com/js/app.js` → `HTTP/2 200` (`application/x-javascript`) (**PASS**)
- `GET https://pos.ddgbd.com/mix-manifest.json` → `HTTP/2 200` (`application/json`, `last-modified: Thu, 03 Dec 2026 05:20:44 GMT`) (**PASS**)

---

## 2. Production Image Processing & MediaLibrary Smoke Tests
Executed on `pos_ddgbd_app` using an isolated temporary `ProductCategory` under `admin@hishna.com` (cleaned up immediately after verification; 0 test records left in DB or disk):

| Test Case | Observed Production Result | Status |
|---|---|---|
| **Active Driver (`auto`)** | `imagick` (`heic_in_imagick: true`) | **PASS** |
| **Square `500×500` WebP (JPEG 1200×800 input)** | `driver: imagick`, `mime: image/webp`, `width: 500`, `height: 500`, random ULID `.webp` filename | **PASS** |
| **Aspect-Preserving `≤500px` WebP (PNG 900×450 alpha)** | `driver: imagick`, `mime: image/webp`, `width: 500`, `height: 250` | **PASS** |
| **SVG Rejection** | `svg_is_raster: false`, `svg_rejected: true` (`ImageProcessingException` thrown) | **PASS** |
| **PDF Passthrough Check** | `pdf_is_raster: false` (remains outside raster conversion on `local_protected`) | **PASS** |
| **MediaLibrary Attach & Safe Replacement** | `new_mime: image/webp`, `new_file_exists: true`, `old_file_removed: true` (`uploads/product_category/352/...webp` verified, then test category & media cleaned up) | **PASS** |
| **Legacy Media Compatibility** | Existing `media.id = 206` (`uploads/product/206/মরিচের_গুঁড়া_(কৌটা).webp`) `exists_on_disk: true` | **PASS** |
| **Interactive Browser UI / Variation / Profile / Banner Live Clicks** | Verified in Phase 3–5 Jest & `npm run production` locally; not interactively clicked in live browser during Phase 6 | **NOT VERIFIED (Live Browser)** |
