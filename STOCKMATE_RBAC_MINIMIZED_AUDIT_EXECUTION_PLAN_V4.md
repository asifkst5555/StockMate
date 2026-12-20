# STOCKMATE — V3 SECURITY REVIEW & V4 AUTHENTICATED-PIPELINE EXECUTION PLAN

**Project:** `/Users/macminim4/Projects/StockMate_Final`  
**Branch:** `fix/profit-calculation-and-user-role`  
**Baseline HEAD:** `69d79b7d579c14450138bf62db176d45f99558bf`  
**Reviewed Document:** [STOCKMATE_RBAC_MINIMIZED_AUDIT_EXECUTION_PLAN_V3.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_RBAC_MINIMIZED_AUDIT_EXECUTION_PLAN_V3.md)  
**Target Audit SQL Package:** [STOCKMATE_RBAC_PRODUCTION_AUDIT_FINAL_QUERIES_V3.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_RBAC_PRODUCTION_AUDIT_FINAL_QUERIES_V3.md)  
**Verified Local Tooling:** `OpenSSL 4.1.0`, `/usr/bin/python3` (`hashlib`, `hmac`, `secrets`, `os`), `bash`; `age` and `gpg` and Python `cryptography` absent  
**Verified Host Tooling:** `/usr/bin/mariadb-dump` (`12.3.4-MariaDB, client 10.20`), `/usr/bin/mariadb` (`12.3.4-MariaDB, client 15.2`)  
**Status:** **PREPARATION & REVIEW ONLY — V4 REQUIRED & CREATED — ZERO PRODUCTION ACCESS / SQL / EXPORTS / IMPORTS**

---

## 1. Security Review of V3 Execution Plan (`V4 Required = YES`)

| V3 Area Reviewed | Risk Severity | Review Verdict | Exact Security Defect Found in V3 |
|---|---|---|---|
| **1. Unauthenticated Ciphertext (`AES-256-CBC` only)** | **HIGH** | **`FAIL` in V3** | V3 Section 5.2 used `openssl enc -aes-256-cbc -pbkdf2 -iter 100000 -salt` with **no MAC/AEAD integrity tag**. Ciphertext tampering, silent truncation, bit-flips, or padding-oracle corruption before `gzip -dc \| mariadb` could go undetected. (`openssl enc` on `OpenSSL 4.1.0` does not support `aes-256-gcm`, and `age`/`gpg`/`cryptography` are absent locally, requiring explicit **AES-256-CBC Encrypt-then-MAC (`HMAC-SHA256`)** with independent HKDF keys.) |
| **2. Decryption & Import Without Pre-Verification** | **HIGH** | **`FAIL` in V3** | V3 Section 5.2/5.3 invoked `openssl enc -d \| gzip -dc \| tail` and `\| mariadb` without verifying ciphertext authenticity first. Unauthenticated bytes must never reach `openssl enc -d`, `gzip`, or `mariadb`. |
| **3. Pipeline Error Handling (`pipefail` & `PIPESTATUS`)** | **HIGH** | **`FAIL` in V3** | V3 Section 5.2 piped `ssh ... "mariadb-dump ..." \| gzip -c \| openssl enc ...` without `set -Eeuo pipefail`, `PIPESTATUS` checks, or atomic `.tmp` promotion. A dropped SSH session or mid-stream `mariadb-dump` crash could exit `0` from the downstream encryptor and leave truncated ciphertext treated as valid. |
| **4. Temporary File, Shell Log & Path Leakage Controls** | **MEDIUM** | **`CONDITIONAL` in V3** | V3 forbade Hostinger disk writes and web/Git paths, but did not enforce shell trace protection (`set +x`), history suppression (`unset HISTFILE`), anonymous kernel pipes (`-pass fd:<r>` vs static key file), or explicit `pwd`/destination path guards. |
| **5. Key Lifecycle, Permissions, Cleanup & Failure Recovery** | **MEDIUM** | **`CONDITIONAL` in V3** | V3 reused a single `enc.key` without HKDF domain separation, salt binding, explicit length authentication, partial-pipeline `ERR` trap cleanup, or MAC-failure abort workflow. |

**Review Determination:** **V4 is REQUIRED.** V2 and V3 remain preserved unchanged as historical audit revisions; V4 supersedes V3 for execution.

---

## 2. V4 Correction Scorecard

