# StockMate — A3.1 Payment Gateway Final Verification Audit

- **Project:** `/Users/macminim4/Projects/digital-inventory-with-pos`
- **Audit Mode:** Local Read-Only Forensic Audit (no code edits, no production access, no external payment calls)
- **Date:** 2026-11-24
- **Scope:** Phase A3 payment gateway security implementation (`StripePaymentController`, `PaypalPaymentController`, `RazorpayPaymentController`, `PaystackPaymentController`, `SubscriptionRepository`, `Transaction`, `Subscription`, routes, CSRF config, DB indexes, and `SubscriptionAndPaymentSecurityTest`)
- **Final Verdict:** **PARTIAL**

---

## 1. Executive Summary

Phase A3 resolved the highest-severity direct bypasses in StockMate's synchronous subscription payment flow: client-controlled session amounts are replaced by server-side `SubscriptionRepository::calculatePayableAmount()`, all four gateway callbacks now verify provider status/amount/currency before activation, Razorpay enforces constant-time HMAC-SHA256 verification, `SubscriptionRepository::createSubscription()` enforces a server-controlled state machine, and payment secrets are masked in settings APIs.

However, an independent line-by-line verification identified **concrete remaining security, concurrency, and reliability gaps** that prevent a full `PASS`:

1. **Concurrent Callback Race Condition (No DB Unique Constraints):** `transactions` has **no unique index** on `(transaction_id, type)` (not even a non-unique index on `transaction_id`), and `subscriptions` has **no unique index** on `transaction_id`. Under simultaneous callbacks for a new payment, `SELECT ... FOR UPDATE` locks zero existing rows and can allow duplicate `Transaction` and `Subscription` creation.
2. **No Server-Side Payment Intent Binding:** `generateSession()` does not persist a `PENDING` transaction or intent record in the database. All four callbacks rely on provider-echoed metadata (`client_reference_id`, `reference_id`, `notes`, `metadata`) rather than reconciling against a server-stored pending record.
3. **Razorpay `notes` Source & Config Fallback Bugs:** `RazorpayPaymentController::paymentSuccess()` reads `user_id`/`plan_id`/`expected_amount` from `$payment['notes']` instead of the server-created `$razorpayOrder['notes']`, and does not cross-check `$razorpayOrder['amount']`/`currency`. Additionally, fallback config keys mismatch `config/payment.php` and `config/services.php` for both Razorpay and Paystack.
4. **Zero Signed Asynchronous Webhooks:** None of the four gateways implement signed webhook endpoints; dropped browser redirects result in charged customers without active subscriptions, and refunds/disputes/async settlements are unhandled.
5. **Test Coverage Gaps:** PayPal and Paystack lack positive settlement, amount-tamper, currency-mismatch, replay, and cross-user tests; Razorpay lacks amount-tamper, currency-mismatch, `order_id`-mismatch, replay, and cross-user tests; no real sandbox verification has been executed.

---

## 2. Cross-Gateway 10-Point Verification Matrix

