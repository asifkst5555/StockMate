# StockMate — Production Authenticated Browser QA Report

- **Test Date & Time:** `2026-12-24` (`14:15+06:00` / `08:15 UTC`)
- **Production URL:** `https://pos.ddgbd.com`
- **GitHub `main` Baseline Verified:** `16505475a60202daa068015a80494db966676dde` (Production runtime parity `530731dececf6a99deecf6ca3518498ff0617597`)
- **Browser Engine:** Google Chrome `headless=new` via Chrome DevTools Protocol
- **Viewports Tested:** Desktop `1440×900` (`dpr=1`), Tablet `768×1024` (`dpr=2`), Mobile `390×844` (`dpr=2`)
- **Account / Role Tested:** **None — BLOCKED before sign-in** (no existing, explicitly authorized production QA credentials or authenticated browser session were provided; demo quick-login is disabled on production (`hasDemoQuickLoginText: false`), and per safety policy no passwords were reset, no users/roles/permissions were created or modified, and no local demo credentials or customer accounts were used).

---

## Executive Readiness Summary

| Section | Status | Summary |
|---|---|---|
| 1. Safety, Reachability & Access Gate | **BLOCKED (Auth)** | `https://pos.ddgbd.com/login` reachable and renders cleanly; authenticated browser walkthrough stopped per rule because no authorized production QA account was supplied |
| 2. Browser Baseline (`1440×900`, `768×1024`, `390×844`) — Public / Login & Auth Guards | **PASS** (Unauthenticated) | Zero JS `console.error`, zero uncaught exceptions, zero horizontal overflow, zero broken images across all 3 viewports; protected routes (`#/app/dashboard`, `#/app/lifecycle-audit`) redirect cleanly to `/login` |
| 3. Dashboard (Authenticated UI) | **BLOCKED** | Requires authorized production QA session |
| 4. Product Management (Authenticated UI) | **BLOCKED** | Requires authorized production QA session & non-production/authorized QA record rule |
| 5. Lifecycle Management UI (Modals, Inspector, Approvals, Audit Viewer) | **BLOCKED** | Requires authorized production QA session |
| 6. POS Screen & Receipt Preview (Authenticated UI) | **BLOCKED** | Requires authorized production QA session |
| 7. Reports & Exports (Authenticated UI) | **BLOCKED** | Requires authorized production QA session |
| 8. Mobile Responsive QA (`390×844` Post-Login Screens) | **BLOCKED** | Login verified **PASS** at `390×844`; post-login screens require authorized QA session |

---

## 1. Access & Pre-Login Browser Baseline (`1440×900`, `768×1024`, `390×844`)

| Viewport / Check | Status | URL / Redirect | Viewport Fit (`scrollWidth <= innerWidth`) | Console Errors / Exceptions | Images & Bundle Evidence |
|---|---|---|---|---|---|
| Desktop (`1440×900`) — `/login` | **PASS** | `https://pos.ddgbd.com/login` (`Login \| StockMate`) | `1440 <= 1440` (`horizontalOverflow: false`) | `0` console errors, `0` uncaught exceptions | `2/2` images loaded (`brokenImages: []`), `/js/app.js?id=78d8fdb401b880da08ca0d34dd57f837`, `/api/front-cms` (`200`), `/api/languages` (`200`), `/uploads/app_logo/200/StockMatePOS_300px.png` (`200`) |
| Tablet (`768×1024`) — `/login` | **PASS** | `https://pos.ddgbd.com/login` (`Login \| StockMate`) | `768 <= 768` (`horizontalOverflow: false`) | `0` console errors, `0` uncaught exceptions | `2/2` images loaded (`brokenImages: []`), `English` selector + email/password inputs + orange `Sign In` button unclipped |
| Mobile (`390×844`) — `/login` | **PASS** | `https://pos.ddgbd.com/login` (`Login \| StockMate`) | `390 <= 390` (`horizontalOverflow: false`) | `0` console errors, `0` uncaught exceptions | `2/2` images loaded (`brokenImages: []`), stacked layout cleanly framed with zero overflow |
| Auth Route Guard — `#/app/dashboard` (`1440×900`) | **PASS** | Redirected to `https://pos.ddgbd.com/login` | `1440 <= 1440` (`horizontalOverflow: false`) | `0` console errors, `0` exceptions, `0` HTTP errors | No dashboard metrics or private data exposed unauthenticated |
| Auth Route Guard — `#/app/lifecycle-audit` (`1440×900`) | **PASS** | Redirected to `https://pos.ddgbd.com/login` | `1440 <= 1440` (`horizontalOverflow: false`) | `0` console errors, `0` exceptions, `0` HTTP errors | No lifecycle audit logs exposed unauthenticated |

### Unauthenticated Screenshots Captured (No Private Data / PII)

