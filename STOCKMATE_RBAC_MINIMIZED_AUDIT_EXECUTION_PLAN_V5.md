# STOCKMATE — FINAL OPTION A-MINIMIZED EXECUTION PLAN (V5 HARDENED ENVELOPE & FAIL-CLOSED SCRIPTS)

**Project:** `/Users/macminim4/Projects/StockMate_Final`  
**Branch:** `fix/profit-calculation-and-user-role`  
**Baseline HEAD:** `69d79b7d579c14450138bf62db176d45f99558bf`  
**Supersedes:** [STOCKMATE_RBAC_MINIMIZED_AUDIT_EXECUTION_PLAN_V4.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_RBAC_MINIMIZED_AUDIT_EXECUTION_PLAN_V4.md) *(V2, V3, V4 preserved untouched)*  
**Target Audit SQL Package:** [STOCKMATE_RBAC_PRODUCTION_AUDIT_FINAL_QUERIES_V3.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_RBAC_PRODUCTION_AUDIT_FINAL_QUERIES_V3.md)  
**Verified Local Tooling:** `OpenSSL 4.1.0`, `/usr/bin/python3` (`hashlib`, `hmac`, `secrets`, `os`, `fcntl`, `struct`, `json`), `bash`  
**Verified Host Tooling:** `/usr/bin/mariadb-dump` (`12.3.4-MariaDB, client 10.20`), `/usr/bin/mariadb` (`12.3.4-MariaDB, client 15.2`)  
**Status:** **PREPARATION & SPECIFICATION ONLY — ZERO SCRIPTS EXECUTED / ZERO DB ACCESS / ZERO EXPORTS OR IMPORTS**

---

## 1. Security Scope, Production Preservation & Data Classification

- **Exact 10-Table Scope Only:** `tenants`, `users`, `stores`, `user_stores`, `roles`, `permissions`, `model_has_roles`, `model_has_permissions`, `role_has_permissions`, `migrations`.
- **Production Immutability:** `u776743488_pos` receives strictly read-only `SELECT` (or owner hPanel native export). Zero `INSERT`, `UPDATE`, `DELETE`, `ALTER`, `DROP`, `TRUNCATE`, or `.env` reads may occur on `u776743488_pos`.
- **Sanitized Data Classification (`Requirement 9`):**
  Even after PII fields on `users`, `stores`, and `tenants` are scrubbed (`unsanitized_*_cnt = 0`), **sanitized SQL and audit staging data are NOT non-sensitive**. They still disclose tenant identifiers, user IDs, account statuses, store ownership structures, role hierarchies, permission mappings, and applied migration history. Accordingly, sanitized SQL, Docker staging volumes, logs, `stderr`, temporary files, and key material remain strictly confidential (`chmod 700`/`600`, FileVault-protected, never placed in web/app/Git/`/tmp` paths, and shredded/deleted immediately after Gate 5).

---

## 2. Canonical Authenticated Envelope & Cryptographic Design (`Requirements 1–6`)

### 2.1 Explicit 16-Byte IV + Independent HKDF-SHA256 Keys

1. **Master Key (`master.key`):** `32` CSPRNG bytes (`secrets.token_bytes(32)`) created once per audit session via `umask 077` (`chmod 400` after write). Never reused across runs; never passed via CLI arguments or interpolated into Python source.
2. **Per-Export Randomness:**
   - `export_salt = secrets.token_bytes(16)` (`16` CSPRNG bytes).
   - `iv = secrets.token_bytes(16)` (`16` CSPRNG explicit CBC IV bytes).
3. **HKDF-SHA256 (RFC 5869 Extract + Expand):**
   - `PRK = HMAC-SHA256(salt=export_salt, key=master_key)`
   - **`K_enc`** `= HMAC-SHA256(PRK, b"stockmate-rbac-audit-v5-aes256cbc-enc\x01")` (`32` bytes). Supplied to `OpenSSL 4.1.0` solely via anonymous kernel pipe (`-pass fd:<r_fd>`, using `-aes-256-cbc -pbkdf2 -iter 100000 -md sha256 -nosalt -pass fd:<r_fd> -iv <iv_hex>`). Because `K_enc` is freshly HKDF-derived per export with 16-byte CSPRNG `export_salt`, and `-iv <iv_hex>` sets the explicit 16-byte CSPRNG IV (verified on `OpenSSL 4.1.0`), both the AES key and 16-byte IV are unique per export with zero CLI secret exposure (`iv_hex` is public authenticated nonce metadata).
   - **`K_mac`** `= HMAC-SHA256(PRK, b"stockmate-rbac-audit-v5-hmacsha256-mac\x01")` (`32` bytes). Remains strictly inside Python memory; never touches disk or `openssl`.

