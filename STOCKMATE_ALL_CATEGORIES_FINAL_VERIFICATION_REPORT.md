# StockMate — Final All Categories Verification Report (Read-Only)

**Date:** 2026-12-20  
**Scope:** Read-only verification of the local All Categories pagination fix (`http://127.0.0.1:8000` + local MySQL `digital_inventory_pos`). No source code, database records, stock quantities, or settings were modified, and production was not modified or deployed to.

---

## Overall Verdict: **CONDITIONAL PASS (LOCAL VERIFIED / HISHNA DATA ABSENT LOCALLY)**

- **Pagination Fix & Multi-Warehouse Filtering (Local Verified):** **PASS** — Sequential All Categories pagination, duplicate prevention, category switching, search/clear, cart addition, store/warehouse isolation, and zero-stock handling all verified cleanly with `0` console or API errors.
- **FreshMart `163 vs 158` Discrepancy Investigation:** **PASS (Root Cause Explained)** — The exact `5` non-rendered items (`IDs 456, 427, 398, 369, 340`) are all **zero-stock (`quantity = 0`)** SKUs in Warehouse `339`, intentionally filtered client-side because FreshMart has no `show_pos_stock_product` setting (`NULL` -> `Product.js` hides `quantity <= 0`).
- **Hishna Agro Food Live Execution (`Store 1063`):** **BLOCKED / NOT EXECUTABLE LOCALLY** — `Hishna Agro Food` (`tenant_id = 05322b3a-3170-45e2-9ac7-c56ca23ab23f`, Store `1063`, Warehouses `731` / `732`) does **not** exist in any local database (`digital_inventory_pos`, `digital_inventory_pos_test`, `digital_inventory_pos_testing`, `stockmate_staging_p2`, `stockmate_test`) or local SQL backup (`storage/backups/phase_b_pre_backfill_20261124_180206/digital_inventory_pos_20261124_180206.sql`), and Production (`https://pos.ddgbd.com`) still runs the pre-fix release without committing/pushing/deploying the local fix.

---

## 1. Hishna Agro Food Status (`Store 1063`)

- **Local DB & Backup Check:**
  - Inspected all local schemas (`digital_inventory_pos`, `digital_inventory_pos_testing`, `stockmate_staging_p2`, `stockmate_test`): `0` matching stores (`name LIKE '%Hishna%' OR id IN (1062, 1063)`), `0` Hishna users, and `0` products for tenant `05322b3a-3170-45e2-9ac7-c56ca23ab23f`.
  - Inspected `storage/backups/phase_b_pre_backfill_20261124_180206/digital_inventory_pos_20261124_180206.sql`: `0` matches for `Hishna Agro`.
- **Archived Reference Architecture (`docs/archive/HISHNA_AGRO_POS_PRODUCT_VISIBILITY_STOCK_REGRESSION_REPORT.md`):**
  - Production `Hishna Agro Food` (`admin@hishna.com`, Store `1063`, Tenant `05322b3a-3170-45e2-9ac7-c56ca23ab23f`) uses Warehouses `731` (Home, `29` positive stock / `80` total) and `732` (Restaurant, `27` positive stock / `80` total) with `show_pos_stock_product = "false"`.
- **Equivalent Multi-Warehouse `show_pos_stock_product = "false"` Verification Locally:**
  - Verified identical configuration locally against **StockMate QA Flagship Store** (`test@stockmate.com`, Store `3842`, `show_pos_stock_product = "false"`, WH `3299` with `22/22` in stock and WH `3687` with `11/12` in stock) and **FreshMart Central** (`owner@freshmart.demo`, Store `474`, `163` products across 7 pages + WH `342` with `2` products).
- **Pre-existing Hishna PHPUnit Note:**
  - Running `php artisan test tests/Feature/HishnaWarehouseStockScopeTest.php` fails `3/3` in default SQLite with pre-existing inline schema drift (`SQLSTATE[HY000]: General error: 1 no such column: roles.tenant_id`), unrelated to All Categories pagination.

---

## 2. FreshMart Discrepancy Investigation (`API total = 163`, `Rendered = 158`)

- **Store / Warehouse:** FreshMart Central (`store_id = 474`, `tenant_id = afa562da-b1d3-40e7-9889-8b44d7ed0379`, Warehouse `339` Central Main Warehouse).
- **Store Settings State (`settings` table):**
  - `default_warehouse` = `"339"`
  - `show_pos_stock_product` = **`NULL` (not set)**
