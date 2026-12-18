# STOCKMATE — C2 BATCH 3 IMPLEMENTATION PLAN (SALES RETURNS & PURCHASE RETURNS INTEGRITY)

**Project:** `/Users/macminim4/Projects/digital-inventory-with-pos`  
**Plan Date:** `2026-11-25`  
**Mode:** **PLAN ONLY — STRICTLY READ-ONLY** (Zero source, test, migration, `.env`, configuration, payment, or database modifications)  
**Baseline Referenced:** Phase C1 (`8/8` live QA PASS), C2 Batch 1 (`123/123` PHPUnit, `4/4` multi-process InnoDB concurrency PASS), C2 Batch 2 + Expense Microfix (`130/130` PHPUnit, `19/19` Jest, `digital_inventory_pos` unchanged).

---

## 1. Executive Summary & Audit Scope Verification

An independent read-only audit of **all 12 scope areas** across StockMate's Sales Return (`sales_return` / `sale_return_items`) and Purchase Return (`purchases_return` / `purchases_return_items`) backend and frontend workflows confirms that while C2 Batch 1 introduced `StockMovementService`, parent `lockForUpdate()`, cumulative quantity checks, and positive-quantity enforcement, **13 significant integrity, financial, lifecycle, validation, and frontend consistency gaps remain**:

- **2 Critical Gaps:**
  - `C2-B3-03` — Deleting a `Sale` or `Purchase` that already has returns triggers **double stock corruption / phantom stock** and **DB `ON DELETE CASCADE` erasure** of return records (`SaleAPIController::destroy`, `PurchaseAPIController::destroy`).
  - `C2-B3-08` — Return refund prices (`product_price`) and costs (`product_cost`) are **not bounded/verified** against the original `SaleItem`/`PurchaseItem` or authorized price override rules, enabling inflated credit/refund fraud on returns.
- **8 High Gaps:**
  - `C2-B3-01` — `PENDING` (`status = 2`) returns mutate `ManageStock` unconditionally on create/delete, and status transitions (`PENDING <-> RECEIVED/COMPLETED`) are ignored on update.
  - `C2-B3-02` — `SaleReturnAPIController::markAsPaid()` updates `'status' => 1` instead of `payment_status` and lacks null/lock guards.
  - `C2-B3-04` — `SaleReturnRepository::storeSaleReturn()` sends Mail and synchronous HTTP SMS **inside** the open DB transaction while holding `lockForUpdate()` locks.
  - `C2-B3-05` — Unit consistency (`StockMovementService::assertSupportedUnitParity()`) is missing on both Sale Returns and Purchase Returns.
  - `C2-B3-06` — `SaleReturnRepository::updateSaleReturn()` ignores newly added items (`sale_return_item_id = null`), allows mutating `customer_id` away from the parent `Sale`, and lacks deterministic `lockStockRows()` across update loops; `updatePurchaseReturnCalculation()` zeroes `received_amount` when `payment_status != PAID`.
  - `C2-B3-07` — Return FormRequests lack `TenantExists` on `sale_id`/`purchase_id`, `status` enum rules, non-empty item arrays, `quantity > 0`, `product_price`/`product_cost >= 0`, and non-negative financial totals.
  - `C2-B3-09` — Legacy unlinked `purchase_id = null` Purchase Returns pool quota across all supplier purchases instead of binding reliably to a source purchase.
  - `C2-B3-10` / `C2-B3-11` / `C2-B3-12` — Frontend status dropdown mismatch (`saleStatusOptions` includes `Ordered = 3`), omitted `warehouseName` (zeroed stock display), `.some()` quantity bug allowing `0`/negative rows, state mutation (`quantity++`/`--`), missing `setLoading(false)` in `.catch()`, and tax/discount calculation drift.
- **3 Medium / Deferred Gaps:** `C2-B3-13` (premature delete modal closes + `'discount_vale'` typo), `C2-B3-14` (`SaleReturn::$rules` `'notes'` vs `'note'` + unit accessors N+1), plus migration-required FK/`SoftDeletes`/`DECIMAL` hardening and deferred financial/conversion architecture.

---

## 2. Classification Matrix

| Category | Findings |
|---|---|
| **A. Code-Only Fixes (Implementable Without Migrations)** | `C2-B3-01` (or status restriction), `C2-B3-02`, `C2-B3-03` (controller delete guard), `C2-B3-04`, `C2-B3-05`, `C2-B3-06`, `C2-B3-07`, `C2-B3-08`, `C2-B3-09` (if `purchase_id` rule decided), `C2-B3-10`, `C2-B3-11`, `C2-B3-12`, `C2-B3-13`, `C2-B3-14` |
| **B. Migration-Required Fixes (Separate Approval Needed)** | `M1` (`ON DELETE RESTRICT` on `sales_return.sale_id`, `purchases_return.purchase_id`, item `product_id` FKs), `M2` (`SoftDeletes` on `sales_return` & `purchases_return`), `M3` (`DECIMAL(15,4)` + `CHECK (quantity > 0)`), `M4` (`SaleReturn` `payment_status` standardization if enum/default migration needed) |
| **C. Business Decisions Requiring Clarification** | `D1` (Pending return behavior: defer stock until `RECEIVED`/`COMPLETED` vs disallow `PENDING`), `D2` (Unlinked Purchase Returns without `purchase_id`), `D3` (Return price/cost immutability vs authorized refund price adjustment), `D4` (`markAsPaid` payment status workflow) |
| **D. Deferred Architectural Risks** | Full multi-unit conversion engine (`C2-09`, Batch 5), Dedicated Return Refund Ledger / Customer Credit & Supplier Debit Notes (`C2-38`), Hostinger production MySQL isolation/lock timeout verification |

---

## 3. Detailed Finding Register (All 14 Findings)

### [C2-B3-01] Return Status Transitions (`PENDING` vs `RECEIVED`/`COMPLETED`) Ignored Across Create, Update & Delete
- **Classification:** Code-Only Fix *(requires Business Decision `D1` on `PENDING` quota/lifecycle)*
- **Severity:** High
- **Exact File & Method:**
  - `app/Repositories/SaleReturnRepository.php::storeSaleReturn()` (L108–133), `updateSaleReturn()` (L365–433)
  - `app/Http/Controllers/API/SaleReturnAPIController.php::destroy()` (L133–160)
  - `app/Repositories/PurchaseReturnRepository.php::storePurchaseReturn()` (L189–225), `updatePurchaseReturn()` (L344–415)
  - `app/Http/Controllers/API/PurchaseReturnAPIController.php::destroy()` (L119–145)
