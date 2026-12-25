# Phase 0 — Security & Financial Risk Assessment

**Scope:** Detailed read-only validation of P0 Security (P0-1 through P0-5) and Financial Integrity invariants across current repository source code.

---

## 1. P0-1 — Tenant Isolation Validation (`CONFIRMED_UNRESOLVED`)

### 1.1 `Multitenantable` Trait & `$fillable` Mass-Assignment Exposure
- **`app/Traits/Multitenantable.php` (lines 11–22):**
  - `addGlobalScope('tenant')` filters reads by `Auth::user()->tenant_id` when `Auth::hasUser()`.
  - `saving` hook assigns `$model->tenant_id = Auth::user()->tenant_id;` **only when `empty($model->tenant_id)`**.
- **Model `$fillable` Exposure:** Static search confirms **`44` models** still include `'tenant_id'` in `$fillable` (e.g., `Unit`, `BaseUnit`, `Brand`, `ProductCategory`, `ExpenseCategory`, `Taxes`, `PaymentMethod`, `Variation`, `Product`, `Customer`, `Supplier`, `Warehouse`, `Sale`, `Transfer`, `Adjustment`).
- **Controllers Passing `$request->all()`:** Confirmed unguarded `$request->all()` passed directly to `create()`/`update()` on at least **8 resource controllers**:
  1. `UnitAPIController` (`store` L52, `update` L70)
  2. `BaseUnitAPIController` (`store` L49, `update` L75)
  3. `BrandAPIController` (`store` L60, `update` L77)
  4. `ProductCategoryAPIController` (`store` L91, `update` L106)
  5. `ExpenseCategoryAPIController` (`store` L48, `update` L66)
  6. `TaxesAPIController` (`update` L68 — `store` explicitly sets `Auth::user()->tenant_id`, `update` uses `$request->all()`)
  7. `PaymentMethodAPIController` (`store` L51 — `update` uses `$request->validated()`)
  8. `VariationAPIController` (`store` L45, `update` L53)
- **Result:** Cross-tenant record injection and `tenant_id` reassignment on update remain **trivially exploitable** on these endpoints.

### 1.2 `VariationType` Parent Ownership IDOR
- **`app/Repositories/VariationRepository.php` (lines 73–96):**
  - `update($input, $id)` resolves `Variation::findOrFail($id)` (scoped by `Multitenantable`), then processes:
    - `deleted_variation_types`: `VariationType::withCount('variationProducts')->findOrFail($type['id'])` -> `$variationType->delete()` (no `variation_id` check).
    - `variation_types`: `VariationType::where('id', $type['id'])->update(['name' => $type['name']])` (no `variation_id` check).
  - `VariationType` has neither `Multitenantable` nor `tenant_id`.
- **Result:** Cross-tenant `VariationType` renaming and deletion remain **trivially exploitable** by any user with `edit_variations`.

### 1.3 Super Admin, System Operations & Queue Tenant Context
- **Super Admin Exception:** When `Auth::user()->hasRole(Role::SUPER_ADMIN)` (or in CLI/queue jobs where `Auth::hasUser()` is false), `Multitenantable::saving` must continue allowing explicit `tenant_id` assignment on model instantiation when set server-side (e.g., `ExpenseRepository::storeGeneratedExpense($attributes, $tenantId)` or `SystemRestoreService`). Therefore, `Multitenantable::saving` should unconditionally overwrite `tenant_id` **only when `Auth::hasUser()` and `!Auth::user()->hasRole(Role::SUPER_ADMIN)`**, while `$fillable` removes `'tenant_id'` everywhere so HTTP mass assignment can never populate it.
- **Queue & Scheduled Jobs:** Confirmed `ProcessProductImportJob`, `ProcessImportJob`, `GenerateCustomExportJob`, and `ProcessRecurringExpenseOccurrenceJob` pass explicit `tenant_id`/`store_id` payloads and validate ownership before mutating records. `ExpenseRepository::storeGeneratedExpense()` explicitly resolves settings for `$tenantId` without relying on `Auth::user()`.

---

## 2. P0-2 — IDOR & Unauthenticated Upgrade Routes (`CONFIRMED_UNRESOLVED`)

### 2.1 Unauthenticated Upgrade Endpoints
- `routes/web.php:94` executes `include 'upgrade.php';`.
- `routes/upgrade.php:6–30` registers `GET /upgrade-to-v1-2-0` and `GET /upgrade/database` outside any `auth` or `role:superadmin` middleware, calling `Artisan::call('migrate', ['--force' => true])` when `config('app.upgrade_mode')` is truthy and leaking configuration guidance when false.

