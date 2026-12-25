# STOCKMATE — CASH DRAWER REPORTING FINAL INDEPENDENT CODE AUDIT

**Audit Date:** 2026-12-25  
**Auditor Role:** Independent Read-Only Code & Financial Systems Audit  
**Repository:** `/Users/macminim4/Projects/StockMate`  
**Branch:** `main`  
**Git HEAD:** `54fe961be8fef291388567d2129a595b4fdf7956` (verified unchanged)  
**Compiled Assets:** `public/js/app.js` (1.9M, 25 Dec 18:07) and `public/mix-manifest.json` (10K, 25 Dec 18:07) — untouched during audit  
**Database Migrations Executed:** None (`2026_12_26_100001_add_historical_cash_drawer_snapshots.php` verified pending)

---

## 1. Executive Verdict

All Cash Drawer reporting, Sale Details, Sales List, Payment Report, Sales Report, Receipt/Invoice, Cash Drawer 5-section reporting, Refund accounting, Security/Blind-Close redaction, and Pending Migration design were independently audited directly against source code and verified via safe read-only regression tests.

- **Critical / High Financial or Security Defects:** **0**
- **Medium Findings (Existing Legacy Edit Paths):** **2** (`SalesPaymentRepository::updateSalePayment` and `SaleRepository::applySalePaymentDetails` when `$isUpdate = true`)
- **Low Findings / Enhancement Notes:** **3** (PDF `include_denominations` UI toggle, legacy Arabic `ar/sale-pdf.blade.php` template parity, `POSRegisterAPIController::getRegisterDetails` parameter guard)
- **Unverified Scope (`NOT VERIFIED`):** MySQL-backed `DatabaseTransactions` suites (`SalesReportRegressionTest`, `PaymentRemediationA34Test`) under SQLite `:memory:`, and live browser viewport checks at `http://localhost:8000` / `http://localhost:5174`.

---

## 2. Priority 1 — Financial Correctness Audit