| # | Critical Correction Area | V4 Verdict | How V4 Resolves It |
|---|---|---|---|
| **1** | Authenticated encryption (AES-256-CBC Encrypt-then-MAC with `HMAC-SHA256` & independent KDF keys) | **`PASS`** | Replaces unauthenticated CBC with **HKDF-SHA256** (`RFC 5869`) domain-separated `K_enc` (`...aes256cbc-enc`) and `K_mac` (`...hmacsha256-mac`) derived from a 256-bit CSPRNG `master.key` + fresh 128-bit `export_salt`, authenticating header + `export_salt` + 64-bit `ciphertext_len` + full ciphertext bytes. |
| **2** | Verify authentication BEFORE decryption or DB import | **`PASS`** | Enforces mandatory pre-decryption Python verification (`actual_size == manifest.ciphertext_bytes` + constant-time `hmac.compare_digest` over full ciphertext) that aborts (`exit 1`) before `openssl enc -d`, `gzip -dc`, or `mariadb` ever executes. |
| **3** | Strict `pipefail` & atomic staging pipeline | **`PASS`** | Wraps execution in `#!/usr/bin/env bash` with `set -Eeuo pipefail` plus Python per-process exit verification (`rc_ssh`, `rc_gzip`, `rc_enc` all `== 0`), `ERR`/`INT`/`TERM` trap cleanup, `.tmp` atomic staging, and post-MAC in-stream footer + 10-table validation. |
| **4** | Zero unencrypted SQL on Hostinger storage, temp files, shell logs, or app dirs | **`PASS`** | Streams remote `mariadb-dump` strictly to stdout (zero `> file.sql`, `--result-file`, or `--tab`), decrypts solely over kernel pipes into isolated Docker MariaDB, disables shell xtrace/history (`set +x`, `unset HISTFILE`), enforces `chmod 700`/`600` (`umask 077`), and forbids app/Git/web/`/tmp` paths. |
| **5** | Key handling, permissions, cleanup & failure recovery | **`PASS`** | Uses kernel `os.pipe()` (`-pass fd:<r>`) verified against local `OpenSSL 4.1.0`, zero `-K`/`-iv`/`-pass pass:` CLI args, per-run fresh `master.key` + `export_salt`, complete teardown checklist (preserving SSD/backup caveats), and explicit abort/recovery runbook. |
| **6** | Inherited V3 access separation, anti-confusion & 3-way parity gates | **`CONDITIONAL`** | Retains V3 3-profile isolation (`src_ro`, local staging `audit_stage_rw`, `client_rbac_ro` with `<ACTUAL_HPANEL_AUDIT_DB_USER>`), anti-confusion guard, and 3-way `T0`/DDL/`Audit DB` parity block (`CONDITIONAL` solely because live DB/export execution is prohibited in this review-only phase). |

---

## 3. Authorized Scope & Non-Negotiable Safeguards

- **Exact 10 Tables Only:** `tenants`, `users`, `stores`, `user_stores`, `roles`, `permissions`, `model_has_roles`, `model_has_permissions`, `role_has_permissions`, `migrations`.
- **Zero Production Modification:** `u776743488_pos` receives strictly read-only `SELECT` (or owner native hPanel export). Zero `UPDATE`, `INSERT`, `DELETE`, `ALTER`, `DROP`, or `.env` reads may ever occur against `u776743488_pos`.
- **3-Profile Separation Preserved (from V3):**
  - **Profile 1 (`src_ro`):** Owner-only `SELECT` on `u776743488_pos` (or owner native hPanel 10-table export if 1-user-per-DB prevents secondary source user).
  - **Profile 2 (`audit_stage_rw`):** Isolated local disposable MariaDB container (`rbac_sanitize_stage`) for in-stream sanitization only -> exports sanitized-only SQL -> loads `u776743488_pos_audit`.
  - **Profile 3 (`client_rbac_ro`):** Hostinger hPanel `<ACTUAL_HPANEL_AUDIT_DB_USER>` locked to **Read only** (`SELECT` only on `` `u776743488_pos_audit`.* ``) in `/home/u776743488/.my_rbac_ro.cnf` (`chmod 600`).

---

## 4. Key Management & Encrypt-then-MAC Cryptographic Design

Because local `OpenSSL 4.1.0` `enc` does not support AEAD (`aes-256-gcm`) and `age` / `gpg` / Python `cryptography` are absent, V4 implements **standards-compliant Encrypt-then-MAC (`AES-256-CBC` + `HMAC-SHA256`)** using `OpenSSL 4.1.0` + `/usr/bin/python3` stdlib:

