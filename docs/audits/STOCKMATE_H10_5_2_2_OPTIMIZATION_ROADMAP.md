# StockMate H10.5.2.2 — Favicon & Logo Optimization Roadmap

**Audit Date:** 2026-12-07  
**Worktree:** `/Users/macminim4/Projects/Stock_Mate_H10_5_2_2_Audit`  
**Branch:** `audit/h10-5-2-2-favicon-logo`  
**Base Commit (`origin/main`):** `9f14bee94e58f75c4f5509f93e670e218a877754`

---

## 1. Optimization Feasibility & Sample Measurements

All sample measurements below were run non-destructively in `/tmp` on the audit worktree without modifying any repository files:

| Asset | Current Size | Measured / Target Optimization | Expected Savings | Browser Compatibility & Risk |
|---|---:|---|---:|---|
| `stockmate-favicon.png` (`1000x1000`) | `380,456 B` (x2) | **Measured (`sips -Z 192`):** `50,187 B` (`192x192` PNG) or **Measured (`sips -Z 64`):** `8,206 B` (`64x64` PNG). Note: `public/favicon.png` (`64x64`, `8,206 B`) and `public/logo192.png` (`192x192`, `50,187 B`) already exist! | **-330,269 B (-86.8%)** at `192x192` PNG, or **-372,250 B (-97.8%)** at `64x64` PNG | **Very Low Risk** if kept as PNG (preserving `type="image/png"` in Blade/bookmarks/Safari). Do **not** convert default `<link rel="icon">` fallback to WebP. |
| `fevicon.png` (2 copies: `resources/images/logo/`, `public/images/logo/`) | `380,456 B` (x2 = `760,912 B`) | Delete unreferenced typo duplicate | **-760,912 B (-100%)** | **Zero Risk** (0 references in codebase) |
| `infycare-logo.png` & `infyom.png` (4 copies) | `245,496 B` (x4 = `981,984 B`) | Delete unreferenced upstream template logos (after confirming no external/DB email template reference) | **-981,984 B (-100%)** | **Low Risk** (0 references in `app/`, `resources/`, `config/`, `database/`) |
| `public/logo512.png` & `resources/pos/public/logo512.png` | `302,411 B` (x2) | Lossy/quantized PNG optimization (`pngquant` / `oxipng`, **estimate** ~70–85% smaller -> ~50–90 KB) | **~420–500 KB** (estimated across 2 copies) | **Must stay PNG** (`manifest.json` PWA spec requires PNG for `512x512` & `192x192`). Do **not** convert to WebP. |
| `public/images/logo/{logo-black,logo-white,stockmate-logo}.webp` | `15.6 KB`–`20.4 KB` | Already WebP (`500x166`) | Minimal | **Leave untouched** (already optimized) |
| `store-mate-logo.webp` (2 copies) | `20,380 B` (x2 = `40,760 B`) | Delete unreferenced duplicate | **-40,760 B (-100%)** | **Zero Risk** (0 references) |
| `productCategory_logo.jpeg` (3 copies, `680x600`) | `79,052 B` (x3 = `237,156 B`) | **Measured (`cwebp -q 80 -m 6`):** `2,552 B` (`-96.8%`), or JPEG recompression | **~229 KB** (if WebP) | **Medium Risk**: imported directly by React JS (`import ... from '.../productCategory_logo.jpeg'`); requires updating JS imports & Webpack assets. |
| `brand_logo.png` (3 copies, `600x600`) | `25,561 B` (x3 = `76,683 B`) | **Measured (`cwebp -q 85 -m 6`):** `3,208 B` (`-87.4%`) | **~67 KB** (if WebP) | **Medium Risk**: imported by React JS & `BusinessInformation.php:25` fallback. |

---

## 2. Branding & Compatibility Constraints

1. **PWA & iOS Icons (`manifest.json`, `apple-touch-icon.png`, `logo192.png`, `logo512.png`):** Must remain PNG (`image/png`) for Safari/iOS home screen and Android/Chrome PWA installability.
2. **Favicon `<link rel="icon">`:** `app/helpers.php:67` is rendered in `<link rel="icon" type="image/png" href="{{ getAppFaviconUrl() }}">` (`app.blade.php:12`, `layouts/app.blade.php:18`, `email-verify.blade.php:9`). Keeping `stockmate-favicon.png` as a crisp `192x192` (or `64x64`) PNG guarantees universal browser tab & bookmark compatibility.
3. **Light vs. Dark Backgrounds:** `logo-black.webp` (light header/login/sidebar) and `logo-white.webp` (dark footer) serve distinct contrast contexts and must never be consolidated into one file.
4. **Tenant & SuperAdmin Branding Isolation:** `getAppFaviconUrl()`, `getAppLogoUrl()`, and `getStoreLogo()` resolve DB-configured `SadminSetting` / `Setting` / MediaLibrary URLs first and only fall back to static defaults when unset; tenant branding must remain untouched.

---

## 3. Recommended Implementation Scope

### H10.5.2.2-A — Safe Default Favicon Optimization & Legacy Cleanup (Recommended First PR)
- **Scope:**
  1. Right-size `resources/images/logo/stockmate-favicon.png` (and Mix-synced `public/images/logo/stockmate-favicon.png`) from `1000x1000` (`380,456 B`) to `192x192` PNG (`50,187 B`, **-86.8%**, identical to `logo192.png`, preserving Retina sharpness & `app/helpers.php:67` path) — or point `getAppFaviconUrl()` fallback to `public/favicon.png` (`8,206 B`, `64x64`).
  2. Remove verified-unreferenced duplicates: `fevicon.png` (2 copies, `-760,912 B`) and `store-mate-logo.webp` (2 copies, `-40,760 B`).
- **Risk:** Very Low (zero code/API contract changes, preserves `type="image/png"` and tenant/Sadmin DB overrides).

### H10.5.2.2-B — PWA PNG Quantization & Unused Upstream Logo Pruning (Separate Follow-Up)
- **Scope:** Quantize `logo512.png` / `logo192.png` / `apple-touch-icon.png` as PNGs using `pngquant`/`oxipng` (keeping PNG format), and verify/prune `infycare-logo.png`, `infyom.png`, and `public/assets/images/{logo,footer-logo,favicon}.png` after checking DB seeders/storage.
- **Risk:** Low–Medium (requires confirming no external/DB reference to legacy filenames).

### H10.5.2.2-C — React Default Placeholder Modernization (`productCategory_logo.jpeg`, `brand_logo.png`) (Defer / Investigate)
- **Scope:** Convert placeholder imports in React (`resources/pos/src/`) to WebP and rebuild `public/js/`.
- **Risk:** Medium (requires React/Mix bundle rebuild and Jest mock updates in `resources/pos/src/__tests__/`).
