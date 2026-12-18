# STOCKMATE — HOSTINGER SSH AUTHENTICATION DIAGNOSTIC REPORT

**Date:** 2026-12-03  
**Target Server:** `u776743488@147.93.42.55:65002`  
**Expected Alias:** `hostinger-stockmate`  
**Action Scope:** Read-only diagnostics only. No keys generated, no production files modified, no deployment attempted.

---

## 1. Local SSH Files & Permissions

| Path | Permissions | Status |
| :--- | :--- | :--- |
| `~/.ssh` | `drwxr-xr-x` (`755`) | Exists |
| `~/.ssh/config` | `-rw-------` (`600`) | Exists (contains only `Host github.com`) |
| `~/.ssh/id_ed25519_stockmate` | `-rw-------` (`600`) | Exists |
| `~/.ssh/id_ed25519_stockmate.pub` | `-rw-r--r--` (`644`) | Exists |

**Local Public Key Fingerprint (`ssh-keygen -lf ~/.ssh/id_ed25519_stockmate.pub`):**
```text
256 SHA256:v3U0iq8f7y1peZ5Zqjq0Ekg98slKV9j/pPn9JbpcsJc asifkst5555-stockmate-mac (ED25519)
```

---

## 2. Verbose SSH Diagnostic Findings

### A. `ssh -vvv -o IdentitiesOnly=yes -o ConnectTimeout=10 hostinger-stockmate`
- **Result:** Failed immediately with:
  ```text
  ssh: Could not resolve hostname hostinger-stockmate: nodename nor servname provided, or not known
  ```
- **Cause:** `~/.ssh/config` does **not** contain a `Host hostinger-stockmate` entry; it only defines `Host github.com`. Because no host block matched, SSH tried default filenames (`id_rsa`, `id_ecdsa`, `id_ed25519`, etc. — none exist) and tried to resolve `hostinger-stockmate` via DNS on port 22.

### B. `ssh -vvv -o BatchMode=yes -o IdentitiesOnly=yes -i ~/.ssh/id_ed25519_stockmate -p 65002 -o ConnectTimeout=10 u776743488@147.93.42.55 "echo CONNECTED"`
- **Result:** **SUCCEEDED (`CONNECTED`)**
- **Key Exchange & Auth Trace:**
  ```text
  debug1: Connecting to 147.93.42.55 [147.93.42.55] port 65002.
  debug1: Connection established.
  debug1: Server host key: ssh-ed25519 SHA256:AKJ6LPmvEXDMd1qBzuNR/auP+ckaEKlI9J+/sWTpKHI
  debug1: Offering public key: /Users/macminim4/.ssh/id_ed25519_stockmate ED25519 SHA256:v3U0iq8f7y1peZ5Zqjq0Ekg98slKV9j/pPn9JbpcsJc explicit
  debug1: Server accepts key: /Users/macminim4/.ssh/id_ed25519_stockmate ED25519 SHA256:v3U0iq8f7y1peZ5Zqjq0Ekg98slKV9j/pPn9JbpcsJc explicit
  Authenticated to 147.93.42.55 ([147.93.42.55]:65002) using "publickey".
  CONNECTED
  ```

---

## 3. Exact Root Cause & Recommended Fix

- **Root Cause:** Configuration omission in `~/.ssh/config` only. There is **no** key mismatch, **no** Hostinger authorization failure, and **no** username/port issue — `~/.ssh/id_ed25519_stockmate` (`SHA256:v3U0iq8f7y1peZ5Zqjq0Ekg98slKV9j/pPn9JbpcsJc`) is already authorized on Hostinger (`147.93.42.55:65002`).
- **Recommended Fix:** Add the following block to `~/.ssh/config` (or pass `-i ~/.ssh/id_ed25519_stockmate -p 65002 u776743488@147.93.42.55`):
  ```sshconfig
  Host hostinger-stockmate
    HostName 147.93.42.55
    Port 65002
    User u776743488
    IdentityFile ~/.ssh/id_ed25519_stockmate
    IdentitiesOnly yes
  ```
