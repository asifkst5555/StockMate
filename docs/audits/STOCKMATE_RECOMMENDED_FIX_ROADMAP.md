# StockMate — Recommended Phased Fix Roadmap & Effort Estimates

**Goal:** Move StockMate from **NOT READY (4.5/10)** to **PRODUCTION READY** through four disciplined, verifiable phases.

---

## Phase A — P0 Security, Multi-Tenancy & Billing Containment (MUST DO FIRST)
*Eliminates all cross-tenant data leaks, free subscription self-activation, payment tampering, and arbitrary file uploads.*

| Item | Scope | Backend | Frontend | DB | Testing |
| --- | --- | :---: | :---: | :---: | :---: |
| **A1. Fix `CustomSearchFilter`** | Wrap `orWhere` in nested `where(...)`; drop/allowlist `filter[search_fields]` | 0.5d | — | — | 0.5d |
| **A2. Fix Child-Item, Payment & Media IDORs** | Scope `SalesPayment`, all 8 `*Item` models, and `products-image-delete/{mediaId}` to active tenant; tenant-scope `exists` FK rules | 1.5d | — | — | 1.0d |
| **A3. Lock Down Subscriptions & 4 Payment Gateways** | Allowlist `POST /api/subscription`, force `PENDING` & `Auth::id()`; compute gateway amounts server-side; verify `paid`/`captured` + replay idempotency; fix `CheckSubscription` GET bypass & `updateStatus` `-1` / `=` bugs | 2.0d | 0.5d | — | 1.0d |
| **A4. File Upload & Secret Hardening** | Add strict MIME/size validation to `Settings`, `POS Settings`, `Dual Screen`, `Subscription attachment`, `Imports`, and media models (remove `svg`, add `max:2048`); guard `GET /api/settings`, `base-units`, `import-suppliers`; mask secrets; route PDF/Excel exports through `SecureFileController` (`local_protected`) | 1.5d | 0.5d | — | 1.0d |
| **A5. Enforce Plan Features & Tenant Suspension** | Add backend plan-feature middleware (resolving owner subscription for sub-users); block sub-users of deactivated owners/stores; block `changeStore` on `status=0` | 1.0d | 0.5d | — | 0.5d |
| **Phase A Subtotal** | | **6.5d** | **1.5d** | **0d** | **4.0d** |

---

## Phase B — P0 Barcode Generation, Printing & POS Scanner Overhaul
*Resolves the user-reported barcode printing failure end-to-end across local and Hostinger production.*

| Item | Scope | Backend | Frontend | DB | Testing |
| --- | --- | :---: | :---: | :---: | :---: |
| **B1. Authoritative `BarcodeService` & Backfill** | Unify disk (`MEDIA_DISK`) for write/read/delete, validate all 5 symbologies (`CODE128`, `CODE39`, `EAN8`, `UPC`, `EAN13`), add `?v=` cache-buster, fix `MainProductAPIController::update` overwriting `product_code`, run idempotent Artisan command to generate PNGs for all `964` existing products | 1.5d | 0.25d | — | 0.5d |
| **B2. Individual & Bulk Print Barcode UI Fix** | Add "Print Barcode" button on Product list/detail linking to `/app/user/print/barcode?product_id=`; allow printing unstocked products; include variation names; fix `PrintTable.js` per-row qty state; fix Custom Barcode async print race & `$ NaN` price; expose `EAN8`/`UPC`/`EAN13` in `barcode.json` | 0.5d | 2.0d | — | 0.5d |
| **B3. Scoped Print CSS Overhaul** | Remove global `@page` collisions (`frontend.css`/`custom.css`); inject per-paper-size `@page` rules in `react-to-print` `pageStyle`; fix A4 heights, barcode image sizing, and custom/thermal templates | — | 1.5d | — | 0.5d |
| **B4. Dedicated POS Barcode Scanner Lookup** | Add `GET /api/products/by-barcode?barcode=&warehouse_id=` (exact match on `code`/`product_code`, tenant+warehouse scoped); add `Enter`-key handler in `ProductSearchbar.js`, fix double-add & remove dead `posFetchProducts` calls | 0.5d | 1.0d | — | 0.5d |
| **Phase B Subtotal** | | **2.5d** | **4.75d** | **0d** | **2.0d** |

---

## Phase C — P1 Inventory, POS, Purchases, Financials & Broken Endpoints
*Restores accounting accuracy, transactional stock safety, and broken CRUD buttons.*

