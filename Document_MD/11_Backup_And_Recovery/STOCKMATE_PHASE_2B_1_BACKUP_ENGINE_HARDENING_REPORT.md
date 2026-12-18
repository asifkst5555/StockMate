# STOCKMATE — PHASE 2B-1 IMPLEMENTATION REPORT
## Backup Engine Hardening — Local Development Only

**Date:** 2026-11-27  
**Environment:** Local Docker (`digital_inventory_pos_app`, `digital_inventory_pos_mysql`)  
**Production URL:** `https://stockmate.pnextmedia.com` (STRICT REFERENCE ONLY — ZERO CONNECTIONS)  
**Status:** COMPLETE & INDEPENDENTLY VERIFIED (50/50 Tests Passing)  

---

## 1. EXECUTIVE SUMMARY & AUTHORIZATION SCOPE

This report documents the local implementation, security hardening, and test verification of **Phase 2B-1: System Backup Engine Hardening** for StockMate Multi-Tenant Inventory & POS SaaS.

As mandated by the implementation gate:
- Scope was strictly limited to hardening `SystemBackupService.php` and its verification test suites.
- Restore engine implementation (**Phase 2B-2**) remains **STRICTLY UNAUTHORIZED** and has not been started.
- All operations were executed locally inside Docker container `digital_inventory_pos_app`.
- Production servers (`stockmate.pnextmedia.com`) and Hostinger hosting infrastructure were **never accessed or contacted**.
- No Git commits, pushes, merges, resets, or tags were created.
- The critical protected invariant `stock_movements.id = 3234` was forensically verified before, during, and after backup execution, remaining 100% byte-for-byte identical to its canonical SHA-256 hash `3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58`.

---

## 2. CODEBASE MODIFICATIONS SUMMARY

### 2.1 `app/Services/SystemBackupService.php`
The following core hardening enhancements were implemented in `SystemBackupService.php`:

1. **Raw PDO Consistent Snapshot Lifecycle:**
   - Obtains underlying PDO instance via `DB::connection()->getPdo()`.
   - Inspects `$pdo->inTransaction()`: fails closed with `RuntimeException` if an ambient or nested transaction is already active (preventing accidental implicit commits).
   - Executes session-level isolation: `SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ`.
   - Directly executes atomic `START TRANSACTION WITH CONSISTENT SNAPSHOT` on the raw PDO handle without triggering Laravel's nested transaction savepoint layer.
   - Holds the exact same PDO connection across all table streams.
   - Concludes the read view with `$pdo->exec('COMMIT')` on success or `$pdo->exec('ROLLBACK')` in `finally` upon failure.

2. **Deterministic Keyset Cursor Table Exporter (`exportTableKeyset`):**
   - Eliminates memory exhaustion by ditching `DB::table()->get()`.
   - Implemented three deterministic cursor cases:
     - **Case A (Auto-Increment Numeric PK):** Queries `WHERE id > :last_id ORDER BY id ASC LIMIT 500`.
     - **Case B (UUID Primary Key — `tenants`):** Queries `WHERE id > :last_uuid ORDER BY id ASC LIMIT 500` using strict lexicographical binary sorting.
     - **Case C (Composite Primary Keys):** For pivot tables (`model_has_roles`, `role_has_permissions`, `model_has_permissions`), utilizes tuple comparison `WHERE (col1, col2) > (:last1, :last2) ORDER BY col1 ASC, col2 ASC LIMIT 500`.

3. **Safe Unbuffered Query Streaming (`exportCouponProductUnbuffered`):**
   - Configures `$pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false)` to stream rows directly from the MySQL socket without loading the entire result set into PHP memory.
   - Processes duplicate and non-unique composite pairs in `coupon_product`.
   - Wraps the unbuffered query in a strict `try ... finally` block that guarantees `$stmt->closeCursor()` is called and `$pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true)` is restored, preventing `General error: 2014 Cannot execute queries while other unbuffered queries are active`.

4. **Monotonic Execution Deadline Ceiling:**
   - Captures high-resolution monotonic start time via `hrtime(true)`.
   - Evaluates elapsed time against `MAX_EXPORT_DEADLINE_NS = 90_000_000_000` (90 seconds) before each table and within every pagination batch.
   - If the ceiling is exceeded, safely aborts, rolls back the snapshot transaction, marks the backup status as `failed`, and cleans up all temporary staging directories.

5. **Streaming JSONL Generation & Per-Table SHA-256 Checksums:**
   - Streams table data line-by-line as raw JSONL (`data/{table}.jsonl`), calculating rolling SHA-256 hashes per table in real time.
   - Records per-table checksums in `manifest.json['table_checksums']`.

