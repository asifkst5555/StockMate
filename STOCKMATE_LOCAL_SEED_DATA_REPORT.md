# StockMate — Local QA Seed Data & Integrity Report

**Date:** 2026-12-19  
**Workspace:** `/Users/macminim4/Projects/StockMate_Final`  
**Seeder & Command:** [LocalQaSeeder.php](file:///Users/macminim4/Projects/StockMate_Final/database/seeders/LocalQaSeeder.php), [SeedLocalQaCommand.php](file:///Users/macminim4/Projects/StockMate_Final/app/Console/Commands/SeedLocalQaCommand.php) (`php artisan stockmate:seed-local-qa`)  
**Target QA Tenant:** `1945c6ec-03a1-41fe-9873-d86cf98ffa58` (`StockMate QA Flagship Store`, Store ID `3842`)  

---

## 1. Seeding Strategy, Workflow Integrity & Idempotency (**PASS**)

- All transactional records are seeded via StockMate's production repositories (`PurchaseRepository`, `SaleRepository`, `AdjustmentRepository`, `TransferRepository`, `PurchaseReturnRepository`, `SaleReturnRepository`, `ExpenseRepository`) while authenticated as `test@stockmate.com`.
- Consecutive executions (`stockmate:seed-local-qa` run twice + checked post-E2E teardown) confirm exact deterministic dataset counts (`20/15/10/10/5/5/2/10/3/3/2/2`) with zero duplicates and zero modification of non-QA tenants.

| Entity | Target | Seeded & Verified Post-Workflow | Status |
|---|---:|---:|---|
| Products (`QA-001`..`QA-020`) | 20 | 20 | **PASS** |
| Sales (`PAID`/`PARTIAL_PAID`/`UNPAID`, multi-item, both WHs) | 15 | 15 | **PASS** |
| Purchases (`8` `RECEIVED`, `1` `PENDING`, `1` `ORDERED`, multi-batch FIFO) | 10 | 10 | **PASS** |
| Customers | 10 | 10 | **PASS** |
| Suppliers | 5 | 5 | **PASS** |
| Categories | 5 | 5 | **PASS** |
| Warehouses (`QA Main Warehouse` `#3299`, `QA Secondary Hub` `#3687`) | 2 | 2 | **PASS** |
| Expenses (across 5 QA expense categories & both warehouses) | 10 | 10 | **PASS** |
| Stock Adjustments (`2` Additions, `1` Subtraction) | 3 | 3 | **PASS** |
| Stock Transfers (`2` `COMPLETED`, `1` `SENT`) | 3 | 3 | **PASS** |
| Sale Returns (`1` `RECEIVED` partial return, `1` `PENDING` partial return) | 2 | 2 | **PASS** |
| Purchase Returns (`1` `COMPLETED` partial return, `1` `PENDING` partial return) | 2 | 2 | **PASS** |

---

## 2. Profit Reconciliation & Root-Cause Resolution (**PASS**)

### 2.1 Why Previous 30-Day SQL (`$1,275.90`) Differed from Browser Monthly Net Profit (`$1,495.90`) by `$220.00`
- **Verified Root Cause:** Exact date-range boundary difference (`2026-11-19..2026-12-19` 30-day window vs. `2026-12-01..2026-12-19` `This Month` browser preset). Expense ID `135` (`QA-SEED-EX-01`, `QA Flagship Store Monthly Rent`, **`$220.00`**) is dated **`2026-11-28`** (`21` days prior to `2026-12-19`), placing it inside the 30-day window and outside December `This Month`.
- **Formula Integrity Confirmed:** Under identical start/end date filters, Direct SQL, `ProfitCalculationService::getProfitLossSummary()`, `ProfitCalculationService::getProfitabilityChartSeries()`, Dashboard KPIs, and Profit & Loss Report match down to the exact cent.

| Metric | `2026-11-19` to `2026-12-19` (30-Day SQL = Service = Chart) | `2026-12-01` to `2026-12-19` (Month SQL = Service = Browser) | Variance |
|---|---:|---:|---:|
| **Gross Sales** | `$4,421.40` | `$4,421.40` | `$0.00` |
| **Sales Returns** | `$63.00` | `$63.00` | `$0.00` |
| **Net Sales (Revenue)** | `$4,358.40` | `$4,358.40` | `$0.00` |
| **FIFO COGS (Gross)** | `$2,330.00` | `$2,330.00` | `$0.00` |
| **Returned COGS (Received)** | `$17.50` | `$17.50` | `$0.00` |
| **Net COGS** | `$2,312.50` | `$2,312.50` | `$0.00` |
| **Gross Profit** | `$2,045.90` | `$2,045.90` | `$0.00` |
| **Operating Expenses** | `$770.00` *(incl. `$220` Nov `EX-01`)* | `$550.00` *(Dec `EX-02..10`)* | **`+$220.00`** (`2026-11-28`) |
| **Net Profit** | **`$1,275.90`** | **`$1,495.90`** | **`-$220.00`** |

- **Warehouse Breakdown Parity (`2026-11-19` to `2026-12-19`):**
  - `WH #3299 (QA Main Warehouse)`: Sales `$3,424.90`, Net Sales `$3,361.90`, Net COGS `$1,757.80`, Expenses `$585.00`, Net Profit **`$1,019.10`**
  - `WH #3687 (QA Secondary Hub)`: Sales `$996.50`, Net Sales `$996.50`, Net COGS `$554.70`, Expenses `$185.00`, Net Profit **`$256.80`**
  - Sum (`$1,019.10 + $256.80`) = **`$1,275.90`** (`PASS`).

---

## 3. Live E2E Workflow, Inventory, FIFO & Balance Verification (**PASS**)

1. **ManageStock vs. FIFO Layers (`29/29` QA rows):** `0` mismatches (`QA Main Warehouse`: `382` units; `QA Secondary Hub`: `77` units; Total: `459` units; Completed Transfers: `2`, Transferred Qty: `26` units).
2. **Customer & Supplier Balances:** Customer Receivable Due = **`$526.22`**; Supplier Payable Due (`RECEIVED` purchases) = **`$722.85`**; Gross Purchases = **`$6,301.30`**, Purchase Returns = **`$19.00`**, Net Purchases = **`$6,282.30`**; Payments Received = **`$3,914.18`**.
3. **Full E2E Live HTTP Cycle (`test@stockmate.com`):** Verified Product Create/Edit (`QA-E2E-*`), Multi-item Partial Purchase (`RECEIVED`), Stock Adjustment (`+2`), Completed Warehouse Transfer (`4` units preserving `$10.00` FIFO batch cost), Multi-payment POS Partial Sale (`Cash $50 + Card $40 = $90 paid`, `$50 due`), Sale Return (`RECEIVED`, `+1` FIFO restored), Purchase Return (`COMPLETED`, `-1` FIFO consumed), PDF/XLSX/CSV Exports (`HTTP 200`), and Reverse-order DELETE Rollback (`QA-001` stock returned cleanly to `13` units).
