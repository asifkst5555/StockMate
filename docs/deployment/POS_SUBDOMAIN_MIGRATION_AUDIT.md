# POS Subdomain Migration & Production Readiness Audit (`pos.ddgbd.com`)

**Audit Date:** 2026-12-01  
**Source Production URL:** `https://stockmate.pnextmedia.com/app/login`  
**Target Production URL:** `https://pos.ddgbd.com/login`  
**Audit Mode:** STRICT READ-ONLY (No local code, production files, or databases were modified)  
**Deployment Verdict:** **CONDITIONAL GO** *(Infrastructure, SSL, PHP 8.3, and target database are verified ready; deployment requires explicit user approval to execute the scoped `/app` route-prefix refactor, asset rebuild, isolated app/webroot setup, DB clone + URL row update, and media sync.)*

---

## 1. Executive Summary

This audit evaluates migrating the StockMate Laravel 10 + React 17 POS SaaS application from `https://stockmate.pnextmedia.com/app/login` to an independent, production-hardened deployment at `https://pos.ddgbd.com/login` on Hostinger Cloud (`us-bos-web1851.main-hosting.eu`).

### Key Audit Conclusions
1. **Infrastructure & Target Database Ready:** `pos.ddgbd.com` resolves cleanly via DNS to Hostinger CDN with valid HTTPS (`HTTP/2 200` on placeholder `default.php`), runs PHP `8.3.37` with all required Laravel/PDF/Image extensions, and has `11 TB` free disk space. The target database (`u776743488_pos`) exists on `11.8.9-MariaDB-log`, accepts authenticated connections via `localhost`, and currently contains `0` tables (ready for clean import).
2. **Primary Blocker / Refactor Scope (`/app` Prefix Removal):** Moving from `/app/login` to `/login` is **not** an `.env`-only change. The `/app` prefix is hardcoded across **157 application files (561 non-test occurrences)** in `routes/web.php`, Laravel payment controllers, `User.php`, React Router (`App.js`, `AdminApp.js`, `ProtectedRoute.js`), `axiosInterceptor.js`, `asideConfig.js`, `constants/index.js`, Blade views, and `142` React components/actions. A coordinated URL refactor and `npm run prod` asset rebuild are required before deployment.
3. **Database URL Coupling Identified:** Scanning all 96 tables in `u776743488_stockmate` found **3 database rows** storing hardcoded `https://stockmate.pnextmedia.com/...` URLs (`sadmin_settings.app_logo`, `settings.click_audio`, `settings.store_logo`). These must be updated in the cloned `u776743488_pos` database alongside copying `22 MB` of `uploads/` media assets so `pos.ddgbd.com` is fully independent.
4. **Previously Reported Production Issues Confirmed Fixed:** Both the `dashboard-store-config` 404 issue and the `axiosInterceptor.js` redirect/reload loop are resolved in the codebase (`routes/api.php:138`, `StoreDashboardController.php`, `DynamicDashboardCategories.jsx`, and `axiosInterceptor.js:66-68`), backed by Jest regression coverage.
5. **Security Posture:** Requires dedicated `.env` hardening for `pos.ddgbd.com` — specifically setting `DEMO_QUICK_LOGIN_ENABLED=false` (currently `true` on `stockmate.pnextmedia.com`), generating a fresh `APP_KEY` (verified safe because all 7 `SadminSetting::SECRET_KEYS` are currently `EMPTY`), keeping `UPGRADE_MODE=false`, and keeping `pos_ddgbd_app` outside `public_html`.

---

## 2. Existing Production Architecture (`stockmate.pnextmedia.com`)

| Component | Observed Configuration / Evidence |
| :--- | :--- |
| **Server Host** | Hostinger Cloud (`us-bos-web1851.main-hosting.eu`), user `u776743488`, SSH port `65002` |
| **Application Root (Outside Webroot)** | `/home/u776743488/stockmate_app` |
| **Public Webroot (Subdomain Folder)** | `/home/u776743488/domains/pnextmedia.com/public_html/stockmate` |
| **Webroot Entry Wiring** | `public_html/stockmate/index.php` requires `/home/u776743488/stockmate_app/vendor/autoload.php` and `bootstrap/app.php`; `.env` uses `PUBLIC_PATH=/home/u776743488/domains/pnextmedia.com/public_html/stockmate` |
| **PHP Runtime** | PHP `8.3.37` (`/opt/alt/php83/usr/bin/php`), `OPcache` enabled |
| **Database Engine & Schema** | `11.8.9-MariaDB-log`, `96` tables, `utf8mb4_unicode_ci` collation, `153` migrations ran (`0` pending) |
| **Frontend Bundle** | Laravel Mix production bundle at `public_html/stockmate/js/app.js` (`7.9 MB`, MD5 `4f39c1c6f2f6e3ba1f8c08d316577c70`) + `mix-manifest.json` + `js/chunks/node_modules_howler_dist_howler_js.js` (`108 KB`) |
| **Media & Uploads** | `22 MB` under `public_html/stockmate/uploads/` (`app_logo`, `main_product`, `product`, `northstar`, `freshmart`, `settings`, `user_image`, `sales`, etc.); `140 KB` under `stockmate_app/storage/app` |
| **Logs & Queue** | `stockmate_app/storage/logs/laravel.log` (`29 KB`), `queue-cron.log` (`0 B`); `jobs` count = `0`, `failed_jobs` count = `0` |

