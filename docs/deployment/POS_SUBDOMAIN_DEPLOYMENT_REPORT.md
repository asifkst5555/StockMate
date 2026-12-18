# StockMate POS — New Subdomain Migration & Production Deployment Report (`pos.ddgbd.com`)

**Target Production URL:** `https://pos.ddgbd.com/login`  
**Previous Production URL (Preserved for Rollback):** `https://stockmate.pnextmedia.com/app/login`  
**Hostinger Server:** `us-bos-web1851.main-hosting.eu`  
**Deployment Timestamp:** 2026-12-01 08:47–08:55 UTC (`14:47–14:55 UTC+6`)  
**Status:** **DEPLOYED & INDEPENDENTLY VERIFIED**

---

## 1. Executive Summary

StockMate POS (Laravel `10.49.0` + React `17.0.2`) has been migrated to and deployed on the dedicated subdomain **`https://pos.ddgbd.com`** with clean root-level routing (`/login`, `/user/*`, `/admin/*`), isolated server directories, an independent MariaDB database clone (`u776743488_pos`), synchronized media assets (`22 MB`), hardened production `.env` configuration (`DEMO_QUICK_LOGIN_ENABLED=false`, `UPGRADE_MODE=false`, `APP_DEBUG=false`), and fresh Laravel Mix production assets.

All safety gates passed:
- Zero database credentials, passwords, or secrets appear in logs, Git commits, or reports.
- Old production deployment (`stockmate_app`, `public_html/stockmate`, database `u776743488_stockmate`) and parent website (`https://pnextmedia.com`) remain 100% untouched and operational.
- Live visual QA caught and immediately fixed a CSS class collision in `ActionDropDownButton.js` (`.dropdown-menu` from `custom.css` pushing the portaled menu to the top-right corner), followed by a clean `npm run prod` rebuild, redeploy, and pixel-perfect re-verification.

---

## 2. Phase 1 & Safety Gates Execution

### 2.1 Git & Local Migration Audit
- **Git Branch & Commit Baseline:** `main` @ `3459372` (existing uncommitted user work preserved untouched; no `git commit`, `reset`, `stash`, or `clean` executed).
- **154 vs 153 Migration Investigation:** Local repo contains `2026_11_27_000000_create_system_restore_commit_decisions_table.php` (optional shadow-runner restore crash-recovery table). Consistent with the prior production deployment audit, this file was excluded from `pos_ddgbd_app` so the production schema maintains exact parity (`153 Ran / 0 Pending`).
- **Encryption Compatibility (`APP_KEY`):** Scanned all `96` tables in `u776743488_stockmate` for Laravel `Crypt` ciphertexts (`eyJpdiI6%`) and checked all `7` `SadminSetting::SECRET_KEYS` (`stripe_secret`, `stripe_webhook_secret`, `paypal_secret`, `paypal_webhook_id`, `razorpay_secret`, `razorpay_webhook_secret`, `paystack_secret`). **Result:** `TOTAL_ENCRYPTED_COLUMNS: 0` (all secret keys empty). Generating a dedicated `APP_KEY` for `pos_ddgbd_app` is 100% safe.

### 2.2 `/app/...` Route Refactor Summary
- **Backend (`routes/web.php`, Controllers, Models, Blade Views):**
  - `GET /` redirects directly to `/login` (`HTTP 302`).
  - Explicit SPA routes registered for `/login` (`name('app')`), `/register`, `/forgot-password`, `/reset-password/{any?}`, `/user/{any?}`, `/admin/{any?}`.
  - Legacy `/app` and `/app/{any}` routes return `HTTP 301` redirects to `/login` and `/{any}` for bookmark compatibility.
  - Updated `User.php` (`url('/reset-password/' . $token)`), `SubscriptionReminderService.php` (`/user/manage-subscription/portal`), `StripePaymentController.php`, `PaypalPaymentController.php`, `RazorpayPaymentController.php`, `PaystackPaymentController.php`, `StoreDashboardController.php`, and Blade views (`header.blade.php`, `home.blade.php`).
