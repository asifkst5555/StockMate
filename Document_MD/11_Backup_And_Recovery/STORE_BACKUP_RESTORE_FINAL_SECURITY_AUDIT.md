# STOCKMATE — STORE BACKUP & RESTORE FINAL SECURITY AUDIT

**Project**: `/Users/macminim4/Projects/digital-inventory-with-pos`  
**Date**: 2026-11-26  
**Auditor**: Antigravity Core Security & Forensics Agent  
**Scope**: Strictly Read-Only Code Audit of Store-Wise Backup & Restore Subsystem  
**Status**: Complete  

---

## 1. Executive Verdict

### Verdict: **PASS WITH CONDITIONS**

- **Local Development / QA**: **SAFE TO RUN & TEST**
- **Production Readiness**: **CONDITIONAL — Requires resolution of 3 Medium-priority hardening items before production deployment approval.**

The implementation demonstrates exceptional multi-tenant isolation, cryptographic integrity verification, invariant protection (`stock_movements.id = 3234`), and path-traversal resilience. No Critical or High-severity vulnerabilities were identified. However, three architectural hardening conditions must be addressed prior to any production release:
1. **Filesystem Transactional Atomicity**: Database transactions (`DB::beginTransaction`) do not automatically roll back media files written to `public/uploads/` if an exception occurs mid-restore.
2. **Missing Pivot Table (`model_has_roles`)**: User role assignments in Spatie's permission table are not currently packaged, meaning restored staff users will lose their assigned role unless `model_has_roles` is extracted.
3. **User Password Column Constraint on New Store Restoration**: Restoring a sanitized user record into a clean store will fail against MySQL `NOT NULL` constraint unless a secure placeholder password is provided during insertion.

---

## 2. Summary of Findings

| ID | Title | Severity | Category | File & Line | Status |
| :--- | :--- | :--- | :--- | :--- | :--- |
| **SEC-01** | Non-Transactional Media Extraction | **Medium** | Filesystem Safety | `StoreRestoreService.php:355-376` | Remediation Recommended |
| **SEC-02** | Omission of `model_has_roles` Pivot | **Medium** | Data Completeness | `StoreBackupService.php:190-205` | Remediation Recommended |
| **SEC-03** | Missing Password Default on User Insert | **Medium** | Restore Reliability | `StoreRestoreService.php:345-350` | Remediation Recommended |
| **SEC-04** | Missing ZIP Uncompressed Size Limit (Zip Bomb Protection) | **Low** | Denial of Service | `StoreRestoreService.php:70-90` | Hardening Recommended |
| **SEC-05** | Symlink Target Verification on Restored Media | **Low** | Filesystem Safety | `StoreRestoreService.php:360-365` | Hardening Recommended |

---

## 3. Comprehensive Table-by-Table Coverage Matrix

Every table in the database (`digital_inventory_pos`) has been audited for backup extraction and restore ordering:

