# StockMate SaaS — Phase 5D Pre-Implementation Audit
## Global Subscription Frontend Experience

**Date:** 2026-11-30  
**Project:** `/Users/macminim4/Projects/Stock_Mate`  
**Phase:** 5D — Global Subscription Frontend Experience

---

## 1. Existing Frontend Infrastructure Audited

1. **`resources/pos/src/config/axiosInterceptor.js`:**
   - Handles `401` / token expiry by clearing `localStorage` and redirecting to `/app/login`.
   - Returns `403`, `404`, `422`, `500` errors to callers without triggering reload loops.
   - Already dispatches `subscription:quota-exceeded` custom event on `403` `QUOTA_EXCEEDED` (from Phase 5B).
   - **Gap:** Does not yet read `X-Subscription-Access-Mode` / `X-Subscription-Lifecycle-State` headers or `SUBSCRIPTION_READ_ONLY` / `SUBSCRIPTION_RESTRICTED` `403` error codes.
2. **`resources/pos/src/store/reducers/subscriptionPortalReducer.js` & `subscriptionPortalAction.js`:**
   - Manages `subscription`, `usage`, `plans`, `history`, `payments`, `offerValidation`, and `loading`.
   - **Gap:** No global runtime enforcement state (`runtimeStatus`, `quotaAlert`, `dismissedBannerKey`) and no reset action dispatched on `logoutAction` or `changeStore`.
3. **`resources/pos/src/components/subscription-portal/AccessModeBanner.jsx`:**
   - Renders `GRACE_ACCESS`, `READ_ONLY`, and `RESTRICTED` alerts inside `SubscriptionPortal`.
   - **Gap:** Not rendered globally across all authenticated tenant pages in `MasterLayout.js`, and no global `QUOTA_EXCEEDED` alert banner with "Upgrade Plan" CTA.
4. **`resources/pos/src/components/MasterLayout.js`:**
   - Wraps all authenticated Admin & User pages, receives `loginUser` from Redux.
   - Ideal single mount point for a non-duplicating `GlobalSubscriptionBanner`.
5. **`resources/pos/src/store/action/authAction.js` (`logoutAction`) & `storeAction.js` (`changeStore`):**
   - `logoutAction` clears `localStorage`/Cookies and resets `LOGIN_USER` / `FETCH_ALL_CONFIG`.
   - `changeStore` switches active store and re-fetches stores and front settings.
   - **Gap:** Neither resets or refreshes `subscriptionPortal` Redux state on logout or store switch.

---

## 2. Phase 5D Design Principles

- **Zero Duplicate Banners:** `MasterLayout.js` mounts `GlobalSubscriptionBanner` once; `SubscriptionPortal/index.jsx` suppresses its local `AccessModeBanner` when `MasterLayout` is already displaying the global banner.
- **No Notification Loops / No Infinite Reloads:** `axiosInterceptor.js` never redirects on `403`, and Redux updates only when `accessMode` / `lifecycleState` / `errorCode` / `quotaAlert` actually changes.
- **Backend Remains Authority:** Frontend banners and CTAs are strictly informational UX; `CheckSubscription` (Phase 5A) and `SubscriptionQuotaService` (Phase 5B) remain the sole enforcement authority.
- **Tenant & Session Safety:** `RESET_SUBSCRIPTION_PORTAL_STATE` clears all subscription/quota state on logout, and `changeStore` clears stale quota alerts and re-fetches the new store's subscription summary.
