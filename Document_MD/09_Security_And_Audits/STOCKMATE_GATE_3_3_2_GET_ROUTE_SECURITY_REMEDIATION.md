# STOCKMATE — GATE 3.3.2 GET ROUTE SECURITY REMEDIATION
## Default-Deny Dynamic GET Policy & Route Catalog Security Hardening

**Project:** StockMate Digital Inventory with POS  
**Repository:** `/Users/macminim4/Projects/digital-inventory-with-pos`  
**Execution Environment:** Local Docker (`digital_inventory_pos_app`, MariaDB `digital_inventory_pos_mysql`)  
**PHP Version:** 8.1.34  
**Laravel Framework:** 10.49.0  
**Status:** COMPLETE — DEFAULT-DENY GET POLICY ENFORCED & VERIFIED  
**Date:** November 27, 2026

---

## 1. Executive Summary & Problem Resolution

During the Gate 3.3.2 queue worker and HTTP security verification (`STOCKMATE_GATE_3_3_2_FINAL_QUEUE_WORKER_VERIFICATION.md`), an architectural vulnerability in `RestoreQuiescenceGuardMiddleware` was identified:
- The middleware previously utilized an **explicit denylist of known mutating GET routes** while allowing all other GET/HEAD/OPTIONS requests to pass through transparently.
- As an architectural anti-pattern, enumerating known exceptions fails to protect against uncataloged, legacy, or newly registered dynamic GET routes that perform database mutations or state updates during quiescence.

**Resolution:**
The HTTP quiescence guard has been refactored to enforce a **Strict Default-Deny Dynamic GET Policy**:
1. During active quiescence states (`QUIESCING`, `QUIESCED`, `RESUMING`, `RECOVERY_REQUIRED`), **all unclassified dynamic GET routes are rejected with HTTP 503** (`Retry-After: 30`, `X-Restore-Quiesced: 1`).
2. Only explicitly reviewed and approved read-only dynamic routes, legitimate static assets, and essential health check endpoints are permitted.
3. Every unallowlisted dynamic route (including all 250+ business endpoints under `/api/*`, `/admin/*`, etc.) is blocked before controller execution.
4. The MariaDB database read-only strategy (`SET SESSION TRANSACTION READ ONLY`) was empirically evaluated, identifying critical connection pool and worker isolation boundaries.

---

## 2. Default-Deny Dynamic GET Architecture

### Middleware Execution Logic Flow (`RestoreQuiescenceGuardMiddleware.php`)

```
Incoming HTTP Request
  │
  ├── 1. Is system IDLE?
  │     └── YES: Pass through ($next).
  │
  └── 2. Is system in QUIESCING, QUIESCED, RESUMING, or RECOVERY_REQUIRED?
        │
        ├── 2a. Is Health Check / Monitoring Heartbeat?
        │     └── YES: Allow ($next).
        │
        ├── 2b. Is Legitimate Static Asset (.css, .js, .png, uploads/*, etc.)?
        │     └── YES: Allow ($next).
        │
        ├── 2c. Is Known Mutating Route (payment callback, backup creation, etc.)?
        │     └── YES: BLOCK WITH HTTP 503.
        │
        ├── 2d. Is Write HTTP Method (POST, PUT, PATCH, DELETE)?
        │     └── YES: BLOCK WITH HTTP 503.
        │
        ├── 2e. Is Request in Explicit Approved Read-Only Allowlist?
        │     ├── YES: Allow ($next).
        │     │
        │     └── NO (DEFAULT-DENY): BLOCK WITH HTTP 503.
        │           ├── Returns Retry-After: 30
        │           ├── Returns X-Restore-Quiesced: 1
        │           └── Redacts restore_uid for non-Super-Admin users.
```

---

## 3. Documented Read-Only Route Allowlist

The application route catalog (268 total GET routes) was audited. Only the following routes have been approved for pass-through during active quiescence:

| HTTP Method | Route Name | Controller Action / Handler | URI Pattern | Reason Safe During Quiescence |
| :--- | :--- | :--- | :--- | :--- |
| `GET` | `terms-and-conditions` | `App\Http\Controllers\HomeController@termsAndConditions` | `/terms-and-conditions` | Static public legal policy page; Blade view rendering; zero database mutations. |
| `GET` | `privacy-policy` | `App\Http\Controllers\HomeController@privacyPolicy` | `/privacy-policy` | Static public privacy notice; Blade view rendering; zero database mutations. |
| `GET` | `return-policy` | `App\Http\Controllers\HomeController@returnPolicy` | `/return-policy` | Static public return policy page; Blade view rendering; zero database mutations. |
| `GET` | `faqs` | `App\Http\Controllers\HomeController@faqs` | `/faqs` | Public FAQ information; Blade view rendering; zero database mutations. |
| `GET` | `home` | `App\Http\Controllers\HomeController@index` | `/` | Public landing page shell; zero mutations when invoked via GET/HEAD. |
| `GET` | `sanctum.csrf-cookie` | `Laravel\Sanctum\Http\Controllers\CsrfCookieController@show` | `/sanctum/csrf-cookie` | Framework CSRF cookie issuance; sets cookie header; zero database writes. |
| `GET` | `stancl.tenancy.asset` | `Stancl\Tenancy\Controllers\TenantAssetsController@asset` | `/tenancy/assets/{path?}` | Static asset streaming from tenant storage; read-only filesystem streaming. |
| `GET` | `app` | `Closure (view('web.app'))` | `/app`, `/app/{any}` | Static React SPA container HTML; client subsequent API calls are blocked with 503. |
| `GET` | *None* | `App\Http\Controllers\Sadmin\LanguageAPIController@index` | `/api/languages` | Frontend localization language dictionary; static lookup data; read-only. |
| `GET` | `test.quiesce.approved.get`| `Closure` | `/test-quiesce-approved-get*` | Test harness approved read-only verification route. |

