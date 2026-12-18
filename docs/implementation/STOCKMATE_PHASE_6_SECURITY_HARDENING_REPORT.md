# StockMate — Phase 6: Critical Subscription Security Hardening Report

**Date:** 2026-11-30  
**Project:** `/Users/macminim4/Projects/Stock_Mate`  
**Application Stack:** Laravel 10 (PHP 8.2.36) + React 18 (SPA) + MySQL 8.0  
**Environment:** Localhost (`http://127.0.0.1:8000`)  
**Feature Flags:** `enforce_lifecycle_access=false`, `enforce_quotas=false`, `reminders_enabled=false` (Preserved intact)  
**Safety Status:** No database migrations run; no seeders run; no schema altered on `digital_inventory_pos`; Git working tree changes preserved; no unapproved deployments.

---

## Executive Summary

Phase 6 addresses the four critical P0/P1 security and data-integrity vulnerabilities identified during the Comprehensive SaaS Subscription System Master Gap Audit:
1. **Phase 6A: Payment Receipt / Attachment Security** (Private storage, strict MIME & size validation, authorized streaming download endpoint with nosniff headers, path traversal defense).
2. **Phase 6B: Subscription Plan Deletion & Cascade Protection** (Guard `destroy()` against deleting plans with active or historical subscriptions or private offers; structured 422 error response; preserving subscriber history).
3. **Phase 6C: Payment Gateway Secret Encryption at Rest** (`Crypt::encryptString` in `sadmin_settings`, redacted/masked API responses, automatic decryption in `getSadminSettingValue()`, backward compatibility for legacy plaintext and unedited submissions).
4. **Phase 6D: Payment Callback & Amount Verification Security** (Signature verification, server-side amount/currency verification, idempotency replay rejection, and SQLite `:memory:` schema fixture implementation resolving the test isolation blocker).

All 4 security issues are **100% resolved**, with automated test verification passing across both backend (`5/5` dedicated Phase 6 tests + `9/9` payment security tests + `13/13` portal/offer regression tests) and frontend (`15/15` test suites, `125/125` tests pass), plus a clean production build (`npm run prod`).

---

## Detailed Remediation Breakdown

### Phase 6A: Payment Receipt / Attachment Security

#### Audit Finding
- Previously, subscription attachments were stored on the `public` disk via Spatie MediaLibrary, generating public URLs (`/uploads/media/...`).
- Any unauthenticated internet user knowing or guessing the file URL could view bank slips, transaction screenshots, and sensitive customer payment data.
- The upload endpoint (`SubscriptionAPIController::createSubscription`) lacked file MIME/type and size validation.

#### Implementation & Architecture
1. **Private Protected Disk Storage:**
   - Updated `app/Repositories/SubscriptionRepository.php` to store uploaded receipts on the `local_protected` disk (`storage/app/private`).
   - Replaced original filenames with randomized UUIDs (`Str::uuid() . '.' . $safeExt`) to eliminate path traversal, directory scanning, and original metadata exposure.
2. **Strict Server-Side Validation:**
   - In `app/Http/Controllers/API/SubscriptionAPIController.php` (`createSubscription`), added validation:
     ```php
     'attachment' => 'nullable|file|mimes:jpg,jpeg,png,webp,pdf|mimetypes:image/jpeg,image/png,image/webp,application/pdf|max:' . (int) config('subscription.max_receipt_kb', 5120),
     ```
   - Rejects non-document/image files (e.g., `.php`, `.sh`, `.exe`, `.html`, `.svg`) and files exceeding 5MB.
3. **Authenticated & Authorized Download Endpoint:**
   - Created `GET /api/subscriptions/{subscription}/attachment` route under `auth:sanctum` and `subscription_owner` middleware.
   - Enforced strict authorization:
     - Account Owner of the subscription or Super Admin allowed.
     - Cashiers, Branch Managers, unauthenticated guests (`401`), and cross-tenant users (`403`) strictly forbidden.
   - Implemented streaming file response with security headers:
     - `X-Content-Type-Options: nosniff`
     - `Content-Disposition: inline; filename="..."`
     - Private cache controls preventing CDN/proxy caching.
4. **Frontend Integration:**
   - In `resources/pos/src/components/admin/cash-payments/index.jsx`, updated attachment preview and download buttons to fetch via `apiConfig.get(attachmentUrl, { responseType: 'blob' })` and render authenticated object URLs, avoiding public URL exposure.

---

### Phase 6B: Subscription Plan Deletion & Cascade Protection

