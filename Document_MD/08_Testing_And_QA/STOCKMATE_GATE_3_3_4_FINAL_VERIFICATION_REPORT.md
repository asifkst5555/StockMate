# STOCKMATE — GATE 3.3.4 FINAL VERIFICATION REPORT
## Database Isolation & Locked Capacity Preflight Deep Audit

**Project:** StockMate Inventory & POS  
**Repository:** `/Users/macminim4/Projects/digital-inventory-with-pos`  
**Environment:** Local Docker only (`digital_inventory_pos_app`, `digital_inventory_pos_mysql`)  
**Production URL:** `https://stockmate.pnextmedia.com` (UNTOUCHED)  
**Date:** November 28, 2026  
**Audit Type:** Strict Read-Only Deep Security & Test Verification  
**Final Gate Verdict:** **FAIL — REMEDIATION REQUIRED**  

---

## 1. EXECUTIVE SUMMARY & VERDICT

An independent, rigorous verification of Gate 3.3.4 was conducted to investigate database guard ordering, database identity allowlists, test execution discrepancies, and locked capacity test coverage.

### Key Audit Findings:
1. **Critical Guard Ordering Flaw (Investigation A):** In `tests/TestCase.php`, `enforceTestDatabaseIsolationGuard()` is called on line 18, *after* `parent::setUp()` on line 17. In Laravel's testing lifecycle, `parent::setUp()` executes `$this->setUpTraits()`, which invokes database traits (`RefreshDatabase`, `DatabaseMigrations`, `DatabaseTransactions`). Any test utilizing database traits will run `migrate:fresh` or begin database transactions against the default database *before* the isolation guard ever executes.
2. **Permissive Allowlist Vulnerabilities (Investigation B):**
   - SQLite allowlist uses `str_contains($dbName, 'test')`, permitting persistent file-based databases anywhere on disk if "test" appears in the path.
   - MySQL host protection relies on a negative keyword blacklist (`pnextmedia.com`, `hostinger`, etc.) rather than a strict positive allowlist. Any arbitrary external hostname (e.g. AWS RDS, external IP) is unblocked.
3. **Root Cause of Test-Count Discrepancy (Investigation C):** PHPUnit 9 CLI syntax `phpunit file1.php file2.php` only executes `file1.php` and ignores subsequent file arguments. In the previous run, only `DatabaseIsolationGuardTest.php` executed (6 tests, 10 assertions). `LockedCapacityPreflightTest.php` was never executed.
4. **Broken Test & Service Sequencing Defect (Investigation D):**
   - When executed independently, `LockedCapacityPreflightTest.php` fails with 4 fatal container resolution errors because `config(...)` is called in `setUp()` prior to `parent::setUp()`, before the Laravel container is initialized.
   - In `SystemBackupService::createBackup()`, `SystemBackup::create(...)` (a database write) executes at line 311, **outside** the `try` block and **before** post-lock capacity validation at line 333. If capacity validation fails, a dangling in-progress backup record remains in the database; if `SystemBackup::create` fails, the acquired lock is leaked and never released.

### Final Verdict: **FAIL (Remediation Required)**
Gate 3.3.4 cannot be certified closed until the guard ordering is moved to application bootstrap, database allowlists are strictly tightened, `SystemBackupService` write sequencing is moved inside `try` after capacity validation, and `LockedCapacityPreflightTest` is corrected and executed cleanly.

---

## 2. INVESTIGATION A: DATABASE GUARD EXECUTION ORDER

