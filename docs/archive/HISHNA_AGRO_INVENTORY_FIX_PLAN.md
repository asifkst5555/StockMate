# HISHNA AGRO FOOD — INVENTORY & POS VISIBILITY FIX PLAN

**Status:** **AUDIT COMPLETE — AWAITING EXPLICIT APPROVAL BEFORE ANY CODE OR SETTING CHANGE**

---

## 1. Recommended Minimal Code Fixes

1. **`app/Http/Controllers/API/ProductAPIController.php` (Lines 75–84):**
   - Remove the unconstrained `'stock'` from the second `$products->with([...])` array (or only include `'stock'` when `warehouse_id` is NOT provided), so the `warehouse_id`-constrained `'stock'` closure (`lines 61–65`) is **never overwritten**.
   - **Result:** `GET /api/products?warehouse_id=731` returns only Home (`731`) stock in `attributes.stock`; `GET /api/products?warehouse_id=732` returns only Restaurant (`732`) stock in `attributes.stock`.
2. **`resources/pos/src/frontend/components/PosMainPage.js` (Line 868):**
   - Replace hardcoded `dispatch(posAllProduct(1))` after store switch with the switched store's `default_warehouse` / selected warehouse (or let the `selectedOption` `useEffect` fetch products for the resolved warehouse).
3. **`resources/pos/src/store/action/pos/posAllProductAction.js` (Optional UX improvement):**
   - Consider increasing POS initial `page[size]` (or using `page[size]=0` for catalogs under ~200 items) so all warehouse products render immediately without requiring scroll/Load More when `show_pos_stock_product` is toggled.

---

## 2. Configuration Recommendation (No Code Change Needed)
- **Zero-Stock Product Visibility (`show_pos_stock_product`):**
  - Currently `"false"` in Hishna Agro Food's POS Settings, which hides out-of-stock items (`51` in Home, `53` in Restaurant).
  - If Hishna Agro Food wants all `80` products visible in POS (showing an `Out of Stock` badge for `0`-stock items), enable **"Show out of stock product in POS"** in Admin → Settings → POS Settings (`show_pos_stock_product = true`).
  - If they only want in-stock items for the selected warehouse, keep `show_pos_stock_product = false` — once Fix #1 is deployed, Home (`731`) will accurately show its `29` in-stock items and Restaurant (`732`) will accurately show its `27` in-stock items.

---

## 3. Risk Assessment & Regression Test Plan
- **Risk:** Low. Fixing `ProductAPIController::index()` only restores the intended `warehouse_id` eager-load constraint on `stock` without altering database schemas or stock calculations.
- **Regression Tests to Add & Run:**
  1. PHPUnit test: two warehouses (`Home`, `Restaurant`) with asymmetric stock (`2117` in Home only, `2118` in Restaurant only) — verify `GET /api/products?warehouse_id=<Restaurant>` returns `stock.warehouse_id === Restaurant` and `stock.quantity === 2` for `2118` and `0` for `2117`.
  2. Sale stock deduction test: POS sale on Restaurant reduces only Restaurant stock; Home remains unchanged.
  3. Transfer test: Home → Restaurant atomically decreases Home and increases Restaurant.
