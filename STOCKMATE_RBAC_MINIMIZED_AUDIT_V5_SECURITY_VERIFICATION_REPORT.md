# STOCKMATE — V5 CRYPTOGRAPHIC & PIPELINE SECURITY VERIFICATION REPORT

**Project:** `/Users/macminim4/Projects/StockMate_Final`  
**Branch:** `fix/profit-calculation-and-user-role`  
**Baseline HEAD:** `69d79b7d579c14450138bf62db176d45f99558bf`  
**Verified Plan:** [STOCKMATE_RBAC_MINIMIZED_AUDIT_EXECUTION_PLAN_V5.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_RBAC_MINIMIZED_AUDIT_EXECUTION_PLAN_V5.md)  
**Prior Revisions Preserved Untouched:** `V2`, `V3`, `V4` (`STOCKMATE_RBAC_MINIMIZED_AUDIT_EXECUTION_PLAN_V2..V4.md`)  
**Verification Method:** Static cryptographic, shell-pipeline, TOCTOU, and data-protection inspection (`ZERO` scripts executed per strict preparation-only constraint)  
**Verification Date:** `2026-12-20`

---

## 1. Correction-by-Correction Verification Scorecard (`Requirements 1–10`)

| # | Required V5 Correction | Verdict | Verification Evidence in V5 |
|---|---|---|---|
| **1** | Canonical authenticated envelope (`version`, `format`, `cipher`, `compression`, KDF IDs/params, `export_salt`, explicit `IV`, `ciphertext_bytes`, `ciphertext`) | **`PASS`** | Defined in `FIXED_ENVELOPE`, `CANONICAL_HEADER_SPEC`, and `canonical_aad_bytes()` ([V5 §2.2, §3](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_RBAC_MINIMIZED_AUDIT_EXECUTION_PLAN_V5.md#L33-L177)): exact deterministic canonical JSON (`sort_keys=True, separators=(",", ":")`), length-framed (`>I`) + 64-bit `ciphertext_bytes` (`>Q`), bound with ciphertext bytes. |
| **2** | Authenticate complete canonical envelope with `HMAC-SHA256` & independent `K_mac` | **`PASS`** | `hkdf_derive()` derives `K_mac` (`...hmacsha256-mac\x01`) independently of `K_enc` (`...aes256cbc-enc\x01`); `02_export_and_seal.sh` feeds `canonical_aad_bytes(manifest)` followed by all ciphertext bytes into `hmac.new(k_mac, ..., hashlib.sha256)`. |
| **3** | Validate every manifest field, encoding, length, salt size, IV size & MAC format before decryption | **`PASS`** | `validate_manifest()` ([V5 §3](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_RBAC_MINIMIZED_AUDIT_EXECUTION_PLAN_V5.md#L139-L157)) enforces exact key-set match (`EXPECTED_MANIFEST_KEYS`), strict `type(val) is type(expected)` + equality on all 10 fixed parameters (`version`, `cipher`, `compression`, HKDF & PBKDF2 IDs/iterations), `^[0-9a-f]{32}$` on `export_salt_hex`/`iv_hex`, `type(ct) is int and ct >= 16 and ct % 16 == 0`, and `^[0-9a-f]{64}$` on `hmac_sha256` **before** MAC or decryption. |
| **4** | Fresh CSPRNG 16-byte IV per export, authenticated | **`PASS`** | `02_export_and_seal.sh` generates `iv = secrets.token_bytes(16)` (`16` CSPRNG bytes) per export, passes `-iv <32_hex>` with `-nosalt -pbkdf2 -iter 100000 -md sha256 -pass fd:<r_fd>` (verified on `OpenSSL 4.1.0`), stores `iv_hex` in manifest, and authenticates `iv_hex` in `canonical_aad_bytes()`. *(Note: `iv` is public authenticated nonce metadata, not a secret key.)* |
| **5** | Constant-time MAC verification before decryption, decompression, SQL parsing, or import | **`PASS`** | `authenticate_and_rewind_bundle()` ([V5 §3](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_RBAC_MINIMIZED_AUDIT_EXECUTION_PLAN_V5.md#L180-L216)) verifies `st.st_size == total == expected_len` and `hmac.compare_digest(mac.hexdigest(), manifest["hmac_sha256"])` **before** `03_verify_and_precheck.sh` or `04_local_docker_import.sh` ever spawns `openssl enc -d`, `gzip -dc`, SQL scan, or `mariadb`. |
| **6** | Atomic pair promotion + same-FD / immutable-bundle verification (anti-TOCTOU) | **`PASS`** | `02_export_and_seal.sh` stages into `export_sealed.tmp/`, `fsync`s both files, marks files `0400` and bundle dir `0500`, then atomically executes `os.replace(bundle_tmp, bundle_final)`. Verification uses `O_NOFOLLOW`, reads/hashes directly from `enc_fd`, verifies, executes `os.lseek(enc_fd, 0, os.SEEK_SET)`, and passes that **exact open FD** (`stdin=enc_fd`) to `openssl enc -d`. |
| **7** | Correct `STAGE_DIR` handling (no shell interpolation inside Python code) | **`PASS`** | Every script exports `STAGE_DIR="$STAGE_DIR"` (and `PYTHONPATH="$STAGE_DIR"` / `CONTAINER="$CONTAINER"`) and reads `os.environ[...]` inside single-quoted heredocs (`'PYEOF'`) — zero shell variable interpolation in Python source. |
| **8** | Complete fail-closed scripts for export/encrypt, auth/decrypt, local Docker import, sanitization, upload & cleanup/recovery | **`PASS`** *(static; `NOT EXECUTED`)* | All 7 concrete scripts (`01_init_stage_and_key.sh` through `07_cleanup_and_recover.sh`) enforce `set -Eeuo pipefail`, `set +x`, `unset HISTFILE`, `set +o history`, `umask 077`, path guards, `ERR`/`INT`/`TERM` traps, explicit subprocess `rc` checks, and `DEVNULL` / numeric-code-only error filtering. *(Live/container execution deferred per prompt prohibition.)* |
| **9** | Protect sanitized SQL, Docker volumes, logs, `stderr`, temp files & key material; do not claim sanitized data is non-sensitive | **`PASS`** | [V5 §1](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_RBAC_MINIMIZED_AUDIT_EXECUTION_PLAN_V5.md#L16-L19) explicitly classifies sanitized SQL as sensitive internal tenant/user/RBAC topology; Docker uses RAM-backed `--tmpfs /var/lib/mysql` + `--network none`; `stderr` is discarded or filtered strictly to `ERROR <digits>`; FileVault + `chmod 700/600/500/400` + honest SSD/snapshot/backup erasure disclaimer are enforced. |
| **10** | Negative verification tests for altered manifest, cipher, KDF, salt, IV, length, ciphertext, truncation, appended bytes & interrupted pipelines | **`CONDITIONAL`** *(specified; `NOT EXECUTED`)* | [V5 §5](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_RBAC_MINIMIZED_AUDIT_EXECUTION_PLAN_V5.md#L698-L715) defines all 10 deterministic fail-closed negative tests (`T1–T10`). Marked `CONDITIONAL` strictly because script execution was prohibited during preparation; must be executed against synthetic non-production fixtures before live audit use. |

---

## 2. Adversarial Check Summary (V4 Defects Confirmed Closed in V5)

1. **V4 `FAIL` #1 (`Item 2` — Incomplete Envelope Authentication):** **CLOSED.** V5 `canonical_aad_bytes()` length-frames (`>I`) and serializes all 10 fixed parameters (`format`, `version`, `cipher`, `compression`, `kdf_master`, `kdf_enc_subkey_info`, `kdf_mac_subkey_info`, `kdf_openssl`, `kdf_openssl_md`, `kdf_openssl_iter`) plus `export_salt_hex`, `iv_hex`, and `ciphertext_bytes` (`>Q`) into `HMAC-SHA256`.
2. **V4 `FAIL` #2 (`Item 5` — Unchecked `"cipher"` Header Tampering):** **CLOSED.** `validate_manifest()` strictly validates exact key set, exact types (`type(val) is int` preventing Python `bool` bypass), regex hex formats, 16-byte salt/IV lengths, AES block alignment, and hardcoded constants before `hmac.compare_digest`.
3. **V4 `CONDITIONAL` #3 (`Item 1` — Implicit 8-Byte OpenSSL Salt IV):** **CLOSED.** V5 explicitly samples `secrets.token_bytes(16)` per export and supplies `-iv <32_hex>` alongside `-nosalt -pbkdf2 -iter 100000 -md sha256 -pass fd:<r_fd>` with fresh per-export 16-byte `export_salt`.
4. **V4 `CONDITIONAL` #4 (`Items 4, 6, 7` — Double-Open TOCTOU & Non-Atomic `.enc`/`.manifest` Promotion):** **CLOSED.** `export_sealed.tmp` -> `export_sealed` promotes both immutable `0400` files in one atomic `os.replace()` directory swap, and `authenticate_and_rewind_bundle()` verifies + rewinds a single `O_NOFOLLOW` descriptor (`enc_fd`) directly into `openssl enc -d`.
5. **V4 `CONDITIONAL` #5 (`Items 8, 9` — Prose Section 5.4, Docker Storage, `stderr` Row Leaks, `STAGE_DIR` Quoting):** **CLOSED.** Replaced prose with concrete `04`–`07` scripts, `--tmpfs` Docker storage, `stderr` numeric-code-only filtering, empty-target pre-load guard (`u776743488_pos_audit|0`), and `os.environ["STAGE_DIR"]` throughout.

---

## 3. Remaining Pre-Execution Conditions & Final Status

- **Conditions Before Live Use (Cannot Be Self-Signed Without Execution):**
  1. Owner executes `T1–T10` ([V5 §5](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_RBAC_MINIMIZED_AUDIT_EXECUTION_PLAN_V5.md#L698-L715)) against synthetic dummy fixtures locally to observe every tamper vector failing closed prior to real data staging.
  2. Owner satisfies Gate 1–3 prerequisites (Source Path A `SELECT`-only `src_ro` or Path B native export without `.env`, free Hostinger DB slot for `u776743488_pos_audit`, 3-way `T0`/DDL/Audit schema & `ROW_FORMAT` parity, and `<ACTUAL_HPANEL_AUDIT_DB_USER>` locked to hPanel **Read only**).
  3. Treat `$STAGE_DIR/rbac_10_tables_sanitized.sql` strictly as short-lived confidential staging data deleted by `07_cleanup_and_recover.sh` immediately after `06`.
- **V5 Design & Static Security Verification:** **`PASS`** (with `T1–T10` runtime rehearsal marked `CONDITIONAL — NOT EXECUTED` per strict preparation-only constraint).
- **Live Production Audit Results & Production Deployment:** **`UNVERIFIED`** / **`NO-GO`**.

---

*Verified strictly through static inspection without executing any proposed script, opening any DB connection, running any SQL/export/import, modifying V2/V3/V4, reading `.env`/credentials, or changing application source, migrations, or Git history.*
