<?php

namespace Tests\Feature;

use App\Exports\ExpenseWarehouseReportExport;
use App\Jobs\ProcessRecurringExpenseOccurrenceJob;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\LifecycleAuditLog;
use App\Models\MultiTenant;
use App\Models\Plan;
use App\Models\PlanFeature;
use App\Models\RecurringExpense;
use App\Models\RecurringExpenseOccurrence;
use App\Models\Role;
use App\Models\Setting;
use App\Models\Store;
use App\Models\Subscription;
use App\Models\User;
use App\Models\UserStore;
use App\Models\Warehouse;
use App\Services\ProfitCalculationService;
use App\Services\RecurringExpense\RecurringExpenseExecutionService;
use App\Services\RecurringExpense\RecurringExpenseScheduleCalculator;
use App\Services\RecurringExpense\RecurringExpenseSchedulerService;
use App\Services\Reporting\UniversalReportService;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class RecurringExpensesFeatureTest extends TestCase
{
    private User $ownerA;
    private User $viewerA;
    private User $ownerB;
    private Store $storeA1;
    private Store $storeA2;
    private Store $storeB1;
    private Warehouse $warehouseA1;
    private Warehouse $warehouseA2;
    private Warehouse $warehouseB1;
    private ExpenseCategory $categoryA;
    private ExpenseCategory $categoryB;
    private RecurringExpenseScheduleCalculator $calculator;
    private RecurringExpenseSchedulerService $scheduler;
    private RecurringExpenseExecutionService $executor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildSchema();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach ([
            'view_expenses',
            'create_expenses',
            'edit_expenses',
            'delete_expenses',
            'manage_expenses',
            'view_operational_reports',
            'manage_reports',
        ] as $permName) {
            Permission::firstOrCreate(['name' => $permName, 'guard_name' => 'web']);
        }

        Role::firstOrCreate(['name' => Role::ADMIN, 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => Role::SUPER_ADMIN, 'guard_name' => 'web']);

        [$this->ownerA, $this->storeA1] = $this->seedTenantAdmin('Alpha', 'USD');
        $this->storeA2 = Store::withoutGlobalScopes()->create([
            'name' => 'Alpha Second Branch',
            'tenant_id' => $this->storeA1->tenant_id,
            'user_id' => $this->ownerA->id,
            'status' => true,
        ]);
        UserStore::create(['user_id' => $this->ownerA->id, 'store_id' => $this->storeA2->id]);

        $viewerRole = Role::firstOrCreate([
            'name' => 'Expense Viewer',
            'guard_name' => 'web',
            'tenant_id' => $this->storeA1->tenant_id,
            'owner_user_id' => $this->ownerA->id,
            'store_id' => $this->storeA1->id,
            'is_active' => true,
        ]);
        $viewerRole->syncPermissions(['view_expenses']);

        $this->viewerA = User::create([
            'first_name' => 'View',
            'last_name' => 'Only',
            'email' => 'viewer@alpha.local',
            'password' => Hash::make('secret123'),
            'tenant_id' => $this->storeA1->tenant_id,
            'active_store_id' => $this->storeA1->id,
            'email_verified_at' => now(),
            'status' => 1,
        ]);
        UserStore::create(['user_id' => $this->viewerA->id, 'store_id' => $this->storeA1->id, 'is_active' => true]);
        $this->viewerA->assignRole($viewerRole);
        $this->viewerA->givePermissionTo('view_expenses');

        [$this->ownerB, $this->storeB1] = $this->seedTenantAdmin('Beta', 'BDT');

        $this->warehouseA1 = Warehouse::withoutGlobalScopes()->create([
            'tenant_id' => $this->storeA1->tenant_id,
            'store_id' => $this->storeA1->id,
            'name' => 'Alpha Hub',
            'phone' => '111111',
            'country' => 'US',
            'city' => 'NY',
            'status' => 1,
        ]);
        $this->warehouseA2 = Warehouse::withoutGlobalScopes()->create([
            'tenant_id' => $this->storeA1->tenant_id,
            'store_id' => $this->storeA2->id,
            'name' => 'Alpha Second WH',
            'phone' => '222222',
            'country' => 'US',
            'city' => 'LA',
            'status' => 1,
        ]);
        $this->warehouseB1 = Warehouse::withoutGlobalScopes()->create([
            'tenant_id' => $this->storeB1->tenant_id,
            'store_id' => $this->storeB1->id,
            'name' => 'Beta WH',
            'phone' => '333333',
            'country' => 'BD',
            'city' => 'Dhaka',
            'status' => 1,
        ]);

        $this->categoryA = ExpenseCategory::withoutGlobalScopes()->create([
            'tenant_id' => $this->storeA1->tenant_id,
            'name' => 'Rent & Utilities',
            'is_active' => true,
        ]);
        $this->categoryB = ExpenseCategory::withoutGlobalScopes()->create([
            'tenant_id' => $this->storeB1->tenant_id,
            'name' => 'Beta Ops',
            'is_active' => true,
        ]);

        Setting::create(['tenant_id' => $this->storeA1->tenant_id, 'key' => 'expense_code', 'value' => 'EXA']);
        Setting::create(['tenant_id' => $this->storeB1->tenant_id, 'key' => 'expense_code', 'value' => 'EXB']);

        $this->calculator = app(RecurringExpenseScheduleCalculator::class);
        $this->scheduler = app(RecurringExpenseSchedulerService::class);
        $this->executor = app(RecurringExpenseExecutionService::class);
    }

    public function test_daily_schedule_automatically_generates_expenses_and_recovers_missed_days_without_duplicates(): void
    {
        Sanctum::actingAs($this->ownerA, ['*']);

        $res = $this->postJson('/api/recurring-expenses', [
            'title' => 'Shop Rent',
            'expense_category_id' => $this->categoryA->id,
            'amount' => 700,
            'frequency' => 'daily',
            'start_date' => '2026-01-01',
            'end_date' => '2026-01-04',
            'store_id' => $this->storeA1->id,
            'warehouse_id' => $this->warehouseA1->id,
            'timezone' => 'America/New_York',
            'description' => 'Daily shop rent allocation',
        ]);
        $res->assertStatus(201);
        $scheduleId = (int) $res->json('data.id');
        $this->assertSame('2026-01-01', $res->json('data.next_occurrence_date'));

        // Simulate 3-day cron outage: run scheduler once on Jan 3 afternoon UTC (still Jan 3 in NY)
        $stats = $this->scheduler->dispatchDueOccurrences(Carbon::parse('2026-01-03 18:00:00', 'UTC'));
        $this->assertSame(1, $stats['schedules_checked']);
        $this->assertSame(3, $stats['occurrences_dispatched']);
        $this->assertSame(0, $stats['schedules_completed']);

        // Running scheduler again immediately must not dispatch duplicates
        $repeatStats = $this->scheduler->dispatchDueOccurrences(Carbon::parse('2026-01-03 20:00:00', 'UTC'));
        $this->assertSame(0, $repeatStats['occurrences_dispatched']);

        $expenses = Expense::withoutGlobalScopes()
            ->where('tenant_id', $this->storeA1->tenant_id)
            ->orderBy('date')
            ->get();
        $this->assertCount(3, $expenses);
        $this->assertEquals([700.0, 700.0, 700.0], $expenses->pluck('amount')->map(fn ($v) => (float) $v)->all());
        $this->assertSame(['2026-01-01', '2026-01-02', '2026-01-03'], $expenses->pluck('date')->map->format('Y-m-d')->all());
        $this->assertTrue($expenses->every(fn (Expense $e) => str_starts_with((string) $e->reference_code, 'EXA_11')));

        // Jan 4 reaches end_date and marks schedule completed automatically
        $finalStats = $this->scheduler->dispatchDueOccurrences(Carbon::parse('2026-01-04 16:00:00', 'UTC'));
        $this->assertSame(1, $finalStats['occurrences_dispatched']);
        $this->assertSame(1, $finalStats['schedules_completed']);

        $schedule = RecurringExpense::withoutGlobalScopes()->findOrFail($scheduleId);
        $this->assertSame(RecurringExpense::STATUS_COMPLETED, $schedule->status);
        $this->assertNull($schedule->next_occurrence_date);

        // No further expense generated on Jan 5+
        $afterEnd = $this->scheduler->dispatchDueOccurrences(Carbon::parse('2026-01-06 16:00:00', 'UTC'));
        $this->assertSame(0, $afterEnd['occurrences_dispatched']);
        $this->assertSame(4, Expense::withoutGlobalScopes()->where('tenant_id', $this->storeA1->tenant_id)->count());
    }

    public function test_weekly_monthly_month_end_and_yearly_leap_year_calendar_rules(): void
    {
        // Weekly on Wednesday (3): start Jan 1 2026 (Thursday) -> Jan 7, then Jan 14
        $weekly = new RecurringExpense([
            'frequency' => 'weekly',
            'day_of_week' => 3,
            'start_date' => '2026-01-01',
        ]);
        $w1 = $this->calculator->computeFirstOccurrence($weekly);
        $w2 = $this->calculator->computeNextOccurrenceAfter($weekly, $w1);
        $this->assertSame('2026-01-07', $w1);
        $this->assertSame('2026-01-14', $w2);

        // Monthly on day 31: Jan 31 -> Feb 28 (2025 non-leap) -> Mar 31 -> Apr 30
        $monthly31 = new RecurringExpense([
            'frequency' => 'monthly',
            'day_of_month' => 31,
            'start_date' => '2025-01-10',
        ]);
        $m1 = $this->calculator->computeFirstOccurrence($monthly31);
        $m2 = $this->calculator->computeNextOccurrenceAfter($monthly31, $m1);
        $m3 = $this->calculator->computeNextOccurrenceAfter($monthly31, $m2);
        $m4 = $this->calculator->computeNextOccurrenceAfter($monthly31, $m3);
        $this->assertSame('2025-01-31', $m1);
        $this->assertSame('2025-02-28', $m2);
        $this->assertSame('2025-03-31', $m3);
        $this->assertSame('2025-04-30', $m4);

        // Yearly on Feb 29 (leap year 2024 -> 2025 Feb 28 -> ... -> 2028 Feb 29)
        $yearlyLeap = new RecurringExpense([
            'frequency' => 'yearly',
            'month_of_year' => 2,
            'day_of_month' => 29,
            'start_date' => '2024-02-01',
        ]);
        $y1 = $this->calculator->computeFirstOccurrence($yearlyLeap);
        $y2 = $this->calculator->computeNextOccurrenceAfter($yearlyLeap, $y1);
        $y3 = $this->calculator->computeNextOccurrenceAfter($yearlyLeap, $y2);
        $y4 = $this->calculator->computeNextOccurrenceAfter($yearlyLeap, $y3);
        $y5 = $this->calculator->computeNextOccurrenceAfter($yearlyLeap, $y4);
        $this->assertSame('2024-02-29', $y1);
        $this->assertSame('2025-02-28', $y2);
        $this->assertSame('2026-02-28', $y3);
        $this->assertSame('2027-02-28', $y4);
        $this->assertSame('2028-02-29', $y5);
    }

    public function test_multi_tenant_timezones_and_db_unique_idempotency_under_retries_and_concurrent_dispatch(): void
    {
        // Two schedules starting 2026-05-02 in contrasting timezones:
        // At 2026-05-01 23:00:00 UTC:
        // - Tokyo (UTC+9) is 2026-05-02 08:00 (DUE)
        // - New York (UTC-4) is 2026-05-01 19:00 (NOT DUE yet)
        Sanctum::actingAs($this->ownerA, ['*']);
        $nyRes = $this->postJson('/api/recurring-expenses', [
            'title' => 'NY Office Cleaning',
            'expense_category_id' => $this->categoryA->id,
            'amount' => 150,
            'frequency' => 'daily',
            'start_date' => '2026-05-02',
            'store_id' => $this->storeA1->id,
            'timezone' => 'America/New_York',
        ])->assertStatus(201);

        Sanctum::actingAs($this->ownerB, ['*']);
        $tokyoRes = $this->postJson('/api/recurring-expenses', [
            'title' => 'Tokyo Courier',
            'expense_category_id' => $this->categoryB->id,
            'amount' => 250,
            'frequency' => 'daily',
            'start_date' => '2026-05-02',
            'store_id' => $this->storeB1->id,
            'timezone' => 'Asia/Tokyo',
        ])->assertStatus(201);

        $stats = $this->scheduler->dispatchDueOccurrences(Carbon::parse('2026-05-01 23:00:00', 'UTC'));
        $this->assertSame(1, $stats['occurrences_dispatched']);

        $this->assertSame(0, Expense::withoutGlobalScopes()->where('tenant_id', $this->storeA1->tenant_id)->count());
        $this->assertSame(1, Expense::withoutGlobalScopes()->where('tenant_id', $this->storeB1->tenant_id)->count());

        $tokyoOcc = RecurringExpenseOccurrence::withoutGlobalScopes()
            ->where('recurring_expense_id', $tokyoRes->json('data.id'))
            ->firstOrFail();

        // DB unique constraint blocks duplicate occurrence insertion directly
        $duplicateBlocked = false;
        try {
            RecurringExpenseOccurrence::create([
                'tenant_id' => $this->storeB1->tenant_id,
                'store_id' => $this->storeB1->id,
                'recurring_expense_id' => $tokyoRes->json('data.id'),
                'occurrence_date' => '2026-05-02',
                'status' => 'pending',
                'amount_snapshot' => 250,
                'title_snapshot' => 'Tokyo Courier',
            ]);
        } catch (QueryException) {
            $duplicateBlocked = true;
        }
        $this->assertTrue($duplicateBlocked);

        // Simulated duplicate job execution / retry is strictly idempotent
        $retryOutcome = $this->executor->executeOccurrence($tokyoOcc->id, true);
        $this->assertSame('already_generated', $retryOutcome['status']);
        (new ProcessRecurringExpenseOccurrenceJob($tokyoOcc->id))->handle($this->executor);
        $this->assertSame(1, Expense::withoutGlobalScopes()->where('tenant_id', $this->storeB1->tenant_id)->count());
    }

    public function test_pause_resume_cancel_edit_preserve_historical_expenses_and_p_and_l_totals(): void
    {
        Sanctum::actingAs($this->ownerA, ['*']);
        $createRes = $this->postJson('/api/recurring-expenses', [
            'title' => 'Cloud Server',
            'expense_category_id' => $this->categoryA->id,
            'amount' => 100,
            'frequency' => 'daily',
            'start_date' => '2026-02-01',
            'store_id' => $this->storeA1->id,
            'timezone' => 'UTC',
        ])->assertStatus(201);
        $scheduleId = (int) $createRes->json('data.id');

        // Run for Feb 1 and Feb 2 -> 2 expenses @ 100
        $this->scheduler->dispatchDueOccurrences(Carbon::parse('2026-02-02 10:00:00', 'UTC'));
        $this->assertSame(2, Expense::withoutGlobalScopes()->where('tenant_id', $this->storeA1->tenant_id)->count());

        // Edit amount 100 -> 180 and title -> must NOT modify Feb 1/2 historical expenses
        $this->putJson("/api/recurring-expenses/{$scheduleId}", [
            'title' => 'Cloud Server Pro',
            'amount' => 180,
        ])->assertOk();

        $oldExpenses = Expense::withoutGlobalScopes()->where('tenant_id', $this->storeA1->tenant_id)->get();
        $this->assertTrue($oldExpenses->every(fn (Expense $e) => (float) $e->amount === 100.0 && $e->title === 'Cloud Server'));

        // Pause prevents Feb 3 generation
        $this->postJson("/api/recurring-expenses/{$scheduleId}/pause")->assertOk()
            ->assertJsonPath('data.status', 'paused');
        $pausedRun = $this->scheduler->dispatchDueOccurrences(Carbon::parse('2026-02-03 10:00:00', 'UTC'));
        $this->assertSame(0, $pausedRun['occurrences_dispatched']);

        // Resume advances to next eligible future date without generating Feb 1/2 again
        Carbon::setTestNow(Carbon::parse('2026-02-04 09:00:00', 'UTC'));
        $this->postJson("/api/recurring-expenses/{$scheduleId}/resume")->assertOk()
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.next_occurrence_date', '2026-02-04');
        Carbon::setTestNow();

        // Dispatch on Feb 4 generates 1 expense at updated amount 180
        $this->scheduler->dispatchDueOccurrences(Carbon::parse('2026-02-04 10:00:00', 'UTC'));
        $feb4Expense = Expense::withoutGlobalScopes()
            ->where('tenant_id', $this->storeA1->tenant_id)
            ->whereDate('date', '2026-02-04')
            ->firstOrFail();
        $this->assertSame(180.0, (float) $feb4Expense->amount);
        $this->assertSame('Cloud Server Pro', $feb4Expense->title);

        // Cancel preserves all 3 previously generated expenses
        $this->postJson("/api/recurring-expenses/{$scheduleId}/cancel")->assertOk()
            ->assertJsonPath('data.status', 'cancelled');
        $this->assertSame(3, Expense::withoutGlobalScopes()->where('tenant_id', $this->storeA1->tenant_id)->count());

        // Profit & Loss and Excel export sum only generated normal expenses (100 + 100 + 180 = 380) without double counting
        Sanctum::actingAs($this->ownerA, ['*']);
        $pl = app(ProfitCalculationService::class)->getProfitLossSummary('2026-02-01', '2026-02-10');
        $this->assertSame(380.0, (float) $pl['expenses']);

        $exportView = (new ExpenseWarehouseReportExport())->view();
        $this->assertCount(3, $exportView->getData()['expenses']);
    }

    public function test_failed_occurrence_is_recorded_and_can_be_retried_safely(): void
    {
        Sanctum::actingAs($this->ownerA, ['*']);
        $createRes = $this->postJson('/api/recurring-expenses', [
            'title' => 'Queue Retry Test',
            'expense_category_id' => $this->categoryA->id,
            'amount' => 95,
            'frequency' => 'daily',
            'start_date' => '2026-03-01',
            'store_id' => $this->storeA1->id,
            'timezone' => 'UTC',
        ])->assertStatus(201);
        $scheduleId = (int) $createRes->json('data.id');

        Queue::fake();
        $this->scheduler->dispatchDueOccurrences(Carbon::parse('2026-03-01 12:00:00', 'UTC'));
        Queue::assertPushed(ProcessRecurringExpenseOccurrenceJob::class);

        $occ = RecurringExpenseOccurrence::withoutGlobalScopes()
            ->where('recurring_expense_id', $scheduleId)
            ->firstOrFail();

        // Point schedule temporarily to Tenant B's category in DB to simulate invalid state failure
        RecurringExpense::withoutGlobalScopes()->whereKey($scheduleId)->update(['expense_category_id' => $this->categoryB->id]);

        try {
            $this->executor->executeOccurrence($occ->id, true);
            $this->fail('Expected RuntimeException on missing category.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('not found', $e->getMessage());
        }

        $failedOcc = $occ->fresh();
        $this->assertSame(RecurringExpenseOccurrence::STATUS_FAILED, $failedOcc->status);
        $this->assertSame(1, (int) $failedOcc->attempt_count);
        $this->assertNull($failedOcc->expense_id);

        // Failures endpoint exposes the failed occurrence
        $this->getJson('/api/recurring-expenses/failures')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        // Restore valid category and retry via API
        RecurringExpense::withoutGlobalScopes()->whereKey($scheduleId)->update(['expense_category_id' => $this->categoryA->id]);
        $this->postJson("/api/recurring-expenses/occurrences/{$occ->id}/retry")
            ->assertOk()
            ->assertJsonPath('status', 'generated')
            ->assertJsonPath('data.status', 'generated');

        $this->assertSame(1, Expense::withoutGlobalScopes()->where('tenant_id', $this->storeA1->tenant_id)->count());
    }

    public function test_rbac_store_isolation_and_audit_logging_are_enforced(): void
    {
        // Viewer has view_expenses only: cannot create or cancel
        Sanctum::actingAs($this->viewerA, ['*']);
        $this->getJson('/api/recurring-expenses')->assertOk();
        $this->postJson('/api/recurring-expenses', [
            'title' => 'Unauthorized',
            'expense_category_id' => $this->categoryA->id,
            'amount' => 50,
            'frequency' => 'daily',
            'start_date' => '2026-01-01',
        ])->assertStatus(403);

        // Owner A creates schedule in Store A1
        Sanctum::actingAs($this->ownerA, ['*']);
        $res = $this->postJson('/api/recurring-expenses', [
            'title' => 'Alpha Security',
            'expense_category_id' => $this->categoryA->id,
            'amount' => 300,
            'frequency' => 'monthly',
            'day_of_month' => 15,
            'start_date' => '2026-01-01',
            'store_id' => $this->storeA1->id,
            'warehouse_id' => $this->warehouseA1->id,
        ])->assertStatus(201);
        $scheduleId = (int) $res->json('data.id');

        // Mismatched warehouse from Store A2 rejected for Store A1 schedule
        $this->postJson('/api/recurring-expenses', [
            'title' => 'Cross Store Warehouse',
            'expense_category_id' => $this->categoryA->id,
            'amount' => 300,
            'frequency' => 'monthly',
            'day_of_month' => 15,
            'start_date' => '2026-01-01',
            'store_id' => $this->storeA1->id,
            'warehouse_id' => $this->warehouseA2->id,
        ])->assertStatus(422);

        // Cross-tenant Owner B cannot view or mutate Owner A's schedule
        Sanctum::actingAs($this->ownerB, ['*']);
        $this->getJson("/api/recurring-expenses/{$scheduleId}")->assertStatus(403);
        $this->postJson("/api/recurring-expenses/{$scheduleId}/pause")->assertStatus(403);
        $this->getJson('/api/recurring-expenses')->assertOk()->assertJsonCount(0, 'data');

        $this->assertDatabaseHas('lifecycle_audit_logs', [
            'entity_type' => 'recurring_expense',
            'entity_id' => (string) $scheduleId,
            'action' => 'recurring_created',
            'tenant_id' => $this->storeA1->tenant_id,
        ]);
    }

    public function test_weekly_monthly_and_yearly_end_to_end_execution_and_start_date_boundary(): void
    {
        Sanctum::actingAs($this->ownerA, ['*']);

        // Monthly on day 31 starting 2025-01-10 -> Jan 31, Feb 28, Mar 31, Apr 30
        $monthlyRes = $this->postJson('/api/recurring-expenses', [
            'title' => 'Month End Lease',
            'expense_category_id' => $this->categoryA->id,
            'amount' => 1200,
            'frequency' => 'monthly',
            'day_of_month' => 31,
            'start_date' => '2025-01-10',
            'store_id' => $this->storeA1->id,
            'timezone' => 'UTC',
        ])->assertStatus(201);
        $this->assertSame('2025-01-31', $monthlyRes->json('data.next_occurrence_date'));

        // Yearly on Feb 29 starting 2024-02-01 -> 2024-02-29, then 2025-02-28
        $yearlyRes = $this->postJson('/api/recurring-expenses', [
            'title' => 'Leap License',
            'expense_category_id' => $this->categoryA->id,
            'amount' => 500,
            'frequency' => 'yearly',
            'month_of_year' => 2,
            'day_of_month' => 29,
            'start_date' => '2024-02-01',
            'store_id' => $this->storeA1->id,
            'timezone' => 'UTC',
        ])->assertStatus(201);
        $this->assertSame('2024-02-29', $yearlyRes->json('data.next_occurrence_date'));

        // Weekly on Friday (5) starting in the future (2026-06-01): must NOT generate on 2025-05-01
        $weeklyRes = $this->postJson('/api/recurring-expenses', [
            'title' => 'Weekly Trash Pickup',
            'expense_category_id' => $this->categoryA->id,
            'amount' => 45,
            'frequency' => 'weekly',
            'day_of_week' => 5,
            'start_date' => '2026-06-01',
            'store_id' => $this->storeA1->id,
            'timezone' => 'UTC',
        ])->assertStatus(201);
        $this->assertSame('2026-06-05', $weeklyRes->json('data.next_occurrence_date'));

        // Run scheduler at 2025-05-01: monthly runs 4 times (Jan 31, Feb 28, Mar 31, Apr 30),
        // yearly runs 2 times (2024-02-29, 2025-02-28), weekly does NOT run yet (before start_date)
        $stats = $this->scheduler->dispatchDueOccurrences(Carbon::parse('2025-05-01 12:00:00', 'UTC'));
        $this->assertSame(6, $stats['occurrences_dispatched']);

        $monthlyDates = Expense::withoutGlobalScopes()
            ->where('tenant_id', $this->storeA1->tenant_id)
            ->where('title', 'Month End Lease')
            ->orderBy('date')
            ->get()
            ->pluck('date')
            ->map->format('Y-m-d')
            ->all();
        $this->assertSame(['2025-01-31', '2025-02-28', '2025-03-31', '2025-04-30'], $monthlyDates);

        $yearlyDates = Expense::withoutGlobalScopes()
            ->where('tenant_id', $this->storeA1->tenant_id)
            ->where('title', 'Leap License')
            ->orderBy('date')
            ->get()
            ->pluck('date')
            ->map->format('Y-m-d')
            ->all();
        $this->assertSame(['2024-02-29', '2025-02-28'], $yearlyDates);

        $this->assertSame(
            0,
            Expense::withoutGlobalScopes()->where('title', 'Weekly Trash Pickup')->count()
        );

        // Now advance to 2026-06-05: weekly generates its first occurrence
        $this->scheduler->dispatchDueOccurrences(Carbon::parse('2026-06-05 12:00:00', 'UTC'));
        $this->assertSame(
            1,
            Expense::withoutGlobalScopes()->where('title', 'Weekly Trash Pickup')->count()
        );
    }

    public function test_controlled_batch_recovery_concurrent_lock_and_queued_job_skip_after_pause(): void
    {
        Sanctum::actingAs($this->ownerA, ['*']);
        $res = $this->postJson('/api/recurring-expenses', [
            'title' => 'Batch Controlled Rent',
            'expense_category_id' => $this->categoryA->id,
            'amount' => 100,
            'frequency' => 'daily',
            'start_date' => '2026-01-01',
            'store_id' => $this->storeA1->id,
            'timezone' => 'UTC',
        ])->assertStatus(201);
        $scheduleId = (int) $res->json('data.id');

        // 5 days due (Jan 1..5), but maxOccurrencesPerSchedule = 2 per pass
        $pass1 = $this->scheduler->dispatchDueOccurrences(Carbon::parse('2026-01-05 10:00:00', 'UTC'), 100, 2);
        $this->assertSame(2, $pass1['occurrences_dispatched']);
        $this->assertSame('2026-01-03', RecurringExpense::withoutGlobalScopes()->findOrFail($scheduleId)->next_occurrence_date->format('Y-m-d'));

        // Simulate concurrent lock held by another scheduler worker on this schedule
        $heldLock = Cache::lock("recurring_expense_dispatch:{$scheduleId}", 30);
        $this->assertTrue($heldLock->get());
        $blockedPass = $this->scheduler->dispatchDueOccurrences(Carbon::parse('2026-01-05 10:00:00', 'UTC'), 100, 2);
        $this->assertSame(0, $blockedPass['occurrences_dispatched']);
        $heldLock->release();

        // Next batch processes Jan 3 and Jan 4
        $pass2 = $this->scheduler->dispatchDueOccurrences(Carbon::parse('2026-01-05 10:00:00', 'UTC'), 100, 2);
        $this->assertSame(2, $pass2['occurrences_dispatched']);

        // Queue Jan 5 while active, then pause BEFORE job executes -> job must skip cleanly
        Queue::fake();
        $pass3 = $this->scheduler->dispatchDueOccurrences(Carbon::parse('2026-01-05 10:00:00', 'UTC'), 100, 2);
        $this->assertSame(1, $pass3['occurrences_dispatched']);

        $this->postJson("/api/recurring-expenses/{$scheduleId}/pause")->assertOk();
        $pendingJan5 = RecurringExpenseOccurrence::withoutGlobalScopes()
            ->where('recurring_expense_id', $scheduleId)
            ->whereDate('occurrence_date', '2026-01-05')
            ->firstOrFail();

        $skipResult = $this->executor->executeOccurrence($pendingJan5->id, true);
        $this->assertSame('skipped', $skipResult['status']);
        $this->assertSame(4, Expense::withoutGlobalScopes()->where('tenant_id', $this->storeA1->tenant_id)->count());
    }

    public function test_job_failed_hook_does_not_double_increment_attempts_and_accounting_reports_stay_consistent(): void
    {
        Sanctum::actingAs($this->ownerA, ['*']);
        $res = $this->postJson('/api/recurring-expenses', [
            'title' => 'Accounting Integrity Expense',
            'expense_category_id' => $this->categoryA->id,
            'amount' => 250,
            'frequency' => 'daily',
            'start_date' => '2026-04-01',
            'end_date' => '2026-04-02',
            'store_id' => $this->storeA1->id,
            'warehouse_id' => $this->warehouseA1->id,
            'timezone' => 'UTC',
        ])->assertStatus(201);
        $scheduleId = (int) $res->json('data.id');

        // Break category to verify job failure & failed() hook attempt count accuracy
        RecurringExpense::withoutGlobalScopes()->whereKey($scheduleId)->update(['expense_category_id' => $this->categoryB->id]);
        $originalQueue = Queue::getFacadeRoot();
        Queue::fake();
        $this->scheduler->dispatchDueOccurrences(Carbon::parse('2026-04-01 08:00:00', 'UTC'));
        $occ = RecurringExpenseOccurrence::withoutGlobalScopes()->where('recurring_expense_id', $scheduleId)->firstOrFail();

        $job = new ProcessRecurringExpenseOccurrenceJob($occ->id);
        try {
            $job->handle($this->executor);
            $this->fail('Expected failure on invalid tenant category.');
        } catch (\RuntimeException $e) {
            $job->failed($e);
        }

        // attempt_count must be 1 (not double-incremented to 2 by failed())
        $this->assertSame(1, (int) $occ->fresh()->attempt_count);

        // Restore real sync queue + valid category, retry Apr 1, and dispatch Apr 2 automatically
        Queue::swap($originalQueue);
        RecurringExpense::withoutGlobalScopes()->whereKey($scheduleId)->update(['expense_category_id' => $this->categoryA->id]);
        $this->postJson("/api/recurring-expenses/occurrences/{$occ->id}/retry")->assertOk();
        $this->scheduler->dispatchDueOccurrences(Carbon::parse('2026-04-02 08:00:00', 'UTC'));

        // Normal Expense API exposes recurring metadata, NO fake sales_payments created
        $expensesList = $this->getJson('/api/expenses')->assertOk();
        $this->assertCount(2, $expensesList->json('data'));
        $this->assertTrue((bool) $expensesList->json('data.0.attributes.is_recurring_generated'));
        $this->assertSame(0, \App\Models\SalesPayment::count());

        // UniversalReportService expenses dataset lists both expenses totaling 500
        $dataset = app(UniversalReportService::class)->buildDataset(
            'expenses',
            ['start_date' => '2026-04-01', 'end_date' => '2026-04-03'],
            $this->ownerA
        );
        $this->assertCount(2, $dataset['rows']);
        $this->assertSame(500.0, (float) collect($dataset['rows'])->sum('amount'));

        // Reversing one generated expense excludes it from P&L without double counting
        $firstExpense = Expense::withoutGlobalScopes()->where('tenant_id', $this->storeA1->tenant_id)->orderBy('id')->firstOrFail();
        $firstExpense->forceFill(['lifecycle_state' => 'reversed'])->save();
        \App\Services\ProfitCalculationService::invalidateCacheForTenant($this->storeA1->tenant_id);
        $pl = app(ProfitCalculationService::class)->getProfitLossSummary('2026-04-01', '2026-04-03');
        $this->assertSame(250.0, (float) $pl['expenses']);
    }

    public function test_same_tenant_store_isolation_and_options_endpoint(): void
    {
        // Create a schedule in Store A2 owned by ownerA
        Sanctum::actingAs($this->ownerA, ['*']);
        $storeA2Schedule = $this->postJson('/api/recurring-expenses', [
            'title' => 'Branch 2 Power',
            'expense_category_id' => $this->categoryA->id,
            'amount' => 400,
            'frequency' => 'monthly',
            'day_of_month' => 1,
            'start_date' => '2026-01-01',
            'store_id' => $this->storeA2->id,
            'warehouse_id' => $this->warehouseA2->id,
        ])->assertStatus(201);
        $storeA2ScheduleId = (int) $storeA2Schedule->json('data.id');

        // Store A1 restricted manager (with manage_expenses, but ONLY assigned to storeA1)
        $branch1Role = Role::firstOrCreate([
            'name' => 'Branch 1 Expense Manager',
            'guard_name' => 'web',
            'tenant_id' => $this->storeA1->tenant_id,
            'owner_user_id' => $this->ownerA->id,
            'store_id' => $this->storeA1->id,
            'is_active' => true,
        ]);
        $branch1Role->syncPermissions(['view_expenses', 'create_expenses', 'edit_expenses', 'manage_expenses']);

        $branch1User = User::create([
            'first_name' => 'Branch1',
            'last_name' => 'Manager',
            'email' => 'branch1@alpha.local',
            'password' => Hash::make('secret123'),
            'tenant_id' => $this->storeA1->tenant_id,
            'active_store_id' => $this->storeA1->id,
            'email_verified_at' => now(),
            'status' => 1,
        ]);
        UserStore::create(['user_id' => $branch1User->id, 'store_id' => $this->storeA1->id, 'is_active' => true]);
        $branch1User->assignRole($branch1Role);
        $branch1User->givePermissionTo(['view_expenses', 'create_expenses', 'edit_expenses', 'manage_expenses']);

        Sanctum::actingAs($branch1User, ['*']);
        $this->getJson('/api/recurring-expenses')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/recurring-expenses/{$storeA2ScheduleId}")->assertStatus(403);
        $this->postJson("/api/recurring-expenses/{$storeA2ScheduleId}/pause")->assertStatus(403);
        $this->postJson('/api/recurring-expenses', [
            'title' => 'Unauthorized Store 2',
            'expense_category_id' => $this->categoryA->id,
            'amount' => 50,
            'frequency' => 'daily',
            'start_date' => '2026-01-01',
            'store_id' => $this->storeA2->id,
        ])->assertStatus(403);

        // Tenant timezone setting is returned by /options without needing user/warehouse permissions
        \Illuminate\Support\Facades\DB::table('warehouses')->insert([
            'tenant_id' => $this->storeA1->tenant_id,
            'store_id' => null,
            'name' => 'Unassigned Store Warehouse',
            'status' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Setting::create(['tenant_id' => $this->storeA1->tenant_id, 'key' => 'timezone', 'value' => 'Europe/London']);
        $optionsRes = $this->getJson('/api/recurring-expenses/options')->assertOk();
        $this->assertSame('Europe/London', $optionsRes->json('data.default_timezone'));
        $this->assertCount(1, $optionsRes->json('data.stores'));
        $this->assertSame($this->storeA1->id, $optionsRes->json('data.stores.0.id'));
        $this->assertStringNotContainsString('Unassigned Store Warehouse', $optionsRes->getContent());
    }

    private function seedTenantAdmin(string $prefix, string $currency): array
    {
        $tenantId = strtolower($prefix) . '_tenant_' . uniqid();
        MultiTenant::create(['id' => $tenantId]);

        $user = User::create([
            'first_name' => $prefix,
            'last_name' => 'Owner',
            'email' => strtolower($prefix) . '@test.local',
            'password' => Hash::make('secret123'),
            'tenant_id' => $tenantId,
            'email_verified_at' => now(),
            'status' => 1,
        ]);

        $store = Store::withoutGlobalScopes()->create([
            'name' => "{$prefix} Store",
            'tenant_id' => $tenantId,
            'user_id' => $user->id,
            'status' => true,
        ]);
        $user->forceFill(['active_store_id' => $store->id])->save();
        UserStore::create(['user_id' => $user->id, 'store_id' => $store->id]);

        app(PermissionRegistrar::class)->setPermissionsTeamId(null);
        $user->assignRole(Role::ADMIN);
        $user->givePermissionTo(['view_expenses', 'create_expenses', 'edit_expenses', 'manage_expenses']);

        $plan = Plan::create([
            'name' => "{$prefix} Plan",
            'price' => 0,
            'frequency' => Plan::MONTHLY,
            'no_of_stores' => 5,
        ]);
        PlanFeature::create([
            'plan_id' => $plan->id,
            'pos_management' => true,
            'reports' => true,
            'emails_support' => true,
            'sms_support' => true,
            'inventory_management' => true,
            'adjustments' => true,
            'roles_permission' => true,
        ]);
        Subscription::create([
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'payment_type' => Subscription::TYPE_MANUAL,
            'plan_amount' => 0,
            'payable_amount' => 0,
            'plan_frequency' => Plan::MONTHLY,
            'start_date' => now()->subDay(),
            'end_date' => now()->addMonth(),
            'status' => Subscription::ACTIVE,
            'is_paid' => true,
        ]);

        return [$user->fresh(), $store->fresh()];
    }

    private function buildSchema(): void
    {
        Schema::dropAllTables();

        Schema::create('tenants', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->unsignedBigInteger('store_id')->nullable();
            $table->json('data')->nullable();
            $table->timestamps();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('first_name');
            $table->string('last_name')->nullable();
            $table->string('email')->unique();
            $table->string('password');
            $table->string('language')->default('en');
            $table->timestamp('email_verified_at')->nullable();
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('active_store_id')->nullable();
            $table->tinyInteger('status')->default(1);
            $table->timestamps();
        });

        Schema::create('stores', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('user_id');
            $table->boolean('status')->default(true);
            $table->timestamps();
        });

        Schema::create('user_stores', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('store_id');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('sadmin_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('name')->default('Free');
            $table->integer('frequency')->default(1);
            $table->double('price')->default(0);
            $table->integer('no_of_stores')->nullable();
            $table->boolean('pos_management')->default(1);
            $table->boolean('reports')->default(1);
            $table->boolean('emails_support')->default(1);
            $table->boolean('sms_support')->default(1);
            $table->boolean('inventory_management')->default(1);
            $table->boolean('adjustments')->default(1);
            $table->boolean('roles_permission')->default(1);
            $table->timestamps();
        });

        Schema::create('plan_features', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('plan_id');
            $table->boolean('pos_management')->default(1);
            $table->boolean('reports')->default(1);
            $table->boolean('emails_support')->default(1);
            $table->boolean('sms_support')->default(1);
            $table->boolean('inventory_management')->default(1);
            $table->boolean('adjustments')->default(1);
            $table->boolean('roles_permission')->default(1);
            $table->timestamps();
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('plan_id');
            $table->integer('payment_type')->default(0);
            $table->double('plan_amount')->default(0);
            $table->double('payable_amount')->default(0);
            $table->integer('plan_frequency')->default(1);
            $table->dateTime('start_date');
            $table->dateTime('end_date');
            $table->integer('status')->default(1);
            $table->boolean('is_paid')->default(1);
            $table->timestamps();
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('display_name')->nullable();
            $table->string('guard_name')->default('web');
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('owner_user_id')->nullable();
            $table->unsignedBigInteger('store_id')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('archived_at')->nullable();
            $table->boolean('is_system_preset')->default(false);
            $table->timestamps();
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('display_name')->nullable();
            $table->string('guard_name')->default('web');
            $table->timestamps();
        });

        Schema::create('model_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->primary(['permission_id', 'model_id', 'model_type']);
        });

        Schema::create('model_has_roles', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->primary(['role_id', 'model_id', 'model_type']);
        });

        Schema::create('role_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
            $table->primary(['permission_id', 'role_id']);
        });

        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('store_id')->nullable();
            $table->string('name');
            $table->string('code')->nullable();
            $table->string('phone')->default('000');
            $table->string('country')->default('US');
            $table->string('city')->default('NY');
            $table->string('email')->nullable();
            $table->string('zip_code')->nullable();
            $table->boolean('status')->default(true);
            $table->boolean('pos_enabled')->default(true);
            $table->timestamps();
        });

        Schema::create('expense_categories', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('name');
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('archived_at')->nullable();
            $table->unsignedBigInteger('archived_by')->nullable();
            $table->string('archive_reason')->nullable();
            $table->timestamps();
        });

        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->date('date');
            $table->unsignedBigInteger('warehouse_id')->nullable();
            $table->unsignedBigInteger('expense_category_id');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('title')->nullable();
            $table->double('amount');
            $table->string('reference_code')->nullable();
            $table->text('details')->nullable();
            $table->string('lifecycle_state')->default('posted');
            $table->timestamp('reversed_at')->nullable();
            $table->unsignedBigInteger('reversed_by')->nullable();
            $table->text('lifecycle_reason')->nullable();
            $table->timestamps();
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->string('key');
            $table->text('value')->nullable();
            $table->timestamps();
        });

        foreach (['sales', 'purchases', 'sales_return', 'purchases_return'] as $tbl) {
            Schema::create($tbl, function (Blueprint $table) use ($tbl) {
                $table->id();
                $table->string('tenant_id')->nullable();
                if ($tbl === 'sales_return') {
                    $table->unsignedBigInteger('sale_id')->nullable();
                }
                $table->unsignedBigInteger('warehouse_id')->nullable();
                $table->date('date')->nullable();
                $table->double('grand_total')->default(0);
                $table->integer('status')->default(1);
                $table->string('lifecycle_state')->default('posted');
                $table->timestamps();
            });
        }

        Schema::create('sale_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('sale_id');
            $table->unsignedBigInteger('product_id');
            $table->double('quantity')->default(0);
            $table->double('product_cost')->nullable();
        });

        Schema::create('sale_return_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('sale_return_id');
            $table->unsignedBigInteger('product_id');
            $table->double('quantity')->default(0);
            $table->double('product_cost')->nullable();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->double('product_cost')->nullable();
        });

        Schema::create('sales_payments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('sale_id');
            $table->date('payment_date')->nullable();
            $table->double('amount')->default(0);
        });

        Schema::create('lifecycle_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('store_id')->nullable();
            $table->unsignedBigInteger('actor_user_id')->nullable();
            $table->string('actor_name')->nullable();
            $table->string('actor_role')->nullable();
            $table->string('entity_type');
            $table->string('entity_id');
            $table->string('entity_reference')->nullable();
            $table->string('action');
            $table->text('reason')->nullable();
            $table->json('before_values')->nullable();
            $table->json('after_values')->nullable();
            $table->json('related_transaction_ids')->nullable();
            $table->unsignedBigInteger('approval_request_id')->nullable();
            $table->unsignedBigInteger('approved_by_user_id')->nullable();
            $table->string('approved_by_role')->nullable();
            $table->string('correlation_id')->nullable();
            $table->string('ip_address')->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('system_notifications', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('subscription_id')->nullable();
            $table->string('tenant_id')->nullable();
            $table->unsignedBigInteger('store_id')->nullable();
            $table->string('category')->nullable();
            $table->string('event_type')->nullable();
            $table->string('type')->nullable();
            $table->string('priority')->nullable();
            $table->string('title')->nullable();
            $table->text('message')->nullable();
            $table->string('action_url')->nullable();
            $table->string('entity_type')->nullable();
            $table->unsignedBigInteger('entity_id')->nullable();
            $table->string('dedupe_key')->nullable();
            $table->boolean('is_read')->default(false);
            $table->json('data')->nullable();
            $table->timestamps();
        });

        $m1 = require database_path('migrations/2026_12_26_200001_create_recurring_expenses_table.php');
        $m1->up();
        $m2 = require database_path('migrations/2026_12_26_200002_create_recurring_expense_occurrences_table.php');
        $m2->up();
    }
}
