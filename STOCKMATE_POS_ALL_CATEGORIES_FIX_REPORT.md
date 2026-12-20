# StockMate POS — "All Categories" Product Listing Fix Report

**Date:** 2026-12-20  
**Branch:** `fix/profit-calculation-and-user-role`  
**Base HEAD:** `69d79b7d579c14450138bf62db176d45f99558bf`  

---

## 1. Executive Summary

Resolved the POS "All Categories" product listing defect where selecting **All Categories** remained stuck at 10 product cards despite displaying a **Load More** button, triggered runaway Page-1 API loops on Load More / bottom scroll, and leaked items across category switches.

The fix preserves efficient server-side pagination (`page[size]=24`, capped at `100` on the backend), adds deterministic backend ordering and multi-request-safe criteria binding, protects the frontend against stale/duplicate requests, and passes all Jest, PHPUnit, Mix production build, and live Playwright regression checks with zero console or API errors.

---

## 2. Root Causes Confirmed (Phase 1)

1. **Missing `page[number]` and invalid `page[size]=0` in `fetchBrandClickable`** (`resources/pos/src/store/action/pos/posAllProductAction.js`):
   - `fetchBrandClickable` accepted `pageNumber = 1` as a parameter **but never appended `&page[number]=${pageNumber}`** to the `GET /api/products` request URL, and hardcoded `&page[size]=0`.
   - On the backend (`app/helpers.php` `getPageSize()`), `page[size] < 1` intentionally falls back to `$default = 10` (`per_page = 10`, `max = 100`).
   - Result: initial load returned only Page 1 (10 items), and clicking **Load More** or scrolling called `onScrollCallAPI(page + 1)`, which fetched the **exact same Page 1 URL again**. `posAllProductReducres.js` deduplicated those same 10 IDs (`0` net new cards), trapping the catalog at 10 cards permanently.
2. **Scroll/Load-More Loop & Stale Cross-Category Contamination** (`Product.js`, `posAllProductReducres.js`, `totalProductRecordReducer.js`, `posAllProductAction.js`):
   - `handleScroll` / `handleLoadMoreClick` in `resources/pos/src/frontend/components/product/Product.js` lacked a synchronous in-flight guard (`loadingMoreRef`) and `!isLoading` check; because adding 0 new items kept `.product-list-block` scrolled at the bottom, ~22 duplicate Page-1 requests fired repeatedly.
   - `FETCH_BRAND_CLICKABLE` in `resources/pos/src/store/reducers/pos/posAllProductReducres.js` always merged/appended `action.payload` into `state` even on `page = 1`, while `fetchBrandClickable` had no stale-response sequence guard and `totalProductRecordReducer.js` did not reset `totalProductRecord` on `RESET_PRODUCT`. When switching from `All Categories` to an individual category (e.g., `QA Electronics`, 6 DB products), late responses + append semantics produced 12 cards instead of 6.
3. **Unstable Tie-Breaker Order & Stale Request Injection on Multi-Request Criteria** (`ProductAPIController.php`, `JSONApiFilterCriteria.php`, `JSONApiSortingCriteria.php`):
   - `Product` had no `$defaultSort`, meaning sequential paginated `ORDER BY`-less SQL queries had no deterministic row tie-breaker.
   - `JSONApiFilterCriteria::filterIdFields()` and `JSONApiSortingCriteria::apply()` read from `$this->request` captured in constructor scope rather than `request()`, which retained the first request's filter state across sequential requests handled on the same cached route controller instance in long-lived/PHPUnit test runners.

---

## 3. Affected Files & Functions

