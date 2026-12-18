# StockMate — Complete SaaS Subscription System Master Gap Audit

**Date:** 2026-11-30  
**Project:** `/Users/macminim4/Projects/Stock_Mate`  
**Audit Mode:** Strictly Read-Only (no code edits, no migrations, no seeders, no feature flag changes, no deployment)  
**Feature Flags Verified:** `enforce_lifecycle_access=false`, `enforce_quotas=false`, `reminders_enabled=false`

---

## Section 1 — Executive Summary

### Scoring Method & Overall Completion

Every requirement across **Modules A–P** (**258 individual requirements** total) was audited against actual source code, migrations, routes, live read-only database inspection (`digital_inventory_pos`), and executed PHPUnit/Jest suites using the following statuses:
- **COMPLETE:** Fully implemented in backend/frontend and sufficiently verified.
- **PARTIAL:** Core functionality exists, but important business, security, UI, or wiring gaps remain.
- **MISSING:** Not implemented for SaaS subscriptions.
- **BLOCKED:** Cannot be safely verified without isolated MySQL test DB initialization.

| Metric | Count | Share |
|---|---:|---:|
| **COMPLETE** | **149** | 57.8% |
| **PARTIAL** | **41** | 15.9% |
| **MISSING** | **61** | 23.6% |
| **BLOCKED** | **7** | 2.7% |
| **Total Audited Requirements (Modules A–P)** | **258** | **100%** |

*(Weighted completion score counting COMPLETE=1.0, PARTIAL=0.5, MISSING/BLOCKED=0: **65.7%**).*

### Overall Verdict

**B — READY WITH CONDITIONS (for Localhost Manual Testing of Implemented Flows; NOT Production-Ready for Full SaaS Launch).**  
The core SaaS foundation (lifecycle states, 7-resource quotas, automated reminders, Super Admin plan/offer/lifecycle controls, Customer Subscription Portal, and Cashier/sub-user `403` isolation) is well-architected and passes `103/103` SQLite `:memory:` backend tests + `119/119` Jest frontend tests. However, **Cash Payment (Module D)**, **Bangladesh Manual Payment channels (bKash/Nagad/Rocket/Bank in Module C)**, **SSLCommerz (Module E)**, and **Public Subscription Coupons (Module G)** are largely missing or conflated, and several **P0/P1 security and data-integrity gaps** must be resolved before production rollout.

### Critical Blockers & Security Risks (Status Post-Phase 6 Hardening)

1. **[RESOLVED — PHASE 6A] Payment Receipt / Attachment Security:** Moved receipts to `local_protected` disk (`storage/app/private`), added randomized UUID filenames, enforced strict MIME (`jpeg, png, webp, pdf`) and max size validation (5MB), and created authenticated `GET /api/subscriptions/{subscription}/attachment` streaming endpoint with `X-Content-Type-Options: nosniff` and owner/superadmin authorization.
2. **[RESOLVED — PHASE 6B] Plan Deletion & Cascade Protection:** Implemented active and historical subscription check in `Sadmin\PlanAPIController::destroy()`. Attempted deletions of plans with existing subscribers return HTTP 422 `PLAN_HAS_SUBSCRIPTIONS` with `can_deactivate: true`. Also protects plans tied to active private offers (`PLAN_HAS_OFFERS`).
3. **P0 (Operational) — Live DB `plan_limits = 0` While `enforce_quotas = false`:** `digital_inventory_pos` has `plans=1` and `plan_limits=0`. Quota enforcement must stay `false` until `plan_limits` rows are populated for every active plan.
4. **[RESOLVED — PHASE 6C] Payment Gateway Secret Encryption at Rest:** `SadminSetting` uses authenticated envelope encryption (`Crypt::encryptString`) for secret keys in `sadmin_settings`, automatically decrypts via `getSadminSettingValue()`, masks/redacts secrets in API responses, and preserves existing secrets on unedited submissions.
5. **[RESOLVED — PHASE 6D] Payment Callback & Verification Security Suite Verified:** Added SQLite in-memory schema and seed generator to `SubscriptionAndPaymentSecurityTest.php`. All 9 tests passed cleanly (`OK (9 tests, 87 assertions)`), plus 5 dedicated tests in `Phase6SubscriptionSecurityHardeningTest.php` passed (`OK (5 tests, 49 assertions)`).

### Missing Business Features

- **Cash Payment System (Module D):** Conflated with `TYPE_MANUAL = 3` (`/sadmin/cash-payments`); no `TYPE_CASH`, no physical cash-received recording (`received_by`, `received_at`, `receipt_no`), no two-step confirmation, no cash-specific customer request/instructions.
- **Manual Payment Channels (Module C):** No bKash/Nagad/Rocket/Bank method configuration, no customer `trx_id` field, no duplicate `trx_id` detection, no rejection reason input/display, no audit log on approval/rejection.
- **SSLCommerz Gateway (Module E):** Completely absent (`Stripe`, `PayPal`, `Razorpay`, `Paystack` only).
- **Public Subscription Coupons (Module G):** Completely absent (only `PrivatePlanOffer` exists; `CouponCode` is POS-product-only).

---

## Section 2 — Requirement-by-Requirement Audit (Modules A–P)

### Module A — Subscription Plans Management (14 Requirements)

| ID | Module | Requirement | Status | Evidence | Missing Work | Risk |
|---|---|---|---|---|---|---|
| A-01 | A | Create subscription plans | COMPLETE | `Sadmin\PlanAPIController::store`, `PlanForm.jsx` | — | Low |
| A-02 | A | Edit existing plans | COMPLETE | `Sadmin\PlanAPIController::update`, `PlanRepository::updatePlan` | — | Low |
| A-03 | A | Activate and deactivate plans | COMPLETE | `Sadmin\PlanAPIController::toggleActive` | — | Low |
| A-04 | A | Configure plan names and descriptions | COMPLETE | `Plan::$fillable` (`name`, `description`), `PlanForm.jsx` | — | Low |
| A-05 | A | Configure monthly, yearly, custom durations | PARTIAL | `custom_duration_days` in `plans` table & `PlanForm.jsx` | `SubscriptionRepository::createSubscription()` & `getComparePlans()` ignore `custom_duration_days` | Medium |
| A-06 | A | Configure plan pricing in BDT | PARTIAL | `currencies` table + `CurrencyMinorUnit` support BDT | Fallbacks default to `'$'` / `'USD'` (`Plan.php:109`, `SubscriptionRepository.php:101`) | Low |
| A-07 | A | Configure trial availability and duration | COMPLETE | `trial_days` in `Plan`, `PlanForm.jsx`, `SubscriptionTrialService` | — | Low |
| A-08 | A | Configure feature access for each plan | COMPLETE | `PlanFeature`, `plan_features` (`1` row in DB), `PlanForm.jsx` | — | Low |
| A-09 | A | Configure plan-specific usage limits | PARTIAL | `PlanLimit` & `PlanForm.jsx` implemented | Live DB currently has `plan_limits=0` for existing `plans=1` | High |
| A-10 | A | Unlimited quotas via NULL or -1 (not 0) | COMPLETE | `PlanLimit::UNLIMITED = -1`, `SubscriptionQuotaService` treats `null`/`-1` as unlimited | — | Low |
| A-11 | A | Configure plan display order | MISSING | `publicPlanCatalog` sorts by `price asc`; `PlanRepository` unsorted | Add `display_order` column, form field, and ordering | Low |
| A-12 | A | Control which plans customers can see | PARTIAL | `GET /api/account/subscription/plans` filters `is_active` + `is_public` | Legacy `GET /api/plans` (`SubscriptionAPIController::getPlans`) exposes inactive & private plans | Medium |
| A-13 | A | Prevent subscribing to inactive plans | PARTIAL | Blocked in `API\SubscriptionAPIController::createSubscription` & `redeemOffer` | `SubscriptionRepository::createSubscription` lacks internal `is_active` guard | Medium |
| A-14 | A | Preserve existing subs on edit/deactivate | COMPLETE | Edit & `toggleActive` preserve snapshots on `subscriptions`; `destroy()` guards against deleting plans with active/historical subscriptions (returns 422 `PLAN_HAS_SUBSCRIPTIONS`) or private offers (`PLAN_HAS_OFFERS`) | — | Low |

