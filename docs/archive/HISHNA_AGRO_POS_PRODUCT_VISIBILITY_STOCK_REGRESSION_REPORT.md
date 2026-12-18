# HISHNA AGRO FOOD — PRODUCTION POS PRODUCT VISIBILITY & STOCK REGRESSION AUDIT

**Audit Status:** Root Cause Identified, Isolated Fix Implemented & Verified Locally (**NOT DEPLOYED TO PRODUCTION**)  
**Production URL:** `https://pos.ddgbd.com`  
**Tenant / User:** `Hishna Agro Food` (`admin@hishna.com`, User ID: `1159`, Tenant ID: `05322b3a-3170-45e2-9ac7-c56ca23ab23f`, Store ID: `1063`)  
**Warehouses:** Home (`731`, `pos_enabled: true`), Restaurant (`732`, `pos_enabled: true`, `default_warehouse = 732`), `warehouse` (`730`, `pos_enabled: false`)  
**Staged Fix Overlay:** `../Stock_Mate_pos_regression_fix`

---

## 1. Executive Summary & Live Production Baseline (Read-Only Verified)

Production database stock matches the completed Excel reconciliation (`1,568` combined units across `80` child SKUs and `37` root `main_products`):
- **Home Warehouse (`731`):** `29` positive-stock SKUs, `51` zero-stock SKUs, `1,328` units total (`HAF-0004`: `144`, `HAF-0005`: `25`, `HAF-0006`: `0`)
- **Restaurant Warehouse (`732`, POS default):** `27` positive-stock SKUs, `53` zero-stock SKUs, `240` units total (`HAF-0004`: `0`, `HAF-0005`: `0`, `HAF-0006`: `0`)
- **Unused Warehouse (`730`):** `0` stock records (`pos_enabled: false`)

Despite accurate database stock, live POS on production (`show_pos_stock_product = "false"`, `default_warehouse = "732"`) exhibits three compounding regressions:

---

## 2. Exact Root Causes & Live Evidence

### Root Cause 1 (Primary): POS Paginates Across Zero-Stock SKUs Before Filtering (`ProductAPIController::index()` + `posAllProductAction.js` + `Product.js`)
- `PosMainPage.js` initializes POS by calling `fetchBrandClickable(brandId, categoryId, 732, 1)`, which requests:
  `GET /api/products?filter[brand_id]=&filter[product_category_id]=&warehouse_id=732&filter[search]=&page[size]=30&page[number]=1`
- `ProductAPIController::index()` constrains the `stock` relation to `warehouse_id=732`, **but paginates `page[size]=30` across all `80` SKUs (including `53` zero-stock SKUs in `732`)**.
- **Live Production Page 1 Evidence:**
  - **Restaurant (`732`) Page 1 (`30` items returned, `meta.total = 80`):** Only **`2` of `30`** items (`HAF-0002` qty `2`, `HAF-0008` qty `1`) have `stock.quantity > 0` (`sum(stock.quantity) = 3` out of `240`). The remaining `25` in-stock Restaurant SKUs are pushed onto Pages 2–3.
  - **Home (`731`) Page 1 (`30` items returned, `meta.total = 80`):** Only **`14` of `30`** items have `stock.quantity > 0` (`sum(stock.quantity) = 893` out of `1,328`).
- `Product.js` (`posFilterProduct`, lines 186–198) then filters Page 1 client-side when `show_pos_stock_product === 'false'`, leaving **only 2 product cards** in Restaurant (`732`). Because 2 cards do not overflow `.product-list-block`, scroll pagination (`handleScroll`) never triggers, and `ProductSearchbar`'s local autocomplete only sees those 2 in-stock SKUs.

### Root Cause 2: `Product::prepareAttributes()` Returns Combined `in_stock` Even When `warehouse_id` Is Filtered (`app/Models/Product.php`)
- `ProductAPIController::index()` eagerly loads `'stocks.warehouse'` (all warehouses) alongside `'stock'` (filtered to `$warehouseId`).
- `Product::prepareAttributes()` sets `'in_stock' => $this->inStock($this->id)`, which sums `$this->stocks->sum('quantity')` across **all** warehouses.
- **Live Production Evidence (`warehouse_id=732`):**
  - `HAF-0004` returns `stock.warehouse_id = 732`, `stock.quantity = 0`, **but `in_stock = 144`** (Home stock).
  - `HAF-0008` returns `stock.warehouse_id = 732`, `stock.quantity = 1`, **but `in_stock = 51`** (Home `50` + Restaurant `1`).
  - Page 1 for `732` reports `sum(stock.quantity) = 3` vs `sum(in_stock) = 896`.

### Root Cause 3: Disabled Warehouse `730` Exposed in POS `WarehouseDropDown` (`WarehouseDropDown.js`)
- `/api/warehouses?page[size]=0` returns all 3 tenant warehouses including `730` (`name: "warehouse"`, `pos_enabled: false`).
- `WarehouseDropDown.js` did not filter out `pos_enabled === false`, exposing `730` (which returns `0` products) in the POS warehouse selector.