- Desktop `1440×900`: `/Users/macminim4/.gemini/antigravity-cli/brain/382749df-570f-45f8-845e-c06d60f0725c/scratch/qa_desktop_1440x900.png`
- Tablet `768×1024`: `/Users/macminim4/.gemini/antigravity-cli/brain/382749df-570f-45f8-845e-c06d60f0725c/scratch/qa_tablet_768x1024.png`
- Mobile `390×844`: `/Users/macminim4/.gemini/antigravity-cli/brain/382749df-570f-45f8-845e-c06d60f0725c/scratch/qa_mobile_390x844.png`

---

## 2. Authenticated Feature QA Matrix (Sections 3–8)

| Section | Check Item | Status | Blocking Reason & Prior Evidence Note |
|---|---|---|---|
| **3. Dashboard** | Login flow, KPI cards, charts, date filters, dashboard preferences, console errors | **BLOCKED** | No authorized production QA credentials available; cannot establish authenticated session without violating production account safety rules |
| **4. Product Management** | Product list, search/filters, detail/edit screens, image gallery & crop UI, warehouse stock, delete/archive button permissions | **BLOCKED** | Requires authenticated browser session (plus even with a session, saving edits / uploading images to real products would remain **BLOCKED** without a dedicated QA product/store approval) |
| **5. Lifecycle Management** | Dependency Inspector, Archive/Restore, Void/Reversal, Approval requests, Maker-Checker self-approval restriction, `LifecycleAuditViewer`, status badges & dialogs | **BLOCKED** | Requires authenticated browser session (note: submitting live lifecycle mutations against real business records is also restricted) |
| **6. POS** | POS screen load, product search, barcode lookup, store-wise sorting, cart UI, payment methods, receipt preview | **BLOCKED** | Requires authenticated browser session |
| **7. Reports & Exports** | Sales, purchase, inventory, and financial reports, date filters, export buttons, status exclusion accuracy | **BLOCKED** | Requires authenticated browser session |
| **8. Mobile QA (`390×844`)** | Post-login sidebar drawer, tables, modals, forms, buttons, horizontal overflow check | **BLOCKED** | Pre-login mobile (`390×844`) **PASS**; authenticated mobile screens require authorized QA session |

---

## 3. Console / Network / RBAC Observations & Bug Classification

- **External CDN Note (`P3` / Infrastructure Observation, Not App Bug):** On the first cold uncached browser hit to `https://pos.ddgbd.com/login`, Hostinger's edge CDN (`server: hcdn`) initially returned `HTTP 403` to serve `/hcdn-cgi/jschallenge` before automatically issuing the `200 OK` document response on `/login`. During that initial ~2s challenge handshake, a transient `<button>` top-right language label rendered only the `[A][Z]` icon until `/api/languages` (`200 OK`) completed hydration showing `"English "`.
- **Console / Runtime Errors:** `0` JavaScript `console.error` messages and `0` uncaught runtime exceptions across all 5 page loads (`1440×900`, `768×1024`, `390×844`, `#/app/dashboard`, `#/app/lifecycle-audit`).
- **RBAC / Auth Observations (Unauthenticated Scope):**
  - Demo quick-login buttons/credentials are disabled (`hasDemoQuickLoginText: false`).
  - Navigating directly to `#/app/dashboard` and `#/app/lifecycle-audit` while unauthenticated cleanly redirects to `/login` with zero sensitive API payload leakage.
  - Role-matrix browser verification across the 5 predefined roles (`Admin`, `Manager`, `POS Operator`, `Inventory Staff`, `Accountant`) remains **NOT VERIFIED / BLOCKED** in the browser due to lack of authorized QA accounts.
- **P0 / P1 / P2 / P3 Defects Observed During This Run:**
  - **P0:** None observed (authenticated post-login flows **BLOCKED** / unverified in browser).
  - **P1:** None observed.
  - **P2:** None observed.
  - **P3 / Informational:** Cold headless load encounters Hostinger CDN `hcdn-cgi/jschallenge` (`403` -> `200`); language pill text stays blank briefly until `/api/languages` resolves (clearly visible in `qa_desktop_1440x900.png` captured at `4.5s`, populated `"English "` at `6.0s`).

---

## 4. Production Readiness Assessment

- **Overall Automated Infrastructure & Code Parity (`main` `1650547` / Deployed `530731d`):** Deployed production assets, migrations (`2026_12_24_000001`–`000005`), public `/login` SPA boot across Desktop (`1440×900`), Tablet (`768×1024`), and Mobile (`390×844`), unauthenticated route protection, and zero-console-error execution are **PASS**.
- **Interactive Authenticated Browser Sign-Off:** **BLOCKED** — Cannot be marked verified until an explicitly authorized non-customer QA credential (or multi-role QA test accounts in a dedicated QA store) is supplied for read-only authenticated walkthroughs of Dashboard, Products, Lifecycle UI, POS, Reports, and Mobile `390×844`.
- **Production Safety Confirmed:** No commits, pushes, deployments, migrations, database changes, password resets, or mutations of any live business records occurred.
