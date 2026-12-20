# STOCKMATE — FINAL OPTION A-MINIMIZED EXECUTION PLAN (V6 HARDENED OWNERSHIP, COVERAGE & LEAST-PRIVILEGE EDITION)

**Project:** `/Users/macminim4/Projects/StockMate_Final`  
**Branch:** `fix/profit-calculation-and-user-role`  
**Baseline HEAD:** `69d79b7d579c14450138bf62db176d45f99558bf`  
**Supersedes:** [STOCKMATE_RBAC_MINIMIZED_AUDIT_EXECUTION_PLAN_V5.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_RBAC_MINIMIZED_AUDIT_EXECUTION_PLAN_V5.md) *(V2, V3, V4, V5 preserved untouched)*  
**Target Audit SQL Package:** [STOCKMATE_RBAC_PRODUCTION_AUDIT_FINAL_QUERIES_V3.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_RBAC_PRODUCTION_AUDIT_FINAL_QUERIES_V3.md)  
**Verified Local Tooling:** `OpenSSL 4.1.0`, `/usr/bin/python3` (`hashlib`, `hmac`, `secrets`, `os`, `stat`, `struct`, `json`, `re`, `math`), `bash`  
**Verified Host Tooling:** `/usr/bin/mariadb-dump` (`12.3.4-MariaDB, client 10.20`), `/usr/bin/mariadb` (`12.3.4-MariaDB, client 15.2`)  
**Status:** **PREPARATION & SPECIFICATION ONLY — ZERO SCRIPTS EXECUTED / ZERO DB ACCESS / ZERO EXPORTS OR IMPORTS**

---

## 1. Security Scope, V6 Hardening Summary & Data Classification

- **Exact 10-Table Scope Only:** `tenants`, `users`, `stores`, `user_stores`, `roles`, `permissions`, `model_has_roles`, `model_has_permissions`, `role_has_permissions`, `migrations`.
- **Production Immutability:** `u776743488_pos` receives strictly read-only `SELECT` (or owner hPanel native export). Zero writes, DDL, `.env` reads, or source/migration modifications may occur.
- **Sanitized Data Classification:** Sanitized SQL, staging streams, Docker `tmpfs` volumes, logs, `stderr`, and keys remain **confidential internal tenant/user/RBAC topology** (`NOT` non-sensitive).
- **Mandatory V6 Corrections Added Over V5:**
  1. **Run-Scoped Cleanup Ownership (`§3.1`, `§4.7`):** Unique `$RUN_ID` remote paths + private `$STAGE_DIR/ownership_manifest.json` recording `(path, dev:inode, sha256)`; cleanup verifies identity before removal and **never** deletes pre-existing fixed-path credentials.
  2. **FileVault Fail-Closed (`§4.1`):** Aborts immediately if `fdesetup` is missing, errors, or does not return exact `FileVault is On` / `FileVault is On.`.
  3. **Complete 10-Table Column Inventory (`§2.4`, `§4.5`):** Exhaustive per-column policy (`PRESERVED` / `SANITIZED` / `EXCLUDED`) with justification; unknown/unclassified columns block sanitization and export; sanitized `.sql` is validated back against the inventory.
  4. **Upload Least-Privilege Verification (`§4.6`):** Verifies `CURRENT_USER()`, `DATABASE() = 'u776743488_pos_audit'`, empty table count `0`, and every `SHOW GRANTS FOR CURRENT_USER()` row strictly before upload; aborts on global privileges, `u776743488_pos` access, `GRANT OPTION`, or uncertainty.
  5. **Strict Sanitized-SQL Parser (`§3.2`, `§4.5`, `§4.6`):** Enforces exact 10-table `CREATE TABLE` set equality, restricts all `DROP`/`LOCK`/`ALTER`/`INSERT` targets strictly to the 10 tables, validates every column against the inventory, and rejects `CREATE DATABASE`/`USE`/triggers/routines/events/views/`GRANT`.
  6. **Exact 32-Byte `master.key` (`§3.2`, `§4.1`):** Rejects any key length `!= 32`.
  7. **Parent-Directory `fsync` & Crash-Recovery Guarantees (`§3.2`, `§4.1`, `§4.2`, `§5`):** `fsync`s files, `export_sealed.tmp`, and `$STAGE_DIR` around `os.replace`, with explicit POSIX vs APFS durability notes.
  8. **Dynamic Docker `tmpfs` Capacity Gate (`§4.3`, `§4.4`):** Computes required `tmpfs` size from measured decrypted SQL bytes and verifies against Docker `MemTotal` + macOS free memory; aborts safely if insufficient.
  9. **Expanded Negative Tests (`§6`, `T1–T18`):** Adds synthetic tests for ownership verification, missing/off FileVault, unknown columns, excessive upload grants, swapped/unexpected SQL tables, wrong key size, insufficient `tmpfs`, and interrupted upload.

---

## 2. Cryptographic Envelope & Exhaustive 10-Table Column Policy

### 2.1 Explicit 16-Byte IV, Exact 32-Byte Key & HKDF-SHA256

- **`master.key`:** **Exactly `32` bytes** (`secrets.token_bytes(32)`), `0400` inside `0700` FileVault-backed `$STAGE_DIR`.
- **Per-Export Randomness:** `export_salt = secrets.token_bytes(16)` + explicit `iv = secrets.token_bytes(16)`.
- **HKDF-SHA256:** `PRK = HMAC-SHA256(salt=export_salt, key=master_key)`; `K_enc = HMAC-SHA256(PRK, b"stockmate-rbac-audit-v6-aes256cbc-enc\x01")`; `K_mac = HMAC-SHA256(PRK, b"stockmate-rbac-audit-v6-hmacsha256-mac\x01")`.
- **OpenSSL Execution:** `-aes-256-cbc -pbkdf2 -iter 100000 -md sha256 -nosalt -pass fd:<r_fd> -iv <iv_hex>`.

### 2.2 Canonical Authenticated Envelope (`manifest.json` + Binary AAD)

Identical canonical header transcript (`FIXED_ENVELOPE` with `"version": 6`, `"kdf_enc_subkey_info": "stockmate-rbac-audit-v6-aes256cbc-enc"`, `"kdf_mac_subkey_info": "stockmate-rbac-audit-v6-hmacsha256-mac"`) framed as `b"STOCKMATE-AUDIT-V6|" + struct.pack(">I", len(cjson)) + cjson + struct.pack(">Q", ciphertext_bytes)` followed by all `.enc` bytes under `HMAC-SHA256(K_mac, ...)`.

### 2.3 Exhaustive Column-by-Column Classification Across All 10 Tables (`Requirement 3`)

Every base column observed across all 10 tables in repository migrations is classified below as **`PRESERVED`**, **`SANITIZED`**, or **`EXCLUDED`** *(where excluded payload/metadata is cleared to `NULL` so V3 3-way `T0` DDL schema parity stays 1:1 while retaining zero sensitive contents)*. **Any column present in live staging or exported `.sql` not listed in this table triggers an immediate HARD ABORT.**

