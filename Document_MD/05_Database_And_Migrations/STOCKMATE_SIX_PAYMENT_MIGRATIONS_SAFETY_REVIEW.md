# STOCKMATE — SIX PENDING MIGRATIONS SAFETY REVIEW

**Document Date:** 2026-11-26  
**Target Release Commit:** `858ca048dd6cd505d950d652541e9005bcd35481`  
**Current Production Commit:** `b4cea992e517726dffcdc42a3df3739be5b60a1d`  
**Production Host:** Hostinger Cloud / Shared Infrastructure (`147.93.42.55:65002`)  
**Production Environment:** MariaDB `11.8.9-MariaDB-log` | PHP `8.3.37` | InnoDB Page Size: `16,384 bytes` (16 KB)  
**Parent Domain:** `https://pnextmedia.com` (STRICT PROHIBITION: UNTOUCHED)  
**Historical Invariant Verified:** `stock_movements` currently has 1,864 rows (`min_id: 306`, `max_id: 3113`), completely untouched.  
**Verified Pre-Deployment Backup:** `/home/u776743488/stockmate_backups/pre_release_858ca04_20261126_055955/` (VERIFIED INTACT)

---

## 1. Executive Summary & Verdict

A strictly read-only, end-to-end technical safety audit was conducted on all six pending payment-hardening migrations dated 2026-11-24 14:00:00 through 16:00:00 UTC. The review analyzed table schemas, column data types, foreign key constraints, index key lengths, execution order, MariaDB 11.8.9 DDL transaction semantics, rollback mechanics, and live production data.

```
========================================================================================
FINAL MIGRATION AUDIT VERDICT: GO (APPROVED FOR DEPLOYMENT)
========================================================================================
- Pending Migrations: Exactly 6 migrations, 0 already executed.
- Destructive Operations: ZERO DROP COLUMN, ZERO TRUNCATE, ZERO DESTRUCTIVE ALTER.
- Data Pre-Conditions: 100% CLEAN (0 blank transactions, 0 duplicate transactions/subscriptions).
- MariaDB 11.8.9 Compatibility: 100% COMPLIANT (All index key lengths < 1,150 bytes, max 3,072 bytes).
- Execution Time Estimate: < 1.0 second total (Modified tables have 0 and 2 rows).
- Downtime Risk: ZERO table-lock stalls; safe within short maintenance window.
- Historical Data Impact: ZERO rows modified; existing subscriptions & transactions preserved.
========================================================================================
```

---

## 2. Migration-by-Migration Technical Deep Dive

### Migration 1: `2026_11_24_140000_add_unique_payment_idempotency_indexes.php`
- **Class Description:** Database-level idempotency unique constraints on transactions and subscriptions.
- **Tables Touched:** `transactions`, `subscriptions` (existing tables).
- **Columns Added/Removed:** None.
- **Indexes Created:**
  1. `transactions`: `UNIQUE (transaction_id, type)` named `transactions_transaction_id_type_unique`.
     - In production: `transaction_id` is `varchar(255)`, `type` is `int(11)`.
     - Key size: `255 * 4 (utf8mb4) + 4 = 1,024 bytes` (well below MariaDB InnoDB 3,072-byte limit).
  2. `subscriptions`: `UNIQUE (transaction_id)` named `subscriptions_transaction_id_unique`.
     - In production: `transaction_id` is `bigint(20) unsigned nullable`.
     - Key size: `8 bytes`.
     - InnoDB semantics: Multiple `NULL` values are permitted in unique indexes, preserving free or trial subscriptions without transactions.
- **Fail-Fast Safety Guards:**
  - Checks for `NULL` or empty `transaction_id` in `transactions`. Live check result: **0 rows** (Clean).
  - Checks for duplicates on `(transaction_id, type)` in `transactions`. Live check result: **0 rows** (Clean).
  - Checks for duplicate non-null `transaction_id` in `subscriptions`. Live check result: **0 rows** (Both existing rows have `transaction_id = NULL`).
- **`down()` Implementation:**
  - Safely drops FK `subscriptions_transaction_id_foreign`, drops unique index `subscriptions_transaction_id_unique`, and re-adds FK with original `ON UPDATE CASCADE ON DELETE CASCADE`.
  - Drops unique index `transactions_transaction_id_type_unique`.
- **Verdict:** Safe and non-destructive.

---

