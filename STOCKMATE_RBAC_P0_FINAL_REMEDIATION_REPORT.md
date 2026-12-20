# STOCKMATE — P0 FINAL SECURITY REMEDIATION REPORT

**Project:** `/Users/macminim4/Projects/StockMate_Final`  
**Branch:** `fix/profit-calculation-and-user-role`  
**Baseline HEAD:** `69d79b7d579c14450138bf62db176d45f99558bf` (verified unchanged)  
**Scope:** Strictly **P0 Final Security Remediation & Verification Only** (P1/P2/P3 not started; no role templates; zero production DB/migration execution; no git commit/push/deploy)

---

## 1. Executive Summary

This remediation pass closed every remaining P0 verification item without loosening any security invariant:

1. **Roleless User API Boundary Hardened (`EnsureActiveRole`, `routes/api.php`, `SettingAPIController`):** All 8 workspace/lookup endpoints identified in the P0 security review (`/api/units`, `/api/taxes`, `/api/payment-methods`, `/api/currencies`, `/api/settings`, `/api/front-setting`, `/api/stores`, `/api/permissions`) were audited and locked down with the smallest safe P0 corrections. Roleless authenticated users are blocked (`403 ROLE_ASSIGNMENT_PENDING`) from all business workspace/tenant lookup routes while `/api/front-setting` sanitizes away all tenant/store/warehouse/customer fields for roleless accounts and `/api/config` + `POST /api/logout` remain intact for `/pending-role`.
2. **`UniversalDocumentPdfTest` Fixed Cleanly (`tests/Feature/UniversalDocumentPdfTest.php`):** Updated `makeTenantUser()` and superadmin test setup to provision an active compatible `Role` and `Store` fixture rather than assigning direct user permissions (`model_has_permissions`) without a role. `User::hasPermissionTo()` direct-permission bypass protection was preserved untouched. All `4/4` tests pass on SQLite `:memory:`.
3. **P0 Migration Down-Order Bug Discovered & Fixed (`2026_12_20_000001_add_rbac_ownership_and_lifecycle_to_roles_table.php`):** Testing `migrate:rollback --step=3` against disposable MySQL `digital_inventory_pos_testing` surfaced MySQL error `#1553` in `down()` because `roles_owner_store_active_idx` was dropped before `roles_owner_user_id_foreign` and `roles_store_id_foreign`. Reordered `down()` to drop foreign keys before indexes and columns, then re-verified clean rollback, existing-schema forward migration, non-backfill preservation, idempotent re-invocation of `up()`, and fresh `migrate:fresh --seed`.
4. **Git Reconciliation Verified (`STOCKMATE_RBAC_P0_FINAL_GIT_RECONCILIATION.md`):** Confirmed all 11 POS pagination files contain strictly pre-P0 work from `STOCKMATE_POS_ALL_CATEGORIES_FIX_REPORT.md` with zero P0 edits.

---

## 2. Roleless User API Boundary Audit & Applied Fixes

### 2.1 Audit Matrix (All 8 Endpoints)

