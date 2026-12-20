# STOCKMATE — FINAL P0 RESIDUAL ENDPOINT SECURITY AUDIT

**Project:** `/Users/macminim4/Projects/StockMate_Final`  
**Branch:** `fix/profit-calculation-and-user-role`  
**Baseline HEAD:** `69d79b7d579c14450138bf62db176d45f99558bf`  
**Audit Scope:** Strictly `GET /api/form-field-settings/config` and `GET /api/edit-profile`

---

## 1. Executive Verdict

Both residual endpoints identified in `STOCKMATE_RBAC_P0_FINAL_REMEDIATION_REPORT.md` exhibited a real P0 boundary gap allowing authenticated roleless users (`NO_ROLE_ASSIGNED`) inside `auth:sanctum, verified, active_user, check_subscription` to bypass active-role enforcement. Neither endpoint is required by login, `/api/config`, `/api/logout`, or the `/pending-role` recovery flow.

Both endpoints are now hardened with minimal, compatible P0 route middleware in [routes/api.php](file:///Users/macminim4/Projects/StockMate_Final/routes/api.php) and verified with positive/negative tests across unauthenticated, roleless, narrow-role, Manager, POS Operator, Store Admin, and cross-tenant actors.

---

## 2. Endpoint-by-Endpoint Audit & Fix

### 2.1 `GET /api/form-field-settings/config` ([routes/api.php](file:///Users/macminim4/Projects/StockMate_Final/routes/api.php#L571-L575))

- **Previous State:** Registered inside `auth:sanctum, verified, active_user, check_subscription` without `active_role`, `role`, or `permission` middleware, routing directly to [FormFieldSettingController::getConfiguration()](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Controllers/API/FormFieldSettingController.php#L36-L62).
- **Controller & Query Behavior:**
  - `resolveStore(?int $storeId)` verifies ownership (`store.user_id === $userId`), `UserStore` membership, or `superadmin` when `store_id` is explicitly supplied (`403` cross-tenant).
  - However, when `store_id` is omitted, `resolveStore()` falls back to `Store::where('tenant_id', $user->tenant_id)->first()` (or owned/assigned store).
  - Returns `store.id`, `store.name`, `form`, and `StoreFormFieldSetting` records (`custom_label`, `help_text`, `default_value`, `is_visible`, `is_required`).
- **Pre-Fix Security Finding:**
  - Authenticated **roleless** users (and unrelated active staff holding zero product/customer/supplier/POS/sale/purchase/quotation/settings permissions) could retrieve tenant store name/ID and customized form-field defaults (`200 OK`).
- **Required for Login / `/pending-role` Recovery Flow?**
  - **No.** Frontend caller [useFormFieldConfig.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/hooks/useFormFieldConfig.js) is only mounted inside workspace forms (`CustomerForm.js`, `SupplierForm.js`, `ProductForm.js`, `QuickPriceEditModal.js`, `CreateSubProductModal.js`, `EditSubProductModal.js`), never on login, `/pending-role`, or app bootstrap.
- **Minimal Safe P0 Remediation Applied:**
  - Wrapped `GET /api/form-field-settings/config` in:
    - `active_role` ([EnsureActiveRole.php](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Middleware/EnsureActiveRole.php)) -> returns `403 ROLE_ASSIGNMENT_PENDING` for roleless or role-blocked users.
    - `role_or_permission:superadmin|admin|manage_setting|create_products|edit_products|view_products|manage_products|create_customers|edit_customers|view_customers|manage_customers|create_suppliers|edit_suppliers|view_suppliers|manage_suppliers|view_pos_screen|manage_pos_screen|create_sale|edit_sale|manage_sale|create_purchase|edit_purchase|manage_purchase|create_quotations|edit_quotations|manage_quotations` -> blocks unrelated narrow staff (`403`, e.g. expenses-only) while preserving access for Store Admin, Manager, POS Operator, Super Admin, and module-authorized staff.
  - Preserved `FormFieldSettingController::resolveStore()` cross-tenant `403` isolation on `store_id`.

### 2.2 `GET /api/edit-profile` ([routes/api.php](file:///Users/macminim4/Projects/StockMate_Final/routes/api.php#L388-L391))

- **Previous State:** Registered inside `auth:sanctum, verified, active_user, check_subscription` (and listed in [CheckSubscription.php](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Middleware/CheckSubscription.php#L32) `$expiredAllowedGetRoutes`) without `active_role`, routing directly to [UserAPIController::editProfile()](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Controllers/API/UserAPIController.php#L183-L188).
- **Serializer & Query Behavior:**
  - `editProfile()` reads strictly `Auth::user()` (`new UserResource($user)`) with zero request user/tenant ID parameters (no cross-tenant IDOR).
  - However, [User::prepareAttributes()](file:///Users/macminim4/Projects/StockMate_Final/app/Models/User.php#L237-L271) serializes workspace metadata including `stores` (`user_stores.store_id[]`), `role`, `plan`, `plan_id`, `store_limit_override`, and `store_limit_summary`.
- **Pre-Fix Security Finding:**
  - Authenticated **roleless** users could still hit this workspace profile endpoint and retrieve assigned tenant `stores` IDs and workspace subscription attributes despite being restricted to `/pending-role`.
- **Required for Login / `/pending-role` Recovery Flow?**
  - **No.** Frontend caller [updateProfileAction.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/store/action/updateProfileAction.js) is only invoked by [UpdateProfile.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/components/user-profile/UpdateProfile.js) inside the authenticated active workspace. Login (`POST /api/login`), bootstrap (`GET /api/config`, sanitized `GET /api/front-setting`), `/pending-role` access refresh (`GET /api/config`), and sign-out (`POST /api/logout`) do not call `GET /api/edit-profile`.
- **Minimal Safe P0 Remediation Applied:**
  - Wrapped `GET /api/edit-profile` in `middleware('active_role')` in [routes/api.php](file:///Users/macminim4/Projects/StockMate_Final/routes/api.php#L388-L390).
  - Retained `'api/edit-profile'` in `CheckSubscription::$expiredAllowedGetRoutes` so active Store Admins with expired subscriptions keep profile access while roleless users are blocked with `403 ROLE_ASSIGNMENT_PENDING`.
  - Unrelated routes (`post('update-profile')`, `patch('/change-password')`, etc.) were left untouched per strict P0 residual scope.

---

## 3. Access Control Matrix (Post-Fix Verified)

| Actor / Scenario | `GET /api/form-field-settings/config` | `GET /api/edit-profile` | Pending-Role Recovery (`/api/config`, `/api/front-setting`, `/api/logout`) |
|---|---|---|---|
| **Unauthenticated** | `401` | `401` | `401` (`config` / `front-setting` / `logout`) |
| **Roleless Authenticated User** | `403 ROLE_ASSIGNMENT_PENDING` | `403 ROLE_ASSIGNMENT_PENDING` | `200` (`role_status = pending`, sanitized `front-setting`, `logout` works) |
| **Narrow Active Role (`view_expenses` only)** | `403` | `200` (strictly own `User` ID) | `200` |
| **Active POS Operator** | `200` (own store); `403` on foreign `?store_id` | `200` (strictly own `User` ID) | `200` |
| **Active Manager** | `200` (own store); `403` on foreign `?store_id` | `200` (strictly own `User` ID) | `200` |
| **Active Store Admin** | `200` (own store); `403` on foreign `?store_id` | `200` (strictly own `User` ID) | `200` |
| **Roleless User After Role Assignment** | `200` (for assigned store) | `200` (strictly own `User` ID) | `200` (`role_status = active`) |
