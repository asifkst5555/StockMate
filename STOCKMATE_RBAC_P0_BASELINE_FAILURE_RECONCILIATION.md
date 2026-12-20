# STOCKMATE — P0 BASELINE FAILURE & COMMAND RECONCILIATION

**Project:** `/Users/macminim4/Projects/StockMate_Final`  
**Branch:** `fix/profit-calculation-and-user-role`  
**Baseline HEAD:** `69d79b7d579c14450138bf62db176d45f99558bf`

---

## 1. Purpose

Investigate the two MySQL suite failures (`ProfileImageUploadTest.php` and `ProductDynamicFormFieldTest.php`) and the two non-zero chained MySQL commands from residual P0 verification, compare baseline `HEAD` against the current working tree without modifying unrelated implementation, and verify whether any P0 RBAC change caused a regression.

---

## 2. Investigation of Failing MySQL Suites

### 2.1 `tests/Feature/ProfileImageUploadTest.php`

- **Failing Test:** `test_user_can_upload_replace_and_fetch_profile_image_safely` ([ProfileImageUploadTest.php](file:///Users/macminim4/Projects/StockMate_Final/tests/Feature/ProfileImageUploadTest.php#L67))
- **Exact Failing Assertion:**
  ```
  Failed asserting that '01ma9qv72e5tge68qzg3gx3jqk.webp' starts with "avatar_658_".
  ```
  (`line 67`: `$this->assertStringStartsWith('avatar_' . $this->testUser->id . '_', $firstMedia->file_name);`, executed BEFORE line 73 `GET /api/edit-profile`; the other `3` tests in `ProfileImageUploadTest` passed).
- **Root Cause & Baseline `HEAD` Comparison:**
  - Commit `b4cea99` (`2026-11-24`) originally created `ProfileImageUploadTest.php` alongside inline naming `'avatar_' . $user->id . '_' . Str::uuid()` in `UserRepository::updateUserProfile()`.
  - Commit `afe1302` (`2026-12-06`, **an ancestor of baseline `HEAD 69d79b7d`**) refactored `UserRepository::updateUserProfile()` to delegate to [ImageProcessingService::attachToMediaCollection()](file:///Users/macminim4/Projects/StockMate_Final/app/Services/Media/ImageProcessingService.php#L140-L185), which converts uploads to WebP using ULID filenames (`$processed->randomFileName` -> `'01...webp'`), without updating `tests/Feature/ProfileImageUploadTest.php:67` (`HEAD:tests/Feature/ProfileImageUploadTest.php:67` still asserts `'avatar_'`).
  - `git diff HEAD -- app/Services/Media/ tests/Feature/ProfileImageUploadTest.php` is **empty**. In [UserRepository.php](file:///Users/macminim4/Projects/StockMate_Final/app/Repositories/UserRepository.php#L219-L250), P0 modified ONLY `storeUser()` and `updateUser()` (role assignment & audit), leaving `updateUserProfile()` identical to `HEAD`.
- **Conclusion:** **Verified pre-existing defect already present in baseline `HEAD 69d79b7d`.** Zero relation to P0 RBAC or `GET /api/edit-profile` middleware (`active_role` was verified passing across `FinalSecurityHardeningTest` `5/5` and `P0RbacSecurityTest` `6/6`). Left untouched per strict preservation rules.

---

### 2.2 `tests/Feature/ProductDynamicFormFieldTest.php`

- **Failing Tests:**
  1. `test_default_product_configuration_has_all_protected_and_configurable_fields` ([ProductDynamicFormFieldTest.php](file:///Users/macminim4/Projects/StockMate_Final/tests/Feature/ProductDynamicFormFieldTest.php#L161))
  2. `test_protected_cost_and_price_cannot_be_hidden_or_optional` ([ProductDynamicFormFieldTest.php](file:///Users/macminim4/Projects/StockMate_Final/tests/Feature/ProductDynamicFormFieldTest.php#L294))
  *(The remaining `13 / 15` tests in the suite passed.)*
- **Exact Failing Assertions:**
  ```
  Field product_cost should be protected
  Failed asserting that false is true.

  Protected cost must remain visible
  Failed asserting that false is true.
  ```
- **Root Cause & Baseline `HEAD` Comparison:**
  - `git show afe1302 -- app/Services/DynamicForm/DynamicFormFieldRegistry.php` and `git show HEAD:app/Services/DynamicForm/DynamicFormFieldRegistry.php` confirm that `product_cost` (`lines 183-191`) and `product_price` (`lines 192-200`) already set `'is_protected' => false` at baseline `HEAD` (`69d79b7d`).
  - Commit `8b41390` (also an ancestor of `HEAD 69d79b7d`) added `ProductDynamicFormFieldTest.php` asserting `'is_protected' => true` at lines 161 and 294.
  - `git diff HEAD -- app/Services/DynamicForm/ tests/Feature/ProductDynamicFormFieldTest.php` is **empty** (zero P0 or workspace edits).
  - Companion suites `DynamicFormFieldSystemTest` (`15/15`) and `SupplierDynamicFormFieldTest` (`15/15`) passed `100%`, and `P0RbacSecurityTest::test_residual_form_field_config_and_edit_profile_endpoints_enforced` passed `100%`.
- **Conclusion:** **Verified pre-existing defect already present in baseline `HEAD 69d79b7d`.** Zero relation to P0 RBAC or `GET /api/form-field-settings/config` route hardening. Left untouched per strict preservation rules.

---

## 3. Exact Failed Chained MySQL Commands Retrieved

### 3.1 Command 1 (`task-659`)

- **Command:**
  `DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=3306 DB_DATABASE=digital_inventory_pos_testing ./vendor/bin/phpunit tests/Feature/P0RbacSecurityTest.php && DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=3306 DB_DATABASE=digital_inventory_pos_testing ./vendor/bin/phpunit tests/Feature/UserManagementSecurityTest.php && DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=3306 DB_DATABASE=digital_inventory_pos_testing ./vendor/bin/phpunit tests/Feature/UserRoleAndLoginRegressionTest.php && DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=3306 DB_DATABASE=digital_inventory_pos_testing ./vendor/bin/phpunit tests/Feature/FinalSecurityHardeningTest.php && DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=3306 DB_DATABASE=digital_inventory_pos_testing ./vendor/bin/phpunit tests/Feature/ProfileImageUploadTest.php && DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=3306 DB_DATABASE=digital_inventory_pos_testing ./vendor/bin/phpunit tests/Feature/PosAllCategoriesPaginationTest.php`
- **Exit Code:** `1` (duration `19s`)
- **Stdout / Failure Excerpt:**
  - `P0RbacSecurityTest`: `OK (6 tests, 206 assertions)`
  - `UserManagementSecurityTest`: `OK (8 tests, 61 assertions)`
  - `UserRoleAndLoginRegressionTest`: `OK (3 tests, 48 assertions)`
  - `FinalSecurityHardeningTest`: `OK (5 tests, 46 assertions)`
  - `ProfileImageUploadTest`: `F... 4 / 4 (100%)` -> `Tests: 4, Assertions: 18, Failures: 1.` (`line 67`: `'01ma9ptpf1eqhh17g7wdb7fay5.webp' starts with "avatar_359_"`)
  - `PosAllCategoriesPaginationTest`: did not execute in `task-659` due to `&&` short-circuit.
- **P0 Verification Impact:** None on RBAC correctness; `PosAllCategoriesPaginationTest` was re-executed in subsequent MySQL runs and passed (`1/1`, `23` assertions).

### 3.2 Command 2 (Chained Dynamic Form Run)

- **Command:**
  `DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=3306 DB_DATABASE=digital_inventory_pos_testing ./vendor/bin/phpunit tests/Feature/PosAllCategoriesPaginationTest.php && DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=3306 DB_DATABASE=digital_inventory_pos_testing ./vendor/bin/phpunit tests/Feature/DynamicFormFieldSystemTest.php && DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=3306 DB_DATABASE=digital_inventory_pos_testing ./vendor/bin/phpunit tests/Feature/ProductDynamicFormFieldTest.php && DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=3306 DB_DATABASE=digital_inventory_pos_testing ./vendor/bin/phpunit tests/Feature/SupplierDynamicFormFieldTest.php`
- **Exit Code:** `1`
- **Stdout / Failure Excerpt:**
  - `PosAllCategoriesPaginationTest`: `OK (1 test, 23 assertions)`
  - `DynamicFormFieldSystemTest`: `OK (15 tests, 62 assertions)`
  - `ProductDynamicFormFieldTest`: `F.......F...... 15 / 15 (100%)` -> `Tests: 15, Assertions: 54, Failures: 2.` (`lines 161 & 294`: `Field product_cost should be protected` / `Protected cost must remain visible`)
  - `SupplierDynamicFormFieldTest`: did not execute in this chain due to `&&` short-circuit.
- **P0 Verification Impact:** None on RBAC correctness; `SupplierDynamicFormFieldTest` was immediately executed standalone and passed (`15/15`, `54` assertions).
