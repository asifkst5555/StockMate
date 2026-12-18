# StockMate SaaS Subscription System — Phase 3 Pre-Implementation Audit
## Super Admin Plan Management & Quota Controls Architecture Review

**Project:** StockMate POS (`/Users/macminim4/Projects/Stock_Mate`)  
**Repository:** `git@github.com:asifkst5555/StockMate.git` (Branch: `main`)  
**Phase:** Phase 3 — Super Admin Plan Management & Quota Controls  
**Audit Date:** 2026-11-30  
**Environment:** Local Development Docker (`digital_inventory_pos_app` & `digital_inventory_pos_mysql`)  

---

## 1. Executive Summary

This pre-implementation audit inspects the current codebase, existing routes, controllers, middleware, permissions, services, database schema, and frontend React components prior to implementing Phase 3.

The goal of Phase 3 is to deliver a complete, production-grade **Super Admin Plan Management, Quota Controls, Private Offers, Subscription Administration, and Audit History** interface while reusing Phase 1 schema foundations and Phase 2 Domain Services without duplication or disruption.

---

## 2. Existing Architecture & Reusability Audit

### 2.1. Routes & Middleware Structure
- **Route File:** `routes/sadmin.php`
- **Prefix:** Mounted under `api/sadmin/` in `app/Providers/RouteServiceProvider.php` (line 36).
- **Security Middleware Stack:**
  ```php
  Route::middleware(['auth:sanctum', 'role:superadmin', 'verified', 'active_user'])->group(...)
  ```
  - `auth:sanctum`: Authoritative session token authentication.
  - `role:superadmin`: Spatie role guard restricting endpoints strictly to `Role::SUPER_ADMIN` ('superadmin').
  - `verified`: Requires email verification where configured.
  - `active_user`: Enforces user `status == 1`.
- **Finding:** All Super Admin endpoints must reside in `routes/sadmin.php` within this existing middleware group. Store Admins (`Role::ADMIN`) and sub-users (`cashier`, `store_manager`) are automatically blocked with HTTP 403 Forbidden by `role:superadmin`.

### 2.2. Existing Plan & Subscription Controllers
1. **`App\Http\Controllers\Sadmin\PlanAPIController`:**
   - Existing endpoints:
     - `GET /api/sadmin/plans` $\rightarrow$ `index(Request $request)` (paginated via `PlanRepository`).
     - `POST /api/sadmin/plans` $\rightarrow$ `store(CreatePlanRequest $request)`
     - `GET /api/sadmin/plans/{plan}` $\rightarrow$ `show(Plan $plan)`
     - `PUT/PATCH /api/sadmin/plans/{plan}` $\rightarrow$ `update(UpdatePlanRequest $request, Plan $plan)`
     - `DELETE /api/sadmin/plans/{plan}` $\rightarrow$ `destroy(Plan $plan)`
     - `GET /api/sadmin/plans/default/{plan}` $\rightarrow$ `changeDefaultPlan(Plan $plan)`
     - `GET /api/sadmin/plan-features` $\rightarrow$ `planFeatures()`
     - `POST /api/sadmin/change-user-plan` $\rightarrow$ `changeUserPlan(Request $request)`
   - **Reuse Strategy:**
     - Reuse `PlanAPIController` as the core plan controller.
     - Add `GET /api/sadmin/plans/dashboard` (or `plans-dashboard`) to compute real-time plan statistics.
     - Extend `store` and `update` logic (via `PlanRepository` or dedicated service) to atomically persist `plan_limits` (`max_stores`, `max_products`, `max_monthly_sales`, `max_users`, `max_warehouses`, `max_customers`, `max_suppliers`), tier, visibility, and custom duration.

2. **`App\Http\Controllers\Sadmin\SubscriptionAPIController`:**
   - Existing endpoints:
     - `GET /api/sadmin/subscriptions` $\rightarrow$ `getActiveSubscriptions(Request $request)`
     - `GET /api/sadmin/subscriptions/{subscription}` $\rightarrow$ `show(Subscription $subscription)`
     - `POST /api/sadmin/subscriptions/{subscription}/status` $\rightarrow$ `updateStatus` (approves pending manual cash payment)
     - `POST /api/sadmin/subscriptions/{subscription}/update` $\rightarrow$ `endDateUpdate`
     - `GET /api/sadmin/cash-payments` $\rightarrow$ `getCashPaymentRequests`
     - `GET /api/sadmin/transactions` $\rightarrow$ `getTransactions`
   - **Reuse Strategy:**
     - Extend with dedicated administrative action endpoints:
       - `POST /api/sadmin/subscriptions/{subscription}/extend-trial` (calls `SubscriptionTrialService::grantTrialDays`)
       - `POST /api/sadmin/subscriptions/{subscription}/extend-grace` (calls `SubscriptionGracePeriodService::extendGracePeriod`)
       - `POST /api/sadmin/subscriptions/{subscription}/suspend` (calls `SubscriptionAuditService` with mandatory reason)
       - `POST /api/sadmin/subscriptions/{subscription}/reactivate` (calls `SubscriptionAuditService` with mandatory reason)
       - `POST /api/sadmin/subscriptions/{subscription}/cancel` (calls `SubscriptionAuditService` with mandatory reason)
       - `GET /api/sadmin/subscriptions/{subscription}/history` (retrieves full historical timeline)

