# StockMate — Phase 5H.5 Final Release Safety Audit

**Date:** 2026-11-30  
**Branch:** `main` (`origin/main`)  
**Scope:** Audit only; no deployment, staging, commit, source edits, database writes, migrations, or environment changes.

## Executive summary

**Verdict: C. NOT READY FOR DEPLOYMENT.** The frontend Jest suite passed 114/114. Static review found the lifecycle/quota/reminder feature flags default to disabled, preserving legacy subscription middleware behavior. However, the documented backend suites could not be rerun, live database counts could not be verified, the production build and isolated browser QA could not be rerun, and an authorization policy gap remains untested: authenticated tenant subusers can read account-owner subscription and payment history. These items prevent a safe release conclusion.

At audit start the checkout had **79 modified tracked paths, 91 deleted tracked paths, 188 untracked paths, 0 staged paths**. Creating the two requested reports raised the completion count to **79 modified, 91 deleted, 190 untracked, 0 staged**. Compared with the last reported Phase 5H.3 baseline (78/91/184), this is +1 modified, +0 deleted, +4 untracked. No reliable baseline snapshot exists to attribute the +1/+4 path-by-path to Phase 5H.4. The two Phase 5H.4 reports and new date-format/test files are consistent with its documented work. There are also many unrelated application changes, untracked source/features, migrations, uploaded assets, reports, and scripts. Their safety cannot be inferred from counts; none were altered by this audit.

## Git integrity

- Current branch: `main`, tracking `origin/main`.
- Status: **79 modified, 91 deleted, 188 untracked; 0 staged**. The tracked PHPUnit result cache is among the modified paths and was already modified at audit start.
- The 91 deleted paths are legacy project documentation/report files, including deployment guides and security/workflow audits. These are potentially accidental deletions and remain untouched. See inventory below.
- The untracked set includes Phase 5H reports, subscription services/controllers/models/tests/migrations, frontend components and tests, other feature work, assets, and directories. The Phase 5H.4 report says its visual artifacts were stored outside the repository; the visible status increase is partly explained by new reports and tests, but there is not enough preserved status history to attribute all four new paths.
- Source changes are not limited to Phase 5H.4. Existing modified application files span subscription enforcement, product/import, dynamic forms, dashboard, sales, reporting, routes, database/queue configuration, compiled JS, and other unrelated areas. Many newly added source and migration files are untracked. This exceeds a narrow visual-remediation diff and needs owner review before release.
- No staged changes and no audit-created source changes. The reports created for this audit are the only intended audit artifacts.
- Exact path inventory of the checkout at completion is appended below.

## Phase 5H.4 code review

Reviewed the dated Phase 5H.4 remediation/test reports and current relevant source/diffs (`dateFormat.js`, header formatting, subscription portal cards/tabs/history/payment/private offer views, `MasterLayout.js`, routes, subscription services/controllers and tests).

- `formatPortalDate` is the shared date display helper; the remediation report states it returns a fallback for null, undefined, empty, and invalid dates. `Header.js` normalizes null/invalid locale identifiers and catches `Intl` locale errors with English fallback. This addresses the reported null locale/date rendering failure.
- Portal date output and labels appear guarded at the display layer. Frontend Jest passed, including the reported formatter coverage, but full current static/runtime browser confirmation is unavailable.
- The H4 layout changes use flex wrapping/gaps for portal tabs and header spacing. They are plausible responsive fixes; no current screenshots or live viewport measurement could be made in this environment.
- `MasterLayout` fetches portal state for non-superadmin users and mounts a global banner; behavior depends on portal response and lifecycle state. Duplicate-banner and viewport claims in the H4 report are prior-run evidence only, not rerun here.
- No issue was identified in the reviewed H4 date-format patch that alone establishes a release blocker. Broader uncommitted changes are outside the scope of a clean H4-only diff, so regression risk remains elevated.

## Subscription security and behavior

Static review covered `CheckSubscription`, ownership/access/quota services, the customer portal controller, private-offer service/controllers, API route middleware, and relevant tests.

- Super-admin management routes are grouped under `auth:sanctum`, `role:superadmin`, verification, and active-user middleware. Private-offer management is in that group.
- Account-owner subscription resolution follows a tenant store to its owning user; subscription ownership assertion rejects mismatched owners except for super-admins. Portal history queries scope by resolved owner ID and ignore caller-supplied user IDs, protecting cross-tenant IDOR in the reviewed query paths.
- Private offer validate/redeem explicitly blocks non-owner/cashier users. Redemption rechecks availability while holding an offer row lock, validates plan/payment type, and disallows a paid offer on the FREE payment path.
- **Authorization condition (high priority):** the `subscription/history` and `subscription/payments` endpoints resolve any authenticated tenant subuser to the account owner and return that owner's records. The portal's own API comments describe tenant-scoped history, and current tests assert cross-tenant separation; they do not assert cashier denial. This exposes subscription/payment details to cashiers if those records are intended to be owner-only. Decide and test the intended policy before staging.
- Lifecycle mapping is active/trial → full access, grace → write-capable grace, expired/past due → safe-method read-only, suspended/cancelled/pending → restricted. Middleware bypasses enforcement when its flag is false and retains its legacy path. Renewal/recovery routes are exempt when enforcement is active.
- Quota service covers stores, products, customers, suppliers, warehouses, users, and monthly sales; null and -1 are interpreted as unlimited. Store override takes precedence, then plan limit, then legacy plan store count. Existing `StoreLimitService` remains independently active for stores. DB-backed behavior was not exercised here.
- Read-only history endpoints return selected fields and pagination; they do not expose a mutation route. No authorization bypass was proven in static review beyond the tenant-subuser history policy condition above.

