# STOCKMATE POS REDESIGN — PHASE D2.5 STORE DROPDOWN FIX REPORT

## Root Cause & Fix

- **Root Cause:** `StoreSwitcher.js` rendered `<Dropdown>` without explicit `align="start"` or viewport-bounded Popper configuration (`strategy: 'fixed'`, `preventOverflow` with `boundary: 'viewport'`), allowing the `230px` menu to shift outside the left viewport edge when anchored near the left edge of the POS topbar.
- **Fix Applied (`resources/pos/src/frontend/components/pos-dropdown/StoreSwitcher.js`):**
  - Added `<Dropdown align="start">`.
  - Configured `<Dropdown.Menu>` with:
    ```js
    popperConfig={{
        strategy: "fixed",
        modifiers: [
            { name: "preventOverflow", options: { boundary: "viewport", padding: 12 } },
            { name: "offset", options: { offset: [0, 6] } },
        ],
    }}
    ```
  - Preserved authorized store filtering (`status !== 0 && status !== false`), active store indicator, search filter (`> 5` stores), and cart-safety confirmation modal.
