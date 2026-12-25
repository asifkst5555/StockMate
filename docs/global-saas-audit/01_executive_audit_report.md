# Document 1 — Executive Audit Report

**Audit Date:** 2026-12-25  
**Target Repository:** `/Users/macminim4/Projects/StockMate` (`main` @ `54fe961be8fef291388567d2129a595b4fdf7956`)  
**Audit Mode:** Strictly Read-Only Baseline Assessment

---

## 1. Current Baseline & Working Tree Delta

An inspection of the working tree against [STOCKMATE_GIT_SAFETY_SNAPSHOT_2026_12_25.md](file:///Users/macminim4/Projects/StockMate/docs/qa/STOCKMATE_GIT_SAFETY_SNAPSHOT_2026_12_25.md) (`2026-12-25T20:44:44+06:00`) confirms that `HEAD` remains `54fe961be8fef291388567d2129a595b4fdf7956` on `main`, with **0 staged changes**, and additional local development since the snapshot:

| Metric | Snapshot (`20:44`) | Current Baseline (`22:11+`) | Delta Notes |
|---|---:|---:|---|
| Tracked Modified Files | 89 | **97** | +8 files (incl. `app/Console/Kernel.php`, `ExpenseAPIController.php`, `Expense.php`, `ExpenseRepository.php`, `User.php`, `StockMateDatePicker.jsx`, `ThemedSelect.jsx`) |
| Untracked Non-Chunk Files | 76 | **101** | +25 files (incl. Recurring Expenses workstream & `2026_12_26_200001..200002` migrations, `SettingsAdminRbacTest.php`) |
| Untracked Asset Chunks (`public/js/chunks/`) | 180 | **218** | +38 chunk/license files after newer Mix rebuilds (`lifecycle-governance.f42f0c40.js`, `expenses.873b8754.js`) |

> [!IMPORTANT]
> The repository contains **8+ pending/uncommitted workstreams** (Lifecycle Governance, Cash Drawer & Denominations, Recurring Expenses, Reporting & Arabic RTL PDFs, Navigation Redesign, RBAC/Settings Cache Remediation, UI Theme Refinements) and **unexecuted local migrations** (`2026_12_25_100001..100005`, `2026_12_26_100001`, `2026_12_26_200001..200002`). Staging/deployment separation and migration ordering are critical prerequisites before any release.

---

## 2. Overall Platform Assessment

StockMate has evolved significantly beyond a basic single-store POS script (InfyOm/Laravel 10 + React 17 SPA) into a **capable single-database multi-tenant, multi-store operations platform** with unusually strong domain engineering in several critical subsystems—particularly **FIFO inventory cost layering, supplier ledger invariants, cash drawer reconciliation, lifecycle reversal/approval governance, payment webhook hardening, and backup/restore quiescence**.

However, as a **global multi-industry SaaS platform**, StockMate is currently in a **transitional hybrid state**:

- **SaaS Infrastructure vs. Runtime Activation:** Enterprise SaaS components (e.g., `SaasModule`/`SaasFeature`/`PlanEntitlement` registry, `SubscriptionAccessService` lifecycle modes, `SubscriptionQuotaService` 7-resource quotas, automated reminders) exist in code, **but key enforcement flags default to `false`** in [subscription.php](file:///Users/macminim4/Projects/StockMate/config/subscription.php#L66-L90), and newer business modules (Expenses, Recurring Expenses, Cash Drawer, Import Wizard, Lifecycle Governance, Store Backups) are **not registered** in the SaaS module catalog or `plan_feature` middleware.
- **Tenancy Architecture Mismatch:** `stancl/tenancy` is configured in [tenancy.php](file:///Users/macminim4/Projects/StockMate/config/tenancy.php) and [TenancyServiceProvider.php](file:///Users/macminim4/Projects/StockMate/app/Providers/TenancyServiceProvider.php), yet runtime isolation operates strictly via **single-database row-level scoping** (`Multitenantable` trait + manual `tenant_id` filters), with `MultiTenantMiddleware` unused on routes and `BootstrapTenancy` commented out.
- **Authorization & Data Integrity Consistency:** While core sales, purchases, and RBAC resolution have undergone deep remediation, several **legacy controllers/repositories** still use `$request->all()` with `tenant_id` in `$fillable`, query-builder updates bypassing Eloquent `$fillable`, unvalidated `store_id` in `UniversalReportService`, and unauthenticated legacy upgrade routes.

---

## 3. Verified Architectural Strengths (Retain & Build Upon)

1. **Financial & Inventory Integrity Sub-Ledgers:**
   - Deterministic `(warehouse_id, product_id)` sorted `lockForUpdate()` in [StockMovementService.php](file:///Users/macminim4/Projects/StockMate/app/Services/StockMovementService.php#L37-L57) preventing deadlocks and negative stock.
   - FIFO batch cost layers (`inventory_cost_layers`) and consumed batch snapshots in [InventoryCostingService.php](file:///Users/macminim4/Projects/StockMate/app/Services/InventoryCostingService.php) preserving exact historical COGS across sales, transfers, adjustments, and returns.
   - Append-only Option B+ Supplier Ledger (`purchase_payments`, `purchase_payment_allocations`) with lock-graph ordering and mathematical invariant verification in [SupplierLedgerService.php](file:///Users/macminim4/Projects/StockMate/app/Services/SupplierLedger/SupplierLedgerService.php).
   - Integer minor-unit (`* 100`) cash drawer accounting, DB-enforced single-open-shift locks (`active_terminal_lock`, `active_cashier_lock`), blind-close redaction, and maker-checker variance reconciliation in [CashDrawerShiftService.php](file:///Users/macminim4/Projects/StockMate/app/Services/CashDrawer/CashDrawerShiftService.php).
2. **Lifecycle Governance & Immutable Audit Architecture:**
   - Zero Laravel `SoftDeletes` across models—preserving historical reporting via explicit `is_active` / `lifecycle_state` (`posted`/`voided`/`reversed`), FK hardening (`2026_12_24_000004` replacing `ON DELETE CASCADE` with `ON DELETE RESTRICT`), `LogicException`-protected append-only audit logs (`LifecycleAuditLog`, `SubscriptionAuditLog`, `SaasEntitlementAuditLog`), and TOCTOU `target_state_hash` verification in [LifecycleOrchestratorService.php](file:///Users/macminim4/Projects/StockMate/app/Services/Lifecycle/LifecycleOrchestratorService.php).
3. **RBAC Single-Effective-Role Resolution:**
   - [RoleResolutionService.php](file:///Users/macminim4/Projects/StockMate/app/Services/Rbac/RoleResolutionService.php) + [User.php](file:///Users/macminim4/Projects/StockMate/app/Models/User.php#L115-L165) eliminate permission unioning, block direct `model_has_permissions` bypasses on staff, enforce store > owner > legacy > system-preset precedence, and bypass stale `spatie.permission.cache` for active-role checks.
4. **Payment Webhook & Settlement Concurrency Defense:**
   - Cryptographic signature verification prior to DB locking across Stripe, PayPal, Razorpay, and Paystack, combined with lease + fencing tokens, MySQL 1062 unique-collision recovery, and out-of-order dispute protection in [PaymentWebhookController.php](file:///Users/macminim4/Projects/StockMate/app/Http/Controllers/PaymentWebhookController.php) and [PaymentIntentService.php](file:///Users/macminim4/Projects/StockMate/app/Services/PaymentIntentService.php).
5. **Backup, Restore & Operational Quiescence Engineering:**
   - Streaming AES-encrypted full-system backup/restore with topological Kahn FK ordering, `flock` inode locking (`RestoreWriterLock`), and durable `RestoreOperationalGuard` state machine.
6. **Fail-Closed Test Database Safety Guard:**
   - [TestDatabaseGuard.php](file:///Users/macminim4/Projects/StockMate/tests/TestDatabaseGuard.php) blocks accidental execution against dev/prod databases in PHPUnit.

---

## 4. Critical Weaknesses & Security Risks (Immediate Attention)

| Severity | Finding Summary | Primary Location |
|---|---|---|
| **Critical** | **Mass-assignment `tenant_id` injection** on 8+ models (`Unit`, `BaseUnit`, `Brand`, `ProductCategory`, `ExpenseCategory`, `Taxes`, `PaymentMethod`, `Variation`) via `$request->all()` + `tenant_id` in `$fillable` + `Multitenantable::saving` only filling when empty. | [Multitenantable.php](file:///Users/macminim4/Projects/StockMate/app/Traits/Multitenantable.php#L17-L21), [UnitAPIController.php](file:///Users/macminim4/Projects/StockMate/app/Http/Controllers/API/UnitAPIController.php#L52-L71) |
| **Critical** | **Cross-tenant `VariationType` IDOR** in `VariationRepository::update()` allows renaming/deleting any tenant's variation types via `variation_types[].id` / `deleted_variation_types[].id` without checking `variation_id`. | [VariationRepository.php](file:///Users/macminim4/Projects/StockMate/app/Repositories/VariationRepository.php#L73-L96) |
| **High** | **Unauthenticated DB migration routes** (`/upgrade/database`, `/upgrade-to-v1-2-0`) in `web.php` gated only by `UPGRADE_MODE` env flag. | [upgrade.php](file:///Users/macminim4/Projects/StockMate/routes/upgrade.php#L6-L30) |
| **High** | **Query-builder mass-assignment bypass** in `CouponCodeAPIController::update()` (`->where('id', ...)->update($request->all())`), bypassing `$fillable` and allowing `tenant_id` / usage counter tampering. | [CouponCodeAPIController.php](file:///Users/macminim4/Projects/StockMate/app/Http/Controllers/API/CouponCodeAPIController.php#L71-L78) |
| **High** | **Cross-tenant Store Branding / PII IDOR & Super Admin query bug** in `UniversalReportService::buildDataset()` passing unvalidated `store_id` to `DocumentDataService::resolveStoreMeta()` instead of `resolveStoreMetaForReport()`. | [UniversalReportService.php](file:///Users/macminim4/Projects/StockMate/app/Services/Reporting/UniversalReportService.php#L217-L253) |
| **High** | **Subscription Grace Period vs. PlanFeature contradiction:** `CheckSubscription` allows `GRACE_ACCESS`, while `PlanFeatureService::resolveActiveSubscription()` requires `end_date >= now()`, stripping all paid permissions during grace period. | [PlanFeatureService.php](file:///Users/macminim4/Projects/StockMate/app/Services/PlanFeatureService.php#L72-L87) |
| **High** | **`plan_features` vs. `plan_entitlements` drift:** `PlanRepository` updates `plan_features` only; `EntitlementResolverService` prefers `plan_entitlements` (seeded once by `SaasModuleRegistrySeeder`), leaving plan edits ineffective. | [PlanRepository.php](file:///Users/macminim4/Projects/StockMate/app/Repositories/PlanRepository.php#L56-L120), [EntitlementResolverService.php](file:///Users/macminim4/Projects/StockMate/app/Services/Saas/EntitlementResolverService.php#L77-L88) |
| **High** | **Reversed/voided records still mutable** in `SaleReturnRepository`, `PurchaseReturnRepository`, `AdjustmentRepository`, `TransferRepository`, and `ExpenseAPIController::update()`, plus hard-deletion of reversed `SalesPayment` rows on `SaleRepository::updateSale()`. | [SaleReturnRepository.php](file:///Users/macminim4/Projects/StockMate/app/Repositories/SaleReturnRepository.php#L744), [SaleRepository.php](file:///Users/macminim4/Projects/StockMate/app/Repositories/SaleRepository.php#L402-L652) |

---

## 5. SaaS Maturity, Scalability, Industry & Readiness Gaps

1. **Super Admin & Global Module Catalog Gaps:**
   - `SaasModuleRegistrySeeder` covers only 6 modules / 7 features; newer modules (Expenses, Recurring Expenses, Cash Drawer, Import Wizard, Lifecycle Governance, Store Backups, Custom Reports) lack module/feature gating.
   - Super Admin dashboard metrics (`Sadmin\DashboardAPIController::dashboard`) count `active_users` without `status = 1`, `active_subscriptions` without `end_date >= now()`, and sum multi-currency revenue without FX normalization or refund deductions.
   - No UI exists for `sadmin/plans/{plan}/entitlements` or `sadmin/payment-operations/*` recovery tools.
   - `PaymentWebhookController` omits `assertWebhookOwnership()` fencing checks on Paystack, Razorpay, and PayPal dispute handlers.
2. **RBAC & Auth Hardening Gaps:**
   - `User::hasPermissionTo()` can throw `PermissionDoesNotExist` when `spatie.permission.cache` is stale for a newly added permission the user lacks; `User::hasRole()` lacks `active_role` filtering; `PermissionRepository` omits lifecycle (17) and cash-drawer (4) standalone permissions.
   - Missing token revocation on password reset / password change / user role downgrade; weak rate limiting (`150/min`) on `/api/login`, `/api/reset-password`, `/api/validate-auth-token`.
   - Default `SESSION_DRIVER=file` makes `revokeUserSessionsAndTokens()` unable to purge cookie sessions immediately.
3. **Scalability & Reliability Risks:**
   - Single-node defaults (`CACHE_DRIVER=file`, `QUEUE_CONNECTION=database`, Hostinger `scheduleInProcess` cron) cannot scale horizontally without Redis cache/queues and dedicated worker supervisors.
   - `Handler::render()` coerces unhandled JSON exceptions to HTTP `422` (masking `500`/`410`/`503` from monitoring); no `/health` or `/up` endpoint exists; `stock_movements` lacks `(reference_type, reference_id)` and `(tenant_id, created_at)` indexes.
   - **CI Coverage Gap:** `.github/workflows/ci.yml` executes only 14 of 151 PHP tests (~9%), runs zero MySQL tests, and runs zero of the 104 Jest tests or frontend production builds.
4. **Industry Extensibility & Global Readiness Gaps:**
   - `DynamicFormFieldRegistry` only toggles/relabels existing DB columns; no EAV/JSON custom attributes, batch/lot expiry tracking (Pharmacy), serial/IMEI tracking (Electronics), or table/KOT workflows (Restaurant) exist.
   - **Hardcoded tenant & regional assumptions:** `HishnaPiecesUnitService` hardcodes stores `1062`/`1063` in core product/sale/import code; `46` non-test files fall back to `৳`; `phoneUtils.js` forces `"bd"` (`+880`); `App.js` hardcodes `<IntlProvider locale>` to `"bn"` or `"en"`; `11` UI files use native `<select>` or `<input type="date">` instead of `ThemedSelect`/`StockMateDatePicker`.

---

## 6. Immediate Priorities (Before Production Rollout)

1. **P0 — Security & Tenant Isolation Hotfixes:** Remove `routes/upgrade.php`; fix `CouponCodeAPIController::update()`, `VariationRepository::update()`, mass-assignment `tenant_id` injection across 8+ models/controllers, `UniversalReportService` store IDOR, and `SettingAPIController` `UploadedFile` validation.
2. **P0 — Financial & Lifecycle Guardrails:** Enforce `lifecycle_state` immutability on Return/Adjustment/Transfer/Expense updates; stop hard-deleting reversed `SalesPayment` rows in `SaleRepository`; add idempotency + closed-shift guard to `SalesPaymentRepository::storeSalePayment()`.
3. **P1 — Subscription & Entitlement Unification:** Fix `PlanFeatureService` grace-period mismatch; synchronize `PlanRepository` with `plan_entitlements`; unify `CustomerSubscriptionPortalController::formatPlan()` and `UserAPIController::config()`; add `assertWebhookOwnership()` to all dispute handlers; evaluate enabling `SUBSCRIPTION_ENFORCE_LIFECYCLE_ACCESS` and `SUBSCRIPTION_ENFORCE_QUOTAS` after staging verification.
4. **P1 — Working Tree & Migration Hygiene:** Stage and verify cleanly separated commits and test the 8 pending migrations against an isolated MySQL/MariaDB database before production deployment.
