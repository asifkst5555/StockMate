# StockMate — Phase 3 Complete Purchasing, Supplier Payments & Purchase Returns QA Report

- **Date:** 2026-12-19
- **Project:** `/Users/macminim4/Projects/StockMate_Final`
- **Branch:** `fix/profit-calculation-and-user-role`
- **HEAD:** `429c46942e28f8ad5ec50cbb36c5b99411d0592f`
- **Environment:** Local Development & QA Only (`http://127.0.0.1:8000`, `digital_inventory_pos` QA tenant `1945c6ec-03a1-41fe-9873-d86cf98ffa58`; `digital_inventory_pos_testing` 111-table test DB)
- **Overall Recommendation:** **CONDITIONAL PASS (Ready with Documented Architectural & Validation Caveats)** — Zero FIFO layer corruption, zero `ManageStock` mismatches (`454 == 454`), exact SQL/Dashboard/P&L/Valuation reconciliation (`$3,958.71`), zero Playwright UI console/page/API errors or horizontal overflow across all 4 viewports, and 100% pass across all 13 targeted PHPUnit suites (`103/103` tests, `870` assertions). Two medium-severity accounting/validation gaps and two minor UX/reporting observations remain documented below without altering source code.

---

## 1. Environment Safety & Pre-Run Checks

- No commits, pushes, merges, deployments, or Production connections were performed.
- Existing QA records (`QA-001` through `QA-020`, earlier Phase 1/2/2.1 stress transactions) were preserved untouched.
- Phase 3 live workflow tests used uniquely named QA records:
  - **Supplier:** `#1205` (`QA-P3 Supplier Alpha Updated`)
  - **Products:** `#4671` (`QA-P3-ALPHA`) and `#4672` (`QA-P3-BETA`)
  - **Purchases:** `#636` (`PU_111636`), `#637` (`PU_111637`)
  - **Purchase Returns:** `#172`, `#173`, `#175`
  - **Follow-up Sale / Transfer:** Sale `#1034`, Transfer `#322`
- No credentials are included in this report.

---

## 2. Scenario-by-Scenario QA Matrix

### 2A. Suppliers & Purchasing Lifecycle