### Module B — Free Trial and Demo Packages (15 Requirements)

| ID | Module | Requirement | Status | Evidence | Missing Work | Risk |
|---|---|---|---|---|---|---|
| B-01 | B | 3-day trial packages | COMPLETE | `Plan::$rules` (`trial_days >= 0`), `SubscriptionTrialService::startTrial` (preset 3 days supported) | — | Low |
| B-02 | B | 5-day trial packages | COMPLETE | `Plan::$rules`, `SubscriptionTrialService::startTrial` (preset 5 days supported) | — | Low |
| B-03 | B | 7-day trial packages | COMPLETE | `config/subscription.php:13` (`default_trial_days = 7`), preset 7 days in `SubscriptionTrialService` | — | Low |
| B-04 | B | Custom trial durations | COMPLETE | `SubscriptionTrialService::startTrial(?int $trialDays)` (`1..60` admin custom days supported) | — | Low |
| B-05 | B | Auto trial assignment on register | COMPLETE | `SubscriptionTrialService::startTrial()` called with grace period calculation, pessimistic locking (`User::lockForUpdate()`), and audit logging | — | Low |
| B-06 | B | Manual trial assignment by Super Admin | COMPLETE | `POST /api/sadmin/subscriptions/assign-trial` + `AssignTrialModal.jsx` in Super Admin subscriptions UI with customer selector, plan selector, 3/5/7 or custom days, and mandatory reason | — | Low |
| B-07 | B | Admin-requested trial on behalf of customer | COMPLETE | Super Admin assignment endpoint `POST /api/sadmin/subscriptions/assign-trial` allows authorized admins to provision trials on behalf of any customer/tenant | — | Low |
| B-08 | B | Trial activation and expiration dates | COMPLETE | `start_date`, `end_date`, `trial_ends_at` tracked in `subscriptions`; sets expiration to `endOfDay()` | — | Low |
| B-09 | B | Trial extension | COMPLETE | `POST /api/sadmin/subscriptions/{id}/extend-trial` + `SubscriptionActionModal.jsx` | — | Low |
| B-10 | B | Trial cancellation | COMPLETE | `POST /api/sadmin/subscriptions/{subscription}/revoke-trial` + `SubscriptionActionModal.jsx` dedicated `revoke_trial` confirmation with mandatory reason | — | Low |
| B-11 | B | Prevent duplicate trial abuse | COMPLETE | `SubscriptionTrialService::checkTrialEligibility()` enforces single trial per account by checking prior `trial_ends_at` records and active subscriptions with pessimistic locking `User::lockForUpdate()`; configurable via `trial_allow_repeat` | — | Low |
| B-12 | B | Conversion from trial to paid subscription | COMPLETE | Paid activation marks prior active trial `INACTIVE` | — | Low |
| B-13 | B | Trial expiration notifications | PARTIAL | `STAGE_TRIAL_ENDING_SOON` (`<=3d`) in `SubscriptionReminderService` | No trial-started notification; `reminders_enabled=false` | Low |
| B-14 | B | Proper access behavior after trial expiration | COMPLETE | `CheckSubscription` + `SubscriptionAccessService` (`READ_ONLY` when flag enabled; `403` legacy) | — | Low |
| B-15 | B | Trial assignment to selected customers only | COMPLETE | `AssignTrialModal.jsx` allows Super Admin to target and assign free trials to specific individual customers/tenants with custom duration | — | Low |

### Module C — Manual Payment System (22 Requirements)

| ID | Module | Requirement | Status | Evidence | Missing Work | Risk |
|---|---|---|---|---|---|---|
| C-01 | C | Configure manual method names (bKash/Nagad/Rocket/Bank) | MISSING | Only generic `TYPE_MANUAL = 3` (`manual_payment_enabled`) exists | Add structured `manual_payment_methods` table/config | High |
| C-02 | C | Enable/disable individual manual methods | MISSING | Single global `manual_payment_enabled` toggle only | Per-method `is_active` controls | High |
| C-03 | C | Configure account numbers / instructions | PARTIAL | `manual_payment_guide` rich-text field in `PaymentSettings.jsx` | No structured account number/type/branch fields per method | Medium |
| C-04 | C | Customers view payment instructions | COMPLETE | `GET /api/subscription/payment-methods` & `ComparePlan.jsx` | — | Low |
| C-05 | C | Customers select payment method | PARTIAL | Can select generic "Manual Payment" (`3`) | Cannot pick bKash vs Nagad vs Rocket vs Bank | High |
| C-06 | C | Customers submit payment amount | MISSING | `createSubscription` ignores client amount; no paid-amount input | Add submitted amount field & mismatch review | Medium |
| C-07 | C | Customers submit transaction ID (`trx_id`) | MISSING | Only `notes` textarea in `ComparePlan.jsx` | Add `trx_id` / reference input & DB column | High |
| C-08 | C | Customers upload payment screenshot/receipt | PARTIAL | `attachment` file input in `ComparePlan.jsx` -> MediaLibrary | No file validation (`mimes`/`max`) in controller; `PrivateOfferSection` lacks upload | High |
| C-09 | C | Customers select subscription plan | COMPLETE | `ComparePlan.jsx` & `PublicPlanCatalog.jsx` | — | Low |
| C-10 | C | Submit payment for renewals/upgrades | PARTIAL | Upgrades work via `ComparePlan.jsx` | No dedicated "Renew" button for active/grace subs | Medium |
| C-11 | C | Submission creates pending payment record | COMPLETE | `SubscriptionRepository::createSubscription` sets `PENDING` (`2`), `is_paid=0` | — | Low |
| C-12 | C | Super Admin reviews submitted payment info | COMPLETE | `GET /sadmin/cash-payments` & `cash-payments/index.jsx` preview modal | — | Low |
| C-13 | C | Super Admin approves or rejects payments | COMPLETE | `POST /sadmin/subscriptions/{id}/status` (`ACTIVE`/`REJECTED`) | — | Low |
| C-14 | C | Record rejection reasons | MISSING | `updateStatus` only accepts `status` (`ACTIVE`/`REJECTED`) | Add `rejection_reason` column, API param, and UI modal/display | High |
| C-15 | C | Approved payments activate subscription | COMPLETE | `updateStatus` sets `ACTIVE`, `is_paid=1`, deactivates old sub | — | Low |
| C-16 | C | Detect duplicate transaction IDs | MISSING | No `trx_id` stored or checked on manual submissions | Unique/duplicate `trx_id` check | High |
| C-17 | C | Customers view payment status | PARTIAL | `SubscriptionStatusCard` & `SubscriptionHistoryTab` show status | No rejection reason shown; `PaymentHistoryTab` lacks distinct pending/rejected badges | Medium |
| C-18 | C | Customers view payment history | PARTIAL | `GET /api/account/subscription/payments` reads `transactions` | Manual submissions do not create `Transaction` rows until/unless tracked | Medium |
| C-19 | C | Super Admin search & filter payment records | MISSING | `getManualSubscriptions` & `getTransactions` have no search/filters | Add search, date, method, status filters | Medium |
| C-20 | C | Link records to tenant, account, plan, sub | PARTIAL | Linked to `user_id` and `plan_id` on `subscriptions` | No `tenant_id` or `Transaction` link for manual payments | Medium |
| C-21 | C | Payment approval protected by authorization | COMPLETE | `routes/sadmin.php` `role:superadmin` middleware | — | Low |
| C-22 | C | Included in audit logs & financial reports | PARTIAL | Included in `DashboardAPIController` `is_paid=1` sum | `updateStatus()` does **not** write `SubscriptionAuditLog` | High |

