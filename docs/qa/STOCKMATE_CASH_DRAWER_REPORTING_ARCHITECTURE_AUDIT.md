# STOCKMATE — CASH DRAWER REPORTING ARCHITECTURE AUDIT

**Date:** 2026-12-25  
**Repository:** `/Users/macminim4/Projects/StockMate`  
**Branch:** `main`  
**Baseline HEAD:** `54fe961be8fef291388567d2129a595b4fdf7956`  
**Local Schema State:** Batch 37 applied (Lifecycle & Cash Drawer Phase A/B foundation migrations applied on local `digital_inventory_pos`; no additional migrations executed during this task)

---

## 1. Executive Summary

This architecture audit inspects the existing StockMate POS sales, payment allocation, Cash Drawer shift/denomination ledger, return/refund handling, reporting queries, receipt/PDF rendering, and React UI to identify gaps before integrating complete financial reporting across StockMate POS.

### High-Level Findings

1. **Financial Core Exists Partially, Reporting Surface Lagging:** `sales_payments` already stores `amount` (applied), `received_amount`, `tendered_amount`, `change_amount`, `shift_id`, `entry_type`, `reverses_payment_id`, `lifecycle_state`, and `lifecycle_reason`. `cash_counts`, `cash_count_items`, `pos_register_shifts`, `pos_register_terminals`, and `cash_drawer_movements` already capture shift/denomination history. However, almost none of this metadata is exposed to Sale Details, Sales List, Payment Report, Sales Report, Register Report, or customer Receipts/PDFs.
2. **Sale Details Endpoint & UI Omit Payment Metadata and Denominations:** `SaleAPIController::saleInfo()` loads only `saleItems`, `warehouse`, `customer`, and raw `payments`—omitting `user` (cashier), `payments.shift.terminal`, `cashCounts.items`, and linked `saleReturns` / refund ledger movements. `SaleDetails.js` only renders 4 columns (`Date`, `Reference`, `Payment Type`, `Amount`).
3. **Standalone Store-Wide Payment Report Missing:** No dedicated Payment Report endpoint or UI route exists for the store. Only `getCustomerPaymentsReport` (`ReportAPIController::getCustomerPaymentsReport()`) exists for per-customer inspection, and its frontend (`SalePayment.js`) reads wrong nested keys (`sale.sale.paid_amount`, `sale.sale.payment_type`, `sale.sale.date`) and omits cashier, register, shift, tendered, change, and due fields.
4. **Sales Report & Excel Export Omit Cash Breakdown and Cashier/Shift Filters:** `SalesReportQueryService` aggregates only `grand_total`, `paid_amount`, `due_amount`, `discount`, `tax_amount`, and aggregate `return_amount`. It omits `cash_applied`, `cash_tendered`, `change_returned`, `non_cash_amount`, `refund_amount`, and filters for cashier (`user_id`), register/terminal, and shift.
5. **Installment & Update Payment Gaps (`SalesPaymentRepository` / `SaleRepository`):**
   - `SalesPaymentRepository::storeSalePayment()` permits overpayment when `remainingDue == 0`, allows change calculation on partial payments, ignores `allow_over_tender_change`, records no `CashCount` denomination snapshots, and passes no `Idempotency-Key`.
   - `SaleRepository::applySalePaymentDetails()` passes `currencyId = null` to `recordCashCount()` instead of resolving `$activeShift?->currency_id`, and skips `shift_id`/`CashCount`/`CashDrawerMovement` creation when `$isUpdate === true`.
6. **Return & Refund Ledger Accounting Bugs:**
   - Partial-to-full return settlement (`SaleReturnAPIController::markAsPaid()`) skips recording `deltaPaid` if any `TYPE_REFUND_CASH` movement already exists on the shift, and `CashDrawerShiftService::computeUntrackedShiftCashDeltas()` skips any return ID present in `$trackedReturnIds` (ignoring incremental delta).
   - `SaleReturnRepository::updateSaleReturn()` and `SaleLifecycleHandler::executeSaleReturn()` do not consistently post refund cash movements when payment status transitions occur or when the original sale's shift is closed.
