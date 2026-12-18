# StockMate H10.5.2.2-B — Legacy Infyom Branding Usage Report

**Audit Date:** 2026-12-07
**Worktree:** `/Users/macminim4/Projects/Stock_Mate_H10_5_2_2_B_Audit`
**Branch:** `audit/h10-5-2-2-b-pwa-legacy-assets`
**Base Commit (`origin/main`):** `c8e23965ed776a6c4fc6850dfbccc96410d1f1e9`
**Mode:** Strictly Read-Only Audit

---

## 1. Legacy Asset Duplicate Group

All four files are **byte-for-byte identical**:

- **SHA-256:** `2b7cb1a42159f2011e4f48d2a3bee45cd2d0ab882449e53f49b1d9d63fc8ce84`
- **Dimensions & Format:** `3275×2183` PNG (`alpha=yes`)
- **Size:** `245,496 B` each (`981,984 B` / `959.0 KB` total across 4 files)
  1. `public/images/infycare-logo.png`
  2. `resources/images/infycare-logo.png`
  3. `public/images/infyom.png`
  4. `resources/images/infyom.png`

---

## 2. Full-Repository Reference Search

Case-insensitive search across the entire repository (excluding `.git`, `vendor`, `node_modules`) for `infycare-logo`, `infycare_logo`, `infyom.png`, `infyom_logo`, and `infycare`:

- **Runtime Code (`app/`, `config/`, `database/`, `resources/`):** **0 references**.
  - Historical branding defaults in `app/helpers.php` (`getAppFaviconUrl()`), `app/Models/SadminSetting.php`, and `app/Models/Setting.php` were previously migrated from `images/infyom.png` to `images/logo/stockmate-favicon.png` and `images/logo/logo-black.webp` (confirmed by `STOCKMATE_BRANDING_AUDIT.md:13-14`).
- **Build Manifest (`public/mix-manifest.json:77-78`):**
  - `"/images/infycare-logo.png": "/images/infycare-logo.png?id=92c7108552a4832001d49bb262794c78"`
  - `"/images/infyom.png": "/images/infyom.png?id=92c7108552a4832001d49bb262794c78"`
  - Auto-generated solely by `mix.copyDirectory('resources/images', 'public/images')` in `webpack.mix.js:34-35`; `mix()` is never called for `/images/*` anywhere in Blade or PHP.
- **Documentation / Reports Only:**
  - `STOCKMATE_BRANDING_AUDIT.md:13-14`
  - `STOCKMATE_H10_5_2_2_A_IMPLEMENTATION_REPORT.md:21, 79`

---

## 3. Classification & External/Database Risk

- **Classification:** Legacy unused upstream template assets (`infycare-logo.png` from InfyCare upstream; `infyom.png` from InfyOm POS upstream). Not referenced by any tenant/SuperAdmin UI or seeder in the current codebase.
- **Residual Database Risk (`infyom.png`):** If an older production/staging database has a `settings` or `sadmin_settings` row that persisted the literal string `images/infyom.png` before rebranding, deleting `public/images/infyom.png` would 404 for that stored path until DB values are checked/updated. `infycare-logo.png` has no historical StockMate runtime usage record at all.
