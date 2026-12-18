# STOCKMATE — PRODUCTION DATABASE MIGRATION RISK MATRIX
## Detailed Schema Analysis, DDL Mechanics & Failure Recovery Protocol

**Project:** StockMate Laravel Inventory & POS  
**Target Environment:** Hostinger Production (`https://stockmate.pnextmedia.com`)  
**Parent Domain:** `https://pnextmedia.com` (STRICT PROHIBITION: UNTOUCHED)  
**Release Commit:** `858ca048dd6cd505d950d652541e9005bcd35481`  
**Date:** November 25, 2026  
**Auditor / DevOps Agent:** Independent Release Verification Agent (Google DeepMind Antigravity)  
**Execution Mode:** STRICT READ-ONLY AUDIT & PREPARATION ONLY (Zero Migrations Executed)  
**Historical Invariant Verified:** `stock_movements.id = 3234` is **VERIFIED INTACT** (`product_id = 1369`, `quantity_after = 53`, `unit_cost = 8.99`).

---

## 1. Migration Scope Overview

The upcoming release introduces **six database migrations** supporting payment idempotency, webhook event leases, payment intents, and financial audit recovery. None of these migrations drop existing tables, alter existing column data types destructively, or truncate data.

| Migration File | Migration Class / Focus | Impacted Tables | Reversible? | Risk Level |
|---|---|---|:---:|:---:|
| `2026_11_24_140000` | Payment Idempotency Constraints | `transactions`, `subscriptions` | YES | LOW (Gated by Pre-flight) |
| `2026_11_24_140100` | Server Payment Intents | `payment_intents` (NEW) | YES | LOW (Additive) |
| `2026_11_24_140200` | Webhook Events Logging | `payment_webhook_events` (NEW) | YES | LOW (Additive) |
| `2026_11_24_143000` | Payment Lifecycle Events | `payment_lifecycle_events` (NEW) | YES | LOW (Additive) |
| `2026_11_24_150000` | Webhook Leases & Stripe Correlation | `payment_webhook_events`, `payment_intents`, `transactions` | YES | LOW (Additive) |
| `2026_11_24_160000` | Reconciliation & Recovery Audits | `payment_reconciliations` (NEW), `payment_recovery_audits` (NEW) | YES | LOW (Additive) |

---

## 2. Mandatory Pre-Flight Verification Queries (Gate 9)

Migration `2026_11_24_140000` contains fail-fast checks that throw a `RuntimeException` and abort the migration process if blank or duplicate transaction identifiers exist.

### Mandatory Pre-Deployment SQL Checks
The operator **MUST execute the following three read-only queries** on the production database before running `php artisan migrate`:

```sql
-- Query 1: Blank or NULL transaction_id values in transactions table
SELECT COUNT(*) AS blank_tx_count 
FROM transactions 
WHERE transaction_id IS NULL OR transaction_id = '';
-- EXPECTED RESULT: 0

-- Query 2: Duplicate transaction_id per type in transactions table
SELECT transaction_id, type, COUNT(*) AS duplicate_count 
FROM transactions 
GROUP BY transaction_id, type 
HAVING COUNT(*) > 1;
-- EXPECTED RESULT: 0 rows returned (Empty set)

-- Query 3: Duplicate transaction_id references across subscriptions table
SELECT transaction_id, COUNT(*) AS duplicate_sub_count 
FROM subscriptions 
WHERE transaction_id IS NOT NULL 
GROUP BY transaction_id 
HAVING COUNT(*) > 1;
-- EXPECTED RESULT: 0 rows returned (Empty set)
```

### Strict Gate Rules:
1. **Zero Means Proceed:** If and only if Query 1 returns `0`, Query 2 returns `0 rows`, and Query 3 returns `0 rows`, this blocking gate is passed.
2. **Any Non-Zero Result Means STOP:** If any count is greater than zero, **DO NOT RUN MIGRATIONS**. Stop immediately and escalate to the system owner.
3. **Never Auto-Delete or Modify Production Records:** Under no circumstances should an automated script or operator arbitrarily delete, truncate, or update production financial rows to force migration success. Historical financial integrity must be preserved.

---

## 3. Critical MySQL DDL Mechanics: Implicit Commits & Partial Failure Risks

Understanding how MySQL executes DDL statements is critical for safe production database management:

### A. Non-Transactional DDL (Implicit Commits)
- Unlike PostgreSQL, MySQL InnoDB **does NOT support transactional DDL**.
- Statements such as `CREATE TABLE`, `DROP TABLE`, `ALTER TABLE`, and `ADD UNIQUE KEY` automatically issue an **implicit commit** in MySQL.
- They **cannot be rolled back** using a standard database transaction (`DB::beginTransaction() / DB::rollBack()`).

### B. Partial Migration Failure Scenarios
If `php artisan migrate --force` executes:
- Suppose Migration 1, Migration 2, and Migration 3 execute successfully (tables `payment_intents` and `payment_webhook_events` are created).
- Migration 4 fails halfway through execution (e.g., due to an unexpected constraint or lock timeout).
- **The Result:**
  - Migrations 1, 2, and 3 are recorded in the `migrations` table and their schema changes remain permanently committed.
  - Migration 4 is **NOT recorded** in the `migrations` table, but any DDL statements in Migration 4 that executed before the failure point **are already committed in MySQL**!
  - The database is now in an unrecorded partial state.

### C. Why `migrate:rollback --force` is NOT a Universal Solution
- Blindly running `php artisan migrate:rollback --force` after a partial failure will rollback the migrations recorded in the latest batch.
- However, it **cannot roll back unrecorded schema changes** that were implicitly committed before Migration 4 threw its exception.
- Attempting to rerun `php artisan migrate --force` will fail with errors such as:
  ```text
  SQLSTATE[42S01]: Base table or view already exists: 1050 Table 'payment_lifecycle_events' already exists
  # or
  SQLSTATE[42S21]: Column already exists: 1060 Duplicate column name 'provider_payment_intent_id'
  ```

### D. Mandatory Recovery Protocol for Partial Migration Failure
If `php artisan migrate --force` fails at any point:
1. **STOP IMMEDIATELY.** Do not blindly run `migrate:rollback` and do not re-run `migrate`.
2. Inspect `php artisan migrate:status` to determine which migrations were recorded as "Ran".
3. Inspect `SHOW TABLES` and column definitions in MySQL to ascertain exact physical schema state.
4. **Primary Recovery Path:** If schema state is ambiguous, restore the database from the verified pre-deployment backup (`.sql.gz`) taken immediately prior to migration execution. This guarantees clean restoration to a known-good baseline.

---

## 4. Individual Migration Technical Audits

---

### Migration 1: `2026_11_24_140000_add_unique_payment_idempotency_indexes.php`

- **Impacted Tables:** `transactions`, `subscriptions`
- **Schema Operations:**
  - `ALTER TABLE transactions ADD UNIQUE KEY transactions_transaction_id_type_unique (transaction_id, type)`
  - `ALTER TABLE subscriptions ADD UNIQUE KEY subscriptions_transaction_id_unique (transaction_id)`
- **Safety Guards:**
  - Built-in PHP pre-checks verify zero NULL/blank transaction IDs and zero duplicates before executing `ALTER TABLE`.
- **Existing Production Data Risk:**
  - If pre-flight queries return zero, risk is LOW. MySQL allows multiple `NULL` values in `subscriptions(transaction_id)`, preserving free subscriptions.
- **Rollback Behavior (`down()`):**
  - Drops `transactions_transaction_id_type_unique`.
  - Temporarily drops foreign key `subscriptions_transaction_id_foreign`, drops unique index, and re-adds foreign key with `onUpdate('CASCADE')` and `onDelete('CASCADE')` (matching original schema in `2025_01_13_072018_create_subscriptions_table.php`).

---

### Migration 2: `2026_11_24_140100_create_payment_intents_table.php`

- **Impacted Tables:** `payment_intents` (NEW)
- **Schema Operations:**
  - `CREATE TABLE payment_intents` with 20 columns, primary key, unique `reference`, 4 secondary indexes, and 4 foreign keys (`users.id`, `plans.id`, `transactions.id`, `subscriptions.id`).
- **Existing Production Data Risk:**
  - NONE. Brand new table; existing records are not mutated.
- **Rollback Behavior (`down()`):**
  - `Schema::dropIfExists('payment_intents')`.

---

### Migration 3: `2026_11_24_140200_create_payment_webhook_events_table.php`

- **Impacted Tables:** `payment_webhook_events` (NEW)
- **Schema Operations:**
  - `CREATE TABLE payment_webhook_events` with 10 columns, primary key, unique compound key `['gateway', 'event_id']`, and secondary indexes.