| Check | Status | Evidence & Exact Source References |
|---|---|---|
| Cash tendered vs amount applied vs change returned | **VERIFIED PASS** | [SaleRepository.php](file:///Users/macminim4/Projects/StockMate/app/Repositories/SaleRepository.php#L561-L654) and [SalesPaymentRepository.php](file:///Users/macminim4/Projects/StockMate/app/Repositories/SalesPaymentRepository.php#L95-L135) perform minor-unit arithmetic (`DenominationService::toMinor`), enforce `change_amount = max(0, tendered - applied)` exclusively on cash rows, reject non-cash over-tender (`tendered > amount`), reject negative amounts, and enforce `allow_over_tender_change`. Client helper [cashPaymentAllocation.js](file:///Users/macminim4/Projects/StockMate/resources/pos/src/frontend/shared/cashPaymentAllocation.js) matches server allocation rules. |
| Split cash/card payment allocation | **VERIFIED PASS** | [SaleRepository.php](file:///Users/macminim4/Projects/StockMate/app/Repositories/SaleRepository.php#L574-L643) allocates non-cash rows first against `remainingMinor` and cash rows second against the remaining due, rejecting redundant zero-applied cash rows. |
| Multiple cash payments | **VERIFIED PASS** | [SaleRepository.php](file:///Users/macminim4/Projects/StockMate/app/Repositories/SaleRepository.php#L745-L765) records a separate `SalesPayment` and `CashDrawerMovement` (`TYPE_SALE_CASH`) per cash allocation; [SalesPaymentRepository.php](file:///Users/macminim4/Projects/StockMate/app/Repositories/SalesPaymentRepository.php#L196-L246) links each installment's `CashCount` directly to `'sales_payment'` + `$salePayment->id`. *(Minor note: on multi-cash initial sale creation, `cash_count_id` attaches to `$index === 0` in `SaleRepository.php:757` while `saleInfo()` resolves sale-level `CashCount` snapshots onto the sale's cash allocation.)* |
| Partial payments & installments | **VERIFIED PASS** | [SalesPaymentRepository.php](file:///Users/macminim4/Projects/StockMate/app/Repositories/SalesPaymentRepository.php#L86-L135) locks `Sale` (`lockForUpdate()`), rejects voided/reversed sales, rejects payments when `remainingMinor <= 0`, rejects change on partial installments (`$changeMinor > 0 && $appliedMinor < $remainingMinor`), and validates optional/required denominations. |
| Legacy payment edit / sale update paths (**Finding P1-01, P1-02**) | **VERIFIED FAIL** | **P1-01 (Medium):** [SalesPaymentRepository.php](file:///Users/macminim4/Projects/StockMate/app/Repositories/SalesPaymentRepository.php#L262-L345) (`updateSalePayment`) mutates `SalesPayment` in place without checking `allow_over_tender_change`, rejecting `$paidAmount > $saleAmount`, rejecting change on partial payments, blocking edits on closed/reconciled shifts, or posting compensating `CashDrawerMovement` entries.<br>**P1-02 (Medium):** [SaleRepository.php](file:///Users/macminim4/Projects/StockMate/app/Repositories/SaleRepository.php#L656-L745) (`applySalePaymentDetails` with `$isUpdate = true`) skips `shift_id`, `CashCount` checks, and `CashDrawerMovement` adjustments when payments are updated/deleted via `PUT /api/sales/{id}` (`SaleRepository.php:734`). Closed historical shifts remain protected from mutation, though open-shift edits via `updateSale` would not automatically reduce a previously recorded `TYPE_SALE_CASH` movement. |
| Refund and partial refund calculations | **VERIFIED PASS** | [SaleReturnRepository.php](file:///Users/macminim4/Projects/StockMate/app/Repositories/SaleReturnRepository.php#L140-L189), [SaleReturnRepository.php](file:///Users/macminim4/Projects/StockMate/app/Repositories/SaleReturnRepository.php#L1135-L1215) (`applyServerComputedSaleReturnUpdate`), and [SaleReturnAPIController.php](file:///Users/macminim4/Projects/StockMate/app/Http/Controllers/API/SaleReturnAPIController.php#L254-L342) (`markAsPaid`) compute `$alreadyLoggedMinor` per `(reference_type='sale_return', reference_id)` and post only incremental `deltaRefundMinor` (`TYPE_REFUND_CASH`, `DIRECTION_OUT`). [SaleLifecycleHandler.php](file:///Users/macminim4/Projects/StockMate/app/Services/Lifecycle/Handlers/SaleLifecycleHandler.php#L430-L470) compensates reversed cash returns on open shifts with `TYPE_RECONCILIATION_ADJUSTMENT` (`DIRECTION_IN`). |
| No double-counting in ledger & Expected cash | **VERIFIED PASS** | [CashDrawerShiftService.php](file:///Users/macminim4/Projects/StockMate/app/Services/CashDrawer/CashDrawerShiftService.php#L368-L420) (`summarizeShift`) and [CashDrawerShiftService.php](file:///Users/macminim4/Projects/StockMate/app/Services/CashDrawer/CashDrawerShiftService.php#L844-L1018) (`computeUntrackedShiftCashDeltas`) enforce $\text{Expected Cash} = \text{Opening} + \text{Cash Sales} + \text{Cash In} + \text{Adj In} - \text{Cash Out} - \text{Cash Refunds} - \text{Reversals} - \text{Adj Out}$ in minor units and subtract `trackedReturnMinorById` before adding untracked return deltas. |
| Historical denomination records | **VERIFIED PASS** | [DenominationService.php](file:///Users/macminim4/Projects/StockMate/app/Services/CashDrawer/DenominationService.php#L106-L162) (`formatCashCountsForApi`) reads persisted `cash_count_items` (`denomination_value`, `value_minor`, `denomination_type`, `quantity`, `subtotal`, `subtotal_minor`) and never reconstructs missing counts from current `currency_denominations` settings. |

---

## 3. Priority 2 — Reporting Correctness Audit

| Check | Status | Evidence & Exact Source References |
|---|---|---|
| Sale Details payment breakdown | **VERIFIED PASS** | [SaleAPIController.php](file:///Users/macminim4/Projects/StockMate/app/Http/Controllers/API/SaleAPIController.php#L278-L515) and [SaleDetails.js](file:///Users/macminim4/Projects/StockMate/resources/pos/src/components/sales/SaleDetails.js) display `Payment Method`, `Amount Applied`, `Cash Tendered`, `Change Returned`, `Payment Status`, `Cashier`, `Register / Shift`, `Date`, `Refund & Return History`, and expandable historical `Cash Denomination Breakdown` (`Not recorded` when absent). |
| Sales List optional columns | **VERIFIED PASS** | [Sales.js](file:///Users/macminim4/Projects/StockMate/resources/pos/src/components/sales/Sales.js) provides `localStorage`-persisted optional columns (`Amount Applied`, `Cash Tendered`, `Change Returned`, `Register / Shift`, `Cashier Name`) defaulting to hidden, backed by [Sale.php](file:///Users/macminim4/Projects/StockMate/app/Models/Sale.php#L211-L347). |
| Payment Report aggregation & filters | **VERIFIED PASS** | [PaymentReportQueryService.php](file:///Users/macminim4/Projects/StockMate/app/Services/Reporting/PaymentReportQueryService.php), [PaymentReportExport.php](file:///Users/macminim4/Projects/StockMate/app/Exports/PaymentReportExport.php), and [PaymentReport.js](file:///Users/macminim4/Projects/StockMate/resources/pos/src/components/report/paymentReport/PaymentReport.js) exclude reversed/reversal entries from active totals, deduplicate `outstanding_due` across distinct `sale_id`s, separate `cash_applied` vs `cash_tendered` vs `change_returned`, and support `start_date`, `end_date`, `store_id`, `warehouse_id`, `user_id`, `payment_type`, `terminal_id`, `shift_id`, `payment_status`, and `search`. *(Minor UI note: `Store` dropdown in `PaymentReport.js` renders when `state.stores` is populated in Redux.)* |
| Sales Report aggregation | **VERIFIED PASS** | [SalesReportQueryService.php](file:///Users/macminim4/Projects/StockMate/app/Services/Reporting/SalesReportQueryService.php#L140-L246) pre-aggregates `sales_payments` grouped by `sale_id` via `leftJoinSub()`, preventing multi-payment duplication of `grand_total`, `discount`, and `tax_amount`, and exposing `cash_applied`, `cash_tendered`, `change_returned`, `non_cash_amount`, `due_amount`, and `refund_amount`. [SaleReport.js](file:///Users/macminim4/Projects/StockMate/resources/pos/src/components/report/saleReport/SaleReport.js) and [all-sale-report-excel.blade.php](file:///Users/macminim4/Projects/StockMate/resources/views/excel/all-sale-report-excel.blade.php) align with these totals. |
| A4, PDF, and Thermal receipts (**Findings P2-01, P2-02**) | **VERIFIED PASS** *(with 2 low findings)* | **PASS:** [DocumentDataService.php](file:///Users/macminim4/Projects/StockMate/app/Services/Documents/DocumentDataService.php#L228-L338), [A4PrintLayout.jsx](file:///Users/macminim4/Projects/StockMate/resources/pos/src/shared/documents/A4PrintLayout.jsx), [ThermalPrintLayout.jsx](file:///Users/macminim4/Projects/StockMate/resources/pos/src/shared/documents/ThermalPrintLayout.jsx), [PrintData.js](file:///Users/macminim4/Projects/StockMate/resources/pos/src/frontend/components/printModal/PrintData.js), [PrintDataSales.js](file:///Users/macminim4/Projects/StockMate/resources/pos/src/components/sales/PrintDataSales.js), [SalePaymentSlipModal.js](file:///Users/macminim4/Projects/StockMate/resources/pos/src/frontend/components/paymentSlipModal/SalePaymentSlipModal.js), [sale-pdf.blade.php](file:///Users/macminim4/Projects/StockMate/resources/views/pdf/sale-pdf.blade.php), and [universal-document-pdf.blade.php](file:///Users/macminim4/Projects/StockMate/resources/views/pdf/universal-document-pdf.blade.php) render `Grand Total`, `Cash Received`, `Change Returned`, `Payment Method`, split allocations, and exclude internal drawer float/expected cash/variance.<br>**P2-01 (Low):** [UniversalPdfDownload.js](file:///Users/macminim4/Projects/StockMate/resources/pos/src/shared/documents/UniversalPdfDownload.js) posts to `documents/pdf` without passing `include_denominations=1`, so server-generated PDFs omit denominations unless requested via query parameter.<br>**P2-02 (Low):** Legacy Arabic template [ar/sale-pdf.blade.php](file:///Users/macminim4/Projects/StockMate/resources/views/pdf/ar/sale-pdf.blade.php#L230-L245) was not updated with `Cash Received`, `Change Returned`, or split allocations (unlike English `sale-pdf.blade.php` and `universal-document-pdf.blade.php`). |
| Cash Drawer Overview | **VERIFIED PASS** | [CashDrawerReportService.php](file:///Users/macminim4/Projects/StockMate/app/Services/CashDrawer/CashDrawerReportService.php#L140-L209) & [ShiftReconciliationView.jsx](file:///Users/macminim4/Projects/StockMate/resources/pos/src/components/cashDrawer/ShiftReconciliationView.jsx#L387-L416) report Opening Cash, Cash Sales, Cash Refunds, Cash In/Out, Expected Cash, Actual Cash, and Variance in minor units. |
| Shift History | **VERIFIED PASS** | [CashDrawerShiftAPIController.php](file:///Users/macminim4/Projects/StockMate/app/Http/Controllers/API/CashDrawerShiftAPIController.php#L115-L170) & [ShiftReconciliationView.jsx](file:///Users/macminim4/Projects/StockMate/resources/pos/src/components/cashDrawer/ShiftReconciliationView.jsx#L690-L790) render Shift Reference (`reference_code \|\| SH-{id}`), Register, Cashier, Opened, Closed, Status, Opening, Expected, Counted, Variance, Store/Cashier/Register/Date/Status filters, and pagination. |
| Cash Movement Ledger | **VERIFIED PASS** | [CashDrawerReportService.php](file:///Users/macminim4/Projects/StockMate/app/Services/CashDrawer/CashDrawerReportService.php#L211-L260) & [ShiftReconciliationView.jsx](file:///Users/macminim4/Projects/StockMate/resources/pos/src/components/cashDrawer/ShiftReconciliationView.jsx#L434-L535) paginate movements (`movements_page`) with `movement_type` filtering and blind-close redaction (`1 = 0`). |
| Denomination Reports | **VERIFIED PASS** | [CashDrawerReportService.php](file:///Users/macminim4/Projects/StockMate/app/Services/CashDrawer/CashDrawerReportService.php#L262-L390) & [ShiftReconciliationView.jsx](file:///Users/macminim4/Projects/StockMate/resources/pos/src/components/cashDrawer/ShiftReconciliationView.jsx#L537-L635) aggregate Notes vs Coins (`denomination_type`), items, `by_cashier`, and `by_shift` with `store_name` and `register_name`. |
| Reconciliation & Dispute History | **VERIFIED PASS** | [CashDrawerReportService.php](file:///Users/macminim4/Projects/StockMate/app/Services/CashDrawer/CashDrawerReportService.php#L392-L456) & [ShiftReconciliationView.jsx](file:///Users/macminim4/Projects/StockMate/resources/pos/src/components/cashDrawer/ShiftReconciliationView.jsx#L637-L745) expose Expected, Actual, Variance, Status, Approver, Approval Time, Notes, expandable `LifecycleAuditLog` dispute events, and pagination. |

---

## 4. Priority 3 — Security Audit

| Check | Status | Evidence & Exact Source References |
|---|---|---|
| Tenant and store isolation | **VERIFIED PASS** | [CashDrawerReportService.php](file:///Users/macminim4/Projects/StockMate/app/Services/CashDrawer/CashDrawerReportService.php#L49-L63), [PaymentReportQueryService.php](file:///Users/macminim4/Projects/StockMate/app/Services/Reporting/PaymentReportQueryService.php#L27-L41), [CashDrawerShiftAPIController.php](file:///Users/macminim4/Projects/StockMate/app/Http/Controllers/API/CashDrawerShiftAPIController.php#L131-L137), and [DocumentDataService.php](file:///Users/macminim4/Projects/StockMate/app/Services/Documents/DocumentDataService.php#L92-L120) enforce strict `tenant_id` equality for non-SuperAdmin users and reject cross-store access with `403`. |
| Cashier and supervisor permissions | **VERIFIED PASS** | `canActorViewExpectedCash()` requires `SUPER_ADMIN`, `ADMIN`, or one of `['view_all_pos_shifts', 'approve_shift_reconciliation', 'view_sales_reports', 'manage_reports']`. Non-supervisor cashiers are pinned to `assigned_cashier_id = $actor->id` and receive `403` when querying foreign `user_id`/`cashier_id` or foreign `pos-shifts/{id}`. *(Low note **P3-01**: legacy [POSRegisterAPIController.php](file:///Users/macminim4/Projects/StockMate/app/Http/Controllers/API/POSRegisterAPIController.php#L181) allows `manage_pos_screen` / `manage_sale` on `getRegisterDetails($user)`, though blind-close redaction at line 225 still excludes them.)* |
| Blind-close redaction | **VERIFIED PASS** | [CashDrawerReportService.php](file:///Users/macminim4/Projects/StockMate/app/Services/CashDrawer/CashDrawerReportService.php#L107-L160) & [CashDrawerShiftAPIController.php](file:///Users/macminim4/Projects/StockMate/app/Http/Controllers/API/CashDrawerShiftAPIController.php#L21-L72) strip `opening_float`, `expected_*`, `cash_variance`, `method_totals_snapshot`, `movements`, `cash_counts`, `overview` financial KPIs, `denominations`, and `dispute_history` whenever `is_blind_close` or store `blind_closing` is active for non-supervisors. |
| Disputed shift access & second-review | **VERIFIED PASS** | [CashDrawerShiftService.php](file:///Users/macminim4/Projects/StockMate/app/Services/CashDrawer/CashDrawerShiftService.php#L533-L570) locks disputed shifts against recount overrides, requires `resolve_dispute`, blocks re-disputing, and blocks the same supervisor who flagged the dispute from resolving it (except Admin/Owner). |
| API & Export authorization | **VERIFIED PASS** | [routes/api.php](file:///Users/macminim4/Projects/StockMate/routes/api.php#L714-L802) enforces granular permissions + `plan_feature` middleware on `payment-report` (`view_sales_reports\|manage_reports` + `reports`), `payment-report-excel` & `sales-report-excel` (`export_custom_reports\|manage_reports` + `reports`), `cash-drawer/reports` (`pos_management`), and [UniversalDocumentController.php](file:///Users/macminim4/Projects/StockMate/app/Http/Controllers/API/UniversalDocumentController.php#L15-L43). |

---

## 5. Priority 4 — Pending Migration Audit (`2026_12_26_100001_add_historical_cash_drawer_snapshots.php`)

| Check | Status | Evidence & Exact Source References |
|---|---|---|
| Safe additive schema changes | **VERIFIED PASS** | [2026_12_26_100001_add_historical_cash_drawer_snapshots.php](file:///Users/macminim4/Projects/StockMate/database/migrations/2026_12_26_100001_add_historical_cash_drawer_snapshots.php#L10-L30) adds only 3 nullable columns (`cash_counts.currency_code`, `cash_counts.currency_symbol`, `cash_count_items.label`) with `Schema::hasTable` / `Schema::hasColumn` guards. Non-executed. |
| Correct currency snapshot persistence | **VERIFIED PASS** | [DenominationService.php](file:///Users/macminim4/Projects/StockMate/app/Services/CashDrawer/DenominationService.php#L397-L413) writes `currency_code`, `currency_symbol`, and `label` conditionally when columns exist. |
| Historical records remain unchanged | **VERIFIED PASS** | Zero `UPDATE`/`DELETE`/backfill statements in migration; existing numeric values (`denomination_value`, `value_minor`, `subtotal`, `subtotal_minor`) and `currency_id` are untouched. |
| Runtime behavior before and after migration | **VERIFIED PASS** | `DenominationService::formatCashCountsForApi()` and `CashDrawerReportService::buildDenominationReport()` guard reads with `Schema::hasColumn(...)` and fall back to `$count->currency` and `DenominationService::formatLabel()`. Tested directly on Batch 37 SQLite schema without running the migration (`CashDrawerReportingIntegrationTest`). |
| Rollback implications | **VERIFIED PASS** | `down()` drops only the 3 newly added nullable columns (guarded with `Schema::hasColumn`), without affecting Phase A/B tables or numeric historical data. |

---

## 6. Priority 5 — Read-Only Regression Testing Results

### Executed During This Audit (After Final Edits, Zero File Modifications)

1. **PHPUnit Cash Drawer, Lifecycle, Export & RBAC Suites (`phpunit.xml` SQLite `:memory:`):** **35 / 35 PASS**
   - `CashDrawerReportingIntegrationTest`: `6 / 6` passed
   - `CashDrawerPhaseAFoundationTest`: `11 / 11` passed
   - `CashDrawerPhaseBRemediationTest`: `4 / 4` passed
   - `Phase8UniversalReportExportTest`: `3 / 3` passed
   - `SalePdfDownloadTest`: `2 / 2` passed
   - `P0RbacSqliteTest`: `4 / 4` passed
   - `SaleDeleteSafetyTest`: `1 / 1` passed
   - `TransactionReversalEngineTest`: `4 / 4` passed
2. **Jest / React Testing Library Targeted Suites (`SKIP_PREFLIGHT_CHECK=true CI=true ./node_modules/.bin/react-scripts test`):** **14 / 14 suites PASS (`76 / 76` tests)**
   - `cashDrawerPhaseA.test.js`, `cashDrawerPhaseB.test.js`, `cashDrawerReportingIntegration.test.js`, `navigationRedesignPhase1to3.test.js`, `saleReportCrashAndFlow.test.js`, `receiptVariationDisplay.test.js`, `thermalReceipt80mm.test.js`, `phase8UniversalReportsExport.test.js`, `authSettingsMenuEntitlement.test.js`, `masterLayoutWhiteScreenFix.test.js`, `phase2SuperAdminUi.test.js`, `sidebarMenuLabels.test.js`, `topbarStoreSwitcher.test.js`, `salesDeleteConfirmation.test.js`.

### Pre-Existing Baseline Failures & Unverified Areas

| Item | Status | Classification & Root Cause |
|---|---|---|
| `Tests\Feature\SalesReportRegressionTest` (2 tests) | **NOT VERIFIED** *(failed in prior run under SQLite)* | Pre-existing baseline infrastructure mismatch: uses `DatabaseTransactions` expecting MySQL `tenants` table, whereas `phpunit.xml` sets `DB_CONNECTION=sqlite :memory:`. |
| `Tests\Feature\PaymentRemediationA34Test` (5 tests) | **NOT VERIFIED** *(failed in prior run under SQLite)* | Pre-existing baseline infrastructure mismatch: uses `DatabaseTransactions` against MySQL tables. |
| `Tests\Feature\ReceiptVariationDisplayTest` (1 test) | **VERIFIED FAIL** *(pre-existing baseline)* | Test's minimal SQLite schema omits `sales_return`, which `ProfitCalculationService::calculateSaleProfit()` queries on `GET /api/sale-info/{id}`. |
| `salesStickyAction.test.js` (5 tests) | **VERIFIED FAIL** *(pre-existing baseline)* | Tests legacy `DeleteSale` modal strings superseded by `LifecycleActionModal` in baseline commit `54fe961be`. |
| Live desktop (`1440x900`) & mobile (`375x812`) browser walkthrough | **NOT VERIFIED** | Not executed interactively against `:8000` / `:5174` during this read-only sandbox audit. |

---

## 7. Summary of Actionable Follow-Ups (Awaiting Approval)

1. **Optional Hardening (Non-Blocking for Current Reporting Release):**
   - Harden `SalesPaymentRepository::updateSalePayment()` and `SaleRepository::applySalePaymentDetails($isUpdate = true)` to enforce over-tender/overpayment guards and closed-shift protection + open-shift ledger compensating movements (**Findings P1-01, P1-02**).
   - Add an optional `include_denominations` toggle in `DocumentActionMenu` / `UniversalPdfDownload` (**Finding P2-01**) and bring `ar/sale-pdf.blade.php` to parity with `sale-pdf.blade.php` (**Finding P2-02**).
2. **Pre-Release Verification (After Approval):**
   - Run `php artisan migrate` locally to apply `2026_12_26_100001_add_historical_cash_drawer_snapshots.php`.
   - Run MySQL-backed `SalesReportRegressionTest` against local `digital_inventory_pos` and complete a quick desktop/mobile browser spot-check.
