# Document 5 — Security & Tenant Isolation Report

**Standards Reference Framework:** Evaluated against applicable principles of OWASP ASVS, OWASP Top 10, OWASP API Security Top 10, OWASP Authentication/Multi-Tenant Guidance, and NIST CSF 2.0 / Access Control principles. *(Note: This audit is not a formal compliance certification.)*

---

## 1. Tenant Isolation Risk Matrix

| Boundary / Layer | Isolation Mechanism | Current Status | Risk Level | Evidence & Gap Details |
|---|---|---|---|---|
| **Eloquent Row Scoping (`Multitenantable`)** | `addGlobalScope('tenant')` + `saving` hook | **Partial / Vulnerable to Mass Assignment** | **Critical** | `Multitenantable::saving` (`app/Traits/Multitenantable.php:17-21`) sets `tenant_id` *only if empty*. 40+ models list `tenant_id` in `$fillable` while 8+ controllers pass `$request->all()` directly. |
| **Child Models (`VariationType`)** | Parent FK ownership | **Vulnerable** | **Critical** | `VariationRepository::update()` (`lines 76-91`) updates/deletes `VariationType` by `$type['id']` without verifying `variation_id === $variation->id`. |
| **Store Branding / Reports** | `DocumentDataService::resolveStoreMetaForReport()` | **Bypassed in `UniversalReportService`** | **High** | `UniversalReportService::buildDataset()` (`lines 217-222`) passes unvalidated `$params['store_id']` to `resolveStoreMeta()`, exposing foreign `Store` PII/tax IDs/logos. |
| **Store Context Switching** | `users.tenant_id` vs `Session('active_store')` | **Inconsistent** | **Medium** | `StoreAPIController::show()` writes `Session::put('active_store')`, `changeStore()` updates `users.tenant_id` without clearing session; `StoreBackupController` prioritizes session over DB `tenant_id`. |
| **Public File Storage** | `public/uploads/*` vs `local_protected` | **Collision on Public Barcodes** | **Medium** | `SaleRepository` (`lines 1481, 1498`) writes `sales/barcode-{reference_code}.png` on public disk without tenant path prefix; matching reference codes overwrite across tenants. |
| **Private Exports & Backups** | `ProtectedExportService` + `SecureFileController` | **Strong** | **Low** | Tenant-prefixed `local_protected/{tenant_id}/...`, iterative URL-decode path traversal guard, `realpath()` containment, `nosniff`, allowlisted extensions. |
| **Cache Keys & Distributed Locks** | Explicit tenant/store prefixes | **Strong (Single-Node)** | **Low** | `profit_cache_ver:{tenantId}`, `SaleIdempotencyService`, `CashDrawerShiftService`, `store_form_config_{storeId}` are tenant/store-scoped. Note: Stancl `CacheTenancyBootstrapper` does not run on API routes. |
| **Background Queue Jobs** | Explicit payload `tenant_id`/`store_id`/`user_id` | **Strong** | **Low** | `ProcessProductImportJob`, `GenerateCustomExportJob`, `ProcessImportJob`, `ProcessRecurringExpenseOccurrenceJob` validate tenant/store ownership inside job execution. |
| **Unscoped Read Endpoints** | Manual scoping checks | **Minor Info/Validation Gaps** | **Low** | `ReportAPIController::getCustomerPaymentsReport($id)` and `stockAlerts($warehouseId)` return 200 empty arrays instead of 403/404 for foreign IDs; `CustomReportAPIController::deleteSchedule($id)` lacks creator/admin check within store. |

---

## 2. Vulnerability Findings (Detailed)