- **Existing Production Data Risk:**
  - NONE. Brand new table.
- **Rollback Behavior (`down()`):**
  - `Schema::dropIfExists('payment_webhook_events')`.

---

### Migration 4: `2026_11_24_143000_create_payment_lifecycle_events_table.php`

- **Impacted Tables:** `payment_lifecycle_events` (NEW)
- **Schema Operations:**
  - `CREATE TABLE payment_lifecycle_events` with 17 columns, primary key, unique `idempotency_key`, secondary indexes, and 4 foreign keys (`payment_intents.id`, `transactions.id`, `subscriptions.id`, `users.id` with `onDelete set null`).
- **Existing Production Data Risk:**
  - NONE. Brand new audit table.
- **Rollback Behavior (`down()`):**
  - Drops foreign keys, then `Schema::dropIfExists('payment_lifecycle_events')`.

---

### Migration 5: `2026_11_24_150000_add_webhook_lease_and_stripe_pi_correlation.php`

- **Impacted Tables:** `payment_webhook_events`, `payment_intents`, `transactions`
- **Schema Operations:**
  - Adds 4 lease columns (`processing_started_at`, `locked_until`, `processing_token`, `dead_lettered_at`) and index to `payment_webhook_events`.
  - Adds nullable `provider_payment_intent_id` and unique index `['gateway', 'provider_payment_intent_id']` to `payment_intents`.
  - Adds nullable `provider_payment_intent_id` and unique index `['type', 'provider_payment_intent_id']` to existing `transactions` table.
- **Existing Production Data Risk:**
  - `provider_payment_intent_id` is nullable. Existing transaction rows default to `NULL`. Since MySQL allows multiple `NULL` values in a unique index, no collision occurs with existing data.
- **Rollback Behavior (`down()`):**
  - Reverses column and unique index additions.

---

### Migration 6: `2026_11_24_160000_create_payment_reconciliations_and_audit_tables.php`

- **Impacted Tables:** `payment_reconciliations` (NEW), `payment_recovery_audits` (NEW)
- **Schema Operations:**
  - `CREATE TABLE payment_reconciliations` with unique compound index and 3 foreign keys.
  - `CREATE TABLE payment_recovery_audits` with index and foreign key to `users.id`.
- **Existing Production Data Risk:**
  - NONE. Brand new operational audit tables.
- **Rollback Behavior (`down()`):**
  - `Schema::dropIfExists('payment_recovery_audits')` and `Schema::dropIfExists('payment_reconciliations')`.

---

## 5. Known Catalog Constraint: Excluded SKU Unique Index

### Background on SKU Duplicates (`0071871548601`)
- Previous forensic audits identified **exactly 3 duplicate SKU pairs** (6 records total) in the catalog database sharing barcode `0071871548601`:
  - Store 1: ID 1521 ("Oscar Mayer Bacon") & ID 1527 ("Oscar Mayer Turkey")
  - Store 387: ID 1680 & ID 1686
  - Store 816: ID 1839 & ID 1845
- **Origin:** Sourced from initial demo seed dataset (`northstar_usa_catalog.json`).

### Strict Exclusion Confirmation
- **Audit Confirmation:** A composite unique index on `products(tenant_id, product_code)` is **STRICTLY EXCLUDED** from this release.
- **Why It Must Not Be Added:** Any manual SQL or migration attempting `ALTER TABLE products ADD UNIQUE (tenant_id, product_code)` will fail with MySQL Error 1062 (Duplicate entry) and abort deployment.
- **Runtime Protection:** Application FormRequest validation (`CreateProductRequest`, `UpdateProductRequest`) actively prevents tenants from introducing duplicate SKUs at runtime, ensuring complete isolation without breaking historical demo catalog records.
- **No Cleanup Without Approval:** No data cleanup or modification of these 6 records may be performed without separate, explicit owner authorization.

---

## 6. Historical Invariant Protection: `stock_movements.id = 3234`

- Invariant record `stock_movements.id = 3234` (`tenant_id = f58e82d5-2dd0-460a-be33-2a6b8cda9ad1`, `product_id = 1369`, `quantity_after = 53`, `unit_cost = 8.99`) is completely outside the scope of all 6 migrations.
- None of the migrations create triggers, alter foreign keys, or modify data in `stock_movements`.
- The invariant remains 100% untouched.