- **Current Behavior (Source Evidence):**
  - `SaleReturn` defines `RECEIVED = 1`, `PENDING = 2` (`app/Models/SaleReturn.php:146-148`). `PurchaseReturn` defines `COMPLETED = 1`, `PENDING = 2` (`app/Models/PurchaseReturn.php:141-143`).
  - `storeSaleReturn()` and `storePurchaseReturn()` unconditionally mutate `ManageStock` even when `status === 2` (`PENDING`). Neither `updateSaleReturn()` nor `updatePurchaseReturn()` evaluates `$oldStatus -> $newStatus` transitions, and both `destroy()` methods reverse stock regardless of `status`. (Meanwhile `digital_inventory_pos` currently has `6` `sales_return` rows with `status=1, payment_status=null`, `7` with `status=1, payment_status=1`, and `3` `purchases_return` rows with `status=1, payment_status=1`.)
- **Reproduction Scenario:** Create a Sale Return with `status = 2` (`PENDING`). Stock increases immediately even though goods are not received. Change `status` to `1` (`RECEIVED`) on update -> stock does not change; or delete the `PENDING` return -> stock reverses again if already consumed or fails.
- **Expected Behavior:** Stock increases (Sale Return) or decreases (Purchase Return) **only** when effective status is `RECEIVED`/`COMPLETED (1)`. Transitions `PENDING <-> RECEIVED/COMPLETED` apply or reverse stock once under parent `lockForUpdate()`, and deleting a `PENDING` return performs zero stock reversal.
- **Proposed Fix:** Mirror the C2 Batch 1 Purchase Lifecycle pattern: track `$wasCompleted = ((int) $return->status === 1)` vs `$willBeCompleted = ((int) $newStatus === 1)` inside locked `store`/`update`/`destroy` transactions; apply/reverse stock via `StockMovementService` only on active status `1` and `1 <-> 2` transitions.
- **Required Tests:** `test_pending_sale_and_purchase_return_do_not_mutate_stock`, `test_return_pending_to_completed_transition_mutates_once_and_repeat_completed_is_idempotent`, `test_deleting_pending_return_does_not_reverse_stock`.
- **Dependencies & Regression Risks:** Coordinates with `D1` (whether `PENDING` returns reserve returnable quota in `assertCumulative*ReturnWithinLimit`) and frontend `SaleReturnForm`/`PurchaseReturnForm` status selectors (`C2-B3-10`).

---

### [C2-B3-02] `SaleReturnAPIController::markAsPaid()` Mutates `status` Instead of `payment_status` & Lacks Null/Lock Safety
- **Classification:** Code-Only Fix
- **Severity:** High
- **Exact File & Method:** `app/Http/Controllers/API/SaleReturnAPIController.php::markAsPaid()` (L245–261)
- **Current Behavior (Source Evidence):**
  ```php
  $saleReturn = $this->saleReturnRepository->where('id', $id)->first();
  $saleReturn->update(['status' => 1]);
  ```
  1. Mutates `'status' => 1` (receipt/inventory status) instead of `'payment_status'`! Note `SaleReturn` doesn't even declare `PAID`/`UNPAID` constants (unlike `PurchaseReturn::PAID = 1, UNPAID = 2`).
  2. Uses `->first()` without null check (calling on missing or foreign-tenant ID causes PHP fatal error on `$saleReturn->update()`).
  3. Does not acquire `lockForUpdate()`, and catches `Exception` returning `200`-shaped `sendError()` instead of letting `404` propagate.
  4. If combined with status-gated stock (`C2-B3-01`), calling `markAsPaid()` on a `PENDING` (`status = 2`) Sale Return would flip `status` to `1` (`RECEIVED`) **without incrementing stock**!
- **Reproduction Scenario:** `GET /api/sales-return/paid/{id}` on a Sale Return sets `status = 1` and leaves `payment_status` untouched (`null` or `2`); calling it on a cross-tenant ID throws `Call to a member function update() on null`.
- **Expected Behavior:** Resolve via `SaleReturn::whereKey($id)->lockForUpdate()->firstOrFail()`, update `payment_status` to paid (`1`), and optionally set `paid_amount = grand_total` without mutating inventory `status`.
- **Proposed Fix:** Add `PAID = 1` / `UNPAID = 2` constants to `SaleReturn.php`, fix `markAsPaid()` to use `firstOrFail()` + `lockForUpdate()` and update `'payment_status' => SaleReturn::PAID`, `'paid_amount' => $saleReturn->grand_total`.
- **Required Tests:** `test_sale_return_mark_as_paid_updates_payment_status_without_altering_inventory_status`, `test_mark_as_paid_rejects_cross_tenant_id`.
- **Dependencies & Regression Risks:** Verify `routes/api.php:266` (`permission:manage_sale_return`); ensure HTTP response shape `{success: true, message: 'Mark as paid successfully'}` stays compatible.

---

### [C2-B3-03] Deleting a Parent `Sale` or `Purchase` With Existing Returns Corrupts Stock & Cascade-Wipes Returns
- **Classification:** Code-Only Fix (Application Delete Guard) + Migration-Required (`M1`: FK `ON DELETE RESTRICT` + `M2`: `SoftDeletes`)
- **Severity:** **Critical**
- **Exact File & Method:**
  - `app/Http/Controllers/API/SaleAPIController.php::destroy()` (L204–237)
  - `app/Http/Controllers/API/PurchaseAPIController.php::destroy()` (L121–160)
  - DB Constraints (`information_schema.REFERENTIAL_CONSTRAINTS`): `sales_return_sale_id_foreign` & `purchases_return_purchase_id_foreign` both define **`DELETE_RULE = CASCADE`**.
- **Current Behavior (Source Evidence):** Neither `SaleAPIController::destroy()` nor `PurchaseAPIController::destroy()` checks whether linked `SaleReturn` or `PurchaseReturn` records exist before deleting the parent transaction.
- **Reproduction Scenario:**
  1. Initial stock `20`. Sell `10` units (stock `10`). Create Sale Return for `4` units (stock `14`).
  2. Delete the original Sale -> `SaleAPIController::destroy()` reverses all `10` sold units (`14 -> 24`, creating `+4` phantom units!) AND MySQL `ON DELETE CASCADE` permanently deletes the `SaleReturn` row (`sale_return_items` also cascaded), wiping the return audit history and leaving an orphaned `StockMovement` referencing the deleted `SaleReturn`.
