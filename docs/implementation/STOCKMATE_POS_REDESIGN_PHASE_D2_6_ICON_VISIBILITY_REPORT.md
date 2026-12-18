# STOCKMATE POS REDESIGN — PHASE D2.6 ICON VISIBILITY REPORT

## Exact Element Identified
- **Component:** `resources/pos/src/frontend/components/header/HeaderAllButton.js`
- **Element:** Register Details dropdown immediately left of Fullscreen (`.nav-item.register_dropdown`, `#dropdown-basic`, `faBagShopping` icon, `title="Register Details"`, `aria-label="Register Details"`).

## Fix Applied
1. Removed `text-white` from `<div className="pe-0">` wrapping `<Dropdown.Toggle variant="light" id="dropdown-basic">` in `HeaderAllButton.js`.
2. Explicitly styled `.pos-topbar__actions .header-btn-grp .nav-item.register_dropdown` in `pos-redesign.css`:
   - Background: `#f8f9fa` (`1px solid #e4e6ef` border)
   - Icon color: `#3f4254 !important` on `.dropdown-toggle` and `.pos-icon`
3. Preserved Fullscreen (`faMaximize`/`faMinimize`) and all Register Details dropdown items (`Register Details`, `Close Register`) unchanged.
