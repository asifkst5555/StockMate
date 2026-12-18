# STOCKMATE — PHASE C P0 FINDINGS INDEPENDENT VALIDATION REPORT

**Project:** StockMate — Laravel 10 + React 17 Multi-Tenant SaaS POS (`/Users/macminim4/Projects/digital-inventory-with-pos`)  
**Validation Date:** `2026-11-24`  
**Mode:** **STRICTLY READ-ONLY INDEPENDENT VALIDATION** (Zero code, test, database, migration, or `.env` modifications)  
**Overall Result:** **8 / 8 P0 Findings CONFIRMED** (`0` Fixed, `0` Partial, `0` False Positive, `0` Not Verified)

---

## 1. Validation Summary Table

| # | Finding | Classification | Addressed by Prior A1/A2/P0/B? | Affected Routes / Components | Affected Roles |
|---|---|---:|---|---|---|
| 1 | Cross-tenant `SalesPayment` aggregation in `ReportAPIController::getTodaySalesOverallReport` | **CONFIRMED** | **No** (A2 scoped `SalesPaymentAPIController` CRUD only) | `GET /api/today-sales-overall-report` (`routes/api.php:374`) | Any tenant user with `manage_reports`, `manage_pos_screen`, or `manage_sale` |
| 2 | `manage_reports` write permissions in `routes/api.php` | **CONFIRMED** | **No** (only `users` & `expenses` were split read/write) | `sales`, `sales-payments`, `quotations`, `sales-return`, `purchases`, `purchases-return` (`routes/api.php:224-269, 316-341`) | Read-only staff / auditors assigned only `manage_reports` |
| 3 | Backend `PlanFeature` enforcement | **CONFIRMED** | **No** (explicitly deferred as `BILL-04` in `STOCKMATE_P0_SECURITY_REMEDIATION_REPORT.md:97`) | All tenant feature routes (`pos`, `reports`, `adjustments`, `roles`, `mail-templates`, `sms-*`) | Store Admins & sub-users on lower-tier plans |
| 4 | Private export download auth & Sanctum Bearer token handling | **CONFIRMED** | **No** (flagged as follow-up risk in `STOCKMATE_P0_SECURITY_REMEDIATION_REPORT.md:95`) | `GET /api/private-files/{path}` (`routes/api.php:407`) + 24 `window.open()` calls across 20 Redux actions | All authenticated SPA users downloading PDF/Excel exports |
| 5 | Server-side `product_price` validation in `SaleRepository` | **CONFIRMED** | **No** | `POST /api/sales`, `PUT/PATCH /api/sales/{sale}` (`SaleRepository.php:241, 285-293`) | Any user with `manage_sale`, `manage_pos_screen`, or `manage_reports` |
| 6 | Negative order discount validation | **CONFIRMED** | **No** | `POST /api/sales` (`SaleRepository.php:297-301`) | Any user with `manage_sale`, `manage_pos_screen`, or `manage_reports` |
| 7 | POS double-submit & idempotency protection | **CONFIRMED** | **No** | `POST /api/sales` (`SaleAPIController.php:103-128`), `CashPaymentModel.js:560-565`, `posCashPaymentAction.js:57-64` | POS Cashiers & Store Admins |
| 8 | Premature cart clearing before successful checkout / hold | **CONFIRMED** | **No** | `PosMainPage.js:608-642`, `PaymentButton.js:191-200` | POS Cashiers & Store Admins |

---

## 2. Detailed Independent Validation Findings

