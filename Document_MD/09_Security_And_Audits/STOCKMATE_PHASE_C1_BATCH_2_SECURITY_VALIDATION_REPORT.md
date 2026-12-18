# STOCKMATE — PHASE C1 BATCH 2 STRICT READ-ONLY SECURITY VALIDATION REPORT

**Project:** StockMate — Laravel 10 + React 17 Multi-Tenant SaaS POS (`/Users/macminim4/Projects/digital-inventory-with-pos`)  
**Audit Scope:** Strict Read-Only Security Verification of Batch 2 (**C1.3 Backend `PlanFeature` Enforcement** & **C1.4 Private Export Authenticated Downloads**)  
**Date:** `2026-11-24`  
**Audit Mode:** **STRICTLY READ-ONLY** (Zero source, test, migration, `.env`, or database modifications)  
**Overall Verdict:** **PARTIAL — 1 High & 3 Medium/Low Issues Confirmed** *(Recommend patching C1.3 `inventory_management` route coverage before or alongside Batch 3)*

---

## 1. Executive Summary & Categorized Findings

### A. Confirmed Issues (Must Address or Explicitly Accept)

| ID | Severity | Area | Confirmed Issue | Exact Location |
|---|---|---|---|---|
| **B2-01** | **High** | C1.3 (`inventory_management`) | `PlanFeatureService` maps `inventory_management` permissions for `/api/config`, **but ZERO inventory routes in `routes/api.php` have `plan_feature:inventory_management` attached** (`products`, `main-products`, `product-categories`, `brands`, `units`, `warehouses`, `variations`, `transfers` can all be called directly even when `inventory_management = 0`). | [routes/api.php](file:///Users/macminim4/Projects/digital-inventory-with-pos/routes/api.php#L87-L180), [PlanFeatureService.php](file:///Users/macminim4/Projects/digital-inventory-with-pos/app/Services/PlanFeatureService.php#L22-L30) |
| **B2-02** | **Medium** | C1.3 (`pos_management`) | `pos-settings`, `pos-settings/update`, `dual-screen-settings`, and `dual-screen-settings/update` sit inside `permission:manage_setting` without `plan_feature:pos_management`. | [routes/api.php](file:///Users/macminim4/Projects/digital-inventory-with-pos/routes/api.php#L304-L312) |
| **B2-03** | **Low** | C1.3 (Missing sub `/api/config`) | When a Store Admin has **no subscription** (or an expired subscription), `PlanFeatureService::getRestrictedPermissions()` returns `[]` instead of restricting feature permissions in `/api/config` (backend routes are still blocked `403` by `CheckSubscription`, so this is UI-config hygiene only). | [PlanFeatureService.php](file:///Users/macminim4/Projects/digital-inventory-with-pos/app/Services/PlanFeatureService.php#L86-L90) |
| **B2-04** | **Low** | C1.4 (Blob error toast & loader) | When `apiConfig.get(fileUrl, { responseType: 'blob' })` fails (`403`/`404`/`500`), `error.response.data` is a `Blob` (not JSON), so callers reading `response?.data?.message` display an empty toast; also pre-existing `.catch()` blocks in export actions omit `dispatch(setLoading(false))`. | [downloadProtectedFile.js](file:///Users/macminim4/Projects/digital-inventory-with-pos/resources/pos/src/shared/downloadProtectedFile.js#L14-L16), [salePdfAction.js](file:///Users/macminim4/Projects/digital-inventory-with-pos/resources/pos/src/store/action/salePdfAction.js#L18-L21) |

### B. False Positives
- **None.** All security controls claimed as implemented in `STOCKMATE_PHASE_C1_BATCH_2_REPORT.md` exist and operate as described for the routes to which they were attached.

### C. Unverified Items (`NOT VERIFIED`)
- **Live Browser Blob Download & Expired-Session Redirect UX:** Verified via Jest (`13/13` PASS) and source inspection of `downloadProtectedFile.js` + `axiosInterceptor.js`, but **not** verified end-to-end in a live Chrome browser (Chrome DevTools remains blocked by default-profile `DevToolsActivePort` `ENOENT`).

---

## 2. Detailed Verification by Audit Point

### 1. Missing Subscription & Legacy/Test-Plan Compatibility
- **Missing Subscription (`PASS` on backend enforcement; `B2-03` noted on `/api/config`):**
  - `CheckSubscription::handle()` (`app/Http/Middleware/CheckSubscription.php:49-63`) runs on the outer tenant route group (`routes/api.php:82`) and returns `403` whenever the Store Admin (or the sub-user's owning Store Admin resolved via `Store::where('tenant_id', $user->tenant_id)->first()->user_id`) has **no active, unexpired subscription**.
  - Independently, `PlanFeatureService::resolveActiveSubscription()` (`app/Services/PlanFeatureService.php:37-53`) returns `null` when no active unexpired subscription exists, causing `PlanFeatureService::hasFeature()` (`:60-63`) to return `false` (`403`).
  - **Note (`B2-03`):** `getRestrictedPermissions()` (`:86-90`) returns `[]` when `$subscription` is `null`. Because `/api/config` is in `CheckSubscription::$expiredAllowedGetRoutes`, an expired/unsubscribed user's `/api/config` response does not strip feature permissions (even though every business API route returns `403`).
- **Legacy / Test-Plan Compatibility (Exact Documented Behavior):**
  - In `PlanFeatureService::hasFeature()` (`:65-69`), if an active subscription points to a `Plan` that has **no `plan_features` row**, `hasFeature()` returns `true` (fail-open).
  - In normal operation, `PlanRepository::storePlan()` (`app/Repositories/PlanRepository.php:55`) always creates a `PlanFeature` row. This fallback exists strictly to preserve compatibility with legacy plans and pre-existing PHPUnit tests that call `Plan::create(...)` without seeding `PlanFeature`. If a production plan were ever inserted via raw SQL without a `plan_features` row, all features would default to enabled.

### 2. `PlanFeature` Route Coverage Audit (All 7 Flags)

| Flag | Attached Routes in `routes/api.php` | Missing Routes / Observations | Verdict |
|---|---|---|---|
| `inventory_management` | **None** | `brands` (`:87-93`), `product-categories` (`:126-133`), `warehouses` (`:141-145`), `units` (`:148-152`), `products`/`main-products` (`:155-171`), `variations` (`:173-176`), `transfers` (`:178-180`) have **no `plan_feature:inventory_management` middleware**. (**B2-01 — High**) | **FAIL** |
| `pos_management` | `holds` (`:238`), `get-register-details`, `register-entry`, `register-close` (`:413-417`) | `pos-settings`, `pos-settings/update`, `dual-screen-settings`, `dual-screen-settings/update` (`:304-312`) lack `plan_feature:pos_management`. (**B2-02 — Medium**) | **PARTIAL** |
| `roles_permission` | `POST roles`, `GET roles/{role}`, `PUT/PATCH roles/{role}`, `DELETE roles/{role}` (`:110-122`) | `GET /api/roles` (`:123`) is ungated (shared by user-creation role dropdowns; intentional if read-only listing is needed for staff assignment, otherwise should be gated). | **PASS** *(note on `index`)* |
| `reports` | All 42 report & report-export routes (`:366-408`) + `register-report` (`:418-420`) | Fully enforced. Entity-level PDFs (`sale-pdf-download`, `purchase-pdf-download`, etc.) intentionally remain accessible to `manage_sale`/`manage_purchase` so non-report plans can print invoices. | **PASS** |
| `emails_support` | `mail-templates`, `mail-template-status/{id}` (`:253-256`) | Fully enforced. | **PASS** |
| `sms_support` | `sms-templates`, `sms-template-status/{id}` (`:258-261`), `sms-settings` (`:319-322`) | Fully enforced. | **PASS** |
| `adjustments` | `adjustments` resource (`:340-342`) | Fully enforced. | **PASS** |

### 3. Export Download Backend Security (`SecureFileController.php`)
Audited [SecureFileController.php](file:///Users/macminim4/Projects/digital-inventory-with-pos/app/Http/Controllers/API/SecureFileController.php#L14-L93) & [routes/api.php](file:///Users/macminim4/Projects/digital-inventory-with-pos/routes/api.php#L68-L82):
- **Expired / Invalid / Missing Sanctum Tokens:** `GET /api/private-files/{path}` is inside `auth:sanctum` (`routes/api.php:68`) -> rejected with `401 Unauthenticated`.
- **Cross-Tenant Access:** Enforces `str_starts_with($normalizedPath, $tenantId . '/')` (`:68-70`); Super Admin restricted to `global/` or own active tenant (`:63-67`) -> rejected with `403`.
- **Path Traversal & Disallowed Extensions:** 3-pass iterative `rawurldecode` check for `..`, `\`, `\0`, strict regex `^[A-Za-z0-9/_\.\-]+$`, extension allowlist (`pdf, xlsx, xls, csv, png, jpg, jpeg, webp, txt`), and `realpath()` containment check -> rejected with `403`.
- **Missing Files:** `$disk->exists($normalizedPath)` check -> returns `404 JSON`.
- **Security Headers:** `X-Content-Type-Options: nosniff`, `Cache-Control: private, no-store, max-age=0` (`:89-92`).
- **Verdict:** **PASS**

### 4. Frontend Download Helper Inspection (`downloadProtectedFile.js`)
Audited [downloadProtectedFile.js](file:///Users/macminim4/Projects/digital-inventory-with-pos/resources/pos/src/shared/downloadProtectedFile.js#L1-L57) & [axiosInterceptor.js](file:///Users/macminim4/Projects/digital-inventory-with-pos/resources/pos/src/config/axiosInterceptor.js#L11-L48):
- **`Content-Disposition` Parsing:** Matches both `filename="..."` and RFC 5987 `filename*=UTF-8''...` (`:21-23`), with `decodeURIComponent`. Falls back cleanly to URL pathname basename (`:25-33`), then `fallbackFilename`.
- **MIME Type Handling:** Reads `response.headers['content-type']` with `application/octet-stream` fallback (`:18, 36`).
- **Blob Cleanup:** Uses `try { ... link.click() ... } finally { setTimeout(() => window.URL.revokeObjectURL(blobUrl), 1000); }` (`:39-51`) so Blob URLs are always revoked even if click throws.
- **Expired-Session Behavior:** `apiConfig` uses `axiosInterceptor.js:34-42` — on `401`, clears `localStorage` tokens and redirects to `/app/login`.
- **HTTP Error Behavior (`B2-04 — Low`):** Because `{ responseType: 'blob' }` is passed, `403`/`404`/`500` error bodies arrive as `Blob`, so callers reading `response?.data?.message` get `undefined` (and `403`/`404` also triggers `axiosInterceptor.js:43-44` redirect to `/app/user/dashboard`).

### 5. Verification of All 27 Migrated Export Calls
- Inspected `git diff --stat` and `grep -rn "downloadProtectedFile" resources/pos/src/`.
- Confirmed all **27** export calls across **23** files (`21` Redux actions + `PurchaseTabs.js` + `PurchaseReturnTabs.js`) preserve their exact original API endpoint, query parameters, JSON URL key, `setIsWarehouseValue(false)`, and `setLoading(false)` success behavior.
- Confirmed `0` remaining export `window.open()` calls anywhere in `resources/pos/src/`.
- **Verdict:** **PASS**

### 6. Safety & Scope Boundary Confirmation
- **`.env`:** Untouched (`git status --short .env` empty).
- **Frozen A3–A3.8 Payment Modules:** Zero Batch 2 modifications (`git diff` empty across all payment controllers/services; note `plansAction.js` in `git diff` is from prior frozen A3.4 Razorpay work).
- **P0 Security Fixes & Phase B Barcodes:** Untouched (`products_count=964`, `PNG_COUNT=964`).
- **Production / Migrations / Git:** Zero production access, zero migrations, zero commits/pushes/deployments.
- **Verdict:** **PASS**

---

**Status:** Read-only Batch 2 security validation complete. Stopping here (Batch 3 not started) and waiting for your decision on whether to patch **B2-01 / B2-02** first or proceed to Batch 3.