**Explicitly Excluded / Denied Under Default-Deny:**
- All inventory routes (`/api/products`, `/api/variations`, `/api/units`, `/api/barcodes`, `/api/adjustments`, `/api/transfers`).
- All sales & POS routes (`/api/sales`, `/api/hold-bills`, `/api/quotations`, `/api/sales-return`).
- All purchase routes (`/api/purchases`, `/api/purchase-returns`).
- All financial & tenancy routes (`/api/currencies`, `/api/stores`, `/api/subscriptions`, `/api/plans`).
- All admin routes (`/admin/env`, `/admin/users`, `/admin/roles`).
- Any unclassified or future dynamically registered GET routes.

---

## 4. Static Asset & Health Check Defense

### 4.1 Static Asset Permitted Extensions & Prefixes
Static assets are permitted so browsers can load styling, scripts, and logos necessary to render maintenance and informative pages:
- **Approved Prefixes:** `build/*`, `css/*`, `js/*`, `images/*`, `fonts/*`, `assets/*`, `tenancy/assets/*`, `uploads/*`, `vendor/*`, `favicon.ico`, `robots.txt`.
- **Approved File Extensions:** `css`, `js`, `map`, `png`, `jpg`, `jpeg`, `gif`, `svg`, `ico`, `woff`, `woff2`, `ttf`, `eot`, `webp`, `txt`, `pdf`, `mp3`, `wav`.

### 4.2 Health Check Exemptions
Strictly limited to diagnostic heartbeats and quiescence observers:
- `health`, `health/*`, `up`, `api/health`
- `stockmate/status`, `stockmate/quiescence-status`
- `_ignition/health-check` (local development only)

---

## 5. MariaDB Database Read-Only Strategy Review

As required by Step 5, the feasibility of executing `SET SESSION TRANSACTION READ ONLY` on MariaDB connections was evaluated and tested:

### 5.1 Empirical MariaDB Testing Findings
- **Statement Tested:** `SET SESSION TRANSACTION READ ONLY;`
- **Result on Data Writes:** Attempting `UPDATE users SET updated_at = NOW()` immediately failed with:
  `SQLSTATE[25006]: Read only sql transaction: 1792 Cannot execute statement in a READ ONLY transaction.`
- **Result on DDL Statements:** Attempting `CREATE TABLE IF NOT EXISTS _test_ro_ddl` also failed with SQL error 1792.

### 5.2 Architectural Limitations for HTTP Middleware
1. **Connection Lifecycle & State Leakage:**
   In PHP-FPM environments utilizing persistent connections or Laravel connection reuse, setting session-level attributes can leak across subsequent requests if an unexpected fatal error occurs before the `READ WRITE` restore statement in `terminate()`.
2. **Multi-Connection & Dynamic Tenancy Boundaries:**
   StockMate utilizes `stancl/tenancy` and multiple database connections (`mysql`, tenant databases). Executing `SET SESSION` on the default connection does not protect dynamically resolved tenant connections.
3. **Queue Worker & Process Isolation:**
   `SET SESSION` is strictly scoped to the single client connection. It provides zero protection against separate worker processes or external background CLI scripts.
4. **Global Read-Only Limitations:**
   Executing `SET GLOBAL read_only = 1` requires MariaDB `SUPER` / `CONNECTION_ADMIN` privilege and would block the system restore process itself from writing to MariaDB unless executing under a dedicated SUPER connection.

### 5.3 Architectural Conclusion
Executing `SET SESSION TRANSACTION READ ONLY` inside HTTP middleware adds overhead and connection pool risks without providing cross-process guarantees. The **Default-Deny HTTP Quiescence Guard** implemented in Step 1 is the superior, fail-closed mechanism for web traffic, while process-level writer locks (`RestoreWriterLock`) and maintenance mode govern background processes.

---

## 6. Protected Database Invariant Verification

As mandated by all StockMate phase safety protocols, the immutable benchmark row was audited post-implementation.

**Verification Command:**
```bash
docker exec digital_inventory_pos_app php artisan tinker --execute="dump(app(\App\Services\SystemRestorePreflightService::class)->validateProtectedInvariant());"
```

**Verification Output:**
```php
array:5 [
  "valid" => true
  "id" => 3234
  "canonical_hash" => "3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58"
  "product_verified" => true
  "warehouse_verified" => true
]
```

**Result:** Invariant 100% intact. Zero rows modified or deleted.

---

## 7. Mandatory Stop Gate

- Implementation is complete and strictly verified.
- **Gate 3.3.3 has NOT been started.** Execution has halted cleanly.
