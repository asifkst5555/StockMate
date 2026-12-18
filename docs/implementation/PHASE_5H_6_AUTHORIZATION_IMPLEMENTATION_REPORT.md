# StockMate — Phase 5H.6 Authorization Implementation Report

**Date:** 2026-11-30  
**Scope:** Subscription authorization remediation; no deployment, commit, staging, branch operations, database writes, migrations, or production configuration changes.

## Executive summary

The Phase 5H.5 issue was caused by customer portal controllers resolving every authenticated tenant subuser to its account owner, then returning owner subscription and payment data. The account routes had authentication, verification, and active-user middleware, but no common role authorization gate. Some individual offer methods already blocked non-owners; overview, usage, plan catalog, history, payments, and legacy reads did not.

A centralized `subscription_owner` middleware now protects customer account subscription APIs, the legacy subscription API family, and payment-session initiation. It uses `SubscriptionOwnershipResolver` role checks; account-owner requests are tied to their own resolved owner ID. Super Admin access passes unchanged. The customer portal UI has a guard that renders no child/page data unless owner status is resolved and authorized; the portal action screen, history, payments, plans, offers, legacy subscription pages, and plan comparison paths are covered by that guard or route filtering.

**Implementation is complete, but backend verification is incomplete.** The focused backend tests were added but could not be executed because Docker access was denied and PHP is not installed on the host. Per the requested verdict rule, this report does not claim the vulnerability is resolved.

## Root cause

Before Phase 5H.6, `CustomerSubscriptionPortalController` called `resolveAccountOwner()` in usage/history/payment queries. The resolver intentionally maps tenant subusers to their owner. That mapping is useful for tenant-wide computations but was incorrectly treated as authorization to reveal owner billing records. The `/api/account/subscription/*` route group had only `auth:sanctum`, `verified`, and `active_user`. Frontend tabs were also rendered to subusers, with only some plan-change/offer buttons hidden.

Private offer validate/redeem already had explicit Account Owner checks. Legacy subscription creation also had an owner check, but legacy read routes and payment-session initiation did not share a consistent backend guard.

## Authorization design

- Added `EnsureSubscriptionAccountOwner` as a route middleware. It allows Super Admin, or an Account Owner recognized by `SubscriptionOwnershipResolver` whose resolved owner ID equals the authenticated user ID. Everyone else receives JSON HTTP 403.
- Registered the `subscription_owner` middleware alias in `app/Http/Kernel.php`.
- Applied it to all `/api/account/subscription/*` endpoints and the customer-facing legacy subscription endpoints (`subscriptions`, `plans`, `current-plan`, `compare/{plan}`, payment-method discovery, subscription creation) plus all four payment-session initiation endpoints.
- Existing Sadmin management endpoints remain in their `auth:sanctum` + `role:superadmin` group and were not changed. Signed/verified gateway return callbacks remain available to the provider flow; review found they settle only a server-created `PaymentIntent` after provider confirmation and matching references. They do not accept client `user_id` as the subscription owner.
- Added `SubscriptionAccountGuard` around subscription pages in `AdminApp`. Owners are allowed only after `allConfigData.is_sub_user` is resolved false; Super Admin is allowed; subusers and unresolved identity state receive an accessible permission-denied alert without rendering/fetching child page data. Direct route filtering also covers `compare-plan`.
- Added the denial message to all supported locale JSON files.

## Role-based access matrix

| Actor | Customer subscription overview/usage/plans/history/payments | Offer validate/redeem | Legacy subscription/payment-session APIs | Super Admin management APIs |
|---|---|---|---|---|
| Unauthenticated | 401 | 401 | 401 | 401 |
| Account Owner | Own account only | Own eligible offers | Allowed; server derives owner | 403 |
| Tenant subuser (cashier/staff/non-owner) | 403 | 403 | 403 | 403 |
| Super Admin | Allowed by customer API policy | Existing customer API allowance retained | Allowed by customer API policy | Existing routes remain allowed |
| Different Account Owner | Own account only; submitted IDs are ignored | Own assignments only | Own account only | 403 |

## Protected endpoint inventory

All customer API endpoints are within `auth:sanctum`, `verified`, and `active_user`; the table names the additional policy and expected result.

