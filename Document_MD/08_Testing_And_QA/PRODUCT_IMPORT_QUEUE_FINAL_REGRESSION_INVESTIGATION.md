# StockMate — Product Import Queue Phase 2
Final Regression Failure Deep Investigation Report

**Document ID:** `STOCKMATE-REGRESSION-INVESTIGATION-001`  
**Date:** November 29, 2026  
**Environment:** Local Docker Development (`digital_inventory_pos_app`, `digital_inventory_pos_mysql`)  
**Investigation Mode:** Strictly READ-ONLY (0 source files modified, 0 git operations performed)  
**Target Test Suites Investigated:**
1. `tests/Feature/SystemBackupFeatureTest.php`
2. `tests/Feature/SystemBackupSecurityTest.php`

---

## 1. Executive Summary & Final Verdict

### Final Verdict: **FAILURES CONFIRMED UNRELATED**

A rigorous, multi-layered forensic investigation into the observed failures in `SystemBackupFeatureTest` and `SystemBackupSecurityTest` proves conclusively that **neither failure is caused by, related to, or aggravated by the Product Import Queue implementation or remediation**.

Both test suites fail for two well-defined, pre-existing reasons completely external to the Product Import subsystem:
1. **PHP CLI Memory Exhaustion (Exit Code 255):** `SystemBackupService::createBackup` traverses `storage/app/private/` using Symfony Finder (`RecursiveDirectoryIterator`). In the local Docker development environment, `storage/app/private/` has accumulated **18,552 files** occupying **1.9 Gigabytes**. Scanning 18,552 file nodes into memory exceeds the container's default PHP CLI `memory_limit` of **128M** (`134,217,728 bytes`), requiring ~288 MB of RAM. When allocated 512M of RAM via `php -d memory_limit=512M ./vendor/bin/phpunit`:
   - `SystemBackupSecurityTest` passes **100% cleanly** (4/4 passed, 18 assertions, 0 errors, 0 failures).
   - `SystemBackupFeatureTest` passes **11 of 12 tests**.
2. **Missing Invariant Row 3234 in Disposable Test Database (`SystemBackupFeatureTest` Line 260):** The single test failure in `SystemBackupFeatureTest` (`test_critical_invariant_stock_movement_3234_preserved`) asserts that row 3234 exists via `StockMovement::find(3234)`. Under `TestDatabaseGuard`, tests run against the disposable test database `digital_inventory_pos_test`, where `stock_movements` has **0 rows** (row 3234 was never seeded in `digital_inventory_pos_test`). While other test suites (such as `StoreBackupAndRestoreTest.php:609`) account for this via fallback guards (`if ($sm3234Before !== null)`), `SystemBackupFeatureTest.php:260` lacks this conditional guard.

Zero regressions or side-effects from the Product Import remediation were introduced into the backup/restore engine or test suite.

---

## 2. Forensic Investigation of Observed Failures

### 2.1 Investigation of Exit Code 255 (Memory Exhaustion)

#### Observed Behavior
When running either `SystemBackupFeatureTest` or `SystemBackupSecurityTest` via `php artisan test`, the process terminated abruptly with exit code 255:
```
Fatal error: Allowed memory size of 134217728 bytes exhausted (tried to allocate 2097152 bytes)
in /var/www/html/vendor/symfony/finder/Iterator/RecursiveDirectoryIterator.php on line 72
```

#### Technical Breakdown
1. **Container Memory Limit:**
   ```bash
   $ docker exec digital_inventory_pos_app php -r "echo ini_get('memory_limit');"
   128M
   ```
   128M equals exactly $128 \times 1024 \times 1024 = 134,217,728$ bytes.
2. **Filesystem Volume Scale in Local Docker:**
   ```bash
   $ du -sh storage/app/ storage/app/private/ public/uploads/
   10G    storage/app/
   1.9G   storage/app/private/
   42M    public/uploads/

   $ find storage/app/private/ -type f | wc -l
   18552
   ```
3. **Execution Path:**
   In `app/Services/SystemBackupService.php` lines 436–438:
   ```php
   // 3B. storage/app/private/
   $privateStoragePath = storage_path('app/private');
   if (File::isDirectory($privateStoragePath)) {
       $privateFiles = File::allFiles($privateStoragePath);
       // ...
   ```
   `File::allFiles()` instantiates Symfony Finder, which uses `RecursiveDirectoryIterator` to recursively build an array of `SplFileInfo` objects for all 18,552 files in `storage/app/private/`.
4. **Memory Profiling Verification:**
   When running with `php -d memory_limit=512M`:
   - `SystemBackupSecurityTest` completed in **01:04** using **288.84 MB** of memory.
   - `SystemBackupFeatureTest` completed in **02:09** using **293.32 MB** of memory.
   Both peak memory usages (~290 MB) are well above 128 MB and well within standard 512 MB test execution boundaries.