---

## 3. Local Project Findings (Phase 1 — Read Only)

| Attribute | Verified Finding / Path |
| :--- | :--- |
| **Project Path** | `/Users/macminim4/Projects/Stock_Mate` (symlinked at `/Users/macminim4/Projects/digital-inventory-with-pos`) |
| **Framework & PHP** | Laravel Framework `10.49.0` (`composer.json` requires `php: ^8.1`, `laravel/framework: ^10.23`, `laravel/sanctum: ^3.2`, `stancl/tenancy: ^3.8`, `spatie/laravel-medialibrary: ^10.7`, `spatie/laravel-permission: ^5.8`) |
| **Local CLI Runtimes** | PHP `8.2.36`, Composer `2.11.3`, Node.js `v24.22.0`, npm `11.19.1` (Docker daemon currently stopped locally) |
| **Frontend Framework & Bundler** | React `17.0.2`, `react-router-dom` `6.3.0`, Redux `4.1.2` + `redux-persist` `6.0.0`, Axios `0.25`. **Uses Laravel Mix `6.0.6` (`webpack.mix.js`), NOT Vite** (`vite.config.*` does not exist) |
| **Entry & Asset Compilation** | `webpack.mix.js` compiles `resources/pos/src/index.js` -> `public/js/app.js` (CSS/SCSS is imported inside `App.js` and bundled into `js/app.js`; CSS extract lines in `webpack.mix.js` are commented out). `resources/views/web/app.blade.php:20` loads `<script src="/js/app.js?t={{ time() }}"></script>` |
| **Htaccess & Front Controller** | `public/.htaccess` forces HTTPS (`RewriteCond %{HTTP:X-Forwarded-Proto} !https`), blocks `.env`/`.git`/`composer.*`/`.log`/`.sql`/`.sh`/`.md`, blocks PHP execution in `uploads/`, preserves `HTTP_AUTHORIZATION`, and routes unmatched paths to `index.php`. Root `.htaccess` rewrites `/(.*)` to `/public/$1` |
| **Queue & Scheduler** | `config/queue.php` defaults to `sync` (`QUEUE_CONNECTION`), supports `database` (`jobs`/`failed_jobs`). `app/Console/Kernel.php` schedules `queue:work database --stop-when-empty --max-time=50` every minute, `queue:prune-failed` (`02:30`), `sanctum:prune-expired` (`03:00`), and `subscriptions:send-reminders` (`08:00`) |
| **Filesystem & Symlink Handling** | `config/filesystems.php` uses `PUBLIC_PATH` if set, otherwise `public_path('uploads')` and `public_path('storage')`. Local `public/storage` -> `../storage/app/public`. On Hostinger, PHP `symlink()` is disabled, so symlinks must be created via shell `ln -sfn` |
| **Database Layer** | `154` migration files locally (`153` on production; `2026_11_27_000000_create_system_restore_commit_decisions_table.php` is the sole difference), `14` seeders, `87` models |
| **Hardcoded Old Domain Refs** | Codebase grep across `app/`, `config/`, `routes/`, `resources/`, `public/`, `.htaccess` returned **0** occurrences of `stockmate.pnextmedia.com` (domain independence in code is clean) |

---

## 4. Git Status & Commit Information

- **Branch:** `main` tracking `origin/main`
- **Latest Commit:** `3459372 fix(backup): decouple retention service from quarantined crash recovery`
- **Working Tree Status:** Dirty (extensive active feature work preserved untouched):
  - Deleted tracked markdown reports (`D FRESHMART_*.md`, `D HOSTINGER_*.md`, `D STOCKMATE_*.md` — earlier documentation cleanup)
  - Modified backend/frontend files (`M app/...`, `M config/...`, `M routes/...`, `M resources/pos/src/...`, `M public/js/app.js`, `M .phpunit.result.cache`)
  - Untracked directories/files (`resources/pos/src/shared/action-buttons/ActionDropDownButton.css`, `resources/pos/src/components/sales/SalesTableStickyAction.css`, `resources/pos/src/components/sales/EditSaleModal.js`, `TrialSettings.jsx`, `Subscription*`, `pos.ddgbd.com/db_info.txt`, `tests/Feature/*`, etc.)
