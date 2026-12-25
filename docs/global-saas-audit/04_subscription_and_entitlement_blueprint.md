# Document 4 — Subscription & Entitlement Blueprint

---

## 1. Subscription Plan & Lifecycle Inventory

### 1.1 Implemented Plan & Subscription Capabilities
- **Models & Tables:** `plans`, `plan_features` (legacy 7 boolean columns), `plan_limits` (`max_stores`, `max_products`, `max_customers`, `max_suppliers`, `max_monthly_sales`, `max_users`, `max_warehouses`), `plan_entitlements`, `private_plan_offers`, `private_plan_targets`, `subscriptions` (8 lifecycle states via `SubscriptionLifecycleService`), `transactions`, `subscription_audit_logs`, `subscription_reminder_logs`.
- **Plan Management (`Sadmin\PlanAPIController`, `PlanRepository`):** Create, edit, toggle active (`toggle-active`), toggle public (`toggle-public`), set default (`plans/default/{plan}`), assign user plan (`change-user-plan`), plan dashboard KPIs.
  - **Missing:** Plan duplication endpoint/button, formal plan versioning (grandfathering price/entitlements of existing active subscribers when editing a plan), and `Plan::custom_duration_days` honoring in `SubscriptionRepository::createSubscription()`, `AdminRepository::updateAdmin()`, and `SubscriptionAPIController::getComparePlans()` (all hardcode 1 year for `Plan::UNLIMITED`).
