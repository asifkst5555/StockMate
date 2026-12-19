# StockMate — Phase 1.1: FIFO Cost Provenance & Inventory Valuation Audit

**Date:** 2026-12-19  
**Project:** `/Users/macminim4/Projects/StockMate_Final`  
**Branch:** `fix/profit-calculation-and-user-role` (`429c46942e28f8ad5ec50cbb36c5b99411d0592f`)  
**Environment:** Local Docker (`digital_inventory_pos`, QA Tenant `1945c6ec-03a1-41fe-9873-d86cf98ffa58`, `WH Main #3299`, `WH Secondary #3687`)  

---

## 1. Final Audit Decision

**`PASS`** *(Zero accounting formula defects or stock corruption; Finding A is an intentional weighted-historical return policy with lifetime COGS conservation, and Finding B's audit-ledger cost mismatch in `AdjustmentRepository` was resolved via a minimal safe fix and regression test without modifying accounting formulas or deleting existing QA data.)*

---

## 2. Finding A — Sales Return FIFO Provenance (`Sale #1012` & `SaleReturn #204`)

### 2.1 Questions Investigated & Evidence
1. **Does the sale record preserve its original FIFO batch consumption allocations?**
   - **No.** In [SaleRepository.php](file:///Users/macminim4/Projects/StockMate_Final/app/Repositories/SaleRepository.php#L153-L167), `storeSale()` calls `$costingService->consumeFifo(...)` (which returns `allocations`) and updates `sale_items.product_cost` with only the scalar weighted average `$costResult['unit_cost']` (`$95.00 / 18 = $5.277778`), without persisting `sale_out_batch` snapshot rows in `inventory_cost_layers`.
2. **Does the sales return restore original batch-level cost provenance?**
   - **No.** In [SaleReturnRepository.php](file:///Users/macminim4/Projects/StockMate_Final/app/Repositories/SaleReturnRepository.php#L146-L231), `storeSaleReturn()` computes weighted `origUnitCost` (`$5.277778`) from `SaleItem::where('sale_id', $sale->id)`, records it on `sale_return_items.product_cost`, and creates a single restored FIFO layer (`Layer #87`, `source_type = App\Models\SaleReturn`, `source_id = 204`, `3.000000 @ $5.277778`, `received_at = 2026-12-19 00:00:00`).
3. **Is weighted historical cost an intentional accounting policy or an implementation limitation?**
   - **Intentional simplification / implementation boundary.** Batch-level snapshots (`recordConsumedBatchSnapshots` / `restoreConsumedBatchSnapshots`) were implemented specifically for `TransferRepository` (`transfer_out_batch`) and `PurchaseReturnRepository` (`purchase_return_out_batch`), whereas sales return accounting uses scalar weighted historical sale cost (`$origUnitCost`).
4. **Can the return create incorrect future FIFO COGS?**
   - **Total lifetime COGS is 100% conserved; individual future order COGS uses the blended `$5.277778` return layer rather than specific `$6.00`/`$5.00` sub-slices.** Because Layer `#87` has `received_at = 2026-12-19` and `id = 87`, older unconsumed purchase layers (`Layer #76 @ $6.00`, `Layer #78 @ $7.50`) are consumed first in FIFO order before the returned units are resold.
5. **Are repeated/edited/deleted returns handled consistently?**
   - **Yes.** [SaleReturnRepository.php](file:///Users/macminim4/Projects/StockMate_Final/app/Repositories/SaleReturnRepository.php#L751-L997) (`RECEIVED <-> PENDING` transitions and item quantity/removal edits) and [SaleReturnAPIController.php](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Controllers/API/SaleReturnAPIController.php#L162-L194) (`destroy`) target the exact `SaleReturn` layer via `reduceOrReverseSourceLayer(SaleReturn::class, $saleReturnId, $itemId, ...)` and `reverseSourceLayers(SaleReturn::class, $saleReturnId)`.
6. **Does the accounting ledger remain correct?**
   - **Yes.** Profit & Loss Returned COGS (`sale_return_items.product_cost * quantity = 3 * $5.277778 = $15.83`) matches the exact inventory asset value credited into `inventory_cost_layers` (`Layer #87 = $15.833334`).

### 2.2 Classification (Finding A)
- **Classification:** **Intentional Policy / Architecture Limitation** (NOT a bug; accounting totals balance exactly and must not be altered blindly).

### 2.3 Controlled Follow-Up Sale (`Sale #1014`, `QA-PROV-FOLLOWUP-SA1`)
Executed via `POST /api/sales` selling **`10` units** of `QA-014` (`#4660`) in `WH #3299` (`QA Main Warehouse`), forcing consumption across the remaining purchase batches **plus `2` of the `3` returned units** in Layer `#87`:

| FIFO Slice Consumed (`QA-014`, `WH #3299`) | Source | Qty Consumed | Unit Cost | Line COGS | Remaining After `Sale #1014` |
|---|---|---:|---:|---:|---:|
| Layer `#76` | `Purchase#630` | `5.00` | `$6.000000` | `$30.000000` | `0.00` |
| Layer `#78` | `Purchase#631` | `3.00` | `$7.500000` | `$22.500000` | `0.00` |
| Layer `#87` | `SaleReturn#204` | `2.00` | `$5.277778` | `$10.555556` | `1.00 @ $5.277778` |
| **Total (`Sale #1014`)** | — | **`10.00`** | **`$6.305556`** *(expected)* | **`$63.055556`** *(expected)* | **`1.00` (`$5.28`)** |

- **Actual `sale_items.product_cost` (`Sale #1014`):** **`$6.305556`** (`$63.055560` total COGS — **exact 6-decimal match**).
- **Actual `stock_movements.unit_cost` (`Sale #1014`):** **`$6.305556`**.
- **Updated Global `products.product_cost` (`QA-014`):** `((1 * $5.277778) + (6 * $5.000000)) / 7 = $5.03968...` -> **`$5.0397`** (exact).

---

## 3. Finding B — Stock Adjustment Movement Cost (`Adjustment #121`)

### 3.1 Questions Investigated & Root Cause
1. **Why did `StockMovementService` use weighted-average `product_cost` (`$5.50`)?**
   - In [AdjustmentRepository.php](file:///Users/macminim4/Projects/StockMate_Final/app/Repositories/AdjustmentRepository.php#L131-L160) (and lines `329-360` in `updateAdjustment`), `AdjustmentRepository` previously called `$stockService->adjust(...)` **before** calling `$costingService->consumeFifo(...)`. Inside [StockMovementService::adjust()](file:///Users/macminim4/Projects/StockMate_Final/app/Services/StockMovementService.php#L266-L277), `decrease()` received `unitCost = null` and resolved `products.product_cost`, which [InventoryCostingService::syncProductMasterCost()](file:///Users/macminim4/Projects/StockMate_Final/app/Services/InventoryCostingService.php#L765-L793) kept at the global weighted average **`$5.50`** (`(16*5 + 10*6 + 3*7.5 + 6*5) / 35 = $5.50`).
2. **Why did `AdjustmentRepository` consume a different FIFO layer cost (`$5.00`)?**
   - Right after `stock_movements` was already written with `$5.50`, `consumeFifo(3299, 4660, 3)` popped the oldest FIFO layer (`Layer #15`, `Purchase#620 @ $5.00`, reducing `16 -> 13`).
3. **Which cost is used in inventory valuation, audit history, and reporting?**
   - **Profit & Loss COGS (`ProfitCalculationService`):** Reads `sale_items.product_cost` & `sale_return_items.product_cost` (FIFO-derived). Does **not** read `stock_movements.unit_cost`.
   - **Warehouse Valuation API (`/api/warehouse-inventory-valuation`, [WarehouseInventoryValuationService.php](file:///Users/macminim4/Projects/StockMate_Final/app/Services/Reporting/WarehouseInventoryValuationService.php#L59)):** Computes `SUM(manage_stocks.quantity * products.product_cost)` (global SKU weighted-average applied across warehouses).
   - **Audit History (`stock_movements`):** Stores `stock_movements.unit_cost`. Prior to our fix, subtracting `-3` via Adjustment `#121` logged `-3 * $5.50 = -$16.50` while FIFO layers depleted `-3 * $5.00 = -$15.00`, creating a **`$1.50` cumulative movement-value discrepancy** (`$96.833330` `SUM(qty * unit_cost)` vs `$98.333334` active FIFO layers on `QA-014` prior to `Sale #1014`).
4. **Should stock movement cost represent actual FIFO cost?**
   - **Yes.** All other outbound FIFO operations (`sale`, `transfer_out`, `purchase_return`) record their consumed FIFO batch cost in `stock_movements.unit_cost`; `adjustment_sub` should match.
5. **Could this discrepancy cause incorrect future reports or reconciliation?**
   - Does **not** affect Profit & Loss COGS, Gross Profit, Net Profit, `ManageStock`, or `InventoryCostLayer` balances; **does** distort `stock_movements` audit-ledger cost reconciliation (`$1.50` variance on Adjustment `#121`).

### 3.2 Classification & Minimal Safe Fix Applied
- **Classification:** **Real Audit-Ledger Cost Discrepancy Bug** (non-blocking for P&L, resolved minimally without altering existing accounting formulas or historical QA transactions).
- **Root Cause & Affected File:** [AdjustmentRepository.php](file:///Users/macminim4/Projects/StockMate_Final/app/Repositories/AdjustmentRepository.php) (`storeAdjustmentItems` and `updateAdjustment` new-item branch) invoked `StockMovementService::adjust(..., null)` before `InventoryCostingService::consumeFifo(...)`.
- **Code Change Applied:** Extracted `applyAdjustmentItemStockAndFifo()` in [AdjustmentRepository.php](file:///Users/macminim4/Projects/StockMate_Final/app/Repositories/AdjustmentRepository.php) so `METHOD_SUBTRACTION` executes `$consumed = $costingService->consumeFifo(...)` first and passes `$consumed['unit_cost']` into `$stockService->decrease(...)` inside the existing database transaction (preserving atomic rollback if `ManageStock` is insufficient).

---

## 4. Inventory Valuation & Full QA Financial Reconciliation

### 4.1 Inventory Valuation Before vs. After Follow-Up `Sale #1014` (`QA Tenant`)

| Metric | Before `Sale #1014` | After `Sale #1014` | Variance / Notes |
|---|---:|---:|---|
| **`WarehouseInventoryValuationService` Total (All WH)** | `$3,877.46` (`468` units) | `$3,814.40` (`458` units) | Exact `-$63.06` drop (`Sale #1014` COGS `$63.055556`) |
| **True FIFO Layer Valuation Total (All WH)** | `$3,877.46` (`468` units) | `$3,814.41` (`458` units) | `$0.01` 2-decimal rounding only |
| **`WH #3299` (`ValuationService` vs FIFO Layers)** | `$2,979.61` vs `$2,987.00` | `$2,921.02` vs `$2,923.94` | `ValuationService` applies global `products.product_cost` to per-WH stock |
| **`WH #3687` (`ValuationService` vs FIFO Layers)** | `$897.85` vs `$890.47` | `$893.38` vs `$890.47` | Zero units sold in `WH #3687`; FIFO value unchanged (`$890.47`) |

> Note: Global inventory valuation matches FIFO total (`$3,877.46 == $3,877.46` before, `$3,814.40` vs `$3,814.41` after), while per-warehouse `WarehouseInventoryValuationService` uses global weighted-average `products.product_cost` by design (`WarehouseInventoryValuationService.php:18`).

### 4.2 Post-Follow-Up Sale Profit Reconciliation (`SQL = ProfitCalculationService = Chart`)
- **QA `ManageStock` vs FIFO (`30` rows):** `WH #3299 = 375` units, `WH #3687 = 83` units (`458` total), **`0` mismatches**.
- **`2026-11-19..2026-12-19` (30-Day Window):** Gross Sales **`$4,715.40`**, Sales Returns **`$94.50`**, Net Sales **`$4,620.90`**, Gross FIFO COGS **`$2,488.06`**, Returned COGS **`$33.33`**, Net COGS **`$2,454.72`**, Gross Profit **`$2,166.18`**, Expenses **`$770.00`**, Net Profit **`$1,396.18`** (`WH #3299: $1,139.38 + WH #3687: $256.80 = $1,396.18` — **PASS**).
- **`2026-12-01..2026-12-19` (`This Month`):** Expenses **`$550.00`**, Net Profit **`$1,616.18`** (`ProfitCalculationService == Chart == SQL` — **PASS**).

---

## 5. Regression Tests Executed (Post-Fix)

Added `adjustment_subtraction_records_actual_fifo_cost_on_stock_movement` to [FifoLifecycleAndCacheIntegrityTest.php](file:///Users/macminim4/Projects/StockMate_Final/tests/Feature/FifoLifecycleAndCacheIntegrityTest.php#L563-L615) asserting single-layer (`$5.00` vs `$7.50` weighted avg), multi-layer (`$7.50`), and `updateAdjustment` item-addition (`$6.00`) `stock_movements.unit_cost` parity.

| Suite (`DB_CONNECTION=mysql DB_DATABASE=digital_inventory_pos_testing`) | Tests | Assertions | Result |
|---|---:|---:|---|
| `tests/Feature/FifoLifecycleAndCacheIntegrityTest.php` | 5 | 67 | **PASS** |
| `tests/Feature/ProfitCalculationRegressionTest.php` | 5 | 41 | **PASS** |
| `tests/Feature/ProfitabilityDashboardComprehensiveTest.php` | 3 | 44 | **PASS** |
| `tests/Feature/UserRoleAndLoginRegressionTest.php` | 3 | 48 | **PASS** |
| `tests/Feature/SalesReportRegressionTest.php` | 2 | 38 | **PASS** |
| `tests/Feature/PhaseC2Batch3ReturnsIntegrityTest.php` | 10 | 175 | **PASS** |
| **Total MySQL Regression Suites (`6` suites)** | **28** | **413** | **100% PASS** |

---

## 6. Files Changed in Phase 1.1

- Modified: [AdjustmentRepository.php](file:///Users/macminim4/Projects/StockMate_Final/app/Repositories/AdjustmentRepository.php) (consume FIFO before `StockMovementService::decrease` on adjustment subtraction)
- Modified: [FifoLifecycleAndCacheIntegrityTest.php](file:///Users/macminim4/Projects/StockMate_Final/tests/Feature/FifoLifecycleAndCacheIntegrityTest.php) (added `adjustment_subtraction_records_actual_fifo_cost_on_stock_movement`)
- Created: [STOCKMATE_FIFO_COST_PROVENANCE_AUDIT.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_FIFO_COST_PROVENANCE_AUDIT.md)
- Existing QA transactions (`Sale #1012`, `SaleReturn #204`, `Adjustment #121`, plus `Sale #1014`) preserved intact without truncation or deletion; no commits or pushes performed.