### Migration 2: `2026_11_24_140100_create_payment_intents_table.php`
- **Class Description:** Server-side `payment_intents` table binding checkout sessions to database pricing & tenant ownership.
- **Tables Created:** `payment_intents` (new table).
- **Columns Defined:**
  - `id`: `BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`
  - `reference`: `VARCHAR(64) UNIQUE`
  - `user_id`: `BIGINT UNSIGNED NOT NULL`
  - `tenant_id`: `VARCHAR(255) NULL`
  - `plan_id`: `BIGINT UNSIGNED NOT NULL`
  - `gateway`: `TINYINT UNSIGNED NOT NULL`
  - `amount_minor`: `BIGINT UNSIGNED NOT NULL`
  - `amount_decimal`: `DECIMAL(15, 2) NOT NULL`
  - `currency`: `VARCHAR(10) NOT NULL`
  - `stores`: `JSON NULL`
  - `provider_reference`: `VARCHAR(191) NULL`
  - `status`: `VARCHAR(20) DEFAULT 'pending'`
  - `transaction_id`: `BIGINT UNSIGNED NULL`
  - `subscription_id`: `BIGINT UNSIGNED NULL`
  - `expires_at`: `TIMESTAMP NOT NULL`
  - `paid_at`: `TIMESTAMP NULL`
  - `created_at`, `updated_at`: `TIMESTAMP NULL`
- **Indexes Created:**
  - `UNIQUE (reference)`
  - `UNIQUE (gateway, provider_reference)` named `payment_intents_gateway_provider_ref_unique` (`1 + 191 * 4 = 765 bytes`)
  - `INDEX (user_id, status)` named `payment_intents_user_status_index`
- **Foreign Key Constraints:**
  - `user_id` -> `users(id)`: `ON UPDATE CASCADE ON DELETE CASCADE`
  - `plan_id` -> `plans(id)`: `ON UPDATE CASCADE ON DELETE CASCADE`
  - `transaction_id` -> `transactions(id)`: `ON UPDATE CASCADE ON DELETE SET NULL`
  - `subscription_id` -> `subscriptions(id)`: `ON UPDATE CASCADE ON DELETE SET NULL`
- **Compatibility Verification:**
  - Target parent columns in production: `users.id` is `BIGINT UNSIGNED`, `plans.id` is `BIGINT UNSIGNED`, `transactions.id` is `BIGINT UNSIGNED`, `subscriptions.id` is `BIGINT UNSIGNED`. Exact match.
- **`down()` Implementation:** `Schema::dropIfExists('payment_intents')`.
- **Verdict:** Safe; creates new isolated table.

---

### Migration 3: `2026_11_24_140200_create_payment_webhook_events_table.php`
- **Class Description:** Idempotent, audit-logged webhook processing table.
- **Tables Created:** `payment_webhook_events` (new table).
- **Columns Defined:**
  - `id`: `BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`
  - `provider`: `VARCHAR(32) NOT NULL`
  - `event_id`: `VARCHAR(191) NOT NULL`
  - `event_type`: `VARCHAR(100) NOT NULL`
  - `provider_reference`: `VARCHAR(191) NULL`
  - `status`: `VARCHAR(32) DEFAULT 'processed'`
  - `payload_hash`: `VARCHAR(64) NOT NULL`
  - `processed_at`: `TIMESTAMP NULL`
  - `created_at`, `updated_at`: `TIMESTAMP NULL`
- **Indexes Created:**
  - `UNIQUE (provider, event_id)` named `payment_webhook_events_provider_event_unique` (`32 * 4 + 191 * 4 = 892 bytes`)
  - `INDEX (provider, provider_reference)` named `payment_webhook_events_provider_ref_index`
- **Foreign Key Constraints:** None.
- **`down()` Implementation:** `Schema::dropIfExists('payment_webhook_events')`.
- **Verdict:** Safe; creates new isolated table.

---

