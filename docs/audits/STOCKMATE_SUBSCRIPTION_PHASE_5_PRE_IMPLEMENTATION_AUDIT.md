# StockMate SaaS — Phase 5 Pre-Implementation Audit
## Complete Architecture Review, Technical Debt, Git Safety & Compatibility Analysis

**Date:** 2026-11-30  
**Project:** `/Users/macminim4/Projects/Stock_Mate`  
**Phase:** 5 — Pre-Implementation Audit (Read-Only Planning)  
**Scope:** Full review of Phases 1–4, remaining gaps, database/security/compatibility risks, and Git commit strategy.

---

## 1. Current Implementation Status (Phases 1–4)

| Phase | Scope | Current Status | Key Verified Artifacts |
|---|---|---|---|
| **Phase 1** | Database Foundation | ✅ Accepted (migrations & models on disk) | `plans` (`tier`, `is_active`, `is_public`, `custom_duration_days`), `plan_limits`, `private_plan_offers`, `private_plan_targets`, `subscription_audit_logs`, `subscription_reminder_logs`, `subscriptions` (`trial_ends_at`, `grace_period_ends_at`, `offer_id`) |
| **Phase 2** | Domain Services & Pending-Renewal Fix | ✅ Accepted (`107/107` Unit tests) | 8 services in `app/Services/Subscription/`: `OwnershipResolver`, `LifecycleService`, `AccessService`, `PricingService`, `PrivatePlanOfferService`, `AuditService`, `TrialService`, `GracePeriodService` |
| **Phase 3** | Super Admin Plan, Offer & Audit Controls | ✅ Accepted (`10/10` HTTP tests) | `PlanAPIController`, `PrivatePlanOfferAPIController`, `SubscriptionAuditAPIController`, Super Admin React UI |
| **Phase 4** | Customer Subscription Portal & SEC-P4-02 Hardening | ✅ Accepted (`24/24` HTTP tests, `npm run prod` 0 errors) | `CustomerSubscriptionPortalController` (7 endpoints), `SubscriptionAPIController::createSubscription` hardened, `SubscriptionRepository` offer persistence, `subscription-portal/` (8 React components), `subscriptionPortalAction.js`, `subscriptionPortalReducer.js` |

**Database Baseline (Verified):** `plans = 1`, `subscriptions = 114`, `plan_limits = 0`, `private_plan_offers = 0`, `subscription_audit_logs = 0`.

---

## 2. Unfinished Features & Technical Debt

| ID | Area | Current State | Phase 5 Gap / Debt |
|---|---|---|---|
| **TD-01** | `CheckSubscription` Middleware (`app/Http/Middleware/CheckSubscription.php`) | Performs a binary query `Subscription::where('status', ACTIVE)->where('end_date', '>=', now())`, returning `403` for all non-allowlisted routes (even `GET`s) when expired. Ignores `GRACE_PERIOD`, `TRIAL`, `READ_ONLY`, and `RESTRICTED` states. | Must delegate to `SubscriptionAccessService` & `SubscriptionLifecycleService` so `FULL_ACCESS`/`GRACE_ACCESS` allow normal operations, `READ_ONLY` allows `GET/HEAD` while blocking writes, and `RESTRICTED` blocks business routes while keeping portal/renewal routes accessible. |
| **TD-02** | Quota Limit Enforcement (`plan_limits`) | `PlanLimit` table/model and Phase 4 usage display exist, but **only `StoreLimitService` enforces `max_stores`**. `Product`, `Customer`, `Supplier`, `Warehouse`, `User`, and monthly `Sale` creation endpoints do not check `plan_limits`. | Need centralized `SubscriptionQuotaService` with multi-store `withoutGlobalScopes()` aggregation and safe `null` `plan_limits` / `-1` unlimited handling. |
| **TD-03** | Lifecycle & Grace Automation (`app/Console/Kernel.php`) | Console Kernel only schedules `queue:work`, `queue:prune-failed`, and `sanctum:prune-expired`. No scheduled command evaluates expired trials/subscriptions or assigns `grace_period_ends_at`. | Need idempotent scheduled command (`subscriptions:process-lifecycle`) guarded by `RestoreOperationalGuard`. |
| **TD-04** | Reminder Dispatch (`SubscriptionReminderLog`) | `subscription_reminder_logs` table + `SubscriptionReminderLog` model exist (with `sub_reminder_dedup_unique` unique index on `['subscription_id', 'reminder_stage', 'channel']`), but no reminder service, mailables, or cron command exist. | Need `SubscriptionReminderService` + daily scheduled command (`subscriptions:send-reminders`) with idempotent logging. |
| **TD-05** | Frontend Enforcement Handling (`axiosInterceptor.js`) | `axiosInterceptor.js` passes `403` errors to callers without a global `READ_ONLY` / `QUOTA_EXCEEDED` / `SUBSCRIPTION_RESTRICTED` UX banner or renewal prompt. | Need structured error codes (`access_mode`, `error_code`) in backend `403`/`422` responses and non-looping frontend toast/banner handling. |
| **TD-06** | Legacy SQLite Feature Tests (`SubscriptionAndPaymentSecurityTest.php`) | Fail under SQLite `:memory:` (`no such table: tenants`) because they lack `Schema::create()` in `setUp()`. | Pre-existing test harness debt; keep separate from Phase 5 tests (which must use SQLite `createSchemaTables()` or explicit isolated setup). |

---

## 3. Billing, Payment, Lifecycle & Tenant Security Implications