### 2.2 Canonical Authenticated Envelope (`manifest.json` + Binary Transcript)

Both export sealing and pre-decryption verification compute the identical byte-exact canonical transcript (`canonical_aad || ciphertext`):

```python
CANONICAL_HEADER_SPEC = {
    "format": "stockmate-rbac-audit-envelope",
    "version": 5,
    "cipher": "AES-256-CBC-HMAC-SHA256-EtM",
    "compression": "gzip",
    "kdf_master": "HKDF-SHA256",
    "kdf_enc_subkey_info": "stockmate-rbac-audit-v5-aes256cbc-enc",
    "kdf_mac_subkey_info": "stockmate-rbac-audit-v5-hmacsha256-mac",
    "kdf_openssl": "PBKDF2-HMAC-SHA256",
    "kdf_openssl_md": "sha256",
    "kdf_openssl_iter": 100000,
    # + per-export fields:
    # "export_salt_hex": <32 lowercase hex chars>,
    # "iv_hex": <32 lowercase hex chars>,
    # "ciphertext_bytes": <exact int >= 16 and % 16 == 0>,
}
# Canonical binary prefix:
#   b"STOCKMATE-AUDIT-V5|"
#   + struct.pack(">I", len(canonical_json_bytes))
#   + canonical_json_bytes   # json.dumps(..., sort_keys=True, separators=(",", ":")).encode("utf-8")
#   + struct.pack(">Q", ciphertext_bytes)
# Followed immediately in HMAC-SHA256(K_mac, ...) by every byte of ciphertext (.enc).
```

### 2.3 Strict Pre-Decryption Validation & Single-FD TOCTOU Elimination

Before any `openssl enc -d`, `gzip`, SQL check, or `mariadb` process is spawned:
1. Open manifest and ciphertext with `os.O_RDONLY | O_NOFOLLOW` (rejects symlinks) and verify regular files (`stat.S_ISREG`).
2. **Strict Schema Validation:** Reject unknown/missing manifest keys (`set(manifest.keys()) != EXPECTED_KEYS`); verify exact hardcoded types and constants (`type(manifest["version"]) is int and == 5`, `cipher == "AES-256-CBC-HMAC-SHA256-EtM"`, `compression == "gzip"`, `kdf_master == "HKDF-SHA256"`, `kdf_enc_subkey_info`, `kdf_mac_subkey_info`, `kdf_openssl == "PBKDF2-HMAC-SHA256"`, `kdf_openssl_md == "sha256"`, `type(kdf_openssl_iter) is int and == 100000`); regex-validate `export_salt_hex` (`^[0-9a-f]{32}$`), `iv_hex` (`^[0-9a-f]{32}$`), `hmac_sha256` (`^[0-9a-f]{64}$`); validate `type(ciphertext_bytes) is int`, `>= 16`, and `% 16 == 0`.
3. **Single-FD Verify-Then-Rewind (`Requirement 6`):** Stream ciphertext solely from open descriptor `enc_fd`, verify `bytes_read == os.fstat(enc_fd).st_size == manifest["ciphertext_bytes"]`, verify `hmac.compare_digest(computed_mac_hex, manifest["hmac_sha256"])`. Only if `True`: `os.lseek(enc_fd, 0, os.SEEK_SET)` and pass **`stdin=enc_fd`** directly to `openssl enc -d`. Zero path re-open TOCTOU.
4. **Atomic Bundle Promotion (`Requirement 6`):** Export writes `.enc` and `.manifest.json` inside `export_sealed.tmp/`, `fsync`s both files, sets `0400` on both files and `0500` on `export_sealed.tmp/`, then executes `os.replace("export_sealed.tmp", "export_sealed")` so ciphertext + manifest appear together as an immutable read-only pair.

---

## 3. Shared Python Crypto Module Specification (`audit_crypto_v5.py`)

Keep cleanly inside `$STAGE_DIR/audit_crypto_v5.py` (`chmod 700` dir, `0600` file, outside Git/app/web/`/tmp`). Reads paths solely via `os.environ["STAGE_DIR"]` — zero shell variable interpolation (`Requirement 7`).

