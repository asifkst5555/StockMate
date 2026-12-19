# StockMate — Local QA Environment Report

**Date:** 2026-12-19  
**Workspace:** `/Users/macminim4/Projects/StockMate_Final`  
**Branch:** `fix/profit-calculation-and-user-role` (`429c46942e28f8ad5ec50cbb36c5b99411d0592f`)  
**Environment:** Local Docker (`digital_inventory_pos_app` at `http://127.0.0.1:8000`, `digital_inventory_pos_mysql` at `127.0.0.1:3306`, DB `digital_inventory_pos`, `APP_ENV=local`)  

---

## 1. Local Database Safety Verification (**PASS**)

- Verified `.env` targets local Docker MySQL (`APP_ENV=local`, `DB_DATABASE=digital_inventory_pos`).
- Implemented strict pre-write safety checks inside [LocalQaSeeder.php](file:///Users/macminim4/Projects/StockMate_Final/database/seeders/LocalQaSeeder.php) (`assertSafeLocalDatabase()`) and [SeedLocalQaCommand.php](file:///Users/macminim4/Projects/StockMate_Final/app/Console/Commands/SeedLocalQaCommand.php): refuses `production` env, refuses non-local hosts or DB names containing `prod`, and performs zero table truncations or `migrate:fresh`/`db:wipe` operations.

---

## 2. Dedicated Local QA Admin Account Configuration (**PASS**)

| Property | Value / Verified State | Controlling Record |
|---|---|---|
| **Email** | `test@stockmate.com` | `users.email` (User ID `4777`) |
| **Password** | Hashed cleanly via `Hash::make(...)` *(omitted for security)* | `users.password` |
| **Status & Verification** | Active (`1`), verified (`email_verified_at` set) | `users.status`, `users.email_verified_at` |
| **Application Role** | `admin` (`Role::ADMIN`, Role ID `2`) | `model_has_roles` -> `roles.id = 2` |
| **Permissions Assigned** | **`109 / 109`** permissions active (`0` restricted) | `role_has_permissions`, `permissions` |
| **Store Limit Override** | `-1` (`PlanLimit::UNLIMITED`) | `users.store_limit_override` |
| **Tenant & Store** | Tenant `1945c6ec-03a1-41fe-9873-d86cf98ffa58` / Store ID `3842` (`StockMate QA Flagship Store`) | `users.tenant_id`, `stores.id`, `tenants.id`, `user_stores` |

---

## 3. Subscription Expiry Investigation & Configuration (**PASS — Documented Architecture Limitation**)

### 3.1 Investigation: Does StockMate Support `NULL` Expiry?
- **Database Schema (`subscriptions`):** `end_date` is defined as `datetime NOT NULL` — `NULL` cannot be stored without a schema migration.
- **Lifecycle Engine (`SubscriptionLifecycleService`):**
  - `evaluateLifecycleState()` (`lines 69–79`) checks `if ($endDate !== null && $now->lessThanOrEqualTo($endDate))` and returns `STATE_EXPIRED` when `$endDate` is `null`.
  - `resolveGoverningSubscription()` (`line 101`) queries `->where('end_date', '>=', $now)` for active plans.
  - Even `SubscriptionRepository::createSubscription()` (`line 447`) sets a concrete future `end_date` (`addYears(1)->endOfDay()`) when `$plan->frequency == Plan::UNLIMITED`.
- **Architecture-Compatible Solution Applied:** Configured `QA Unrestricted Plan` (`plan_frequency = Plan::UNLIMITED (4)`, `no_of_stores = -1`) with active paid `Subscription` ID `3660`: `status = Subscription::ACTIVE (1)`, `is_paid = 1`, `trial_ends_at = NULL`, `grace_period_ends_at = NULL`, and `end_date = '2099-12-31 23:59:59'`, keeping global subscription enforcement completely intact while ensuring unrestricted local QA access with zero expiration banners or warnings.

### 3.2 Subscription & Module Access Control Records

| Database Table | Identifier / Key | Configured Value |
|---|---|---|
| `plans` | `QA Unrestricted Plan` (`is_public = 0`, `is_active = 1`) | `tier = 'enterprise'`, `frequency = 4` (`UNLIMITED`), `no_of_stores = -1`, `trial_days = NULL` |
| `plan_features` | `plan_id` (`QA Unrestricted Plan`) | All `7` legacy feature flags = `1` |
| `plan_limits` | `plan_id` (`QA Unrestricted Plan`) | All `7` limit columns (`max_stores`, `max_products`, `max_customers`, `max_suppliers`, `max_monthly_sales`, `max_users`, `max_warehouses`) = `-1` (`PlanLimit::UNLIMITED`) |
| `plan_entitlements` | All `7` active `saas_features` (`feature:*`) | `is_enabled = 1`, `limit_value = -1` |
| `subscriptions` | Subscription ID `3660` (`user_id = 4777`) | `status = 1`, `is_paid = 1`, `trial_ends_at = NULL`, `grace_period_ends_at = NULL`, `end_date = '2099-12-31 23:59:59'` |

### 3.3 Persistence, Restart, Permission & Tenant Isolation Verification
- **Login / Logout / Session Persistence / Restart (`docker restart digital_inventory_pos_app`):**
  - Post-restart `POST /api/login` (`test@stockmate.com`): `HTTP 200`, `109` permissions returned.
  - Post-restart `GET /api/account/subscription`: `lifecycle_state = ACTIVE`, `access_mode = FULL_ACCESS`, `plan = QA Unrestricted Plan`.
- **Admin Endpoints (`test@stockmate.com`):** `HTTP 200` on `/api/roles`, `/api/users`, `/api/adjustments`, `/api/transfers`, `/api/settings`, `/api/account/subscription`, `/api/profit-loss-report`.
- **Restricted Role Enforcement (`cashier.central@freshmart.demo` / `freshmart_cashier`):** `HTTP 403` strictly returned on `/api/roles`, `/api/users`, `/api/adjustments`, `/api/transfers`, and `/api/profit-loss-report` (`5/5` blocked).
- **Cross-Tenant Isolation:** Direct `GET /api/sales/{foreignSaleId}` by `test@stockmate.com` against a FreshMart tenant record returned **`HTTP 404`** (zero cross-tenant leakage).
