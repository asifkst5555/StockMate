# STOCKMATE — PHASE C1 QA CLEANUP & REMAINING GAPS REVIEW

**Project:** `/Users/macminim4/Projects/digital-inventory-with-pos`  
**Reference Report:** [STOCKMATE_PHASE_C1_LOCAL_LIVE_QA_FINAL_REPORT.md](file:///Users/macminim4/Projects/digital-inventory-with-pos/STOCKMATE_PHASE_C1_LOCAL_LIVE_QA_FINAL_REPORT.md)  
**Review Date:** `2026-11-24`  
**Mode:** **STRICTLY READ-ONLY** (Zero deletions, zero DB/user/role/subscription/product/sale/payment changes, zero source/config/test changes)

---

## 1. Cleanup Verification — QA Sale ID `546` (`NS_111546`)

| Check | Read-Only Query / Target | Observed Result | Status |
|---|---|---|---|
| **Sale row (`id=546`)** | `SELECT COUNT(*) FROM sales WHERE id = 546` | `0` | **CLEAN** |
| **Sale reference (`NS_111546`)** | `SELECT COUNT(*) FROM sales WHERE reference_code = 'NS_111546'` | `0` | **CLEAN** |
| **Sale items (`sale_id=546`)** | `SELECT COUNT(*) FROM sale_items WHERE sale_id = 546` | `0` | **CLEAN** |
| **Sale payments (`sale_id=546`)** | `SELECT COUNT(*) FROM sales_payments WHERE sale_id = 546` | `0` | **CLEAN** |
| **Orphaned `sale_items`** | `sale_items LEFT JOIN sales WHERE sales.id IS NULL` | `0` | **CLEAN** |
| **Orphaned `sales_payments`** | `sales_payments LEFT JOIN sales WHERE sales.id IS NULL` | `0` | **CLEAN** |
| **Stock (`product_id=1369`, `warehouse_id=1`)** | `SELECT quantity FROM manage_stocks WHERE product_id = 1369 AND warehouse_id = 1` | **`54`** (`id=1423`, restored to exact pre-QA value) | **CLEAN** |
| **Stock movements (`reference_id=546`, `reference_type='App\\Models\\Sale'`)** | `SELECT * FROM stock_movements WHERE reference_id = 546 AND reference_type = 'App\\Models\\Sale'` | **`1` residual row (`id=3234`)** | **RESIDUAL RECORD FOUND** |

---

## 2. Exact Remaining Records & Related Tables Audit

Across all **79 tables** in `digital_inventory_pos`, the following exact state was observed read-only:

### A. Residual QA Record Requiring Optional Cleanup (Not Deleted — Read-Only Review)
1. **`stock_movements` (`id = 3234`) — Residual movement from QA sale `546`:**
   ```json
   {
     "id": 3234,
     "tenant_id": "f58e82d5-2dd0-460a-be33-2a6b8cda9ad1",
     "warehouse_id": 1,
     "product_id": 1369,
     "type": "sale",
     "quantity_change": -1,
     "quantity_before": 54,
     "quantity_after": 53,
     "unit_cost": 8.99,
     "reference_type": "App\\Models\\Sale",
     "reference_id": 546,
     "note": null,
     "user_id": 2,
     "created_at": "2026-11-24 16:07:04",
     "updated_at": "2026-11-24 16:07:04"
   }
   ```
   - **Important Safety Distinction:** `stock_movements.id = 681` also has `reference_id = 546`, but it is an **unrelated pre-existing `opening_stock` record** (`reference_type = 'opening'`, `product_id = 546`, FreshMart tenant `98169c81-...`, `2026-11-23 07:45:38`). Any future cleanup MUST filter strictly by `id = 3234` (and `reference_type = 'App\\Models\\Sale'`).

### B. Harmless Non-Transactional QA Artifacts (Observed Read-Only)
1. **Two T4 private Excel export files** in `storage/app/private/f58e82d5-2dd0-460a-be33-2a6b8cda9ad1/exports/excel/`:
   - `total-sales-report-excel-69fbf8877090cfb2.xlsx` (`7,720` bytes, `2026-11-24 16:05:44`)
   - `total-sales-report-excel-ebe2617fa97e7949.xlsx` (`7,720` bytes, `2026-11-24 16:07:02`)
2. **Four Sanctum `personal_access_tokens` rows** created by QA browser logins (`id = 366, 367, 369` for `user_id = 2`; `id = 368` for `user_id = 1`, timestamps `16:05:38`–`16:08:44`).
3. **File-cache idempotency entry** for `pos_13ea5624-d4dc-48a3-8fdf-7af004d52626` (expires automatically via TTL; `cache:clear` was not run).

### C. Confirmed Clean Related Tables
| Table / Area | Total Rows | Rows Created on `2026-11-24` | QA Sale `546` References |
|---|---:|---:|---:|
| `transactions` (accounting/payment ledger) | `0` | `0` | `0` |
| `activity_log` / `audits` | *(not in schema)* | `n/a` | `0` |
| `holds` / `hold_items` | `0` / `0` | `0` / `0` | `0` |
| `pos_register` | `1` *(pre-existing `2026-11-22`)* | `0` | `0` |
| `media` | `27` | `0` | `0` |
| `sales_return` / `sale_return_items` | `13` / `13` | `0` / `0` | `0` |
| `purchases_return` / `purchases_return_items` | `3` / `3` | `0` / `0` | `0` |

---

## 3. Confirmation: Zero Duplicate QA Sales or Payments

Exact rows in `sales` and `sales_payments` created on `2026-11-24`:
- **`sales` (`2` pre-existing rows only; `0` rows matching `note LIKE '%QA-%'`):**
  - `id=544`, `reference_code='NS_111544'`, `grand_total=8.99`, `created_at='2026-11-24 15:40:22'`
  - `id=545`, `reference_code='NS_111545'`, `grand_total=26.27`, `created_at='2026-11-24 15:45:04'`
- **`sales_payments` (`2` pre-existing rows only):**
  - `id=536`, `sale_id=544`, `amount=8.99`, `payment_type=898`, `created_at='2026-11-24 15:40:22'`
  - `id=537`, `sale_id=545`, `amount=26.27`, `payment_type=899`, `created_at='2026-11-24 15:45:04'`

**Verdict:** Confirmed **zero** duplicate QA sales or payments remain from T1, T2, T3, or T8.

---

## 4. Reconciliation of T1–T8 Results

| Test | Requirement | Live Browser Status | What Is Proven Live | Remaining Live Browser Gap |
|---|---|---|---|---|
| **T1** | C1.7 POS Checkout Idempotency & Double-Click Prevention | **FULLY PASSED** | UI `Submit` button locks immediately, `Idempotency-Key` sent, `201` creates 1 sale & decrements stock once, `409 Conflict` blocks payload-mismatched replay | Exact-payload `200` + `X-Idempotency-Replayed: true` verified in PHPUnit (optional to re-verify live on disposable clone) |
| **T2** | C1.8 Cart State Preservation & Retry Key Reuse | **FULLY PASSED** | Cart items, `tax`, `shipping`, modal, `note` preserved on HTTP `500`, `Submit` recovers, retry sends identical `Idempotency-Key`, `0` DB writes | None |
| **T3** | C1.6 Negative Order Discount Rejection | **FULLY PASSED** | `POST /api/sales` with `discount: -10` rejected with HTTP `422` (`"The discount field must be at least 0."`), `0` DB writes | None |
| **T4** | C1.4 Authenticated Private Export & Unauthenticated Denial | **FULLY PASSED** | `/api/total-sale-report-excel` -> `/api/private-files/...` (`hasTokenInUrl: false`), Bearer fetch `200` (`7,720` bytes `.xlsx`), unauthenticated cookie-free fetch `401` | None |
| **T5** | C1.2 `manage_reports` RBAC Write-Route Restriction | **BLOCKED** | Not executed live in browser | Missing known credentials for a dedicated `manage_reports`-only local test account |
| **T6** | C1.3 `PlanFeature` Enforcement | **PARTIAL** | Store Admin enabled endpoints (`200`) & Super Admin exemption (`200`) | Missing disabled-feature plan (`plan_features=0`) and expired/missing subscription test tenant |
| **T7** | C1.1 Tenant Isolation (`today-sales-overall-report`) | **PARTIAL** | Tenant A live report (`35.26`) matches DB (`35.26`) with zero foreign-tenant data | Missing Tenant B (`owner@freshmart.demo`) live browser login credentials to verify Tenant B sees `0.00` (excluding Tenant A's `35.26`) |
| **T8** | C1.5 Server-Side Product Price & Cross-Tenant Isolation | **PARTIAL** | Tenant A checkout with Tenant B product (`id=312`) rejected with HTTP `422`, `0` DB writes | Missing cashier role/account with `manage_sale` + `manage_pos_screen` and **without** `manage_products` to test unauthorized price override live |

---

## 5. Safest Approach to Complete T5–T8 Live Browser QA (Zero Risk to Persistent DB)

To close the remaining live browser gaps in **T5, T6, T7, and T8** without ever mutating `digital_inventory_pos`, `.env`, or production:

1. **Create a Disposable MySQL Clone (`stockmate_qa_disposable`):**
   - Clone `digital_inventory_pos` schema + data into `stockmate_qa_disposable` inside `digital_inventory_pos_mysql` (same pattern used for `stockmate_test_isolated`).
2. **Start a Temporary Isolated Local PHP Server on a Dedicated Port (`127.0.0.1:8001`):**
   - Launch `php artisan serve --host=127.0.0.1 --port=8001` inside `digital_inventory_pos_app` with process-scoped environment overrides `DB_DATABASE=stockmate_qa_disposable` and `APP_URL=http://127.0.0.1:8001` (zero `.env` edits, zero impact on `127.0.0.1:8000`).
3. **Seed 4 Dedicated QA-Only Accounts Inside `stockmate_qa_disposable` Only:**
   - `qa.reports@stockmate.local` — role with **only** `manage_reports` (closes **T5**: verify `GET /api/sales` = `200`, `POST/PUT/DELETE` on sales, quotations, purchases, returns = `403`).
   - `qa.cashier.noprice@stockmate.local` — role with `manage_sale` + `manage_pos_screen` and **no** `manage_products` (closes **T8**: verify manipulated `product_price` is rejected or coerced server-side, while standard price succeeds).
   - `qa.disabledplan@stockmate.local` — Store Admin on a cloned plan with `pos_management=0`, `reports=0`, `inventory_management=0`, plus an expired subscription variant (closes **T6**: verify `403` on disabled & expired features).
   - `qa.tenantb@stockmate.local` — known QA password on Tenant B (`owner@freshmart.demo` clone) (closes **T7**: verify Tenant B's `today-sales-overall-report` excludes Tenant A's `35.26`).
4. **Run Headless Chrome CDP QA Against `http://127.0.0.1:8001` Using Existing Port `9223`:**
   - Capture live browser UI, API status codes, and DB verification for T5–T8 (plus optional exact-payload `200` + `X-Idempotency-Replayed: true` check for T1).
5. **Teardown Cleanly After QA:**
   - Stop the temporary `127.0.0.1:8001` server and `DROP DATABASE stockmate_qa_disposable`.
   - Persistent `digital_inventory_pos` remains 100% untouched.

---

## 6. Recommended Next Steps (Awaiting Your Approval)

1. **Optional Single-Row Cleanup on `digital_inventory_pos`:** Approve deleting the 1 residual `stock_movements` row (`id = 3234`, `reference_type = 'App\\Models\\Sale'`, `reference_id = 546`) and optionally removing the 2 T4 Excel export files (`total-sales-report-excel-69fbf8877090cfb2.xlsx`, `total-sales-report-excel-ebe2617fa97e7949.xlsx`).
2. **Choose One Path Forward:**
   - **Path 1 (Full 8/8 Live Browser Closure):** Approve the disposable clone (`stockmate_qa_disposable` on `127.0.0.1:8001`) to execute T5–T8 live in headless Chrome and then drop the clone.
   - **Path 2 (Accept Current C1 QA & Move On):** Accept Phase C1 Local Live QA as verified (4/4 executable live browser tests PASS + 3 PARTIAL + 115/115 automated PHPUnit + 19/19 Jest) and proceed to your next planned phase when ready.

Stopping here and waiting for your review.
