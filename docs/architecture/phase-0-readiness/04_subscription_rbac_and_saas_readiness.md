# Phase 0 — Subscription, RBAC & SaaS Architecture Readiness (P1 & P2)

**Scope:** Read-only validation of P1 Subscription & Entitlement Architecture and P2 Super Admin, Global Module Catalog & RBAC readiness.  
**Safety Status:** No subscription flags (`config/subscription.php`), subscription records, payment configs, or permissions were altered.

---

## 1. P1 Subscription & Entitlement Validation

### 1.1 Lifecycle States & Grace-Period Contradiction (`CONFIRMED_UNRESOLVED`)
- **`SubscriptionLifecycleService` (`app/Services/Subscription/SubscriptionLifecycleService.php:10–135`):**
  - Cleanly evaluates `TRIAL`, `ACTIVE`, `PENDING_PAYMENT`, `PAST_DUE`, `GRACE_PERIOD`, `SUSPENDED`, `EXPIRED`, `CANCELLED`.
  - `resolveGoverningSubscription(int $ownerId)` (`lines 96–135`) prioritizes: (1) active unexpired subscription/trial (`end_date >= $now`), (2) active subscription inside `grace_period_ends_at >= $now`, (3) latest subscription record.
- **`SubscriptionAccessService` (`app/Services/Subscription/SubscriptionAccessService.php:27–45`):**
  - Maps `ACTIVE`/`TRIAL` -> `FULL_ACCESS`, `GRACE_PERIOD` -> `GRACE_ACCESS` (`canRead = true`, `canWrite = true`), `PAST_DUE`/`EXPIRED` -> `READ_ONLY` (`GET` allowed, writes `403`), `SUSPENDED`/`CANCELLED`/`PENDING_PAYMENT` -> `RESTRICTED`.
- **Contradiction #1 (`PlanFeatureService::resolveActiveSubscription`, `app/Services/PlanFeatureService.php:72–87`):**
  - Queries `where('status', Subscription::ACTIVE)->where('end_date', '>=', now())`, **excluding `GRACE_PERIOD`**. When `CheckSubscription` allows `GRACE_ACCESS`, `CheckPlanFeature` returns `403` and `getRestrictedPermissions()` strips all paid permissions.
- **Contradiction #2 (`SubscriptionRepository::createSubscription`, `app/Repositories/SubscriptionRepository.php:487–501`):**
  - Populates `start_date`, `end_date`, `trial_ends_at`, **never populates `grace_period_ends_at`**, causing paid/trial subscriptions to jump directly from `ACTIVE` to `EXPIRED` unless manually extended by Super Admin.
- **Contradiction #3 (`UserAPIController::config`, `app/Http/Controllers/API/UserAPIController.php:340–366`):**
  - Re-implements `$checkSubscription = $activeSubscription->end_date <= Carbon::now()` instead of calling `SubscriptionAccessService::getAccessSummary()`, diverging from `CheckSubscription` during grace/suspended/pending states.
- **Configuration State (`config/subscription.php:66–90`):**
  - `enforce_lifecycle_access = false`, `enforce_quotas = false`, `reminders_enabled = false` by default.

### 1.2 `plan_features` vs. `plan_entitlements` Synchronization (`CONFIRMED_UNRESOLVED`)
- `PlanRepository::storePlan()` and `updatePlan()` (`app/Repositories/PlanRepository.php:56–120`) update `plan_features` and `plan_limits` only.
- `EntitlementResolverService::resolveFeature()` (`app/Services/Saas/EntitlementResolverService.php:77–88`) reads `plan_entitlements` (`feature:<key>`) *before* falling back to `plan_features`.
- `SaasModuleRegistrySeeder` (`database/seeders/SaasModuleRegistrySeeder.php:191–218`) only backfills `plan_entitlements` once when run; subsequent edits via Super Admin Plan UI leave `plan_entitlements` stale.
- No Super Admin UI component under `resources/pos/src/components/admin/plans/` or `modules/` invokes `GET/PUT sadmin/plans/{plan}/entitlements`.

