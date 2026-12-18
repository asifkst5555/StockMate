# STOCKMATE — GATE 3.3.2 INDEPENDENT SECURITY AUDIT
## Operational Traffic Quiescence & Queue Worker Safety

**Audit Date:** 2026-11-27  
**Project:** `digital-inventory-with-pos`  
**Audited Target:** Gate 3.3.2 Implementation & Test Artifacts  
**Audit Authorization:** **READ-ONLY AUDIT ONLY** (No code modified, no migrations, no git mutations)  
**Execution Environment:** Local Docker Container (`digital_inventory_pos_app`, MariaDB `digital_inventory_pos_mysql`)  
**Production URL:** `https://stockmate.pnextmedia.com` (Strictly untouched)  
**Final Audit Verdict:** **PASS WITH CONDITIONS**

---

## 1. Executive Summary

A comprehensive independent security, concurrency, and architecture audit was conducted on the completed Gate 3.3.2 Operational Traffic Quiescence and Queue Worker Safety implementation.

The inspection verified the source code of `RestoreOperationalGuard.php`, `RestoreQuiescenceGuardMiddleware.php`, `app/Http/Kernel.php`, `app/Console/Kernel.php`, the three artisan commands (`stockmate:restore-quiescence-status`, `stockmate:restore-quiesce`, `stockmate:restore-resume`), and all 35 automated test cases in `SystemRestoreOperationalQuiescenceTest.php`.

The durable state machine, atomic disk persistence with `fsync`, writer lock integration, scheduler suppression, maintenance mode preservation, and core HTTP POST/PUT/PATCH/DELETE write-blocking mechanisms are fully implemented and verified. All 170 tests across 11 test suites pass with zero defects, and the protected database row `stock_movements.id = 3234` is 100% intact.

However, this audit identifies **six architectural findings**—including mutating `GET` routes bypassing the quiescence guard and unmanaged queue worker safety—that must be resolved or conditioned prior to enabling in-place system restore execution in Gate 3.3.3.

---

## 2. Audit Findings Matrix

| Finding ID | Severity | Source Component & Location | Finding Description | Remediation Required |
|---|---|---|---|---|
| **F-3.3.2-01** | **HIGH** | `app/Http/Middleware/RestoreQuiescenceGuardMiddleware.php#L68-L71` | **Mutating GET routes bypass quiescence write blocking.** Payment return redirects (PayPal, Stripe, Razorpay, Paystack), email verification, and environment backups mutate DB/files on `GET`. | Explicitly block mutating GET routes or match route actions against a write-capable allowlist. |
| **F-3.3.2-02** | **MEDIUM** | `app/Services/RestoreOperationalGuard.php#L395-L425` | **Unmanaged queue workers do not inspect `queue_quiesced.flag`.** Standard Laravel workers running as external daemons or manual CLI do not check the flag file. | Register a `Queue::before` event listener or custom worker hook that checks quiescence status before popping jobs. |
| **F-3.3.2-03** | **MEDIUM** | `app/Services/RestoreOperationalGuard.php#L408-L415` | **`jobs.reserved_at = 0` is not proof of complete worker process termination.** A momentary zero-reserved state can occur between job pops while a worker is still running. | Enforce a settling delay or monitor actual worker process PIDs / supervisor status. |
| **F-3.3.2-04** | **MEDIUM** | `app/Services/RestoreOperationalGuard.php#L685-L730` | **`resume()` does not verify unresolved crash recovery state.** Operational traffic can be resumed even if the underlying restore is in `UNCERTAIN_COMMIT` or crashed with unpromoted WAL. | Query `SystemRestoreCrashRecoveryService::inspectRecoveryState()` before allowing `resume()` to transition to `IDLE`. |
| **F-3.3.2-05** | **LOW** | `app/Http/Middleware/RestoreQuiescenceGuardMiddleware.php#L90-L98` | **Information disclosure of internal `restore_uid` in HTTP 503 payload.** Public unauthenticated clients receive the internal UUID handle in JSON responses. | Remove `restore_uid` from responses returned to unauthenticated or non-super-admin users. |
| **F-3.3.2-06** | **LOW** | `app/Services/RestoreOperationalGuard.php#L790-L805` | **PID checking via `posix_kill` is single-container only and subject to PID recycling.** Multiple container environments share filesystem but not PID namespaces. | Document single-node Docker requirement or augment with container-aware host identifiers. |

---

## 3. Deep-Dive Section Audits

### 3.1 HTTP Write Safety & Route Inspection