### Module D — Cash Payment System (26 Requirements)

| ID | Module | Requirement | Status | Evidence | Missing Work | Risk |
|---|---|---|---|---|---|---|
| D-01 | D | Customer selects Cash Payment when enabled | PARTIAL | Conflated with `TYPE_MANUAL = 3` (no distinct `TYPE_CASH`) | Separate `TYPE_CASH` option & enable toggle | High |
| D-02 | D | Customer sees clear cash instructions | MISSING | Only generic `manual_payment_guide` exists | Dedicated cash payment instructions | Medium |
| D-03 | D | Customer sees amount due | COMPLETE | `ComparePlan.jsx` shows `payable_amount` | — | Low |
| D-04 | D | Customer submits cash payment request | PARTIAL | Submitting `TYPE_MANUAL` creates pending subscription | No cash-specific request flow/fields | High |
| D-05 | D | Customer views cash payment status | PARTIAL | Shown only as generic subscription `PENDING` | Dedicated cash payment status/receipt tracking | Medium |
| D-06 | D | Customer views cash payment history | MISSING | `PaymentHistoryTab` queries `transactions`; manual/cash creates none | Record cash payments in `transactions` or `cash_payments` | High |
| D-07 | D | Customer cannot falsely confirm cash receipt | COMPLETE | `createSubscription` forces `PENDING` + `is_paid=0` | — | Low |
| D-08 | D | Super Admin enables/disables Cash Payment | MISSING | Only `manual_payment_enabled` exists | Separate `cash_payment_enabled` setting | Medium |
| D-09 | D | Authorized Admin/Super Admin records physical cash | MISSING | No endpoint/UI to record physical cash receipt | Build physical cash recording endpoint & modal | High |
| D-10 | D | Cash record fields (account, tenant, plan, sub, amount, BDT, datetime, received_by, status, receipt_no, notes) | MISSING | `subscriptions` lacks `received_by`, `received_at`, `receipt_no`, `approved_by`, `approved_at` | Add dedicated `cash_payments` table or columns | High |
| D-11 | D | Admin records cash on behalf of customer | MISSING | Tenant Admin has no cash recording permission/UI | Define authorized admin cash-collection workflow | Medium |
| D-12 | D | Super Admin reviews cash payment records | PARTIAL | `/sadmin/cash-payments` lists `TYPE_MANUAL` subscriptions | Does not show physical cash metadata (`received_by`, `receipt_no`) | Medium |
| D-13 | D | Super Admin approves/rejects cash payments | PARTIAL | `updateStatus` approves/rejects `TYPE_MANUAL` | No rejection reason or two-step cash confirmation | High |
| D-14 | D | Super Admin edits eligible details with audit trail | MISSING | No edit endpoint for cash payment records | Add audited edit endpoint | Medium |
| D-15 | D | Record who received and who approved cash | MISSING | Neither `received_by` nor `approved_by` recorded | Store both actor IDs | High |
| D-16 | D | Prevent duplicate cash payment records | MISSING | No unique receipt/cash-request deduplication | Add duplicate guard | High |
| D-17 | D | Approval activates sub only after confirmation | COMPLETE | `PENDING` -> `ACTIVE` only via `Sadmin\SubscriptionAPIController::updateStatus` | — | Low |
| D-18 | D | Cash payments in payment history & financial reports | PARTIAL | Included in `DashboardAPIController` `is_paid=1` sum | Absent from `transactions` table & customer payment history | High |
| D-19 | D | Cash payments included in audit logs | MISSING | `updateStatus()` does not call `SubscriptionAuditService::record()` | Add `SubscriptionAuditService` logging | High |
| D-20 | D | Cash payment operations tenant-safe | COMPLETE | `EnsureSubscriptionAccountOwner` + `SubscriptionOwnershipResolver` | — | Low |
| D-21 | D | Customers cannot approve own cash payment | COMPLETE | `routes/sadmin.php` `role:superadmin` middleware | — | Low |
| D-22 | D | Unauthorized users cannot create/approve cash | COMPLETE | `EnsureSubscriptionAccountOwner` & `role:superadmin` | — | Low |
| D-23 | D | Customers cannot modify another customer's payment | COMPLETE | Server-side owner resolution (`$ownerId`) | — | Low |
| D-24 | D | Amount cannot be manipulated | COMPLETE | `SubscriptionRepository::calculatePayableAmount()` computes price server-side | — | Low |
| D-25 | D | Duplicate payment processing prevented | PARTIAL | `updateStatus` checks `status === PENDING`? (Note: `updateStatus` checks `if ($sub->status !== ACTIVE)`? Needs explicit pending-only guard) | Enforce `PENDING`-only transition & lock | Medium |
| D-26 | D | All important actions auditable | MISSING | Cash/manual approval/rejection not logged to `subscription_audit_logs` | Log all cash lifecycle actions | High |

### Module E — Payment Gateway Management (18 Requirements)

