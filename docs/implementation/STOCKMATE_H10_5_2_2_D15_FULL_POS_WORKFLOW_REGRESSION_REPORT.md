# StockMate H10.5.2.2-D15 — Full POS Workflow Regression & Stability Audit Report

**Date:** 2026-12-07
**Worktree:** `/Users/macminim4/Projects/Stock_Mate_H10_5_2_2_D8_Verify` (`verify/h10-5-2-2-d8-post-merge`)
**Base Commit (`main`):** `23dc1e15d8c1e457781c8cc4bd919c3c7336a045`
**Mode:** Strictly Read-Only Application Audit (no source, dependency, build, or `.env` modifications)
**Final Verdict:** **`FAIL`** *(Core POS cart, null-tax UI calculations, multi-price, discounts, warehouse/stock guards, and Pay Now change-due passed; however, **Hold Cart (`POST /api/holds`) with a `tax_type = NULL` product failed with HTTP `422`** due to `SQLSTATE[23000]: Column 'tax_type' cannot be null` on `hold_items`, and `sale_items.tax_type` shares the same `NOT NULL` schema constraint.)*

---

## 1. Executive Summary

A full end-to-end POS workflow regression audit was executed against the D12–D14 uncommitted fixes in `/Users/macminim4/Projects/Stock_Mate_H10_5_2_2_D8_Verify` using an isolated disposable MySQL 8 container (`stockmate-h10-d15-mysql` on `127.0.0.1:13306`) and local Laravel server (`http://127.0.0.1:18095`).

- **D12–D14 Null-Tax UI Fixes:** Confirmed working in POS UI — zero React ErrorBoundary crashes and zero `$ NaN` values across `tax_type = NULL`, `1`, and `2`, decimal pricing, mixed-tax carts, multi-price switching, and order/product discounts.
- **Critical Finding (`HOLD` / `SALE` Persistence Gap for `tax_type = NULL`):** Holding a cart containing a `tax_type = NULL` product (`D15 Decimal Zero Tax`) failed with HTTP `422`: `SQLSTATE[23000]: Integrity constraint violation: 1048 Column 'tax_type' cannot be null` on `hold_items`. Schema inspection confirmed both `hold_items.tax_type` and `sale_items.tax_type` are `int NOT NULL` (`Default: null`), creating a direct persistence gap for null-tax products.

---

## 2. Environment Details

- **OS / Runtime:** macOS, PHP CLI (`php artisan serve --host=127.0.0.1 --port=18095`), Node `v24.22.0` (shell default for Jest)
- **Database:** Disposable Docker `mysql:8.0` container `stockmate-h10-d15-mysql`, database `stockmate_h10_d15_test` on `127.0.0.1:13306` (synthetic data only; `.env` unmodified; DB env vars passed via process environment)
- **Test Account:** `d15-tester@example.test` (synthetic admin role, active synthetic subscription, `My Store` tenant)
- **Production Access:** None (production never accessed)

---

## 3. Preflight & D12–D14 Preservation Verification

- **Branch / HEAD:** `verify/h10-5-2-2-d8-post-merge` at `23dc1e15d8c1e457781c8cc4bd919c3c7336a045` — **PASS**
- **D12–D14 Reports Reviewed:** `STOCKMATE_H10_5_2_2_D12_POS_NULL_TAX_FIX_REPORT.md`, `STOCKMATE_H10_5_2_2_D13_POS_NULL_TAX_CALCULATION_AUDIT.md`, `STOCKMATE_H10_5_2_2_D14_POS_NULL_TAX_CALCULATION_FIX_REPORT.md` — **PASS**
- **Source Changes Preserved (`git diff`):**
  - `resources/pos/src/frontend/shared/PrepareCartArray.js:35` (D12 optional-chaining null-safe `tax_type`)
  - `resources/pos/src/frontend/shared/SharedMethod.js:13-21` (D14 `calculateTax` numeric `+finalCount` fallback)
- **Build Artifact & Chunk Verification:**
  - `public/mix-manifest.json` (`Dec 7 19:01`) references `/js/app.js?id=b118991d2bb015501d2ccf9a2227d60e` and `/js/chunks/admin-app.d483ad22.js?id=e4a9496a90f411a8d16b1d62b76c08d1`.
  - `public/js/app.js` (`Dec 7 19:01`) references `d483ad22` (`1` match) and does not reference `39c3e21b` (`0` matches).
  - Chunk files on disk: `admin-app.02b03fee.js` (baseline D8, tracked), `admin-app.39c3e21b.js` (intermediate D12, untracked), `admin-app.d483ad22.js` (current D14, untracked). All preserved untouched.
