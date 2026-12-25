# Document 3 — Super Admin & RBAC Architecture Blueprint

---

## 1. Platform Authority & Role Hierarchy

### 1.1 Current Role Implementation vs. Target Enterprise Hierarchy

| Target Role Tier | Current Implementation in StockMate | Privilege Scope & Gaps |
|---|---|---|
| **Platform Super Admin** | `Role::SUPER_ADMIN` (`superadmin`) | Full global access across `/api/sadmin/*`, bypasses `check_subscription` & `plan_feature`, manages plans, modules, overrides, backups, CMS. **Gap:** No `superadmin` sub-roles (e.g., Support/Billing/Read-Only Auditor); no built-in guard against deleting/deactivating the last active `superadmin` in `AdminAPIController`. |
| **Platform Support Admin** | *Not implemented* | Missing scoped read-only/support tier for tenant troubleshooting without full system backup/payment-key authority. |
| **Account Owner** | `Role::ADMIN` (`admin`) owning `Subscription` (`SubscriptionOwnershipResolver`) | Owns tenant subscription, billing portal, store creation (`StoreLimitService`), `payment-methods` (`subscription_owner` middleware), and store admin functions. |
| **Branch / Store Admin** | Sub-user assigned `Role::ADMIN` (`admin`) or delegated admin role | **Gap:** Can share `Role::ADMIN` semantics with Account Owner; exempted from `ApprovalWorkflowService` maker-checker approvals (`hasRole([SUPER_ADMIN, ADMIN])`). |
| **Manager / Supervisor / Cashier / Accountant** | Predefined system role templates in [RoleTemplateRegistry.php](file:///Users/macminim4/Projects/StockMate/app/Services/Rbac/RoleTemplateRegistry.php) (`manager`, `cashier`, `stock_manager`, `sales_executive`, `accountant`) + tenant custom roles | Enforced via `RoleResolutionService` single-effective-role resolution (`store-specific > owner-global > legacy-tenant > system-preset`). |

### 1.2 Target Effective Authorization Pipeline (Defense-in-Depth)

Every non-Super-Admin request must pass all **six gates** sequentially on the server (with frontend mirroring read-only visibility):

```
1. Global Platform Module/Feature Kill-Switch (saas_modules.is_active & parent chain & saas_features.is_active)
   ↓
2. Industry Profile Compatibility (proposed: tenant/store industry_key compatibility check)
   ↓
3. Subscription Plan Entitlement + Active/Grace Lifecycle Mode (PlanEntitlements / PlanLimits / SubscriptionAccessService)
   ↓
4. Tenant & Store Entitlement Overrides (store-specific > owner-wide, non-expired; never overrides global kill-switch)
   ↓
5. User Tenant/Store Membership + Single Effective Role (UserStore + RoleResolutionService active role)
   ↓
6. Granular Role Permissions + Optional Scoped User Restrictions/Denials
```

---

## 2. Super Admin Global Dashboard — Metric Feasibility & Data Sources

| Metric | Current Status | Existing Reliable Data Source / Query | Gaps & Required Remediation |
|---|---|---|---|
| **Total Tenants / Active Stores** | Missing on Sadmin Dashboard | `stores` (`count(*)`, `where('status', 1)`) + `tenants` | `DashboardAPIController` currently queries `Role::ADMIN` users instead of `stores`/`tenants`. |
| **Registered Users** | Partial (`active_users` only) | `users` (`where('status', 1)`, `whereNotNull('email_verified_at')`, segmented by owner vs staff) | `Sadmin\DashboardAPIController::dashboard()` counts `email_verified_at != null` even when `status = 0` (deactivated). |
| **Active / Trial / Expired Subscriptions** | Partial (`active_subscriptions` raw) | `subscriptions` via `SubscriptionLifecycleService::resolveState()` (`active`, `trialing`, `grace_period`, `expired`, `suspended`, `cancelled`) | Current query uses raw `status = 1` (`Subscription::ACTIVE`), counting expired/grace rows as active. |
| **Subscription Revenue** | Partial (unnormalized sum) | `transactions` + `subscriptions.payable_amount` + `payment_lifecycle_events` (refunds/chargebacks) | Current `Subscription::where('is_paid', 1)->sum('payable_amount')` mixes currencies without FX conversion and ignores refunds/disputes. |
| **Module Adoption** | Missing | `plan_entitlements` joined with `subscriptions` + `tenant_entitlement_overrides` + `saas_modules` | Aggregate active subscriptions per enabled `module_id`/`feature_id`. |
| **Industry Distribution** | Missing | *No `industry_type` column exists on `stores` or `tenants`* | Requires adding `stores.industry_key` (or `tenants.industry_key`) during onboarding/settings. |
| **Platform & Job Health** | Missing | `jobs` (`count`, oldest `available_at`), `failed_jobs` (`count`), `payment_webhook_events` (dead-lettered), `payment_reconciliations` (`open`), `system_backups` | Expose read-only Sadmin health summary & `/api/health` readiness probe. |
| **Security & Admin Audit Feed** | Fragmented | `lifecycle_audit_logs`, `rbac_audit_logs`, `subscription_audit_logs`, `saas_entitlement_audit_logs`, `payment_recovery_audits` | Create unified read-only Sadmin audit timeline aggregating recent critical platform events. |

---

## 3. Global Module Catalog & Dependency Architecture

### 3.1 Current State: Partially Centralized, Partially Scattered
- **Centralized Registry (`saas_modules`, `saas_features`, `saas_feature_dependencies`):** Created in `2026_12_05_000001`, managed by [ModuleRegistryService.php](file:///Users/macminim4/Projects/StockMate/app/Services/Saas/ModuleRegistryService.php) and [EntitlementResolverService.php](file:///Users/macminim4/Projects/StockMate/app/Services/Saas/EntitlementResolverService.php). Currently seeds **6 modules** (`core`, `pos`, `inventory`, `reports`, `communications`, `security_rbac`) and **7 features**.
- **Scattered Definitions:**
  - `PlanFeatureService::FEATURE_PERMISSION_MAP` hardcodes permission mappings for only those 7 features, ignoring `saas_features.permission_keys`.
  - `routes/api.php` hardcodes `plan_feature:<key>` on some groups while omitting `plan_feature` on `expenses`, `recurring-expenses`, `import-jobs`, `lifecycle`, `store-backups`, `coupon-codes`, and `GET /units` (overridden at line 286).
  - `resources/pos/src/config/asideConfig.js` and `routes.js` duplicate `featureKey` / `planFeature` checks independently of `saas_modules`.

### 3.2 Complete Target Module Catalog Matrix

| Module Key | Parent | Child / Sub-Modules | Dependencies | Primary Permissions | API Prefix / Groups |
|---|---|---|---|---|---|
| `core` | — | `dashboard`, `notifications`, `settings` | None (`is_core = true`) | `view_dashboard`, `manage_dashboard`, `manage_setting` | `dashboard*`, `notifications*`, `settings*`, `config` |
| `catalog` | — | `products`, `categories`, `brands`, `units`, `variations`, `barcodes` | `core` | `*_products`, `*_product_categories`, `*_brands`, `*_units`, `*_variations` | `products*`, `main-products*`, `product-categories*`, `brands*`, `units*`, `base-units*`, `variations*` |
| `inventory` | — | `warehouses`, `stock_movements`, `transfers`, `adjustments`, `cost_layers` | `catalog` | `*_warehouses`, `*_transfers`, `*_adjustments` | `warehouses*`, `transfers*`, `adjustments*`, `stock-report`, `stock-movements` |
| `pos` | — | `pos_terminal`, `holds`, `pos_display_order`, `dual_screen`, `customer_display` | `catalog`, `inventory`, `sales` | `view_pos_screen`, `manage_pos_screen` | `holds*`, `pos-display-order*`, `pos-settings`, `dual-screen-settings` |
| `cash_drawer` | `pos` | `shifts`, `denominations`, `devices`, `reconciliation` | `pos` | `record_cash_drawer_in_out`, `open_cash_drawer_manual`, `approve_shift_reconciliation`, `view_all_pos_shifts` | `pos-shifts*`, `pos-terminals*`, `denominations*`, `cash-drawer/*`, `register-*` |
| `sales` | — | `sales_orders`, `sale_payments`, `sale_returns`, `quotations`, `coupons`, `customers` | `catalog`, `inventory` | `*_sale`, `*_sale_return`, `*_quotations`, `*_customers` | `sales*`, `sales-return*`, `quotations*`, `coupon-codes*`, `customers*` |
| `purchasing` | — | `purchases`, `purchase_returns`, `suppliers`, `supplier_ledger` | `catalog`, `inventory` | `*_purchase`, `*_purchase_return`, `*_suppliers` | `purchases*`, `purchases-return*`, `suppliers*`, `purchase-payments*` |
| `expenses` | — | `expense_entries`, `expense_categories` | `core` | `*_expenses`, `*_expense_categories` | `expenses*`, `expense-categories*` |
| `recurring_expenses` | `expenses` | `schedules`, `occurrences` | `expenses` | `view_expenses`, `create_expenses`, `edit_expenses` | `recurring-expenses*` |
| `reports` | — | `standard_reports`, `profit_loss`, `valuation`, `custom_builder`, `scheduled_reports` | `core` (+ domain modules for data) | `view_*_reports`, `export_custom_reports`, `manage_reports` | `report*`, `reports/*`, `custom-reports/*`, `documents/pdf` |
| `import_wizard` | — | `master_import`, `historical_import`, `product_import` | `catalog` | Module-specific create/manage perms | `import-jobs/*`, `import-products*` |
| `lifecycle_governance` | — | `approvals`, `void_reverse`, `audit_trail` | `core` | 17 `lifecycle.*` permissions | `lifecycle/*` |
| `security_rbac` | — | `roles`, `users`, `rbac_audit` | `core` | `*_roles`, `*_users` | `roles*`, `permissions`, `users*` |
| `communications` | — | `email_templates`, `sms_templates`, `sms_gateway` | `core` | `*_email_templates`, `*_sms_templates`, `*_sms_apis` | `mail-templates*`, `sms-templates*`, `sms-settings*` |
| `store_backups` | — | `backup_archive`, `store_restore` | `core` | `role:admin\|superadmin` | `store-backups/*` |

### 3.3 Dependency & Safe Lifecycle Rules
- **Single Source of Truth:** Consolidate `SaasModule` + `SaasFeature` + `saas_feature_dependencies` as the canonical registry, dynamically populating `PlanFeatureService::FEATURE_PERMISSION_MAP` from `saas_features.permission_keys` and checking `$module->parent->is_active` recursively.
- **Safe Deactivation:** Disabling a module/feature globally or per-plan/tenant must **never delete or purge historical rows or schema**; it blocks new mutations (`403`) and hides active creation menus while preserving read-only access/export for existing historical records where legally/operationally required.
- **Dependency Validation:** Prevent deactivating a parent/dependency module (`expenses`, `inventory`, `pos`) while dependent child features (`recurring_expenses`, `adjustments`, `cash_drawer`) remain active on the same scope, or cascade-evaluate dependencies strictly in `EntitlementResolverService`.

---

## 4. RBAC Deep-Dive & Remediation Blueprint

### 4.1 Strengths & Existing Gaps
- **Verified Strong:** `RoleResolutionService` (`app/Services/Rbac/RoleResolutionService.php`), `RoleTemplateRegistry` (`app/Services/Rbac/RoleTemplateRegistry.php`), `UserAuthorizationService` (`app/Services/UserAuthorizationService.php`), `RbacAuditService` (`app/Services/Rbac/RbacAuditService.php`), and `Role::booted()` global scope (`app/Models/Role.php`).
- **Identified Gaps to Fix:**
  1. **System Role & Last Super Admin Protection:** Enforce explicit `is_system_preset` immutability on critical system roles and prohibit deleting/deactivating the last active `Role::SUPER_ADMIN` user in `AdminAPIController::destroy` / `statusUpdate` and `LifecycleHandler`.
  2. **Permission Discovery Completeness:** Include the 17 `lifecycle.*` permissions and 4 `cash_drawer` permissions (`record_cash_drawer_in_out`, `open_cash_drawer_manual`, `approve_shift_reconciliation`, `view_all_pos_shifts`) in `PermissionRepository::getExtraGranularPermissions()` so custom roles created via UI can manage them.
  3. **`User::hasRole()` Consistency:** Ensure `active_role` middleware is attached to every `role:*` / `role_or_permission:*` route (including `store-backups`) or override `hasRole()` on `User` for non-root roles to verify `isRoleActive()`.
  4. **User-Level Overrides (Proposed Future Extension):** Keep single-effective-role as default; if user-level exceptions are added later, model `user_permission_overrides` with explicit precedence (`Global/Plan Kill-Switch > Explicit User Deny > Role Permission > Explicit User Grant` with `expires_at`, `store_id`, `reason`, and `RbacAuditLog`), never exceeding subscription entitlements.

### 4.2 Durable Permission Cache Invalidation Strategy
- **Root Cause of Recent `PermissionDoesNotExist` & Stale Cache Issues:**
  - `User::hasPermissionTo()` (`app/Models/User.php:142-153`) checks DB-resolved `$effective['permissions']` first (avoiding false negatives for granted permissions), **but** calls `$this->filterPermission($permission, $guardName)` when the user lacks a permission—which hits Spatie's 24-hour `spatie.permission.cache`. If a migration/seeder added a permission before cache flush across nodes, `filterPermission()` throws `PermissionDoesNotExist` (rendered as HTTP `422`).
  - `RoleRepository` (`lines 64, 101`) and `UserRepository` (`line 368`) call `forgetCachedPermissions()` **inside** uncommitted `DB::beginTransaction()` blocks.
  - `GenerateCrudPermissionsSeeder`, `DefaultPermissionsSeeder`, and `DefaultUserSeeder` omit `forgetCachedPermissions()`, and `2026_12_23_180000` runs before later permission-seeding migrations.
- **Target Durable Strategy:**
  1. In `User::hasPermissionTo()`, guard `filterPermission()` / catch `PermissionDoesNotExist` and verify DB existence or return `false` safely without throwing 422.
  2. Move all `PermissionRegistrar::forgetCachedPermissions()` calls into `DB::afterCommit(...)` hooks.
  3. Add `forgetCachedPermissions()` at the end of every permission/role migration and seeder.
  4. Version the Spatie cache key (or switch `CACHE_DRIVER` to Redis in multi-instance deployments) so multi-node pods share invalidation immediately rather than relying on per-container `file` cache.
