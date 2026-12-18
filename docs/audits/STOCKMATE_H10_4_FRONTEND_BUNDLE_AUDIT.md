# StockMate H10.4 — Frontend Bundle Optimization & Architecture Audit

**Audit Date:** 2026-12-06  
**Worktree:** `/Users/macminim4/Projects/Stock_Mate_H10_4_Audit` (detached HEAD, READ-ONLY)  
**Baseline `origin/main` SHA:** `415692f36832d7d17a1304e01bd80d8c9d3912ef` (includes PR #9 H10.3 merge)  
**Overall Verdict:** **READY WITH CONDITIONS** (Safe, high-impact optimization is ready once chunk content-hashing, ErrorBoundary/reload fallback, and CSS extraction/RTL split safeguards are in place)

---

## 1. Executive Summary

StockMate's React 17 SPA (`resources/pos/src/index.js`) is compiled by **Laravel Mix 6 / Webpack 5** (`webpack.mix.js`)—**not Vite**—into a single monolithic minified entry bundle:

- `public/js/app.js`: **9,180,040 B (8.75 MiB / 9.18 MB)** raw, **1,968,979 B (1,922.8 KB / 1.88 MiB)** gzip (`compresslevel=6`).
- `public/js/chunks/node_modules_howler_dist_howler_js.js`: **108,485 B (0.10 MB)** raw, **22,871 B (22.3 KB)** gzip.
- Total JS in `public/js/`: **9,293,662 B (8.86 MB)** raw, **1,993,459 B (1.90 MB)** gzip.
- Extracted CSS in `public/css/`: **0 B** (`mix.sass(...)` is commented out in `webpack.mix.js`, so CSS/SCSS is inlined into `public/js/app.js` via `style-loader`).

Every visitor—including unauthenticated `/login` users and cashiers on `/user/pos`—currently downloads, parses, and evaluates **154 eagerly imported routes** (`147` static imports in `resources/pos/src/routes.js`), **all 10 locale JSON files**, **~271 Moment.js locale definitions**, **both LTR and RTL full stylesheets (~476 KB CSS-loader payloads in `app.js`)**, **both `echarts` and `chart.js`**, **`react-quill`**, **3 React Bootstrap packages**, and **all SuperAdmin / CMS / Reports modules**.

---

## 2. Current Frontend Architecture

- **Build System:** Laravel Mix `^6.0.6` (`webpack.mix.js`), Webpack 5, React `^17.0.2`, Redux `^4.1.2` + `redux-thunk` + `redux-persist` (`whitelist: ['updateLanguage', 'loginUser', 'cart']`). Note: `vite.config.js` does not exist; `react-scripts` (`^4.0.3`) is present in `devDependencies` alongside `mix`.
- **Laravel Entry Point:** `resources/views/web/app.blade.php` loads `<script src="{{ mix('js/app.js') }}"></script>` and Google Fonts (`Poppins:300,400,500,600,700`).
- **SPA Routing:** `routes/web.php` maps `/login`, `/register`, `/forgot-password`, `/reset-password/{any?}`, `/user/{any?}`, and `/admin/{any?}` to `view('web.app')`.
- **Client Routing:** `App.js` statically imports `AdminApp.js` and `SuperAdminApp.js`, both of which statically import `routes.js` (`926` lines, `147` static imports, `154` route entries).
- **Code Splitting:** **Zero** `React.lazy` or `Suspense` usage exists in `resources/pos/src/`. Only `reportWebVitals.js` (commented out in `index.js`) uses `import('web-vitals')`.

---

## 3. Actual Bundle Sizes (Directly Measured)

| Asset | Raw Size | Gzip Size (`level=6`) | Notes |
|---|---:|---:|---|
| `public/js/app.js` | **9,180,040 B** (`8.75 MiB`) | **1,968,979 B** (`1,922.8 KB`) | Minified (`382` lines), no `.map` file |
| `public/js/chunks/node_modules_howler_dist_howler_js.js` | **108,485 B** (`0.10 MB`) | **22,871 B** (`22.3 KB`) | Only dynamic chunk currently emitted |
| `public/js/app.js.LICENSE.txt` | **5,137 B** | **1,609 B** | Extracted license comments |
| `public/assets/js/custom/custom.js` | **833 B** | — | Small secondary Mix entry |
| `public/css/` | **0 B** | **0 B** | CSS is embedded in `app.js` via `style-loader` |

**Measurement Limitations:**
- Brotli (`br`) CLI/module was unavailable in this environment; Brotli sizes were not measured.
- No live browser DevTools/Lighthouse profiling or production `npm run production` rebuild was executed (per READ-ONLY audit rules; `node_modules` resides in `/Users/macminim4/Projects/Stock_Mate/node_modules`, not the clean audit worktree).

---

## 4. Largest Dependency Analysis

### A. Installed Size (`node_modules` in `/Users/macminim4/Projects/Stock_Mate`) & Actual Usage in `resources/pos/src/`

| Package | `node_modules` Size | Import Count (non-test) | Bundle Impact / Finding |
|---|---:|---:|---|
| `echarts` + `zrender` | `39.54 MB` + `3.92 MB` | `3` files (`echarts-for-react`) | Imports full `echarts` instead of `echarts/core`; bundled eagerly on `/login` & `/user/pos` |
| `chart.js` + `react-chartjs-2` | `1.12 MB` | `3` files | Duplicate charting library alongside `echarts` |
| `moment` | `4.03 MB` | `76` files | **271 `defineLocale(` calls** bundled in `public/js/app.js` despite `App.js` only importing `ar` & `vi` |
| `@fortawesome/free-solid-svg-icons` + `free-brands` | `5.53 MB` + `2.19 MB` | `111` + `1` files | Named imports across 111 files; also unused `fortawesome` (`0.0.1-security`) & `@fortawesome/fontawesome-free` (`11.28 MB`) in `package.json` |
| `bootstrap` + `react-bootstrap-v5` + `react-bootstrap` + `reactstrap` | `8.25` + `1.63` + `1.31` + `3.21 MB` | `151` + `84` + `4` files | **3 overlapping React Bootstrap wrappers** bundled together |
| `quill` + `react-quill` | `2.20 MB` + `0.39 MB` | `7` files | Heavy rich-text editor (`ql-editor` / `Quill` verified in `app.js`), used only in Email Templates & SuperAdmin CMS |
| `libphonenumber-js` + `react-phone-input-2` | `7.93 MB` + `0.41 MB` | `3` + `3` files | Heavy phone metadata bundled eagerly |
| `swiper` + `react-id-swiper` + `react-elastic-carousel` | `4.28 MB` + `0.31 MB` | `1` + `2` + `1` files | **3 carousel libraries**; `swiper-container` / `swiper-slide` verified in `app.js` |
| `react-data-table-component` | `0.64 MB` | `1` file (`ReactDataTable.js`) | `rdt_Table` (`381` matches in `app.js`) |
| `faker` | `9.60 MB` | `0` files | Listed in production `dependencies` (unused in `src/`, `0` matches in `app.js`) |

### B. Embedded CSS & Locale Bloat in `public/js/app.js`
- **Inline CSS (`css-loader` + `style-loader`):** `34` `css-loader` modules totaling **476,073 B** of raw CSS strings inside `public/js/app.js`.
- **Duplicate LTR + RTL CSS:** `App.js` `selectCSS()` (`L166-177`) uses synchronous `require(...)` for **both** RTL (`style.rtl.css` `258,560 B`, `custom.rtl.css` `90,011 B`, `frontend.rtl.css`) and LTR (`style.css` `258,686 B`, `custom.css` `90,185 B`, `frontend.css`), forcing Webpack to bundle **both** sets (~`697 KB` across those 4 modules alone).
- **Eager Locale JSONs:** All 10 locale files (`resources/pos/src/locales/*.json`, ~`600 KB` raw on disk; `54–59 KB` minified each in `app.js`) are statically imported in `locales/index.js`.

---

## 5. Code-Splitting & Lazy-Loading Findings

All 154 routes in `routes.js` are statically imported:
- **Cashier / POS users (`/user/pos`)** eagerly download SuperAdmin CMS, Plans, Subscriptions, Audit Logs, Email Templates (`react-quill`), Reports, and Dashboard charts (`echarts`, `chart.js`).
- **Unauthenticated users (`/login`, `/register`)** download the entire `8.75 MiB` application before rendering the login form.
- **Safe Splitting Boundaries:**
  1. `SuperAdminApp` (`AdminDashboard`, `front-cms/*`, `plans/*`, `subscriptions/*`, `modules/*`, `audit-logs/*`, `private-offers/*`) — isolated to `ROLES.SUPER_ADMIN`.
  2. `AdminApp` route groups:
     - **POS Checkout** (`pos`, `PosMainPage`) — keep fast/preloaded for cashiers.
     - **Dashboard & Analytics** (`dashboard`, `echarts`/`chart.js`).
     - **Reports** (`reports/*`, stock/sale/purchase/profit-loss/register reports).
     - **Sales & Quotations & Returns**.
     - **Purchases & Purchase Returns**.
     - **Inventory** (`products`, `variations`, `units`, `brands`, `categories`, `adjustments`, `transfers`, `warehouses`).
     - **Settings, Email Templates (`react-quill`), Currencies, Stores, Subscription Portal (`ComparePlan` / `ManageSubscription`)**.
     - **Customers & Suppliers**.

---

## 6. Runtime Performance Findings

- **Initial JS Parse/Compile Cost:** Parsing and executing `8.75 MiB` (`1.88 MiB` gzip) of synchronous JS on a single `<script src="{{ mix('js/app.js') }}">` blocks the main thread before React mounts `<App />`.
- **Render-Blocking Font:** `web.app.blade.php` loads Google Fonts (`Poppins`) synchronously in `<head>` without `display=swap` or `preconnect` hints.
- **Inline Style Injection:** `style-loader` injects 34 CSS modules via `<style>` tags at runtime during JS evaluation instead of parallel `<link rel="stylesheet">` caching.
- **Memoization & Lazy Images:** `207` `React.memo`/`useMemo`/`useCallback` occurrences exist across `resources/pos/src/`, and only `10` `loading="lazy"` image attributes exist.
- **Browser Profiling Limitation:** Core Web Vitals (LCP, TBT, INP) and exact main-thread parse timings require Chrome DevTools / Lighthouse against a running server and were not fabricated.

---

## 7. Build & Deployment Compatibility (Hostinger Shared Hosting)

- **CRITICAL (`chunkFilename` without hash):** `webpack.mix.js` (`L29`) configures `output: { chunkFilename: 'js/chunks/[name].js' }` **without `[contenthash]`**, while `public/.htaccess` (`L51`) sets `ExpiresByType application/javascript "access plus 1 month"`. Enabling `React.lazy` without adding `[contenthash:8]` to `chunkFilename` will cause **1-month stale chunk caching** and `ChunkLoadError` after deployments!
- **SPA Fallback & 404 Chunks:** `public/.htaccess` serves existing files (`!-f`) directly via Apache/LiteSpeed and routes missing paths to `index.php`. If an old tab requests a deleted chunk after a deploy, `index.php` returns HTML instead of JS, throwing `ChunkLoadError` unless caught by a React `ErrorBoundary` with controlled page reload.
- **Compression:** `public/.htaccess` enables `mod_deflate` (gzip) for `application/javascript` and `text/css` (`L45-47`).

---

## 8. POS & Multi-Tenant Regression Risks

- **POS Checkout Stability:** `PosMainPage` and `cart` (`redux-persist`) must remain responsive; splitting POS routes must not delay modal/receipt/payment interactions once inside `/user/pos`.
- **Auth, Permissions & Subscription Guards:** `AdminApp.js` (`prepareRoutes`, `ProtectedRoute`, `SubscriptionAccountGuard`) and `SuperAdminApp.js` gate routes dynamically using `config` and `allConfigData`. Route-level `React.lazy` wrappers must wrap `<Routes>` or individual `route.ele` inside `<Suspense>` **without** altering `prepareRoutes()` filtering or `allConfigData.is_expired` redirects.
- **Global CSS Order:** Extracting CSS or lazy-loading `custom.rtl.css` vs `custom.css` must preserve cascade order (`bootstrap` -> `style.css`/`style.rtl.css` -> `custom.css` -> `stockmate-theme.css` -> `freshmart-premium.css` -> `stockmate-orange-ui.css`) so POS/Admin layouts do not regress visually.

---

## 9. Prioritized Findings (P0 / P1 / P2 / P3)

| Priority | Finding | Status | Evidence |
|---|---|---|---|
| **P0** | Monolithic `8.75 MiB` (`1.88 MiB` gzip) `public/js/app.js` with **0** route-level `React.lazy` splitting across 154 routes | **Confirmed** | `routes.js` (`147` static imports), `public/js/app.js` (`9,180,040 B`) |
| **P0** | `chunkFilename: 'js/chunks/[name].js'` has **no content hash** while `.htaccess` caches JS for **1 month** (blocks safe code-splitting until fixed) | **Confirmed** | `webpack.mix.js:29`, `public/.htaccess:51` |
| **P1** | Both full LTR and RTL CSS (`~476 KB` CSS-loader payloads, `~697 KB` modules) inlined into `app.js` via `style-loader` & `selectCSS()` `require()` | **Confirmed** | `App.js:166-177`, `public/js/app.js` modules `25243`, `82394`, `98442`, `45509` |
| **P1** | **271** Moment.js `defineLocale(` definitions bundled into `app.js` despite only `ar` and `vi` imported | **Confirmed** | `public/js/app.js` scan, `App.js:24-25` |
| **P1** | Full `echarts` (`echarts-for-react` default import) + duplicate `chart.js` both bundled eagerly | **Confirmed** | `PlanDistributionChart.jsx`, `TopCustomersChart.js`, `TopSellingProductChart.js`, `DashboardChart.jsx` |
| **P2** | All 10 locale JSON files (`~500+ KB` minified) bundled eagerly in `locales/index.js` | **Confirmed** | `public/js/app.js` JSON modules (`60953`, `96010`, `19029`, etc.) |
| **P2** | Overlapping UI/carousel/unused packages (`react-bootstrap` + `react-bootstrap-v5` + `reactstrap`; `swiper` + `react-elastic-carousel`; unused `faker` in `dependencies`) | **Confirmed** | `package.json`, import audit across `resources/pos/src/` |
| **P3** | Google Fonts (`Poppins`) missing `preconnect` / `display=swap`; sparse `loading="lazy"` on product images (`10` occurrences) | **Confirmed** | `resources/views/web/app.blade.php:15`, `grep` scan |

---

## 10. Recommended Optimization Architecture

1. **Fix Chunk Hashing & Error Recovery First:**
   - Update `webpack.mix.js` `output.chunkFilename` to `'js/chunks/[name].[contenthash:8].js'` and `publicPath: '/'`.
   - Wrap `<AdminApp />` / `<SuperAdminApp />` `<Routes>` in a `ChunkErrorBoundary` + `<Suspense fallback={<TopProgressBar />}>` that handles `ChunkLoadError` gracefully (single guarded reload).
2. **Route-Level Code Splitting (`React.lazy`):**
   - Split `SuperAdminApp` and `AdminApp` lazily in `App.js`.
   - Convert `routes.js` `ele` components into `React.lazy(() => import(/* webpackChunkName: "..." */ ...))` grouped by domain (`pos`, `dashboard`, `reports`, `sales`, `purchases`, `inventory`, `settings-cms`, `superadmin`).
   - Keep `Login`, `ForgotPassword`, `ResetPassword`, `Register` lightweight so `/login` loads in `< 300–500 KB` gzip.
3. **Webpack `IgnorePlugin` for Moment Locales & Tree-Shaken ECharts:**
   - Add `new webpack.IgnorePlugin({ resourceRegExp: /^\.\/locale$/, contextRegExp: /moment$/ })` in `webpack.mix.js` (relying on explicit `import 'moment/locale/ar'` and `import 'moment/locale/vi'` in `App.js`).
   - Switch `echarts-for-react` imports to `echarts-for-react/lib/core` with only required `echarts/charts` (`PieChart`, `BarChart`) and `echarts/components`.
4. **Extract CSS & Split RTL (`MiniCssExtractPlugin` / Mix `.sass()`):**
   - Extract LTR vs RTL CSS via Mix so users only download the active direction stylesheet as cacheable `<link>` assets.

---

## 11. Expected Benefits & Measurable Targets (Estimates)

- **Directly Measured Baseline:** `public/js/app.js` = `8.75 MiB` raw / `1.88 MiB` gzip.
- **Estimated Post-Phase 1–2 Initial Entry (`app.js`):**
  - Removing Moment locales (`~180–220 KB` raw) + ECharts tree-shaking (`~700 KB–1 MB` raw) + moving `react-quill`, `echarts`, `chart.js`, SuperAdmin, Reports, and secondary CRUD routes into lazy chunks + lazy-loading RTL/locale JSONs is **estimated** to reduce initial `public/js/app.js` by **55%–70%** (to ~`2.5–3.8 MiB` raw / ~`550–850 KB` gzip), with `/login` and `/user/pos` avoiding SuperAdmin/Reports/CMS payloads entirely.
  - *Note:* Exact post-split chunk sizes must be measured directly via `npm run production` during implementation.

---

## 12. Regression Test Plan

- **Frontend Jest Tests (`resources/pos/src/__tests__/`, `68` existing test files):** Verify `AdminApp` `prepareRoutes()`, `SuperAdminApp`, `ProtectedRoute`, `SubscriptionAccountGuard`, and POS checkout components render cleanly with `React.lazy` + `<Suspense>` mocks/wrappers.
- **Backend / API Tests (`phpunit`):** Verify `routes/web.php` SPA entry routes (`/login`, `/user/pos`, `/admin/dashboard`) continue returning HTTP `200` with `mix('js/app.js')`.
- **Build & Manifest Verification:** Verify `npm run production` completes cleanly, `public/mix-manifest.json` resolves `/js/app.js`, all `public/js/chunks/*.[contenthash:8].js` files exist, and no broken relative imports remain.
- **Browser / QA Verification:** Test cold load on `/login`, login -> `/user/pos` -> checkout flow, `/user/dashboard` (charts), `/user/reports/*`, `/admin/dashboard` (SuperAdmin), and hard refresh on nested routes (`/user/sales`, `/admin/plans`).

---

## 13. Safe Phased Implementation Roadmap

1. **H10.4 Phase 1 (Low Risk, High Impact): Build & Route Splitting Foundation**
   - Add `[contenthash:8]` to `webpack.mix.js` `chunkFilename`, add `Moment` `IgnorePlugin`, wrap `App.js` / `AdminApp.js` / `SuperAdminApp.js` in `ChunkErrorBoundary` + `Suspense`, and `React.lazy`-split `SuperAdminApp`, Reports, Email Templates (`react-quill`), and secondary `AdminApp` routes.
2. **H10.4 Phase 2 (Medium Risk): ECharts Tree-Shaking & Locale Dynamic Loading**
   - Switch 3 `echarts-for-react` components to `echarts/core` + `echarts-for-react/lib/core`; load non-English locale JSONs dynamically on language selection.
3. **H10.4 Phase 3 (Higher Visual Risk — Requires Full Visual QA): CSS Extraction & Dependency Consolidation**
   - Extract LTR vs RTL CSS via Mix (`mix.sass()` / `<link>`), remove unused `faker` from `dependencies`, and consolidate `reactstrap` / `react-bootstrap` / carousel duplicates.
