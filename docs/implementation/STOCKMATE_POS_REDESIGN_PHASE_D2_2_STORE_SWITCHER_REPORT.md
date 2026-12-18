# STOCKMATE POS REDESIGN — PHASE D2.2 STORE SWITCHER REPORT

## Store-Switching Flow

1. `StoreSwitcher` loads authorized stores from `state.stores` (calling `fetchStore(false)` if empty), displays the store where `attributes.active === true`, and shows an optional search input when `authorizedStores.length > 5`.
2. Selecting a different store invokes `PosMainPage::handleRequestStoreSwitch(targetStore)`:
   - Blocked if `isSwitchingStore` or `isSubmittingCheckout` is true.
   - If `updateProducts.length > 0`, opens the **Switch Active Store?** confirmation modal.
   - If `updateProducts.length === 0` (or after user confirms), `executeStoreSwitch` calls `dispatch(changeStore(targetStore.id, payload, null, null))`.
3. On confirmed backend `POST /api/change-store/{id}` success:
   - Clears cart, hold ref, selected customer, selected warehouse, category/brand filters, and discount/tax/shipping state.
   - Refreshes `fetchSetting()`, `fetchAllCustomer()`, `fetchAllWarehouses()`, `fetchAllProductCategories()`, `fetchAllBrands()`, `fetchHoldLists()`, `fetchPaymentMethods()`, and `posAllProduct(1)`.
4. Existing `asideMenu.js` callers continue passing `navigate` and `setSelectedStore` with zero breaking changes.
