# StockMate — Phase A3.5: Independent Payment Security Audit

- **Project:** `/Users/macminim4/Projects/digital-inventory-with-pos`
- **Audit Mode:** Strict Read-Only Independent Source Verification
- **Date:** 2026-11-24
- **Safety Compliance:** Zero application files modified, zero migrations/DB writes executed, zero `.env` or config edits, zero external/sandbox payment calls, zero production access.

---

## A. Executive Summary

- **Overall Verdict:** **PARTIAL**
- **Production Payment Readiness:** **NOT READY FOR LIVE TRAFFIC**
- **Critical / High Remaining Blockers:**
  1. **V-01 (High — F-01 Crash-Recovery Defect):** A PHP process crash while a webhook event is in `status = 'processing'` leaves the event permanently stuck; every subsequent provider retry returns `200 {"status":"duplicate_ignored"}` indefinitely with no lease timeout or stale-event recovery (`app/Http/Controllers/PaymentWebhookController.php:673-678`).
  2. **V-02 (High — F-05 Stripe Real-Payload Correlation Defect):** `StripePaymentController::generateSession()` (`lines 70-99`) does not pass `payment_intent_data.metadata` and `transactions.transaction_id` stores Checkout Session IDs (`cs_*`), whereas real Stripe `charge.refunded` and `charge.dispute.*` webhooks deliver `Charge` (`ch_*`) / `PaymentIntent` (`pi_*`) objects without `metadata.session_id` — causing real Stripe refund/dispute webhooks to fail lookup (`422 Original transaction not found`).
  3. **V-03 (Medium — Operational / Sandbox Verification Gap):** Zero live sandbox transactions and zero dual-connection MySQL concurrency tests have been executed; refund/dispute subscription revocation business policy remains undecided.

---

## B. Finding-by-Finding Results

| Finding | Severity | Result | Source Evidence | Remaining Risk |
| :---: | :---: | :---: | :--- | :--- |
| **F-01** | High | **PARTIALLY FIXED** | `PaymentWebhookController.php:657-728`, `PaymentWebhookEvent.php:12-15` | Transient PHP exceptions are now safely retried (`STATUS_FAILED` → `STATUS_PROCESSING`), and external signature checks run before DB locks. **However**, a hard PHP crash during `STATUS_PROCESSING` leaves the row stuck forever (`200 duplicate_ignored` on all retries) due to no processing lease/timeout or stale-event recovery, and no max-attempts dead-letter cap. |
| **F-02** | High | **VERIFIED FIXED** | `SadminSettingAPIController.php:88-174`, `SadminSettingRepository.php:191-258`, `SettingAPIController.php:35-48`, `SettingRepository.php:68-102` | Platform webhook secrets (`stripe_webhook_secret`, `razorpay_webhook_secret`, `paypal_webhook_id`) and gateway secrets are masked with `*_configured` flags, preserved on blank/`********` saves, restricted to `role:superadmin`, fail closed (`400`) when missing, and cannot be altered by tenants. Minor Low note: legacy tenant `SettingAPIController::update()` echoes raw `$input` (`V-05`). |
| **F-03** | High | **VERIFIED FIXED** | `RazorpayPaymentController.php:120-131`, `resources/pos/src/store/action/plansAction.js:254-299`, `routes/web.php:57-58` | Hardcoded `"INR"` removed; backend returns authoritative `currency`, `amount`, publishable `key` (no secret), `razorpayOrder`, and `intent_ref`; missing session data aborts safely; modal dismiss redirects to `/razorpay/failed?order_id=...`. |
| **F-04** | Medium | **VERIFIED FIXED** *(code-verified; dual-connection DB race NOT VERIFIED)* | `PaymentIntentService.php:130-310`, `2026_11_24_140000_add_unique_payment_idempotency_indexes.php` | Failed `DB::transaction()` rolls back before `catch (QueryException)`, strict `1062` check matches only `transactions_transaction_id_type_unique` / `subscriptions_transaction_id_unique`, unrelated `23000` errors rethrow, and `recoverAfterUniqueCollision()` uses a fresh transaction with `lockForUpdate()` current reads. |
| **F-05** | Medium | **PARTIALLY FIXED** | `PaymentLifecycleService.php:22-270`, `PaymentLifecycleEvent.php`, `PaymentWebhookController.php:122-160, 260-291, 376-412, 540-577`, `StripePaymentController.php:70-99` | Ledger schema, dedup, captured-amount ceiling, partial/full classification, out-of-order dispute guards, `requires_admin_review = true`, and non-revocation policy are solid. **However**, real Stripe `charge.refunded`/`charge.dispute.*` payloads cannot correlate `ch_*`/`pi_*` back to `transactions.transaction_id` (`cs_*`) (`V-02`), and `charge.refunded` inspects only `refunds.data[0]` (`V-04`). |

