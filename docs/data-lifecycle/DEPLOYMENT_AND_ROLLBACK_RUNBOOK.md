# Deployment and Rollback Runbook

> **SAFETY WARNING:** Never execute migrations, schema changes, or destructive operations on production without taking a verified database snapshot first and confirming zero orphan FK rows.

## 1. Pre-Deployment Preflight
1. **Database Backup:** Create a full logical & binary snapshot of production MySQL (`mysqldump --single-transaction --routines --triggers ...`).
2. **Orphan Detection Check (Read-Only):** Run read-only SQL checks for any historical rows referencing missing `customers.id`, `users.id`, `suppliers.id`, `warehouses.id`, or `products.id` before running FK hardening migration `2026_12_24_000004`.
3. **Code & Asset Deployment:** Deploy release branch commit and verify `public/mix-manifest.json` matches compiled `public/js/*` bundles (`npm run prod`).

## 2. Migration Execution Order
```bash
php artisan down --retry=60
php artisan migrate --force
php artisan permission:cache-reset
php artisan config:cache
php artisan route:cache
php artisan up
```
Migrations applied:
1. `2026_12_24_000001_create_lifecycle_audit_and_approval_tables`
2. `2026_12_24_000002_add_archive_lifecycle_columns_to_master_tables`
3. `2026_12_24_000003_add_document_lifecycle_columns_to_transaction_tables`
4. `2026_12_24_000004_harden_foreign_keys_to_prevent_destructive_cascades`
5. `2026_12_24_000005_seed_lifecycle_permissions`

## 3. Post-Deployment Smoke Checks
- Verify `GET /api/lifecycle/sale/{id}/eligibility` returns `200` with `can_delete: false`.
- Verify `DELETE /api/customers/{referencedId}` returns `422` recommending `archive`.
- Verify `POS` product list and customer dropdown return active records only (`is_active = 1`).
- Verify `Dashboard` and `Profit & Loss Report` load without error.

## 4. Rollback Procedure
All 5 database migrations include complete `down()` methods:
```bash
php artisan down --retry=60
php artisan migrate:rollback --step=5 --force
# Restore previous application artifact / git release commit
php artisan permission:cache-reset
php artisan config:cache
php artisan route:cache
php artisan up
```
If any data mutations (archives or reversals) occurred after release, restore the pre-deployment MySQL snapshot if full logical reversion is required, OR leave compensating ledger entries intact and revert only FK/app code.
