# Post-Deployment Manual Browser & Scheduler QA Report (`530731d`)

- **QA Timestamp:** `2026-12-24 12:57 +06:00` (`2026-12-24T06:57Z`)
- **Production URL:** `https://pos.ddgbd.com`
- **Deployed Release:** `530731d` (`main`, application commit `694a6f0`)
- **Browser Engine Used:** Google Chrome `159.0.8154.113` (`--headless=new`, Chrome DevTools Protocol)

---

## Executive Summary & Authentication Constraint

- **Live Unauthenticated Desktop (`1440×900`) & Mobile (`390×844`) Login / SPA Boot:** **PASS** — React bundle `/js/app.js?id=78d8fdb401b880da08ca0d34dd57f837` executes cleanly on `https://pos.ddgbd.com/login` with zero `console.error`, zero uncaught JS exceptions, and zero horizontal overflow (`scrollWidth == innerWidth`).
- **Queue & Scheduler Health (Test 3):** **PASS** — Hostinger panel cron (`CRONJOBID:rLF5ME9Cx5` via `flock` + `/opt/alt/php83/usr/bin/php artisan schedule:run`) is actively running; `queue-work-database` executed `2026-12-24 06:56:04` (`3,056ms DONE`), `pending_jobs = 0`, `failed_jobs = 0`, `0` post-deploy errors in `laravel.log`.
- **Authenticated Interactive Browser Flows (`Test 1` items `2–10` & `Test 2` post-login screens):** **BLOCKED** — `app.demo_quick_login_enabled` is `false` on production and no authorized test user credentials or session token were provided for browser login. Under strict production safety rules (do not alter existing passwords, change roles/permissions, mint tokens, modify real business records, or leave synthetic user rows in production DB), automated browser sign-in was intentionally not performed. *(Underlying API, 5-role RBAC, archive/restore, Maker-Checker, audit log, and Mix chunk delivery were verified at the HTTP/API & MariaDB level in Phase F via rolled-back Hostinger Kernel QA and `81/81` MariaDB `12.3.4` automated tests.)*

---

## Test 1 — Desktop Browser (`1440×900`)

| # | Check Item | Status | Evidence & Notes |
| --- | --- | --- | --- |
| 1a | Initial load & `/login` UI render, inputs, CTA, zero JS console errors | **PASS** | Navigated in Chrome `159.0` at `1440×900` (`url: https://pos.ddgbd.com/login`, `title: "Login \| StockMate"`). Verified email input, password input, `Sign In` button, `English` selector, `/js/app.js?id=78d8fdb401b880da08ca0d34dd57f837`, `consoleErrors: []`, `exceptions: []`. Note: initial request to `/` saw a transient `403` in desktop network trace while SPA routed to `/login` (`curl -L / -> 302 -> /login 200`); screenshot captured: `scratch/desktop_1440x900.png`. |
| 1b | Authenticated Login / Logout UI flow | **BLOCKED** | No authorized QA account credentials provided (`demo_quick_login_enabled: false`). Backend `POST /api/login` (`200`) verified separately in rolled-back Hostinger Kernel QA. |
| 2 | Dashboard loading and navigation UI | **BLOCKED** | Requires authenticated browser session. Backend `/api/all-sales-purchases-count` (`200`) & `/js/chunks/dashboard.d3c47d83.js` (`200` on CDN/origin) verified. |
| 3 | Product listing and search UI | **BLOCKED** | Requires authenticated browser session. Backend `/api/products` (`200`) & `/js/chunks/products.81f66f90.js` (`200`) verified. |
| 4 | Product create / edit screens UI | **BLOCKED** | Requires authenticated browser session. Backend CRUD validation & stock safeguards verified on `12.3.4-MariaDB`. |
| 5 | Product image upload and crop UI | **BLOCKED** | Requires authenticated browser session & controlled QA product in UI (`STORAGE_WRITABLE=true`, `UPLOADS_WRITABLE=true` verified on server). |
| 6 | Lifecycle archive / restore modal UI (`LifecycleActionModal`) | **BLOCKED** | Requires authenticated browser session. `/js/chunks/lifecycle-governance.0cc8172c.js` loads HTTP `200`, Jest `lifecycleActionModal.test.js` (`PASS`), and live API archive/restore (`200`/`403`) verified inside rolled-back Hostinger QA. |
| 7 | Lifecycle audit log page UI (`LifecycleAuditViewer`) | **BLOCKED** | Requires authenticated browser session. Backend `GET /api/lifecycle/audit-logs` (`200` for Accountant/Admin, `403` for POS Operator/Inventory Staff) verified inside rolled-back Hostinger QA. |
| 8 | Sales / POS interface UI | **BLOCKED** | Requires authenticated browser session. Backend `/api/sales` (`200`), `POST /api/sales` FIFO deduction, & `/js/chunks/sales.17bcfd72.js` (`200`) verified. |
| 9 | Receipt preview and print layout | **BLOCKED** | Requires authenticated browser session & visual print-preview check. |
| 10 | Reports and Excel export UI downloads | **BLOCKED** | Requires authenticated browser session. Live backend endpoints `/api/profit-loss-report`, `/api/warehouse-inventory-valuation`, `/api/register-report`, `/api/total-sale-report-excel`, `/api/total-purchase-report-excel`, `/api/stock-report-excel`, `/api/products-export-excel` all returned HTTP `200`. |