---

## C. Crash-Recovery Analysis (F-01 Deep Dive)

Code path inspected: `app/Http/Controllers/PaymentWebhookController.php:657-728`.

1. **Can a webhook event remain stuck in `processing` after a process crash?**
   - **YES.** `beginWebhookProcessing()` (`lines 665-701`) commits `status = 'processing'` in its own `DB::transaction()` *before* `settleIntent()` or `recordRefund()` runs. If PHP terminates abnormally (OOM, SIGKILL, gateway timeout, container restart) before `markWebhookProcessed()` (`line 713`) or `markWebhookFailed()` (`line 722`) executes, the row remains permanently in `status = 'processing'`.
2. **Can a provider retry recover it?**
   - **NO.** On retry of the same `event_id`, `lines 673-678` execute:
     ```php
     if (in_array($existing->status, [
         PaymentWebhookEvent::STATUS_PROCESSED,
         PaymentWebhookEvent::STATUS_PROCESSING,
     ], true)) {
         return null;
     }
     ```
     Every caller (`lines 75-77`, `210-212`, `325-327`, `493-495`) immediately returns `200 {"status": "duplicate_ignored"}`, causing the payment provider to stop retrying permanently.
3. **Is there a safe stale-event recovery mechanism?**
   - **NO.** There is no `processing_started_at` / `locked_until` lease column, no stale-TTL reclaim check (e.g., `status = 'processing' AND updated_at < now()->subSeconds(180)`), and no max-attempts ceiling.
4. **Can two workers recover the same event concurrently?**
   - Because stale `processing` recovery does not exist, two workers cannot recover it. For `failed` retries, `lockForUpdate()` (`line 668`) inside `DB::transaction()` serializes two concurrent workers so only the first transitions `failed → processing` while the second observes `processing` and returns `null`.
5. **What is the current operational recovery procedure?**
   - **Manual DB intervention only** (an operator must identify stale `payment_webhook_events` rows in `status = 'processing'`, verify whether the corresponding `PaymentIntent` settled, and either reset `status = 'failed'` or manually replay/reconcile). No CLI command or admin UI exists for this.

---

## D. Gateway-by-Gateway Review

### 1. Stripe
- **Session & Callback (`StripePaymentController.php`):** Authoritative server-side `PaymentIntent`, currency-aware `CurrencyMinorUnit`, strict `paid` + `complete` + exact `amount_total`/`currency` verification, `lockForUpdate()` + DB unique backstop.
- **Webhook (`PaymentWebhookController.php:43-173`):** Uses official `\Stripe\Webhook::constructEvent()` on raw body with `Stripe-Signature` header (enforces HMAC-SHA256 + 300s timestamp tolerance). Fixed `StripeObject::toArray()` extraction.
- **Gaps:** **V-01** (crash-stuck `processing` webhook), **V-02** (`charge.refunded` / `charge.dispute.*` cannot match `ch_*`/`pi_*` to `cs_*` in `transactions.transaction_id`), **V-04** (`charge.refunded` only reads `refunds.data[0]`), unauthenticated GET `/stripe/failed` cancellation (`V-06`).