| Item | Scope | Backend | Frontend | DB | Testing |
| --- | --- | :---: | :---: | :---: | :---: |
| **C1. POS Checkout, Receipt & Register Fixes** | Fix `CashPaymentModel.js:128` validation destructuring, add double-submit lock + idempotency key, clear cart only after `200 OK`, fix `ProductDetailsModel.js` `NaN` cost, fix UNPAID/split receipts, enforce single open register & dynamic Cash ID per tenant | 1.5d | 1.5d | 0.25d | 1.0d |
| **C2. Transactional Inventory & Ledger Consistency** | Stop silent negative-stock clamping in `manageStock()`; add `lockForUpdate()`, status handling, and `recordStockMovement()` to all edit/delete paths (`Sales`, `Purchases`, `Adjustments`, `Transfers`, `Returns`); re-enable cumulative SaleReturn check; fix missing `use Exception` | 2.5d | — | — | 1.5d |
| **C3. Broken CRUD & Financial Report Fixes** | Fix `SupplierAPIController::destroy` missing `return`; fix `PUT` in `storeAction.js` & `paymentMethodAction.js`; fix `MainProductAPIController::index` `stock()` crash; fix P&L (`warehouse_id`, `net_profit`, return COGS date, purchase-return accounting) & `TodaySalesOverallReport` dynamic payment IDs; fix Customer/Supplier due math & export filters | 2.0d | 1.0d | — | 1.0d |
| **C4. Frontend State, Routes & Loader Cleanup** | Fix dead routes (`/warehouse`, `/payment`, `/user-detail`), Redux action collisions (`EDIT_SALE`), `changeStore` & `logoutAction` `persist:root`/`cart` reset, `axiosInterceptor` crash on network errors, stuck `.catch()` loaders, and `TransferForm.js` bugs | — | 1.5d | — | 0.5d |
| **Phase C Subtotal** | | **6.0d** | **4.0d** | **0.25d** | **4.0d** |

---

## Phase D — P2 Performance, Observability & SaaS Completeness
*Prepares StockMate for scale, concurrent stores, and enterprise SaaS tiers.*

| Item | Scope | Backend | Frontend | DB | Testing |
| --- | --- | :---: | :---: | :---: | :---: |
| **D1. Performance & DB Indexes** | Eager-load relations in `Product`/`Sale`/`Purchase`/`Report` `index()` to eliminate N+1 queries; add composite indexes on `sales`, `purchases`, `products`, `manage_stocks`, `pos_register`; remove `static` tenant caches in `helpers.php` | 1.5d | — | 0.5d | 0.5d |
| **D2. Missing SaaS & Inventory UI Modules** | Add Stock Movement Ledger & Stock Valuation UI pages (wiring existing backend endpoints), Supplier Payables Ledger, Product active/inactive toggle, `max_users` / `max_products` plan limits, and expiry alerts | 2.0d | 2.5d | 0.5d | 1.0d |
| **D3. Production Operations & Monitoring** | Automate daily Hostinger DB + uploads backup cron, configure error monitoring (e.g. Sentry), fix `Handler.php` HTTP status codes/message sanitization, align local Docker PHP to `8.3` | 1.0d | — | — | 0.5d |
| **Phase D Subtotal** | | **4.5d** | **2.5d** | **1.0d** | **2.0d** |

---

## Total Estimated Effort Summary

| Phase | Backend | Frontend | Database | Testing | Total |
| --- | :---: | :---: | :---: | :---: | :---: |
| **Phase A (P0 Security & Billing)** | 6.5d | 1.5d | 0d | 4.0d | **12.0d** |
| **Phase B (P0 Barcode & Printing)** | 2.5d | 4.75d | 0d | 2.0d | **9.25d** |
| **Phase C (P1 POS, Inventory & Financials)** | 6.0d | 4.0d | 0.25d | 4.0d | **14.25d** |
| **Phase D (P2 Scale & SaaS Polish)** | 4.5d | 2.5d | 1.0d | 2.0d | **10.0d** |
| **Grand Total** | **19.5d** | **12.75d** | **1.25d** | **12.0d** | **45.5d** |

*(Minimum path to **CONDITIONALLY READY**: Phases A + B ≈ **21.25 engineering days**; full **PRODUCTION READY**: Phases A + B + C ≈ **35.5 engineering days**.)*