| Endpoint | Auth Required | Previously Accessible to Roleless User? | Exposes Tenant/Store Data? | Needed Before Active Role? | Minimal Safe P0 Fix |
|---|---|---|---|---|---|
| `GET /api/units` (`routes/api.php:263`) | Yes (`auth:sanctum`) | **Yes** (unprotected re-declaration bypassed lines 247-249) | **Yes** (tenant `units` catalog) | No | Added `active_role` + `permission:view_units\|manage_units\|view_products\|create_products\|edit_products\|manage_products\|view_purchase\|create_purchase\|edit_purchase\|manage_purchase\|view_sale\|create_sale\|edit_sale\|manage_sale\|view_pos_screen\|manage_pos_screen\|view_quotations\|create_quotations\|edit_quotations\|manage_quotations\|view_transfers\|manage_transfers\|view_adjustments\|manage_adjustments\|view_operational_reports\|manage_reports`. |
| `GET /api/taxes` (`routes/api.php:531`) | Yes (`auth:sanctum`) | **Yes** (outside `manage_setting` block) | **Yes** (tenant `taxes` rates & names) | No | Added `active_role` + `permission:manage_setting\|view_products\|create_products\|edit_products\|manage_products\|view_purchase\|create_purchase\|edit_purchase\|manage_purchase\|view_sale\|create_sale\|edit_sale\|manage_sale\|view_pos_screen\|manage_pos_screen\|view_quotations\|manage_quotations`. |
| `GET /api/payment-methods` (`routes/api.php:563`) | Yes (`auth:sanctum`) | **Yes** (outside `manage_setting` block) | **Yes** (tenant `payment_methods`) | No | Added `active_role` + `permission:manage_setting\|view_pos_screen\|manage_pos_screen\|view_sale\|create_sale\|edit_sale\|manage_sale\|view_purchase\|create_purchase\|edit_purchase\|manage_purchase\|manage_sale_return\|manage_purchase_return\|view_quotations\|manage_quotations\|view_suppliers\|manage_suppliers\|view_customers\|manage_customers\|view_sales_reports\|view_operational_reports\|view_customer_supplier_reports\|manage_reports`. |
| `GET /api/currencies` (`routes/api.php:227`) | Yes (`auth:sanctum`) | **Yes** | No (platform currency catalog only) | No | Added `active_role` middleware (blocks roleless users from workspace APIs while keeping currency selectors working for all active users). |
| `GET /api/settings` (`routes/api.php:570`) | Yes (`auth:sanctum`) | **Yes** (outside `manage_setting` block) | **Yes** (tenant `Setting` key-value store, default warehouse/customer/store metadata) | No | Added `active_role` + `role_or_permission:superadmin\|admin\|manage_setting\|view_pos_screen\|manage_pos_screen\|view_sale\|create_sale\|edit_sale\|manage_sale`. |
| `GET /api/front-setting` (`routes/api.php:746`) | Yes (`auth:sanctum`) | **Yes** (and in `CheckSubscription::$expiredAllowedGetRoutes`) | **Yes previously** (loaded tenant `Setting`, `Warehouse`, `Customer`, `Currency`, `Store`, `resolveStoreMeta()`, `getStoreLogo()`) | **Yes for SPA shell branding** (`App.js:128` mounts globally for pending/expired shells) | Kept `200` response for global app shell branding ONLY (`app_logo`, `app_favicon`, `app_name`, sidebar/footer flags, `default_country_code`, `store_logo => getAppLogoUrl()`). **Suppressed all tenant/store/warehouse/customer/currency lookups** whenever non-Super-Admin lacks an active compatible role (`SettingAPIController::getFrontSettingsValue()`). |
| `/api/stores` + `change-store/{store}` + `change-status/{store}` (`routes/api.php:117-119`) | Yes (`auth:sanctum`) | **Yes** (`GET /api/stores`, `GET /api/stores/{id}` set `Session::put('active_store', ...)`, controller-level create/mutate) | **Yes** (tenant `stores` and `user_stores`) | No (`PendingRoleAssignmentPage` does not list/switch stores) | Wrapped `stores` resource, `change-store/{store}`, and `change-status/{store}` in `middleware('active_role')` (preserving existing `Role::ADMIN` checks inside `StoreAPIController` for store mutations). |
| `GET /api/permissions` (`routes/api.php:180`) | Yes (`auth:sanctum`) | **Yes** (and in `CheckSubscription::$expiredAllowedGetRoutes`) | **Partially** (exposes permission catalog + plan-restricted modules via `PlanFeatureService::getRestrictedPermissions()`) | No (used only by `CreateRole.js` / `EditRole.js` and `Role::ADMIN` subscription-expired tests) | Added `active_role` + `role_or_permission:superadmin\|admin\|view_roles\|create_roles\|edit_roles\|manage_roles` (preserves `SubscriptionAndPaymentSecurityTest:909` for `Role::ADMIN` while blocking roleless users and non-role-admin staff). |

### 2.2 New & Modified Remediation Files

