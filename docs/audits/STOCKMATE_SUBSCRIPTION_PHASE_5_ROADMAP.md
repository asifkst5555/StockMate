# StockMate SaaS — Phase 5 Architecture Discovery & Roadmap
## Subscription Enforcement, Lifecycle Automation & Notifications

**Date:** 2026-11-30  
**Project:** `/Users/macminim4/Projects/Stock_Mate`  
**Phase:** 5 — Discovery & Planning Only (NOT Implemented)

---

## 1. Currently Implemented Functionality (Phases 1–4)

| Layer | Implemented Components |
|---|---|
| **Database Schema (Phase 1)** | `plans` (`tier`, `is_active`, `is_public`, `custom_duration_days`), `plan_limits` (7 quota columns), `private_plan_offers`, `private_plan_targets`, `subscription_audit_logs`, `subscription_reminder_logs`, `subscriptions` (`trial_ends_at`, `grace_period_ends_at`, `offer_id`) |
| **Domain Services (Phase 2)** | `SubscriptionOwnershipResolver`, `SubscriptionLifecycleService`, `SubscriptionAccessService`, `SubscriptionPricingService`, `PrivatePlanOfferService`, `SubscriptionAuditService`, `SubscriptionTrialService`, `SubscriptionGracePeriodService` |
| **Super Admin Controls (Phase 3)** | Plan CRUD + quota limits (`PlanAPIController`), Private Offer CRUD & target assignment (`PrivatePlanOfferAPIController`), Trial/Grace extension & status overrides with audit trail (`SubscriptionAuditAPIController`), Admin React UI |
| **Customer Portal (Phase 4)** | 7 endpoints under `/api/account/subscription/*`, multi-store quota usage display, public plan catalog, private offer validation & anti-replay redemption, lifecycle banners, SEC-P4-02 hardening on `POST /api/subscription`, Customer Portal React UI |
| **Existing Middleware** | `CheckSubscription` (basic `status=ACTIVE && end_date >= now()` binary 403 block with minimal GET allowlist), `CheckPlanFeature` (feature flag checks) |

---

## 2. Missing Functionality (Phase 5 Scope)

1. **Lifecycle-Aware Enforcement Middleware:**
   - `CheckSubscription` currently ignores `SubscriptionLifecycleService` / `SubscriptionAccessService` (`GRACE_ACCESS`, `READ_ONLY`, `RESTRICTED`) and uses `Subscription::where('status', ACTIVE)->where('end_date', '>=', now())` directly.
   - Expired subscriptions currently return `403` on all non-allowlisted GETs instead of allowing `READ_ONLY` GET access while blocking writes (`POST/PUT/PATCH/DELETE`), and `GRACE_PERIOD` is not honored by `CheckSubscription`.
   - `CheckSubscription` is not uniformly wired to all tenant API route groups, and `POST /api/account/subscription/*` portal routes must remain reachable when expired/restricted so customers can renew!
2. **Quota Enforcement (Plan Limits):**
   - `plan_limits` (`max_stores`, `max_products`, `max_customers`, `max_suppliers`, `max_monthly_sales`, `max_users`, `max_warehouses`) are currently displayed in Phase 4 UI, but **not enforced** on resource creation endpoints (`ProductAPIController@store`, `CustomerAPIController@store`, `SupplierAPIController@store`, `WarehouseAPIController@store`, `UserAPIController@store`, `SaleAPIController@store`). Only `StoreLimitService` enforces store limits.
3. **Automated Lifecycle Transitions & Scheduler Jobs:**
   - `app/Console/Kernel.php` currently only schedules `queue:work`, `queue:prune-failed`, and `sanctum:prune-expired`.
   - No scheduled command exists to transition expired `ACTIVE` subscriptions into `GRACE_PERIOD` / `EXPIRED`, or close ended trials.
4. **Subscription Reminder Notifications:**
   - `subscription_reminder_logs` table and `SubscriptionReminderLog` model exist from Phase 1, but no reminder dispatch service, mail templates, or idempotent daily reminder job exist yet.

---

## 3. Technical Dependencies