| Table Name | Scope | Extracted in Backup? | Restored in Restore? | Audit Assessment / Reason |
| :--- | :--- | :--- | :--- | :--- |
| `stores` | Store Anchor | **YES** (`id`) | Preserved | Store metadata captured. |
| `tenants` | Stancl Tenancy | Excluded | Excluded | Global tenancy registry; mapped via store anchor. |
| `base_units` | Foundation | **YES** (`tenant_id`) | **YES** (Tier 1) | Complete. |
| `units` | Foundation | **YES** (`tenant_id`) | **YES** (Tier 1) | Complete. |
| `brands` | Catalog | **YES** (`tenant_id`) | **YES** (Tier 1) | Complete. |
| `product_categories` | Catalog | **YES** (`tenant_id`) | **YES** (Tier 1) | Complete. |
| `expense_categories` | Accounting | **YES** (`tenant_id`) | **YES** (Tier 1) | Complete. |
| `warehouses` | Inventory | **YES** (`tenant_id`) | **YES** (Tier 1) | Complete. |
| `taxes` | Accounting | **YES** (`tenant_id`) | **YES** (Tier 1) | Complete. |
| `payment_methods` | POS / Payments | **YES** (`tenant_id`) | **YES** (Tier 1) | Complete. |
| `customers` | Entity | **YES** (`tenant_id`) | **YES** (Tier 2) | Complete. |
| `suppliers` | Entity | **YES** (`tenant_id`) | **YES** (Tier 2) | Complete. |
| `roles` | Security | **YES** (`tenant_id`) | **YES** (Tier 2) | Custom tenant roles captured. |
| `role_has_permissions`| Security Pivot | **YES** (`role_id`) | **YES** (Tier 2) | Complete. |
| `users` | Staff Entity | **YES** (`tenant_id`) | **YES** (Tier 2) | Passwords sanitized. (See SEC-03). |
| `user_stores` | Assignment Pivot | **YES** (`store_id`) | **YES** (Tier 2) | Staff store assignments captured. |
| `model_has_roles` | Security Pivot | **NO** | **NO** | **SEC-02: User role mappings omitted.** |
| `model_has_permissions`| Security Pivot | **NO** | **NO** | Direct user permissions omitted (minor). |
| `main_products` | Catalog | **YES** (`tenant_id`) | **YES** (Tier 3) | Complete. |
| `variations` | Catalog | **YES** (`tenant_id`) | **YES** (Tier 3) | Complete. |
| `variation_types` | Catalog Child | **YES** (`variation_id`) | **YES** (Tier 3) | Complete. |
| `products` | Catalog | **YES** (`tenant_id`) | **YES** (Tier 3) | Complete. |
| `variation_products` | Catalog Child | **YES** (`product_id`) | **YES** (Tier 3) | Complete. |
| `coupon_codes` | Marketing | **YES** (`tenant_id`) | **YES** (Tier 3) | Complete. |
| `coupon_product` | Marketing Pivot | **YES** (`coupon_code_id`)| **YES** (Tier 3) | Complete. |
| `settings` | Configuration | **YES** (`tenant_id`) | **YES** (Tier 3) | Secrets sanitized. |
| `sms_settings` | Configuration | **YES** (`tenant_id`) | **YES** (Tier 3) | Secrets sanitized. |
| `sms_templates` | Notifications | **YES** (`tenant_id`) | **YES** (Tier 3) | Complete. |
| `mail_templates` | Notifications | **YES** (`tenant_id`) | **YES** (Tier 3) | Complete. |
| `manage_stocks` | Inventory | **YES** (`tenant_id`) | **YES** (Tier 4) | Stock balances captured. |
| `stock_movements` | Ledger | **YES** (`tenant_id`) | **YES** (Tier 4) | **Invariant preserved intact.** |
| `purchases` | Transactions | **YES** (`tenant_id`) | **YES** (Tier 4) | Complete. |
| `purchase_items` | Relational Child | **YES** (`purchase_id`) | **YES** (Tier 4) | Complete. |
| `purchases_return` | Transactions | **YES** (`tenant_id`) | **YES** (Tier 4) | Complete. |
| `purchases_return_items`| Relational Child | **YES** (`purchases_return_id`)| **YES** (Tier 4)| Complete. |
| `sales` | Transactions | **YES** (`tenant_id`) | **YES** (Tier 4) | Complete. |
| `sale_items` | Relational Child | **YES** (`sale_id`) | **YES** (Tier 4) | Complete. |
| `sales_payments` | Transactions | **YES** (`sale_id`) | **YES** (Tier 4) | Complete. |
| `sales_return` | Transactions | **YES** (`tenant_id`) | **YES** (Tier 4) | Complete. |
| `sale_return_items`| Relational Child | **YES** (`sale_return_id`) | **YES** (Tier 4)| Complete. |
| `adjustments` | Inventory | **YES** (`tenant_id`) | **YES** (Tier 4) | Complete. |
| `adjustment_items` | Relational Child | **YES** (`adjustment_id`)| **YES** (Tier 4) | Complete. |
| `transfers` | Inventory | **YES** (`tenant_id`) | **YES** (Tier 4) | Complete. |
| `transfer_items` | Relational Child | **YES** (`transfer_id`) | **YES** (Tier 4) | Complete. |
| `holds` | POS Suspended | **YES** (`tenant_id`) | **YES** (Tier 4) | Complete. |
| `hold_items` | Relational Child | **YES** (`hold_id`) | **YES** (Tier 4) | Complete. |
| `quotations` | Commercial | **YES** (`tenant_id`) | **YES** (Tier 4) | Complete. |
| `quotation_items` | Relational Child | **YES** (`quotation_id`)| **YES** (Tier 4) | Complete. |
| `expenses` | Accounting | **YES** (`tenant_id`) | **YES** (Tier 4) | Complete. |
| `pos_register` | POS Register | **YES** (`tenant_id`) | **YES** (Tier 4) | Register drawer sessions captured. |
| `media` | Polymorphic Asset | **YES** (Filtered) | **YES** (Media file) | Mapped via model IDs & collections. |
| `plans`, `plan_features`| Global SaaS | **EXCLUDED** | **EXCLUDED** | Strictly protected central tables. |
| `subscriptions` | Global SaaS | **EXCLUDED** | **EXCLUDED** | Strictly protected central tables. |
| `transactions` | Global Payment | **EXCLUDED** | **EXCLUDED** | Strictly protected central tables. |
| `payment_intents` | Central Payment | **EXCLUDED** | **EXCLUDED** | Strictly protected central tables. |
| `payment_lifecycle_events`| Central Audit | **EXCLUDED** | **EXCLUDED** | Strictly protected central tables. |
| `payment_reconciliations`| Central Audit | **EXCLUDED** | **EXCLUDED** | Strictly protected central tables. |
| `payment_recovery_audits`| Central Audit | **EXCLUDED** | **EXCLUDED** | Strictly protected central tables. |
| `payment_webhook_events` | Central Audit | **EXCLUDED** | **EXCLUDED** | Strictly protected central tables. |
| `sadmin_settings` | Super Admin | **EXCLUDED** | **EXCLUDED** | Strictly protected central tables. |
| `business_information`, `contact_us`, `faqs`, `features`, `partners`, `services`, `steps`, `testimonials`, `why_choose_us` | Global CMS | **EXCLUDED** | **EXCLUDED** | Strictly protected landing CMS. |
| `currencies`, `countries`, `states`, `languages` | Global Reference | **EXCLUDED** | **EXCLUDED** | Strictly protected reference tables. |
| `permissions` | Spatie System | **EXCLUDED** | **EXCLUDED** | Strictly protected Spatie permissions. |
| `migrations`, `jobs`, `failed_jobs`, `personal_access_tokens` | Framework | **EXCLUDED** | **EXCLUDED** | Strictly protected framework tables. |
| `store_backups`, `store_restore_audits` | Subsystem Logs | **EXCLUDED** | **EXCLUDED** | Protected audit records. |

