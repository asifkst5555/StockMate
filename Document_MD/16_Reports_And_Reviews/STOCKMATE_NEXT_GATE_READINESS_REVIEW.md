# STOCKMATE — NEXT GATE READINESS REVIEW & ARCHITECTURAL ASSESSMENT

**Document:** `STOCKMATE_NEXT_GATE_READINESS_REVIEW.md`  
**Target:** Stockmate Inventory & POS (`digital-inventory-with-pos`)  
**Production URL:** `https://stockmate.pnextmedia.com`  
**Execution Environment:** Local Docker (`digital_inventory_pos_app`, `digital_inventory_pos_mysql`)  
**Evaluation Date:** 2026-11-27  
**Mode:** READ-ONLY COMPREHENSIVE ARCHITECTURAL AUDIT  

---

## 1. Executive Summary & Current System Status

Following the successful completion and verification of **Gate 3.3.1** (Recovery CLI, Status Diagnostics, and Unresolved Restore Detection) and **Gate 3.3.2** (Operational Traffic Quiescence & Queue Worker Safety with Exemption-Bypass Remediation), a complete read-only architectural evaluation was performed.

### System Verification Summary:
- **Test Suite Status:** 11 regression test suites passed (197 tests, 1,071 assertions, 0 failures, 0 errors).
- **Core Invariant Integrity:** Protected inventory ledger record `stock_movements.id = 3234` is verified valid with canonical SHA-256 hash `3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58` (`valid: true`, `product_verified: true`, `warehouse_verified: true`).
- **Execution Safeguard:** System restore CLI `--force` flag remains non-executing and fails closed.
- **Production Status:** Zero access, zero database mutations, zero Git commits, and zero deployment actions against Hostinger production.

---

## 2. Completed Gates Audit & Closure Evidence

| Milestone / Gate | Purpose & Deliverables | Test Coverage | Status |
| :--- | :--- | :---: | :---: |
| **Phase 2A / 2B / 2C** | Full system backup archive generation, cryptographic signing, media staging, and atomic commit ledger. | 87 tests | **CLOSED** |
| **Gate 3.3.1** | Read-only status command (`stockmate:restore-status`), CLI crash recovery (`stockmate:restore-recover`), HMAC-verified write-ahead log (WAL) classification (`CLEAN`, `COMMITTED`, `NOT_COMMITTED`, `UNCERTAIN_COMMIT`, `JOURNAL_INVALID`, `INCOMPLETE`), and preflight quarantine enforcement. | 26 tests | **CLOSED** |
| **Gate 3.3.2** | Operational quiescence state machine (`IDLE`, `ACTIVE`, `QUIESCING`, `QUIESCED`, `RESUMING`, `RECOVERY_REQUIRED`), in-flight HTTP request tracking, Laravel queue worker drain & release middleware (`RestoreQuiescenceQueueMiddleware`), default-deny GET route protection, and physical static asset verification. | 62 tests | **CLOSED** |
| **Gate 3.3.2 Remediation** | Double-lock exemption protection preventing write-method bypasses on exempt health URIs (`POST`, `PUT`, `PATCH`, `DELETE` return HTTP 503). | 62 tests (360 assertions) | **CLOSED** |

---

## 3. Architecture Findings & Outstanding Technical Debt

A holistic review across backup/restore mutual exclusion, operational quiescence, queue safety, recovery, media capacity, retention, and auditability identified the following findings:

### 3.1 Mutual Exclusion Boundary Gap (HIGH RISK)
- **Current State:** `RestoreWriterLock` is currently enforced only inside `SystemBackupService` and `SystemRestoreService`.
- **Finding:** `StoreBackupService::createBackup()` and `StoreRestoreService::executeRestore()` (store-scoped backups/restores used by Store Admins) do not acquire or check `RestoreWriterLock`.
- **Risk:** A Store Admin could initiate a store-level backup or restore concurrently while a Super Admin system backup or restore is active. This can cause table lock contention, database deadlocks, media directory collisions, or inconsistent point-in-time snapshots.

### 3.2 Dual-Device Capacity & Inode Check Omission (MEDIUM-HIGH RISK)
- **Current State:** `SystemRestorePreflightService::checkDiskSpace()` checks only `storage_path('app')`.
- **Finding:** Restores unpack and promote media files into `public_path('uploads')`, which on many hosting architectures (including production or partitioned environments) may reside on a separate mount or filesystem. Furthermore, large numbers of media files can exhaust available filesystem inodes before exhausting disk byte capacity.
- **Risk:** Restore could fail midway during media promotion due to ENOSPC or EDQUOT on the public uploads partition, triggering complex crash recovery.

### 3.3 Unbounded Storage & Retention Pruning (MEDIUM RISK)
- **Current State:** Backup archives (`storage/backups/system_backup_*.zip`), pre-restore recovery snapshots, and WAL commit decision logs are retained indefinitely.
- **Finding:** No automated retention policy or safe pruning mechanism exists. Old unquarantined media left over from incomplete operations could linger.
- **Risk:** Eventual disk exhaustion on shared hosting environments (Hostinger), leading to failure of automated backups and runtime uploads.

### 3.4 Missing Super Admin Restore Audit API & UI (MEDIUM RISK)
- **Current State:** Restores are logged in the `system_restore_audits` and `system_restore_commit_decisions` database tables.
- **Finding:** No REST API routes or Super Admin UI exists in `routes/sadmin.php` to query, inspect, or audit past restore operations.
- **Risk:** Lack of operational observability for platform administrators without direct database or CLI access.

---

## 4. Severity and Risk Assessment Matrix

