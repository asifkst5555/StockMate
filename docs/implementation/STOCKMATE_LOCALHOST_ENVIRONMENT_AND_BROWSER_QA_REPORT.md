# StockMate — Localhost Environment & Browser QA Report

**Date:** 2026-11-30  
**Project:** `/Users/macminim4/Projects/Stock_Mate` (mounted via symlink `/Users/macminim4/Projects/digital-inventory-with-pos`)  
**Status:** **LOCALHOST ENVIRONMENT RESTORED & VERIFIED**

---

## 1. Running Containers

Started the existing main development containers (`docker-compose.local.yml`) without modifying, deleting, or recreating any container or persistent volume:

| Container Name | Image | Status | Host Port Mapping | Role |
| --- | --- | --- | --- | --- |
| `digital_inventory_pos_app` | `digital-inventory-with-pos-app` | **Up** | `127.0.0.1:8000->8000/tcp` | Laravel backend + React/Mix frontend |
| `digital_inventory_pos_mysql` | `mysql:8.0` | **Up** | `127.0.0.1:3306->3306/tcp` | Main dev MySQL (`digital-inventory-with-pos_digital_inventory_pos_mysql_data`) |
| `digital_inventory_pos_shadow_mysql` | `mysql:8.0` | **Up** (isolated) | None (`internal: true`) | Shadow test MySQL (`stockmate_shadow_net`) |
| `digital_inventory_pos_shadow_runner` | `docker-shadow_runner` | **Up** (isolated) | None (`internal: true`) | Shadow PHPUnit runner (`stockmate_shadow_net`) |

---

## 2. Backend & Frontend URLs and Status

- **Application / Frontend URL:** `http://127.0.0.1:8000` (and `http://127.0.0.1:8000/app/login`) — **HTTP 200 OK**
- **Frontend Asset Bundle:** Laravel Mix production bundle already built (`public/mix-manifest.json`, `public/js/app.js` `8,130,550` bytes), served directly by Laravel on port `8000`.
- **Backend API Health:**
  - `GET /` -> `200`
  - `GET /api/languages` -> `200`
  - `GET /api/front-setting` -> `401` (unauthenticated check confirmed)
- **Feature Flags (`config/subscription.php`):**
  - `enforce_lifecycle_access = false`
  - `enforce_quotas = false`
  - `reminders_enabled = false`

---

## 3. Database Identity & Integrity (`digital_inventory_pos`)

Verified via read-only Laravel DB bootstrap inside `digital_inventory_pos_app`:

- **Connection:** `mysql` (host `mysql`, port `3306`)
- **Database Name:** `digital_inventory_pos` (NOT production, NOT shadow DB)
- **Tables Present:** `97`
- **Existing Records Intact (no migrations or seeders run):**
  - `users`: `583`
  - `stores`: `163`
  - `plans`: `1`
  - `subscriptions`: `114`
  - `products`: `1100`
  - `customers`: `91`
  - `sales`: `194`
  - `warehouses`: `96`

---

## 4. Login Verification (Existing Demo / Seeded Accounts)

Verified live browser login against `http://127.0.0.1:8000/app/login`:

- **Store Owner (`owner@freshmart.demo`):** Logged in successfully and redirected to `/app/user/dashboard`.
- **Super Admin (`superadmin@stockmate.com`):** Logged in successfully in an isolated browser context and loaded `/app/admin/dashboard`.

---

## 5. Browser QA Results (Isolated Headless Chrome `1440x900`)

Executed live browser walkthrough across **16 screens** (plus store switching and all 5 Subscription Portal tabs):

| # | Screen | Route | Rendered | Overflow (`1440px`) | Status |
| --- | --- | --- | --- | --- | --- |
| 1 | Login Page | `/app/login` | Yes (`785` chars) | `false` | **PASS** |
| 2 | Owner Dashboard | `/app/user/dashboard` | Yes (`2860` chars) | `false` | **PASS** |
| 3 | Products | `/app/user/products` | Yes (`1356` chars) | `false` | **PASS** |
| 4 | Product Categories | `/app/user/product-categories` | Yes (`736` chars) | `false` | **PASS** |
| 5 | Adjustments / Stock | `/app/user/adjustments` | Yes (`714` chars) | `false` | **PASS** |
| 6 | POS Checkout | `/app/user/pos` | Yes (`2387` chars) | `false` | **PASS** |
| 7 | Sales & Invoices | `/app/user/sales` | Yes (`1977` chars) | `false` | **PASS** |
| 8 | Customers | `/app/user/customers` | Yes (`1249` chars) | `false` | **PASS** |
| 9 | Suppliers | `/app/user/suppliers` | Yes (`1382` chars) | `false` | **PASS** |
| 10 | Warehouses | `/app/user/warehouses` | Yes (`707` chars) | `false` | **PASS** |
| 11 | Sale Report | `/app/user/report/report-sale` | Yes (`1486` chars) | `false` | **PASS** |
| 12 | Subscription Portal (Overview) | `/app/user/manage-subscription/portal` | Yes (`850` chars) | `false` | **PASS** |
| 13 | Portal Tabs (All 5 Tabs) | `Overview`, `Available Plans`, `Private Offer`, `Subscription History`, `Payment History` | All 5 clicked & rendered | `false` | **PASS** |
| 14 | Super Admin Dashboard | `/app/admin/dashboard` | Yes (`759` chars) | `false` | **PASS** |
| 15 | Super Admin Plans | `/app/admin/plans` | Yes (`587` chars) | `false` | **PASS** |
| 16 | Super Admin Subscriptions | `/app/admin/subscriptions` | Yes (`1244` chars) | `false` | **PASS** |

- **Store Switching:** Verified switching from `FreshMart Central` to `FreshMart Bheramara` and back to `FreshMart Central`.
- **Console Errors:** **`0`**
- **Uncaught Page Errors:** **`0`**
- **Failed HTTP Requests (`>= 400`):** **`0`**

---

## 6. Observations & Remaining Notes

1. **Automated Logout Selector:** In the Playwright script, the generic header selector `header button, header .dropdown-toggle, header .cursor-pointer` timed out on `/app/user/manage-subscription/portal` when attempting to click logout; Super Admin was tested in a fresh isolated browser context instead. Manual logout from the user profile dropdown in a regular browser should be verified if needed.
2. **Chrome DevTools MCP Permission (`ENV-5H-01`):** Direct `chrome_devtools` MCP connection to the host Chrome profile remains blocked by macOS `EPERM` on `DevToolsActivePort`; isolated headless Chrome via Playwright worked cleanly with zero profile access.

---

## 7. Git Status Before and After

- **Branch:** `main`
- **Before:** `modified=88`, `deleted=91`, `untracked=198`, `staged=0` (`total=377`)
- **After:** `modified=88`, `deleted=91`, `untracked=198` (+ `STOCKMATE_LOCALHOST_ENVIRONMENT_AND_BROWSER_QA_REPORT.md` when added), `staged=0`
- Zero application source files, `.env`, or database records were modified.
