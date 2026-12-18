# STOCKMATE POS REDESIGN — PHASE D2.2 STORE SWITCHING SECURITY AUDIT

## 1. Backend Authoritative Controls (Reused)

- `StoreAPIController::changeStore(Store $store)` enforces:
  1. `authorizeStoreAccess($store)`: verifies the authenticated user owns the store or is assigned via `user_stores`.
  2. Active store status check (`!$store->status` → HTTP `403`).
  3. Account owner active status check (`!$owner->status` → HTTP `403`).
- `StoreAPIController::index()` scopes the returned store list to `UserStore` assignments or `user_id === auth()->id()`.
- No backend modifications were required.

---

## 2. Frontend Cart, Checkout & Context Safety

- **Disabled/Inactive Filtering:** `StoreSwitcher.js` filters out inactive stores (`status === 0` or `false`) and never renders mock or cross-tenant stores.
- **Empty Cart:** Immediately switches via `POST /api/change-store/{id}`, clears stale `selectedCustomerOption`, `selectedOption` (warehouse), `categoryId`, `brandId`, `hold_ref_no`, and reloads all store-scoped Redux data.
- **Non-Empty Cart:** Displays confirmation modal (`Switch Active Store?`) explaining that cart items belong to the current store. Canceling preserves the store and cart; confirming executes the switch and clears the cart so old-store items are never submitted to the new store.
- **Payment Processing Guard:** `StoreSwitcher` is disabled whenever `isSubmittingCheckout || isSwitchingStore` is true, preventing concurrent context changes during checkout.