### 2. PayPal
- **Session & Callback (`PaypalPaymentController.php`):** Authoritative `PaymentIntent`, PayPal supported currency check, `CurrencyMinorUnit::formatDecimal(..., 'paypal')`, non-hardcoded `rel === 'approve'` link lookup, explicit `COMPLETED` order AND `COMPLETED` capture resource with capture ID, exact integer minor-unit comparison (no float tolerance).
- **Webhook (`PaymentWebhookController.php:421-589`):** Validates all 5 PayPal transmission headers + `paypal_webhook_id`, invokes official `PayPal::verifyWebHook()` *before* any DB lock, requires `verification_status === 'SUCCESS'`. Binds `PAYMENT.CAPTURE.COMPLETED` and `REFUNDED`/`REVERSED`/`DISPUTE.*` via `capture_id`/`order_id`/`custom_id`.
- **Gaps:** **V-01** (crash-stuck `processing` webhook), PayPal `verifyWebHook()` has **not** been tested against real PayPal sandbox APIs, unauthenticated GET `/paypal/failed` cancellation (`V-06`).

### 3. Razorpay
- **Session & Callback (`RazorpayPaymentController.php` + `plansAction.js`):** Authoritative `PaymentIntent`, fixed `config('payment.razorpay.*')` fallback, publishable `key` + `currency` + `intent_ref` returned to frontend, hardcoded `"INR"` removed from `plansAction.js`, constant-time `hash_equals()` HMAC-SHA256 verification, `$razorpayOrder['notes']` trust boundary, order vs. payment `amount`/`currency`/`order_id` cross-checks, `captured` status enforced.
- **Webhook (`PaymentWebhookController.php:179-302`):** Uses official `\Razorpay\Api\Utility::verifyWebhookSignature()` on raw body with `X-Razorpay-Signature`, handles `payment.captured`, `order.paid`, `payment.failed`, `refund.created`/`processed`, and `payment.dispute.{created,won,lost}`.
- **Gaps:** **V-01** (crash-stuck `processing` webhook), `razorpay/failed` is unauthenticated GET (`V-06`), not yet verified against live Razorpay test mode.

### 4. Paystack
- **Session & Callback (`PaystackPaymentController.php`):** Authoritative `PaymentIntent` bound to `reference`, fixed `config('services.paystack.secret')` fallback, verifies `status === 'success'`, `data.reference === $reference`, exact amount & currency, sanitized error responses (no raw exception leakage).
- **Webhook (`PaymentWebhookController.php:308-415`):** Uses official `hash_equals(hash_hmac('sha512', $rawBody, $secret), $sigHeader)` on raw body, handles `charge.success`, `charge.failed`/`abandoned`, `refund.processed`, and `charge.dispute.{create,resolve}`.
- **Gaps:** **V-01** (crash-stuck `processing` webhook), not yet verified against live Paystack test mode.

---

## E. Remaining Vulnerabilities & Risks

