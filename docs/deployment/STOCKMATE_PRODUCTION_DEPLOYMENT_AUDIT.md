# STOCKMATE — PRODUCTION DEPLOYMENT AUDIT REPORT
## Phases 1–7.1 | Hostinger Cloud Production

**Target Live URL:** `https://stockmate.pnextmedia.com`  
**Host:** Hostinger Cloud (`us-bos-web1851.main-hosting.eu`)  
**SSH User/Host/Port:** `u776743488@147.93.42.55` (Port: `65002`)  
**Application Root:** `/home/u776743488/stockmate_app`  
**Public Webroot:** `/home/u776743488/domains/pnextmedia.com/public_html/stockmate`  
**PHP 8.3 Binary:** `/opt/alt/php83/usr/bin/php`  
**Date:** 2026-12-01  
**Status:** **AUDIT COMPLETE — BACKUPS VERIFIED — MIGRATION APPROVAL REQUIRED**

---

## 1. Executive Summary

As required by the critical safety deployment protocol, a complete **read-only production audit and mandatory multi-tier backup** was executed prior to deploying any application or database changes to Hostinger Cloud production.

The parent website `https://pnextmedia.com` was verified to reside in an isolated domain root (`/home/u776743488/domains/pnextmedia.com/public_html`) and will remain completely untouched. Only the StockMate application subtree (`stockmate_app` and `domains/pnextmedia.com/public_html/stockmate`) is targeted.

All production backups (database, application source, `.env`, uploads, and webroot) have been executed, verified, and checksummed.

---

## 2. Git & Working Tree Baseline Audit

### 2.1 Commit Baselines
- **Local Branch:** `main`
- **Local HEAD Commit:** `3459372 fix(backup): decouple retention service from quarantined crash recovery`
- **Remote:** `origin git@github.com:asifkst5555/StockMate.git`
- **Production Server Branch:** `main`
- **Production Server HEAD Commit:** `3459372 fix(backup): decouple retention service from quarantined crash recovery`
- **Alignment:** Both local and production share the exact same upstream Git commit baseline (`3459372`).

### 2.2 Working Tree Scope Analysis
The local working tree contains two distinct categories of changes:

#### Category A: Approved Subscription Deployment Scope (Phases 1–7.1)
1. **Subscription Foundation & Models:**
   - `app/Models/Plan.php` (relations to limits, offers, active/public scope)
   - `app/Models/PlanLimit.php`
   - `app/Models/PrivatePlanOffer.php` & `PrivatePlanTarget.php`
   - `app/Models/Subscription.php` (grace period, offer relationship, receipt helpers)
   - `app/Models/SubscriptionAuditLog.php`
   - `app/Models/SubscriptionReminderLog.php`
   - `app/Models/SystemNotification.php`
2. **Domain Services:**
   - `app/Services/Subscription/SubscriptionDomainService.php`
   - `app/Services/Subscription/SubscriptionLifecycleService.php`
   - `app/Services/Subscription/SubscriptionQuotaService.php`
   - `app/Services/Subscription/SubscriptionReminderService.php`
   - `app/Services/Subscription/SubscriptionTrialService.php`
   - `app/Services/Subscription/PrivateOfferService.php`
   - `app/Services/Subscription/SubscriptionAuditService.php`
   - `app/Services/Subscription/SubscriptionAccountOwnershipResolver.php`
3. **Security Hardening & Authorizations:**
   - `app/Http/Middleware/EnsureSubscriptionAccountOwner.php`
   - `app/Http/Middleware/CheckSubscription.php`
   - Private payment receipt download (`SubscriptionAPIController::downloadReceipt`) via protected disk and stream response
   - Encryption of gateway secret keys (`SadminSetting::isSecretKey`, `encryptSecretIfNeeded`, `decryptSecretIfNeeded`)
   - Payment webhook signature verification, amount matching, currency matching, and idempotency leases
4. **Super Admin & Customer API Controllers:**
   - `app/Http/Controllers/Sadmin/PlanAPIController.php`
   - `app/Http/Controllers/Sadmin/SubscriptionAPIController.php` (with `trial_admin_assign_enabled` enforcement)
   - `app/Http/Controllers/Sadmin/SadminSettingAPIController.php` (with trial duration validation)
   - `app/Http/Controllers/Sadmin/PrivatePlanOfferAPIController.php`
   - `app/Http/Controllers/Sadmin/SubscriptionAuditAPIController.php`
   - `app/Http/Controllers/API/CustomerSubscriptionPortalController.php`
