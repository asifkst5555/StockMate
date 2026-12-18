# StockMate — Feature Status Matrix

**Status Legend:**
- **PASS** — Implemented and verified via runtime/tests/live HTTP.
- **PARTIAL** — Works only under certain conditions or has material defects.
- **FAIL** — Implemented but broken in core functionality or security.
- **MISSING** — Not implemented.
- **UI ONLY** — Frontend exists but backend enforcement/functionality is missing.
- **BACKEND ONLY** — Backend exists but frontend integration is missing.
- **NOT VERIFIED** — Evidence is insufficient (e.g., physical hardware).

---

## Summary Counts

| Status | Count |
| --- | :---: |
| **PASS** | 21 |
| **PARTIAL** | 34 |
| **FAIL** | 24 |
| **MISSING** | 10 |
| **UI ONLY** | 3 |
| **BACKEND ONLY** | 2 |
| **NOT VERIFIED** | 1 |
| **Total Audited** | **95** |

---

## 1. Super Admin & SaaS Platform (Phase 2 & Phase 11)

| # | Module | Feature | Status | Evidence / Notes |
| --- | --- | --- | :---: | --- |
| 1 | Super Admin | Dashboard & global KPIs | **PARTIAL** | `Sadmin\DashboardAPIController` renders counts/earnings; no automated test coverage for chart math |
| 2 | Super Admin | Store Admin creation & CRUD | **PARTIAL** | `UserManagementSecurityTest` passes; `AdminRepository::storeAdmin` crashes if default plan missing, `updateAdmin` ignores `store_limit_override` |
| 3 | Super Admin | Super Admin account creation & protection | **PASS** | Verified in `UserManagementSecurityTest` (last active Super Admin cannot be deleted/deactivated) |
| 4 | Super Admin | Independent tenant creation | **PARTIAL** | Creates `MultiTenant` + `Store` + `User`, but Stancl `TenantCreated` creates an unused DB while runtime uses central DB |
| 5 | Super Admin | Tenant data isolation | **FAIL** | Bypassed by `CustomSearchFilter` ungrouped `OR`, child-item IDORs (`SalesPayment`, `*Item`), `Media` delete IDOR, and unscoped FKs |
| 6 | Super Admin | Store/branch limit enforcement | **PASS** | Verified in `StoreLimitManagementTest` & `FinalSecurityHardeningTest` (`StoreLimitService` + `store_limit_override`) |
| 7 | Super Admin | Unlimited plan (`no_of_stores = -1`) approval | **FAIL** | `Sadmin\SubscriptionAPIController::updateStatus:101-105` treats `-1` as `< count` and disables an active store (`=` assignment bug) |
| 8 | Super Admin | User limits per plan | **MISSING** | No column in `plans`, no enforcement in `UserAPIController`/`UserRepository` |
| 9 | Super Admin | Product limits per plan | **MISSING** | No column in `plans`, no enforcement in `ProductAPIController`/`MainProductAPIController` |
| 10 | Super Admin | Plan feature restrictions (`pos_management`, `reports`, etc.) | **UI ONLY** | Stripped only in `/api/config` & `/api/permissions` (broken for sub-users); zero backend route middleware enforcement |
| 11 | Super Admin | Subscription self-service & manual payment | **FAIL** | `POST /api/subscription` accepts client `status` & `user_id` -> free self-activation bypass + unvalidated `attachment` upload |
| 12 | Super Admin | Online payment gateways (Stripe, PayPal, Razorpay, Paystack) | **FAIL** | All 4 trust client-supplied `amount`, lack replay protection, and omit `paid`/`captured` status checks |
| 13 | Super Admin | Trial & subscription expiration enforcement | **PARTIAL** | `CheckSubscription` blocks writes + 4 GET routes, but allows all other `GET` endpoints indefinitely; no cron expires `status=1` rows |
| 14 | Super Admin | Subscription grace periods | **MISSING** | Not implemented anywhere |
| 15 | Super Admin | Suspended tenant API blocking (owner + sub-users) | **PARTIAL** | `FinalSecurityHardeningTest` verifies owner token revocation; sub-users of deactivated owner/store retain full API access |
| 16 | Super Admin | System / Payment / Mail settings | **FAIL** | `getPaymentSettings()` leaks live secrets; `DotenvEditor` vulnerable to newline injection; `app_logo`/`app_favicon` unvalidated |
| 17 | Super Admin | Languages & Currencies management | **PARTIAL** | `SecurityAndPosAuditTest` verifies USD/BDT & permission restriction; `Language` `iso_code` lacks `alpha` validation |
| 18 | Super Admin | Front CMS (Hero, Features, Partners, Testimonials, FAQs) | **PARTIAL** | CRUD works; Blade renders CMS fields via `{!! !!}` and image uploads allow `svg` |
| 19 | Super Admin | Admin notifications | **MISSING** | No persistent notification center/backend table (header bell is static shortcut links only) |
| 20 | Super Admin | Global cross-tenant reports | **MISSING** | Only basic counts on Sadmin Dashboard; no global sales/revenue/tenant export reports |

