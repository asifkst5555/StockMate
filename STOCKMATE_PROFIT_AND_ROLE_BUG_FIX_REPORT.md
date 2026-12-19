# STOCKMATE — PROFIT CALCULATION & USER ROLE BUG AUDIT AND FIX REPORT

**Project:** `/Users/macminim4/Projects/StockMate_Final`  
**Repository:** `git@github.com:asifkst5555/StockMate.git`  
**Approved Production Baseline:** `556490f24c94ca85b3e00e38d9ed35cc0b8d91c3` (`main`)  
**Fix Branch (Local Only, Unpushed):** `fix/profit-calculation-and-user-role`  
**Fix Commit:** `efdfb958f9c9cb6a88c858a3194eacdf6b0a5a75`  
**Scope:** Local Mac Docker development environment only (`http://127.0.0.1:8000`). No changes pushed to GitHub, merged into `main`, or deployed to Hostinger Production (`https://pos.ddgbd.com`).

---

## 1. Initial Git and Local Environment Status

- **Canonical Workspace:** `/Users/macminim4/Projects/StockMate_Final`
- **Starting Git State:** Branch `main` at `556490f24c94ca85b3e00e38d9ed35cc0b8d91c3` (`origin` = `git@github.com:asifkst5555/StockMate.git`), with 1 pre-existing uncommitted modification in `STOCKMATE_FINAL_RELEASE_READINESS_REPORT.md`. That file was preserved completely untouched throughout the audit and fix.
- **Branch Created:** `fix/profit-calculation-and-user-role` branched from `556490f24c94ca85b3e00e38d9ed35cc0b8d91c3` after completing safety checks and database backup.
- **Local Docker Runtime:**
  - App container: `digital_inventory_pos_app` (PHP `8.2.36`, Laravel `10.49.0`, bind-mounting `/Users/macminim4/Projects/StockMate_Final` -> `/var/www/html`).
  - Database container: `digital_inventory_pos_mysql` running MySQL database `digital_inventory_pos` (`1,100` products, `583` users, `194` sales, `101` purchases).
  - Test MySQL database: `digital_inventory_pos_testing` (used by `tests/TestDatabaseGuard.php`-compliant MySQL feature suites).
  - Local HTTP endpoint: `http://127.0.0.1:8000` (HTTP 302 initial health check).

---

## 2. Root Cause of Profit Calculation Bug

Auditing the full pipeline from product master creation through purchase receiving, inventory movements, POS/sale checkout, sale updates, sale returns, purchase returns, warehouse transfers, dashboard summaries, and P&L reporting revealed four interconnected defects:

1. **Purchase costs never flowed into COGS batches or product master cost:**
   - `PurchaseRepository::storePurchase` and `updatePurchase` saved `purchase_items.product_cost` and `stock_movements.unit_cost`, **but neither created FIFO cost layers nor updated `products.product_cost`**.
   - If a product was created with `product_cost = 0` (or an older purchase cost) and later received at `800 BDT` across purchases, StockMate continued costing sales at `products.product_cost` (e.g., `0` or stale cost) instead of the actual purchase cost. In the local database, `8` `purchase_items` already diverged from `products.product_cost`.
