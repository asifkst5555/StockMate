# STOCKMATE POS REDESIGN — PHASE D2.6 BROWSER AUDIT

**Date:** 2026-12-03  
**Target Local URL:** `http://localhost:8000/user/pos`

---

## 1. Chrome DevTools Connection Status

- Live Chrome DevTools inspection via MCP was **blocked** by macOS permissions:
  - `EPERM: operation not permitted, open '/Users/macminim4/Library/Application Support/Google/Chrome/DevToolsActivePort'`
- Live runtime bounding boxes and before/after browser screenshots could not be captured by the agent.

---

## 2. Exact Source & CSS Root Causes Identified

1. **Issue A (Search Too Far Left + Empty Space on Right):**
   - `.pos-topbar__selectors` was constrained by `.pos-store-switcher` (`168px`) and `.select-box` (`0 1 190px`), totaling ~`560px`, while `.pos-topbar__search` was artificially capped at `max-width: 520px` with `.pos-topbar__actions { margin-left: auto; }` — creating ~`400px` of empty gap to the right of Search on 1920px viewports.
2. **Issue B (White/Invisible "Lock" / Bag Icon Immediately Left of Fullscreen):**
   - Inspected `HeaderAllButton.js` (lines 141–151): the button immediately left of Fullscreen is the **Register Details** dropdown (`#dropdown-basic`, `faBagShopping` icon), wrapped in `<div className="pe-0 text-white">`.
   - Bootstrap's `text-white` (`color: #fff !important`) caused `.dropdown-toggle { color: inherit !important; }` to render a `#ffffff` icon on a `#f8f9fa` light neutral background.