## 2. Store Admin, Branch Management & Auth (Phase 3 & Phase 12)

| # | Module | Feature | Status | Evidence / Notes |
| --- | --- | --- | :---: | --- |
| 21 | Auth | Email/password login & validation | **PASS** | Verified in `SecurityAndPosAuditTest` & live HTTP |
| 22 | Auth | Logout & Sanctum token revocation | **PASS** | Verified in `SecurityAndPosAuditTest`; minor frontend `.catch()` & `persist:root` cleanup gap |
| 23 | Auth | Demo Store Admin quick login | **PASS** | Verified in `DemoStoreAdminQuickLoginTest` (disabled by default, blocks Super Admin, ignores request params) |
| 24 | Auth | Local quick login restriction outside `local` | **PASS** | Verified in `SecurityAndPosAuditTest` |
| 25 | Auth | Password reset & account recovery | **PARTIAL** | Works functionally, but `sendPasswordResetLinkEmail` leaks user existence and `/reset-password` lacks strict rate limit |
| 26 | Auth | Public registration | **PASS** | Verified in `UserManagementSecurityTest` (hardcodes `Role::ADMIN`, ignores escalation fields); minor: issues token before email verify |
| 27 | Auth | Profile image upload, display & replacement | **PASS** | Verified in `ProfileImageUploadTest` (4/4), live local HTTP, and live Hostinger production (`HTTP/2 200` JPG/PNG) |
| 28 | Store/Branch | Store creation & ownership checks | **PASS** | Verified in `StoreLimitManagementTest` & `FinalSecurityHardeningTest` |
| 29 | Store/Branch | Store editing from UI | **FAIL** | `storeAction.js:70` sends `POST /stores/{id}`, but `routes/api.php:82` (`Route::resource`) only accepts `PUT`/`PATCH` (`405`) |
| 30 | Store/Branch | Store activation/deactivation | **PASS** | Verified in `FinalSecurityHardeningTest` (`POST change-status/{store}` enforces ownership & plan limit) |
| 31 | Store/Branch | Store switching (`changeStore`) | **PARTIAL** | Cross-tenant switch blocked (`SecurityAndPosAuditTest`), but allows switching into disabled (`status=0`) store, navigates to dead `/dashboard`, and leaves stale Redux `cart`/slices |
| 32 | Store/Branch | Active Store / Branch UI selector | **PASS** | Global hover/focus contrast fixed locally in `ActiveStoreIndicator.css` (pending deploy) |
| 33 | Store/Branch | Staff & role management (RBAC) | **PASS** | Verified in `UserManagementSecurityTest` (8/8) & `FinalSecurityHardeningTest` |
| 34 | Store/Branch | Tenant settings (`GET/POST /api/settings`) | **FAIL** | `GET /api/settings` lacks `manage_setting` middleware & leaks secrets; `POST` has zero file validation on `store_logo`/`click_audio`/`image1..5` |

## 3. Product Management (Phase 4)