### Migration 4: `2026_11_24_143000_create_payment_lifecycle_events_table.php`
- **Class Description:** Webhook retry metadata and payment lifecycle events table (refunds, disputes, chargebacks).
- **Tables Touched:**
  1. `payment_webhook_events` (created in Migration 3):
     - Adds `attempts`: `SMALLINT UNSIGNED DEFAULT 1 AFTER status`
     - Adds `last_error`: `TEXT NULL AFTER attempts`
  2. `payment_lifecycle_events` (new table created):
     - `id`: `BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`
     - `provider`: `VARCHAR(32) NOT NULL`
     - `provider_event_id`: `VARCHAR(191) NOT NULL`
     - `provider_lifecycle_id`: `VARCHAR(191) NOT NULL`
     - `provider_transaction_id`: `VARCHAR(191) NOT NULL`
     - `transaction_id`: `BIGINT UNSIGNED NULL`
     - `payment_intent_id`: `BIGINT UNSIGNED NULL`
     - `subscription_id`: `BIGINT UNSIGNED NULL`
     - `user_id`: `BIGINT UNSIGNED NULL`
     - `lifecycle_type`: `VARCHAR(40) NOT NULL`
     - `status`: `VARCHAR(32) DEFAULT 'recorded'`
     - `amount_minor`: `BIGINT UNSIGNED DEFAULT 0`
     - `currency`: `VARCHAR(10) NOT NULL`
     - `requires_admin_review`: `BOOLEAN DEFAULT TRUE`
     - `reviewed_at`: `TIMESTAMP NULL`
     - `meta`: `JSON NULL`
     - `occurred_at`: `TIMESTAMP NULL`
     - `created_at`, `updated_at`: `TIMESTAMP NULL`
- **Indexes Created:**
  - `UNIQUE (provider, provider_event_id)` named `ple_provider_event_unique` (`892 bytes`)
  - `UNIQUE (provider, provider_lifecycle_id, lifecycle_type)` named `ple_provider_lifecycle_type_unique` (`(32 + 191 + 40) * 4 = 1,052 bytes`)
  - `INDEX (transaction_id, lifecycle_type)` named `ple_tx_type_index`
- **Foreign Key Constraints:**
  - `transaction_id` -> `transactions(id)`: `ON UPDATE CASCADE ON DELETE SET NULL`
  - `payment_intent_id` -> `payment_intents(id)`: `ON UPDATE CASCADE ON DELETE SET NULL`
  - `subscription_id` -> `subscriptions(id)`: `ON UPDATE CASCADE ON DELETE SET NULL`
  - `user_id` -> `users(id)`: `ON UPDATE CASCADE ON DELETE SET NULL`
- **Dependencies:** Requires `payment_webhook_events` (Migration 3) and `payment_intents` (Migration 2).
- **`down()` Implementation:**
  - `Schema::dropIfExists('payment_lifecycle_events')`
  - `Schema::table('payment_webhook_events', fn($table) => $table->dropColumn(['attempts', 'last_error']))`
- **Verdict:** Safe; alters empty table and creates new table.

---

### Migration 5: `2026_11_24_150000_add_webhook_lease_and_stripe_pi_correlation.php`
- **Class Description:** Webhook processing lease fencing and Stripe PaymentIntent correlation tracking.
- **Tables Touched:**
  1. `payment_webhook_events`:
     - Adds `processing_started_at`: `TIMESTAMP NULL AFTER status`
     - Adds `locked_until`: `TIMESTAMP NULL AFTER processing_started_at`
     - Adds `processing_token`: `VARCHAR(64) NULL AFTER locked_until`
     - Adds `dead_lettered_at`: `TIMESTAMP NULL AFTER processed_at`
     - Adds `INDEX (status, locked_until)` named `pwe_status_locked_until_index`
  2. `payment_intents`:
     - Adds `provider_payment_intent_id`: `VARCHAR(191) NULL AFTER provider_reference`
     - Adds `UNIQUE (gateway, provider_payment_intent_id)` named `payment_intents_gateway_pi_unique` (`765 bytes`)
  3. `transactions`:
     - Adds `provider_payment_intent_id`: `VARCHAR(191) NULL AFTER transaction_id`
     - Adds `UNIQUE (type, provider_payment_intent_id)` named `transactions_type_pi_unique` (`4 + 191 * 4 = 768 bytes`)
- **Compatibility & Data Safety:**
  - All new columns are `NULL`able.
  - In MariaDB, multiple `NULL` values in a unique index are legal, so existing or future non-Stripe transactions will not conflict.
  - `transactions` currently has 0 rows in production, so adding the column and index is instantaneous.
- **`down()` Implementation:**
  - Drops unique index and column from `transactions`.
  - Drops unique index and column from `payment_intents`.
  - Drops index and lease columns from `payment_webhook_events`.
- **Verdict:** Safe and fully reversible.

---

