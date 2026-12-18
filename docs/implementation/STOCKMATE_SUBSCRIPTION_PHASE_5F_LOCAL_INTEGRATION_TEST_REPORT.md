# StockMate SaaS — Phase 5F Local Integration Test Report
## Complete End-to-End Local Verification & Prioritized Remediation Roadmap

**Date:** 2026-11-30  
**Project:** `/Users/macminim4/Projects/Stock_Mate`  
**Environment:** Local Docker (`digital_inventory_pos_app` at `http://localhost:8000` + `digital_inventory_pos_mysql`)  
**Scope:** Full 12-area local integration audit (no deployment, no flag activation, no DB mutations).

---

## 1. Executive Summary

Live local integration testing against `http://localhost:8000` and MySQL (`plans=1`, `subscriptions=114`) confirmed that authentication, Super Admin APIs, Customer Portal APIs, multi-store ownership resolution (`owner@freshmart.demo` + `cashier.central@freshmart.demo`), multi-store quota aggregation (`stores=3/3`, `products=487`, `monthly_sales=91`), and dry-run reminders (`evaluated=114, sent=2, skipped=112`) all work end-to-end against real local data.

Testing also uncovered **1 High-priority bug** (broken pagination query formatting in `Subscription History` & `Payment History`), **2 Medium-priority bugs** (`PrivateOfferSection` hardcoding `TYPE_MANUAL` on `$0` offers; `GlobalSubscriptionBanner` showing `READ_ONLY` copy while legacy `CheckSubscription` still blocks `GET` when `enforce_lifecycle_access=false`), **2 Low-priority UX issues**, and **1 environment block** (macOS `EPERM` on Chrome `DevToolsActivePort` prevented live Chrome visual inspection).

---

## 2. Live Local Integration Results (12 Audit Areas)

| # | Area | Local Test Method | Observed Result | Issues Found |
|---|---|---|---|---|
| 1 | **Plans & Admin Management** | `curl` `POST /api/login` (`superadmin@stockmate.com`) + `GET /api/sadmin/plans`, `/subscriptions`, `/subscription-audit-logs` | All returned HTTP `200` with Plan #1477 (`Test 7 Days Plan`) and 114 subscriptions | None |
| 2 | **Private Offers & Redemption** | `GET /api/sadmin/private-offers` (`200`), `SubscriptionPhase3PrivateOffersHttpTest` (`10/10`), code inspection of `PrivateOfferSection.jsx` | Backend validation, pricing, locking & anti-replay pass | **BUG-5F-02** (`TYPE_MANUAL` hardcoded for `$0` offers) |
| 3 | **Customer Subscription Portal** | `curl` `GET /api/account/subscription`, `/usage`, `/plans`, `/history`, `/payments` (`admin@stockmate.com`) | All 5 GET endpoints returned HTTP `200` with accurate lifecycle & quota JSON | **BUG-5F-01** (Pagination broken on page 2+) |
| 4 | **Lifecycle & Grace Period** | `tinker` `SubscriptionAccessService` on `owner@freshmart.demo` (`ACTIVE`, `358` days left) + `admin@stockmate.com` (`READ_ONLY` / `EXPIRED`) + `SubscriptionLifecycleEnforcementTest` (`10/10`) | Accurately evaluates all 6 states; renewal routes remain exempt | None (when `enforce_lifecycle_access=true`) |
| 5 | **Quota Enforcement (7 Resources)** | `tinker` `SubscriptionQuotaService::evaluateQuota()` on `owner@freshmart.demo` + `SubscriptionQuotaEnforcementTest` (`7/7`) | `stores: 3/3 (allowed: false)`, `products: 487 (unlimited)`, `monthly_sales: 91 (unlimited)` | None |
| 6 | **Automated Reminders & Scheduler** | `php artisan subscriptions:send-reminders --dry-run --force` against live 114 subscriptions + `SubscriptionRemindersTest` (`5/5`) | `evaluated=114, sent=2, retried=0, failed=0, skipped=112`; zero DB writes | None |
| 7 | **Global Banners & Quota Alerts** | Jest `subscriptionPortalGlobal.test.js` (`7/7`) + `MasterLayout.js` / `GlobalSubscriptionBanner.jsx` inspection | Renders `GRACE_ACCESS`, `READ_ONLY`, `RESTRICTED`, `QUOTA_EXCEEDED` cleanly | **BUG-5F-03**, **UX-5F-02** |
| 8 | **Login/Logout & Store Switching** | `curl` `POST /api/login` & `/api/logout` + `authAction.js` & `storeAction.js` inspection | Login/logout tokens work cleanly; Redux resets on logout & refreshes on `changeStore` | None |
| 9 | **Multi-Store & Tenant Isolation** | `tinker` `SubscriptionAccessService` comparing `owner@freshmart.demo` (`547`) vs `cashier.central@freshmart.demo` (`552`) | Both resolve to `owner_id: 547`; `is_owner: true` vs `false` | None |
| 10 | **Renewal & Payment History** | `GET /api/account/subscription/history` (`200`) & `/payments` (`200`) + `SubscriptionCustomerPortalTest` (`24/24`) | Tenant-isolated data returned; SEC-P4-02 blocks cashier `POST /api/subscription` | **BUG-5F-01** (Page 2+ pagination) |
| 11 | **Existing POS & Backward Compatibility** | `curl -g GET /api/products?page[size]=5` & `GET /api/config` (`200`) with `admin@stockmate.com` | `enforce_lifecycle_access=false` preserves legacy `CheckSubscription` (`403` on expired `admin@stockmate.com`); `config` returns `200` | **BUG-5F-03** (Banner copy mismatch while flag=false) |
| 12 | **Responsive Frontend & Navigation** | Jest (`109/109`) + `asideConfig.js` / `routes.js` inspection; **Live Chrome blocked by macOS `EPERM`** | Routes & Bootstrap responsive classes verified; live Chrome rendering **unverified** due to `EPERM` | **UX-5F-01**, **ENV-5F-01** |