## Feature flags

`config/subscription.php` defines all requested defaults as false. `.env` has `APP_ENV=local` and `DB_CONNECTION=mysql`; the three subscription flag overrides are absent. `bootstrap/cache/config.php` is absent. Therefore the effective local config derived from the checked-in config and local environment is:

- `enforce_lifecycle_access=false`
- `enforce_quotas=false`
- `reminders_enabled=false`

No flag was enabled. This is a local configuration conclusion, not a production runtime inspection. With lifecycle enforcement disabled, middleware delegates to the legacy active-subscription check; quota assertions immediately return; scheduled reminder dispatch is disabled by default.

## Database integrity

- **Current live baseline: unverified.** Docker CLI access was denied by the Docker daemon socket, the documented `digital_inventory_pos_app` container was not available, and this host has no PHP CLI. No database connection or query was attempted, and no database write occurred.
- Last Phase 5H.4 report records `plans=1`, `subscriptions=114`, `plan_limits=0`, `private_plan_offers=0`, `subscription_audit_logs=0`. It does not establish current values for `subscription_reminder_logs` in the available excerpt. These are historical reported values, not independently verified Phase 5H.5 measurements.
- Baseline requested for this audit (including `subscription_reminder_logs=0`) is **not confirmed**; existing customer/subscription records are not independently confirmed untouched since H4.
- `plan_limits=0` is a production blocker for quota rollout: subscriptions have no validated per-resource limits, so quota behavior could fall back to unlimited values in this service or produce unintended mismatches with portal displays/legacy store limits. Define and validate actual limits for every plan and reconcile existing plans before enabling quota enforcement. Do not enable quota enforcement until then.
- No migration or seeder was run.

## Production readiness and blockers

**Critical / high-priority conditions before staging or production:**

1. Restore/resolve the 91 deleted tracked documentation files through the project owner’s review; this audit did not restore them. Confirm none are intentional removals.
2. Review and account for the broad pre-existing modified/untracked application source, migrations, assets, and configuration. The checkout cannot be treated as a reviewed release candidate based on Phase 5H.4 reports alone.
3. Resolve whether subscription/payment history is owner-only or tenant-visible; if owner-only, deny subusers and add cashier/non-owner authorization tests.
4. Rerun backend regression in the established isolated test environment and verify it cannot target development/production data. Current host lacked PHP and Docker access.
5. Verify the live development database counts read-only and compare them against the requested baseline before making any release claims.
6. Run production build and isolated Chromium QA at 1440px, 768px, and 375px against a disposable test environment. Current verification is unavailable.
7. Define and validate plan limits and explicitly plan the quota rollout. Keep quota enforcement off until validation is complete.

**Operational release requirements to complete before production:**

- Take and verify a restorable database backup; rehearse recovery and establish a rollback decision point.
- Review pending migrations against a production-like backup, check compatibility/locking/duration, and deploy schema changes in a controlled window. Do not run the newly present migrations against production without review.
- Confirm durable queue worker configuration, process supervision, retries, failed-job monitoring, and deploy/restart procedure.
- Verify SMTP sender, transport, deliverability, and test delivery in staging before reminders are enabled.
- Configure and monitor scheduler/cron for the reminder command; ensure only one scheduler dispatch path runs.
- Keep reminders disabled until a dry-run confirms recipient selection, timezone, deduplication, idempotency, and logging. Monitor reminder logs after a controlled canary.
- Set and validate application, database, and reminder timezones; test month boundaries and daylight/timezone assumptions.
- Confirm subscription audit logs are persisted and retained for sensitive lifecycle/admin/offer actions; investigate why the reported table is empty after local testing if those tests are expected to write audit rows.
- Validate actual plan limits, including migration/backfill, unlimited semantics, store overrides, existing usage above limits, and monthly-sales boundaries.
- Activate flags only in a staged sequence with monitored canary accounts, rollback criteria, and tested operational recovery. Keep `enforce_quotas=false` until plan limits are defined and validated; keep lifecycle/reminders disabled until their operational checks pass.
- Rollback plan: disable the relevant feature flag first, retain compatible schema, restore from verified backup only under an approved recovery procedure, and monitor queue/payment/subscription state. No production setting was changed.

## Verification summary

| Check | Result |
|---|---|
| Frontend Jest | **PASS: 13 suites, 114 tests** |
| Backend regression | **NOT RUN: PHP CLI absent; Docker daemon access denied** |
| Production build | **NOT RUN:** build writes compiled artifacts already modified in this checkout; no safe isolated build target was available |
| Isolated browser QA | **NOT RUN:** no accessible disposable app/browser test service; H4/H3 reports are prior-run evidence only |
| Database baseline | **UNVERIFIED:** no database read connection attempted |
| Source modifications during audit | **None**; only requested Markdown reports were created |