- **Why API returned `163` while POS rendered `158`:**
  1. In `resources/pos/src/frontend/components/PosMainPage.js` (`lines 349–351`), `inStockOnly` evaluates to `false` when `show_pos_stock_product === undefined`, so the frontend requests `/api/products` **without** `&in_stock_only=1`, and the backend returns all `163` warehouse-`339` stocked SKUs (including zero-stock rows) across 7 pages (`24 + 24 + 24 + 24 + 24 + 24 + 19`).
  2. In `resources/pos/src/frontend/components/product/Product.js` (`lines 202–212`), `posFilterProduct` intentionally checks `settings?.attributes?.show_pos_stock_product === 'true'`, and otherwise excludes items where `Number(stock.quantity ?? 0) <= 0`.
  3. **All `163` returned API product IDs were unique (`0` duplicates)**, all `158` positive-stock SKUs (`quantity > 0`) rendered accurately, and the **exact `5` excluded products** are all `quantity = 0` in Warehouse `339`:

| Product ID | Name | SKU / Code | Category ID | WH `339` Stock | Reason Excluded from Render |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `456` | Baby Diapers Medium Pack | `FMC-145` | `184` | `0` | Intentional zero-stock frontend filter (`show_pos_stock_product !== 'true'`) |
| `427` | Sweet Dates (Khejur) 500g | `FMC-116` | `180` | `0` | Intentional zero-stock frontend filter (`show_pos_stock_product !== 'true'`) |
| `398` | Lexux Cream Biscuit 250g | `FMC-087` | `177` | `0` | Intentional zero-stock frontend filter (`show_pos_stock_product !== 'true'`) |
| `369` | UHT Liquid Milk 1L | `FMC-058` | `174` | `0` | Intentional zero-stock frontend filter (`show_pos_stock_product !== 'true'`) |
| `340` | Soybean Oil 2L | `FMC-029` | `171` | `0` | Intentional zero-stock frontend filter (`show_pos_stock_product !== 'true'`) |

---

## 3. Exact Verification Counts & Store/Warehouse Isolation

| Store / Warehouse | `show_pos_stock_product` | DB Active WH Rows | DB In-Stock (`>0`) | API `meta.total` | Pages Fetched | Unique API IDs | Duplicate API IDs | Rendered Cards | Excluded Count | Missing / Excluded IDs | Console / API Errors |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| **FreshMart Central — WH `339`** | `NULL` (unset) | `163` | `158` | `163` | `7` (`24×6 + 19`) | `163` | `0` | `158` | `5` (client zero-stock filter) | `456, 427, 398, 369, 340` | `0` / `0` |
| **FreshMart Central — WH `342`** | `NULL` (unset) | `2` | `2` | `2` *(switch verified)* | `1` | — | — | `2` | `0` | None | `0` / `0` |
| **QA Flagship — WH `3299`** | `'false'` | `22` | `22` | `22` (`in_stock_only=1`) | `1` | `22` | `0` | `22` | `0` | None | `0` / `0` |
| **QA Flagship — WH `3687`** | `'false'` | `12` | `11` | `11` (`in_stock_only=1`) | `1` | `11` | `0` | `11` | `1` (server `in_stock_only=1`) | Zero-stock WH `3687` item excluded by API | `0` / `0` |
| **Hishna Agro Food (`1063`)** | `'false'` *(Production)* | N/A locally (`0`) | N/A locally (`0`) | — | — | — | — | — | — | Absent from local DBs | — |

### Isolation Verification
- During FreshMart Central (`WH 339`) sequential pagination across Pages `1–7`, `0` items belonged to any warehouse other than `339` or any store outside tenant `afa562da-b1d3-40e7-9889-8b44d7ed0379`.
- Switching FreshMart warehouse `339 -> 342` isolated POS to the `2` floor items cleanly.
- Switching QA Flagship warehouse `3299 -> 3687` re-queried with `&warehouse_id=3687&in_stock_only=1`, returning strictly the `11` positive-stock SKUs (`[4671, 4660, 4658, 4657, 4656, 4655, 4654, 4652, 4650, 4649, 4647]`).

---

## 4. Recommendations Before Production Rollout

1. Because **Hishna Agro Food (`1063`)** data only lives in Production (not local DBs), verify **Hishna Agro Food** directly on staging (using a sanitized copy of Store `1063`) or immediately after deploying this approved fix to `https://pos.ddgbd.com`.
2. Ensure no unapproved files are committed; working tree source files match the All Categories fix prior to this read-only verification.