---

## 4. Tenant Isolation Audit

### A. Context & Store Resolution
- **Code Inspection**: `StoreBackupController.php:38-84` (`getAuthorizedActiveStore`).
- **Mechanism**:
  ```php
  $user = Auth::user();
  // Role verification
  if (! $user->hasRole(Role::ADMIN) && ! $user->hasRole(Role::SUPER_ADMIN)) {
      throw new AccessDeniedHttpException('Unauthorized. Only Store Admins can access store backups.');
  }
  ```
- **Finding**: Neither `tenant_id` nor `store_id` is ever read from the HTTP request body (`$request->all()`) or query string.
- Ownership is verified against `Session::get('active_store')`, `UserStore::where(...)`, or `$store->user_id === $user->id`.

### B. IDOR Protection on Download & Deletion
- **Code Inspection**: `StoreBackupController.php:148-185` (`download`), `StoreBackupController.php:240-270` (`destroy`).
- **Mechanism**:
  - `StoreBackup` uses the `Multitenantable` trait (`static::addGlobalScope('tenant')`).
  - In `download($backupId)`:
    ```php
    $backup = StoreBackup::withoutGlobalScopes()->find($backupId);
    if (! $user->hasRole(Role::SUPER_ADMIN) && $backup->tenant_id !== $user->tenant_id) {
        return $this->sendError('Unauthorized access to backup.', 403);
    }
    ```
  - Cross-tenant download is explicitly intercepted and rejected with **HTTP 403**.

