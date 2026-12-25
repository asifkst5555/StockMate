# StockMate POS — Phase B Independent Integration & Security Audit

**Audit Date:** `2026-12-25`  
**Repository:** `/Users/macminim4/Projects/StockMate`  
**Branch:** `main`  
**Baseline HEAD:** `54fe961be8fef291388567d2129a595b4fdf7956`  
**Architecture Reference:** [STOCKMATE_CASH_DRAWER_ARCHITECTURE_AUDIT.md](file:///Users/macminim4/Projects/StockMate/docs/qa/STOCKMATE_CASH_DRAWER_ARCHITECTURE_AUDIT.md)  
**Audit Mode:** Strictly Read-Only Independent Verification (all existing Sidebar Navigation Phases 1–3, Phase A, and Phase B uncommitted changes preserved untouched; zero source files, migrations, database records, or compiled assets modified).

---

## 1. Executive Verdict: **FAIL**

Phase B delivers strong structural progress—including minor-unit denomination arithmetic, server-side product pricing enforcement, single-open-shift pessimistic locking, append-only `CashDrawerMovement` / `CashDrawerEvent` Eloquent guards, clean separation of Account Owner Payment Methods, and responsive Orange/Navy UI integration.

However, independent runtime and API testing uncovered **2 Critical** and **2 High** defects that block Phase B sign-off and Phase C progression:

1. **[CRITICAL] Supervisor Shift Reconciliation Endpoint Always Crashes (`Unknown named parameter $resultStatus`):** Calling `POST /api/pos-shifts/{id}/reconcile` throws PHP `Error: Unknown named parameter $resultStatus` in [CashDrawerShiftService.php](file:///Users/macminim4/Projects/StockMate/app/Services/CashDrawer/CashDrawerShiftService.php#L550-L566) because [LifecycleAuditService::record()](file:///Users/macminim4/Projects/StockMate/app/Services/Lifecycle/LifecycleAuditService.php#L17-L31) does not accept `resultStatus`, `beforeState`, or `afterState`. Existing tests mocked the frontend or omitted calling `/reconcile` via HTTP.
2. **[CRITICAL] Blind Closing Cash Leakage Across 5 API Responses:** When `pos_cd_blind_closing` is enabled, cashiers can directly retrieve expected closing cash, hidden ledger sums, and/or variance from `GET /api/pos-shifts/current`, `GET /api/pos-shifts`, `GET /api/pos-shifts/{id}`, `GET /api/get-register-details` (directly reachable in the POS UI via **Register Details**), and `POST /api/pos-shifts/{id}/close`.
3. **[HIGH] Zero-Applied-Cash Split Bypasses Mandatory Checkout Denominations:** In [SaleRepository.php](file:///Users/macminim4/Projects/StockMate/app/Repositories/SaleRepository.php#L479), when non-cash payments cover 100% of `grand_total` alongside a Cash row (`Card 1350 + Cash 500`), `$totalCashAppliedMinor === 0` skips `pos_cd_require_checkout_denominations` validation and persists a `0.00` applied / `500.00` change `SalesPayment`.
4. **[HIGH] Drawer Open Events Lack Idempotency Deduplication:** Although the frontend sends `Idempotency-Key` on `POST /api/cash-drawer/events`, [CashDrawerShiftService::recordDrawerEvent()](file:///Users/macminim4/Projects/StockMate/app/Services/CashDrawer/CashDrawerShiftService.php#L575-L604) never checks `idempotency_key` and [the migration](file:///Users/macminim4/Projects/StockMate/database/migrations/2026_12_25_100001_create_cash_drawer_foundation_tables.php#L300-L325) lacks a unique index, causing retries to insert duplicate audit events.

---

## 2. Findings Summary

| ID | Severity | Area | Finding | Key Reference |
|---|---|---|---|---|
| **CD-B-01** | **Critical** | Blind Closing / Reconciliation | `POST /api/pos-shifts/{id}/reconcile` crashes with `Unknown named parameter $resultStatus` | [CashDrawerShiftService.php](file:///Users/macminim4/Projects/StockMate/app/Services/CashDrawer/CashDrawerShiftService.php#L550-L566) |
| **CD-B-02** | **Critical** | Blind Closing Security | 5 API endpoints leak `expected_closing_cash`, ledger sums, movements, or variance to blind-close cashiers | [CashDrawerShiftAPIController.php](file:///Users/macminim4/Projects/StockMate/app/Http/Controllers/API/CashDrawerShiftAPIController.php#L45-L137), [POSRegisterAPIController.php](file:///Users/macminim4/Projects/StockMate/app/Http/Controllers/API/POSRegisterAPIController.php#L141-L208) |
| **CD-B-03** | **High** | Checkout Payment Integrity | Zero-applied-cash split (`Card = total` + `Cash > 0`) skips mandatory denomination enforcement | [SaleRepository.php](file:///Users/macminim4/Projects/StockMate/app/Repositories/SaleRepository.php#L479) |
| **CD-B-04** | **High** | Drawer Events / Idempotency | `POST /api/cash-drawer/events` ignores `Idempotency-Key` and duplicates rows on retry | [CashDrawerShiftService.php](file:///Users/macminim4/Projects/StockMate/app/Services/CashDrawer/CashDrawerShiftService.php#L575-L604) |
| **CD-B-05** | **Medium** | Checkout Payment Integrity | `PAID` status allows underpayment in UI and converts `amount < grand_total` with `tendered > grand_total` into `PARTIAL_PAID` + large change | [SaleRepository.php](file:///Users/macminim4/Projects/StockMate/app/Repositories/SaleRepository.php#L446-L451), [CashPaymentModel.js](file:///Users/macminim4/Projects/StockMate/resources/pos/src/frontend/components/cart-product/paymentModel/CashPaymentModel.js#L126-L197) |
| **CD-B-06** | **Medium** | Reconciliation Security | `reconcileShift()` allows repeated re-submission & recount mutation on `disputed` shifts | [CashDrawerShiftService.php](file:///Users/macminim4/Projects/StockMate/app/Services/CashDrawer/CashDrawerShiftService.php#L515-L541) |
| **CD-B-07** | **Medium** | Cash In/Out Idempotency | `recordMovement()` returns old record `200` on payload mismatch instead of `409` and checks key before `lockForUpdate()` | [CashDrawerShiftService.php](file:///Users/macminim4/Projects/StockMate/app/Services/CashDrawer/CashDrawerShiftService.php#L271-L280) |
| **CD-B-08** | **Medium** | Hardware Config Safety | Manual mode does not reject direct `execution_mode=hardware_escpos` events or `auto_open_on_cash_sale=true` on device upsert | [CashDrawerShiftAPIController.php](file:///Users/macminim4/Projects/StockMate/app/Http/Controllers/API/CashDrawerShiftAPIController.php#L267-L323), [CashDrawerDeviceAPIController.php](file:///Users/macminim4/Projects/StockMate/app/Http/Controllers/API/CashDrawerDeviceAPIController.php#L84-L86) |
| **CD-B-09** | **Medium** | Hardware Config Safety | Device `host` lacks IP/hostname validation and is wiped to `null` when saving after reload | [CashDrawerDeviceAPIController.php](file:///Users/macminim4/Projects/StockMate/app/Http/Controllers/API/CashDrawerDeviceAPIController.php#L27-L51), [PosSetting.js](file:///Users/macminim4/Projects/StockMate/resources/pos/src/components/settings/PosSetting.js#L116-L353) |
| **CD-B-10** | **Low** | Checkout Idempotency & State | `SaleIdempotencyService` omits `denomination_breakdown` / `change_denominations`; cancelling payment modal retains denomination state | [SaleIdempotencyService.php](file:///Users/macminim4/Projects/StockMate/app/Services/SaleIdempotencyService.php#L89), [PosMainPage.js](file:///Users/macminim4/Projects/StockMate/resources/pos/src/frontend/components/PosMainPage.js#L585-L597) |
| **CD-B-11** | **Low** | UI Settings & Permissions | Toggling `closing_cash_count` OFF permanently clears `variance_tracking` / `blind_closing` if toggled back ON; `cashDrawerSettings.js` checks `is_subscription_owner` instead of `is_account_owner`; Jest `validateDOMNesting` warning in `CashPaymentModel` | [cashDrawerSettings.js](file:///Users/macminim4/Projects/StockMate/resources/pos/src/frontend/shared/cashDrawerSettings.js#L122-L252) |

---

## 3. Git Baseline & Working Tree Verification

- **Current Branch / HEAD:** `main` at `54fe961be8fef291388567d2129a595b4fdf7956`
- **Preserved Changes:** Uncommitted Sidebar Navigation Phases 1–3, Phase A foundation (`migrations 2026_12_25_100001..100004`, `CashDrawerShiftService`, `DenominationService`, `CashDrawerSettingsService`, controllers, models), Phase B UI (`CashDrawerSettingsSection.jsx`, `components/cashDrawer/*`, `PosSetting.js`, `PosMainPage.js`, `RegisterReport.js`), and compiled `public/js/*` assets were all preserved intact.

---

## 4. Checkout Payment Integrity Audit (Section 2 — CRITICAL)

### 4.1 Files Audited
- [CashPaymentModel.js](file:///Users/macminim4/Projects/StockMate/resources/pos/src/frontend/components/cart-product/paymentModel/CashPaymentModel.js)
- [PosMainPage.js](file:///Users/macminim4/Projects/StockMate/resources/pos/src/frontend/components/PosMainPage.js)
- [cashDrawerSettings.js](file:///Users/macminim4/Projects/StockMate/resources/pos/src/frontend/shared/cashDrawerSettings.js)
- [cashPaymentAllocation.js](file:///Users/macminim4/Projects/StockMate/resources/pos/src/frontend/shared/cashPaymentAllocation.js)
- [cashDrawerAction.js](file:///Users/macminim4/Projects/StockMate/resources/pos/src/store/action/cashDrawerAction.js)
- [SaleRepository.php](file:///Users/macminim4/Projects/StockMate/app/Repositories/SaleRepository.php)
- [SalesPaymentRepository.php](file:///Users/macminim4/Projects/StockMate/app/Repositories/SalesPaymentRepository.php)
- [SaleIdempotencyService.php](file:///Users/macminim4/Projects/StockMate/app/Services/SaleIdempotencyService.php)

### 4.2 Concrete Calculation Verification

All arithmetic uses integer minor units (`round(amount * 100)` via `DenominationService::toMinor` / `toMinorUnits`):

| Scenario | Cart / Server `grand_total` | Submitted `payment_details` | Recorded `sales_payments` | Recorded `sales` | `cash_drawer_movements` | Result |
|---|---|---|---|---|---|---|
| **Exact Cash + Denom** | `1350.00` | Cash `1350.00` (`1000×1, 200×1, 100×1, 50×1`) | `amount=1350.00`, `tendered=1350.00`, `received=1350.00`, `change=0.00` | `paid=1350.00`, `received=1350.00`, `status=PAID (1)` | `sale_cash +1350.00` | **PASS** |
| **Over-Tender Cash** | `1350.00` | Cash `1500.00` (`1000×1, 500×1`) | `amount=1350.00`, `tendered=1500.00`, `received=1500.00`, `change=150.00` | `paid=1350.00`, `received=1500.00` | `sale_cash +1350.00` (change excluded) | **PASS** |
| **Split Card + Over-Tender Cash** | `1350.00` | Card `500.00` + Cash `1000.00` | Card: `amount=500.00, change=0.00`; Cash: `amount=850.00, tendered=1000.00, change=150.00` | `paid=1350.00`, `received=1500.00` | `sale_cash +850.00` | **PASS** |
| **Non-Cash Exceeds Total** | `1350.00` | Card `1400.00` + Cash `100.00` | — | — | — | **PASS (422)** |
| **Tampered `grand_total`** | Server `1350.00` (`1×1350`) | Client sends `grand_total: 100.00`, Cash `1350.00` | `amount=1350.00` | `grand_total=1350.00` (server recomputed) | `sale_cash +1350.00` | **PASS** |
| **Tampered `product_price` (Cashier)** | Server `1350.00` | Client sends `product_price: 1.00`, `grand_total: 1.00` | — | — | — | **PASS (422)** |
| **Denom Mismatch / Negative** | `1350.00` | Cash `1500.00` + denom `1000×1`; or `-100`; or `qty=-1` | — | — | — | **PASS (422)** |
| **Cash Drawer OFF** | `1350.00` | Cash `1350.00` | `amount=1350.00` | `paid=1350.00` | `0` rows created | **PASS** |
| **Idempotency Replay / Tamper** | `1350.00` | Same `Idempotency-Key` identical vs changed `tendered_denominations` | Single set only | Single `Sale` (`200` + `X-Idempotency-Replayed: true`); changed denoms `409` | `1` movement row only | **PASS** |

### 4.3 Checkout Integrity Defects Found

- **[CD-B-03 / HIGH] Zero-Applied-Cash Split Bypasses Required Denominations ([SaleRepository.php:479](file:///Users/macminim4/Projects/StockMate/app/Repositories/SaleRepository.php#L479)):**
  - Probe sent `Card 1350.00` + `Cash 500.00` (without `tendered_denominations`) while `pos_cd_require_checkout_denominations=true`.
  - Observed HTTP `201`:
    ```json
    "paid_amount": 1350, "received_amount": 1850, "payment_status": 1,
    "payments": [
      {"payment_type": 1, "amount": 1350, "tendered_amount": 1350, "change_amount": 0},
      {"payment_type": 2, "amount": 0, "received_amount": 500, "tendered_amount": 500, "change_amount": 500}
    ]
    ```
  - Because `$totalCashAppliedMinor === 0`, line 479 (`if (! $isUpdate && $totalCashAppliedMinor > 0 && $drawerSettings['enabled'])`) skips denomination validation completely. `CashPaymentModel.js` also permits submitting non-cash covering 100% + extra cash row.

- **[CD-B-05 / MEDIUM] Explicit `tendered_amount` > `grand_total` with `amount` < `grand_total` & Missing Frontend Paid Total Check ([SaleRepository.php:446-451](file:///Users/macminim4/Projects/StockMate/app/Repositories/SaleRepository.php#L446-L451), [CashPaymentModel.js:126-197](file:///Users/macminim4/Projects/StockMate/resources/pos/src/frontend/components/cart-product/paymentModel/CashPaymentModel.js#L126-L197)):**
  - Probe sent `payment_status=1` (`PAID`) with `payment_details: [{amount: 500, tendered_amount: 1500}]` on a `1350` sale.
  - Observed HTTP `201`: `paid_amount: 500`, `received_amount: 1500`, `due_amount: 850`, `payment_status: 3` (`PARTIAL_PAID`), `change_amount: 1000`. Returning `1000` change while leaving `850` due on a `PAID` request is financially inconsistent.
  - Additionally, neither `CashPaymentModel.js::validatePaymentDetails()` nor `PosMainPage.js::handleValidation()` validates `totalApplied >= grandTotal` when `payment_status === PAID`, silently turning underpaid submissions into `PARTIAL_PAID`.

- **[CD-B-10 / LOW] Minor Idempotency & Modal State Gaps ([SaleIdempotencyService.php:89](file:///Users/macminim4/Projects/StockMate/app/Services/SaleIdempotencyService.php#L89), [PosMainPage.js:585-597](file:///Users/macminim4/Projects/StockMate/resources/pos/src/frontend/components/PosMainPage.js#L585-L597)):**
  - `computePayloadHash()` hashes `tendered_denominations` (`409` confirmed on mismatch), but omits `denomination_breakdown` (accepted as alias in `SaleRepository.php:474`) and `change_denominations` (`477`).
  - Cancelling `CashPaymentModel` via `handleCashPayment()` does not clear `tenderedDenomQuantities` / `tenderedDenomPayload`.

---

## 5. Blind Closing Security & Reconciliation Audit (Section 3 — CRITICAL)

### 5.1 Direct API Blind-Close Leakage Analysis

Tested with `pos_cash_drawer_enabled=true`, `pos_cd_blind_closing=true`, `opening_float=500`, `sale_cash=+1350`, `cash_in=+200`, `cash_out=-100` (true expected closing cash = **`1950.00`**), authenticated as **Cashier 1** (`system_preset_pos_operator`):

| Endpoint | Blind-Close Guard | Observed Response Evidence | Leaks Hidden Info? |
|---|---|---|---|
| `GET /api/pos-shifts/current` | Unsets `ledger_summary.expected_closing_cash` only ([CashDrawerShiftAPIController.php:45-48](file:///Users/macminim4/Projects/StockMate/app/Http/Controllers/API/CashDrawerShiftAPIController.php#L45-L48)) | `ledger_summary`: `{"opening_float":500,"cash_sales":1350,"cash_refunds":0,"cash_in":200,"cash_out":100,"payment_reversals":0,"adjustments_net":0}` | **YES (CRITICAL)** — Cashier trivially computes `500+1350+200-100 = 1950` from network response |
| `GET /api/pos-shifts` | **None** ([CashDrawerShiftAPIController.php:59-98](file:///Users/macminim4/Projects/StockMate/app/Http/Controllers/API/CashDrawerShiftAPIController.php#L59-L98)) | Returns `expected_closing_cash: 500` while open; returns full `expected_closing_cash: 1950`, `cash_variance: -50`, `expected_cash_*` after close | **YES (CRITICAL)** |
| `GET /api/pos-shifts/{id}` | Sets `expected_closing_cash = null` *only* when `$shift->isOpen()` ([CashDrawerShiftAPIController.php:124-135](file:///Users/macminim4/Projects/StockMate/app/Http/Controllers/API/CashDrawerShiftAPIController.php#L124-L135)) | While open: returns `movements` (all 4 ledger rows with amounts!) and `cash_counts`; after close (`closed_pending_review`): returns `expected_closing_cash: 1950`, `cash_variance: -50` | **YES (CRITICAL)** |
| `GET /api/get-register-details` | **None** ([POSRegisterAPIController.php:141-208](file:///Users/macminim4/Projects/StockMate/app/Http/Controllers/API/POSRegisterAPIController.php#L141-L208)) | `{"expected_closing_cash":1950,"total_cash_amount":1950,"today_sales_cash_payment":1350,"cash_in":200,"cash_out":100}` (and exposed in POS UI dropdown **Register Details**!) | **YES (CRITICAL)** |
| `POST /api/pos-shifts/{id}/close` | **None** ([CashDrawerShiftAPIController.php:244](file:///Users/macminim4/Projects/StockMate/app/Http/Controllers/API/CashDrawerShiftAPIController.php#L244)) | Returns `{"status":"closed_pending_review","expected_closing_cash":1950,"cash_variance":-50}` directly to blind-close cashier | **YES (HIGH)** |

### 5.2 Reconciliation Crash & Repeated Submission Analysis

- **[CD-B-01 / CRITICAL] Fatal Crash on Supervisor Reconciliation:**
  - Request: `POST /api/pos-shifts/1/reconcile` as `Branch Manager` (`approve_shift_reconciliation`) with `{"status":"disputed","approval_notes":"Short by 50"}`.
  - Observed Error: `Error: Unknown named parameter $resultStatus in app/Services/CashDrawer/CashDrawerShiftService.php:566` (returns HTTP 500/422 exception).
  - Cause: [CashDrawerShiftService.php:550-564](file:///Users/macminim4/Projects/StockMate/app/Services/CashDrawer/CashDrawerShiftService.php#L550-L564) invokes `$this->auditService->record(actor: ..., resultStatus: 'executed', beforeState: ..., afterState: ...)`, whereas [LifecycleAuditService::record()](file:///Users/macminim4/Projects/StockMate/app/Services/Lifecycle/LifecycleAuditService.php#L17-L31) defines parameters `($entityType, $entityId, $action, $actor, $tenantId, $storeId, $entityReference, $reason, $beforeValues, $afterValues, ...)`.
- **[CD-B-06 / MEDIUM] Repeated Submission on Disputed Shifts:**
  - [CashDrawerShiftService.php:515-517](file:///Users/macminim4/Projects/StockMate/app/Services/CashDrawer/CashDrawerShiftService.php#L515-L517) only blocks `STATUS_RECONCILED`. Once `$resultStatus` is fixed, a supervisor could repeatedly call `/reconcile` on a `STATUS_DISPUTED` shift with new `recount_denominations`, mutating `counted_closing_cash` and `cash_variance` without a separate dispute-resolution audit rule.
- **Verified Working Controls:**
  - Cross-cashier `GET /api/pos-shifts/{id}`, `POST /api/pos-shifts/{id}/close`, and `POST /api/pos-shifts/cash-movement` returned `403`.
  - Cashier `POST /api/pos-shifts/{id}/reconcile` returned `403`.
  - Non-owner supervisor self-approval blocked in [CashDrawerShiftService.php:519-522](file:///Users/macminim4/Projects/StockMate/app/Services/CashDrawer/CashDrawerShiftService.php#L519-L522) and [ShiftReconciliationView.jsx:104](file:///Users/macminim4/Projects/StockMate/resources/pos/src/components/cashDrawer/ShiftReconciliationView.jsx#L104).

---

## 6. Cash In / Cash Out & Manual Drawer Open Audit (Section 4)

| Check | Outcome | Evidence & Code References |
|---|---|---|
| Frontend & backend permissions | **PASS** | `record_cash_drawer_in_out` & `open_cash_drawer_manual` enforced in [routes/api.php](file:///Users/macminim4/Projects/StockMate/routes/api.php#L803-L809), [CashDrawerShiftAPIController.php:279-294](file:///Users/macminim4/Projects/StockMate/app/Http/Controllers/API/CashDrawerShiftAPIController.php#L279-L294), and [HeaderAllButton.js:187-211](file:///Users/macminim4/Projects/StockMate/resources/pos/src/frontend/components/header/HeaderAllButton.js#L187-L211); Cashier without `record_cash_drawer_in_out` receives `403`. |
| Required reasons & audit metadata | **PASS** | `reason` (`min:3|max:500`), `actor_user_id`, `shift_id`, `occurred_at` enforced in [CashDrawerShiftAPIController.php:184-191](file:///Users/macminim4/Projects/StockMate/app/Http/Controllers/API/CashDrawerShiftAPIController.php#L184-L191) and [CashDrawerShiftService.php:585-587](file:///Users/macminim4/Projects/StockMate/app/Services/CashDrawer/CashDrawerShiftService.php#L585-L587). |
| Amount & denomination consistency | **PASS** | `gt:0` and exact minor-unit match enforced in [CashDrawerShiftService.php:297-313](file:///Users/macminim4/Projects/StockMate/app/Services/CashDrawer/CashDrawerShiftService.php#L297-L313). |
| Cross-cashier targeting rejected | **PASS** | Non-supervisor targeting another cashier's `shift_id` on `cash-movement` or `cash-drawer/events` receives `403`. |
| Ledger append-only | **PASS** | [CashDrawerMovement.php:60-69](file:///Users/macminim4/Projects/StockMate/app/Models/CashDrawerMovement.php#L60-L69) and [CashDrawerEvent.php:64-72](file:///Users/macminim4/Projects/StockMate/app/Models/CashDrawerEvent.php#L64-L72) throw `LogicException` on `updating` and `deleting`. |
| Manual open idempotency on retry | **FAIL (CD-B-04 / HIGH)** | Retrying `POST /api/cash-drawer/events` with identical `Idempotency-Key: ev_idem_dup` returned `200` twice and inserted **2** `CashDrawerEvent` rows (`CashDrawerShiftService.php:575-604` has no `idempotency_key` lookup or unique constraint). |
| Cash In/Out idempotency mismatch | **PARTIAL (CD-B-07 / MEDIUM)** | Same-payload retry returns existing row cleanly; however, retrying `Idempotency-Key: mov_idem_diff` with `amount: 999` vs `100` returned `200` with old `amount=100` instead of `409 Conflict`, and lookup precedes `lockForUpdate()`. |
| Manual vs physical hardware distinction | **PARTIAL (CD-B-08 / MEDIUM)** | Frontend manual open logs `execution_mode='manual'`, `status='manual_recorded'`, and never claims hardware opened; however, backend `recordEvent()` does not prevent direct API callers from submitting `execution_mode='hardware_escpos'` / `status='hardware_confirmed'` while store is in `manual` mode. |

---

## 7. Hardware Configuration Safety Audit (Section 5)

| Requirement | Outcome | Evidence & Code References |
|---|---|---|
| Simulated Test Drawer clearly identified | **PASS** | [CashDrawerSettingsSection.jsx:611](file:///Users/macminim4/Projects/StockMate/resources/pos/src/components/settings/CashDrawerSettingsSection.jsx#L611) & [PosSetting.js:400-416](file:///Users/macminim4/Projects/StockMate/resources/pos/src/components/settings/PosSetting.js#L400-L416) label test as `(Phase B Preview)` / `"Simulated test event logged cleanly. Live ESC/POS hardware kick is deferred to Phase C."` and log `not_configured`. |
| No ESC/POS bytes or shell commands executed | **PASS** | Zero `exec`/`shell_exec`/`proc_open`/socket/USB/Serial calls in `app/Services/CashDrawer/` or `CashDrawerDeviceAPIController.php`. |
| Bridge secret never returned in API responses | **PASS** | `pos_cd_bridge_secret` is in `TENANT_SECRET_KEYS` ([SettingAPIController.php:66](file:///Users/macminim4/Projects/StockMate/app/Http/Controllers/API/SettingAPIController.php#L66)) and stripped in `getPosSettings()`, `index()`, and `update()`; only boolean `pos_cd_bridge_secret_configured` is returned. |
| Secret masked in UI | **PASS** | [CashDrawerSettingsSection.jsx:583-595](file:///Users/macminim4/Projects/StockMate/resources/pos/src/components/settings/CashDrawerSettingsSection.jsx#L583-L595) uses `type="password"` with `autoComplete="new-password"` and clears local input after save. |
| Device `host` and `port` validated | **PARTIAL (CD-B-09 / MEDIUM)** | `port` validates `integer|min:1|max:65535` (`422` on `70000`). `host` only validates `nullable|string|max:191` — probe accepted `"http://evil.local; rm -rf /"` with `200`. Furthermore, `GET /api/cash-drawer/device-settings` omits `host` (`host_configured: true`), causing `PosSetting.js:353` to send `host: null` and overwrite saved LAN IPs on subsequent saves after reload. |
| Physical mode works without mandatory pairing & manual fallback | **PASS** | `connection_type='none'`, `transport='none'` succeeds with `200` in `physical` mode. |
| Auto-open defaults OFF | **PASS** | Defaults `'false'` in [CashDrawerSettingsService.php:20](file:///Users/macminim4/Projects/StockMate/app/Services/CashDrawer/CashDrawerSettingsService.php#L20) and `false` in [cashDrawerSettings.js:17](file:///Users/macminim4/Projects/StockMate/resources/pos/src/frontend/shared/cashDrawerSettings.js#L17). |
| Manual mode cannot trigger physical operations | **PARTIAL (CD-B-08 / MEDIUM)** | UI disables hardware fields & `auto_open`, and `CashDrawerSettingsService::getResolvedConfig()` forces `auto_open_on_cash_sale=false`. However, backend `CashDrawerDeviceAPIController::upsert()` and `CashDrawerShiftAPIController::recordEvent()` do not reject `auto_open_on_cash_sale=true` or `execution_mode=hardware_escpos` when `manual` mode is active. |

---

## 8. Tenant & Role Isolation Matrix (Section 6)

Verified via direct HTTP integration tests (`PhaseBIndependentAuditTest`):

| Endpoint / Action | Account Owner (`admin`) | Store Admin (`system_preset_admin`) | Branch Manager (`system_preset_manager`) | Cashier (`system_preset_pos_operator`) | Unauth / Inventory Staff / Pending User | Cross-Tenant (`ownerB`) |
|---|---|---|---|---|---|---|
| `GET/POST /api/pos-settings*` | `200` | `200` | `403` | `403` | `403` / `401` | Tenant-isolated |
| `POST /api/payment-methods*` (CRUD) | `201/200` | **`403` (Preserved)** | **`403`** | **`403`** | **`403`** | Tenant-isolated |
| `GET /api/denominations` | `200` | `200` | `200` | `200` | `403` | Tenant-isolated (`403` on cross-tenant `PUT`) |
| `POST /api/denominations*`, `pos-terminals*`, `device-settings*` | `200` | `200` | `403` | `403` | `403` | `404` / `422` on Tenant A IDs |
| `GET /api/pos-shifts/current`, `POST /api/pos-shifts/open` | `200` | `200` | `200` | `200` | `403` / `401` | `422` on Tenant A `terminal_id` |
| `GET /api/pos-shifts/{shiftA}` | `200` | `200` | `200` | `200` (own) / `403` (other cashier) | `403` | `404` |
| `POST /api/pos-shifts/cash-movement` | `200` | `200` | `200` | `403` | `403` | `422` on Tenant A `shift_id` |
| `POST /api/cash-drawer/events` (`manual_open`) | `200` | `200` | `200` | `200` (own) / `403` (other shift) | `403` | `422` on Tenant A `shift_id` |
| `POST /api/cash-drawer/events` (`device_test`) | `200` | `200` | `200` | `403` | `403` | `422` |
| `POST /api/pos-shifts/{shiftA}/close` | `200` | `200` | `200` | `200` (own) / `403` (other cashier) | `403` | `404` |
| `POST /api/pos-shifts/{shiftA}/reconcile` | Blocked by **CD-B-01** (`500`/`422`) | Blocked by **CD-B-01** (`500`/`422`) | Blocked by **CD-B-01**; self-approval blocked `422` | `403` | `403` | `404` |

---

## 9. Actual Rendered UI & Responsive QA (Section 7)

Executed against the compiled SPA ([public/js/app.js](file:///Users/macminim4/Projects/StockMate/public/js/app.js)) served by an isolated local PHP server backed by an ephemeral SQLite QA database and driven in **Headless Google Chrome** at **1440×900** and **390×844**:

| Check | Viewport(s) | Observed Result |
|---|---|---|
| **POS Settings Cash Drawer Section** | `1440px` & `390px` | **PASS** — `Disabled` badge and neutral banner shown by default; toggling ON reveals Operation Mode (Manual/Physical/Hybrid), Cash Handling grid, Hardware Config, and BDT Denominations. `scrollWidth=1435` (`<=1440`) and `scrollWidth=390` (`<=390`), `brokenCardsCount=0`. |
| **Switch Dependencies** | `1440px` | **PASS (with UX note CD-B-11)** — `denomination_tracking=OFF` disables `require_checkout_denominations`; `closing_cash_count=OFF` disables `blind_closing` & `variance_tracking`; `Manual` mode disables `auto_open_on_cash_sale` & hardware inputs; `auto_open` defaults `false`. Toggling `closing_cash_count` OFF then back ON leaves `variance_tracking` OFF unless manually re-enabled. |
| **Shared Save & Reset Flows** | `1440px` | **PASS** — `Reset to Defaults` confirmation modal opens; `Save Settings` saves atomically and shows `"POS Settings updated successfully."`. |
| **POS Shift Opening Modal** | `1440px` | **PASS** — Renders `"Open Cash Register Shift"` with `Count by Denominations`; clicking `+1` on `৳1000` updates `Total: ৳ 1,000.00` and opens shift. |
| **Checkout Denomination Counter** | `1440px` | **PASS** — `CashPaymentModel` displays `Hybrid Mode` badge, `Quick Cash` strip (`Exact`, `৳1400`, `৳1500`, `৳2000`), and `Cash Tendered Denominations (Optional)`. Selecting `৳1000×1 + ৳500×1` calculates `Total: ৳ 1,500.00` and `Change Return: ৳ 150.00` with zero overflow. |
| **Cash In/Out & Shift Closing Modals** | `1440px` | **PASS** — `Cash In / Cash Out` displays `+ Cash In` / `− Cash Out`, amount, category, reason, and `"Confirm Append-Only Ledger Entry"` review banner; `ShiftClosingModal` displays summary cards (`Expected Closing Cash: ৳ 1,200.00`), denomination counter, counted input, and closes shift cleanly. |
| **Reconciliation Report** | `1440px` & `390px` | **PASS** — Renders `Cash Drawer Shifts & Reconciliation` tab (`Pending Review`, `+৳ 1,300.00` variance, `Inspect`). On `390px`, page has zero horizontal overflow (`scrollWidth=390`), and `.table-responsive` scrolls horizontally (`366px` container / `705px` table). |
| **Cash Drawer OFF Mode** | `1440px` | **PASS** — Disabling Cash Drawer and reloading `/user/pos` hides `Cash In / Cash Out` and `Manual Open Drawer` dropdown actions and reverts register prompt cleanly to legacy `POS Register`. |

---

## 10. Test Execution Results (Section 8)

### 10.1 Targeted Phase A / B & Security Tests

| Suite | Command / Runner | Result |
|---|---|---|
| `tests/Feature/CashDrawerPhaseAFoundationTest.php` | `./vendor/bin/phpunit` (SQLite `:memory:`) | **PASS** — 11 tests, 108 assertions |
| `tests/Feature/P0RbacSqliteTest.php` | `./vendor/bin/phpunit` (SQLite `:memory:`) | **PASS** — 4 tests, 90 assertions |
| `tests/Feature/StorePosDisplayOrderTest.php` | `./vendor/bin/phpunit` | **PASS** — 3 tests, 42 assertions |
| `tests/Feature/SettingsStoreProfileSeparationTest.php` | `./vendor/bin/phpunit` | **PASS** — 2 tests, 8 assertions |
| `tests/Feature/PublicPathConfigurationTest.php` | `./vendor/bin/phpunit` | **PASS** — 2 tests, 2 assertions |
| `tests/Feature/SaleDeleteSafetyTest.php` | `./vendor/bin/phpunit` | **PASS** — 1 test, 15 assertions |
| `PhaseBIndependentAuditTest.php` (temporary scratch audit) | `./vendor/bin/phpunit` (SQLite `:memory:`) | **3 PASS, 1 FAIL** (90 assertions) — Failed on **CD-B-01** (`Unknown named parameter $resultStatus` in `/reconcile`) |
| Targeted Jest (`cashDrawerPhaseA`, `cashDrawerPhaseB`, `phaseC1Batch4Checkout`) | `NODE_ENV=test npx jest --roots resources/pos/src --testEnvironment jsdom ...` | **PASS** — 3 suites, 19 tests passed (notes pre-existing React `validateDOMNesting` console warning in `CashPaymentModel`) |
| Targeted Jest (Sidebar/Navigation + Cash Drawer batch) | `NODE_ENV=test npx jest ... --moduleNameMapper='{"\\.(css|scss)$":"..."}'` | **8 PASS, 1 FAIL** (46 tests passed) — `rbacSidebarAndRouteAuthorizationUi.test.js` failed due to `ReferenceError: React is not defined` in `adminRoutes.js:46` under `babel-preset-react-app` classic JSX transform |

### 10.2 Full Suite Baseline (Reported Separately)

- **Full PHPUnit Suite** (`php -d memory_limit=1024M ./vendor/bin/phpunit` using `phpunit.xml` SQLite `:memory:`): `Tests: 1098, Assertions: 3336, Errors: 536, Failures: 75, Skipped: 6`. (Note: default PHP `128M` memory limit exhausts in `RouteFileRegistrar`; legacy feature tests such as `SecurityAndPosAuditTest`, `UserManagementSecurityTest`, and `WarehouseInventoryValuationTest` expect a pre-migrated MySQL database rather than SQLite `:memory:`.)
- **Full Jest Suite** (`NODE_ENV=test npx jest --roots resources/pos/src --testEnvironment jsdom ...`): `Test Suites: 10 failed, 90 passed, 100 total; Tests: 15 failed, 494 passed, 509 total`.

---

## 11. Known Risks & Phase C Prerequisites

Before approving Phase B or beginning Phase C (live ESC/POS, WebSerial, WebUSB, LAN TCP `:9100`, or Local Bridge execution):

1. **Fix `LifecycleAuditService::record()` invocation in `CashDrawerShiftService::reconcileShift()` (CD-B-01)** and add end-to-end HTTP feature tests covering `closed_pending_review` -> `reconciled` / `disputed` + supervisor denomination recount + lock enforcement on `disputed` shifts (**CD-B-06**).
2. **Enforce strict Blind Closing response redaction (CD-B-02)** across `GET /api/pos-shifts/current`, `GET /api/pos-shifts`, `GET /api/pos-shifts/{id}` (strip `expected_closing_cash`, `expected_cash_*`, `cash_variance`, `movements`, and `cash_counts` for blind-close non-supervisors until reconciled), `POST /api/pos-shifts/{id}/close`, and `GET /api/get-register-details` (and gate POS **Register Details** / `PosCloseRegisterDetailsModel` when blind closing is active).
3. **Close checkout split/over-tender loopholes (CD-B-03, CD-B-05):** Reject cash rows with `applied_minor === 0` or require checkout denominations whenever `totalCashTenderedMinor > 0`, prevent `payment_status = PAID` from returning change while leaving an unpaid balance, and validate `totalApplied >= grandTotal` for `PAID` on the frontend.
4. **Harden idempotency on drawer events & cash movements (CD-B-04, CD-B-07):** Add unique `(tenant_id, actor_user_id, idempotency_key)` constraint + atomic lookup/conflict check on `cash_drawer_events`, and add payload-hash conflict (`409`) + lock-first ordering in `recordMovement()`.
5. **Harden hardware configuration & Manual-mode boundaries (CD-B-08, CD-B-09):** Validate `host` as IPv4/IPv6/RFC-1123 hostname (and block link-local/metadata ranges before Phase C relay), return `host` (or preserve server-side `host` when omitted) for authorized `manage_setting` admins so LAN IP is not wiped on save, and reject `execution_mode=hardware_escpos` / `auto_open_on_cash_sale=true` when store mode is `manual`.
