# StockMate — Purchase Product Catalog UI/UX Redesign & Stock Visibility Implementation Report

**Date:** 2026-12-24  
**Repository:** `/Users/macminim4/Projects/StockMate`  
**Scope:** Purchase module ONLY (`CreatePurchase`, `EditPurchase`, `PurchaseForm`, `PurchaseProductCatalog`, `PurchaseVariationPickerModal`, `PurchaseOrderPanel`, and `MainProduct`/`Product` catalog endpoints)  
**Target URL:** `http://localhost:8000`  
**Reference Audit:** `docs/qa/PURCHASE_CATALOG_UX_REDESIGN_AUDIT.md`

---

## 1. Before / After Architecture Summary

| Area | Before | After |
|---|---|---|
| **Stock Filtering (`MainProductAPIController`, `ProductAPIController`, UI)** | Binary `In stock only` toggle switch; when `warehouse_id` was omitted, backend fell back to global `stocks` filtering | Theme-matched `ThemedSelect` **Stock Status** dropdown (`All Products`, `In Stock`, `Out of Stock`); disabled until Warehouse is selected; backend accepts `stock_status=all\|in_stock\|out_of_stock` scoped strictly to the requested warehouse, rejects stock filtering without `warehouse_id` (`422`), and never falls back to global stock in `purchase_catalog=1` |
| **Stock Visibility (`MainProduct.php`, Cards, List, Order Panel, Modal)** | When `warehouse_id` was unset, `warehouse_stock_total` emitted global stock sum; cards overlaid text on thumbnails | Returns `null` (`Select warehouse`) when `warehouse_id` is unset; returns exact warehouse-specific `Stock: {qty}` (and `Stock: 0` when zero or no `manage_stocks` row exists) in a dedicated metrics row separated from `NET COST`; Variation Picker displays each child variation's own SKU and `Stock: {childQty}` |
| **Filter Dropdowns & Reset** | Browser-default `<select className="form-select">` controls; no inline clear button | All 4 filters (`Brand`, `Product Type`, `Stock Status`, `Sort`) upgraded to StockMate orange `<ThemedSelect size="sm" menuPortal />` with a dedicated `Clear Filters` button |
| **Scroll Ergonomics** | 3 nested vertical scrollboxes (`670px` category list, `670px` product grid pane, `340px` order items list) | Natural document-flow grid expansion on the Left Catalog (keeps scroll position stable across `Load More`), sticky desktop Category Sidebar, and single sticky Right Order Panel |
| **Product Images** | Rectangular/inconsistent legacy picker | Mandatory `aspect-ratio: 1 / 1` (`object-fit: contain`) across Grid cards (`179×179`), List rows (`84×84`), Order Item thumbnails (`48×48`), and Variation Picker thumbnails (`44×44`), with clean SVG placeholder for missing images |

---

## 2. Files Changed

### Backend
- **`app/Models/MainProduct.php`** — updated `warehouse_stock_total` in `prepareAttributes()` to return `null` when `catalogWarehouseId === null` instead of summing global stocks across all warehouses.
- **`app/Http/Controllers/API/MainProductAPIController.php`** — added 3-way `stock_status` filtering (`all`, `in_stock`, `out_of_stock` using `whereDoesntHave('products.stock', quantity > 0)` for selected warehouse), prevented global `stocks` fallback when `purchase_catalog=1`, and returned `422` if `stock_status` (`in_stock`/`out_of_stock`) is requested without `warehouse_id`.
- **`app/Http/Controllers/API/ProductAPIController.php`** — added matching `stock_status=all|in_stock|out_of_stock` support for `purchase_catalog=1` / `include_unstocked=1` strictly scoped to `warehouse_id`, preserving existing POS callers.

