# StockMate POS — Cash Drawer & Denomination Management Architecture Audit & Implementation Blueprint

**Baseline Release:** `54fe961be8fef291388567d2129a595b4fdf7956`  
**Audit Date:** `2026-12-25`  
**Mode:** Read-Only Architecture Audit & Design Blueprint (no application source, migrations, or DB state modified)  
**Working Tree Note:** Preserves all uncommitted Sidebar & Navigation UX Redesign (Phases 1–3) files untouched.

---

## Classification Legend

Every finding in this document is explicitly tagged:
- **Confirmed** — Directly verified in source files, migrations, routes, or test suites.
- **Suspected** — Strongly indicated by code structure or indirect callers, but dependent on runtime state or external browser/OS environment.
- **Not Verified** — Physical hardware, OS printer spoolers, or browser peripheral behavior outside the local repository.

---

## 1. Executive Summary

StockMate POS already includes core multi-payment checkout, a single active `pos_register` shift lifecycle per cashier, server-side checkout idempotency (`SaleIdempotencyService`), an approval/reversal engine (`ApprovalWorkflowService`, `LifecycleOrchestratorService`), and 80mm thermal CSS receipt templates via `react-to-print`.

However, **physical cash drawer management, hardware printing, denomination counting, cash-in/cash-out ledger tracking, and financial shift reconciliation do not currently exist** (**Confirmed**). Furthermore, the current `pos_register` and `sales_payments` implementation contains several **financial accuracy and concurrency defects**—most critically an inverted `total_amount` calculation overwrite, a broken legacy `Sale::CASH = 1` check for `refunded_cash`, missing `lockForUpdate()` concurrency guards, missing change-return persistence (`received_amount` stores `grand_total` rather than cash tendered), and allowing duplicate open registers per cashier (**Confirmed**).

This blueprint preserves every working POS checkout and lifecycle guarantee while introducing a dual-mode (**Hardware ESC/POS + Full Manual Mode**) ledger-backed Cash Drawer & Denomination subsystem.

---

## 2. Phase 1 — Existing Architecture Audit

### 2.1 Existing Architecture Map

```mermaid
flowchart LR
    subgraph Frontend ["React POS Shell (resources/pos/src/)"]
        POS[PosMainPage.js]
        CPM[CashPaymentModel.js]
        PRM[PosRegisterModel.js]
        RDM[RegisterDetailsModel.js]
        CRM[PosCloseRegisterDetailsModel.js]
        PRN["PrintData.js / react-to-print"]
        DS["CustomerDisplay.js (localStorage cart-sync)"]
        SET["PosSetting.js / ReceiptSettings.js / PaymentMethod.js"]
    end

    subgraph Redux ["Redux Actions & State"]
        ACT_PAY[posCashPaymentAction.js]
        ACT_REG[posRegisterDetailsAction.js]
        ACT_SP[salePaymentAction.js]
        ACT_SET[settingAction.js / posSettingAction.js]
    end

    subgraph Backend ["Laravel API (routes/api.php -> app/)"]
        CTRL_SALE["SaleAPIController + SaleIdempotencyService"]
        CTRL_SP["SalesPaymentAPIController + SalesPaymentRepository"]
        CTRL_REG["POSRegisterAPIController + POSRegisterRepository"]
        CTRL_RET["SaleReturnAPIController + SaleReturnRepository"]
        CTRL_SET["SettingAPIController + SettingRepository"]
        CTRL_LC["LifecycleOrchestratorService + ApprovalWorkflowService"]
    end

    subgraph DB ["MySQL / Tenancy Schema"]
        T_SALE["sales / sale_items / sales_payments"]
        T_RET["sales_return / sale_return_items"]
        T_REG["pos_register"]
        T_PM["payment_methods / settings / currencies"]
        T_AUD["lifecycle_audit_logs / lifecycle_approval_requests"]
    end

    POS --> CPM --> ACT_PAY --> CTRL_SALE --> T_SALE
    POS --> PRM & RDM & CRM --> ACT_REG --> CTRL_REG --> T_REG
    POS --> PRN
    POS -. "localStorage 'cart-sync'" .-> DS
    CTRL_SALE & CTRL_SP & CTRL_RET --> CTRL_LC --> T_AUD
    SET --> ACT_SET --> CTRL_SET --> T_PM
```

### 2.2 Existing Functionality Inventory

| Domain | Verified Implementation | Classification | Key File References |
|---|---|---|---|
| **POS Checkout & Totals** | Client calculates preview `subTotal`/`grandTotal`; backend recalculates item net price, tier pricing (`mrp`/`showroom`/`wholesale`), exclusive/inclusive tax, order discount, shipping, FIFO costing, and stock deduction inside `DB::transaction()`. | **Confirmed** | `resources/pos/src/frontend/components/PosMainPage.js:156-177`, `app/Repositories/SaleRepository.php:56-426` |
| **Cash, Card, Bank & Mixed Payments** | Dynamic per-tenant `payment_methods` table (`Cash`, `Cheque`, `Bank Transfer`, `Other`, plus custom methods e.g. Card/bKash). Checkout submits `payment_details[]` (`{ amount, payment_type }`), creating multiple `sales_payments` rows. `sales.payment_type` stores the last `SalesPayment`'s method ID. | **Confirmed** | `resources/pos/src/frontend/components/cart-product/paymentModel/CashPaymentModel.js:219-348`, `app/Repositories/SaleRepository.php:394-420`, `database/migrations/2025_07_09_091831_create_payment_methods_table.php` |
| **Payment Modal & Change Calculation** | Single-payment mode lets cashier type `amount > grandTotal` and computes `summation = totalPaid - grandTotal` for display & receipt printing only. **Change is NOT sent to `POST /api/sales`** (`prepareData()` caps `payment_details[0].amount` to `grandTotal`); legacy `received_amount` input is commented out; multi-payment mode (`payment_details.length > 1`) blocks `totalAmounts > grandTotal`. | **Confirmed** | `PosMainPage.js:417-419,585-644`, `CashPaymentModel.js:43-104,166-218`, `app/Repositories/SaleRepository.php:407` (`received_amount => grand_total`) |
| **Checkout Idempotency** | `PosMainPage.js` generates `pos_<uuid>` sent via `Idempotency-Key` header. `SaleIdempotencyService` guards via atomic `Cache::lock` (`LockProvider`), tenant+user SHA-256 payload hash, `409` on mismatch/concurrent conflict, and `200` + `X-Idempotency-Replayed: true` on replay. **Hash omits `received_amount`, `paid_amount`, `date`, `note`, `is_pos`.** | **Confirmed** | `PosMainPage.js:96,646-754`, `app/Http/Controllers/API/SaleAPIController.php:107-135`, `app/Services/SaleIdempotencyService.php:32-344` |
| **POS Register Entry & Opening** | `PosRegisterModel.js` accepts `cash_in_hand` (default `0`) and calls `POST /api/register-entry`. **No check prevents opening multiple simultaneous shifts** for the same user; negative `cash_in_hand` passes `'required\|numeric'`; `PosRegisterModel` in `PosMainPage.js:1237` is gated behind `allConfigData?.permissions?.length === 1` rather than all POS operators! | **Confirmed** | `resources/pos/src/components/posRegister/PosRegisterModel.js:1-60`, `PosMainPage.js:1237`, `app/Http/Controllers/API/POSRegisterAPIController.php:29-37`, `app/Models/POSRegister.php:76` |
| **POS Register Details & Closing** | `PosCloseRegisterDetailsModel.js` pre-fills `cash_in_hand_while_closing` from computed `total_cash_amount`; `closeRegister()` snapshots `closed_at`, `bank_transfer`, `cheque`, `other`, `total_sale`, `total_return`, `total_amount`, `notes`. **Custom methods (Card/bKash), `cash` sales, `refunded_cash`, expected vs physical variance, and denominations are not persisted in `pos_register`.** | **Confirmed** | `resources/pos/src/components/posRegister/PosCloseRegisterDetailsModel.js:1-291`, `app/Http/Controllers/API/POSRegisterAPIController.php:39-110`, `database/migrations/2023_06_13_112717_add_pos_register_table.php` |
| **Register Report** | `RegisterReport.js` lists closed shifts via `GET /api/register-report` (filters by `user_id`, `start_date`, `end_date`) and opens `RegisterDetailsModel` per row. Clicking Print uses `DocumentActionMenu` (`allowThermal={false}`), which reads mismatched top-level keys (`r.user_first_name`, `r.closed_amount`) vs JSON:API `attributes`. | **Confirmed** | `resources/pos/src/components/report/registerReport/RegisterReport.js:1-434`, `POSRegisterAPIController.php:112-134` |
| **Receipt Printing & Printer Config** | `PrintData.js` & `PrintDataSales.js` render hidden React components printed via `react-to-print@^2.14.6` (`window.print()`) with 80mm CSS (`@page { size: 80mm auto; }`). Store profile has `default_print_format` enum (`a4`, `80mm`, `58mm`). `ReceiptSettings.js` toggles content flags only. **Zero ESC/POS, WebUSB, WebSerial, QZ Tray, or cash-drawer kick code exists.** | **Confirmed** | `package.json:63`, `PrintData.js:1-714`, `ReceiptSettings.js:1-238`, `StoreForm.jsx:740-785`, `composer.json` |
| **Cash In / Cash Out** | **Does not exist.** `Expenses` module tracks store-level expenses (`expenses` table, no `payment_method_id`, no `pos_register_id`), not register drawer petty cash in/out. | **Confirmed** | `app/Models/Expense.php:1-138`, `POSRegisterAPIController.php` |
| **Refunds & Sale Returns** | `SaleReturn` stores `payment_type`, `payment_status`, `paid_amount` on `sales_return` (no `sale_return_payments` table; returns blocked from hard delete via `LifecycleOrchestratorService`). **`POSRegisterAPIController::getRegisterData():223-229` calculates `refunded_cash` using legacy `Sale::CASH` (`1`) on parent `sale.payment_type`, returning 0 or wrong sums for multi-tenant `payment_methods.id` and split payments.** | **Confirmed** | `app/Repositories/SaleReturnRepository.php:70-232`, `app/Models/SaleReturn.php:83-98`, `POSRegisterAPIController.php:222-229` |
| **Customer Dual Screen** | `DualScreenSetting.js` configures header + up to 5 images in `settings`. `CustomerDisplay.js` (`/user/customer-display`) reads `localStorage` `'cart-sync'` + `storage` events (note: `HeaderAllButton.js` also sends `postMessage`, which `CustomerDisplay.js` does not listen to). | **Confirmed** | `DualScreenSetting.js:1-252`, `customerDisplay.js:1-245`, `HeaderAllButton.js:78-87` |
| **Tenancy, Active Store & RBAC** | Multi-tenancy scoped via `BelongsToTenant` + `Multitenantable` global scopes (`tenants.id` per store; `users.tenant_id` holds active store switched via `StoreAPIController::changeStore()`). `RoleResolutionService` resolves strictly **one** effective role per store; 5 system presets (`admin`, `manager`, `pos_operator`, `inventory_staff`, `accountant`); `subscription_owner` guards Payment Methods CRUD. | **Confirmed** | `app/Services/Rbac/RoleResolutionService.php`, `RoleTemplateRegistry.php`, `app/Http/Kernel.php`, `routes/api.php:585-605,790-806` |

