# StockMate Phase 4B-3 — Implementation Roadmap

**Mode:** READ-ONLY Roadmap (Awaiting Approval)  
**Date:** 2026-12-02

---

## Step 1 — Historical Sales, Sale Items & Sales Payments Importer
- Implement `HistoricalSalesImportHandler` supporting `sales` (`historical_migration` mode) and `payments` (`sales_payments` reconciliation):
  - Resolve `Customer`, `Warehouse`, `User`, `Product`/SKU, and `PaymentMethod` within active `(tenant_id, store_id)`.
  - Preserve `date`, `reference_code`, `price_type` (`mrp`/`showroom`/`wholesale`/NULL), `product_price`, `net_unit_price`, `product_cost`, `discount`, `tax_amount`, `grand_total`, `paid_amount`, and `payment_status`.
  - Enforce `skip_live_stock_deduction = true` so closed historical sales never deduct current `ManageStock`.
  - Record `ImportJobRecord` lineage for every `Sale`, `SaleItem`, and `SalesPayment`.

## Step 2 — Historical Purchases, Supplier Payments & Returns Importers
- Implement `HistoricalPurchasesAndReturnsImportHandler` supporting `purchases`, `purchase_returns`, `sales_returns`, and supplier payment updates on `purchases`:
  - Link `SaleReturn` -> `Sale` (`sale_reference`) and `PurchaseReturn` -> `Purchase` (`purchase_reference`).
  - Enforce `skip_live_stock_mutation = true` for closed historical transactions.
  - Record `ImportJobRecord` lineage and dependency checks.

## Step 3 — Historical Expenses & Cash Registers Importers
- Implement `HistoricalFinanceImportHandler` for `expenses` and `pos_register` (marking standalone `income` as unsupported without a schema migration).

## Step 4 — Controlled Compensating Reversal & Reconciliation Service
- Implement `ImportReconciliationService` (opening stock, customer dues, supplier payables, and batch totals vs `ImportJobRecord`).
- Implement controlled compensating reversal callbacks for `ImportLineageService::rollbackImportJob()` (marking imported financial records void/reversed and restoring `ManageStock` / `sales.paid_amount` atomically inside `DB::transaction()` with `lockForUpdate()`).

## Step 5 — Verification & Regression Suite (`digital_inventory_pos_test`)
- Add `Phase4B3HistoricalMigrationTest` covering:
  - Historical sales with `mrp`/`showroom`/`wholesale` + `product_cost` preservation and zero `ManageStock` mutation.
  - Opening balance exclusion from period revenue/purchases.
  - Return-to-parent-sale/purchase linking and payment reconciliation.
  - Duplicate prevention, cross-tenant isolation, lineage snapshots, and controlled compensating rollback.
- Re-run all Phase 1–3, Phase 4B-1, Phase 4B-2, and `ProductImportQueuePhase1-3Test` suites.
