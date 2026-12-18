# STOCKMATE — POS-ONLY RELEASE DEPENDENCY MATRIX

**Audit Date:** 2026-12-03  
**Base Branch:** `main` (`3459372`)  
**Objective:** Isolate the StockMate POS Redesign + Orange Theme and all required POS backend/schema dependencies without deploying unrelated unfinished modules.

---

## Classification Key
- **A. Required for POS release** — Directly implements POS UI, POS Settings, multi-store switcher, warehouse POS availability, or POS multi-price cart/checkout.
- **B. Shared dependency — requires impact review** — Touched by POS and also by non-POS modules (e.g., Subscription Quota, Dynamic Form Fields, ImageProcessingService), requiring surgical extraction or careful verification.
- **C. Unrelated — exclude from POS release** — Belongs to Subscription Portal/Plans/Offers, Dynamic Form Fields, Unified Import Wizard, Custom Report Builder, Dashboard Customization, Backup/Restore, or local workspace files.
- **D. Uncertain — investigate before deciding** — Needs explicit confirmation before staging on the release branch.

---

## Category A — Required for POS Release

### A1. POS Frontend Components, CSS & Helpers
- `resources/pos/src/frontend/components/PosMainPage.js`
- `resources/pos/src/frontend/components/pos-redesign.css` *(untracked)*
- `resources/pos/src/frontend/components/header/PosHeader.js`
- `resources/pos/src/frontend/components/header/HeaderAllButton.js`
- `resources/pos/src/frontend/components/pos-dropdown/StoreSwitcher.js` *(untracked)*
- `resources/pos/src/frontend/components/pos-dropdown/CustomerDropdown.js`
- `resources/pos/src/frontend/components/pos-dropdown/WarehouseDropDown.js`
- `resources/pos/src/frontend/shared/posSelectTheme.js` *(untracked)*
- `resources/pos/src/frontend/components/product/Product.js`
- `resources/pos/src/frontend/components/product/ProductSearchbar.js`
- `resources/pos/src/frontend/components/Category.js`
- `resources/pos/src/frontend/components/cart-product/ProductCartList.js`
- `resources/pos/src/frontend/components/cart-product/CartItemMainCalculation.js`
- `resources/pos/src/frontend/components/cart-product/PaymentButton.js`
- `resources/pos/src/frontend/shared/PosMultiPriceHelpers.js` *(untracked)*
- `resources/pos/src/frontend/shared/PrepareCartArray.js`
- `resources/pos/src/frontend/shared/SharedMethod.js`
- `resources/pos/src/frontend/components/holdListModal/HoldListModal.js`
- `resources/pos/src/frontend/components/printModal/PrintData.js`
- `resources/pos/src/frontend/components/paymentSlipModal/PaymentSlipModal.js`
- `resources/pos/src/frontend/components/paymentSlipModal/SalePaymentSlipModal.js`
- `resources/pos/src/frontend/components/recentSaleModal/RecentSaleModal.js`

### A2. POS Settings UI & Store Actions
- `resources/pos/src/components/settings/PosSetting.js`
- `resources/pos/src/components/settings/PosSetting.css` *(untracked)*
- `resources/pos/src/store/action/posSettingAction.js`
- `resources/pos/src/locales/en.json` *(POS keys such as `pos-cart.title` — extract POS keys only if non-POS keys are present)*

### A3. POS Backend (Warehouse `pos_enabled`, POS Settings, Multi-Price Cart/Sale)
- `database/migrations/2026_12_02_195500_add_multi_price_fields_to_products_and_sale_items.php` *(untracked)*
- `database/migrations/2026_12_03_131000_add_pos_enabled_to_warehouses_table.php` *(untracked)*
- `app/Rules/TenantPosEnabledWarehouse.php` *(untracked)*
- `app/Models/Warehouse.php` (`pos_enabled` cast & `prepareAttributes()`)
- `app/Models/SaleItem.php` (`price_type`, `product_cost`, `VALID_PRICE_TYPES`)
- `app/Http/Requests/CreateSaleRequest.php` (`TenantPosEnabledWarehouse` rule on POS sales)
- `app/Http/Requests/CreateHoldRequest.php` (`TenantPosEnabledWarehouse` rule on holds)
- `app/Http/Requests/UpdateHoldRequest.php` (`TenantPosEnabledWarehouse` rule on holds)
- `app/Http/Requests/UpdateWarehouseRequest.php` (`pos_enabled` boolean validation)
- `app/Http/Controllers/API/SettingAPIController.php` (`POS_SETTING_DEFAULTS`, `resolveClickAudioUrl`, `getPosSettings`, `updatePosSettings`)
- `app/Repositories/SaleRepository.php` (`isPosSale` warehouse `pos_enabled` check, `resolvePriceType`, `resolveTierPrice`, 5s Guzzle SMS timeout)