| # | Verification Criterion | Stripe | PayPal | Razorpay | Paystack | Notes |
| :-: | :--- | :-: | :-: | :-: | :-: | :--- |
| 1 | Amount generated exclusively from DB plan data | **PASS** | **PASS** | **PASS** | **PASS** | All 4 call `SubscriptionRepository::calculatePayableAmount($plan, Auth::id())` and reject `<= 0`. |
| 2 | Expected currency validated correctly | **PASS** | **PASS** | **PASS** | **PASS** | Case-normalized comparison against `$plan->currency->code ?? 'USD'`. |
| 3 | Official server-side verification mechanism used | **PASS** | **PASS** | **PARTIAL** | **PASS** | Stripe `Session::retrieve`, PayPal `capturePaymentOrder`, Paystack `transaction->verify`. Razorpay fetches payment & order + HMAC, but trusts `$payment['notes']` over `$razorpayOrder['notes']`. |
| 4 | Callback IDs bound to server-created DB transaction | **FAIL** | **FAIL** | **FAIL** | **FAIL** | No `PENDING` DB record is created in `generateSession()`; binding relies only on provider metadata. |
| 5 | Subscription ownership verified | **PARTIAL** | **PARTIAL** | **PARTIAL** | **PARTIAL** | Owner comes from provider metadata; cross-user reuse of an existing `Transaction` is blocked (`user_id` check). Not bound to a server-stored pending intent. |
| 6 | Replay protection correct under concurrent requests | **PARTIAL** | **PARTIAL** | **PARTIAL** | **PARTIAL** | Sequential replay is idempotent (`lockForUpdate` + `Subscription::where('transaction_id', ...)`). **Concurrent first-arrival race** remains because no DB `UNIQUE` index exists on `transactions(transaction_id, type)` or `subscriptions(transaction_id)`. |
| 7 | Failed / pending / cancelled / incomplete cannot activate | **PASS** | **PASS** | **PASS** | **PASS** | Strictly requires `paid`+`complete` (Stripe), `COMPLETED` (PayPal), `captured` (Razorpay), `success` (Paystack). Failed routes only redirect. |
| 8 | Single successful transaction cannot activate multiple subscriptions | **PARTIAL** | **PARTIAL** | **PARTIAL** | **PARTIAL** | Blocked sequentially in `SubscriptionRepository` (`$alreadyUsed`) and controllers, but lacks DB `UNIQUE` constraint on `subscriptions.transaction_id` for concurrent races. |
| 9 | Provider-specific signature & amount units handled correctly | **PARTIAL** | **PARTIAL** | **PARTIAL** | **PARTIAL** | Stripe/Razorpay/Paystack multiply `* 100` unconditionally (breaks zero-decimal currencies like JPY/KRW). PayPal allows `0.01` float tolerance instead of integer cents. Razorpay HMAC is constant-time `hash_equals`. |
| 10 | Errors and logs free from sensitive credentials | **PASS** | **PASS** | **PASS** | **PARTIAL** | No secrets logged or returned in callbacks. `PaystackPaymentController::generateSession()` returns raw `$e->getMessage()` to client (line 79). |

---

## 3. Gateway-by-Gateway Detailed Findings

### 3.1 Stripe (`app/Http/Controllers/StripePaymentController.php`)

**Confirmed Implementation Details:**
- **Session Creation (`generateSession`, lines 28–87):** Validates `plan_id` (`exists:plans,id`), rejects malformed `amount`, computes authoritative amount via `SubscriptionRepository::calculatePayableAmount($plan, Auth::id())`, rejects `payable_amount <= 0`, converts to minor units (`(int) round($pricing['payable_amount'] * 100)`), and embeds `user_id`, `plan_id`, `expected_amount`, `currency`, and `stores` into `client_reference_id`.
- **Callback Verification (`paymentSuccess`, lines 94–183):**
  - Retrieves session server-side via `Session::retrieve($sessionIdParam)`.
  - Requires `$sessionID` non-empty, `payment_status === 'paid'`, and `status === 'complete'`.
  - Validates `$actualAmountMinor > 0`, `$actualAmountMinor === $expectedAmountMinor`, and `strtoupper($sessionData->currency) === $expectedCurrency`.
  - Wraps transaction & subscription creation in `DB::transaction()` with `lockForUpdate()` on `Transaction::where('transaction_id', $sessionID)->where('type', Subscription::TYPE_STRIPE)`.
  - Blocks cross-user reuse (`(int) $existingTx->user_id !== (int) $user->id`) and passes `'verified_gateway_payment' => true`.
- **Sufficiency of Server-Side Session Retrieval:** Server-side `Session::retrieve()` is cryptographically authentic (direct HTTPS call to Stripe using the secret key) and is sufficient for synchronous card payments where the user completes the redirect. It is **not sufficient** for asynchronous payment methods (SEPA, ACH, bank debits), dropped browser redirects, or post-payment events (refunds, disputes).

**Missing / Risky Mechanisms (Stripe):**
1. **No DB Unique Index** on `transactions(transaction_id, type)` or `subscriptions(transaction_id)` → concurrent callback race condition.
2. **No Server-Side Pending Record:** `session->id` is not persisted during `generateSession()`; `paymentSuccess()` cannot verify that `session_id` was generated by this application's checkout flow (only that it exists in the Stripe account).
3. **`client_reference_id` Length Risk:** Stripe caps `client_reference_id` at 200 characters; large `stores` arrays JSON-encoded inside `client_reference_id` can fail session creation. Stripe's `metadata` map (or a DB pending intent ID) should be used instead.
4. **Zero-Decimal Currencies:** `* 100` is applied unconditionally; zero-decimal currencies (e.g., JPY) will be overcharged by 100×.
5. **No Stripe Webhook** (`checkout.session.completed`, `checkout.session.async_payment_succeeded`, `charge.refunded`).

