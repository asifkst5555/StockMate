# StockMate — Purchase Product Catalog UX & Architecture Audit

**Date:** 2026-12-24  
**Repository:** `/Users/macminim4/Projects/StockMate`  
**Scope:** Local UX & Architecture Audit Only (Zero application source code modified)  
**Target Area:** Purchase Create/Edit (`CreatePurchase.js`, `EditPurchase.js`, `PurchaseForm.js`, `ProductSearch.js`, `PurchaseTable.js`) and supporting Product/Category/Brand APIs

---

## Executive Summary

StockMate's Purchase Create/Edit workflow currently relies on a single autocomplete search input (`ProductSearch.js`) backed by `fetchAllProducts()`, which downloads the entire active product catalog in sequential `100`-row pages into Redux on warehouse selection and filters it client-side with Fuse.js. While this resolved the earlier 10-product truncation defect, it leaves major UX and scalability limitations:

1. **No visual browsing:** Buyers cannot browse by category, filter by brand or stock status (such as *Low Stock* or *Out of Stock*), view product thumbnails, inspect warehouse-specific stock before adding, or compare `product_cost` directly on catalog cards.
2. **Full-catalog payload:** Calling `fetchAllProducts()` eagerly fetches every active SKU in the tenant (`up to 500 pages × 100 rows`) whenever a warehouse is chosen, violating bounded viewport loading and computing `preparePurchaseProductArray(products)` inside `PurchaseForm`'s `mapStateToProps` on every Redux update.
3. **Flat variation clutter & warehouse query trap:** Variable products appear as ungrouped flat rows in search results, while StockMate's existing `GET /api/products?warehouse_id=...` filter uses `whereHas('stock', ...)`, which silently **excludes** products that have never received a `manage_stocks` record in the target warehouse—precisely the items most likely to be purchased for a new or unstocked warehouse.

This audit proposes a **server-paginated, warehouse-aware Purchase Product Catalog Browser** positioned directly above the retained Purchase Order Items table (`PurchaseTable`), combining debounced server search, instant barcode/SKU fast-add, category navigation with counts, optional brand/stock filters, and an on-demand variation picker modal—without altering accounting logic, selling-price vs. purchase-cost semantics, or Edit Purchase compatibility.

---

## 1. Existing Architecture & Root UX Limitations

### 1.1 Current Frontend Execution Flow

1. **Entry (`CreatePurchase.js`, `EditPurchase.js`):**
   - Both mount actions for `fetchAllWarehouses()`, `fetchAllSuppliers()`, and `fetchPaymentMethods()`.
   - `EditPurchase.js` also invokes `fetchPurchase(id)` (`GET /api/purchases/{id}/edit`), transforms existing items via `editPrepareArray(singlePurchase.attributes.purchase_items, warehouseId)`, and passes `singlePurchase` to `PurchaseForm`.
2. **Catalog Loading (`PurchaseForm.js:105-107`, `productAction.js`, `paginatedProductLoader.js`):**
   - Selecting a warehouse triggers `fetchAllProducts()` when `purchaseValue.warehouse_id.value` is truthy.
   - `fetchAllProducts()` calls `loadPaginatedProducts({ endpoint: 'products', pageSize: 100, maxPages: 500 })` **without** `warehouse_id`, accumulating the entire active tenant catalog into `state.products`.
   - `PurchaseForm`'s `mapStateToProps` (`PurchaseForm.js:510-513`) converts the entire `state.products` array through `preparePurchaseProductArray(products)` on every connected render.
3. **Product Selection (`ProductSearch.js:1-127`):**
   - Renders `ReactSearchAutocomplete` (`react-search-autocomplete`) configured with `resultStringKeyName="code"` and local Fuse search keys `['name', 'variation_name', 'code', 'product_code']`.
   - Requires `values.warehouse_id` before allowing selection; otherwise triggers `PurchaseForm`'s `handleValidation()`.
   - Displays only two fields per dropdown suggestion: formatted name (`formatProductVariationLabel(name, item)`) and `SKU: {code}`.
   - On selection, filters `products` by exact `item.attributes.code === code || item.attributes.code === code.code`, dispatches `searchPurchaseProduct(newId[0])` (`GET /api/products/{id}`), finds the pre-transformed item in `customProducts`, enforces duplicate prevention by `product_id`/`id`/`code`, and appends it to `updateProducts`.
4. **Order Items & Costing (`PurchaseTable.js`, `ProductModal.js`, `calculation.js`):**
   - `PurchaseTable` renders selected items in `<Table responsive>` with inline quantity `+/-` and numeric input, warehouse stock badge (`in_warehouse_stock` matched by `warehouseName`, or `stocks` on edit), discount/tax/subtotal display, per-item edit modal (`ProductModal`), and row removal.
   - Once `updateProducts.length >= 1`, `PurchaseForm` dispatches `DISABLE_OPTION` (`true`), locking the Warehouse selector (`isWarehouseDisable={true}`) so warehouse-scoped item stock and order integrity stay consistent.

