# StockMate POS — Phase A: Architecture Audit (Strictly Read-Only)

**Audit Scope:** `resources/pos/src/frontend/`, `resources/pos/src/components/settings/PosSetting.js`, `app/Http/Controllers/API/`, `app/Repositories/`, `app/Models/`  
**Status:** Read-Only Audit Complete — **No code, DB schema, or settings modified.**

---

## 1. Verified Existing POS Frontend Architecture
- **Entry Point:** `resources/pos/src/frontend/components/PosMainPage.js` (`1,131` lines) inside `<Container fluid className="px-3 px-sm-7 pos-screen">`.
- **Current 2-Column Layout (`PosMainPage.js`):**
  - **Left Column (`<Col lg={5} xxl={4} xs={6} className="pos-left-scs">`):**
    - Top bar: `WarehouseDropDown.js` + `CustomerDropdown.js` + Quick Add Customer button.
    - Cart table (`ProductCartList.js`), totals (`CartItemMainCalculation.js`), and checkout actions (`PaymentButton.js`: Hold / Reset / Pay Now).
  - **Right Column (`<Col lg={7} xxl={8} xs={6} className="pos-right-scs">`):**
    - Top bar: `ProductSearchbar.js` (name/barcode search) + `HeaderAllButton.js` (Hold List badge, Register Details, Fullscreen, Calculator, Recent Sales, Close Register).
    - Below search: horizontal `Swiper` `<Category>` (`Category.js`) + horizontal `Swiper` `<Brands>` (`Brand.js`) + scrollable `.product-list-block` (`Product.js`).
- **Current Product Grid & Card (`Product.js` + `frontend.css:345-415`):**
  - Card widths are hardcoded CSS breakpoints (`16.66%` 6-col `>1399px`, `20%` 5-col `<=1399px`, `25%` 4-col `<=1199px`, `32.66%` 3-col `<=991px`, `100%` `<=480px`).
  - Each `fm-pos-card` renders: thumbnail (`imgSrc`), stock pill (`fm-stock-pill`), title (`fm-pos-title`), brand/category (`fm-pos-meta`), SKU (`fm-pos-sku`), price (`fm-pos-price`), unit (`fm-pos-unit`), and Showroom (`SR:`) / Wholesale (`WS:`) badges (`PosMultiPriceHelpers.js`).
  - **Mobile Limitation:** Both main columns use `xs={6}`, squeezing Cart and Products into 50%/50% side-by-side columns on small screens.

---

## 2. Verified Existing POS Settings & Warehouse Architecture
- **POS Settings Page:** `resources/pos/src/components/settings/PosSetting.js` → `GET /api/pos-settings` & `POST /api/pos-settings/update` (`SettingAPIController::getPosSettings`, `SettingRepository::updatePosSettings`).
- **Storage:** Tenant-scoped key-value `settings` table (`tenant_id`, `key`, `value`). Currently stores `enable_pos_click_audio`, `click_audio`, `show_pos_stock_product`.
- **POS Initialization:** `PosMainPage.js` calls `fetchSetting()` (`GET /api/settings` → `SettingAPIController::index`), which returns ALL `Setting` rows for the tenant in `settings.attributes`.
- **Warehouse State:** `warehouses` table (`id, tenant_id, name, phone, country, city, email, zip_code, is_default`). No `pos_enabled` column exists yet; `WarehouseDropDown.js` calls `fetchAllWarehouses()` (`GET /api/warehouses`) and lists all tenant warehouses. `CreateSaleRequest` and `CreateHoldRequest` validate `warehouse_id` only with `TenantExists('warehouses')`.

---

## 3. Business Logic That Must NOT Change
- Four-price system (`product_cost`, `product_price` MRP, `showroom_price`, `wholesale_price`) & `PosMultiPriceHelpers.js` / `canViewProductCost`.
- `ProductCartList.js`, `CartItemMainCalculation.js`, `PaymentButton.js`, `CashPaymentModel.js` (split payments, discount, tax, shipping, coupon/notes, hold/reset).
- `StockMovementService` atomic stock deduction during `SaleRepository::storeSale()`.
- Barcode scanning & search (`ProductSearchbar.js`), `HoldListModal.js`, `RecentSaleModal.js`, `RegisterDetailsModel.js`, and receipt printing (`PrintData.js`, `PaymentSlipModal.js`).
