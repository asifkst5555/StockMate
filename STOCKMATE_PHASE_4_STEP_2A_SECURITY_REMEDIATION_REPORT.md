# STOCKMATE PHASE 4 — STEP 2A: ROUTE AUTHORIZATION SECURITY REMEDIATION REPORT

- **Project Path:** `/Users/macminim4/Projects/StockMate_Final`
- **Git Branch:** `fix/profit-calculation-and-user-role`
- **Base HEAD:** `429c46942e28f8ad5ec50cbb36c5b99411d0592f`
- **Scope:** Duplicate `GET /api/customers` and `GET /api/suppliers` route authorization bypasses identified in Phase 4 Step 1 (`STOCKMATE_PHASE_4_STEP_1_BASELINE_AUDIT_REPORT.md`). Strictly local; zero commits, pushes, merges, deployments, or database mutations performed.

---

## 1. Root Cause & Verified Evidence

### Proven Route Override Bypass (Step A Verification)
Before remediation, `routes/api.php` registered protected resource routes for `customers` and `suppliers`, and then immediately declared unguarded standalone `Route::get(...)` definitions outside the `permission:*` and `plan_feature:*` middleware groups:

1. **`GET /api/customers` (`routes/api.php:301-304` prior to fix):**
   - `Route::resource('customers', CustomerAPIController::class)` was registered inside `['permission:manage_customers', 'plan_feature:pos_management']`.
   - Line `304` immediately re-declared `Route::get('customers', [CustomerAPIController::class, 'index'])` outside the group.
   - `php artisan route:list --path=api/customers -v` confirmed Laravel's route collection overwrote `customers.index` with the unguarded trailing route, leaving `GET|HEAD api/customers` with **only** `api`, `Authenticate:sanctum`, `EnsureEmailIsVerified`, `EnsureUserIsActive`, and `CheckSubscription` — completely bypassing `PermissionMiddleware` and `CheckPlanFeature:pos_management`.
   - `CustomerAPIController::index()` (`app/Http/Controllers/API/CustomerAPIController.php:38-45`) contains no internal permission check.

2. **`GET /api/suppliers` (`routes/api.php:331-354` prior to fix):**
   - `Route::resource('suppliers', SupplierAPIController::class)->only(['index', 'show'])` was registered inside `['permission:view_suppliers|manage_suppliers|manage_purchase|manage_purchase_return|manage_reports', 'plan_feature:inventory_management']`.
   - Line `354` immediately re-declared `Route::get('suppliers', [SupplierAPIController::class, 'index'])` outside the group.
   - `php artisan route:list --path=api/suppliers -v` confirmed Laravel overwrote `suppliers.index` with the unguarded route, stripping both `PermissionMiddleware` and `CheckPlanFeature:inventory_management`.
   - `SupplierAPIController::index()` (`app/Http/Controllers/API/SupplierAPIController.php:44-51`) contains no internal permission check.

### Traced Frontend & Backend Consumers
Every frontend caller of `GET /api/customers` (`fetchCustomers` / `fetchAllCustomer()`) and `GET /api/suppliers` (`fetchSuppliers` / `fetchAllSuppliers()`) was verified before editing:

- **`GET /api/customers` (`customers?page[size]=0` & paginated list):**
  - Customer CRUD (`Customers.js`): `manage_customers` / `view_customers`
  - POS (`PosMainPage.js`, `CustomerDropdown.js`, `PosSelect.js`): `manage_pos_screen`
  - Sales (`CreateSale.js`, `EditSale.js`): `view_sale` / `create_sale` / `edit_sale` / `manage_sale` / `manage_pos_screen`
  - Sale Returns (`CreateSaleSaleReturn.js`): `view_sale_return` / `create_sale_return` / `edit_sale_return` / `manage_sale_return`
  - Quotations (`CreateQuotation.js`, `EditQuotation.js`): `manage_quotations`
  - Settings / Prefixes default customer selector (`Settings.js`, `Prefixes.js`): `manage_setting`
  - Reports (`manage_reports`)
- **`GET /api/suppliers` (`suppliers?page[size]=0` & paginated list):**
  - Supplier CRUD (`Suppliers.js`): `view_suppliers` / `manage_suppliers`
  - Purchases (`CreatePurchase.js`, `EditPurchase.js`): `view_purchase` / `create_purchase` / `edit_purchase` / `manage_purchase`
  - Purchase Returns (`PurchaseReturn.js`, `CreatePurchaseReturn.js`, `EditPurchaseReturn.js`, `EditPurchaseReturnForm.js`): `view_purchase_return` / `create_purchase_return` / `edit_purchase_return` / `manage_purchase_return`
  - Products (`ProductForm.js`): `create_products` / `edit_products` / `manage_products`
  - Transfers (`CreateTransfer.js`): `create_transfers` / `edit_transfers` / `manage_transfers`
  - Reports (`PurchaseReport.js`, `PurchaseReturnTab.js`): `manage_reports`