### 1.2 Root UX & Architectural Limitations

| Area | Current Behavior | Impact / Root Limitation |
|---|---|---|
| **Discovery & Browsing** | Text-only `ReactSearchAutocomplete` dropdown (`ProductSearch.js`) | No product grid/list, no images, no category tabs, no brand filter, and no low/out-of-stock reorder view. Buyers must know names/SKUs ahead of time. |
| **Pre-Add Visibility** | Suggestion shows only `name` and `SKU` (`ProductSearch.js:115-119`) | Buyers cannot see current **target warehouse stock** or **`product_cost`** before clicking an item. |
| **Catalog Memory & Payload** | `fetchAllProducts()` pulls every active product (`100`/page × up to `500` pages) into `state.products` | Violates server-side viewport pagination; slow on large catalogs; recomputes `preparePurchaseProductArray(products)` inside `mapStateToProps` on every state change. |
| **Redux State Coupling** | Reads from shared `state.products` | Coupled to the same Redux slice used by Products listing/warehouse pickers; no independent filter, page, or total-count tracking for Purchase. |
| **Variable Products** | Every child variation is indexed as a flat autocomplete item | Searching a parent product dumps all size/pack variants with duplicated names/thumbnails; risk of picking the wrong variant when `code` collides or wraps. |
| **Selection Lookup Fragility** | `onProductSearch` resolves items exclusively via `item.attributes.code === code` (`ProductSearch.js:51`) | Selecting by `product_code` (barcode) when it differs from `code`, or duplicate codes, fails or hits the wrong product unless matched by `product.id`. |
| **Validation Ergonomics** | Selecting a product without a warehouse invokes form-wide `handleValidation()` | Immediately raises unrelated errors (e.g., missing Supplier) while simply trying to check warehouse availability, instead of guiding warehouse selection at the catalog level. |
| **Unit / Brand Fetches** | Related action `fetchAllBrands()` (`brandsAction.js:154`) still calls `brands?page[size]=0` | Hits `getPageSize()` safety fallback (`10` rows), silently truncating brand filters beyond 10 brands if reused in Purchase filters. |

---

## 2. API & Database Findings

### 2.1 Core Tables & Model Relationships

- **`main_products`** (`app/Models/MainProduct.php`): Root product group (`id`, `tenant_id`, `name`, `code`, `product_unit`, `product_type`: `1 = Single`, `2 = Variable`, `is_active`, media collection `main_product`). Does **not** store `product_category_id`, `brand_id`, or `product_cost`; those reside on child `products`. Does **not** define a `stock()` relationship directly.
- **`products`** (`app/Models/Product.php`): Purchasable and sellable SKU records (`id`, `main_product_id`, `product_category_id`, `brand_id`, `product_cost`, `product_price`, `showroom_price`, `wholesale_price`, `product_unit`, `purchase_unit`, `sale_unit`, `pack_size`, `pack_size_unit`, `code`, `product_code`, `stock_alert`, `order_tax`, `tax_type`, `is_active`).
- **`variation_products` / `variations` / `variation_types`**: Maps each child `Product` (`product_id`) to option group (`variation_name`) and option value (`variation_type_name`), linked to `main_product_id`.
- **`manage_stocks`** (`warehouse_id`, `product_id`, `quantity`): Holds per-warehouse stock balances. Verified via repository search (`ProductRepository.php`, `app/Services/Product/`): creating a product without opening stock does **not** pre-create `manage_stocks` rows for every warehouse. Missing rows are created lazily on first `StockMovementService::increase()` (e.g., when a `RECEIVED` Purchase is saved).
- **`purchases` & `purchase_items`** (`app/Models/Purchase.php`, `app/Repositories/PurchaseRepository.php`):
  - `Purchase::$rules` requires `date`, `supplier_id`, `warehouse_id`, `status` (`1=Received, 2=Pending, 3=Ordered`), and `purchase_items` with unique (`distinct`) `purchase_items.*.product_id` (`CreatePurchaseRequest.php`, `UpdatePurchaseRequest.php`).
  - `PurchaseAPIController::edit()` loads `purchaseItems.product.stocks` and `warehouse`, compatible with `editPrepareArray`.

### 2.2 `GET /api/products` (`ProductAPIController::index`) Capabilities & Gaps

Inspected in `app/Http/Controllers/API/ProductAPIController.php:55-153`:

