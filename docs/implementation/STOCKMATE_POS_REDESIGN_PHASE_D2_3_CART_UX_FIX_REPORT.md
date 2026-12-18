# STOCKMATE POS REDESIGN — PHASE D2.3 CART UX FIX REPORT

## 1. Two-Row Responsive Cart Item Redesign

Updated `resources/pos/src/frontend/components/cart-product/ProductCartList.js` and `resources/pos/src/frontend/components/pos-redesign.css`:

- Kept `<tr className="pos-cart-row"><td colSpan={4} className="pos-cart-row__cell">` so existing `<table><tbody>` test harnesses (`multiPricePhase3PosCart.test.js`) remain 100% compatible, while rendering a zero-overflow **two-row `.pos-cart-item` card** inside `.pos-cart-panel`:
  - **Row 1 (`.pos-cart-item__top`):**
    - Left: Product name (wrapped cleanly, full `title`), SKU badge, active Price-Type badge (`MRP` / `Showroom` / `Wholesale`), and Edit button (`onClickUpdateItemInCart`).
    - Right: Dedicated, always-visible **Remove button** (`.pos-cart-item__remove-btn`, `30px × 30px`, red neutral surface `#fff5f5` with `#fecaca` border, `aria-label="Remove <Product>"`, `title="Remove <Product>"`, `data-testid="cart-remove-btn-<id>"`), wired directly to `onDeleteCartItem(singleProduct.id)`.
  - **Row 2 (`.pos-cart-item__bottom`):**
    - Left: Flexible Price-Type `<select>` (`flex: 1 1 110px; min-width: 0;`)
    - Center: Quantity `-` / `input` / `+` counter with accessible `aria-label`s
    - Right: Unit price + bold Item Subtotal
- Hidden redundant `<thead>` inside `.pos-screen.pos-redesigned .pos-cart-panel .main-table` and applied `table-layout: fixed; width: 100%;` so zero horizontal overflow occurs.
