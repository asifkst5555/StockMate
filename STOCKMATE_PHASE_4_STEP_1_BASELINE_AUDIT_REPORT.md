# STOCKMATE PHASE 4 — STEP 1: READ-ONLY BASELINE AUDIT REPORT

- **Project Path:** `/Users/macminim4/Projects/StockMate_Final`
- **Git Branch:** `fix/profit-calculation-and-user-role`
- **Base HEAD:** `429c46942e28f8ad5ec50cbb36c5b99411d0592f`
- **Audit Scope:** Strictly read-only Phase 4 baseline verification across Git workspace integrity, environment/database safety, Laravel backend/security/logs, frontend tooling/Jest baseline, PHPUnit baseline (`Unit`, MySQL `Feature`, SQLite `Feature`), and performance/scaling risks. No source code, migrations, database records, or Git state were modified.

---

## 1. Executive Summary

StockMate's core accounting, profitability, FIFO inventory, purchasing/returns, and newly implemented Phase 3.3 Option B+ Supplier Ledger MySQL regressions pass consistently on the dedicated testing schema (`digital_inventory_pos_testing`), with **0 regressions in Phase 3.1 / Phase 3.3 / ProfitCalculation / SalesReport / FIFO suites**. However, system-wide baseline verification uncovered several stability, security, test-hygiene, and operational risks that should be addressed in a structured Phase 4 remediation sequence before release candidate freeze:

| Area | Baseline Outcome | Key Verdict |
|---|---|---|
| Git & Workspace Integrity | **164 dirty entries + 1 new report** (`0` staged, `63` modified, `101` pre-existing untracked + this report) | Clean baseline preserved (`HEAD 429c46942e28f8ad5ec50cbb36c5b99411d0592f` untouched) |
| Environment & DB Safety | Dual local MySQL schemas (`114` tables, `171` migrations, max batch `31`); `phpunit.xml` defaults to `sqlite :memory:` | Safe separation observed; `.env` `DB_HOST=mysql` blocks host CLI artisan without `DB_HOST=127.0.0.1` |
| Backend Code & Security | Core multi-tenancy & financial gates solid; `ProductAPIController::store` crash + trailing unguarded `GET customers`/`GET suppliers` routes + feature-flagged subscription enforcement | **1 HIGH** runtime crash, **3 MEDIUM** RBAC/security gaps, **1 MEDIUM** concurrency risk |
| Frontend & Jest Baseline | `npm run prod` Mix build assets present (`225+` files / `98 MB` stale chunks accumulated in `public/js/chunks`); Jest: **67 passed, 10 failed suites (342/365 tests)** | Matches documented Phase 3.3 pre-existing Jest baseline (`0` new regressions) |
| PHPUnit Baseline (`127` files) | Unit: `140 passed, 3 failed` (`18` files). MySQL safe batch (`52` files): `366 passed, 17 failed` (`42` suites pass). SQLite fixture batch (`47` files): `191 passed, 85 failed` (`29` suites pass, `1` memory crash, `1` hang). Backup/Lock (`10` files): deferred | Phase 3.3 composite FKs broke `tearDown()` cleanup in 2 older suites; SQLite `roles.tenant_id` schema drift breaks `17+` fixture suites |
| Performance & Scaling | Reporting indexes (`sales_tenant_date_idx`, `purchases_tenant_date_idx`, `icl_fifo_lookup_idx`, etc.) present; N+1 report loops + non-atomic file-cache versioning + `QUEUE_CONNECTION=sync` mismatch | **2 HIGH** N+1/memory query risks in `ReportAPIController`; **3 MEDIUM** scaling/queue/bundle issues |

### Summary of Classified Findings
- **CRITICAL (`0` confirmed active data-loss / cross-tenant leaks in live core paths; `1` conditional deployment risk below if unaddressed):** Zero active cross-tenant financial leaks were observed in verified Phase 3.3 / Profit / POS paths.
- **HIGH (`4`):**
  1. `ProductAPIController.php:152` unguarded `$input['main_product_id']` (and lines `169-174` `$input['variation_id']` / `$input['variation_type']`) causes live `ErrorException: Undefined array key` (`2026-12-19 14:12:28` in `storage/logs/laravel.log`).
  2. `ReportAPIController::getSupplierReport()` (`lines 356-369`) executes `$ledgerService->computeSummary($supplier)` per row in a loop (N+1 queries on Supplier Reports).
  3. `ReportAPIController::getCustomerReport()` (`lines 545-558`) eager-loads full `sales.payments` models across every customer per page and sums in PHP rather than SQL aggregates.
  4. `routes/api.php:304` & `routes/api.php:354`: trailing unguarded `Route::get('customers', ...)` and `Route::get('suppliers', ...)` overwrite the preceding `permission:*` and `plan_feature:*`-protected `index` routes, exposing customer and supplier directories (names, emails, phones, balances) to any authenticated user within the tenant regardless of role permissions.