### 2.2 `CouponCodeAPIController` Query-Builder Bypass
- `app/Http/Controllers/API/CouponCodeAPIController.php:71–78` (`update()`):
  ```php
  $input = Arr::except($request->all(), 'products');
  $this->couponCodeRepository->where('id', $couponCode->id)->update($input);
  ```
  Even though `CouponCode` omits `'tenant_id'` from `$fillable`, calling query-builder `where(...)->update($input)` bypasses Eloquent mass-assignment guards completely, permitting arbitrary modification of `tenant_id`, `how_many_time_used`, `archived_at`, etc.

### 2.3 `UniversalReportService` & `DocumentDataService`
- `app/Services/Documents/DocumentDataService.php:101–125` already implements `resolveStoreMetaForReport(User $user, ?int $storeId)` (`private`), which enforces `(string) $store->tenant_id === (string) $user->tenant_id` for non-superadmin users.
- However, `app/Services/Reporting/UniversalReportService.php:217–222` calls `$this->documentDataService->resolveStoreMeta($user->hasRole('superadmin') ? '' : (string) ($user->tenant_id ?? ''), $storeId)` directly with unvalidated `$params['store_id']` (accepted by `UniversalReportController::validateReportRequest()` at line 133).
- Additionally, `UniversalReportService::queryAuthoritativeRows()` (line 253) sets `$tenantId = (string) ($user->tenant_id ?? '')`, causing Super Admin previews/exports to query `where('tenant_id', '')` and return empty datasets even when a valid `store_id` is supplied.

---

## 3. P0-3 — Settings, Secrets & Authentication (`CONFIRMED_UNRESOLVED`)

### 3.1 File Upload Path Injection (`SettingAPIController` & `SadminSettingAPIController`)
- `SettingAPIController::update()` (`app/Http/Controllers/API/SettingAPIController.php:111–125`) validates `store_logo` only inside `if ($request->hasFile('store_logo'))`, then passes `$request->all()` to `SettingRepository::updateSettings()` (`lines 59–78`), which runs `ImageProcessingService::attachToMediaCollection()` if `!empty($input['store_logo'])`.
- `ImageProcessingService::process()` (`app/Services/Media/ImageProcessingService.php:73–77`) accepts `string|UploadedFile`, checking `is_file($sourcePath)` and `is_readable($sourcePath)`—allowing JSON string local paths to be copied into tenant media.
- `SadminSettingAPIController::update()` (`line 64`) passes `$request->all()` without any `UploadedFile` validation for `app_logo`/`app_favicon`.

### 3.2 Secret Masking & `.env` Newline Injection
- `SadminSettingAPIController::getPaymentSettings()` (`lines 125–146`) masks gateway/webhook secrets using `*_configured` flags.
- Conversely, `SadminSettingAPIController::getMailSettings()` (`lines 189–194`) via `SadminSettingRepository::getEnvData()` (`lines 138–158`) returns `MAIL_PASSWORD` in **plaintext**.
- `app/DotenvEditor.php:382–395` writes `$key . '=' . $value` to `.env` without rejecting `\r`, `\n`, or `\0`, enabling arbitrary `.env` line injection on `updateMailEnvSetting()` or any future `DotenvEditor` caller.

### 3.3 Auth Token Revocation, Sessions & Rate Limiting
- `UserAuthorizationService::revokeUserSessionsAndTokens(User $user)` (`lines 373–380`) deletes `$user->tokens()` and DB `sessions` rows.
- **Unresolved Gaps:**
  1. `AuthController::resetPassword()` (`lines 425–455`), `UserAPIController::changePassword()` (`lines 286–299`), `UserAPIController::changeUserPassword()` (`lines 302–329`), and `UserAPIController::update()` (when lowering roles or removing stores) do **not** call `revokeUserSessionsAndTokens()`.
  2. `config/session.php:21` defaults `SESSION_DRIVER=file`, so `DB::table('sessions')->where('user_id', ...)->delete()` does not invalidate cookie-based stateful SPA sessions.
  3. `routes/api.php:881–900` lacks dedicated low-threshold throttling on `POST /api/login`, `POST /api/reset-password`, and `POST /api/validate-auth-token` (falls back to global `api` rate of `150/min`).
  4. `AuthController::sendPasswordResetLinkEmail()` (`line 377`) reveals account existence (`user_not_found`); `config/sanctum.php:49` sets `SANCTUM_TTL` default to `5000` minutes (~83.3 hours); `config/cors.php:23` sets `'allowed_origins' => ['*']`.

---

## 4. P0-4 — Financial Integrity & Lifecycle Immutability (`CONFIRMED_UNRESOLVED`)

