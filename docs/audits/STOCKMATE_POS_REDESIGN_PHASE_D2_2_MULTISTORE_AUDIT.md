# STOCKMATE POS REDESIGN — PHASE D2.2 MULTI-STORE ARCHITECTURE AUDIT

## 1. Existing Multi-Store Architecture Findings

- **Backend Endpoints (`app/Http/Controllers/StoreAPIController.php`):**
  - `GET /api/stores?page[size]=0` (`StoreAPIController::index()`): returns only stores assigned via `user_stores` for the authenticated user (or owned by `auth()->id()`). Each item carries `attributes.name`, `attributes.tenant_id`, `attributes.status`, and `attributes.active`.
  - `POST /api/change-store/{store}` (`StoreAPIController::changeStore(Store $store)`): persists the active store by updating `users.tenant_id = $store->tenant_id` for `auth()->id()`. Subsequent API requests automatically resolve the active tenant via `MultiTenantMiddleware`.
- **Frontend Redux Layer (`resources/pos/src/store/action/storeAction.js`):**
  - `fetchStore(isLoading)` populates `state.stores`.
  - `changeStore(storeId, store, setSelectedStore, navigate)` calls `POST /api/change-store/{storeId}`, previously hardcoded `navigate('/dashboard')`, and refreshes `fetchStore`, `fetchFrontSetting`, `fetchPortalSubscription`, `fetchPortalUsage`.
- **Gap Identified & Fixed:**
  - Passing `navigate = null` and `setSelectedStore = null` to `changeStore` allows POS to switch stores in-place without leaving `/app/pos`, while returning `{ ok: true | false }` so `PosMainPage.js` can refresh POS-specific data (`fetchSetting`, `fetchAllCustomer`, `fetchAllWarehouses`, `fetchAllProductCategories`, `fetchAllBrands`, `fetchHoldLists`, `fetchPaymentMethods`, `posAllProduct`).