- **MEDIUM (`8`):**
  1. Phase 3.3 composite FKs (`ppa_tenant_po_fk`, `ppa_tenant_pr_fk` with `ON DELETE RESTRICT`) break hard deletion teardown in legacy PHPUnit tests (`CrossTenantChildIdorTest:192`, `PhaseC2EmergencyBatch1Test:301`) when `purchase_payment_allocations` exist without pre-cleanup.
  2. `ProfitCalculationService::invalidateCacheForTenant()` (`lines 55-63`) performs non-atomic read-increment-write (`Cache::get + 1` -> `Cache::forever`) and runs inside DB transactions prior to commit, risking lost invalidation increments or pre-commit stale reads under concurrent traffic.
  3. `config/subscription.php` defaults `enforce_lifecycle_access=false` and `enforce_quotas=false` (neither is overridden in `.env`), leaving `CheckSubscription` on legacy binary expiry mode rather than lifecycle grace/read-only enforcement.
  4. `config/cors.php` specifies `'allowed_origins' => ['*']` globally across `api/*` and `sanctum/csrf-cookie` alongside wildcard `allowed_methods`/`allowed_headers`.
  5. `QUEUE_CONNECTION=sync` in `.env` executes `ProcessProductImportJob` and `SystemNotificationMail` synchronously inside HTTP requests, while `GenerateCustomExportJob` and `ProcessImportJob` force `$this->onConnection('database')` and depend on cron minute polling.
  6. `public/js/chunks/` retains **~225 files (`98 MB`)** of historical hashed JS chunks (vs `36` chunk entries referenced in `public/mix-manifest.json`), inflating deployment size without pruning.
  7. Pre-existing PHPUnit suite instability: `SystemRestoreOperationalQuiescenceTest` hung during execution; `StoreBrandingHeaderVerificationTest` exhausted PHP's `128 MB` memory limit (`EXIT: 255`); `ProductDynamicFormFieldTest` (`2` failures) shows contract drift around `product_cost`/`product_price` protected flags.
  8. Pre-existing Jest baseline failures (`10/77` suites, `23/365` tests), including `phase2AnalyticsDashboard.test.js` ESM transform failure on `echarts/core` and `resetMocks`/DOM drift across `9` component suites.
- **LOW (`6`):** Missing `.env.testing`; unguarded array queries in `ReportAPIController::getSupplierPurchasesReport()`/`getSupplierPurchasesReturnReport()` running `LIKE "%%"` subqueries when `$search === ''`; stale assertions in `ProfileImageUploadTest`, `Phase2StabilityAndStockReportTest` (expects `4` scheduled callbacks, `Kernel.php` has `6`), `SecurityAndPosAuditTest` (expects landing `200` on `/` which intentionally `302` redirects to `/login`, and `/api/sadmin/languages/translation/1/update` returns `404` as route does not exist); hardcoded seeded-ID dependencies in `StoreLimitManagementTest` (`User::find(2)`) and `DemoStoreAdminQuickLoginTest` / `SecurityAndPosAuditTest` against unseeded `digital_inventory_pos_testing`.
- **INFORMATIONAL (`4`):** Dual local MySQL schemas in sync at batch `31`; `purchase_payments` and `purchase_payment_allocations` contain `0` rows in `digital_inventory_pos` confirming zero synthetic historical backfill; `stock_movements` has `stock_movements_wh_prod_created_idx` and standalone `tenant_id` index (no composite `(tenant_id, created_at)` index); missing `npm test` script in `package.json`.

---

## 2. Git & Workspace Integrity

Verified on `/Users/macminim4/Projects/StockMate_Final`:

- **Current Branch:** `fix/profit-calculation-and-user-role`
- **Current `HEAD`:** `429c46942e28f8ad5ec50cbb36c5b99411d0592f`
- **Staged Changes (`git diff --cached`):** `0` files staged
- **Modified Tracked Files (prior to this report):** `63` files:
  - `21` under `resources/pos/` (Profitability Dashboard, POS mobile layout, Supplier Ledger UI, Sales Report, sidebar/layout fixes)
  - `11` under `app/Http/` (controllers, requests, middleware, resources for FIFO/purchasing/supplier ledger/RBAC)
  - `7` under `app/Repositories/` (`AdjustmentRepository`, `PurchaseRepository`, `PurchaseReturnRepository`, `SaleRepository`, `SaleReturnRepository`, `SupplierRepository`, `TransferRepository`)
  - `7` under `app/Models/` (`Purchase`, `PurchaseReturn`, `Sale`, `SaleReturn`, `Supplier`, `Adjustment`, `Expense`, etc.)
  - `6` under `app/Services/` (`ProfitCalculationService`, purchasing/FIFO services, etc.)
  - `2` under `resources/views/`, `1` `app/Traits/`, `1` `app/Exports/`, `1` `routes/api.php`, `1` `public/mix-manifest.json`, `1` `public/js/`, `1` `tests/Feature/`, `1` `.phpunit.result.cache`, `2` audit reports (`STOCKMATE_PROFIT_AND_ROLE_BUG_FIX_REPORT.md`, `STOCKMATE_FINAL_RELEASE_READINESS_REPORT.md`)