---

### 3.2 PayPal (`app/Http/Controllers/PaypalPaymentController.php`)

**Confirmed Implementation Details:**
- **Session Creation (`generateSession`, lines 28–99):** Validates `plan_id`, computes server-side pricing, checks `getPayPalSupportedCurrencies()`, uses plan currency (fixing the prior hardcoded `'usd'` bug), formats decimal amount `number_format(..., 2, '.', '')`, and sends `intent => 'CAPTURE'` to PayPal Orders v2.
- **Callback Verification (`paymentSuccess`, lines 109–208):**
  - Performs server-side capture via `$provider->capturePaymentOrder($token)` (Srmklive PayPal SDK).
  - Checks `$orderStatus === 'COMPLETED'` and `$captureStatus === 'COMPLETED'`.
  - Extracts capture amount (`$capture['amount']['value']`) and currency (`$capture['amount']['currency_code']`) and compares against expected amount & plan currency.
  - Enforces `DB::transaction()` + `lockForUpdate()` + cross-user check + `'verified_gateway_payment' => true`.

**Missing / Risky Mechanisms (PayPal):**
1. **Capture Resource Presence Fallback (line 137):** `$captureStatus = strtoupper((string) ($capture['status'] ?? $orderStatus));` falls back to `$orderStatus` if `purchase_units[0]['payments']['captures'][0]` is missing. While line 155 (`$actualAmount <= 0`) indirectly blocks an absent capture, the code should explicitly require `is_array($capture) && !empty($capture['id'])` and persist/verify the capture ID in addition to the order ID.
2. **`reference_id` 256-Char Limit (line 83):** PayPal Orders v2 enforces a 256-character max on `purchase_units[].reference_id`. Storing JSON metadata with a `stores` array risks order creation failure.
3. **Float Tolerance (line 162):** `abs($actualAmount - $expectedAmount) > 0.01` permits a 1-cent discrepancy instead of exact minor-unit equality.
4. **Hardcoded Link Index (line 98):** `$order['links'][1]['href']` assumes index `1` is always the `approve` link and does not check if `$provider->createOrder($data)` returned a PayPal error payload.
5. **No DB Unique Index / No Pending Order Record / No PayPal Webhook** (`PAYMENT.CAPTURE.COMPLETED`, `PAYMENT.CAPTURE.REFUNDED`, `CHECKOUT.ORDER.APPROVED`).

---

### 3.3 Razorpay (`app/Http/Controllers/RazorpayPaymentController.php`)

**Confirmed Implementation Details:**
- **Session Creation (`generateSession`, lines 30–83):** Computes server-side amount in minor units, fixes the prior `razorpay_secret` empty check, creates a server-side Razorpay Order with `amount`, `currency`, and `notes` (`plan_id`, `stores`, `expected_amount`, `currency`, `user_id`, `email`).
- **Callback Verification (`paymentSuccess`, lines 94–187):**
  - Route `/razorpay/success` is CSRF-exempt in `VerifyCsrfToken.php` (required for Razorpay form POST redirect).
  - Requires `razorpay_payment_id`, `razorpay_order_id`, and `razorpay_signature`.
  - Verifies HMAC-SHA256 using constant-time `hash_equals(hash_hmac('sha256', $orderId . '|' . $paymentId, $razorpaySecret), $providedSig)`.
  - Fetches both `$payment` and `$razorpayOrder` server-side from Razorpay API.
  - Checks `$payment['order_id'] === $orderId` and `$payment['status'] === 'captured'`.
  - Verifies `$actualAmountMinor === $expectedAmountMinor` and `$actualCurrency === $expectedCurrency`.
  - Enforces `DB::transaction()` + `lockForUpdate()` + cross-user check + `'verified_gateway_payment' => true`.

**Missing / Risky Mechanisms (Razorpay):**
1. **Reads `notes` from `$payment` Instead of `$razorpayOrder` (line 127):**
   - `$notes = $payment['notes'] ?? [];` trusts payment-level notes instead of `$razorpayOrder['notes']`.
   - In Razorpay Checkout, client-side options can supply payment `notes`. Although `order.notes` is strictly server-created, the callback should read `user_id`, `plan_id`, `expected_amount`, and `stores` from **`$razorpayOrder['notes']`** and additionally assert `$razorpayOrder['amount'] === $payment['amount']` and `$razorpayOrder['currency'] === $payment['currency']`.
