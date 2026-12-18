# STOCKMATE — C2 BATCH 3A IMPLEMENTATION REPORT
## Backend Return Lifecycle, Financial Integrity, Concurrency & Tenant Safety

**Project:** `/Users/macminim4/Projects/digital-inventory-with-pos`  
**Implementation Date:** `2026-11-25`  
**Scope Executed:** **Sub-Batch 3A ONLY** (Code-only backend & PHPUnit implementation; Sub-Batch 3B frontend NOT started)  
**Reference Plan:** [STOCKMATE_PHASE_C2_BATCH_3_IMPLEMENTATION_PLAN.md](file:///Users/macminim4/Projects/digital-inventory-with-pos/STOCKMATE_PHASE_C2_BATCH_3_IMPLEMENTATION_PLAN.md)  

---

## 1. Changed Files, Methods & Finding IDs Addressed

| File | Methods / Symbols Changed | Findings / Decisions / Safeguards |
|---|---|---|
| [SaleReturn.php](file:///Users/macminim4/Projects/digital-inventory-with-pos/app/Models/SaleReturn.php) | `$rules`, `PAID`, `UNPAID` constants | `C2-B3-02`, `C2-B3-07`, `C2-B3-14`, `D4`: Fixed `'notes'` rule mismatch to `'note'`, constrained `status` (`in:1,2`), added `payment_status` rule & `PAID = 1` / `UNPAID = 2` constants. |
| [PurchaseReturnItem.php](file:///Users/macminim4/Projects/digital-inventory-with-pos/app/Models/PurchaseReturnItem.php) | `prepareAttributes()` | `C2-B3-13` (Scope J): Fixed `'discount_vale'` typo to `'discount_value'`. |
| [CreateSaleReturnRequest.php](file:///Users/macminim4/Projects/digital-inventory-with-pos/app/Http/Requests/CreateSaleReturnRequest.php) | `rules()` | `C2-B3-07`, `S4`: Enforced `TenantExists` on `customer_id`, `warehouse_id`, `sale_id`, `sale_return_items.*.product_id`; `status in:1,2`; `payment_status nullable\|in:1,2`; `min:1` items; `quantity gt:0`; `product_price min:0`; `tax_rate 0..100`; non-negative financial totals. |
| [UpdateSaleReturnRequest.php](file:///Users/macminim4/Projects/digital-inventory-with-pos/app/Http/Requests/UpdateSaleReturnRequest.php) | `rules()` | Same hardened FormRequest rules with nullable `TenantExists('sales')` on `sale_id`. |
| [CreatePurchaseReturnRequest.php](file:///Users/macminim4/Projects/digital-inventory-with-pos/app/Http/Requests/CreatePurchaseReturnRequest.php) | `rules()` | `C2-B3-07`, `D2`, `S4`: Preserved nullable standalone `purchase_id` with `TenantExists('purchases')`; added `TenantExists` on `supplier_id`, `warehouse_id`, `product_id`; `status in:1,2`; `payment_status required\|in:1,2`; `min:1` items; `quantity gt:0`; `product_cost min:0`; non-negative bounds. |
| [UpdatePurchaseReturnRequest.php](file:///Users/macminim4/Projects/digital-inventory-with-pos/app/Http/Requests/UpdatePurchaseReturnRequest.php) | `rules()` | Matching hardened update rules preserving nullable standalone `purchase_id`. |
| [SaleAPIController.php](file:///Users/macminim4/Projects/digital-inventory-with-pos/app/Http/Controllers/API/SaleAPIController.php) | `destroy()` | `C2-B3-03`, `S1`: Locks parent `Sale` first, then checks `SaleReturn::where('sale_id', $sale->id)->lockForUpdate()->exists()` and throws HTTP `422` if any return exists. |
| [PurchaseAPIController.php](file:///Users/macminim4/Projects/digital-inventory-with-pos/app/Http/Controllers/API/PurchaseAPIController.php) | `destroy()` | `C2-B3-03`, `S1`: Locks parent `Purchase` first, then checks `PurchaseReturn::where('purchase_id', $purchase->id)->lockForUpdate()->exists()` and throws HTTP `422` if any linked return exists. |
| [SaleReturnAPIController.php](file:///Users/macminim4/Projects/digital-inventory-with-pos/app/Http/Controllers/API/SaleReturnAPIController.php) | `destroy()`, `markAsPaid()` | `C2-B3-01`, `C2-B3-02`, `D1`, `D4`, `S1`: `destroy()` locks parent `Sale` first, reverses stock ONLY when `status === SaleReturn::RECEIVED`. `markAsPaid()` uses `SaleReturn::whereKey($id)->lockForUpdate()->firstOrFail()`, sets `payment_status = SaleReturn::PAID` and `paid_amount = grand_total` without touching `status` or stock, and returns proper `404` on missing/cross-tenant IDs. |
| [PurchaseReturnAPIController.php](file:///Users/macminim4/Projects/digital-inventory-with-pos/app/Http/Controllers/API/PurchaseReturnAPIController.php) | `destroy()` | `C2-B3-01`, `D1`, `D2`, `S1`: Locks eligible `Purchase` rows in ascending ID order first, locks `PurchaseReturn`, and reverses stock ONLY when `status === PurchaseReturn::COMPLETED`. |
| [SaleReturnRepository.php](file:///Users/macminim4/Projects/digital-inventory-with-pos/app/Repositories/SaleReturnRepository.php) | `storeSaleReturn()`, `dispatchSaleReturnNotificationsAfterCommit()`, `prepareAndValidateSaleReturn()`, `calculationSaleReturnItems()`, `updateSaleReturn()`, `updateItem()`, `applyServerComputedSaleReturnUpdate()`, `updateSaleReturnCalculation()` | `C2-B3-01`, `C2-B3-04`, `C2-B3-05`, `C2-B3-06`, `C2-B3-08`, `D1`, `D3`, `S1`–`S6`: Added full status lifecycle & quota reservation, post-commit Mail/SMS dispatch (`try/catch Throwable`, `5s` timeout), unit parity + parent unit validation, pricing/discount/tax allocation enforcement, server-side totals, new item creation (`sale_return_item_id = null`) on edit, parent immutability, deterministic `lockStockRows()`, and payment preservation. |
| [PurchaseReturnRepository.php](file:///Users/macminim4/Projects/digital-inventory-with-pos/app/Repositories/PurchaseReturnRepository.php) | `prepareAndValidatePurchaseReturn()`, `storePurchaseReturn()`, `calculationPurchaseReturnItems()`, `updatePurchaseReturn()`, `updateItem()`, `applyServerComputedPurchaseReturnUpdate()`, `updatePurchaseReturnCalculation()` | `C2-B3-01`, `C2-B3-05`, `C2-B3-06`, `C2-B3-08`, `C2-B3-09`, `D1`, `D2`, `D3`, `S1`–`S6`: Added shared linked+unlinked supplier/warehouse cumulative quota under sorted `Purchase` locks, status lifecycle & `PENDING` quota reservation, unit parity + original unit enforcement, cost/discount/tax caps, deterministic `lockStockRows()`, parent immutability, and partial `received_amount` preservation. |
| [PhaseC2Batch3ReturnsIntegrityTest.php](file:///Users/macminim4/Projects/digital-inventory-with-pos/tests/Feature/PhaseC2Batch3ReturnsIntegrityTest.php) *(New)* | `7` comprehensive feature test methods | Covers all 25 required backend scenarios from Section 5 of the authorization. |

---

## 2. Exact Behavior Changes

1. **Pending Return Lifecycle (`D1`, `C2-B3-01`):**
   - `PENDING (2)` Sale Returns (`SaleReturn::PENDING`) and Purchase Returns (`PurchaseReturn::PENDING`) create zero `ManageStock` / `StockMovement` changes on create and delete while still reserving returnable quantity in cumulative quota checks.
   - `PENDING → RECEIVED/COMPLETED (1)` applies stock movements once via `StockMovementService`; `RECEIVED/COMPLETED (1) → PENDING (2)` reverses movements once (`sale_return_status_reversal` / `purchase_return_status_reversal`).
   - Repeating updates with unchanged status and item quantities generates zero duplicate movements.
   - Reducing or deleting a `PENDING` return updates/removes its `SaleReturnItem` / `PurchaseReturnItem` rows, immediately releasing reserved quota.
2. **Sale Return `markAsPaid()` (`D4`, `C2-B3-02`):**
   - Route `GET /api/sales-return/paid/{id}` and response `{success: true, message: "Mark as paid successfully"}` preserved.
   - Now acquires `SaleReturn::whereKey($id)->lockForUpdate()->firstOrFail()` inside a DB transaction (enforcing active tenant scope with `404` on missing/foreign-tenant IDs), updates `payment_status = SaleReturn::PAID (1)` and `paid_amount = grand_total`, and never modifies inventory `status` or stock.
   - **Future API Design Consideration:** Changing `GET /api/sales-return/paid/{id}` to `POST` or `PATCH` was intentionally deferred per `D4` to preserve existing route compatibility.
3. **Parent `Sale` / `Purchase` Deletion Guard & Lock Order (`C2-B3-03`, `S1`):**
   - Global lock order enforced consistently:
     - **Sales & Sale Returns:** `Sale` (`lockForUpdate()`) → `SaleReturn` (`orderBy('id')->lockForUpdate()`) → `ManageStock` (`lockStockRows()` sorted by `(warehouse_id, product_id)`).
     - **Purchases & Purchase Returns:** Eligible `Purchase`s (`orderBy('id')->lockForUpdate()`) → `PurchaseReturn` (`orderBy('id')->lockForUpdate()`) → `ManageStock` (`lockStockRows()`).
   - Deleting a `Sale` with any `SaleReturn` or a `Purchase` with any linked `PurchaseReturn` returns HTTP `422`.
4. **Notification Safety (`C2-B3-04`):**
   - `SaleReturnRepository::storeSaleReturn()` commits the DB transaction first, then executes Mail/SMS dispatch in `dispatchSaleReturnNotificationsAfterCommit()` wrapped in `try/catch (\Throwable)` logging a warning with Guzzle `timeout => 5` / `connect_timeout => 5`.
5. **Unit & Tenant Consistency (`C2-B3-05`, `S4`):**
   - Both return paths resolve products inside the active tenant scope, call `StockMovementService::assertSupportedUnitParity()`, and reject submitted return units that differ from the original `SaleItem`/`PurchaseItem` raw unit ID.
6. **Return Update & Payment Integrity (`C2-B3-06`, `D4`):**
   - `SaleReturnRepository::updateSaleReturn()` now creates newly added items (`sale_return_item_id = null`) and adjusts stock symmetrically when status is `RECEIVED`.
   - Updating a return validates item ownership strictly against the parent return, blocks changing `product_id` on an existing item row, blocks changing `sale_id`/`purchase_id`/`customer_id`/`supplier_id`/`warehouse_id` away from the parent, and pre-locks all old+incoming `(warehouse_id, product_id)` stock rows via `lockStockRows()`.
   - `updateSaleReturnCalculation()` and `updatePurchaseReturnCalculation()` preserve existing `received_amount` / `paid_amount` / `payment_status` on unrelated updates when `payment_status != PAID`.
7. **Return Pricing & Financial Bounds (`D3`, `C2-B3-08`, `S2`):**
   - Server-side validation rejects `product_price < 0`, `product_price > original SaleItem.product_price`, `product_cost < 0`, `product_cost > original PurchaseItem.product_cost`.
   - Server recomputes all line `discount_amount`, `tax_amount`, `sub_total`, and order `tax_amount`, `grand_total` (client-submitted totals are never authoritative).
   - Per-line and cumulative line `sub_total` caps ensure line-level discounts cannot be stripped to inflate refunds; pro-rata order net-merchandise+tax and cumulative `grand_total` caps ensure order-level discounts/taxes are respected.
8. **Shared Linked & Unlinked Purchase Return Quota (`D2`, `C2-B3-09`):**
   - Standalone `purchase_id = null` returns remain fully supported and now lock all matching `RECEIVED` purchases for `(supplier_id, warehouse_id)` in ascending `id` order alongside linked returns, enforcing one shared cumulative `(supplier_id, warehouse_id, product_id)` ceiling and excluding the current return on edit.

---

## 3. Verification Results

### A. PHP Syntax Lint (`php -l`)
All **13 / 13** created/modified PHP files passed with **0 syntax errors**.

### B. Automated PHPUnit Results (Isolated Disposable Database `stockmate_c2b3_isolated`)
- **Targeted Batch 3A Suite (`tests/Feature/PhaseC2Batch3ReturnsIntegrityTest.php`):**
  - **`7 / 7` tests PASSED, `133` assertions (`1.034s`, `0` failures, `0` errors, `0` skipped)**.
  - Directly verified all 25 test scenarios from Section 5 of the authorization.
- **Full Isolated PHPUnit Suite (`./vendor/bin/phpunit`):**
  - **`137 / 137` tests PASSED, `1,304` assertions (`8.185s`, `0` failures, `0` errors, `0` skipped)**.
  - Preserved full `130 / 130` (`1,171` assertions) C1 + C2 Batch 1–2 baseline (`130 + 7 = 137`, `1,171 + 133 = 1,304`).

### C. Real Multi-Process InnoDB Concurrency Tests (Disposable DB `stockmate_c2b3_isolated`)
Executed simultaneous barrier-synchronized PHP worker OS processes holding independent MySQL connections against `stockmate_c2b3_isolated`:

| Race Scenario | Worker A | Worker B | Post-Race Database Invariant Verified |
|---|---|---|---|
| **Race 1:** Overlapping Sale Returns (`qty=3` + `qty=3` vs sold `5`) | `sr_a` -> `422` | `sr_b` -> `201` | Cumulative returned qty = `3` (`<= 5`), stock exact (`+3`), zero over-return |
| **Race 2:** Mixed Linked (`purchase_id=P1, qty=4`) + Standalone Unlinked (`purchase_id=null, qty=8`) vs total received `10` | `pr_linked` -> `201` | `pr_unlinked` -> `422` | Shared supplier/warehouse quota enforced (`prQty = 4 <= 10`), zero over-return |
| **Race 3:** Parent `Sale` deletion vs concurrent `SaleReturn` create | `del_sale2` -> `200` | `ret_sale2` -> `422` | Sale deleted (`s2Exists = false`), `0` orphan returns (`sr2Count = 0`), stock reversed cleanly (`+5`) |
| **Race 4:** Parent `Purchase` deletion vs concurrent `PurchaseReturn` create | `del_purch2` -> `200` | `ret_purch2` -> `422` | Purchase deleted (`p2Exists = false`), `0` orphan returns (`pr2Count = 0`), stock reversed cleanly (`-5`) |

Final stock across all 4 concurrent races equaled exact ledger expectation (`finalStock = 49`).

### D. Stock Movement & Direct `ManageStock` Mutation Audit
- Verified via `grep` across all 12 changed application files: **zero** direct `ManageStock` writes (`ManageStock::create`, `ManageStock::update`, `manageStock()`, etc.) were introduced. All stock mutations and reversions route through `StockMovementService` (`increase`, `decrease`, `applyDelta`, `reverse`, `lockStockRows`).

### E. Original Database Parity & Disposable Cleanup
- **Before Sub-Batch 3A (`digital_inventory_pos`):** `sales_return=13`, `purchases_return=3`, `stock_movements=1855`, `stock_movements.id=3234` present (`1`), `manage_stocks(product_id=1369, warehouse_id=1)=54`.
- **After Sub-Batch 3A (`digital_inventory_pos`):** `sales_return=13`, `purchases_return=3`, `stock_movements=1855`, `stock_movements.id=3234` present (`1`), `manage_stocks(product_id=1369, warehouse_id=1)=54` — **100% unchanged**.
- **Disposable databases:** `stockmate_c2b3_isolated` dropped; `SHOW DATABASES LIKE 'stockmate_%'` returned **0 rows**.

---

## 4. Deviations, Deferred Items & Sub-Batch 3B Confirmation

- **Disposable Test Schema Note:** The local clone `stockmate_c2b3_isolated` required running the 2 pre-existing pending payment migrations (`2026_11_24_150000` and `2026_11_24_160000`) exclusively inside the disposable DB so pre-existing A36/A38 payment tests in the full PHPUnit suite could execute. **Zero** migrations were created, modified, or executed against `digital_inventory_pos`.
- **Deferred / Migration-Dependent Items (Not Executed in Sub-Batch 3A):**
  - `M1`: DB-level `ON DELETE RESTRICT` on `sales_return.sale_id`, `purchases_return.purchase_id`, and return item `product_id` FKs.
  - `M2`: `SoftDeletes` (`deleted_at`) on `sales`, `purchases`, `sales_return`, `purchases_return`.
  - `M3`: `DECIMAL(15,4)` column migration and DB `CHECK (quantity > 0)` constraints.
  - Changing `GET /api/sales-return/paid/{id}` to `POST`/`PATCH` (deferred per `D4`).
  - Full multi-unit conversion engine & dedicated return refund payment ledger.
- **Confirmation:** **Sub-Batch 3B (frontend return forms, Redux actions, Jest tests, production build) was NOT started.** Zero frontend files were modified. Stopping here for explicit review and approval.