- **Untracked Files (prior to this report):** `101` files:
  - `58` under `public/js/` (compiled Mix chunks)
  - `23` root Markdown/CSV documentation & QA reports (including `STOCKMATE_PHASE_3_3_IMPLEMENTATION_REPORT.md` and `STOCKMATE_PHASE_3_3_INDEPENDENT_REVIEW_AND_QA_REPORT.md`)
  - `6` under `resources/pos/`
  - `3` under `tests/Feature/`
  - `3` under `app/Models/`
  - `2` under `database/migrations/`, `2` under `app/Services/`, `2` under `app/Exports/`
  - `1` under `database/seeders/`, `1` under `app/Console/`

All existing uncommitted Phase 1–3.3 changes remain completely intact and unmodified.

---

## 3. Environment & Database Safety

Verified via `.env`, `phpunit.xml`, and read-only MySQL metadata queries (no credentials exposed):

- **Runtime Environment (`.env`):**
  - `APP_NAME=StockMate`, `APP_ENV=local`, `APP_DEBUG=true`, `APP_URL=http://127.0.0.1:8000`
  - `DB_CONNECTION=mysql`, `DB_HOST=mysql`, `DB_PORT=3306`, `DB_DATABASE="digital_inventory_pos"`
  - `CACHE_DRIVER=file`, `QUEUE_CONNECTION=sync`, `SESSION_DRIVER=file`, `SESSION_LIFETIME=5000`, `SANCTUM_TTL=5000`
  - No `.env.testing` file exists.
- **PHPUnit Config (`phpunit.xml`):**
  - Forces `APP_ENV=testing`, `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`, `CACHE_DRIVER=array`, `QUEUE_CONNECTION=sync`, `SESSION_DRIVER=array`, `TELESCOPE_ENABLED=false`, `BCRYPT_ROUNDS=4`.
- **MySQL 8.0.46 Server (`127.0.0.1:3306`):**
  - `digital_inventory_pos` (local dev/QA): **`114` tables**, **`171` migrations**, `max_batch=31` (all Ran, including `2026_12_19_000002_add_profit_reporting_date_indexes.php`, `2026_12_19_000003_*`, and `2026_12_19_000004_*`).
  - `digital_inventory_pos_testing` (local PHPUnit MySQL test DB): **`114` tables**, **`171` migrations**, `max_batch=31` (all Ran).
  - Read-only row counts verified on `digital_inventory_pos`: `sales: 221`, `purchases: 115`, `products: 1122`, `stock_movements: 2003`, `inventory_cost_layers: 70`, `suppliers: 139`, `customers: 101`, `expenses: 80`, `transfers: 24`, `adjustments: 23`, `manage_stocks: 1035`, `purchase_payments: 0`, `purchase_payment_allocations: 0`, `jobs: 0`, `failed_jobs: 0`.
- **Safety Observations:**
  - **[LOW] `.env` Docker hostname mismatch:** `DB_HOST=mysql` fails DNS resolution (`php_network_getaddresses: getaddrinfo for mysql failed`) when running `php artisan` directly from the macOS host unless `DB_HOST=127.0.0.1` is explicitly passed.
  - **[LOW] Missing `.env.testing`:** Because `.env.testing` is absent, developers running tests manually with `DB_CONNECTION=mysql` must pass `DB_HOST=127.0.0.1 DB_DATABASE=digital_inventory_pos_testing` explicitly to avoid targeting `digital_inventory_pos`. Note also that **`47` Feature test suites run `Schema::dropAllTables()` or `Schema::create()`** and must **never** be executed with `DB_CONNECTION=mysql`.

---

## 4. Backend Findings

### Runtime & Stack Baseline
- **PHP:** `8.2.36` (CLI); **Laravel Framework:** `10.49.0`
- **Key Packages (`composer.json`):** `stancl/tenancy ^3.8`, `spatie/laravel-permission ^5.8`, `laravel/sanctum ^3.2`, `maatwebsite/excel ^3.1`, `barryvdh/laravel-dompdf ^2.0`, `carlos-meneses/laravel-mpdf ^2.1`, `brotzka/laravel-dotenv-editor ^2.2`.
- **Routes:** `599` registered routes total (`566` API routes).

### Classified Backend Issues

1. **[HIGH] Uncaught `Undefined array key "main_product_id"` in `ProductAPIController::store` (`app/Http/Controllers/API/ProductAPIController.php:152`)**
   - Live evidence in `storage/logs/laravel.log` (`4.87 MB`, timestamp `2026-12-19 14:12:28` in `/var/www/html/app/Http/Controllers/API/ProductAPIController.php:152`).
   - Source inspection (`lines 152, 169-174`) confirms `if ($input['main_product_id'])` is evaluated without `isset()` or `!empty()`, and `variation_id` / `variation_type` have similar unguarded indexing when omitted on variable/single product payloads.

