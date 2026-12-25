# STOCKMATE — CASH DRAWER REPORTING & SALES INTEGRATION IMPLEMENTATION REPORT

**Date:** 2026-12-25  
**Repository:** `/Users/macminim4/Projects/StockMate`  
**Branch:** `main`  
**Baseline HEAD:** `54fe961be8fef291388567d2129a595b4fdf7956` (unchanged; zero commits, zero pushes)  
**Database State:** Local `digital_inventory_pos` Batch 37 preserved; pending additive migration created unexecuted

---

## 1. Existing Behavior & Problems Discovered

Before this integration pass, StockMate's Cash Drawer Phase A & B foundations persisted `sales_payments.tendered_amount`, `sales_payments.change_amount`, `sales_payments.shift_id`, `cash_counts`, `cash_count_items`, `pos_register_shifts`, and `cash_drawer_movements`, but lacked financial reporting and receipt integration:

1. **Sale Details (`SaleAPIController::saleInfo`, `SaleDetails.js`):** Omitted cashier, register/terminal, shift reference, per-payment `amount_applied`/`cash_tendered`/`change_returned`/`payment_status`, expandable historical `CashCount` denomination breakdowns, and linked refund cash movements. Installment `CashCount` rows in `SalesPaymentRepository::storeSalePayment()` were stamped with `'sale'` instead of `'sales_payment'`, preventing independent per-payment breakdown attribution across multiple cash installments.
2. **Sales List (`SaleAPIController::index`, `Sale.php`, `Sales.js`):** Lacked optional configurable columns for Amount Applied, Cash Tendered, Change Returned, Cashier, and Register/Shift, and `SaleAPIController::index`/`show`/`saleInfo`/`pdfDownload` needed `Schema::hasTable` guards for minimal SQLite test schemas.
3. **Payment Report (`PaymentReportQueryService.php`, `ReportAPIController`, `PaymentReport.js`):** Lacked a standalone store-wide Payment Report endpoint/UI and Excel export, as well as a Store filter in the UI and minor-unit summary totals separating `cash_applied` from `cash_tendered` and `change_returned`.
4. **Sales Report (`SalesReportQueryService.php`, `SaleReport.js`, `all-sale-report-excel.blade.php`):** Omitted cash vs. non-cash split columns (`cash_applied`, `cash_tendered`, `change_returned`, `non_cash_amount`, `refund_amount`), cashier/terminal/shift filters, and risked duplicating sale totals if joined naively to `sales_payments`.
5. **Receipts & Invoices (`DocumentDataService.php`, `universal-document-pdf.blade.php`, `sale-pdf.blade.php`, `sale-return-pdf.blade.php`, `PosMainPage.js`, `PrintData.js`, `PrintDataSales.js`, `SalePaymentSlipModal.js`, `A4PrintLayout.jsx`, `ThermalPrintLayout.jsx`):**
   - `PosMainPage.js::preparePrintData()` omitted `paid_amount`, `tendered_amount`, `payment_method_summary`, `payment_allocations`, and `tendered_denominations`.
   - `PrintData.js` calculated Paid as `grandTotal + changeReturn` (incorrect for over-tendered split or partial payments).
   - `sale-pdf.blade.php` and `universal-document-pdf.blade.php` omitted split payment allocations, cash received, change returned, and optional customer denomination snapshots.
6. **Cash Drawer Reports (`CashDrawerReportService.php`, `CashDrawerShiftAPIController.php`, `ShiftReconciliationView.jsx`, `RegisterReport.js`):**
   - Lacked cohesive 5-section reporting (Overview KPIs, Shift History with Shift Reference & Closing Time + pagination + Cashier/Register/Store filters, Cash Movement Ledger with pagination, Denomination Reports with Notes vs Coins + Cashier + Shift + Store, and Reconciliation with expandable Dispute History).
7. **Refund & Return Accounting (`SaleReturnRepository.php`, `SaleReturnAPIController.php`, `CashDrawerShiftService.php`):**
   - `SaleReturnRepository::applyServerComputedSaleReturnUpdate()` did not record incremental `TYPE_REFUND_CASH` ledger movements when an existing return's `paid_amount` increased on an active open shift.
   - `CashDrawerShiftService::computeUntrackedShiftCashDeltas()` needed minor-unit delta comparison per `sale_return` ID rather than skipping already-touched IDs.
