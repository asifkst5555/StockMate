# STOCKMATE — PHASE C1 REMAINING LIVE QA REPORT (T5–T8 + T1 EXACT REPLAY)

**Project:** `/Users/macminim4/Projects/digital-inventory-with-pos`  
**Prior QA Reports:** [STOCKMATE_PHASE_C1_LOCAL_LIVE_QA_FINAL_REPORT.md](file:///Users/macminim4/Projects/digital-inventory-with-pos/STOCKMATE_PHASE_C1_LOCAL_LIVE_QA_FINAL_REPORT.md), [STOCKMATE_PHASE_C1_QA_CLEANUP_AND_REMAINING_GAPS_REVIEW.md](file:///Users/macminim4/Projects/digital-inventory-with-pos/STOCKMATE_PHASE_C1_QA_CLEANUP_AND_REMAINING_GAPS_REVIEW.md)  
**QA Date:** `2026-11-24`  
**Isolation Architecture:** Disposable MySQL clone (`stockmate_qa_disposable`, `79` tables) + ephemeral Docker container (`stockmate_qa_app_8001` serving `http://127.0.0.1:8001` via direct `php -S` with container-scoped `DB_DATABASE=stockmate_qa_disposable`, `APP_URL=http://127.0.0.1:8001`, `CACHE_PREFIX=stockmate_qa_8001`) + isolated Headless Chrome CDP (`127.0.0.1:9223`, `/tmp/stockmate-qa-chrome-profile`)  
**Overall Phase C1 Live Browser QA Verdict (Combined T1–T8):** **8/8 PASS** (`0` FAIL, `0` BLOCKED, `0` uncaught JS exceptions)

---

## 1. Executive Summary

| Test | Requirement | Verdict | Key Live Browser Evidence (on `127.0.0.1:8001` / `stockmate_qa_disposable`) |
|---|---|---|---|
| **T5** | **C1.2 — `manage_reports`-Only RBAC** | **PASS** | `qa.reports@stockmate.local` (`manage_reports` only): `6/6` read routes returned `200`; `5/5` write routes (`POST` sales, quotations, purchases, sales-return, purchases-return) returned `403`. |
| **T6** | **C1.3 — `PlanFeature` Disabled & Expired Enforcement** | **PASS** | **Disabled plan (`qa.disabledplan@stockmate.local`, all 7 flags `= 0`):** `403` (`"Your current subscription plan does not include access to this feature."`) on `POST /api/products`, `POST /api/main-products`, `POST /api/roles`, `GET /api/pos-settings`, `GET /api/adjustments`, `GET /api/today-sales-overall-report`; `/api/config` omitted all restricted permissions. **Expired subscription (`qa.expiredplan@stockmate.local`):** `403` (`"You must have an active subscription to access this resource."`) on all 4 tested endpoints + `/api/config` omitted restricted permissions. |
| **T7** | **C1.1 — Tenant Isolation (`today-sales-overall-report`)** | **PASS** | `qa.tenantb@stockmate.local` (Tenant B / FreshMart Central) returned `200` with `today_sales_total_amount = 0`, `today_sales_payment_amount = 0`, `today_total_products_sold = []` — strictly excluding Tenant A's `35.26` today payments. |
| **T8** | **C1.5 — Unauthorized Cashier Price Override & Legitimate Checkout** | **PASS** | `qa.cashier.noprice@stockmate.local` (`manage_sale` + `manage_pos_screen`, **no** `manage_products`): tampered price (`1.00` vs catalog `8.99` on `product_id=1369`) rejected with `422` (`"Unauthorized product price override."`) and `0` DB writes; legitimate catalog price (`8.99`) succeeded with `201` (`id=553`, `NS_111553`). |
| **T1 (Optional)** | **C1.7 — Exact-Payload Idempotency Replay** | **PASS** | Re-sending the exact same payload + `Idempotency-Key` (`qa-t1-exact-replay-1795537677915`) from the live browser returned **HTTP `200`**, **`X-Idempotency-Replayed: true`**, identical `sale.id = 553` (`NS_111553`), and decremented stock in `stockmate_qa_disposable` only once (`54 -> 53`). |

---

## 2. Dedicated Disposable QA Test Accounts (No Passwords Recorded)

All accounts below were created **exclusively** inside `stockmate_qa_disposable` and permanently destroyed when `stockmate_qa_disposable` was dropped:

| Account Email | Tenant | Role | Permissions / Subscription | Target Test |
|---|---|---|---|---|
| `qa.reports@stockmate.local` | Tenant A (`f58e82d5-...`) | `qa_reports_only` | **Only** `manage_reports` (`1` permission); inherits Tenant A's active plan | **T5** |
| `qa.disabledplan@stockmate.local` | `qa-tenant-disabled-075ae3d2` | `admin` | Active `QA Restricted Plan` (`plan_id=398`, all 7 `plan_features = 0`) | **T6a** |
| `qa.expiredplan@stockmate.local` | `qa-tenant-expired-c4bfb2a0` | `admin` | Expired/inactive subscription (`status=INACTIVE`, `end_date = now - 5d`) | **T6b** |
| `qa.tenantb@stockmate.local` | Tenant B (`afa562da-...`) | `admin` | FreshMart Central store; active `Default Plan` | **T7** |
| `qa.cashier.noprice@stockmate.local` | Tenant A (`f58e82d5-...`) | `qa_cashier_no_price` | `manage_sale`, `manage_pos_screen`, `manage_customers`, `manage_warehouses`, `manage_dashboard` (**no** `manage_products`) | **T8 & T1 Replay** |

---

## 3. Detailed Test Evidence

### T5 — C1.2 `manage_reports`-Only RBAC
- **Browser Login:** Signed in via `http://127.0.0.1:8001/app/login` as `qa.reports@stockmate.local` -> redirected to `/app/user/report/report-warehouse`.
- **Read Endpoints (All `200`):**
  - `GET /api/sales` -> `200`
  - `GET /api/today-sales-overall-report` -> `200`
  - `GET /api/quotations` -> `200`
  - `GET /api/purchases` -> `200`
  - `GET /api/sales-return` -> `200`
  - `GET /api/purchases-return` -> `200`
- **Write Endpoints (All `403`):**
  - `POST /api/sales` -> `403` (`"User dose not have the right permission."`)
  - `POST /api/quotations` -> `403` (`"User dose not have the right permission."`)
  - `POST /api/purchases` -> `403` (`"User dose not have the right permission."`)
  - `POST /api/sales-return` -> `403` (`"User dose not have the right permission."`)
  - `POST /api/purchases-return` -> `403` (`"User dose not have the right permission."`)

### T6 — C1.3 `PlanFeature` Enforcement (Disabled Plan & Expired Subscription)
- **T6a — Disabled `PlanFeature` (`qa.disabledplan@stockmate.local`, `plan_id=398`, all 7 flags `= 0`):**
  - `GET /api/pos-settings` -> **`403`** (`"Your current subscription plan does not include access to this feature."`)
  - `GET /api/today-sales-overall-report` -> **`403`** (`"Your current subscription plan does not include access to this feature."`)
  - `GET /api/adjustments` -> **`403`** (`"Your current subscription plan does not include access to this feature."`)
  - `POST /api/products` -> **`403`** (`"Your current subscription plan does not include access to this feature."`)
  - `POST /api/main-products` -> **`403`** (`"Your current subscription plan does not include access to this feature."`)
  - `POST /api/roles` -> **`403`** (`"Your current subscription plan does not include access to this feature."`)
  - `GET /api/config` -> `200`; verified `manage_pos_screen`, `manage_reports`, `manage_products`, `manage_roles`, and `manage_adjustments` are **all omitted** (`presentInConfig: false`).
  - *(Note: Read-only dropdown `GET` listings `/api/products`, `/api/main-products`, `/api/roles`, `/api/brands`, `/api/warehouses` returned `200` as intentionally designed in Batch 2 `B2-01` for reference dropdown compatibility, while all write/management mutations and feature endpoints returned `403`.)*
- **T6b — Expired Subscription (`qa.expiredplan@stockmate.local`):**
  - `GET /api/pos-settings` -> **`403`** (`"You must have an active subscription to access this resource."`)
  - `GET /api/products` -> **`403`** (`"You must have an active subscription to access this resource."`)
  - `GET /api/roles` -> **`403`** (`"You must have an active subscription to access this resource."`)
  - `GET /api/today-sales-overall-report` -> **`403`** (`"You must have an active subscription to access this resource."`)
  - `GET /api/config` -> `200`; verified `manage_pos_screen`, `manage_reports`, `manage_products`, and `manage_roles` are **all omitted** (`presentInConfig: false`).

### T7 — C1.1 Tenant Isolation (`today-sales-overall-report`)
- **Browser Login:** Signed in via `http://127.0.0.1:8001/app/login` as `qa.tenantb@stockmate.local` (Tenant B / FreshMart Central).
- **API Response (`GET /api/today-sales-overall-report`):**
  - HTTP `200`
  - `today_sales_total_amount: 0`
  - `today_sales_payment_amount: 0`
  - `all_grand_total_amount: 0`
  - `today_total_products_sold: []`
- **Combined Cross-Tenant Proof (with Phase 1 Tenant A check):** Tenant A saw exactly `35.26` (`2` sales) and Tenant B saw `0.00` (`0` sales), confirming complete tenant isolation.

### T8 & T1 Optional Exact Replay — C1.5 Price Override + C1.7 Exact-Payload Replay
- **Browser Login:** Signed in via `http://127.0.0.1:8001/app/login` as `qa.cashier.noprice@stockmate.local` (Tenant A, NO `manage_products`).
- **T8 Tampered Price (`product_id=1369`, `product_price=1.00` vs catalog `8.99`):**
  - `POST /api/sales` -> **HTTP `422`**: `"Unauthorized product price override."` (`0` sales created).
- **T8 Legitimate Catalog Price (`product_id=1369`, `product_price=8.99`):**
  - `POST /api/sales` with `Idempotency-Key: qa-t1-exact-replay-1795537677915` -> **HTTP `201`**, `id=553`, `reference_code=NS_111553`, `X-Idempotency-Replayed: null`.
- **T1 Optional Exact-Payload Replay (identical payload + identical `Idempotency-Key`):**
  - `POST /api/sales` -> **HTTP `200`**, **`X-Idempotency-Replayed: true`**, `id=553`, `reference_code=NS_111553` (`sameSaleId: true`).
- **Disposable DB Verification (`stockmate_qa_disposable`):**
  - `SELECT id, reference_code, grand_total, note FROM sales WHERE note LIKE 'QA-%'` -> exactly `1` row (`id=553`, `NS_111553`, `8.99`).
  - `SELECT quantity FROM manage_stocks WHERE product_id = 1369 AND warehouse_id = 1` -> `53` (decremented once from `54` to `53`, confirming zero duplicate deduction on replay).

---

## 4. Teardown & Original Database Integrity Verification

| Verification Check | Pre-QA Baseline (`digital_inventory_pos`) | Post-Teardown (`digital_inventory_pos`) | Status |
|---|---|---|---|
| **Temporary server `stockmate_qa_app_8001`** | Not running | Stopped & removed (`--rm`) | **CLEAN** |
| **Host port `127.0.0.1:8001`** | `FREE` | `FREE` | **CLEAN** |
| **Disposable DB `stockmate_qa_disposable`** | Did not exist | Dropped (`SHOW DATABASES LIKE 'stockmate_qa_disposable'` = empty) | **CLEAN** |
| **`digital_inventory_pos.users`** | `10` | `10` | **UNCHANGED** |
| **`digital_inventory_pos.roles`** | `5` | `5` | **UNCHANGED** |
| **`digital_inventory_pos.plans`** | `1` | `1` | **UNCHANGED** |
| **`digital_inventory_pos.subscriptions`** | `2` | `2` | **UNCHANGED** |
| **`digital_inventory_pos.sales`** | `192` | `192` | **UNCHANGED** |
| **`digital_inventory_pos.sales_payments`** | `192` | `192` | **UNCHANGED** |
| **`digital_inventory_pos.stock_movements`** | `1855` (`id=3234` present) | `1855` (`id=3234` untouched as instructed) | **UNCHANGED** |
| **`manage_stocks` (`product_id=1369`, `warehouse_id=1`)** | `54` | `54` | **UNCHANGED** |

---

## 5. Safety & Restriction Confirmation

- **Local environment only:** Zero production access or changes.
- **Zero persistent modifications:** `.env`, source code, tests, migrations, payment modules, `digital_inventory_pos`, residual `stock_movements.id=3234`, export files, and token records were NOT modified or deleted.
- **Zero Git operations:** No commits, pushes, branch changes, or deployments.
- **Phase C2 has NOT been started.**

Stopping here and waiting for your review.