### 2.3 Confirmed Financial & Concurrency Defects in Current Code

1. **`total_amount` Overwrite Bug (`POSRegisterAPIController.php:218-222`) [Confirmed]:** Line 218 queries actual `SalesPayment::sum('amount')`, and Line 222 immediately overwrites `$data['today_sales_payment_amount'] = $data['today_sales_amount'] - $data['today_sales_return_amount']`, storing net invoice value instead of actual cash/non-cash tender collected.
2. **Broken `refunded_cash` Multi-Tenant Query (`POSRegisterAPIController.php:223-229`) [Confirmed]:** Filters `whereHas('sale', fn ($q) => $q->where('payment_type', Sale::CASH))` where `Sale::CASH = 1`. Since migration `2025_07_09_091831`, `payment_methods.id` increments across tenants (`1, 5, 9, ...`), so Tenant 2+ Cash refunds are silently dropped, `sale_return.payment_type` / `paid_amount` / `payment_status` are ignored, and returns on split payments are misattributed.
3. **Concurrent / Duplicate Open Registers (`POSRegisterAPIController.php:29-37,39-65`) [Confirmed]:** `entry()` lacks an open-register guard, `DB::transaction()`, and `lockForUpdate()`. Multiple open rows leave orphaned unclosed shifts while `closeRegister()`/`getRegisterDetails()` only read `->first()`.
4. **Hardcoded Method Columns & Lost Payment History (`POSRegisterAPIController.php:55-61,181-210`) [Confirmed]:** `pos_register` has columns only for `bank_transfer`, `cheque`, and `other`. Cash sales, `refunded_cash`, and custom methods (`Card`, `bKash`, `Nagad`) are NOT persisted on close; historical closed register inspections (`getRegisterDetails($id)`) dynamically re-query `sales`/`sales_payments` by `Sale->created_at`, which misses later credit collections (`capture-payment`) and shifts if a sale is later reversed.
5. **Tendered vs Applied Cash & Change Missing (`SaleRepository.php:404-422`, `PosMainPage.js:631-640`) [Confirmed]:** `sales_payments.received_amount` always stores server `$input['grand_total']`, not physical cash tendered (`tendered_amount`), and `change_amount` is neither sent nor persisted anywhere in DB.
6. **`SalesPaymentRepository` Concurrency & Lifecycle Gaps (`SalesPaymentRepository.php:50-137`) [Confirmed]:** `storeSalePayment()` and `updateSalePayment()` do not `lockForUpdate()` on `Sale`, do not verify `$sale->lifecycle_state` (allowing payments on `voided`/`reversed` sales), pass unvalidated `payment_type` and mass-assignable lifecycle fields (`entry_type`, `reverses_payment_id` in `SalesPayment::$fillable`), and `updateSaleCalculation()` in `SaleRepository.php:766-794` skips `PaymentMethod` tenant-existence validation.
7. **Post-Sale Credit Collections vs Returns Outside Shift Sales [Confirmed]:** `getRegisterData()` joins `SalesPayment` strictly through `$saleIds` (`Sales` created *by that cashier inside that shift window*), ignoring cash collected by Cashier B for an Unpaid/Partial invoice created yesterday, and attributing returns on today's sale even if another cashier refunded it later.
8. **Silent Auto-Print & Register Modal Gate (`PosMainPage.js:757-791,1237`) [Confirmed]:** `PosRegisterModel` only renders when `permissions.length === 1` (`PosMainPage.js:1237`), meaning Store Owners, Managers, or multi-permission Cashiers opening POS never see the opening float prompt (`useEffect` toggles `showPosRegisterModel`, but line 1237 skips rendering it). `Submit & Print` opens `PaymentSlipModal` instead of printing directly.

### 2.4 Existing Reusable Components

- **Backend:**
  - `App\Services\SaleIdempotencyService` — atomic `Cache::lock` + tenant/user-scoped idempotency pattern reusable for shift entry/close, cash-in/out, and drawer commands.
  - `App\Services\Lifecycle\ApprovalWorkflowService` & `LifecycleAuditService` — existing maker-checker approval queue (`lifecycle_approval_requests`) and structured immutable audit log (`lifecycle_audit_logs`) with `isSaleInClosedRegister()` already implemented (`ApprovalWorkflowService.php:32`).
  - `App\Models\PaymentMethod` — per-tenant active/archived tender methods (`status` boolean); easily extensible with `drawer_impact_type` (`cash`, `non_cash`, `none`) / `opens_cash_drawer`.
  - `App\Models\Currency` + `Setting` (`currency`, `is_currency_right`) — store currency lookup.
  - `App\Services\Rbac\RoleResolutionService` & `RoleTemplateRegistry` — single active role per store and 5 preset role templates.
- **Frontend:**
  - `ThemedSelect`, `ActionDropDownButton`, `StockLedger` / `sm-*` design tokens (`stockmate-theme.css`), `PosSetting.css` orange/navy design system.
  - `PrintData.js` (`THERMAL_80MM_PRINT_CSS`) and `ReceiptSettings.js` (`show_*` flags).
  - `CashPaymentModel.js` split-payment array structure (`payment_details[]`) and `PosMainPage.js` `Pos_<uuid>` idempotency key lifecycle.

---

## 3. Phase 2 — Currency-Aware Denomination Management

### 3.1 Multi-Currency Design (No Hardcoded BDT Assumption)

StockMate stores global currencies in `currencies` (`code`, `symbol`, `name`) and links each store's active currency via `settings.key = 'currency'` (**Confirmed**). Hardcoding BDT notes in React components or controllers would break USD/EUR/GBP/SAR/INR stores.

**Design:**
1. **`currency_denominations` catalog table** (with global system defaults `tenant_id IS NULL` + optional per-tenant/store customization `tenant_id` override):
   - Default seed for **BDT** (`৳`): Notes `[1000, 500, 200, 100, 50, 20, 10, 5, 2, 1]` + Coins/Small Notes `[5, 2, 1]` flagged `is_active` (for BDT, `5`, `2`, `1` exist as both coin and note in circulation — seed unique values `1000, 500, 200, 100, 50, 20, 10, 5, 2, 1` with `type = 'note'` for `>= 10` and configurable `'coin'`/`'note'` for `5, 2, 1` to avoid duplicate rows for the same face value!).
   - Built-in system presets for common currencies (`USD`: `100, 50, 20, 10, 5, 1, 0.25, 0.10, 0.05, 0.01`; `INR`: `500, 200, 100, 50, 20, 10, 5, 2, 1`; `EUR`: `500, 200, 100, 50, 20, 10, 5, 2, 1, 0.50`; `GBP`: `50, 20, 10, 5, 2, 1, 0.50, 0.20, 0.10`; `SAR`/`AED`).
   - Store Admin can add, toggle active/inactive, reorder, or customize denominations for their store's currency (integer or decimal minor unit supported via `DECIMAL(12,2)` / minor-unit integer `value_minor`).

### 3.2 Denomination Arithmetic & Auditability

To eliminate IEEE-754 floating-point drift (e.g., `0.1 + 0.2`), all backend calculations convert face values to integer minor units (`round(value * 100)`), compute `line_total_minor = value_minor * quantity`, and store exact `DECIMAL(15,2)` totals alongside immutable `cash_count_items`:
- **Per-denomination line:** `denomination_value`, `label`, `type` (`note`/`coin`), `quantity` (unsigned integer `>= 0`), `subtotal = quantity * value`.
- **Total counted amount:** `SUM(subtotal)`.
- **Usage contexts (`cash_counts.context`):**
  1. `opening_float` — Physical opening cash count when starting shift.
  2. `checkout_tendered` — Optional breakdown of notes/coins received from customer at checkout.
  3. `checkout_change` — Optional breakdown of change returned to customer.
  4. `cash_in` / `cash_out` — Optional breakdown of cash drop / petty cash payout / float top-up.
  5. `mid_shift_spot_check` — Supervisor blind or announced mid-shift audit count.
  6. `closing_count` — Required (configurable) physical closing cash count at shift close.
  7. `reconciliation_recount` — Supervisor recount during reconciliation approval.

---

## 4. Phase 3 — POS Checkout Experience

### 4.1 Cash Checkout Scenarios (Including ৳1,350 Example)

- **Scenario A (Denomination Counter Entry):**
  - Order total: `৳1,350.00`.
  - Cashier clicks quick denomination tiles or types quantities: `৳1,000 × 1`, `৳200 × 1`, `৳100 × 1`, `৳50 × 1`.
  - Live calculator displays: `Cash Tendered: ৳1,350.00`, `Applied to Sale: ৳1,350.00`, `Change Due: ৳0.00`.