2. **[HIGH] Route-level RBAC & plan-feature bypass via trailing unguarded `GET customers` and `GET suppliers` (`routes/api.php:304`, `routes/api.php:354`)**
   - Inside `auth:sanctum` + `check_subscription`:
     - Lines `301-303` protect `Route::resource('customers', CustomerAPIController::class)` with `['permission:manage_customers', 'plan_feature:pos_management']`, but line `304` immediately re-declares `Route::get('customers', [CustomerAPIController::class, 'index']);` outside that middleware group.
     - Lines `331-333` protect `Route::resource('suppliers', SupplierAPIController::class)->only(['index', 'show'])` with `['permission:view_suppliers|manage_suppliers|manage_purchase|manage_purchase_return|manage_reports', 'plan_feature:inventory_management']`, but line `354` immediately re-declares `Route::get('suppliers', [SupplierAPIController::class, 'index']);` outside that middleware group.
   - Neither `CustomerAPIController::index()` nor `SupplierAPIController::index()` performs internal permission checks (`CustomerAPIController.php:38-45`, `SupplierAPIController.php:44-51`). Because Laravel resolves the last registered matching route, any authenticated tenant user regardless of role/permission can list paginated customer and supplier records via `GET /api/customers` and `GET /api/suppliers`.
   - *(Note: `GET /api/brands` at `routes/api.php:136` uses the same unguarded override pattern, though Brand names are typically less sensitive dropdown data.)*

3. **[MEDIUM] In-controller / missing route-level middleware review & Subscription lifecycle flags (`config/subscription.php`, `app/Http/Middleware/CheckSubscription.php`)**
   - Out of `566` API routes, only `11` are public (`login`, `register` `[10,1]`, `forgot-password` `[5,1]`, `reset-password`, `validate-auth-token`, `languages`, `front-cms`, and 4 payment webhooks).
   - `StoreBackupController` (`routes/api.php:122-128`), `StoreAPIController` (`117-119`), `UniversalDocumentController` (`376`), and `UniversalReportController` (`377-382`) enforce role/permission/store ownership inside controllers/services rather than route middleware; `StoreBackupController`, `UniversalDocumentController`, and `UniversalReportController` checks were verified in code.
   - `config/subscription.php:66,80` defaults `SUBSCRIPTION_ENFORCE_LIFECYCLE_ACCESS=false` and `SUBSCRIPTION_ENFORCE_QUOTAS=false` (and `.env` leaves both unset), keeping `CheckSubscription` on legacy binary expiry (`handleLegacy`, `CheckSubscription.php:130-147`) instead of grace/read-only lifecycle states (`lines 86-125`).
   - `MultiTenantMiddleware.php:43` (`if (Auth::check() && Auth::user()->hasRole(Role::SUPER_ADMIN))` else `Auth::user()->tenant_id`) safely bypasses Super Admin and initializes tenancy for authenticated users; no web/public route uses `multi_tenant` without `auth:sanctum`.

4. **[MEDIUM] Permissive wildcard CORS configuration (`config/cors.php:18-33`)**
   - Configures `'paths' => ['api/*', 'sanctum/csrf-cookie']`, `'allowed_methods' => ['*']`, `'allowed_origins' => ['*']`, `'allowed_headers' => ['*']`, `'supports_credentials' => false`. Restricting `allowed_origins` for non-local/production deployments is recommended hardening.

5. **[LOW] Stale error history in `storage/logs/laravel.log` (`4.87 MB`) & Web/API route drift**
   - Log history includes host CLI `DB_HOST=mysql` connection errors, earlier phase schema probe errors (`cost_confidence` / `fifo_cost_total`), and pre-fix Phase 3.3 syntax errors already resolved in Phase 3.3 QA.
   - `routes/web.php:23-25` redirects `/` `302` to `/login`, and `POST /api/sadmin/languages/translation/1/update` has no matching route (`routes/api.php` only registers `GET languages`), triggering test assertions against outdated behavior.
   - `routes/web.php:87-90` exposes `POST /demo-quick-login` (`throttle:10,1`, gated by `config('app.demo_quick_login_enabled', false)` in `AuthController.php:133`); `/local-quick-login` (`lines 91-93`) is strictly wrapped in `if (app()->environment('local'))`.

---

## 5. Frontend Findings

