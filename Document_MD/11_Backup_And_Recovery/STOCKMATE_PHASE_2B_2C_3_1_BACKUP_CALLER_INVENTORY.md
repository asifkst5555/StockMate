# STOCKMATE — PHASE 2B-2C-3.1 BACKUP CALLER INVENTORY
## Complete Audit of All System and Store Backup Entry Points

**Date:** 2026-11-27  
**Project:** `digital-inventory-with-pos`  
**Scope:** Exhaustive repository search and call-path tracing for all backup operations.  
**Auditor:** Independent Security & System Architecture Auditor  

---

## 1. Executive Summary

A comprehensive repository-wide audit was conducted to identify every location where backup operations are initiated, invoked, or scheduled. The purpose is to verify whether any backup path can bypass the unified locking mechanism (`RestoreWriterLock`) or execute concurrently with an active system restore.

The audit examined:
1. All `createBackup(` invocations across the codebase.
2. All usages of `SystemBackupService` and `StoreBackupService`.
3. Laravel Console Kernel schedules (`app/Console/Kernel.php`).
4. Artisan console commands (`app/Console/Commands/`).
5. HTTP Controllers and API route definitions (`routes/sadmin.php`, `routes/api.php`).
6. Background queue jobs (`app/Jobs/`).
7. Internal service snapshot delegations (`SystemRestoreService`, `StoreRestoreService`).

---

## 2. Inventory of All `createBackup` Callers

### A. System-Level Backup Callers (`SystemBackupService`)