- **Deployment Implication:** Do **not** run `git checkout`, `git reset`, `git stash`, or `git clean`. Build/package deployment payload cleanly or sync approved source files without altering Git state.

---

## 5. Phase 2 — Previous Production Issues Review

| Previously Reported Issue | Current Codebase Status | Exact Evidence |
| :--- | :--- | :--- |
| **`dashboard-store-config` API returning 404** | **RESOLVED** | `routes/api.php:138` defines `Route::get('dashboard-store-config', [StoreDashboardController::class, 'getDashboardConfig'])` inside `auth:sanctum` + `subscription.check` group, and `app/Http/Controllers/API/StoreDashboardController.php` exists both locally and on Hostinger (`24,620 bytes`). `DynamicDashboardCategories.jsx:78-80` also catches 404 gracefully (`setDashboardConfig(null)`). |
| **Auth / Axios interceptor redirect loop** | **RESOLVED** | `resources/pos/src/config/axiosInterceptor.js:37-68` restricts `window.location.href` login redirects strictly to HTTP `401` and explicit token errors (`TOKEN_NOT_PROVIDED`, `TOKEN_INVALID`, `TOKEN_INVALID_SIGNATURE`, `TOKEN_EXPIRED`). Non-auth errors (`403`, `404`, `422`, `500`, network errors) reject cleanly without reload loops. Verified in `resources/pos/src/__tests__/axiosInterceptorAndDashboard.test.js` (tests 1–4). *(Note: lines 17 and 46 still hardcode `'/app/login'` — must become `'/login'` for `pos.ddgbd.com`.)* |
| **Dashboard loading & API errors** | **RESOLVED** | `DynamicDashboardCategories.jsx` wraps store config fetch in `try/catch/finally` with safe fallback cards; `routes/api.php` has all dashboard/subscription endpoints registered. |
| **Outdated frontend assets** | **RESOLVED on `stockmate_app`, MUST REBUILD for `pos.ddgbd.com`** | Latest Sales Action Dropdown assets were rebuilt (`npm run prod`) on Dec 1 (`4f39c1c6f2f6e3ba1f8c08d316577c70`), but `pos.ddgbd.com` will require a **new `npm run prod` build** after removing the `/app` route prefix. |
| **Production `.env` configuration** | **PARTIALLY HARDENED on old host; NEW `.env` NEEDED** | `stockmate_app/.env` has `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`, `UPGRADE_MODE=false`, `QUEUE_CONNECTION=database`, `FILESYSTEM_DISK=public`, but has `DEMO_QUICK_LOGIN_ENABLED=true` and `MAIL_USERNAME=` empty. New `.env` for `pos.ddgbd.com` must update `APP_URL`, `PUBLIC_PATH`, `SANCTUM_STATEFUL_DOMAINS`, `DB_*`, `APP_KEY`, and disable demo quick login if not intended. |

---

## 6. Database Migration Findings & Plan (Phase 4)

### 6.1 Credential & Connectivity Audit (Confidentiality Preserved)
- Inspected `pos.ddgbd.com/db_info.txt` safely without exposing secrets:
  - **Host (from `db_info.txt`):** `[REDACTED — Hostinger *.hstgr.io remote host]` (Port `3306`)
  - **Target Database:** `u776743488_pos`
  - **Target Username:** `[REDACTED — verified present in pos.ddgbd.com/db_info.txt]`
  - **Target Password:** `[REDACTED]`
- **Connectivity Test Results:**
  - External TCP/PDO connection from Mac Mini to Hostinger remote MySQL host was denied (`SQLSTATE[HY000] [1045]`), which is expected Hostinger IP-allowlist behavior.
  - **Server-side connection via SSH (`localhost:3306`) SUCCEEDED:** `11.8.9-MariaDB-log`, `tables=0` (clean empty database ready for import). **Therefore, `pos_ddgbd_app/.env` must use `DB_HOST=localhost` on Hostinger.**

### 6.2 Source vs Target Database Comparison
- **Source DB (`u776743488_stockmate` on `localhost`):**
  - Engine/Collation: `11.8.9-MariaDB-log`, `96` tables, all `utf8mb4_unicode_ci`.
  - Migrations: `153` ran, `0` pending. *(Local migration `2026_11_27_000000_create_system_restore_commit_decisions_table.php` is excluded from production unless shadow-runner restore attestation is deployed.)*
  - Critical Record Counts:
    - `users`: **11**
    - `stores`: **7**
    - `warehouses`: **13**
    - `main_products`: **1,047**
    - `products`: **1,047**
    - `sales`: **198**
    - `purchases`: **67**
    - `customers`: **89**
    - `suppliers`: **61**
    - `subscriptions`: **4**
    - `plans`: **3**
    - `settings`: **286**
    - `sadmin_settings`: **58**
    - `media`: **196**
    - `jobs`: **0**, `failed_jobs`: **0**

