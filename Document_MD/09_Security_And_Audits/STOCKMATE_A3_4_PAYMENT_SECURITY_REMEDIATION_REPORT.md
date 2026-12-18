# StockMate — Phase A3.4: Payment Security Findings Remediation Report

- **Project:** `/Users/macminim4/Projects/digital-inventory-with-pos`
- **Date:** 2026-11-24
- **Mode:** Local Development Only (no production access, no `.env` changes, no real/sandbox payments, no commits/pushes/deployments)
- **Explicit Verdict:** **PARTIAL** *(All 5 A3.3 findings F-01 through F-05 are remediated and verified with 78/78 passing tests + clean frontend production build; live production readiness remains `PARTIAL` until sandbox provider verification, production webhook credential provisioning, and refund/dispute revocation policy sign-off are completed.)*

---

## 1. A3.3 Findings & Resolutions

| Finding | Severity | Resolution Status | Summary of Fix |
| :---: | :---: | :---: | :--- |
| **F-01** | High | **Fixed & Verified** | Replaced upfront `processed` claim with explicit state machine (`received` → `processing` → `processed` \| `failed`) + `attempts` & `last_error`. External verification runs before DB locks; transient settlement failures mark `failed` so provider retries succeed cleanly, while `processed` and in-flight `processing` duplicates return `200 duplicate_ignored`. Also fixed `Stripe\StripeObject::toArray()` metadata extraction. |
| **F-02** | High | **Fixed & Verified** | Relaxed `required_if:*_enabled,1` when a secret already exists in `SadminSetting` so blank `''` or `'********'` saves preserve existing secrets. Added platform-level management & masking (`*_configured` indicators, never plaintext) for `stripe_webhook_secret`, `razorpay_webhook_secret`, and `paypal_webhook_id`. Stripped webhook keys from tenant `API\SettingAPIController::index()`. Guarded `.env` writes in `SadminSettingRepository` during automated testing. |
| **F-03** | High | **Fixed & Verified** | Removed hardcoded `currency: "INR"` from `resources/pos/src/store/action/plansAction.js`. Updated `RazorpayPaymentController::generateSession()` to return publishable `key`, `currency`, `amount`, `razorpayOrder`, and `intent_ref` (never secret). Added safe guard for missing session data and passed `order_id` on `/razorpay/failed?order_id=...`. Rebuilt production bundle cleanly. |
| **F-04** | Medium | **Fixed & Verified** | Moved `QueryException` duplicate-key collision recovery **outside** `DB::transaction()` so the failed transaction rolls back cleanly before executing a fresh-transaction locking current read (`lockForUpdate()`). Restricted recovery strictly to MySQL `1062` collisions on `transactions_transaction_id_type_unique` / `subscriptions_transaction_id_unique`, rethrowing unrelated `23000` errors (e.g., FK `1452`). |
| **F-05** | Medium | **Fixed & Verified** | Added `payment_lifecycle_events` table + `PaymentLifecycleService` + signed webhook handlers across Stripe, PayPal, Razorpay, and Paystack for `partial_refund`, `full_refund`, `reversed_payment`, `chargeback`, `dispute_opened`, `dispute_won`, and `dispute_lost`. Enforces captured-amount ceiling, deduplicates events/refund IDs, preserves original financial history, handles out-of-order dispute events, flags `requires_admin_review = true`, and does **not** auto-revoke subscriptions. |

---

## 2. Files Modified & Created

### Created Files
| File | Purpose |
| :--- | :--- |
| `database/migrations/2026_11_24_143000_create_payment_lifecycle_events_table.php` | Reversible migration adding `attempts`/`last_error` to `payment_webhook_events` and creating `payment_lifecycle_events` with unique dedup constraints |
| `app/Models/PaymentLifecycleEvent.php` | Model & constants for refund, chargeback, dispute, and reversal lifecycle tracking |
| `app/Services/PaymentLifecycleService.php` | Transactional refund & dispute ledger with captured-amount ceiling, dedup, out-of-order guards, and Super Admin review flagging |
| `tests/Feature/PaymentRemediationA34Test.php` | Focused regression suite covering all 5 findings (F-01 through F-05) |

