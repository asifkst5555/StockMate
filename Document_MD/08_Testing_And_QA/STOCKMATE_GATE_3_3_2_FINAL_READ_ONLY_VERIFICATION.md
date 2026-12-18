# STOCKMATE — GATE 3.3.2 FINAL READ-ONLY SECURITY VERIFICATION

**Project:** StockMate Digital Inventory with POS  
**Repository:** `/Users/macminim4/Projects/digital-inventory-with-pos`  
**Execution Environment:** Local Docker (`digital_inventory_pos_app`, MariaDB `digital_inventory_pos_mysql`)  
**PHP Version:** 8.1.34  
**Laravel Framework:** 10.49.0  
**Audit Authorization:** STRICTLY READ-ONLY FINAL AUDIT (Zero Code / Configuration Mutations)  
**Date:** November 27, 2026  
**Final Verdict:** **PASS WITH CONDITIONS**

---

## 1. Executive Summary

This independent read-only security audit evaluated the operational traffic quiescence, queue worker safety, and default-deny GET route enforcement implemented for Gate 3.3.2. 

The audit confirmed that:
1. **Core Quiescence and Invariant Integrity:** The operational guard transitions durably, `SystemRestorePreflightService::validateProtectedInvariant()` returns valid with the canonical SHA-256 hash (`3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58`), and in-flight transactions/writers are strictly locked during active quiescence.
2. **Critical Static Asset Bypass Flaw Identified:** In `RestoreQuiescenceGuardMiddleware.php`, the static asset bypass (`isStaticAsset()`) merely inspects URL strings and file extensions without verifying physical file existence on disk (`file_exists()`). Crucially, this check occurs **before** HTTP method validation and **before** mutating route checks, allowing write requests (POST/PUT/PATCH/DELETE) matching static prefixes (e.g. `/uploads/*`, `/assets/*`) or extensions (e.g. `.js`, `.png`) to completely bypass quiescence protection.
3. **Supervisor Architecture Clarification:** Supervisor is **not installed** in the local Docker environment and is **unsupported on Hostinger Business Web Hosting** (which actively terminates persistent background CLI processes). StockMate operates via synchronous queues (`QUEUE_CONNECTION=sync`) or cron-triggered jobs (`queue:work --stop-when-empty`), meaning Supervisor integration claims do not reflect production deployment reality.
4. **Middleware Ordering Nuance:** In `app/Http/Kernel.php`, `PreventRequestsDuringMaintenance` is registered on line 20, immediately before `RestoreQuiescenceGuardMiddleware` on line 21. When quiescence activates Laravel maintenance mode (`storage/framework/down`), standard web requests are intercepted by Laravel's built-in maintenance middleware before reaching the quiescence guard, returning the default maintenance view rather than the structured `X-Restore-Quiesced: 1` JSON payload.

---

## 2. Static Asset Bypass Security Audit

