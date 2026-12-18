# StockMate POS — Phase A: 3-Column Responsive Layout Plan

---

## 1. Confirmed Target Desktop Layout (`>= 1200px` / `xl`)
```text
+-----------------------------------------------------------------------------------+
| TOP BAR: [Warehouse Dropdown] [Customer + Quick Add] [Search / Barcode] [Actions] |
+-----------------+----------------------------------------+------------------------+
| LEFT SIDEBAR    | CENTER WORKSPACE                       | RIGHT CHECKOUT PANEL   |
| (~180-220px)    | (flex: 1, min-width: 0)                | (~360-420px)           |
|                 |                                        |                        |
| Categories      | [Brand Filter Strip (if enabled)]      | Cart Items Table       |
| - All           |                                        | (Qty, Price, Subtotal) |
| - Spices        | +------------------------------------+ |                        |
| - Oils & Ghee   | | CSS Grid: repeat(N, minmax(0, 1fr))| | Discount / Tax / Ship  |
| - Grains        | | N = pos_grid_columns (2..6)        | | SubTotal & GrandTotal  |
| - Herbs         | | (Product Cards w/ Show/Hide flags) | |                        |
| (vertical       | +------------------------------------+ | [Hold] [Reset] [Pay]   |
|  scroll)        |                                        |                        |
+-----------------+----------------------------------------+------------------------+
```

---

## 2. Responsive Breakpoints (Zero Horizontal Overflow)
- **Desktop (`>= 1200px`):** 3-column layout (`LEFT` Category sidebar `200px` + `CENTER` Product grid `1fr` using configured `2–6` columns + `RIGHT` Cart panel `380–420px`).
- **Tablet (`768px – 1199px`):**
  - Top bar wraps cleanly into 2 compact rows.
  - Category sidebar collapses into a compact horizontal chip bar or toggleable left drawer (`Categories` button), leaving `CENTER` (Product grid capped at `min(configuredCols, 3)`) + `RIGHT` (Cart panel `340px`) side-by-side without overlapping!
- **Mobile (`< 768px`):**
  - Replaces the current squeezed `xs={6}` 50%/50% split with a **single-column product view + sticky bottom Cart bar / slide-up Cart Drawer** (or segmented `Products` / `Cart (N)` tab switcher) + horizontal scrollable category pills, capping grid columns at `min(configuredCols, 2)` (`1` col on `< 380px`).
  - Cart badge count and Grand Total remain visible at all times so cashiers can switch to Checkout with 1 tap.
