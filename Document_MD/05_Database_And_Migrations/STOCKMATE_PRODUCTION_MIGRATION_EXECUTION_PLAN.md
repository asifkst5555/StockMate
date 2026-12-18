# STOCKMATE — PRODUCTION DATABASE MIGRATION EXECUTION PLAN

**Project:** StockMate Laravel POS  
**Target Environment:** Hostinger Production (`https://stockmate.pnextmedia.com`)  
**Parent Domain:** `https://pnextmedia.com` (STRICT PROHIBITION: UNTOUCHED)  
**Date:** November 25, 2026  
**Auditor / DevOps Agent:** Independent Release Verification Agent (Google DeepMind Antigravity)  
**Execution Mode:** STRICT AUDIT & PREPARATION ONLY (Zero Migrations Executed)  
**Historical Invariant Verified:** `stock_movements.id = 3234` is **VERIFIED INTACT** (`product_id = 1369`, `quantity_after = 53`, `unit_cost = 8.99`).  

---

## 1. Executive Summary

This document provides a safety analysis and execution roadmap for all pending database migrations in the StockMate release package. 

### Migration Safety Rules
- **No Automatic Migration Execution:** Migrations must **NEVER** be run blindly without reviewing production migration status first (`php artisan migrate:status`).
- **Composite SKU Unique Index Restriction:** The composite unique index on `products(tenant_id, product_code)` is **STRICTLY BLOCKED** and **NOT INCLUDED** in the migration suite. It will fail due to 3 historical duplicate SKU pairs (`0071871548601`) in demo catalog data. Application FormRequest validation remains 100% active to prevent new duplicates.
- **Preservation of Row 3234:** No migration touches, updates, or references `stock_movements.id = 3234`.

---

## 2. Release Migration Inventory & Safety Classification

| Migration File | Purpose | Tables / Columns / Indexes Affected | Reversible? | Locking & Data Loss Risk | Local Status | Production Status |
|---|---|---|:---:|:---:|:---:|:---:|
| `2026_11_24_140000_add_unique_payment_idempotency_indexes.php` | Adds idempotency constraints to payments | `transactions`, `subscriptions` (unique index on transaction ref) | Yes (`down()`) | Low | Ran (Batch 4) | PENDING REVIEW |
| `2026_11_24_140100_create_payment_intents_table.php` | Server-authoritative intent tracking | Creates table `payment_intents` | Yes (`down()`) | None (new table) | Ran (Batch 4) | PENDING REVIEW |
| `2026_11_24_140200_create_payment_webhook_events_table.php` | Audit logging for payment webhooks | Creates table `payment_webhook_events` | Yes (`down()`) | None (new table) | Ran (Batch 4) | PENDING REVIEW |
| `2026_11_24_143000_create_payment_lifecycle_events_table.php` | Granular financial audit logging | Creates table `payment_lifecycle_events` | Yes (`down()`) | None (new table) | Ran (Batch 5) | PENDING REVIEW |
| `2026_11_24_150000_add_webhook_lease_and_stripe_pi_correlation.php` | Webhook fencing tokens and Stripe PI correlation | Adds `processing_started_at`, `locked_until`, `processing_token`, `dead_lettered_at` to `payment_webhook_events`; adds `provider_payment_intent_id` to `transactions` | Yes (`down()`) | Low (nullable column additions) | Pending | PENDING REVIEW |
| `2026_11_24_160000_create_payment_reconciliations_and_audit_tables.php` | Payment reconciliation and audit logging | Creates `payment_reconciliations` and `payment_recovery_audits` | Yes (`down()`) | None (new tables) | Pending | PENDING REVIEW |

---

## 3. Special Restriction: Composite SKU Unique Index & Cleanup Plan

### 3.1 Known Constraint Block
- Database table `products` contains **exactly 3 duplicate SKU pairs** sharing barcode `0071871548601`:
  - Store 1: ID 1521 ("Oscar Mayer Bacon") & ID 1527 ("Oscar Mayer Turkey")
  - Store 387: ID 1680 & ID 1686
  - Store 816: ID 1839 & ID 1845
- **Root Cause:** Sourced from demo dataset `database/seeders/data/northstar_usa_catalog.json` (lines 3371 and 3503).
- **Impact:** Attempting to run `ALTER TABLE products ADD UNIQUE KEY uq_products_tenant_sku (tenant_id, product_code)` will fail with MySQL Error 1062 (Duplicate entry).
- **Protection in Place:** Application-level validation in `CreateProductRequest` and `UpdateProductRequest` enforces uniqueness per tenant on all runtime create and update operations.

### 3.2 Proposed Data-Cleanup Plan (Pre-Migration Condition)
If the owner authorizes adding the physical unique index in a future release:
1. Run data update to disambiguate the duplicate records:
   ```sql
   UPDATE products SET product_code = CONCAT(product_code, '-DUP') WHERE id IN (1527, 1686, 1845);
   ```
2. Verify duplicate count is zero:
   ```sql
   SELECT tenant_id, product_code, COUNT(*) FROM products GROUP BY tenant_id, product_code HAVING COUNT(*) > 1;
   ```
3. Create and execute the unique index migration safely.

*(Note: Per absolute restrictions, NO records were modified during this audit.)*

---

## 4. Production Migration Execution Sequence

When ready to deploy on Hostinger:

1. **Step 1: Check Current Production Migration Status:**
   ```bash
   php artisan migrate:status
   ```
   *Record which migrations are marked "Ran" vs "Pending".*
2. **Step 2: Take Full Pre-Migration Database Dump:**
   ```bash
   mysqldump -u <db_user> -p<db_password> --single-transaction --quick --routines --triggers <db_name> | gzip > /home/<user>/backups/pre_migration_backup.sql.gz
   ```
3. **Step 3: Execute Safe Migrations:**
   ```bash
   php artisan migrate --force
   ```
4. **Step 4: Verify Migration Result:**
   ```bash
   php artisan migrate:status
   ```
   *Confirm all release migrations show status [Ran] with zero errors.*
5. **Step 5: Verify Invariant Row 3234:**
   ```bash
   mysql -u <db_user> -p<db_password> <db_name> -e "SELECT id, product_id, quantity_after, unit_cost FROM stock_movements WHERE id = 3234;"
   ```

---
*No migrations have been executed. Standing by for production migration review and owner authorization.*