| ID | Severity | File & Lines | Technical Explanation | Exploitation / Failure Scenario | Business Impact | Recommended Remediation | Separate Approved Phase? |
| :-: | :---: | :--- | :--- | :--- | :--- | :--- | :---: |
| **V-01** | **High** | `app/Http/Controllers/PaymentWebhookController.php:673-678` | `beginWebhookProcessing()` treats `STATUS_PROCESSING` identically to `STATUS_PROCESSED` with no lease expiration. | PHP worker crashes (OOM/SIGKILL/timeout) after claiming `processing` and before `settleIntent()` commits. Provider retries the event; StockMate returns `200 duplicate_ignored` forever. | **Permanent loss of paid subscription activation** or refund/dispute recording until manual DB repair. | Add `locked_until` / `processing_started_at` lease (e.g., 180s), allow atomic `lockForUpdate()` reclaim of stale `processing` rows, and add a `max_attempts` cap with alert logging. | **Yes** |
| **V-02** | **High** | `app/Http/Controllers/StripePaymentController.php:70-99`, `app/Http/Controllers/PaymentWebhookController.php:122-160` | Stripe Checkout Session `metadata` is not propagated to `Charge`/`Dispute` objects unless `payment_intent_data.metadata` is set, and `transactions.transaction_id` stores `cs_*` rather than `pi_*`/`ch_*`. | Real Stripe `charge.refunded` or `charge.dispute.created` webhook arrives with `ch_*` and `pi_*` IDs (no `metadata.session_id`). Lookup against `transactions.transaction_id` (`cs_*`) fails with `422`. | Real Stripe refunds and chargebacks will **fail to record** in `payment_lifecycle_events`. | Pass `payment_intent_data => ['metadata' => ['intent_ref' => $intent->reference]]` in `StripePaymentController::generateSession()` AND resolve Stripe refunds/disputes by `intent_ref` or stored `payment_intent` ID. | **Yes** |
| **V-03** | **Medium** | `app/Http/Controllers/PaymentWebhookController.php:126-127` | `charge.refunded` only extracts `refunds.data[0]` (`$firstRefund`), ignoring additional refunds if multiple exist on the charge object or relying on `amount_refunded` (cumulative) as a delta. | A second partial refund arrives where `refunds.data` is ordered oldest-first or omits `refunds.data`; fallback `amount_refunded` submits cumulative total instead of delta, triggering false ceiling rejection or duplicate ID skip. | Inaccurate partial-refund accounting on Stripe multi-refund charges. | Iterate all items in `refunds.data` (deduplicated by `refund.id`), or subscribe to Stripe's `refund.created` / `charge.refund.updated` events which carry the single refund object directly. | **Yes** |
| **V-04** | **Medium** | `app/Services/PaymentWebhookController.php` (all 4 handlers) | `payment_webhook_events.attempts` has no upper bound; permanent `422` errors (e.g., invalid amount or missing transaction) retry indefinitely until provider stops. | Malformed or unresolvable event retries repeatedly without dead-letter status or operator alert. | Operational noise and silent dead-letter drops. | Cap retries (e.g., `max_attempts = 10`), distinguish non-retryable validation errors from transient DB errors, and emit structured alert logs. | **Yes** |
| **V-05** | **Low** | `app/Http/Controllers/API/SettingAPIController.php:52-61`, `app/Repositories/SettingRepository.php:82-83, 127` | Tenant `POST /api/settings` still allowlists legacy tenant `stripe_secret` in `SettingRepository` and returns raw `$input` in the POST response (cannot touch platform `sadmin_settings`). | Tenant admin submits `stripe_secret`/`twillo_token`/`smtp_password` and sees plaintext echoed back in HTTP response body. | Minor secret echo in tenant settings POST response (no cross-tenant or platform impact). | Strip secret keys from `API\SettingAPIController::update()` response and remove unused `stripe_key`/`stripe_secret` from tenant `SettingRepository` if subscriptions are platform-only. | **Yes** |
| **V-06** | **Low** | `app/Http/Controllers/StripePaymentController.php:196-205`, `PaypalPaymentController.php:235-244`, `RazorpayPaymentController.php:219-227` | Unauthenticated `GET/ANY` failure routes transition `PENDING` intents to `cancelled`/`failed` based on query parameter. | Anyone possessing a pending `session_id`/`token`/`order_id` can hit `/failed` to cancel the intent before payment completes (cannot downgrade `PAID`). | Minor DoS against an in-progress checkout if provider reference leaks. | Keep failure redirect read-only (rely on 60m intent TTL + signed webhooks) or require a signed cancel token. | **Yes** |

---

## F. Verification Limitations & Test Quality Review

### Test Execution Safety Assessment
- Inspected `phpunit.xml`: `DB_CONNECTION=sqlite` / `:memory:` are **commented out** (`lines 24-25`), meaning PHPUnit executes directly against the live local MySQL database (`digital_inventory_pos_mysql`) and performs `INSERT`/`DELETE` writes in `setUp()`/`tearDown()`.
- Per Section 2 strict read-only safety rules (*"Do not run tests if they could modify persistent data"*), **zero PHPUnit tests were executed in Phase A3.5**. All test evaluations below are based on direct inspection of the test source files.

### Test Quality Review (Inspected Test Files)

