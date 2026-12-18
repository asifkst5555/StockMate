# STOCKMATE — PHASE B LOCAL BACKFILL EXECUTION READINESS

**Project:** StockMate — Laravel 10 + React 17 SaaS POS (`/Users/macminim4/Projects/digital-inventory-with-pos`)  
**Target Environment:** **LOCAL DEVELOPMENT ONLY** (`APP_ENV=local`, Docker `digital_inventory_pos_app` + `digital_inventory_pos_mysql`)  
**Execution Gate:** **READY — WAITING FOR EXPLICIT APPROVAL** *(Real backfill has NOT been executed)*

---

## 1. Hardening Completed Before Backfill

### A. Per-Product Exception Handling & Sanitized Logging
Updated [BackfillProductBarcodesCommand.php](file:///Users/macminim4/Projects/digital-inventory-with-pos/app/Console/Commands/BackfillProductBarcodesCommand.php):
- **Per-product `try/catch (\Throwable $e)`:** Wraps `$barcodeService->ensureProductBarcodePng($product, $force, $dryRun)` inside the `chunkById` loop so an unexpected I/O, permission, or encoder error on one product **never** aborts the remaining products in the batch.
- **Sanitized logging (no sensitive exposure):** Logs only `product_id`, `tenant_id`, `exception` class name, and a sanitized error message (`sanitizeErrorMessage()` strips control characters, replaces filesystem paths with `[path]`, and truncates to 200 chars). No credentials, tokens, `.env` values, or raw stack traces are printed or logged.
- **Actionable failure summary & exit code:** Tracks `$failedProductIds`, prints up to 25 failed IDs on the console warning line (`Failed product IDs: ...`), and exits with `Command::FAILURE` (`1`) if any product fails, or `Command::SUCCESS` (`0`) when `failed=0`.
- **Safe retry support:**
  - Full re-run is idempotent: already-generated valid PNGs return `skipped_existing` and are untouched, while previously failed products are retried automatically.
  - Added optional `--product-id=*` flag for targeted retry of specific failed product IDs (combinable with `--tenant=`).

### B. Tenant Isolation Re-Verification
- Query starts from `Product::withoutGlobalScopes()->orderBy('id')` (required for CLI context with no authenticated user).
- When `--tenant=<id>` is supplied, `->where('tenant_id', (string) $tenantId)` is strictly applied **before** `->whereIn('id', $productIds)` and `->chunkById($batchSize, ...)`.
- Cross-tenant `--product-id` attempts with `--tenant=<other>` process `0` rows (verified by automated test).
- No product database columns (`code`, `product_code`, `product_price`, `stock`, etc.) are ever modified.

---

## 2. Verification Evidence (Isolated Disposable DB & Read-Only Dry-Run)

| Check | Scope / Command | Result | Status |
|---|---|---|---|
| **PHP Lint** | `php -l` on `BackfillProductBarcodesCommand.php` & `BarcodeWorkflowTest.php` | `0` syntax errors | **PASS** |
| **Failure & Recovery Test** | `BarcodeWorkflowTest::test_backfill_command_handles_per_product_exception_and_allows_safe_retry` | Simulates per-product `\RuntimeException` -> batch continues (`scanned=2, generated=1, failed=1`, exit `1`), failed ID reported, retry recovers cleanly (`generated=1, skipped_existing=1, failed=0`, exit `0`), cross-tenant `--product-id` returns `scanned=0` | **PASS** |
| **Phase B Test Suite** | `vendor/bin/phpunit tests/Feature/BarcodeWorkflowTest.php` (disposable `stockmate_test_isolated`) | **6/6 PASS (92 assertions)** | **PASS** |
| **Full Regression Suite** | `vendor/bin/phpunit` (disposable `stockmate_test_isolated`, dropped post-run) | **97/97 PASS (884 assertions)** | **PASS** |
| **Local Dry-Run** | `php artisan stockmate:barcodes:backfill --dry-run --batch=100` | `scanned=964, generated=0, would_generate=963, skipped_existing=1, failed=0` | **PASS** |
| **Filesystem & `.env` Safety** | PNG count check & `git status --short .env` | `PNG_COUNT=1` (unchanged); `.env` untouched; persistent DB untouched | **PASS** |

---

## 3. Confirmed Active Local Environment (Non-Sensitive)

Verified directly from the running `digital_inventory_pos_app` container:

```text
APP_ENV=local
DB_CONNECTION=mysql
DB_HOST=mysql
DB_DATABASE=digital_inventory_pos
MEDIA_DISK=public
```

- **Target:** Local Docker container `digital_inventory_pos_app` / MySQL database `digital_inventory_pos` ONLY.
- **Production:** Strictly out of scope — zero production access or production backfill will be executed.

---

## 4. Local Backfill Execution Plan (DO NOT RUN UNTIL EXPLICITLY APPROVED)

### Step 1 — Confirm Local Environment & Disk Space
Verify `APP_ENV=local`, `DB_DATABASE=digital_inventory_pos`, `MEDIA_DISK=public`, and writable `public/uploads/product_barcode/`:
```bash
docker exec digital_inventory_pos_app php -r '
require "vendor/autoload.php";
$app = require "bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
assert(config("app.env") === "local", "Not local env!");
assert(config("database.connections.mysql.database") === "digital_inventory_pos", "Unexpected DB!");
echo "CONFIRMED LOCAL: " . config("app.env") . " / " . config("database.connections.mysql.database") . " / disk=" . config("app.media_disc") . PHP_EOL;
'
```

### Step 2 — Mandatory Local Backup (Before Any Write)
Create a timestamped local MySQL backup and snapshot of existing barcode PNGs in a local backup folder (outside `public/`):
```bash
mkdir -p storage/backups/phase_b_pre_backfill
docker exec digital_inventory_pos_mysql mysqldump -uroot -proot digital_inventory_pos \
  > "storage/backups/phase_b_pre_backfill/digital_inventory_pos_$(date +%Y%m%d_%H%M%S).sql"
cp -a public/uploads/product_barcode "storage/backups/phase_b_pre_backfill/product_barcode_before_$(date +%Y%m%d_%H%M%S)"
```

### Step 3 — Canary Single-Tenant Execution (163 Products)
Run live backfill for one local tenant first (`afa562da-b1d3-40e7-9889-8b44d7ed0379`, which currently has `1` existing PNG `barcode-PR_804.png` and `162` missing):
```bash
docker exec digital_inventory_pos_app php artisan stockmate:barcodes:backfill \
  --tenant=afa562da-b1d3-40e7-9889-8b44d7ed0379 --batch=100
```
Expected result: `scanned=163, generated=162, would_generate=0, skipped_existing=1, failed=0` (exit code `0`).

### Step 4 — Full Local Backfill Execution (All 6 Tenants / 964 Products)
```bash
docker exec digital_inventory_pos_app php artisan stockmate:barcodes:backfill --batch=100
```
Expected result: `scanned=964, generated=801, would_generate=0, skipped_existing=163, failed=0` (exit code `0`), bringing total PNG files on `public/uploads/product_barcode/` to `964`.

### Step 5 — Idempotency & Post-Execution Verification
1. Re-run command to confirm idempotency:
   ```bash
   docker exec digital_inventory_pos_app php artisan stockmate:barcodes:backfill --batch=100
   ```
   Expected result: `scanned=964, generated=0, would_generate=0, skipped_existing=964, failed=0`.
2. Verify PNG count (`964`) and confirm `barcode-PR_804.png` was preserved untouched.
3. Confirm product row count (`964`) and `products` table remained read-only (zero rows updated).

### Step 6 — Failure Retry & Rollback Procedure
- **If any product fails (`failed > 0`):** Inspect `storage/logs/laravel.log` for the sanitized error and retry only those IDs:
  ```bash
  docker exec digital_inventory_pos_app php artisan stockmate:barcodes:backfill --product-id=<ID1> --product-id=<ID2>
  ```
- **Rollback:** Because no DB rows are modified, rollback simply restores `public/uploads/product_barcode/` from the Step 2 backup folder (removing newly generated PNGs while restoring `barcode-PR_804.png`).

---

## 5. Safety Compliance & Approval Gate

- **No real backfill executed yet.**
- **No persistent database records modified.**
- **No production access.**
- **No `.env`, frozen A3–A3.8 payment modules, or P0 security fixes modified.**
- **No Git commits, pushes, or deployments.**

**Status:** Stopping here and waiting for your explicit approval to execute the local backfill plan.