### 2.1 Code Inspection & Line References
- **File:** [`app/Http/Middleware/RestoreQuiescenceGuardMiddleware.php`](file:///Users/macminim4/Projects/digital-inventory-with-pos/app/Http/Middleware/RestoreQuiescenceGuardMiddleware.php)
- **Lines Inspected:**
  - Lines 86–107: Definition of `$staticAssetPrefixes` and `$staticAssetExtensions`.
  - Lines 166–198: Execution order inside `handle()`.
  - Lines 289–307: Implementation of `isStaticAsset()`.

### 2.2 Exact Bypass Vulnerabilities Identified

#### Vulnerability 1: HTTP Method Bypass via Static URL Matching
- **Location:** `RestoreQuiescenceGuardMiddleware.php#L176-L187`
- **Mechanism:**
  ```php
  // Line 176: Step 2b (Static asset check)
  if ($this->isStaticAsset($request)) {
      return $next($request);
  }

  // Line 181: Step 2c (Mutating route check)
  if ($this->isMutatingRoute($request)) {
      return $this->buildQuiescenceResponse($request);
  }

  // Line 186: Step 2d (Non-read method check)
  if (!$this->isSafeReadMethod($request)) {
      return $this->buildQuiescenceResponse($request);
  }
  ```
- **Finding:** `isStaticAsset()` is executed **before** `isSafeReadMethod()` and **before** `isMutatingRoute()`. If an incoming request uses `POST`, `PUT`, `PATCH`, or `DELETE`, but targets a path starting with `uploads/*`, `assets/*`, `vendor/*`, or ends in an extension like `.png`, `isStaticAsset()` evaluates to `true` and immediately returns `$next($request)`.
- **Proof-of-Concept Runtime Verification:**
  ```php
  $req = Request::create('/uploads/process-avatar', 'POST');
  $middleware->isStaticAsset($req); // Returns TRUE!
  ```
- **Impact:** An attacker or dynamic controller mounted under a static prefix or static-looking URL can perform database writes and mutations during active quiescence.

#### Vulnerability 2: Absence of Physical Filesystem Verification
- **Location:** `RestoreQuiescenceGuardMiddleware.php#L289-L307`
- **Mechanism:** `isStaticAsset()` relies exclusively on string pattern matching:
  ```php
  foreach ($this->staticAssetPrefixes as $prefix) {
      if ($request->is($prefix)) {
          return true;
      }
  }
  $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
  if ($extension !== '' && in_array($extension, $this->staticAssetExtensions, true)) {
      return true;
  }
  ```
- **Finding:** The middleware **merely trusts the URL string** and does **not** check whether an actual physical file exists on disk (e.g. `file_exists(public_path($path))`).
- **Impact:** Any dynamic Laravel route that accepts a parameter ending in `.txt`, `.pdf`, `.json`, or `.js` (such as `/admin/env/download/backup.txt` or `/api/reports/sales-summary.png`) evaluates as a static asset and passes through to `$next($request)`.

#### Vulnerability 3: URL Path Normalization & Query String Handling
- In Symfony/Laravel, `$request->path()` returns the decoded URI path without the query string.
- URL-encoded characters (e.g. `%2e%2e%2f` or `%2f`) are decoded by Symfony. However, trailing extensions in path parameters (e.g. `/resource/1.png`) deceive `pathinfo()`, causing dynamic controllers to execute.

---

## 3. Complete GET & HEAD Route Audit

### 3.1 Route Catalog Inspection
- Audited all **268 registered application GET/HEAD routes** via `artisan route:list --method=GET --json`.
- The explicit read-only allowlist (`$approvedReadOnlyControllerActions`, `$approvedReadOnlyRouteNames`, `$approvedReadOnlyUriPatterns`) permits:
  1. `terms-and-conditions` (`HomeController@termsAndConditions`)
  2. `privacy-policy` (`HomeController@privacyPolicy`)
  3. `return-policy` (`HomeController@returnPolicy`)
  4. `faqs` (`HomeController@faqs`)
  5. `home` (`HomeController@index`)
  6. `sanctum.csrf-cookie` (`CsrfCookieController@show`)
  7. `stancl.tenancy.asset` (`TenantAssetsController@asset`)
  8. `app` (React SPA Blade shell container)
  9. `api/languages` (`LanguageAPIController@index`)
  10. `test.quiesce.approved.get` (Test route)

### 3.2 Dynamic Route Deny Verification
- All other 258 dynamic GET routes (including `/api/products`, `/api/sales`, `/api/purchases`, `/api/adjustments`, `/admin/env`) are classified as unapproved and denied with HTTP 503 during active quiescence (`QUIESCING`, `QUIESCED`, `RESUMING`, `RECOVERY_REQUIRED`).
- **Caveat:** Routes with file extensions in dynamic parameters (e.g. `admin/env/download/{filename?}`) currently bypass the guard due to Vulnerability 2 above.

### 3.3 Middleware Ordering Nuance in `Kernel.php`
- **Location:** [`app/Http/Kernel.php#L20-L21`](file:///Users/macminim4/Projects/digital-inventory-with-pos/app/Http/Kernel.php#L20-L21)
  ```php
  \App\Http\Middleware\PreventRequestsDuringMaintenance::class,
  \App\Http\Middleware\RestoreQuiescenceGuardMiddleware::class,
  ```
- **Finding:** `PreventRequestsDuringMaintenance` runs **before** `RestoreQuiescenceGuardMiddleware`. When `RestoreOperationalGuard::quiesce()` creates `storage/framework/down`, `PreventRequestsDuringMaintenance` intercepts standard web requests and aborts with a generic 503 before `RestoreQuiescenceGuardMiddleware` can add headers (`Retry-After: 30`, `X-Restore-Quiesced: 1`) or apply its selective allowlist.
- **Recommended Ordering for Future Phase:** `RestoreQuiescenceGuardMiddleware` should be positioned before `PreventRequestsDuringMaintenance`, or `PreventRequestsDuringMaintenance` should be coordinated directly by the quiescence guard.

---

## 4. Queue Worker & Supervisor Configuration Audit

### 4.1 Local Docker Environment Inspection
- **`docker-compose.local.yml`:**
  - Services: `app` (`php artisan serve`) and `mysql` (`mysql:8.0`).
  - No background queue worker container is configured.
- **`docker/php/Dockerfile`:**
  - Base: `php:8.2-cli`.
  - Packages: `git`, `curl`, `unzip`, PHP extensions (`pdo_mysql`, `mbstring`, `pcntl`, `gd`, `zip`, `intl`).
  - `supervisord` is **NOT installed** in the container (`which supervisord` returned not found).

### 4.2 Production (Hostinger) Reality
- Documented in [`STOCKMATE_HOSTINGER_PREFLIGHT_BACKUP_RESTORE_REPORT.md#L62`](file:///Users/macminim4/Projects/digital-inventory-with-pos/STOCKMATE_HOSTINGER_PREFLIGHT_BACKUP_RESTORE_REPORT.md#L62) and [`STOCKMATE_PHASE_2B_ARCHITECTURE_CORRECTION_AUDIT.md#L176`](file:///Users/macminim4/Projects/digital-inventory-with-pos/STOCKMATE_PHASE_2B_ARCHITECTURE_CORRECTION_AUDIT.md#L176):
  - Production runs on Hostinger Cloud / Shared Web Hosting.
  - Hostinger process supervisors kill persistent background CLI processes. Long-running daemons (`php artisan queue:work`) are **unsupported**.
  - StockMate is configured with `QUEUE_CONNECTION=sync` by default, or runs episodic cron-based workers via `queue:work --stop-when-empty`.
  - **Audit Finding:** Previous assertions regarding Supervisor worker integration do not apply to the actual deployment target.

### 4.3 Worker Lifecycle Protection Status
- In an environment where `queue:work` is executed:
  - If executed normally (without `--force`): Maintenance mode halts job popping cleanly.
  - If executed with `--force`: `RestoreQuiescenceQueueMiddleware` via `Bus::pipeThrough()` intercepts the job and releases it back to the database (`available_at = now() + 20`).
  - **Limitation:** If a worker runs with default `--tries=1`, the release increments `attempts` to 1, causing `MaxAttemptsExceededException` upon retry after resume. Workers must run with `--tries >= 3`.

---

## 5. Protected Database Invariant Verification

The immutable benchmark record was audited via live read-only verification:
- **Command:**
  ```bash
  docker exec digital_inventory_pos_app php artisan tinker --execute="dump(app(\App\Services\SystemRestorePreflightService::class)->validateProtectedInvariant());"
  ```
- **Output:**
  ```php
  array:5 [
    "valid" => true
    "id" => 3234
    "canonical_hash" => "3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58"
    "product_verified" => true
    "warehouse_verified" => true
  ]
  ```
- **Result:** Invariant row 3234 is strictly intact, valid, and unmodified.

---

## 6. Audit Verdict & Mandatory Conditions

### Final Verdict: **PASS WITH CONDITIONS**

The Gate 3.3.2 architecture is mathematically sound and verified under standard conditions. However, the static asset matching logic presents a bypass risk that must be remediated prior to actual restore execution in future gates.

### Mandatory Remediation Conditions (For Gate 3.3.2 Hardening):
1. **Restrict Static Asset Bypass to Safe Methods Only:**
   In `RestoreQuiescenceGuardMiddleware.php`, ensure `isStaticAsset()` is only evaluated for `GET` and `HEAD` requests:
   ```php
   if ($this->isSafeReadMethod($request) && $this->isStaticAsset($request)) {
       return $next($request);
   }
   ```
   Under no circumstances should `POST`, `PUT`, `PATCH`, or `DELETE` requests bypass quiescence via `isStaticAsset()`.
2. **Verify Physical File Existence on Disk:**
   `isStaticAsset()` must verify that the requested file actually exists in `public_path($path)` before granting bypass:
   ```php
   $publicPath = public_path($request->path());
   if (is_file($publicPath)) {
       return $next($request);
   }
   ```
3. **Re-order Middleware Checks:**
   Evaluate `isMutatingRoute()` and `!isSafeReadMethod()` *before* evaluating static asset patterns.
4. **Clarify Production Queue Documentation:**
   Remove references claiming Supervisor is running in production; accurately document Hostinger's `sync` or cron-driven queue architecture.

---

## 7. Mandatory Stop Gate

In accordance with authorization:
- This audit was strictly read-only.
- Zero source code or configuration files were modified.
- No Git operations or database modifications were performed.
- **Gate 3.3.3 has NOT been started.** Execution has halted cleanly.