6. **Consistent Snapshot Manifest Metadata:**
   - Manifest updated with:
     - `'db_consistency_mode' => 'repeatable_read_consistent_snapshot'`
     - `'is_consistent_snapshot' => true`
     - `'storage_engine_verified' => true`
     - `'keyset_chunk_size' => 500`

7. **Deterministic Cleanup on Success & Failure:**
   - Temporary staging files (`temp_tables_{uid}`, `temp_backup_{uid}.zip`, `temp_verify_{uid}.zip`) are cleaned up immediately both on normal completion and within the exception handler.

---

## 3. REQUIREMENTS VERIFICATION MATRIX

| # | Requirement | Implementation Mechanism | Test Assertion | Status |
|---|---|---|---|---|
| **1** | Raw PDO consistent snapshot lifecycle | `SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ` + `START TRANSACTION WITH CONSISTENT SNAPSHOT` on `$pdo` | Manifest asserts `repeatable_read_consistent_snapshot` & `is_consistent_snapshot=true`; ambient transaction guard throws on active transaction | **PASS** |
| **2** | Snapshot isolation against concurrent writes | REPEATABLE READ read view held on connection 1 | Concurrent insert on connection 2 is invisible to connection 1 until commit | **PASS** |
| **3** | Keyset cursor on numeric tables | `WHERE id > :last_id ORDER BY id ASC LIMIT 500` | Verifies strictly ascending IDs and exact row count match | **PASS** |
| **4** | Lexicographical UUID keyset pagination | `WHERE id > :last_uuid ORDER BY id ASC LIMIT 500` | Verifies binary string `strcmp(curr, prev) > 0` on `tenants` table | **PASS** |
| **5** | `coupon_product` unbuffered streaming | `MYSQL_ATTR_USE_BUFFERED_QUERY = false` | Preserves duplicate/non-unique pairs; row count matches `DB::table('coupon_product')->count()` | **PASS** |
| **6** | Unbuffered cursor closure on exception | `closeCursor()` and `MYSQL_ATTR_USE_BUFFERED_QUERY = true` in `finally` | Subsequent `SELECT 1` succeeds immediately without `2014` error | **PASS** |
| **7** | Monotonic deadline timeout enforcement | `hrtime(true) - $startMonotonic > 90s` | Exceeded deadline aborts export with `RuntimeException` and triggers rollback | **PASS** |
| **8** | Temporary file and directory cleanup | `File::deleteDirectory($tempDataDir)` in `try` and `catch` | Verifies `storage/app/private/temp_tables_*` is empty after failure | **PASS** |
| **9** | Archive- and table-level SHA-256 checksums | Streaming per-table hashing into manifest + overall archive SHA-256 | Decrypted archive asserts every `data/{table}.jsonl` SHA-256 matches manifest | **PASS** |
| **10**| Critical invariant 3234 preservation | Zero destructive queries; forensic canonical 15-column SHA-256 check | Fingerprint `3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58` matched before, during, and after | **PASS** |

---

## 4. INVARIANT `stock_movements.id = 3234` FORENSIC RECORD

### 4.1 Live Database Pre-Test Verification
```
SQL: SELECT id, tenant_id, warehouse_id, product_id, type, quantity_change, quantity_before, quantity_after, unit_cost, reference_type, reference_id, note, user_id, created_at, updated_at FROM stock_movements WHERE id = 3234
```
- `id`: `3234`
- `tenant_id`: `f58e82d5-2dd0-460a-be33-2a6b8cda9ad1`
- `warehouse_id`: `1`
- `product_id`: `1369`
- `type`: `sale`
- `quantity_change`: `-1.0000`
- `quantity_before`: `54.0000`
- `quantity_after`: `53.0000`
- `unit_cost`: `8.9900`
- `reference_type`: `App\Models\Sale`
- `reference_id`: `546`
- `note`: `NULL`
- `user_id`: `2`
- `created_at`: `2026-11-24 16:07:04`
- `updated_at`: `2026-11-24 16:07:04`

### 4.2 Canonical String Representation
```
id=3234|tenant_id=f58e82d5-2dd0-460a-be33-2a6b8cda9ad1|warehouse_id=1|product_id=1369|type=sale|quantity_change=-1.0000|quantity_before=54.0000|quantity_after=53.0000|unit_cost=8.9900|reference_type=App\Models\Sale|reference_id=546|note=NULL|user_id=2|created_at=2026-11-24 16:07:04|updated_at=2026-11-24 16:07:04
```

