# StockMate Master Consolidation & Cleanup Report

**Date:** 2026-12-18  
**Status:** **CONSOLIDATED & VALIDATED (2 Docker-dependent paths safely retained pending container migration)**

---

## 1. Canonical Folder Location

- **Canonical Development Repository:** `/Users/macminim4/Projects/StockMate_Final`
- **Repository Type:** Standalone Git repository (cloned from the verified complete Git bundle `stockmate_all_refs.bundle`, with zero worktree links to `Stock_Mate` and zero `.git/objects/info/alternates` dependencies).

---

## 2. GitHub Repository & Exact Baseline Commit

- **Official Remote (`origin`):** `git@github.com:asifkst5555/StockMate.git` (fetch & push)
- **Baseline (`main` & `origin/main`):** `23dc1e15d8c1e457781c8cc4bd919c3c7336a045` (`Merge pull request #19 from asifkst5555/fix/h10-5-2-2-d6-npm-lockfile-repair`)
- **Preserved Git Refs:**
  - `32` local branches (`main`, `release/pos-redesign-only`, `release/h1-production-parity`, `verify/h10-5-2-2-d8-post-merge`, `verify/h10-5-2-2-d-post-merge`, `feat/*`, `fix/*`, `audit/*`)
  - `22` remote-tracking refs under `refs/remotes/origin/*` (matching `Stock_Mate`'s `origin` refs, including `origin/HEAD -> origin/main`)
- **Git Rules Honored:** No commits, pushes, merges, PRs, or deployments were performed.

---

## 3. Preserved D12–D17 Files & Assets

All D12–D17 uncommitted source changes, migrations, tests, and valid compiled build artifacts from `Stock_Mate_H10_5_2_2_D8_Verify` were preserved and verified byte-for-byte via SHA-256 against the source worktree:

| Category | Relative Path | Status |
|---|---|---|
| Frontend POS Logic | `resources/pos/src/frontend/shared/PrepareCartArray.js` | Preserved (`M`, SHA-256 match) |
| Frontend POS Logic | `resources/pos/src/frontend/shared/SharedMethod.js` | Preserved (`M`, SHA-256 match) |
| Frontend POS Logic | `resources/pos/src/frontend/components/holdListModal/HoldListModal.js` | Preserved (`M`, SHA-256 match) |
| Frontend POS Logic | `resources/pos/src/frontend/components/PosMainPage.js` | Preserved (`M`, SHA-256 match) |
| Frontend POS Logic | `resources/pos/src/frontend/shared/ProductDetailsModel.js` | Preserved (`M`, SHA-256 match) |
| Database Migration | `database/migrations/2026_12_07_000001_make_item_tax_type_nullable.php` | Preserved (`??`, SHA-256 match) |
| Backend Feature Test | `tests/Feature/NullTaxItemPersistenceTest.php` | Preserved (`??`, SHA-256 match) |
| Frontend Jest Tests (New) | `resources/pos/src/__tests__/prepareCartArrayNullTax.test.js` | Preserved (`??`, SHA-256 match) |
| Frontend Jest Tests (New) | `resources/pos/src/__tests__/sharedMethodNullTax.test.js` | Preserved (`??`, SHA-256 match) |
| Frontend Jest Tests (New) | `resources/pos/src/__tests__/posD17RoundingModalHold.test.js` | Preserved (`??`, SHA-256 match) |
| Frontend Jest Tests (Updated) | `resources/pos/src/__tests__/posRedesignPhaseD2.test.js` | Preserved (`M`, SHA-256 match) |
| Frontend Jest Tests (Updated) | `resources/pos/src/__tests__/posRedesignPhaseD2_2.test.js` | Preserved (`M`, SHA-256 match) |
| Frontend Jest Tests (Updated) | `resources/pos/src/__tests__/posRedesignPhaseD2_9.test.js` | Preserved (`M`, SHA-256 match) |
| Production Build Entry | `public/js/app.js` | Preserved & rebuilt via `npm run prod` (`M`, SHA-256 match) |
| Production Mix Manifest | `public/mix-manifest.json` | Preserved & rebuilt (`M`, 97/97 entries resolve, SHA-256 match) |
| Active Admin Chunk | `public/js/chunks/admin-app.610d3c2b.js` (+ `.LICENSE.txt`) | Preserved (`??`, SHA-256 match) |
| Stale D12/D14 Chunks | `admin-app.39c3e21b.js*`, `admin-app.d483ad22.js*` | Excluded |

*(Note: `origin/main`-tracked `public/js/chunks/admin-app.02b03fee.js` and `.LICENSE.txt` remain at their `23dc1e1` state unreferenced by `public/mix-manifest.json`, superseded by `admin-app.610d3c2b.js*`.)*

---

## 4. Documentation & Configuration Consolidation Summary

All unique `.md` reports and `deployment-manifest.json` files across all 61 original entries were inventoried (`742` unique `.md` content hashes), deduplicated by SHA-256 hash, checked for secrets/private keys (`0` private key matches), and organized cleanly:

| Location in `StockMate_Final` | File Count | Contents |
|---|---:|---|
| Root & `docs/` (baseline `origin/main`) | 109 `.md` + QA screenshots | Existing tracked baseline reports and `docs/FRESHMART_IMAGE_SOURCE_MANIFEST.md` |
| `Document_MD/` | 352 files | Structured documentation tree from `Stock_Mate/Document_MD/` (`FRESHMART_DEMO_CREDENTIALS_LOCAL.md` excluded per `.gitignore` and stored in external backup only) |
| `docs/audits/` | 87 files | H10 audit reports, `stockmate_system_audit/`, D9/D11/D13/D16 audits, readiness audits |
| `docs/implementation/` | 185 files | H10 implementation/verification reports, D2–D8, D10, D12, D14, D15, D17 reports, `PHASE_5H_*`, `DYNAMIC_FORM_FIELD_*` |
| `docs/deployment/` | 33 files | Deployment reports, `PHASE_I_*`, `PHASE_J_*`, `POS_SUBDOMAIN_*`, and unique `README.md` / `deployment-manifest.json` files from deployment overlay packages |
| `docs/archive/` | 71 files | `Reference_POS_Audit/` and `HISHNA_*` / `LOUNGE_BY_HISHNA_*` client-specific archival reports |

### Configuration Review Decisions (Phase 4)
1. **`public/manifest.json` (`"start_url": "/login"`):** Updated from `"/app"` to `"/login"`. Evidence: `routes/web.php:28-30` mounts the React SPA at `/login` while `routes/web.php:53-55` issues a `301` redirect from `/app` to `/login`, and `resources/pos/public/manifest.json:21` already uses `"/login"`.
2. **`docker-compose.local.yml`:** Added `environment: PHP_CLI_SERVER_WORKERS: 4` from `Stock_Mate` for local `php artisan serve` concurrency; isolated strictly to local Docker.
3. **`docker/docker-compose.shadow.yml` & `docker/php/Dockerfile.shadow-runner`:** Preserved from `Stock_Mate` for the isolated `stockmate_shadow_net` test runner. Runtime `.secrets/*` referenced by `docker-compose.shadow.yml` remain excluded from Git and stored in the external backup.
4. **Hostinger Production Separation:** `.env`, `.secrets/`, `pos.ddgbd.com/`, and DB dumps remain strictly excluded from `StockMate_Final`. `.env.example` and `Document_MD/10_Deployment_And_DevOps/HOSTINGER_*.md` preserve Hostinger production configuration templates separately from local Docker.

---

## 5. Validation Results (Inside `StockMate_Final`)

| Check | Scope & Environment | Result |
|---|---|---|
| **PHP Syntax (`php -l`)** | All `.php` files in `app/`, `config/`, `database/`, `routes/`, `tests/` | **PASS** (`ALL_PHP_SYNTAX_OK`) |
| **Composer Validation** | `composer validate --no-interaction` | **PASS** (`composer.json` is valid; 2 pre-existing warnings: `composer.lock` out of date and `version` field present) |
| **PHPUnit Suites** | 16 suites (`DatabaseIsolationGuardTest`, `NullTaxItemPersistenceTest`, and all 14 `.github/workflows/ci.yml` SQLite suites) | **PASS** (`16/16` suites, `105` tests, `536` assertions) |
| **Focused POS / D12–D17 Jest** | 13 suites under Node `v22.23.5` / npm `10.9.9` (`SKIP_PREFLIGHT_CHECK=true CI=true`) | **PASS** (`13/13` suites, `63/63` tests in `3.303 s`) |
| **Full Jest Suite** | All 71 suites in `resources/pos/src/__tests__` | **`61 passed, 10 failed` suites (`321 passed, 23 failed, 344 total` tests)** — identical `10/10` failures (`23 failed, 15 passed, 38 total`) reproduced in source worktree `Stock_Mate_H10_5_2_2_D8_Verify` (**0 consolidation regressions**) |
| **Production Build (`npm run prod`)** | Node `v22.23.5` / npm `10.9.9` | **PASS** (`0` errors, `4` pre-existing `autoprefixer` `color-adjust` warnings; `97/97` `mix-manifest.json` entries resolve; SHA-256 matches `D8_Verify`) |
| **Disposable MySQL 8 Migration Reversibility** | Ephemeral `mysql:8.0` container (`stockmate-final-d17-verify-mysql`, `127.0.0.1:13307`, `--rm` deleted after test) | **PASS** — full migrations applied; `hold_items`/`sale_items`/`quotation_items.tax_type` verified `Null: YES` after `up()`, `Null: NO` after `migrate:rollback --step=1`, and `Null: YES` after re-`up()` |
| **Post-Cleanup Verification** | `NullTaxItemPersistenceTest`, `DatabaseIsolationGuardTest`, and 3 D12–D17 Jest suites re-run after folder cleanup | **PASS** (`2+17` PHPUnit tests, `12` Jest tests) |
| **Production DB Isolation** | All checks ran against SQLite `:memory:` or ephemeral Docker `mysql:8.0` | **CONFIRMED** — zero production database access |

### Classification of the 10 Pre-Existing Failing Jest Suites
1. `phase2AnalyticsDashboard.test.js` — **Environment/ESM issue:** `echartsPieCore.js` imports `echarts/core` ESM (`export *`), unhandled by CRA Jest `transformIgnorePatterns` (pre-existing after H10.4.3).
2. `productsSearchToolbar.test.js` — **Test configuration issue:** CRA `resetMocks: true` clears module-level `jest.fn()` action mock returns before each test (`Actions must be plain objects`).
3. `globalOrangeSearchFilterUi.test.js` — **Test configuration issue:** CRA `resetMocks: true` clears action mock returns.
4. `settingsStoreProfileSeparation.test.js` — **Test configuration issue:** CRA `resetMocks: true` clears action mock returns.
5. `hishnaVariationWarehouseStockDisplay.test.js` — **Test configuration issue:** CRA `resetMocks: true` clears action mock returns.
6. `storeSettingsLogoUpload.test.js` — **Pre-existing failure:** `useHref()` requires `<Router>` context not provided in legacy test (`4` tests).
7. `salesStickyAction.test.js` — **Pre-existing failure:** legacy test expects old `SweetAlert` modal text (`Confirm Sale Deletion`), superseded by `InteractionProvider` in `DeleteSale.js` (`5` tests).
8. `productActionAndQuickPriceUi.test.js` — **Pre-existing failure:** legacy class (`text-info fs-3`) and label (`/Costing/i`) assertions out of sync with `origin/main` UI (`3` tests).
9. `hishnaProductEditWarehouseStock.test.js` — **Pre-existing failure:** warehouse stock fixture/rendering mismatch (`Expected: Restaurant Stock: 0`, `Received: Home Stock: 169`).
10. `phase4B5ImportExportUi.test.js` — **Pre-existing failure / Test configuration issue:** CRA `resetMocks: true` clears `apiConfig` mock returns + UI markup drift (`3` tests).

---

## 6. Every Original Folder Removed (59 Entries)

### A. Redundant Linked Git Worktrees Removed via `git worktree remove` (31)
1. `/Users/macminim4/Projects/Stock_Mate_H10_1_Pagination`
2. `/Users/macminim4/Projects/Stock_Mate_H10_2_Dashboard`
3. `/Users/macminim4/Projects/Stock_Mate_H10_3_Audit`
4. `/Users/macminim4/Projects/Stock_Mate_H10_4_1_RouteSplitting`
5. `/Users/macminim4/Projects/Stock_Mate_H10_4_2_Lodash`
6. `/Users/macminim4/Projects/Stock_Mate_H10_4_3_Audit`
7. `/Users/macminim4/Projects/Stock_Mate_H10_4_3_Implementation`
8. `/Users/macminim4/Projects/Stock_Mate_H10_4_4_Audit`
9. `/Users/macminim4/Projects/Stock_Mate_H10_4_4_Implementation`
10. `/Users/macminim4/Projects/Stock_Mate_H10_4_5_Audit`
11. `/Users/macminim4/Projects/Stock_Mate_H10_4_Audit`
12. `/Users/macminim4/Projects/Stock_Mate_H10_5_1_Moment`
13. `/Users/macminim4/Projects/Stock_Mate_H10_5_2_1_Background`
14. `/Users/macminim4/Projects/Stock_Mate_H10_5_2_2_A_Implementation`
15. `/Users/macminim4/Projects/Stock_Mate_H10_5_2_2_Audit`
16. `/Users/macminim4/Projects/Stock_Mate_H10_5_2_2_B2_Audit`
17. `/Users/macminim4/Projects/Stock_Mate_H10_5_2_2_B_Audit`
18. `/Users/macminim4/Projects/Stock_Mate_H10_5_2_2_B_Implementation`
19. `/Users/macminim4/Projects/Stock_Mate_H10_5_2_2_C1_Implementation`
20. `/Users/macminim4/Projects/Stock_Mate_H10_5_2_2_C_Audit`
21. `/Users/macminim4/Projects/Stock_Mate_H10_5_2_2_D6_Lockfile`
22. `/Users/macminim4/Projects/Stock_Mate_H10_5_2_2_D8_Verify`
23. `/Users/macminim4/Projects/Stock_Mate_H10_5_2_2_D_Verify`
24. `/Users/macminim4/Projects/Stock_Mate_H10_5_2_Audit`
25. `/Users/macminim4/Projects/Stock_Mate_H10_Audit`
26. `/Users/macminim4/Projects/Stock_Mate_H4_Followup`
27. `/Users/macminim4/Projects/Stock_Mate_H5_Security`
28. `/Users/macminim4/Projects/Stock_Mate_H8_Phpunit`
29. `/Users/macminim4/Projects/Stock_Mate_H9_CI`
30. `/Users/macminim4/Projects/Stock_Mate_Main_Verify`
31. `/Users/macminim4/Projects/Stock_Mate_pos_release`

### B. Obsolete Plain Deployment Overlay Folders Removed (28)
*(Verified 100% of source changes represented in `origin/main` and all unique docs/manifests preserved in `StockMate_Final/docs/deployment/` and the external backup.)*
1. `/Users/macminim4/Projects/Stock_Mate_cache_bust_and_sales_delete_package`
2. `/Users/macminim4/Projects/Stock_Mate_default_warehouse_off_fix`
3. `/Users/macminim4/Projects/Stock_Mate_global_in_app_dialog_package`
4. `/Users/macminim4/Projects/Stock_Mate_global_notification_system_package`
5. `/Users/macminim4/Projects/Stock_Mate_global_orange_theme_package`
6. `/Users/macminim4/Projects/Stock_Mate_hishna_inventory_fix`
7. `/Users/macminim4/Projects/Stock_Mate_hishna_pieces_unit_package`
8. `/Users/macminim4/Projects/Stock_Mate_multilingual_pack_size`
9. `/Users/macminim4/Projects/Stock_Mate_notification_sidebar_dropdown_package`
10. `/Users/macminim4/Projects/Stock_Mate_notification_translation_fix_package`
11. `/Users/macminim4/Projects/Stock_Mate_pack_size_ui_fix`
12. `/Users/macminim4/Projects/Stock_Mate_phase_i_deployment_package`
13. `/Users/macminim4/Projects/Stock_Mate_pos_regression_fix`
14. `/Users/macminim4/Projects/Stock_Mate_premium_orange_dropdown_package`
15. `/Users/macminim4/Projects/Stock_Mate_premium_store_switcher_package`
16. `/Users/macminim4/Projects/Stock_Mate_price_management_icon_package`
17. `/Users/macminim4/Projects/Stock_Mate_prod_matched_release`
18. `/Users/macminim4/Projects/Stock_Mate_product_edit_label_fix`
19. `/Users/macminim4/Projects/Stock_Mate_product_workspace_upgrade`
20. `/Users/macminim4/Projects/Stock_Mate_receipt_variation_fix_package`
21. `/Users/macminim4/Projects/Stock_Mate_sidebar_label_wrapping_package`
22. `/Users/macminim4/Projects/Stock_Mate_single_product_pack_size`
23. `/Users/macminim4/Projects/Stock_Mate_single_to_variable_evolution`
24. `/Users/macminim4/Projects/Stock_Mate_store_logo_fix`
25. `/Users/macminim4/Projects/Stock_Mate_variable_product_upgrade`
26. `/Users/macminim4/Projects/Stock_Mate_variation_stock_display_fix`
27. `/Users/macminim4/Projects/Stock_Mate_warehouse_edit_import_fix`
28. `/Users/macminim4/Projects/Stock_Mate_warehouse_inventory_valuation`

---

## 7. Every Original Entry Retained & Why (2 Entries)

`git -C /Users/macminim4/Projects/Stock_Mate worktree list --porcelain` confirms zero remaining linked worktrees (only `Stock_Mate` itself). Two original entries remain temporarily for Docker & operational data safety:

1. **`/Users/macminim4/Projects/Stock_Mate`** (Original Git Repository)
   - **Active Docker dependency:** `digital_inventory_pos_app` (`stock_mate-app`) actively bind-mounts `/Users/macminim4/Projects/Stock_Mate:/var/www/html:rw` (Compose project `stock_mate`, config `/Users/macminim4/Projects/Stock_Mate/docker-compose.local.yml`).
   - **Operational/local-only data:** Holds active `.env`, `.secrets/` (`ed25519_*`, `shadow_db_password.secret`, `shadow_root_password.secret`), `pos.ddgbd.com/db_info.txt`, `database/database.sqlite`, `database/pos-saas.sql`, `database/releases/`, `public/uploads/` runtime media, `storage/backups/`, `storage/app/backups/` (`8.4G`), `storage/app/private/` (`1.9G`), `Hishna/`, `Hishna_Agro_food/`, `scripts/`, `scratch/`, and `stockMate_feature_doc/`.
2. **`/Users/macminim4/Projects/digital-inventory-with-pos`** (Symlink -> `/Users/macminim4/Projects/Stock_Mate`)
   - **Active Docker dependencies:**
     - `digital_inventory_pos_shadow_runner`: bind-mounts `/Users/macminim4/Projects/digital-inventory-with-pos:/var/www/html:ro` and `/Users/macminim4/Projects/digital-inventory-with-pos/.secrets/ed25519_runner_verify.pub:/run/secrets/ed25519_runner_verify_pub`.
     - `digital_inventory_pos_shadow_mysql`: bind-mounts `/Users/macminim4/Projects/digital-inventory-with-pos/.secrets/shadow_db_password.secret` and `shadow_root_password.secret`, plus volume `docker_stockmate_shadow_mysql_data`.
     - `digital_inventory_pos_mysql`: Compose labels reference `/Users/macminim4/Projects/digital-inventory-with-pos/docker-compose.local.yml` and volume `digital-inventory-with-pos_digital_inventory_pos_mysql_data` on network `digital-inventory-with-pos_default`.

### Live Docker Container Status (Untouched & Running)
| Container | Image | Status | Volumes / Key Mounts |
|---|---|---|---|
| `digital_inventory_pos_app` | `stock_mate-app` | Up (`127.0.0.1:8000->8000`) | Bind: `Stock_Mate -> /var/www/html` (`rw`); Nets: `digital-inventory-with-pos_default`, `stock_mate_default` |
| `digital_inventory_pos_mysql` | `mysql:8.0` | Up (healthy, `127.0.0.1:3306->3306`) | Vol: `digital-inventory-with-pos_digital_inventory_pos_mysql_data` |
| `digital_inventory_pos_shadow_runner` | `docker-shadow_runner` | Up | Bind: `digital-inventory-with-pos -> /var/www/html` (`ro`), `.secrets/ed25519_runner_verify.pub` |
| `digital_inventory_pos_shadow_mysql` | `mysql:8.0` | Up (`3306/tcp` internal) | Vol: `docker_stockmate_shadow_mysql_data`; Bind: `.secrets/shadow_*` |

*(Docker volumes present: `digital-inventory-with-pos_digital_inventory_pos_mysql_data`, `docker_stockmate_shadow_mysql_data`, `stock_mate_digital_inventory_pos_mysql_data` — all untouched.)*

### Safe Docker Migration Plan (To Retire `Stock_Mate` & `digital-inventory-with-pos`)
Before removing `Stock_Mate` and the `digital-inventory-with-pos` symlink in a future approved maintenance window:
1. Decide whether local runtime `.env`, `.secrets/`, and `public/uploads/` should be restored into `/Users/macminim4/Projects/StockMate_Final` (staying gitignored) or kept in a dedicated local runtime overlay.
2. Back up the active MySQL database inside `digital_inventory_pos_mysql` (`mysqldump`) to `/Users/macminim4/Backups/`.
3. Gracefully stop and recreate ONLY the app/runner containers (`docker compose down` without `-v`, never deleting volumes!) from `/Users/macminim4/Projects/StockMate_Final`, explicitly preserving the external named volume `digital-inventory-with-pos_digital_inventory_pos_mysql_data` and `docker_stockmate_shadow_mysql_data` so zero MySQL data is lost.
4. Verify `http://127.0.0.1:8000` and MySQL connectivity against `StockMate_Final`, then remove `digital-inventory-with-pos` and `Stock_Mate`.

---

## 8. External Backup Location & Verification

- **Backup Directory:** `/Users/macminim4/Backups/StockMate_Consolidation_Backup_20261218` (`220 MB`, `6,186` files)
- **Contents:**
  - `01_git_and_inventory/`: `inventory_61.json`, `git_analysis.txt`, `worktree_list_porcelain.txt`, `git_show_ref.txt`, `git_remote_v.txt`, `git_branches.txt`, `git_tags.txt`, `git_log_all_200.txt`, `stockmate_all_refs.bundle` (`86` refs)
  - `02_uncommitted_diffs/`: `status` and `.diff.patch` / `.staged.patch` across all Git repos/worktrees
  - `03_d8_verify_work/`: complete snapshot of D8–D17 modified and untracked files
  - `04_unique_reports_by_source/`: deduplicated `.md` reports and `deployment-manifest.json` files across all 61 entries + `_dedup_index.json`
  - `05_local_only_and_sensitive/`: `.env` files (`Stock_Mate`, `D8_Verify`, `H10_5_2_1_Background`, `pos_release`), `.secrets/`, `pos.ddgbd.com/`, `database/database.sqlite`, `database/pos-saas.sql`, `database/releases/`, `database/h10_5_2_1_test.sqlite`, `storage/backups/`, `Hishna/`, `Hishna_Agro_food/`, `*.xlsx`, `*.csv`, `scripts/`, `scratch/`, `Reference_POS_Audit/`, `stockMate_feature_doc/`, `stockmate_system_audit/`, `public/uploads/`, `FRESHMART_DEMO_CREDENTIALS_LOCAL.md`
- **Verification:**
  - `shasum -a 256 -c SHA256SUMS.txt` -> **PASS** (`6,186` files verified)
  - `git bundle verify 01_git_and_inventory/stockmate_all_refs.bundle` -> **PASS** (`The bundle records a complete history`, `86` refs)

---

## 9. Final Git Status (`StockMate_Final`)

- **Modified (`12`):**
  - `docker-compose.local.yml`
  - `public/js/app.js`
  - `public/manifest.json`
  - `public/mix-manifest.json`
  - `resources/pos/src/__tests__/posRedesignPhaseD2.test.js`
  - `resources/pos/src/__tests__/posRedesignPhaseD2_2.test.js`
  - `resources/pos/src/__tests__/posRedesignPhaseD2_9.test.js`
  - `resources/pos/src/frontend/components/PosMainPage.js`
  - `resources/pos/src/frontend/components/holdListModal/HoldListModal.js`
  - `resources/pos/src/frontend/shared/PrepareCartArray.js`
  - `resources/pos/src/frontend/shared/ProductDetailsModel.js`
  - `resources/pos/src/frontend/shared/SharedMethod.js`
- **Untracked (`15`):**
  - `Document_MD/`
  - `STOCKMATE_MASTER_CONSOLIDATION_REPORT.md`
  - `database/migrations/2026_12_07_000001_make_item_tax_type_nullable.php`
  - `docker/docker-compose.shadow.yml`
  - `docker/php/Dockerfile.shadow-runner`
  - `docs/archive/`
  - `docs/audits/`
  - `docs/deployment/`
  - `docs/implementation/`
  - `public/js/chunks/admin-app.610d3c2b.js`
  - `public/js/chunks/admin-app.610d3c2b.js.LICENSE.txt`
  - `resources/pos/src/__tests__/posD17RoundingModalHold.test.js`
  - `resources/pos/src/__tests__/prepareCartArrayNullTax.test.js`
  - `resources/pos/src/__tests__/sharedMethodNullTax.test.js`
  - `tests/Feature/NullTaxItemPersistenceTest.php`

---

## 10. Remaining Deployment & Alignment Issues

1. **Uncommitted D12–D17 + Consolidation Changes vs GitHub `origin/main`:** `StockMate_Final` holds the verified D12–D17 POS fixes, nullable `tax_type` migration, `public/manifest.json` `/login` alignment, consolidated docs, and production Mix bundle locally uncommitted (per non-commit/non-push instructions). GitHub `origin/main` (`23dc1e1`) and Hostinger production do not yet include D12–D17 until reviewed, committed, and deployed through the standard release workflow.
2. **Legacy `admin-app.02b03fee.js*` Chunk Cleanup:** `public/js/chunks/admin-app.02b03fee.js` and `.LICENSE.txt` are tracked in `origin/main` (`23dc1e1`) and should be removed in the same PR/commit that updates `public/mix-manifest.json` to `admin-app.610d3c2b.js`.
3. **Hostinger Production Parity & Migration:** Deploying D12–D17 to Hostinger requires running `php artisan migrate --force` for `2026_12_07_000001_make_item_tax_type_nullable.php` (after pre-deploy DB backup) and syncing `public/js/app.js`, `public/mix-manifest.json`, `public/js/chunks/admin-app.610d3c2b.js*`, and `public/manifest.json`.
4. **Pre-existing Legacy Jest Debt:** `10` pre-existing legacy Jest suites fail identically in `D8_Verify` and `StockMate_Final` (`echarts/core` ESM transform, CRA `resetMocks: true`, and UI drift from earlier sprints) and were intentionally left untouched.
5. **Composer Lockfile Notice:** `composer validate` reports the pre-existing `composer.lock` out-of-date warning; dependencies were intentionally not upgraded.
6. **Live Browser Regression in `StockMate_Final`:** Live Chrome browser E2E was previously executed in `D8_Verify` (`STOCKMATE_H10_5_2_2_D17_CONTROLLED_POS_FIX_REPORT.md`); no browser E2E was re-run in `StockMate_Final` (PHPUnit, Jest, `npm run prod`, and MySQL 8 migration reversibility all ran directly in `StockMate_Final`).
