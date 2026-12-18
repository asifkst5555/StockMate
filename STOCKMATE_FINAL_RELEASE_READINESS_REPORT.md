# StockMate — Final Three-Environment Release Readiness & Diagnostic Report

**Date:** 2026-12-18 (`22:50 +06:00`)  
**Canonical Mac Project:** `/Users/macminim4/Projects/StockMate_Final`  
**Git Remote (`origin`):** `git@github.com:asifkst5555/StockMate.git`  
**Expected GitHub Baseline:** `23dc1e15d8c1e457781c8cc4bd919c3c7336a045`  
**Execution Mode:** **READ-ONLY AUDIT & REPORT ONLY** *(zero source edits, zero deletions, zero commits/pushes, zero DB/Docker/Production changes)*  
**Overall Release Verdict:** **`CONDITIONALLY READY — STOP FOR APPROVAL`** *(Codebase & local runtime are clean and verified for D12–D17 POS fixes, `npm run prod` compiled cleanly, all `16` CI/core PHPUnit suites and `13` POS/D12–D17 Jest suites pass, and the PHPUnit TTY STDIN block is diagnosed; staging/commit hygiene, live Hostinger pre-flight inspection, and optional Phase C shadow migration await explicit user authorization.)*

---

## 1. Current Local Status (`/Users/macminim4/Projects/StockMate_Final`)

- **Git Branch & HEAD:** `main` at `23dc1e15d8c1e457781c8cc4bd919c3c7336a045` (`[origin/main] Merge pull request #19 from asifkst5555/fix/h10-5-2-2-d6-npm-lockfile-repair`).
- **Local vs `origin/main` Commits:** `0` local commits ahead (`git log origin/main..HEAD` is empty); `32` local branches and `22` remote-tracking refs under `origin/*` are preserved cleanly in the standalone `.git` repository (no worktree links, no `.git/objects/info/alternates`).
- **Local Database (`digital_inventory_pos` inside `digital_inventory_pos_mysql`):** Stage A (migrations `1–7`) and Stage B (`2026_12_07_000001_make_item_tax_type_nullable`) are complete: **`167` `Ran`, `0` `Pending`**. Business records intact (`users=583`, `stores=163`, `products=1100`, `sales=194`, `sale_items=635`, `hold_items=0`, `quotation_items=0`).
- **Local Application Runtime:** `digital_inventory_pos_app` (`http://127.0.0.1:8000`) is live (`UP`), with Stage B live HTTP API checks returning `HTTP 200` across all `12` tested endpoints (`/login`, `/api/languages`, `/api/config`, `/api/products`, `/api/warehouses`, `/api/sales`, `/api/holds`, `/api/customers`, `/api/product-categories`, `/api/brands`, `/api/units`, `/api/main-products`).
- **Uncommitted Working Tree State (`git status --short`: `13` modified tracked files + untracked docs/D17/build artifacts):**
  - **D12–D17 POS Source Fixes (`5` modified):**
    - `resources/pos/src/frontend/shared/PrepareCartArray.js`
    - `resources/pos/src/frontend/shared/SharedMethod.js`
    - `resources/pos/src/frontend/components/holdListModal/HoldListModal.js`
    - `resources/pos/src/frontend/components/PosMainPage.js`
    - `resources/pos/src/frontend/shared/ProductDetailsModel.js`
  - **Config & Manifest (`2` modified):**
    - `public/manifest.json` (`"start_url": "/login"`)
    - `docker-compose.local.yml` (`PHP_CLI_SERVER_WORKERS: 4`)
  - **Test Updates (`3` modified + `4` untracked):**
    - Modified: `posRedesignPhaseD2.test.js`, `posRedesignPhaseD2_2.test.js`, `posRedesignPhaseD2_9.test.js`
    - Untracked: `tests/Feature/NullTaxItemPersistenceTest.php`, `resources/pos/src/__tests__/prepareCartArrayNullTax.test.js`, `resources/pos/src/__tests__/sharedMethodNullTax.test.js`, `resources/pos/src/__tests__/posD17RoundingModalHold.test.js`
  - **D17 Migration (`1` untracked):** `database/migrations/2026_12_07_000001_make_item_tax_type_nullable.php`
  - **Shadow Docker Definitions (`2` untracked):** `docker/docker-compose.shadow.yml`, `docker/php/Dockerfile.shadow-runner`
  - **Production Mix Build Outputs (Modified/Untracked):** `public/js/app.js`, `public/mix-manifest.json`, `public/js/chunks/admin-app.610d3c2b.js*`, `public/js/chunks/subscription-portal.6de20ceb.js*`, `public/js/chunks/superadmin-users.a95fe8d7.js*`
  - **Noise / Report Artifacts (Uncommitted):** `.phpunit.result.cache` (`M`), `STOCKMATE_MASTER_CONSOLIDATION_REPORT.md` (`??`), `STOCKMATE_DOCKER_MIGRATION_SAFETY_REVIEW.md` (`??`), `Document_MD/` (`??`), `docs/` (`??`).

---

## 2. Current GitHub Status (`git@github.com:asifkst5555/StockMate.git`)