### 4.3 Cryptographic Fingerprint Verification
- **Expected SHA-256:** `3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58`
- **Computed Live DB Hash (Pre-Test):** `3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58` (`PASS`)
- **Computed Archived JSONL Hash:** `3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58` (`PASS`)
- **Computed Live DB Hash (Post-Test):** `3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58` (`PASS`)

---

## 5. AUTOMATED TEST SUITE RESULTS

All 5 test suites were executed sequentially inside Docker. Every test passed with zero failures, zero warnings, and zero regressions:

```text
1. Tests\Feature\SystemBackupHardeningTest
  ✓ consistent snapshot metadata and ambient transaction guard
  ✓ concurrent writes isolated by consistent snapshot
  ✓ numeric id keyset cursor pagination
  ✓ lexicographical uuid keyset cursor pagination
  ✓ coupon product unbuffered streaming preserves records
  ✓ unbuffered cursor closure on exception
  ✓ monotonic deadline timeout failure handling
  ✓ temporary directories cleaned up on failure
  ✓ archive and table level sha256 checksum verification
  ✓ critical invariant stock movement 3234 preserved in archive and db
  Tests: 10 passed (4.39s)

2. Tests\Feature\SystemBackupFeatureTest
  ✓ unauthenticated user cannot access system backups
  ✓ store admin cannot access system backups
  ✓ staff cannot download system backups
  ✓ inactive super admin is denied
  ✓ missing encryption key fails closed
  ✓ super admin can create and list full system backup
  ✓ backup verification succeeds on valid archive
  ✓ tampered archive fails verification
  ✓ incorrect key fails decryption
  ✓ super admin can download completed backup
  ✓ super admin can safely delete backup
  ✓ critical invariant stock movement 3234 preserved
  Tests: 12 passed (8.80s)

3. Tests\Feature\SystemBackupSecurityTest
  ✓ backup archive is encrypted and not plaintext zip
  ✓ dynamic table discovery includes all discovered business tables
  ✓ backup stores files outside public webroot
  ✓ single table corruption fails verification
  Tests: 4 passed (4.66s)

4. Tests\Feature\StoreBackupAndRestoreTest (Phase 1 Regression Suite)
  ✓ store a backup includes only store a records and excludes store b
  ✓ store a cannot download store b backup
  ✓ store a cannot restore into store b
  ✓ dry run performs zero database writes
  ✓ corrupted zip and tampered manifest are rejected
  ✓ zip path traversal is rejected
  ✓ recovery snapshot is created before restoration
  ✓ product images and media are preserved
  ✓ relational child records are correctly restored
  ✓ modified manifest checksum is rejected
  ✓ normal store admin cannot access super admin endpoints
  ✓ failed restore rolls back database changes
  ✓ restore safe merge inserts missing records
  ✓ full store replacement is blocked
  ✓ stock movement 3234 invariant protection
  Tests: 15 passed (0.56s)

5. Tests\Feature\StoreBackupSecurityHardeningTest (Phase 1 Security Regression Suite)
  ✓ backup includes and isolates permission mappings
  ✓ secure password handling on restore
  ✓ zip bomb uncompressed size rejected
  ✓ excessive archive entries rejected
  ✓ symlink entries rejected
  ✓ safe media staging and rollback atomicity
  ✓ existing unrelated media files are preserved
  ✓ recovery snapshot remains available after failed restore
  ✓ stock movement 3234 invariant protection hardened
  Tests: 9 passed (0.40s)

TOTAL: 50 PASSED, 0 FAILED (100% SUCCESS)
```

---

## 6. PERFORMANCE & RESOURCE BENCHMARK

A full live database backup benchmark was executed on the current dataset:

- **Total Database Records Exported:** `16,444` records
- **Total Tables Processed:** 85 InnoDB tables
- **Generated Archive Size:** `14,885,975` bytes (`~14.20 MB`)
- **Elapsed Real Time:** `1,398.56 ms` (`~1.40 seconds`)
- **Peak Memory Delta:** `12.00 MB`
- **Throughput:** `~11,750 records / second`
- **Result:** Outstanding performance well within the 90-second monotonic deadline and 500 MB memory ceiling.

---

## 7. SAFETY & SECURITY AFFIRMATION

1. **Hostinger & Production Isolation:** No remote requests were initiated. Hostinger production environments (`https://stockmate.pnextmedia.com`) were completely untouched.
2. **Git Hygiene:** No commits, branches, merges, tags, or pushes were performed.
3. **Phase 2B-2 Gate Status:** Implementation of Phase 2B-2 (System Restore Engine) remains **strictly pending approval**.