### 6.3 Hardcoded Domain Rows Requiring Post-Import Update
Full-database scan of URL/image/value columns across all 96 tables found **exactly 3 rows** containing `pnextmedia`:
1. `sadmin_settings` (`id=42`, `key='app_logo'`): `https://stockmate.pnextmedia.com/uploads/app_logo/30/apple-touch-icon.png`
2. `settings` (`id=6835`, `key='click_audio'`): `https://stockmate.pnextmedia.com/images/click_audio.mp3`
3. `settings` (`id=6837`, `key='store_logo'`): `https://stockmate.pnextmedia.com/uploads/settings/199/3d7d13d3-6f24-45a4-bfe9-1b3633ebff08.png`

**Action Required After Import into `u776743488_pos`:** Update these 3 URLs from `https://stockmate.pnextmedia.com` to `https://pos.ddgbd.com` via a targeted parameterized update (zero impact on `u776743488_stockmate`).

### 6.4 Consistent Export & Import Strategy
- Use `mariadb-dump --single-transaction --routines --triggers --quick --default-character-set=utf8mb4` on Hostinger (`u776743488_stockmate`) directly to a protected archive (`chmod 600`), then import into `u776743488_pos` via `mariadb`.
- **Never** run `migrate:fresh`, `db:wipe`, or modify `u776743488_stockmate`.
- After import, verify all 96 tables, `utf8mb4_unicode_ci` collation, exact record counts (`users=11`, `stores=7`, `products=1047`, `sales=198`, `purchases=67`, `customers=89`, `suppliers=61`, `subscriptions=4`, `plans=3`, `media=196`), foreign-key integrity, and `php artisan migrate:status` (`153` Ran, `0` Pending).

---

## 7. Old `/app/login` Routing Investigation & New Domain URL Compatibility (Phase 5)

### Why `/app` Existed Previously
1. In `routes/web.php:41-48`, `/` was assigned to `HomeController::index` (the SaaS marketing landing page at `resources/views/web/home.blade.php`), alongside `/faqs`, `/terms-and-conditions`, `/privacy-policy`, and `/return-policy`.
2. To isolate the React SPA from the Blade landing page, `routes/web.php:26-33` mounted the SPA under `/app` and `/app/{any}`.
3. React Router (`resources/pos/src/index.js:33`) uses `<BrowserRouter>` **without** a `basename` prop, so every route, `navigate(...)` call, `permissionMappings` entry, and menu `to:` link embedded the full `/app/...` path directly (**561 occurrences across 157 files**).

### New Subdomain (`https://pos.ddgbd.com/login`) Routing Strategy
Because there is **no overlap** between the React SPA top-level path segments (`/login`, `/register`, `/forgot-password`, `/reset-password/*`, `/user/*`, `/admin/*`) and Laravel's backend/public routes (`/api/*`, `/api/sadmin/*`, `/stripe/*`, `/paypal/*`, `/razorpay/*`, `/paystack/*`, `/email/*`, `/demo-quick-login`, `/js/*`, `/images/*`, `/uploads/*`, `/faqs`, `/terms-and-conditions`, `/privacy-policy`, `/return-policy`), we can remove `/app` cleanly without breaking any backend feature:

| Layer | Current (`/app`-prefixed) | Target (`pos.ddgbd.com`) | Notes / Collision Risk |
| :--- | :--- | :--- | :--- |
| **`APP_URL`** | `https://stockmate.pnextmedia.com` | `https://pos.ddgbd.com` | Automatically sets `URL::forceScheme('https')` (`AppServiceProvider.php:29`) and `filesystems.php` `uploads` URLs. |
| **Root `/` Behavior** | `HomeController::index` (`show_landing_page = 1` in DB) | **Decision Point:** Either redirect `/` -> `/login` (recommended for dedicated POS portal by setting `show_landing_page = '0'` in `u776743488_pos.sadmin_settings` + updating `SetLanguage.php` / `route('app')` to `/login`), OR keep `home.blade.php` at `/` with links updated to `/login`, `/register`, `/user/manage-subscription/upgrade`. | **Critical:** `SuperAdminApp.js:14,32,38` currently redirects to `"/"`. Must be changed to `"/login"` so superadmins are never bounced to the landing page. |
| **Laravel SPA Routes (`routes/web.php`)** | `/app`, `/app/{any}` | Explicit SPA routes: `/login`, `/register`, `/forgot-password`, `/reset-password/{any?}`, `/user/{any?}`, `/admin/{any?}`, plus **301 legacy redirect** `/app/{any?}` -> `/{any}` | Avoids a greedy `/{any}` catch-all so invalid URLs / missing assets still 404 properly and payment/email routes remain untouched. |
| **React Router (`App.js`, `AdminApp.js`, `SuperAdminApp.js`)** | `/app/login`, `/app/user/*`, `/app/admin/*`, `/app` fallback | `/login`, `/register`, `/forgot-password`, `/reset-password/:token/:email`, `/user/*`, `/admin/*`, fallback `<Navigate replace to="/login" />` | `BrowserRouter` remains without `basename`. |
| **API & Axios (`environment.js`, `apiConfig.js`, `axiosInterceptor.js`)** | `environment.URL = window.location.origin`; `apiConfig` base `/api/`; 401 redirect `environment.URL + '/app/login'` | `environment.URL = window.location.origin` works dynamically; change `axiosInterceptor.js:17,46` to `environment.URL + '/login'` | Zero hardcoded old domain in JS API layer. |
| **Backend Redirects & Notifications** | `User.php:187` (`/app/reset-password/`), Payment Controllers (`/app/user/payment-success`, `payment-failed`), `StoreDashboardController.php` (`/app/user/products`, `/app/user/pos`), `SetLanguage.php` & `AuthController.php` (`route('app')`) | Remove `/app` prefix (`/reset-password/`, `/user/payment-success`, `/user/payment-failed`, `/user/products`, `/user/pos`, `redirect('/login')`) | Ensures password-reset emails and Stripe/PayPal/Razorpay/Paystack callbacks return to valid React routes. |
| **Session, Cookies & Sanctum** | `SANCTUM_STATEFUL_DOMAINS=stockmate.pnextmedia.com`, `SESSION_SECURE_COOKIE=true`, `SESSION_DOMAIN=` | `SANCTUM_STATEFUL_DOMAINS=pos.ddgbd.com`, `SESSION_SECURE_COOKIE=true`, `SESSION_DOMAIN=` (host-only), unique `SESSION_COOKIE=stockmate_pos_ddgbd_session` | Prevents cookie collisions with `ddgbd.com` or `stockmate.pnextmedia.com`. |
| **CORS (`config/cors.php`)** | `allowed_origins => ['*']`, `supports_credentials => false` | Works for Bearer-token SPA; optionally tighten `allowed_origins` to `['https://pos.ddgbd.com']` | Same-origin SPA calls don't require cross-origin cookies unless external consumers exist. |
| **Asset & Build Config (`webpack.mix.js`, `app.blade.php`)** | Root-relative `/js/app.js?t={{ time() }}` | Keep root-relative `/js/app.js?t={{ time() }}`; rebuild via `npm run prod` | No Vite config exists (`laravel-mix` only). |

---

## 8. Hostinger New Subdomain & Security Findings (Phases 3 & 6)

### 8.1 Hostinger Directory Architecture
- Hostinger created the subdomain folder at `/home/u776743488/domains/ddgbd.com/public_html/pos/`.
- **Recommended Safe Directory Layout (identical to proven `stockmate_app` isolation):**
  - **Private Application Root:** `/home/u776743488/pos_ddgbd_app` (contains `app/`, `bootstrap/`, `config/`, `database/`, `resources/`, `routes/`, `storage/`, `vendor/`, `.env`). Completely inaccessible over HTTP.
  - **Public Document Root:** `/home/u776743488/domains/ddgbd.com/public_html/pos` (contains ONLY `index.php` pointing to `/home/u776743488/pos_ddgbd_app`, hardened `.htaccess`, `js/`, `images/`, `uploads/`, `favicon*`, `mix-manifest.json`, and shell symlink `storage -> /home/u776743488/pos_ddgbd_app/storage/app/public`).
  - Set `PUBLIC_PATH=/home/u776743488/domains/ddgbd.com/public_html/pos` in `pos_ddgbd_app/.env`, which `AppServiceProvider.php:15-17` and `config/filesystems.php` support natively.

### 8.2 Prioritized Findings Register

