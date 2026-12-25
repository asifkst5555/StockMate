# Phase 0 — Findings Validation Matrix (F-01 through F-26)

**Validation Baseline:** `/Users/macminim4/Projects/StockMate` (`main` @ `54fe961be8fef291388567d2129a595b4fdf7956` + current working tree)  
**Validation Method:** Direct static inspection of source code, routes, models, middleware, migrations, services, frontend components, and test files.

---

## 1. Status Summary

| Validation Status | Count | Finding IDs |
|---|---:|---|
| `CONFIRMED_UNRESOLVED` | **23** | F-01, F-02, F-03, F-04, F-05, F-06, F-07, F-08, F-09, F-11, F-12, F-13, F-14, F-15, F-16, F-17, F-18, F-19, F-20, F-21, F-22, F-23, F-24 |
| `PARTIALLY_FIXED` | **1** | F-10 |
| `ALREADY_FIXED_COMMITTED` | **1** | F-25 *(Informational verified architectural strengths; Cash Drawer & Lifecycle extensions remain uncommitted)* |
| `NEEDS_RUNTIME_VERIFICATION` | **1** | F-26 *(Unverified runtime load/MySQL concurrency/live Chrome walkthrough items)* |
| `ALREADY_FIXED_UNCOMMITTED` | **0** | — |
| `NOT_REPRODUCIBLE` | **0** | — |
| `BLOCKED_BY_MISSING_EVIDENCE` | **0** | — |
| **Total** | **26** | **F-01 – F-26** |