- **`git diff --check`:** `DIFF_CHECK_OK` — **PASS**

---

## 4. Core POS Workflow Results

| Test Case | Result | Observed Details |
|---|---|---|
| POS page loading (`/user/pos`) | **PASS** | Loaded cleanly after login; no React ErrorBoundary; no `$ NaN` |
| Product listing | **PASS** | All 5 in-stock Warehouse 1 products rendered; 0-stock product hidden from grid |
| Product search (`"Decimal"`) | **PASS** | Matched `D15 Decimal Zero Tax (SKU: D15-DEC-04 • Stock: 8 Piece)` |
| Category filtering | **PASS** | `D15 Electronics` (3 items), `D15 Groceries` (2 items), `All Categories` (5 items) |
| Product selection & cart addition | **PASS** | Clicked products added to cart cleanly |
| Product detail / edit modal | **PASS** | Opened `Edit D15 Null Tax Widget` modal (see minor note in Section 6) |
| Quantity increase / decrease | **PASS** | `+` / `-` updated row subtotals, `Total QTY`, `Sub Total`, and `Total` |
| Item removal | **PASS** | Removed `D15 Inclusive Tax Widget`; totals dropped from `$ 447.02` (`7.00` qty) to `$ 347.02` (`6.00` qty) |
| Multiple products & totals | **PASS** | Combined 4-item cart (`7.00` qty) summed to `Sub Total: $ 447.02`, `Total: $ 447.02` |

---

## 5. Tax & Pricing Results

| Test Case | Result | Observed Values |
|---|---|---|
| `tax_type = NULL` (`D15 Null Tax Widget`, `$100`, `order_tax=10`) | **PASS** | Unit `$ 100.00`, qty 2 = `$ 200.00` (zero added tax, no `$ NaN`) |
| `tax_type = 1` (`D15 Exclusive Tax Widget`, `$100`, `order_tax=10`) | **PASS** | Unit `$ 110.00`, qty 1 = `$ 110.00` |
| `tax_type = 2` (`D15 Inclusive Tax Widget`, `$100`, `order_tax=10`) | **PASS** | Unit `$ 100.00`, qty 1 = `$ 100.00` |
| Zero-tax decimal (`D15 Decimal Zero Tax`, `$12.34`, `tax_type=NULL`, `order_tax=0`) | **PASS** | Unit `$ 12.34`, qty 3 = `$ 37.02` |
| Mixed-tax + decimal cart | **PASS** | `200.00 + 110.00 + 100.00 + 37.02 = $ 447.02` (`Total QTY: 7.00`) |
| Decimal rounding (`D15 Low Stock Item`, `$25.50`, `tax_type=1`, `order_tax=5`) | **PASS WITH WARNINGS** | Unit `$ 26.77` (`26.775` floored/truncated); at qty 2, row subtotal displayed `$ 53.55` while cart `Sub Total`/`Total` displayed `$ 53.54` (1-cent rounding discrepancy) |

---

## 6. Advanced Feature Results

| Feature | Result | Observed Details |
|---|---|---|
| Product variations | **NOT TESTED** | Only single-type synthetic products (`product_type = 1`) were seeded |
| Multiple prices (MRP / Showroom / Wholesale) | **PASS** | `D15 Null Tax Widget` inline combobox offered `MRP: $ 100.00`, `Showroom: $ 95.00`, `Wholesale: $ 80.00`; switching to `Showroom` updated qty 2 to `$ 190.00` |
| Product-level discount (`Edit` modal) | **PASS** | Setting `10%` discount updated `D15 Null Tax Widget` unit price to `$ 90.00` (qty 2 = `$ 180.00`); reset to `0%`. *(Note: modal defaulted `Tax Type` to `Inclusive` for a `tax_type = NULL` item and persisted `tax_type: 2` on save in frontend state.)* |
| Order-level discount | **PASS** | Fixed discount `10` reduced `Total` from `$ 447.02` to `$ 437.02`; reset to `0` |
| Hold cart (`POST /api/holds`) with `tax_type = NULL` item | **FAIL** | Holding cart containing `D15 Decimal Zero Tax` (`tax_type: null`) failed with HTTP `422`: `SQLSTATE[23000]: Integrity constraint violation: 1048 Column 'tax_type' cannot be null (insert into hold_items ...)` |
| Hold & restore cart (non-null `tax_type` items) | **PASS** | Held `D15 Null Tax Widget` (qty 2) + `D15 Exclusive Tax Widget` (qty 1) under `"D15 Hold Test"`, cleared cart, restored from Hold List (`$ 310.00`, `3.00` qty, `D15 VIP Customer`) |
| Quotation creation | **NOT TESTED** | Not supported in POS frontend (`resources/pos/src/frontend/` has no quotation workflow) |
| Customer selection | **PASS** | Switched to `D15 VIP Customer` cleanly |
| Warehouse selection | **PASS** | Switched between `warehouse` and `D15 Secondary Warehouse`; product grid & stock updated per warehouse |
| Pay Now modal — Payment method / status | **PASS WITH WARNINGS** | Modal opened; `Payment Status` offered `Paid`, `Unpaid`, `Partial`; `Payment Type` showed `"No options"` (no `payment_methods` seeded in fresh DB) |
| Cash payment & Change Due calculation | **PASS** | On `$ 310.00` Grand Total, entering `500` in `Amount` calculated `Change Return: $ 190.00`; canceled without submitting |
| Receipt preview & printing | **NOT TESTED** | Sale submission intentionally skipped per read-only / no-finalized-sale rule |