3. **New Controllers Required in `App\Http\Controllers\Sadmin\`:**
   - **`PrivatePlanOfferAPIController`:**
     - `GET /api/sadmin/private-offers`: Paginated list of private offers with redemptions and targets.
     - `POST /api/sadmin/private-offers`: Create private offer.
     - `GET /api/sadmin/private-offers/{offer}`: Show offer details and assigned account owners.
     - `PUT /api/sadmin/private-offers/{offer}`: Update offer parameters.
     - `POST /api/sadmin/private-offers/{offer}/status`: Toggle active status.
     - `POST /api/sadmin/private-offers/{offer}/assign`: Assign offer to Account Owners (`PrivatePlanOfferService::assignOfferToTargets`).
     - `POST /api/sadmin/private-offers/{offer}/revoke`: Revoke offer assignment (`PrivatePlanOfferService::revokeTarget`).
   - **`SubscriptionAuditAPIController`:**
     - `GET /api/sadmin/subscription-audit-logs`: Paginated read-only query of audit logs with filters (actor, action_type, user_id, date range).
     - Strictly read-only; no edit or delete routes.

### 2.3. Models & Relationships Audit
- **`App\Models\Plan`:**
  - Fillables already support: `name`, `tier`, `price`, `frequency`, `assign_while_register`, `is_active`, `is_public`, `trial_days`, `custom_duration_days`, `currency_id`, `no_of_stores`.
  - Relationships: `planFeature()` (`HasOne`), `limits()` (`HasOne` $\rightarrow$ `PlanLimit`), `privateOffers()` (`HasMany` $\rightarrow$ `PrivatePlanOffer`), `currency()` (`BelongsTo`).
- **`App\Models\PlanLimit`:**
  - Table: `plan_limits`
  - Existing columns: `id`, `plan_id`, `max_stores`, `max_products`, `max_monthly_sales`, `max_users`, `max_warehouses`.
  - Additive enhancement: Add `max_customers` and `max_suppliers` (default `-1` = unlimited) via an additive migration.
  - Constant: `PlanLimit::UNLIMITED = -1`.
- **`App\Models\PrivatePlanOffer` & `PrivatePlanTarget`:**
  - Fully modeled from Phase 1.
  - Eager relations: `plan`, `targets`, `creator`.
- **`App\Models\SubscriptionAuditLog`:**
  - Fully modeled from Phase 1 & 2.
  - Eloquent `booted()` hooks strictly enforce application-level immutability.
- **`App\Services\StoreLimitService`:**
  - Authoritatively checks `UNLIMITED = -1`.
  - Backward-compatible: checks `users.store_limit_override` first, then `plans.no_of_stores`.
  - When `plan_limits.max_stores` is updated, `plans.no_of_stores` will be synced to keep legacy controllers and `StoreLimitService` functioning seamlessly.

### 2.4. React Frontend Architecture
- **Location:** `resources/pos/src/components/admin/`
- **Existing Screens:**
  - Plans Table: `resources/pos/src/components/admin/plans/index.jsx`
  - Create Plan: `resources/pos/src/components/admin/plans/CreatePlan.jsx`
  - Edit Plan: `resources/pos/src/components/admin/plans/EditPlan.jsx`
  - Plan Form: `resources/pos/src/components/admin/plans/PlanForm.jsx`
  - Subscriptions Table: `resources/pos/src/components/admin/subscriptions/index.jsx`
- **Sidebar Config:** `resources/pos/src/config/asideConfig.js`
- **Redux Actions:** `resources/pos/src/store/action/admin/plansAction.js`
- **UI Enhancement Strategy:**
  - Modernize `PlanForm.jsx` to support:
    - Tier selector (Free, Starter, Professional, Business, Enterprise, Custom).
    - Visibility switches (`is_public`, `is_active`).
    - Custom duration input when custom frequency selected.
    - Comprehensive quota fields (`max_stores`, `max_users`, `max_products`, `max_customers`, `max_suppliers`, `max_warehouses`, `max_monthly_sales`) with clear `-1` (unlimited) badges.
  - Add Plans Dashboard KPI widget cards at the top of `/app/admin/plans`.
  - Build Private Offers Management interface (`/app/admin/private-offers`).
  - Enhance Subscriptions screen (`/app/admin/subscriptions`) with action modal dialogs (Extend Trial, Extend Grace, Suspend, Reactivate, Cancel) requiring mandatory reasons.
  - Build Audit History viewer (`/app/admin/subscription-audit-logs`).
  - Add navigation items in `asideConfig.js`.

---

## 3. Database Schema Plan & Safety Checklist

### 3.1. Pre-Migration Database Backup
- Execute `mysqldump` of `digital_inventory_pos` inside `digital_inventory_pos_mysql` container before any schema modification.
- Backup path: `scratch/backups/local_digital_inventory_pos_pre_phase3_<timestamp>.sql`.

### 3.2. Additive Schema Migration (Additive Only)
- Migration: `2026_11_30_183000_add_customer_and_supplier_limits_to_plan_limits_table.php`
- Action:
  ```php
  Schema::table('plan_limits', function (Blueprint $table) {
      if (!Schema::hasColumn('plan_limits', 'max_customers')) {
          $table->integer('max_customers')->default(-1)->after('max_products');
      }
      if (!Schema::hasColumn('plan_limits', 'max_suppliers')) {
          $table->integer('max_suppliers')->default(-1)->after('max_customers');
      }
  });
  ```
- Non-destructive: Existing rows receive `-1` (unlimited). Zero impact on existing queries.

---

## 4. Phase 3 File Modification Plan

```
MODIFIED FILES:
├── app/Models/Plan.php                                # Add fillable, rules, limits syncing
├── app/Models/PlanLimit.php                           # Add max_customers, max_suppliers to fillables
├── app/Http/Controllers/Sadmin/PlanAPIController.php   # Add dashboard stats, quota saving, tier handling
├── app/Http/Controllers/Sadmin/SubscriptionAPIController.php # Add extend-trial, extend-grace, suspend, reactivate, cancel
├── app/Repositories/PlanRepository.php                # Sync plan_limits during store/update
├── routes/sadmin.php                                  # Register new Super Admin API endpoints
├── resources/pos/src/config/asideConfig.js            # Add sidebar items for Private Offers and Audit Logs
├── resources/pos/src/routes.js                        # Add React router routes for new Super Admin pages

