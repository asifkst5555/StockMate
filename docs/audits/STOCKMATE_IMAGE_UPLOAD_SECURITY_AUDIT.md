# StockMate POS — Image Upload Security & Performance Audit

**Audit Scope:** Local Docker / Host PHP + Hostinger Production (`pos.ddgbd.com`) + Laravel Backend + React Frontend

---

## 1. Confirmed Security Vulnerabilities & Gaps

| Severity | Finding | Location | Risk & Impact | Required Mitigation |
|---|---|---|---|---|
| **HIGH** | **Stored SVG Upload Allowed** | `StoreDashboardController.php:264,334,434` (`mimes:jpeg,png,jpg,webp,svg`) & `MultipleImage.js:76` (`accept=...svg`) | SVG files are XML documents capable of embedding `<script>` / `onload=` payloads. Serving them from `public/uploads/` enables **Stored XSS** in the application origin. | Remove `svg` from all `mimes` rules and React `accept` attributes; enforce raster-only MIME + magic-byte signature validation (`JPEG`, `PNG`, `GIF`, `WebP`, plus `HEIC`/`HEIF` only when Imagick decodes & re-encodes to WebP). |
| **MEDIUM** | **No Server-Side Re-Encoding or EXIF Stripping** | All repositories/controllers using `addMedia()` directly | Uploaded JPEGs/PNGs are stored raw: embedded EXIF GPS/camera metadata leaks user privacy, and polyglot payloads appended after image headers survive untouched. | Route every uploaded raster image through `ImageProcessingService` to decode, auto-orient, crop/resize, strip all EXIF/XMP/IPTC metadata, and re-encode as fresh WebP. |
| **MEDIUM** | **No Decompression Bomb (Pixel Dimension) Guard** | All Form Requests (only `max:2048` or `max:5120` KB file size checked; no `max_width`/`max_height` check) | A small `200 KB` PNG with `20000×20000` dimensions requires `~1.6 GB` RAM to decode in GD/Imagick, causing **OOM crashes / PHP worker exhaustion** on Hostinger shared hosting. | Inspect `getimagesize()` / `Imagick::pingImage()` *before* decoding; reject images exceeding safe pixel bounds (e.g., `max 8000×8000` / `40 MP`). |
| **MEDIUM** | **Missing `CustomPathGenerator` Cases** | `app/MediaLibrary/CustomPathGenerator.php` | `store_dashboard_banner` and `dashboard_category_image` fall off the `switch` without a `default:` branch, returning `null` path. | Add explicit cases for both collections plus a safe `default:` fallback (`Str::slug($media->collection_name) . '/' . $media->id . '/'`). |
| **LOW** | **Original Client Filenames Preserved** | Spatie MediaLibrary default `file_name` | Preserves user-supplied filenames (including spaces, Unicode NFD/NFC quirks, or long names) in public URLs. | Generate random UUID/ULID `.webp` filenames (`Str::ulid() . '.webp'`) inside `ImageProcessingService`. |

---

## 2. Verified Existing Security Controls (Preserve)
- **Cross-Tenant Delete Protection (`SEC-A2`):** `ProductAPIController::productImageDelete($mediaId)` validates `model_type` in `[MainProduct::class, Product::class]` and resolves the owner via `BelongsToTenant`-scoped query before deleting media.
- **Private Subscription Receipts:** `Subscription::ATTACHMENT` is stored on `local_protected` (`storage/app/private`) and served only through authenticated authorization checks (`SubscriptionAPIController.php:259`).
- **Store Dashboard Authorization:** `StoreDashboardController` calls `$this->resolveStore(...)` to verify the authenticated user owns the target `store_id`.

---

## 3. Performance & Resource Controls (Hostinger Shared Hosting + Local Docker)
1. **Memory & Pixel Ceiling:** Reject inputs `> 40 MP` before full raster decode; temporarily guard memory on Hostinger web workers (where `memory_limit` is typically lower than CLI's `2048M`).
2. **Temp File Cleanup:** Always process uploads in `sys_get_temp_dir()` / `storage_path('app/tmp_images')` inside `try { ... } finally { @unlink($tmpPath); }` so failed conversions never leak disk space.
3. **Concurrent Uploads:** Use unique `tempnam()` / UUID temp filenames per request so concurrent uploads in `MultipleImage` or multi-tenant traffic never collide.
4. **Output Size Optimization:** Standardizing to `500×500` WebP (quality `80–82`) reduces typical `1–4 MB` mobile photos down to `20–80 KB`, dramatically lowering Hostinger disk usage and POS catalog load times.