| ID | Scenario | Result | Evidence / Details |
|---|---|---|---|
| `SUP-01` | Create supplier, update profile, search filter, duplicate email validation | **PASS** | `POST /api/suppliers` -> `201` (`id=1205`); `PATCH` -> `200` (`city=Dallas`); duplicate email `POST` -> `422`; `?filter[search]=QA-P3` -> `200` (`count=1`). |
| `SUP-02` | Supplier deletion (unlinked vs linked guard) | **PASS** | Temp unlinked supplier created (`201`) and deleted (`200`); deleting `#1205` while linked to purchases rejected with `422`. |
| `PUR-01` | Purchase input validation (qty `<=0`, cost `<0`, invalid supplier, duplicate product) | **PASS** | All 4 invalid payloads rejected cleanly with HTTP `422` (`CreatePurchaseRequest` / `PurchaseRepository`). |
| `PUR-02` | Pending (`status=2`) & Ordered (`status=3`) purchases do not increment stock or FIFO | **PASS** | Purchase `#636` (`PENDING`, qty `5`) and Ordered probe `#642/#643` left `manage_stocks` and `inventory_cost_layers` empty (`0` rows). |
| `PUR-03` | Transition Pending -> Received (`status=1`), item qty edit (`5->8`), tax/discount/shipping calc | **PASS** | `PATCH /api/purchases/636` -> `200`. Calculation verified: `(8×$10 - $2 discount) = $78`, `+10% tax ($7.80) = $85.80`, `+$5 shipping = $90.80`. Created FIFO Layer `#94` (`8 @ $10.00`), `ManageStock=8`, `StockMovement=+8 @ $10.00`. |
| `PUR-04` | Multi-item Received purchase & multi-batch FIFO separation | **PASS** | Purchase `#637` (`PU_111637`: ALPHA `10 @ $14.00`, BETA `6 @ $20.00`, `$260.00`) created separate Layer `#95` (`10 @ $14.00`) and Layer `#96` (`6 @ $20.00`). ALPHA stock=`18` (`8+10`), BETA stock=`6`. |
| `PUR-05` | Post-receive item qty edit (`6 -> 7 -> 6`) FIFO sync | **PASS** | Editing Purchase `#637` BETA qty `6->7->6` kept `manage_stocks` and Layer `#96` synchronized (`6->7->6` remaining). |
| `PUR-06` | Partial receiving (line-item partial receive) | **WARNING (Unsupported)** | Only header `status` values `1 (RECEIVED)`, `2 (PENDING)`, `3 (ORDERED)` exist in [CreatePurchaseRequest.php](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Requests/CreatePurchaseRequest.php#L32); partial per-line receiving is not supported by the current schema. |
| `PUR-07` | Duplicate purchase submission idempotency | **WARNING (Not Deduplicated)** | Sending identical `POST /api/purchases` twice back-to-back returned `201` twice (`PU_111642`, `PU_111643`) unlike `SaleIdempotencyService` in checkout; both ordered probes deleted cleanly (`200`). |
| `PUR-08` | Unlinked Purchase deletion vs linked Purchase delete guard | **PASS** | Unlinked temp Purchase `#639` (`4 @ $22` in WH Secondary `#3687`) deleted (`200`), reverting stock `4->0` and removing Layer `#97`. Deleting `#636` after Purchase Return link rejected with `422`. |

### 2B. Supplier Payments & Financial Ledger

| ID | Scenario | Result | Evidence / Details |
|---|---|---|---|
| `PAY-01` | Partial, Cash, Cheque, Bank Transfer, and Other payment types | **PASS** | Verified Tenant payment method IDs (`2604` Cash on `#636`, `2606` Bank Transfer `$100` Partial -> `2605` Cheque `$260` Paid on `#637`, `2607` Other on `#639`). |
| `PAY-02` | Negative payment rejection | **PASS** | `PATCH /api/purchases/637` with `received_amount=-10, paid_amount=-10` rejected `422` (`"The received amount field must be at least 0."`). |
| `PAY-03` | Overpayment validation (`paid_amount > grand_total`) | **FAIL (Medium)** | Submitting `paid_amount = 999` on a `$20` purchase succeeded with HTTP `201` and stored `paid_amount = 999`. Neither [CreatePurchaseRequest.php](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Requests/CreatePurchaseRequest.php) nor [PurchaseRepository::updatePurchaseCalculation()](file:///Users/macminim4/Projects/StockMate_Final/app/Repositories/PurchaseRepository.php#L451-L493) enforces `paid_amount <= grand_total`. |
| `PAY-04` | Multi-payment ledger (`purchase_payments` child table) & Supplier Payable Balance (`due` / `opening balance`) | **WARNING (Architectural Limitation)** | Confirmed `has_purchase_payments_table = false`; payment fields (`paid_amount`, `partial_amount`, `received_amount`, `payment_type`, `payment_status`) live as single-row columns on `purchases`, and `suppliers` has no `opening_balance`. Furthermore, [ReportAPIController::getSupplierReport()](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Controllers/API/ReportAPIController.php#L353-L363) and `getSupplierInfo()` only return purchase/return counts and `grand_total` sums (`$350.80` / `$68.00`), without `total_paid_amount` or `total_due_amount` (unlike Customer Reports). |

### 2C. Purchase Returns, FIFO Consumption & Warehouse Transfers

| ID | Scenario | Result | Evidence / Details |
|---|---|---|---|
| `PR-01` | Pending Purchase Return reserves quota without touching stock/FIFO | **PASS** | Return `#172` (`status=2`, qty `2` linked to `#636`) left `ManageStock=18` and Layers `#94 (8)` / `#95 (10)` untouched. |
| `PR-02` | Transition Pending -> Completed (`2 -> 3 @ $10.00`) | **PASS** | Updating `#172` to `COMPLETED` (`qty=3`) deducted `3` from Layer `#94` (`8->5 @ $10.00`), recorded `purchase_return_out_batch` `#98` (`3 @ $10`), `ManageStock=15`, `StockMovement=-3 @ $10.00`. |
| `PR-03` | Multi-item Purchase Return (`#173`), qty decrease (`4->2`) + item removal (`BETA`) | **PASS** | Created `#173` on `#637` (`ALPHA 4 @ $14`, `BETA 2 @ $20`); editing to `ALPHA 2` and removing `BETA` cleanly restored exact source costs (`+2 @ $14` Layer `#101`, `+2 @ $20` Layer `#102`), ending ALPHA=`13`, BETA=`6`. |
| `PR-04` | Return quantity quota, duplicate over-return, and warehouse mismatch validations | **PASS** | Over-return (`50 > 8`), over-quota (`6 > 5`), and wrong warehouse (`3687 != 3299`) all rejected with explicit HTTP `422` errors. |
| `PR-05` | Completed Purchase Return deletion & repeat-delete protection | **PASS** | Temp return `#174` (`BETA qty 2`, `4` remaining) deleted (`200`), restoring BETA `4->6 @ $20` via `purchase_return_delete_reversal` `#104`. Repeat `DELETE` returned `404`. |
| `PR-06` | Warehouse Transfer FIFO cost preservation (`WH Main 3299 -> WH Sec 3687`) | **PASS** | Transfer `#322` (`ALPHA qty 3`) consumed oldest Batch 1 Layer `#94` (`5->2 @ $10.00`) via `transfer_out_batch` `#105` and created WH Sec Layer `#106` (`3 @ $10.00`). Stock: `10` in WH Main, `3` in WH Sec. |
| `PR-07` | Subsequent multi-layer Sale consuming oldest batches | **PASS** | Sale `#1034` (`ALPHA qty 4 @ $22 = $88`) consumed `2 @ $10.00` (Layer `#94 -> 0`) + `2 @ $14.00` (Layer `#95: 6->4`) = exact `$48.00` FIFO COGS (`$12.00/unit` in `sale_items.product_cost`). |
| `PR-08` | Purchase Return after original source batch was exhausted by subsequent Sale | **PASS (With Cost Note)** | Return `#175` (`qty=1` linked to `#636`, whose Layer `#94` was `0`) safely avoided negative layer stock by consuming Batch 2 Layer `#95` (`4->3 @ $14.00`, creating `purchase_return_out_batch` `#107` @ `$14.00`), leaving WH Main `5` units (`3` in `#95` + `2` in `#101`). *Note:* `stock_movements.unit_cost` logged entered return cost `$10.00` while FIFO layer consumed `$14.00`. |

---

## 3. Financial, Report & SQL Reconciliation

### 3A. Supplier `#1205` (`QA-P3 Supplier Alpha Updated`) Reconciliation

| Metric | Direct SQL | API Report (`supplier-report`, `supplier-report-info/1205`) | Delta |
|---|---:|---:|---:|
| Purchases Count | `2` | `2` | `0` |
| Purchases Grand Total | `$350.80` (`90.80 + 260.00`) | `$350.80` | `$0.00` |
| Purchases Paid (`purchases.paid_amount`) | `$350.80` | *Not exposed in supplier report API* | N/A |
| Purchase Returns Count | `3` (`#172, #173, #175`) | `3` | `0` |
| Purchase Returns Grand Total | `$68.00` (`30.00 + 28.00 + 10.00`) | `$68.00` | `$0.00` |

### 3B. QA Tenant Pre-Phase-3 vs Post-Phase-3 Financial & Inventory Reconciliation

| Metric | Pre-Phase-3 Baseline | Post-Phase-3 Live State | Expected Delta | Verified? |
|---|---:|---:|---|---|
| **ManageStock Total (All QA Warehouses)** | `440.00` | `454.00` | `+8 +16 -4 -3 -2 -1 = +14` | **PASS** |
| **InventoryCostLayer Remaining Sum** | `440.00` | `454.00` | `+14` (`0` per-pair mismatches; `0` negative rows) | **PASS** |
| **FIFO Layer Valuation (`SUM(qty*cost)`)** | `$3,738.709078` | `$3,958.709078` | `+80 +260 -48 -30 -28 -14 = +220.00` | **PASS** |
| **`WarehouseInventoryValuationService::getValuation()`** | — | `$3,958.71` (`454` units) | Matches FIFO sum rounded to 2dp (`$0.00` tenant variance) | **PASS*** |
| **30d P&L Gross Purchases (SQL)** | — | `$6,805.60` | Baseline + `$350.80` | **PASS** |
| **30d P&L Purchase Returns (`ProfitCalculationService`)** | `$38.80` | `$106.80` | `+$68.00` (exact SQL `purchases_return` sum) | **PASS** |
| **30d P&L Net Purchases (`ProfitCalculationService.purchases`)** | `$6,416.00` | `$6,698.80` | `6805.60 - 106.80 = 6698.80` | **PASS** |
| **30d P&L Sales / COGS / Gross Profit / Net Profit** | `$4,905.50 / $2,530.42 / $2,247.58 / $1,477.58` | `$4,993.50 / $2,578.42 / $2,287.58 / $1,517.58` | Sale `#1034`: `+$88.00` sales, `+$48.00` COGS, `+$40.00` GP/NP | **PASS** |
| **Today P&L vs Today Dashboard Parity** | `$567.48 GP / $534.98 NP` | **`$607.48 GP / $574.98 NP`** | Both `profit-loss-report` & `today-sales-purchases-count` match identically | **PASS** |

*\*Per-warehouse breakdown note:* `WarehouseInventoryValuationService` multiplies warehouse stock by global weighted-average `products.product_cost` (`$3,027.45` WH Main + `$931.26` WH Sec = `$3,958.71`), whereas warehouse-level FIFO layers are `$3,038.24` WH Main + `$920.47` WH Sec = `$3,958.71` because Transfer `#322` moved `$10.00` Batch 1 units instead of weighted-average `$13.60` units.

### 3C. PDF & Export Checks

- `GET /api/purchase-pdf-download/637`: `200 OK`
- `GET /api/purchase-return-pdf-download/172`: `200 OK`
- `GET /api/supplier-pdf-download/1205`: `200 OK` (`233` bytes)
- `GET /api/purchases-report-excel`: `200 OK` (`242` bytes)

---

## 4. Security, Permissions & Tenant Isolation

- **Unauthenticated Rejection (`401`):** Verified `10/10` routes (`/api/suppliers`, `/api/purchases`, `/api/purchases-return`, `/api/supplier-report`, `/api/supplier-report-info/1205`, `/api/purchase-pdf-download/637`, `/api/purchase-return-pdf-download/172`) reject unauthenticated calls with `401`.
- **Cross-Tenant Isolation (`404`/`422`):** Verified QA Admin cannot view, edit, or delete Tenant `42446254-...` Supplier `#299` (`404`), Purchase `#194` (`404`), Purchase Return `#40` (`404`), nor create a purchase using cross-tenant supplier `#299` or warehouse `#560` (`422`).
  - *Low-severity observation:* `GET /api/supplier-report-info/299` and `GET /api/supplier-purchases-report/299` returned `200` with empty/zero payload (`total: 0`) rather than `404`; zero cross-tenant data was exposed.
- **Role Permissions & Subscription Plan Gate ([routes/api.php](file:///Users/macminim4/Projects/StockMate_Final/routes/api.php#L481-L528)):** Verified `suppliers`, `purchases`, and `purchases-return` enforce granular `permission:*` middleware (`view_*`, `create_*`, `edit_*`, `delete_*`, with `manage_reports` strictly read-only) plus `'plan_feature:inventory_management'`, backed by passing `PhaseC1Batch2SecurityTest` (`4/4`) and `UserRoleAndLoginRegressionTest` (`3/3`).

---

## 5. Browser UI/UX QA (Playwright Across 4 Viewports)

Authenticated real Chromium walkthrough across Desktop (`1440×900`), Laptop (`1366×768`), Tablet (`768×1024`), and Mobile (`390×844`) for 10 routes:
- `/user/suppliers`, `/user/suppliers/create`
- `/user/purchases`, `/user/purchases/create`, `/user/purchases/detail/637`
- `/user/purchase-return`, `/user/purchase-return/create`
- `/user/report/report-purchase`, `/user/report/suppliers`, `/user/report/suppliers/details/1205`

Results across all **40** viewport/route checks:
- **Console errors:** `0` | **Uncaught page errors:** `0` | **Unexpected API >=400 errors:** `0` | **Broken images:** `0`
- **Horizontal page overflow (`scrollWidth > innerWidth`):** `0 px` (`false` across all 40 checks).
- **Interactive UI search:** Searching `"QA-P3"` on `/user/suppliers` and `"PU_111637"` on `/user/purchases` both rendered matching rows.
- **Visual observations from captured PNGs:**
  - DataTables wrap cleanly inside scrollable containers at `390×844` without breaking page layout; top mobile navbar store pill truncates tightly between breadcrumb and icons (`Purcha...`).
  - `Supplier Report Details` renders count cards with `.00` decimals (`2.00 Purchases`, `3.00 Purchases Return`) via numeric currency formatting rather than integer counts.

**Scratch Evidence Screenshots:**
- `scratch/p3_desktop_purchases.png`
- `scratch/p3_desktop_purchases_create.png`
- `scratch/p3_desktop_purchase_detail.png`
- `scratch/p3_desktop_report_supplier_detail.png`
- `scratch/p3_mobile_purchases.png`

---

## 6. Automated Regression Test Results

### PHPUnit (`digital_inventory_pos_testing`, 111 tables preserved; executed individually)

| Suite | Result | Tests / Assertions |
|---|---|---:|
| [PhaseC2Batch2PurchasingIntegrityTest.php](file:///Users/macminim4/Projects/StockMate_Final/tests/Feature/PhaseC2Batch2PurchasingIntegrityTest.php) | **PASS** | `7 / 7` (`41`) |
| [PhaseC2Batch3ReturnsIntegrityTest.php](file:///Users/macminim4/Projects/StockMate_Final/tests/Feature/PhaseC2Batch3ReturnsIntegrityTest.php) | **PASS** | `10 / 10` (`175`) |
| [FifoLifecycleAndCacheIntegrityTest.php](file:///Users/macminim4/Projects/StockMate_Final/tests/Feature/FifoLifecycleAndCacheIntegrityTest.php) | **PASS** | `7 / 7` (`112`) |
| [ProfitCalculationRegressionTest.php](file:///Users/macminim4/Projects/StockMate_Final/tests/Feature/ProfitCalculationRegressionTest.php) | **PASS** | `5 / 5` (`41`) |
| [ProfitabilityDashboardComprehensiveTest.php](file:///Users/macminim4/Projects/StockMate_Final/tests/Feature/ProfitabilityDashboardComprehensiveTest.php) | **PASS** | `3 / 3` (`44`) |
| [PhaseC2EmergencyBatch1Test.php](file:///Users/macminim4/Projects/StockMate_Final/tests/Feature/PhaseC2EmergencyBatch1Test.php) | **PASS** | `8 / 8` (`77`) |
| [PhaseC2Batch4BackendIntegrityTest.php](file:///Users/macminim4/Projects/StockMate_Final/tests/Feature/PhaseC2Batch4BackendIntegrityTest.php) | **PASS** | `41 / 41` (`123`) |
| [PhaseC1Batch2SecurityTest.php](file:///Users/macminim4/Projects/StockMate_Final/tests/Feature/PhaseC1Batch2SecurityTest.php) | **PASS** | `4 / 4` (`72`) |
| [PhaseC1Batch4CheckoutTest.php](file:///Users/macminim4/Projects/StockMate_Final/tests/Feature/PhaseC1Batch4CheckoutTest.php) | **PASS** | `7 / 7` (`31`) |
| [UserRoleAndLoginRegressionTest.php](file:///Users/macminim4/Projects/StockMate_Final/tests/Feature/UserRoleAndLoginRegressionTest.php) | **PASS** | `3 / 3` (`48`) |
| [SalesReportRegressionTest.php](file:///Users/macminim4/Projects/StockMate_Final/tests/Feature/SalesReportRegressionTest.php) | **PASS** | `2 / 2` (`38`) |
| [Phase4B4ReportingAndExportTest.php](file:///Users/macminim4/Projects/StockMate_Final/tests/Feature/Phase4B4ReportingAndExportTest.php) | **PASS** | `3 / 3` (`30`) |
| [Phase8UniversalReportExportTest.php](file:///Users/macminim4/Projects/StockMate_Final/tests/Feature/Phase8UniversalReportExportTest.php) *(SQLite `:memory:`)* | **PASS** | `3 / 3` (`38`) |
| **Total PHPUnit Executed** | **PASS (13/13)** | **`103 / 103` (`870` assertions)** |

*(Per instruction, `WarehouseInventoryValuationTest.php` was kept isolated and not executed against shared MySQL.)*

### React Jest Suite (`react-scripts test`)

- **Command Total:** `65` suites passed, `10` failed (`75` total) | `337` tests passed, `23` failed (`360` total).
- **Failing Suites (all pre-existing baseline failures; zero purchasing/supplier/return suites failed):**
  - `storeSettingsLogoUpload.test.js`
  - `salesStickyAction.test.js`
  - `hishnaVariationWarehouseStockDisplay.test.js`
  - `phase4B5ImportExportUi.test.js`
  - `productActionAndQuickPriceUi.test.js`
  - `productsSearchToolbar.test.js`
  - `hishnaProductEditWarehouseStock.test.js`
  - `settingsStoreProfileSeparation.test.js`
  - `phase2AnalyticsDashboard.test.js` *(ESM `echarts/core.js`)*
  - `globalOrangeSearchFilterUi.test.js` *(Redux thunk middleware mock)*

---

## 7. Summary of Defects, Architectural Limitations & Files Modified

### Findings Summary

1. **Medium — Purchase Overpayment Allowed (`PAY-03`):** `POST /api/purchases` and `PATCH /api/purchases/{id}` allow `paid_amount` / `received_amount > grand_total` (verified `paid_amount = 999` stored on a `$20` purchase).
2. **Medium — No Multi-Payment Ledger or Supplier Payable Balance (`PAY-04`):** Purchases store single-row payment fields with no `purchase_payments` child table, suppliers lack `opening_balance`, and supplier reports omit `total_paid_amount` / `total_due_amount`.
3. **Low — Duplicate Purchase Submission Allowed (`PUR-07`):** Rapid duplicate `POST /api/purchases` creates two purchases (`PU_111642`, `PU_111643`); consider adding idempotency key support if client retries occur on flaky networks.
4. **Low — Purchase Return StockMovement Cost When Source Batch Depleted (`PR-08`):** Returning against a depleted batch safely consumes the next FIFO layer (`$14.00`) without negative inventory, but `stock_movements.unit_cost` logs the entered return item cost (`$10.00`).
5. **Low — Cross-Tenant Supplier Report Endpoint Status (`sec`):** `/api/supplier-report-info/{foreign_id}` and `/api/supplier-purchases-report/{foreign_id}` return `200` with zero/empty results rather than `404`.
6. **Low — Supplier Report Details Count Formatting:** Count KPIs display `2.00` / `3.00` decimals instead of integers.

### Files Modified During Phase 3

- **Application source code modified:** **None** (QA-only execution phase).
- **Report added:** [STOCKMATE_PURCHASING_SUPPLIER_LIFECYCLE_QA_REPORT.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_PURCHASING_SUPPLIER_LIFECYCLE_QA_REPORT.md)
- All pre-existing working-tree changes from prior phases remain preserved cleanly without commits, pushes, or merges.