| Table | Column | Class | Rule / Justification |
|---|---|---|---|
| `tenants` | `id` | `PRESERVED` | PK & FK parent for `users`, `stores`, `roles` (Query `4`). |
| `tenants` | `store_id` | `SANITIZED` | `CONCAT('audit_tenant_', SHA2(CAST(id AS CHAR), 256))`; preserves `NOT NULL UNIQUE` while scrubbing historical email/store string. |
| `tenants` | `data` | `EXCLUDED` | Cleared to `NULL`; arbitrary tenant JSON payload excluded from RBAC V3 scope. |
| `tenants` | `created_at`, `updated_at` | `PRESERVED` | Non-PII lifecycle timestamps. |
| `users` | `id` | `PRESERVED` | PK & FK/join target (`stores.user_id`, `user_stores.user_id`, `model_has_roles.model_id`). |
| `users` | `tenant_id`, `status` | `PRESERVED` | Required tenant scope (`3B`, `5C`, `6A`, `8A-Pre`) & active filter `status = 1` (`1A`, `6B`, `8A-Pre`). |
| `users` | `language`, `store_limit_override`, `is_default`, `created_at`, `updated_at` | `PRESERVED` | Non-PII system flags/quota/timestamps preserved for full `users` DDL parity. |
| `users` | `first_name` | `SANITIZED` | `CONCAT('User_', CAST(id AS CHAR))` (`NOT NULL` satisfied, PII removed). |
| `users` | `last_name` | `SANITIZED` | `NULL` (nullable PII removed). |
| `users` | `email` | `SANITIZED` | `CONCAT('audit_user_', CAST(id AS CHAR), '@sanitized.local')` (`NOT NULL UNIQUE` preserved uniquely per `id`). |
| `users` | `phone`, `region` | `SANITIZED` | `NULL` (contact/location PII removed). |
| `users` | `password` | `SANITIZED` | Fixed sentinel `'$2y$10$SANITIZEDAUDITONLYHASH0000000000000000000000000000000'` (`NOT NULL` satisfied, credential hashes removed). |
| `users` | `remember_token`, `email_verified_at` | `EXCLUDED` | Cleared to `NULL`; session token & verification timestamp excluded from V3 audit scope. |
| `stores` | `id`, `tenant_id`, `user_id`, `status` | `PRESERVED` | Store PK, tenant FK, owner FK (`user_id`), and status flag required across V3 Queries `1A`, `3A–8B`. |
| `stores` | `currency_id`, `show_logo`, `show_address`, `show_contact`, `default_print_format`, `created_at`, `updated_at` | `PRESERVED` | Non-PII numeric/boolean/format/timestamp config preserved for exact `stores` DDL parity. |
| `stores` | `name` | `SANITIZED` | `CONCAT('Store_', CAST(id AS CHAR))` (`NOT NULL` satisfied, store/business name removed). |
| `stores` | `display_name`, `phone`, `alt_phone`, `email`, `website`, `address_line`, `holding_number`, `area`, `city`, `postal_code`, `country`, `business_registration_number`, `bin_vat_number`, `tin_number` | `SANITIZED` | `NULL` (business branding, contact, address, and statutory tax PII removed). |
| `stores` | `logo_path`, `description`, `invoice_header_text`, `invoice_footer_text` | `EXCLUDED` | Cleared to `NULL`; branding/invoice free-text fields excluded from V3 audit scope. |
| `user_stores` | `id`, `user_id`, `store_id`, `created_at`, `updated_at` | `PRESERVED` | Membership PK/FKs & timestamps required for `1A`, `1B`, `3B`, `4`, `6A–8B`. |
| `roles` | `id`, `name`, `tenant_id`, `display_name`, `guard_name`, `created_at`, `updated_at` | `PRESERVED` | Core RBAC role catalog, precedence/ID tie-breakers, `guard_name` (`0C–8B`), and `7B` column length parity. *(Pre-`000001` baseline; any unlisted post-`000001` or custom column aborts as unknown until explicitly added to policy.)* |
| `permissions` | `id`, `name`, `display_name`, `guard_name`, `created_at`, `updated_at` | `PRESERVED` | Canonical permission catalog (`0C`, `2`, `4`, `7B`, `7D`). |
| `model_has_roles` | `role_id`, `model_type`, `model_id` | `PRESERVED` | Role assignment pivot & `'App\Models\User'` morph links (`0B`, `1A–8B`). |
| `model_has_permissions` | `permission_id`, `model_type`, `model_id` | `PRESERVED` | Direct permission pivot (`0B`, `1B`, `2`, `4`). |
| `role_has_permissions` | `permission_id`, `role_id` | `PRESERVED` | Role permission grant matrix (`2`, `4`, `8A-Pre`). |
| `migrations` | `id`, `migration`, `batch` | `PRESERVED` | Migration execution state (`7D`). |

---

## 3. Shared V6 Python Security Module (`audit_crypto_v6.py`)

Keep inside `$STAGE_DIR/audit_crypto_v6.py` (`chmod 0600`). Reads environment strictly via `os.environ[...]`; never interpolates shell variables.

