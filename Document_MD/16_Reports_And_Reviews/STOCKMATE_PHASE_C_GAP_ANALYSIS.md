# STOCKMATE — PHASE C COMPREHENSIVE GAP ANALYSIS

**Project:** StockMate — Laravel 10 + React 17 Multi-Tenant SaaS POS & Inventory Management System (`/Users/macminim4/Projects/digital-inventory-with-pos`)  
**Audit Date:** `2026-11-24`  
**Audit Mode:** **STRICTLY READ-ONLY ANALYSIS** (Zero source, test, migration, `.env`, or database modifications)  
**Scope:** End-to-end audit of POS & Checkout (A), Inventory Management (B), Purchasing & Suppliers (C), Sales & Customers (D), Financial Management (E), SaaS & Business Operations (F), and Frontend & UX (G)

---

## 1. Executive Summary

Following the completion of **Phase A1/A2** (tenant search & child IDOR hardening), **Phase A3–A3.8** (payment gateway security — formally frozen), **P0 Security Remediation** (upload/SVG XSS, private exports, `TenantExists`, store switching, suspended sub-users), and **Phase B** (barcode generation, 964/964 backfill, printing & POS scanner), StockMate's core security perimeter and barcode pipeline are significantly stronger.

However, this deep source-code audit across Areas **A through G** identified **55 evaluated capabilities** revealing **critical P0/P1 transactional, accounting, inventory, RBAC, and frontend-contract defects** that must be resolved before production launch:

- **Critical New Security / RBAC / Tenant Leaks (P0):**
  1. `ReportAPIController::getTodaySalesOverallReport()` (`app/Http/Controllers/API/ReportAPIController.php:273-292`) queries `SalesPayment` (which has no `tenant_id` / `BelongsToTenant`) **without `whereHas('sale')`**, leaking **cross-tenant aggregated payment totals** across the entire SaaS database.
  2. `routes/api.php:224-269, 316-341` wraps full `Route::resource(...)` (including `POST`, `PUT`, `DELETE`) for `sales`, `sales-payments`, `quotations`, `sales-return`, `purchases`, and `purchases-return` inside `permission:...|manage_reports`, granting **read-only report users full write/delete access**.
  3. `PlanFeature` flags (`pos_management`, `reports`, `adjustments`, etc.) are **UI-only** (`CheckSubscription` never enforces them; sub-users bypass even UI filtering).
  4. `SaleRepository::calculationSaleItems()` (`app/Repositories/SaleRepository.php:241`) trusts **client-supplied `product_price`** without validating against `products.product_price`.
- **Critical Inventory & Financial Integrity Defects (P0):**
  1. **Over-return / infinite stock inflation:** Cumulative returned-quantity checks in `SaleReturnRepository.php:273-292, 453-467` are **commented out**, and `PurchaseReturnRepository.php:98-102` never validates returned qty against purchased qty.
  2. **Broken PO receiving & status-blind stock mutations:** Transitioning a Purchase from `ORDERED`/`PENDING` to `RECEIVED` never adds stock, while editing/deleting `ORDERED`/`PENDING` purchases mutates `ManageStock`; deleting a `Supplier` in use proceeds because `return` is missing (`SupplierAPIController.php:79-82`).
  3. **Phantom stock & negative stock bypasses:** `TransferRepository` ignores `PENDING`/`SENT` status and reverses destination stock via `manageStock()` which silently clamps `< 0` to `0` (`app/helpers.php:178-180`), fabricating stock on reversal; `AdjustmentRepository` update/delete allows negative stock and `AdjustmentAPIController::destroy()` / `TransferAPIController::destroy()` catch unqualified `Exception` (skipping `DB::rollBack()`).
  4. **POS double-submit, premature cart/hold clearing & broken PDF downloads:** `CashPaymentModel.js` lacks double-submit locking and backend idempotency; `PosMainPage.js:608-641` clears order discounts/taxes/payment state synchronously before checkout resolves; `salePdfAction.js:12` and all customer/return PDF actions call `window.open('/api/private-files/...')` without the Sanctum Bearer token (returning `401 Unauthenticated` after P0-B private exports).
  5. **Broken P&L and Cash Register accounting:** P&L never deducts expenses for Net Profit, uses mutable `product_cost`, includes sales tax in revenue, and mismatches return COGS dates; `POSRegisterAPIController` overwrites `today_sales_payment_amount`, hardcodes `Sale::CASH`, allows duplicate open registers, and is not enforced at POS checkout.

---

## 2. Audit Methodology & Prior Reports Reviewed

