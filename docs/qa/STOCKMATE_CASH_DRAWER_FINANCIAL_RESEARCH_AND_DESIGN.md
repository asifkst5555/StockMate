# STOCKMATE — CASH DRAWER FINANCIAL RESEARCH & DESIGN SPECIFICATION

**Date:** 2026-12-25  
**Scope:** Accounting Definitions, Split-Payment Allocation, Refund Reconciliation, Fixed-Point Precision, Concurrency, and Reporting Models

---

## 1. Researched Industry Standards & References

This design reconciles retail POS accounting standards, revenue recognition principles, and relational database best practices against StockMate's current schema:

1. **Revenue Recognition & Refunds (ASC 606 / IFRS 15 Principles):**
   - Gross sale consideration (`grand_total`) is recognized when the sale completes; customer cash handed over (`tendered_amount`) is **not** revenue—the cash asset increase equals net cash kept (`tendered_amount - change_returned = amount_applied`).
   - Change returned is a simultaneous physical currency swap (over-tender minus physical change handed back) and must **never** appear as sales revenue or negative expense.
   - Cash refunds and returns reduce expected cash in the drawer (`Cash Refunds`) and are tracked as contra-revenue / settlement outflows tied to the original sale and return reference.
2. **POS Retail Cash Drawer Formula (National Retail Federation / Standard POS Till Reconciliation):**
   $$\text{Expected Closing Cash} = \text{Opening Float} + \text{Net Cash Sales Retained} + \text{Cash In} - \text{Cash Refunds Out} - \text{Cash Out}$$
   Where for every cash sale payment entry:
   $$\text{Net Cash Retained} = \text{Cash Tendered} - \text{Change Returned} = \text{Cash Amount Applied}$$
   *(Reversals/voids enter via signed compensation/reversal ledger movements—historical payment rows remain immutable.)*
3. **Database Fixed-Point Accounting (MySQL 8.x Precision Math & Integer Minor Units):**
   - `DECIMAL(M, D)` exact arithmetic or integer minor units (`BIGINT`/`INT` multiplied by $10^{\text{decimal\_places}}$, default $100$) avoids IEEE-754 binary floating-point rounding drift (`0.1 + 0.2 != 0.3`).
   - Allocation remainders in split tender follow exact minor-unit conservation: $\sum \text{applied}_i \le \text{remaining\_due}$ (except when a single valid cash row has over-tender converted to `change_amount = tendered - applied`).
4. **Laravel Pessimistic Locking & API Serialization (`lockForUpdate`, API Resources):**
   - Shift balance mutations and payment allocations lock the target `PosRegisterShift` / `Sale` / `SaleReturn` row within `DB::transaction()` using `lockForUpdate()`.
   - API responses pass explicit redacted DTOs/Resources so blind-closed shifts strip sensitive columns server-side rather than filtering in the client.

---

## 2. Canonical Financial Definitions in StockMate

| Concept | Database Source | Mathematical Rule |
|---|---|---|
| **Grand Total** | `sales.grand_total` | Sale total after discounts, order tax, and shipping. |
| **Amount Applied** | `sales_payments.amount` | Portion applied to reduce outstanding sale due. Revenue-settling payment amount. |
| **Cash Tendered** | `sales_payments.tendered_amount` (fallback `received_amount`, `amount`) | Physical currency handed over by the customer on a cash payment row (`>= amount` for cash; `= amount` for non-cash). |
| **Change Returned** | `sales_payments.change_amount` | Physical cash returned to customer (`max(0, cash_tendered - cash_applied)`). Zero for non-cash and zero on partial/unsettled payments. |
| **Outstanding Due** | `max(0, grand_total - sum(active applied payments))` | Remaining balance owed on the sale. Never negative. |
| **Non-Cash Payment** | `sales_payments` where method is Card, Bank Transfer, Cheque, Mobile/Other (`!= cash`) | Treated as `amount_applied` (`tendered = amount`, `change = 0`). Does not enter physical drawer expected balance. |
| **Refund Outflow (Cash)** | `sales_return` + `cash_drawer_movements (type = refund_cash)` | Cash paid out to customer on returns; reduces `Expected Closing Cash`. |

### Concrete Calculation Scenarios

#### Scenario 1: Exact Cash Payment
- Grand Total = `1,350.00`, Cash Applied = `1,350.00`, Cash Tendered = `1,350.00`, Change = `0.00`, Due = `0.00`.
- Cash Drawer `Net Cash Retained` = `1,350.00 - 0.00 = 1,350.00`.

#### Scenario 2: Cash Over-Tender
- Grand Total = `1,350.00`, Cash Tendered = `1,500.00` (e.g., 1x `1,000` + 1x `500`), Cash Applied = `1,350.00`, Change Returned = `150.00`, Due = `0.00`.
- Report Payment Applied = `1,350.00`, Cash Tendered = `1,500.00`, Change Returned = `150.00`.
- Cash Drawer Expected Balance increases by `+1,350.00` (NOT `+1,500.00`).

#### Scenario 3: Split Payment (Card + Cash)
- Grand Total = `1,350.00`.
- Allocation 1 (Card): Applied = `800.00`, Non-Cash = `800.00`, Cash Tendered = `0.00`, Change = `0.00`.
- Allocation 2 (Cash): Cash Tendered = `600.00`, Applied = `550.00`, Change Returned = `50.00`.
- Sale Total Paid = `800.00 + 550.00 = 1,350.00`, Due = `0.00`.
- Cash Drawer Expected Balance increases only by `+550.00`.