| # | File Path & Location | Caller Context | Lock Protection Mechanism | Status |
|---|----------------------|----------------|---------------------------|--------|
| **S1** | [`app/Http/Controllers/Sadmin/SystemBackupController.php:54`](file:///Users/macminim4/Projects/digital-inventory-with-pos/app/Http/Controllers/Sadmin/SystemBackupController.php#L54) | Super Admin API: `POST /api/sadmin/system-backups` | Calls `$this->backupService->createBackup($user, $encryptionKey)`. Acquires `RestoreWriterLock` with `TYPE_BACKUP`. If held by restore, fails fast with 500 error. | **VERIFIED PROTECTED** |
| **S2** | [`app/Services/SystemRestoreService.php:765`](file:///Users/macminim4/Projects/digital-inventory-with-pos/app/Services/SystemRestoreService.php#L765) | `createRecoverySnapshot()` inside active system restore | Passes `['is_pre_restore_snapshot' => true, 'restore_uid' => $restoreUid]`. Verified by `SystemBackupService` against active restore lock. Does not double-acquire separate handle. | **VERIFIED PROTECTED** |
| **S3** | [`app/Services/SystemRestorePreflightService.php:486`](file:///Users/macminim4/Projects/digital-inventory-with-pos/app/Services/SystemRestorePreflightService.php#L486) | Reflection check `method_exists($this->backupService, 'createBackup')` | Only checks method existence for preflight contract; does not invoke `createBackup()`. | **VERIFIED READ-ONLY** |

### B. Tenant Store-Level Backup Callers (`StoreBackupService`)

| # | File Path & Location | Caller Context | Isolation Model | Status |
|---|----------------------|----------------|-----------------|--------|
| **T1** | [`app/Http/Controllers/API/StoreBackupController.php:157`](file:///Users/macminim4/Projects/digital-inventory-with-pos/app/Http/Controllers/API/StoreBackupController.php#L157) | Tenant Admin API: `POST /api/store-backups` | Store-scoped tenant data export. Operates under tenant-isolated queries and does not touch system-level restore locking. | **TENANT ISOLATED** |
| **T2** | [`app/Services/StoreRestoreService.php:417`](file:///Users/macminim4/Projects/digital-inventory-with-pos/app/Services/StoreRestoreService.php#L417) | Pre-restore snapshot for single store | Scoped strictly to single store data export. | **TENANT ISOLATED** |

### C. Dotenv Editor Callers (`DotenvEditor`)

| # | File Path & Location | Caller Context | Target | Status |
|---|----------------------|----------------|--------|--------|
| **D1** | [`app/DotenvEditor.php:163`](file:///Users/macminim4/Projects/digital-inventory-with-pos/app/DotenvEditor.php#L163) | Configuration file editor | Backs up local `.env` file to `.env.backup_*`. Completely unrelated to database or system backups. | **FILE ONLY (.ENV)** |

---

## 3. Scheduled Tasks & Queue Jobs Audit

### A. Console Kernel Schedule (`app/Console/Kernel.php`)
Inspection of `app/Console/Kernel.php` revealed:
```php
protected function schedule(Schedule $schedule): void
{
    $schedule->command('queue:work database --stop-when-empty --max-time=50 --timeout=45 --tries=3 --backoff=10')
        ->everyMinute()
        ->withoutOverlapping(2)
        ->appendOutputTo(storage_path('logs/queue-cron.log'));

    $schedule->command('queue:prune-failed --hours=168')
        ->dailyAt('02:30')
        ->withoutOverlapping(10);

    $schedule->command('sanctum:prune-expired --hours=24')
        ->dailyAt('03:00')
        ->withoutOverlapping(10);
}
```
**Audit Finding:** There are currently **no automated cron jobs scheduling system backups**. System backups are initiated on-demand via Super Admin API (`SystemBackupController::store`).

### B. Background Queue Jobs (`app/Jobs/`)
Inspection confirmed that the directory `app/Jobs/` does not exist; no background asynchronous queue jobs exist for system backups.

---

## 4. Analysis of Pre-Restore Snapshot Bypass Security

### Vulnerability Analysis
In the initial Phase 3.1 draft, `is_pre_restore_snapshot => true` was accepted without validating the caller. An arbitrary external caller or buggy test could pass `createBackup($user, $key, ['is_pre_restore_snapshot' => true])` and bypass the lock check completely.

### Hardened Remediation Applied
In `SystemBackupService::createBackup`:
```php
$isPreRestoreSnapshot = (bool) ($options['is_pre_restore_snapshot'] ?? false);
$restoreUid = $options['restore_uid'] ?? null;
$acquiredLock = false;

if ($isPreRestoreSnapshot) {
    // Verify that this call is authentically issued by an active restore holder
    $lockMeta = $this->lock->getActiveLockMetadata();
    $currentOwner = $this->lock->getOwnerUid() ?? ($lockMeta['owner_uid'] ?? null);
    $currentType = $this->lock->getLockType() ?? ($lockMeta['type'] ?? null);

    if (
        empty($restoreUid) ||
        empty($currentOwner) ||
        $currentType !== RestoreWriterLock::TYPE_RESTORE ||
        !hash_equals($currentOwner, $restoreUid)
    ) {
        throw new RuntimeException("Unauthorized backup bypass: 'is_pre_restore_snapshot' option is strictly restricted to active restore operations.");
    }
} else {
    if (!$this->lock->acquire($backupUid, RestoreWriterLock::TYPE_BACKUP)) {
        throw new RuntimeException("System backup conflict: Another backup or restore operation is currently active.");
    }
    $acquiredLock = true;
}
```

### Forensic Proof
Tested via `SystemBackupRestoreLockMutualExclusionTest::test_arbitrary_caller_cannot_bypass_locking_without_active_restore_token`:
1. Passing `is_pre_restore_snapshot => true` with no `restore_uid` throws `Unauthorized backup bypass`.
2. Passing `is_pre_restore_snapshot => true` with a forged `restore_uid` that does not match the active restore lock throws `Unauthorized backup bypass`.
3. Only an authentic restore process holding the restore lock and providing the matching `restore_uid` can execute the pre-restore snapshot.

---

## 5. Summary Conclusion
Every operational entry point capable of generating full system backups (`SystemBackupController::store` and `SystemRestoreService::createRecoverySnapshot`) is strictly bound to the unified mutual exclusion lock. There are no backdoor CLI commands, unmonitored cron jobs, or asynchronous queue workers that can circumvent `RestoreWriterLock`.