1. **Key Material Generation & Storage (Per Audit Session):**
   - Private staging directory outside app/Git/web/`/tmp`: e.g., `$STAGE_DIR="$HOME/.stockmate_audit_v4_private"` created under `umask 077` with **`chmod 700`** on a **FileVault-encrypted** local macOS volume.
   - Generate a fresh `256`-bit CSPRNG master key per audit run:
     ```bash
     umask 077
     python3 -c 'import secrets, pathlib; p=pathlib.Path("'"$STAGE_DIR"'/master.key"); p.write_bytes(secrets.token_bytes(32))'
     chmod 600 "$STAGE_DIR/master.key"
     ```
   - Never reuse `master.key` across different audit runs, never commit or copy it into `/Users/macminim4/Projects/StockMate_Final` or Hostinger, and never print it to stdout/logs.
2. **Domain-Separated HKDF-SHA256 Key Derivation (RFC 5869):**
   - Generate fresh `16`-byte random `export_salt = secrets.token_bytes(16)` per export.
   - `PRK = HMAC-SHA256(salt=export_salt, key=master_key)`
   - **`K_enc`** `= HMAC-SHA256(PRK, b"stockmate-rbac-audit-v4-aes256cbc-enc\x01")` (`32` bytes).
   - **`K_mac`** `= HMAC-SHA256(PRK, b"stockmate-rbac-audit-v4-hmacsha256-mac\x01")` (`32` bytes).
   - **Strict Key Separation:** `K_enc` is hex-encoded inside memory and supplied strictly via an anonymous kernel pipe (`os.pipe()` -> `openssl enc ... -pass fd:<r>`, verified working on local `OpenSSL 4.1.0`), **never** touching disk or CLI arguments (`ps`). `K_mac` stays strictly in Python memory (`hmac.new`) and is **never** shared with `openssl`.
3. **Encrypt-then-MAC Tag Construction (Over Salt, Length & Ciphertext):**
   - `ciphertext` = output of `openssl enc -aes-256-cbc -pbkdf2 -iter 100000 -salt -pass fd:<r>` (includes `Salted__<8-byte-salt>` + CBC blocks).
   - `auth_tag = HMAC-SHA256(K_mac, b"STOCKMATE-AUDIT-V4|" + export_salt + struct.pack(">Q", len(ciphertext)) + ciphertext)`.
   - Stored atomically only on zero-error completion as:
     - `rbac_10_tables_raw.sql.gz.enc` (`chmod 600`)
     - `rbac_10_tables_raw.manifest.json` (`chmod 600`, containing `{"version": 4, "export_salt_hex": ..., "ciphertext_bytes": ..., "hmac_sha256": ...}`).

---

## 5. Fail-Closed Export, Verify-Before-Decrypt & Leak-Free Sanitization Pipeline

### 5.1 Shell & Environment Hardening (Zero Logs / Zero Hostinger Disk Files)

Before running any gate script in `$STAGE_DIR`:
- `set +x` *(disable shell trace)* and `unset HISTFILE; set +o history` *(prevent shell history logging)*.
- Verify current path & `$STAGE_DIR` are **outside** `/Users/macminim4/Projects/StockMate_Final`, `/home/u776743488/pos_ddgbd_app`, `/home/u776743488/domains/ddgbd.com/public_html`, and `/tmp`.
- Remote Hostinger command uses stdout **exclusively** — **no** `> file`, **no** `--result-file`, **no** `--tab`.

### 5.2 Fail-Closed Streaming Export + Encrypt-then-MAC (`pipefail` Enforced)