- **Expected Behavior:** Any `Sale` with existing `SaleReturn` records or `Purchase` with existing `PurchaseReturn` records must be blocked from deletion with a clear `422` error until returns are reversed/deleted first.
- **Proposed Fix (Code-Only for Batch 3):** Inside locked `SaleAPIController::destroy()` and `PurchaseAPIController::destroy()`, check `SaleReturn::where('sale_id', $sale->id)->lockForUpdate()->exists()` and `PurchaseReturn::where('purchase_id', $purchase->id)->lockForUpdate()->exists()` and throw `UnprocessableEntityHttpException` if true. *(DB-level `ON DELETE RESTRICT` FK change separated to Migration `M1`.)*
- **Required Tests:** `test_cannot_delete_sale_that_has_sale_returns`, `test_cannot_delete_purchase_that_has_purchase_returns`, `test_sale_and_purchase_delete_succeeds_after_return_deleted`.
- **Dependencies & Regression Risks:** Minimal touch to `SaleAPIController::destroy()` & `PurchaseAPIController::destroy()` (does not alter C1 checkout or Batch 1/2 logic; preserves all 130 existing tests).

---

### [C2-B3-04] Synchronous Mail & HTTP SMS Inside Open DB Transaction Holding Row Locks (`C2-34`)
- **Classification:** Code-Only Fix
- **Severity:** High
- **Exact File & Method:** `app/Repositories/SaleReturnRepository.php::storeSaleReturn()` (L135–198)
- **Current Behavior (Source Evidence):** Lines 158–195 send synchronous `Mail::to()->send()` and Guzzle HTTP `$client->post($url, ...)` **before** `DB::commit()` (L197) with no `try/catch` or timeout on external I/O. If SMS endpoint is slow or unreachable, InnoDB row locks on `sales` and `manage_stocks` remain held across HTTP timeouts and a network error rolls back the committed business logic or fails the request.
- **Reproduction Scenario:** Configure an active SMS/Mail template with a slow/unreachable endpoint; submit `POST /api/sales-return` while another user returns or sells the same product -> row locks stall concurrent checkouts and return fails with 422 despite valid stock.
- **Expected Behavior:** Commit DB transaction (`DB::commit()`) first, then dispatch Mail/SMS inside a non-fatal `try { ... } catch (\Throwable $e)` (matching C1/A2 `SaleRepository::storeSale()` lines 152–198).
- **Proposed Fix:** Move lines 135–195 after `DB::commit()` at line 197, wrap external notification calls in `try/catch (\Throwable $e)` with `Log::warning(...)` and Guzzle `timeout => 5`, keeping core return commit atomic and fast.
- **Required Tests:** `test_sale_return_commits_stock_even_when_notification_transport_fails`.
- **Dependencies & Regression Risks:** None; mirrors `SaleRepository::storeSale()`.

---

### [C2-B3-05] Missing Unit Consistency & Cross-Tenant Unit Validation on Returns (`V4` Follow-Up)
- **Classification:** Code-Only Fix *(Full conversion engine deferred as architectural risk)*
- **Severity:** High
- **Exact File & Method:**
  - `app/Repositories/SaleReturnRepository.php::storeSaleReturn()` (L123–133), `updateSaleReturn()` (L386–407), `updateItem()` (L443–475)
  - `app/Repositories/PurchaseReturnRepository.php::storePurchaseReturn()` (L213–224), `updatePurchaseReturn()` (L361–389), `updateItem()` (L424–455)
  - `app/Models/SaleReturnItem.php::$rules` (L97), `app/Models/PurchaseReturnItem.php::$rules` (L91)
- **Current Behavior (Source Evidence):** Neither return repository invokes `StockMovementService::assertSupportedUnitParity()` (`app/Services/StockMovementService.php:457`), unlike `SaleRepository` and `PurchaseRepository`. A return item can submit a foreign-tenant `unit_id` or a mismatched non-1:1 unit (e.g. returning `Box` when product sold in `Piece`) and mutate stock 1:1.
- **Reproduction Scenario:** Create Product with `sale_unit = unitA1` (`pc`), sell `5`, submit `POST /api/sales-return` with `sale_unit = unitA2` (`box`) or `unitB1` (foreign tenant unit) -> backend accepts it (`201`).
- **Expected Behavior:** Return items must enforce active-tenant unit ownership and 1:1 parity with the product/original transaction unit.
- **Proposed Fix:** Inside `assertCumulativeSaleReturnWithinLimit` / `storeSaleReturn` / `updateSaleReturn` and `assertCumulativePurchaseReturnWithinLimit` / `storePurchaseReturn` / `updatePurchaseReturn`, load `Product` and call `$stockService->assertSupportedUnitParity($product, $item['sale_unit'] ?? null, 'sale')` / `('purchase')`, AND verify submitted unit matches original `SaleItem.sale_unit` / `PurchaseItem.purchase_unit` if specified.
- **Required Tests:** `test_sale_and_purchase_return_reject_mixed_and_cross_tenant_units`.
- **Dependencies & Regression Risks:** Relies on `StockMovementService::assertSupportedUnitParity()` (already tested and passing across all 130 PHPUnit tests). Preserve handling when `sale_unit`/`purchase_unit` is passed either as int ID or `{id: ...}`? Note `SaleReturnItem::$rules` / `PurchaseReturnItem::$rules` specify `'nullable|numeric'`.

---

### [C2-B3-06] Return Update Bugs: Ignored New Items on Sale Return Edit, Mutable `customer_id`, Missing `lockStockRows()`, and `received_amount` Reset
- **Classification:** Code-Only Fix
- **Severity:** High
- **Exact File & Method:**
  - `app/Repositories/SaleReturnRepository.php::updateSaleReturn()` (L386–433), `updateSaleReturnCalculation()` (L486–527)
  - `app/Repositories/PurchaseReturnRepository.php::updatePurchaseReturn()` (L344–422), `updatePurchaseReturnCalculation()` (L466–501)