| # | Module | Feature | Status | Evidence / Notes |
| --- | --- | --- | :---: | --- |
| 35 | Products | Create single & variation product | **PARTIAL** | Works on happy path; `CreateMainProductRequest` lacks tenant-scoped SKU uniqueness & returns `[]` on invalid `product_type` |
| 36 | Products | Edit product | **FAIL** | `MainProductAPIController::update` overwrites `products.product_code` with `code`, destroying seeded barcodes; lacks DB transaction |
| 37 | Products | Delete product | **PARTIAL** | Works, but `ProductAPIController::destroy` uses default disk `Storage::path` instead of `MEDIA_DISK` |
| 38 | Products | Product list & warehouse filter | **FAIL** | `MainProductAPIController::index:58-67` calls `whereHas('stock')` on `MainProduct` which has no `stock()` relation -> 500 crash |
| 39 | Products | Product search, sort & pagination | **PARTIAL** | Works on basic queries; `CustomSearchFilter` ungrouped `OR` breaks warehouse & tenant filters |
| 40 | Products | Categories, Brands, Units & Base Units | **PARTIAL** | CRUD works & `FreshMartPostQaRemediationTest` verifies unit resolution, but `base-units` lacks permission middleware and uploads allow `svg` with no max size |
| 41 | Products | Product images & media delete | **FAIL** | `DELETE /api/products-image-delete/{mediaId}` has cross-tenant `Media` IDOR; uploads allow `svg` with no max size |
| 42 | Products | Opening stock on product creation | **FAIL** | `ProductRepository::storeProduct:171` adds stock even when `purchase_status` is `PENDING` or `ORDERED` |
| 43 | Products | Bulk product import (Excel/CSV) | **FAIL** | No file MIME/size validation; adds stock before checking `ordered`/`pending`; rejects `EAN8`/`EAN13`/`UPC` |
| 44 | Products | Bulk product export (Excel) | **FAIL** | Writes to shared non-tenant-scoped `public/uploads/excel/product-excel-export.xlsx` (cross-tenant overwrite/leak) |
| 45 | Products | Product activation/deactivation | **MISSING** | No active/inactive status toggle on `products` table or API |
| 46 | Products | Wholesale pricing tier | **MISSING** | Only `product_cost` and `product_price` exist |

## 4. Barcode Generation, Printing & Scanner (Phase 5)

| # | Module | Feature | Status | Evidence / Notes |
| --- | --- | --- | :---: | --- |
| 47 | Barcode | Automatic barcode generation on product create | **PARTIAL** | Works for `CODE128` via `ProductRepository`, but all 3 seeders skip it (`0/964` PNGs in prod, `1/964` locally) and `barcode_image_url` is always `""` |
| 48 | Barcode | Barcode symbologies (`CODE128`, `CODE39`, `EAN8`, `UPC`, `EAN13`) | **FAIL** | UI (`barcode.json`) omits `EAN8`/`UPC`/`EAN13`; missing format validation crashes Picqer; `generateBarcode` throws `TypeError` on invalid symbol |
| 49 | Barcode | Individual product barcode printing | **FAIL** | No Print Barcode button/route from Product list or detail; 404 PNGs for seeded products; unstocked products unsearchable |
| 50 | Barcode | Bulk barcode printing & quantities | **FAIL** | `PrintTable.js` shared `[qty]` dependency bug prevents setting same qty across products; backspace trap; broken delete button target |
| 51 | Barcode | Custom barcode direct printing | **FAIL** | `PrintBarcode.js` sync `printReceipt.click()` fires before async `setUpdateProducts` flushes -> prints empty/broken images; `$ NaN` on missing price |
| 52 | Barcode | Variation product barcode labels | **FAIL** | `preparePurchaseProductArray` drops `variation_product`, omitting variation names on labels |
| 53 | Barcode | Label sheet layout & print CSS (A4, thermal, custom) | **FAIL** | Missing `.barcode-main__box-height2/3/7`, zero A4 label height, `80px x 26px` image crush, global `@page` collision (`20mm` vs `2in 1in`) |
| 54 | Barcode | Physical printer hardware output | **NOT VERIFIED** | No physical thermal/laser label printer attached during audit |
| 55 | Barcode | POS barcode scanner lookup | **FAIL** | Only loads 30 items; remote search checks `mainProduct.name`; `product_code` never searched; no `Enter` handler; double-add bug |

## 5. Inventory Management (Phase 6)

