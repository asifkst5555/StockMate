# STOCKMATE POS REDESIGN — PHASE D2.7 DROPDOWN ROOT CAUSE

## Root Cause of Left-Edge Store Dropdown Clipping

1. `StoreSwitcher.js` previously relied on `react-bootstrap` v2.1.2 `<Dropdown>` + Popper.js inline positioning inside `.pos-topbar` / `.pos-store-switcher` alongside Bootstrap `.dropdown-menu[data-bs-popper]` rules (`resources/pos/src/assets/css/style.css` lines 4045–4055).
2. When Popper's initial measurement or CSS `transform` ran against the narrow trigger near the left edge of the screen, the `230px` menu could extend past `x = 0` (`dropdownRect.left < 0`), clipping the leading characters of store names.

## Solution Implemented

- Replaced `react-bootstrap` `<Dropdown>` in `StoreSwitcher.js` with a self-contained **React Portal (`ReactDOM.createPortal(..., document.body)`)** anchored to `triggerRef.current.getBoundingClientRect()`.
- Positioned with `position: fixed; z-index: 1070;` and mathematically clamped horizontal coordinate:
  ```js
  const effectiveWidth = Math.min(240, viewportWidth - 24);
  const clampedLeft = Math.max(12, Math.min(rect.left, viewportWidth - effectiveWidth - 12));
  ```
- Added `window.resize`, `window.scroll`, `document.mousedown` (outside click), and `Escape` key listeners.
- Updated `.pos-store-switcher__item-name` in `pos-redesign.css` to wrap cleanly (`white-space: normal; word-break: break-word;`) without clipping characters.
