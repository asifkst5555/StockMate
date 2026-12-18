# STOCKMATE POS REDESIGN — PHASE D IMPLEMENTATION PLAN

## Sub-Phase Execution Roadmap

### Phase D1 — Audit and Plan (Current — Complete)
- Inspected `PosMainPage.js`, `PosHeader.js`, `HeaderAllButton.js`, `CustomerDropdown.js`, `WarehouseDropDown.js`, `ProductSearchbar.js`, `Category.js`, `Brand.js`, `Product.js`, `ProductCartList.js`, `CartItemMainCalculation.js`, `PaymentButton.js`, `CashPaymentModel.js`, `warehouseAction.js`, and existing POS CSS.
- Documented architecture audit, component plan, and phased roadmap.
- **Gate:** Stop and await user approval before Phase D2.

### Phase D2 — Core Desktop POS Layout
1. Create `posSettingsHelpers.js` for normalized Phase C defaults (`2–6` columns + 8 visibility flags).
2. Update `PosMainPage.js` & `PosHeader.js` to render the desktop top bar (Store name, Customer, Warehouse, Search/Barcode, Actions) and three-column layout:
   - Left: Vertical Category Sidebar (`Category.js` sidebar mode).
   - Center: Brand Filter (`Brand.js`) + Product Grid (`Product.js` inside `.product-list-block`).
   - Right: Fixed-height scrollable Cart & Checkout (`ProductCartList`, `CartItemMainCalculation`, `PaymentButton`).
3. Create `pos-redesign.css` scoped under `.pos-screen.pos-redesigned` so no unrelated admin pages are affected.
4. **Gate:** Verify desktop layout & interactions, then stop for approval.

### Phase D3 — Responsive Layout (Tablet & Mobile)
1. Add responsive breakpoints (`1440px+`, `1024px–1439px`, `768px–1023px`, `< 768px`).
2. Tablet (`768px–1023px`): Category drawer toggle + full-width catalog + collapsible/drawer Cart.
3. Mobile (`< 768px`): Compact top bar, category drawer trigger, primary product grid, and sticky bottom Cart summary bar opening a dedicated Cart & Checkout drawer/panel with all payment/hold/reset actions intact.
4. **Gate:** Verify responsive drawers & zero horizontal overflow, then stop for approval.

### Phase D4 — Settings Integration, Warehouse Filtering & Polish
1. Update `warehouseAction.js` (`fetchAllWarehouses({ pos_enabled: 1 })`) and `WarehouseDropDown.js` so only POS-enabled & user-authorized warehouses appear.
2. Add disabled-warehouse guard in `PosMainPage.js` (clear invalid/disabled selection, show clear prompt, never fall back to unauthorized warehouse).
3. Wire all 9 Phase C settings (`pos_grid_columns`, `pos_show_product_image`, `pos_show_product_name`, `pos_show_product_price`, `pos_show_stock_badge`, `pos_show_sku`, `pos_show_brand`, `pos_show_category_filter`, `pos_show_brand_filter`) cleanly with zero empty gaps when fields are hidden.
4. Polish card height consistency, image `object-fit: cover` / aspect ratio, focus states, and skeleton/empty states.
5. **Gate:** Run Jest regression tests, then stop for approval.

### Phase D5 — Final QA
1. Add/extend Jest tests for Product visibility & grid columns, Warehouse POS-enabled filtering, Cart, Checkout regression, and Responsive drawers.
2. Run Jest suites & `npm run production` (`mix --production`).
3. Perform browser visual QA at `1440px`, `1280px`, `900px`, and `390px` on local server.
4. Review complete Git diff and deliver final Phase D reports (`RESPONSIVE_REPORT`, `TEST_REPORT`, `REGRESSION_REPORT`, `VISUAL_QA_REPORT`, `IMPLEMENTATION_REPORT`).