### 1.3 Public/Inactive Plan Visibility, Duration & Portal Serialization (`CONFIRMED_UNRESOLVED`)
- `CustomerSubscriptionPortalController::formatPlan()` (`app/Http/Controllers/API/CustomerSubscriptionPortalController.php:589–594`) serializes non-existent `$plan->planFeature->hrm`, `->barcode`, `->pos` (`false`), while omitting `pos_management`, `reports`, `adjustments`, `emails_support`, `sms_support`, `roles_permission`.
- Legacy `SubscriptionAPIController::getPlans()` (`app/Http/Controllers/API/SubscriptionAPIController.php:48–54`) returns all plans except `assign_while_register = 1` without filtering `is_active = 1` or `is_public = 1`.
- `Plan::custom_duration_days` is ignored in `SubscriptionRepository::createSubscription()` (`lines 436–450`), `SubscriptionAPIController::getComparePlans()` (`lines 82–96`), and `AdminRepository::updateAdmin()` (all default `Plan::UNLIMITED` to 1 year).

### 1.4 Module-Level Backend Enforcement & Billing Gaps (`CONFIRMED_UNRESOLVED`)
- **Route Middleware Gaps (`routes/api.php`):**
  - `GET /api/units` (`line 286`) overrides `line 270` and omits `plan_feature:inventory_management`.
  - Read routes for `brands`, `product-categories`, `products`, `main-products`, `variations`, and all routes for `coupon-codes`, `expenses`, `recurring-expenses`, `import-jobs`, `lifecycle`, and `store-backups` lack `plan_feature` gating.
- **Webhook Ownership & Inactive Plan Checkout (`PaymentWebhookController.php`, Gateway Controllers):**
  - `PaymentWebhookController` omits `$this->assertWebhookOwnership($webhookEvent, $token)` in Paystack (`lines 583–605`), PayPal (`lines 795–816`), and Razorpay dispute handlers.
  - `StripePaymentController`, `PaypalPaymentController`, `RazorpayPaymentController`, and `PaystackPaymentController` `generateSession()` methods do not reject inactive plans (`! $plan->is_active`).
  - `PaymentSettings.jsx` has a JS statement bug (`line 96`: semicolon after `razorpayEnv`), no webhook secret fields, and blocks saves when masked secrets are blank.
  - Zero Super Admin UI exists for `sadmin/payment-operations/*`.
- **Historical Data Preservation:** Verified clean — neither expiration (`READ_ONLY`), cancellation, downgrade, nor quota exhaustion deletes historical rows (`sales`, `purchases`, `stock_movements`, `expenses`, `stores`).

### 1.5 P1 Dependency Map (Required Before Enabling Enforcement Flags)

```mermaid
flowchart LR
    P1A["1. Fix PlanFeatureService grace period<br/>+ grace_period_ends_at creation<br/>+ UserAPIController::config()"] --> P1D["4. Staging Enablement:<br/>enforce_lifecycle_access=true<br/>& enforce_quotas=true"]
    P1B["2. Sync PlanRepository <-> plan_entitlements<br/>+ fix formatPlan() & getPlans()<br/>+ Plan Entitlements UI"] --> P1C["3. Register missing SaaS modules<br/>+ close route plan_feature gaps<br/>+ fix GET /api/units"]
    P1C --> P1D
    P1E["5. Webhook dispute fencing<br/>+ active-plan checkout check<br/>+ PaymentSettings.jsx fix"] --> P1D
```

*Activating `SUBSCRIPTION_ENFORCE_LIFECYCLE_ACCESS=true` before Step 1 (`P1-1`) will immediately break paying customers in `GRACE_PERIOD` (`403` on `plan_feature` routes and stripped `/api/config` permissions).*

---

## 2. P2 Super Admin, Module Catalog & RBAC Validation