```python
#!/usr/bin/env python3
"""Canonical HKDF-SHA256 + AES-256-CBC + HMAC-SHA256 Encrypt-then-MAC helper (V5)."""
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

FIXED_ENVELOPE = {
    "format": "stockmate-rbac-audit-envelope",
    "version": 5,
    "cipher": "AES-256-CBC-HMAC-SHA256-EtM",
    "compression": "gzip",
    "kdf_master": "HKDF-SHA256",
    "kdf_enc_subkey_info": "stockmate-rbac-audit-v5-aes256cbc-enc",
    "kdf_mac_subkey_info": "stockmate-rbac-audit-v5-hmacsha256-mac",
    "kdf_openssl": "PBKDF2-HMAC-SHA256",
    "kdf_openssl_md": "sha256",
    "kdf_openssl_iter": 100000,
}

EXPECTED_MANIFEST_KEYS = frozenset(
    set(FIXED_ENVELOPE.keys()) | {"export_salt_hex", "iv_hex", "ciphertext_bytes", "hmac_sha256"}
)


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
    fd = open_regular_readonly(stage_dir / "master.key")
    try:
        st = os.fstat(fd)
        if (st.st_mode & 0o077) != 0:
            raise ValueError("ABORT: master.key permissions must not grant group/other access")
        key = os.read(fd, 64)
        if len(key) < 32:
            raise ValueError("ABORT: master.key shorter than 32 bytes")
        return key
    finally:
        os.close(fd)


def hkdf_derive(master_key: bytes, export_salt: bytes) -> tuple[bytes, bytes]:
    if len(export_salt) != 16:
        raise ValueError("ABORT: export_salt must be exactly 16 bytes")
    prk = hmac.new(export_salt, master_key, hashlib.sha256).digest()
    k_enc = hmac.new(
        prk, FIXED_ENVELOPE["kdf_enc_subkey_info"].encode("ascii") + b"\x01", hashlib.sha256
    ).digest()
    k_mac = hmac.new(
        prk, FIXED_ENVELOPE["kdf_mac_subkey_info"].encode("ascii") + b"\x01", hashlib.sha256
    ).digest()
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
        raise ValueError("ABORT: invalid ciphertext_bytes (must be int >= 16 and AES block-aligned)")
    if not isinstance(manifest["hmac_sha256"], str) or not HEX64_RE.fullmatch(manifest["hmac_sha256"]):
        raise ValueError("ABORT: invalid hmac_sha256 format")
    return manifest


def canonical_aad_bytes(manifest_or_header: dict) -> bytes:
    header_obj = {k: manifest_or_header[k] for k in FIXED_ENVELOPE}
    header_obj["export_salt_hex"] = manifest_or_header["export_salt_hex"]
    header_obj["iv_hex"] = manifest_or_header["iv_hex"]
    header_obj["ciphertext_bytes"] = manifest_or_header["ciphertext_bytes"]
    cjson = json.dumps(header_obj, sort_keys=True, separators=(",", ":")).encode("utf-8")
    return b"STOCKMATE-AUDIT-V5|" + struct.pack(">I", len(cjson)) + cjson + struct.pack(">Q", header_obj["ciphertext_bytes"])


def authenticate_and_rewind_bundle(stage_dir: pathlib.Path) -> tuple[int, bytes, dict]:
    """Validate manifest, verify HMAC-SHA256 on single open FD, rewind FD to 0, return (enc_fd, k_enc, manifest)."""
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
        if total != expected_len:
            raise ValueError("ABORT: ciphertext stream byte count mismatch")
        if not hmac.compare_digest(mac.hexdigest(), manifest["hmac_sha256"]):
            raise ValueError("ABORT: HMAC-SHA256 authentication failed")

        os.lseek(enc_fd, 0, os.SEEK_SET)
        return enc_fd, k_enc, manifest
    except Exception:
        os.close(enc_fd)
        raise
```

---

## 4. Complete Fail-Closed Lifecycle Scripts (`Requirement 8`)

> **Mandatory Script Preamble:** Every script starts with `#!/usr/bin/env bash`, `set -Eeuo pipefail`, `set +x`, `unset HISTFILE`, `set +o history`, `umask 077`, rejects unsafe paths (`StockMate_Final`, `pos_ddgbd_app`, `public_html`, `/tmp`), and never embeds passwords, keys, or shell variables inside Python code. **Do not execute during preparation.**

### 4.1 `01_init_stage_and_key.sh` — Isolated Staging Directory & CSPRNG Master Key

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

mkdir -p "$STAGE_DIR"
chmod 700 "$STAGE_DIR"

if command -v fdesetup >/dev/null 2>&1; then
  fdesetup status | grep -q "FileVault is On" || { echo "ABORT: FileVault must be On for local staging" >&2; exit 1; }
fi

STAGE_DIR="$STAGE_DIR" python3 - <<'PYEOF'
import os, pathlib, secrets
stage = pathlib.Path(os.environ["STAGE_DIR"])
key_path = stage / "master.key"
if key_path.exists():
    raise SystemExit("ABORT: master.key already exists; generate a fresh key dir per audit run")
fd = os.open(key_path, os.O_WRONLY | os.O_CREAT | os.O_EXCL, 0o400)
try:
    os.write(fd, secrets.token_bytes(32))
    os.fsync(fd)
finally:
    os.close(fd)