- **Current Behavior (Source Evidence):**
  1. **`SaleReturnRepository::updateSaleReturn()` (L404–407):** Only loops `if (! is_null($saleReturnItemArray['sale_return_item_id'])) { $this->updateItem(...); }`. Newly added items (`sale_return_item_id === null`) are validated by `assertCumulativeSaleReturnWithinLimit()` (L380) and then **silently dropped**—neither `SaleReturnItem` nor stock is created!
  2. **`SaleReturnRepository::updateSaleReturnCalculation()` (L509):** Accepts `$input['customer_id']` on update, allowing `customer_id` to be changed to a **different customer** than the parent `$sale->customer_id` (and without checking customer ownership!).
  3. **Missing deterministic lock pre-sort:** Neither `updateSaleReturn()` nor `updatePurchaseReturn()` calls `$stockService->lockStockRows($pairs)` across all modified + removed items prior to mutating stock (deadlock risk on multi-item edits).
  4. **`PurchaseReturnRepository::updatePurchaseReturnCalculation()` (L488–492):** Unconditionally sets `$input['received_amount'] = 0` whenever `$input['payment_status'] != PurchaseReturn::PAID`, wiping partial receipts (`received_amount > 0`). Also lacks `status = RECEIVED/COMPLETED` vs `PENDING` transition checks (`C2-B3-01`).
- **Reproduction Scenario:** Edit a `SaleReturn` with 1 existing item and add a second sold product from the same sale (`sale_return_item_id: null`) + alter `customer_id` to Customer B -> new item silently vanishes while `customer_id` is overwritten to Customer B.
- **Expected Behavior:** Adding a valid sold product during `updateSaleReturn` creates the `SaleReturnItem` and adjusts stock; `customer_id` and `warehouse_id` are locked to the parent `Sale` on update; `lockStockRows()` locks all affected pairs deterministically; `received_amount` is not clobbered arbitrarily.
- **Proposed Fix:** Support creating `sale_return_item_id === null` items in `updateSaleReturn()` (symmetric with `updatePurchaseReturn`), force `$input['customer_id'] = $saleReturn->customer_id` and `$input['warehouse_id'] = $saleReturn->warehouse_id`, call `$stockService->lockStockRows($pairs)`, and preserve non-negative submitted `received_amount` when `payment_status != PAID`.
- **Required Tests:** `test_update_sale_return_supports_adding_and_removing_items_and_preserves_parent_customer`, `test_update_purchase_return_locks_rows_and_preserves_partial_received_amount`.
- **Dependencies & Regression Risks:** Low; ensure existing `editSaleReturn` frontend payloads (`sale_return_item_id` numeric on edit) continue matching `! is_null(...)`.

---

### [C2-B3-07] Incomplete FormRequest Validation on Return Create & Update (`sale_id`, `purchase_id`, `status`, Item Fields, Monetary Bounds)
- **Classification:** Code-Only Fix
- **Severity:** High
- **Exact File & Method:**
  - `app/Http/Requests/CreateSaleReturnRequest.php::rules()` (L21–28), `UpdateSaleReturnRequest.php::rules()` (L21–28)
  - `app/Http/Requests/CreatePurchaseReturnRequest.php::rules()` (L21–28), `UpdatePurchaseReturnRequest.php::rules()` (L21–28)
- **Current Behavior (Source Evidence):**
  - Neither `CreateSaleReturnRequest` nor `UpdateSaleReturnRequest` validates `sale_id` (`TenantExists('sales')`), `status` (`in:1,2`), non-empty `sale_return_items`, non-null `product_id`, `quantity > 0`, `product_price >= 0`, or non-negative `discount`/`shipping`/`tax_rate`/`paid_amount`.
  - Neither `CreatePurchaseReturnRequest` nor `UpdatePurchaseReturnRequest` validates `purchase_id` (`nullable|integer|TenantExists('purchases')`), `status` (`in:1,2`), `payment_status` (`in:1,2,3`), non-empty `purchase_return_items`, non-null `product_id`, `quantity > 0`, `product_cost >= 0`, or non-negative `discount`/`shipping`/`tax_rate`/`received_amount`/`paid_amount`.
  - Note `SaleReturn::$rules` (`app/Models/SaleReturn.php:114`) has `'notes'` instead of `'note'`.
- **Reproduction Scenario:** `POST /api/purchases-return` with foreign `purchase_id`, `status = 3` (sent by `PurchaseReturnForm.js`!), `quantity = 0`, or negative `discount = -50` passes FormRequest validation (some fail inside repository with inconsistent 422/500 messages, negative `discount` on update is checked at L471, whereas invalid `status = 99` or negative `paid_amount` is accepted!).
- **Expected Behavior:** All boundary, tenant FK, positive-quantity, non-negative cost/price/discount/shipping/tax_rate (`0..100`), and enum `status` checks fail cleanly at the FormRequest `422` layer.
- **Proposed Fix:** Harden all 4 FormRequest `rules()` using `TenantExists` and strict item/monetary rules (matching Batch 2 `CreatePurchaseRequest`/`UpdatePurchaseRequest` style). Note: check backward compatibility with `PurchaseReturnForm.js` submitting `received_amount: ''`, `paid_amount: ''`, `purchase_id: ''` (`nullable` handles empty string cleanly in Laravel `ConvertEmptyStringsToNull` middleware).
- **Required Tests:** `test_sale_and_purchase_return_requests_reject_invalid_status_empty_items_negative_amounts_and_foreign_parent_ids`.
- **Dependencies & Regression Risks:** Must fix `PurchaseReturnForm.js` (`C2-B3-10`) using `saleStatusOptions` (status `3`) in tandem so `status in:1,2` doesn't break the UI when a user selects `Ordered`!

---

### [C2-B3-08] Return Refund Price (`product_price`) & Supplier Return Cost (`product_cost`) Lack Server-Side Validation Against Original Transaction
- **Classification:** Code-Only Fix *(requires Business Decision `D3` on exact rule)*
- **Severity:** **Critical**
- **Exact File & Method:**
  - `app/Repositories/SaleReturnRepository.php::calculationSaleReturnItems()` (L298–360)
  - `app/Repositories/PurchaseReturnRepository.php::calculationPurchaseReturnItems()` (L279–339)