#### Scenario 4: Subsequent Installment & Overpay Prevention
- Sale Grand Total = `1,000.00`, Initial Partial Cash Payment = `400.00` -> Remaining Due = `600.00`.
- Installment Payment (`storeSalePayment`): Customer tenders Cash `700.00`:
  - Remaining Due = `600.00`.
  - If `allow_over_tender_change = true`: `amount (applied)` = `600.00`, `tendered_amount` = `700.00`, `change_amount` = `100.00`. Sale becomes `PAID`, Due = `0.00`.
  - If `allow_over_tender_change = false` and `700.00 > 600.00`: rejected with `422`.
  - If `remaining_due == 0`: any non-zero payment attempt MUST be rejected (`422`), eliminating silent excess overpayment.
  - Partial installment (`applied < remaining_due`): change MUST be `0.00`; cannot tender excess change on an unsettled sale.

#### Scenario 5: Partial-to-Full Cash Refund
- Return Grand Total = `850.00`, Refund Paid on Creation = `500.00` (`delta = +500.00` -> `TYPE_REFUND_CASH = 500.00`).
- Later `markAsPaid()` pays full `850.00` -> New paid delta = `850.00 - 500.00 = +350.00`.
- Ledger records incremental `TYPE_REFUND_CASH` of `350.00` (total `850.00` across two append-only movement rows); reconciliation avoids double-counting by comparing recorded `SUM(amount)` for `(reference_type='sale_return', reference_id=id)` vs `paid_amount` rather than skipping the return ID outright!

---

## 3. Historical Integrity & Schema Compatibility Design

### Current Batch 37 Snapshot Capabilities
- `cash_counts` captures `shift_id`, `cash_drawer_movement_id`, `count_context`, `reference_type`, `reference_id`, `currency_id`, `total_amount`, `total_amount_minor`, `counted_by`, `counted_at`.
- `cash_count_items` captures `denomination_id` (`nullOnDelete`), `denomination_value`, `value_minor`, `denomination_type`, `quantity`, `subtotal`, `subtotal_minor`.
- **Immunity to Current Settings Edits:** Because `denomination_value`, `value_minor`, `denomination_type`, `quantity`, `subtotal`, and `subtotal_minor` are copied onto `cash_count_items` at transaction time, editing/disabling currency denominations later does **not** alter historical math or breakdowns.
- **Label & Currency Fallback:** When `denomination_id` is null or its label changed, runtime serialization falls back to `$item->denomination?->label ?? DenominationService::formatLabel($item->denomination_value, $currencySymbol)` and NEVER reconstructs missing quantities from current settings (`Not recorded` displayed if zero `CashCount` exists).
- **Optional Pending Additive Migration:** To snapshot explicit display `label` and `currency_code`/`currency_symbol` permanently on new transactions, we provide a pending additive migration adding nullable `cash_count_items.label`, `cash_counts.currency_code`, and `cash_counts.currency_symbol`. All runtime reads/writes guard these columns with `Schema::hasColumn(...)` so both pre- and post-migration schemas run identically without error.

---

## 4. Reporting Data Contracts & Security Model

1. **Sale Details (`GET /api/sale-info/{id}`, `GET /api/sales/{id}`):**
   - Adds `cashier` (`id`, `first_name`, `last_name`), `register` (`terminal_id`, `terminal_name`, `terminal_code`, `shift_id`, `shift_reference`), `payment_summary` (`grand_total`, `applied_total`, `cash_applied_total`, `non_cash_applied_total`, `cash_tendered_total`, `change_returned_total`, `due_amount`, `refunded_total`), enriched per-payment allocations (with `payment_method_name`, `is_cash`, `amount_applied`, `cash_tendered`, `change_returned`, `payment_status_label`, `cashier_name`, `terminal_name`, `shift_reference`, `denominations` snapshot or `null`), and `refund_history` (`sale_returns` + refund movements).
2. **Payment Report (`GET /api/payment-report`, `GET /api/payment-report-excel`):**
   - Queries `sales_payments` scoped to active tenant/store (`Sale::lifecycleActive()`), filters: `start_date`, `end_date`, `warehouse_id`, `user_id` (cashier), `payment_type` / method, `terminal_id`, `shift_id`, `payment_status`, `search`.
   - Summary computed in minor units (`total_applied`, `cash_applied`, `cash_tendered`, `change_returned`, `non_cash_applied`, `outstanding_due`, `payment_count`) without summing cash tendered into applied revenue, and avoiding duplicate `due_amount` when multiple payments share one `sale_id`.
3. **Sales Report (`GET /api/sales`, `GET /api/sales-report-excel`):**
   - Extends `SalesReportQueryService` with `cash_applied`, `cash_tendered`, `change_returned`, `non_cash_amount`, `refund_amount`, `cashier_name`, `terminal_name`, `shift_reference`, and filters `user_id`, `terminal_id`, `shift_id` using pre-grouped `sales_payments` & `sales_return` subqueries.
4. **Cash Drawer Reports (`GET /api/cash-drawer/reports`):**
   - Returns unified payload for Sections A (Overview KPIs), B (Paginated Shift History), C (Paginated Cash Movement Ledger), D (Denomination Report: Notes vs Coins, Cashier, Shift, Store), E (Reconciliation & Dispute History), strictly enforced by `manage_reports` / Cash Drawer permissions, tenant/store isolation, and per-shift `CashDrawerShiftService::isBlindClosedForUser()` redaction!
5. **Blind-Close Redaction Across Reports:**
   - Any shift in `Cash Drawer Reports` or `POSRegister` where `isBlindClosedForUser($shift, $user)` is true omits/redacts `expected_closing_cash`, `cash_variance`, `opening_float`, `expected_cash_sales`, `cash_refunds`, `cash_in`, `cash_out`, and Section A/D sensitive totals for non-supervisor cashiers.