### SEC-01 [CRITICAL] — Cross-Tenant `tenant_id` Mass-Assignment Injection
- **Affected Files & Routes:** `app/Traits/Multitenantable.php:17-21`; `UnitAPIController.php:52-71` (`POST/PUT /api/units`), `BaseUnitAPIController.php:49-76`, `BrandAPIController.php:60,77`, `ProductCategoryAPIController.php:91,106`, `ExpenseCategoryAPIController.php:48-67`, `TaxesAPIController.php:68`, `PaymentMethodAPIController.php:51`, `VariationAPIController.php:45` + corresponding `$fillable` arrays.
- **Exploitability:** Trivial. Authenticated tenant user sends `"tenant_id": "<victim_tenant_uuid>"` in JSON payload.
- **Impact:** Cross-tenant record injection or hijacking records out of caller's tenant.
- **Mitigation:** Remove `tenant_id` from `$fillable` across tenant-owned models; replace `$request->all()` with `$request->validated()`/`$request->only(...)`; in `Multitenantable::saving`, unconditionally force `tenant_id = Auth::user()->tenant_id` for non-superadmin HTTP requests.

### SEC-02 [CRITICAL] — Cross-Tenant `VariationType` Modification & Deletion IDOR
- **Affected Files & Routes:** `app/Repositories/VariationRepository.php:73-96` (`PUT /api/variations/{variation}`).
- **Exploitability:** Trivial. User with `edit_variations` sends foreign `variation_types[].id` or `deleted_variation_types[].id` while updating their own variation.
- **Impact:** Unauthorized modification or deletion of another tenant's product variation types.
- **Mitigation:** Scope every query in `VariationRepository::update()` with `->where('variation_id', $variation->id)`.

### SEC-03 [HIGH] — Unauthenticated Database Migration Routes (`routes/upgrade.php`)
- **Affected Files & Routes:** `routes/upgrade.php:6-30`, included in `routes/web.php:94` (`GET /upgrade-to-v1-2-0`, `GET /upgrade/database`).
- **Exploitability:** Trivial whenever `UPGRADE_MODE=true`; leaks env flag state when `false`.
- **Impact:** Unauthenticated schema migration trigger / operational disclosure.
- **Mitigation:** Remove `routes/upgrade.php` entirely and execute migrations solely via CLI (`php artisan migrate`).

### SEC-04 [HIGH] — Query-Builder Mass-Assignment Bypass in `CouponCodeAPIController::update()`
- **Affected Files & Routes:** `app/Http/Controllers/API/CouponCodeAPIController.php:71-78` (`PUT/PATCH /api/coupon-codes/{coupon_code}`).
- **Exploitability:** Easy. `->where('id', $couponCode->id)->update(Arr::except($request->all(), 'products'))` bypasses `$fillable`.
- **Impact:** Arbitrary column tampering (`tenant_id`, `how_many_time_used`, `archived_at`, etc.).
- **Mitigation:** Validate explicitly (`$request->validated()`) and call `$couponCode->update($input)`.

### SEC-05 [HIGH] — Cross-Tenant Store Profile & Tax ID IDOR in `UniversalReportService`
- **Affected Files & Routes:** `app/Http/Controllers/API/UniversalReportController.php:17-42,118-137` (`POST /api/reports/preview`, `/export`), `app/Services/Reporting/UniversalReportService.php:217-222`, `app/Services/Documents/DocumentDataService.php:101-125`.
- **Exploitability:** Easy. Caller with report permission passes foreign `store_id` in request body.
- **Impact:** Exfiltrates any tenant's store name, address, phone, email, BIN/VAT/TIN, registration number, and logo.
- **Mitigation:** Call `DocumentDataService::resolveStoreMetaForReport($user, $storeId)` and validate `warehouse_id` store membership.

### SEC-06 [MEDIUM] — Local Image Path Injection via String `store_logo` / `app_logo` / `app_favicon`
- **Affected Files & Routes:** `app/Http/Controllers/API/SettingAPIController.php:111-125`, `app/Repositories/SettingRepository.php:60-78`, `app/Http/Controllers/Sadmin/SadminSettingAPIController.php:62-69`, `app/Repositories/SadminSettingRepository.php:52-88`, `app/Services/Media/ImageProcessingService.php:73-77`.
- **Exploitability:** Moderate. Sending JSON string path bypasses `if ($request->hasFile(...))` validation; `ImageProcessingService` accepts string file paths.
- **Impact:** Copies readable local server raster images across tenants into caller's media library (`click_audio` string causes unhandled 500/422).
- **Mitigation:** Enforce `$value instanceof UploadedFile` before image/audio processing and validate unconditionally (`nullable|file|...`).

