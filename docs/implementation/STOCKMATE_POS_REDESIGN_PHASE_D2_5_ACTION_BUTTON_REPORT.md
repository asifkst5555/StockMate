# STOCKMATE POS REDESIGN — PHASE D2.5 ACTION BUTTON REPORT

## 1. Register Details ("Lock" / Bag Icon) Clarification
- Inspected `HeaderAllButton.js` (lines 141–173): the icon (`faBagShopping`) opens the **Register Details** dropdown (`Register Details` and `Close Register`) and was styled with `.nav-green` (bright green `#0AC074` from `frontend.css`), appearing visually inconsistent.
- **Fix:** Updated `.pos-screen.pos-redesigned .pos-topbar__actions .header-btn-grp .nav-item.nav-green` to use the cohesive neutral StockMate secondary button surface (`#f8f9fa`, `#e4e6ef` border, `#3f4254` icon) while preserving `title="Register Details"` and `aria-label="Register Details"`.

## 2. Far-Right Action → Prominent Red Close POS Button
- Inspected `PosRegisterOpenAlertModel.jsx` (lines 1–44): clicking the far-right action (`setShowROAlertModel(true)`) opens the confirmation modal (`"Register is still open. Are you sure you want to go to dashboard?"`) and navigates safely to `redirectTo` (`/user/dashboard` or first permitted route) only after explicit Yes confirmation.
- **Fix:** Replaced the `bi-speedometer2` gauge icon in `HeaderAllButton.js` with `bi-x-lg` inside `.pos-exit-btn` (`46px × 42px`, `#dc2626` StockMate red background, `#b91c1c` hover, `title="Close POS"`, `aria-label="Close POS"`), preserving the exact safe confirmation modal flow (`PosRegisterOpenAlertModel`).