- **Lifecycle State Machine (`SubscriptionLifecycleService`, `SubscriptionAccessService`):**
  - Supports `TRIAL`, `ACTIVE`, `GRACE_PERIOD`, `READ_ONLY`, `SUSPENDED`, `EXPIRED`, `CANCELLED`, `PENDING` mapped to 4 access modes: `FULL_ACCESS`, `GRACE_ACCESS`, `READ_ONLY`, `RESTRICTED`.
  - **Critical Configuration Reality:** In [subscription.php](file:///Users/macminim4/Projects/StockMate/config/subscription.php#L66-L90), `enforce_lifecycle_access`, `enforce_quotas`, and `reminders_enabled` all **default to `false`** unless explicitly overridden in `.env`.

---

## 2. Entitlements & Quotas Architecture

### 2.1 Feature Access vs. Usage Limits vs. Commercial Configuration
| Category | Current Mechanism | Observed Gaps |
|---|---|---|
| **Module/Feature Access** | `EntitlementResolverService` (`plan_entitlements` -> fallback `plan_features` + `tenant_entitlement_overrides`) & `PlanFeatureService::FEATURE_PERMISSION_MAP` | **Sync Drift:** `PlanRepository` writes `plan_features` only; `plan_entitlements` becomes stale after plan edits. **UI Gap:** No Super Admin UI for `PUT sadmin/plans/{plan}/entitlements`. |
| **Usage Quotas** | `SubscriptionQuotaService` (7 counters in `plan_limits`: stores, products, customers, suppliers, monthly_sales, users, warehouses) + `StoreLimitService` | Disabled by default (`enforce_quotas = false`). `PlanEntitlement::limit_value` and `TenantEntitlementOverride::MODE_LIMIT` (`limit_value`) exist in schema/models but are rejected/unused. |
| **Missing Commercial Dimensions** | *Not implemented* | Storage quota (MB/GB for media/backups), API rate-limit tier, industry-pack restriction, automation/scheduled-report limits, and custom role count limits. |

### 2.2 Critical Entitlement Enforcement Defects Found
1. **Grace Period Contradiction (`PlanFeatureService::resolveActiveSubscription`, [PlanFeatureService.php](file:///Users/macminim4/Projects/StockMate/app/Services/PlanFeatureService.php#L72-L87)):**
   - `CheckSubscription` permits `GRACE_ACCESS` when `end_date < now() <= grace_period_ends_at`.
   - However, `PlanFeatureService::resolveActiveSubscription()` hard-filters `where('status', Subscription::ACTIVE)->where('end_date', '>=', now())`. Consequently, during grace period, `CheckPlanFeature` returns `403` and `/api/config` strips all paid permissions!
   - **Also:** `SubscriptionRepository::createSubscription()` never sets `grace_period_ends_at`, so paid subscriptions skip `GRACE_PERIOD` upon expiry.
2. **Broken Customer Portal Plan Feature Serialization (`CustomerSubscriptionPortalController::formatPlan`, [CustomerSubscriptionPortalController.php](file:///Users/macminim4/Projects/StockMate/app/Http/Controllers/API/CustomerSubscriptionPortalController.php#L589-L594)):**
   - Reads non-existent attributes `$plan->planFeature->hrm`, `->barcode`, `->pos` (all return `false`) while omitting `pos_management`, `reports`, `adjustments`, `emails_support`, `sms_support`, `roles_permission`.
3. **Inconsistent `/api/config` `is_expired` Resolution (`UserAPIController::config`):**
   - Queries `Subscription::where('user_id', ...)->where('status', ACTIVE)->first()` instead of `SubscriptionOwnershipResolver` + `SubscriptionLifecycleService`.
4. **Backend Route Coverage Gaps (`routes/api.php`):**
   - `GET /api/units` (line 286) overrides line 270 and drops `plan_feature:inventory_management`.
   - Read routes for `brands`, `product-categories`, `products`, `main-products`, `variations`, `coupon-codes` (`pos_management`), `expenses`, `recurring-expenses`, `import-jobs`, `lifecycle`, `store-backups` lack `plan_feature` enforcement.
   - `CustomerSubscriptionPortalController` vs legacy `SubscriptionAPIController`: `SubscriptionAPIController::getPlans()` does not filter `is_active` / `is_public`, exposing private/inactive plans.

---

## 3. Billing, Payments & Webhook Architecture

### 3.1 Implemented vs. Partial vs. Missing Matrix
| Capability | Status | Evidence & Notes |
|---|---|---|
| **Server-Side Pricing & Intent Locking** | Implemented | `PaymentIntentService` computes payable amount server-side, creates `PaymentIntent` with `lockForUpdate()`, recovers from MySQL `1062` unique collisions. |
| **Gateways (Stripe, PayPal, Razorpay, Paystack + Manual)** | Implemented | Controllers verify signatures/APIs; `Sadmin\SubscriptionAPIController::updateStatus()` approves/rejects manual cash payments. |
| **Webhook Processing & Fencing Leases** | Partial | `PaymentWebhookController` verifies cryptographic signatures before locks, uses `lease_token` + dead-lettering. **Gap:** `assertWebhookOwnership()` missing on Paystack, Razorpay, and PayPal dispute handlers (`lines 525-811`). |
| **Refunds, Disputes & Reconciliation Ledger** | Implemented (Backend) | `PaymentLifecycleService` tracks refunds/disputes, blocks over-refunds, handles Stripe pagination via `payment_reconciliations`, writes `PaymentRecoveryAudit`. **Gap:** Zero Super Admin UI for `sadmin/payment-operations/*` (`PaymentOperationsAPIController` is CLI/API-only). |
| **Proration** | Partial | `SubscriptionPricingService` calculates proration credits for plan changes; not integrated with automatic gateway subscription billing/prorated invoices. |
| **Private Plan Offers** | Partial | `PrivatePlanOfferService` works for `MANUAL` and `FREE` redemption; online gateways (`PaymentIntentService::createIntent`) do not apply `PrivatePlanOffer` pricing. |
| **Tax / Invoicing / Recurring Auto-Billing** | Missing | No formal SaaS billing invoice numbering/PDFs, tax/VAT calculation on subscription checkout, credit notes, or automated recurring card/SEPA renewals (all payments are one-time checkout cycles). |
| **Gateway Plan Validation & Settings UI** | Partial | `{Stripe,Paypal,Razorpay,Paystack}PaymentController::generateSession()` do not check `$plan->is_active`. `PaymentSettings.jsx` has a JS semicolon bug (line 96), lacks webhook secret inputs, and fails validation when secrets are masked by `getPaymentSettings()`. |

---

## 4. Subscription State Transitions & Historical Data Protection

1. **Upgrade / Plan Change:** Existing `ACTIVE` subscription is marked `INACTIVE` upon new settlement; new plan entitlements apply immediately. **Required fix:** Sync `plan_entitlements` whenever `PlanRepository` creates/updates plans so upgrades reflect edited plan matrices immediately.
2. **Downgrade / Module Removal:** Removing a module or lowering `plan_limits` must **never delete** existing stores, products, users, or ledger rows. Quota enforcement (`SubscriptionQuotaService`) blocks *creating* new resources above the lower cap while allowing edits/archival/exports of existing records.
3. **Expiration & Grace Period:**
   - Recommended flow: `ACTIVE` (`end_date` passed) -> `GRACE_PERIOD` (`grace_period_ends_at` set on all paid & trial subscriptions, `GRACE_ACCESS` preserves plan entitlements with UI renewal banner) -> `READ_ONLY` (allows GET views, report/CSV/PDF/backup exports, and billing portal access; blocks POST/PUT/PATCH/DELETE mutations) -> `SUSPENDED` / `RESTRICTED` (portal-only access for Account Owner, read-only export request path preserved).
4. **Historical Data Guarantee:** Verified that no code deletes business data (`sales`, `purchases`, `stock_movements`, `expenses`, `stores`) upon subscription expiration, cancellation, or module deactivation.
