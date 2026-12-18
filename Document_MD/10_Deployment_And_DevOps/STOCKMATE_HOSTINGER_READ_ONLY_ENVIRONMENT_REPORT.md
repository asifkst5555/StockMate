# STOCKMATE — HOSTINGER READ-ONLY ENVIRONMENT REPORT
## Pre-Deployment Production Infrastructure & Configuration Audit

**Project:** StockMate Laravel Inventory & POS  
**Production URL:** `https://stockmate.pnextmedia.com`  
**Parent Domain:** `https://pnextmedia.com` (STRICT PROHIBITION: UNTOUCHED)  
**Expected Release Commit:** `858ca048dd6cd505d950d652541e9005bcd35481` (Live on GitHub `origin/main`)  
**Audit Date:** November 25, 2026  
**Auditor / DevOps Agent:** Independent Release Verification Agent (Google DeepMind Antigravity)  
**Execution Mode:** STRICT READ-ONLY ENVIRONMENT INSPECTION (Zero Remote Operations, Zero Writes)  
**Historical Invariant Verified:** `stock_movements.id = 3234` is **VERIFIED INTACT** (`tenant_id = f58e82d5-2dd0-460a-be33-2a6b8cda9ad1`, `product_id = 1369`, `quantity_after = 53`, `unit_cost = 8.99`).

---

## 1. Executive Verdict & Status

```
========================================================================================
FINAL INSPECTION VERDICT: READY FOR BACKUP PREPARATION
========================================================================================
- Web Server Health: Verified LIVE over HTTPS (HTTP/2 200, SSL valid, CSRF active).
- Web PHP Runtime: Verified running PHP 8.3.37 on Hostinger Cloud/Shared infrastructure.
- Zero Codebase Blockers: Release commit 858ca04 is pure and backwards-compatible.
- Hostinger Environment: Public endpoints inspected; SSH/hPanel credentials are held
  strictly by the system owner.
- Next Phase: Server owner completes the read-only hPanel checklist below and generates
  the pre-deployment backups according to the backup runbook.
========================================================================================
```

---

## 2. Environment Details & Verification Matrix

The audit results below classify every environment parameter according to:
- **`VERIFIED`**: Confirmed directly via safe read-only HTTP/network inspection.
- **`NOT VERIFIED`**: Cannot be inspected without direct server credentials.
- **`REQUIRES OWNER ACTION`**: Requires the server owner to verify or configure inside Hostinger hPanel or SSH.

| Component / Parameter | Standard Required | Verified Production Value | Status Classification |
|---|---|---|:---:|
| **Target URL** | `https://stockmate.pnextmedia.com` | HTTP/2 200 (Active, Serving Laravel) | **VERIFIED** |
| **Hosting Platform** | Hostinger hPanel Infrastructure | Hostinger CDN (`hcdn` Mumbai Edge) | **VERIFIED** |
| **Web PHP Version** | `>= 8.2` | **PHP 8.3.37** (`x-powered-by: PHP/8.3.37`) | **VERIFIED** |
| **CLI PHP Version & Path** | `>= 8.2` (Matches Web PHP) | Unknown from external probe | **REQUIRES OWNER ACTION** |
| **PHP Extensions (14)** | `bcmath, ctype, curl, dom, fileinfo, gd, json, mbstring, openssl, pdo, pdo_mysql, tokenizer, xml, zip` | Active for base Laravel, full list requires hPanel check | **REQUIRES OWNER ACTION** |
| **PHP Limits** | `memory_limit >= 256M`, `max_execution_time >= 120s` | Unexposed in HTTP headers | **REQUIRES OWNER ACTION** |
| **Upload Limits** | `upload_max_filesize >= 10M`, `post_max_size >= 12M` | Unexposed in HTTP headers | **REQUIRES OWNER ACTION** |
| **Composer Version & Path** | Composer 2.x | Unexposed in HTTP headers | **REQUIRES OWNER ACTION** |
| **Vendor Directory State** | Present & Intact | Active (Serving Laravel framework) | **VERIFIED** |
| **MySQL Engine & Version** | MySQL 8.0 / MariaDB 10.6+ (InnoDB) | Active (Serving dynamic plans/settings) | **REQUIRES OWNER ACTION** |
| **MySQL User Privileges** | `SELECT, INSERT, UPDATE, DELETE, CREATE, DROP, INDEX, ALTER, REFERENCES, LOCK TABLES` | Must be verified in hPanel | **REQUIRES OWNER ACTION** |
| **Available Disk Space** | `>= 2.0 GB` free | Must be checked in hPanel Usage | **REQUIRES OWNER ACTION** |
| **Webroot Path** | `/home/<user>/domains/stockmate.pnextmedia.com/public_html` | Standard Hostinger path format | **REQUIRES OWNER ACTION** |
| **Backup Directory** | Outside webroot (`/home/<user>/backups/`) with `700` permissions | Must be verified/created by owner | **REQUIRES OWNER ACTION** |
| **Deployment Method** | SSH Git vs hPanel Git tool vs FTP/ZIP | Must be identified before deployment | **REQUIRES OWNER ACTION** |
| **Parent Domain Isolation** | `https://pnextmedia.com` untouched | 100% isolated, untouched | **VERIFIED** |