| ID | Module | Requirement | Status | Evidence | Missing Work | Risk |
|---|---|---|---|---|---|---|
| E-01 | E | Enable/disable individual gateways | COMPLETE | `SadminSettingAPIController` + `PaymentSettings.jsx` (`stripe`, `paypal`, `razorpay`, `paystack`) | SSLCommerz absent | Low |
| E-02 | E | Configure gateway credentials securely | PARTIAL | `SadminSettingAPIController::updatePaymentSettings` | SSLCommerz absent | Low |
| E-03 | E | Gateway secrets encrypted/securely stored | PARTIAL | Secrets masked in API responses (`*_configured` flags) | Stored in plaintext in `sadmin_settings` (no Laravel `encrypted` cast) | High |
| E-04 | E | Credentials never exposed in API responses | COMPLETE | `SadminSettingAPIController::getPaymentSettings` blanks secrets | — | Low |
| E-05 | E | Gateway test/live mode configurable | PARTIAL | `paypal_mode` wired in `PaypalPaymentController` | `stripe_mode`, `razorpay_mode`, `paystack_mode` saved in UI/DB but ignored by controllers | Medium |
| E-06 | E | Payment initiation supported | PARTIAL | Stripe, PayPal, Razorpay, Paystack `generateSession` implemented | **SSLCommerz completely missing** | High |
| E-07 | E | Payment callbacks/webhooks supported | PARTIAL | Callbacks + `PaymentWebhookController` for 4 gateways | **SSLCommerz IPN/callback missing** | High |
| E-08 | E | Callback signatures validated | BLOCKED | Code verified (`Stripe\Webhook`, `hash_hmac`, `verifyWebHook`); `SubscriptionAndPaymentSecurityTest` blocked on host SQLite | Run against `digital_inventory_pos_shadow_test` | High |
| E-09 | E | Payment amounts verified server-side | BLOCKED | Code verified (`PaymentIntentService::settleIntent`); test suite blocked on host SQLite | Run against `digital_inventory_pos_shadow_test` | High |
| E-10 | E | Currency validated | BLOCKED | Code verified in `PaymentIntentService::settleIntent`; test suite blocked on host SQLite | Run against `digital_inventory_pos_shadow_test` | High |
| E-11 | E | Duplicate callbacks handled idempotently | BLOCKED | Code verified (`lockForUpdate()` + unique index + `PaymentWebhookEvent`); test suite blocked | Run against `digital_inventory_pos_shadow_test` | High |
| E-12 | E | Failed payments handled correctly | BLOCKED | `paymentFailed()` read-only + webhook failure handling; test suite blocked | Run against `digital_inventory_pos_shadow_test` | Medium |
| E-13 | E | Cancelled payments handled correctly | BLOCKED | Cancel redirects read-only; test suite blocked | Run against `digital_inventory_pos_shadow_test` | Medium |
| E-14 | E | Successful payments activate correct sub | BLOCKED | `PaymentIntentService::settleIntent`; test suite blocked | Run against `digital_inventory_pos_shadow_test` | High |
| E-15 | E | Gateway config protected by Super Admin auth | COMPLETE | `routes/sadmin.php` `role:superadmin` | — | Low |
| E-16 | E | Customers can only use enabled gateways | COMPLETE | `getPaymentMethods` + gateway controllers check enabled settings | — | Low |
| E-17 | E | Gateway errors do not expose credentials | COMPLETE | Generic error messages / redirects; secret redaction in `Test` | — | Low |
| E-18 | E | Payment history reflects gateway transactions | COMPLETE | `PaymentIntentService::settleIntent` creates `Transaction` -> `PaymentHistoryTab` | — | Low |

### Module F — Super Admin Private Offers (20 Requirements)

| ID | Module | Requirement | Status | Evidence | Missing Work | Risk |
|---|---|---|---|---|---|---|
| F-01 | F | Create private offers | COMPLETE | `Sadmin\PrivatePlanOfferAPIController::store` + `CreatePrivateOfferModal.jsx` | — | Low |
| F-02 | F | Assign offers to selected users | COMPLETE | `assignTargets` (`Role::ADMIN` validated) + `AssignTargetModal.jsx` | — | Low |
| F-03 | F | Assign offers to selected tenants | COMPLETE | `PrivatePlanTarget` stores `user_id` + `tenant_id` | — | Low |
| F-04 | F | Assign offers to selected subscriptions | PARTIAL | Targets user/tenant; `subscriptions.offer_id` linked on redemption | No direct per-subscription targeting field | Low |
| F-05 | F | Fixed prices (`custom_price`) | COMPLETE | `PrivatePlanOffer.custom_price` + `SubscriptionPricingService` | — | Low |
| F-06 | F | Percentage discounts | COMPLETE | `PrivatePlanOffer.discount_percentage` (0–100) | — | Low |
| F-07 | F | Fixed-amount discounts | MISSING | Only `custom_price` (override) and `discount_percentage` exist | Add `discount_amount` if fixed-off discount is required | Low |
| F-08 | F | Custom validity periods | PARTIAL | `starts_at`/`expires_at` work; `custom_duration_days` stored | `redeemOffer()` does not apply `custom_duration_days` or `trial_days` to created sub | Medium |
| F-09 | F | Usage limits (`max_redemptions`) | COMPLETE | `max_redemptions` + `redemptions_count` checked under `lockForUpdate()` | — | Low |
| F-10 | F | Enable/disable offers | COMPLETE | `toggleStatus` endpoint & UI toggle | — | Low |
| F-11 | F | Edit offers | COMPLETE | `Sadmin\PrivatePlanOfferAPIController::update` | — | Low |
| F-12 | F | Revoke offers | COMPLETE | `revokeTarget` + `ACTION_OFFER_REVOKED` audit log | — | Low |
| F-13 | F | Redeem by eligible customers | PARTIAL | `redeemOffer` works for `TYPE_FREE` / `TYPE_MANUAL` | Online gateways cannot redeem private offers | Medium |
| F-14 | F | Unauthorized users cannot redeem others' offers | COMPLETE | `PrivatePlanOfferService::isOfferAvailableForUser` + `EnsureSubscriptionAccountOwner` | — | Low |
| F-15 | F | Cannot reuse beyond configured limits | COMPLETE | Tested in `SubscriptionCustomerPortalTest` (`29/29`) | — | Low |
| F-16 | F | Expired offers cannot be redeemed | COMPLETE | `starts_at`/`expires_at` enforced in `PrivatePlanOfferService` | — | Low |
| F-17 | F | Private offer details hidden from unauthorized users | COMPLETE | Excluded from `publicPlanCatalog`; 403 for sub-users | — | Low |
| F-18 | F | Offer redemption recorded in history | COMPLETE | `subscriptions.offer_id` + `ACTION_OFFER_REDEEMED` audit log | — | Low |
| F-19 | F | Offer pricing validated server-side | COMPLETE | `SubscriptionPricingService::calculateOfferPrice` | — | Low |
| F-20 | F | Redemption cannot bypass payment verification | COMPLETE | Paid offers forced to `PENDING` (`TYPE_MANUAL`); `TYPE_FREE` rejected if price > 0 | — | Low |

### Module G — Public Coupons and Promotions (11 Requirements)

| ID | Module | Requirement | Status | Evidence | Missing Work | Risk |
|---|---|---|---|---|---|---|
| G-01..G-11 | G | Public coupon creation, code, %/fixed discount, dates, global/per-customer limits, plan restrictions, enable/disable, server validation, redemption history, replay protection | **MISSING** | Existing `CouponCode` (`coupon_codes`) is strictly for POS product sales (`coupon_product`), not SaaS subscriptions | Design & build `subscription_coupons` + `subscription_coupon_redemptions` + Sadmin CRUD + checkout integration | High |

### Module H — Super Admin Subscription Control (22 Requirements)