| Repository / Controller | `lifecycle_state` Immutability Guard | Audit / Reversal Row Preservation | Payment Idempotency & Closed-Shift Guard |
|---|---|---|---|
| `SaleRepository::updateSale()` | **Yes** (`L1152` blocks `voided`/`reversed`) | **Partial — Broken for Payments:** `updateSaleCalculation()` (`L1441`) calls `SalesPayment::whereSaleId($sale->id)->delete()`; `applySalePaymentDetails()` (`L920`) calls `whereNotIn('id', $persistedIds)->delete()`, which hard-deletes historical reversed/reversal `SalesPayment` rows. Also swallows `LifecycleAuditService::record()` exceptions (`L1299–1314`). | **Yes** for `updateSale()` (`assertSalePaymentsNotLockedByClosedShift()`, `L1012`). |
| `SalesPaymentRepository::storeSalePayment()` | **Yes** (`L73` blocks `voided`/`reversed` sale) | Preserves rows | **MISSING:** No `Idempotency-Key` check and no closed-shift / closed-register guard (unlike `updateSalePayment()` at `L259–400` which has both). |
| `SalesPaymentRepository::updateSalePayment()` | **Yes** (`L341–351`) | Preserves rows | **Yes** (`Idempotency-Key` + closed-shift/register locks). |
| `PurchaseRepository::updatePurchase()` | **Yes** (`L277` blocks `voided`/`reversed`) | Preserves ledger | N/A |
| `SaleReturnRepository::updateSaleReturn()` | **MISSING** (`L744+`) | Stock/FIFO reversal works on active updates, but reversed/voided return can be mutated | Missing closed-shift guard on return edit |
| `PurchaseReturnRepository::updatePurchaseReturn()` | **MISSING** (`L832+`) | Missing reversed/voided state lock | N/A |
| `AdjustmentRepository::updateAdjustment()` | **MISSING** (`L229+`) | Missing reversed/voided state lock | N/A |
| `TransferRepository::updateTransfer()` | **MISSING** (`L310+`) | Missing reversed/voided state lock | N/A |
| `ExpenseAPIController::update()` | **MISSING** (`L111+`) | Missing reversed/voided state lock | N/A |

- **Additional Lifecycle Governance Risk (F-19):** `ApprovalWorkflowService::requiresApproval()` (`app/Services/Lifecycle/ApprovalWorkflowService.php:27`) exempts `Role::ADMIN` alongside `Role::SUPER_ADMIN`. Because delegated branch admins can hold `Role::ADMIN`, they bypass maker-checker approvals and closed-register reversal checks.

---

## 5. P0-5 — Error Handling & Search Escaping (`CONFIRMED_UNRESOLVED`)

- **`app/Exceptions/Handler.php:108–127`:** Unhandled exceptions on JSON/XHR requests fall into `return Response::json(['success' => false, 'message' => $message], 422);`. This:
  1. Converts `500` server errors, `503` maintenance/restore quiescence responses (`HttpExceptionInterface`), `410` gone responses, and `405` method errors into `422`.
  2. Exposes raw SQL / filesystem / exception messages in production (`APP_DEBUG=false`).
- **Unescaped `LIKE` Wildcards:** Confirmed unescaped `%{$search}%` interpolation in:
  1. `app/Services/Reporting/SalesReportQueryService.php:28–37`
  2. `app/Http/Controllers/API/ReportAPIController.php:421–468`
  3. `app/Http/Controllers/API/PurchaseAPIController.php:50–72`
  4. `app/Http/Controllers/API/ExpenseAPIController.php:56–68`
  5. `app/Services/Reporting/UniversalReportService.php:260–262`

---

## 6. P0 Implementation Blockers & Required Sequence

1. **P0-4 Closed-Shift & Payment Reversal Dependencies:** Cash Drawer migrations (`2026_12_25_100001–100005`) and Lifecycle Governance migrations (`2026_12_24_000001–000005`) are required on any target environment before testing/deploying `SalesPayment` closed-shift & `lifecycle_state` invariants (already migrated in local Docker dev per `STOCKMATE_LOCAL_CASH_DRAWER_MIGRATION_EXECUTION_REPORT.md`, still uncommitted in Git and unmigrated in production).
2. **Working Tree Overlap:** P0-4 edits touch `SaleRepository.php`, `SaleReturnRepository.php`, `SalesPaymentRepository.php`, `ExpenseAPIController.php`, and `ApprovalWorkflowService.php` — all currently modified in the uncommitted Cash Drawer / Lifecycle / Recurring Expenses workstreams. **Do not apply P0 fixes until uncommitted workstreams are either cleanly committed/separated or explicitly merged in-place without losing pending diffs.**
3. **Frontend Error Handling Impact for P0-5:** Changing `Handler::render()` from `422` to `500` for unexpected exceptions must be checked against frontend Axios interceptors (`resources/pos/src/config/apiConfig.js`) so error toasts handle `500` cleanly.
