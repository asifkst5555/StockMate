# StockMate — Phase A3.2: Payment Gateway Production Security Hardening Report

- **Project:** `/Users/macminim4/Projects/digital-inventory-with-pos`
- **Date:** 2026-11-24
- **Mode:** Local Development Only (no production access, no `.env` edits, no external payment calls, no commits/push/deploy)
- **Production Readiness Verdict:** **PARTIAL** *(All A3.2 code, schema, intent, webhook, currency, and automated test hardening is complete and passing 73/73 tests; production go-live remains gated on provisioning live/sandbox webhook secrets and executing the sandbox checkout checklist.)*

---

## 1. Executive Summary

Phase A3.2 resolved all confirmed architectural and security gaps identified in `STOCKMATE_A3_PAYMENT_VERIFICATION_AUDIT.md` while keeping Phase A1, Phase A2, Phase A3, and all 46 pre-existing tests 100% green (**73/73 PHPUnit tests passing in 3.18s**):

- **Database-Level Idempotency (Task 1):** Added reversible unique constraints on `transactions(transaction_id, type)` and `subscriptions(transaction_id)` with pre-migration duplicate/blank safety guards (never deletes or rewrites financial history).
- **Server-Side Payment Intent Binding (Task 2):** Added `payment_intents` table + `PaymentIntentService` so every gateway checkout creates a server-bound `PENDING` intent with authoritative user, plan, exact integer minor-unit amount, currency, validated stores, unique reference, provider reference, and expiration timestamp. Callbacks and webhooks reject any settlement not bound to a valid, unexpired server intent.
- **Razorpay Hardening (Task 3):** Switched callback metadata extraction from untrusted `$payment['notes']` to server-created `$razorpayOrder['notes']`, cross-checked order vs. payment `amount`/`currency`/`order_id`, enforced `captured` status + constant-time `hash_equals()` HMAC-SHA256, and fixed config fallback to `config('payment.razorpay.*')`.
- **Paystack Hardening (Task 4):** Fixed config fallback to `config('services.paystack.secret')`, verified returned `reference`, `status`, `amount`, `currency`, and intent binding, removed raw `$e->getMessage()` client exposure, and added safe structured logging.
- **Currency-Aware Minor Units (Task 5):** Added `CurrencyMinorUnit` supporting zero-decimal (`JPY`, `KRW`, `VND`, etc.), two-decimal (`USD`, `EUR`, `BDT`, etc.), and three-decimal (`KWD`, `BHD`, etc.) currencies with exact integer minor-unit comparisons across all 4 gateways.
- **PayPal Hardening (Task 6):** Replaced hardcoded `$order['links'][1]` with `rel === 'approve'` lookup, eliminated floating-point `0.01` tolerance in favor of exact integer minor units, required explicit `COMPLETED` capture resource with capture ID, and replaced oversized JSON `reference_id` with compact `PaymentIntent` reference.
- **Signed Asynchronous Webhooks (Task 7):** Implemented `POST /api/webhooks/{stripe,paypal,razorpay,paystack}` using official verification mechanisms, `payment_webhook_events` deduplication (`UNIQUE(provider, event_id)`), intent binding, and out-of-order safety.

---

## 2. Modified & Created Files

### Created Files
| File | Purpose |
| :--- | :--- |
| `database/migrations/2026_11_24_140000_add_unique_payment_idempotency_indexes.php` | Reversible `UNIQUE(transaction_id, type)` on `transactions` and `UNIQUE(transaction_id)` on `subscriptions` with pre-check guards |
| `database/migrations/2026_11_24_140100_create_payment_intents_table.php` | Reversible `payment_intents` table with unique `reference` and `(gateway, provider_reference)` |
| `database/migrations/2026_11_24_140200_create_payment_webhook_events_table.php` | Reversible `payment_webhook_events` table with `UNIQUE(provider, event_id)` |
| `app/Services/CurrencyMinorUnit.php` | Currency-aware zero/two/three-decimal minor-unit conversion & formatting |
| `app/Models/PaymentIntent.php` | Eloquent model for server-side payment intents (`pending`, `paid`, `failed`, `cancelled`, `expired`) |
| `app/Models/PaymentWebhookEvent.php` | Eloquent model for deduplicated webhook event tracking |
| `app/Services/PaymentIntentService.php` | Atomic intent creation, provider reference binding, row-locked settlement, unique-violation race recovery, and safe terminal failure transitions |
| `app/Http/Controllers/PaymentWebhookController.php` | Signed webhook endpoints for Stripe, PayPal, Razorpay, and Paystack |
| `tests/Feature/PaymentGatewayHardeningTest.php` | Dedicated A3.2 security test suite (8 test methods covering all 4 gateways, webhooks, DB uniqueness, and currency minor units) |