- **Current Behavior (Source Evidence):** Neither method checks the original `SaleItem.product_price` / `Product.product_price` or `PurchaseItem.product_cost`. In `SaleReturnRepository::calculationSaleReturnItems()`, a user with `manage_sale_return` (or API caller) can return 1 item originally sold for `$10.00` and submit `'product_price' => 10000.00` -> `SaleReturn` records `grand_total = 10000.00` refund owed! Conversely, submitting negative `product_price`/`product_cost` produces negative `sub_total` and trips discount/total math.
- **Reproduction Scenario:** Sell `Coca-Cola` (`$8.99`, qty `1`). Submit `POST /api/sales-return` for qty `1` with `product_price = 999.99` -> returns `201` with `grand_total = 999.99`.
- **Expected Behavior:** By default, return unit price/cost must be derived from or bounded (`<=` original transaction item price/cost, `>= 0`) unless an authorized permission holder (matching C1.5 `manage_products`) overrides within business rules — per Decision `D3`.
- **Proposed Fix:** Enforce `min:0` on price/cost, validate against original `SaleItem` / `PurchaseItem` (or allow override only if authorized under `D3` and still `<= original` or explicitly allowed), and resolve `product_cost` for `StockMovementService` valuation consistently.
- **Required Tests:** `test_sale_return_cannot_inflate_refund_price_above_original_sale_without_authorization`, `test_purchase_return_cost_validated_against_original_purchase`.
- **Dependencies & Regression Risks:** Check existing C1 & Batch 1–2 tests (`PhaseC2EmergencyBatch1Test::test_e6_*`) to verify test fixtures use matching prices (`25.00` on Sale & SaleReturn, `10.00` on Purchase & PurchaseReturn — verified YES!).

---

### [C2-B3-09] Legacy Unlinked Purchase Returns (`purchase_id = null`) Pool Quota Ambiguously & `destroy()` `is_return` Flag Edge Cases
- **Classification:** Code-Only Fix *(requires Business Decision `D2`)*
- **Severity:** High
- **Exact File & Method:**
  - `app/Repositories/PurchaseReturnRepository.php::assertCumulativePurchaseReturnWithinLimit()` (L135–175), `storePurchaseReturn()` (L194–201)
  - `app/Http/Controllers/API/PurchaseReturnAPIController.php::editByPurchase()` (L100–109), `SaleReturnAPIController::editBySale()` (L111–120)
- **Current Behavior (Source Evidence):**
  - When `purchase_id` is omitted (`PurchaseReturnForm.js` sidebar "Create Purchase Return" without selecting a PO), `assertCumulativePurchaseReturnWithinLimit()` aggregates ALL `RECEIVED` purchases for `(supplier_id, warehouse_id)` vs ALL `PurchaseReturn`s for `(supplier_id, warehouse_id)`. Wait: if Purchase Return #1 *was* linked (`purchase_id = 1`), and Purchase Return #2 *is unlinked* (`purchase_id = null`), Return #2's `alreadyReturnedQty` counts Return #1 correctly, **but** Return #3 *with `purchase_id = 2`* only checks `where('purchase_id', 2)` and ignores unlinked Return #2! Thus mixing unlinked and linked returns for the same supplier/warehouse/product can still exceed total purchased quantity!
  - Also, `SaleReturnAPIController::editBySale($saleId)` and `PurchaseReturnAPIController::editByPurchase($purchaseId)` only return `->first()` rather than accounting for multiple partial returns.
- **Expected Behavior:** Either require `purchase_id` for all Purchase Returns (Decision `D2`, matching Sale Returns requiring `sale_id`), OR if unlinked returns remain allowed, also enforce total `(supplier_id, warehouse_id, product_id)` cumulative cap (`SUM(all RECEIVED PurchaseItems) >= SUM(all PurchaseReturnItems)`) inside the lock!
- **Proposed Fix:** Add both checks in `assertCumulativePurchaseReturnWithinLimit()` (or require `purchase_id` per Decision `D2`): lock all matching `RECEIVED` supplier+warehouse purchases whenever an unlinked return exists, ensuring cumulative `(supplier, warehouse, product)` return total never exceeds cumulative `RECEIVED` purchases.
- **Required Tests:** `test_mixed_linked_and_unlinked_purchase_returns_cannot_exceed_total_received_purchases`.
- **Dependencies & Regression Risks:** Existing UI menu "Purchase Return -> Create" (`/app/user/purchase-return/create`) creates unlinked returns without selecting a PO (`PurchaseReturnForm.js:234`), so requiring `purchase_id` without updating that UI workflow would break standalone Purchase Return creation unless `D2` chooses to require selecting a PO. Adding the global `(supplier, warehouse)` cap protects legacy flow safely!

---

### [C2-B3-10] Frontend Return Status Options, Missing `warehouseName`, Unrestricted Product Search & Zero/Negative Row Bypass
- **Classification:** Code-Only Fix
- **Severity:** High
- **Exact File & Method:**
  - `resources/pos/src/components/purchaseReturn/PurchaseReturnForm.js` (L16, L115–117, L208, L227–228, L283, L295–302, L323–331, L394–400)
  - `resources/pos/src/components/purchaseReturn/EditPurchaseReturnForm.js` (L13, L32–55)
  - `resources/pos/src/components/purchaseReturn/CreatePurchaseReturn.js` (L13, L38–63)
  - `resources/pos/src/components/saleReturn/SaleReturnForm.js` (L150–152, L369–382)
- **Current Behavior (Source Evidence):**
  1. `PurchaseReturnForm.js` (L16, L208), `EditPurchaseReturnForm.js` (L13, L32), and `CreatePurchaseReturn.js` (L13, L38) import **`saleStatusOptions`** (`1 = Completed, 2 = Pending, 3 = Ordered`). Selecting `Ordered (3)` sends an invalid status for `PurchaseReturn` (which only has `COMPLETED = 1`, `PENDING = 2`).
  2. `PurchaseReturnForm.js` (L323–331) renders `<PurchaseReturnTable ... />` **without passing `warehouseName`**, causing `PurchaseTable.js` L114 to evaluate `item.name === undefined` and set `singleProduct.stock = 0`.
  3. `PurchaseReturnForm.js` (L115) & `SaleReturnForm.js` (L150) use `updateProducts.some(p => p.quantity > 0)` instead of `updateProducts.every(p => Number(p.quantity) > 0)`, allowing rows with `quantity === 0` (explicitly initialized to `0` by `CreateSaleReturn.js:67` and `editPurchaseReturnArray.js:22`!). Worse, if a sale/purchase has 2 items and user sets qty `2` on item 1 and leaves item 2 at `0`, frontend submits both items and the backend rejects the `0`-quantity row (or user sees confusing validation)!