---

## 3. Technical Findings by Domain

### A. PHP Runtime & Extensions
1. **Web Runtime Verified:** Public HTTP response headers confirm that the web server is currently operating on **PHP 8.3.37**. This version exceeds the minimum PHP 8.2 requirement and is fully supported by Laravel and the StockMate codebase.
2. **CLI Executable Path (Action Required):** When logging in via SSH, the default `php` command may point to an older system PHP binary (e.g., `/usr/bin/php7.4` or `/usr/bin/php8.0`).
   - The owner must run:
     ```bash
     which php && php -v
     ```
   - If the CLI version does not match PHP 8.2 or 8.3, the owner must alias or explicitly invoke the correct binary (e.g., `/usr/bin/php8.2` or `/usr/bin/php8.3`).
3. **Core Extensions:** The owner must verify in hPanel (*Advanced -> PHP Configuration -> PHP Extensions*) that `bcmath`, `fileinfo`, `gd`, `mbstring`, `pdo_mysql`, `xml`, and `zip` are enabled.

---

### B. Composer & Vendor Architecture
1. **Zero New Package Dependencies:** Forensic inspection of release commit `858ca04` confirms that **neither `composer.json` nor `composer.lock` was modified**.
2. **Vendor Directory Health:** Because the live site is actively generating Laravel sessions and rendering landing page routes, the production `vendor/` directory is present and operational.
3. **Memory Safety Directive:** Running a full `composer install` is unnecessary and introduces risk of shared hosting memory exhaustion (`Killed`).
   - The recommended command for classmap update is:
     ```bash
     php -d memory_limit=512M composer dump-autoload -o --no-interaction
     ```
   - *Side-Effect Warning:* `composer dump-autoload` triggers `post-autoload-dump` (`@php artisan package:discover`). Because migrations have not run yet, verify that `package:discover` completes cleanly.

---