- [EnsureActiveRole.php](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Middleware/EnsureActiveRole.php) *(new)*: Middleware enforcing `RoleResolutionService::resolveEffectiveRole($user)['has_role']` for non-Super-Admin authenticated users, returning `403` with `error_code: 'ROLE_ASSIGNMENT_PENDING'` and `block_reason`.
- [Kernel.php](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Kernel.php): Registered `'active_role' => \App\Http\Middleware\EnsureActiveRole::class`.
- [routes/api.php](file:///Users/macminim4/Projects/StockMate_Final/routes/api.php): Applied `active_role` and granular permission/role middleware across `stores`, `change-store`, `change-status`, `permissions`, `currencies`, `units`, `taxes`, `payment-methods`, and `settings`.
- [SettingAPIController.php](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Controllers/API/SettingAPIController.php): Updated `getFrontSettingsValue()` so roleless users only receive global application branding and never receive tenant `Setting`, `Warehouse`, `Customer`, `Currency`, `Store`, or tenant `store_logo`.
- [UniversalDocumentPdfTest.php](file:///Users/macminim4/Projects/StockMate_Final/tests/Feature/UniversalDocumentPdfTest.php): Updated `makeTenantUser()` to create an active compatible tenant `Role` and `Store` fixture when permissions are supplied, keeping unpermissioned users roleless (`403`) and keeping `User::hasPermissionTo()` strict.
- [P0RbacSecurityTest.php](file:///Users/macminim4/Projects/StockMate_Final/tests/Feature/P0RbacSecurityTest.php): Added `test_roleless_user_api_boundary_protects_tenant_and_workspace_endpoints()` covering unauthenticated `401`, roleless `403`/sanitized `200`, narrow-role `403`/`200`, POS staff `200`/`403`, and Store Admin `200` + role assignment recovery for all 8 endpoints.
- [2026_12_20_000001_add_rbac_ownership_and_lifecycle_to_roles_table.php](file:///Users/macminim4/Projects/StockMate_Final/database/migrations/2026_12_20_000001_add_rbac_ownership_and_lifecycle_to_roles_table.php): Fixed `down()` execution order (drop foreign keys first, then `roles_owner_store_active_idx`, then columns) with separate `try/catch` blocks around `Schema::table()` execution.

---

## 3. Migration Verification (`digital_inventory_pos_testing` Only)

All 3 P0 migrations were verified strictly against local disposable MySQL (`DB_HOST=127.0.0.1`, `DB_DATABASE=digital_inventory_pos_testing`) with zero production DB access:

- [2026_12_20_000001_add_rbac_ownership_and_lifecycle_to_roles_table.php](file:///Users/macminim4/Projects/StockMate_Final/database/migrations/2026_12_20_000001_add_rbac_ownership_and_lifecycle_to_roles_table.php)
- [2026_12_20_000002_create_rbac_audit_logs_table.php](file:///Users/macminim4/Projects/StockMate_Final/database/migrations/2026_12_20_000002_create_rbac_audit_logs_table.php)
- [2026_12_20_000003_seed_granular_report_permissions.php](file:///Users/macminim4/Projects/StockMate_Final/database/migrations/2026_12_20_000003_seed_granular_report_permissions.php)

Verified behaviors:
1. **Foreign Keys (`information_schema.REFERENTIAL_CONSTRAINTS`):** Confirmed `roles_owner_user_id_foreign -> users (DELETE=RESTRICT, UPDATE=RESTRICT)` and `roles_store_id_foreign -> stores (DELETE=RESTRICT, UPDATE=RESTRICT)`.
2. **Rollback (`migrate:rollback --step=3 --force`):** After fixing FK-before-index drop ordering in `000001::down()`, clean 3-step rollback dropped the 8 granular permissions + pivots (`AFTER_ROLLBACK_PERMS=0`), dropped `rbac_audit_logs` (`AFTER_ROLLBACK_AUDIT=0`), and restored `roles` to `id,name,tenant_id,display_name,guard_name,created_at,updated_at`.
3. **Existing-Schema Compatibility & Zero Historical Backfill:** Inserted a pre-P0 custom role row (`LegacyCustomPreP0`, `tenant_id='legacy-tenant-check'`) after rollback, executed `php artisan migrate --force`, and verified `owner_user_id = NULL` and `store_id = NULL` remained untouched (`LEGACY_OWNER=NULL LEGACY_STORE=NULL`).
4. **Idempotency:** Directly invoked `->up()` on all 3 migration files against the already-migrated schema with zero SQL/duplicate errors (`IDEMPOTENT_UP_OK` for all 3; `ADMIN_GRANULAR_COUNT=8`).
5. **Fresh Disposable Migration:** Executed `php artisan migrate:fresh --seed --force` cleanly (exit code `0`).

---

## 4. Unresolved Risks & Deferred Scope

1. **Out-of-Scope Pre-existing Routes (`routes/api.php`):** `GET /api/form-field-settings/config` (`routes/api.php:554`) and `GET /api/edit-profile` were outside the 8 reviewed Section B endpoints and remain untouched for P1 broad `EnsureActiveRole` middleware adoption alongside global roleless request blocking.
2. **Pre-existing Unrelated Tracked Deletion:** `D public/uploads/feature_image/.DS_Store` and `.phpunit.result.cache` modifications remain untouched per instruction.
3. **Production Deployment / P1 / P2 / P3:** Zero commits, zero pushes, zero production migrations, zero historical role backfills, and zero P2 role-template exposures were performed.

---

## 5. Stop Confirmation

- Branch: `fix/profit-calculation-and-user-role` at `69d79b7d579c14450138bf62db176d45f99558bf`.
- No P1, P2, or P3 implementation performed.
- Ready for explicit user review before any further action.
