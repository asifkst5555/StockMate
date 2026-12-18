# StockMate SaaS — Phase 5 Implementation Plan
## Lifecycle Enforcement, Quota Controls, Automation & Reminders

**Date:** 2026-11-30  
**Project:** `/Users/macminim4/Projects/Stock_Mate`  
**Phase:** 5 — Implementation Plan (NOT YET IMPLEMENTED)  
**Prerequisite:** Phases 1–4 accepted (`141/141` tests passing, `npm run prod` clean).

---

## 1. Objectives

1. Upgrade `CheckSubscription` middleware from a binary active/expired check to **lifecycle-aware access enforcement** (`FULL_ACCESS`, `GRACE_ACCESS`, `READ_ONLY`, `RESTRICTED`) using `SubscriptionAccessService`.
2. Implement server-side **quota enforcement** (`SubscriptionQuotaService`) for `plan_limits` across tenant resource creation endpoints, matching `StoreLimitService` multi-store semantics.
3. Implement **automated lifecycle transitions** (trial expiry, grace period assignment, post-grace expiration) via an idempotent scheduled Artisan command.
4. Implement **automated subscription reminder notifications** using the existing `subscription_reminder_logs` deduplication ledger.
5. Add **frontend enforcement UX** (structured `403` handling in `axiosInterceptor.js` + persistent `READ_ONLY` / `GRACE_ACCESS` / `QUOTA_EXCEEDED` alerts with direct portal links).

---

## 2. Features & Scope

### In Scope
- Lifecycle-aware `CheckSubscription` middleware + `config/subscription.php` feature flags.
- `SubscriptionQuotaService` + enforcement hooks on `Product`, `Customer`, `Supplier`, `Warehouse`, `User`, and `Sale` creation.
- `subscriptions:process-lifecycle` Artisan command + `app/Console/Kernel.php` schedule (guarded by `RestoreOperationalGuard`).
- `SubscriptionReminderService` + `subscriptions:send-reminders` Artisan command + notification/mail template.
- Frontend `axiosInterceptor.js` / `MasterLayout.js` enforcement banner & quota-exceeded toast/CTA.

### Out of Scope
- Payment gateway recurring auto-charge / tokenization (Stripe/PayPal/Razorpay/Paystack recurring billing).
- Production deployment or live cron activation.
- Modifying existing historical subscription records in production.

---

## 3. Backend Requirements

### 3.1 Configuration (`config/subscription.php`)
- `enforce_lifecycle_access` (bool, default `false` for safe staged rollout, `true` in tests).
- `enforce_quotas` (bool, default `false` for safe staged rollout, `true` in tests).
- `default_grace_period_days` (int, default `5` — already referenced by `SubscriptionGracePeriodService`).
- `reminder_stages` (array: `7_days_before`, `3_days_before`, `1_day_before`, `on_expiry`, `grace_period_ending`).

### 3.2 Lifecycle-Aware `CheckSubscription` Middleware
- Use `SubscriptionAccessService::getAccessSummary($user)`:
  - `SUPER_ADMIN`: always pass.
  - Allowed portal/renewal/auth/config routes: always pass (never lock out renewal).
  - `FULL_ACCESS` / `GRACE_ACCESS`: pass all HTTP methods; optionally attach `X-Subscription-Access-Mode` header.
  - `READ_ONLY` (`EXPIRED`, `PAST_DUE`): allow `GET` / `HEAD` / `OPTIONS`; block `POST` / `PUT` / `PATCH` / `DELETE` with HTTP `403`:
    ```json
    {
      "error": true,
      "error_code": "SUBSCRIPTION_READ_ONLY",
      "access_mode": "READ_ONLY",
      "lifecycle_state": "EXPIRED",
      "message": "Your subscription has expired. Account is in read-only mode. Please renew to make changes."
    }
    ```
  - `RESTRICTED` (`SUSPENDED`, `CANCELLED`, `PENDING_PAYMENT`): allow only minimal account/config/renewal GETs; block business `GET` and all writes with HTTP `403` (`error_code: "SUBSCRIPTION_RESTRICTED"`).

