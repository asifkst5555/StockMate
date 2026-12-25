# Phase 0 — Final Implementation Readiness Plan & Dependency Graph

**Baseline:** `/Users/macminim4/Projects/StockMate` (`main` @ `54fe961be8fef291388567d2129a595b4fdf7956` + preserved working tree)  
**Purpose:** Phased, conflict-safe execution sequence with explicit workstream boundaries, migration prerequisites, verification gates, and rollback strategies.

---

## 1. Workstream Conflict & Change Ownership Analysis

Because **97 tracked modified files** and **108 untracked non-chunk files** span 7 active uncommitted workstreams, any P0/P1/P2 work must respect these exact file boundaries:

| Proposed Phase | Overlapping Modified / Untracked Files | Conflict Risk | Reusable Existing Code | Safe Implementation Boundary |
|---|---|---|---|---|
| **Pre-Phase: Git & Migration Hygiene** | All 97 modified + 108 non-chunk + 218 chunk files | **High** if mixed into a single commit or cleaned blindly | `STOCKMATE_GIT_SAFETY_SNAPSHOT_2026_12_25.md`, `public/mix-manifest.json` | Stage & commit (or branch-preserve) existing completed workstreams *only with user approval* before starting P0 edits; exclude `.phpunit.result.cache` & unreferenced stale chunks in `public/js/chunks/`. |
| **P0-1 (Tenant Isolation)** | `app/Models/PaymentMethod.php` (Cash Drawer), `app/Traits/Multitenantable.php` | Low–Med | `TenantExists` rule, `UserAuthorizationService` | Edit `Multitenantable`, 8 master controllers, and `$fillable` arrays cleanly; preserve Cash Drawer `isCashMethod()` / `drawer_impact_type` additions in `PaymentMethod.php`. |
| **P0-2 (Upgrade & IDOR)** | `app/Services/Documents/DocumentDataService.php` (Reporting/PDF) | Low | `DocumentDataService::resolveStoreMetaForReport()` | Keep existing PDF payload changes in `DocumentDataService.php`; only change method visibility (`public`) and call it from `UniversalReportService.php`. |
| **P0-3 (Settings, Secrets, Auth)** | `app/Http/Controllers/API/SettingAPIController.php`, `app/Repositories/SettingRepository.php` (Cash Drawer) | Medium | `SadminSettingAPIController::getPaymentSettings()` masking pattern, `UserAuthorizationService::revokeUserSessionsAndTokens()` | Add `UploadedFile` checks and request validation in `SettingAPIController`/`SettingRepository` without touching `POS_SETTING_DEFAULTS` or `pos_cd_*` keys. |
| **P0-4 (Financial Integrity)** | `app/Repositories/SaleRepository.php`, `SaleReturnRepository.php`, `SalesPaymentRepository.php`, `app/Http/Controllers/API/ExpenseAPIController.php`, `app/Services/Lifecycle/ApprovalWorkflowService.php` | **High** | `SaleRepository::isSaleOrPaymentsInClosedShift()`, `SalesPaymentRepository::updateSalePayment()` idempotency logic | Build directly on Cash Drawer's `DenominationService` + `CashDrawerShiftService` and Lifecycle's `lifecycle_state` column checks; never revert Cash Drawer shift hooks or `recurringOccurrence` eager loads. |
| **P0-5 (Error Handler & LIKE)** | `app/Services/Reporting/SalesReportQueryService.php` (Reporting) | Low | `LifecycleController` / `SubscriptionRepository` `LIKE` escaping pattern | Add shared `escapeLike()` helper without altering `SalesReportQueryService` filter semantics. |
| **P1 (Subscriptions & Entitlements)** | `routes/api.php` (Cash Drawer + Recurring Expenses + RBAC), `resources/pos/src/App.js` (Nav Redesign) | **High** | `SubscriptionLifecycleService`, `SubscriptionAccessService`, `EntitlementResolverService`, `CheckSubscription` | Update backend `PlanFeatureService`, `PlanRepository`, `SubscriptionRepository`, `UserAPIController::config`, and `PaymentWebhookController` first; coordinate `routes/api.php` middleware additions with Cash Drawer & Recurring Expenses groups. |
| **P2 (Module Catalog, Sadmin, RBAC)** | `app/Models/User.php`, `app/Services/Rbac/RoleTemplateRegistry.php`, `resources/pos/src/config/asideConfig.js`, `routes.js` | **High** | `ModuleRegistryService`, `EntitlementResolverService`, `RoleResolutionService`, `ModuleRegistry.jsx`, `FeaturesRegistry.jsx`, `TenantEntitlements.jsx` | Preserve `User::hasPermissionTo()` active-role resolution and `asideConfig.js` navigation redesign; extend `User::hasPermissionTo()` catch guard & `PermissionRepository` additively. |

