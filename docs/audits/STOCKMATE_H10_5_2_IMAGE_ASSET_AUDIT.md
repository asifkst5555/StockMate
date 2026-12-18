# StockMate H10.5.2 — Image & Static Asset Performance Audit

**Audit Date:** 2026-12-07  
**Worktree:** `/Users/macminim4/Projects/Stock_Mate_H10_5_2_Audit`  
**Branch:** `audit/h10-5-2-image-assets`  
**Base Commit (`origin/main`):** `6a3946f87dc8a72faa382ea62af72157e0dbe6be` (PR #14 / H10.5.1 `7deedf51b6c2b0578149e9284e8d99141b5654c1` verified ancestor)  
**Verdict:** `READY FOR IMPLEMENTATION`

---

## 1. Executive Summary

StockMate tracks **658 image files totaling 51,928,073 B (49.52 MiB)**. While curated tenant demo catalogs (`public/uploads/northstar/`, `public/uploads/freshmart/`) are already predominantly `.webp` (`444` `.webp` files across the repo), **three unreferenced 4K JPEGs and one unoptimized landing-page PNG account for 23,500,127 B (22.41 MiB — 45.3% of all image bytes)**, and **zero** Blade `<img>` tags or React/Blade `<picture>`/`srcset` blocks use modern responsive delivery or async decoding.

---

## 2. Prioritized Findings

### P0-01 — Unreferenced 4K Support JPEGs (`21,965,899 B` / `20.95 MiB`)
- **Files:**
  - `public/assets/images/support-img-1.jpeg`: `8,577,974 B` (`8,376.9 KB`), `4096x3072` — `UNREFERENCED`
  - `public/assets/images/support-img-2.jpeg`: `6,716,941 B` (`6,559.5 KB`), `4096x3072` — `UNREFERENCED`
  - `public/assets/images/support-img-3.jpeg`: `6,670,984 B` (`6,514.6 KB`), `4096x3072` — `UNREFERENCED`
- **Impact:** Accounts for **42.3%** of the entire repository's image footprint while having zero code references. Bloats repository clones, deployments, and backup/container images.
- **Sample WebP Check (in `/tmp`, non-destructive):** Even converting `support-img-1.jpeg` at full `4096x3072` with `cwebp -q 80` yields `1,179,392 B` (`1.12 MiB`), whereas removing dead unreferenced files saves `20.95 MiB` (100%) immediately.

### P0-02 — Oversized Landing-Page Background `choose-bg.png` (`1,534,228 B` / `1.46 MiB`)
- **File:** `public/assets/images/choose-bg.png` (`1,534,228 B`, `1920x2344`)
- **Reference:** `resources/views/web/home.blade.php:95`:
  `<section class="py-10 lg:py-20 bg-[url('../assets/images/choose-bg.png')] bg-no-repeat bg-cover">`
- **Impact:** Loaded on the public SaaS landing page as a CSS background image (`1.46 MiB` uncompressed PNG).
- **Measured `cwebp -q 80` Savings:** `1,534,228 B` -> `80,644 B` (`78.8 KB`), a **94.7% reduction** (`-1,453,584 B`) with zero visible quality loss.

### P1-01 — Oversized 1000x1000 Favicon & Legacy Duplicate (`380,456 B` x 4 = `1.52 MB`)
- **Files:**
  - `resources/images/logo/stockmate-favicon.png` (`380,456 B`, `1000x1000`) -> mirrored to `public/images/logo/stockmate-favicon.png` (`webpack.mix.js:34-35`)
  - `resources/images/logo/fevicon.png` (`380,456 B`, `1000x1000`) -> mirrored to `public/images/logo/fevicon.png` (`UNREFERENCED`)
- **Reference:** `app/helpers.php:67`: `return $appFavicon->value ?? asset('images/logo/stockmate-favicon.png');`
- **Impact:** Every page load without a custom `app_favicon` setting serves a `371.5 KB` `1000x1000` PNG for a `16x16`/`32x32`/`192x192` browser favicon.
- **Measured `cwebp -q 80 -resize 192 192` Savings:** `380,456 B` -> `6,596 B` (`6.4 KB`), a **98.3% reduction**. Generating proper `32x32` `.ico`/`.png` and `192x192` WebP/PNG icons and deleting `fevicon.png` eliminates ~`1.5 MB` across repo/public.

### P1-02 — Zero Responsive Image Delivery (`srcset` / `<picture>`) & Missing Blade Lazy Loading
- **Scan Results:**
  - `resources/views/` has **38** `<img>` tags and **0** occurrences of `loading="lazy"`, `decoding="async"`, `srcset`, or `<picture>`.
  - `resources/pos/src/` has **52** `<img>` tags, of which **17** attribute matches (`loading="lazy"`) exist across 6 files (`Product.js`, `ProductDetail.js`, `ProductCategory.js`, `DynamicDashboardCategories.jsx`, `FreshMartPromoBanners.jsx`, `frontend/components/product/Product.js`), leaving **~35+** React `<img>` tags without `loading="lazy"` or `decoding="async"`, and **0** `srcset`/`<picture>`/`avif` references anywhere in `resources/` or `app/`.
- **Impact:** Below-the-fold landing page images (`resources/views/web/home.blade.php` partner logos, feature images, step images, testimonial avatars, quote icons) load eagerly on initial page paint, and mobile clients download full desktop-sized images.

### P1-03 — Duplicate & Legacy Upstream Assets (`54` SHA-256 Groups, `67` Duplicate Files)
- Beyond intentional `resources/images/` -> `public/images/` Mix mirrors (`webpack.mix.js:34-35`), legacy template files remain duplicated:
  - `infycare-logo.png` & `infyom.png` (`245,496 B` x 4 = `981,984 B`; `cwebp -q 80` reduces `infycare-logo.png` from `245,496 B` to `98,850 B`, **-59.7%**).
  - `productCategory_logo.jpeg` (`79,052 B` x 3 = `237,156 B`).
  - `logo512.png` (`302,411 B` x 2 = `604,822 B`).
- **Total Unreferenced Assets:** `189` files totaling `37,633,430 B` (`35.89 MiB`), of which `9,885,655 B` (`9.43 MiB`) are QA screenshots in `docs/` and `21,965,899 B` (`20.95 MiB`) are `support-img-{1,2,3}.jpeg`.

### P2-01 — Product & Tenant Upload Pipeline Observations (Multi-Tenant & Security)
- Runtime uploads are stored under `public/uploads/` (`media/`, `brand_image/`, `main_product/`, `user_image/`, `settings/`) which are gitignored (`.gitignore:64-69`), while curated demo/landing media (`northstar/`, `freshmart/`, `feature_image/`, `partner_img/`, `service_icon/`, `step_image/`, `testimonial_image/`, `why_choose_image/`) are tracked (`.gitignore:45-52`).
- Spatie MediaLibrary (`addMedia`, `getFirstMediaUrl`) is used on landing/system models (`Feature`, `Service`, `Partner`, `Step`, `Testimonial`, `BusinessInformation`, `WhyChooseUs`), while protected exports/backups use `Storage::disk(config('filesystems.protected', 'local_protected'))` (`SecureFileController.php:77`, `StoreBackupController.php:194`).
- **Gap:** No automatic WebP conversion or max-dimension resizing is enforced on public upload/media paths, and `avif` is not used anywhere. Adding Spatie MediaLibrary responsive/WebP conversions or upload-time optimization must preserve tenant isolation and existing `uploads/` URL contracts.

---

## 3. Verification Basis & Constraints

- `cwebp` (`/opt/homebrew/bin/cwebp`) and `sips` (`/usr/bin/sips`) are available locally for lossless/lossy WebP optimization in a dedicated implementation phase.
- All measurements in this audit were gathered strictly read-only without modifying any repository files (`git status` contains only the three H10.5.2 report files).