| Endpoint | Additional authorization | Tenant ownership/data scope | Non-owner result |
|---|---|---|---|
| `GET /api/account/subscription` | `subscription_owner` | Authenticated owner resolved server-side | 403 |
| `GET /api/account/subscription/usage` | `subscription_owner` | Counts derived from authenticated owner’s stores/tenant IDs | 403 |
| `GET /api/account/subscription/plans` | `subscription_owner` | Public plan catalog exposed only to owner/Super Admin session | 403 |
| `GET /api/account/subscription/history` | `subscription_owner` | Controller filters by authenticated owner ID; ignores caller `user_id`/`store_id` | 403 |
| `GET /api/account/subscription/payments` | `subscription_owner` | Controller filters by authenticated owner ID; ignores caller `user_id`/`store_id` | 403 |
| `POST /api/account/subscription/validate-offer` | `subscription_owner` + existing owner check | Offer target resolved for authenticated owner | 403 |
| `POST /api/account/subscription/redeem-offer` | `subscription_owner` + existing owner check | Target and subscription owner derived server-side; transactional offer lock | 403 |
| `GET /api/subscriptions`, `/api/plans`, `/api/current-plan`, `/api/compare/{plan}`, `/api/subscription/payment-methods` | `subscription_owner` | Existing controller user context, owner only | 403 |
| `POST /api/subscription` | `subscription_owner` + existing controller owner validation | Server resolves owner; submitted stores are checked against that owner | 403 |
| `POST /api/{stripe,paypal,razorpay,paystack}/generate-session` | `subscription_owner` | Session is created for authenticated owner | 403 |
| `/api/sadmin/subscriptions/*`, plans, offers, audit routes | Existing `role:superadmin` middleware | Administrative workflow unchanged | 403 |
| Provider payment-success callbacks | Provider confirmation + server-created PaymentIntent matching | Settlement uses persisted intent/verified provider references | Not an interactive account-data API; remains compatible with gateway redirects |

## Files changed during Phase 5H.6

- `app/Http/Kernel.php`
- `app/Http/Middleware/EnsureSubscriptionAccountOwner.php` (new)
- `routes/api.php`
- `resources/pos/src/AdminApp.js`
- `resources/pos/src/components/subscription-portal/SubscriptionAccountGuard.jsx` (new)
- `resources/pos/src/__tests__/subscriptionAccountGuard.test.js` (new)
- `resources/pos/src/locales/ar.json`
- `resources/pos/src/locales/cn.json`
- `resources/pos/src/locales/en.json`
- `resources/pos/src/locales/fr.json`
- `resources/pos/src/locales/gr.json`
- `resources/pos/src/locales/sp.json`
- `resources/pos/src/locales/tr.json`
- `resources/pos/src/locales/vi.json`
- `tests/Feature/SubscriptionCustomerPortalTest.php` (already untracked before this phase; edited in place)
- `PHASE_5H_6_AUTHORIZATION_IMPLEMENTATION_REPORT.md` (new)
- `PHASE_5H_6_SECURITY_TEST_REPORT.md` (new)

## Verification and remaining risk

- Frontend Jest: 14 suites, 119/119 tests passed, including five guard cases for owner, Super Admin, cashier, and admin-marked subuser, plus unresolved identity.
- Isolated production Mix build: compiled successfully in a temporary directory; no compiled project artifact was overwritten. Four existing Autoprefixer `color-adjust` deprecation warnings and an outdated Browserslist database notice were emitted.
- Backend authorization tests: added, **not executed**. Docker socket permission denied; no PHP CLI is installed. This leaves backend enforcement unverified by execution.
- Browser QA: not run; no isolated application/browser service was available.
- Database: unverified, no database query or write occurred.
- Feature flags remain false (`enforce_lifecycle_access=false`, `enforce_quotas=false`, `reminders_enabled=false`).
- The Phase 5H.5 reported database baseline remains historical only: plans 1, subscriptions 114, plan_limits 0, private offers 0, audit logs 0, reminder logs 0. `plan_limits=0` remains a blocker to any quota enforcement activation.
- `git diff --check` reports trailing whitespace in the pre-existing, unrelated `resources/pos/src/components/sales/Sales.js:555`; that file was not changed during H6.
- This shared checkout had extensive unrelated pre-existing modifications/deletions/untracked work. H6 changes are listed above; no unrelated file was intentionally changed. No files were staged, restored, deleted, committed, or deployed.

**Verdict: B. SECURITY FIX IMPLEMENTED — VERIFICATION INCOMPLETE.** Do not call the security issue resolved until the backend tests execute successfully in the isolated PHPUnit database.