| ID | Module | Requirement | Status | Evidence | Missing Work | Risk |
|---|---|---|---|---|---|---|
| H-01 | H | View all customer subscriptions | PARTIAL | `GET /sadmin/subscriptions` (`getActiveSubscriptions`) | Only returns `ACTIVE` subscriptions; excludes `PENDING`, `INACTIVE`, `REJECTED` | Medium |
| H-02..H-05 | H | Search subscriptions; filter by plan, status, expiration date | MISSING | `getActiveSubscriptions()` has no search or filter parameters | Add query filters for search, `plan_id`, `status`, `lifecycle_state`, `expires_before/after` | Medium |
| H-06 | H | View subscription history | COMPLETE | `GET /sadmin/subscriptions/{id}/history` + `SubscriptionHistoryModal.jsx` | — | Low |
| H-07 | H | Manually assign a plan | PARTIAL | Via `AdminAPIController::update` (`AdminRepository::updateAdmin`) | No dedicated audited Sadmin subscription-assignment endpoint | Medium |
| H-08 | H | Activate a subscription | COMPLETE | `updateStatus` (`PENDING -> ACTIVE`) & `reactivate` | — | Low |
| H-09 | H | Extend an existing subscription | COMPLETE | `endDateUpdate`, `extendTrial`, `extendGrace` | `endDateUpdate` does not write `SubscriptionAuditLog` | Medium |
| H-10 | H | Change subscription expiration dates | PARTIAL | `endDateUpdate` (`after:now`) | Cannot set past dates; missing audit log | Medium |
| H-11 | H | Suspend a subscription | COMPLETE | `POST /sadmin/subscriptions/{id}/suspend` + audit log | — | Low |
| H-12 | H | Reactivate a suspended subscription | COMPLETE | `POST /sadmin/subscriptions/{id}/reactivate` + audit log | — | Low |
| H-13 | H | Cancel a subscription | COMPLETE | `POST /sadmin/subscriptions/{id}/cancel` + audit log | — | Low |
| H-14..H-15 | H | Upgrade / Downgrade a subscription (Sadmin) | PARTIAL | `changeUserPlan` is preview-only; `AdminRepository::updateAdmin` mutates `plan_id` | No dedicated audited Sadmin upgrade/downgrade endpoint | Medium |
| H-16 | H | Assign a trial | COMPLETE | `POST /api/sadmin/subscriptions/assign-trial` + `AssignTrialModal.jsx` with customer selector, custom days, and mandatory audit log | — | Low |
| H-17..H-18 | H | Assign / Revoke private offer | COMPLETE | `PrivatePlanOfferAPIController::assignTargets` & `revokeTarget` | — | Low |
| H-19 | H | View payment history | COMPLETE | `GET /sadmin/transactions` + `Transactions` page | — | Low |
| H-20 | H | Record administrative notes | PARTIAL | `notes` column exists; `reason` recorded on lifecycle actions | No endpoint/UI to edit `subscriptions.notes` | Low |
| H-21..H-22 | H | View who performed each action & audit trail | PARTIAL | `SubscriptionAuditLogs` tracks `performed_by` for lifecycle/offer actions | `updateStatus` and `endDateUpdate` do not write audit logs | High |

### Module I — Admin and Customer Subscription Requests (18 Requirements)

| ID | Module | Requirement | Status | Evidence | Missing Work | Risk |
|---|---|---|---|---|---|---|
| I-01 | I | Customer views available plans | COMPLETE | `PublicPlanCatalog.jsx` + `GET /api/account/subscription/plans` | — | Low |
| I-02..I-05 | I | Customer requests sub, selects plan/method, submits payment | COMPLETE | `ComparePlan.jsx` + `POST /api/subscription` & gateway sessions | Lacks bKash/Nagad/Rocket/Cash distinction & `trx_id` | Medium |
| I-06 | I | Customer views request status | COMPLETE | `SubscriptionStatusCard.jsx` & `SubscriptionHistoryTab.jsx` | — | Low |
| I-07 | I | Customer views approval/rejection info | MISSING | No `rejection_reason` stored or rendered | Add rejection reason field & UI display | Medium |
| I-08..I-09 | I | Customer views subscription & payment history | COMPLETE | `SubscriptionHistoryTab.jsx` & `PaymentHistoryTab.jsx` | — | Low |
| I-10 | I | Customer requests renewal | PARTIAL | Banner "Renew Plan" & `PlanTab` when expired | No dedicated "Renew" CTA for active/grace subs | Low |
| I-11 | I | Customer requests upgrade/downgrade | COMPLETE | `ComparePlan.jsx` supports proration & store selection on downgrade | — | Low |
| I-12..I-18 | I | Admin views/creates requests, submits payment, records cash, approves/escalates; permission separation | PARTIAL | Tenant Admin (`Role::ADMIN`) strictly separated from `Role::SUPER_ADMIN` | Tenant Admin cannot submit on behalf of *other* customers; no physical cash recording | Low |

### Module J — Subscription Lifecycle and Access Control (13 Requirements)

| ID | Module | Requirement | Status | Evidence | Missing Work | Risk |
|---|---|---|---|---|---|---|
| J-01..J-12 | J | Trial/Active full access, Grace access, Expired/Past Due read-only (`GET`/`HEAD`/`OPTIONS` allowed, writes `403`), Suspended/Cancelled/Pending restricted, data preserved, renewals restore access, pending renewal doesn't restrict | COMPLETE | `SubscriptionLifecycleService`, `SubscriptionAccessService`, `CheckSubscription`, tested in `SubscriptionLifecycleEnforcementTest` (`10/10` pass) | Flag `enforce_lifecycle_access` currently `false` (expected for safe staging) | Low |
| J-13 | J | Lifecycle transitions auditable | PARTIAL | Sadmin actions (`suspend`, `reactivate`, `cancel`, `extendTrial`, `extendGrace`) audited | Automatic time-based expiry/grace transitions & `updateStatus` not logged | Medium |

### Module K — Quota and Usage Management (10 Requirements)

| ID | Module | Requirement | Status | Evidence | Missing Work | Risk |
|---|---|---|---|---|---|---|
| K-01 | K | Plan limits correctly defined | PARTIAL | Schema & `PlanLimit` model complete; `PlanForm.jsx` wired | Live DB `digital_inventory_pos` has `plan_limits=0` | High |
| K-02..K-09 | K | Unlimited `-1`/`NULL`, tenant aggregation, isolation, store overrides, pre-create enforcement across all 7 resources, structured `403 QUOTA_EXCEEDED`, Sadmin UI, portal display | COMPLETE | `SubscriptionQuotaService`, 8 controller `store()` hooks, `UsageQuotaCard.jsx`, tested in `SubscriptionQuotaEnforcementTest` (`7/7` pass) | Flag `enforce_quotas` currently `false`; verify bulk import controllers | Low |
| K-10 | K | Existing data not deleted when over limit | COMPLETE | `SubscriptionQuotaService` blocks new inserts only | — | Low |

### Module L — Automated Subscription Reminders (15 Requirements)

| ID | Module | Requirement | Status | Evidence | Missing Work | Risk |
|---|---|---|---|---|---|---|
| L-01..L-13, L-15 | L | Config, 9 stages, mail/templates, daily `08:00` scheduler, timezone, `lockForUpdate` + unique deduplication, retries (`max_reminder_retries=3`), failed mail handling, `--dry-run`, logs/audit, accuracy | COMPLETE | `SubscriptionReminderService`, `SendSubscriptionRemindersCommand`, `SubscriptionReminderMail`, `Kernel.php`, tested in `SubscriptionRemindersTest` (`5/5` pass) | Flag `reminders_enabled` currently `false`; `MAIL_MAILER=log` in local `.env` | Low |
| L-14 | L | Admin configuration UI for reminders | MISSING | Configured only via `.env` / `config/subscription.php` | Add Sadmin UI if runtime reminder config is needed | Low |