2. **Broken `.env` Config Fallback (lines 52–53, 99–100):**
   - Controller reads `config('services.razorpay.secret')` and `config('services.razorpay.key')`.
   - `config/services.php` has **no `razorpay` entry**; Razorpay credentials are defined in `config/payment.php` (`config('payment.razorpay.key')` and `config('payment.razorpay.secret')`). If DB `SadminSetting` is empty, `.env` fallback silently resolves to `null`.
3. **No DB Unique Index / No Pending Order Record / No Zero-Decimal Handling / No Razorpay Webhook** (`payment.captured`, `order.paid`, `refund.created`).

---

### 3.4 Paystack (`app/Http/Controllers/PaystackPaymentController.php`)

**Confirmed Implementation Details:**
- **Session Creation (`generateSession`, lines 28–81):** Computes server-side minor units, generates cryptographically random reference (`'paystack_' . bin2hex(random_bytes(8))`), initializes transaction via Paystack API with `amount`, `currency`, `reference`, `callback_url`, and `metadata`.
- **Callback Verification (`paymentSuccess`, lines 92–176):**
  - Verifies `$reference` server-side via `$paystack->transaction->verify(['reference' => $reference])`.
  - Requires `$tranx->status` truthy and `strtolower($tranx->data->status) === 'success'`.
  - Validates `$actualAmountMinor > 0`, `$actualAmountMinor === $expectedAmountMinor`, and `$actualCurrency === $expectedCurrency`.
  - Enforces `DB::transaction()` + `lockForUpdate()` + cross-user check + `'verified_gateway_payment' => true`.

**Missing / Risky Mechanisms (Paystack):**
1. **Reference Echo & Binding Not Checked:** `paymentSuccess()` does not assert `($tranx->data->reference ?? '') === $reference`, nor is `$reference` stored in DB at `generateSession()` time to bind the callback to an initiated checkout.
2. **Broken `.env` Config Fallback (lines 49, 100):**
   - Controller reads `config('paystack.secretKey')`, but there is **no `config/paystack.php`** file; Paystack credentials live in `config/services.php` (`config('services.paystack.secret')`).
3. **Raw Exception Message Returned to Client (line 79):** `catch (Exception $e) { return $this->sendError($e->getMessage()); }` in `generateSession()` exposes raw Paystack/Guzzle exception strings to the API caller.
4. **No DB Unique Index / No Zero-Decimal Handling / No Paystack Webhook** (`charge.success`).

---

### 3.5 Shared Persistence & Repository Layer (`SubscriptionRepository`, `Transaction`, `Subscription`, Schema)

**Confirmed Implementation Details:**
- `SubscriptionRepository::calculatePayableAmount()` computes authoritative plan price & proration strictly from DB `Plan` and `Subscription` rows, with `max(1, $start->diffInDays($end))` division-by-zero protection.
- `SubscriptionRepository::createSubscription()` enforces:
  - `TYPE_FREE` rejected if `plan->price > 0` (unless `admin_assigned`).
  - `TYPE_MANUAL` forced to `PENDING` + `is_paid = 0`.
  - Gateway types require `verified_gateway_payment === true` + existing `Transaction::PAID` owned by `$user_id` + not already attached to any `Subscription`.
  - Previous `ACTIVE` subscriptions deactivated atomically only when the new subscription is `ACTIVE`.

**Schema & Concurrency Gaps Confirmed via `SHOW INDEX`:**
- `transactions` table has **only**: `PRIMARY(id)`, `transactions_tenant_id_foreign`, `transactions_user_id_foreign`.
  - **Missing:** `UNIQUE KEY transactions_provider_tx_unique (transaction_id, type)`.
- `subscriptions` table has **only**: `PRIMARY(id)`, `subscriptions_user_id_foreign`, `subscriptions_plan_id_foreign`, `subscriptions_transaction_id_foreign` (non-unique).
  - **Missing:** `UNIQUE KEY subscriptions_transaction_id_unique (transaction_id)`.
