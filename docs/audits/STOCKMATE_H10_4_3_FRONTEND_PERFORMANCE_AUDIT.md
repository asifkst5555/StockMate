# StockMate H10.4.3 — Frontend Performance Optimization Audit (READ-ONLY)

**Audit Date:** 2026-12-07  
**Audit Worktree:** `/Users/macminim4/Projects/Stock_Mate_H10_4_3_Audit` (`audit/h10-4-3-frontend-performance`)  
**Baseline `origin/main` SHA:** `c12043759b2559be87c37f584699ba2d24f63653` (includes PR #10 H10.4.1 & PR #11 H10.4.2)  
**Mode:** Strictly READ-ONLY (no source, config, dependency, or database modifications)

---

## 1. Executive Summary

H10.4.1 and H10.4.2 successfully reduced StockMate's initial entry bundle (`public/js/app.js`) from `8.75 MiB` (`1,922.8 KB` gz) to **`2,628,029 B` (`2.51 MiB` raw / `567,765 B` `554.5 KB` gz)** and eliminated the `ReferenceError: _ is not defined` crash. However, **5 major measured optimization opportunities** remain:

1. **`admin-app.ff0137c5.js` (`3,649,515 B` raw / `725,997 B` gz):** Cashiers opening `/user/pos` still download all non-split tenant CRUD modules (`Sales`, `Purchases`, `Product`, `Customers`, `Suppliers`, `Quotations`, `Adjustments`, `Transfers`, `Settings`, `Roles`, `Users`) eagerly inside `admin-app`.
2. **Duplicate LTR + RTL CSS Inlined in `app.js` (`~349 KB+` CSS-loader strings):** `selectCSS()` in `App.js:168-179` uses synchronous `require()` for both LTR and RTL stylesheets, and `webpack.mix.js` has CSS extraction commented out.
3. **271 Moment.js Locales Bundled:** `136` `defineLocale(` calls sit in `public/js/app.js` and `135` in `dashboard.279fa049.js` because `webpack.mix.js` lacks `IgnorePlugin` for `moment/locale`.
4. **Full `echarts` + `chart.js` Duplication in Dashboard & SuperAdmin:** `dashboard.279fa049.js` (`1.59 MB` raw / `473 KB` gz) and `superadmin-core.3f14f338.js` (`2.25 MB` raw / `624 KB` gz) each bundle full `echarts-for-react` alongside `chart.js`.
5. **Eager Locale JSONs (`9` files, `~588 KB` raw on disk) & Overlapping Libraries:** All `9` UI locale JSONs are statically imported in `app.js`; `package.json` includes `3` React Bootstrap wrappers, `3` carousel packages, and unused `faker` (`^5.5.3`).

---

## 2. H10.4.1 & H10.4.2 Baseline Verification (Directly Measured)

| Metric | H10.4.1 Baseline | H10.4.2 (`c120437`) Measured | Notes |
|---|---:|---:|---|
| `public/js/app.js` (raw) | `2,610,795 B` | **`2,628,029 B`** (`2.51 MiB`) | `+17,234 B` (`+0.66%`) from explicit `lodash/isEmpty` & `lodash/cloneDeep` |
| `public/js/app.js` (gzip `level=6`) | `562,981 B` | **`567,765 B`** (`554.5 KB`) | `+4,784 B` (`+0.85%`) |
| Total JS files (`public/js/**/*.js`) | `20` | **`20`** (`20,536,800 B` raw / `4,631,556 B` gz) | Includes `app.js` + `19` files in `public/js/chunks/` |
| Brotli sizes | — | Not measured | `brotli` Python module / CLI unavailable in environment |
| Lazy imports (`App.js` / `routes.js` / `adminRoutes.js`) | `71/71` | **`71/71` (`missing=[]`)** | `2` + `29` + `40` targets verified on disk |
| Runtime chunk hashes in `app.js` | `18/18` | **`18/18` (`missing=[]`)** | `mix-manifest.json`: `/js/app.js?id=1d78b9405f43035c872c836a3830a853` |
| Bare `_.` usages in `resources/pos/src/` | `46` files | **`0`** | Verified across all `.js`/`.jsx` files |

### Top Chunks in `public/js/` (`c120437`)
- `public/js/chunks/admin-app.ff0137c5.js`: `3,649,515 B` (`725,997 B` gz)
- `public/js/app.js`: `2,628,029 B` (`567,765 B` gz)
- `public/js/chunks/superadmin-core.3f14f338.js`: `2,246,870 B` (`623,725 B` gz)
- `public/js/chunks/dashboard.279fa049.js`: `1,588,907 B` (`473,215 B` gz)
- `public/js/chunks/superadmin-cms.a37be9b8.js`: `1,416,589 B` (`306,081 B` gz)
- `public/js/chunks/superadmin-users.239652aa.js`: `1,367,382 B` (`318,033 B` gz)
- `public/js/chunks/superadmin-shared.fc65b32e.js`: `1,323,511 B` (`293,211 B` gz)

---

## 3. Chart Library Usage Matrix

| Component | Route / Chunk | Library Used | Import Pattern |
|---|---|---|---|
| `TopCustomersChart.js` | `/user/dashboard` (`dashboard`) | `echarts-for-react` | Full `import ReactECharts from 'echarts-for-react'` |
| `TopSellingProductChart.js` | `/user/dashboard` (`dashboard`) | `echarts-for-react` | Full `import ReactECharts from 'echarts-for-react'` |
| `LineChart.js` | `/user/dashboard` (`dashboard`) | `chart.js` + `react-chartjs-2` | Tree-shaken `Chart.js` + `{ Line }` |
| `ThisWeekSalePurchaseChart.js` | `/user/dashboard` (`dashboard`) | `chart.js` + `react-chartjs-2` | Tree-shaken `Chart.js` + `{ Bar }` |
| `PlanDistributionChart.jsx` | `/admin/dashboard` (`superadmin-core`) | `echarts-for-react` | Full `import ReactECharts from "echarts-for-react"` |
| `DashboardChart.jsx` | `/admin/dashboard` (`superadmin-core`) | `chart.js` + `react-chartjs-2` | Tree-shaken `Chart.js` + `{ Bar, Line }` |

- **Key Finding:** Neither `echarts` nor `chart.js` is in `public/js/app.js` or `admin-app.ff0137c5.js` (POS checkout pays `0 B` for charts). However, **both** `dashboard.279fa049.js` and `superadmin-core.3f14f338.js` bundle the entire `echarts` library (`13` `echarts` markers each) because `echarts-for-react` default export pulls in all chart types/renderers instead of `echarts/core` + `echarts-for-react/lib/core`.

---

## 4. Moment.js & Locale Audit

- **Moment Locales:** `136` `defineLocale(` calls in `public/js/app.js` and `135` in `dashboard.279fa049.js` (`271` total). `App.js:24-25` only imports `moment/locale/ar` and `moment/locale/vi`, yet Webpack bundles all ~130+ locales because `webpack.mix.js` has no `IgnorePlugin({ resourceRegExp: /^\.\/locale$/, contextRegExp: /moment$/ })`.
- **Locale JSONs:** `resources/pos/src/locales/` has `9` JSON files (`ar.json` `70K`, `bn.json` `92K`, `cn.json` `55K`, `en.json` `63K`, `fr.json` `63K`, `gr.json` `60K`, `sp.json` `62K`, `tr.json` `60K`, `vi.json` `65K` = `~588 KB` raw) all statically imported by `locales/index.js` into `app.js`.
- **Date Migration Risk:** Replacing `moment` (`76` files, `react-datepicker`, POS receipts, reports, `bn`/`ar`/`vi` formatting) carries **high regression risk**; adding `webpack.IgnorePlugin` for unused `moment/locale` files (while keeping `ar` and `vi` explicit, and optionally `bn` if needed) is **low-risk** and immediately removes ~130 unused locales.

---

## 5. CSS, Styling & Font Audit

- **Inline CSS in `app.js`:** `webpack.mix.js` has `mix.sass(...)` commented out (`L38-41`), so `style-loader` injects CSS into `<style>` tags at JS runtime (`13` matched `css-loader` string modules = `349,031 B` in `app.js`).
- **Duplicate LTR + RTL Styles:** `App.js:168-179` `selectCSS()` uses synchronous `require(...)` for both `*.rtl.css` (`custom.rtl.css`, `style.rtl.css`, `frontend.rtl.css`) and LTR (`custom.css`, `style.css`, `frontend.css`), bundling both full themes into `app.js`.
- **Google Fonts:** `resources/views/web/app.blade.php:15` loads `https://fonts.googleapis.com/css?family=Poppins:300,400,500,600,700` without `preconnect` or `&display=swap`.

---

## 6. Dependency & Duplicate Package Audit (`package.json`)

- **3 React Bootstrap Wrappers:** `react-bootstrap-v5` (`151` files), `react-bootstrap` (`84` files), `reactstrap` (`4` files).
- **3 Carousel Libraries:** `swiper` (`1` file), `react-id-swiper` (`2` files), `react-elastic-carousel` (`1` file).
- **2 Charting Libraries:** `echarts` (`39.54 MB` in `node_modules`) + `chart.js` (`1.12 MB`).
- **Unused / Dev-Only:** `faker` (`^5.5.3`, `0` imports in `src/`), `fortawesome` (`0.0.1-security`, `0` imports), `@fortawesome/fontawesome-free` (`0` JS imports).

---

## 7. React Runtime, Network & Multi-Tenant Safety

- **Unpaginated `page[size]=0` Calls:** `25` API action calls pass `page[size]=0` (e.g., `storeAction.js:17`, warehouse/customer/product dropdowns). While `getPageSize()` (H10.1) caps backend pagination, large tenants still trigger heavy initial list payloads on mount.
- **Polling & Event Listeners:** `6` `setInterval()` usages (`NotificationBellDropdown.js:70` visibility-gated, `Header.js:87` `30s` clock with cleanup, `LiveClock.js`, `ImportProductFrom.js`, `PaymentSuccess.jsx`, `PaymentFailed.jsx`). `47` `addEventListener(` vs `42` `removeEventListener(` calls across `resources/pos/src/` warrant a targeted leak audit.
- **Multi-Tenant & Industry Isolation:** `admin-app.ff0137c5.js` (`3.65 MB` raw / `726 KB` gz) still bundles all tenant CRUD modules together; future industry-specific modules should use route/entitlement-aware `React.lazy` chunks so tenants never download modules outside their plan/industry.
- **Browser Core Web Vitals Limitation:** LCP, CLS, and INP were not measured in this CLI audit (no synthetic values fabricated).

---

## 8. Prioritized Findings (P0 / P1 / P2 / P3)

| ID | Sev | Location | Evidence & Impact | Proposed Solution | Risk |
|---|---|---|---|---|---|
| **H10.4.3-P1-01** | **P1** | `resources/pos/src/routes.js` | `admin-app.ff0137c5.js` is `3,649,515 B` (`726 KB` gz) because `Sales`, `Purchases`, `Product`, `Settings`, etc. are eager | Lazy-split secondary tenant CRUD routes while keeping `PosMainPage` eager | Low |
| **H10.4.3-P1-02** | **P1** | `App.js:168-179`, `webpack.mix.js:38-41` | Both LTR & RTL CSS bundled inline in `app.js` (`349 KB+` CSS-loader strings) | Extract LTR/RTL CSS via Mix `<link>` tags or dynamic `import()` | Medium |
| **H10.4.3-P1-03** | **P1** | `webpack.mix.js`, `App.js:22-25` | `136` `defineLocale(` in `app.js` + `135` in `dashboard` (`271` total) | Add `webpack.IgnorePlugin` for `moment/locale`, keep `ar`/`vi` explicit | Low |
| **H10.4.3-P1-04** | **P1** | `TopCustomersChart.js`, `TopSellingProductChart.js`, `PlanDistributionChart.jsx` | Full `echarts` bundled in both `dashboard` (`1.59 MB`) and `superadmin-core` (`2.25 MB`) | Switch to `echarts/core` + `echarts-for-react/lib/core` (or consolidate on `chart.js`) | Low–Med |
| **H10.4.3-P2-01** | **P2** | `resources/pos/src/locales/index.js` | All `9` locale JSONs (`~588 KB` raw) bundled eagerly in `app.js` | Dynamically `import()` non-default locale JSONs on language selection | Low |
| **H10.4.3-P2-02** | **P2** | `package.json` | Unused `faker`, `fortawesome`, `@fortawesome/fontawesome-free`; `3` Bootstrap & `3` carousel libs | Remove provably unused packages; consolidate `reactstrap`/`react-bootstrap` | Medium |
| **H10.4.3-P3-01** | **P3** | `resources/views/web/app.blade.php:15`, `resources/pos/src/` | Google Fonts missing `preconnect`/`display=swap`; `5` unmatched `addEventListener` calls | Add font hints; audit `addEventListener` cleanup | Low |
