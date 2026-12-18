# STOCKMATE POS — PHASE D2.10 CART UX REPORT

## Cart Item Card (`ProductCartList.js` & `pos-redesign.css`)
- **Card Container:** White card surface with `11px` border radius (`.pos-cart-item`).
- **Header & Badges:** Bold dark product name paired with `.pos-cart-badge-sku` (soft blue) and `.pos-cart-badge-price` (soft orange) for immediate visual separation of SKU and price tier.
- **Remove Action:** Replaced the previous trash icon with a bold red X (`faXmark` via `.pos-cart-item__remove-icon`) inside a `36px × 36px` (`9px` radius) `.pos-cart-item__remove-btn` with `title="Remove product"` and `aria-label="Remove <ProductName>"`. Hover transitions to solid `#dc2626` with a white X icon.
- **Controls & Pricing:** Orange-outlined `-` / `+` quantity stepper buttons (`.counter__down` / `.counter__up`), flexible orange-focus price selector, unit price, and item subtotal.

## Summary & Action Hierarchy (`CartItemMainCalculation.js` & `PaymentButton.js`)
- **Inputs Preserved:** Tax, Fixed/Percentage Discount radio buttons and value input, and Shipping input retain their exact bindings and calculation formulas.
- **Summary Hierarchy:**
  - `.pos-cart-summary__qty` (Total Qty): neutral gray emphasis.
  - `.pos-cart-summary__subtotal` (Subtotal): StockMate orange (`#ff6b00`).
  - `.pos-cart-summary__total` (Final Total): bold green (`#16a34a`).
- **Action Buttons:** `.pos-payment-actions` aligns Hold (`.pos-btn-hold`, pink), Reset (`.pos-btn-reset`, red), and Pay Now (`.pos-btn-pay`, StockMate orange) at equal `46px` height and `10px` border radius.

## Top-Right Close POS Icon (`HeaderAllButton.js`)
- `.pos-exit-btn` renders a centered `22px` white `faXmark` icon (`.pos-exit-btn__icon`) while preserving `PosRegisterOpenAlertModel` confirmation (`setShowROAlertModel(true)`).
