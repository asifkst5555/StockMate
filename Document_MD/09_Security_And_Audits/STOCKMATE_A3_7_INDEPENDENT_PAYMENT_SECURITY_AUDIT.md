# StockMate — Phase A3.7: Independent Payment Security Verification Audit

- **Project:** `/Users/macminim4/Projects/digital-inventory-with-pos`
- **Audit Mode:** Strict Read-Only Independent Source & Test Audit
- **Date:** 2026-11-24
- **Safety:** Zero application files, migrations, tests, config, `.env`, or database records modified; zero migrations/rollbacks executed; zero PHPUnit runs; zero external/sandbox payments; zero production access.

---

## 1. Executive Verdict

### **Verdict: PARTIAL**

- **Code-Level Remediation of A3.5 Findings (V-01 through V-06):** **Substantially Fixed** — **4 findings (`V-01`, `V-02`, `V-05`, `V-06`) are `VERIFIED FIXED` in source**, and **2 findings (`V-03`, `V-04`) are `PARTIALLY FIXED`** due to non-blocking operational/reconciliation gaps (`has_more=true` warning-only handling without a DB reconciliation flag; log-only dead-letter alerting with no active alert channel or admin recovery UI/CLI).
- **Production Live-Payment Readiness:** **NOT READY YET (`PARTIAL`)** — real provider sandbox verification, dual-connection MySQL concurrency verification, production webhook credential provisioning, and refund/dispute subscription revocation policy sign-off remain unexecuted.

---

## 2. V-01 Through V-06 Finding-by-Finding Assessment

| Finding | Severity | Audit Result | Source Evidence (Exact File & Lines) | Assessment & Remaining Risk |
| :---: | :---: | :---: | :--- | :--- |
| **V-01** | High | **VERIFIED FIXED** *(with Medium TOCTOU note N-01)* | `app/Http/Controllers/PaymentWebhookController.php:668-827`, `app/Models/PaymentWebhookEvent.php:12-56`, `config/payment.php:5-8` | Signature verification runs before DB locks; `beginWebhookProcessing()` locks via `lockForUpdate()`, rejects `processed`/`dead_letter`/active-lease, atomically reclaims expired leases (`locked_until <= now`) with a fresh 48-hex `processing_token` and incremented `attempts`. `markWebhookProcessed()` & `markWebhookFailed()` enforce fencing (`WHERE id = ? AND status = 'processing' AND processing_token = ?`). Downstream `PaymentIntentService` & `PaymentLifecycleService` are independently idempotent. |
| **V-02** | High | **VERIFIED FIXED** | `app/Http/Controllers/StripePaymentController.php:90-104, 186-200`, `app/Services/PaymentIntentService.php:108-119, 260-285`, `app/Services/PaymentLifecycleService.php:28-88`, `app/Http/Controllers/PaymentWebhookController.php:113-168` | `payment_intent_data.metadata` propagates `intent_ref`, `user_id`, `plan_id` to Stripe `PaymentIntent`/`Charge`/`Dispute`. `provider_payment_intent_id` (`pi_*`) is persisted on both `transactions` and `payment_intents` without modifying `transactions.transaction_id` (`cs_*`). `resolveStripeTransaction()` correlates `pi_*` → `intent_ref` → legacy `cs_*` and rejects mismatched/ambiguous references. |
| **V-03** | Medium | **PARTIALLY FIXED** | `app/Http/Controllers/PaymentWebhookController.php:178-295`, `app/Services/PaymentLifecycleService.php:95-198` | Iterates every item in `refunds.data`, deduplicates by `refund.id`, skips `failed`/`canceled`, never counts cumulative `amount_refunded` as a delta, enforces captured-amount ceiling, and supports `refund.created`/`charge.refund.updated`. **Gap (N-02):** When `refunds.has_more === true`, only a `Log::warning` is emitted and the webhook is marked `200 processed` with no DB reconciliation flag — risking a silently incomplete refund ledger if `refund.created` is not also subscribed. |
| **V-04** | Medium | **PARTIALLY FIXED** | `app/Http/Controllers/PaymentWebhookController.php:668-875`, `config/payment.php:5-8` | Configurable `max_attempts` (default `10`), `STATUS_DEAD_LETTER` + `dead_lettered_at`, permanent (`UnprocessableEntityHttpException` → `422 dead_letter`) vs. transient (`500 retryable_error`) distinction, preserved dead-letter rows, secret-free structured logs, and no public retry endpoint. **Gap (N-04):** Alerting is file-log only (`Log::error`), with no active alert channel (email/Slack/monitoring) and no admin UI/CLI recovery workflow. |
| **V-05** | Low | **VERIFIED FIXED** *(with Low legacy note N-05)* | `app/Http/Controllers/API/SettingAPIController.php:32-73`, `app/Repositories/SettingRepository.php:101-130` | `API\SettingAPIController::index()` and `update()` strip all 9 secret keys and return `*_configured` booleans only. `SettingRepository::updateSettings()` preserves blank/`********` tenant secrets, returns `Arr::except($settingInputArray, $tenantSecretKeys)`, and writes only to tenant-scoped `settings` (cannot touch `sadmin_settings`). Confirmed via codebase-wide grep that no alternate tenant endpoint exposes these keys. |
| **V-06** | Low | **VERIFIED FIXED** | `app/Http/Controllers/StripePaymentController.php:207-212`, `app/Http/Controllers/PaypalPaymentController.php:234-239`, `app/Http/Controllers/RazorpayPaymentController.php:234-239`, `routes/web.php:51-60` | All three public `/failed` routes are strictly read-only informational redirects (`redirect('/app/user/payment-failed?status=false')`) with zero DB writes; webhooks and 60m intent TTL remain authoritative. |