### 3.3 `SubscriptionQuotaService` (`app/Services/Subscription/SubscriptionQuotaService.php`)
- `canCreate(User $actor, string $resource): array` (`allowed`, `used`, `limit`, `is_unlimited`, `message`).
- Resolves Account Owner via `SubscriptionOwnershipResolver`.
- Aggregates usage across all `Store` `tenant_id`s owned by the Account Owner using `withoutGlobalScopes()`.
- `null` `plan_limits` row or limit value `-1` = **Unlimited** (always allowed).
- Store quota continues to respect `users.store_limit_override` via `StoreLimitService`.
- Wire into create/store paths (when `config('subscription.enforce_quotas')` is enabled):
  - `ProductAPIController::store` (`max_products`)
  - `CustomerAPIController::store` (`max_customers`)
  - `SupplierAPIController::store` (`max_suppliers`)
  - `WarehouseAPIController::store` (`max_warehouses`)
  - `UserAPIController::store` (`max_users`)
  - `SaleAPIController::store` (`max_monthly_sales`)

### 3.4 Lifecycle Automation Command (`app/Console/Commands/ProcessSubscriptionLifecycleCommand.php`)
- Signature: `subscriptions:process-lifecycle {--dry-run}`.
- Finds `ACTIVE` subscriptions whose `end_date < now()`:
  - If `grace_period_ends_at` is null and `grace_days > 0`: sets `grace_period_ends_at` via `SubscriptionGracePeriodService::calculateGracePeriodEnd()` and records `SubscriptionAuditService` entry.
  - If `grace_period_ends_at < now()`: transitions `status = Subscription::INACTIVE` (expired) and records `SubscriptionAuditService` entry.
- Supports `--dry-run` for safe pre-rollout verification on local/staging data.
- Scheduled daily in `app/Console/Kernel.php` with `->withoutOverlapping(10)` and `->when(fn () => !app(\App\Services\RestoreOperationalGuard::class)->isQuiescingOrQuiesced())`.

### 3.5 Reminder Service & Command
- `SubscriptionReminderService` (`app/Services/Subscription/SubscriptionReminderService.php`):
  - Evaluates eligible `ACTIVE` / `TRIAL` / `GRACE_PERIOD` subscriptions against milestone stages (`7_days_before`, `3_days_before`, `1_day_before`, `on_expiry`, `grace_period_ending`).
  - Resolves recipient email from Account Owner (`SubscriptionOwnershipResolver`).
  - Inserts/checks `SubscriptionReminderLog` (`sub_reminder_dedup_unique` prevents duplicate sends per `subscription_id + reminder_stage + channel`).
  - Records `STATUS_SENT` or `STATUS_FAILED` with `attempts` and `last_error`.
- Command: `subscriptions:send-reminders {--dry-run}`, scheduled daily in `app/Console/Kernel.php` with `RestoreOperationalGuard`.

---

## 4. Frontend Requirements

1. **`resources/pos/src/config/axiosInterceptor.js`:**
   - Detect `403` payloads containing `error_code` (`SUBSCRIPTION_READ_ONLY`, `SUBSCRIPTION_RESTRICTED`, `QUOTA_EXCEEDED`).
   - Dispatch a non-looping Redux notification/toast or event (must **never** trigger `window.location.href` reload loops).
2. **`resources/pos/src/components/MasterLayout.js`:**
   - Show a compact global `AccessModeBanner` when the authenticated user's portal summary is `GRACE_ACCESS`, `READ_ONLY`, or `RESTRICTED`, with a "Renew Plan" button linking to `/app/user/manage-subscription/portal`.
3. **Quota-Exceeded Feedback:**
   - When resource creation returns `403` (`QUOTA_EXCEEDED`), display the specific quota limit message and an "Upgrade Plan" link.

---

## 5. API Endpoints

