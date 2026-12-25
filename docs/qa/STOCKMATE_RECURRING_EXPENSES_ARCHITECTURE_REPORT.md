# StockMate — Recurring Expenses (Option A: Fully Automatic) Architecture & Change-Impact Report

**Date:** 2026-12-25  
**Git Baseline Preserved:** `main` @ `54fe961be8fef291388567d2129a595b4fdf7956` + [STOCKMATE_GIT_SAFETY_SNAPSHOT_2026_12_25.md](file:///Users/macminim4/Projects/StockMate/docs/qa/STOCKMATE_GIT_SAFETY_SNAPSHOT_2026_12_25.md)  
**Verdict:** **Compatible** — No critical architectural conflicts discovered. Proceeds without altering `expenses` table schema or Cash Drawer / Reporting / Lifecycle logic.

---

## 1. Existing Reusable Components Verified

- **Expense Domain:** `Expense` ([Expense.php](file:///Users/macminim4/Projects/StockMate/app/Models/Expense.php)), `ExpenseRepository::storeExpense()` ([ExpenseRepository.php](file:///Users/macminim4/Projects/StockMate/app/Repositories/ExpenseRepository.php)), `ExpenseCategory` ([ExpenseCategory.php](file:///Users/macminim4/Projects/StockMate/app/Models/ExpenseCategory.php)), `Store` ([Store.php](file:///Users/macminim4/Projects/StockMate/app/Models/Store.php)), `Warehouse` ([Warehouse.php](file:///Users/macminim4/Projects/StockMate/app/Models/Warehouse.php)).
- **Tenancy, RBAC & Store Access:** `BelongsToTenant`, `Multitenantable`, `RoleResolutionService::resolveActiveStore()` / `userBelongsToStore()`, `ReportAuthorizationService::assertUserBelongsToStore()`, existing Expense permissions (`view_expenses`, `create_expenses`, `edit_expenses`, `manage_expenses`), `TenantExists` validation rule.
- **Scheduler & Queue:** `App\Console\Kernel` (`scheduleInProcess` for Hostinger `proc_open`-safe cron + `queue:work --stop-when-empty --max-time=50 --tries=3 --backoff=10` + `withoutOverlapping` + `RestoreOperationalGuard`), `config/queue.php` (`database` connection with `after_commit => true`, `failed_jobs`).
- **Audit & Notifications:** `LifecycleAuditService::record()` ([LifecycleAuditService.php](file:///Users/macminim4/Projects/StockMate/app/Services/Lifecycle/LifecycleAuditService.php)) — works cleanly in console/queued context (`actor = null`, explicit `$tenantId`, `$storeId`, `$correlationId`); `NotificationService::notify()` ([NotificationService.php](file:///Users/macminim4/Projects/StockMate/app/Services/NotificationService.php)).
- **Accounting & P&L:** `ProfitCalculationService` ([ProfitCalculationService.php](file:///Users/macminim4/Projects/StockMate/app/Services/ProfitCalculationService.php)) + `InvalidatesProfitCache` trait on `Expense`; `ExpenseWarehouseReportExport`, `UniversalReportService`. Note: StockMate's `Expense` workflow has **no** payment method, payment status, or Cash Drawer ledger deduction (`expenses` = operating expense ledger only).
- **Frontend UI & Navigation:** `Expenses.js`, `MasterLayout`, `asideConfig.js`, `routes.js`, `ModuleSecondaryNav.css`, `ReactDataTable`, StockMate orange CSS conventions.

---

## 2. Required New Files and Modifications

### New Backend Files
- Migrations:
  - `database/migrations/2026_12_26_200001_create_recurring_expenses_table.php`
  - `database/migrations/2026_12_26_200002_create_recurring_expense_occurrences_table.php`
- Models:
  - `app/Models/RecurringExpense.php`
  - `app/Models/RecurringExpenseOccurrence.php`
- Services:
  - `app/Services/RecurringExpense/RecurringExpenseScheduleCalculator.php` (pure calendar math: daily, weekly, monthly month-end clamp, yearly leap-year handling, timezone-aware due checks, start/end boundary enforcement)
  - `app/Services/RecurringExpense/RecurringExpenseService.php` (CRUD, store/tenant/warehouse/category/user authorization, pause/resume/cancel lifecycle, immutable audit logging)
  - `app/Services/RecurringExpense/RecurringExpenseExecutionService.php` (idempotent occurrence execution, normal `Expense` creation, queue-retry & failure recovery, cache invalidation, audit + notifications)
  - `app/Services/RecurringExpense/RecurringExpenseSchedulerService.php` (missed-occurrence catch-up batching, `lockForUpdate` + `Cache::lock` concurrency safety, unique occurrence reservation, queued job dispatch)
- Queue Job & Console Command:
  - `app/Jobs/ProcessRecurringExpenseOccurrenceJob.php` (`ShouldQueue`, `$tries = 3`, `$backoff = [10, 30, 60]`)
  - `app/Console/Commands/ProcessRecurringExpensesCommand.php` (`recurring-expenses:process`)
- Requests, Resources, Controller:
  - `app/Http/Requests/StoreRecurringExpenseRequest.php`
  - `app/Http/Requests/UpdateRecurringExpenseRequest.php`
  - `app/Http/Controllers/API/RecurringExpenseAPIController.php`
- Feature Tests:
  - `tests/Feature/RecurringExpensesFeatureTest.php`

### Backend Modifications (Targeted, Backward-Compatible)
- `app/Models/Expense.php`: Add optional `recurringOccurrence()` `hasOne` relation and read-only `recurring_schedule_id` / `recurring_occurrence_id` metadata when eager-loaded (`$this->relationLoaded('recurringOccurrence')`) without changing `expenses` table schema or write rules.
- `app/Repositories/ExpenseRepository.php`: Add `storeGeneratedExpense(array $attributes, string $tenantId)` resolving `expense_code` strictly for `$tenantId` (fixing CLI/queue `getSettingValue` single-tenant risk) and reusing standard `Expense` creation & `reference_code` formatting.
- `app/Http/Controllers/API/ExpenseAPIController.php`: Eager-load optional `recurringOccurrence` summary in `index()`/`show()`.
- `app/Console/Kernel.php`: Register `recurring-expenses-process` via `$this->scheduleInProcess(...)` with `withoutOverlapping(5)` and `RestoreOperationalGuard`.
- `routes/api.php`: Register `/api/recurring-expenses` CRUD, lifecycle actions (`pause`, `resume`, `cancel`), `/history`, `/failures`, `/occurrences/{id}/retry` behind existing `view_expenses|create_expenses|edit_expenses|manage_expenses` middleware.

### Frontend New & Modified Files
- New API client: `resources/pos/src/shared/recurringExpenses/recurringExpenseApi.js`
- New shared nav & UI components:
  - `resources/pos/src/components/expense/ExpensesSecondaryNav.jsx` (tabs: All Expenses, Recurring Expenses, Recurring History)
  - `resources/pos/src/components/expense/RecurringExpenses.jsx` (KPI cards, filters, schedule table, detail modal, create/edit modal, pause/resume/cancel, failure panel & retry)
  - `resources/pos/src/components/expense/RecurringExpenseFormModal.jsx` (create/edit with category, store/warehouse, amount, frequency, weekday/day/month, start/end date, IANA timezone, description, notes)
  - `resources/pos/src/components/expense/RecurringExpenseDetailModal.jsx` (schedule config, lifecycle state, generated expense history links, error state/retry)
  - `resources/pos/src/components/expense/RecurringExpenseHistory.jsx` (dedicated Recurring History tab for all/generated/failed occurrences + retry failed occurrences)
  - `resources/pos/src/components/expense/RecurringExpenses.css`
- Modified:
  - `resources/pos/src/components/expense/Expenses.js` (embed `ExpensesSecondaryNav` + subtle recurring badge if generated by a recurring schedule)
  - `resources/pos/src/routes.js` (lazy routes `/user/recurring-expenses`, `/user/recurring-expenses/history`)
  - `resources/pos/src/config/asideConfig.js` (`Expenses` submenu entry for `Recurring Expenses` + `subPath`)
  - `resources/pos/src/__tests__/recurringExpensesUi.test.js`

---

## 3. Required Additive Database Migrations

1. `2026_12_26_200001_create_recurring_expenses_table.php` (`recurring_expenses`):
   - FKs: `store_id -> stores.id` (`CASCADE`), `warehouse_id -> warehouses.id` (`SET NULL`), `expense_category_id -> expense_categories.id` (`RESTRICT`), `created_by_user_id / assigned_user_id / updated_by_user_id -> users.id` (`SET NULL`).
   - Indexes: `tenant_id`, `store_id`, `status`, `next_occurrence_date`, composite `['tenant_id', 'status', 'next_occurrence_date']`, composite `['tenant_id', 'store_id', 'status']`.
2. `2026_12_26_200002_create_recurring_expense_occurrences_table.php` (`recurring_expense_occurrences`):
   - FKs: `recurring_expense_id -> recurring_expenses.id` (`CASCADE`), `expense_id -> expenses.id` (`SET NULL`, unique), `store_id -> stores.id` (`CASCADE`).
   - **Critical Duplicate Protection:** `UNIQUE (recurring_expense_id, occurrence_date)` (`uniq_recurring_expense_occurrence`).
   - Indexes: `['tenant_id', 'status', 'occurrence_date']`, `['recurring_expense_id', 'status']`.
- Existing `expenses` table and historical rows remain 100% untouched.

---

## 4. Scheduler & Queue Design

1. `Kernel::schedule()` invokes `recurring-expenses:process --batch=100` in-process every 5 minutes with `withoutOverlapping(5)` and restore quiescence check (`RestoreOperationalGuard`).
2. `RecurringExpenseSchedulerService` queries due active schedules (`next_occurrence_date <= UTC today + 1 day`), checks each schedule against `$now->copy()->setTimezone($schedule->timezone)->toDateString()`, locks schedule (`Cache::lock` + `lockForUpdate()`), catches up any missed dates up to `$maxOccurrencesPerSchedule` (default `31` per pass to prevent unbounded queue flooding after long downtime), inserts/reserves unique occurrence rows (`status = 'pending'`), advances `next_occurrence_date` (or marks `completed` if beyond `end_date`), and dispatches `ProcessRecurringExpenseOccurrenceJob` (`afterCommit()`, database queue, `$tries = 3`, `$backoff = [10, 30, 60]`).
3. `ProcessRecurringExpenseOccurrenceJob` calls `RecurringExpenseExecutionService::executeOccurrence()` which locks the occurrence and schedule inside `DB::transaction`, exits idempotently if `expense_id` is already set, respects pause/cancel/start/end checks, creates the normal `Expense` row, marks occurrence `generated`, updates `last_generated_date`, logs audit & notification, or records rolled-back failure metadata outside the failed transaction before rethrowing for queue retries.

---

## 5. Accounting & Reporting Integration

- Each executed occurrence creates one normal row in `expenses` with `date = occurrence_date`, `amount = amount_snapshot`, `expense_category_id`, `warehouse_id` (optional store-level `NULL`), `user_id`, `title`, `details`, and tenant-scoped `reference_code`.
- No fake payments or cash/bank register ledger entries are created (matching StockMate's `Expense` accounting model).
- `ProfitCalculationService`, `ExpenseWarehouseReportExport`, `UniversalReportService`, and `/user/expenses` automatically include generated expenses on their `occurrence_date` without double counting, and `InvalidatesProfitCache` invalidates cached KPIs automatically using `$expense->tenant_id`.
- Editing, pausing, or cancelling a schedule never mutates or deletes already generated `Expense` rows.

---

## 6. Risks & Backward Compatibility

- **CLI / Multi-Tenant Setting Leakage Risk (Mitigated):** Standard `getSettingValue('expense_code')` is unsafe in unauthenticated console/queue runs; `ExpenseRepository::storeGeneratedExpense()` explicitly queries `Setting::withoutGlobalScope('tenant')->where('tenant_id', $tenantId)` instead.
- **Cash Drawer / Reporting / Lifecycle Preservation:** Existing Cash Drawer files, migrations, Reporting queries, and Lifecycle Governance components remain untouched.
- **Queue Sync vs Database Parity:** All dispatches use `afterCommit()` and deterministic idempotent DB uniqueness, making both `QUEUE_CONNECTION=database` workers and `QUEUE_CONNECTION=sync` tests behave identically.
- **Production Safety:** Local migrations may run ONLY in SQLite/local test verification after explicit check; **never** run against production.