---

## 3. New Vulnerabilities & Risks Discovered

| ID | Severity | File & Lines | Technical Finding | Impact & Mitigation |
| :-: | :---: | :--- | :--- | :--- |
| **N-01** | **Medium** | `app/Http/Controllers/PaymentWebhookController.php:75-168, 775-827` | **Stale-Worker Pre-Side-Effect TOCTOU:** Fencing (`processing_token`) is checked on `markWebhookProcessed()`/`markWebhookFailed()` *after* `settleIntent()`/`recordRefund()` runs, not before. If Worker A pauses right after claiming, its lease expires, Worker B finishes, and Worker A resumes, Worker A still invokes `settleIntent()`/`recordRefund()`. | **Mitigated** by independent idempotency + `lockForUpdate()` + DB `UNIQUE` indexes inside `PaymentIntentService` and `PaymentLifecycleService` (cannot create duplicate subscriptions or refunds), so no financial corruption occurs, though Worker A performs redundant DB work. |
| **N-02** | **Medium** | `app/Http/Controllers/PaymentWebhookController.php:196-202` | **Silent Incomplete Ledger on `refunds.has_more = true`:** When Stripe returns >10 refunds on `charge.refunded` (`has_more = true`), the handler logs a warning and returns `200 processed` without persisting a `requires_reconciliation` DB flag. | **Can silently leave refund ledger incomplete** if `refund.created` webhooks are not also enabled in Stripe Dashboard. Recommend subscribing to `refund.created` as primary refund event AND persisting a `requires_reconciliation` flag when `has_more = true`. |
| **N-03** | **Low** | `app/Http/Controllers/PaymentWebhookController.php:859-869` | **`422` Response on Already-Dead-Lettered Events:** Returning `422` for `STATUS_DEAD_LETTER` causes providers (Stripe/PayPal/Razorpay/Paystack) to keep retrying the event for days even though StockMate will never reprocess it automatically. | Safe (no duplicate processing), but creates repeated error spikes in provider webhook dashboards. Consider returning `200 {"status":"dead_letter_recorded"}` once durably dead-lettered (or documenting `422` intentionally). |
| **N-04** | **Medium** | `app/Http/Controllers/PaymentWebhookController.php:717-722, 835-845` | **No Active Alerting or Admin Recovery Tooling:** Dead-letter events and `payment_lifecycle_events` (`requires_admin_review = true`) have no active alert notification (Slack/email/webhook), no Super Admin UI queue, and no Artisan replay/review command. | Dead-lettered payments or disputes can go unnoticed if `storage/logs/laravel.log` is not actively monitored. |
| **N-05** | **Low** | `app/Repositories/AdminRepository.php:412-420` | **Legacy Placeholder Secrets Seeded for New Tenants:** `AdminRepository` seeds dummy values (`stripe_secret`, `twillo_token`, `smtp_password`) into tenant `settings` on admin creation, causing `*_configured` booleans in `SettingAPIController` to return `true` for unconfigured tenants. | Pre-existing legacy behavior (not introduced in A3.6); cosmetic false-positive on `*_configured` indicators. |

