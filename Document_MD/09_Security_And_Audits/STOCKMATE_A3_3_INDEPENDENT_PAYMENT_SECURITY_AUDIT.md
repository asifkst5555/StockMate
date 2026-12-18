# StockMate — Phase A3.3: Independent Payment Security & Webhook Architecture Audit

- **Project:** `/Users/macminim4/Projects/digital-inventory-with-pos`
- **Audit Type:** Independent Read-Only Source, Schema, Route, Config & Test Audit
- **Date:** 2026-11-24
- **Safety:** Strictly read-only (0 application files edited, 0 migrations run, 0 DB writes, 0 `.env` changes, 0 external/sandbox payments, 0 production access)

---

## 1. Executive Verdict

### **Verdict: PARTIAL**

**Summary:** Phase A3.2 substantially strengthened StockMate's payment architecture — server-side `PaymentIntent` binding, DB-level unique idempotency indexes, currency-aware integer minor units, Razorpay `$razorpayOrder['notes']` verification, PayPal explicit capture verification, and cryptographically signed webhooks for all 4 providers are genuinely implemented in source code.

However, independent source inspection uncovered **3 High-severity defects** and **5 Medium-severity gaps** that were missed by A3.2 tests and must be resolved before production go-live:
1. **High:** `PaymentWebhookController::claimWebhookEvent()` commits the deduplication record *before* `PaymentIntentService::settleIntent()`, permanently swallowing retries if settlement fails transiently.
2. **High:** `SadminSettingAPIController::updatePaymentSettings()` still enforces `required_if:*_enabled,1` on masked secret fields, breaking the blank-secret preservation workflow, and does not manage or mask webhook secrets (`stripe_webhook_secret`, `razorpay_webhook_secret`, `paypal_webhook_id`).
3. **High:** Frontend Razorpay checkout (`resources/pos/src/store/action/plansAction.js:261`) hardcodes `currency: "INR"`, breaking non-INR plans and risking currency mismatch against server-created Razorpay orders.
4. **Medium:** Concurrent `QueryException` recovery in `PaymentIntentService::settleIntent()` uses a non-locking snapshot read under InnoDB `REPEATABLE READ`, refund/dispute webhooks are unimplemented no-ops, frontend lacks pending/expired payment UI states, and tests do not cover real concurrency, webhook retry after failure, or sandbox transactions.

---

## 2. Files Inspected

- `app/Services/PaymentIntentService.php`
- `app/Services/CurrencyMinorUnit.php`
- `app/Models/PaymentIntent.php`
- `app/Models/PaymentWebhookEvent.php`
- `app/Models/Transaction.php`
- `app/Models/Subscription.php`
- `app/Repositories/SubscriptionRepository.php`
- `app/Http/Controllers/StripePaymentController.php`
- `app/Http/Controllers/PaypalPaymentController.php`
- `app/Http/Controllers/RazorpayPaymentController.php`
- `app/Http/Controllers/PaystackPaymentController.php`
- `app/Http/Controllers/PaymentWebhookController.php`
- `app/Http/Controllers/Sadmin/SadminSettingAPIController.php`
- `app/Repositories/SadminSettingRepository.php`
- `app/Http/Controllers/API/SettingAPIController.php`
- `database/migrations/2026_11_24_140000_add_unique_payment_idempotency_indexes.php`
- `database/migrations/2026_11_24_140100_create_payment_intents_table.php`
- `database/migrations/2026_11_24_140200_create_payment_webhook_events_table.php`
- `config/payment.php`, `config/services.php`, `config/paypal.php`
- `routes/api.php`, `routes/web.php`, `routes/sadmin.php`
- `app/Http/Middleware/VerifyCsrfToken.php`
- `resources/pos/src/constants/index.js`, `resources/pos/src/routes.js`, `resources/pos/src/store/action/plansAction.js`
- `tests/Feature/PaymentGatewayHardeningTest.php`, `tests/Feature/SubscriptionAndPaymentSecurityTest.php`

---

## 3. Confirmed Findings Index (Exact File Paths & Line Numbers)