## Recommended next steps

Resolve the authorization condition and pre-existing checkout inventory with the project owner; then use the established isolated Docker/test database and disposable browser environment to complete the missing checks. Review plan-limit definitions and production operations before any flag activation. Do not deploy from this checkout.

## Appendix A — Exact Git path inventory at audit completion

- Modified: `.phpunit.result.cache`
- Modified: `app/Console/Kernel.php`
- Modified: `app/Http/Controllers/API/CustomerAPIController.php`
- Modified: `app/Http/Controllers/API/MainProductAPIController.php`
- Modified: `app/Http/Controllers/API/ProductAPIController.php`
- Modified: `app/Http/Controllers/API/PurchaseAPIController.php`
- Modified: `app/Http/Controllers/API/PurchaseReturnAPIController.php`
- Modified: `app/Http/Controllers/API/QuotationAPIController.php`
- Modified: `app/Http/Controllers/API/SaleAPIController.php`
- Modified: `app/Http/Controllers/API/SaleReturnAPIController.php`
- Modified: `app/Http/Controllers/API/SubscriptionAPIController.php`
- Modified: `app/Http/Controllers/API/SupplierAPIController.php`
- Modified: `app/Http/Controllers/API/UserAPIController.php`
- Modified: `app/Http/Controllers/API/WarehouseAPIController.php`
- Modified: `app/Http/Controllers/Sadmin/PlanAPIController.php`
- Modified: `app/Http/Controllers/Sadmin/SubscriptionAPIController.php`
- Modified: `app/Http/Controllers/StoreAPIController.php`
- Modified: `app/Http/Middleware/CheckSubscription.php`
- Modified: `app/Http/Requests/CreateCustomerRequest.php`
- Modified: `app/Http/Requests/CreateMainProductRequest.php`
- Modified: `app/Http/Requests/CreateProductRequest.php`
- Modified: `app/Http/Requests/CreateSupplierRequest.php`
- Modified: `app/Http/Requests/UpdateCustomerRequest.php`
- Modified: `app/Http/Requests/UpdateMainProductRequest.php`
- Modified: `app/Http/Requests/UpdateProductRequest.php`
- Modified: `app/Http/Requests/UpdateSupplierRequest.php`
- Modified: `app/Models/Customer.php`
- Modified: `app/Models/Plan.php`
- Modified: `app/Models/Product.php`
- Modified: `app/Models/Store.php`
- Modified: `app/Models/Subscription.php`
- Modified: `app/Models/User.php`
- Modified: `app/Repositories/PlanRepository.php`
- Modified: `app/Repositories/SubscriptionRepository.php`
- Modified: `app/helpers.php`
- Modified: `config/database.php`
- Modified: `config/queue.php`
- Modified: `public/js/app.js`
- Modified: `public/mix-manifest.json`
- Modified: `resources/pos/src/components/MasterLayout.js`
- Modified: `resources/pos/src/components/admin/plans/EditPlan.jsx`
- Modified: `resources/pos/src/components/admin/plans/PlanForm.jsx`
- Modified: `resources/pos/src/components/admin/plans/index.jsx`
- Modified: `resources/pos/src/components/admin/subscriptions/index.jsx`
- Modified: `resources/pos/src/components/customer/CustomerForm.js`
- Modified: `resources/pos/src/components/dashboard/Dashboard.js`
- Modified: `resources/pos/src/components/dashboard/TodaySalePurchaseCount.js`
- Modified: `resources/pos/src/components/header/Header.js`
- Modified: `resources/pos/src/components/product/EditProduct.js`
- Modified: `resources/pos/src/components/product/ImportProductFrom.js`
- Modified: `resources/pos/src/components/product/ImportProductModel.js`
- Modified: `resources/pos/src/components/product/Product.js`
- Modified: `resources/pos/src/components/product/ProductForm.js`
- Modified: `resources/pos/src/components/report/purchaseReport/PurchaseReport.js`
- Modified: `resources/pos/src/components/report/saleReport/SaleReport.js`
- Modified: `resources/pos/src/components/report/stockReport/StockReport.js`
- Modified: `resources/pos/src/components/report/warehouseReport/WarehouseReport.js`
- Modified: `resources/pos/src/components/sales/DeleteSale.js`
- Modified: `resources/pos/src/components/sales/Sales.js`
- Modified: `resources/pos/src/components/settings/Settings.js`
- Modified: `resources/pos/src/components/sidebar/asideMenu.js`
- Modified: `resources/pos/src/components/sidebar/asideTopSubMenuItem.js`
- Modified: `resources/pos/src/components/supplier/SupplierForm.js`
- Modified: `resources/pos/src/config/asideConfig.js`
- Modified: `resources/pos/src/config/axiosInterceptor.js`
- Modified: `resources/pos/src/constants/index.js`
- Modified: `resources/pos/src/frontend/components/customerModel/CustomerForm.js`
- Modified: `resources/pos/src/locales/en.json`
- Modified: `resources/pos/src/routes.js`
- Modified: `resources/pos/src/shared/table/ReactDataTable.js`
- Modified: `resources/pos/src/store/action/authAction.js`
- Modified: `resources/pos/src/store/action/productAction.js`
- Modified: `resources/pos/src/store/action/salesAction.js`
- Modified: `resources/pos/src/store/action/storeAction.js`
- Modified: `resources/pos/src/store/reducers/index.js`
- Modified: `resources/views/pdf/sale-pdf.blade.php`
- Modified: `routes/api.php`
- Modified: `routes/sadmin.php`
- Modified: `tests/Feature/BarcodeWorkflowTest.php`
- Deleted: `FRESHMART_BRANCH_ISOLATION_VERIFICATION.md`
- Deleted: `FRESHMART_BUSINESS_WORKFLOW_TEST_REPORT.md`
- Deleted: `FRESHMART_CLIENT_DEMO_QA_REPORT.md`
- Deleted: `FRESHMART_CLIENT_PRESENTATION_GUIDE.md`
- Deleted: `FRESHMART_DEMO_DATA_REPORT.md`
- Deleted: `FRESHMART_DEMO_FEATURE_GAP_REPORT.md`
- Deleted: `FRESHMART_DEMO_SCHEMA_AUDIT.md`
- Deleted: `FRESHMART_DEMO_WORKFLOW_VERIFICATION.md`
- Deleted: `FRESHMART_IMAGE_ASSET_AUDIT.md`
- Deleted: `FRESHMART_IMAGE_SOURCE_MANIFEST.md`
- Deleted: `FRESHMART_IMAGE_VISUAL_QA_REPORT.md`
- Deleted: `FRESHMART_POST_QA_REMEDIATION_REPORT.md`
- Deleted: `FRESHMART_PREMIUM_UI_CHANGELOG.md`
- Deleted: `FRESHMART_PRODUCT_IMAGE_IMPLEMENTATION.md`
- Deleted: `FRESHMART_SCREENSHOT_INDEX.md`
- Deleted: `HOSTINGER_CRON_CONFIGURATION.md`
- Deleted: `HOSTINGER_DATABASE_MIGRATION_CHECKLIST.md`
- Deleted: `HOSTINGER_DEPLOYMENT_GUIDE.md`
- Deleted: `HOSTINGER_DIRECTORY_STRUCTURE.md`
- Deleted: `HOSTINGER_FINAL_READINESS_REPORT.md`
- Deleted: `HOSTINGER_PRODUCTION_ENV.md`
- Deleted: `HOSTINGER_STAGING_DEPLOYMENT_STEPS.md`
- Deleted: `HOSTINGER_STAGING_ENV_TEMPLATE.md`
- Deleted: `HOSTINGER_STAGING_ROLLBACK_PLAN.md`
- Deleted: `HOSTINGER_STAGING_SMOKE_TEST.md`
- Deleted: `HOSTINGER_STORAGE_GUIDE.md`
- Deleted: `HOSTINGER_UPLOAD_MANIFEST.md`
- Deleted: `LOCAL_BROWSER_LAUNCH_REPORT.md`
- Deleted: `LOCAL_LOGIN_ACCESS_GUIDE.md`
- Deleted: `LOCAL_MANUAL_TESTING_CHECKLIST.md`
- Deleted: `PHASE_4_FINAL_DEPLOYMENT_CHECKLIST.md`
- Deleted: `PHASE_4_MARIADB_COMPATIBILITY.md`
- Deleted: `PHASE_4_QUEUE_VERIFICATION.md`
- Deleted: `PHASE_4_SECURITY_REVIEW.md`
- Deleted: `STOCKMATE_ADMIN_ACCOUNT_UPDATE.md`
- Deleted: `STOCKMATE_ASSET_REFERENCE_MAP.md`
- Deleted: `STOCKMATE_AUTHENTICATION_TEST_REPORT.md`
- Deleted: `STOCKMATE_BRANDING_AUDIT.md`
- Deleted: `STOCKMATE_BRANDING_CHANGELOG.md`
- Deleted: `STOCKMATE_CONTACT_INFORMATION_AUDIT.md`
- Deleted: `STOCKMATE_CONTACT_INFORMATION_CHANGELOG.md`
- Deleted: `STOCKMATE_CURRENCY_CONFIGURATION_AUDIT.md`
- Deleted: `STOCKMATE_CURRENCY_VERIFICATION.md`
- Deleted: `STOCKMATE_EXISTING_ADMIN_3_STORE_AUDIT.md`
- Deleted: `STOCKMATE_EXISTING_ADMIN_3_STORE_CREDENTIALS.md`
- Deleted: `STOCKMATE_EXISTING_ADMIN_3_STORE_DATA_REPORT.md`
- Deleted: `STOCKMATE_EXISTING_ADMIN_3_STORE_IMPLEMENTATION.md`
- Deleted: `STOCKMATE_EXISTING_ADMIN_3_STORE_VERIFICATION.md`
- Deleted: `STOCKMATE_FINAL_SECURITY_HARDENING_CHANGELOG.md`
- Deleted: `STOCKMATE_FINAL_SECURITY_HARDENING_VERIFICATION.md`
- Deleted: `STOCKMATE_FINAL_SECURITY_REGRESSION_REPORT.md`
- Deleted: `STOCKMATE_GITHUB_DEPLOYMENT_PREPARATION_REPORT.md`
- Deleted: `STOCKMATE_GITHUB_IMAGE_ASSET_VERIFICATION.md`
- Deleted: `STOCKMATE_GLOBAL_THEME_AUDIT.md`
- Deleted: `STOCKMATE_GLOBAL_THEME_CHANGELOG.md`
- Deleted: `STOCKMATE_GLOBAL_THEME_SCREENSHOT_REPORT.md`
- Deleted: `STOCKMATE_GLOBAL_THEME_VERIFICATION.md`
- Deleted: `STOCKMATE_HOSTINGER_PRODUCTION_DEPLOYMENT_REPORT.md`
- Deleted: `STOCKMATE_HOSTINGER_SSH_DEPLOYMENT_GUIDE.md`
- Deleted: `STOCKMATE_LOGIN_REDESIGN_AUDIT.md`
- Deleted: `STOCKMATE_LOGIN_REDESIGN_CHANGELOG.md`
- Deleted: `STOCKMATE_LOGIN_V2_CHANGELOG.md`
- Deleted: `STOCKMATE_LOGIN_V2_SCREENSHOT_VERIFICATION.md`
- Deleted: `STOCKMATE_LOGIN_V2_VISUAL_AUDIT.md`
- Deleted: `STOCKMATE_LOGIN_VISUAL_VERIFICATION.md`
- Deleted: `STOCKMATE_LOGOUT_BUG_AUDIT.md`
- Deleted: `STOCKMATE_LOGOUT_FIX_CHANGELOG.md`
- Deleted: `STOCKMATE_LOGOUT_REGRESSION_REPORT.md`
- Deleted: `STOCKMATE_POST_REMEDIATION_INDEPENDENT_SECURITY_AUDIT.md`
- Deleted: `STOCKMATE_QUICK_LOGIN_IMPLEMENTATION.md`
- Deleted: `STOCKMATE_ROLE_PERMISSION_FINAL_MATRIX.md`
- Deleted: `STOCKMATE_ROLE_PERMISSION_MATRIX.md`
- Deleted: `STOCKMATE_SIDEBAR_UI_HOSTINGER_DEPLOYMENT_REPORT.md`
- Deleted: `STOCKMATE_STORES_QUICK_CREATE_FIX.md`
- Deleted: `STOCKMATE_STORE_CREATION_UI_VERIFICATION.md`
- Deleted: `STOCKMATE_STORE_LIMIT_IMPLEMENTATION.md`
- Deleted: `STOCKMATE_STORE_LIMIT_MANAGEMENT_AUDIT.md`
- Deleted: `STOCKMATE_STORE_LIMIT_VERIFICATION.md`
- Deleted: `STOCKMATE_TENANT_ISOLATION_REGRESSION_REPORT.md`
- Deleted: `STOCKMATE_TENANT_USER_ISOLATION_AUDIT.md`
- Deleted: `STOCKMATE_USA_DEMO_AUDIT.md`
- Deleted: `STOCKMATE_USA_DEMO_DATA_REPORT.md`
- Deleted: `STOCKMATE_USA_DEMO_IMPLEMENTATION.md`
- Deleted: `STOCKMATE_USA_DEMO_VISUAL_QA.md`
- Deleted: `STOCKMATE_USA_IMAGE_SOURCE_LICENSE_MANIFEST.md`
- Deleted: `STOCKMATE_USA_PRODUCT_CATALOG.md`
- Deleted: `STOCKMATE_USER_MANAGEMENT_AUDIT.md`
- Deleted: `STOCKMATE_USER_MANAGEMENT_SECURITY_FIX_CHANGELOG.md`
- Deleted: `STOCKMATE_USER_MANAGEMENT_SECURITY_REPORT.md`
- Deleted: `STOCKMATE_USER_MANAGEMENT_SECURITY_VERIFICATION.md`
- Deleted: `STOCKMATE_VERIFICATION_REPORT.md`
- Untracked: `DYNAMIC_FORM_FIELD_AUDIT.md`
- Untracked: `DYNAMIC_FORM_FIELD_IMPLEMENTATION_REPORT.md`
- Untracked: `Document_MD/`
- Untracked: `PHASE_5H_1_FULL_REGRESSION_REPORT.md`
- Untracked: `PHASE_5H_1_REMEDIATION_REPORT.md`
- Untracked: `PHASE_5H_1_SECURITY_VERIFICATION.md`
- Untracked: `PHASE_5H_1_TEST_RESULTS.md`
- Untracked: `PHASE_5H_2_FINAL_TEST_RESULTS.md`
- Untracked: `PHASE_5H_2_FULL_REGRESSION_REPORT.md`
- Untracked: `PHASE_5H_2_REMEDIATION_REPORT.md`
- Untracked: `PHASE_5H_2_VISUAL_QA_REPORT.md`
- Untracked: `PHASE_5H_3_FINAL_BROWSER_VISUAL_QA_REPORT.md`
- Untracked: `PHASE_5H_4_REMEDIATION_REPORT.md`
- Untracked: `PHASE_5H_4_TEST_REPORT.md`
- Untracked: `PHASE_5H_5_FINAL_RELEASE_SAFETY_AUDIT.md`
- Untracked: `STOCKMATE_SUBSCRIPTION_PHASE_2_FINAL_VERIFICATION.md`
- Untracked: `STOCKMATE_SUBSCRIPTION_PHASE_2_IMPLEMENTATION_REPORT.md`
- Untracked: `STOCKMATE_SUBSCRIPTION_PHASE_2_PENDING_RENEWAL_FIX_REPORT.md`
- Untracked: `STOCKMATE_SUBSCRIPTION_PHASE_3_CORRECTIVE_IMPLEMENTATION_REPORT.md`
- Untracked: `STOCKMATE_SUBSCRIPTION_PHASE_3_CORRECTIVE_TEST_REPORT.md`
- Untracked: `STOCKMATE_SUBSCRIPTION_PHASE_3_FINAL_QA_AUDIT.md`
- Untracked: `STOCKMATE_SUBSCRIPTION_PHASE_3_IMPLEMENTATION_REPORT.md`
- Untracked: `STOCKMATE_SUBSCRIPTION_PHASE_3_PRE_IMPLEMENTATION_AUDIT.md`
- Untracked: `STOCKMATE_SUBSCRIPTION_PHASE_3_TEST_REPORT.md`
- Untracked: `STOCKMATE_SUBSCRIPTION_PHASE_4_FINAL_HARDENING_REPORT.md`
- Untracked: `STOCKMATE_SUBSCRIPTION_PHASE_4_FINAL_QA_REPORT.md`
- Untracked: `STOCKMATE_SUBSCRIPTION_PHASE_4_FINAL_SIGNOFF.md`
- Untracked: `STOCKMATE_SUBSCRIPTION_PHASE_4_IMPLEMENTATION_REPORT.md`
- Untracked: `STOCKMATE_SUBSCRIPTION_PHASE_4_PRE_IMPLEMENTATION_AUDIT.md`
- Untracked: `STOCKMATE_SUBSCRIPTION_PHASE_4_SECURITY_AUDIT.md`
- Untracked: `STOCKMATE_SUBSCRIPTION_PHASE_4_TEST_REPORT.md`
- Untracked: `STOCKMATE_SUBSCRIPTION_PHASE_5A_IMPLEMENTATION_REPORT.md`
- Untracked: `STOCKMATE_SUBSCRIPTION_PHASE_5A_TEST_REPORT.md`
- Untracked: `STOCKMATE_SUBSCRIPTION_PHASE_5B_IMPLEMENTATION_REPORT.md`
- Untracked: `STOCKMATE_SUBSCRIPTION_PHASE_5B_PRE_IMPLEMENTATION_AUDIT.md`
- Untracked: `STOCKMATE_SUBSCRIPTION_PHASE_5B_TEST_REPORT.md`
- Untracked: `STOCKMATE_SUBSCRIPTION_PHASE_5C_IMPLEMENTATION_REPORT.md`
- Untracked: `STOCKMATE_SUBSCRIPTION_PHASE_5C_PRE_IMPLEMENTATION_AUDIT.md`
- Untracked: `STOCKMATE_SUBSCRIPTION_PHASE_5C_TEST_REPORT.md`
- Untracked: `STOCKMATE_SUBSCRIPTION_PHASE_5D_IMPLEMENTATION_REPORT.md`
- Untracked: `STOCKMATE_SUBSCRIPTION_PHASE_5D_PRE_IMPLEMENTATION_AUDIT.md`
- Untracked: `STOCKMATE_SUBSCRIPTION_PHASE_5D_TEST_REPORT.md`
- Untracked: `STOCKMATE_SUBSCRIPTION_PHASE_5E_FINAL_INTEGRATION_AUDIT.md`
- Untracked: `STOCKMATE_SUBSCRIPTION_PHASE_5E_PRODUCTION_READINESS_REPORT.md`
- Untracked: `STOCKMATE_SUBSCRIPTION_PHASE_5E_SECURITY_AUDIT.md`
- Untracked: `STOCKMATE_SUBSCRIPTION_PHASE_5F_LOCAL_INTEGRATION_TEST_REPORT.md`
- Untracked: `STOCKMATE_SUBSCRIPTION_PHASE_5G_IMPLEMENTATION_REPORT.md`
- Untracked: `STOCKMATE_SUBSCRIPTION_PHASE_5G_TEST_REPORT.md`
- Untracked: `STOCKMATE_SUBSCRIPTION_PHASE_5H_FULL_POS_REGRESSION_REPORT.md`
- Untracked: `STOCKMATE_SUBSCRIPTION_PHASE_5_IMPLEMENTATION_PLAN.md`
- Untracked: `STOCKMATE_SUBSCRIPTION_PHASE_5_PRE_IMPLEMENTATION_AUDIT.md`
- Untracked: `STOCKMATE_SUBSCRIPTION_PHASE_5_ROADMAP.md`
- Untracked: `app/Console/Commands/SendSubscriptionRemindersCommand.php`
- Untracked: `app/Console/Commands/SystemRestoreCommand.php`
- Untracked: `app/Console/Commands/SystemRestoreQuiesceCommand.php`
- Untracked: `app/Console/Commands/SystemRestoreRecoverCommand.php`
- Untracked: `app/Console/Commands/SystemRestoreResumeCommand.php`
- Untracked: `app/Console/Commands/SystemRestoreStatusCommand.php`
- Untracked: `app/Http/Controllers/API/CustomerSubscriptionPortalController.php`
- Untracked: `app/Http/Controllers/API/FormFieldSettingController.php`
- Untracked: `app/Http/Controllers/API/StoreDashboardController.php`
- Untracked: `app/Http/Controllers/Sadmin/PrivatePlanOfferAPIController.php`
- Untracked: `app/Http/Controllers/Sadmin/SubscriptionAuditAPIController.php`
- Untracked: `app/Http/Requests/AdminExtendGraceRequest.php`
- Untracked: `app/Http/Requests/AdminExtendTrialRequest.php`
- Untracked: `app/Http/Requests/AdminSubscriptionActionRequest.php`
- Untracked: `app/Http/Requests/CreatePrivatePlanOfferRequest.php`
- Untracked: `app/Jobs/ProcessProductImportJob.php`
- Untracked: `app/Mail/SubscriptionReminderMail.php`
- Untracked: `app/Models/PlanLimit.php`
- Untracked: `app/Models/PrivatePlanOffer.php`
- Untracked: `app/Models/PrivatePlanTarget.php`
- Untracked: `app/Models/ProductImport.php`
- Untracked: `app/Models/ProductImportError.php`
- Untracked: `app/Models/StoreDashboardCategory.php`
- Untracked: `app/Models/StoreDashboardSetting.php`
- Untracked: `app/Models/StoreFormFieldSetting.php`
- Untracked: `app/Models/SubscriptionAuditLog.php`
- Untracked: `app/Models/SubscriptionReminderLog.php`
- Untracked: `app/Models/SystemNotification.php`
- Untracked: `app/Models/SystemRestoreCommitDecision.php`
- Untracked: `app/Services/DynamicForm/`
- Untracked: `app/Services/MediaPromotionEngine.php`
- Untracked: `app/Services/MediaPromotionJournal.php`
- Untracked: `app/Services/ProductImportQueueService.php`
- Untracked: `app/Services/Subscription/`
- Untracked: `app/Services/SystemRestoreCrashRecoveryService.php`
- Untracked: `app/Services/SystemRestorePreflightService.php`
- Untracked: `app/Services/SystemRestoreService.php`
- Untracked: `config/inventory.php`
- Untracked: `config/subscription.php`
- Untracked: `database/migrations/2026_11_27_000000_create_system_restore_commit_decisions_table.php`
- Untracked: `database/migrations/2026_11_29_160000_create_store_dashboard_settings_and_categories_tables.php`
- Untracked: `database/migrations/2026_11_29_180000_create_store_form_field_settings_table.php`
- Untracked: `database/migrations/2026_11_29_181000_make_customer_optional_columns_nullable.php`
- Untracked: `database/migrations/2026_11_29_193000_make_supplier_optional_columns_nullable.php`
- Untracked: `database/migrations/2026_11_29_200000_make_product_optional_columns_nullable.php`
- Untracked: `database/migrations/2026_11_29_210000_create_product_imports_table.php`
- Untracked: `database/migrations/2026_11_29_210100_create_product_import_errors_table.php`
- Untracked: `database/migrations/2026_11_30_170000_add_tier_and_visibility_to_plans_table.php`
- Untracked: `database/migrations/2026_11_30_170100_create_plan_limits_table.php`
- Untracked: `database/migrations/2026_11_30_170200_create_private_plan_offers_and_targets_tables.php`
- Untracked: `database/migrations/2026_11_30_170300_create_system_notifications_table.php`
- Untracked: `database/migrations/2026_11_30_170400_create_subscription_reminder_logs_table.php`
- Untracked: `database/migrations/2026_11_30_170500_create_subscription_audit_logs_table.php`
- Untracked: `database/migrations/2026_11_30_170600_add_grace_period_and_offer_to_subscriptions_table.php`
- Untracked: `database/migrations/2026_11_30_183000_add_customer_and_supplier_limits_to_plan_limits_table.php`
- Untracked: `docker/docker-compose.shadow.yml`
- Untracked: `docker/php/Dockerfile.shadow-runner`
- Untracked: `public/uploads/brand_image/`
- Untracked: `public/uploads/main_product/`
- Untracked: `public/uploads/media/`
- Untracked: `public/uploads/settings/`
- Untracked: `public/uploads/user_image/`
- Untracked: `resources/pos/src/__tests__/axiosInterceptorAndDashboard.test.js`
- Untracked: `resources/pos/src/__tests__/dashboardCustomization.test.js`
- Untracked: `resources/pos/src/__tests__/dynamicFormFieldSetting.test.js`
- Untracked: `resources/pos/src/__tests__/globalTableUxEnhancement.test.js`
- Untracked: `resources/pos/src/__tests__/salesStickyAction.test.js`
- Untracked: `resources/pos/src/__tests__/subscriptionPortalGlobal.test.js`
- Untracked: `resources/pos/src/components/admin/audit-logs/`
- Untracked: `resources/pos/src/components/admin/plans/PlanDashboardKPIs.jsx`
- Untracked: `resources/pos/src/components/admin/private-offers/`
- Untracked: `resources/pos/src/components/admin/subscriptions/SubscriptionActionModal.jsx`
- Untracked: `resources/pos/src/components/admin/subscriptions/SubscriptionHistoryModal.jsx`
- Untracked: `resources/pos/src/components/dashboard/DynamicDashboardCategories.css`
- Untracked: `resources/pos/src/components/dashboard/DynamicDashboardCategories.jsx`
- Untracked: `resources/pos/src/components/dashboardCustomization/`
- Untracked: `resources/pos/src/components/formFieldSetting/`
- Untracked: `resources/pos/src/components/navigation/`
- Untracked: `resources/pos/src/components/product/ProductImportModal.css`
- Untracked: `resources/pos/src/components/sales/EditSaleModal.js`
- Untracked: `resources/pos/src/components/sales/SalesTableStickyAction.css`
- Untracked: `resources/pos/src/components/settings/SettingsDashboardCards.jsx`
- Untracked: `resources/pos/src/components/subscription-portal/`
- Untracked: `resources/pos/src/hooks/`
- Untracked: `resources/pos/src/shared/dateFormat.js`
- Untracked: `resources/pos/src/shared/table/TableColumnVisibility.js`
- Untracked: `resources/pos/src/shared/table/TableScrollGuidance.css`
- Untracked: `resources/pos/src/shared/table/TableScrollGuidance.js`
- Untracked: `resources/pos/src/shared/table/useTableScrollDetection.js`
- Untracked: `resources/pos/src/store/action/subscriptionPortalAction.js`
- Untracked: `resources/pos/src/store/reducers/productImportQueueReducer.js`
- Untracked: `resources/pos/src/store/reducers/subscriptionPortalReducer.js`
- Untracked: `resources/pos/src/utils/useSelectedWarehouse.js`
- Untracked: `resources/views/emails/subscription-reminder.blade.php`
- Untracked: `scratch/`
- Untracked: `scripts/`
- Untracked: `stockMate_feature_doc/`
- Untracked: `stockmate_system_audit/`
- Untracked: `tests/Feature/DynamicFormFieldSystemTest.php`
- Untracked: `tests/Feature/FilesystemCapacityServiceTest.php`
- Untracked: `tests/Feature/GlobalEmailVerificationSettingTest.php`
- Untracked: `tests/Feature/MediaStagingServiceTest.php`
- Untracked: `tests/Feature/ProductDynamicFormFieldTest.php`
- Untracked: `tests/Feature/ProductImportQueuePhase1Test.php`
- Untracked: `tests/Feature/ProductImportQueuePhase2Test.php`
- Untracked: `tests/Feature/ProductImportQueuePhase3Test.php`
- Untracked: `tests/Feature/RestoreWriterLockProcessIsolationTest.php`
- Untracked: `tests/Feature/SalePdfDownloadTest.php`
- Untracked: `tests/Feature/StoreBackupAndRestoreTest.php`
- Untracked: `tests/Feature/StoreBackupSecurityHardeningTest.php`
- Untracked: `tests/Feature/StoreDashboardSystemTest.php`
- Untracked: `tests/Feature/SubscriptionCustomerPortalTest.php`
- Untracked: `tests/Feature/SubscriptionLifecycleEnforcementTest.php`
- Untracked: `tests/Feature/SubscriptionPhase3PrivateOffersHttpTest.php`
- Untracked: `tests/Feature/SubscriptionQuotaEnforcementTest.php`
- Untracked: `tests/Feature/SubscriptionRemindersTest.php`
- Untracked: `tests/Feature/SupplierDynamicFormFieldTest.php`
- Untracked: `tests/Feature/SystemBackupFeatureTest.php`
- Untracked: `tests/Feature/SystemBackupHardeningTest.php`
- Untracked: `tests/Feature/SystemBackupRestoreLockMutualExclusionTest.php`
- Untracked: `tests/Feature/SystemBackupSecurityTest.php`
- Untracked: `tests/Feature/SystemRestoreFoundationTest.php`
- Untracked: `tests/Feature/SystemRestoreMediaPromotionTest.php`
- Untracked: `tests/Feature/SystemRestoreOperationalQuiescenceTest.php`
- Untracked: `tests/Feature/SystemRestoreRecoveryCliAndPreflightTest.php`
- Untracked: `tests/Feature/SystemRestoreTransactionalTest.php`
- Untracked: `tests/Feature/UnifiedBackupRestoreLockMutualExclusionTest.php`
- Untracked: `tests/Support/`
- Untracked: `tests/Unit/AttestationTokenLifecycleTest.php`
- Untracked: `tests/Unit/LockedCapacityPreflightTest.php`
- Untracked: `tests/Unit/MediaPromotionRollbackTest.php`
- Untracked: `tests/Unit/ShadowPathSecurityTest.php`
- Untracked: `tests/Unit/StagingGarbageCollectionTest.php`
- Untracked: `tests/Unit/SubscriptionPhase1DatabaseFoundationTest.php`
- Untracked: `tests/Unit/SubscriptionPhase2DomainServicesTest.php`
- Untracked: `tests/Unit/SubscriptionPhase3SuperAdminTest.php`
- Untracked: `tests/concurrency_batch4a_test.php`
- Untracked: `PHASE_5H_5_FINAL_TEST_REPORT.md`