- **Frontend (`resources/pos/src/` & `manifest.json`):**
  - Updated `165` source/test files (`601` replacements) across `App.js`, `AdminApp.js`, `SuperAdminApp.js`, `ProtectedRoute.js`, `axiosInterceptor.js`, `constants/index.js`, `asideConfig.js`, `authAction.js`, components, actions, and `manifest.json` (`start_url: /login`).
  - Fixed `ActionDropDownButton.js` line 401 by removing legacy `dropdown-menu` class and setting `right: 'auto', bottom: 'auto'` so `custom.css:2939` cannot override portaled fixed coordinates.

### 2.3 Local Test & Build Verification (Phase 2)
- **Jest Frontend Suite:** **16 / 16 Suites Passed (`132 / 132` Tests Passed, 0 Failed)** after route refactoring, and **2 / 2 Dropdown Suites (`18 / 18` Tests)** re-passed after the `ActionDropDownButton.js` CSS fix.
- **PHPUnit Feature Tests (SQLite `:memory:` compatible):**
  - `SubscriptionAndPaymentSecurityTest.php`: **9 / 9 Passed** (`87` assertions, verifying all 4 payment gateway redirects to `/user/payment-success` and `/user/payment-failed`).
  - `SubscriptionRemindersTest.php`: **5 / 5 Passed** (`37` assertions, verifying updated `/user/manage-subscription/portal` URL).
- **PHP Syntax Lint:** `0` syntax errors across `routes/web.php` and all modified PHP controllers/models/services.
- **Production Asset Compilation (`npm run prod`):** Compiled cleanly (`public/js/app.js` `7.8 MB` / `8,203,104` bytes on server, `public/mix-manifest.json` `6,313` bytes). Verified `/app/login` and `/app/user/dashboard` are absent from the compiled bundle and `/user/dashboard` + `pos-action-dropdown-menu` are present.

---

## 3. Database Backup, Clone & URL Cleanup (Phases 3 & 6)

- **Pre-Migration Backup Location:**
  - `/home/u776743488/stockmate_backups/pre_pos_ddgbd_migration_20261201_084113/`
  - `default.php` (`42 KB`) — original `pos.ddgbd.com` placeholder page
  - `u776743488_stockmate_backup.sql.gz` (`221 KB`, `chmod 600`, `gzip -t` OK, `CREATE TABLE` count = `96`)
- **Database Clone Target (`u776743488_pos` via `DB_HOST=localhost`):**
  - Imported cleanly via `mariadb --default-character-set=utf8mb4`.
  - **Record Parity Verified (100% Exact Match with `u776743488_stockmate`):**
    - Tables: `96` (`utf8mb4_unicode_ci`)
    - `migrations`: `153` (`153 Ran / 0 Pending` confirmed via `php artisan migrate --force` & `migrate:status`)
    - `users`: `11` | `stores`: `7` | `warehouses`: `13`
    - `main_products`: `1,047` | `products`: `1,047`
    - `sales`: `198` | `purchases`: `67`
    - `customers`: `89` | `suppliers`: `61`
    - `subscriptions`: `4` | `plans`: `3`
    - `settings`: `286` | `sadmin_settings`: `58` | `media`: `196`
- **Database URL & Config Updates Executed on `u776743488_pos`:**
  - `sadmin_settings.app_logo`: updated `1` row (`https://stockmate.pnextmedia.com/...` → `https://pos.ddgbd.com/...`)
  - `settings` (`click_audio`, `store_logo`): updated `2` rows (`https://stockmate.pnextmedia.com/...` → `https://pos.ddgbd.com/...`)
  - `sadmin_settings.show_landing_page`: set to `'0'` (`1` row updated)
  - Remaining `pnextmedia` references in `settings` & `sadmin_settings`: `0`

---

## 4. Isolated Deployment Architecture & Environment (Phases 4, 5 & 7)