### Modified Files
| File | Purpose |
| :--- | :--- |
| `app/Models/PaymentWebhookEvent.php` | Added `STATUS_RECEIVED`, `STATUS_PROCESSING`, `STATUS_PROCESSED`, `STATUS_FAILED`, `attempts`, and `last_error` |
| `app/Http/Controllers/PaymentWebhookController.php` | Implemented F-01 retryable state machine, F-05 refund/dispute webhook handlers for all 4 providers, and safe `StripeObject::toArray()` extraction |
| `app/Services/PaymentIntentService.php` | Implemented F-04 post-rollback fresh-transaction locking collision recovery and strict payment-index `1062` filtering |
| `app/Http/Controllers/Sadmin/SadminSettingAPIController.php` | Implemented F-02 masked webhook secret indicators and existing-secret-aware validation |
| `app/Repositories/SadminSettingRepository.php` | Added webhook secret allowlisting/preservation, Paystack/webhook `.env` sync mapping, and `testing` env guard |
| `app/Http/Controllers/API/SettingAPIController.php` | Added webhook secret keys to tenant settings stripping list |
| `app/Http/Controllers/RazorpayPaymentController.php` | Included publishable `key` and `intent_ref` in `generateSession()` response |
| `resources/pos/src/store/action/plansAction.js` | Removed hardcoded `INR`, used backend `currency` & `key`, guarded missing session data, passed `order_id` on `/razorpay/failed` |
| `public/js/app.js`, `public/mix-manifest.json` | Recompiled frontend production bundle (`npm run production`) |

---

## 3. Database Changes & Migration Safety

- **Migration:** `2026_11_24_143000_create_payment_lifecycle_events_table.php`
  - Adds `attempts` (`unsignedSmallInteger`, default `1`) and `last_error` (`text`, nullable) to `payment_webhook_events`.
  - Creates `payment_lifecycle_events` with `UNIQUE(provider, provider_event_id)` and `UNIQUE(provider, provider_lifecycle_id, lifecycle_type)`, preserving original `transactions` and `subscriptions` via nullable `ON DELETE SET NULL` foreign keys.
- **Reversibility Verified Locally:** Executed `migrate` → `migrate:rollback --step=1` → `migrate` with `0` errors.
- **Historical Data Preserved:** Zero existing users, stores, subscriptions, or transactions were modified or deleted.

---

## 4. Webhook Lifecycle Design (F-01)

1. **External Verification First:** Signature verification (`Stripe\Webhook::constructEvent`, `Razorpay\Api\Utility::verifyWebhookSignature`, Paystack HMAC-SHA512, PayPal `verifyWebHook`) executes **before** opening any DB transaction or acquiring row locks. Missing secrets or invalid signatures fail closed (`400`).
2. **Claim / Retry Gate (`beginWebhookProcessing`):**
   - Locks existing `(provider, event_id)` row (`lockForUpdate()`).
   - `STATUS_PROCESSED` or `STATUS_PROCESSING` → returns `null` (`200 duplicate_ignored`).
   - `STATUS_FAILED` or `STATUS_RECEIVED` → transitions to `STATUS_PROCESSING`, increments `attempts`, clears `last_error`, and allows safe retry.
   - New event → inserts `STATUS_PROCESSING` (`attempts = 1`); concurrent insert hitting `UNIQUE(provider, event_id)` returns `null` cleanly.
3. **Completion / Failure Recording:**
   - Success → `STATUS_PROCESSED` + `processed_at`.
   - Failure → `STATUS_FAILED` + truncated `last_error` + `422` response so provider retries and succeeds on next delivery.

---

## 5. Refund & Dispute Lifecycle Implementation (F-05)

- **Tracked Types:** `partial_refund`, `full_refund`, `reversed_payment`, `chargeback`, `dispute_opened`, `dispute_won`, `dispute_lost`.
- **Provider Events Wired:**
  - **Stripe:** `charge.refunded`, `charge.dispute.created`, `charge.dispute.closed`
  - **PayPal:** `PAYMENT.CAPTURE.REFUNDED`, `PAYMENT.CAPTURE.REVERSED`, `CUSTOMER.DISPUTE.CREATED`, `CUSTOMER.DISPUTE.RESOLVED`
  - **Razorpay:** `refund.created`, `refund.processed`, `payment.dispute.created`, `payment.dispute.won`, `payment.dispute.lost`
  - **Paystack:** `refund.processed`, `charge.dispute.create`, `charge.dispute.resolve`
- **Financial Integrity Controls:**
  - Sums prior refunded minor units for the original `Transaction` and rejects any refund causing `total_refunded > original_captured_minor`.
  - Records `partial_refund` when `total_refunded < original_captured_minor` and `full_refund` only when `total_refunded === original_captured_minor`.
  - Out-of-order guard prevents a late `dispute_opened`/`chargeback` from overwriting an already-recorded `dispute_won`/`dispute_lost`.
  - Original `Transaction` and `Subscription::ACTIVE` remain untouched; every record sets `requires_admin_review = true`.

---

## 6. Frontend Razorpay Changes (F-03)

- Updated `displayRazorpay()` in `resources/pos/src/store/action/plansAction.js`:
  - Validates `publishableKey`, `razorpayOrder`, `amount`, and `currency` before opening Razorpay Checkout (fails safely with error toast if missing).
  - Uses backend-provided `currency` (no hardcoded `"INR"`) and backend publishable `key` (fallback `process.env.MIX_RAZOR_KEY`).
  - Passes `order_id` on modal dismiss: `/razorpay/failed?order_id=${encodeURIComponent(razorpayOrder)}`.
  - Compiled cleanly with `npm run production` (exit code `0`).