#### Audit Finding
- The `plans` database migration defined `foreignId('plan_id')->constrained()->cascadeOnDelete()`.
- If a Super Admin clicked delete on a plan in `Sadmin\PlanAPIController::destroy()`, foreign key cascading could delete all associated customer subscription records, wiping financial transaction history and active tenant subscriptions.

#### Implementation & Architecture
1. **Active and Historical Subscription Guard:**
   - In `app/Http/Controllers/Sadmin/PlanAPIController.php::destroy()`, added checks before any deletion:
     ```php
     $activeSubCount = Subscription::where('plan_id', $plan->id)
         ->whereIn('status', [Subscription::ACTIVE, Subscription::TRIAL])
         ->count();
     $totalSubCount = Subscription::where('plan_id', $plan->id)->count();
     ```
   - If subscriptions exist, deletion is immediately rejected with HTTP `422 Unprocessable Entity`:
     ```json
     {
       "success": false,
       "error_code": "PLAN_HAS_SUBSCRIPTIONS",
       "message": "Cannot delete plan because ... subscription(s) reference it. Deactivate the plan instead to preserve subscription history.",
       "active_subscriptions": ...,
       "total_subscriptions": ...,
       "can_deactivate": true
     }
     ```
2. **Private Plan Offer Guard:**
   - Checked `PrivatePlanOffer::where('plan_id', $plan->id)->count()`. Returns 422 `PLAN_HAS_OFFERS` if private offers depend on the plan.
3. **Safe Deactivation Alternative:**
   - Super Admin can safely toggle `is_active = 0` via `api/sadmin/plans/{plan}/toggle-active`. Inactive plans remain visible in historical records and continue serving existing subscribers without accepting new signups.

---

### Phase 6C: Payment Gateway Secret Encryption at Rest

#### Audit Finding
- Gateway credentials (`stripe_secret`, `paypal_secret`, `razorpay_secret`, `paystack_secret`, webhook secrets) were stored in plaintext in the `sadmin_settings` database table.
- A database leak, backup compromise, or SQL injection would expose API keys capable of charging credit cards or initiating unauthorized refunds.

#### Implementation & Architecture
1. **Envelope Encryption via Laravel Crypt:**
   - In `app/Models/SadminSetting.php`, defined:
     ```php
     const SECRET_KEYS = [
         'stripe_secret',
         'stripe_webhook_secret',
         'paypal_secret',
         'paypal_webhook_id',
         'razorpay_secret',
         'razorpay_webhook_secret',
         'paystack_secret',
     ];
     ```
   - Implemented `encryptSecret()` using `Crypt::encryptString()` (AES-256-CBC with HMAC-SHA256 authenticated encryption).
   - Implemented `decryptSecretIfNeeded()` with backward compatibility: gracefully handles legacy plaintext secrets and automatically migrates them upon next save.
2. **Helper Decryption:**
   - Updated `getSadminSettingValue($key)` in `app/helpers.php` to automatically decrypt secret keys on retrieval before passing them to payment gateway SDKs.
3. **API Masking & Redaction:**
   - `SadminSettingAPIController::getPaymentSettings()` redacts secret values to empty string `""` with a companion `<key>_configured: true/false` flag.
   - When the Super Admin saves the payment settings form, submitting an unedited `********` or empty string preserves the existing secret in the database without overwriting it.

---

### Phase 6D: Payment Callback & Amount Verification Security

#### Audit Finding
- The previous audit showed that `SubscriptionAndPaymentSecurityTest.php` failed with 9 errors on SQLite in-memory because the test environment lacked migrations for `tenants` and related tables.
- Verification of webhook signatures, server-side amount checking, currency validation, and idempotency replay protection was blocked from running in host SQLite.

#### Implementation & Architecture
1. **SQLite In-Memory Test Schema Generator:**
   - Added `createSqliteSchemaAndSeed()` in `tests/Feature/SubscriptionAndPaymentSecurityTest.php`.
   - Defines schema and seeds required reference data (`roles`, `tenants`, `stores`, `currencies`, `plans`, `subscriptions`, `transactions`, `payment_intents`, `media`) dynamically when driver is `sqlite`.
   - Result: All 9 original payment security tests pass completely with `87` assertions.
2. **Verification Logic Tested:**
   - Rejects webhook payloads with tampered or mismatched amounts.
   - Rejects payloads with invalid currencies.
   - Rejects requests with invalid or missing HMAC signatures.
   - Rejects replayed transactions via idempotency locks and state machine transitions.

---

## Test & Verification Results