---

## 4. Migration Safety Inspection

Inspected `database/migrations/2026_11_24_150000_add_webhook_lease_and_stripe_pi_correlation.php` (source-only; zero migration commands executed):

- **Nullable Historical Compatibility:** All 6 new columns (`processing_started_at`, `locked_until`, `processing_token`, `dead_lettered_at`, `payment_intents.provider_payment_intent_id`, `transactions.provider_payment_intent_id`) are `nullable()`.
- **Unique Index Duplicate Risk:** Safe on `2026_11_24_150000` because `provider_payment_intent_id` starts `NULL` on every pre-existing row, and MySQL InnoDB allows multiple `NULL`s in `UNIQUE(gateway, provider_payment_intent_id)` and `UNIQUE(type, provider_payment_intent_id)`.
- **Rollback Safety (Source Inspection):** `down()` drops `transactions_type_pi_unique`, `payment_intents_gateway_pi_unique`, and `pwe_status_locked_until_index` before dropping the corresponding columns — cleanly reversible with no FK conflicts.
- **Production Pre-Check Reminder:** Prior migration `2026_11_24_140000_add_unique_payment_idempotency_indexes.php` still requires a read-only duplicate check on production `transactions` and `subscriptions` before deployment (and will fail fast with `RuntimeException` if duplicates exist).

---

## 5. Test Quality Review & Verification Matrix

No PHPUnit tests were executed during A3.7 (read-only audit). Based on direct inspection of `PaymentRemediationA36Test.php`, `PaymentRemediationA34Test.php`, `PaymentGatewayHardeningTest.php`, and `SubscriptionAndPaymentSecurityTest.php`:

| Finding | Source-Code Verified | Automated Test Inspected (A3.6) | Mocked Provider Verified | Real MySQL Concurrency Verified | Real Sandbox Verified | Production Verified |
| :---: | :---: | :---: | :---: | :---: | :---: | :---: |
| **V-01** | **YES** | **YES** (`test_v01_and_v04_...`) | **YES** (Real Stripe HMAC) | **NO** (single-process simulation) | **NO** | **NO** |
| **V-02** | **YES** | **YES** (`test_v02_and_v03_...`) | **YES** (Mocked Checkout + Real HMAC) | **NO** | **NO** | **NO** |
| **V-03** | **YES** | **YES** (`test_v02_and_v03_...`) | **YES** (Real Stripe HMAC) | **NO** | **NO** | **NO** |
| **V-04** | **YES** | **YES** (`test_v01_and_v04_...`) | **YES** | **NO** | **NO** | **NO** |
| **V-05** | **YES** | **YES** (`test_v05_...`) | N/A | N/A | N/A | **NO** |
| **V-06** | **YES** | **YES** (`test_v06_...`) | N/A | N/A | **NO** | **NO** |