> [!NOTE]
> **Audit Discrepancy Outside F-01–F-26:** [03_super_admin_and_rbac_blueprint.md](file:///Users/macminim4/Projects/StockMate/docs/global-saas-audit/03_super_admin_and_rbac_blueprint.md) (Sections 1.1 & 4.1) reported that `AdminAPIController` lacked protection against deleting/deactivating the last active Super Admin. Direct inspection confirms `AdminAPIController::destroy()` ([AdminAPIController.php:138](file:///Users/macminim4/Projects/StockMate/app/Http/Controllers/Sadmin/AdminAPIController.php#L138)) and `AdminAPIController::statusUpdate()` ([AdminAPIController.php:198](file:///Users/macminim4/Projects/StockMate/app/Http/Controllers/Sadmin/AdminAPIController.php#L198)) **already enforce** `UserAuthorizationService::assertSuperAdminCanMutateTarget()`.

---

## 2. Complete Validation Register (F-01 to F-26)

### F-01 — Cross-Tenant `tenant_id` Mass-Assignment Injection
- **Original Severity:** Critical
- **Current Status:** `CONFIRMED_UNRESOLVED`
- **Affected Files & Lines:**
  - `app/Traits/Multitenantable.php:17-21`
  - `app/Http/Controllers/API/UnitAPIController.php:52,70` (`app/Models/Unit.php:45`)
  - `app/Http/Controllers/API/BaseUnitAPIController.php:49,75` (`app/Models/BaseUnit.php:43`)
  - `app/Http/Controllers/API/BrandAPIController.php:60,77` (`app/Models/Brand.php:52`)
  - `app/Http/Controllers/API/ProductCategoryAPIController.php:91,106` (`app/Models/ProductCategory.php:55`)
  - `app/Http/Controllers/API/ExpenseCategoryAPIController.php:48,66` (`app/Models/ExpenseCategory.php:45`)
  - `app/Http/Controllers/API/TaxesAPIController.php:68` (`app/Models/Taxes.php:17`)
  - `app/Http/Controllers/API/PaymentMethodAPIController.php:51` (`app/Models/PaymentMethod.php:21`)
  - `app/Http/Controllers/API/VariationAPIController.php:45,53` (`app/Models/Variation.php:37`)
  - 44 models total list `'tenant_id'` in `$fillable`.
- **Relevant Current Implementation:** `Multitenantable::saving` only populates `tenant_id` `if (Auth::hasUser() && empty($model->tenant_id))`. Controllers pass `$request->all()` directly into repository `create()`/`update()`, and models permit `tenant_id` mass-assignment.
- **Existing Regression Test Coverage:** Partial coverage exists in `P0SecurityRemediationTest` / `CrossTenantChildIdorTest` for sales/purchases/warehouses/customers/suppliers, **not** for `units`, `base-units`, `brands`, `product-categories`, `expense-categories`, `taxes`, `payment-methods`, or `variations` `tenant_id` injection.
- **Uncommitted Fix Present:** No (`PaymentMethod.php` uncommitted diff only adds cash-drawer impact helpers; `'tenant_id'` remains in `$fillable`).
- **Remaining Risk:** Critical — authenticated tenant users can inject records into or hijack records out to foreign `tenant_id`s.
- **Recommended Remediation:** Remove `'tenant_id'` from `$fillable` across tenant-owned models; replace `$request->all()` with `$request->validated()`/`$request->only()`; unconditionally force `tenant_id = Auth::user()->tenant_id` for non-superadmin authenticated HTTP requests in `Multitenantable::saving`.
- **Required Validation Before Release:** PHPUnit cross-tenant `POST`/`PUT` `tenant_id` injection test matrix covering all 8+ vulnerable endpoints.

---

### F-02 — Cross-Tenant `VariationType` Update & Delete IDOR
- **Original Severity:** Critical
- **Current Status:** `CONFIRMED_UNRESOLVED`
- **Affected Files & Lines:** `app/Repositories/VariationRepository.php:73-96` (`PUT /api/variations/{variation}`)
- **Relevant Current Implementation:** `VariationRepository::update()` executes `VariationType::withCount('variationProducts')->findOrFail($type['id'])` (line 76) and `VariationType::where('id', $type['id'])->update(...)` (line 87) without constraining `where('variation_id', $variation->id)`. `VariationType` has no `Multitenantable` trait or `tenant_id`.
- **Existing Regression Test Coverage:** None for `VariationType` child IDOR.
- **Uncommitted Fix Present:** No.
- **Remaining Risk:** Critical — any tenant user with `edit_variations` can rename or delete another tenant's `VariationType` rows by ID.
- **Recommended Remediation:** Enforce `->where('variation_id', $variation->id)` on every `VariationType` lookup, update, and delete inside `VariationRepository::update()`.
- **Required Validation Before Release:** Cross-tenant PHPUnit test attempting `PUT /api/variations/{ownId}` with foreign `variation_types[].id` and `deleted_variation_types[].id` expecting 404/422 and zero mutation.

---

### F-03 — Unauthenticated Database Migration Routes (`routes/upgrade.php`)
- **Original Severity:** High
- **Current Status:** `CONFIRMED_UNRESOLVED`
- **Affected Files & Lines:** `routes/upgrade.php:6-30`, `routes/web.php:94`
- **Relevant Current Implementation:** `routes/web.php:94` executes `include 'upgrade.php';`, exposing unauthenticated `GET /upgrade-to-v1-2-0` and `GET /upgrade/database` routes gated solely by `config('app.upgrade_mode')` and echoing env flag status when false.
- **Existing Regression Test Coverage:** None.
- **Uncommitted Fix Present:** No.
- **Remaining Risk:** High — unauthenticated schema migration trigger whenever `UPGRADE_MODE=true`, plus operational configuration disclosure when `false`.
- **Recommended Remediation:** Remove `include 'upgrade.php';` from `routes/web.php` and delete `routes/upgrade.php`; run migrations strictly via CLI (`php artisan migrate`).
- **Required Validation Before Release:** Route test confirming `GET /upgrade/database` and `GET /upgrade-to-v1-2-0` no longer resolve to upgrade handlers (404).

---

### F-04 — Query-Builder Mass-Assignment Bypass in `CouponCodeAPIController::update()`
- **Original Severity:** High
- **Current Status:** `CONFIRMED_UNRESOLVED`
- **Affected Files & Lines:** `app/Http/Controllers/API/CouponCodeAPIController.php:71-78` (`PUT/PATCH /api/coupon-codes/{coupon_code}`)
- **Relevant Current Implementation:** Line 74 runs `$this->couponCodeRepository->where('id', $couponCode->id)->update($input);` with `$input = Arr::except($request->all(), 'products');`. Query-builder `update()` bypasses Eloquent `$fillable` and `Multitenantable::saving`.
- **Existing Regression Test Coverage:** None for `CouponCode` column tampering.
- **Uncommitted Fix Present:** No.
- **Remaining Risk:** High — arbitrary column tampering including `tenant_id`, `how_many_time_used`, `archived_at`.
- **Recommended Remediation:** Validate via `$request->validated()` / explicit allowlist and use `$couponCode->update($input)`.
- **Required Validation Before Release:** PHPUnit test asserting `tenant_id` and `how_many_time_used` in `PUT /api/coupon-codes/{id}` are ignored or rejected.

---

### F-05 — Cross-Tenant Store Branding IDOR & Super Admin Query Bug in `UniversalReportService`
- **Original Severity:** High
- **Current Status:** `CONFIRMED_UNRESOLVED`
- **Affected Files & Lines:** `app/Services/Reporting/UniversalReportService.php:217-253`, `app/Services/Documents/DocumentDataService.php:101-125`, `app/Http/Controllers/API/UniversalReportController.php:17-42,118-137`
- **Relevant Current Implementation:** `UniversalReportService::buildDataset()` line 218 passes unvalidated `$params['store_id']` directly to `$this->documentDataService->resolveStoreMeta($user->hasRole('superadmin') ? '' : (string) ($user->tenant_id ?? ''), $storeId)` instead of `resolveStoreMetaForReport()`. Meanwhile, `queryAuthoritativeRows()` (line 253) queries `where('tenant_id', $tenantId)` where `$tenantId` is `''` for Super Admin.
- **Existing Regression Test Coverage:** `Phase8UniversalReportExportTest` and `UniversalDocumentPdfTest` exist, **not** testing `UniversalReportController` foreign `store_id` injection on `reports/preview` or `reports/export`.
- **Uncommitted Fix Present:** No (`DocumentDataService.php` uncommitted changes only adjust receipt/sale fields, not `UniversalReportService`).
- **Remaining Risk:** High — authenticated tenant user with report permission can exfiltrate any store's name, address, phone, email, tax IDs (`BIN/VAT/TIN`), and logo.
- **Recommended Remediation:** Expose and call `DocumentDataService::resolveStoreMetaForReport($user, $storeId)` in `UniversalReportService::buildDataset()`, validate `warehouse_id` ownership, and allow Super Admin queries to target the authorized store's `tenant_id`.
- **Required Validation Before Release:** Cross-tenant PHPUnit test confirming `POST /api/reports/preview` and `/export` with foreign `store_id` return `403`.

---

### F-06 — Local File Path Injection in `SettingAPIController` / `SadminSettingAPIController`
- **Original Severity:** Medium
- **Current Status:** `CONFIRMED_UNRESOLVED`
- **Affected Files & Lines:** `app/Http/Controllers/API/SettingAPIController.php:111-125`, `app/Repositories/SettingRepository.php:59-78`, `app/Http/Controllers/Sadmin/SadminSettingAPIController.php:62-69`, `app/Repositories/SadminSettingRepository.php:52-88`, `app/Services/Media/ImageProcessingService.php:73-77`
- **Relevant Current Implementation:** `SettingAPIController::update()` only validates `store_logo` `if ($request->hasFile('store_logo'))` and passes `$request->all()` to `SettingRepository::updateSettings()`, which calls `ImageProcessingService::attachToMediaCollection()` whenever `!empty($input['store_logo'])`. `ImageProcessingService::process()` accepts `string|UploadedFile` paths.
- **Existing Regression Test Coverage:** `StoreLogoUploadTest` and `ImageProcessingServiceTest` cover valid uploads/MIME checks, **not** string-path injection on `SettingAPIController::update()` or `SadminSettingAPIController::update()`.
- **Uncommitted Fix Present:** No (`SettingAPIController.php` & `SettingRepository.php` diffs only add Cash Drawer settings).
- **Remaining Risk:** Medium — submitting a readable local filesystem path string for `store_logo`/`app_logo`/`app_favicon` copies that local raster image into the caller's media library.
- **Recommended Remediation:** Reject non-`UploadedFile` inputs on image/audio upload keys in `SettingAPIController`, `SadminSettingAPIController`, `SettingRepository`, and `SadminSettingRepository`, and validate unconditionally.
- **Required Validation Before Release:** PHPUnit test sending string filesystem path in `store_logo` / `app_logo` expecting `422` and zero media attachment.

---

### F-07 — Plaintext `MAIL_PASSWORD` Exposure & `.env` Newline Injection
- **Original Severity:** Medium
- **Current Status:** `CONFIRMED_UNRESOLVED`
- **Affected Files & Lines:** `app/Http/Controllers/Sadmin/SadminSettingAPIController.php:189-214`, `app/Repositories/SadminSettingRepository.php:138-185`, `app/DotenvEditor.php:379-428`
- **Relevant Current Implementation:** `getMailSettings()` returns `MAIL_PASSWORD` in plaintext (`SadminSettingRepository.php:154`). `DotenvEditor::save()` (`lines 382-395`) writes `$key.'='.$value` without stripping or rejecting `\r`, `\n`, or `\0`.
- **Existing Regression Test Coverage:** `DotenvEditorDisabledTest` verifies disabled config write behavior, **not** newline injection or `mail_password` redaction.
- **Uncommitted Fix Present:** No.
- **Remaining Risk:** Medium — exposes SMTP password to any Super Admin session/proxy log and permits `.env` directive injection if a compromised Super Admin injects `\n`.
- **Recommended Remediation:** Mask `mail_password` in `getMailSettings()` (returning `mail_password_configured` boolean + preserving existing password when blank on update), and reject `\r`, `\n`, `\0` inside `DotenvEditor`.
- **Required Validation Before Release:** PHPUnit tests for redacted `mail_password` and `.env` `\n` injection rejection (`422`).

---

### F-08 — Auth Token Revocation, File Session Driver & Weak Auth Throttling
- **Original Severity:** Medium
- **Current Status:** `CONFIRMED_UNRESOLVED`
- **Affected Files & Lines:** `app/Http/Controllers/API/AuthController.php:375-455`, `app/Http/Controllers/API/UserAPIController.php:129-192,286-328`, `app/Repositories/UserRepository.php:319-344`, `app/Services/UserAuthorizationService.php:373-380`, `routes/api.php:881-900`, `config/sanctum.php:49`, `config/session.php:21`, `config/cors.php:19-31`
- **Relevant Current Implementation:**
  - `resetPassword()`, `changePassword()`, `changeUserPassword()`, and `UserAPIController::update()` (role/store downgrade) do not call `revokeUserSessionsAndTokens()`.
  - `config/session.php:21` defaults `SESSION_DRIVER=file`, making `DB::table('sessions')->where('user_id', ...)->delete()` a no-op unless `database` driver is configured.
  - `routes/api.php:881-900` places `POST /api/login`, `POST /api/reset-password`, and `POST /api/validate-auth-token` under the default `api` throttle (`150/min`) instead of strict auth throttles.
  - `AuthController::sendPasswordResetLinkEmail()` (line 377) leaks `user_not_found`; `SANCTUM_TTL` defaults to `5000`; `config/cors.php` allows `'*'`.
- **Existing Regression Test Coverage:** `UserManagementSecurityTest` covers `statusUpdate()` token revocation, **not** password change/reset or role downgrade revocation or login throttling.
- **Uncommitted Fix Present:** No.
- **Remaining Risk:** Medium — compromised tokens/sessions survive password resets and role downgrades; weak brute-force throttling on login/reset.
- **Recommended Remediation:** Call `revokeUserSessionsAndTokens()` on password reset/change and role/store downgrades; add dedicated `throttle:10,1` / `throttle:5,1` on auth routes; plan migration to `SESSION_DRIVER=database` (or Redis) and strict CORS origins.
- **Required Validation Before Release:** PHPUnit tests verifying token invalidation after password reset/change and role downgrade, plus `429` throttle test on `/api/login`.

---

### F-09 — Stale `Session('active_store')` Priority & Public Barcode Filename Collisions
- **Original Severity:** Medium
- **Current Status:** `CONFIRMED_UNRESOLVED`
- **Affected Files & Lines:** `app/Http/Controllers/StoreAPIController.php:127-193`, `app/Http/Controllers/API/StoreBackupController.php:52-75`, `app/Repositories/SaleRepository.php:1481-1503`
- **Relevant Current Implementation:** `StoreAPIController::show()` sets `Session::put('active_store', $store->id)` while `changeStore()` updates `users.tenant_id` without clearing `active_store` in session. `StoreBackupController::resolveAuthorizedStore()` checks `Session::get('active_store')` *before* `$user->tenant_id`. Separately, `SaleRepository` stores public barcodes at `'sales/barcode-' . $code . '.png'` without tenant prefix.
- **Existing Regression Test Coverage:** `StoreBackupSecurityHardeningTest` and `CheckoutTransactionBarcodeIoTest` do not cover `changeStore()` + stale `active_store` session divergence or cross-tenant barcode filename collision.
- **Uncommitted Fix Present:** No.
- **Remaining Risk:** Medium — backup export/restore could target a previously viewed store in session rather than the switched active store; identical sale `reference_code` across tenants overwrites public barcode PNGs.
- **Recommended Remediation:** Clear/sync `active_store` in `changeStore()` and prioritize authoritative `$user->tenant_id` (or explicit validated `store_id`) in `StoreBackupController`; namespace generated sale barcodes under `{tenant_id}/sales/barcode-...` with read fallback for legacy paths.
- **Required Validation Before Release:** PHPUnit tests for `show(storeA) -> changeStore(storeB) -> store-backups` and tenant-isolated barcode path generation.

---

### F-10 — RBAC `PermissionDoesNotExist` on Stale Cache, `hasRole()` Active-Role Gap & Pre-Commit Cache Flush
- **Original Severity:** Medium
- **Current Status:** `PARTIALLY_FIXED`
- **Affected Files & Lines:**
  - `app/Models/User.php:139-176` (modified uncommitted)
  - `app/Repositories/PermissionRepository.php:85-123`
  - `app/Repositories/RoleRepository.php:64,101`
  - `app/Repositories/UserRepository.php:368`
- **Relevant Current Implementation:**
  - *Uncommitted partial fix:* `User::hasPermissionTo()` (`app/Models/User.php:154-164`) now checks `$effective['permissions']` first for string permissions (fixing false negatives for granted permissions), **but still invokes `$this->filterPermission($permission, $guardName)` on line 162 when the user does NOT have the permission**, which throws `PermissionDoesNotExist` (422) if `spatie.permission.cache` is stale after a new permission migration/seeder.
  - `User::hasRole()` is not overridden to enforce `active_role`.
  - `PermissionRepository::getExtraGranularPermissions()` (lines 94-103) only lists 8 report permissions and omits the 17 lifecycle permissions (`2026_12_24_000005`) and 4 cash-drawer permissions (`2026_12_25_100004`).
  - `RoleRepository` (lines 64, 101) and `UserRepository` (line 368) still call `forgetCachedPermissions()` inside uncommitted `DB::beginTransaction()` blocks.
- **Existing Regression Test Coverage:** `P0RbacSqliteTest` and `SettingsAdminRbacTest` cover role resolution and cache bypass for granted permissions, **not** stale Spatie cache on *ungranted* new permissions or `PermissionRepository` lifecycle/cash-drawer exposure.
- **Uncommitted Fix Present:** Partial (`app/Models/User.php` lines 154-160).
- **Remaining Risk:** Medium — stale Spatie cache can still trigger 422 `PermissionDoesNotExist` on permission checks for ungranted newly seeded permissions; custom roles cannot assign lifecycle/cash-drawer permissions via UI.
- **Recommended Remediation:** Guard `filterPermission()` in `User::hasPermissionTo()` against `PermissionDoesNotExist`; add lifecycle + cash-drawer permissions to `PermissionRepository::getExtraGranularPermissions()`; wrap `forgetCachedPermissions()` in `DB::afterCommit()`; enforce `active_role` consistently.
- **Required Validation Before Release:** PHPUnit stale-cache test checking an ungranted newly inserted permission returns `false` without throwing, plus `PermissionRepository` payload assertion.

---

### F-11 — `Handler::render()` HTTP 422 Coercion, Exception Leakage & Unescaped `LIKE` Wildcards
- **Original Severity:** Low
- **Current Status:** `CONFIRMED_UNRESOLVED`
- **Affected Files & Lines:** `app/Exceptions/Handler.php:108-127`, `app/Services/Reporting/SalesReportQueryService.php:28-37`, `app/Http/Controllers/API/ReportAPIController.php:421-468`, `app/Http/Controllers/API/PurchaseAPIController.php:50-72`, `app/Http/Controllers/API/ExpenseAPIController.php:56-68`, `app/Services/Reporting/UniversalReportService.php:260-262`
- **Relevant Current Implementation:** `Handler::render()` lines 116-120 catch all remaining JSON/XHR exceptions and return HTTP `422` with `$exception->getMessage()`, masking `500`/`410`/`503` and exposing raw SQL/internal messages. Five search paths interpolate `%{$search}%` without escaping `%`, `_`, `\`. *(Note: `LifecycleController` and `SubscriptionRepository` do escape `LIKE` wildcards.)*
- **Existing Regression Test Coverage:** None for `Handler` 500 sanitization or `LIKE` wildcard escaping on the 5 remaining search paths.
- **Uncommitted Fix Present:** No.
- **Remaining Risk:** Low — obscures real 500/503 outages in monitoring, leaks internal error strings in production, and allows wildcard search slowdowns/full-table matches via `%` / `_`.
- **Recommended Remediation:** Preserve `HttpExceptionInterface` status codes; return `500` with generic message when `!config('app.debug')` for unexpected `Throwable`; extract shared `escapeLike()` helper across all search queries.
- **Required Validation Before Release:** Unit/Feature tests for `Handler` status codes (`401`/`403`/`404`/`409`/`500`/`503`) and `LIKE` `%`/`_` literal search tests.

---

### F-12 — Grace Period vs. `PlanFeatureService` Contradiction & Missing `grace_period_ends_at`
- **Original Severity:** High
- **Current Status:** `CONFIRMED_UNRESOLVED`
- **Affected Files & Lines:** `app/Services/PlanFeatureService.php:72-87`, `app/Repositories/SubscriptionRepository.php:487-501`, `app/Services/Subscription/SubscriptionLifecycleService.php:96-135`
- **Relevant Current Implementation:** `PlanFeatureService::resolveActiveSubscription()` hard-filters `->where('status', Subscription::ACTIVE)->where('end_date', '>=', now())`, whereas `CheckSubscription` + `SubscriptionLifecycleService::resolveGoverningSubscription()` allow `GRACE_ACCESS` when `end_date < now() <= grace_period_ends_at`. Furthermore, `SubscriptionRepository::createSubscription()` never sets `grace_period_ends_at`.
- **Existing Regression Test Coverage:** `SubscriptionLifecycleEnforcementTest` tests `CheckSubscription` grace access, **not** `CheckPlanFeature` or `/api/config` permissions during `GRACE_PERIOD`.
- **Uncommitted Fix Present:** No.
- **Remaining Risk:** High — once lifecycle enforcement is activated, paying customers entering `GRACE_PERIOD` will have all paid permissions stripped and receive `403` from `CheckPlanFeature`, and newly created paid subscriptions will have `grace_period_ends_at = null`.
- **Recommended Remediation:** Update `PlanFeatureService::resolveActiveSubscription()` to use `SubscriptionLifecycleService::resolveGoverningSubscription()` + `SubscriptionAccessService::canWrite()`/`canRead()` (including `GRACE_PERIOD`); populate `grace_period_ends_at` in `SubscriptionRepository::createSubscription()` for paid & trial subscriptions using `config('subscription.default_grace_period_days')`.
- **Required Validation Before Release:** E2E PHPUnit test verifying a subscription in `GRACE_PERIOD` retains `plan_feature` access (`200`), retains paid permissions in `/api/config`, and transitions cleanly to `READ_ONLY` when grace expires.

---

### F-13 — `plan_features` vs. `plan_entitlements` Sync Drift & Missing Plan Entitlements UI
- **Original Severity:** High
- **Current Status:** `CONFIRMED_UNRESOLVED`
- **Affected Files & Lines:** `app/Repositories/PlanRepository.php:56-120`, `app/Services/Saas/EntitlementResolverService.php:77-88`, `database/seeders/SaasModuleRegistrySeeder.php:191-218`, `resources/pos/src/components/admin/plans/PlanForm.jsx`
- **Relevant Current Implementation:** `PlanRepository::storePlan()` and `updatePlan()` write only to `plan_features` and `plan_limits`. `EntitlementResolverService::resolveFeature()` checks `plan_entitlements` *before* falling back to `plan_features`. Because `SaasModuleRegistrySeeder` backfills `plan_entitlements` once, subsequent Super Admin plan edits in `PlanRepository` leave `plan_entitlements` stale. No Super Admin UI edits `sadmin/plans/{plan}/entitlements`.
- **Existing Regression Test Coverage:** `Phase2ModuleRegistryTest` tests `EntitlementResolverService` and `TenantEntitlementController`, **not** `PlanRepository::updatePlan()` sync propagation.
- **Uncommitted Fix Present:** No.
- **Remaining Risk:** High — editing a plan's features in Super Admin has no runtime effect on `EntitlementResolverService` / `PlanFeatureService`.
- **Recommended Remediation:** Sync `plan_entitlements` inside `PlanRepository::storePlan()` and `updatePlan()` (or via a shared service) whenever plan features change, and wire `PlanForm.jsx` / a plan entitlements tab to `GET/PUT sadmin/plans/{plan}/entitlements`.
- **Required Validation Before Release:** Integration test creating/updating a plan via `Sadmin\PlanAPIController` and verifying `EntitlementResolverService` and `/api/config` reflect the updated entitlement immediately.

---

### F-14 — Portal Plan Serialization Bugs, Public Plan Filtering & Config Subscription Drift
- **Original Severity:** Medium
- **Current Status:** `CONFIRMED_UNRESOLVED`
- **Affected Files & Lines:** `app/Http/Controllers/API/CustomerSubscriptionPortalController.php:589-594`, `app/Http/Controllers/API/SubscriptionAPIController.php:45-95`, `app/Http/Controllers/API/UserAPIController.php:340-366`
- **Relevant Current Implementation:**
  - `CustomerSubscriptionPortalController::formatPlan()` references `$plan->planFeature->hrm`, `->barcode`, `->pos` (non-existent attributes returning `false`), omitting `pos_management`, `reports`, `adjustments`, `emails_support`, `sms_support`, `roles_permission`.
  - `SubscriptionAPIController::getPlans()` queries `Plan::whereNot('assign_while_register', 1)` without `is_active` / `is_public` filters.
  - `UserAPIController::config()` computes `$checkSubscription` directly via `Subscription::where('status', ACTIVE)` instead of `SubscriptionLifecycleService`.
- **Existing Regression Test Coverage:** `SubscriptionCustomerPortalTest` does not assert exact `pos_management`/`reports` keys in `formatPlan()`, nor legacy `SubscriptionAPIController::getPlans()`.
- **Uncommitted Fix Present:** No.
- **Remaining Risk:** Medium — customer upgrade portal shows wrong plan feature flags; legacy `/api/plans` exposes private/inactive plans; `/api/config` `is_expired` diverges from `CheckSubscription` during grace/trial/suspended states.
- **Recommended Remediation:** Fix `formatPlan()` feature keys (and expose registry-driven entitlements); filter `SubscriptionAPIController::getPlans()` to `is_active = 1` & `is_public = 1`; delegate `UserAPIController::config()` `is_expired` / access mode to `SubscriptionAccessService::getAccessSummary()`.
- **Required Validation Before Release:** PHPUnit assertions on `/api/account/subscription/plans`, `/api/plans`, and `/api/config` across active, trial, grace, expired, and suspended states.

---

### F-15 — Route `plan_feature` Gaps, Unregistered Modules & Disabled Subscription Flags
- **Original Severity:** Medium
- **Current Status:** `CONFIRMED_UNRESOLVED`
- **Affected Files & Lines:** `routes/api.php:270-288`, `config/subscription.php:66-90`, `database/seeders/SaasModuleRegistrySeeder.php:17-75`
- **Relevant Current Implementation:** `GET /api/units` at `routes/api.php:286` overrides line 270 and drops `plan_feature:inventory_management`. Routes for `coupon-codes`, `expenses`, `recurring-expenses`, `import-jobs`, `lifecycle`, `store-backups`, and read routes for `brands`/`product-categories`/`products`/`variations` lack `plan_feature` gating. `config/subscription.php` sets `enforce_lifecycle_access`, `enforce_quotas`, and `reminders_enabled` to `false` by default.
- **Existing Regression Test Coverage:** `SubscriptionLifecycleEnforcementTest` and `SubscriptionQuotaEnforcementTest` test with flags toggled on in-test, **not** default runtime config or route middleware completeness.
- **Uncommitted Fix Present:** No (`routes/api.php` uncommitted changes add Cash Drawer under `plan_feature:pos_management`, and Recurring Expenses *without* `plan_feature`).
- **Remaining Risk:** Medium — features can be accessed via direct API calls even on plans without those modules, and lifecycle/quota protections are inactive by default.
- **Recommended Remediation:** Register missing modules in `SaasModuleRegistrySeeder` first, add `plan_feature` middleware consistently (fixing `GET /api/units`), and enable enforcement flags only after F-12 and F-13 are resolved.
- **Required Validation Before Release:** Route middleware inspection test + 403 negative authorization tests per module.

---

### F-16 — Payment Webhook Dispute Fencing Gaps, Inactive Plan Checkout & `PaymentSettings.jsx` Bugs
- **Original Severity:** Medium
- **Current Status:** `CONFIRMED_UNRESOLVED`
- **Affected Files & Lines:** `app/Http/Controllers/PaymentWebhookController.php:583-605,795-816` (plus Razorpay dispute block), `app/Http/Controllers/{Stripe,Paypal,Razorpay,Paystack}PaymentController.php`, `resources/pos/src/components/admin/AdminSettings/PaymentSettings.jsx:96-242`
- **Relevant Current Implementation:** `PaymentWebhookController` omits `$this->assertWebhookOwnership($webhookEvent, $token)` on Paystack (`charge.dispute.*`), Razorpay (`payment.dispute.*`), and PayPal (`CUSTOMER.DISPUTE.*`) handlers. All 4 gateway `generateSession()` methods allow checkout for inactive plans (`$plan->is_active === false`). `PaymentSettings.jsx` has a JS semicolon statement typo on line 96 (`initialValues.razorpayEnv === formValues.razorpayEnv;`), lacks webhook secret inputs, and fails validation when `getPaymentSettings()` returns masked empty secrets. No Super Admin UI exists for `sadmin/payment-operations/*`.
- **Existing Regression Test Coverage:** `PaymentGatewayHardeningTest` and `PaymentRemediationA34/A36/A38Test` cover Stripe disputes & webhook fencing, **not** Paystack/Razorpay/PayPal dispute fencing or inactive-plan checkout.
- **Uncommitted Fix Present:** No.
- **Remaining Risk:** Medium — expired webhook lease during dispute processing lacks fencing check; inactive plans can be checked out; Super Admin cannot safely edit payment settings without re-entering secrets.
- **Recommended Remediation:** Add `assertWebhookOwnership()` to all dispute handlers; enforce `$plan->is_active` in `PaymentIntentService::createIntent()` / gateway controllers; fix `PaymentSettings.jsx` bug + `*_configured` preservation + webhook fields + payment operations UI.
- **Required Validation Before Release:** PHPUnit webhook lease-loss tests on all 4 gateways, inactive-plan checkout 422 tests, and Jest test on `PaymentSettings.jsx`.

---

### F-17 — Inaccurate Super Admin Dashboard Metrics
- **Original Severity:** Medium
- **Current Status:** `CONFIRMED_UNRESOLVED`
- **Affected Files & Lines:** `app/Http/Controllers/Sadmin/DashboardAPIController.php:17-61`
- **Relevant Current Implementation:** `active_users` ignores `status = 1` (counts deactivated verified owners); `active_subscriptions` uses raw `status = 1` without checking `end_date`/`grace_period_ends_at`; `earning` sums `payable_amount` across mixed currencies without FX conversion or refund/dispute deductions.
- **Existing Regression Test Coverage:** None.
- **Uncommitted Fix Present:** No.
- **Remaining Risk:** Medium — Super Admin KPIs overstate active users, active subscriptions, and net revenue.
- **Recommended Remediation:** Filter `active_users` by `status = 1`, compute subscription status buckets via `SubscriptionLifecycleService` / SQL bounds, group/normalize revenue by currency net of refunds/chargebacks, and add tenant/store/platform-health summaries.
- **Required Validation Before Release:** Feature test with deactivated owners, expired/grace subscriptions, multi-currency transactions, and refunds.

---

### F-18 — Financial Immutability Gaps on Reversed Documents, Hard-Deleted `SalesPayment` Rows & `storeSalePayment` Idempotency/Closed-Shift Gap
- **Original Severity:** High
- **Current Status:** `CONFIRMED_UNRESOLVED`
- **Affected Files & Lines:**
  - `app/Repositories/SaleReturnRepository.php:744-795` (`updateSaleReturn`)
  - `app/Repositories/PurchaseReturnRepository.php:832-990` (`updatePurchaseReturn`)
  - `app/Repositories/AdjustmentRepository.php:229-265` (`updateAdjustment`)
  - `app/Repositories/TransferRepository.php:310-355` (`updateTransfer`)
  - `app/Http/Controllers/API/ExpenseAPIController.php:111-133` (`update`)
  - `app/Repositories/SaleRepository.php:920,1441` (`applySalePaymentDetails`, `updateSaleCalculation`)
  - `app/Repositories/SalesPaymentRepository.php:61-237` (`storeSalePayment`)
- **Relevant Current Implementation:**
  - *Note on uncommitted changes:* Uncommitted work already added `lifecycle_state` checks to `SaleRepository::updateSale()` (`line 1152`) and `PurchaseRepository::updatePurchase()` (`line 277`), and added `Idempotency-Key` + closed-shift protection to `SalesPaymentRepository::updateSalePayment()` (`lines 259-400`).
  - *Unresolved gaps:* `updateSaleReturn()`, `updatePurchaseReturn()`, `updateAdjustment()`, `updateTransfer()`, and `ExpenseAPIController::update()` still lack `lifecycle_state` (`voided`/`reversed`) immutability guards. `SaleRepository::updateSaleCalculation()` (`line 1441`) and `applySalePaymentDetails()` (`line 920`) still execute `SalesPayment::whereSaleId($sale->id)...->delete()`, which hard-deletes reversed/reversal `SalesPayment` audit rows when updating a sale to `UNPAID` or replacing payments. `SalesPaymentRepository::storeSalePayment()` (`lines 61-237`) still lacks `Idempotency-Key` deduplication and closed-shift/closed-register validation.
- **Existing Regression Test Coverage:** `CashDrawerFinalAuditRemediationTest` tests `updateSalePayment()` and `updateSale()` closed-shift protection, **not** `storeSalePayment()` closed-shift/idempotency, `SalesPayment` reversal preservation on sale edit, or `updateSaleReturn`/`updatePurchaseReturn`/`updateAdjustment`/`updateTransfer`/`Expense::update` immutability on reversed documents.
- **Uncommitted Fix Present:** Partial on `updateSale()` / `updateSalePayment()`; **missing** on all 5 listed mutation paths, `SalesPayment` hard-delete, and `storeSalePayment()`.
- **Remaining Risk:** High — reversed/voided returns, adjustments, transfers, and expenses can still be edited; sale updates can destroy immutable payment reversal audit trails; duplicate/closed-shift payments can be posted via `storeSalePayment()`.
- **Recommended Remediation:** Add `lifecycle_state` immutability checks on all 5 update paths; restrict `SaleRepository` payment cleanup from deleting `entry_type='reversal'` / `lifecycle_state='reversed'` rows (or disallow direct deletion in favor of reversal entries); add `Idempotency-Key` and closed-shift/register guards to `storeSalePayment()`.
- **Required Validation Before Release:** PHPUnit financial lifecycle tests covering post-reversal update rejection across all 5 modules, reversal row preservation, and `storeSalePayment` idempotency + closed-shift rejection.

---

### F-19 — `Role::ADMIN` Approval Bypass & Swallowed Audit Exceptions in `SaleRepository`
- **Original Severity:** Medium
- **Current Status:** `CONFIRMED_UNRESOLVED`
- **Affected Files & Lines:** `app/Services/Lifecycle/ApprovalWorkflowService.php:27`, `app/Repositories/SaleRepository.php:1299-1314`
- **Relevant Current Implementation:** `ApprovalWorkflowService::requiresApproval()` bypasses approval for any user holding `Role::ADMIN` (even delegated branch admins, not just Account Owners). `SaleRepository::updateSale()` wraps `LifecycleAuditService::record()` in `try { ... } catch (\Throwable) {}`, silently swallowing audit persistence failures.
- **Existing Regression Test Coverage:** `LifecycleRbacAuditAndApprovalTest` tests non-admin approval workflows, **not** delegated-admin vs owner distinction or audit failure propagation.
- **Uncommitted Fix Present:** No (`SaleRepository.php` and `ApprovalWorkflowService.php` remain uncommitted with these exact lines).
- **Remaining Risk:** Medium — delegated branch admins bypass maker-checker approvals and closed-register reversal approval; failed audit writes during sale corrections go undetected.
- **Recommended Remediation:** Restrict owner exemption in `ApprovalWorkflowService` to `Role::SUPER_ADMIN` or verified Account Owner (`SubscriptionOwnershipResolver`); log or fail loudly instead of swallowing `LifecycleAuditService::record()` exceptions inside DB transaction.
- **Required Validation Before Release:** PHPUnit tests verifying delegated branch `admin` requires approval on closed-register reversal when enabled, and audit write failure aborts or logs critically.

---

### F-20 — Valuation Cost Basis, MySQL-Only `DATE_FORMAT`, Best Customers Year Bug & N+1 Reports
- **Original Severity:** Medium
- **Current Status:** `CONFIRMED_UNRESOLVED`
- **Affected Files & Lines:** `app/Services/Reporting/WarehouseInventoryValuationService.php:58`, `app/Services/Reporting/CustomReportQueryService.php:251-256`, `app/Http/Controllers/API/ReportAPIController.php:410-625`
- **Relevant Current Implementation:** `WarehouseInventoryValuationService` multiplies `manage_stocks.quantity * products.product_cost` instead of summing warehouse-specific remaining `inventory_cost_layers`. `CustomReportQueryService` uses MySQL-only `DATE_FORMAT(...)`, crashing on SQLite tests. `getBestCustomersReport()` (`line 529`) calls `whereMonth('sales.date', $month)` without `whereYear()`. `getSupplierReport()` and `getCustomerReport()` iterate paginated rows executing N+1 queries.
- **Existing Regression Test Coverage:** `WarehouseInventoryValuationTest` and `Phase4B4ReportingAndExportTest` pass against `products.product_cost` / non-grouped SQLite paths, missing FIFO layer divergence and `DATE_FORMAT` under SQLite.
- **Uncommitted Fix Present:** No.
- **Remaining Risk:** Medium — inaccurate per-warehouse FIFO valuation when branch purchase costs differ; broken date-grouped custom reports in SQLite CI; distorted monthly top-customer KPIs across years; slow supplier/customer reports.
- **Recommended Remediation:** Compute warehouse valuation from active `inventory_cost_layers` (with fallback to `product_cost` for unlayered stock); branch SQL date formatting by DB driver (`sqlite` vs `mysql`); add `whereYear()`; batch-aggregate supplier/customer ledger summaries.
- **Required Validation Before Release:** Multi-warehouse FIFO cost layer valuation test, SQLite+MySQL `CustomReportQueryService` grouped test, and cross-year `best-customers` test.

---

### F-21 — Missing `stock_movements` Indexes, Single-Node Queue/Cache Defaults & Missing `/api/health`
- **Original Severity:** Medium
- **Current Status:** `CONFIRMED_UNRESOLVED`
- **Affected Files & Lines:** `database/migrations/2026_11_23_000001_add_tenant_isolation_and_stock_movements.php:87-104`, `app/Http/Middleware/RestoreQuiescenceGuardMiddleware.php:21-29`, `.env.example` / `config/cache.php` / `config/queue.php`
- **Relevant Current Implementation:** `stock_movements` only indexes `tenant_id`, `type`, and `(warehouse_id, product_id, created_at)`, omitting `(reference_type, reference_id)` and `(tenant_id, created_at)`. `RestoreQuiescenceGuardMiddleware` exempts `health`, `up`, `api/health`, yet zero such routes exist in `routes/api.php` or `routes/web.php`. Default stack relies on `CACHE_DRIVER=file`, `QUEUE_CONNECTION=database`, and in-process cron.
- **Existing Regression Test Coverage:** None.
- **Uncommitted Fix Present:** No.
- **Remaining Risk:** Medium — full-table scans on movement reference lookups and tenant audits at scale; no liveness/readiness probe for load balancers or uptime monitors; horizontal scaling blocked by local file cache/sessions.
- **Recommended Remediation:** Add additive index migration on `stock_movements`; implement lightweight `/api/health` endpoint; document Redis migration runbook for multi-instance deployments.
- **Required Validation Before Release:** Migration `--pretend`/MySQL test and `/api/health` HTTP 200/503 tests.

---

### F-22 — Hardcoded Store IDs (`HishnaPiecesUnitService`), Regional Defaults (`৳` / `"bd"` / `bn`) & Missing EAV/Industry Schema
- **Original Severity:** Medium
- **Current Status:** `CONFIRMED_UNRESOLVED`
- **Affected Files & Lines:** `app/Services/Unit/HishnaPiecesUnitService.php:17-27`, `resources/pos/src/App.js:140-145`, `resources/pos/src/shared/utils/phoneUtils.js:3-17`, `app/Services/DynamicForm/DynamicFormFieldRegistry.php`
- **Relevant Current Implementation:** `HishnaPiecesUnitService` hardcodes store IDs `1062`/`1063` and UUIDs in core code. `46` non-test files contain hardcoded `৳` fallbacks; `phoneUtils.js` forces `"bd"` (`+880`) fallback; `App.js:141` forces `<IntlProvider locale>` to `"bn"` or `DEFAULT_LOCALE` (`"en"`); `DynamicFormFieldRegistry` only toggles/relabels existing schema columns without custom JSON/EAV fields or lot/expiry/serial tracking.
- **Existing Regression Test Coverage:** `HishnaStoresPiecesUnitTest` asserts the hardcoded IDs directly.
- **Uncommitted Fix Present:** No.
- **Remaining Risk:** Medium — blocks clean multi-country/multi-industry SaaS onboarding and exposes customer-specific tenant UUIDs in core code.
- **Recommended Remediation:** Migrate `HishnaPiecesUnitService` to a per-store setting (`force_canonical_piece_unit`); globalize currency/phone/Intl locale resolution; plan `stores.industry_key` and EAV/batch-expiry architecture in P2/P5.
- **Required Validation Before Release:** Setting-driven `HishnaPiecesUnitService` test and multi-locale Jest tests (`en`, `ar`, `fr`, `es`, `bn`).

---

### F-23 — UI Design System Inconsistencies (`<select>`, `<input type="date">`, `asideConfig` Check, Token Storage)
- **Original Severity:** Low
- **Current Status:** `CONFIRMED_UNRESOLVED`
- **Affected Files & Lines:** `resources/pos/src/frontend/components/cart-product/ProductCartList.js:227`, `resources/pos/src/components/cashDrawer/ShiftReconciliationView.jsx:319-332`, `resources/pos/src/config/asideConfig.js:1415-1427`, `resources/pos/src/shared/date-picker/StockMateDatePicker.jsx`
- **Relevant Current Implementation:** Native `<select>` / `<Form.Select>` and `<input type="date">` remain in multiple components (including new `ShiftReconciliationView.jsx`); `asideConfig.js:1421` uses `hasOwnProperty(entitlements, entry.planFeature)`, permitting unknown keys when missing from the entitlements object; auth tokens span `Cookies` and `localStorage`.
- **Existing Regression Test Coverage:** Partial (`authSettingsMenuEntitlement.test.js`, `stockMateDatePicker.test.js`).
- **Uncommitted Fix Present:** No (`asideConfig.js` and `StockMateDatePicker.jsx` uncommitted edits do not resolve these items).
- **Remaining Risk:** Low — inconsistent date/select UX, potential menu leak for unregistered `planFeature` keys, and XSS token exposure risk if `localStorage` is ever compromised.
- **Recommended Remediation:** Fail-closed `asideConfig.js` `planFeature` check (`entitlements[entry.planFeature] === true` once backend sends complete entitlement map); standardize remaining native inputs onto `ThemedSelect` / `StockMateDatePicker`.
- **Required Validation Before Release:** Jest tests for `asideConfig.js` fail-closed behavior and updated component tests.

---

### F-24 — CI Coverage Gap (~9% PHPUnit, 0% MySQL, 0% Jest, 0% Frontend Build)
- **Original Severity:** Medium
- **Current Status:** `CONFIRMED_UNRESOLVED`
- **Affected Files & Lines:** `.github/workflows/ci.yml:48-72`, `package.json:2-13`
- **Relevant Current Implementation:** `ci.yml` executes only 14 explicitly listed PHPUnit suites out of **153** current PHPUnit files (`18` Unit + `135` Feature, ~9.2%), runs zero MySQL/MariaDB tests, zero of the **104** Jest suites, and no `npm run production` check. `package.json` lacks a `"test"` script.
- **Existing Regression Test Coverage:** N/A (meta-finding about CI).
- **Uncommitted Fix Present:** No.
- **Remaining Risk:** Medium — regressions in 139 PHPUnit tests, all 104 Jest suites, MySQL-only queries/locks, and webpack production compilation go undetected on PRs.
- **Recommended Remediation:** Expand `.github/workflows/ci.yml` with full SQLite-compatible PHPUnit run, MySQL 8 service job for DB-specific & concurrency tests, Jest suite (`"test": "react-scripts test --watchAll=false"`), and Mix build check.
- **Required Validation Before Release:** Clean green CI workflow run across PHPUnit + MySQL + Jest + Mix build.

---

### F-25 — Verified Baseline Architectural Strengths (Informational)
- **Original Severity:** Informational
- **Current Status:** `ALREADY_FIXED_COMMITTED` *(Core baseline subsystems are committed on `HEAD`; Cash Drawer & Lifecycle Governance extensions remain uncommitted in the working tree)*
- **Affected Files & Lines:** `app/Services/StockMovementService.php`, `app/Services/InventoryCostingService.php`, `app/Services/SupplierLedger/SupplierLedgerService.php`, `app/Services/Rbac/RoleResolutionService.php`, `app/Services/PaymentIntentService.php`, `app/Services/SystemRestoreService.php`, `tests/TestDatabaseGuard.php`, plus uncommitted `app/Services/CashDrawer/CashDrawerShiftService.php` & `app/Services/Lifecycle/LifecycleOrchestratorService.php`
- **Relevant Current Implementation:** Verified deterministic `(warehouse_id, product_id)` lock ordering, FIFO batch cost layers, append-only Option B+ supplier ledger, single-effective-role resolution, webhook cryptographic verification + MySQL 1062 collision recovery, AES streaming backup/restore quiescence, and fail-closed `TestDatabaseGuard`.
- **Existing Regression Test Coverage:** Extensive (`FifoLifecycleAndCacheIntegrityTest`, `Phase33SupplierLedgerTest`, `P0RbacSecurityTest`, `PaymentGatewayHardeningTest`, `SystemRestoreOperationalQuiescenceTest`, `DatabaseIsolationGuardTest`, etc.).
- **Uncommitted Fix Present:** N/A (Cash Drawer & Lifecycle Governance enhancements are uncommitted).
- **Remaining Risk:** None for committed baseline; uncommitted enhancements require staged commit & MySQL verification.
- **Recommended Remediation:** Preserve and build upon these invariants during P0–P5 remediation.
- **Required Validation Before Release:** Re-run full suite after P0/P1 changes.

---

### F-26 — Unverified Runtime Scenarios (Load, Live MySQL Lifecycle Concurrency, Post-Build Browser QA)
- **Original Severity:** Informational
- **Current Status:** `NEEDS_RUNTIME_VERIFICATION`
- **Affected Files & Lines:** Lifecycle Governance concurrency (`LifecycleOrchestratorService.php`), populated Chrome UI flows (`LifecycleAuditViewer.jsx`, `PosMainPage.js`, Universal PDF / Arabic RTL), and Hostinger production backup/restore drills (`SystemRestoreService.php`).
- **Relevant Current Implementation:** Static code inspection and SQLite/JSDOM unit evidence exist, but live InnoDB concurrency for Lifecycle Governance, populated Chrome round-trips after latest chunk build, and high-volume load tests have not been run in this read-only phase.
- **Existing Regression Test Coverage:** SQLite tests (`tests/Feature/Lifecycle/*`, `CashDrawer*`) and JSDOM Jest tests; lacks MySQL InnoDB multi-connection concurrency test for Lifecycle Governance and populated Playwright/Chrome E2E walkthroughs.
- **Uncommitted Fix Present:** N/A.
- **Remaining Risk:** Medium until verified in an isolated MySQL + browser staging environment.
- **Recommended Remediation:** Execute isolated MySQL concurrency tests, populated headless Chrome QA, and staging backup/restore dry runs before production cutover.
- **Required Validation Before Release:** Sign-off on isolated MySQL concurrency suite, browser QA checklist, and staging restore verification.