- **Pagination:** Uses `getPageSize($request)` (default `10`, max `100` enforced in `app/helpers.php`).
- **Supported Filters:**
  - `filter[product_category_id]` and `filter[brand_id]` via `JSONApiFilterCriteria` (`Product::getIdFilterFields()`).
  - `filter[search]` via `CustomSearchFilter` (`name`, `code`, `product_code`, `variationProduct.variationType.name`, etc.).
  - Direct `search` parameter (`ProductAPIController.php:87-101`): searches `products.name`, `products.code`, `products.product_code`, `mainProduct.name`, and `variationProduct.variationType.name`.
  - `pos_sort=1`: uses `PosDisplayOrderService::applyProductPosOrdering()` (note: POS ordering relies on `getActiveStore()`).
  - Lifecycle filter: `applyMasterLifecycleFilter($products, $request, 'products', 'is_active')` defaults to active products only.
- **CRITICAL TRAP — `warehouse_id` Filter (`ProductAPIController.php:66-78`):**
  ```php
  if ($hasWarehouseFilter) {
      $warehouseId = $request->get('warehouse_id');
      $products->whereHas('stock', function ($q) use ($warehouseId, $inStockOnly) {
          $q->where('manage_stocks.warehouse_id', $warehouseId);
          if ($inStockOnly) {
              $q->where('manage_stocks.quantity', '>', 0);
          }
      })->with([
          'stock' => function (HasOne $query) use ($warehouseId) {
              $query->where('manage_stocks.warehouse_id', $warehouseId);
          },
      ]);
  }
  ```
  Even when `in_stock_only` is `false`, passing `warehouse_id` adds `whereHas('stock', ...)`—which acts as an **INNER JOIN existence check on `manage_stocks`**. Any product without a `manage_stocks` row in the selected warehouse (newly created items, newly opened branches, or never-stocked SKUs) is **silently hidden**. Conversely, omitting `warehouse_id` forces `Product::warehouse($this->id)` to load stock across all warehouses via `stocks.warehouse`, and `in_stock` returns global multi-warehouse stock instead of target-warehouse stock.
- **Purchase Cost Visibility (`Product::canViewProductCost`, `Product.php:196-215`):**
  - `product_cost` is omitted from serialized attributes unless the user has `superadmin`/`admin` role or one of `['manage_products', 'manage_purchase', 'manage_reports', 'view_cost_margin_reports']`.
  - Notably, `create_purchase` / `edit_purchase` / `view_purchase` granular permissions exist in `routes/api.php` (`line 407`, `596`, `625`), meaning a user with `create_purchase` but without `manage_purchase` receives `undefined` `product_cost` (`NaN` risk if not guarded in UI formatting!). Frontend cards and cart mapping must guard `product_cost ?? 0` safely (and display a hidden/restricted indicator such as `—` when `product_cost === undefined`).

### 2.3 `GET /api/main-products` (`MainProductAPIController::index` & `show`)

Inspected in `app/Http/Controllers/API/MainProductAPIController.php:35-107`:

- `show($id)` eager-loads `products.media`, `products.stocks.warehouse`, `products.variationProduct.variation`, `products.variationProduct.variationType` — already an ideal on-demand endpoint to populate a Variation Picker modal for a single variable product!
- `index()` currently lacks `search` / `filter[search]` support, lacks `pos_sort`, and its `warehouse_id` branch references `whereHas('stock', ...)` on `MainProduct` (which has no `stock()` relationship defined on `MainProduct.php`), making it unsuitable as-is without backend extension.

### 2.4 Category & Brand Endpoints

- **Categories (`GET /api/product-categories`, `ProductCategoryAPIController::index`):**
  - Supports `pos_sort=1`, raising page size defaults to `100` (max `500`), matching `fetchAllProductCategories(true)` in POS (`Category.js`, `productCategoryAction.js:170`).
  - Uses `withCount('products')`, **but** `ProductCategory::prepareAttributes()` (`ProductCategory.php:104`) calls `$this->products()->count()` directly instead of `$this->products_count ?? $this->products()->count()`, causing an extra `COUNT(*)` query per category and counting all child rows rather than scoping to active rows or filtered queries.
- **Brands (`GET /api/brands`, `BrandAPIController::index`):**
  - Calls `getPageSize($request)` (max `100`) and `withCount('products')`.
  - Frontend `fetchAllBrands()` (`brandsAction.js:154`) still requests `brands?page[size]=0`, which is truncated to `10` records by `getPageSize()`. Purchase must either use bounded paginated loading (`loadPaginatedBrands` / `page[size]=100`) or enhance `BrandAPIController::index` (`all_brands` / `pos_sort` or paginated fetch loop).

### 2.5 Supplier–Product Relationship Finding

- Verified across `app/Models/` and `database/migrations/`: **There is no `supplier_id` column on `products` or `main_products`, and no `product_supplier` pivot table.**
- Supplier-to-product association exists solely in historical `purchases` + `purchase_items` transactions (`Purchase::supplier_id`).

---

## 3. Category Browsing Feasibility

Adding an **"All Products" + Category navigation** bar/rail to Purchase is **immediately feasible** using StockMate's existing backend and Redux patterns:

1. **Data Source:** Reuse `fetchAllProductCategories(true)` (`GET /api/product-categories?page[size]=100&pos_sort=1`) on Purchase mount (or via `loadPaginatedProducts` style loop if >100 categories exist, avoiding `page[size]=0`). This honors active lifecycle filtering and per-store POS category ordering (`PosDisplayOrderService`).
2. **All Products Default:** Default `selectedCategoryId = 0` (renders `"All Products"` active state first, querying `products` without `filter[product_category_id]`).
3. **Category Counts:**
   - `ProductCategoryResource` already emits `attributes.products_count` for each category and can provide the "All Products" total from the unfiltered catalog `meta.total` (or sum).
   - **Important Nuance & Fix:** Because `ProductCategory::prepareAttributes()` currently executes `$this->products()->count()`, it can include archived child products unless scoped, and it counts child SKU variations rather than distinct parent items if Purchase adopts parent-grouped cards. Updating `ProductCategory` to reuse eager-loaded `products_count` filtered to active products (`is_active = true OR NULL`) guarantees accurate counts without N+1 queries.
   - Counts remain **tenant-category totals** (not recalculated dynamically on every keystroke/brand change unless a lightweight aggregate query is added later), avoiding expensive `GROUP BY` scans on every search event.

---

## 4. Variation-Selection Strategy

To preserve child `products.id` values, SKU/barcode mapping (`code` / `product_code`), and avoid duplicate parent/variation clutter, two strategies were evaluated:

### Option A: Flat Child Grid on `GET /api/products` (with Optional Same-Page Grouping)
- Queries `GET /api/products` (`page[size]=24`) and renders every child SKU as a card (like POS `Product.js`), optionally collapsing cards sharing `main_product_id` within the client page.
- **Drawback:** If a product has 4 variations and sits near a 24-item page boundary, 2 variations land on Page 1 and 2 on Page 2, creating **split / duplicate parent groups across pages** and cluttering the grid with near-identical cards.

### Option B (Recommended): Hybrid Parent-Card Browsing + On-Demand Variation Picker + Direct SKU/Barcode Fast-Add

1. **Grid Level (Browse Mode):**
   - Each card in the catalog grid represents one **Parent (`MainProduct`)** when browsing/searching:
     - **Single Product (`product_type = 1`):** Card shows image, product name, SKU, **target warehouse stock**, and **`product_cost`**. Clicking **+ Add** (or the card) immediately adds its sole child `Product.id` to `updateProducts`.
     - **Variable Product (`product_type = 2`):** Card shows parent image, product name, `"4 Variations"` badge, cost range (e.g., `৳120 – ৳450`), combined warehouse stock summary across variants, and a **"Select Variation"** button. No fake parent `main_products.id` is ever added to `purchase_items`.
2. **Variation Picker Modal / Drawer (On-Demand):**
   - Clicking **"Select Variation"** calls `GET /api/main-products/{mainProductId}` (scoped with selected `warehouse_id` stock) — fetching only that parent's variations on demand.
   - Displays all active child variations cleanly: `variation_type_name` (e.g., `100g`, `250g`), child `code` (SKU), `product_code`, **selected warehouse stock**, `product_cost`, default `quantity` input, and an **"Add"** / **"Added ✓"** toggle (or **"Add Selected"** bulk add!).
   - Selecting a variation inserts the **exact child `products.id`**, child `code`, `product_cost`, `purchase_unit`, `order_tax`, `tax_type`, and `formatProductVariationLabel()` name into `updateProducts`.
3. **Search Bar Level (Exact SKU / Barcode Fast-Add):**
   - When the user types or scans a barcode/exact SKU in the top search bar, search hits `GET /api/products?search=...` (child SKU level) alongside exact barcode check (`GET /api/products/by-barcode`).
   - An exact child SKU/barcode match (e.g., `HAF-0080`) either highlights that exact variation in a quick-pick result row or adds that specific child `products.id` directly on `Enter`, bypassing the modal!

**Why Option B Wins:** Zero duplicate parent/variation cards, zero cross-page variation splitting, small initial page payloads, 1-click speed for single products and barcode scans, and clear multi-variant selection for variable products.

---

## 5. Supplier & Warehouse Filtering Rules

### 5.1 Supplier Compatibility Rules (Non-Exclusive)
- **Hard Rule — Never Hide Catalog Products by Supplier:** Because `products` and `main_products` have no `supplier_id` ownership, filtering the catalog strictly by selected supplier would hide valid new items whenever a store sources an existing product from a different/new supplier.
- **Validation Preserved:** `PurchaseForm` keeps `supplier_id` required for form submission (`CreatePurchaseRequest` / `PurchaseRepository`). Users can freely browse the catalog regardless of whether `supplier_id` is selected yet.
- **Additive Option (Phase 3):** An optional `"Previously supplied by [Supplier]"` quick filter chip or subtle `"Bought before"` badge derived from past `purchase_items` for the active `supplier_id` can accelerate repeat reorders without hiding any product by default.