- Without these unique constraints, two simultaneous callback requests for the same new provider transaction ID can both pass the `lockForUpdate()` query (which locks 0 rows when the row does not yet exist) and insert duplicate `Transaction` and `Subscription` records.
- **Silent Exception Swallowing:** All 4 `paymentSuccess()` handlers catch `\Throwable`/`Exception` and redirect to `/app/user/payment-failed?status=false` with zero `Log::warning`/`Log::error` instrumentation (making production payment reconciliation blind if a valid paid callback fails due to a DB or validation error).

---

## 4. Webhook Readiness Gap Report

**Current State:** **0 of 4 gateways** have webhook endpoints implemented in `routes/api.php` or `routes/web.php`.

### Required Webhook Architecture (Not Implemented in This Audit)

| Gateway | Required Endpoint | Signature Verification Mechanism | Core Events to Handle | Idempotency Key |
| :--- | :--- | :--- | :--- | :--- |
| **Stripe** | `POST /api/webhooks/stripe` | `Stripe\Webhook::constructEvent($rawBody, $sigHeader, $webhookSecret)` (HMAC-SHA256 + timestamp tolerance) | `checkout.session.completed`, `checkout.session.async_payment_succeeded`, `checkout.session.async_payment_failed`, `charge.refunded` | `event.id` + `session.id` |
| **PayPal** | `POST /api/webhooks/paypal` | Call PayPal `POST /v1/notifications/verify-webhook-signature` with `PAYPAL-TRANSMISSION-ID`, `PAYPAL-TRANSMISSION-TIME`, `PAYPAL-CERT-URL`, `PAYPAL-AUTH-ALGO`, `PAYPAL-TRANSMISSION-SIG`, `webhook_id`, and raw body | `PAYMENT.CAPTURE.COMPLETED`, `PAYMENT.CAPTURE.DENIED`, `PAYMENT.CAPTURE.REFUNDED`, `PAYMENT.CAPTURE.REVERSED` | `event.id` + `resource.id` (capture ID) |
| **Razorpay** | `POST /api/webhooks/razorpay` | `hash_equals(hash_hmac('sha256', $rawBody, $webhookSecret), $request->header('X-Razorpay-Signature'))` | `payment.captured`, `order.paid`, `payment.failed`, `refund.created` | `X-Razorpay-Event-Id` + `payment.id` |
| **Paystack** | `POST /api/webhooks/paystack` | `hash_equals(hash_hmac('sha512', $rawBody, $paystackSecret), $request->header('x-paystack-signature'))` | `charge.success`, `refund.processed` | `event` + `data.reference` / `data.id` |

### Required Reconciliation & Storage Controls for Webhooks
1. **Dedicated `webhook_events` table** with `UNIQUE(provider, event_id)` to deduplicate retried deliveries.
2. **DB Unique Constraints** on `transactions(transaction_id, type)` and `subscriptions(transaction_id)` so simultaneous browser redirect + webhook delivery converge cleanly to exactly one `Transaction` and one `Subscription`.
3. **Pending Payment Intent Record** created in `generateSession()` (`status = Transaction::UNPAID`, storing `user_id`, `plan_id`, `expected_amount`, `currency`, `stores`, `provider_reference`) and transitioned atomically `UNPAID -> PAID` upon either verified redirect or verified webhook.
4. **Raw Body Verification & No Auth/CSRF Middleware:** Webhook routes must bypass Sanctum and CSRF, verify cryptographic signatures against `$request->getContent()` before JSON decoding, and return `200 OK` idempotently for already-processed events.
5. **Refund / Chargeback Handling:** Transition affected subscription or flag for Super Admin review when `charge.refunded` / `PAYMENT.CAPTURE.REFUNDED` / `refund.created` arrives.

---

## 5. Test Coverage Gap Analysis (`tests/Feature/SubscriptionAndPaymentSecurityTest.php`)

### 5.1 What Is Covered vs. What Is Missing

