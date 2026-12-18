# StockMate SaaS — Phase 4 Pre-Implementation Audit
## Customer Subscription Portal & Plan Selection UI

**Date:** 2026-11-30  
**Project:** `/Users/macminim4/Projects/Stock_Mate`  
**Phase:** 4 — Customer Subscription Portal (pre-implementation audit)  
**Auditor:** Antigravity (read-only inspection)

---

## 1. Existing Subscription Infrastructure

### Backend Services (Phase 1–3, all verified present)
| Service | File | Status |
|---|---|---|
| `SubscriptionOwnershipResolver` | `app/Services/Subscription/SubscriptionOwnershipResolver.php` | ✅ Exists |
| `SubscriptionLifecycleService` | `app/Services/Subscription/SubscriptionLifecycleService.php` | ✅ Exists |
| `SubscriptionAccessService` | `app/Services/Subscription/SubscriptionAccessService.php` | ✅ Exists |
| `SubscriptionPricingService` | `app/Services/Subscription/SubscriptionPricingService.php` | ✅ Exists |
| `PrivatePlanOfferService` | `app/Services/Subscription/PrivatePlanOfferService.php` | ✅ Exists |
| `SubscriptionAuditService` | `app/Services/Subscription/SubscriptionAuditService.php` | ✅ Exists |
| `StoreLimitService` | `app/Services/StoreLimitService.php` | ✅ Exists |

### Models
| Model | Key Fields |
|---|---|
| `Subscription` | `status (0/1/2/3)`, `payment_type`, `trial_ends_at`, `grace_period_ends_at`, `offer_id` |
| `Plan` | `is_active`, `is_public`, `tier`, `no_of_stores`, relationships: `limits()`, `planFeature()`, `currency()` |
| `PlanLimit` | `max_stores`, `max_products`, `max_customers`, `max_suppliers`, `max_monthly_sales`, `max_users`, `max_warehouses` |
| `PrivatePlanOffer` | `offer_code`, `custom_price`, `discount_percentage`, `is_active`, `expires_at` |
| `Transaction` | `user_id`, `tenant_id`, `amount`, `status (1=PAID/0=UNPAID)` |

### Existing Customer API (`SubscriptionAPIController`)
| Endpoint | Issue |
|---|---|
| `GET /api/plans` | Does NOT filter by `is_active` or `is_public` — **Phase 4 adds separate filtered endpoint** |
| `GET /api/current-plan` | Uses `Auth::id()` directly — does NOT use OwnershipResolver — **Phase 4 fixes via new endpoint** |
| `GET /api/subscriptions` | Uses `SubscriptionRepository::getUserSubscriptions()` — no lifecycle enrichment |

### Existing Frontend
- `manage-subscription` route → `ManageSubscription` component (table of history + current plan)
- `manage-subscription/upgrade` → `UpgradePlan` tabs
- `compare-plan/:id` → `ComparePlan` with payment methods

---

## 2. Gaps Identified

| # | Gap | Risk | Phase 4 Resolution |
|---|---|---|---|
| G-01 | `GET /api/plans` does not filter by `is_active + is_public` | Private/inactive plans visible to customers | New `GET /api/account/subscription/plans` |
| G-02 | `getCurrentPlan` uses `Auth::id()`, bypasses OwnershipResolver | Sub-users see no subscription | New `GET /api/account/subscription` uses OwnershipResolver |
| G-03 | No lifecycle state exposed to frontend | Customers cannot see TRIAL/GRACE/EXPIRED state | New endpoint returns full lifecycle |
| G-04 | No usage quota endpoint | Cannot show quota bars | New `GET /api/account/subscription/usage` |
| G-05 | No private offer customer endpoint | Customers cannot redeem assigned offers | New `validate-offer` + `redeem-offer` endpoints |
| G-06 | Subscription portal has no sidebar link | Hidden feature | Added to `asideConfig.js` userMenu |

---

## 3. Architecture Decisions

**Enhance existing routes, not replace:** New endpoints under `/api/account/subscription/` complement existing `/api/subscriptions`, `/api/plans`, `/api/current-plan`. Existing routes remain untouched.

**Route enhancement strategy:** New portal routes are sub-paths of `manage-subscription/portal/` to avoid conflicting with existing navigation.

**Quota null handling:** When `plan_limits` row is missing (plan_limits=0 in DB), all quotas default to unlimited (-1). Store quota uses `plan->no_of_stores`.

**Sub-user access:** Backend enforces Account Owner check on all POST endpoints (validate-offer, redeem-offer). Frontend shows informational banner but backend is the enforcement layer.

---

## 4. Database Baseline (pre-implementation)

| Table | Count |
|---|---|
| `plans` | 1 |
| `subscriptions` | 114 |
| `plan_limits` | 0 |
| `private_plan_offers` | 0 |
| `private_plan_targets` | 0 |
| `subscription_audit_logs` | 0 |

**DB Backup Created:** `scratch/phase4_pre_backup_20261130_195917.sql` (12 MB)

---

## 5. Safety Verification

- ✅ No production access
- ✅ No Git staging, commits, or pushes
- ✅ No migrations created or run
- ✅ No DB records modified
- ✅ All existing uncommitted changes preserved