1. **Self-Lockout Risk on Renewal Routes:** Currently `routes/api.php` puts business routes inside `Route::middleware(['check_subscription'])`, while `/api/account/subscription*`, `/api/subscription*`, `/api/plans`, `/api/compare/*`, and payment gateway `generate-session` routes sit outside `check_subscription`. Phase 5 MUST preserve this boundary and explicitly exempt renewal/portal paths even if `CheckSubscription` is expanded.
2. **Payment Gateway Boundary:** Existing Stripe, PayPal, Razorpay, Paystack, and Manual payment flows (`SEC-A3`) must **not** be weakened. `CheckSubscription` must never interfere with payment webhooks (`PaymentWebhookController`) or gateway callbacks.
3. **Multi-Store Tenant Ownership:** `CheckSubscription` currently looks up `Store::where('tenant_id', $user->tenant_id)->first()` for sub-users, which is consistent with `SubscriptionOwnershipResolver`, but fails to check `SubscriptionOwnershipResolver::resolveAccountOwner()` directly. Delegating to `SubscriptionAccessService` unifies ownership resolution across all layers.
4. **Audit Trail Immutability:** Automated lifecycle transitions (`EXPIRED`, `GRACE_PERIOD`, `SUSPENDED`) must record system-actor `SubscriptionAuditLog` entries (`performed_by = null` or system context) without bypassing Eloquent model immutability protections.

---

## 4. Backward Compatibility & Existing Data Risks

- **114 Existing Subscriptions & `plan_limits = 0`:**
  - The local database has `1` plan and `114` historical subscriptions (`plan_limits = 0` rows).
  - If `SubscriptionQuotaService` treated a missing `plan_limits` row as `0`, every tenant would immediately be blocked from creating products/customers/sales. **Mandatory rule:** `null` `plan_limits` (or `-1`) MUST default to **Unlimited**.
  - If `CheckSubscription` immediately enforces strict `READ_ONLY` / `RESTRICTED` without a config flag, local/staging accounts with expired test subscriptions could suddenly lose write access. **Mandatory rule:** Gate strict lifecycle/quota enforcement behind config flags (e.g. `config('subscription.enforce_lifecycle_access', false)` and `config('subscription.enforce_quotas', false)`) or staged opt-in so existing workflows remain 100% backward-compatible until enabled.
- **`StoreLimitService` Compatibility:** Do not duplicate or break `StoreLimitService` (`users.store_limit_override` precedence over `plans.no_of_stores`); `SubscriptionQuotaService` must delegate store limit checks to or match `StoreLimitService`.

---

## 5. Git Safety Analysis & Recommended Commit Strategy

### Working Tree Summary (`git status --short`)
- **Modified (`M`):** `62` files
- **Deleted (`D`):** `91` files (legacy markdown documentation cleanup from prior sessions)
- **Untracked (`??`):** `148` files

### File Categorization

1. **Phase 4-Specific New Files (Safe to commit together once Phase 1–3 are committed):**
   - `app/Http/Controllers/API/CustomerSubscriptionPortalController.php`
   - `resources/pos/src/store/action/subscriptionPortalAction.js`
   - `resources/pos/src/store/reducers/subscriptionPortalReducer.js`
   - `resources/pos/src/components/subscription-portal/*` (8 files)
   - `tests/Feature/SubscriptionCustomerPortalTest.php`
   - `STOCKMATE_SUBSCRIPTION_PHASE_4_*.md`, `STOCKMATE_SUBSCRIPTION_PHASE_5_*.md`

2. **Phase 4-Only Modified File:**
   - `app/Http/Controllers/API/SubscriptionAPIController.php` (SEC-P4-02 hardening only)

3. **Shared Modified Files (Contain BOTH Phase 1–3 AND Phase 4 hunks):**
   - `routes/api.php` (Phase 3 `sadmin/*` routes + Phase 4 `account/subscription/*` routes)
   - `app/Repositories/SubscriptionRepository.php`
   - `resources/pos/src/constants/index.js`, `resources/pos/src/store/reducers/index.js`, `resources/pos/src/routes.js`, `resources/pos/src/config/asideConfig.js`
   - `public/js/app.js`, `public/mix-manifest.json`

4. **Unrelated Modified / Untracked / Deleted Work (MUST NOT be included in Subscription commits):**
   - Dynamic Form Fields (`FormFieldSettingController`, `DynamicForm/`, `DYNAMIC_FORM_FIELD_*.md`, etc.)
   - System Restore / Backup / Media Promotion (`SystemRestore*`, `MediaPromotion*`, `StoreBackup*`)
   - Product Import Queue (`ProcessProductImportJob`, `ProductImportQueueService`)
   - Deleted legacy `.md` files (`FRESHMART_*.md`, `HOSTINGER_*.md`)

### Recommended Safe Commit Strategy (Do NOT execute without explicit user review)
1. **Commit 1 — Subscription Phases 1–3 Foundation & Admin:** Stage only Phase 1–3 migrations, models, `app/Services/Subscription/*`, Phase 3 controllers/requests/UI, and Phase 1–3 tests (plus Phase 1–3 hunks in shared files).
2. **Commit 2 — Subscription Phase 4 Customer Portal & Hardening:** Stage the Phase 4-specific new files, `SubscriptionAPIController.php`, Phase 4 hunks in shared files, and compiled `public/js/app.js` + `public/mix-manifest.json`.
3. **Keep Unrelated Changes Untouched:** Leave Dynamic Form Fields, System Restore, Product Import, and deleted docs out of subscription commits.