5. **Frontend Modules & Assets (React):**
   - Super Admin Trial Settings UI (`TrialSettings.jsx`, `SettingSidebar.jsx` with clock tab, `/app/admin/trial-settings` route)
   - Super Admin Private Offers UI (`resources/pos/src/components/admin/private-offers/`)
   - Super Admin Subscription Audit Trail UI (`resources/pos/src/components/admin/audit-logs/`)
   - Customer Subscription Portal (`resources/pos/src/components/subscription-portal/`)
   - Plans Management with quota inputs & KPI cards (`resources/pos/src/components/admin/plans/`)
   - Compiled production bundle: `public/js/app.js` (7.6 MB), `public/mix-manifest.json`
6. **Commands & Mailables:**
   - `app/Console/Commands/SendSubscriptionRemindersCommand.php`
   - `app/Mail/SubscriptionReminderMail.php`
   - `resources/views/emails/subscription-reminder.blade.php`
7. **Database Migrations:**
   - `database/migrations/2026_11_30_170000_add_tier_and_visibility_to_plans_table.php`
   - `database/migrations/2026_11_30_170100_create_plan_limits_table.php`
   - `database/migrations/2026_11_30_170200_create_private_plan_offers_and_targets_tables.php`
   - `database/migrations/2026_11_30_170300_create_system_notifications_table.php`
   - `database/migrations/2026_11_30_170400_create_subscription_reminder_logs_table.php`
   - `database/migrations/2026_11_30_170500_create_subscription_audit_logs_table.php`
   - `database/migrations/2026_11_30_170600_add_grace_period_and_offer_to_subscriptions_table.php`
   - `database/migrations/2026_11_30_183000_add_customer_and_supplier_limits_to_plan_limits_table.php`

#### Category B: Pre-Existing Changes (Tested/Deployed Nov 28–30)
- Dynamic Form Field Settings (`app/Services/DynamicForm/`, `FormFieldSettingController.php`)
- Store Dashboard Settings & Categories (`StoreDashboardController.php`)
- Product Import Queue (`ProductImportQueueService.php`, `ProcessProductImportJob.php`)
- System Restore Foundation (`SystemRestoreService.php`, `2026_11_27_000000_...`)
- These changes already have corresponding migrations executed in production batch [6]–[8].

---

## 3. Production Environment Audit

| Parameter | Production Value | Verification Notes |
| :--- | :--- | :--- |
| **PHP Version** | `PHP 8.3.37 (cli)` | LiteSpeed Web Server (`lsphp`), Zend OPcache enabled. |
| **Required Extensions** | `bcmath, curl, gd, intl, mbstring, openssl, pdo_mysql, zip, fileinfo, pcntl` | All verified installed and active. |
| **APP_ENV** | `production` | Verified in `.env`. |
| **APP_DEBUG** | `false` | Verified in `.env`. |
| **APP_URL** | `https://stockmate.pnextmedia.com` | Verified in `.env`. |
| **Database** | `u776743488_stockmate` | Host `localhost:3306`, MySQL / MariaDB 11.8.9. |
| **Filesystem Disk** | `public` | Storage link points to `/home/u776743488/stockmate_app/storage/app/public`. |
| **Queue Connection** | `database` | Verified in `.env`. |
| **Queue Import Flag** | `QUEUE_IMPORT_ENABLED=false` | Preserved as disabled (not running background import daemon). |
| **Subscription Flags** | `enforce_lifecycle_access=false`<br>`enforce_quotas=false`<br>`reminders_enabled=false` | Kept disabled in production config/env to prevent premature lockouts. |
| **Available Disk Space** | `11 TB` free | `/dev/sda4` has ample space for backups and releases. |

---

## 4. Mandatory Production Backups (Verified)

A dedicated, isolated backup directory was created on the Hostinger production server:
`/home/u776743488/stockmate_backups/pre_subscription_deploy_20261201_0140`

### 4.1 Backup Artifacts & Checksums
All files were generated using secure `--defaults-extra-file` credentials and verified non-empty:

| File | Size | SHA256 Checksum | Verification Method |
| :--- | :--- | :--- | :--- |
| `db_backup_20261201_0140.sql.gz` | **209 KB** | `261f6949f2b6a07c9698588f8159be07a66684f2e5e5e59a387cc4c44b13d256` | Decompressed with `zcat`; verified table definitions, routines, triggers, and completed dump header/footer. |
| `.env.backup` | **1.1 KB** | `9ce73ae34ae987c31322fbb1977f8533ed03f32f2425fdaa8cbecd02f64ec3cf` | Verified permissions `0600`, contains production secrets. |
| `app_code_backup_20261201_0140.tar.gz` | **199 MB** | `7d4fbee00adca2a018407535895dded8942dcda25230103fa96a5976d1676889` | Complete application root archive (excluding logs/cache). |
| `uploads_backup_20261201_0140.tar.gz` | **13 MB** | `024623620605aa0550f5526b11e045275c932a605f83d48c29b7f4884db386c8` | Preserved user uploads and storage app files. |
| `webroot_backup_20261201_0140.tar.gz` | **42 MB** | `f5a8e36c253d21c4ca8effb523e39d9ff4e45058167e30eae7181b8a8b8697a8` | Complete public webroot (`/domains/pnextmedia.com/public_html/stockmate`). |

---

## 5. Production Database Record Inventory

A safe query of live business records confirmed that production holds active customer data:
- `users`: **11**
- `plans`: **3** (`id: 1` Default Plan, `id: 85` Hishna Plan, `id: 86` Weekly Plan)
- `subscriptions`: **4** (`id: 1` expired; `id: 447` active until 2027; `id: 904` active until 2026-12-26; `id: 905` active until 2026-12-07)
- `stores`: **7**
- `products`: **964**
- `sales`: **194**
- `customers`: **89**
- `suppliers`: **61**
- `purchases`: **67**
- `expenses`: **70**

**Safety Guarantee:** Under no circumstances will any database overwrite, truncate, table drop, or test seeder be applied to `u776743488_stockmate`.

---

## 6. Migration Plan & Impact Assessment

Per the instructions:
> *"Do not run migrations or seeders without presenting the exact migration plan and obtaining separate approval. If a migration is required, STOP and provide: exact migration filename, tables and columns affected, data impact, backfill requirements, rollback strategy, compatibility implications."*

### 6.1 Pending Migrations (Total: 9)

#### Migration 1: `2026_11_27_000000_create_system_restore_commit_decisions_table.php`
- **Tables Affected:** `system_restore_commit_decisions` (New Table)
- **Columns:** `id`, `restore_uid`, `status`, `decided_at`, `metadata`, `timestamps`.
- **Data Impact:** Zero impact on existing tables.
- **Backfill Requirements:** None.
- **Rollback Strategy:** `Schema::dropIfExists('system_restore_commit_decisions')`.
- **Compatibility:** System restore durability metadata.

#### Migration 2: `2026_11_30_170000_add_tier_and_visibility_to_plans_table.php`
- **Tables Affected:** `plans` (Altered Table)
- **Columns Added:**
  - `tier` (`string(32)`, default: `'standard'`)
  - `is_active` (`boolean`, default: `true`, indexed)
  - `is_public` (`boolean`, default: `true`, indexed)
  - `custom_duration_days` (`unsignedInteger`, nullable)
- **Data Impact:** Existing 3 plans (`id: 1`, `id: 85`, `id: 86`) automatically receive `tier='standard'`, `is_active=1`, `is_public=1`. No rows modified or deleted.
- **Backfill Requirements:** None (defaults handle existing rows).
- **Rollback Strategy:** `Schema::table('plans', fn($t) => $t->dropColumn(['tier', 'is_active', 'is_public', 'custom_duration_days']))`.
- **Compatibility:** Fully backward-compatible.

#### Migration 3: `2026_11_30_170100_create_plan_limits_table.php`
- **Tables Affected:** `plan_limits` (New Table)
- **Columns:** `id`, `plan_id` (foreign key to `plans.id`, cascade delete), `max_stores`, `max_products`, `max_monthly_sales`, `max_users`, `max_warehouses`, `timestamps`.
- **Data Impact:** Zero impact on existing tables.
- **Backfill Requirements:** Optional: create default limit rows (`-1` = unlimited) for existing 3 plans so Super Admin sees initial limit entries in UI.
- **Rollback Strategy:** `Schema::dropIfExists('plan_limits')`.
- **Compatibility:** `SubscriptionQuotaService` falls back to `PlanLimit::UNLIMITED` if no limit row exists.