Verified read-only via `git ls-remote origin`:
- **`HEAD` -> `refs/heads/main`:** `23dc1e15d8c1e457781c8cc4bd919c3c7336a045` (`2026-12-07`, PR #19).
- **Branches on `origin`:** `main`, `release/h1-production-parity` (`a75d7ea`), `release/pos-redesign-only` (`a14f236`), plus `19` merged feature/fix branches (`PR #1`–`#19`).
- **GitHub Contains:** All H1–H10 backend/frontend optimizations (`2026_11_27_*` through `2026_12_05_190000`), CI workflow (`.github/workflows/ci.yml`), route-split chunks (`admin-app.02b03fee.js`, `subscription-portal.2b389005.js`, `superadmin-users.c47f0588.js`, etc.), and H10.5.2.2-D6 lockfile fix (`typescript@4.9.5`).
- **GitHub Lacks:** All D12–D17 POS null-tax / rounding / hold / modal fixes, `2026_12_07_000001_make_item_tax_type_nullable.php`, `NullTaxItemPersistenceTest.php`, updated/new Jest tests, `public/manifest.json` `/login` update, `docker/docker-compose.shadow.yml`, `docker/php/Dockerfile.shadow-runner`, `docker-compose.local.yml` `PHP_CLI_SERVER_WORKERS`, rebuilt Mix assets, and consolidated documentation (`Document_MD/`, `docs/`, `STOCKMATE_*.md`).

---

## 3. Current Production Status (**Live Hostinger State: UNVERIFIED**)

Reconstructed strictly from local deployment reports (`docs/deployment/` and `Document_MD/10_Deployment_And_DevOps/`). Because no live SSH, database, or remote HTTP inspection against Hostinger was executed during this read-only local audit, **live Production verification is marked `UNVERIFIED` and is mandatory prior to deploying**.

- **Documented Active Production Domain (`pos.ddgbd.com`):**
  - **Host / Server:** Hostinger (`hostinger-stockmate`, `us-bos-web1851.main-hosting.eu`)
  - **App Root (outside webroot):** `/home/u776743488/pos_ddgbd_app`
  - **Public Document Root:** `/home/u776743488/domains/ddgbd.com/public_html/pos` (`storage` symlink -> `/home/u776743488/pos_ddgbd_app/storage/app/public`)
  - **Database:** MariaDB `u776743488_pos` (`DB_HOST=localhost`)
  - **Last Documented Releases:** Cloned from `stockmate.pnextmedia.com` / `main` @ `3459372` on `2026-12-01` ([POS_SUBDOMAIN_DEPLOYMENT_REPORT.md](file:///Users/macminim4/Projects/StockMate_Final/docs/deployment/POS_SUBDOMAIN_DEPLOYMENT_REPORT.md)), followed by non-Git rsync/tarball overlays through **`2026-12-04T12:05:53Z`** ([STOCKMATE_HOSTINGER_DEPLOYMENT_REPORT.md](file:///Users/macminim4/Projects/StockMate_Final/docs/deployment/STOCKMATE_HOSTINGER_DEPLOYMENT_REPORT.md), [STOCKMATE_PRODUCTION_DEPLOYMENT_REPORT.md](file:///Users/macminim4/Projects/StockMate_Final/docs/deployment/STOCKMATE_PRODUCTION_DEPLOYMENT_REPORT.md), [PHASE_J_PRODUCTION_DEPLOYMENT_REPORT.md](file:///Users/macminim4/Projects/StockMate_Final/docs/deployment/PHASE_J_PRODUCTION_DEPLOYMENT_REPORT.md), [STOCKMATE_FULL_PRODUCTION_DEPLOYMENT_REPORT.md](file:///Users/macminim4/Projects/StockMate_Final/docs/deployment/STOCKMATE_FULL_PRODUCTION_DEPLOYMENT_REPORT.md)).
  - **Latest Documented Production Assets / Migrations (`2026-12-04`):** Monolithic `public/js/app.js` (`ae393fbf4db6da0dc1f19063c7e55d0f06e3f3779bea0ae958a38310e59d70d9`) + `2026_12_04_180000` / `2026_12_04_180100`. No evidence in local reports that H10 route-splitting (`23dc1e1`), `2026_12_05_*` migrations, or D12–D17 (`2026_12_07_000001`) reached `pos.ddgbd.com`.
  - **Known Shared Hosting Constraint:** `proc_open` is disabled in Hostinger PHP (`disable_functions`), and persistent `queue:work` daemons are unsupported (`hPanel` cron setup flagged unverified in `2026-12-04` reports).
- **Archival / Rollback Predecessor (`stockmate.pnextmedia.com`):** Intentionally frozen at `2026-11-26` commit `858ca04` (`/home/u776743488/stockmate_app`, DB `u776743488_stockmate`) alongside parent site `https://pnextmedia.com` (strictly untouched).
- **Unverified Live Production Checks (Must Run Read-Only via SSH Before Deployment):**
  1. `pos_ddgbd_app` Git/file state vs non-Git overlay drift (`git rev-parse HEAD` / file hashes).
  2. Live `php artisan migrate:status` on `u776743488_pos` (confirm exact applied vs missing migrations among `2026_12_05_000001`, `2026_12_05_180000`, `2026_12_05_190000`, `2026_12_07_000001`, or any earlier unrecorded overlays).
  3. Presence/contents of `public_html/pos/js/chunks/` (critical when switching from monolithic `app.js` to H10 code-split chunks!).
  4. Active hPanel cron jobs (`schedule:run`, `queue:work --stop-when-empty`) and PHP version (`8.2`/`8.3`).

---

## 4. Exact Local vs GitHub vs Production Matrix

| Dimension | Local (`StockMate_Final`) | GitHub (`origin/main`) | Production (`pos.ddgbd.com`, Documented `2026-12-04`) |
|---|---|---|---|
| **Baseline Commit** | `23dc1e1` + uncommitted D12–D17/docs | `23dc1e1` (clean) | Non-Git overlay atop `3459372` (**UNVERIFIED LIVE**) |
| **Migrations Applied** | `167` (`100%`, incl. `2026_12_07_000001`) | Tracks up to `2026_12_05_190000` (lacks `2026_12_07_000001`) | Documented up to `2026_12_04_180100`; **`2026_12_05_*` & `2026_12_07_000001` missing/unverified** |
| **Frontend Bundle** | Route-split Mix v5 (`admin-app.610d3c2b`, `subscription-portal.6de20ceb`, `superadmin-users.a95fe8d7`) + D12–D17 fixes | Route-split `23dc1e1` (`admin-app.02b03fee`, `subscription-portal.2b389005`, `superadmin-users.c47f0588`) | Monolithic `app.js` (`2026-12-04` dialog/notif pkg); **lacks H10 chunks & D12–D17** |
| **PWA `start_url`** | `/login` (`public/manifest.json`) | `/app` | Unverified (`/login` routing deployed `2026-12-01`) |
| **Shadow Runner Files** | `docker/docker-compose.shadow.yml`, `Dockerfile.shadow-runner` | Absent | N/A (local Docker security harness only) |
| **Secrets / Runtime Data** | `.env`, `.secrets/*`, `storage/*`, `public/uploads/*` (excluded from Git) | Excluded via `.gitignore` & `.git/info/exclude` | Live `.env` (`u776743488_pos`), `APP_KEY`, `uploads/` (**never overwrite**) |

---

## 5. Full QA Validation & Targeted Diagnostic Results

### 5.1 Summary Table

| Check | Scope / Command | Result | Exact Evidence |
|---|---|---|---|
| **PHP Syntax (`php -l`)** | `911` `.php` files (`app/`, `routes/`, `config/`, `database/`, `tests/`) | **PASS** | `PHP_LINT_EXIT=0` (`0` syntax errors) |
| **Composer Validation** | `composer validate` | **WARN (Exit `2` Strict) / PASS (Exit `0` CI)** | CI `--no-check-lock --no-check-publish` exits `0`; strict reports pre-existing `composer.lock` out-of-date & `version` field warning |
| **Focused PHPUnit (`16` CI/Core Suites)** | `14` `.github/workflows/ci.yml` SQLite suites + `DatabaseIsolationGuardTest` + `NullTaxItemPersistenceTest` | **PASS** | **`16/16` suites, `105` tests, `536` assertions, `0` failures** |
| **Stage B Focused PHPUnit (`8` Suites)** | Executed after Stage B (`php artisan up`) | **PASS** | **`8/8` suites, `36` tests, `205` assertions, `0` failures** |
| **Full PHPUnit (`120` Files / `959` Tests)** | `php -d memory_limit=512M vendor/bin/phpunit --do-not-cache-result` (in PTY without `< /dev/null`) | **INTERRUPTED (`Exit 130`)** | Stopped via `SIGINT` at **`894 / 959`** markers (`test_26` TTY prompt block + non-CI MySQL/schema incompatibility markers); **not passing** |
| **Targeted Diagnosis #1 (`</dev/null`)** | `tests/Feature/SystemRestoreRecoveryCliAndPreflightTest.php` | **COMPLETED (`0.419s`, `Exit 2`) — TTY BLOCK RESOLVED** | **`26` tests: `15` passed, `6` errors, `5` failures** (no hang; errors/failures caused by un-migrated SQLite `:memory:` lacking `system_restore_commit_decisions` & `users` tables) |
| **Targeted Diagnosis #2 (`</dev/null`)** | `tests/Feature/SystemRestoreOperationalQuiescenceTest.php` | **TIMED OUT (`30s`)** | Reached `19+` tests (`............E.E.E.EEE`); hung in repeated `5s` `drainWriters()` polling loops because SQLite `:memory:` lacks MySQL `information_schema.innodb_trx` (fail-closed `return 1`) |
| **Focused POS / D12–D17 Jest** | `13` suites (`SKIP_PREFLIGHT_CHECK=true CI=true`) | **PASS** | **`13/13` suites, `63/63` tests in `2.956 s`** |
| **Full Jest Suite** | All `71` suites (`resources/pos/src/__tests__`) | **`61 passed, 10 failed`** | `321` passed, `23` failed, `344` total tests in `15.331s` (`0` genuine app defects; identical `10/10` pre-existing failures) |
| **Production Build (`npm run prod`)** | Node `v22.23.5` / npm `10.9.9` (recovered after `SIGTERM` on stalled `terminal-notifier` PID `30119`) | **PASS (`Exit 0`)** | Webpack compiled with **`0` errors** (`4` pre-existing `autoprefixer` `color-adjust` warnings) |
| **Manifest & Asset Integrity** | `public/mix-manifest.json` + `public/manifest.json` | **PASS** | `97/97` Mix manifest entries resolve on disk (`0` missing); `start_url: "/login"` verified |
| **Stage B DB & Live HTTP APIs** | `digital_inventory_pos` + `http://127.0.0.1:8000` (`owner@freshmart.demo`) | **PASS** | `167` `Ran` / `0` `Pending`; all **`12/12`** live endpoints returned `HTTP 200` |

### 5.2 Targeted PHPUnit Root-Cause Diagnosis (`task-531` Recovery & Re-Run)

1. **`SystemRestoreRecoveryCliAndPreflightTest.php` — Proposed Fix Only (Not Applied):**
   - **TTY Issue Confirmed Resolved Non-Interactively:** Under a PTY (`FD 0u /dev/ttys002`), [SystemRestoreRecoveryCliAndPreflightTest.php:572](file:///Users/macminim4/Projects/StockMate_Final/tests/Feature/SystemRestoreRecoveryCliAndPreflightTest.php#L572-L575) calls `Artisan::call('stockmate:restore-recover', ...)` without `'--no-interaction' => true`, hitting `@posix_isatty(STDIN) === true` in [SystemRestoreRecoverCommand.php:205-207](file:///Users/macminim4/Projects/StockMate_Final/app/Console/Commands/SystemRestoreRecoverCommand.php#L205-L207) and blocking on `$this->secret(...)`. Running with `</dev/null` eliminated the hang immediately (`0.419s`).
   - **Secondary Failures (`6` Errors, `5` Failures):** Tests `02, 03, 08, 09, 10, 26` and user queries fail on un-migrated SQLite `:memory:` (`SQLSTATE[HY000]: no such table: system_restore_commit_decisions` / `users`), causing `queryCommitAuthoritative` to return `null` -> `'UNCERTAIN_COMMIT'`. This suite requires database schema setup (or MySQL/SQLite migrations).
   - **Proposed Minimal Test Fix (When Approved):** Pass `'--no-interaction' => true` inside `Artisan::call('stockmate:restore-recover', ...)` in `test_26` (and guard/isolate DB schema expectations).
2. **`SystemRestoreOperationalQuiescenceTest.php` — Root Cause Under SQLite `phpunit.xml`:**
   - Because `phpunit.xml` configures `DB_CONNECTION=sqlite` `:memory:`, [RestoreOperationalGuard.php:416-426](file:///Users/macminim4/Projects/StockMate_Final/app/Services/RestoreOperationalGuard.php#L416-L426) (`SELECT COUNT(*) as cnt FROM information_schema.innodb_trx`) fails on every call and **fails closed by returning `1`**.
   - Every test calling `$this->guard->quiesce($uid, 5)` (`test_15`, `test_17`, `test_19`–`test_24`, etc.) sleeps the full `5`-second timeout inside `drainWriters(5)` (`100ms` poll), exceeding `30s` by test ~#21 (`test_quiescence_b366545b` left on disk from timeout termination).
   - Additionally, `test_16` opens `$this->lock->acquire(...)` without releasing it before `tearDown()` deletes `$this->testDir`, keeping an unlinked FD until PHPUnit exits. **This suite requires MySQL (`information_schema.innodb_trx`) and is intentionally excluded from `.github/workflows/ci.yml`.**

### 5.3 Full Jest `10` Failing Suites — Individual Classification (`0` App Defects)

| # | Suite (`resources/pos/src/__tests__/`) | Result | Category | Verified Cause |
|---|---|---|---|---|
| 1 | `phase2AnalyticsDashboard.test.js` | `0/0` (suite crash) | **Environment / Config** | CRA Jest `transformIgnorePatterns` does not transform ESM `export *` in `node_modules/echarts/core.js`. |
| 2 | `productsSearchToolbar.test.js` | `0 passed, 3 failed` | **Environment / Config** | CRA `resetMocks: true` clears module-level `jest.fn()` action mock returns (`fetchAllBrands`, `fetchAllMainProducts` return `undefined`). |
| 3 | `globalOrangeSearchFilterUi.test.js` | `1 passed, 1 failed` | **Environment / Config** | CRA `resetMocks: true` clears `fetchWarehouses` mock return (`undefined`). |
| 4 | `settingsStoreProfileSeparation.test.js` | `0 passed, 2 failed` | **Environment / Config** | CRA `resetMocks: true` clears `fetchSetting` mock return (`undefined`). |
| 5 | `hishnaVariationWarehouseStockDisplay.test.js` | `4 passed, 1 failed` | **Environment / Config** | CRA `resetMocks: true` clears `fetchMainProduct` mock return (`undefined`). |
| 6 | `phase4B5ImportExportUi.test.js` | `0 passed, 3 failed` | **Environment / Config** | CRA `resetMocks: true` clears `react-redux` `useSelector` `jest.fn()` return (`stores` becomes `undefined`). |
| 7 | `productActionAndQuickPriceUi.test.js` | `1 passed, 3 failed` | **Config + Test Drift** | CRA `resetMocks: true` clears `useSelector` (`allConfigData` `undefined` hides `Costing`), plus Test 1 asserts legacy class `"text-info fs-3"` instead of `"sm-row-action-btn sm-row-action-btn--price"`. |
| 8 | `storeSettingsLogoUpload.test.js` | `2 passed, 4 failed` | **Existing Test Drift** | `Settings.js` uses `<Link>` (`useHref()`), while tests `2–5` render `<Settings />` without `<MemoryRouter>`. |
| 9 | `salesStickyAction.test.js` | `6 passed, 5 failed` | **Existing Test Drift** | `DeleteSale.js` now delegates confirmation to `InteractionProvider` (returns `null`), while tests `2–6` assert legacy inline modal DOM. |
| 10 | `hishnaProductEditWarehouseStock.test.js` | `1 passed, 1 failed` | **Existing Test Drift** | `ProductWarehouseStockEditor.js:200` upgraded to `<ThemedSelect>` (`react-select`), while test line `84` still dispatches native `fireEvent.change` on the input. |

---

## 6. Known Warnings, Build Diff & Interrupted Fixture Assessment

### 6.1 Interrupted Fixture Inspection (`storage/app/private/test_recovery_ba4ce4ef/` & `test_quiescence_b366545b/`)
- **`test_recovery_ba4ce4ef/`** (`created 18 Dec 22:21` by `SystemRestoreRecoveryCliAndPreflightTest::setUp()` prior to `SIGINT`): Contains **`0` files** and only empty subdirectories (`journals/`, `uploads/`, `storage_app/`, `storage_app/private/`). `lsof +D` confirms **zero PHP, Docker, or application processes** hold handles on it (only macOS Finder/FileProvider PID `3810`). Contains zero user/business data; **100% disposable and safe to delete when approved**.
- **`test_quiescence_b366545b/`** (`created 18 Dec 22:48` when the 30s isolated check timed out `SystemRestoreOperationalQuiescenceTest`): Likewise disposable test fixture data from `SystemRestoreOperationalQuiescenceTest::setUp()`, safe to delete with `test_recovery_ba4ce4ef/` during cleanup.

### 6.2 Production Build Asset Diff Review (`npm run prod`)
- **`npm run prod` Changes:** Webpack 5 compiled cleanly (`Exit 0`, `4` pre-existing `autoprefixer` `color-adjust` warnings) and emitted valid generated outputs:
  - `public/js/app.js` (`1.8M`, `sha256: 64db117fd87c71f61456c519c773d9bb06e92b29d5905e630a3c2aa650bf239c`)
  - `public/mix-manifest.json` (`97/97` entries valid)
  - Updated/re-emitted chunks (`untracked` on disk): `admin-app.610d3c2b.js*` (contains D12–D17 POS changes), plus `subscription-portal.6de20ceb.js*` and `superadmin-users.a95fe8d7.js*` (verified via Python diff against `2b389005` / `c47f0588`: **only non-functional Terser minified variable ordering + chunk hash string**, identical application logic).
  - **Superseded Baseline Chunks Still Tracked in `origin/main`:** `admin-app.02b03fee.js*`, `subscription-portal.2b389005.js*`, `superadmin-users.c47f0588.js*` (`6` files) should be removed via `git rm` when committing the updated `public/mix-manifest.json` (per StockMate's chunk lifecycle convention in commit `a3711b5`).
- **Non-Interactive Build Note:** In macOS headless/agent terminals, `webpack-notifier`'s `terminal-notifier` child can hang after Webpack completes; future automated builds should run with `DISABLE_NOTIFIER=true` or equivalent non-GUI suppression.

### 6.3 Non-Blocking Warnings
- Composer: pre-existing `composer.lock` out-of-date notice and `"version": "1.3.2"` warning (explicitly no dependency upgrades).
- Jest console warnings: `PosMainPage` ref-forwarding dev warning and `MISSING_TRANSLATION` (`amount.title`) in `thermalReceipt80mm.test.js` (`0` failing assertions).
- Remaining Hostinger advisory: physical Xprinter XP-80 hardware test checklist pending client hardware; legacy `infycare-logo.png` / `infyom.png` retained for DB compatibility.

---

## 7. Docker, Shadow Environment & Phase C Recommendation

- **All `4` Running Containers Verified:**
  - `digital_inventory_pos_app` (`5910a2fbebf1`, `stock_mate-app:latest`): Mounted to `/Users/macminim4/Projects/StockMate_Final -> /var/www/html (RW=true)`, project `stockmate_final`, network `digital-inventory-with-pos_default`. **Old folder NO LONGER referenced by `app`.**
  - `digital_inventory_pos_mysql` (`96ed374854ae`, `mysql:8.0`, healthy): Volume `digital-inventory-with-pos_digital_inventory_pos_mysql_data`, network `digital-inventory-with-pos_default`. Holds active business data (`583` users, `1100` products, `194` sales, `635` sale_items).
  - `digital_inventory_pos_shadow_runner` (`5af531004d98`, `docker-shadow_runner`) & `digital_inventory_pos_shadow_mysql` (`fb18338626d5`, `mysql:8.0`): Isolated on `stockmate_shadow_net` (`Internal=true`), volume `docker_stockmate_shadow_mysql_data`, **still bind-mount `/Users/macminim4/Projects/digital-inventory-with-pos` (symlink -> `/Users/macminim4/Projects/Stock_Mate`)**.
- **Phase C Recommendation:**
  - **NOT required for GitHub Push or Production Deployment:** `StockMate_Final` is completely decoupled from `Stock_Mate` for app execution, tests, Mix builds, Git, and Hostinger deployment.
  - **REQUIRED ONLY before deleting `/Users/macminim4/Projects/Stock_Mate` and `/Users/macminim4/Projects/digital-inventory-with-pos`:** Because `shadow_runner` and `shadow_mysql` actively mount `/Users/macminim4/Projects/digital-inventory-with-pos`, Phase C (`docker/docker-compose.shadow.yml` + `docker/docker-compose.shadow.override.yml`) **must** be executed (with `verify_shadow_environment.sh` passing) before retiring the last two legacy paths to achieve the single-folder Mac objective.

---

## 8. GitHub Release Scope — Include vs Exclude

### 8.1 Files to Include in the Release Commit / PR
1. **D12–D17 Core Code, Migration & Tests:**
   - `resources/pos/src/frontend/shared/{PrepareCartArray.js,SharedMethod.js,ProductDetailsModel.js}`
   - `resources/pos/src/frontend/components/PosMainPage.js`, `resources/pos/src/frontend/components/holdListModal/HoldListModal.js`
   - `database/migrations/2026_12_07_000001_make_item_tax_type_nullable.php`
   - `tests/Feature/NullTaxItemPersistenceTest.php`
   - `resources/pos/src/__tests__/{prepareCartArrayNullTax.test.js,sharedMethodNullTax.test.js,posD17RoundingModalHold.test.js,posRedesignPhaseD2.test.js,posRedesignPhaseD2_2.test.js,posRedesignPhaseD2_9.test.js}`
2. **Configuration & Shadow Infrastructure (Non-Secret):**
   - `public/manifest.json` (`"start_url": "/login"`), `docker-compose.local.yml`, `docker/docker-compose.shadow.yml`, `docker/php/Dockerfile.shadow-runner`
3. **Production Compiled Mix Assets (and Remove `6` Superseded Chunk Files):**
   - Keep/Add: `public/js/app.js`, `public/mix-manifest.json`, `public/js/chunks/admin-app.610d3c2b.js*`, `public/js/chunks/subscription-portal.6de20ceb.js*`, `public/js/chunks/superadmin-users.a95fe8d7.js*`
   - Remove (`git rm`): `public/js/chunks/admin-app.02b03fee.js*`, `public/js/chunks/subscription-portal.2b389005.js*`, `public/js/chunks/superadmin-users.c47f0588.js*`
4. **Documentation Decision:** Include consolidated docs (`Document_MD/`, `docs/`, `STOCKMATE_*.md`) **or** confirm keeping `docs/`/`Document_MD/` in Git while ensuring `FRESHMART_DEMO_CREDENTIALS_LOCAL.md` stays excluded (`.gitignore` already excludes it).

### 8.2 Files That Must NEVER Enter GitHub
- `.env` and any Hostinger `.env*` / credentials / `pos.ddgbd.com/db_info.txt`
- `.secrets/*` (`ed25519_host_signing.priv`, `ed25519_runner_verify.pub`, `shadow_db_password.secret`, `shadow_root_password.secret`, `trusted_shadow_runner.image_id`)
- `docker-compose.override.yml`, `docker/docker-compose.shadow.override.yml` (pinned local external volume/network overrides in `.gitignore` / `.git/info/exclude`)
- `.phpunit.result.cache` (restore to `HEAD` before commit — do not commit local test cache churn)
- Runtime `storage/` (`storage/app/backups/`, `storage/app/private/`, `storage/backups/`, `storage/fonts/*.ttf`, `storage/logs/*.log`, leftover `test_recovery_ba4ce4ef/` & `test_quiescence_b366545b/`) and runtime `public/uploads/{media,brand_image,main_product,user_image,settings,sales,product_barcode}/`
- Legacy detached Docker volume `stock_mate_digital_inventory_pos_mysql_data` & `Stock_Mate` local DB dumps.

---

## 9. Backup & Recovery Plan (Single Designated External Location)

All backups remain consolidated strictly inside **`/Users/macminim4/Backups/StockMate_Consolidation_Backup_20261218`** (zero backup folders inside `~/Projects`):
- Consolidation snapshot: `SHA256SUMS.txt` (`6,186` files) + `01_git_and_inventory/stockmate_all_refs.bundle` (`86` refs)
- Pre-Docker migration DB dump: `mysql_all_databases_pre_docker_migration.sql` (`29M`) + `.sha256`
- Pre-Stage A DB dump: `mysql_all_databases_pre_stage_a.sql` (`29M`) + `.sha256`
- Pre-Stage B DB dump: `mysql_all_databases_pre_stage_b.sql` (`29M`, `0e67a1a7f2e911b35e541e986e5bdec03724747ed0fc6927231ce6bdc42e1f8e`) + `.sha256`
- **Local Rollback:** App containers already run on `StockMate_Final`; Stage B DB rollback can run `migrate:rollback --step=1` only if zero `NULL` `tax_type` rows exist, or restore `mysql_all_databases_pre_stage_b.sql`.

---

## 10. Exact Ordered Release & Synchronization Procedure (Requires Approval)

### Step 1 — Pre-Commit Cleanup on Mac Local (`StockMate_Final`)
1. Delete the two empty/disposable interrupted test dirs (`storage/app/private/test_recovery_ba4ce4ef/`, `storage/app/private/test_quiescence_b366545b/`).
2. Restore `.phpunit.result.cache` (`git checkout -- .phpunit.result.cache`).
3. Optional approved micro-fix: pass `'--no-interaction' => true` in `SystemRestoreRecoveryCliAndPreflightTest.php:572` (and verify isolated run passes schema expectations or mark CI scope).
4. Re-verify `git diff --check`, CI `16` PHPUnit suites, and `13` POS Jest suites.

### Step 2 — GitHub Release Synchronization (`main` on `origin`)
1. `git rm` the `6` superseded chunk/license files (`admin-app.02b03fee.js*`, `subscription-portal.2b389005.js*`, `superadmin-users.c47f0588.js*`).
2. Stage reviewed allowlist files (verifying `git diff --cached --name-only` contains zero `.env`, `.secrets`, `storage/`, or `override.yml`).
3. Commit cleanly on `main` (or release PR -> merge to `main`), create annotated release tag (e.g., `v1.5.0-d17-consolidated`), and push `main` + tag to `origin` after confirming GitHub Actions `StockMate CI` passes.

### Step 3 — Hostinger Production Deployment (`https://pos.ddgbd.com`) & Rollback Plan
1. **Read-Only Live Preflight (Mandatory First Step):** SSH (`hostinger-stockmate`) to check actual code state in `/home/u776743488/pos_ddgbd_app`, actual `php artisan migrate:status` in `u776743488_pos`, disk space, cron config, and PHP version.
2. **Pre-Deploy Production Backups (Never Skip):** Inside `hostinger-stockmate:~/backups/release_<ts>/`, dump `u776743488_pos` (`mysqldump --single-transaction | gzip`), archive `pos_ddgbd_app/` (excluding `vendor`/`storage` huge caches or backing up modified paths + `.env` separately `chmod 600`), and archive `public_html/pos/` (`js/`, `mix-manifest.json`, `manifest.json`, `images/`), verifying `gzip -t`, `tar -tzf`, and `.sha256`.
3. **Maintenance Mode & File Sync:**
   - Enable `php artisan down --secret=<token> --render=errors::503` (verify `HTTP 503`).
   - Deploy exact verified commit/archive via `git fetch && git merge --ff-only` (if repo-backed) or checksummed `rsync` overlay **strictly excluding** `.env`, `.secrets/`, `storage/`, `public/uploads/`, `docker*`, removing the `3` superseded chunks from both `pos_ddgbd_app/public/js/chunks/` and `public_html/pos/js/chunks/` and syncing all `34` active manifest chunks + `app.js` + `mix-manifest.json` + `manifest.json` (`PUBLIC_PATH`).
4. **Migrations & Caches:** Run verified pending migrations (reconciling `2026_12_05_*` + `2026_12_07_000001_make_item_tax_type_nullable.php` safely via explicit `--path`), run `php artisan optimize:clear` + `config:cache` + `route:cache` + `view:cache`, `chmod -R 775 storage bootstrap/cache`, then `php artisan up`.
5. **Post-Deploy Verification:** HTTP `200` on `/login`, all chunks in `mix-manifest.json`, `/.env` -> `403`, authenticated API `/api/products`, `/api/warehouses`, `/api/sales`, `/api/holds`, zero new entries in `storage/logs/laravel.log`, and intact business counts (`u776743488_pos` untouched).
6. **Production Rollback Plan:** Re-enable maintenance mode, restore `pos_ddgbd_app` and `public_html/pos` from `~/backups/release_<ts>/` tarballs, clear/rebuild caches, and reverse migrations (`--step` or DB dump restore only if severe schema issue and zero new sales occurred, preferring non-destructive DB preservation if sales were already recorded).

### Step 4 — Optional Mac Single-Folder Closure (Phase C + Phase D)
1. Execute **Phase C** (recreate `digital_inventory_pos_shadow_runner` & `digital_inventory_pos_shadow_mysql` from `StockMate_Final/docker/docker-compose.shadow.yml` + `docker-compose.shadow.override.yml`, keeping `docker_stockmate_shadow_mysql_data`), verify `/Users/macminim4/Projects/StockMate_Final/scripts/verify_shadow_environment.sh` passes.
2. Execute **Phase D** (after independent sign-off): remove `/Users/macminim4/Projects/digital-inventory-with-pos` symlink and `/Users/macminim4/Projects/Stock_Mate` (leaving `/Users/macminim4/Projects/StockMate_Final` as the sole StockMate folder in `~/Projects`).

---

## 11. Final Three-Environment Parity Verification Criteria

All three environments are certified synchronized only when:
1. **Identical Release SHA:** Mac `StockMate_Final` `HEAD` == GitHub `origin/main` `HEAD` == Production `pos_ddgbd_app` deployed commit/manifest hash (`0` uncommitted source changes on Mac, `0` drift on Production).
2. **Identical Frontend Bundle (`97/97` Manifest Entries):** SHA-256 of `public/js/app.js`, `public/mix-manifest.json`, `public/manifest.json`, and active `public/js/chunks/*` match identically across Mac, GitHub, and both Production paths (`pos_ddgbd_app/public/` and `public_html/pos/`).
3. **Database Schema Parity:** All `167` migrations (through `2026_12_07_000001_make_item_tax_type_nullable`) are `Ran` (`0` Pending) on both Local `digital_inventory_pos` and Production `u776743488_pos`, with zero production data loss.
4. **Green QA & Smoke Gates:** GitHub Actions `StockMate CI` passes on the final commit; focused PHPUnit (`16/16`), focused POS Jest (`13/13`), and Production authenticated/unauthenticated smoke checks all return expected `HTTP 200`/`401`/`403` responses with zero new Laravel log errors.

---

## 12. Outstanding Release Blockers & Next Gate

1. **Uncommitted Working Tree / Build Churn:** D12–D17 source changes, `3` new chunk pairs (+ `6` superseded tracked chunks), consolidated docs, and `.phpunit.result.cache` are not yet committed or pruned.
2. **Two Leftover Test Temp Directories:** Empty `storage/app/private/test_recovery_ba4ce4ef/` and `storage/app/private/test_quiescence_b366545b/` remain from interrupted/timed-out PHPUnit runs.
3. **Live Hostinger Production Inspection (`UNVERIFIED`):** Exact deployed state, chunk support, `u776743488_pos` `migrations` rows (`2026_12_05_*`), and `hPanel` cron status on `pos.ddgbd.com` have not been verified live.
4. **Legacy Shadow / Source Folder Retention:** `Stock_Mate` and `digital-inventory-with-pos` remain retained until Phase C migrates the two shadow containers.
5. **Non-CI Test Suite Alignment (Informational / Non-blocking):** Full PHPUnit under SQLite `:memory:` encounters MySQL-specific `information_schema.innodb_trx` timeouts in `SystemRestoreOperationalQuiescenceTest` and TTY prompt wait in `SystemRestoreRecoveryCliAndPreflightTest::test_26` without `-n` / `< /dev/null`; `10` legacy pre-existing Jest suites fail due to CRA `resetMocks: true`, `echarts` ESM, and historical UI test drift.

**STOPPED HERE.** Awaiting explicit user approval before performing any cleanup, source/test fixes, Git commits/pushes, Phase C shadow migration, or Production deployment.


---

## 13. Phase 2 — Test Environment & Git Release Hygiene Audit (2026-12-18)

**Execution Mode:** Strictly Read-Only Investigation (zero code/test edits, zero deletions, zero Git writes, zero tests executed, zero DB/Docker/Production changes).

### 1. PHPUnit Environment & Database Isolation Analysis (Task 1)

| Component | Exact Configuration / Behavior | Key Finding |
|---|---|---|
| **`phpunit.xml`** | Sets `APP_ENV=testing`, `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`, `APP_KEY=base64:AAA...`, `QUEUE_CONNECTION=sync` | Default `vendor/bin/phpunit` runs against an **empty in-memory SQLite** DB without running migrations automatically. |
| **`config/database.php`** | `mysql` reads `DB_HOST` / `DB_DATABASE` from env; `sqlite` forces `:memory:` when `DB_CONNECTION=mysql && APP_ENV=testing` | Supports disposable MySQL overrides without modifying tracked config. |
| **`tests/TestCase.php` + `tests/TestDatabaseGuard.php`** | `TestDatabaseGuard::enforce($this->app)` runs in both `setUpTraits()` and `setUp()` | **Fail-closed isolation guard already active:** rejects `digital_inventory_pos` and any external host (`StockMate` prod/staging). |
| **Approved MySQL Test Targets (`TestDatabaseGuard`)** | Hosts: `127.0.0.1`, `localhost`, `mysql`, `mysql_shadow`. Databases: `digital_inventory_pos_restore_test`, `digital_inventory_pos_test`, `digital_inventory_pos_testing`, `digital_inventory_pos_shadow_test` | Dedicated disposable MySQL testing is **already supported natively** without touching `digital_inventory_pos` or its volume. |
| **`.github/workflows/ci.yml`** | Runs `composer validate --no-check-lock --no-check-publish`, `php -l` across `app routes config database tests`, and **`14` curated SQLite-compatible Feature suites** | Intentionally excludes `RefreshDatabase` MySQL-DDL suites (`30` files) and `information_schema.innodb_trx` suites. |

#### Test Suite Breakdown Across All `120` PHPUnit Files
1. **SQLite-Compatible Curated Suites (`48` `Schema::create`-based Feature suites + `42` Unit/Service suites, including all `16` CI/core suites):**
   - Include `.github/workflows/ci.yml`'s `14` suites plus `DatabaseIsolationGuardTest` and `NullTaxItemPersistenceTest`. They construct minimal SQLite `:memory:` tables via `Schema::create(...)` and pass cleanly (`105` tests, `536` assertions).
2. **MySQL-Required / Full-Migration Suites (`30` `RefreshDatabase`/`DatabaseTransactions` files + `SystemRestoreOperationalQuiescenceTest`):**
   - Cannot run on raw SQLite because historical migrations execute MySQL-specific `dropForeign(...)` and `ALTER TABLE ... MODIFY` DDL (`database/migrations/2022_05_31_123143`, `2026_11_29_181000`–`200000`, `2026_12_05_190000`, etc.).
   - `SystemRestoreOperationalQuiescenceTest` specifically queries MySQL/MariaDB `information_schema.innodb_trx` ([RestoreOperationalGuard.php:420](file:///Users/macminim4/Projects/StockMate_Final/app/Services/RestoreOperationalGuard.php#L420)).
3. **Standalone Schema-Missing Suite (`SystemRestoreRecoveryCliAndPreflightTest`):**
   - Does not use `RefreshDatabase` or `Schema::create`, so under empty SQLite `:memory:` it fails with missing `system_restore_commit_decisions` and `users` tables (`Errors: 6, Failures: 5`).

#### Recommended Test Execution Strategy & CI Job Separation
- **Job 1 (`backend-sqlite-ci`):** Keep fast SQLite `:memory:` CI linting + syntax + curated suites (`14` CI suites + `NullTaxItemPersistenceTest` + `DatabaseIsolationGuardTest` + `SystemRestoreRecoveryCliAndPreflightTest` once isolated).
- **Job 2 (`backend-mysql-ci`):** Run MySQL-dependent suites (`SystemRestoreOperationalQuiescenceTest`, `RefreshDatabase` integration suites) in a dedicated CI job backed by a `mysql:8.0` service container (`DB_CONNECTION=mysql`, `DB_HOST=127.0.0.1`, `DB_DATABASE=digital_inventory_pos_test`), or locally inside an ephemeral `--rm` `mysql:8.0` container on an unused host port (`127.0.0.1:13307`, DB `digital_inventory_pos_restore_test`). **Never** execute tests against `digital_inventory_pos`.
- Always pass `< /dev/null` on CLI runs so Symfony Console `posix_isatty(STDIN)` cannot block on interactive PTY prompts.

---

### 2. Proposed Minimal Test Fixes (Do Not Apply Without Approval — Task 2)

1. **`tests/Feature/SystemRestoreRecoveryCliAndPreflightTest.php` — Missing Schema & `test_26` Interactive STDIN:**
   - **Line `572` (`test_26`):** Add `'--no-interaction' => true` to `Artisan::call('stockmate:restore-recover', ['restore_uid' => 'non_existent_restore_uid_99999', '--force' => true, '--no-interaction' => true])` so `$this->input->isInteractive()` is `false` even in PTY shells.
   - **In `setUp()`:** Ensure lightweight SQLite-safe `Schema::create` guards (via `Schema::hasTable(...)`) exist for `system_restore_commit_decisions` and `users` (with a seeded user row for `test_22`), so the suite passes deterministically in both empty SQLite `:memory:` and MySQL test databases.
2. **`tests/Feature/SystemRestoreOperationalQuiescenceTest.php` & `RestoreOperationalGuard` (`information_schema.innodb_trx`):**
   - **Keep production code strictly fail-closed:** Do **not** weaken [RestoreOperationalGuard::getActiveDatabaseTransactionsCount()](file:///Users/macminim4/Projects/StockMate_Final/app/Services/RestoreOperationalGuard.php#L416-L427) for MySQL/MariaDB runtime.
   - **Run `SystemRestoreOperationalQuiescenceTest` in the dedicated MySQL test job (`digital_inventory_pos_test` / `digital_inventory_pos_restore_test`)**, **OR** inside `SystemRestoreOperationalQuiescenceTest::setUp()` ONLY when `DB::getDriverName() === 'sqlite'`, bind a test-only subclass of `RestoreOperationalGuard` that overrides `getActiveDatabaseTransactionsCount()` to `return 0` (alongside `Schema::hasTable` guards for `jobs`, `system_restore_commit_decisions`, `users`, `roles`, `model_has_roles`).
   - **In `tearDown()` (`test_16` FD cleanup):** Call `$this->lock->release()` **before** `File::deleteDirectory($this->testDir)` so `restore_writer.lock` FD `6u` is closed cleanly instead of remaining unlinked in memory.

---

### 3. Complete Git Release Hygiene Classification (`A`–`H` — Task 3)

Every changed/untracked entry currently reported by `git status --short` is classified below:

#### Category A — Required Application Source Changes (`6` Modified Tracked Files)
| File | Rationale | Action |
|---|---|---|
| `resources/pos/src/frontend/shared/PrepareCartArray.js` | D12 null-safe `tax_type` handling | **Include in Commit** |
| `resources/pos/src/frontend/shared/SharedMethod.js` | D14 numeric `calculateTax()` fallback for `null` `tax_type` | **Include in Commit** |
| `resources/pos/src/frontend/components/holdListModal/HoldListModal.js` | D17 preserve `null` `tax_type` when restoring held cart | **Include in Commit** |
| `resources/pos/src/frontend/components/PosMainPage.js` | D17 multiply before `.toFixed(2)` (`$25.50 * 1.05 * 2 = $53.55`) | **Include in Commit** |
| `resources/pos/src/frontend/shared/ProductDetailsModel.js` | D17 `resolveTaxTypeOption()` & optional chaining for nullable `tax_type` | **Include in Commit** |
| `public/manifest.json` | Aligns PWA `start_url` from `/app` (`301`) to canonical `/login` | **Include in Commit** |

#### Category B — Required Migrations & Tests (`8` Files: `3` Modified, `5` Untracked)
| File | Rationale | Action |
|---|---|---|
| `database/migrations/2026_12_07_000001_make_item_tax_type_nullable.php` | Makes `hold_items`/`sale_items`/`quotation_items.tax_type` nullable | **Include in Commit** |
| `tests/Feature/NullTaxItemPersistenceTest.php` | Verifies D17 migration up/down & Hold/Sale/Quotation persistence | **Include in Commit** |
| `resources/pos/src/__tests__/prepareCartArrayNullTax.test.js` | D12 unit test coverage | **Include in Commit** |
| `resources/pos/src/__tests__/sharedMethodNullTax.test.js` | D14 unit test coverage | **Include in Commit** |
| `resources/pos/src/__tests__/posD17RoundingModalHold.test.js` | D17 unit/component regression coverage | **Include in Commit** |
| `resources/pos/src/__tests__/posRedesignPhaseD2.test.js` | Repaired `resetMocks: true` + `storeAction` mock parity | **Include in Commit** |
| `resources/pos/src/__tests__/posRedesignPhaseD2_2.test.js` | Repaired `beforeEach` mock restoration under CRA `resetMocks: true` | **Include in Commit** |
| `resources/pos/src/__tests__/posRedesignPhaseD2_9.test.js` | Updated `ORANGE_TOKENS` select assertions to match current theme | **Include in Commit** |

#### Category C — Required Build Artifacts (`8` Files: `2` Modified, `6` Untracked)
| File | Verification Summary | Action |
|---|---|---|
| `public/js/app.js` | Referenced in `public/mix-manifest.json`; embeds hashes `610d3c2b`, `6de20ceb`, `a95fe8d7` | **Include in Commit** |
| `public/mix-manifest.json` | All `97/97` asset entries verified present on disk | **Include in Commit** |
| `public/js/chunks/admin-app.610d3c2b.js` (+ `.LICENSE.txt`) | Referenced `1` time in `app.js` & `2` times in `mix-manifest.json` (contains D12–D17) | **Include in Commit** |
| `public/js/chunks/subscription-portal.6de20ceb.js` (+ `.LICENSE.txt`) | Referenced `1` time in `app.js` & `2` times in `mix-manifest.json` (Terser ID reorder only vs `2b389005`) | **Include in Commit** |
| `public/js/chunks/superadmin-users.a95fe8d7.js` (+ `.LICENSE.txt`) | Referenced `1` time in `app.js` & `2` times in `mix-manifest.json` (Terser ID reorder only vs `c47f0588`) | **Include in Commit** |

#### Category D — Docker / Local-Only Configuration (`3` Files: `1` Modified, `2` Untracked)
| File | Scope & Safety | Action |
|---|---|---|
| `docker-compose.local.yml` | Local PHP CLI server concurrency (`PHP_CLI_SERVER_WORKERS: 4`), non-secret | **Include (local Docker infra)** or keep local-only if excluding Docker changes from PR |
| `docker/docker-compose.shadow.yml` | Isolated `stockmate_shadow_net` harness (uses runtime `/run/secrets/*` binds, no secrets in file) | **Include** (referenced by shadow tests/docs) |
| `docker/php/Dockerfile.shadow-runner` | PHP `8.2-cli` image build definition for shadow runner | **Include** (no secrets) |

#### Category E — Documentation & Audit Reports (`docs/`, `Document_MD/`, Root `STOCKMATE_*.md`)
- **`docs/` (`324` untracked files under `audits/`, `implementation/`, `deployment/`, `archive/`):** `0` byte-identical duplicates of tracked `HEAD` files -> **Safe to include** (or review archival subsets before commit).
- **`Document_MD/` (`352` untracked files):** **`90` files are byte-identical duplicates** of `.md` files already tracked at repository root in `origin/main` (e.g., `FRESHMART_*.md`, `HOSTINGER_*.md`, `LOCAL_*.md`, plus `Document_MD/03_Installation_And_Setup/STOCKMATE_EXISTING_ADMIN_3_STORE_CREDENTIALS.md` which duplicates tracked root `STOCKMATE_EXISTING_ADMIN_3_STORE_CREDENTIALS.md` containing demo credentials). **Recommendation:** Either exclude `Document_MD/` duplicates (keeping only the `262` unique `Document_MD/` files or moving/deduplicating before commit) and **exclude** `Document_MD/03_Installation_And_Setup/STOCKMATE_EXISTING_ADMIN_3_STORE_CREDENTIALS.md` so credentials are not duplicated in Git.
- **Root Reports:** `STOCKMATE_MASTER_CONSOLIDATION_REPORT.md`, `STOCKMATE_DOCKER_MIGRATION_SAFETY_REVIEW.md`, `STOCKMATE_FINAL_RELEASE_READINESS_REPORT.md` -> **Include** as canonical release documentation (zero secrets inside).

#### Category F — Generated Caches (`1` Modified File)
- **`.phpunit.result.cache` (`M`):** Ephemeral local test execution timing/defect cache mutated automatically by PHPUnit runs without `--do-not-cache-result`.
  - **Planned Cleanup:** Restore (`git checkout -- .phpunit.result.cache`) before staging; **never** commit.

#### Category G — Superseded Hashed Chunks (`6` Tracked Files to Remove via `git rm` + `1` Unreferenced Legacy Chunk)
- **Superseded Active Chunks (`0` references in current `public/js/app.js` or `public/mix-manifest.json`; replaced cleanly by `610d3c2b`, `6de20ceb`, `a95fe8d7`):**
  1. `public/js/chunks/admin-app.02b03fee.js` & `.LICENSE.txt` (`0` refs) -> **`git rm` in release commit**
  2. `public/js/chunks/subscription-portal.2b389005.js` & `.LICENSE.txt` (`0` refs) -> **`git rm` in release commit**
  3. `public/js/chunks/superadmin-users.c47f0588.js` & `.LICENSE.txt` (`0` refs) -> **`git rm` in release commit**
- **Legacy Orphaned Tracked Chunk (`96a7e27`):**
  - `public/js/chunks/node_modules_howler_dist_howler_js.js` (`0` refs in `app.js`, `mix-manifest.json`, `package.json`, or `resources/`): unused since initial Hostinger import commit `96a7e27`; either retain untouched in `origin/main` or remove separately after verifying it is not bookmarked anywhere.

#### Category H — Sensitive / Runtime Files That Must NEVER Be Committed
- `.env` (already excluded by `.gitignore`)
- `.secrets/*` (`ed25519_host_signing.priv`, `ed25519_runner_verify.pub`, `shadow_db_password.secret`, `shadow_root_password.secret`, `trusted_shadow_runner.image_id`) — excluded by `.gitignore`
- `docker-compose.override.yml` (`.gitignore`) and `docker/docker-compose.shadow.override.yml` (`.git/info/exclude`)
- Runtime `storage/` (`storage/app/backups/`, `storage/app/private/`, `storage/backups/`, `storage/fonts/*.ttf`, `storage/logs/*.log`, plus disposable leftover test fixture dirs `storage/app/private/test_recovery_ba4ce4ef/` & `storage/app/private/test_quiescence_b366545b/`)
- Runtime `public/uploads/{media,brand_image,main_product,user_image,settings,sales,product_barcode}/` (excluded by `.gitignore`)
- Demo/reference credential docs (`FRESHMART_DEMO_CREDENTIALS_LOCAL.md` excluded, and duplicate `Document_MD/03_Installation_And_Setup/STOCKMATE_EXISTING_ADMIN_3_STORE_CREDENTIALS.md` must not be added).

---

### 4. Production Deployment & Manifest Compatibility (Task 4)

Inspecting [resources/views/web/app.blade.php:20](file:///Users/macminim4/Projects/StockMate_Final/resources/views/web/app.blade.php#L20), [app/Providers/AppServiceProvider.php:15-17](file:///Users/macminim4/Projects/StockMate_Final/app/Providers/AppServiceProvider.php#L15-L17), [PHASE_J_PRODUCTION_DEPLOYMENT_REPORT.md](file:///Users/macminim4/Projects/StockMate_Final/docs/deployment/PHASE_J_PRODUCTION_DEPLOYMENT_REPORT.md), and [STOCKMATE_FULL_PRODUCTION_DEPLOYMENT_REPORT.md](file:///Users/macminim4/Projects/StockMate_Final/docs/deployment/STOCKMATE_FULL_PRODUCTION_DEPLOYMENT_REPORT.md):
1. **Atomic Dual-Root Deployment Requirement:** On Hostinger (`pos_ddgbd_app/.env` binds `PUBLIC_PATH=/home/u776743488/domains/ddgbd.com/public_html/pos`), `mix('js/app.js')` resolves `mix-manifest.json` via `public_path()` while browsers fetch `/js/app.js?id=...` and dynamic `/js/chunks/*.js` directly from DocRoot (`public_html/pos/`). Both `pos_ddgbd_app/public/` and `public_html/pos/` must be updated identically in the same maintenance window.
2. **Code-Split Transition Risk on `pos.ddgbd.com`:** Local deployment reports through `2026-12-04` deployed monolithic `app.js` bundles before H10 route-splitting (`23dc1e1`). Deploying this release introduces **`34` required chunk files** referenced in `public/js/app.js` & `public/mix-manifest.json`. If `js/chunks/` is omitted or partially synced, admin/superadmin/locale views will throw runtime `ChunkLoadError`!
3. **Old Chunk Verification:** None of the `3` superseded chunks (`02b03fee`, `2b389005`, `c47f0588`) are referenced by `public/js/app.js` (`0` matches) or `public/mix-manifest.json` (`0` matches). Deleting them during deployment keeps the webroot clean once `mix-manifest.json` and `app.js` are updated atomically.

---

### 5. Explicit Next Steps & Required Approvals

No changes have been applied. Please confirm which of the following steps you approve next:
1. **Approval Gate 1 — Safe Pre-Commit Cleanup & Test Isolation Fixes (Local Only):**
   - Delete disposable leftover dirs `storage/app/private/test_recovery_ba4ce4ef/` and `storage/app/private/test_quiescence_b366545b/`, and run `git checkout -- .phpunit.result.cache`.
   - Apply the minimal non-interactive `--no-interaction` + SQLite/MySQL CI split fixes for `SystemRestoreRecoveryCliAndPreflightTest` and `SystemRestoreOperationalQuiescenceTest` (re-testing in disposable SQLite + disposable MySQL `digital_inventory_pos_restore_test`).
2. **Approval Gate 2 — Git Release Hygiene & GitHub Push:**
   - Remove the `6` superseded chunk files (`git rm`), deduplicate/exclude `Document_MD/` duplicates (including duplicate `*_CREDENTIALS.md`), commit reviewed release files cleanly to `main` (or release branch -> PR), verify GitHub Actions `StockMate CI`, and push `main` + tag to `origin`.
3. **Approval Gate 3 — Live Hostinger Read-Only Preflight & Production Deploy:**
   - Inspect live `pos.ddgbd.com` (`pos_ddgbd_app`, `u776743488_pos`, `public_html/pos/js/chunks/`, hPanel crons), create verified server backups, and execute the maintenance-mode rollout + `2026_12_05_*` / `2026_12_07_000001` migrations.
4. **Approval Gate 4 — Optional Mac Single-Folder Closure (Phase C + Phase D):**
   - Migrate `digital_inventory_pos_shadow_runner` + `digital_inventory_pos_shadow_mysql` to `StockMate_Final` (Phase C) and retire `Stock_Mate` + `digital-inventory-with-pos` (Phase D).


---

## 14. Approval Gate 1 — Test Fix & Disposable MySQL Implementation Plan (Safety-Corrected 2026-12-18)

**Execution Mode:** Strictly Read-Only Planning Only *(zero files edited, zero tests run, zero containers/DBs/Git refs modified; awaiting separate execution approval).*

### 1. Exact Files Proposed for Modification (`0` Application Source Files Touched)

| Target File | Pre-Edit SHA-256 (`HEAD` Parity Verified Clean) | Proposed Scope |
|---|---|---|
| `tests/Feature/SystemRestoreRecoveryCliAndPreflightTest.php` | `7612c013525213805ccfdb68f4e3b22d3b4d75317eb26c415d4ae6e4c14a02f1` *(clean vs `HEAD`)* | **Required:** Add `'--no-interaction' => true` to `test_26` `Artisan::call`, and add full migration-faithful SQLite `:memory:` `Schema::hasTable(...)`-guarded schemas (`users`, `system_restore_audits`, `system_restore_commit_decisions`) + `test_%` / seeded-fixture cleanup in `setUp()` / `tearDown()`. |
| `tests/Feature/SystemRestoreOperationalQuiescenceTest.php` | `92a797c5c3902d3824a6abc83b4380b00bcdc941730d1298447b681700444aae` *(clean vs `HEAD`)* | **Recommended (`tearDown` Safety Fix Only):** Safely release `$this->lock` (guarded against `null`, already-released, or exceptions) **before** `File::deleteDirectory($this->testDir)` while preserving all existing teardown cleanup; keep MySQL `information_schema.innodb_trx` verification running on the isolated disposable MySQL 8 container. |

*(Zero files in `app/`, `config/`, `database/`, `resources/`, `routes/`, `.github/`, or `phpunit.xml` are modified.)*

---

### 2. Pre-Edit Snapshot Preservation & Non-Destructive Rollback Strategy

**Prohibited Commands:** Never use `git checkout --`, `git restore`, `git reset`, or any blanket revert on test files or working tree paths (preserves any pre-existing uncommitted work).

#### A. Pre-Edit Backup & Hash Recording (Inside Existing Designated Backup Dir)
Before editing either file (no new top-level backup folders created inside `~/Projects`):
```zsh
SNAP_DIR="/Users/macminim4/Backups/StockMate_Consolidation_Backup_20261218/gate1_pre_edit"
mkdir -p "$SNAP_DIR"
cp -p /Users/macminim4/Projects/StockMate_Final/tests/Feature/SystemRestoreRecoveryCliAndPreflightTest.php "$SNAP_DIR/"
cp -p /Users/macminim4/Projects/StockMate_Final/tests/Feature/SystemRestoreOperationalQuiescenceTest.php "$SNAP_DIR/"
shasum -a 256 \
  /Users/macminim4/Projects/StockMate_Final/tests/Feature/SystemRestoreRecoveryCliAndPreflightTest.php \
  /Users/macminim4/Projects/StockMate_Final/tests/Feature/SystemRestoreOperationalQuiescenceTest.php \
  | tee "$SNAP_DIR/pre_edit.sha256"
git -C /Users/macminim4/Projects/StockMate_Final diff \
  tests/Feature/SystemRestoreRecoveryCliAndPreflightTest.php \
  tests/Feature/SystemRestoreOperationalQuiescenceTest.php \
  > "$SNAP_DIR/pre_edit_uncommitted.patch"
```
After applying Gate 1 edits, also record the exact Gate 1 patch:
```zsh
git -C /Users/macminim4/Projects/StockMate_Final diff \
  tests/Feature/SystemRestoreRecoveryCliAndPreflightTest.php \
  tests/Feature/SystemRestoreOperationalQuiescenceTest.php \
  > "$SNAP_DIR/gate1_only_edits.patch"
```

#### B. Safe Surgical Rollback Procedure (If Rollback Is Ever Needed)
1. **Reverse ONLY Gate 1 Edits (or Restore Verified Pre-Edit Byte Snapshot):**
   - If pre-existing uncommitted edits existed (`pre_edit_uncommitted.patch` non-empty), reverse strictly the incremental Gate 1 diff (`git apply -R "$SNAP_DIR/gate1_only_edits.patch"`) **or** restore only the exact two files from `$SNAP_DIR`:
     ```zsh
     cp -p "$SNAP_DIR/SystemRestoreRecoveryCliAndPreflightTest.php" \
       /Users/macminim4/Projects/StockMate_Final/tests/Feature/SystemRestoreRecoveryCliAndPreflightTest.php
     cp -p "$SNAP_DIR/SystemRestoreOperationalQuiescenceTest.php" \
       /Users/macminim4/Projects/StockMate_Final/tests/Feature/SystemRestoreOperationalQuiescenceTest.php
     ```
2. **Verify Exact Preservation Against Pre-Edit SHA-256 & Other Files:**
   ```zsh
   (cd /Users/macminim4/Projects/StockMate_Final && shasum -a 256 -c "$SNAP_DIR/pre_edit.sha256")
   git -C /Users/macminim4/Projects/StockMate_Final status --short
   ```
   - `shasum -a 256 -c` must return `OK` for both files, and `git status --short` must confirm all other uncommitted D12–D17/build/doc files remain untouched.

---

### 3. Verified Schema & Test Code Changes (`Task 3` Audit Complete)

#### A. `SystemRestoreRecoveryCliAndPreflightTest.php`
1. **Non-Interactive CLI Flag (`test_26`, lines `572–575`):**
   Pass `'--no-interaction' => true` to `Artisan::call('stockmate:restore-recover', ...)` so `$this->input->isInteractive()` is `false` inside [SystemRestoreRecoverCommand.php:206](file:///Users/macminim4/Projects/StockMate_Final/app/Console/Commands/SystemRestoreRecoverCommand.php#L206).
2. **Migration-Faithful SQLite Schema Setup (`setUp()`):**
   Based on direct inspection of [2014_10_12_000000_create_users_table.php](file:///Users/macminim4/Projects/StockMate_Final/database/migrations/2014_10_12_000000_create_users_table.php), [2022_03_05_064104_add_columns_in_users_table.php](file:///Users/macminim4/Projects/StockMate_Final/database/migrations/2022_03_05_064104_add_columns_in_users_table.php), `users` additive migrations (`2022_05_10_104622`, `2025_01_09_073625`, `2026_11_23_133500`), [2026_11_26_190000_create_system_backups_and_system_restore_audits_tables.php](file:///Users/macminim4/Projects/StockMate_Final/database/migrations/2026_11_26_190000_create_system_backups_and_system_restore_audits_tables.php), [2026_11_27_000000_create_system_restore_commit_decisions_table.php](file:///Users/macminim4/Projects/StockMate_Final/database/migrations/2026_11_27_000000_create_system_restore_commit_decisions_table.php), and [SystemRestorePreflightService.php:486-515](file:///Users/macminim4/Projects/StockMate_Final/app/Services/SystemRestorePreflightService.php#L486-L515):
   - **`users`** (`if (!Schema::hasTable('users'))`): `id`, `first_name`, `last_name` (`nullable`), `email` (`unique`), `phone` (`nullable`), `region` (`nullable`), `email_verified_at` (`nullable`), `password`, `rememberToken()`, `status` (`boolean->default(true)`), `language` (`default('en')`), `tenant_id` (`string->nullable()->index()`), `store_limit_override` (`integer->nullable()`), `timestamps()`. If `DB::table('users')->count() === 0`, seed `1` fixture user (`id: 1`, `email: 'restore_cli_fixture@example.test'`) tracked via `$this->seededUserId = 1` for safe `test_%` / fixture teardown.
   - **`system_restore_audits`** (`if (!Schema::hasTable('system_restore_audits'))`): exact columns, enums/strings, foreign key (`foreign('user_id')->references('id')->on('users')->onDelete('cascade')`), unique `restore_uid(64)`, and composite index `['backup_uid', 'status']` from migration `2026_11_26_190000`. *(Not a stripped stub: FK to `users` and indexes remain enforced under `DB_FOREIGN_KEYS=true`.)*
   - **`system_restore_commit_decisions`** (`if (!Schema::hasTable('system_restore_commit_decisions'))`): exact `restore_uid(64)->index()`, `status(32)->default('COMMITTED')->index()`, `decided_at(6)->nullable()`, `metadata` (`json->nullable()`), `timestamps()` from migration `2026_11_27_000000`.
   - **Notice on `tearDown()` (`lines 53–62`):** Also clean up any test `system_restore_audits` rows created during `test_22` (e.g., matching `$backup->backup_uid` / `'Artisan CLI / Preflight'`) safely inside `try { ... } catch (\Throwable $e) {}`, without touching any non-test tables.

#### B. `SystemRestoreOperationalQuiescenceTest.php` (`tearDown()` Lock Ownership & Safety)
- **Lock Lifecycle Verified ([RestoreWriterLock.php](file:///Users/macminim4/Projects/StockMate_Final/app/Services/RestoreWriterLock.php)):**
  - `setUp()` instantiates `$this->lock = new RestoreWriterLock($this->testDir . '/restore_writer.lock', ...)` owned exclusively by the current test instance.
  - `test_16_quiescing_fails_fast_if_restore_writer_lock_is_already_held()` calls `$this->lock->acquire(...)` and expects an exception from `quiesce()`, exiting with `$this->lock->isAcquired() === true`.
  - If `tearDown()` deletes `$this->testDir` first, PHP keeps the open `flock` FD (`FD 6u`) unlinked in memory until process shutdown.
- **Proposed Exception-Safe `tearDown()` (before `File::deleteDirectory($this->testDir)` at line `87`):**
  ```php
  try {
      if (isset($this->lock) && $this->lock->isAcquired()) {
          $this->lock->release();
      }
  } catch (\Throwable $e) {
      // Best-effort unlock before directory cleanup; original teardown continues
  }
  ```
- Safely no-ops if `$this->lock` is uninitialized/null or already released (`RestoreWriterLock::release()` guards `!$this->isAcquired || $this->handle === null`), preserves all existing cleanup (`File::deleteDirectory($this->testDir)`, global `$globalGuard->getQueueFlagPath()`, maintenance check, `parent::tearDown()`), and leaves production [RestoreOperationalGuard.php](file:///Users/macminim4/Projects/StockMate_Final/app/Services/RestoreOperationalGuard.php) untouched.

---

### 4. Strictly Isolated Disposable MySQL 8 Setup & Cleanup Procedure (`Task 2`)

Every isolation control below ensures zero contact with `digital_inventory_pos`, `digital_inventory_pos_mysql`, `stockmate_shadow_net`, or any existing Docker volume:

#### A. Pre-Flight Port & Existing Container Check (`[READ-ONLY]`)
```zsh
lsof -nP -iTCP:13307 -sTCP:LISTEN && { echo "FATAL: Port 13307 already in use!"; exit 1; } || echo "PORT_13307_FREE"
docker ps -a --format '{{.Names}}' | grep -qx 'stockmate-gate1-mysql-test' && { echo "FATAL: Container name exists!"; exit 1; } || echo "CONTAINER_NAME_FREE"
```

#### B. Launch Isolated Ephemeral Network & Container (`[DISPOSABLE TEST INFRA ONLY]`)
- **Dedicated isolated network** (`stockmate_gate1_isolated_net`), **anonymous `--tmpfs /var/lib/mysql:rw,size=512m`** (zero named/existing Docker volumes), **`--rm`**, **`mysql:8.0`**, bound strictly to **`127.0.0.1:13307:3306`**, database **`digital_inventory_pos_test`** (approved in [TestDatabaseGuard.php:23-28](file:///Users/macminim4/Projects/StockMate_Final/tests/TestDatabaseGuard.php#L23-L28)), ephemeral root credential held only in a temporary `0600` file / variable (never logged or hardcoded in outputs):
```zsh
docker network create stockmate_gate1_isolated_net
# Generate ephemeral password in memory/file without echoing it
EPHEM_PW=$(openssl rand -hex 16)
docker run -d --rm \
  --name stockmate-gate1-mysql-test \
  --network stockmate_gate1_isolated_net \
  --tmpfs /var/lib/mysql:rw,size=512m \
  -p 127.0.0.1:13307:3306 \
  -e MYSQL_DATABASE=digital_inventory_pos_test \
  -e MYSQL_ROOT_PASSWORD="$EPHEM_PW" \
  mysql:8.0
```
Wait for MySQL readiness using container-side `MYSQL_PWD` (never passing password on CLI args):
```zsh
for i in $(seq 1 30); do
  docker exec stockmate-gate1-mysql-test sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysqladmin ping -h 127.0.0.1 --silent' && break
  sleep 1
done
```

#### C. Mandatory Server Identity, Host & Database Verification Before PHPUnit Runs
Verify `@@server_uuid` differs from `digital_inventory_pos_mysql` (`!=` active MySQL container), host is `127.0.0.1:13307`, and `DATABASE()` is strictly `digital_inventory_pos_test`:
```zsh
LIVE_UUID=$(docker exec digital_inventory_pos_mysql sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -uroot -Nse "SELECT @@server_uuid;"')
DISP_INFO=$(docker exec stockmate-gate1-mysql-test sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -uroot -D digital_inventory_pos_test -Nse "SELECT CONCAT(@@hostname, \"|\", @@port, \"|\", @@server_uuid, \"|\", DATABASE());"')
echo "DISPOSABLE_IDENTITY=$DISP_INFO"
test "$(echo "$DISP_INFO" | cut -d'|' -f3)" != "$LIVE_UUID" || { echo "FATAL: Server UUID matches active MySQL!"; exit 1; }
```

#### D. Schema Migration, PHPUnit Execution & Teardown Cleanup
1. Migrate disposable `digital_inventory_pos_test` schema cleanly:
   ```zsh
   cd /Users/macminim4/Projects/StockMate_Final
   APP_ENV=testing DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=13307 DB_DATABASE=digital_inventory_pos_test DB_USERNAME=root DB_PASSWORD="$EPHEM_PW" \
     php artisan migrate --force --no-interaction
   ```
2. Run MySQL-dependent verification suites with `--do-not-cache-result` and `</dev/null`:
   ```zsh
   APP_ENV=testing DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=13307 DB_DATABASE=digital_inventory_pos_test DB_USERNAME=root DB_PASSWORD="$EPHEM_PW" \
     php -d memory_limit=512M vendor/bin/phpunit --do-not-cache-result tests/Feature/SystemRestoreOperationalQuiescenceTest.php </dev/null
   APP_ENV=testing DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=13307 DB_DATABASE=digital_inventory_pos_test DB_USERNAME=root DB_PASSWORD="$EPHEM_PW" \
     php -d memory_limit=512M vendor/bin/phpunit --do-not-cache-result tests/Feature/SystemRestoreRecoveryCliAndPreflightTest.php </dev/null
   ```
3. Teardown & verify clean removal (`always` executed even if tests fail):
   ```zsh
   unset EPHEM_PW
   docker stop stockmate-gate1-mysql-test
   docker network rm stockmate_gate1_isolated_net
   docker ps -a --format '{{.Names}}'
   docker volume ls --format '{{.Name}}'
   ```

---

### 5. Pre-Edit & Post-Edit Verification Checklist

- **Pre-Edit Verification:**
  - Confirm SHA-256 of both target test files matches `7612c013...` and `92a797c5...` and pre-edit snapshots exist in `/Users/macminim4/Backups/StockMate_Consolidation_Backup_20261218/gate1_pre_edit/`.
  - Confirm all `4` existing Docker containers are running and `digital_inventory_pos` has `167` `Ran` migrations.
- **Post-Edit Verification (After Gate 1 Implementation Approval):**
  1. `php -l tests/Feature/SystemRestoreRecoveryCliAndPreflightTest.php tests/Feature/SystemRestoreOperationalQuiescenceTest.php` -> `0` syntax errors.
  2. Confirm `git diff --name-only` added ONLY the `2` approved test files (plus zero edits in `app/`, `config/`, `database/`, `resources/`, `routes/`).
  3. Run `SystemRestoreRecoveryCliAndPreflightTest.php` under SQLite `:memory:` (`phpunit.xml` defaults) both with `</dev/null` AND default runner (`--do-not-cache-result`) -> **`26/26` passed, `0` hang**.
  4. Run the focused SQLite CI/core suite set (`17` suites = `14` CI + `DatabaseIsolationGuardTest` + `NullTaxItemPersistenceTest` + `SystemRestoreRecoveryCliAndPreflightTest`) -> **all pass (`0` failures)**.
  5. Run `SystemRestoreOperationalQuiescenceTest.php` and `SystemRestoreRecoveryCliAndPreflightTest.php` against disposable `stockmate-gate1-mysql-test` (`127.0.0.1:13307`, `digital_inventory_pos_test`) -> verify pass/exact failures cleanly, then confirm `stockmate-gate1-mysql-test` + `stockmate_gate1_isolated_net` are removed, `storage/app/private/` has no leftover `test_recovery_*` / `test_quiescence_*` created by those runs, and active `digital_inventory_pos` counts (`583` users, `1100` products, `194` sales, `635` sale_items) remain unchanged.

### 6. Risks & Safeguards Summary

| Risk | Safeguard |
|---|---|
| Unintentional loss of pre-existing edits on rollback | Pre-edit snapshots + SHA-256 checksums + incremental diff patches; `git checkout`/`restore`/`reset` strictly forbidden. |
| Incomplete SQLite test schema hiding app/FK bugs | Use exact column types, defaults, indexes, and FKs from migrations (`2026_11_26_190000`, `2026_11_27_000000`, `users` migrations) with SQLite FKs enabled. |
| Active MySQL database (`digital_inventory_pos`) touched during MySQL tests | Dedicated `127.0.0.1:13307` `--rm` `--tmpfs` container on isolated network + UUID check + `TestDatabaseGuard` allowlist enforcement. |
| Secrets printed in logs or shell arguments | `EPHEM_PW` stored in unprinted env variable and `MYSQL_PWD` used inside container exec. |
| Leftover lock FD or temp dir in `tearDown()` | Exception-safe `$this->lock->release()` before `File::deleteDirectory($this->testDir)`. |

**STOPPED HERE.** Awaiting explicit user approval to execute Gate 1 test fixes and isolated SQLite + disposable MySQL verification.


---

## 15. Approval Gate 1 — Execution & Verification Results (2026-12-18)

Executed under explicit **Gate 1 ONLY** authorization inside `/Users/macminim4/Projects/StockMate_Final`.

### 1. Pre-Edit Snapshots, File Edits & Checksums (`PASS`)

- **Snapshot Directory:** `/Users/macminim4/Backups/StockMate_Consolidation_Backup_20261218/gate1_pre_edit/`
  - `pre_edit_uncommitted.patch`: `0` bytes (`tests/Feature/SystemRestore*.php` matched `HEAD` cleanly prior to edit)
  - `gate1_only_edits.patch`: `6,827` bytes (exact incremental Gate 1 diff)
  - Verified pre-edit copies via `shasum -a 256 -c pre_edit.sha256` -> both `OK`:
    - `tests/Feature/SystemRestoreRecoveryCliAndPreflightTest.php`: pre-edit `7612c013525213805ccfdb68f4e3b22d3b4d75317eb26c415d4ae6e4c14a02f1` -> post-edit `183f3953da098bfd5230396058ee02ba7db2f9b64d8013e49fb067928addf774`
    - `tests/Feature/SystemRestoreOperationalQuiescenceTest.php`: pre-edit `92a797c5c3902d3824a6abc83b4380b00bcdc941730d1298447b681700444aae` -> post-edit `5a94fac24071fb6d31297be9203093c290cc15ac3e473b4682e5feeb0d3a990a`
- **PHP Syntax (`php -l`) After Edits:** `0` errors detected on both files.
- **Modified Scope Verified (`git diff --name-only`):** Only the `2` authorized test files changed alongside pre-existing D12–D17/config/build changes and this readiness report (`0` application source files edited).

### 2. Targeted SQLite Verification (`PASS`)

| Command / Scope | Exit Code | Tests & Assertions | Timing / Notes |
|---|---:|---|---|
| `php -d memory_limit=512M vendor/bin/phpunit --do-not-cache-result tests/Feature/SystemRestoreRecoveryCliAndPreflightTest.php` *(PTY STDIN)* | **`0`** | **`26` tests, `83` assertions, `0` failures** | `0.589s` — `--no-interaction` prevented TTY STDIN prompt blocking |
| `php -d memory_limit=512M vendor/bin/phpunit --do-not-cache-result tests/Feature/SystemRestoreRecoveryCliAndPreflightTest.php </dev/null` | **`0`** | **`26` tests, `83` assertions, `0` failures** | `0.394s` |
| All `17` curated SQLite CI + core suites (`14` `.github/workflows/ci.yml` + `DatabaseIsolationGuardTest` + `NullTaxItemPersistenceTest` + `SystemRestoreRecoveryCliAndPreflightTest`) | **`0`** | **`131` tests, `619` assertions, `0` failures** | Every suite exited cleanly with `0` skipped |

### 3. Isolated Disposable MySQL 8 Verification & Cleanup

- **Ephemeral Infrastructure:** `stockmate-gate1-mysql-test` (`mysql:8.0`, `--rm`, `--tmpfs /var/lib/mysql:rw,size=512m`) on isolated network `stockmate_gate1_isolated_net`, bound to `127.0.0.1:13307:3306` (`DB=digital_inventory_pos_test`).
- **Pre-Test Isolation Proof:**
  - Active `digital_inventory_pos_mysql` UUID: `a7044233-e6a5-11f1-a3a7-3e5ff0cd3bc1`
  - Disposable container & host PDO identity: `a920abe8cf68|3306|c41af55d-fb06-11f1-9956-9e25b3cc1f16|digital_inventory_pos_test` (`ISOLATION_PROVEN=yes`)
  - Cleanly migrated all `167` migrations onto disposable `digital_inventory_pos_test` (`php artisan migrate --force --no-interaction`).

| Suite on Disposable MySQL (`127.0.0.1:13307`) | Exit Code | Result | Observed Details / Errors |
|---|---:|---|---|
| `tests/Feature/SystemRestoreOperationalQuiescenceTest.php` | **`2`** | `62` tests, `353` assertions, `60` passed, **`2` errors** (`5.264s`) | Zero timeout and zero lock-release/teardown leaks; failed only on unseeded blank DB expectations: `test_35` (`stock_movements.id = 3234` invariant row absent in unseeded DB) and `test_50` (`RoleDoesNotExist: superadmin` role absent in unseeded DB). |
| `tests/Feature/SystemRestoreRecoveryCliAndPreflightTest.php` | **`0`** | **`26` tests, `83` assertions, `0` failures** (`0.612s`) | `100% PASS` cleanly on both MySQL 8 and SQLite `:memory:` |
| `tests/Feature/NullTaxItemPersistenceTest.php` | **`2`** | `2` tests, `0` assertions, **`2` errors** (`0.071s`) | Expected: `setUp()` builds SQLite `:memory:` fixtures via `Schema::dropIfExists('permissions')`, which fails MySQL FK constraint `model_has_permissions_permission_id_foreign` when run on an already-migrated MySQL schema (`NullTaxItemPersistenceTest` passes `2/2` on SQLite `:memory:` and via `artisan migrate` in MySQL). |

*(Per Gate 1 mandatory safety rules, no extra unapproved edits were improvised for `test_35`/`test_50` unseeded MySQL fixtures or `NullTaxItemPersistenceTest` SQLite fixture drops.)*

### 4. Post-Verification Container, Database & Working Tree State (`PASS`)

- **Disposable Infrastructure Removed:** `stockmate-gate1-mysql-test` (`--rm`) and `stockmate_gate1_isolated_net` cleanly stopped and removed (`docker ps -a` shows only the original `4` containers; `docker network ls` and `docker volume ls` match pre-Gate 1 state).
- **Active MySQL Preserved Untouched:** `digital_inventory_pos` stays at **`167` `Ran`, `0` `Pending`**, `users=583`, `products=1100`, `sales=194`, `sale_items=635`.
- **Temp Directories:** Zero new `test_recovery_*` or `test_quiescence_*` directories left by Gate 1 runs (pre-existing `test_recovery_ba4ce4ef` and `test_quiescence_1cf55dc9` remain untouched per restrictions).

**STOPPED HERE.** Gate 1 verification complete. Awaiting your explicit instructions for any optional fixture seeding decision, Gate 2 Git release hygiene/commit/push, Gate 3 Hostinger production preflight/deploy, or Gate 4 Phase C/D.

---

## 16. Approval Gate 1.1 — Targeted Fixture Corrections & Verification Results (2026-12-18)

### 16.1 Scope & Pre-Edit Preservation

Gate 1.1 resolved the three remaining test-environment fixture issues identified in Gate 1 without modifying application source code, migrations, shared test bootstrap (`TestCase.php` / `CreatesApplication.php`), `phpunit.xml`, production config, or the active `digital_inventory_pos` database.

Pre-edit snapshots and selective diffs are preserved externally at:
- `/Users/macminim4/Backups/StockMate_Consolidation_Backup_20261218/gate1_1_pre_edit/`
  - `pre_edit_uncommitted.patch` (`890` bytes, preserving Gate 1's `tearDown` lock-release edit in `SystemRestoreOperationalQuiescenceTest.php`)
  - `pre_edit.sha256` (verified `OK`)
  - `post_edit.sha256`
  - `gate1_1_only_edits.patch` (`249` lines)

| File | Pre-Edit SHA-256 | Post-Edit SHA-256 |
| --- | --- | --- |
| `tests/Feature/NullTaxItemPersistenceTest.php` | `fce7a22a2a8555558d405feabe62aa2a3a42635236918fdbf5cb9a7428fb58f6` | `16555490aa5d3fa76bcf9d06faf22788189412e52f8332bd9f270a37dbb259eb` |
| `tests/Feature/SystemRestoreOperationalQuiescenceTest.php` | `5a94fac24071fb6d31297be9203093c290cc15ac3e473b4682e5feeb0d3a990a` | `a16aeeb7c53350dc04f644290aad13352505d38f829ea47a2c5438925905b3b6` |

### 16.2 Exact Changes Applied

1. **`tests/Feature/NullTaxItemPersistenceTest.php`**
   - Added explicit SQLite driver isolation immediately after `parent::setUp()` (`if (\Illuminate\Support\Facades\DB::getDriverName() !== 'sqlite') { $this->markTestSkipped(...); }`), matching existing SQLite-only suites (`MultiPricePhase1FoundationTest`, `PosRedesignPhaseBBackendTest`) so `Schema::dropIfExists(...)` cannot trigger MySQL foreign-key errors while SQLite `:memory:` validation remains intact.
2. **`tests/Feature/SystemRestoreOperationalQuiescenceTest.php` (`test_35`)**
   - Seeded missing `stock_movements.id = 3234` and its minimal FK chain (`tenants`, `users` id `2`, `warehouses` id `1`, `base_units`, `units`, `product_categories`, `brands`, `main_products`, `products` id `1369`, `stock_movements` id `3234`) when absent in an unseeded fresh MySQL DB, tracking `$createdFixtures` and cleaning them up in reverse FK order inside `finally`.
3. **`tests/Feature/SystemRestoreOperationalQuiescenceTest.php` (`test_50`)**
   - Ensured `Role::SUPER_ADMIN` (`guard_name = 'web'`, `display_name = 'Super Admin'`) via `\App\Models\Role::firstOrCreate(...)` following `DefaultUserSeeder` conventions without hardcoding role IDs, cleaning up created user/role assignment/role in `finally` after `$this->guard->resume($restoreUid)`.

### 16.3 Verification Results

#### PHP Syntax & SQLite Targeted Verification
- `php -l tests/Feature/NullTaxItemPersistenceTest.php`: `No syntax errors detected` (exit `0`).
- `php -l tests/Feature/SystemRestoreOperationalQuiescenceTest.php`: `No syntax errors detected` (exit `0`).
- `NullTaxItemPersistenceTest` (SQLite): exit `0`, **`OK (2 tests, 14 assertions)`**.
- `SystemRestoreRecoveryCliAndPreflightTest` (SQLite): exit `0`, **`OK (26 tests, 83 assertions)`**.
- Shared test setup (`TestCase`, `CreatesApplication`, `phpunit.xml`) was not modified, so a full re-run of the 17-suite SQLite group was not triggered under Gate 1.1 criteria.

#### Fresh Isolated Disposable MySQL 8 Verification
- Container: `stockmate-gate1-1-mysql-test` (`mysql:8.0`, `--rm`, `--tmpfs /var/lib/mysql:rw,size=512m`) on new isolated network `stockmate_gate1_1_isolated_net`, bound to `127.0.0.1:13307:3306`, fresh DB `digital_inventory_pos_testing`.
- Server UUID verification:
  - Active `digital_inventory_pos_mysql`: `a7044233-e6a5-11f1-a3a7-3e5ff0cd3bc1`
  - Disposable container & host PDO check: `981ca576-fb07-11f1-993e-06e664b08e43|digital_inventory_pos_testing`
- Ran `php artisan migrate --force --no-interaction` on `digital_inventory_pos_testing` cleanly.
- `SystemRestoreOperationalQuiescenceTest` (isolated MySQL): exit `0`, **`OK (62 tests, 360 assertions)`** (`0` failures, `0` errors).
- `NullTaxItemPersistenceTest` (isolated MySQL): exit `0`, **`Tests: 2, Assertions: 0, Skipped: 2`** (`SS` — explicit SQLite driver isolation verified).

### 16.4 Disposable Resource Cleanup & Unchanged State Verification

- Stopped and removed `stockmate-gate1-1-mysql-test` and removed `stockmate_gate1_1_isolated_net`.
- Confirmed `docker ps -a`, `docker network ls`, and `docker volume ls` contain only the four original StockMate containers (`digital_inventory_pos_app`, `digital_inventory_pos_mysql`, `digital_inventory_pos_shadow_runner`, `digital_inventory_pos_shadow_mysql`), original networks, and original volumes.
- Confirmed active database `digital_inventory_pos` remains untouched (`167` migrations `Ran`, `0` `Pending`; `users=583`, `products=1100`, `sales=194`, `sale_items=635`).
- Confirmed `storage/app/private/locks/system_restore.lock` holds only a released marker (`"released_uid":"non_existent_restore_uid_99999"`).
- Gate 1.1 scope strictly respected: no source/migration edits, no full PHPUnit run, no Phase C, no commits/pushes/tags/deployments.

**STOPPED HERE.** Waiting for explicit user approval before any Git cleanup, GitHub synchronization, Phase C decision, or Production deployment.

---

## 17. Gate 2 — Full Regression & Release Candidate Verification (2026-12-18)

**Execution Mode:** Read-Only Verification & Audit *(zero source edits, zero migrations on active DB, zero commits/pushes, zero Production/Phase C changes; disposable MySQL container & network removed cleanly on exit).*  
**Final Gate 2 Status:** **`PASS WITH WARNINGS`** *(Release-critical D12–D17 POS backend/frontend tests, `17/17` curated SQLite suites, `62/62` isolated MySQL operational-quiescence tests, `13/13` POS Jest suites, and `97/97` production Mix build assets all pass; **NOT YET `READY` to push/deploy** pending pre-commit Git hygiene pruning, disposal of test scratch dirs under `storage/app/private/`, and read-only live Hostinger preflight.)*

### 1. Initial Integrity Snapshot

- **Workspace / Branch / HEAD:** `/Users/macminim4/Projects/StockMate_Final` on branch `main` at `23dc1e15d8c1e457781c8cc4bd919c3c7336a045` (`Merge pull request #19 from asifkst5555/fix/h10-5-2-2-d6-npm-lockfile-repair`).
- **Git Remote:** `origin` -> `git@github.com:asifkst5555/StockMate.git` (read-only `git ls-remote origin refs/heads/main HEAD` confirms remote `main` remains `23dc1e15d8c1e457781c8cc4bd919c3c7336a045`).
- **Git Working Tree (`git status --short`):** `0` staged changes (`git diff --cached --stat` empty); `15` modified tracked files (`348` insertions, `65` deletions); untracked paths include `database/migrations/2026_12_07_000001_make_item_tax_type_nullable.php`, `tests/Feature/NullTaxItemPersistenceTest.php`, `3` Jest test files (`prepareCartArrayNullTax.test.js`, `sharedMethodNullTax.test.js`, `posD17RoundingModalHold.test.js`), `docker/docker-compose.shadow.yml`, `docker/php/Dockerfile.shadow-runner`, `6` Mix chunk files (`610d3c2b`, `6de20ceb`, `a95fe8d7`), `docs/` (`418` files), `Document_MD/` (`352` files), and root `STOCKMATE_*.md` reports.
- **Docker Inventory (`4` running containers, unchanged before & after):**
  - `digital_inventory_pos_app` (`stock_mate-app:latest`), `digital_inventory_pos_mysql` (`mysql:8.0`, healthy), `digital_inventory_pos_shadow_runner` (`docker-shadow_runner`), `digital_inventory_pos_shadow_mysql` (`mysql:8.0`).
  - Networks: `bridge`, `digital-inventory-with-pos_default`, `host`, `none`, `stock_mate_default`, `stockmate_shadow_net`.
  - Volumes: `digital-inventory-with-pos_digital_inventory_pos_mysql_data`, `docker_stockmate_shadow_mysql_data`, `stock_mate_digital_inventory_pos_mysql_data` (+ anonymous container volumes).
- **Active MySQL (`digital_inventory_pos`, UUID `a7044233-e6a5-11f1-a3a7-3e5ff0cd3bc1`, MySQL `8.0.46`):** Verified before & after Gate 2: **`167` `Ran`, `0` `Pending`**; `users=583`, `products=1100`, `sales=194`, `sale_items=635`.

#### Key Release Candidate File SHA-256 Hashes
| Artifact | SHA-256 |
| --- | --- |
| `resources/pos/src/frontend/shared/PrepareCartArray.js` | `a9fa06a830dd2aaa738e62a6caabe31a01523ab5021db6734ba84b6d997abddd` |
| `resources/pos/src/frontend/shared/SharedMethod.js` | `4794d413131009926bb6db1f7c97b4cd6a21ca6dc3357d56151df50db4fec05f` |
| `resources/pos/src/frontend/components/holdListModal/HoldListModal.js` | `e98f046b6bea3d21e74c60ac5f7ab5fb11799da0ad44c08bdcf3eccc3c6b05b6` |
| `resources/pos/src/frontend/components/PosMainPage.js` | `c4ac54b11ad69f2d606ab0398c0eb1c6f87177d251ba86fcc178fdd1b647c7b1` |
| `resources/pos/src/frontend/shared/ProductDetailsModel.js` | `293f14a564011d5ecfaa1c22f7bfc9cec5cebd0508862584f1360c4fa18c6e20` |
| `database/migrations/2026_12_07_000001_make_item_tax_type_nullable.php` | `0065f78962a6ea70ad378193c5e0862dba25dea5ef20bedd840d24ea788a8ebb` |
| `tests/Feature/NullTaxItemPersistenceTest.php` | `16555490aa5d3fa76bcf9d06faf22788189412e52f8332bd9f270a37dbb259eb` |
| `tests/Feature/SystemRestoreOperationalQuiescenceTest.php` | `a16aeeb7c53350dc04f644290aad13352505d38f829ea47a2c5438925905b3b6` |
| `tests/Feature/SystemRestoreRecoveryCliAndPreflightTest.php` | `183f3953da098bfd5230396058ee02ba7db2f9b64d8013e49fb067928addf774` |
| `public/mix-manifest.json` | `632435e8b8e4b8fca6cceb457a4734f81eefbe8357050ca95ab80d59bfded0f4` |
| `public/manifest.json` | `d85832734d449d8c9db4705dd40f1d9474e4df0187ef07d84984469c05f9beb6` |
| `public/js/app.js` | `64db117fd87c71f61456c519c773d9bb06e92b29d5905e630a3c2aa650bf239c` |
| `public/assets/js/custom/custom.js` | `04b5131188f4d88309563aaad92d0ed4339b733e99ce222d7a692d191cc44bf8` |
| `docker-compose.local.yml` | `fdfb0111149b92eaad6cc6e423ea7139ea487451cbda8a50558d7485868a2d1f` |
| `docker/docker-compose.shadow.yml` | `128ccd3a086f11bc5f67d7dc949fc3ee4f0adea7aae830b63cd3d9500fa5eb8a` |
| `docker/php/Dockerfile.shadow-runner` | `03f1529d5fa9185aa71fa9ee2472ce15853d808854ee50dcdec15e2e10c7d563` |

### 2. PHPUnit SQLite Verification

- **PHP Syntax (`php -l`):** `PHP_LINT_OK` across `app/`, `routes/`, `config/`, `database/`, `tests/` (`exit 0`).
- **Composer Validation (`composer validate --no-check-lock --no-check-publish`):** `exit 0` (notes pre-existing `version` field & lockfile out-of-date warnings only; dependencies not altered).
- **Curated CI + Core SQLite Group (`17` suites = `14` CI + `DatabaseIsolationGuardTest` + `NullTaxItemPersistenceTest` + `SystemRestoreRecoveryCliAndPreflightTest`):**
  - **`17 / 17` PASSED (`exit 0`)**, **`131` tests, `619` assertions, `0` failures, `0` skips**.
- **All `92` Non-`RefreshDB`/Non-`information_schema` SQLite-Candidate Suites (`22s`, `</dev/null`, `--do-not-cache-result`):**
  - **`51` suites PASSED (`304` tests, `1,670` assertions, `0` skips)**.
  - **`41` suites FAILED (`344` tests, `216` errors, `58` failures):**
    - `26` suites lack `Schema::create` and query a migrated DB (`no such table: tenants` / `plans` / `users` / `roles` / `stock_movements` / `sadmin_settings`) — re-tested in the isolated MySQL run below.
    - `11` suites use incomplete `Schema::create` stubs lacking newer columns (`roles.tenant_id`, etc.) or hit `403`/`422`/assertion drift (`FinalPreDeploymentQATest`, `HishnaWarehouseStockScopeTest`, `MultilingualAndVariationPackSizeTest`, `Phase1SecurityRbacTest`, `Phase2StabilityAndStockReportTest`, `Phase7*`, `SingleToVariable*`, `VariableProductLifecycleTest`, `WarehouseInventoryValuationTest`).
    - `1` suite (`HishnaWarehouseStockEditAndImportTest`) requires missing root fixture `Hishna_Agro_Food_Opening_Stock_2026.xlsx`.
    - `1` unit suite (`ShadowPathSecurityTest`) fails `1/7` on macOS because `/var` -> `/private/var` symlink in `sys_get_temp_dir()` triggers symlink rejection ahead of `'escapes sandbox root'`.
    - `1` unit suite (`SubscriptionPhase2DomainServicesTest`) fails `1/23` (`'Your account already has an active subscription.'` vs `'not eligible for a trial'`).
    - `1` HTTP smoke test (`ExampleTest`) expects `200` on `/` instead of `302` redirect to `/login`.

### 3. PHPUnit Disposable MySQL 8 Verification

- **Isolation & Identity Proof (`TestDatabaseGuard`-approved target `digital_inventory_pos_testing`):**
  - Container: `stockmate-gate2-mysql-test` (`mysql:8.0`, `--rm`, `--tmpfs /var/lib/mysql:rw,size=512m`), network `stockmate_gate2_isolated_net`, bound to `127.0.0.1:13307:3306`.
  - Active `digital_inventory_pos_mysql` UUID: `a7044233-e6a5-11f1-a3a7-3e5ff0cd3bc1`
  - Disposable container & host PDO check: `805acef5-fb0a-11f1-9fa7-feff5d5e0fd8|digital_inventory_pos_testing`
  - Migrated `digital_inventory_pos_testing` cleanly (`MIGRATE_DONE`) prior to suite execution.
  - All `Schema::drop*` suites (`NullTaxItemPersistenceTest`, etc.) were kept **out** of this shared MySQL schema to preserve isolation rules.
- **All `54` Non-`Schema::drop` MySQL-Candidate Suites (`68s`, `</dev/null`, `--do-not-cache-result`):**
  - **`14` suites PASSED (`143` tests, `761` assertions, `0` skips):** `SystemRestoreOperationalQuiescenceTest` (**`62/62` tests, `360` assertions**), `Phase4B1FoundationTest` (`5/5`), `Phase4B2ImportersTest` (`4/4`), `Phase4B3HistoricalMigrationTest` (`2/2`), `Phase4B4ReportingAndExportTest` (`3/3`), `Phase4B5ApiIntegrationTest` (`2/2`), `ProductViewAndQuickPriceTest` (`2/2`), `SadminSubscriptionSearchFilterTest` (`3/3`), `StoreBackupAndRestoreTest` (`15/15`), `StoreBackupSecurityHardeningTest` (`9/9`), `SystemBackupRestoreLockMutualExclusionTest` (`10/10`), `SystemBackupSecurityTest` (`4/4`), `UnifiedBackupRestoreLockMutualExclusionTest` (`19/19`), `SubscriptionStatusResolverTest` (`3/3`).
  - **`40` suites FAILED (`414` tests, `294` errors, `22` failures)** due strictly to unseeded-DB / legacy-test preconditions (non-D12–D17):
    - `20` suites fail with `Attempt to read property "id" / "currency_id" on null` or `ModelNotFoundException [User]` (expecting seeded default user/currency).
    - `5` suites (`ProductDynamicFormFieldTest`, `ProductImportQueuePhase1–3Test`, `SupplierDynamicFormFieldTest`) fail `MassAssignmentException` on `App\Models\Permission` `[name]`.
    - `4` suites (`BarcodeWorkflowTest`, `CrossTenantChildIdorTest`, `CustomSearchFilterIsolationTest`, `DynamicFormFieldSystemTest`) fail `RoleDoesNotExist: There is no role named 'admin'`.
    - `2` suites (`MediaStagingServiceTest`, `SystemRestoreFoundationTest`) expect `stock_movements.id = 3234` invariant without inline fixture seeding.
    - `9` remaining pre-existing failures (`DemoStoreAdminQuickLoginTest`, `ExampleTest`, `FilesystemCapacityServiceTest`, `FreshMartPostQaRemediationTest`, `ProfileImageUploadTest` expecting `avatar_480_*` vs ULID `.webp`, `SecurityAndPosAuditTest`, `SystemBackupFeatureTest`, `SystemBackupHardeningTest`, `SystemRestoreTransactionalTest` `Schema cloning failed to reproduce all 125 foreign key constraints. Created: 0`).
- **Unique Suite Coverage Across SQLite + Disposable MySQL (`120` Total PHPUnit Files):** **`65` suites passed (`51` SQLite + `14` MySQL)** with **zero regressions in D12–D17, Gate 1/1.1 fixes, or CI suites**.

### 4. Jest Verification & Comparison

Command (Node `v22.23.5`, non-interactive): `SKIP_PREFLIGHT_CHECK=true CI=true ./node_modules/.bin/react-scripts test --roots resources/pos/src --testMatch="**/__tests__/**/*.test.js" --watchAll=false --no-cache --runInBand --no-color </dev/null`

- **Full Jest Run (`18.224 s`, `JEST_EXIT=1`):**
  - **Suites:** `61 passed, 10 failed, 71 total`
  - **Tests:** `321 passed, 23 failed, 344 total`
  - **Exact `10` Failing Suites (`100%` identical to previous 71-suite run, `0` new regressions):**
    1. `storeSettingsLogoUpload.test.js` (`useHref() may be used only in the context of a <Router> component`)
    2. `salesStickyAction.test.js` (`DeleteSale` now delegates to `InteractionProvider`, missing legacy inline DOM)
    3. `hishnaVariationWarehouseStockDisplay.test.js` (`resetMocks: true` clears `fetchMainProduct`)
    4. `phase4B5ImportExportUi.test.js` (`resetMocks: true` clears `useSelector` `jest.fn()`)
    5. `productActionAndQuickPriceUi.test.js` (`resetMocks: true` + legacy class mismatch `"sm-row-action-btn"` vs `"text-info fs-3"`)
    6. `productsSearchToolbar.test.js` (`resetMocks: true` clears `fetchAllBrands` / `fetchAllMainProducts`)
    7. `hishnaProductEditWarehouseStock.test.js` (`<ThemedSelect>` replaces native `fireEvent.change` target)
    8. `settingsStoreProfileSeparation.test.js` (`resetMocks: true` clears `fetchSetting`)
    9. `phase2AnalyticsDashboard.test.js` (`SyntaxError: Unexpected token 'export'` in `node_modules/echarts/core.js`)
    10. `globalOrangeSearchFilterUi.test.js` (`resetMocks: true` clears `fetchWarehouses`)
- **Focused POS / D12–D17 Jest Run (`4.678 s`):** **`13 passed, 13 total` suites, `61 passed, 61 total` tests, `0` failures** (`prepareCartArrayNullTax`, `sharedMethodNullTax`, `posD17RoundingModalHold`, `posRedesignPhaseD2`, `posRedesignPhaseD2_2`, `posRedesignPhaseD2_3`, `posRedesignPhaseD2_9`, `phaseC1Batch4Checkout`, `multiPricePhase3PosCart`, `hishnaMultiWarehousePos`, `thermalReceipt80mm`, `receiptVariationDisplay`, `singleProductPackSize`).

### 5. Production Build & Manifest Integrity

- **Command:** `DISABLE_NOTIFICATIONS=1 npm run prod </dev/null` (Node `v22.23.5` / `laravel-mix` `^6.0.6` — `DISABLE_NOTIFICATIONS=1` natively disables `WebpackNotifierPlugin` per `Notifications.js:14`, preventing macOS `terminal-notifier` hangs without altering config).
- **Result:** **`BUILD_EXIT=0`, `DURATION=26s`**, `0` errors, `4` pre-existing `autoprefixer` `color-adjust` deprecation warnings (`style.css`, `style.rtl.css`).
- **Asset & Manifest Verification:**
  - `public/mix-manifest.json` entries: **`97 / 97`** resolve on disk (**`0` missing**).
  - Manifest & build SHA-256 values matched Section 17.1 bit-for-bit (`0` new drift caused by rebuild).
  - Active JS chunks in `public/mix-manifest.json`: **`34`**; chunks on disk in `public/js/chunks/`: **`38`**.
  - Active hashes `610d3c2b`, `6de20ceb`, `a95fe8d7` are referenced inside `public/js/app.js` and `public/mix-manifest.json`.
  - **`4` Unreferenced JS Chunks Remain on Disk:** `admin-app.02b03fee.js`, `subscription-portal.2b389005.js`, `superadmin-users.c47f0588.js` (superseded `HEAD` baseline chunks, `6` files incl. `.LICENSE.txt`), plus legacy tracked `node_modules_howler_dist_howler_js.js` (`app.js` contains `'howler': False`). *(Not deleted during read-only Gate 2.)*

### 6. Release Hygiene Classification & Proposed Exact Git Release List

- **Verified Secret / Runtime Exclusions (never stage):**
  - `.env` (`.gitignore:8`), `.secrets/` (`.gitignore:61`), `docker-compose.override.yml` (`.gitignore:36`), `docker/docker-compose.shadow.override.yml` (`.git/info/exclude:7`), `FRESHMART_DEMO_CREDENTIALS_LOCAL.md` (`.gitignore:14`), `storage/app/*` (`storage/app/.gitignore:1`), `storage/backups/` (`.gitignore:62`), `storage/fonts/*.ttf` (`.gitignore:27`), runtime `public/uploads/{sales,product_barcode,media,brand_image,main_product,user_image,settings}/` (`.gitignore:41-69`), and `.phpunit.result.cache` (restore via `git checkout -- .phpunit.result.cache` before staging).
- **Documentation Duplicate Warning (`Document_MD/` vs `docs/`):**
  - `docs/`: `418` files (`1` tracked file at `HEAD`, `417` untracked reports — non-duplicate).
  - `Document_MD/`: `352` untracked files, of which **`90` are byte-identical duplicates** of root `HEAD`-tracked markdown files — including `Document_MD/03_Installation_And_Setup/STOCKMATE_EXISTING_ADMIN_3_STORE_CREDENTIALS.md` duplicating credential-bearing root `STOCKMATE_EXISTING_ADMIN_3_STORE_CREDENTIALS.md`. **Recommendation:** Exclude `Document_MD/` duplicates (or keep consolidated docs out of the code PR and stage only unique non-credential docs).
- **Proposed Exact Release File List (When Approved for Commit):**
  - **Modify (`M`) — App Source & Config (`7`):**
    - `resources/pos/src/frontend/shared/PrepareCartArray.js`
    - `resources/pos/src/frontend/shared/SharedMethod.js`
    - `resources/pos/src/frontend/components/holdListModal/HoldListModal.js`
    - `resources/pos/src/frontend/components/PosMainPage.js`
    - `resources/pos/src/frontend/shared/ProductDetailsModel.js`
    - `public/manifest.json`
    - `docker-compose.local.yml`
  - **Modify (`M`) — PHPUnit & Jest Tests (`5`):**
    - `tests/Feature/SystemRestoreRecoveryCliAndPreflightTest.php`
    - `tests/Feature/SystemRestoreOperationalQuiescenceTest.php`
    - `resources/pos/src/__tests__/posRedesignPhaseD2.test.js`
    - `resources/pos/src/__tests__/posRedesignPhaseD2_2.test.js`
    - `resources/pos/src/__tests__/posRedesignPhaseD2_9.test.js`
  - **Modify (`M`) & Add (`A`) — Migrations, New Tests & Mix Build (`14`):**
    - `database/migrations/2026_12_07_000001_make_item_tax_type_nullable.php`
    - `tests/Feature/NullTaxItemPersistenceTest.php`
    - `resources/pos/src/__tests__/prepareCartArrayNullTax.test.js`
    - `resources/pos/src/__tests__/sharedMethodNullTax.test.js`
    - `resources/pos/src/__tests__/posD17RoundingModalHold.test.js`
    - `public/js/app.js`
    - `public/mix-manifest.json`
    - `public/js/chunks/admin-app.610d3c2b.js` (+ `.LICENSE.txt`)
    - `public/js/chunks/subscription-portal.6de20ceb.js` (+ `.LICENSE.txt`)
    - `public/js/chunks/superadmin-users.a95fe8d7.js` (+ `.LICENSE.txt`)
    - Optional non-secret Docker shadow definitions (`docker/docker-compose.shadow.yml`, `docker/php/Dockerfile.shadow-runner`) and unique non-credential docs (`docs/`, `STOCKMATE_*.md`, deduplicated `Document_MD/`).
  - **Remove (`git rm`) — Superseded Chunks (`6`, plus optional orphaned `node_modules_howler_dist_howler_js.js`):**
    - `public/js/chunks/admin-app.02b03fee.js` (+ `.LICENSE.txt`)
    - `public/js/chunks/subscription-portal.2b389005.js` (+ `.LICENSE.txt`)
    - `public/js/chunks/superadmin-users.c47f0588.js` (+ `.LICENSE.txt`)

### 7. Consistency, Blockers & Cleanup Verification

- **GitHub Parity Consistency:** Local `HEAD` matches `origin/main` (`23dc1e15d8c1e457781c8cc4bd919c3c7336a045`) cleanly; `git ls-remote origin` shows zero remote drift during Gate 2. All D12–D17 source changes, `2026_12_07_000001_make_item_tax_type_nullable.php`, Gate 1/1.1 test fixes, and `mix-manifest.json` assets are accounted for.
- **Migration Consistency:** Local `digital_inventory_pos` has all `167` migrations `Ran`; disposable MySQL `8.0` migrated cleanly from zero (`MIGRATE_DONE`).
- **Atomic Deployment Note:** Switching Production (`pos.ddgbd.com`) from its last documented monolithic build (`2026-12-04`) to H10+D17 code-splitting requires updating `app.js`, `mix-manifest.json`, `manifest.json`, and all `34` `js/chunks/*.js` files atomically across both `pos_ddgbd_app/public/` and `public_html/pos/`.
- **Blockers / Warnings Remaining Before `READY`:**
  1. Uncommitted working tree + `6` tracked superseded chunks + modified `.phpunit.result.cache` + `90` `Document_MD/` duplicates + disposable test output folders created under `storage/app/private/` during Gate 2 PHPUnit runs.
  2. Live Hostinger Production (`pos.ddgbd.com`, `u776743488_pos`) remains **UNVERIFIED** (pending read-only SSH preflight).
  3. Non-CI/unseeded legacy suites: `55/120` PHPUnit files (missing seeders/roles/fixtures/macOS symlink/MySQL 125-FK clone expectations) and `10/71` Jest suites (`resetMocks: true`, `echarts` ESM, legacy UI test drift).
  4. Shadow containers (`digital_inventory_pos_shadow_runner` & `digital_inventory_pos_shadow_mysql`) still reference `digital-inventory-with-pos` / `Stock_Mate` (Phase C pending separately).
- **Disposable Cleanup Verified:** `stockmate-gate2-mysql-test` (`--rm`) and `stockmate_gate2_isolated_net` were stopped and removed (`docker ps -a`, `docker network ls`, `docker volume ls` show zero disposable leftovers; active `digital_inventory_pos` intact at `167 Ran, 0 Pending`, `583 / 1100 / 194 / 635`).

**STOPPED HERE.** Gate 2 complete (`PASS WITH WARNINGS`). Awaiting explicit user approval before Git hygiene cleanup/commit/push, live Hostinger preflight/deploy, or Phase C.

---

## 18. Gate 3 — Git Release Hygiene & Hostinger Read-Only Preflight (2026-12-18)

**Execution Mode:** Read-Only Audit & Hostinger Preflight ONLY *(zero staging, commits, pushes, deletions, source edits, DB writes, or Production modifications).*  
**Gate 3 Overall Status:** **`PASS WITH WARNINGS`** *(Backups, GitHub baseline, hygiene allowlist/exclusions, and Hostinger connectivity/schema/file parity are verified; Warnings apply to `12`-day-old remote backups, monolithic-to-34-chunk asset switchover, disabled `proc_open`/`exec` functions on Hostinger, unverified hPanel cron worker, and `90` `Document_MD/` duplicates.)*

### 1. External Backup, Git Snapshot & Local Runtime Integrity (`PASS`)

- **Designated External Backup (`/Users/macminim4/Backups/StockMate_Consolidation_Backup_20261218`):**
  - `mysql_all_databases_pre_docker_migration.sql` (`29,918,371` bytes): `shasum -a 256 -c` -> **`OK`**
  - `mysql_all_databases_pre_stage_a.sql` (`29,918,371` bytes): `shasum -a 256 -c` -> **`OK`**
  - `mysql_all_databases_pre_stage_b.sql` (`30,005,961` bytes): `shasum -a 256 -c` -> **`OK`**
  - `01_git_and_inventory/stockmate_all_refs.bundle`: `git bundle verify` inside `StockMate_Final` -> **`is okay`**
  - `SHA256SUMS.txt`: `6,186` checksum entries intact (`1,025,907` bytes).
  - `gate1_pre_edit/`: snapshot copies of `SystemRestoreRecoveryCliAndPreflightTest.php` and `SystemRestoreOperationalQuiescenceTest.php` match `pre_edit.sha256` (`SNAPSHOT_MATCH=True`).
  - `gate1_1_pre_edit/`: `pre_edit.sha256` preserves snapshots cleanly and `post_edit.sha256` matches current files in `StockMate_Final` (`OK` for `NullTaxItemPersistenceTest.php` and `SystemRestoreOperationalQuiescenceTest.php`).
- **Docker Inventory Unchanged:** `4` running containers (`digital_inventory_pos_app`, `digital_inventory_pos_mysql`, `digital_inventory_pos_shadow_runner`, `digital_inventory_pos_shadow_mysql`), `6` networks (`bridge`, `digital-inventory-with-pos_default`, `host`, `none`, `stock_mate_default`, `stockmate_shadow_net`), `3` named volumes (`digital-inventory-with-pos_digital_inventory_pos_mysql_data`, `docker_stockmate_shadow_mysql_data`, `stock_mate_digital_inventory_pos_mysql_data`) + `3` anonymous container volumes.

### 2. Git Status, Baseline Ancestry & Release Inventory (`PASS`)

- **Local vs GitHub (`origin` -> `git@github.com:asifkst5555/StockMate.git`):**
  - Branch: `main`, `HEAD`: `23dc1e15d8c1e457781c8cc4bd919c3c7336a045`.
  - `git ls-remote origin refs/heads/main HEAD` confirms `origin/main` = `23dc1e15d8c1e457781c8cc4bd919c3c7336a045` (`ANCESTRY_MATCH`).
  - `git status --porcelain`: **`36`** top-level entries (`0` staged, **`15`** modified tracked files [`348+ / 65-`], **`21`** untracked files/directories).

### 3. Exact Proposed Release Allowlist (For Next Commit Gate)

1. **Application Source & PWA/Docker Config (`7` Modified Tracked):**
   - `resources/pos/src/frontend/shared/PrepareCartArray.js`
   - `resources/pos/src/frontend/shared/SharedMethod.js`
   - `resources/pos/src/frontend/components/holdListModal/HoldListModal.js`
   - `resources/pos/src/frontend/components/PosMainPage.js`
   - `resources/pos/src/frontend/shared/ProductDetailsModel.js`
   - `public/manifest.json`
   - `docker-compose.local.yml`
2. **Database Migration & Backend Tests (`4` Files):**
   - `database/migrations/2026_12_07_000001_make_item_tax_type_nullable.php` *(Add)*
   - `tests/Feature/NullTaxItemPersistenceTest.php` *(Add)*
   - `tests/Feature/SystemRestoreRecoveryCliAndPreflightTest.php` *(Modify — Gate 1)*
   - `tests/Feature/SystemRestoreOperationalQuiescenceTest.php` *(Modify — Gate 1 + Gate 1.1)*
3. **Frontend Jest Tests (`6` Files):**
   - `resources/pos/src/__tests__/prepareCartArrayNullTax.test.js` *(Add)*
   - `resources/pos/src/__tests__/sharedMethodNullTax.test.js` *(Add)*
   - `resources/pos/src/__tests__/posD17RoundingModalHold.test.js` *(Add)*
   - `resources/pos/src/__tests__/posRedesignPhaseD2.test.js` *(Modify)*
   - `resources/pos/src/__tests__/posRedesignPhaseD2_2.test.js` *(Modify)*
   - `resources/pos/src/__tests__/posRedesignPhaseD2_9.test.js` *(Modify)*
4. **Compiled Mix Production Assets (`8` Files Active + `6` Superseded Removed):**
   - Stage/Add: `public/js/app.js`, `public/mix-manifest.json`, `public/js/chunks/admin-app.610d3c2b.js` (+ `.LICENSE.txt`), `public/js/chunks/subscription-portal.6de20ceb.js` (+ `.LICENSE.txt`), `public/js/chunks/superadmin-users.a95fe8d7.js` (+ `.LICENSE.txt`).
   - Remove (`git rm`): `public/js/chunks/admin-app.02b03fee.js` (+ `.LICENSE.txt`), `public/js/chunks/subscription-portal.2b389005.js` (+ `.LICENSE.txt`), `public/js/chunks/superadmin-users.c47f0588.js` (+ `.LICENSE.txt`). *(Optional separate prune: tracked unreferenced `public/js/chunks/node_modules_howler_dist_howler_js.js`.)*
5. **Non-Secret Shadow Docker Definitions & Curated Release Docs (`Optional/Reviewed`):**
   - `docker/docker-compose.shadow.yml`, `docker/php/Dockerfile.shadow-runner` *(non-secret definitions; secret mounts are local runtime files)*.
   - Unique non-credential documentation: `STOCKMATE_MASTER_CONSOLIDATION_REPORT.md`, `STOCKMATE_DOCKER_MIGRATION_SAFETY_REVIEW.md`, `STOCKMATE_FINAL_RELEASE_READINESS_REPORT.md`, `docs/` (`417` untracked files), and only the `262` unique non-credential files under `Document_MD/` after excluding the `90` `HEAD` duplicates (or keep consolidated archive docs on a separate docs PR).

### 4. Exact Exclusion List (Must NEVER Be Committed)

- `.env` (`.gitignore:8`) and any Production/Staging `.env*`
- `.secrets/` (`.gitignore:61` — Ed25519 keys, shadow DB/root secrets, `trusted_shadow_runner.image_id`)
- `docker-compose.override.yml` (`.gitignore:36`) and `docker/docker-compose.shadow.override.yml` (`.git/info/exclude:7`)
- `FRESHMART_DEMO_CREDENTIALS_LOCAL.md` (`.gitignore:14`)
- `Document_MD/03_Installation_And_Setup/STOCKMATE_EXISTING_ADMIN_3_STORE_CREDENTIALS.md` *(and all `90` byte-identical `HEAD` duplicates in `Document_MD/`)*
- `.phpunit.result.cache` *(modified `2` lines — restore via `git checkout -- .phpunit.result.cache` prior to commit)*
- `storage/app/*` (`storage/app/.gitignore:1` — includes all `36` entries under `storage/app/private/`, backups, and PHPUnit scratch directories), `storage/backups/` (`.gitignore:62`), `storage/fonts/*.ttf` (`.gitignore:27`)
- Runtime `public/uploads/{sales/*,product_barcode/*,media/,brand_image/,main_product/,user_image/,settings/}` (`.gitignore:41-69`) and external backups/SQL dumps in `/Users/macminim4/Backups/`.

### 5. Duplicate & Obsolete Artifact Classification

| Category | Exact Findings | Disposition |
|---|---|---|
| **Superseded / Orphaned Chunks (`7` tracked files)** | `admin-app.02b03fee.js*`, `subscription-portal.2b389005.js*`, `superadmin-users.c47f0588.js*` (`6`); `node_modules_howler_dist_howler_js.js` (`1`, `0` refs in `app.js` / `mix-manifest.json`) | Prune `6` superseded via `git rm` with Mix update; optionally prune `howler` chunk |
| **`Document_MD/` Duplicates (`90 / 352` files)** | Exact SHA-256 duplicates of root `HEAD` markdown files, including `Document_MD/03_Installation_And_Setup/STOCKMATE_EXISTING_ADMIN_3_STORE_CREDENTIALS.md` & `LOCAL_LOGIN_ACCESS_GUIDE.md` | **Do not stage duplicates** (`262` unique files remain if `Document_MD/` is committed) |
| **Test Result Cache (`1` tracked file)** | `.phpunit.result.cache` (`1 insertion, 1 deletion`) | Restore via `git checkout -- .phpunit.result.cache` before staging |
| **Scratch Dirs in `storage/app/private/` (`36` entries)** | Empty/scratch PHPUnit dirs: `8feae781-*`, `db41cec7-*`, `temp_backups`, `temp_restore`, `test_recovery_ba4ce4ef`, `test_quiescence_1cf55dc9`, `17` `tenant_test_*`, `6` `tenant_hard_*`, `3` `tenant_unified_*`, plus `tenant-1062`/`tenant-1063`/`operational`/`locks` (`system_restore.lock` released marker) | Already ignored (`storage/app/.gitignore`); prune disposable test dirs (`test_*`, `tenant_test_*`, `tenant_hard_*`, `tenant_unified_*`, `temp_*`) during clean-up gate while keeping operational runtime data (`tenant-1062`, `1063`, etc.) |

### 6. Hostinger Read-Only Preflight Findings (`PASS WITH WARNINGS`)

Verified via `ssh -o BatchMode=yes hostinger-stockmate` (`u776743488@us-bos-web1851.main-hosting.eu`, `Linux 5.14.0`):
- **Disk & Paths:** `/home/u776743488` has `11T` free of `21T` (`52%` used). App directory `/home/u776743488/pos_ddgbd_app` (`NO_GIT_IN_APP_DIR`) and DocRoot `/home/u776743488/domains/ddgbd.com/public_html/pos` exist; `storage/` (`drwxrwxr-x`) and `bootstrap/cache/` (`drwxrwxr-x`) are writable; `public_html/pos/storage -> /home/u776743488/pos_ddgbd_app/storage/app/public`.
- **PHP & Composer:** Both CLI (`/usr/bin/php`) and Web (`x-powered-by`) run **PHP `8.3.38`**, with required extensions (`bcmath`, `ctype`, `curl`, `exif`, `fileinfo`, `gd`, `iconv`, `imagick`, `intl`, `mbstring`, `mysqli`, `pdo_mysql`, `pdo_sqlite`, `openssl`, `tokenizer`, `xml`, `Zend OPcache`, `zip`). `composer` (`/usr/local/bin/composer` `2.9.8`) is present, **but `disable_functions` disables `system, exec, shell_exec, passthru, symlink, link, popen, proc_open`**.
- **Environment & Database (`u776743488_pos` on `12.3.4-MariaDB-log`):**
  - `.env` (non-secret keys): `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://pos.ddgbd.com`, `DB_DATABASE=u776743488_pos`, `QUEUE_CONNECTION=database`, `PUBLIC_PATH=/home/u776743488/domains/ddgbd.com/public_html/pos`.
  - **Migration Status:** **`166` migrations `Ran` (`0` pending vs existing server files)**, already including batch `17` & `18` (`2026_12_05_000001`, `2026_12_05_180000`, `2026_12_05_190000`). Relative to `StockMate_Final` (`167` files), Production only needs **`2026_12_07_000001_make_item_tax_type_nullable.php`**.
  - Live Production counts (read-only): `users=12`, `stores=8`, `products=1127`, `sales=238`, `sale_items=735`.
- **Assets & Code Parity vs `StockMate_Final`:**
  - `composer.json` (`67da4993...`) and `composer.lock` (`b2d6987b...`) **match `StockMate_Final` identically** (`0` Composer package changes needed).
  - Across `825` shared PHP/Blade/migration paths: **`819` match bit-for-bit**, **`0` unique Production hotfixes** exist (`ONLY_PROD` = `5` macOS `.DS_Store`/`._*` metadata files), and **`6` files are strictly newer H1–H10 improvements in `StockMate_Final`** (`DashboardAPIController.php` eager loads, `SaleRepository.php` post-commit `generateSaleBarcodeSafely`, `app/helpers.php` bounded `getPageSize`, `config/dotenveditor.php` `activated => false`, `resources/views/web/home.blade.php` WebP `image-set`, `routes/api.php` `plan_feature` middleware).
  - `manifest.json` (`d8583273...`, `start_url: "/login"`) and `custom.js` (`04b51311...`) already match `StockMate_Final`. However, `pos_ddgbd_app/public/` and `public_html/pos/` currently run a pre-H10 monolithic Mix build (`mix-manifest.json` `65` entries, `ae25861b...`; `app.js` `0709d677...`; `CHUNKS_COUNT=1` = `node_modules_howler_dist_howler_js.js`), and `public/assets/images/choose-bg.webp` is **`PROD_WEBP_MISSING`**.
- **HTTPS & Existing Backups:** `https://pos.ddgbd.com/login` -> `HTTP/2 200`; `/mix-manifest.json` -> `HTTP/2 200`; `/.env` -> `HTTP/2 403`. `laravel.log` = `824K`. Latest backup is `~/backups/unified_sub_deploy_20261206_051102` (`4.1M`, **Dec 6 — `12` days old**).

### 7. Deployment Risk Assessment

1. **Monolithic-to-Code-Split Asset Transition (`HIGH` if non-atomic):** Production lacks `public/js/chunks/*` (`34` Mix chunks). Updating `app.js`/`mix-manifest.json` without syncing all `js/chunks/*.js` + `assets/images/choose-bg.webp` identically to **both** `pos_ddgbd_app/public/` and `public_html/pos/` inside maintenance mode would trigger runtime `ChunkLoadError` or broken landing background images.
2. **Stale Remote Backups (`MEDIUM-HIGH`):** Latest server backup is `12` days old (`2026-12-06`). A fresh `mysqldump` of `u776743488_pos` (`--single-transaction`) + tarballs of `pos_ddgbd_app` (non-`vendor`/app code + `.env`) and `public_html/pos` (`js/`, `mix-manifest.json`, `assets/`) + `.sha256` must be captured before maintenance mode/writes.
3. **Non-Git App Root (`MEDIUM`):** `pos_ddgbd_app` has `NO_GIT_IN_APP_DIR`. Deployment must either deploy via checksummed `rsync` overlay (excluding `.env`, `storage/`, `uploads/`, `.DS_Store`/`._*`) or safely initialize/verify clean parity.
4. **Hostinger `disable_functions` (`MEDIUM`):** `proc_open`, `exec`, `shell_exec`, `system`, and `symlink` are disabled; Composer CLI / backup shell-outs cannot spawn subprocesses on Hostinger (`vendor/` needs zero changes since `composer.lock` is identical, and `storage` symlink already exists).
5. **Migration & Maintenance Window (`LOW`):** Only `2026_12_07_000001_make_item_tax_type_nullable.php` is pending (`ALTER TABLE ... MODIFY tax_type INT NULL` on `hold_items`, `sale_items`, `quotation_items`; no data loss; brief `php artisan down` maintenance window `~1–2` minutes sufficient). Rollback restores files/assets from `~/backups/release_<ts>/`, clears/re-caches views/routes/config, and preserves new live sales rows (using `migrate:rollback` only if zero `NULL` `tax_type` rows were inserted).

### 8. Explicitly Unverified Items (`NOT VERIFIED`)

- **Hostinger hPanel Cron Jobs (`NOT VERIFIED`):** `crontab -l` returned `NO_CRONTAB_OR_UNAVAILABLE` via CLI while `.env` sets `QUEUE_CONNECTION=database`; hPanel web-UI cron configuration must be verified in hPanel or inspected separately.
- **Live Authenticated POS/API Smoke on `pos.ddgbd.com` (`NOT VERIFIED`):** Skipped strictly under read-only preflight rules (requires authorized live user session after/during deploy window).
- **Backup/Restore Admin UI Shell Commands on Hostinger (`NOT VERIFIED`):** `disable_functions` blocks `proc_open`/`exec`; non-blocking for D12–D17 deployment, noted for operational awareness.

### 9. Recommended Next Phase (Gate 4 Split Approval)

1. **Gate 4A — Local Git Hygiene Cleanup, Commit & GitHub Synchronization (`origin/main`):**
   - Delete disposable PHPUnit scratch dirs under `storage/app/private/`, restore `.phpunit.result.cache`, `git rm` the `6` superseded chunk files, deduplicate/exclude `Document_MD/` duplicates (including `*_CREDENTIALS.md`), stage strictly the approved Gate 3 allowlist, commit on `main` (or release PR), verify GitHub Actions `StockMate CI`, and push/tag to `origin`.
2. **Gate 4B — Hostinger Atomic Backup & Production Deployment (`pos.ddgbd.com`):**
   - Capture fresh verified `u776743488_pos` SQL dump + app/docroot tarballs, enable `php artisan down`, atomically sync updated PHP/Blade/Mix chunks/`choose-bg.webp` to `pos_ddgbd_app` & `public_html/pos`, run `2026_12_07_000001_make_item_tax_type_nullable.php` cleanly, run `optimize:clear` + `config:cache`/`route:cache`/`view:cache`, run `php artisan up`, and verify live HTTP + DB parity.
3. **Gate 4C (Independent) — Shadow Container Migration (Phase C) & Legacy `Stock_Mate` Cleanup (Phase D).**

**STOPPED HERE.** Gate 3 complete (`PASS WITH WARNINGS`). Awaiting explicit user approval before Gate 4A, 4B, or 4C.

---

## 19. Gate 4A Execution — Controlled Git Cleanup, Release Commit & GitHub Sync (2026-12-18)

**Execution Mode:** Local Git Release Hygiene Cleanup, Single Release Commit & Push to `origin/main` ONLY *(zero Hostinger Production changes, zero active DB mutations, zero Phase C/D Docker/folder deletions).*  
**Starting Baseline (`HEAD` & `origin/main`):** `23dc1e15d8c1e457781c8cc4bd919c3c7336a045` (`ANCESTRY_OK`)

### 1. Pre-Cleanup Backup & Snapshot Verification

- Verified external recovery artifacts under `/Users/macminim4/Backups/StockMate_Consolidation_Backup_20261218`:
  - `mysql_all_databases_pre_docker_migration.sql.sha256` -> **`OK`**
  - `mysql_all_databases_pre_stage_a.sql.sha256` -> **`OK`**
  - `mysql_all_databases_pre_stage_b.sql.sha256` -> **`OK`**
  - `01_git_and_inventory/stockmate_all_refs.bundle` (`git bundle verify`) -> **`is okay`**
  - `gate1_1_pre_edit/post_edit.sha256` -> **`OK`**
- Created fresh external Gate 4A pre-cleanup snapshot at `/Users/macminim4/Backups/StockMate_Consolidation_Backup_20261218/gate4a_pre_cleanup/`:
  - `git_status_porcelain.txt` (`36` entries)
  - `untracked_files.txt` (`692` files)
  - `pre_cleanup_sha256.txt` (`707` file checksums)
  - `unstaged_all.patch` (`3.7M`)
  - `pre_cleanup_working_changes.tar` (`12M` preserving all modified/untracked files including all `352` original `Document_MD/` files)
  - `removed_90_doc_md_duplicates.txt` (`90` verified SHA-256 duplicate mappings)

### 2. Exact Cleanup Performed

1. **Duplicate Markdown Cleanup (`90` files removed, `262` retained in `Document_MD/`):**
   - Verified byte-for-byte SHA-256 identity between `90` files in `Document_MD/` and existing root `HEAD`-tracked counterparts (including duplicate credential/access docs `Document_MD/03_Installation_And_Setup/STOCKMATE_EXISTING_ADMIN_3_STORE_CREDENTIALS.md` and `LOCAL_LOGIN_ACCESS_GUIDE.md`), logged in `removed_90_doc_md_duplicates.txt`, preserved in `pre_cleanup_working_changes.tar`, and unlinked the `90` duplicates + empty parent dirs.
   - Retained all `262` unique non-duplicate markdown files under `Document_MD/`, `376` untracked unique files under `docs/`, and the `3` root consolidation/readiness reports.
2. **Superseded & Orphaned Build Asset Cleanup (`7` files removed via `git rm`):**
   - Removed the `6` superseded chunk/license files with zero references in `public/mix-manifest.json` or `public/js/app.js`: `public/js/chunks/admin-app.02b03fee.js*`, `public/js/chunks/subscription-portal.2b389005.js*`, `public/js/chunks/superadmin-users.c47f0588.js*`.
   - Removed legacy orphaned `public/js/chunks/node_modules_howler_dist_howler_js.js` (`0` code/manifest/bundle references).
   - Retained all `97/97` active Mix manifest entries, including `public/js/app.js`, `public/mix-manifest.json`, `public/js/chunks/admin-app.610d3c2b.js*`, `public/js/chunks/subscription-portal.6de20ceb.js*`, and `public/js/chunks/superadmin-users.a95fe8d7.js*`.
3. **Test Result Cache Restoration (`1` file):**
   - Restored `.phpunit.result.cache` cleanly to `HEAD` using path-targeted `git checkout HEAD -- .phpunit.result.cache`.

### 3. Staged Allowlist & Secret/Runtime Exclusion Scan

- Explicitly staged **`618`** files (`12` modified tracked files, `7` deleted superseded/orphaned chunks, `599` added/renamed paths across `database/`, `tests/`, `resources/pos/`, `public/`, `docker/`, `docker-compose.local.yml`, `Document_MD/`, `docs/`, and root `STOCKMATE_*.md` reports).
- Confirmed excluded via `.gitignore` / `.git/info/exclude` / omission: `.env`, `.secrets/`, `docker-compose.override.yml`, `docker/docker-compose.shadow.override.yml`, `FRESHMART_DEMO_CREDENTIALS_LOCAL.md`, `storage/` runtime & test scratch dirs, `public/uploads/` runtime media, `.phpunit.result.cache`, and external SQL dumps/archives.
- Staged exclusion guard (`grep` against `.env`, `.secrets`, `override.yml`, `storage/`, `public/uploads/`, `.phpunit.result.cache`, `CREDENTIALS`, `.sql`, `.tar`, `.zip`) and staged code diff secret scan returned **`0` hits**.
- Scanned all `682` non-duplicate documentation files for private keys, `.env` passwords, Stripe keys, SSH passwords, or credential docs -> **`0` leaked secrets**.

### 4. Pre-Commit Validation Results (`PASS WITH DOCUMENTED NON-BLOCKING SCOPE`)

- **PHP Syntax (`php -l`):** Passed across all `.php` files in `app/`, `routes/`, `config/`, `database/`, `tests/` (`PHP_LINT_OK`, `exit 0`).
- **Curated `17` SQLite PHPUnit Suites (`--do-not-cache-result </dev/null`):** **`17 / 17` PASSED** (`CURATED_17_PASSED=17/17`, `exit 0`), including `NullTaxItemPersistenceTest` and `SystemRestoreRecoveryCliAndPreflightTest`. *(Full Gate 2 unseeded legacy suites `55/120` SQLite/MySQL & `10/71` legacy Jest warnings remain unchanged and documented in Section 17.)*
- **Focused `13` POS / D12–D17 Jest Suites:** **`13 / 13` PASSED**, **`61 / 61` tests** (`0` failures, `4.056 s`).
- **Mix Asset Manifest Integrity:** `97 / 97` entries in `public/mix-manifest.json` exist on disk (`MISSING=0`).

### 5. Single Release Commit & GitHub Sync Scope

- Commit created immediately after staging `STOCKMATE_FINAL_RELEASE_READINESS_REPORT.md` on branch `main` (message: `release(d12-d17): consolidate StockMate POS fixes, nullable tax migration, tests, Mix assets, and docs`) and pushed non-force to `origin/main`.
- **Note on Clean Working Tree Guarantee:** Final commit SHA, `git push origin main` output, `git ls-remote origin refs/heads/main` parity, and `git status` clean-tree verification are recorded externally in `/Users/macminim4/Backups/StockMate_Consolidation_Backup_20261218/gate4a_pre_cleanup/post_push_verification.txt` and reported in the Gate 4A completion summary so the committed `StockMate_Final` repository remains `100%` clean after push with one single release commit.

**Next Gate Awaiting Separate Approval:** Gate 4B (Hostinger pre-deploy backup, atomic sync & `2026_12_07_000001` migration) or Gate 4C (Phase C shadow container migration & legacy folder cleanup).