- **Toolchain (`package.json`):** React `17.0.2`, Redux `4.1.2` + `redux-persist ^6.0.0`, React Router `6.3.0`, Laravel Mix `6.0.6`, `react-scripts ^4.0.3`, `echarts ^5.3.3`, `chart.js ^3.0.0`, `react-data-table-component ^7.4.7`, `bootstrap ^5.1.3` + `react-bootstrap ^2.1.2` + `react-bootstrap-v5 ^1.4.0` + `reactstrap ^9.0.2`.
- **API URL Resolution (`resources/pos/src/config/environment.js`):** Cleanly resolves `URL: window.location.origin` (relative to active host).
- **Jest Full Suite Baseline (`77` suites, `365` tests):**
  Executed with `SKIP_PREFLIGHT_CHECK=true CI=true ./node_modules/.bin/react-scripts test --roots resources/pos/src --testMatch="**/__tests__/**/*.test.js" --watchAll=false --no-cache --runInBand`:
  - **Passed Suites:** `67 / 77` (`342` passed tests)
  - **Failed Suites:** `10 / 77` (`23` failed tests) — **100% identical to documented Phase 3.3 QA baseline (`0` new regressions):**
    1. `phase2AnalyticsDashboard.test.js` (`SyntaxError: Unexpected token 'export'` importing ESM `echarts/core` under CRA Babel config)
    2. `globalOrangeSearchFilterUi.test.js` (`1` fail: missing `redux-thunk` middleware in mocked test store when `Warehouses` dispatches fetch on mount)
    3. `salesStickyAction.test.js` (`5` fail: DOM text matchers for updated delete modal labels `Confirm Sale Deletion`, `No, Keep Sale`, `Yes, Delete Sale`)
    4. `storeSettingsLogoUpload.test.js` (`4` fail: legacy Store Settings form DOM expectations)
    5. `phase4B5ImportExportUi.test.js` (`3` fail: Import/Export/CustomReportBuilder assertions including `Saved Templates (1)` button matcher & mock reset interactions)
    6. `productActionAndQuickPriceUi.test.js` (`3` fail: `ActionButton` CSS class & `QuickPriceEditModal` `/Costing/i` label drift)
    7. `productsSearchToolbar.test.js` (`3` fail: Products toolbar control assertions / mock reset behavior)
    8. `settingsStoreProfileSeparation.test.js` (`2` fail: `Settings` store profile summary card assertions)
    9. `hishnaVariationWarehouseStockDisplay.test.js` (`1` fail: `ProductDetail` variation warehouse stock display)
    10. `hishnaProductEditWarehouseStock.test.js` (`1` fail: `ProductWarehouseStockEditor` text content)
- **Classified Frontend Tooling / Packaging Issues:**
  - **[MEDIUM] Unpruned Build Chunk Accumulation (`public/js/chunks/`):** `public/js/` totals `100 MB` (`public/js/chunks/` contains `228` entries / `~225` chunk files using `98 MB`), whereas `public/mix-manifest.json` currently references only `36` chunk files in `chunks/`. Old `[contenthash:8]` bundles remain on disk across Mix rebuilds (`webpack.mix.js` has no stale-chunk cleanup).
  - **[LOW] Dependency & Script Hygiene (`package.json`):** No `"test"` script is defined in `package.json`; `"build"` invokes CRA (`react-scripts build`) rather than Laravel Mix (`npm run prod`); `faker: ^5.5.3` sits in production `dependencies` rather than `devDependencies`; redundant UI libraries (`react-bootstrap`, `react-bootstrap-v5`, `reactstrap`, plus both `echarts` and `chart.js`) inflate bundle maintenance surface.

---

## 6. PHPUnit & Jest Baseline Summary

All `18` Unit files and `99` of `109` Feature files were executed safely in their matching engine (`sqlite :memory:` vs `digital_inventory_pos_testing`); `10` filesystem/backup lock suites were deferred from mutation runs and inventoried explicitly below.

| Suite Group | Target DB | Files Run | Passed Suites | Failed Suites | Crashed / Hung | Tests Passed / Failed |
|---|---|---:|---:|---:|---:|---:|
| **Jest Frontend (`__tests__/*.test.js`)** | N/A (jsdom) | 77 | 67 | 10 | 0 | **342 passed / 23 failed** |
| **PHPUnit Unit (`tests/Unit`)** | `sqlite :memory:` | 18 | 15 | 3 | 0 | **140 passed / 3 failed** |
| **PHPUnit Feature — Core MySQL Batch 1** | `digital_inventory_pos_testing` | 40 | 33 | 7 | 0 | **249 passed / 13 failed** |
| **PHPUnit Feature — Safe MySQL Batch 2** | `digital_inventory_pos_testing` | 12 | 9 | 3 | 0 | **117 passed / 4 failed** |
| **PHPUnit Feature — SQLite Schema Suites** | `sqlite :memory:` | 47 | 29 | 16 | 1 crash / 1 hang | **191 passed / 85 failed** |
| **PHPUnit Feature — Backup/Lock Excluded** | Excluded for safety | 0 (of 10) | — | — | — | Deferred to controlled step |