7. **Historical Snapshot Fragility:** `CashCountItem` stores `denomination_id` (`ON DELETE SET NULL`), `denomination_value`, `value_minor`, `denomination_type`, `quantity`, `subtotal`, `subtotal_minor`, but lacks a frozen `label` snapshot column and `CashCount` lacks frozen `currency_code`/`currency_symbol` snapshot columns. Changing or deleting denomination labels later can lose display labels unless derived safely or snapshotted.
8. **Receipts & PDFs Omit Tendered/Change/Split Details:** `DocumentDataService::fromSale()`, `universal-document-pdf.blade.php`, `sale-pdf.blade.php`, `sale-return-pdf.blade.php`, `A4PrintLayout.jsx`, `ThermalPrintLayout.jsx`, `PrintData.js`, `PrintDataSales.js`, and `SalePaymentSlipModal.js` omit complete cash tendered, change returned, per-payment split breakdown, cashier/terminal reference, and optional denominations.
9. **Register Report & Blind-Close UI Gaps:** `RegisterReport.js` has a typo (`user.last_namez`), misconfigured `DocumentActionMenu` attributes, and omits terminal, shift, expected closing cash, variance, cash in/out, and refunds. `ShiftReconciliationView.jsx` receives `cash_counts` from `GET /api/pos-shifts/{id}` but never renders denomination tables or dedicated Cash Movement Ledger / Denomination Report sections.

---

## 2. Area-by-Area Detailed Audit

### A. Sales and Payment Architecture

| Component | Observed Behavior | Gap / Defect |
|---|---|---|
| `app/Models/Sale.php` | Defines `customer()`, `user()`, `warehouse()`, `saleItems()`, `payments()`, `dueAmount()`. Lacks `shift()`, `terminal()`, `cashCounts()`, `saleReturns()` helpers. | No direct access to shift/register/denomination/return graph from `Sale`. `Sale::prepareAttributes()` exposes `grand_total`, `paid_amount`, `payment_type`, `payment_status`, `received_amount`, `tendered_amount`, `change_amount` inconsistently vs `payments`. |
| `app/Models/SalesPayment.php` | `prepareAttributes()` exposes `amount`, `received_amount`, `tendered_amount`, `change_amount`, `shift_id`, `entry_type`, `reverses_payment_id`, `lifecycle_state`. Lacks `shift()`, `terminal()`, `cashDrawerMovements()` Eloquent relations. | Related shift/register/cash-movement context cannot be eager-loaded cleanly in listings or payment reports. |
| `app/Repositories/SaleRepository.php` | `applySalePaymentDetails()` splits multi-payment allocations, validates denominations via `CashDrawerShiftService`, creates `CashCount` + `CashDrawerMovement` for cash allocations. | 1) Passes `currencyId = null` to `recordCashCount()`. 2) Skips `shift_id`, `CashCount`, and cash drawer movement on `$isUpdate === true`. 3) Links `cash_count_id` only to index 0 cash movement if multiple cash rows exist. |
| `app/Repositories/SalesPaymentRepository.php` | `storeSalePayment()` creates `SalesPayment` installments; `updateSalePayment()` edits row amounts directly. | 1) Allows overpayment when `remainingMinor == 0` (`due` already 0). 2) Allows change when payment is partial (`applied < remaining`). 3) Ignores `allow_over_tender_change` setting. 4) Does not capture denominations or `Idempotency-Key`. 5) `updateSalePayment()` mutates row without compensating ledger movement or `received_amount` update. |
| `app/Services/SaleIdempotencyService.php` | Enforces idempotent sale creation and payload digest checks. | Works with Batch 37 schema and remediation payload normalization; relies on `sales_payments` consistency. |

### B. Cash Drawer & Historical Snapshot Architecture

| Component | Observed Behavior | Gap / Defect |
|---|---|---|
| `app/Models/CashCount.php` | Contexts: `CONTEXT_OPENING`, `CONTEXT_CLOSING`, `CONTEXT_RECOUNT`, `CONTEXT_CASH_IN`, `CONTEXT_CASH_OUT`, `CONTEXT_CHECKOUT_TENDERED`, `CONTEXT_CHECKOUT_CHANGE`, `CONTEXT_SAFE_DROP`. Stores `currency_id` (FK to `currencies`). | No `currency_code`/`currency_symbol` snapshot on `cash_counts` itself; if store currency changes, old counts referencing `currency_id` still join to current `currencies` row if active row was edited in place, OR null out if deleted. |
| `app/Models/CashCountItem.php` | Stores `denomination_id` (`ON DELETE SET NULL`), `denomination_value`, `value_minor`, `denomination_type`, `quantity`, `subtotal`, `subtotal_minor`. | No `label` snapshot column. `CashCountItem` preserves numeric `denomination_value` and `value_minor` permanently (safe against setting deletions), so runtime fallback formatting (`DenominationService::formatLabel`) preserves numeric value even if `denomination_id` is null, while an additive pending migration can snapshot `label` going forward. |
| `app/Services/CashDrawer/CashDrawerShiftService.php` | Computes expected closing cash, variance, blind-close redaction (`isBlindClosedForUser`), movement ledger (`recordMovement`), shift opening/closing/reconciliation. | 1) `computeUntrackedShiftCashDeltas()` skips any `sale_return.id` found in `$trackedReturnIds`, dropping subsequent partial->full settlement deltas on the same return. 2) `getShiftSummary()` / `show()` exposes `cash_counts` only inside single-shift endpoint without normalized denomination aggregation report across shifts. |
| `app/Http/Controllers/API/CashDrawerShiftAPIController.php` | Exposes `pos-shifts` list, `current`, `show`, `open`, `close`, `movements`, `reconcile`, `events`, plus supervisor redaction rules. | Blind-close redaction exists on existing 5 endpoints; any new Cash Drawer Report endpoint MUST enforce identical RBAC, blind-close redaction, and tenant/store isolation. |