print("INIT_OK")
PYEOF
```

### 4.2 `02_export_and_seal.sh` — Source Export, Encrypt-then-MAC & Atomic Bundle Promotion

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

test -r "$STAGE_DIR/master.key"
test -r "$STAGE_DIR/audit_crypto_v5.py"

STAGE_DIR="$STAGE_DIR" PYTHONPATH="$STAGE_DIR" python3 - <<'PYEOF'
import hmac, hashlib, json, os, pathlib, secrets, shutil, subprocess, sys
from audit_crypto_v5 import FIXED_ENVELOPE, canonical_aad_bytes, hkdf_derive, load_master_key

stage = pathlib.Path(os.environ["STAGE_DIR"])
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

remote_cmd = (
    "mariadb-dump --defaults-file=/home/u776743488/.my_rbac_src_ro.cnf "
    "--defaults-group-suffix=_src_ro "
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
            [
                "openssl", "enc", "-aes-256-cbc", "-pbkdf2", "-iter", "100000",
                "-md", "sha256", "-nosalt", "-pass", f"fd:{r_fd}", "-iv", iv.hex(),
            ],
            stdin=p_gzip.stdout, stdout=enc_out_fd, stderr=subprocess.DEVNULL, pass_fds=(r_fd,),
        )
    finally:
        os.close(enc_out_fd)
    p_gzip.stdout.close()

    os.write(w_fd, k_enc.hex().encode("ascii") + b"\n")
    os.close(w_fd); w_fd = -1
    os.close(r_fd); r_fd = -1

    rc_enc = p_enc.wait()
    rc_gzip = p_gzip.wait()
    rc_ssh = p_ssh.wait()
finally:
    for fd in (r_fd, w_fd):
        if fd >= 0:
            os.close(fd)
    for p in (p_enc, p_gzip, p_ssh):
        if p is not None and p.poll() is None:
            p.terminate(); p.wait()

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
os.replace(bundle_tmp, bundle_final)  # Atomic directory swap publishes immutable .enc + .manifest together
print(f"SEAL_OK bytes={ct_bytes}")
PYEOF
```

### 4.3 `03_verify_and_precheck.sh` — Single-FD Constant-Time Auth + In-Memory Stream Verification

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
from audit_crypto_v5 import authenticate_and_rewind_bundle

stage = pathlib.Path(os.environ["STAGE_DIR"])
enc_fd, k_enc, manifest = authenticate_and_rewind_bundle(stage)  # Aborts before decryption on ANY mismatch

expected_tables = {
    "tenants", "users", "stores", "user_stores", "roles",
    "permissions", "model_has_roles", "model_has_permissions",
    "role_has_permissions", "migrations",
}
r_fd, w_fd = os.pipe()
found_tables = set()
saw_completed = False
saw_use_or_create_db = False
p_dec = p_gunzip = None
try:
    p_dec = subprocess.Popen(
        [
            "openssl", "enc", "-d", "-aes-256-cbc", "-pbkdf2", "-iter", "100000",
            "-md", "sha256", "-nosalt", "-pass", f"fd:{r_fd}", "-iv", manifest["iv_hex"],
        ],
        stdin=enc_fd, stdout=subprocess.PIPE, stderr=subprocess.DEVNULL, pass_fds=(r_fd,),
    )
    p_gunzip = subprocess.Popen(["gzip", "-dc"], stdin=p_dec.stdout, stdout=subprocess.PIPE, stderr=subprocess.DEVNULL)
    p_dec.stdout.close()
    os.write(w_fd, k_enc.hex().encode("ascii") + b"\n")
    os.close(w_fd); w_fd = -1
    os.close(r_fd); r_fd = -1

    for raw_line in p_gunzip.stdout:
        line = raw_line.decode("utf-8", errors="replace")
        if line.startswith("CREATE TABLE `"):
            found_tables.add(line.split("`")[1])
        elif line.startswith("CREATE DATABASE ") or line.startswith("USE `"):
            saw_use_or_create_db = True
        elif "-- Dump completed" in line:
            saw_completed = True

    rc_gz = p_gunzip.wait()
    rc_dec = p_dec.wait()
finally:
    os.close(enc_fd)
    for fd in (r_fd, w_fd):
        if fd >= 0:
            os.close(fd)

if rc_dec != 0 or rc_gz != 0 or not saw_completed or saw_use_or_create_db or found_tables != expected_tables:
    sys.exit(f"ABORT: post-auth stream validation failed (dec={rc_dec}, gz={rc_gz}, completed={saw_completed}, tables={sorted(found_tables)})")