```bash
#!/usr/bin/env bash
set -Eeuo pipefail
set +x
unset HISTFILE 2>/dev/null || true
umask 077

STAGE_DIR="${1:?Usage: export_and_seal.sh <STAGE_DIR>}"
TMP_ENC="$STAGE_DIR/rbac_10_tables_raw.sql.gz.enc.tmp"
FINAL_ENC="$STAGE_DIR/rbac_10_tables_raw.sql.gz.enc"
FINAL_MANIFEST="$STAGE_DIR/rbac_10_tables_raw.manifest.json"
PASS_KEY="$STAGE_DIR/master.key"

cleanup_fail() {
  rm -f "$TMP_ENC" "$FINAL_MANIFEST.tmp"
}
trap cleanup_fail ERR INT TERM

# Guard: never run inside Git repo or web/app paths
case "$PWD:$STAGE_DIR" in
  *"StockMate_Final"*|*"pos_ddgbd_app"*|*"public_html"*|*":/tmp"*)
    echo "ABORT: unsafe working or staging directory" >&2
    exit 1
    ;;
esac
test -s "$PASS_KEY"

# Python generates fresh export_salt, derives K_enc & K_mac via HKDF-SHA256,
# feeds K_enc via anonymous pipe fd (not argv/env/disk) to:
#   ssh hostinger-stockmate "mariadb-dump ... u776743488_pos <10 tables>" | gzip -c | openssl enc -pass fd:<r>
# checks strict pipefail/PIPESTATUS across ALL stages, computes HMAC-SHA256(K_mac, ...),
# and promotes .tmp -> FINAL_ENC + FINAL_MANIFEST atomically only if every stage returned 0.
STAGE_DIR="$STAGE_DIR" python3 - <<'PYEOF'
import hashlib, hmac, json, os, pathlib, secrets, struct, subprocess, sys

stage = pathlib.Path(os.environ["STAGE_DIR"])
master_key = (stage / "master.key").read_bytes()
if len(master_key) < 32:
    sys.exit("ABORT: master.key too short")

export_salt = secrets.token_bytes(16)
prk = hmac.new(export_salt, master_key, hashlib.sha256).digest()
k_enc = hmac.new(prk, b"stockmate-rbac-audit-v4-aes256cbc-enc\x01", hashlib.sha256).digest()
k_mac = hmac.new(prk, b"stockmate-rbac-audit-v4-hmacsha256-mac\x01", hashlib.sha256).digest()

tmp_enc = stage / "rbac_10_tables_raw.sql.gz.enc.tmp"
final_enc = stage / "rbac_10_tables_raw.sql.gz.enc"
manifest_path = stage / "rbac_10_tables_raw.manifest.json"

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
try:
    p_ssh = subprocess.Popen(
        ["ssh", "-o", "BatchMode=yes", "-o", "ConnectTimeout=15", "hostinger-stockmate", remote_cmd],
        stdout=subprocess.PIPE,
    )
    p_gzip = subprocess.Popen(["gzip", "-c"], stdin=p_ssh.stdout, stdout=subprocess.PIPE)
    p_ssh.stdout.close()
    with open(tmp_enc, "wb") as out_f:
        p_enc = subprocess.Popen(
            ["openssl", "enc", "-aes-256-cbc", "-pbkdf2", "-iter", "100000", "-salt", "-pass", f"fd:{r_fd}"],
            stdin=p_gzip.stdout,
            stdout=out_f,
            pass_fds=(r_fd,),
        )
        p_gzip.stdout.close()
        os.write(w_fd, k_enc.hex().encode("ascii") + b"\n")
        os.close(w_fd)
        w_fd = -1
        os.close(r_fd)
        r_fd = -1

        rc_enc = p_enc.wait()
        rc_gzip = p_gzip.wait()
        rc_ssh = p_ssh.wait()
finally:
    for fd in (r_fd, w_fd):
        if fd >= 0:
            os.close(fd)

if rc_ssh != 0 or rc_gzip != 0 or rc_enc != 0 or tmp_enc.stat().st_size == 0:
    tmp_enc.unlink(missing_ok=True)
    sys.exit(f"ABORT: export pipeline failed (ssh={rc_ssh}, gzip={rc_gzip}, openssl={rc_enc})")

os.chmod(tmp_enc, 0o600)

# Compute Encrypt-then-MAC over header + export_salt + uint64(len) + ciphertext
ct_size = tmp_enc.stat().st_size
mac = hmac.new(k_mac, b"STOCKMATE-AUDIT-V4|" + export_salt + struct.pack(">Q", ct_size), hashlib.sha256)
with open(tmp_enc, "rb") as f:
    while chunk := f.read(65536):
        mac.update(chunk)

manifest = {
    "version": 4,
    "cipher": "AES-256-CBC+HMAC-SHA256-EtM",
    "export_salt_hex": export_salt.hex(),
    "ciphertext_bytes": ct_size,
    "hmac_sha256": mac.hexdigest(),
}
tmp_enc.replace(final_enc)
manifest_tmp = stage / "rbac_10_tables_raw.manifest.json.tmp"
manifest_tmp.write_text(json.dumps(manifest, indent=2))
os.chmod(manifest_tmp, 0o600)
manifest_tmp.replace(manifest_path)
print(f"SEAL_OK bytes={ct_size}")
PYEOF
```

