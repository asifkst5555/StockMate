# STOCKMATE POS REDESIGN — PHASE D2.2 REGRESSION REPORT

## 1. Preserved Behavior

- **Admin Sidebar Store Switcher (`asideMenu.js`):** Unbroken; `changeStore` preserves `setSelectedStore` and `navigate('/dashboard')` when passed by existing callers.
- **POS Grid & Calculations:** `pos_grid_columns` (`2–6`), Category sidebar, Brand filter, `.product-list-block` infinite scroll, 4-price system, `CashPaymentModel`, `HoldListModal`, `RecentSaleModal`, and `PrintData` remain intact.
- **No Backend / Production Changes:** Zero PHP files modified; zero production deployments or DB edits.
- **Remaining Work:**
  - **Phase D3:** Tablet & mobile responsive drawers and mobile bottom cart bar.
  - **Phase D4:** Remaining Phase C visibility flags (`pos_show_*`) and POS-enabled warehouse dropdown filtering (`?pos_enabled=1`).