### 5.2 Warehouse-Specific Stock & Filtering Rules
- **Warehouse Selection Before Adding:**
  - Users can view the Purchase Catalog even before choosing a Warehouse (showing an informational prompt: *"Select a warehouse above to view branch stock and add items"*), rather than popping unrelated Supplier validation errors when clicking the catalog.
  - Once `warehouse_id` is selected, cards display **that warehouse's exact stock** (`0` if never stocked there) plus a muted tooltip/secondary note if stocked in other warehouses.
  - Preserve `DISABLE_OPTION` in `PurchaseForm` (`PurchaseForm.js:102-104`): once at least 1 item is added to `updateProducts`, Warehouse remains locked unless items are cleared, preventing mismatched warehouse stock/cost calculations.
- **Mandatory Backend Query Adjustment (No Unstocked Product Exclusion):**
  - Do **not** pass the current `warehouse_id` query param unchanged when browsing all products, because `ProductAPIController::index()` applies `whereHas('stock', ...)` and drops uninitialized items.
  - Instead, introduce a non-filtering stock-hydration mode on `GET /api/products` and `GET /api/main-products` (e.g., `stock_warehouse_id={id}` or `include_unstocked=1` when `warehouse_id` is sent without `in_stock_only=1`) that eager-loads `manage_stocks` scoped to that `warehouse_id` **via `with(...)` only**, returning `0` when no `manage_stocks` row exists.
- **Stock Status Filter Options (Purchase-Oriented):**
  - `All Products` (default — includes 0-stock & uninitialized items)
  - `Low / Out of Stock` (`stock <= stock_alert` or `quantity = 0` or no stock row in selected warehouse — primary purchasing workflow)
  - `In Stock Only` (`quantity > 0` in selected warehouse)
- **Strict Accounting & Cost Separation:**
  - Cards and Variation Picker must render **`product_cost`** (Purchase Cost), never `product_price`, `showroom_price`, or `wholesale_price`.
  - If `Product::canViewProductCost()` returns `false` for a user's permission set, show `"Cost Restricted"` / `"—"` cleanly in the card without crashing (`NaN`) or exposing `product_price` by mistake, and check whether `create_purchase`/`edit_purchase` roles need inclusion in `canViewProductCost()` as an explicit backend product/RBAC decision.

---

## 6. Pagination & Performance Strategy

1. **Eliminate Eager Full-Catalog Download in `PurchaseForm`:**
   - Remove `fetchAllProducts()` from `PurchaseForm.js` (keeping `paginatedProductLoader.js` intact for the other 7 modules until they are upgraded separately).
   - Never pull up to `50,000` rows on warehouse selection.
2. **Server-Side Paginated Catalog Slice (`24` items/page):**
   - Introduce a dedicated Redux namespace (e.g., `purchaseCatalog` with `{ items, meta, loading, loadingMore, error }`) completely isolated from `state.products` (preventing collisions with Products index or other open views).
   - Request `page[size]=24&page[number]=N` with active filters (`filter[product_category_id]`, `filter[brand_id]`, `search`, `stock_warehouse_id`, `stock_status`).
   - Support **Load More** button (`Showing 24 of 412 products — Load More`) with duplicate-ID guard (appending pages cleanly) and clean page-`1` reset whenever Search, Category, Brand, Stock Filter, or Warehouse changes.
3. **Debounced Search + Instant Barcode Scan:**
   - Debounce typing search at **300ms** (`search.trim()`), canceling/ignoring stale out-of-order responses using a monotonic `requestId` guard (matching `latestFetchBrandRequestId` in `posAllProductAction.js`) plus `AbortController`.
   - Pressing `Enter` (e.g., hardware barcode scanner input) bypasses the 300ms debounce and triggers immediate lookup (`by-barcode` / `search`), adding an exact single/child SKU match immediately if warehouse is selected and item isn't already in the order.
4. **Remove Unmemoized Render-Cycle Array Transformation:**
   - Remove `customProducts: preparePurchaseProductArray(products)` from `PurchaseForm`'s `mapStateToProps`. Instead, convert a product via a lightweight helper `mapCatalogProductToPurchaseItem(product)` **only at the moment the user clicks Add**.
5. **Media & Dropdown Optimization:**
   - Use `loading="lazy"` thumbnails (`thumbUrl` / `imageUrls[0]` / fallback asset) on catalog cards, just like `Product.js`.
   - Fix `fetchAllBrands()` pagination (`brands?page[size]=100` or paginated loader) alongside `fetchAllProductCategories(true)` so category & brand filters show complete lists without truncating at 10 items.

---

## 7. Proposed Desktop / Tablet / Mobile Wireframes

Designed within StockMate's existing Bootstrap card system, `.form-control` / `ReactSelect` inputs, and deep-orange theme tokens (`stockmate-orange-ui.css` / `stockmate-theme.css`).

### 7.1 Desktop (`>= 1200px`)

