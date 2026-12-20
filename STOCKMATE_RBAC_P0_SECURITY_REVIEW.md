# STOCKMATE — P0 RBAC INDEPENDENT SECURITY REVIEW

**Project:** `/Users/macminim4/Projects/StockMate_Final`  
**Branch:** `fix/profit-calculation-and-user-role`  
**Baseline HEAD:** `69d79b7d579c14450138bf62db176d45f99558bf`  
**Review Mode:** Independent Read-Only Subagent Security Audits (Pass 1 & Pass 2) + Targeted Residual Remediation Verification

---

## 1. Security Review Summary

Two independent read-only security reviews were conducted against `STOCKMATE_RBAC_FINAL_PREIMPLEMENTATION_GATE.md`, `STOCKMATE_RBAC_FINAL_CORRECTED_IMPLEMENTATION_PLAN.md`, `STOCKMATE_RBAC_FINAL_CORRECTED_PERMISSION_MATRIX.md`, and `STOCKMATE_RBAC_FINAL_CORRECTED_REGRESSION_TEST_PLAN.md`.

- **Pass 1 Findings (`HIGH-01`, `HIGH-02`, `HIGH-03`, `MEDIUM-01`) — ALL FIXED & RE-VERIFIED:**
  1. **`HIGH-01` (Fixed):** `2026_12_20_000003_seed_granular_report_permissions.php` now idempotently attaches the 8 new granular report permissions to `Role::ADMIN`, and `UserAuthorizationService::assertCanManageRolePermissions()` allows `Role::ADMIN` (Account Owner) to grant valid live `web` guard store permissions without false-403 failures while preserving `Role::SUPER_ADMIN` / `PlanFeatureService` boundaries.
  2. **`HIGH-02` (Fixed):** `DashboardAPIController::stockAlerts()` (`GET /api/stock-alerts`) now hides `product_cost` when `! Product::canViewProductCost(Auth::user())`.
  3. **`HIGH-03` (Fixed):** `ManageStockAPIController::stockMovements()` (`GET /api/stock-movements`) now hides `unit_cost` when `! Product::canViewProductCost($request->user())`.
  4. **`MEDIUM-01` (Fixed):** Added `RoleResolutionService::canActorManageOwnerGlobalRoles()` and enforced it in `UserAuthorizationService::assertRoleAccessibleByActor()` and `assertCanManageRolePermissions()` so branch-restricted delegated admins cannot create, read/edit, delete, or widen owner-global (`store_id = NULL`) roles across unassigned stores.
- **Pass 2 Residual Findings — FIXED & VERIFIED:**
  1. **Residual `MEDIUM-01` (`ProductRepository::getFieldsSearchable()`, Fixed):** Excluded `product_cost` from `ProductRepository::getFieldsSearchable()` whenever `! Product::canViewProductCost()`, closing `filter[product_cost]` / `search` / `sort=product_cost` side-channel inference on `GET /api/products`.
  2. **Residual `LOW-01` (`User::setRelation()`, Fixed):** Overrode `User::setRelation()` alongside `unsetRelation()` to clear `$this->effectiveRoleCache` on `'roles'` / `'permissions'` relation updates.

---

## 2. Final Gate Verdicts (P0-A through P0-E)

| Gate | Verdict | Controlling Evidence |
|---|---|---|
| **P0-A** (Multi-Store Role Ownership, Isolation & Switching) | **PASS** | `RoleResolutionService::resolveEffectiveRole()` resolves a single deterministic active compatible role (`store_specific` > `owner_global` > `legacy_tenant` > `system_preset`), never unions unrelated roles, verifies `userBelongsToStore()`, blocks cross-owner/cross-store role assignment and `POST /api/change-store/{store}` (`403`), and isolates `store_id = NULL` role management to Account Owners / full-store admins / Super Admin. |
| **P0-B** (Flat Permission Pipeline & Creator Ceiling) | **PASS** | `UserAuthorizationService::resolveAndValidateCanonicalPermissions()` rejects nested/non-scalar permission payloads (`422`) and validates against live `guard_name = 'web'` permissions; `assertCanManageRolePermissions()` enforces creator ceilings, blocks reserved system roles (`superadmin`, `admin`, `system_preset_*`), enforces Decision 2B `edit_expenses` Account-Owner lock, and `User::hasPermissionTo()` prevents direct `model_has_permissions` bypasses on staff. |
| **P0-C** (API Authorization & Cost/Profit Isolation) | **PASS** | All 13 mandatory areas (`brands`, `product-categories`, `variations`, `quotations`, `expenses` Decision 2B split, `expense-categories`, `customers`, `dashboard`, `pos_screen`, `GET /api/users` & `/{user}`, `routes/api.php:557` reports/valuation/exports/imports, `ManageStockAPIController::stockValuation()`, `store-backups/*`) enforce granular HTTP-method checks without `manage_pos_screen` / `manage_dashboard` / `manage_reports` bypasses; `product_cost`, `unit_cost`, and profit metrics are redacted across API payloads and filter/sort criteria. |
| **P0-D** (Role-First Provisioning & Subscription Policy) | **PASS** | Missing/null/empty/inactive/archived/foreign-store `role_id` returns `422` and rolls back transactions in `UserRepository`; `GET /api/roles/assignable` provides plan-bounded system presets on basic plans while keeping `/api/roles*` behind `plan_feature:roles_permission`; `UserForm.js` enforces **Create Role First**; P2 role templates remain unexposed. |
| **P0-E** (Database Dependencies & Isolated Fixture) | **PASS** | `roles.owner_user_id` and `roles.store_id` enforce `ON DELETE RESTRICT`; zero production backfill occurs; `Phase1SecurityRbacTest::buildInMemorySchema()` is cleanly fixed in isolation. |

---

## 3. Remaining Non-Blocking / Deferred Items (Out of P0 Scope)

1. **`MEDIUM` (Scheduled for P1 — `EnsureActiveRole` Middleware):** Roleless legacy users are blocked (`403`) on all permission-gated workspace routes and receive `role_status = 'pending'` / `block_reason = 'NO_ROLE_ASSIGNED'` from `/api/config`; non-permission-gated lookup endpoints (`GET /api/units`, `taxes`, `payment-methods`, `currencies`, `settings`, `front-setting`, `stores`, `permissions`) await P1's `EnsureActiveRole` workspace middleware.
2. **`LOW` (Pre-existing Behavior — `ProductController::store/update` & `GET /api/units`):** `Product::$rules` requires `product_cost` on product creation/update (`create_products`/`edit_products`), and `routes/api.php:307` re-declares `GET /api/units` for POS dropdown compatibility; left intact per P0 scope to avoid breaking existing product creation and POS unit dropdowns.
3. **`LOW` (Pre-existing Test Fixture — `UniversalDocumentPdfTest`):** `UniversalDocumentPdfTest::test_same_tenant_expense_and_bangla_report_resolve_cleanly` assigns direct permissions (`$user->givePermissionTo(...)`) without a role, so P0-B's direct-permission bypass block returns `403` as designed.