| Component | Deployed Path / Setting |
| :--- | :--- |
| **Private Laravel App Root (Outside `public_html`)** | `/home/u776743488/pos_ddgbd_app` |
| **Public Webroot (Subdomain DocRoot)** | `/home/u776743488/domains/ddgbd.com/public_html/pos` |
| **Webroot Front Controller** | `public_html/pos/index.php` requires `/home/u776743488/pos_ddgbd_app/vendor/autoload.php` & `bootstrap/app.php` |
| **Permissions & Symlinks** | `.env` `chmod 600`; `storage/` & `bootstrap/cache/` `chmod 775`; `public_html/pos/storage -> /home/u776743488/pos_ddgbd_app/storage/app/public` (`ln -sfn`) |
| **Environment Settings** | `APP_ENV=production`, `APP_DEBUG=false`, fresh `APP_KEY`, `APP_URL=https://pos.ddgbd.com`, `PUBLIC_PATH=/home/u776743488/domains/ddgbd.com/public_html/pos`, `DB_HOST=localhost`, `DB_DATABASE=u776743488_pos`, `SESSION_SECURE_COOKIE=true`, `SESSION_COOKIE=stockmate_pos_ddgbd_session`, `SANCTUM_STATEFUL_DOMAINS=pos.ddgbd.com`, `UPGRADE_MODE=false`, `DEMO_QUICK_LOGIN_ENABLED=false` |
| **Synchronized Uploads** | `22 MB` copied from `public_html/stockmate/uploads` into `public_html/pos/uploads` (and `pos_ddgbd_app/public/uploads`) |
| **Laravel Optimization Caches** | `package:discover`, `config:cache`, `route:cache`, `view:cache` all executed cleanly |

---

## 5. Production QA Verification Evidence (Phase 8)

### 5.1 HTTP, Routing & Security Checks
| Check | Target | Result |
| :--- | :--- | :--- |
| Root Redirect | `GET https://pos.ddgbd.com/` | `HTTP/2 302` → `https://pos.ddgbd.com/login` |
| Login Page | `GET https://pos.ddgbd.com/login` | `HTTP/2 200` |
| Legacy Compatibility | `GET https://pos.ddgbd.com/app/login` | `HTTP/2 301` → `https://pos.ddgbd.com/login` |
| Direct SPA Refresh | `GET /user/dashboard`, `GET /admin/dashboard` | `HTTP/2 200`, `HTTP/2 200` |
| JS Bundle | `GET https://pos.ddgbd.com/js/app.js` | `HTTP/2 200` (`last-modified: Tue, 01 Dec 2026 08:40:31 GMT`) |
| Media Assets | `/images/click_audio.mp3`, `/uploads/app_logo/...`, `/uploads/settings/...` | All `HTTP/2 200` |
| Demo Login Disabled | `POST /demo-quick-login` | `HTTP/2 422` (disabled) |
| Payment Callback Redirects | `GET /stripe/failed`, `/paypal/failed`, `/razorpay/failed` | `HTTP/2 302` → `https://pos.ddgbd.com/user/payment-failed?status=false` |
| Security Exposure | `/.env`, `/composer.json`, `/storage/logs/laravel.log` | All `HTTP/2 403` |
| Upgrade Route Lock | `GET /upgrade/database` | Blocked (`UPGRADE_MODE=false`) |
| Old Deployment & Parent Site | `stockmate.pnextmedia.com/app/login`, `pnextmedia.com/` | Both `HTTP/2 200`, DB `u776743488_stockmate` unchanged (`198` sales, `1,047` products) |