- **Scenario B (Over-tender / Change Due):**
  - Order total: `৳1,350.00`. Cashier taps `৳1,000 × 1` + `৳500 × 1` (or types `1500`).
  - Live calculator displays: `Cash Tendered: ৳1,500.00`, `Applied to Sale: ৳1,350.00`, `Change Due: ৳150.00` (optional suggested/entered change denominations: `৳100 × 1, ৳50 × 1`).
  - Ledger recording: `sales_payments.amount = 1350.00`, `tendered_amount = 1500.00`, `change_amount = 150.00`; Cash Drawer movement posts net `+1350.00` (or explicit `+1500.00 tendered` / `-150.00 change`, netting `1350.00` with full audit visibility).
- **Scenario C (Fast Simple Amount Mode & Master Toggle Behavior):**
  - When master setting `pos_cash_drawer_enabled` is **`OFF`** (default for existing stores), Cash Drawer-specific checkout controls (denomination entry, drawer kick trigger, Cash In/Out, No-Sale Open) are hidden/disabled cleanly while normal cash sales proceed identically via standard `CashPaymentModel`. Historical cash drawer records remain intact in read-only reports.
  - When Cash Drawer is **`ON`**, behavior follows `pos_cd_require_checkout_denominations` (`false` by default) and `pos_cd_denomination_tracking` (`true` by default): unless the store explicitly turns ON `"Require denomination breakdown during cash checkout"`, cashiers retain 1-click checkout speed using quick-tender presets (`Exact`, `+100`, `+500`, `+1000` or active-currency equivalents) or direct numeric `tendered_amount` entry.
- **Scenario D (Mixed / Split Payment with Cash):**
  - Fixes current limitation in `CashPaymentModel.js:62-104`:
  - Example: Total `৳1,350.00` = `bKash/Card: ৳500.00` + `Cash tendered: ৳1,000.00`.
  - Validation rule:
    - Non-cash rows (`drawer_impact_type != 'cash'`) total (`500`) **must not exceed** `grand_total` (`1350`).
    - Total **applied** across all rows must equal `grand_total` (if `PAID`) or `< grand_total` (if `PARTIAL`).
    - Cash row tracks `tendered_amount = 1000.00`, `applied_amount = 850.00`, `change_amount = 150.00`.
    - Net Cash Drawer impact = `+850.00` (`tendered 1000 - change 150`).

### 4.2 Keyboard & Insufficient Payment UX
- **Keyboard flow:** `F9` / `Pay` opens Cash Payment Modal focusing Tendered input (auto-selected for instant typing); `[1..9]` or quick pill shortcuts; `Enter` confirms when valid (`sufficient` + payment methods chosen); `Ctrl+Enter` = `Submit & Print` (+ Drawer Kick if configured).
- **Insufficient Validation:** When `payment_status == PAID` and `(nonCashSum + cashTendered) < grandTotal`, `Submit` is disabled with an inline shortage pill (`Short by ৳...`) unless cashier explicitly switches status to `Partial` (`3`) or `Unpaid` (`2`) (respecting customer credit rules).

---

## 5. Phase 4 — Hardware Cash Drawer Architecture

### 5.1 Hardware Compatibility & Browser Constraint Assessment

| Integration Path | How It Works | Compatibility & Requirements | Limitations in Web SaaS (`pos.ddgbd.com`) | Classification |
|---|---|---|---|---|
| **1. ESC/POS Printer + RJ11/RJ12 Kick (`ESC p`)** | Standard cash drawers plug via RJ11/RJ12 into a compatible POS thermal receipt printer (Epson TM, Star, Xprinter, Rongta, BIXOLON). Printer triggers the 12V/24V solenoid on receiving raw ESC/POS bytes (`1B 70 00 19 FA` Pin 2 or `1B 70 01 19 FA` Pin 5). | **Compatible** with most ESC/POS thermal printers connected via USB, Serial, or LAN/Wi-Fi. **Incompatible** with standard office ink/laser printers or browser PDF `window.print()` alone (OS print drivers strip raw ESC/POS commands unless configured for raw passthrough). | Browser `window.print()` **cannot** send `ESC p` drawer kick commands reliably; `PrintData.js` relies exclusively on `window.print()` today. | **Confirmed** (code absence) / **Not Verified** (per-vendor printer models) |
| **2. Network / LAN / Wi-Fi Thermal Printer (TCP Port `9100`)** | Printer has static LAN IP (e.g., `192.168.1.50:9100`) accepting raw ESC/POS TCP socket packets. | Highly reliable; no OS USB driver conflicts; shared across multiple POS tablets/PCs on store LAN. | A **cloud-hosted HTTPS SPA (`pos.ddgbd.com`) or cloud PHP server cannot open a direct raw TCP socket to a store's private `192.168.x.x` LAN IP** due to Browser Mixed Content / CORS / lack of raw TCP APIs and NAT. Requires a **local bridge service** on the store LAN. | **Confirmed** (web platform spec) |
| **3. Browser WebSerial / WebUSB** | Chromium (`Chrome` / `Edge` on Desktop/Android) APIs (`navigator.serial`, `navigator.usb`) send raw `Uint8Array` ESC/POS bytes directly from React over HTTPS (`https://pos.ddgbd.com` or `http://localhost`) after one-time user port/device permission grant. | Zero extra install for Serial/CDC-ACM/FTDI/CH340 printers and WebUSB-capable printers on Chrome/Edge/Android. | **Unsupported** in Safari/iOS and Firefox. On **Windows & macOS**, OS printer class drivers (`usblp` / CUPS / Windows USB Printing Support) often **claim the USB interface**, blocking `navigator.usb.claimInterface()` unless replaced with WinUSB (`Zadig`) or switched to Virtual COM Port (`WebSerial`). | **Confirmed** (Web API platform limits) / **Not Verified** (user hardware) |
| **4. Optional Local Desktop / LAN Bridge Service (`StockMate Print Bridge`)** | Lightweight local agent (`Node.js`/`Go`/Electron or QZ Tray-compatible WebSocket/HTTP agent on `127.0.0.1:17890` or LAN gateway) holding OS printer/USB/Serial/TCP `:9100` connections. | Solves LAN TCP `:9100`, OS USB printer spooler conflicts, silent auto-print without browser dialog, Safari/Firefox compatibility, and deterministic RJ11/RJ12 kick. | Requires one-time local installation on the store's POS terminal / local server. Must authenticate requests with a signed short-lived store token and restrict `Origin` CORS headers. | **Confirmed** (architectural requirement) |

### 5.2 Adapter & Provider Architecture

Both Backend (configuration, command audit, capability registry) and Frontend (runtime device execution) implement a clean **Provider Strategy**:

```
Frontend Runtime (CashDrawerClientService)
 ├── ManualCashDrawerProvider          (Always available; logs operational open event via API; zero hardware needed)
 ├── WebSerialEscPosProvider           (Optional Chromium serial/virtual-COM ESC/POS kick + receipt bytes)
 ├── WebUsbEscPosProvider              (Optional Chromium direct USB class fallback where OS permits)
 └── LocalBridgeCashDrawerProvider     (Calls StockMate Local Bridge / localhost HTTP/WS -> supports USB Spooler, Serial, & LAN TCP:9100)

Backend Configuration & Audit (App\Services\CashDrawer\)
 ├── Contracts\CashDrawerProviderInterface   (capabilities(), validateConfig(), buildCommandSpec(), recordOpenEvent())
 ├── Providers\ManualCashDrawerProvider
 ├── Providers\EscPosCashDrawerProvider       (supports connection_type: local_bridge | lan_tcp_9100 | web_serial | web_usb)
 └── PrinterConnectionService                 (manages cash_drawer_devices table, pin 2/5 pulse timings, health status, & capability detection)
```

- **Device Configuration (`cash_drawer_devices` + `settings` Cash Drawer keys):** Master store enablement (`pos_cash_drawer_enabled = false` default), operation mode (`pos_cash_drawer_mode`: `manual` | `physical` | `hybrid`), and per-terminal hardware specs: `store_id`/`tenant_id`, `register_terminal_id`, `name`, `connection_type` (`receipt_printer` | `usb` | `lan`), `transport` (`none` | `local_bridge` | `network_tcp` | `web_serial` | `web_usb`), `host`, `port` (`9100`), `printer_name`, `paper_width` (`80mm`/`58mm`), `drawer_kick_pin` (`2` or `5`), `pulse_on_ms` (default `100`), `pulse_off_ms` (default `500`), `escpos_hex_override` (optional custom hex), `auto_open_on_cash_sale`, `auto_open_on_refund`, `auto_open_on_cash_in_out`, `last_health_status`, `last_health_checked_at`, `last_error`. Sensitive fields (e.g. `bridge_secret` / auth tokens) are stored server-side only and masked (`*_configured`) identically to `SettingAPIController::TENANT_SECRET_KEYS`.
- **Availability Detection:** Frontend detects browser support (`'serial' in navigator`, `'usb' in navigator`, localhost bridge `/health` probe with 800ms timeout) and exposes live connection status badge (`Connected`, `Unavailable / Manual Fallback`, `Offline`) and sanitized `last_error`.

### 5.3 Strict Decoupling: Payment Confirmation vs Hardware Drawer Kick

> [!IMPORTANT]
> **Critical Guarantee:** Financial commit and physical drawer actuation MUST NEVER share an atomic rollback boundary.

