# STOCKMATE — PROFITABILITY & DASHBOARD AUDIT + IMPLEMENTATION REPORT

**Project:** `/Users/macminim4/Projects/StockMate_Final`  
**Branch (Local Only, Unpushed):** `fix/profit-calculation-and-user-role`  
**Starting Commit:** `e8c8be477991e245952b98b2aad5f77dc12b73af`  
**Environment:** Local Docker (`http://127.0.0.1:8000` / MySQL `digital_inventory_pos` / Test DB `digital_inventory_pos_testing`). Production (`https://pos.ddgbd.com`), Production DB, and GitHub (`origin`) were **strictly untouched**.

---

## 1. Executive Summary

Completed an end-to-end financial architecture, inventory costing, API performance, and UI/UX upgrade transforming the StockMate Dashboard and Profit & Loss engine into a unified multi-tenant profitability workspace:
- **Single Source of Truth:** Refactored `ProfitCalculationService` from in-memory Eloquent hydration into portable SQL aggregations (`MySQL` & `SQLite`) with versioned tenant/warehouse/date caching (`InvalidatesProfitCache` across 10 transaction models) and time-series bucketing (`Daily`, `Weekly`, `Monthly`).
- **Complete FIFO Lifecycle:** Extended `InventoryCostingService` support (`reverseSourceLayers` per item) and closed costing gaps in **Stock Adjustments** (`AdjustmentRepository`, `AdjustmentAPIController::destroy`) and **Warehouse Transfers** (`TransferRepository`, `TransferAPIController::destroy` across `SENT`, `COMPLETED`, edits, and deletions).
- **10 Synchronized Dashboard KPI Cards & Profitability Chart:** Upgraded `TodaySalePurchaseCount` into a responsive **5-per-row desktop KPI grid** preserving all **8** existing cards while adding **9. Gross Profit** and **10. Net Profit** (with negative-loss badges, formula tooltips, `-৳` negative formatting, and Profit & Loss click-through), synchronized with a Warehouse selector and `DateRangePicker` (**Today**, **Yesterday**, **This Week**, **Last Week**, **This Month**, **Last Month**, **This Year**, **Custom Range**), plus the new **"Sales, Cost & Profit Analysis"** interactive chart (`Net Sales`, `Cost of Goods Sold`, `Gross Profit`, `Net Profit`) with explicit missing/catalog cost fallback warnings.
- **Verification:** `7/7` focused PHPUnit suites (`21/21` tests, `254` assertions), `4/4` focused Jest suites (`18/18` tests), `npm run prod` Mix build, and authenticated Playwright QA across all `9` viewports (`360×800` to `1920×1080`) and `10` modules passed with `0` console/page errors and `0px` horizontal overflow.

---

## 2. Existing Architecture Audit (What Was Already Correct vs Defects)

### Already Correct (Preserved)
1. **FIFO Batch Engine (`InventoryCostingService`, `InventoryCostLayer`):** `consumeFifo()` locks `(warehouse_id, product_id)` layers via `lockForUpdate()`, consumes oldest `COALESCE(received_at, created_at) ASC, id ASC`, preserves pre-existing opening stock layers on purchase receipt, and keeps historical `sale_items.product_cost` frozen regardless of later `products.product_cost` edits.
2. **Purchase, Sale & Return Hooks:** `PurchaseRepository`, `SaleRepository`, `SaleReturnRepository`, and `PurchaseReturnRepository` already recorded, synced, and restored FIFO cost layers and `sale_return_items.product_cost`.
3. **Sticky App Shell (`MasterLayout.js`, `stockmate-theme.css`):** `.sm-app-shell` / `.sm-main-shell` fixed in `e8c8be4`.

### Audit Findings & Severity Classification

