# StockMate — Master Bugs & Root Causes Catalog

Every `FAIL` and `PARTIAL` defect documented below includes exact file paths, line numbers, API endpoints, reproduction steps, root cause, DB impact, severity, recommended fix, and required regression test.

---

## P0 — Critical Bugs (Immediate Production Blockers)

### 1. `CustomSearchFilter` Ungrouped `OR` & Arbitrary `filter[search_fields]` (Multi-Tenant & SQL Leak)
- **Module / Feature:** Core API Filtering (`Users`, `Roles`, `Products`)
- **Endpoint:** `GET /api/users?filter[search]=...`, `GET /api/roles?filter[search]=...`, `GET /api/products?filter[search]=...`
- **Files:** `app/Filters/CustomSearchFilter.php:18-37`, `app/Repositories/UserRepository.php:235`, `app/Http/Controllers/API/RoleAPIController.php:47`, `app/Http/Controllers/API/ProductAPIController.php:48-66`
- **Repro:** Call `GET /api/users?filter[search]=@` or pass `filter[search_fields]=password,email` as a Store Admin.
- **Expected:** Search stays scoped to active `tenant_id` and allowlisted columns.
- **Actual:** Top-level `orWhere(...)` breaks `AND` precedence, returning records from other tenants/warehouses (and Super Admins); `filter[search_fields]` queries arbitrary DB columns.
- **DB Impact:** Cross-tenant read leakage (no writes).
- **Recommended Fix:** Wrap all `orWhere` clauses in `$query->where(function ($q) { ... })` and reject/ignore client `filter[search_fields]` unless strictly allowlisted per repository.
- **Regression Test:** `CustomSearchFilterIsolationTest` verifying `filter[search]` and `filter[search_fields]` cannot leak foreign tenants, Super Admins, or hidden columns.

### 2. Cross-Tenant `SalesPayment`, Child `*Item`, and `Media` IDORs
- **Module / Feature:** Sales Payments, Line-Item Edits, Product Media Delete
- **Endpoints:** `DELETE /api/sales/{id}/payment`, `PUT /api/sales/{id}`, `PUT /api/purchases/{id}`, `PUT /api/adjustments/{id}`, `PUT /api/quotations/{id}`, `PUT /api/holds/{id}`, `PUT /api/sales-return/{id}`, `PUT /api/purchases-return/{id}`, `DELETE /api/products-image-delete/{mediaId}`
- **Files:** `app/Models/SalesPayment.php:41-43`, `SalesPaymentAPIController.php:59-87`, `SaleRepository.php:456,485,534`, `PurchaseRepository.php:345,362`, `AdjustmentRepository.php:219,242`, `ProductAPIController.php:160-166`
- **Repro:** As Tenant B, call `DELETE /api/sales/{tenantA_payment_id}/payment` or `DELETE /api/products-image-delete/{tenantA_media_id}`.
- **Expected:** `403`/`404` rejection.
- **Actual:** Deletes or mutates Tenant A's records directly.
- **DB Impact:** Cross-tenant data corruption and deletion.
- **Recommended Fix:** Scope `SalesPayment` and all `*Item` lookups through parent relation (`$parent->items()->whereId(...)`) and verify `Media->model->tenant_id === Auth::user()->tenant_id`.
- **Regression Test:** Cross-tenant IDOR test suite across payments, all `*Item` updates, and media deletion.