#### Strengths
- `RestoreQuiescenceGuardMiddleware` is correctly positioned in the global middleware pipeline (`app/Http/Kernel.php`) immediately after `PreventRequestsDuringMaintenance::class`.
- All standard business-writing methods (`POST`, `PUT`, `PATCH`, `DELETE`) are comprehensively intercepted during `QUIESCING`, `QUIESCED`, `RESUMING`, and `RECOVERY_REQUIRED`.
- Intercepted requests return standard HTTP 503 with `Retry-After: 30` and `X-Restore-Quiesced: 1` headers.
- Genuinely read-only health checks (`/health`, `/health/ping`, `/api/health`, `/up`, `stockmate/quiescence-status`) are exempted so external orchestrators do not falsely assume container failure.

#### Architectural Vulnerability: Mutating GET Endpoints (Finding F-3.3.2-01)
In `RestoreQuiescenceGuardMiddleware.php`:
```php
protected function isSafeReadMethod(Request $request): bool
{
    return in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true);
}
```
A forensic inspection of the 235 registered application routes revealed several endpoints that perform database or filesystem mutations via HTTP `GET`:
1. `GET paypal/paypal-success` -> `PaypalPaymentController@paymentSuccess`:
   Calls `$this->paymentIntentService->settleIntent(...)` which creates and mutates subscriptions, payments, and sales in MariaDB.
2. `GET stripe/payment-success` -> `StripePaymentController@paymentSuccess`:
   Settles payment intents and mutates database records.
3. `GET razorpay/success` -> `RazorpayPaymentController@paymentSuccess`:
   Settles payment intents and updates tenant subscription tables.
4. `GET paystack/payment-success` -> `PaystackPaymentController@paymentSuccess`:
   Updates payments and subscriptions.
5. `GET email/verify/{id}` -> `AuthController@emailVerification`:
   Updates `users.email_verified_at = now()`.
6. `GET admin/env/createbackup` -> `EnvController@createBackup`:
   Creates file backups on disk.

Because these routes use HTTP method `GET`, `isSafeReadMethod()` evaluates to `true`, completely bypassing write-quiescence during `QUIESCED` state.
**Required Condition:** Before Phase 3.3.3 restore execution, `RestoreQuiescenceGuardMiddleware` must explicitly block these mutating GET routes, or evaluate route names/controllers against a mutating-route blocklist.

---

### 3.2 Queue Worker Safety

#### Strengths
- The application uses Laravel's `database` queue driver as configured in `config/queue.php`.
- In `app/Console/Kernel.php`, the scheduled `queue:work` command is safely suppressed while quiesced:
  ```php
  ->when(fn () => !app(\App\Services\RestoreOperationalGuard::class)->isQuiescingOrQuiesced())
  ```
- Pending unreserved jobs (`reserved_at IS NULL`) are strictly preserved in the database `jobs` table and never pruned or dropped during quiescence.
- `drainQueueWorkers()` broadcasts `queue:restart` so running workers receive the graceful restart cache flag.

#### Architectural Vulnerabilities (Findings F-3.3.2-02 & F-3.3.2-03)
1. **Unmanaged Worker Execution:**
   `queue_quiesced.flag` is written to `storage/app/private/operational/queue_quiesced.flag`. However, standard Laravel `queue:work` has no native knowledge of this file. If a developer or external daemon (Supervisor, systemd, or manual CLI) runs `php artisan queue:work` while the system is `QUIESCED`, the worker will pull and execute jobs from the MariaDB `jobs` table despite the flag file.
2. **`reserved_at = 0` Premature Exit:**
   `drainQueueWorkers()` loops checking `getActiveQueueJobsCount() === 0`. If all workers were between jobs at that exact millisecond, `getActiveQueueJobsCount()` returns 0 immediately, even if worker processes are still running and could grab a newly dispatched job a millisecond later.
**Required Condition:** Implement a `Queue::before` event listener in `AppServiceProvider` that aborts or releases any job back to the queue if `isQuiescingOrQuiesced()` is true.

---

### 3.3 Writer Registry & Database Drain

#### Strengths
- Active in-flight writers register with unique IDs in `storage/app/private/operational/writers/{writer_id}.json`.
- State file writes utilize temp files, atomic renames, and directory `fsync` through `DirectoryDurabilityHandler`.
- `drainWriters()` queries `SELECT COUNT(*) FROM information_schema.innodb_trx` to verify that no multi-statement uncommitted transactions remain open in MariaDB.
- If MariaDB query fails, it fails closed by assuming at least 1 open transaction.

#### Architectural Limitations (Finding F-3.3.2-06)
- **Artisan CLI & Internal Writers Unregistered:**
  Only HTTP write requests going through `RestoreQuiescenceGuardMiddleware` call `registerWriter()`. CLI commands (such as `mohasagor:import`, `stockmate:barcodes:backfill`, or manual database seeds) do not register in `writers/`.
- **PID Check Scope:**
  `posix_kill($pid, 0)` is valid only within the same Linux PID namespace. In multi-container Docker environments where web and queue run in separate containers, container A cannot inspect container B's PIDs.