| ID | Severity | Category | File & Lines | Finding |
| :-: | :---: | :--- | :--- | :--- |
| **F-01** | **High** | Webhook / DB Tx | `app/Http/Controllers/PaymentWebhookController.php:66, 152, 240, 344, 399-424` | `claimWebhookEvent()` commits `payment_webhook_events` row *before* `settleIntent()`. If settlement fails transiently (DB deadlock/timeout), the event is already marked `processed`, so every provider retry returns `200 duplicate_ignored` and the paid subscription is **permanently lost**. |
| **F-02** | **High** | Config / Settings | `app/Http/Controllers/Sadmin/SadminSettingAPIController.php:90-149` & `app/Repositories/SadminSettingRepository.php:191-238` | `updatePaymentSettings()` enforces `required_if:*_enabled,1` on `stripe_secret`, `paypal_secret`, `razorpay_secret`, `paystack_secret`, conflicting with `getPaymentSettings()` returning `''`. Also webhook secrets (`stripe_webhook_secret`, `razorpay_webhook_secret`, `paypal_webhook_id`) are absent from payment settings APIs and from `API\SettingAPIController::index()` stripping list (`SettingAPIController.php:36`). |
| **F-03** | **High** | Frontend Compat | `resources/pos/src/store/action/plansAction.js:255-287` | `displayRazorpay()` hardcodes `currency: "INR"` (line 261) instead of using `sessionData.currency`, reads `process.env.MIX_RAZOR_KEY` (line 259) instead of backend publishable key, and redirects to `/razorpay/failed` without `order_id` (line 286). |
| **F-04** | **Medium** | DB Concurrency | `app/Services/PaymentIntentService.php:251-269` | Concurrent `QueryException` (`23000`/`1062`) recovery executes a plain non-locking `Transaction::where(...)->first()` inside the same InnoDB `REPEATABLE READ` transaction; the snapshot cannot see the concurrently committed row, so recovery fails instead of returning idempotently. |
| **F-05** | **Medium** | Refund / Dispute | `app/Http/Controllers/PaymentWebhookController.php` (all handlers) | Zero handling for refunds, partial refunds, chargebacks, disputes, or reversed payments across all 4 providers; if subscribed, they are stored as `processed` no-ops (`200`). |
| **F-06** | **Medium** | Intent Security | `app/Http/Controllers/StripePaymentController.php:196-205`, `PaypalPaymentController.php:235-244`, `RazorpayPaymentController.php:219-227` | Unauthenticated `GET/ANY` failed-redirect routes accept `session_id` / `token` / `order_id` and mark `PENDING` intents as `cancelled`/`failed`. (Low exploitability due to high-entropy IDs and `PAID` protection, but state-mutating GET routes are an anti-pattern.) |
| **F-07** | **Medium** | Frontend UX | `resources/pos/src/routes.js:623-631` | Only `payment-success` and `payment-failed` routes exist; no `pending` (async settlement) or `expired` intent states are surfaced in the SPA. |
| **F-08** | **Low** | Config Sync | `app/Repositories/SadminSettingRepository.php:224-232` | `updatePaymentSettings()` writes Stripe/PayPal/Razorpay keys to `.env` via `DotenvEditor`, but omits `PAYSTACK_PUBLIC_KEY` / `PAYSTACK_SECRET_KEY` and all webhook secrets. |

---

## 4. Audit 1 — Payment Intent Security Findings

**Verified Controls (Confirmed in Source):**
- Every gateway `generateSession()` creates a server-side `PaymentIntent` via `PaymentIntentService::createIntent()` (`StripePaymentController.php:60`, `PaypalPaymentController.php:96`, `RazorpayPaymentController.php:79`, `PaystackPaymentController.php:73`).
- Authoritative `amount_minor`, `amount_decimal`, `currency`, `user_id`, `plan_id`, and owned `stores` (filtered by `Store::where('user_id', $userId)`) are computed strictly from DB records (`PaymentIntentService.php:38-67, 309-325`).
- `findForGateway()` (`PaymentIntentService.php:81-107`) prevents provider reference substitution: if `$byRef->provider_reference` is already set and differs from the callback's `$providerReference`, it returns `null`.
- Expired intents are rejected and durably transitioned to `STATUS_EXPIRED` outside the rolled-back transaction (`PaymentIntentService.php:192-196, 289-293`).
- Cross-user (`$providerUserId !== $lockedIntent->user_id`) and cross-plan (`$providerPlanId !== $lockedIntent->plan_id`) callbacks are rejected (`PaymentIntentService.php:152-157`).
- Callbacks without a matching server-created `PaymentIntent` cannot activate a subscription on any of the 4 gateways.
- Failed settlement rolls back `DB::transaction()` cleanly, leaving a valid `PENDING` intent intact for retry (unless expired).

**Confirmed Risks:**
- **F-04:** Concurrent unique-constraint recovery inside `REPEATABLE READ` (detailed in Section 5).
- **F-06:** Unauthenticated GET failure routes can transition a `PENDING` intent to `cancelled`/`failed` if an attacker obtains the provider reference.

---