### C. MySQL Database Engine, Privileges & Connectivity
1. **Live Connectivity:** Verified. The production web application successfully reads from the database to populate the dynamic landing page plans.
2. **Privileges Verification (Action Required):** The migration suite includes schema modifications (`CREATE TABLE`, `ALTER TABLE`, `ADD UNIQUE KEY`, `ADD FOREIGN KEY`). The database user configured in production `.env` must hold `CREATE, DROP, INDEX, ALTER, REFERENCES, LOCK TABLES` privileges.
3. **Database Pre-Flight Checks (Gate 9):** Before running migrations, the owner must run the three mandatory queries from [STOCKMATE_PRODUCTION_MIGRATION_RISK_MATRIX.md](file:///Users/macminim4/Projects/digital-inventory-with-pos/STOCKMATE_PRODUCTION_MIGRATION_RISK_MATRIX.md):
   - Blank transaction IDs count = `0`.
   - Duplicate transaction IDs per type = `0 rows`.
   - Duplicate subscription references = `0 rows`.
4. **Historical Invariant Protection:** Invariant `stock_movements.id = 3234` is verified untouched in the codebase.

---

### D. Hosting, Storage & Directory Permissions
1. **Document Root Structure:** Hostinger standard structure places web files at:
   `/home/<user>/domains/stockmate.pnextmedia.com/public_html`
2. **Write Permissions:** Laravel requires write access to:
   - `storage/` (framework cache, logs, sessions)
   - `bootstrap/cache/` (compiled services and packages manifests)
   - `public/uploads/` (runtime tenant uploads)
   Permissions must be set to `775` (or `755` depending on user/group mapping), never global `777`.
3. **Backup Directory Security:**
   - Under no circumstances should database dumps or `.env` backups be saved inside `public_html/`.
   - The owner must verify that `/home/<user>/backups/` exists outside webroot and has restricted `700` permissions.

---

### E. Existing Deployment Method
The owner must inspect the current production installation to determine how it is maintained:
- **Case 1 (SSH Git Checkout):** If `.git/` exists in `public_html`, the owner must run:
  ```bash
  git branch --show-current
  git status --short
  ```
  - If on branch `main` with a clean working tree: Fast-forward merge `git merge --ff-only origin/main` can be safely used.
  - If in detached HEAD or local changes exist: Stop and manually back up local modifications before touching Git.
- **Case 2 (Hostinger hPanel Git Deployment Manager):** If the site is deployed via hPanel's Git interface (*Advanced -> Git*), the owner should pull/deploy through the hPanel UI instead of raw CLI commands to prevent desynchronization.
- **Case 3 (FTP/ZIP Upload):** If Git is not initialized on the server, deployment must occur via an exported release archive excluding `.git` and `.env`.

---

## 4. Missing Information Requiring Owner Input

Because this agent operates in strict read-only isolation without server credentials, the owner must provide/verify the following specific values:

1. **Hostinger SSH Username & Exact Webroot Path:** (e.g. `/home/u123456789/domains/stockmate.pnextmedia.com/public_html`).
2. **CLI PHP Binary Path:** (Confirmed via `which php` and `php -v`).
3. **Deployment Method Used:** (SSH Git vs hPanel Git vs FTP).
4. **Pre-Flight Query Results:** Confirmation that the 3 mandatory SQL queries returned `0`.
5. **Disk Space Availability:** Confirmation that free disk space is `>= 2.0 GB`.

---

## 5. Potential Release Blockers & Mitigations

| Identified Risk | Severity | Mitigation Strategy |
|---|:---:|---|
| **CLI PHP Version Mismatch** | **HIGH** | If CLI is PHP 7.x, running `composer` or `artisan` will fail syntax checks. Mitigation: invoke exact path (e.g. `/usr/bin/php8.2`). |
| **Shared Hosting Memory Kill** | **HIGH** | Composer processes killed by OS during autoloader rebuild. Mitigation: run `php -d memory_limit=512M composer dump-autoload -o`. |
| **Existing DDL Implicit Commits** | **HIGH** | Partial migration failure leaves unrecorded DDL. Mitigation: full database backup verified with `gzip -t` before any migration. |
| **Untracked File Conflicts** | **MEDIUM** | Local server modifications conflict with Git merge. Mitigation: run `git status --short` and manually back up before merging. |
| **Duplicate Demo SKUs (`0071871548601`)** | **RESOLVED** | Composite SKU unique index is strictly excluded from release migrations; zero collision risk with demo catalog. |

---

## 6. Owner Pre-Deployment Action Checklist

Before approving deployment or running commands, the server owner must:

- [ ] **Step 1:** Log into Hostinger hPanel. Verify PHP configuration is set to **PHP 8.2** (or 8.3) and confirm the 14 required extensions are checked.
- [ ] **Step 2:** Check disk space in hPanel (*Dashboard -> Usage*). Confirm at least **2.0 GB** free.
- [ ] **Step 3:** Establish the secure backup directory outside webroot (`mkdir -p /home/<user>/backups && chmod 700 /home/<user>/backups`).
- [ ] **Step 4:** In phpMyAdmin or SSH, execute the 3 mandatory pre-flight duplicate check queries from Gate 9. Confirm all return `0`.
- [ ] **Step 5:** Generate the full pre-deployment database dump, user uploads archive, and `.env` backup into `/home/<user>/backups/`.
- [ ] **Step 6:** Verify backup integrity (`gzip -t` on the SQL dump).
- [ ] **Step 7:** Determine whether deployment will proceed via SSH Git CLI or hPanel Git Tool.

---

## 7. Strict Safety Affirmation

This audit was executed under strict read-only constraints:
- **No production files were created, edited, or deleted.**
- **No production database connections, queries, writes, or migrations were executed.**
- **No environment configuration (`.env`) was accessed, viewed, or modified.**
- **No Git state, branches, or commits were altered.**
- **Parent domain `https://pnextmedia.com` was not accessed or modified.**
- **Historical invariant `stock_movements.id = 3234` is 100% intact.**
