# STOCKMATE — PHASE 2B-2C-3.1 BYPASS SECURITY AUDIT
## Targeted Security Audit: Pre-Restore Snapshot Lock Bypass Authorization

**Audit Date:** 2026-11-27  
**Project:** `digital-inventory-with-pos`  
**Auditor Mode:** Strictly Independent Security Audit & Forensic Verification  
**Target Environment:** Local Docker (`digital_inventory_pos_app`, `digital_inventory_pos_mysql`)  
**Production Access:** Strictly Prohibited & None  

---

## 1. Executive Summary

This targeted security audit evaluated the integrity, authorization, and isolation of the pre-restore snapshot locking bypass (`is_pre_restore_snapshot`) implemented in Phase 2B-2C-3.1.

### Core Audit Questions & Findings

| # | Audit Question | Finding | Status |
|---|----------------|---------|--------|
| **1** | Is the bypass callable through an ordinary public service/API path? | **No.** `SystemBackupController::store` only accepts `encryption_key`. It calls `createBackup($user, $encryptionKey)` with default `$options = []`. Web requests cannot inject options. | **PROTECTED AT API LAYER** |
| **2** | Does matching `restore_uid` prove an active restore lock, or could it match stale file metadata? | **CONFIRMED VULNERABILITY IN INITIAL CODE.** In the initial implementation, if the active restore lock instance was null on the service, it read from `getActiveLockMetadata()` from disk. If a restore process crashed (e.g. `SIGKILL`) without releasing the file, the file retained the previous JSON metadata. A subsequent caller passing that discovered UID could bypass locking on a fresh lock instance! | **CONFIRMED & REMEDIATED** |
| **3** | Can a process that does not own the kernel `flock()` obtain the bypass? | **CONFIRMED VULNERABILITY IN INITIAL CODE.** Because the initial check accepted matching disk JSON metadata, an unrelated process with an unheld lock handle could obtain the bypass. | **CONFIRMED & REMEDIATED** |
| **4** | Can an attacker or unrelated component supply `is_pre_restore_snapshot=true` and a guessed or discovered UID? | **CONFIRMED IN INITIAL CODE; REMEDIATED.** A guessed or discovered UID previously satisfied `hash_equals($currentOwner, $restoreUid)` if read from disk metadata. | **CONFIRMED & REMEDIATED** |
| **5** | Is the restore authorization bound to the actual trusted restore execution context? | **NOW HARDENED.** The authorization is now strictly bound to the in-memory `RestoreWriterLock` instance held by the active restore process. | **BOUND TO TRUSTED CONTEXT** |
| **6** | Does process isolation affect the validity of the authorization? | **YES.** A separate process cannot hold the in-memory descriptor of another process. | **VERIFIED ISOLATED** |
| **7** | What happens after the lock-owning process crashes and leaves metadata behind? | **FAIL-CLOSED.** Stale file metadata on disk is completely ignored. If `$this->lock->isAcquired()` is false on the instance, bypass attempts fail closed immediately. | **VERIFIED FAIL-CLOSED** |

---

## 2. Source Code & Call Sites Inspected