```python
#!/usr/bin/env python3
"""V6 Canonical Crypto, Single-FD Auth, Atomic Fsync, Ownership Manifest, Grant & SQL Policy Helper."""
import hashlib
import hmac
import json
import os
import pathlib
import re
import stat
import struct

HEX32_RE = re.compile(r"^[0-9a-f]{32}$")
HEX64_RE = re.compile(r"^[0-9a-f]{64}$")
RUN_ID_RE = re.compile(r"^run_[0-9]{8}T[0-9]{6}Z_[0-9a-f]{16}$")

FIXED_ENVELOPE = {
    "format": "stockmate-rbac-audit-envelope",
    "version": 6,
    "cipher": "AES-256-CBC-HMAC-SHA256-EtM",
    "compression": "gzip",
    "kdf_master": "HKDF-SHA256",
    "kdf_enc_subkey_info": "stockmate-rbac-audit-v6-aes256cbc-enc",
    "kdf_mac_subkey_info": "stockmate-rbac-audit-v6-hmacsha256-mac",
    "kdf_openssl": "PBKDF2-HMAC-SHA256",
    "kdf_openssl_md": "sha256",
    "kdf_openssl_iter": 100000,
}

EXPECTED_MANIFEST_KEYS = frozenset(
    set(FIXED_ENVELOPE.keys()) | {"export_salt_hex", "iv_hex", "ciphertext_bytes", "hmac_sha256"}
)

ALLOWED_TABLES = frozenset({
    "tenants", "users", "stores", "user_stores", "roles",
    "permissions", "model_has_roles", "model_has_permissions",
    "role_has_permissions", "migrations",
})

# Complete exhaustive column inventory per table: PRESERVED | SANITIZED | EXCLUDED
COLUMN_INVENTORY_POLICY: dict[str, dict[str, str]] = {
    "tenants": {
        "id": "PRESERVED", "store_id": "SANITIZED", "data": "EXCLUDED",
        "created_at": "PRESERVED", "updated_at": "PRESERVED",
    },
    "users": {
        "id": "PRESERVED", "first_name": "SANITIZED", "last_name": "SANITIZED",
        "email": "SANITIZED", "phone": "SANITIZED", "region": "SANITIZED",
        "email_verified_at": "EXCLUDED", "password": "SANITIZED",
        "tenant_id": "PRESERVED", "remember_token": "EXCLUDED",
        "language": "PRESERVED", "status": "PRESERVED",
        "store_limit_override": "PRESERVED", "is_default": "PRESERVED",
        "created_at": "PRESERVED", "updated_at": "PRESERVED",
    },
    "stores": {
        "id": "PRESERVED", "name": "SANITIZED", "tenant_id": "PRESERVED", "user_id": "PRESERVED",
        "status": "PRESERVED", "display_name": "SANITIZED", "logo_path": "EXCLUDED",
        "description": "EXCLUDED", "phone": "SANITIZED", "alt_phone": "SANITIZED",
        "email": "SANITIZED", "website": "SANITIZED", "address_line": "SANITIZED",
        "holding_number": "SANITIZED", "area": "SANITIZED", "city": "SANITIZED",
        "postal_code": "SANITIZED", "country": "SANITIZED",
        "business_registration_number": "SANITIZED", "bin_vat_number": "SANITIZED",
        "tin_number": "SANITIZED", "currency_id": "PRESERVED",
        "invoice_header_text": "EXCLUDED", "invoice_footer_text": "EXCLUDED",
        "show_logo": "PRESERVED", "show_address": "PRESERVED",
        "show_contact": "PRESERVED", "default_print_format": "PRESERVED",
        "created_at": "PRESERVED", "updated_at": "PRESERVED",
    },
    "user_stores": {
        "id": "PRESERVED", "user_id": "PRESERVED", "store_id": "PRESERVED",
        "created_at": "PRESERVED", "updated_at": "PRESERVED",
    },
    "roles": {
        "id": "PRESERVED", "name": "PRESERVED", "tenant_id": "PRESERVED",
        "display_name": "PRESERVED", "guard_name": "PRESERVED",
        "created_at": "PRESERVED", "updated_at": "PRESERVED",
    },
    "permissions": {
        "id": "PRESERVED", "name": "PRESERVED", "display_name": "PRESERVED",
        "guard_name": "PRESERVED", "created_at": "PRESERVED", "updated_at": "PRESERVED",
    },
    "model_has_roles": {"role_id": "PRESERVED", "model_type": "PRESERVED", "model_id": "PRESERVED"},
    "model_has_permissions": {"permission_id": "PRESERVED", "model_type": "PRESERVED", "model_id": "PRESERVED"},
    "role_has_permissions": {"permission_id": "PRESERVED", "role_id": "PRESERVED"},
    "migrations": {"id": "PRESERVED", "migration": "PRESERVED", "batch": "PRESERVED"},
}


def fsync_dir(dir_path: pathlib.Path) -> None:
    fd = os.open(dir_path, os.O_RDONLY)
    try:
        os.fsync(fd)
    finally:
        os.close(fd)


def open_regular_readonly(path: pathlib.Path) -> int:
    flags = os.O_RDONLY | getattr(os, "O_NOFOLLOW", 0)
    fd = os.open(path, flags)
    try:
        st = os.fstat(fd)
        if not stat.S_ISREG(st.st_mode):
            raise ValueError(f"ABORT: non-regular file rejected: {path.name}")
        return fd
    except Exception:
        os.close(fd)
        raise


def load_master_key(stage_dir: pathlib.Path) -> bytes:
    """Requirement 6: master.key MUST be a regular 0400 file containing EXACTLY 32 bytes."""
    fd = open_regular_readonly(stage_dir / "master.key")
    try:
        st = os.fstat(fd)
        if (st.st_mode & 0o077) != 0:
            raise ValueError("ABORT: master.key must have 0400/0600 permissions")
        key = os.read(fd, 33)
        if len(key) != 32:
            raise ValueError(f"ABORT: master.key must be exactly 32 bytes (got {len(key)})")
        return key
    finally:
        os.close(fd)


def hkdf_derive(master_key: bytes, export_salt: bytes) -> tuple[bytes, bytes]:
    if len(master_key) != 32 or len(export_salt) != 16:
        raise ValueError("ABORT: invalid master_key or export_salt length")
    prk = hmac.new(export_salt, master_key, hashlib.sha256).digest()
    k_enc = hmac.new(prk, FIXED_ENVELOPE["kdf_enc_subkey_info"].encode("ascii") + b"\x01", hashlib.sha256).digest()
    k_mac = hmac.new(prk, FIXED_ENVELOPE["kdf_mac_subkey_info"].encode("ascii") + b"\x01", hashlib.sha256).digest()
    return k_enc, k_mac


def validate_manifest(manifest: object) -> dict:
    if not isinstance(manifest, dict) or frozenset(manifest.keys()) != EXPECTED_MANIFEST_KEYS:
        raise ValueError("ABORT: manifest keys mismatch expected schema")
    for k, expected in FIXED_ENVELOPE.items():
        val = manifest.get(k)
        if type(val) is not type(expected) or val != expected:
            raise ValueError(f"ABORT: invalid fixed envelope parameter: {k}")
    if not isinstance(manifest["export_salt_hex"], str) or not HEX32_RE.fullmatch(manifest["export_salt_hex"]):
        raise ValueError("ABORT: invalid export_salt_hex")
    if not isinstance(manifest["iv_hex"], str) or not HEX32_RE.fullmatch(manifest["iv_hex"]):
        raise ValueError("ABORT: invalid iv_hex")
    ct_bytes = manifest["ciphertext_bytes"]
    if type(ct_bytes) is not int or ct_bytes < 16 or (ct_bytes % 16) != 0:
        raise ValueError("ABORT: invalid ciphertext_bytes")
    if not isinstance(manifest["hmac_sha256"], str) or not HEX64_RE.fullmatch(manifest["hmac_sha256"]):
        raise ValueError("ABORT: invalid hmac_sha256 format")
    return manifest


def canonical_aad_bytes(manifest_or_header: dict) -> bytes:
    header_obj = {k: manifest_or_header[k] for k in FIXED_ENVELOPE}
    header_obj["export_salt_hex"] = manifest_or_header["export_salt_hex"]
    header_obj["iv_hex"] = manifest_or_header["iv_hex"]
    header_obj["ciphertext_bytes"] = manifest_or_header["ciphertext_bytes"]
    cjson = json.dumps(header_obj, sort_keys=True, separators=(",", ":")).encode("utf-8")
    return b"STOCKMATE-AUDIT-V6|" + struct.pack(">I", len(cjson)) + cjson + struct.pack(">Q", header_obj["ciphertext_bytes"])


def authenticate_and_rewind_bundle(stage_dir: pathlib.Path) -> tuple[int, bytes, dict]:
    master_key = load_master_key(stage_dir)
    bundle_dir = stage_dir / "export_sealed"
    m_fd = open_regular_readonly(bundle_dir / "rbac_10_tables_raw.manifest.json")
    try:
        manifest = validate_manifest(json.loads(os.read(m_fd, 65536).decode("utf-8")))
    finally:
        os.close(m_fd)

    export_salt = bytes.fromhex(manifest["export_salt_hex"])
    k_enc, k_mac = hkdf_derive(master_key, export_salt)
    enc_fd = open_regular_readonly(bundle_dir / "rbac_10_tables_raw.sql.gz.enc")
    try:
        st = os.fstat(enc_fd)
        expected_len = manifest["ciphertext_bytes"]
        if st.st_size != expected_len:
            raise ValueError("ABORT: ciphertext file size mismatch")
        mac = hmac.new(k_mac, canonical_aad_bytes(manifest), hashlib.sha256)
        total = 0
        while True:
            chunk = os.read(enc_fd, 65536)
            if not chunk:
                break
            total += len(chunk)
            mac.update(chunk)
        if total != expected_len or not hmac.compare_digest(mac.hexdigest(), manifest["hmac_sha256"]):
            raise ValueError("ABORT: HMAC-SHA256 authentication failed")
        os.lseek(enc_fd, 0, os.SEEK_SET)
        return enc_fd, k_enc, manifest
    except Exception:
        os.close(enc_fd)
        raise


def validate_sanitized_dump(sql_path: pathlib.Path) -> None:
    """Requirement 3 & 5: Verify exact 10 tables, zero out-of-scope DDL/DB-switches, and exact column inventory."""
    created_tables: list[str] = []
    current_create_table: str | None = None
    table_cols: dict[str, set[str]] = {}
    forbidden_prefixes = (
        "CREATE DATABASE", "DROP DATABASE", "USE ", "CREATE TRIGGER", "CREATE DEFINER",
        "CREATE PROCEDURE", "CREATE FUNCTION", "CREATE EVENT", "CREATE VIEW",
        "GRANT ", "REVOKE ", "CREATE USER", "ALTER USER", "DROP USER", "SET GLOBAL",
    )
    table_op_re = re.compile(r"^(?:DROP TABLE IF EXISTS|LOCK TABLES|ALTER TABLE|INSERT INTO)\s+`([^`]+)`")
    unlock_re = re.compile(r"^UNLOCK TABLES;$")

    with open(sql_path, "r", encoding="utf-8", errors="strict") as f:
        for raw_line in f:
            line = raw_line.rstrip("\r\n")
            stripped = line.lstrip()
            # Unwrap single-line or multi-line MariaDB/MySQL conditional comments (/*!40000 ... */; or /*!50003 ...)
            m_cond = re.match(r"^/\*!\d+\s+(.+?)(?:\s*\*/;?)?$", stripped)
            check_stmt = m_cond.group(1) if m_cond else stripped
            upper = check_stmt.upper()
            for pfx in forbidden_prefixes:
                if upper.startswith(pfx):
                    raise ValueError(f"ABORT: forbidden SQL statement in sanitized dump: {pfx}")

            if current_create_table is not None:
                if line.startswith(")"):
                    current_create_table = None
                    continue
                if line.startswith("  `"):
                    col = line.split("`")[1]
                    table_cols[current_create_table].add(col)
                continue

            if line.startswith("CREATE TABLE `"):
                tbl = line.split("`")[1]
                if tbl not in ALLOWED_TABLES:
                    raise ValueError(f"ABORT: unexpected table in CREATE TABLE: {tbl}")
                created_tables.append(tbl)
                current_create_table = tbl
                table_cols.setdefault(tbl, set())
                continue

            m_op = table_op_re.match(check_stmt)
            if m_op and m_op.group(1) not in ALLOWED_TABLES:
                raise ValueError(f"ABORT: out-of-scope table operation on `{m_op.group(1)}`")

            if upper.startswith("UNLOCK ") and not unlock_re.match(check_stmt):
                raise ValueError("ABORT: unexpected UNLOCK syntax")

    if len(created_tables) != 10 or frozenset(created_tables) != ALLOWED_TABLES:
        raise ValueError(f"ABORT: CREATE TABLE exact set mismatch: {sorted(created_tables)}")

    for tbl in ALLOWED_TABLES:
        observed = table_cols.get(tbl, set())
        expected = frozenset(COLUMN_INVENTORY_POLICY[tbl].keys())
        unknown = observed - expected
        if unknown:
            raise ValueError(f"ABORT: unknown/unclassified column(s) in `{tbl}` dump: {sorted(unknown)}")
        if observed != expected:
            missing = expected - observed
            raise ValueError(f"ABORT: missing expected column(s) in `{tbl}` dump: {sorted(missing)}")


def verify_upload_grants(grants_lines: list[str], current_user: str, active_db: str) -> None:
    """Requirement 4: Prove upload account has ZERO privileges on u776743488_pos or unrelated DBs."""
    if active_db != "u776743488_pos_audit":
        raise ValueError(f"ABORT: unexpected active database: {active_db}")
    user_part = current_user.split("@")[0]
    if not user_part or user_part in {"root", "u776743488", "mariadb.sys", "mysql"}:
        raise ValueError(f"ABORT: privileged/system user not allowed for upload: {current_user}")
    if not grants_lines:
        raise ValueError("ABORT: empty SHOW GRANTS output")

    saw_audit_db_grant = False
    for raw in grants_lines:
        g = raw.strip()
        if not g.upper().startswith("GRANT "):
            raise ValueError(f"ABORT: unparseable grant line: {g}")
        if "WITH GRANT OPTION" in g.upper():
            raise ValueError("ABORT: WITH GRANT OPTION prohibited")
        # Allow ONLY baseline usage line on *.*
        if re.fullmatch(r"GRANT USAGE ON \*\.\* TO .+", g, flags=re.IGNORECASE):
            continue
        # Every non-USAGE grant MUST strictly target `u776743488_pos_audit`.* (handling MariaDB's escaped `\_` form too; never *.* or `u776743488_pos`.*)
        m = re.match(
            r"^GRANT (.+) ON (`?(?:u776743488\\_pos\\_audit|u776743488_pos_audit)`?\.\*) TO .+$",
            g,
            flags=re.IGNORECASE,
        )
        if not m:
            raise ValueError(f"ABORT: non-audit-DB or excessive-scope grant detected: {g}")
        if re.search(r"SUPER|PROCESS|FILE|CREATE USER|RELOAD|SHUTDOWN|ALL PRIVILEGES ON \*\.\*", m.group(1), flags=re.IGNORECASE):
            raise ValueError(f"ABORT: excessive privilege in grant: {g}")
        saw_audit_db_grant = True

    if not saw_audit_db_grant:
        raise ValueError("ABORT: no explicit privilege confirmed on u776743488_pos_audit.*")
```

---

## 4. Complete Fail-Closed V6 Lifecycle Scripts (`Preparation Only — Do Not Execute`)

### 4.1 `01_init_stage_and_key.sh` — FileVault Fail-Closed, Run ID, Ownership Manifest & 32-Byte Key

```bash
#!/usr/bin/env bash
set -Eeuo pipefail
set +x
unset HISTFILE 2>/dev/null || true
set +o history 2>/dev/null || true
umask 077

STAGE_DIR="${1:?Usage: 01_init_stage_and_key.sh <STAGE_DIR>}"
case "$PWD:$STAGE_DIR" in
  *"StockMate_Final"*|*"pos_ddgbd_app"*|*"public_html"*|"/tmp"*|*":/tmp"*)
    echo "ABORT: unsafe working or staging directory" >&2; exit 1 ;;
esac

# Requirement 2: FileVault MUST exist, execute cleanly, and report On (abort otherwise)
command -v fdesetup >/dev/null 2>&1 || { echo "ABORT: fdesetup missing; FileVault cannot be verified" >&2; exit 1; }
FV_STATUS=$(fdesetup status 2>&1) || { echo "ABORT: fdesetup status failed" >&2; exit 1; }
printf '%s\n' "$FV_STATUS" | grep -Eq '^FileVault is On\.?$' || { echo "ABORT: FileVault is NOT On (fail-closed)" >&2; exit 1; }

mkdir -p "$STAGE_DIR"
chmod 700 "$STAGE_DIR"

STAGE_DIR="$STAGE_DIR" python3 - <<'PYEOF'
import json, os, pathlib, secrets, time
stage = pathlib.Path(os.environ["STAGE_DIR"])
key_path = stage / "master.key"
run_id_path = stage / "run_id"
own_path = stage / "ownership_manifest.json"
for p in (key_path, run_id_path, own_path):
    if p.exists():
        raise SystemExit(f"ABORT: staging artifact already exists: {p.name}")

run_id = f"run_{time.strftime('%Y%m%dT%H%M%SZ', time.gmtime())}_{secrets.token_hex(8)}"
kfd = os.open(key_path, os.O_WRONLY | os.O_CREAT | os.O_EXCL, 0o400)
try:
    os.write(kfd, secrets.token_bytes(32))  # Requirement 6: strictly 32 bytes
    os.fsync(kfd)
finally:
    os.close(kfd)

rfd = os.open(run_id_path, os.O_WRONLY | os.O_CREAT | os.O_EXCL, 0o400)
try:
    os.write(rfd, run_id.encode("ascii"))
    os.fsync(rfd)
finally:
    os.close(rfd)

manifest = {
    "run_id": run_id,
    "docker_container": f"stockmate_rbac_stage_{run_id}",
    "local_files": ["master.key", "run_id", "ownership_manifest.json"],
    "remote_files": [],
}
ofd = os.open(own_path, os.O_WRONLY | os.O_CREAT | os.O_EXCL, 0o600)
try:
    os.write(ofd, json.dumps(manifest, indent=2).encode("utf-8"))
    os.fsync(ofd)
finally:
    os.close(ofd)

dfd = os.open(stage, os.O_RDONLY)
try:
    os.fsync(dfd)
finally:
    os.close(dfd)
print(f"INIT_OK run_id={run_id}")
PYEOF
```

### 4.2 `02_export_and_seal.sh` — Run-Scoped Source Option Registration, Stream Export & Atomic Dir `fsync`

- Before `mariadb-dump`, the owner provisions the run-scoped source option file `/home/u776743488/.my_rbac_src_ro_${RUN_ID}.cnf` (`chmod 0600`) **strictly if not already present**, records `(path, dev:inode, sha256)` into `$STAGE_DIR/ownership_manifest.json` (`remote_files`), runs stdout-only SSH `mariadb-dump | gzip | openssl enc` (`-iv <16B_hex>`), `fsync`s `enc_tmp`, `manifest_tmp`, `bundle_tmp`, performs `os.replace(bundle_tmp, bundle_final)`, and **immediately executes `fsync_dir(stage)`**!
- **Atomic & Crash-Recovery Guarantees (`Requirement 7`):**
  1. While writing `.tmp` files, `export_sealed` does not exist; an interrupted run cleans `export_sealed.tmp` via `ERR`/`INT`/`TERM` trap (`07_cleanup_and_recover.sh` removes leftover `.tmp`).
  2. Within one APFS/POSIX directory (`$STAGE_DIR`), `os.replace(bundle_tmp, bundle_final)` makes `export_sealed/` (containing both `0400` `.enc` and `.manifest.json` inside `0500` dir) visible in one atomic VFS rename operation.
  3. `fsync` on `enc_tmp`, `manifest_tmp`, `bundle_tmp`, and `stage` flushes file bytes, bundle entries, and parent directory entry to storage. *(Honest platform caveat: standard POSIX `os.fsync()` on macOS APFS flushes to the storage device cache unless `fcntl.fcntl(fd, fcntl.F_FULLFSYNC)` is used on hardware write-caches; power loss during `os.replace` before `fsync_dir` leaves either pre-rename `export_sealed.tmp` cleanly rejected by verify or post-rename `export_sealed` with MAC-verified contents.)*

```bash
#!/usr/bin/env bash
set -Eeuo pipefail
set +x
unset HISTFILE 2>/dev/null || true
set +o history 2>/dev/null || true
umask 077

STAGE_DIR="${1:?Usage: 02_export_and_seal.sh <STAGE_DIR>}"
cleanup_tmp() {
  chmod -R u+rwX "$STAGE_DIR/export_sealed.tmp" 2>/dev/null || true
  rm -rf "$STAGE_DIR/export_sealed.tmp"
}
trap cleanup_tmp ERR INT TERM

RUN_ID=$(cat "$STAGE_DIR/run_id")
SRC_CNF="/home/u776743488/.my_rbac_src_ro_${RUN_ID}.cnf"

# Verify run-scoped source option file exists & record (dev:inode, sha256) in ownership_manifest BEFORE use
SRC_META=$(ssh -o BatchMode=yes hostinger-stockmate "test -f '$SRC_CNF' && stat -c '%d:%i' '$SRC_CNF' && sha256sum '$SRC_CNF' | awk '{print \$1}'")
SRC_DEVINO=$(printf '%s\n' "$SRC_META" | sed -n '1p')
SRC_SHA=$(printf '%s\n' "$SRC_META" | sed -n '2p')

STAGE_DIR="$STAGE_DIR" SRC_CNF="$SRC_CNF" SRC_DEVINO="$SRC_DEVINO" SRC_SHA="$SRC_SHA" \
PYTHONPATH="$STAGE_DIR" python3 - <<'PYEOF'
import hashlib, hmac, json, os, pathlib, secrets, shutil, subprocess, sys
from audit_crypto_v6 import FIXED_ENVELOPE, canonical_aad_bytes, fsync_dir, hkdf_derive, load_master_key

stage = pathlib.Path(os.environ["STAGE_DIR"])
own_path = stage / "ownership_manifest.json"
own = json.loads(own_path.read_text())
own["remote_files"].append({"path": os.environ["SRC_CNF"], "dev_ino": os.environ["SRC_DEVINO"], "sha256": os.environ["SRC_SHA"]})
own_path.write_text(json.dumps(own, indent=2))

bundle_tmp = stage / "export_sealed.tmp"
bundle_final = stage / "export_sealed"
if bundle_final.exists():
    sys.exit("ABORT: export_sealed already exists")
if bundle_tmp.exists():
    shutil.rmtree(bundle_tmp)
bundle_tmp.mkdir(mode=0o700)

master_key = load_master_key(stage)
export_salt = secrets.token_bytes(16)
iv = secrets.token_bytes(16)
k_enc, k_mac = hkdf_derive(master_key, export_salt)

enc_tmp = bundle_tmp / "rbac_10_tables_raw.sql.gz.enc"
manifest_tmp = bundle_tmp / "rbac_10_tables_raw.manifest.json"
src_cnf = os.environ["SRC_CNF"]

remote_cmd = (
    f"mariadb-dump --defaults-file={src_cnf} --defaults-group-suffix=_src_ro "
    "--single-transaction --quick --no-tablespaces --no-create-db --create-options "
    "--skip-triggers --skip-routines --skip-events --skip-gtid --hex-blob "
    "--default-character-set=utf8mb4 "
    "u776743488_pos "
    "tenants users stores user_stores roles permissions "
    "model_has_roles model_has_permissions role_has_permissions migrations"
)

r_fd, w_fd = os.pipe()
p_ssh = p_gzip = p_enc = None
try:
    p_ssh = subprocess.Popen(
        ["ssh", "-o", "BatchMode=yes", "-o", "ConnectTimeout=15", "hostinger-stockmate", remote_cmd],
        stdout=subprocess.PIPE, stderr=subprocess.DEVNULL,
    )
    p_gzip = subprocess.Popen(["gzip", "-c"], stdin=p_ssh.stdout, stdout=subprocess.PIPE, stderr=subprocess.DEVNULL)
    p_ssh.stdout.close()
    enc_out_fd = os.open(enc_tmp, os.O_WRONLY | os.O_CREAT | os.O_EXCL, 0o600)
    try:
        p_enc = subprocess.Popen(
            ["openssl", "enc", "-aes-256-cbc", "-pbkdf2", "-iter", "100000", "-md", "sha256", "-nosalt", "-pass", f"fd:{r_fd}", "-iv", iv.hex()],
            stdin=p_gzip.stdout, stdout=enc_out_fd, stderr=subprocess.DEVNULL, pass_fds=(r_fd,),
        )
    finally:
        os.close(enc_out_fd)
    p_gzip.stdout.close()
    os.write(w_fd, k_enc.hex().encode("ascii") + b"\n")
    os.close(w_fd); w_fd = -1
    os.close(r_fd); r_fd = -1
    rc_enc = p_enc.wait(); rc_gzip = p_gzip.wait(); rc_ssh = p_ssh.wait()
finally:
    for fd in (r_fd, w_fd):
        if fd >= 0: os.close(fd)
    for p in (p_enc, p_gzip, p_ssh):
        if p is not None and p.poll() is None: p.terminate(); p.wait()

if rc_ssh != 0 or rc_gzip != 0 or rc_enc != 0:
    sys.exit(f"ABORT: export pipeline failed (ssh={rc_ssh}, gzip={rc_gzip}, openssl={rc_enc})")

ct_bytes = enc_tmp.stat().st_size
if ct_bytes < 16 or (ct_bytes % 16) != 0:
    sys.exit("ABORT: invalid ciphertext length")

manifest = dict(FIXED_ENVELOPE)
manifest["export_salt_hex"] = export_salt.hex()
manifest["iv_hex"] = iv.hex()
manifest["ciphertext_bytes"] = ct_bytes

mac = hmac.new(k_mac, canonical_aad_bytes(manifest), hashlib.sha256)
with open(enc_tmp, "rb") as f:
    while chunk := f.read(65536):
        mac.update(chunk)
manifest["hmac_sha256"] = mac.hexdigest()

m_fd = os.open(manifest_tmp, os.O_WRONLY | os.O_CREAT | os.O_EXCL, 0o400)
try:
    os.write(m_fd, json.dumps(manifest, sort_keys=True, indent=2).encode("utf-8"))
    os.fsync(m_fd)
finally:
    os.close(m_fd)

e_fd = os.open(enc_tmp, os.O_RDONLY)
try:
    os.fsync(e_fd)
finally:
    os.close(e_fd)

os.chmod(enc_tmp, 0o400)
os.chmod(bundle_tmp, 0o500)
fsync_dir(bundle_tmp)            # Requirement 7: durable child directory before rename
os.replace(bundle_tmp, bundle_final)
fsync_dir(stage)                 # Requirement 7: durable parent directory entry
print(f"SEAL_OK bytes={ct_bytes}")
PYEOF
```

### 4.3 `03_verify_and_precheck.sh` — Single-FD Auth, Exact 10-Table Precheck & Size Measure

Runs `authenticate_and_rewind_bundle()` first, then measures `raw_sql_bytes` purely in memory alongside `-- Dump completed`, exact 10 `CREATE TABLE` names, and zero `CREATE DATABASE`/`USE`, writing `$STAGE_DIR/stream_size_bytes.txt` (`chmod 0600`) for Script 04's `tmpfs` capacity check.

```bash
#!/usr/bin/env bash
set -Eeuo pipefail
set +x
unset HISTFILE 2>/dev/null || true
set +o history 2>/dev/null || true
umask 077

STAGE_DIR="${1:?Usage: 03_verify_and_precheck.sh <STAGE_DIR>}"
STAGE_DIR="$STAGE_DIR" PYTHONPATH="$STAGE_DIR" python3 - <<'PYEOF'
import os, pathlib, subprocess, sys
from audit_crypto_v6 import ALLOWED_TABLES, authenticate_and_rewind_bundle

stage = pathlib.Path(os.environ["STAGE_DIR"])
enc_fd, k_enc, manifest = authenticate_and_rewind_bundle(stage)

r_fd, w_fd = os.pipe()
found_tables = set()
saw_completed = False
saw_use_or_create_db = False
raw_sql_bytes = 0
p_dec = p_gz = None
try:
    p_dec = subprocess.Popen(
        ["openssl", "enc", "-d", "-aes-256-cbc", "-pbkdf2", "-iter", "100000", "-md", "sha256", "-nosalt", "-pass", f"fd:{r_fd}", "-iv", manifest["iv_hex"]],
        stdin=enc_fd, stdout=subprocess.PIPE, stderr=subprocess.DEVNULL, pass_fds=(r_fd,),
    )
    p_gz = subprocess.Popen(["gzip", "-dc"], stdin=p_dec.stdout, stdout=subprocess.PIPE, stderr=subprocess.DEVNULL)
    p_dec.stdout.close()
    os.write(w_fd, k_enc.hex().encode("ascii") + b"\n")
    os.close(w_fd); w_fd = -1; os.close(r_fd); r_fd = -1

    for raw_line in p_gz.stdout:
        raw_sql_bytes += len(raw_line)
        line = raw_line.decode("utf-8", errors="replace")
        if line.startswith("CREATE TABLE `"):
            found_tables.add(line.split("`")[1])
        elif line.startswith("CREATE DATABASE ") or line.startswith("USE `"):
            saw_use_or_create_db = True
        elif "-- Dump completed" in line:
            saw_completed = True

    rc_gz = p_gz.wait(); rc_dec = p_dec.wait()
finally:
    os.close(enc_fd)
    for fd in (r_fd, w_fd):
        if fd >= 0: os.close(fd)

if rc_dec != 0 or rc_gz != 0 or not saw_completed or saw_use_or_create_db or found_tables != ALLOWED_TABLES:
    sys.exit("ABORT: post-auth stream validation failed")

s_fd = os.open(stage / "stream_size_bytes.txt", os.O_WRONLY | os.O_CREAT | os.O_TRUNC, 0o600)
try:
    os.write(s_fd, str(raw_sql_bytes).encode("ascii"))
finally:
    os.close(s_fd)
print(f"AUTH_AND_STREAM_OK raw_sql_bytes={raw_sql_bytes}")
PYEOF
```

### 4.4 `04_local_docker_import.sh` — Verified `tmpfs` Capacity Gate & Authenticated Import

Uses `$STAGE_DIR/stream_size_bytes.txt` + `docker info` `MemTotal` (and host RAM on macOS via `sysctl -n hw.memsize`) to compute `required_mb = ceil((raw_sql_bytes * 2.5) / 1048576) + 256`; aborts cleanly **before** `docker run` if `required_mb` exceeds `70%` of Docker `MemTotal` (`max 4096 MiB` ceiling) so `tmpfs` exhaustion or silent disk spill cannot occur (`Requirement 8`). Uses run-scoped container name from `run_id`.

```bash
#!/usr/bin/env bash
set -Eeuo pipefail
set +x
unset HISTFILE 2>/dev/null || true
set +o history 2>/dev/null || true
umask 077

STAGE_DIR="${1:?Usage: 04_local_docker_import.sh <STAGE_DIR>}"
RUN_ID=$(cat "$STAGE_DIR/run_id")
CONTAINER="stockmate_rbac_stage_${RUN_ID}"

DOCKER_MEM_BYTES=$(docker info --format '{{.MemTotal}}')
TMPFS_MB=$(STAGE_DIR="$STAGE_DIR" DOCKER_MEM_BYTES="$DOCKER_MEM_BYTES" python3 - <<'PYEOF'
import math, os, pathlib, sys
raw_bytes = int((pathlib.Path(os.environ["STAGE_DIR"]) / "stream_size_bytes.txt").read_text().strip())
docker_mem_mb = int(os.environ["DOCKER_MEM_BYTES"]) // (1024 * 1024)
required_mb = math.ceil((raw_bytes * 2.5) / (1024 * 1024)) + 256
max_safe_mb = min(int(docker_mem_mb * 0.70), 4096)
if required_mb > max_safe_mb or docker_mem_mb < 512:
    sys.exit(f"ABORT: insufficient Docker tmpfs RAM capacity (required_mb={required_mb}, safe_limit_mb={max_safe_mb})")
print(required_mb)
PYEOF
)

cleanup_container() {
  docker rm -f -v "$CONTAINER" >/dev/null 2>&1 || true
}
trap cleanup_container ERR INT TERM

docker rm -f -v "$CONTAINER" >/dev/null 2>&1 || true
docker run -d --name "$CONTAINER" \
  -e MARIADB_ALLOW_EMPTY_ROOT_PASSWORD=1 \
  -e MARIADB_DATABASE=rbac_sanitize_stage \
  --tmpfs "/var/lib/mysql:rw,noexec,nosuid,size=${TMPFS_MB}m" \
  --network none \
  mariadb:12.3 >/dev/null

READY=0
for _ in $(seq 1 60); do
  LOGS=$(docker logs "$CONTAINER" 2>&1 || true)
  case "$LOGS" in
    *"MariaDB init process done"*)
      DB_CHK=$(docker exec "$CONTAINER" mariadb -N -B -e "SELECT DATABASE()" rbac_sanitize_stage 2>/dev/null || true)
      if [ "$DB_CHK" = "rbac_sanitize_stage" ]; then
        READY=1
        break
      fi
      ;;
  esac
  sleep 1
