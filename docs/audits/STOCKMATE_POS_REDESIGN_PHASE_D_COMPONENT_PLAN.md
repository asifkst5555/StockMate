# STOCKMATE POS REDESIGN — PHASE D COMPONENT PLAN

## 1. Component Reuse vs. Refactor Matrix

| Component | Path | Action | Responsibility in Phase D |
|---|---|---|---|
| `PosMainPage.js` | `frontend/components/PosMainPage.js` | **Refactor Layout** | Top bar + 3-column shell (`Category` left, `Catalog` center, `Cart` right), responsive drawer state, Phase C settings parsing, disabled warehouse guard. Preserves all state, calculations, modals, and print flows. |
| `PosHeader.js` | `frontend/components/header/PosHeader.js` | **Refactor / Top Bar** | Compact top bar housing Store badge/name, `CustomerDropdown`, `WarehouseDropDown` (filtered to POS-enabled), `ProductSearchbar`, and `HeaderAllButton`. |
| `HeaderAllButton.js` | `frontend/components/header/HeaderAllButton.js` | **Reuse (Minor style)** | Preserves Dual Screen, Hold List badge, Register Details, Calculator, Recent Sales, Fullscreen, Back to Dashboard, and Logout controls. |
| `CustomerDropdown.js` | `frontend/components/pos-dropdown/CustomerDropdown.js` | **Reuse** | Customer select + quick add customer button. |
| `WarehouseDropDown.js` | `frontend/components/pos-dropdown/WarehouseDropDown.js` | **Minor Update** | Calls `fetchAllWarehouses({ pos_enabled: 1 })`, filters client-side `pos_enabled !== false`, displays clear warning/placeholder if no enabled warehouse is selected. |
| `ProductSearchbar.js` | `frontend/components/product/ProductSearchbar.js` | **Reuse** | Preserves barcode scan, name search, click audio, and `.search-bar` focus behavior inside the compact top bar. |
| `Category.js` | `frontend/components/Category.js` | **Refactor Presentation** | Supports `variant="sidebar"` (vertical list on desktop with independent scroll) and `variant="drawer"` / pills (on tablet/mobile). Respects `pos_show_category_filter`. Preserves `All Categories` and `setCategory`. |
| `Brand.js` | `frontend/components/Brand.js` | **Reuse + Setting Guard** | Horizontal brand pill bar in center catalog header; hidden cleanly when `pos_show_brand_filter` is `false`. |
| `Product.js` | `frontend/components/product/Product.js` | **Refactor Grid & Card** | Uses CSS Grid driven by `pos_grid_columns` (`2–6` columns on desktop, responsive breakpoints on tablet/mobile). Conditionally renders Image, Name, Price, Stock Badge, SKU, and Brand per Phase C settings without empty gaps. Preserves `.product-list-block` infinite scroll, 4-price badges, variations, and click audio. |
| `ProductCartList.js` | `frontend/components/cart-product/ProductCartList.js` | **Reuse** | Cart line items, quantity +/-, variation/price-type selector, item discount, delete. |
| `CartItemMainCalculation.js` | `frontend/components/cart-product/CartItemMainCalculation.js` | **Reuse** | Tax, Discount, Shipping, Total Qty, Subtotal, Grand Total. |
| `PaymentButton.js` | `frontend/components/cart-product/PaymentButton.js` | **Reuse** | Hold, Reset, Pay Now actions (also guards against missing/disabled warehouse). |
| `CashPaymentModel.js` | `frontend/components/cart-product/paymentModel/CashPaymentModel.js` | **Reuse** | Split payments, Cash, Card, Bank, COD, and checkout submission. |
| `warehouseAction.js` | `store/action/warehouseAction.js` | **Minor Update** | `fetchAllWarehouses(params = {})` optionally appends `?pos_enabled=1` for POS without affecting non-POS callers. |
| `pos-redesign.css` | `frontend/components/pos-redesign.css` (new) | **Create** | Scoped CSS for 3-column desktop grid, fixed/sticky panels, 2–6 column product grid (`--pos-grid-cols`), compact cards, tablet/mobile drawers, and zero horizontal overflow. |

---

## 2. Phase C Settings Helper

Create a lightweight pure helper `resources/pos/src/frontend/shared/posSettingsHelpers.js`:
- `resolvePosDisplaySettings(settings)`: reads `settings?.attributes` with Phase B defaults (`pos_grid_columns: 6`, `pos_show_sku: false`, all other `pos_show_*`: `true`).
- Ensures missing keys always fall back safely to Phase B defaults and clamps `pos_grid_columns` to `[2, 3, 4, 5, 6]`.