#### Migration 4: `2026_11_30_170200_create_private_plan_offers_and_targets_tables.php`
- **Tables Affected:** `private_plan_offers`, `private_plan_targets` (New Tables)
- **Columns:** Offer metadata (discounts, custom pricing, expiry) and targeted account owner user assignments.
- **Data Impact:** Zero impact on existing tables.
- **Backfill Requirements:** None.
- **Rollback Strategy:** `Schema::dropIfExists('private_plan_targets')`, then `Schema::dropIfExists('private_plan_offers')`.
- **Compatibility:** Completely additive.

#### Migration 5: `2026_11_30_170300_create_system_notifications_table.php`
- **Tables Affected:** `system_notifications` (New Table)
- **Columns:** In-app notification ledger (`user_id`, `subscription_id`, `type`, `title`, `message`, `is_read`, `data`).
- **Data Impact:** Zero impact on existing tables.
- **Backfill Requirements:** None.
- **Rollback Strategy:** `Schema::dropIfExists('system_notifications')`.
- **Compatibility:** Completely additive.

#### Migration 6: `2026_11_30_170400_create_subscription_reminder_logs_table.php`
- **Tables Affected:** `subscription_reminder_logs` (New Table)
- **Columns:** Deduplication ledger for reminder emails/notifications.
- **Data Impact:** Zero impact on existing tables.
- **Backfill Requirements:** None.
- **Rollback Strategy:** `Schema::dropIfExists('subscription_reminder_logs')`.
- **Compatibility:** Completely additive.

#### Migration 7: `2026_11_30_170500_create_subscription_audit_logs_table.php`
- **Tables Affected:** `subscription_audit_logs` (New Table)
- **Columns:** Immutable administrative audit history (`subscription_id`, `user_id`, `performed_by`, `action_type`, `previous_state`, `new_state`, `reason`).
- **Data Impact:** Zero impact on existing tables.
- **Backfill Requirements:** None.
- **Rollback Strategy:** `Schema::dropIfExists('subscription_audit_logs')`.
- **Compatibility:** Completely additive.

#### Migration 8: `2026_11_30_170600_add_grace_period_and_offer_to_subscriptions_table.php`
- **Tables Affected:** `subscriptions` (Altered Table)
- **Columns Added:**
  - `offer_id` (`unsignedBigInteger`, nullable, foreign key to `private_plan_offers.id` on delete set null)
  - `grace_period_ends_at` (`dateTime`, nullable, indexed)
- **Data Impact:** Nullable columns. All 4 existing subscriptions remain unchanged with `null` grace periods and `null` offer IDs.
- **Backfill Requirements:** None.
- **Rollback Strategy:** `Schema::table('subscriptions', fn($t) => $t->dropColumn(['offer_id', 'grace_period_ends_at']))`.
- **Compatibility:** Fully backward-compatible.

#### Migration 9: `2026_11_30_183000_add_customer_and_supplier_limits_to_plan_limits_table.php`
- **Tables Affected:** `plan_limits` (Altered Table)
- **Columns Added:** `max_customers` (default `-1`), `max_suppliers` (default `-1`).
- **Data Impact:** Extends the newly created `plan_limits` table with customer and supplier quota columns.
- **Backfill Requirements:** None.
- **Rollback Strategy:** `Schema::table('plan_limits', fn($t) => $t->dropColumn(['max_customers', 'max_suppliers']))`.
- **Compatibility:** Fully backward-compatible.

---

## 7. Next Steps & Approval Request

1. **User Approval Required:** Please review the exact 9-migration plan detailed in Section 6.
2. **Upon Approval:**
   - Deploy the approved code files (`app/`, `config/`, `routes/`, `resources/`, `database/migrations/`) to `/home/u776743488/stockmate_app`.
   - Deploy the compiled production frontend bundle (`public/js/app.js` and `public/mix-manifest.json`) to both `stockmate_app/public` and the live webroot `/home/u776743488/domains/pnextmedia.com/public_html/stockmate`.
   - Execute the 9 approved migrations using `/opt/alt/php83/usr/bin/php artisan migrate --force`.
   - Rebuild Laravel caches (`config:cache`, `route:cache`, `view:cache`).
   - Run live production smoke tests against `https://stockmate.pnextmedia.com`.
   - Compile and submit `STOCKMATE_PRODUCTION_DEPLOYMENT_REPORT.md`.
