# HISHNA AGRO FOOD — VARIATION STOCK DISPLAY FIX PLAN

**Status:** **AUDIT ONLY — AWAITING APPROVAL BEFORE IMPLEMENTATION**

---

## 1. Current Gap Identified
In `resources/pos/src/components/product/ProductDetail.js` (line `388`), the variation table renders only `{data.in_stock ? data.in_stock : 0}`, which is **Combined Stock** across all warehouses (`Home + Restaurant`). Meanwhile, `data.warehouse` (`[{ name, total_quantity }]`) is already included on each variation object from `Product::prepareAttributes()`, and `MainProductAPIController::show($id)` can eager-load `products.stocks.warehouse` to avoid N+1 queries.

## 2. Recommended Minimal UI Fix (Product Detail Variation Table)
1. **Backend (`app/Http/Controllers/API/MainProductAPIController.php` `show()`):**
   - Eager-load `products.stocks.warehouse`, `products.variationProduct.variation`, and `products.variationProduct.variationType` on `$mainProduct` so `data.warehouse` and `data.in_stock` are computed from loaded relations with zero extra queries and include `warehouse_id` + `name` + `total_quantity`.
2. **Frontend (`resources/pos/src/components/product/ProductDetail.js`):**
   - Add a **Warehouse Filter Selector** (`All Warehouses (Total)` + each active/enabled warehouse such as `Home`, `Restaurant`) above the variation table, **OR** display dedicated per-warehouse stock columns alongside `Total` (`Home`, `Restaurant`, `Total`) using `data.warehouse`.
   - Recommended: **Both** — a Warehouse selector (`All Warehouses` = Combined `Total`, or a specific warehouse like `Home` / `Restaurant`) **plus** clear per-warehouse breakdown badges/columns so `IN STOCK` is never ambiguous, while keeping `Product.js` (Admin Product List) and `PosMainPage.js` (POS) untouched.
3. **Preserve Existing Structure:**
   - Do not modify `main_products` or `products` variation relationships, SKUs, prices, or stock quantities.

## 3. POS Variation Verification Summary
- POS already displays variation-level SKUs (`80` rows), uses the selected warehouse's `manage_stocks.quantity` (fixed in `ProductAPIController::index()`), validates stock against the selected warehouse, and deducts stock strictly from the selected `warehouse_id` in `SaleRepository`.