---

## 7. Concurrency Recovery Behavior (F-04)

- `PaymentIntentService::settleIntent()` wraps the primary `DB::transaction()` in `try/catch (QueryException $e)`.
- On exception, Laravel rolls back the failed transaction completely **before** entering the `catch` block.
- `isPaymentIdempotencyUniqueCollision()` verifies MySQL error `1062` / `Duplicate entry` specifically against `transactions_transaction_id_type_unique` or `subscriptions_transaction_id_unique`; unrelated `23000` errors (such as FK `1452`) are immediately rethrown.
- `recoverAfterUniqueCollision()` opens a **fresh** `DB::transaction()` with `lockForUpdate()` current reads (bypassing stale `REPEATABLE READ` snapshots), verifies exact amount/currency, ownership (`user_id`), plan match (`plan_id`), and single-intent binding, and rejects any attempt to settle an already-paid intent with a different transaction ID.
- **Testing Limitation Note:** Automated tests simulate the `1062` collision via a mocked `insertPaidTransaction()` throwing a real MySQL `QueryException` against a pre-committed winning row; true multi-process / dual-connection concurrent MySQL stress testing was not performed in PHPUnit.

---

## 8. Test & Verification Results

- **Focused A3.4 Suite (`PaymentRemediationA34Test`):** **5/5 PASS (0.36s)**
  - `✓ f01 webhook transient settlement failure is retryable and succeeds on retry`
  - `✓ f02 payment settings preserve blank and masked secrets and enforce superadmin auth`
  - `✓ f03 razorpay session returns backend currency and publishable key and failed marks intent`
  - `✓ f04 unique collision recovery in fresh tx and unrelated errors not swallowed`
  - `✓ f05 refund and dispute lifecycle tracking without unauthorized revocation`
- **Full PHPUnit Suite (`php artisan test`):** **78/78 PASS (3.45s)**
  - Phase A1 (`CustomSearchFilterIsolationTest`): **5/5 PASS**
  - Phase A2 (`CrossTenantChildIdorTest`): **5/5 PASS**
  - Phase A3 (`SubscriptionAndPaymentSecurityTest`): **9/9 PASS**
  - Phase A3.2 (`PaymentGatewayHardeningTest`): **8/8 PASS**
  - Phase A3.4 (`PaymentRemediationA34Test`): **5/5 PASS**
  - All 46 pre-existing tests: **46/46 PASS**
- **PHP Syntax Lint (`php -l`):** All 11 modified/created PHP files passed with `0` errors.
- **Frontend Build (`npm run production`):** Passed (exit code `0`).
- **Environment & DB Hygiene:**
  - `.env` untouched (`git status --short .env` empty).
  - Leftover test tenants/users/intents/webhook_events/lifecycle_events: **0**.
  - Existing records preserved: `transactions: 0`, `subscriptions: 2`.

---

## 9. Remaining Business Policy Decisions

1. **Full Refund Subscription Policy:** Decide whether a confirmed `full_refund` or `reversed_payment` should automatically deactivate the tenant's active subscription or remain Super Admin-reviewed (`requires_admin_review = true`, current behavior).
2. **Dispute Lost / Chargeback Policy:** Decide whether `dispute_lost` should automatically suspend the tenant account/subscription or remain manual Super Admin review.
3. **Super Admin Review UI:** Add a Super Admin dashboard queue/view for `payment_lifecycle_events` where `requires_admin_review = true` and `reviewed_at IS NULL`.

---

## 10. Remaining Production Blockers

1. **No Real Sandbox Verification Executed:** All provider SDK calls and PayPal webhook verification were verified using mocked boundaries only (per strict local-only safety rules). End-to-end sandbox checkout + webhook tests must be run before enabling live gateways.
2. **No True Multi-Process Concurrency Benchmark:** Duplicate-key recovery was verified via simulated `1062` collision against a committed row, not dual-connection parallel HTTP load testing.
3. **Production Webhook Secrets & Pre-Migration Duplicate Check:** Production `STRIPE_WEBHOOK_SECRET`, `RAZORPAY_WEBHOOK_SECRET`, and `PAYPAL_WEBHOOK_ID` must be configured, and production `transactions`/`subscriptions` must be checked for legacy duplicates before running `php artisan migrate --force`.

---

## 11. Explicit Verdict

### **Verdict: PARTIAL**

- **A3.3 Remediation (F-01, F-02, F-03, F-04, F-05) & Local Verification:** **PASS** (78/78 PHPUnit tests passing, clean frontend production build, reversible migrations verified, zero regressions).
- **Production Live-Payment Readiness:** **PARTIAL** (pending real provider sandbox verification, production webhook secret provisioning, and business sign-off on refund/dispute subscription revocation policy).