---

## 2. Dependency Graph & Parallelism Plan

```mermaid
flowchart TD
    G0["Pre-Phase: Working Tree Commit/Isolation + Isolated MySQL Test Env"] --> P01["P0-1: Tenant Isolation & VariationType IDOR"]
    G0 --> P02["P0-2: Remove upgrade.php + Coupon/UniversalReport IDOR"]
    G0 --> P03["P0-3: Settings Upload, .env & Auth Token Hardening"]
    G0 --> P04["P0-4: Financial Immutability & storeSalePayment Idempotency"]
    G0 --> P05["P0-5: Handler HTTP Status & LIKE Escaping"]

    P01 & P02 & P03 & P04 & P05 --> P11["P1-1: Grace Period + PlanFeatureService + config() Fix"]
    G0 --> P12["P1-2: PlanRepository <-> plan_entitlements Sync + Portal Fixes"]
    G0 --> P15["P1-5: Webhook Dispute Fencing + Active Plan Checkout + PaymentSettings UI"]

    P12 --> P21["P2-1: Unify Global Module Catalog & Missing Modules"]
    P11 & P21 --> P13["P1-3: Close Route plan_feature Gaps"]
    P11 & P12 & P13 & P15 --> P14["P1-4: Staging Enablement of enforce_lifecycle_access & enforce_quotas"]

    P21 --> P22["P2-2: Sadmin Dashboard Metrics & Health Center"]
    P03 --> P23["P2-3: RBAC Polish & Durable DB::afterCommit Cache"]
    P21 & P23 --> P24["P2-4: Store-Level Module Toggles & Industry Onboarding"]

    G0 --> P31["P3-1: Full CI Pipeline (PHPUnit + MySQL 8 + Jest + Build)"]
    P31 --> P32["P3-2: stock_movements Indexes, FIFO Valuation & N+1 Fixes"]
    P31 --> P33["P3-3: /api/health, Correlation Logs & Redis Readiness"]
    P01 --> P34["P3-4: Store Context Session Sync & Tenant Barcode Paths"]

    P31 --> P41["P4-1: Extract HishnaPiecesUnitService to Store Setting"]
    P41 --> P42["P4-2: Global Currency/Phone/Locale/RTL CSS"]
    P41 --> P43["P4-3: Design System & WCAG 2.2 AA Polish"]

    P24 & P42 --> P51["P5-1: Custom EAV Attributes & Industry Packs"]
    P14 & P15 --> P52["P5-2: SaaS Billing Invoices, Tax/VAT & Auto-Renewals"]
    P23 --> P53["P5-3: User Permission Overrides, TOTP MFA & Support Admin"]
```

- **Safe Parallel Tracks:**
  - Within **P0**, `P0-1`, `P0-2`, `P0-3`, and `P0-5` touch disjoint files and can run in parallel once working-tree ownership is locked. `P0-4` touches shared Cash Drawer/Lifecycle repositories and should run carefully in coordination.
  - Within **P1**, `P1-1`, `P1-2`, and `P1-5` can run in parallel; `P1-3` depends on `P2-1` (registering missing modules before adding `plan_feature:` middleware), and `P1-4` (turning on flags) **must** wait for `P1-1`, `P1-2`, `P1-3`, and `P1-5`.
  - **P3-1 (CI Modernization)** has zero code conflicts and can run immediately alongside P0 to give automated feedback on every subsequent phase.

---

## 3. Detailed Execution Phases