---

## 3. Isolated Fix Implemented (Before/After Behavior)

1. **`app/Http/Controllers/API/ProductAPIController.php` (`index()`):**
   - Added optional `in_stock_only` boolean filter (`filter_var($request->get('in_stock_only'), FILTER_VALIDATE_BOOLEAN)`). When true with `warehouse_id`, filters `manage_stocks.quantity > 0` **before** `paginate($perPage)`.
   - When `warehouse_id` is provided, sets `$product->useWarehouseScopedInStock = true` on the returned `Product` collection items.
2. **`app/Models/Product.php` (`prepareAttributes()`):**
   - Added `public bool $useWarehouseScopedInStock = false;`. When true and `stock` is loaded, `in_stock` returns `(float) ($this->stock?->quantity ?? 0)` instead of combining all warehouses.
   - `MainProductAPIController::index()` and `show()` do **not** set this flag, preserving combined totals and per-warehouse breakdown in Admin Product List, Product Detail, and Warehouse Breakdown Drawer.
3. **`resources/pos/src/store/action/pos/posAllProductAction.js` (`fetchBrandClickable`):**
   - Added optional `inStockOnly = false` parameter; appends `&in_stock_only=1` when true.
4. **`resources/pos/src/frontend/components/PosMainPage.js`:**
   - Computes `inStockOnly = settings?.attributes?.show_pos_stock_product !== undefined && settings?.attributes?.show_pos_stock_product !== "true"` and passes it to `fetchBrandClickable` on initial load, warehouse/category/brand switch, scroll pagination, and product search.
5. **`resources/pos/src/frontend/components/pos-dropdown/WarehouseDropDown.js`:**
   - Filters `warehouses` by `warehouse?.attributes?.pos_enabled !== false`, hiding disabled warehouse `730` while preserving `Home (731)` and `Restaurant (732)`.

### Expected Warehouse Counts After Fix (`show_pos_stock_product = "false"`)
| Warehouse | Before Fix (Page 1 Visible) | After Fix (Page 1 Visible) | Total In-Stock SKUs | Total Units |
|---|---:|---:|---:|---:|
| Restaurant (`732`, default) | `2` cards (`3` units) | **`27` cards (`240` units)** | `27` | `240` |
| Home (`731`) | `14` cards (`893` units) | **`29` cards (`1,328` units)** | `29` | `1,328` |

---

## 4. Verification Results (Local Regression Suites & Production Build)

- **PHPUnit (`vendor/bin/phpunit tests/Feature/HishnaWarehouseStockScopeTest.php tests/Feature/PosRedesignPhaseBBackendTest.php`):**
  - `OK (3 tests, 39 assertions)` — covers Home (`731`) & Restaurant (`732`) `in_stock_only=1/0`, warehouse-scoped `in_stock`, search + category filters, tenant isolation, and Admin `MainProductAPIController::show` warehouse breakdown.
- **Jest (`hishnaMultiWarehousePos.test.js` & `hishnaVariationWarehouseStockDisplay.test.js`):**
  - `Test Suites: 2 passed, 2 total | Tests: 11 passed, 11 total` — covers Home/Restaurant visibility, `show_pos_stock_product` ON/OFF, `WarehouseDropDown` hiding `pos_enabled=false` (`730`), `fetchBrandClickable` `in_stock_only=1` URLs, `PosMainPage` store switch reset, and Admin `ProductDetail` / `Product` warehouse breakdown.
- **Production Mix Build (`npm run production`):**
  - `webpack compiled with 4 warnings` (exit code `0`), `/js/app.js?id=bde1cf49901cff4ee6a00da268368f5e`.
  - Bundle verified to retain all SaaS modules (`account/subscription`: 8, `form-field-settings`: 9, `import-jobs`: 10, `custom-reports`: 16, `pos-redesigned`: 117, `sm-wh-dropdown`: 24, `sm-stock-breakdown-btn`: 5) alongside `in_stock_only` and `pos_enabled`.

---

## 5. Remaining Manual QA & Deployment-Ready Status

- **Production Status:** **Not modified** during this audit/fix stage (read-only queries only).
- **Staged Overlay Ready:** `../Stock_Mate_pos_regression_fix` contains only:
  - `app_overlay/app/Models/Product.php`
  - `app_overlay/app/Http/Controllers/API/ProductAPIController.php`
  - `public_overlay/js/app.js`
  - `public_overlay/mix-manifest.json`
- **Remaining Manual QA (post-deployment):** Hard-refresh `https://pos.ddgbd.com/user/pos` as `admin@hishna.com`, verify Restaurant (`732`) displays all `27` in-stock products on load, switch to Home (`731`) and verify `29` in-stock products, confirm `730` (`warehouse`) is hidden from the POS warehouse dropdown, and verify POS Settings zero-stock toggle ON/OFF.