### 5.2 Authenticated API Verification (`admin@stockmate.com` on `pos.ddgbd.com`)
- `POST /api/login` → `HTTP 200` (Sanctum Bearer token issued)
- `GET /api/front-cms` → `HTTP 200` (`app_logo: https://pos.ddgbd.com/uploads/app_logo/30/apple-touch-icon.png`, `demo_quick_login_enabled: false`)
- All verified `HTTP 200`: `/api/config`, `/api/stores`, `/api/today-sales-purchases-count`, `/api/dashboard-store-config`, `/api/top-selling-products`, `/api/week-selling-purchases`, `/api/main-products`, `/api/products`, `/api/warehouses`, `/api/sales`, `/api/purchases`, `/api/customers`, `/api/suppliers`, `/api/plans`, `/api/warehouse-report`, `/api/account/subscription`, `/api/account/subscription/usage`, `/api/account/subscription/plans`, `/api/account/subscription/trial-options`, `/api/front-setting`, `/api/stock-alerts`, `/api/permissions`.

### 5.3 Live Headless Chrome Browser QA & Screenshots
- **Root → Login (`1440x900`):** Auto-redirected to `https://pos.ddgbd.com/login`, rendered Login form cleanly without Demo Quick Login button. Screenshot: [pos_ddgbd_login.png](file:///Users/macminim4/.gemini/antigravity/brain/ada4d276-2b02-4c9c-a84b-6da3eced1f50/screenshots/pos_ddgbd_login.png)
- **Dashboard (`https://pos.ddgbd.com/user/dashboard`):** Signed in via real form submission, rendered `6` dashboard widgets with `0` broken images (`brokenImages: []`). Screenshot: [pos_ddgbd_dashboard.png](file:///Users/macminim4/.gemini/antigravity/brain/ada4d276-2b02-4c9c-a84b-6da3eced1f50/screenshots/pos_ddgbd_dashboard.png)
- **Sales Table & Redesigned Action Dropdown (`https://pos.ddgbd.com/user/sales`):** Rendered `11` rows; clicking row 1 action button opened `.pos-action-dropdown-menu` anchored at `position: fixed; top: 274px; left: 1172px; right: 1392px` directly beneath the trigger (`right: 1391.5px`) with `6` items cleanly aligned. Screenshot: [pos_ddgbd_sales_dropdown_fixed.png](file:///Users/macminim4/.gemini/antigravity/brain/ada4d276-2b02-4c9c-a84b-6da3eced1f50/screenshots/pos_ddgbd_sales_dropdown_fixed.png)
- **Products Images (`https://pos.ddgbd.com/user/products`):** Rendered `10` rows, `10` images loaded from `https://pos.ddgbd.com/uploads/northstar/products/thumbs/...`, **`brokenImages: []`**.
- **Console & Server Logs:** **`CONSOLE_ERRORS_COUNT: 0`**, and `pos_ddgbd_app/storage/logs/` has **`0` Laravel errors** (`laravel.log` not triggered).

---

## 6. Advisory / Manual Follow-Up Notes

1. **Hostinger hPanel Cron Job:** Because `crontab` is unavailable in shared SSH shells, add the Hostinger hPanel Cron Job for the new deployment if scheduled reminders/queues are used:
   ```text
   * * * * * /opt/alt/php83/usr/bin/php /home/u776743488/pos_ddgbd_app/artisan schedule:run >> /dev/null 2>&1
   ```
2. **SMTP Mail Credentials:** `MAIL_USERNAME` and `MAIL_PASSWORD` are blank (matching `stockmate_app/.env`). Add `pos.ddgbd.com` / `ddgbd.com` SMTP credentials in `/home/u776743488/pos_ddgbd_app/.env` if password reset or reminder emails are enabled later.

---

## 7. Rollback Reference

- **Old Production Preserved:** `https://stockmate.pnextmedia.com` (`/home/u776743488/stockmate_app`, `/home/u776743488/domains/pnextmedia.com/public_html/stockmate`, and DB `u776743488_stockmate`) remains 100% intact.
- **Placeholder Backup:** Restore `/home/u776743488/stockmate_backups/pre_pos_ddgbd_migration_20261201_084113/default.php` to `/home/u776743488/domains/ddgbd.com/public_html/pos/` if reverting `pos.ddgbd.com`.