### 3. Subscription Self-Activation & Payment Gateway Amount Tampering
- **Module / Feature:** SaaS Billing & Payment Gateways
- **Endpoints:** `POST /api/subscription`, `POST /api/{stripe|paypal|razorpay|paystack}/generate-session`, payment success callbacks
- **Files:** `SubscriptionAPIController.php:167-181`, `SubscriptionRepository.php:69-146`, `StripePaymentController.php:28-131`, `PaypalPaymentController.php:28-151`, `RazorpayPaymentController.php:30-142`, `PaystackPaymentController.php:28-136`
- **Repro:** Send `POST /api/subscription` with `plan_id=<paid>&payment_type=3&status=1`, or send `amount=0.01` to `/api/stripe/generate-session`.
- **Expected:** Manual subscriptions forced to `PENDING` for `Auth::id()`; checkout amount computed strictly server-side; callbacks verify `paid`/`captured` and reject replayed `transaction_id`.
- **Actual:** User self-activates paid plans for free or pays `$0.01`.
- **DB Impact:** Unauthorized `ACTIVE` subscriptions and forged transaction records.
- **Recommended Fix:** Allowlist inputs, force `user_id = Auth::id()` and `status = PENDING` on manual payments, compute gateway amounts server-side, verify gateway payment status + idempotency key.
- **Regression Test:** `SubscriptionBillingSecurityTest` testing self-activation block, amount tampering block, and callback replay rejection.

### 4. Unvalidated Arbitrary File Uploads (`Settings` & `Subscription` Attachment)
- **Module / Feature:** Tenant Settings, POS Settings, Dual Screen Settings, Subscription Manual Attachment
- **Endpoints:** `POST /api/settings`, `POST /api/pos-settings/update`, `POST /api/dual-screen-settings/update`, `POST /api/subscription`
- **Files:** `SettingAPIController.php:48,164,192`, `SettingRepository.php:63,182,236`, `SubscriptionAPIController.php:167-177`, `SubscriptionRepository.php:76,176-178`
- **Repro:** Upload a `.html`, `.svg`, or `.php` file as `store_logo`, `click_audio`, `image1`, or `attachment`.
- **Expected:** `422` validation error.
- **Actual:** File is accepted with zero validation and saved into web-accessible `public/uploads/`.
- **DB Impact:** Malicious media rows and public web-root file drop.
- **Recommended Fix:** Enforce strict FormRequest `file|mimes:...|mimetypes:...|max:2048` + UUID filenames; store subscription receipts on `local_protected`.
- **Regression Test:** Upload rejection tests for `.php`, `.svg`, `.html`, and `>2MB` files on all 4 endpoints.

### 5. `CheckSubscription` Allows All `GET` Endpoints After Expiry
- **Module / Feature:** Subscription Enforcement Middleware
- **Endpoints:** All `GET /api/*` routes (products, sales, reports, exports)
- **Files:** `app/Http/Middleware/CheckSubscription.php:17-28`
- **Repro:** Expire a tenant's subscription (`end_date < now()`) and call `GET /api/sales` or `GET /api/profit-loss-report`.
- **Expected:** `403` subscription expired.
- **Actual:** `200 OK` with full tenant data.
- **Recommended Fix:** Block all `GET` requests on expired subscriptions except explicit billing/auth allowlist (`/config`, `/subscriptions`, `/plans`, `/current-plan`, `/compare/*`, `/logout`).

### 6. Barcode Generation, Storage, Printing & POS Scanner Failures (`BAR-01`–`BAR-11`)
- **Module / Feature:** Product Barcodes, Print Barcode UI, POS Scanner
- **Files:** `Product.php:201-210,252`, `ProductRepository.php:85-86,193-242`, `FreshMartDemoSeeder.php:426-446`, `ExistingAdminThreeStoreGrocerySeeder.php:337-356`, `NorthStarUsaThreeStoreSeeder.php:398-417`, `PrintBarcode.js:97-103,191-228,343-370`, `PrintTable.js:9-30`, `BarcodeShow.js:136-240`, `PrintButton.js:56-245`, `custom.css:3718-3944`, `frontend.css:853-877`, `ProductSearchbar.js:33-43,76-105,177-245`, `ProductAPIController.php:59-64`
- **Actual:** `0/964` production barcode PNGs (`HTTP/2 404`); `barcode_image_url` always `""`; no single-product print button; bulk qty `[qty]` dependency bug; custom print sync race condition; `$ NaN` price; broken `@page` CSS; POS scan fails beyond 30 items and ignores `product_code`.
- **Recommended Fix:** See `STOCKMATE_BARCODE_PRINTING_AUDIT.md` Section 3.

