# StockMate — Phase I: Production Deployment & Rollback Runbook

> **DO NOT EXECUTE WITHOUT EXPLICIT USER DEPLOYMENT APPROVAL.**

**Target Host:** `hostinger-stockmate`  
**App Root:** `/home/u776743488/pos_ddgbd_app`  
**Public Root:** `/home/u776743488/domains/ddgbd.com/public_html/pos`  
**Local Package:** `../Stock_Mate_phase_i_deployment_package/`

---

## 1. Pre-Deployment Backup (On `hostinger-stockmate`)

```bash
TS=$(date +%Y%m%d_%H%M%S)
BACKUP_DIR=~/backups/phase_i_$TS
mkdir -p "$BACKUP_DIR"

# 1. Database backup (reads credentials from ~/pos_ddgbd_app/.env)
cd ~/pos_ddgbd_app
php -r '
$env = parse_ini_file(".env");
$cmd = sprintf(
  "mysqldump --single-transaction -h%s -P%s -u%s -p%s %s | gzip > %s/db_backup.sql.gz",
  escapeshellarg($env["DB_HOST"] ?? "127.0.0.1"),
  escapeshellarg($env["DB_PORT"] ?? "3306"),
  escapeshellarg($env["DB_USERNAME"]),
  escapeshellarg($env["DB_PASSWORD"]),
  escapeshellarg($env["DB_DATABASE"]),
  escapeshellarg("'$BACKUP_DIR'")
);
passthru($cmd, $rc);
exit($rc);
'
gzip -t "$BACKUP_DIR/db_backup.sql.gz" && ls -lh "$BACKUP_DIR/db_backup.sql.gz"

# 2. Backup existing overwritten files in app root
tar -czf "$BACKUP_DIR/app_files_backup.tar.gz" -C ~/pos_ddgbd_app \
  app/helpers.php \
  app/Http/Requests/ConvertSingleToVariableRequest.php \
  app/Http/Requests/BulkAddVariationsRequest.php \
  app/Services/Product/VariableProductService.php \
  app/Http/Controllers/API/ProductAPIController.php \
  app/Http/Controllers/API/SaleAPIController.php \
  resources/views/pdf/sale-pdf.blade.php \
  resources/pos/src/App.js \
  resources/pos/src/locales/en.json \
  resources/pos/src/components/product/ProductForm.js \
  resources/pos/src/components/product/EditProduct.js \
  resources/pos/src/components/sales/SaleDetails.js \
  resources/pos/src/frontend/components/product/Product.js \
  resources/pos/src/frontend/components/product/ProductSearchbar.js \
  public/js/app.js \
  public/mix-manifest.json
tar -tzf "$BACKUP_DIR/app_files_backup.tar.gz" >/dev/null

# 3. Backup public_html assets
tar -czf "$BACKUP_DIR/public_root_backup.tar.gz" -C ~/domains/ddgbd.com/public_html/pos \
  js/app.js mix-manifest.json
tar -tzf "$BACKUP_DIR/public_root_backup.tar.gz" >/dev/null

# 4. Record pre-deploy SHA-256 baseline
sha256sum "$BACKUP_DIR"/*.tar.gz "$BACKUP_DIR"/db_backup.sql.gz > "$BACKUP_DIR/backup_hashes.sha256"
```

---

## 2. Deployment Procedure

```bash
# 1. From local workspace parent: upload app_overlay to ~/pos_ddgbd_app
rsync -avz --checksum ../Stock_Mate_phase_i_deployment_package/app_overlay/ hostinger-stockmate:~/pos_ddgbd_app/

# 2. Upload public_root_assets to ~/domains/ddgbd.com/public_html/pos
rsync -avz --checksum ../Stock_Mate_phase_i_deployment_package/public_root_assets/ hostinger-stockmate:~/domains/ddgbd.com/public_html/pos/

# 3. On hostinger-stockmate: verify PHP syntax, SHA-256 parity, run pending migration, and optimize caches
ssh hostinger-stockmate '
set -e
cd ~/pos_ddgbd_app

# PHP syntax checks
php -l app/helpers.php
php -l app/Http/Requests/ConvertSingleToVariableRequest.php
php -l app/Http/Requests/BulkAddVariationsRequest.php
php -l app/Services/Product/VariableProductService.php
php -l app/Http/Controllers/API/ProductAPIController.php
php -l app/Http/Controllers/API/SaleAPIController.php
php -l database/migrations/2026_12_04_050000_ensure_bangla_language_exists.php

# Dual public root SHA-256 verification
sha256sum public/js/app.js ~/domains/ddgbd.com/public_html/pos/js/app.js
sha256sum public/mix-manifest.json ~/domains/ddgbd.com/public_html/pos/mix-manifest.json

# Run ONLY the pending migration
php artisan migrate --path=database/migrations/2026_12_04_050000_ensure_bangla_language_exists.php --force

# Rebuild caches
php artisan optimize:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache
'
```

---

## 3. Post-Deployment Verification

```bash
# 1. Public HTTP checks
curl -s -o /dev/null -w "LOGIN: %{http_code}\n" https://pos.ddgbd.com/app/#/login
curl -s -o /dev/null -w "APP: %{http_code}\n" https://pos.ddgbd.com/app/
curl -s -o /dev/null -w "JS: %{http_code}\n" "https://pos.ddgbd.com/js/app.js?id=a8d0febeebb386e53d10f0ccda933b73"
curl -s "https://pos.ddgbd.com/js/app.js?id=a8d0febeebb386e53d10f0ccda933b73" | shasum -a 256
# Expected: 1b1d81c394170a3f1ae1faa3f5d588bec9cf1d3245960ccd583f2fb44018b0ec

# 2. Authenticated smoke tests (in browser / API):
# - Confirm /api/languages returns bn ("বাংলা (Bangla)")
# - Switch user language to bn and back to en; verify UI & Pack Size labels
# - Test Product/Variation Pack Size display in Product Workspace & POS
# - Download English & Bangla Sale PDF (/api/sale-pdf-download/{id}) and verify %PDF + Bangla glyphs
# - Open Standalone Invoice Detail (/user/sales/detail/{id}) and direct refresh
# - Tail Laravel log for any new errors:
ssh hostinger-stockmate "tail -n 50 ~/pos_ddgbd_app/storage/logs/laravel.log"
```

---

## 4. Rollback Procedure

```bash
ssh hostinger-stockmate '
set -e
BACKUP_DIR=$(ls -dt ~/backups/phase_i_* | head -n 1)

# 1. Restore overwritten app files & public root assets
tar -xzf "$BACKUP_DIR/app_files_backup.tar.gz" -C ~/pos_ddgbd_app
tar -xzf "$BACKUP_DIR/public_root_backup.tar.gz" -C ~/domains/ddgbd.com/public_html/pos

# 2. Remove new files added in Phase I if needed
rm -rf ~/pos_ddgbd_app/lang/bn
rm -f ~/pos_ddgbd_app/resources/pos/src/locales/bn.json
rm -f ~/pos_ddgbd_app/resources/pos/src/components/product/ProductVariationsTab.js
rm -f ~/pos_ddgbd_app/resources/pos/src/components/product/ConversionPreviewModal.js
rm -f ~/pos_ddgbd_app/resources/pos/src/components/product/productWarehouseStockHelpers.js

# 3. Database rollback (non-destructive migration; restore full dump only if needed)
cd ~/pos_ddgbd_app
# zcat "$BACKUP_DIR/db_backup.sql.gz" | mysql ...

# 4. Cache recovery
php artisan optimize:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache
'
```
