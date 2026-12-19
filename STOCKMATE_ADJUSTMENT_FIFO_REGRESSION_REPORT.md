# StockMate — Phase 1.2: Adjustment FIFO Regression & Change Verification Report

**Date:** 2026-12-19  
**Project:** `/Users/macminim4/Projects/StockMate_Final`  
**Branch:** `fix/profit-calculation-and-user-role` (`429c46942e28f8ad5ec50cbb36c5b99411d0592f`)  
**Databases Verified:** Local QA `digital_inventory_pos` (read-only inspection; historical records untouched) and disposable MySQL test DB `digital_inventory_pos_testing`  

---

## 1. Final Audit Decision

**`FAIL`** *(Phase 1.1 changes in [AdjustmentRepository.php](file:///Users/macminim4/Projects/StockMate_Final/app/Repositories/AdjustmentRepository.php#L133-L213) **PASS** for newly created adjustments, newly added line items in `updateAdjustment()`, idempotent no-op updates, cross-tenant warehouse rejection, and insufficient-stock transaction rollbacks. However, full adjustment lifecycle verification **FAILS** on **existing subtraction edits (`S4`, `S5`), subtraction item removal (`S6`, `S7`), and adjustment deletion (`S8`)**, where un-updated code paths in `updateAdjustmentItems()` and [AdjustmentAPIController.php](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Controllers/API/AdjustmentAPIController.php#L122-L162) still record unrelated weighted-average `products.product_cost` on `stock_movements.unit_cost`, inflate FIFO inventory valuation via weighted-average restoration, and can leave `ManageStock != InventoryCostLayer` when deleting a previously sold addition.)*

---

## 2. Code Diff & Path Review

### 2.1 Files Reviewed
1. [AdjustmentRepository.php](file:///Users/macminim4/Projects/StockMate_Final/app/Repositories/AdjustmentRepository.php) (uncommitted diff vs `HEAD` `429c46942e28f8ad5ec50cbb36c5b99411d0592f`, covering both earlier pre-commit WIP and Phase 1.1 edits)
2. [FifoLifecycleAndCacheIntegrityTest.php](file:///Users/macminim4/Projects/StockMate_Final/tests/Feature/FifoLifecycleAndCacheIntegrityTest.php) (untracked new file; note `git diff tests/Feature/FifoLifecycleAndCacheIntegrityTest.php` returns empty because the file is untracked — verified via full file read, `lines 1–639`)
3. [AdjustmentAPIController.php](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Controllers/API/AdjustmentAPIController.php#L101-L172) (`destroy()` lifecycle path)

### 2.2 Path-by-Path Findings
- **`storeAdjustment()` & `storeAdjustmentItems()` ([AdjustmentRepository.php](file:///Users/macminim4/Projects/StockMate_Final/app/Repositories/AdjustmentRepository.php#L59-L213)) — PASS (with one subtraction-snapshot gap):**
  - Wrapped in `DB::beginTransaction()` / `DB::commit()` / `DB::rollBack()` after `lockStockRows($pairs)`.
  - Calls extracted helper `applyAdjustmentItemStockAndFifo()`:
    - `METHOD_ADDITION`: Reads `$productModel->product_cost` (`> 0 ? float : null`), calls `StockMovementService::increase(..., 'adjustment_add', ..., $unitCost)`, then calls `InventoryCostingService::recordPurchaseLayer(..., $unitCost, ..., $preQty)`. `stock_movements.unit_cost` matches created `inventory_cost_layers.unit_cost`.
    - `METHOD_SUBTRACTION`: Calls `InventoryCostingService::consumeFifo()` first and passes `$consumed['unit_cost']` into `StockMovementService::decrease(..., 'adjustment_sub', ..., $consumedUnitCost)`. If `decrease()` rejects insufficient stock, `DB::rollBack()` atomically reverts `consumeFifo()`, `syncProductMasterCost()`, and `AdjustmentItem::create()`.
    - **Limitation:** Does **not** persist `adjustment_out_batch` snapshots via `recordConsumedBatchSnapshots()` (unlike `TransferRepository` and `PurchaseReturnRepository`), causing later edits/removals/deletes to lose original consumed batch costs.
- **`updateAdjustment()` & `updateAdjustmentItems()` — MIXED (`New Item`: PASS, `Idempotent`: PASS, `Remove/Edit Subtraction`: FAIL):**
  - Validates same-warehouse, tenant ownership, positive qty, invalid item IDs, duplicate item IDs, and rejects in-place `product_id` change on an existing `adjustment_item_id` (`422`, [line 294](file:///Users/macminim4/Projects/StockMate_Final/app/Repositories/AdjustmentRepository.php#L294)). Calls `ProfitCalculationService::invalidateCacheForTenant(...)` at commit ([line 245](file:///Users/macminim4/Projects/StockMate_Final/app/Repositories/AdjustmentRepository.php#L245)).
  - **New item added during update ([lines 368–387](file:///Users/macminim4/Projects/StockMate_Final/app/Repositories/AdjustmentRepository.php#L368-L387)):** Reuses `applyAdjustmentItemStockAndFifo()` cleanly — **PASS**.
  - **Defect 1 — Existing-item edit ([lines 399–459](file:///Users/macminim4/Projects/StockMate_Final/app/Repositories/AdjustmentRepository.php#L399-L459)):**
    - Calls `$stockService->applyDelta(..., null, ...)` **before** updating FIFO layers, so subtraction quantity increases/flips record current weighted-average `products.product_cost` on `stock_movements.unit_cost` instead of the actual FIFO cost consumed.
    - Reverses the full previous subtraction using `$restoredCost = Product::value('product_cost')` + `restoreLayer(..., now())` instead of exact consumed batch snapshots, moving restored quantity to the **back** of the FIFO queue at a post-consumption weighted average and inflating inventory value on re-consumption.
  - **Defect 2 — Removed subtraction item ([lines 320–355](file:///Users/macminim4/Projects/StockMate_Final/app/Repositories/AdjustmentRepository.php#L320-L355)):**
    - Calls `$stockService->reverse(..., null)` (recording global weighted-average `product_cost` instead of consumed FIFO cost) and restores a `now()` layer at `Product::value('product_cost')` instead of original FIFO batch snapshots.
- **`AdjustmentAPIController::destroy()` ([AdjustmentAPIController.php](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Controllers/API/AdjustmentAPIController.php#L101-L172)) — FAIL:**
  - **Defect 3 — Partially/already-sold Addition deletion ([line 123](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Controllers/API/AdjustmentAPIController.php#L123)):** Calls `reverseSourceLayers()` instead of `reduceOrReverseSourceLayer()`. When the added layer was already consumed by a sale and a subsequent purchase keeps warehouse stock above the deleted adjustment quantity, `ManageStock` decreases while active purchase layers remain untouched (`ManageStock != FIFO`).
  - **Defect 4 — Subtraction deletion cost & cache:** Restores subtractions at `Product::value('product_cost')` (`line 143`) with `unitCost = null` passed to `reverse()`, and omits `ProfitCalculationService::invalidateCacheForTenant()`.

---

## 3. Lifecycle Scenarios & SQL Reconciliation (`digital_inventory_pos_testing`, Rolled-Back Sandbox)

All 10 scenarios ran against real repositories, services, controllers, and `WarehouseInventoryValuationService` inside isolated transactions on MySQL `digital_inventory_pos_testing`.

| # | Scenario | Result | Observed Evidence (`ManageStock`, `FIFO`, `StockMovement`, `Valuation`, `Isolation`) |
|---|---|---|---|
| **S1** | New positive adjustment (`+3` on WH1 with WH1 `5 @ $5` & WH2 `4 @ $10`, global avg `$7.2222`) | **PASS** | `WH1 ManageStock`: `5 -> 8`; `WH1 FIFO`: `5 ($25.00) -> 8 ($46.6666)`; `StockMovement`: `adjustment_add, +3, unit_cost = $7.2222`; created `Adjustment` layer `3 @ $7.2222`; `WH2`: untouched (`4 @ $10`); `ValuationService`: `$36.11 -> $57.78`. |
| **S2** | New negative adjustment across multiple FIFO layers (`-7` on WH1 `5 @ $5 + 5 @ $10`, WH2 `4 @ $20`, global avg `$11.0714`) | **PASS** | Expected FIFO consumed: `5*$5 + 2*$10 = $45.00` (**`$6.428571/unit`**). Actual `StockMovement`: `adjustment_sub, -7, unit_cost = $6.428571` (NOT `$11.0714`); `WH1 ManageStock`: `10 -> 3`; `WH1 FIFO`: `3 @ $10.00 ($30.00)`; `WH2`: isolated (`4 @ $20`); `ValuationService`: `$110.71 -> $47.14`. |
| **S3** | Edit existing positive adjustment (`+3 -> +5 -> +2` on `5 @ $5 + 5 @ $10`, avg `$7.50`) | **PASS** *(single-rate caveat)* | After create: `ms=13, fifo=13 ($97.50), mv=[+3, $7.50]`; Edit `->5`: `ms=15, fifo=15 ($112.50), layer [Adj, 5 @ $7.50], mv=[+2, $7.50]`; Edit `->2`: `ms=12, fifo=12 ($90.00), layer [Adj, 2 @ $7.50], mv=[-3, $7.50]`. *(Caveat: if `product_cost` shifts between create & edit, `applyDelta(..., null)` logs post-shift `product_cost`.)* |
| **S4** | Edit existing negative adjustment (`-3 -> -4` on `5 @ $5 + 5 @ $10`, `$75.00` base) | **FAIL** | Initial `-3` consumed `3 @ $5.00` (`ms=7, fifo_val=$60.00, mv=[-3, $5.00], prod_cost=$8.5714`). Editing `-3 -> -4` should consume `1 @ $5.00` leaving `1 @ $5 + 5 @ $10 = $55.00`. **Actual:** `mv=[adjustment_sub, -1, unit_cost=$8.5714]` (weighted avg!) and active layers became `3 @ $10.00 + 3 @ $8.5714 = $55.7142` (`+$0.7142` FIFO inflation, `$5.00` layer exhausted/replaced out of order). |
| **S5** | Change subtraction adjustment quantity downward (`-4 -> -1` continuing from `S4`) | **FAIL** | Expected net remaining from `$75.00` (`-1` unit total): `4 @ $5 + 5 @ $10 = $70.00`. **Actual:** `mv=[adjustment_add, +3, unit_cost=$9.2857]` and active layers became `2 @ $10 + 3 @ $8.5714 + 4 @ $9.2857 = $82.8570` (**`+$12.86` phantom FIFO inflation** above original `$75.00` cost!). |
| **S6** | Change adjustment product (in-place edit vs remove `P1 -3` + add `P2 -2`) | **WARNING / PARTIAL FAIL** | In-place `product_id` change on existing `adjustment_item_id` cleanly rejected (`422: Changing product on an existing adjustment item is not supported; remove the line and add the new product instead.`). Swap via remove `P1` + add `P2`: added `P2` **PASS** (`ms=6, fifo=6 ($64.00), mv=[-2, $8.00]`); removed `P1` **FAIL** (`fifo_val=$85.7142` vs `$75.00`; `mv=[adjustment_update_reversal, +3, $8.5714]` vs `$5.00`). |
| **S7** | Remove subtraction item (`P1 -4` removed while keeping `P2 +2`) | **FAIL** | Kept `P2 +2` **PASS** (`ms=7, fifo=7 ($28.00), mv=[+2, $4.00]`). Removed `P1 -4` **FAIL**: restored `4 @ $9.1667` (`fifo_val=$91.6668` instead of `$75.00`, `+$16.67` inflation) and logged `mv=[adjustment_update_reversal, +4, $9.1667]` instead of `$5.00`. |
| **S8** | Delete adjustment (`AdjustmentAPIController::destroy()`) | **FAIL** | **8A (Delete `-4` subtraction):** `ms=10, fifo_qty=10`, but restored `4 @ $9.1667` (`fifo_val=$91.6668` vs `$75.00`) with `mv=[adjustment_delete_reversal, +4, $9.1667]`. **8B (Delete `+4` addition sold before `+6 @ $8.00` purchase):** `ManageStock` dropped `6 -> 2`, while FIFO layer remained `Purchase 6 @ $8.00` (**`ManageStock=2 != FIFO=6` — `4`-unit desync**). |
| **S9** | Repeat safe update requests (`updateAdjustment` called twice with identical payload) | **PASS** | `ManageStock` (`3`), `wh1_fifo_qty` (`3`), `wh1_fifo_val` (`$15.00`), `product_cost` (`$5.00`), `ValuationService` (`$15.00`), and `StockMovement` count (`2 -> 2`) stayed 100% identical across repeated calls. |
| **S10** | Insufficient-stock rejection & atomic rollback + tenant isolation | **PASS** | Subtracting `11` against `10` threw `Quantity exceeds quantity available in stock.` and rolled back atomically (`Adjustment`, `AdjustmentItem`, `ManageStock=10`, `wh1_fifo_qty=10`, `wh1_fifo_val=$75.00`, `product_cost=$7.50`, `StockMovement` count unchanged). Adjusting foreign-tenant `WHB` threw `Selected warehouse does not belong to the active store.`. |

### 3.1 Read-Only QA Database Baseline Verification (`digital_inventory_pos`)
Existing QA adjustments in tenant `1945c6ec-03a1-41fe-9873-d86cf98ffa58` (`#115`, `#116`, `#117`, and `#121`) remain unmodified (`Adjustment #121` retains historical movement `#4653` at `unit_cost = 5.5` for `product_id = 4660`).

---

## 4. Syntax & PHPUnit Regression Test Results

### 4.1 PHP Syntax Checks
- `php -l app/Repositories/AdjustmentRepository.php` — **PASS** (`No syntax errors detected`)
- `php -l app/Http/Controllers/API/AdjustmentAPIController.php` — **PASS** (`No syntax errors detected`)
- `php -l tests/Feature/FifoLifecycleAndCacheIntegrityTest.php` — **PASS** (`No syntax errors detected`)

### 4.2 PHPUnit Results (Exact Run Logs & Observed Failures)

#### Pre-Existing Baseline Failure Observed (`tests/Feature/WarehouseInventoryValuationTest.php`)
- **Command:** `php vendor/bin/phpunit tests/Feature/WarehouseInventoryValuationTest.php` (SQLite `:memory:`) and against `DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_DATABASE=digital_inventory_pos_testing`:
- **Result:** **`FAIL` (`2 tests, 2 assertions, 2 failures`)**
- **Exact Error (SQLite):** `PDOException: SQLSTATE[HY000]: General error: 1 no such column: roles.tenant_id` (`422` response instead of `200`).
- **Exact Error (MySQL):** `PDOException: SQLSTATE[42S22]: Column not found: 1054 Unknown column 'roles.tenant_id' in 'where clause'`.
- **Root Cause & Side Effect:** `WarehouseInventoryValuationTest::createMinimalSchema()` drops and recreates an outdated minimal 18-table schema omitting `roles.tenant_id` and `tenants.store_id`. When invoked against `digital_inventory_pos_testing`, that destructive schema setup caused subsequent MySQL suites (`PhaseC2Batch2PurchasingIntegrityTest` `7/7` errors, `PhaseC2Batch3ReturnsIntegrityTest` `10/10` errors) to fail with `SQLSTATE[42S22]: Column not found: 1054 Unknown column 'store_id' in 'field list'` until `digital_inventory_pos_testing`'s `111`-table schema and lookup rows (`migrations`, `roles`, `permissions`, `role_has_permissions`, `currencies`, `plans`, `plan_features`) were restored from `digital_inventory_pos`.

#### Clean MySQL Regression Suites (`DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_DATABASE=digital_inventory_pos_testing`, `111` tables restored)
| Suite | Tests | Assertions | Result |
|---|---:|---:|---|
| `tests/Feature/FifoLifecycleAndCacheIntegrityTest.php` | 5 | 67 | **PASS** |
| `tests/Feature/ProfitCalculationRegressionTest.php` | 5 | 41 | **PASS** |
| `tests/Feature/ProfitabilityDashboardComprehensiveTest.php` | 3 | 44 | **PASS** |
| `tests/Feature/PhaseC2Batch4BackendIntegrityTest.php` | 41 | 123 | **PASS** |
| `tests/Feature/PhaseC2EmergencyBatch1Test.php` | 8 | 77 | **PASS** |
| `tests/Feature/PhaseC2Batch2PurchasingIntegrityTest.php` | 7 | 41 | **PASS** |
| `tests/Feature/PhaseC2Batch3ReturnsIntegrityTest.php` | 10 | 175 | **PASS** |
| `tests/Feature/UserRoleAndLoginRegressionTest.php` | 3 | 48 | **PASS** |
| `tests/Feature/SalesReportRegressionTest.php` | 2 | 38 | **PASS** |
| **Total MySQL Suites (`9` suites)** | **84** | **654** | **100% PASS** |

*(Note: `FifoLifecycleAndCacheIntegrityTest::adjustment_subtraction_records_actual_fifo_cost_on_stock_movement` tests `storeAdjustment()` and `updateAdjustment()` adding a **new** item line — paths that PASS — and did not cover existing-item edits, removed-item reversals, or `destroy()`.)*

---

## 5. Remaining Risks & Required Remediation Before Release

1. **High — Subtraction Edit / Remove / Delete Valuation Inflation (`S4`, `S5`, `S6`, `S7`, `S8`):** Record `adjustment_out_batch` snapshots via `InventoryCostingService::recordConsumedBatchSnapshots()` on `METHOD_SUBTRACTION`, restore exact snapshots via `restoreConsumedBatchSnapshots()` on edits/removals/deletes (or apply delta-based FIFO adjustments without resetting batch timestamps), and pass the resolved FIFO unit cost into `StockMovementService::applyDelta()` / `reverse()`.
2. **High — Partially-Sold Addition Delete Desync (`S8B`):** Replace `$costingService->reverseSourceLayers(Adjustment::class, $adjustment->id)` in [AdjustmentAPIController.php:123](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Controllers/API/AdjustmentAPIController.php#L123) with per-item `$costingService->reduceOrReverseSourceLayer(...)`, plus `$costingService->clearBatchSnapshots('adjustment_out_batch', ...)` and `ProfitCalculationService::invalidateCacheForTenant(...)`.
3. **Medium — Addition Costing Edge Case (`product_cost = 0` or `null`):** `applyAdjustmentItemStockAndFifo()` skips `recordPurchaseLayer()` when `product_cost <= 0`, leaving an addition unlayered if no purchase cost exists (`ManageStock > FIFO`).
4. **Low — Pre-existing Test Fixture Hazard (`WarehouseInventoryValuationTest`):** Running `WarehouseInventoryValuationTest` with MySQL `DB_DATABASE=digital_inventory_pos_testing` wipes shared tables via `createMinimalSchema()`; it should be isolated to SQLite `:memory:` and updated to match `roles.tenant_id`.

All checks were strictly local; historical QA transactions were preserved intact, and no commit, push, merge, deploy, or Production access was performed.