| Severity | Finding | Resolution |
|---|---|---|
| **High** | **Dashboard lacked Gross Profit (Card 9), Net Profit (Card 10), Profitability Chart, Warehouse filter, Yesterday/This Year presets, and consistent Date-Range sync across all cards** | Added Cards 9 & 10 in 5-col desktop `.sm-kpi-grid`, synced all 10 cards + `/api/dashboard-profitability-chart` with `(start_date, end_date, warehouse_id)`, added `Yesterday` & `This Year` presets and Warehouse selector |
| **High** | **Stock Adjustments (`AdjustmentRepository`, `AdjustmentAPIController`) bypassed FIFO cost layers** | Additions with positive catalog cost now create FIFO layers; subtractions consume FIFO; edits & deletions cleanly reverse/restore layers |
| **High** | **N+1 Eloquent hydration & missing caching in `ProfitCalculationService`** | Replaced loop hydration with pure SQL aggregate queries, added `profit_summary` & `profit_chart` versioned caching + `InvalidatesProfitCache` trait across 10 models, and added reporting date indexes (`2026_12_19_000002`) |
| **Medium** | **Transfers (`TransferRepository`, `TransferAPIController`) leaked/orphaned layers on `SENT` status, updates, and deletions** | Consumed source FIFO whenever source stock leaves warehouse (`SENT`/`COMPLETED`) and reconciled/reversed destination & source cost layers across updates and deletions |
| **Medium** | **`formatAmount()` / `currencySymbolHandling()` mishandled negative profit formatting** (omitted K/M abbreviation for negative numbers & printed `৳ -1500` instead of `-৳ 1.5K`) | Fixed negative sign handling while preserving string trailing decimals (`"120.00"`) and `-৳` accounting clarity |
| **Medium** | **KPI card deep-links pointed to `"app/user/..."` instead of `/user/...`** + lacked explicit `403` `AccessDeniedHttpException` on cross-tenant `warehouse_id` filter | Corrected router targets (`/user/sales`, `/user/report/profit-loss`, etc.) and enforced `AccessDeniedHttpException` (`403`) + date validation (`422`) in `DashboardAPIController` and `ReportAPIController` |

---

## 3. Financial Single Source of Truth Formulas

Implemented centrally in `app/Services/ProfitCalculationService.php`:

- **Gross Sales (`sales`):** `SUM(sales.grand_total)` (after item discounts, item taxes `EXCLUSIVE`/`INCLUSIVE`, order discount, order tax, and shipping — matching existing invoice totals).
- **Sales Returns (`sale_returns`):** `SUM(sales_return.grand_total)` filtered by `sales_return.date`.
- **Net Sales (`Revenue`):** `Gross Sales - Sales Returns`.
- **Cost of Goods Sold (`product_cost`):** `(Historical sale_items.product_cost * qty [plus flagged catalog fallback if legacy NULL]) - Returned historical cost from SaleReturn::RECEIVED items on sales_return.date`.
- **Gross Profit (`gross_profit`):** `Net Sales - COGS`.
- **Operating Expenses (`expenses`):** `SUM(expenses.amount)`.
- **Net Profit (`net_profit`):** `Gross Profit - Operating Expenses`.
- **Purchases (`purchases`):** `SUM(purchases.grand_total) - SUM(purchases_return.grand_total)` *(strictly isolated from COGS)*.
- **Cash Received (`payments_received`):** `SUM(sales_payments.amount) + SUM(purchases_return.grand_total)` *(never substitutes for sales revenue)*.

---

## 4. Database Changes & Backup Verification

- **Pre-Change Local Database Backup:** `/Users/macminim4/.gemini/antigravity-cli/brain/7e014cf5-5776-435e-9a2e-251c8ce2184e/scratch/digital_inventory_pos_pre_profit_audit_20261219.sql` (`12 MB`)  
  - **SHA-256:** `7942c5cdbec313084e56676e63ea1afa98825486316d8778cf7ee27839711058`
- **Migration Applied (`2026_12_19_000002_add_profit_reporting_date_indexes.php`):**
  - `sales_return_tenant_date_idx` on `sales_return(tenant_id, date)`
  - `purchases_return_tenant_date_idx` on `purchases_return(tenant_id, date)`
  - `expenses_tenant_date_idx` on `expenses(tenant_id, date)`
  - `sales_payments_sale_date_idx` on `sales_payments(sale_id, payment_date)`
- **Local DB Integrity Verified Post-Run (`digital_inventory_pos`):** `products=1100`, `sales=195`, `purchases=101`, `expenses=70`, `transfers=19`, `adjustments=19`, `users=583`, `tenants=167`.

---