### Modified Files
| File | Purpose |
| :--- | :--- |
| `app/Http/Controllers/StripePaymentController.php` | Server-side `PaymentIntent` creation/binding, `CurrencyMinorUnit`, strict `paid`+`complete` + exact minor-unit settlement, safe logging |
| `app/Http/Controllers/PaypalPaymentController.php` | Server-side `PaymentIntent`, `rel === 'approve'` link lookup, explicit `COMPLETED` capture resource requirement, exact integer minor-unit comparison |
| `app/Http/Controllers/RazorpayPaymentController.php` | Server-side `PaymentIntent`, `config('payment.razorpay.*')` fallback fix, `$razorpayOrder['notes']` trust boundary, order vs. payment amount/currency cross-checks |
| `app/Http/Controllers/PaystackPaymentController.php` | Server-side `PaymentIntent`, `config('services.paystack.secret')` fallback fix, reference match verification, sanitized error responses + safe logging |
| `config/payment.php` | Added read-only `env()` mappings for `stripe.webhook_secret`, `paypal.webhook_id`, and `razorpay.webhook_secret` (no `.env` modifications) |
| `routes/api.php` | Registered `POST /api/webhooks/{stripe,paypal,razorpay,paystack}` |
| `tests/Feature/SubscriptionAndPaymentSecurityTest.php` | Updated Stripe & Razorpay callback tests to create server-side `PaymentIntent` records and clean up `payment_intents` in `tearDown()` |

---

## 3. Database Migration & Uniqueness Strategy

1. **Pre-Migration Data Audit (Local MySQL):**
   - `transactions`: `0` rows, `0` NULL/empty `transaction_id`, `0` duplicates.
   - `subscriptions`: `2` rows, `2` NULL `transaction_id` (free/manual subscriptions), `0` duplicate non-NULL `transaction_id`.
2. **Duplicate-Resolution & Safety Strategy:**
   - `2026_11_24_140000_add_unique_payment_idempotency_indexes.php` checks for NULL/empty `transactions.transaction_id`, duplicate `transactions(transaction_id, type)`, and duplicate non-NULL `subscriptions.transaction_id` **before** applying `ALTER TABLE`.
   - If any target environment (such as production) contains legacy duplicates, the migration **fails fast with a descriptive `RuntimeException`** rather than silently deleting or altering financial history.
   - MySQL InnoDB `UNIQUE(subscriptions.transaction_id)` allows multiple `NULL` values, fully preserving Free and Manual subscriptions.
   - `down()` safely drops and recreates `subscriptions_transaction_id_foreign` around dropping `subscriptions_transaction_id_unique` so rollback works cleanly in MySQL InnoDB.
3. **Migration Reversibility Verified Locally:**
   - Executed `migrate` → `migrate:rollback` → `migrate` cleanly with `0` errors.

---

## 4. Server-Side Payment Intent Architecture

- **`generateSession()` (All 4 Gateways):**
  1. Computes authoritative price via `SubscriptionRepository::calculatePayableAmount($plan, Auth::id())` and converts to exact integer minor units via `CurrencyMinorUnit::toMinorUnits()`.
  2. Filters requested `stores` strictly to stores owned by `Auth::id()`.
  3. Persists a `PaymentIntent` (`status = pending`, `expires_at = now + 60m`, unique `reference = pi_<24-hex>`).
  4. Creates the provider checkout/order using the server-calculated amount and compact `$intent->reference`, then binds `provider_reference` (Stripe `cs_*`, PayPal Order ID, Razorpay `order_*`, Paystack `reference`).