**Required Condition:** Note that Gate 3.3.2 operational quiescence assumes a unified container environment (as configured in StockMate's local Docker compose). Any standalone CLI writer must be run under quiescence checks.

---

### 3.4 State Machine & Force Options

#### Strengths
- State transitions strictly follow the validated transition graph:
  - `IDLE` -> `ACTIVE`
  - `ACTIVE` -> `QUIESCING`, `IDLE`
  - `QUIESCING` -> `QUIESCED`, `RECOVERY_REQUIRED`
  - `QUIESCED` -> `RESUMING`, `RECOVERY_REQUIRED`
  - `RESUMING` -> `RESUMED`, `RECOVERY_REQUIRED`
  - `RESUMED` -> `IDLE`
- Direct illegal transitions (e.g., `IDLE` -> `QUIESCED`, `ACTIVE` -> `RESUMED`, `QUIESCED` -> `IDLE`) are strictly rejected with `RuntimeException`.
- Both `quiesce()` and `resume()` acquire exclusive `RestoreWriterLock` under `TYPE_RESTORE`, preventing concurrent backup, restore, or recovery collisions.
- The `--force` CLI option in `stockmate:restore-quiesce` and `stockmate:restore-resume` only bypasses interactive terminal confirmation (`$this->confirm()`). It **does not** bypass writer draining, transaction queries, lock ownership, or state validations.

#### Architectural Finding: Crash Recovery Decoupling (Finding F-3.3.2-04)
`RestoreOperationalGuard::resume()` does not verify whether `SystemRestoreCrashRecoveryService` has detected an unresolved restore state (`UNCERTAIN_COMMIT`, `COMMITTED`, or `NOT_COMMITTED` with pending quarantine media). An operator executing `stockmate:restore-resume` could resume operational traffic while restored media or database tables remain in an unresolved state.
**Required Condition:** In Gate 3.3.3 orchestration, `resume()` must be gated behind `SystemRestoreCrashRecoveryService::inspectRecoveryState() === 'CLEAN'`.

---

### 3.5 Maintenance Mode & Crash Safety

#### Strengths
- **Pre-Existing Maintenance Mode Preserved:**
  If an operator already placed the system in maintenance mode (`storage/framework/down`) prior to restore quiescence, `RestoreOperationalGuard` records `pre_existing_maintenance_mode: true` and preserves the file. Resuming the restore never clears the operator's maintenance mode.
- **Fail-Closed State File Corruptions:**
  If the state JSON file is corrupted or unreadable after a crash, `getState()` returns `STATE_RECOVERY_REQUIRED`, preventing traffic from resuming without operator intervention.
- **MariaDB Outage Handling:**
  If MariaDB is unreachable during quiescence, `getActiveDatabaseTransactionsCount()` catches the exception and returns 1, causing quiescence to fail closed to `RECOVERY_REQUIRED`.

---

## 4. Protected Database Invariant Verification

The critical protected invariant `stock_movements.id = 3234` was independently verified using `SystemRestorePreflightService::validateProtectedInvariant()`:

```json
{
    "valid": true,
    "id": 3234,
    "canonical_hash": "3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58",
    "product_verified": true,
    "warehouse_verified": true
}
```

- **Database Row Integrity:** 100% byte-for-byte identical to baseline.
- **Canonical Hash:** `3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58` (MATCH CONFIRMED).
- **Zero Invariant Mutations:** No destructive queries executed against `stock_movements`.

---

## 5. Audit Verdict & Conditions for Gate 3.3.3

### Verdict: **PASS WITH CONDITIONS**

The implementation of Gate 3.3.2 is approved to proceed to Gate 3.3.3 subject to the fulfillment of the following mandatory conditions before any actual system restore execution:

1. **Condition 1 (Mutating GET Route Hardening):**
   Update `RestoreQuiescenceGuardMiddleware` to explicitly inspect and block payment gateway callback routes (`paypal/paypal-success`, `stripe/payment-success`, `razorpay/success`, `paystack/payment-success`), email verification (`email/verify/*`), and environment management endpoints during quiescence.
2. **Condition 2 (Queue Worker Interceptor Hook):**
   Add a `Queue::before` listener that checks `RestoreOperationalGuard::isQuiescingOrQuiesced()` and rejects/releases any job attempting to process during quiescence.
3. **Condition 3 (Crash Recovery Gating on Resume):**
   Ensure the restore orchestrator (Gate 3.3.3) requires `SystemRestoreCrashRecoveryService` classification to be `CLEAN` before allowing `stockmate:restore-resume` to restore normal traffic.
4. **Condition 4 (Information Disclosure Sanitization):**
   Omit `restore_uid` from the 503 response payload for unauthenticated public clients.
