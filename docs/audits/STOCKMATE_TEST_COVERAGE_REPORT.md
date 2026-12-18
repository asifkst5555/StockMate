# StockMate — Automated & Manual Test Coverage Report (Phase 16)

## 1. Current Automated Test Suite Execution

Executed `docker exec digital_inventory_pos_app php artisan test` on 2026-11-24:

- **Total:** **46 passed**, **0 failed** (`1.84s`)

| Test Suite | Passed | Failed | Scope Covered |
| --- | :---: | :---: | --- |
| `Tests\Unit\ExampleTest` | 1 | 0 | Placeholder (`assertTrue(true)`) |
| `Tests\Feature\ExampleTest` | 1 | 0 | Basic `/` HTTP 200 smoke test |
| `Tests\Feature\DemoStoreAdminQuickLoginTest` | 3 | 0 | Demo quick login toggle, Store Admin enforcement, Super Admin rejection |
| `Tests\Feature\FinalSecurityHardeningTest` | 5 | 0 | Deactivation token revocation, role self-escalation, atomic admin update, store status POST + ownership, store creation limit |
| `Tests\Feature\FreshMartPostQaRemediationTest` | 4 | 0 | Cross-tenant transfer rejection, expense RBAC, stock movement logs on create, MainProduct base unit name |
| `Tests\Feature\ProfileImageUploadTest` | 4 | 0 | Profile JPG upload, PNG replacement & cleanup, SVG/>2MB rejection preserving old image, missing-file `""` fallback, 401 auth |
| `Tests\Feature\SecurityAndPosAuditTest` | 17 | 0 | Upgrade route guard, cache-clear auth, token validation, login/logout, store switch/delete isolation, RBAC, purchase received vs pending, POS split payment & negative stock, stock transfer, stock valuation, sale/purchase returns, `SecureFileController`, quick-login prod guard, landing contact, USD/BDT |
| `Tests\Feature\StoreLimitManagementTest` | 3 | 0 | Plan limit 1 & 3, Super Admin override (5 / unlimited / removal), unauthorized limit manipulation |
| `Tests\Feature\UserManagementSecurityTest` | 8 | 0 | Super Admin/Store Admin user creation, role ceilings, read-only staff, public registration hardening, cross-tenant user isolation, last Super Admin protection |

---

## 2. Critical Untested Modules & Blind Spots

Despite `46/46` passing tests, **0 automated tests** exist for:
1. **Barcode generation, format validation (`CODE128`/`CODE39`/`EAN8`/`UPC`/`EAN13`), storage existence, and POS barcode lookup.**
2. **Subscription creation (`POST /api/subscription`), manual approval (`updateStatus`), unlimited plans (`-1`), and all 4 payment gateways (`Stripe`, `PayPal`, `Razorpay`, `Paystack`).**
3. **`CheckSubscription` expiry enforcement across `GET` and write endpoints, and plan feature flags.**
4. **`CustomSearchFilter` tenant isolation (`filter[search]` & `filter[search_fields]`).**
5. **Child-item & media IDORs (`SalesPayment`, `*Item` updates, `products-image-delete/{mediaId}`).**
6. **Edit & Delete stock consistency on Sales, Purchases, Adjustments, Transfers, and Returns.**
7. **POS Register open/close math & multi-tenant Cash PaymentMethod IDs.**
8. **Profit & Loss report, Today Overall Sales report, Customer/Supplier balances, and Excel/PDF exports.**
9. **File upload validation on Settings, POS Settings, Dual Screen, Subscription Attachments, and Excel Imports.**
10. **Frontend unit/integration/E2E tests (0 Jest / React Testing Library / Playwright tests exist in `package.json`).**

---

## 3. Proposed Regression Test Matrix (Required Before Production Ready)

| Priority | Test Suite to Add | Critical Assertions |
| :---: | --- | --- |
| **P0** | `CustomSearchFilterIsolationTest` | `filter[search]` and `filter[search_fields]` on `users`, `roles`, `products` never leak cross-tenant or Super Admin records |
| **P0** | `CrossTenantChildIdorTest` | Tenant B cannot delete/update Tenant A's `SalesPayment`, `*Item` rows, or `Media` IDs, nor reference foreign FKs |
| **P0** | `SubscriptionAndPaymentSecurityTest` | Blocks `status=1` self-activation, ignores client `user_id` & `amount`, rejects replayed `transaction_id`, blocks expired `GET` requests, approves `-1` unlimited plan without disabling stores |
| **P0** | `FileUploadHardeningTest` | Rejects `.php`, `.svg`, `.html`, and `>2MB` uploads on `settings`, `pos-settings`, `dual-screen`, `subscription`, `products`, `brands`, `categories`, and `imports` |
| **P0** | `BarcodeGenerationAndLookupTest` | Validates all 5 symbologies, verifies PNG creation on `MEDIA_DISK` + HTTP 200 URL, preserves `product_code` on edit, tests `/api/products/by-barcode` exact match & warehouse/tenant isolation |
| **P1** | `InventoryEditDeleteConsistencyTest` | Verifies `lockForUpdate()`, `recordStockMovement()`, status transitions, and negative-stock rejection on edit/delete for Sales, Purchases, Adjustments, Transfers, and Returns |
| **P1** | `PosRegisterAndFinancialReportTest` | Verifies single open register, Tenant 2+ dynamic Cash ID, P&L `net_profit` + branch filter + return COGS date, Customer/Supplier balances |
| **P1** | `EndpointContractTest` | Verifies `PUT /stores/{id}`, `PUT /payment-methods/{id}`, `GET /main-products?warehouse_id=`, `DELETE /suppliers/{in_use}` (`422`), `GET /settings` RBAC & secret masking |
| **P2** | Frontend E2E (Playwright / Cypress) | POS checkout validation + double-click guard, Print Barcode single/bulk/custom/print-preview, store switching state reset, profile avatar upload |

---

## 4. Software Output vs. Physical Hardware Verification
- **Software verification (automated + browser):** Verifies PNG/SVG generation, HTTP 200 responses, exact barcode payload encoding, `@page` CSS rules, Chrome print preview layout, and JS scanner `Enter` handling.
- **Physical hardware verification (`NOT VERIFIED`):** Actual thermal label printers (e.g., 2×1in Xprinter/Zebra), A4 sticker-sheet registration, and physical USB/Bluetooth barcode scanner scanning of printed labels must be verified manually with physical hardware after software fixes.