Execution sequence at POS Checkout:
1. Cashier clicks `Submit` / `Submit & Print`.
2. **Step 1 (Financial Truth):** `POST /api/sales` runs with `Idempotency-Key`. Inside `DB::transaction()`, StockMate commits `Sale`, `SaleItem`s, `SalesPayment`s, `CashCount` (if entered), and appends a `cash_drawer_movements` ledger entry (`sale_cash_in`, `net_amount = tendered - change`) against the open shift.
3. **Step 2 (Hardware Trigger — Post-Commit Only):** Only **after** HTTP `201`/`200` confirms sale persistence, `CashDrawerClientService` inspects the active terminal's provider and payment methods (`hasCashMovement || shouldOpenOnRefund`).
   - **If provider is `manual_only` or hardware unavailable:** Logs a `cash_drawer_events` record (`trigger_type = 'sale_checkout'`, `execution_mode = 'manual'`, `status = 'logged'`). Never blocks or alarms the cashier.
   - **If provider is ESC/POS hardware:** Attempts `openDrawer(pin, pulseOnMs, pulseOffMs)`.
     - On success -> `POST /api/cash-drawer/events` logs `execution_mode = 'hardware_escpos'`, `status = 'hardware_confirmed'`.
     - On failure (printer unplugged, paper jam, bridge offline, WebSerial disconnected) -> `POST /api/cash-drawer/events` logs `status = 'hardware_failed'` with `error_message`; UI shows a **non-destructive amber banner** (`"Sale #SA_xxx recorded successfully. Cash drawer did not open automatically — check printer cable or use Manual Open."`) with `Retry Kick` and `Log Manual Open` buttons. **The sale is NEVER rolled back, voided, or retried.**

---

## 6. Phase 5 — Manual Cash Drawer Mode

Manual mode is a **first-class operational mode**, not a degraded error state, usable indefinitely by stores without compatible hardware:
- **Explicit Mode Setting:** Store/terminal configured as `pos_cash_drawer_mode` = `'manual'` (or `'hybrid'` with automatic manual fallback when hardware is disconnected).
- **Manual "Open Drawer" Event:** Dedicated `"Open Drawer"` button on POS header/register screen prompts for a mandatory **reason** (`Customer Change`, `Petty Cash Out`, `Bank Drop`, `Count Verification`, `Other`), requires `open_cash_drawer_manual` permission, and inserts an immutable row into `cash_drawer_events` (`execution_mode = 'manual'`, `status = 'manual_recorded'`, `reason`, `actor_user_id`, `shift_id`).
- **Clear Hardware vs Manual Distinction:** Reports, shift timelines, and audit logs use distinct badges (`[Hardware Kick Confirmed]`, `[Manual Log Only — No Hardware Signal]`, `[Hardware Failed -> Manual Fallback]`) so an auditor never confuses a software click with a verified physical solenoid pulse.
- **Full Accounting Parity:** Opening float, Cash Received, Optional Denomination Count, Change Returned, Cash In, Cash Out, and Closing Physical Cash Count operate identically regardless of hardware availability.

---

## 7. Phase 6 — Cashier Shift & Reconciliation Architecture

### 7.1 Register Terminals & Multi-Cashier / Multi-Shift Support

Current `pos_register` mixes terminal configuration and shift instances, lacks `terminal_id`, and breaks when multiple open registers exist (**Confirmed**).

**Proposed Entities:**
1. **`pos_register_terminals`** (Master list of physical/logical counters per store, e.g., `"Counter 1"`, `"Counter 2 (Express)"`):
   - Multi-register stores can run Counter 1 and Counter 2 concurrently; single-counter stores auto-provision `"Default Register"`.
   - Enforce **at most one `open` shift per `register_terminal_id`** AND **at most one `open` shift per `assigned_cashier_id` within a store** (using transactional `lockForUpdate()` + DB partial/generated unique constraint `active_shift_lock_key` so two concurrent open requests cannot race!).
2. **`pos_register_shifts`** (or backward-compatible extension of `pos_register` with legacy fields synced for `RegisterReport`):
   - Tracks `register_terminal_id`, `opened_by_user_id`, `assigned_cashier_id`, `closed_by_user_id`, `approved_by_user_id`, `currency_id`, `opened_at`, `closed_at`, `reconciled_at`.
   - Status lifecycle: `open` -> `closed_pending_review` (if variance exceeds tolerance or approval enabled) -> `reconciled` (immutable) | `disputed`.
   - Handover support: Manager can reassign or close a shift and open the next cashier's shift cleanly without mixing sales windows.

### 7.2 Shift Ledger & Exact Cash Reconciliation Formula

Instead of re-querying `Sale->created_at` retroactively, every cash event during an active shift appends an immutable row to **`cash_drawer_movements`** referencing `shift_id`:
- `opening_float` (`+`)
- `sale_cash` (`+` net cash collected = `tendered_amount - change_amount`, whether from POS checkout or `capture-payment` collected by that cashier during that shift!)
- `cash_in` (`+` float top-up / petty cash deposit, mandatory reason)
- `cash_out` (`-` supplier cash payout / bank drop / petty cash withdrawal, mandatory reason)
- `refund_cash` (`-` cash actually refunded on `SaleReturn` **when refunded via Cash payment method** and `payment_status == PAID`!)
- `sale_payment_reversal` (`-` reversing a mistakenly entered cash payment)

**Exact Reconciliation Formula:**
$$\text{Expected Closing Cash} = \text{Opening Float} + \text{Cash Sales (Net)} + \text{Cash In} - \text{Cash Out} - \text{Cash Refunds}$$
$$\text{Cash Variance} = \text{Counted Physical Cash} - \text{Expected Closing Cash}$$
- `Variance < 0` = **Cash Shortage**; `Variance > 0` = **Cash Over / Overage**; `Variance == 0` = **Balanced**.
- **Blind Close Option** (recommended store config `pos_blind_shift_close = false|true`): When `true`, the cashier enters their physical denomination count **without** first seeing `Expected Closing Cash` (`PosCloseRegisterDetailsModel.js:32` currently leaks & pre-fills `total_cash_amount`!), preventing rubber-stamped counts; supervisor sees full variance comparison immediately upon submission.
- **Snapshot & Immutability:** On shift close, exact per-method totals (`JSON` / child `shift_payment_method_totals` table + legacy summary columns) are frozen. Closed/reconciled shift rows and closed-shift `cash_drawer_movements` reject mutations (`422` / `403`); post-close corrections require supervisor approval via `ApprovalWorkflowService` and post adjusting audit entries rather than editing history.

---

## 8. Phase 7 — Security, Tenant Isolation & Financial Integrity

1. **Tenant & Store Isolation:**
   - Every new table (`currency_denominations`, `pos_register_terminals`, `cash_drawer_devices`, `cash_drawer_movements`, `cash_drawer_events`, `cash_counts`, `cash_count_items`) carries `tenant_id` (using `BelongsToTenant` + `Multitenantable`, matching `Sale`, `POSRegister`, `PaymentMethod`).
   - All foreign keys (`terminal_id`, `shift_id`, `payment_method_id`, `sale_id`, `sale_return_id`) validated with `TenantExists` and scoped queries so Store A cannot open/inspect Store B's registers or drawers.