| ID | Severity | Category | Finding & Evidence | Remediation |
| :--- | :--- | :--- | :--- | :--- |
| **F-01** | **CRITICAL** | Routing / URL Refactor | `/app` prefix is hardcoded in **561 places across 157 files** (`routes/web.php`, `App.js`, `AdminApp.js`, `ProtectedRoute.js`, `axiosInterceptor.js`, `constants/index.js`, `asideConfig.js`, payment controllers, `User.php`, and 142 UI/action files). Deploying without refactoring breaks `/login` and payment/reset redirects. | Remove `/app` prefix consistently across backend redirects, Blade views, and React SPA, add `/app/{any?}` 301 fallback, and rebuild `public/js/app.js`. |
| **F-02** | **HIGH** | Database URL Coupling | `u776743488_stockmate` has **3 rows** pointing to `https://stockmate.pnextmedia.com` (`sadmin_settings.app_logo`, `settings.click_audio`, `settings.store_logo`). | After importing into `u776743488_pos`, update those 3 values to `https://pos.ddgbd.com/...` and copy all `22 MB` of `uploads/` files. |
| **F-03** | **HIGH** | Auth / Demo Security | `stockmate_app/.env` has `DEMO_QUICK_LOGIN_ENABLED=true`, exposing one-click `POST /demo-quick-login` as `admin@stockmate.com` on the login page (`routes/web.php:62`, `Login.js`). | Set `DEMO_QUICK_LOGIN_ENABLED=false` in `pos_ddgbd_app/.env` unless demo quick login is explicitly wanted on `pos.ddgbd.com`. |
| **F-04** | **HIGH** | Database Host Binding | `pos.ddgbd.com/db_info.txt` lists an external `*.hstgr.io` DB host that rejects non-allowlisted external connections (`Access denied` from Mac Mini), while `localhost` succeeded on Hostinger SSH. | Use `DB_HOST=localhost` in `pos_ddgbd_app/.env` on Hostinger. |
| **F-05** | **HIGH** | Local vs Prod Code Drift | Local working tree contains uncommitted/untracked files beyond `stockmate_app` (including `2026_11_27_000000_create_system_restore_commit_decisions_table.php` and product import queue changes). | Deploy from an explicit manifest / verified codebase matching the 153 production migrations (excluding the optional shadow-runner migration unless needed), and run full tests before deploy. |
| **F-06** | **MEDIUM** | Redirect Loop Risk on `/` | `SuperAdminApp.js:14,32,38` navigates to `"/"`. If `show_landing_page=1`, unauthorized superadmin routes bounce to `HomeController::index` instead of `/login`. | Update `SuperAdminApp.js` redirects from `"/"` to `"/login"`. |
| **F-07** | **MEDIUM** | Hostinger `disable_functions` | Hostinger PHP 8.3 disables `symlink`, `link`, `exec`, `shell_exec`, `proc_open`, `system`. `php artisan storage:link` fails via PHP CLI, and Composer post-scripts / PHP `mysqldump` backup wrappers cannot spawn subprocesses. | Create storage symlink with shell `ln -sfn`; run `composer install --no-dev --optimize-autoloader --no-scripts && /opt/alt/php83/usr/bin/php artisan package:discover`; document in-app backup subprocess limitation. |
| **F-08** | **MEDIUM** | Proxy & HTTPS Detection | `app/Http/Middleware/TrustProxies.php:15` has `$proxies = null`. Although `AppServiceProvider.php:29` forces `https` via `URL::forceScheme('https')`, `$request->ip()` and `$request->isSecure()` behind Hostinger CDN (`hcdn`) rely on `TrustProxies`. | Configure `TrustProxies` (`$proxies = '*'` or Hostinger proxy headers) if accurate client IP logging / rate limiting is required, or keep `URL::forceScheme('https')` active. |
| **F-09** | **MEDIUM** | Mail Configuration & Cron | `stockmate_app/.env` has `MAIL_USERNAME=` blank (password resets / reminders cannot send SMTP mail), and `crontab` CLI is unavailable in Hostinger shell (cron must be configured in hPanel). | Configure `pos.ddgbd.com` SMTP credentials in `.env` if email verification/reset is needed, and configure Hostinger hPanel Cron (`* * * * * /opt/alt/php83/usr/bin/php /home/u776743488/pos_ddgbd_app/artisan schedule:run >> /dev/null 2>&1`). |
| **F-10** | **LOW** | CORS Policy | `config/cors.php:22` sets `'allowed_origins' => ['*']`. | Optionally restrict `'allowed_origins'` to `[env('APP_URL', 'https://pos.ddgbd.com')]` if no external mobile origins are used. |
| **F-11** | **LOW** | Blade Double-Slash Risk | `header.blade.php`, `home.blade.php`, `email-verify.blade.php` build links with `route('app') . '/login'`. If `route('app')` becomes `/`, links become `//login` (protocol-relative browser bug!). | Replace `route('app') . '/...'` with `url('/login')`, `url('/register')`, `url('/user/manage-subscription/upgrade')`. |

---

## 9. Deployment Risks

