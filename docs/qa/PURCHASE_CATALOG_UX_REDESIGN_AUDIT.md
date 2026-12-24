# StockMate — Purchase Product Catalog UI/UX Redesign & Stock Visibility Audit

**Date:** 2026-12-24  
**Repository:** `/Users/macminim4/Projects/StockMate`  
**Scope:** Purchase Create/Edit module (`PurchaseForm`, `PurchaseProductCatalog`, `PurchaseVariationPickerModal`, `PurchaseOrderPanel`, and `MainProduct`/`Product` catalog endpoints)  
**Mode:** Local Audit & Design Baseline (Prior to Refinement Implementation)

---

## 1. Executive Summary

Following initial rollout of the 60/40 Purchase Workspace, a focused UX, stock-accuracy, and component consistency audit identified **5 high-impact deficiencies** between the current implementation and StockMate's purchasing workflow requirements:

1. **Global Stock Confusion When Warehouse Is Unselected (`MainProduct.php` & `MainProductAPIController.php`):**
   - When `warehouse_id` is omitted, `MainProduct::prepareAttributes()` sums `stocks` across **all** tenant warehouses into `warehouse_stock_total`, and `MainProductAPIController::index()` falls back to filtering by global positive `stocks` when `in_stock_only=1`.
   - Purchase operations require strict separation: unstocked-warehouse items must never look stocked due to another branch's stock, and stock filtering without a selected warehouse must be blocked/guided rather than using global stock.
2. **Missing `All Products` / `In Stock` / `Out of Stock` 3-Way Filter (`MainProductAPIController.php` & `PurchaseProductCatalog.js`):**
   - Currently only a binary `In stock only` toggle switch exists. Purchasing clerks actively need **Out of Stock** (`stock <= 0` or missing `manage_stocks` row in the selected warehouse) to build reorder POs alongside **In Stock** and **All Products**.
3. **Browser-Default `<select>` Controls Instead of StockMate `ThemedSelect`:**
   - Brand, Product Type, and Sort dropdowns in `PurchaseProductCatalog.js` currently render native `<select className="form-select">` controls instead of StockMate's orange-accented `ThemedSelect` (`react-select` + `orangeSelectTheme`). Additionally, a clear **"Clear Filters"** button is missing from the active filter toolbar.
4. **Stock Label Contrast vs Purchase Cost & Variable Stock Clarity:**
   - Stock indicators (`65 in stock`, `Out of stock (0)`) sit overlaid on product thumbnails and lack a crisp dedicated `Stock: 65` / `Stock: 0` visual badge distinct from Purchase Cost inside the card body/header and list view.
   - When no warehouse is selected, stock status and stock filter disability messaging must be unmistakable.
5. **Excessive Nested Scrollbars & Inner Grid Trap (`purchaseCatalog.css`):**
   - Bounding `.purchase-catalog-grid-pane` (`max-height: 670px; overflow-y: auto`) and `.purchase-order-items-scroll` (`max-height: 340px; overflow-y: auto`) introduced nested scrollbars inside both left and right panels, interfering with Load More scroll continuity and item readability.

---

## 2. Backend & Stock Data Integrity Audit

| Component | Current State | Audited Issue | Required Fix |
|---|---|---|---|
| `MainProduct.php` (`prepareAttributes`) | Returns sum of all `stocks` in `warehouse_stock_total` when `catalogWarehouseId === null` | Global stock value emitted even when no warehouse selected | Return `warehouse_stock_total => null` when `catalogWarehouseId === null` |
| `MainProductAPIController.php` (`index`) | Only supports `in_stock_only=1`; falls back to global `products.stocks` if `! $warehouse` | No `out_of_stock` mode; global stock leakage when `warehouse_id` empty | Support `stock_status=all\|in_stock\|out_of_stock` strictly scoped to selected `$warehouse`; return `422` (or guide UI disabled state) if `stock_status` is `in_stock`/`out_of_stock` without `warehouse_id`; never filter by global `stocks` in `purchase_catalog=1` |
| `ProductAPIController.php` (`index`) | Supports `purchase_catalog=1` + `warehouse_id` + `in_stock_only=1` | Needs parity `stock_status` (`all`\|`in_stock`\|`out_of_stock`) without breaking POS | Add `stock_status` scoped to `$warehouseId` only; keep existing POS callers unchanged |
| Variation Stock Isolation | `MainProductAPIController::show($id)` hydrates `products.stock` per child | Works cleanly once child stock is read | Ensure `PurchaseVariationPickerModal` clearly shows `Stock: {childQty}` per child and never substitutes parent stock |
| Stock Ledger & Accounting | `PurchaseRepository::storePurchase` / `StockMovementService::increase` | Browsing never mutates `manage_stocks` | Preserve untouched |

---

## 3. Frontend UI/UX Audit

### 3.1 Stock Visibility & Dropdown Rules
- Replace `In stock only` toggle with `ThemedSelect` (`All Products`, `In Stock`, `Out of Stock`), **disabled until `warehouse_id` is selected** (resetting cleanly to `all` when warehouse clears).
- Upgrade `Brand`, `Product Type`, and `Sort` dropdowns to `ThemedSelect` (`size="sm"`, `menuPortal={true}`).
- Add a clear **`Clear Filters`** button in the filter toolbar whenever any search/category/brand/type/stock/sort filter is active.
- Standardize stock badge wording in **Grid**, **List**, and **Variation Modal**:
  - Stocked (`qty > stock_alert`): `Stock: {qty}` (success green pill)
  - Low stock (`0 < qty <= stock_alert`): `Stock: {qty} (Low)` (warning amber pill)
  - Zero or missing stock record (`qty <= 0`): `Stock: 0` (danger/out pill — never blank, null, or undefined)
  - No warehouse selected: `Select warehouse` (neutral slate pill)
- Ensure Purchase Cost uses its own cleanly styled row (`Purchase Cost: ৳ 72.00` or `Cost restricted` per `Product::canViewProductCost`) visually distinct from Stock pills.

### 3.2 Layout, Square Images & Scrolling Ergonomics
- Maintain the **60/40 two-column structure** (`PurchaseProductCatalog` left ~60%, `PurchaseOrderPanel` right ~40%) beneath the 3-column Purchase Information bar (`Date`, `Warehouse`, `Supplier`).
- Retain mandatory **`aspect-ratio: 1 / 1`** (`object-fit: contain` on clean `#ffffff` canvas with centered SVG placeholder) across Grid cards, List rows, Order Item thumbnails, and Variation Picker thumbnails.
- Remove `max-height: 670px; overflow-y: auto` from `.purchase-catalog-grid-pane` so browsing and `Load More` scroll smoothly with the document viewport without scroll jumping or nested traps.
- Use `position: sticky; top: 1rem` with single clean outer scroll (`max-height: calc(100vh - 2rem); overflow-y: auto` only when taller than viewport) on `.purchase-order-panel` and remove the inner 340px clip box on order items.