2. **Account Owner vs Delegated Staff Separation:**
   - **Account Owner (`admin` / `subscription_owner`):** Exclusive control over `Payment Methods` CRUD (preserving Phase 1 Decision #1) and sensitive financial overrides unless explicitly permitted.
   - **Admin / Manager:** Terminal/device setup, custom denominations, Cash In/Out approval, blind-close configuration, variance reconciliation approval, multi-cashier shift reports.
   - **Cashier (`system_preset_pos_operator`):** Own shift open, POS cash checkout, own cash-in/out (within limit if configured), own shift close, view own current shift summary (hidden expected cash if blind close enabled), manual drawer open *only* if granted `open_cash_drawer_manual` (mandatory reason logged). **Cannot** approve own shortage/overage, modify closed shifts, or view other cashiers' registers.
3. **Immutable Ledger & Transaction Atomicity:**
   - All financial mutations (`POST /sales`, `capture-payment`, `sales-return`, `cash-in`, `cash-out`, `shift/open`, `shift/close`, `shift/reconcile`) execute inside `DB::transaction()` with pessimistic `lockForUpdate()` on the target `pos_register_shifts` (and `sales` where applicable) row.
   - **Zero Direct Balance Updates:** `expected_cash` / `closing_cash` are derived strictly from the append-only `cash_drawer_movements` ledger (`entry_type`, `direction`, `amount`, `balance_after` or deterministic ledger sum) + immutable `cash_counts` snapshots.
   - Also fix the existing security gaps identified in Phase 1 before/alongside Cash Drawer Phase A (`SalesPaymentRepository` missing `lockForUpdate()` / `lifecycle_state` check / validation / `$fillable` protection; `SaleRepository::updateSaleCalculation()` missing `PaymentMethod` tenant check).
4. **Idempotency Extensions:**
   - Expand `SaleIdempotencyService::computePayloadHash()` to hash `received_amount`, `tendered_amount`, `payment_details`, and `denomination_breakdown`, and add idempotency protection (`Idempotency-Key`) to `shift/open`, `cash-in`, `cash-out`, `shift/close`, and `cash-drawer/events` (preventing double cash drops or duplicate shift closures on network retries).
5. **Mandatory Reasons & Audit Trail:**
   - Server-side `required|string|min:3|max:500` `reason` on Cash In/Out, Manual Drawer Open (No Sale), Closed-Shift Reversal/Adjustment, and Reconciliation Variance Approval.
   - Events write to both `cash_drawer_movements` / `cash_drawer_events` and `LifecycleAuditService` (`lifecycle_audit_logs`).

---

## 9. Phase 8 — UI/UX Design Blueprint (StockMate Orange / Navy System)

All interfaces follow StockMate's established design tokens (`#EA580C` primary orange, `#0F172A` navy text/accents, `#FFF7ED` / `#FFEDD5` subtle orange highlights, `#E2E8F0` borders, `12px` card radius, responsive grid breakpoints `<768px` mobile / `768–1199px` tablet / `>=1200px` desktop).

### 9.1 POS Cash Payment Modal
- **Desktop Layout (`lg` 2-pane modal):**
  - **Left Pane (Tender & Payment):** Status selector (`Paid` / `Partial` / `Unpaid`), Payment Rows (`Cash` default, `+ Split Payment` button), **Quick Tender Strip** (`Exact ৳1,350`, `৳1,400`, `৳1,500`, `৳2,000`), direct `Cash Tendered` numeric input, and collapsible **"Count by Denomination"** accordion (expands inline or opens side-by-side keypad grid).
  - **Right Pane (Financial Summary Card, `#F8FAFC` / `#EA580C` highlight):** `Items`, `Subtotal`, `Tax`, `Discount`, `Shipping`, bold `Grand Total`, live `Total Tendered`, and large color-coded pill: **Green `Change Due: ৳150.00`** (`>= 0`) or **Red `Balance Due / Short: ৳...`** (`< 0`).
  - **Footer:** `Cancel`, `Submit (F10)`, Primary Orange `Submit & Print (Ctrl+Enter)` + subtle drawer-status pill (`[ESC/POS Ready]` or `[Manual Drawer Mode]`).
- **Mobile/Tablet:** Single stacked scrollable body with pinned sticky `Grand Total / Change / Submit` footer.

### 9.2 Denomination Counter Component (Reusable Widget)
- Reusable across Opening Float, Checkout Tendered/Change, Cash In/Out, Shift Closing, and Spot Audit.
- **2-Column Compact Grid (Desktop/Tablet) / 1-Column Touch Rows (Mobile):**
  - Each active denomination row renders: Currency Note/Coin badge (`৳1,000` orange/navy pill), `-` stepper button, numeric keyboard-tabbable quantity input (`inputMode="numeric"`), `+` stepper button, and right-aligned `= ৳3,000.00` tabular-nums subtotal.
  - Top bar: `Reset All (0)` button, optional `Notes Only / Coins` filter, live sticky **`Counted Total: ৳...`** header.
  - Zero disruption: clicking `+`/`-` or typing updates parent `tendered_amount` / `cash_in_hand` immediately.

### 9.3 Cash Drawer Settings Section (Inside Existing POS Settings Page — `/user/pos-settings`)

> [!IMPORTANT]
> **Single Settings Page Rule:** Do **NOT** create a separate `/user/cash-drawer-settings` page or extra tab in `SettingsSecondaryNav`. Embed **Section D — Cash Drawer Settings** directly inside [PosSetting.js](file:///Users/macminim4/Projects/StockMate/resources/pos/src/components/settings/PosSetting.js) below **POS Display Options** and above the shared bottom **`.pos-settings-actions` (`Reset to Defaults` / `Save`)** bar, reusing exact classes and CSS tokens from [PosSetting.css](file:///Users/macminim4/Projects/StockMate/resources/pos/src/components/settings/PosSetting.css) (`--sm-orange: #FF6B00`, `--sm-text-primary: #181C32`, `--sm-border: #E5E7EB`).

#### A. Visual Hierarchy & Placement inside `PosSetting.js`
1. **Existing Header (`sm-settings-header`):** Retains POS Settings title, subtitle (updated cleanly to mention cash drawer & register options), and `Manage POS Display Order` button.
2. **Existing Section A:** `POS Warehouse Availability` (`.pos-settings-section`)
3. **Existing Section B:** `Product Grid Layout` (`.pos-settings-section`)
4. **Existing Section C:** `POS Display Options` (`.pos-settings-section`)
5. **New Section D:** **`Cash Drawer Settings`** (`.pos-settings-section`, collapsible subsections below master toggle)
6. **Existing Unified Bottom Footer (`.pos-settings-actions`):** Shared `Reset to Defaults` (with confirmation modal preserving warehouse & unrelated store settings) and single primary `#FF6B00` **`Save`** button (`disabled={!isDirty || isSaving}`), dispatching `editPosSetting(formData)` atomically to `POST /api/pos-settings/update`.

#### B. Section D Subsections & Exact Controls

1. **Master Header & Enable Cash Drawer Switch (Top of Section D):**
   - Header left: Title `Cash Drawer Settings` + subtitle `Configure cash drawer tracking, physical/manual mode, cash handling rules, and store currency denominations.`
   - Header right: Status pill badge (`bg-light-primary text-primary` -> `Disabled` | `Manual Mode` | `Physical Mode` | `Hybrid Mode`).
   - Prominent top toggle row (mirrors `Auto-select Default Warehouse on POS Load` layout at `PosSetting.js:409-428`):
     - Label: **`Enable Cash Drawer`** (`pos_cash_drawer_enabled`, Bootstrap `.form-check.form-switch.form-switch-sm` in StockMate `#FF6B00` orange). Default for existing stores: **`OFF` (`false`)**.
     - Helper text: *"When OFF, normal cash sales continue unaffected, POS cash drawer controls and hardware drawer-kick commands are hidden/disabled, and all historical shift and drawer records remain safely preserved."*
     - **State Behavior when `OFF`:** Dependent subsections (Operation Mode, Cash Handling Options, Hardware Options, Denomination Configuration) collapse smoothly or render visually disabled (`opacity-60`, inputs `disabled`) with a calm neutral banner confirming historical data retention.

2. **Subsection D1 — Cash Drawer Operation Mode (Visible/Active when Enabled):**
   - Uses exact `.pos-grid-columns-group` segmented option-card UI (3 equal columns on desktop/tablet, 1–2 columns `<768px`, `2px solid #FF6B00` + `#FFF1E6` fill on selected card):
     - **`Manual Mode`** (`manual`): No physical hardware required. Logs manual open events, float, Cash In/Out, and denomination counts cleanly.
     - **`Physical Mode`** (`physical`): Integrates with ESC/POS hardware (`Receipt Printer`, `USB`, or `LAN` via supported bridge/WebSerial/WebUSB) to fire RJ11/RJ12 drawer kicks automatically.
     - **`Hybrid Mode`** (`hybrid`, recommended default upon first enable): Supports full manual drawer controls alongside optional physical drawer kicks with automatic non-blocking manual fallback if hardware is unavailable.

3. **Subsection D2 — Cash Handling Options (`.pos-display-grid` + `.pos-display-toggle-card` Cards):**
   - Uses the exact horizontal toggle card grid from `POS Display Options` (`Show`/`Hide` or `On`/`Off` status text + orange `.form-check-input` switch), responsive `repeat(auto-fill, minmax(260px, 1fr))` -> 1-col on mobile:
     - `Enable denomination tracking` (`pos_cd_denomination_tracking`, default **`ON`**)
     - `Require denomination breakdown during cash checkout` (`pos_cd_require_checkout_denominations`, default **`OFF`**; auto-disabled if `denomination tracking` is `OFF`)
     - `Allow cash over-tendering and calculate change` (`pos_cd_allow_over_tender_change`, default **`ON`**)
     - `Enable opening cash balance` (`pos_cd_opening_cash_balance`, default **`ON`**)
     - `Enable cash-in and cash-out` (`pos_cd_cash_in_out`, default **`ON`**)
     - `Enable closing cash count` (`pos_cd_closing_cash_count`, default **`ON`**)
     - `Enable blind closing` (`pos_cd_blind_closing`, default **`OFF`**; disabled if `closing cash count` is `OFF`)
     - `Enable cash variance tracking` (`pos_cd_variance_tracking`, default **`ON`**; disabled if `closing cash count` is `OFF`)

4. **Subsection D3 — Hardware Options (Collapsible Accordion; Active in `physical` / `hybrid` Mode, Dimmed w/ Notice in `manual` Mode):**
   - Optional configuration — manual mode operates independently without hardware.
   - **Connection Type** segmented selector: `Receipt Printer (ESC/POS RJ11/RJ12)` | `USB` | `LAN (TCP/9100 via Local Bridge)`.
   - **Connection Target Inputs (Scoped by Connection Type):**
     - `Receipt Printer` / `USB`: Device/Printer identifier or WebSerial/WebUSB pairing selector + optional `Local Bridge URL` (default `http://127.0.0.1:17890`) & `Bridge Auth Configured` masked indicator (never exposing raw secret values).
     - `LAN`: Printer IP (`host`, e.g., `192.168.1.50`), Port (`9100`), + Local Bridge relay warning note (explaining browser cannot open raw private LAN TCP sockets directly).
   - **Hardware Toggles & Kick Specs:**
     - `Auto-open physical drawer after successful cash payment` (`pos_cd_auto_open_on_cash_sale`, default `ON` in `physical`/`hybrid`).
     - Kick Pin (`Pin 2 (Standard)` / `Pin 5`), Paper Width (`80mm` / `58mm`).
   - **Health & Diagnostic Row:**
     - Live status pill: `Connected` (green) / `Not Configured` (gray) / `Bridge Offline` / `Last Error` (amber/red, sanitized message only — zero secrets/stack traces).
     - **`Test Drawer Connection / Open Command`** button (`.btn-outline-primary`, matching `Upload Audio` orange outline button) — sends non-financial `device_test` kick + logs `cash_drawer_events` (`trigger_type = 'device_test'`).

5. **Subsection D4 — Denomination Configuration (Collapsible Accordion; Active when `Enable denomination tracking` is `ON`):**
   - **Store Currency Selector / Sync Card:** Displays active store currency (`Currency` from `settings.currency` -> `currencies` table, e.g. `BDT (৳)` or `USD ($)`), allowing store-scoped selection/preview without hardcoding BDT for non-BDT stores.
   - **Denomination Toggle Grid:** Responsive `.pos-display-grid` cards for all notes/coins of the selected currency (e.g., for BDT: `৳1000, ৳500, ৳200, ৳100, ৳50, ৳20, ৳10, ৳5, ৳2, ৳1`), each with type badge (`Note`/`Coin`), active/inactive orange toggle, and keyboard-accessible order.
   - Inline actions: **`+ Add Custom Denomination`** (modal/inline row validated in minor units `> 0`) and **`Restore Currency Defaults`** (`btn-light-secondary`).
   - All toggles & edits mark `isDirty = true` (or batch cleanly with Section D state) so clicking the single bottom **`Save`** button saves POS Display + Warehouse + Cash Drawer settings consistently.

#### C. Backend Settings Structure, Defaults & Security Contracts
- **Setting Keys (`settings` table, scoped by active `tenant_id` via `SettingRepository`):**
  - `pos_cash_drawer_enabled`: `'false'` *(Default `OFF` for all existing stores)*
  - `pos_cash_drawer_mode`: `'hybrid'` (`'manual' | 'physical' | 'hybrid'`)
  - `pos_cd_denomination_tracking`: `'true'`
  - `pos_cd_require_checkout_denominations`: `'false'`
  - `pos_cd_allow_over_tender_change`: `'true'`
  - `pos_cd_opening_cash_balance`: `'true'`
  - `pos_cd_cash_in_out`: `'true'`
  - `pos_cd_closing_cash_count`: `'true'`
  - `pos_cd_blind_closing`: `'false'`
  - `pos_cd_variance_tracking`: `'true'`
  - `pos_cd_auto_open_on_cash_sale`: `'true'`
  - `pos_cd_bridge_secret`: *(Server-only secret if local bridge pairing token is configured — added to `SettingAPIController::TENANT_SECRET_KEYS` so API responses emit ONLY `pos_cd_bridge_secret_configured: true/false`, **never** the raw token or host credentials!)*
- **Read vs Write Authorization Separation:**
  - **Runtime Read (`GET /api/settings`):** Accessible to POS Cashiers (`view_pos_screen`) so `PosMainPage.js` knows `pos_cash_drawer_enabled`, `pos_cash_drawer_mode`, Cash Handling toggles, and safe device capabilities (`drawer_mode`, `transport`, `paper_width`, `auto_open_on_cash_sale`), with **zero hardware credentials, tokens, internal LAN host secrets, or raw diagnostics exposed** to non-admin roles.
  - **Configuration Write (`POST /api/pos-settings/update` & `/api/denominations/*` & `/api/cash-drawer/device-settings`):** Restricted strictly to authorized store administrators (`permission:manage_setting`, `plan_feature:pos_management`, `active_role`), with sensitive hardware credential updates (`bridge_secret`) and store-currency overrides audited via `LifecycleAuditService` (and optionally restricted to `subscription_owner` / `system_preset_admin` if tenant security policy mandates).
  - **Disable Guard (Data Preservation):** Switching `pos_cash_drawer_enabled` from `ON` to `OFF` updates only the boolean setting key; backend controllers strictly forbid deleting or cascading `pos_register_shifts`, `cash_drawer_movements`, `cash_counts`, or `cash_drawer_events`.

### 9.4 Register Opening Modal / Screen
- Appears cleanly for **ALL** POS users (fixing `PosMainPage.js:1237`) when entering POS without an active open shift.
- Fields: `Register Terminal` dropdown (defaults to last/single terminal, hides if 1), `Cashier` badge, `Opening Float` amount (`>= 0`, quick previous-closing carryover option if enabled), expandable `Denomination Counter` (required if store enforces opening denomination count), optional `Opening Notes`, and Orange `Open Register Shift` CTA.

### 9.5 Cash In / Cash Out Modal
- Accessible from POS Header (`Register` menu -> `Cash In / Cash Out` + `Open Drawer (No Sale)`) when an active shift is open.
- **Segmented Toggle:** `[+ Cash In (Deposit / Top-up)]` vs `[- Cash Out (Payout / Bank Drop)]`.
- Fields: `Amount` (`> 0`), optional `Denomination Breakdown`, `Category` (`Float Top-Up`, `Bank Drop`, `Supplier Petty Cash`, `Courier / Utilities`, `Other`), mandatory `Reason / Reference` textarea, optional `Trigger Drawer Open` checkbox, Submit button (`#EA580C`). Immediately prints optional Cash In/Out voucher receipt.

### 9.6 Cashier Shift Closing Modal / Page
- Triggered from POS Header -> `Close Register`:
  - **Standard Close View:** Shows Shift Window (`Opened At`, `Terminal`, `Cashier`), `Opening Float`, `Net Cash Sales`, `Cash In`, `Cash Out`, `Cash Refunds`, non-cash tender breakdown (`Card`, `bKash`, `Bank Transfer`, etc.), `Expected Closing Cash` (hidden if `Blind Close` is enabled!), `Counted Closing Cash` (powered by Denomination Counter), live `Variance` badge (`Over +৳0`, `Short -৳50`, `Balanced`), `Closing Notes`, and `Close Shift & Print Z-Report` button.

### 9.7 Physical Cash Reconciliation & Supervisor Approval View
- Accessible under `Register Management` / `Reports` / `Lifecycle & Approvals` for Managers/Admins:
  - Queue of shifts with status `Closed — Pending Review` (highlighted orange if `|variance| > threshold` or `blind_close = true`).
  - Side-by-side comparison: Cashier Counted Denominations vs Expected Ledger Breakdown vs Supervisor Recount Denominations (optional), itemized `cash_drawer_movements` & `cash_drawer_events` (`Hardware Confirmed` vs `Manual Open Logged` count), mandatory approval/dispute notes, and actions: `Approve & Lock Shift` | `Record Recount & Reconcile` | `Flag Discrepancy`.

### 9.8 Cash Drawer & Shift Reports
- Added alongside `Register Reports` (and linked inside sidebar `Reports` submenu):
  - Filters: Date Range, Store (`ActiveStoreIndicator`), Register Terminal, Cashier, Shift Status, Drawer Event Mode (`All | Hardware Confirmed | Manual Only | Failed Kick`).
  - KPI Strip (4 StockMate cards): `Total Cash Collected (Net)`, `Total Cash Refunds & Payouts`, `Net Variance (Shortage / Overage)`, `Manual No-Sale Opens / Failed Kicks`.
  - Drill-down Shift Detail Drawer/Print View (`Z-Report` / `X-Report`) showing opening/closing denomination tables, every payment method sum, all Cash In/Out movements with reasons, and hardware/manual open event audit log.

---

## 10. Database Design Proposal

All new tables include `tenant_id` (FK -> `tenants.id` `RESTRICT`/`CASCADE` matching existing conventions, scoped via `BelongsToTenant` + `Multitenantable`) and strict foreign keys (`ON DELETE RESTRICT` on financial tables).

```mermaid
erDiagram
    pos_register_terminals ||--o{ pos_register_shifts : hosts
    pos_register_terminals ||--o| cash_drawer_devices : binds
    pos_register_shifts ||--o{ cash_drawer_movements : records
    pos_register_shifts ||--o{ cash_drawer_events : logs
    pos_register_shifts ||--o{ cash_counts : snapshots
    pos_register_shifts ||--o{ sales_payments : collects
    cash_counts ||--|{ cash_count_items : breaks_down
    currencies ||--o{ currency_denominations : defines
```

### 10.1 Core Proposed Tables & Columns

| Table | Key Columns | Constraints & Indexes | Purpose |
|---|---|---|---|
| **`currency_denominations`** | `id`, `tenant_id` (nullable FK `tenants.id`), `currency_id` (FK `currencies.id`), `value` `DECIMAL(12,2)`, `value_minor` `BIGINT UNSIGNED`, `label` `VARCHAR(32)`, `type` `ENUM('note','coin')`, `sort_order` `SMALLINT`, `is_active` `BOOLEAN` | Unique `['tenant_id', 'currency_id', 'value_minor']`; Index `['currency_id', 'is_active', 'sort_order']` | Global defaults (`tenant_id IS NULL`) + store overrides for BDT, USD, etc. |
| **`pos_register_terminals`** | `id`, `tenant_id`, `name` `VARCHAR(100)`, `code` `VARCHAR(32)`, `warehouse_id` (nullable FK `warehouses.id`), `is_active` `BOOLEAN`, `is_default` `BOOLEAN` | Unique `['tenant_id', 'code']`, Index `['tenant_id', 'is_active']` | Multi-counter register registry per store. |
| **`pos_register_shifts`** *(or additive evolution of `pos_register`)* | `id`, `tenant_id`, `legacy_pos_register_id` (nullable FK), `terminal_id` (FK `pos_register_terminals.id`), `opened_by_user_id` (FK `users.id`), `assigned_cashier_id` (FK `users.id`), `closed_by_user_id` (nullable FK), `approved_by_user_id` (nullable FK), `currency_id` (FK), `status` `ENUM('open','closed_pending_review','reconciled','disputed')`, `active_terminal_lock` `VARCHAR(128)` nullable, `active_cashier_lock` `VARCHAR(128)` nullable, `opening_float` `DECIMAL(15,2)`, `expected_cash_sales` `DECIMAL(15,2)`, `expected_cash_refunds` `DECIMAL(15,2)`, `expected_cash_in` `DECIMAL(15,2)`, `expected_cash_out` `DECIMAL(15,2)`, `expected_closing_cash` `DECIMAL(15,2)`, `counted_closing_cash` `DECIMAL(15,2)` nullable, `cash_variance` `DECIMAL(15,2)` nullable, `is_blind_close` `BOOLEAN`, `method_totals_snapshot` `JSON` nullable, `opening_notes` `TEXT` nullable, `closing_notes` `TEXT` nullable, `approval_notes` `TEXT` nullable, `opened_at`, `closed_at` nullable, `reconciled_at` nullable | Unique `active_terminal_lock` (NULL when closed), Unique `active_cashier_lock` (NULL when closed); Index `['tenant_id', 'status', 'opened_at']` | Enforces 1 active shift per terminal & cashier via atomic DB lock keys + stores frozen financial snapshot. |
| **`cash_drawer_movements`** | `id`, `tenant_id`, `shift_id` (FK `pos_register_shifts.id` RESTRICT), `actor_user_id` (FK `users.id`), `movement_type` `ENUM('opening_float','sale_cash','refund_cash','cash_in','cash_out','payment_reversal','reconciliation_adjustment')`, `direction` `ENUM('in','out')`, `amount` `DECIMAL(15,2)`, `tendered_amount` `DECIMAL(15,2)` nullable, `change_amount` `DECIMAL(15,2)` nullable, `reference_type` `VARCHAR(40)` nullable (`sale`, `sale_return`, `sales_payment`, `manual`), `reference_id` `BIGINT UNSIGNED` nullable, `reason_code` `VARCHAR(50)` nullable, `reason` `VARCHAR(500)` nullable, `idempotency_key` `VARCHAR(128)` nullable, `cash_count_id` (nullable FK `cash_counts.id`), `occurred_at`, `created_at` *(append-only; no updates/deletes)* | Unique `['tenant_id', 'actor_user_id', 'idempotency_key']`; Index `['shift_id', 'movement_type', 'occurred_at']`; Index `['reference_type', 'reference_id']` | Immutable cash ledger backing expected closing cash. |
| **`cash_counts`** | `id`, `tenant_id`, `shift_id` (FK `pos_register_shifts.id`), `currency_id` (FK), `context` `ENUM('opening_float','checkout_tendered','checkout_change','cash_in','cash_out','spot_check','closing_count','reconciliation_recount')`, `reference_type` nullable, `reference_id` nullable, `total_amount` `DECIMAL(15,2)`, `counted_by_user_id` (FK `users.id`), `notes` `VARCHAR(500)` nullable, `counted_at` | Index `['shift_id', 'context']` | Snapshot header for any denomination count event. |
| **`cash_count_items`** | `id`, `cash_count_id` (FK `cash_counts.id` CASCADE), `denomination_id` (nullable FK `currency_denominations.id` SET NULL), `denomination_value` `DECIMAL(12,2)`, `denomination_type` `ENUM('note','coin')`, `quantity` `INT UNSIGNED`, `subtotal` `DECIMAL(15,2)` | Index `['cash_count_id']` | Stores denormalized `denomination_value` so historical counts stay exact even if catalog changes. |
| **`cash_drawer_devices`** | `id`, `tenant_id`, `terminal_id` (FK `pos_register_terminals.id`), `name` `VARCHAR(100)`, `drawer_mode` `ENUM('manual','physical','hybrid')`, `connection_type` `ENUM('none','receipt_printer','usb','lan')`, `transport` `ENUM('none','local_bridge','network_tcp','web_serial','web_usb')`, `host` nullable, `port` nullable, `printer_identifier` nullable, `paper_width` `ENUM('80mm','58mm')`, `drawer_kick_pin` `TINYINT` default `2`, `pulse_on_ms` `SMALLINT` default `100`, `pulse_off_ms` `SMALLINT` default `500`, `escpos_hex_override` `VARCHAR(64)` nullable, `auto_open_on_cash_sale` `BOOLEAN`, `auto_open_on_refund` `BOOLEAN`, `auto_open_on_cash_in_out` `BOOLEAN`, `last_health_status` `VARCHAR(32)` nullable, `last_health_checked_at` nullable, `last_error` `VARCHAR(500)` nullable | Unique `['tenant_id', 'terminal_id']` | Per-terminal hardware (`receipt_printer`/`usb`/`lan`) & operation mode config. |
| **`cash_drawer_events`** | `id`, `tenant_id`, `shift_id` (nullable FK `pos_register_shifts.id`), `terminal_id` (nullable FK), `device_id` (nullable FK), `actor_user_id` (FK `users.id`), `trigger_type` `ENUM('sale_checkout','refund','cash_in','cash_out','shift_open','shift_close','manual_open','device_test')`, `execution_mode` `ENUM('hardware_escpos','manual')`, `status` `ENUM('hardware_confirmed','hardware_failed','manual_recorded','logged')`, `reference_type` nullable, `reference_id` nullable, `reason` `VARCHAR(500)` nullable, `error_message` `VARCHAR(500)` nullable, `idempotency_key` nullable, `occurred_at` | Index `['tenant_id', 'occurred_at']`; Index `['shift_id', 'execution_mode', 'status']` | Distinguishes physical drawer kicks vs failed kicks vs manual click events. |

### 10.2 Additive Columns on Existing Tables
- **`payment_methods`:** Add `drawer_impact_type` `ENUM('cash','non_cash','none')` (auto-backfilled: method matching cash identifiers -> `'cash'`, others -> `'non_cash'`) and `is_system_default` `BOOLEAN` — eliminates fragile English-name matching (`strtolower($method->name) === 'cash'`).
- **`sales_payments`:** Add `tendered_amount` `DECIMAL(15,2)` nullable, `change_amount` `DECIMAL(15,2)` default `0`, `shift_id` (nullable FK `pos_register_shifts.id`).
- **`sales_return`:** Add `shift_id` (nullable FK `pos_register_shifts.id`) and `refund_payment_method_id` (backfilled/synced with `payment_type`).
- **`pos_register`:** Maintain synchronized bridge columns (`shift_id` / write-through on close) during migration rollout so existing `RegisterReport` & `ApprovalWorkflowService::isSaleInClosedRegister()` continue working without disruption.

---

## 11. API Design Proposal

All endpoints sit under `auth:sanctum`, `verified`, `active_user`, `active_role`, `check_subscription`, `plan_feature:pos_management` (reports under `plan_feature:reports`), inheriting StockMate's tenant isolation and JSON:API / `{ data, message }` conventions. Mutating endpoints accept optional `Idempotency-Key` header.

| Method & URI | Controller / Action | Permission(s) | Behavior / Notes |
|---|---|---|---|
| `GET /api/pos-settings` & `POST /api/pos-settings/update` *(existing endpoints extended)* | `SettingAPIController@getPosSettings` / `updatePosSettings` | `manage_setting` (`plan_feature:pos_management`, `active_role`) | Returns/validates all POS display, warehouse, master `pos_cash_drawer_enabled` (`false` default), operation mode (`manual\|physical\|hybrid`), 8 Cash Handling toggles, sanitized hardware options, and store denomination config inside the single existing POS Settings save flow. Sensitive secrets masked (`*_configured`). |
| `GET /api/denominations` | `DenominationAPIController@index` | `view_pos_screen \| manage_pos_screen \| manage_setting` | Returns active denominations for store currency (or custom store overrides); falls back cleanly to currency preset. |
| `POST /api/denominations` / `PUT /api/denominations/{id}` / `POST /api/denominations/reset-defaults` | `DenominationAPIController` | `manage_setting` | Store Admin manages custom notes/coins or enables/disables denominations for the selected store currency. |
| `GET /api/pos-terminals` & `POST /api/pos-terminals` & `PUT /api/pos-terminals/{id}` | `PosTerminalAPIController` | `GET`: POS roles; Write: `manage_setting` | CRUD for multi-counter terminals (`Counter 1`, `Counter 2`). |
| `POST /api/cash-drawer/device-settings/health` & `POST /api/cash-drawer/device-settings/test` | `CashDrawerDeviceAPIController` | `manage_setting` | Records bridge/browser connection health check and triggers/logs non-financial hardware `device_test` drawer kick. |
| `GET /api/pos-shifts/current` | `CashDrawerShiftAPIController@current` | `view_pos_screen \| manage_pos_screen \| manage_sale` | Replaces legacy `open_register` ambiguity with exact open shift, terminal, device mode, and live ledger totals (respects `is_blind_close`). |
| `POST /api/pos-shifts/open` *(+ legacy alias `POST /api/register-entry`)* | `CashDrawerShiftAPIController@open` | `view_pos_screen \| manage_pos_screen \| manage_sale` | Atomic lock + unique active-shift guard + optional opening `denominations[]` + writes `opening_float` ledger entry. |
| `POST /api/pos-shifts/cash-movement` | `CashDrawerShiftAPIController@recordMovement` | `cash_in_out_drawer \| manage_pos_screen` | Records `cash_in` or `cash_out` with mandatory `reason`, optional `denominations[]`, `Idempotency-Key`. |
| `POST /api/pos-shifts/{shift}/spot-count` | `CashDrawerShiftAPIController@spotCount` | `manage_pos_screen \| approve_shift_reconciliation` | Records mid-shift denomination spot check without closing shift. |
| `POST /api/pos-shifts/{shift}/close` *(+ legacy alias `POST /api/register-close`)* | `CashDrawerShiftAPIController@close` | `view_pos_screen \| manage_pos_screen \| manage_sale` (own shift) or `manage_pos_screen` (supervisor close) | Transactional close with closing `denominations[]`, frozen `method_totals_snapshot`, computed variance, and status (`reconciled` vs `closed_pending_review`). |
| `POST /api/pos-shifts/{shift}/reconcile` | `CashDrawerShiftAPIController@reconcile` | `approve_shift_reconciliation \| manage_sale` (never self-approve own cashier variance unless Owner) | Approves/disputes variance, optionally stores supervisor `recount_denominations[]`, locks shift immutably. |
| `GET /api/pos-shifts/{shift}` & `GET /api/cash-drawer/reports` | `CashDrawerReportAPIController` | `view_cash_drawer_reports \| view_sales_reports \| manage_reports` (+ own closed shift summary for cashier) | Paginated shift reports, detailed Z-report ledger, movements, denomination snapshots, and hardware/manual event audit trail. |
| `POST /api/cash-drawer/events` | `CashDrawerEventAPIController@store` | `open_cash_drawer_manual \| view_pos_screen \| manage_pos_screen` | Records `manual_open` (mandatory `reason`), `hardware_confirmed`, or `hardware_failed` event; never mutates sale/ledger balances. |
| **Checkout extension:** `POST /api/sales` | `SaleAPIController@store` | Existing POS sale permissions | Backward-compatible additions per `payment_details[]`: optional `tendered_amount`, `change_amount`, `tendered_denominations[]`, `change_denominations[]`. Commits `cash_drawer_movements` atomically when cash method (`drawer_impact_type = 'cash'`) is used. |

---

## 12. Proposed RBAC Permission Matrix

All permissions integrate with `RoleTemplateRegistry` and `GenerateCrudPermissionsSeeder` rules (never auto-expanding `Payment Method` CRUD, which remains Account Owner only per existing `subscription_owner` middleware):

| Permission Key | Account Owner (`admin`) | Preset Admin (`system_preset_admin`) | Preset Manager (`system_preset_manager`) | Preset Cashier (`system_preset_pos_operator`) | Preset Accountant (`system_preset_accountant`) | Preset Inventory (`system_preset_inventory_staff`) |
|---|---|---|---|---|---|---|
| `manage_setting` *(existing)* — Hardware/Denomination/Terminal config | Yes | Yes | Optional | **No** | **No** | **No** |
| `view_pos_screen` *(existing)* — Open own shift, cash checkout, close own shift | Yes | Yes | Yes | Yes | **No** | **No** |
| `open_cash_drawer_manual` — Manual No-Sale Open Drawer + reason | Yes | Yes | Yes | Configurable *(Yes by default w/ audit)* | **No** | **No** |
| `record_cash_drawer_in_out` — Cash In / Cash Out (requires reason) | Yes | Yes | Yes | Optional / Limit-capped | **No** | **No** |
| `view_all_pos_shifts` — Inspect other cashiers' shifts | Yes | Yes | Yes | **No** *(own shift only)* | Yes *(read-only)* | **No** |
| `approve_shift_reconciliation` — Approve/dispute shift variance & blind-close review | Yes | Yes | Yes *(cannot self-approve own cashier shift)* | **No** | Yes *(optional audit)* | **No** |
| `view_cash_drawer_reports` — Cash Drawer Reports & Z-Reports | Yes | Yes | Yes | **No** *(own closing slip only)* | Yes | **No** |
| `payment-methods` CRUD *(existing `subscription_owner`)* | **Yes (Only)** | **No** | **No** | **No** | **No** | **No** |

---

## 13. Financial Integrity, Migration & Hardware Risk Register

| Risk | Severity | Impact | Mitigation Strategy |
|---|---|---|---|
| **Closed shift mutation / retroactive backdating** | High | Changing payment methods, reversing sales, or adding cash-in/out after shift close alters historical balance. | Freeze `method_totals_snapshot` + `cash_drawer_movements`; reject mutations on `closed`/`reconciled` shifts (`ApprovalWorkflowService::isSaleInClosedRegister()` extended to `pos_register_shifts`); post adjusting entries on supervisor-approved reversals. |
| **Broken `Sale::CASH = 1` legacy check on returns** | Critical | All non-Tenant-1 stores miss cash refunds in `total_cash_amount`. | Replace `Sale::CASH` comparison immediately with `payment_methods.drawer_impact_type === 'cash'` and attribute `SaleReturn` cash outflows based on `sales_return.payment_type` + `paid_amount` against the active cashier shift. |
| **Duplicate payment / duplicate shift open under double-click or flaky Wi-Fi** | High | Duplicate `cash_drawer_movements` or multiple open shifts per terminal. | Extend `SaleIdempotencyService` hash to include `tendered_amount` & denominations; apply `Idempotency-Key` + DB unique lock columns (`active_terminal_lock`, `active_cashier_lock`) inside `DB::transaction()`. |
| **Hardware failure blocking or rolling back sale checkout** | Critical | Unplugged thermal printer causes cashier to retry checkout or lose sale record. | Commit DB transaction completely **first**; trigger ESC/POS drawer kick asynchronously post-commit; log `hardware_failed` + show non-blocking manual fallback banner. |
| **Cashier rubber-stamping expected closing cash** | Medium | Pre-filling `cash_in_hand_while_closing = total_cash_amount` hides theft/errors. | Support `pos_blind_shift_close` setting + force Denomination Counter entry on close, comparing against hidden `expected_closing_cash` until submitted. |
| **Backward compatibility during deployment** | Medium | Active shifts open in legacy `pos_register` during deployment window or legacy `POSRegister` tests failing. | Dual-write `pos_register` during transition; keep `/register-entry`, `/get-register-details`, `/register-close`, `/register-report` endpoints compatible via adapter/facade; backfill open `pos_register` rows into `pos_register_shifts` cleanly. |
| **Multi-currency stores / decimal vs integer currencies** | Medium | USD cents (`0.01`) vs BDT integer notes (`1..1000`). | Store `value` (`DECIMAL(12,2)`) and `value_minor` (`BIGINT`) per `currency_id`, never hardcoding currency symbols or BDT notes in business logic. |

---

## 14. Phased Implementation Plan

- **Phase A — Financial Ledger Foundations & Pre-Existing Bug Fixes (Backend + Schema):**
  - Migrations: `currency_denominations` (seeded per currency including BDT `1000..1` + USD/EUR/etc.), `pos_register_terminals`, `pos_register_shifts`, `cash_drawer_movements`, `cash_counts`, `cash_count_items`, `payment_methods.drawer_impact_type`, `sales_payments.{tendered_amount,change_amount,shift_id}`, `sales_return.shift_id`.
  - Fix `POSRegisterAPIController` (`total_amount` overwrite bug, `Sale::CASH = 1` refund bug, duplicate open register bug) and harden `SalesPaymentRepository` (`lockForUpdate()`, lifecycle checks, `$input` mass-assignment guard).
  - Fix `PosMainPage.js:1237` (`permissions?.length === 1` gate) so all POS roles get shift-open enforcement.
- **Phase B — Manual Cash Drawer Mode, Denomination Counter & Shift Reconciliation:**
  - Build `DenominationCounter` React component, `RegisterOpening`, `CashInOutModal`, `ShiftClosingModal` (with blind close option), `ShiftReconciliationView`, and `CashDrawerReports` (integrated into Sidebar `Reports` submenu without altering the 4 core `ReportsSecondaryNav` pills).
  - Enhance `CashPaymentModel.js` & `SaleRepository` for `tendered_amount`, `change_amount`, quick-tender buttons, optional denomination breakdown, and split-payment cash change calculation.
- **Phase C — POS Settings Integration, Hardware Provider Interface & Local Print/Drawer Bridge:**
  - Integrate **Section D — Cash Drawer Settings** inside existing `PosSetting.js` (`/user/pos-settings`) using `.pos-settings-section` / `.pos-display-grid` / `.pos-grid-columns-group` UI and shared `Save` flow (`GET /api/pos-settings`, `POST /api/pos-settings/update`), preserving default `pos_cash_drawer_enabled = false`.
  - Create `cash_drawer_devices` & `cash_drawer_events` tables, `CashDrawerProvider` abstraction (`Manual`, `WebSerial`, `WebUSB`, `LocalBridge`), `Test Drawer Connection` action, post-commit drawer kick hook, and hardware/manual event audit reports.
  - Provide protocol specification & reference client for optional `StockMate Print Bridge` (`localhost` HTTP/WSS + TCP `:9100` + raw OS printer spooler).
- **Phase D — Verification & Hardening:**
  - Full PHPUnit, Jest, Chrome headless browser QA (respecting RBAC & Account Owner Payment Methods boundaries), and physical printer/drawer acceptance testing.

---

## 15. Testing & Hardware Verification Strategy

### 15.1 Automated Software Tests
- **PHPUnit Feature & Concurrency Tests:**
  - Multi-tenant denomination isolation (BDT store vs USD store; zero cross-tenant leakage).
  - Atomic single-active-shift lock (`active_terminal_lock`, `active_cashier_lock`) under concurrent `POST /api/pos-shifts/open` requests.
  - Exact ledger math: Opening Float + Cash Sales (single & split-payment with over-tender change) + Cash In - Cash Out - Cash Refunds (non-`Sale::CASH=1` Tenant 2+ verified) = Expected Closing Cash.
  - Idempotent checkout, cash-in/out, and shift-close replay protection (`Idempotency-Key` + `409` conflict checks).
  - Immutable closed/reconciled shift guards (`422`/`403` on retroactive edits; self-approval block on cashier variance).
  - RBAC matrix verification across all 5 predefined templates + Account Owner exclusive `payment-methods` enforcement.
- **Jest + React Testing Library:**
  - `DenominationCounter` arithmetic (e.g., `৳1000×1 + ৳200×1 + ৳100×1 + ৳50×1 = ৳1350`), keyboard input, reset, zero float drift.
  - `CashPaymentModel` quick tenders, insufficient validation, split-payment cash over-tender change calculation, and non-blocking post-commit hardware failure banner.
  - `RegisterOpening`, `CashInOutModal` (mandatory reason validation), `ShiftClosingModal` (`blind close` hiding expected totals).
- **Headless Browser E2E QA (Chrome):**
  - Full POS shift open -> BDT denomination checkout (`৳1,350`) -> Cash Out -> Close Shift -> Supervisor Reconciliation -> Cash Drawer Report across Desktop (`1440px`), Tablet (`768px`), and Mobile (`390px`) viewports.

### 15.2 Physical Hardware Acceptance Matrix *(Not Verified — requires real POS peripherals before Phase C GA)*
1. **RJ11/RJ12 + ESC/POS USB Thermal Printer (Windows 10/11 & macOS):** Verify via Local Bridge raw spooler (`ESC p` Pin 2 vs Pin 5) and WebSerial/WinUSB compatibility.
2. **LAN / Ethernet Thermal Printer (`192.168.x.x:9100`):** Verify Local Bridge TCP socket latency (`<300ms` kick on sale commit), timeout handling when printer is powered off, and fallback alert without sale duplication.
3. **Browser-only Tablet/Android Chrome (`WebSerial` / USB OTG) & iOS Safari (`Manual Fallback`):** Verify capability detection automatically switches unsupported browsers to Manual Drawer Mode without JS errors.