### 7. POS Payment Validation Bypassed & Premature Cart Clear + No Duplicate Submit Guard
- **Module / Feature:** POS Checkout (`CashPaymentModel`, `PosMainPage`)
- **Files:** `resources/pos/src/frontend/components/cart-product/paymentModel/CashPaymentModel.js:128,560-563`, `PosMainPage.js:601-643`, `posCashPaymentAction.js:57-64`
- **Repro:** Submit invalid payment details or double-click Submit on POS checkout.
- **Actual:** `const { paymentErrors } = validatePaymentDetails()` destructures an Array (`undefined`), skipping validation; double-click fires two `POST /api/sales` requests; cart/discounts clear before API response; `.catch()` leaves loader stuck.
- **DB Impact:** Duplicate sales and double stock deduction.
- **Recommended Fix:** Fix array return handling, add in-flight submit lock + idempotency key, clear cart only after `200 OK`, and reset `setLoading(false)` in `.catch()`.

---

## P1 — High-Severity Bugs

| # | Module | File & Line | Defect Summary | Recommended Fix |
| --- | --- | --- | --- | --- |
| **H-01** | Suppliers | `SupplierAPIController.php:78-82` | Missing `return` before `$this->sendError('supplier_in_use')` — deletes in-use suppliers! | Add `return` statement |
| **H-02** | Stores / Payments | `storeAction.js:70`, `paymentMethodAction.js:63` | Sends `POST /stores/{id}` and `POST /payment-methods/{id}` against `Route::resource` (`PUT`/`PATCH` only → `405`) | Change to `apiConfig.put(...)` or add `POST` route |
| **H-03** | Products | `MainProductAPIController.php:58-67` | Calls `whereHas('stock')` on `MainProduct` which has no `stock()` relation → 500 crash on `?warehouse_id=` | Query via `whereHas('products.stock', ...)` |
| **H-04** | Products | `MainProductAPIController.php:135-173`, `EditProduct.js:35` | Updating a product overwrites `products.product_code` with `code`, destroying seeded EAN/UPC barcodes | Separate `code` (SKU) and `product_code` (barcode) fields; wrap in `DB::transaction()` |
| **H-05** | Inventory | `app/helpers.php:178-196` | `manageStock()` silently clamps `< 0` to `0` while logging unclamped `quantity_change` in `stock_movements` | Throw `UnprocessableEntityHttpException` on insufficient stock or enforce explicit flag |
| **H-06** | Inventory | `AdjustmentRepository.php:179-270`, `TransferRepository.php:105-148,233-381`, `PurchaseRepository.php:211-368`, `SaleRepository.php:355-491` | Edit/delete paths omit `lockForUpdate()`, skip `recordStockMovement()`, ignore Purchase/Transfer `status`, corrupt warehouse edits, and lack `use Exception` in 4 files | Standardize transactional stock mutation service with `lockForUpdate()`, status transitions, and ledger logging |
| **H-07** | POS | `ProductDetailsModel.js:208,219` | Passes numeric `unitPrice` to `calculateProductCost()` → sets `net_unit_cost = NaN` | Pass updated product object and numeric `unitPrice` |
| **H-08** | POS Register | `POSRegisterAPIController.php:29-37,178-199` | Allows multiple open registers, overwrites `today_sales_payment_amount` with unpaid credit sales, hardcodes Cash ID `1` (breaks Tenant 2+), drops custom payment methods | Enforce single open register, resolve Cash ID dynamically per tenant, sum actual payments |
| **H-09** | Sales Return | `SaleReturnRepository.php:270-289,188-225`, `SaleReturnAPIController.php:228-235` | Cumulative return-qty check commented out (over-returns allowed); email/SMS runs inside transaction; `markAsPaid` updates `status` instead of `payment_status` | Re-enable cumulative return check, move notifications after commit, fix `payment_status` |
| **H-10** | Financial Reports | `ReportAPIController.php:350-365,549-610` | P&L lacks `warehouse_id` filter & `net_profit`, counts `purchase_returns` as `payments_received`, uses `sales.date` for return COGS, N+1 current cost; `TodaySalesOverallReport` hardcodes payment IDs `1..4` | Add `warehouse_id` + `net_profit`, fix return date & payment accounting, resolve dynamic payment method IDs |
| **H-11** | Sadmin Subs | `Sadmin\SubscriptionAPIController.php:100-111` | `=` assignment bug (`:105`), ignores `store_limit_override`, breaks unlimited plan (`no_of_stores = -1`) by disabling an active store | Use `==`, consult `StoreLimitService::getEffectiveStoreLimit()` |
| **H-12** | Settings / Auth | `routes/api.php:147,216,308`, `SettingAPIController.php:32-46`, `SadminSettingAPIController.php:88-117` | `GET /api/settings` unprotected & leaks secrets; `base-units` & `import-suppliers` missing permissions; Sadmin `getPaymentSettings` returns raw secrets | Add permission middleware, mask/omit secret keys from GET responses |
| **H-13** | Security / Exports | `ProductAPIController.php:180`, `ReportAPIController.php:284-290`, `CustomerAPIController.php:116-130` | Non-tenant-scoped public export paths (`product-excel-export.xlsx`, `best-customers.pdf`) overwrite/leak across tenants | Write to `local_protected` under `tenant_{id}/...` and serve via `SecureFileController` |
| **H-14** | Store Switch | `StoreAPIController.php:78-96`, `storeAction.js:118-132` | Allows switching into disabled (`status=0`) stores; navigates to dead `/dashboard`; leaves stale `cart` & tenant Redux slices | Check `$store->status == 1`, navigate to `/app/user/dashboard`, reset tenant Redux slices & `cart` |

