# StockMate H10.4.3 — Frontend Optimization Roadmap

**Baseline:** `origin/main` @ `c12043759b2559be87c37f584699ba2d24f63653`  
**Current Entry (`public/js/app.js`):** `2,628,029 B` (`2.51 MiB`) raw / `567,765 B` (`554.5 KB`) gz  
**Current POS Shell (`app.js` + `admin-app`):** `6,277,544 B` (`5.99 MiB`) raw / `1,293,762 B` (`1,263.4 KB`) gz

---

## Phase H10.4.3 — Chart Library & Moment Locale Quick Wins
- **Scope:**
  - Add `webpack.IgnorePlugin({ resourceRegExp: /^\.\/locale$/, contextRegExp: /moment$/ })` in `webpack.mix.js` (preserving explicit `moment/locale/ar` and `moment/locale/vi` in `App.js`).
  - Switch `TopCustomersChart.js`, `TopSellingProductChart.js`, and `PlanDistributionChart.jsx` from full `echarts-for-react` to `echarts-for-react/lib/core` + `echarts/core` (`PieChart`/`BarChart`, `TooltipComponent`, `LegendComponent`, `CanvasRenderer`).
- **Expected Benefits:** Eliminates ~130 unused Moment locales from `app.js` and `dashboard`; cuts `dashboard.js` (`1.59 MB`) and `superadmin-core.js` (`2.25 MB`) by an estimated `400–700 KB` raw each.
- **Risk Level:** **Low**
- **Files Likely Affected:** `webpack.mix.js`, `TopCustomersChart.js`, `TopSellingProductChart.js`, `PlanDistributionChart.jsx`.
- **Required Tests:** `npm run production`, isolated Playwright smoke test on `/user/dashboard`, `/admin/dashboard`, and Arabic/Vietnamese date formatting.
- **Backend / DB Changes Needed:** None.

## Phase H10.4.4 — Tenant Route Splitting (`admin-app` Decomposition) & Dynamic Locales
- **Scope:**
  - Lazy-load secondary CRUD route groups in `resources/pos/src/routes.js` (`Sales`, `Purchases`, `Products`, `Customers/Suppliers`, `Quotations`, `Adjustments/Transfers`, `Settings/Roles/Users`), keeping `PosMainPage` eager for POS cashiers.
  - Dynamically load non-English locale JSONs in `resources/pos/src/locales/index.js` on language selection.
- **Expected Benefits:** Cuts `/user/pos` `admin-app` download (`3.65 MB` raw / `726 KB` gz) by an estimated `50%–65%`; removes ~`450 KB` of unused locale JSONs from initial `app.js`.
- **Risk Level:** **Low–Medium** (must preserve `AdminApp.js` `prepareRoutes()`, `ProtectedRoute`, `IntlProvider` fallback to `en`, and `ChunkErrorBoundary`).
- **Files Likely Affected:** `resources/pos/src/routes.js`, `resources/pos/src/locales/index.js`, `resources/pos/src/App.js`.
- **Required Tests:** `npm run production`, isolated Playwright smoke test on `/login`, `/user/pos`, `/user/sales`, `/user/products`, and language switching.
- **Backend / DB Changes Needed:** None.

## Phase H10.4.5 — CSS Extraction & LTR/RTL Split
- **Scope:**
  - Extract LTR vs RTL CSS via Laravel Mix (`public/css/app.css`, `public/css/app-rtl.css`) or dynamic CSS chunks instead of bundling both inside `public/js/app.js` via `style-loader`.
  - Add `<link rel="preconnect">` and `&display=swap` for Poppins in `resources/views/web/app.blade.php`.
- **Expected Benefits:** Removes `~349 KB+` of inline CSS from `app.js`, enables parallel browser CSS caching, and eliminates duplicate RTL CSS for LTR users.
- **Risk Level:** **Medium** (CSS cascade order across `style.react.scss`, `freshmart-premium.css`, `stockmate-orange-ui.css`, and `custom.css` must be visually verified).
- **Files Likely Affected:** `webpack.mix.js`, `resources/pos/src/App.js`, `resources/views/web/app.blade.php`.
- **Required Tests:** Full visual QA across `/login`, `/user/pos` (LTR + `ar` RTL), `/user/dashboard`, and `/admin/dashboard`.
- **Backend / DB Changes Needed:** None.

## Phase H10.4.6 — Dependency Cleanup & Runtime Leak Audit
- **Scope:**
  - Remove provably unused packages (`faker`, `fortawesome`) after verifying CI/tests.
  - Audit the `5` unmatched `addEventListener` calls and `25` `page[size]=0` endpoints for long-running POS session memory stability.
  - Design entitlement-aware lazy loading boundaries for future industry-specific SaaS modules.
- **Expected Benefits:** Cleaner `package.json`, reduced memory growth in 8-hour POS shifts, and multi-industry bundle isolation.
- **Risk Level:** **Medium**
- **Backend / DB Changes Needed:** Only if specific `page[size]=0` endpoints are later paginated/cached.