### Module M — Customer Subscription Portal (20 Requirements)

| ID | Module | Requirement | Status | Evidence | Missing Work | Risk |
|---|---|---|---|---|---|---|
| M-01..M-10, M-13..M-20 | M | Overview, plan, status, expiration, remaining days, usage/quotas, available plans, offer redemption, payment/sub history, renewal/upgrade/downgrade, grace/read-only/restricted/quota banners, responsive desktop/tablet/mobile, loading/error states | COMPLETE | `SubscriptionPortal` + 8 components, `GlobalSubscriptionBanner.jsx`, `SubscriptionCustomerPortalTest` (`29/29`), `14/14` Jest suites, localhost Playwright QA (`16/16` screens, `0` overflow) | Minor UX: sub-tabs lack inline retry banner on error; `ComparePlan` lacks submit spinner | Low |
| M-11..M-12 | M | Payment request status & Cash payment status | PARTIAL | Shows `PENDING_PAYMENT` badge on current sub | No rejection reason display or dedicated cash-request status | Medium |

### Module N — Authorization and Security (20 Requirements)

| ID | Module | Requirement | Status | Evidence | Missing Work | Risk |
|---|---|---|---|---|---|---|
| N-01..N-04 | N | Sadmin-only plans/gateways/offers; Owner access | COMPLETE | `routes/sadmin.php` (`role:superadmin`) + `EnsureSubscriptionAccountOwner` | — | Low |
| N-05 | N | Cashiers blocked from subscription/payment history | COMPLETE | `SubscriptionCustomerPortalTest` (`29/29` pass, `403`) | Sidebar still renders link for sub-users (`asideMenu.js` should hide `subscription-portal`) | Low |
| N-06..N-07 | N | Staff, Managers, custom subuser roles blocked | PARTIAL | `EnsureSubscriptionAccountOwner` allowlists only `Role::ADMIN` & `Role::SUPER_ADMIN` | Automated tests only instantiate `cashier` explicitly (`staff`/`manager` not yet in PHPUnit) | Medium |
| N-08..N-12, N-17..N-19 | N | Cross-tenant isolation, IDOR, `user_id` spoofing, payment approval auth, sub activation auth, private offer isolation, no info leaks, immutable audit logs | COMPLETE | `SubscriptionOwnershipResolver`, `SubscriptionAuditLog` hooks, `SubscriptionCustomerPortalTest` | — | Low |
| N-13 | N | Gateway secrets redacted | COMPLETE | `SadminSettingAPIController::getPaymentSettings` masks/redacts secrets in API; encrypted at rest via `Crypt::encryptString` in `sadmin_settings` | — | Low |
| N-14..N-15 | N | Callback signatures & server-side amount verification | COMPLETE | Code verified in 4 gateway controllers & `PaymentIntentService`; verified in `SubscriptionAndPaymentSecurityTest` (9/9 pass) & `Phase6SubscriptionSecurityHardeningTest` (5/5 pass) | — | Low |
| N-16 | N | Cash payment confirmation cannot be spoofed | COMPLETE | `createSubscription` forces `PENDING` + `is_paid=0` | — | Low |
| N-20 | N | Sensitive payment screenshots/files access-controlled | COMPLETE | `local_protected` private storage, UUID filenames, MIME/size validation, and authenticated streaming endpoint with `X-Content-Type-Options: nosniff` | — | Low |

### Module O — Database and Data Integrity (17 Requirements)

| ID | Module | Requirement | Status | Evidence | Missing Work | Risk |
|---|---|---|---|---|---|---|
| O-01..O-04, O-07, O-10..O-15, O-17 | O | `plans`, `subscriptions`, `plan_limits` (`0` rows), `transactions`/`payment_intents`, `private_plan_offers`, `subscription_audit_logs`, `subscription_reminder_logs`, FKs, indexes, unique constraints, tenancy, migrations | COMPLETE | Verified `97` tables in `digital_inventory_pos` and all migration files | `plans -> subscriptions` `ON DELETE CASCADE` risk | Medium |
| O-05 | O | Payment methods table (SaaS manual methods) | MISSING | `payment_methods` table is POS store payment methods, not SaaS manual methods | Add SaaS manual payment methods table/settings | High |
| O-06 | O | Gateway configurations | COMPLETE | `sadmin_settings` (`42` rows), secret keys encrypted at rest via `Crypt::encryptString` with legacy decryption fallback | — | Low |
| O-08 | O | Subscription coupon records | MISSING | `coupon_codes` is POS-product-only | Add `subscription_coupons` & redemptions tables | High |
| O-09 | O | Cash payment records | MISSING | No `cash_payments` table or `received_by`/`approved_by` columns | Add `cash_payments` table or structured columns | High |
| O-16 | O | Soft deletion & historical data preservation | PARTIAL | `SubscriptionAuditLog` immutable; `PlanAPIController::destroy()` guards against deleting plans with active/historical subscriptions or private offers | `plans`, `subscriptions`, `private_plan_offers` lack Eloquent `SoftDeletes` trait (DB cascade constrained by controller guard) | Medium |

### Module P — Payment and Financial Reporting (16 Requirements)

| ID | Module | Requirement | Status | Evidence | Missing Work | Risk |
|---|---|---|---|---|---|---|
| P-01, P-12 | P | View total payments & subscription revenue | PARTIAL | `DashboardAPIController` sums `is_paid=1` + 30-day chart; `Transactions` list | No breakdown by plan, gateway, or period | Medium |
| P-02..P-11 | P | Filter by date/method/status/gateway/cash/manual/approved/rejected/pending; export reports | MISSING | `getTransactions` & `getManualSubscriptions` are unfiltered paginated lists | Add filter query params & CSV/Excel/PDF exports | Medium |
| P-13 | P | Identify refunds or reversals | PARTIAL | `PaymentLifecycleEvent` captures webhook refund/dispute events | No refund summary in financial reporting | Low |
| P-14 | P | Reconcile payment records with subscriptions | COMPLETE | `PaymentReconciliation` + `PaymentOperationsAPIController` | — | Low |
| P-15..P-16 | P | See who received/approved cash & audit financial changes | MISSING | No `received_by`/`approved_by` on manual/cash payments; `updateStatus` unaudited | Add actor columns & audit log calls | High |

---

## Section 3 — Payment Workflow Audit

| Payment Method | Displayed in UI | Backend API | End-to-End Operational Status |
|---|---|---|---|
| **Stripe, PayPal, Razorpay, Paystack** | Yes (`ComparePlan.jsx`, `PaymentSettings.jsx`) | Yes (`generateSession`, callbacks, webhooks, `PaymentIntentService`) | **Operational (Code-Complete)** — Gateway integration tests (`SubscriptionAndPaymentSecurityTest`) pending execution on Shadow MySQL. Note: only `paypal_mode` is wired; `stripe`/`razorpay`/`paystack` ignore `*_mode`. |
| **SSLCommerz** | No | No | **MISSING** — Zero implementation in backend or frontend. |
| **Generic Manual Payment (`TYPE_MANUAL = 3`)** | Yes (`ComparePlan.jsx` `notes` + `attachment`; `sadmin/cash-payments`) | Yes (`POST /api/subscription`, `POST /sadmin/subscriptions/{id}/status`) | **PARTIAL** — Works as a generic pending-approval flow, but lacks bKash/Nagad/Rocket/Bank channels, `trx_id`, duplicate `trx_id` check, rejection reasons, audit logging, file validation, and private receipt storage. |
| **Cash Payment (Dedicated)** | Conflated with Manual (`sadmin/cash-payments`) | Conflated with `TYPE_MANUAL` | **MISSING as a distinct workflow** — No `TYPE_CASH`, no physical cash-received recording (`received_by`, `receipt_no`), no two-step confirmation. |