| Area | File | Function / Symbol | Change Summary |
| :--- | :--- | :--- | :--- |
| **Backend API** | `app/Http/Controllers/API/ProductAPIController.php` | `index()` | Added deterministic tie-breaker `$products->orderBy('products.id', 'desc')` when `sort` query param is omitted so pages 1..N never repeat or omit rows. |
| **Backend Criteria** | `app/Repositories/Criteria/JSONApiFilterCriteria.php` | `filterIdFields()` | Read active query parameters via `request()` dynamically instead of constructor-cached `$this->request`. |
| **Backend Criteria** | `app/Repositories/Criteria/JSONApiSortingCriteria.php` | `apply()` | Read/update active `sort` parameter via `request()` dynamically instead of constructor-cached `$this->request`. |
| **Redux Action** | `resources/pos/src/store/action/pos/posAllProductAction.js` | `POS_PRODUCT_PAGE_SIZE`, `fetchBrandClickable()` | Added `&page[size]=24` (clamped `1..100`) and `&page[number]=${normalizedPage}`, URL-encoded `search`, added `latestFetchBrandRequestId` sequence guard, always synced `totalProductRecord`, dispatched `meta: { append: normalizedPage > 1 }`, and cleared `setLoading(false)` on errors. |
| **Redux Reducers** | `resources/pos/src/store/reducers/pos/posAllProductReducres.js` | `FETCH_BRAND_CLICKABLE` | Replaced `state` cleanly with deduplication when `!action.meta?.append` (`page = 1`); merged/appended deduplicated items only when `action.meta?.append` (`page > 1`). |
| **Redux Reducers** | `resources/pos/src/store/reducers/totalProductRecordReducer.js` | `RESET_PRODUCT` | Reset `totalProductRecord` to `0` on `productActionType.RESET_PRODUCT`. |
| **POS Container** | `resources/pos/src/frontend/components/PosMainPage.js` | `setCategory()`, `setBrand()`, `onScrollCallAPI()`, `onSearchProduct()`, `executeStoreSwitch()` | Tracked `searchQuery` & `filterNonce`, preserved active search when paginating (`onScrollCallAPI`), reset search/page cleanly on category/brand/store changes, and passed `categoryId` to `<Category />`. |
| **Category Sidebar** | `resources/pos/src/frontend/components/Category.js` | `Category` | Synced active `productCategoryName` highlight when parent `categoryId` resets. |
| **Product Grid** | `resources/pos/src/frontend/components/product/Product.js` | `requestNextPage()`, `handleScroll()`, `handleLoadMoreClick()` | Added synchronous `loadingMoreRef` guard, `!isLoading` check, unified pagination trigger, and automatic scroll-to-top reset when filters reset. |
| **Search Bar** | `resources/pos/src/frontend/components/product/ProductSearchbar.js` | `handleOnSearch()` | Tracked `hasActiveTextSearchRef` so clearing text search (or resolving an exact match after partial search) restores the active category grid via `onSearchProduct("")`. |
| **Tests** | `resources/pos/src/__tests__/hishnaMultiWarehousePos.test.js` | URL assertion test | Updated expected `fetchBrandClickable` query string to `&page[size]=24&page[number]=1`. |
| **Tests (New)** | `resources/pos/src/__tests__/posAllCategoriesPagination.test.js` | 6 Jest test cases | Unit & component coverage for `page[size]=24`/`page[number]`, Load More append/dedup, category switch replacement, stale-response cancellation, error loading cleanup, search total sync, and sidebar highlight sync. |
| **Tests (New)** | `tests/Feature/PosAllCategoriesPaginationTest.php` | `test_all_categories_paginates_all_store_products_deterministically_without_duplicates_and_respects_filters` | MySQL feature test covering 30-item multi-page All Categories (`24 + 6 = 30`, zero duplicates), tenant/warehouse isolation, category filtering (`15`), empty category (`0`), zero-stock (`in_stock_only=0` vs `1`), archived exclusion, and barcode/SKU search. |

---

## 4. Before vs. After Behavior

| Scenario | Before | After |
| :--- | :--- | :--- |
| **All Categories Initial Load (`test@stockmate.com`, 22 items)** | Rendered 10 cards + "Load More" (`page[size]=0` -> default 10, no `page[number]`). | Loads all 22 eligible store products on Page 1 (`page[size]=24&page[number]=1`); no redundant Load More shown. |
| **All Categories Multi-Page Catalog (`owner@freshmart.demo`, 163 items)** | Stuck at 10 cards; clicking Load More re-requested Page 1 in a runaway loop. | Initial load fetches Page 1 (`24` API items; `23` in-stock cards); 6 Load More clicks advance `page[number]=2..7` cleanly (`23 -> 46 -> 70 -> 93 -> 116 -> 139 -> 158` in-stock cards, `163` total API items across 7 pages, 0 duplicates, Load More hides at end). |
| **Switch `All Categories -> Individual Category -> All Categories`** | Appended/mixed stale items (`QA Electronics` showed 12 cards for a 6-product DB category). | Resets page to `1`, discards stale in-flight requests, replaces catalog state cleanly (`QA Electronics` = 6 cards; `Rice & Grains` = 10 cards), and restores `All Categories` cleanly. |
| **Search & Clear Search** | `isProductSearch=true` skipped `totalProductRecord`; clearing input left grid stale. | Updates `totalProductRecord` cleanly, encodes query strings, preserves active search across Load More, and restores category catalog on clear. |