| Test Category | Current Status | Details |
| :--- | :---: | :--- |
| **Unit / Feature Test Coverage (Server Logic)** | **Strong** | 9 feature tests verify Free plan eligibility/idempotency, manual-forced-PENDING, spoofed `status`/`is_paid`/`user_id`, `calculatePayableAmount()`, `CheckSubscription` expired GET/write blocking + allowlist, Super Admin unlimited `-1` approval, and payment secret masking. |
| **Mocked Provider Responses — Stripe** | **Good** | Tests unpaid session, tampered amount (`100` vs `9900`), currency mismatch (`eur`), valid paid activation, replay idempotency, cross-user transaction reuse, and cancelled redirect. |
| **Mocked Provider Responses — Razorpay** | **Partial** | Tests invalid HMAC signature rejection and valid HMAC + captured activation. **Missing:** tampered amount, currency mismatch, `order_id` mismatch, non-captured status (`authorized`/`failed`), replay idempotency, cross-user reuse. |
| **Mocked Provider Responses — PayPal** | **Weak** | Tests only `PENDING` status rejection. **Missing:** valid `COMPLETED` capture activation, missing `captures[0]` array, tampered amount, currency mismatch, replay idempotency, cross-user reuse. |
| **Mocked Provider Responses — Paystack** | **Weak** | Tests only `failed` status rejection. **Missing:** valid `success` activation, tampered amount, currency mismatch, reference mismatch, replay idempotency, cross-user reuse. |
| **`generateSession()` Amount-Ignore Proof** | **Partial** | Verifies `422` on negative/non-numeric client amounts and `$0` free plan on Stripe. **Missing:** proof that submitting a tampered positive `amount` (e.g., `amount: 1`) still dispatches `9900` (`$99.00`) to each gateway SDK. |
| **Concurrency / Race Condition Tests** | **None** | No concurrent callback test; DB unique constraints not yet in place. |
| **Actual Sandbox Transaction Verification** | **None** | Zero real Stripe/PayPal/Razorpay/Paystack sandbox API calls executed (all 4 provider SDK calls are mocked at controller helper methods). |
| **Untested Production Integration Behavior** | **Untested** | Live SDK payload structures (e.g., Stripe `Session` object serialization, PayPal `createOrder` link ordering, Razorpay `Entity` object vs array access, Paystack `stdClass` metadata decoding), TLS/webhook delivery, dropped redirects, and zero-decimal currencies. |

---

## 6. Sandbox Testing Checklist (Pre-Production Manual Verification)

Before enabling live payments in production, execute the following in **sandbox/test mode only** (using test API keys, never live cards):

- [ ] **Stripe Test Mode:**
  - [ ] Initiate checkout for a paid plan with a modified browser payload (`amount: 1`); confirm Stripe Checkout page displays the exact DB plan price and currency.
  - [ ] Complete payment with test card `4242 4242 4242 4242`; confirm redirect to `/app/user/payment-success?status=true`, 1 `Transaction (PAID)`, and 1 `Subscription (ACTIVE)`.
  - [ ] Refresh `/stripe/payment-success?session_id=...` twice; confirm no duplicate `Transaction` or `Subscription`.
  - [ ] Cancel at Stripe Checkout; confirm redirect to `/app/user/payment-failed?status=false` and 0 activated subscriptions.
  - [ ] Test with a multi-store tenant (10+ stores) to confirm `client_reference_id` does not exceed Stripe's 200-char limit.
- [ ] **PayPal Sandbox:**
  - [ ] Create order for a paid USD plan; confirm `$order['links']` resolves the `approve` URL and shows exact DB price.
  - [ ] Approve and return to `/paypal/paypal-success?token=...`; confirm `capturePaymentOrder()` succeeds, capture status is `COMPLETED`, and 1 `Subscription (ACTIVE)` is created.
  - [ ] Replay `/paypal/paypal-success?token=...`; confirm PayPal `ORDER_ALREADY_CAPTURED` or local idempotency does not create duplicates or break state.
  - [ ] Cancel at PayPal; confirm no activation.
- [ ] **Razorpay Test Mode:**
  - [ ] Create order; confirm order amount (paise/cents) and currency match DB plan, and verify `SadminSetting` vs `.env` key resolution.
  - [ ] Complete test payment; confirm HMAC-SHA256 passes, `payment.fetch()` + `order.fetch()` succeed without PHP 8 `Entity` array/object errors, and 1 `Subscription (ACTIVE)` is created.
  - [ ] Replay POST `/razorpay/success` with the same payload; confirm idempotency.
  - [ ] Tamper 1 character of `razorpay_signature`; confirm rejection.
