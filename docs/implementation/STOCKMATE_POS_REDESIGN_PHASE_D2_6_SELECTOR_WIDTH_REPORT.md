# STOCKMATE POS REDESIGN — PHASE D2.6 SELECTOR WIDTH REPORT

Updated `resources/pos/src/frontend/components/pos-redesign.css`:

- **Left Selector Container (`.pos-topbar__selectors`):** `flex: 0 1 680px; min-width: 520px;`
- **Store Switcher (`.pos-store-switcher`):** `flex: 0 0 210px; min-width: 175px;` (expanded from `168px` so store names are clearly readable).
- **Customer & Warehouse Selectors (`.pos-topbar__left-group .select-box`):** `flex: 1 1 215px; min-width: 185px; max-width: 260px;` (expanded from `190px` max so customer and warehouse names remain readable with Add Customer `+` button and dropdown arrows clearly visible).
- All controls preserve uniform `42px` height, `0.55rem` border-radius, and full-name tooltips.
