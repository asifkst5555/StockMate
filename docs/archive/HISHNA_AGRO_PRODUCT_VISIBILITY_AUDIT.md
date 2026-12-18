# HISHNA AGRO FOOD — PRODUCT VISIBILITY AUDIT

**Date:** 2026-12-03  
**Production URL:** `https://pos.ddgbd.com`  
**User:** `admin@hishna.com` (User ID `1159`, role `admin`, `status=1`)  
**Active Tenant:** `05322b3a-3170-45e2-9ac7-c56ca23ab23f` (Store `1063`: **Hishna Agro Food**)  
**Secondary Store Owned by User:** Store `1062` (**Lounge By Hishna**, tenant `7b5237f6-b0b5-4f2b-a554-59a772aeefca`)  
**Audit Mode:** Read-only (no production code or data modified)

---

## 1. Warehouses & POS Settings State

| Warehouse ID | Name | `is_default` | `pos_enabled` | DB Stock Total | Role |
| :---: | :--- | :---: | :---: | :---: | :--- |
| `730` | `warehouse` | `0` | `0` (disabled) | `0` | Legacy/disabled warehouse |
| `731` | `Home` | `0` | `1` (enabled) | `1,328` | Home Warehouse |
| `732` | `Restaurant` | `0` | `1` (enabled) | `240` | Restaurant Warehouse (`settings.default_warehouse = "732"`) |

**POS Settings (`settings` table for tenant `05322b3a-3170-45e2-9ac7-c56ca23ab23f`):**
- `default_warehouse`: `"732"` (Restaurant)
- `default_customer`: `"584"`
- `pos_grid_columns`: `"4"`
- `show_pos_stock_product`: **`"false"`**

---

## 2. Exact Root Causes of Missing POS Products & Mixed Warehouse Stock

### Root Cause 1 (CRITICAL): `ProductAPIController::index()` Overwrites the Warehouse-Scoped `stock` Eager Load
In `app/Http/Controllers/API/ProductAPIController.php`:
- Lines `57–66` filter and eager-load `stock` for `$warehouseId`:
  ```php
  ->with([
      'stock' => function (HasOne $query) use ($warehouseId) {
          $query->where('manage_stocks.warehouse_id', $warehouseId);
      },
  ])
  ```
- **Line `80` overwrites it with an unconstrained `'stock'` eager-load:**
  ```php
  $products->with([
      'media',
      'mainProduct.media',
      'productCategory',
      'brand',
      'stock', // <-- OVERWRITES LINE 62's warehouse_id constraint!
      'stocks.warehouse',
      ...
  ]);
  ```
- **Live Production Verification (`ProductAPIController::index()`):**
  - Requesting `warehouse_id=732` (**Restaurant**) returned `stock_wh=731` (**Home**) for tested products:
    - Product `2117` (`মরিচের গুঁড়া (কৌটা) ১০০ গ্রাম`, Home=`23`, Restaurant=`0`): returned `stock_wh=731, stock_qty=23` under `warehouse_id=732`!
    - Product `2118` (`মরিচের গুঁড়া (কৌটা) ২০০ গ্রাম`, Home=`0`, Restaurant=`2`): returned `stock_wh=731, stock_qty=0` under `warehouse_id=732`!

### Root Cause 2: `show_pos_stock_product = "false"` + `Product.js:185-190` Client-Side Zero-Stock Filter
- `resources/pos/src/frontend/components/product/Product.js:185-190` filters out every product where `product.attributes.stock.quantity <= 0` when `show_pos_stock_product !== 'true'`.
- Combined with Root Cause 1:
  - Under **Restaurant (`732`)**, POS evaluates **Home (`731`)** stock! All `51` products with `Home=0` (including **18 products that actually have positive stock in Restaurant**) are hidden, while `29` Home-stocked products appear even if Restaurant has `0`!
  - Under **Home (`731`)**, `51` products with `Home=0` are hidden (`29` shown).
  - `33` products have `0` stock in both warehouses.

### Root Cause 3: Hardcoded `posAllProduct(1)` After Store Switch (`PosMainPage.js:868`)
- `PosMainPage.js:868` calls `dispatch(posAllProduct(1))` with hardcoded warehouse ID `1` after store switching instead of the switched store's active/default warehouse.

### Root Cause 4: Pagination (`posAllProductAction.js:62-66`)
- Default initial POS fetch (`!isProductSearch && !brandId && !categoryId`) uses `page[size]=30`, loading `30` products first and requiring scroll/Load More for the remaining `50` of `80` products (while `show_pos_stock_product === 'false'` filters each fetched page).

---

## 3. Multi-Warehouse & Tenant Isolation Findings
- `manage_stocks` has `160` rows (`80` products × `2` warehouses `731` & `732`), `0` missing rows, `0` cross-tenant rows, `0` negative quantities, and `0` duplicate `(warehouse_id, product_id)` pairs.
- `SaleRepository`, `PurchaseRepository`, `TransferRepository`, and `AdjustmentRepository` all isolate stock updates by `warehouse_id` inside `DB::beginTransaction()`.
- `Product::inStock($id)` returns combined stock across all warehouses as `attributes.in_stock`; POS must rely on `attributes.stock.quantity` (once Root Cause 1 is fixed) for per-warehouse stock display and validation.
