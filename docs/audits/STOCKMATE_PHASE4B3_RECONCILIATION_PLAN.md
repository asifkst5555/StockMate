# StockMate Phase 4B-3 — Reconciliation Plan

**Mode:** READ-ONLY Architecture Plan  
**Date:** 2026-12-02

---

## 1. Reconciliation Principles

Every import batch (`ImportJob`) and opening-balance cutover must be verifiable against live database state per `(tenant_id, store_id)` without exposing `product_cost` or profit totals to unauthorized users (`Product::canViewProductCost()`).

---

## 2. Reconciliation Reports & Formulas

1. **Opening Stock Reconciliation:**
   - **Compare:** Sum of `opening_stock` imported `quantity` and `quantity * unit_cost` per `(warehouse_id, product_id)` from `stock_movements` (`reference_type = ImportJob::class`, `type = 'opening_stock'`) vs `manage_stocks.quantity`.
   - **Flag:** Any discrepancy (`delta != 0`) or duplicate movement for the same `(import_job_id, warehouse_id, product_id)`.

2. **Customer Due Reconciliation:**
   - **Formula:** `Total Sales (including OB_CUST_*) - Total Sales Payments - Total Sales Returns = Customer Outstanding Due`.
   - **Separation:** Display `opening_balance_due` (`reference_code LIKE 'OB_CUST_%'`) separately from `historical_sales_due` and `live_pos_due` so opening balances are never misclassified as period sales revenue.

3. **Supplier Payable Reconciliation:**
   - **Formula:** `Total Purchases (including OB_SUPP_*) - Total Paid (purchases.paid_amount) - Total Purchase Returns = Supplier Payable`.
   - **Separation:** Display `opening_balance_payable` (`reference_code LIKE 'OB_SUPP_%'`) separately from `historical_purchases_payable`.

4. **Historical Sales, Purchases, Returns & Payments Batch Reconciliation:**
   - **Compare:** For each `ImportJob` (`historical_migration` mode):
     - Source row count vs `successful_rows` + `failed_rows`.
     - Imported `SUM(grand_total)`, `SUM(tax_amount)`, `SUM(discount)`, `SUM(paid_amount)` vs persisted rows linked via `ImportJobRecord` (`import_job_id`).
     - Verify `sales.paid_amount == SUM(sales_payments.amount)` for every imported sale.
     - Verify `sale_items.price_type` and `sale_items.product_cost` non-null coverage vs legacy null rows.
