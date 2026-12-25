# Phase 0.7 — Independent Plan Review

**Review Date:** 2026-12-25  
**Target Plan:** [09_phase_0_7_controlled_verification_and_preservation_plan.md](file:///Users/macminim4/Projects/StockMate/docs/architecture/phase-0-readiness/09_phase_0_7_controlled_verification_and_preservation_plan.md)  
**Repository Baseline:** `/Users/macminim4/Projects/StockMate` (`main` @ `54fe961be8fef291388567d2129a595b4fdf7956`; `0` staged, `97` modified, `0` deleted, `218` untracked `public/js/chunks/`, `117` untracked non-chunk files prior to this report)  
**Review Mode:** Strictly Read-Only (zero file edits, zero tests/migrations/builds executed, zero Git or DB mutations)

---

## 1. Review Verdict

### **Verdict: `CONDITIONAL APPROVAL — REQUIRES CORRECTIONS BEFORE EXECUTION`**

The Phase 0.7 plan (`09_`) accurately captures the repository baseline, the migration split (`2026_12_26_100001` pending vs. `2026_12_26_200001–200002` already executed in local `digital_inventory_pos`), the `21` active vs. `176` superseded Mix chunks, and the `CD-B-09` defect. However, independent verification against the actual repository source, diffs, and test harnesses identified **4 blocking corrections** in commit boundaries, Mix asset consistency, PHPUnit SQLite vs. MySQL isolation, and local database backup/QA safety that must be corrected before execution.

---

## 2. Confirmed Strengths

1. **Accurate Baseline & Discrepancy Reconciliation (`VERIFIED`):** Correctly accounts for `97` modified files, `0` staged, `0` deleted, `218` chunks (`21` active `.js` + `21` `.LICENSE.txt` + `176` superseded), and `117` untracked non-chunk files, while reflecting live `digital_inventory_pos` migration state (`2026_12_26_100001` `Pending`; `2026_12_26_200001–200002` `Ran` in Batches `38–39`).
2. **Database Isolation Awareness (`VERIFIED`):** Properly cites [TestDatabaseGuard.php](file:///Users/macminim4/Projects/StockMate/tests/TestDatabaseGuard.php) blocking `digital_inventory_pos` and restricting MySQL test execution to `digital_inventory_pos_test` (or sibling approved DBs).
3. **Asset Preservation (`VERIFIED`):** Explicitly forbids `git clean` / deletion of `public/js/chunks/`, protecting both the `21` active manifest chunks (+ `.LICENSE.txt`) and the `176` historical chunks per policy.
4. **Correct Identification of `CD-B-09` & `SaleLifecycleHandler` Coupling (`VERIFIED`):** Correctly flags [CashDrawerDeviceAPIController.php:226-247](file:///Users/macminim4/Projects/StockMate/app/Http/Controllers/API/CashDrawerDeviceAPIController.php#L226-L247) and the `WS-1` + `WS-2` coupling inside [SaleLifecycleHandler.php:321-363,435-479](file:///Users/macminim4/Projects/StockMate/app/Services/Lifecycle/Handlers/SaleLifecycleHandler.php#L321-L363).

---

## 3. Blocking Issues Found

### B-1: `Commit 1` (`WS-5`) Missing Shared `HeaderAllButton.js` Dependency (`VERIFIED`)
- **Finding:** `09_` places `resources/pos/src/frontend/components/header/HeaderAllButton.js` solely in **Commit 2 (WS-2)**, while placing `navigationRedesignPhase1to3.test.js` in **Commit 1 (WS-5)**.
- **Source Proof:** [navigationRedesignPhase1to3.test.js:306-359](file:///Users/macminim4/Projects/StockMate/resources/pos/src/__tests__/navigationRedesignPhase1to3.test.js#L306-L359) (`test 7`) imports and tests [HeaderAllButton.js](file:///Users/macminim4/Projects/StockMate/resources/pos/src/frontend/components/header/HeaderAllButton.js#L10-L85), which mixes **WS-5** navigation logic (`prepareUserMenuRoutes`, `resolveDefaultWorkspacePath`, `isPosOnlyUser` -> `Logout` vs `Close POS`) with **WS-2** Cash Drawer props (`drawerEnabled`, `hasOpenShift`, `onOpenCashInOut`).
- **Impact:** Commit 1 cannot pass `V7` (`navigationRedesignPhase1to3.test.js`) independently unless `HeaderAllButton.js` (or its WS-5 hunks) is included or Commit 1 + Commit 2 are combined.

### B-2: Deferring Mix Build Artifacts to `Commit 4` Leaves `Commits 1–3` with Stale Bundles (`VERIFIED`)
- **Finding:** `09_` puts `public/js/app.js`, `public/mix-manifest.json`, and the `21` active chunks into **Commit 4** after Commits 1, 2, and 3.
- **Impact:** Any checkout or deployment of Commits 1, 2, or 3 has `public/app.js` and `public/mix-manifest.json` from `54fe961` pointing to old chunk hashes that no longer match the committed React components/routes.

### B-3: `V5` / `V6` Lack Suite-Level SQLite vs. MySQL Separation — Destructive `Schema::dropAllTables()` Risk (`VERIFIED`)
- **Finding:** Programmatic scan of `tests/` reveals:
  - **`75`** test files build an in-test schema via `Schema::dropAllTables()` / `Schema::create(...)` (including `RecurringExpensesFeatureTest.php`, `SettingsAdminRbacTest.php`, `P0RbacSqliteTest.php`, `CashDrawer*Test.php`, `LifecycleRbacAuditAndApprovalTest.php`, `TransactionReversalEngineTest.php`).
  - **`40`** test files use `DatabaseTransactions` without building their own schema (e.g., `SalesReportRegressionTest`, `PaymentRemediationA34Test`, `DynamicFormFieldSystemTest`, `StoreBackupAndRestoreTest`, `UserManagementSecurityTest`).
- **Risk:**
  1. Running the `40` `DatabaseTransactions` tests under `phpunit.xml` (`sqlite :memory:`) fails (`no such table`).
  2. Conversely, running any of the `75` `Schema::dropAllTables()` tests against MySQL `digital_inventory_pos_test` **wipes all 128+ cloned tables** in `digital_inventory_pos_test`, breaking `V6` MySQL tests (`DatabaseTransactions`, concurrency, scheduler).
- **Correction Required:** `V5` (SQLite `:memory:`) and `V6` (MySQL `digital_inventory_pos_test`) must have mutually exclusive suite lists, and `V6` must never run `Schema::dropAllTables()` tests on the cloned MySQL DB.

### B-4: `V9` (Populated Chrome QA) Against `digital_inventory_pos` Risks Overwriting Unrelated Local Dev Data on Rollback (`VERIFIED`)
- **Finding:** `09_` proposes running `V9` mutating browser walkthroughs (POS checkout, shift open/close, Lifecycle approve/reject, Recurring Expenses create/pause/retry) against `http://127.0.0.1:8000` (which uses `digital_inventory_pos`), while Section 8 lists "restore `.sql.gz` dump" as rollback.
- **Risk:** Restoring a pre-migration `.sql.gz` dump over `digital_inventory_pos` overwrites *all* tables—destroying any unrelated local development records created after that snapshot. Even `V9` itself mutates `digital_inventory_pos` unless isolated or explicitly snapshotted immediately prior.

---

## 4. Ownership Mapping Completeness & Missing Dependencies

### 4.1 Completeness Audit (`97` Modified + `117` Untracked Non-Chunk)
- **Accounted Files:** Using explicit paths plus braced/directory shorthand, `09_` covers all `97` modified files and `116` pre-Phase-0.7 untracked non-chunk files (plus noting itself as the `117`th).
- **Minor Ownership Count Bug in `09_` Section 3:**
  - `SaleLifecycleHandler.php` was counted inside **WS-1 (`10` modified)** *and* again under **Shared Files (`8` modified)**, inflating the raw sum (`10+26+5+24+16+2+4+8+3=98` instead of `97`).
  - `StockMateDatePicker.jsx` and `ThemedSelect.jsx` were listed under WS-7 and Section 4 Shared Matrix, omitting them from Section 3's "Shared Files (`8`)" count (actually **`10`** shared source files, or **`12`** including `app.js` and `mix-manifest.json`).
  - `SettingsDashboardCards.jsx` and `SettingsSecondaryNav.jsx` (WS-5) also depend on `routes.js` (`accountOwnerOnly` payment-methods, dual-screen, form-field-settings) and `asideConfig.js` (`isMenuEntryAllowed`).
- **Missing Explicit Basenames to Expand in Final Checklist:** Expand braced paths explicitly for the `5` remaining Jest files (`authSettingsMenuEntitlement`, `masterLayoutWhiteScreenFix`, `phase2SuperAdminUi`, `rbacSidebarAndRouteAuthorizationUi`, `topbarStoreSwitcher`), `4` Cash Drawer Jest files, `6` `components/cashDrawer/*` files, and `7` migration filenames (`100001–100005`, `200001–200002`) before staging so `git add` scripts never miss or over-include files.

### 4.2 Missing Dependencies & Verification Gaps Identified
1. **`WS-2` Missing Verification Item:** `routes/api.php` (`RecurringExpenses`) lacks `plan_feature` middleware (tracked as F-15 for P1), and `2026_12_26_200001` uses `store_id -> ON DELETE CASCADE` (record as acceptable or address before production).
2. **`CashDrawerShiftService` Runtime Check:** `digital_inventory_pos` currently has `pos_register_shifts_count = 0`; `V9` must test opening, cash-in/out, checkout, blind closing, and reconciling at least one shift end-to-end on a disposable copy/snapshot.
3. **`Schedule` / Queue Worker Verification for `WS-3`:** `V6` should explicitly assert `php artisan recurring-expenses:process --batch=10` + `queue:work --stop-when-empty` transitions an occurrence from `pending` -> `generated` and creates exactly `1` `Expense` row with `reference_code` scoped to the schedule's `tenant_id`.
4. **Missing ESLint / Static JS Check in `V1`–`V9`:** Add `eslint` check across modified `.js`/`.jsx` files (matching [STOCKMATE_GIT_SAFETY_SNAPSHOT_2026_12_25.md](file:///Users/macminim4/Projects/StockMate/docs/qa/STOCKMATE_GIT_SAFETY_SNAPSHOT_2026_12_25.md)) before `V8` (`npm run production`).
5. **Lifecycle Concurrency Harness Specificity (`V6`):** Confirm the new Lifecycle InnoDB parallel worker test uses `DB::connection()` pointing strictly to `digital_inventory_pos_test` (never `Schema::dropAllTables()`) and tests concurrent `approveRequest` vs `approveRequest` (one succeeds, one gets `409 Conflict`) and `approveRequest` vs direct `Sale` update (TOCTOU `target_state_hash` mismatch `409`).

---

## 5. Commit Sequence Assessment & Recommended Safest Order

### Assessment of Proposed 4-Commit Sequence in `09_`
- **Commit 1 (`WS-5 + WS-6 + WS-7`) Standalone?** **NO** as written: fails `navigationRedesignPhase1to3.test.js` without `HeaderAllButton.js` (`B-1`), and lacks updated Mix assets (`B-2`).
- **Commit 2 (`WS-1 + WS-2 + WS-4`) Standalone?** **Mostly YES** (after `CD-B-09` fix), except `public/js/app.js` / `mix-manifest.json` are missing until Commit 4 (`B-2`), and `routes.js` / `asideConfig.js` must not include WS-3 links until Commit 3.
- **Commit 3 (`WS-3 Recurring Expenses`) Standalone?** **YES** (cleanly isolated from WS-2), once `WS-7` (`isInvalid` props) and `2026_12_24_000001` (`LifecycleAuditLog`) are present, provided Mix assets are rebuilt.
- **Commit 4 (Combined Assets & Docs)?** Deferring Mix assets breaks atomicity of Commits 1–3 (`B-2`).

### Recommended Safest Commit Order (2 Options)

- **Option A (Recommended — Zero Broken Intermediate States, Zero Hunk-Split Risk):**
  1. **Commit 1 — `Operations, Cash Drawer, Reporting, Lifecycle, RBAC, Navigation & Theme Baseline`:** Commit `WS-1 + WS-2 + WS-4 + WS-5 + WS-6 + WS-7` + `public/js/app.js` + `public/mix-manifest.json` + the `21` active manifest `.js` chunks (+ `.LICENSE.txt`), **excluding** `.phpunit.result.cache` and the `176` superseded chunks. *(Wait: rebuild `npm run production` once if `WS-3` is split into Commit 2, or include `WS-3` after `V2`/`V6`/`V9` pass.)*
  2. **Commit 2 — `Recurring Expenses (WS-3)`** *(if separated)*: Commit all `WS-3` backend/frontend/migrations/tests + regenerated `app.js` / `mix-manifest.json` / `expenses.*.js` chunk.
  3. **Commit 3 — `Verification & Architecture Docs`:** Commit `docs/qa/*`, `docs/data-lifecycle/*`, `docs/global-saas-audit/*`, `docs/architecture/phase-0-readiness/*`.

- **Option B (Strict 3-Step Code Split with Atomic Assets per Commit):**
  1. **Commit 1 (`WS-6 + WS-7 + WS-5`):** Include `HeaderAllButton.js` WS-5 hunks (or defer `test 7` until Commit 2), omit WS-2/WS-3 links in `asideConfig.js`/`routes.js`, and **run & commit `npm run production` inside Commit 1**.
  2. **Commit 2 (`WS-1 + WS-2 + WS-4`):** Include `CD-B-09` fix, all 6 Cash Drawer migrations, `SaleLifecycleHandler.php`, `RoleTemplateRegistry.php`, and **run & commit `npm run production` inside Commit 2**.
  3. **Commit 3 (`WS-3` + Docs):** Include Recurring Expenses, `2026_12_26_200001–200002`, **run & commit `npm run production` inside Commit 3**, and commit docs.

---

## 6. `V1`–`V9` & Migration Rollback Assessment

| Check | Verdict | Required Correction |
|---|---|---|
| **V1 (PHP Lint)** | `PASS` | Add ESLint check on modified React files. |
| **V2 (Recurring Expenses PHPUnit)** | `PASS` | Confirmed SQLite-suitable (`buildSchema()` uses `:memory:`). |
| **V3 (RBAC SQLite Tests)** | `PASS` | Confirmed SQLite-suitable (`buildSchema()` / `buildSqliteSchema()`). |
| **V4 (Cash Drawer & Lifecycle SQLite)** | `PASS` | Confirmed SQLite-suitable; **also** requires `CD-B-09` test coverage after fix. |
| **V5 (Full 153 PHPUnit Baseline)** | **`NEEDS CORRECTION`** | Split explicitly into **`V5a` (SQLite `:memory:` suites)** and **`V5b` (`40` `DatabaseTransactions` MySQL suites)**; never run `Schema::dropAllTables()` tests against `digital_inventory_pos_test`. |
| **V6 (Isolated MySQL & Concurrency)** | **`NEEDS CORRECTION`** | Enforce serial sub-steps on `digital_inventory_pos_test`: (1) run `2026_12_26_100001` on cloned `digital_inventory_pos_test`, (2) run `40` `DatabaseTransactions` suites (wrapped in rollback transactions), (3) run parallel Cash Drawer + Lifecycle InnoDB harnesses + Recurring Expenses scheduler/queue smoke test, (4) drop/recreate `digital_inventory_pos_test` afterwards. |
| **V7 (All 104 Jest Suites)** | `PASS` | Safe to run in parallel with `V1`–`V4` (`JSDOM`). |
| **V8 (`npm run production`)** | `PASS` | Must run per commit if using Option B, or once after final `CD-B-09` fix in Option A. |
| **V9 (Populated Chrome QA)** | **`NEEDS CORRECTION`** | Do **not** mutate `digital_inventory_pos` blindly if full `.sql.gz` restore could erase unrelated dev work: either point temporary QA config at `digital_inventory_pos_test` OR capture a fresh pre-V9 dump immediately before `V9` and clean up / restore only if no unrelated dev work occurred. |
| **Migration Rollback (`2026_12_26_100001`)** | **`NEEDS CORRECTION`** | On `digital_inventory_pos`, prefer **`migrate:rollback --step=1`** (additive columns only) rather than full DB restore so unrelated local dev records are never overwritten. |

---

## 7. Mix Asset Handling Assessment

- **Verified Safe:** `public/mix-manifest.json` references `35` chunks (`14` committed + `21` untracked `.js` + `21` matching `.LICENSE.txt`). `09_` correctly preserves all `21` active chunks (+ `.LICENSE.txt`) and leaves the `176` historical chunk files untouched.
- **Required Guard:** Before committing, verify programmatically that every `/js/chunks/*.js` entry in `public/mix-manifest.json` exists on disk under `public/js/chunks/` and that `app.js` hash matches `public/mix-manifest.json["/js/app.js"]`.

---

## 8. Required Corrections Summary & Final Approval Recommendation

Before approving execution of Phase 0.7:
1. **Fix `B-1`:** Include `HeaderAllButton.js` with `WS-5` (or combine `WS-1+2+4+5+6+7` per **Option A**).
2. **Fix `B-2`:** Commit matching Mix assets (`app.js`, `mix-manifest.json`, active chunks) atomically inside each code commit (never leave stale assets in intermediate commits).
3. **Fix `B-3`:** Split `V5`/`V6` so `75` `Schema::dropAllTables()` tests run strictly on SQLite `:memory:` and `40` `DatabaseTransactions` + concurrency/scheduler tests run strictly on `digital_inventory_pos_test`.
4. **Fix `B-4`:** Protect `digital_inventory_pos` unrelated dev data by using `migrate:rollback --step=1` for `2026_12_26_100001` and running mutating `V9` Chrome QA against `digital_inventory_pos_test` (or an immediate pre-QA snapshot).
5. **Fix Section 3 Ownership Count:** Remove double-counting of `SaleLifecycleHandler.php` and list all `10` shared files consistently.

### Final Approval Recommendation
**`APPROVE WITH CORRECTIONS (Option A Recommended)`** — Once the 5 corrections above are accepted, authorize Phase 0.7 execution (`2026_12_26_100001` local verification + `CD-B-09` fix + `V1`–`V9` verification + Option A preservation commits) **before** starting P0 security remediation.
