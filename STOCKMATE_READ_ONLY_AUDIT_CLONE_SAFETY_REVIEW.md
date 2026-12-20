# STOCKMATE — OPTION A AUDIT CLONE SAFETY REVIEW

**Project:** `/Users/macminim4/Projects/StockMate_Final`  
**Branch:** `fix/profit-calculation-and-user-role`  
**Baseline HEAD:** `69d79b7d579c14450138bf62db176d45f99558bf`  
**Reviewed Document:** [STOCKMATE_READ_ONLY_DB_USER_SETUP_GUIDE.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_READ_ONLY_DB_USER_SETUP_GUIDE.md)  
**Review Date:** `2026-12-20`  
**Status:** **PREPARATION REVIEW ONLY — ZERO DB / USER / FILE MUTATIONS EXECUTED**

---

## 1. Executive Summary & Check Scorecard

**Overall Assessment:** **Option A (Hostinger separate audit database + hPanel `Read only` / `SELECT`-only user) can safely support the StockMate RBAC V3 audit ONLY if implemented as a minimized, sanitized 10-table RBAC audit copy (`Option A-Minimized`) rather than an unsanitized full production clone**, and subject to verifying live `ROW_FORMAT` preservation and snapshot freshness.

| Check # | Safety / Technical Area | Verdict | Core Finding |
|---|---|---|---|
| **1** | Sensitive data categories & full clone exposure risk | **`CONDITIONAL`** | Full schema contains tokens, password hashes, payment/SMS secrets, customer/supplier PII, and full sales/purchase financials unnecessary for RBAC V3 SQL (`0A–8B`). |
| **2** | Hostinger hPanel separate DB + independent `SELECT`-only user | **`PASS`** *(subject to plan DB slot/quota)* | Supported natively in hPanel (`Databases -> Connection -> Access -> Change -> Read only` / `SELECT`-only). Live plan quota `UNVERIFIED` until owner checks hPanel. |
| **3** | Preservation of schema, indexes, FKs, migrations & RBAC relations | **`CONDITIONAL`** | Preserved cleanly with proper dump/DDL flags; however, import into a new DB can alter `ROW_FORMAT` unless explicit `ROW_FORMAT` is preserved in `CREATE TABLE`, affecting Query `7A` parity. |
| **4** | Credential-safe access via `hostinger-stockmate` SSH | **`PASS`** | Key-based SSH + `/var/lib/mysql/mysql.sock` + `chmod 600` `~/.my_rbac_ro.cnf` accesses the audit DB without reading `.env` or passing passwords on CLI. |
| **5** | Secure cleanup procedure (DB, user, temp files, client config) | **`PASS`** | Deterministic deletion workflow covers `~/.my_rbac_ro.cnf`, any temporary dump files, and hPanel audit DB/user teardown. |
| **6** | Snapshot freshness limitations & conditional conclusions | **`CONDITIONAL`** | Audit clone is frozen at snapshot time `T0`; live user/store/role counts remain `T0`-bounded (`ESTIMATE`/freshness-limited) until pre-cutover delta check. |
| **7** | Full clone vs minimized/sanitized audit copy recommendation | **`PASS` (`Minimized/Sanitized` Recommended)** | The 10 RBAC tables form a **100% closed FK subgraph** (`database/migrations/` verified); minimized + sanitized copy gives identical V3 audit accuracy with minimal exposure. |

---

## 2. Detailed Verification by Required Check

### Check 1 — Sensitive Data Categories & Full Clone Exposure Risk (`CONDITIONAL`)
- **Evidence (Observed from Repository `database/migrations/`):**
  - **Authentication & Secret Tables:** `users` (`password` hashes, `remember_token`, `email`, `phone`), `personal_access_tokens` (Sanctum bearer token hashes), `password_resets`, `sadmin_settings` / `settings` (payment gateway secrets `stripe_secret`, `razorpay_secret`, SMTP passwords), `sms_settings` (SMS API credentials).
  - **PII Tables:** `customers`, `suppliers`, `stores` (`email`, `phone`, `address_line`, `bin_vat_number`, `tin_number`, `business_registration_number`), `contact_us`, `business_information`.
  - **Financial & Transaction Tables:** `sales`, `sale_items`, `sales_payments`, `sales_return`, `purchases`, `purchases_return`, `expenses`, `inventory_cost_layers`, `stock_movements`, `transactions`, `subscriptions`, `payment_intents`, `payment_webhook_events`, `payment_lifecycle_events`, `system_backups`, `system_restore_audits`, `pos_register`.