### SEC-07 [MEDIUM] — Plaintext `MAIL_PASSWORD` Exposure & `.env` Newline Injection
- **Affected Files & Routes:** `app/Http/Controllers/Sadmin/SadminSettingAPIController.php:189-214`, `app/Repositories/SadminSettingRepository.php:129-185`, `app/DotenvEditor.php:379-428` (`GET /api/sadmin/mail-settings`, `POST /api/sadmin/mail-settings/update`, `POST /api/sadmin/payment-settings`).
- **Exploitability:** Requires compromised Super Admin session or over-privileged admin.
- **Impact:** Exposes SMTP password in GET response; `\r`/`\n` in values can inject arbitrary `.env` directives (`APP_DEBUG=true`, `UPGRADE_MODE=true`).
- **Mitigation:** Redact `mail_password` in GET response (consistent with `getPaymentSettings()`), and reject `\r`, `\n`, `\0` inside `DotenvEditor`.

### SEC-08 [MEDIUM] — Authentication, Token Lifecycle & Rate-Limiting Weaknesses
- **Affected Files & Routes:** `app/Http/Controllers/API/AuthController.php:375-455`, `UserAPIController.php:129-192,286-328`, `UserRepository.php:319-344`, `UserAuthorizationService.php:373-380`, `routes/api.php:719-731`, `config/sanctum.php:49`, `config/session.php:21`, `config/cors.php:19-31`.
- **Findings:**
  1. Password resets (`resetPassword`, `changePassword`, `changeUserPassword`) and user role/store downgrades (`UserAPIController::update`) do not call `revokeUserSessionsAndTokens()`.
  2. `revokeUserSessionsAndTokens()` cannot invalidate active cookie sessions when `SESSION_DRIVER=file` (default).
  3. `POST /api/login`, `POST /api/reset-password`, `POST /api/validate-auth-token` allow `150/min` instead of strict auth throttling (`5-10/min`).
  4. `SANCTUM_TTL` defaults to `5000` min (~83h), `config/cors.php` uses `allowed_origins => ['*']`, and `sendPasswordResetLinkEmail()` reveals account existence (`user_not_found`).
  5. No Multi-Factor Authentication (MFA) or device/session management UI exists.

### SEC-09 [MEDIUM] — Payment Webhook Dispute Fencing Gap & Inactive Plan Checkout
- **Affected Files:** `app/Http/Controllers/PaymentWebhookController.php:525-811`, `StripePaymentController.php`, `PaypalPaymentController.php`, `RazorpayPaymentController.php`, `PaystackPaymentController.php`.
- **Mitigation:** Add `$this->assertWebhookOwnership($webhookEvent, $token)` to Paystack, Razorpay, and PayPal dispute handlers; check `$plan->is_active` in all 4 `generateSession()` controllers.

### SEC-10 [LOW] — Error Status Coercion, Exception Message Leakage & Unescaped `LIKE`
- **Affected Files:** `app/Exceptions/Handler.php:108-127` (returns HTTP `422` and `$exception->getMessage()` for all unhandled JSON exceptions, masking `500`/`410`/`503` and leaking SQL/path details); unescaped `LIKE` wildcards (`%`, `_`) in `SalesReportQueryService`, `PaymentReportQueryService`, `PurchaseAPIController::index`, `ExpenseAPIController::index`, `UniversalReportService`; plaintext tenant secrets (`stripe_secret`, `smtp_password`, `twillo_token`) in `settings` table (unlike `SadminSetting` encryption).
- **Verified Clean:** No raw SQL injection (`whereRaw`/`orderByRaw` use bindings or strict allowlists); XSS protected by React JSX escaping + `UniversalReportDataSheet::neutralizeFormula()` for CSV/XLSX; CSRF protected via Sanctum stateful domain checks + Bearer tokens.