**Test Coverage Gaps Identified in Source Inspection:**
1. **V-02 Ambiguous Correlation:** `PaymentRemediationA36Test` tests unknown `payment_intent` ID, but does **not** explicitly test conflicting `payment_intent` ID + `intent_ref` pointing to two different transactions (the guard exists in `PaymentLifecycleService.php:66-74` and is source-verified, but lacks a dedicated test case).
2. **V-03 Paginated Refunds (`has_more=true`) & Mixed Valid/Invalid Refund Batch:** Not explicitly covered in `PaymentRemediationA36Test`.
3. **V-01 Dual-Worker True Concurrency:** Fencing token rejection is tested via an anonymous subclass exposing `markWebhookFailed()` rather than two parallel MySQL connections.
4. **Real Provider Sandbox Payloads:** Zero live sandbox calls executed for Stripe, PayPal, Razorpay, or Paystack.

---

## 6. Operational Recovery & Monitoring Gaps

1. **No Active Alerting Channel:** Dead-lettered webhooks and flagged `payment_lifecycle_events` (`requires_admin_review = true`) are written only to DB + Laravel log files — no email, Slack, or monitoring hook notifies operators.
2. **No Admin Recovery Workflow:** No Super Admin UI view or Artisan command exists to list `dead_letter` webhooks, list `requires_admin_review` refunds/disputes, or safely replay a dead-lettered event after fixing root cause.
3. **Pending Refund/Dispute Business Policy:** Automatic subscription revocation on `full_refund` / `dispute_lost` remains intentionally disabled pending explicit business sign-off.

---

## 7. Production Readiness Assessment

- **Code Security Baseline:** Strong. All critical/high payment bypasses, tenant isolation gaps, free self-activation, client amount tampering, unverified callbacks, webhook crash-stuck leases, Stripe PI correlation, multi-refund double-counting, tenant secret echo, and mutating GET `/failed` routes are remediated in source.
- **Live-Payment Go-Live Verdict:** **NOT READY FOR LIVE PAYMENTS YET (`PARTIAL`).**
  - Required before live traffic:
    1. Real **sandbox** end-to-end checkout + webhook + refund/dispute verification for every enabled gateway (confirming Stripe `refund.created` is subscribed alongside `charge.refunded`).
    2. Production webhook secret/ID provisioning (`STRIPE_WEBHOOK_SECRET`, `PAYPAL_WEBHOOK_ID`, `RAZORPAY_WEBHOOK_SECRET`, `PAYSTACK_SECRET_KEY`) and pre-migration duplicate check on production DB.
    3. Operational alerting (log monitor or notification channel) for `Payment webhook moved to dead-letter queue` and `payment_lifecycle_events` admin review queue.
    4. Business sign-off on refund/dispute subscription revocation policy.

---

## 8. Prioritized Remediation Roadmap (Optional Polish / Pre-Launch)

1. **[P1 — Pre-Launch Operational]** Provision sandbox credentials and execute full end-to-end sandbox checkout, webhook, refund (`refund.created` + `charge.refunded`), and dispute tests for all enabled gateways.
2. **[P1 — Operational]** Add active alerting (email/Slack/log monitor) + Super Admin review queue/CLI for `dead_letter` webhooks and `payment_lifecycle_events` (`N-04`), and persist a DB reconciliation flag when Stripe `refunds.has_more === true` (`N-02`).
3. **[P2 — Hardening Polish]** Add tests for ambiguous Stripe `pi_*` vs `intent_ref` correlation and `has_more = true`; review `422` vs `200` response policy for already-dead-lettered events (`N-03`); clean up legacy placeholder secrets in `AdminRepository.php:412-420` (`N-05`).
4. **[P2 — Business Policy]** Finalize and implement approved subscription revocation policy for `full_refund` / `dispute_lost`.

---

## 9. Explicit Confirmation of Safety Restrictions

- Zero application source files modified.
- Zero migrations, tests, configuration files, or frontend assets modified.
- `.env` untouched.
- Zero migration or rollback commands executed.
- Zero PHPUnit tests executed against any database.
- Zero production SSH, API, or database access.
- Zero real or sandbox payment requests executed.
- Zero git commits, pushes, deployments, or branch changes.
- All pre-existing uncommitted changes preserved untouched.
