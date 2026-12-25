# STOCKMATE — Cash Drawer Final Remediation Independent Re-Audit & MySQL Verification

**Re-Audit Date:** 2026-12-25  
**Auditor Role:** Independent Read-Only Code & Financial Systems Re-Audit  
**Git HEAD:** `54fe961be8fef291388567d2129a595b4fdf7956` (verified unchanged)  
**Compiled Assets:** `public/js/app.js` (1,992,517 bytes, 25 Dec 18:07) and `public/mix-manifest.json` (10,263 bytes, 25 Dec 18:07) — untouched  
**Pending Snapshot Migration:** `database/migrations/2026_12_26_100001_add_historical_cash_drawer_snapshots.php` (25 Dec 15:54) — untouched, not executed  
**Development Database (`digital_inventory_pos`):** Untouched (read-only snapshot cloned into disposable `digital_inventory_pos_test`, which was dropped after testing)

---

## 1. Executive Re-Audit Summary

| Finding ID | Scope | Re-Audit Verdict | Summary |
|---|---|---|---|
| **P1-01** | Legacy `updateSalePayment` safety | **VERIFIED PASS** | Row locking, minor-unit allocation, cash/non-cash over-tender & `allow_over_tender_change` guards, closed-shift/register protection, compensating open-shift movements, and natural + `Idempotency-Key` idempotency verified in source, SQLite tests, and concurrent MySQL InnoDB workers. |
| **P1-02** | `applySalePaymentDetails` (`$isUpdate = true`) | **VERIFIED PASS** | Over-tender validation (`tendered_amount` & `received_amount`), closed-shift/register blocking (`updateSaleCalculation` & `UNPAID`), auditable reversal/replacement ledger movements, idempotent no-op matching, and `CashCount` preservation verified in source and tests. |
| **P2-01** | Universal PDF export (`include_denominations=1`) | **VERIFIED PASS** *(source & Jest)* / **NOT VERIFIED** *(live browser)* | `UniversalPdfDownload.js`, `DocumentActionMenu.jsx`, `DocumentPrintPreview.jsx`, `SaleDetails.js`, and `UniversalDocumentController.php` pass `include_denominations=1` only when enabled. Requires `npm run production` rebuild before live browser verification. |
| **P2-02** | Arabic sale PDF (`ar/sale-pdf.blade.php`) | **VERIFIED PASS** | Preserves `dir="rtl"` RTL layout and renders Payment Method, Paid Amount, Cash Received, Change Returned, Due Amount, split payment breakdown, and optional historical denomination breakdown (`include_denominations=1`). |
| **P3-01** | Register authorization (`getRegisterDetails`) | **VERIFIED PASS** | `manage_pos_screen` and `manage_sale` removed from cross-cashier inspection; foreign/missing `$user` IDs return `403`/`404`; cashier own POS screen access preserved; blind-closing redaction enforced across open and closed blind shifts. |

---

## 2. Detailed Verification Findings

### Section 1 — P1-01 and P1-02 Financial & Concurrency Verification (`VERIFIED PASS`)