---

## 2. Exact Files Changed

1. **`routes/api.php` (Modified — surgical Step 2A route fix alongside preserved Phase 3.3 uncommitted changes):**
   - Replaced `Route::resource('customers', CustomerAPIController::class)` with `->except(['index'])` under `['permission:manage_customers', 'plan_feature:pos_management']`, removed the trailing unguarded `Route::get('customers', ...)`, and explicitly registered `Route::get('customers', [CustomerAPIController::class, 'index'])->name('customers.index')` under `['permission:view_customers|manage_customers|manage_pos_screen|view_sale|create_sale|edit_sale|manage_sale|manage_quotations|view_sale_return|create_sale_return|edit_sale_return|manage_sale_return|manage_reports|manage_setting', 'plan_feature:pos_management']`.
   - Split `suppliers.index` from `suppliers.show`, removed the trailing unguarded `Route::get('suppliers', ...)`, kept `suppliers.show` under `['permission:view_suppliers|manage_suppliers|manage_purchase|manage_purchase_return|manage_reports', 'plan_feature:inventory_management']`, and explicitly registered `Route::get('suppliers', [SupplierAPIController::class, 'index'])->name('suppliers.index')` under `['permission:view_suppliers|manage_suppliers|view_purchase|create_purchase|edit_purchase|manage_purchase|view_purchase_return|create_purchase_return|edit_purchase_return|manage_purchase_return|create_products|edit_products|manage_products|create_transfers|edit_transfers|manage_transfers|manage_reports', 'plan_feature:inventory_management']`.
2. **`tests/Feature/PhaseH2RouteAuthorizationTest.php` (Modified):**
   - Extended `test_pos_management_disabled_blocks_pos_sales_customers_quotations_and_sales_return()`, `test_inventory_management_disabled_blocks_suppliers_purchases_and_purchases_return()`, and `test_sub_user_without_permission_is_still_blocked_when_plan_feature_is_enabled()` to assert HTTP `403` on `GET /api/customers` and `GET /api/suppliers`.
3. **`tests/Feature/Phase4Step2aCustomerSupplierRouteAuthTest.php` (Created — new non-destructive MySQL regression test using `DatabaseTransactions`):**
   - Covers `401` unauthenticated rejection, `403` zero-permission rejection, `403` cross-module rejection (POS cashier blocked from `/api/suppliers`; transfer clerk blocked from `/api/customers`), `403` disabled plan feature rejection (`pos_management = 0` / `inventory_management = 0` even when permissions are assigned), and `200` authorized payload preservation (`?page[size]=0` for `customers` and `suppliers`).

---

## 3. Before / After Effective Route Middleware

| Method + URI | Before Remediation (Effective Middleware) | After Remediation (Effective Middleware) |
|---|---|---|
| `GET\|HEAD api/customers` (`customers.index`) | `api`, `auth:sanctum`, `EnsureEmailIsVerified`, `EnsureUserIsActive`, `check_subscription` **(Missing `permission:*` & `plan_feature:pos_management`)** | `api`, `auth:sanctum`, `EnsureEmailIsVerified`, `EnsureUserIsActive`, `check_subscription`, `PermissionMiddleware:view_customers\|manage_customers\|manage_pos_screen\|view_sale\|create_sale\|edit_sale\|manage_sale\|manage_quotations\|view_sale_return\|create_sale_return\|edit_sale_return\|manage_sale_return\|manage_reports\|manage_setting`, `CheckPlanFeature:pos_management` |
| `POST/GET(show\|create\|edit)/PUT/PATCH/DELETE api/customers*` | `...`, `PermissionMiddleware:manage_customers`, `CheckPlanFeature:pos_management` | **Unchanged** |
| `GET\|HEAD api/suppliers` (`suppliers.index`) | `api`, `auth:sanctum`, `EnsureEmailIsVerified`, `EnsureUserIsActive`, `check_subscription` **(Missing `permission:*` & `plan_feature:inventory_management`)** | `api`, `auth:sanctum`, `EnsureEmailIsVerified`, `EnsureUserIsActive`, `check_subscription`, `PermissionMiddleware:view_suppliers\|manage_suppliers\|view_purchase\|create_purchase\|edit_purchase\|manage_purchase\|view_purchase_return\|create_purchase_return\|edit_purchase_return\|manage_purchase_return\|create_products\|edit_products\|manage_products\|create_transfers\|edit_transfers\|manage_transfers\|manage_reports`, `CheckPlanFeature:inventory_management` |
| `GET\|HEAD api/suppliers/{supplier}` (`suppliers.show`) and all other supplier routes | `...`, existing role-scoped `PermissionMiddleware`, `CheckPlanFeature:inventory_management` | **Unchanged** |