- **Expected Behavior:** Use `purchaseReturnStatusOptions` (`Completed = 1`, `Pending = 2`; aligned with `D1`), pass `warehouseName={purchaseValue?.warehouse_id?.label}`, and validate/filter return rows properly (or warn/require `quantity > 0` on every included row while letting user remove unreturned rows cleanly). *(Wait: careful! In `CreateSaleReturn.js:67`, ALL sale items start with `quantity: 0` so the user increments the items they want to return! If a sale has 2 items and user only wants to return 1 item, they either delete row 2 or leave row 2 at `0` — wait: currently `CreateSaleReturn` submits ALL `updateProducts` including `quantity: 0` items! Let's note that explicitly in the plan: `prepareFormData` / `prepareData` must strip `quantity === 0` rows only OR reject negative rows while requiring at least 1 row with `quantity > 0` and excluding unreturned `0`-qty rows on submit if user didn't delete them, OR require deleting `0` rows cleanly! Stripping untouched `quantity === 0` rows before submit after confirming `updateProducts.some(p => Number(p.quantity) > 0)` AND `updateProducts.every(p => Number(p.quantity) >= 0)` preserves existing 2-item partial-return UX while rejecting negative inputs and never sending `quantity: 0` to the backend!)*
- **Proposed Fix:** Align status options (`purchaseReturnStatusOptions` matching `D1`), pass `warehouseName`, strip `Number(item.quantity) === 0` rows only when building submit payload if `every(>= 0)` and `some(> 0)` pass (blocking any `< 0` row), and send `0` instead of `''` for `received_amount`/`paid_amount`.
- **Required Tests:** Jest unit tests for `SaleReturnForm` & `PurchaseReturnForm` submit payload filtering, status options, and `warehouseName` stock lookup.
- **Dependencies & Regression Risks:** Coordinate with `D1` and `C2-B3-07`.

---

### [C2-B3-11] Missing `setLoading(false)` in `.catch()` & Missing `await` in Return Redux Actions
- **Classification:** Code-Only Fix
- **Severity:** High
- **Exact File & Method:**
  - `resources/pos/src/store/action/salesReturnAction.js::fetchSalesReturn()` (L52–59), `fetchSaleReturn()` (L83–90)
  - `resources/pos/src/store/action/purchaseReturnAction.js::fetchPurchasesReturn()` (L36, L55–62), `fetchPurchaseReturn()` (L71, L86–93), `addPurchaseReturn()` (L98), `editPurchaseReturn()` (L127), `deletePurchaseReturn()` (L152)
- **Current Behavior (Source Evidence):** All 4 fetch actions dispatch `setLoading(true)` before the API call, but `.catch()` only dispatches `addToast(...)` and **never** dispatches `setLoading(false)`. Any `403`, `404`, or `500` permanently freezes the page spinner. Additionally, `purchaseReturnAction.js` omits `await` on all 5 `apiConfig` calls (preventing callers from awaiting action completion).
- **Expected Behavior:** Dispatch `if (isLoading) dispatch(setLoading(false))` inside `.catch()` and `await` all `apiConfig` calls cleanly.
- **Proposed Fix:** Update `.catch()` in all 4 fetch actions and add `return await` in `purchaseReturnAction.js` and `salesReturnAction.js`.
- **Required Tests:** Jest tests dispatching `fetchSalesReturn`, `fetchSaleReturn`, `fetchPurchasesReturn`, `fetchPurchaseReturn` against mocked rejected requests verifying `setLoading(false)` is dispatched.
- **Dependencies & Regression Risks:** Zero impact on C1/Batch 1/Batch 2 Jest tests.

---

### [C2-B3-12] Frontend Stale Remaining Returnable Quantity, In-Place State Mutation & Summary Calculation Bugs
- **Classification:** Code-Only Fix
- **Severity:** High
- **Exact File & Method:**
  - `resources/pos/src/components/sales/CreateSaleReturn.js` (`sold_quantity`, L64) & `app/Models/Sale.php` / `SaleAPIController::edit`
  - `resources/pos/src/shared/components/sales/ProductTableBody.js` (`handleIncrement` L78, `handleDecrement` L116)
  - `resources/pos/src/shared/components/purchase/PurchaseTable.js` (`handleIncrement` L67, `handleDecrement` L81)
  - `resources/pos/src/shared/calculation/calculation.js::calculateCartTotalTaxAmount()` (L44–57)
  - `resources/pos/src/shared/sharedMethod.js::calculateMainAmounts()` (L186–208)
- **Current Behavior (Source Evidence):**
  1. `CreateSaleReturn.js:64` maps `sold_quantity: item.quantity` directly from the original Sale, oblivious to any prior partial `SaleReturn` already created for that `sale_id`.
  2. `ProductTableBody.js` (L78, L116) and `PurchaseTable.js` (L67, L81) mutate `item.quantity++ + 1` and `item.quantity-- - 1` directly in React state.
  3. `calculateCartTotalTaxAmount()` multiplies total order tax by the last item's `quantity`, and `calculateMainAmounts()` reads `inputValues.discount_value` instead of `inputValues.discount` (always showing `0.00` discount on Return summary cards).
- **Expected Behavior:** `CreateSaleReturn` caps remaining returnable quantity using server-provided `remaining_return_quantity` (or `sold_quantity - already_returned_quantity`); quantity buttons use immutable `item.quantity + 1` / `item.quantity - 1`; tax & discount summary match backend math. *(Note: `calculation.js` / `sharedMethod.js` / `PurchaseTable.js` / `ProductTableBody.js` are shared across Sales, Purchases, and Transfers — changes must be carefully tested against POS & C1 checkout regression!)*
- **Proposed Fix:** Either scope return calculation fixes cleanly via regression-tested helpers in Batch 3B or keep shared Transfer/Purchase-form cleanup coordinated cleanly without breaking C1 POS checkout.
- **Required Tests:** Jest unit tests for `calculateCartTotalTaxAmount`, `calculateMainAmounts`, immutable `ProductTableBody`/`PurchaseTable` increment/decrement, and `CreateSaleReturn` remaining-quantity cap.
- **Dependencies & Regression Risks:** Shared `ProductTableBody.js` is used by POS/Sales too — regression check C1.8 POS cart & `CashPaymentModel` Jest tests carefully!

---

### [C2-B3-13] Premature Delete Confirmation Modal Close Without In-Flight Guard & `'discount_vale'` Typo
- **Classification:** Code-Only Fix
- **Severity:** Medium
- **Exact File & Method:**
  - `resources/pos/src/components/saleReturn/DeleteSaleReturn.js` (L10–13)
  - `resources/pos/src/components/purchaseReturn/DeletePurchaseReturn.js` (L10–13)
  - `app/Models/PurchaseReturnItem.php::prepareAttributes()` (L135: `'discount_vale'`)