```text
+---------------------------------------------------------------------------------------------------+
| Purchase Details (Card Header / Top Metadata Row - Existing 3-Column Row)                        |
| [ Date *               ]  [ Warehouse *            ]  [ Supplier *             ]                  |
+---------------------------------------------------------------------------------------------------+
| Product Catalog (Unified Browsing Section)                                                        |
| +---------------------------------------------------------------+ +-------------+ +-------------+ |
| | [Q] Search by product name, SKU, or scan barcode...    [Scan] | | All Brands v| | All Stock v | |
| +---------------------------------------------------------------+ +-------------+ +-------------+ |
|                                                                                                   |
| Categories: [ * All Products (412) ] [ Grains (58) ] [ Oils (34) ] [ Spices (76) ] [ More... > ]  |
|                                                                                                   |
| +----------------------+ +----------------------+ +----------------------+ +--------------------+ |
| | [Img]  14 in stock   | | [Img]   0 in stock   | | [Img]  4 variants    | | [Img]  6 in stock  | |
| | Basmati Rice 5kg     | | Olive Oil 1L         | | Chia Seed            | | Brown Sugar 1kg    | |
| | SKU: BR-005          | | SKU: OO-001          | | 4 Variations         | | SKU: BS-001        | |
| | Cost: $6.50          | | Cost: $9.20          | | Cost: $1.80 - $7.50  | | Cost: $2.10        | |
| | [    + Add     ]     | | [    + Add     ]     | | [ Select Variation ] | | [  ✓ Added (1) ]   | |
| +----------------------+ +----------------------+ +----------------------+ +--------------------+ |
|                        [ Showing 24 of 412 products  —  Load More Products ]                      |
+---------------------------------------------------------------------------------------------------+
| Order Items * (Retained PurchaseTable)                                                            |
| Product               | Net Unit Cost | Warehouse Stock | Qty         | Discount | Tax | Subtotal |
| Basmati Rice 5kg      | $6.50         | 14 pc           | [-] [ 1 ] [+]| $0.00    | $0  | $6.50   |
| Chia Seed — 250g      | $3.40         | 3 pk            | [-] [ 2 ] [+]| $0.00    | $0  | $6.80   |
+---------------------------------------------------------------------------------------------------+
| Order Tax / Discount / Shipping / Status / Payment / Notes / Grand Total / [ Save ] [ Cancel ]    |
+---------------------------------------------------------------------------------------------------+

  [ Variation Selection Modal — Opens on "Select Variation" ]
  +-------------------------------------------------------------------+
  | Chia Seed — Select Variation (Warehouse: Main Branch)         [X] |
  +-------------------------------------------------------------------+
  | Variant          | SKU       | Branch Stock | Unit Cost | Qty |   |
  | 100g Pack        | HAF-0079  | 12 pk        | $1.80     | [1] | + |
  | 250g Pack        | HAF-0080  |  0 pk (Out)  | $3.40     | [5] | ✓ |
  | 500g Pack        | HAF-0081  |  4 pk        | $6.20     | [1] | + |
  +-------------------------------------------------------------------+
  |                                      [ Close ]  [ Add Selected ]  |
  +-------------------------------------------------------------------+
```

### 7.2 Tablet (`768px – 1199px`)

```text
+-----------------------------------------------------------------------+
| [ Date *               ]  [ Warehouse *            ]                  |
| [ Supplier *           ]                                              |
+-----------------------------------------------------------------------+
| [Q Search name / SKU / barcode...                             ]       |
| [ Brand: All Brands    v ]   [ Stock: All Stock          v ]          |
| Categories: [* All (412)] [Grains (58)] [Oils (34)] [Spices (76)] >   |
| +-------------------------------+  +-------------------------------+  |
| | [Img]            14 in stock  |  | [Img]             4 variants  |  |
| | Basmati Rice 5kg              |  | Chia Seed                     |  |
| | SKU: BR-005  |  Cost: $6.50   |  | 4 Variations | $1.80 - $7.50  |  |
| | [         + Add          ]    |  | [     Select Variation      ] |  |
| +-------------------------------+  +-------------------------------+  |
|                    [ Load More (24 of 412) ]                          |
+-----------------------------------------------------------------------+
| Order Items * (Horizontal .table-responsive preserved)                |
+-----------------------------------------------------------------------+
```

### 7.3 Mobile (`< 768px`)

```text
+----------------------------------------+
| Date *                                 |
| Warehouse *                            |
| Supplier *                             |
+----------------------------------------+
| Product Catalog                        |
| [Q Search name, SKU, or barcode...   ] |
| [ Brand: All v ] [ Stock: All/Low  v ] |
| (* All 412) (Grains 58) (Oils 34) ---> |
| +------------------------------------+ |
| | [48px] Basmati Rice 5kg    14 stk  | |
| |  Img   SKU: BR-005 | Cost: $6.50   | |
| |        [      + Add Item       ]   | |
| +------------------------------------+ |
| | [48px] Chia Seed          4 vars   | |
| |  Img   Cost: $1.80 - $7.50         | |
| |        [   Select Variation    ]   | |
| +------------------------------------+ |
|         [ Load More (24 / 412) ]       |
+----------------------------------------+
| Order Items *                          |
| Scrollable / compact item rows below   |
+----------------------------------------+
```