No breaking changes to existing Phase 1–4 endpoints. Optional enhancement:
- `GET /api/account/subscription` and `GET /api/account/subscription/usage` already provide all data needed by `MasterLayout` and `AccessModeBanner`.
- Error responses from `CheckSubscription` and `SubscriptionQuotaService` standardize `error_code` (`SUBSCRIPTION_READ_ONLY`, `SUBSCRIPTION_RESTRICTED`, `QUOTA_EXCEEDED`).

---

## 6. Database Changes

- **Zero mandatory schema migrations** — `plan_limits`, `subscription_reminder_logs` (including `sub_reminder_dedup_unique`), `subscription_audit_logs`, and `subscriptions.grace_period_ends_at` / `trial_ends_at` already exist from Phase 1.
- **Verify migration status** on local/staging before enabling cron commands (`php artisan migrate:status`).

---

## 7. Security Requirements

1. Account Owner resolution via `SubscriptionOwnershipResolver` for all middleware and quota checks.
2. Renewal/portal routes (`/api/account/subscription*`, `/api/subscription*`, `/api/plans`) remain accessible in `READ_ONLY` / `RESTRICTED` modes so tenants are never locked out of paying.
3. Quota checks use `withoutGlobalScopes()` across all owned stores so multi-store tenants cannot bypass limits by switching active store.
4. Scheduled commands respect `RestoreOperationalGuard` quiescence and never run during system restore.
5. Reminder logs enforce unique deduplication (`sub_reminder_dedup_unique`) and never expose sensitive billing data in logs.

---

## 8. Test Scenarios (Planned)

1. `CheckSubscription` middleware tests (SQLite in-memory):
   - `ACTIVE` / `TRIAL` -> `FULL_ACCESS` (GET + POST allowed).
   - `GRACE_PERIOD` -> `GRACE_ACCESS` (GET + POST allowed).
   - `EXPIRED` -> `READ_ONLY` (GET allowed, POST/PUT/DELETE returns `403` `SUBSCRIPTION_READ_ONLY`).
   - `SUSPENDED` / `CANCELLED` -> `RESTRICTED` (business GET/POST returns `403` `SUBSCRIPTION_RESTRICTED`, portal/renewal routes still allowed).
   - `SUPER_ADMIN` bypasses all restrictions.
2. `SubscriptionQuotaService` tests:
   - Enforces `max_products`, `max_customers`, `max_suppliers`, `max_warehouses`, `max_users`, `max_monthly_sales` (`403` `QUOTA_EXCEEDED` when at limit).
   - Multi-store aggregation counts across all stores owned by the Account Owner.
   - `-1` and `null` `plan_limits` allow unlimited creation.
3. `ProcessSubscriptionLifecycleCommand` tests:
   - `--dry-run` makes 0 DB writes.
   - Expired `ACTIVE` subscription enters grace period and writes audit log; post-grace transitions to `INACTIVE` and writes audit log; idempotent on re-run.
4. `SubscriptionReminderService` & command tests:
   - Dispatches each milestone stage once; re-running skips already-logged `(subscription_id, reminder_stage, channel)` pairs.

---

## 9. Acceptance Criteria

1. All Phase 5 unit and HTTP feature tests pass (`0` failures).
2. All Phase 1–4 regression tests continue to pass (`141/141`+).
3. `npm run prod` compiles with `0` errors.
4. `plans=1, subscriptions=114` baseline remains intact when feature flags are off / `--dry-run` is used.
5. No self-lockout on renewal routes in any lifecycle state.

---

## 10. Dependencies & Implementation Order

1. `config/subscription.php` (feature flags & defaults)
2. `SubscriptionQuotaService` + unit/feature tests
3. `CheckSubscription` lifecycle-aware upgrade + middleware tests
4. `ProcessSubscriptionLifecycleCommand` + `Kernel.php` schedule + tests
5. `SubscriptionReminderService` & `SendSubscriptionRemindersCommand` + tests
6. Frontend `axiosInterceptor.js` + `MasterLayout.js` global banner + `npm run prod`