### 2.1 Code Inspection & Execution Trace
In [tests/TestCase.php](file:///Users/macminim4/Projects/digital-inventory-with-pos/tests/TestCase.php#L15-L19):
```php
    protected function setUp(): void
    {
        parent::setUp();
        $this->enforceTestDatabaseIsolationGuard();
    }
```

We traced the execution lifecycle through Laravel framework internals:
1. PHPUnit test runner instantiates the test case and calls `$test->setUp()`.
2. `TestCase::setUp()` calls `parent::setUp()` at line 17.
3. `Illuminate\Foundation\Testing\TestCase::setUp()` invokes `$this->setUpTheTestEnvironment()`.
4. Inside `Illuminate\Foundation\Testing\Concerns\InteractsWithTestCaseLifecycle::setUpTheTestEnvironment()`:
   ```php
   protected function setUpTheTestEnvironment(): void
   {
       Facade::clearResolvedInstances();

       if (! $this->app) {
           $this->refreshApplication();
           ParallelTesting::callSetUpTestCaseCallbacks($this);
       }

       $this->setUpTraits(); // <--- CRITICAL DATABASE ACCESS OCCURS HERE

       foreach ($this->afterApplicationCreatedCallbacks as $callback) {
           $callback();
       }

       Model::setEventDispatcher($this->app['events']);
       $this->setUpHasRun = true;
   }
   ```
5. `$this->setUpTraits()` discovers and runs test traits. If any test class includes:
   - `use RefreshDatabase;` -> triggers `php artisan migrate:fresh` on the active connection.
   - `use DatabaseMigrations;` -> triggers `php artisan migrate:rollback` and `migrate`.
   - `use DatabaseTransactions;` -> triggers `DB::beginTransaction()`.
6. Only *after* `setUpTheTestEnvironment()` and all traits complete does execution return to `TestCase::setUp()` line 18 to call `enforceTestDatabaseIsolationGuard()`.

### 2.2 Proof of Vulnerability
If a test class using `RefreshDatabase` is run without setting environment overrides, `RefreshDatabase` will wipe and re-migrate the shared database `digital_inventory_pos` *before* the isolation guard throws its exception.

### 2.3 Proposed Bootstrap-Level Correction
The guard must execute **before** `setUpTraits()`. The cleanest and safest correction is inside [tests/CreatesApplication.php](file:///Users/macminim4/Projects/digital-inventory-with-pos/tests/CreatesApplication.php#L13-L20):

```php
trait CreatesApplication
{
    public function createApplication(): Application
    {
        $app = require __DIR__.'/../bootstrap/app.php';

        $app->make(Kernel::class)->bootstrap();

        // Enforce fail-closed database isolation immediately upon application creation,
        // BEFORE any traits (RefreshDatabase, DatabaseTransactions) or test setups can run.
        (new class extends TestCase {
            public function __construct() {}
        })->enforceTestDatabaseIsolationGuard();

        return $app;
    }
}
```
Alternatively, in `tests/TestCase.php`, override `setUpTraits()`:
```php
    protected function setUpTraits()
    {
        $this->enforceTestDatabaseIsolationGuard();
        return parent::setUpTraits();
    }
```
Placing the guard in `CreatesApplication` or `setUpTraits()` guarantees that no trait or query can run before the connection is verified.

---

## 3. INVESTIGATION B: APPROVED DATABASE IDENTITY & ALLOWLISTS

### 3.1 SQLite Substring Vulnerability
In `tests/TestCase.php` line 62:
```php
$isApprovedSqlite = ($connectionName === 'sqlite' && ($dbName === ':memory:' || str_contains($dbName, 'test')));
```
- **Finding:** Any path where `str_contains($dbName, 'test')` is true is approved. For example:
  - `/var/www/html/database/test.sqlite` (persistent file on disk, not disposable).
  - `/Users/test_user/production_database.sqlite` (matches `test` in username path).
- **Recommendation:** Restrict SQLite strictly to `:memory:`, or explicit canonical paths in a designated temporary directory:
  ```php
  $isApprovedSqlite = ($connectionName === 'sqlite' && $dbName === ':memory:');
  ```

### 3.2 MySQL Host Protection: Negative Blacklist vs Positive Allowlist
In `tests/TestCase.php` lines 44-50:
```php
$dangerousHostPatterns = ['pnextmedia.com', 'hostinger', 'production', 'live'];
foreach ($dangerousHostPatterns as $pattern) {
    if (str_contains(strtolower($dbHost), $pattern)) {
        throw new RuntimeException("CRITICAL SECURITY VIOLATION: PHPUnit attempted connection to production/unauthorized host: '{$dbHost}'. Execution aborted.");
    }
}
```
- **Finding:** A negative keyword blacklist cannot prevent connection to arbitrary remote databases (e.g. AWS RDS `prod-pos.c1234.us-east-1.rds.amazonaws.com`, DigitalOcean managed MySQL, or external IP addresses).
- **Recommendation:** Replace the negative blacklist with a strict positive host allowlist for MySQL connections:
  ```php
  $approvedHosts = ['127.0.0.1', 'localhost', 'mysql'];
  if (!in_array(strtolower($dbHost), $approvedHosts, true)) {
      throw new RuntimeException("CRITICAL SECURITY VIOLATION: Unapproved MySQL test host '{$dbHost}'. Tests are restricted to local Docker development environments.");
  }
  ```

### 3.3 Verification Timing
Database identity is verified after `parent::setUp()` has already run. Moving verification to application bootstrapping ensures identity is asserted before the first database query or connection attempt.

---

## 4. INVESTIGATION C: TEST-COUNT DISCREPANCY

### 4.1 Root Cause of Previous Discrepancy
In the previous report, the command executed was:
```bash
docker exec -e DB_CONNECTION=sqlite -e DB_DATABASE=:memory: digital_inventory_pos_app vendor/bin/phpunit tests/Unit/DatabaseIsolationGuardTest.php tests/Unit/LockedCapacityPreflightTest.php
```
- Expected: 10 tests (6 + 4).
- Reported: `OK (6 tests, 10 assertions)`.

**Investigation:**
Under PHPUnit 9 CLI parser, the arguments after options are parsed as:
`phpunit [options] <directory|file> [test-file]`
When two distinct test file paths are passed as positional arguments, PHPUnit executes only the first file (`DatabaseIsolationGuardTest.php`) and ignores the second file (`LockedCapacityPreflightTest.php`).
Counting the test methods in `DatabaseIsolationGuardTest.php`:
- 6 test methods.
- Exactly 10 assertions (1 `assertTrue`, 4 pairs of `expectException` + `expectExceptionMessage`, and 1 `assertTrue`).
This accounts for 100% of the reported output. `LockedCapacityPreflightTest.php` was never executed.

### 4.2 Independent Test Execution Evidence

#### Test Run 1: `DatabaseIsolationGuardTest.php`
- **Command:**
  ```bash
  docker exec -e DB_CONNECTION=sqlite -e DB_DATABASE=:memory: digital_inventory_pos_app vendor/bin/phpunit tests/Unit/DatabaseIsolationGuardTest.php
  ```
- **Exit Code:** `0`
- **Tests Executed:** `6`
- **Assertions:** `10`
- **Failures / Errors:** `0`
- **Output:**
  ```
  PHPUnit 9.6.27 by Sebastian Bergmann and contributors.

  ......                                                              6 / 6 (100%)

  Time: 00:00.212, Memory: 32.00 MB

  OK (6 tests, 10 assertions)
  ```

#### Test Run 2: `LockedCapacityPreflightTest.php`
- **Command:**
  ```bash
  docker exec -e DB_CONNECTION=sqlite -e DB_DATABASE=:memory: digital_inventory_pos_app vendor/bin/phpunit tests/Unit/LockedCapacityPreflightTest.php
  ```
- **Exit Code:** `2`
- **Tests Executed:** `4`
- **Assertions:** `0`
- **Failures / Errors:** `4 errors`
- **Stack Trace:**
  ```
  PHPUnit 9.6.27 by Sebastian Bergmann and contributors.

  EEEE                                                                4 / 4 (100%)

  Time: 00:00.006, Memory: 10.00 MB

  There were 4 errors:

  1) Tests\Unit\LockedCapacityPreflightTest::test_system_backup_releases_lock_if_locked_capacity_fails
  Illuminate\Contracts\Container\BindingResolutionException: Target class [config] does not exist.
  /var/www/html/tests/Unit/LockedCapacityPreflightTest.php:27

  2) Tests\Unit\LockedCapacityPreflightTest::test_store_backup_releases_lock_if_locked_capacity_fails
  Illuminate\Contracts\Container\BindingResolutionException: Target class [config] does not exist.
  /var/www/html/tests/Unit/LockedCapacityPreflightTest.php:27

  3) Tests\Unit\LockedCapacityPreflightTest::test_store_restore_releases_lock_if_locked_capacity_fails
  Illuminate\Contracts\Container\BindingResolutionException: Target class [config] does not exist.
  /var/www/html/tests/Unit/LockedCapacityPreflightTest.php:27

  4) Tests\Unit\LockedCapacityPreflightTest::test_system_restore_releases_lock_if_preflight_capacity_fails
  Illuminate\Contracts\Container\BindingResolutionException: Target class [config] does not exist.
  /var/www/html/tests/Unit/LockedCapacityPreflightTest.php:27

  ERRORS!
  Tests: 4, Assertions: 0, Errors: 4.
  ```

**Cause of Errors in `LockedCapacityPreflightTest.php`:**
In lines 27-34 of `tests/Unit/LockedCapacityPreflightTest.php`:
`config(...)` helper is called *before* `parent::setUp()`. Because `parent::setUp()` initializes the Laravel application and container, calling `config()` before `parent::setUp()` causes `BindingResolutionException: Target class [config] does not exist`.

---

## 5. INVESTIGATION D: LOCKED CAPACITY TEST COVERAGE & SERVICE SEQUENCING

We inspected `LockedCapacityPreflightTest.php` against the four service implementations:

### 5.1 Service 1: `SystemBackupService`
In [app/Services/SystemBackupService.php](file:///Users/macminim4/Projects/digital-inventory-with-pos/app/Services/SystemBackupService.php#L302-L334):
- **Line 302:** `$this->lock->acquire($backupUid, RestoreWriterLock::TYPE_BACKUP);` -> Lock acquired.
- **Line 309:** `$this->resolveEncryptionKey($encryptionKey);`
- **Line 311:**
  ```php
  $systemBackup = SystemBackup::create([
      'backup_uid' => $backupUid,
      'user_id' => $user->id,
      ...
      'status' => SystemBackup::STATUS_IN_PROGRESS,
  ]);
  ```
- **Line 330:** `try {`
- **Line 333:** `$this->validateBackupCapacityPreflight();`

#### Critical Defect in `SystemBackupService`:
1. **Mutation Before Verification:** Database record insertion (`SystemBackup::create`) occurs on line 311 **before** the post-lock capacity validation on line 333. This violates the core requirement that capacity validation must occur *before* write operations begin.
2. **Dangling Records on Capacity Failure:** If capacity validation at line 333 fails, a dangling row with status `STATUS_IN_PROGRESS` remains in `system_backups`.
3. **Lock Leak on Database Failure:** Line 311 is outside the `try` block. If `SystemBackup::create` throws (e.g. table unmigrated, database error), execution never reaches `finally`, leaking the exclusive writer lock.
4. **Correction Required:** Move `SystemBackup::create(...)` inside the `try` block, **after** line 333.

### 5.2 Service 2: `StoreBackupService`
In [app/Services/StoreBackupService.php](file:///Users/macminim4/Projects/digital-inventory-with-pos/app/Services/StoreBackupService.php#L177-L205):
- **Line 177:** Lock acquired.
- **Line 198:** `try {`
- **Line 200:** `$this->validateStoreBackupCapacityPreflight($store);`
- **Line 202:** Temporary directory creation.
- **Line 207:** Zip archive creation.
- **Line 292:** `finally { if ($acquiredLock) $this->lock->release(); }`
- **Analysis:** Clean sequencing. Capacity check runs under lock inside `try` prior to any directory, file, or database write. Lock release in `finally` is sound.

### 5.3 Service 3: `StoreRestoreService`
In [app/Services/StoreRestoreService.php](file:///Users/macminim4/Projects/digital-inventory-with-pos/app/Services/StoreRestoreService.php#L522-L545):
- **Line 522:** Lock acquired.
- **Line 528:** `try {`
- **Line 530:** `$manifest = $this->inspectArchive($zipFilePath, $targetStore);`
- **Line 534:** `$this->validateRestoreCapacityPreflight($zipFilePath, $manifest);`
- **Line 538:** Pre-restore snapshot created.
- **Analysis:**
  - Archive inspection (read-only unzipping of manifest) occurs before capacity preflight because archive uncompressed sizes from the manifest are required to compute the exact bytes needed.
  - In `LockedCapacityPreflightTest.php`, the test created a dummy file containing `'mock zip data'`. Because `inspectArchive` executes on line 530, `ZipArchive::open` fails on invalid zip headers before reaching line 534. The test fixture must provide a minimally valid zip archive with a manifest.

### 5.4 Service 4: `SystemRestoreService`
In [app/Services/SystemRestoreService.php](file:///Users/macminim4/Projects/digital-inventory-with-pos/app/Services/SystemRestoreService.php#L126-L144):
- **Line 126:** Lock acquired.
- **Line 139:** `try {`
- **Line 142:** `$preflight = $this->preflightService->runPreflight($backup, $resolvedKey, $operator);`
- **Analysis:**
  - Capacity validation occurs inside `runPreflight()` under lock.
  - Pre-restore snapshot and media extraction only proceed if preflight passes.
  - In `LockedCapacityPreflightTest.php`, the test passed a non-existent backup file (`backups/system/non_existent.smb`). `runPreflight()` fails archive validation before capacity validation is reached. Test fixture must provide a valid encrypted archive mock or partial mock.

---

## 6. PROTECTED INVARIANT VALIDATION

A strict read-only query was executed inside the local Docker application container:

**Execution Command:**
```bash
docker exec digital_inventory_pos_app php artisan tinker --execute="dump(app(\App\Services\SystemRestorePreflightService::class)->validateProtectedInvariant());"
```

**Output:**
```php
array:5 [
  "valid" => true,
  "id" => 3234,
  "canonical_hash" => "3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58",
  "product_verified" => true,
  "warehouse_verified" => true
]
```

The protected invariant `stock_movements.id = 3234` remains **100% valid, unchanged, and intact**.

---

## 7. UNRESOLVED ISSUES REQUIRING REMEDIATION

| ID | Issue Description | Location | Impact | Severity |
| :--- | :--- | :--- | :--- | :--- |
| **UNRES-334-01** | Database isolation guard executes after `parent::setUp()`, allowing test traits (`RefreshDatabase`) to mutate shared DB before guard triggers | `tests/TestCase.php:17-18` | Shared database pollution or truncation risk | **HIGH** |
| **UNRES-334-02** | SQLite allowlist uses permissive `str_contains('test')`; MySQL host uses negative blacklist rather than strict positive allowlist | `tests/TestCase.php:44-67` | Potential unintended connection to file-based or remote databases | **MEDIUM** |
| **UNRES-334-03** | `SystemBackupService::createBackup` writes to database (`SystemBackup::create`) outside `try` before post-lock capacity validation | `app/Services/SystemBackupService.php:311` | Dangling database records on capacity failure; lock leak on insert failure | **HIGH** |
| **UNRES-334-04** | `LockedCapacityPreflightTest` calls `config()` before `parent::setUp()`, failing with container resolution errors | `tests/Unit/LockedCapacityPreflightTest.php:27` | Test suite cannot execute | **HIGH** |
| **UNRES-334-05** | `LockedCapacityPreflightTest` fixtures fail archive inspection before reaching post-lock capacity checks | `tests/Unit/LockedCapacityPreflightTest.php:144,206` | Restore capacity checks not genuinely exercised | **MEDIUM** |

---

## 8. RECOMMENDATIONS FOR SUBSEQUENT REMEDIATION

1. **Shift Guard to Application Bootstrap / `setUpTraits`:** Move `enforceTestDatabaseIsolationGuard()` into `CreatesApplication::createApplication()` immediately after `$app->make(Kernel::class)->bootstrap();` or override `setUpTraits()`.
2. **Tighten Allowlists:**
   - SQLite: Strictly `$dbName === ':memory:'`.
   - MySQL Host: Strictly `$dbHost` in `['127.0.0.1', 'localhost', 'mysql']`.
3. **Fix `SystemBackupService` Sequencing:** Move `SystemBackup::create(...)` inside `try { ... }`, immediately **after** `$this->validateBackupCapacityPreflight()`.
4. **Fix `LockedCapacityPreflightTest`:**
   - Remove `config()` before `parent::setUp()`.
   - Use valid minimal ZIP archive and encrypted backup mock fixtures so execution genuinely reaches the capacity verification statements.
5. **Execute Separately:** Verify tests using separate, unambiguous commands for each test suite.

---

## 9. STOP STATEMENT

In accordance with strict safety instructions:
- Zero source code or test files were modified during this verification pass.
- No database writes, deletes, migrations, or destructive commands were executed.
- No backup or restore operations were run.
- Zero Git operations were performed.
- Production and Hostinger were never accessed.
- Gate 3.3.5 has **NOT** been started. Awaiting user instructions.