## 5. Audit 2 — Database Concurrency Findings

**Verified Controls (Confirmed in Migrations):**
- `2026_11_24_140000_add_unique_payment_idempotency_indexes.php`:
  - Pre-checks NULL/empty `transactions.transaction_id`, duplicate `transactions(transaction_id, type)`, and duplicate non-NULL `subscriptions.transaction_id` before altering schema (lines 18–51).
  - Adds `UNIQUE(transaction_id, type)` on `transactions` and `UNIQUE(transaction_id)` on `subscriptions` (lines 53–60).
  - MySQL InnoDB allows multiple `NULL` values in `UNIQUE(subscriptions.transaction_id)`, preserving Free and Manual subscriptions.
  - `down()` safely drops `subscriptions_transaction_id_foreign`, drops the unique index, and restores the FK with matching `CASCADE` actions (lines 65–80).
- `2026_11_24_140100_create_payment_intents_table.php`: `reference` is `UNIQUE`, `(gateway, provider_reference)` is `UNIQUE` (multiple `NULL`s permitted before provider reference attachment).
- `2026_11_24_140200_create_payment_webhook_events_table.php`: `(provider, event_id)` is `UNIQUE`.

**Confirmed Vulnerabilities / Risks:**
- **F-01 (High):** Webhook event insertion (`claimWebhookEvent()`) runs **outside** the settlement transaction. A transient failure inside `settleIntent()` rolls back the subscription/transaction while leaving the `payment_webhook_events` row committed — blocking all subsequent provider retries.
- **F-04 (Medium):** In `PaymentIntentService.php:251-269`, catching `QueryException` (`23000`/`1062`) inside an open `DB::transaction()` and running `Transaction::where(...)->first()` suffers from MySQL InnoDB `REPEATABLE READ` snapshot isolation: the second transaction cannot see the newly committed row from Transaction 1 without starting a fresh transaction or using a locking read (`lockForUpdate()`). In addition, when `Transaction::create()` fails inside a transaction, the cleanest recovery is to catch `QueryException` *outside* `DB::transaction()` and re-query the settled intent/transaction/subscription in a fresh read.

---

## 6. Audit 3 — Provider-by-Provider Webhook Findings

| Provider | Verification Implementation | Verified Controls | Confirmed Gaps / Risks |
| :--- | :--- | :--- | :--- |
| **Stripe** (`PaymentWebhookController.php:37-116`) | Uses `$request->getContent()` (raw body) + `Stripe-Signature` + `\Stripe\Webhook::constructEvent()` (enforces HMAC-SHA256 & 300s timestamp tolerance). Secret from `stripe_webhook_secret` / `config('payment.stripe.webhook_secret')`. | Rejects missing secret/header (`400`), rejects invalid sig (`400`), validates `checkout.session.completed` / `async_payment_succeeded` + `paid`/`complete`, binds to `PaymentIntent`, handles `async_payment_failed`/`expired` without downgrading `PAID`. | **F-01** (premature event claim); **F-05** (no `charge.refunded` / `charge.dispute.*` handling); **F-02** (`stripe_webhook_secret` not exposed in Sadmin payment settings UI/API). |
| **PayPal** (`PaymentWebhookController.php:279-393`) | Validates all 5 required headers (`PAYPAL-TRANSMISSION-ID`, `TIME`, `CERT-URL`, `AUTH-ALGO`, `SIG`) + `paypal_webhook_id`. Calls official `PayPal::verifyWebHook()` and requires `verification_status === 'SUCCESS'`. | Rejects missing headers/webhook ID (`400`), rejects failed verification (`400`), binds `PAYMENT.CAPTURE.COMPLETED` via `order_id`/`custom_id` to `PaymentIntent`, compares exact minor units, handles `DENIED`/`DECLINED`. | **F-01** (premature event claim); **F-05** (no `PAYMENT.CAPTURE.REFUNDED`/`REVERSED` handling); **Unverified** against live PayPal sandbox (verification call mocked in tests). |
| **Razorpay** (`PaymentWebhookController.php:122-207`) | Uses `$request->getContent()` (raw body) + `X-Razorpay-Signature` + official `\Razorpay\Api\Utility::verifyWebhookSignature()`. Secret from `razorpay_webhook_secret` / `config('payment.razorpay.webhook_secret')`. | Rejects missing secret/header (`400`), rejects invalid sig (`400`), validates `payment.captured`/`order.paid` + `captured` status, cross-checks `order.amount === payment.amount` when order entity present, binds to `PaymentIntent`, handles `payment.failed`. | **F-01** (premature event claim); **F-05** (no `refund.created` / `payment.dispute.*` handling); **Minor:** if `order.entity` is omitted by Razorpay on `payment.captured`, `orderNotes` is empty (safe because `order_id` binds to server `PaymentIntent`, which holds authoritative `user_id`/`plan_id`/`amount_minor`/`currency`). |
| **Paystack** (`PaymentWebhookController.php:213-273`) | Uses `$request->getContent()` (raw body) + `x-paystack-signature` + `hash_equals(hash_hmac('sha512', $rawBody, $secret), $sigHeader)`. Secret from `paystack_secret` / `config('services.paystack.secret')`. | Rejects missing secret/header (`400`), rejects invalid SHA-512 HMAC (`400`), validates `charge.success` + `status === 'success'`, binds `reference` to `PaymentIntent`, handles `charge.failed`/`abandoned`. | **F-01** (premature event claim); **F-05** (no `refund.processed` / `charge.dispute.*` handling). |