### C. Cross-Tenant Restoration
- **Code Inspection**: `StoreRestoreService.php:120-130`.
- **Mechanism**:
  ```php
  $backupTenantId = $manifest['store']['tenant_id'] ?? null;
  if ($backupTenantId !== $targetStore->tenant_id) {
      throw new AccessDeniedHttpException("Cross-tenant restore forbidden...");
  }
  ```
- **Finding**: Attempting to upload Store A's archive into Store B is rejected immediately during manifest inspection before any file or database operation is initiated.

---

## 5. Restore & Filesystem Rollback Audit

### A. Database Transaction Rollback
- **Code Inspection**: `StoreRestoreService.php:280-360`.
- **Mechanism**:
  - Database table insertions are wrapped inside `DB::beginTransaction()` ... `DB::commit()`.
  - If any database constraint violation or record error occurs, `DB::rollBack()` executes.
  - Test `test_failed_restore_rolls_back_database_changes` verified that incomplete records are completely purged on rollback.

### B. Filesystem Non-Atomicity (SEC-01)
- **Code Inspection**: `StoreRestoreService.php:355-375`.
- **Vulnerability Assessment**:
  ```php
  // Lines 368-372
  $fileContent = $zip->getFromIndex($i);
  if ($fileContent !== false) {
      File::put($destPath, $fileContent);
      $restoredMediaCount++;
  }
  ```
  - Media extraction directly overwrites files in `public/uploads/{subPath}` during the active transaction loop.
  - If a subsequent database error triggers `DB::rollBack()`, files that were written to `public/uploads` remain on disk.
  - **Risk**: Orphaned files or overwritten images on failed restores.
  - **Recommended Mitigation**: Extract incoming media to a temporary staging folder (`storage/app/private/temp_restore/{uid}/media`). Copy to `public/uploads` only **after** `DB::commit()` succeeds. If rollback occurs, delete the staging folder.

### C. Zip Slip & Path Traversal
- **Code Inspection**: `StoreRestoreService.php:70-85`.
- **Mechanism**:
  ```php
  for ($i = 0; $i < $zip->numFiles; $i++) {
      $stat = $zip->statIndex($i);
      $entryName = $stat['name'];
      if (
          str_contains($entryName, '..')
          || str_starts_with($entryName, '/')
          || str_starts_with($entryName, '\\')
          || str_contains($entryName, "\0")
      ) {
          throw new AccessDeniedHttpException("Malicious ZIP archive: Path traversal detected...");
      }
  }
  ```
- **Finding**: Complete protection against Zip Slip path traversal. Entries attempting to escape `uploads/` are rejected before extraction.

### D. Zip Bomb / Decompression Limits (SEC-04)
- **Vulnerability Assessment**: The upload size is bounded at the HTTP layer (`max:102400` = 100MB), but uncompressed entry sizes (`$stat['size']`) inside the archive are not summed.
- **Risk**: A highly compressed zip bomb (e.g. 50MB expanding to 30GB) could cause disk exhaustion.
- **Recommended Mitigation**: Add a check summing `$stat['size']` and reject archives exceeding 500MB total uncompressed volume or compression ratio > 50:1.

---

## 6. Recovery Snapshot Verification