### Phase 0.5 (Prerequisite Release Hygiene) — Working Tree & Isolated MySQL Setup
- **Objectives:** Safely stage/commit existing verified workstreams (with user approval) into logical PRs/commits (`Lifecycle Governance`, `Cash Drawer`, `Recurring Expenses`, `Reporting & RTL PDFs`, `Navigation Redesign`, `RBAC Cache`) and provision an isolated MySQL 8 test DB (`digital_inventory_pos_test`) + run `2026_12_26_*` pending migrations locally after backup.
- **Affected Files:** Existing working tree + `.env.testing` (untracked/local).
- **Dependencies:** User approval before any Git staging/commit or migration execution.
- **Migration Requirements:** Verify 0 orphan FKs on local/staging snapshot; run pending `2026_12_26_100001`, `200001`, `200002` against local dev after backup.
- **Risk:** Low (High if skipped — uncommitted files would collide with P0/P1 edits).
- **Complexity:** **M**

---

### Phase 1 — P0 Security Hotfixes (`P0-1`, `P0-2`, `P0-3`, `P0-5`)
- **Objectives:** Close all P0 tenant isolation, IDOR, upgrade route, file-path injection, secret exposure, `.env` newline injection, token revocation, auth throttling, HTTP status coercion, and `LIKE` wildcard gaps.
- **Exact Affected Files:**
  - `app/Traits/Multitenantable.php`, 44 tenant-owned models (`$fillable`), 8 master controllers (`Unit`, `BaseUnit`, `Brand`, `ProductCategory`, `ExpenseCategory`, `Taxes`, `PaymentMethod`, `Variation`), `app/Repositories/VariationRepository.php`
  - `routes/web.php`, `routes/upgrade.php` (delete), `app/Http/Controllers/API/CouponCodeAPIController.php`, `app/Services/Reporting/UniversalReportService.php`, `app/Services/Documents/DocumentDataService.php`
  - `app/Http/Controllers/API/SettingAPIController.php`, `app/Repositories/SettingRepository.php`, `app/Http/Controllers/Sadmin/SadminSettingAPIController.php`, `app/Repositories/SadminSettingRepository.php`, `app/DotenvEditor.php`, `app/Http/Controllers/API/AuthController.php`, `app/Http/Controllers/API/UserAPIController.php`, `routes/api.php`
  - `app/Exceptions/Handler.php`, `app/Services/Reporting/SalesReportQueryService.php`, `app/Http/Controllers/API/{ReportAPIController.php, PurchaseAPIController.php, ExpenseAPIController.php}`
- **Dependencies:** Pre-Phase working-tree safety; check frontend Axios 500 handling (`apiConfig.js`) for `P0-5`.
- **Migration Requirements:** Optional `sessions` table migration if switching `SESSION_DRIVER=database` (`P0-3`).
- **Risk Level:** Low–Medium
- **Regression Tests:** Cross-tenant `tenant_id` injection tests (8 resources), `VariationType` IDOR tests, `CouponCode` column tampering tests, `UniversalReportController` foreign `store_id` 403 tests, `upgrade.php` 404 tests, Settings string-path upload 422 tests, `.env` newline & masked `mail_password` tests, token revocation + `429` throttle tests, `Handler` 500/422 tests, `LIKE` `%`/`_` tests.
- **Browser QA:** Login/logout, password reset, tenant Settings logo upload, Sadmin Mail Settings save, Report preview/export.
- **Rollback Strategy:** Reversible per-PR revert; `Handler.php` & `SESSION_DRIVER` controlled via targeted commits/env.
- **Definition of Done:** All P0-1/2/3/5 automated tests pass on SQLite + isolated MySQL; zero `tenant_id` in tenant model `$fillable`; zero `$request->all()` on vulnerable endpoints.
- **Complexity:** **L**

---

### Phase 2 — P0 Financial & Lifecycle Integrity (`P0-4`)
- **Objectives:** Enforce `lifecycle_state` (`voided`/`reversed`) immutability across Returns/Adjustments/Transfers/Expenses; preserve reversed `SalesPayment` audit rows during sale edits; add `Idempotency-Key` + closed-shift/register protection to `SalesPaymentRepository::storeSalePayment()`; tighten `ApprovalWorkflowService` owner check; stop swallowing audit exceptions in `SaleRepository`.
- **Exact Affected Files:**
  - `app/Repositories/{SaleReturnRepository.php, PurchaseReturnRepository.php, AdjustmentRepository.php, TransferRepository.php, SaleRepository.php, SalesPaymentRepository.php}`
  - `app/Http/Controllers/API/ExpenseAPIController.php`
  - `app/Services/Lifecycle/ApprovalWorkflowService.php`