8. **Historical Snapshot Integrity (`DenominationService.php`, `2026_12_26_100001_add_historical_cash_drawer_snapshots.php`):**
   - Needed permanent frozen `currency_code`, `currency_symbol`, and `label` columns (provided as an additive pending migration) with full pre-migration runtime compatibility.

---

## 2. Architecture Decisions & Research Sources

- **Industry References:**
  - ASC 606 / IFRS 15 revenue recognition principles (gross sale revenue vs. physical cash tendered vs. contra-revenue refunds).
  - National Retail Federation (NRF) standard POS till reconciliation formula: $\text{Expected Cash} = \text{Opening Cash} + \text{Cash Sales Applied} + \text{Cash In} - \text{Cash Refunds} - \text{Cash Out}$.
  - MySQL 8.x fixed-point arithmetic and Laravel `DB::transaction()` + `lockForUpdate()` pessimistic concurrency guards.
  - Laravel Authorization / DTO projection for server-side blind-closing redaction and tenant/store isolation.
- **Key Architectural Decisions:**
  - **Integer Minor Units:** All cash allocations, tendered/change math, summaries, and drawer variance calculations run in integer minor units (`DenominationService::toMinor` / `fromMinor`).
  - **Grouped Subquery Joins:** `SalesReportQueryService` aggregates `sales_payments` grouped by `sale_id` via `leftJoinSub()` so multi-payment sales never duplicate `sales.grand_total`, `discount`, or `tax_amount`.
  - **Schema-Resilient Runtime Compatibility:** Pending migration `2026_12_26_100001_add_historical_cash_drawer_snapshots.php` is left unexecuted; all reads/writes check `Schema::hasColumn()` / `Schema::hasTable()` and use deterministic fallbacks.
  - **Customer Receipt Privacy:** Customer-facing A4/Thermal/PDF documents never expose internal shift opening float, expected closing cash, cash in/out, or drawer variance.

---

## 3. Files Created or Modified

### Database (Pending Migration — Not Executed)
- `database/migrations/2026_12_26_100001_add_historical_cash_drawer_snapshots.php` — Additive nullable columns: `cash_counts.currency_code`, `cash_counts.currency_symbol`, `cash_count_items.label`.

### Backend (PHP / Laravel)
- `app/Models/Sale.php` — Added `cashCounts()`, `saleReturns()` relationships and computed cash breakdown attributes in `prepareAttributes()`.
- `app/Models/SalesPayment.php` — Added `shift()`, `paymentMethod()`, `cashDrawerMovements()` relationships and cash/shift fields in `prepareAttributes()`.
- `app/Models/SaleReturn.php` — Added `refundPaymentMethod()`, `shift()`, `cashDrawerMovements()` relationships.
- `app/Models/CashCount.php` & `app/Models/CashCountItem.php` — Added fillable snapshot fields (`currency_code`, `currency_symbol`, `label`).
- `app/Repositories/SaleRepository.php` — Fixed `currency_id` passed to `recordCashCount()`, per-row minor-unit allocation, and shift linkage.
- `app/Repositories/SalesPaymentRepository.php` — Enforced zero-due rejection, no change on partial payments, `allow_over_tender_change`, denomination enforcement, `CashDrawerMovement` posting, and per-payment `'sales_payment'` `CashCount` linkage.
- `app/Repositories/SaleReturnRepository.php` — Recorded cash refund movements on return creation and incremental `deltaPaid` cash refund movements on return updates (`applyServerComputedSaleReturnUpdate()`).
- `app/Http/Controllers/API/SaleAPIController.php` — Extended `index()`, `show()`, `pdfDownload()`, and `saleInfo()` with cashier/register/shift, `payment_allocations` (including `payment_status_label`), `payment_summary`, historical `cash_counts`, and `refund_history`, guarded with `Schema::hasTable()`.
- `app/Http/Controllers/API/SaleReturnAPIController.php` — Added incremental `deltaPaid` cash refund tracking in `markAsPaid()` and enriched `saleReturnInfo()` / `pdfDownload()`.
- `app/Http/Controllers/API/CashDrawerShiftAPIController.php` — Added `reports()` endpoint and `terminal_id`, `user_id`, and `store_id` isolation filters on `index()`.
- `app/Http/Controllers/API/ReportAPIController.php` — Added `getPaymentReport()` and `getPaymentReportExcel()`.
- `app/Services/CashDrawer/DenominationService.php` — Added `formatCashCountsForApi()` preserving historical snapshots without reconstructing missing records.
- `app/Services/CashDrawer/CashDrawerReportService.php` — Built 5-section Cash Drawer reporting (`overview`, `shifts`, `movements`, `denominations` with `by_cashier`/`by_shift`/`store_name`, `reconciliation` with audit/dispute history) with strict blind-close and tenant/store RBAC.
- `app/Services/CashDrawer/CashDrawerShiftService.php` — Fixed incremental untracked return delta calculation in `computeUntrackedShiftCashDeltas()`.
- `app/Services/Reporting/PaymentReportQueryService.php` — Created store-wide Payment Report query, filters, pagination, and minor-unit summary service.
- `app/Services/Reporting/SalesReportQueryService.php` — Extended Sales Report with grouped payment cash/non-cash subqueries and `user_id`/`terminal_id`/`shift_id` filters.
- `app/Services/Documents/DocumentDataService.php` — Extended `fromSale()` and `fromSaleReturn()` with customer-safe payment breakdown, cash received, change returned, and optional denominations.
- `app/Exports/PaymentReportExport.php`, `app/Exports/SaleReportExport.php`, `resources/views/excel/payment-report-excel.blade.php`, `resources/views/excel/all-sale-report-excel.blade.php` — Updated Excel exports with cash breakdown columns.
- `resources/views/pdf/sale-pdf.blade.php`, `resources/views/pdf/sale-return-pdf.blade.php`, `resources/views/pdf/universal-document-pdf.blade.php` — Updated PDF templates with payment method, cash received, change returned, split payment allocations, and optional denominations.
- `routes/api.php` — Added `GET /api/payment-report`, `GET /api/payment-report-excel`, and `GET /api/cash-drawer/reports`.

