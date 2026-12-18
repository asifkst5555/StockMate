# STOCKMATE POS REDESIGN — PHASE D2.3 BROWSER & DOM AUDIT

**Date:** 2026-12-03  
**Target URL:** `http://localhost:8000/user/pos`

---

## 1. Chrome DevTools Connection Status

- Automated Chrome DevTools inspection via MCP was **blocked** by macOS file access permissions:
  - `EPERM: operation not permitted, open '/Users/macminim4/Library/Application Support/Google/Chrome/DevToolsActivePort'`
- Live browser screenshots and runtime computed bounding boxes could not be captured by the agent.

---

## 2. Source & CSS Root Cause Audit (Verified in Codebase)

1. **Cart Remove Button Clipping & Horizontal Table Overflow (Highest Priority):**
   - **Root Cause:** `ProductCartList.js` rendered a 5-column HTML `<tr>` (`Product` with `minWidth: 155px` price `<select>` + `Qty` counter + `Price` + `Subtotal` + `td.remove-button` in Column 5) inside a `390px` `.pos-cart-panel` with `.main-table { overflow-x: hidden !important; }`. The 5-column row exceeded `390px`, pushing Column 5 (`td.remove-button`) past the right edge where it was clipped.
   - **Accessibility Gap:** The remove `<Button>` had no `aria-label`, `title`, or hover/focus styling.
2. **Product Card Image Oversizing & Cropping:**
   - **Root Cause:** `.fm-pos-img-stage` used `aspect-ratio: 4 / 3` + `object-fit: cover`, which grew past `220px` height in 3-column mode and cropped product packaging.