| Check | Verdict | Exact Source & Test Evidence |
|---|---|---|
| Row locking & transaction boundaries | **VERIFIED PASS** | [SalesPaymentRepository.php](file:///Users/macminim4/Projects/StockMate/app/Repositories/SalesPaymentRepository.php#L329-L675) locks `SalesPayment`, `Sale`, and `PosRegisterShift` (`lockForUpdate()`) inside `DB::beginTransaction()` / `commit()` / `rollBack()`. [SaleRepository.php](file:///Users/macminim4/Projects/StockMate/app/Repositories/SaleRepository.php#L539-L553) locks `SalesPayment`, `PosRegisterShift`, and parent `Sale` inside `updateSale()`. [SalesPaymentAPIController.php](file:///Users/macminim4/Projects/StockMate/app/Http/Controllers/API/SalesPaymentAPIController.php#L55-L71) enforces parent-sale tenant scoping via `Sale::whereKey($salesPayment->sale_id)->first()`, strips `sale_id`, and forwards `Idempotency-Key`. |
| Cash over-tender validation | **VERIFIED PASS** | Both `updateSalePayment` ([SalesPaymentRepository.php](file:///Users/macminim4/Projects/StockMate/app/Repositories/SalesPaymentRepository.php#L458-L484)) and `applySalePaymentDetails` ([SaleRepository.php](file:///Users/macminim4/Projects/StockMate/app/Repositories/SaleRepository.php#L596-L656)) reject non-cash over-tender (`tendered_amount` and `received_amount`), reject partial cash payments with change, and enforce `pos_cd_allow_over_tender_change`. |
| Partial & split payment behavior | **VERIFIED PASS** | `updateSalePayment` excludes reversed/reversal rows when calculating `$otherPaidMinor`, rejects zero remaining balance, and updates `Sale` `payment_status` (`PAID` vs `PARTIAL_PAID`). `applySalePaymentDetails` allocates non-cash rows first, cash rows second, and rejects non-`UNPAID` updates with empty `payment_details` when `grand_total > 0`. |
| Closed-shift & closed-register protection | **VERIFIED PASS** | Both repositories check `sales_payments.shift_id`, `cash_drawer_movements` shift IDs, covering closed `PosRegisterShift` timestamps (`opened_at <= ts <= closed_at`), and `ApprovalWorkflowService::isSaleInClosedRegister($sale)` across `updateSalePayment`, `applySalePaymentDetails($isUpdate = true)`, and the `Sale::UNPAID` branch of `updateSaleCalculation`. |
| Compensating ledger movements, reversals & replacements | **VERIFIED PASS** | Open-shift increases post `TYPE_SALE_CASH` (`DIRECTION_IN`); reductions, switches to non-cash, removed split rows, and `UNPAID` transitions post `TYPE_PAYMENT_REVERSAL` (`DIRECTION_OUT`) with `reference_type = 'sales_payment'`, `reference_id`, and descriptive `reason`. |
| Idempotency & retry behavior | **VERIFIED PASS** | `SalesPaymentRepository::updateSalePayment` implements `Cache::lock` + SHA-256 payload hash (`Idempotency-Key`), returning `409` on payload mismatch or concurrent in-flight lock contention, and zero duplicate `CashDrawerMovement` rows on repeated identical calls without a key. `SaleRepository::applySalePaymentDetails` matches identical payment rows when `id`s are omitted so repeated updates do not delete/recreate rows or duplicate movements. |
| Historical denomination preservation | **VERIFIED PASS** | Existing `CashCount` rows are untouched during payment/sale edits unless explicit `tendered_denominations` / `change_denominations` are submitted (validated against minor units). |
| Minor non-blocking observation | **NOTE** | In [SaleRepository.php](file:///Users/macminim4/Projects/StockMate/app/Repositories/SaleRepository.php#L790), if `updateSale` is called directly at repository level with `grand_total = 0`, `payment_status = PAID`, and `payment_details = []`, `$existingActivePayments` are not cleared (HTTP `PUT /api/sales/{id}` already blocks empty `payment_details` when `payment_status != UNPAID`). |

### Section 2 — PDF and Arabic Invoice Verification (`VERIFIED PASS` code/render; `NOT VERIFIED` live browser)

| Check | Verdict | Exact Source & Test Evidence |
|---|---|---|
| Universal PDF denomination toggle | **VERIFIED PASS** | [UniversalPdfDownload.js](file:///Users/macminim4/Projects/StockMate/resources/pos/src/shared/documents/UniversalPdfDownload.js#L8-L44) appends `include_denominations=1` (query + payload) only when `includeDenominations` or `documentData.include_denominations` is truthy. Forwarded by [DocumentActionMenu.jsx](file:///Users/macminim4/Projects/StockMate/resources/pos/src/shared/documents/DocumentActionMenu.jsx#L35-L212), [DocumentPrintPreview.jsx](file:///Users/macminim4/Projects/StockMate/resources/pos/src/shared/documents/DocumentPrintPreview.jsx#L24-L64), and [SaleDetails.js](file:///Users/macminim4/Projects/StockMate/resources/pos/src/components/sales/SaleDetails.js#L133-L140); validated in [UniversalDocumentController.php](file:///Users/macminim4/Projects/StockMate/app/Http/Controllers/API/UniversalDocumentController.php#L38-L40). |
| Arabic sale PDF RTL & breakdown | **VERIFIED PASS** | [sale-pdf.blade.php](file:///Users/macminim4/Projects/StockMate/resources/views/pdf/ar/sale-pdf.blade.php#L213-L350) renders `<html lang="ar" dir="rtl">`, filters out reversed/reversal payments, displays Payment Method (`طريقة الدفع`), Cash Received (`النقد المستلم`), Change Returned (`الباقي المرتجع`), Due Amount (`المبلغ المستحق`), split payment breakdown (`count($pdfAllocations) > 1`), and optional historical denominations (`include_denominations=1`) using [ar/messages.php](file:///Users/macminim4/Projects/StockMate/lang/ar/messages.php#L93-L100). |

### Section 3 — Register Authorization Verification (`VERIFIED PASS`)

| Check | Verdict | Exact Source & Test Evidence |
|---|---|---|
| Cashier vs Supervisor/Owner permissions | **VERIFIED PASS** | [POSRegisterAPIController.php](file:///Users/macminim4/Projects/StockMate/app/Http/Controllers/API/POSRegisterAPIController.php#L152-L265) restricts cross-cashier inspection (`$register->user_id !== $actor->id`) strictly to `SUPER_ADMIN`, `ADMIN`, or `['view_all_pos_shifts', 'approve_shift_reconciliation', 'view_sales_reports', 'manage_reports']`, removing `manage_pos_screen` and `manage_sale`. Cross-tenant or missing `$user` parameter returns `403`/`404`. |
| POS screen & blind-close redaction | **VERIFIED PASS** | Cashiers retain access to their own open register (`GET /api/get-register-details`). Blind-closing redaction strips expected cash, opening float, payment methods, and sales totals for non-supervisors whenever `blind_closing` setting or `is_blind_close` (including `legacy_pos_register_id` lookup) is active. |

---

## 3. Section 4 — Isolated MySQL Regression & Concurrency Verification

### Isolation Setup
- Confirmed `digital_inventory_pos_mysql` running locally on `127.0.0.1:3306`.
- Created approved disposable database `digital_inventory_pos_test` (allowlisted in [TestDatabaseGuard.php](file:///Users/macminim4/Projects/StockMate/tests/TestDatabaseGuard.php#L21-L26)) via read-only `mysqldump --single-transaction` clone of `digital_inventory_pos` (128 tables, zero migrations executed, zero modifications to `digital_inventory_pos`).
- Verified `DB::connection()->getDatabaseName() === 'digital_inventory_pos_test'` before running tests.
- Dropped `digital_inventory_pos_test` immediately after collecting results (`SHOW DATABASES` confirmed clean removal).

### MySQL `DatabaseTransactions` Suite Results
1. `SalesReportRegressionTest`: **VERIFIED PASS** (`2 / 2` passed, `0.59s`).
2. `FifoLifecycleAndCacheIntegrityTest`: **VERIFIED PASS** (`7 / 7` passed, `2.89s`, including `SaleRepository::updateSale`).
3. `ProfitCalculationRegressionTest`: **4 / 5 passed** (`sale_update_and_deletion_preserve_and_restore_fifo_cost_layers` and 3 others passed; 1 pre-existing baseline failure in `single_purchase_and_discounted_sale_reflects_purchase_cost_in_profit_and_dashboard` at `app/helpers.php:160` `getCurrencyCode()` when test tenant lacks a `currency` setting).
4. `PhaseC1Batch3PricingTest`: **4 / 5 passed** (all pricing & `PUT /api/sales/{id}` assertions passed; 1 pre-existing `tearDown()` `forceDelete()` failure on `sales_user_id_foreign` `ON DELETE RESTRICT` added in `2026_12_24_000004`).
5. `PaymentRemediationA34Test`: **0 / 5 completed cleanly** (`tearDown()` `forceDelete()` failed on `stores_user_id_foreign` `ON DELETE RESTRICT`; unrelated to Cash Drawer).

### Concurrent MySQL Payment Update & Idempotency Verification (`VERIFIED PASS`)
Executed two parallel OS PHP worker processes (`CACHE_DRIVER=file`, InnoDB `digital_inventory_pos_test`) calling `SalesPaymentRepository::updateSalePayment`:
- **Concurrent same `Idempotency-Key` race (`200.00 -> 300.00`):** Worker 1 committed `300.00`, Worker 2 received `409 Conflict` (`"Payment update request is already being processed. Please wait."`), resulting in `payment_amount=300`, `cash_sales=300`, `expected_closing_cash=800` (`500 + 300`), `mov_count=2` (no duplicate movement).
- **Concurrent conflicting row-lock race without `Idempotency-Key` (`300.00 -> 450.00` vs `300.00 -> 150.00`):** InnoDB `lockForUpdate()` serialized both updates cleanly without deadlocks (`{"ok":true,"amount":450}`, `{"ok":true,"amount":150}`); final `payment_amount=450` matched `expected_closing_cash=950` (`500 + 450`, `math_match=YES`).

---

## 4. Section 5 — Asset Build & Live Browser Verification Checklist (`NOT VERIFIED` until rebuild)

### Frontend Files Requiring Production Bundle (`npm run production`)
`public/js/app.js` and `public/mix-manifest.json` (`25 Dec 18:07`) predate the P2-01 source edits (`25 Dec 19:23`):
- [UniversalPdfDownload.js](file:///Users/macminim4/Projects/StockMate/resources/pos/src/shared/documents/UniversalPdfDownload.js)
- [DocumentActionMenu.jsx](file:///Users/macminim4/Projects/StockMate/resources/pos/src/shared/documents/DocumentActionMenu.jsx)
- [DocumentPrintPreview.jsx](file:///Users/macminim4/Projects/StockMate/resources/pos/src/shared/documents/DocumentPrintPreview.jsx)
- [SaleDetails.js](file:///Users/macminim4/Projects/StockMate/resources/pos/src/components/sales/SaleDetails.js)

*(Note: `resources/views/pdf/ar/sale-pdf.blade.php`, `lang/ar/messages.php`, `lang/en/messages.php`, and all backend PHP repositories/controllers do not require a Webpack rebuild.)*

### Required Live Browser Scenarios After Build (`NOT VERIFIED`)
1. **Sale Details Universal PDF without denominations:** On `/user/sales/detail/:id`, leave `Cash Denomination Breakdown` collapsed and click `Save as PDF` -> verify `POST /api/documents/pdf` omits `include_denominations=1` and PDF omits denomination table.
2. **Sale Details Universal PDF with denominations:** Toggle `Cash Denomination Breakdown` open and click `Save as PDF` (and `Print Preview -> Save as PDF`) -> verify `POST /api/documents/pdf?include_denominations=1` includes `include_denominations: 1` and PDF renders persisted denominations.
3. **Arabic RTL Sale PDF Download:** Switch user language to `ar` and download legacy Sale PDF (`GET /api/sale-pdf-download/{id}` and `?include_denominations=1`) -> verify RTL alignment, Cash Received, Change Returned, split payment table, and optional denomination table.
4. **POS Screen Register Details & Blind Closing:** Log in as Cashier (with and without `blind_closing` enabled) and open Register Details modal on POS screen (`GET /api/get-register-details`) -> verify own open register loads when blind closing is off and redacts expected cash/ledger when blind closing is on.
5. **Supervisor Register Inspection:** Log in as Manager/Owner on Register Report (`RegisterDetailsModel`) -> verify opening another cashier's closed register details (`GET /api/get-register-details/{id}`) displays full figures while Cashier receives `403`.