### C. Sale Details UI & Controller

| Component | Observed Behavior | Gap / Defect |
|---|---|---|
| `app/Http/Controllers/API/SaleAPIController.php` (`saleInfo`, `show`) | Loads `saleItems`, `warehouse`, `customer`, `payments`. Checks `Product::canViewProductCost()` for cost/profit redaction. | Missing eager loads/DTO fields for `user` (cashier), `payments.paymentMethod`, `payments.shift.terminal`, `cashCounts.items.denomination`, `saleReturns`, and refund ledger movements. |
| `resources/pos/src/components/sales/SaleDetails.js` | Shows Customer Info, Company Info, Invoice Info, Order Summary, 4-col Payment Details (`Date`, `Reference`, `Payment Type`, `Amount`), Grand Total/Cost/Profit. | Missing Payment Method Name, Amount Applied, Cash Tendered, Change Returned, Payment Status, Cashier, Register/Terminal, Shift Reference, expandable historical Cash Denomination Breakdown (`Not recorded` if unavailable), and linked Refund Cash Movements. |

### D. Reporting Architecture

| Component | Observed Behavior | Gap / Defect |
|---|---|---|
| **Sales List (`Sales.js`)** | Renders paginated sales via `GET /api/sales`. Uses static fixed column set. | Lacks optional configurable columns for Payment Method, Amount Applied, Cash Tendered, Change Returned, Payment Status, Cashier, Register without crowding default mobile/desktop view. |
| **Payment Report** | Only per-customer `getCustomerPaymentsReport()` exists; UI `SalePayment.js` uses wrong response keys (`sale.sale.*`). | Need full store-wide `GET /api/payment-report` (with Excel/export compatibility), filters (date range, store, warehouse, cashier, payment method, register, shift, payment status), and minor-unit summary totals that distinguish `amount_applied`, `cash_tendered`, `change_returned`, and `outstanding_due`. |
| **Sales Report (`SalesReportQueryService.php` + `SaleReport.js` + `SaleReportExport.php`)** | Aggregates `sales` joined to subquery `sales_payments (SUM(amount))` and separate `sales_return` sum. | No multi-payment cash vs non-cash split columns (`cash_applied`, `cash_tendered`, `change_returned`, `non_cash_amount`, `refund_amount`), no cashier/register/shift filters, and Excel export missing cash columns. Must aggregate payment subqueries grouped by `sale_id` so multi-payment rows never duplicate `sales.grand_total`. |
| **Register & Cash Drawer Report (`RegisterReport.js`, `ShiftReconciliationView.jsx`, `POSRegisterAPIController.php`)** | `RegisterReport.js` has tab 1 (`Legacy Register Report` with `user.last_namez` typo and broken `DocumentActionMenu` attributes) and tab 2 (`ShiftReconciliationView`). | Lacks the 5 cohesive reporting sections: A. Overview KPIs, B. Shift History, C. Cash Movement Ledger, D. Denomination Reports (Notes vs Coins, Cashier, Shift, Store), E. Reconciliation & Dispute History with filters & pagination + strict blind-close/RBAC enforcement. |

### E. Receipt, Invoice & PDF Architecture