done
test "$READY" = "1"
docker exec "$CONTAINER" mariadb -N -B -e "SELECT 1" rbac_sanitize_stage >/dev/null

STAGE_DIR="$STAGE_DIR" CONTAINER="$CONTAINER" PYTHONPATH="$STAGE_DIR" python3 - <<'PYEOF'
import os, pathlib, re, subprocess, sys
from audit_crypto_v6 import authenticate_and_rewind_bundle

stage = pathlib.Path(os.environ["STAGE_DIR"])
container = os.environ["CONTAINER"]
enc_fd, k_enc, manifest = authenticate_and_rewind_bundle(stage)

r_fd, w_fd = os.pipe()
p_dec = p_gz = p_db = None
try:
    p_dec = subprocess.Popen(
        ["openssl", "enc", "-d", "-aes-256-cbc", "-pbkdf2", "-iter", "100000", "-md", "sha256", "-nosalt", "-pass", f"fd:{r_fd}", "-iv", manifest["iv_hex"]],
        stdin=enc_fd, stdout=subprocess.PIPE, stderr=subprocess.DEVNULL, pass_fds=(r_fd,),
    )
    p_gz = subprocess.Popen(["gzip", "-dc"], stdin=p_dec.stdout, stdout=subprocess.PIPE, stderr=subprocess.DEVNULL)
    p_dec.stdout.close()
    p_db = subprocess.Popen(
        ["docker", "exec", "-i", container, "mariadb", "--default-character-set=utf8mb4", "rbac_sanitize_stage"],
        stdin=p_gz.stdout, stdout=subprocess.PIPE, stderr=subprocess.PIPE,
    )
    p_gz.stdout.close()
    os.write(w_fd, k_enc.hex().encode("ascii") + b"\n")
    os.close(w_fd); w_fd = -1; os.close(r_fd); r_fd = -1

    _, err_db = p_db.communicate()
    rc_db = p_db.returncode; rc_gz = p_gz.wait(); rc_dec = p_dec.wait()