### Core Regression Suites Verified `100% PASS` on MySQL (`digital_inventory_pos_testing`)
All primary financial, FIFO, dashboard, and Phase 3.1/3.3 remediation suites passed with **0 failures**:
- `Phase33SupplierLedgerTest` (`4/4`)
- `Phase31PurchasingRemediationTest` (`4/4`)
- `FifoLifecycleAndCacheIntegrityTest` (`7/7`)
- `ProfitCalculationRegressionTest` (`5/5`)
- `ProfitabilityDashboardComprehensiveTest` (`3/3`)
- `SalesReportRegressionTest` (`2/2`)
- `UserRoleAndLoginRegressionTest` (`3/3`)
- `P0SecurityRemediationTest` (`5/5`), `FinalSecurityHardeningTest` (`5/5`), `UserManagementSecurityTest` (`8/8`), `SubscriptionAndPaymentSecurityTest` (`9/9`), `DotenvEditorDisabledTest` (`1/1`)
- `PhaseC1Batch1SecurityTest` (`2/2`), `PhaseC1Batch2SecurityTest` (`4/4`), `PhaseC1Batch3PricingTest` (`5/5`), `PhaseC1Batch4CheckoutTest` (`7/7`)
- `PhaseC2Batch2PurchasingIntegrityTest` (`7/7`), `PhaseC2Batch3ReturnsIntegrityTest` (`10/10`), `PhaseC2Batch4BackendIntegrityTest` (`41/41`), `PhaseC2Batch5ABackendTest` (`9/9`)
- `Phase4B1FoundationTest` (`5/5`), `Phase4B2ImportersTest` (`4/4`), `Phase4B3HistoricalMigrationTest` (`2/2`), `Phase4B4ReportingAndExportTest` (`3/3`), `Phase4B5ApiIntegrationTest` (`2/2`)
- `MultiPricePhase1to3LiveMySqlTest` (`1/1`), `SalePdfDownloadTest` (`2/2`), `BarcodeWorkflowTest` (`6/6`), `DynamicFormFieldSystemTest` (`15/15`), `SupplierDynamicFormFieldTest` (`15/15`), `ProductViewAndQuickPriceTest` (`2/2`), `CustomSearchFilterIsolationTest` (`5/5`), `SadminSubscriptionSearchFilterTest` (`3/3`)
- `GlobalEmailVerificationSettingTest` (`8/8`), `PaymentGatewayHardeningTest` (`8/8`), `PaymentRemediationA34Test` (`5/5`), `PaymentRemediationA36Test` (`4/4`), `PaymentRemediationA38Test` (`4/4`), `ProductImportQueuePhase1Test` (`10/10`), `ProductImportQueuePhase2Test` (`18/18`), `ProductImportQueuePhase3Test` (`10/10`), `StoreDashboardSystemTest` (`7/7`)

### Excluded Backup / Restore / Heavy Quarantine Feature Files (`10` Files Not Executed)
`FreshMartPostQaRemediationTest.php`, `RestoreWriterLockProcessIsolationTest.php`, `StoreBackupAndRestoreTest.php`, `StoreBackupSecurityHardeningTest.php`, `SystemBackupFeatureTest.php`, `SystemBackupHardeningTest.php`, `SystemBackupRestoreLockMutualExclusionTest.php`, `SystemBackupSecurityTest.php`, `SystemRestoreFoundationTest.php`, `UnifiedBackupRestoreLockMutualExclusionTest.php`.

---

## 7. Performance & Stability Risks

1. **[HIGH] N+1 Supplier Ledger Queries (`app/Http/Controllers/API/ReportAPIController.php:353-372`)**
   - `getSupplierReport()` paginates `suppliers` (`withCount('purchases')->withSum('purchases', 'grand_total')`), then executes `$ledgerService->computeSummary($supplier)` inside `foreach ($suppliers as $key => $supplier)`. At scale (`100`+ suppliers per page / high page rates), each row fires separate queries against `purchase_payments`, `purchase_payment_allocations`, `purchases`, and `purchases_return`.
2. **[HIGH] Unbounded In-Memory Eager Loading (`app/Http/Controllers/API/ReportAPIController.php:542-580`)**
   - `getCustomerReport()` calls `->with('sales.payments')->paginate($perPage)` and iterates all nested sales & payment models in PHP to sum totals. For high-transaction customers, hydrating full Eloquent models for every historical sale/payment creates severe memory and latency growth. Similarly, `getCustomerPaymentsReport()` (`lines 568-577`) loads every `Sale::whereCustomerId($id)->get()` solely to build an ID array for `whereIn('sale_id', $saleIds)`.
3. **[MEDIUM] Non-Atomic Profit Cache Version Bump & Pre-Commit Invalidation Race (`app/Services/ProfitCalculationService.php:55-64`, `AdjustmentRepository.php:88`, `SaleRepository.php:612`, `PurchaseRepository.php:153`, `PurchaseReturnRepository.php:1006`, `SaleReturnRepository.php:928`, `TransferRepository.php:620`)**
   - `invalidateCacheForTenant()` performs non-atomic read-then-write (`Cache::get + 1` -> `Cache::forever`), risking lost updates under `CACHE_DRIVER=file` or concurrent writes. Furthermore, invalidation fires before `DB::commit()`, allowing an interleaved concurrent report request to cache uncommitted values under the bumped version key. (`CACHE_DRIVER=file` in `.env` also cannot share/atomically increment across multi-worker hosts.)
4. **[MEDIUM] Queue & Scheduler Configuration Divergence (`app/Console/Kernel.php`, `.env`, `app/Jobs/*`)**
   - `.env` sets `QUEUE_CONNECTION=sync`, causing `ProcessProductImportJob` and `SystemNotificationMail` to run inline inside web requests, whereas `GenerateCustomExportJob` and `ProcessImportJob` force `$this->onConnection('database')` (`database` table has `jobs: 0`, `failed_jobs: 0` right now) and wait on `Kernel.php`'s minute cron loop.