1. **Missed `/app` Occurrence Breaking Navigation or Redirects:** With 561 occurrences across 157 files, an incomplete search-and-replace could leave a sidebar link, permission mapping, or payment callback pointing to `/app/...`. Mitigated by adding a temporary 301 redirect route `/app/{any?}` -> `/{any}` in `routes/web.php` AND verifying zero remaining `/app/` matches via automated grep + Jest + Chrome QA.
2. **Stale Git Worktree Interference:** Local repo has unrelated uncommitted features (e.g., `ProductImportQueue`, `SystemRestoreCommitDecision`). Copying the wrong files or running `git` cleanup commands could overwrite user work or fail migrations. Mitigated by never touching Git state and deploying an audited release bundle matching the 153 production schema migrations.
3. **Browser Cache Serving Old `app.js`:** `public/.htaccess` sets `ExpiresByType application/javascript "access plus 1 month"`, and Hostinger `hcdn` caches static assets. Mitigated by `app.blade.php` using `/js/app.js?t={{ time() }}` and clearing Laravel view cache (`artisan view:clear && artisan view:cache`) on deploy.
4. **Accidental Impact on `stockmate.pnextmedia.com` or `ddgbd.com`:** Mitigated by strict directory isolation (`/home/u776743488/pos_ddgbd_app` and `/home/u776743488/domains/ddgbd.com/public_html/pos`), separate database (`u776743488_pos`), and read-only `mariadb-dump --single-transaction` export from `u776743488_stockmate`.

---

## 10. Required Code & Configuration Changes (Pending Approval)

1. **Backend Route & Redirect Refactor:**
   - `routes/web.php`: Mount React SPA on `/login`, `/register`, `/forgot-password`, `/reset-password/{any?}`, `/user/{any?}`, `/admin/{any?}`, and add 301 redirect for `/app/{any?}` -> `/{any}` (preserving `/`, `/faqs`, `/terms-and-conditions`, `/privacy-policy`, `/return-policy`, payment callbacks, `/email/*`, `/demo-quick-login`). Update `route('app')` references in `SetLanguage.php:37` and `AuthController.php:414` to `/login`.
   - `app/Models/User.php:187`: Change `url('/app/reset-password/' . $token)` -> `url('/reset-password/' . $token)`.
   - `StripePaymentController.php`, `PaypalPaymentController.php`, `RazorpayPaymentController.php`, `PaystackPaymentController.php`: Change `/app/user/payment-success` and `/app/user/payment-failed` redirects to `/user/payment-success` and `/user/payment-failed`.
   - `app/Http/Controllers/API/StoreDashboardController.php`: Change fallback button URLs from `/app/user/products` and `/app/user/pos` to `/user/products` and `/user/pos`.
   - `resources/views/web/layouts/header.blade.php`, `home.blade.php`, `email-verify.blade.php`: Replace `route('app') . '/...'` with `url('/login')`, `url('/register')`, `url('/user/manage-subscription/upgrade')`.
2. **Frontend React SPA Refactor & Rebuild:**
   - `resources/pos/src/App.js`, `AdminApp.js`, `SuperAdminApp.js`, `ProtectedRoute.js`: Remove `/app` prefix from all `<Route path=...>` and `<Navigate to=...>`; route fallback `*` and unauthenticated redirects to `/login`.
   - `resources/pos/src/config/axiosInterceptor.js:17,46`: Change `environment.URL + '/app/login'` -> `environment.URL + '/login'`.
   - `resources/pos/src/constants/index.js` (`permissionMappings`), `resources/pos/src/config/asideConfig.js`, `resources/pos/src/store/action/authAction.js`, `resources/pos/src/shared/sharedMethod.js`, `resources/pos/src/utils/useResponsiveLimit.js`, and all remaining `/app/` path strings in `resources/pos/src/components/*`, `store/action/*`, `frontend/*`, and `__tests__/*`: Replace `/app/` with `/`.
   - Update affected Jest tests and run full Jest + PHPUnit verification, then compile production bundle via `npm run prod`.
3. **Target Production `.env` (`/home/u776743488/pos_ddgbd_app/.env`):**
   - `APP_ENV=production`, `APP_DEBUG=false`, fresh `APP_KEY`
   - `APP_URL=https://pos.ddgbd.com`
   - `PUBLIC_PATH=/home/u776743488/domains/ddgbd.com/public_html/pos`
   - `DB_HOST=localhost`, `DB_PORT=3306`, `DB_DATABASE=u776743488_pos`, plus credentials from `db_info.txt`
   - `SANCTUM_STATEFUL_DOMAINS=pos.ddgbd.com`, `SESSION_SECURE_COOKIE=true`, `SESSION_COOKIE=stockmate_pos_ddgbd_session`
   - `QUEUE_CONNECTION=database`, `FILESYSTEM_DISK=public`, `MEDIA_DISK=public`, `UPGRADE_MODE=false`, `DEMO_QUICK_LOGIN_ENABLED=false` (subject to user preference)

