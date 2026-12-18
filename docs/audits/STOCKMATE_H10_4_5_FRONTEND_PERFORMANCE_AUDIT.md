# StockMate H10.4.5 — Read-Only Frontend Performance Audit

**Audit Date:** 2026-12-07  
**Worktree:** `/Users/macminim4/Projects/Stock_Mate_H10_4_5_Audit` (`audit/h10-4-5-frontend-performance`)  
**Verified Base `origin/main` SHA:** `5972129d6d24c63ca0ab79eff3caf24d6f7625e2` (H10.4.4 PR #13 merged)  
**Final Verdict:** **READY FOR IMPLEMENTATION** *(Next recommended phase: H10.4.5 — CSS Extraction & LTR/RTL Split + `TopSellingProduct.js` redundant `moment/min/locales.min` removal)*

---

## 1. Executive Summary

Across H10.4.1–H10.4.4, StockMate's initial entry (`public/js/app.js`) dropped from `8.75 MiB` (`1,922.8 KB` gz) to **`1,916,205 B` (`1.83 MiB` raw / `413,728 B` `404.0 KB` gz)**—a **78.5% gzip reduction**—and the POS shell (`app.js` + `admin-app`) dropped to **`3,359,241 B` (`729,247 B` gz)**.

This post-H10.4.4 read-only audit identifies **8 remaining evidence-backed findings** (`0` P0, `3` P1, `3` P2, `2` P3):
- **P1 (`H10.4.5-P1-01`):** `349,031 B` of duplicate LTR + RTL CSS is still inlined into `public/js/app.js` via `style-loader` (`App.js:168-179` synchronous `require()` + `webpack.mix.js:38-41` commented-out CSS extraction), plus per-chunk inlined CSS across `22` async chunks.
- **P1 (`H10.4.5-P1-02`):** `dashboard.a5cd2b8a.js` (`1.35 MB` raw / `368.5 KB` gz) still bundles **135** Moment.js `defineLocale(` definitions solely because `TopSellingProduct.js:14` explicitly imports `"moment/min/locales.min"`.
- **P1 (`H10.4.5-P1-03`):** `public/assets/images/` contains three unoptimized hero/support JPEGs totaling **21.45 MB** (`support-img-1.jpeg` `8.38 MB`, `support-img-2.jpeg` `6.56 MB`, `support-img-3.jpeg` `6.51 MB`), plus a `1.50 MB` `choose-bg.png` and `371.5 KB` favicons.
- **P2 (`H10.4.5-P2-01`):** `CreateSubProductModal.js:10` uses `import { upperCase } from "lodash"`, pulling full `lodash` into `products.7ffdc8a4.js` (`1.12 MB` raw).
- **P2 (`H10.4.5-P2-02`):** `package.json` retains `3` Bootstrap wrappers (`react-bootstrap-v5`, `react-bootstrap`, `reactstrap`), `3` carousel libraries (`swiper`, `react-id-swiper`, `react-elastic-carousel`), `2` chart libraries (`echarts` + `chart.js`), and unused `faker` / `fortawesome`.
- **P2 (`H10.4.5-P2-03`):** `25` `page[size]=0` unpaginated frontend API requests and `0` `React.memo` optimizations in `resources/pos/src/frontend/` (POS product grid re-renders on cart updates).
- **P3 (`H10.4.5-P3-01`):** `resources/views/web/app.blade.php:15` loads Google Fonts (`Poppins`) without `preconnect` or `&display=swap`.
- **P3 (`H10.4.5-P3-02`):** `47` `addEventListener` vs `42` `removeEventListener` calls across `resources/pos/src/` (`5` unmatched listeners to audit for long-shift POS memory hygiene).

---

## 2. Repository Safety, Scope & Known Limitations

- **Read-Only Confirmation:** Zero application files, `package.json`, `package-lock.json`, `composer.*`, generated assets, or other worktrees were modified; zero production DB/server access occurred.
- **Limitations:** Brotli (`br`) CLI/module and live Chrome Core Web Vitals (LCP, CLS, INP) were not measured in this CLI audit.

---

## 3. Multi-Tenant & Security Observations

- `AdminApp.js` (`prepareRoutes(config)`), `ProtectedRoute`, `SubscriptionAccountGuard`, `SuperAdminApp` role checks, and backend Laravel `role_or_permission` / `tenant` middleware remain intact. Future CSS extraction, image optimization, and `TopSellingProduct.js` cleanup must not alter any route guards or tenant scoping.

---

## 4. Prioritized Findings Register

| ID | Priority | File(s) & Location | Evidence | Impact | Risk | Recommended Fix | Complexity | Phase |
|---|---|---|---|---|---|---|---|---|
| **H10.4.5-P1-01** | **P1** | `App.js:168-179`, `webpack.mix.js:38-41` | `349,031 B` CSS inlined in `app.js` (LTR+RTL) + per-chunk CSS | Bloats `app.js` & blocks parallel CSS caching | Medium | Extract LTR & RTL CSS via Mix `<link>` tags | Medium | **H10.4.5** |
| **H10.4.5-P1-02** | **P1** | `TopSellingProduct.js:14` | `import "moment/min/locales.min"` -> `135` locales in `dashboard` | `~200+ KB` raw wasted in `dashboard` chunk | Low | Remove `moment/min/locales.min` import (app already loads all 9) | Low | **H10.4.5** |
| **H10.4.5-P1-03** | **P1** | `public/assets/images/support-img-{1,2,3}.jpeg`, `choose-bg.png` | `21.45 MB` across 3 JPEGs + `1.50 MB` PNG | Slow landing/CMS loads & repo bloat | Low | Compress/resize to WebP/optimized JPEG (`<200 KB`) | Low | **H10.4.6** |
| **H10.4.5-P2-01** | **P2** | `CreateSubProductModal.js:10` | `import { upperCase } from "lodash"` | Pulls full `lodash` into `products` chunk | Low | Replace with `lodash/upperCase` or `.toUpperCase()` | Low | **H10.4.6** |
| **H10.4.5-P2-02** | **P2** | `package.json` | `faker`, `fortawesome`, `3` Bootstrap & `3` carousel libs | Extra install/bundle overhead | Medium | Remove unused `faker`/`fortawesome`; consolidate `reactstrap` | Medium | **H10.4.6** |
| **H10.4.5-P2-03** | **P2** | `resources/pos/src/frontend/`, `store/action/*` | `0` `React.memo` in POS; `25` `page[size]=0` calls | POS re-render & large-tenant payload overhead | Low–Med | Memoize POS product card & debounce search | Low–Med | **H10.4.7** |
| **H10.4.5-P3-01** | **P3** | `resources/views/web/app.blade.php:15` | Google Fonts without `preconnect` / `display=swap` | Render-blocking font CSS | Low | Add `preconnect` + `&display=swap` | Low | **H10.4.5** |
| **H10.4.5-P3-02** | **P3** | `resources/pos/src/` | `47` `addEventListener` vs `42` `removeEventListener` | Potential minor listener retention | Low | Audit & add cleanup returns on `useEffect` | Low | **H10.4.7** |