| Component | Observed Behavior | Gap / Defect |
|---|---|---|
| `DocumentDataService.php` | `fromSale()` maps only `payment.paid` and `payment.due`. `fromSaleReturn()` omits payment/refund summary. | Missing `tendered`, `change`, per-payment allocations, payment method labels, cashier, terminal/register, optional denominations. |
| `universal-document-pdf.blade.php` | Renders `items` + `summary` (`subtotal`, `discount`, `tax`, `shipping`, `grandTotal`). | Completely omits `$doc['payment']` block (Paid/Tendered/Change/Due/Allocations)! |
| `sale-pdf.blade.php` & `sale-return-pdf.blade.php` | `sale-pdf.blade.php` prints `paid_amount` only when `payment_status == PAID`. Neither displays cash tendered, change returned, payment method(s), or refund settlement method. | Customer-facing A4 PDF omits payment method breakdown, cash received, change returned, and partial payment amounts. |
| Frontend Print (`PrintData.js`, `PrintDataSales.js`, `SalePaymentSlipModal.js`, `A4PrintLayout.jsx`, `ThermalPrintLayout.jsx`) | `PrintDataSales.js` checks `changeReturn` (undefined from `saleInfo()`), falls back cashier to `localStorage`. `PrintData.js` shows single payment type only. `A4PrintLayout` / `ThermalPrintLayout` show only `paid` and `due`. | Must unify clean customer-facing receipt fields (`Grand Total`, `Cash Received` / `Tendered`, `Change Returned`, `Payment Method` / split lines, optional customer denomination block) while **never leaking** internal drawer balances or variance on customer receipts. |

### F. Refund and Return Accounting

| Component | Observed Behavior | Gap / Defect |
|---|---|---|
| `SaleReturnAPIController::markAsPaid()` | Skips recording ledger `deltaPaid` if any `TYPE_REFUND_CASH` movement already exists for `sale_return_id` + `shift_id`. | If a return is paid partially first (`500`) and marked fully paid later (`850`), the remaining `350` refund never hits the cash drawer ledger! |
| `CashDrawerShiftService::computeUntrackedShiftCashDeltas()` | Collects all `reference_id`s where `movement_type = TYPE_REFUND_CASH` and skips matching return rows. | Any subsequent unpaid->paid delta on the same return is dropped from expected closing cash reconciliation. |
| `SaleLifecycleHandler::executeSaleReturn()` | Skips ledger cash-out if original sale's `shift_id` is closed. | Reversal/refund paid in cash during the active drawer shift must record against the acting user's active shift (if applicable) without mutating historical closed shifts. |

---

## 3. Architecture Decisions

1. **Runtime Compatibility Without Unapplied Migration Dependency:** Because per safety constraints we must NOT run `php artisan migrate` against `digital_inventory_pos` until explicitly approved, **all production code paths implemented in this phase will operate cleanly against the existing Batch 37 database schema**. Where optional snapshot hardening columns (`cash_count_items.label`, `cash_counts.currency_code`, `cash_counts.currency_symbol`) are helpful long-term, they will be placed in an **additive pending migration file** and every read/write reference will guard cleanly with `Schema::hasColumn(...)` plus deterministic fallbacks (`DenominationService::formatLabel`, store/currency relation).
2. **Authoritative Integer Minor Units:** All cash tender, applied, change, refund, denomination, and variance math is computed in integer minor units (`int`, matching `DenominationService::toMinor()` / `fromMinor()`) to eliminate floating-point drift.
3. **Subquery Pre-Aggregation in Reports:** When joining `sales` to `sales_payments`, `cash_drawer_movements`, or `sales_return`, SQL queries MUST pre-aggregate child tables per `sale_id` (via `leftJoinSub(..., groupBy('sale_id'))`) so a multi-payment or multi-return sale never duplicates `sales.grand_total`, `sales.discount`, or `sales.tax_amount`.
4. **Customer Privacy vs Internal Ledger Separation:** Customer invoices/receipts show payment allocations, cash received/tendered, change returned, and optionally transaction tendered denominations—never internal shift opening cash, expected closing cash, cash in/out, or shift variance.
5. **Blind Closing & Cross-Tenant Enforcement:** All reporting endpoints reuse `PosRegisterShift` / `CashDrawerShiftService::isBlindClosedForUser()` and `tenant_id` / `warehouse_id` / store scopes on the backend; unauthorized cashiers never receive hidden ledger totals, expected cash, or variance.
6. **Navigation Cleanliness:** Expose `Payment Reports` cleanly inside `ReportsSecondaryNav.jsx` (existing report tabs) and enhance existing `Register Report` (`ShiftReconciliationView.jsx` / `RegisterReport.js`) rather than modifying protected Sidebar Phase 1–3 core navigation structure.