---

## 7. Stock & Inventory Safety Results

- **Stock Quantity Display & Warehouse Isolation:** **PASS** — Warehouse 1 showed `10`, `10`, `10`, `8`, `Low: 2` (and hid `0`-stock `D15 Out of Stock Item`). `D15 Secondary Warehouse` showed `5`, `5`, `3` and hid Warehouse 2 `0`-stock items.
- **Out-of-Stock Cart Prevention:** **PASS** — `D15 Out of Stock Item` (stock `0` in Warehouse 1) was hidden from grid and returned `"No results"` in search.
- **Insufficient Stock Validation:** **PASS** — `D15 Low Stock Item` (stock `2`) incremented to qty `2` and blocked qty `3` with toast `"Something Went wrong! No more quantity available."`.
- **No Unintended Stock Mutation:** **PASS** — Post-test DB query of `manage_stocks` confirmed all 12 warehouse-product rows retained exact initial quantities (`[10, 10, 10, 8, 2, 0]` in WH1; `[0, 5, 5, 0, 0, 3]` in WH2).

---

## 8. API Results

- **`GET /api/products`, `/api/warehouses`, `/api/customers`, `/api/product-categories`, `/api/brands`, `/api/settings`, `/api/stores`, `/api/payment-methods`, `/api/holds`:** All returned `200 OK` with expected tenant-scoped data after permission cache flush and active subscription setup.
- **`POST /api/holds` (with `tax_type = null` item):** **FAIL (`422 Unprocessable Content`)** — `SQLSTATE[23000]: Integrity constraint violation: 1048 Column 'tax_type' cannot be null`.
- **Production API Connections:** None (`127.0.0.1:18095` only).

---

## 9. Jest Results

Executed without modifying any test files (`SKIP_PREFLIGHT_CHECK=true CI=true npx react-scripts test --watchAll=false`):

1. **Core POS / Null-Tax / Cart / Receipt / Detail Suites (5 suites):** **PASS**
   - `sharedMethodNullTax.test.js`, `prepareCartArrayNullTax.test.js`, `multiPricePhase3PosCart.test.js`, `receiptVariationDisplay.test.js`, `productDetailRender.test.js`
   - **Result:** `5 passed, 5 total` suites; `20 passed, 20 total` tests in `0.992 s`.
2. **Additional POS Suites (7 suites, `--runInBand`):** **4 PASS / 3 FAIL (pre-existing test-harness gap)**
   - **PASS:** `hishnaMultiWarehousePos.test.js`, `posRedesignPhaseD2_3.test.js`, `posSettingsPhaseC.test.js`, `thermalReceipt80mm.test.js`
   - **FAIL (pre-existing):** `posRedesignPhaseD2.test.js`, `posRedesignPhaseD2_2.test.js`, `posRedesignPhaseD2_9.test.js` — mock Redux store in these legacy tests lacks `redux-thunk` middleware (`Actions must be plain objects. Instead, the actual type was: 'undefined'`).

---

## 10. Browser Console & Network Diagnostics

- **StockMate App Console Errors:** **1** (`Failed to load resource: 422 Unprocessable Content` on `POST /api/holds` with `tax_type: null` item).
- **Chrome Extension Console Errors:** **2** per page load (`chrome-extension://cmndjbecilbocjfkibfbifhngkdmjgog/core/scripts/inpage/sdk.script.js` denied + `net::ERR_FAILED`), unrelated to StockMate.
- **HTTP 4xx/5xx Network Failures:** **1** (`POST http://127.0.0.1:18095/api/holds` -> `422`).
- **React ErrorBoundary Appearances:** **0**.