---

## 3. Categorized Findings

### Critical Bugs
- **None.**

### High-Priority Bugs
- **BUG-5F-01 — Broken Pagination in `SubscriptionHistoryTab.jsx` & `PaymentHistoryTab.jsx`:**
  - `SubscriptionHistoryTab.jsx` and `PaymentHistoryTab.jsx` call `fetchPortalHistory({ per_page: 15, page })` and `fetchPortalPayments({ per_page: 15, page })`.
  - `subscriptionPortalAction.js` passes those objects to `requestParam(params)` (`resources/pos/src/shared/requestParam.js`), which expects `{ pageSize, page, order_By: "" }` and outputs `?sort=-undefined&page[number]=2`.
  - `CustomerSubscriptionPortalController` uses Laravel `->paginate($perPage)`, which reads `?page=2` and `?per_page=15`. Clicking page 2+ in the UI always returns page 1.

### Medium-Priority Bugs
- **BUG-5F-02 — `PrivateOfferSection.jsx` Hardcodes `payment_type: 3` (`TYPE_MANUAL`):**
  - Even when `offerValidation.pricing.final_price === 0` (100% discount or `$0` offer), `PrivateOfferSection.jsx` submits `payment_type: 3` (`TYPE_MANUAL`), preventing instant free activation (`TYPE_FREE = 0`).
- **BUG-5F-03 — `GlobalSubscriptionBanner` Shows `READ_ONLY` Copy While `enforce_lifecycle_access = false`:**
  - When `enforce_lifecycle_access` is `false`, `GET /api/account/subscription` returns `access_mode: "READ_ONLY"` for expired accounts, so `GlobalSubscriptionBanner` says *"You can view existing records"*, even though legacy `CheckSubscription` returns `403` on `GET /api/products`. (Resolves naturally once `enforce_lifecycle_access = true`, or can be clarified.)

### Low-Priority UI/UX Problems
- **UX-5F-01:** `asideConfig.js` uses literal `title: "Subscription"` instead of a translation key in `en.json`, causing `react-intl` missing-message console warnings.
- **UX-5F-02:** When `GlobalSubscriptionBanner` renders `GRACE_ACCESS` purely from response headers before `fetchPortalSubscription()` finishes, `graceDaysRemaining` defaults to `0` briefly.

### Security Weaknesses
- **None new** beyond Phase 5E (Eloquent-only `SubscriptionAuditLog` immutability boundary; frontend banners are UX-only).

### Performance Concerns
- `MasterLayout.js` fetches `GET /api/account/subscription` once per session when `!portalSubscription`; `SubscriptionReminderService` uses `chunkById(100)`. No N+1 or polling loops detected.

### Technical Debt & Environment Blocks
- **TD-5F-01:** Legacy `tests/Feature/SubscriptionAndPaymentSecurityTest.php` lacks `Schema::create()` in `setUp()`, failing under SQLite `:memory:`.
- **ENV-5F-01:** Chrome DevTools MCP blocked by macOS `EPERM` on `/Users/macminim4/Library/Application Support/Google/Chrome/DevToolsActivePort`.

---

## 4. Prioritized Remediation Roadmap

1. **P1 (High) — Fix Pagination Query String in `subscriptionPortalAction.js`:** Replace `requestParam(params)` with `URLSearchParams` (`?per_page=...&page=...`) in `fetchPortalHistory` and `fetchPortalPayments`, and add a Jest unit test verifying `?page=2&per_page=15` is sent.
2. **P2 (Medium) — Support `TYPE_FREE` (`0`) for `$0` Offers in `PrivateOfferSection.jsx`:** Automatically use `payment_type: 0` when `offerValidation.pricing.final_price === 0` (or let user choose), and display `"Activate Free Offer"` CTA.
3. **P3 (Low) — Add Translation Key in `en.json` & `asideConfig.js`:** Add `"subscription.portal.title": "Subscription"` to `en.json` and reference it in `asideConfig.js` to eliminate `react-intl` console warnings.
4. **P4 (Environment) — Grant Chrome Files & Folders Permission:** Once macOS `DevToolsActivePort` permission is granted, run live Chrome visual QA on `/#/app/user/manage-subscription/portal`.

---

## 5. Database Integrity Verification

- `plans = 1`, `subscriptions = 114`, `plan_limits = 0`, `private_plan_offers = 0`, `subscription_audit_logs = 0`, `subscription_reminder_logs = 0` (100% unchanged).
