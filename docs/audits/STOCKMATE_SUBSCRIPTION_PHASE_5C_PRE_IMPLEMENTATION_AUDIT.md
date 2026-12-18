# StockMate SaaS — Phase 5C Pre-Implementation Audit
## Automated Subscription Reminders & Notification System

**Date:** 2026-11-30  
**Project:** `/Users/macminim4/Projects/Stock_Mate`  
**Phase:** 5C — Automated Subscription Reminders

---

## 1. Existing Infrastructure Audited

### 1.1 `SubscriptionReminderLog` Model & Migration
- **Model:** `app/Models/SubscriptionReminderLog.php`
- **Migration:** `database/migrations/2026_11_30_170400_create_subscription_reminder_logs_table.php`
- **Unique Constraint:** `sub_reminder_dedup_unique` on `['subscription_id', 'reminder_stage', 'channel']`
- **Existing Constants:**
  - Stages: `7_days_before`, `3_days_before`, `1_day_before`, `on_expiry`, `grace_period_ending`, `suspended`
  - Channels: `email`, `in_app`, `sms`
  - Statuses: `sent`, `failed`, `pending_retry`
- **Columns:** `subscription_id`, `reminder_stage` (`string(32)`), `channel` (`string(32)`), `sent_to`, `status`, `attempts`, `last_error`, `sent_at`, `meta` (JSON).

### 1.2 Domain Services Reused
- `SubscriptionLifecycleService`: evaluates `TRIAL`, `ACTIVE`, `GRACE_PERIOD`, `EXPIRED`, `SUSPENDED`, `PENDING_PAYMENT`, `CANCELLED`.
- `SubscriptionOwnershipResolver`: resolves Account Owner (`Role::ADMIN`) so reminders are sent to the Account Owner's email, never sub-users.
- `SubscriptionTrialService` & `SubscriptionGracePeriodService`: provide trial and grace period semantics; Phase 5C must **not** mutate subscription records.

### 1.3 Mail & Console Scheduling Infrastructure
- **Mail:** `app/Mail/MailSender.php` uses `emails/mail-sender.blade.php`, which calls `getSadminSettingValue('logo')` and `getActiveStoreName()`. For reliable CLI/scheduled execution and isolated testing without `sadmin_settings` dependencies, Phase 5C will add a dedicated `SubscriptionReminderMail` Mailable and `emails/subscription-reminder.blade.php` view using `config('app.name')` and `config('app.url')`.
- **Console Kernel:** `app/Console/Kernel.php` schedules jobs with `->withoutOverlapping(...)` and `->when(fn () => !app(\App\Services\RestoreOperationalGuard::class)->isQuiescingOrQuiesced())`.
- **Timezone:** `config/app.php` defaults to `'UTC'`. Phase 5C will support configurable `subscription.reminder_timezone`.

---

## 2. Design Decisions for Phase 5C

1. **Zero Duplicate Sends:** Use `subscription_reminder_logs` with `lockForUpdate()` inside `DB::transaction` plus `sub_reminder_dedup_unique` unique-constraint fallback to guarantee concurrent executions cannot send duplicate emails.
2. **Retry & Safe Failure Handling:** Failed mail deliveries mark `status = pending_retry` (up to `max_reminder_retries`, then `failed`) with `last_error` recorded, without crashing the batch or modifying `subscriptions`.
3. **Feature Flag Safety:** Add `reminders_enabled = false` in `config/subscription.php` so scheduled runs are no-ops until explicitly enabled (or `--force` is passed).
4. **No Sensitive Payment Data:** Reminder emails include only plan name, lifecycle stage, dates, and portal URL — never card numbers, gateway tokens, or secrets.