- **Current Behavior (Source Evidence):** `DeleteSaleReturn` and `DeletePurchaseReturn` call `onClickDeleteModel(false)` synchronously immediately after dispatching async delete, closing the modal even if the backend returns `422` (e.g., insufficient stock to reverse a sale return). `PurchaseReturnItem::prepareAttributes()` outputs misspelled `'discount_vale'` instead of `'discount_value'`.
- **Expected Behavior:** Disable confirm button / keep modal open until awaited delete resolves (closing on success, keeping error visible on failure); expose `'discount_value'` (keeping backward-compatible alias if any UI reads it — verified `editPurchaseReturnArray.js:19` reads `product.discount_value`!). Wait: look at `editPurchaseReturnArray.js:19` — it reads `product.discount_value`, which has been **`undefined`** on Edit Purchase Return because the API returned `'discount_vale'`! Fixing that typo fixes broken edit discount preservation!
- **Proposed Fix:** Await `deleteSaleReturn`/`deletePurchaseReturn` before closing modal + return `'discount_value'` (plus `'discount_vale'` fallback if needed) in `PurchaseReturnItem::prepareAttributes()`.
- **Required Tests:** PHPUnit test asserting `discount_value` in `GET /api/purchases-return/{id}/edit`; Jest test for `DeleteSaleReturn`/`DeletePurchaseReturn`.

---

### [C2-B3-14] `SaleReturn::$rules` `'notes'` vs `'note'` Field Mismatch & Unit Accessor N+1 Mutation
- **Classification:** Code-Only Fix (Rule typo) / Deferred Architectural Risk (Unit accessor refactor)
- **Severity:** Medium (Rule) / Low (Accessor)
- **Exact File & Method:**
  - `app/Models/SaleReturn.php::$rules` (L114 `'notes'`, column/fillable is `'note'`), `SaleReturnItem.php::getSaleUnitAttribute()` (L115–123), `PurchaseReturnItem.php::getPurchaseUnitAttribute()` (L108–116)
- **Current Behavior (Source Evidence):** `SaleReturn::$rules` validates `'notes'` (never sent by `SaleReturnForm.js` which sends `'note'`), while `'note'` itself has no validation rule (e.g., `nullable|string|max:2000`). `getSaleUnitAttribute()` / `getPurchaseUnitAttribute()` run N+1 queries and mutate integer FK columns into arrays.
- **Proposed Fix:** Validate `'note' => 'nullable|string'` in `CreateSaleReturnRequest` / `UpdateSaleReturnRequest` (and `'notes' => 'nullable|string'` in PurchaseReturn requests). Keep Eloquent unit accessors intact for Batch 3 to avoid breaking existing frontend API response shapes (`item.sale_unit.id`, `item.purchase_unit.id`), deferring clean relation migration to Batch 5.

---

## 4. Migration-Required & Deferred Architectural Items (Explicitly Separated)

### A. Migration-Required Fixes (Do NOT Execute in Batch 3 — Separate Approval Needed)
| ID | Required Schema Change | Reason / Limitation Without Migration |
|---|---|---|
| **M1** | Alter `sales_return.sale_id`, `purchases_return.purchase_id`, `sale_return_items.product_id`, `purchases_return_items.product_id` FKs from `ON DELETE CASCADE` to `ON DELETE RESTRICT`. | Application-layer guards (`C2-B3-03` + Batch 2 `C2-16`) block HTTP deletions, but direct SQL or future code paths could still trigger DB cascades. |
| **M2** | Add `deleted_at` (`SoftDeletes`) on `sales_return`, `purchases_return`, `sales`, `purchases`. | Hard deletions leave historical `stock_movements.(reference_type, reference_id)` pointers dangling (`V2`). |
| **M3** | Migrate `double` -> `DECIMAL(15,4)` and add `CHECK (quantity > 0)` on `sale_return_items`, `purchases_return_items`, and return monetary columns. | Prevents IEEE 754 fractional float drift in cumulative sums (`C2-32`). |

### B. Deferred Architectural Risks (Out of Batch 3 Scope)
1. **Full Multi-Unit Conversion Engine (`C2-09`, Batch 5):** Until `units.conversion_factor` is implemented via approved schema migration, returns enforce 1:1 unit parity (`C2-B3-05`).
2. **Return Refund & Credit/Debit Note Payment Ledger:** `sales_return` and `purchases_return` only track scalar `paid_amount`/`received_amount`/`payment_status` rather than child payment/refund transaction tables (`C2-38`).
3. **Production Hostinger Concurrency:** Local Docker InnoDB `REPEATABLE-READ` serialization verified in Batch 1 V5; production MySQL isolation settings remain unverified locally.

---

## 5. Business Decisions Required Before Batch 3 Implementation

Please confirm these **4 decisions** before authorizing Batch 3 implementation:

1. **Decision `D1` — Return Status & `PENDING` Behavior (`C2-B3-01`):**
   - **Option 1 (Recommended):** Align Returns with Batch 1 Purchase Lifecycle — `PENDING (2)` returns create no stock movement on create/delete; transitioning `PENDING <-> RECEIVED/COMPLETED (1)` applies/reverses stock once under lock. **Clarify sub-question:** Should a `PENDING` return count as *reserved* against cumulative returnable quantity, or only `RECEIVED`/`COMPLETED` returns? *(Recommended: count `PENDING` as reserved against remaining returnable quantity so two clerks cannot create overlapping `PENDING` returns exceeding 100%, OR immediately release quota if the `PENDING` return is deleted/reduced.)*
   - **Option 2:** Restrict Returns to `RECEIVED`/`COMPLETED (1)` only (removing `Pending`/`Ordered` options from return forms).
2. **Decision `D2` — Standalone Unlinked Purchase Returns (`purchase_id = null`) (`C2-B3-09`):**
   - **Option 1 (Recommended for Zero Workflow Breakage):** Keep optional `purchase_id = null` for `/app/user/purchase-return/create`, **AND** enforce both per-purchase limit (when linked) and total `(supplier_id, warehouse_id, product_id)` cumulative limit (so linked + unlinked returns can never jointly exceed total `RECEIVED` purchases).
   - **Option 2:** Require selecting a `purchase_id` on all Purchase Returns (requires updating `PurchaseReturnForm.js` to add a Purchase picker).