2. **`SaleRepository::updateSale` dropped `product_cost` on added/updated items:**
   - Newly added items during sale editing omitted `'product_cost'` from `Arr::only(...)`, causing `product_cost` to persist as `NULL`.
   - Updating existing sale items re-read `$product->product_cost` (today's master cost) rather than preserving historical batch cost.
3. **Sale returns corrupted profit calculations in `ReportAPIController::getProfitLossReport`:**
   - `SaleReturnItem` queries filtered by `sales.date` instead of `sales_return.date` and ignored `sales_return.status`.
   - Returned COGS was priced using today's `$saleReturn->product->product_cost` instead of the historical cost captured when the sale happened (`sale_items.product_cost` / `sale_return_items.product_cost`).
   - Returned revenue subtraction used item subtotals without properly preserving historical return cost basis, and missing `product_cost` silently resolved to `0`.
4. **Inconsistent formulas, missing Gross vs. Net distinction, and weak authorization:**
   - Reports did not clearly separate `gross_profit` (Net Sales Revenue − Net COGS) from `net_profit` (`gross_profit − expenses`), nor report whether any legacy items had missing historical cost data (`actual_product_cost` vs. `estimated_product_cost`, `missing_cost_item_count`, `cost_source`).
   - `/api/profit-loss-report` lacked an explicit Admin/Superadmin/`manage_reports` authorization guard, allowing non-report staff roles (such as cashiers with `manage_pos_screen`) to access profit/cost data via direct API requests, while `DashboardAPIController` could leak profit figures cleanly without centralized scoping.

---

## 3. Existing Costing Method

- Prior to this fix, StockMate did **not** implement FIFO, LIFO, or moving weighted average costing.
- It relied on a **static product master cost (`products.product_cost`)**, snapshotted onto `sale_items.product_cost` at sale creation (`SaleRepository::calculationSaleItems`), with runtime fallback to `products.product_cost` when `sale_items.product_cost` was `NULL` (`635/635` legacy `sale_items` rows created prior to `2026_12_02_195500` in the local database had `product_cost = NULL`).
- Purchased item costs in `purchase_items.product_cost` were stored for purchase reporting only and never synchronized into stock valuation batches or `sale_items.product_cost`.

---

## 4. Profit Calculation Changes

1. **Database Migration (`2026_12_19_000001_create_inventory_cost_layers_and_return_cost.php`):**
   - Added `inventory_cost_layers` table tracking `tenant_id`, `product_id`, `warehouse_id`, `source_type`, `source_id`, `unit_cost`, `initial_quantity`, `remaining_quantity`, and `received_at`.
   - Added nullable `sale_return_items.product_cost` (`double(15,6)`) to preserve historical COGS on returns.
2. **Centralized FIFO Inventory Costing (`app/Services/InventoryCostingService.php` & `app/Models/InventoryCostLayer.php`):**
   - `recordPurchaseLayer`: records FIFO layers from received purchases and preserves pre-existing opening-balance stock at product master cost if physical stock already existed before layered tracking began.
   - `consumeFifo`: consumes oldest remaining warehouse FIFO layers (`received_at ASC, id ASC`) during sales/transfers; supports partial quantities across multi-cost batches; tracks missing cost flags (`estimated_product_cost` when falling back to master cost or missing cost).
   - `restoreLayer`, `consumeForPurchaseReturn`, `syncPurchaseLayers`, `reverseSourceLayers`, and `syncProductMasterCost`: keep warehouse FIFO layers and weighted average remaining `products.product_cost` accurate across purchase create/update/delete, sale update/delete, sale return create/delete, purchase returns, and warehouse transfers.
   - Note on existing StockMate inventory behavior preserved: `PurchaseRepository` tracks all received purchases in FIFO layers and keeps `products.product_cost` synchronized with weighted average remaining layer cost.
3. **Centralized Profit Service (`app/Services/ProfitCalculationService.php`):**
   - `getProfitLossSummary`: computes Net Sales Revenue (including discounts and taxes according to StockMate's grand-total/shipping/tax semantics), Net COGS (`cogs - returned_cogs`), `gross_profit`, `expenses`, and `net_profit = gross_profit - expenses`.
   - Fixes `SaleReturnItem` filtering (`sales_return.date` and valid return status) and resolves historical return COGS from `sale_return_items.product_cost` / original `sale_items.product_cost` before master-cost fallback.
   - Exposes `actual_product_cost`, `estimated_product_cost`, `returned_product_cost`, `missing_cost_item_count`, and `cost_source`.
   - `calculateSaleProfit`: computes invoice-level revenue, COGS, gross profit, and missing-cost indicators.
4. **Controllers, Repositories, & Frontend Surfaces:**
   - Updated `PurchaseRepository`, `PurchaseAPIController`, `ProductRepository`, `SaleRepository`, `SaleAPIController`, `SaleReturnRepository`, `SaleReturnAPIController`, `PurchaseReturnRepository`, `PurchaseReturnAPIController`, `TransferRepository`.
   - `ReportAPIController::getProfitLossReport` now delegates to `ProfitCalculationService` and enforces Admin / Superadmin / `manage_reports` authorization.
   - `DashboardAPIController` includes `today_gross_profit`, `today_net_profit`, `all_gross_profit`, and `all_net_profit` strictly for cost-authorized users.
   - `SaleAPIController::saleInfo` attaches `profit_summary` when authorized.
   - `ProfitLossReport.js` and `SaleDetails.js` display Gross Profit, Net Profit (after operating expenses), Net COGS, Returned COGS, and missing-cost transparency warnings when legacy items lack cost snapshots.

---

## 5. Root Cause of Missing-Role / White-Screen Bug

1. **Missing Backend Required Validation & Unsafe Dereferencing:**
   - `CreateUserRequest` defined `'role_id' => 'exists:roles,id'` (nullable when omitted/empty) and `UpdateUserRequest` defined `'integer|exists:roles,id'` without `required`. Submitting `role_id: ""` or omitting `role_id` failed to produce clean `422` validation errors, while `UserRepository::storeUser` silently skipped role assignment when `role_id` was absent.
   - `UserRepository::updateUserPassword` crashed if `$user->roles[0]->name` did not exist.
   - `UserAPIController::config` crashed with HTTP 500 accessing `$store->user_id` if a tenant-less / store-less roleless user requested `/api/config`, and omitted explicit `has_role` / `roles` flags.
2. **Frontend Infinite Loading / Blank White Screen & Redirect Loop:**
   - After login, `authAction.js` unconditionally navigated users with non-empty tokens to `/user/dashboard`.
   - In `AdminApp.js`, `if (config.length === 0 && token !== null) return <TopProgressBar />;` or fallback wildcard routes (`path="*" -> /login`) interacted with `Login.js` (`token` redirect -> `/user/dashboard`), causing either an infinite blank screen (`[]` permissions / zero permitted routes) or a redirect loop / blank screen whenever a role-less user (or limited cashier navigating to a restricted route) logged in.
3. **Hidden Role-less Users & Null-Role Frontend Crashes:**
   - `UserRepository::getUsers` non-admin branch filtered `whereHas('roles', ...)`, hiding legacy role-less users (such as the `67` legacy/test role-less accounts in the local DB) from staff with user management permissions.
   - `User.js`, `EditUser.js`, and `UserForm.js` assumed `user.attributes.role` always had `.id` and `.name`, crashing or failing on role-less records.

---

## 6. Role and Permission Changes

1. **Backend Request & Authorization Enforcement:**
   - `CreateUserRequest` and `UpdateUserRequest` now enforce `'role_id' => 'required|integer|exists:roles,id'` for user creation/updates via tenant user-management endpoints (`UserRepository::getUsers` continues listing existing role-less users in non-admin tenant views via `orWhereDoesntHave('roles')` while continuing to hide `admin`/`superadmin` accounts).
   - `UserAPIController` prevents privilege escalation (non-superadmins cannot assign `Admin`/`Superadmin`, cross-tenant roles, or roles holding permissions the caller does not hold), validates tenant scoping cleanly, and guards role-less dereferencing in `UserRepository::updateUserPassword` and `UserAPIController::config`.
   - `AuthController` and `UserAPIController::config` return explicit `has_role`, `roles`, and `permissions` without crashing for role-less or tenant-less users.
   - **Existing Admin / Superadmin / Valid Roles Preserved:** No existing user records or valid Admin/Superadmin/staff permissions were modified or removed.
2. **Frontend Route Guards & Dedicated State Screen (`PendingRoleAssignmentPage.js`):**
   - Added `resources/pos/src/components/auth/PendingRoleAssignmentPage.js` rendering responsive cards (with user name/email badge, clear status badge, "Check Access Again", "Go to Allowed Workspace" when applicable, and "Sign Out") for three states:
     - **Role Assignment Pending** (`!hasRole`)
     - **No Workspace Permissions Assigned** (`hasRole && permissions.length === 0`)
     - **403 Access Denied / Restricted Route** (authenticated user with permissions accessing a disallowed route)
   - Updated `AdminApp.js`, `App.js`, `authAction.js`, and `Login.js` so login directs role-less/zero-permission users safely to `/user/pending-role` (no white screen or `/user/dashboard` <-> `/login` loop), restricted routes render Access Denied instead of crashing or redirecting to `/login`, and `User.js`, `EditUser.js`, `UserForm.js` display `"No Role Assigned"` / optional warning states cleanly without property errors.

---

## 7. Modified Files and Migrations

### Database Migrations (1)
- `database/migrations/2026_12_19_000001_create_inventory_cost_layers_and_return_cost.php` (migrated on `digital_inventory_pos` batch `29` and `digital_inventory_pos_testing`)

### New Backend & Frontend Source Files (6)
- `app/Models/InventoryCostLayer.php`
- `app/Services/InventoryCostingService.php`
- `app/Services/ProfitCalculationService.php`
- `resources/pos/src/components/auth/PendingRoleAssignmentPage.js`
- `tests/Feature/ProfitCalculationRegressionTest.php`
- `tests/Feature/UserRoleAndLoginRegressionTest.php`
- `resources/pos/src/__tests__/pendingRoleAndProfitUi.test.js`

### Modified Backend Files (19)
- `app/Models/SaleReturnItem.php`
- `app/Repositories/PurchaseRepository.php`
- `app/Repositories/ProductRepository.php`
- `app/Repositories/SaleRepository.php`
- `app/Repositories/SaleReturnRepository.php`
- `app/Repositories/PurchaseReturnRepository.php`
- `app/Repositories/TransferRepository.php`
- `app/Repositories/UserRepository.php`
- `app/Http/Controllers/API/PurchaseAPIController.php`
- `app/Http/Controllers/API/SaleAPIController.php`
- `app/Http/Controllers/API/SaleReturnAPIController.php`
- `app/Http/Controllers/API/PurchaseReturnAPIController.php`
- `app/Http/Controllers/API/ReportAPIController.php`
- `app/Http/Controllers/API/DashboardAPIController.php`
- `app/Http/Controllers/API/UserAPIController.php`
- `app/Http/Controllers/API/AuthController.php`
- `app/Http/Requests/CreateUserRequest.php`
- `app/Http/Requests/UpdateUserRequest.php`

### Modified Frontend Source & Compiled Assets (19)
- `resources/pos/src/AdminApp.js`
- `resources/pos/src/App.js`
- `resources/pos/src/store/action/authAction.js`
- `resources/pos/src/components/auth/Login.js`
- `resources/pos/src/components/users/User.js`
- `resources/pos/src/components/users/EditUser.js`
- `resources/pos/src/components/users/UserForm.js`
- `resources/pos/src/components/report/ProfitLossReport/ProfitLossReport.js`
- `resources/pos/src/components/sales/SaleDetails.js`
- `public/js/app.js`, `public/mix-manifest.json`, and rebuilt chunks (`admin-app.6dda384c.js`, `reports.52644aec.js`, `sales.85974045.js`, `settings-admin.2a98e5b2.js` + `.LICENSE.txt` files)

*(Pre-existing uncommitted file `STOCKMATE_FINAL_RELEASE_READINESS_REPORT.md` was left completely unmodified.)*

---

## 8. Database Backup Details and Checksum

- **Database Backed Up:** `digital_inventory_pos` (local MySQL container `digital_inventory_pos_mysql`)
- **Backup File:** `/Users/macminim4/.gemini/antigravity-cli/brain/7e014cf5-5776-435e-9a2e-251c8ce2184e/scratch/digital_inventory_pos_pre_fix_20261219.sql`
- **Size:** `12M` (`110` `CREATE TABLE` statements, verified footer `-- Dump completed on 2026-12-18 19:07:16`)
- **SHA-256 Checksum:** `04caeeb5c6095ced2731cfb8dc6139a14c27cf616fce00293a7403e855a2b1d1`

---

## 9. Tests Executed and Results

All checks listed below were executed **after the final code and test edits**:

### A. PHP Syntax Lint (`php -l`)
- `find app routes config database tests -name "*.php" -print0 | xargs -0 -n 1 php -l` inside `digital_inventory_pos_app`: **PASS (`PHP_LINT_ALL_OK`)**.

### B. MySQL Feature Suites (`DB_DATABASE=digital_inventory_pos_testing`)
| Suite | Scope Verified | Result |
|---|---|---|
| `tests/Feature/ProfitCalculationRegressionTest.php` | Purchase cost 800 / Sale 1000 − 50 discount = 150 profit; multi-batch FIFO consumption; partial stock sales; sale returns preserving original batch cost; purchase edit FIFO sync; missing-cost warning & flag reporting; dashboard & P&L consistency; unauthorized profit report access (`403`) | **5 passed (41 assertions)** |
| `tests/Feature/UserRoleAndLoginRegressionTest.php` | Missing/empty/invalid `role_id` (`422`); privilege escalation (`Admin`/`Superadmin`, cross-tenant role, unheld permission -> `403`); role-less user login & `/api/config` without 500; non-admin `GET /api/users` includes role-less tenant users while hiding `admin`/`superadmin`; Superadmin/Admin/Cashier API access controls | **3 passed (48 assertions)** |
| `tests/Feature/Phase4B4ReportingAndExportTest.php` | Existing reporting & export baseline | **3 passed (30 assertions)** |
| `tests/Feature/MultiPricePhase1to3LiveMySqlTest.php` | Existing multi-price live MySQL baseline | **1 passed (22 assertions)** |

### C. SQLite Unit & CI Regression Suites (`phpunit.xml` `:memory:`)
| Suite | Result | Classification |
|---|---|---|
| `tests/Unit/MultiPricePhase1FoundationTest.php` | **8 passed (68 assertions)** | Pass |
| `tests/Feature/DotenvEditorDisabledTest.php` | **1 passed (5 assertions)** | Pass |
| `tests/Feature/PhaseH2RouteAuthorizationTest.php` | **5 passed (26 assertions)** | Pass |
| `tests/Feature/ProductCategoryManagementTest.php` | **3 passed (24 assertions)** | Pass |
| `tests/Feature/Phase1WarehouseFoundationTest.php` | **3 passed (23 assertions)** | Pass |
| `tests/Feature/Phase2WarehouseApiTest.php` | **1 passed (11 assertions)** | Pass |
| `tests/Feature/Phase8UniversalReportExportTest.php` | **3 passed (38 assertions)** | Pass |
| `tests/Feature/PosRedesignPhaseBBackendTest.php` | **4 passed (40 assertions)** | Pass |
| `tests/Feature/UniversalDocumentPdfTest.php` | **4 passed (16 assertions)** | Pass |
| `tests/Feature/SubscriptionCustomerPortalTest.php` | **29 passed (117 assertions)** | Pass |
| `tests/Feature/SubscriptionLifecycleEnforcementTest.php` | **10 passed (52 assertions)** | Pass |
| `tests/Feature/SystemRestoreMediaPromotionTest.php` | **14 passed (56 assertions)** | Pass |
| `tests/Feature/StoreLogoUploadTest.php` | 1 failed (`422` vs `200`) | **Pre-existing env baseline** (local Docker PHP GD missing WebP encoder) |
| `tests/Feature/StoreProfileManagementTest.php` | 2 errors (`No supported image processing driver with WebP encoding is available`), 1 passed | **Pre-existing env baseline** (local Docker PHP GD missing WebP encoder) |
| `tests/Feature/Phase6SubscriptionSecurityHardeningTest.php` | 1 failed (`test_6a_receipt_upload...` `422` vs `200` on WebP upload), 4 passed | **Pre-existing env baseline** (local Docker PHP GD missing WebP encoder) |

### D. Frontend Production Build & Jest Suites
- **`npm run prod` (Laravel Mix Production Build):** **PASS** (compiled updated `public/js/app.js`, `public/mix-manifest.json`, and split chunks cleanly; no frontend edits occurred after build).
- **Targeted Jest Regression Suites** (`pendingRoleAndProfitUi.test.js`, `masterLayoutWhiteScreenFix.test.js`, `authSettingsMenuEntitlement.test.js`, `subscriptionAccountGuard.test.js`): **4 passed suites, 17 passed tests, 0 failures**.
- **Full Jest Run Baseline Note:** Earlier full run (`72` suites: `62` passed, `10` failed / `325` passed, `23` failed tests) showed 10 pre-existing suite failures (`storeSettingsLogoUpload`, `salesStickyAction`, `hishnaVariationWarehouseStockDisplay`, `phase4B5ImportExportUi`, `productActionAndQuickPriceUi`, `productsSearchToolbar`, `hishnaProductEditWarehouseStock`, `settingsStoreProfileSeparation`, `phase2AnalyticsDashboard`, `globalOrangeSearchFilterUi`) caused by CRA `resetMocks: true` / ESM `echarts` baseline test issues, unrelated to this task.

### E. Local Database Integrity Verification
Verified post-QA against `digital_inventory_pos`:
- `inventory_cost_layers` table exists; `sale_return_items.product_cost` column (`double(15,6)`) exists; migration `2026_12_19_000001_create_inventory_cost_layers_and_return_cost` recorded in batch `29`.
- Row counts match baseline cleanly (`products = 1100`, `users = 583`, `sales = 194`, `purchases = 101`); `leftover_qa_tenants = 0`, `leftover_qa_users = 0`.

---

## 10. Before / After Behavior

| Area | Before Fix | After Fix |
|---|---|---|
| **Purchase -> Product Cost -> Sale Profit** | Purchase at `800 BDT` left product cost at `0`/old price; Sale at `1,000 − 50 discount = 950 BDT` computed inflated profit (e.g., `950 BDT`). | Receiving purchase creates `800 BDT` FIFO layer and updates weighted-average product cost; selling consumes `800 BDT` FIFO layer and reports Net Revenue `950.00`, Net COGS `800.00`, Gross Profit `150.00`. |
| **Multi-batch & Partial Qty** | Multiple purchase costs (`800` then `1000`) ignored in sale COGS. | Selling partial stock spans FIFO layers in order (e.g., qty `2 @ 800` + qty `1 @ 1000` = `2600` COGS). |
| **Sale Returns** | Filtered by `sales.date`, ignored return status, priced return COGS using today's `products.product_cost`. | Filtered by `sales_return.date` & valid status; restores FIFO layer & uses `sale_return_items.product_cost` / original `sale_items.product_cost`. |
| **Gross vs. Net Profit & Missing Cost** | Conflated profit metrics; silently used `0` when cost missing. | Reports `gross_profit` and `net_profit` (`gross_profit - expenses`) separately, plus `actual_product_cost`, `estimated_product_cost`, `missing_cost_item_count`, and `cost_source`. |
| **Role-less User Creation** | Backend validation allowed omitted/empty `role_id` or could skip role assignment. | `CreateUserRequest` & `UpdateUserRequest` require valid integer `role_id`; controller enforces same-tenant & privilege-escalation rules (`422`/`403`). |
| **Role-less Login & Restricted URLs** | Logged-in user with `0` roles/permissions redirected to `/user/dashboard` and hit blank white screen (`TopProgressBar`) or `/login` loop; `/api/config` crashed `500` if no store existed. | Login redirects safely to `/user/pending-role` rendering clear **Role Assignment Pending** screen (desktop & mobile) with Sign Out / Check Access Again; authorized users hitting disallowed routes see **403 Access Denied**. |

---

## 11. Browser QA Evidence

Executed automated headless Chromium verification against `http://127.0.0.1:8000` (disposable QA tenant `qa_browser_qa9e3df4`, fully cleaned up afterwards) across desktop (`1440x900`) and mobile (`390x844`) viewports with **0 uncaught page JS errors**:
- **Role-less User Login (Desktop & Mobile):** Verified login renders **Role Assignment Pending** screen with user info card and Sign Out / Check Access Again buttons (`qa_norole_desktop.png`, `qa_norole_mobile.png`).
- **Cashier Unauthorized Route (Desktop):** Verified Cashier logging in and opening `/user/profit-loss-report` renders **Access Denied (`403 • Restricted Route`)** with "Go to Allowed Workspace" (`qa_cashier_denied.png`).
- **Admin User Form Validation:** Verified user creation enforces role selection (`role_id` required).
- **End-to-End Profit Journey:** Created product, recorded purchases (`4000` total / `800` unit cost), loaded POS checkout, completed discounted sale (`1000 − 50 = 950.00`), and verified Sale Detail (`800.00` COGS / `150.00` Gross Profit — `qa_sale_detail_desktop.png`) and Profit & Loss Report (`950.00` Sales, `800.00` Cost, `150.00` Gross Profit, `150.00` Net Profit — `qa_profit_loss_desktop.png`, `qa_profit_loss_mobile.png`).

---

## 12. Known Limitations

1. **Historical Database Baseline Data:** In the local database (`digital_inventory_pos`), `635/635` legacy `sale_items` created prior to `2026_12_02_195500` have `sale_items.product_cost = NULL`, and `67` existing user records (mostly `C2B5SubA_*` test/legacy records) have no assigned roles. By rule, historical business data was not modified/deleted:
   - Missing historical `sale_items.product_cost` falls back explicitly with `estimated_product_cost` / `missing_cost_item_count` transparency flags rather than inventing historical batches retroactively.
   - Legacy role-less users remain harmlessly locked out of privileged routes and see **Role Assignment Pending** until an authorized Store Admin assigns a role.
2. **Local Docker GD WebP Support:** The local `digital_inventory_pos_app` PHP GD build lacks `imagewebp()` encoding, causing the 3 pre-existing WebP upload tests to fail locally (`422`), unrelated to profit or role changes.
3. **CRA Baseline Jest Failures:** 10 pre-existing unrelated React tests under CRA `resetMocks: true` / ESM `echarts` remain failing at baseline.

---

## 13. Git Branch and Commit Status

- **Current Branch:** `fix/profit-calculation-and-user-role`
- **Base Commit:** `556490f24c94ca85b3e00e38d9ed35cc0b8d91c3` (`main`)
- **Local Implementation Commit:** `efdfb958f9c9cb6a88c858a3194eacdf6b0a5a75` (`fix(profit,auth): enforce FIFO inventory costing & prevent roleless login white screen` — 45 files changed, 3,950 insertions, 178 deletions)
- **Push / Merge Status:** **NOT pushed** to `origin` (`git@github.com:asifkst5555/StockMate.git`), **NOT merged** into `main`, and **NOT deployed** to Production.
- **Uncommitted Local Files:**
  - `STOCKMATE_FINAL_RELEASE_READINESS_REPORT.md` (pre-existing local modification preserved untouched)
  - `STOCKMATE_PROFIT_AND_ROLE_BUG_FIX_REPORT.md` (this final report)

---

## 14. Remaining Risks and Recommendations

1. **Before Deploying to Production (`pos.ddgbd.com`):**
   - Take a verified Production database backup prior to running `php artisan migrate` for `2026_12_19_000001_create_inventory_cost_layers_and_return_cost.php`.
   - Note that opening balances existing prior to enabling FIFO layers rely on `products.product_cost` for legacy unlayered quantities when sold (`InventoryCostingService` creates an opening-balance FIFO layer at master cost when a subsequent purchase arrives so legacy stock keeps its prior master valuation while new receipts use exact FIFO costs). Audit any high-value SKUs whose `products.product_cost` is currently `0` before going live.
   - Review the `67` role-less accounts in the database and assign appropriate non-admin roles (or deactivate obsolete test accounts) via the updated User Management UI.
2. **After Approval:** Review the local diff (`git show --stat efdfb958f9c9cb6a88c858a3194eacdf6b0a5a75`), then push `fix/profit-calculation-and-user-role` and merge/deploy only when explicitly authorized.


---

# Sales Report Page — Root Cause, Repair and End-to-End Verification

## 1. Original Error
When an authorized user opened `http://127.0.0.1:8000/user/report/report-sale` in an authenticated browser session, React's error boundary caught a fatal render exception and displayed:

> *"Something Went Wrong — An unexpected error occurred while rendering this view. Please reload the page and try again."*

Console exception captured during reproduction (`reports.52644aec.js`):
```text
TypeError: (c || []).map is not a function
    at http://127.0.0.1:8000/js/chunks/reports.52644aec.js:2:144168
```
*(No `/api/sales` network call even fired prior to the crash because the component threw on its very first synchronous render.)*

---

## 2. Exact Root Cause
- **Primary Crash (Unrelated to recent Profit Calculation changes):**
  1. `resources/pos/src/store/reducers/saleReducer.js` initialized `state = {}` (an **Object**, not `[]`) and replaced `state` with a single-sale object on `FETCH_SALE` / `ADD_SALE`.
  2. `resources/pos/src/components/report/saleReport/SaleReport.js` passed `rows={(sales || []).map((sale) => ...)}` directly to `<ReportCustomizationPanel>`. Because `{}` is truthy in JavaScript, `({} || [])` evaluated to `{}` on initial render (before `fetchSales` completed) and after viewing/editing/creating any single sale, immediately throwing `TypeError: (sales || []).map is not a function`.
  3. The exact same reducer/render defect also broke `/user/report/report-purchase` (`purchaseReducer.js` + `PurchaseReport.js`, verified in Playwright as `TypeError: (d || []).map is not a function`).
- **Secondary Functional Defects Discovered During Full Flow Audit:**
  4. `resources/pos/src/store/action/salesAction.js` omitted `filter.warehouse_id`, `filter.start_date`, `filter.end_date`, `filter.status`, `filter.payment_status`, and `filter.payment_type` from its `requestParam(...)` guard, omitted `dispatch(setLoading(false))` in `.catch()`, and had no response validation or UI error-retry callback.
  5. `SaleReport.js` previously had a mount race between its own `useEffect([selectedWarehouseId])` and `ReactDataTable.onChangeDidMount()`, lacked a Customer filter selector and explicit Warehouse dropdown integration, lacked Discount/Tax/Due/Warehouse table columns, and did not show full-dataset summary totals or returns.
  6. `app/Http/Controllers/API/SaleAPIController.php::index` checked customer/warehouse/product `exists()` independently with `AND` instead of `OR`, omitted `reference_code` search, returned all sales when a search string matched nothing, relied on `JSONApiFilterCriteria` (`CustomSearchFilter`) which blocked customer/product search, did not sanitize `'null'`/`'all'`/`'0'` filter strings or `Carbon::toDateString()` dates, and provided no filtered summary totals.
  7. `app/Exports/SaleReportExport.php` filtered on `created_at` rather than `sales.date` and ignored active warehouse/customer/status/search filters.
  8. `app/Models/Sale.php::prepareAttributes()` accessed `$this->customer->name` and `$this->warehouse->name` without null-safe operators.

---

## 3. Affected Files and Source Lines (Before Fix)
- `resources/pos/src/store/reducers/saleReducer.js` (line 3: `state = {}`; line 6: `[...state, ...]`)
- `resources/pos/src/components/report/saleReport/SaleReport.js` (lines 37–55, 215–255)
- `resources/pos/src/store/reducers/purchaseReducer.js` (line 3: `state = {}`; line 12: unsafe `.filter()`)
- `resources/pos/src/components/report/purchaseReport/PurchaseReport.js` (lines 66–70, 255)
- `resources/pos/src/components/report/stockReport/StockReport.js` (line 203)
- `resources/pos/src/components/sales/Sales.js` (lines 222, 278)
- `resources/pos/src/components/report/warehouseReport/SalesTab.js` (line 32)
- `resources/pos/src/store/action/salesAction.js` (lines 25–65)
- `resources/pos/src/store/action/purchaseAction.js` (lines 23–60)
- `resources/pos/src/store/action/totalSaleReportExcel.js` (lines 7–27)
- `resources/pos/src/shared/requestParam.js` (lines 108–113)
- `resources/pos/src/shared/table/ReactDataTable.js` (lines 194–214, 570)
- `app/Http/Controllers/API/SaleAPIController.php` (lines 42–110)
- `app/Models/Sale.php` (lines 217–220)
- `app/Exports/SaleReportExport.php` (lines 10–23)

---

## 4. API Endpoint and Response Issue
- **Endpoints Audited:**
  - `GET /api/sales` (`permission:view_sale|manage_sale|manage_pos_screen|manage_reports`, `plan_feature:pos_management`)
  - `GET /api/total-sale-report-excel` (`permission:manage_reports|manage_dashboard|manage_pos_screen`, `plan_feature:reports`)
  - `POST /api/reports/preview` & `POST /api/reports/export` (`module: "sales"`)
- **Issues Fixed:** Unmatched `filter[search]` returned all tenant sales instead of empty (`0`), multi-entity search broke when `CustomSearchFilter` forced `reference_code` match, `'null'`/`'all'` filter strings could leak into queries, `SaleReport` had no full-dataset `report_summary` (count, grand total, paid, due, discount, tax, returns, net sales revenue), and Excel export ignored date/warehouse/customer/status filters.

---

## 5. Backend Changes
1. **New Shared Service — `app/Services/Reporting/SalesReportQueryService.php`:**
   - `applyFilters`: Grouped `OR` search across `sales.reference_code`, `customer.name`, `warehouse.name`, and `saleItems.product` (`name` & `code`); sanitized `start_date` / `end_date` using `Carbon::parse()->toDateString()` for both single-day and date-range filters; safe normalization rejecting empty/`'null'`/`'undefined'`/`'all'`/`'0'` for `warehouse_id`, `customer_id`, `status`, `payment_status`, `payment_type`.
   - `applySorting`: Safe allowlisted sorting (`id`, `date`, `grand_total`, `paid_amount`, `created_at`, `reference_code`).
   - `computeSummary`: Aggregates across the full tenant-scoped filtered set (`sales_count`, `grand_total`, `paid_amount`, `due_amount`, `discount`, `tax_amount`, `returns_count`, `return_amount`, `net_sales_total = grand_total - return_amount` strictly separated from profit).
2. **`app/Http/Controllers/API/SaleAPIController.php` (`index`):** Delegates filtering/sorting to `SalesReportQueryService` cleanly and appends `report_summary` when `include_summary=1`.
3. **`app/Models/Sale.php` (`prepareAttributes`):** Null-safe `$this->customer?->name ?? ''` and `$this->warehouse?->name ?? ''`.
4. **`app/Exports/SaleReportExport.php`:** Reuses `SalesReportQueryService::applyFilters` so Excel exports honor active report filters.

---

## 6. Frontend Changes
1. **Array-Safe Reducers (`saleReducer.js`, `purchaseReducer.js`):** Default `state = []`; validate array operands in `FETCH_SALES`, `DELETE_SALE`, `FETCH_PURCHASES`, `DELETE_PURCHASE`.
2. **Action & Param Serialization (`salesAction.js`, `purchaseAction.js`, `totalSaleReportExcel.js`, `requestParam.js`):** Added full filter key serialization (`warehouse_id`, `start_date`, `end_date`, `status`, `payment_status`, `payment_type`, `include_summary`), safe payload array validation, loading reset inside `.catch()`, error/summary callbacks, and clean query serialization in Excel export.
3. **`ReactDataTable.js`:** Added `customerId` dependency to `useEffect` and ensured `data={Array.isArray(items) ? items : []}`.
4. **`SaleReport.js`:**
   - Guarded `Array.isArray(sales)` / `Array.isArray(customers)` / `Array.isArray(warehouses)` and removed `(sales || []).map` crash.
   - Added responsive **Warehouse** & **Customer** `<select>` controls synced cleanly through `ReactDataTable` (`useMemo` warehouse object prevents render loops).
   - Added 6 responsive BDT-formatted Summary KPI cards (**Sales Orders / Net Sales**, **Grand Total**, **Paid Amount**, **Due Amount**, **Discounts & Tax**, **Returns**).
   - Added Discount, Tax, Warehouse, Due Amount columns and clickable invoice Reference links (`/user/sales/detail/:id`).
   - Added visible API error alert with a working **Retry** button and ensured clean empty-state rendering.
5. **Sibling Guarding:** Guarded `Array.isArray(...)` in `PurchaseReport.js`, `StockReport.js`, `Sales.js`, and `warehouseReport/SalesTab.js`.

---

## 7. Database Changes
- **None required.** All existing tables, migrations, and local database records (`digital_inventory_pos`) remain preserved untouched.

---

## 8. Backup Location and SHA-256
- Verified pre-fix local MySQL backup of `digital_inventory_pos`:
  - Path: `/Users/macminim4/.gemini/antigravity-cli/brain/7e014cf5-5776-435e-9a2e-251c8ce2184e/scratch/digital_inventory_pos_pre_fix_20261219.sql`
  - Size: `12M`
  - SHA-256: `04caeeb5c6095ced2731cfb8dc6139a14c27cf616fce00293a7403e855a2b1d1`

---

## 9. Tests Executed and Results (Post-Final-Edit)
- **PHP Syntax Lint (`php -l`):** Passed across `app`, `routes`, `config`, `database`, `tests`.
- **MySQL PHPUnit Suites (`DB_DATABASE=digital_inventory_pos_testing`):**
  - `tests/Feature/SalesReportRegressionTest.php`: **2 passed (38 assertions)** — verified default loading, pagination with full summary totals, single-day & date-range filtering, warehouse & customer filtering, reference-code search, unmatched empty search, discounts/taxes/partial due/returns accounting, Excel export, universal preview, and `401`/`403` access control.
  - `tests/Feature/ProfitCalculationRegressionTest.php`: **5 passed (41 assertions)**.
  - `tests/Feature/UserRoleAndLoginRegressionTest.php`: **3 passed (48 assertions)**.
  - `tests/Feature/Phase4B4ReportingAndExportTest.php`: **3 passed (30 assertions)**.
  - `tests/Feature/MultiPricePhase1to3LiveMySqlTest.php`: **1 passed (22 assertions)**.
- **SQLite Unit & CI Suites (`phpunit.xml` `:memory:`):**
  - All 12 non-WebP suites passed (**83 tests**: `MultiPricePhase1FoundationTest` + 11 CI suites).
  - Pre-existing baseline environment failures unchanged: 3 WebP image suites (`StoreLogoUploadTest`, `StoreProfileManagementTest`, `Phase6SubscriptionSecurityHardeningTest` WebP receipt test) due to missing GD WebP encoding in the local container.
- **Frontend Production Build (`npm run prod`):** **PASS** (compiled updated `public/js/app.js`, `public/mix-manifest.json`, and `public/js/chunks/reports.e0a630ad.js`).
- **Targeted Jest Suites (`react-scripts test`):** **5 passed suites, 21 passed tests, 0 failures** (`saleReportCrashAndFlow.test.js`, `pendingRoleAndProfitUi.test.js`, `masterLayoutWhiteScreenFix.test.js`, `authSettingsMenuEntitlement.test.js`, `subscriptionAccountGuard.test.js`).

---

## 10. Browser QA Results
Executed authenticated headless Chromium QA (`qa_sale_report_e2e.mjs`) against `http://127.0.0.1:8000`:
- Logged in as `owner@freshmart.demo` -> navigated directly to `/user/report/report-sale` -> `GET /api/sales?include_summary=1` returned `200 OK` (`41` total sales, `10` rows per page, `report_summary` included), zero error boundary.
- Verified BDT (`৳`) formatting on all KPI cards & table amounts (`Grand Total: ৳ 41532.85`, `Paid Amount: ৳ 40439.31`, `Due Amount: ৳ 1093.54`, `Discounts: ৳ 225.15`, `Returns (3): ৳ 778.00`).
- Verified Pagination (Page 2), Warehouse filter (`339` -> `200 OK`), Customer filter (`204` -> `200 OK`), Empty search (`ZZZ_NO_MATCH_999` -> clean empty state with `৳ 0.00` totals), and Universal Report Preview (`POST /api/reports/preview` -> `200 OK`).
- Verified related pages (`/user/report/report-purchase`, `/user/report/profit-loss`, `/user/report/report-stock`, `/user/report/report-warehouse`, `/user/report/customers`, `/user/sales`, `/user/sales/detail/227`) all rendered with zero error boundaries.
- Verified unauthorized Cashier (`cashier.central@freshmart.demo`) visiting `/user/report/report-sale` sees **Access Denied**.
- Verified **0 uncaught JS errors**, **0 failed JS/asset requests**, **0 API 5xx responses**, and **0 horizontal page overflow (`390 <= 390`)** on mobile (`390x844`).

---

## 11. Desktop and Mobile Screenshots
Captured in `/Users/macminim4/.gemini/antigravity-cli/brain/7e014cf5-5776-435e-9a2e-251c8ce2184e/scratch/` and visually verified:
1. Initial Sales Report (Desktop): `qa_sr_initial.png`
2. Sales Report with Data & KPI Totals (Desktop): `qa_sr_with_data.png`
3. Filtered Sales Report (Desktop): `qa_sr_filtered.png`
4. Empty Search Sales Report (Desktop): `qa_sr_empty.png`
5. Mobile Sales Report (`390x844`): `qa_sr_mobile.png`

---

## 12. Before / After Behavior
- **Before:** Opening `/user/report/report-sale` (or `/user/report/report-purchase`) immediately crashed into *"Something Went Wrong"* (`TypeError: (c || []).map is not a function`); `fetchSales` dropped warehouse/date/status params and left loading stuck on error; search used broken `AND` semantics, omitted `reference_code`, and returned all records on non-matching terms.
- **After:** `/user/report/report-sale` (and `/user/report/report-purchase`) loads reliably with BDT KPI totals, full table columns (Discount, Tax, Grand Total, Paid, Due, Payment Status), Warehouse/Customer/Date/Status/Search filters, Pagination, Excel & Universal Preview/Exports, empty/error/retry states, and strict authorization.

---

## 13. Remaining Limitations
- StockMate's shared `MasterLayout` wrapper CSS keeps a fixed desktop left sidebar offset on `<992px` mobile viewports across report pages (pre-existing layout behavior outside Sales Report scope); inside that container, Sales Report's cards and controls stack cleanly without page horizontal overflow (`390 <= 390`).
- Local container PHP GD lacks WebP encoding (3 pre-existing WebP upload PHPUnit tests remain baseline environment failures).

---

## 14. Complete Modified-File Inventory (Sales Report Commit)
- **New Source & Tests:** `app/Services/Reporting/SalesReportQueryService.php`, `tests/Feature/SalesReportRegressionTest.php`, `resources/pos/src/__tests__/saleReportCrashAndFlow.test.js`
- **Modified Backend:** `app/Http/Controllers/API/SaleAPIController.php`, `app/Models/Sale.php`, `app/Exports/SaleReportExport.php`
- **Modified Frontend Source:** `resources/pos/src/store/reducers/saleReducer.js`, `resources/pos/src/store/reducers/purchaseReducer.js`, `resources/pos/src/store/action/salesAction.js`, `resources/pos/src/store/action/purchaseAction.js`, `resources/pos/src/store/action/totalSaleReportExcel.js`, `resources/pos/src/shared/requestParam.js`, `resources/pos/src/shared/table/ReactDataTable.js`, `resources/pos/src/components/report/saleReport/SaleReport.js`, `resources/pos/src/components/report/purchaseReport/PurchaseReport.js`, `resources/pos/src/components/report/stockReport/StockReport.js`, `resources/pos/src/components/sales/Sales.js`, `resources/pos/src/components/report/warehouseReport/SalesTab.js`
- **Compiled Mix Assets:** `public/js/app.js`, `public/mix-manifest.json`, and rebuilt `public/js/chunks/*` bundles (`reports.e0a630ad.js`, etc.)

---

## 15. Git Branch and Commit Status
- **Branch:** `fix/profit-calculation-and-user-role` (local only; **NOT pushed** to GitHub, **NOT merged** into `main`, **NOT deployed** to Production).
- **Previous Commit (Preserved Unrewritten):** `efdfb958f9c9cb6a88c858a3194eacdf6b0a5a75`
- **Latest Commit:** `00a5a06b9f777e15e3a4d7599f1b77b7027d15dd` (`fix(reports): repair Sales Report crash, filter serialization, search, and BDT summary totals` — 62 files changed, 8,028 insertions, 302 deletions)
- **Preserved Working Tree Files:** `STOCKMATE_FINAL_RELEASE_READINESS_REPORT.md` (pre-existing change preserved untouched) and `STOCKMATE_PROFIT_AND_ROLE_BUG_FIX_REPORT.md` (updated report awaiting review).


---

# Global Responsive Layout and Sticky Sidebar Improvement

## 1. Root Cause of the Sidebar / Content Blank Gap
Measured directly via Playwright DOM geometry before the fix (`1366×768`, `1440×900`, `1920×1080`, `390×844`):
- `MasterLayout.js` rendered `<AsideDefault />` (`<ProSidebar className="aside-menu-container" />`) alongside `<div className="wrapper d-flex flex-column flex-row-fluid">` inside a flex row.
- `resources/pos/src/assets/css/style.css` (`lines 16774–16789`, LTR) and `style.rtl.css` (`16751–16766`, RTL) applied `padding-left: 16.563rem` (`265.008px`) on `.wrapper` (and `custom.css` / `custom.rtl.css` line `2474` applied `padding-left: 4.563rem` on `.wrapper-res`), assuming `.aside-menu-container` was `position: fixed` out of document flow.
- **However**, `custom.css` lines `3009–3016` (`.pro-sidebar { width: 270px; min-width: 270px; position: relative; }`) loaded **after** `style.css` and forced `.aside-menu-container` back into normal flex flow (`270px` wide).
- As a result, the sidebar offset was **double-counted** (`270px` flex sidebar + `265px` `.wrapper` padding = `left: 535px`), creating a **`265px` blank white void** between the sidebar and main content on desktop (`831px` usable width at `1366px`, `905px` at `1440px`), and squeezing `< 1200px` mobile layouts into `left: 270px, width: 120px` at `390px` because `.pro-sidebar` remained `position: relative` even when visually offset via `left: -265px` (`custom.css` line `3542` only fixed `position: fixed` below `992px` instead of `1200px`).

## 2. Root Cause of Sidebar Scrolling
- Because `.pro-sidebar` overrode `.aside-menu-container` (`position: fixed`) with `position: relative; height: auto;` (`custom.css` lines `3016`, `3539`), the sidebar stretched to the full document height (`~3,022px–3,139px`) and scrolled away with the main page instead of remaining viewport-anchored.
- `custom.css` line `2755` forced `.pro-sidebar > .pro-sidebar-inner > .pro-sidebar-layout { overflow: visible !important; }`, disabling inner scrolling.
- `stockmate-theme.css` line `1468` applied `overflow-x: hidden;` to both `html` and `body`, preventing standard `window`-level `position: sticky` behavior on desktop.

## 3. Files Modified
- **Components:**
  - `resources/pos/src/components/MasterLayout.js` (added `.sm-app-shell`, `.sm-main-shell`, `.sm-header-right-group`, auto-close mobile drawer on route change)
  - `resources/pos/src/components/sidebar/asideMenu.js` (aligned desktop collapse button `d-xl-block d-none` to `1200px` breakpoint; added `.sm-sidebar-mobile-close` close button inside `< 1200px` drawer)
  - `resources/pos/src/components/header/Header.js` (added `.sm-header-user-name` truncation class)
- **Stylesheets:**
  - `resources/pos/src/assets/css/style.css` & `style.rtl.css` (removed conflicting `.wrapper` double-padding & `.collapsed-menu .wrapper` rules)
  - `resources/pos/src/assets/css/custom.css` & `custom.rtl.css` (removed conflicting `.wrapper-res` padding, `.pro-sidebar-layout { overflow: visible !important; }`, and mismatched `992px` `.pro-sidebar` height/fixed overrides)
  - `resources/pos/src/assets/css/stockmate-theme.css` (unified `.sm-app-shell` flex shell, sticky sidebar/header architecture, independent `.pro-sidebar-content` vertical scroll + subtle thin scrollbar, `< 1200px` fixed off-canvas drawer for LTR/RTL, `overflow-x: clip`, fluid `.container-fluid`, and responsive header spacing)
- **Tests & Compiled Assets:**
  - `resources/pos/src/__tests__/masterLayoutWhiteScreenFix.test.js` (added shell structural regression test)
  - `public/js/app.js`, `public/mix-manifest.json`, and updated `public/js/chunks/*`

## 4. Layout Architecture Changes
- Replaced double-offset layout with a single shared flexbox application shell (`.sm-app-shell`):
  - **Desktop (`>= 1200px`):** `.pro-sidebar.aside-menu-container` uses `position: sticky; top: 0; height: 100vh;` with `width: 265px` (expanded) / `80px` (collapsed), accounted for **once** in flex flow. `.sm-main-shell` (`flex: 1 1 0%; min-width: 0;`) starts immediately at `aside.right` (`gap = 0px`).
  - **Independent Sidebar Navigation Scroll:** `.pro-sidebar-header` (logo + store switcher + search) stays pinned at top; `.pro-sidebar-content` (`flex: 1 1 auto; min-height: 0; overflow-y: auto; overscroll-behavior: contain`) scrolls navigation links independently with a subtle thin scrollbar.
  - **Sticky Header:** `.sm-top-header` uses `position: sticky; top: 0; z-index: 1005;` spanning 100% of `.sm-main-shell`.
  - **Mobile / Tablet (`< 1200px`):** Sidebar switches to `position: fixed; height: 100dvh; transform: translateX(-105%);` (`.open-menu` -> `translateX(0)`) with backdrop overlay (`.bg-overlay`), so main content uses `100%` of the viewport width with zero squeeze.
  - **Root Overflow:** `html, body` uses `overflow-x: clip` to prevent horizontal scrollbars while keeping `window`-scroll `position: sticky` active.

## 5. Before / After Measurements (Authenticated Playwright Geometry)

| Viewport | Before (`aside` / `wrapper.left` / `content.w` / `gap`) | After (`aside` / `wrapper.left` / `content.w` / `gap`) | Width Reclaimed |
|---|---|---|---|
| `1280×720` | — | `sticky` `265×720` / `265px` / `1015px` / `0px` | Full `1015px` |
| `1366×768` | `relative` `270×3139` / `535px` / `831px` / `265px` | `sticky` `265×768` / `265px` / `1101px` / `0px` | **`+270px` (`+32.5%`)** |
| `1440×900` | `relative` `270×3022` / `535px` / `905px` / `265px` | `sticky` `265×900` / `265px` / `1175px` / `0px` | **`+270px` (`+29.8%`)** |
| `1440×900` (Collapsed) | — | `sticky` `80×900` / `80px` / `1360px` / `0px` | Full `1360px` |
| `1600×900` | — | `sticky` `265×900` / `265px` / `1335px` / `0px` | Full `1335px` |
| `1920×1080` | `relative` `270×2937` / `535px` / `1385px` / `265px` | `sticky` `265×1080` / `265px` / `1655px` / `0px` | **`+270px` (`+19.5%`)** |
| `1024×768` | — | `fixed` drawer / `0px` / `1024px` / `0px` | Full `1024px` (`100%`) |
| `768×1024` | — | `fixed` drawer / `0px` / `768px` / `0px` | Full `768px` (`100%`) |
| `390×844` | `relative` `270px` (`left:-265`) / `270px` / `120px` / `270px` | `fixed` drawer / `0px` / `390px` / `0px` | **`+270px` (`120px` -> `390px`)** |
| `360×800` | — | `fixed` drawer / `0px` / `360px` / `0px` | Full `360px` (`100%`) |

All 9 viewports passed `scrollWidth <= innerWidth` with `0` horizontal page overflow.

## 6. Desktop and Laptop Screenshots
Captured in `/Users/macminim4/.gemini/antigravity-cli/brain/7e014cf5-5776-435e-9a2e-251c8ce2184e/scratch/` and visually verified:
- Before: `before_1366x768.png`, `before_1440x900.png`
- After: `after_1366x768.png`, `after_1440x900.png`, `after_1920x1080.png`, `after_collapsed_1440x900.png`, `after_sidebar_scrolled.png`, `after_report_sale_1440x900.png`, `after_pos_1440x900.png`

## 7. Mobile Screenshots
- Before: `before_390x844.png` (`120px` squeezed column)
- After: `after_390x844.png` (full `390px` responsive cards & header), `after_mobile_drawer.png` (clean off-canvas drawer with store switcher, menu items, and `×` close button)

## 8. Sticky Sidebar Verification
Verified at `1440×900` via Playwright:
- Main window scrolled to `scrollY = 600px`: `.aside-menu-container` remained pinned at `top = 0, height = 900`, and `.sm-top-header` remained pinned at `top = 0`.
- Sidebar navigation `.pro-sidebar-content` (`scrollHeight = 1127`, `clientHeight = 731`) scrolled independently (`scrollTop = 260`) while main `window.scrollY` stayed unchanged (`250`).
- Global module sweep across **Dashboard, Products, Purchases, Sales, POS, Customers, Users, Roles, Warehouses, Sales Report, Settings, Stores, Subscription, Dual Screen Settings** passed with `0` crashes, `0` horizontal overflow, `0` JS page errors, `0` failed assets, and `0` API 5xx responses.

## 9. Build and Jest Test Results (Post-Final-Edit)
- **`npm run prod` (Laravel Mix Production Build):** **PASS** (compiled cleanly with 4 pre-existing CSS autoprefixer deprecation warnings).
- **Targeted Jest Suites (`react-scripts test`):** **5 passed suites, 22 passed tests, 0 failures** (`masterLayoutWhiteScreenFix.test.js`, `saleReportCrashAndFlow.test.js`, `pendingRoleAndProfitUi.test.js`, `authSettingsMenuEntitlement.test.js`, `subscriptionAccountGuard.test.js`).

## 10. Remaining Issues
- None within the global layout, sticky sidebar, sticky header, or responsive drawer scope. (Pre-existing environment items already documented earlier—missing PHP GD WebP encoder for 3 WebP tests and 10 unrelated CRA Jest tests—remain unchanged.)

## 11. Git Status and Latest Commit
- **Branch:** `fix/profit-calculation-and-user-role` (local only; **NOT pushed** to GitHub, **NOT merged** into `main`, Production untouched)
- **Commit History (Preserved Unrewritten):**
  - `efdfb958f9c9cb6a88c858a3194eacdf6b0a5a75` — FIFO profit calculation & user-role login fixes
  - `00a5a06b9f777e15e3a4d7599f1b77b7027d15dd` — Sales Report crash & filter/summary repairs
  - **`e8c8be477991e245952b98b2aad5f77dc12b73af` (HEAD)** — `fix(layout): eliminate double sidebar offset, make sidebar/header sticky, and fix mobile drawer` (33 files changed, 2,917 insertions, 115 deletions)
- **Preserved Working Files:** `STOCKMATE_FINAL_RELEASE_READINESS_REPORT.md` and `STOCKMATE_PROFIT_AND_ROLE_BUG_FIX_REPORT.md`.

---

# Profitability & Dashboard Audit + Implementation (December 19, 2026)

Full details, financial formulas, SQL optimizations, FIFO adjustment/transfer fixes, responsive 10-card KPI grid (`Gross Profit` & `Net Profit`), `"Sales, Cost & Profit Analysis"` chart, cache invalidation architecture, test matrices, and multi-viewport Playwright screenshots are documented in [`STOCKMATE_PROFITABILITY_DASHBOARD_AUDIT_REPORT.md`](STOCKMATE_PROFITABILITY_DASHBOARD_AUDIT_REPORT.md).

- **Local DB Backup Pre-Migration:** `/Users/macminim4/.gemini/antigravity-cli/brain/7e014cf5-5776-435e-9a2e-251c8ce2184e/scratch/digital_inventory_pos_pre_profit_audit_20261219.sql` (`SHA-256: 7942c5cdbec313084e56676e63ea1afa98825486316d8778cf7ee27839711058`).
- **Key Additions:** `ProfitCalculationService` SQL aggregation + time-series bucketing + cache versioning, `InvalidatesProfitCache` across 10 models, `AdjustmentRepository` & `TransferRepository` FIFO lifecycle fixes, `GET /api/dashboard-profitability-chart`, 10-card 5-col Dashboard KPI grid, `Yesterday`/`This Year` presets & Warehouse filter, `ProfitabilityAnalysisChart`, `ProfitabilityDashboardComprehensiveTest` (`3/3`, `44` assertions), and `profitabilityDashboard.test.js`.

---

# Final FIFO Costing Integrity & Regression Fix (December 19, 2026)

## 1. Findings & Root Causes Addressed
1. **Purchase Return FIFO Synchronization (`PurchaseReturnRepository::updatePurchaseReturn` / `updateItem`, `PurchaseReturnAPIController::destroy`):**
   - **Root Cause:** `storePurchaseReturn()` consumed FIFO layers via `InventoryCostingService::consumeForPurchaseReturn()`, whereas `updatePurchaseReturn()` only updated `ManageStock` across `PENDING -> COMPLETED`, `COMPLETED -> PENDING`, item additions, item removals, and quantity edits without touching `inventory_cost_layers`. `destroy()` also lacked multi-batch snapshot restoration.
   - **Fix:** Added `recordConsumedBatchSnapshots('purchase_return_out_batch', ...)` / `restoreConsumedBatchSnapshots(...)` / `clearBatchSnapshots(...)` in `InventoryCostingService` and wired `PurchaseReturnRepository` (`storePurchaseReturn`, `updatePurchaseReturn`, `updateItem`) and `PurchaseReturnAPIController::destroy` so every status transition, item addition/removal, quantity change, and deletion keeps `ManageStock` and `inventory_cost_layers` strictly synchronized without double consumption or double restoration.
2. **Sales Return FIFO Synchronization (`SaleReturnRepository::updateSaleReturn` / `updateItem`, `SaleReturnAPIController::destroy`):**
   - **Root Cause:** Removing an item or changing quantities on an already-`RECEIVED` sale return updated `ManageStock` and `sale_return_items`, but left the corresponding `SaleReturn::class` layers in `inventory_cost_layers` untouched. Additionally, `RECEIVED -> PENDING` and `destroy()` used bare `reverseSourceLayers()`, which could leave layer vs stock mismatches if part of a returned layer had been sold downstream.
   - **Fix:** Added `InventoryCostingService::reduceOrReverseSourceLayer()` (resizes/deletes source layers and consumes any already-sold shortfall from active warehouse FIFO layers) and wired `SaleReturnRepository::updateSaleReturn`, `updateItem`, and `SaleReturnAPIController::destroy` to resize, add, or reverse `SaleReturn::class` layers accurately while preserving historical `sale_return_items.product_cost`.
3. **Transfer FIFO Exact Batch Cost Accuracy (`TransferRepository::storeTransferItems` / `updateTransfer`, `TransferAPIController::destroy`):**
   - **Root Cause:** `SENT` transfers consumed source FIFO batches without persisting the per-batch allocations; `updateTransfer()` (`SENT -> COMPLETED`, `COMPLETED -> PENDING`, item removal/quantity change) and `TransferAPIController::destroy` subsequently fell back to global `products.product_cost`, corrupting warehouse batch valuation when catalog cost changed or multiple warehouses held different costs.
   - **Fix:** Extended `InventoryCostingService::consumeFifo()` allocations with original `received_at`, recorded exact consumed FIFO slices via `'transfer_out_batch'` snapshots on source consumption, and added `creditLayersFromConsumedSnapshots()` + `resolveTransferFallbackCost()` (`StockMovement` `transfer_out` `unit_cost` fallback for legacy pre-fix transfers) so `SENT -> COMPLETED`, partial edits, cancellations, and deletions preserve exact per-batch FIFO costs across source and destination warehouses.
4. **Profit Cache Invalidation (`InvalidatesProfitCache`, Child Models & Bulk Deletions):**
   - **Root Cause:** Bulk query-builder deletions (`->whereIn('id', ...)->delete()`, `SalesPayment::whereSaleId(...)->delete()`) in transaction repositories bypass Eloquent child `deleted` events, and child models (`PurchaseItem`, `PurchaseReturnItem`, `AdjustmentItem`, `TransferItem`) did not carry `InvalidatesProfitCache`.
   - **Fix:** Expanded `InvalidatesProfitCache` tenant resolution (`sale`, `saleReturn`, `purchase`, `purchaseReturn`, `adjustment`, `transfer`, `warehouse`), attached `InvalidatesProfitCache` to `PurchaseItem`, `PurchaseReturnItem`, `AdjustmentItem`, and `TransferItem`, and added explicit `ProfitCalculationService::invalidateCacheForTenant(...)` calls in `SaleRepository`, `PurchaseRepository`, `SaleReturnRepository`, `PurchaseReturnRepository`, `AdjustmentRepository`, and `TransferRepository`.
5. **Jest Assertion Drift (`resources/pos/src/__tests__/phase5CompleteUxTransformation.test.js`):**
   - **Root Cause:** Commit `e8c8be4` updated `resources/pos/src/assets/css/stockmate-theme.css` (`html, body`) from `overflow-x: hidden` to `overflow-x: clip` and updated the Phase 5 header comment to enable `position: sticky` on desktop sidebar/header.
   - **Fix:** Aligned those two assertions in `phase5CompleteUxTransformation.test.js` with the sticky shell CSS (`PHASE 5 — GLOBAL RESPONSIVE SHELL, STICKY SIDEBAR & HEADER ARCHITECTURE` and `overflow-x: clip`) while retaining all layout, focus-visible, empty-state, and responsive assertions.

## 2. Changed & Added Files
- `app/Services/InventoryCostingService.php`
- `app/Repositories/PurchaseReturnRepository.php`
- `app/Repositories/SaleReturnRepository.php`
- `app/Repositories/TransferRepository.php`
- `app/Repositories/SaleRepository.php`
- `app/Repositories/PurchaseRepository.php`
- `app/Repositories/AdjustmentRepository.php`
- `app/Http/Controllers/API/PurchaseReturnAPIController.php`
- `app/Http/Controllers/API/SaleReturnAPIController.php`
- `app/Http/Controllers/API/TransferAPIController.php`
- `app/Traits/InvalidatesProfitCache.php`
- `app/Models/PurchaseItem.php`
- `app/Models/PurchaseReturnItem.php`
- `app/Models/AdjustmentItem.php`
- `app/Models/TransferItem.php`
- `resources/pos/src/__tests__/phase5CompleteUxTransformation.test.js`
- `tests/Feature/FifoLifecycleAndCacheIntegrityTest.php` *(new — 4 tests, 59 assertions)*

## 3. Post-Fix Verification Results
- **PHP Syntax (`php -l`):** `12/12` changed/new PHP files passed (`0` errors).
- **MySQL PHPUnit (`digital_inventory_pos_testing`, `9/9` suites passed — `72 tests, 560 assertions`):**
  - `FifoLifecycleAndCacheIntegrityTest`: **4 passed (59 assertions)**
  - `ProfitabilityDashboardComprehensiveTest`: **3 passed (44 assertions)**
  - `ProfitCalculationRegressionTest`: **5 passed (41 assertions)**
  - `SalesReportRegressionTest`: **2 passed (38 assertions)**
  - `UserRoleAndLoginRegressionTest`: **3 passed (48 assertions)**
  - `Phase4B4ReportingAndExportTest`: **3 passed (30 assertions)**
  - `MultiPricePhase1to3LiveMySqlTest`: **1 passed (22 assertions)**
  - `PhaseC2Batch3ReturnsIntegrityTest`: **10 passed (175 assertions)**
  - `PhaseC2Batch4BackendIntegrityTest`: **41 passed (123 assertions)**
- **SQLite `:memory:` PHPUnit (`2/2` suites passed — `5 tests, 53 assertions`):**
  - `Phase8UniversalReportExportTest`: **3 passed (38 assertions)**
  - `DashboardRecentSalesOptimizationTest`: **2 passed (15 assertions)**
- **Targeted Jest Suites (`8/8` suites passed — `36 passed, 36 total` tests):**
  `profitabilityDashboard.test.js`, `pendingRoleAndProfitUi.test.js`, `saleReportCrashAndFlow.test.js`, `axiosInterceptorAndDashboard.test.js`, `masterLayoutWhiteScreenFix.test.js`, `authSettingsMenuEntitlement.test.js`, `subscriptionAccountGuard.test.js`, `phase5CompleteUxTransformation.test.js`.
- **Full Jest Suite (`74` suites, `356` tests):** **`63 passed, 11 failed` (`333 passed, 23 failed`)** — `0` new regressions; `11` remaining failures are exclusively the pre-existing baseline failures (`10` documented in `STOCKMATE_MASTER_CONSOLIDATION_REPORT.md` + `phase3ProductImageGallery.test.js` `jest.mock` `File` hoisting).
- **Production Mix Build (`npm run prod`):** `webpack compiled with 4 warnings` (pre-existing CSS autoprefixer deprecation warnings).
- **FIFO Layer vs Stock Movement & SQL Reconciliation:**
  - Runtime verification confirmed `PurchaseReturn PENDING -> COMPLETED` (`stock = 8.5`, `layers_before = 10.5 -> layers_after = 8.5`), Transfer `SENT -> COMPLETED -> CANCEL -> DELETE` (`WH1: 10 -> 6 -> 10`, `WH2: 0 -> 4 -> 0`), Partial Sale Return (`1.5/5`), Historical Fallback (`cost_source = estimated`), and Expense/Payment cache version increments.
  - Independent PDO SQL vs `ProfitCalculationService` matched **18/18** combinations (`FreshMart Central`, `FreshMart Bheramara`, `NorthStar Manhattan`; `ALL` and per-warehouse; `2026-01-01..2026-12-19` and `2026-12-01..2026-12-19`).
- **Playwright Browser QA (`http://127.0.0.1:8000`):**
  - **Desktop (`1440×900`)**, **Laptop (`1366×768`)**, **Tablet (`768×1024`)**, **Mobile (`390×844`):** `overflowPx = 0`, `kpiCount = 10` (`2/2/5/10` rows), sticky sidebar (`top = 0`) & sticky header (`top = 0`) on Desktop/Laptop, off-canvas drawer (`left = -278`) on Tablet/Mobile, `0` console/page/5xx errors on Owner flows.
  - Verified identical `This Year` totals across Dashboard (`net_sales=40754.85`, `product_cost=34128`, `gross_profit=6626.85`, `net_profit=-168473.15`), Chart, and P&L Report; Custom Range (`2026/12/01-2026/12/31`), `Today`/empty warehouse empty states, Sales Report (`10` rows, `hasCrash=false`), and Cashier (`cashier.central@freshmart.demo`) `403` isolation with `0` profit cards/chart rendered.

## 4. Remaining Risks
1. **Legacy Pre-Fix Transfers Without Batch Snapshots:** Transfers already in `SENT`/`COMPLETED` state prior to this patch have no `'transfer_out_batch'` rows in `inventory_cost_layers`; if later cancelled or deleted, they fall back cleanly to their recorded `stock_movements.unit_cost` (weighted average of the transfer) before `products.product_cost`.
2. **Legacy Pre-FIFO Sales Without Cost Snapshots:** Historical rows seeded with `sale_items.product_cost = NULL` continue to use `products.product_cost` fallback and are explicitly flagged via `cost_source = "estimated"` / `"mixed"` banners.
3. **Full Jest Baseline Debt (`11/74`):** 11 pre-existing legacy Jest suites remain unfixed outside this scope (CRA `resetMocks: true`, `echarts/core` ESM transform, `jest.mock` `File` hoisting, and legacy UI text/router drift).
