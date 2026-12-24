# StockMate — Purchase Workspace Layout Refinement Report

**Date:** December 24, 2026  
**Scope:** Local development (`http://localhost:8000`) — Purchase Create & Edit layout refinement only  
**Status:** Complete (Local verification passed; zero remote/production/git commit actions)

---

## 1. Objective

Move the **Purchase Information** fields (`Date *`, `Warehouse *`, `Supplier *`) out of the full-width top bar above `.purchase-workspace` and place them inside the **RIGHT COLUMN** directly above **Purchase Order**, keeping **Product Catalog** independently positioned in the **LEFT COLUMN**.

---

## 2. Files Changed

- `resources/pos/src/components/purchase/PurchaseForm.js`
  - Removed the full-width `.purchase-info-card` wrapper above `[data-testid="purchase-workspace"]`.
  - Wrapped the right panel inside `<div className="purchase-right-column" data-testid="purchase-right-column">` directly following `<PurchaseProductCatalog />` inside `.purchase-workspace`.
  - Placed the `Purchase Information` card (`data-testid="purchase-info-card"`) directly above `<PurchaseOrderPanel />` inside `.purchase-right-column`, with `Date *` (`col-sm-6 col-12`) + `Warehouse *` (`col-sm-6 col-12`) on row 1 and `Supplier *` (`col-12`) on row 2.
- `resources/pos/src/components/purchase/purchaseCatalog.css`
  - Updated `.purchase-info-card` spacing (`margin-bottom: 0`) and added `.purchase-info-card__header` matching `.purchase-order-panel__header`.
  - Added `.purchase-right-column` (`display: flex; flex-direction: column; gap: 1rem; min-width: 0;`) with desktop sticky positioning at `@media (min-width: 992px)` (`position: sticky; top: 1rem; align-self: start;`).
  - Removed `max-height: calc(100vh - 2rem); overflow-y: auto;` from `.purchase-order-panel` so the right column has no nested scrollbars and dropdown/datepicker popovers are never clipped.
  - Configured `.purchase-workspace` grid breakpoints:
    - `>= 1200px`: `minmax(0, 1.5fr) minmax(0, 1fr)` (60% Left / 40% Right)
    - `992px–1199.98px`: `minmax(0, 1.35fr) minmax(0, 1fr)`
    - `<= 991.98px`: `1fr` (single-column stack with `Purchase Information` preceding `Purchase Order`)
- `resources/pos/src/__tests__/purchaseProductCatalog.test.js`
  - Updated `PurchaseForm` integration test to assert exact DOM hierarchy:
    - `workspace.children` equals `[catalog, rightColumn]`
    - `rightColumn.children` equals `[infoCard, orderPanel]`
    - `catalog.contains(infoCard)` is `false`
- Rebuilt local Laravel Mix production bundle:
  - `public/mix-manifest.json` -> `/js/chunks/purchases.4e0b7551.js`
  - `public/js/app.js`
  - `public/js/chunks/purchases.4e0b7551.js`

---

## 3. Before vs. After Layout

| Area | Before | After |
|---|---|---|
| Top full-width bar above `.purchase-workspace` | `.purchase-info-card` (`Date *`, `Warehouse *`, `Supplier *`) spanned full width above catalog + order | Removed completely; `.purchase-workspace` starts directly under the page header |
| Left column (`~60%`) | `Product Catalog` | `Product Catalog` (independent column with search, filters, category list, 1:1 square cards, pagination) |
| Right column (`~40%`) | `Purchase Order` only (inside scrollable sticky box) | Vertical flex column: 1. `Purchase Information` (`Date *`, `Warehouse *`, `Supplier *`) → 2. `Purchase Order` (`Items`, `Order Summary`, `Order Tax`/`Discount`/`Shipping`, `Status`/`Payment Status`/`Note`, `Save`/`Cancel`), sticky on `>= 992px` without nested scrollbars |
| Mobile / Tablet (`<= 991.98px`) | Stacked below full-width info bar | Single-column stack with `Product Catalog` then `Purchase Information` directly before `Purchase Order`, zero horizontal overflow |

---

## 4. Automated Test Results

### Jest (`react-scripts test`)
Command:
`SKIP_PREFLIGHT_CHECK=true CI=true ./node_modules/.bin/react-scripts test --watchAll=false --roots resources/pos/src --testMatch "**/__tests__/**/*.test.js" --testPathPattern="purchaseProductCatalog|phase31SupplierUiAndPurchaseIdempotency|phaseBBarcodeUi|posAllCategoriesPagination|hishnaMultiWarehousePos|paginatedProductLoader"`

