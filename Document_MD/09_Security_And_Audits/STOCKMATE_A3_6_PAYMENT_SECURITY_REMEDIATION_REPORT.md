# StockMate — Phase A3.6: Payment Security Targeted Remediation Report

- **Project:** `/Users/macminim4/Projects/digital-inventory-with-pos`
- **Date:** 2026-11-24
- **Mode:** Local Development Only (no production access, no `.env` changes, no real/sandbox payments, no commits/pushes/deployments)
- **Final Verdict:** **PARTIAL** *(Local A3.6 Remediation & Automated Verification: **PASS** — 82/82 tests passing in isolated disposable MySQL DB; Production Live-Payment Readiness: **PARTIAL** pending real sandbox verification and production webhook credential provisioning.)*

---

## 1. Executive Summary

Phase A3.6 resolved all six findings (**V-01** through **V-06**) identified in `STOCKMATE_A3_5_INDEPENDENT_PAYMENT_SECURITY_AUDIT.md`, preserving all prior A1, A2, A3, A3.2, and A3.4 security controls. All migration reversibility checks and all **82/82 PHPUnit tests** were executed strictly inside an isolated disposable MySQL database (`stockmate_test_isolated`), leaving the persistent local MySQL database (`digital_inventory_pos`) completely untouched.

---

## 2. V-01 Through V-06 Status

| Finding | Severity | Status | Summary of Remediation |
| :---: | :---: | :---: | :--- |
| **V-01** | High | **Fixed & Verified (Local)** | Added lease-based crash recovery (`processing_started_at`, `locked_until`, 180s default), atomic `lockForUpdate()` stale-lease reclaim, and unique `processing_token` fencing so stale workers cannot overwrite newer workers' states. |
| **V-02** | High | **Fixed & Verified (Local)** | Added `payment_intent_data.metadata` (`intent_ref`, `user_id`, `plan_id`) in `StripePaymentController::generateSession()`, persisted nullable `provider_payment_intent_id` (`pi_*`) on `transactions` and `payment_intents` (preserving historical `cs_*` in `transactions.transaction_id`), and added trusted Stripe correlation (`pi_*` → `intent_ref` → legacy `cs_*`) with ambiguity/mismatch rejection. |
| **V-03** | Medium | **Fixed & Verified (Local)** | Refactored `charge.refunded` to iterate every individual refund in `refunds.data` (deduplicated by refund ID, skipping `failed`/`canceled`), added `refund.created` / `charge.refund.updated` handlers, logged `has_more=true` for reconciliation, and eliminated treating cumulative `amount_refunded` as a delta. |
| **V-04** | Medium | **Fixed & Verified (Local)** | Added configurable `max_attempts` (`10` default), `STATUS_DEAD_LETTER` + `dead_lettered_at`, permanent (`UnprocessableEntityHttpException` → `422 dead_letter`) vs. transient (`500 retryable_error`) error distinction, preserved dead-letter records, and safe structured logging without secrets/PII. |
| **V-05** | Low | **Fixed & Verified (Local)** | Updated `API\SettingAPIController::update()` and `SettingRepository::updateSettings()` so submitted tenant secrets (`stripe_secret`, `twillo_token`, `smtp_password`, and any platform secret keys) are never echoed in HTTP responses and blank/`********` submissions preserve existing tenant secrets. |
| **V-06** | Low | **Fixed & Verified (Local)** | Removed all DB state mutations from unauthenticated GET `/stripe/failed`, `/paypal/failed`, and `/razorpay/failed` routes; failure redirects are now strictly read-only. |

---

## 3. Exact Files Created & Modified (Phase A3.6)

### Created Files
- `database/migrations/2026_11_24_150000_add_webhook_lease_and_stripe_pi_correlation.php`
- `tests/Feature/PaymentRemediationA36Test.php`
- `STOCKMATE_A3_6_PAYMENT_SECURITY_REMEDIATION_REPORT.md`

### Modified Files
- `config/payment.php` — Added `webhook.lease_seconds` (180) and `webhook.max_attempts` (10)
- `app/Models/PaymentWebhookEvent.php` — Added `STATUS_DEAD_LETTER`, lease/fencing fields & `hasActiveLease()` / `isLeaseExpired()` helpers
- `app/Models/PaymentIntent.php` — Added `provider_payment_intent_id` to `$fillable`
- `app/Models/Transaction.php` — Added `provider_payment_intent_id` to `$fillable`
- `app/Services/PaymentIntentService.php` — Persists optional `provider_payment_intent_id` (`pi_*`) on `Transaction` & `PaymentIntent` without altering `transactions.transaction_id`
- `app/Services/PaymentLifecycleService.php` — Added `resolveStripeTransaction()` (PI ID → `intent_ref` → legacy `cs_*` with ambiguity/mismatch rejection)
- `app/Http/Controllers/StripePaymentController.php` — Added `payment_intent_data.metadata`, passed `payment_intent` ID into `settleIntent()`, made `paymentFailed()` read-only
- `app/Http/Controllers/PaypalPaymentController.php` — Made `paymentFailed()` read-only
- `app/Http/Controllers/RazorpayPaymentController.php` — Made `paymentFailed()` read-only
- `app/Http/Controllers/PaymentWebhookController.php` — Implemented V-01 lease/fencing, V-02 Stripe PI correlation, V-03 multi-refund + `refund.created`, V-04 attempt cap & dead-letter policy
- `app/Http/Controllers/API/SettingAPIController.php` — Stripped/masked secrets from `update()` response with `*_configured` indicators
- `app/Repositories/SettingRepository.php` — Preserved blank/masked tenant secrets and returned only allowlisted non-secret fields
- `tests/Feature/PaymentRemediationA34Test.php` — Updated 3 assertions to match upgraded V-01 (`in_flight`), V-04 (`500 retryable_error`), and V-06 (read-only `/razorpay/failed`) contracts

