# StockMate — Inventory Lifecycle Stress Test Report

**Date:** 2026-12-19  
**Project:** `/Users/macminim4/Projects/StockMate_Final`  
**Branch:** `fix/profit-calculation-and-user-role` (`429c46942e28f8ad5ec50cbb36c5b99411d0592f`)  
**Environment:** Local Docker (`http://127.0.0.1:8000`, `digital_inventory_pos`, QA Tenant `1945c6ec-03a1-41fe-9873-d86cf98ffa58`, QA Admin `test@stockmate.com`)  
**Transaction Reference Marker:** `QA-STRESS-154424` *(executed strictly via authenticated HTTP API endpoints & real application repositories)*  

---

## 1. Executive Summary

- **Overall Verdict:** **`PASS (16/16 Scenarios + Isolation & Global Reconciliation Verified)`**
- **Products Traced Across Full Multi-Layer Lifecycle:** `QA-014` (`#4660`, `QA Gel Ink Rollerball Pens 12pk`) and `QA-019` (`#4665`, `QA Bamboo Toothbrush 4-Pack`) across `WH #3299 (QA Main Warehouse)` and `WH #3687 (QA Secondary Hub)`.
- **Zero Negative Stock / Zero FIFO Corruption:** Across `30` `ManageStock` rows in the QA tenant, `ManageStock.quantity` equals `SUM(inventory_cost_layers.quantity_remaining)` with **`0` mismatches** after all 16 scenarios.
- **Zero Non-QA Mutation:** External business counts remain unchanged (`non_qa_products = 1100`, `non_qa_sales = 195`).
- **Minor Observation Documented (Non-Blocking):** On Scenario 11 (`Adjustment #121`, `adjustment_sub` `-3` on `QA-014`), [StockMovementService::adjust()](file:///Users/macminim4/Projects/StockMate_Final/app/Services/StockMovementService.php#L243-L278) passes `unitCost: null` into `decrease()`, recording `stock_movements.unit_cost = 5.5` (current weighted average `products.product_cost`) before [AdjustmentRepository](file:///Users/macminim4/Projects/StockMate_Final/app/Repositories/AdjustmentRepository.php#L131-L160) consumes FIFO Layer `#15` (`$5.00`, `16 -> 13`). FIFO cost layers and Profit & Loss COGS (`sale_items.product_cost`) remain 100% accurate.

---

## 2. Scenario-by-Scenario Execution & Before/After Reconciliation

| # | Scenario | API / Record | Before (`Main / Sec`) | After (`Main / Sec`) | FIFO Layer Sequence (`Main WH`, `init` -> `rem` @ `cost`) | `StockMovement` (`type: qty @ unit_cost`) | Product API (`in_stock` / `WH Main`) | Result |
|---:|---|---|---:|---:|---|---|---|---|
| **1** | Verify 20 seeded products & opening stock | `GET /api/products/*` | `P14: 22/0`, `P19: 20/0` (All `20` SKUs checked) | `P14: 22/0`, `P19: 20/0` | `P14: [22/22 @ 5.00]`; `P19: [20/20 @ 3.00]` | `sale(-8 @ 5.00)` / `sale(-8 @ 3.00)` | `P14: 22/22`, `P19: 20/20` | **PASS** |
| **2** | Create multi-product `PENDING` Purchase | `POST /api/purchases` (`#630`, `QA-STRESS-154424-PU1`) | `P14: 22/0`, `P19: 20/0` | `P14: 22/0`, `P19: 20/0` | Unchanged (`PENDING` adds no stock/layers) | No movement added | `P14: 22/22`, `P19: 20/20` | **PASS** |
| **3** | Receive `PENDING -> RECEIVED` Purchase | `PUT /api/purchases/630` | `P14: 22/0`, `P19: 20/0` | **`P14: 32/0`, `P19: 28/0`** | `P14: +[10/10 @ 6.00]`; `P19: +[8/8 @ 4.00]` | `purchase(+10 @ 6.00)`, `purchase(+8 @ 4.00)` | `P14: 32/32`, `P19: 28/28` | **PASS** |
| **4–5** | 2nd Purchase (`RECEIVED`) with higher unit costs & sequence check | `POST /api/purchases` (`#631`, `QA-STRESS-154424-PU2`) | `P14: 32/0`, `P19: 28/0` | **`P14: 37/0`, `P19: 33/0`** | `P14: [22 @ 5.00, 10 @ 6.00, 5 @ 7.50]`; `P19: [20 @ 3.00, 8 @ 4.00, 5 @ 4.80]` | `purchase(+5 @ 7.50)`, `purchase(+5 @ 4.80)` | `P14: 37/37`, `P19: 33/33` | **PASS** |
| **6–7** | Partial `COMPLETED` Purchase Return linked to `#631` | `POST /api/purchases-return` (`#171`, `-2 P14`, `-1 P19`) | `P14: 37/0`, `P19: 33/0` | **`P14: 35/0`, `P19: 32/0`** | `P14: [22 @ 5.00, 10 @ 6.00, 3 @ 7.50]`; `P19: [20 @ 3.00, 8 @ 4.00, 4 @ 4.80]` | `purchase_return(-2 @ 7.50)`, `purchase_return(-1 @ 4.80)` | `P14: 35/35`, `P19: 32/32` | **PASS** |
| **8–9** | Create Warehouse Transfer (`SENT`: `Main -> Sec`, `P14 x6`) | `POST /api/transfers` (`#320`, `status=2`) | `P14: 35/0` | **`P14: 29/0`** | `P14 Main: [16 @ 5.00, 10 @ 6.00, 3 @ 7.50]`; `Sec: []` (in-transit) | `transfer_out(-6 @ 5.00)` | `P14: 29/29` | **PASS** |
| **10a** | Complete Transfer (`SENT -> COMPLETED`) | `PUT /api/transfers/320` (`status=1`) | `P14: 29/0` | **`P14: 29/6`** | `P14 Sec Layer #83: [6/6 @ 5.00]` (exact source snapshot cost preserved) | `transfer_in(+6 @ 5.00)` in WH Sec | `P14: 35/29` (`29+6`) | **PASS** |
| **10b** | Transfer Cancel / Revert (`SENT -> PENDING -> DELETE`) | `POST/PUT/DELETE /api/transfers/321` (`P19 x4`) | `P19: 32/0 -> SENT 28/0` | **`P19: 32/0`** | `P19: Layer #20 16 + Reversal #85 4 @ 3.00` = `20 @ 3.00` | `transfer_out(-4 @ 3.00)` -> `transfer_reversal_in(+4 @ 3.00)` | `P19: 32/32` | **PASS** |
| **11** | Stock Adjustment (`P14 -3` subtraction, `P19 +2` addition) | `POST /api/adjustments` (`#121`) | `P14: 29/6`, `P19: 32/0` | **`P14: 26/6`, `P19: 34/0`** | `P14: [13 @ 5.00, 10 @ 6.00, 3 @ 7.50]`; `P19: +Layer #86 [2/2 @ 3.475]` | `adjustment_sub(-3 @ 5.50*)`, `adjustment_add(+2 @ 3.475)` | `P14: 32/26`, `P19: 34/34` | **PASS** |
| **12–13** | Multi-Layer FIFO Sale (`P14 x18 @ $10.50 = $189.00`) | `POST /api/sales` (`#1012`) | `P14: 26/6` | **`P14: 8/6`** | Depleted `13 @ 5.00` (`$65`) + `5 @ 6.00` (`$30`) = **`$95.00` COGS**; Rem: `[5 @ 6.00, 3 @ 7.50]` | `sale(-18 @ 5.277778)` | `P14: 14/8` (`8+6`) | **PASS** |
| **14–15** | Partial Sale Return (`P14 x3 RECEIVED` -> historical COGS) | `POST /api/sales-return` (`#204`, `$31.50`) | `P14: 8/6` | **`P14: 11/6`** | Restored Layer `#87: [3/3 @ 5.277778]` (weighted historical COGS **`$15.83`**) | `sale_return(+3 @ 5.277778)` | `P14: 17/11` (`11+6`) | **PASS** |
| **16** | Repeat 5 Safe No-Op Requests (`PUT` PU/TR/PR/SR + `paid`) | `PUT #630/#320/#171/#204`, `GET paid/204` | `P14: 11/6`, `P19: 34/0` (`99` moves) | `P14: 11/6`, `P19: 34/0` (`99` moves) | Identical layer IDs & quantities (`0` duplicate consumption/restoration) | `99 -> 99` (`0` new rows) | Identical | **PASS** |

*\*Note on Scenario 11 `StockMovement.unit_cost` (`5.50` vs FIFO `$5.00`): documented in Section 1.*

---

## 3. FIFO Cost Calculation Verification (`QA-014`)

- **Available `QA-014` Layers in `WH #3299` Immediately Prior to Sale `#1012`:**
  - `Purchase#620` (`Layer #15`): `13.00` units remaining @ `$5.000000` (`$65.00`)
  - `Purchase#630` (`Layer #76`): `10.00` units remaining @ `$6.000000`
  - `Purchase#631` (`Layer #78`): `3.00` units remaining @ `$7.500000`
- **Multi-Layer Sale Consumption (`18` units):**
  - Slice 1: `13 × $5.000000 = $65.00` (exhausts Layer `#15` to `0`)
  - Slice 2: `5 × $6.000000 = $30.00` (reduces Layer `#76` from `10` to `5`)
  - Total FIFO COGS = `$65.00 + $30.00 = $95.00`
  - Weighted Unit COGS Recorded in `sale_items.product_cost`: `$95.00 / 18 = $5.277778` (verified exact in DB)
- **Partial Sale Return (`3` units via `SaleReturn #204`):**
  - `sale_return_items.product_cost` = **`$5.277778`** (historical sale COGS preserved, NOT master `product_cost`)
  - Total Returned COGS = `3 × $5.277778 = $15.83` (increases Profit & Loss Returned COGS from `$17.50` to **`$33.33`**)

---

## 4. Warehouse, Tenant Isolation & Global Reconciliation

### 4.1 Isolation Enforcement
- **Cross-Warehouse Stock Enforcement:** `POST /api/sales` attempting to sell `1` unit of `QA-019` from `WH #3687` (where stock is `0` while `WH #3299` has `34`) rejected with **`HTTP 422`**, preserving `WH #3299 = 34` and `WH #3687 = 0`.
- **Cross-Tenant Warehouse Mutation Blocked:** `POST /api/purchases` targeting a non-QA tenant warehouse rejected with **`HTTP 422`**.
- **Cross-Tenant Product Read Blocked:** `GET /api/products/{foreignProductId}` rejected with **`HTTP 404`**.

### 4.2 Post-Stress-Test SQL vs. `ProfitCalculationService` & Chart Parity

| Metric (QA Tenant `1945c6ec-03a1-41fe-9873-d86cf98ffa58`) | 30-Day Window (`2026-11-19..2026-12-19`) | Month Window (`2026-12-01..2026-12-19`) | Match (SQL = Service = Chart) |
|---|---:|---:|---|
| **Gross Sales** | `$4,610.40` | `$4,610.40` | **EXACT** |
| **Sales Returns** | `$94.50` | `$94.50` | **EXACT** |
| **Net Sales** | `$4,515.90` | `$4,515.90` | **EXACT** |
| **Actual FIFO COGS (Gross)** | `$2,425.00` | `$2,425.00` | **EXACT** |
| **Returned COGS (Received)** | `$33.33` | `$33.33` | **EXACT** |
| **Net COGS** | `$2,391.67` | `$2,391.67` | **EXACT** |
| **Gross Profit** | `$2,124.23` | `$2,124.23` | **EXACT** |
| **Operating Expenses** | `$770.00` | `$550.00` | **EXACT** |
| **Net Profit** | **`$1,354.23`** | **`$1,574.23`** | **EXACT** |

- **Warehouse Net Profit Sum (`30-Day`):** `WH #3299 ($1,097.43) + WH #3687 ($256.80) = $1,354.23` (**EXACT**).
- **Global `ManageStock` vs. FIFO Layers (`30` QA rows):** `385` units (`WH #3299`) + `83` units (`WH #3687`) = `468` units, **`0` mismatches**.

---

## 5. Modified Files & Data Cleanup Assessment

- **Files Created/Modified During This Stress Test Task:**
  - Created [STOCKMATE_INVENTORY_LIFECYCLE_STRESS_TEST.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_INVENTORY_LIFECYCLE_STRESS_TEST.md) (no application source files were modified in this task; all prior uncommitted branch changes remain preserved in the working tree).
- **Is Any Data Cleanup Required?**
  - **Integrity / Emergency Cleanup:** **None required.** Every `ManageStock`, `InventoryCostLayer`, `StockMovement`, and P&L value reconciles cleanly with zero negative quantities and zero mismatches.
  - **Optional Baseline Reset Note:** The stress test intentionally left its uniquely tagged transactions (`QA-STRESS-154424-*`: Purchases `#630/#631`, Purchase Return `#171`, Transfer `#320`, Adjustment `#121`, Sale `#1012`, Sale Return `#204`) in the local QA tenant for auditability. If you want to return the QA database strictly to the original `LocalQaSeeder` transaction counts (`10` purchases / `15` sales) later, they can be removed cleanly via reverse-order `DELETE` API calls using the `QA-STRESS-154424` reference marker.