Result: **6 suites passed, 53 tests passed (0 failures)**
- `resources/pos/src/__tests__/purchaseProductCatalog.test.js`
- `resources/pos/src/__tests__/paginatedProductLoader.test.js`
- `resources/pos/src/__tests__/phaseBBarcodeUi.test.js`
- `resources/pos/src/__tests__/posAllCategoriesPagination.test.js`
- `resources/pos/src/__tests__/phase31SupplierUiAndPurchaseIdempotency.test.js`
- (and matching POS multi-warehouse suite)

### PHPUnit
Command: `php artisan test tests/Feature/PurchaseCatalogApiTest.php`  
Result: **7 passed (0 failures)**

### Laravel Mix Production Build
Command: `npx mix --production --no-progress`  
Result: `webpack compiled with 4 warnings` (0 errors; existing autoprefixer `color-adjust` notice in `style.rtl.css`).

---

## 5. Live Browser QA (`http://localhost:8000`)

Executed via headless Chrome CDP (`scratch/browser_qa.mjs`) after production Mix build:

- **Create Purchase (`/user/purchases/create`) — Desktop `1440×900`:**
  - `infoCardCount`: `1`
  - `infoInsideWorkspace`: `true`
  - `infoInsideRightCol`: `true`
  - `infoBeforeOrderInDom`: `true`
  - `catalogLeftOfRightCol`: `true`
  - `infoAboveOrderRect`: `true`
  - Column ratio: `0.6` left / `0.4` right
  - `noNestedScrollbar`: `true`
  - `docOverflow`: `false`
  - Square 1:1 images (`[1, 1, 1, 1]`), `brokenImages: 0`
  - Warehouse switching (`Central Retail Floor` → `Central Main Warehouse`) refreshed card stock counts (`Stock: 0` / `Stock: 10 (Low)` → `Stock: 65`)
  - Stock filter (`All Products` 162, `In Stock` 1, `Out of Stock` 161), Clear Filters, List View (`imgRatio: 1`), and adding qty `2` (`1 item`, `৳ 144.00`) all passed.
- **Create Purchase — Tablet `768×1024`:**
  - `docOverflow`: `false` (`scrollWidth: 763`, `innerWidth: 768`)
  - `stackedSingleCol`: `true`, `infoAboveOrder`: `true`, `squareRatio`: `1`
- **Create Purchase — Mobile `390×844`:**
  - `docOverflow`: `false` (`scrollWidth: 390`, `innerWidth: 390`)
  - `stackedSingleCol`: `true`, `infoAboveOrder`: `true`, `squareRatio`: `1`
- **Edit Purchase (`/user/purchases/edit/76`) — Desktop `1440×900`:**
  - `catalogLeftOfRightCol`: `true`, `infoAboveOrder`: `true`
  - Hydrated order items (`3 items`, `৳ 9350.00`, `Stock: 258 1kg`) and catalog warehouse stock (`Stock: 65`).
- **Errors:** `consoleErrors: []`, `pageErrors: []`, `failedResponses: []`

### Screenshots Captured & Verified
- [qa_layout_desktop_1440.png](file:///Users/macminim4/.gemini/antigravity-cli/brain/8f83211b-cc6c-40cd-a442-59c894946e28/scratch/qa_layout_desktop_1440.png)
- [qa_layout_tablet_768.png](file:///Users/macminim4/.gemini/antigravity-cli/brain/8f83211b-cc6c-40cd-a442-59c894946e28/scratch/qa_layout_tablet_768.png)
- [qa_layout_mobile_390.png](file:///Users/macminim4/.gemini/antigravity-cli/brain/8f83211b-cc6c-40cd-a442-59c894946e28/scratch/qa_layout_mobile_390.png)
- [qa_layout_edit_1440.png](file:///Users/macminim4/.gemini/antigravity-cli/brain/8f83211b-cc6c-40cd-a442-59c894946e28/scratch/qa_layout_edit_1440.png)

---

## 6. Known Limitations & Notes

- On `< 992px` stacked viewports (`768px`, `390px`), `Product Catalog` renders above `.purchase-right-column` in DOM order, while `Purchase Information` renders immediately before `Purchase Order` inside `.purchase-right-column`.
- On `768px`–`991.98px` tablet viewports, stacking (`grid-template-columns: 1fr`) was used so two-column purchase controls, item controls, and totals do not become cramped; `>= 992px` uses two columns (`minmax(0, 1.35fr) minmax(0, 1fr)` at `992px–1199px`, `minmax(0, 1.5fr) minmax(0, 1fr)` at `>= 1200px`).

---

## 7. Git Status & Environment Safety

- `git diff --check` exited `0`.
- All existing uncommitted changes and untracked reports across Expense, Dynamic Form, Warehouse Form, and Purchase Catalog remain intact.
- Local only: no Git commit, push, merge, tag, deployment, or production change performed.