---

## 4. Database Schema Changes

Migration `2026_11_24_150000_add_webhook_lease_and_stripe_pi_correlation.php`:
- `payment_webhook_events`: added nullable `processing_started_at`, `locked_until`, `processing_token` (64), `dead_lettered_at`, and index `pwe_status_locked_until_index (status, locked_until)`.
- `payment_intents`: added nullable `provider_payment_intent_id` (191) and `UNIQUE(gateway, provider_payment_intent_id)`.
- `transactions`: added nullable `provider_payment_intent_id` (191) and `UNIQUE(type, provider_payment_intent_id)`.
- All historical rows remain untouched (`NULL` permitted by MySQL unique indexes).

---

## 5. Lease & Stale Recovery Design (V-01)

- External signature verification runs **before** any DB transaction or lock.
- `beginWebhookProcessing()` locks `(provider, event_id)` with `lockForUpdate()` in a short transaction:
  - `processed` → returns `200 {"status": "duplicate_ignored"}`.
  - `dead_letter` → returns `422 {"status": "dead_letter"}`.
  - `processing` with `now < locked_until` → returns `200 {"status": "in_flight"}` (no duplicate worker launched).
  - `processing` with `now >= locked_until` (crashed worker) OR `failed` / `received`:
    - If `attempts >= max_attempts` → transitions to `dead_letter`, logs `Log::error`, returns `422`.
    - Otherwise atomically increments `attempts`, sets new `processing_started_at`, `locked_until = now + 180s`, and fresh 48-hex `processing_token`, then commits before executing settlement.

---

## 6. Concurrency & Fencing Behavior (V-01)

- Both `markWebhookProcessed()` and `markWebhookFailed()` execute conditional updates:
  `WHERE id = ? AND status = 'processing' AND processing_token = ?`
- If Worker A pauses, its lease expires, Worker B reclaims the event with a new `processing_token` and settles it, and Worker A later resumes, Worker A's update matches `0` rows (`stale_ignored`) and cannot overwrite Worker B's state.
- Payment settlement remains idempotent via `PaymentIntentService` and DB unique indexes.

---

## 7. Stripe Correlation Design (V-02)

1. `StripePaymentController::generateSession()` attaches `payment_intent_data.metadata` (`intent_ref`, `user_id`, `plan_id`) so Stripe propagates `intent_ref` onto the underlying `PaymentIntent`, `Charge`, and `Dispute`.
2. `StripePaymentController::paymentSuccess()` and `PaymentWebhookController::handleStripe()` persist Stripe's `payment_intent` ID (`pi_*`) into `transactions.provider_payment_intent_id` and `payment_intents.provider_payment_intent_id` while preserving `transactions.transaction_id = cs_*`.
3. `PaymentLifecycleService::resolveStripeTransaction()` resolves refunds/disputes in order: (1) `provider_payment_intent_id`, (2) verified `payment_intents.reference = intent_ref`, (3) historical `transactions.transaction_id = cs_*`, rejecting ambiguous/mismatched combinations.

---

## 8. Multiple-Refund Handling (V-03)

- `charge.refunded` iterates **every** entry in `refunds.data` (deduplicating each by `refund.id`), skipping `failed`/`canceled` refunds, validating positive integer minor-unit amounts and currencies, and recording each via `PaymentLifecycleService::recordRefund()` against the captured-amount ceiling.
- Never treats cumulative `amount_refunded` as a new delta; missing `refunds.data` fails safely into `dead_letter` for reconciliation.
- Logs a structured warning when `refunds.has_more === true` (no external API calls made).
- Also supports single-refund events `refund.created` and `charge.refund.updated`.

---

## 9. Attempt Cap & Dead-Letter Behavior (V-04)

- Configurable via `config('payment.webhook.max_attempts', 10)`.
- **Transient failures** (DB/runtime exceptions with `attempts < max_attempts`) → `STATUS_FAILED`, clears lease/token, returns `500 {"status": "retryable_error"}` so provider retries.
- **Permanent failures** (`UnprocessableEntityHttpException` or `attempts >= max_attempts`) → `STATUS_DEAD_LETTER` + `dead_lettered_at`, preserves `last_error`, logs structured `Log::error` with provider/event IDs only (zero secrets/PII), returns `422 {"status": "dead_letter"}`.
- Dead-letter records are never auto-deleted; no public retry endpoint exists.

