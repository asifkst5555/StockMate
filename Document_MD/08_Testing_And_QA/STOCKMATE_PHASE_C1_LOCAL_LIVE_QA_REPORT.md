# STOCKMATE — PHASE C1 LOCAL LIVE QA REPORT

**Project:** StockMate — Laravel 10 + React 17 Multi-Tenant SaaS POS (`/Users/macminim4/Projects/digital-inventory-with-pos`)  
**Reference Report:** [STOCKMATE_PHASE_C1_FINAL_REPORT.md](file:///Users/macminim4/Projects/digital-inventory-with-pos/STOCKMATE_PHASE_C1_FINAL_REPORT.md)  
**QA Date:** `2026-11-24`  
**Mode:** Verification-Only Local Live QA (Zero code, test, `.env`, migration, or persistent DB modifications)  
**Overall Live Browser QA Verdict:** **BLOCKED** *(Chrome DevTools connection unavailable; plus missing dedicated local test accounts for C1.2 `manage_reports`-only, C1.3 disabled/expired plans, and C1.5 cashier-without-`manage_products`)*

---

## 1. Distinction Between Live Browser QA vs Prior Automated Verification

| Verification Layer | Status | Scope |
|---|---|---|
| **Local Live Browser QA (This Session)** | **BLOCKED** | Chrome DevTools MCP could not connect (`DevToolsActivePort` `ENOENT`); `0` browser tests executed (`0` claimed as PASS) |
| **Step 1 Read-Only Environment Preflight (DB & Cache)** | **PASS** | Local MySQL `digital_inventory_pos`, active accounts/stores/subscriptions, and `CACHE_DRIVER=file` (`LockProvider=YES`) verified read-only |
| **Prior Automated Unit/Integration Tests (Reference Only)** | **PASS (Prior Phase C1)** | `115/115` isolated PHPUnit (`1,053` assertions) & `19/19` Jest — **NOT used to mark any live QA test PASS** |

---

## 2. Step 1 — Environment Preflight Report

| Preflight Item | Status | Observed Evidence (Sanitized — No Secrets) |
|---|---|---|
| **Local Database Connection** | **PASS** | Connected read-only to MySQL `digital_inventory_pos` (`10` active users) |
| **Cache Driver & `LockProvider`** | **PASS** | `APP_ENV=local`, `APP_URL=http://127.0.0.1:8000`, `CACHE_DRIVER=file`, `STORE_CLASS=Illuminate\Cache\FileStore`, `IMPLEMENTS_LOCK_PROVIDER=YES` |
| **Tenants & Stores Setup** | **PASS** | `6` active stores across `2` tenant owners (`admin@stockmate.com`: 3 NorthStar Market stores; `owner@freshmart.demo`: 3 FreshMart stores) |
| **Existing Test Accounts & Roles** | **PASS (Data Gaps Noted)** | `superadmin@stockmate.com` (`superadmin`), `admin@stockmate.com` (`admin`), `owner@freshmart.demo` (`admin`), `manager.{central,bheramara,mirpur}@freshmart.demo` (`freshmart_branch_manager`), `inventory@freshmart.demo` (`freshmart_inventory_officer`), `cashier.{central,bheramara,mirpur}@freshmart.demo` (`freshmart_cashier`) |
| **Existing Subscriptions & `PlanFeature`** | **PASS (Data Gaps Noted)** | `sub_id=1` (`admin@stockmate.com`, `Default Plan`, active until `2026-11-29`, all 7 `plan_features = 1`) and `sub_id=447` (`owner@freshmart.demo`, `Default Plan`, active until `2027-11-23`, all 7 `plan_features = 1`) |
| **Browser Availability (Chrome DevTools)** | **BLOCKED** | `ENOENT: no such file or directory, open '/Users/macminim4/Library/Application Support/Google/Chrome/DevToolsActivePort'` |
| **Backend / Frontend Browser Load (`/app/login`, `/app/user/pos`)** | **BLOCKED** | Not reachable via browser because Chrome DevTools connection failed |

### Preflight Data & Environment Blockers Identified
1. **Chrome DevTools Blocker:** Standard Google Chrome (default profile `/Users/macminim4/Library/Application Support/Google/Chrome`) must be running with remote debugging enabled via `chrome://inspect/#remote-debugging` so `DevToolsActivePort` exists in the default profile directory.
2. **Missing `manage_reports`-Only Account (Blocks QA-C1.2):** None of the 5 existing roles has *only* `manage_reports`.
3. **Missing Disabled/Expired Subscription Accounts (Blocks QA-C1.3 Disabled & Expired):** Both existing local subscriptions are active on `Default Plan` with all 7 feature flags enabled (`1`).
4. **QA Observation on `freshmart_cashier` Role (`role_id=165`):** `freshmart_cashier` currently has `manage_products` assigned in `role_has_permissions`. Under C1.5's permission-based rule (`$user->can('manage_products')`), `cashier.central@freshmart.demo` is authorized to override prices; testing unauthorized price override in live QA requires a cashier role **without** `manage_products`.

---

## 3. Live QA Test Execution Matrix

### Step 2 — C1.7 / C1.8 POS Checkout
| Test ID | Preconditions | Exact Steps Performed | Expected Result | Actual Result | Status | Evidence / Issues |
|---|---|---|---|---|---|---|
| **QA-C1.7-01** | Live Chrome connected to `http://127.0.0.1:8000/app/user/pos` with test cashier account | Attempted to connect Chrome DevTools verifier (`e422caab-cc58-40c1-96a9-0abd2f0d04e6`) to open `/app/login` and `/app/user/pos` | Single cash checkout succeeds (`201`) with `Idempotency-Key`, Submit buttons disable during submit, double-click prevented, retry reuses same `Idempotency-Key` | Halted immediately on Chrome connection error (`DevToolsActivePort` `ENOENT`); no browser actions executed | **BLOCKED** | Browser connection error (Section 2) |
| **QA-C1.8-01** | Live Chrome connected to `/app/user/pos` | Same as above | Failed checkout preserves cart, discounts, taxes, shipping, notes, and split payment entries; loader recovers; cart clears only after HTTP `2xx` | Halted immediately on Chrome connection error (`DevToolsActivePort` `ENOENT`); no browser actions executed | **BLOCKED** | Browser connection error (Section 2) |

### Step 3 — C1.4 Private Export
| Test ID | Preconditions | Exact Steps Performed | Expected Result | Actual Result | Status | Evidence / Issues |
|---|---|---|---|---|---|---|
| **QA-C1.4-01** | Live Chrome connected; authorized account signed in | Attempted to connect Chrome DevTools verifier to open `/app/user/sales` and trigger PDF/Excel exports | `GET /api/private-files/...` fetched via Axios Blob with Sanctum Bearer token (`200`); file downloads cleanly | Halted immediately on Chrome connection error (`DevToolsActivePort` `ENOENT`) | **BLOCKED** | Browser connection error (Section 2) |
| **QA-C1.4-02** | Logged-out browser session attempting direct `/api/private-files/...` URL | Not executed due to Chrome connection block | Unauthenticated access denied (`401`) | Not executed | **BLOCKED** | Browser connection error (Section 2) |

### Step 4 — C1.2 `manage_reports` RBAC
| Test ID | Preconditions | Exact Steps Performed | Expected Result | Actual Result | Status | Evidence / Issues |
|---|---|---|---|---|---|---|
| **QA-C1.2-01** | Existing local test account with **only** `manage_reports` permission + live browser | Audited `roles` & `role_has_permissions` in `digital_inventory_pos` (read-only) | Reports & permitted exports return `200`; sale/payment/quotation/purchase/return mutations return `403` | No existing local role/account has only `manage_reports` (and Chrome unavailable); per Rule #9/#10, did not create/alter roles | **BLOCKED** | Missing `manage_reports`-only local test account + Chrome unavailable |

### Step 5 — C1.3 `PlanFeature` Enforcement
| Test ID | Preconditions | Exact Steps Performed | Expected Result | Actual Result | Status | Evidence / Issues |
|---|---|---|---|---|---|---|
| **QA-C1.3-01** | Existing local accounts with enabled features, sub-user under Store Admin, and Super Admin + live browser | Audited `subscriptions` & `plan_features` in `digital_inventory_pos` (read-only); attempted Chrome connect | Enabled features accessible for Store Admin & sub-user; Super Admin exempt | Chrome unavailable (`DevToolsActivePort` `ENOENT`) | **BLOCKED** | Browser connection error (Section 2) |
| **QA-C1.3-02** | Existing local accounts with disabled `PlanFeature` flags and an expired subscription | Audited `subscriptions` & `plan_features` in `digital_inventory_pos` (read-only) | Disabled and expired features return `403` | Both existing subscriptions (`sub_id=1`, `sub_id=447`) are active with all 7 flags `= 1`; per Rule #3/#9, did not alter persistent DB | **BLOCKED** | Missing disabled/expired test subscriptions + Chrome unavailable |

### Step 6 — C1.1 / C1.5 Tenant Isolation
| Test ID | Preconditions | Exact Steps Performed | Expected Result | Actual Result | Status | Evidence / Issues |
|---|---|---|---|---|---|---|
| **QA-C1.1-01** | Two existing local tenants (`admin@stockmate.com` & `owner@freshmart.demo`) + live browser | Verified both tenant owners & stores exist in `digital_inventory_pos`; attempted Chrome connect | `today-sales-overall-report` payment totals are strictly tenant-specific | Chrome unavailable (`DevToolsActivePort` `ENOENT`) | **BLOCKED** | Browser connection error (Section 2) |
| **QA-C1.5-01** | Cross-tenant product access attempt + unauthorized cashier price override attempt + live browser | Audited `freshmart_cashier` permissions in `digital_inventory_pos` (read-only); attempted Chrome connect | Cross-tenant product rejected (`422`); unauthorized cashier price override rejected (`422`) | Chrome unavailable (`DevToolsActivePort` `ENOENT`); also noted `freshmart_cashier` currently holds `manage_products` | **BLOCKED** | Chrome unavailable; `freshmart_cashier` includes `manage_products` (requires non-`manage_products` cashier role for unauthorized-override live QA) |

---

## 4. Safety & Boundary Confirmation

- **Zero code, test, configuration, `.env`, compiled asset, migration, or persistent database changes made.**
- **Zero `cache:clear` or `optimize:clear` commands executed.**
- **Zero secrets, passwords, or Bearer tokens printed or recorded.**
- **Zero Git commits, pushes, deployments, or production access.**
- **Phase C2 has NOT been started.**

---

**Next Steps to Unblock Local Live QA:**
1. Open standard Google Chrome (default profile) and enable remote debugging at `chrome://inspect/#remote-debugging` so `/Users/macminim4/Library/Application Support/Google/Chrome/DevToolsActivePort` is created.
2. Optionally provision dedicated local QA accounts (with explicit approval): a `manage_reports`-only staff account, a cashier account without `manage_products`, and a test tenant with disabled/expired plan features.

Stopping here as instructed.