## 5. API & Backend Changes

- `app/Services/ProfitCalculationService.php`: SQL-based `getProfitLossSummary()`, contiguous bucketed `getProfitabilityChartSeries()` (`auto|daily|weekly|monthly`), cache versioning & invalidation (`invalidateCacheForTenant`).
- `app/Traits/InvalidatesProfitCache.php`: Attached to `Sale`, `SaleItem`, `Purchase`, `SaleReturn`, `SaleReturnItem`, `PurchaseReturn`, `Expense`, `Transfer`, `Adjustment`, `SalesPayment`.
- `app/Http/Controllers/API/DashboardAPIController.php` & `routes/api.php`:
  - `GET /api/today-sales-purchases-count` & `GET /api/all-sales-purchases-count`: accept validated `start_date`, `end_date`, `warehouse_id`; block cross-tenant warehouses (`403`); gate profitability fields by `Product::canViewProductCost()` + (`Admin`/`SuperAdmin`/`manage_reports`).
  - `GET /api/dashboard-profitability-chart`: serves `series`, `totals`, `group_by`, `has_missing_cost`, `missing_cost_item_count`, `cost_source`; returns `403` to unauthorized staff roles.
- `app/Http/Controllers/API/ReportAPIController.php`: explicit date-range (`422`) and tenant warehouse (`403`) validation on `getProfitLossReport`.
- `app/Services/InventoryCostingService.php`, `AdjustmentRepository.php`, `AdjustmentAPIController.php`, `TransferRepository.php`, `TransferAPIController.php`: FIFO lifecycle completion for adjustments & transfers.

---

## 6. UI/UX & Frontend Changes

- `resources/pos/src/components/dashboard/TodaySalePurchaseCount.js` & `Dashboard.js`:
  - 10 KPI cards in a 5-per-row desktop `.sm-kpi-grid` (`3` tablet, `2` small tablet, `1` mobile), preserving Cards 1–8 and adding **Gross Profit** & **Net Profit** linking to `/user/report/profit-loss`, with formula tooltips, negative-loss badges, loading spinners, and error retry UI.
  - Synchronized Warehouse selector (`All Warehouses` or store warehouse) and `DateRangePicker` across all 10 cards and chart.
- `resources/pos/src/components/dashboard/ProfitabilityAnalysisChart.js`:
  - Interactive Bar/Line toggle and Auto/Daily/Weekly/Monthly grouping displaying `Net Sales`, `Cost of Goods Sold`, `Gross Profit`, `Net Profit`, summary KPI strip matching P&L totals, crimson bars for negative profit, missing-cost alert banner linking to `/user/report/profit-loss`, loading spinner, empty state, and error/retry UI.
- `resources/pos/src/shared/datepicker/DateRangePicker.js`, `resources/pos/src/constants/index.js`, `resources/pos/src/locales/en.json`: added `Yesterday` and `This Year` presets with `intl` `defaultMessage` safety.
- `resources/pos/src/shared/sharedMethod.js`: clean `-৳` negative currency & compact K/M/B formatting.

---

## 7. Automated Tests & Build Results (Post-Final-Edit)

| Check | Scope / Target | Result |
|---|---|---|
| **PHP Syntax (`php -l`)** | All modified/new PHP controllers, services, traits, migrations | **PASS (0 errors)** |
| **PHPUnit (`ProfitabilityDashboardComprehensiveTest`)** | MySQL `digital_inventory_pos_testing` — `100,000 - 65,000 = 35,000 - 10,000 = 25,000`, adjustments/purchase returns/decimal qty, negative profit, cache invalidation, weekly/monthly chart, 403/422 isolation | **PASS (`3 tests, 44 assertions`)** |
| **PHPUnit (`ProfitCalculationRegressionTest`)** | MySQL `digital_inventory_pos_testing` | **PASS (`5 tests, 41 assertions`)** |
| **PHPUnit (`SalesReportRegressionTest`)** | MySQL `digital_inventory_pos_testing` | **PASS (`2 tests, 38 assertions`)** |
| **PHPUnit (`UserRoleAndLoginRegressionTest`)** | MySQL `digital_inventory_pos_testing` | **PASS (`3 tests, 48 assertions`)** |
| **PHPUnit (`Phase4B4ReportingAndExportTest`, `Phase8UniversalReportExportTest`)** | MySQL `digital_inventory_pos_testing` | **PASS (`6 tests, 68 assertions`)** |
| **PHPUnit (`DashboardRecentSalesOptimizationTest`)** | SQLite CI runner (`RefreshDatabase`) | **PASS (`2 tests, 15 assertions`)** |
| **Focused Jest Suites (`react-scripts test`)** | `profitabilityDashboard`, `pendingRoleAndProfitUi`, `saleReportCrashAndFlow`, `axiosInterceptorAndDashboard` | **PASS (`4 suites, 18 tests, 0 failures`)** |
| **Production Build (`npm run prod`)** | Laravel Mix Webpack production bundle | **PASS (`Exit 0`, `22s`, 4 pre-existing CSS warnings)** |

