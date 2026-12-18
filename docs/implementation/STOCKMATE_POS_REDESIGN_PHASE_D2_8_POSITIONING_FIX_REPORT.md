# STOCKMATE POS REDESIGN — PHASE D2.8 POSITIONING FIX REPORT

## Files Modified

1. **`resources/pos/src/frontend/components/pos-dropdown/StoreSwitcher.js`**
   - Removed conflicting global `.dropdown-menu`, `.show`, and `.dropdown-item` classes from the portal menu (`className="pos-store-switcher__menu"` and `className="pos-store-switcher__item"`).
   - Updated `updateMenuPosition()` to measure `triggerRef.current.getBoundingClientRect()` and `menuRef.current?.offsetWidth || 240`, computing:
     - `top = Math.round(rect.bottom + 6)px`
     - `left = Math.round(Math.max(12, Math.min(rect.left, viewportWidth - effectiveWidth - 12)))px`
     - `position: "fixed"`, `zIndex: 1070`
   - Preserved `resize`, `scroll`, outside-click, and `Escape` listeners with full cleanup on unmount/close.
2. **`resources/pos/src/frontend/components/pos-redesign.css`**
   - Made `.pos-store-switcher__menu` and `.pos-store-switcher__item` completely self-contained (`display: block; position: fixed;`, StockMate orange active/hover styling) with zero dependency on global `.dropdown-menu` rules and zero changes to `custom.css`.
3. **`resources/pos/src/__tests__/posRedesignPhaseD2_2.test.js`**
   - Added unit tests verifying `!menu.classList.contains('dropdown-menu')`, exact trigger-anchored `left` (`24px`) & `top` (`64px`), and right-edge viewport clamping on `resize` (`1440px`).
