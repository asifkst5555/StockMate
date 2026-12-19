# StockMate — Phase 3.1 Purchasing Financial Integrity & Tenant Security Remediation Report

- **Date:** 2026-12-19
- **Project:** `/Users/macminim4/Projects/StockMate_Final`
- **Branch:** `fix/profit-calculation-and-user-role`
- **HEAD:** `429c46942e28f8ad5ec50cbb36c5b99411d0592f`
- **Environment:** Local Development & QA Only (`digital_inventory_pos` QA tenant `1945c6ec-03a1-41fe-9873-d86cf98ffa58`; `digital_inventory_pos_testing` 111-table MySQL test DB)
- **Final Decision:** **PASS (Phase 3.1 Code & Security Remediations Complete; Finding 5 Multi-Payment Ledger Architecture Plan Ready for Review Before Any Schema Migration)**

---

## 1. Remediations & Root Causes (Findings 1–4, 6)

### Finding 1 — Purchase Overpayment Validation (**RESOLVED / PASS**)
- **Root Cause:** Neither [CreatePurchaseRequest.php](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Requests/CreatePurchaseRequest.php) / [UpdatePurchaseRequest.php](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Requests/UpdatePurchaseRequest.php) nor [PurchaseRepository.php](file:///Users/macminim4/Projects/StockMate_Final/app/Repositories/PurchaseRepository.php) validated `paid_amount`, `received_amount`, or `partial_amount` against server-computed `grand_total`, nor were `partial_amount` and `payment_status` bounds validated at the Request layer. Because StockMate does not model supplier advance credits, accepting `paid_amount = 999` on a `$20` purchase silently corrupted financial state.
- **Remediation:**
  - Added `'partial_amount' => 'nullable|numeric|min:0'` and `'payment_status' => 'nullable|integer|in:1,2,3'` rules to [CreatePurchaseRequest.php](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Requests/CreatePurchaseRequest.php#L36-L40) and [UpdatePurchaseRequest.php](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Requests/UpdatePurchaseRequest.php#L36-L40).
  - Extracted shared `PurchaseRepository::validateAndNormalizePurchasePayment()` invoked inside both `storePurchaseItems()` (creation) and `updatePurchaseCalculation()` (edits) within `DB::transaction()`:
    - Rejects any negative `paid_amount`, `received_amount`, or `partial_amount` (`422`).
    - Rejects any submitted payment field exceeding `round($grandTotal, 2)` (`422`), atomically rolling back the transaction with zero orphaned purchases, stock changes, or FIFO layers.
    - Rejects non-zero payment amounts when `payment_status = Purchase::UNPAID (2)`.
    - On edits that reduce `grand_total` below an existing `paid_amount`/`partial_amount` without updating payment fields, rejects cleanly (`422`) instead of silently rewriting historical payments.

### Finding 2 — Cross-Tenant Supplier Report Security (**RESOLVED / PASS**)
- **Root Cause:** While resource routes using `Route` model binding (`supplier-pdf-download/{supplier}`) or `SupplierRepository::find()` inherited `BelongsToTenant` scoping (`404`), [ReportAPIController.php](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Controllers/API/ReportAPIController.php#L365-L450) accepted raw `$supplierId` integers in `getSupplierPurchasesReport()`, `getSupplierPurchasesReturnReport()`, and `getSupplierInfo()` without resolving the supplier through tenant-scoped lookup, causing foreign-tenant IDs to return HTTP `200` with empty/zero payloads.
- **Remediation:** Added `Supplier::whereKey($supplierId)->firstOrFail();` at entry in `getSupplierPurchasesReport()`, `getSupplierPurchasesReturnReport()`, and `getSupplierInfo()`. Foreign-tenant and nonexistent supplier IDs now consistently return HTTP `404` without leaking record existence, while same-tenant queries continue succeeding identically.

### Finding 3 — Purchase Return FIFO Movement Cost (**RESOLVED / PASS**)
- **Root Cause:** Across `storePurchaseReturn()`, `updatePurchaseReturn()`, and `updateItem()` in [PurchaseReturnRepository.php](file:///Users/macminim4/Projects/StockMate_Final/app/Repositories/PurchaseReturnRepository.php) as well as `destroy()` in [PurchaseReturnAPIController.php](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Controllers/API/PurchaseReturnAPIController.php#L153-L180), `StockMovementService::decrease()` / `reverse()` / `applyDelta()` ran *before* `InventoryCostingService::consumeForPurchaseReturn()` / `restoreConsumedBatchSnapshots()`, logging the entered return item `product_cost` (e.g., `$10.00` on Return `#175`) rather than the actual consumed FIFO layer cost (`$14.00` when the `$10.00` layer was already depleted by sales).
- **Remediation:**
  - Added `InventoryCostingService::weightedCostFromAllocations()` in [InventoryCostingService.php](file:///Users/macminim4/Projects/StockMate_Final/app/Services/InventoryCostingService.php#L334-L355) to compute quantity-weighted FIFO cost from consumed layer allocations (falling back cleanly only when zero layers exist).
  - Extracted shared `deductPurchaseReturnItemStockAndFifo()` and `reversePurchaseReturnItemStockAndFifo()` helpers in [PurchaseReturnRepository.php](file:///Users/macminim4/Projects/StockMate_Final/app/Repositories/PurchaseReturnRepository.php) (and updated `updateItem()` and `PurchaseReturnAPIController::destroy()` to use `restoreConsumedBatchSnapshotsDetailed()`) so FIFO consumption/restoration runs first within the locked DB transaction and records the exact single-layer, blended multi-layer, or fallback FIFO unit cost in `stock_movements.unit_cost`, while preserving `purchases_return.grand_total` for supplier credit accounting.

### Finding 4 — Duplicate Purchase Submission / Idempotency (**RESOLVED / PASS**)
- **Root Cause:** `POST /api/purchases` did not support `Idempotency-Key` deduplication.
- **Remediation (Reusing Existing Sale Infrastructure):**
  - Refactored [SaleIdempotencyService.php](file:///Users/macminim4/Projects/StockMate_Final/app/Services/SaleIdempotencyService.php) to share a common `executeGuarded()` atomic `LockProvider` + tenant/user-scoped engine (`execute()` for sales, `executePurchase()` with `computePurchasePayloadHash()` for purchases).
  - Updated [PurchaseAPIController.php](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Controllers/API/PurchaseAPIController.php#L98-L148) `store()` to mirror `SaleAPIController::store()`: handles optional `Idempotency-Key`, returns HTTP `200` with `X-Idempotency-Replayed: true` without creating duplicate purchases/stock/FIFO/notifications on replay, returns `409` on in-flight or conflicting payload reuse, and releases keys on pre-commit `422` validation errors.
  - Updated [purchaseAction.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/store/action/purchaseAction.js#L100-L128) and [CreatePurchase.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/components/purchase/CreatePurchase.js) to attach a stable per-submission `Idempotency-Key` header cleanly.

### Finding 6 — Supplier Detail UI Count Formatting (**RESOLVED / PASS**)
- **Root Cause:** [SupplierReportDetails.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/components/report/supplier-report/SupplierReportDetails.js#L66-L75) formatted `purchases_count` and `purchases_returns_count` `<Widget>` cards using `parseFloat(...).toFixed(2)` (`2.00`, `3.00`, `0.00`).
- **Remediation:** Formatted the two count cards as integer strings (`parseInt(..., 10) || 0`) while keeping `.toFixed(2)` + currency symbol formatting intact on `Purchases Total Amount` (`$350.80`) and `Purchases Return Total Amount` (`$68.00`), and included `[id]` in the widget fetch `useEffect`.

---

## 2. Finding 5 — Supplier Payment Ledger Architecture Audit (No Schema Redesign Applied)

1. **Current Purchase Payment Storage & Lifecycle:** `purchases` stores payment state directly on header columns (`payment_status`, `payment_type`, `paid_amount`, `partial_amount`, `received_amount`, `grand_total`) with no `purchase_payments` child table. Overwriting payment fields replaces previous values rather than appending payment events. Frontend UI sends `paid_amount: ''` for Full Paid (`1`) and `partial_amount` for Partial (`3`), rendering paid/due in `Purchases.js` conditionally by `payment_status`.
2. **Payment Edits & Deletions:** Updating a purchase payment mutates the single `purchases` row via `PUT/PATCH /api/purchases/{id}` (full item + header payload). Deleting a purchase deletes its single header row cleanly (guarded only if linked `PurchaseReturn` quota blocks it); individual payments cannot be deleted/voided independently with audit timestamps.
3. **Supplier Balance Calculation:** Customer reports aggregate `sales` minus `sales_payments` child rows (`total_grand_amount`, `total_paid_amount`, `total_due_amount`). By contrast, `suppliers` has no `opening_balance` column, and [ReportAPIController.php](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Controllers/API/ReportAPIController.php#L353-L450) (`getSupplierReport`, `getSupplierInfo`) only reports `purchases_count`, `purchases_total_amount`, `purchases_returns_count`, and `purchases_returns_total_amount` — omitting `total_paid_amount`, `total_due_amount`, and net payable balance.
4. **Refunds, Returns & Advances Representation:** `purchases_return` duplicates the same flat header columns (`grand_total`, `paid_amount`, `received_amount`, `payment_status`, `payment_type`) to track credit/cash received back from suppliers. There is no supplier credit note or unapplied advance-payment balance entity.
5. **Lossless Historical Data Migration Feasibility:** **Yes.** Every historical `purchases` row contains deterministic header payment state (`COALESCE(paid_amount, CASE WHEN payment_status=1 THEN grand_total WHEN payment_status=3 THEN COALESCE(partial_amount, 0) ELSE 0 END)`), plus `date`/`created_at`, `payment_type`, and `tenant_id`, allowing lossless synthetic backfill of one initial ledger entry per non-zero historical purchase (and return settlement) while preserving exact row sums.
6. **Is a Normalized Supplier Transaction Ledger Necessary?** **Yes, for full AP accounting** (multi-installment payments against one PO, standalone lump-sum supplier settlements, partial refund offsets, opening balances, and accurate `paid` / `due` supplier statement balances). It is **not** needed for single-shot FIFO/COGS costing, which is already accurate on `inventory_cost_layers` + `stock_movements`.
7. **Backward Compatibility Strategy:** Existing `purchases` columns (`paid_amount`, `payment_status`, `payment_type`, `partial_amount`) and `PurchaseResource` attributes should remain dual-written/computed from `purchase_payments` sums during a transition window so existing mobile/React UI callers (`Purchases.js`, `PurchaseDetails.js`, `HistoricalPurchasesAndReturnsImportHandler`) continue working seamlessly without breaking payloads.
8. **Recommended Phased Migration Strategy (For Review):**
   - **Phase A (Schema & Backfill, Additive Only):** Add nullable `opening_balance` (`decimal(15,2) default 0`) on `suppliers`, create `purchase_payments` (mirroring `sales_payments`: `tenant_id`, `purchase_id`, `supplier_id`, `reference`, `payment_date`, `payment_type`, `amount`, `notes`, timestamps) plus optional `supplier_ledger_entries` or `purchase_return_settlements`, and write an idempotent backfill command synthesizing initial rows from existing paid/partial purchases where `SUM(amount)` equals legacy paid state.
   - **Phase B (Dual-Write Repository & New Endpoints):** Add `PurchasePaymentAPIController` (`POST /api/purchase-payments`, `DELETE /api/purchase-payments/{id}`), recomputing `purchases.paid_amount` and `payment_status` atomically inside `DB::transaction()` with lock-ordered overpayment checks (`new_payment <= grand_total - SUM(existing_payments)`).
   - **Phase C (Supplier Report Parity & UI):** Update `getSupplierReport()` and `getSupplierInfo()` to expose `opening_balance`, `total_paid_amount`, `total_returns_credited`, and `total_due_amount` alongside ledger tabs and payment modal in React UI.

---

## 3. Exact Files Modified / Added

| File | Purpose |
|---|---|
| [CreatePurchaseRequest.php](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Requests/CreatePurchaseRequest.php) | Added `partial_amount` `min:0` and `payment_status` `in:1,2,3` validation |
| [UpdatePurchaseRequest.php](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Requests/UpdatePurchaseRequest.php) | Same request validation parity on purchase updates |
| [PurchaseRepository.php](file:///Users/macminim4/Projects/StockMate_Final/app/Repositories/PurchaseRepository.php) | Added `validateAndNormalizePurchasePayment()` enforcing `<= grand_total`, non-negative, and `UNPAID` zero-payment rules |
| [ReportAPIController.php](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Controllers/API/ReportAPIController.php) | Enforced tenant-scoped `Supplier::whereKey($supplierId)->firstOrFail()` on all 3 supplier report methods |
| [InventoryCostingService.php](file:///Users/macminim4/Projects/StockMate_Final/app/Services/InventoryCostingService.php) | Added `weightedCostFromAllocations()` helper |
| [PurchaseReturnRepository.php](file:///Users/macminim4/Projects/StockMate_Final/app/Repositories/PurchaseReturnRepository.php) | Reordered FIFO consumption/restoration ahead of `StockMovementService` via shared helpers so `stock_movements.unit_cost` equals actual FIFO batch cost |
| [PurchaseReturnAPIController.php](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Controllers/API/PurchaseReturnAPIController.php) | Updated `destroy()` to restore snapshots first and log exact restored FIFO cost |
| [SaleIdempotencyService.php](file:///Users/macminim4/Projects/StockMate_Final/app/Services/SaleIdempotencyService.php) | Extracted shared `executeGuarded()` engine; added `computePurchasePayloadHash()` and `executePurchase()` |
| [PurchaseAPIController.php](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Controllers/API/PurchaseAPIController.php) | Added `Idempotency-Key` handling (`201` -> `200` + `X-Idempotency-Replayed`, `409` conflict, `503` lock unavailable) mirroring sales |
| [purchaseAction.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/store/action/purchaseAction.js) | Forward optional `Idempotency-Key` header and `onSuccess` callback |
| [CreatePurchase.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/components/purchase/CreatePurchase.js) | Generate stable per-submission `Idempotency-Key` and reset cleanly on success |
| [SupplierReportDetails.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/components/report/supplier-report/SupplierReportDetails.js) | Fix count widgets from `.00` to integer strings while preserving monetary formatting |
| [Phase31PurchasingRemediationTest.php](file:///Users/macminim4/Projects/StockMate_Final/tests/Feature/Phase31PurchasingRemediationTest.php) | Added targeted PHPUnit regression suite covering Findings 1–4 |
| [phase31SupplierUiAndPurchaseIdempotency.test.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/__tests__/phase31SupplierUiAndPurchaseIdempotency.test.js) | Added targeted Jest tests for Finding 4 frontend action and Finding 6 integer count formatting |

*(Plus rebuilt Mix assets under `public/js/` & `public/mix-manifest.json`.)*

---

## 4. Verification Results

### A. PHP Syntax & Production Mix Build
- **`php -l`** on all 9 modified PHP files: **0 syntax errors**.
- **`npm run production` (`mix --production`)**: Compiled cleanly (`✔ Compiled Successfully in 20272ms`, `4` pre-existing CSS autoprefixer warnings).

### B. Targeted & Regression PHPUnit Suites (`digital_inventory_pos_testing`, 111 tables intact)
Executed each suite individually:
- **Phase31PurchasingRemediationTest.php:** `4 / 4` tests, `54` assertions — **PASS**
- **PhaseC2Batch2PurchasingIntegrityTest.php:** `7 / 7` tests, `41` assertions — **PASS**
- **PhaseC2Batch3ReturnsIntegrityTest.php:** `10 / 10` tests, `175` assertions — **PASS**
- **FifoLifecycleAndCacheIntegrityTest.php:** `7 / 7` tests, `112` assertions — **PASS**
- **ProfitCalculationRegressionTest.php:** `5 / 5` tests, `41` assertions — **PASS**
- **ProfitabilityDashboardComprehensiveTest.php:** `3 / 3` tests, `44` assertions — **PASS**
- **PhaseC2EmergencyBatch1Test.php:** `8 / 8` tests, `77` assertions — **PASS**
- **PhaseC2Batch4BackendIntegrityTest.php:** `41 / 41` tests, `123` assertions — **PASS**
- **PhaseC1Batch2SecurityTest.php:** `4 / 4` tests, `72` assertions — **PASS**
- **PhaseC1Batch4CheckoutTest.php:** `7 / 7` tests, `31` assertions — **PASS**
- **UserRoleAndLoginRegressionTest.php:** `3 / 3` tests, `48` assertions — **PASS**
- **SalesReportRegressionTest.php:** `2 / 2` tests, `38` assertions — **PASS**
- **Phase4B4ReportingAndExportTest.php:** `3 / 3` tests, `30` assertions — **PASS**
- **Phase8UniversalReportExportTest.php *(SQLite `:memory:`)*:** `3 / 3` tests, `38` assertions — **PASS**
- **Total PHPUnit Passed:** **`107 / 107` tests (`924` assertions) across `14/14` suites (`0` failures).** (`WarehouseInventoryValuationTest.php` kept isolated per instruction.)

### C. Targeted Jest Verification
- `phase31SupplierUiAndPurchaseIdempotency.test.js`, `phaseC1Batch4Checkout.test.js`, `phaseC2Batch4BFrontend.test.js`, `phase5CompleteUxTransformation.test.js`, `qaListReducersAndAdjustmentsCrashFix.test.js`: **`5 / 5` suites, `24 / 24` tests PASSED (`0` failures).**

### D. Live Local API, Playwright & SQL Integrity Verification (`digital_inventory_pos`)
- **Live Overpayment Check (`POST /api/purchases`, `$20` purchase with `paid_amount = 999`):** HTTP `422` (`"Payment amount (999.00) cannot exceed purchase grand total (20.00)."`).
- **Live Cross-Tenant Supplier Check (foreign supplier `#299`):** `supplier-report-info` (`404`), `supplier-purchases-report` (`404`), `supplier-purchases-return-report` (`404`), `supplier-pdf-download` (`404`).
- **Live Same-Tenant Supplier (`#1205`):** HTTP `200` (`purchases_count: 2`, `purchases_total_amount: 350.8`, `purchases_returns_count: 3`, `purchases_returns_total_amount: 68`).
- **Live Playwright Browser Check (`/user/report/suppliers/details/1205` at `1440×900`):** Verified widget counts render `"2"` Purchases and `"3"` Purchases Return (`.00` bug gone), totals remain `"$ 350.80"` and `"$ 68.00"`, `0` console/page errors. Evidence saved at `scratch/p31_supplier_detail_fixed.png`.
- **SQL Integrity Check (Historical QA Data Preserved):**
  - `purchases_count = 14`, `purchase_returns_count = 6` (`#175` preserved intact).
  - `manage_stocks` sum = **`454`**, `inventory_cost_layers.quantity_remaining` sum = **`454`** (`0` mismatches).
  - FIFO Inventory Valuation (`SUM(quantity_remaining * unit_cost)`) = **`$3,958.709078`** (unchanged from Phase 3 baseline verification).

---

## 5. Remaining Architectural Limitations

- Normalized multi-payment ledger (`purchase_payments`), supplier `opening_balance`, and supplier `total_paid_amount`/`total_due_amount` payable reporting (Finding 5) remain architectural enhancements awaiting approval of the phased schema migration plan in Section 2 above.
- Historical purchase return `#175`'s already-written `stock_movements.unit_cost` row (`$10.00`) was intentionally preserved untouched per the rule against altering historical QA records; all new purchase returns/edits/deletions now log exact FIFO cost (`$14.00`/`$15.00` verified in `Phase31PurchasingRemediationTest`).

No commits, pushes, merges, deployments, or Production operations were executed. Stopped for your review.
