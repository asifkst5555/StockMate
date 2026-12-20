# STOCKMATE — PRODUCTION BACKUP VERIFICATION CHECKLIST & DEPLOYMENT / ROLLBACK RUNBOOK

**Project:** `/Users/macminim4/Projects/StockMate_Final`  
**Frozen Local Branch & HEAD:** `fix/profit-calculation-and-user-role` @ `69d79b7d579c14450138bf62db176d45f99558bf`  
**RBAC Migrations:**
1. `database/migrations/2026_12_20_000001_add_rbac_ownership_and_lifecycle_to_roles_table.php`
2. `database/migrations/2026_12_20_000002_create_rbac_audit_logs_table.php`
3. `database/migrations/2026_12_20_000003_seed_granular_report_permissions.php`  
**Partial DDL Recovery Guide:** [STOCKMATE_RBAC_MIGRATION_000001_PARTIAL_RECOVERY_GUIDE.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_RBAC_MIGRATION_000001_PARTIAL_RECOVERY_GUIDE.md)  
**Status:** **PREPARATION RUNBOOK ONLY — DO NOT EXECUTE WITHOUT EXPLICIT OWNER APPROVAL**

---

## PART A — FULL PRODUCTION BACKUP VERIFICATION CHECKLIST

Complete and verify **every** box before running P3 remediation or production migrations:

1. **Application Maintenance Quiescence (`Before Snapshot`):**
   - [ ] Put production into maintenance mode (`php artisan down --retry=60`) during approved low-traffic window so roles, users, stores, and orders are quiescent at snapshot time.
2. **Full Database Logical Backup (`u776743488_pos`):**
   - [ ] Capture full single-transaction dump (`--single-transaction --routines --events --triggers --hex-blob --default-character-set=utf8mb4 u776743488_pos`) plus separate targeted safety snapshot of RBAC/tenant/migration tables (`tenants`, `users`, `stores`, `user_stores`, `roles`, `permissions`, `model_has_roles`, `model_has_permissions`, `role_has_permissions`, `migrations`).
   - [ ] Store encrypted backup strictly **outside** web document root (`/home/u776743488/domains/ddgbd.com/public_html/`) and app directory (`/home/u776743488/pos_ddgbd_app/`), with `chmod 0600`.
3. **Backup Integrity & Non-Destructive Restore Verification:**
   - [ ] Verify SHA-256 checksum (`sha256sum`), gzip integrity (`gzip -t`), and `-- Dump completed` SQL footer.
   - [ ] Test restore into a **separate disposable verification database** (or local isolated MariaDB `12.3` container) and verify total table count, `migrations` latest batch (`2026_12_19_000004`), and exact row counts on `users`, `stores`, `roles`, `permissions`, `sales`, `purchases`.
4. **Application Filesystem & Asset Snapshot:**
   - [ ] Archive `/home/u776743488/pos_ddgbd_app` (including compiled `public/` assets, `storage/app/`, and untouched `.env` kept strictly private `chmod 0600` outside reports/Git).
   - [ ] Confirm Hostinger hPanel daily snapshot timestamp is recorded alongside manual dump SHA-256.

---

## PART B — CONTROLLED DEPLOYMENT SEQUENCE (`PRE-REMEDIATED DATA ONLY`)

1. **Pre-Deploy Gate Verification:**
   - [ ] V6 Read-Only Audit completed (`unsanitized_*_cnt = 0` on audit DB, `07_cleanup_and_recover.sh` completed, `u776743488_pos_audit` deleted).
   - [ ] P3 Legacy Account Remediation approved & executed (or audit confirmed zero active impacted lockouts).
   - [ ] Query `7A`/`7D` verified: `roles` uses `InnoDB` `ROW_FORMAT=Dynamic`, and check whether `roles` has single vs multiple `name = 'admin'` rows (note `000003::up()` attaches report permissions via `->where('name', 'admin')->where('guard_name', $guard)->value('id')`, which targets only the first matching `admin` row!).
   - [ ] Full Backup Verification Checklist (Part A) signed off.
2. **Code Release & Maintenance Window:**
   - [ ] `php artisan down` on production `/home/u776743488/pos_ddgbd_app`.
   - [ ] Deploy approved commit/tag & verified local production Webpack assets (`public/js/*`, `public/mix-manifest.json`).
   - [ ] Confirm `000001`, `000002`, and `000003` migration files are present in `/home/u776743488/pos_ddgbd_app/database/migrations/`.