### 2.1 Global Module Registry & Parent-Child Dependencies
- **Existing Reusable Foundation:** `SaasModule`, `SaasFeature`, `PlanEntitlement`, `TenantEntitlementOverride`, `SaasEntitlementAuditLog`, `ModuleRegistryService` (`createsCycle()` DFS), and `EntitlementResolverService` (store override > owner override > plan entitlement > legacy plan_feature > recursive dependency check). Also Sadmin React pages `ModuleRegistry.jsx`, `FeaturesRegistry.jsx`, `TenantEntitlements.jsx`.
- **Confirmed Gaps:**
  1. `SaasModuleRegistrySeeder` covers only **6 modules** (`core`, `pos`, `inventory`, `reports`, `communications`, `security_rbac`) and **7 features**, leaving `expenses`, `recurring_expenses`, `cash_drawer`, `import_wizard`, `lifecycle_governance`, and `store_backups` unregistered.
  2. `SaasModule::parent_id` / parent-module active cascade is not enforced inside `EntitlementResolverService::resolveFeature()` (only feature-level `dependencies` are traversed).
  3. `PlanFeatureService::FEATURE_PERMISSION_MAP` is hardcoded to the 7 legacy keys instead of reading `saas_features.permission_keys` dynamically.
  4. `PlanEntitlement::limit_value` and `TenantEntitlementOverride::MODE_LIMIT` are defined on models/schemas but unused by `SubscriptionQuotaService`.
  5. Store-level override (`tenant_entitlement_overrides.tenant_id`) works in `EntitlementResolverService::findActiveOverride()` (`lines 110–145`), **but** `TenantEntitlements.jsx` / `TenantEntitlementController` UI needs verification for per-store selection vs owner-wide selection.

### 2.2 RBAC, Cache Invalidation & Super Admin Boundaries
- **Existing Reusable Foundation:** `RoleResolutionService` (store > owner > legacy > preset precedence, eliminates permission unioning and direct `model_has_permissions` bypasses), `RoleTemplateRegistry`, `UserAuthorizationService` (flat canonical permission validation, `revokeUserSessionsAndTokens`, `assertSuperAdminCanMutateTarget`), `RbacAuditService`, `Role::booted()` tenant scope.
- **Discrepancy Corrected vs. Previous Audit:** Document 3 claimed `AdminAPIController` lacked last active Super Admin protection. Verified in `AdminAPIController.php:138,198` that both `destroy()` and `statusUpdate()` **already invoke** `UserAuthorizationService::assertSuperAdminCanMutateTarget()`.
- **Confirmed Remaining RBAC & Cache Gaps:**
  1. `User::hasPermissionTo()` (`app/Models/User.php:162` uncommitted) still calls `$this->filterPermission($permission, $guardName)` when an active role **lacks** a permission — throwing `PermissionDoesNotExist` (`422`) if Spatie's 24h file cache is stale after a permission-seeding migration.
  2. `User::hasRole()` does not filter by `active_role`, requiring `active_role` middleware on every `role:*` route (currently absent on `store-backups` and Sadmin routes).
  3. `PermissionRepository::getExtraGranularPermissions()` (`lines 94–103`) omits the 17 `lifecycle.*` permissions and 4 `cash_drawer` permissions (`open_cash_drawer_manual`, `record_cash_drawer_in_out`, `view_all_pos_shifts`, `approve_shift_reconciliation`).
  4. `RoleRepository` (`lines 64, 101`) and `UserRepository` (`line 368`) flush Spatie permission cache *inside* uncommitted `DB::beginTransaction()` blocks rather than `DB::afterCommit()`.
  5. No scoped read-only/support `Support Admin` tier exists below `Role::SUPER_ADMIN`.

### 2.3 Super Admin Dashboard Metrics (`Sadmin\DashboardAPIController::dashboard`)
- Confirmed `app/Http/Controllers/Sadmin/DashboardAPIController.php:17–61` has 4 metric defects:
  1. `active_users` (`lines 19–22`) omits `->where('status', 1)`.
  2. `active_subscriptions` (`line 23`) counts raw `status = Subscription::ACTIVE`, including expired and grace-period rows.
  3. `earning` (`line 25`) & `earning_chart` (`lines 34–54`) sum `payable_amount` across mixed currencies without FX conversion or refund/dispute adjustment.
  4. Missing tenant/store counts, module adoption stats, and platform queue/webhook health widgets.