5. **[LOW] Unnecessary Subqueries on Empty Search & Unindexed Composite Patterns**
   - `ReportAPIController.php:380-401,414-441` evaluates `Supplier::where('name', 'LIKE', "%$search%")->exists()` and `Warehouse::where('name', 'LIKE', "%$search%")->exists()` even when `$search === ''` (`%%` matches every row and triggers extra `whereHas` subqueries).
   - `DashboardAPIController::getTopSellingProducts()` (`lines 241-261`) and `stockAlerts()` (`lines 348-377`) run uncached joins (`leftJoin('sale_items')` on `MONTH(created_at)`).
   - MySQL index review confirms profitability reporting indexes (`sales_tenant_date_idx`, `purchases_tenant_date_idx`, `expenses_tenant_date_idx`, `sales_return_tenant_date_idx`, `purchases_return_tenant_date_idx`, `icl_fifo_lookup_idx`) and Supplier Ledger indexes (`pp_*`, `ppa_*`) are present, though `stock_movements` lacks a composite `(tenant_id, created_at)` index for high-volume movement history queries.

---

## 8. Pre-Existing Failures & Environment Drift Inventory

Clear separation between **new code regressions** (`0` in Phase 3.3 / Profit / FIFO) and **pre-existing baseline / fixture failures**:

### A. PHPUnit Unit (`sqlite :memory:`, `3` failed of `143` across `18` files)
1. `ShadowPathSecurityTest::path outside sandbox is rejected` — macOS `/var -> /private/var` symlink triggers `'CRITICAL: Symlink detected in existing path component: /var'` instead of `'escapes sandbox root'`.
2. `SubscriptionPhase2DomainServicesTest::trial service checks eligibility and prevents duplicate trials` — message assertion drift (`'Your account already has an active subscription.'` vs expected `'not eligible for a trial'`).
3. `SubscriptionStatusResolverTest::manually extending expired subscription recalculates effective status and api attributes` — missing `currencies` table in isolated SQLite test setup.

### B. PHPUnit MySQL Feature (`digital_inventory_pos_testing`, `10` suites / `17` tests failed of `52` suites)
1. **Phase 3.3 FK Cleanup Compatibility (`MEDIUM`, `2` failures):**
   - `CrossTenantChildIdorTest.php:192`: `tearDown()` `Purchase::...->forceDelete()` blocked by `ppa_tenant_po_fk` (`ON DELETE RESTRICT`).
   - `PhaseC2EmergencyBatch1Test.php:301`: `tearDown()` `DB::table('purchases_return')->delete()` blocked by `ppa_tenant_pr_fk` (`ON DELETE RESTRICT`).
   *(Core security & integrity assertions in both suites passed before `tearDown()` aborted.)*
2. **Feature / Test Contract Drift (`MEDIUM`/`LOW`, `4` suites):**
   - `ProductDynamicFormFieldTest` (`2` fails): expects `product_cost` & `product_price` to have `is_protected = true`.
   - `ProfileImageUploadTest` (`1` fail): expects `'avatar_{id}_...'` filename; uploader stores ULID `.webp` (`01ma7wcb2zda7w6yceer0412sc.webp`).
   - `ExampleTest` (`1` fail): expects `GET /` `200`, app intentionally redirects `302` to `/login`.
   - `SecurityAndPosAuditTest` (`5` fails total): stale `GET /` `200` check; non-existent route `/api/sadmin/languages/translation/1/update` returning `404` vs `403`; unseeded test DB currency/login expectations.
3. **Unseeded Testing DB Dependencies (`LOW`, `2` suites):**
   - `DemoStoreAdminQuickLoginTest` (`2` fails) & `StoreLimitManagementTest` (`1` fail): expect hardcoded `admin@stockmate.com`, `superadmin@stockmate.com`, or `User::find(2)` not present in `digital_inventory_pos_testing`.
4. **Local Service / Sandbox Host Quirks (`LOW`, `2` suites):**
   - `FilesystemCapacityServiceTest` (`2` fails): `'Destination locked_dir inspection failed: Unable to locate a...'` under macOS sandbox directory test.
   - `MediaStagingServiceTest` (`1` fail of `28`): `27 passed, 1 failed` in staging filesystem assertion.