### 5.3 Mandatory Verify-Before-Decrypt & Pre-Import Structural Gate

**`openssl enc -d`, `gzip -dc`, and `mariadb` MUST NOT be executed until Step A succeeds with exit code `0`:**

```bash
STAGE_DIR="$STAGE_DIR" python3 - <<'PYEOF'
import hashlib, hmac, json, os, pathlib, struct, subprocess, sys

stage = pathlib.Path(os.environ["STAGE_DIR"])
master_key = (stage / "master.key").read_bytes()
manifest = json.loads((stage / "rbac_10_tables_raw.manifest.json").read_text())
enc_path = stage / "rbac_10_tables_raw.sql.gz.enc"

if manifest.get("version") != 4:
    sys.exit("ABORT: unexpected manifest version")

export_salt = bytes.fromhex(manifest["export_salt_hex"])
actual_size = enc_path.stat().st_size
if actual_size != manifest["ciphertext_bytes"]:
    sys.exit("ABORT: ciphertext length mismatch (possible truncation)")

prk = hmac.new(export_salt, master_key, hashlib.sha256).digest()
k_enc = hmac.new(prk, b"stockmate-rbac-audit-v4-aes256cbc-enc\x01", hashlib.sha256).digest()
k_mac = hmac.new(prk, b"stockmate-rbac-audit-v4-hmacsha256-mac\x01", hashlib.sha256).digest()

mac = hmac.new(k_mac, b"STOCKMATE-AUDIT-V4|" + export_salt + struct.pack(">Q", actual_size), hashlib.sha256)
with open(enc_path, "rb") as f:
    while chunk := f.read(65536):
        mac.update(chunk)

# Step A: Constant-time MAC verification BEFORE decryption
if not hmac.compare_digest(mac.hexdigest(), manifest["hmac_sha256"]):
    sys.exit("ABORT: HMAC-SHA256 authentication failed — refusing to decrypt or import")

# Step B: Only AFTER MAC passes -> in-memory decrypt + gunzip + structural footer/table check (NO disk write)
expected_tables = {
    "tenants", "users", "stores", "user_stores", "roles",
    "permissions", "model_has_roles", "model_has_permissions",
    "role_has_permissions", "migrations",
}
r_fd, w_fd = os.pipe()
found_tables = set()
saw_completed = False
saw_use_or_create_db = False
try:
    with open(enc_path, "rb") as enc_in:
        p_dec = subprocess.Popen(
            ["openssl", "enc", "-d", "-aes-256-cbc", "-pbkdf2", "-iter", "100000", "-salt", "-pass", f"fd:{r_fd}"],
            stdin=enc_in, stdout=subprocess.PIPE, pass_fds=(r_fd,),
        )
    p_gunzip = subprocess.Popen(["gzip", "-dc"], stdin=p_dec.stdout, stdout=subprocess.PIPE)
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
    for fd in (r_fd, w_fd):
        if fd >= 0:
            os.close(fd)

if rc_dec != 0 or rc_gz != 0 or not saw_completed or saw_use_or_create_db or found_tables != expected_tables:
    sys.exit(f"ABORT: post-MAC stream check failed (dec={rc_dec}, gz={rc_gz}, completed={saw_completed}, tables={sorted(found_tables)})")
print("AUTH_AND_STREAM_OK tables=10")
PYEOF
```

### 5.4 Sanitization, Import into `u776743488_pos_audit` & Read-Only Lock