---

## 11. Detailed Migration Procedure (Execution Blueprint After Approval)

1. **Pre-Flight Backup:** Archive existing `/home/u776743488/domains/ddgbd.com/public_html/pos/default.php` to `/home/u776743488/stockmate_backups/pre_pos_ddgbd_migration_<timestamp>/` and take a fresh read-only dump of `u776743488_stockmate` (`chmod 600`).
2. **Database Clone & URL Sanitization:** Import the dump into `u776743488_pos` on `localhost`; verify 96 tables, `utf8mb4_unicode_ci`, and identical row counts; update the 3 `stockmate.pnextmedia.com` URLs in `settings` and `sadmin_settings` to `https://pos.ddgbd.com` (and optionally set `show_landing_page = 0` if `/` should auto-redirect to `/login`).
3. **Code Refactor, Test & Asset Build (Local):** Apply `/app` route removal, run Jest + PHPUnit suites, run `npm run prod`, verify zero `/app/` remnants.
4. **Deploy Application Root (`/home/u776743488/pos_ddgbd_app`):** Upload approved backend/frontend files (excluding `.env`, `.git`, local scratch/docs, and `2026_11_27_000000_create_system_restore_commit_decisions_table.php`), run `composer install --no-dev --optimize-autoloader --no-scripts && /opt/alt/php83/usr/bin/php artisan package:discover`, create independent `.env`, run `php artisan key:generate --force`, set `storage/` & `bootstrap/cache/` to `775`.
5. **Deploy Public Webroot (`/home/u776743488/domains/ddgbd.com/public_html/pos`):** Remove `default.php`, copy `public/` assets + compiled `js/app.js` + `mix-manifest.json` + `.htaccess`, copy `22 MB` `uploads/` from `public_html/stockmate/uploads/`, write `index.php` pointing to `/home/u776743488/pos_ddgbd_app`, create symlink `ln -sfn /home/u776743488/pos_ddgbd_app/storage/app/public /home/u776743488/domains/ddgbd.com/public_html/pos/storage`.
6. **Laravel Cache & Verification:** Run `config:cache`, `route:cache`, `view:cache`, `migrate:status` (confirm 153 Ran / 0 Pending), and configure hPanel Cron for `pos_ddgbd_app/artisan schedule:run`.

---

## 12. Rollback Procedure

- **Webroot & Application Rollback:** Remove `/home/u776743488/domains/ddgbd.com/public_html/pos/*`, restore `default.php` from `/home/u776743488/stockmate_backups/pre_pos_ddgbd_migration_<timestamp>/`, and move `/home/u776743488/pos_ddgbd_app` aside.
- **Database Rollback:** `u776743488_stockmate` is never altered; if `u776743488_pos` needs reset, re-import from the pre-migration verified dump.
- **Zero Impact Guarantee:** `stockmate.pnextmedia.com`, `pnextmedia.com`, and `ddgbd.com` root files remain completely untouched throughout.

---

## 13. Post-Deployment QA Checklist

- [ ] `https://pos.ddgbd.com/login` loads over HTTPS (`HTTP 200`), zero console errors, new `js/app.js` served (`HTTP 200`).
- [ ] Direct browser refresh on `/login`, `/user/dashboard`, `/user/pos`, `/user/sales`, and `/admin/dashboard` renders SPA (`HTTP 200`, no 404).
- [ ] Legacy `/app/login` cleanly redirects (301) to `/login`.
- [ ] Store Admin login succeeds; Store Switcher shows all 7 stores; Dashboard loads `api/dashboard-store-config` (`HTTP 200`) with zero redirect loops.
- [ ] Sales Action Dropdown works on desktop & mobile at `/user/sales`.
- [ ] Product images (`uploads/main_product`, `uploads/northstar`, `uploads/freshmart`), `app_logo`, `store_logo`, and `click_audio` load from `https://pos.ddgbd.com/...` (`HTTP 200`).
- [ ] Security probes: `/.env` (`403`), `/composer.json` (`403`), `/storage/logs/laravel.log` (`403`), `/upgrade/database` (`UPGRADE_MODE=false` blocked).
- [ ] `https://stockmate.pnextmedia.com`, `https://pnextmedia.com`, and `https://ddgbd.com` remain unaffected (`HTTP 200`).
- [ ] `pos_ddgbd_app/storage/logs/laravel.log` has zero runtime exceptions.