### Frontend (React / POS UI)
- `resources/pos/src/store/action/cashDrawerAction.js` & `resources/pos/src/store/action/salesAction.js` — Added `fetchPaymentReport`, `fetchPaymentReportExcel`, `fetchCashDrawerReports`, and `report_summary` callback handling.
- `resources/pos/src/components/sales/SaleDetails.js` — Extended Payment Details with Method, Applied, Tendered, Change, Payment Status, Cashier, Register/Shift, expandable historical Cash Denomination Breakdown (`Not recorded` fallback), and Refund & Return History.
- `resources/pos/src/components/sales/Sales.js` — Added optional configurable columns (`applied_amount`, `cash_tendered`, `change_returned`, `register_name`, `cashier_name`) persisted in `localStorage`.
- `resources/pos/src/components/report/paymentReport/PaymentReport.js` & `resources/pos/src/routes.js` — Built store-wide Payment Report page (`/user/report/report-payment`) with Store, Warehouse, Cashier, Method, Register, Shift, Status, Date Range, Search filters, summary KPIs, pagination, and Excel export.
- `resources/pos/src/components/report/saleReport/SaleReport.js` — Added Cash Retained, Cash Tendered/Change, Non-Cash, and Refunds summary cards, optional cash breakdown columns, and link to Payment Report.
- `resources/pos/src/components/report/customer-report/customer-tab/SalePayment.js` — Fixed customer payment tab field mapping (`payment.amount`, `payment.payment_date`, `sale.reference_code`).
- `resources/pos/src/components/cashDrawer/ShiftReconciliationView.jsx` & `resources/pos/src/components/report/registerReport/RegisterReport.js` — Built 5-section Cash Drawer reporting UI (Overview KPIs, Shift History with Shift Reference & Closing Time & pagination, Movement Ledger with pagination, Denomination Reports by item/cashier/shift+store, Reconciliation with expandable Dispute History), added Store/Cashier/Register/Date/Status filters, and fixed `last_name` typo in `RegisterReport.js`.
- `resources/pos/src/frontend/components/PosMainPage.js`, `resources/pos/src/frontend/components/printModal/PrintData.js`, `resources/pos/src/components/sales/PrintDataSales.js`, `resources/pos/src/frontend/components/paymentSlipModal/SalePaymentSlipModal.js`, `resources/pos/src/shared/documents/A4PrintLayout.jsx`, `resources/pos/src/shared/documents/ThermalPrintLayout.jsx` — Unified receipt/invoice payment breakdown, fixed `Paid` total in `PrintData.js`, added split payment lines and optional customer denomination breakdown.