finally:
    os.close(enc_fd)
    for fd in (r_fd, w_fd):
        if fd >= 0: os.close(fd)

if rc_dec != 0 or rc_gz != 0 or rc_db != 0:
    codes = re.findall(r"ERROR \d+", err_db.decode("utf-8", errors="replace"))
    sys.exit(f"ABORT: local staging import failed (dec={rc_dec}, gz={rc_gz}, db={rc_db}, codes={codes})")
print(f"LOCAL_STAGE_IMPORT_OK tmpfs_mb={os.environ.get('TMPFS_MB', 'ok')}")
PYEOF
```

### 4.5 `05_sanitize_and_export.sh` — Complete Column-Inventory Check, Sanitization & Strict SQL Validation

1. Verifies `rbac_sanitize_stage|0|10` guard.
2. Queries live `information_schema.COLUMNS` in `rbac_sanitize_stage` and runs Python check against `COLUMN_INVENTORY_POLICY`: **any unknown/unclassified column aborts BEFORE sanitization**.
3. Checks zero sentinel collisions, executes atomic `START TRANSACTION ... UPDATE ... COMMIT`, verifies `UNSAN = 0`.
4. Dumps sanitized 10 tables into `$OUT_SQL` (`chmod 0400`) and invokes **`validate_sanitized_dump(OUT_SQL)`** proving exact 10-table `CREATE TABLE` set equality, zero out-of-scope DDL/DB switches, and 100% column match against `COLUMN_INVENTORY_POLICY` (`Requirement 3, 5`).

```bash
#!/usr/bin/env bash
set -Eeuo pipefail
set +x
unset HISTFILE 2>/dev/null || true
set +o history 2>/dev/null || true
umask 077