- **Dependencies:** Pre-Phase separation of Cash Drawer & Lifecycle Governance diffs; Cash Drawer (`2026_12_25_100001–100005`) & Lifecycle (`2026_12_24_000001–000005`) schemas present on target DBs.
- **Migration Requirements:** None beyond existing pending Cash Drawer & Lifecycle migrations.
- **Risk Level:** Medium (must not break legitimate active-document edits or Cash Drawer shift movements).
- **Regression Tests:** Post-reversal edit rejection (`422`) on all 5 document types; sale edit to `UNPAID` preserving `entry_type='reversal'`/`lifecycle_state='reversed'` `SalesPayment` rows; `storeSalePayment()` `Idempotency-Key` replay/conflict + closed-shift `422` tests; delegated-admin maker-checker test.
- **Browser QA:** POS sale, partial payment, sale edit, sale return, cash shift close + subsequent payment block verification.
- **Rollback Strategy:** Isolated repository/service commits revertible without schema rollback.
- **Definition of Done:** All financial lifecycle & Cash Drawer PHPUnit + Jest tests pass on SQLite and isolated MySQL concurrency runs.
- **Complexity:** **M**

---

### Phase 3 — P1 Subscription Lifecycle, Entitlement Sync & Billing (`P1-1`, `P1-2`, `P1-5`)
- **Objectives:** Fix `PlanFeatureService` & `UserAPIController::config()` grace-period handling; populate `grace_period_ends_at` on creation; synchronize `PlanRepository` with `plan_entitlements`; fix `CustomerSubscriptionPortalController::formatPlan()`, `SubscriptionAPIController::getPlans()`, and `custom_duration_days`; add webhook dispute `assertWebhookOwnership()` and `$plan->is_active` checkout checks; fix `PaymentSettings.jsx` and build Sadmin Payment Operations UI.
- **Exact Affected Files:** `app/Services/PlanFeatureService.php`, `app/Repositories/{SubscriptionRepository.php, PlanRepository.php, AdminRepository.php}`, `app/Http/Controllers/API/{UserAPIController.php, CustomerSubscriptionPortalController.php, SubscriptionAPIController.php}`, `app/Http/Controllers/{PaymentWebhookController.php, StripePaymentController.php, PaypalPaymentController.php, RazorpayPaymentController.php, PaystackPaymentController.php}`, `resources/pos/src/components/admin/AdminSettings/PaymentSettings.jsx`, new Sadmin payment-operations UI.
- **Dependencies:** Phase 1 & 2 complete (or parallelizable on separate files after Pre-Phase).
- **Migration Requirements:** Idempotent backfill/sync script or migration ensuring `plan_entitlements` matches `plan_features` for existing plans.
- **Risk Level:** Medium
- **Regression Tests:** Grace-period `PlanFeature` + `/api/config` tests; `PlanRepository::updatePlan` -> `EntitlementResolverService` sync tests; portal `formatPlan()` & `getPlans()` tests; webhook lease-loss tests on Paystack/Razorpay/PayPal disputes; inactive-plan checkout `422` tests; `PaymentSettings.jsx` Jest test.
- **Browser QA:** Tenant subscription portal compare/upgrade views; Sadmin Plan create/edit; Sadmin Payment Settings masked-secret save.
- **Rollback Strategy:** Leave `SUBSCRIPTION_ENFORCE_LIFECYCLE_ACCESS=false` and `SUBSCRIPTION_ENFORCE_QUOTAS=false` until Phase 5 rollout gate.
- **Definition of Done:** Zero discrepancy between `CheckSubscription`, `CheckPlanFeature`, `EntitlementResolverService`, and `/api/config` across all 8 subscription states.
- **Complexity:** **L**

---