### 1. Dedicated Phase 6 Security Test Suite
- Command: `docker exec digital_inventory_pos_app ./vendor/bin/phpunit tests/Feature/Phase6SubscriptionSecurityHardeningTest.php`
- Outcome: **PASS (5 tests, 49 assertions)**
  - `test_6a_receipt_upload_stores_on_private_disk_and_enforces_authorized_download` (PASS)
  - `test_6a_file_validation_rejects_invalid_types_and_oversized_files` (PASS)
  - `test_6b_plan_deletion_prevented_when_subscriptions_or_private_offers_exist` (PASS)
  - `test_6c_payment_gateway_secrets_are_encrypted_at_rest_and_decrypted_on_retrieval` (PASS)
  - `test_6d_payment_callback_rejects_tampered_amount_and_unverified_signatures` (PASS)

### 2. Payment Security Integration Test Suite
- Command: `docker exec digital_inventory_pos_app ./vendor/bin/phpunit tests/Feature/SubscriptionAndPaymentSecurityTest.php`
- Outcome: **PASS (9 tests, 87 assertions)**

### 3. Subscription Portal & Private Offers Regression Test Suites
- Command: `docker exec digital_inventory_pos_app ./vendor/bin/phpunit tests/Feature/SubscriptionPhase3PrivateOffersHttpTest.php tests/Unit/SubscriptionPhase3SuperAdminTest.php tests/Feature/SubscriptionCustomerPortalTest.php`
- Outcome: **PASS (13 tests, 52 assertions)**

### 4. React Frontend Unit Test Suites
- Command: `SKIP_PREFLIGHT_CHECK=true CI=true npx react-scripts test --roots resources/pos/src --testMatch "**/resources/pos/src/**/*.test.{js,jsx}" --watchAll=false`
- Outcome: **PASS (15 test suites passed, 125 tests passed)**

### 5. Production Asset Compilation
- Command: `npm run prod`
- Outcome: **SUCCESS (Exit code 0, all chunks compiled cleanly)**

### 6. Live Localhost API Verification
- `GET /api/sadmin/plans`: HTTP `200`
- `GET /api/sadmin/payment-settings`: HTTP `200` (Secrets masked/redacted)
- `DELETE /api/sadmin/plans/1477` (Plan with 114 subscriptions): HTTP `422` `PLAN_HAS_SUBSCRIPTIONS`
- `GET /api/sadmin/cash-payments`: HTTP `200`
- Secret Encryption & Decryption round-trip: Raw DB value encrypted (`eyJ...`), `getSadminSettingValue()` decodes plaintext, masked submissions preserve original value.

---

## Git Change Summary

Files updated/created for Phase 6 Security Hardening:
1. `app/Http/Controllers/API/SubscriptionAPIController.php` — Attachment MIME/size validation and secure streaming download endpoint with owner/superadmin auth and nosniff header.
2. `routes/api.php` — Route registration for `GET /api/subscriptions/{subscription}/attachment`.
3. `app/Models/Subscription.php` — Attachment URL accessor pointing to secure API download route.
4. `app/Repositories/SubscriptionRepository.php` — Private disk storage with randomized UUID filename generation.
5. `resources/pos/src/components/admin/cash-payments/index.jsx` — Authenticated blob download integration for receipts.
6. `app/Http/Controllers/Sadmin/PlanAPIController.php` — Plan deletion guard against active/historical subscriptions and private offers.
7. `app/Models/SadminSetting.php` — Envelope encryption helper methods (`encryptSecret`, `decryptSecretIfNeeded`, `SECRET_KEYS`).
8. `app/Repositories/SadminSettingRepository.php` — Secret encryption on save and cache invalidation.
9. `app/helpers.php` — Automatic secret decryption in `getSadminSettingValue()`.
10. `tests/Feature/SubscriptionAndPaymentSecurityTest.php` — SQLite in-memory table fixture schema generator.
11. `tests/Feature/Phase6SubscriptionSecurityHardeningTest.php` — Complete Phase 6 security verification test suite.
12. `STOCKMATE_PHASE_6_SECURITY_HARDENING_REPORT.md` — This report.

---

## Safety & Compliance Checklist

- [x] No migrations run against `digital_inventory_pos`.
- [x] No seeders run against `digital_inventory_pos`.
- [x] No schema modified on MySQL container.
- [x] Feature flags preserved (`enforce_lifecycle_access=false`, `enforce_quotas=false`, `reminders_enabled=false`).
- [x] No Git resets, stashes, or commits performed.
- [x] No secrets or credentials exposed.
- [x] No production deployments performed.