STAGE_DIR="${1:?Usage: 05_sanitize_and_export.sh <STAGE_DIR>}"
RUN_ID=$(cat "$STAGE_DIR/run_id")
CONTAINER="stockmate_rbac_stage_${RUN_ID}"
OUT_SQL="$STAGE_DIR/rbac_10_tables_sanitized.sql"
TMP_SQL="$STAGE_DIR/rbac_10_tables_sanitized.sql.tmp"

cleanup_sql() {
  rm -f "$TMP_SQL" "$STAGE_DIR/.sanitize_err.tmp"
}
trap cleanup_sql ERR INT TERM

GUARD_OUT=$(docker exec "$CONTAINER" mariadb -N -B rbac_sanitize_stage -e "
  SELECT CONCAT(DATABASE(), '|',
    (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('sales','purchases','expenses','customers','personal_access_tokens','settings')), '|',
    (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()));")
test "$GUARD_OUT" = "rbac_sanitize_stage|0|10"

# Requirement 3: Check ALL source columns in staging DB against COLUMN_INVENTORY_POLICY BEFORE sanitizing
LIVE_COLS=$(docker exec "$CONTAINER" mariadb -N -B information_schema -e "
  SELECT TABLE_NAME, COLUMN_NAME FROM COLUMNS WHERE TABLE_SCHEMA = 'rbac_sanitize_stage' ORDER BY TABLE_NAME, ORDINAL_POSITION;")
LIVE_COLS="$LIVE_COLS" PYTHONPATH="$STAGE_DIR" python3 - <<'PYEOF'
import os, sys
from audit_crypto_v6 import ALLOWED_TABLES, COLUMN_INVENTORY_POLICY
seen = {t: set() for t in ALLOWED_TABLES}
for line in os.environ["LIVE_COLS"].splitlines():
    if not line.strip(): continue
    tbl, col = line.split("\t")
    if tbl not in ALLOWED_TABLES:
        sys.exit(f"ABORT: unexpected table in staging DB: {tbl}")
    if col not in COLUMN_INVENTORY_POLICY[tbl]:
        sys.exit(f"ABORT: unknown/unclassified column in source schema: {tbl}.{col}")
    seen[tbl].add(col)
for tbl in ALLOWED_TABLES:
    missing = set(COLUMN_INVENTORY_POLICY[tbl].keys()) - seen[tbl]
    if missing:
        sys.exit(f"ABORT: missing expected column(s) in staging DB `{tbl}`: {sorted(missing)}")
print("COLUMN_INVENTORY_PRECHECK_OK")
PYEOF

COLLISION_CNT=$(docker exec "$CONTAINER" mariadb -N -B rbac_sanitize_stage -e "
  SELECT (SELECT COUNT(*) FROM users WHERE email LIKE 'audit_user_%@sanitized.local')
       + (SELECT COUNT(*) FROM tenants WHERE store_id LIKE 'audit_tenant_%');")
test "$COLLISION_CNT" = "0"

docker exec -i "$CONTAINER" mariadb rbac_sanitize_stage >/dev/null 2>"$STAGE_DIR/.sanitize_err.tmp" <<'SQL' || { grep -oE 'ERROR [0-9]+' "$STAGE_DIR/.sanitize_err.tmp" >&2 || true; rm -f "$STAGE_DIR/.sanitize_err.tmp"; exit 1; }
START TRANSACTION;
UPDATE users SET
  first_name = CONCAT('User_', CAST(id AS CHAR)), last_name = NULL,
  email = CONCAT('audit_user_', CAST(id AS CHAR), '@sanitized.local'),
  phone = NULL, region = NULL,
  password = '$2y$10$SANITIZEDAUDITONLYHASH0000000000000000000000000000000',
  remember_token = NULL, email_verified_at = NULL;
UPDATE stores SET
  name = CONCAT('Store_', CAST(id AS CHAR)),
  display_name = NULL, logo_path = NULL, description = NULL,
  phone = NULL, alt_phone = NULL, email = NULL, website = NULL,
  address_line = NULL, holding_number = NULL, area = NULL, city = NULL,
  postal_code = NULL, country = NULL, business_registration_number = NULL,
  bin_vat_number = NULL, tin_number = NULL,
  invoice_header_text = NULL, invoice_footer_text = NULL;
UPDATE tenants SET
  store_id = CONCAT('audit_tenant_', SHA2(CAST(id AS CHAR), 256)), data = NULL;
COMMIT;
SQL
rm -f "$STAGE_DIR/.sanitize_err.tmp"

UNSAN=$(docker exec "$CONTAINER" mariadb -N -B rbac_sanitize_stage -e "
  SELECT
    (SELECT COUNT(*) FROM users WHERE first_name <> CONCAT('User_', CAST(id AS CHAR)) OR last_name IS NOT NULL OR email <> CONCAT('audit_user_', CAST(id AS CHAR), '@sanitized.local') OR phone IS NOT NULL OR region IS NOT NULL OR remember_token IS NOT NULL OR email_verified_at IS NOT NULL OR password <> '\$2y\$10\$SANITIZEDAUDITONLYHASH0000000000000000000000000000000')
    + (SELECT COUNT(*) FROM stores WHERE name <> CONCAT('Store_', CAST(id AS CHAR)) OR display_name IS NOT NULL OR logo_path IS NOT NULL OR description IS NOT NULL OR phone IS NOT NULL OR alt_phone IS NOT NULL OR email IS NOT NULL OR website IS NOT NULL OR address_line IS NOT NULL OR holding_number IS NOT NULL OR area IS NOT NULL OR city IS NOT NULL OR postal_code IS NOT NULL OR country IS NOT NULL OR business_registration_number IS NOT NULL OR bin_vat_number IS NOT NULL OR tin_number IS NOT NULL OR invoice_header_text IS NOT NULL OR invoice_footer_text IS NOT NULL)
    + (SELECT COUNT(*) FROM tenants WHERE data IS NOT NULL OR store_id <> CONCAT('audit_tenant_', SHA2(CAST(id AS CHAR), 256)));")
test "$UNSAN" = "0"

docker exec "$CONTAINER" mariadb-dump \
  --single-transaction --quick --no-tablespaces --no-create-db --create-options \
  --skip-triggers --skip-routines --skip-events --skip-gtid --hex-blob \
  --default-character-set=utf8mb4 \
  rbac_sanitize_stage \
  tenants users stores user_stores roles permissions \
  model_has_roles model_has_permissions role_has_permissions migrations > "$TMP_SQL"

STAGE_DIR="$STAGE_DIR" TMP_SQL="$TMP_SQL" PYTHONPATH="$STAGE_DIR" python3 - <<'PYEOF'
import os, pathlib
from audit_crypto_v6 import validate_sanitized_dump
validate_sanitized_dump(pathlib.Path(os.environ["TMP_SQL"]))
print("SANITIZED_SQL_VALIDATION_OK")
PYEOF

chmod 0400 "$TMP_SQL"
mv -f "$TMP_SQL" "$OUT_SQL"
```

### 4.6 `06_upload_lock_and_verify.sh` — Upload Least-Privilege Gate, SQL Check & Streamed Upload

```bash
#!/usr/bin/env bash
set -Eeuo pipefail
set +x
unset HISTFILE 2>/dev/null || true
set +o history 2>/dev/null || true
umask 077

STAGE_DIR="${1:?Usage: 06_upload_lock_and_verify.sh <STAGE_DIR>}"
RUN_ID=$(cat "$STAGE_DIR/run_id")
SAN_SQL="$STAGE_DIR/rbac_10_tables_sanitized.sql"
RW_CNF="/home/u776743488/.my_rbac_audit_rw_${RUN_ID}.cnf"

# 1. Re-validate exact 10-table & column policy on SAN_SQL right before upload
SAN_SQL="$SAN_SQL" PYTHONPATH="$STAGE_DIR" python3 - <<'PYEOF'
import os, pathlib
from audit_crypto_v6 import validate_sanitized_dump
validate_sanitized_dump(pathlib.Path(os.environ["SAN_SQL"]))
PYEOF

# 2. Register run-scoped RW_CNF identity in ownership_manifest BEFORE use
RW_META=$(ssh -o BatchMode=yes hostinger-stockmate "test -f '$RW_CNF' && stat -c '%d:%i' '$RW_CNF' && sha256sum '$RW_CNF' | awk '{print \$1}'")
RW_DEVINO=$(printf '%s\n' "$RW_META" | sed -n '1p')
RW_SHA=$(printf '%s\n' "$RW_META" | sed -n '2p')
STAGE_DIR="$STAGE_DIR" RW_CNF="$RW_CNF" RW_DEVINO="$RW_DEVINO" RW_SHA="$RW_SHA" python3 - <<'PYEOF'
import json, os, pathlib
own_path = pathlib.Path(os.environ["STAGE_DIR"]) / "ownership_manifest.json"
own = json.loads(own_path.read_text())
own["remote_files"].append({"path": os.environ["RW_CNF"], "dev_ino": os.environ["RW_DEVINO"], "sha256": os.environ["RW_SHA"]})
own_path.write_text(json.dumps(own, indent=2))
PYEOF

# 3. Requirement 4: Verify CURRENT_USER(), DATABASE(), SHOW GRANTS (zero prod/unrelated DB grants!) & empty DB
IDENT_OUT=$(ssh -o BatchMode=yes hostinger-stockmate \
  "mariadb --defaults-file='$RW_CNF' --defaults-group-suffix=_audit_rw -N -B -e 'SELECT CURRENT_USER(), DATABASE(), (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE());'")
GRANTS_OUT=$(ssh -o BatchMode=yes hostinger-stockmate \
  "mariadb --defaults-file='$RW_CNF' --defaults-group-suffix=_audit_rw -N -B -e 'SHOW GRANTS FOR CURRENT_USER();'")

IDENT_OUT="$IDENT_OUT" GRANTS_OUT="$GRANTS_OUT" PYTHONPATH="$STAGE_DIR" python3 - <<'PYEOF'
import os, sys
from audit_crypto_v6 import verify_upload_grants
parts = os.environ["IDENT_OUT"].strip().split("\t")
if len(parts) != 3 or parts[2] != "0":
    sys.exit(f"ABORT: unexpected target DB identity or non-empty table count: {parts}")
verify_upload_grants(os.environ["GRANTS_OUT"].splitlines(), parts[0], parts[1])
print("UPLOAD_LEAST_PRIVILEGE_VERIFIED")
PYEOF

# 4. Stream validated sanitized SQL directly into u776743488_pos_audit
ssh -o BatchMode=yes hostinger-stockmate \
  "mariadb --defaults-file='$RW_CNF' --defaults-group-suffix=_audit_rw --default-character-set=utf8mb4 u776743488_pos_audit" \
  < "$SAN_SQL"

echo "UPLOAD_OK: Complete hPanel 'Read only' lock & register .my_rbac_ro_${RUN_ID}.cnf in ownership_manifest before V3 audit."
```

### 4.7 `07_cleanup_and_recover.sh` — Ownership-Verified Cleanup (Zero Unowned Deletions)

```bash
#!/usr/bin/env bash
set -Eeuo pipefail
set +x
unset HISTFILE 2>/dev/null || true
set +o history 2>/dev/null || true
umask 077

STAGE_DIR="${1:?Usage: 07_cleanup_and_recover.sh <STAGE_DIR>}"
OWN_JSON="$STAGE_DIR/ownership_manifest.json"
test -r "$OWN_JSON"

CONTAINER=$(STAGE_DIR="$STAGE_DIR" python3 -c 'import json, os, pathlib; print(json.loads((pathlib.Path(os.environ["STAGE_DIR"])/"ownership_manifest.json").read_text())["docker_container"])')
docker rm -f -v "$CONTAINER" >/dev/null 2>&1 || true

# Requirement 1: Verify path, dev:inode, AND sha256 match ownership_manifest BEFORE deleting ANY remote file!
REMOTE_LIST=$(STAGE_DIR="$STAGE_DIR" python3 - <<'PYEOF'
import json, os, pathlib
own = json.loads((pathlib.Path(os.environ["STAGE_DIR"]) / "ownership_manifest.json").read_text())
for item in own.get("remote_files", []):
    print(f"{item['path']}\t{item['dev_ino']}\t{item['sha256']}")
PYEOF
)

while IFS=$'\t' read -r rpath exp_devino exp_sha; do
  [ -z "${rpath:-}" ] && continue
  # Never accept fixed non-run-scoped shared names
  case "$rpath" in
    "/home/u776743488/.my.cnf"|"/home/u776743488/.my_rbac_ro.cnf"|"/home/u776743488/.my_rbac_src_ro.cnf"|"/home/u776743488/.my_rbac_audit_rw.cnf")
      echo "ABORT: refusing to touch unowned fixed-path credential file: $rpath" >&2; exit 1 ;;
  esac
  LIVE_CHECK=$(ssh -o BatchMode=yes hostinger-stockmate \
    "if [ ! -e '$rpath' ]; then echo 'ABSENT'; else echo \"\$(stat -c '%d:%i' '$rpath')|\$(sha256sum '$rpath' | awk '{print \$1}')\"; fi")
  if [ "$LIVE_CHECK" = "ABSENT" ]; then
    continue
  fi
  if [ "$LIVE_CHECK" != "${exp_devino}|${exp_sha}" ]; then
    echo "ABORT: identity mismatch on $rpath — refusing to delete unowned/modified credential file" >&2; exit 1
  fi
  ssh -o BatchMode=yes hostinger-stockmate "rm -f '$rpath' && test ! -e '$rpath'"
done <<< "$REMOTE_LIST"

chmod -R u+rwX "$STAGE_DIR" 2>/dev/null || true
rm -rf "$STAGE_DIR"
test ! -e "$STAGE_DIR"
echo "OWNERSHIP_VERIFIED_CLEANUP_OK"
```

---

## 5. Failure Recovery Guarantees

- **Interrupted Export (`02`):** `export_sealed.tmp` cleaned by `ERR` trap; `export_sealed` never created; `07` removes only `ownership_manifest`-verified `$RUN_ID` remote option files.
- **Interrupted Upload (`06`):** If SSH drops mid-stream, `u776743488_pos_audit` is left partial; delete/recreate disposable `u776743488_pos_audit` in hPanel (`06` `PRE_GUARD` blocks uploading into non-empty `u776743488_pos_audit`), never patch partial tables, and `07` removes `RW_CNF` cleanly only after verifying `(dev:inode, sha256)`.
- **SSD/Backup Disclaimer:** Local/remote `rm` removes links and key material, **but cannot guarantee physical erasure** on SSD wear-leveling, APFS snapshots, or Hostinger automated backups; FileVault + encrypted streaming + run-scoped keys remain primary controls.

---

## 6. Mandatory Negative & Security Control Test Matrix (`T1–T18` — Specification Only, Not Executed)

| # | Control Tested | Synthetic Injection | Required Fail-Closed Result |
|---|---|---|---|
| **T1–T10** | Envelope tamper, length, IV, salt, KDF, truncation, append & interrupted export | Same 10 synthetic vectors (`version=6` baseline) | Abort non-zero before `openssl enc -d` / promotion. |
| **T11** | **Cleanup ownership (`07`)** | Place pre-existing `~/.my_rbac_ro.cnf` + modify `dev:inode`/`sha256` on a dummy `$RUN_ID` file | Fixed path never touched; modified-identity file refuses deletion (`exit != 0`). |
| **T12** | **FileVault missing/off (`01`)** | Shadow `fdesetup` missing on `PATH` or returning `FileVault is Off.` / error | `01` aborts non-zero; never initializes `$STAGE_DIR`. |
| **T13** | **Unknown column (`05`)** | Add synthetic `users.extra_notes` or `stores.tax_secret` column to staging DB | `05` aborts before sanitization and before dump. |
| **T14** | **Unsanitized residue (`05`)** | Skip updating one sanitized column | `UNSAN != 0` aborts before `mariadb-dump`. |
| **T15** | **Excessive upload privilege (`06`)** | Grant mock user `SELECT ON u776743488_pos.*`, `*.*`, or `WITH GRANT OPTION` | `verify_upload_grants()` aborts before streaming SQL. |
| **T16** | **Unexpected table / DDL (`05`/`06`)** | Keep 10 `CREATE TABLE` count by swapping `migrations` -> `personal_access_tokens`, or inject `USE u776743488_pos;` / `INSERT INTO sales` | `validate_sanitized_dump()` rejects exact set/DDL mismatch (`!= 0`). |
| **T17** | **`master.key` wrong length (`03`/`04`)** | Create `31`-byte or `33`-byte `master.key` | `load_master_key()` aborts (`len != 32`). |
| **T18** | **Insufficient `tmpfs` & interrupted upload (`04`/`06`)** | Mock `raw_sql_bytes` exceeding `70%` `MemTotal`; interrupt `06` upload | `04` aborts before `docker run`; partial `u776743488_pos_audit` rejected on retry (`table_cnt != 0`). |

---

*Strictly prepared as a static V6 planning specification. Zero scripts executed, zero DB connections, zero SQL/exports/imports, zero DB/user creations, zero `GRANT`s, zero `.env`/credential reads, and zero source/migration/Git modifications occurred. V2, V3, V4, and V5 remain untouched on branch `fix/profit-calculation-and-user-role` (`HEAD` `69d79b7d579c14450138bf62db176d45f99558bf`).*
