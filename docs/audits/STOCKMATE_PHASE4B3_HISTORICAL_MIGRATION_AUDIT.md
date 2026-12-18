# StockMate Phase 4B-3 — Historical Migration Architecture Audit

**Mode:** READ-ONLY Architecture Audit (Zero code, schema, or data changes)  
**Date:** 2026-12-02

---

## 1. Executive Summary

Historical transaction migration (`historical_migration` mode) allows onboarding stores to import closed historical Sales, Sales Payments, Sales Returns, Purchases, Purchase Returns, Expenses, and Cash Registers while **preserving original dates, invoice references, four-price tiers (`price_type`), unit prices, and sale-time costs (`product_cost`)**, **without re-deducting current live stock** or **double-counting opening balances as new revenue/purchases**.

---

## 2. Repository & Side-Effect Audit

### 2.1 `SaleRepository` (`app/Repositories/SaleRepository.php`)
- **Live Checkout Side Effects:**
  - Creates `Sale` and `SaleItem` rows, computes `sub_total`, order `discount`, `tax_amount`, `shipping`, and `grand_total`.
  - Creates `SalesPayment` rows and updates `sales.paid_amount` / `sales.payment_status`.
  - Locks `manage_stocks` via `StockMovementService::lockStockRows()` and calls `StockMovementService::decrease()` (creating `'sale'` `StockMovement` rows).
  - Dispatches email/SMS notifications outside the DB transaction.
- **Historical Migration Requirement:**
  - Must **bypass** `StockMovementService::decrease()` and email/SMS notifications when `skip_live_stock_deduction = true` (default for closed historical sales imported alongside Opening Stock).
  - Must preserve original `date`, `reference_code`, `price_type` (`mrp`/`showroom`/`wholesale`/NULL), `product_price`, `net_unit_price`, `product_cost`, `discount`, `tax_amount`, and `payment_status`.

### 2.2 `PurchaseRepository` (`app/Repositories/PurchaseRepository.php`)
- **Live Side Effects:**
  - Creates `Purchase` and `PurchaseItem` rows; when `status == Purchase::RECEIVED`, increments `ManageStock` and records `'purchase'` `StockMovement` via `StockMovementService`.
- **Historical Migration Requirement:**
  - Must **bypass** `StockMovementService::increase()` for closed historical purchases (`skip_live_stock_mutation = true`).
  - Note: StockMate stores supplier payment totals (`paid_amount`, `payment_status`, `payment_type`) directly on `purchases` (no separate `supplier_payments` table exists).

### 2.3 `SaleReturnRepository` & `PurchaseReturnRepository`
- **Live Side Effects (`SaleReturnRepository.php`, `PurchaseReturnRepository.php`):**
  - Links `SaleReturn` to parent `Sale` (`sale_id`) and `PurchaseReturn` to parent `Purchase` (`purchase_id`), enforces return quantity limits, and mutates `ManageStock` via `StockMovementService` when `status == RECEIVED`.
- **Historical Migration Requirement:**
  - Must resolve parent `Sale` / `Purchase` via `external_ref` or `reference_code` mapping before inserting return items, and bypass live stock mutation for closed historical returns.

### 2.4 `Expense` & `POSRegister`
- `Expense` (`app/Models/Expense.php`): Standalone expense ledger (`date`, `warehouse_id`, `expense_category_id`, `amount`, `reference_code`, `title`, `details`). No stock side effects.
- `POSRegister` (`app/Models/POSRegister.php`): Shift cash drawer summary (`user_id`, `cash_in_hand`, `closed_at`, `cash_in_hand_while_closing`, `bank_transfer`, `cheque`, `other`, `total_sale`, `total_return`, `total_amount`).

---

## 3. Modules Flagged as Unsupported / Requiring Special Handling

1. **Standalone `income` Module:** StockMate has **no** `incomes` or `financial_transactions` table in the database schema. Revenue is derived from `sales` and `sales_payments`. Therefore, standalone `income` historical import **cannot** be supported without a dedicated schema migration (flagged out of scope for Phase 4B-3 unless explicitly approved).
2. **Standalone `supplier_payments` Table:** Does **not** exist; supplier payment amounts must be imported onto `purchases.paid_amount` and `purchases.payment_status`.
3. **Opening Balances vs. Revenue/Purchases:** Opening Customer Dues (`OB_CUST_*`) and Supplier Payables (`OB_SUPP_*`) must carry an explicit `is_opening_balance` / `OB_` reference marker so revenue/COGS/purchase reports exclude opening balances from period revenue and purchases.

---

## 4. External Reference Mapping, Duplicate Prevention & Rollback

- **External Reference Resolution:** Map `external_ref` / `invoice_no` -> local `id` within `(tenant_id, store_id)` using `reference_code` uniqueness checks and an in-batch lookup cache (Customer by `email`/`name`, Supplier by `email`/`name`, Warehouse by `name`, Product/SKU by `code`, PaymentMethod by `name`).
- **Duplicate Prevention:** Reject or skip if `(tenant_id, reference_code)` already exists on `sales`, `purchases`, `sales_return`, `purchases_return`, or `expenses`, or `(sale_id, reference)` on `sales_payments`.
- **Rollback Safety:** All Phase 4B-3 modules are `is_financial_or_stock = true` in `ImportModuleRegistry`. Rollback via `ImportLineageService` **never** silently deletes records: it requires dependency checks (no subsequent live returns/payments attached) and controlled compensating/void reversals inside `DB::transaction()` with `lockForUpdate()`.