- **Risk of Full Clone:** RBAC V3 SQL queries (`0A–8B`) read **only 10 tables** and zero sensitive secrets/financials. Cloning all ~70+ tables copies tokens, gateway secrets, and PII unnecessarily onto an additional DB and any intermediate dump artifact.
- **Limitation:** Live production row sensitivity cannot be inspected directly without authorization.

### Check 2 — Hostinger hPanel Support for Separate Audit DB & `SELECT`-Only User (`PASS`)
- **Evidence:** Official Hostinger hPanel documentation confirms creating a separate database allocates a dedicated 1:1 user/password independent of `u776743488_pos`, and `Databases -> Connection -> Access -> Change` (or `Change permissions -> Choose privileges`) supports **Read only** (`SELECT`-only, clearing `INSERT`, `UPDATE`, `DELETE`, `Structure`, `Advanced`).
- **Limitation:** Available database slot count and storage quota on the owner's Hostinger plan remain **`UNVERIFIED`** until checked in hPanel.

### Check 3 — Schema, Index, FK, Migration & RBAC Preservation (`CONDITIONAL`)
- **Evidence (`database/migrations/` FK Closure Analysis):**
  - Verified outgoing FKs on the 10 RBAC tables (`tenants`, `users`, `stores`, `user_stores`, `roles`, `permissions`, `model_has_roles`, `model_has_permissions`, `role_has_permissions`, `migrations`):
    - `users.tenant_id -> tenants.id`
    - `stores.tenant_id -> tenants.id`, `stores.user_id -> users.id` (`stores.currency_id` is nullable `unsignedBigInteger` with **no** FK)
    - `user_stores.user_id -> users.id`, `user_stores.store_id -> stores.id`
    - `roles.tenant_id -> tenants.id`
    - `model_has_roles.role_id -> roles.id`
    - `model_has_permissions.permission_id -> permissions.id`
    - `role_has_permissions.permission_id -> permissions.id`, `role_has_permissions.role_id -> roles.id`
  - **Result:** Zero outgoing FKs reference tables outside these 10 tables — the RBAC subgraph is completely self-contained.
- **Critical Technical Caveats:**
  1. Dump/export MUST preserve exact DDL (`ENGINE`, `COLLATE`, `VARCHAR` lengths, all indexes, and FKs) without dropping `migrations` or constraints.
  2. **Row-Format Drift Caveat:** Creating tables in a fresh DB without preserving explicit `ROW_FORMAT=...` in `CREATE TABLE` adopts the MariaDB server default (`Dynamic`), which can mask a legacy `Compact`/`Redundant` `ROW_FORMAT` (`#1071` risk on `000001`) in live `u776743488_pos` during Query `7A`. Explicit `ROW_FORMAT` preservation (or recording live `information_schema.TABLES` `ROW_FORMAT` alongside the export) is required.
  3. Web-based phpMyAdmin imports enforce upload size limits; a 10-table minimized export avoids phpMyAdmin size timeouts that a full clone can hit.

### Check 4 — Credential-Safe SSH Access (`PASS`)
- **Evidence:** `hostinger-stockmate` connects via pre-configured key-based SSH (`u776743488@us-bos-web1851.main-hosting.eu`), `/var/lib/mysql/mysql.sock` is present on host, and `/home/u776743488/.my_rbac_ro.cnf` (`chmod 600`) lets the MariaDB client authenticate directly to the audit DB (`--defaults-file=... --defaults-group-suffix=...`) without touching `/home/u776743488/pos_ddgbd_app/.env` or passing secrets on CLI.
- **Limitation:** Owner must provision `.my_rbac_ro.cnf` directly on the server (or inject credentials outside report/chat logs).

