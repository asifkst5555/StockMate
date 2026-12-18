# StockMate SaaS — Phase 4 Security Audit
## Customer Subscription Portal & Plan Selection UI

**Date:** 2026-11-30  
**Project:** `/Users/macminim4/Projects/Stock_Mate`  
**Phase:** 4 — Customer Subscription Portal  
**Audit Scope:** All 7 `/api/account/subscription/*` endpoints, `SubscriptionRepository::createSubscription` offer handling, and Phase 4 frontend controls.

---

## 1. Security Controls Verified

| # | Security Area | Control & Verification | Test Evidence | Status |
|---|---|---|---|---|
| S-01 | **Authentication** | All 7 routes are inside `Route::middleware(['auth:sanctum', 'verified', 'active_user'])`. Unauthenticated requests return `401`. | P4-03 | ✅ PASS |
| S-02 | **Account Owner Authorization** | `validateOffer` and `redeemOffer` enforce `SubscriptionOwnershipResolver::isAccountOwner($user)` (or Super Admin). Sub-users/cashiers receive `403`. | P4-08, P4-13 | ✅ PASS |
| S-03 | **Store Admin / Sub-User Read-Only Isolation** | Sub-users resolve to their Account Owner via `SubscriptionOwnershipResolver` (`is_owner = false`), can view status/usage/history, and cannot trigger offer redemption or plan selection in UI (`PublicPlanCatalog` hides CTA when `isOwner === false`). | P4-02 | ✅ PASS |
| S-04 | **Cross-Tenant Data Isolation** | `usageMetrics`, `subscriptionHistory`, and `paymentHistory` scope strictly by resolved `owner_id` / owner's `Store` `tenant_id`s. Tenant B cannot see Tenant A's products, subscriptions, or transactions. | P4-04, P4-10, P4-11, P4-12 | ✅ PASS |
| S-05 | **IDOR Protection** | None of the 7 endpoints accept `user_id`, `owner_id`, or `tenant_id` from request parameters. Passing `?user_id=<other_id>` on history/payments is ignored. | P4-19 | ✅ PASS |
| S-06 | **Private Offer Integrity & Anti-Replay** | `redeemOffer` runs inside `DB::transaction` with `lockForUpdate()` on `PrivatePlanOffer`, re-validates `isOfferAvailableForUser`, verifies active plan, enforces `final_price <= 0` for `TYPE_FREE`, marks `PrivatePlanTarget` as `redeemed`, increments `redemptions_count`, and logs `offer_redeemed`. Replay of a single-use offer returns `422`. | P4-09, P4-15, P4-16 | ✅ PASS |
| S-07 | **Server-Side Pricing** | Client never submits price/discount/status. `SubscriptionPricingService::calculateOfferPrice()` computes `payable_amount` server-side; `SubscriptionRepository::createSubscription` enforces server-controlled `status` (`PENDING` for manual, `ACTIVE` only for zero-price `TYPE_FREE`). | P4-07, P4-15, P4-16 | ✅ PASS |
| S-08 | **Public Plan Catalog Filtering** | `publicPlanCatalog()` enforces `where('is_active', true)->where('is_public', true)` server-side. Private and inactive plans are excluded. | P4-05, P4-06 | ✅ PASS |
| S-09 | **Input Validation** | `validateOffer` and `redeemOffer` validate `offer_code` (required, string, max 100), `plan_id` (nullable, integer, exists:plans,id + mismatch check), `payment_type` (required, integer, allowlisted to `TYPE_MANUAL` or `TYPE_FREE`), and `notes` (nullable, string, max 1000). Pagination `per_page` is capped at 100. | P4-08, P4-09, P4-16 | ✅ PASS |

---

## 2. Security Findings & Remediations

| Finding | Severity | Description | Remediation |
|---|---|---|---|
| **SEC-P4-01** | **High** (Fixed) | Offer redemption (`redeemOffer`) originally did not persist `offer_id`/`offer_payable_amount`, mark `PrivatePlanTarget` as `redeemed`, increment `redemptions_count`, lock the offer row, or block `TYPE_FREE` on paid offers (`final_price > 0`). This would have allowed offer replay and incorrect billing amounts. | Fixed in `SubscriptionRepository::createSubscription` and `CustomerSubscriptionPortalController::redeemOffer`. Verified by P4-15 and P4-16. |
| **SEC-P4-02** | **Low** (Remaining / Pre-existing) | Existing legacy endpoint `POST /api/subscription` (`SubscriptionAPIController::createSubscription`) uses `Auth::id()` rather than `SubscriptionOwnershipResolver` and does not block sub-users (`cashier`) from calling it directly if they have a valid token. | Out of Phase 4 scope (pre-existing Phase 1/2 endpoint; Phase 4 UI hides "Select Plan" for sub-users). Recommend hardening `SubscriptionAPIController::createSubscription` in Phase 5 / security hardening pass. |

---

## 3. Conclusion

No critical or high unmitigated security vulnerabilities remain in Phase 4. All verified Phase 4 security defects have been remediated and covered by automated HTTP feature tests.
