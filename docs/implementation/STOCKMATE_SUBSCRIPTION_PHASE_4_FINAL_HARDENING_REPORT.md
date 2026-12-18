# StockMate SaaS — Phase 4 Final Hardening Report
## SEC-P4-02 Remediation, Final Regression & Git Checkpoint

**Date:** 2026-11-30  
**Project:** `/Users/macminim4/Projects/Stock_Mate`  
**Phase:** 4 — Final Hardening & Readiness  
**Status:** ✅ COMPLETE

---

## 1. TASK 1 — SEC-P4-02 Remediation (`POST /api/subscription`)

### Investigation Findings
- **Route:** `POST /api/subscription` -> `SubscriptionAPIController::createSubscription` (in `routes/api.php`, inside `auth:sanctum, verified, active_user` middleware).
- **Caller:** Frontend Redux action `createSubscription` (`resources/pos/src/store/action/plansAction.js:172` via `apiBaseURL.CREATE_SUBSCRIPTION = "subscription"`), used by `ComparePlan.jsx`.
- **Vulnerability:** `createSubscription()` previously did not check the caller's role (`Role::ADMIN` / `Role::SUPER_ADMIN`), did not validate that submitted `stores[]` belonged to the caller's account, and did not verify `$plan->is_active`. Any sub-user (e.g., `cashier`) with an authenticated token could call `POST /api/subscription` and create a subscription under their own `Auth::id()`.

### Remediation Applied (`app/Http/Controllers/API/SubscriptionAPIController.php`)
1. Injected `SubscriptionOwnershipResolver` (optional constructor parameter for backwards compatibility).
2. Enforced Account Owner / Super Admin authorization at entry:
   - Non-Account-Owner callers (e.g., `cashier` / sub-users) receive `403` (`Only Account Owners can create or modify subscriptions.`).
3. Resolved `$ownerId = $this->ownershipResolver->resolveSubscriptionOwnerId($user) ?? (int) Auth::id()`, ignoring any client-submitted `user_id`.
4. Verified `$plan->is_active !== false` (returns `422` for inactive plans).
5. Verified submitted `stores[]` IDs belong to `$ownerId` via `Store::withoutGlobalScopes()->where('user_id', $ownerId)->whereIn('id', $uniqueStoreIds)->count()`, returning `403` on unauthorized store IDs.
6. Preserved existing SEC-A3 `TYPE_MANUAL` (starts `PENDING`) and `TYPE_FREE` (`$plan->price == 0`) workflows for legitimate Account Owners.

### New Authorization HTTP Feature Tests (`tests/Feature/SubscriptionCustomerPortalTest.php`)
| Test ID | Description | Result |
|---|---|---|
| **P4-20** | Account Owner (`Role::ADMIN`) creates manual subscription (`PENDING`); client `user_id` spoofing ignored | ✅ PASS |
| **P4-21** | Account Owner activates `$0` free plan (`ACTIVE`) via `POST /api/subscription` | ✅ PASS |
| **P4-22** | Sub-user (`cashier`) blocked from `POST /api/subscription` (`403`) | ✅ PASS |
| **P4-23** | Account Owner blocked from attaching another tenant's `stores[]` (`403`) | ✅ PASS |
| **P4-24** | Inactive plan (`is_active=false`) rejected (`422`) | ✅ PASS |

---

## 2. TASK 2 — Final Regression & Legacy SQLite Investigation

### Passing Suites (After Final Edit)
| Suite | Command | Result |
|---|---|---|
| Phase 4 HTTP + SEC-P4-02 Tests | `docker exec -i digital_inventory_pos_app php artisan test tests/Feature/SubscriptionCustomerPortalTest.php --verbose` | **24/24 PASS** (0.75s) |
| Phase 3 HTTP Feature Tests | `docker exec -i digital_inventory_pos_app php artisan test tests/Feature/SubscriptionPhase3PrivateOffersHttpTest.php` | **10/10 PASS** (0.35s) |
| Complete Unit Test Suite (Phases 1–3 + Core) | `docker exec -i digital_inventory_pos_app php artisan test tests/Unit/` | **107/107 PASS** (1.88s) |
| Frontend Production Build | `cd /Users/macminim4/Projects/Stock_Mate && npm run prod` | **0 errors**, 4 pre-existing autoprefixer warnings |

**Total Verified Passing:** **141/141 tests** (24 Phase 4 + 10 Phase 3 + 107 Unit).

### Legacy SQLite Test Failure Investigation
- Running `tests/Feature/SubscriptionAndPaymentSecurityTest.php` under the default `phpunit.xml` SQLite `:memory:` configuration fails at `setUp()` line 52 with:
  `SQLSTATE[HY000]: General error: 1 no such table: tenants`
- **Root Cause:** Legacy feature tests written prior to the SQLite in-memory `createSchemaTables()` pattern assume a pre-migrated database and do not use `RefreshDatabase` or `Schema::create()` in `setUp()`. They were left unmodified so unrelated legacy test harnesses are not altered.

---

## 3. TASK 3 — Git Checkpoint Inspection

- **Branch:** `main`
- **Staged changes:** None (`0` staged files)
- **Database baseline:** `plans=1`, `subscriptions=114`, `plan_limits=0`, `private_plan_offers=0`, `subscription_audit_logs=0` (unchanged)
- **Important Note on Shared Files:** Because Phases 1–3 and prior workspace work are currently uncommitted on `main`, shared files such as `routes/api.php`, `app/Repositories/SubscriptionRepository.php`, `resources/pos/src/constants/index.js`, `resources/pos/src/store/reducers/index.js`, `resources/pos/src/routes.js`, and `resources/pos/src/config/asideConfig.js` contain both Phase 1–3 hunks and Phase 4 hunks. Committing `routes/api.php` alone without Phase 3 controllers (`PrivatePlanOfferAPIController`, `SubscriptionAuditAPIController`) would leave broken route references in that commit. Therefore, all working tree changes were preserved intact without discarding or prematurely splitting commits.

### Clean Phase 4 File Inventory (Ready to Stage After/With Phase 1–3)
**New Phase 4 Files:**
- `app/Http/Controllers/API/CustomerSubscriptionPortalController.php`
- `resources/pos/src/store/action/subscriptionPortalAction.js`
- `resources/pos/src/store/reducers/subscriptionPortalReducer.js`
- `resources/pos/src/components/subscription-portal/` (`index.jsx`, `AccessModeBanner.jsx`, `PaymentHistoryTab.jsx`, `PrivateOfferSection.jsx`, `PublicPlanCatalog.jsx`, `SubscriptionHistoryTab.jsx`, `SubscriptionStatusCard.jsx`, `UsageQuotaCard.jsx`)
- `tests/Feature/SubscriptionCustomerPortalTest.php`
- Phase 4 reports (`STOCKMATE_SUBSCRIPTION_PHASE_4_*.md`, `STOCKMATE_SUBSCRIPTION_PHASE_5_ROADMAP.md`)

**Modified Files with Phase 4 Changes:**
- `app/Http/Controllers/API/SubscriptionAPIController.php` (SEC-P4-02 hardening — Phase 4 only)
- `app/Repositories/SubscriptionRepository.php` (`offer_id` / `offer_payable_amount` support)
- `routes/api.php` (`/api/account/subscription/*` group)
- `resources/pos/src/constants/index.js`, `resources/pos/src/store/reducers/index.js`, `resources/pos/src/routes.js`, `resources/pos/src/config/asideConfig.js`
- `public/js/app.js`, `public/mix-manifest.json`