- **`settleIntent()` (Shared by All Callbacks & Webhooks):**
  - Locks the `PaymentIntent` row (`lockForUpdate()`).
  - Verifies exact integer minor units (`$actualAmountMinor === $lockedIntent->amount_minor`) and case-normalized currency.
  - Cross-checks optional provider-echoed `user_id` and `plan_id` against the intent.
  - Rejects expired intents (persisting `status = expired` outside the rolled-back transaction).
  - Idempotently returns existing `(transaction, subscription)` on replay of the same provider transaction ID; rejects cross-user or different-transaction reuse.
  - Catches MySQL `23000`/`1062` unique-constraint collisions to handle concurrent callback + webhook races safely.
- **Manual & Free Workflows:** Unchanged and verified passing.

---

## 5. Gateway-by-Gateway Changes

- **Stripe:** Creates `PaymentIntent`, passes `client_reference_id = $intent->reference` + `metadata['intent_ref']`, attaches `session->id`, requires `payment_status === 'paid'` and `status === 'complete'`, settles via `PaymentIntentService`.
- **PayPal:** Creates `PaymentIntent`, formats amount via `CurrencyMinorUnit::formatDecimal(..., 'paypal')`, locates approval URL by `rel === 'approve'` (no hardcoded `[1]`), requires `order.status === 'COMPLETED'` AND explicit `captures[0]` with `id` and `status === 'COMPLETED'`, compares exact integer minor units (no `0.01` tolerance).
- **Razorpay:** Fixed fallback config from `services.razorpay.*` to `payment.razorpay.*`, creates `PaymentIntent`, verifies constant-time `hash_equals()` HMAC-SHA256, checks `payment.order_id === $orderId`, `payment.status === 'captured'`, `order.amount === payment.amount`, `order.currency === payment.currency`, reads notes strictly from `$razorpayOrder['notes']`.
- **Paystack:** Fixed fallback config from `paystack.secretKey` to `services.paystack.secret`, creates `PaymentIntent` bound to Paystack `reference`, verifies `data.status === 'success'` and `data.reference === $reference`, sanitizes exception responses (never leaks raw `$e->getMessage()` to clients).

---

## 6. Webhook Verification Status by Provider

| Provider | Endpoint | Official Verification Mechanism | Events Handled | Deduplication | Live Sandbox Tested? |
| :--- | :--- | :--- | :--- | :--- | :---: |
| **Stripe** | `POST /api/webhooks/stripe` | `\Stripe\Webhook::constructEvent($rawBody, $sigHeader, $secret)` | `checkout.session.completed`, `checkout.session.async_payment_succeeded`, `checkout.session.async_payment_failed`, `checkout.session.expired` | `UNIQUE(provider, event_id)` | **No** (mocked in tests) |
| **Razorpay** | `POST /api/webhooks/razorpay` | `\Razorpay\Api\Utility::verifyWebhookSignature($rawBody, $sigHeader, $secret)` | `payment.captured`, `order.paid`, `payment.failed` | `UNIQUE(provider, event_id)` | **No** (mocked in tests) |
| **Paystack** | `POST /api/webhooks/paystack` | `hash_equals(hash_hmac('sha512', $rawBody, $secret), $sigHeader)` | `charge.success`, `charge.failed`, `charge.abandoned` | `UNIQUE(provider, event_id)` | **No** (mocked in tests) |
| **PayPal** | `POST /api/webhooks/paypal` | `\Srmklive\PayPal\Services\PayPal::verifyWebHook(...)` (`verification_status === 'SUCCESS'`) | `PAYMENT.CAPTURE.COMPLETED`, `PAYMENT.CAPTURE.DENIED`, `PAYMENT.CAPTURE.DECLINED` | `UNIQUE(provider, event_id)` | **No** (mocked in tests) |

All four webhook endpoints fail closed (`400`) if the webhook secret/ID or signature header is missing or invalid — verification is never bypassed or simulated.

---

## 7. Automated Test Results (`PaymentGatewayHardeningTest`) — **8/8 PASS (0.48s)**

- `✓ database unique constraints prevent duplicate transactions and subscriptions`
- `✓ currency minor unit handles zero two and three decimal currencies`
- `✓ all four gateways create server intent and ignore client amount tampering`
- `✓ paypal callback full security matrix` (missing capture, 1-cent tamper, currency mismatch, unknown ref, expired intent, valid capture, duplicate replay)
- `✓ razorpay hardening uses order notes and enforces full security matrix` (`payment.razorpay.*` fallback, order/payment amount mismatch, wrong user, wrong plan, non-captured `authorized`, untrusted `payment.notes` ignored, replay idempotency)
- `✓ paystack callback full security matrix and config fallback` (`services.paystack.secret` fallback, ref mismatch, amount tamper, currency mismatch, wrong user, valid success, replay idempotency)
- `✓ stripe signed webhook verification idempotency and out of order safety` (invalid sig `400`, valid sig `200` activates, duplicate `200 duplicate_ignored`, out-of-order `expired` preserves `PAID`)
- `✓ razorpay and paystack and paypal signed webhooks` (invalid sig `400`, valid sig `200` activates, duplicate `200 duplicate_ignored` for all 3 providers)