---

## 5. Verification & Test Results

### A. PHP Syntax Checks
- `php -l` passed with zero syntax errors on:
  - `app/Http/Controllers/API/ProductAPIController.php`
  - `app/Repositories/Criteria/JSONApiFilterCriteria.php`
  - `app/Repositories/Criteria/JSONApiSortingCriteria.php`
  - `tests/Feature/PosAllCategoriesPaginationTest.php`

### B. PHPUnit Feature Tests (MySQL `digital_inventory_pos_testing`)
- `tests/Feature/PosAllCategoriesPaginationTest.php`: **1 passed** (`23 assertions`)
- `tests/Feature/PosRedesignPhaseBBackendTest.php`: **3 passed, 1 skipped** (inline SQLite rollback test skipped on MySQL by existing design)
- `tests/Feature/FreshMartPostQaRemediationTest.php`: **4 passed**

### C. Jest Frontend Tests
- Ran targeted POS test suites (`posAllCategoriesPagination|hishnaMultiWarehousePos|phase5APosUiUxRemediation|posRedesignPhaseD2|phaseBBarcodeUi`):
  - **8 test suites passed, 52 tests passed, 0 failed.**

### D. Production Frontend Build
- Ran Laravel Mix production build (`NODE_ENV=production`):
  - Compiled cleanly (`public/js/app.js` `1,929,619` bytes, `public/mix-manifest.json` `10,129` bytes, webpack compiled with 4 pre-existing CSS autoprefixer warnings).

### E. Live Playwright Verification (`http://127.0.0.1:8000`)
- **QA Store (`test@stockmate.com`, warehouse `3299`):**
  - Initial `All Categories`: `22` cards rendered (`0` duplicates), `page[size]=24&page[number]=1`, `meta.total = 22`.
  - Switch to `QA Electronics` (`2716`): `6` cards rendered (`meta.total = 6`).
  - Switch back to `All Categories`: `22` cards rendered.
  - Search `"QA"` & clear search: `22` cards matched, restored cleanly to `22` on clear.
  - Product click add-to-cart: `summary-total-qty` incremented `0 -> 1`.
  - Browser console errors: `0` | HTTP >=400 API errors: `0`.
- **FreshMart Demo (`owner@freshmart.demo`, warehouse `339`):**
  - Initial `All Categories`: `23` in-stock cards rendered from `24` Page-1 API items (`meta.total = 163`, `last_page = 7`).
  - Sequential `Load More` across Pages 2–7: `23 -> 46 -> 70 -> 93 -> 116 -> 139 -> 158` unique cards rendered (`163` total API items: `24+24+24+24+24+24+19`), Load More disappeared after Page 7.
  - Switch to `Rice & Grains` (`168`): `10` cards rendered (`meta.total = 10`).
  - Switch back to `All Categories`: `23` Page-1 cards restored.
  - Search `"QA"` & clear search: `1` matched card (`meta.total = 1`, Load More hidden), restored to `23` on clear.
  - Product click add-to-cart: `summary-total-qty` incremented `0 -> 1`.
  - Browser console errors: `0` | HTTP >=400 API errors: `0`.

---

## 6. Remaining Risks & Notes

- **Unset `show_pos_stock_product` setting discrepancy (pre-existing minor behavior):** When a store has never explicitly saved `show_pos_stock_product` (`undefined`), `PosMainPage.js` keeps `inStockOnly = false` until settings load, whereas `Product.js` client-side filters out zero-stock items (`quantity <= 0`). For stores with saved `show_pos_stock_product` (`'false'` or `'true'`), backend and frontend filtering match identically. Left unchanged to preserve existing `hishnaMultiWarehousePos` async settings loading behavior.
- No migrations were run, production was not touched, and no git commit/push/deploy actions were performed.