---

## 10. Tenant Settings Secret Protection (V-05)

- `API\SettingAPIController::update()` strips all credential-like keys (`stripe_secret`, `stripe_webhook_secret`, `paypal_secret`, `paypal_webhook_id`, `razorpay_secret`, `razorpay_webhook_secret`, `paystack_secret`, `twillo_token`, `smtp_password`), returning `*_configured` indicators only.
- `SettingRepository::updateSettings()` skips blank/`'********'` tenant secret submissions to preserve existing values and returns `Arr::except($settingInputArray, $tenantSecretKeys)` (never raw `$input`).

---

## 11. Failed Checkout Route Behavior (V-06)

- `StripePaymentController::paymentFailed()`, `PaypalPaymentController::paymentFailed()`, and `RazorpayPaymentController::paymentFailed()` are strictly read-only informational redirects to `/app/user/payment-failed?status=false` and never mutate `PaymentIntent` or `Subscription` rows.

---

## 12. Tests Added & Execution Results (Isolated Disposable MySQL DB)

All tests executed strictly against disposable database `stockmate_test_isolated` (cloned from `digital_inventory_pos`, migrated, tested, and dropped cleanly; persistent `digital_inventory_pos` was **never written to**):

- **Focused A3.6 Suite (`PaymentRemediationA36Test`):** **4/4 PASS (0.33s)**
  - `✓ v01 and v04 lease stale recovery fencing token and dead letter`
  - `✓ v02 and v03 stripe pi correlation and multiple refunds without double counting`
  - `✓ v05 tenant settings update never echoes secrets and preserves non secrets`
  - `✓ v06 public failed routes are read only and never mutate intents`
- **Full Regression Suite (`php artisan test` on `stockmate_test_isolated`):** **82/82 PASS (3.97s)**
  - A1 (`CustomSearchFilterIsolationTest` — 5/5), A2 (`CrossTenantChildIdorTest` — 5/5), A3 (`SubscriptionAndPaymentSecurityTest` — 9/9), A3.2 (`PaymentGatewayHardeningTest` — 8/8), A3.4 (`PaymentRemediationA34Test` — 5/5), A3.6 (`PaymentRemediationA36Test` — 4/4), and all 46 pre-existing tests.

---

## 13. Migration Safety Results

- Executed strictly against disposable `stockmate_test_isolated`:
  - `php artisan migrate --force` → `2026_11_24_150000_add_webhook_lease_and_stripe_pi_correlation` (`60ms DONE`)
  - `php artisan migrate:rollback --step=1 --force` (`57ms DONE`)
  - `php artisan migrate --force` (`62ms DONE`)
- Persistent `digital_inventory_pos` database was **not** migrated or rolled back.

---

## 14. PHP Lint & Frontend Build Results

- **PHP Syntax Lint (`php -l`):** **15/15** modified & created PHP files passed with `0` errors.
- **Frontend Build:** Not required in A3.6 (`0` frontend files modified in A3.6; prior A3.4 production bundle remains intact).

---

## 15. Remaining Risks & Verification Separation

- **Source-Code Implemented & Verified:** V-01 through V-06 complete.
- **Automated Test Verification (Isolated Disposable MySQL):** 82/82 PASS.
- **Mocked Provider Verification:** Stripe Checkout/Webhooks, PayPal, Razorpay, and Paystack SDK boundaries verified via mocks + real cryptographic HMACs (Stripe/Razorpay/Paystack).
- **Real Sandbox Verification:** **NOT PERFORMED** (strictly prohibited in this phase). Required for all enabled gateways before live traffic.
- **Dual-Connection Parallel Concurrency Stress Test:** **NOT PERFORMED** (fencing token & unique collision recovery verified deterministically in single-process PHPUnit).
- **Production Verification:** **NOT PERFORMED** (zero production access).
- **Business Policy Pending:** Refund/dispute subscription revocation policy (`requires_admin_review = true`, no auto-revocation currently).

---

## 16. Git Status & Safety Confirmation

- `.env` untouched (`git status --short .env` empty).
- Zero commits, zero pushes, zero deployments, zero production access, zero real/sandbox payments.
- All pre-existing uncommitted A1/A2/A3/A3.2/A3.4 and UI fixes preserved intact.

---

## 17. Final Verdict

### **Verdict: PARTIAL**

- **Local A3.6 Targeted Remediation (V-01 through V-06):** **PASS** (all 6 findings fixed, reversible migration verified, 82/82 tests passing in isolated disposable DB).
- **Production Live-Payment Readiness:** **PARTIAL** — do not enable live payments until real sandbox checkout + webhook tests are executed for each enabled gateway, production webhook secrets are provisioned, and refund/dispute revocation policy is approved.