Total API route count remains unchanged at **`566` API routes** (`route:list --path=api/`), confirming the duplicate method+URI overrides were replaced cleanly without affecting unrelated routes.

---

## 4. Verification & Test Results

All checks ran after the final edits:

### Route & Syntax Checks
- `php -l routes/api.php` — **PASS** (`No syntax errors detected`)
- `php -l tests/Feature/PhaseH2RouteAuthorizationTest.php` — **PASS** (`No syntax errors detected`)
- `php -l tests/Feature/Phase4Step2aCustomerSupplierRouteAuthTest.php` — **PASS** (`No syntax errors detected`)
- `DB_HOST=127.0.0.1 php artisan route:list --path=api/customers -v` (`7` routes) — **PASS**
- `DB_HOST=127.0.0.1 php artisan route:list --path=api/suppliers -v` (`10` routes) — **PASS**
- `DB_HOST=127.0.0.1 php artisan route:list --path=api/` (`Showing [566] routes`) — **PASS**

### PHPUnit Regression Results

| Suite | Engine | Tests Passed / Failed | Result |
|---|---|---:|---|
| `Phase4Step2aCustomerSupplierRouteAuthTest` | MySQL (`digital_inventory_pos_testing`) | `5 / 0` | **PASS** |
| `PhaseH2RouteAuthorizationTest` | SQLite (`:memory:`) | `5 / 0` | **PASS** |
| `UserRoleAndLoginRegressionTest` | MySQL (`digital_inventory_pos_testing`) | `3 / 0` | **PASS** |
| `P0SecurityRemediationTest` | MySQL (`digital_inventory_pos_testing`) | `5 / 0` | **PASS** |
| `FinalSecurityHardeningTest` | MySQL (`digital_inventory_pos_testing`) | `5 / 0` | **PASS** |
| `UserManagementSecurityTest` | MySQL (`digital_inventory_pos_testing`) | `8 / 0` | **PASS** |
| `Phase33SupplierLedgerTest` | MySQL (`digital_inventory_pos_testing`) | `4 / 0` | **PASS** |
| `Phase31PurchasingRemediationTest` | MySQL (`digital_inventory_pos_testing`) | `4 / 0` | **PASS** |
| `PhaseC1Batch2SecurityTest` | MySQL (`digital_inventory_pos_testing`) | `4 / 0` | **PASS** |
| `SalesReportRegressionTest` | MySQL (`digital_inventory_pos_testing`) | `2 / 0` | **PASS** |
| `PhaseC1Batch4CheckoutTest` | MySQL (`digital_inventory_pos_testing`) | `7 / 0` | **PASS** |

**Total Executed Post-Fix:** `11` suites (`10` MySQL + `1` SQLite), **`52/52` tests passed, `0` failed**.

---

## 5. Remaining Risks (Out of Step 2A Scope)

1. **Other Trailing Unguarded Index Overrides in `routes/api.php`:** The same legacy pattern exists on `GET /api/brands` (`routes/api.php:136`), `GET /api/product-categories` (`line 191`), `GET /api/units` (`line 232`), `GET /api/variations` (`line 281`), and `GET /api/expense-categories` (`line 442`) — kept untouched per Step 2A scope boundary; recommended for follow-up evaluation if those dropdown catalogs should also restrict cross-module roles or plan features.
2. **Inventory-Only Store Admin Visiting Settings (`Settings.js`):** `Settings.js:81` eagerly calls `fetchAllCustomer()` (`GET /api/customers?page[size]=0`) for the "Default Customer" dropdown. Under a plan with `pos_management = 0` and `inventory_management = 1`, `GET /api/customers` now returns `403` as required by `plan_feature:pos_management`, which will trigger `customerAction.js`'s `.catch()` error toast on the Settings screen.
3. **Remaining Phase 4 Step 1 Items:** `ProductAPIController::store` `Undefined array key "main_product_id"` (Step 2B candidate), `ReportAPIController` N+1/memory queries, and `ProfitCalculationService` cache race remain untouched pending authorization.

---

## 6. Git Branch, HEAD & Working-Tree Status

- **Branch:** `fix/profit-calculation-and-user-role`
- **HEAD:** `429c46942e28f8ad5ec50cbb36c5b99411d0592f`
- **Staged Files:** `0`
- **Step 2A Working-Tree Changes:**
  - `M routes/api.php`
  - `M tests/Feature/PhaseH2RouteAuthorizationTest.php`
  - `?? tests/Feature/Phase4Step2aCustomerSupplierRouteAuthTest.php`
  - `?? STOCKMATE_PHASE_4_STEP_2A_SECURITY_REMEDIATION_REPORT.md`
- All pre-existing uncommitted work from Phases 1–3.3 and `STOCKMATE_PHASE_4_STEP_1_BASELINE_AUDIT_REPORT.md` remain intact and preserved.

---
*Step 2A complete. Stopping here for operator review before starting Step 2B.*