### Phase 4 — P2 Module Catalog, Super Admin & RBAC (`P2-1`, `P2-2`, `P2-3`, `P1-3`)
- **Objectives:** Register all 15+ modules (`expenses`, `recurring_expenses`, `cash_drawer`, `import_wizard`, `lifecycle_governance`, `store_backups`) in `SaasModuleRegistrySeeder`; enforce `parent_id` active cascade; derive `PlanFeatureService::FEATURE_PERMISSION_MAP` dynamically; wire Plan Entitlements UI; close `routes/api.php` `plan_feature` gaps (`GET /api/units`, etc.); fix Sadmin dashboard metrics + health summary; harden `User::hasPermissionTo()`, `DB::afterCommit()` permission cache flush, and `PermissionRepository` granular list; enforce `active_role` on all `role:*` routes.
- **Exact Affected Files:** `database/seeders/SaasModuleRegistrySeeder.php`, `app/Services/Saas/{ModuleRegistryService.php, EntitlementResolverService.php}`, `app/Services/PlanFeatureService.php`, `routes/api.php`, `app/Http/Controllers/Sadmin/DashboardAPIController.php`, `app/Models/User.php`, `app/Repositories/{PermissionRepository.php, RoleRepository.php, UserRepository.php}`, `resources/pos/src/components/admin/{plans/*, modules/*, dashboard/*}`, `resources/pos/src/config/asideConfig.js`.
- **Dependencies:** Phase 3 (`P1-2` sync).
- **Migration Requirements:** Idempotent migration/seeder adding missing `saas_modules`/`saas_features` rows and backfilling `plan_entitlements` (default-enabled for existing plans so active subscribers are not unexpectedly locked out).
- **Risk Level:** Medium–High (adding `plan_feature` middleware to previously ungated routes requires accurate backfill of existing plans!).
- **Regression Tests:** Module dependency & parent-toggle tests; route `plan_feature` 403 matrix tests; stale Spatie cache `hasPermissionTo()` test; `PermissionRepository` lifecycle/cash-drawer inclusion test; Sadmin dashboard multi-currency/lifecycle metric tests; Jest `asideConfig.js` fail-closed tests.
- **Browser QA:** Sadmin Modules, Plan Entitlements editor, Tenant Overrides, Dashboard KPIs, Tenant Role edit screen showing lifecycle & cash-drawer permissions.
- **Rollback Strategy:** Feature toggle / seeder backup + revert middleware route additions if any existing plan backfill is incomplete.
- **Definition of Done:** Single source of truth for all modules; zero `PermissionDoesNotExist` on stale caches; accurate Sadmin metrics.
- **Complexity:** **XL**

---

### Phase 5 — P1 Enforcement Activation (`P1-4`)
- **Objectives:** Enable `SUBSCRIPTION_ENFORCE_LIFECYCLE_ACCESS=true`, `SUBSCRIPTION_ENFORCE_QUOTAS=true`, and evaluated `SUBSCRIPTION_REMINDERS_ENABLED=true` in staging/production `.env` + add expired `PaymentIntent` TTL cleanup job.
- **Exact Affected Files:** `.env.example` / deployment env config, scheduled `PaymentIntent` cleanup command/job in `app/Console/Kernel.php`.
- **Dependencies:** **Strict:** Phases 3 & 4 (`P1-1`, `P1-2`, `P1-3`, `P2-1`) MUST pass completely first.
- **Migration Requirements:** None.
- **Risk Level:** High (directly governs tenant write/read/quota access).
- **Regression Tests:** Full lifecycle mode E2E tests (`FULL_ACCESS`, `GRACE_ACCESS`, `READ_ONLY`, `RESTRICTED`) + 7-resource quota enforcement tests.
- **Browser QA:** Trial expiration -> Grace banner -> Read-Only export verification -> Quota reached modal -> Renewal unlock.
- **Rollback Strategy:** Instant `.env` flip back to `false` (`config:clear`) without code or DB rollback.
- **Definition of Done:** Verified staging burn-in with zero false lockouts for paying/grace accounts.
- **Complexity:** **M**

---

### Phase 6 — P3 CI/CD, MySQL Parity, Performance & Observability (`P3-1` – `P3-4`)
- **Objectives:** Expand `.github/workflows/ci.yml` to full PHPUnit + MySQL 8 service + 104 Jest suites + `npm run production`; add `stock_movements` indexes; migrate `WarehouseInventoryValuationService` to `inventory_cost_layers`; fix `CustomReportQueryService` SQLite/MySQL compatibility & N+1 report queries & `getBestCustomersReport` year filter; add `/api/health` + correlation logging; fix `StoreBackupController` session priority & tenant-prefixed sale barcodes.
- **Exact Affected Files:** `.github/workflows/ci.yml`, `package.json`, new index migration, `WarehouseInventoryValuationService.php`, `CustomReportQueryService.php`, `ReportAPIController.php`, `StoreAPIController.php`, `StoreBackupController.php`, `SaleRepository.php`, `routes/api.php`.
- **Dependencies:** `P3-1` can start immediately in parallel with Phase 1; `P3-4` coordinates with `P0-1`/`P0-4`.
- **Migration Requirements:** Additive index migration on `stock_movements`.
- **Risk Level:** Low–Medium
- **Regression Tests:** Full CI green run (153 PHPUnit + MySQL concurrency + 104 Jest + Mix build); FIFO valuation & `/api/health` tests.
- **Browser QA:** Reports, valuation, store-switch + backup download, sale barcode print.
- **Rollback Strategy:** Drop added indexes if needed; barcode reader falls back to legacy path.
- **Definition of Done:** CI executes 100% of compatible PHPUnit, MySQL concurrency, Jest, and Mix build checks on every PR.
- **Complexity:** **L**