| Finding | Inspected Tests | Real DB vs. Mocked | What Is Genuinely Verified | Important Scenarios NOT Tested |
| :---: | :--- | :--- | :--- | :--- |
| **F-01** | `PaymentRemediationA34Test::test_f01_...` | Real MySQL + mocked `settleIntent` transient throw | Transient exception marks `STATUS_FAILED`, retry succeeds (`attempts = 2`), duplicate `PROCESSED` and in-flight `PROCESSING` return `duplicate_ignored`. | **Stale `PROCESSING` crash recovery** (not implemented or tested); retry on PayPal/Razorpay/Paystack webhooks. |
| **F-02** | `PaymentRemediationA34Test::test_f02_...`, `SubscriptionAndPaymentSecurityTest::test_payment_secrets_...` | Real MySQL + Sanctum | Blank & `'********'` secret preservation, `_configured` flags, Super Admin `200`, Tenant `403`, Unauth `401`, missing webhook secrets fail closed `400`. | Updating a gateway when **no** prior secret exists (confirming `required_if` still enforces secret on first-time enablement); tenant `POST /api/settings` response echo (`V-05`). |
| **F-03** | `PaymentRemediationA34Test::test_f03_...` | Real MySQL + mocked `createRazorpayOrder` + JS source inspection | Backend returns `USD`, `9900`, publishable `key` (no secret), `order_id`, `intent_ref`; `/razorpay/failed?order_id=...` marks intent `failed`; `plansAction.js` string assertions. | Live browser execution of `displayRazorpay()` with Razorpay Checkout.js SDK. |
| **F-04** | `PaymentRemediationA34Test::test_f04_...`, `PaymentGatewayHardeningTest::test_database_unique_constraints_...` | Real MySQL + mocked `insertPaidTransaction` throwing `QueryException(1062)` / `(1452)` | Post-rollback recovery against pre-committed row, rejection of different tx ID, non-swallowing of FK `1452`, DB `UNIQUE` indexes. | **True dual-connection / parallel-process MySQL concurrency race.** |
| **F-05** | `PaymentRemediationA34Test::test_f05_...` | Real MySQL + real Stripe HMAC webhook | Invalid sig `400`, partial refund, duplicate refund, overflow refund `422`, full refund, out-of-order dispute, no auto-revocation. | **Real Stripe `Charge`/`Dispute` payload structure** (test injected custom `metadata.session_id`, masking **V-02**); PayPal/Razorpay/Paystack refund & dispute webhooks. |

### Verification Boundaries
- **Source-Code Verified:** All 25+ backend, migration, config, route, frontend, and test files listed in Section 3.
- **Existing Tests Inspected:** `PaymentRemediationA34Test.php`, `PaymentGatewayHardeningTest.php`, `SubscriptionAndPaymentSecurityTest.php`.
- **Local Tests Executed:** **None** (skipped per read-only rule because `phpunit.xml` targets live MySQL).
- **Real Provider Sandbox Verification:** **NOT VERIFIED — REQUIRES SEPARATE APPROVAL** (0 sandbox API calls).
- **Dual-Connection Concurrency Stress Testing:** **NOT VERIFIED — REQUIRES SEPARATE APPROVAL**.
- **Production Verification:** **NOT VERIFIED — REQUIRES SEPARATE APPROVAL** (zero production access).

---

## G. Final Recommendation

### **Recommendation: `PARTIAL — REMEDIATION REQUIRED`**

Do **not** activate live production payments yet. Before enabling live payment traffic, approve a targeted **Phase A3.6** remediation phase to:
1. Fix **V-01 (High)**: Add a processing lease timeout (`locked_until`) and atomic stale-`processing` recovery + `max_attempts` cap in `PaymentWebhookController`.
2. Fix **V-02 & V-03 (High/Medium)**: Pass `payment_intent_data.metadata` in `StripePaymentController::generateSession()`, store/correlate Stripe `payment_intent` ID for `charge.refunded` & `charge.dispute.*`, and iterate all refunds in `charge.refunded` (or handle `refund.created`).
3. Fix **V-05 & V-06 (Low)**: Strip secret keys from `API\SettingAPIController::update()` response and harden unauthenticated GET `/failed` routes.
4. Obtain business sign-off on refund/dispute subscription revocation policy, then execute full **sandbox** end-to-end checkout + webhook verification for each enabled provider.
