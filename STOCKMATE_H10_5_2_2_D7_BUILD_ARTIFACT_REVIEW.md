# StockMate H10.5.2.2-D7 — Build Artifact & Webpack Warning Review

**Date:** 2026-12-07
**Worktree:** `/Users/macminim4/Projects/Stock_Mate_H10_5_2_2_D6_Lockfile` (`fix/h10-5-2-2-d6-npm-lockfile-repair`)
**Baseline (`origin/main`):** `36b4692545cbdf03af591fffec63d41f0e563362`
**Final Recommendation:** **`READY FOR PR`**

---

## 1. Four Webpack Warnings (Pre-Existing, Non-D6)

All 4 warnings emitted by `npm run prod` are **pre-existing** `postcss-loader` / `autoprefixer` deprecation notices for `color-adjust: exact;` in `.form-check-input[type=checkbox]`:
1–2. `resources/pos/src/assets/css/style.css:2942:3` (`Replace color-adjust to print-color-adjust`) — emitted twice across loader passes.
3–4. `resources/pos/src/assets/css/style.rtl.css:2940:3` (`Replace color-adjust to print-color-adjust`) — emitted twice across loader passes.
None were introduced by adding `typescript@4.9.5` or building under Node `22.23.5`.

---

## 2. Baseline Comparison & Generated Artifact Conventions

- **Repo Tracking Convention:** Git history (`7deedf5`, `a8a24fa`, `6b2d640`, `25bd4b0`, `6151227`) confirms StockMate commits compiled `public/js/app.js`, `public/mix-manifest.json`, `public/js/chunks/*.js`, and `public/js/chunks/*.js.LICENSE.txt` directly to `main`, and removes superseded hashed chunk/license files when replaced.
- **Exact Bundle Diff (`npm run prod` vs `36b4692`):**
  - Out of `97` entries in `public/mix-manifest.json`, **30 JS chunks kept identical baseline hashes** (`dashboard`, `locale-*`, `sales`, `reports`, etc.).
  - **Only `public/js/app.js` and 4 chunks** (which import `brand_logo.png` / `productCategory_logo.jpeg` updated in H10.5.2.2-C-1) received new hashes, and all 4 new hashes (`02b03fee`, `b009ccf2`, `23644f64`, `910a5be2`) are referenced in `public/js/app.js` and `public/mix-manifest.json`:
    - `admin-app.7aedda1d.js` -> `admin-app.02b03fee.js`
    - `products.800cab0c.js` -> `products.b009ccf2.js`
    - `superadmin-cms.0b2d8c02.js` -> `superadmin-cms.23644f64.js`
    - `superadmin-settings.953e5ea9.js` -> `superadmin-settings.910a5be2.js`
  - Stale H10.5.2.2-A entries (`/images/logo/fevicon.png`, `/images/logo/store-mate-logo.webp`) were cleanly pruned from `public/mix-manifest.json`.
- **Leak & Source-Map Scan:** Zero `sourceMappingURL` or `/Users/macminim4` local paths in `public/js/app.js` or any of the 4 new chunks.

---

## 3. `package.json` & `package-lock.json` Diff Verification

- **`package.json`:** `+1` line only (`"typescript": "4.9.5"` in `devDependencies`).
- **`package-lock.json`:** `Added: ['node_modules/typescript']`, `Removed: []`, `Version-changed: []` — **zero** unrelated upgrades.

---

## 4. Exact Proposed PR File List

1. **Lockfile & Dependency Fix:** `package.json`, `package-lock.json`
2. **Updated Manifest & Entry Bundle:** `public/mix-manifest.json`, `public/js/app.js`
3. **4 New Hashed Chunks (+ 4 `.LICENSE.txt`):**
   - `public/js/chunks/admin-app.02b03fee.js` (+ `.LICENSE.txt`)
   - `public/js/chunks/products.b009ccf2.js` (+ `.LICENSE.txt`)
   - `public/js/chunks/superadmin-cms.23644f64.js` (+ `.LICENSE.txt`)
   - `public/js/chunks/superadmin-settings.910a5be2.js` (+ `.LICENSE.txt`)
4. **4 Superseded Old Chunks (+ 4 `.LICENSE.txt`, remove on PR commit per repo convention):**
   - `public/js/chunks/admin-app.7aedda1d.js` (+ `.LICENSE.txt`)
   - `public/js/chunks/products.800cab0c.js` (+ `.LICENSE.txt`)
   - `public/js/chunks/superadmin-cms.0b2d8c02.js` (+ `.LICENSE.txt`)
   - `public/js/chunks/superadmin-settings.953e5ea9.js` (+ `.LICENSE.txt`)
5. **Reports:** `STOCKMATE_H10_5_2_2_D6_LOCKFILE_REPAIR_REPORT.md`, `STOCKMATE_H10_5_2_2_D7_BUILD_ARTIFACT_REVIEW.md`

---

## 5. Remaining Risks

- Minimal: `react-scripts test` requires `SKIP_PREFLIGHT_CHECK=true` due to `babel-loader` `8.2.5` vs `8.1.0` hoisting; `ERESOLVE` peer warnings remain non-fatal under `npm ci`.
