# StockMate — Security & Multi-Tenant Isolation Audit (Phases 2, 11, 12)

**Verdict:** **NOT READY** — Critical multi-tenant IDORs, subscription/payment bypasses, and unvalidated file upload vulnerabilities exist.

---

## 1. Critical Multi-Tenant Isolation Findings

| ID | Severity | Finding | Exact File & Line | Impact |
| --- | :---: | --- | --- | --- |
| **SEC-01** | **Critical** | `CustomSearchFilter` ungrouped `OR` + arbitrary `filter[search_fields]` | `app/Filters/CustomSearchFilter.php:18-37`, `UserRepository.php:235`, `RoleAPIController.php:47`, `ProductAPIController.php:48-66` | Client `filter[search]` injects top-level `OR` clauses outside `where(...)`, bypassing `tenant_id` / role / warehouse filters on `GET /api/users`, `GET /api/roles`, and `GET /api/products`. Client `filter[search_fields]` permits querying arbitrary DB columns (e.g., `password`, `remember_token`, `tenant_id`). |
| **SEC-02** | **Critical** | Cross-tenant `SalesPayment` delete & reassignment IDOR | `app/Models/SalesPayment.php:41-43`, `SalesPaymentAPIController.php:59-87`, `SaleRepository.php:533-541` | `SalesPayment` lacks `Multitenantable`. `DELETE /api/sales/{id}/payment` deletes any tenant's payment by ID; `updateSaleCalculation` can reassign another tenant's payment to the attacker's sale. |
| **SEC-03** | **Critical** | Cross-tenant line-item overwrite IDORs (`*Item` models) | `SaleRepository.php:456,485`, `PurchaseRepository.php:345,362`, `AdjustmentRepository.php:219,242`, `QuotationRepository.php:298-300`, `HoldRepository.php:265-268`, `SaleReturnRepository.php:540,562`, `PurchaseReturnRepository.php:316,345` | None of the 8 child `*Item` models use `Multitenantable`. Passing a foreign `*_item_id` during an update on the attacker's parent record overwrites another tenant's line item directly via `whereId(...)`. |
| **SEC-04** | **High** | Cross-tenant Spatie `Media` deletion IDOR | `app/Http/Controllers/API/ProductAPIController.php:160-166` | `DELETE /api/products-image-delete/{mediaId}` calls `Media::where('id', $mediaId)->firstOrFail()->delete()` with zero tenant ownership check; any user with `manage_products` can delete any tenant's or Super Admin's media. |
| **SEC-05** | **High** | Unscoped `exists:table,id` foreign keys | `Sale.php:126-127`, `Purchase.php:103-104`, `Adjustment.php:67`, `Quotation.php:99-100`, `Expense.php:66-67`, `Product.php:142-143`, `CreateMainProductRequest.php:36-37`, `CouponCodeAPIController.php:50,74` | Only `CreateTransferRequest`/`UpdateTransferRequest` scope `exists` by `tenant_id`. All other transactional/product requests allow referencing foreign tenant `warehouse_id`, `customer_id`, `supplier_id`, `brand_id`, `product_category_id`, `expense_category_id`, or `products`. |
| **SEC-06** | **High** | Store switching allows entering disabled (`status=0`) stores | `app/Http/Controllers/StoreAPIController.php:78-96,146-159` | `changeStore(Store $store)` checks ownership/`UserStore` but never checks `$store->status == 1`, allowing access to deactivated stores after plan downgrade. |
| **SEC-07** | **High** | Suspending a Store Admin does not block sub-users | `app/Http/Controllers/Sadmin/AdminAPIController.php:170-190`, `app/Http/Middleware/EnsureUserIsActive.php:17-40` | `EnsureUserIsActive` only checks `$request->user()->status`, not the owning Store Admin's `status` or active `Store::status`. Sub-users retain full API access to a suspended tenant. |
| **SEC-08** | **High** | Publicly accessible PDFs/Excel exports + shared cross-tenant export paths | `ProductAPIController.php:180`, `ReportAPIController.php:284-290`, `SaleAPIController.php:216`, `CustomerAPIController.php:116-130,169-281`, `PurchaseAPIController.php:176` | All PDFs and Excel exports write to unauthenticated `public/uploads/` (`product-excel-export.xlsx`, `best-customers.pdf`, etc. lack `tenant_id` in path -> cross-tenant overwrite/leak). `SecureFileController` (`local_protected`) is implemented and tested, yet unused by any export controller. |

---

## 2. Critical Subscription & Billing Security Findings

