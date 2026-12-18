# STOCKMATE — CHROME DEVTOOLS QA ENVIRONMENT DIAGNOSTIC

**Project:** `/Users/macminim4/Projects/digital-inventory-with-pos`  
**Date:** `2026-11-24`  
**Diagnostic Mode:** **STRICTLY READ-ONLY** (Zero processes terminated, zero Chrome profiles touched, zero packages installed, zero application files modified)  
**Blocker Investigated:**  
`ENOENT: no such file or directory, open '/Users/macminim4/Library/Application Support/Google/Chrome/DevToolsActivePort'`

---

## 1. Root Cause

**Google Chrome is not installed on this machine, no Chrome process is running, and the default Chrome user-data directory does not exist.**

Meanwhile, the active browser MCP server is running with `--autoConnect`:
```text
PID 8142: npm exec chrome-devtools-mcp@latest --no-usage-statistics --no-performance-crux --autoConnect
```
In `--autoConnect` mode, `chrome-devtools-mcp` exclusively looks for `/Users/macminim4/Library/Application Support/Google/Chrome/DevToolsActivePort`. Because neither Google Chrome nor its default profile directory exists on this host, every connection attempt immediately fails with `ENOENT`.

---

## 2. Diagnostic Checklist & Actual Evidence

| # | Check | Finding | Raw Evidence |
|---|---|---|---|
| 1 | Is Google Chrome installed? | **NO** | `/Applications/Google Chrome.app` does not exist (`CHROME_INSTALLED=NO`); no Chrome/Chromium/Brave/Edge app found in `/Applications` or `~/Applications`. |
| 2 | Is Chrome currently running? | **NO** | `NO_MAIN_CHROME_PROCESS`; zero running Chrome/Chromium/Brave/Edge processes. Only `Antigravity IDE` (Electron) and `chrome-devtools-mcp` (`PID 8142`, `PID 8160`) are running. |
| 3 | Does the default Chrome user-data directory exist? | **NO** | `/Users/macminim4/Library/Application Support/Google/Chrome` does not exist (`DEFAULT_DIR_EXISTS=NO`). Under `~/Library/Application Support/Google/`, only `AndroidStudio2026.2.1`, `Chrome for Testing`, `Chrome for Testing-headless`, and `consentOptions` exist. |
| 4 | Is another Chrome debugging session already running? | **NO** | `PORT_9222_NOT_LISTENING`; `NO_CHROME_TCP_LISTENERS`; no `DevToolsActivePort` files found in `/tmp`. |
| 5 | Is `DevToolsActivePort` missing because Chrome failed to start? | **NO** | It is missing because standard Google Chrome is not installed and no Chrome debugging process is running at all. |
| 6 | Are there permissions or profile-lock issues? | **NO** | No `SingletonLock` or permission error exists because the `Google/Chrome` directory itself does not exist (`~/Library/Application Support/Google` is `drwxr-xr-x macminim4 staff`). |
| 7 | Is a cached Chromium/Chrome binary available for an isolated temporary profile? | **YES** | Existing Puppeteer headless binary found at `/Users/macminim4/.cache/puppeteer/chrome-headless-shell/mac_arm-155.0.8059.84/chrome-headless-shell-mac-arm64/chrome-headless-shell`. |

---

## 3. Safe Options to Unblock Automated Browser QA

*(No launch, install, or configuration change has been executed — awaiting your explicit approval.)*

### Option A — Install Standard Google Chrome & Enable Default Remote Debugging *(Recommended for `chrome-devtools-mcp --autoConnect`)*
- **What it does:** Install Google Chrome (`/Applications/Google Chrome.app`), launch it once, and enable remote debugging at `chrome://inspect/#remote-debugging`.
- **Why it works cleanly:** Creates `/Users/macminim4/Library/Application Support/Google/Chrome/DevToolsActivePort` natively, so the existing `chrome-devtools-mcp --autoConnect` server connects immediately with zero MCP config changes and full headed Chrome UI support.
- **Safety:** Does not touch application code, `.env`, or databases.

### Option B — Launch Isolated Temporary Headless Chrome Using Existing Cached Binary *(Zero New Installs)*
- **Proposed isolated launch command (DO NOT RUN UNTIL APPROVED):**
  ```bash
  "/Users/macminim4/.cache/puppeteer/chrome-headless-shell/mac_arm-155.0.8059.84/chrome-headless-shell-mac-arm64/chrome-headless-shell" \
    --user-data-dir=/tmp/stockmate-qa-chrome-profile \
    --remote-debugging-port=9223 \
    --no-first-run \
    --no-default-browser-check \
    about:blank
  ```
- **Dedicated debugging port:** `9223` (avoids any conflict with default `9222`).
- **Temporary profile:** `/tmp/stockmate-qa-chrome-profile` (100% isolated; never touches `~/Library/Application Support/Google/`).
- **Important Compatibility Caveat:** Because `chrome-devtools-mcp` (`PID 8142`) is currently started with `--autoConnect` (which reads only `/Users/macminim4/Library/Application Support/Google/Chrome/DevToolsActivePort`), connecting the `browser` subagent to port `9223` requires either:
  1. Updating the MCP server arguments from `--autoConnect` to `--browserUrl=http://127.0.0.1:9223`, **OR**
  2. Running a read-only local Puppeteer/CDP verification script directly against `http://127.0.0.1:9223` (without changing MCP config).

---

## 4. Recommended Next Step

1. **If you want native Antigravity `browser` subagent QA (`chrome-devtools-mcp --autoConnect`):** Choose **Option A** (install Google Chrome and enable `chrome://inspect/#remote-debugging`).
2. **If you want zero installs and immediate isolated QA:** Approve **Option B** (launch the cached `chrome-headless-shell` on port `9223` with `--user-data-dir=/tmp/stockmate-qa-chrome-profile` and specify whether you prefer updating MCP to `--browserUrl=http://127.0.0.1:9223` or running a temporary CDP/Puppeteer QA check against `http://127.0.0.1:9223`).

---

**Safety Confirmation:** Strictly read-only diagnostic completed. Zero Chrome processes terminated, zero profiles modified, zero packages installed, zero application/DB/config changes made. Stopping here for your decision.
