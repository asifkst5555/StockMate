# Backup & Restore Runbook — StockMate Production (`hostinger-stockmate`)

- **Runbook Version:** Release `694a6f0` (Global Data Lifecycle Engine)
- **Production Backup Root:** `/home/u776743488/backups/`
- **Verified Existing Baseline Backup:** `release_e7dacd2_predeploy_20261223_172742Z` (`265 MB`, SHA256 verified `OK`)

---

## 1. Pre-Deployment Backup Procedure (Unique Timestamped Release Snapshot)

**Do NOT overwrite existing folders under `/home/u776743488/backups/`.** Create a uniquely named directory per release attempt using UTC timestamp (`BACKUP_DIR=/home/u776743488/backups/release_694a6f0_predeploy_<UTC_TS>`):

```bash
UTC_TS=$(date -u +%Y%m%d_%H%M%SZ)
BACKUP_DIR="/home/u776743488/backups/release_694a6f0_predeploy_${UTC_TS}"
APP_DIR="/home/u776743488/pos_ddgbd_app"
DOC_ROOT="/home/u776743488/domains/ddgbd.com/public_html/pos"

mkdir -p "$BACKUP_DIR" && chmod 700 "$BACKUP_DIR"

# 1. Production Database Dump (consistent InnoDB snapshot, routines & triggers, without exposing .env credentials in stdout/logs)
cd "$APP_DIR"
php artisan db --command="STATUS" >/dev/null 2>&1 || true
php -r '
require "vendor/autoload.php";
$app = require "bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$c = config("database.connections.mysql");
$cnf = tempnam(sys_get_temp_dir(), "mycnf_");
chmod($cnf, 0600);
file_put_contents($cnf, "[client]\nhost={$c[\"host\"]}\nport=" . ($c["port"] ?? 3306) . "\nuser={$c[\"username\"]}\npassword=\"" . addcslashes($c["password"], "\"\\") . "\"\n");
$outSql = getenv("BACKUP_DIR") . "/u776743488_pos_" . getenv("UTC_TS") . ".sql";
$cmd = sprintf("mysqldump --defaults-extra-file=%s --single-transaction --routines --triggers %s > %s", escapeshellarg($cnf), escapeshellarg($c["database"]), escapeshellarg($outSql));
passthru($cmd, $rc);
unlink($cnf);
exit($rc);
' BACKUP_DIR="$BACKUP_DIR" UTC_TS="$UTC_TS"
gzip -k "$BACKUP_DIR/u776743488_pos_${UTC_TS}.sql"

# 2. Application Code & Config Archive (excludes vendor/storage/bootstrap cache bloat if separate, or include code+config identically to e7dacd2 convention while preserving .env mode 600 inside encrypted/restricted backup dir)
tar -czf "$BACKUP_DIR/pos_ddgbd_app_code_config_${UTC_TS}.tar.gz" -C "$APP_DIR" \
  --exclude="storage" --exclude="bootstrap/cache/*.php" .

# 3. Storage Directory (includes uploaded private files & storage/app/public)
tar -czf "$BACKUP_DIR/pos_ddgbd_app_storage_${UTC_TS}.tar.gz" -C "$APP_DIR" storage

# 4. Public Document Root (includes uploads/, barcode-images/, assets/, js/, css/, mix-manifest.json, .htaccess, index.php, storage symlink)
tar -czf "$BACKUP_DIR/docroot_public_html_pos_${UTC_TS}.tar.gz" -C "$DOC_ROOT" .

# 5. Release & Migration Status Metadata (ZERO .env / secrets)
{
  echo "BACKUP_TIMESTAMP_UTC=${UTC_TS}"
  echo "CURRENT_DEPLOYED_COMMIT=e7dacd22d6669bd74f90c6eaa6f999bfd675c8a7"
  echo "TARGET_RELEASE_COMMIT=694a6f0"
  echo "SQL_CREATE_TABLE_COUNT=$(grep -c '^CREATE TABLE' "$BACKUP_DIR/u776743488_pos_${UTC_TS}.sql")"
  echo "MIGRATION_STATUS_TAIL:"
  php artisan migrate:status | tail -n 15
} > "$BACKUP_DIR/RELEASE_METADATA.txt"

# 6. Checksums & Verification
cd "$BACKUP_DIR"
sha256sum \
  "u776743488_pos_${UTC_TS}.sql" \
  "u776743488_pos_${UTC_TS}.sql.gz" \
  "pos_ddgbd_app_code_config_${UTC_TS}.tar.gz" \
  "pos_ddgbd_app_storage_${UTC_TS}.tar.gz" \
  "docroot_public_html_pos_${UTC_TS}.tar.gz" \
  "RELEASE_METADATA.txt" > SHA256SUMS.txt
sha256sum -c SHA256SUMS.txt
```

---

## 2. Verification Gates Before Proceeding With Deployment

1. `sha256sum -c SHA256SUMS.txt` reports **`OK`** for all `6` artifacts.
2. `u776743488_pos_<UTC_TS>.sql` is non-empty (`>= 2.0M` expected) and `SQL_CREATE_TABLE_COUNT >= 118`.
3. Both `gzip -t u776743488_pos_<UTC_TS>.sql.gz` and `tar -tzf *.tar.gz >/dev/null` exit `0`.
4. Free disk space on `/home/u776743488` remains ample (`> 10 GB` free).

---

## 3. Isolated Restore Verification (Local Disposable MySQL Drill Evidence)

- **Drill Target:** Local Docker MySQL `8.0` (`digital_inventory_pos_restore_src` -> `digital_inventory_pos_restore_test`), **never production**.
- **Executed Workflow:** Migrated clean database including `2026_12_24_000001`–`000005` -> dumped via `mysqldump --single-transaction --routines --triggers | gzip` (`sha256: f13ff6615715dfc53d907f32d8047af71d098bb5e82de903270b35b5469d6a59`) -> decompressed and restored into `digital_inventory_pos_restore_test` -> verified **`120` restored tables** and **`54` `ON DELETE RESTRICT` foreign keys** -> dropped both disposable databases cleanly.
- **Note on Existing Hostinger Backup:** Read-only `sha256sum -c SHA256SUMS.txt` inside `/home/u776743488/backups/release_e7dacd2_predeploy_20261223_172742Z/` returned **`OK`** for all 6 baseline files.

---

## 4. Production Restore Procedure (Emergency Use Only — Requires Explicit Approval)

> Never overwrite production without first evaluating post-deployment transactions (see `ROLLBACK_RUNBOOK.md` Section 3).

```bash
cd /home/u776743488/pos_ddgbd_app
php artisan down --retry=60

# Extract code/config + docroot cleanly (preserve uploads & .env if restoring selectively, or verify .env permissions 600)
tar -xzf "$BACKUP_DIR/pos_ddgbd_app_code_config_${UTC_TS}.tar.gz" -C /home/u776743488/pos_ddgbd_app
tar -xzf "$BACKUP_DIR/docroot_public_html_pos_${UTC_TS}.tar.gz" -C /home/u776743488/domains/ddgbd.com/public_html/pos

# Restore DB dump via --defaults-extra-file (zero CLI password exposure)
gunzip -c "$BACKUP_DIR/u776743488_pos_${UTC_TS}.sql.gz" | mysql --defaults-extra-file="$MYCNF" u776743488_pos

php artisan optimize:clear
php artisan config:cache
php artisan route:cache
php artisan up
```