### Prior Reports Reviewed
All required prior reports were present and inspected:
- [STOCKMATE_PHASE_B_FINAL_CLOSURE_REPORT.md](file:///Users/macminim4/Projects/digital-inventory-with-pos/STOCKMATE_PHASE_B_FINAL_CLOSURE_REPORT.md)
- [STOCKMATE_PHASE_B_FINAL_FIX_VERIFICATION_REPORT.md](file:///Users/macminim4/Projects/digital-inventory-with-pos/STOCKMATE_PHASE_B_FINAL_FIX_VERIFICATION_REPORT.md)
- [STOCKMATE_PHASE_B_ALTERNATIVE_VERIFICATION_REPORT.md](file:///Users/macminim4/Projects/digital-inventory-with-pos/STOCKMATE_PHASE_B_ALTERNATIVE_VERIFICATION_REPORT.md)
- [STOCKMATE_PHASE_B_LOCAL_BACKFILL_EXECUTION_REPORT.md](file:///Users/macminim4/Projects/digital-inventory-with-pos/STOCKMATE_PHASE_B_LOCAL_BACKFILL_EXECUTION_REPORT.md)
- [STOCKMATE_P0_SECURITY_REMEDIATION_REPORT.md](file:///Users/macminim4/Projects/digital-inventory-with-pos/STOCKMATE_P0_SECURITY_REMEDIATION_REPORT.md)
- [STOCKMATE_PAYMENT_DEVELOPMENT_FINAL_CLOSURE_REPORT.md](file:///Users/macminim4/Projects/digital-inventory-with-pos/STOCKMATE_PAYMENT_DEVELOPMENT_FINAL_CLOSURE_REPORT.md) (summarizing A3–A3.8)
- `STOCKMATE_FINAL_SECURITY_HARDENING_CHANGELOG.md`, `STOCKMATE_TENANT_ISOLATION_REGRESSION_REPORT.md`, and `stockmate_system_audit/` (`STOCKMATE_MISSING_FEATURES_AND_GAPS.md`, `STOCKMATE_RECOMMENDED_FIX_ROADMAP.md`, `STOCKMATE_COMPLETE_SYSTEM_AUDIT.md`)

*(No required reports were unavailable.)*

### Source-Code Verification Methodology
- Direct read-only inspection of controllers, repositories, FormRequests, models, middleware, helpers, routes (`routes/api.php`), migrations, React components, Redux actions, and test suites (`tests/Feature/`, `resources/pos/src/__tests__/`).
- Every finding below is verified directly against current live source code with exact `file:line` citations.
- No live browser UI tests or physical hardware tests were executed during this read-only audit.

---

## 3. Overall Feature Status Counts (55 Audited Capabilities)

| Status | Count | Percentage |
|---|---:|---:|
| **PASS** | 4 | 7.3% |
| **PARTIAL** | 18 | 32.7% |
| **FAIL** | 17 | 30.9% |
| **MISSING** | 9 | 16.4% |
| **UI ONLY** | 4 | 7.3% |
| **BACKEND ONLY** | 2 | 3.6% |
| **NOT VERIFIED** | 1 | 1.8% |
| **Total** | **55** | **100%** |

---

## 4. Detailed Feature-by-Feature Findings (Areas A–G)

### Area A — POS & Checkout
1. **A.1 Cart Management & Quantity Changes (`PARTIAL`, `P1`):**
   - `ProductCartList.js:57,71` and `Product.js:156` mutate `item.quantity++ + 1` / `item.quantity-- - 1` directly in React state. `ProductCartList.js:25-27` checks stock only against paginated `posAllProducts` (bypassed for products loaded via search/hold).
2. **A.2 Discounts, Taxes, Shipping & Pricing (`FAIL`, `P0`):**
   - `SaleRepository.php:241` trusts client-supplied `$saleItem['product_price']` without loading `products.product_price` or verifying price-override permission.
   - `SaleRepository.php:297-301` lacks a `>= 0` guard on order-level `discount` (negative discount inflates totals) and trusts client `$input['discount']` without recalculating from `discount_type`.
3. **A.3 Checkout Validation, Transactions & Stock Locking (`PARTIAL`, `P1`):**
   - `SaleRepository::storeSale()` properly uses `DB::beginTransaction()` (`:75`), `lockForUpdate()` (`:122-125`), negative stock check (`:127`), and `recordStockMovement()` (`:134-144`).
   - **Gaps:** `SaleRepository::updateSale()` (`:407,428,471`) and `SaleAPIController::destroy()` (`:178`) omit `lockForUpdate()` and `recordStockMovement()`. `SaleRepository.php:320-325` sums `$paymentDetails` into `paid_amount` *before* filtering out negative amounts or invalid `payment_type` IDs.
4. **A.4 Double-Submit Prevention & Idempotency (`FAIL`, `P0`):**
   - `CashPaymentModel.js:560-565` has no `disabled`/`isSubmitting` state on Submit / Submit & Print; `posCashPaymentAction.js:57-64` never dispatches `setLoading(false)` in `.catch()`.
   - Backend `SaleAPIController::store()` (`:103-128`) has zero idempotency key or duplicate-submit protection.
5. **A.5 Cart Clearing Timing (`FAIL`, `P0`):**
   - `PosMainPage.js:608-641` synchronously closes the modal and resets discounts, taxes, shipping, notes, and split-payment details *before* `posCashPaymentAction` resolves.
   - `PaymentButton.js:191-200` clears the entire cart (`setUpdateProducts([])`) optimistically *before* `addHoldList` succeeds.
6. **A.6 POS Payment Workflows (`PARTIAL`, `P1`):**
   - Dynamic `PaymentMethod` & split payments work, but `CashPaymentModel.js:128` destructures `{ paymentErrors }` from an array (`undefined`), rendering modal validation dead; `SaleRepository.php:331` overwrites `received_amount` with `grand_total` (losing cash-tendered / change-given audit); `PrintData.js:454,552` only prints one payment method on split-payment receipts.
7. **A.7 Held / Suspended Sales (`PARTIAL`, `P2`):**
   - CRUD & auto-cleanup on sale completion work (`HoldAPIController.php:27-104`, `SaleAPIController.php:120-125`), but holds do not reserve stock, have no `expires_at` cleanup, clear cart optimistically on hold failure (`PaymentButton.js:191-200`), and silently overwrite existing holds sharing `reference_code` (`HoldRepository.php:71`).
8. **A.8 Invoice / Receipt Generation & Printing (`PARTIAL`, `P1`):**
   - HTML/thermal receipt preview via `react-to-print` exists (`PaymentSlipModal.js`, `PrintData.js`), and backend PDFs are tenant-isolated (`ProtectedExportService`), **but** `salePdfAction.js:12` calls `window.open('/api/private-files/...')` without the Sanctum Bearer token (`401 Unauthenticated`).
9. **A.9 POS Refund & Cancellation Workflows (`MISSING`, `P0`):**
   - `RecentSaleModal.js:26` only links to `/app/user/sales/edit/:id`. No `VOID`/`CANCELLED` status exists on `Sale` (`Sale.php:178-182`), and no POS void/refund modal exists.

### Area B — Inventory Management
10. **B.1 Product & Variation Stock Tracking (`PARTIAL`, `P1`):**
    - `Product::stock()` (`app/Models/Product.php:319-322`) is an unconstrained `HasOne`, returning an arbitrary warehouse's stock when a SKU exists in multiple warehouses.
    - `MainProductAPIController::index()` (`:58-67`) calls `whereHas('stock', ...)` / `with(['stock' => ...])`, but `MainProduct` defines **no `stock()` relation** (`MainProduct.php:122-134`), throwing `RelationNotFoundException` when `warehouse_id` is passed.
11. **B.2 Warehouse-Level Stock Isolation (`PARTIAL`, `P1`):**
    - `manage_stocks(warehouse_id, product_id)` unique index works, but `Product::warehouse($id)` (`Product.php:382-392`) violates MySQL `ONLY_FULL_GROUP_BY`, and `WarehouseAPIController::warehouseDetails($id)` (`:55-66`) omits `Warehouse::findOrFail($id)` ownership verification.
12. **B.3 Stock Adjustments (`FAIL`, `P0`):**
    - `AdjustmentRepository::updateAdjustmentItems()` (`:225-226, 260-261`) and `AdjustmentAPIController::destroy()` (`:91-99`) allow **negative stock**, omit `lockForUpdate()` and `recordStockMovement()`, and `updateAdjustment()` updates `warehouse_id` (`:166`) *before* reversing old items (`:187`).
    - `AdjustmentAPIController::destroy()` catches unqualified `Exception` (`:107`, not imported), skipping `DB::rollBack()`. `AdjustmentForm.js:133` sends `note` which is dropped by `Adjustment::$fillable`.
13. **B.4 Stock Transfers (`FAIL`, `P0`):**
    - `Transfer` status (`COMPLETED=1`, `SENT=2`, `PENDING=3`, `Transfer.php:81-85`) has **zero effect on stock** — stock moves immediately even for `PENDING`/`SENT`.
    - Update/delete reversals (`TransferRepository.php:299-311, 370-382`, `TransferAPIController.php:104-116`) call `manageStock()` which silently clamps `< 0` to `0` (`app/helpers.php:178-180`), **fabricating phantom inventory** if destination stock was already sold.
    - `TransferAPIController::destroy()` catches unqualified `Exception` (`:123`, not imported), skipping `DB::rollBack()`.
14. **B.5 Damaged & Expired Stock Handling (`MISSING`, `P1`):**
    - `products.expiry_date` column exists, but there are zero expiry alert queries/UI, zero POS checkout blocks for expired items, zero batch/lot tracking, and zero damaged-stock write-off reason codes.
15. **B.6 Low-Stock & Out-of-Stock Alerts (`PARTIAL`, `P2`):**
    - `ManageStock::boot()` (`:79-91`) leaves `manage_stocks.alert` stale when `products.stock_alert` is edited; `0 <= null` triggers false positives; products without a `manage_stocks` row never appear; `ReportAPIController::stockAlerts()` (`:244-250`) has N+1 queries and unguarded `$product->product_unit`.
16. **B.7 Stock Movement Ledger & Valuation (`BACKEND ONLY`, `P1`):**
    - `GET /api/stock-movements` and `GET /api/stock-valuation` (`routes/api.php:376-377`, `ManageStockAPIController.php:53-95`) have **zero frontend UI**.
    - Backend logging is incomplete (missing in `PurchaseReturnRepository`, `PurchaseRepository` update/delete, `Adjustment` update/delete, `Sale` update/delete, `Transfer` update line 278), and `manageStock()` clamping creates `quantity_before + quantity_change != quantity_after` mismatches (`app/helpers.php:178-196`).
17. **B.8 Opening Stock & Physical Stocktake (`PARTIAL` / `MISSING`, `P2`):**
    - Opening stock only works via auto-generated Purchase during product create/import (`ProductRepository.php:90-173`, bug at `:171` ignores `purchase_status`). Physical stocktake / cycle count is completely **MISSING**.
18. **B.9 Negative Stock Prevention (`FAIL`, `P0`):**
    - Enforced on create for Sales/Adjustments/Transfers, but bypassed on Adjustment update/delete, Purchase `updateItem()` (`PurchaseRepository.php:364-371`), and silently clamped to `0` in `manageStock()` (`app/helpers.php:178-180`).
19. **B.10 Multi-Tenant Inventory Isolation (`PARTIAL`, `P1`):**
    - `CreateTransferRequest.php:23-44` and `UpdateTransferRequest.php:23-44` scope warehouse IDs by `tenant_id` but **omit tenant scoping on `transfer_items.*.product_id`**.

### Area C — Purchasing & Suppliers
20. **C.1 Supplier Management (`FAIL`, `P0`):**
    - `SupplierAPIController::destroy()` (`:79-82`) omits `return` on `$this->sendError(...)` when `$useSupplier` is true, **deleting suppliers with active purchases**; also omits `PurchaseReturn` from reference check.
    - `routes/api.php:221` places `POST /api/import-suppliers` **outside** `permission:manage_suppliers`.
21. **C.2 Purchase Creation & Editing (`FAIL`, `P0`):**
    - `PurchaseRepository::updatePurchase()` and `updateItem()` (`:264, 363-372`) ignore purchase `status`, mutating stock on `PENDING`/`ORDERED` POs.
    - Item-removal stock guard (`PurchaseRepository.php:277-285`) attaches its `else` throw to the outer `if` instead of the quantity check, silently skipping stock deduction while deleting the `PurchaseItem`.
    - `storePurchaseItems()` (`:185`) lacks a `>= 0` discount guard.
    - `routes/api.php:316-323` allows `manage_reports` users full CRUD/DELETE on purchases.
22. **C.3 Purchase Receiving Workflow (`FAIL`, `P0`):**
    - Transitioning a PO from `ORDERED`/`PENDING` to `RECEIVED` in `PurchaseRepository::updatePurchase()` (`:211-347`) **never increments inventory**.
23. **C.4 Partial PO Receiving (`MISSING`, `P2`):**
    - No `received_quantity` column on `purchase_items` and no goods-receipt table/workflow.
24. **C.5 Purchase Payments (`MISSING` Ledger / `PARTIAL` Scalars, `P1`):**
    - No `purchase_payments` table, model, or API exists; only scalar columns on `purchases` (`PurchaseForm.js:228` sends `paid_amount: ''` and overwrites `partial_amount`).
25. **C.6 Supplier Outstanding Balances / AP Ledger (`MISSING`, `P1`):**
    - `ReportAPIController::getSupplierReport()` (`:351-361`) and `getSupplierInfo()` (`:433-445`) return only purchase and return totals — no paid amount, due/AP balance, or aging.
26. **C.7 Purchase Returns (`FAIL`, `P0`):**
    - `PurchaseReturnRepository.php:98-102, 263-269` performs **no over-return quantity check** (only checks `exists()`), omits `lockForUpdate()` and `recordStockMovement()`, and `updateItem()` (`:333-354`) creates a `0`-quantity stock row on null `$product` and dereferences null `$product` on increase.
    - `routes/api.php:330-341` allows `manage_reports` users full CRUD/DELETE on purchase returns.
27. **C.8 Supplier Payment History & Reports (`PARTIAL`, `P2`):**
    - Summary/purchase/return tabs exist, but no supplier payment history endpoint or tab.
28. **C.9 Purchase Stock Updates & Delete Safety (`FAIL`, `P0`):**
    - `PurchaseAPIController::destroy()` (`:121-150`) does not check `$purchase->status === Purchase::RECEIVED` (deleting an `ORDERED`/`PENDING` PO wrongly deducts stock), omits `lockForUpdate()`, null guard, and `recordStockMovement()`.

### Area D — Sales & Customer Management
29. **D.1 Customer Management (`PARTIAL`, `P2`):**
    - `CustomerAPIController::destroy()` (`:82-90`) deletes customers without checking existing `sales`, `quotations`, or `salesReturns`. `Customer.php:74` enforces `numeric` phone (rejecting `+`, `-`, spaces).
30. **D.2 Sales History & Edit/Delete Safety (`PARTIAL`, `P0`):**
    - `SaleAPIController::destroy()` (`:172-191`) deletes sales without checking `payments` or `SaleReturn` records (double-restoring stock if a return already existed) and lacks a null guard on `$sale`. `SaleAPIController::index()` (`:52-69`) ANDs sequential `whereHas` search clauses instead of ORing.
31. **D.3 Sales Returns & Over-Return Prevention (`FAIL`, `P0`):**
    - Cumulative returned-quantity checks are **commented out** (`SaleReturnRepository.php:273-292, 453-467`), allowing infinite repeat returns and stock inflation; no `quantity > 0` check; mail/SMS runs inside DB transaction (`:165-227`); `SaleReturnAPIController::destroy()` (`:142-152`) silently skips stock deduction when stock `< returned qty`.
32. **D.4 Partial & Full Refunds (`MISSING`, `P0`):**
    - No refund payment table/workflow; `SaleReturnForm.js:267-269` hardcodes `paid_amount: 0`; `SaleReturnAPIController::markAsPaid()` (`:224-240`) only sets `status => 1` (`RECEIVED`); creating a return never updates the original `Sale`'s due/payment status.
33. **D.5 Customer Outstanding Balances & Credit Limits (`PARTIAL` / `MISSING`, `P1`):**
    - `credit_limit` is completely **MISSING**; computed customer due (`ReportAPIController.php:540-591`, `CustomerAPIController.php:141-151`) **ignores `SaleReturn` credits**.
34. **D.6 Customer Payment Collection (`FAIL`, `P0`):**
    - `SalesPayment::$rules` (`:74-77`) lacks `gt:0` and overpayment ceiling; `SalesPaymentAPIController::updateSalePayment()` (`:55-69`) has **zero validation**; `deletePayment()` (`:89`) wrongly downgrades `PAID` to `PARTIAL_PAID` even if remaining payments cover `grand_total`; `SalesPaymentRepository.php:80-85` has duplicate `'payment_type'` key and never syncs `received_amount`.
35. **D.7 Sales Invoice / Receipt PDF Download (`FAIL` UX / `PASS` Security, `P0`):**
    - Private export storage & `SecureFileController` are secure (`PASS`), **but** `salePdfAction.js:12`, `downloadSaleReturnPdfAction.js:12`, and `customerReportAction.js:102-170` call `window.open('/api/private-files/...')` without Bearer auth (`401`).
36. **D.8 Customer Ledger & Statement Export (`PARTIAL`, `P2`):**
    - Split across 4 tabs with no unified running-balance ledger; all 5 customer PDF exports fail via `window.open` (`401`).

### Area E — Financial Management
37. **E.1 Other Income Tracking (`MISSING`, `P2`) & Expense Tracking (`PARTIAL`, `P1`):**
    - No Other Income module. Expense CRUD works and P0-C already tenant-scoped `warehouse_id` & `expense_category_id` on `CreateExpenseRequest.php:26-29` / `UpdateExpenseRequest`, **but** `user_id` is mass-assignable/spoofable (`Expense.php:61`, `ExpenseAPIController.php:63`) and there is no payment method or receipt attachment.
38. **E.2 Expense Categories (`PASS`, `P3`):**
    - Tenant-scoped CRUD with deletion protection (`ExpenseCategoryAPIController.php:29-79`).
39. **E.3 Cash Register & Reconciliation (`FAIL`, `P1`):**
    - No backend enforcement on POS checkout; `POSRegisterAPIController::entry()` (`:29-37`) allows duplicate open registers; `getRegisterData()` (`:192-201`) overwrites `today_sales_payment_amount` with `sales - returns` (ignoring unpaid/partial sales) and hardcodes `Sale::CASH` (`1`) on `refunded_cash`; only counts returns for sales created in the current shift; no expected-vs-counted variance or cash-in/cash-out movements.
40. **E.4 Payment Method Summaries (`PARTIAL`, `P1`):**
    - `ReportAPIController::getTodaySalesOverallReport()` (`:273-288`) hardcodes 4 `SalesPayment` constants instead of dynamic `PaymentMethod` records; no date-range Payment Method Summary report.
41. **E.5 Daily, Weekly & Monthly Reports (`PARTIAL`, `P2`):**
    - `DashboardAPIController::getTopCustomer()` (`:170-175`) and `ReportAPIController::getBestCustomersReport()` (`:449-454`) filter `whereMonth` **without `whereYear`**, mixing multiple years.
42. **E.6 Profit & Loss Calculation (`FAIL`, `P1`):**
    - `ReportAPIController.php:472-533` never subtracts expenses (no Net Profit), uses mutable current `product_cost` instead of historical COGS snapshot/WAC/FIFO, includes tax & shipping in revenue, mismatches return COGS date window (`sales.date` vs `sales_return.date`), and assumes purchase returns are cash received.
43. **E.7 AP & AR Aging (`MISSING`, `P2`):**
    - No AP tracking and no 30/60/90+ day aging buckets for AR or AP.
44. **E.8 Financial Report Tenant Isolation (`FAIL`, `P0`):**
    - **`SalesPayment` cross-tenant leak:** `ReportAPIController::getTodaySalesOverallReport()` (`:273-292`) sums `SalesPayment` **without `whereHas('sale')`** (and `SalesPayment` has no `BelongsToTenant`), leaking global cross-tenant payment totals to every tenant!

### Area F — SaaS & Business Operations
45. **F.1 Subscription Plan Limits (`PASS` Store Limit / `FAIL` Feature Flags / `MISSING` Product-User-Warehouse Quotas, `P0`):**
    - `no_of_stores` enforced via `StoreLimitService` (`PASS`).
    - `PlanFeature` flags are **UI-only** (`CheckSubscription.php:30-74` never enforces them), sub-users bypass UI filtering (`UserAPIController.php:267`, `PermissionRepository.php:50`), and `inventory_management` is a dead no-op (`:282-284`).
    - No plan quotas for `max_products`, `max_warehouses`, or `max_users` (`Plan.php:16-24`).
46. **F.2 Store & Warehouse Restrictions (`PASS` Store / `PARTIAL` Warehouse, `P2`):**
    - Store restrictions hardened; no per-user warehouse scoping or plan warehouse limit.
47. **F.3 Roles, Permissions & Route Authorization (`FAIL`, `P0`):**
    - `manage_reports` grants full CRUD/DELETE on `sales`, `sales-payments`, `quotations`, `sales-return`, `purchases`, and `purchases-return` (`routes/api.php:224-269, 316-341`).
    - `base-units` (`routes/api.php:151`) and `import-suppliers` (`routes/api.php:221`) have **no permission middleware**.
    - `SettingAPIController::clearCache()` (`:93-98`) runs global `Artisan::call('cache:clear')` from any tenant admin.
48. **F.4 Suspended User & Disabled Store Restrictions (`PASS`, `P2`):**
    - Hardened in P0-D/P0-E (`EnsureUserIsActive.php:36-97`, `StoreAPIController.php:156-164`); minor null-safety risk in `UserAPIController::config()` (`:234-235, 247`) if a sub-user's store record is missing.
49. **F.5 Multi-Store Switching (`PASS`, `P3`):**
    - Works cleanly via `StoreAPIController::changeStore()` (`:150-173`) and `MultiTenantMiddleware`.
50. **F.6 Operational Activity Log (`MISSING`, `P1`) & Notifications (`UI ONLY`, `P2`):**
    - No general operational audit log for sales/refunds/price/settings changes; Header notification bell (`Header.js:187-230`) is static hardcoded links with a permanent red dot.
51. **F.7 Business Settings (`PARTIAL`, `P2`):**
    - `TaxesAPIController::destroy()` (`:85-88`) returns `sendSuccess()` inside `catch`; `SettingRepository::updateSettings()` (`:71-102`) drops `default_language`.

### Area G — Frontend & UX
52. **G.1 Dashboard & Core Screens (`UI ONLY` Promo Banner / `PARTIAL` Screens, `P1`):**
    - `Dashboard.js:23` unconditionally renders `<FreshMartPromoBanners />` (`FreshMartPromoBanners.jsx:56-137`) with hardcoded `"NorthStar Market • NYC"` demo branding for **all** tenants.
    - `RegisterReport.js:125` reads `last_namez` (typo -> blank last names); `TodaySalePurchaseCount.js:177` renders `"John null"` when `last_name` is null.
53. **G.2 Loading, Empty States & Validation (`PARTIAL`, `P2`):**
    - `Settings.js:452-472, 579-626, 740-762` hides `ReactSelect` fields entirely when default values are empty; `ExpenseForm.js:175` uses invalid `type='type'` and `:233` checks `errors['detail']` instead of `errors['details']`; `posCashPaymentAction.js` & `salePaymentAction.js` leave global loader stuck on API errors.
54. **G.3 Frontend/Backend Contract Mismatches (`PARTIAL`, `P1`):**
    - Private PDF/Excel export `window.open` without Bearer token (`401` across sales, returns, customers, reports); `Settings.js:287` allows `image/svg+xml` and omits `image/webp` (backend rejects SVG, accepts WebP); `ActiveStoreIndicator.jsx:49-51` expects `city/state/country` not returned by `getFrontSettingsValue()`.
55. **G.4 Responsive Layout & Live Browser UX (`NOT VERIFIED` Live / `PARTIAL` Source, `P2`):**
    - `PosMainPage.js:786` uses `xs={6}` instead of `xs={12}`, forcing a cramped 50/50 split on mobile; live browser visual verification remains `NOT VERIFIED`.

---

## 5. Master Summary Table

| Feature | Status | Priority | Evidence | Recommended Action |
|---|---|---|---|---|
| Today Sales Overall Report tenant isolation | **FAIL** | **P0** | `ReportAPIController.php:273-292`, `SalesPayment.php:41-44` | Scope all 5 `SalesPayment` sums with `whereHas('sale')` (or add `tenant_id` to `sales_payments`) |
| `manage_reports` write-route over-privilege | **FAIL** | **P0** | `routes/api.php:224-269, 316-341` | Split read (`index`/`show`) from write (`store`/`update`/`destroy`) routes; restrict `manage_reports` to read-only |
| Client-supplied `product_price` & negative discount on POS checkout | **FAIL** | **P0** | `SaleRepository.php:241, 297-301` | Load authoritative `products.product_price` server-side (with explicit permission if override allowed); enforce `discount >= 0` |
| POS double-submit prevention & idempotency | **FAIL** | **P0** | `CashPaymentModel.js:560-565`, `SaleAPIController.php:103-128` | Add submit lock in UI, fix `.catch()` loader reset, and enforce `Idempotency-Key` on `POST /api/sales` |
| Premature cart & hold clearing on failure | **FAIL** | **P0** | `PosMainPage.js:608-641`, `PaymentButton.js:191-200` | Clear cart, discounts, taxes, notes, and modal ONLY inside HTTP 2xx `.then()` handler |
| Private PDF/Excel export downloads (`window.open` 401) | **FAIL** | **P0** | `salePdfAction.js:12`, `customerReportAction.js:102-170`, `SecureFileController.php:29-93` | Fetch `/api/private-files/...` via authenticated Axios (`responseType: 'blob'`) + Blob URL download |
| Sales Return over-return / infinite stock inflation | **FAIL** | **P0** | `SaleReturnRepository.php:273-292, 453-467` | Re-enable cumulative returned-qty validation, add `quantity > 0` check, move mail/SMS outside transaction |
| POS Refund & Sale Cancellation / Void workflow | **MISSING** | **P0** | `RecentSaleModal.js:26`, `Sale.php:178-182`, `SaleReturnAPIController.php:224-240` | Add `VOID`/`CANCELLED` status + audit trail, real refund payment records, and sale due recalculation |
| Sale deletion safety (with payments/returns) | **PARTIAL** | **P0** | `SaleAPIController.php:172-191` | Block deleting sales with returns/payments (require void/refund), add `lockForUpdate()` & `recordStockMovement()` |
| Customer payment (`SalesPayment`) validation & delete status | **FAIL** | **P0** | `SalesPayment.php:74-77`, `SalesPaymentAPIController.php:55-94`, `SalesPaymentRepository.php:80-85` | Enforce `gt:0` + `<= remaining_due`, validate `updateSalePayment`, fix `deletePayment` status & `received_amount` sync |
| Adjustment update/delete negative stock, lock & rollback | **FAIL** | **P0** | `AdjustmentRepository.php:166,187,225-261`, `AdjustmentAPIController.php:91-107` | Add `lockForUpdate()`, negative stock guard, `use Exception`, old-warehouse reversal, and `recordStockMovement()` |
| Transfer status ignored, phantom stock clamping & rollback | **FAIL** | **P0** | `TransferRepository.php:108-156,299-382`, `TransferAPIController.php:104-123`, `app/helpers.php:178-180` | Stop clamping `< 0` to `0` in `manageStock()`, enforce status transitions, add `lockForUpdate()`, import `Exception` |
| Purchase status-blind edit/delete & broken PO receiving | **FAIL** | **P0** | `PurchaseRepository.php:211-372`, `PurchaseAPIController.php:121-150` | Handle `ORDERED`/`PENDING` <-> `RECEIVED` stock transitions, fix item-removal `else` bug, add `lockForUpdate()` |
| Purchase Return over-return & unlocked stock bugs | **FAIL** | **P0** | `PurchaseReturnRepository.php:97-110, 262-354` | Enforce cumulative return `<= purchased_qty`, add `lockForUpdate()`, fix `updateItem` null/0-qty bugs |
| Supplier delete guard missing `return` & unprotected import | **FAIL** | **P0** | `SupplierAPIController.php:79-82`, `routes/api.php:221` | Add `return` on `sendError`, check `PurchaseReturn`, move `import-suppliers` inside `permission:manage_suppliers` |
| PlanFeature flags unenforced on backend | **FAIL** | **P0** | `CheckSubscription.php:30-74`, `UserAPIController.php:267-291`, `PermissionRepository.php:50-76` | Add backend plan-feature middleware resolving owner subscription for sub-users; fix `inventory_management` no-op |
| Cash Register reconciliation, enforcement & math bugs | **FAIL** | **P1** | `POSRegisterAPIController.php:29-37, 189-201` | Block duplicate open registers, enforce open register at POS checkout, fix `today_sales_payment_amount` overwrite & dynamic Cash ID, add variance + cash in/out |
| Profit & Loss calculation accuracy | **FAIL** | **P1** | `ReportAPIController.php:472-533` | Add Net Profit (`gross - expenses`), snapshot `unit_cost` on `sale_items`, exclude tax from revenue, align return COGS date window |
| Stock Movement Ledger & Valuation UI | **BACKEND ONLY** | **P1** | `routes/api.php:376-377`, `ManageStockAPIController.php:53-95` | Build React pages/tabs for Stock Movements & Stock Valuation; complete `recordStockMovement()` on all edit/delete paths |
| Purchase Payments ledger & Supplier AP balances | **MISSING** | **P1** | `Purchase.php:81-99`, `ReportAPIController.php:351-361, 433-445` | Add `purchase_payments` table/CRUD and Supplier paid/due/AP balance calculations |
| Product/Variation multi-warehouse stock & `MainProduct::stock()` | **PARTIAL** | **P1** | `Product.php:319-322`, `MainProductAPIController.php:58-67` | Scope `stock` relation by `warehouse_id`; fix `MainProduct` `whereHas('products.stock', ...)` |
| Transfer `product_id` tenant validation & `base-units` / `clearCache` | **PARTIAL** | **P1** | `CreateTransferRequest.php:23-44`, `routes/api.php:151,297` | Add `TenantExists` on `transfer_items.*.product_id`; protect `base-units` with `permission:manage_units`; restrict `clearCache` to Super Admin |
| Hardcoded NorthStar Market NYC dashboard banners | **UI ONLY** | **P1** | `Dashboard.js:23`, `FreshMartPromoBanners.jsx:56-137` | Remove hardcoded demo banners or gate strictly behind demo-tenant flag/config |
| Damaged & expired stock workflow / alerts | **MISSING** | **P1** | `Product.php:133,240`, `AdjustmentItem.php:46-48` | Add expiry alert report/widget, damaged-stock reason codes, and optional POS expired-item block |
| Plan quotas for products, warehouses & users | **MISSING** | **P1** | `Plan.php:16-24` | Add `max_products`, `max_warehouses`, `max_users` quotas and backend enforcement |
| Operational audit / activity log | **MISSING** | **P1** | System-wide | Add tenant-scoped `activity_logs` for sales, refunds, price edits, expenses, roles, and settings |
| POS cart state mutation & split-payment receipt / dead modal validation | **PARTIAL** | **P1** | `ProductCartList.js:57,71`, `CashPaymentModel.js:128`, `PrintData.js:454` | Replace `++`/`--` mutations with `item.quantity + 1`; fix `paymentErrors` destructuring; render all split payments on receipt |
| Expense `user_id` spoofing & missing payment method/receipt | **PARTIAL** | **P1** | `Expense.php:61`, `ExpenseAPIController.php:63` | Force `user_id = Auth::id()` server-side; optionally add payment method & attachment |
| Customer balances (ignoring returns) & Credit Limits | **PARTIAL** / **MISSING** | **P1** | `ReportAPIController.php:540-591` | Subtract `SaleReturn` credits from customer due; add optional `credit_limit` |
| Low-stock alert staleness, N+1 & out-of-stock view | **PARTIAL** | **P2** | `ManageStock.php:79-91`, `ReportAPIController.php:244-250` | Recompute alert on `Product` update, fix `0 <= null`, eager-load relations, add out-of-stock filter |
| Opening stock PO status bug & Physical Stocktake | **PARTIAL** / **MISSING** | **P2** | `ProductRepository.php:171` | Respect `purchase_status` on opening stock; plan physical stocktake / cycle-count module |
| Partial PO receiving | **MISSING** | **P2** | `PurchaseItem.php:62-76` | Add `received_quantity` & goods-receipt workflow in a later phase |
| Other Income module & AP/AR aging reports | **MISSING** | **P2** | `ReportAPIController.php:351-361, 535-553` | Add Other Income CRUD and 30/60/90+ day AP/AR aging reports |
| Top Customer / Best Customer missing `whereYear` | **FAIL** | **P2** | `DashboardAPIController.php:171-175`, `ReportAPIController.php:449-454` | Add `whereYear('sales.date', $year)` |
| Header Notification Bell (static links) | **UI ONLY** | **P2** | `Header.js:187-230` | Wire to real backend notifications or remove permanent red dot |
| `TaxesAPIController::destroy` returns `sendSuccess` on error | **FAIL** | **P2** | `TaxesAPIController.php:85-88` | Return `$this->sendError(...)` in `catch` |
| Frontend bugs (`last_namez`, SVG/WebP mismatch, `xs={6}` mobile POS, `ExpenseForm`, `Settings.js` hidden selects) | **PARTIAL** | **P2** | `RegisterReport.js:125`, `Settings.js:287,452`, `PosMainPage.js:786`, `ExpenseForm.js:175,233` | Fix field typos, align logo MIME accept list, change `xs={6}` to `xs={12}`, render selects with empty defaults |
| Held sales stock reservation & expiry | **PARTIAL** | **P2** | `HoldRepository.php:66-105`, `HoldListModal.js:84` | Add optional `expires_at` & warn on stock shortfall at resume |
| Expense Categories CRUD | **PASS** | **P3** | `ExpenseCategoryAPIController.php:29-79` | None required |
| Store limits (`no_of_stores`) & suspension / switching | **PASS** | **P3** | `StoreLimitService.php`, `EnsureUserIsActive.php`, `StoreAPIController.php` | Add minor null-checks in `UserAPIController::config():234-247` |
| Live Browser UI & Physical Hardware Verification | **NOT VERIFIED** | **P1** | Chrome `DevToolsActivePort` `ENOENT`; no physical hardware | Run live browser QA + physical thermal/sheet printer & USB/BT scanner QA |

---

## 6. Missing & Partially Implemented Workflows

- **Completely Missing (`MISSING`):** POS Void/Cancel & Refund workflow, Purchase Payments (`purchase_payments`) & Supplier AP balances, Partial PO Receiving, Damaged/Expired stock write-off & alerts, Physical Stocktake/Cycle Count, Customer Credit Limits, Other Income tracking, AP/AR Aging reports, Plan quotas (`max_products`/`max_warehouses`/`max_users`), Operational Activity/Audit Log.
- **Backend-Only (`BACKEND ONLY`):** `GET /api/stock-movements` and `GET /api/stock-valuation` (`routes/api.php:376-377`).
- **UI-Only (`UI ONLY`):** `PlanFeature` flags (no backend enforcement), Header Notification Bell (`Header.js:187-230`), Hardcoded NorthStar Market NYC Dashboard Banners (`FreshMartPromoBanners.jsx:56-137`), `ActiveStoreIndicator` city/state/country subtitle, and `Settings.js` `default_language` field.

---

## 7. Security & Tenant-Isolation Concerns (Remaining After A1/A2/P0/A3–A3.8)

1. **P0 — Cross-tenant `SalesPayment` aggregation leak:** `ReportAPIController::getTodaySalesOverallReport()` (`:273-292`) omits `whereHas('sale')`.
2. **P0 — `manage_reports` write privilege escalation:** `routes/api.php:224-269, 316-341` allows report-only roles to create/edit/delete sales, payments, quotations, purchases, and returns.
3. **P0 — Client-side price tampering on POS checkout:** `SaleRepository.php:241` trusts client `product_price`.
4. **P0 — `PlanFeature` API bypass:** `CheckSubscription` never checks `PlanFeature` flags; sub-users bypass UI filtering too.
5. **P1 — Unprotected routes & global cache clear:** `base-units` (`routes/api.php:151`) and `import-suppliers` (`routes/api.php:221`) lack permission middleware; `SettingAPIController::clearCache()` (`:93-98`) flushes global cache across all tenants.
6. **P1 — Unscoped `transfer_items.*.product_id` & spoofable `expenses.user_id`:** `CreateTransferRequest.php:23-44` / `UpdateTransferRequest.php:23-44` and `ExpenseAPIController.php:63`.

---

## 8. Database & Transaction Integrity Concerns

1. **Silent negative-stock clamping (`app/helpers.php:178-180`):** `manageStock()` clamps `$totalQuantity < 0` to `0` while logging unclamped `$qty`, causing phantom inventory on transfer reversals and broken `stock_movements` math.
2. **Missing `lockForUpdate()` on edit/delete paths:** `SaleRepository::updateSale`, `SaleAPIController::destroy`, `PurchaseRepository::updatePurchase/updateItem`, `PurchaseAPIController::destroy`, `PurchaseReturnRepository` (all methods), `AdjustmentRepository::updateAdjustmentItems`, `AdjustmentAPIController::destroy`, `TransferRepository` update, `TransferAPIController::destroy`.
3. **Broken `DB::rollBack()` due to missing `use Exception;`:** `AdjustmentAPIController.php:107` and `TransferAPIController.php:123` catch unqualified `Exception` (non-existent in `App\Http\Controllers\API`), so exceptions bypass `catch` and never roll back.
4. **External I/O inside DB transactions:** `SaleReturnRepository.php:165-227` dispatches email/SMS before `DB::commit()`.
5. **Immutable cost snapshot missing:** `sale_items` has no `unit_cost` column; P&L reads mutable `products.product_cost`.
6. **`ONLY_FULL_GROUP_BY` violation:** `Product::warehouse($id)` (`Product.php:382-392`).

---

## 9. Frontend / Backend Mismatches

| Area | Frontend Behavior | Backend Behavior | Impact |
|---|---|---|---|
| **Private PDF/Excel Exports** | `window.open(url, '_blank')` (`salePdfAction.js:12`, `customerReportAction.js:102-170`, `downloadSaleReturnPdfAction.js:12`) | `SecureFileController` requires `auth:sanctum` Bearer token | **P0** — All PDF/Excel downloads fail with `401 Unauthenticated` |
| **POS Checkout Modal Validation** | `const { paymentErrors } = validatePaymentDetails()` (`CashPaymentModel.js:128`) | Expects valid payment array | **P1** — Destructures `undefined`; modal validation dead |
| **Settings Logo MIME** | Allows `image/svg+xml`, omits `image/webp` (`Settings.js:287`) | Rejects SVG, allows `jpg,jpeg,png,webp` (`SettingAPIController.php:71`) | **P2** — User can pick SVG (422 error) but not WebP |
| **Register Report Last Name** | Reads `user.last_namez` (`RegisterReport.js:125`) | Returns `user.last_name` | **P2** — Last name always blank |
| **Adjustment Notes** | Sends `note` (`AdjustmentForm.js:133`) | Not in `Adjustment::$fillable` | **P2** — Notes silently dropped |
| **Settings Default Language** | Sends `default_language` (`Settings.js:332-336`) | Ignored in `SettingRepository::updateSettings()` | **P3** — Silent no-op |
| **Active Store Location** | Reads `frontSetting.value.city/state/country` (`ActiveStoreIndicator.jsx:49-51`) | Not returned by `getFrontSettingsValue()` | **P3** — Location subtitle never shown |

---

## 10. Recommended Implementation Priorities & Dependencies

### Feature Dependencies
- **Stock Ledger (`manageStock()` clamp removal + `lockForUpdate()` + `recordStockMovement()`)** must land **before** building the Stock Movement UI or fixing Sale/Purchase/Transfer/Adjustment edit/delete reversals.
- **Sale/Purchase Return & Refund models** must land **before** fixing Customer Due balances, Cash Register refunds, and P&L accuracy.
- **Authenticated Blob Download helper** (Frontend) unblocks all P0-B private PDF/Excel exports across Sales, Returns, Purchases, Customers, Suppliers, and Reports.
- **`manage_reports` route split + `PlanFeature` backend middleware** should land first alongside the `SalesPayment` tenant-leak fix.

### Recommended Phase C Implementation Sequence

| Sub-Phase | Focus | Key Deliverables |
|---|---|---|
| **C1 (P0 Containment)** | Security, RBAC & Export Downloads | Fix `getTodaySalesOverallReport()` cross-tenant `SalesPayment` leak; split `manage_reports` read/write routes; protect `base-units`/`import-suppliers`/`clearCache`; enforce `PlanFeature` backend middleware; fix `window.open` -> Axios Blob downloads for all private exports; enforce server-side `product_price` & `discount >= 0` |
| **C2 (P0 Inventory & Purchasing Integrity)** | Atomic Stock & PO/Return Safety | Remove silent `< 0` clamp in `manageStock()`; add `lockForUpdate()` + `recordStockMovement()` across all edit/delete paths; import `Exception` in `Adjustment`/`Transfer` controllers; fix Adjustment/Transfer/Purchase status & reversal bugs; re-enable cumulative `SaleReturn` & `PurchaseReturn` over-return checks; fix `SupplierAPIController::destroy` missing `return` |
| **C3 (P0/P1 POS Checkout & Refunds)** | Reliable POS & Customer Payments | Add POS double-submit lock + backend `Idempotency-Key`; defer cart/hold clearing to HTTP 2xx; fix `ProductCartList` state mutation, `CashPaymentModel:128`, `.catch()` loaders; add `SalesPayment` `gt:0`/overpayment validation & delete status fix; add POS Void/Cancel & Refund payment workflow; fix Cash Register open/close & reconciliation |
| **C4 (P1 Financial & Ledger Completeness)** | Accounting & Visibility | Fix P&L (Net Profit, `unit_cost` snapshot, tax exclusion, return COGS dates); add `purchase_payments` + Supplier AP balances; fix Customer Due (subtract returns) & `whereYear` on Top Customers; wire React UI for `stock-movements` & `stock-valuation`; remove hardcoded NorthStar dashboard banners |
| **C5 (P2 Operational & UX Polish)** | SaaS Quotas & UX Cleanup | Add `max_products`/`max_warehouses`/`max_users` quotas, operational activity log, damaged/expired stock alerts, `MainProduct::stock()` & `ONLY_FULL_GROUP_BY` fixes, `TaxesAPIController` error return, and frontend typos/mobile POS `xs={12}` |

---

## 11. Automated Tests Currently Available vs Missing Coverage

### Currently Available Tests (107 Automated Tests Total — All Passing Locally)
- **Backend PHPUnit (17 Feature files + 1 Unit file = `97` tests / `885` assertions):**
  - Security & Tenancy: `CustomSearchFilterIsolationTest`, `CrossTenantChildIdorTest`, `P0SecurityRemediationTest`, `FinalSecurityHardeningTest`, `UserManagementSecurityTest`, `SecurityAndPosAuditTest`, `StoreLimitManagementTest`, `ProfileImageUploadTest`, `DemoStoreAdminQuickLoginTest`, `FreshMartPostQaRemediationTest`.
  - Frozen Payment Modules (A3–A3.8): `SubscriptionAndPaymentSecurityTest`, `PaymentGatewayHardeningTest`, `PaymentRemediationA34Test`, `PaymentRemediationA36Test`, `PaymentRemediationA38Test`.
  - Phase B Barcodes: `BarcodeWorkflowTest` (`6` tests / `93` assertions).
- **Frontend Jest + React Testing Library (`1` file = `10` tests):**
  - `resources/pos/src/__tests__/phaseBBarcodeUi.test.js`.

### Missing Test Coverage (High Priority for Phase C)
- Zero automated tests for: `ReportAPIController::getTodaySalesOverallReport()` tenant isolation, `manage_reports` write-rejection, `PlanFeature` backend enforcement, POS `Idempotency-Key` & server-side `product_price` enforcement, `SaleReturn` / `PurchaseReturn` cumulative over-return prevention, `Purchase` `ORDERED -> RECEIVED` stock transition, `Adjustment` / `Transfer` update/delete negative-stock & rollback safety, `SalesPayment` overpayment/delete status, `POSRegister` reconciliation, `ProfitLossReport` Net Profit & COGS accuracy, and frontend Blob download / POS checkout error recovery.

---

## 12. Explicitly Excluded Completed Work (Do Not Reopen)

The following completed phases are verified closed/frozen and are **excluded** from Phase C scope (zero regressions detected):
- **Phase A1:** `CustomSearchFilter` nested `where(...)` & `search_fields` allowlist (`CustomSearchFilterIsolationTest` PASS).
- **Phase A2:** Cross-tenant child-item, `SalesPayment`, and media IDOR protections (`CrossTenantChildIdorTest` PASS).
- **Phase A3–A3.8:** SaaS subscription payment gateway hardening (Stripe, PayPal, Razorpay, Paystack, webhooks, leases, reconciliation) — **FORMALLY CLOSED & FROZEN**.
- **P0 Security Remediation:** P0-A (SVG/upload security), P0-B (private backend export storage — note frontend Blob download wiring is tracked in Phase C1), P0-C (`TenantExists` on covered requests), P0-D (store switching), P0-E (suspended sub-users) (`P0SecurityRemediationTest` PASS).
- **Phase B:** Barcode generation, 5 symbologies, 964/964 local backfill, `PrintTable`/`PrintButton`/`ProductSearchbar` fixes (`BarcodeWorkflowTest` 6/6 PASS, `phaseBBarcodeUi.test.js` 10/10 PASS; live browser & physical hardware QA remain separate manual gates).

---

**Audit Status:** Strictly read-only analysis complete. Zero code, tests, migrations, `.env`, or database records were modified. Stopping here and waiting for your review and scope approval before beginning Phase C implementation.
