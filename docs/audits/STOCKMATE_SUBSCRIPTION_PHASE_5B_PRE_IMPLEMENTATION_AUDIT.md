# StockMate SaaS — Phase 5B Pre-Implementation Audit
## Subscription Quota Enforcement Across All 7 Business Resources

**Date:** 2026-11-30  
**Project:** `/Users/macminim4/Projects/Stock_Mate`  
**Phase:** 5B — Complete Subscription Quota Enforcement

---

## 1. Existing Architecture Inspection

### 1.1 `PlanLimit` Model (`app/Models/PlanLimit.php`)
Columns & casts verified:
- `plan_id` (int, unique)
- `max_stores` (int)
- `max_products` (int)
- `max_customers` (int)
- `max_suppliers` (int)
- `max_monthly_sales` (int)
- `max_users` (int)
- `max_warehouses` (int)
- Constant `PlanLimit::UNLIMITED = -1`

### 1.2 `StoreLimitService` (`app/Services/StoreLimitService.php`)
- Already enforces `stores` limit in `StoreAPIController::store()` and `changeStatus()`.
- Precedence: `users.store_limit_override` (if non-null) -> `plans.no_of_stores` (`-1` = unlimited).
- Counts stores strictly by `Store::where('user_id', $user->id)->count()`.

### 1.3 Resource Creation Controllers Audited
| Resource | Controller & Method | Return Type | Tenant Scoping |
|---|---|---|---|
| **Stores** | `StoreAPIController::store(CreateStoreRequest)` | `StoreResource` / `JsonResponse` | `user_id` + `tenant_id` |
| **Products** | `ProductAPIController::store(CreateProductRequest)` & `MainProductAPIController::store(CreateMainProductRequest)` | `ProductResource` / `JsonResponse` | `tenant_id` (`BelongsToTenant`) |
| **Customers** | `CustomerAPIController::store(CreateCustomerRequest): CustomerResource` | **Strict `CustomerResource`** | `tenant_id` (`BelongsToTenant`) |
| **Suppliers** | `SupplierAPIController::store(CreateSupplierRequest): SupplierResource` | **Strict `SupplierResource`** | `tenant_id` (`BelongsToTenant`) |
| **Warehouses** | `WarehouseAPIController::store(CreateWarehouseRequest): WarehouseResource` | **Strict `WarehouseResource`** | `tenant_id` (`BelongsToTenant`) |
| **Users** | `UserAPIController::store(CreateUserRequest)` | `UserResource` / `JsonResponse` | `tenant_id` / `stores` |
| **Monthly Sales** | `SaleAPIController::store(CreateSaleRequest)` | `SaleResource` / `JsonResponse` | `tenant_id` (`BelongsToTenant`) |

---

## 2. Key Design Findings

1. **Strict Return Type Hints:** `CustomerAPIController::store`, `SupplierAPIController::store`, and `WarehouseAPIController::store` declare strict resource return types (`: CustomerResource`, `: SupplierResource`, `: WarehouseResource`). Returning a `JsonResponse` directly would cause a PHP `TypeError`. Therefore, `SubscriptionQuotaService::assertCanCreate()` must throw `Illuminate\Http\Exceptions\HttpResponseException` with a `403` JSON payload, which Laravel cleanly renders without altering controller return type contracts.
2. **Multi-Store Aggregation & Global Scopes:** `Product`, `Customer`, `Supplier`, `Warehouse`, and `Sale` use `BelongsToTenant` global scope. Counting across a multi-store Account Owner's branches requires collecting all `tenant_id`s from `Store::withoutGlobalScopes()->where('user_id', $ownerId)->pluck('tenant_id')` (with fallback to `$owner->tenant_id`) and querying with `withoutGlobalScopes()->whereIn('tenant_id', $tenantIds)`.
3. **Null & `-1` Safety:** Database baseline has `plans = 1` and `plan_limits = 0`. Any missing `plan_limits` row (`null`) or `-1` limit MUST be treated as **Unlimited** (never `0`).
4. **Non-Blocking Guarantee:** Viewing (`index`, `show`), editing (`update`), deleting (`destroy`), exporting, and subscription renewal/recovery routes must never be blocked by quota checks. Existing records exceeding a newly reduced limit must not be deleted.
5. **Frontend Compatibility:** Existing Redux actions (`productAction.js`, `customerAction.js`, etc.) already display `error.response.data.message` in error toasts. Returning a clear, actionable `message` alongside `error_code: "QUOTA_EXCEEDED"`, `resource`, `current_usage`, and `max_allowed` ensures immediate, understandable UI feedback.
6. **Feature Flag Safety:** `config/subscription.php` will define `'enforce_quotas' => (bool) env('SUBSCRIPTION_ENFORCE_QUOTAS', false)` (disabled by default).