3. **Controlled Migration Execution (`Additive & Reversible`):**
   - [ ] Inspect pending state first: `php artisan migrate:status` (confirm ONLY `2026_12_20_000001`, `000002`, `000003` are pending).
   - [ ] Execute migrations: `php artisan migrate --force`
   - **If `2026_12_20_000001` Fails Mid-Run (`Partial DDL`):**
     - **DO NOT** run `php artisan migrate:rollback` blindly (would roll back `2026_12_19_000004` instead of `000001`!).
     - Follow [STOCKMATE_RBAC_MIGRATION_000001_PARTIAL_RECOVERY_GUIDE.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_RBAC_MIGRATION_000001_PARTIAL_RECOVERY_GUIDE.md) (`information_schema` inspection -> add missing `roles_owner_store_scope_name_guard_unique` / `roles_owner_store_active_idx` after fixing `ROW_FORMAT=DYNAMIC` -> resume `migrate --force`).
4. **Post-Migration Verification & Smoke Tests:**
   - [ ] Verify `php artisan migrate:status` shows `Ran` for all three `2026_12_20_000001..000003` in the same latest batch.
   - [ ] Run read-only SQL checks (`3C`, `7A–7D`, `8A-Post`): confirm `roles.store_scope_id`, `roles_owner_store_scope_name_guard_unique`, `rbac_audit_logs`, all 8 report permissions attached to `admin`, and `LOCKOUT_* = 0` for active users.
   - [ ] Clear application permission/config caches safely (`php artisan permission:cache-reset`, `php artisan optimize:clear` ONLY if authorized for deployment cutover).
   - [ ] `php artisan up` and run authenticated smoke tests: `/api/login`, `/api/config`, Store Admin role provisioning & expense access, Manager POS + operational reports (`403` on P&L/valuation), POS Operator frontline sale (`403` on reports/cost/exports), and cross-store/foreign-store `403` denial.

---

## PART C — CONTROLLED ROLLBACK RUNBOOK

Choose the rollback path strictly matching the failure stage:

### Scenario 1 — `2026_12_20_000001` Failed Partway During `up()`
- Follow [STOCKMATE_RBAC_MIGRATION_000001_PARTIAL_RECOVERY_GUIDE.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_RBAC_MIGRATION_000001_PARTIAL_RECOVERY_GUIDE.md). **Never** execute blind `migrate:rollback`. If reverting instead of recovering forward, restore `u776743488_pos` from Part A's verified pre-deploy backup and revert application files to pre-deploy release.

### Scenario 2 — Cleanly Applied `000001–000003`, Rollback Needed Before New RBAC Data Is Created
1. `php artisan down`
2. Revert code + `public/` assets to pre-deploy release.
3. Execute reverse rollback strictly targeting the 3 new migrations (`batch` check first via `migrate:status`!):
   ```bash
   php artisan migrate:rollback --step=3 --force
   ```
   - `000003::down()` deletes the 8 granular report permissions and their `role_has_permissions` / `model_has_permissions` links, and resets permission cache.
   - `000002::down()` drops `rbac_audit_logs`.
   - `000001::down()` drops `roles_owner_store_scope_name_guard_unique` + virtual `store_scope_id` first, then FKs (`roles_deactivated_by_foreign`, `roles_store_id_foreign`, `roles_owner_user_id_foreign`), then `roles_owner_store_active_idx`, then the 10 added `roles` columns — verified cleanly with zero `#1553` errors on MariaDB `12.3.4` and MySQL `8.0.46`.
4. Confirm `migrate:status` ends at `2026_12_19_000004`, reset caches, `php artisan up`, and smoke-test `/api/login` + POS.

### Scenario 3 — Post-Deploy Traffic Already Wrote New Roles, Audit Logs, or P3 Remediations
- **Do NOT** run `migrate:rollback --step=3` (would permanently drop `owner_user_id`, `store_id`, lifecycle flags, and `rbac_audit_logs`).
- Restore `u776743488_pos` cleanly from Part A's verified logical backup during maintenance mode (`php artisan down`) and redeploy the previous code artifact.

---

## PART D — FINAL EXACT BLOCKERS REMAINING

1. **Owner Provisioning & Execution of V6 Minimized Audit (`01–07` + V3 `0A–3B`, `4–7D`, `8A-Pre`, `8B`):** Live `u776743488_pos` schema `ROW_FORMAT`, `NO_BACKSLASH_ESCAPES`, `admin` multiplicity (`7D`), roleless/orphan/direct-permission counts, and lockout counts remain `UNVERIFIED`.
2. **P3 Pre-Cutover Legacy Remediation:** Pending live audit counts & explicit owner decision per account using [STOCKMATE_LEGACY_ACCOUNT_REMEDIATION_TEMPLATE.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_LEGACY_ACCOUNT_REMEDIATION_TEMPLATE.md).
3. **Part A Backup Verification & Explicit Owner Go/No-Go Sign-Off:** Production deployment remains **`NO-GO`** until approved cleanly after Blockers 1 & 2 clear.