---

## 8. Files Likely to Change (When Implementation Begins)

*No files were modified during this audit.* Based on inspection, implementation will touch:

### Backend (API & Models)
- `app/Http/Controllers/API/ProductAPIController.php` — add non-excluding warehouse stock hydration option (`stock_warehouse_id` / `include_unstocked`), plus `stock_status` (`all` / `in_stock` / `low_out_of_stock`) filter support without breaking POS callers.
- `app/Http/Controllers/API/MainProductAPIController.php` — add server `search` (matching parent name/code, child name/code/product_code, and variation type), `pos_sort`, lifecycle/active child filtering, and non-excluding warehouse stock hydration for parent-card pagination; ensure `show($id)` hydrates target `warehouse_id` stock cleanly.
- `app/Models/ProductCategory.php` — use `$this->products_count` when preloaded and scope active product counts cleanly in `ProductCategoryAPIController::index`.
- `app/Models/Product.php` *(decision point)* — verify/adjust `canViewProductCost()` if `create_purchase`/`edit_purchase` roles without `manage_purchase` should view `product_cost` in Purchase Catalog.

### Frontend (State, Actions & Utilities)
- `resources/pos/src/store/action/brandsAction.js` — replace legacy `brands?page[size]=0` in `fetchAllBrands()` with bounded paginated fetch (`page[size]=100` / `loadPaginatedProducts` pattern).
- `resources/pos/src/store/action/purchaseCatalogAction.js` *(new)* — server-paginated catalog fetch (`24`/page), request-ID stale-response guard, barcode/SKU quick-lookup, and on-demand main-product variation fetch.
- `resources/pos/src/store/reducers/purchaseCatalogReducer.js` *(new)* & `resources/pos/src/store/reducers/index.js` — isolated reducer state for Purchase catalog items, pagination `meta`, loading flags, and selected category/filters.
- `resources/pos/src/constants/index.js` — action constants for isolated Purchase Catalog state.
- `resources/pos/src/shared/prepareArray/preparePurchaseArray.js` — extract single-item mapper (`prepareSinglePurchaseProduct`) for O(1) on-click insertion rather than converting whole catalogs inside `mapStateToProps`.

### Frontend (UI Components & Styling)
- `resources/pos/src/components/purchase/PurchaseForm.js` — remove `fetchAllProducts()` call and `preparePurchaseProductArray(products)` from `mapStateToProps`; mount `<PurchaseProductCatalog />` above `<Table>` (`PurchaseTable`).
- `resources/pos/src/components/purchase/PurchaseProductCatalog.js` *(new)* — search input (with debounced server search + barcode Enter fast-add), All Products + scrollable Category pills with counts, Brand & Stock Status filters, responsive Product Cards grid/list toggle, Load More control, and warehouse-required guidance.
- `resources/pos/src/components/purchase/PurchaseVariationPickerModal.js` *(new)* — on-demand child variation selector showing variation label, child SKU, warehouse stock, `product_cost`, duplicate/already-added status, and quantity input before adding to `updateProducts`.
- `resources/pos/src/assets/css/stockmate-orange-ui.css` (or scoped purchase catalog stylesheet) — responsive grid, card states (`Added ✓`, `Out of Stock` indicator, deep-orange active borders), and mobile list styling consistent with `pos-redesign.css` / StockMate theme.

### Tests
- `tests/Feature/PurchaseCatalogApiTest.php` *(new)* — backend tests verifying non-excluding warehouse stock hydration (unstocked products remain visible!), search by parent/variation/SKU/barcode, category/brand/stock filters, and tenant isolation.
- `resources/pos/src/__tests__/purchaseProductCatalog.test.js` *(new)* — Jest/RTL tests covering server pagination (`Load More`), category/brand/stock filtering, single-product Quick Add, variable-product Variation Picker adding child `products.id`, duplicate prevention, Edit Purchase compatibility, and `product_cost` visibility/guarding.

---

## 9. Regression Risks & Mitigations

1. **Unstocked / New-Warehouse Products Disappearing (High Risk):**
   - *Risk:* Reusing POS `warehouse_id` query logic triggers `ProductAPIController::index`'s `whereHas('stock', ...)` and silently hides products that do not yet have a `manage_stocks` row in the destination warehouse.
   - *Mitigation:* Add explicit non-excluding warehouse hydration (`stock_warehouse_id`) for Purchase; treat missing `manage_stocks` as `0` stock rather than excluding the row; write backend feature test specifically purchasing a brand-new product into a fresh warehouse.