### Check 5 — Secure Cleanup Procedure (`PASS`)
Owner/operator post-audit teardown sequence (to execute ONLY after audit completion):
1. Remove `/home/u776743488/.my_rbac_ro.cnf` (`rm -f /home/u776743488/.my_rbac_ro.cnf`) and confirm absence (`test ! -f ~/.my_rbac_ro.cnf`).
2. Delete any temporary export/dump file (`shred -u` / `rm -f`); never place SQL files inside `/home/u776743488/domains/.../public_html/` or `/home/u776743488/pos_ddgbd_app/`.
3. Delete the temporary audit database (`u776743488_pos_audit`) via Hostinger hPanel `Databases` (automatically drops its 1:1 linked hPanel user; verify in hPanel DB list that only `u776743488_pos` remains).

### Check 6 — Snapshot Freshness Limitations & Conditional Audit Conclusions (`CONDITIONAL`)
- **Snapshot Drift (`T0` Bound):** Conclusions on live row counts (`roleless_users`, `model_has_roles`, `user_stores`, `multi-store` owners, `8A-Pre` lockout counts) are **EXACT only as of snapshot time `T0`**. Any new registrations, role changes, or store additions in `u776743488_pos` after `T0` are unseen by the clone (`CONDITIONAL` until refreshed before P1/P3 cutover).
- **Still Bounded by Ambiguity Rules:** Even on a fresh snapshot, `5A-3` and `>1`-store-per-tenant `ESTIMATE_AMBIGUOUS_ACTIVE_STORE` rows remain `ESTIMATE`, and `Area 8` remains a SQL simulation rather than live login proof.

### Check 7 — Full Clone vs Minimized/Sanitized Audit Copy Recommendation (`PASS`)
- **Decision:** **Minimized & Sanitized 10-Table RBAC Audit Copy (`Option A-Minimized`) is strongly recommended over a full clone.**
- Exporting **only** `tenants`, `users`, `stores`, `user_stores`, `roles`, `permissions`, `model_has_roles`, `model_has_permissions`, `role_has_permissions`, and `migrations` — with `users` (`first_name`, `last_name`, `email`, `phone`, `password`, `remember_token`) and `stores` (`email`, `phone`, `address_line`, `bin_vat_number`, `tin_number`) sanitized before/during staging — preserves 100% of V3 audit accuracy while keeping tokens, payment secrets, financials, and customer/supplier PII completely out of the audit database.

---

## 3. Exact Owner Actions Required (Before Any Execution)

1. Confirm Hostinger hPanel has 1 free database slot/quota for `u776743488_pos_audit`.
2. Decide between **Minimized & Sanitized 10-Table Audit Copy (Recommended)** vs full temporary clone in a private admin workspace (outside web roots).
3. Export from `u776743488_pos` preserving explicit `CREATE TABLE` DDL (`ENGINE`, `ROW_FORMAT`, indexes, FKs) + record live `SHOW VARIABLES LIKE 'version'`, `@@sql_mode`, and `information_schema.TABLES` `ROW_FORMAT` directly at export time.
4. Create `u776743488_pos_audit` in Hostinger hPanel, import the audit dataset, and set its dedicated DB user to **Read only** (`SELECT` only).
5. Place credentials strictly in `/home/u776743488/.my_rbac_ro.cnf` (`chmod 600`) without modifying `.env`, and authorize `SELECT`-only Query `0A–8B` execution.

---

## 4. Final Recommendation & Preservation Confirmation

- **Final Recommendation:** Approve **Option A-Minimized (10-table sanitized RBAC clone + hPanel `Read only` user + `~/.my_rbac_ro.cnf` via SSH)** for the production RBAC V3 audit; reject unsanitized full cloning unless strictly required and encrypted/isolated. Production deployment remains **`NO-GO`**.
- **Preservation Confirmed:** Zero databases/users created, zero SQL queries/exports/imports run, zero `.env` or credential reads, zero source/migration/test modifications, and Git state preserved cleanly on branch `fix/profit-calculation-and-user-role` at `HEAD` `69d79b7d579c14450138bf62db176d45f99558bf`.

Stopped cleanly and waiting for explicit owner approval.