- [ ] **Paystack Test Mode:**
  - [ ] Initialize transaction; confirm Paystack hosted page displays exact DB plan price and currency.
  - [ ] Complete test payment; confirm `/paystack/payment-success?reference=...` verifies `status === 'success'` and activates 1 `Subscription (ACTIVE)`.
  - [ ] Replay `/paystack/payment-success?reference=...`; confirm idempotency.
  - [ ] Abandon/fail test payment; confirm no activation.

---

## 7. Remaining Security & Reliability Risks (Prioritized)

| Severity | Finding | Affected Area | Recommended Remediation (Next Phase) |
| :---: | :--- | :--- | :--- |
| **High** | Missing DB `UNIQUE` constraints on `transactions(transaction_id, type)` and `subscriptions(transaction_id)` allow duplicate activation under concurrent callbacks | MySQL schema / all 4 gateways | Add migration with `UNIQUE(transaction_id, type)` on `transactions` and `UNIQUE(transaction_id)` on `subscriptions`; handle `QueryException` (`23000`) idempotently. |
| **High** | No signed asynchronous webhooks across all 4 gateways (dropped redirect = paid customer with no subscription; refunds/disputes unhandled) | Routes + 4 new webhook controllers | Implement signed webhook endpoints with `webhook_events` deduplication table and shared reconciliation service. |
| **Medium** | No server-side `PENDING` payment intent persisted during `generateSession()` | All 4 gateways | Persist a `PENDING` `Transaction` (or `payment_intents`) row on session creation and bind callback verification to that record's `user_id`, `plan_id`, `expected_amount`, `currency`, and `reference`. |
| **Medium** | Razorpay callback reads `notes` from `$payment` instead of server-created `$razorpayOrder` and does not cross-check `$razorpayOrder['amount']`/`currency` | `RazorpayPaymentController.php:127-143` | Read metadata from `$razorpayOrder['notes']` and assert `$razorpayOrder['amount'] === $payment['amount']` and `$razorpayOrder['currency'] === $payment['currency']`. |
| **Medium** | Broken `.env` fallback config keys (`services.razorpay.*` vs `payment.razorpay.*`; `paystack.secretKey` vs `services.paystack.secret`) | `RazorpayPaymentController`, `PaystackPaymentController` | Align fallback config lookups with actual `config/payment.php` and `config/services.php` keys. |
| **Medium** | Unconditional `* 100` minor-unit conversion breaks zero-decimal currencies (JPY, KRW, VND, etc.) | Stripe, Razorpay, Paystack | Use a currency-aware minor-unit multiplier helper (`1` for zero-decimal, `100` for two-decimal, `1000` for three-decimal). |
| **Low** | `client_reference_id` (Stripe, 200 chars) and `reference_id` (PayPal, 256 chars) store JSON with `stores` arrays; PayPal link index `[1]` hardcoded; PayPal uses `0.01` float tolerance; Paystack returns raw `$e->getMessage()` in `generateSession()` | Stripe, PayPal, Paystack | Store a compact DB intent ID in provider reference fields; locate PayPal `approve` link by `rel === 'approve'`; compare PayPal amounts in integer cents; sanitize Paystack error responses and add structured server-side failure logging (without secrets). |

---

## 8. Final Verdict

### **Verdict: PARTIAL**

**Justification:**
- **What Passes:** Core Phase A3 security hardening is solid for single-request synchronous flows — free-plan self-activation is closed, server-side pricing is enforced across all 4 gateways, unverified/failed/tampered callbacks are rejected, Razorpay HMAC-SHA256 is verified in constant time, `CheckSubscription` blocks expired GET/write access, and payment secrets are masked.
- **Why Not PASS:** Concurrent callback replay protection is incomplete without database `UNIQUE` indexes, Razorpay reads `notes` from `$payment` rather than `$razorpayOrder`, `.env` fallbacks for Razorpay and Paystack reference nonexistent config keys, no server-side pending intent record binds `generateSession()` to `paymentSuccess()`, signed asynchronous webhooks are absent across all 4 gateways, and PayPal/Paystack/Razorpay test suites lack full positive/tamper/replay/cross-user and sandbox verification.

---

## 9. Safety & Scope Confirmation

- Zero application code files modified.
- Zero `.env`, credential, or database modifications.
- Zero external payment transactions or sandbox/live API calls performed.
- Zero production SSH, API, or database access.
- Zero git commits, pushes, or deployments.