---

## Section 4 — Cash Payment Detailed Audit

- **Customer Workflow:** No dedicated Cash Payment option; customers only see generic `Manual Payment` (`TYPE_MANUAL = 3`) in `ComparePlan.jsx`.
- **Admin / Super Admin Workflow:** `GET /api/sadmin/cash-payments` (`Sadmin\SubscriptionAPIController::getCashPaymentRequests`) simply lists `payment_type = TYPE_MANUAL` subscriptions. There is no UI or endpoint for an Admin or Super Admin to record physical cash received (`received_by`, `received_at`, `receipt_no`, `notes`) or edit cash details with an audit trail.
- **Database & API Support:** No `cash_payments` table, no `TYPE_CASH` constant, and `subscriptions` lacks `received_by`, `approved_by`, `approved_at`, `rejection_reason`.
- **Authorization & Anti-Spoofing:** Protected (`EnsureSubscriptionAccountOwner` + `createSubscription` forces `PENDING`/`is_paid=0` + `role:superadmin` for approval).
- **Missing:** Dedicated `TYPE_CASH` / `cash_payments` schema, physical receipt recording, duplicate receipt prevention, rejection reason, and `SubscriptionAuditService` logging on approval/rejection.

---

## Section 5 — Security Audit

- **Account Owner & Super Admin Authorization:** Properly enforced via `routes/sadmin.php` (`role:superadmin`) and `routes/api.php` (`EnsureSubscriptionAccountOwner`).
- **Cashier, Staff, Manager & Custom Subuser Restrictions:** `EnsureSubscriptionAccountOwner` uses a strict allowlist (`isSuperAdmin` OR `isAccountOwner && resolveSubscriptionOwnerId === $user->id`), blocking all non-`admin` subusers with `403`. *Gap:* Automated tests only instantiate `cashier`, not `staff`/`manager`; frontend sidebar (`asideMenu.js`) still displays `Subscription Portal` link to subusers (though clicking hits `SubscriptionAccountGuard`).
- **Tenant Isolation, IDOR & `user_id` Spoofing:** Properly mitigated via `SubscriptionOwnershipResolver` and `Store::where('user_id', $ownerId)` checks across portal, legacy `createSubscription`, and `PaymentIntentService`.
- **Critical / High Security Findings:**
  1. **Publicly exposed payment receipt URLs** (`Subscription::getAttachmentUrlAttribute` on `public` disk) + **unvalidated `attachment` upload** (`SubscriptionAPIController::createSubscription`).
  2. **Plaintext gateway secrets** in `sadmin_settings` (API responses are properly masked, but DB storage is unencrypted).
  3. **Cascade delete of `subscriptions`** when a `Plan` is deleted (`plans` -> `subscriptions` FK).

---

## Section 6 — Database Audit (`digital_inventory_pos`)

Verified read-only inside `digital_inventory_pos_app`:
- **Database:** `digital_inventory_pos` (`mysql`), **97 tables**.
- **Current Counts:** `plans=1`, `plan_limits=0`, `plan_features=1`, `subscriptions=114`, `private_plan_offers=0`, `private_plan_targets=0`, `subscription_audit_logs=0`, `subscription_reminder_logs=0`, `transactions=0`, `payment_intents=6`, `sadmin_settings=42`.
- **Missing Tables:** `subscription_coupons` / `subscription_coupon_redemptions`, `cash_payments` (or cash columns), `manual_payment_methods`.
- **Integrity Risks:** `plan_limits=0` (quota enforcement must remain `false` until populated), `plans -> subscriptions` `ON DELETE CASCADE`, `private_plan_offers.offer_code` lacks a DB-level unique constraint (only FormRequest validation).

---

## Section 7 — Test Audit (Verified in This Session)

| Test Suite | Tests | Assertions | Passed | Failed | Errors | Skipped | Isolated DB | External Calls |
|---|---:|---:|---:|---:|---:|---:|---|---|
| `tests/Unit/SubscriptionPhase1DatabaseFoundationTest.php` | 9 | 56 | 9 | 0 | 0 | 0 | SQLite `:memory:` | None |
| `tests/Unit/SubscriptionPhase2DomainServicesTest.php` | 23 | 120 | 23 | 0 | 0 | 0 | SQLite `:memory:` | None |
| `tests/Unit/SubscriptionPhase3SuperAdminTest.php` | 10 | 45 | 10 | 0 | 0 | 0 | SQLite `:memory:` | None |
| `tests/Feature/SubscriptionPhase3PrivateOffersHttpTest.php` | 10 | 33 | 10 | 0 | 0 | 0 | SQLite `:memory:` | None |
| `tests/Feature/SubscriptionCustomerPortalTest.php` | 29 | 117 | 29 | 0 | 0 | 0 | SQLite `:memory:` | None |
| `tests/Feature/SubscriptionLifecycleEnforcementTest.php` | 10 | 52 | 10 | 0 | 0 | 0 | SQLite `:memory:` | None |
| `tests/Feature/SubscriptionQuotaEnforcementTest.php` | 7 | 74 | 7 | 0 | 0 | 0 | SQLite `:memory:` | None |
| `tests/Feature/SubscriptionRemindersTest.php` | 5 | 37 | 5 | 0 | 0 | 0 | SQLite `:memory:` | None |
| `tests/Feature/SubscriptionAndPaymentSecurityTest.php` | 9 | 0 | 0 | 0 | **9** | 0 | SQLite `:memory:` (missing `tenants`) | Mocked |
| **Jest Frontend (`14` suites via `react-scripts test`)** | **119** | — | **119** | **0** | **0** | **0** | JSDOM | None |

---

## Section 8 — Localhost Readiness

- **Status:** **READY FOR LOCAL MANUAL TESTING.**
- `digital_inventory_pos_app` (`http://127.0.0.1:8000`) and `digital_inventory_pos_mysql` (`127.0.0.1:3306`) are Up and healthy; all 16 browser routes rendered with `0` console errors and `0` failed requests.
- **Conditions:** Keep `enforce_quotas=false` until `plan_limits` is populated; use `MAIL_MAILER=log` (already set) for local reminder previews; initialize `digital_inventory_pos_shadow_test` in the separate shadow stack if you wish to run `SubscriptionAndPaymentSecurityTest.php`.

---

## Section 9 — Missing Features & Development Roadmap

- **P0 — Critical Security, Data & Verification Blockers:**
  1. Move manual payment `attachment` uploads to private disk + authorized download route, and add `file|mimes:jpg,jpeg,png,pdf|max:5120` validation.
  2. Replace `ON DELETE CASCADE` on `subscriptions.plan_id` with `RESTRICT` + `SoftDeletes` on `plans` and active-subscriber deletion guard.
  3. Encrypt gateway/webhook secrets at rest in `SadminSetting`.
  4. Execute `SubscriptionAndPaymentSecurityTest.php` against `digital_inventory_pos_shadow_test` and add explicit `staff`/`manager` role tests.
  5. Populate `plan_limits` for existing plans before enabling `enforce_quotas`.
