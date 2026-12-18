# StockMate H10.5.1 — Moment Locale Bundle Optimization Report

**Worktree:** `/Users/macminim4/Projects/Stock_Mate_H10_5_1_Moment`  
**Branch:** `fix/h10-5-1-moment-dashboard-locales`  
**Base `origin/main` SHA:** `5972129d6d24c63ca0ab79eff3caf24d6f7625e2` (H10.4.4 PR #13 merged)  
**Final Verdict:** **PASS — READY FOR REVIEW** (Uncommitted, Unpushed, No PR)

---

## 1. Investigation Findings
- `resources/pos/src/components/dashboard/TopSellingProduct.js:14` explicitly imported `"moment/min/locales.min"`, bundling `135` Moment.js locale definitions (`~233 KB` raw) into the `dashboard` chunk even though `App.js:26-27` (`ar`, `vi`) and `resources/pos/src/locales/locales.js` (`fr`, `bn`, `gr`, `sp`, `tr`, `cn`) already provide all 9 supported application locales.
- Removing line 14 preserves `moment().locale(languageCode).format("MMMM")` (`TopSellingProduct.js:81`), English fallback, Arabic RTL, and all 9 locales.

## 2. Exact Source & Asset Changes
- `M` [`resources/pos/src/components/dashboard/TopSellingProduct.js`](file:///Users/macminim4/Projects/Stock_Mate_H10_5_1_Moment/resources/pos/src/components/dashboard/TopSellingProduct.js) (`-1` line: removed `import "moment/min/locales.min";`)
- `M public/js/app.js`, `M public/mix-manifest.json`, and updated hashed chunks in `public/js/chunks/` (`51` superseded H10.4.4 chunk/license files pruned).
- `package.json`, `package-lock.json`, `composer.json`, `composer.lock` untouched (`LOCKFILES_CLEAN`).

## 3. Before / After Bundle Measurements (Raw & Gzip `level=6`)

| Asset | Before (`5972129`) | After (`H10.5.1`) | Delta |
|---|---:|---:|---:|
| **`dashboard` chunk** | `1,348,792 B` / `368,549 B` gz (`135` locales) | **`1,115,655 B` / `312,268 B` gz (`0` locales)** | **`-233,137 B` (`-17.3%`) raw / `-56,281 B` (`-15.3%`) gz** |
| **`public/js/app.js`** | `1,916,205 B` / `413,728 B` gz (`3` locales) | `1,916,197 B` / `413,658 B` gz (`3` locales) | `-8 B` raw / `-70 B` gz |
| **`admin-app` chunk** | `1,443,036 B` / `315,519 B` gz | `1,443,105 B` / `315,560 B` gz | `+69 B` raw / `+41 B` gz |
| **Total JS (`36` files)** | `23,955,672 B` / `5,297,265 B` gz | **`23,723,025 B` / `5,241,030 B` gz** | **`-232,647 B` raw / `-56,235 B` gz** |

## 4. Build, Locale & Browser Verification
- **Build:** `npm ci --legacy-peer-deps && npm run production` succeeded (`0` errors, `4` pre-existing `autoprefixer` warnings).
- **Playwright Browser Smoke Test (`/tmp/stockmate_smoke_h1051.sqlite`):**
  - `/user/dashboard` loaded `app.js` + `admin-app.7aedda1d.js` + `dashboard.c8f8cd0c.js` (`200`).
  - Tested `en`, `bn`, `ar` (`dir="rtl"`), `vi`, `fr`, `gr`, `sp`, `tr`, `cn` on `/user/dashboard`: all `8` non-English locale chunks loaded HTTP `200` with `0` `pageerror`s, `0` Moment locale errors, and `0` failed chunks.
- **Limitations:** Jest suite was not run (no `test` script or Jest/Babel config in `package.json`).