print("AUTH_AND_STREAM_OK tables=10")
PYEOF
```

### 4.4 `04_local_docker_import.sh` — Ephemeral RAM-Backed Local Container & Authenticated Import

Uses `--tmpfs /var/lib/mysql:rw,noexec,nosuid,size=512m` so staging InnoDB tables stay inside ephemeral container memory (never written to host disk volumes) and captures `mariadb` `stderr` safely so SQL error messages cannot echo raw production row values to terminal logs.

```bash
#!/usr/bin/env bash
set -Eeuo pipefail
set +x
unset HISTFILE 2>/dev/null || true
set +o history 2>/dev/null || true
umask 077

STAGE_DIR="${1:?Usage: 04_local_docker_import.sh <STAGE_DIR>}"
CONTAINER="stockmate_rbac_stage_tmp"

cleanup_container() {
  docker rm -f -v "$CONTAINER" >/dev/null 2>&1 || true
}
trap cleanup_container ERR INT TERM

docker rm -f -v "$CONTAINER" >/dev/null 2>&1 || true
docker run -d --name "$CONTAINER" \
  -e MARIADB_ALLOW_EMPTY_ROOT_PASSWORD=1 \
  -e MARIADB_DATABASE=rbac_sanitize_stage \
  --tmpfs /var/lib/mysql:rw,noexec,nosuid,size=512m \
  --network none \
  mariadb:12.3 >/dev/null

for _ in $(seq 1 30); do
  docker exec "$CONTAINER" mariadb -e "SELECT 1" >/dev/null 2>&1 && break
  sleep 1
done
docker exec "$CONTAINER" mariadb -e "SELECT 1" >/dev/null 2>&1

STAGE_DIR="$STAGE_DIR" CONTAINER="$CONTAINER" PYTHONPATH="$STAGE_DIR" python3 - <<'PYEOF'
import os, pathlib, re, subprocess, sys
from audit_crypto_v5 import authenticate_and_rewind_bundle

stage = pathlib.Path(os.environ["STAGE_DIR"])
container = os.environ["CONTAINER"]
enc_fd, k_enc, manifest = authenticate_and_rewind_bundle(stage)  # Single-FD MAC check BEFORE decrypt/import