---

## 11. Screenshots / Evidence

- **Screenshot 1 (POS Loaded, Warehouse 1):** `/Users/macminim4/.gemini/antigravity/brain/4b94f4ff-aba1-4a94-a9f1-91bb1ed612dd/.system_generated/steps/70/media_0.png`
- **Screenshot 2 (Mixed-Tax & Decimal Cart `$ 447.02`):** `/Users/macminim4/.gemini/antigravity/brain/4b94f4ff-aba1-4a94-a9f1-91bb1ed612dd/.system_generated/steps/174/media_0.png`
- **Screenshot 3 (Restored Hold Cart `$ 310.00`):** `/Users/macminim4/.gemini/antigravity/brain/4b94f4ff-aba1-4a94-a9f1-91bb1ed612dd/.system_generated/steps/249/media_0.png`
- **Screenshot 4 (Pay Now Modal, Change Return `$ 190.00`):** `/Users/macminim4/.gemini/antigravity/brain/4b94f4ff-aba1-4a94-a9f1-91bb1ed612dd/.system_generated/steps/268/media_0.png`

---

## 12. Cleanup Status

- Laravel dev server stopped (`127.0.0.1:18095` free).
- Disposable MySQL container `stockmate-h10-d15-mysql` and volume removed (`127.0.0.1:13306` free).
- Unrelated containers untouched; `.env` preserved unmodified; production never accessed.

---

## 13. Final Git Status

```text
 M public/js/app.js
 M public/mix-manifest.json
 M resources/pos/src/frontend/shared/PrepareCartArray.js
 M resources/pos/src/frontend/shared/SharedMethod.js
?? STOCKMATE_H10_5_2_2_D10_LOCAL_BROWSER_REGRESSION_REPORT.md
?? STOCKMATE_H10_5_2_2_D11_POS_ROOT_CAUSE_AUDIT.md
?? STOCKMATE_H10_5_2_2_D12_POS_NULL_TAX_FIX_REPORT.md
?? STOCKMATE_H10_5_2_2_D13_POS_NULL_TAX_CALCULATION_AUDIT.md
?? STOCKMATE_H10_5_2_2_D14_POS_NULL_TAX_CALCULATION_FIX_REPORT.md
?? STOCKMATE_H10_5_2_2_D15_FULL_POS_WORKFLOW_REGRESSION_REPORT.md
?? STOCKMATE_H10_5_2_2_D8_POST_MERGE_VERIFICATION.md
?? STOCKMATE_H10_5_2_2_D9_BROWSER_TEST_FEASIBILITY.md
?? public/js/chunks/admin-app.39c3e21b.js
?? public/js/chunks/admin-app.39c3e21b.js.LICENSE.txt
?? public/js/chunks/admin-app.d483ad22.js
?? public/js/chunks/admin-app.d483ad22.js.LICENSE.txt
?? resources/pos/src/__tests__/prepareCartArrayNullTax.test.js
?? resources/pos/src/__tests__/sharedMethodNullTax.test.js
```

---

## 14. Critical Issues & Recommended Next Steps

1. **Critical (`hold_items.tax_type` & `sale_items.tax_type` NOT NULL constraint):**
   - `hold_items.tax_type` and `sale_items.tax_type` are `int NOT NULL` (`Default: null`), causing `POST /api/holds` (and likely `POST /api/sales`) to fail with HTTP `422` whenever a `tax_type = NULL` product is in the cart.
   - **Recommendation:** Make `hold_items.tax_type` and `sale_items.tax_type` nullable via migration (matching `products.tax_type`) and/or normalize `null` `tax_type` cleanly in `HoldRepository` / `SaleRepository` (and `PaymentButton.js`).
2. **Minor (`ProductDetailsModel.js` default `Tax Type`):**
   - Opening the item edit modal on a `tax_type = NULL` product defaults `Tax Type` to `Inclusive` (`2`) instead of preserving `null`/zero-tax.
3. **Minor (1-cent rounding discrepancy on half-cent unit tax):**
   - `D15 Low Stock Item` (`$25.50 + 5% = $26.775`) showed row subtotal `$ 53.55` at qty 2 while cart `Sub Total`/`Total` showed `$ 53.54`.
4. **Test Debt (Legacy `posRedesignPhaseD2*` Jest suites):**
   - Add `redux-thunk` middleware to the mock store in `posRedesignPhaseD2`, `posRedesignPhaseD2_2`, and `posRedesignPhaseD2_9` in a dedicated test-fix task.
