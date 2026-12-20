# STOCKMATE — V6 ORIGINAL IMPORT SCRIPT & SYNTHETIC TEST RESULTS (`T1–T18`)

**Project:** `/Users/macminim4/Projects/StockMate_Final`  
**Branch:** `fix/profit-calculation-and-user-role`  
**Baseline HEAD:** `69d79b7d579c14450138bf62db176d45f99558bf`  
**Tested Plan:** [STOCKMATE_RBAC_MINIMIZED_AUDIT_EXECUTION_PLAN_V6.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_RBAC_MINIMIZED_AUDIT_EXECUTION_PLAN_V6.md) *(fixed `04_local_docker_import.sh` readiness race directly inside V6 without creating V7; V2–V5 preserved unchanged)*  
**Test Environment:** Isolated scratch workspace outside repo & `/tmp`, real macOS `FileVault is On.`, real `OpenSSL 4.1.0`, real `/usr/bin/python3`, real Docker `29.9.3` (`mariadb:12.3` `--network none --tmpfs`), synthetic `mock_bin/ssh` operating inside scratch only (**zero** Hostinger SSH, **zero** production DB access, **zero** `.env` reads).

---

## 1. Original V6 `04_local_docker_import.sh` Fix & Verbatim Verification

- **Prior Blocker (`04_VERBATIM_PROBE: FAIL`):** Cold `mariadb:12.3` `--tmpfs` container briefly serves `SELECT 1` on its temporary entrypoint init socket before creating `rbac_sanitize_stage` and restarting into the permanent daemon (`ERROR 1049: Unknown database 'rbac_sanitize_stage'`).
- **Fix Applied Directly to [STOCKMATE_RBAC_MINIMIZED_AUDIT_EXECUTION_PLAN_V6.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_RBAC_MINIMIZED_AUDIT_EXECUTION_PLAN_V6.md#L696-L710):**
  - Replaced polling loop with `set -o pipefail`-safe `case "$LOGS"` checking `"MariaDB init process done"`, AND verified `SELECT DATABASE()` against target `rbac_sanitize_stage` returns `rbac_sanitize_stage`, followed by `SELECT 1` on `rbac_sanitize_stage`, failing closed (`test "$READY" = "1"`) if 60s expires.
- **Verbatim End-to-End Result (Zero Harness Patching):**
  - **`04_VERBATIM_ORIGINAL_SCRIPT`: `PASS`** — *Verbatim V6 `04_local_docker_import.sh` extracted directly from [STOCKMATE_RBAC_MINIMIZED_AUDIT_EXECUTION_PLAN_V6.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_RBAC_MINIMIZED_AUDIT_EXECUTION_PLAN_V6.md) succeeded cleanly on cold `mariadb:12.3` `--tmpfs`.*

---

## 2. Full Synthetic Matrix (`01–07` & `T1–T18`)

| Control / Test ID | Description | Result | Observed Evidence |
|---|---|---|---|
| **`04_VERBATIM_ORIGINAL_SCRIPT`** | Verbatim V6 `04_local_docker_import.sh` on cold `mariadb:12.3` `--tmpfs` | **`PASS`** | Zero harness patch; passed init completion & `rbac_sanitize_stage` query gate cleanly. |
| **`HAPPY_01_TO_07`** | End-to-end `01`..`07` with real FileVault + Docker `mariadb:12.3` | **`PASS`** | Validated 32-byte `master.key`, HKDF-SHA256, 16B explicit IV, `export_sealed` promotion, single-FD MAC auth, Docker `tmpfs` import, complete column scrub (`audit_user_1@sanitized.local`), SQL validation, least-privilege upload check, and clean teardown preserving pre-existing fixed `.my_rbac_ro.cnf`. |
| **`T1_version_format`** | Altered `version` (`true`) | **`PASS`** | Aborted `rc=1`: `ValueError: ABORT: invalid fixed envelope parameter: version`. |
| **`T2_cipher`** | Altered `cipher` (`"AES-128-ECB"`) | **`PASS`** | Aborted `rc=1`: `ValueError: ABORT: invalid fixed envelope parameter: cipher`. |
| **`T3_kdf_params`** | Altered `kdf_openssl_iter` (`1000`) | **`PASS`** | Aborted `rc=1`: `ValueError: ABORT: invalid fixed envelope parameter: kdf_openssl_iter`. |
| **`T4_export_salt`** | Flipped 1 hex char in `export_salt_hex` | **`PASS`** | Aborted `rc=1`: `ValueError: ABORT: HMAC-SHA256 authentication failed`. |
| **`T5_iv`** | Flipped 1 hex char in `iv_hex` | **`PASS`** | Aborted `rc=1`: `ValueError: ABORT: HMAC-SHA256 authentication failed`. |
| **`T6_length`** | Altered `ciphertext_bytes` (`+16`) | **`PASS`** | Aborted `rc=1`: `ValueError: ABORT: ciphertext file size mismatch`. |
| **`T7_ciphertext_bitflip`** | Bitflip at offset `0` in `.enc` | **`PASS`** | Aborted `rc=1`: `ValueError: ABORT: HMAC-SHA256 authentication failed`. |
| **`T8_truncation`** | Truncated last `16` bytes of `.enc` | **`PASS`** | Aborted `rc=1`: `ValueError: ABORT: ciphertext file size mismatch`. |
| **`T9_appended_bytes`** | Appended `16` zero bytes to `.enc` | **`PASS`** | Aborted `rc=1`: `ValueError: ABORT: ciphertext file size mismatch`. |
| **`T10_interrupted_export`** | Upstream remote dump error (`rc=2`) | **`PASS`** | `02` aborted `rc=1`; `export_sealed` absent & `.tmp` cleaned. |
| **`T11_cleanup_ownership`** | Mismatched `sha256`/inode & fixed `.my_rbac_ro.cnf` | **`PASS`** | Refused both (`rc=1`, `rc=1`); files preserved untouched. |
| **`T12_filevault_fail_closed`** | Mocked `FileVault is Off.` and missing `fdesetup` | **`PASS`** | Aborted `rc=1`, `rc=1`; `$STAGE_DIR` not created. |
| **`T13_unknown_column`** | Added `users.extra_secret` in live staging DB | **`PASS`** | `05` aborted `rc=1` before sanitization and before dump. |
| **`T14_unsanitized_residue`** | Unsanitized `email='leak@example.test'` check | **`PASS`** | Non-zero residue count detected (`= 1`). |
| **`T15_excessive_upload_grants`** | `u776743488_pos` grant, `*.* ALL`, `WITH GRANT OPTION` | **`PASS`** | All 3 excessive grant profiles rejected (`rc!=0`) before upload. |
| **`T16_unexpected_table_and_ddl`** | Swapped `migrations`->`personal_access_tokens` & `/*!50003 CREATE TRIGGER */` | **`PASS`** | `validate_sanitized_dump()` rejected both (`REJECTED_SWAP`, `REJECTED_COND`). |
| **`T17_master_key_len`** | `31`-byte and `33`-byte `master.key` | **`PASS`** | Rejected both (`rc=1`, `rc=1`). |
| **`T18_tmpfs_and_upload_interrupt`** | `5 GiB` stream exceeding `tmpfs` cap; dropped upload; partial DB (`table_cnt=4`) retry | **`PASS`** | Over-capacity `tmpfs` aborted (`rc=1`); dropped upload failed (`rc=255`); partial DB retry blocked (`rc=1`). |

**Cleanliness Confirmed:** Zero temporary Docker containers or scratch run directories remain. Synthetic tests prove V6 tooling mechanics only; live production database remains uninspected and unverified.