NEW BACKEND FILES:
├── database/migrations/2026_11_30_183000_add_customer_and_supplier_limits_to_plan_limits_table.php
├── app/Http/Controllers/Sadmin/PrivatePlanOfferAPIController.php
├── app/Http/Controllers/Sadmin/SubscriptionAuditAPIController.php
├── app/Http/Requests/AdminExtendTrialRequest.php
├── app/Http/Requests/AdminExtendGraceRequest.php
├── app/Http/Requests/AdminSubscriptionActionRequest.php
├── app/Http/Requests/CreatePrivatePlanOfferRequest.php
├── app/Http/Requests/AssignPrivateOfferRequest.php

NEW FRONTEND COMPONENTS:
├── resources/pos/src/components/admin/plans/PlanDashboardKPIs.jsx
├── resources/pos/src/components/admin/private-offers/
│   ├── index.jsx
│   ├── PrivateOfferForm.jsx
│   └── AssignOfferModal.jsx
├── resources/pos/src/components/admin/subscriptions/SubscriptionActionModal.jsx
├── resources/pos/src/components/admin/audit-logs/
│   └── index.jsx
```

---

## 5. Security & Authorization Matrix

| Endpoint | Method | Role Required | Guard Mechanism | Mandatory Reason |
|---|---|---|---|:---:|
| `/api/sadmin/plans/dashboard` | `GET` | `superadmin` | `role:superadmin` middleware | No |
| `/api/sadmin/plans` | `POST` | `superadmin` | FormRequest + `role:superadmin` | No |
| `/api/sadmin/plans/{id}` | `PUT` | `superadmin` | FormRequest + `role:superadmin` | No |
| `/api/sadmin/private-offers` | `POST` | `superadmin` | FormRequest + `role:superadmin` | No |
| `/api/sadmin/private-offers/{id}/assign` | `POST` | `superadmin` | `PrivatePlanOfferService` | **Yes** |
| `/api/sadmin/private-offers/{id}/revoke` | `POST` | `superadmin` | `PrivatePlanOfferService` | **Yes** |
| `/api/sadmin/subscriptions/{id}/extend-trial` | `POST` | `superadmin` | `SubscriptionTrialService` | **Yes** |
| `/api/sadmin/subscriptions/{id}/extend-grace` | `POST` | `superadmin` | `SubscriptionGracePeriodService` | **Yes** |
| `/api/sadmin/subscriptions/{id}/suspend` | `POST` | `superadmin` | `SubscriptionAuditService` | **Yes** |
| `/api/sadmin/subscriptions/{id}/reactivate` | `POST` | `superadmin` | `SubscriptionAuditService` | **Yes** |
| `/api/sadmin/subscriptions/{id}/cancel` | `POST` | `superadmin` | `SubscriptionAuditService` | **Yes** |
| `/api/sadmin/subscription-audit-logs` | `GET` | `superadmin` | Read-only query | No |

---

## 6. Pre-Implementation Audit Acceptance

This audit confirms that the architecture is safe, decoupled, backward-compatible, and ready for Phase 3 execution.