### Frontend
- **`resources/pos/src/store/action/purchaseCatalogAction.js`** — switched `buildPurchaseCatalogUrl` from `inStockOnly` to `stockStatus` (`stock_status=in_stock` / `stock_status=out_of_stock` emitted only when `warehouseId` is valid).
- **`resources/pos/src/components/purchase/purchaseCatalog.css`** — removed nested inner grid/order scrollboxes, added crisp `.purchase-stock-pill` visual states (`.is-positive`, `.is-low`, `.is-out`, `.is-unselected`) separated inside `.purchase-catalog-item__metrics`, aligned filter grid for 4 `ThemedSelect` dropdowns + `Clear Filters`, and enforced `1:1` square `.purchase-product-image` rules.
- **`resources/pos/src/components/purchase/PurchaseProductCatalog.js`** — integrated StockMate `<ThemedSelect />` for Brand, Product Type, Stock Status (`isDisabled={!warehouseId}`), and Sort; added `Clear Filters`; replaced thumbnail overlay badges with dedicated `Stock: {qty}` / `Stock: 0` / `Select warehouse` metrics row; enforced strict warehouse-only stock resolution (`resolveWarehouseStockQty`).
- **`resources/pos/src/components/purchase/PurchaseVariationPickerModal.js` & `PurchaseOrderPanel.js`** — standardized `Stock: {qty}` pills per child variation and order row (`Select warehouse` when warehouse unselected), removed inner `.purchase-order-items-scroll` clip box.

### Tests
- **`tests/Feature/PurchaseCatalogApiTest.php`** — verified `all`, `in_stock`, `out_of_stock`, `0`-stock / missing-row products appearing under `all` and `out_of_stock`, warehouse switching (`whA1` vs `whA2`), null `warehouse_stock_total` when warehouse omitted, `422` on stock filter without warehouse, combined category+brand+stock filters, sorting, and RBAC cost hiding (`7 passed`).
- **`resources/pos/src/__tests__/purchaseProductCatalog.test.js`** — added `ThemedSelect` mock and assertions covering disabled stock filter when warehouse unset, `All Products` / `In Stock` / `Out of Stock` transitions, `Stock: 25`, `Stock: 3 (Low)`, `Stock: 0`, `Select warehouse` badges, child stock in Variation Picker (`Stock: 8` vs `Stock: 0`), Clear Filters, Edit Purchase regression, calculation totals, Save & duplicate lock (`9 tests passed`).

---

## 3. Verification Summary

- **PHP Lint (`php -l`):** All modified backend files passed with 0 errors.
- **PHPUnit:**
  - `tests/Feature/PurchaseCatalogApiTest.php`: **7 passed, 0 failed**
  - `tests/Feature/ProductCategoryManagementTest.php`: **3 passed, 0 failed**
  - `tests/Unit/MultiPricePhase1FoundationTest.php`: **8 passed, 0 failed**
  - Pre-existing unrelated SQLite baseline issues remain untouched: `P0RbacSecurityTest` (`6 skipped`, requires MySQL), `HishnaWarehouseStockScopeTest` (`3 failed`, missing `units.tenant_id` in minimal SQLite schema), `Phase31PurchasingRemediationTest` (`4 failed`, expects MySQL schema), `VariableProductLifecycleTest` (`1 failed`, missing `roles.tenant_id`).
- **Jest (`react-scripts test`):**
  - `6 suites passed, 53 tests passed, 0 failed`: `purchaseProductCatalog.test.js`, `paginatedProductLoader.test.js`, `phase31SupplierUiAndPurchaseIdempotency.test.js`, `phaseBBarcodeUi.test.js`, `posAllCategoriesPagination.test.js`, `hishnaMultiWarehousePos.test.js`.
  - Pre-existing baseline failures on untouched modules noted separately: `expenseManagementForm.test.js`, `warehouseDynamicForm.test.js`, `hishnaVariationWarehouseStockDisplay.test.js`, and superseded `paginatedProductCatalogIntegration.test.js`.
- **ESLint:** Not installed or configured in this repository (`eslint` binary and `.eslintrc*` absent).
- **Mix Production Build:** `npx mix --production` compiled cleanly (4 pre-existing CSS `autoprefixer` deprecation warnings in `style.css` / `style.rtl.css`), updating `public/js/app.js`, `public/mix-manifest.json`, and emitting `public/js/chunks/purchases.0186f085.js`.

---

## 4. Safety & Git Confirmation

- Worked strictly in `/Users/macminim4/Projects/StockMate` locally.
- Zero Git commits, pushes, merges, tags, deployments, production `.env` reads, or production DB actions performed.
- All prior uncommitted Expense, Warehouse, and Paginated Product Loader work remains preserved intact.