- **`SubscriptionAccessService` & `SubscriptionLifecycleService`:** Must be the single source of truth for `CheckSubscription` middleware (`FULL_ACCESS` / `GRACE_ACCESS` / `READ_ONLY` / `RESTRICTED`).
- **`SubscriptionOwnershipResolver`:** Must be used inside `CheckSubscription` and quota enforcement services so multi-store sub-users resolve to their Account Owner consistently.
- **`StoreLimitService` pattern:** Quota enforcement should follow `StoreLimitService` (`-1` = unlimited, null `plan_limits` = unlimited, multi-store `tenant_id` aggregation via `withoutGlobalScopes()`).
- **`RestoreOperationalGuard`:** Any new scheduled Artisan commands in `app/Console/Kernel.php` must include `->when(fn () => !app(\App\Services\RestoreOperationalGuard::class)->isQuiescingOrQuiesced())` to respect system restore quiescence.

---

## 4. Security & Operational Risks

| Risk | Impact | Mitigation |
|---|---|---|
| **Locking out renewal routes** | Expired/suspended users unable to view portal or pay to renew | Explicitly exempt `/api/account/subscription*`, `/api/subscription*`, `/api/plans`, `/api/compare/*`, and payment gateway callbacks from write-blocking in `CheckSubscription`. |
| **Grace/Read-Only bypass via direct POST** | Users in `READ_ONLY` or `RESTRICTED` mode mutating POS/inventory data | Enforce HTTP method gating in `CheckSubscription`: `READ_ONLY` allows `GET/HEAD` only, rejects `POST/PUT/PATCH/DELETE` with `403` and structured `access_mode` error code. |
| **Duplicate reminder emails** | Spamming customers on every cron tick | Enforce idempotency key in `subscription_reminder_logs` (`subscription_id`, `reminder_type`, `sent_for_date`) with unique index / DB check before sending. |
| **Quota race conditions** | Concurrent requests exceeding `max_products` / `max_users` | Perform quota checks inside transaction or atomic count check before insert, and handle `null` `plan_limits` safely so existing `plans=1` (`plan_limits=0`) tenant is never blocked. |
| **Existing 114 subscriptions disruption** | Rolling out strict enforcement could lock out existing local/staging accounts with expired test dates | Audit existing subscription `end_date` values and roll out enforcement behind a feature/config flag (`config('subscription.enforce_lifecycle', false)`) or staged dry-run mode first. |

---

## 5. Database Changes Required

- **None required for core enforcement/reminders** — `plan_limits`, `subscription_reminder_logs`, `subscription_audit_logs`, and `subscriptions.grace_period_ends_at` / `trial_ends_at` already exist from Phase 1.
- **Optional additive index (if needed):** Unique composite index on `subscription_reminder_logs (subscription_id, reminder_type)` or `(subscription_id, reminder_type, reminder_date)` to guarantee database-level idempotency for reminder jobs.
- **Data seeding (operational, not schema):** Populate `plan_limits` row for existing Plan #1477 if quotas should be enforced on it; otherwise `null` `plan_limits` safely defaults to unlimited.

---

## 6. Recommended Phase 5 Implementation Order

1. **Step 1 — Lifecycle-Aware `CheckSubscription` Middleware:** Replace binary check with `SubscriptionAccessService` (`FULL_ACCESS`, `GRACE_ACCESS`, `READ_ONLY` GET-only, `RESTRICTED` allowlist-only), add structured `403` JSON payload (`access_mode`, `lifecycle_state`), and feature-flag rollout.
2. **Step 2 — Centralized `SubscriptionQuotaService`:** Enforce `plan_limits` (`max_products`, `max_customers`, `max_suppliers`, `max_warehouses`, `max_users`, `max_monthly_sales`) across create endpoints with multi-store `withoutGlobalScopes()` aggregation.
3. **Step 3 — Idempotent Lifecycle & Grace Transition Command:** Artisan command (`subscriptions:process-lifecycle`) scheduled daily in `app/Console/Kernel.php` (guarded by `RestoreOperationalGuard`) to evaluate/log transitions and populate `grace_period_ends_at` where applicable.
4. **Step 4 — Subscription Reminder Service & Command:** Dispatch trial-ending, expiring-soon, grace-period, and expired notices using `subscription_reminder_logs` for strict once-per-milestone idempotency.
5. **Step 5 — Frontend Enforcement UX & Regression Suite:** Handle `403` `READ_ONLY` / `QUOTA_EXCEEDED` responses globally in `axiosInterceptor.js` with deep links to `/app/user/manage-subscription/portal`, plus full HTTP feature tests.