*(Pre-existing environment baseline items remain unchanged: 3 WebP tests lacking PHP GD `imagewebp()`, 10 pre-existing CRA Jest tests incl. ESM `echarts` transform in `phase2AnalyticsDashboard.test.js`, and `RefreshDatabase` / `SQLite`-only legacy tests when run against live MySQL without `RefreshDatabase` isolation.)*

---

## 8. Authenticated Browser QA Results

Verified via Playwright against `http://127.0.0.1:8000` (`owner@freshmart.demo`, `This Year` filter):
- **Live Data Parity (`apiParityOk: true`):** `Gross Sales = ৳ 41,532.85`, `Net Sales = ৳ 40,754.85`, `COGS = ৳ 34,128.00`, `Gross Profit = ৳ 6,626.85`, `Expenses = ৳ 175,100.00`, `Net Profit = -৳ 168,473.15` (`Net Loss` badge + downward crimson bars), `cost_source = "estimated"`.
- **9 Viewport Responsive Check:** `360×800`, `390×844` (`1` card/row), `768×1024` (`2` cards/row), `1024×768` (`3` cards/row), `1280×720`, `1366×768`, `1440×900`, `1600×900`, `1920×1080` (`5` cards/row) — ALL **9/9** recorded `overflowPx = 0`, `kpiCount = 10`, `overlapCount = 0`, `sidebarTop = 0`, `headerTop = 0` at `scrollY = 560`.
- **10-Module Functional Sweep:** Dashboard, Profit & Loss, Sales Report, Purchase Report, Expenses, Products, Purchases, Warehouses, Sales Returns, Purchase Returns — all rendered with `hasCrashText = false`, `overflowPx = 0`, `0` uncaught JS/console errors, and `0` unexpected failed requests.
- **Permission Verification:** `cashier.central@freshmart.demo` received `403` on `/api/dashboard-profitability-chart` and `/api/profit-loss-report`.
- **Screenshots Captured & Inspected:** `qa_dash_1440x900.png`, `qa_dash_sticky_scroll.png`, `qa_dash_1366x768.png`, `qa_dash_1920x1080.png`, `qa_dash_390x844.png`, `qa_pnl_1440x900.png` under `/Users/macminim4/.gemini/antigravity-cli/brain/7e014cf5-5776-435e-9a2e-251c8ce2184e/scratch/`.

---

## 9. Known Limitations & Remaining Risks

1. **Legacy Catalog Cost Fallback on Pre-FIFO Sales:** Legacy rows seeded or created before `2026_12_19_000001` have `sale_items.product_cost = NULL` and no historical purchase batches (`inventory_cost_layers = 0` for pre-existing FreshMart demo rows). Those are explicitly labeled as catalog-cost fallback (`cost_source = "estimated"` / `"mixed"`) via the chart & P&L warning banners rather than silently hiding or zeroing costs.
2. **File/Default Cache Versioning:** Cache invalidation relies on `Cache::forever` counter keys via `InvalidatesProfitCache`; on multi-node deployments sharing one Redis/Memcached store this works cleanly, while single-node local file cache works reliably within Docker.

---

## 10. Git & Repository Status

- **Branch:** `fix/profit-calculation-and-user-role` (local only)
- **GitHub / Production:** **Untouched** (no push, no merge into `main`, no Hostinger deployment).