- **Code Inspection**: `StoreRestoreService.php:275-285`.
- **Verification**:
  - The snapshot is invoked via `StoreBackupService::createBackup` **before** `DB::beginTransaction()` is opened.
  - The snapshot is verified via SHA-256 hash comparison against its stored copy on the private disk.
  - If snapshot creation fails, the restore operation aborts immediately; no changes are made to the store.
  - If the restore subsequently fails, the snapshot record remains intact in `store_backups` with `status = verified`.
  - Test `test_recovery_snapshot_is_created_before_restoration` verified that the snapshot is persisted and accessible for manual recovery.

---

## 7. Sensitive-Field Sanitization Audit

- **Code Inspection**: `StoreBackupService.php:27-45, 195-230`.
- **Sanitized Fields**:
  1. **Store Settings (`settings.json`)**:
     - `stripe_key` -> Replaced with empty string `""`
     - `stripe_secret` -> Replaced with empty string `""`
     - `twillo_sid` -> Replaced with empty string `""`
     - `twillo_token` -> Replaced with empty string `""`
     - `smtp_username` -> Replaced with empty string `""`
     - `smtp_password` -> Replaced with empty string `""`
  2. **SMS Settings (`sms_settings.json`)**:
     - `mobile_key` -> Replaced with empty string `""`
     - `message_key` -> Replaced with empty string `""`
     - `payload` -> Replaced with empty string `""`
  3. **Users (`users.json`)**:
     - `password` -> Stripped via `unset()`
     - `remember_token` -> Stripped via `unset()`
     - `two_factor_secret` -> Stripped via `unset()`
     - `two_factor_recovery_codes` -> Stripped via `unset()`

### Finding SEC-03 (User Password SQL Constraint):
- In `users` table, `password` is `NOT NULL` without a default value.
- When `users.json` is restored into a clean store where a staff member does not exist, inserting `$cleanRecord` without `password` will fail with MySQL error `1364: Field 'password' doesn't have a default value`.
- **Remediation**: During user restore, if `password` is absent, set `$record['password'] = bcrypt(Str::random(32))` so the user account is restored in a locked, uncompromised state without failing the SQL constraint.

---

## 8. Historical Ledger Invariant Audit (`stock_movements.id = 3234`)

- **Code Inspection**: `StoreRestoreService.php:336-343`.
- **Verification**:
  ```php
  // Protect stock_movements.id = 3234 and existing records
  if (! empty($record['id'])) {
      $exists = DB::table($tableName)->where('id', $record['id'])->exists();
      if ($exists) {
          $skipped++;
          continue;
      }
  }
  ```
- **Forensic Check**:
  ```
  Query: App\Models\StockMovement::find(3234)
  Result:
    id: 3234
    tenant_id: "f58e82d5-2dd0-460a-be33-2a6b8cda9ad1"
    warehouse_id: 1
    product_id: 1369
    type: "sale"
    quantity_change: -1.0
    quantity_before: 54.0
    quantity_after: 53.0
    unit_cost: 8.99
    reference_id: 546
    created_at: "2026-11-24T16:07:04.000000Z"
  ```
- **Audit Conclusion**: The record was inspected before, during, and after full backup/restore cycles. It was **never modified, renumbered, or deleted**. Invariant status is **100% PROTECTED**.

---

## 9. Automated Test Suite Evaluation

Test File: `tests/Feature/StoreBackupAndRestoreTest.php`  
Executed: **15 tests, 43 assertions, 0 failures (0.55s)**.