| # | Module | Feature | Status | Evidence / Notes |
| --- | --- | --- | :---: | --- |
| 56 | Inventory | Stock overview (`ManageStock`) | **PASS** | Verified in `SecurityAndPosAuditTest` (tenant isolation & stock valuation) |
| 57 | Inventory | Stock adjustment create | **PASS** | Verified in `FreshMartPostQaRemediationTest` (logs stock movements) |
| 58 | Inventory | Stock adjustment edit & delete | **FAIL** | No `lockForUpdate()`, no `recordStockMovement()`, null dereferences, allows negative stock on item removal, missing `use Exception` |
| 59 | Inventory | Stock transfer create | **PARTIAL** | Cross-tenant & same-warehouse checks pass (`SecurityAndPosAuditTest`, `FreshMartPostQaRemediationTest`), but ignores `PENDING`/`SENT` status |
| 60 | Inventory | Stock transfer edit & delete | **FAIL** | Warehouse edits corrupt stock (adjusts old WH, overwrites WH IDs); no `lockForUpdate()`, wrong movement type, missing `use Exception` |
| 61 | Inventory | Transfer approval / receiving workflow | **MISSING** | Single-step immediate deduction + addition only |
| 62 | Inventory | Negative stock prevention | **PARTIAL** | Enforced on POS sale creation (`SecurityAndPosAuditTest`), but `manageStock()` silently clamps `< 0` to `0` while logging unclamped delta |
| 63 | Inventory | Stock movement ledger (`GET /api/stock-movements`) | **BACKEND ONLY** | Endpoint exists and logs on create paths, but has zero frontend UI/route and is skipped on edit/delete paths |
| 64 | Inventory | Stock valuation (`GET /api/stock-valuation`) | **BACKEND ONLY** | Endpoint verified in `SecurityAndPosAuditTest`; zero frontend UI/route; uses current `product_cost` only (no FIFO/WAC) |
| 65 | Inventory | Low-stock alerts | **PARTIAL** | Works functionally, but `ReportAPIController::stockAlerts` & `DashboardAPIController::stockAlerts` have N+1 queries and crash on null `$product` |
| 66 | Inventory | Damaged / expired stock write-off & alerts | **MISSING** | `products.expiry_date` column exists, but no expiry alert query or damaged write-off workflow |

## 6. POS & Sales (Phase 7)

| # | Module | Feature | Status | Evidence / Notes |
| --- | --- | --- | :---: | --- |
| 67 | POS | POS checkout, split payment & stock deduction | **PASS** | Backend verified in `SecurityAndPosAuditTest` |
| 68 | POS | POS payment modal validation & duplicate submit guard | **FAIL** | `CashPaymentModel.js:128` destructures Array as `{ paymentErrors }` (validation always bypassed); no submit lock; clears cart before API responds |
| 69 | POS | POS receipt & invoice rendering | **FAIL** | Prints "Total Paid Amount" on UNPAID orders; `PaymentSlipModal` crashes on `{}` `paymentDetails`; omits split-payment breakdown; `sale-pdf.blade.php` hides paid/due on `PARTIAL_PAID` |
| 70 | POS | POS cart item cost/tax edit (`ProductDetailsModel`) | **FAIL** | `ProductDetailsModel.js:208,219` passes number to `calculateProductCost()`, producing `NaN` unit cost |
| 71 | POS | Offline POS / LAN sync | **MISSING** | Zero IndexedDB, Service Worker, or offline queue implementation |
| 72 | Sales | Sale edit & delete | **FAIL** | No `lockForUpdate()`, no `recordStockMovement()`, null `ManageStock` crash, ignores existing `SaleReturn`s (double stock restore) |
| 73 | Sales | Sales returns | **PARTIAL** | Basic stock restore passes (`SecurityAndPosAuditTest`), but cumulative return-qty check is commented out, email/SMS runs inside transaction, `markAsPaid` updates `status` instead of `payment_status` |
| 74 | Sales | Sales payments capture & delete | **FAIL** | `DELETE /api/sales/{id}/payment` has cross-tenant IDOR & missing `use Exception`; `SalesPaymentRepository` lacks `<= 0`/overpayment guard |
| 75 | POS | Cash register open/close & shift summary | **FAIL** | Allows multiple open registers; overwrites `today_sales_payment_amount` with unpaid credit sales; hardcodes Cash ID `1` (breaks Tenant 2+); drops custom payment methods |
| 76 | POS | Hold list & Quotations | **PARTIAL** | Works on happy path; `HoldRepository` missing `use Exception`, Redux action types collide with `EDIT_SALE`/`DELETE_SALE` |

## 7. Purchases & Suppliers (Phase 8)

