# StockMate H10.5.2 — Image & Static Asset Inventory

**Audit Date:** 2026-12-07  
**Worktree:** `/Users/macminim4/Projects/Stock_Mate_H10_5_2_Audit`  
**Branch:** `audit/h10-5-2-image-assets`  
**Base Commit (`origin/main`):** `6a3946f87dc8a72faa382ea62af72157e0dbe6be` (PR #14 / H10.5.1 `7deedf51b6c2b0578149e9284e8d99141b5654c1` verified ancestor)  
**Scope:** Strictly read-only scan of all image assets across the repository (excluding `.git`, `vendor`, `node_modules`).

---

## 1. Executive Totals

- **Total Image Files Scanned:** `658`
- **Total Disk Footprint:** `51,928,073 B` (`49.52 MiB`)
- **Duplicate SHA-256 Hash Groups:** `54` groups (`67` duplicate files total)
- **Unreferenced Image Files:** `189` files totaling `37,633,430 B` (`35.89 MiB`, `72.5%` of total image bytes)

---

## 2. Breakdown by Format

| Format | File Count | Total Bytes | Total Size (MiB) | Share of Bytes |
|---|---:|---:|---:|---:|
| `.jpeg` | 6 | 22,203,055 | 21.17 MiB | 42.8% |
| `.png` | 181 | 16,869,625 | 16.09 MiB | 32.5% |
| `.webp` | 444 | 12,612,628 | 12.03 MiB | 24.3% |
| `.svg` | 23 | 211,993 | 0.20 MiB | 0.4% |
| `.ico` | 4 | 30,772 | 0.03 MiB | 0.1% |
| **Total** | **658** | **51,928,073** | **49.52 MiB** | **100.0%** |

---

## 3. Breakdown by Directory

| Directory | File Count | Total Bytes | Total Size (MiB) | Notes |
|---|---:|---:|---:|---|
| `public/assets` | 47 | 24,650,111 | 23.51 MiB | Dominated by `support-img-{1,2,3}.jpeg` (20.95 MiB) & `choose-bg.png` (1.46 MiB) |
| `public/uploads` | 464 | 12,831,759 | 12.24 MiB | Curated demo & branding uploads (`northstar/`, `freshmart/`, landing media; mostly `.webp`) |
| `docs` | 41 | 9,885,655 | 9.43 MiB | QA screenshots (`docs/northstar-usa-qa/`, `docs/freshmart-visual-qa/`, `docs/freshmart-qa-screenshots/`) |
| `public/images` | 62 | 2,123,218 | 2.02 MiB | Runtime icons/logos, partially copied from `resources/images` via `webpack.mix.js:34-35` |
| `resources/images` | 14 | 1,409,926 | 1.34 MiB | Source images copied into `public/images` by Laravel Mix |
| `resources/pos` | 21 | 598,838 | 0.57 MiB | React POS assets (`resources/pos/src/assets/images/`, `resources/pos/public/`) |
| `public` (root) | 8 | 428,397 | 0.41 MiB | Includes `public/logo512.png` (`302,411 B`) |
| `public/barcode-images` | 1 | 169 | 0.00 MiB | Minimal placeholder/test barcode |

---

## 4. Top 15 Largest Images

| # | Size (Bytes) | Human Size | Dimensions | Path | Reference Status |
|---:|---:|---:|---|---|---|
| 1 | 8,577,974 | 8,376.9 KB | `4096x3072` | `public/assets/images/support-img-1.jpeg` | `UNREFERENCED` |
| 2 | 6,716,941 | 6,559.5 KB | `4096x3072` | `public/assets/images/support-img-2.jpeg` | `UNREFERENCED` |
| 3 | 6,670,984 | 6,514.6 KB | `4096x3072` | `public/assets/images/support-img-3.jpeg` | `UNREFERENCED` |
| 4 | 1,534,228 | 1,498.3 KB | `1920x2344` | `public/assets/images/choose-bg.png` | `refs=1` (`resources/views/web/home.blade.php:95`) |
| 5 | 679,793 | 663.9 KB | `1440x900` | `docs/northstar-usa-qa/usa-02-store-switching-1440x900.png` | `UNREFERENCED` (QA doc) |
| 6 | 674,744 | 658.9 KB | `1440x900` | `docs/northstar-usa-qa/usa-01-dashboard-1440x900.png` | `UNREFERENCED` (QA doc) |
| 7 | 658,502 | 643.1 KB | `1440x900` | `docs/freshmart-visual-qa/after/after-dashboard-1440x900.png` | `UNREFERENCED` (QA doc) |
| 8 | 570,113 | 556.8 KB | `768x1024` | `docs/northstar-usa-qa/usa-10-tablet-dashboard-768x1024.png` | `UNREFERENCED` (QA doc) |
| 9 | 550,032 | 537.1 KB | `768x1024` | `docs/freshmart-visual-qa/after/after-tablet-dashboard-768x1024.png` | `UNREFERENCED` (QA doc) |
| 10 | 445,262 | 434.8 KB | `780x1688` | `docs/freshmart-qa-screenshots/13-mobile-responsive-390x844.png` | `UNREFERENCED` (QA doc) |
| 11 | 380,456 | 371.5 KB | `1000x1000` | `resources/images/logo/stockmate-favicon.png` | `refs=1` (`app/helpers.php:67`) |
| 12 | 380,456 | 371.5 KB | `1000x1000` | `resources/images/logo/fevicon.png` | `UNREFERENCED` |
| 13 | 380,456 | 371.5 KB | `1000x1000` | `public/images/logo/stockmate-favicon.png` | `refs=1` (`app/helpers.php:67`) |
| 14 | 380,456 | 371.5 KB | `1000x1000` | `public/images/logo/fevicon.png` | `UNREFERENCED` |
| 15 | 334,481 | 326.6 KB | `1440x900` | `docs/northstar-usa-qa/usa-03-pos-1440x900.png` | `UNREFERENCED` (QA doc) |

---

## 5. Key Duplicate Hash Groups (Selected Highest-Impact)

Across `54` SHA-256 duplicate groups (`67` duplicate files total):

| File Size | Copies | Paths | Cause / Observation |
|---:|---:|---|---|
| `380,456 B` | 4 | `resources/images/logo/fevicon.png`, `resources/images/logo/stockmate-favicon.png`, `public/images/logo/fevicon.png`, `public/images/logo/stockmate-favicon.png` | `fevicon.png` is an unused typo/legacy copy of `stockmate-favicon.png`; `webpack.mix.js:34-35` mirrors `resources/images` to `public/images` |
| `302,411 B` | 2 | `resources/pos/public/logo512.png`, `public/logo512.png` | CRA/React public asset mirrored to `public/logo512.png` |
| `245,496 B` | 4 | `resources/images/infycare-logo.png`, `resources/images/infyom.png`, `public/images/infycare-logo.png`, `public/images/infyom.png` | Legacy upstream template branding duplicated & mirrored |
| `79,052 B` | 3 | `resources/images/productCategory_logo.jpeg`, `resources/pos/src/assets/images/productCategory_logo.jpeg`, `public/images/productCategory_logo.jpeg` | Same JPEG stored in 3 places |