---

## P2 — Medium-Severity Bugs

- **M-01:** `resources/pos/src/routes.js:368,373` & `asideConfig.js:339,550` — Dead `/app/user/warehouse` link, invalid `/payment` route, `/user-detail` missing `:id`, Dual Screen Settings hidden for non-admins.
- **M-02:** `resources/pos/src/constants/index.js:541,1114` — `paymentOptions.CHEQUE: 1` duplicates `CASH: 1`; `saleReturnActionType.EDIT_SALE_RETURN` / `holdListActionType` collide with `"EDIT_SALE"`.
- **M-03:** `resources/pos/src/config/axiosInterceptor.js:39-44` & `authAction.js:209-244` — Crashes on network errors (`error.response` undefined); fails to clear `persist:root` / `cart` / `authToken` cookie cleanly on 401/logout failure.
- **M-04:** `paymentMethodAction.js:12` & fetch actions — `setLoading(false)` never called on `.catch()` (and never called at all in `paymentMethodAction.js`), causing stuck loaders.
- **M-05:** `TransferForm.js:120,325,405` — Undefined `error['date']`, reads `purchase_items` instead of `transfer_items`, uncontrolled `notes` textarea.
- **M-06:** `TopSellingProductReportExport.php:13,24,33` & `SaleReportExport.php` — Checks `start_date` instead of `end_date`; filters `created_at` instead of `date`.
- **M-07:** `app/Exceptions/Handler.php:90-95` — Collapses JSON errors to HTTP `422` and leaks raw exception messages.
- **M-08:** `resources/pos/src/components/printBarcode/PrintButton.js:56-72` & `PaymentSlipModal.js:309,428` — Prints `$ NaN` when price missing; prints "Total Paid Amount" on UNPAID receipts; crashes on `{}` `paymentDetails`.
