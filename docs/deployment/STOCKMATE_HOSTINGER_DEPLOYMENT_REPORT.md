# StockMate POS — Hostinger Production Deployment Report

**Deployment Timestamp:** 2026-12-03 00:36 (+06:00)  
**Target URL:** `https://pos.ddgbd.com`  
**Git Branch / Base Commit:** `main` @ `3459372` (+ approved uncommitted Phase 4B, Multi-Price, Product List/Detail, and Super Admin Subscription enhancements)  
**Hostinger Private App Path:** `/home/u776743488/pos_ddgbd_app`  
**Hostinger Public Docroot:** `/home/u776743488/domains/ddgbd.com/public_html/pos`  
**Hostinger PHP Version:** `PHP 8.3.37 (cli)` (`pdo_mysql`, `mbstring`, `bcmath`, `gd`, `zip`, `intl`, `openssl`, `fileinfo`, `xml`, `curl`, `Zend OPcache`)

---

## 1. Pre-Deployment Backup Verification (Phase 2)
- **Backup Directory:** `/home/u776743488/pos_ddgbd_backups/pre_phase4b_20261202_183438`
- **Database Dump:** `db_backup.sql.gz` (`224K`, `gzip -t` verified `DB_BACKUP_VALID=1`)
- **Application Code Backup:** `app_code_backup.tar.gz` (`86M`)
- **Public Assets Backup:** `public_pos_assets_backup.tar.gz` (`1.8M`)
- **Environment Backup:** `.env.backup` (`chmod 600`); production `.env`, `storage/app`, `uploads/`, and `storage` symlink were **100% preserved**.

---

## 2. Deployed Changes (Phase 5)
- Synced `app/`, `config/`, `database/migrations/`, `resources/views/`, and `routes/` to `/home/u776743488/pos_ddgbd_app/`.
- Synced compiled production frontend bundle (`public/js/`, `public/mix-manifest.json`, `8,354,207` bytes `app.js`) to `/home/u776743488/domains/ddgbd.com/public_html/pos/` and `/home/u776743488/pos_ddgbd_app/public/`.
- Excluded `.env`, `docker-compose.local.yml`, `docker/`, `tests/`, `node_modules/`, `scratch/`, and local markdown docs.

---

## 3. Database Migrations & Data Integrity (Phase 6)
Executed `php artisan migrate --force` (zero destructive commands):
- `2026_11_27_000000_create_system_restore_commit_decisions_table` (`60ms DONE`)
- `2026_12_02_195500_add_multi_price_fields_to_products_and_sale_items` (`15ms DONE`)
- `2026_12_02_220500_create_phase_4b1_reporting_and_import_tables` (`1,581ms DONE`)

**Schema & Row Integrity Verified:**
- `products` 4-price columns (`showroom_price`, `wholesale_price`): **OK**
- `sale_items` historical columns (`price_type`, `product_cost`): **OK**
- Phase 4B tables (`report_templates`, `report_schedules`, `export_jobs`, `import_jobs`, `import_job_errors`, `import_job_records`): **OK**
- Preserved production row counts: `users=11`, `stores=7`, `subscriptions=4`, `main_products=1047`, `products=1047`, `sales=201`, `sale_items=656`, `purchases=67`.

---

## 4. Queue, Scheduler & Cache Status (Phases 7–8)
- **Caches Refreshed:** `optimize:clear`, `config:cache`, `route:cache`, `view:cache` all succeeded.
- **Storage Symlink:** `/home/u776743488/domains/ddgbd.com/public_html/pos/storage -> /home/u776743488/pos_ddgbd_app/storage/app/public` verified intact.
- **Commands Verified:** `php artisan reports:process-scheduled` (`Dispatched 0 scheduled report(s).`) and `php artisan exports:purge-expired` (`Purged 0 expired export(s).`) exited with code `0`.
- **Shared Hosting Limitation:** `proc_open` is disabled in Hostinger PHP (`disable_functions`), `crontab -l` shows no active cron, and shared hosting cannot keep a permanent `queue:work` daemon alive.
  - **Impact:** Synchronous imports and exports (`queue: false`, the default in the Import Wizard & Custom Export UI) execute immediately without a worker. Asynchronous queued jobs (`queue: true`) and scheduled reports require adding two Hostinger hPanel Cron Jobs:
    - `* * * * * cd /home/u776743488/pos_ddgbd_app && /usr/bin/php artisan schedule:run >> /dev/null 2>&1`
    - `* * * * * cd /home/u776743488/pos_ddgbd_app && /usr/bin/php artisan queue:work --stop-when-empty --tries=3 --timeout=120 >> /dev/null 2>&1`

---

## 5. Production Smoke Test Results (Phase 9)
- `https://pos.ddgbd.com/` → `HTTP 302` (`0.690s`) → `/login` (`HTTP 200`, `0.377s`)
- `https://pos.ddgbd.com/mix-manifest.json` → `HTTP 200` (`0.389s`)
- `https://pos.ddgbd.com/js/app.js?id=59c3e44ee3bd1db8fefef97e1b288e2b` → `HTTP 200` (`8,354,207` bytes)
- Security: `/.env` (`403`), `/composer.json` (`403`), `/upgrade` (`404`)
- Auth-protected APIs (unauthenticated): `/api/import-jobs/modules` (`401`), `/api/custom-reports/modules` (`401`), `/api/sadmin/subscriptions` (`401`), `/api/main-products` (`401`)
- Production Registries & Subscriptions: `import_modules=20`, `report_modules=9`, `sadmin_subs_total=4` (`{"ALL":4,"ACTIVE":3,"TRIAL":0,"GRACE_PERIOD":0,"EXPIRED":1,"SUSPENDED":0,"CANCELLED":0,"PENDING_PAYMENT":0}`).

---

## 6. Rollback Instructions
If rollback is ever required:
```bash
ssh -p 65002 -i ~/.ssh/id_ed25519_stockmate u776743488@147.93.42.55
BKP=/home/u776743488/pos_ddgbd_backups/pre_phase4b_20261202_183438
cd /home/u776743488/pos_ddgbd_app
tar -xzf "$BKP/app_code_backup.tar.gz"
tar -xzf "$BKP/public_pos_assets_backup.tar.gz" -C /home/u776743488/domains/ddgbd.com/public_html/pos
gzip -dc "$BKP/db_backup.sql.gz" | mysql -h "$DB_HOST" -u "$DB_USER" -p"$DB_PASS" "$DB_NAME"
php artisan optimize:clear && php artisan config:cache && php artisan route:cache && php artisan view:cache
```