---

## 7. Audit 4 — Refund & Dispute Lifecycle Gaps

| Event Type | Current Behavior | Gap Classification |
| :--- | :--- | :--- |
| **Full Refund** | Not handled (returns `200 processed` no-op if delivered) | **Missing Implementation + Policy** |
| **Partial Refund** | Not handled | **Missing Implementation + Policy** |
| **Chargeback / Dispute** | Not handled | **Missing Implementation + Policy** |
| **Reversed Payment** | Not handled | **Missing Implementation + Policy** |
| **Subscription Cancellation After Confirmed Refund** | Not handled | **Missing Business Policy** (must decide whether full refund auto-deactivates subscription immediately vs. flags for Super Admin review; partial refunds generally should *not* auto-revoke). |

---

## 8. Audit 5 — Frontend Checkout Compatibility

- **Route Alignment (Verified):**
  - `POST /api/{stripe,paypal,razorpay,paystack}/generate-session` match `resources/pos/src/constants/index.js:112-115`.
  - `/stripe/payment-success`, `/paypal/paypal-success`, `/razorpay/success`, `/paystack/payment-success` match `routes/web.php:51-60` and `plansAction.js:276`.
  - Redirect targets `/app/user/payment-success?status=true` and `/app/user/payment-failed?status=false` match SPA routes `payment-success` and `payment-failed` (`resources/pos/src/routes.js:623-631`).
- **Confirmed Frontend Defects:**
  - **F-03 (High):** `plansAction.js:261` hardcodes `currency: "INR"` in `displayRazorpay()` instead of using `sessionData.currency` returned by `RazorpayPaymentController::generateSession()`. Also line 259 uses build-time `process.env.MIX_RAZOR_KEY` and line 286 omits `order_id` on `/razorpay/failed`.
  - **F-07 (Medium):** Frontend has no `pending` (awaiting async webhook) or `expired` intent UI states.
- **Webhook Completion Without Browser Return:** Supported on backend for all 4 providers (once webhook secrets are configured and **F-01** is fixed).
- **Manual & Free Workflows:** Unmodified and verified intact.

---

## 9. Audit 6 — Configuration & Secret Exposure

- **Fail-Closed Verification:** All 4 webhook handlers reject missing secrets/headers with `400`.
- **Tenant Isolation:** `Sadmin\SadminSettingAPIController` is behind `role:superadmin`; tenant admins receive `403` and cannot read or alter platform payment/webhook credentials.
- **Logs:** `Log::warning` / `Log::error` calls log only `intent_ref`, `user_id`, `session_id`/`order_id`/`reference`, `event_id`, and error message — no API secrets, webhook secrets, or signature headers are logged.
- **Confirmed Configuration & Secret Defects:**
  - **F-02 (High):** `SadminSettingAPIController::updatePaymentSettings()` (`lines 134, 138, 142, 146`) requires `*_secret` via `required_if:*_enabled,1` even though `getPaymentSettings()` returns `''` for masked secrets — preventing blank-secret preservation unless the frontend substitutes `'********'`.
  - **F-02 (High):** `stripe_webhook_secret`, `razorpay_webhook_secret`, and `paypal_webhook_id` are not included in `SadminSettingAPIController::getPaymentSettings()`/`updatePaymentSettings()` or `API\SettingAPIController::index()`'s secret-stripping list (`SettingAPIController.php:36`).
  - **F-08 (Low):** `SadminSettingRepository::updatePaymentSettings()` (`lines 224-232`) does not sync `PAYSTACK_PUBLIC_KEY` / `PAYSTACK_SECRET_KEY` or webhook secrets to `.env`.

---

