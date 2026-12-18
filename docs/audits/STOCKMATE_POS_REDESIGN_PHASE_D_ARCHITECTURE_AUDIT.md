# STOCKMATE POS REDESIGN — PHASE D ARCHITECTURE AUDIT

**Phase:** Phase D1 — Audit and Plan (Strict Read-Only)  
**Date:** 2026-12-03  
**Scope:** Full dependency & workflow audit of the existing StockMate POS frontend before implementing Phase D2–D5.

---

## 1. Current POS Architecture Overview

- **Entry Component:** `resources/pos/src/frontend/components/PosMainPage.js` (1,131 lines)
- **Current Layout:** Two-column Bootstrap grid inside `<Container className="pos-screen px-3" fluid>`:
  - **Left Column (`Col lg={5} xxl={4} xs={6} className="pos-left-scs"`):** `<PosHeader>` (Customer + Warehouse dropdowns) + Cart table (`ProductCartList`), `CartItemMainCalculation`, `PaymentButton`.
  - **Right Column (`Col lg={7} xxl={8} xs={6} className="pos-right-scs"`):** `ProductSearchbar` + `HeaderAllButton` + `<Category>` (horizontal Swiper strip) + `<Brands>` (horizontal Swiper strip) + `<Product>` (`.product-list-block` flex-wrap product cards).
- **Modals & Print Blocks (mounted inside `PosMainPage.js`):**
  - `ProductDetailsModel`, `CashPaymentModel`, `RegisterDetailsModel`, `HoldListModal`, `RecentSaleModal`, `CustomerForm`, `PosCloseRegisterDetailsModel`, `PosRegisterModel`, `PrintData`, `PaymentSlipModal`, `PrintRegisterDetailsData`.

---

## 2. Critical Architecture Findings & Dependencies

### Finding 1 — Current Column Order vs. Required Three-Column Layout
- Currently, Cart is on the **LEFT** (`pos-left-scs`) and Categories + Brands + Products are stacked on the **RIGHT** (`pos-right-scs`).
- **Required Phase D Desktop Layout:**
  - **Top Bar:** Store context, Warehouse selector, Customer selector, Product/Barcode search (`ProductSearchbar`), and POS action buttons (`HeaderAllButton`).
  - **Left Column:** Category Sidebar (`Category.js` refactored for vertical sidebar on desktop, horizontal/drawer on tablet & mobile).
  - **Center Column:** Product Catalog (`Brands.js` filter bar + `Product.js` configurable 2–6 column CSS grid inside `.product-list-block`).
  - **Right Column:** Cart & Checkout (`ProductCartList`, `CartItemMainCalculation`, `PaymentButton`).

### Finding 2 — Warehouse Availability & Default Warehouse Gap (Important)
- `WarehouseDropDown.js` calls `fetchAllWarehouses()` which currently requests `GET /api/warehouses?page[size]=0` **without** `?pos_enabled=1`.
- `PosMainPage.js` (lines 181–186) blindly sets `selectedOption` to `settings.attributes.default_warehouse` from `GET /api/settings`.
- **Risk:** If the store's `default_warehouse` has `pos_enabled = false`, `PosMainPage` would pre-select a disabled warehouse, causing POS sales/holds to fail with HTTP 422 on submit, or showing disabled warehouses in the dropdown.
- **Phase D Fix:**
  - Extend `fetchAllWarehouses(params = {})` in `warehouseAction.js` so POS passes `{ pos_enabled: 1 }` (`GET /api/warehouses?page[size]=0&pos_enabled=1`), while keeping non-POS callers unchanged.
  - Validate `selectedOption` against the returned POS-enabled, user-authorized `warehouses` list in `PosMainPage.js` / `WarehouseDropDown.js`. If the default or current warehouse is disabled, clear `selectedOption` and prompt the user to select an enabled authorized warehouse (never silently falling back to an unauthorized warehouse).

### Finding 3 — Phase C Settings Not Yet Consumed by POS Screen
- `settings.attributes` (loaded via `fetchSetting()` in `PosMainPage.js` line 190 and verified in Phase B `SettingAPIController::index()`) already includes:
  - `pos_grid_columns` (`'2'`–`'6'`, default `'6'`)
  - `pos_show_product_image`, `pos_show_product_name`, `pos_show_product_price`, `pos_show_stock_badge`, `pos_show_sku`, `pos_show_brand`, `pos_show_category_filter`, `pos_show_brand_filter`
- Currently, `Product.js` ignores all 9 keys and uses hardcoded `.product-custom-card` / `.fm-pos-card` widths in `frontend.css` / `freshmart-premium.css`.
- `Category.js` and `Brands.js` ignore `pos_show_category_filter` and `pos_show_brand_filter`.

### Finding 4 — Barcode Scanner & Infinite Scroll Coupling
- `ProductSearchbar.js` uses `ReactSearchAutocomplete` and DOM class `.search-bar` for hiding suggestions and handling barcode Enter scans (`scanRequestIdRef`, `inFlightBarcodeRef`).
- `Product.js` attaches a scroll listener directly to `document.querySelector(".product-list-block")` (`handleScroll` at line 73).
- **Constraint:** `.product-list-block` MUST remain the scrollable product grid container so existing infinite-scroll pagination (`posAllProducts.length < totalProductRecord`) continues working without regression.

### Finding 5 — Cart, Multi-Price, & Payment Coupling
- `PosMainPage.js` owns `updateProducts`, `cartItemValue`, `cashPaymentValue`, `totalQty`, `subTotal`, `discountTotal`, `taxTotal`, `grandTotal`, `addToCarts`, `onCashPayment`, and `checkoutIdempotencyKeyRef`.
- `ProductCartList.js` handles the 4-price system (`PosMultiPriceHelpers.js`: `MRP`, `Showroom`, `Wholesale`, `Custom`) and `canViewProductCost`.
- **Constraint:** All calculation logic, `CashPaymentModel`, `PaymentButton`, `HoldListModal`, `RecentSaleModal`, and `PrintData` must be reused in-place with zero calculation duplication.

### Finding 6 — Mobile & Tablet Responsiveness Gap
- Current `PosMainPage.js` uses `xs={6}` on both columns (`pos-left-scs` and `pos-right-scs`), which squeezes Cart and Products side-by-side on 390px mobile screens!
- **Phase D Fix:** Full responsive layout:
  - Desktop (`>= 1024px`): 3-column layout (Category Left + Product Grid Center + Cart Right).
  - Tablet (`768px–1023px`): Category drawer + Product Grid + collapsible/drawer Cart.
  - Mobile (`< 768px`): Top bar + category drawer/pills + primary Product Grid + sticky bottom Cart bar opening a full-screen/drawer Cart & Checkout panel.