---

### Phase 7 — P4 Global Readiness, i18n & Design System Polish (`P4-1` – `P4-3`) & P2-4 Industry Onboarding
- **Objectives:** Extract `HishnaPiecesUnitService` hardcoded IDs (`1062`/`1063`) to store setting; eliminate 46 hardcoded `৳` fallbacks, forced `"bd"` phone default, and `bn`/`en`-only `<IntlProvider>`; convert directional CSS to logical properties; migrate remaining native `<select>` / `<input type="date">` controls to `ThemedSelect` / `StockMateDatePicker`; add `stores.industry_key` & store-level module toggles (`P2-4`).
- **Exact Affected Files:** `app/Services/Unit/HishnaPiecesUnitService.php`, `resources/pos/src/App.js`, `phoneUtils.js`, `stockmate-theme.css`, `ShiftReconciliationView.jsx`, `ProductCartList.js`, `MasterLayout.js`, `Store` model/migrations.
- **Dependencies:** Phase 4 (`P2-1`) and Phase 6 (`P3-1`).
- **Migration Requirements:** Additive `stores.industry_key` + `settings` backfill for stores `1062`/`1063`.
- **Risk Level:** Medium
- **Regression Tests:** Setting-driven `HishnaPiecesUnitService` tests; multi-locale/RTL Jest & Arabic PDF visual tests; WCAG keyboard/focus tests.
- **Browser QA:** Full LTR (`en`) and RTL (`ar`) POS, Reports, Settings, and Cash Drawer walkthroughs in headless Chrome.
- **Rollback Strategy:** Additive setting/schema; CSS/JS rebuilt cleanly via Mix.
- **Definition of Done:** Zero customer-specific IDs or region-locked defaults in core SaaS paths.
- **Complexity:** **L**

---

### Phase 8 — P5 Advanced Multi-Industry & Enterprise SaaS (`P5-1` – `P5-3`)
- **Objectives:** Extensible custom JSON/EAV attributes + `product_batches` (lot/expiry FIFO) + serial/IMEI tracking; formal SaaS billing invoices, tax/VAT engine & automated recurring card/mandate renewals; scoped `user_permission_overrides`, TOTP MFA (`2FA`), and read-only `Support Admin` Sadmin tier.
- **Dependencies:** Phases 4, 5, and 7.
- **Migration Requirements:** Additive schema migrations (`product_batches`, `saas_invoices`, `user_permission_overrides`, MFA columns).
- **Risk Level:** High (architectural extensions).
- **Complexity:** **XL**

---

## 4. Release Gates Summary (Go / No-Go Criteria)

1. **Gate 1 (Before Starting P0 Edits):** Explicit user approval on working-tree preservation/commit separation for existing 97 modified + 108 untracked non-chunk files.
2. **Gate 2 (Before Any Staging/Production Migration):** Verified pre-migration `mysqldump` backup + 0-orphan FK check + isolated MySQL test pass across `2026_12_24_*`, `2026_12_25_100001–100005`, `2026_12_26_100001`, and `2026_12_26_200001–200002`.
3. **Gate 3 (Before Enabling `enforce_lifecycle_access` / `enforce_quotas`):** P0-1..P0-5 + P1-1..P1-3 + P1-5 + P2-1 verified green on MySQL + Jest + populated Chrome QA.
4. **Gate 4 (Before Production Deployment):** Full CI green (`153` PHPUnit + MySQL concurrency + `104` Jest + `npm run production`) and verified backup/restore drill in staging.