---

## 4. Database Changes Proposed (Pending Migration)

File: `database/migrations/2026_12_26_100001_add_historical_cash_drawer_snapshots.php` (not executed per safety policy):
- `cash_counts`: adds nullable `currency_code` (`string(16)`) and `currency_symbol` (`string(16)`).
- `cash_count_items`: adds nullable `label` (`string(64)`).
- **Execution requirement:** Run `php artisan migrate --path=database/migrations/2026_12_26_100001_add_historical_cash_drawer_snapshots.php` after explicit approval; zero impact on existing rows and fully backward-compatible.

---

## 5. API & UI Changes Summary

- **New API Endpoints:**
  - `GET /api/payment-report` (filters: `start_date`, `end_date`, `store_id`, `warehouse_id`, `user_id`, `payment_type`, `terminal_id`, `shift_id`, `payment_status`, `search`, `sort`, `page`, `page[size]`)
  - `GET /api/payment-report-excel`
  - `GET /api/cash-drawer/reports` (filters: `store_id`, `warehouse_id`, `user_id`/`cashier_id`, `terminal_id`, `shift_id`, `status`, `movement_type`, `denomination_type`, `context`, `start_date`, `end_date`, `shifts_page`, `movements_page`)
- **Extended API Endpoints:**
  - `GET /api/sale-info/{sale}`, `GET /api/sales/{sale}`, `GET /api/sales`, `GET /api/sales?include_summary=1`, `GET /api/pos-shifts` (added `terminal_id` and `store_id`), `GET /api/sale-pdf-download/{sale}` (supports `?include_denominations=1`).

---

## 6. Feature-by-Feature Completion Matrix

| Feature | Audit | Implementation | Tests | Status |
|---|---|---|---|---|
| Sale Details | Complete | Complete | Complete (PHPUnit + Jest) | Complete |
| Sales List | Complete | Complete | Complete (PHPUnit + Jest) | Complete |
| Payment Report | Complete | Complete | Complete (PHPUnit + Jest) | Complete |
| Sales Report | Complete | Complete | Complete (PHPUnit + Jest) | Complete |
| Receipt / Invoice | Complete | Complete | Complete (PHPUnit + Jest) | Complete |
| Cash Drawer Reports | Complete | Complete | Complete (PHPUnit + Jest) | Complete |
| Refund Reporting | Complete | Complete | Complete (PHPUnit) | Complete |
| Historical Data | Complete | Complete (Pending migration left unexecuted) | Complete (PHPUnit + Jest) | Complete |
| Security | Complete | Complete | Complete (PHPUnit + Jest) | Complete |

---

## 7. Known Limitations, Remaining Risks & Manual Verification Steps

- **Known Limitations:**
  - Pending additive snapshot migration `2026_12_26_100001_add_historical_cash_drawer_snapshots.php` is intentionally unexecuted; until migrated, historical labels/currency symbols resolve cleanly via `DenominationService::formatLabel()` and `currency_id` relation.
  - Pre-existing MySQL-dependent `DatabaseTransactions` suites (`SalesReportRegressionTest`, `PaymentRemediationA34Test`) and `ReceiptVariationDisplayTest` (missing `sales_return` in its SQLite stub for `ProfitCalculationService`), plus legacy `salesStickyAction.test.js` (`DeleteSale` replaced by `LifecycleActionModal`), failed under the default SQLite `:memory:` config (detailed in QA Report).
  - Live interactive browser click-through against `:8000`/`:5174` was not executed in this sandboxed pass; UI behavior was verified via React Testing Library (`jsdom`) and full `npm run production` bundle compilation.
- **Manual Verification Steps (Post-Approval):**
  1. Run `php artisan migrate` to apply `2026_12_26_100001_add_historical_cash_drawer_snapshots.php` on `digital_inventory_pos`.
  2. Open POS, execute a split Card + over-tendered Cash checkout with denominations, verify thermal receipt (`PrintData`) and `Sale Details` (`/user/sales/detail/{id}`).
  3. Verify `/user/report/report-payment`, `/user/report/report-sale`, and `/user/report/register` across Admin and restricted Cashier accounts (confirming blind-close redaction).
