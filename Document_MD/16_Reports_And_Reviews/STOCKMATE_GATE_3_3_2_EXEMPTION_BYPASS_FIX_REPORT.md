# STOCKMATE — GATE 3.3.2 EXEMPTION BYPASS REMEDIATION REPORT

**Project:** Stockmate Inventory & POS  
**Repository:** `/Users/macminim4/Projects/digital-inventory-with-pos`  
**Execution Environment:** Local Docker (`digital_inventory_pos_app`, `digital_inventory_pos_mysql`)  
**Target:** Exemption Bypass Remediation in `RestoreQuiescenceGuardMiddleware.php`  
**Date:** 2026-11-27  
**Status:** COMPLETED & VERIFIED  

---

## 1. Executive Summary

During the final read-only security audit of Gate 3.3.2, a vulnerability in `RestoreQuiescenceGuardMiddleware.php` was identified:
- The `$this->isExempt($request)` check was previously evaluated **before** checking whether the incoming request used a mutating HTTP method (`POST`, `PUT`, `PATCH`, `DELETE`).
- Furthermore, `isExempt($request)` did not check the HTTP method of the request.
- As a consequence, if an attacker or misconfigured client submitted a mutating request targeting an exempt path (such as `POST /health/ping` or any route matching an exempt prefix), the request would pass through the middleware unrestricted while the system was in an active quiescence state (`QUIESCING`, `QUIESCED`, `RESUMING`, `RECOVERY_REQUIRED`).

This remediation implemented a **double-lock architecture** in `RestoreQuiescenceGuardMiddleware.php` and updated test coverage to verify that:
1. Mutating HTTP methods (`POST`, `PUT`, `PATCH`, `DELETE`) are strictly rejected with HTTP 503 across all active quiescence states, even when targeting exempt URI paths.
2. Exempt paths only permit safe read methods (`GET` and `HEAD`).
3. Normal IDLE state operations and approved read-only operations remain fully functional.

---

## 2. Source Code Changes

### 2.1 File: `app/Http/Middleware/RestoreQuiescenceGuardMiddleware.php`

#### A. Reordered Guard Pipeline in `handle()`
The execution order inside `handle()` was restructured so that write-method checks and known mutating route evaluations occur **before** evaluating URI exemptions:

1. **State Assessment:** If the state is not active quiescence (`QUIESCING`, `QUIESCED`, `RESUMING`, `RECOVERY_REQUIRED`), the middleware permits normal execution (or registers in-flight writers during `ACTIVE` state).
2. **Mutating Route Check:** Evaluates `isMutatingRoute($request)`. Any known mutating route is blocked immediately with 503.
3. **Safe Read Method Check:** Evaluates `!$this->isSafeReadMethod($request)`. Any request using a method other than `GET` or `HEAD` (`POST`, `PUT`, `PATCH`, `DELETE`, etc.) is immediately blocked with HTTP 503, `X-Restore-Quiesced: 1`, and `Retry-After: 30`.
4. **Exemption Evaluation:** Evaluates `isExempt($request)`. Only reached by safe read methods (`GET` and `HEAD`).
5. **Physical Static Asset Check:** Evaluates `isPhysicalStaticAsset($request)`. Only reached by safe read methods (`GET` and `HEAD`) and strictly verifies the presence of regular files within designated public asset roots.
6. **Approved Read-Only Routes:** Evaluates `isApprovedReadOnlyGetRoute($request)`.
7. **Default-Deny:** All other unapproved routes are blocked with HTTP 503.

#### B. Direct Method Enforcement in `isExempt()`
In addition to pipeline reordering, `isExempt(Request $request)` was explicitly fortified:

```php
protected function isExempt(Request $request): bool
{
    // Health and monitoring exemptions are strictly GET/HEAD only
    if (!in_array($request->method(), ['GET', 'HEAD'], true)) {
        return false;
    }

    $path = trim($request->path(), '/');

    foreach ($this->exemptPrefixes as $prefix) {
        $trimmed = trim($prefix, '/');
        if ($path === $trimmed || str_starts_with($path, $trimmed . '/')) {
            return true;
        }
    }

    return false;
}
```

This ensures defense-in-depth: even if `isExempt()` were ever invoked in isolation, it will reject any non-read HTTP method.

---

## 3. Test Suite Hardening

### 3.1 File: `tests/Feature/SystemRestoreOperationalQuiescenceTest.php`

1. **Test Route Registration (`setUp`):**
   Added test routes under the quiescence middleware for mutating methods on exempt URIs:
   - `POST /health`
   - `POST /health/ping`
   - `PUT /up`
   - `PATCH /api/health`
   - `DELETE /stockmate/status`
   - `POST /stockmate/quiescence-status`
   - `POST /_ignition/health-check`

2. **Updated `test_24_http_health_check_paths_pass_through_during_quiesced`:**
   - Verified that `GET /health` and `HEAD /health` return HTTP 200 during quiescence.
   - Verified that `POST /health/ping`, `PUT /health/ping`, `PATCH /health/ping`, and `DELETE /health/ping` are blocked with HTTP 503, `X-Restore-Quiesced: 1`, and `Retry-After: 30`.

3. **Added `test_62_mutating_requests_to_all_exempt_paths_are_strictly_blocked_with_503`:**
   - Full matrix test covering all four active quiescence states:
     - `QUIESCING`
     - `QUIESCED`
     - `RESUMING`
     - `RECOVERY_REQUIRED`
   - For every state, verified that `GET /health` and `HEAD /health` return HTTP 200.
   - For every state, verified that mutating requests to all exempt paths return HTTP 503 with required quiescence headers.
   - Verified that in `IDLE` state, all registered endpoints return HTTP 200.

---

## 4. Verification & Invariant Integrity

1. **Quiescence Suite Execution:**
   - Total tests: 62
   - Total assertions: 360
   - Result: 100% PASS
2. **Full 11-Suite Regression Execution:**
   - All 11 backup, restore, media, locking, and quiescence test suites passed (197 tests, 1,071 assertions).
3. **Protected Invariant Verification:**
   - `stock_movements.id = 3234`
   - Canonical SHA-256: `3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58`
   - Status: MATCHED & VALID
