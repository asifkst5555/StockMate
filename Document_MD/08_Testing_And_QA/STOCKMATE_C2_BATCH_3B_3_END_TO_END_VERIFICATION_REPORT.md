# STOCKMATE — C2 BATCH 3B-3 END-TO-END VERIFICATION REPORT

**Date:** 2026-11-25  
**Project:** `/Users/macminim4/Projects/digital-inventory-with-pos`  
**Verification Scope:** C2 Batch 3B-3 ONLY (Read-only Audit, Isolated Disposable-DB Browser QA, PHPUnit Regression, Integrity Verification & Teardown)  
**Overall Verdict:** **FAIL** *(Critical reproducible issue found in `B2`: Creating a Purchase Return from an existing Purchase via `/app/user/purchases/return/:id` returns HTTP `404 "Purchase return item not found."` due to `editPurchaseReturnArray.js:25` sending `purchase_return_item_id: product.id` on create while Batch 3A `PurchaseReturnRepository.php:325-329` rejects non-null `purchase_return_item_id` when creating. All other verified workflows in Scopes A, B (standalone/edit/status/warehouse/quota), C, D, and Batch 3A PHPUnit return-integrity tests PASSED.)*

---

## 1. Executive Summary

An end-to-end verification of StockMate's Sales Return, Purchase Return, shared table, async delete modal, Redux error-recovery, and Batch 3A backend integrity workflows was executed against an **isolated disposable local server (`http://127.0.0.1:8001`)** and **disposable cloned MySQL databases** (`stockmate_c2b3b3_isolated` and `stockmate_c2b3b3_phpunit`), driven via real headless Chrome DevTools Protocol (`127.0.0.1:9223`) and PHPUnit (`9.6.27`).