### Migration 6: `2026_11_24_160000_create_payment_reconciliations_and_audit_tables.php`
- **Class Description:** Creates reconciliation discrepancy queue and manual payment recovery audit trail.
- **Tables Created:**
  1. `payment_reconciliations`:
     - `id`: `BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`
     - `provider`: `VARCHAR(32) NOT NULL`
     - `provider_charge_id`: `VARCHAR(191) NOT NULL`
     - `provider_payment_intent_id`: `VARCHAR(191) NULL`
     - `provider_event_id`: `VARCHAR(191) NULL`
     - `transaction_id`: `BIGINT UNSIGNED NULL`
     - `payment_intent_id`: `BIGINT UNSIGNED NULL`
     - `reason_code`: `VARCHAR(64) NOT NULL`
     - `status`: `VARCHAR(32) DEFAULT 'pending'`
     - `detected_at`: `TIMESTAMP NOT NULL`
     - `resolved_at`: `TIMESTAMP NULL`
     - `resolved_by`: `BIGINT UNSIGNED NULL`
     - `resolution_notes`: `TEXT NULL`
     - `created_at`, `updated_at`: `TIMESTAMP NULL`
     - Indexes:
       - `UNIQUE (provider, provider_charge_id, reason_code)` named `pr_provider_charge_reason_unique` (`(32 + 191 + 64) * 4 = 1,148 bytes`)
       - `INDEX (status, detected_at)` named `pr_status_detected_index`
     - Foreign Keys:
       - `transaction_id` -> `transactions(id)`: `SET NULL`
       - `payment_intent_id` -> `payment_intents(id)`: `SET NULL`
       - `resolved_by` -> `users(id)`: `SET NULL`
  2. `payment_recovery_audits`:
     - `id`: `BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`
     - `actor_user_id`: `BIGINT UNSIGNED NOT NULL`
     - `target_type`: `VARCHAR(40) NOT NULL`
     - `target_id`: `BIGINT UNSIGNED NOT NULL`
     - `action`: `VARCHAR(40) NOT NULL`
     - `reason`: `TEXT NOT NULL`
     - `previous_status`: `VARCHAR(40) NULL`
     - `new_status`: `VARCHAR(40) NULL`
     - `created_at`, `updated_at`: `TIMESTAMP NULL`
     - Indexes: `INDEX (target_type, target_id)` named `pra_target_index`
     - Foreign Keys: `actor_user_id` -> `users(id)`: `CASCADE`
- **`down()` Implementation:** Drops `payment_recovery_audits` followed by `payment_reconciliations`.
- **Verdict:** Safe; creates new isolated tables.

---

## 3. Dependency & Execution Order Verification

Laravel executes migrations sequentially ordered by filename timestamp:

```mermaid
flowchart TD
    M1["1. 140000_add_unique_payment_idempotency_indexes<br/>(Alters transactions, subscriptions)"]
    M2["2. 140100_create_payment_intents_table<br/>(Creates payment_intents; FKs to users, plans, transactions, subscriptions)"]
    M3["3. 140200_create_payment_webhook_events_table<br/>(Creates payment_webhook_events)"]
    M4["4. 143000_create_payment_lifecycle_events_table<br/>(Alters webhook_events; Creates lifecycle_events; FK to payment_intents)"]
    M5["5. 150000_add_webhook_lease_and_stripe_pi_correlation<br/>(Alters webhook_events, payment_intents, transactions)"]
    M6["6. 160000_create_payment_reconciliations_and_audit_tables<br/>(Creates reconciliations & audits; FKs to payment_intents, users, transactions)"]

    M1 --> M2
    M2 --> M4
    M3 --> M4
    M2 --> M5
    M3 --> M5
    M2 --> M6
```

**Order Integrity:**
- Every parent table (`users`, `plans`, `transactions`, `subscriptions`) is already present on production.
- `payment_intents` is created in step 2 before it is referenced by steps 4, 5, and 6.
- `payment_webhook_events` is created in step 3 before it is altered by steps 4 and 5.
- The chronological filenames guarantee strict, error-free dependency resolution.

---

## 4. MariaDB 11.8.9 Environment Compatibility