The following source files and methods were independently audited:
1. [`app/Services/RestoreWriterLock.php`](file:///Users/macminim4/Projects/digital-inventory-with-pos/app/Services/RestoreWriterLock.php)
   - `acquire(string $ownerUid, string $type)`
   - `release()`
   - `getActiveLockMetadata()`
   - `isAcquired()`
   - `getOwnerUid()`
   - `getLockType()`
2. [`app/Services/SystemBackupService.php`](file:///Users/macminim4/Projects/digital-inventory-with-pos/app/Services/SystemBackupService.php)
   - `createBackup(User $user, ?string $encryptionKey = null, array $options = [])`
   - Constructor injection of `RestoreWriterLock`
3. [`app/Services/SystemRestoreService.php`](file:///Users/macminim4/Projects/digital-inventory-with-pos/app/Services/SystemRestoreService.php)
   - `createRecoverySnapshot(User $operator, string $encryptionKey, ?string $restoreUid = null)`
   - `restore()` execution ordering (step 2a: lock acquisition)
4. [`app/Http/Controllers/Sadmin/SystemBackupController.php`](file:///Users/macminim4/Projects/digital-inventory-with-pos/app/Http/Controllers/Sadmin/SystemBackupController.php)
   - `store(Request $request)`

---

## 3. Attack Scenarios & Proof of Concept

### Scenario A: Stale Disk Metadata Exploitation (Confirmed Vulnerability)
- **Vulnerability Mechanism:**
  1. Process A begins a restore operation (`owner_uid = 'rest_123'`) and writes `{"owner_uid":"rest_123","type":"restore",...}` to `storage/app/private/locks/system_restore.lock`.
  2. Process A is terminated abruptly via `SIGKILL` (OOM or power event). The Linux kernel automatically closes the file descriptor, removing the kernel `flock()`. However, the JSON text remains inside `system_restore.lock`.
  3. Process B (unrelated or malicious internal component) discovers `'rest_123'` from disk or database audit logs.
  4. Process B instantiates `SystemBackupService` (which has a fresh unacquired `RestoreWriterLock` instance) and calls:
     ```php
     $service->createBackup($admin, $key, [
         'is_pre_restore_snapshot' => true,
         'restore_uid' => 'rest_123',
     ]);
     ```
  5. In the initial code, `$currentOwner` was resolved as `$this->lock->getOwnerUid() ?? ($lockMeta['owner_uid'] ?? null)`. Because `$lockMeta` matched, the check succeeded, and Process B ran without holding the kernel lock!
- **Reproduction Result:**
  Executed test script reproducing this scenario. Output confirmed:
  `RESULT: Table discovery reached - BYPASS SUCCEEDED!`

---

## 4. Hardened Architecture & Minimal Correction

To permanently eliminate this vulnerability without introducing complex token infrastructure:

### Hardened Authorization Rule
The bypass must **never** read or trust passive disk metadata. A pre-restore snapshot is only valid when the injected lock instance itself currently holds the active kernel `flock()` descriptor in memory with `TYPE_RESTORE`, and its in-memory owner UID matches the restore operation UID.

### Code Diff in [`app/Services/SystemBackupService.php`](file:///Users/macminim4/Projects/digital-inventory-with-pos/app/Services/SystemBackupService.php):
```php
if ($isPreRestoreSnapshot) {
    // Hardened authorization: The bypass is strictly valid ONLY when this service's injected lock instance
    // itself currently holds the active kernel flock with TYPE_RESTORE and matching owner UID.
    // Stale disk metadata, guessed tokens, or external processes without the lock descriptor fail closed.
    if (
        !$this->lock->isAcquired() ||
        $this->lock->getLockType() !== RestoreWriterLock::TYPE_RESTORE ||
        empty($restoreUid) ||
        !hash_equals((string) $this->lock->getOwnerUid(), (string) $restoreUid)
    ) {
        throw new RuntimeException("Unauthorized backup bypass: 'is_pre_restore_snapshot' is strictly restricted to an active restore-owned lock context.");
    }
}
```

### Injected Context Binding in [`app/Services/SystemRestoreService.php`](file:///Users/macminim4/Projects/digital-inventory-with-pos/app/Services/SystemRestoreService.php):
```php
$this->writerLock = $writerLock ?? new RestoreWriterLock();
$this->backupService = $backupService ?? new SystemBackupService($this->writerLock);
```
`SystemRestoreService` passes its own lock instance directly to `SystemBackupService`. Only the legitimate restore workflow holding the lock can execute the pre-restore snapshot.

---

## 5. Security Invariant Posture

- **Row ID:** `stock_movements.id = 3234`
- **Canonical Serialization:**
  ```
  id=3234|tenant_id=f58e82d5-2dd0-460a-be33-2a6b8cda9ad1|warehouse_id=1|product_id=1369|type=sale|quantity_change=-1.0000|quantity_before=54.0000|quantity_after=53.0000|unit_cost=8.9900|reference_type=App\Models\Sale|reference_id=546|note=NULL|user_id=2|created_at=2026-11-24 16:07:04|updated_at=2026-11-24 16:07:04
  ```
- **Expected SHA-256:** `3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58`
- **Computed SHA-256:** `3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58`
- **Verification Status:** **100% MATCH CONFIRMED (UNMODIFIED)**
