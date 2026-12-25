# STOCKMATE — Cash Drawer Final Audit Remediation Report

**Date:** 2026-12-25  
**Source Audit:** [STOCKMATE_CASH_DRAWER_REPORTING_FINAL_INDEPENDENT_AUDIT.md](file:///Users/macminim4/Projects/StockMate/docs/qa/STOCKMATE_CASH_DRAWER_REPORTING_FINAL_INDEPENDENT_AUDIT.md)  
**Git HEAD:** `54fe961be8fef291388567d2129a595b4fdf7956` (unchanged; zero commits or pushes performed)  
**Pending Snapshot Migration:** `database/migrations/2026_12_26_100001_add_historical_cash_drawer_snapshots.php` (unmodified and not executed)  
**Database Safety:** Zero migrations executed; zero development database modifications.

---

## 1. Remediation Status Summary

| Finding ID | Title | Status | Primary Modified Files |
|---|---|---|---|
| **P1-01** | Legacy `updateSalePayment` safety | **FIXED** | [SalesPaymentRepository.php](file:///Users/macminim4/Projects/StockMate/app/Repositories/SalesPaymentRepository.php), [SalesPaymentAPIController.php](file:///Users/macminim4/Projects/StockMate/app/Http/Controllers/API/SalesPaymentAPIController.php) |
| **P1-02** | `applySalePaymentDetails` (`$isUpdate = true`) update path | **FIXED** | [SaleRepository.php](file:///Users/macminim4/Projects/StockMate/app/Repositories/SaleRepository.php) |
| **P2-01** | Universal PDF export (`include_denominations=1`) | **FIXED** | [UniversalPdfDownload.js](file:///Users/macminim4/Projects/StockMate/resources/pos/src/shared/documents/UniversalPdfDownload.js), [DocumentActionMenu.jsx](file:///Users/macminim4/Projects/StockMate/resources/pos/src/shared/documents/DocumentActionMenu.jsx), [DocumentPrintPreview.jsx](file:///Users/macminim4/Projects/StockMate/resources/pos/src/shared/documents/DocumentPrintPreview.jsx), [SaleDetails.js](file:///Users/macminim4/Projects/StockMate/resources/pos/src/components/sales/SaleDetails.js), [UniversalDocumentController.php](file:///Users/macminim4/Projects/StockMate/app/Http/Controllers/API/UniversalDocumentController.php) |
| **P2-02** | Arabic sale PDF payment breakdown & denominations | **FIXED** | [sale-pdf.blade.php](file:///Users/macminim4/Projects/StockMate/resources/views/pdf/ar/sale-pdf.blade.php), [ar/messages.php](file:///Users/macminim4/Projects/StockMate/lang/ar/messages.php), [en/messages.php](file:///Users/macminim4/Projects/StockMate/lang/en/messages.php) |
| **P3-01** | Register details authorization (`getRegisterDetails`) | **FIXED** | [POSRegisterAPIController.php](file:///Users/macminim4/Projects/StockMate/app/Http/Controllers/API/POSRegisterAPIController.php) |

---

## 2. Detailed Remediation Notes

### A. P1-01 — Legacy `updateSalePayment` Safety (`FIXED`)
- **Files:** [SalesPaymentRepository.php](file:///Users/macminim4/Projects/StockMate/app/Repositories/SalesPaymentRepository.php#L272-L671), [SalesPaymentAPIController.php](file:///Users/macminim4/Projects/StockMate/app/Http/Controllers/API/SalesPaymentAPIController.php#L55-L71)
- **Changes:**
  - Enforced transactional row locking (`lockForUpdate()`) on `SalesPayment`, parent `Sale`, and linked `PosRegisterShift`.
  - Enforced closed-shift and closed-register protection: blocks edits when the payment's `shift_id`, prior `CashDrawerMovement` shift, covering closed `PosRegisterShift` time window, or `ApprovalWorkflowService::isSaleInClosedRegister($sale)` indicates a closed/reconciled shift.
  - Enforced minor-unit server-side allocation against remaining unpaid balance excluding reversed/reversal rows, rejecting non-cash over-tendering, rejecting partial cash payments with change, and enforcing `pos_cd_allow_over_tender_change`.
  - Validated optional checkout/change denomination breakdowns against tendered/change minor units when provided.
  - Recorded compensating `CashDrawerMovement` entries (`TYPE_SALE_CASH` for cash increases, `TYPE_PAYMENT_REVERSAL` for cash reductions or switches to non-cash) on open shifts using delta reconciliation (`targetCashMinor - baselineMinor`) so repeated identical updates never emit duplicate movements.
  - Added atomic `Cache::lock` + payload hash idempotency (`Idempotency-Key` header via controller or `idempotency_key` input), returning `409` on payload mismatch and replaying cleanly on identical retry.

### B. P1-02 — `applySalePaymentDetails` Update Path (`FIXED`)
- **File:** [SaleRepository.php](file:///Users/macminim4/Projects/StockMate/app/Repositories/SaleRepository.php#L502-L890), [SaleRepository.php](file:///Users/macminim4/Projects/StockMate/app/Repositories/SaleRepository.php#L1029-L1060)
- **Changes:**
  - Fixed non-cash over-tender check so `received_amount` cannot bypass `Only cash payment rows may exceed their applied amount for change` on create or update.
  - Enforced tenant-scoped `PaymentMethod` resolution and rejected edits targeting reversed/reversal `SalesPayment` rows.
  - Enforced closed-shift and closed-register protection on both `applySalePaymentDetails(..., true)` and the `Sale::UNPAID` deletion branch in `updateSaleCalculation`.
  - Added idempotent matching when an update omits payment `id`s and submits financially identical rows, preventing unnecessary delete/recreate cycles and duplicate ledger movements.
  - Recorded auditable compensating `TYPE_PAYMENT_REVERSAL` (`DIRECTION_OUT`) movements for removed/reduced open-shift cash payments and `TYPE_SALE_CASH` (`DIRECTION_IN`) movements for increased/replacement open-shift cash payments, while preserving historical `CashCount` denomination snapshots and validating explicit denominations if supplied on update.

### C. P2-01 — Universal PDF Export (`FIXED`)
- **Files:** [UniversalPdfDownload.js](file:///Users/macminim4/Projects/StockMate/resources/pos/src/shared/documents/UniversalPdfDownload.js#L8-L44), [DocumentActionMenu.jsx](file:///Users/macminim4/Projects/StockMate/resources/pos/src/shared/documents/DocumentActionMenu.jsx#L35-L212), [DocumentPrintPreview.jsx](file:///Users/macminim4/Projects/StockMate/resources/pos/src/shared/documents/DocumentPrintPreview.jsx#L24-L64), [SaleDetails.js](file:///Users/macminim4/Projects/StockMate/resources/pos/src/components/sales/SaleDetails.js#L133-L140), [UniversalDocumentController.php](file:///Users/macminim4/Projects/StockMate/app/Http/Controllers/API/UniversalDocumentController.php#L38-L40)
- **Changes:**
  - Added `includeDenominations` option (and `documentData.include_denominations` support) to `downloadUniversalPdf`, appending `include_denominations=1` query parameter and `include_denominations: 1` request body field only when enabled so existing exports remain unchanged.
  - Forwarded `includeDenominations` through `DocumentActionMenu` and `DocumentPrintPreview`, and wired `SaleDetails` to pass `includeDenominations={showDenominations}` so toggling the denomination breakdown panel enables server PDF denomination export.

### D. P2-02 — Arabic Sale PDF (`FIXED`)
- **Files:** [sale-pdf.blade.php](file:///Users/macminim4/Projects/StockMate/resources/views/pdf/ar/sale-pdf.blade.php#L213-L350), [ar/messages.php](file:///Users/macminim4/Projects/StockMate/lang/ar/messages.php#L93-L100), [en/messages.php](file:///Users/macminim4/Projects/StockMate/lang/en/messages.php#L93-L100)
- **Changes:**
  - Updated `resources/views/pdf/ar/sale-pdf.blade.php` preserving `<html lang="ar" dir="rtl">` and RTL formatting.
  - Added Payment Method (`طريقة الدفع`), Cash Received (`النقد المستلم`), Change Returned (`الباقي المرتجع`), Due Amount (`المبلغ المستحق`), split payment breakdown table (`تفاصيل الدفع` / `المبلغ المطبق`), and optional historical denomination breakdown (`الفئة النقدية`) when `request()->boolean('include_denominations')` is set, filtering out reversed/reversal payment rows.

### E. P3-01 — Register Authorization (`FIXED`)
- **File:** [POSRegisterAPIController.php](file:///Users/macminim4/Projects/StockMate/app/Http/Controllers/API/POSRegisterAPIController.php#L152-L265)
- **Changes:**
  - Removed `manage_pos_screen` and `manage_sale` from the cross-cashier inspection allowlist in `getRegisterDetails`, restricting inspection of other cashiers' registers strictly to `SUPER_ADMIN`, `ADMIN`, or holders of `['view_all_pos_shifts', 'approve_shift_reconciliation', 'view_sales_reports', 'manage_reports']`.
  - Added explicit handling when `$user` (`POSRegister.id`) is supplied: returns `403` for cross-tenant register IDs and `404` for nonexistent IDs rather than falling back to the actor's own shift.
  - Preserved cashier access to their own open register (`GET /api/get-register-details`) for POS screen workflows while enforcing blind-closing redaction whenever `blind_closing` setting or `is_blind_close` shift flag is active (including resolving `legacy_pos_register_id` shift links).

---

## 3. Verification Results

### Targeted PHPUnit Suites (`phpunit.xml` SQLite `:memory:`)
- **11 / 11 SQLite-compatible suites PASS (`48 / 48` tests):**
  - `tests/Feature/CashDrawerFinalAuditRemediationTest.php`: `5 / 5` passed (new targeted remediation suite covering tests 1–10 backend assertions)
  - `tests/Feature/CashDrawerReportingIntegrationTest.php`: `6 / 6` passed
  - `tests/Feature/CashDrawerPhaseAFoundationTest.php`: `11 / 11` passed
  - `tests/Feature/CashDrawerPhaseBRemediationTest.php`: `4 / 4` passed
  - `tests/Feature/SalePdfDownloadTest.php`: `2 / 2` passed
  - `tests/Feature/P0RbacSqliteTest.php`: `4 / 4` passed
  - `tests/Feature/SaleDeleteSafetyTest.php`: `1 / 1` passed
  - `tests/Feature/Lifecycle/TransactionReversalEngineTest.php`: `4 / 4` passed
  - `tests/Feature/CheckoutTransactionBarcodeIoTest.php`: `4 / 4` passed
  - `tests/Feature/UniversalDocumentPdfTest.php`: `4 / 4` passed
  - `tests/Feature/Phase8UniversalReportExportTest.php`: `3 / 3` passed
- **PHP Syntax Lint (`php -l`):** All 8 modified/added PHP files passed with zero syntax errors.

### Targeted Jest Suites (`react-scripts test`)
- **17 / 17 suites PASS (`88 / 88` tests):**
  - `cashDrawerFinalAuditRemediation.test.js` (`3 / 3` new tests for `UniversalPdfDownload`, `DocumentActionMenu`, and `SaleDetails`)
  - `universalPdfPrintSystem.test.js`, `cashDrawerReportingIntegration.test.js`, `cashDrawerPhaseA.test.js`, `cashDrawerPhaseB.test.js`, `navigationRedesignPhase1to3.test.js`, `saleReportCrashAndFlow.test.js`, `receiptVariationDisplay.test.js`, `thermalReceipt80mm.test.js`, `phase8UniversalReportsExport.test.js`, `authSettingsMenuEntitlement.test.js`, `masterLayoutWhiteScreenFix.test.js`, `phase2SuperAdminUi.test.js`, `sidebarMenuLabels.test.js`, `topbarStoreSwitcher.test.js`, `salesDeleteConfirmation.test.js`, `storeBrandingHeaderVerification.test.js`.

### Scope Not Executed (`NOT VERIFIED` Locally)
- **MySQL-backed `DatabaseTransactions` suites** (`FifoLifecycleAndCacheIntegrityTest`, `PhaseC1Batch3PricingTest`, `ProfitCalculationRegressionTest`, `SalesReportRegressionTest`, `PaymentRemediationA34Test`): Not executed against MySQL because `.env` points to the development database (`digital_inventory_pos`) and no separate isolated local MySQL test database is configured in `.env.testing` or `phpunit.xml`. Under `phpunit.xml` (`sqlite :memory:`), `FifoLifecycleAndCacheIntegrityTest` and `PhaseC1Batch3PricingTest` fail with `no such table: tenants` because they rely on `DatabaseTransactions` against an already-migrated MySQL schema.
- **Production JS bundle rebuild (`npm run production`)**: Not executed to preserve existing uncommitted compiled assets (`public/js/app.js`, `public/mix-manifest.json`); rebuild after approval before deployment.