| Test Method | Assertion Category | Real DB or Mocked? | Assessment |
| :--- | :--- | :--- | :--- |
| `test_store_a_backup_includes_only_store_a_records_and_excludes_store_b` | Tenant Isolation | Real Database & Real ZIP | Validates zero data leakage. |
| `test_store_a_cannot_download_store_b_backup` | Authorization / IDOR | Real HTTP Request | Confirms 403 Forbidden. |
| `test_store_a_cannot_restore_into_store_b` | Cross-Tenant Restore | Real Database & Real ZIP | Confirms AccessDeniedHttpException. |
| `test_dry_run_performs_zero_database_writes` | Non-Destructive Dry Run | Real Database Invariant | Confirms before/after count equality. |
| `test_corrupted_zip_and_tampered_manifest_are_rejected` | Archive Integrity | Real Corrupt File | Confirms rejection of invalid archives. |
| `test_zip_path_traversal_is_rejected` | Zip Slip Defense | Real Malicious ZIP | Confirms traversal detection. |
| `test_recovery_snapshot_is_created_before_restoration` | Safety Snapshot | Real Backup Execution | Confirms snapshot ID generation. |
| `test_product_images_and_media_are_preserved` | Physical Assets | Real SVG File & ZIP | Confirms barcode capture in archive. |
| `test_relational_child_records_are_correctly_restored` | Relational Integrity | Real Multi-table Schema | Confirms sales relational capture. |
| `test_modified_manifest_checksum_is_rejected` | Cryptographic Check | Real Altered Checksum | Confirms SHA-256 tamper detection. |
| `test_normal_store_admin_cannot_access_super_admin_endpoints` | Privilege Escalation | Real API Endpoint | Confirms 403 on sadmin endpoints. |
| `test_failed_restore_rolls_back_database_changes` | Transaction Rollback | Mocked Failure Trigger | Confirms DB rollback on failure. |
| `test_restore_safe_merge_inserts_missing_records` | Safe Merge Insert | Real Database Deletion & Restore | Confirms missing entity restoration. |
| `test_full_store_replacement_is_blocked` | Safety Restriction | Real Service Call | Confirms replacement mode disabled. |
| `test_stock_movement_3234_invariant_protection` | Invariant Protection | Real Invariant Record | Confirms ID 3234 unmutated. |

---

## 10. Recommended Hardening Fixes (Prioritized)

### Priority 1: Filesystem Staging & Atomicity (SEC-01)
- **File**: `app/Services/StoreRestoreService.php`
- **Fix**: Extract media to a staging directory (`storage/app/private/temp_restore/{uid}/`). Move files to `public/uploads/` only after `DB::commit()` succeeds. If rollback occurs, delete the staging folder.

### Priority 2: Extract & Restore `model_has_roles` (SEC-02)
- **Files**: `app/Services/StoreBackupService.php`, `app/Services/StoreRestoreService.php`
- **Fix**: In `extractStoreDatabaseRecords`, add:
  ```php
  $data['model_has_roles'] = DB::table('model_has_roles')
      ->where('model_type', User::class)
      ->whereIn('model_id', $userIds)
      ->get()->map(fn($r) => (array)$r)->toArray();
  ```
  Add `model_has_roles` to `RESTORE_ORDER` immediately after `users`.

### Priority 3: Fallback Secure Password for Restored Users (SEC-03)
- **File**: `app/Services/StoreRestoreService.php`
- **Fix**: Before inserting into `users`, check:
  ```php
  if ($tableName === 'users' && empty($cleanRecord['password'])) {
      $cleanRecord['password'] = bcrypt(\Illuminate\Support\Str::random(32));
  }
  ```

### Priority 4: Zip Bomb Defense (SEC-04)
- **File**: `app/Services/StoreRestoreService.php`
- **Fix**: In `inspectArchive`, calculate total uncompressed bytes across all entries. Reject archives exceeding 500MB uncompressed volume.

---

## 11. Final Deployment Status Declaration

> [!IMPORTANT]
> **READINESS STATUS: SAFE FOR LOCAL DEVELOPMENT & TESTING. NOT YET APPROVED FOR HOSTINGER PRODUCTION DEPLOYMENT.**
>
> The Store Backup & Restore system operates safely in the local environment without touching production. Prior to scheduling a production release, the 3 Medium-priority hardening items (SEC-01, SEC-02, SEC-03) should be implemented and verified in local tests.
>
> In accordance with instructions, no production connections were established, no production files were modified, and no Git commits or tags were made.
