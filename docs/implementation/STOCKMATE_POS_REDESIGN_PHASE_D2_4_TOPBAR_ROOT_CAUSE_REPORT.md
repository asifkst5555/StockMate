# STOCKMATE POS REDESIGN — PHASE D2.4 TOPBAR ROOT CAUSE REPORT

## Root Causes Identified & Resolved

1. **Missing `.grp-select` Scope Class in `PosHeader.js`:**
   - `frontend.css` (lines 54–143) scopes React-Select `ValueContainer` left padding (`padding-left: 35px`), Add Customer button positioning (`right: 0`, `height: 45px`, border-radius), and menu shadows under `.top-nav .grp-select .select-box`.
   - When `PosHeader.js` replaced `<Row className="grp-select">` with `<div className="pos-topbar__left-group">`, those `.grp-select` rules stopped matching, causing leading icons (`bi-person`, `bi-house`) to crowd React-Select text and the Add Customer button to lose its button styling.
2. **Inconsistent Control Heights (`40px` vs `45px`):**
   - `frontend.css` enforced `height: 45px !important` on React-Select controls and `.search-bar:nth-child(1)`, while `pos-redesign.css` used `40px` on `StoreSwitcher` and `.pos-action-btn`.
   - Unified all topbar controls (`StoreSwitcher`, `CustomerDropDown`, `WarehouseDropDown`, `Add Customer`, `ProductSearchbar`, `Cart Indicator`, and `HeaderAllButton` buttons) to **`42px`** height with matching `#d9dce6` borders and `0.55rem` border-radius.
3. **Selector Width & Tooltip Gaps:**
   - Expanded `.pos-topbar__selectors` to `flex: 1 1 500px; max-width: 640px; min-width: 440px;` and `.select-box` to `flex: 1 1 155px; min-width: 135px;`.
   - Added `title` tooltips on `CustomerDropdown.js` and `WarehouseDropDown.js` containers plus `aria-label="Add Customer"` / `title="Add Customer"` on the Add Customer button.
4. **Dropdown Layering (`z-index`):**
   - Added `z-index: 1060 !important` on `.select-box [class$="-menu"]` and `1055` on `.pos-store-switcher__menu` so open menus render cleanly above `.pos-workspace`.