## 10. Audit 7 — Test Quality & Coverage Gaps

| Security Property | Tested in A3 / A3.2? | Evidence / Gap |
| :--- | :---: | :--- |
| Invalid webhook signature rejection | **Yes (Mocked)** | Tested for all 4 providers (`PaymentGatewayHardeningTest.php`). |
| Valid webhook signature acceptance | **Yes (Mocked)** | Real HMAC verified for Stripe, Razorpay, Paystack; PayPal `verifyPaypalWebhookSignature()` mocked. |
| Missing webhook secret / header fail-closed | **No** | Not explicitly asserted for any provider. |
| Amount & currency mismatch | **Yes (Mocked)** | Tested across Stripe, PayPal, Razorpay, Paystack. |
| Cross-user & cross-plan rejection | **Partial** | Wrong user tested on Stripe/Razorpay/Paystack; wrong plan tested on Razorpay only (not Stripe/PayPal/Paystack). |
| Replay protection (sequential) | **Yes** | Tested on all 4 gateways. |
| **True concurrent callback behavior** | **No** | Only sequential DB `QueryException` insert tested; no multi-connection InnoDB concurrency test (missed **F-04**). |
| Duplicate webhook event handling | **Yes** | Tested on all 4 providers. |
| Out-of-order webhook events | **Partial** | Tested on Stripe (`expired` after `paid`), not on PayPal/Razorpay/Paystack. |
| **Webhook settlement failure & retry** | **No** | Not tested (missed **F-01**). |
| **Refund / dispute webhooks** | **No** | Not implemented or tested. |
| **Real provider sandbox verification** | **No** | 0 live/sandbox API calls executed; all SDK network boundaries mocked. |

---

## 11. Prioritized Remediation List

1. **[P0 — High] Fix Webhook Event Claim Transaction Boundary (`F-01`):** Move `claimWebhookEvent()` inside the settlement transaction OR persist `status = 'processing'` → `'processed'` / `'failed'` and allow retries when `status === 'failed'`. Add a regression test proving a failed settlement can be retried and succeeds on redelivery.
2. **[P0 — High] Fix Payment Settings Validation & Webhook Secret Management (`F-02`):** Relax `required_if:*_enabled,1` when a secret already exists in `SadminSetting`, add masked `stripe_webhook_secret`, `razorpay_webhook_secret`, and `paypal_webhook_id` support in `SadminSettingAPIController`/`SadminSettingRepository`, and add webhook secret keys to `API\SettingAPIController::index()` stripping list.
3. **[P0 — High] Fix Frontend Razorpay Currency & Key Handling (`F-03`):** Update `resources/pos/src/store/action/plansAction.js` to pass `currency: sessionData.currency`, use backend-provided publishable key, and include `order_id` on `/razorpay/failed`.
4. **[P1 — Medium] Fix Concurrent `QueryException` Recovery (`F-04`):** Catch unique-constraint violation outside `DB::transaction()` (or perform a fresh read after rollback) so InnoDB `REPEATABLE READ` snapshot isolation cannot hide the winning transaction's row.
5. **[P1 — Medium] Define & Implement Refund/Dispute Policy (`F-05`):** Decide business policy (auto-revoke vs. Super Admin flag for full refunds/chargebacks; log-only for partial refunds) and implement webhook handlers for all 4 providers.
6. **[P2 — Medium] Harden Failure Routes & Frontend States (`F-06`, `F-07`):** Avoid unauthenticated GET intent cancellation without signed/authenticated tokens (or rely on TTL expiry + webhook failure events), and add `pending`/`expired` payment status messaging in the SPA.
7. **[P2 — Medium] Close Remaining Test & Sandbox Gaps:** Add missing-secret webhook tests, webhook-retry-after-failure tests, cross-plan tests for Stripe/PayPal/Paystack, and execute full sandbox checkout + webhook tests for every enabled gateway before production launch.

---

## 12. Production Readiness Recommendation

**Recommendation: DO NOT ENABLE LIVE GATEWAY PAYMENTS YET (`PARTIAL`).**

Before enabling live production payments:
1. Resolve **P0 items F-01, F-02, and F-03** (webhook retry loss, masked secret save validation, and Razorpay frontend hardcoded `INR`).
2. Resolve **P1 item F-04** (concurrent unique-violation recovery under `REPEATABLE READ`) and confirm refund/dispute business policy (**F-05**).
3. Run pre-migration duplicate checks on production `transactions`/`subscriptions`, provision webhook secrets/IDs in provider dashboards, and execute end-to-end **sandbox** checkout + webhook tests for each gateway you intend to activate.