r_fd, w_fd = os.pipe()
p_dec = p_gz = p_db = None
try:
    p_dec = subprocess.Popen(
        [
            "openssl", "enc", "-d", "-aes-256-cbc", "-pbkdf2", "-iter", "100000",
            "-md", "sha256", "-nosalt", "-pass", f"fd:{r_fd}", "-iv", manifest["iv_hex"],
        ],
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
    os.close(w_fd); w_fd = -1
    os.close(r_fd); r_fd = -1

    _, err_db = p_db.communicate()
    rc_db = p_db.returncode
    rc_gz = p_gz.wait()
    rc_dec = p_dec.wait()
finally:
    os.close(enc_fd)
    for fd in (r_fd, w_fd):
        if fd >= 0:
            os.close(fd)

if rc_dec != 0 or rc_gz != 0 or rc_db != 0:
    # Filter MariaDB stderr to numeric error code only (never echo raw row data in terminal/logs)
    codes = re.findall(r"ERROR \d+", err_db.decode("utf-8", errors="replace"))
    sys.exit(f"ABORT: local staging import failed (dec={rc_dec}, gz={rc_gz}, db={rc_db}, codes={codes})")
print("LOCAL_STAGE_IMPORT_OK")
PYEOF
```

### 4.5 `05_sanitize_and_export.sh` — Guarded Sanitization & Re-Encrypted/Protected Output

```bash
#!/usr/bin/env bash
set -Eeuo pipefail
set +x
unset HISTFILE 2>/dev/null || true
set +o history 2>/dev/null || true
umask 077

STAGE_DIR="${1:?Usage: 05_sanitize_and_export.sh <STAGE_DIR>}"
CONTAINER="stockmate_rbac_stage_tmp"
OUT_SQL="$STAGE_DIR/rbac_10_tables_sanitized.sql"
TMP_SQL="$STAGE_DIR/rbac_10_tables_sanitized.sql.tmp"

cleanup_sql() {
  rm -f "$TMP_SQL" "$STAGE_DIR/.sanitize_err.tmp"
}
trap cleanup_sql ERR INT TERM

# 1. Anti-confusion guard inside isolated local container
GUARD_OUT=$(docker exec "$CONTAINER" mariadb -N -B rbac_sanitize_stage -e "
  SELECT CONCAT(
    DATABASE(), '|',
    (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('sales','purchases','expenses','customers','personal_access_tokens','settings')), '|',
    (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE())
  );")
test "$GUARD_OUT" = "rbac_sanitize_stage|0|10"

# 2. Pre-sanitization nullability & sentinel collision guard
COLLISION_CNT=$(docker exec "$CONTAINER" mariadb -N -B rbac_sanitize_stage -e "
  SELECT (SELECT COUNT(*) FROM users WHERE email LIKE 'audit_user_%@sanitized.local')
       + (SELECT COUNT(*) FROM tenants WHERE store_id LIKE 'audit_tenant_%');")
test "$COLLISION_CNT" = "0"

# 3. Execute atomic sanitization transaction (error output suppressed to numeric error codes)
docker exec -i "$CONTAINER" mariadb rbac_sanitize_stage >/dev/null 2>"$STAGE_DIR/.sanitize_err.tmp" <<'SQL' || { grep -oE 'ERROR [0-9]+' "$STAGE_DIR/.sanitize_err.tmp" >&2 || true; rm -f "$STAGE_DIR/.sanitize_err.tmp"; exit 1; }
START TRANSACTION;
UPDATE users SET
  first_name = CONCAT('User_', CAST(id AS CHAR)),
  last_name = NULL,
  email = CONCAT('audit_user_', CAST(id AS CHAR), '@sanitized.local'),
  phone = NULL,
  region = NULL,
  password = '$2y$10$SANITIZEDAUDITONLYHASH0000000000000000000000000000000',
  remember_token = NULL,
  email_verified_at = NULL;
UPDATE stores SET
  name = CONCAT('Store_', CAST(id AS CHAR)),
  display_name = NULL, logo_path = NULL, description = NULL,
  phone = NULL, alt_phone = NULL, email = NULL, website = NULL,
  address_line = NULL, holding_number = NULL, area = NULL, city = NULL,
  postal_code = NULL, country = NULL, business_registration_number = NULL,
  bin_vat_number = NULL, tin_number = NULL,
  invoice_header_text = NULL, invoice_footer_text = NULL;
UPDATE tenants SET
  store_id = CONCAT('audit_tenant_', SHA2(CAST(id AS CHAR), 256)),
  data = NULL;
COMMIT;
SQL
rm -f "$STAGE_DIR/.sanitize_err.tmp"

# 4. Verify zero unsanitized rows remain before export
UNSAN=$(docker exec "$CONTAINER" mariadb -N -B rbac_sanitize_stage -e "
  SELECT
    (SELECT COUNT(*) FROM users WHERE first_name <> CONCAT('User_', CAST(id AS CHAR)) OR last_name IS NOT NULL OR email <> CONCAT('audit_user_', CAST(id AS CHAR), '@sanitized.local') OR phone IS NOT NULL OR region IS NOT NULL OR remember_token IS NOT NULL OR email_verified_at IS NOT NULL OR password <> '\$2y\$10\$SANITIZEDAUDITONLYHASH0000000000000000000000000000000')
    + (SELECT COUNT(*) FROM stores WHERE name <> CONCAT('Store_', CAST(id AS CHAR)) OR display_name IS NOT NULL OR logo_path IS NOT NULL OR description IS NOT NULL OR phone IS NOT NULL OR alt_phone IS NOT NULL OR email IS NOT NULL OR website IS NOT NULL OR address_line IS NOT NULL OR holding_number IS NOT NULL OR area IS NOT NULL OR city IS NOT NULL OR postal_code IS NOT NULL OR country IS NOT NULL OR business_registration_number IS NOT NULL OR bin_vat_number IS NOT NULL OR tin_number IS NOT NULL OR invoice_header_text IS NOT NULL OR invoice_footer_text IS NOT NULL)
    + (SELECT COUNT(*) FROM tenants WHERE data IS NOT NULL OR store_id <> CONCAT('audit_tenant_', SHA2(CAST(id AS CHAR), 256)));")
test "$UNSAN" = "0"

# 5. Export strictly sanitized 10 tables locally (chmod 600; treated as confidential ACL topology, NEVER non-sensitive)
docker exec "$CONTAINER" mariadb-dump \
  --single-transaction --quick --no-tablespaces --no-create-db --create-options \
  --skip-triggers --skip-routines --skip-events --skip-gtid --hex-blob \
  --default-character-set=utf8mb4 \
  rbac_sanitize_stage \
  tenants users stores user_stores roles permissions \
  model_has_roles model_has_permissions role_has_permissions migrations > "$TMP_SQL"

test "$(grep -c '^CREATE TABLE `' "$TMP_SQL")" = "10"
chmod 600 "$TMP_SQL"
mv -f "$TMP_SQL" "$OUT_SQL"
echo "SANITIZED_EXPORT_OK"
```

> **Optional Explicit `ROW_FORMAT` Alignment:** Before exporting `$OUT_SQL` in step 5, if `T0` metadata showed any of the 10 tables using a non-default `ROW_FORMAT` (e.g., `Compact`/`Redundant`), execute `ALTER TABLE <tbl> ROW_FORMAT=<T0_ROW_FORMAT>;` inside `rbac_sanitize_stage` first, then export `$OUT_SQL`.

### 4.6 `06_upload_lock_and_verify.sh` — Sanitized-Only Upload, `Read only` Lock & 3-Way Parity Gate

```bash
#!/usr/bin/env bash
set -Eeuo pipefail
set +x
unset HISTFILE 2>/dev/null || true
set +o history 2>/dev/null || true
umask 077

STAGE_DIR="${1:?Usage: 06_upload_lock_and_verify.sh <STAGE_DIR>}"
SAN_SQL="$STAGE_DIR/rbac_10_tables_sanitized.sql"
test -r "$SAN_SQL"
test "$(grep -c '^CREATE TABLE `' "$SAN_SQL")" = "10"

# 1. Pre-load guard against u776743488_pos_audit via temporary owner audit_stage_rw option file (chmod 600)
#    CRITICAL: u776743488_pos_audit user must NEVER hold privileges on u776743488_pos, and DB must start empty (0 tables).
PRE_GUARD=$(ssh -o BatchMode=yes hostinger-stockmate \
  "mariadb --defaults-file=/home/u776743488/.my_rbac_audit_rw.cnf --defaults-group-suffix=_audit_rw -N -B -e \"SELECT CONCAT(DATABASE(), '|', (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()));\"")
test "$PRE_GUARD" = "u776743488_pos_audit|0"

# 2. Stream sanitized SQL over SSH directly into u776743488_pos_audit (zero SQL file saved on Hostinger disk!)
ssh -o BatchMode=yes hostinger-stockmate \
  "mariadb --defaults-file=/home/u776743488/.my_rbac_audit_rw.cnf --defaults-group-suffix=_audit_rw --default-character-set=utf8mb4 u776743488_pos_audit" \
  < "$SAN_SQL"

# 3. Remove temporary RW option file immediately; owner now switches <ACTUAL_HPANEL_AUDIT_DB_USER> to hPanel "Read only"
ssh -o BatchMode=yes hostinger-stockmate "rm -f /home/u776743488/.my_rbac_audit_rw.cnf"
echo "ACTION_REQUIRED: Switch <ACTUAL_HPANEL_AUDIT_DB_USER> on u776743488_pos_audit to 'Read only' in hPanel and configure chmod 600 ~/.my_rbac_ro.cnf, then run READ-ONLY parity gate."
```

*(Following hPanel `Read only` lock, run V4/V2 Section 7.1–7.2 `SELECT`-only verification via `/home/u776743488/.my_rbac_ro.cnf` verifying `SHOW GRANTS` = `SELECT`-only on `u776743488_pos_audit.*`, `non_rbac_prod_tables_cnt = 0`, `exact_10_rbac_tables_cnt = 10`, `unsanitized_*_cnt = 0`, and 3-way `T0`/DDL/Audit `ENGINE`, `ROW_FORMAT`, `TABLE_COLLATION`, `STATISTICS` signatures, FK `UPDATE_RULE`/`DELETE_RULE`, and row counts.)*

### 4.7 `07_cleanup_and_recover.sh` — Complete Idempotent Cleanup & Recovery

```bash
#!/usr/bin/env bash
set -Eeuo pipefail
set +x
unset HISTFILE 2>/dev/null || true
set +o history 2>/dev/null || true
umask 077

STAGE_DIR="${1:?Usage: 07_cleanup_and_recover.sh <STAGE_DIR>}"

# 1. Local Docker container & tmpfs cleanup
docker rm -f -v stockmate_rbac_stage_tmp >/dev/null 2>&1 || true

# 2. Local staging files (make immutable bundle writable first, then remove all keys, ciphertexts, sanitized SQL, temp files)
if [ -d "$STAGE_DIR" ]; then
  chmod -R u+rwX "$STAGE_DIR" 2>/dev/null || true
  rm -rf "$STAGE_DIR"
fi

# 3. Remote SSH credential files (zero DB files exist on Hostinger under streaming workflow)
ssh -o BatchMode=yes hostinger-stockmate \
  "rm -f /home/u776743488/.my_rbac_src_ro.cnf /home/u776743488/.my_rbac_audit_rw.cnf /home/u776743488/.my_rbac_ro.cnf"

# 4. Verify local & remote absence; remind owner to delete u776743488_pos_audit in hPanel and revoke src_ro user if created
test ! -e "$STAGE_DIR"
ssh -o BatchMode=yes hostinger-stockmate \
  "test ! -e /home/u776743488/.my_rbac_src_ro.cnf && test ! -e /home/u776743488/.my_rbac_audit_rw.cnf && test ! -e /home/u776743488/.my_rbac_ro.cnf"
echo "LOCAL_AND_SSH_CLEANUP_OK (Confirm u776743488_pos_audit deleted in hPanel and Profile 1 user dropped if VPS)"
```

> **SSD/Backup Boundary:** Deleting `$STAGE_DIR` (`rm -rf`) unlinks files and removes keys, **but does not guarantee physical block erasure** on SSD wear-leveling, APFS snapshots/Time Machine, or Hostinger automated platform backups. That is why raw production SQL must stay encrypted-only with `FileVault` active, zero unencrypted files may touch Hostinger disk, and `master.key` must be destroyed once `04`/`05` completes.

**Failure Recovery Procedures:**
- **Interrupted Export (`02`):** `ERR` trap removes `export_sealed.tmp`; `export_sealed` is never created; remove `.my_rbac_src_ro.cnf` and re-run fresh export.
- **Auth/Precheck Failure (`03`):** Decryption/gunzip/import never runs; quarantine or delete `STAGE_DIR`, confirm `master.key`, re-export fresh snapshot.
- **Local Docker Import/Sanitize Failure (`04`/`05`):** Container destroyed via `ERR` trap + `07`; zero impact on `u776743488_pos` or `u776743488_pos_audit`.
- **Hostinger Upload or 3-Way Parity Failure (`06`):** Do not patch ad-hoc or proceed with audit; delete disposable `u776743488_pos_audit` in hPanel (`Databases`), fix DDL/`ROW_FORMAT` in staging, and re-run `06`.

---

## 5. Mandatory Negative Verification Tests (`Requirement 10` — Specification Only, Not Executed)

Before authorizing real audit data under V5, run these `10` negative tests **strictly against synthetic non-production fixtures inside a disposable local test directory** (must ALL abort non-zero before decryption/import):

| # | Tamper / Failure Scenario | Injection Method | Expected Fail-Closed Outcome (`PASS` Criteria) |
|---|---|---|---|
| **T1** | Altered manifest `"format"` or `"version"` | Change `"version"` to `4` or `true` (`bool`) or `"format"` | `validate_manifest()` raises `ValueError`; exits `!= 0` before `openssl`. |
| **T2** | Altered manifest `"cipher"` identifier | Change `"cipher"` to `"AES-128-ECB"` | `validate_manifest()` raises `ValueError`; `canonical_aad_bytes` mismatch; exits `!= 0` before `openssl`. |
| **T3** | Altered KDF identifiers or parameters | Change `"kdf_openssl_iter"` (`1000` or `true`) or `"kdf_master"` / info strings | `validate_manifest()` rejects type/value; MAC mismatch; exits `!= 0` before `openssl`. |
| **T4** | Altered or invalid `export_salt_hex` | Flip 1 hex char, uppercase, or shorten to 30 hex chars | Regex rejects bad format OR `k_mac` + `canonical_aad` change fails `compare_digest`; exits `!= 0` before `openssl`. |
| **T5** | Altered or invalid `iv_hex` | Flip 1 hex char or shorten to 30 hex chars | Regex rejects OR `canonical_aad` change fails `compare_digest`; exits `!= 0` before `openssl`. |
| **T6** | Altered `ciphertext_bytes` length field | Modify `"ciphertext_bytes"` by `+16` or set non-multiple of 16 / `true` | `validate_manifest()` / `st.st_size != expected_len` aborts before MAC and before `openssl`. |
| **T7** | Altered ciphertext byte inside `.enc` | Flip 1 bit at offset `0` or middle of `rbac_10_tables_raw.sql.gz.enc` | `hmac.compare_digest` returns `False`; exits `!= 0` before `openssl enc -d`. |
| **T8** | Truncated `.enc` file | Truncate last 16 bytes of `.enc` (with or without editing `"ciphertext_bytes"`) | `st.st_size != expected_len` AND `hmac.compare_digest` fail; exits `!= 0` before `openssl`. |
| **T9** | Appended bytes to `.enc` file | Append `\x00`x16 to `.enc` | `st.st_size != expected_len` AND `hmac.compare_digest` fail; exits `!= 0` before `openssl`. |
| **T10** | Interrupted export pipeline | Simulate upstream dump failure (`false \| gzip \| openssl`), `gzip` failure, or `SIGINT` mid-stream | `02` detects `rc_ssh != 0` / `rc_gzip != 0` / `ERR` trap, deletes `export_sealed.tmp`, and `export_sealed` never exists. |

---

*Strictly prepared as a planning and cryptographic specification. Zero scripts executed, zero DB connections, zero exports/imports, zero DB/user creations, zero `GRANT`s, zero `.env`/credential reads, and zero source/migration/Git changes occurred. Local branch `fix/profit-calculation-and-user-role` and `HEAD` `69d79b7d579c14450138bf62db176d45f99558bf` remain preserved.*
