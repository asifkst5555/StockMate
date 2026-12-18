# STOCKMATE — PHASE C1 LOCAL LIVE QA FINAL REPORT

**Project:** StockMate — Laravel 10 + React 17 Multi-Tenant SaaS POS (`/Users/macminim4/Projects/digital-inventory-with-pos`)  
**Reference Reports:** [STOCKMATE_PHASE_C1_FINAL_REPORT.md](file:///Users/macminim4/Projects/digital-inventory-with-pos/STOCKMATE_PHASE_C1_FINAL_REPORT.md), [STOCKMATE_CHROME_DEVTOOLS_DIAGNOSTIC.md](file:///Users/macminim4/Projects/digital-inventory-with-pos/STOCKMATE_CHROME_DEVTOOLS_DIAGNOSTIC.md)  
**QA Date:** `2026-11-24`  
**Environment:** Local Docker (`http://127.0.0.1:8000`, `APP_ENV=local`, `DB_DATABASE=digital_inventory_pos`, `CACHE_DRIVER=file` / `FileStore` with `LockProvider=YES`)  
**Browser Runtime:** Isolated cached `chrome-headless-shell` (`HeadlessChrome/155.0.8059.84`) on `127.0.0.1:9223` with temporary profile `/tmp/stockmate-qa-chrome-profile` (direct CDP WebSocket; zero package installs, zero MCP config changes)  
**Mode:** Browser-Only Verification (Zero source code, test, `.env`, migration, payment, or persistent configuration modifications)

---

## 1. Executive Summary

| Metric | Count | Scenarios |
|---|---|---|
| **PASS (Full Live Browser Verification)** | **4** | **T1 (C1.7)**, **T2 (C1.8)**, **T3 (C1.6)**, **T4 (C1.4)** |
| **PARTIAL (Live Verified Sub-Cases + Data-Blocked Sub-Cases)** | **3** | **T6 (C1.3)**, **T7 (C1.1)**, **T8 (C1.5)** |
| **BLOCKED (Missing Dedicated Local Test Account / Credentials)** | **1** | **T5 (C1.2)** |
| **FAIL (Defects Found)** | **0** | None |

**Browser Console & Runtime Health:**
- **Uncaught JS exceptions during QA:** `0`
- **SPA console errors on `/app/login`, `/app/user/dashboard`, `/app/user/sales`, `/app/user/pos`, `/app/admin/dashboard`:** `0`
- **Non-blocking observations:** `1` Moment.js locale deprecation warning on `/app/login`; `1` pre-existing `404` on landing page `/` (`assets/css/ajax-loader.gif`).

---

## 2. Detailed QA Results (T1–T8)

### T1 — C1.7 POS Checkout Idempotency & Double-Click Prevention
- **Status:** **PASS**
- **Account Used:** Store Admin (`admin@stockmate.com`, Tenant `f58e82d5-2dd0-460a-be33-2a6b8cda9ad1`) via `/app/login` Developer Quick Access.
- **Browser Actions & Observed UI:**
  1. Opened `/app/user/pos` (`POS | StockMate`, `30` product cards loaded).
  2. Clicked `Coca-Cola Original Taste` (`id=1369`, `NSM-MN-001`, `$8.99`, initial stock `54`).
  3. Clicked `Pay Now` -> Cash Payment modal opened (`Submit`, `Submit & Print`, `Cancel` buttons enabled).
  4. Clicked `Submit` -> button immediately transitioned to `disabled=true` (`disabledImmediately: true`), preventing double-click submission.
  5. After HTTP `201`, modal closed (`modalStillOpen: false`) and cart cleared (`No Data Available`).
- **API Request / Response Evidence:**
  - **Initial Checkout:** `POST /api/sales` with header `Idempotency-Key: pos_13ea5624-d4dc-48a3-8fdf-7af004d52626` -> **HTTP `201`**.
  - **Idempotency Replay with Modified Payload:** Re-sent `POST /api/sales` with the exact same key `pos_13ea5624-d4dc-48a3-8fdf-7af004d52626` and altered `note` -> **HTTP `409 Conflict`**:
    ```json
    {"success":false,"message":"Idempotency key has already been used with a different checkout payload."}
    ```
- **Database Verification & Cleanup:**
  - Before cleanup: exactly `1` new sale created (`id=546`, `reference_code=NS_111546`, `grand_total=8.99`), today's sales count `2 -> 3`, `manage_stocks` (`product_id=1369`, `warehouse_id=1`) decremented once (`54 -> 53`). The `409` replay created `0` additional sales and `0` extra stock deductions.
  - **Safe Cleanup Executed:** Deleted ONLY QA test sale `id=546` (`NS_111546`) along with its `sale_items` and `sales_payments`, and restored `manage_stocks.quantity` back to `54`. Verified post-cleanup today's sales count returned to `2` and stock returned to `54`.

---

### T2 — C1.8 Cart State Preservation on Checkout Failure & Retry Key Reuse
- **Status:** **PASS**
- **Account Used:** Store Admin (`admin@stockmate.com`) on `/app/user/pos`.
- **Browser Actions & Observed UI:**
  1. Added `Coca-Cola Original Taste` (`id=1369`) to POS cart; set `tax=5`, `shipping=3`; opened `Pay Now` modal and entered `note="QA-C1.8-PRESERVE"`.
  2. Enabled browser-side CDP `Fetch.enable` interception on `POST */api/sales*` to simulate HTTP `500 Internal Server Error` (`{"success":false,"message":"Simulated QA checkout failure"}`) without touching server code or DB.
  3. Clicked `Submit` (Attempt #1 -> `500`).
  4. Verified post-failure UI state:
     - `cartPreserved: true` (cart item retained, not cleared)
     - `taxVal: "5"`, `shippingVal: "3"`
     - `modalOpen: true`, `noteVal: "QA-C1.8-PRESERVE"`
     - `submitButtonRecovered: true` (button re-enabled after failure)
  5. Clicked `Submit` again (Attempt #2 -> `500`) to verify retry `Idempotency-Key` behavior.
- **API Request / Response Evidence:**
  - Attempt #1 header: `Idempotency-Key: pos_8ffd0e4e-decd-451b-82fb-31e7590aacaa`
  - Attempt #2 header: `Idempotency-Key: pos_8ffd0e4e-decd-451b-82fb-31e7590aacaa`
  - `retryReusedSameKey: true`
- **Database Verification:**
  - `0` sales, `0` payments, and `0` stock changes created.

---

### T3 — C1.6 Negative Order Discount Rejection
- **Status:** **PASS**
- **Account Used:** Store Admin (`admin@stockmate.com`), authenticated browser session with Sanctum Bearer token + `X-XSRF-TOKEN`.
- **API Request / Response Evidence:**
  - `POST /api/sales` with `discount: -10` -> **HTTP `422 Unprocessable Entity`**:
    ```json
    {"success":false,"message":"The discount field must be at least 0."}
    ```
- **Database Verification:**
  - `0` sales, `0` payments, and `0` stock changes created.

---

### T4 — C1.4 Authenticated Private Export Download & Unauthenticated Denial
- **Status:** **PASS**
- **Account Used:** Store Admin (`admin@stockmate.com`) on `/app/user/sales`.
- **API Request / Response Evidence:**
  1. **Export Generation:** `GET /api/total-sale-report-excel` (Bearer token) -> **HTTP `200`**, returned private file URL:
     `http://127.0.0.1:8000/api/private-files/f58e82d5-2dd0-460a-be33-2a6b8cda9ad1/exports/excel/total-sales-report-excel-ebe2617fa97e7949.xlsx` (`hasTokenInUrl: false`).
  2. **Authenticated Download (Bearer token, `credentials: "omit"`):** **HTTP `200`**, `Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet`, `Content-Disposition: attachment; filename=total-sales-report-excel-ebe2617fa97e7949.xlsx`, `7,720` bytes received cleanly.
  3. **Unauthenticated Download (no Bearer token, `credentials: "omit"`):** **HTTP `401 Unauthorized`**:
     ```json
     {"success":false,"message":"Unauthenticated."}
     ```
  4. **Additional Observation:** Same-origin browser `fetch` without `Authorization` header but *with* an active logged-in session cookie authenticates via Sanctum stateful session (`200`), while logged-out / cookie-free requests are strictly denied (`401`).

---

### T5 — C1.2 `manage_reports` RBAC Write-Route Restriction
- **Status:** **BLOCKED**
- **Blocker Details:**
  - In `digital_inventory_pos`, `inventory@freshmart.demo` (`freshmart_inventory_officer`) holds `manage_reports` without `manage_sale`, `manage_quotations`, `manage_sale_return`, or `manage_purchase_return`, and no existing role holds *only* `manage_reports`.
  - Login credentials for `inventory@freshmart.demo` are not available on `/app/login` Quick Access, and per strict QA rules no passwords, users, or roles were created or modified, and no authentication checks were bypassed.
- **Reference Coverage:** Automated backend regression coverage remains verified in `tests/Feature/PhaseC1Batch1SecurityTest.php` (prior Phase C1).

---

### T6 — C1.3 `PlanFeature` Enforcement
- **Status:** **PARTIAL** (**PASS** for enabled Store Admin & Super Admin exemption; **BLOCKED** for disabled flags & expired subscription)
- **Live Verified Sub-Cases (PASS):**
  1. **Store Admin (`admin@stockmate.com`, active `Default Plan`):**
     - `GET /api/pos-settings` -> **HTTP `200`**
     - `GET /api/roles` -> **HTTP `200`**
     - `GET /api/products?page[size]=1` -> **HTTP `200`**
     - `GET /api/today-sales-overall-report` -> **HTTP `200`**
  2. **Super Admin (`superadmin@stockmate.com` via `/app/login` Quick Access):**
     - Redirected cleanly to `/app/admin/dashboard`.
     - `GET /api/sadmin/dashboard` -> **HTTP `200`**
     - `GET /api/sadmin/plans` -> **HTTP `200`**
- **Blocked Sub-Cases (BLOCKED):**
  - Both existing local subscriptions (`sub_id=1` for `admin@stockmate.com` and `sub_id=447` for `owner@freshmart.demo`) are active `Default Plan` with all 7 `plan_features = 1`.
  - Per strict QA rules, persistent subscription/plan records were not modified to simulate disabled feature flags or expired subscriptions.

---

### T7 — C1.1 Tenant Isolation in Today Sales Overall Report
- **Status:** **PARTIAL** (**PASS** for Tenant A live API vs DB parity; **BLOCKED** for Tenant B browser login)
- **Live Verified Sub-Case (PASS):**
  - Live browser `GET /api/today-sales-overall-report` as Tenant A (`admin@stockmate.com`, `f58e82d5-2dd0-460a-be33-2a6b8cda9ad1`) returned **HTTP `200`**:
    - `today_sales_total_amount`: `35.26`
    - `today_sales_payment_amount`: `35.26`
    - `all_grand_total_amount`: `35.26`
    - `today_total_products_sold`: `Coca-Cola Original Taste` (`2`, `17.98`), `Pepsi Cola` (`1`, `8.49`), `Sprite Lemon-Lime Soda` (`1`, `8.79`)
  - **Database Parity Check:** Direct MySQL query for `2026-11-24` confirmed Tenant A has `2` sales / `2` payments totaling `35.26`, matching the API response exactly with zero foreign-tenant records.
- **Blocked Sub-Case (BLOCKED):**
  - Live browser login as Tenant B (`owner@freshmart.demo`) was not executed because its password is not available via Quick Access and user credentials were not modified.

---

### T8 — C1.5 Server-Side Product Price Validation & Cross-Tenant Product Isolation
- **Status:** **PARTIAL** (**PASS** for cross-tenant product rejection; **BLOCKED** for unauthorized cashier price override)
- **Live Verified Sub-Case (PASS):**
  - Live browser `POST /api/sales` from Tenant A (`admin@stockmate.com`) referencing Tenant B's product (`id=312`, `Miniket Rice 1kg`, owned by `afa562da-b1d3-40e7-9889-8b44d7ed0379`) returned **HTTP `422 Unprocessable Entity`**:
    ```json
    {"success":false,"message":"The selected sale_items.0.product_id is invalid."}
    ```
  - **Database Verification:** `0` sales, `0` payments, and `0` stock changes created.
- **Blocked Sub-Case (BLOCKED):**
  - All 3 existing local `freshmart_cashier` accounts (`role_id=165`) currently have `manage_products` assigned in `role_has_permissions`, and no existing local role has `manage_sale` without `manage_products`. Per strict QA rules, roles/permissions were not modified.

---

## 3. Remaining Limitations & Unblock Prerequisites

1. **Missing Dedicated Local QA Accounts / Fixtures** (required to turn T5, T6-disabled/expired, T7-Tenant B, and T8-unauthorized-cashier from `BLOCKED`/`PARTIAL` to full live browser `PASS`):
   - A `manage_reports`-only local test account with known QA credentials (T5).
   - A local test tenant with disabled `PlanFeature` flags and/or expired subscription (T6).
   - Known local QA credentials for Tenant B (`owner@freshmart.demo`) (T7).
   - A local cashier role/account with `manage_sale` + `manage_pos_screen` and **without** `manage_products` (T8).
2. **Exact-Payload `200` Replay Header (`X-Idempotency-Replayed: true`):** Live browser T1 verified `201` creation, immediate button lock, single DB write/stock decrement, `409 Conflict` payload-mismatch protection, and retry `Idempotency-Key` reuse (T2). Exact-payload `200` replay remains verified in automated PHPUnit (`tests/Feature/PhaseC1Batch4CheckoutTest.php`).
3. **Production & Hardware Boundaries:** Production cache `LockProvider` compatibility (Hostinger) and physical barcode printers/scanners remain outside local QA scope.

---

## 4. Safety & Integrity Confirmation

- **Local environment only:** Zero production access or changes.
- **Zero workspace modifications:** No source code, tests, `.env`, configuration, migrations, payment modules, or compiled assets were modified.
- **Zero Git operations:** No commits, pushes, branch changes, or deployments.
- **Clean database state:** Only QA test sale `id=546` (`NS_111546`) created during T1 was deleted, and `manage_stocks` for `product_id=1369` (`warehouse_id=1`) was restored from `53` back to `54`. Pre-existing business records remain untouched.
- **Phase C2 has NOT been started.**
