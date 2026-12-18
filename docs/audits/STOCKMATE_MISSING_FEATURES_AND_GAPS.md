# StockMate — Missing Features, UI-Only & Backend-Only Gaps

## 1. Completely Missing Features (`MISSING`)

| # | Module | Missing Feature | Impact |
| --- | --- | --- | --- |
| 1 | **SaaS Subscriptions** | **User limits per plan** (`max_users`) | Tenants can create unlimited staff accounts regardless of plan tier |
| 2 | **SaaS Subscriptions** | **Product limits per plan** (`max_products`) | Tenants can create/import unlimited SKUs regardless of plan tier |
| 3 | **SaaS Subscriptions** | **Subscription grace periods** | No configurable grace window after `end_date` before hard lockout |
| 4 | **Super Admin** | **Persistent Admin Notifications** | Header bell icon (`Header.js`) only renders static navigation links; no notifications table/read state |
| 5 | **Super Admin** | **Global Cross-Tenant Reports** | Only high-level counts on Sadmin Dashboard; no global revenue/tenant/plan export reports |
| 6 | **Products** | **Product Activation / Deactivation Toggle** | No `status` toggle on `products` to hide discontinued SKUs without deleting historical sales |
| 7 | **Products** | **Wholesale Pricing Tier** | Only `product_cost` and `product_price` exist; no wholesale/tiered pricing |
| 8 | **Inventory** | **Two-Step Transfer Approval & Receiving** | Transfers immediately deduct from source and add to destination; no in-transit/approval/receiving flow |
| 9 | **Inventory** | **Damaged & Expired Stock Write-Off / Alerts** | `products.expiry_date` column exists, but no expiry alert list, dashboard warning, or damaged write-off workflow |
| 10 | **POS** | **Offline POS / LAN Synchronization** | Zero IndexedDB, Service Worker, or offline queue support; POS requires continuous live connectivity |
| 11 | **Purchases / Suppliers** | **Supplier Balance & Payables Ledger** | No supplier paid/due balance tracking or purchase-return netting in API, PDF, or UI |

---

## 2. UI-Only / Unenforced Features (`UI ONLY`)

| # | Feature | Where Visible in UI | Backend Gap |
| --- | --- | --- | --- |
| 1 | **Plan Feature Flags** (`pos_management`, `reports`, `emails_support`, `sms_support`, `adjustments`, `roles_permission`, `inventory_management`) | Configured in Super Admin Plan form & hidden in sidebar via `/api/config` | **Zero backend route middleware checks**; sub-user filtering queries `$user->id` instead of store owner; `inventory_management` is a no-op; `/api/login` returns unfiltered permissions |
| 2 | **Disabled Store Switching Prevention** | `ActiveStoreIndicator.jsx:74-79` filters out `status == 0` stores | `StoreAPIController::changeStore()` never checks `$store->status == 1` |
| 3 | **Database Queue Worker Scheduling** | `Kernel.php:20` schedules `queue:work database --stop-when-empty` & prod sets `QUEUE_CONNECTION=database` | Zero jobs, mailables, or exports implement `ShouldQueue` |

---

## 3. Backend-Only Features (`BACKEND ONLY`)

| # | Feature | Backend Implementation | Frontend Gap |
| --- | --- | --- | --- |
| 1 | **Stock Movement Ledger** | `GET /api/stock-movements` (`ManageStockAPIController::stockMovements`, `routes/api.php:371`) | Zero frontend route, sidebar item, Redux action, or UI table |
| 2 | **Stock Valuation Report** | `GET /api/stock-valuation` (`ManageStockAPIController::stockValuation`, `routes/api.php:372`) | Zero frontend route, sidebar item, Redux action, or UI view |
| 3 | **Secure Private File Serving** | `GET /api/private-files/{path}` (`SecureFileController`, `routes/api.php:402`, tested in `SecurityAndPosAuditTest`) | Unused — all PDF/Excel export controllers still write to unauthenticated `public/uploads/` |

---

## 4. Architectural / Dead Code Gaps
- **Stancl Multi-DB Tenancy Remnants:** `TenancyServiceProvider.php:28-40` still creates/migrates a separate MySQL database per tenant on `MultiTenant::create()` and drops it on delete, even though `MultiTenantMiddleware` is never applied and all runtime queries use the central DB via `Multitenantable`.
- **Dead POS Search State:** `posSearchCodeProduct` / `posSearchNameProduct` populate `state.posFetchProducts`, which is never read by any React component.
- **Hardware Verification Gap (`NOT VERIFIED`):** Physical thermal (2×1in) and A4 sticker-sheet barcode printers and USB/Bluetooth keyboard-wedge scanners have not been tested against physical hardware.