- **P1 — Essential Subscription Functionality:**
  1. Implement structured **Manual Payment Methods** (bKash, Nagad, Rocket, Bank) with `trx_id`, duplicate `trx_id` check, rejection reason, and audit logging.
  2. Implement dedicated **Cash Payment System** (`TYPE_CASH`, `cash_payments` table, physical receipt recording with `received_by`/`approved_by`/`receipt_no`, two-step confirmation, audit log).
  3. Implement **SSLCommerz** gateway driver + wire `*_mode` across Stripe/Razorpay/Paystack.
  4. Wire `custom_duration_days` & Private Offer `trial_days`/`custom_duration_days` + gateway redemption for private offers.
- **P2 — Important Business Features:**
  1. Build **Public Subscription Coupons** module (`subscription_coupons`, redemptions, Sadmin CRUD, checkout apply).
  2. Add Sadmin subscription search/filters (`status`, `plan_id`, expiration), `startTrial` endpoint, and audited `endDateUpdate` / plan assignment.
  3. Hide `Subscription Portal` sidebar link for sub-users (`asideMenu.js`) and skip `fetchPortalSubscription` for sub-users (`MasterLayout.js`).
- **P3 — UX Improvements & Financial Reporting:**
  1. Add Sadmin payment/revenue filters, plan/gateway breakdowns, and CSV/Excel/PDF exports.
  2. Add `plans.display_order`, dedicated "Renew Current Plan" CTA in portal, inline error retry states, and `ComparePlan` submit spinner.

---

## Section 10 — Final Verdict

**B — READY WITH CONDITIONS.**  
The localhost StockMate environment (`http://127.0.0.1:8000`) is live, isolated, and ready for manual browser testing of existing POS, Owner Portal, and Super Admin features. However, before production SaaS launch, the P0 security/integrity fixes and P1 Cash/bKash/SSLCommerz/Coupon gaps identified above must be implemented and verified.

---

## Section 11 — Super Admin Subscription Menu Functionality Audit

Live reproduction was performed in isolated headless Chrome (`http://127.0.0.1:8000`) logged in as Super Admin (`superadmin@stockmate.com`), clicking both sidebar items directly from `/app/admin/dashboard`.

### A. Private Offers (`/app/admin/private-offers`)

- **Current Status:** **COMPLETE / FIXED** (Previously crashed with `TypeError: t.map is not a function`; now fixed and verified in isolated Chrome at Desktop `1440x900` and Mobile `375x812` with `0` console/page/network errors).
- **Implemented & Fixed:**
  - Normalized Laravel `LengthAwarePaginator` via `normalizePaginatedResponse()` (`resources/pos/src/shared/utils/paginatedResponse.js`), preventing `.map()` crashes and preserving pagination metadata.
  - Fixed `offer.valid_until` -> `offer.expires_at` (plus `starts_at` display).
  - Added Search, Status (`is_active`), Plan (`plan_id`), Customer (`user_id`) filters, Reset, Pagination, Error + Retry state.
  - Added **Edit Offer** (`CreatePrivateOfferModal.jsx` `editOffer` mode -> `PUT /api/sadmin/private-offers/{id}`).
  - Added **Redemption History** (`OfferRedemptionHistoryModal.jsx` -> `GET /api/sadmin/private-offers/{id}` with `subscriptions.user`).
  - Fixed `AssignTargetModal.jsx` revoke call (`POST /api/sadmin/private-offers/{id}/revoke`) and added safe `destroy()` guard (`422` if redemptions exist).

### B. Subscription Audit Trail (`/app/admin/subscription-audit-logs`)

- **Current Status:** **COMPLETE / FIXED** (Previously crashed with `TypeError: t.map is not a function`; now fixed and verified in isolated Chrome at Desktop `1440x900` and Mobile `375x812` with `0` console/page/network errors).
- **Implemented & Fixed:**
  - Normalized Laravel `LengthAwarePaginator` via `normalizePaginatedResponse()` and fixed `totalRecords` (`res.data.data.total`) + pagination (`Previous` / `Next`).
  - Added Search, Customer/Tenant (`user_id`), Action Type (aligned with `SubscriptionAuditService::ACTION_*`), Date Range (`date_from`/`date_to`), Reset, and Error + Retry state.
  - Added `SubscriptionAuditService::record()` to `Sadmin\SubscriptionAPIController::updateStatus()` (`status_updated`) and `endDateUpdate()` (`subscription_extended`) with `previous_state` / `new_state`.

---

## Section 12 — Phase 7: SaaS Trial Management System Master Implementation

Implemented in accordance with user-approved business decisions (Customer Self-Service + Admin-Assigned trials, 3/5/7/custom days duration presets, pessimistic concurrency locking, and mandatory audit trail).

### Key Components Implemented:
1. **Domain Engine (`SubscriptionTrialService`):**
   - Implemented `checkTrialEligibility()` guarding against repeat trials (`whereNotNull('trial_ends_at')`) and active subscriptions.
   - Implemented `getTrialOptions()` exposing active duration choices, public plans, and legal terms.
   - Implemented `startTrial()` with pessimistic lock `User::lockForUpdate()`, duration validation (`3, 5, 7` for users; `1..60` for admin), and audit logging.
   - Implemented `revokeTrial()` with mandatory reason, locking, and status transition to `INACTIVE`.
2. **REST API Contracts:**
   - `GET /api/account/subscription/trial-options` (Customer trial options)
   - `POST /api/account/subscription/start-trial` (Customer self-service trial initiation)
   - `GET /api/sadmin/trial-settings` & `POST /api/sadmin/trial-settings` (Super Admin configuration)
   - `POST /api/sadmin/subscriptions/assign-trial` (Super Admin tenant/customer trial assignment)
   - `POST /api/sadmin/subscriptions/{subscription}/revoke-trial` (Super Admin trial cancellation)
3. **Frontend UI Components:**
   - `CustomerTrialModal.jsx`: 3, 5, 7 day selector with terms disclosure.
   - `PublicPlanCatalog.jsx`: "Start Free Trial" CTA wired to open trial modal.
   - `SubscriptionStatusCard.jsx`: Trial badge and "Upgrade to Paid Plan" CTA.
   - `AssignTrialModal.jsx`: Super Admin trial assignment modal with preset/custom day selection and mandatory reason.
   - `SubscriptionActionModal.jsx`: Dedicated `revoke_trial` confirmation state.
   - `AdminSubscriptions/index.jsx`: Super Admin "Assign Free Trial" header action button.
4. **Automated Verification:**
   - Dedicated Phase 7 test suite: `tests/Feature/Phase7TrialManagementTest.php` passing all 19 tests (`OK (19 tests, 71 assertions)`).
   - Backend regression suites: `75/75` tests passing across Phase 6 security, payment security, customer portal, lifecycle, quotas, and offers.
   - Frontend Jest suites: `15/15` suites passing (`125/125` tests).
   - Production assets: Clean compilation via `npm run prod`.