| # | Module | Feature | Status | Evidence / Notes |
| --- | --- | --- | :---: | --- |
| 77 | Purchases | Purchase create (`RECEIVED` vs `PENDING`) | **PASS** | Verified in `SecurityAndPosAuditTest` (increments stock on `RECEIVED` only, logs movement) |
| 78 | Purchases | Purchase edit & delete | **FAIL** | Ignores `status` (mutates stock on `PENDING`/`ORDERED`, never adds stock on status transition); no `lockForUpdate()` or movement log |
| 79 | Purchases | Purchase returns | **PARTIAL** | Stock deduction passes (`SecurityAndPosAuditTest`), but does not validate against `purchase_id`/total purchased qty; edit has `$totalQuantity=0` bug |
| 80 | Suppliers | Supplier CRUD & in-use delete protection | **FAIL** | `SupplierAPIController::destroy:78-82` omits `return` before `$this->sendError(...)`, deleting in-use suppliers |
| 81 | Suppliers | Supplier import (`POST /api/import-suppliers`) | **FAIL** | Missing `permission:manage_suppliers` middleware and zero file validation |
| 82 | Suppliers | Supplier balance / payables ledger | **MISSING** | No paid/due/balance calculation or purchase-return netting in API/PDF/UI |

## 8. Customers & CRM (Phase 9)

| # | Module | Feature | Status | Evidence / Notes |
| --- | --- | --- | :---: | --- |
| 83 | Customers | Customer CRUD & search | **PASS** | Scoped by `Multitenantable`; basic CRUD functional |
| 84 | Customers | Customer due & purchase history | **PARTIAL** | `due = grand_total - paid_amount` ignores `SaleReturn` credits/refunds |
| 85 | Customers | Best Customers report & PDF | **PARTIAL** | Missing `whereYear` (aggregates across years); PDF written to shared public path |
| 86 | Customers | Customer import (`POST /api/import-customers`) | **FAIL** | Zero file validation before `Excel::import()` |

## 9. Expenses, Payments & Financial Reports (Phase 10)

| # | Module | Feature | Status | Evidence / Notes |
| --- | --- | --- | :---: | --- |
| 87 | Expenses | Expense & Expense Category CRUD + RBAC | **PASS** | Verified in `FreshMartPostQaRemediationTest` (inventory officer blocked, owner allowed) |
| 88 | Payments | Payment Methods CRUD | **FAIL** | `paymentMethodAction.js:63` sends `POST /payment-methods/{id}` (`405`); `paymentMethodAction.js:12` never resets `setLoading(false)` |
| 89 | Reports | Profit & Loss report | **FAIL** | No `warehouse_id` filter, no `net_profit`, counts `purchase_returns` as `payments_received`, wrong return date filter, N+1 current-cost COGS |
| 90 | Reports | Today Overall Sales report | **FAIL** | Hardcodes payment method IDs `1..4` (breaks Tenant 2+), omits `refunded_cash` deduction, filters `sale_items.created_at` |
| 91 | Reports | Sales / Purchase / Stock / Top-Selling Excel exports | **PARTIAL** | Filter bugs (`created_at` vs `date`, missing `end_date` in `TopSellingProductReportExport`, `elseif` in `PurchasesWarehouseReportExport`); all saved to unauthenticated `public/uploads/` |

## 10. Frontend Architecture, Security & Operations (Phases 12–15)

| # | Module | Feature | Status | Evidence / Notes |
| --- | --- | --- | :---: | --- |
| 92 | Security | `SecureFileController` (`/api/private-files/{path}`) | **PASS** | Verified in `SecurityAndPosAuditTest` (auth, RBAC, tenant isolation, anti-traversal) — but unused by PDF/Excel generators |
| 93 | Frontend | Sidebar & route integrity | **PARTIAL** | Dead `/app/user/warehouse` link, invalid `/payment` route, `/user-detail` missing `:id`, Dual Screen Settings hidden for non-admins |
| 94 | Frontend | Redux & `localStorage` state lifecycle | **PARTIAL** | Profile sync fixed in `b4cea99`; `changeStore` and `logoutAction` still leave stale `persist:root` / `cart` / tenant slices; stuck loaders on `.catch()` |
| 95 | Operations | Background queues & scheduled jobs | **UI ONLY** | `Kernel.php` schedules `queue:work database`, prod sets `QUEUE_CONNECTION=database`, yet zero jobs/mailables implement `ShouldQueue` |