| ID | Severity | Finding | Exact File & Line | Impact |
| --- | :---: | --- | --- | --- |
| **BILL-01** | **Critical** | Free self-activation & cross-user subscription overwrite | `SubscriptionAPIController.php:167-181`, `SubscriptionRepository.php:69-146` | `POST /api/subscription` passes `$request->all()` into `createSubscription()`. Client can send `status=1`, `payment_type=3`, and arbitrary `user_id` to self-activate any paid plan for free or hijack another user's subscription. |
| **BILL-02** | **Critical** | Payment gateway amount tampering, replay & missing status verification | `StripePaymentController.php:28-131`, `PaypalPaymentController.php:28-151`, `RazorpayPaymentController.php:30-142`, `PaystackPaymentController.php:28-136` | All 4 `generateSession` endpoints trust client-supplied `amount` (`$0.01` buys any plan); callbacks have no `transaction_id` idempotency/replay check; Stripe never checks `payment_status === 'paid'`; Razorpay checks `razorpay_key` instead of `razorpay_secret` and never checks `captured`; PayPal hardcodes `usd`. |
| **BILL-03** | **Critical** | `CheckSubscription` allows almost all `GET` endpoints after expiry | `app/Http/Middleware/CheckSubscription.php:17-28` | Expired/unpaid tenants can read all sales, reports, customers, products, and exports indefinitely. |
| **BILL-04** | **High** | Plan feature flags are UI-only | `UserAPIController.php:267-291`, `PermissionRepository.php:50-76`, `AuthController.php:101` | `pos_management`, `reports`, `emails_support`, `sms_support`, `adjustments`, `roles_permission` are never enforced on backend routes; sub-user filtering queries `$user->id` instead of store owner; `inventory_management` is a no-op. |
| **BILL-05** | **High** | `Sadmin\SubscriptionAPIController::updateStatus` unlimited-plan & `=` bug | `app/Http/Controllers/Sadmin/SubscriptionAPIController.php:100-111` | Uses assignment `=` instead of `==` (`:105`), ignores `store_limit_override`, and treats `no_of_stores = -1` (unlimited) as `< activeCount`, disabling an active store. |

---

## 3. File Upload, Secrets, RBAC & Auth Findings

| ID | Severity | Finding | Exact File & Line | Impact |
| --- | :---: | --- | --- | --- |
| **UPL-01** | **Critical** | Unvalidated arbitrary file uploads in Settings & Subscriptions | `SettingAPIController.php:48,164,192`, `SettingRepository.php:63,182,236`, `SubscriptionAPIController.php:167-177`, `SubscriptionRepository.php:76,176-178` | Zero MIME/extension/size validation on `store_logo`, `click_audio`, `image1..5`, and subscription `attachment` — written directly into web-accessible `public/uploads/`. |
| **UPL-02** | **High** | Stored XSS via `svg` + no max size (`145 MB`) on media uploads | `Brand.php:64`, `ProductCategory.php:62`, `Product.php:155`, `CreateMainProductRequest.php:44`, `UpdateMainProductRequest.php:51`, `User.php:106`, Sadmin CMS controllers | `svg` allowed in `mimes` (XSS when served from `public/uploads/`); no `max:` rule on product/brand/category/user uploads. |
| **UPL-03** | **High** | Unvalidated Excel/CSV imports | `ProductAPIController.php:168-173`, `CustomerAPIController.php:287-292`, `SupplierAPIController.php:87-92` | Zero file validation before `Excel::import()`. |
| **AUTH-01** | **High** | `GET /api/settings` unprotected & leaks tenant secrets | `routes/api.php:308`, `SettingAPIController.php:32-46`, `AdminRepository.php:407-417` | Outside `permission:manage_setting`; returns `stripe_secret`, `twillo_token`, `smtp_password` to any authenticated user (e.g., Cashier). |
| **AUTH-02** | **High** | Sadmin `getPaymentSettings()` returns live secrets & `DotenvEditor` newline injection | `SadminSettingAPIController.php:88-117,159-176`, `DotenvEditor.php:382-404` | Returns raw gateway secrets; writes unescaped strings into `.env`. |
| **AUTH-03** | **High** | Missing permission middleware on `base-units` & `import-suppliers` | `routes/api.php:147,216` | Any authenticated tenant user can mutate base units or import suppliers. |
| **AUTH-04** | **High** | Bearer token in `localStorage` + non-`HttpOnly` JS cookie | `resources/pos/src/store/action/authAction.js:25,57` | Any XSS immediately exfiltrates the Sanctum bearer token. |
| **AUTH-05** | **High** | Unescaped HTML rendering (`dangerouslySetInnerHTML`, `{!! !!}`) | `ComparePlan.jsx:563-567`, `resources/views/web/*.blade.php`, `resources/views/emails/mail-sender.blade.php:13` | Stored XSS / HTML injection vectors if CMS or tenant mail template contains malicious HTML. |
| **AUTH-06** | **Medium** | `Handler.php` returns HTTP 422 + raw exception messages; weak `/login` throttling; email enumeration | `app/Exceptions/Handler.php:90-95`, `routes/api.php:407,420`, `AuthController.php:355` | Information disclosure on unhandled exceptions; 150 req/min on `/login`; password reset confirms email existence. |

---

## 4. What Is Properly Hardened (Verified Passing)
- **Profile Image Upload (`b4cea99`):** Strict `jpg/jpeg/png/webp` MIME + `2 MB` max + UUID filename + safe upload-before-delete (`ProfileImageUploadTest` 4/4).
- **Demo Quick Login & Local Quick Login:** Strictly gated, blocks Super Admin, ignores request parameters (`DemoStoreAdminQuickLoginTest` 3/3, `SecurityAndPosAuditTest`).
- **Role Escalation & Last Super Admin Protection:** Enforced by `UserAuthorizationService` (`UserManagementSecurityTest` 8/8, `FinalSecurityHardeningTest` 5/5).
- **Store Creation/Activation Limits:** Enforced server-side by `StoreLimitService` (`StoreLimitManagementTest` 3/3).
- **`SecureFileController`:** Auth, RBAC, tenant prefix, and anti-traversal verified (`SecurityAndPosAuditTest`) — ready to be wired into PDF/Excel exports.