2. **Duplicate `product_id` Validation & Parent vs Child ID Confusion (High Risk):**
   - *Risk:* Sending a parent `main_products.id` instead of child `products.id`, or allowing the same child variation to be added twice, breaks `CreatePurchaseRequest`'s `distinct` rule (`purchase_items.*.product_id`) and corrupts stock movements.
   - *Mitigation:* Parent cards for `product_type === 2` cannot be directly added without selecting a child variation; cart mapper assigns `product_id: childProduct.id`; both Catalog Card (`✓ Added`) and Variation Modal reflect live `updateProducts` membership.
3. **Purchase Cost Restricted / Null Cost Rendering (Medium Risk):**
   - *Risk:* `Product::canViewProductCost()` currently omits `create_purchase` / `edit_purchase` permissions. Unchecked `parseFloat(product_cost).toFixed(2)` produces `NaN` on cards or `$0.00` overrides.
   - *Mitigation:* Safely guard null/undefined cost on cards (`Cost: Restricted` / `—`), review RBAC inclusion for `create_purchase` explicitly, and verify `PurchaseTable` / `ProductModal` decimal formatting preserves `product_cost` rules.
4. **Edit Purchase & Warehouse Lock Compatibility (Medium Risk):**
   - *Risk:* `EditPurchase` populates `updateProducts` via `editPrepareArray` (where `stocks` shape differs slightly from catalog `in_warehouse_stock`), and `DISABLE_OPTION` locks `warehouse_id` whenever `updateProducts.length >= 1`.
   - *Mitigation:* Retain `editPrepareArray` and `PurchaseTable`'s stock fallback (`in_warehouse_stock` vs `stocks`) untouched; ensure catalog reads `purchaseValue.warehouse_id` seamlessly on initial Edit load.
5. **Cross-Module Impact on POS & Other Forms (Medium Risk):**
   - *Risk:* Changing `state.products`, `ProductAPIController::index` default `warehouse_id` behavior, or `paginatedProductLoader.js` could regress POS, Sales, Transfers, Adjustments, or Returns (`paginatedProductCatalogIntegration.test.js`).
   - *Mitigation:* Keep `paginatedProductLoader.js` and `fetchBrandClickable()` completely untouched; isolate Purchase catalog in `state.purchaseCatalog`; keep `in_stock_only` and default `warehouse_id` contract backwards-compatible for existing POS callers.
6. **Hardware Barcode Scanner Focus & Double-Submit Behavior (Low-Medium Risk):**
   - *Risk:* Debounced search delays rapid scanner input, or Enter inside the catalog search input accidentally submits the outer `<form>` / `onSubmit`.
   - *Mitigation:* Trap `Enter` inside the catalog search bar (`e.preventDefault()`), immediately run exact SKU/barcode resolution, and add the matched child item if unique without triggering purchase submission.

---

## 10. Recommended Implementation Phases

### Phase 1 — Backend Filter, Search & Warehouse Stock Hydration
- Extend `ProductAPIController::index()` and `MainProductAPIController::index()`/`show()` with non-excluding `stock_warehouse_id` hydration, `stock_status` filtering (`all`, `in_stock`, `low_out`), and full variable-product search parity (parent name, child SKU, barcode, variation type).
- Fix `ProductCategory` active-product count reporting (reuse eager `products_count`) and add PHPUnit feature tests covering unstocked warehouses and tenant isolation.

### Phase 2 — Isolated Purchase Catalog State & Core Browser UI
- Fix `fetchAllBrands()` pagination (`page[size]=100`), create `purchaseCatalogAction.js` & `purchaseCatalogReducer.js`, and extract O(1) `prepareSinglePurchaseProduct`.
- Build `PurchaseProductCatalog.js` (Search + Category pills with counts + Brand/Stock filters + Product Cards + Load More) and `PurchaseVariationPickerModal.js`, integrate into `PurchaseForm.js` above `PurchaseTable`, and remove `fetchAllProducts()` from `PurchaseForm`.

### Phase 3 — Fast-Add UX, Supplier Hints & Responsive Polish
- Wire Enter/barcode fast-add (`by-barcode` / exact SKU), live `"Added"` quantity state on cards & variation rows, optional `"Previously Bought from Supplier"` visual badge/chip (non-hiding), and desktop/tablet/mobile styling aligned with StockMate's deep-orange theme.

### Phase 4 — Regression Testing & Performance Verification
- Add Jest integration tests for Create & Edit Purchase catalog browsing, variation selection, pagination, warehouse switching/locking, and cost handling.
- Re-run existing `paginatedProductCatalogIntegration.test.js`, Purchase PHPUnit suites (`Phase31PurchasingRemediationTest`, `PhaseC2Batch2PurchasingIntegrityTest`), ESLint, and production Mix build to confirm zero regressions across POS, Sales, Returns, Transfers, Adjustments, and Print Barcode.