---

## 8. Full Regression & Safety Checks

- **Full PHPUnit Suite (`php artisan test`):** **73/73 PASS (3.18s)**
  - Phase A1 (`CustomSearchFilterIsolationTest`): **5/5 PASS**
  - Phase A2 (`CrossTenantChildIdorTest`): **5/5 PASS**
  - Phase A3 (`SubscriptionAndPaymentSecurityTest`): **9/9 PASS**
  - Phase A3.2 (`PaymentGatewayHardeningTest`): **8/8 PASS**
  - All 46 pre-existing tests: **46/46 PASS**
- **PHP Syntax Lint (`php -l`):** 16/16 modified & created PHP files passed with `0` errors.
- **Frontend Files:** None modified (no build required).
- **Database & `.env` Hygiene:**
  - `.env` untouched (`git status --short .env` empty).
  - Test cleanup verified: `Leftover test tenants: 0`, `Leftover test users: 0`, `Leftover payment_intents: 0`, `Leftover payment_webhook_events: 0`.
  - Existing data preserved: `Transactions count: 0`, `Subscriptions count: 2`.

---

## 9. Remaining Blockers Before Production Go-Live

1. **No Real Sandbox Verification Performed:** All gateway SDK calls and PayPal webhook API verification were verified with unit/feature mocks only (per local-only safety rules). Real sandbox end-to-end runs must be completed before enabling live payments.
2. **Webhook Secrets & IDs Not Yet Provisioned:** `STRIPE_WEBHOOK_SECRET`, `RAZORPAY_WEBHOOK_SECRET`, and `PAYPAL_WEBHOOK_ID` (or equivalent `SadminSetting` keys) must be configured in each provider dashboard and environment before webhooks will accept live events.
3. **Refund / Dispute Lifecycle Automation:** Webhook handlers cover payment completion, failure, cancellation, and expiration; automated subscription revocation on `charge.refunded` / `PAYMENT.CAPTURE.REFUNDED` / `refund.created` is not yet wired to business policy.

---

## 10. Production Configuration Requirements

Before deploying Phase A3.2 to production:
1. **Pre-Migration Duplicate Check:** Run read-only duplicate queries on production `transactions` and `subscriptions` before executing `php artisan migrate --force`.
2. **Configure Webhook Endpoints in Provider Dashboards:**
   - Stripe: `https://stockmate.pnextmedia.com/api/webhooks/stripe` → set `STRIPE_WEBHOOK_SECRET` (or `sadmin_settings.stripe_webhook_secret`).
   - PayPal: `https://stockmate.pnextmedia.com/api/webhooks/paypal` → set `PAYPAL_WEBHOOK_ID` (or `sadmin_settings.paypal_webhook_id`).
   - Razorpay: `https://stockmate.pnextmedia.com/api/webhooks/razorpay` → set `RAZORPAY_WEBHOOK_SECRET` (or `sadmin_settings.razorpay_webhook_secret`).
   - Paystack: `https://stockmate.pnextmedia.com/api/webhooks/paystack` → uses `paystack_secret` (`services.paystack.secret` / `sadmin_settings.paystack_secret`).
3. **Execute Sandbox Checklist** from `STOCKMATE_A3_PAYMENT_VERIFICATION_AUDIT.md` Section 6 against each provider's test/sandbox environment before enabling live keys.

---

## 11. Explicit Production Readiness Verdict

### **Verdict: PARTIAL**

- **Code, Schema & Automated Security Hardening:** **PASS** (all A3.1 gaps fixed, reversible migrations verified, 73/73 tests passing).
- **Production Go-Live Readiness:** **PARTIAL** — requires provisioning production/sandbox webhook secrets and running real sandbox transactions for each enabled gateway prior to accepting live payments.