3. **Decision `D3` — Return Unit Price / Cost Validation (`C2-B3-08`):**
   - **Option 1 (Recommended):** Enforce `0 <= unit_price <= original_sale_item.product_price` (for Sale Return) and `0 <= unit_cost <= original_purchase_item.product_cost` (for Purchase Return), defaulting to or matching original line item pricing (or allowing lower partial/restocking credit, never inflated `> original`, unless user has explicit override permission).
   - **Option 2:** Force exact server-side lock to original `SaleItem.product_price` / `PurchaseItem.product_cost` (ignoring client-submitted unit price/cost completely).
4. **Decision `D4` — Sale Return `markAsPaid` Payment Status (`C2-B3-02`):**
   - **Recommended:** Fix `GET /api/sales-return/paid/{id}` to set `payment_status = SaleReturn::PAID (1)` and `paid_amount = grand_total` without altering inventory `status`, and add `paid_amount`/`payment_status` visibility consistency.

---

## 6. Recommended Small, Independently Testable Batch 3 Sub-Batches

### Sub-Batch 3A — Backend Return Lifecycle, Financial, Concurrency, Tenancy & Cascade Protections
- **Findings Included:** `C2-B3-01`, `C2-B3-02`, `C2-B3-03` (controller guard), `C2-B3-04`, `C2-B3-05`, `C2-B3-06`, `C2-B3-07`, `C2-B3-08`, `C2-B3-09`, `C2-B3-13` (`discount_vale` fix), `C2-B3-14` (`note` rule)
- **Files Likely Affected:**
  - `app/Http/Controllers/API/SaleAPIController.php` (`destroy` return guard)
  - `app/Http/Controllers/API/PurchaseAPIController.php` (`destroy` return guard)
  - `app/Http/Controllers/API/SaleReturnAPIController.php` (`destroy` status check, `markAsPaid` fix)
  - `app/Http/Controllers/API/PurchaseReturnAPIController.php` (`destroy` status check)
  - `app/Repositories/SaleReturnRepository.php`
  - `app/Repositories/PurchaseReturnRepository.php`
  - `app/Http/Requests/CreateSaleReturnRequest.php`, `UpdateSaleReturnRequest.php`, `CreatePurchaseReturnRequest.php`, `UpdatePurchaseReturnRequest.php`
  - `app/Models/SaleReturn.php`, `app/Models/PurchaseReturnItem.php`
- **Dependencies:** C2 Batch 1 (`StockMovementService`), Batch 2 (`Purchase` protections), Decisions `D1`–`D4`.
- **Regression Risks:** Must keep all 130 existing PHPUnit tests (especially `PhaseC2EmergencyBatch1Test::test_e6_*`) passing without altering Batch 1 `Purchase` or C1 checkout behavior.
- **Required Tests (`tests/Feature/PhaseC2Batch3ReturnsIntegrityTest.php` + V5 multi-process check):**
  1. `Sale`/`Purchase` deletion blocked when returns exist; allowed after returns deleted.
  2. `PENDING` Sale/Purchase Return creates `0` stock change; `PENDING -> COMPLETED` applies once; repeat `COMPLETED` is idempotent; deleting `PENDING` does not reverse stock.
  3. `markAsPaid` sets `payment_status` without changing inventory `status` and rejects cross-tenant IDs.
  4. Post-commit Mail/SMS in `SaleReturnRepository` does not roll back valid return when transport fails.
  5. Mixed-unit and foreign-tenant unit IDs rejected on returns (`422`).
  6. Inflated return `product_price` / `product_cost` and negative prices rejected per `D3`.
  7. Adding new items in `updateSaleReturn`, immutable `customer_id`, deterministic `lockStockRows()`, and partial `received_amount` preservation on `updatePurchaseReturn`.
  8. Mixed linked + unlinked Purchase Returns cannot exceed total `RECEIVED` purchases.
  9. FormRequest rejection of cross-tenant `sale_id`/`purchase_id`, invalid `status`, empty items, `quantity <= 0`, negative monetary inputs.
  10. Real multi-process disposable-DB concurrency check for simultaneous returns.

### Sub-Batch 3B — Frontend Return Forms, State, Loading & Calculation Consistency
- **Findings Included:** `C2-B3-10`, `C2-B3-11`, `C2-B3-12`, `C2-B3-13` (modal close guard)
- **Files Likely Affected:**
  - `resources/pos/src/components/purchaseReturn/PurchaseReturnForm.js`, `CreatePurchaseReturn.js`, `EditPurchaseReturnForm.js`
  - `resources/pos/src/components/saleReturn/SaleReturnForm.js`, `CreateSaleReturn.js`, `DeleteSaleReturn.js`, `DeletePurchaseReturn.js`
  - `resources/pos/src/store/action/salesReturnAction.js`, `purchaseReturnAction.js`
  - `resources/pos/src/constants/index.js` (`purchaseReturnStatusOptions`)
  - Shared (handle with C1/POS regression care): `resources/pos/src/shared/calculation/calculation.js`, `sharedMethod.js`, `ProductTableBody.js`, `PurchaseTable.js`
- **Dependencies:** Sub-Batch 3A API contract (`D1`–`D4` finalized).
- **Regression Risks:** `ProductTableBody.js`, `calculation.js`, and `sharedMethod.js` are shared with POS checkout (`CashPaymentModel` / `PosMainPage`) and Purchase/Transfer forms; requires Jest + `npm run production` + isolated browser QA on disposable DB.
- **Required Tests (Jest + Browser QA):**
  - Jest unit tests for `salesReturnAction` / `purchaseReturnAction` `.catch()` loading resets, `PurchaseReturnForm` status options & `warehouseName`, `SaleReturnForm` negative/zero-row handling, `calculateCartTotalTaxAmount` & `calculateMainAmounts`, and `DeleteSaleReturn`/`DeletePurchaseReturn` modal error retention.
  - All existing `19/19` Jest tests pass + `npm run production` exits `0`.

---

## 7. Safety & Verification Confirmation

- **Plan Only:** Zero source files, test files, `.env`, configuration, migrations, or database records modified.
- **Historical Data & Frozen Phases:** A1, A2, A3.1–A3.8, Phase B, P0, C1.1–C1.8, C2 Batch 1–2, and historical QA row `stock_movements.id = 3234` remain 100% untouched.
- **Current Baseline State:** `digital_inventory_pos` verified intact (`sales_return=13`, `purchases_return=3`, `stock_movements=1855`, `sm_3234=1`, `manage_stocks(1369, w1)=54`).

Stopping here and waiting for your decisions (`D1`–`D4`) and explicit approval before starting Sub-Batch 3A or 3B.