### C. PHPUnit SQLite Feature (`18` non-passing of `47` suites)
- **Inline Schema Drift (`12` suites):** Missing `roles.tenant_id`, `warehouses.tenant_id`, or `sales` table in `createMinimalSchema()` (`HishnaWarehouseStockEditAndImportTest`, `HishnaWarehouseStockScopeTest`, `Phase1SecurityRbacTest`, `Phase7_1TrialSettingsTest`, `Phase7ManualSecurityVerificationTest`, `Phase7TrialManagementTest`, `ReceiptVariationDisplayTest`, `SingleToVariableConversionTest`, `SingleToVariableSafetyAuditTest`, `VariableProductLifecycleTest`, `WarehouseInventoryValuationTest`) plus MySQL-specific FK error assertions in `SystemRestoreTransactionalTest` (`30` fails).
- **Route Permission / Plan Fixture Drift (`3` suites):** `FinalPreDeploymentQATest`, `MultilingualAndVariationPackSizeTest`, `SingleVariationOptionBValidationTest` hit `403` without `plan_feature` / subscription test fixture setup.
- **Schedule Count Drift (`1` suite):** `Phase2StabilityAndStockReportTest` asserts `4` Kernel schedule callbacks; `Kernel.php` defines `6`.
- **Stability Issues (`2` suites):** `StoreBrandingHeaderVerificationTest` (`EXIT: 255`, `128 MB` memory exhausted) and `SystemRestoreOperationalQuiescenceTest` (hung during test execution).

### D. Jest Frontend (`10` suites / `23` failed of `77` suites / `365` tests)
- All `10` failing suites match the pre-existing Phase 3.3 baseline (`echarts/core` ESM import, missing `redux-thunk` in mocked store, updated DOM labels/classes, CRA `resetMocks: true` interaction). **Zero new Jest regressions.**

---

## 9. Critical Blockers vs Release Candidate Criteria

1. **Zero Data-Corruption Blockers Active in Core Financial / FIFO / Supplier Ledger Modules:** Phase 3.3, Phase 3.1, Profit Calculation, Sales Report, and FIFO regression suites all passed (`100%`) against MySQL.
2. **Release-Candidate Blockers Requiring Phase 4 Remediation Before Tag/Deploy:**
   - **Blocker 1 (`HIGH`):** Fix unguarded `$input['main_product_id']` (and variation keys) in `ProductAPIController::store` (`lines 152, 169-174`) to eliminate live HTTP 500 `Undefined array key` crashes.
   - **Blocker 2 (`HIGH`):** Remove or re-protect the unguarded `Route::get('customers')` (`routes/api.php:304`) and `Route::get('suppliers')` (`routes/api.php:354`) route overrides so unauthorized roles cannot bypass `permission:*` and `plan_feature:*`.
   - **Blocker 3 (`HIGH`):** Replace N+1 per-supplier ledger computations in `ReportAPIController::getSupplierReport()` and unbounded `with('sales.payments')` loading in `ReportAPIController::getCustomerReport()` with batched aggregate queries.
   - **Blocker 4 (`MEDIUM`):** Harden `ProfitCalculationService::invalidateCacheForTenant()` against non-atomic increment races and pre-commit cache poisoning (use `DB::afterCommit` / atomic version keys or microsecond/UUID salt), and verify CORS / subscription enforcement config for non-local environments.

---

## 10. Recommended Phase 4 Execution Sequence

Wait for operator review and authorization before starting Step 2:

1. **Step 2 — High-Severity Security & Crash Remediation (Minimal Focused Fixes):**
   - Guard `main_product_id`, `variation_id`, and `variation_type` in `ProductAPIController::store` + add negative regression test.
   - Restore RBAC / plan-feature enforcement on `GET /api/customers` and `GET /api/suppliers` (or split minimal POS/purchase dropdown lookup endpoints under appropriate POS/purchase permissions) + add RBAC negative tests.
2. **Step 3 — Query Performance & Cache Atomicity Hardening:**
   - Batch `SupplierLedgerService` aggregates for `ReportAPIController::getSupplierReport()`.
   - Replace `with('sales.payments')` PHP loops in `getCustomerReport()` / `getCustomerPaymentsReport()` with SQL `SUM` subqueries; skip blank `$search` `LIKE "%%"` existence probes.
   - Make `ProfitCalculationService::invalidateCacheForTenant()` collision-free and post-commit safe (`DB::afterCommit`).
3. **Step 4 — Test Suite & CI Stabilization:**
   - Fix `CrossTenantChildIdorTest` & `PhaseC2EmergencyBatch1Test` `tearDown()` ordering for Phase 3.3 `purchase_payment_allocations` FKs; review whether API PO/return deletion needs clean user-facing 422 validation when allocations exist.
   - Triage and fix `SystemRestoreOperationalQuiescenceTest` hang, `StoreBrandingHeaderVerificationTest` memory exhaustion, `ProductDynamicFormFieldTest` protected-field contract mismatch, and stale Jest/SQLite fixture debt (`Phase2AnalyticsDashboard` ESM / `resetMocks`).
4. **Step 5 — Build Hygiene, Deployment Config & Final RC Sign-off:**
   - Add webpack chunk cleanup / verify clean `npm run prod` asset delta (`public/js/chunks/` bloat removal without breaking active manifest).
   - Verify `.env.example` / deployment guide covers `QUEUE_CONNECTION`, `CACHE_DRIVER`, `SUBSCRIPTION_ENFORCE_*`, and `CORS` origins; run complete targeted + cross-browser E2E release candidate verification.

---
*End of Phase 4 Step 1 Read-Only Baseline Audit Report. No code, database records, or Git commits were modified. Awaiting authorization before proceeding.*