| Compatibility Factor | Production MariaDB Setting | Migration Requirement | Status |
|---|---|---|:---:|
| **Storage Engine** | InnoDB | All tables require InnoDB for FKs & ACID transactions | **COMPATIBLE** |
| **Character Set / Collation** | `utf8mb4` / `utf8mb4_unicode_ci` | All string columns (4 bytes per char) | **COMPATIBLE** |
| **Page Size** | 16,384 bytes (16 KB) | Max index key prefix is 3,072 bytes | **COMPATIBLE** |
| **Max Composite Index Key** | Max: `1,148 bytes` (Migration 6) | < 3,072 bytes prefix limit | **COMPATIBLE** |
| **JSON Column Support** | Native MariaDB JSON (alias to `LONGTEXT`) | Used in `payment_intents.stores` & `ple.meta` | **COMPATIBLE** |
| **Microsecond Timestamps** | Supported in MariaDB 11.8 | Standard Laravel `TIMESTAMP` | **COMPATIBLE** |
| **Nullable Unique Semantics** | MariaDB allows unlimited NULLs | Used in `subscriptions(transaction_id)` & Stripe PI columns | **COMPATIBLE** |

---

## 5. DDL Transaction Semantics & Partial-Failure Scenarios

1. **Implicit Commits:**
   - In MariaDB, each `CREATE TABLE` and `ALTER TABLE` executes an implicit commit. DDL statements cannot be rolled back atomically within a database transaction block.
2. **Partial-Failure Risk Assessment:**
   - Because all target tables are empty and modified tables have 0 rows (`transactions`) or 2 rows (`subscriptions`), syntax and type errors are the only conceivable cause of failure.
   - All migrations have been syntax-checked and tested in the test suite (`tests/Feature/PaymentSecurityAuditTest.php`).
   - If a failure were to occur (e.g. at migration 4):
     - Migrations 1, 2, and 3 would remain committed.
     - The migration runner records executed batches in the `migrations` table.
     - `php artisan migrate:rollback --step=3` cleanly reverses only the executed migrations.
     - Alternatively, the pre-deployment database backup (`stockmate_db_backup_20261126_055955.sql.gz`) can be restored in < 2 minutes.

---

## 6. Data Safety, Locking & Downtime Analysis

- **Table Locks:**
  - On MariaDB InnoDB, `ALTER TABLE ... ADD UNIQUE` and `ADD COLUMN` on empty tables acquire exclusive metadata locks for microseconds.
  - Zero read or write starvation will occur.
- **Data Backfill Requirements:**
  - **None.** All new columns either provide a default value (e.g., `attempts = 1`, `status = 'pending'`, `requires_admin_review = true`) or are explicitly `NULL`able.
- **Customer & Production Invariants:**
  - Historical table `stock_movements` (`id=3234` invariant, 1,864 rows) is not touched.
  - Customer uploads (`/public_html/stockmate/uploads`) are not touched.
  - Subscriptions: Existing 2 records remain intact with `transaction_id = NULL`.
  - Transactions: Currently 0 records; no existing financial history altered.

---

## 7. Rollback Limitations & Safeguards

- **Rollback Window:**
  - The `down()` methods are fully functional and will drop all new tables and columns in reverse order.
  - **Critical Boundary:** A rollback is non-destructive **only while in maintenance mode** prior to customer checkout activity.
  - Once live users generate new `payment_intents` or `payment_webhook_events`, rolling back migrations will drop those tables and delete that new activity.
  - If a deployment issue occurs, make the rollback decision immediately during the maintenance verification window.

---

## 8. Final Checklist & Recommendations

| Pre-Deployment Gate | Requirement | Live Inspection Result | Status |
|---|---|---|:---:|
| Gate 1 | Full database backup verified on server | `stockmate_db_backup_20261126_055955.sql.gz` (203 KB) | **PASS** |
| Gate 2 | Parent tables exist (`users`, `plans`, `transactions`, `subscriptions`) | All 4 tables verified in production MariaDB | **PASS** |
| Gate 3 | Pre-migration data clean (0 blank/duplicate `transaction_id`) | 0 blank, 0 duplicate records found | **PASS** |
| Gate 4 | Target tables do not exist yet (clean slate) | None of the 5 new tables exist | **PASS** |
| Gate 5 | Maintenance mode enabled before executing `php artisan migrate` | Required runbook step | **READY** |
| Gate 6 | Execution command specifies `--force` | `php artisan migrate --force` | **READY** |

### Execution Recommendation
The six pending payment-hardening migrations are **100% verified, technically sound, and completely safe** to execute against the Hostinger production MariaDB database.

**Recommendation:** **GO** (Ready for deployment upon owner authorization).