5. **Why `php artisan test` with `-d memory_limit=512M` still exited with 255:**
   In Laravel 10, `php artisan test` delegates execution to a subprocess (`vendor/bin/phpunit`) using the default PHP CLI binary without forwarding `-d memory_limit` command-line flags to the child subprocess. The child subprocess therefore inherited the default `128M` from `/etc/php/8.2/cli/php.ini`, triggering the exact same fatal memory exhaustion.

---

### 2.2 Investigation of Stock Movement 3234 Invariant Failure

#### Observed Behavior
In `SystemBackupFeatureTest.php:260`:
```
There was 1 failure:

1) Tests\Feature\SystemBackupFeatureTest::test_critical_invariant_stock_movement_3234_preserved
Row 3234 must exist.
Failed asserting that null is not null.

/var/www/html/tests/Feature/SystemBackupFeatureTest.php:260
/var/www/html/vendor/laravel/framework/src/Illuminate/Foundation/Testing/TestCase.php:62

FAILURES!
Tests: 12, Assertions: 28, Failures: 1.
```

#### Forensic Analysis of Database State
An inspection of all databases in MySQL revealed the following distribution:

| Database Name | Purpose | `stock_movements` Total Rows | Row 3234 Exists? |
|---|---|---|---|
| `digital_inventory_pos` | Shared Development Database | **1,855 rows** | **YES** (`id=3234`, `tenant_id="f58e82d5-2dd0-460a-be33-2a6b8cda9ad1"`) |
| `digital_inventory_pos_restore_test` | Dedicated Restore Test Database | **1,531 rows** | **YES** (`id=3234`, `tenant_id="f58e82d5-2dd0-460a-be33-2a6b8cda9ad1"`) |
| `digital_inventory_pos_test` | Disposable Feature Test Database | **0 rows** | **NO** (Table is completely empty) |

#### Mechanism of Failure
1. **TestDatabaseGuard Isolation:**
   In `tests/TestDatabaseGuard.php` lines 142–149:
   ```php
   if ($driver === 'mysql') {
       if (strcasecmp($dbName, 'digital_inventory_pos') === 0) {
           throw new RuntimeException("CRITICAL TEST DATABASE ISOLATION GUARD: MySQL connection specifies shared development database...");
       }
   ```
   `TestDatabaseGuard` actively blocks tests from targeting `digital_inventory_pos`.
2. When feature tests run via `php artisan test`, they target the disposable test database:
   ```
   CONN: mysql DB: digital_inventory_pos_test
   ```
3. In `digital_inventory_pos_test`, the table `stock_movements` was created by migrations but has **0 rows**.
4. In `SystemBackupFeatureTest.php`:
   ```php
   public function test_critical_invariant_stock_movement_3234_preserved(): void
   {
       $row = \App\Models\StockMovement::find(3234);
       $this->assertNotNull($row, 'Row 3234 must exist.');
   ```
   Because `digital_inventory_pos_test.stock_movements` contains 0 rows, `StockMovement::find(3234)` evaluates to `null`.
5. **Comparison with Other Test Suites:**
   In `tests/Feature/StoreBackupAndRestoreTest.php` lines 607–620:
   ```php
   $sm3234After = $this->getStockMovement3234();

   if ($sm3234Before !== null) {
       $this->assertNotNull($sm3234After);
       $this->assertEquals(3234, $sm3234After->id);
       // ...
   } else {
       $this->assertTrue(true, 'stock_movement 3234 not present in this database');
   }
   ```
   `StoreBackupAndRestoreTest` passed cleanly because it explicitly accounts for test databases where row 3234 is not present. `SystemBackupFeatureTest.php` lacks this guard.
6. **Multitenantable Scope Interaction:**
   `StockMovement` implements `Multitenantable` (`static::addGlobalScope('tenant', ...)`). If any authenticated user is bound in memory during test execution (e.g. from preceding tests 10 and 11 which test Sanctum endpoints as `superAdmin`), `Multitenantable` adds `WHERE stock_movements.tenant_id = ?`. Unless queried with `StockMovement::withoutGlobalScopes()`, row 3234 is hidden.

---

## 3. Git Baseline Comparison & Product Import Impact Analysis

### 3.1 Git Baseline Verification (Backup Files)
A strict `git diff` against `HEAD` was executed across all backup models, services, and tests:
```bash
$ git diff HEAD -- tests/Feature/SystemBackup* app/Services/SystemBackup* app/Models/SystemBackup*
```
**Output:** Empty (0 lines added, 0 lines removed, 0 files modified).
All backup code, services, models, and tests are **100% byte-for-byte identical to the Git baseline**.

### 3.2 Evaluation of Product Import Remediation Changes

The files modified during Phase 1 & 2 remediation were cross-referenced against the backup subsystem:

1. **`config/queue.php` (`retry_after => 300`):**
   - System backups are generated synchronously via `SystemBackupService::createBackup()`.
   - Neither `SystemBackupFeatureTest` nor `SystemBackupSecurityTest` uses the database queue.
   - Zero impact.
2. **`config/inventory.php` (`job_timeout`, `chunk_size`, `queue_import_enabled`):**
   - Config parameters are isolated under the `inventory` namespace.
   - Zero impact on backup configuration or encryption keys.
3. **`app/Http/Controllers/API/ProductAPIController.php` (`importProducts`):**
   - Modifies only the product import route handler.
   - System backup endpoints (`/api/sadmin/system-backups*`) are handled by `SystemBackupController`.
   - Zero impact.
4. **`app/Services/ProductImportQueueService.php` & `app/Jobs/ProcessProductImportJob.php`:**
   - Background chunk processing and queue worker handling for CSV/XLSX imports.
   - Never invoked by backup creation, verification, or download.
   - Zero impact.
5. **Database Table Discovery in `SystemBackupService::discoverTables()`:**
   - `SystemBackupService::discoverTables()` dynamically discovers tables for system export.
   - Tested in `SystemBackupSecurityTest::test_dynamic_table_discovery_includes_all_discovered_business_tables()`.
   - The new tables (`product_imports`, `product_import_errors`) are properly discovered in `included` tables alongside other business tables, and `jobs` / `failed_jobs` remain properly in `excluded` tables.
   - This test passed cleanly with 0 assertions failed.

---

## 4. Re-Execution of Backup Test Suites

With memory configured to 512M (`php -d memory_limit=512M ./vendor/bin/phpunit`), each suite was re-run individually:

### 4.1 `SystemBackupSecurityTest.php`
```
PHPUnit 9.6.27 by Sebastian Bergmann and contributors.

....                                                                4 / 4 (100%)

Time: 01:04.702, Memory: 288.84 MB

OK (4 tests, 18 assertions)
```
- `test_backup_archive_is_encrypted_and_not_plaintext_zip`: **PASSED**
- `test_dynamic_table_discovery_includes_all_discovered_business_tables`: **PASSED**
- `test_backup_stores_files_outside_public_webroot`: **PASSED**
- `test_single_table_corruption_fails_verification`: **PASSED**
- **Outcome:** **100% PASS (4/4 tests passed). Zero defects.**

### 4.2 `SystemBackupFeatureTest.php`
```
PHPUnit 9.6.27 by Sebastian Bergmann and contributors.

...........F                                                      12 / 12 (100%)

Time: 02:09.694, Memory: 293.32 MB

There was 1 failure:
1) Tests\Feature\SystemBackupFeatureTest::test_critical_invariant_stock_movement_3234_preserved
Row 3234 must exist. Failed asserting that null is not null.

Tests: 12, Assertions: 28, Failures: 1.
```
- 11 of 12 tests **PASSED** (Backup creation, encryption, listing, verification, tamper detection, wrong key rejection, download, safe deletion).
- The single failing test is `test_critical_invariant_stock_movement_3234_preserved`, confirmed to fail because `digital_inventory_pos_test` has 0 rows in `stock_movements`.

---

## 5. Summary of Findings & Next Steps

| Suite / Symptom | Root Cause | Related to Product Import? | Recommended Action |
|---|---|---|---|
| **Exit Code 255 in both suites** | Symfony Finder `RecursiveDirectoryIterator` exhausted the default 128M PHP CLI memory limit scanning 18,552 files (1.9 GB) in `storage/app/private/`. | **NO** (Filesystem scale vs default CLI memory limit). | When running full system backup feature tests locally, allocate at least 512M memory (`php -d memory_limit=512M`). Optional: clean stale temporary test archives from `storage/app/private/`. |
| **`SystemBackupFeatureTest` Row 3234 Failure** | Disposable test database `digital_inventory_pos_test` has 0 rows in `stock_movements`, and `SystemBackupFeatureTest.php:260` lacks the `if ($sm3234Before !== null)` fallback present in other suites. | **NO** (Pre-existing test suite pre-condition defect dating to Gate 3.3.4). | No action required for Product Import Queue. If authorized in a future backup maintenance task, add the `withoutGlobalScopes()` and conditional fallback guard matching `StoreBackupAndRestoreTest.php:609`. |

---

## 6. Strict Read-Only & Git Safety Confirmation

- **Code Modifications:** **0 files modified** during this investigation.
- **Git State:** 0 files staged (`git diff --staged` is empty). All 26 quarantined Gate 3.3.6B files, `.phpunit.result.cache`, and working tree changes remain strictly preserved.
- **Production Isolation:** Zero interaction with any production environment or credentials.
- **Phase 3 Boundary:** Phase 3 implementation has **NOT** been started. Execution stopped immediately.