### Finding 1 — Cross-Tenant `SalesPayment` Aggregation in `ReportAPIController::getTodaySalesOverallReport`
- **Classification:** **`CONFIRMED`** (Severity: **P0 — Critical Multi-Tenant Data Leak**)
- **Verified Source Evidence:**
  - [app/Models/SalesPayment.php](file:///Users/macminim4/Projects/digital-inventory-with-pos/app/Models/SalesPayment.php#L41-L44): `class SalesPayment extends BaseModel` uses `HasFactory, HasJsonResourcefulData` only — **no `BelongsToTenant`, no `Multitenantable`, no `tenant_id` column**.
  - [app/Http/Controllers/API/ReportAPIController.php](file:///Users/macminim4/Projects/digital-inventory-with-pos/app/Http/Controllers/API/ReportAPIController.php#L273-L292): All five payment sums (`today_sales_cash_payment`, `today_sales_cheque_payment`, `today_sales_bank_transfer_payment`, `today_sales_other_payment`, `today_sales_payment_amount`) execute `SalesPayment::where('payment_date', $today)->...->sum('amount')` with **no `->whereHas('sale')`** (unlike `DashboardAPIController.php:36,53` and `ReportAPIController.php:495`, which do apply `->whereHas('sale')`).
  - Line `346` then adds this cross-tenant `today_sales_cash_payment` directly into `$data['total_cash_amount']`.
- **Affected Route & Roles:** `GET /api/today-sales-overall-report` (`routes/api.php:374`) — accessible to any tenant user with `manage_reports`, `manage_pos_screen`, or `manage_sale`.
- **Prior Remediation & Test Evidence:** Not addressed by A1/A2/P0/B. `grep` confirms **0 tests** call `today-sales-overall-report`.
- **Risk:** Every tenant sees aggregated payment totals across **all tenants** in the SaaS database for the current day.
- **Recommended Fix:** Scope all 5 `SalesPayment` queries in `getTodaySalesOverallReport()` with `->whereHas('sale')` (which enforces `Sale`'s `BelongsToTenant` scope) and add a multi-tenant regression test in PHPUnit.

---

### Finding 2 — `manage_reports` Write Permissions in `routes/api.php`
- **Classification:** **`CONFIRMED`** (Severity: **P0 — RBAC Write Privilege Escalation**)
- **Intended Authorization Model:** Verified in [STOCKMATE_ROLE_PERMISSION_FINAL_MATRIX.md](file:///Users/macminim4/Projects/digital-inventory-with-pos/STOCKMATE_ROLE_PERMISSION_FINAL_MATRIX.md#L17), [routes/api.php](file:///Users/macminim4/Projects/digital-inventory-with-pos/routes/api.php#L193-L210) (`users` comment: `manage_reports is read-only`), [routes/api.php](file:///Users/macminim4/Projects/digital-inventory-with-pos/routes/api.php#L278-L284) (`expenses` split into write vs read), and [tests/Feature/UserManagementSecurityTest.php](file:///Users/macminim4/Projects/digital-inventory-with-pos/tests/Feature/UserManagementSecurityTest.php#L188-L191) (`test_staff_with_manage_reports_or_view_users_only_cannot_mutate_users`). `manage_reports` is explicitly intended to be **read-only**.
- **Verified Source Evidence (`routes/api.php`):** Five transactional resource groups wrap full `Route::resource(...)` (including `POST` `store`, `PUT/PATCH` `update`, `DELETE` `destroy`) inside `permission:...|manage_reports`:
  1. [routes/api.php](file:///Users/macminim4/Projects/digital-inventory-with-pos/routes/api.php#L224-L233): `sales` CRUD + `POST sales/{sale}/capture-payment`, `POST sales/{salesPayment}/payment`, `DELETE sales/{id}/payment`.
  2. [routes/api.php](file:///Users/macminim4/Projects/digital-inventory-with-pos/routes/api.php#L240-L244): `quotations` CRUD.
  3. [routes/api.php](file:///Users/macminim4/Projects/digital-inventory-with-pos/routes/api.php#L257-L269): `sales-return` CRUD + `GET sales-return/paid/{id}` (mutates status).
  4. [routes/api.php](file:///Users/macminim4/Projects/digital-inventory-with-pos/routes/api.php#L316-L323): `purchases` CRUD.
  5. [routes/api.php](file:///Users/macminim4/Projects/digital-inventory-with-pos/routes/api.php#L330-L341): `purchases-return` CRUD.
- **Affected Roles:** Any custom role granted `manage_reports` without `manage_sale`/`manage_purchase`/etc.
- **Prior Remediation & Test Evidence:** Not addressed by A1/A2/P0/B. Only `users` has a `manage_reports` mutation-denial test.
- **Risk:** Read-only auditors/analysts can create, alter, and delete sales, payments, quotations, purchases, and returns.
- **Recommended Fix:** Split each of the 5 groups into write-only (`->except(['index', 'show'])` without `manage_reports`) and read-only (`index`, `show`, `*-info`, `*-pdf-download`, `sales/{sale}/payments` with `manage_reports`), matching `expenses` (`routes/api.php:278-284`).

---

### Finding 3 — Backend `PlanFeature` Enforcement
- **Classification:** **`CONFIRMED`** (Severity: **P0 — SaaS Paywall / Entitlement Bypass**)
- **Verified Source Evidence:**
  - `grep -rn "planFeature\|PlanFeature" app/ routes/` confirms **zero middleware or controller checks** enforce `PlanFeature` flags on API requests.
  - [app/Http/Middleware/CheckSubscription.php](file:///Users/macminim4/Projects/digital-inventory-with-pos/app/Http/Middleware/CheckSubscription.php#L30-L74) verifies only that an active, unexpired subscription exists (`hasActiveSubscription()`).
  - [app/Http/Controllers/API/UserAPIController.php](file:///Users/macminim4/Projects/digital-inventory-with-pos/app/Http/Controllers/API/UserAPIController.php#L267-L291) (and `PermissionRepository.php:50-76`) only strip permission names from the JSON config returned to React — and even that fails for sub-users (`Subscription::where('user_id', $user->id)` returns `null` when the Store Admin owns the subscription) and has a dead `array_diff($userPermissions, [])` no-op on `inventory_management` (`:282-284`).
- **Affected Routes & Roles:** All tenant endpoints gated by `pos_management`, `reports`, `emails_support`, `sms_support`, `adjustments`, `roles_permission`, `inventory_management` — Store Admins and sub-users on lower-tier plans.
- **Prior Remediation & Test Evidence:** Explicitly listed as deferred (`BILL-04`) in [STOCKMATE_P0_SECURITY_REMEDIATION_REPORT.md](file:///Users/macminim4/Projects/digital-inventory-with-pos/STOCKMATE_P0_SECURITY_REMEDIATION_REPORT.md#L97). `0` automated tests enforce `PlanFeature` on API routes.
- **Risk:** Any tenant on a basic plan can bypass plan restrictions by calling API endpoints directly; sub-users bypass even frontend hiding.
- **Recommended Fix:** Add a `CheckPlanFeature` route middleware (resolving the tenant owner's active subscription via `Store::where('tenant_id', $user->tenant_id)->first()->user_id`, bypassing Super Admin), attach it to feature route groups in `routes/api.php`, and fix sub-user owner-subscription lookup in `UserAPIController::config()` & `PermissionRepository::getPermission()`.

---

### Finding 4 — Private Export Download Authentication & Sanctum Bearer Token Handling
- **Classification:** **`CONFIRMED`** (Severity: **P0 — Broken Core Export UX Across 20 Actions**)
- **Verified Source Evidence:**
  - [routes/api.php](file:///Users/macminim4/Projects/digital-inventory-with-pos/routes/api.php#L407) serves `GET /api/private-files/{path}` via [SecureFileController.php](file:///Users/macminim4/Projects/digital-inventory-with-pos/app/Http/Controllers/API/SecureFileController.php#L29-L60) inside `auth:sanctum`.
  - [resources/pos/src/config/axiosInterceptor.js](file:///Users/macminim4/Projects/digital-inventory-with-pos/resources/pos/src/config/axiosInterceptor.js#L11-L14) authenticates SPA requests exclusively via `Authorization: Bearer <authToken>` header (read from `Cookies.get('authToken')`, not a Laravel session cookie).
  - `grep -rn "window\.open" resources/pos/src/store/action/` confirms **24 `window.open(...)` calls across 20 Redux action files** (including [salePdfAction.js](file:///Users/macminim4/Projects/digital-inventory-with-pos/resources/pos/src/store/action/salePdfAction.js#L12), `downloadSaleReturnPdfAction.js:12`, `purchasePdfAction.js:12`, `purchaseReturnPdfAction.js:12`, `quotationPdfAction.js:12`, `customerReportAction.js:102,124,137,150,166`, `suppliersReportAction.js:61`, `bestCustomerReport.js:63`, and all 12 Excel export actions) open `/api/private-files/...` directly in a browser tab with no `Authorization` header.
- **Affected Roles:** All authenticated SPA users clicking any PDF or Excel export button.
- **Prior Remediation & Test Evidence:** P0-B hardened the backend (`P0SecurityRemediationTest` tests with `actingAs(..., 'sanctum')`), and [STOCKMATE_P0_SECURITY_REMEDIATION_REPORT.md](file:///Users/macminim4/Projects/digital-inventory-with-pos/STOCKMATE_P0_SECURITY_REMEDIATION_REPORT.md#L95) explicitly warned that frontend `window.open()` handlers must be migrated to authenticated Axios Blob downloads.
- **Risk:** Every PDF invoice/report and Excel export in the SPA fails with `401 Unauthenticated` in the browser.
- **Recommended Fix:** Create a shared `downloadProtectedFile(url, fallbackFilename)` helper using `apiConfig.get(url, { responseType: 'blob' })` + `URL.createObjectURL(blob)` (opening/downloading cleanly and revoking object URLs) and replace all 24 `window.open()` export calls.

---

### Finding 5 — Server-Side `product_price` Validation in `SaleRepository`
- **Classification:** **`CONFIRMED`** (Severity: **P0 — Financial / Price Tampering**)
- **Verified Source Evidence:**
  - [app/Repositories/SaleRepository.php](file:///Users/macminim4/Projects/digital-inventory-with-pos/app/Repositories/SaleRepository.php#L241): `$saleItem['net_unit_price'] = $saleItem['product_price'];` uses the client-submitted `product_price` directly.
  - [app/Repositories/SaleRepository.php](file:///Users/macminim4/Projects/digital-inventory-with-pos/app/Repositories/SaleRepository.php#L285-L293): `$product = Product::whereId($saleItem['product_id'])->first();` is loaded *solely* to check `quantity_limit` (`:287`), and `$product->product_price` is never compared or applied.
- **Affected Routes & Roles:** `POST /api/sales`, `PUT/PATCH /api/sales/{sale}` — any user with `manage_sale`, `manage_pos_screen` (or `manage_reports` until Finding 2 is fixed).
- **Prior Remediation & Test Evidence:** Not addressed by A1/A2/P0/B. `0` tests assert server-side rejection/override of tampered `product_price`.
- **Risk:** Any cashier or API caller can submit `product_price: 0.01` for any SKU and complete a valid paid sale.
- **Recommended Fix:** Default `$saleItem['product_price']` to authoritative `$product->product_price` server-side unless the authenticated user explicitly holds a price-override permission (and enforce `product_price >= 0`).

---

### Finding 6 — Negative Order Discount Validation
- **Classification:** **`CONFIRMED`** (Severity: **P0 — Pricing / Accounting Manipulation**)
- **Verified Source Evidence:**
  - [app/Repositories/SaleRepository.php](file:///Users/macminim4/Projects/digital-inventory-with-pos/app/Repositories/SaleRepository.php#L297-L301):
    ```php
    if ($input['discount'] <= $subTotalAmount) {
        $input['grand_total'] = $subTotalAmount - $input['discount'];
    }
    ```
    Checks only `<= $subTotalAmount` with **no `>= 0` bound** (whereas `tax_rate` on `:302` checks `>= 0` and `shipping` on `:308` checks `>= 0`).
- **Affected Routes & Roles:** `POST /api/sales` — any user able to create sales.
- **Prior Remediation & Test Evidence:** Not addressed by A1/A2/P0/B. `0` tests verify negative order discount rejection.
- **Risk:** Submitting `discount: -100` passes validation and inflates `grand_total` by `+100`, corrupting invoices, tax base, and discount reports.
- **Recommended Fix:** Enforce `$input['discount'] >= 0 && $input['discount'] <= $subTotalAmount` in `SaleRepository::storeSaleItems()` (and `discount => 'nullable|numeric|min:0'` in `CreateSaleRequest`).

---

### Finding 7 — POS Double-Submit and Idempotency Protection
- **Classification:** **`CONFIRMED`** (Severity: **P0 — Duplicate Sales & Double Stock Deduction**)
- **Verified Source Evidence:**
  - [resources/pos/src/frontend/components/cart-product/paymentModel/CashPaymentModel.js](file:///Users/macminim4/Projects/digital-inventory-with-pos/resources/pos/src/frontend/components/cart-product/paymentModel/CashPaymentModel.js#L560-L565): Neither the Submit nor Submit & Print `<button>` has `disabled` or `isSubmitting` state.
  - [resources/pos/src/store/action/pos/posCashPaymentAction.js](file:///Users/macminim4/Projects/digital-inventory-with-pos/resources/pos/src/store/action/pos/posCashPaymentAction.js#L57-L64): `.catch()` never dispatches `setLoading(false)`, leaving the global loader stuck after any checkout error.
  - [app/Http/Controllers/API/SaleAPIController.php](file:///Users/macminim4/Projects/digital-inventory-with-pos/app/Http/Controllers/API/SaleAPIController.php#L103-L128): Zero `Idempotency-Key` header/payload handling or duplicate-submission protection.
- **Affected Routes & Roles:** `POST /api/sales` — POS Cashiers & Store Admins.
- **Prior Remediation & Test Evidence:** Not addressed by A1/A2/P0/B. `0` tests cover POS checkout idempotency.
- **Risk:** Rapid double-clicks or network retries create duplicate sales, duplicate `SalesPayment` rows, and double-deduct warehouse inventory.
- **Recommended Fix:** Add a frontend submission lock (`isSubmitting`) on `CashPaymentModel`, dispatch `setLoading(false)` in `.catch()`, and enforce a tenant-scoped `Idempotency-Key` guard (e.g., cache/DB lock keyed by `tenant_id + user_id + Idempotency-Key`) on `POST /api/sales`.

---

### Finding 8 — Premature Cart Clearing Before Successful Checkout / Hold
- **Classification:** **`CONFIRMED`** (Severity: **P0 — POS Data Loss on Checkout / Hold Failure**)
- **Verified Source Evidence:**
  - [resources/pos/src/frontend/components/PosMainPage.js](file:///Users/macminim4/Projects/digital-inventory-with-pos/resources/pos/src/frontend/components/PosMainPage.js#L608-L642): Calls async `posCashPaymentAction(...)` without `await` and **immediately** executes `setCashPayment(false)` (`:619`), resets `cartItemValue` (`discount`, `tax`, `shipping` on `:620-626`), resets `cashPaymentValue` (`notes`, `payment_status`, `payment_details` on `:627-639`), and clears `cartProductIds` (`:641`). Only `setUpdateProducts([])` is deferred to `.then()` in [posCashPaymentAction.js](file:///Users/macminim4/Projects/digital-inventory-with-pos/resources/pos/src/store/action/pos/posCashPaymentAction.js#L41).
  - [resources/pos/src/frontend/components/cart-product/PaymentButton.js](file:///Users/macminim4/Projects/digital-inventory-with-pos/resources/pos/src/frontend/components/cart-product/PaymentButton.js#L191-L200): Calls `dispatch(addHoldList(datalist))` and **synchronously** executes `setUpdateProducts([])` (`:193`) and resets `cartItemValue` (`:194-200`) before the hold API responds.
- **Affected Roles:** POS Cashiers & Store Admins.
- **Prior Remediation & Test Evidence:** Not addressed by A1/A2/P0/B. `0` frontend tests cover checkout/hold failure state preservation.
- **Risk:** Any 422/500/network failure during POS checkout wipes the cashier's discounts, taxes, shipping, notes, and split-payment entries (and closes the modal); any hold failure permanently wipes the entire cart.
- **Recommended Fix:** Move `setCashPayment(false)`, `setCartItemValue(...)`, `setCashPaymentValue(...)`, `setCartProductIds("")`, and Hold's `setUpdateProducts([])` strictly inside the HTTP 2xx success callback/promise `.then()` of `posCashPaymentAction` and `addHoldList`.

---

## 3. Safety Confirmation

- Strictly read-only validation: **zero** source code, test, migration, `.env`, or database modifications made.
- Local environment only; zero production access; zero commits/pushes/deployments.
- Phase A1/A2, P0, A3–A3.8, and Phase B work untouched; Phase C implementation not started.

**Status:** All 8 P0 findings are independently **CONFIRMED**. Stopping here and waiting for your approval to begin Phase C1 implementation.