| Finding ID | Component | Vulnerability / Gap | Severity | Likelihood | Impact |
| :--- | :--- | :--- | :---: | :---: | :---: |
| **SEC-333-01** | Locking & Concurrency | `StoreBackupService` and `StoreRestoreService` lack `RestoreWriterLock` integration | **HIGH** | High | Database deadlock, concurrent transaction pollution, corrupted snapshot |
| **SEC-334-01** | Preflight Validation | Preflight space check checks only `storage/app` and ignores `public/uploads` mount & inode limits | **MEDIUM-HIGH** | Medium | Restore crash midway through media file promotion |
| **SEC-335-01** | Storage & Lifecycle | No automated retention rules or cleanup for stale journals, archives, and recovery snapshots | **MEDIUM** | Medium | Disk space exhaustion on production storage |
| **SEC-336-01** | Auditability | Absence of Super Admin restore audit API endpoints | **LOW-MEDIUM** | Low | Low administrative visibility into restore history |

---

## 5. Recommended Next Gate: GATE 3.3.3

### Gate Title
**GATE 3.3.3: Unified Locking across All Backup & Restore Entry Points**

### Rationale
Locking and concurrency safety is the fundamental operational prerequisite before expanding storage or retention capabilities. While Gate 3.3.2 established traffic quiescence for general HTTP requests and queue workers, tenant-level backup and restore operations (`StoreBackupService` and `StoreRestoreService`) bypass `RestoreWriterLock`. Establishing complete mutual exclusion between system-wide operations and store-scoped operations closes the final loophole where application code can mutate the database concurrently during system backup or restore.

### Recommended Scope of Gate 3.3.3
1. **Integrate `RestoreWriterLock` into `StoreBackupService`:**
   - Inject or resolve `RestoreWriterLock`.
   - Acquire non-blocking advisory lock (`RestoreWriterLock::TYPE_BACKUP`) prior to executing store backup routines.
   - Release lock reliably in a `finally` block.
   - If a system restore or backup is active, fail immediately with an appropriate operational exception.
2. **Integrate `RestoreWriterLock` into `StoreRestoreService`:**
   - Acquire non-blocking advisory lock (`RestoreWriterLock::TYPE_RESTORE`) prior to safe-merge execution and staging.
   - Release lock reliably in a `finally` block.
   - Block execution if a system restore lock is currently held.
3. **HTTP Controller Error Mapping (`StoreBackupController`):**
   - Catch lock acquisition failures and return HTTP 423 Locked or HTTP 503 Service Unavailable with clear messaging (`System backup or restore is currently in progress. Please retry shortly.`).
4. **Coordination with `RestoreOperationalGuard`:**
   - Ensure store-level operations register with the operational guard or check quiescence states.

---

## 6. Implementation Dependencies & Roadblock Analysis

```mermaid
flowchart TD
    G331["Gate 3.3.1: Recovery CLI & WAL (DONE)"] --> G332["Gate 3.3.2: Operational Quiescence & Queues (DONE)"]
    G332 --> G333["Gate 3.3.3: Unified Locking Across All Entry Points (NEXT)"]
    G333 --> G334["Gate 3.3.4: Dual-Device Storage & Inode Preflight"]
    G334 --> G335["Gate 3.3.5: Safe Retention & Pruning"]
    G335 --> G336["Gate 3.3.6: Audit API & Live Verification Gate"]
```

### Gate 3.3.3 Dependencies:
- **Dependency 1:** `RestoreWriterLock` implementation in `app/Services/RestoreWriterLock.php` (Existing & verified).
- **Dependency 2:** `RestoreOperationalGuard` in `app/Services/RestoreOperationalGuard.php` (Existing & verified).
- **Dependency 3:** `StoreBackupController`, `StoreBackupService`, and `StoreRestoreService` (Existing).

---

## 7. Gate 3.3.3 Test Plan & Acceptance Criteria

### Test Plan:
1. **Mutual Exclusion Matrix:**
   - Verify `StoreBackupService::createBackup` fails closed when `RestoreWriterLock` is held by a system restore.
   - Verify `StoreBackupService::createBackup` fails closed when `RestoreWriterLock` is held by a system backup.
   - Verify `StoreRestoreService::executeRestore` fails closed when `RestoreWriterLock` is held by a system restore or system backup.
   - Verify `SystemBackupService::generateBackup` fails closed when `RestoreWriterLock` is held by a store backup or store restore.
   - Verify `SystemRestoreService::executeRestore` fails closed when `RestoreWriterLock` is held by a store backup or store restore.
2. **Controller Response Mapping:**
   - Verify `POST /api/store-backups` returns HTTP 423/503 when locked.
   - Verify `POST /api/store-backups/restore` returns HTTP 423/503 when locked.
3. **Clean Lock Release:**
   - Verify lock is released even if an unhandled exception or database error occurs during store backup or restore.
4. **Regression & Invariant Checks:**
   - Execute all 11 existing test suites.
   - Verify protected row `stock_movements.id = 3234`.

### Acceptance Criteria:
- Zero race conditions possible between Super Admin system operations and Store Admin store operations.
- Clean `finally` lock release semantics on all store backup/restore code paths.
- 100% passing tests across store backup, system backup, and system restore suites.

---

## 8. Explicitly Prohibited Operations

During Gate 3.3.3 implementation (and all subsequent gates):
- **NO Production Access:** Do not connect to, query, or execute commands against `https://stockmate.pnextmedia.com` or Hostinger hosting.
- **NO Actual Restore Execution:** The CLI `--force` flag must remain non-executing.
- **NO Database Migrations or Destructive Operations:** Do not alter existing tables or truncate data.
- **NO Git Modifications:** Do not commit, push, reset, or change branches.
- **NEVER Modify `stock_movements.id = 3234`:** The canonical SHA-256 hash must remain immutable.
- **NO Automatic Gate Escalation:** Implement Gate 3.3.3 ONLY after receiving explicit user authorization.