**Summary of Results:**
- **Scope A (Sales Return Create & Edit):** **PASS** across all tested scenarios (all-zero client block, Pending creation excluding `0`-quantity lines, exact client UI totals & DB persistence `tax_amount=18`, `discount=20`, `shipping=5`, `grand_total=203`, `422` quota rejection, `Pending -> Received` `+2` stock movement, idempotent `Received -> Received` with `0` extra movements, `Received -> Pending` `-2` reversal movement).
- **Scope B (Purchase Return Create & Edit):** **FAIL on Create-from-Purchase (`B2`) / PASS on Status Dropdown, `Ordered` Fallback, `discount_vale` UI Compatibility, `warehouseName` Stock Display, Standalone Create/Edit, Lifecycle Transitions & Shared Quota:**
  - Opening `/app/user/purchases/return/:id` correctly shows only `Received` and `Pending` status options (Ordered removed), resolves source `Ordered` status safely to `Received`, displays warehouse stock (`50 1kg`, `30 1kg`), preserves `discount_value` from `PurchaseItem`'s `discount_vale` (`$10.00` line discount at qty `2`), blocks all-zero submit, and excludes `0`-qty rows from payload (`purchase_return_items.length = 1`).
  - **HOWEVER (`B2` FAIL):** Submitting Create Purchase Return from an existing Purchase (`POST /api/purchases-return` from `/app/user/purchases/return/305`) fails with **HTTP `404` `{"success":false,"message":"Purchase return item not found."}`**, because [editPurchaseReturnArray.js](file:///Users/macminim4/Projects/digital-inventory-with-pos/resources/pos/src/components/purchaseReturn/editPurchaseReturnArray.js#L25) sets `purchase_return_item_id: product.id` (the source `purchase_items.id`) even when `createPurchaseReturn === true`, and frozen Batch 3A [PurchaseReturnRepository.php](file:///Users/macminim4/Projects/digital-inventory-with-pos/app/Repositories/PurchaseReturnRepository.php#L325-L329) throws `404` whenever `purchase_return_item_id` is non-null during creation.
  - Standalone Purchase Return create (`/app/user/purchase-return/create`) and edit (`/app/user/purchase-return/edit/:id`) pass `Pending` & `Received` creation, `Pending -> Received -> Received -> Pending` stock movements, and shared linked+standalone quota enforcement (`422`).
- **Scope C (Shared Table Regression):** **PASS** across all 5 forms (`SalesForm`, `QuotationForm`, `PurchaseForm`, `SaleReturnForm`, `PurchaseReturnForm`) with **0** browser console errors and **0** page exceptions.
- **Scope D (Async Delete Modal & Redux Recovery):** **PASS** (`422` failure keeps modal open on both `DeleteSaleReturn` and `DeletePurchaseReturn` with error toast; in-flight `DELETE` disables button and blocks double-click, Cancel, and Escape; `200` deletion closes modal and refreshes list; `500` list fetch resets loading state cleanly).
- **Scope E (PHPUnit Regression on `stockmate_c2b3b3_phpunit`):** **138 / 140 PASSED** (`1,337` assertions) post disposable-DB payment migrations, including **`PhaseC2Batch3ReturnsIntegrityTest` (`10 / 10`, `175` assertions PASS)** and **2** pre-existing landing-page view `GET /` failures (`app/helpers.php:323` `getPlanFeature()` on null `PlanFeature` unrelated to returns/inventory).

Per strict **3B-3 Verification-Only** rules, **no source code was edited** to fix the discovered `B2` bug.

---

## 2. Exact Environment & Disposable Database Isolation Evidence

| Item | Verified Value / Evidence |
|---|---|
| Local App Build | Pre-built Batch 3B-2 bundle verified on disk (`public/js/app.js`, `public/mix-manifest.json`, timestamp `Nov 25 11:54`) |
| Isolated QA HTTP Server | Temporary Docker container `digital_inventory_pos_qa_app` (`127.0.0.1:8001 -> 8000/tcp`) running `php -d variables_order=EGPCS -S 0.0.0.0:8000 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php` with env `DB_DATABASE=stockmate_c2b3b3_isolated`, `APP_URL=http://127.0.0.1:8001` *(NOTE: `php artisan serve` strips non-allowlisted env vars like `DB_DATABASE`, verified & avoided by invoking `php -S` directly and confirming `/api/login` succeeded strictly against the disposable QA user)* |
| Original App Server | `digital_inventory_pos_app` (`127.0.0.1:8000`) & `.env` (`DB_DATABASE="digital_inventory_pos"`) untouched and unused for QA |
| Disposable Browser DB | `stockmate_c2b3b3_isolated` (cloned from `digital_inventory_pos` via `mysqldump` prior to testing; `DB::connection()->getDatabaseName() === "stockmate_c2b3b3_isolated"` enforced on every PHP probe) |
| Disposable PHPUnit DB | `stockmate_c2b3b3_phpunit` (separate clone; 2 pre-existing pending payment migrations `2026_11_24_150000` & `2026_11_24_160000` tested only here, never on `digital_inventory_pos` or `stockmate_c2b3b3_isolated`) |
| Disposable QA Tenant & Fixtures (`stockmate_c2b3b3_isolated`) | Tenant `afa562da-b1d3-40e7-9889-8b44d7ed0379` (FreshMart Central, `store_id=474`), ephemeral QA admin user `id=2245` (`qa.b3b3@stockmate.local`), warehouse `339` (`Central Main Warehouse`), customer `207`, supplier `162`, products `2178` (`QARETA`, init stock `50`) & `2179` (`QARETB`, init stock `30`), Sale `548` (`QA_SA_B3B3_1`: `P2178 qty=5 @ 100`, `P2179 qty=4 @ 50`), Purchases `305` (`QA_PU_REC_1`, Received: `P2178 qty=6 @ 60, discount=5 -> net 55`, `P2179 qty=5 @ 30`) and `306` (`QA_PU_ORD_1`, Ordered: `P2178 qty=3 @ 60`) |
| Historical Row `id=3234` Isolation | `stock_movements.id=3234` belongs to tenant `f58e82d5-2dd0-460a-be33-2a6b8cda9ad1`, `warehouse_id=1`, `product_id=1369`, `reference_id=546` — completely separate from FreshMart QA fixtures and never queried/mutated by QA |
| Production Isolation | Zero production URLs or credentials accessed; `.env` secrets never printed |

---

## 3. Scope A — Sales Return End-to-End Test Matrix

| Test ID | Feature / Workflow | Preconditions & Steps | Expected Result | Actual Result & HTTP/DB Evidence | Result |
|---|---|---|---|---|---|
| **SR-01** | All-zero Sales Return blocked | Open `/app/user/sales/return/548` (`P2178 qty=0`, `P2179 qty=0`). Click `Save`. | Validation blocks submit; no `POST /api/sales-return` fired; error toast shown. | `postFired: false`; toast: `"Something Went wrong!Please add quantity of product"`. | **PASS** |
| **SR-02** | Create Pending Sale Return, exclude 0-qty row, verify totals | On `/app/user/sales/return/548`, set `P2178 qty=2`, leave `P2179 qty=0`, set Status=`Pending`, Order Tax=`10%`, Discount=`20`, Shipping=`5`. Click `Save`. | HTTP `201`, payload contains only 1 item (`P2178`), UI & persisted totals match `(200 - 20) * 10% = 18` tax, `203` grand total, `status=2`, stock unchanged (`50`), `0` movements. | HTTP `201` (`id=91`, `SR_11191`); UI calc: `Order Tax: ৳ 18.00 (10.00) %`, `Discount: ৳ 20.00`, `Shipping: ৳ 5.00`, `Grand Total: ৳ 203.00`; payload `sale_return_items.length=1`, `status=2`; DB header `status=2, tax_amount=18, discount=20, shipping=5, grand_total=203`; `dbItemsCount=1`; `stockBefore=50`, `stockAfter=50`, `movDelta=0`. | **PASS** |
| **SR-03** | Exceed remaining returnable qty rejected | Open `/app/user/sales/return/548` (`5` sold, `2` Pending reserved -> `3` remaining). Set `P2178 qty=4`, Save. | Backend rejects `422`; error toast displayed; stock unchanged. | HTTP `422`; message/toast: `"Remaining sales quantity to return is 3 and you are trying to return 4"`; stock unchanged (`50`). | **PASS** |
| **SR-04** | Edit Pending → Received | Open `/app/user/sale-return/edit/91`, change Status to `Received`, Save. | HTTP `200`; stock increases once (`50 -> 52`); 1 `sale_return` movement created. | `PATCH /api/sales-return/91` HTTP `200`; stock `50 -> 52` (`movDelta=1`); movement `id=3251` (`type=sale_return`, `quantity_change=+2`, `quantity_before=50`, `quantity_after=52`). | **PASS** |
| **SR-05** | Repeated same-status save (Received → Received) | Re-open `/app/user/sale-return/edit/91` (`Received`), click Save again without changing status. | HTTP `200`; no duplicate stock mutation or movement. | `PATCH /api/sales-return/91` HTTP `200`; stock `52 -> 52`, `movDelta=0`. | **PASS** |
| **SR-06** | Edit Received → Pending reversal | Re-open `/app/user/sale-return/edit/91`, change Status to `Pending`, Save. | HTTP `200`; stock reverses once (`52 -> 50`); 1 reversal movement created. | `PATCH /api/sales-return/91` HTTP `200`; stock `52 -> 50` (`movDelta=1`); movement `id=3252` (`type=sale_return_status_reversal`, `quantity_change=-2`, `quantity_before=52`, `quantity_after=50`). | **PASS** |

---

## 4. Scope B — Purchase Return End-to-End Test Matrix

| Test ID | Feature / Workflow | Preconditions & Steps | Expected Result | Actual Result & HTTP/DB Evidence | Result |
|---|---|---|---|---|---|
| **PR-01** | Ordered source Purchase status fallback & options | Open `/app/user/purchases/return/306` (`QA_PU_ORD_1`, `status=3` Ordered). Inspect Status select options, set `P2178 qty=1`, Save. | Status defaults to supported value (`Received`), dropdown contains only `Received` & `Pending` (never `Ordered`), submit blocked `422` on unreceived purchase. | UI screenshot [qa_b1_ordered_purchase_return_form.png](file:///Users/macminim4/.gemini/antigravity/brain/ada4d276-2b02-4c9c-a84b-6da3eced1f50/scratch/b3b3_screenshots/qa_b1_ordered_purchase_return_form.png) shows initial status `Received`, stock `50 1kg`; `statusOptions: ["Received", "Pending"]`, `hasOrderedOption: false`; `POST /api/purchases-return` HTTP `422` `"Cannot return items from a purchase that has not been received."`. | **PASS** |
| **PR-02** | `CreatePurchaseReturn` from Received Purchase (`warehouseName` stock, `discount_vale`, all-zero check, 0-qty filtering, & submit) | Open `/app/user/purchases/return/305` (`P2178` cost `60`, discount `5`; `P2179` cost `30`). Test all-zero Save, then set `P2178 qty=2`, leave `P2179 qty=0`, tax `10%`, discount `10`, shipping `5`, status=`Pending`, Save. | Stock badges display `50 1kg` & `30 1kg`; line discount shows `৳ 10.00` (`net 55.00`, `sub_total 110.00`); calc shows `10.00 / 10.00 / 5.00 / 115.00`; all-zero blocked; payload sends 1 item (`discount_value: 5`); HTTP `201` creates Pending return. | **Form UI/Pre-submit checks passed** (`initialRowsWithWarehouseStock`: `50 1kg`, `30 1kg`; `allZeroPostFired: false`; line `tds`: `৳ 55.00`, `৳ 10.00`, `৳ 110.00`; calc: `Order Tax ৳ 10.00`, `Discount ৳ 10.00`, `Shipping ৳ 5.00`, `Grand Total ৳ 115.00`; payload `purchase_return_items.length=1`, `discount_value=5`, `purchase_id=305`).<br>**SUBMIT FAILED:** Payload included `"purchase_return_item_id": 584` (from `editPurchaseReturnArray.js:25`), causing `POST /api/purchases-return` to fail with **HTTP `404` `"Purchase return item not found."`** (`stockBefore=50, stockAfter=50, movDelta=0`, `toasts: []` at 500ms). | **FAIL** *(Critical Bug)* |
| **PR-03** | Standalone Purchase Return create (`Pending`), edit status options, & calc accuracy | Open `/app/user/purchase-return/create`, select Warehouse `Central Main Warehouse`, Supplier `Kushtia Agro Rice Mills`, add `QARETB` (`P2179` cost `30`), set `qty=2`, Status=`Pending`, Tax=`10%`, Discount=`10`, Shipping=`5`, Save. | HTTP `201` (`status=2`), calc `(60-10)*10%=5`, grand total `60`, stock unchanged (`30`). Edit dropdown has only `Received` & `Pending`. | `POST /api/purchases-return` HTTP `201` (`id=55`, `PR_11155`, `status=2`, `tax_amount=5`, `discount=10`, `shipping=5`, `grand_total=60`); UI calc matched `Order Tax ৳ 5.00`, `Discount ৳ 10.00`, `Shipping ৳ 5.00`, `Grand Total ৳ 60.00`; stock `30 -> 30` (`movDelta=0`); edit status options `["Received", "Pending"]`. | **PASS** |
| **PR-04** | Standalone Purchase Return edit `Pending -> Received -> Received -> Pending` | Edit `PR_11155` (`id=55`): save `Pending -> Received`, repeat save `Received -> Received`, save `Received -> Pending`. | `Pending -> Received`: `30 -> 28` (`-2`, 1 mov); repeated `Received`: `28 -> 28` (`0` movs); `Received -> Pending`: `28 -> 30` (`+2`, 1 reversal mov). | `Pending->Received`: HTTP `200`, `30 -> 28`, `movDelta=1`, mov `id=3253` (`type=purchase_return`, `quantity_change=-2`).<br>`Received->Received`: HTTP `200`, `28 -> 28`, `movDelta=0`.<br>`Received->Pending`: HTTP `200`, `28 -> 30`, `movDelta=1`, mov `id=3254` (`type=purchase_return_status_reversal`, `quantity_change=+2`). | **PASS** |
| **PR-05** | Create `Received` Purchase Return + shared linked/standalone quota enforcement | Create Received standalone Purchase Return (`PR_11156`, `id=56`) `P2179 qty=2` (cumulative reserved = `2 + 2 = 4` of `5` purchased in `305`). Then attempt `P2179 qty=2` (`4 + 2 = 6 > 5`). | Received creation HTTP `201`, stock `30 -> 28` (`-2`, 1 mov). Exceeding quota rejects `422`. | `PR_11156` (`id=56`): HTTP `201`, stock `30 -> 28` (`movDelta=1`, mov `id=3255`, `quantity_change=-2`).<br>Exceed quota (`qty=2`): HTTP `422` `"Remaining purchased quantity to return is 1 and you are trying to return 2"`. | **PASS** |
| **PR-06** | Create Purchase Return from Purchase (`Received` status) | Create Received Purchase Return linked to `305` via `/app/user/purchases/return/305`. | Succeeds HTTP `201`. | **BLOCKED / FAIL** by same `B2` / `PR-02` bug (`editPurchaseReturnArray.js:25` sends `purchase_return_item_id`, triggering HTTP `404` on `POST /api/purchases-return`). | **FAIL** *(Same Root Cause as PR-02)* |

---

## 5. Scope C — Shared Table Regression Matrix

Verified in headless Chrome across all 5 forms (`consoleErrors: []`, `pageExceptions: []`):

| Test ID | Form / Component | Verified Checks | Observed Actual Output | Result |
|---|---|---|---|---|
| **ST-01** | `SalesForm` (`/app/user/sales/create`) | Add `QARETA`, test `-` at `qty=1`, test `+` (`qty=2` & subtotal), test `-` (`qty=1`), open & close `ProductModal`, warehouse stock badge | `initialQty: 1`, `afterMinDecrementQty: 1`, `afterPlusQty: 2`, `afterPlusSubtotal: "৳ 200.00"`, `afterMinusQty: 1`, `badges: ["QARETA", "", "50 1kg"]`, `modalOpened: true`, `modalClosed: true` | **PASS** |
| **ST-02** | `QuotationForm` (`/app/user/quotations/create`) | Add `QARETA`, test `-` floor at `1`, `+` (`qty=2` & subtotal), `-` back to `1`, open & close `ProductModal`, warehouse stock badge | `initialQty: 1`, `afterMinDecrementQty: 1`, `afterPlusQty: 2`, `afterPlusSubtotal: "৳ 200.00"`, `afterMinusQty: 1`, `badges: ["QARETA", "", "50 1kg"]`, `modalOpened: true`, `modalClosed: true` | **PASS** |
| **ST-03** | `PurchaseForm` (`/app/user/purchases/create`) | Add `QARETA`, test `-` floor at `1`, `+` (`qty=2` & subtotal `$120`), `-` back to `1`, open & close `ProductModal`, warehouse stock badge | `initialQty: 1`, `afterMinDecrementQty: 1`, `afterPlusQty: 2`, `afterPlusSubtotal: "৳ 120.00"`, `afterMinusQty: 1`, `badges: ["QARETA", "", "50 1kg"]`, `modalOpened: true`, `modalClosed: true` | **PASS** |
| **ST-04** | `SaleReturnForm` (`/app/user/sales/return/548`) | Increment `0 -> 1`, decrement `1 -> 0` (allows `0` deselect) | `afterPlus: 1`, `afterMinusBackToZero: 0` | **PASS** |
| **ST-05** | `PurchaseReturnForm` (`/app/user/purchases/return/305`) | Increment `0 -> 1`, decrement `1 -> 0`, verify `warehouseName` stock badges | `afterPlus: 1`, `afterMinusBackToZero: 0`, `stockBadges: [["QARETA", "", "50 1kg"], ["QARETB", "", "28 1kg"], ...]` | **PASS** |

---

## 6. Scope D — Async Delete Modal & Redux Recovery Matrix

| Test ID | Feature / Scenario | Steps & Simulation Setup | Expected Result | Actual Result & Evidence | Result |
|---|---|---|---|---|---|
| **DL-01** | Failed `DeleteSaleReturn` (`422`) keeps modal open | Switch `SR_11191` (`id=91`) to `Received`, temporarily lower disposable `P2178` stock in `stockmate_c2b3b3_isolated` to `1` (`< 2`). Open `/app/user/sale-return`, click Delete -> Confirm. | HTTP `422`; modal stays open; understandable error toast shown. | `DELETE /api/sales-return/91` HTTP `422` `"Cannot delete sale return: insufficient stock available to reverse returned quantity."`; `modalStayedOpen: true`; toast matched; screenshot [qa_d1_sale_return_delete_422_modal_open.png](file:///Users/macminim4/.gemini/antigravity/brain/ada4d276-2b02-4c9c-a84b-6da3eced1f50/scratch/b3b3_screenshots/qa_d1_sale_return_delete_422_modal_open.png). | **PASS** |
| **DL-02** | In-flight delete guard & `200` `DeleteSaleReturn` | Restore `SR_11191` to `Pending`. Pause `DELETE /api/sales-return/91` mid-flight via CDP `Fetch`, attempt 2nd Confirm click + Cancel click + Escape key while in-flight, then release request. | Confirm disabled (`disabled`), Cancel/Escape/double-click blocked (`1` DELETE request sent), closes modal & refreshes list after `200`. | `modalOpenInFlight: true`, `confirmDisabledClass: "btn btn-lg btn-danger mb-3 fs-5 rounded  disabled"`, `deleteRequestCountDespiteDoubleClick: 1`, HTTP `200`, `modalClosedAfterSuccess: true`, table rows updated `4 -> 3`. | **PASS** |
| **DL-03** | Failed `DeletePurchaseReturn` (`422`) & Retry `200` | On `/app/user/purchase-return`, fulfill first `DELETE` with `422` via CDP `Fetch` (`"Cannot delete linked purchase return in QA check."`), observe modal + toast, then retry real `DELETE` (`200`). | Modal stays open on `422` with toast; retry closes modal on `200` and refreshes list. | `purchaseReturnDeleteFail422ModalOpen: true`, toast `"Something Went wrong!Cannot delete linked purchase return in QA check."`, screenshot [qa_d3_purchase_return_delete_422_modal_open.png](file:///Users/macminim4/.gemini/antigravity/brain/ada4d276-2b02-4c9c-a84b-6da3eced1f50/scratch/b3b3_screenshots/qa_d3_purchase_return_delete_422_modal_open.png); retry `DELETE` HTTP `200`, `purchaseReturnDeleteClosedAfterSuccess: true`. | **PASS** |
| **DL-04** | Redux `500` API error loader recovery | Navigate to `/app/user/sale-return` while returning HTTP `500` (`"Simulated QA 500 error"`) on `GET /api/sales-return`. | Error toast shown; loading spinner clears (`isLoading=false`), UI remains responsive. | `redux500RecoveryToasts: ["Something Went wrong!Simulated QA 500 error"]`, `stuckLoadingIndicator: false`. | **PASS** |

---

## 7. Scope E — PHPUnit Regression Results (Disposable `stockmate_c2b3b3_phpunit`)

| Run | Exact Command | Suites / Scope | Results | Assertions | Notes |
|---|---|---|---|---|---|
| **PHPUnit-1 (Targeted Batch 3A)** | `docker exec -e DB_DATABASE=stockmate_c2b3b3_phpunit -e APP_ENV=testing digital_inventory_pos_app ./vendor/bin/phpunit tests/Feature/PhaseC2Batch3ReturnsIntegrityTest.php` | `PhaseC2Batch3ReturnsIntegrityTest` (pre-migration disposable DB) | **`10 / 10` PASS** (`0` fail, `0` error, `0` skipped, `1.458s`) | `175` | Verified all 10 Batch 3A return integrity & microfix feature tests. |
| **PHPUnit-2 (Full Suite Pre-Migration)** | `docker exec -e DB_DATABASE=stockmate_c2b3b3_phpunit -e APP_ENV=testing digital_inventory_pos_app ./vendor/bin/phpunit` | All `tests/Unit` + `tests/Feature` (`140` tests) | `124` PASS, **`7` errors, `9` failures** (`11.467s`) | `1,180` | `14` errors/failures were missing columns/tables from 2 pre-existing pending payment migrations (`2026_11_24_150000`, `2026_11_24_160000`) + `2` pre-existing `GET /` landing-page `getPlanFeature()` failures. |
| **PHPUnit-3 (Full Suite Post-Disposable-Migration)** | `docker exec -e DB_DATABASE=stockmate_c2b3b3_phpunit digital_inventory_pos_app php artisan migrate --force && docker exec -e DB_DATABASE=stockmate_c2b3b3_phpunit -e APP_ENV=testing digital_inventory_pos_app ./vendor/bin/phpunit --no-coverage` | Full suite after running 2 pending payment migrations strictly inside `stockmate_c2b3b3_phpunit` | **`138 / 140` PASS, `2` FAIL** (`0` error, `0` skipped, `9.024s`) | `1,337` | **Passed:** All C1, C2 Batch 1/2/3A/Emergency, Barcode, Security, RBAC, Tenancy, and Payment suites (`138 / 138`).<br>**Failed (`2` pre-existing unrelated):** `ExampleTest::test_example` and `SecurityAndPosAuditTest::test_stockmate_contact_information_and_whatsapp_links_render_on_landing_page` (`Error: Call to a member function getFillable() on null in app/helpers.php:323` on `GET /`). |

---

## 8. Stock & Database Integrity Evidence (`stockmate_c2b3b3_isolated`)

| Operation | Stock Before | Stock After | `before + change = after`? | Stock Movement Record (`stock_movements`) |
|---|---|---|---|---|
| `SR_11191` (`id=91`) Create `Pending` (`P2178 qty=2`) | `50` | `50` | `50 + 0 = 50` (Yes) | `0` new rows (`movDelta = 0`) |
| Exceed Sale Return Quota (`P2178 qty=4`, `422`) | `50` | `50` | `50 + 0 = 50` (Yes) | `0` new rows |
| `SR_11191` `Pending -> Received` (`status=1`) | `50` | `52` | `50 + 2 = 52` (Yes) | `id=3251`: `type="sale_return"`, `quantity_change=+2`, `before=50`, `after=52`, `ref=SaleReturn#91` |
| `SR_11191` `Received -> Received` (repeat save) | `52` | `52` | `52 + 0 = 52` (Yes) | `0` new rows (`movDelta = 0`) |
| `SR_11191` `Received -> Pending` (reversal) | `52` | `50` | `52 + (-2) = 50` (Yes) | `id=3252`: `type="sale_return_status_reversal"`, `quantity_change=-2`, `before=52`, `after=50`, `ref=SaleReturn#91` |
| `PR_11155` (`id=55`) Create `Pending` (`P2179 qty=2`) | `30` | `30` | `30 + 0 = 30` (Yes) | `0` new rows (`movDelta = 0`) |
| `PR_11155` `Pending -> Received` (`status=1`) | `30` | `28` | `30 + (-2) = 28` (Yes) | `id=3253`: `type="purchase_return"`, `quantity_change=-2`, `before=30`, `after=28`, `ref=PurchaseReturn#55` |
| `PR_11155` `Received -> Received` (repeat save) | `28` | `28` | `28 + 0 = 28` (Yes) | `0` new rows (`movDelta = 0`) |
| `PR_11155` `Received -> Pending` (reversal) | `28` | `30` | `28 + 2 = 30` (Yes) | `id=3254`: `type="purchase_return_status_reversal"`, `quantity_change=+2`, `before=28`, `after=30`, `ref=PurchaseReturn#55` |
| `PR_11156` (`id=56`) Create `Received` (`P2179 qty=2`) | `30` | `28` | `30 + (-2) = 28` (Yes) | `id=3255`: `type="purchase_return"`, `quantity_change=-2`, `before=30`, `after=28`, `ref=PurchaseReturn#56` |

---

## 9. Original Database Safety & Teardown Confirmation

After stopping and removing temporary container `digital_inventory_pos_qa_app` and dropping both `stockmate_c2b3b3_isolated` and `stockmate_c2b3b3_phpunit`:
- `SHOW DATABASES;` shows **only**: `digital_inventory_pos`, `information_schema`, `mysql`, `performance_schema`, `sys` (`0` disposable databases remaining).
- `digital_inventory_pos` baseline vs post-QA table counts are **100% identical**:
  - Pre-QA: `{"sales":192,"purchases":67,"sales_return":13,"purchases_return":3,"stock_movements":1855,"manage_stocks":977}`
  - Post-QA: `{"sales":192,"purchases":67,"sales_return":13,"purchases_return":3,"stock_movements":1855,"manage_stocks":977}`
- Disposable QA user `qa.b3b3@stockmate.local` in `digital_inventory_pos`: **`QA_USER_EXISTS=NO`**.
- Running containers: only `digital_inventory_pos_app` (`127.0.0.1:8000`) and `digital_inventory_pos_mysql` (`127.0.0.1:3306`).

---

## 10. Explicit Confirmation for `stock_movements.id = 3234`

Verified in `digital_inventory_pos` before AND after all QA activities:
`{"id":3234,"tenant_id":"f58e82d5-2dd0-460a-be33-2a6b8cda9ad1","warehouse_id":1,"product_id":1369,"type":"sale","quantity_change":-1,"quantity_before":54,"quantity_after":53,"unit_cost":8.99,"reference_type":"App\\Models\\Sale","reference_id":546,"note":null,"user_id":2,"created_at":"2026-11-24 16:07:04","updated_at":"2026-11-24 16:07:04"}`

**Confirmed 100% untouched.**

---

## 11. Screenshots & Scratch Evidence References

Captured headless Chrome screenshots (stored in session scratch directory; zero repo pollution):
- [qa_a2_sale_return_pending_list.png](file:///Users/macminim4/.gemini/antigravity/brain/ada4d276-2b02-4c9c-a84b-6da3eced1f50/scratch/b3b3_screenshots/qa_a2_sale_return_pending_list.png) — Created Pending Sale Return `SR_11191` (`৳ 203.00`) in Sales Returns list.
- [qa_b1_ordered_purchase_return_form.png](file:///Users/macminim4/.gemini/antigravity/brain/ada4d276-2b02-4c9c-a84b-6da3eced1f50/scratch/b3b3_screenshots/qa_b1_ordered_purchase_return_form.png) — Create Purchase Return from Ordered Purchase `QA_PU_ORD_1` showing fallback status `Received` and stock `50 1kg`.
- [qa_d1_sale_return_delete_422_modal_open.png](file:///Users/macminim4/.gemini/antigravity/brain/ada4d276-2b02-4c9c-a84b-6da3eced1f50/scratch/b3b3_screenshots/qa_d1_sale_return_delete_422_modal_open.png) — `DeleteSaleReturn` modal kept open on `422` insufficient stock reversal with error toast visible.
- [qa_d3_purchase_return_delete_422_modal_open.png](file:///Users/macminim4/.gemini/antigravity/brain/ada4d276-2b02-4c9c-a84b-6da3eced1f50/scratch/b3b3_screenshots/qa_d3_purchase_return_delete_422_modal_open.png) — `DeletePurchaseReturn` modal kept open on `422` failure with error toast visible.
- QA automation harness: [qa_c2b3b3_e2e.mjs](file:///Users/macminim4/.gemini/antigravity/brain/ada4d276-2b02-4c9c-a84b-6da3eced1f50/scratch/qa_c2b3b3_e2e.mjs). *(Note: `qa_b2_create_from_purchase_404.png` was overwritten/unused after the initial inactive-store capture; HTTP `404` payload and response body were verified directly via CDP `Network` events).*

---

## 12. Failed, Blocked, Skipped & Unverified Summary

1. **FAILED — `PR-02` & `PR-06` (`CreatePurchaseReturn` from existing Purchase `/app/user/purchases/return/:id`):**
   - **Reproduction:** Navigate to `/app/user/purchases/return/305` on a Received Purchase, set item quantity > 0, click Save.
   - **Observed Behavior:** Frontend submits `purchase_return_item_id: 584` (`purchase_items.id` from [editPurchaseReturnArray.js](file:///Users/macminim4/Projects/digital-inventory-with-pos/resources/pos/src/components/purchaseReturn/editPurchaseReturnArray.js#L25)), and Batch 3A [PurchaseReturnRepository.php](file:///Users/macminim4/Projects/digital-inventory-with-pos/app/Repositories/PurchaseReturnRepository.php#L325-L329) throws **HTTP `404` `"Purchase return item not found."`**.
   - **Secondary UX Observation (`PR-02`):** `toasts` was empty `[]` 500ms after `POST` returned `404` (or check why error toast was not captured on `addPurchaseReturnData` `404` during that 500ms window).
2. **FAILED (Pre-existing Unrelated PHPUnit — 2 / 140):**
   - `ExampleTest::test_example` and `SecurityAndPosAuditTest::test_stockmate_contact_information_and_whatsapp_links_render_on_landing_page` fail with `Error: Call to a member function getFillable() on null in app/helpers.php:323` on `GET /`.
3. **NOT VERIFIED / HARMLESS LIMITATION:**
   - Localhost testing used a disposable clone; production readiness is not implied. Headless Chrome CDP script used real UI interactions for all scenarios except forcing a simulated `422` (`DL-03`) and `500` (`DL-04`) via CDP `Fetch` interception where triggering those exact network failure modes on-demand required deterministic HTTP responses.
   - Leftover harmless scratch files remain only inside the agent conversation `scratch/` directory (`/Users/macminim4/.gemini/antigravity/brain/ada4d276-2b02-4c9c-a84b-6da3eced1f50/scratch/`); zero temporary artifacts remain in the repository or MySQL.

---

## 13. Known Limitations & Recommended Next Steps (Do Not Implement Without Authorization)

1. **Authorize a tiny targeted fix for `editPurchaseReturnArray.js:25` (`PR-02` / `PR-06`):**
   - In [editPurchaseReturnArray.js](file:///Users/macminim4/Projects/digital-inventory-with-pos/resources/pos/src/components/purchaseReturn/editPurchaseReturnArray.js#L25), change:
     `purchase_return_item_id: createPurchaseReturn ? "" : product.id,` (matching `CreateSaleReturn.js:68`'s `sale_return_item_id: ""`), so `CreatePurchaseReturn` (`createPurchaseReturn = true`) creates new `PurchaseReturnItem` records cleanly instead of sending source `purchase_items.id` to `PurchaseReturnRepository::prepareAndValidatePurchaseReturn()`.
   - Re-verify `PR-02` & `PR-06` in Jest (`phaseC2Batch3B2FormsTables.test.js`) and in a follow-up isolated browser run after authorization.
2. **Keep frozen backend Batch 3A untouched:** No PHP changes are required to fix `PR-02`/`PR-06` once `editPurchaseReturnArray.js:25` sends `""` (or omits `purchase_return_item_id`) on create.

**Verification complete. Stopping now with zero source modifications. Awaiting your review and separate authorization before any remediation.**