### A4. POS Tests & Compiled Assets
- `resources/pos/src/__tests__/posRedesignPhaseD2.test.js`
- `resources/pos/src/__tests__/posRedesignPhaseD2_2.test.js`
- `resources/pos/src/__tests__/posRedesignPhaseD2_3.test.js`
- `resources/pos/src/__tests__/posRedesignPhaseD2_9.test.js`
- `resources/pos/src/__tests__/posSettingsPhaseC.test.js`
- `resources/pos/src/__tests__/multiPricePhase3PosCart.test.js`
- `resources/pos/src/__tests__/phaseC1Batch4Checkout.test.js`
- `tests/Feature/PosRedesignPhaseBBackendTest.php`
- `public/js/app.js`, `public/manifest.json`, `public/mix-manifest.json` *(rebuilt from the isolated POS-only branch via `npm run production`)*

---

## Category B — Shared Dependency (Requires Impact Review / Surgical Extraction)

| File | POS Need | Non-POS Code Mixed In | Action Required |
| :--- | :--- | :--- | :--- |
| `resources/pos/src/store/action/storeAction.js` | `changeStore()` returns `{ ok, data/message }` for `StoreSwitcher.js` | Imports `clearQuotaExceededAlert`, `fetchPortalSubscription`, `fetchPortalUsage` from `subscriptionPortalAction` | Cherry-pick only `changeStore()` return/callback handling; omit `subscriptionPortalAction` import |
| `app/Http/Controllers/API/WarehouseAPIController.php` | `index()` `pos_enabled` filter + `update()` `pos_enabled` persistence | `store()` calls `SubscriptionQuotaService::assertCanCreate` | Cherry-pick only `index()` and `update()` hunks; omit `SubscriptionQuotaService` hunk |
| `app/Repositories/SettingRepository.php` | `updatePosSettings()` saves `pos_grid_columns`, `pos_show_*`, `pos_warehouses` | `updateSettings()` / `updateDualScreenSettings()` call `ImageProcessingService::attachToMediaCollection` | Cherry-pick only `updatePosSettings()` hunk |
| `app/Models/Product.php` & `app/Http/Controllers/API/ProductAPIController.php` | `showroom_price`, `wholesale_price`, `price_type` support | Quick-price endpoints, import/dynamic-form fields, cost RBAC additions | Inspect hunk-by-hunk; include only multi-price model/resource fields needed by POS |
| `resources/pos/src/frontend/components/customerModel/CustomerForm.js` | POS quick-add customer modal | Dynamic Form Field configuration hooks (`437` lines changed) | Review diff; keep existing POS customer form behavior without dynamic form API dependency |
| `app/Http/Controllers/API/SaleAPIController.php` | Used by POS checkout | `SubscriptionQuotaService` in `store()`, `encodeStoreLogoDataUrl()` in `pdfDownload()` | Do NOT deploy `SubscriptionQuotaService` or `encodeStoreLogoDataUrl()` without `app/helpers.php` |

---

## Category C — Unrelated (Exclude from POS Release)
- **Subscription Plans, Offers, Quota & Portal:** `2026_11_30_*` migrations (`8` files), `SubscriptionQuotaService`, `CustomerSubscriptionPortalController`, `Sadmin/PlanAPIController`, `Sadmin/SubscriptionAPIController`, `CheckSubscription`, `routes/sadmin.php`, `subscriptionPortalAction.js`
- **Dynamic Form Fields:** `2026_11_29_180000`–`200000` migrations, `FormFieldSettingController`, `dynamicFormFieldSetting.test.js`, `ProductDynamicFormFieldTest.php`, `SupplierDynamicFormFieldTest.php`
- **Product Import Queue & Unified Import Wizard:** `2026_11_29_210000`–`210100`, `2026_12_02_220500`, `ImportJobAPIController`, `config/queue.php`
- **Custom Reports & Store Dashboard:** `2026_11_29_160000`, `CustomReportAPIController`, `StoreDashboardController`, `SettingsDashboardCards.jsx`
- **Performance Indexes:** `2026_12_01_150000_add_performance_indexes.php`
- **Backup/Restore & Local/Docs:** `2026_11_27_000000`, `Document_MD/`, root `.md` deletions, `docker-compose.local.yml`, `.phpunit.result.cache`

---

## Category D — Uncertain (Investigate Before Deciding)
- `resources/pos/src/constants/index.js` — Verify whether `POS_SETTINGS` / multi-price constants can be isolated cleanly from report/import/subscription constants.
- `resources/pos/src/components/settings/Settings.js` — Small `3`-line diff; check if needed for POS Settings tab or unrelated dashboard settings.
- `resources/pos/src/locales/*.json` (`ar`, `cn`, `fr`, `gr`, `sp`, `tr`, `vi`) — Confirm whether only `pos-cart.title` or unrelated strings are included.
