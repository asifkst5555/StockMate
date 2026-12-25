# STOCKMATE — CASH DRAWER PHASE B REMEDIATION REPORT

**Date:** 2026-12-25  
**Repository:** `/Users/macminim4/Projects/StockMate`  
**Branch:** `main`  
**Baseline Commit (`HEAD`):** `54fe961be8fef291388567d2129a595b4fdf7956`  
**Source Audit Report:** [`STOCKMATE_CASH_DRAWER_PHASE_B_FINAL_AUDIT.md`](file:///Users/macminim4/Projects/StockMate/docs/qa/STOCKMATE_CASH_DRAWER_PHASE_B_FINAL_AUDIT.md)  
**Scope:** Local development remediation of all 11 findings (`CD-B-01` through `CD-B-11`) without Phase C hardware execution, currency-denomination enhancements, production access, commits, pushes, or deployments.

---

## 1. Executive Summary

All **11 findings (`CD-B-01` through `CD-B-11`)** from the Phase B Independent Integration & Security Audit have been remediated and verified in local development:

| Outcome | Count | Findings |
|---|---|---|
| **FIXED** | **11** | `CD-B-01`, `CD-B-02`, `CD-B-03`, `CD-B-04`, `CD-B-05`, `CD-B-06`, `CD-B-07`, `CD-B-08`, `CD-B-09`, `CD-B-10`, `CD-B-11` |
| **PARTIALLY FIXED / NOT FIXED / BLOCKED** | **0** | None |

### Baseline & Preservation Verification

- **Git Branch & Baseline:** `main` at `54fe961be8fef291388567d2129a595b4fdf7956` (`git rev-parse --abbrev-ref HEAD` / `git rev-parse HEAD`).
- **Staged Diff (`git diff --cached --stat`):** Empty (0 staged files, 0 commits, 0 pushes, 0 deployments).
- **Uncommitted Work Preserved:** All Sidebar Navigation Phases 1–3, Cash Drawer Phase A, and Cash Drawer Phase B changes remain intact alongside the remediations.
- **No Production Access:** `.env` was never modified or inspected for production secrets; no Hostinger/production DB or deployment commands ran. Testing used isolated SQLite (`:memory:` in PHPUnit, ephemeral `/tmp/stockmate_qa_ui.sqlite` deleted after UI QA).

---

## 2. Finding-by-Finding Remediation Matrix

| Finding ID | Severity | Status | Root Cause | Files Changed | Exact Fix Summary |
|---|---|---|---|---|---|
| **CD-B-01** | **Critical** | **FIXED** | `CashDrawerShiftService::reconcileShift()` invoked `LifecycleAuditService::record()` with unsupported PHP 8 named parameters (`resultStatus`, `beforeState`, `afterState`), causing an `Error` crash on `POST /api/pos-shifts/{id}/reconcile`. | [`CashDrawerShiftService.php`](file:///Users/macminim4/Projects/StockMate/app/Services/CashDrawer/CashDrawerShiftService.php) | Replaced named arguments with the actual `LifecycleAuditService::record()` contract (`entityType`, `entityId`, `action`, `actor`, `tenantId`, `entityReference`, `reason`, `beforeValues`, `afterValues`) recording both `reconcile_approved` and `reconcile_disputed` outcomes cleanly. |
| **CD-B-02** | **Critical** | **FIXED** | Blind closing was enforced mostly in frontend UI. All 5 backend shift/register endpoints leaked `expected_closing_cash`, ledger sums (`opening_float`, `expected_cash_*`, `cash_in`, `cash_out`), `movements`, `cash_counts`, or `cash_variance` to blind-close cashiers. | [`CashDrawerShiftAPIController.php`](file:///Users/macminim4/Projects/StockMate/app/Http/Controllers/API/CashDrawerShiftAPIController.php), [`POSRegisterAPIController.php`](file:///Users/macminim4/Projects/StockMate/app/Http/Controllers/API/POSRegisterAPIController.php), [`RegisterDetailsModel.js`](file:///Users/macminim4/Projects/StockMate/resources/pos/src/frontend/components/register-detailsModal/RegisterDetailsModel.js), [`PosCloseRegisterDetailsModel.js`](file:///Users/macminim4/Projects/StockMate/resources/pos/src/components/posRegister/PosCloseRegisterDetailsModel.js), [`ShiftClosingModal.jsx`](file:///Users/macminim4/Projects/StockMate/resources/pos/src/components/cashDrawer/ShiftClosingModal.jsx), [`ShiftReconciliationView.jsx`](file:///Users/macminim4/Projects/StockMate/resources/pos/src/components/cashDrawer/ShiftReconciliationView.jsx) | Added backend `canActorViewExpectedCash()`, `isBlindRestrictedForShift()`, and `redactBlindShiftArray()` omitting sensitive keys (`expected_closing_cash`, `expected_cash_*`, `cash_variance`, `opening_float`, `method_totals_snapshot`, `movements`, `cash_counts`) across `GET /api/pos-shifts/current`, `GET /api/pos-shifts`, `GET /api/pos-shifts/{id}`, `POST /api/pos-shifts/{id}/close`, and `GET /api/get-register-details` (returns `['shift_id' => ..., 'blind_closing' => true]`). Updated UI modals to handle omitted keys cleanly without prefill or errors while preserving full supervisor access. |
| **CD-B-03** | **High** | **FIXED** | `SaleRepository::applySalePaymentDetails()` gated mandatory denomination checks only on `$totalCashAppliedMinor > 0`, letting a `Card = grand_total + Cash > 0` split allocate `applied = 0`, `change = Cash` without denomination breakdown. | [`SaleRepository.php`](file:///Users/macminim4/Projects/StockMate/app/Repositories/SaleRepository.php), [`cashPaymentAllocation.js`](file:///Users/macminim4/Projects/StockMate/resources/pos/src/frontend/shared/cashPaymentAllocation.js), [`CashPaymentModel.js`](file:///Users/macminim4/Projects/StockMate/resources/pos/src/frontend/components/cart-product/paymentModel/CashPaymentModel.js), [`PosMainPage.js`](file:///Users/macminim4/Projects/StockMate/resources/pos/src/frontend/components/PosMainPage.js) | Rejected redundant cash/split rows once `$remainingMinor <= 0` (HTTP `422`), gated checkout denomination requirements on `$totalCashAppliedMinor > 0 \|\| $totalCashTenderedMinor > 0`, and added frontend `hasRedundantCashRow` validation in both `CashPaymentModel` and `PosMainPage`. |
| **CD-B-04** | **High** | **FIXED** | `CashDrawerShiftService::recordDrawerEvent()` ignored `Idempotency-Key` headers and `cash_drawer_events` lacked a uniqueness constraint and `payload_hash`. | [`2026_12_25_100005_add_idempotency_to_cash_drawer_events.php`](file:///Users/macminim4/Projects/StockMate/database/migrations/2026_12_25_100005_add_idempotency_to_cash_drawer_events.php), [`CashDrawerEvent.php`](file:///Users/macminim4/Projects/StockMate/app/Models/CashDrawerEvent.php), [`CashDrawerShiftService.php`](file:///Users/macminim4/Projects/StockMate/app/Services/CashDrawer/CashDrawerShiftService.php), [`CashDrawerShiftAPIController.php`](file:///Users/macminim4/Projects/StockMate/app/Http/Controllers/API/CashDrawerShiftAPIController.php) | Added migration `100005` (`payload_hash` column + unique index `cde_tenant_actor_idem_unique` on `['tenant_id', 'actor_user_id', 'idempotency_key']`), normalized `Idempotency-Key`, SHA-256 `payload_hash`, `Cache::lock` + DB transaction deduplication, `409 Conflict` on payload mismatch, and `QueryException` race fallback. |
| **CD-B-05** | **Medium** | **FIXED** | `SaleRepository::applySalePaymentDetails()` allowed `requestedPaymentStatus = PAID` with `$totalAppliedMinor < $grandTotalMinor` (or coerced an over-tendered short row into large change). | [`SaleRepository.php`](file:///Users/macminim4/Projects/StockMate/app/Repositories/SaleRepository.php), [`CashPaymentModel.js`](file:///Users/macminim4/Projects/StockMate/resources/pos/src/frontend/components/cart-product/paymentModel/CashPaymentModel.js), [`PosMainPage.js`](file:///Users/macminim4/Projects/StockMate/resources/pos/src/frontend/components/PosMainPage.js) | Rejected `changeMinor > 0 && appliedMinor < remainingMinor` and rejected `Sale::PAID` when `$totalAppliedMinor < $grandTotalMinor` (`422`), matching frontend validation in `CashPaymentModel` and `PosMainPage`. Change continues to be excluded from cash revenue. |
| **CD-B-06** | **Medium** | **FIXED** | `reconcileShift()` allowed repeated submissions and `recount_denominations` mutations on `disputed` shifts. | [`CashDrawerShiftService.php`](file:///Users/macminim4/Projects/StockMate/app/Services/CashDrawer/CashDrawerShiftService.php), [`CashDrawerShiftAPIController.php`](file:///Users/macminim4/Projects/StockMate/app/Http/Controllers/API/CashDrawerShiftAPIController.php), [`ShiftReconciliationView.jsx`](file:///Users/macminim4/Projects/StockMate/resources/pos/src/components/cashDrawer/ShiftReconciliationView.jsx) | Locked `disputed` shifts against repeated `disputed` submissions and recount mutation; added explicit `resolve_dispute=true` second-review resolution preserving original `counted_closing_cash` and `cash_variance`, blocking same-supervisor self-resolution (unless Account Owner/Admin), and auditing via `reconcile_dispute_resolved`. |
| **CD-B-07** | **Medium** | **FIXED** | `recordMovement()` checked `idempotency_key` before `lockForUpdate()`, lacked `payload_hash` verification, and returned `200` on mismatched replay. | [`2026_12_25_100005_add_idempotency_to_cash_drawer_events.php`](file:///Users/macminim4/Projects/StockMate/database/migrations/2026_12_25_100005_add_idempotency_to_cash_drawer_events.php), [`CashDrawerMovement.php`](file:///Users/macminim4/Projects/StockMate/app/Models/CashDrawerMovement.php), [`CashDrawerShiftService.php`](file:///Users/macminim4/Projects/StockMate/app/Services/CashDrawer/CashDrawerShiftService.php), [`CashDrawerShiftAPIController.php`](file:///Users/macminim4/Projects/StockMate/app/Http/Controllers/API/CashDrawerShiftAPIController.php) | Acquired shift row `lockForUpdate()` inside transaction (and `Cache::lock` when supported) before checking idempotency, added `payload_hash` column + SHA-256 comparison returning existing record on exact match or throwing `ConflictHttpException` (HTTP `409`) on mismatch, plus `QueryException` race handling. |
| **CD-B-08** | **Medium** | **FIXED** | Backend allowed direct callers to post `execution_mode=hardware_escpos` or `auto_open=true` while store or device mode was `manual`. | [`CashDrawerShiftAPIController.php`](file:///Users/macminim4/Projects/StockMate/app/Http/Controllers/API/CashDrawerShiftAPIController.php), [`CashDrawerDeviceAPIController.php`](file:///Users/macminim4/Projects/StockMate/app/Http/Controllers/API/CashDrawerDeviceAPIController.php), [`SettingRepository.php`](file:///Users/macminim4/Projects/StockMate/app/Repositories/SettingRepository.php) | Rejected `execution_mode=hardware_escpos` and `trigger_type=device_test` (`422`) when store/device mode is `manual`, rejected `auto_open_* = true` on `manual` device upserts (`422`), rejected `log_test_event=true` health calls in `manual` mode (`422`), and forced `pos_cd_auto_open_on_cash_sale='false'` in `SettingRepository` when `manual` is saved. |
| **CD-B-09** | **Medium** | **FIXED** | Device `host` validation lacked format/SSRF checks, and `GET /api/cash-drawer/device-settings` omitted `host`, causing UI saves to overwrite a saved LAN host with `null`. | [`CashDrawerDeviceAPIController.php`](file:///Users/macminim4/Projects/StockMate/app/Http/Controllers/API/CashDrawerDeviceAPIController.php), [`PosSetting.js`](file:///Users/macminim4/Projects/StockMate/resources/pos/src/components/settings/PosSetting.js) | Validated `host` as IPv4/IPv6/RFC-1123 hostname while rejecting URL schemes, shell metacharacters, whitespace, `localhost`, loopback (`127.0.0.0/8`, `::1`), `0.0.0.0/8`, `::`, and link-local/cloud metadata (`169.254.0.0/16`, `fe80::/10`, `metadata.google.internal`). Returned `connection_details.host` only to `manage_setting`/Admin in `index()` (never secrets), preserved existing `host` on upsert unless `clear_host=true`, and updated `PosSetting.js` to load/persist `host`. |
| **CD-B-10** | **Low** | **FIXED** | `SaleIdempotencyService::computePayloadHash()` excluded `denomination_breakdown` / `change_denominations`, and cancelling `CashPaymentModel` retained stale denomination state. | [`SaleIdempotencyService.php`](file:///Users/macminim4/Projects/StockMate/app/Services/SaleIdempotencyService.php), [`PosMainPage.js`](file:///Users/macminim4/Projects/StockMate/resources/pos/src/frontend/components/PosMainPage.js) | Added `denomination_breakdown` and `change_denominations` to `computePayloadHash()` so mismatched retries return `409 Conflict`, and cleared `tenderedDenomQuantities`, `tenderedDenomPayload`, and `checkoutIdempotencyKeyRef.current` in `handleCashPayment()`. |
| **CD-B-11** | **Low** | **FIXED** | `cashDrawerSettings.js` checked `is_subscription_owner` instead of `is_account_owner`; toggling parent dependency switches cleared user sub-toggle preferences; `CashPaymentModel` emitted React `validateDOMNesting` warnings. | [`cashDrawerSettings.js`](file:///Users/macminim4/Projects/StockMate/resources/pos/src/frontend/shared/cashDrawerSettings.js), [`PosSetting.js`](file:///Users/macminim4/Projects/StockMate/resources/pos/src/components/settings/PosSetting.js), [`CashPaymentModel.js`](file:///Users/macminim4/Projects/StockMate/resources/pos/src/frontend/components/cart-product/paymentModel/CashPaymentModel.js) | Corrected `isAdminOrOwner` check to `is_account_owner` (keeping Account Owner-only Payment Methods restrictions intact), added `preservedSubTogglesRef` in `PosSetting.js` so toggling parent switches/manual mode temporarily OFF/ON restores saved sub-preferences while still applying dependency rules on Save, and replaced `''` children in `<tbody>` of `CashPaymentModel.js` with `null`. |

---

## 3. Migration Changes & Rollback Verification

Created [`2026_12_25_100005_add_idempotency_to_cash_drawer_events.php`](file:///Users/macminim4/Projects/StockMate/database/migrations/2026_12_25_100005_add_idempotency_to_cash_drawer_events.php):

- **`up()`**:
  - Adds nullable `payload_hash` (`string(64)`) to `cash_drawer_events` and unique index `cde_tenant_actor_idem_unique` on `['tenant_id', 'actor_user_id', 'idempotency_key']`.
  - Adds nullable `payload_hash` (`string(64)`) to `cash_drawer_movements`.
  - Additive only; existing rows are preserved untouched.
- **`down()`**:
  - Drops `cde_tenant_actor_idem_unique` and `payload_hash` in separate `Schema::table(...)` calls so SQLite and MySQL roll back cleanly without leaving orphan unique indexes.
- **Verified Rollback & Re-application:** Executed directly on isolated SQLite in `CashDrawerPhaseBRemediationTest::test_cd_b_04_cd_b_07_cd_b_08_cd_b_09_and_migration_rollback` (`$mig->down()` followed by `assertFalse(Schema::hasColumn('cash_drawer_events', 'payload_hash'))`, then `$mig->up()` followed by `assertTrue(...)`).

---

## 4. Tests Added & Execution Results

### 4.1 Remediation Tests Added

1. **Backend Integration & Security Tests** — [`CashDrawerPhaseBRemediationTest.php`](file:///Users/macminim4/Projects/StockMate/tests/Feature/CashDrawerPhaseBRemediationTest.php) (`4` tests, `151` assertions):
   - `test_cd_b_01_and_cd_b_06_reconciliation_dispute_and_audit_trail`
   - `test_cd_b_02_blind_closing_redacts_all_five_endpoints_for_cashier_and_preserves_supervisor_access`
   - `test_cd_b_03_cd_b_05_and_cd_b_10_checkout_allocation_paid_integrity_and_idempotency`
   - `test_cd_b_04_cd_b_07_cd_b_08_cd_b_09_and_migration_rollback`
2. **Phase A Test Hygiene Fix** — [`CashDrawerPhaseAFoundationTest.php`](file:///Users/macminim4/Projects/StockMate/tests/Feature/CashDrawerPhaseAFoundationTest.php#L814): Added `$this->flushHeaders();` after the sale `Idempotency-Key` replay assertion (`line 814`) so subsequent `cash_in` (`200`) and `cash_out` (`100`) requests did not inherit the sale's sticky `Idempotency-Key` header (which previously masked CD-B-07).
3. **Frontend Jest Tests Added** — [`cashDrawerPhaseB.test.js`](file:///Users/macminim4/Projects/StockMate/resources/pos/src/__tests__/cashDrawerPhaseB.test.js):
   - `remediation CD-B-03/05/11: rejects zero-applied cash split, PAID underpayment, and emits no validateDOMNesting warnings`
   - `remediation CD-B-02/06/09/11: enforces blind RegisterDetails, disputed shift lock, host reload persistence, toggle preservation, and account owner RBAC`

### 4.2 Targeted PHP Syntax & Test Suite Results

| Check / Suite | Command | Result |
|---|---|---|
| PHP syntax (`php -l`) | `for f in ...; do php -l "$f"; done` (11 modified/new PHP files) | **PASS** — 0 syntax errors |
| Phase B Remediation Suite | `./vendor/bin/phpunit tests/Feature/CashDrawerPhaseBRemediationTest.php` | **PASS** — `4 tests, 151 assertions` |
| Phase A Foundation Suite | `./vendor/bin/phpunit tests/Feature/CashDrawerPhaseAFoundationTest.php` | **PASS** — `11 tests, 108 assertions` |
| Targeted SQLite Backend Regression | `./vendor/bin/phpunit` on `P0RbacSqliteTest`, `StorePosDisplayOrderTest`, `SettingsStoreProfileSeparationTest`, `PublicPathConfigurationTest`, `SaleDeleteSafetyTest` | **PASS** — `12 tests, 157 assertions` (all 5 suites OK) |
| Targeted Jest Suites (9 suites) | `NODE_ENV=test npx jest --roots resources/pos/src --testEnvironment jsdom --runInBand ... 'cashDrawerPhase\|phaseC1Batch4Checkout\|navigationRedesignPhase1to3\|authSettingsMenuEntitlement\|masterLayoutWhiteScreenFix\|phase2SuperAdminUi\|sidebarMenuLabels\|topbarStoreSwitcher'` | **PASS** — `9 suites passed, 52 tests passed` (`0` failures) |
| Local Production Build | `PATH=/Users/macminim4/Projects/StockMate/node_modules/.bin:/Users/macminim4/.nvm/versions/node/v18.20.8/bin:... npm run production` | **PASS** — `webpack compiled with 4 warnings` (pre-existing autoprefixer CSS warnings); updated [`public/js/app.js`](file:///Users/macminim4/Projects/StockMate/public/js/app.js) and [`public/mix-manifest.json`](file:///Users/macminim4/Projects/StockMate/public/mix-manifest.json) |
| `git diff --check` | `git diff --check` | **PASS** — 0 whitespace/conflict issues |

### 4.3 Full Suite Comparison vs Baseline (Pre-existing Failures Separated)

- **Full PHPUnit (`php -d memory_limit=1024M ./vendor/bin/phpunit`):**
  - **Audit Baseline (pre-remediation):** `Tests: 1098, Assertions: 3336, Errors: 536, Failures: 75, Skipped: 6.`
  - **Post-remediation:** `Tests: 1102, Assertions: 3487, Errors: 536, Failures: 75, Skipped: 6.`
  - **Delta:** `+4` passing tests, `+151` passing assertions, **`0` new errors or failures**. The 536 errors and 75 failures are pre-existing MySQL-dependent/schema-specific legacy tests running under the default SQLite `:memory:` test runner.
- **Full Jest (`NODE_ENV=test npx jest --roots resources/pos/src --testEnvironment jsdom --runInBand ...`):**
  - **Audit Baseline (pre-remediation):** `Test Suites: 10 failed, 90 passed, 100 total; Tests: 15 failed, 494 passed, 509 total.`
  - **Post-remediation:** `Test Suites: 10 failed, 90 passed, 100 total; Tests: 15 failed, 496 passed, 511 total.`
  - **Delta:** `+2` passing tests, **`0` new suite or test failures**. The 10 failing suites remain identical pre-existing failures (`React is not defined` under classic JSX runtime in legacy components, `echarts` ESM parse, `salesStickyAction`, `hishnaProductEditWarehouseStock`).

---

## 5. Independent Security Probes Re-Run Results

Re-executed the independent audit security probes (`PhaseBIndependentAuditTest`, `4 tests, 94 assertions` — **OK**):

| Security Probe | Audit Baseline Behavior | Post-Remediation Observed Output |
|---|---|---|
| Zero-applied cash split (`Card 1350 + Cash 500`, no denoms) | Silently passed (`201`) | `status=422` rejected |
| `PAID` underpayment with over-tender | Converted to `PARTIAL` + large change | `status=422` rejected |
| `POST /api/sales` same `Idempotency-Key`, altered denominations | `status=200 replayed=yes` | `status=409 replayed=no` |
| Blind-close `GET /api/pos-shifts/current` | Leaked `opening_float`, `expected_closing_cash`, ledger sums | `{"blind_closing":true}` (all sensitive keys omitted) |
| Blind-close `GET /api/pos-shifts` | Leaked `opening_float`, `expected_cash_*`, `cash_variance` | All expected/variance/float keys absent |
| Blind-close `GET /api/pos-shifts/{id}` | Leaked `expected_closing_cash`, movements, counts | `expected_closing_cash=ABSENT`, `movements_count=0` |
| Blind-close `GET /api/get-register-details` | Leaked `total_cash_amount`, `cash_in`, `cash_out` | All financial totals `ABSENT` (`blind_closing=true`) |
| Blind-close `POST /api/pos-shifts/{id}/close` | Returned `expected_closing_cash`, `cash_variance` | `expected_closing_cash=ABSENT`, `cash_variance=ABSENT` |
| `POST /api/pos-shifts/{id}/reconcile` + `disputed` recount overwrite | Crashed PHP `Error` / allowed recount overwrite | Supervisor reconcile `200`; `reReconcileAfterDispute` rejected `422`; second-reviewer `resolve_dispute=true` returns `200` + `LifecycleAuditLog` |
| Manual mode `execution_mode=hardware_escpos` | Accepted `200` | `status=422` rejected |
| `POST /api/cash-drawer/events` duplicate retry | Inserted `2` rows | `1` row created; mismatch returns `409` |
| Cash movement `Idempotency-Key` payload mismatch | Returned `200` old record | `status=409` rejected |
| Device `host` injection (`http://evil.local; rm -rf /`) & reload persistence | Accepted `200`; omitted `host` in `GET` | Bad host `422`; `GET` returns `connection_details.host="192.168.1.50"` to Admin |

---

## 6. Headless Browser UI & Responsive QA (`1440px` & `390px`)

Verified rendered pages in headless Google Chrome against the freshly compiled Mix production bundle (`25 Dec 15:00`) using an isolated ephemeral SQLite DB (`/tmp/stockmate_qa_ui.sqlite`, removed afterward):

- **POS Settings (`1440px` & `390px`):** Default `Disabled` banner (`scrollWidth=1435 <= 1440`), toggling ON reveals `Hybrid Mode`, Cash Handling grid, Hardware config, and BDT denominations (`overflow1440=false`, `overflow390=false`, `brokenCardsCount=0`). Dependency rules, `Auto-open` default `false`, `Reset to Defaults` modal, and `"POS Settings updated successfully."` save toast all verified.
- **POS Shift Opening & Denomination Counter (`1440px`):** `"Open Cash Register Shift"` calculated `Total: ৳ 1,000.00` and opened Shift `#1`.
- **Checkout Modal (`1440px`):** `Make Payment` rendered `Hybrid Mode`, Quick Cash (`Exact`, `৳1400`, `৳1500`, `৳2000`), interactive denomination counter (`Total: ৳ 1,500.00`), and `Change Return: ৳ 150.00` with `overflowCheckout1440=false`. (Note: automated `Make Payment` submission in the minimal QA DB remained on the modal because unrelated `purchases` dashboard queries are absent from the lightweight UI QA fixture; full `POST /api/sales` checkout and idempotency are verified end-to-end in PHPUnit.)
- **Cash In/Out & Shift Closing (`1440px`):** `Cash In (+200)` rendered `"Confirm Append-Only Ledger Entry"` confirmation and updated `Expected Closing Cash: ৳ 1,200.00`; closing with `2500` recorded shift cleanly.
- **Reconciliation Report (`1440px` & `390px`):** Rendered `#1` `Pending Review` row with `Inspect` action; `overflow1440=false`, `overflow390=false`, horizontal table wrapper (`366px` container / `705px` table).
- **Cash Drawer OFF Mode (`1440px`):** Disabling Cash Drawer removed `Cash In / Cash Out` and `Manual Open Drawer` menu items cleanly on `/user/pos`.

---

## 7. Remaining Risks & Pre-Existing Constraints

1. **Pre-Existing Full-Suite Environment Dependencies:** Full PHPUnit (`1102` tests) and full Jest (`100` suites) carry baseline MySQL-only schema assumptions and legacy classic-JSX/ESM transform gaps unrelated to Cash Drawer changes (`536` errors / `75` failures in PHPUnit; `10` suites / `15` tests in Jest — unchanged from baseline).
2. **Phase C Hardware Scope Intentionally Deferred:** Device `host` validation blocks SSRF/scheme/shell injection safely at configuration time; live LAN/USB/Serial/bridge command dispatch remains unimplemented per Phase B scope and requires Phase C approval.
3. **Currency Denomination UI Enhancement Deferred:** Dynamic currency-denomination enhancements remain out of scope pending dedicated currency configuration audit and approval.