---

## Test 2 — Mobile Responsive (`390×844`)

| Screen / Check | Status | Evidence & Notes |
| --- | --- | --- |
| Login (`390×844`, `mobile: true`, `deviceScaleFactor: 2`) | **PASS** | Rendered cleanly in Chrome `159.0`: `innerWidth: 390`, `scrollWidth: 390` (**zero horizontal overflow**), unclipped email/password inputs, visible full-width orange `Sign In` button, `consoleErrors: []`, `exceptions: []`, `failedRequests: []`; screenshot captured: `scratch/mobile_390x844.png`. |
| Dashboard (`390×844`) | **BLOCKED** | Blocked pending authorized QA browser credentials. |
| Sidebar navigation (`390×844`) | **BLOCKED** | Blocked pending authorized QA browser credentials. |
| Product listing (`390×844`) | **BLOCKED** | Blocked pending authorized QA browser credentials. |
| Product edit modal (`390×844`) | **BLOCKED** | Blocked pending authorized QA browser credentials. |
| POS screen (`390×844`) | **BLOCKED** | Blocked pending authorized QA browser credentials. |
| Lifecycle action modal (`390×844`) | **BLOCKED** | Blocked pending authorized QA browser credentials. |
| Audit log (`390×844`) | **BLOCKED** | Blocked pending authorized QA browser credentials. |

---

## Test 3 — Queue & Scheduler Inspection (`hostinger-stockmate`, Read-Only)

| Component | Status | Observed Production Telemetry |
| --- | --- | --- |
| Hostinger Cron Configuration | **PASS** | User `crontab -l` shows `NO_USER_CRONTAB` (expected on Hostinger hPanel); `ps -ef` observed Hostinger's panel cron actively executing `/usr/bin/flock -w 1 /tmp/cron_lock_rLF5ME9Cx5 timeout -s 9 1800 /opt/alt/php83/usr/bin/php /home/u776743488/pos_ddgbd_app/artisan schedule:run` at `06:56 UTC`. |
| Laravel Scheduler (`app/Console/Kernel.php` & `schedule:list`) | **PASS** | Uses Hostinger-compatible in-process `Artisan::call()` callbacks (`withoutOverlapping` + `RestoreOperationalGuard` checks). `schedule:list` confirms `6` registered schedules: `queue-work-database` (`* * * * *`), `queue-prune-failed` (`02:30`), `sanctum-prune-expired` (`03:00`), `subscriptions-send-reminders` (`08:00`), `reports-process-scheduled` (`7,22,37,52 * * * *`), `exports-purge-expired` (`:17`). |
| Queue Driver & Worker Execution | **PASS** | `queue.default = "database"`, `cache.default = "file"`, `session.driver = "file"`. Latest scheduler log (`/home/u776743488/.logs/cronjob_rLF5ME9Cx5`) confirms active run: `2026-12-24 06:56:04 Running [queue-work-database] ............. 3,056ms DONE`. |
| `jobs` / `failed_jobs` / `product_imports` Tables | **PASS** | `jobs_table = true` (`pending_jobs = 0`), `failed_jobs_table = true` (`failed_jobs = 0`), `import_jobs_pending = 0`. |
| Application Logs (`storage/logs/laravel.log`) | **PASS** | Zero application/HTTP/migration errors logged after `06:25 UTC` deployment. |

---

## Screenshots & Local Artifacts Collected

- Desktop (`1440×900`) live login screenshot: `/Users/macminim4/.gemini/antigravity-cli/brain/382749df-570f-45f8-845e-c06d60f0725c/scratch/desktop_1440x900.png`
- Mobile (`390×844`) live login screenshot: `/Users/macminim4/.gemini/antigravity-cli/brain/382749df-570f-45f8-845e-c06d60f0725c/scratch/mobile_390x844.png`

## Next Step to Unblock Authenticated Browser Walkthrough

Provide an authorized non-customer QA credential pair (or authorize creating and retaining one dedicated QA user/store) if you want interactive browser screenshots and click-through verification across the post-login screens (`Dashboard`, `Products`, `POS`, `LifecycleActionModal`, `LifecycleAuditViewer`, and `Reports` at `1440×900` and `390×844`).