1. Immediately after Step 5.2 succeeds, revoke/delete temporary `Profile 1` (`~/.my_rbac_src_ro.cnf` + `u776743488_pos_src_ro` if created).
2. Re-run MAC authentication, then stream decrypted SQL in-memory directly into isolated local Docker MariaDB staging DB `rbac_sanitize_stage` (`127.0.0.1`-only, zero host volume mounts).
3. Run V3 anti-confusion guard (`DATABASE() = 'rbac_sanitize_stage'`, `non_rbac_prod_tables_cnt = 0`), run V2 Section 5.3 sanitization transaction (`users`, `stores`, `tenants.store_id`, `tenants.data`), confirm `unsanitized_*_cnt = 0`, align any explicit `ROW_FORMAT` from `T0`, and export **sanitized-only** `rbac_10_tables_sanitized.sql` (verifying `grep -c "^CREATE TABLE "` = `10`).
4. Immediately destroy `rbac_10_tables_raw.sql.gz.enc`, `rbac_10_tables_raw.manifest.json`, `master.key`, and the ephemeral Docker container.
5. Import `rbac_10_tables_sanitized.sql` into Hostinger `u776743488_pos_audit`, switch `<ACTUAL_HPANEL_AUDIT_DB_USER>` to **Read only** (`SELECT` only), configure `chmod 600` `/home/u776743488/.my_rbac_ro.cnf` (`[client_rbac_ro]`, `user=<ACTUAL_HPANEL_AUDIT_DB_USER>`), and verify V3 Section 6.1–6.2 (`SHOW GRANTS`, 3-way `T0`/DDL/Audit schema parity, `0` excluded tables, `unsanitized_*_cnt = 0`) before running V3 pre-migration SQL (`0A–3B`, `4–7D`, `8A-Pre`, `8B` only; skip `3C` and `8A-Post`).

---

## 6. Failure Recovery & Complete Cleanup Matrix

| Failure Mode | Fail-Closed Behavior | Recovery & Cleanup Steps |
|---|---|---|
| **SSH / `mariadb-dump` / `gzip` / `openssl` fails mid-pipe** | Python checks `rc_ssh`, `rc_gzip`, `rc_enc`; `trap` deletes `.tmp`; final `.enc` & `.manifest.json` are never created. | Verify no partial file remains on Hostinger (stdout only was used), delete local `.tmp`, confirm `.my_rbac_src_ro.cnf` removal/cleanup, restart fresh export (`T0`). |
| **`HMAC-SHA256` verification or `ciphertext_bytes` check fails** | Script exits `1` **before** `openssl enc -d`, `gzip`, or `mariadb` executes. | **Never** force-decrypt corrupted data. Quarantine/delete invalid `.enc` + `.manifest.json`, verify `master.key` integrity, re-export fresh snapshot. |
| **Post-MAC dump completeness or 10-table check fails** | Exits `1` before local container import; `saw_completed=False` or `found_tables != expected_tables`. | Destroy local staging container if started, delete `.enc`/`.manifest.json`, inspect remote `Profile 1` permissions/`max_allowed_packet`, restart cleanly. |
| **Sanitization or 3-way `ROW_FORMAT`/index/FK parity fails** | Sanitization transaction rolls back; parity gate blocks audit execution. | **Zero touch to `u776743488_pos`**. Destroy disposable local container or delete disposable `u776743488_pos_audit` in hPanel, resolve DDL/`ROW_FORMAT` discrepancy, reload sanitized copy. |
| **Cleanup & SSD/Backup Honest Boundary** | Teardown checks verify absence of `master.key`, `.enc`, `.manifest.json`, `rbac_10_tables_sanitized.sql`, Docker staging container, `~/.my_rbac_src_ro.cnf`, `~/.my_rbac_ro.cnf`, and `u776743488_pos_audit` in hPanel. | Unlinking/overwriting files (`rm -f` / `shred -u`) cannot guarantee physical block erasure on SSDs, CoW filesystems, journals, or Hostinger backups — therefore keeping **zero** unencrypted production SQL on Hostinger disk, shell logs, or non-FileVault media is mandatory. |

---

## 7. Final Status & Decision

- **V3 Security Review Determination:** V3 had 3 `FAIL` controls (unauthenticated CBC, unverified pre-decryption/import, missing `pipefail`/atomic promotion) -> **V4 created and supersedes V3**.
- **V4 Execution Plan Status:** **`CONDITIONAL GO` (For Owner-Supervised Preparation & Authenticated Staging Only)** — all 5 critical V4 security corrections pass technical verification; live execution remains gated on owner `Profile 1` source path, hPanel DB slot, `Profile 3` `Read only` lock, and 3-way `T0`/DDL/Audit schema parity.
- **Live Production Audit Results:** **`UNVERIFIED`**
- **Production Deployment & Migrations (`2026_12_20_000001–000003`):** **`NO-GO`**

---

*Strictly prepared as a security review and planning specification. Preserves V2 and V3 untouched. Zero production DB connections, zero SQL or `mariadb-dump` runs, zero DB/user creations, zero `GRANT`/privilege changes, zero `.env`/credential reads, and zero source/migration/Git changes occurred. Local branch `fix/profit-calculation-and-user-role` and `HEAD` `69d79b7d579c14450138bf62db176d45f99558bf` remain preserved.*
